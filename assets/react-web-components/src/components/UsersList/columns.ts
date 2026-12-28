import type { UserFieldDef } from "@/types/userList";

/** 常に表示し、左に固定する列 */
export const FIXED_COLUMN = "last_name";

export const DEFAULT_COLUMNS = [
  "first_name",
  "email1",
  "roleid",
  "user_name",
  "is_admin",
  "phone_work",
  "email2",
];

export const MIN_COLUMN_WIDTH = 70;

/** 左端の操作列の幅。狭いと検索ボタンが縮む */
export const ACTION_COLUMN_WIDTH = 130;

const DEFAULT_WIDTHS: Record<string, number> = {
  last_name: 170,
  first_name: 130,
  user_name: 150,
  email1: 230,
  email2: 210,
  secondaryemail: 200,
  is_admin: 140,
  roleid: 130,
  lead_view: 170,
  currency_id: 120,
  currency_decimal_separator: 80,
  currency_symbol_placement: 90,
  title: 100,
  department: 200,
  reports_to_id: 150,
  language: 100,
  address_country: 90,
  address_postalcode: 110,
  address_state: 110,
  address_city: 120,
  address_street: 200,
};

/** 列の合計が見えている幅より狭いとき、残りを伸ばせる列に元の幅の比で配る */
export function fitColumnWidths(
  columns: UserFieldDef[],
  widthOf: (field: UserFieldDef) => number,
  canGrow: (field: UserFieldDef) => boolean,
  available: number,
): Map<string, number> {
  const widths = new Map(columns.map((c) => [c.name, widthOf(c)]));
  const growing = columns.filter(canGrow);
  const total = columns.reduce((sum, c) => sum + widthOf(c), 0);
  const extra = Math.floor(available - total);
  if (extra <= 0 || growing.length === 0) return widths;
  const base = growing.reduce((sum, c) => sum + widthOf(c), 0);
  let given = 0;
  growing.forEach((c, i) => {
    const add =
      i === growing.length - 1
        ? extra - given
        : Math.floor((extra * widthOf(c)) / base);
    given += add;
    widths.set(c.name, widthOf(c) + add);
  });
  return widths;
}

export function defaultWidth(field: UserFieldDef): number {
  const width = DEFAULT_WIDTHS[field.name];
  if (width) return width;
  switch (field.type) {
    case "textarea":
      return 200;
    case "email":
      return 210;
    case "phone":
      return 140;
    case "checkbox":
      return 130;
    default:
      return Math.min(200, Math.max(110, field.label.length * 14 + 40));
  }
}
