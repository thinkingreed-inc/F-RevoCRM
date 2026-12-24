<?php

/**
 * フリガナを全角カタカナに揃える（ひらがな・半角カナが混ざると種類ごとに分かれて並ぶため）
 */
class Users_Kana_Helper
{
    public const FIELDS = ['last_name_kana', 'first_name_kana'];

    /**
     * 前後の空白（全角も）も取る。先頭に空白があると並べ替えで一番前に出るため
     */
    public static function toKatakana(string $value): string
    {
        $value = (string) preg_replace('/\A[\s\x{3000}]+|[\s\x{3000}]+\z/u', '', $value);
        if ($value === '') {
            return '';
        }
        // mb_convert_kana の C（ひらがな → カタカナ）は「ゔ」「ゕ」「ゖ」を変換しないため、個別に直す
        return strtr(mb_convert_kana($value, 'KVC', 'UTF-8'), ['ゔ' => 'ヴ', 'ゕ' => 'ヵ', 'ゖ' => 'ヶ']);
    }

    /**
     * column_fields は配列のことも TrackableObject（ArrayAccess）のこともある
     *
     * @template T of array<string, mixed>|ArrayAccess<string, mixed>
     * @param T $fields
     * @return T
     */
    public static function normalizeFields(array|ArrayAccess $fields): array|ArrayAccess
    {
        foreach (self::FIELDS as $name) {
            if (isset($fields[$name]) && is_string($fields[$name])) {
                $fields[$name] = self::toKatakana($fields[$name]);
            }
        }
        return $fields;
    }
}
