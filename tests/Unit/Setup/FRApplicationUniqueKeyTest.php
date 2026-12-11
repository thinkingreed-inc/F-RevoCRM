<?php

declare(strict_types=1);

namespace Tests\Unit\Setup;

use FRApplicationUniqueKey;
use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once dirname(__DIR__, 3) . '/setup/utils/FRApplicationUniqueKey.php';

/**
 * setup.sh で config.inc.php の application_unique_key を作り直す処理の検証。
 */
final class FRApplicationUniqueKeyTest extends TestCase
{
    private string $tmpFile = '';

    protected function tearDown(): void
    {
        if ($this->tmpFile !== '' && is_file($this->tmpFile)) {
            unlink($this->tmpFile);
        }
    }

    public function test_generate_returns_64_hex_chars_and_differs_each_time(): void
    {
        $a = FRApplicationUniqueKey::generate();
        $b = FRApplicationUniqueKey::generate();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $a);
        $this->assertNotSame($a, $b);
    }

    public function test_replace_changes_only_the_key_line(): void
    {
        $content = "<?php\n\$site_URL = 'http://localhost/';\n"
            . "\$application_unique_key = 'b297cfeae658d7bb946b77c7d29c854d';\n"
            . "\$default_language = 'ja_jp';\n";

        $replaced = FRApplicationUniqueKey::replace($content, str_repeat('a', 64));

        $this->assertSame(
            "<?php\n\$site_URL = 'http://localhost/';\n"
            . "\$application_unique_key = '" . str_repeat('a', 64) . "';\n"
            . "\$default_language = 'ja_jp';\n",
            $replaced
        );
    }

    public function test_replace_accepts_double_quotes_and_spacing(): void
    {
        $content = "<?php\n  \$application_unique_key   =  \"_VT_APP_UNIQKEY_\" ;\n";

        $replaced = FRApplicationUniqueKey::replace($content, str_repeat('b', 64));

        $this->assertSame("<?php\n  \$application_unique_key   =  '" . str_repeat('b', 64) . "';\n", $replaced);
    }

    public function test_replace_ignores_commented_out_lines(): void
    {
        $content = "<?php\n// \$application_unique_key = 'old';\n\$application_unique_key = 'current';\n";

        $replaced = FRApplicationUniqueKey::replace($content, str_repeat('c', 64));

        $this->assertSame(
            "<?php\n// \$application_unique_key = 'old';\n\$application_unique_key = '" . str_repeat('c', 64) . "';\n",
            $replaced
        );
    }

    public function test_replace_throws_when_key_line_is_missing(): void
    {
        $this->expectException(RuntimeException::class);
        FRApplicationUniqueKey::replace("<?php\n\$site_URL = 'x';\n", str_repeat('a', 64));
    }

    public function test_replace_throws_when_key_line_is_duplicated(): void
    {
        $this->expectException(RuntimeException::class);
        FRApplicationUniqueKey::replace(
            "<?php\n\$application_unique_key = 'a';\n\$application_unique_key = 'b';\n",
            str_repeat('a', 64)
        );
    }

    public function test_replace_rejects_a_key_that_is_not_hex(): void
    {
        $this->expectException(RuntimeException::class);
        FRApplicationUniqueKey::replace("<?php\n\$application_unique_key = 'a';\n", "x';evil();//");
    }

    public function test_regenerate_rewrites_the_file_and_returns_the_new_key(): void
    {
        $this->tmpFile = tempnam(sys_get_temp_dir(), 'frkey');
        file_put_contents($this->tmpFile, "<?php\n\$application_unique_key = 'b297cfeae658d7bb946b77c7d29c854d';\n");

        $key = FRApplicationUniqueKey::regenerate($this->tmpFile);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertSame("<?php\n\$application_unique_key = '" . $key . "';\n", file_get_contents($this->tmpFile));
    }

    public function test_regenerate_throws_when_file_is_missing(): void
    {
        $this->expectException(RuntimeException::class);
        FRApplicationUniqueKey::regenerate(sys_get_temp_dir() . '/frkey-not-exists-' . uniqid() . '.php');
    }
}
