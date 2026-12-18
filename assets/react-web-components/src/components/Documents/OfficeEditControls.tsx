import React, { useCallback, useEffect, useRef, useState } from "react";
import type { DocumentDetail } from "./types/documents";
import { useOptionalTranslation } from "../../hooks/useTranslation";
import {
  getOfficeEditLabelKey,
  isOfficeUri,
  launchOfficeUri,
  releaseOfficeLock,
  requestOfficeEdit,
} from "./utils/officeEdit";

interface OfficeEditButtonProps {
  doc: DocumentDetail;
  style?: React.CSSProperties;
  /**
   * 詳細を読み直す
   *
   * Office から画面に戻ってきたとき（ウィンドウにフォーカスが戻ったとき）に呼び、
   * Office で保存した版や編集中の表示を反映する。
   */
  onReload?: () => void;
}

/**
 * 「Excel で編集」などのボタン
 *
 * 対象の拡張子で、変更権限があるときだけ出す。
 */
export const OfficeEditButton: React.FC<OfficeEditButtonProps> = ({
  doc,
  style,
  onReload,
}) => {
  const { t } = useOptionalTranslation();
  const [isOpening, setIsOpening] = useState(false);
  const [launched, setLaunched] = useState(false);
  const onReloadRef = useRef(onReload);
  onReloadRef.current = onReload;

  // Office を起動したあとは、画面に戻るたびに詳細を読み直す
  useEffect(() => {
    if (!launched) return;
    const handleFocus = () => onReloadRef.current?.();
    window.addEventListener("focus", handleFocus);
    return () => window.removeEventListener("focus", handleFocus);
  }, [launched]);

  const info = doc.office_edit;

  const handleClick = useCallback(async () => {
    if (isOpening || !info) return;
    const lock = info.lock;
    // 他の人が編集中なら Office は読み取り専用で開く。先に知らせる
    if (
      lock &&
      !lock.is_mine &&
      !window.confirm(t("LBL_OFFICE_OPEN_LOCKED_CONFIRM", lock.user_name))
    ) {
      return;
    }
    setIsOpening(true);
    try {
      const response = await requestOfficeEdit(doc.id);
      if (!response.ok || !isOfficeUri(response.result.uri)) {
        alert(
          (!response.ok && response.message) || t("LBL_OFFICE_OPEN_FAILED"),
        );
        return;
      }
      launchOfficeUri(response.result.uri);
      setLaunched(true);
    } finally {
      setIsOpening(false);
    }
  }, [doc.id, info, isOpening, t]);

  if (!info || !info.can_open || !info.application) {
    return null;
  }

  return (
    <button
      type="button"
      data-testid="document-detail-office-edit"
      onClick={handleClick}
      disabled={isOpening}
      title={t("LBL_OFFICE_EDIT_HINT")}
      style={{ ...style, opacity: isOpening ? 0.6 : 1 }}
    >
      {t(getOfficeEditLabelKey(info.application))}
    </button>
  );
};

interface OnlineEditButtonProps {
  doc: DocumentDetail;
  style?: React.CSSProperties;
  /** 編集画面から戻ってきたときに詳細を読み直す */
  onReload?: () => void;
}

/**
 * 「ブラウザで編集」ボタン（同時編集）
 *
 * 編集サーバーが設定されているときだけ出す。編集画面は新しいタブで開く。
 */
export const OnlineEditButton: React.FC<OnlineEditButtonProps> = ({
  doc,
  style,
  onReload,
}) => {
  const { t } = useOptionalTranslation();
  const [opened, setOpened] = useState(false);
  const onReloadRef = useRef(onReload);
  onReloadRef.current = onReload;

  useEffect(() => {
    if (!opened) return;
    const handleFocus = () => onReloadRef.current?.();
    window.addEventListener("focus", handleFocus);
    return () => window.removeEventListener("focus", handleFocus);
  }, [opened]);

  const url = doc.office_edit?.online_edit_url;
  const handleClick = useCallback(() => {
    if (!url) return;
    window.open(url, "_blank");
    setOpened(true);
  }, [url]);

  if (!url) {
    return null;
  }

  return (
    <button
      type="button"
      data-testid="document-detail-online-edit"
      onClick={handleClick}
      title={t("LBL_ONLINE_EDIT_HINT")}
      style={style}
    >
      {t("LBL_ONLINE_EDIT")}
    </button>
  );
};

interface OfficeEditLockNoticeProps {
  doc: DocumentDetail;
  /** 解除後に詳細を読み直す */
  onReload?: () => void;
}

/**
 * Office で編集中であることの表示（解除できる人には解除ボタンも出す）
 */
export const OfficeEditLockNotice: React.FC<OfficeEditLockNoticeProps> = ({
  doc,
  onReload,
}) => {
  const { t } = useOptionalTranslation();
  const [isReleasing, setIsReleasing] = useState(false);
  const lock = doc.office_edit?.lock;

  const handleRelease = useCallback(async () => {
    if (isReleasing) return;
    if (!window.confirm(t("LBL_OFFICE_RELEASE_LOCK_CONFIRM"))) return;
    setIsReleasing(true);
    try {
      const response = await releaseOfficeLock(doc.id);
      if (!response.ok) {
        alert(response.message || t("LBL_OFFICE_UNLOCK_DENIED"));
        return;
      }
      onReload?.();
    } finally {
      setIsReleasing(false);
    }
  }, [doc.id, isReleasing, onReload, t]);

  if (!lock) return null;

  return (
    <div
      data-testid="document-detail-office-lock"
      role="status"
      style={{
        display: "flex",
        alignItems: "center",
        gap: 12,
        padding: "8px 16px",
        background: "#FFFAF0",
        borderBottom: "1px solid #F6E05E",
        color: "#744210",
        fontSize: 13,
      }}
    >
      <span style={{ flex: 1 }}>
        {lock.is_mine
          ? t("LBL_OFFICE_EDITING_BY_ME")
          : t("LBL_OFFICE_EDITING_BY", lock.user_name)}
      </span>
      {lock.can_release && (
        <button
          type="button"
          data-testid="document-detail-office-unlock"
          onClick={handleRelease}
          disabled={isReleasing}
          style={{
            padding: "4px 12px",
            border: "1px solid #D69E2E",
            borderRadius: 6,
            background: "#fff",
            color: "#744210",
            fontSize: 12,
            cursor: "pointer",
            whiteSpace: "nowrap",
          }}
        >
          {t("LBL_OFFICE_RELEASE_LOCK")}
        </button>
      )}
    </div>
  );
};
