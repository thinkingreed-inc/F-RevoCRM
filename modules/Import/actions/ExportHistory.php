<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Import_ExportHistory_Action extends Vtiger_Action_Controller {

    /**
     * インポート履歴の所有者・対象モジュールの権限を確認する
     * @param Vtiger_Request $request
     * @return bool
     * @throws AppException
     */
    public function checkPermission(Vtiger_Request $request) {
        $importInfo = $this->getImportQueueInfo($request->get('importid'));
        if ($importInfo === null) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
        $currentUser = Users_Record_Model::getCurrentUserModel();
        if (!$currentUser->isAdminUser() && (int)$importInfo['userid'] !== (int)$currentUser->getId()) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
        $moduleName = getTabname($importInfo['tabid']);
        if (!$moduleName || !Users_Privileges_Model::isPermitted($moduleName, 'DetailView')) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
        return true;
    }

    /**
     * importid に対応する vtiger_import_queue の行を返す。存在しない・不正な値なら null
     * @param mixed $importId
     * @return array{userid: int, tabid: int}|null
     */
    protected function getImportQueueInfo($importId): ?array {
        if (!is_numeric($importId) || (int)$importId <= 0 || (string)(int)$importId !== (string)$importId) {
            return null;
        }
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT userid, tabid FROM vtiger_import_queue WHERE importid = ?', array((int)$importId));
        if (!$result || $db->num_rows($result) == 0) {
            return null;
        }
        return array(
            'userid' => (int)$db->query_result($result, 0, 'userid'),
            'tabid' => (int)$db->query_result($result, 0, 'tabid'),
        );
    }

    public function process(Vtiger_Request $request) {
        $db = PearDatabase::getInstance();        
        $obj = new Vtiger_ExportData_Action();

        // テーブル名に埋め込む値は、checkPermission() で検証済みの vtiger_import_queue の値のみを使う
        $importInfo = $this->getImportQueueInfo($request->get('importid'));
        if ($importInfo === null) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
        }
        $importid = (int)$request->get('importid');
        $importUser = Users_Record_Model::getInstanceById($importInfo['userid'], 'Users');

        $moduleName = getTabname($importInfo['tabid']);
        $request->set('source_module',$moduleName);

        $tableName = Import_Utils_Helper::getDbTableName($importUser,$importid);
        if (!Vtiger_Utils::CheckTable($tableName)) {
            throw new AppException(vtranslate('LBL_RECORD_NOT_FOUND'));
        }
        $query = "select * from $tableName";
		$result = $db->pquery($query, array());
        $entries = array();
		for ($j = 0; $j < $db->num_rows($result); $j++) {
            $entries[] = $db->fetchByAssoc($result, $j);
		}

        for ($i = 0; $i < $j; $i++){
            if (array_key_exists('status',$entries[$i])){
                $entries[$i]['status'] = $this->translateStatus($entries[$i]['status']);
            }
		}

        $translatedHeaders = $this->getHeaders($tableName, $moduleName);
		$obj->output($request, $translatedHeaders, $entries);

    }

    public function getHeaders($tableName, $moduleName) {
        $db = PearDatabase::getInstance();        
        $moduleModel = Vtiger_Module_Model::getInstance($moduleName);
        $fields = $moduleModel->getFields();

        $result = $db->pquery("SHOW COLUMNS FROM $tableName", array());
        $columns = [];
        while ($row = $db->fetchByAssoc($result)) {
            $columns[] = $row['field'];
        }
        $translatedHeaders = array();
		foreach($columns as $column) {
            $label = null;
            if (isset($fields[$column])) {
                $label = $fields[$column]->get('label');
            } else {
                $label = $column;
            }
            
			$translatedHeaders[] = vtranslate($label, $moduleName);
		}

		$translatedHeaders = array_map('decode_html', $translatedHeaders);
		return $translatedHeaders;
    }

    public function translateStatus($status) {
        $statusLabel = $status;
        switch ($status) {
            case Import_Data_Action::$IMPORT_RECORD_NONE	: $statusLabel = "LBL_IMPORT_RECORD_NONE";    break;	
            case Import_Data_Action::$IMPORT_RECORD_CREATED	: $statusLabel = "LBL_IMPORT_RECORD_CREATED";	break;	
            case Import_Data_Action::$IMPORT_RECORD_SKIPPED	: $statusLabel = "LBL_IMPORT_RECORD_SKIPPED";	break;	
            case Import_Data_Action::$IMPORT_RECORD_UPDATED	: $statusLabel = "LBL_IMPORT_RECORD_UPDATED";	break;
            case Import_Data_Action::$IMPORT_RECORD_MERGED	: $statusLabel = "LBL_IMPORT_RECORD_MERGED";	break;	
            case Import_Data_Action::$IMPORT_RECORD_FAILED	: $statusLabel = "LBL_IMPORT_RECORD_FAILED";	break;
        }
        return vtranslate($statusLabel, 'Import');
    } 

}
