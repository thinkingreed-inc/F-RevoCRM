<?php

namespace Tests\Integration\Documents;

use Documents_OfficeEdit;
use Documents_OnlineEditor;
use Documents_WebDav_LockBackend;
use Documents_Wopi_Host;
use Documents_Wopi_Response;
use Migration20261209100000_CreateDocumentsWebdavTables as WebDavMigration;
use Tests\Support\DocumentsTestCase;
use Tests\Support\OfficeEditFixtures;

require_once dirname(__DIR__, 3) . '/tests/Support/DocumentsTestCase.php';
require_once dirname(__DIR__, 3) . '/tests/Support/OfficeEditFixtures.php';

/**
 * ブラウザでの編集・同時編集の WOPI の窓口（modules/Documents/wopi/Host.php）
 *
 * 仕様:
 * - 入口
 *     トークンが無効・別のドキュメントのトークンなら 401。URL の形が違う・編集できない形式（Office・テキスト以外）なら 404
 *     名前の変更・別名で保存（PUT_RELATIVE など）は 501。対応しないメソッドは 405
 * - CheckFileInfo
 *     ファイル名・大きさ・版（ハッシュ）・利用者・更新時刻（ISO 8601、UTC）を返す
 *     変更権限があれば UserCanWrite=true。参照のみなら false。デスクトップ版 Office で編集中も false
 *     参照権限が無ければ 401
 * - GetFile: ファイル本体を返し、監査ログに取得（経路 online_editor）を残す
 * - ロック（デスクトップ版 Office と同じ表。token は wopi: + ハッシュ、owner に WOPI のロック ID）
 *     ロック無し → LOCK で取れる。同じ ID の LOCK は更新。違う ID は 409（X-WOPI-Lock に今の ID）
 *     デスクトップ版で編集中は 409（X-WOPI-Lock は空）
 *     GET_LOCK は今の ID（無ければ空）。REFRESH_LOCK・UNLOCK は ID が違えば 409
 *     X-WOPI-OldLock 付きの LOCK は、古い ID が一致すれば付け替える
 *     ID が空・1024 文字を超える場合は 400。期限切れのロックは無いものとして扱い、同じ ID で取り直せる
 *     LOCK でトークンをロックの期限まで延ばす
 *     デスクトップ版 Office（WebDAV）にはブラウザでの編集のロックとして見え、LOCK できない。ロック ID は見せない
 * - PutFile
 *     ロックが一致すれば新しい版（変更理由「ブラウザで編集」、作成者はトークンの利用者）として登録し、
 *     X-WOPI-ItemVersion に新しいハッシュ、本文に LastModifiedTime を返す。ロックを延ばす
 *     ロックが違う・デスクトップ版で編集中なら 409 で保存しない。ロックが無いときは保存する
 *     X-COOL-WOPI-Timestamp が今のファイルの更新時刻と違えば 409（COOLStatusCode 1010）で保存しない。
 *     X-COOL-WOPI-ForceSave: true なら保存する。一致すれば保存する
 *     空の保存は版にしない。変更権限が無ければ 403 で保存しない
 * - テキスト（txt）も開いて保存できる。保存した内容はそのまま（文字コード・改行を変えない）、種類は text/plain のまま
 */
final class WopiHostTest extends DocumentsTestCase
{
    use OfficeEditFixtures;

    private bool $usesFolders = false;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $root = dirname(__DIR__, 3);
        require_once $root . '/modules/Documents/wopi/Host.php';
        require_once $root . '/modules/Documents/webdav/LockBackend.php';
        require_once $root . '/modules/Documents/utils/FolderPermission.php';

        if (!isset($GLOBALS['upload_badext']) || !is_array($GLOBALS['upload_badext'])) {
            $GLOBALS['upload_badext'] = ['php', 'php3', 'php4', 'php5', 'pl', 'cgi', 'py', 'asp', 'cfm', 'js',
                'vbs', 'html', 'htm', 'exe', 'bin', 'bat', 'sh', 'dll', 'phps', 'phtml', 'xhtml', 'rb', 'msi',
                'jsp', 'shtml', 'sth', 'shtm'];
        }
        require_once $root . '/setup/migration/scripts/20261209100000_create_documents_webdav_tables.php';
        ob_start();
        (new WebDavMigration())->process();
        ob_end_clean();
    }

    protected function tearDown(): void
    {
        $this->cleanWebDav();
        $this->cleanAttachments();
        if ($this->usesFolders) {
            $this->cleanFolders();
        }
        $_FILES = [];
        parent::tearDown();
    }

    // ---- 入口 -------------------------------------------------------------

    public function test_無効なトークンは401(): void
    {
        $notesId = $this->createFileDocument('WopiBadToken', 'v1');

        $this->assertSame(401, $this->call('GET', $notesId, '', [], '', str_repeat('0', 64))->status);
        $this->assertSame(401, $this->call('GET', $notesId, '', [], '', 'not-a-token')->status);
    }

    public function test_別のドキュメントのトークンでは開けない(): void
    {
        $notesId = $this->createFileDocument('WopiOtherA', 'v1');
        $otherId = $this->createFileDocument('WopiOtherB', 'v1');
        $token = $this->token($otherId);

        $this->assertSame(401, $this->call('GET', $notesId, '', [], '', $token)->status);
        $this->assertSame(401, $this->call('GET', $notesId, '/contents', [], '', $token)->status);
    }

    /** @return array<string, array{string}> */
    public static function badPathProvider(): array
    {
        return [
            'files が無い' => ['/crm/wopi.php/' ],
            'ID が数字でない' => ['/crm/wopi.php/files/abc'],
            'ID が 0' => ['/crm/wopi.php/files/0'],
            '知らない続き' => ['/crm/wopi.php/files/1/other'],
            '別の入口' => ['/crm/webdav.php/files/1'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badPathProvider')]
    public function test_URLの形が違えば404(string $path): void
    {
        $response = (new Documents_Wopi_Host())->process('GET', $path, [], '', str_repeat('a', 64));

        $this->assertSame(404, $response->status);
    }

    public function test_URLを分解できる(): void
    {
        $this->assertSame(['notesid' => 12, 'contents' => false], Documents_Wopi_Host::parsePath('/crm/wopi.php/files/12'));
        $this->assertSame(['notesid' => 12, 'contents' => true], Documents_Wopi_Host::parsePath('/crm/wopi.php/files/12/contents'));
    }

    public function test_編集できない形式は404(): void
    {
        $notesId = $this->createFileDocument('WopiPdf', '%PDF-1.4', [], 'WopiPdf.pdf');
        $token = $this->token($notesId);

        $this->assertSame(404, $this->call('GET', $notesId, '', [], '', $token)->status);
        $this->assertSame(404, $this->call('GET', $notesId, '/contents', [], '', $token)->status);
        $this->assertSame(404, $this->put($notesId, $token, 'x')->status);
    }

    public function test_テキストは開いて保存できる(): void
    {
        $sjis = (string) mb_convert_encoding("日本語\r\n二行目\r\n", 'SJIS-win', 'UTF-8');
        $notesId = $this->createFileDocument('WopiText', 'v1', [], 'WopiText.txt');
        $token = $this->token($notesId);

        $info = $this->json($this->call('GET', $notesId, '', [], '', $token));
        $this->assertSame('WopiText.txt', $info['BaseFileName']);
        $this->assertTrue($info['UserCanWrite']);

        $response = $this->put($notesId, $token, $sjis);

        $this->assertSame(200, $response->status);
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
        $this->assertSame(hash('sha256', $sjis), (string) $this->notesColumn($notesId, 'file_hash'), '受け取った内容をそのまま保存する');
        $this->assertSame('text/plain', (string) $this->notesColumn($notesId, 'filetype'));
        $this->assertSame($sjis, $this->call('GET', $notesId, '/contents', [], '', $token)->bodyAsString());
    }

    public function test_名前の変更や別名で保存は501(): void
    {
        $notesId = $this->createFileDocument('WopiRelative', 'v1');
        $token = $this->token($notesId);

        foreach (['PUT_RELATIVE', 'RENAME_FILE', 'DELETE'] as $override) {
            $response = $this->call('POST', $notesId, '', ['x-wopi-override' => $override], '', $token);
            $this->assertSame(501, $response->status, $override);
        }
    }

    public function test_対応しないメソッドは405(): void
    {
        $notesId = $this->createFileDocument('WopiMethod', 'v1');
        $token = $this->token($notesId);

        $this->assertSame(405, $this->call('DELETE', $notesId, '', [], '', $token)->status);
        $this->assertSame(405, $this->call('PUT', $notesId, '/contents', [], 'v2', $token)->status);
        $this->assertSame(405, $this->call('POST', $notesId, '/contents', ['x-wopi-override' => 'LOCK'], '', $token)->status);
    }

    // ---- CheckFileInfo -----------------------------------------------------

    public function test_ファイルの情報を返す(): void
    {
        $notesId = $this->createFileDocument('WopiInfo', 'hello world', [], 'WopiInfo.xlsx');

        $response = $this->call('GET', $notesId, '', [], '', $this->token($notesId));
        $info = $this->json($response);

        $this->assertSame(200, $response->status);
        $this->assertSame('WopiInfo.xlsx', $info['BaseFileName']);
        $this->assertSame(11, $info['Size']);
        $this->assertSame((string) $this->notesColumn($notesId, 'file_hash'), $info['Version']);
        $this->assertSame((string) self::ADMIN_USER_ID, $info['UserId']);
        $this->assertNotSame('', $info['UserFriendlyName']);
        $this->assertTrue($info['UserCanWrite']);
        $this->assertTrue($info['SupportsLocks']);
        $this->assertTrue($info['SupportsUpdate']);
        $this->assertTrue($info['UserCanNotWriteRelative']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $info['LastModifiedTime']);
    }

    public function test_参照のみのフォルダでは読み取り専用(): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('WopiReadOnly');
        $this->setFolderPermissions($folderId, [['view', 'everyone', null]]);
        $notesId = $this->createFileDocument('WopiInfoReadOnly', 'v1', ['folderid' => $folderId]);

        $info = $this->json($this->call('GET', $notesId, '', [], '', $this->token($notesId, $this->generalUserIdAt(0))));

        $this->assertFalse($info['UserCanWrite']);
        $this->assertTrue($info['ReadOnly']);
    }

    public function test_参照できなければ401(): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('WopiHidden');
        $this->setFolderPermissions($folderId, []);
        $notesId = $this->createFileDocument('WopiInfoHidden', 'v1', ['folderid' => $folderId]);

        $response = $this->call('GET', $notesId, '', [], '', $this->token($notesId, $this->generalUserIdAt(0)));

        $this->assertSame(401, $response->status);
    }

    public function test_デスクトップ版で編集中なら読み取り専用(): void
    {
        $notesId = $this->createFileDocument('WopiInfoDesktop', 'v1');
        $this->insertDesktopLock($notesId);

        $info = $this->json($this->call('GET', $notesId, '', [], '', $this->token($notesId)));

        $this->assertFalse($info['UserCanWrite']);
    }

    // ---- GetFile -----------------------------------------------------------

    public function test_ファイル本体を返し監査ログに残す(): void
    {
        $notesId = $this->createFileDocument('WopiGet', 'file body');
        $before = $this->auditCount($notesId, 'download');

        $previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        try {
            $response = $this->call('GET', $notesId, '/contents', [], '', $this->token($notesId));
        } finally {
            $_SERVER['REQUEST_METHOD'] = $previousMethod;
        }

        $this->assertSame(200, $response->status);
        $this->assertSame('file body', $response->bodyAsString());
        $this->assertSame((string) $this->notesColumn($notesId, 'file_hash'), $response->headers['X-WOPI-ItemVersion']);
        $this->assertSame($before + 1, $this->auditCount($notesId, 'download'));
        $this->assertStringContainsString('online_editor', $this->lastAuditDetail($notesId, 'download'));
    }

    // ---- ロック ------------------------------------------------------------

    public function test_ロックを取って同じIDなら更新できる(): void
    {
        $notesId = $this->createFileDocument('WopiLock', 'v1');
        $token = $this->token($notesId);

        $this->assertSame(200, $this->lock($notesId, $token, 'L1')->status);
        $this->db->pquery('UPDATE vtiger_notes_webdav_locks SET created = created - 600 WHERE notesid = ?', [$notesId]);
        $this->assertSame(200, $this->lock($notesId, $token, 'L1')->status);

        $rows = $this->lockRows($notesId);
        $this->assertCount(1, $rows);
        $this->assertSame(Documents_Wopi_Host::lockToken($notesId, 'L1'), $rows[0]['token']);
        $this->assertSame('L1', $rows[0]['owner']);
        $this->assertSame(Documents_OnlineEditor::LOCK_TIMEOUT, (int) $rows[0]['timeout']);
        $this->assertEqualsWithDelta(time(), (int) $rows[0]['created'], 2, '更新で今からになる');
    }

    public function test_違うIDのロックは409で今のIDを返す(): void
    {
        $notesId = $this->createFileDocument('WopiLockConflict', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');

        $response = $this->lock($notesId, $token, 'L2');

        $this->assertSame(409, $response->status);
        $this->assertSame('L1', $response->headers['X-WOPI-Lock']);
        $this->assertCount(1, $this->lockRows($notesId));
    }

    public function test_デスクトップ版で編集中はロックを取れない(): void
    {
        $notesId = $this->createFileDocument('WopiLockDesktop', 'v1');
        $this->insertDesktopLock($notesId);

        $response = $this->lock($notesId, $this->token($notesId), 'L1');

        $this->assertSame(409, $response->status);
        $this->assertSame('', $response->headers['X-WOPI-Lock']);
    }

    public function test_GET_LOCKは今のIDを返す(): void
    {
        $notesId = $this->createFileDocument('WopiGetLock', 'v1');
        $token = $this->token($notesId);

        $none = $this->call('POST', $notesId, '', ['x-wopi-override' => 'GET_LOCK'], '', $token);
        $this->assertSame(200, $none->status);
        $this->assertSame('', $none->headers['X-WOPI-Lock']);

        $this->lock($notesId, $token, 'L1');
        $locked = $this->call('POST', $notesId, '', ['x-wopi-override' => 'GET_LOCK'], '', $token);
        $this->assertSame('L1', $locked->headers['X-WOPI-Lock']);
    }

    public function test_REFRESH_LOCKとUNLOCKはIDが違えば409(): void
    {
        $notesId = $this->createFileDocument('WopiRefresh', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');

        foreach (['REFRESH_LOCK', 'UNLOCK'] as $override) {
            $response = $this->call('POST', $notesId, '', ['x-wopi-override' => $override, 'x-wopi-lock' => 'L2'], '', $token);
            $this->assertSame(409, $response->status, $override);
            $this->assertSame('L1', $response->headers['X-WOPI-Lock'], $override);
        }
        $this->assertCount(1, $this->lockRows($notesId));
    }

    public function test_UNLOCKでロックが外れる(): void
    {
        $notesId = $this->createFileDocument('WopiUnlock', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');

        $response = $this->call('POST', $notesId, '', ['x-wopi-override' => 'UNLOCK', 'x-wopi-lock' => 'L1'], '', $token);

        $this->assertSame(200, $response->status);
        $this->assertCount(0, $this->lockRows($notesId));
    }

    public function test_古いIDが一致すれば付け替える(): void
    {
        $notesId = $this->createFileDocument('WopiRelock', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');

        $mismatch = $this->call('POST', $notesId, '', ['x-wopi-override' => 'LOCK', 'x-wopi-lock' => 'L3', 'x-wopi-oldlock' => 'X'], '', $token);
        $this->assertSame(409, $mismatch->status);

        $ok = $this->call('POST', $notesId, '', ['x-wopi-override' => 'LOCK', 'x-wopi-lock' => 'L2', 'x-wopi-oldlock' => 'L1'], '', $token);
        $this->assertSame(200, $ok->status);
        $rows = $this->lockRows($notesId);
        $this->assertCount(1, $rows);
        $this->assertSame('L2', $rows[0]['owner']);
    }

    public function test_ロックIDが空か長すぎれば400(): void
    {
        $notesId = $this->createFileDocument('WopiLockInvalid', 'v1');
        $token = $this->token($notesId);

        $this->assertSame(400, $this->lock($notesId, $token, '')->status);
        $this->assertSame(400, $this->lock($notesId, $token, str_repeat('a', 1025))->status);
        $this->assertSame(200, $this->lock($notesId, $token, str_repeat('a', 1024))->status, '上限ちょうどは取れる');
    }

    public function test_期限切れのロックは無いものとして同じIDで取り直せる(): void
    {
        $notesId = $this->createFileDocument('WopiLockExpired', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');
        $this->db->pquery('UPDATE vtiger_notes_webdav_locks SET created = created - 7200 WHERE notesid = ?', [$notesId]);

        $this->assertSame(200, $this->lock($notesId, $this->token($notesId), 'L2')->status, '別のIDでも取れる');
        $this->db->pquery('UPDATE vtiger_notes_webdav_locks SET created = created - 7200 WHERE notesid = ?', [$notesId]);
        $this->assertSame(200, $this->lock($notesId, $token, 'L2')->status, '同じIDでも取り直せる');
    }

    public function test_ロックでトークンを延ばす(): void
    {
        $notesId = $this->createFileDocument('WopiLockToken', 'v1');
        $issued = Documents_OfficeEdit::issueToken($notesId, self::ADMIN_USER_ID);
        $this->db->pquery('UPDATE vtiger_notes_webdav_tokens SET expires_at = ? WHERE notesid = ?', [date('Y-m-d H:i:s', time() + 30), $notesId]);

        $this->lock($notesId, $issued['token'], 'L1');

        $info = Documents_OfficeEdit::resolveToken($issued['token']);
        $this->assertNotNull($info);
        $this->assertEqualsWithDelta(time() + Documents_OnlineEditor::LOCK_TIMEOUT + 60, strtotime($info['expires_at']), 2);
    }

    public function test_デスクトップ版にはロックとして見えるがIDは見せない(): void
    {
        $notesId = $this->createFileDocument('WopiLockSeenByDesktop', 'v1', [], 'WopiLockSeenByDesktop.xlsx');
        $this->lock($notesId, $this->token($notesId), 'secret-lock-id');

        $locks = (new Documents_WebDav_LockBackend($notesId, self::ADMIN_USER_ID))
            ->getLocks($notesId . '/WopiLockSeenByDesktop.xlsx', false);

        $this->assertCount(1, $locks);
        $this->assertSame('', $locks[0]->owner);
    }

    // ---- PutFile -----------------------------------------------------------

    public function test_ロックが一致すれば新しい版として保存する(): void
    {
        $notesId = $this->createFileDocument('WopiPut', 'v1');
        $userId = $this->generalUserIdAt(0);
        $this->shareWithEveryone($notesId);
        $token = $this->token($notesId, $userId);
        $this->lock($notesId, $token, 'L1');
        $this->db->pquery('UPDATE vtiger_notes_webdav_locks SET created = created - 600 WHERE notesid = ?', [$notesId]);

        $response = $this->put($notesId, $token, 'v2', ['x-wopi-lock' => 'L1']);

        $this->assertSame(200, $response->status);
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
        $newHash = (string) $this->notesColumn($notesId, 'file_hash');
        $this->assertSame(hash('sha256', 'v2'), $newHash);
        $this->assertSame($newHash, $response->headers['X-WOPI-ItemVersion']);
        $this->assertArrayHasKey('LastModifiedTime', $this->json($response));
        $version = $this->currentVersion($notesId);
        $this->assertSame('LBL_VERSION_BROWSER_EDIT', $version['change_reason']);
        $this->assertSame($userId, (int) $version['created_by'], '作成者はトークンの利用者');
        $this->assertEqualsWithDelta(time(), (int) $this->lockRows($notesId)[0]['created'], 2, '保存でロックを延ばす');
    }

    public function test_ロックが違えば保存しない(): void
    {
        $notesId = $this->createFileDocument('WopiPutMismatch', 'v1');
        $token = $this->token($notesId);
        $this->lock($notesId, $token, 'L1');

        $response = $this->put($notesId, $token, 'v2', ['x-wopi-lock' => 'L2']);

        $this->assertSame(409, $response->status);
        $this->assertSame('L1', $response->headers['X-WOPI-Lock']);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_デスクトップ版で編集中は保存しない(): void
    {
        $notesId = $this->createFileDocument('WopiPutDesktop', 'v1');
        $this->insertDesktopLock($notesId);

        $response = $this->put($notesId, $this->token($notesId), 'v2', ['x-wopi-lock' => 'L1']);

        $this->assertSame(409, $response->status);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_ロックが無ければ保存する(): void
    {
        $notesId = $this->createFileDocument('WopiPutNoLock', 'v1');

        $response = $this->put($notesId, $this->token($notesId), 'v2');

        $this->assertSame(200, $response->status);
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_編集中に差し替えられていたら上書きしない(): void
    {
        $notesId = $this->createFileDocument('WopiPutStale', 'v1');
        $token = $this->token($notesId);

        $response = $this->put($notesId, $token, 'v2', ['x-cool-wopi-timestamp' => '2000-01-01T00:00:00Z']);

        $this->assertSame(409, $response->status);
        $this->assertSame(1010, $this->json($response)['COOLStatusCode']);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_上書きを選んだら保存する(): void
    {
        $notesId = $this->createFileDocument('WopiPutForce', 'v1');

        $response = $this->put($notesId, $this->token($notesId), 'v2', [
            'x-cool-wopi-timestamp' => '2000-01-01T00:00:00Z',
            'x-cool-wopi-forcesave' => 'true',
        ]);

        $this->assertSame(200, $response->status);
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_更新時刻が一致すれば保存する(): void
    {
        $notesId = $this->createFileDocument('WopiPutFresh', 'v1');
        $token = $this->token($notesId);
        $known = $this->json($this->call('GET', $notesId, '', [], '', $token))['LastModifiedTime'];

        $response = $this->put($notesId, $token, 'v2', ['x-cool-wopi-timestamp' => $known]);

        $this->assertSame(200, $response->status);
        $this->assertSame('2', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_空の保存は版にしない(): void
    {
        $notesId = $this->createFileDocument('WopiPutEmpty', 'v1');

        $response = $this->put($notesId, $this->token($notesId), '');

        $this->assertSame(200, $response->status);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    public function test_変更権限が無ければ403で保存しない(): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('WopiPutReadOnly');
        $this->setFolderPermissions($folderId, [['view', 'everyone', null]]);
        $notesId = $this->createFileDocument('WopiPutReadOnly', 'v1', ['folderid' => $folderId]);

        $response = $this->put($notesId, $this->token($notesId, $this->generalUserIdAt(0)), 'v2');

        $this->assertSame(403, $response->status);
        $this->assertSame('1', (string) $this->notesColumn($notesId, 'fileversion'));
    }

    // ---- 補助 --------------------------------------------------------------

    /** @param array<string, string> $headers */
    private function call(string $method, int $notesId, string $suffix, array $headers, string $body, string $token): Documents_Wopi_Response
    {
        $_FILES = [];
        return (new Documents_Wopi_Host())->process($method, '/crm/wopi.php/files/' . $notesId . $suffix, $headers, $body, $token);
    }

    /** @param array<string, string> $headers */
    private function put(int $notesId, string $token, string $content, array $headers = []): Documents_Wopi_Response
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $content);
        rewind($stream);
        $response = (new Documents_Wopi_Host())->process(
            'POST',
            '/crm/wopi.php/files/' . $notesId . '/contents',
            ['x-wopi-override' => 'PUT'] + $headers,
            $stream,
            $token
        );
        $this->clearCaches();
        return $response;
    }

    private function lock(int $notesId, string $token, string $lock): Documents_Wopi_Response
    {
        return $this->call('POST', $notesId, '', ['x-wopi-override' => 'LOCK', 'x-wopi-lock' => $lock], '', $token);
    }

    private function token(int $notesId, int $userId = self::ADMIN_USER_ID): string
    {
        return Documents_OfficeEdit::issueToken($notesId, $userId)['token'];
    }

    /** @return array<string, mixed> */
    private function json(Documents_Wopi_Response $response): array
    {
        $data = json_decode($response->bodyAsString(), true);
        $this->assertIsArray($data, '本文が JSON');
        return $data;
    }

    /** デスクトップ版 Office（WebDAV）のロックを置く */
    private function insertDesktopLock(int $notesId): void
    {
        $this->db->pquery(
            'INSERT INTO vtiger_notes_webdav_locks (notesid, uri, token, owner, scope, depth, timeout, created, userid)
             VALUES (?, ?, ?, ?, 1, 0, 600, ?, ?)',
            [$notesId, $notesId . '/a.xlsx', 'opaquelocktoken:desktop-' . $notesId, 'desktop', time(), self::ADMIN_USER_ID]
        );
    }

    /** @return list<array<string, mixed>> */
    private function lockRows(int $notesId): array
    {
        $result = $this->db->pquery('SELECT token, owner, timeout, created FROM vtiger_notes_webdav_locks WHERE notesid = ?', [$notesId]);
        $rows = [];
        for ($i = 0; $i < $this->db->num_rows($result); $i++) {
            $rows[] = $this->db->query_result_rowdata($result, $i);
        }
        return $rows;
    }

    /** @return array<string, mixed> */
    private function currentVersion(int $notesId): array
    {
        $result = $this->db->pquery(
            'SELECT change_reason, created_by FROM vtiger_notes_file_versions WHERE notesid = ? AND is_current = 1',
            [$notesId]
        );
        $this->assertSame(1, $this->db->num_rows($result));
        return $this->db->query_result_rowdata($result, 0);
    }

    private function auditCount(int $notesId, string $action): int
    {
        $result = $this->db->pquery('SELECT COUNT(*) AS c FROM vtiger_notes_audit_log WHERE notesid = ? AND action_type = ?', [$notesId, $action]);
        return (int) $this->db->query_result($result, 0, 'c');
    }

    private function lastAuditDetail(int $notesId, string $action): string
    {
        $result = $this->db->pquery(
            'SELECT action_detail FROM vtiger_notes_audit_log WHERE notesid = ? AND action_type = ? ORDER BY audit_id DESC LIMIT 1',
            [$notesId, $action]
        );
        return (string) $this->db->query_result($result, 0, 'action_detail');
    }

    /** 一般ユーザーも変更できるよう、ドキュメントを全員の編集可能フォルダに置く */
    private function shareWithEveryone(int $notesId): void
    {
        $this->usesFolders = true;
        $folderId = $this->createFolder('WopiShared' . $notesId);
        $this->setFolderPermissions($folderId, [['edit', 'everyone', null]]);
        $this->db->pquery('UPDATE vtiger_notes SET folderid = ? WHERE notesid = ?', [$folderId, $notesId]);
        $this->db->pquery('UPDATE vtiger_crmentity SET smownerid = ? WHERE crmid = ?', [$this->generalUserIdAt(0), $notesId]);
        $this->clearCaches();
    }
}
