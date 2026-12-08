<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/
chdir(dirname(__FILE__) . '/../../../');
include_once 'include/Webservices/Relation.php';
include_once 'vtlib/Vtiger/Module.php';
include_once 'includes/main/WebUI.php';
vimport('includes.http.Request');

class PBXManager_PBXManager_Callbacks {
    
    function validateRequest($vtigersecretkey,$request) {
        // 秘密鍵が未設定（PBX ゲートウェイ未設定）のときは、署名の有無にかかわらず拒否する
        if (!is_scalar($vtigersecretkey) || (string) $vtigersecretkey === '') {
            return false;
        }
        $signature = $request->get('vtigersignature');
        if (!is_string($signature) || $signature === '') {
            return false;
        }
        // == だと "0e…" 形式の数値文字列同士が等しくなるため、文字列として厳密に比較する
        return hash_equals((string) $vtigersecretkey, $signature);
    }

    function process($request){
	$pbxmanagerController = new PBXManager_PBXManager_Controller();
        $connector = $pbxmanagerController->getConnector();
        if($this->validateRequest($connector->getVtigerSecretKey(),$request)) {
            $pbxmanagerController->process($request);
        }else {
            // 認証に失敗したリクエストは処理せず、403 を返す
            http_response_code(403);
            $response = $connector->getXmlResponse();
            echo $response;
        }
    }
}
$pbxmanager = new PBXManager_PBXManager_Callbacks();
$pbxmanager->process(new Vtiger_Request($_REQUEST));
?>