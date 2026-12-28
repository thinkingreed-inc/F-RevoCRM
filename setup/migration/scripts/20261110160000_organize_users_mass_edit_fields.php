<?php

/**
 * ユーザーの項目の masseditable（すべて 1 だった）を整理する。
 * 0: 一括編集できない（切り替え不可） / 1: できる / 2: できない（レイアウトエディタで切り替え可）
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261110160000_OrganizeUsersMassEditFields extends FRMigrationClass
{
    private const NEVER = [
        'user_name', 'user_password', 'confirm_password', 'status', 'is_owner', 'imagename',
        'accesskey', 'userlabel', 'end_hour', 'theme', 'rowheight',
    ];

    /** Users_ListData_Model::HIDDEN_BLOCKS と同じ（クラスの読み込みに頼らないよう再掲） */
    private const HIDDEN_BLOCKS = ['LBL_CALENDAR_SETTINGS'];

    /** 人ごとに違う値の項目 */
    private const OFF_BY_DEFAULT = ['email1', 'last_name', 'first_name'];

    public function process(): void
    {
        $tabId = getTabid('Users');
        if (empty($tabId)) {
            $this->log('Users モジュールが見つからないため何もしません');
            return;
        }

        // インストール直後は user_name も 1。0 なら適用済みで、管理者がオンにした 1 と見分けられない
        $applied = $this->db->num_rows($this->db->pquery(
            "SELECT 1 FROM vtiger_field WHERE tabid = ? AND fieldname = 'user_name' AND masseditable = 0",
            [$tabId]
        )) > 0;

        $this->db->pquery(
            'UPDATE vtiger_field SET masseditable = 0 WHERE tabid = ? AND fieldname IN ('
                . generateQuestionMarks(self::NEVER) . ')',
            array_merge([$tabId], self::NEVER)
        );
        $this->log('一括編集できない項目を 0 にしました: ' . implode(', ', self::NEVER));

        if ($applied) {
            $this->log('適用済みのため、最初は一括編集できない項目は変えません');
        } else {
            // 管理者がすでに切り替えた値（1 以外）は変えない
            $this->db->pquery(
                'UPDATE vtiger_field SET masseditable = 2 WHERE tabid = ? AND masseditable = 1 AND fieldname IN ('
                    . generateQuestionMarks(self::OFF_BY_DEFAULT) . ')',
                array_merge([$tabId], self::OFF_BY_DEFAULT)
            );
            $this->log('最初は一括編集できない項目を 2 にしました: ' . implode(', ', self::OFF_BY_DEFAULT));
        }

        // 一覧の一括編集に出ないブロックの項目が、項目設定でオンに見えないように
        $this->db->pquery(
            'UPDATE vtiger_field f INNER JOIN vtiger_blocks b ON b.blockid = f.block
            SET f.masseditable = 0 WHERE f.tabid = ? AND b.blocklabel IN ('
                . generateQuestionMarks(self::HIDDEN_BLOCKS) . ')',
            array_merge([$tabId], self::HIDDEN_BLOCKS)
        );
        $this->log('一覧に出ないブロックの項目を 0 にしました: ' . implode(', ', self::HIDDEN_BLOCKS));
    }
}
