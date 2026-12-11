<?php

declare(strict_types=1);

namespace Tests\Integration\Documents;

use AppException;
use Documents_QuickUpload_Action;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use Tests\Support\RecordPermissionTestCase;
use Vtiger_Record_Model;
use Vtiger_Request;

/**
 * クイックアップロード（Documents_QuickUpload_Action）の関連付け先の確認。
 *
 * 関連付けは関連リストからの紐付け（apis/RelationAPI.php）と同じく、親レコードの詳細を見られることを条件にする。
 * 見られないレコードや、parent_module と実際のモジュールが違うレコードは、ファイルを保存する前に拒否する。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class QuickUploadParentPermissionTest extends RecordPermissionTestCase
{
    protected static function boot(): void
    {
        parent::boot();
        require_once dirname(__DIR__, 3) . '/modules/Documents/actions/QuickUpload.php';
    }

    public function testNoParentReturnsNull(): void
    {
        self::assertNull($this->parentRecord([]));
    }

    public function testReturnsAccessibleParent(): void
    {
        $result = $this->db->pquery(
            'SELECT c.crmid FROM vtiger_crmentity c INNER JOIN vtiger_account a ON a.accountid = c.crmid WHERE c.deleted = 0 LIMIT 1',
            []
        );
        if ($this->db->num_rows($result) === 0) {
            self::markTestSkipped('テスト用 DB に顧客企業のレコードが無い');
        }
        $recordId = (int) $this->db->query_result($result, 0, 'crmid');

        $parent = $this->parentRecord(['parent_module' => 'Accounts', 'parent_id' => (string) $recordId]);

        self::assertInstanceOf(Vtiger_Record_Model::class, $parent);
        self::assertSame($recordId, (int) $parent->getId());
    }

    public function testRejectsRecordWithoutDetailView(): void
    {
        $recordId = $this->insertEntity('Accounts', 'PHPUNIT クイックアップロード');
        $restricted = $this->createRestrictedUser(['Accounts' => ['DetailView']]);
        $this->setCurrentUser($restricted);

        $this->expectException(AppException::class);
        $this->parentRecord(['parent_module' => 'Accounts', 'parent_id' => (string) $recordId]);
    }

    public function testRejectsModuleMismatch(): void
    {
        $recordId = $this->insertEntity('Potentials', 'PHPUNIT クイックアップロード');

        $this->expectException(AppException::class);
        $this->parentRecord(['parent_module' => 'Accounts', 'parent_id' => (string) $recordId]);
    }

    public function testRejectsPartialParameters(): void
    {
        foreach ([['parent_module' => 'Accounts'], ['parent_id' => '1'], ['parent_module' => 'Accounts', 'parent_id' => 'x']] as $params) {
            try {
                $this->parentRecord($params);
                self::fail('関連付け先の指定が不完全なら拒否するはず: ' . json_encode($params));
            } catch (AppException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    /** @param array<string, string> $params */
    private function parentRecord(array $params): ?Vtiger_Record_Model
    {
        $method = new ReflectionMethod(Documents_QuickUpload_Action::class, 'getParentRecordModel');
        $method->setAccessible(true);
        $result = $method->invoke(new Documents_QuickUpload_Action(), new Vtiger_Request($params));
        return $result instanceof Vtiger_Record_Model ? $result : null;
    }
}
