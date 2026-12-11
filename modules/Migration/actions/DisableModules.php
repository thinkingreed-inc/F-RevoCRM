<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Migration_DisableModules_Action extends Vtiger_Action_Controller {

	/**
	 * モジュールの無効化は管理者のみ
	 * @param Vtiger_Request $request
	 * @return bool
	 * @throws AppException
	 */
	public function checkPermission(Vtiger_Request $request) {
		$currentUser = Users_Record_Model::getCurrentUserModel();
		if (!$currentUser || !$currentUser->isAdminUser()) {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		return true;
	}

	/**
	 * POST と CSRF トークンを必須にする。
	 * 移行ウィザード経由（mode=fromMig）は CSRF 対策が読み込まれないため受け付けない
	 * @param Vtiger_Request $request
	 * @return void
	 * @throws AppException
	 */
	public function validateRequest(Vtiger_Request $request) {
		if ($request->get('mode') == 'fromMig') {
			throw new AppException(vtranslate('LBL_PERMISSION_DENIED'));
		}
		$request->validateWriteAccess();
	}

	public function process(Vtiger_Request $request) {
		$modulesList = $request->get('modulesList');
		if ($modulesList) {
			$moduleManagerModel = new Settings_ModuleManager_Module_Model();
			foreach ($modulesList as $moduleName) {
				$moduleManagerModel->disableModule($moduleName);
			}
		}

		header('Location: migrate/index.php');
	}

}
