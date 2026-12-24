<?php

/* +**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * ***********************************************************************************/

/**
 * ユーザーのエクスポート（QueryGenerator は有効なユーザーだけになるため Users_ListData_Model で SQL を作る）
 */
class Users_ExportData_Action extends Vtiger_ExportData_Action
{
    private const BATCH_LIMIT = 10000;

    /** パスワード・写真 */
    private const EXCLUDED_UITYPES = [99, 105];

    /**
     * @var array<string, Vtiger_Field_Model>
     */
    public $moduleFieldInstances = [];

    /**
     * @var list<string>
     */
    public $accessibleFields = [];

    /**
     * @return array<mixed>
     */
    public function requiresPermission(\Vtiger_Request $request)
    {
        return [];
    }

    /**
     * @return bool
     */
    public function checkPermission(Vtiger_Request $request)
    {
        $currentUserModel = Users_Record_Model::getCurrentUserModel();
        if (!$currentUserModel->isAdminUser()) {
            throw new AppException(vtranslate('LBL_PERMISSION_DENIED', 'Vtiger'));
        }
        return true;
    }

    /**
     * 別のモジュールの入口（source_module=Users）から回されたときも管理者に限り、Users へ回し直さない（回し直すと終わらない）
     *
     * @return void
     */
    public function ExportData(Vtiger_Request $request)
    {
        $this->checkPermission($request);
        $this->moduleCall = true;
        parent::ExportData($request);
    }

    /**
     * @param string $moduleName
     * @return array<string, Vtiger_Field_Model>
     */
    public function moduleFieldInstances($moduleName)
    {
        $fields = [];
        $moduleModel = Vtiger_Module_Model::getInstance('Users');
        if (!$moduleModel) {
            return $fields;
        }
        foreach ($moduleModel->getFields() as $name => $field) {
            if (self::isExportable($field)) {
                $fields[(string) $name] = $field;
            }
        }
        return $fields;
    }

    /** 役割だけは vtiger_users でなく vtiger_user2role にある */
    private static function isExportable(Vtiger_Field_Model $field): bool
    {
        $table = (string) $field->get('table');
        return in_array((int) $field->get('presence'), [0, 2], true)
            && (int) $field->get('displaytype') === 1
            && !in_array((int) $field->get('uitype'), self::EXCLUDED_UITYPES, true)
            && ($table === 'vtiger_users' || $field->getName() === 'roleid');
    }

    /**
     * @return string
     */
    public function getExportQuery(Vtiger_Request $request)
    {
        $mode = (string) $request->getMode();

        $columns = [];
        foreach ($this->moduleFieldInstances as $name => $field) {
            $columns[(string) $name] = (string) $field->get('column');
        }
        $this->accessibleFields = array_keys($columns);

        $params = [
            'status' => $request->get('status'),
            'sort' => $this->decodeJson($request->getRaw('sort')),
        ];
        if ($mode !== 'ExportAllData') {
            $params['search'] = $this->decodeJson($request->getRaw('search'));
        }
        if ($mode === 'ExportCurrentPage') {
            $params['page'] = $request->get('page');
            $params['limit'] = $request->get('limit');
        }
        if ($mode === 'ExportSelectedRecords') {
            $params['ids'] = $this->getSelectedUserIds($request);
        }

        $listData = new Users_ListData_Model($params, Users_ListData_Model::getFieldDefinitions(false));
        $offset = $mode === 'ExportCurrentPage' ? null : max(0, self::toInt($request->get('batchoffset')));
        return Users_ListData_Model::getExportQuery($columns, $listData->getExportIds($offset, self::BATCH_LIMIT));
    }

    /** @var array<string, string>|null */
    private $roleNames = null;

    /** @var array<string, string>|null */
    private $userNames = null;

    /** @var array<string, string>|null */
    private $currencyNames = null;

    /**
     * 役割・上司・通貨は ID でなく名前で出す（インポートが名前で探すため）。上司は重複しないユーザー名で出す
     *
     * @param array<string, mixed> $arr
     * @param mixed $format
     * @return array<string, mixed>
     */
    public function sanitizeValues($arr, $format)
    {
        $values = parent::sanitizeValues($arr, $format);
        if (isset($values['roleid'])) {
            $values['roleid'] = $this->getRoleNames()[self::str($values['roleid'])] ?? '';
        }
        if (isset($values['reports_to_id'])) {
            $values['reports_to_id'] = $this->getUserNames()[self::str($values['reports_to_id'])] ?? '';
        }
        if (isset($values['currency_id'])) {
            $values['currency_id'] = $this->getCurrencyNames()[self::str($values['currency_id'])] ?? '';
        }
        return $values;
    }

    /**
     * インポートと同じく既定の言語で訳す
     *
     * @return array<string, string>
     */
    private function getRoleNames(): array
    {
        if ($this->roleNames === null) {
            global $default_language;
            $this->roleNames = [];
            foreach (Settings_Roles_Record_Model::getAll() as $role) {
                $name = Vtiger_Language_Handler::getTranslatedString($role->getName(), 'Settings:Roles', $default_language);
                $this->roleNames[self::str($role->getId())] = decode_html(self::str($name));
            }
        }
        return $this->roleNames;
    }

    /**
     * @return array<string, string>
     */
    private function getUserNames(): array
    {
        if ($this->userNames === null) {
            $this->userNames = [];
            $db = PearDatabase::getInstance();
            $result = $db->pquery('SELECT id, user_name FROM vtiger_users', []);
            while ($row = $db->fetchByAssoc($result, -1, false)) {
                $this->userNames[self::str($row['id'])] = self::str($row['user_name']);
            }
        }
        return $this->userNames;
    }

    /**
     * Settings_Currency_Record_Model::getAll() は有効な通貨だけのため使わない
     *
     * @return array<string, string>
     */
    private function getCurrencyNames(): array
    {
        if ($this->currencyNames === null) {
            $this->currencyNames = [];
            $db = PearDatabase::getInstance();
            $result = $db->pquery('SELECT id, currency_name FROM vtiger_currency_info', []);
            while ($row = $db->fetchByAssoc($result, -1, false)) {
                $this->currencyNames[self::str($row['id'])] = self::str($row['currency_name']);
            }
        }
        return $this->currencyNames;
    }

    /**
     * @param mixed $value
     */
    private static function str($value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param mixed $value
     * @return array<mixed>
     */
    private function decodeJson($value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * selected_ids は JSON 配列かカンマ区切り
     *
     * @return list<int>
     */
    private function getSelectedUserIds(Vtiger_Request $request): array
    {
        $raw = $request->getRaw('selected_ids');
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : explode(',', $raw);
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = self::toInt($value);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * @param mixed $value
     */
    private static function toInt($value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @return void
     */
    public function validateRequest(Vtiger_Request $request)
    {
        $request->validateReadAccess();
    }
}
