<?php

namespace Tests\Support;

/**
 * Office での編集（WebDAV）・ブラウザでの編集（WOPI）のテストで共通に使う準備・後片付け
 *
 * DocumentsTestCase を継承したテストで使う（$this->db・createDocument・PREFIX を使う）。
 */
trait OfficeEditFixtures
{
    /**
     * 実ファイルを添付したドキュメントを作る
     *
     * @param array<string,mixed> $fields
     */
    protected function createFileDocument(string $suffix, string $content, array $fields = [], ?string $fileName = null): int
    {
        $this->setUploadedFile($content, false, $fileName ?? ($suffix . '.xlsx'));
        $notesId = $this->createDocument($suffix, array_merge([
            'filelocationtype' => 'I',
            'filename' => '',
        ], $fields));
        $_FILES = [];

        return $notesId;
    }

    /** 画面からのアップロード（webdav=true なら Office からの保存）を $_FILES に置く */
    protected function setUploadedFile(string $content, bool $webdav, string $name = 'a.xlsx'): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'spec');
        file_put_contents($tmp, $content);
        $_FILES = ['filename' => [
            'name' => $name,
            'type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'tmp_name' => $tmp,
            'error' => UPLOAD_ERR_OK,
            'size' => strlen($content),
        ]];
        if ($webdav) {
            $_FILES['filename']['webdav'] = true;
        }
    }

    protected function generalUserIdAt(int $index): int
    {
        $result = $this->db->pquery(
            "SELECT id FROM vtiger_users
             WHERE is_admin = 'off' AND deleted = 0 AND status = 'Active' ORDER BY id",
            []
        );
        if ($result === false || $this->db->num_rows($result) <= $index) {
            $this->markTestSkipped('一般ユーザーが足りないため飛ばします');
        }

        return (int) $this->db->query_result($result, $index, 'id');
    }

    /** テストで作ったドキュメントのトークン・ロックを消す */
    protected function cleanWebDav(): void
    {
        foreach ($this->testNotesIds() as $notesId) {
            $this->db->pquery('DELETE FROM vtiger_notes_webdav_tokens WHERE notesid = ?', [$notesId]);
            $this->db->pquery('DELETE FROM vtiger_notes_webdav_locks WHERE notesid = ?', [$notesId]);
        }
    }

    /** テストで作った添付ファイル（全版）と実ファイルを消す */
    protected function cleanAttachments(): void
    {
        foreach ($this->testNotesIds() as $notesId) {
            $result = $this->db->pquery(
                'SELECT a.attachmentsid, a.path, a.storedname FROM vtiger_attachments a
                 WHERE a.attachmentsid IN (
                    SELECT attachmentsid FROM vtiger_seattachmentsrel WHERE crmid = ?
                    UNION SELECT attachmentsid FROM vtiger_notes_file_versions WHERE notesid = ?)',
                [$notesId, $notesId]
            );
            for ($i = 0; $i < $this->db->num_rows($result); $i++) {
                $row = $this->db->query_result_rowdata($result, $i);
                $path = $row['path'] . $row['attachmentsid'] . '_' . $row['storedname'];
                if (is_file($path)) {
                    unlink($path);
                }
                $this->db->pquery('DELETE FROM vtiger_attachments WHERE attachmentsid = ?', [$row['attachmentsid']]);
                $this->db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', [$row['attachmentsid']]);
            }
            $this->db->pquery('DELETE FROM vtiger_seattachmentsrel WHERE crmid = ?', [$notesId]);
        }
    }

    /** @return array<int,int> */
    protected function testNotesIds(): array
    {
        $result = $this->db->pquery('SELECT notesid FROM vtiger_notes WHERE title LIKE ?', [self::PREFIX . '%']);
        $ids = [];
        for ($i = 0; $result && $i < $this->db->num_rows($result); $i++) {
            $ids[] = (int) $this->db->query_result($result, $i, 'notesid');
        }

        return $ids;
    }
}
