import type {
  UserBulkResult,
  UserDetailRecord,
  UserExportMode,
  UserIdsResult,
  UserListApiResponse,
  UserListInfo,
  UserListPrefs,
  UserListQuery,
  UserListResult,
  UserNeighborsResult,
} from "@/types/userList";

/** UserList API。書き込み系が POST + CSRF 必須なので、全部そうして送る。LBL_ で始まるエラーのメッセージは画面側で訳す */

function getCsrfToken(): { name: string; value: string } | null {
  const w = window as { csrfMagicName?: string; csrfMagicToken?: string };
  if (w.csrfMagicName && w.csrfMagicToken) {
    return { name: w.csrfMagicName, value: w.csrfMagicToken };
  }
  return null;
}

async function callApi<T>(
  mode: string,
  params: Record<string, string> = {},
): Promise<T> {
  const body = new URLSearchParams();
  const csrf = getCsrfToken();
  if (csrf) body.append(csrf.name, csrf.value);
  body.append("module", "Users");
  body.append("api", "UserList");
  body.append("mode", mode);
  for (const [key, value] of Object.entries(params)) {
    body.append(key, value);
  }

  let text: string;
  try {
    const response = await fetch("index.php", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        "Content-Type": "application/x-www-form-urlencoded",
        Accept: "application/json",
      },
      body: body.toString(),
    });
    text = await response.text();
  } catch {
    // 通信そのものの失敗（ブラウザの英語のメッセージを出さない）
    throw new Error("LBL_USERS_ERR_NETWORK");
  }
  let data: UserListApiResponse<T> | T;
  try {
    data = JSON.parse(text) as UserListApiResponse<T> | T;
  } catch {
    // ログイン切れでログイン画面の HTML が返ったときなど
    throw new Error("LBL_USERS_ERR_RESPONSE");
  }
  // 失敗は { error }。ログイン切れ等は { success: false } のこともある
  const wrapped = data as UserListApiResponse<T>;
  if (wrapped.success === false || wrapped.error) {
    const message = wrapped.error?.message || wrapped.error?.code;
    if (message) throw new Error(message);
    throw new Error("LBL_USERS_ERR_REQUEST");
  }
  if (wrapped.success === true && "result" in wrapped) {
    return wrapped.result as T;
  }
  return data as T;
}

function toConditionParams(
  query: Pick<UserListQuery, "status" | "search" | "sort">,
): Record<string, string> {
  return {
    status: query.status,
    search: JSON.stringify(query.search),
    sort: JSON.stringify(query.sort),
  };
}

export function fetchInfo(): Promise<UserListInfo> {
  return callApi<UserListInfo>("info");
}

export function fetchList(
  query: UserListQuery,
  limit: number,
): Promise<UserListResult> {
  return callApi<UserListResult>("list", {
    ...toConditionParams(query),
    page: String(query.page),
    limit: String(limit),
  });
}

export function fetchIds(
  query: Pick<UserListQuery, "status" | "search" | "sort">,
): Promise<UserIdsResult> {
  return callApi<UserIdsResult>("ids", toConditionParams(query));
}

export function fetchNeighbors(
  query: Pick<UserListQuery, "status" | "search" | "sort">,
  recordId: number,
): Promise<UserNeighborsResult> {
  return callApi<UserNeighborsResult>("neighbors", {
    ...toConditionParams(query),
    record: String(recordId),
  });
}

export function fetchDetail(recordId: number): Promise<UserDetailRecord> {
  return callApi<UserDetailRecord>("detail", { record: String(recordId) });
}

/** 有効なユーザーは無効にし（permanent なら完全に削除）、無効なユーザーは完全に削除する */
export function deleteUsers(
  ids: number[],
  transferUserId: number,
  permanent: boolean,
): Promise<UserBulkResult> {
  return callApi<UserBulkResult>("delete", {
    ids: JSON.stringify(ids),
    transfer_user_id: String(transferUserId),
    permanent: permanent ? "1" : "0",
  });
}

export function activateUsers(ids: number[]): Promise<UserBulkResult> {
  return callApi<UserBulkResult>("activate", { ids: JSON.stringify(ids) });
}

/** values: 項目名 => 値（checkbox は "1" / "0"） */
export function massEditUsers(
  ids: number[],
  values: Record<string, string>,
): Promise<UserBulkResult> {
  return callApi<UserBulkResult>("mass_edit", {
    ids: JSON.stringify(ids),
    values: JSON.stringify(values),
  });
}

export function saveListPrefs(prefs: UserListPrefs): Promise<UserListPrefs> {
  return callApi<UserListPrefs>("save_prefs", {
    prefs: JSON.stringify(prefs),
  });
}

/** ID が多いと URL が長くなるので、フォームを POST する */
export function exportUsers(
  mode: UserExportMode,
  query: UserListQuery,
  limit: number,
  selectedIds: number[],
): void {
  const form = document.createElement("form");
  form.method = "POST";
  form.action = "index.php";
  form.style.display = "none";
  const fields: Record<string, string> = {
    module: "Users",
    source_module: "Users",
    action: "ExportData",
    mode,
    ...toConditionParams(query),
    page: String(query.page),
    limit: String(limit),
    selected_ids: JSON.stringify(selectedIds),
  };
  const csrf = getCsrfToken();
  if (csrf) fields[csrf.name] = csrf.value;
  for (const [name, value] of Object.entries(fields)) {
    const input = document.createElement("input");
    input.type = "hidden";
    input.name = name;
    input.value = value;
    form.appendChild(input);
  }
  document.body.appendChild(form);
  form.submit();
  form.remove();
}
