<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

/**
 * 一覧は UserList API で読むので何もしない。
 * このクラスが無いと Vtiger_ListAjax_View に回り、管理者でなくても開けてしまうため残す
 */
class Users_ListAjax_View extends Users_List_View
{
    /**
     * @param bool $display
     * @return bool
     */
    public function preProcess(Vtiger_Request $request, $display = true)
    {
        return true;
    }

    /**
     * @return bool
     */
    public function postProcess(Vtiger_Request $request)
    {
        return true;
    }

    /**
     * @return void
     */
    public function process(Vtiger_Request $request)
    {
    }

}
