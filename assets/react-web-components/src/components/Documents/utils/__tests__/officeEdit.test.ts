import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import {
  getOfficeEditLabelKey,
  isOfficeUri,
  releaseOfficeLock,
  requestOfficeEdit,
} from "../officeEdit";

/**
 * Office（デスクトップ版）での直接編集
 *
 * 仕様:
 * - requestOfficeEdit は OfficeEdit API（mode=open）を record 付きの POST で呼び、CSRF トークンを添える
 * - releaseOfficeLock は同じ API を mode=unlock で呼ぶ
 * - apis は成功時に結果を包まずに返す（Vtiger_Response::EMIT_PURE_JSON）。これを成功として読む。
 *   包んだ形（{ success: true, result }）も読める
 * - 失敗時の { success: false, error: { code, message } } はメッセージ付きで ok: false
 * - 結果の形が違う（uri / released が無い）・通信失敗・不正な JSON も ok: false
 * - isOfficeUri はサーバーから受け取った URI を開いてよいか判定する。
 *   ms-word / ms-excel / ms-powerpoint の ofe|u| で、続く URL が http(s) のものだけ許す
 *   （javascript: などを location に渡さないため）
 * - getOfficeEditLabelKey はアプリごとのボタンの翻訳キーを返す
 */

const mockFetch = vi.fn();
global.fetch = mockFetch as unknown as typeof fetch;

function jsonResponse(body: unknown) {
  const text = JSON.stringify(body);
  return {
    ok: true,
    status: 200,
    text: async () => text,
    json: async () => JSON.parse(text),
  } as unknown as Response;
}

function lastBody(): URLSearchParams {
  const call = mockFetch.mock.calls[mockFetch.mock.calls.length - 1];
  return new URLSearchParams(String((call[1] as RequestInit).body));
}

const OPEN_RESULT = {
  application: "excel",
  uri: "ms-excel:ofe|u|https://crm.example.com/webdav.php/abc/10/a.xlsx",
  expires_at: "2026-12-09 20:00:00",
  secure: true,
  lock: null,
};

describe("requestOfficeEdit", () => {
  beforeEach(() => {
    mockFetch.mockReset();
    (window as unknown as Record<string, string>).csrfMagicName = "__vtrftk";
    (window as unknown as Record<string, string>).csrfMagicToken = "tok123";
  });

  afterEach(() => {
    delete (window as unknown as Record<string, string>).csrfMagicName;
    delete (window as unknown as Record<string, string>).csrfMagicToken;
  });

  it("OfficeEdit API の open をレコードID・CSRF トークン付きの POST で呼ぶ", async () => {
    // 実際の API は結果を包まずに返す
    mockFetch.mockResolvedValue(jsonResponse(OPEN_RESULT));

    const result = await requestOfficeEdit(10);

    expect(mockFetch).toHaveBeenCalledTimes(1);
    expect(mockFetch.mock.calls[0][0]).toBe("index.php");
    expect((mockFetch.mock.calls[0][1] as RequestInit).method).toBe("POST");
    const body = lastBody();
    expect(body.get("module")).toBe("Documents");
    expect(body.get("api")).toBe("OfficeEdit");
    expect(body.get("mode")).toBe("open");
    expect(body.get("record")).toBe("10");
    expect(body.get("__vtrftk")).toBe("tok123");
    expect(result).toEqual({ ok: true, result: OPEN_RESULT });
  });

  it("CSRF トークンが無い画面でも呼べる（トークンを付けない）", async () => {
    delete (window as unknown as Record<string, string>).csrfMagicName;
    mockFetch.mockResolvedValue(jsonResponse(OPEN_RESULT));

    const result = await requestOfficeEdit(10);

    expect(lastBody().get("__vtrftk")).toBeNull();
    expect(result.ok).toBe(true);
  });

  it("包んだ形（success / result）の応答も読める", async () => {
    mockFetch.mockResolvedValue(
      jsonResponse({ success: true, result: OPEN_RESULT }),
    );

    expect(await requestOfficeEdit(10)).toEqual({
      ok: true,
      result: OPEN_RESULT,
    });
  });

  it("uri の無い応答は成功扱いにしない", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ application: "excel" }));

    expect(await requestOfficeEdit(10)).toEqual({ ok: false, message: "" });
  });

  it("JSON が null・文字列の応答は成功扱いにしない", async () => {
    mockFetch.mockResolvedValue(jsonResponse(null));
    expect((await requestOfficeEdit(10)).ok).toBe(false);
    mockFetch.mockResolvedValue(jsonResponse("ok"));
    expect((await requestOfficeEdit(10)).ok).toBe(false);
  });

  it("エラー応答はサーバーのメッセージ付きで失敗にする", async () => {
    mockFetch.mockResolvedValue(
      jsonResponse({
        success: false,
        error: { message: "このファイルはOfficeで編集できません" },
      }),
    );

    const result = await requestOfficeEdit(10);

    expect(result).toEqual({
      ok: false,
      message: "このファイルはOfficeで編集できません",
    });
  });

  it("メッセージが無いエラーはコードを返す", async () => {
    mockFetch.mockResolvedValue(
      jsonResponse({ success: false, error: { code: "Forbidden" } }),
    );

    expect(await requestOfficeEdit(10)).toEqual({
      ok: false,
      message: "Forbidden",
    });
  });

  it("包んだ形で result が無い応答は成功扱いにしない", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ success: true }));

    expect(await requestOfficeEdit(10)).toEqual({ ok: false, message: "" });
  });

  it("エラーが文字列の応答もメッセージとして返す", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ error: "Permission denied" }));

    expect(await requestOfficeEdit(10)).toEqual({
      ok: false,
      message: "Permission denied",
    });
  });

  it("通信失敗は失敗として返す（例外を投げない）", async () => {
    mockFetch.mockRejectedValue(new Error("Network down"));

    expect(await requestOfficeEdit(10)).toEqual({
      ok: false,
      message: "Network down",
    });
  });

  it("JSON でない応答（PHP のエラー画面など）は失敗として返す", async () => {
    mockFetch.mockResolvedValue({
      ok: true,
      status: 200,
      json: async () => {
        throw new SyntaxError("Unexpected token <");
      },
    } as unknown as Response);

    const result = await requestOfficeEdit(10);

    expect(result.ok).toBe(false);
  });
});

describe("releaseOfficeLock", () => {
  beforeEach(() => {
    mockFetch.mockReset();
  });

  it("OfficeEdit API の unlock を呼び、結果を返す", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ released: true }));

    const result = await releaseOfficeLock(22);

    const body = lastBody();
    expect(body.get("api")).toBe("OfficeEdit");
    expect(body.get("mode")).toBe("unlock");
    expect(body.get("record")).toBe("22");
    expect(result).toEqual({ ok: true, result: { released: true } });
  });

  it("ロックが無かった（released=false）ことも結果として返す", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ released: false }));

    expect(await releaseOfficeLock(22)).toEqual({
      ok: true,
      result: { released: false },
    });
  });

  it("released の無い応答は成功扱いにしない", async () => {
    mockFetch.mockResolvedValue(jsonResponse({ uri: "x" }));

    expect((await releaseOfficeLock(22)).ok).toBe(false);
  });

  it("権限が無い場合のエラーを失敗として返す", async () => {
    mockFetch.mockResolvedValue(
      jsonResponse({ success: false, error: { message: "denied" } }),
    );

    expect(await releaseOfficeLock(22)).toEqual({
      ok: false,
      message: "denied",
    });
  });
});

describe("isOfficeUri", () => {
  it.each([
    "ms-word:ofe|u|https://crm.example.com/webdav.php/t/1/a.docx",
    "ms-excel:ofe|u|https://crm.example.com/webdav.php/t/1/a.xlsx",
    "ms-powerpoint:ofe|u|https://crm.example.com/webdav.php/t/1/a.pptx",
    // 検証環境の HTTP も開ける（実運用は HTTPS が必須）
    "ms-excel:ofe|u|http://localhost/crm/webdav.php/t/1/a.xlsx",
  ])("Office の編集用 URI は開いてよい: %s", (uri) => {
    expect(isOfficeUri(uri)).toBe(true);
  });

  it.each([
    "",
    "javascript:alert(1)",
    "https://crm.example.com/webdav.php/t/1/a.xlsx",
    // 閲覧用（ofv）は使わない
    "ms-excel:ofv|u|https://crm.example.com/a.xlsx",
    // 対象外のアプリ
    "ms-access:ofe|u|https://crm.example.com/a.accdb",
    // URL 部分が http(s) でない
    "ms-excel:ofe|u|javascript:alert(1)",
    "ms-excel:ofe|u|file:///C:/a.xlsx",
    // 前に余計な文字がある
    " ms-excel:ofe|u|https://crm.example.com/a.xlsx",
    "xms-excel:ofe|u|https://crm.example.com/a.xlsx",
  ])("想定外の URI は開かない: %s", (uri) => {
    expect(isOfficeUri(uri)).toBe(false);
  });
});

describe("getOfficeEditLabelKey", () => {
  it("アプリごとのボタンの翻訳キーを返す", () => {
    expect(getOfficeEditLabelKey("word")).toBe("LBL_OFFICE_EDIT_WORD");
    expect(getOfficeEditLabelKey("excel")).toBe("LBL_OFFICE_EDIT_EXCEL");
    expect(getOfficeEditLabelKey("powerpoint")).toBe(
      "LBL_OFFICE_EDIT_POWERPOINT",
    );
  });
});
