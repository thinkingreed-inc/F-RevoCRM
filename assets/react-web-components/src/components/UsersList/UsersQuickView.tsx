import React, { useEffect, useState } from "react";
import { createPortal } from "react-dom";
import type {
  UserDetailRecord,
  UserFieldDef,
  UserListQuery,
  UserNeighborsResult,
} from "@/types/userList";
import { fetchDetail, fetchNeighbors } from "./api";
import { fullName } from "./cellText";
import { detailUrl } from "./legacy";
import { NavButtons } from "./NavButtons";

interface UsersQuickViewProps {
  recordId: number;
  query: UserListQuery;
  fields: UserFieldDef[];
  t: (key: string) => string;
  onNavigate: (id: number) => void;
  onClose: () => void;
}

/** 項目設定で非表示なら fields に無いので出ない */
const QUICK_VIEW_KANA_FIELDS = ["last_name_kana", "first_name_kana"];

const QUICK_VIEW_FIELDS = [
  "roleid",
  "is_admin",
  "user_name",
  "email1",
  "email2",
  "phone_work",
  "phone_mobile",
  "department",
  "title",
];

/** クイック参照。◀ ▶ は一覧と同じ条件・並び順でページをまたいで移る */
export const UsersQuickView: React.FC<UsersQuickViewProps> = ({
  recordId,
  query,
  fields,
  t,
  onNavigate,
  onClose,
}) => {
  const [record, setRecord] = useState<UserDetailRecord | null>(null);
  const [neighbors, setNeighbors] = useState<UserNeighborsResult | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let cancelled = false;
    setRecord(null);
    // 前のユーザーの前後で ◀ ▶ を押せないよう空にする
    setNeighbors(null);
    setError(null);
    fetchDetail(recordId)
      .then((r) => !cancelled && setRecord(r))
      .catch(
        (e: unknown) =>
          !cancelled && setError(e instanceof Error ? e.message : String(e)),
      );
    fetchNeighbors(query, recordId)
      .then((n) => !cancelled && setNeighbors(n))
      .catch(() => !cancelled && setNeighbors(null));
    return () => {
      cancelled = true;
    };
  }, [recordId, query]);

  // [キー, 項目名, 値]。項目名は項目設定で重なりうるのでキーは別に持つ
  type Row = [string, string, string];
  const fieldRows = (names: string[]): Row[] =>
    record
      ? names.flatMap((name): Row[] => {
          const field = fields.find((f) => f.name === name);
          return field ? [[name, field.label, record.values[name] ?? ""]] : [];
        })
      : [];
  const rows: Row[] = record
    ? [
        ...fieldRows(QUICK_VIEW_KANA_FIELDS),
        [
          "status",
          t("LBL_USERS_STATUS"),
          record.status === "Active"
            ? t("LBL_USERS_STATUS_ACTIVE")
            : t("LBL_USERS_STATUS_INACTIVE"),
        ],
        ...fieldRows(QUICK_VIEW_FIELDS),
        ["last_login", t("LBL_USERS_LAST_LOGIN"), record.last_login],
      ]
    : [];
  const name = record ? fullName(record) : "";

  return createPortal(
    <>
      <div className="modal-backdrop fade in users-list-qv-backdrop" />
      <div
        className="users-list-qv"
        role="dialog"
        aria-modal="true"
        aria-label={t("LBL_QUICK_VIEW")}
      >
        <div className="quickPreview">
          <div className="quick-preview-modal modal-content">
            <div className="modal-body">
              <div className="quickPreviewModuleHeader row">
                <div className="col-lg-10">
                  <div className="row qp-heading">
                    <div className="col-sm-12">
                      <div className="record-header clearfix">
                        <div className="recordImage ul-qv-image">
                          {record?.image_url ? (
                            <img src={record.image_url} alt="" />
                          ) : (
                            <div className="name">
                              <span>
                                <strong>
                                  {Array.from(name).slice(0, 2).join("")}
                                </strong>
                              </span>
                            </div>
                          )}
                        </div>
                        <div className="recordBasicInfo">
                          <div className="info-row">
                            <h4>
                              <span
                                className="recordLabel pushDown"
                                title={name}
                              >
                                {record
                                  ? name
                                  : !error && t("LBL_USERS_LOADING")}
                              </span>
                            </h4>
                          </div>
                          {record && (
                            <div className="info-row">
                              <span className="muted">{record.user_name}</span>
                            </div>
                          )}
                          {record?.values.roleid && (
                            <div className="info-row">
                              <span className="muted">
                                {record.values.roleid}
                              </span>
                            </div>
                          )}
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
                <div className="col-lg-2 pull-right">
                  <button
                    type="button"
                    className="close"
                    title={t("LBL_USERS_CLOSE")}
                    aria-label={t("LBL_USERS_CLOSE")}
                    onClick={onClose}
                  >
                    x
                  </button>
                </div>
              </div>

              <div className="quickPreviewActions clearfix">
                <div className="btn-group pull-left">
                  <button
                    type="button"
                    className="btn btn-success btn-xs"
                    onClick={() => (window.location.href = detailUrl(recordId))}
                  >
                    {t("LBL_VIEW_DETAILS")}
                  </button>
                </div>
                <div className="pull-right">
                  <NavButtons
                    previous={neighbors?.previous}
                    next={neighbors?.next}
                    previousLabel={t("LBL_USERS_PREVIOUS")}
                    nextLabel={t("LBL_USERS_NEXT")}
                    small
                    onNavigate={onNavigate}
                  />
                </div>
              </div>

              <div className="quickPreviewSummary">
                {error && <p className="text-danger">{t(error)}</p>}
                {record && (
                  <table
                    className="summary-table no-border"
                    style={{ width: "100%" }}
                  >
                    <tbody>
                      {rows.map(([key, label, value]) => (
                        <tr className="summaryViewEntries" key={key}>
                          <td className="fieldLabel col-lg-5">
                            <label className="muted">{label}</label>
                          </td>
                          <td className="fieldValue col-lg-7">
                            <div className="row">
                              <span
                                className="value textOverflowEllipsis"
                                title={value || undefined}
                              >
                                {value}
                              </span>
                            </div>
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                )}
              </div>
            </div>
          </div>
        </div>
      </div>
    </>,
    document.body,
  );
};
