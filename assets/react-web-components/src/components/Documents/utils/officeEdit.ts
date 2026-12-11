/**
 * Word / Excel / PowerPoint（デスクトップ版）での直接編集
 *
 * OfficeEdit API でトークン付きの WebDAV URL を発行してもらい、
 * Office の URI スキーム（ms-excel:ofe|u|https://...）を開いて PC の Office を起動する。
 * Office で保存すると WebDAV の PUT でサーバーに届き、新しい版として登録される。
 */
import type {
  OfficeApplication,
  OfficeEditOpenResult,
  OfficeEditUnlockResult,
} from "../types/documents";

function getCsrfToken(): { name: string; value: string } | null {
  const csrfName = (window as { csrfMagicName?: string }).csrfMagicName;
  const csrfToken = (window as { csrfMagicToken?: string }).csrfMagicToken;
  if (csrfName && csrfToken) return { name: csrfName, value: csrfToken };
  return null;
}

/**
 * API の応答
 *
 * apis（Vtiger_Api_Controller）は成功時に結果を包まずにそのまま返し、
 * 失敗時は { success: false, error: { code, message } } を返す。
 * 包んだ形（{ success: true, result }）でも読めるようにしておく。
 */
interface ApiErrorResponse {
  success?: boolean;
  error?: { message?: string; code?: string } | string;
  result?: unknown;
}

export type ApiResult<T> =
  { ok: true; result: T } | { ok: false; message: string };

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === "object" && value !== null;
}

function errorMessage(error: ApiErrorResponse["error"]): string {
  if (typeof error === "string") return error;
  return error?.message || error?.code || "";
}

async function callOfficeEditApi<T>(
  mode: "open" | "unlock",
  recordId: number,
  isResult: (value: unknown) => value is T,
): Promise<ApiResult<T>> {
  const csrf = getCsrfToken();
  const body = new URLSearchParams();
  if (csrf) body.append(csrf.name, csrf.value);
  body.append("module", "Documents");
  body.append("api", "OfficeEdit");
  body.append("mode", mode);
  body.append("record", String(recordId));

  let data: unknown;
  try {
    const response = await fetch("index.php", {
      method: "POST",
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        "Content-Type": "application/x-www-form-urlencoded",
      },
      body: body.toString(),
    });
    data = await response.json();
  } catch (e) {
    return { ok: false, message: e instanceof Error ? e.message : "" };
  }
  if (!isRecord(data)) {
    return { ok: false, message: "" };
  }
  const envelope = data as ApiErrorResponse;
  if (envelope.success === false || envelope.error) {
    return { ok: false, message: errorMessage(envelope.error) };
  }
  // 包まれていれば result、包まれていなければ応答そのものが結果
  const result = "result" in envelope ? envelope.result : data;
  if (!isResult(result)) {
    return { ok: false, message: "" };
  }
  return { ok: true, result };
}

function isOpenResult(value: unknown): value is OfficeEditOpenResult {
  return isRecord(value) && typeof value.uri === "string";
}

function isUnlockResult(value: unknown): value is OfficeEditUnlockResult {
  return isRecord(value) && typeof value.released === "boolean";
}

/** WebDAV のトークンを発行して、Office の URI を受け取る */
export function requestOfficeEdit(
  recordId: number,
): Promise<ApiResult<OfficeEditOpenResult>> {
  return callOfficeEditApi("open", recordId, isOpenResult);
}

/** Office で編集中（ロック）を解除する */
export function releaseOfficeLock(
  recordId: number,
): Promise<ApiResult<OfficeEditUnlockResult>> {
  return callOfficeEditApi("unlock", recordId, isUnlockResult);
}

/** ボタンに出すラベルの翻訳キー */
export function getOfficeEditLabelKey(application: OfficeApplication): string {
  switch (application) {
    case "word":
      return "LBL_OFFICE_EDIT_WORD";
    case "excel":
      return "LBL_OFFICE_EDIT_EXCEL";
    case "powerpoint":
      return "LBL_OFFICE_EDIT_POWERPOINT";
  }
}

/**
 * Office の URI スキームとして正しい形か
 *
 * サーバーから受け取った値をそのまま location に渡すため、
 * 想定外のスキーム（javascript: など）を開かないよう確認する。
 */
export function isOfficeUri(uri: string): boolean {
  return /^ms-(word|excel|powerpoint):ofe\|u\|https?:\/\//.test(uri);
}

/** Office の URI を開く（PC の Office が起動する） */
export function launchOfficeUri(uri: string): void {
  window.location.href = uri;
}
