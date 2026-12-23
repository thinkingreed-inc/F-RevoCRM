/**
 * SearchRecords API（modules/Vtiger/apis/SearchRecords.php）の
 * include_fields=1 で返る検索可能フィールドの型
 */
export interface SearchableField {
  name: string;
  label: string;
  type: string;
  uitype: string;
  mandatory: boolean;
  /** レコード名を構成する項目か（顧客企業名、顧客担当者の姓・名など） */
  isNameField?: boolean;
  picklistValues?: Array<{ value: string; label: string }>;
  ownerOptions?: {
    users: Array<{ value: string; label: string }>;
    groups: Array<{ value: string; label: string }>;
  };
}
