<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

/**
 * csrf-magic を読み込むかどうかの判定。
 *
 * 依存を持たない純粋な判定のみを置く（テスト時に重い WebUI をロードさせないため）。
 */
class Vtiger_CsrfMagicPolicy
{
    /**
     * csrf-magic の読み込みを除外するアクション。
     *
     * action は実際に実行されるハンドラそのものなので、他のアクションの検証を
     * 外すために悪用できない。
     *   - Login : ログインフォームは csrf-magic 適用前に自前でトークンを検証する
     *
     * @var list<string>
     */
    private const EXEMPT_ACTIONS = ['Login'];

    /**
     * csrf-magic を読み込まない（＝CSRF トークン検証を行わない）リクエストか判定する。
     *
     * mode はどのアクションにも付与できる独立パラメータのため、mode 単体で除外判定すると
     * `module=BI&action=WidgetDelete&mode=reset` のように任意のアクションから CSRF 検証を
     * 外せてしまう。基底 Vtiger_Action_Controller::validateRequest() は Referer ヘッダが
     * 無ければ素通りするため、csrf-magic を外された POST 専用アクションは無防備になる。
     * mode による除外は正規の呼び出し元である migrate/index.php の Migration モジュール宛に限定する。
     *
     * 旧実装にあった mode=reset は呼び出し元がリポジトリ内に存在しない死んだ条件のため削除した
     * （パスワード再発行は public/forgotPassword.php が独立したエントリポイントとして処理する）。
     *
     * @param mixed $action リクエストの action
     * @param mixed $mode   リクエストの mode
     * @param mixed $module リクエストの module
     * @return bool
     */
    public static function shouldSkip($action, $mode, $module)
    {
        // 配列など文字列以外を渡された場合は除外しない（fail-closed）
        if (is_string($action) && in_array($action, self::EXEMPT_ACTIONS, true)) {
            return true;
        }
        return is_string($mode) && $mode === 'fromMig'
            && is_string($module) && $module === 'Migration';
    }
}
