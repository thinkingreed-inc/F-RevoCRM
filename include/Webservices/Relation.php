<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

function GetRelatedList($module,$relatedmodule,$focus,$query,$button,$returnset,$id='',$edit_val='',$del_val='',$skipActions=false) {
	// webservice.php ではドキュメントの関連リスト（retrieve_related・query_related）を
	// 参照できるフォルダのものに絞る（include/RelatedListView.php の GetRelatedListBase と同じ）
	require_once 'include/Webservices/DocumentFolderAccess.php';
	$query = WebserviceDocumentFolderAccess::restrictRelatedQuery($relatedmodule, $query);
	return array( 'query' => $query , 'entries' => array() );
}

/**
 * Function that returns Activity History Query
 * @return <String>
 */
function GetHistory($parentmodule,$query,$id){
    return array('query' => $query);
}
?>
