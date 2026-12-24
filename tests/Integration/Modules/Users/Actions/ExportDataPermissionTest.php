<?php

declare(strict_types=1);

namespace Tests\Integration\Modules\Users\Actions;

use AppException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Tests\Support\RecordPermissionTestCase;
use Users;
use Users_ExportData_Action;
use Users_Record_Model;
use Vtiger_Request;

/**
 * 別のモジュールの入口（module=Accounts&source_module=Users）から回されたユーザーのエクスポート
 *
 * - 一般ユーザーは拒否する（取引先のエクスポート権限があっても）
 * - 管理者は Users へ回し直さずに出力する
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ExportDataPermissionTest extends RecordPermissionTestCase
{
    public function testRejectsNonAdminFromAnotherModuleEntry(): void
    {
        $restricted = $this->createRestrictedUser([]);
        $this->setCurrentUser($restricted);

        $this->expectException(AppException::class);
        $this->export(self::idOf($restricted));
    }

    public function testAdminExportFromAnotherModuleEntryFinishes(): void
    {
        $this->setCurrentUser($this->user);
        $userId = self::idOf($this->user);
        $result = $this->db->pquery('SELECT user_name FROM vtiger_users WHERE id = ?', [$userId]);
        $userName = (string) $this->db->query_result($result, 0, 'user_name');
        $this->assertNotSame('', $userName);

        $csv = $this->export($userId);

        $lines = array_values(array_filter(explode("\r\n", $csv)));
        $this->assertCount(2, $lines);
        $this->assertStringStartsWith('"' . $userName . '",', $lines[1]);
    }

    /** この土台のユーザーモデルは getId() / get() が空になるため、エンティティから取る */
    private static function idOf(Users_Record_Model $user): int
    {
        $entity = $user->getEntity();
        self::assertInstanceOf(Users::class, $entity);
        $id = (int) $entity->id;
        self::assertGreaterThan(0, $id);
        return $id;
    }

    private function export(int $userId): string
    {
        $values = [
            'module' => 'Accounts',
            'source_module' => 'Users',
            'action' => 'ExportData',
            'mode' => 'ExportSelectedRecords',
            'selected_ids' => json_encode([$userId]),
        ];
        $request = new Vtiger_Request($values, $values);

        // output() が ob_flush を呼ぶため、吐き出された分も受け取る
        $csv = '';
        ob_start(function (string $buffer) use (&$csv): string {
            $csv .= $buffer;
            return '';
        });
        try {
            (new Users_ExportData_Action())->ExportData($request);
        } finally {
            ob_end_flush();
        }
        return $csv;
    }
}
