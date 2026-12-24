<?php

/**
 * ドキュメントを Word / Excel / PowerPoint（デスクトップ版）で直接編集するためのユーティリティ
 *
 * 仕組み（SharePoint / Box の「デスクトップアプリで開く」と同じ）:
 *   1. 詳細画面のボタンが Office の URI スキーム
 *        ms-excel:ofe|u|https://crm.example.com/webdav.php/<トークン>/<docid>/見積.xlsx
 *      を開く
 *   2. PC の Office が起動し、WebDAV（public/webdav.php）でファイルを開く
 *   3. Office で保存すると PUT が届き、通常の保存処理で新しい版として登録される
 *      （版の採番・ハッシュ・監査ログ・電帳法の判定は画面からの差し替えと同じ経路）
 *
 * Office はブラウザのセッション Cookie を引き継げないため、URL に短時間だけ有効な
 * トークンを埋め込む。トークンはユーザー・ドキュメント・有効期限にひも付け、
 * DB には SHA-256 だけを保存する。
 *
 * URL（＝トークン）は Office の「最近使ったファイル」や Web サーバーのアクセスログに残るため、
 * 有効期限は短くし、使われている間だけ延ばす:
 *   - 発行・アクセスのたびに「今から getTokenTtl() 秒」まで延ばす（使われなければすぐ切れる）
 *   - Office が編集中（LOCK を更新し続けている間）はロックの期限まで延ばす
 *   - ただし発行から getTokenMaxLifetime() 秒を超えては延ばさない
 * また、ログアウト・パスワード変更・「編集中を解除」で失効させる。
 */
class Documents_OfficeEdit
{
    /** 使われていないトークンが切れるまでの既定の時間（秒） */
    public const DEFAULT_TOKEN_TTL = 900; // 15分

    /** トークンを延ばせる既定の上限（発行からの秒数） */
    public const DEFAULT_TOKEN_MAX_LIFETIME = 43200; // 12時間

    /** ロック時間（分）を設定するシステム変数（vtiger_parameters） */
    public const PARAMETER_LOCK_MINUTES = 'DOCUMENTS_OFFICE_LOCK_MINUTES';

    /** ロック時間の既定値（分） */
    public const DEFAULT_LOCK_MINUTES = 10;

    /** ロック時間の上限（分）。トークンの上限（12時間）より長くしても意味が無い */
    public const MAX_LOCK_MINUTES = 720;

    /** トークンのバイト数（16進で 64 文字になる） */
    public const TOKEN_BYTES = 32;

    public const APP_WORD = 'word';
    public const APP_EXCEL = 'excel';
    public const APP_POWERPOINT = 'powerpoint';

    /** @var array<string, string> 拡張子 => 編集に使うアプリ */
    private static $extensionMap = [
        // Word
        'doc' => self::APP_WORD, 'docx' => self::APP_WORD, 'docm' => self::APP_WORD,
        'dot' => self::APP_WORD, 'dotx' => self::APP_WORD, 'dotm' => self::APP_WORD,
        'rtf' => self::APP_WORD,
        // Excel
        'xls' => self::APP_EXCEL, 'xlsx' => self::APP_EXCEL, 'xlsm' => self::APP_EXCEL,
        'xlsb' => self::APP_EXCEL, 'xlt' => self::APP_EXCEL, 'xltx' => self::APP_EXCEL,
        'xltm' => self::APP_EXCEL, 'csv' => self::APP_EXCEL,
        // PowerPoint
        'ppt' => self::APP_POWERPOINT, 'pptx' => self::APP_POWERPOINT, 'pptm' => self::APP_POWERPOINT,
        'pps' => self::APP_POWERPOINT, 'ppsx' => self::APP_POWERPOINT, 'ppsm' => self::APP_POWERPOINT,
        'pot' => self::APP_POWERPOINT, 'potx' => self::APP_POWERPOINT, 'potm' => self::APP_POWERPOINT,
    ];

    /** @var array<string, string> 拡張子 => Content-Type */
    private static $mimeTypes = [
        // ブラウザでの編集（Documents_OnlineEditor）で扱うテキスト
        'txt' => 'text/plain',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'docm' => 'application/vnd.ms-word.document.macroEnabled.12',
        'dot' => 'application/msword',
        'dotx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.template',
        'dotm' => 'application/vnd.ms-word.template.macroEnabled.12',
        'rtf' => 'application/rtf',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xlsm' => 'application/vnd.ms-excel.sheet.macroEnabled.12',
        'xlsb' => 'application/vnd.ms-excel.sheet.binary.macroEnabled.12',
        'xlt' => 'application/vnd.ms-excel',
        'xltx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.template',
        'xltm' => 'application/vnd.ms-excel.template.macroEnabled.12',
        'csv' => 'text/csv',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'pptm' => 'application/vnd.ms-powerpoint.presentation.macroEnabled.12',
        'pps' => 'application/vnd.ms-powerpoint',
        'ppsx' => 'application/vnd.openxmlformats-officedocument.presentationml.slideshow',
        'ppsm' => 'application/vnd.ms-powerpoint.slideshow.macroEnabled.12',
        'pot' => 'application/vnd.ms-powerpoint',
        'potx' => 'application/vnd.openxmlformats-officedocument.presentationml.template',
        'potm' => 'application/vnd.ms-powerpoint.template.macroEnabled.12',
    ];

    /** @var array<string, string> アプリ => URI スキーム */
    private static $schemes = [
        self::APP_WORD => 'ms-word',
        self::APP_EXCEL => 'ms-excel',
        self::APP_POWERPOINT => 'ms-powerpoint',
    ];

    /**
     * ファイル名から編集に使う Office アプリを判定する
     *
     * @param string $fileName
     * @return string|null word / excel / powerpoint。対象外なら null
     */
    public static function getApplication($fileName)
    {
        $extension = strtolower((string) pathinfo((string) $fileName, PATHINFO_EXTENSION));
        return isset(self::$extensionMap[$extension]) ? self::$extensionMap[$extension] : null;
    }

    /**
     * Office アプリの URI スキーム（ms-excel 等）を返す
     *
     * @param string $application
     * @return string|null
     */
    public static function getScheme($application)
    {
        return isset(self::$schemes[$application]) ? self::$schemes[$application] : null;
    }

    /**
     * WebDAV で返す Content-Type を拡張子から決める
     *
     * 保存されている filetype はアップロード時にブラウザが送った値で、利用者が自由に決められる。
     * そのまま返すと text/html などを CRM と同じオリジンで表示させられる（XSS）ため使わない。
     *
     * @param string $fileName
     * @return string Office の形式でなければ application/octet-stream
     */
    public static function getMimeType($fileName)
    {
        $extension = strtolower((string) pathinfo((string) $fileName, PATHINFO_EXTENSION));
        return self::$mimeTypes[$extension] ?? 'application/octet-stream';
    }

    /**
     * 使われていないトークンが切れるまでの時間（秒）
     *
     * config.customize.php の $documents_webdav_token_ttl で変更できる。
     *
     * @return int
     */
    public static function getTokenTtl()
    {
        return self::configuredSeconds('documents_webdav_token_ttl', self::DEFAULT_TOKEN_TTL);
    }

    /**
     * トークンを延ばせる上限（発行からの秒数）
     *
     * config.customize.php の $documents_webdav_token_max_lifetime で変更できる。
     *
     * @return int
     */
    public static function getTokenMaxLifetime()
    {
        return max(
            self::getTokenTtl(),
            self::configuredSeconds('documents_webdav_token_max_lifetime', self::DEFAULT_TOKEN_MAX_LIFETIME)
        );
    }

    /**
     * Office のロック時間（秒）
     *
     * システム変数 DOCUMENTS_OFFICE_LOCK_MINUTES（分）で変更できる。
     * Office は開いている間ロックを更新し続け、保存してもこの時間だけ延びる。
     * 更新が止まる（Office の異常終了・PC のスリープなど）とこの時間で外れる。
     * 未設定・0 以下・数値でない場合は既定値（10分）、上限（720分）を超える場合は上限にする。
     *
     * @return int
     */
    public static function getLockTimeout()
    {
        $minutes = self::DEFAULT_LOCK_MINUTES;
        try {
            $value = Settings_Parameters_Record_Model::getParameterValue(
                self::PARAMETER_LOCK_MINUTES,
                (string) self::DEFAULT_LOCK_MINUTES
            );
            if (is_numeric($value) && (int) $value > 0) {
                $minutes = min((int) $value, self::MAX_LOCK_MINUTES);
            }
        } catch (Throwable $e) {
            // システム変数を読めなくても、既定値で動かす
        }
        return $minutes * 60;
    }

    /**
     * 設定値（秒）を読む。未設定・不正な値なら既定値
     */
    private static function configuredSeconds(string $name, int $default): int
    {
        $configured = $GLOBALS[$name] ?? 0;
        $configured = is_numeric($configured) ? (int) $configured : 0;
        return $configured > 0 ? $configured : $default;
    }

    /**
     * トークンを発行する
     *
     * @param int $notesId
     * @param int $userId
     * @return array{token: string, expires_at: string}
     */
    public static function issueToken($notesId, $userId)
    {
        $db = PearDatabase::getInstance();
        self::purgeExpiredTokens();

        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $now = time();
        $expiresAt = date('Y-m-d H:i:s', $now + self::getTokenTtl());

        $db->pquery(
            "INSERT INTO vtiger_notes_webdav_tokens (token_hash, notesid, userid, created_at, expires_at)
            VALUES (?, ?, ?, ?, ?)",
            [hash('sha256', $token), (int) $notesId, (int) $userId, date('Y-m-d H:i:s', $now), $expiresAt]
        );

        return ['token' => $token, 'expires_at' => $expiresAt];
    }

    /**
     * トークンを検証して、ひも付くドキュメントとユーザーを返す
     *
     * @param string $token
     * @return array{tokenid: int, notesid: int, userid: int, created_at: string, expires_at: string}|null 無効・期限切れなら null
     */
    public static function resolveToken($token)
    {
        $token = (string) $token;
        if (!preg_match('/^[0-9a-f]{' . (self::TOKEN_BYTES * 2) . '}$/', $token)) {
            return null;
        }
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT tokenid, notesid, userid, created_at, expires_at FROM vtiger_notes_webdav_tokens
            WHERE token_hash = ? AND expires_at > ?",
            [hash('sha256', $token), date('Y-m-d H:i:s')]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            return null;
        }
        return [
            'tokenid' => (int) $db->query_result($result, 0, 'tokenid'),
            'notesid' => (int) $db->query_result($result, 0, 'notesid'),
            'userid' => (int) $db->query_result($result, 0, 'userid'),
            'created_at' => (string) $db->query_result($result, 0, 'created_at'),
            'expires_at' => (string) $db->query_result($result, 0, 'expires_at'),
        ];
    }

    /**
     * トークンの期限を延ばす（縮めはしない）
     *
     * 発行から getTokenMaxLifetime() 秒を超えては延ばさない。
     *
     * @param int $tokenId
     * @param int $until 延ばしたい期限（UNIX 時刻）
     */
    public static function extendToken($tokenId, $until): void
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT created_at, expires_at FROM vtiger_notes_webdav_tokens WHERE tokenid = ?",
            [(int) $tokenId]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            return;
        }
        $createdAt = strtotime((string) $db->query_result($result, 0, 'created_at'));
        $expiresAt = strtotime((string) $db->query_result($result, 0, 'expires_at'));
        if ($createdAt === false || $expiresAt === false) {
            return;
        }
        $until = min((int) $until, $createdAt + self::getTokenMaxLifetime());
        if ($until <= $expiresAt) {
            return;
        }
        $db->pquery(
            "UPDATE vtiger_notes_webdav_tokens SET expires_at = ? WHERE tokenid = ?",
            [date('Y-m-d H:i:s', $until), (int) $tokenId]
        );
    }

    /**
     * 使われたトークンの期限を「今から getTokenTtl() 秒」まで延ばす
     *
     * @param int $tokenId
     */
    public static function touchToken($tokenId): void
    {
        self::extendToken($tokenId, time() + self::getTokenTtl());
    }

    /**
     * ユーザーのトークンをすべて失効させる（ログアウト・パスワード変更時）
     *
     * Office で開いたままのファイルも、以降は CRM へ保存できなくなる。
     *
     * @param int $userId
     */
    public static function revokeUserTokens($userId): void
    {
        $db = PearDatabase::getInstance();
        $db->pquery("DELETE FROM vtiger_notes_webdav_tokens WHERE userid = ?", [(int) $userId]);
    }

    /**
     * ログアウト・パスワード変更時にトークンを失効させる（失敗しても本来の処理は止めない）
     *
     * テーブル作成前（マイグレーション前）でも呼ばれるため、エラーは握りつぶす。
     *
     * @param int $userId
     */
    public static function revokeUserTokensQuietly($userId): void
    {
        try {
            $db = PearDatabase::getInstance();
            $dieOnError = $db->dieOnError;
            $db->dieOnError = false;
            try {
                self::revokeUserTokens($userId);
            } finally {
                $db->dieOnError = $dieOnError;
            }
        } catch (Throwable $e) {
            // ログアウト・パスワード変更そのものは続ける
        }
    }

    /**
     * 期限切れのトークンと、タイムアウトしたロックを削除する
     */
    public static function purgeExpiredTokens(): void
    {
        $db = PearDatabase::getInstance();
        $db->pquery("DELETE FROM vtiger_notes_webdav_tokens WHERE expires_at <= ?", [date('Y-m-d H:i:s')]);
        $db->pquery("DELETE FROM vtiger_notes_webdav_locks WHERE timeout > 0 AND created + timeout <= ?", [time()]);
    }

    /**
     * WebDAV の URL を組み立てる
     *
     * @param string $token
     * @param int $notesId
     * @param string $fileName
     * @return string
     */
    public static function buildWebDavUrl($token, $notesId, $fileName)
    {
        global $site_URL;
        return rtrim((string) $site_URL, '/') . '/webdav.php/' . $token . '/' . (int) $notesId
            . '/' . rawurlencode((string) $fileName);
    }

    /**
     * Office で編集するための URI（ms-excel:ofe|u|https://...）を組み立てる
     *
     * @param string $application
     * @param string $webDavUrl
     * @return string
     */
    public static function buildOfficeUri($application, $webDavUrl)
    {
        return self::getScheme($application) . ':ofe|u|' . $webDavUrl;
    }

    /**
     * site_URL が HTTPS かどうか
     *
     * Windows の WebDAV クライアントは HTTP を嫌うため、実運用では HTTPS が必須。
     *
     * @return bool
     */
    public static function isSecureSite()
    {
        global $site_URL;
        return stripos((string) $site_URL, 'https://') === 0;
    }

    /**
     * 有効なロック（Office で編集中）を返す
     *
     * @param int $notesId
     * @return array{lockid: int, userid: int, user_name: string, owner: string, locked_at: string, expires_at: string|null}|null
     */
    public static function getActiveLock($notesId)
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT l.lockid, l.userid, l.owner, l.created, l.timeout,
                u.last_name, u.first_name
            FROM vtiger_notes_webdav_locks l
            LEFT JOIN vtiger_users u ON u.id = l.userid
            WHERE l.notesid = ? AND (l.timeout = 0 OR l.created + l.timeout > ?)
            ORDER BY l.created DESC",
            [(int) $notesId, time()]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            return null;
        }
        $row = $db->query_result_rowdata($result, 0);
        $created = (int) $row['created'];
        $timeout = (int) $row['timeout'];
        return [
            'lockid' => (int) $row['lockid'],
            'userid' => (int) $row['userid'],
            'user_name' => trim(decode_html($row['last_name']) . ' ' . decode_html($row['first_name'])),
            'owner' => decode_html((string) $row['owner']),
            'locked_at' => date('Y-m-d H:i:s', $created),
            'expires_at' => $timeout > 0 ? date('Y-m-d H:i:s', $created + $timeout) : null,
        ];
    }

    /**
     * ロックを解除できるか（ロックした本人か管理者）
     *
     * Office が異常終了するとロックがタイムアウトまで残り、画面からの差し替えが
     * できなくなるため、本人と管理者には手動での解除を許す。
     *
     * @param array{userid: int}|null $lock getActiveLock() の戻り値
     * @param Users_Record_Model $user
     * @return bool
     */
    public static function canReleaseLock($lock, $user)
    {
        if (empty($lock)) {
            return false;
        }
        return (int) $lock['userid'] === (int) $user->getId() || $user->isAdminUser();
    }

    /**
     * 画面に出すロック情報（Office で編集中か）を返す
     *
     * @param int $notesId
     * @param Users_Record_Model $user 画面を見ているユーザー
     * @return array{user_name: string, locked_at: string, expires_at: string|null, is_mine: bool, can_release: bool}|null
     */
    public static function describeLock($notesId, $user)
    {
        $lock = self::getActiveLock($notesId);
        if ($lock === null) {
            return null;
        }
        return [
            // Office が LOCK で送る owner（Windows のユーザー名など）より CRM のユーザー名を優先する
            'user_name' => $lock['user_name'] !== '' ? $lock['user_name'] : $lock['owner'],
            'locked_at' => $lock['locked_at'],
            'expires_at' => $lock['expires_at'],
            'is_mine' => (int) $lock['userid'] === (int) $user->getId(),
            'can_release' => self::canReleaseLock($lock, $user),
        ];
    }

    /**
     * ドキュメントのロックをすべて解除し、ロックしていた人のこの文書のトークンも失効させる
     *
     * トークンを残すと、解除したあとも Office（や URL を知る人）からロック無しで
     * 保存できてしまうため、合わせて失効させる。
     *
     * @param int $notesId
     */
    public static function releaseLocks($notesId): void
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT DISTINCT userid FROM vtiger_notes_webdav_locks WHERE notesid = ?",
            [(int) $notesId]
        );
        $userIds = [];
        for ($i = 0; $result !== false && $i < $db->num_rows($result); $i++) {
            $userIds[] = (int) $db->query_result($result, $i, 'userid');
        }
        $db->pquery("DELETE FROM vtiger_notes_webdav_locks WHERE notesid = ?", [(int) $notesId]);
        if ($userIds !== []) {
            $db->pquery(
                "DELETE FROM vtiger_notes_webdav_tokens WHERE notesid = ? AND userid IN ("
                    . implode(',', array_fill(0, count($userIds), '?')) . ")",
                array_merge([(int) $notesId], $userIds)
            );
        }
    }
}
