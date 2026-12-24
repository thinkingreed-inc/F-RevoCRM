import type { UserBulkResult, UserFieldDef } from "@/types/userList";
import { formatLabel } from "./listState";

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

/** チェックした項目だけの送る値を作り、必須・メールの形を確かめる */
export function buildMassEditValues(
  fields: UserFieldDef[],
  included: Set<string>,
  inputs: Record<string, string>,
  t: (key: string) => string,
): { values: Record<string, string> } | { error: string } {
  const chosen = fields.filter((f) => included.has(f.name));
  if (!chosen.length) return { error: t("LBL_USERS_MASS_EDIT_NO_FIELD") };

  const values: Record<string, string> = {};
  const missing: string[] = [];
  for (const f of chosen) {
    const raw = inputs[f.name] ?? (f.type === "checkbox" ? "0" : "");
    // 選択リストは trim しない（桁区切りの「空白」は値が " "）
    const value =
      f.type === "checkbox"
        ? raw === "1"
          ? "1"
          : "0"
        : f.type === "picklist"
          ? raw
          : raw.trim();
    if ((f.mandatory || !f.allow_empty) && value === "") {
      missing.push(f.label);
      continue;
    }
    if (f.type === "email" && value !== "" && !EMAIL_PATTERN.test(value)) {
      return {
        error: formatLabel(t("LBL_USERS_INVALID_VALUE"), { field: f.label }),
      };
    }
    values[f.name] = value;
  }
  if (missing.length) {
    return {
      error: formatLabel(t("LBL_USERS_REQUIRED"), {
        fields: missing.join(t("LBL_USERS_LIST_SEPARATOR")),
      }),
    };
  }
  return { values };
}

/** 「1 人の 2 項目、1 人の 1 項目を更新しました」のように、変えた項目数ごとに数える */
export function massEditDoneText(
  result: UserBulkResult,
  fieldCount: number,
  t: (key: string) => string,
): string {
  const kept = new Map<number, number>();
  for (const n of result.notes ?? []) {
    kept.set(n.id, (kept.get(n.id) ?? 0) + 1);
  }
  const byFields = new Map<number, number>();
  for (const id of result.done) {
    const changed = fieldCount - (kept.get(id) ?? 0);
    byFields.set(changed, (byFields.get(changed) ?? 0) + 1);
  }
  const groups: [number, number][] = byFields.size
    ? [...byFields].sort((a, b) => b[0] - a[0])
    : [[fieldCount, 0]];
  const items = groups.map(([fields, count]) =>
    formatLabel(t("LBL_USERS_MASS_EDIT_ITEM"), { count, fields }),
  );
  return formatLabel(t("LBL_USERS_MASS_EDIT_DONE"), {
    items: items.join(t("LBL_USERS_LIST_SEPARATOR")),
  });
}
