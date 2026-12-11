<?php

declare(strict_types=1);

namespace Tests\Integration\Documents;

use Documents_DetailAPI_Api;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use Tests\Support\RecordPermissionTestCase;
use Users_Record_Model;

/**
 * ドキュメント詳細 API（Documents_DetailAPI_Api）が、見る人の権限を超えた値を返さないこと。
 *
 * - 関連レコードは、詳細を見られるものだけ返す
 * - 取引のサマリ（日付・金額）は、関連先の項目を見られる場合だけ返す
 * - プロファイルで非表示にした Documents の項目（notecontent など）は値を返さない
 *
 * ドキュメントは「全員が編集できる」初期フォルダ（folderid=1）に直接作る。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DetailApiPermissionTest extends RecordPermissionTestCase
{
    /** @var list<int> 作った vtiger_notes / vtiger_invoice / vtiger_senotesrel の行 */
    private array $notesIds = [];

    private array $invoiceIds = [];

    protected static function boot(): void
    {
        parent::boot();
        $root = dirname(__DIR__, 3);
        vimport('includes.runtime.Viewer');
        require_once $root . '/modules/Documents/apis/DetailAPI.php';
    }

    protected function tearDown(): void
    {
        foreach ($this->notesIds as $notesId) {
            $this->db->pquery('DELETE FROM vtiger_senotesrel WHERE notesid = ?', [$notesId]);
            $this->db->pquery('DELETE FROM vtiger_notes WHERE notesid = ?', [$notesId]);
        }
        foreach ($this->invoiceIds as $invoiceId) {
            $this->db->pquery('DELETE FROM vtiger_invoice WHERE invoiceid = ?', [$invoiceId]);
        }
        parent::tearDown();
    }

    public function testHidesRelatedRecordsAndFieldsTheViewerCannotSee(): void
    {
        $restricted = $this->createRestrictedUser(['Accounts' => ['DetailView']]);
        $accountId = $this->insertEntity('Accounts', 'PHPUNIT 見られない取引先');
        $contactId = $this->insertEntity('Contacts', 'PHPUNIT 見られる顧客担当者', (int) $restricted->getId());
        $notesId = $this->insertDocument('秘密のメモ', [$accountId, $contactId]);

        $this->setCurrentUser($restricted);
        $detail = $this->detail($notesId, $restricted);

        $relatedIds = array_map(static fn ($r) => (int) $r['id'], $detail['related_records']);
        self::assertSame([$contactId], $relatedIds, '詳細を見られない関連レコードは返さない');
        // createRestrictedUser のプロファイルは項目権限の行を持たないため、Documents の項目はすべて非表示になる
        self::assertSame('', $detail['notecontent'], '非表示の項目の値は返さない');
    }

    public function testAdminSeesEverything(): void
    {
        $accountId = $this->insertEntity('Accounts', 'PHPUNIT 取引先');
        $notesId = $this->insertDocument('メモ本文', [$accountId]);

        $detail = $this->detail($notesId, $this->user);

        self::assertSame([$accountId], array_map(static fn ($r) => (int) $r['id'], $detail['related_records']));
        self::assertSame('メモ本文', $detail['notecontent']);
    }

    public function testTransactionSummaryReadsColumnsFromFieldDefinitions(): void
    {
        $invoiceId = $this->insertEntity('Invoice', 'PHPUNIT 請求書');
        $this->invoiceIds[] = $invoiceId;
        $this->db->pquery(
            'INSERT INTO vtiger_invoice (invoiceid, subject, invoicedate, total) VALUES (?, ?, ?, ?)',
            [$invoiceId, 'PHPUNIT 請求書', '2026-12-01', 12345]
        );

        $method = new ReflectionMethod(Documents_DetailAPI_Api::class, 'getTransactionSummary');
        $method->setAccessible(true);
        $summary = $method->invoke(new Documents_DetailAPI_Api(), $this->db, $invoiceId, 'Invoice');

        self::assertIsArray($summary);
        self::assertSame('2026-12-01', $summary['date']);
        self::assertSame(12345.0, (float) $summary['amount'], '合計は項目名（hdnGrandTotal）ではなく列名（total）で読む');
    }

    /** @param list<int> $relatedIds */
    private function insertDocument(string $noteContent, array $relatedIds): int
    {
        $notesId = $this->insertEntity('Documents', 'PHPUNIT ドキュメント');
        $this->notesIds[] = $notesId;
        $this->db->pquery(
            'INSERT INTO vtiger_notes (notesid, note_no, title, folderid, notecontent, filelocationtype) VALUES (?, ?, ?, 1, ?, ?)',
            [$notesId, 'PHPUNIT' . $notesId, 'PHPUNIT ドキュメント', $noteContent, 'E']
        );
        foreach ($relatedIds as $relatedId) {
            $this->db->pquery('INSERT INTO vtiger_senotesrel (crmid, notesid) VALUES (?, ?)', [$relatedId, $notesId]);
        }
        return $notesId;
    }

    /** @return array<string, mixed> */
    private function detail(int $notesId, Users_Record_Model $user): array
    {
        $this->setCurrentUser($user);
        Users_Record_Model::$currentUserModels[(int) $user->getId()] = $user;
        $method = new ReflectionMethod(Documents_DetailAPI_Api::class, 'getDocumentDetail');
        $method->setAccessible(true);
        $result = $method->invoke(new Documents_DetailAPI_Api(), $notesId);
        self::assertIsArray($result);
        return $result;
    }
}
