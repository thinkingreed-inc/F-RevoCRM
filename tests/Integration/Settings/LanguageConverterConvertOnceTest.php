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

namespace Tests\Integration\Settings;

use PearDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use Settings_LanguageConverter_Module_Model;
use Settings_LanguageConverter_Record_Model;
use Vtiger_GetTranslations_Api;
use Vtiger_Language_Handler;
use Vtiger_Request;

/**
 * 文言変更（設定 > モジュール管理 > 文言変更）の規則が、どの経路でもちょうど1回だけ掛かること
 *
 * 言語ファイルを読むとき・訳を引くとき・vtranslate の返す直前のそれぞれで変換していたため、
 * 変更後の文字が変更前の文字を含む規則（保存→X3保存）は「X3X3X3保存」になっていた。
 * また読むときの変換はモジュール名を取り違えていて（$moudle）、モジュール別の規則が
 * 従来の JS（app.vtranslate）と React（GetTranslations API）に効かなかった。
 *
 * 経路（PHP の vtranslate・従来の JS・React・言語ファイルを直接読む古い呼び出し元）ごとに
 * 同じ検証をする。テスト用DB に既にある規則も同じ文言に掛かると期待値が変わるため、
 * 既存の規則は setUp で退避して消し、tearDown で同じ ID のまま戻す。
 */
final class LanguageConverterConvertOnceTest extends TestCase
{
    /** [モジュール名, 変更前, 変更後, 対象言語] */
    private const SETUP_RULES = [
        ['common', '保存', 'X3保存', 'all'],
        ['Accounts', 'キャンセル', 'X4取消', 'all'],
        ['common', '編集', 'X5編集', 'ja_jp'],
        ['common', 'Edit', 'X6Edit', 'en_us'],
    ];

    private static bool $initialized = false;

    /** @var list<int> */
    private array $ruleIds = [];

    /** @var list<array<string, mixed>> 退避した既存の規則 */
    private array $savedRules = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::bootFrevoCrm();
    }

    /**
     * bootstrap.php が Vtiger_Loader のオートロードを外しているため、ここで戻す。
     */
    private static function bootFrevoCrm(): void
    {
        if (self::$initialized) {
            return;
        }
        $root = dirname(__DIR__, 3);

        if (class_exists('Vtiger_Loader', false)) {
            spl_autoload_register(['Vtiger_Loader', 'autoLoad']);
        }

        require_once $root . '/include/utils/utils.php';
        require_once $root . '/include/database/PearDatabase.php';
        vimport('includes.runtime.Globals');
        vimport('includes.runtime.LanguageHandler');
        vimport('includes.runtime.BaseModel');
        vimport('includes.runtime.Controller');
        vimport('includes.http.Request');
        vimport('includes.http.Response');
        require_once $root . '/modules/Vtiger/apis/GetTranslations.php';

        self::$initialized = true;
    }

    private function db(): PearDatabase
    {
        return PearDatabase::getInstance();
    }

    /**
     * テスト用DB が無い環境（CI など）では実行しない
     */
    private function skipUnlessDatabaseIsAvailable(): void
    {
        try {
            $result = $this->db()->pquery('SELECT 1 AS ok FROM vtiger_language_rules LIMIT 1', []);
        } catch (\Throwable $e) {
            self::markTestSkipped('テスト用DBに接続できないため実行しない: ' . $e->getMessage());
        }
        if ($result === false) {
            self::markTestSkipped('テスト用DBに vtiger_language_rules がないため実行しない');
        }
    }

    protected function setUp(): void
    {
        $this->skipUnlessDatabaseIsAvailable();
        $db = $this->db();
        $result = $db->pquery('SELECT id, modulename, before_string, after_string, language, sequence FROM vtiger_language_rules', []);
        while ($row = $db->fetchByAssoc($result, -1, false)) {
            $this->savedRules[] = $row;
        }
        $db->pquery('DELETE FROM vtiger_language_rules', []);
        foreach (self::SETUP_RULES as [$module, $before, $after, $language]) {
            $db->pquery(
                'INSERT INTO vtiger_language_rules (modulename, before_string, after_string, language) VALUES (?, ?, ?, ?)',
                [$module, $before, $after, $language]
            );
            $this->ruleIds[] = (int) $db->getLastInsertID();
        }
        $this->resetCaches('ja_jp');
    }

    protected function tearDown(): void
    {
        if ($this->ruleIds !== []) {
            $placeholders = implode(',', array_fill(0, count($this->ruleIds), '?'));
            $this->db()->pquery("DELETE FROM vtiger_language_rules WHERE id IN ($placeholders)", $this->ruleIds);
            $this->ruleIds = [];
        }
        foreach ($this->savedRules as $row) {
            $this->db()->pquery(
                'INSERT INTO vtiger_language_rules (id, modulename, before_string, after_string, language, sequence) VALUES (?, ?, ?, ?, ?, ?)',
                [$row['id'], $row['modulename'], $row['before_string'], $row['after_string'], $row['language'], $row['sequence']]
            );
        }
        $this->savedRules = [];
        $this->resetCaches(null);
    }

    /**
     * 規則と言語ファイルは static に覚えているため、テストごとに捨てる
     */
    private function resetCaches(?string $userLanguage): void
    {
        $converter = new ReflectionClass(Settings_LanguageConverter_Module_Model::class);
        $converter->setStaticPropertyValue('cache', []);
        $converter->setStaticPropertyValue('isLoaded', false);

        $handler = new ReflectionClass(Vtiger_Language_Handler::class);
        $handler->setStaticPropertyValue('languageContainer', null);
        $handler->setStaticPropertyValue('userLanguage', $userLanguage);
        // 変換した値の入れ物は修正で足したもの。修正前のコードでもテストが（エラーでなく）失敗として流れるよう、あるときだけ捨てる
        if ($handler->hasProperty('convertedContainer')) {
            $handler->setStaticPropertyValue('convertedContainer', []);
        }
    }

    /**
     * React のクイック作成などが使う GetTranslations API の応答の translations
     *
     * @return array<string, array<string, string>>
     */
    private function fetchApiTranslations(string $module): array
    {
        $api = new Vtiger_GetTranslations_Api();
        $method = new ReflectionMethod($api, 'processApi');
        $response = $method->invoke($api, new Vtiger_Request(['module' => $module, 'language' => 'ja_jp']));
        ob_start();
        $response->emit();
        $body = (string) ob_get_clean();
        /** @var array<string, mixed> $json */
        $json = json_decode($body, true);
        $result = $json['result'] ?? $json;

        return $result['translations'];
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function expectedPerModule(): array
    {
        // [モジュール, PHP のキー, JS のキー, 期待する文言]
        return [
            '共通の規則は1回だけ（会社名）' => ['Accounts', 'LBL_SAVE', 'JS_LBL_SAVE', 'X3保存'],
            '共通の規則は1回だけ（案件）' => ['Potentials', 'LBL_SAVE', 'JS_LBL_SAVE', 'X3保存'],
            '会社名の規則は会社名で効く' => ['Accounts', 'LBL_CANCEL', 'JS_LBL_CANCEL', 'X4取消'],
            '会社名の規則は案件では効かない' => ['Potentials', 'LBL_CANCEL', 'JS_LBL_CANCEL', 'キャンセル'],
        ];
    }

    #[DataProvider('expectedPerModule')]
    public function testVtranslateConvertsOnce(string $module, string $key, string $jsKey, string $expected): void
    {
        $this->assertSame($expected, vtranslate($key, $module));
    }

    #[DataProvider('expectedPerModule')]
    public function testJsLanguageStringsExportConvertsOnce(string $module, string $key, string $jsKey, string $expected): void
    {
        // 従来の JS（app.vtranslate）が使う値
        $strings = Vtiger_Language_Handler::export($module, 'jsLanguageStrings');
        $this->assertSame($expected, $strings[$jsKey]);
        $this->assertSame($expected, Vtiger_Language_Handler::getJSTranslatedString('ja_jp', $jsKey, $module));
    }

    /**
     * React は Vtiger → Vtiger_JS → モジュール → モジュール_JS の順に上書きするので、
     * キーを持つ束はどれも同じ値でなければならない（どれが残っても同じ表示になるように）
     */
    #[DataProvider('expectedPerModule')]
    public function testGetTranslationsApiConvertsEveryBundleOnce(string $module, string $key, string $jsKey, string $expected): void
    {
        $translations = $this->fetchApiTranslations($module);
        $found = [];
        foreach ($translations as $bundle => $strings) {
            foreach ([$key, $jsKey] as $k) {
                if (isset($strings[$k])) {
                    $found["$bundle.$k"] = $strings[$k];
                }
            }
        }
        $this->assertNotEmpty($found);
        $this->assertSame(array_fill_keys(array_keys($found), $expected), $found);
    }

    public function testGetLanguageTranslatedStringConvertsOnce(): void
    {
        $this->assertSame('X3保存', Vtiger_Language_Handler::getLanguageTranslatedString('ja_jp', 'LBL_SAVE', 'Accounts'));
        $this->assertSame('X4取消', Vtiger_Language_Handler::getLanguageTranslatedString('ja_jp', 'LBL_CANCEL', 'Accounts'));
    }

    /**
     * $app_strings などを作る古い呼び出し元は、今までどおり変換済みの値を受け取る
     */
    public function testModuleStringsFromFileAreConvertedOnce(): void
    {
        $common = Vtiger_Language_Handler::getModuleStringsFromFile('ja_jp');
        $this->assertSame('X3保存', $common['languageStrings']['LBL_SAVE']);
        $this->assertSame('キャンセル', $common['languageStrings']['LBL_CANCEL']);

        $asAccounts = Vtiger_Language_Handler::getModuleStringsFromFile('ja_jp', 'Vtiger', 'Accounts');
        $this->assertSame('X4取消', $asAccounts['languageStrings']['LBL_CANCEL']);
    }

    /**
     * 対象言語を指定した規則は、その言語の表示にだけ効く（読み込み時の変換を外しても退行しない）
     */
    public function testLanguageSpecificRulesApplyOnlyToThatLanguage(): void
    {
        $this->assertSame('X5編集', vtranslate('LBL_EDIT', 'Accounts'));
        $this->assertSame('X5編集', $this->fetchApiTranslations('Accounts')['Vtiger']['LBL_EDIT']);
        $this->assertSame('X5編集', Vtiger_Language_Handler::export('Accounts', 'jsLanguageStrings')['JS_EDIT']);
        $this->assertSame('X6Edit', Vtiger_Language_Handler::getTranslatedString('LBL_EDIT', 'Accounts', 'en_us'));
        // 訳の無いキーはキーのまま返り、そこに含まれる "Edit" に en_us 用の規則は掛からない（表示言語は ja_jp）
        $this->assertSame('ZZ_Edit_NO_SUCH_KEY', vtranslate('ZZ_Edit_NO_SUCH_KEY', 'Accounts'));
    }

    /**
     * vtranslate の引数（多くは vtranslate 済みの文言やレコードの値）には、もう一度規則を掛けない
     */
    public function testVtranslateDoesNotConvertFormatArgumentsAgain(): void
    {
        // LBL_EDIT_FIELDS は '%s 項目の編集'。書式は1回だけ変換し、引数はそのまま埋める
        $this->assertSame('X3保存 項目のX5編集', vtranslate('LBL_EDIT_FIELDS', 'Accounts', 'X3保存'));
    }

    /**
     * 文言変更の一覧に出す Record モデルの表示値。対象言語は tpl の代わりにここで翻訳する。
     * 一覧の tpl が変更前・変更後の文言を変換しないことは E2E（D-07_言語変換.spec.ts）で確かめる
     */
    public function testRecordDisplayValuesForList(): void
    {
        $record = Settings_LanguageConverter_Record_Model::getInstanceById($this->ruleIds[0]);
        $record->setModule(Settings_LanguageConverter_Module_Model::getInstance('Settings:LanguageConverter'));

        $this->assertSame('保存', $record->getDisplayValue('before_string'));
        $this->assertSame('X3保存', $record->getDisplayValue('after_string'));
        $this->assertSame('全ての言語', $record->getDisplayValue('language'));
        $this->assertSame('全モジュール共通', $record->getDisplayValue('modulename'));
    }
}
