<?php

/**
 * ブラウザでの編集（WOPI で編集サーバーとつなぐ）
 *
 * F-RevoCRM は WOPI の窓口（public/wopi.php）だけを持ち、編集画面は別に立てた
 * 編集サーバー（Collabora Online・ONLYOFFICE Docs など WOPI に対応したもの）が出す。
 * 編集サーバーは同梱しない。システム変数 DOCUMENTS_ONLINE_EDITOR_URL が空なら機能は無効。
 *
 * 同時編集は編集サーバーが行う。同じファイル（WOPISrc）を開いた人は同じ編集画面に入る。
 * CRM はファイルを渡し、保存を受け取り（新しい版として登録）、ロックを管理する。
 *
 * トークン・ロックはデスクトップ版 Office での編集（WebDAV）と同じ表を使う。
 * そのため、ブラウザで編集している間はデスクトップ版 Office は読み取り専用になり、逆も同じ。
 */
require_once __DIR__ . '/OfficeEdit.php';

class Documents_OnlineEditor
{
    /** 編集サーバーの URL（例: https://office.example.com）。空なら無効 */
    public const PARAMETER_EDITOR_URL = 'DOCUMENTS_ONLINE_EDITOR_URL';

    /** 編集サーバーから見た CRM の URL。空なら $site_URL */
    public const PARAMETER_WOPI_URL = 'DOCUMENTS_ONLINE_EDITOR_WOPI_URL';

    /** WOPI のロックの期限（秒）。WOPI の仕様で 30 分 */
    public const LOCK_TIMEOUT = 1800;

    /** WOPI のロックを vtiger_notes_webdav_locks.token に入れるときの接頭辞 */
    public const LOCK_TOKEN_PREFIX = 'wopi:';

    /** WOPI のロック ID の最大長（WOPI の仕様） */
    public const MAX_LOCK_LENGTH = 1024;

    /**
     * Office の形式のほかに、ブラウザで編集できるテキストの拡張子
     *
     * デスクトップ版 Office（WebDAV）では開かない。ブラウザでの編集だけ。
     */
    public const TEXT_EXTENSIONS = ['txt'];

    /** @var array<string, string>|null 拡張子 => 編集画面の URL（discovery の urlsrc） */
    private static $actions = null;

    /**
     * 編集サーバーの URL（末尾の / なし）。未設定なら ''
     */
    public static function getEditorUrl(): string
    {
        return rtrim(self::parameter(self::PARAMETER_EDITOR_URL), '/');
    }

    public static function isEnabled(): bool
    {
        return self::getEditorUrl() !== '';
    }

    /**
     * ブラウザで編集できる形式か（Office の形式かテキスト）
     *
     * 実際に開けるかは編集サーバーの対応表（discovery）でも確かめる（getEditActionUrl）。
     */
    public static function isEditableFormat(string $fileName): bool
    {
        return Documents_OfficeEdit::getApplication($fileName) !== null || self::isTextFile($fileName);
    }

    public static function isTextFile(string $fileName): bool
    {
        return in_array(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)), self::TEXT_EXTENSIONS, true);
    }

    /**
     * 編集サーバーから見た CRM の URL（末尾の / あり）
     */
    public static function getWopiBaseUrl(): string
    {
        $url = self::parameter(self::PARAMETER_WOPI_URL);
        if ($url === '') {
            $url = isset($GLOBALS['site_URL']) && is_string($GLOBALS['site_URL']) ? $GLOBALS['site_URL'] : '';
        }
        return rtrim($url, '/') . '/';
    }

    /**
     * WOPI のファイルの URL（WOPISrc）
     */
    public static function buildWopiSrc(int $notesId): string
    {
        return self::getWopiBaseUrl() . 'wopi.php/files/' . $notesId;
    }

    /**
     * そのファイル名をブラウザで編集できる編集画面の URL（WOPISrc 付き）。編集できなければ null
     */
    public static function getEditActionUrl(string $fileName, int $notesId): ?string
    {
        if (!self::isEditableFormat($fileName)) {
            return null;
        }
        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $actions = self::getEditActions();
        if (!isset($actions[$extension])) {
            return null;
        }
        return self::appendWopiSrc($actions[$extension], self::buildWopiSrc($notesId));
    }

    /**
     * discovery の urlsrc に WOPISrc を付ける
     *
     * urlsrc は「…?」や「…?<ui=UI_LLCC&>」のように、後ろに引数を足す形で返ってくる。
     * <…> は任意の引数の書式なので取り除く。
     */
    public static function appendWopiSrc(string $urlSrc, string $wopiSrc): string
    {
        $url = (string) preg_replace('/<[^>]*>/', '', $urlSrc);
        $separator = strpos($url, '?') === false ? '?' : (preg_match('/[?&]$/', $url) ? '' : '&');
        return $url . $separator . 'WOPISrc=' . rawurlencode($wopiSrc);
    }

    /**
     * 編集サーバーの discovery を読み、拡張子ごとの編集画面の URL を返す
     *
     * @return array<string, string>
     */
    public static function getEditActions(): array
    {
        if (self::$actions !== null) {
            return self::$actions;
        }
        self::$actions = [];
        $editorUrl = self::getEditorUrl();
        if ($editorUrl === '') {
            return [];
        }
        $context = stream_context_create(['http' => ['timeout' => 5, 'ignore_errors' => false]]);
        $xml = @file_get_contents($editorUrl . '/hosting/discovery', false, $context);
        if ($xml === false || $xml === '') {
            self::logError('Documents online editor: discovery could not be loaded from ' . $editorUrl);
            return [];
        }
        $actions = self::parseDiscovery($xml);
        self::$actions = $actions;
        return $actions;
    }

    /**
     * discovery の XML から、拡張子 => 編集（name="edit"）の urlsrc を取り出す
     *
     * @return array<string, string>
     */
    public static function parseDiscovery(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            return [];
        }
        $actions = [];
        foreach ($doc->xpath('//action[@name="edit"]') ?: [] as $action) {
            $extension = strtolower((string) $action['ext']);
            $urlSrc = (string) $action['urlsrc'];
            if ($extension !== '' && $urlSrc !== '' && !isset($actions[$extension])) {
                $actions[$extension] = $urlSrc;
            }
        }
        return $actions;
    }

    /**
     * 編集画面に渡すトークンを発行する
     *
     * 編集サーバーは開いている間、保存とロックの更新のときにしか CRM を呼ばない。
     * 呼ばれない間に切れないよう、トークンの上限（既定 12 時間）まで延ばしておく。
     *
     * @return array{token: string, expires_at: int}
     */
    public static function issueToken(int $notesId, int $userId): array
    {
        $issued = Documents_OfficeEdit::issueToken($notesId, $userId);
        $info = Documents_OfficeEdit::resolveToken($issued['token']);
        if ($info === null) {
            throw new RuntimeException('Token could not be issued');
        }
        Documents_OfficeEdit::extendToken($info['tokenid'], time() + Documents_OfficeEdit::getTokenMaxLifetime());
        $info = Documents_OfficeEdit::resolveToken($issued['token']);
        $expiresAt = $info !== null ? (int) strtotime($info['expires_at']) : time();
        return ['token' => $issued['token'], 'expires_at' => $expiresAt];
    }

    /**
     * URL のオリジン（scheme://host[:port]）。取り出せなければ ''
     */
    public static function origin(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }
        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /**
     * CRM の言語（ja_jp）を編集サーバーの言語（ja）にする
     */
    public static function editorLanguage(string $language): string
    {
        $parts = explode('_', strtolower($language));
        if ($parts[0] === '') {
            return 'en-US';
        }
        if ($parts[0] === 'en') {
            return 'en-US';
        }
        return $parts[0];
    }

    private static function parameter(string $key): string
    {
        try {
            $value = Settings_Parameters_Record_Model::getParameterValue($key, '');
        } catch (Throwable $e) {
            return '';
        }
        return is_string($value) ? trim($value) : '';
    }

    private static function logError(string $message): void
    {
        global $log;
        if (is_object($log) && method_exists($log, 'error')) {
            $log->error($message);
        }
    }
}
