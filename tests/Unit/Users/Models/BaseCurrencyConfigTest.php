<?php

declare(strict_types=1);

namespace Tests\Unit\Users\Models;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Users_Module_Model;

/**
 * 基本通貨の変更で config.inc.php に書き込む通貨名が、PHP コードとして解釈されないことの回帰テスト。
 *
 * 本物の基底クラスを読み込むため、tests/Support/ のスタブと同居しないよう別プロセスで動かす。
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BaseCurrencyConfigTest extends TestCase
{
    private string $workDir;
    private string $originalDir;

    protected function setUp(): void
    {
        parent::setUp();
        // tests/bootstrap.php は Vtiger_Loader のオートロードを外すため、親クラスを明示的に読む
        $root = dirname(__DIR__, 4);
        require_once $root . '/includes/runtime/BaseModel.php';
        require_once $root . '/vtlib/Vtiger/Module.php';
        require_once $root . '/modules/Vtiger/models/Module.php';
        require_once $root . '/modules/Users/models/Module.php';
        $this->originalDir = (string)getcwd();
        $this->workDir = sys_get_temp_dir() . '/frevocrm_currency_' . bin2hex(random_bytes(6));
        mkdir($this->workDir);
        file_put_contents(
            $this->workDir . '/config.inc.php',
            "<?php\n//Master currency name\n\$currency_name = 'Japan, Yen';\n"
        );
        chdir($this->workDir);
    }

    protected function tearDown(): void
    {
        chdir($this->originalDir);
        @unlink($this->workDir . '/config.inc.php');
        @rmdir($this->workDir);
        parent::tearDown();
    }

    private function createModel(string $currentBaseCurrencyName): Users_Module_Model
    {
        return new class ($currentBaseCurrencyName) extends Users_Module_Model {
            public function __construct(private string $current)
            {
            }

            public function getBaseCurrencyName()
            {
                return $this->current;
            }
        };
    }

    /**
     * 書き換え後の config.inc.php を別スコープで読み込み、$currency_name の値を返す
     */
    private function readCurrencyName(): mixed
    {
        $file = $this->workDir . '/config.inc.php';
        return (static function (string $file) {
            include $file;
            return $currency_name ?? null;
        })($file);
    }

    public function testNormalCurrencyNameIsWrittenInSameFormat(): void
    {
        $this->createModel('Japan, Yen')->updateConfigFile('USA, Dollars');

        self::assertStringContainsString(
            "\$currency_name = 'USA, Dollars';",
            (string)file_get_contents($this->workDir . '/config.inc.php')
        );
        self::assertSame('USA, Dollars', $this->readCurrencyName());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function injectionPayloadProvider(): array
    {
        return [
            'single quote' => ["x';\$GLOBALS['pwned']=1;\$a='"],
            'backslash before quote' => ["x\\';\$GLOBALS['pwned']=1;//"],
        ];
    }

    #[DataProvider('injectionPayloadProvider')]
    public function testCurrencyNameIsNotInterpretedAsCode(string $payload): void
    {
        unset($GLOBALS['pwned']);
        $this->createModel('Japan, Yen')->updateConfigFile($payload);

        self::assertSame($payload, $this->readCurrencyName());
        self::assertArrayNotHasKey('pwned', $GLOBALS);
    }

    public function testCurrentNameContainingQuoteIsReplaced(): void
    {
        $model = $this->createModel('Japan, Yen');
        $model->updateConfigFile("O'Brien");

        $this->createModel("O'Brien")->updateConfigFile('Japan, Yen');

        self::assertSame('Japan, Yen', $this->readCurrencyName());
    }
}
