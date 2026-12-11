<?php

/**
 * WOPI の窓口（ブラウザでの編集・同時編集）
 *
 * 編集サーバー（Collabora Online など）が次の URL を呼ぶ。access_token はクエリで届く。
 *
 *   GET  wopi.php/files/<ID>            CheckFileInfo（ファイル名・大きさ・権限・利用者名）
 *   GET  wopi.php/files/<ID>/contents   GetFile（ファイル本体。参照権限が必要）
 *   POST wopi.php/files/<ID>/contents   PutFile（保存。新しい版として登録。変更権限が必要）
 *   POST wopi.php/files/<ID>            X-WOPI-Override: LOCK / GET_LOCK / REFRESH_LOCK / UNLOCK
 *
 * 仕様（試作の範囲）:
 *   - トークンは Documents_OfficeEdit と共通。ドキュメント・利用者に結び付き、別のドキュメントは開けない。
 *     トークンが無効・切れている・ドキュメントが違う場合は 401。ファイルが無い・編集できない形式（Office・テキスト以外）は 404。
 *   - ロックはデスクトップ版 Office（WebDAV）と同じ表に置く。デスクトップ版で編集中は
 *     WOPI のロックを取れず（409）、編集画面には読み取り専用（UserCanWrite=false）で返す。
 *   - 同時編集では、編集サーバーは 1 つのロックを全員で共有する。ロックの持ち主は最初に開いた人。
 *   - 保存はロックが一致するか、ロックが無いときだけ受け付ける。違えば 409（X-WOPI-Lock に今のロック）。
 *   - 保存のたびに新しい版を作る（変更理由「ブラウザで編集」）。空の保存は版にしない。
 *   - 編集サーバーが知っている更新時刻（X-COOL-WOPI-Timestamp）と、今のファイルの更新時刻が違えば
 *     （編集中に画面から差し替えられた等）409 と COOLStatusCode 1010 を返し、上書きを防ぐ。
 *     利用者が上書きを選ぶと X-COOL-WOPI-ForceSave が付いて届くので、そのときは保存する。
 *   - 名前の変更・別名で保存（PUT_RELATIVE / RENAME_FILE）は受け付けない（501）。
 */
require_once __DIR__ . '/../utils/OfficeEdit.php';
require_once __DIR__ . '/../utils/OnlineEditor.php';
require_once __DIR__ . '/../webdav/File.php';
require_once __DIR__ . '/../webdav/Server.php';

class Documents_Wopi_Host
{
    /** URL 中のエントリポイント名 */
    public const ENTRY = 'wopi.php';

    /**
     * Apache から呼ばれる入口
     */
    public static function handle(): void
    {
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $path = (string) parse_url(is_string($requestUri) ? $requestUri : '', PHP_URL_PATH);
        $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
            ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
        $token = isset($_GET['access_token']) && is_string($_GET['access_token']) ? $_GET['access_token'] : '';

        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (is_string($name) && strpos($name, 'HTTP_') === 0 && is_string($value)) {
                $headers[strtolower(str_replace('_', '-', substr($name, 5)))] = $value;
            }
        }

        if (!ini_get('safe_mode')) {
            @set_time_limit(0);
        }
        while (ob_get_level()) {
            ob_end_clean();
        }

        $body = fopen('php://input', 'rb');
        $response = (new self())->process($method, $path, $headers, $body !== false ? $body : '', $token);
        $response->send();
    }

    /**
     * リクエストを処理して応答を返す（テストからも呼ぶ）
     *
     * @param array<string, string> $headers 小文字のヘッダー名 => 値
     * @param resource|string $body
     */
    public function process(string $method, string $path, array $headers, $body, string $token): Documents_Wopi_Response
    {
        $route = self::parsePath($path);
        if ($route === null) {
            return Documents_Wopi_Response::status(404);
        }
        $tokenInfo = Documents_OfficeEdit::resolveToken($token);
        if ($tokenInfo === null || $tokenInfo['notesid'] !== $route['notesid']) {
            return Documents_Wopi_Response::status(401);
        }
        if (!Documents_WebDav_Server::initUser($tokenInfo['userid'])) {
            return Documents_Wopi_Response::status(401);
        }
        try {
            $file = new Documents_WebDav_File($route['notesid']);
        } catch (Sabre\DAV\Exception\NotFound $e) {
            return Documents_Wopi_Response::status(404);
        }
        if (!Documents_OnlineEditor::isEditableFormat($file->getName())) {
            return Documents_Wopi_Response::status(404);
        }
        $file->setChangeReason('LBL_VERSION_BROWSER_EDIT');
        $file->setAccessVia('online_editor');

        $override = strtoupper($headers['x-wopi-override'] ?? '');
        try {
            if ($route['contents']) {
                if ($method === 'GET') {
                    return $this->getFile($file);
                }
                if ($method === 'POST' && ($override === 'PUT' || $override === '')) {
                    return $this->putFile($file, $tokenInfo, $headers, $body);
                }
                return Documents_Wopi_Response::status(405);
            }
            if ($method === 'GET') {
                return $this->checkFileInfo($file, $tokenInfo);
            }
            if ($method !== 'POST') {
                return Documents_Wopi_Response::status(405);
            }
            $lock = $headers['x-wopi-lock'] ?? '';
            switch ($override) {
                case 'LOCK':
                    if (isset($headers['x-wopi-oldlock'])) {
                        return $this->unlockAndRelock($file, $tokenInfo, $headers['x-wopi-oldlock'], $lock);
                    }
                    return $this->lock($file, $tokenInfo, $lock);
                case 'GET_LOCK':
                    return $this->getLock($route['notesid']);
                case 'REFRESH_LOCK':
                    return $this->refreshLock($route['notesid'], $lock);
                case 'UNLOCK':
                    return $this->unlock($route['notesid'], $lock);
                default:
                    return Documents_Wopi_Response::status(501);
            }
        } catch (Sabre\DAV\Exception\Forbidden $e) {
            return Documents_Wopi_Response::status(403);
        } catch (Sabre\DAV\Exception\InsufficientStorage $e) {
            return Documents_Wopi_Response::status(413);
        } catch (Sabre\DAV\Exception\NotFound $e) {
            return Documents_Wopi_Response::status(404);
        } catch (Throwable $e) {
            self::logError('Documents WOPI failed for record ' . $route['notesid'] . ': ' . $e->getMessage());
            return Documents_Wopi_Response::status(500);
        }
    }

    /**
     * wopi.php/files/<ID>[/contents] を分解する
     *
     * @return array{notesid: int, contents: bool}|null
     */
    public static function parsePath(string $path): ?array
    {
        $marker = '/' . self::ENTRY . '/files/';
        $pos = strpos($path, $marker);
        if ($pos === false) {
            return null;
        }
        $rest = substr($path, $pos + strlen($marker));
        if (!preg_match('#^([1-9][0-9]*)(/contents)?/?$#', $rest, $m)) {
            return null;
        }
        return ['notesid' => (int) $m[1], 'contents' => !empty($m[2])];
    }

    /**
     * @param array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string} $tokenInfo
     */
    private function checkFileInfo(Documents_WebDav_File $file, array $tokenInfo): Documents_Wopi_Response
    {
        $notesId = $tokenInfo['notesid'];
        if (!Users_Privileges_Model::isPermitted('Documents', 'DetailView', $notesId)
                || !Documents_FolderPermission::canAccessDocument($notesId)) {
            return Documents_Wopi_Response::status(401);
        }
        $canWrite = Users_Privileges_Model::isPermitted('Documents', 'EditView', $notesId)
            && Documents_FolderPermission::canEditDocument($notesId)
            // デスクトップ版 Office で編集中なら、ブラウザでは読み取り専用にする
            && self::lockState($notesId)['type'] !== 'other';

        $user = Users_Record_Model::getCurrentUserModel();
        return Documents_Wopi_Response::json([
            'BaseFileName' => $file->getName(),
            'Size' => $file->getSize(),
            'Version' => $file->getVersionId(),
            'LastModifiedTime' => self::formatTime($file->getFileModifiedTime()),
            'OwnerId' => (string) $this->ownerId($notesId),
            'UserId' => (string) $tokenInfo['userid'],
            'UserFriendlyName' => trim(decode_html((string) $user->get('last_name')) . ' '
                . decode_html((string) $user->get('first_name'))),
            'UserCanWrite' => $canWrite,
            'ReadOnly' => !$canWrite,
            'SupportsUpdate' => true,
            'SupportsLocks' => true,
            'SupportsGetLock' => true,
            'SupportsRename' => false,
            'UserCanRename' => false,
            'UserCanNotWriteRelative' => true,
            'PostMessageOrigin' => self::siteOrigin(),
        ]);
    }

    private function getFile(Documents_WebDav_File $file): Documents_Wopi_Response
    {
        $handle = $file->get();
        return new Documents_Wopi_Response(200, [
            'Content-Type' => 'application/octet-stream',
            'X-WOPI-ItemVersion' => $file->getVersionId(),
        ], $handle);
    }

    /**
     * @param array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string} $tokenInfo
     * @param array<string, string> $headers
     * @param resource|string $body
     */
    private function putFile(Documents_WebDav_File $file, array $tokenInfo, array $headers, $body): Documents_Wopi_Response
    {
        $notesId = $tokenInfo['notesid'];
        $state = self::lockState($notesId);
        $lock = $headers['x-wopi-lock'] ?? '';
        if ($state['type'] === 'other' || ($state['type'] === 'wopi' && $state['lock'] !== $lock)) {
            return self::lockConflict($state);
        }

        // 編集中に画面からファイルが差し替えられていたら、黙って上書きしない
        $knownTime = $headers['x-cool-wopi-timestamp'] ?? ($headers['x-lool-wopi-timestamp'] ?? '');
        $forceSave = strtolower($headers['x-cool-wopi-forcesave'] ?? ($headers['x-lool-wopi-forcesave'] ?? '')) === 'true';
        if ($knownTime !== '' && !$forceSave) {
            $known = strtotime($knownTime);
            if ($known !== false && $known !== $file->getFileModifiedTime()) {
                return Documents_Wopi_Response::json(['COOLStatusCode' => 1010, 'LOOLStatusCode' => 1010], 409);
            }
        }

        $file->put($body);
        if ($state['type'] === 'wopi') {
            // 保存できたのは編集中の印。ロックを今から延ばす
            self::refreshLockRow($notesId, $lock);
        }

        $saved = new Documents_WebDav_File($notesId);
        return Documents_Wopi_Response::json(
            ['LastModifiedTime' => self::formatTime($saved->getFileModifiedTime())],
            200,
            ['X-WOPI-ItemVersion' => $saved->getVersionId()]
        );
    }

    /**
     * @param array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string} $tokenInfo
     */
    private function lock(Documents_WebDav_File $file, array $tokenInfo, string $lock): Documents_Wopi_Response
    {
        if (!self::isValidLock($lock)) {
            return Documents_Wopi_Response::status(400);
        }
        if (!$this->canWrite($tokenInfo['notesid'])) {
            return Documents_Wopi_Response::status(401);
        }
        $state = self::lockState($tokenInfo['notesid']);
        if ($state['type'] === 'none') {
            self::insertLock($file, $tokenInfo, $lock);
            return self::okWithVersion($file);
        }
        if ($state['type'] === 'wopi' && $state['lock'] === $lock) {
            self::refreshLockRow($tokenInfo['notesid'], $lock);
            return self::okWithVersion($file);
        }
        return self::lockConflict($state);
    }

    /**
     * @param array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string} $tokenInfo
     */
    private function unlockAndRelock(Documents_WebDav_File $file, array $tokenInfo, string $oldLock, string $lock): Documents_Wopi_Response
    {
        if (!self::isValidLock($lock)) {
            return Documents_Wopi_Response::status(400);
        }
        $state = self::lockState($tokenInfo['notesid']);
        if ($state['type'] !== 'wopi' || $state['lock'] !== $oldLock) {
            return self::lockConflict($state);
        }
        self::deleteLockRow($tokenInfo['notesid'], $oldLock);
        self::insertLock($file, $tokenInfo, $lock);
        return self::okWithVersion($file);
    }

    private function getLock(int $notesId): Documents_Wopi_Response
    {
        $state = self::lockState($notesId);
        return new Documents_Wopi_Response(200, ['X-WOPI-Lock' => $state['type'] === 'wopi' ? $state['lock'] : '']);
    }

    private function refreshLock(int $notesId, string $lock): Documents_Wopi_Response
    {
        $state = self::lockState($notesId);
        if ($state['type'] !== 'wopi' || $state['lock'] !== $lock) {
            return self::lockConflict($state);
        }
        self::refreshLockRow($notesId, $lock);
        return Documents_Wopi_Response::status(200);
    }

    private function unlock(int $notesId, string $lock): Documents_Wopi_Response
    {
        $state = self::lockState($notesId);
        if ($state['type'] !== 'wopi' || $state['lock'] !== $lock) {
            return self::lockConflict($state);
        }
        self::deleteLockRow($notesId, $lock);
        return Documents_Wopi_Response::status(200);
    }

    private function canWrite(int $notesId): bool
    {
        return Users_Privileges_Model::isPermitted('Documents', 'EditView', $notesId)
            && Documents_FolderPermission::canEditDocument($notesId);
    }

    /**
     * いまのロック
     *
     * type: none（ロック無し）/ wopi（ブラウザでの編集）/ other（デスクトップ版 Office での編集）
     *
     * @return array{type: string, lock: string}
     */
    public static function lockState(int $notesId): array
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT token, owner FROM vtiger_notes_webdav_locks
            WHERE notesid = ? AND (timeout = 0 OR created + timeout > ?)
            ORDER BY created DESC",
            [$notesId, time()]
        );
        $count = $result !== false ? $db->num_rows($result) : 0;
        $state = ['type' => 'none', 'lock' => ''];
        for ($i = 0; $i < $count; $i++) {
            $token = (string) $db->query_result($result, $i, 'token');
            if (strpos($token, Documents_OnlineEditor::LOCK_TOKEN_PREFIX) !== 0) {
                // デスクトップ版のロックが 1 つでもあれば、そちらが優先
                return ['type' => 'other', 'lock' => ''];
            }
            if ($state['type'] === 'none') {
                $state = ['type' => 'wopi', 'lock' => decode_html((string) $db->query_result($result, $i, 'owner'))];
            }
        }
        return $state;
    }

    /**
     * @param array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string} $tokenInfo
     */
    private static function insertLock(Documents_WebDav_File $file, array $tokenInfo, string $lock): void
    {
        $db = PearDatabase::getInstance();
        $notesId = $tokenInfo['notesid'];
        // 期限切れの自分たちのロックが残っていると token の一意制約に当たるため消しておく
        self::deleteLockRow($notesId, $lock);
        $db->pquery(
            "INSERT INTO vtiger_notes_webdav_locks
                (notesid, uri, token, owner, scope, depth, timeout, created, userid)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$notesId, $notesId . '/' . $file->getName(), self::lockToken($notesId, $lock), $lock,
                Sabre\DAV\Locks\LockInfo::EXCLUSIVE, 0, Documents_OnlineEditor::LOCK_TIMEOUT, time(), $tokenInfo['userid']]
        );
        // 編集画面を開いている間はトークンを切らさない
        Documents_OfficeEdit::extendToken($tokenInfo['tokenid'], time() + Documents_OnlineEditor::LOCK_TIMEOUT + 60);
    }

    private static function refreshLockRow(int $notesId, string $lock): void
    {
        PearDatabase::getInstance()->pquery(
            "UPDATE vtiger_notes_webdav_locks SET created = ?, timeout = ? WHERE notesid = ? AND token = ?",
            [time(), Documents_OnlineEditor::LOCK_TIMEOUT, $notesId, self::lockToken($notesId, $lock)]
        );
    }

    private static function deleteLockRow(int $notesId, string $lock): void
    {
        PearDatabase::getInstance()->pquery(
            "DELETE FROM vtiger_notes_webdav_locks WHERE notesid = ? AND token = ?",
            [$notesId, self::lockToken($notesId, $lock)]
        );
    }

    /**
     * WOPI のロック ID を表の token 列（100 文字・全体で一意）に入れる形にする
     */
    public static function lockToken(int $notesId, string $lock): string
    {
        return Documents_OnlineEditor::LOCK_TOKEN_PREFIX . hash('sha256', $notesId . ':' . $lock);
    }

    private static function isValidLock(string $lock): bool
    {
        return $lock !== '' && strlen($lock) <= Documents_OnlineEditor::MAX_LOCK_LENGTH;
    }

    /**
     * @param array{type: string, lock: string} $state
     */
    private static function lockConflict(array $state): Documents_Wopi_Response
    {
        return new Documents_Wopi_Response(409, [
            'X-WOPI-Lock' => $state['type'] === 'wopi' ? $state['lock'] : '',
            'X-WOPI-LockFailureReason' => $state['type'] === 'other'
                ? 'Locked by desktop Office' : ($state['type'] === 'none' ? 'Not locked' : 'Lock mismatch'),
        ]);
    }

    private static function okWithVersion(Documents_WebDav_File $file): Documents_Wopi_Response
    {
        return new Documents_Wopi_Response(200, ['X-WOPI-ItemVersion' => $file->getVersionId()]);
    }

    private function ownerId(int $notesId): int
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery("SELECT smownerid FROM vtiger_crmentity WHERE crmid = ?", [$notesId]);
        return $result !== false && $db->num_rows($result) > 0 ? (int) $db->query_result($result, 0, 'smownerid') : 0;
    }

    public static function formatTime(int $time): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $time);
    }

    /**
     * CRM のオリジン（編集画面が postMessage を送る相手）
     */
    public static function siteOrigin(): string
    {
        $site = isset($GLOBALS['site_URL']) && is_string($GLOBALS['site_URL']) ? $GLOBALS['site_URL'] : '';
        $parts = parse_url($site);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    private static function logError(string $message): void
    {
        global $log;
        if (is_object($log) && method_exists($log, 'error')) {
            $log->error($message);
        }
    }
}

/**
 * WOPI の応答
 */
class Documents_Wopi_Response
{
    /** @var int */
    public $status;

    /** @var array<string, string> */
    public $headers;

    /** @var resource|string */
    public $body;

    /**
     * @param array<string, string> $headers
     * @param resource|string $body
     */
    public function __construct(int $status, array $headers = [], $body = '')
    {
        $this->status = $status;
        $this->headers = $headers;
        $this->body = $body;
    }

    public static function status(int $status): self
    {
        return new self($status);
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     */
    public static function json(array $data, int $status = 200, array $headers = []): self
    {
        return new self(
            $status,
            ['Content-Type' => 'application/json; charset=UTF-8'] + $headers,
            (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * 本文を文字列で返す（テスト用。ファイルの本文は読み切る）
     */
    public function bodyAsString(): string
    {
        if (is_resource($this->body)) {
            $contents = stream_get_contents($this->body);
            fclose($this->body);
            $this->body = $contents !== false ? $contents : '';
        }
        return is_string($this->body) ? $this->body : '';
    }

    public function send(): void
    {
        http_response_code($this->status);
        $headers = $this->headers + Documents_WebDav_Server::securityHeaders();
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if (is_resource($this->body)) {
            fpassthru($this->body);
            fclose($this->body);
        } else {
            echo $this->body;
        }
    }
}
