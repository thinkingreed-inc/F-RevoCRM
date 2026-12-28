<?php

/**
 * ユーザー一覧の列の並び・幅（管理者ごと）。
 * 項目を一時的に非表示にしても戻せるよう、項目の有無は確かめず形だけ整えて残す。
 *
 * @phpstan-type ListPrefs array{columns: list<string>, widths: array<string, int>}
 * @phpstan-type ListPrefsJson array{columns: list<string>, widths: object}
 */
class Users_ListPrefs_Model
{
    public const TABLE = 'vtiger_users_list_prefs';

    public const MAX_COLUMNS = 200;

    /** 下限は画面の MIN_COLUMN_WIDTH と同じ */
    public const MIN_WIDTH = 70;
    public const MAX_WIDTH = 2000;

    /** @return ListPrefs|null */
    public static function get(int $userId): ?array
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT prefs FROM ' . self::TABLE . ' WHERE userid = ?', [$userId]);
        if (!$result || $db->num_rows($result) === 0) {
            return null;
        }
        $raw = $db->query_result($result, 0, 'prefs');
        $data = is_string($raw) ? json_decode(decode_html($raw), true) : null;
        return is_array($data) ? self::sanitize($data) : null;
    }

    /**
     * @param array<mixed> $data
     * @return ListPrefs 整えた値
     */
    public static function save(int $userId, array $data): array
    {
        $prefs = self::sanitize($data);
        $json = json_encode(self::toJson($prefs), JSON_UNESCAPED_UNICODE);
        $now = date('Y-m-d H:i:s');
        $db = PearDatabase::getInstance();
        // VALUES(列) は MySQL 8.0.20 から非推奨、行の別名は MariaDB で使えないため ? で渡す
        $result = $db->pquery(
            'INSERT INTO ' . self::TABLE . ' (userid, prefs, modifiedtime) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE prefs = ?, modifiedtime = ?',
            [$userId, $json, $now, $json, $now]
        );
        if ($result === false) {
            throw new RuntimeException('Failed to save the user list preferences');
        }
        return $prefs;
    }

    /**
     * 幅が空でも [] でなく {} になるようオブジェクトにする
     *
     * @param ListPrefs $prefs
     * @return ListPrefsJson
     */
    public static function toJson(array $prefs): array
    {
        return ['columns' => $prefs['columns'], 'widths' => (object) $prefs['widths']];
    }

    public static function delete(int $userId): void
    {
        PearDatabase::getInstance()->pquery('DELETE FROM ' . self::TABLE . ' WHERE userid = ?', [$userId]);
    }

    /**
     * @param array<mixed> $data
     * @return ListPrefs
     */
    public static function sanitize(array $data): array
    {
        $columns = [];
        if (isset($data['columns']) && is_array($data['columns'])) {
            foreach ($data['columns'] as $name) {
                if (is_string($name) && self::isFieldName($name) && !in_array($name, $columns, true)) {
                    $columns[] = $name;
                }
                if (count($columns) >= self::MAX_COLUMNS) {
                    break;
                }
            }
        }
        $widths = [];
        if (isset($data['widths']) && is_array($data['widths'])) {
            foreach ($data['widths'] as $name => $width) {
                if (!is_string($name) || !self::isFieldName($name) || !is_numeric($width)) {
                    continue;
                }
                $widths[$name] = max(self::MIN_WIDTH, min(self::MAX_WIDTH, (int) round((float) $width)));
                if (count($widths) >= self::MAX_COLUMNS) {
                    break;
                }
            }
        }
        return ['columns' => $columns, 'widths' => $widths];
    }

    private static function isFieldName(string $name): bool
    {
        return preg_match('/^[a-z0-9_]+$/', $name) === 1;
    }
}
