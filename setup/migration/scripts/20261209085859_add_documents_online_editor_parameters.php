<?php

/**
 * マイグレーション: add_documents_online_editor_parameters
 * 生成日時: 20261209085859
 *
 * ブラウザでの編集（WOPI で編集サーバーとつなぐ）のシステム変数を追加する。
 *   DOCUMENTS_ONLINE_EDITOR_URL      : 編集サーバーの URL。空なら機能は無効（既定は空）
 *   DOCUMENTS_ONLINE_EDITOR_WOPI_URL : 編集サーバーから見た CRM の URL。空なら site_URL
 * 既に登録されている場合は、管理者が設定した値を残すため何もしない。
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';
include_once('include/utils/CommonUtils.php');
include_once('includes/runtime/LanguageHandler.php');
include_once('includes/runtime/Globals.php');

class Migration20261209085859_AddDocumentsOnlineEditorParameters extends FRMigrationClass
{
    /** @var array<string, string> キー => 説明の言語キー */
    public const PARAMETERS = [
        'DOCUMENTS_ONLINE_EDITOR_URL' => 'LBL_SETUP_PARAMETER_MESSAGE_DOCUMENTS_ONLINE_EDITOR_URL',
        'DOCUMENTS_ONLINE_EDITOR_WOPI_URL' => 'LBL_SETUP_PARAMETER_MESSAGE_DOCUMENTS_ONLINE_EDITOR_WOPI_URL',
    ];

    public function process()
    {
        foreach (self::PARAMETERS as $key => $descriptionKey) {
            $result = $this->db->pquery("SELECT `id` FROM vtiger_parameters WHERE `key` = ?", [$key]);
            if ($result !== false && $this->db->num_rows($result) > 0) {
                $this->log("システム変数 {$key} は既に存在するためスキップします");
                continue;
            }
            $columns = ['`key`', '`value`', '`description`'];
            $values = [$key, '', vtranslate($descriptionKey, 'Documents')];
            // 型・シークレットの列が無い環境もあるため、あるときだけ設定する
            if ($this->checkColumnExists('vtiger_parameters', 'type')) {
                $columns[] = '`type`';
                $values[] = 'string';
            }
            if ($this->checkColumnExists('vtiger_parameters', 'secret')) {
                $columns[] = '`secret`';
                $values[] = 0;
            }
            $this->db->pquery(
                "INSERT INTO vtiger_parameters (" . implode(', ', $columns) . ") VALUES ("
                    . implode(', ', array_fill(0, count($values), '?')) . ")",
                $values
            );
            $this->log("システム変数 {$key} を追加しました");
        }
        $this->log("マイグレーション add_documents_online_editor_parameters が正常に完了しました");
    }
}
