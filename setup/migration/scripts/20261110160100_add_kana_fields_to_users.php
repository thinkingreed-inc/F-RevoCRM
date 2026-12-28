<?php

/**
 * ユーザーに「姓(フリガナ)」「名(フリガナ)」を足し、「名」の後ろに並べる。
 * 一括編集は姓・名と同じく 2（最初はできない）。
 */

require_once 'includes/Loader.php';
require_once 'include/utils/utils.php';
include_once 'vtlib/Vtiger/Module.php';
require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261110160100_AddKanaFieldsToUsers extends FRMigrationClass
{
    private const FIELDS = [
        'last_name_kana' => 'Last Name (Kana)',
        'first_name_kana' => 'First Name (Kana)',
    ];

    public function process(): void
    {
        $module = Vtiger_Module::getInstance('Users');
        $block = $module ? Vtiger_Block::getInstance('LBL_USERLOGIN_ROLE', $module) : false;
        if (!$module || !$block) {
            $this->log('Users モジュールまたは「ユーザーのログインと役割」ブロックが見つからないため何もしません');
            return;
        }

        foreach (self::FIELDS as $name => $label) {
            if (Vtiger_Field::getInstance($name, $module)) {
                $this->log($name . ' は既にあるため追加しません');
                continue;
            }
            $field = new Vtiger_Field();
            $field->name = $name;
            $field->label = $label;
            $field->table = 'vtiger_users';
            $field->column = $name;
            $field->columntype = 'VARCHAR(255)';
            $field->uitype = 1;
            $field->typeofdata = 'V~O';
            $field->presence = 2;
            $field->masseditable = 2;
            $field->quickcreate = 1;
            $block->addField($field);
            $this->log($name . ' を追加しました');
        }

        $this->placeAfterFirstName((int) $block->id);
    }

    private function placeAfterFirstName(int $blockId): void
    {
        $tabId = getTabid('Users');
        $result = $this->db->pquery(
            'SELECT fieldname, sequence FROM vtiger_field WHERE tabid = ? AND block = ? ORDER BY sequence, fieldid',
            [$tabId, $blockId]
        );
        $names = [];
        while ($row = $this->db->fetchByAssoc($result)) {
            $names[] = $row['fieldname'];
        }
        $kana = array_keys(self::FIELDS);
        $others = array_values(array_diff($names, $kana));
        $position = array_search('first_name', $others, true);
        if ($position === false) {
            return;
        }
        array_splice($others, $position + 1, 0, $kana);
        foreach ($others as $index => $name) {
            $this->db->pquery(
                'UPDATE vtiger_field SET sequence = ? WHERE tabid = ? AND block = ? AND fieldname = ?',
                [$index + 1, $tabId, $blockId, $name]
            );
        }
        $this->log('フリガナの項目を「名」の後ろに並べました');
    }
}
