<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class RecycleBin_RecycleBinAjax_Action extends Vtiger_Mass_Action {
	
	function __construct() {
		parent::__construct();
		$this->exposeMethod('restoreRecords');
		$this->exposeMethod('emptyRecycleBin');
		$this->exposeMethod('deleteRecords');
	}
	
	function checkPermission(Vtiger_Request $request) {
        if($request->get('mode') == 'emptyRecycleBin') {
            //Only admin user can empty the recycle bin, so this check is mandatory
            $currentUserModel = Users_Record_Model::getCurrentUserModel();
            if(!$currentUserModel->isAdminUser()) {
                throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
            }
            return true;
        }
		$targetModuleName = $request->get('sourceModule', $request->get('module'));
		$moduleModel = Vtiger_Module_Model::getInstance($targetModuleName);

		$currentUserPriviligesModel = Users_Privileges_Model::getCurrentUserPrivilegesModel();
		if(!$currentUserPriviligesModel->hasModuleActionPermission($moduleModel->getId(), 'Delete')) {
			throw new AppException(getTranslatedString('LBL_PERMISSION_DENIED'));
		}
	}

	function preProcess(Vtiger_Request $request) {
		return true;
	}

	function postProcess(Vtiger_Request $request) {
		return true;
	}

	public function process(Vtiger_Request $request) {
		$mode = $request->get('mode');
		
		if(!empty($mode)) {
			$this->invokeExposedMethod($mode, $request);
			return;
		}
	}
	
	/**
	 * Function to restore the deleted records.
	 * @param type $sourceModule
	 * @param type $recordIds
	 */
	public function restoreRecords(Vtiger_Request $request){
		$sourceModule = $request->get('sourceModule');
		$recordIds = $this->filterTargetRecordIds($sourceModule, $this->getRecordsListFromRequest($request));
		$recycleBinModule = new RecycleBin_Module_Model();
 
		$response = new Vtiger_Response();	
		if ($recordIds) {
			try {
				$recycleBinModule->restore($sourceModule, $recordIds);
				$response->setResult(array(true));
			} catch (DuplicateException $e) {
				$response->setError($e->getMessage(), $e->getDuplicationMessage(), $e->getMessage());
			} catch (Exception $e) {
				$response->setError($e->getMessage());
			}
		} else {
			$response->setResult(array(true));
		} 

		$response->emit();

	}
	
	/**
	 * Function to delete the records permanently in vitger CRM database
	 */
	public function emptyRecycleBin(Vtiger_Request $request){
		$recycleBinModule = new RecycleBin_Module_Model();
		
		$status = $recycleBinModule->emptyRecycleBin();
		
		if($status){
			$response = new Vtiger_Response();
			$response->setResult(array($status));
			$response->emit();
		}
	}
	
	/**
	 * Function to deleted the records permanently in CRM
	 * @param type $reocrdIds
	 */
	public function deleteRecords(Vtiger_Request $request){
		$recordIds = $this->filterTargetRecordIds($request->get('sourceModule'), $this->getRecordsListFromRequest($request));
		$recycleBinModule = new RecycleBin_Module_Model();
 
		$response = new Vtiger_Response();	
		if ($recordIds) {
			$recycleBinModule->deleteRecords($recordIds);
			$response->setResult(array(true));
			$response->emit();
		} 
	}

	/**
	 * 完全削除・復元の対象を、指定モジュールのレコードで、削除済み（ごみ箱にある）かつ削除権限があるものに絞る。
	 * 削除状態は基本テーブルの deleted を正とする（基本テーブルに deleted 列がないモジュールのみ vtiger_crmentity を見る）。
	 * @param mixed $sourceModule
	 * @param mixed $recordIds
	 * @return array<int, int>
	 */
	protected function filterTargetRecordIds($sourceModule, $recordIds) {
		if (empty($sourceModule) || !is_string($sourceModule) || !is_array($recordIds) || empty($recordIds)) {
			return array();
		}
		$recordIds = array_values(array_unique(array_map('intval', array_filter($recordIds, 'is_numeric'))));
		$recordIds = array_values(array_filter($recordIds, function ($recordId) {
			return $recordId > 0;
		}));
		if (empty($recordIds)) {
			return array();
		}
		$moduleModel = Vtiger_Module_Model::getInstance($sourceModule);
		if (!$moduleModel || !$moduleModel->isEntityModule()) {
			return array();
		}
		$focus = CRMEntity::getInstance($moduleModel->getName());
		$db = PearDatabase::getInstance();

		$tableName = $focus->table_name;
		$tableIndex = $focus->table_index;
		$columns = $db->getColumnNames($tableName);
		if (in_array('deleted', $columns)) {
			$query = "SELECT $tableIndex AS id FROM $tableName WHERE deleted = 1 AND $tableIndex IN (" . generateQuestionMarks($recordIds) . ')';
			$params = $recordIds;
		} else {
			$query = "SELECT $tableName.$tableIndex AS id FROM $tableName INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = $tableName.$tableIndex"
				. ' WHERE vtiger_crmentity.deleted = 1 AND vtiger_crmentity.setype = ? AND ' . "$tableName.$tableIndex IN (" . generateQuestionMarks($recordIds) . ')';
			$params = array_merge(array($moduleModel->getName()), $recordIds);
		}
		$result = $db->pquery($query, $params);

		$targetIds = array();
		while ($row = $db->fetchByAssoc($result, -1, false)) {
			$recordId = (int)$row['id'];
			if (isPermitted($moduleModel->getName(), 'Delete', $recordId) === 'yes') {
				$targetIds[] = $recordId;
			}
		}
		return $targetIds;
	}
	
}
