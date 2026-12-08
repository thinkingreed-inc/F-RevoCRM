<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  F-RevoCRM Open Source
 * The Initial Developer of the Original Code is F-RevoCRM.
 * Portions created by thinkingreed are Copyright (C) F-RevoCRM.
 * All Rights Reserved.
 ************************************************************************************/

/**
 * webservice でのドキュメントのフォルダ権限
 *
 * ドキュメントの公開範囲はフォルダごとの権限（vtiger_folder_permissions）で決まり、
 * 共有ルールの対象からは外れている。標準の権限判定（isPermitted / webservice の EntityMeta）は
 * フォルダを見ないため、そのままでは webservice.php から参照できないフォルダのドキュメントの
 * 取得・ファイル取得・query と、変更権限の無いフォルダのドキュメントの更新・削除ができてしまう。
 *
 * 判定そのものは PC と同じ Documents_FolderPermission に任せ、ここでは webservice の
 * 共通処理（VtigerCRMObjectMeta / VtigerModuleOperation / GetRelatedList）に合わせて
 * 条件の足し方・エラーの返し方をそろえるだけにする。
 *
 * 効かせるのは API の入口（public/webservice.php）が enforce() したときだけ。
 * PC の画面は各 View/Action が Documents_FolderPermission で判定するため、ここでは扱わない。
 * 顧客ポータル（portalservice.php）・ワークフロー等の内部呼び出しの挙動は変えない。
 */
final class WebserviceDocumentFolderAccess
{
    public const MODULE_NAME = 'Documents';

    /** フォルダ未指定で登録したときの保存先（vtiger_notes.folderid の既定値） */
    public const DEFAULT_FOLDER_ID = 1;

    /**
     * 変更とみなす操作（EntityMeta / isPermitted の操作名）
     *
     * @var list<string>
     */
    private const EDIT_ACTIONS = ['EditView', 'Save', 'Delete'];

    private static bool $enforced = false;

    /**
     * 共通の webservice 処理でフォルダ権限を効かせる（API の入口で呼ぶ）
     *
     * @param bool $flag
     */
    public static function enforce($flag = true): void
    {
        self::$enforced = (bool) $flag;
    }

    public static function isEnforced(): bool
    {
        return self::$enforced;
    }

    /**
     * このモジュールにフォルダ権限を効かせるか
     *
     * @param string|null $moduleName
     */
    public static function isEnforcedFor($moduleName): bool
    {
        return self::$enforced && $moduleName === self::MODULE_NAME;
    }

    /**
     * ドキュメントに対して操作できるか
     *
     * @param int|string $notesId
     * @param string $action 'DetailView' / 'EditView' / 'Delete' など
     */
    public static function isPermitted($notesId, $action): bool
    {
        self::loadFolderPermission();
        $notesId = (int) $notesId;
        if (!Documents_FolderPermission::canAccessDocument($notesId)) {
            return false;
        }
        if (in_array($action, self::EDIT_ACTIONS, true)) {
            return (bool) Documents_FolderPermission::canEditDocument($notesId);
        }
        return true;
    }

    /**
     * フォルダに書き込めなければ例外を投げる（新規登録先・移動先）
     *
     * @param int $folderId
     * @throws WebServiceException
     */
    public static function assertFolderWritable($folderId): void
    {
        self::loadFolderPermission();
        if (!Documents_FolderPermission::canEditFolder((int) $folderId)) {
            throw new WebServiceException(
                WebServiceErrorCode::$ACCESSDENIED,
                vtranslate('LBL_DOCUMENT_READONLY', self::MODULE_NAME)
            );
        }
    }

    /**
     * 新規登録できるかを確認する（保存先のフォルダに書き込めること）
     *
     * @param string|null $elementType
     * @param mixed $element 送られた項目（配列以外はフォルダ未指定として扱う）
     * @throws WebServiceException
     */
    public static function assertCreatable($elementType, $element): void
    {
        if (!self::isEnforcedFor($elementType)) {
            return;
        }
        $folderId = self::folderIdOf(is_array($element) && isset($element['folderid']) ? $element['folderid'] : null);
        self::assertFolderWritable($folderId ? $folderId : self::DEFAULT_FOLDER_ID);
    }

    /**
     * 更新でフォルダを変える場合に、移動先に書き込めるかを確認する
     *
     * 今のフォルダで変更できるかは hasPermission（vtws_update / vtws_revise）が見る。
     *
     * @param string|null $elementType
     * @param mixed $element 送られた項目（配列以外はフォルダ未指定として扱う）
     * @throws WebServiceException
     */
    public static function assertMovable($elementType, $element): void
    {
        if (!self::isEnforcedFor($elementType)) {
            return;
        }
        $folderId = self::folderIdOf(is_array($element) && isset($element['folderid']) ? $element['folderid'] : null);
        if ($folderId) {
            self::assertFolderWritable($folderId);
        }
    }

    /**
     * 項目値のフォルダIDを数値にする（WSID 形式 "22x1" で送られても受け付ける）
     *
     * @param mixed $value
     * @return int|null 未指定なら null
     */
    public static function folderIdOf($value)
    {
        if (!is_scalar($value) || $value === '') {
            return null;
        }
        $value = (string) $value;
        if (strpos($value, 'x') !== false) {
            $parts = explode('x', $value);
            $value = end($parts);
        }
        return (int) $value;
    }

    /**
     * VTQL（query 操作）の FROM 句に足す、参照できるフォルダに絞る結合
     *
     * VTQL はアクセス制御の条件を FROM と WHERE の間に差し込むため、結合で絞る。
     * 件数取得（count(*)）もこの結合を通るので、件数と一覧がずれない。
     *
     * @param string|null $moduleName
     * @return string 効かせない・制限しない場合は空文字
     */
    public static function accessControlJoin($moduleName): string
    {
        if (!self::isEnforcedFor($moduleName)) {
            return '';
        }
        $folderIds = self::accessibleFolderIds();
        if ($folderIds === null) {
            return '';
        }
        $condition = empty($folderIds)
            ? '1=0'
            : 'ws_doc_folder.folderid IN (' . implode(',', array_map('intval', $folderIds)) . ')';
        return ' INNER JOIN vtiger_attachmentsfolder ws_doc_folder'
            . ' ON ws_doc_folder.folderid = vtiger_notes.folderid AND ' . $condition . ' ';
    }

    /**
     * 関連リストのクエリを、効かせる場合だけ参照できるフォルダのドキュメントに絞る
     *
     * @param string|null $relatedModule
     * @param string $query
     */
    public static function restrictRelatedQuery($relatedModule, $query): string
    {
        if (!self::isEnforcedFor($relatedModule) || stripos($query, 'vtiger_notes') === false) {
            return $query;
        }
        $folderIds = self::accessibleFolderIds();
        if ($folderIds === null) {
            return $query;
        }
        // 条件はフォルダIDの列挙にしてサブクエリを含めない。呼び出し先のクエリ加工が
        // WHERE で分割するため、サブクエリの WHERE があると壊れる
        $condition = empty($folderIds)
            ? ' AND 1=0'
            : ' AND vtiger_notes.folderid IN (' . implode(',', array_map('intval', $folderIds)) . ')';
        if (preg_match('/\s(GROUP|ORDER)\s+BY\s/i', $query, $matches, PREG_OFFSET_CAPTURE)) {
            $position = $matches[0][1];
            return substr($query, 0, $position) . $condition . substr($query, $position);
        }
        return $query . $condition;
    }

    /**
     * 参照できるフォルダID
     *
     * @return int[]|null 管理者（制限しない）は null
     */
    private static function accessibleFolderIds()
    {
        self::loadFolderPermission();
        $condition = Documents_FolderPermission::buildAccessibleCondition('af.folderid');
        if ($condition['sql'] === '') {
            return null;
        }
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            'SELECT af.folderid FROM vtiger_attachmentsfolder af WHERE 1=1' . $condition['sql'],
            $condition['params']
        );
        $folderIds = [];
        if ($result !== false) {
            $rows = $db->num_rows($result);
            for ($i = 0; $i < $rows; $i++) {
                $folderIds[] = (int) $db->query_result($result, $i, 'folderid');
            }
        }
        return $folderIds;
    }

    private static function loadFolderPermission(): void
    {
        require_once 'modules/Documents/utils/FolderPermission.php';
    }
}
