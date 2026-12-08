<?php

declare(strict_types=1);

namespace Tests\Unit\Install;

use Install_ConfigFileUtils_Model;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/modules/Install/models/ConfigFileUtils.php';

/**
 * Web インストーラーが作る application_unique_key が、暗号用の乱数から作った推測できない値であることの検証。
 */
final class ConfigFileUtilsAppUniqueKeyTest extends TestCase
{
    public function test_generate_returns_64_hex_chars_and_differs_each_time(): void
    {
        $a = Install_ConfigFileUtils_Model::generateAppUniqueKey();
        $b = Install_ConfigFileUtils_Model::generateAppUniqueKey();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a);
        $this->assertNotSame($a, $b);
    }

    public function test_config_file_contents_use_the_generated_key(): void
    {
        $params = ['root_directory' => '/var/www/html/frevocrm/', 'db_hostname' => 'localhost:3306'];

        $first = (new Install_ConfigFileUtils_Model($params))->getConfigFileContents();
        $second = (new Install_ConfigFileUtils_Model($params))->getConfigFileContents();

        $this->assertSame(1, preg_match("/\\\$application_unique_key = '([0-9a-f]{64})';/", $first, $m1));
        $this->assertSame(1, preg_match("/\\\$application_unique_key = '([0-9a-f]{64})';/", $second, $m2));
        // 同じルートディレクトリ・同じ時刻でも鍵は毎回異なる
        $this->assertNotSame($m1[1], $m2[1]);
    }
}
