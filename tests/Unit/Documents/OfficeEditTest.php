<?php

declare(strict_types=1);

namespace Tests\Unit\Documents;

use Documents_OfficeEdit;
use Documents_WebDav_Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/modules/Documents/utils/OfficeEdit.php';
require_once dirname(__DIR__, 3) . '/modules/Documents/webdav/Server.php';

/**
 * Office（デスクトップ版）での直接編集: DB を使わない部分
 *
 * 仕様:
 * - 拡張子から Word / Excel / PowerPoint を決める（大文字小文字は問わない）。対象外は null
 * - Office の URI は「ms-<アプリ>:ofe|u|<WebDAV の URL>」
 * - WebDAV の URL は <site_URL>/webdav.php/<トークン>/<docid>/<ファイル名>。ファイル名は URL エンコードする
 * - WebDAV のパスからトークン・docid・ベース URI を取り出す。形式が違えば null（404 にする）
 * - WebDAV の Content-Type は拡張子から決め、Office 以外は application/octet-stream（XSS 対策）
 * - WebDAV の応答には nosniff・CSP sandbox・no-store を付ける
 */
final class OfficeEditTest extends TestCase
{
    private mixed $savedSiteUrl = null;

    protected function setUp(): void
    {
        global $site_URL;
        $this->savedSiteUrl = $site_URL ?? null;
    }

    protected function tearDown(): void
    {
        global $site_URL;
        $site_URL = $this->savedSiteUrl;
    }

    /** @return array<string, array{string, ?string}> */
    public static function applicationProvider(): array
    {
        return [
            'docx' => ['見積.docx', 'word'],
            'doc' => ['a.doc', 'word'],
            'rtf' => ['a.rtf', 'word'],
            'xlsx' => ['a.xlsx', 'excel'],
            'xlsm' => ['a.xlsm', 'excel'],
            'xls' => ['a.xls', 'excel'],
            'csv' => ['a.csv', 'excel'],
            'pptx' => ['a.pptx', 'powerpoint'],
            'ppt' => ['a.ppt', 'powerpoint'],
            '大文字の拡張子' => ['A.XLSX', 'excel'],
            '複数のドット' => ['2026.12.見積.v2.xlsx', 'excel'],
            'PDF は対象外' => ['a.pdf', null],
            '画像は対象外' => ['a.png', null],
            '拡張子なし' => ['README', null],
            '空' => ['', null],
            '最後の拡張子で判定する' => ['a.xlsx.exe', null],
            'ドットで終わる' => ['a.xlsx.', null],
        ];
    }

    #[DataProvider('applicationProvider')]
    public function test_拡張子から編集に使うアプリを決める(string $fileName, ?string $expected): void
    {
        $this->assertSame($expected, Documents_OfficeEdit::getApplication($fileName));
    }

    /** @return array<string, array{string, string}> */
    public static function mimeTypeProvider(): array
    {
        return [
            'docx' => ['a.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xlsx' => ['a.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'pptx' => ['a.pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'xls' => ['a.xls', 'application/vnd.ms-excel'],
            '大文字の拡張子' => ['A.DOCX', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'HTML は表示させない' => ['a.html', 'application/octet-stream'],
            'SVG は表示させない' => ['a.svg', 'application/octet-stream'],
            '拡張子なし' => ['README', 'application/octet-stream'],
        ];
    }

    #[DataProvider('mimeTypeProvider')]
    public function test_ContentTypeは拡張子から決める(string $fileName, string $expected): void
    {
        $this->assertSame($expected, Documents_OfficeEdit::getMimeType($fileName));
    }

    public function test_拡張子で編集できるファイルにはすべてContentTypeがある(): void
    {
        $extensions = ['doc', 'docx', 'docm', 'dot', 'dotx', 'dotm', 'rtf', 'xls', 'xlsx', 'xlsm', 'xlsb', 'xlt',
            'xltx', 'xltm', 'csv', 'ppt', 'pptx', 'pptm', 'pps', 'ppsx', 'ppsm', 'pot', 'potx', 'potm'];
        foreach ($extensions as $extension) {
            $this->assertNotNull(Documents_OfficeEdit::getApplication('a.' . $extension), $extension);
            $this->assertNotSame('application/octet-stream', Documents_OfficeEdit::getMimeType('a.' . $extension), $extension);
        }
    }

    public function test_WebDAVの応答は何も実行させず型を推測させない(): void
    {
        $headers = Documents_WebDav_Server::securityHeaders();

        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);
        $this->assertStringContainsString('sandbox', $headers['Content-Security-Policy']);
        $this->assertStringContainsString("default-src 'none'", $headers['Content-Security-Policy']);
        $this->assertStringContainsString('no-store', $headers['Cache-Control']);
    }

    public function test_アプリごとのURIスキーム(): void
    {
        $this->assertSame('ms-word', Documents_OfficeEdit::getScheme('word'));
        $this->assertSame('ms-excel', Documents_OfficeEdit::getScheme('excel'));
        $this->assertSame('ms-powerpoint', Documents_OfficeEdit::getScheme('powerpoint'));
        $this->assertNull(Documents_OfficeEdit::getScheme('access'));
    }

    public function test_WebDAVのURLはファイル名をエンコードし末尾のスラッシュを重ねない(): void
    {
        global $site_URL;
        $site_URL = 'https://crm.example.com/crm/';

        $url = Documents_OfficeEdit::buildWebDavUrl('abc123', 42, '見積 #1.xlsx');

        $this->assertSame(
            'https://crm.example.com/crm/webdav.php/abc123/42/%E8%A6%8B%E7%A9%8D%20%231.xlsx',
            $url
        );
    }

    public function test_OfficeのURIはofeで組み立てる(): void
    {
        $this->assertSame(
            'ms-excel:ofe|u|https://crm.example.com/webdav.php/t/1/a.xlsx',
            Documents_OfficeEdit::buildOfficeUri('excel', 'https://crm.example.com/webdav.php/t/1/a.xlsx')
        );
    }

    public function test_HTTPSかどうかを判定する(): void
    {
        global $site_URL;
        $site_URL = 'https://crm.example.com/';
        $this->assertTrue(Documents_OfficeEdit::isSecureSite());
        $site_URL = 'HTTPS://crm.example.com/';
        $this->assertTrue(Documents_OfficeEdit::isSecureSite());
        $site_URL = 'http://localhost/crm/';
        $this->assertFalse(Documents_OfficeEdit::isSecureSite());
    }

    public function test_WebDAVのパスからトークンとドキュメントIDを取り出す(): void
    {
        $parsed = Documents_WebDav_Server::parsePath('/crm/webdav.php/abc123/42/%E8%A6%8B%E7%A9%8D.xlsx');

        $this->assertSame([
            'token' => 'abc123',
            'notesid' => 42,
            'base_uri' => '/crm/webdav.php/abc123/',
        ], $parsed);
    }

    public function test_トークンだけのパス_Officeのフォルダ確認_も受け付ける(): void
    {
        $this->assertSame(
            ['token' => 'abc', 'notesid' => null, 'base_uri' => '/webdav.php/abc/'],
            Documents_WebDav_Server::parsePath('/webdav.php/abc/')
        );
        $this->assertSame(
            ['token' => 'abc', 'notesid' => null, 'base_uri' => '/webdav.php/abc/'],
            Documents_WebDav_Server::parsePath('/webdav.php/abc')
        );
    }

    /** @return array<string, array{string}> */
    public static function invalidPathProvider(): array
    {
        return [
            'エントリポイントが無い' => ['/crm/index.php/abc/1/a.xlsx'],
            'トークンが空' => ['/crm/webdav.php//1/a.xlsx'],
            'トークンが16進でない' => ['/crm/webdav.php/../1/a.xlsx'],
            'トークンに大文字' => ['/crm/webdav.php/ABC/1/a.xlsx'],
            'ドキュメントIDが数字でない' => ['/crm/webdav.php/abc/1a/a.xlsx'],
            'ドキュメントIDが負' => ['/crm/webdav.php/abc/-1/a.xlsx'],
            'エントリポイントの後ろが無い' => ['/crm/webdav.php'],
        ];
    }

    #[DataProvider('invalidPathProvider')]
    public function test_形式の違うパスは受け付けない(string $path): void
    {
        $this->assertNull(Documents_WebDav_Server::parsePath($path));
    }
}
