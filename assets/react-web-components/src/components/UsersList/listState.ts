import type {
  SortCondition,
  UserListPrefs,
  UserListQuery,
  UserSearch,
  UserStatus,
} from "@/types/userList";
import { DEFAULT_COLUMNS, FIXED_COLUMN } from "./columns";

/** 一覧の条件（sessionStorage）。項目名は形だけを見る（実在はサーバー側で確かめる） */

/** 同じタブで別の管理者がログインし直したときに引き継がないよう、管理者ごとに分ける */
export function queryStorageKey(userId: number): string {
  return `fr-users-list:query:${userId}`;
}

export const DEFAULT_QUERY: UserListQuery = {
  status: "Active",
  search: {},
  sort: [],
  page: 1,
};

/** Users_ListData_Model::MAX_SORT_CONDITIONS と揃える */
export const MAX_SORT_CONDITIONS = 5;

const STATUSES: UserStatus[] = ["Active", "Inactive"];

function isFieldName(value: unknown): value is string {
  return typeof value === "string" && /^[a-z0-9_]+$/.test(value);
}

/** 壊れた値は既定値にする */
export function parseQuery(raw: string | null): UserListQuery {
  if (!raw) return { ...DEFAULT_QUERY };
  let data: unknown;
  try {
    data = JSON.parse(raw);
  } catch {
    return { ...DEFAULT_QUERY };
  }
  if (!data || typeof data !== "object") return { ...DEFAULT_QUERY };
  const obj = data as Record<string, unknown>;

  const status = STATUSES.includes(obj.status as UserStatus)
    ? (obj.status as UserStatus)
    : DEFAULT_QUERY.status;

  const search: UserSearch = {};
  if (obj.search && typeof obj.search === "object") {
    for (const [key, value] of Object.entries(
      obj.search as Record<string, unknown>,
    )) {
      if (isFieldName(key) && typeof value === "string" && value !== "") {
        search[key] = value;
      }
    }
  }

  const sort: SortCondition[] = [];
  if (Array.isArray(obj.sort)) {
    for (const item of obj.sort as unknown[]) {
      if (!item || typeof item !== "object") continue;
      const cond = item as Record<string, unknown>;
      if (
        sort.length < MAX_SORT_CONDITIONS &&
        isFieldName(cond.field) &&
        !sort.some((s) => s.field === cond.field)
      ) {
        sort.push({
          field: cond.field,
          order: cond.order === "DESC" ? "DESC" : "ASC",
        });
      }
    }
  }

  const page =
    typeof obj.page === "number" && Number.isInteger(obj.page) && obj.page > 0
      ? obj.page
      : 1;

  return { status, search, sort, page };
}

export function loadQuery(userId: number): UserListQuery {
  try {
    return parseQuery(window.sessionStorage.getItem(queryStorageKey(userId)));
  } catch {
    return { ...DEFAULT_QUERY };
  }
}

export function saveQuery(userId: number, query: UserListQuery): void {
  try {
    window.sessionStorage.setItem(
      queryStorageKey(userId),
      JSON.stringify(query),
    );
  } catch {
    // 保存できなくても一覧は使える
  }
}

export function defaultPrefs(): UserListPrefs {
  return { columns: [...DEFAULT_COLUMNS], widths: {} };
}

/** 壊れた値は既定値にする */
export function normalizePrefs(data: unknown): UserListPrefs {
  const defaults = defaultPrefs();
  if (!data || typeof data !== "object") return defaults;
  const obj = data as Record<string, unknown>;

  const columns = Array.isArray(obj.columns)
    ? (obj.columns as unknown[]).filter(
        (c, i, all): c is string =>
          isFieldName(c) && c !== FIXED_COLUMN && all.indexOf(c) === i,
      )
    : defaults.columns;

  const widths: Record<string, number> = {};
  if (obj.widths && typeof obj.widths === "object") {
    for (const [key, value] of Object.entries(
      obj.widths as Record<string, unknown>,
    )) {
      if (isFieldName(key) && typeof value === "number" && value > 0) {
        widths[key] = value;
      }
    }
  }
  return { columns, widths };
}

/** 項目設定で非表示にしている列は、列を保存し直しても元の位置に残す（再表示したときに戻すため） */
export function keepHiddenColumns(
  next: string[],
  prev: string[],
  isShown: (name: string) => boolean,
): string[] {
  const result = [...next];
  prev.forEach((name, i) => {
    if (isShown(name) || result.includes(name)) return;
    const before = prev
      .slice(0, i)
      .reverse()
      .find((n) => result.includes(n));
    result.splice(before ? result.indexOf(before) + 1 : 0, 0, name);
  });
  return result;
}

/** 無い列は末尾に足し、ある列は順位はそのまま向きを変える */
export function toggleSort(
  sort: SortCondition[],
  field: string,
  order?: SortCondition["order"],
): SortCondition[] {
  const index = sort.findIndex((s) => s.field === field);
  if (index === -1) {
    if (isSortLimitReached(sort, field)) return sort;
    return [...sort, { field, order: order ?? "ASC" }];
  }
  return sort.map((s, i) =>
    i === index
      ? { ...s, order: order ?? (s.order === "ASC" ? "DESC" : "ASC") }
      : s,
  );
}

/** ▲▼ の上半分なら昇順、下半分なら降順（高さが取れなければ 14px） */
export function sortOrderFromIconClick(
  clientY: number,
  iconTop: number,
  iconHeight: number,
): SortCondition["order"] {
  const height = iconHeight || 14;
  return clientY - iconTop > height / 2 ? "DESC" : "ASC";
}

/** 既にある列は向きを変えるだけなので上限に掛からない */
export function isSortLimitReached(
  sort: SortCondition[],
  field: string,
): boolean {
  return (
    !sort.some((s) => s.field === field) && sort.length >= MAX_SORT_CONDITIONS
  );
}

export function removeSort(
  sort: SortCondition[],
  field: string,
): SortCondition[] {
  return sort.filter((s) => s.field !== field);
}

/** 選択肢の検索値の区切り（「,」は値に含まれうる。サーバー側と揃える） */
export const MULTI_VALUE_SEPARATOR = "|##|";

export function splitSelected(value: string): string[] {
  return value.split(MULTI_VALUE_SEPARATOR).filter((v) => v !== "");
}

export function joinSelected(values: string[]): string {
  return values.filter((v) => v !== "").join(MULTI_VALUE_SEPARATOR);
}

/** 空の値と並びの違いは無視する */
export function sameSearch(
  a: UserSearch,
  b: UserSearch,
  keepSpaces?: ReadonlySet<string>,
): boolean {
  const x = cleanSearch(a, keepSpaces);
  const y = cleanSearch(b, keepSpaces);
  const keys = Object.keys(x);
  return (
    keys.length === Object.keys(y).length && keys.every((k) => x[k] === y[k])
  );
}

/** 空の値を除き前後の空白を取る。keepSpaces の項目は取らない（' ' が選択肢の値のことがある） */
export function cleanSearch(
  search: UserSearch,
  keepSpaces?: ReadonlySet<string>,
): UserSearch {
  const result: UserSearch = {};
  for (const [key, value] of Object.entries(search)) {
    const cleaned = keepSpaces?.has(key) ? (value ?? "") : (value ?? "").trim();
    if (isFieldName(key) && cleaned !== "") result[key] = cleaned;
  }
  return result;
}

/** ラベルの {name} を置き換える */
export function formatLabel(
  label: string,
  values: Record<string, string | number>,
): string {
  return label.replace(/\{(\w+)\}/g, (match, key: string) =>
    key in values ? String(values[key]) : match,
  );
}
