<?php

require_once 'include/utils/CompanyLogoUploader.php';

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

class Settings_Vtiger_UpdateCompanyLogo_Action extends Settings_Vtiger_Basic_Action {

	public function process(Vtiger_Request $request) {
		$qualifiedModuleName = $request->getModule(false);
		$moduleModel = Settings_Vtiger_CompanyDetails_Model::getInstance();

		$saveLogo = false;
		$logoDetails = isset($_FILES['logo']) ? $_FILES['logo'] : null;

		// 実画像判定・PHP タグ検査・ファイル名と拡張子のサーバ側決定は共通処理で行う
		$logoName = CompanyLogoUploader::validate($logoDetails);
		if ($logoName !== false && CompanyLogoUploader::save($logoDetails, $logoName)) {
			$saveLogo = true;
			$moduleModel->set('logoname', $logoName);
			$moduleModel->save();
		}

		$reloadUrl = $moduleModel->getIndexViewUrl();
		if (!$saveLogo) {
			$reloadUrl .= '&error=LBL_INVALID_IMAGE';
		}
		header('Location: ' . $reloadUrl);
	}
    
    public function validateRequest(Vtiger_Request $request) {
        $request->validateWriteAccess();
    }
}