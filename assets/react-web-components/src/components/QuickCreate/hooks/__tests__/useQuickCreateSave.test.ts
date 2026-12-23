import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { renderHook, act } from "@testing-library/react";
import { useQuickCreateSave } from "../useQuickCreateSave";

const mockFetch = vi.fn();

/**
 * 保存を実行し、サーバーへ送られたリクエストボディを返す
 */
async function saveAndGetBody(
  module: string,
  formData: Record<string, unknown>,
): Promise<URLSearchParams> {
  const { result } = renderHook(() => useQuickCreateSave(module));
  await act(async () => {
    await result.current.save(formData);
  });
  return new URLSearchParams(mockFetch.mock.calls[0][1].body);
}

describe("useQuickCreateSave", () => {
  beforeEach(() => {
    vi.stubGlobal("fetch", mockFetch);
    vi.stubGlobal("csrfMagicName", "__vtrftk");
    vi.stubGlobal("csrfMagicToken", "test-token");
    mockFetch.mockResolvedValue({
      ok: true,
      status: 200,
      json: async () => ({ _recordId: "100", _recordLabel: "テスト活動" }),
    });
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    mockFetch.mockReset();
  });

  describe("既存レコードの編集", () => {
    it.each(["description", "common_memo", "location", "parent_id"])(
      "空にした %s を空文字で送信する",
      async (fieldName) => {
        const body = await saveAndGetBody("Events", {
          record: "100",
          subject: "テスト活動",
          [fieldName]: "",
        });

        expect(body.get(fieldName)).toBe("");
      },
    );

    it.each(["Events", "Calendar"])(
      "%s の公開設定が空のときは送信しない（非公開が公開に変わるのを防ぐため）",
      async (module) => {
        const body = await saveAndGetBody(module, {
          record: "100",
          subject: "テスト活動",
          visibility: "",
        });

        expect(body.has("visibility")).toBe(false);
      },
    );

    it("公開設定に値があるときは送信する", async () => {
      const body = await saveAndGetBody("Events", {
        record: "100",
        visibility: "Private",
      });

      expect(body.get("visibility")).toBe("Private");
    });

    it("値が未取得（null / undefined）の項目は送信しない", async () => {
      const body = await saveAndGetBody("Events", {
        record: "100",
        location: null,
        description: undefined,
      });

      expect(body.has("location")).toBe(false);
      expect(body.has("description")).toBe(false);
    });

    it("通知を設定している場合は日・時・分に分けて送信する", async () => {
      const body = await saveAndGetBody("Events", {
        record: "100",
        reminder_time: "1505",
      });

      expect(body.get("set_reminder")).toBe("1");
      expect(body.get("remdays")).toBe("1");
      expect(body.get("remhrs")).toBe("1");
      expect(body.get("remmin")).toBe("5");
    });

    it("通知を設定していない場合は通知の設定を送信しない（招待者側の通知を消さないため）", async () => {
      const body = await saveAndGetBody("Events", {
        record: "100",
        reminder_time: "",
      });

      expect(body.has("set_reminder")).toBe(false);
      expect(body.has("reminder_time")).toBe(false);
    });
  });

  describe("新規登録", () => {
    it("空の項目は送信しない（サーバー側の初期値を使う）", async () => {
      const body = await saveAndGetBody("Events", {
        subject: "テスト活動",
        description: "",
        is_allday: false,
        reminder_time: "",
      });

      expect(body.get("subject")).toBe("テスト活動");
      expect(body.has("description")).toBe(false);
      expect(body.has("is_allday")).toBe(false);
      expect(body.has("set_reminder")).toBe(false);
    });
  });
});
