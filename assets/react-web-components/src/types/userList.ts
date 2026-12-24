/** サーバー側: modules/Users/apis/UserList.php・modules/Users/models/ListData.php */

export type UserStatus = "Active" | "Inactive";

/** Users_ListData_Model::TYPE_* */
export type UserFieldType =
  "text" | "email" | "phone" | "textarea" | "picklist" | "checkbox" | "image";

/** Users_ListData_Model::SEARCH_*。text は「,」で OR、number の「,」は範囲（100, / ,500） */
type UserSearchType =
  | "text"
  | "picklist"
  | "multipicklist"
  | "checkbox"
  | "number"
  | "date"
  | "time"
  | "reference";

export interface UserFieldOption {
  value: string;
  label: string;
}

export interface UserFieldDef {
  name: string;
  label: string;
  /** ブロックのキー（例: LBL_USERLOGIN_ROLE） */
  block: string;
  type: UserFieldType;
  mandatory: boolean;
  /** 空にできるか（選択リストは編集画面に空の選択肢がある項目だけ） */
  allow_empty: boolean;
  mass_editable: boolean;
  sortable: boolean;
  searchable: boolean;
  search_type: UserSearchType;
  options: UserFieldOption[];
}

export interface PicklistChip {
  label: string;
  /** 色の無い値は空 */
  color: string;
  /** black / white（CRM の getTextColor） */
  text_color: string;
}

export interface UserFieldBlock {
  key: string;
  label: string;
}

type SortOrder = "ASC" | "DESC";

/** 配列の先頭ほど優先 */
export interface SortCondition {
  field: string;
  order: SortOrder;
}

/** 項目名 => 値。picklist は MULTI_VALUE_SEPARATOR でつなぐ、date は「開始,終了」 */
export type UserSearch = Record<string, string>;

export interface UserListQuery {
  status: UserStatus;
  search: UserSearch;
  sort: SortCondition[];
  page: number;
}

export interface UserListRecord {
  id: number;
  user_name: string;
  last_name: string;
  first_name: string;
  status: UserStatus;
  roleid: string;
  image_url: string;
  /** 項目名 => 表示用の文字列 */
  values: Record<string, string>;
  /** 項目名 => 選択肢。色の付いた値がある項目だけ */
  colors?: Record<string, PicklistChip[]>;
  /** 一覧の応答だけに入る */
  can_change_username?: boolean;
}

export interface UserDetailRecord extends UserListRecord {
  last_login: string;
}

interface UserOption {
  id: number;
  name: string;
}

/** mode=info */
export interface UserListInfo {
  current_user_id: number;
  owner_user_id: number;
  page_limit: number;
  mass_edit_limit?: number;
  fields: UserFieldDef[];
  blocks: UserFieldBlock[];
  /** 削除時の担当の変更先 */
  transfer_users: UserOption[];
  labels: Record<string, string>;
  /** 未保存なら null */
  prefs?: UserListPrefs | null;
  /** 権限が無ければ null */
  create_url?: string | null;
  /** 権限が無ければ null */
  import_url?: string | null;
}

/** mode=list */
export interface UserListResult {
  records: UserListRecord[];
  total: number;
}

/** mode=ids */
export interface UserIdsResult {
  ids: number[];
  total: number;
  truncated: boolean;
}

/** mode=neighbors */
export interface UserNeighborsResult {
  position: number | null;
  previous: number | null;
  next: number | null;
}

export interface UserBulkItem {
  id: number;
  reason: string;
  /** 見つからないユーザーは空 */
  name: string;
}

export interface UserBulkResult {
  done: number[];
  skipped: UserBulkItem[];
  /** 保存したが一部の項目を変えなかったユーザー（自分の管理者権限など） */
  notes?: UserBulkItem[];
}

/** 管理者ごとに DB に保存（mode=save_prefs） */
export interface UserListPrefs {
  /** 「姓」は含めない */
  columns: string[];
  /** px */
  widths: Record<string, number>;
}

/** ログイン切れ・権限エラーなどは { success: false, error } で返ることがある */
export interface UserListApiResponse<T> {
  success?: boolean;
  result?: T;
  error?: { message?: string; code?: string };
}

/** ExportAllData は検索欄の条件を使わず、今の「有効 / 無効」の全員 */
export type UserExportMode =
  "ExportSelectedRecords" | "ExportCurrentPage" | "ExportAllData";
