import type { UserListRecord } from "@/types/userList";

export function cellText(record: UserListRecord, field: string): string {
  return record.values[field] ?? "";
}

/** 姓・名とも無ければユーザー名 */
export function fullName(
  record: Pick<UserListRecord, "last_name" | "first_name" | "user_name">,
): string {
  return `${record.last_name} ${record.first_name}`.trim() || record.user_name;
}
