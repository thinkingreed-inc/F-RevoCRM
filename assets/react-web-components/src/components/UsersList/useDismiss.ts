import { useEffect } from "react";
import { useLatest } from "./useLatest";

/** 外側のクリック・Esc で閉じる（refs の中のクリックでは閉じない） */
export function useDismiss(
  open: boolean,
  onClose: () => void,
  refs: React.RefObject<HTMLElement | null>[],
): void {
  const latest = useLatest({ onClose, refs });
  useEffect(() => {
    if (!open) return;
    const onPointerDown = (e: PointerEvent) => {
      const target = e.target as Node;
      if (latest.current.refs.some((r) => r.current?.contains(target))) return;
      latest.current.onClose();
    };
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape") latest.current.onClose();
    };
    document.addEventListener("pointerdown", onPointerDown);
    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.removeEventListener("pointerdown", onPointerDown);
      document.removeEventListener("keydown", onKeyDown);
    };
  }, [open, latest]);
}
