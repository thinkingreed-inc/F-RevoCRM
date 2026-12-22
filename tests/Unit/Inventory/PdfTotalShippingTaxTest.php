<?php

declare(strict_types=1);
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  F-RevoCRM Open Source
 * The Initial Developer of the Original Code is F-RevoCRM.
 * Portions created by thinkingreed are Copyright (C) F-RevoCRM.
 * All Rights Reserved.
 ************************************************************************************/

namespace Tests\Unit\Inventory;

use PHPUnit\Framework\TestCase;

/**
 * PDF 出力の合計 ($quotes-total$ など) に送料の課税が含まれることのテスト (#2042)。
 *
 * Vtiger_InventoryPDFController::getTotalWithTax() は private static で、読み込むには
 * PDF 生成まわりの依存が要るため、既存の IndividualTaxMarkupTest と同じく
 * ソースを読み取って合計の計算式を検証する。送料の課税
 * (final_details['shtax_totalamount']) を足し忘れると、PDF の合計が画面の
 * 総合計より送料の課税分だけ少なくなる。
 */
final class PdfTotalShippingTaxTest extends TestCase
{
    private function getTotalWithTaxBody(): string
    {
        $source = file_get_contents(dirname(__DIR__, 3) . '/include/InventoryPDFController.php');
        $this->assertIsString($source, 'InventoryPDFController.php が読み込めない');

        $matched = preg_match(
            '/function getTotalWithTax\(\$relatedProducts\) \{(.*?)\n\t\}/s',
            $source,
            $matches
        );
        $this->assertSame(1, $matched, 'getTotalWithTax が見つからない');

        return $matches[1];
    }

    public function test_total_with_tax_includes_shipping_tax(): void
    {
        $body = $this->getTotalWithTaxBody();

        $this->assertStringContainsString(
            "\$relatedProducts[1]['final_details']['shtax_totalamount']",
            $body,
            '送料の課税 (shtax_totalamount) を参照していない'
        );
        $this->assertMatchesRegularExpression(
            '/new CurrencyField\(\$preTotal \+ \$tax \+ \$shTax \+ \$adjustment\)/',
            $body,
            '合計に送料の課税 ($shTax) が加算されていない'
        );
    }
}
