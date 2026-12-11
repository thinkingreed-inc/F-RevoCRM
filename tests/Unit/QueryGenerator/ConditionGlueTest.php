<?php

declare(strict_types=1);

namespace Tests\Unit\QueryGenerator;

use Exception;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use QueryGenerator;

/**
 * 検索条件の結合子（AND / OR）は SQL にそのまま連結されるため、それ以外を受け付けないことの回帰テスト。
 */
final class ConditionGlueTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once 'include/QueryGenerator/QueryGenerator.php';
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function validGlueProvider(): array
    {
        return [
            'AND' => ['AND', 'AND'],
            'OR' => ['OR', 'OR'],
            '小文字' => ['and', 'AND'],
            '前後の空白' => [' or ', 'OR'],
        ];
    }

    #[DataProvider('validGlueProvider')]
    public function testAcceptsAndOr(mixed $glue, string $expected): void
    {
        self::assertSame($expected, QueryGenerator::sanitizeConditionGlue($glue));
    }

    public function testEmptyIsAllowedOnlyWhenPermitted(): void
    {
        self::assertSame('', QueryGenerator::sanitizeConditionGlue('', true));
        self::assertSame('', QueryGenerator::sanitizeConditionGlue(null, true));

        $this->expectException(Exception::class);
        QueryGenerator::sanitizeConditionGlue('');
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidGlueProvider(): array
    {
        return [
            'SQL 断片' => ['OR SLEEP(1) OR'],
            'コメント' => ['AND 1=1 -- '],
            'XOR' => ['XOR'],
            '配列' => [['AND']],
        ];
    }

    #[DataProvider('invalidGlueProvider')]
    public function testRejectsOtherValues(mixed $glue): void
    {
        $this->expectException(Exception::class);
        QueryGenerator::sanitizeConditionGlue($glue, true);
    }
}
