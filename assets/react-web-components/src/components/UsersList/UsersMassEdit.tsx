import React, { useState } from "react";
import type { UserFieldBlock, UserFieldDef } from "@/types/userList";
import { CrmSelect } from "./CrmSelect";
import { buildMassEditValues } from "./massEdit";
import { Modal, ModalHeader } from "./UsersBulkDialog";

interface UsersMassEditProps {
  t: (key: string) => string;
  fields: UserFieldDef[];
  blocks: UserFieldBlock[];
  isProcessing: boolean;
  /** サーバーから返ったエラー */
  error: string | null;
  /** 項目名 => 値（checkbox は "1" / "0"） */
  onSave: (values: Record<string, string>) => void;
  onCancel: () => void;
}

/** 一括編集。項目設定で一括編集できる項目だけを詰めて並べる */
export const UsersMassEdit: React.FC<UsersMassEditProps> = ({
  t,
  fields,
  blocks,
  isProcessing,
  error,
  onSave,
  onCancel,
}) => {
  const [inputs, setInputs] = useState<Record<string, string>>({});
  const [included, setIncluded] = useState<Set<string>>(new Set());
  const [localError, setLocalError] = useState<string | null>(null);

  // 値を変えた項目は左のチェックを自動で付ける
  const change = (name: string, value: string) => {
    setInputs((prev) => ({ ...prev, [name]: value }));
    setIncluded((prev) => new Set(prev).add(name));
  };
  const toggleInclude = (name: string, on: boolean) =>
    setIncluded((prev) => {
      const next = new Set(prev);
      if (on) next.add(name);
      else next.delete(name);
      return next;
    });

  const save = () => {
    const result = buildMassEditValues(fields, included, inputs, t);
    if ("error" in result) {
      setLocalError(result.error);
      return;
    }
    setLocalError(null);
    onSave(result.values);
  };

  const control = (f: UserFieldDef) => {
    // field- は見出しの id（ul-mass-title）と項目 title の衝突よけ
    const id = `ul-mass-field-${f.name}`;
    const value = inputs[f.name] ?? "";
    switch (f.type) {
      case "checkbox":
        return (
          <input
            id={id}
            type="checkbox"
            className="inputElement"
            checked={value === "1"}
            onChange={(e) => change(f.name, e.target.checked ? "1" : "0")}
          />
        );
      case "picklist":
        return (
          <CrmSelect
            id={id}
            className="inputElement"
            value={value}
            options={f.options}
            emptyLabel={t("LBL_SELECT_OPTION")}
            onChange={(v) => change(f.name, v)}
          />
        );
      case "textarea":
        return (
          <textarea
            id={id}
            className="inputElement"
            style={{ width: "100%" }}
            value={value}
            onChange={(e) => change(f.name, e.target.value)}
          />
        );
      default:
        return (
          <input
            id={id}
            type={f.type === "email" ? "email" : "text"}
            className="inputElement"
            value={value}
            onChange={(e) => change(f.name, e.target.value)}
          />
        );
    }
  };

  const label = (f: UserFieldDef) => (
    <td className="fieldLabel alignMiddle">
      <input
        className="inputElement"
        id={`include_in_mass_edit_${f.name}`}
        type="checkbox"
        checked={included.has(f.name)}
        onChange={(e) => toggleInclude(f.name, e.target.checked)}
        aria-label={f.label}
      />
      &nbsp;
      <label
        htmlFor={`ul-mass-field-${f.name}`}
        style={{ fontWeight: "inherit" }}
      >
        {f.label}
      </label>
      {f.mandatory && (
        <>
          &nbsp;<span className="redColor">*</span>
        </>
      )}
    </td>
  );

  // 2 項目で 1 行。textarea は 1 行を丸ごと使う
  const blockRows = (blockKey: string) => {
    const rows: React.ReactNode[] = [];
    let cur: React.ReactNode[] = [];
    const flush = () => {
      if (!cur.length) return;
      if (cur.length === 1) {
        cur.push(
          <React.Fragment key="pad">
            <td />
            <td />
          </React.Fragment>,
        );
      }
      rows.push(<tr key={rows.length}>{cur}</tr>);
      cur = [];
    };
    for (const f of fields.filter(
      (x) => x.block === blockKey && x.mass_editable,
    )) {
      if (f.type === "textarea") {
        flush();
        rows.push(
          <tr key={rows.length}>
            {label(f)}
            <td className="fieldValue" colSpan={3}>
              {control(f)}
            </td>
          </tr>,
        );
        continue;
      }
      cur.push(
        <React.Fragment key={f.name}>
          {label(f)}
          <td className="fieldValue">{control(f)}</td>
        </React.Fragment>,
      );
      if (cur.length === 2) flush();
    }
    flush();
    return rows;
  };

  const shownError = localError ?? error;

  return (
    <Modal
      onClose={onCancel}
      closeOn="none"
      locked={isProcessing}
      className="overlayPageContent content-area overlay-container-60"
      labelledBy="ul-mass-title"
    >
      <div className="data">
        <div id="massEditContainer" className="fc-overlay-modal modal-content">
          <form
            className="form-horizontal"
            // ブラウザの検証はチェックを外したメール欄まで見るため使わない
            noValidate
            onSubmit={(e) => {
              e.preventDefault();
              save();
            }}
          >
            <div>
              <header className="overlayHeader" style={{ flex: "0 0 auto" }}>
                <ModalHeader
                  id="ul-mass-title"
                  title={t("LBL_MASS_EDITING")}
                  closeLabel={t("LBL_USERS_CLOSE")}
                  onClose={onCancel}
                  locked={isProcessing}
                />
              </header>
              <div className="modal-body" style={{ marginBottom: 60 }}>
                {shownError && (
                  <div
                    className="alert alert-danger ul-mass-error"
                    role="alert"
                  >
                    {shownError}
                  </div>
                )}
                <div className="datacontent editViewContents">
                  <div>
                    {blocks.map((b) => {
                      const rows = blockRows(b.key);
                      if (!rows.length) return null;
                      return (
                        <div
                          className="fieldBlockContainer"
                          data-block={b.key}
                          key={b.key}
                        >
                          <h4 className="fieldBlockHeader">{b.label}</h4>
                          <hr />
                          <table className="table table-borderless">
                            <tbody>{rows}</tbody>
                          </table>
                        </div>
                      );
                    })}
                  </div>
                </div>
              </div>
              <footer className="modal-footer overlayFooter">
                <center>
                  <button
                    type="submit"
                    className="btn btn-success saveButton"
                    disabled={isProcessing}
                  >
                    {isProcessing ? t("LBL_USERS_PROCESSING") : t("LBL_SAVE")}
                  </button>
                  &nbsp;&nbsp;
                  <a
                    className="cancelLink"
                    href="#"
                    onClick={(e) => {
                      e.preventDefault();
                      if (!isProcessing) onCancel();
                    }}
                  >
                    {t("LBL_CANCEL")}
                  </a>
                </center>
              </footer>
            </div>
          </form>
        </div>
      </div>
    </Modal>
  );
};
