<?php
/*+**********************************************************************************
 * SearchRecords API - 参照フィールド用レコード検索
 * WebComponents QuickCreate用
 *
 * パラメータ:
 *   - module: 検索対象モジュール名（必須）
 *   - search: 簡易検索キーワード（オプション）
 *   - search_fields: フィールド条件検索（JSON形式、オプション）
 *     例: {"accountname":"テスト","industry":"IT"}
 *   - include_fields: trueの場合、検索可能フィールド情報を含める
 *   - limit: 取得件数（デフォルト20）
 ************************************************************************************/

class Vtiger_SearchRecords_Api extends Vtiger_Api_Controller {

    function loginRequired() {
        return true;
    }

    function requiresPermission(Vtiger_Request $request) {
        return array(
            array('module_parameter' => 'module', 'action' => 'DetailView', 'record_parameter' => null)
        );
    }

    function checkPermission(Vtiger_Request $request) {
        parent::checkPermission($request);
        return true;
    }

    /**
     * レコード検索処理
     */
    protected function processApi(Vtiger_Request $request) {
        try {
            $moduleName = $request->get('module');
            $mode = $request->get('mode', '');

            if (empty($moduleName)) {
                throw new Exception('Module name is required');
            }

            // モジュール名のバリデーション（英数字とアンダースコアのみ許可）
            if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $moduleName)) {
                throw new Exception('Invalid module name format');
            }

            // getPageCountモード: 総件数のみ返す
            if ($mode === 'getPageCount') {
                return $this->getPageCountResponse($request, $moduleName);
            }

            $searchValue = $request->get('search', '');
            $includeFields = $request->get('include_fields', '');
            $includeFields = ($includeFields === '1' || $includeFields === 'true' || $includeFields === true);
            $limit = (int)$request->get('limit', 20);

            // limit範囲チェック（1〜100）
            if ($limit < 1) {
                $limit = 1;
            } elseif ($limit > 100) {
                $limit = 100;
            }

            // ページ番号の取得とオフセット計算
            $page = (int)$request->get('page', 1);
            if ($page < 1) {
                $page = 1;
            }
            $offset = ($page - 1) * $limit;

            // モジュールモデルの取得
            $moduleModel = Vtiger_Module_Model::getInstance($moduleName);
            if (empty($moduleModel)) {
                throw new Exception("Module '$moduleName' not found");
            }

            $records = array();
            $searchFields = array();

            // 表示用フィールド情報を先に取得
            $displayFields = array();
            if ($includeFields) {
                $displayFields = $this->getSearchableFields($moduleModel);
            }

            // フィールド条件検索
            $searchFieldsParam = $request->get('search_fields', '');
            if (!empty($searchFieldsParam)) {
                // 配列として渡された場合はそのまま使用、文字列ならJSONデコード
                if (is_array($searchFieldsParam)) {
                    $searchFields = $searchFieldsParam;
                } else {
                    $searchFields = json_decode($searchFieldsParam, true);
                }
                if (is_array($searchFields) && !empty($searchFields)) {
                    $searchResult = $this->searchByFields($moduleName, $searchFields, $limit, $displayFields, $offset);
                    $records = $searchResult['records'];
                    $hasNextPage = $searchResult['hasNextPage'];
                }
            }
            // 簡易キーワード検索
            else if (!empty($searchValue)) {
                $matchingRecords = Vtiger_Record_Model::getSearchResult($searchValue, $moduleName, $limit);

                if (!empty($matchingRecords[$moduleName])) {
                    foreach ($matchingRecords[$moduleName] as $recordId => $recordModel) {
                        if (is_object($recordModel)) {
                            $record = array(
                                'id' => $recordId,
                                'label' => decode_html($recordModel->get('label')),
                                'module' => $moduleName
                            );
                            // フィールド値を追加
                            if (!empty($displayFields)) {
                                $record['fieldValues'] = $this->getRecordFieldValues($recordId, $moduleName, $displayFields);
                            }
                            $records[] = $record;
                        }
                    }
                }
            }
            // キーワードなしの場合は最近のレコード
            else {
                $recentResult = $this->getRecentRecords($moduleName, $limit, $displayFields, $offset);
                $records = $recentResult['records'];
                $hasNextPage = $recentResult['hasNextPage'];
            }

            // hasPrevPage判定
            $hasPrevPage = ($page > 1);

            $result = array(
                'module' => $moduleName,
                'search' => $searchValue,
                'searchFields' => $searchFields,
                'records' => $records,
                // ページネーション情報
                'page' => $page,
                'limit' => $limit,
                'hasNextPage' => $hasNextPage ?? false,
                'hasPrevPage' => $hasPrevPage,
                'totalRecords' => count($records),  // 取得件数（総件数ではない）
                'timestamp' => date('Y-m-d H:i:s')
            );

            // フィールド情報を含める
            if ($includeFields) {
                $result['fields'] = $this->getSearchableFields($moduleModel);
            }

            return $this->sendSuccess($result);

        } catch (Exception $e) {
            return $this->sendError('Search failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * フィールド条件でレコード検索（QueryGenerator使用）
     * @param string $moduleName
     * @param array $searchFields
     * @param int $limit
     * @param array $displayFields
     * @param int $offset
     * @return array
     */
    private function searchByFields($moduleName, $searchFields, $limit, $displayFields = array(), $offset = 0) {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        $queryGenerator = new EnhancedQueryGenerator($moduleName, $currentUser);

        // 基本フィールドを設定
        $queryGenerator->setFields(array('id'));

        // 検索条件を追加
        $first = true;
        foreach ($searchFields as $fieldName => $fieldValue) {
            if (empty($fieldValue)) continue;

            // フィールドの存在確認
            $fieldModel = Vtiger_Field_Model::getInstance($fieldName, Vtiger_Module_Model::getInstance($moduleName));
            if (!$fieldModel) continue;

            $fieldType = $fieldModel->getFieldDataType();

            // フィールドタイプに応じた検索条件
            if (in_array($fieldType, array('picklist', 'multipicklist', 'owner'))) {
                // 完全一致
                $queryGenerator->addCondition($fieldName, $fieldValue, 'e', $first ? '' : 'AND');
            } else {
                // 部分一致
                $queryGenerator->addCondition($fieldName, $fieldValue, 'c', $first ? '' : 'AND');
            }
            $first = false;
        }

        // モジュールのIDフィールド名を取得
        $focus = CRMEntity::getInstance($moduleName);
        $idColumn = $focus->table_index ?? 'crmid';

        // クエリ実行（limit+1件取得、basetable側で更新日時降順ソート）
        $query = $queryGenerator->getQuery();
        $query .= $this->getOrderByClause($focus, $query);
        $query .= " LIMIT " . (int)$offset . ", " . (int)($limit + 1);

        global $adb;
        $queryResult = $adb->pquery($query, array());

        $records = array();
        $hasNextPage = false;
        $count = 0;

        while ($row = $adb->fetch_array($queryResult)) {
            $count++;
            // limit+1件目は次ページ判定用
            if ($count > $limit) {
                $hasNextPage = true;
                break;
            }

            $recordId = $row['crmid'] ?? $row[$idColumn] ?? $row['id'] ?? null;
            if (!$recordId) continue;

            // 権限チェック
            if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView', $recordId)) {
                continue;
            }

            // ラベル取得（モジュールに応じた方法で）
            $label = $this->getRecordLabelByModule($recordId, $moduleName);

            $record = array(
                'id' => $recordId,
                'label' => $label,
                'module' => $moduleName
            );

            // フィールド値を追加
            if (!empty($displayFields)) {
                $record['fieldValues'] = $this->getRecordFieldValues($recordId, $moduleName, $displayFields);
            }

            $records[] = $record;
        }

        return array(
            'records' => $records,
            'hasNextPage' => $hasNextPage
        );
    }

    /**
     * ソート用 ORDER BY 句を生成
     * basetable に modifiedtime カラムがあれば modifiedtime 降順、なければ主キー降順
     * @param Vtiger_CRMEntity $focus
     * @param string $existingQuery 既存クエリ（既に ORDER BY / UNION を含む場合は注入をスキップ）
     * @return string ORDER BY 句（先頭スペース付き、注入不可時は空文字）
     */
    private function getOrderByClause($focus, $existingQuery = '') {
        global $adb;
        $baseTable = $focus->table_name ?? '';
        $idColumn = $focus->table_index ?? 'crmid';

        // 識別子バリデーション（深層防御：basetable/idColumn は通常モジュールクラスのハードコード値）
        if (!preg_match('/^[A-Za-z0-9_]+$/', $baseTable) || !preg_match('/^[A-Za-z0-9_]+$/', $idColumn)) {
            return '';
        }

        // 既存クエリに ORDER BY / UNION が含まれる場合は注入をスキップ
        // （末尾連結だと UNION 全体に効かず、ORDER BY 重複は構文エラーになるため）
        if (!empty($existingQuery)) {
            if (stripos($existingQuery, ' ORDER BY ') !== false || stripos($existingQuery, ' UNION ') !== false) {
                return '';
            }
        }

        // basetable に modifiedtime カラムがあるか確認（リクエスト内 static cache）
        static $hasModifiedTimeCache = array();
        if (!isset($hasModifiedTimeCache[$baseTable])) {
            $columnResult = $adb->pquery(
                "SHOW COLUMNS FROM " . $baseTable . " LIKE 'modifiedtime'",
                array()
            );
            $hasModifiedTimeCache[$baseTable] = ($columnResult && $adb->num_rows($columnResult) > 0);
        }

        if ($hasModifiedTimeCache[$baseTable]) {
            return " ORDER BY " . $baseTable . ".modifiedtime DESC, " . $baseTable . "." . $idColumn . " DESC";
        }
        return " ORDER BY " . $baseTable . "." . $idColumn . " DESC";
    }

    /**
     * レコードラベルを取得
     */
    private function getRecordLabel($recordId) {
        global $adb;
        $result = $adb->pquery(
            "SELECT label FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0",
            array($recordId)
        );
        if ($adb->num_rows($result) > 0) {
            return decode_html($adb->query_result($result, 0, 'label'));
        }
        return '';
    }

    /**
     * レコードの各フィールド値を取得
     */
    private function getRecordFieldValues($recordId, $moduleName, $displayFields) {
        $fieldValues = array();

        try {
            $recordModel = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
            if (!$recordModel) {
                return $fieldValues;
            }

            foreach ($displayFields as $field) {
                $fieldName = $field['name'];
                $rawValue = $recordModel->get($fieldName);
                $displayValue = '';

                // フィールドタイプに応じた表示値の取得
                $fieldType = $field['type'];

                if ($fieldType === 'owner') {
                    // 担当者フィールド
                    if (!empty($rawValue)) {
                        $displayValue = Vtiger_Util_Helper::getOwnerName($rawValue);
                    }
                } elseif (in_array($fieldType, array('picklist', 'multipicklist'))) {
                    // ピックリスト - ラベルを取得
                    $displayValue = decode_html($rawValue);
                } elseif ($fieldType === 'reference') {
                    // 参照フィールド
                    if (!empty($rawValue)) {
                        $displayValue = $this->getRecordLabel($rawValue);
                    }
                } else {
                    // その他のフィールド
                    $displayValue = decode_html($rawValue);
                }

                $fieldValues[$fieldName] = $displayValue;
            }
        } catch (Exception $e) {
            // エラー時は空配列を返す
        }

        return $fieldValues;
    }

    /**
     * 検索可能なフィールド情報を取得
     * isNameField はレコード名を構成する項目（vtiger_entityname）かどうか。
     * 画面側はこれを先頭に並べ、表示列から漏れないようにする。
     */
    private function getSearchableFields($moduleModel) {
        $fields = array();
        $moduleFields = $moduleModel->getFields();
        $nameFields = $moduleModel->getNameFields();

        // 検索に適したフィールドタイプ
        // salutation は顧客担当者・リードの「名」（uitype 55）。レコード名の一部なので含める
        $searchableTypes = array(
            'string', 'text', 'email', 'phone', 'url', 'salutation',
            'picklist', 'multipicklist',
            'date', 'datetime',
            'integer', 'double', 'currency',
            'owner'
        );

        foreach ($moduleFields as $fieldName => $fieldModel) {
            // 非表示フィールドはスキップ
            if (!$fieldModel->isViewEnabled() || !$fieldModel->isActiveField()) {
                continue;
            }

            $fieldType = $fieldModel->getFieldDataType();

            // 検索可能なタイプのみ
            if (!in_array($fieldType, $searchableTypes)) {
                continue;
            }

            $fieldInfo = array(
                'name' => $fieldName,
                'label' => vtranslate($fieldModel->get('label'), $moduleModel->getName()),
                'type' => $fieldType,
                'uitype' => $fieldModel->get('uitype'),
                'mandatory' => $fieldModel->isMandatory(),
                'isNameField' => in_array($fieldName, $nameFields, true)
            );

            // ピックリストの場合は選択肢を含める
            if (in_array($fieldType, array('picklist', 'multipicklist'))) {
                $picklistValues = $fieldModel->getPicklistValues();
                if ($picklistValues) {
                    $fieldInfo['picklistValues'] = array();
                    foreach ($picklistValues as $value => $label) {
                        $fieldInfo['picklistValues'][] = array(
                            'value' => $value,
                            'label' => $label
                        );
                    }
                }
            }

            // 担当者フィールドの場合
            if ($fieldType === 'owner') {
                $fieldInfo['ownerOptions'] = $this->getOwnerOptions();
            }

            $fields[] = $fieldInfo;
        }

        return $fields;
    }

    /**
     * 担当者オプションを取得
     */
    private function getOwnerOptions() {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        $users = Users_Record_Model::getActiveAdminUsers();
        $groups = Settings_Groups_Record_Model::getAll();

        $options = array(
            'users' => array(),
            'groups' => array()
        );

        foreach ($users as $userId => $userModel) {
            $options['users'][] = array(
                'value' => $userId,
                'label' => $userModel->getName()
            );
        }

        foreach ($groups as $groupId => $groupModel) {
            $options['groups'][] = array(
                'value' => $groupId,
                'label' => $groupModel->getName()
            );
        }

        return $options;
    }

    /**
     * 最近のレコードを取得（EnhancedQueryGenerator使用）
     * 編集画面のPopupと同じ仕組みを使用し、Usersなど特殊モジュールにも対応
     * @param string $moduleName
     * @param int $limit
     * @param array $displayFields
     * @param int $offset
     * @return array
     */
    private function getRecentRecords($moduleName, $limit, $displayFields = array(), $offset = 0) {
        global $adb;

        $records = array();
        $hasNextPage = false;

        // ListView_Modelを使用してクエリを生成（モジュール固有の処理を適用）
        $listViewModel = Vtiger_ListView_Model::getInstanceForPopup($moduleName);

        // モジュールのIDフィールド名を取得
        $focus = CRMEntity::getInstance($moduleName);
        $idColumn = $focus->table_index ?? 'crmid';

        // クエリ取得 + basetable側で更新日時降順ソート
        $query = $listViewModel->getQuery();
        $query .= $this->getOrderByClause($focus, $query);

        // limit+1件取得して次ページ有無を判定
        $query .= " LIMIT " . (int)$offset . ", " . (int)($limit + 1);

        $result = $adb->pquery($query, array());

        $count = 0;
        while ($row = $adb->fetch_array($result)) {
            $count++;
            // limit+1件目は次ページ判定用
            if ($count > $limit) {
                $hasNextPage = true;
                break;
            }

            $recordId = $row['crmid'] ?? $row[$idColumn] ?? $row['id'] ?? null;
            if (!$recordId) continue;

            // 権限チェック
            if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView', $recordId)) {
                continue;
            }

            // ラベル取得
            $label = $this->getRecordLabelByModule($recordId, $moduleName);

            $record = array(
                'id' => $recordId,
                'label' => $label,
                'module' => $moduleName
            );

            // フィールド値を追加
            if (!empty($displayFields)) {
                $record['fieldValues'] = $this->getRecordFieldValues($recordId, $moduleName, $displayFields);
            }

            $records[] = $record;
        }

        return array(
            'records' => $records,
            'hasNextPage' => $hasNextPage
        );
    }

    /**
     * モジュールに応じたレコードラベルを取得
     * Usersモジュールなど vtiger_crmentity に登録されないモジュールにも対応
     * @param int $recordId
     * @param string $moduleName
     * @return string
     */
    private function getRecordLabelByModule($recordId, $moduleName) {
        global $adb;

        // Usersモジュールの場合は vtiger_users から取得
        if ($moduleName === 'Users') {
            $result = $adb->pquery(
                "SELECT CONCAT(COALESCE(first_name, ''), ' ', last_name) as label FROM vtiger_users WHERE id = ?",
                array($recordId)
            );
            if ($adb->num_rows($result) > 0) {
                return trim(decode_html($adb->query_result($result, 0, 'label')));
            }
            return '';
        }

        // 通常モジュールは vtiger_crmentity から取得
        return $this->getRecordLabel($recordId);
    }

    /**
     * 総件数とページ数を返す（getPageCountモード用）
     * EnhancedQueryGeneratorを使用し、モジュール固有の処理を適用
     */
    private function getPageCountResponse(Vtiger_Request $request, $moduleName) {
        global $adb;

        $limit = (int)$request->get('limit', 20);
        if ($limit < 1) $limit = 1;
        if ($limit > 100) $limit = 100;

        $searchFieldsParam = $request->get('search_fields', '');
        $searchFields = array();
        if (!empty($searchFieldsParam)) {
            if (is_array($searchFieldsParam)) {
                $searchFields = $searchFieldsParam;
            } else {
                $searchFields = json_decode($searchFieldsParam, true);
            }
        }

        $totalRecords = 0;

        if (!empty($searchFields) && is_array($searchFields)) {
            // フィールド条件検索の件数
            $totalRecords = $this->getSearchByFieldsCount($moduleName, $searchFields);
        } else {
            // ListView_Modelを使用して件数取得（モジュール固有の処理を適用）
            $listViewModel = Vtiger_ListView_Model::getInstanceForPopup($moduleName);
            $totalRecords = $listViewModel->getListViewCount();
        }

        $totalPages = ceil($totalRecords / $limit);
        if ($totalPages < 1) $totalPages = 1;

        return $this->sendSuccess(array(
            'page' => $totalPages,
            'numberOfRecords' => $totalRecords
        ));
    }

    /**
     * フィールド条件検索の総件数を取得
     */
    private function getSearchByFieldsCount($moduleName, $searchFields) {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        $queryGenerator = new EnhancedQueryGenerator($moduleName, $currentUser);
        $queryGenerator->setFields(array('id'));

        $first = true;
        foreach ($searchFields as $fieldName => $fieldValue) {
            if (empty($fieldValue)) continue;

            $fieldModel = Vtiger_Field_Model::getInstance($fieldName, Vtiger_Module_Model::getInstance($moduleName));
            if (!$fieldModel) continue;

            $fieldType = $fieldModel->getFieldDataType();

            if (in_array($fieldType, array('picklist', 'multipicklist', 'owner'))) {
                $queryGenerator->addCondition($fieldName, $fieldValue, 'e', $first ? '' : 'AND');
            } else {
                $queryGenerator->addCondition($fieldName, $fieldValue, 'c', $first ? '' : 'AND');
            }
            $first = false;
        }

        $query = $queryGenerator->getQuery();

        // SELECT部分をCOUNTに置換
        $position = stripos($query, ' FROM ');
        if ($position) {
            $query = "SELECT COUNT(*) as cnt " . substr($query, $position);
        }

        global $adb;
        $result = $adb->pquery($query, array());
        return (int)$adb->query_result($result, 0, 'cnt');
    }
}
