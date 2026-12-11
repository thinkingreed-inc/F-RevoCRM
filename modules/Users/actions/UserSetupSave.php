<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Users_UserSetupSave_Action extends Users_Save_Action {

	public function process(Vtiger_Request $request) {
		$moduleName = $request->getModule();
		$userModuleModel = Users_Module_Model::getInstance($moduleName);
		$userRecordModel = Users_Record_Model::getCurrentUserModel();
		
		//Handling the user preferences
		$userRecordModel->set('mode','edit');
		$userRecordModel->set('language', $request->get('lang_name'));
		$userRecordModel->set('time_zone', $request->get('time_zone'));
		$userRecordModel->set('date_format', $request->get('date_format'));
		$userRecordModel->set('tagcloud', 0);
		$userRecordModel->save();
		//End

		//Handling the System Setup
		// この画面で行う基本通貨の変更（config.inc.php を書き換える）は、初回セットアップ時の管理者のみ許可する。
		// 言語・タイムゾーン等の個人設定の保存は対象外
		// （判定は insertEntryIntoCRMSetup より前に行うこと）
		$currencyName = $request->get('currency_name');
		if(!empty($currencyName) && Users_CRMSetup::isFirstUser(vglobal('current_user'))) {
			$userModuleModel->updateBaseCurrency($currencyName);
		}
		$userModuleModel->insertEntryIntoCRMSetup($userRecordModel->getId());
		//End

		header("Location: index.php");
		//End
	}
}