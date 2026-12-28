import React, { useState } from "react";
import type { UserExportMode } from "@/types/userList";
import { Modal, ModalHeader } from "./UsersBulkDialog";

interface UsersExportDialogProps {
  t: (key: string) => string;
  hasSelection: boolean;
  onExport: (mode: UserExportMode) => void;
  onCancel: () => void;
}

/** 標準の項目に関連の項目が無いため「関連レコードの出力形式」は出さない（足した関連の項目は ID で出る） */
export const UsersExportDialog: React.FC<UsersExportDialogProps> = ({
  t,
  hasSelection,
  onExport,
  onCancel,
}) => {
  const [mode, setMode] = useState<UserExportMode>(
    hasSelection ? "ExportSelectedRecords" : "ExportAllData",
  );

  const option = (value: UserExportMode, id: string, label: string) => (
    <div>
      <input
        type="radio"
        name="mode"
        value={value}
        id={id}
        checked={mode === value}
        disabled={value === "ExportSelectedRecords" && !hasSelection}
        style={{ margin: "2px 0 -4px" }}
        onChange={() => setMode(value)}
      />
      <label style={{ fontWeight: "normal" }} htmlFor={id}>
        &nbsp;&nbsp;{label}
      </label>
      {value === "ExportSelectedRecords" && !hasSelection && (
        <>
          &nbsp;{" "}
          <span style={{ color: "red" }}>{t("LBL_NO_RECORD_SELECTED")}</span>
        </>
      )}
    </div>
  );

  return (
    <Modal
      onClose={onCancel}
      closeOn="none"
      className="overlayPageContent content-area overlay-container-60"
      labelledBy="ul-export-title"
    >
      <div className="data">
        <div className="fc-overlay-modal modal-content">
          <form
            className="form-horizontal"
            onSubmit={(e) => {
              e.preventDefault();
              onExport(mode);
            }}
          >
            <div className="overlayHeader">
              <ModalHeader
                id="ul-export-title"
                title={t("LBL_EXPORT_RECORDS")}
                closeLabel={t("LBL_USERS_CLOSE")}
                onClose={onCancel}
              />
            </div>
            <div className="modal-body" style={{ marginBottom: 250 }}>
              <div className="datacontent row">
                <div className="col-lg-3" />
                <div className="col-lg-6">
                  <div className="well exportContents">
                    <br />
                    <div>
                      <b>{t("LBL_EXPORT_DATA")}</b>
                    </div>
                    <br />
                    <div style={{ marginLeft: 50 }}>
                      {option(
                        "ExportSelectedRecords",
                        "ul-export-selected",
                        t("LBL_EXPORT_SELECTED_RECORDS"),
                      )}
                      <br />
                      {option(
                        "ExportCurrentPage",
                        "ul-export-page",
                        t("LBL_EXPORT_DATA_IN_CURRENT_PAGE"),
                      )}
                      <br />
                      {option(
                        "ExportAllData",
                        "ul-export-all",
                        t("LBL_EXPORT_ALL_DATA"),
                      )}
                    </div>
                    <br />
                  </div>
                </div>
                <div className="col-lg-3" />
              </div>
            </div>
            <div className="modal-overlay-footer clearfix">
              <div className="row clearfix">
                <div className="textAlignCenter col-lg-12 col-md-12 col-sm-12">
                  <div>
                    <button type="submit" className="btn btn-success btn-lg">
                      {t("LBL_EXPORT")}&nbsp;{t("Users")}
                    </button>
                    &nbsp;&nbsp;&nbsp;
                    <a
                      className="cancelLink"
                      href="#"
                      onClick={(e) => {
                        e.preventDefault();
                        onCancel();
                      }}
                    >
                      {t("LBL_CANCEL")}
                    </a>
                  </div>
                </div>
              </div>
            </div>
          </form>
        </div>
      </div>
    </Modal>
  );
};
