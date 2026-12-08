<?php

declare(strict_types=1);

namespace Tests\Integration\Documents;

use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use Settings_DocumentsCompliance_ComplianceSettingsAPI_Api;
use Settings_Holidays_HolidayAPI_Api;
use Tests\Support\DocumentsTestCase;
use Vtiger_Api_Controller;

/**
 * 電子帳簿保存法設定 API・休祝日マスタ API の書き込み系 mode が GET で通らないこと（CSRF 対策）。
 *
 * 書き込み系は validateWriteAccess（POST 限定＋CSRF トークン）を通す。
 * 読み取り系（info / list）は従来どおり GET でも呼べる。
 */
final class SettingsApiWriteAccessTest extends DocumentsTestCase
{
    private ?string $previousMethod = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $root = dirname(__DIR__, 3);
        require_once $root . '/modules/Settings/DocumentsCompliance/apis/ComplianceSettingsAPI.php';
        require_once $root . '/modules/Settings/Holidays/apis/HolidayAPI.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        unset($_SERVER['HTTP_REFERER']);
    }

    protected function tearDown(): void
    {
        if ($this->previousMethod === null) {
            unset($_SERVER['REQUEST_METHOD']);
        } else {
            $_SERVER['REQUEST_METHOD'] = $this->previousMethod;
        }
        parent::tearDown();
    }

    /** @return array<string, array{0: class-string<Vtiger_Api_Controller>, 1: string}> */
    public static function writeModes(): array
    {
        $cases = [];
        foreach (['save', 'recalculate', 'save_category_modules', 'recheck_compliance', 'unknown'] as $mode) {
            $cases["compliance:{$mode}"] = [Settings_DocumentsCompliance_ComplianceSettingsAPI_Api::class, $mode];
        }
        foreach (['save', 'delete', 'generate', 'save_settings', 'import_url', 'import', 'unknown'] as $mode) {
            $cases["holidays:{$mode}"] = [Settings_Holidays_HolidayAPI_Api::class, $mode];
        }
        return $cases;
    }

    /** @return array<string, array{0: class-string<Vtiger_Api_Controller>, 1: string}> */
    public static function readModes(): array
    {
        return [
            'compliance:info' => [Settings_DocumentsCompliance_ComplianceSettingsAPI_Api::class, 'info'],
            'holidays:info' => [Settings_Holidays_HolidayAPI_Api::class, 'info'],
            'holidays:list' => [Settings_Holidays_HolidayAPI_Api::class, 'list'],
        ];
    }

    /** @param class-string<Vtiger_Api_Controller> $apiClass */
    #[DataProvider('writeModes')]
    public function testWriteModeRejectsGet(string $apiClass, string $mode): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Invalid request');
        (new $apiClass())->validateRequest($this->request(['mode' => $mode]));
    }

    /** @param class-string<Vtiger_Api_Controller> $apiClass */
    #[DataProvider('readModes')]
    public function testReadModeAllowsGet(string $apiClass, string $mode): void
    {
        self::assertTrue((new $apiClass())->validateRequest($this->request(['mode' => $mode])));
    }
}
