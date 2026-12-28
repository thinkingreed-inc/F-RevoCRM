import React, { useEffect, useLayoutEffect, useRef, useState } from "react";
import { createPortal } from "react-dom";
import { useDismiss } from "./useDismiss";

/** FloatingMenu は表の固定列・横スクロールに隠れないよう body 直下に描く */

interface FloatingMenuProps {
  anchor: HTMLElement | null;
  onClose: () => void;
  label?: string;
  children: React.ReactNode;
}

export const FloatingMenu: React.FC<FloatingMenuProps> = ({
  anchor,
  onClose,
  label,
  children,
}) => {
  const wrapRef = useRef<HTMLDivElement>(null);
  const anchorRef = useRef<HTMLElement | null>(anchor);
  anchorRef.current = anchor;
  const [pos, setPos] = useState<{ top: number; left: number } | null>(null);

  useLayoutEffect(() => {
    if (!anchor) return;
    const rect = anchor.getBoundingClientRect();
    const menu = wrapRef.current?.firstElementChild as HTMLElement | null;
    const width = menu?.offsetWidth ?? 160;
    const height = menu?.offsetHeight ?? 0;
    const left = Math.max(
      8,
      Math.min(rect.left, window.innerWidth - width - 8),
    );
    // 下に入りきらないときは上に出す
    const below = rect.bottom + 2;
    const top =
      height && below + height > window.innerHeight - 8
        ? Math.max(8, rect.top - height - 2)
        : below;
    setPos({ top, left });
  }, [anchor]);

  useDismiss(true, onClose, [wrapRef, anchorRef]);

  useEffect(() => {
    const onScroll = (e: Event) => {
      if (wrapRef.current?.contains(e.target as Node)) return;
      onClose();
    };
    window.addEventListener("scroll", onScroll, true);
    window.addEventListener("resize", onClose);
    return () => {
      window.removeEventListener("scroll", onScroll, true);
      window.removeEventListener("resize", onClose);
    };
  }, [onClose]);

  return createPortal(
    <div
      ref={wrapRef}
      className="users-list-float dropdown open"
      style={{
        top: pos?.top ?? -9999,
        left: pos?.left ?? -9999,
      }}
      // React のクリックはポータル越しに表の行まで届くため止める
      onClick={(e) => e.stopPropagation()}
    >
      <ul className="dropdown-menu" role="menu" aria-label={label}>
        {children}
      </ul>
    </div>,
    document.body,
  );
};

interface MenuItemProps {
  onSelect: () => void;
  /** 画面を移る項目。新しいタブでも開けるよう移動はブラウザに任せる */
  href?: string;
  children: React.ReactNode;
}

export const MenuItem: React.FC<MenuItemProps> = ({
  onSelect,
  href,
  children,
}) => (
  <li role="none">
    <a
      href={href ?? "#"}
      role="menuitem"
      onClick={(e) => {
        if (!href) e.preventDefault();
        onSelect();
      }}
    >
      {children}
    </a>
  </li>
);

export const MenuSeparator: React.FC = () => (
  <li className="divider" role="separator" />
);
