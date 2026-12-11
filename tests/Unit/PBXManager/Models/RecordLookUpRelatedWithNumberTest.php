<?php

declare(strict_types=1);

namespace Tests\Unit\PBXManager\Models;

use PBXManager_Record_Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;

/**
 * PBX コールバックの電話番号が SQL に連結される問題の回帰テスト。
 *
 * lookUpRelatedWithNumber() は電話番号を SQL に埋め込まず、プレースホルダで渡すこと。
 *
 * 本物の基底クラスを読み込むため、tests/Support/ のスタブと同居しないよう別プロセスで動かす。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class RecordLookUpRelatedWithNumberTest extends TestCase
{
    /** @var mixed */
    private $originalAdb;

    protected function setUp(): void
    {
        parent::setUp();
        // tests/bootstrap.php は Vtiger_Loader のオートロードを外すため、親クラスを明示的に読む
        require_once 'includes/runtime/BaseModel.php';
        require_once 'vtlib/Vtiger/Module.php';
        require_once 'modules/Vtiger/models/Record.php';
        require_once 'modules/PBXManager/models/Record.php';
        $this->originalAdb = $GLOBALS['adb'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['adb'] = $this->originalAdb;
        parent::tearDown();
    }

    /**
     * pquery の呼び出しを記録するだけのスタブを $adb に差し込む。
     */
    private function installDbStub(): object
    {
        $db = new class () extends \PearDatabase {
            /** @var array<int, array{sql: string, params: array<int, mixed>}> */
            public array $calls = [];

            public function __construct()
            { /* 親のコンストラクタ（DB 接続）は呼ばない */
            }

            public function pquery($sql, $params = [], $dieOnError = false, $msg = '')
            {
                $this->calls[] = ['sql' => (string)$sql, 'params' => (array)$params];
                return new \stdClass();
            }

            public function num_rows(&$result)
            {
                return 0;
            }
        };
        $GLOBALS['adb'] = $db;

        return $db;
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function numberProvider(): array
    {
        return [
            '通常の番号（記号は除去）' => ['03-1234-5678', '0312345678%', '8765432130%'],
            '引用符による SQL 注入' => ['1" OR 1=1 -- ', '1"OR1=1%', '1=1RO"1%'],
            'UNION 注入' => ['" UNION SELECT 1,2 -- ', '"UNIONSELECT1,2%', '2,1TCELESNOINU"%'],
            'LIKE ワイルドカードは無効化' => ['%', '\\%%', '\\%%'],
            'アンダースコアも無効化' => ['0_1', '0\\_1%', '1\\_0%'],
            'バックスラッシュも無効化' => ['1\\2', '1\\\\2%', '2\\\\1%'],
        ];
    }

    #[DataProvider('numberProvider')]
    public function testNumberIsPassedAsPlaceholderParams(string $input, string $expectedFnumber, string $expectedRnumber): void
    {
        $db = $this->installDbStub();

        PBXManager_Record_Model::lookUpRelatedWithNumber($input);

        self::assertCount(1, $db->calls);
        $call = $db->calls[0];
        self::assertStringContainsString('fnumber LIKE ?', $call['sql']);
        self::assertStringContainsString('rnumber LIKE ?', $call['sql']);
        // 入力値が SQL 文字列に混ざらない（引用符・ワイルドカードを含む入力でも SQL は固定）
        self::assertStringNotContainsString('"', $call['sql']);
        self::assertSame([$expectedFnumber, $expectedRnumber], $call['params']);
    }
}
