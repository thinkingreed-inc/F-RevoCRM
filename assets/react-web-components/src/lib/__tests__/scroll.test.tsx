import { createPortal } from "react-dom";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { allowShiftWheelScroll } from "../scroll";

// 背面スクロール防止（react-remove-scroll）と同じ、document でのホイール監視の代わり
const documentWheel = vi.fn();

function renderScroller(scrollWidth: number) {
  render(
    <div data-testid="scroller" onWheel={allowShiftWheelScroll}>
      <span>行</span>
      {createPortal(<span>プルダウンの候補</span>, document.body)}
    </div>,
  );
  const scroller = screen.getByTestId("scroller");
  Object.defineProperty(scroller, "scrollWidth", { value: scrollWidth });
  Object.defineProperty(scroller, "clientWidth", { value: 100 });
}

describe("allowShiftWheelScroll", () => {
  beforeEach(() => document.addEventListener("wheel", documentWheel));
  afterEach(() => {
    document.removeEventListener("wheel", documentWheel);
    documentWheel.mockClear();
    cleanup();
  });

  it.each([
    ["横にはみ出していて Shift あり", 200, true, 0],
    ["横にはみ出していて Shift なし", 200, false, 1],
    ["横にはみ出さず Shift あり", 100, true, 1],
    ["横にはみ出さず Shift なし", 100, false, 1],
  ])("%s: document に届く回数", (_label, scrollWidth, shiftKey, times) => {
    renderScroller(scrollWidth);
    fireEvent.wheel(screen.getByText("行"), { deltaY: 120, shiftKey });
    expect(documentWheel).toHaveBeenCalledTimes(times);
  });

  it("Portal で表の外に描画された要素の上では Shift ありでも document に届く", () => {
    renderScroller(200);
    fireEvent.wheel(screen.getByText("プルダウンの候補"), {
      deltaY: 120,
      shiftKey: true,
    });
    expect(documentWheel).toHaveBeenCalledTimes(1);
  });
});
