<?php

declare(strict_types=1);

namespace Tests\Unit\Documents;

use Documents_OnlineEditor;
use Documents_Wopi_Host;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/modules/Documents/utils/OnlineEditor.php';
require_once dirname(__DIR__, 3) . '/modules/Documents/wopi/Host.php';

/**
 * ブラウザでの編集（WOPI）: DB を使わない部分
 *
 * 仕様:
 * - discovery の XML から、拡張子 => 編集（name="edit"）の urlsrc を取り出す。
 *   拡張子は小文字にし、同じ拡張子は最初のものを使う。view など編集以外は使わない。壊れた XML は空
 * - urlsrc に WOPISrc を URL エンコードして付ける。<…> の任意引数の書式は取り除く。
 *   「?」で終わればそのまま、「?」が無ければ「?」、引数の途中なら「&」でつなぐ
 * - WOPISrc は <CRM の URL>/wopi.php/files/<ID>
 * - CRM の言語（ja_jp）を編集サーバーの言語（ja）にする。英語は en-US、空は en-US
 * - URL のオリジン（scheme://host[:port]）を取り出す。取り出せなければ空
 * - 更新時刻は UTC の ISO 8601（末尾 Z）
 * - ロック ID を表に入れる形は「wopi:」+ ハッシュ。ドキュメントが違えば別の値、100 文字以内
 * - ブラウザで編集できる形式は Office の形式とテキスト（txt）。大文字小文字は問わない。
 *   それ以外（pdf・md・拡張子なし）は編集できない。テキストはデスクトップ版 Office の対象にはしない
 * - txt の MIME は text/plain（保存し直しても種類が変わらない）
 */
final class OnlineEditorTest extends TestCase
{
    private const DISCOVERY = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<wopi-discovery><net-zone name="external-http">
<app name="Calc"><action default="true" ext="xlsx" name="edit" urlsrc="http://editor:9980/browser/x/cool.html?"/>
<action ext="xlsx" name="view" urlsrc="http://editor:9980/browser/x/view.html?"/>
<action ext="XLS" name="edit" urlsrc="http://editor:9980/browser/x/cool.html?&lt;ui=UI_LLCC&amp;&gt;"/></app>
<app name="Writer"><action ext="docx" name="edit" urlsrc="http://editor:9980/first.html?"/>
<action ext="docx" name="edit" urlsrc="http://editor:9980/second.html?"/>
<action ext="odt" name="view" urlsrc="http://editor:9980/view.html?"/></app>
</net-zone></wopi-discovery>
XML;

    private mixed $savedSiteUrl = null;

    protected function setUp(): void
    {
        $this->savedSiteUrl = $GLOBALS['site_URL'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['site_URL'] = $this->savedSiteUrl;
    }

    public function test_discoveryから編集の画面だけを取り出す(): void
    {
        $actions = Documents_OnlineEditor::parseDiscovery(self::DISCOVERY);

        $this->assertSame([
            'xlsx' => 'http://editor:9980/browser/x/cool.html?',
            'xls' => 'http://editor:9980/browser/x/cool.html?<ui=UI_LLCC&>',
            'docx' => 'http://editor:9980/first.html?',
        ], $actions);
    }

    public function test_壊れたdiscoveryは空(): void
    {
        $this->assertSame([], Documents_OnlineEditor::parseDiscovery('<not-xml'));
        $this->assertSame([], Documents_OnlineEditor::parseDiscovery(''));
    }

    /** @return array<string, array{string, string}> */
    public static function urlSrcProvider(): array
    {
        $src = 'http%3A%2F%2Fcrm%2Fwopi.php%2Ffiles%2F1';
        return [
            '? で終わる' => ['http://e/cool.html?', 'http://e/cool.html?WOPISrc=' . $src],
            '? が無い' => ['http://e/cool.html', 'http://e/cool.html?WOPISrc=' . $src],
            '引数の途中' => ['http://e/cool.html?a=1', 'http://e/cool.html?a=1&WOPISrc=' . $src],
            '& で終わる' => ['http://e/cool.html?a=1&', 'http://e/cool.html?a=1&WOPISrc=' . $src],
            '任意引数の書式' => ['http://e/cool.html?<ui=UI_LLCC&>', 'http://e/cool.html?WOPISrc=' . $src],
        ];
    }

    #[DataProvider('urlSrcProvider')]
    public function test_編集画面のURLにWOPISrcを付ける(string $urlSrc, string $expected): void
    {
        $this->assertSame($expected, Documents_OnlineEditor::appendWopiSrc($urlSrc, 'http://crm/wopi.php/files/1'));
    }

    public function test_WOPISrcはCRMのURLから作る(): void
    {
        $GLOBALS['site_URL'] = 'https://crm.example.com/frevo';

        $this->assertSame('https://crm.example.com/frevo/wopi.php/files/42', Documents_OnlineEditor::buildWopiSrc(42));
    }

    /** @return array<string, array{string, string}> */
    public static function languageProvider(): array
    {
        return [
            '日本語' => ['ja_jp', 'ja'],
            '英語' => ['en_us', 'en-US'],
            'イギリス英語' => ['en_gb', 'en-US'],
            'ドイツ語' => ['de_de', 'de'],
            '空' => ['', 'en-US'],
        ];
    }

    #[DataProvider('languageProvider')]
    public function test_CRMの言語を編集サーバーの言語にする(string $language, string $expected): void
    {
        $this->assertSame($expected, Documents_OnlineEditor::editorLanguage($language));
    }

    public function test_URLのオリジン(): void
    {
        $this->assertSame('http://localhost:9980', Documents_OnlineEditor::origin('http://localhost:9980/browser/x/cool.html?WOPISrc=a'));
        $this->assertSame('https://office.example.com', Documents_OnlineEditor::origin('https://office.example.com/a'));
        $this->assertSame('', Documents_OnlineEditor::origin('not a url'));
    }

    public function test_更新時刻はUTCのISO8601(): void
    {
        $this->assertSame('2026-12-09T00:00:00Z', Documents_Wopi_Host::formatTime(gmmktime(0, 0, 0, 12, 9, 2026)));
    }

    /** @return array<string, array{string, bool}> */
    public static function editableFormatProvider(): array
    {
        return [
            'Excel' => ['a.xlsx', true],
            'Word' => ['a.docx', true],
            'PowerPoint' => ['a.pptx', true],
            'CSV（Excel の形式）' => ['a.csv', true],
            'テキスト' => ['a.txt', true],
            'テキスト（大文字）' => ['A.TXT', true],
            '日本語のファイル名' => ['議事録.txt', true],
            'PDF' => ['a.pdf', false],
            'Markdown' => ['a.md', false],
            '拡張子なし' => ['README', false],
            '末尾が txt なだけ' => ['a.mytxt', false],
        ];
    }

    #[DataProvider('editableFormatProvider')]
    public function test_ブラウザで編集できる形式(string $fileName, bool $expected): void
    {
        $this->assertSame($expected, Documents_OnlineEditor::isEditableFormat($fileName));
    }

    public function test_テキストはデスクトップ版Officeの対象にしない(): void
    {
        $this->assertNull(\Documents_OfficeEdit::getApplication('a.txt'));
        $this->assertSame('text/plain', \Documents_OfficeEdit::getMimeType('a.txt'));
    }

    public function test_ロックIDを表に入れる形(): void
    {
        $token = Documents_Wopi_Host::lockToken(1, str_repeat('x', 1024));

        $this->assertStringStartsWith('wopi:', $token);
        $this->assertLessThanOrEqual(100, strlen($token));
        $this->assertNotSame($token, Documents_Wopi_Host::lockToken(2, str_repeat('x', 1024)), 'ドキュメントが違えば別の値');
        $this->assertNotSame($token, Documents_Wopi_Host::lockToken(1, 'y'), 'IDが違えば別の値');
    }
}
