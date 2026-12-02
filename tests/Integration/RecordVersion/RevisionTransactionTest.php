<?php

declare(strict_types=1);

namespace Tests\Integration\RecordVersion;

use mysqli;
use RecordVersion_Revision_Model;
use RecordVersion_Snapshot_Model;
use RecordVersion_Util_Helper;
use ReflectionMethod;
use Tests\Support\RecordVersionTestCase;

require_once dirname(__DIR__, 2) . '/Support/RecordVersionTestCase.php';

/**
 * 改版のトランザクションを、どの道を通っても閉じること
 *
 * DB の接続が持続的接続のとき、閉じないままのトランザクションと行ロックは接続に残り、
 * そのあとの改版が止まる。ここでは同じ接続（同じプロセス）で続けて改版できることと、
 * ほかの接続から行ロックが取れることで確かめる。
 */
final class RevisionTransactionTest extends RecordVersionTestCase
{
    private ?mysqli $other = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableVersioning();
    }

    protected function tearDown(): void
    {
        RecordVersion_Snapshot_Model::$memoryLimitBytes = null;
        if ($this->other !== null) {
            $this->other->rollback();
            $this->other->close();
            $this->other = null;
        }
        parent::tearDown();
    }

    public function test_改版の途中で例外が起きてもトランザクションを閉じ同じレコードを続けて改版できる(): void
    {
        $recordId = $this->createPotential('途中で例外');
        // 過去の版を作る途中で例外にする（メモリの上限を超えたときの例外）
        RecordVersion_Snapshot_Model::$memoryLimitBytes = 1;
        $failed = RecordVersion_Revision_Model::revise($recordId, '途中で止まる改版');
        RecordVersion_Snapshot_Model::$memoryLimitBytes = null;

        $this->assertFalse($failed['success']);
        $this->assertSame(0, $this->openTransactionCount(), 'トランザクションを閉じる');
        $this->assertTrue($this->canLockFromOtherConnection($recordId), 'ほかの接続から行ロックが取れる（行ロックが残っていない）');
        $this->assertSame(1, $this->currentVersion($recordId), '版は変えない');

        $result = RecordVersion_Revision_Model::revise($recordId, '続けて改版');
        $this->assertTrue($result['success'], $result['message']);
        $this->assertSame(0, $this->openTransactionCount());
        $this->assertSame('2', $this->otherVersion($recordId), 'ほかの接続からも確定した版が見える');
    }

    public function test_処理が止まったときに呼ぶ関数は開いたままのトランザクションをロールバックする(): void
    {
        $recordId = $this->createPotential('止まった');
        // 改版の途中で処理が止まった（die()・Fatal error）ときと同じ状態を作る：トランザクションを開いて書き込んだまま
        $begin = new ReflectionMethod(RecordVersion_Revision_Model::class, 'beginTransaction');
        $begin->invoke(null);
        $this->db->pquery('UPDATE vtiger_crmentity SET version = 99 WHERE crmid = ?', [$recordId]);
        $this->assertSame(1, $this->openTransactionCount());

        RecordVersion_Revision_Model::rollbackOpenTransaction();

        $this->assertSame(0, $this->openTransactionCount(), 'トランザクションを閉じる');
        $this->assertSame(1, $this->currentVersion($recordId), '書き込みをロールバックする');
        $this->assertTrue($this->canLockFromOtherConnection($recordId));
        RecordVersion_Revision_Model::rollbackOpenTransaction();
        $this->assertSame(0, $this->openTransactionCount(), '2 回呼んでも何もしない');
    }

    public function test_行ロックが取れないときはレコードが見つからないではなく別のメッセージで止める(): void
    {
        $recordId = $this->createPotential('ロック中');
        $other = $this->otherConnection();
        $other->begin_transaction();
        $other->query('SELECT version FROM vtiger_crmentity WHERE crmid = ' . $recordId . ' FOR UPDATE');
        $savedTimeout = RecordVersion_Util_Helper::toInt($this->scalar('SELECT @@SESSION.innodb_lock_wait_timeout'));
        $this->db->pquery('SET SESSION innodb_lock_wait_timeout = 1', []);
        try {
            $result = RecordVersion_Revision_Model::revise($recordId, 'ロック中の改版');
        } finally {
            $this->db->pquery('SET SESSION innodb_lock_wait_timeout = ?', [$savedTimeout]);
            $other->rollback();
        }

        $this->assertFalse($result['success']);
        $this->assertSame(vtranslate('LBL_RECORD_LOCKED', 'RecordVersion'), $result['message']);
        $this->assertNotSame(vtranslate('LBL_RECORD_NOT_FOUND', 'RecordVersion'), $result['message']);
        $this->assertSame(0, $this->openTransactionCount());
        $this->assertSame(1, $this->currentVersion($recordId), '版は変えない');
    }

    /**
     * ADOdb の入れ子のトランザクションの深さ（0 なら閉じている）
     */
    private function openTransactionCount(): int
    {
        return RecordVersion_Util_Helper::toInt($this->db->database->transOff);
    }

    /**
     * ほかの接続から見た版番号（確定した値）
     */
    private function otherVersion(int $recordId): ?string
    {
        $result = $this->otherConnection()->query('SELECT version FROM vtiger_crmentity WHERE crmid = ' . $recordId);
        if (!($result instanceof \mysqli_result)) {
            return null;
        }
        $row = $result->fetch_row();
        return $row === null ? null : RecordVersion_Util_Helper::toStr($row[0]);
    }

    private function canLockFromOtherConnection(int $recordId): bool
    {
        $other = $this->otherConnection();
        $other->query('SET SESSION innodb_lock_wait_timeout = 1');
        $other->begin_transaction();
        try {
            return $other->query('SELECT version FROM vtiger_crmentity WHERE crmid = ' . $recordId . ' FOR UPDATE') !== false;
        } catch (\mysqli_sql_exception $e) {
            return false;
        } finally {
            $other->rollback();
        }
    }

    /**
     * テスト用 DB への、もう 1 本の（持続的でない）接続
     */
    private function otherConnection(): mysqli
    {
        if ($this->other === null) {
            /** @var array<string, string> $config */
            $config = $GLOBALS['dbconfig'];
            $port = (int) ltrim((string) ($config['db_port'] ?? ''), ':');
            $this->other = new mysqli($config['db_server'], $config['db_username'], $config['db_password'], $config['db_name'], $port > 0 ? $port : 3306);
            $this->other->set_charset('utf8mb4');
        }
        return $this->other;
    }
}
