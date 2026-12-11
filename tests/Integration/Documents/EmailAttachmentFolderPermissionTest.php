<?php

declare(strict_types=1);

namespace Tests\Integration\Documents;

use Emails_MassSaveAjax_View;
use Emails_Record_Model;
use Tests\Support\DocumentsTestCase;

/**
 * メールの添付経路でドキュメントのフォルダ権限が効くこと。
 *
 * - Emails_Record_Model::isAttachmentAccessible: メール画面の添付ダウンロード（Emails_DownloadFile_Action）と、
 *   送信時の既存添付の複製（Emails_MassSaveAjax_View の attachments[][fileid]）が使う
 * - Emails_MassSaveAjax_View::filterAttachableDocumentIds: 送信時に添付するドキュメント
 *   （documentids と attachments[][docid]）を絞る
 *
 * 標準の isPermitted はフォルダ権限を見ないため、フォルダの参照権限も確かめる。
 */
final class EmailAttachmentFolderPermissionTest extends DocumentsTestCase
{
    /** @var list<int> */
    private array $attachmentIds = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        require_once dirname(__DIR__, 3) . '/modules/Emails/models/Record.php';
        require_once dirname(__DIR__, 3) . '/modules/Emails/views/MassSaveAjax.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->attachmentIds as $attachmentId) {
            $this->db->pquery('DELETE FROM vtiger_seattachmentsrel WHERE attachmentsid = ?', [$attachmentId]);
            $this->db->pquery('DELETE FROM vtiger_attachments WHERE attachmentsid = ?', [$attachmentId]);
        }
        $this->cleanFolders();
        parent::tearDown();
    }

    public function testDocumentFileInUnreadableFolderIsNotAccessible(): void
    {
        $attachmentId = $this->documentAttachmentInFolder([]);
        $this->loginAs($this->generalUserId());

        self::assertFalse(Emails_Record_Model::isAttachmentAccessible($attachmentId), '参照できないフォルダのファイルは添付経路でも取れない');
    }

    public function testDocumentFileInReadableFolderIsAccessible(): void
    {
        $attachmentId = $this->documentAttachmentInFolder([['view', 'everyone', null]]);
        $this->loginAs($this->generalUserId());

        self::assertTrue(Emails_Record_Model::isAttachmentAccessible($attachmentId));
    }

    public function testAdminCanAccessAnyFolder(): void
    {
        $attachmentId = $this->documentAttachmentInFolder([]);

        self::assertTrue(Emails_Record_Model::isAttachmentAccessible($attachmentId));
    }

    public function testDocumentsInUnreadableFolderAreNotAttached(): void
    {
        $readable = $this->createDocument('MailDocReadable', ['folderid' => $this->folderWithPermissions([['view', 'everyone', null]])]);
        $unreadable = $this->createDocument('MailDocUnreadable', ['folderid' => $this->folderWithPermissions([])]);
        $this->loginAs($this->generalUserId());

        self::assertSame(
            [$readable],
            Emails_MassSaveAjax_View::filterAttachableDocumentIds([(string) $readable, (string) $unreadable, 'x']),
            '参照できないフォルダのドキュメントと数字でない ID は添付しない'
        );
    }

    public function testAdminCanAttachDocumentsInAnyFolder(): void
    {
        $unreadable = $this->createDocument('MailDocUnreadable', ['folderid' => $this->folderWithPermissions([])]);

        self::assertSame([$unreadable], Emails_MassSaveAjax_View::filterAttachableDocumentIds([(string) $unreadable]));
    }

    /** @param array<int,array{0:string,1:string,2:string|int|null}> $permissions */
    private function folderWithPermissions(array $permissions): int
    {
        $folderId = $this->createFolder('MailDocFolder');
        $this->setFolderPermissions($folderId, $permissions);
        return $folderId;
    }

    /**
     * 指定した権限のフォルダにドキュメントを作り、そのファイルの添付行を作る
     *
     * @param array<int,array{0:string,1:string,2:string|int|null}> $permissions
     */
    private function documentAttachmentInFolder(array $permissions): int
    {
        $folderId = $this->createFolder('MailAttachFolder');
        $this->setFolderPermissions($folderId, $permissions);
        $notesId = $this->createDocument('MailAttachDoc', ['folderid' => $folderId]);

        $attachmentId = (int) $this->db->getUniqueID('vtiger_crmentity');
        $this->attachmentIds[] = $attachmentId;
        $this->db->pquery(
            'INSERT INTO vtiger_attachments (attachmentsid, name, type, path, storedname) VALUES (?, ?, ?, ?, ?)',
            [$attachmentId, 'spec.txt', 'text/plain', 'storage/', 'spec.txt']
        );
        $this->db->pquery('INSERT INTO vtiger_seattachmentsrel (crmid, attachmentsid) VALUES (?, ?)', [$notesId, $attachmentId]);

        return $attachmentId;
    }

    private function generalUserId(): int
    {
        $result = $this->db->pquery(
            "SELECT id FROM vtiger_users WHERE is_admin = 'off' AND deleted = 0 AND status = 'Active' ORDER BY id",
            []
        );
        if ($result === false || $this->db->num_rows($result) === 0) {
            self::markTestSkipped('一般ユーザーがいないため飛ばします');
        }

        return (int) $this->db->query_result($result, 0, 'id');
    }
}
