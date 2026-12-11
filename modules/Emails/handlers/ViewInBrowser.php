<?php
/* +**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * ***********************************************************************************/
include_once 'modules/Users/Users.php';

class Emails_ViewInBrowser_Handler {

	/**
	 * 「ブラウザで表示」URL の署名を作る（メール ID ＋ 受信者 ID を HMAC-SHA256 で署名）
	 * application_unique_key は URL に載せず、ここで用途別の鍵を導いて署名にだけ使う。
	 * 鍵が未設定（プレースホルダ含む）なら false を返し、検証は常に失敗させる。
	 * @param <Integer> $emailId
	 * @param <String> $recipientIdWithModule - 例: C123
	 * @return <String|false>
	 */
	static function generateSignature($emailId, $recipientIdWithModule) {
		$appKey = vglobal('application_unique_key');
		if (!is_string($appKey) || $appKey === '' || $appKey === '_VT_APP_UNIQKEY_') {
			return false;
		}
		$secret = hash_hmac('sha256', 'vtiger-email-view', $appKey);
		return hash_hmac('sha256', (int) $emailId . "\0" . $recipientIdWithModule, $secret);
	}

	function isRequestAuthorized(Vtiger_Request $request, $emailId) {
		$recipientIdWithModule = $request->get('rid');
		$verifyValue = $request->get('rv');
		if (!is_string($recipientIdWithModule) || $recipientIdWithModule === '' || !is_string($verifyValue) || $verifyValue === '') {
			return false;
		}
		$expected = self::generateSignature($emailId, $recipientIdWithModule);
		return $expected !== false && hash_equals($expected, $verifyValue);
	}

	/**
	 * Function verifies the application key and get the html content
	 * by replacing merge tags with appropriate values.
	 * @global type $current_user
	 * @global type $site_URL
	 * @param type $data
	 */
	function viewInBrowser($data) {
		$request = new Vtiger_Request(vtlib_purify($_REQUEST));
		$isRequestAuthorized = $this->isRequestAuthorized($request, $data['emailId']);
		if ($isRequestAuthorized) {
			global $current_user, $site_URL;
			$current_user = Users::getActiveAdminUser();

			$emailId = $data['emailId'];
			$parentModule = $data['parentModule'];

			$shorturlId = $request->get('id');
			$recipientIdWithModule = $request->get('rid');
			$recipientId = substr($recipientIdWithModule, 1);
			$recordModel = Emails_Record_Model::getInstanceById($emailId);
			$recordModel->updateTrackDetails($recipientId); // Function increases track access count to 1
			$description = $recordModel->get('description');
			$urlParameters = array();
			$urlParameters['rid'] = $recipientIdWithModule;
			$url = http_build_query($urlParameters);
			$rlock = self::generateSignature($emailId, $recipientIdWithModule);
			$viewInBrowserMergeTagURL = $site_URL . "/shorturl.php?id=$shorturlId&$url&rv=$rlock";
			$mergedDescription = str_replace(EmailTemplates_Module_Model::$BROWSER_MERGE_TAG, $viewInBrowserMergeTagURL, $description);
			$htmlContent = getMergedDescription($mergedDescription, $recipientId, $parentModule);
			header('Content-Type: text/html; charset=utf-8');
			$docTypeAddedContent = self::addDoctypeIfNotExist($htmlContent);
			echo $docTypeAddedContent;
		}
	}

	/**
	 * Function to add doctype if not exist
	 * @staticvar string $DEFAULT_DOCTYPE
	 * @param type $htmlContent
	 * @return string
	 */
	static function addDoctypeIfNotExist($htmlContent) {
		$content = decode_html($htmlContent);
		$DEFAULT_DOCTYPE = '<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.01//EN" "http://www.w3.org/TR/html4/strict.dtd">';
		$matches = array();
		preg_match("/(<!DOCTYPE.+\>)/i", $content, $matches);
		if (!empty($matches)) {
			$docTypeRemovedContent = str_replace($matches[0], " ", $content);
			$htmlContent = $matches[0] . "<div style='padding:0px 300px;'>" . $docTypeRemovedContent . "</div>";
		} else {
			$htmlContent = $DEFAULT_DOCTYPE . "<div style='padding:0px 300px;'>" . $content . "</div>";
		}
		return $htmlContent;
	}

}
?>