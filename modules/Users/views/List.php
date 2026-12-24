<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Users_List_View extends Settings_Vtiger_List_View {

	function getHeaderScripts(Vtiger_Request $request) {
		$headerScriptInstances = parent::getHeaderScripts($request);

		$jsFileNames = array(
			'modules.Users.resources.List',
		);

		$jsScriptInstances = $this->checkAndConvertJsScripts($jsFileNames);
		$headerScriptInstances = array_merge($headerScriptInstances, $jsScriptInstances);
		return $headerScriptInstances;
	}

	/**
	 * 一覧は <users-list> が API から取るため、Settings_Vtiger_List_View::preProcess を通さない
	 */
	public function preProcess(Vtiger_Request $request, $display = true) {
		Settings_Vtiger_Index_View::preProcess($request, true);
		$viewer = $this->getViewer($request);
		$viewer->view('ListViewHeader.tpl', $request->getModule(false));
	}

	public function process(Vtiger_Request $request) {
		$viewer = $this->getViewer($request);
		$currentUser = Users_Record_Model::getCurrentUserModel();
		$viewer->assign('CURRENT_USER_ID', $currentUser->getId());
		$viewer->assign('USERS_LIST_LABELS', json_encode(Users_UserList_Api::labels(), JSON_UNESCAPED_UNICODE));
		$viewer->view('ListViewContents.tpl', $request->getModule(false));
	}

	/**
	 * Setting module related Information to $viewer (for Vtiger7)
	 * @param type $request
	 * @param type $moduleModel
	 */
	public function setModuleInfo($request, $moduleModel){
		$fieldsInfo = array();
		$basicLinks = array();

		$moduleFields = $moduleModel->getFields();
		foreach($moduleFields as $fieldName => $fieldModel){
			$fieldsInfo[$fieldName] = $fieldModel->getFieldInfo();
		}

		$moduleBasicLinks = $moduleModel->getModuleBasicLinks();
		foreach($moduleBasicLinks as $basicLink){
			$basicLinks[] = Vtiger_Link_Model::getInstanceFromValues($basicLink);
		}

		$viewer = $this->getViewer($request);

		$listViewModel = Vtiger_ListView_Model::getInstance($moduleModel->getName()); 
		$linkParams = array('MODULE'=>$moduleModel->getName(), 'ACTION'=>$request->get('view')); 

		if(!$this->listViewLinks){ 
			$this->listViewLinks = $listViewModel->getListViewLinks($linkParams); 
		}

		$viewer->assign('LISTVIEW_LINKS', $this->listViewLinks); 
		$viewer->assign('FIELDS_INFO', json_encode($fieldsInfo));
		$viewer->assign('MODULE_BASIC_ACTIONS', $basicLinks);
	}

}