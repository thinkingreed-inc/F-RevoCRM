<?php

/**
 * Word / Excel / PowerPoint（デスクトップ版）で直接編集するための API
 *
 * Usage:
 *   POST module=Documents&api=OfficeEdit&mode=open&record=<id>
 *     → WebDAV 用トークンを発行し、Office の URI（ms-excel:ofe|u|https://...）を返す。
 *       画面はこの URI を開くと PC の Office が起動する
 *   POST module=Documents&api=OfficeEdit&mode=unlock&record=<id>
 *     → Office のロックを解除する（ロックした本人か管理者のみ）。
 *       Office が異常終了してロックが残ったときに、画面から差し替えられるようにするため
 */
require_once 'modules/Documents/utils/FolderPermission.php';
require_once 'modules/Documents/utils/OfficeEdit.php';

class Documents_OfficeEdit_Api extends Vtiger_Api_Controller
{
    /**
     * @return array<int, array<string, string>>
     */
    public function requiresPermission(Vtiger_Request $request)
    {
        $permissions = parent::requiresPermission($request);
        $permissions[] = ['module_parameter' => 'module', 'action' => 'EditView', 'record_parameter' => 'record'];
        return $permissions;
    }

    public function checkPermission(Vtiger_Request $request)
    {
        parent::checkPermission($request);
        // フォルダ権限（参照のみのフォルダのドキュメントは編集させない）
        Documents_FolderPermission::checkRequestEdit($request);
        return true;
    }

    /**
     * @return Vtiger_Response
     */
    protected function processApi(Vtiger_Request $request)
    {
        $recordId = (int) $request->get('record');
        if ($recordId <= 0) {
            $this->sendError('Record ID is required', 400);
        }
        $mode = $request->get('mode');
        switch ($mode) {
            case 'open':
                return $this->sendSuccess($this->open($recordId));
            case 'unlock':
                return $this->sendSuccess($this->unlock($recordId));
            default:
                throw new ApiException('Invalid mode: ' . $mode, 400);
        }
    }

    /**
     * トークンを発行して Office の URI を返す
     *
     * @param int $recordId
     * @return array<string, mixed>
     */
    private function open($recordId)
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT n.filename, n.filelocationtype FROM vtiger_notes n
            INNER JOIN vtiger_crmentity e ON e.crmid = n.notesid
            WHERE n.notesid = ? AND e.deleted = 0",
            [$recordId]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            throw new Exception(vtranslate('LBL_RECORD_NOT_FOUND', 'Vtiger'));
        }
        $fileName = decode_html($db->query_result($result, 0, 'filename'));
        $application = Documents_OfficeEdit::getApplication($fileName);
        if ($db->query_result($result, 0, 'filelocationtype') !== 'I' || $application === null) {
            throw new Exception(vtranslate('LBL_OFFICE_EDIT_UNSUPPORTED', 'Documents'));
        }

        $currentUser = Users_Record_Model::getCurrentUserModel();
        $token = Documents_OfficeEdit::issueToken($recordId, (int) $currentUser->getId());
        $webDavUrl = Documents_OfficeEdit::buildWebDavUrl($token['token'], $recordId, $fileName);

        return [
            'application' => $application,
            'uri' => Documents_OfficeEdit::buildOfficeUri($application, $webDavUrl),
            'expires_at' => $token['expires_at'],
            'secure' => Documents_OfficeEdit::isSecureSite(),
            // 他の人が編集中なら Office は読み取り専用で開く。画面で先に知らせるために返す
            'lock' => Documents_OfficeEdit::describeLock($recordId, $currentUser),
        ];
    }

    /**
     * ロックを解除する
     *
     * @param int $recordId
     * @return array<string, bool>
     */
    private function unlock($recordId)
    {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        $lock = Documents_OfficeEdit::getActiveLock($recordId);
        if ($lock === null) {
            return ['released' => false];
        }
        if (!Documents_OfficeEdit::canReleaseLock($lock, $currentUser)) {
            throw new Exception(vtranslate('LBL_OFFICE_UNLOCK_DENIED', 'Documents'));
        }
        Documents_OfficeEdit::releaseLocks($recordId);
        return ['released' => true];
    }

    public function validateRequest(Vtiger_Request $request): void
    {
        $request->validateWriteAccess();
    }
}
