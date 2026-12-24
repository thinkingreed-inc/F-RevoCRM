<?php

/**
 * ユーザー一覧の JSON API（管理者のみ。読み取り以外の mode は POST と CSRF トークンが必須）
 */
class Users_UserList_Api extends Vtiger_Api_Controller
{
    public const MODULE = 'Users';

    /** これ以外（未知の mode を含む）は書き込みとして CSRF トークンを確かめる */
    public const READ_MODES = ['info', 'list', 'ids', 'neighbors', 'detail'];

    /** 削除できないユーザー（インストール時の管理者） */
    public const OWNER_USER_ID = 1;

    private const LABEL_KEYS = [
        'LBL_ACTIVE_USERS', 'LBL_INACTIVE_USERS', 'LBL_EDIT', 'LBL_DELETE', 'LBL_MORE', 'LBL_EXPORT', 'LBL_SEARCH',
        'LBL_CLEAR', 'LBL_SAVE', 'LBL_CANCEL', 'LBL_YES', 'LBL_NO', 'LBL_QUICK_VIEW',
        'LBL_DETAILS', 'LBL_VIEW_DETAILS', 'LBL_CHANGE_USERNAME', 'LBL_CHANGE_PASSWORD', 'LBL_RESTORE_USER', 'LBL_CONFIG_COLUMNS',
        'LBL_SELECTED_FIELDS', 'LBL_AVAILABLE_FIELDS', 'LBL_SEARCH_FIELDS', 'LBL_UPDATE_LIST', 'LBL_DRAG', 'LBL_REMOVE',
        'LBL_MASS_EDITING', 'LBL_SELECT_OPTION', 'LBL_DELETE_USER', 'LBL_TRANSFER_RECORDS_TO_USER',
        'LBL_DELETE_USER_PERMANENTLY', 'LBL_DELETE_USER_PERMANENTLY_INFO', 'LBL_CLICK_HERE_TO_MANAGE_LIST_COLUMNS',
        'LBL_CREATE', 'LBL_OR', 'LBL_IMPORT', 'LBL_SELECT_ALL', 'LBL_DESELECT_ALL_RECORDS',
        'LBL_EXPORT_RECORDS', 'LBL_EXPORT_DATA', 'LBL_EXPORT_SELECTED_RECORDS', 'LBL_NO_RECORD_SELECTED',
        'LBL_EXPORT_DATA_IN_CURRENT_PAGE', 'LBL_EXPORT_ALL_DATA',
        'LBL_USERS_NOT_FOUND', 'LBL_USERS_SELECT_PAGE', 'LBL_USERS_SELECT_ROW', 'LBL_USERS_RESET_WIDTHS', 'LBL_USERS_WIDTHS_RESET',
        'LBL_USERS_ALWAYS_SHOWN', 'LBL_USERS_NO_AVAILABLE_FIELDS', 'LBL_USERS_PREVIOUS',
        'LBL_USERS_NEXT', 'LBL_USERS_CLOSE', 'LBL_USERS_STATUS', 'LBL_USERS_STATUS_ACTIVE',
        'LBL_USERS_STATUS_INACTIVE', 'LBL_USERS_LAST_LOGIN', 'LBL_USERS_SORT_HINT', 'LBL_USERS_REMOVE_SORT', 'LBL_USERS_SORT_LIMIT',
        'LBL_USERS_RESIZE', 'LBL_USERS_OTHER_ACTIONS', 'LBL_USERS_DELETE_CONFIRM', 'LBL_USERS_DELETE_PERMANENT_CONFIRM',
        'LBL_USERS_ACTIVATE_MESSAGE', 'LBL_USERS_DONE',
        'LBL_USERS_MASS_EDIT_DONE', 'LBL_USERS_MASS_EDIT_ITEM', 'LBL_USERS_MASS_EDIT_NO_FIELD', 'LBL_USERS_REQUIRED', 'LBL_USERS_FAILED', 'LBL_USERS_NOT_CHANGED',
        'LBL_USERS_LOADING', 'LBL_USERS_PROCESSING', 'LBL_to', 'LBL_OF', 'LBL_PAGE', 'LBL_LISTVIEW_PAGE_JUMP',
        'LBL_LISTVIEW_JUMP_TO',
        'LBL_USERS_INVALID_VALUE',
        'LBL_USERS_LIST_SEPARATOR', 'LBL_USERS_ERR_RESPONSE', 'LBL_USERS_ERR_REQUEST', 'LBL_USERS_ERR_NETWORK',
        'LBL_USERS_MASS_EDIT_LIMIT', 'LBL_USERS_SELECT_ALL_TRUNCATED',
        'LBL_USERS_PREFS_SAVE_FAILED',
        'Users',
    ];

    /** 元の画面が JS で出していた文言（$jsLanguageStrings） */
    private const JS_LABEL_KEYS = ['LBL_RESTORE_CONFIRMATION'];

    public const NAV_LABEL_KEYS = ['LBL_USERS_PREVIOUS', 'LBL_USERS_NEXT'];

    /**
     * テンプレートの属性でも渡す（API が失敗したときにキーのまま出ないように）
     *
     * @param list<string>|null $keys
     * @return array<string, string>
     */
    public static function labels(?array $keys = null): array
    {
        $labels = [];
        foreach ($keys ?? self::LABEL_KEYS as $key) {
            $labels[$key] = self::str(vtranslate($key, self::MODULE));
        }
        if ($keys === null) {
            foreach (self::JS_LABEL_KEYS as $key) {
                $labels[$key] = self::str(Vtiger_Language_Handler::getJSTranslatedString('', $key, self::MODULE));
            }
        }
        return $labels;
    }

    public function loginRequired(): bool
    {
        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function requiresPermission(Vtiger_Request $request): array
    {
        // 管理者かどうかは checkPermission で見る
        return [];
    }

    public function checkPermission(Vtiger_Request $request): bool
    {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        if (empty($currentUser) || !$currentUser->isAdminUser()) {
            throw new ApiForbiddenException(vtranslate('LBL_PERMISSION_DENIED'));
        }
        return true;
    }

    public function validateRequest(Vtiger_Request $request): bool
    {
        if (in_array(self::str($request->get('mode')), self::READ_MODES, true)) {
            return (bool) $request->validateReadAccess();
        }
        return (bool) $request->validateWriteAccess();
    }

    protected function processApi(Vtiger_Request $request): Vtiger_Response
    {
        $mode = self::str($request->get('mode'));
        switch ($mode) {
            case 'info':
                return $this->sendSuccess($this->getInfo());
            case 'list':
                return $this->sendSuccess($this->getList($request));
            case 'ids':
                return $this->sendSuccess($this->getIds($request));
            case 'neighbors':
                return $this->sendSuccess($this->getNeighbors($request));
            case 'detail':
                return $this->sendSuccess($this->getDetail($request));
            case 'delete':
                return $this->sendSuccess($this->delete($request));
            case 'activate':
                return $this->sendSuccess($this->activate($request));
            case 'mass_edit':
                return $this->sendSuccess($this->massEdit($request));
            case 'save_prefs':
                return $this->sendSuccess($this->savePrefs($request));
        }
        throw new ApiException('Invalid mode: ' . $mode, 400);
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function currentUserId(): int
    {
        return self::int(Users_Record_Model::getCurrentUserModel()->getId());
    }

    /**
     * @param array<string, string|int> $values ラベルの {name} を置き換える値
     */
    private function label(string $key, array $values = []): string
    {
        $label = self::str(vtranslate($key, self::MODULE));
        foreach ($values as $name => $value) {
            $label = str_replace('{' . $name . '}', (string) $value, $label);
        }
        return $label;
    }

    private function loadUser(int $id): ?Users_Record_Model
    {
        // getInstanceById は無い ID でも空のユーザーを返し、保存すると名前の無いユーザーができるため先に確かめる
        $db = PearDatabase::getInstance();
        $exists = $db->pquery('SELECT 1 FROM vtiger_users WHERE id = ?', [$id]);
        if (!$exists || $db->num_rows($exists) === 0) {
            return null;
        }
        try {
            $user = Users_Record_Model::getInstanceById($id, self::MODULE);
        } catch (Exception $e) {
            return null;
        }
        return ($user instanceof Users_Record_Model && self::int($user->getId()) === $id) ? $user : null;
    }

    /**
     * @param bool $withOptions ID だけ要るときは false にして選択肢の SQL を省く
     */
    private function getListData(Vtiger_Request $request, bool $withOptions = true): Users_ListData_Model
    {
        return new Users_ListData_Model([
            'status' => $request->get('status'),
            'search' => $this->decodeJson($request->getRaw('search')),
            'sort' => $this->decodeJson($request->getRaw('sort')),
            'page' => $request->get('page'),
            'limit' => $request->get('limit'),
        ], Users_ListData_Model::getFieldDefinitions($withOptions));
    }

    /**
     * @return array<mixed>
     */
    private function decodeJson(mixed $value): array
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
     * @return list<int>
     */
    private function getTargetIds(Vtiger_Request $request): array
    {
        $ids = [];
        foreach ($this->decodeJson($request->getRaw('ids')) as $id) {
            $id = self::int($id);
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (empty($ids)) {
            throw new Exception($this->label('LBL_USERS_NO_SELECTION'));
        }
        return array_values($ids);
    }

    /**
     * 画面は表示したページの人の名前しか知らないため、結果の人に名前を付ける
     *
     * @param list<array{id: int, reason: string}> $items
     * @return list<array{id: int, reason: string, name: string}>
     */
    private function withNames(array $items): array
    {
        if (empty($items)) {
            return [];
        }
        $ids = array_values(array_unique(array_column($items, 'id')));
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            'SELECT id, last_name, first_name, user_name FROM vtiger_users WHERE id IN (' . generateQuestionMarks($ids) . ')',
            $ids
        );
        $names = [];
        while (($row = $db->fetchByAssoc($result)) && is_array($row)) {
            $names[self::int($row['id'])] = Users_ListData_Model::personName(
                $row['last_name'] ?? '',
                $row['first_name'] ?? '',
                $row['user_name'] ?? ''
            );
        }
        return array_map(
            static fn (array $item): array => $item + ['name' => $names[$item['id']] ?? ''],
            $items
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getInfo(): array
    {
        $db = PearDatabase::getInstance();

        // 削除時の担当の変更先
        $transferUsers = [];
        $result = $db->pquery(
            "SELECT id, last_name, first_name, user_name FROM vtiger_users
            WHERE status = 'Active' AND (user_name != 'admin' OR is_owner = 1) ORDER BY last_name, first_name",
            []
        );
        while (($row = $db->fetchByAssoc($result)) && is_array($row)) {
            $name = trim(decode_html(self::str($row['last_name'])) . ' ' . decode_html(self::str($row['first_name'])));
            $transferUsers[] = [
                'id' => self::int($row['id']),
                'name' => $name !== '' ? $name : (string) decode_html(self::str($row['user_name'])),
            ];
        }

        $labels = self::labels();

        // 0 件のときの「作成 or インポート」
        $moduleModel = Users_Module_Model::getInstance(self::MODULE);
        $canCreate = $moduleModel instanceof Users_Module_Model
            && Users_Privileges_Model::isPermitted(self::MODULE, 'CreateView');
        $canImport = $canCreate && Users_Privileges_Model::isPermitted(self::MODULE, 'Import');

        $prefs = Users_ListPrefs_Model::get($this->currentUserId());

        // ページ数の計算がずれないよう、Users_ListData_Model と同じ MAX_LIMIT で抑える
        $pageLimit = self::int($GLOBALS['list_max_entries_per_page'] ?? 0);
        $pageLimit = $pageLimit > 0 ? min(Users_ListData_Model::MAX_LIMIT, $pageLimit) : Users_ListData_Model::DEFAULT_LIMIT;
        return [
            'current_user_id' => $this->currentUserId(),
            'owner_user_id' => self::OWNER_USER_ID,
            'page_limit' => $pageLimit,
            'mass_edit_limit' => Users_ListData_Model::MAX_MASS_EDIT,
            'fields' => array_map(
                static fn (array $row): array => array_diff_key($row, ['uitype' => true, 'colors' => true]),
                array_values(Users_ListData_Model::getFieldDefinitions())
            ),
            'blocks' => Users_ListData_Model::getBlocks(),
            'transfer_users' => $transferUsers,
            'labels' => $labels,
            'prefs' => $prefs === null ? null : Users_ListPrefs_Model::toJson($prefs),
            'create_url' => $canCreate ? self::str($moduleModel->getCreateRecordUrl()) : null,
            'import_url' => $canImport ? self::str($moduleModel->getImportUrl()) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getList(Vtiger_Request $request): array
    {
        $listData = $this->getListData($request);
        $records = $listData->getRecords();
        foreach ($records as &$record) {
            $record['can_change_username'] = (bool) Users_Privileges_Model::isPermittedToChangeUsername($record['id']);
        }
        unset($record);
        return [
            'records' => array_map(static fn (array $row): array => self::withObjectColors($row), $records),
            'total' => $listData->getCount(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getIds(Vtiger_Request $request): array
    {
        $listData = $this->getListData($request, false);
        $ids = $listData->getIds();
        $total = $listData->getCount();
        return [
            'ids' => $ids,
            'total' => $total,
            'truncated' => $total > count($ids),
        ];
    }

    /**
     * @return array{position: int|null, previous: int|null, next: int|null}
     */
    private function getNeighbors(Vtiger_Request $request): array
    {
        $recordId = self::int($request->get('record'));
        $ids = $this->getListData($request, false)->getIds();
        $index = array_search($recordId, $ids, true);
        if ($index === false) {
            return ['position' => null, 'previous' => null, 'next' => null];
        }
        return [
            'position' => $index + 1,
            'previous' => $ids[$index - 1] ?? null,
            'next' => $ids[$index + 1] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getDetail(Vtiger_Request $request): array
    {
        $record = Users_ListData_Model::getRecord(
            self::int($request->get('record')),
            Users_ListData_Model::getFieldDefinitions()
        );
        if ($record === null) {
            throw new Exception(self::str(vtranslate('LBL_RECORD_NOT_FOUND', 'Vtiger')));
        }
        return self::withObjectColors($record);
    }

    /**
     * colors を必ず {} にする（空や連番キーの配列は json_encode で [] になるため）
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function withObjectColors(array $row): array
    {
        if (isset($row['colors']) && is_array($row['colors'])) {
            $row['colors'] = (object) $row['colors'];
        }
        return $row;
    }

    /**
     * 有効なユーザーは無効にし（permanent=1 なら完全に削除）、無効なユーザーは完全に削除する
     *
     * @return array{done: list<int>, skipped: list<array{id: int, reason: string, name: string}>}
     */
    private function delete(Vtiger_Request $request): array
    {
        require_once 'include/Webservices/Custom/DeleteUser.php';

        $ids = $this->getTargetIds($request);
        $currentUser = Users_Record_Model::getCurrentUserModel();
        $currentUserId = $this->currentUserId();
        $transferUserId = self::int($request->get('transfer_user_id'));
        $permanent = self::str($request->get('permanent')) === '1';

        $transferUser = $transferUserId > 0 ? $this->loadUser($transferUserId) : null;
        if ($transferUser === null || self::str($transferUser->get('status')) !== 'Active'
            || in_array($transferUserId, $ids, true)) {
            throw new Exception($this->label('LBL_USERS_INVALID_TRANSFER'));
        }

        $done = [];
        $skipped = [];
        foreach ($ids as $id) {
            if ($id === $currentUserId) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_SELF')];
                continue;
            }
            if ($id === self::OWNER_USER_ID) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_OWNER')];
                continue;
            }
            $user = $this->loadUser($id);
            if ($user === null) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_MISSING')];
                continue;
            }
            try {
                if (self::str($user->get('status')) === 'Active') {
                    vtws_deleteUser(
                        vtws_getWebserviceEntityId(self::MODULE, $id),
                        vtws_getWebserviceEntityId(self::MODULE, $transferUserId),
                        $currentUser
                    );
                    if ($permanent) {
                        Users_Record_Model::deleteUserPermanently($id, $transferUserId);
                    }
                } else {
                    Users_Record_Model::deleteUserPermanently($id, $transferUserId);
                }
                $done[] = $id;
            } catch (Exception $e) {
                $skipped[] = ['id' => $id, 'reason' => $e->getMessage()];
            }
        }
        return ['done' => $done, 'skipped' => $this->withNames($skipped)];
    }

    /**
     * @return array{done: list<int>, skipped: list<array{id: int, reason: string, name: string}>}
     */
    private function activate(Vtiger_Request $request): array
    {
        $ids = $this->getTargetIds($request);
        // 一括編集と同じく 1 人ずつ権限ファイルを作り直すため時間がかかる
        set_time_limit(self::int($GLOBALS['php_max_execution_time'] ?? 0));
        $db = PearDatabase::getInstance();
        $done = [];
        $skipped = [];
        foreach ($ids as $id) {
            $user = $this->loadUser($id);
            if ($user === null) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_MISSING')];
                continue;
            }
            if (self::str($user->get('status')) === 'Active') {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_ALREADY')];
                continue;
            }
            try {
                $user->set('status', 'Active');
                $user->set('id', $id);
                $user->set('mode', 'edit');
                $user->save();
                $db->pquery('UPDATE vtiger_users SET deleted = ? WHERE id = ?', [0, $id]);
                $done[] = $id;
            } catch (Exception $e) {
                $skipped[] = ['id' => $id, 'reason' => $e->getMessage()];
            }
        }
        return ['done' => $done, 'skipped' => $this->withNames($skipped)];
    }

    /**
     * 自分の is_admin と、上司に選んだ本人の上司は変えない（編集画面でもできないため）。
     * 小数点と桁区切りが同じになる人は保存しない（金額の表示と入力が壊れるため）。
     *
     * @return array{done: list<int>, skipped: list<array{id: int, reason: string, name: string}>, notes: list<array{id: int, reason: string, name: string}>}
     */
    private function massEdit(Vtiger_Request $request): array
    {
        $ids = $this->getTargetIds($request);
        if (count($ids) > Users_ListData_Model::MAX_MASS_EDIT) {
            throw new Exception($this->label('LBL_USERS_MASS_EDIT_LIMIT', ['max' => Users_ListData_Model::MAX_MASS_EDIT]));
        }
        // 1 人ずつ権限ファイルを作り直すため時間がかかる
        set_time_limit(self::int($GLOBALS['php_max_execution_time'] ?? 0));
        $values = $this->getMassEditValues($this->decodeJson($request->getRaw('values')));
        $currentUserId = $this->currentUserId();

        $done = [];
        $skipped = [];
        // 保存したが一部の項目を変えなかったユーザー
        $notes = [];
        foreach ($ids as $id) {
            $userValues = $values;
            $kept = [];
            if ($id === $currentUserId && array_key_exists('is_admin', $userValues)) {
                unset($userValues['is_admin']);
                $kept[] = $this->label('LBL_USERS_SELF_ADMIN');
            }
            if (array_key_exists('reports_to_id', $userValues) && $userValues['reports_to_id'] === (string) $id) {
                unset($userValues['reports_to_id']);
                $kept[] = $this->label('LBL_USERS_SELF_MANAGER');
            }
            if (empty($userValues)) {
                foreach ($kept as $reason) {
                    $skipped[] = ['id' => $id, 'reason' => $reason];
                }
                continue;
            }
            $user = $this->loadUser($id);
            if ($user === null) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_MISSING')];
                continue;
            }
            if ($this->hasSameSeparators($user, $userValues)) {
                $skipped[] = ['id' => $id, 'reason' => $this->label('LBL_USERS_SAME_SEPARATOR')];
                continue;
            }
            try {
                foreach ($userValues as $field => $value) {
                    $user->set($field, $value);
                }
                $user->set('id', $id);
                $user->set('mode', 'edit');
                $user->save();
                $done[] = $id;
                foreach ($kept as $reason) {
                    $notes[] = ['id' => $id, 'reason' => $reason];
                }
            } catch (Exception $e) {
                $skipped[] = ['id' => $id, 'reason' => $e->getMessage()];
            }
        }
        return ['done' => $done, 'skipped' => $this->withNames($skipped), 'notes' => $this->withNames($notes)];
    }

    /**
     * @return array{columns: list<string>, widths: object}
     */
    private function savePrefs(Vtiger_Request $request): array
    {
        return Users_ListPrefs_Model::toJson(
            Users_ListPrefs_Model::save($this->currentUserId(), $this->decodeJson($request->getRaw('prefs')))
        );
    }

    /**
     * @param array<string, string> $values
     */
    private function hasSameSeparators(Users_Record_Model $user, array $values): bool
    {
        $decimalKey = 'currency_decimal_separator';
        $groupingKey = 'currency_grouping_separator';
        if (!array_key_exists($decimalKey, $values) && !array_key_exists($groupingKey, $values)) {
            return false;
        }
        $decimal = $values[$decimalKey] ?? decode_html(self::str($user->get($decimalKey)));
        $grouping = $values[$groupingKey] ?? decode_html(self::str($user->get($groupingKey)));
        return $decimal !== '' && $decimal === $grouping;
    }

    /**
     * @param array<mixed> $input 項目名 => 値
     * @return array<string, string>
     */
    private function getMassEditValues(array $input): array
    {
        $fields = Users_ListData_Model::getFieldDefinitions();
        $values = [];
        $missing = [];
        foreach ($input as $name => $value) {
            if (!is_string($name) || !isset($fields[$name]) || !$fields[$name]['mass_editable']
                || !($value === null || is_scalar($value))) {
                $label = isset($fields[$name]) ? $fields[$name]['label'] : self::str($name);
                throw new Exception($this->label('LBL_USERS_INVALID_VALUE', ['field' => $label]));
            }
            $def = $fields[$name];
            // 選択リストは trim しない（区切り記号の「空白」は ' ' が正しい値）
            $value = $def['type'] === Users_ListData_Model::TYPE_PICKLIST ? self::str($value) : trim(self::str($value));
            $invalid = new Exception($this->label('LBL_USERS_INVALID_VALUE', ['field' => $def['label']]));

            if (($def['mandatory'] || !$def['allow_empty']) && $value === '') {
                $missing[] = $def['label'];
                continue;
            }
            if ($def['type'] === Users_ListData_Model::TYPE_CHECKBOX) {
                $on = $value === '1';
                $value = $name === 'is_admin' ? ($on ? 'on' : 'off') : ($on ? '1' : '0');
            } elseif ($def['type'] === Users_ListData_Model::TYPE_PICKLIST) {
                $allowed = array_column($def['options'], 'value');
                if ($value !== '' && !in_array($value, $allowed, true)) {
                    throw $invalid;
                }
            } elseif ($def['type'] === Users_ListData_Model::TYPE_EMAIL) {
                if ($value !== '' && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
                    throw $invalid;
                }
            }
            if ($name === 'signature') {
                // Users_Save_Action と同じ
                $value = purifyHtmlEventAttributes(decode_html(vtlib_purify(decode_html($value))), true);
            } elseif ($value !== '' && !in_array($def['type'], [Users_ListData_Model::TYPE_CHECKBOX, Users_ListData_Model::TYPE_PICKLIST], true)) {
                // JSON は $request->get() の vtlib_purify を通らないため
                $value = vtlib_purify($value);
            }
            $values[$name] = self::str($value);
        }
        if (!empty($missing)) {
            throw new Exception($this->label('LBL_USERS_REQUIRED', [
                'fields' => implode($this->label('LBL_USERS_LIST_SEPARATOR'), $missing),
            ]));
        }
        if (empty($values)) {
            throw new Exception($this->label('LBL_USERS_MASS_EDIT_NO_FIELD'));
        }
        $decimal = $values['currency_decimal_separator'] ?? null;
        if ($decimal !== null && $decimal !== '' && $decimal === ($values['currency_grouping_separator'] ?? null)) {
            throw new Exception($this->label('LBL_USERS_SAME_SEPARATOR'));
        }
        return $values;
    }
}
