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

namespace Tests\Support;

use PearDatabase;
use PHPUnit\Framework\TestCase;
use Users_Record_Model;

/**
 * レコード単位の権限（isPermitted）が絡む処理を実 DB（テスト DB）で確かめるテストの土台。
 *
 * 本体（includes/runtime/LanguageHandler.php など）を実物で読み込むため、tests/Support/ の
 * スタブ（LanguageHandlerStubs.php など）と同じプロセスに同居できない。継承するテストクラスには
 * #[RunTestsInSeparateProcesses] と #[PreserveGlobalState(false)] を付け、読み込みは setUp（子プロセス側）で行う。
 *
 * 後始末は、作ったレコードの行・ユーザー・権限ファイルだけを消す。
 */
abstract class RecordPermissionTestCase extends TestCase
{
    /** 警告をそのまま扱う（読み捨てない）ファイル。テスト */
    private const OWN_CODE_PATTERN = '#/tests/#';

    /**
     * 作るユーザーのIDの下限。user_privileges/ は開発 DB と共有しているため、
     * 開発 DB のユーザーの権限ファイルと重ならない大きな ID で作る。
     */
    private const TEST_USER_ID_MIN = 900000;

    protected PearDatabase $db;

    /** 有効な管理者ユーザー（current_user） */
    protected Users_Record_Model $user;

    /** @var list<int> このテストで作ったレコード（vtiger_crmentity の行） */
    private array $entityIds = [];

    /** @var list<array{user:int, role:string, profile:int}> このテストで作ったユーザー */
    private array $createdUsers = [];

    protected static function boot(): void
    {
        // tests/bootstrap.php は Vtiger_Loader のオートロードを外すことがあるため、本体を使うテストはここで戻す
        if (class_exists('Vtiger_Loader', false)) {
            spl_autoload_register(['Vtiger_Loader', 'autoLoad']);
        }
        $root = dirname(__DIR__, 2);
        require_once $root . '/include/utils/utils.php';
        require_once $root . '/include/database/PearDatabase.php';
        vimport('includes.runtime.Globals');
        vimport('includes.runtime.LanguageHandler');
        vimport('includes.runtime.BaseModel');
        vimport('includes.runtime.Controller');
        vimport('includes.http.Request');
        vimport('includes.exceptions.AppException');
        require_once $root . '/modules/Users/Users.php';
        require_once $root . '/modules/Users/models/Record.php';
        require_once $root . '/vtlib/Vtiger/Module.php';
        date_default_timezone_set('Asia/Tokyo');
    }

    protected function setUp(): void
    {
        static::boot();

        // vtiger のコア（VTCacheUtils・LanguageHandler など）は PHP 8 で未定義変数・未定義キーの警告を出す。
        // phpunit.xml の failOnWarning で無関係な警告により失敗しないよう、テスト以外の
        // ファイルから出た警告・通知・非推奨だけを読み捨てる
        $previous = null;
        $previous = set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) use (&$previous): bool {
            if (!preg_match(self::OWN_CODE_PATTERN, str_replace('\\', '/', $errfile))) {
                return true;
            }
            return is_callable($previous) ? (bool) $previous($errno, $errstr, $errfile, $errline) : false;
        }, E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_DEPRECATED);

        $this->db = PearDatabase::getInstance();
        $row = $this->db->pquery('SELECT DATABASE() AS dbname', []);
        $actualDb = (string) $this->db->query_result($row, 0, 'dbname');
        if (!preg_match('/_test$/', $actualDb)) {
            self::fail("テストDB以外（{$actualDb}）に接続しています");
        }

        $result = $this->db->pquery("SELECT id FROM vtiger_users WHERE is_admin = 'on' AND status = 'Active' AND deleted = 0 ORDER BY id LIMIT 1", []);
        $userId = (int) $this->db->query_result($result, 0, 'id');
        self::assertGreaterThan(0, $userId, '前提: 有効な管理者ユーザーがいる');
        $this->user = $this->loadUser($userId);
        $this->setCurrentUser($this->user);
    }

    protected function tearDown(): void
    {
        foreach ($this->entityIds as $entityId) {
            $this->db->pquery('DELETE FROM vtiger_crmentity WHERE crmid = ?', [$entityId]);
        }
        foreach ($this->createdUsers as $created) {
            $this->db->pquery('DELETE FROM vtiger_user2role WHERE userid = ?', [$created['user']]);
            $this->db->pquery('DELETE FROM vtiger_users WHERE id = ?', [$created['user']]);
            $this->db->pquery('DELETE FROM vtiger_role2profile WHERE roleid = ?', [$created['role']]);
            $this->db->pquery('DELETE FROM vtiger_role WHERE roleid = ?', [$created['role']]);
            foreach (['vtiger_profile2standardpermissions', 'vtiger_profile2globalpermissions', 'vtiger_profile2tab', 'vtiger_profile2field', 'vtiger_profile'] as $table) {
                $this->db->pquery("DELETE FROM {$table} WHERE profileid = ?", [$created['profile']]);
            }
            foreach (['user_privileges', 'sharing_privileges'] as $prefix) {
                $path = dirname(__DIR__, 2) . "/user_privileges/{$prefix}_{$created['user']}.php";
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
        unset($GLOBALS['current_user']);
        restore_error_handler();
    }

    protected function setCurrentUser(Users_Record_Model $user): void
    {
        $GLOBALS['current_user'] = $user->getEntity();
    }

    /**
     * レコードの行（vtiger_crmentity だけ）を作る。モジュールの判定（getSalesEntityType）と
     * レコード単位の権限判定（isPermitted）・レコード名の取得に要る分だけを入れる。
     */
    protected function insertEntity(string $moduleName, string $label, ?int $ownerId = null): int
    {
        $ownerId ??= (int) $this->user->getId();
        $crmId = (int) $this->db->getUniqueID('vtiger_crmentity');
        $this->entityIds[] = $crmId;
        $this->db->pquery(
            'INSERT INTO vtiger_crmentity (crmid, smcreatorid, smownerid, modifiedby, setype, createdtime, modifiedtime, deleted, label)'
            . ' VALUES (?, ?, ?, ?, ?, NOW(), NOW(), 0, ?)',
            [$crmId, $ownerId, $ownerId, $ownerId, $moduleName, $label]
        );
        return $crmId;
    }

    /**
     * 指定したモジュール・操作の権限が無い一般ユーザーを作る（権限ファイルも作る）。
     *
     * 権限は Sales Profile（profileid=2）を写し、指定分だけ拒否にする。
     *
     * @param array<string, list<string>> $deniedActions モジュール名 => 拒否する操作名（例: ['Accounts' => ['DetailView']]）
     */
    protected function createRestrictedUser(array $deniedActions): Users_Record_Model
    {
        require_once dirname(__DIR__, 2) . '/modules/Users/CreateUserPrivilegeFile.php';

        $result = $this->db->pquery('SELECT MAX(profileid) AS m FROM vtiger_profile', []);
        $profileId = (int) $this->db->query_result($result, 0, 'm') + 1;
        $roleId = 'PU' . random_int(100000, 999999);
        $userId = $this->unusedUserId();
        $this->createdUsers[] = ['user' => $userId, 'role' => $roleId, 'profile' => $profileId];

        $this->db->pquery('INSERT INTO vtiger_profile (profileid, profilename, description) VALUES (?, ?, ?)', [$profileId, 'PHPUNIT_PROFILE_' . $profileId, 'phpunit']);
        $this->db->pquery(
            'INSERT INTO vtiger_profile2standardpermissions (profileid, tabid, operation, permissions)'
            . ' SELECT ?, tabid, operation, permissions FROM vtiger_profile2standardpermissions WHERE profileid = 2',
            [$profileId]
        );
        $this->db->pquery(
            'INSERT INTO vtiger_profile2globalpermissions (profileid, globalactionid, globalactionpermission)'
            . ' SELECT ?, globalactionid, globalactionpermission FROM vtiger_profile2globalpermissions WHERE profileid = 2',
            [$profileId]
        );
        $this->db->pquery(
            'INSERT INTO vtiger_profile2tab (profileid, tabid, permissions) SELECT ?, tabid, permissions FROM vtiger_profile2tab WHERE profileid = 2',
            [$profileId]
        );
        foreach ($deniedActions as $moduleName => $actions) {
            $tabId = (int) getTabid($moduleName);
            foreach ($actions as $actionName) {
                $actionResult = $this->db->pquery('SELECT actionid FROM vtiger_actionmapping WHERE actionname = ?', [$actionName]);
                $actionId = (int) $this->db->query_result($actionResult, 0, 'actionid');
                $this->db->pquery(
                    'UPDATE vtiger_profile2standardpermissions SET permissions = 1 WHERE profileid = ? AND tabid = ? AND operation = ?',
                    [$profileId, $tabId, $actionId]
                );
            }
        }

        $this->db->pquery(
            'INSERT INTO vtiger_role (roleid, rolename, parentrole, depth, allowassignedrecordsto) VALUES (?, ?, ?, ?, ?)',
            [$roleId, 'PHPUNIT_ROLE_' . $roleId, 'H1::' . $roleId, 1, 1]
        );
        $this->db->pquery('INSERT INTO vtiger_role2profile (roleid, profileid) VALUES (?, ?)', [$roleId, $profileId]);
        $this->db->pquery(
            "INSERT INTO vtiger_users (id, user_name, user_password, is_admin, status, deleted, date_entered, date_modified, crypt_type, first_name, last_name)"
            . " VALUES (?, ?, ?, 'off', 'Active', 0, NOW(), NOW(), 'MD5', 'PHPUnit', 'Restricted')",
            [$userId, 'phpunit_restricted_' . $userId, md5('phpunit')]
        );
        $this->db->pquery('INSERT INTO vtiger_user2role (userid, roleid) VALUES (?, ?)', [$userId, $roleId]);

        \createUserPrivilegesfile($userId);
        \createUserSharingPrivilegesfile($userId);

        return $this->loadUser($userId);
    }

    private function unusedUserId(): int
    {
        do {
            $userId = self::TEST_USER_ID_MIN + random_int(0, 99999);
            $result = $this->db->pquery('SELECT 1 FROM vtiger_users WHERE id = ?', [$userId]);
            $exists = $this->db->num_rows($result) > 0
                || file_exists(dirname(__DIR__, 2) . "/user_privileges/user_privileges_{$userId}.php");
        } while ($exists);
        return $userId;
    }

    private function loadUser(int $userId): Users_Record_Model
    {
        $user = Users_Record_Model::getInstanceById($userId, 'Users');
        self::assertInstanceOf(Users_Record_Model::class, $user);
        // Vtiger_Base_Model::has() は配列しか受け付けないため、column_fields（TrackableObject）のままだと
        // 言語の取得（Users_Record_Model::has）などで TypeError になる。画面からのログイン時と同じく配列にする
        // （tests/Support/DocumentsTestCase.php の loginAs と同じ）
        $entity = $user->getEntity();
        $entity->column_fields = (array) $entity->column_fields;
        $user->setData($entity->column_fields);
        return $user;
    }
}
