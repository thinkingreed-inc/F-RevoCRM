<?php

/**
 * セットアップ用のユーザー設定ユーティリティ
 */
class FRUserSetting
{
    /** アクセスキーの長さ（Users::createAccessKey() と揃える） */
    public const ACCESS_KEY_LENGTH = 16;

    /**
     * ユーザーのアクセスキー（Webservice API のログインに使う）を作り直す
     *
     * setup/sql/dump_firstinstall.sql の admin には固定のアクセスキーが入っており、
     * dump を流し込んだだけでは全環境で同じ値になる。セットアップの最後に作り直す。
     * user_privileges/user_privileges_<id>.php にも値が書き出されるため、
     * 呼び出し側で createUserPrivilegesfile() を実行して反映すること。
     *
     * @return string 新しいアクセスキー
     */
    public static function regenerateAccessKey(int $userId): string
    {
        require_once dirname(__DIR__, 2) . '/include/Webservices/Utils.php';

        $accessKey = (string) vtws_generateRandomAccessKey(self::ACCESS_KEY_LENGTH);
        $db = PearDatabase::getInstance();
        $db->pquery('UPDATE vtiger_users SET accesskey = ? WHERE id = ?', [$accessKey, $userId]);

        return $accessKey;
    }
}
