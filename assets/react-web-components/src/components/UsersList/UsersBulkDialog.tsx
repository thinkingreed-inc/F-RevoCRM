import React, {
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import { createPortal } from "react-dom";
import type { UserListInfo } from "@/types/userList";
import { CrmSelect } from "./CrmSelect";
import { formatLabel } from "./listState";

/** escape=bootbox（Esc のみ）、backdrop=showModal（外側クリックのみ）、none=loadPageContentOverlay（×・キャンセルのみ） */
export type ModalCloseOn = "escape" | "backdrop" | "none";

interface ModalProps {
  onClose: () => void;
  className?: string;
  closeOn?: ModalCloseOn;
  /** 処理中。Esc でも外側のクリックでも閉じない */
  locked?: boolean;
  labelledBy?: string;
  children: React.ReactNode;
}

/** Bootstrap の Modal.BACKDROP_TRANSITION_DURATION */
const BACKDROP_TRANSITION_MS = 150;

/** Bootstrap のモーダルを body 直下に出す。背景を暗くしてからダイアログを出す */
export const Modal: React.FC<ModalProps> = ({
  onClose,
  className,
  closeOn = "escape",
  locked,
  labelledBy,
  children,
}) => {
  const backdropRef = useRef<HTMLDivElement>(null);
  const [backdropIn, setBackdropIn] = useState(false);
  const [modalIn, setModalIn] = useState(false);

  useEffect(() => {
    document.body.classList.add("modal-open");
    return () => document.body.classList.remove("modal-open");
  }, []);
  useLayoutEffect(() => {
    // reflow してから in を付けないと fade の動きが起きない
    void backdropRef.current?.offsetWidth;
    setBackdropIn(true);
    const timer = window.setTimeout(
      () => setModalIn(true),
      BACKDROP_TRANSITION_MS,
    );
    return () => window.clearTimeout(timer);
  }, []);
  useEffect(() => {
    if (closeOn !== "escape") return;
    const onKeyDown = (e: KeyboardEvent) => {
      if (e.key === "Escape" && !locked) onClose();
    };
    document.addEventListener("keydown", onKeyDown);
    return () => document.removeEventListener("keydown", onKeyDown);
  }, [onClose, locked, closeOn]);
  // 押下と離すのが両方外側のときだけ閉じる（中で文字を選択して外で離したときは閉じない）
  const pressedOutside = useRef(false);

  return createPortal(
    <>
      <div
        ref={backdropRef}
        className={`modal-backdrop fade${backdropIn ? " in" : ""}`}
      />
      <div
        className={`modal fade${modalIn ? " in" : ""} users-list-modal${className ? ` ${className}` : ""}`}
        style={{ display: "block" }}
        role="dialog"
        aria-modal="true"
        aria-labelledby={labelledBy}
        onMouseDown={(e) => {
          pressedOutside.current = e.target === e.currentTarget;
        }}
        onClick={(e) => {
          const outside =
            pressedOutside.current && e.target === e.currentTarget;
          pressedOutside.current = false;
          if (outside && closeOn === "backdrop" && !locked) onClose();
        }}
      >
        {children}
      </div>
    </>,
    document.body,
  );
};

export const ModalHeader: React.FC<{
  title: string;
  id?: string;
  closeLabel: string;
  onClose: () => void;
  /** 処理中は閉じない（閉じた後のエラーを出す場所がないため） */
  locked?: boolean;
}> = ({ title, id, closeLabel, onClose, locked }) => (
  <div className="modal-header">
    <div className="clearfix">
      <div className="pull-right">
        <button
          type="button"
          className="close"
          aria-label={closeLabel}
          disabled={locked}
          onClick={onClose}
        >
          <span aria-hidden="true" className="fa fa-close" />
        </button>
      </div>
      <h4 className="pull-left" id={id}>
        {title}
      </h4>
    </div>
  </div>
);

const ModalFooter: React.FC<{
  okLabel: string;
  cancelLabel: string;
  disabled?: boolean;
  /** 処理中。キャンセルも効かなくする */
  locked?: boolean;
  onOk: () => void;
  onCancel: () => void;
}> = ({ okLabel, cancelLabel, disabled, locked, onOk, onCancel }) => (
  <div className="modal-footer">
    <center>
      <button
        type="button"
        className="btn btn-success"
        disabled={disabled}
        onClick={onOk}
      >
        <strong>{okLabel}</strong>
      </button>
      <a
        href="#"
        className="cancelLink"
        onClick={(e) => {
          e.preventDefault();
          if (!locked) onCancel();
        }}
      >
        {cancelLabel}
      </a>
    </center>
  </div>
);

interface TargetProps {
  ids: number[];
  info: UserListInfo;
  t: (key: string) => string;
  onCancel: () => void;
}

/** 削除の 1 段目の確認 */
export const DeleteConfirmDialog: React.FC<
  Omit<TargetProps, "ids" | "info"> & {
    permanent: boolean;
    onNext: () => void;
  }
> = ({ t, permanent, onNext, onCancel }) => (
  <Modal onClose={onCancel} className="bootbox bootbox-confirm">
    <div className="modal-dialog">
      <div className="modal-content">
        <div className="modal-body">
          <button
            type="button"
            className="bootbox-close-button close"
            aria-label={t("LBL_USERS_CLOSE")}
            style={{ marginTop: -10 }}
            onClick={onCancel}
          >
            ×
          </button>
          <div className="bootbox-body">
            {permanent
              ? t("LBL_USERS_DELETE_PERMANENT_CONFIRM")
              : t("LBL_USERS_DELETE_CONFIRM")}
          </div>
        </div>
        <div className="modal-footer">
          <button
            type="button"
            className="btn btn-default confirm-box-btn-pad pull-right"
            onClick={onCancel}
          >
            {t("LBL_NO")}
          </button>
          <button
            type="button"
            className="btn confirm-box-ok confirm-box-btn-pad btn-primary"
            onClick={onNext}
          >
            {t("LBL_YES")}
          </button>
        </div>
      </div>
    </div>
  </Modal>
);

/** bootbox.alert の形のお知らせ */
export const AlertDialog: React.FC<{
  message: string;
  closeLabel: string;
  onClose: () => void;
}> = ({ message, closeLabel, onClose }) => (
  <Modal onClose={onClose} className="bootbox bootbox-alert">
    <div className="modal-dialog">
      <div className="modal-content">
        <div className="modal-body">
          <button
            type="button"
            className="bootbox-close-button close"
            aria-label={closeLabel}
            style={{ marginTop: -10 }}
            onClick={onClose}
          >
            ×
          </button>
          <div className="bootbox-body" role="alert">
            {message}
          </div>
        </div>
        <div className="modal-footer">
          <button
            type="button"
            className="btn btn-primary"
            autoFocus
            onClick={onClose}
          >
            OK
          </button>
        </div>
      </div>
    </div>
  </Modal>
);

/** 削除の 2 段目（担当の変更先・完全に削除するか） */
export const DeleteDialog: React.FC<
  TargetProps & {
    /** 対象がすべて無効なユーザー（完全削除のみ） */
    permanent: boolean;
    nameOf: (id: number) => string | null;
    isProcessing: boolean;
    onConfirm: (transferUserId: number, permanent: boolean) => void;
  }
> = ({
  ids,
  info,
  t,
  permanent,
  nameOf,
  isProcessing,
  onConfirm,
  onCancel,
}) => {
  const transferOptions = useMemo(
    () => info.transfer_users.filter((u) => !ids.includes(u.id)),
    [info.transfer_users, ids],
  );
  const transferSelectOptions = useMemo(
    () => transferOptions.map((u) => ({ value: String(u.id), label: u.name })),
    [transferOptions],
  );
  const [transferUserId, setTransferUserId] = useState<number>(
    () =>
      transferOptions.find((u) => u.id === info.current_user_id)?.id ??
      transferOptions[0]?.id ??
      0,
  );
  const [deletePermanently, setDeletePermanently] = useState(false);

  const names = ids
    .map(nameOf)
    .filter((n): n is string => !!n)
    .join(t("LBL_USERS_LIST_SEPARATOR"));

  return (
    <Modal
      onClose={onCancel}
      closeOn="backdrop"
      locked={isProcessing}
      labelledBy="ul-delete-title"
    >
      <div className="modal-dialog modelContainer">
        <ModalHeader
          id="ul-delete-title"
          title={t("LBL_TRANSFER_RECORDS_TO_USER")}
          closeLabel={t("LBL_USERS_CLOSE")}
          onClose={onCancel}
          locked={isProcessing}
        />
        <div className="modal-content">
          <div className="modal-body">
            <div className="form-group clearfix">
              <label className="control-label fieldLabel col-sm-5">
                {t("LBL_DELETE_USER")}
              </label>
              <label
                className="control fieldValue col-sm-7"
                style={{ paddingTop: 6 }}
              >
                {names}
              </label>
            </div>
            <div className="form-group clearfix">
              <label
                className="control-label fieldLabel col-sm-5"
                htmlFor="ul-transfer-user"
              >
                {t("LBL_TRANSFER_RECORDS_TO_USER")}
              </label>
              <div className="controls fieldValue col-xs-6">
                <CrmSelect
                  id="ul-transfer-user"
                  className="inputElement"
                  value={String(transferUserId)}
                  options={transferSelectOptions}
                  onChange={(v) => setTransferUserId(Number(v))}
                />
              </div>
            </div>
            {!permanent && (
              <div className="form-group clearfix">
                <label className="control-label fieldLabel col-sm-4" />
                <div className="controls fieldValue col-sm-8">
                  <label style={{ fontWeight: "normal" }}>
                    <input
                      type="checkbox"
                      checked={deletePermanently}
                      onChange={(e) => setDeletePermanently(e.target.checked)}
                    />
                    &nbsp;&nbsp;{t("LBL_DELETE_USER_PERMANENTLY")}
                  </label>
                  &nbsp;&nbsp;
                  <i
                    className="fa fa-question-circle"
                    title={t("LBL_DELETE_USER_PERMANENTLY_INFO")}
                    aria-label={t("LBL_DELETE_USER_PERMANENTLY_INFO")}
                  />
                </div>
              </div>
            )}
          </div>
          <ModalFooter
            okLabel={isProcessing ? t("LBL_USERS_PROCESSING") : t("LBL_SAVE")}
            cancelLabel={t("LBL_CANCEL")}
            disabled={isProcessing || transferUserId <= 0}
            locked={isProcessing}
            onOk={() =>
              onConfirm(transferUserId, permanent || deletePermanently)
            }
            onCancel={onCancel}
          />
        </div>
      </div>
    </Modal>
  );
};

/** 有効にする前の確認（以前のレコードは戻らないことを伝える） */
export const ActivateDialog: React.FC<
  Omit<TargetProps, "info"> & { isProcessing: boolean; onConfirm: () => void }
> = ({ ids, t, isProcessing, onConfirm, onCancel }) => (
  <Modal
    onClose={onCancel}
    locked={isProcessing}
    className="bootbox bootbox-confirm"
  >
    <div className="modal-dialog">
      <div className="modal-content">
        <div className="modal-body">
          <button
            type="button"
            className="bootbox-close-button close"
            aria-label={t("LBL_USERS_CLOSE")}
            style={{ marginTop: -10 }}
            disabled={isProcessing}
            onClick={onCancel}
          >
            ×
          </button>
          <div className="bootbox-body">
            {ids.length === 1
              ? t("LBL_RESTORE_CONFIRMATION")
              : formatLabel(t("LBL_USERS_ACTIVATE_MESSAGE"), {
                  count: ids.length,
                })}
          </div>
        </div>
        <div className="modal-footer">
          <button
            type="button"
            className="btn btn-default confirm-box-btn-pad pull-right"
            disabled={isProcessing}
            onClick={onCancel}
          >
            {t("LBL_NO")}
          </button>
          <button
            type="button"
            className="btn confirm-box-ok confirm-box-btn-pad btn-primary"
            disabled={isProcessing}
            onClick={onConfirm}
          >
            {isProcessing ? t("LBL_USERS_PROCESSING") : t("LBL_YES")}
          </button>
        </div>
      </div>
    </div>
  </Modal>
);
