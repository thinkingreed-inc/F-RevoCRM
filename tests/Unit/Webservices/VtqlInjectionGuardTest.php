<?php

declare(strict_types=1);

namespace Tests\Unit\Webservices;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VTQL_Parser;
use WebServiceException;

/**
 * VTQL（Webservice のクエリ言語）から SQL を組み立てる際の注入対策の回帰テスト。
 *
 * - WHERE 値: ID 系は数値のみ、文字列リテラルはバックスラッシュを無害化する
 * - vtws_query_related: OR で区切られた各条件に関連ID の条件を付与する
 */
final class VtqlInjectionGuardTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        require_once 'include/Webservices/WebServiceError.php';
        require_once 'include/Webservices/VTQL_Parser.php';
        require_once 'include/Webservices/QueryRelated.php';
    }

    public function testIdValueAcceptsDigitsOnly(): void
    {
        self::assertSame('12', VTQL_Parser::sanitizeWhereValue('12', true, false));
        self::assertSame("'12'", VTQL_Parser::sanitizeWhereValue("'12'", true, false));
        self::assertSame("'%12%'", VTQL_Parser::sanitizeWhereValue("'%12%'", true, true));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function invalidIdProvider(): array
    {
        return [
            'UNION 注入' => ['0) UNION SELECT SLEEP(5)-- -', false],
            'OR 注入' => ['0 OR (SELECT 1)=1', false],
            '空' => ['', false],
            'LIKE で引用符外' => ["'1' OR '1'", true],
        ];
    }

    #[DataProvider('invalidIdProvider')]
    public function testIdValueRejectsNonDigits(string $value, bool $isLike): void
    {
        $this->expectException(WebServiceException::class);
        VTQL_Parser::sanitizeWhereValue($value, true, $isLike);
    }

    public function testStringLiteralEscapesBackslash(): void
    {
        // 'a\' のままだと MySQL では引用符がエスケープされ文字列が閉じない
        self::assertSame("'a\\\\'", VTQL_Parser::sanitizeWhereValue("'a\\'", false, false));
        self::assertSame("'it''s'", VTQL_Parser::sanitizeWhereValue("'it''s'", false, false));
    }

    public function testBareValueAllowsWordsAndNumbersOnly(): void
    {
        self::assertSame('-5', VTQL_Parser::sanitizeWhereValue('-5', false, false));
        self::assertSame('null', VTQL_Parser::sanitizeWhereValue('null', false, false));

        $this->expectException(WebServiceException::class);
        VTQL_Parser::sanitizeWhereValue('1 OR 1=1', false, false);
    }

    public function testRelatedIdClauseIsAddedToEveryOrCondition(): void
    {
        $clause = "id IN ('1','2')";
        self::assertSame(
            "id IN ('1','2') AND a='x' OR id IN ('1','2') AND b='y'",
            vtws_query_related_distribute_condition($clause, " a='x' OR b='y'")
        );
        self::assertSame(
            "id IN ('1','2') AND a='x' AND b='y'",
            vtws_query_related_distribute_condition($clause, " a='x' AND b='y'")
        );
    }

    public function testOrInsideLiteralOrWordIsNotSplit(): void
    {
        $clause = 'id IN (1)';
        self::assertSame(
            "id IN (1) AND a='x OR y' AND color='it''s or'",
            vtws_query_related_distribute_condition($clause, "a='x OR y' AND color='it''s or'")
        );
        self::assertSame(
            "id IN (1) AND orderno='1' OR id IN (1) AND vendor='2'",
            vtws_query_related_distribute_condition($clause, "orderno='1' or vendor='2'")
        );
    }

    public function testEmptyOrTermStillRestrictedByRelatedIds(): void
    {
        self::assertSame(
            "id IN (1) AND a='x' OR id IN (1)",
            vtws_query_related_distribute_condition('id IN (1)', "a='x' OR ")
        );
    }
}
