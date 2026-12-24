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

namespace Tests\Unit\Reports\Helpers;

use PHPUnit\Framework\TestCase;
use Reports_ExportFileName_Helper;

require_once dirname(__DIR__, 4) . '/modules/Reports/helpers/ExportFileName.php';

/**
 * レポートの CSV / Excel ダウンロード時のファイル名（#2033）
 *
 * 標準レポート名は翻訳キー（例: 'Quotes Detailed Report'）で保存されており、
 * 画面では翻訳して表示している。ダウンロード時のファイル名も翻訳済みの名前
 * （例: 「見積の詳細のレポート.csv」）にし、空白が「+」にならないようにする。
 */
final class ExportFileNameTest extends TestCase
{
    public function testJapaneseFileNameIsEncodedAsRfc5987(): void
    {
        $disposition = Reports_ExportFileName_Helper::buildContentDisposition('見積の詳細のレポート.csv');

        $this->assertSame(
            'filename="見積の詳細のレポート.csv"; filename*=UTF-8\'\''
                . rawurlencode('見積の詳細のレポート.csv'),
            $disposition
        );
    }

    public function testSpaceIsNotEncodedAsPlus(): void
    {
        $disposition = Reports_ExportFileName_Helper::buildContentDisposition('Quotes Detailed Report.csv');

        $this->assertStringContainsString('filename*=UTF-8\'\'Quotes%20Detailed%20Report.csv', $disposition);
        $this->assertStringNotContainsString('Quotes+Detailed', $disposition);
    }

    public function testQuotesAndNewlinesAreRemovedFromQuotedFileName(): void
    {
        $disposition = Reports_ExportFileName_Helper::buildContentDisposition("a\"b\\c\r\nd.xlsx");

        $this->assertStringStartsWith('filename="abcd.xlsx";', $disposition);
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
    }

    public function testEmptyFileNameFallsBackToDownload(): void
    {
        $disposition = Reports_ExportFileName_Helper::buildContentDisposition('');

        $this->assertStringStartsWith('filename="download";', $disposition);
    }
}
