import type { SearchableField } from "../types/recordSearch";

/** 検索画面の列にするフィールドタイプ（salutation は顧客担当者・リードの「名」） */
const DISPLAY_FIELD_TYPES = [
  "string",
  "salutation",
  "text",
  "email",
  "phone",
  "picklist",
  "owner",
];

/** 検索画面に出す列の上限 */
export const MAX_DISPLAY_FIELDS = 6;

/**
 * 参照項目の検索画面に出す列を選ぶ。
 * レコード名の項目を先頭に置き、残りは API の並び（項目の並び順）のまま続ける。
 * 列は上限で切るため、レコード名の項目が並び順の後ろにあっても列から漏れないようにする。
 */
export function selectDisplayFields(
  fieldList: SearchableField[],
  max: number = MAX_DISPLAY_FIELDS,
): SearchableField[] {
  const candidates = fieldList.filter((f) =>
    DISPLAY_FIELD_TYPES.includes(f.type),
  );
  const nameFields = candidates.filter((f) => f.isNameField);
  const otherFields = candidates.filter((f) => !f.isNameField);
  return [...nameFields, ...otherFields].slice(0, max);
}
