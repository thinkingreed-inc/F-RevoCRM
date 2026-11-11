<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

include_once 'include/Webservices/Query.php';
include_once 'include/Webservices/RelatedTypes.php';

function vtws_query_related($query, $id, $relatedLabel, $user, $filterClause = null) {
    global $log, $adb;

    $webserviceObject = VtigerWebserviceObject::fromId($adb, $id);
    $handlerPath  = $webserviceObject->getHandlerPath();
    $handlerClass = $webserviceObject->getHandlerClass();
    require_once $handlerPath;
    $handler = new $handlerClass($webserviceObject, $user, $adb, $log);
    $meta = $handler->getMeta();
    $entityName = $meta->getObjectEntityName($id);

	// Extract related module name from query.
    $relatedType = null;
    if (preg_match("/FROM\s+([^\s]+)/i", $query, $m)) {
	    $relatedType = trim($m[1]);
    }
    
    // Check for presence of expected relation.
    $found = false;
    $relatedTypes = vtws_relatedtypes($entityName, $user);
    foreach ($relatedTypes['information'] as $label => $information) {
        if ($label == $relatedLabel && $information['name'] == $relatedType) {
            $found = true;
            break;
        }
    }

    if (!$found) {
        throw new WebServiceException(WebServiceErrorCode::$UNKOWNENTITY, "Relation specified is incorrect");
    }
    
    vtws_preserveGlobal('currentModule', $entityName);

	// Fetch related record IDs - so we can further retrieve complete information using vtws_query 
    $relatedWebserviceObject = VtigerWebserviceObject::fromName($adb, $relatedType);
    $relatedHandlerPath  = $relatedWebserviceObject->getHandlerPath();
    $relatedHandlerClass = $relatedWebserviceObject->getHandlerClass();
    require_once $relatedHandlerPath;
    $relatedHandler = new $relatedHandlerClass($relatedWebserviceObject, $user, $adb, $log);
    $relatedIds = $handler->relatedIds($id, $relatedType, $relatedLabel, $relatedHandler);

	// Initialize return value
	$relatedRecords = array();
	
	// Rewrite query and extract related records if there at least one.
    if (!empty($relatedIds)) {    	
        $relatedIdClause = "id IN ('".implode("','", $relatedIds)."')";
        $queryParts = preg_split('/\bWHERE\b/i', $query, 2);
        if (count($queryParts) < 2) {
            $query .= " WHERE " . $relatedIdClause;
        } else {
            // VTQL は条件の括弧によるグループ化ができないため、「関連ID AND 条件1 OR 条件2」だと
            // 条件2 側で関連ID の制限が外れる。OR で区切られた各条件に関連ID の条件を付与する
            $query = $queryParts[0] ." WHERE " . vtws_query_related_distribute_condition($relatedIdClause, $queryParts[1]);
        }
        if(!empty($filterClause)){
            $query .= " " . $filterClause;
        }
        $query.=";";
        $relatedRecords = vtws_query($query, $user);
    }

	VTWS_PreserveGlobal::flush();	
    return $relatedRecords;
}

/**
 * WHERE 条件をトップレベルの OR で分割し、それぞれに関連ID の条件を AND で付与する
 * （AND は OR より優先されるため「関連ID AND 条件1 OR 関連ID AND 条件2」となる）
 * @param string $relatedIdClause 関連ID の条件
 * @param string $condition WHERE より後ろの条件
 * @return string
 */
function vtws_query_related_distribute_condition($relatedIdClause, $condition) {
    $parts = array();
    $current = '';
    $inQuote = false;
    $depth = 0;
    $length = strlen($condition);
    for ($i = 0; $i < $length; $i++) {
        $char = $condition[$i];
        if ($inQuote) {
            $current .= $char;
            if ($char === "'") {
                if ($i + 1 < $length && $condition[$i + 1] === "'") {
                    // '' は文字列中の引用符
                    $current .= "'";
                    $i++;
                } else {
                    $inQuote = false;
                }
            }
            continue;
        }
        if ($char === "'") {
            $inQuote = true;
        } else if ($char === '(') {
            $depth++;
        } else if ($char === ')') {
            $depth--;
        } else if ($depth === 0 && preg_match('/\G(?<!\w)OR(?!\w)/i', $condition, $m, 0, $i)) {
            $parts[] = $current;
            $current = '';
            $i += 1;
            continue;
        }
        $current .= $char;
    }
    $parts[] = $current;

    $conditions = array();
    foreach ($parts as $part) {
        $part = trim($part);
        $conditions[] = ($part === '') ? $relatedIdClause : $relatedIdClause . ' AND ' . $part;
    }
    return implode(' OR ', $conditions);
}
