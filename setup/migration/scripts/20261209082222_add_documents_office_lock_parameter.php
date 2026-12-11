<?php

/**
 * マイグレーション: add_documents_office_lock_parameter
 * 生成日時: 20261209082222
 *
 * ドキュメントを Office（デスクトップ版）で直接編集するときのロック時間（分）を
 * システム変数 DOCUMENTS_OFFICE_LOCK_MINUTES として追加する。
 *
 * Office は開いている間ロックを更新し続け、保存してもロックが延びる。
 * 更新が止まる（Office の異常終了・PC のスリープなど）とこの時間で外れる。
 * 既に登録されている場合は、管理者が変えた値を残すため何もしない。
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';
include_once('include/utils/CommonUtils.php');
include_once('includes/runtime/LanguageHandler.php');
include_once('includes/runtime/Globals.php');

class Migration20261209082222_AddDocumentsOfficeLockParameter extends FRMigrationClass
{
    public const KEY = 'DOCUMENTS_OFFICE_LOCK_MINUTES';

    public function process()
    {
        $result = $this->db->pquery("SELECT `id` FROM vtiger_parameters WHERE `key` = ?", [self::KEY]);
        if ($result !== false && $this->db->num_rows($result) > 0) {
            $this->log("システム変数 " . self::KEY . " は既に存在するためスキップします");
            return;
        }

        $columns = ['`key`', '`value`', '`description`'];
        $values = [self::KEY, '10', vtranslate('LBL_SETUP_PARAMETER_MESSAGE_DOCUMENTS_OFFICE_LOCK_MINUTES', 'Documents')];
        // 型・シークレットの列（20251028000000_add_parameters_type_and_secret_columns で追加）は
        // まだ無い環境もあるため、あるときだけ設定する
        if ($this->checkColumnExists('vtiger_parameters', 'type')) {
            $columns[] = '`type`';
            $values[] = 'integer';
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
        $this->log("システム変数 " . self::KEY . " を追加しました（10分）");

        $this->log("マイグレーション add_documents_office_lock_parameter が正常に完了しました");
    }
}
