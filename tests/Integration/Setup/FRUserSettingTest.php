<?php

declare(strict_types=1);

namespace Tests\Integration\Setup;

use FRUserSetting;
use PearDatabase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * setup/utils/FRUserSetting.php のアクセスキー再生成
 *
 * setup.sh（dump_firstinstall.sql の流し込み）でインストールすると、admin のアクセスキーが
 * dump の固定値のまま残る問題への対応。Setup.php / ClearData.php の最後に作り直す。
 *
 * テスト後は元のアクセスキーに戻す。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FRUserSettingTest extends TestCase
{
    /** dump_firstinstall.sql の admin に入っている固定値 */
    private const DUMP_ACCESS_KEY = 'OxPxnFxgv0QAcfn';

    private const ADMIN_USER_ID = 1;

    /** @var array<int, string> 退避したアクセスキー（ユーザーID => 値） */
    private array $savedAccessKeys = [];

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);
        require_once $root . '/include/database/PearDatabase.php';
        require_once $root . '/setup/utils/FRUserSetting.php';

        $result = $this->db()->pquery('SELECT id, accesskey FROM vtiger_users', []);
        if ($result === false || $this->db()->num_rows($result) === 0) {
            self::markTestSkipped('テスト用DBに接続できない、またはユーザーがいないため飛ばします');
        }
        while ($row = $this->db()->fetchByAssoc($result)) {
            $this->savedAccessKeys[(int) $row['id']] = (string) $row['accesskey'];
        }
        if (!isset($this->savedAccessKeys[self::ADMIN_USER_ID])) {
            self::markTestSkipped('テスト用DBに admin（id=1）がいないため飛ばします');
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->savedAccessKeys as $id => $accessKey) {
            $this->db()->pquery('UPDATE vtiger_users SET accesskey = ? WHERE id = ?', [$accessKey, $id]);
        }
    }

    public function testRegeneratesDumpAccessKeyOfAdmin(): void
    {
        $this->db()->pquery(
            'UPDATE vtiger_users SET accesskey = ? WHERE id = ?',
            [self::DUMP_ACCESS_KEY, self::ADMIN_USER_ID]
        );

        $returned = FRUserSetting::regenerateAccessKey(self::ADMIN_USER_ID);

        $stored = $this->accessKeyOf(self::ADMIN_USER_ID);
        self::assertSame($returned, $stored, '戻り値と保存された値が一致すること');
        self::assertNotSame(self::DUMP_ACCESS_KEY, $stored, 'dump の固定値から変わること');
        self::assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $stored);
        // vtws_generateRandomAccessKey() は乱数の取り方の都合で指定より短くなることがあるため、上限だけ確かめる
        self::assertLessThanOrEqual(FRUserSetting::ACCESS_KEY_LENGTH, strlen($stored));
    }

    public function testDoesNotChangeOtherUsers(): void
    {
        $others = array_diff_key($this->savedAccessKeys, [self::ADMIN_USER_ID => true]);
        if ($others === []) {
            self::markTestSkipped('admin 以外のユーザーがいないため飛ばします');
        }

        FRUserSetting::regenerateAccessKey(self::ADMIN_USER_ID);

        foreach ($others as $id => $accessKey) {
            self::assertSame($accessKey, $this->accessKeyOf($id), "ユーザー {$id} のアクセスキーは変えないこと");
        }
    }

    private function accessKeyOf(int $userId): string
    {
        $result = $this->db()->pquery('SELECT accesskey FROM vtiger_users WHERE id = ?', [$userId]);

        return (string) $this->db()->query_result($result, 0, 'accesskey');
    }

    private function db(): PearDatabase
    {
        return PearDatabase::getInstance();
    }
}
