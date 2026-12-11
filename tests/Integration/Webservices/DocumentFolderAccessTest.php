<?php

declare(strict_types=1);

namespace Tests\Integration\Webservices;

use Tests\Support\DocumentsTestCase;
use WebserviceDocumentFolderAccess;
use WebServiceErrorCode;
use WebServiceException;

/**
 * webservice.php の入口（WebserviceDocumentFolderAccess::enforce()）で、ドキュメントのフォルダ権限が効くこと。
 *
 * 標準の権限判定（isPermitted / EntityMeta）はフォルダを見ないため、一般ユーザーが自分のアクセスキーで
 * webservice.php を呼ぶと、参照できないフォルダのドキュメントの取得・query と、変更できないフォルダの
 * ドキュメントの更新・削除ができていた。
 */
final class DocumentFolderAccessTest extends DocumentsTestCase
{
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $root = dirname(__DIR__, 3);
        require_once $root . '/include/Webservices/Utils.php';
        require_once $root . '/include/Webservices/Retrieve.php';
        require_once $root . '/include/Webservices/Query.php';
        require_once $root . '/include/Webservices/Create.php';
        require_once $root . '/include/Webservices/Update.php';
        require_once $root . '/include/Webservices/Revise.php';
        require_once $root . '/include/Webservices/Delete.php';
        require_once $root . '/include/Webservices/DocumentFolderAccess.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        WebserviceDocumentFolderAccess::enforce();
    }

    protected function tearDown(): void
    {
        WebserviceDocumentFolderAccess::enforce(false);
        $this->cleanFolders();
        parent::tearDown();
    }

    public function testRetrieveIsDeniedForUnreadableFolder(): void
    {
        $readable = $this->documentInFolder('WsReadable', [['view', 'everyone', null]]);
        $unreadable = $this->documentInFolder('WsUnreadable', []);
        $user = $this->generalUser();

        $result = vtws_retrieve($this->wsId($readable), $user);
        self::assertSame($this->wsId($readable), $result['id']);

        $this->assertAccessDenied(fn () => vtws_retrieve($this->wsId($unreadable), $user));
    }

    public function testQueryReturnsOnlyReadableFolders(): void
    {
        $readable = $this->documentInFolder('WsQueryReadable', [['view', 'everyone', null]]);
        $unreadable = $this->documentInFolder('WsQueryUnreadable', []);
        $user = $this->generalUser();
        $ids = "('" . $this->wsId($readable) . "','" . $this->wsId($unreadable) . "')";

        $rows = vtws_query("SELECT id FROM Documents WHERE id IN {$ids};", $user);
        self::assertSame([$this->wsId($readable)], array_column($rows, 'id'));

        $count = vtws_query("SELECT count(*) FROM Documents WHERE id IN {$ids};", $user);
        self::assertSame(1, (int) $count[0]['count'], '件数も一覧と同じ条件で絞る');
    }

    public function testUpdateAndDeleteAreDeniedForViewOnlyFolder(): void
    {
        $notesId = $this->documentInFolder('WsViewOnly', [['view', 'everyone', null]]);
        $user = $this->generalUser();

        $this->assertAccessDenied(fn () => vtws_revise(['id' => $this->wsId($notesId), 'notecontent' => 'x'], $user));
        $this->assertAccessDenied(fn () => vtws_delete($this->wsId($notesId), $user));
        self::assertSame(0, (int) $this->db->query_result(
            $this->db->pquery('SELECT deleted FROM vtiger_crmentity WHERE crmid = ?', [$notesId]),
            0,
            'deleted'
        ));
    }

    public function testMovingToViewOnlyFolderIsDenied(): void
    {
        $notesId = $this->documentInFolder('WsMove', [['edit', 'everyone', null]]);
        $viewOnly = $this->folderWithPermissions([['view', 'everyone', null]]);
        $editable = $this->folderWithPermissions([['edit', 'everyone', null]]);
        $user = $this->generalUser();

        $this->assertFolderReadonly(fn () => vtws_revise(['id' => $this->wsId($notesId), 'folderid' => $this->folderWsId($viewOnly)], $user));
        self::assertNotSame((string) $viewOnly, (string) $this->notesColumn($notesId, 'folderid'));

        vtws_revise(['id' => $this->wsId($notesId), 'folderid' => $this->folderWsId($editable)], $user);
        self::assertSame((string) $editable, (string) $this->notesColumn($notesId, 'folderid'), '書き込めるフォルダへは移動できる');
    }

    public function testCreateInViewOnlyFolderIsDenied(): void
    {
        $viewOnly = $this->folderWithPermissions([['view', 'everyone', null]]);
        $editable = $this->folderWithPermissions([['edit', 'everyone', null]]);
        $user = $this->generalUser();

        $this->assertFolderReadonly(fn () => vtws_create('Documents', $this->newDocument('WsCreateDenied', $viewOnly, $user), $user));

        $created = vtws_create('Documents', $this->newDocument('WsCreateAllowed', $editable, $user), $user);
        self::assertSame($this->folderWsId($editable), $created['folderid'], '書き込めるフォルダには登録できる');
    }

    public function testNotEnforcedKeepsPreviousBehavior(): void
    {
        $unreadable = $this->documentInFolder('WsNotEnforced', []);
        $user = $this->generalUser();
        WebserviceDocumentFolderAccess::enforce(false);

        $result = vtws_retrieve($this->wsId($unreadable), $user);
        self::assertSame($this->wsId($unreadable), $result['id'], '入口で効かせない場合（顧客ポータル等）は従来どおり');
    }

    public function testRelatedQueryIsRestrictedToReadableFolders(): void
    {
        $readableFolder = $this->folderWithPermissions([['view', 'everyone', null]]);
        $this->folderWithPermissions([]);
        $this->generalUser();

        $query = WebserviceDocumentFolderAccess::restrictRelatedQuery(
            'Documents',
            'SELECT vtiger_notes.notesid FROM vtiger_notes WHERE 1=1 ORDER BY vtiger_notes.title'
        );
        self::assertMatchesRegularExpression('/ AND vtiger_notes\.folderid IN \([0-9,]*\b' . $readableFolder . '\b[0-9,]*\) ORDER BY /', $query);
        self::assertSame('SELECT 1', WebserviceDocumentFolderAccess::restrictRelatedQuery('Accounts', 'SELECT 1'));
    }

    public function testAdminIsNotRestricted(): void
    {
        $unreadable = $this->documentInFolder('WsAdmin', []);

        $result = vtws_retrieve($this->wsId($unreadable), $GLOBALS['current_user']);
        self::assertSame($this->wsId($unreadable), $result['id']);
    }

    private function assertAccessDenied(callable $call, ?string $message = null): void
    {
        try {
            $call();
            self::fail('権限の無い操作は WebServiceException（ACCESSDENIED）になるはず');
        } catch (WebServiceException $e) {
            self::assertSame(WebServiceErrorCode::$ACCESSDENIED, $e->code);
            if ($message !== null) {
                self::assertSame($message, $e->getMessage());
            }
        }
    }

    /** フォルダに書き込めないことによる拒否（入力の不備など別の理由の拒否と区別する） */
    private function assertFolderReadonly(callable $call): void
    {
        $this->assertAccessDenied($call, vtranslate('LBL_DOCUMENT_READONLY', 'Documents'));
    }

    /** @return array<string, string> */
    private function newDocument(string $suffix, int $folderId, object $user): array
    {
        return [
            'notes_title' => self::PREFIX . $suffix,
            'folderid' => $this->folderWsId($folderId),
            'filelocationtype' => 'E',
            'filename' => 'http://example.com/spec-test',
            'filestatus' => '1',
            'assigned_user_id' => vtws_getWebserviceEntityId('Users', (int) $user->id),
        ];
    }

    private function folderWsId(int $folderId): string
    {
        return vtws_getWebserviceEntityId('DocumentFolders', $folderId);
    }

    /** @param array<int,array{0:string,1:string,2:string|int|null}> $permissions */
    private function documentInFolder(string $suffix, array $permissions): int
    {
        return $this->createDocument($suffix, ['folderid' => $this->folderWithPermissions($permissions)]);
    }

    /** @param array<int,array{0:string,1:string,2:string|int|null}> $permissions */
    private function folderWithPermissions(array $permissions): int
    {
        $folderId = $this->createFolder('WsFolder');
        $this->setFolderPermissions($folderId, $permissions);
        return $folderId;
    }

    private function wsId(int $recordId): string
    {
        return vtws_getWebserviceEntityId('Documents', $recordId);
    }

    /** 一般ユーザーでログインし、webservice に渡す利用者オブジェクトを返す */
    private function generalUser(): object
    {
        $result = $this->db->pquery(
            "SELECT id FROM vtiger_users WHERE is_admin = 'off' AND deleted = 0 AND status = 'Active' ORDER BY id",
            []
        );
        if ($result === false || $this->db->num_rows($result) === 0) {
            self::markTestSkipped('一般ユーザーがいないため飛ばします');
        }
        $this->loginAs((int) $this->db->query_result($result, 0, 'id'));
        return $GLOBALS['current_user'];
    }
}
