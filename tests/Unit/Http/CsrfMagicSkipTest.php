<?php

declare(strict_types=1);
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

namespace Tests\Unit\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vtiger_CsrfMagicPolicy;

require_once dirname(__DIR__, 3) . '/includes/http/CsrfMagicPolicy.php';

/**
 * csrf-magic の読み込み除外判定。
 *
 * mode はどのアクションにも付与できる独立パラメータのため、mode 単体を除外条件に
 * すると任意のアクションから CSRF 検証を外せてしまう。
 */
final class CsrfMagicSkipTest extends TestCase
{
    public function test通常のアクションはcsrfMagicを読み込む(): void
    {
        $this->assertFalse(Vtiger_CsrfMagicPolicy::shouldSkip('WidgetDelete', '', 'BI'));
    }

    #[DataProvider('exemptActionProvider')]
    public function test除外対象のアクションはcsrfMagicを読み込まない(string $action): void
    {
        $this->assertTrue(Vtiger_CsrfMagicPolicy::shouldSkip($action, '', 'Users'));
    }

    /** @return array<string, array{0:string}> */
    public static function exemptActionProvider(): array
    {
        return [
            'Login'            => ['Login'],
        ];
    }

    /**
     * 本丸。mode=reset を付けるだけで任意アクションの CSRF 検証を外せてはならない。
     */
    public function testModeResetで任意アクションの検証を外せない(): void
    {
        $this->assertFalse(Vtiger_CsrfMagicPolicy::shouldSkip('WidgetDelete', 'reset', 'BI'));
    }

    public function testModeFromMigで任意アクションの検証を外せない(): void
    {
        $this->assertFalse(Vtiger_CsrfMagicPolicy::shouldSkip('WidgetDelete', 'fromMig', 'BI'));
    }

    /**
     * migrate/index.php が Migration モジュールへ POST する正規経路は維持する。
     */
    public function testMigrationモジュールのfromMigは除外される(): void
    {
        $this->assertTrue(Vtiger_CsrfMagicPolicy::shouldSkip('DisableModules', 'fromMig', 'Migration'));
        $this->assertTrue(Vtiger_CsrfMagicPolicy::shouldSkip('Extract', 'fromMig', 'Migration'));
    }

    /**
     * 配列を渡す型混乱で除外側に倒れてはならない（fail-closed）。
     *
     * @param mixed $action
     * @param mixed $mode
     * @param mixed $module
     */
    #[DataProvider('nonStringProvider')]
    public function test文字列以外の入力ではcsrfMagicを読み込む($action, $mode, $module): void
    {
        $this->assertFalse(Vtiger_CsrfMagicPolicy::shouldSkip($action, $mode, $module));
    }

    /** @return array<string, array{0:mixed, 1:mixed, 2:mixed}> */
    public static function nonStringProvider(): array
    {
        return [
            'action が配列' => [['Login'], '', 'Users'],
            'mode が配列'   => ['DisableModules', ['fromMig'], 'Migration'],
            'module が配列' => ['DisableModules', 'fromMig', ['Migration']],
            'null'          => [null, null, null],
        ];
    }
}
