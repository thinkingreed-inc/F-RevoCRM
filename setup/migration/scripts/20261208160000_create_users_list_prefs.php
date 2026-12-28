<?php

/**
 * ユーザー一覧の列の設定を管理者ごとに保存するテーブル（prefs は JSON。Users_ListPrefs_Model 参照）
 */

require_once 'includes/Loader.php';
require_once 'include/utils/utils.php';
require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261208160000_CreateUsersListPrefs extends FRMigrationClass
{
    public function process(): void
    {
        if ($this->checkTableExists('vtiger_users_list_prefs')) {
            $this->log('vtiger_users_list_prefs は既にあるため作りません');
            return;
        }
        $this->db->pquery(
            'CREATE TABLE vtiger_users_list_prefs (
                userid INT(19) NOT NULL,
                prefs TEXT NOT NULL,
                modifiedtime DATETIME DEFAULT NULL,
                PRIMARY KEY (userid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci',
            []
        );
        $this->log('vtiger_users_list_prefs を作りました');
    }
}
