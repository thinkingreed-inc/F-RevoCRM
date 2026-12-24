import React from "react";
import { describe, it, expect, vi, beforeEach, afterEach } from "vitest";
import { render, screen, fireEvent, waitFor } from "@testing-library/react";
import type {
  DocumentDetail,
  OfficeEditInfo,
  OfficeEditLock,
} from "../types/documents";

/**
 * Office で編集ボタン・編集中の表示
 *
 * 仕様:
 * - ボタンは office_edit.can_open が true で application があるときだけ出す
 *   （対象外の拡張子・参照のみのフォルダ・情報が無い古い応答では出さない）
 * - ラベルはアプリに応じて「Word / Excel / PowerPoint で編集」
 * - クリックで API からトークン付き URI を受け取り、Office の URI を開く
 * - 他の人が編集中なら、開く前に確認する（キャンセルなら API を呼ばない）。自分の編集中なら確認しない
 * - API 失敗・想定外の URI では開かず、メッセージを出す
 * - Office を起動したあとは、画面に戻る（focus）たびに詳細を読み直す。起動前は読み直さない
 * - 編集中の表示はロックがあるときだけ出し、本人か他人かで文言を変える
 * - 解除ボタンは can_release のときだけ出し、確認のうえ解除して詳細を読み直す。失敗時は読み直さない
 * - 「ブラウザで編集」は online_edit_url があるときだけ出す（null・未定義・情報が無い古い応答では出さない）
 *   クリックで新しいタブに編集画面を開く。開いたあとは画面に戻るたびに詳細を読み直す。開く前は読み直さない
 */

const api = vi.hoisted(() => ({
  requestOfficeEdit: vi.fn(),
  releaseOfficeLock: vi.fn(),
  launchOfficeUri: vi.fn(),
}));

vi.mock("../utils/officeEdit", async (importOriginal) => {
  const actual = await importOriginal<typeof import("../utils/officeEdit")>();
  return { ...actual, ...api };
});

// 引数を確認できるよう「キー|引数」を返す
vi.mock("../../../hooks/useTranslation", () => ({
  useOptionalTranslation: () => ({
    t: (key: string, ...args: (string | number)[]) =>
      args.length > 0 ? `${key}|${args.join(",")}` : key,
  }),
}));

import {
  OfficeEditButton,
  OfficeEditLockNotice,
  OnlineEditButton,
} from "../OfficeEditControls";

const VALID_URI =
  "ms-excel:ofe|u|https://crm.example.com/webdav.php/abc/10/a.xlsx";

function makeLock(overrides: Partial<OfficeEditLock> = {}): OfficeEditLock {
  return {
    user_name: "山田 太郎",
    locked_at: "2026-12-09 10:00:00",
    expires_at: "2026-12-09 11:00:00",
    is_mine: false,
    can_release: false,
    ...overrides,
  };
}

function makeDoc(officeEdit?: Partial<OfficeEditInfo> | null): DocumentDetail {
  return {
    id: 10,
    title: "見積",
    filename: "a.xlsx",
    office_edit:
      officeEdit === null
        ? undefined
        : {
            application: "excel",
            can_open: true,
            lock: null,
            ...officeEdit,
          },
  } as unknown as DocumentDetail;
}

const confirmSpy = vi.spyOn(window, "confirm");
const alertSpy = vi.spyOn(window, "alert");

beforeEach(() => {
  api.requestOfficeEdit.mockReset();
  api.releaseOfficeLock.mockReset();
  api.launchOfficeUri.mockReset();
  confirmSpy.mockReset();
  alertSpy.mockReset().mockImplementation(() => undefined);
});

afterEach(() => {
  vi.clearAllMocks();
});

describe("OfficeEditButton - 表示", () => {
  it.each([
    ["word", "LBL_OFFICE_EDIT_WORD"],
    ["excel", "LBL_OFFICE_EDIT_EXCEL"],
    ["powerpoint", "LBL_OFFICE_EDIT_POWERPOINT"],
  ] as const)("%s のファイルには %s のボタンを出す", (application, label) => {
    render(<OfficeEditButton doc={makeDoc({ application })} />);
    expect(screen.getByRole("button", { name: label })).toBeTruthy();
  });

  it("変更できない（can_open=false）ときは出さない", () => {
    render(<OfficeEditButton doc={makeDoc({ can_open: false })} />);
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("対象外の拡張子（application=null）では出さない", () => {
    render(
      <OfficeEditButton doc={makeDoc({ application: null, can_open: true })} />,
    );
    expect(screen.queryByRole("button")).toBeNull();
  });

  it("office_edit が無い応答では出さない", () => {
    render(<OfficeEditButton doc={makeDoc(null)} />);
    expect(screen.queryByRole("button")).toBeNull();
  });
});

describe("OfficeEditButton - 起動", () => {
  it("クリックで URI を受け取り Office を起動する", async () => {
    api.requestOfficeEdit.mockResolvedValue({
      ok: true,
      result: { uri: VALID_URI },
    });
    render(<OfficeEditButton doc={makeDoc()} />);

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() =>
      expect(api.launchOfficeUri).toHaveBeenCalledWith(VALID_URI),
    );
    expect(api.requestOfficeEdit).toHaveBeenCalledWith(10);
    expect(confirmSpy).not.toHaveBeenCalled();
    expect(alertSpy).not.toHaveBeenCalled();
  });

  it("他の人が編集中なら確認し、キャンセルなら何もしない", async () => {
    confirmSpy.mockReturnValue(false);
    render(<OfficeEditButton doc={makeDoc({ lock: makeLock() })} />);

    fireEvent.click(screen.getByRole("button"));

    expect(confirmSpy).toHaveBeenCalledWith(
      "LBL_OFFICE_OPEN_LOCKED_CONFIRM|山田 太郎",
    );
    expect(api.requestOfficeEdit).not.toHaveBeenCalled();
    expect(api.launchOfficeUri).not.toHaveBeenCalled();
  });

  it("他の人が編集中でも、確認で OK なら開く（読み取り専用で開く）", async () => {
    confirmSpy.mockReturnValue(true);
    api.requestOfficeEdit.mockResolvedValue({
      ok: true,
      result: { uri: VALID_URI },
    });
    render(<OfficeEditButton doc={makeDoc({ lock: makeLock() })} />);

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() => expect(api.launchOfficeUri).toHaveBeenCalled());
  });

  it("自分の編集中なら確認せずに開く", async () => {
    api.requestOfficeEdit.mockResolvedValue({
      ok: true,
      result: { uri: VALID_URI },
    });
    render(
      <OfficeEditButton doc={makeDoc({ lock: makeLock({ is_mine: true }) })} />,
    );

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() => expect(api.launchOfficeUri).toHaveBeenCalled());
    expect(confirmSpy).not.toHaveBeenCalled();
  });

  it("API が失敗したらサーバーのメッセージを出し、起動しない", async () => {
    api.requestOfficeEdit.mockResolvedValue({
      ok: false,
      message: "このファイルはOfficeで編集できません",
    });
    render(<OfficeEditButton doc={makeDoc()} />);

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() =>
      expect(alertSpy).toHaveBeenCalledWith(
        "このファイルはOfficeで編集できません",
      ),
    );
    expect(api.launchOfficeUri).not.toHaveBeenCalled();
  });

  it("メッセージの無い失敗では既定の文言を出す", async () => {
    api.requestOfficeEdit.mockResolvedValue({ ok: false, message: "" });
    render(<OfficeEditButton doc={makeDoc()} />);

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() =>
      expect(alertSpy).toHaveBeenCalledWith("LBL_OFFICE_OPEN_FAILED"),
    );
  });

  it("想定外の URI は開かない", async () => {
    api.requestOfficeEdit.mockResolvedValue({
      ok: true,
      result: { uri: "javascript:alert(1)" },
    });
    render(<OfficeEditButton doc={makeDoc()} />);

    fireEvent.click(screen.getByRole("button"));

    await waitFor(() =>
      expect(alertSpy).toHaveBeenCalledWith("LBL_OFFICE_OPEN_FAILED"),
    );
    expect(api.launchOfficeUri).not.toHaveBeenCalled();
  });

  it("起動前は画面に戻っても読み直さず、起動後は戻るたびに読み直す", async () => {
    const onReload = vi.fn();
    api.requestOfficeEdit.mockResolvedValue({
      ok: true,
      result: { uri: VALID_URI },
    });
    const { unmount } = render(
      <OfficeEditButton doc={makeDoc()} onReload={onReload} />,
    );

    window.dispatchEvent(new Event("focus"));
    expect(onReload).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole("button"));
    await waitFor(() => expect(api.launchOfficeUri).toHaveBeenCalled());

    window.dispatchEvent(new Event("focus"));
    window.dispatchEvent(new Event("focus"));
    expect(onReload).toHaveBeenCalledTimes(2);

    // 閉じたあとは読み直さない（リスナーを残さない）
    unmount();
    window.dispatchEvent(new Event("focus"));
    expect(onReload).toHaveBeenCalledTimes(2);
  });
});

describe("OfficeEditLockNotice", () => {
  it("ロックが無ければ何も出さない", () => {
    render(<OfficeEditLockNotice doc={makeDoc()} />);
    expect(screen.queryByRole("status")).toBeNull();
  });

  it("他の人の編集中は名前付きで知らせる", () => {
    render(<OfficeEditLockNotice doc={makeDoc({ lock: makeLock() })} />);
    expect(screen.getByRole("status").textContent).toContain(
      "LBL_OFFICE_EDITING_BY|山田 太郎",
    );
  });

  it("自分の編集中は自分向けの文言にする", () => {
    render(
      <OfficeEditLockNotice
        doc={makeDoc({ lock: makeLock({ is_mine: true }) })}
      />,
    );
    expect(screen.getByRole("status").textContent).toContain(
      "LBL_OFFICE_EDITING_BY_ME",
    );
  });

  it("解除できない人には解除ボタンを出さない", () => {
    render(<OfficeEditLockNotice doc={makeDoc({ lock: makeLock() })} />);
    expect(
      screen.queryByRole("button", { name: "LBL_OFFICE_RELEASE_LOCK" }),
    ).toBeNull();
  });

  it("解除を確認でキャンセルしたら解除しない", () => {
    confirmSpy.mockReturnValue(false);
    render(
      <OfficeEditLockNotice
        doc={makeDoc({ lock: makeLock({ can_release: true }) })}
      />,
    );

    fireEvent.click(
      screen.getByRole("button", { name: "LBL_OFFICE_RELEASE_LOCK" }),
    );

    expect(api.releaseOfficeLock).not.toHaveBeenCalled();
  });

  it("解除したら詳細を読み直す", async () => {
    confirmSpy.mockReturnValue(true);
    api.releaseOfficeLock.mockResolvedValue({
      ok: true,
      result: { released: true },
    });
    const onReload = vi.fn();
    render(
      <OfficeEditLockNotice
        doc={makeDoc({ lock: makeLock({ can_release: true }) })}
        onReload={onReload}
      />,
    );

    fireEvent.click(
      screen.getByRole("button", { name: "LBL_OFFICE_RELEASE_LOCK" }),
    );

    await waitFor(() => expect(onReload).toHaveBeenCalledTimes(1));
    expect(api.releaseOfficeLock).toHaveBeenCalledWith(10);
  });

  it("解除に失敗したらメッセージを出し、読み直さない", async () => {
    confirmSpy.mockReturnValue(true);
    api.releaseOfficeLock.mockResolvedValue({ ok: false, message: "denied" });
    const onReload = vi.fn();
    render(
      <OfficeEditLockNotice
        doc={makeDoc({ lock: makeLock({ can_release: true }) })}
        onReload={onReload}
      />,
    );

    fireEvent.click(
      screen.getByRole("button", { name: "LBL_OFFICE_RELEASE_LOCK" }),
    );

    await waitFor(() => expect(alertSpy).toHaveBeenCalledWith("denied"));
    expect(onReload).not.toHaveBeenCalled();
  });
});

describe("OnlineEditButton", () => {
  const openSpy = vi.spyOn(window, "open");

  beforeEach(() => {
    openSpy.mockReset();
    openSpy.mockReturnValue(null);
  });

  it.each([
    ["URL が null", { online_edit_url: null }],
    ["URL が未定義", {}],
  ])("%s なら出さない", (_label, info) => {
    render(<OnlineEditButton doc={makeDoc(info)} />);
    expect(screen.queryByTestId("document-detail-online-edit")).toBeNull();
  });

  it("情報が無い古い応答では出さない", () => {
    render(<OnlineEditButton doc={makeDoc(null)} />);
    expect(screen.queryByTestId("document-detail-online-edit")).toBeNull();
  });

  it("クリックで新しいタブに編集画面を開く", () => {
    const url = "index.php?module=Documents&view=OnlineEdit&record=10";
    render(<OnlineEditButton doc={makeDoc({ online_edit_url: url })} />);

    const button = screen.getByTestId("document-detail-online-edit");
    expect(button.textContent).toBe("LBL_ONLINE_EDIT");
    fireEvent.click(button);

    expect(openSpy).toHaveBeenCalledTimes(1);
    expect(openSpy).toHaveBeenCalledWith(url, "_blank");
  });

  it("開いたあとは画面に戻るたびに読み直す。開く前は読み直さない", () => {
    const onReload = vi.fn();
    render(
      <OnlineEditButton
        doc={makeDoc({ online_edit_url: "index.php?x" })}
        onReload={onReload}
      />,
    );

    window.dispatchEvent(new Event("focus"));
    expect(onReload).not.toHaveBeenCalled();

    fireEvent.click(screen.getByTestId("document-detail-online-edit"));
    window.dispatchEvent(new Event("focus"));
    window.dispatchEvent(new Event("focus"));
    expect(onReload).toHaveBeenCalledTimes(2);
  });
});
