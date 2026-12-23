<?php

declare(strict_types=1);

namespace Tests\Integration\RecordVersion;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RecordVersion_Config_Model;
use RecordVersion_Revision_Model;
use RecordVersion_Util_Helper;
use Tests\Support\RecordVersionTestCase;
use Vtiger_Module_Model;
use Vtiger_Relation_Model;

require_once dirname(__DIR__, 2) . '/Support/RecordVersionTestCase.php';

/**
 * 画面の「改版」と同じ状態（リクエストのモジュールが RecordVersion）で、1 対多・多対多の関連を版に含めて改版する
 *
 * 本家の関連の一覧（CRMEntity::get_dependents_list()・get_related_list()）は、リクエストのモジュール
 * （global $currentModule）のクラスを読み込む。RecordVersion のままだと、そのクラスのファイルが無いため
 * die() で処理が止まる。die() は PHPUnit ごと終わらせてしまう（終了コードも 0 になる）ため、
 * 別のプロセスで動かし、止まったときにテストの失敗として拾えるようにする。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ReviseWithRelationsTest extends RecordVersionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableVersioning();
    }

    public function test_1対多の関連を版に含めて画面と同じ状態で改版できる(): void
    {
        $invoiceId = (int) $this->scalar(
            "SELECT i.invoiceid FROM vtiger_invoice i JOIN vtiger_crmentity c ON c.crmid = i.invoiceid AND c.deleted = 0 ORDER BY i.invoiceid LIMIT 1"
        );
        if ($invoiceId === 0) {
            self::markTestSkipped('請求がテスト用DBに無いため飛ばします');
        }
        $relationId = $this->relationId('Invoice', 'get_dependents_list');
        $recordId = $this->createPotential('1対多');
        $savedPotentialId = $this->scalar('SELECT potential_id FROM vtiger_invoice WHERE invoiceid = ?', [$invoiceId]);
        $this->db->pquery('UPDATE vtiger_invoice SET potential_id = ? WHERE invoiceid = ?', [$recordId, $invoiceId]);
        try {
            $relation = $this->reviseAsScreen($recordId, $relationId);
        } finally {
            $this->db->pquery('UPDATE vtiger_invoice SET potential_id = ? WHERE invoiceid = ?', [$savedPotentialId === '' ? null : $savedPotentialId, $invoiceId]);
        }
        $this->assertSame('Invoice', $relation['related_module'] ?? null);
        $this->assertContains($invoiceId, $this->relatedIds($relation), '過去の版に、そのときの請求を残す');
    }

    public function test_多対多の関連を版に含めて画面と同じ状態で改版できる(): void
    {
        $serviceId = (int) $this->scalar(
            "SELECT s.serviceid FROM vtiger_service s JOIN vtiger_crmentity c ON c.crmid = s.serviceid AND c.deleted = 0 ORDER BY s.serviceid LIMIT 1"
        );
        if ($serviceId === 0) {
            self::markTestSkipped('サービスがテスト用DBに無いため飛ばします');
        }
        $relationId = $this->relationId('Services', 'get_related_list');
        $recordId = $this->createPotential('多対多');
        Vtiger_Relation_Model::getInstance(Vtiger_Module_Model::getInstance(self::MODULE), Vtiger_Module_Model::getInstance('Services'))
            ?->addRelation($recordId, $serviceId);
        try {
            $relation = $this->reviseAsScreen($recordId, $relationId);
        } finally {
            $this->db->pquery('DELETE FROM vtiger_crmentityrel WHERE crmid = ? OR relcrmid = ?', [$recordId, $recordId]);
        }
        $this->assertSame('Services', $relation['related_module'] ?? null);
        $this->assertContains($serviceId, $this->relatedIds($relation), '過去の版に、そのときのサービスを残す');
    }

    /**
     * 版に含める関連をその 1 本にして、リクエストのモジュールを RecordVersion にした状態で改版する
     *
     * @return array<string, mixed> 過去の版（版 1）に保存した関連
     */
    private function reviseAsScreen(int $recordId, int $relationId): array
    {
        global $currentModule;
        RecordVersion_Config_Model::saveIncludedRelationIds($this->tabId, [$relationId]);
        $savedModule = $currentModule;
        $currentModule = RecordVersion_Config_Model::MODULE_NAME;
        try {
            $result = RecordVersion_Revision_Model::revise($recordId, '関連を含めた改版');
            $this->assertSame(RecordVersion_Config_Model::MODULE_NAME, $currentModule, '改版のあと、リクエストのモジュールを元に戻す');
        } finally {
            $currentModule = $savedModule;
        }
        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(2, $this->currentVersion($recordId));
        return $this->snapshotRelation($recordId, 0);
    }

    private function relationId(string $relatedModule, string $functionName): int
    {
        $relationId = (int) $this->scalar(
            'SELECT relation_id FROM vtiger_relatedlists WHERE tabid = ? AND related_tabid = ? AND name = ? LIMIT 1',
            [$this->tabId, getTabid($relatedModule), $functionName]
        );
        if ($relationId === 0) {
            self::markTestSkipped("案件の {$relatedModule} の関連（{$functionName}）がテスト用DBに無いため飛ばします");
        }
        return $relationId;
    }

    /**
     * @param array<string, mixed> $relation
     * @return list<int>
     */
    private function relatedIds(array $relation): array
    {
        $ids = [];
        foreach (RecordVersion_Util_Helper::toList($relation['records'] ?? []) as $item) {
            $ids[] = RecordVersion_Util_Helper::toInt(RecordVersion_Util_Helper::toArray($item)['id'] ?? 0);
        }
        return $ids;
    }
}
