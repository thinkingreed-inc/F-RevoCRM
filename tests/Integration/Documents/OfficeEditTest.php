<?php

namespace Tests\Integration\Documents;

use Documents_OfficeEdit;
use Documents_WebDav_File;
use Documents_WebDav_LockBackend;
use Exception;
use Migration20261209100000_CreateDocumentsWebdavTables as WebDavMigration;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Locks\LockInfo;
use Tests\Support\DocumentsTestCase;
use Tests\Support\OfficeEditFixtures;
use Vtiger_Record_Model;

require_once dirname(__DIR__, 3) . '/tests/Support/DocumentsTestCase.php';
require_once dirname(__DIR__, 3) . '/tests/Support/OfficeEditFixtures.php';

/**
 * Word / Excel / PowerPoint（デスクトップ版）での直接編集（WebDAV）
 *
 * 仕様:
 * - トークン
 *   - 発行したトークンでドキュメント・ユーザーが引ける。DB には SHA-256 だけを残す
 *   - 期限切れ・形式違い・存在しないトークンは引けない
 *   - 発行時に期限切れのトークン・タイムアウトしたロックを掃除する
 *   - 発行直後の期限は「今から TTL（既定 15 分）」。使われるたびに「今から TTL」まで延びる
 *   - LOCK（Office で編集中）の間はロックの期限 + 60 秒まで延びる
 *   - 期限は縮めない。発行から上限（既定 12 時間）を超えては延ばさない
 *   - ログアウト・パスワード変更でそのユーザーのトークンを、
 *     「編集中を解除」でロックしていた人のその文書のトークンを失効させる（他の人・他の文書は残す）
 * - WebDAV の Content-Type は保存されている filetype ではなく拡張子から決める（XSS 対策）
 * - ロック（sabre/dav のバックエンド）
 *   - ドキュメント単位で持つ。別ユーザー（別トークン）から見ても同じロックが見える
 *   - 別ドキュメントのロックは見えない。タイムアウトしたロックは見えない
 *   - ロック時間はシステム変数 DOCUMENTS_OFFICE_LOCK_MINUTES（分）。既定 10 分、上限 720 分。
 *     未設定・0 以下・数値でなければ既定値。Office の要求がそれより長ければ（無期限も）ロック時間にする
 *   - 保存（PUT）に成功したら、保存した人のまだ切れていないロックを今からロック時間だけ延ばす。
 *     失敗した保存・他人のロック・切れたロック・他の文書のロックは延ばさない
 *   - 同じトークンでの LOCK は更新（行を増やさない）。UNLOCK で消える
 * - 画面への表示: 本人か、解除できるか（本人・管理者のみ）
 * - 保存
 *   - Office で編集中は画面からのファイル差し替えを止める。項目値だけの更新は止めない
 *   - Office（WebDAV）からの PUT は新しい版として登録され、変更理由・監査ログに Office 経由と残る
 *   - 内容が同じなら版を増やさない。空の PUT は版にしない
 *   - 参照のみのフォルダのドキュメントには PUT できない
 */
final class OfficeEditTest extends DocumentsTestCase
{
    use OfficeEditFixtures;

    /** テストで作ったフォルダ */
    private bool $usesFolders = false;

    /** テスト前のロック時間のシステム変数（無ければ null） */
    private ?string $savedLockMinutes = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $root = dirname(__DIR__, 3);
        require_once $root . '/modules/Documents/utils/OfficeEdit.php';
        require_once $root . '/modules/Documents/utils/FolderPermission.php';
        require_once $root . '/modules/Documents/webdav/LockBackend.php';
        require_once $root . '/modules/Documents/webdav/File.php';
        require_once $root . '/modules/Documents/webdav/Server.php';
        require_once $root . '/modules/Settings/Parameters/models/Record.php';

        // 添付ファイル名の検査（sanitizeUploadFileName）が使う。PHPUnit は bootstrap の
        // config.inc.php を関数の中で読むため、グローバルに入っていない
        if (!isset($GLOBALS['upload_badext']) || !is_array($GLOBALS['upload_badext'])) {
            $GLOBALS['upload_badext'] = ['php', 'php3', 'php4', 'php5', 'pl', 'cgi', 'py', 'asp', 'cfm', 'js',
                'vbs', 'html', 'htm', 'exe', 'bin', 'bat', 'sh', 'dll', 'phps', 'phtml', 'xhtml', 'rb', 'msi',
                'jsp', 'shtml', 'sth', 'shtm'];
        }

        // テスト用 DB にテーブルが無ければ作る（既にあれば何もしない）
        require_once $root . '/setup/migration/scripts/20261209100000_create_documents_webdav_tables.php';
        ob_start();
        (new WebDavMigration())->process();
        ob_end_clean();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $result = $this->db->pquery('SELECT `value` FROM vtiger_parameters WHERE `key` = ?', [Documents_OfficeEdit::PARAMETER_LOCK_MINUTES]);
        $this->savedLockMinutes = ($result !== false && $this->db->num_rows($result) > 0)
            ? (string) $this->db->query_result($result, 0, 'value') : null;
        // 既定値（10分）で動かす
        $this->setLockMinutes('10');
    }

    protected function tearDown(): void
    {
        $this->setLockMinutes($this->savedLockMinutes);
        $this->cleanWebDav();
        $this->cleanAttachments();
        if ($this->usesFolders) {
            $this->cleanFolders();
        }
        $_FILES = [];
        parent::tearDown();
    }

    // ---- トークン -------------------------------------------------------

    public function test_発行したトークンでドキュメントとユーザーが引ける(): void
    {
        $notesId = $this->createDocument('OfficeToken');

        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $resolved = Documents_OfficeEdit::resolveToken($issued['token']);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $issued['token']);
        $this->assertSame($notesId, $resolved['notesid']);
        $this->assertSame(self::ADMIN_USER_ID, $resolved['userid']);
        $this->assertSame($issued['expires_at'], $resolved['expires_at']);
    }

    public function test_トークンそのものはDBに残さない(): void
    {
        $notesId = $this->createDocument('OfficeTokenHash');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);

        $result = $this->db->pquery(
            'SELECT token_hash FROM vtiger_notes_webdav_tokens WHERE notesid = ?',
            [$notesId]
        );
        $this->assertSame(1, $this->db->num_rows($result));
        $this->assertSame(
            hash('sha256', $issued['token']),
            $this->db->query_result($result, 0, 'token_hash')
        );
    }

    public function test_トークンは発行のたびに変わる(): void
    {
        $notesId = $this->createDocument('OfficeTokenUnique');

        $first = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $second = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);

        $this->assertNotSame($first['token'], $second['token']);
        $this->assertNotNull(Documents_OfficeEdit::resolveToken($first['token']));
        $this->assertNotNull(Documents_OfficeEdit::resolveToken($second['token']));
    }

    public function test_有効期限は設定で変えられる(): void
    {
        $notesId = $this->createDocument('OfficeTokenTtl');
        $saved = vglobal('documents_webdav_token_ttl');
        try {
            vglobal('documents_webdav_token_ttl', 600);
            $before = time();
            $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);

            $this->assertEqualsWithDelta($before + 600, strtotime($issued['expires_at']), 2);
        } finally {
            vglobal('documents_webdav_token_ttl', $saved);
        }
    }

    public function test_期限切れのトークンは引けない(): void
    {
        $notesId = $this->createDocument('OfficeTokenExpired');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $this->db->pquery(
            'UPDATE vtiger_notes_webdav_tokens SET expires_at = ? WHERE notesid = ?',
            [date('Y-m-d H:i:s', time() - 1), $notesId]
        );

        $this->assertNull(Documents_OfficeEdit::resolveToken($issued['token']));
    }

    public function test_形式の違うトークン_存在しないトークンは引けない(): void
    {
        $this->assertNull(Documents_OfficeEdit::resolveToken(''));
        $this->assertNull(Documents_OfficeEdit::resolveToken('abc'));
        $this->assertNull(Documents_OfficeEdit::resolveToken(str_repeat('g', 64)));
        $this->assertNull(Documents_OfficeEdit::resolveToken(str_repeat('A', 64)));
        $this->assertNull(Documents_OfficeEdit::resolveToken(str_repeat('a', 64)));
        // 発行済みトークンの SHA-256（DB の値）をトークンとして使っても引けない
        $notesId = $this->createDocument('OfficeTokenByHash');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $this->assertNull(Documents_OfficeEdit::resolveToken(hash('sha256', $issued['token'])));
    }

    public function test_発行時に期限切れのトークンとタイムアウトしたロックを掃除する(): void
    {
        $notesId = $this->createDocument('OfficePurge');
        Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $this->db->pquery(
            'UPDATE vtiger_notes_webdav_tokens SET expires_at = ? WHERE notesid = ?',
            [date('Y-m-d H:i:s', time() - 1), $notesId]
        );
        $this->insertLock($notesId, 'opaquelocktoken:old', self::ADMIN_USER_ID, time() - 7200, 3600);

        Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);

        $this->assertSame(1, $this->countRows('vtiger_notes_webdav_tokens', $notesId), '新しいトークンだけ残る');
        $this->assertSame(0, $this->countRows('vtiger_notes_webdav_locks', $notesId));
    }

    public function test_発行直後の期限は既定で15分(): void
    {
        $notesId = $this->createDocument('OfficeTokenDefaultTtl');
        $this->withConfig('documents_webdav_token_ttl', null, function () use ($notesId) {
            $before = time();
            $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);

            $this->assertEqualsWithDelta($before + 900, strtotime($issued['expires_at']), 2);
        });
    }

    public function test_使われるたびに期限が延びる(): void
    {
        $notesId = $this->createDocument('OfficeTokenTouch');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        // 残り 1 分まで減った状態にする
        $this->setTokenExpires($tokenId, time() + 60);

        Documents_OfficeEdit::touchToken($tokenId);

        $this->assertEqualsWithDelta(time() + Documents_OfficeEdit::getTokenTtl(), $this->tokenExpires($tokenId), 2);
    }

    public function test_期限は縮めない(): void
    {
        $notesId = $this->createDocument('OfficeTokenNoShrink');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        $this->setTokenExpires($tokenId, time() + 3000);

        Documents_OfficeEdit::touchToken($tokenId);

        $this->assertEqualsWithDelta(time() + 3000, $this->tokenExpires($tokenId), 2);
    }

    public function test_発行から上限を超えては延ばさない(): void
    {
        $notesId = $this->createDocument('OfficeTokenMaxLifetime');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        // 11時間59分前に発行されたことにする（上限 12 時間まで残り 1 分）
        $createdAt = time() - (43200 - 60);
        $this->db->pquery(
            'UPDATE vtiger_notes_webdav_tokens SET created_at = ? WHERE tokenid = ?',
            [date('Y-m-d H:i:s', $createdAt), $tokenId]
        );
        // 残り 10 秒。延ばそうとしても上限（残り 1 分）までしか延びない
        $this->setTokenExpires($tokenId, time() + 10);

        $this->withConfig('documents_webdav_token_max_lifetime', null, function () use ($tokenId, $createdAt) {
            Documents_OfficeEdit::touchToken($tokenId);
            $this->assertSame($createdAt + 43200, $this->tokenExpires($tokenId), '上限で止まる');

            Documents_OfficeEdit::extendToken($tokenId, time() + 86400);
            $this->assertSame($createdAt + 43200, $this->tokenExpires($tokenId), 'ロックでも上限は超えない');
        });
    }

    public function test_上限は設定で変えられるがTTLより短くはならない(): void
    {
        $this->withConfig('documents_webdav_token_ttl', 900, function () {
            $this->withConfig('documents_webdav_token_max_lifetime', 7200, function () {
                $this->assertSame(7200, Documents_OfficeEdit::getTokenMaxLifetime());
            });
            $this->withConfig('documents_webdav_token_max_lifetime', 60, function () {
                $this->assertSame(900, Documents_OfficeEdit::getTokenMaxLifetime());
            });
            $this->withConfig('documents_webdav_token_max_lifetime', 'abc', function () {
                $this->assertSame(43200, Documents_OfficeEdit::getTokenMaxLifetime(), '不正な値は既定値');
            });
        });
    }

    public function test_LOCKの間はロックの期限までトークンが延びる(): void
    {
        $notesId = $this->createDocument('OfficeTokenLock');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID, $tokenId);

        // トークンの期限（今から 15 分）より長いロックにする
        $this->setLockMinutes('30');
        $info = $this->lockInfo('opaquelocktoken:t', 3600);
        $backend->lock($notesId . '/a.xlsx', $info);

        $this->assertSame($info->created + 1800 + 60, $this->tokenExpires($tokenId));
    }

    public function test_トークンを渡さないロックはトークンに触らない(): void
    {
        $notesId = $this->createDocument('OfficeTokenLockNoToken');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        $before = $this->tokenExpires($tokenId);

        (new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID))
            ->lock($notesId . '/a.xlsx', $this->lockInfo('opaquelocktoken:n', 3600));

        $this->assertSame($before, $this->tokenExpires($tokenId));
    }

    public function test_ユーザーのトークンをまとめて失効させる(): void
    {
        $generalUserId = $this->generalUserIdAt(0);
        $notesA = $this->createDocument('OfficeRevokeA');
        $notesB = $this->createDocument('OfficeRevokeB');
        $adminA = Documents_OfficeEdit::issueToken($notesA, self::ADMIN_USER_ID);
        $adminB = Documents_OfficeEdit::issueToken($notesB, self::ADMIN_USER_ID);
        $general = Documents_OfficeEdit::issueToken($notesA, $generalUserId);

        Documents_OfficeEdit::revokeUserTokensQuietly(self::ADMIN_USER_ID);

        $this->assertNull(Documents_OfficeEdit::resolveToken($adminA['token']));
        $this->assertNull(Documents_OfficeEdit::resolveToken($adminB['token']));
        $this->assertNotNull(Documents_OfficeEdit::resolveToken($general['token']), '他のユーザーのトークンは残す');
    }

    public function test_編集中を解除するとロックしていた人のその文書のトークンが失効する(): void
    {
        $holderId = $this->generalUserIdAt(0);
        $viewerId = $this->generalUserIdAt(1);
        $notesA = $this->createDocument('OfficeReleaseA');
        $notesB = $this->createDocument('OfficeReleaseB');
        $holderA = Documents_OfficeEdit::issueToken($notesA, $holderId);
        $holderB = Documents_OfficeEdit::issueToken($notesB, $holderId);
        $viewerA = Documents_OfficeEdit::issueToken($notesA, $viewerId);
        $this->insertLock($notesA, 'opaquelocktoken:h', $holderId, time(), 3600);

        Documents_OfficeEdit::releaseLocks($notesA);

        $this->assertNull(Documents_OfficeEdit::getActiveLock($notesA));
        $this->assertNull(Documents_OfficeEdit::resolveToken($holderA['token']), 'ロックしていた人のトークン');
        $this->assertNotNull(Documents_OfficeEdit::resolveToken($holderB['token']), '別の文書のトークンは残す');
        $this->assertNotNull(Documents_OfficeEdit::resolveToken($viewerA['token']), '読み取り専用で開いている人は残す');
    }

    // ---- ロック ---------------------------------------------------------

    public function test_ロックは別ユーザーからも見える(): void
    {
        $notesId = $this->createDocument('OfficeLockShared');
        $uri = $notesId . '/a.xlsx';
        (new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID))
            ->lock($uri, $this->lockInfo('opaquelocktoken:1'));

        $locks = (new Documents_WebDav_LockBackend($notesId, 99999))->getLocks($uri, false);

        $this->assertCount(1, $locks);
        $this->assertSame('opaquelocktoken:1', $locks[0]->token);
        $this->assertSame($uri, $locks[0]->uri);
    }

    public function test_別のドキュメントのロックは見えない(): void
    {
        $notesA = $this->createDocument('OfficeLockA');
        $notesB = $this->createDocument('OfficeLockB');
        (new Documents_WebDav_LockBackend($notesA, self::ADMIN_USER_ID))
            ->lock($notesA . '/a.xlsx', $this->lockInfo('opaquelocktoken:a'));

        $backendB = new Documents_WebDav_LockBackend($notesB, self::ADMIN_USER_ID);

        $this->assertSame([], $backendB->getLocks($notesA . '/a.xlsx', true));
        $this->assertNull(Documents_OfficeEdit::getActiveLock($notesB));
    }

    public function test_親と子のロックの見え方(): void
    {
        $notesId = $this->createDocument('OfficeLockTree');
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);
        $backend->lock($notesId . '/a.xlsx', $this->lockInfo('opaquelocktoken:file'));

        $this->assertCount(0, $backend->getLocks((string) $notesId, false), '子のロックは要求しなければ返さない');
        $this->assertCount(1, $backend->getLocks((string) $notesId, true), '子のロックを要求すれば返す');
        $this->assertCount(1, $backend->getLocks('', true), 'ルートから子のロックを探せる');
        $this->assertCount(0, $backend->getLocks($notesId . '/a.xlsx.bak', false), '名前が前方一致するだけのファイルには効かない');
    }

    /** @return array<string, array{?string, int}> */
    public static function lockMinutesProvider(): array
    {
        return [
            '未設定は既定の10分' => [null, 600],
            '10分' => ['10', 600],
            '30分' => ['30', 1800],
            '1分' => ['1', 60],
            '上限の720分' => ['720', 43200],
            '上限を超える値は上限' => ['100000', 43200],
            '0は既定値' => ['0', 600],
            '負の値は既定値' => ['-5', 600],
            '数値でない値は既定値' => ['abc', 600],
            '空は既定値' => ['', 600],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lockMinutesProvider')]
    public function test_ロック時間はシステム変数で決まる(?string $value, int $expectedSeconds): void
    {
        $this->setLockMinutes($value);

        $this->assertSame($expectedSeconds, Documents_OfficeEdit::getLockTimeout());
    }

    public function test_Officeの要求よりロック時間が優先される(): void
    {
        $notesId = $this->createDocument('OfficeLockTimeout');
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);

        $infinite = $this->lockInfo('opaquelocktoken:inf', 0);
        $backend->lock($notesId . '/a.xlsx', $infinite);
        $this->assertSame(600, $infinite->timeout, '無期限の要求');

        $long = $this->lockInfo('opaquelocktoken:inf', 3600);
        $backend->lock($notesId . '/a.xlsx', $long);
        $this->assertSame(600, $long->timeout, 'Office がふつう要求する 1 時間');

        $short = $this->lockInfo('opaquelocktoken:inf', 300);
        $backend->lock($notesId . '/a.xlsx', $short);
        $this->assertSame(300, $short->timeout, 'ロック時間より短い要求はそのまま');
    }

    public function test_システム変数を変えると次のLOCKから効く(): void
    {
        $notesId = $this->createDocument('OfficeLockParamChange');
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);
        $backend->lock($notesId . '/a.xlsx', $this->lockInfo('opaquelocktoken:p', 3600));

        $this->setLockMinutes('3');
        $refreshed = $this->lockInfo('opaquelocktoken:p', 3600);
        $backend->lock($notesId . '/a.xlsx', $refreshed);

        $this->assertSame(180, $refreshed->timeout);
    }

    public function test_保存した人のロックを今からロック時間だけ延ばす(): void
    {
        $notesId = $this->createDocument('OfficeRefresh');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenId = Documents_OfficeEdit::resolveToken($issued['token'])['tokenid'];
        // 9 分前にロックした（残り 1 分）
        $this->insertLock($notesId, 'opaquelocktoken:own', self::ADMIN_USER_ID, time() - 540, 600);
        $this->setLockMinutes('30');

        $count = (new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID, $tokenId))->refreshOwnLocks();

        $this->assertSame(1, $count);
        $lock = $this->lockRow('opaquelocktoken:own');
        $this->assertSame(1800, $lock['timeout'], 'いまのロック時間にする');
        $this->assertEqualsWithDelta(time(), $lock['created'], 2, '今から延ばす');
        $this->assertEqualsWithDelta(time() + 1800 + 60, $this->tokenExpires($tokenId), 2, 'トークンも延ばす');
    }

    public function test_他人のロック_切れたロック_他の文書のロックは延ばさない(): void
    {
        $otherUserId = $this->generalUserIdAt(0);
        $notesId = $this->createDocument('OfficeRefreshOthers');
        $otherNotesId = $this->createDocument('OfficeRefreshOtherDoc');
        $created = time() - 540;
        $this->insertLock($notesId, 'opaquelocktoken:other', $otherUserId, $created, 600);
        $this->insertLock($notesId, 'opaquelocktoken:expired', self::ADMIN_USER_ID, time() - 700, 600);
        $this->insertLock($otherNotesId, 'opaquelocktoken:otherdoc', self::ADMIN_USER_ID, $created, 600);

        $count = (new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID))->refreshOwnLocks();

        $this->assertSame(0, $count);
        $this->assertSame($created, $this->lockRow('opaquelocktoken:other')['created'], '他人のロック');
        $this->assertSame($created, $this->lockRow('opaquelocktoken:otherdoc')['created'], '他の文書のロック');
        $this->assertSame(time() - 700, $this->lockRow('opaquelocktoken:expired')['created'], '切れたロックは生き返らせない');
    }

    public function test_Officeで保存するとロックが延びる_WebDAV経由(): void
    {
        $notesId = $this->createFileDocument('OfficeRefreshPut', 'v1', [], 'OfficeRefreshPut.xlsx');
        [$server, $baseUri] = $this->webDavServer($notesId);
        $lockToken = $this->webDavLock($server, $baseUri, $notesId);
        $this->ageLocks($notesId, 540);

        $response = $this->webDavRequest($server, 'PUT', $baseUri . $notesId . '/OfficeRefreshPut.xlsx', 'v2', [
            'If' => '(<' . $lockToken . '>)',
        ]);

        $this->assertSame(204, $response->getStatus());
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
        $this->assertEqualsWithDelta(time(), $this->lockRow($lockToken)['created'], 2, '保存でロックが延びる');
    }

    public function test_失敗した保存ではロックを延ばさない_WebDAV経由(): void
    {
        $notesId = $this->createFileDocument('OfficeRefreshPutFail', 'v1', [], 'OfficeRefreshPutFail.xlsx');
        [$server, $baseUri] = $this->webDavServer($notesId);
        $lockToken = $this->webDavLock($server, $baseUri, $notesId);
        $this->ageLocks($notesId, 540);
        $agedCreated = $this->lockRow($lockToken)['created'];

        // ロックトークンを持たない保存は 423 で断られる
        $response = $this->webDavRequest($server, 'PUT', $baseUri . $notesId . '/OfficeRefreshPutFail.xlsx', 'v2');

        $this->assertSame(423, $response->getStatus());
        $this->assertSame($agedCreated, $this->lockRow($lockToken)['created']);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_WebDAVの応答にXSS対策のヘッダーが付く(): void
    {
        $notesId = $this->createFileDocument('OfficeHeaders', 'v1', [], 'OfficeHeaders.xlsx');
        [$server, $baseUri] = $this->webDavServer($notesId);

        $response = $this->webDavRequest($server, 'GET', $baseUri . $notesId . '/OfficeHeaders.xlsx');

        $this->assertSame(200, $response->getStatus());
        $this->assertSame('attachment', $response->getHeader('Content-Disposition'));
        $this->assertSame('nosniff', $response->getHeader('X-Content-Type-Options'));
        $this->assertStringContainsString('sandbox', (string) $response->getHeader('Content-Security-Policy'));
        $this->assertNull($response->getHeader('X-Sabre-Version'));
    }

    public function test_同じトークンでのLOCKは更新になる(): void
    {
        $notesId = $this->createDocument('OfficeLockRefresh');
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);

        $backend->lock($notesId . '/a.xlsx', $this->lockInfo('opaquelocktoken:r'));
        $backend->lock($notesId . '/a.xlsx', $this->lockInfo('opaquelocktoken:r'));

        $this->assertSame(1, $this->countRows('vtiger_notes_webdav_locks', $notesId));
    }

    public function test_タイムアウトしたロックは見えない(): void
    {
        $notesId = $this->createDocument('OfficeLockExpired');
        $this->insertLock($notesId, 'opaquelocktoken:x', self::ADMIN_USER_ID, time() - 3601, 3600);

        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);

        $this->assertSame([], $backend->getLocks($notesId . '/a.xlsx', false));
        $this->assertNull(Documents_OfficeEdit::getActiveLock($notesId));
    }

    public function test_UNLOCKでロックが消える(): void
    {
        $notesId = $this->createDocument('OfficeUnlock');
        $backend = new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID);
        $info = $this->lockInfo('opaquelocktoken:u');
        $backend->lock($notesId . '/a.xlsx', $info);

        $this->assertTrue($backend->unlock($notesId . '/a.xlsx', $info));
        $this->assertFalse($backend->unlock($notesId . '/a.xlsx', $info), '2回目は消すものが無い');
        $this->assertSame([], $backend->getLocks($notesId . '/a.xlsx', false));
    }

    // ---- 画面への表示 ---------------------------------------------------

    public function test_ロックした本人と管理者だけが解除できる(): void
    {
        $generalUserId = $this->generalUserIdAt(0);
        $otherUserId = $this->generalUserIdAt(1);
        $notesId = $this->createDocument('OfficeDescribe');
        $this->insertLock($notesId, 'opaquelocktoken:d', $generalUserId, time(), 3600);

        $owner = $this->loginAs($generalUserId);
        $asOwner = Documents_OfficeEdit::describeLock($notesId, $owner);
        $this->assertTrue($asOwner['is_mine']);
        $this->assertTrue($asOwner['can_release']);
        $this->assertNotSame('', $asOwner['user_name']);

        $other = $this->loginAs($otherUserId);
        $asOther = Documents_OfficeEdit::describeLock($notesId, $other);
        $this->assertFalse($asOther['is_mine']);
        $this->assertFalse($asOther['can_release']);

        $admin = $this->loginAs(self::ADMIN_USER_ID);
        $asAdmin = Documents_OfficeEdit::describeLock($notesId, $admin);
        $this->assertFalse($asAdmin['is_mine']);
        $this->assertTrue($asAdmin['can_release']);
    }

    public function test_ロックが無ければ表示しない(): void
    {
        $notesId = $this->createDocument('OfficeNoLock');
        $admin = $this->loginAs(self::ADMIN_USER_ID);

        $this->assertNull(Documents_OfficeEdit::describeLock($notesId, $admin));
    }

    public function test_解除するとロックが消える(): void
    {
        $notesId = $this->createDocument('OfficeRelease');
        $this->insertLock($notesId, 'opaquelocktoken:r1', self::ADMIN_USER_ID, time(), 3600);

        Documents_OfficeEdit::releaseLocks($notesId);

        $this->assertNull(Documents_OfficeEdit::getActiveLock($notesId));
    }

    // ---- 保存 -----------------------------------------------------------

    public function test_Officeで編集中は画面からの差し替えを止める(): void
    {
        $notesId = $this->createFileDocument('OfficeGuard', 'v1');
        $this->insertLock($notesId, 'opaquelocktoken:g', self::ADMIN_USER_ID, time(), 3600);

        $this->setUploadedFile('v2', false);
        $record = Vtiger_Record_Model::getInstanceById($notesId, 'Documents');
        $record->set('mode', 'edit');

        try {
            $record->save();
            $this->fail('ロック中の差し替えが通ってしまった');
        } catch (Exception $e) {
            $this->assertStringContainsString('Office', $e->getMessage());
        }
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'), '版は増えない');
    }

    public function test_Officeで編集中でも項目値だけの更新は止めない(): void
    {
        $notesId = $this->createFileDocument('OfficeGuardFields', 'v1');
        $this->insertLock($notesId, 'opaquelocktoken:gf', self::ADMIN_USER_ID, time(), 3600);

        $_FILES = [];
        $record = Vtiger_Record_Model::getInstanceById($notesId, 'Documents');
        $record->set('mode', 'edit');
        $record->set('notes_title', self::PREFIX . 'OfficeGuardFieldsRenamed');
        $record->save();

        $this->assertSame(self::PREFIX . 'OfficeGuardFieldsRenamed', $this->notesColumn($notesId, 'title'));
    }

    public function test_ロックが無ければ画面から差し替えられる(): void
    {
        $notesId = $this->createFileDocument('OfficeNoGuard', 'v1');

        $this->setUploadedFile('v2', false);
        $record = Vtiger_Record_Model::getInstanceById($notesId, 'Documents');
        $record->set('mode', 'edit');
        $record->save();

        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
        $this->assertSame('LBL_VERSION_FILE_REPLACED', $this->currentVersion($notesId)['change_reason']);
    }

    public function test_OfficeからのPUTは新しい版として登録される(): void
    {
        $notesId = $this->createFileDocument('OfficePut', 'v1');
        $this->insertLock($notesId, 'opaquelocktoken:p', self::ADMIN_USER_ID, time(), 3600);
        $file = new Documents_WebDav_File($notesId);

        $etag = $file->put($this->stream('version-2 content'));

        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
        $version = $this->currentVersion($notesId);
        $this->assertSame('LBL_VERSION_OFFICE_EDIT', $version['change_reason']);
        $this->assertSame(hash('sha256', 'version-2 content'), $version['file_hash']);
        $this->assertSame('"' . hash('sha256', 'version-2 content') . '"', $etag);
        $this->assertSame(strlen('version-2 content'), (int) $this->notesColumn($notesId, 'filesize'));
        $this->assertSame('version-2 content', stream_get_contents($file->get()), 'Office が次に開くのは新しい版');

        $log = $this->lastAuditLog($notesId, 'update');
        $this->assertTrue($log['detail']['file_replaced']);
        $this->assertSame(hash('sha256', 'version-2 content'), $log['file_hash_after']);
        $this->assertArrayHasKey('reason', $log['detail']);
        $this->assertSame([], $_FILES, '$_FILES を元に戻す');
    }

    public function test_同じ内容のPUTは版を増やさない(): void
    {
        $notesId = $this->createFileDocument('OfficePutSame', 'same');
        $file = new Documents_WebDav_File($notesId);

        $file->put($this->stream('same'));

        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_空のPUTは版にしない(): void
    {
        $notesId = $this->createFileDocument('OfficePutEmpty', 'v1');
        $file = new Documents_WebDav_File($notesId);

        $file->put($this->stream(''));

        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
        $this->assertSame(strlen('v1'), (int) $this->notesColumn($notesId, 'filesize'));
    }

    public function test_参照のみのフォルダのドキュメントにはPUTできない(): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('OfficeReadOnly');
        $this->setFolderPermissions($folderId, [['view', 'everyone', null]]);
        $notesId = $this->createFileDocument('OfficePutReadOnly', 'v1', ['folderid' => $folderId]);
        $this->loginAs($this->generalUserIdAt(0));
        $file = new Documents_WebDav_File($notesId);

        try {
            $file->put($this->stream('v2'));
            $this->fail('参照のみのフォルダで保存できてしまった');
        } catch (Forbidden $e) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_ContentTypeは保存されている値ではなく拡張子から決める(): void
    {
        $notesId = $this->createFileDocument('OfficeMime', 'v1');
        // アップロード時にブラウザが送った値（利用者が自由に決められる）
        $this->updateNotes($notesId, ['filetype' => 'text/html']);

        $file = new Documents_WebDav_File($notesId);

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $file->getContentType()
        );
    }

    public function test_参照できないドキュメントは取得できない(): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('OfficeHidden');
        $this->setFolderPermissions($folderId, []);
        $notesId = $this->createFileDocument('OfficeGetHidden', 'v1', ['folderid' => $folderId]);
        $this->loginAs($this->generalUserIdAt(0));
        $file = new Documents_WebDav_File($notesId);

        $this->expectException(Forbidden::class);
        $file->get();
    }

    // ---- ヘルパ ---------------------------------------------------------

    /** ロック時間のシステム変数を設定する（null は未設定にする） */
    private function setLockMinutes(?string $value): void
    {
        $this->db->pquery('DELETE FROM vtiger_parameters WHERE `key` = ?', [Documents_OfficeEdit::PARAMETER_LOCK_MINUTES]);
        if ($value !== null) {
            $this->db->pquery(
                'INSERT INTO vtiger_parameters (`key`, `value`, `description`) VALUES (?, ?, ?)',
                [Documents_OfficeEdit::PARAMETER_LOCK_MINUTES, $value, '']
            );
        }
        // getParameterValue() は値をキャッシュするため捨てる
        $cache = new \ReflectionProperty(\Settings_Parameters_Record_Model::class, 'cache');
        $cache->setValue(null, []);
    }

    /** @return array{created: int, timeout: int} */
    private function lockRow(string $token): array
    {
        // sabre/dav は Lock-Token ヘッダーの opaquelocktoken: を外して保存する
        if (preg_match('/^opaquelocktoken:[0-9a-f-]{36}$/', $token)) {
            $token = substr($token, strlen('opaquelocktoken:'));
        }
        $result = $this->db->pquery('SELECT created, timeout FROM vtiger_notes_webdav_locks WHERE token = ?', [$token]);
        $this->assertSame(1, $this->db->num_rows($result), 'ロックがある: ' . $token);

        return [
            'created' => (int) $this->db->query_result($result, 0, 'created'),
            'timeout' => (int) $this->db->query_result($result, 0, 'timeout'),
        ];
    }

    private function ageLocks(int $notesId, int $seconds): void
    {
        $this->db->pquery('UPDATE vtiger_notes_webdav_locks SET created = created - ? WHERE notesid = ?', [$seconds, $notesId]);
    }

    /**
     * 本番と同じ組み立ての sabre/dav サーバー（管理者のトークン）
     *
     * @return array{0: \Sabre\DAV\Server, 1: string}
     */
    private function webDavServer(int $notesId): array
    {
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $tokenInfo = Documents_OfficeEdit::resolveToken($issued['token']);
        $baseUri = '/crm/webdav.php/' . $issued['token'] . '/';
        $server = \Documents_WebDav_Server::createServer(new Documents_WebDav_File($notesId), $tokenInfo, $baseUri);

        return [$server, $baseUri];
    }

    /** @param array<string, string> $headers */
    private function webDavRequest(\Sabre\DAV\Server $server, string $method, string $url, ?string $body = null, array $headers = []): \Sabre\HTTP\Response
    {
        $request = new \Sabre\HTTP\Request($method, $url, $headers, $body);
        $request->setBaseUrl($server->getBaseUri());
        $response = new \Sabre\HTTP\Response();
        $server->httpRequest = $request;
        $server->httpResponse = $response;
        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = $method;
        try {
            $server->invokeMethod($request, $response, false);
        } catch (\Sabre\DAV\Exception $e) {
            $response->setStatus($e->getHTTPCode());
        } finally {
            $_SERVER['REQUEST_METHOD'] = $previousMethod;
        }

        return $response;
    }

    /** LOCK してロックトークンを返す */
    private function webDavLock(\Sabre\DAV\Server $server, string $baseUri, int $notesId): string
    {
        $name = (string) $this->notesColumn($notesId, 'filename');
        $body = '<?xml version="1.0" encoding="utf-8"?><D:lockinfo xmlns:D="DAV:"><D:lockscope><D:exclusive/></D:lockscope>'
            . '<D:locktype><D:write/></D:locktype><D:owner><D:href>spec</D:href></D:owner></D:lockinfo>';
        $response = $this->webDavRequest($server, 'LOCK', $baseUri . $notesId . '/' . rawurlencode($name), $body, [
            'Timeout' => 'Second-3600',
            'Content-Type' => 'text/xml',
        ]);
        $this->assertSame(200, $response->getStatus(), 'LOCK できる');

        return trim((string) $response->getHeader('Lock-Token'), '<>');
    }

    /** 設定値を一時的に変えて実行する（null は未設定） */
    private function withConfig(string $name, mixed $value, callable $callback): void
    {
        $exists = array_key_exists($name, $GLOBALS);
        $saved = $GLOBALS[$name] ?? null;
        if ($value === null) {
            unset($GLOBALS[$name]);
        } else {
            $GLOBALS[$name] = $value;
        }
        try {
            $callback();
        } finally {
            if ($exists) {
                $GLOBALS[$name] = $saved;
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }

    private function setTokenExpires(int $tokenId, int $time): void
    {
        $this->db->pquery(
            'UPDATE vtiger_notes_webdav_tokens SET expires_at = ? WHERE tokenid = ?',
            [date('Y-m-d H:i:s', $time), $tokenId]
        );
    }

    private function tokenExpires(int $tokenId): int
    {
        $result = $this->db->pquery('SELECT expires_at FROM vtiger_notes_webdav_tokens WHERE tokenid = ?', [$tokenId]);

        return (int) strtotime((string) $this->db->query_result($result, 0, 'expires_at'));
    }

    /** @return resource */
    private function stream(string $content)
    {
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        return $handle;
    }

    private function lockInfo(string $token, int $timeout = 3600): LockInfo
    {
        $info = new LockInfo();
        $info->token = $token;
        $info->owner = 'spec';
        $info->timeout = $timeout;
        $info->scope = LockInfo::EXCLUSIVE;
        $info->depth = 0;

        return $info;
    }

    private function insertLock(int $notesId, string $token, int $userId, int $created, int $timeout): void
    {
        $this->db->pquery(
            'INSERT INTO vtiger_notes_webdav_locks (notesid, uri, token, owner, scope, depth, timeout, created, userid)
             VALUES (?, ?, ?, ?, 1, 0, ?, ?, ?)',
            [$notesId, $notesId . '/a.xlsx', $token, 'spec', $timeout, $created, $userId]
        );
    }

    private function countRows(string $table, int $notesId): int
    {
        $result = $this->db->pquery("SELECT COUNT(*) AS cnt FROM {$table} WHERE notesid = ?", [$notesId]);

        return (int) $this->db->query_result($result, 0, 'cnt');
    }

    /** @return array<string,mixed> */
    private function currentVersion(int $notesId): array
    {
        $result = $this->db->pquery(
            'SELECT * FROM vtiger_notes_file_versions WHERE notesid = ? AND is_current = 1',
            [$notesId]
        );

        return $this->db->query_result_rowdata($result, 0);
    }

    /** @return array{detail: array<string,mixed>, file_hash_after: ?string} */
    private function lastAuditLog(int $notesId, string $actionType): array
    {
        $result = $this->db->pquery(
            'SELECT action_detail, file_hash_after FROM vtiger_notes_audit_log
             WHERE notesid = ? AND action_type = ? ORDER BY audit_id DESC LIMIT 1',
            [$notesId, $actionType]
        );
        $row = $this->db->query_result_rowdata($result, 0);

        return [
            'detail' => (array) json_decode(decode_html((string) $row['action_detail']), true),
            'file_hash_after' => $row['file_hash_after'],
        ];
    }

}
