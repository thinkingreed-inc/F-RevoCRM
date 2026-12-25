import type { WheelEvent } from "react";

/**
 * Shift+ホイールの横スクロールを、ブラウザ標準の動きに任せる。
 * ダイアログの背面スクロール防止（react-remove-scroll）は document でホイールを監視し、Shift を見ずに
 * 縦の量を縦の操作と判定して preventDefault するため、document に届く前に止める。
 * 横にはみ出していないときと、Portal で表の外に描画されたプルダウンの上では止めない（背面が動くのを防ぐため）。
 */
export function allowShiftWheelScroll(e: WheelEvent<HTMLElement>) {
  const scroller = e.currentTarget;
  if (
    e.shiftKey &&
    scroller.scrollWidth > scroller.clientWidth &&
    scroller.contains(e.target as Node)
  ) {
    e.stopPropagation();
  }
}
