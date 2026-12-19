<?php
/**
 * マイグレーション: change_shorturl_handler_data_to_text
 * 生成日時: 20261220020000
 *
 * 短縮URLのハンドラデータ（vtiger_shorturls.handler_data）を TEXT に広げる（#2015）。
 *
 * handler_data には JSON を保存し、メール内リンクのクリック追跡では
 * リダイレクト先URL（redirectUrl）がそのまま入る。長いURL（SharePoint など）を
 * 含むと VARCHAR(255) を超えて切り捨てられ、JSON が壊れてリンク先を開けなくなる。
 * 検索対象の列ではないため、インデックスの効かない TEXT で問題ない。
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261220020000_ChangeShorturlHandlerDataToText extends FRMigrationClass {

    /** 既に十分広い型（これらなら変更しない） */
    const WIDE_TYPES = array('text', 'mediumtext', 'longtext');

    public function process() {
        if (!$this->checkColumnExists('vtiger_shorturls', 'handler_data')) {
            $this->log('vtiger_shorturls.handler_data が無いためスキップします');
            return;
        }

        $currentType = $this->getColumnType();
        if (in_array($currentType, self::WIDE_TYPES, true)) {
            $this->log('既に TEXT 系のためスキップします');
            return;
        }

        // 桁を広げる方向のみ。NULL 許可・既定値は変えない
        $this->db->pquery(
            'ALTER TABLE vtiger_shorturls MODIFY COLUMN handler_data TEXT DEFAULT NULL', array());
        $this->log("handler_data の型を {$currentType} から TEXT に変更しました");
    }

    /**
     * handler_data の現在の型を返す
     *
     * @return string 小文字の型名（取得できない場合は空文字）
     */
    private function getColumnType() {
        // PearDatabase は列名を小文字で扱うため、別名も小文字で付ける
        $result = $this->db->pquery(
            'SELECT DATA_TYPE AS data_type FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            array('vtiger_shorturls', 'handler_data'));
        if ($result === false || $this->db->num_rows($result) === 0) {
            return '';
        }
        return strtolower((string) $this->db->query_result($result, 0, 'data_type'));
    }

}
