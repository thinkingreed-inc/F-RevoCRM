<?php

/**
 * ドキュメントを Office で直接編集するための WebDAV サーバー（public/webdav.php から呼ばれる）
 *
 * URL: <site_URL>/webdav.php/<トークン>/<docid>/<ファイル名>
 *
 * トークン 1 つで扱えるのは、発行したユーザー・ドキュメントの 1 ファイルだけ。
 * ツリーは次の形で、トークンより後ろだけを sabre/dav に見せる:
 *
 *   /                 （トークン。PROPFIND 用のコレクション）
 *   └ <docid>/        （コレクション）
 *     └ <ファイル名>   （Documents_WebDav_File）
 *
 * 認証: Office はブラウザのセッション Cookie を引き継げないため、
 * URL に埋め込んだトークン（Documents_OfficeEdit::issueToken）で利用者を決める。
 * 401 を返すと Office が ID・パスワードを聞いてくるため、無効なトークンは 404 にする。
 */
require_once __DIR__ . '/../utils/OfficeEdit.php';
require_once __DIR__ . '/File.php';
require_once __DIR__ . '/LockBackend.php';

use Sabre\DAV\SimpleCollection;

class Documents_WebDav_Server
{
    /** URL 中のエントリポイント名 */
    public const ENTRY = 'webdav.php';

    /**
     * リクエストを処理する
     */
    public static function handle(): void
    {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $requestPath = (string) parse_url(is_string($requestUri) ? $requestUri : '', PHP_URL_PATH);
        $parsed = self::parsePath($requestPath);
        if ($parsed === null) {
            self::respond(404, 'Not Found');
            return;
        }

        $tokenInfo = Documents_OfficeEdit::resolveToken($parsed['token']);
        if ($tokenInfo === null) {
            self::respond(404, 'Not Found');
            return;
        }
        // 別のドキュメントの ID を URL に書いても開けないようにする
        if ($parsed['notesid'] !== null && $parsed['notesid'] !== $tokenInfo['notesid']) {
            self::respond(404, 'Not Found');
            return;
        }

        if (!self::initUser($tokenInfo['userid'])) {
            self::respond(403, 'Forbidden');
            return;
        }

        $notesId = $tokenInfo['notesid'];
        try {
            $file = new Documents_WebDav_File($notesId);
        } catch (Sabre\DAV\Exception\NotFound $e) {
            self::respond(404, 'Not Found');
            return;
        }
        // トークン発行後に Office 以外の形式へ差し替えられた場合も含め、Office の形式しか扱わない
        if (Documents_OfficeEdit::getApplication($file->getName()) === null) {
            self::respond(404, 'Not Found');
            return;
        }

        // 使われている間はトークンを延ばす（使われなければ短時間で切れる）
        Documents_OfficeEdit::touchToken($tokenInfo['tokenid']);

        $server = self::createServer($file, $tokenInfo, $parsed['base_uri']);

        // 大容量ファイルの送受信で実行時間切れにならないようにする
        if (!ini_get('safe_mode')) {
            @set_time_limit(0);
        }
        // 出力バッファに全体を溜めない
        while (ob_get_level()) {
            ob_end_clean();
        }
        $server->start();
    }

    /**
     * sabre/dav のサーバーを組み立てる
     *
     * @param Documents_WebDav_File $file トークンのドキュメントのファイル
     * @param array{tokenid: int, notesid: int, userid: int} $tokenInfo
     * @param string $baseUri トークンまでの URL のパス（例: /crm/webdav.php/<トークン>/）
     */
    public static function createServer(Documents_WebDav_File $file, array $tokenInfo, string $baseUri): Sabre\DAV\Server
    {
        $notesId = $tokenInfo['notesid'];
        $root = new SimpleCollection('root', [
            new SimpleCollection((string) $notesId, [$file]),
        ]);

        // サーバーの種類・バージョンを応答に出さない（X-Sabre-Version ヘッダー・エラー本文）
        Sabre\DAV\Server::$exposeVersion = false;
        $server = new Sabre\DAV\Server($root);
        $server->setBaseUri($baseUri);
        // ブラウザ向けの例外の詳細（スタックトレース）は出さない
        $server->debugExceptions = false;
        $lockBackend = new Documents_WebDav_LockBackend($notesId, $tokenInfo['userid'], $tokenInfo['tokenid']);
        $server->addPlugin(new Sabre\DAV\Locks\Plugin($lockBackend));
        // Office で保存できたら、保存した人のロックを今から延ばす（失敗した保存では呼ばれない）
        $server->on('afterMethod:PUT', function () use ($lockBackend) {
            $lockBackend->refreshOwnLocks();
        });
        self::addSecurityHeaders($server);
        return $server;
    }

    /**
     * 応答に、ブラウザで開かれても中身を実行させないためのヘッダーを付ける
     *
     * WebDAV の URL は CRM と同じオリジンにある。URL をブラウザで開かせて
     * 中身を HTML やスクリプトとして解釈させると XSS になるため、
     * どの応答も「何も実行しない」「型を推測しない」ものにし、ファイル本体はダウンロード扱いにする。
     * Office の WebDAV クライアントはこれらのヘッダーを見ない。
     */
    public static function addSecurityHeaders(Sabre\DAV\Server $server): void
    {
        $server->on('beforeMethod:*', function ($request, $response) {
            if (!$response instanceof Sabre\HTTP\ResponseInterface) {
                return;
            }
            foreach (self::securityHeaders() as $name => $value) {
                $response->setHeader($name, $value);
            }
            // HEAD も内部では GET として処理される
            if ($request instanceof Sabre\HTTP\RequestInterface && $request->getMethod() === 'GET') {
                $response->setHeader('Content-Disposition', 'attachment');
            }
        }, 10);
    }

    /**
     * どの応答にも付けるヘッダー
     *
     * @return array<string, string>
     */
    public static function securityHeaders(): array
    {
        return [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ];
    }

    /**
     * リクエストのパスからトークン・ドキュメントID・ベースURIを取り出す
     *
     * @param string $path 例: /crm/webdav.php/<token>/123/見積.xlsx
     * @return array{token: string, notesid: int|null, base_uri: string}|null
     */
    public static function parsePath($path)
    {
        $marker = '/' . self::ENTRY . '/';
        $pos = strpos($path, $marker);
        if ($pos === false) {
            return null;
        }
        $rest = substr($path, $pos + strlen($marker));
        $segments = explode('/', $rest);
        $token = $segments[0];
        if ($token === '' || !preg_match('/^[0-9a-f]+$/', $token)) {
            return null;
        }
        $notesId = null;
        if (isset($segments[1]) && $segments[1] !== '') {
            if (!ctype_digit($segments[1])) {
                return null;
            }
            $notesId = (int) $segments[1];
        }
        return [
            'token' => $token,
            'notesid' => $notesId,
            'base_uri' => substr($path, 0, $pos) . $marker . $token . '/',
        ];
    }

    /**
     * トークンのユーザーを実行ユーザーにする
     *
     * 保存処理・権限判定・監査ログは $current_user を見るため、画面と同じように設定する。
     *
     * @param int $userId
     * @return bool 無効なユーザーなら false
     */
    public static function initUser($userId)
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT id FROM vtiger_users WHERE id = ? AND status = 'Active' AND deleted = 0",
            [(int) $userId]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            return false;
        }

        $user = CRMEntity::getInstance('Users');
        $user->retrieveCurrentUserInfoFromFile((int) $userId);
        $GLOBALS['current_user'] = $user;

        global $default_language;
        $language = !empty($user->language) ? $user->language : $default_language;
        $GLOBALS['current_language'] = $language;
        return true;
    }

    /**
     * sabre/dav を通さずに簡単な応答を返す
     *
     * @param int $status
     * @param string $message
     */
    private static function respond($status, $message): void
    {
        http_response_code($status);
        header('Content-Type: text/plain; charset=UTF-8');
        foreach (self::securityHeaders() as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $message;
    }
}
