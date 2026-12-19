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

namespace Tests\Unit\Database;

use PHPUnit\Framework\TestCase;

/**
 * vtiger_shorturls.handler_data の型 — #2015
 *
 * handler_data にはメール内リンクのリダイレクト先URLを含む JSON が入るため、
 * VARCHAR(255) では長いURLで切り捨てられてリンクが開けなくなる。
 * 既存環境向けマイグレーションと新規インストール用スキーマの両方で
 * TEXT になっていることを確かめる。
 */
final class ShortUrlHandlerDataTypeTest extends TestCase
{
    private function readProjectFile(string $relativePath): string
    {
        $path = dirname(__DIR__, 3) . '/' . $relativePath;
        self::assertFileExists($path);
        $contents = file_get_contents($path);
        self::assertIsString($contents);
        return $contents;
    }

    public function testMigrationWidensHandlerDataToText(): void
    {
        $migration = $this->readProjectFile(
            'setup/migration/scripts/20261220020000_change_shorturl_handler_data_to_text.php'
        );
        self::assertStringContainsString(
            'ALTER TABLE vtiger_shorturls MODIFY COLUMN handler_data TEXT DEFAULT NULL',
            $migration
        );
    }

    public function testFirstInstallSchemaUsesTextForHandlerData(): void
    {
        $schema = $this->readProjectFile('setup/sql/dump_firstinstall.sql');
        self::assertMatchesRegularExpression(
            '/CREATE TABLE `vtiger_shorturls` \([^;]*`handler_data` text DEFAULT NULL/s',
            $schema
        );
    }
}
