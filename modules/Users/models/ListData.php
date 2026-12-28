<?php

require_once __DIR__ . '/../helpers/Kana.php';

/**
 * ユーザー一覧のデータ取得。画面から届く項目名は、項目の定義にあるかを確かめてから SQL に使う。
 *
 * @phpstan-type FieldOption array{value: string, label: string}
 * @phpstan-type FieldDef array{
 *     name: string, label: string, block: string, uitype: int, type: string, mandatory: bool, allow_empty: bool,
 *     mass_editable: bool, sortable: bool, searchable: bool, search_type: string,
 *     options: list<FieldOption>, colors: array<string, string>
 * }
 * @phpstan-type PicklistChip array{label: string, color: string, text_color: string}
 * @phpstan-type UserRow array{
 *     id: int, user_name: string, last_name: string, first_name: string, status: string, roleid: string,
 *     image_url: string, values: array<string, string>,
 *     colors: array<string, list<PicklistChip>>
 * }
 */
class Users_ListData_Model
{
    public const STATUS_ACTIVE = 'Active';
    public const STATUS_INACTIVE = 'Inactive';

    public const MAX_LIMIT = 100;

    public const DEFAULT_LIMIT = 20;

    /** 全選択・前後移動で返す ID の上限 */
    public const MAX_IDS = 5000;

    /** 1 人ずつ保存し権限ファイルを作り直すため、PHP の実行時間の上限（30 秒）に収まる人数にする */
    public const MAX_MASS_EDIT = 100;

    /** API を直接呼ばれたときのため、画面と同じ上限をここでも掛ける */
    public const MAX_SORT_CONDITIONS = 5;

    /** 自前で一括編集できる uitype（これ以外は形式の確認をしないので一括編集させない） */
    public const MASS_EDIT_UITYPES = [1, 2, 11, 13, 17, 19, 21, 104, 15, 16, 32, 98, 101, 115, 117, 56, 156];

    /** @var array<string, Vtiger_Field_Model> */
    private static array $fieldModels = [];

    public const TYPE_TEXT = 'text';
    public const TYPE_EMAIL = 'email';
    public const TYPE_PHONE = 'phone';
    public const TYPE_TEXTAREA = 'textarea';
    public const TYPE_PICKLIST = 'picklist';
    public const TYPE_CHECKBOX = 'checkbox';
    public const TYPE_IMAGE = 'image';

    /** 検索の種類。「,」は文字・時刻・関連では「または」、数値では範囲、日付では期間 */
    public const SEARCH_TEXT = 'text';
    public const SEARCH_PICKLIST = 'picklist';
    public const SEARCH_MULTIPICKLIST = 'multipicklist';
    public const SEARCH_CHECKBOX = 'checkbox';
    public const SEARCH_NUMBER = 'number';
    public const SEARCH_DATE = 'date';
    public const SEARCH_TIME = 'time';
    public const SEARCH_REFERENCE = 'reference';

    /** 「,」は選択肢の値に含まれうるため、選択肢の値に使えない複数選択の区切りでつなぐ */
    public const MULTI_VALUE_SEPARATOR = '|##|';

    /** @var array<string, list<string>> 関連の項目名 => 相手のモジュール */
    private static array $referenceModules = [];

    /** フリガナを辞書と同じ五十音順で並べる（general_ci では濁点・長音でずれる） */
    public const KANA_COLLATION = 'utf8mb4_ja_0900_as_cs';

    /** null はまだ調べていない */
    private static ?bool $hasKanaCollation = null;

    /** 編集画面（partials/EditViewContents.tpl）でも出さない項目 */
    private const HIDDEN_FIELDS = ['theme', 'rowheight'];

    /** 編集画面（partials/EditViewContents.tpl）でも出さないブロック */
    private const HIDDEN_BLOCKS = ['LBL_CALENDAR_SETTINGS'];

    public static function isHiddenFromList(string $blockLabel, string $fieldName): bool
    {
        return in_array($blockLabel, self::HIDDEN_BLOCKS, true) || in_array($fieldName, self::HIDDEN_FIELDS, true);
    }

    /** 項目設定に関わらず一括編集させない（ユーザー名は一意、パスワード・状態は専用の操作、写真はファイル） */
    public const NEVER_MASS_EDITABLE = [
        'user_name', 'user_password', 'confirm_password', 'status', 'imagename',
    ];

    private const COLOR_UITYPES = [15, 16, 33];

    /** @var array<string, FieldDef> */
    private array $fields;
    private string $status = self::STATUS_ACTIVE;
    /** @var array<string, string> */
    private array $search = [];
    /** @var list<array{field: string, order: string}> */
    private array $sort = [];
    private int $page = 1;
    private int $limit = self::DEFAULT_LIMIT;
    /** @var list<int>|null null なら絞らない */
    private ?array $ids = null;

    /**
     * @param array<string, mixed> $params status / search / sort / page / limit / ids
     * @param array<string, FieldDef> $fields
     */
    public function __construct(array $params, array $fields)
    {
        $this->fields = $fields;

        $status = isset($params['status']) && is_string($params['status']) ? $params['status'] : '';
        if (in_array($status, [self::STATUS_ACTIVE, self::STATUS_INACTIVE], true)) {
            $this->status = $status;
        }

        if (isset($params['search']) && is_array($params['search'])) {
            foreach ($params['search'] as $field => $value) {
                if (!is_string($field) || !isset($fields[$field]) || !$fields[$field]['searchable'] || !is_scalar($value)) {
                    continue;
                }
                // 選択リストは trim しない（桁区切りの ' ' のように空白そのものが値のことがある）
                $value = self::isSelectSearch($fields[$field]) ? (string) $value : trim((string) $value);
                if (in_array($field, Users_Kana_Helper::FIELDS, true)) {
                    // 保存時と同じく全角カタカナに揃える
                    $value = Users_Kana_Helper::toKatakana($value);
                }
                if ($value !== '') {
                    $this->search[$field] = $value;
                }
            }
        }

        if (isset($params['sort']) && is_array($params['sort'])) {
            foreach ($params['sort'] as $cond) {
                if (count($this->sort) >= self::MAX_SORT_CONDITIONS) {
                    break;
                }
                if (!is_array($cond) || !isset($cond['field']) || !is_string($cond['field'])) {
                    continue;
                }
                $field = $cond['field'];
                if (!isset($fields[$field]) || !$fields[$field]['sortable']) {
                    continue;
                }
                foreach ($this->sort as $existing) {
                    if ($existing['field'] === $field) {
                        continue 2;
                    }
                }
                $order = isset($cond['order']) && is_string($cond['order']) && strtoupper($cond['order']) === 'DESC'
                    ? 'DESC' : 'ASC';
                $this->sort[] = ['field' => $field, 'order' => $order];
            }
        }

        $this->page = max(1, self::toInt($params['page'] ?? 1));
        $limit = self::toInt($params['limit'] ?? 0);
        $this->limit = $limit > 0 ? min(self::MAX_LIMIT, $limit) : self::DEFAULT_LIMIT;

        if (isset($params['ids']) && is_array($params['ids'])) {
            $ids = [];
            foreach ($params['ids'] as $id) {
                $id = self::toInt($id);
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
            $this->ids = array_values($ids);
        }
    }

    private static function toInt(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /** @param FieldDef $def */
    private static function isSelectSearch(array $def): bool
    {
        return in_array($def['search_type'], [self::SEARCH_PICKLIST, self::SEARCH_MULTIPICKLIST], true);
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /** @var array<string, FieldDef>|null */
    private static ?array $fieldCache = null;

    /** @var array<string, FieldDef>|null options は空 */
    private static ?array $lightFieldCache = null;

    /** @var list<array{key: string, label: string}> */
    private static array $blockCache = [];

    /**
     * 「ユーザーの追加」画面と同じ項目・並び
     *
     * @param bool $withOptions 選択肢は項目ごとに SQL が要るため、使わないときは false で軽くする
     * @return array<string, FieldDef>
     */
    public static function getFieldDefinitions(bool $withOptions = true): array
    {
        if (self::$fieldCache !== null) {
            return self::$fieldCache;
        }
        if (!$withOptions && self::$lightFieldCache !== null) {
            return self::$lightFieldCache;
        }
        $recordModel = Vtiger_Record_Model::getCleanInstance('Users');
        $structure = Vtiger_RecordStructure_Model::getInstanceFromRecordModel(
            $recordModel,
            Vtiger_RecordStructure_Model::RECORD_STRUCTURE_MODE_EDIT
        )->getStructure();

        $fields = [];
        $blocks = [];
        foreach ($structure as $blockLabel => $fieldModels) {
            $blockLabel = self::str($blockLabel);
            if (in_array($blockLabel, self::HIDDEN_BLOCKS, true) || !is_array($fieldModels)) {
                continue;
            }
            foreach ($fieldModels as $fieldModel) {
                if (!$fieldModel instanceof Vtiger_Field_Model) {
                    continue;
                }
                $def = self::buildFieldDefinition($fieldModel, $blockLabel, $withOptions);
                if ($def === null) {
                    continue;
                }
                $fields[$def['name']] = $def;
                $blocks[$blockLabel] = ['key' => $blockLabel, 'label' => self::str(vtranslate($blockLabel, 'Users'))];
            }
        }
        if ($withOptions) {
            self::$fieldCache = $fields;
        } else {
            self::$lightFieldCache = $fields;
        }
        self::$blockCache = array_values($blocks);
        return $fields;
    }

    /** @return list<array{key: string, label: string}> */
    public static function getBlocks(): array
    {
        self::getFieldDefinitions();
        return self::$blockCache;
    }

    /**
     * @return FieldDef|null
     */
    private static function buildFieldDefinition(Vtiger_Field_Model $fieldModel, string $blockLabel, bool $withOptions = true): ?array
    {
        $name = self::str($fieldModel->getName());
        $uitype = self::toInt($fieldModel->get('uitype'));
        // SQL の列名に使うため限定する
        if (!preg_match('/^[a-z0-9_]+$/', $name) || $uitype === 99 || in_array($name, self::HIDDEN_FIELDS, true)) {
            return null;
        }
        $type = self::typeOf($uitype);
        self::$fieldModels[$name] = $fieldModel;
        $typeOfData = explode('~', self::str($fieldModel->get('typeofdata')));
        return [
            'name' => $name,
            'label' => self::str(vtranslate(self::str($fieldModel->get('label')), 'Users')),
            'block' => $blockLabel,
            'uitype' => $uitype,
            'type' => $type,
            'mandatory' => ($typeOfData[1] ?? '') === 'M',
            // 選択リストは編集画面と同じく、空の選択肢がある項目だけ空にできる（上司は外せる）
            'allow_empty' => $type !== self::TYPE_PICKLIST || $uitype === 101
                || $fieldModel->isEmptyPicklistOptionAllowed() === true,
            'mass_editable' => $fieldModel->isMassEditable() && in_array($uitype, self::MASS_EDIT_UITYPES, true)
                && !in_array($name, self::NEVER_MASS_EDITABLE, true),
            'sortable' => $type !== self::TYPE_IMAGE,
            'searchable' => $type !== self::TYPE_IMAGE,
            'search_type' => self::searchTypeOf($fieldModel, $name, $type, $uitype),
            'options' => $withOptions ? self::getOptions($fieldModel, $type) : [],
            'colors' => $withOptions ? self::getColors($name, $uitype) : [],
        ];
    }

    private static function typeOf(int $uitype): string
    {
        if (in_array($uitype, [15, 16, 32, 98, 101, 115, 117], true)) {
            return self::TYPE_PICKLIST;
        }
        if (in_array($uitype, [56, 156], true)) {
            return self::TYPE_CHECKBOX;
        }
        if (in_array($uitype, [19, 21], true)) {
            return self::TYPE_TEXTAREA;
        }
        if ($uitype === 105) {
            return self::TYPE_IMAGE;
        }
        if (in_array($uitype, [13, 104], true)) {
            return self::TYPE_EMAIL;
        }
        if ($uitype === 11) {
            return self::TYPE_PHONE;
        }
        return self::TYPE_TEXT;
    }

    private static function searchTypeOf(Vtiger_Field_Model $fieldModel, string $name, string $type, int $uitype): string
    {
        if ($type === self::TYPE_PICKLIST) {
            return self::SEARCH_PICKLIST;
        }
        if ($type === self::TYPE_CHECKBOX) {
            return self::SEARCH_CHECKBOX;
        }
        if ($uitype === 106 || in_array($uitype, self::MASS_EDIT_UITYPES, true)) {
            return self::SEARCH_TEXT;
        }
        switch (self::str($fieldModel->getFieldDataType())) {
            case 'date':
            case 'datetime':
                return self::SEARCH_DATE;
            case 'time':
                return self::SEARCH_TIME;
            case 'integer':
            case 'double':
            case 'currency':
            case 'percentage':
                return self::SEARCH_NUMBER;
            case 'multipicklist':
                return self::SEARCH_MULTIPICKLIST;
            case 'boolean':
                return self::SEARCH_CHECKBOX;
            case 'reference':
                $modules = $fieldModel->getReferenceList();
                self::$referenceModules[$name] = array_values(array_filter(
                    array_map(static fn (mixed $m): string => self::str($m), is_array($modules) ? $modules : []),
                    static fn (string $m): bool => preg_match('/^[A-Za-z0-9_]+$/', $m) === 1
                ));
                return self::SEARCH_REFERENCE;
        }
        return self::SEARCH_TEXT;
    }

    /** @return list<FieldOption> */
    private static function getOptions(Vtiger_Field_Model $fieldModel, string $type): array
    {
        if ($type === self::TYPE_CHECKBOX) {
            return [
                ['value' => '1', 'label' => self::str(vtranslate('LBL_YES', 'Vtiger'))],
                ['value' => '0', 'label' => self::str(vtranslate('LBL_NO', 'Vtiger'))],
            ];
        }
        $uitype = self::toInt($fieldModel->get('uitype'));
        // 複数選択も検索欄用に選択肢を返す
        if ($type !== self::TYPE_PICKLIST && $uitype !== 33) {
            return [];
        }
        $db = PearDatabase::getInstance();
        $pairs = [];
        if ($uitype === 98) {
            $result = $db->pquery("SELECT roleid, rolename FROM vtiger_role WHERE roleid != 'H1' ORDER BY depth, rolename", []);
            foreach (self::fetchRows($result) as $row) {
                $pairs[self::str($row['roleid'] ?? '')] = self::str($row['rolename'] ?? '');
            }
        } elseif ($uitype === 101) {
            $result = $db->pquery(
                "SELECT id, last_name, first_name, user_name FROM vtiger_users
                WHERE status = 'Active' AND (user_name != 'admin' OR is_owner = 1) ORDER BY last_name, first_name",
                []
            );
            foreach (self::fetchRows($result) as $row) {
                $pairs[self::str($row['id'] ?? '')] = self::personName($row['last_name'] ?? '', $row['first_name'] ?? '', $row['user_name'] ?? '');
            }
        } elseif ($uitype === 117) {
            $list = $fieldModel->getCurrencyList();
            $pairs = is_array($list) ? $list : [];
        } else {
            $list = $fieldModel->getPicklistValues();
            $pairs = is_array($list) ? $list : [];
        }
        $options = [];
        foreach ($pairs as $value => $label) {
            $label = (string) decode_html(self::str($label));
            if (trim($label) === '') {
                // 桁区切りの「空白」（値は ' '）。編集画面と同じく「Space」と出す
                $label = self::str(vtranslate('Space', 'Users'));
            }
            $options[] = [
                'value' => (string) decode_html((string) $value),
                'label' => $label,
            ];
        }
        return $options;
    }

    /**
     * 標準の選択リストは色の列が無いため、色が付くのは項目設定で足したものだけ
     *
     * @return array<string, string> 値 => 色
     */
    private static function getColors(string $name, int $uitype): array
    {
        if (!in_array($uitype, self::COLOR_UITYPES, true) || !Vtiger_Utils::CheckTable('vtiger_' . $name)) {
            return [];
        }
        try {
            $map = Settings_Picklist_Module_Model::getPicklistColorMap($name, true);
        } catch (Throwable $e) {
            return [];
        }
        $colors = [];
        foreach (is_array($map) ? $map : [] as $value => $color) {
            $color = self::str($color);
            // 画面の style にそのまま入れるため #RRGGBB だけ通す
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1) {
                $colors[(string) $value] = $color;
            }
        }
        return $colors;
    }

    /**
     * 複数選択の札の文字は表示用の「A, B」を分けたもの。値に「, 」を含み数が合わないときは値を使う
     *
     * @param FieldDef $def
     * @return list<PicklistChip>
     */
    private static function colorChips(array $def, string $raw, string $display): array
    {
        if (empty($def['colors']) || $raw === '') {
            return [];
        }
        $isMulti = $def['uitype'] === 33;
        $values = array_values(array_filter(
            $isMulti ? array_map('trim', explode('|##|', $raw)) : [$raw],
            static fn (string $v): bool => $v !== ''
        ));
        $displayParts = $isMulti ? explode(', ', $display) : [];
        $chips = [];
        $hasColor = false;
        foreach ($values as $i => $value) {
            $color = $def['colors'][$value] ?? '';
            $hasColor = $hasColor || $color !== '';
            if ($isMulti) {
                $label = count($displayParts) === count($values) ? $displayParts[$i] : $value;
            } else {
                $label = self::optionLabel($def, $value) ?: $value;
            }
            $chips[] = [
                'label' => $label,
                'color' => $color,
                'text_color' => $color === '' ? '' : self::textColorOf($color),
            ];
        }
        return $hasColor ? $chips : [];
    }

    /** Settings_Picklist_Module_Model::getTextColor と同じ式 */
    public static function textColorOf(string $hexColor): string
    {
        $hex = ltrim($hexColor, '#');
        $r = (int) hexdec(substr($hex, 0, 2));
        $g = (int) hexdec(substr($hex, 2, 2));
        $b = (int) hexdec(substr($hex, 4, 2));
        $yiq = (($r * 299) + ($g * 587) + ($b * 114)) / 1000;
        return $yiq >= 128 ? 'black' : 'white';
    }

    public static function personName(mixed $last, mixed $first, mixed $userName = ''): string
    {
        $name = trim(decode_html(self::str($last)) . ' ' . decode_html(self::str($first)));
        return $name !== '' ? $name : (string) decode_html(self::str($userName));
    }

    /** 項目名は定義にあるものだけが渡ってくる */
    private static function columnOf(string $field): string
    {
        return $field === 'roleid' ? 'ur.roleid' : 'u.' . $field;
    }

    /**
     * 姓・名は文字コード順。五十音順はフリガナの列で並べる
     *
     * @return list<string>
     */
    private function sortColumnsOf(string $field): array
    {
        switch ($field) {
            case 'roleid':
                return ['r.rolename'];
            case 'reports_to_id':
                return ['boss.last_name', 'boss.first_name'];
            case 'currency_id':
                return ['ci.currency_name'];
        }
        $column = self::columnOf($field);
        if (in_array($field, Users_Kana_Helper::FIELDS, true)) {
            return [self::kanaOrder(self::emptyAsNull($column))];
        }
        $type = $this->fields[$field]['type'] ?? self::TYPE_TEXT;
        $isText = in_array($type, [self::TYPE_TEXT, self::TYPE_EMAIL, self::TYPE_PHONE, self::TYPE_TEXTAREA], true);
        return [$isText ? self::emptyAsNull($column) : $column];
    }

    /** KANA_COLLATION が無い DB（MariaDB・MySQL 5.7 など）では列の照合順序のまま */
    private static function kanaOrder(string $expression): string
    {
        if (!self::hasKanaCollation()) {
            return $expression;
        }
        return "CONVERT($expression USING utf8mb4) COLLATE " . self::KANA_COLLATION;
    }

    private static function hasKanaCollation(): bool
    {
        if (self::$hasKanaCollation === null) {
            $db = PearDatabase::getInstance();
            $result = $db->pquery(
                'SELECT 1 FROM information_schema.COLLATIONS WHERE COLLATION_NAME = ?',
                [self::KANA_COLLATION]
            );
            self::$hasKanaCollation = $result !== false && $db->num_rows($result) > 0;
        }
        return self::$hasKanaCollation;
    }

    /** 空欄の NULL と '' が別々に並ばないよう NULL にそろえる（保存しただけで並びが変わるのを防ぐ） */
    private static function emptyAsNull(string $column): string
    {
        return "NULLIF($column, '')";
    }

    /** @return array{0: string, 1: list<string>} */
    private function getFromWhere(): array
    {
        $params = [$this->status];
        $sql = ' ' . self::FROM . " WHERE (u.user_name != 'admin' OR u.is_owner = 1) AND u.status = ?";

        foreach ($this->search as $field => $value) {
            $condition = $this->searchCondition($field, $this->fields[$field], $value);
            if ($condition === null) {
                continue;
            }
            $sql .= ' AND ' . $condition[0];
            array_push($params, ...$condition[1]);
        }
        if ($this->ids !== null) {
            if (empty($this->ids)) {
                $sql .= ' AND ' . self::NO_MATCH;
            } else {
                $sql .= ' AND u.id IN (' . self::placeholders(count($this->ids)) . ')';
                array_push($params, ...array_map('strval', $this->ids));
            }
        }
        return [$sql, $params];
    }

    /** 日付・数値などの形が正しくないときは 0 件にする */
    private const NO_MATCH = '1 = 0';

    /**
     * @param FieldDef $def
     * @return array{0: string, 1: list<string>}|null
     */
    private function searchCondition(string $field, array $def, string $value): ?array
    {
        $column = self::columnOf($field);
        switch ($def['search_type']) {
            case self::SEARCH_CHECKBOX:
                // is_admin だけ on / off で保存。「いいえ」は空・NULL も含める（isAdminUser() も on だけを見る）
                $stored = $field === 'is_admin' ? 'on' : '1';
                return $value === '1'
                    ? [$column . ' = ?', [$stored]]
                    : ['(' . $column . ' IS NULL OR ' . $column . ' != ?)', [$stored]];
            case self::SEARCH_PICKLIST:
                $values = self::splitSelected($value);
                if (empty($values)) {
                    return null;
                }
                return [$column . ' IN (' . self::placeholders(count($values)) . ')', $values];
            case self::SEARCH_MULTIPICKLIST:
                // 「A |##| B」の前後にも区切りを付けて、値ごとに丸ごと一致させる
                return self::orConditions(self::splitSelected($value), static fn (string $v): array => [
                    "CONCAT(' |##| ', " . $column . ", ' |##| ') LIKE ?",
                    ['% |##| ' . self::escapeLike($v) . ' |##| %'],
                ]);
            case self::SEARCH_NUMBER:
                return self::numberCondition($column, $def, $value);
            case self::SEARCH_DATE:
                return self::dateCondition($column, $value);
            case self::SEARCH_TIME:
                return self::orConditions(self::splitComma($value), static function (string $v) use ($column): array {
                    $time = self::toDbTime($v);
                    return $time === null ? [self::NO_MATCH, []] : ["TIME_FORMAT($column, '%H:%i') = ?", [$time]];
                });
            case self::SEARCH_REFERENCE:
                return self::orConditions(
                    self::splitComma($value),
                    fn (string $v): array => $this->referenceCondition($field, $column, $v)
                );
        }
        return self::orConditions(self::splitComma($value), static fn (string $v): array => [
            $column . ' LIKE ?',
            ['%' . self::escapeLike($v) . '%'],
        ]);
    }

    /**
     * @param list<string> $values
     * @param callable(string): array{0: string, 1: list<string>} $build
     * @return array{0: string, 1: list<string>}|null
     */
    private static function orConditions(array $values, callable $build): ?array
    {
        if (empty($values)) {
            return null;
        }
        $parts = [];
        $params = [];
        foreach ($values as $value) {
            [$sql, $valueParams] = $build($value);
            $parts[] = $sql;
            array_push($params, ...$valueParams);
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    /** @return list<string> */
    private static function splitComma(string $value): array
    {
        return array_values(array_filter(
            array_map('trim', explode(',', $value)),
            static fn (string $v): bool => $v !== ''
        ));
    }

    /**
     * trim しない（' ' そのものが選択肢の値のことがある）
     *
     * @return list<string>
     */
    private static function splitSelected(string $value): array
    {
        return array_values(array_unique(array_filter(
            explode(self::MULTI_VALUE_SEPARATOR, $value),
            static fn (string $v): bool => $v !== ''
        )));
    }

    private static function placeholders(int $count): string
    {
        return implode(', ', array_fill(0, $count, '?'));
    }

    /**
     * 範囲の両端は AND でつなぐ（OR だと 100,500 で全件になる）
     *
     * @param FieldDef $def
     * @return array{0: string, 1: list<string>}|null
     */
    private static function numberCondition(string $column, array $def, string $value): ?array
    {
        if (!str_contains($value, ',')) {
            $number = self::toDbNumber($value, $def['uitype']);
            return $number === null ? [self::NO_MATCH, []] : [$column . ' = ?', [$number]];
        }
        [$from, $to] = array_map('trim', explode(',', $value, 2));
        $parts = [];
        $params = [];
        foreach ([[$from, '>='], [$to, '<=']] as [$bound, $operator]) {
            if ($bound === '') {
                continue;
            }
            $number = self::toDbNumber($bound, $def['uitype']);
            if ($number === null) {
                return [self::NO_MATCH, []];
            }
            $parts[] = $column . ' ' . $operator . ' ?';
            $params[] = $number;
        }
        return empty($parts) ? null : ['(' . implode(' AND ', $parts) . ')', $params];
    }

    public static function toDbNumber(string $value, int $uitype): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (in_array($uitype, [71, 72], true) && class_exists('CurrencyField', false)) {
            try {
                // @phpstan-ignore argument.type
                $value = self::str(CurrencyField::convertToDBFormat($value, null, $uitype === 72));
            } catch (Throwable $e) {
                return null;
            }
        }
        return is_numeric($value) ? (string) $value : null;
    }

    /** @return array{0: string, 1: list<string>} */
    private static function dateCondition(string $column, string $value): array
    {
        $parts = array_map('trim', explode(',', $value));
        $from = self::toDbDate($parts[0]);
        $to = self::toDbDate($parts[1] ?? $parts[0]);
        if ($from === null || $to === null) {
            return [self::NO_MATCH, []];
        }
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        return ["DATE($column) BETWEEN ? AND ?", [$from, $to]];
    }

    public static function toDbDate(string $value): ?string
    {
        $value = trim($value);
        // 日付の形でないものを渡すと DateTimeField が警告を出す
        if (preg_match('#^\d{1,4}[-./]\d{1,2}[-./]\d{1,4}$#', $value) !== 1) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1 && class_exists('DateTimeField', false)) {
            try {
                $value = self::str(DateTimeField::convertToDBFormat($value));
            } catch (Throwable $e) {
                return null;
            }
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }
        return $value;
    }

    public static function toDbTime(string $value): ?string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?\s*([AaPp][Mm])?$/', trim($value), $m) !== 1) {
            return null;
        }
        $hour = (int) $m[1];
        $minute = (int) $m[2];
        $ampm = strtoupper($m[3] ?? '');
        if ($ampm !== '') {
            if ($hour < 1 || $hour > 12) {
                return null;
            }
            $hour = ($hour % 12) + ($ampm === 'PM' ? 12 : 0);
        }
        if ($hour > 23 || $minute > 59) {
            return null;
        }
        return sprintf('%02d:%02d', $hour, $minute);
    }

    /**
     * 相手の vtiger_crmentity.label、ユーザーなら「姓 名」の部分一致
     *
     * @return array{0: string, 1: list<string>}
     */
    private function referenceCondition(string $field, string $column, string $value): array
    {
        $like = '%' . self::escapeLike($value) . '%';
        $modules = self::$referenceModules[$field] ?? [];
        $recordModules = array_values(array_filter($modules, static fn (string $m): bool => $m !== 'Users'));
        $parts = [];
        $params = [];
        if (!empty($recordModules) || empty($modules)) {
            $setype = empty($recordModules) ? '' : ' AND ce.setype IN (' . self::placeholders(count($recordModules)) . ')';
            $parts[] = $column . ' IN (SELECT ce.crmid FROM vtiger_crmentity ce WHERE ce.deleted = 0' . $setype . ' AND ce.label LIKE ?)';
            array_push($params, ...$recordModules);
            $params[] = $like;
        }
        if (in_array('Users', $modules, true)) {
            $parts[] = $column . " IN (SELECT ru.id FROM vtiger_users ru WHERE CONCAT_WS(' ', ru.last_name, ru.first_name) LIKE ?)";
            $params[] = $like;
        }
        return ['(' . implode(' OR ', $parts) . ')', $params];
    }

    private const FROM = 'FROM vtiger_users u
        LEFT JOIN vtiger_user2role ur ON ur.userid = u.id
        LEFT JOIN vtiger_role r ON r.roleid = ur.roleid
        LEFT JOIN vtiger_users boss ON boss.id = u.reports_to_id
        LEFT JOIN vtiger_currency_info ci ON ci.id = u.currency_id';

    private function getOrderBy(): string
    {
        $parts = [];
        foreach ($this->sort as $cond) {
            foreach ($this->sortColumnsOf($cond['field']) as $column) {
                $parts[] = $column . ' ' . $cond['order'];
            }
        }
        $parts[] = 'u.id ASC';
        return ' ORDER BY ' . implode(', ', $parts);
    }

    /** @param array<string, FieldDef> $fields */
    private static function selectColumns(array $fields): string
    {
        $columns = ['u.id', 'u.user_name', 'u.last_name', 'u.first_name', 'u.status', 'u.is_admin', 'ur.roleid', 'r.rolename',
            'ci.currency_name', 'boss.last_name AS boss_last_name', 'boss.first_name AS boss_first_name',
            'boss.user_name AS boss_user_name'];
        foreach (array_keys($fields) as $field) {
            $column = self::columnOf($field);
            if (!in_array($column, $columns, true)) {
                $columns[] = $column;
            }
        }
        return implode(', ', $columns);
    }

    public static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    public function getCount(): int
    {
        $db = PearDatabase::getInstance();
        [$fromWhere, $params] = $this->getFromWhere();
        $result = $db->pquery('SELECT COUNT(*) AS cnt' . $fromWhere, $params);
        return self::toInt($db->query_result($result, 0, 'cnt'));
    }

    /** @return list<int> */
    public function getIds(): array
    {
        $db = PearDatabase::getInstance();
        [$fromWhere, $params] = $this->getFromWhere();
        return self::fetchIds($db->pquery('SELECT u.id' . $fromWhere . $this->getOrderBy() . ' LIMIT ' . self::MAX_IDS, $params));
    }

    /** @return list<int> */
    private static function fetchIds(mixed $result): array
    {
        return array_map(static fn (array $row): int => self::toInt($row['id'] ?? 0), self::fetchRows($result));
    }

    /** @return list<UserRow> */
    public function getRecords(): array
    {
        $db = PearDatabase::getInstance();
        [$fromWhere, $params] = $this->getFromWhere();
        $offset = ($this->page - 1) * $this->limit;
        $sql = 'SELECT ' . self::selectColumns($this->fields) . $fromWhere . $this->getOrderBy()
            . ' LIMIT ' . $offset . ', ' . $this->limit;
        $rows = self::fetchRows($db->pquery($sql, $params));

        $ids = array_map(fn (array $row): int => self::toInt($row['id'] ?? 0), $rows);
        $images = self::getImageUrls($ids);

        return array_map(fn (array $row): array => self::formatRow($row, $this->fields, $images), $rows);
    }

    /**
     * エクスポートする人の ID を一覧と同じ条件・並びで取る
     *
     * @param int|null $offset null なら今のページだけ
     * @return list<int>
     */
    public function getExportIds(?int $offset = null, int $batchLimit = 10000): array
    {
        [$sql, $params] = $this->getExportIdsQuery($offset, $batchLimit);
        return self::fetchIds(PearDatabase::getInstance()->pquery($sql, $params));
    }

    /** @return array{0: string, 1: list<string>} */
    private function getExportIdsQuery(?int $offset, int $batchLimit): array
    {
        [$fromWhere, $params] = $this->getFromWhere();
        $limit = $offset === null
            ? (($this->page - 1) * $this->limit) . ', ' . $this->limit
            : max(0, $offset) . ', ' . max(1, $batchLimit);
        return ['SELECT u.id' . $fromWhere . $this->getOrderBy() . ' LIMIT ' . $limit, $params];
    }

    /**
     * 標準の ExportData() はパラメータなしで実行するため、条件は ID（整数）だけにする。値は整えず DB の値のまま返す
     *
     * @param array<string, string> $columns 項目名 => vtiger_users の列名
     * @param list<int> $ids この順に並べる
     */
    public static function getExportQuery(array $columns, array $ids): string
    {
        $select = [];
        foreach ($columns as $name => $column) {
            // SQL に入れるため限定する
            if (preg_match('/^[a-z0-9_]+$/', $name) !== 1 || preg_match('/^[a-z0-9_]+$/', $column) !== 1) {
                continue;
            }
            $select[] = ($name === 'roleid' ? 'ur.roleid' : 'u.' . $column) . ' AS ' . $name;
        }
        if (empty($select)) {
            $select[] = 'u.id';
        }
        $sql = 'SELECT ' . implode(', ', $select) . ' ' . self::FROM;
        $idList = implode(', ', array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($idList === '') {
            return $sql . ' WHERE ' . self::NO_MATCH;
        }
        return $sql . ' WHERE u.id IN (' . $idList . ') ORDER BY FIELD(u.id, ' . $idList . ')';
    }

    /**
     * @param array<string, FieldDef> $fields
     * @return array<string, mixed>|null UserRow ＋ last_login
     */
    public static function getRecord(int $userId, array $fields): ?array
    {
        $db = PearDatabase::getInstance();
        $rows = self::fetchRows($db->pquery(
            'SELECT ' . self::selectColumns($fields) . ' ' . self::FROM
                . " WHERE u.id = ? AND (u.user_name != 'admin' OR u.is_owner = 1)",
            [$userId]
        ));
        if (empty($rows)) {
            return null;
        }
        $record = self::formatRow($rows[0], $fields, self::getImageUrls([$userId]));

        $login = $db->pquery(
            "SELECT MAX(login_time) AS last_login FROM vtiger_loginhistory WHERE user_name = ? AND status = 'Signed in'",
            [$record['user_name']]
        );
        $lastLogin = $db->query_result($login, 0, 'last_login');
        $record['last_login'] = is_string($lastLogin) && $lastLogin !== ''
            ? self::str(Vtiger_Util_Helper::convertDateTimeIntoUsersDisplayFormat($lastLogin)) : '';
        return $record;
    }

    /** @return list<array<string, mixed>> */
    private static function fetchRows(mixed $result): array
    {
        $db = PearDatabase::getInstance();
        $rows = [];
        while (($row = $db->fetchByAssoc($result)) && is_array($row)) {
            $assoc = [];
            foreach ($row as $key => $value) {
                $assoc[(string) $key] = $value;
            }
            $rows[] = $assoc;
        }
        return $rows;
    }

    /**
     * HTML エンティティは戻して渡す（エスケープは画面側）
     *
     * @param array<string, mixed> $row
     * @param array<string, FieldDef> $fields
     * @param array<int, string> $images
     * @return UserRow
     */
    public static function formatRow(array $row, array $fields, array $images): array
    {
        $id = self::toInt($row['id'] ?? 0);
        $text = static fn (string $key): string => (string) decode_html(self::str($row[$key] ?? ''));

        $values = [];
        $colors = [];
        foreach ($fields as $name => $def) {
            $values[$name] = self::displayValue($name, $def, $row);
            $rawValue = (string) decode_html(self::str($row[$name] ?? ''));
            $chips = self::colorChips($def, $rawValue, $values[$name]);
            if (!empty($chips)) {
                $colors[$name] = $chips;
            }
        }
        return [
            'id' => $id,
            'user_name' => $text('user_name'),
            'last_name' => $text('last_name'),
            'first_name' => $text('first_name'),
            'status' => ($row['status'] ?? '') === self::STATUS_ACTIVE ? self::STATUS_ACTIVE : self::STATUS_INACTIVE,
            'roleid' => $text('roleid'),
            'image_url' => $images[$id] ?? '',
            'values' => $values,
            'colors' => $colors,
        ];
    }

    /**
     * @param FieldDef $def
     * @param array<string, mixed> $row
     */
    private static function displayValue(string $name, array $def, array $row): string
    {
        $raw = (string) decode_html(self::str($row[$name] ?? ''));
        switch ($name) {
            case 'roleid':
                return (string) decode_html(self::str($row['rolename'] ?? ''));
            case 'reports_to_id':
                return $raw === '' || $raw === '0' ? ''
                    : self::personName($row['boss_last_name'] ?? '', $row['boss_first_name'] ?? '', $row['boss_user_name'] ?? '');
            case 'currency_id':
                return (string) decode_html(self::str($row['currency_name'] ?? ''));
            case 'is_admin':
                return self::optionLabel($def, $raw === 'on' ? '1' : '0');
        }
        switch ($def['type']) {
            case self::TYPE_CHECKBOX:
                return self::optionLabel($def, $raw === '1' ? '1' : '0');
            case self::TYPE_PICKLIST:
                return $raw === '' ? '' : (self::optionLabel($def, $raw) ?: $raw);
            case self::TYPE_TEXTAREA:
                // 署名などは HTML のため、タグを除いて 1 行にする
                $plain = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], ' ', $raw)), ENT_QUOTES, 'UTF-8');
                return trim((string) preg_replace('/\s+/u', ' ', $plain));
            case self::TYPE_IMAGE:
                return '';
        }
        // ユーザー名（106）は文字のまま出す
        $uitype = $def['uitype'];
        if ($raw !== '' && $uitype !== 106 && !in_array($uitype, self::MASS_EDIT_UITYPES, true)) {
            return self::crmDisplayValue($name, $raw);
        }
        return $raw;
    }

    /** MASS_EDIT_UITYPES 以外の項目。CRM の表示用の値から HTML を除く */
    private static function crmDisplayValue(string $name, string $raw): string
    {
        $fieldModel = self::$fieldModels[$name] ?? null;
        if (!$fieldModel instanceof Vtiger_Field_Model) {
            return $raw;
        }
        try {
            $display = self::str($fieldModel->getDisplayValue($raw));
        } catch (Throwable $e) {
            return $raw;
        }
        $plain = html_entity_decode(strip_tags($display), ENT_QUOTES, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    /** @param FieldDef $def */
    private static function optionLabel(array $def, string $value): string
    {
        foreach ($def['options'] as $option) {
            if ($option['value'] === $value) {
                return $option['label'];
            }
        }
        return '';
    }

    /**
     * @param list<int> $userIds
     * @return array<int, string>
     */
    private static function getImageUrls(array $userIds): array
    {
        if (empty($userIds)) {
            return [];
        }
        $siteUrl = $GLOBALS['site_URL'] ?? '';
        $db = PearDatabase::getInstance();
        $rows = self::fetchRows($db->pquery(
            'SELECT rel.smid, a.attachmentsid, a.name FROM vtiger_salesmanattachmentsrel rel
            INNER JOIN vtiger_attachments a ON a.attachmentsid = rel.attachmentsid
            WHERE rel.smid IN (' . generateQuestionMarks($userIds) . ')',
            $userIds
        ));
        $urls = [];
        foreach ($rows as $row) {
            $name = (string) decode_html(self::str($row['name'] ?? ''));
            $url = Vtiger_Functions::getFilePublicURL($row['attachmentsid'] ?? 0, $name);
            if (is_string($url) && $url !== '') {
                $urls[self::toInt($row['smid'] ?? 0)] = (is_string($siteUrl) ? $siteUrl : '') . $url;
            }
        }
        return $urls;
    }
}
