import React, {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import type {
  UserBulkItem,
  UserBulkResult,
  UserExportMode,
  UserFieldDef,
  UserListPrefs,
  UserSearch,
  UserStatus,
} from "@/types/userList";
import {
  activateUsers,
  deleteUsers,
  exportUsers,
  fetchIds,
  massEditUsers,
  saveListPrefs,
} from "./api";
import { fullName } from "./cellText";
import { massEditDoneText } from "./massEdit";
import { FIXED_COLUMN, defaultWidth } from "./columns";
import { MenuItem, MenuSeparator } from "./DropdownMenu";
import {
  showCrmNotification,
  showCrmProgress,
  showSuccessToast,
} from "./legacy";
import { useDismiss } from "./useDismiss";
import {
  cleanSearch,
  formatLabel,
  isSortLimitReached,
  keepHiddenColumns,
  defaultPrefs,
  normalizePrefs,
  removeSort,
  sameSearch,
  toggleSort,
} from "./listState";
import {
  ActivateDialog,
  AlertDialog,
  DeleteConfirmDialog,
  DeleteDialog,
} from "./UsersBulkDialog";
import { UsersColumnsDialog } from "./UsersColumnsDialog";
import { UsersExportDialog } from "./UsersExportDialog";
import { UsersListTable } from "./UsersListTable";
import { UsersMassEdit } from "./UsersMassEdit";
import { UsersQuickView } from "./UsersQuickView";
import { useUsersList } from "./useUsersList";
import "./usersList.css";

interface UsersListProps {
  currentUserId?: number;
  /** API の応答前（読み込み失敗時など）に使うラベル */
  labels?: Record<string, string>;
}

interface Notice {
  type: "success" | "warning" | "danger";
  text: string;
  /** 処理できなかったユーザー（名前: 理由） */
  details?: string[];
  /** 一部の項目を変えなかったユーザー（名前: 理由） */
  notes?: string[];
}

type Dialog =
  // permanent はタブではなく対象の行の状態で決める（切り替え中は前のタブの行が残るため）
  | { kind: "delete-confirm"; ids: number[]; permanent: boolean }
  | { kind: "delete"; ids: number[]; permanent: boolean }
  | { kind: "activate"; ids: number[]; fromRow: boolean }
  | { kind: "mass-edit"; ids: number[] }
  | { kind: "columns" }
  | { kind: "export" };

const errorText = (e: unknown) => (e instanceof Error ? e.message : String(e));

export const UsersList: React.FC<UsersListProps> = ({
  currentUserId,
  labels: initialLabels,
}) => {
  const {
    info,
    query,
    loadedQuery,
    setQuery,
    records,
    total,
    limit,
    isLoading,
    hasLoaded,
    error,
    setError,
    reload,
    refreshInfo,
  } = useUsersList(currentUserId ?? 0);

  useEffect(() => {
    showCrmProgress(isLoading);
  }, [isLoading]);
  useEffect(() => () => showCrmProgress(false), []);

  const userId = currentUserId ?? info?.current_user_id ?? 0;
  const [prefs, setPrefs] = useState<UserListPrefs>(defaultPrefs);
  const prefsRef = useRef(prefs);
  prefsRef.current = prefs;
  // 読み込む前に保存しないため
  const prefsLoadedFor = useRef<number | null>(null);
  // 保存を並べ、古い設定が後から届いて上書きしないようにする
  const prefsSaving = useRef<Promise<void>>(Promise.resolve());
  // 保存した列の反映前に、隠れた列の検索・並べ替えを外さないため
  const [prefsReady, setPrefsReady] = useState(false);
  const [draft, setDraft] = useState<UserSearch>(query.search);
  const [selected, setSelected] = useState<Set<number>>(new Set());
  // 「すべて選択」で上限（5,000 人）までしか選べなかったときの人数
  const [selectAllCap, setSelectAllCap] = useState<number | null>(null);
  const [dialog, setDialog] = useState<Dialog | null>(null);
  const [isProcessing, setIsProcessing] = useState(false);
  const [massError, setMassError] = useState<string | null>(null);
  const [notice, setNotice] = useState<Notice | null>(null);
  const [alertText, setAlertText] = useState<string | null>(null);
  const [quickViewId, setQuickViewId] = useState<number | null>(null);
  const [moreOpen, setMoreOpen] = useState(false);
  const [jumpOpen, setJumpOpen] = useState(false);
  const [jumpPage, setJumpPage] = useState("");
  const moreRef = useRef<HTMLDivElement>(null);
  const jumpRef = useRef<HTMLDivElement>(null);
  // 削除のダイアログ・結果のお知らせで名前を出すため
  const names = useRef(new Map<number, string>());

  // 無いキーはそのまま返す（サーバーのエラー文もそのまま通せる）
  const t = useCallback(
    (key: string) =>
      info?.labels[key] ??
      (initialLabels && typeof initialLabels === "object"
        ? initialLabels[key]
        : undefined) ??
      key,
    [info, initialLabels],
  );

  useEffect(() => {
    records.forEach((r) => names.current.set(r.id, fullName(r)));
  }, [records]);

  // 別の条件の行を読めたら選択を解除する（ページ送り・読み込みの失敗では残す）
  const shownQuery = loadedQuery ?? query;
  const conditionKey = JSON.stringify([
    shownQuery.status,
    shownQuery.search,
    shownQuery.sort,
  ]);
  const conditionKeyRef = useRef(conditionKey);
  conditionKeyRef.current = conditionKey;
  useEffect(() => {
    setSelected(new Set());
    setSelectAllCap(null);
  }, [conditionKey]);
  // 並べ替えなどで、未確定の検索欄の入力を消さない
  const searchKey = JSON.stringify(query.search);
  useEffect(() => {
    setDraft(query.search);
  }, [searchKey]); // eslint-disable-line react-hooks/exhaustive-deps

  // 列の設定を読むのは最初の 1 回だけ（refreshInfo で保存中の変更を上書きしない）
  useEffect(() => {
    if (!info || !userId || prefsLoadedFor.current === userId) return;
    prefsLoadedFor.current = userId;
    setPrefsReady(true);
    if (info.prefs) setPrefs(normalizePrefs(info.prefs));
  }, [info, userId]);

  useDismiss(moreOpen, () => setMoreOpen(false), [moreRef]);
  useDismiss(jumpOpen, () => setJumpOpen(false), [jumpRef]);

  const updatePrefs = useCallback(
    (updater: (prev: UserListPrefs) => UserListPrefs, persist = true) => {
      const next = updater(prefsRef.current);
      prefsRef.current = next;
      setPrefs(next);
      if (persist && prefsLoadedFor.current !== null) {
        prefsSaving.current = prefsSaving.current.then(() =>
          saveListPrefs(next).then(
            () => undefined,
            () =>
              setNotice({
                type: "danger",
                text: t("LBL_USERS_PREFS_SAVE_FAILED"),
              }),
          ),
        );
      }
    },
    [t],
  );

  const fieldMap = useMemo(
    () => new Map((info?.fields ?? []).map((f) => [f.name, f])),
    [info],
  );
  // 前後の空白を取らない検索欄（cleanSearch）
  const selectFields = useMemo(
    () =>
      new Set(
        (info?.fields ?? [])
          .filter(
            (f) =>
              f.search_type === "picklist" || f.search_type === "multipicklist",
          )
          .map((f) => f.name),
      ),
    [info],
  );
  const visibleColumns = useMemo(() => {
    const fixed = fieldMap.get(FIXED_COLUMN);
    const rest = prefs.columns
      .map((name) => fieldMap.get(name))
      .filter((f): f is UserFieldDef => !!f && f.name !== FIXED_COLUMN);
    return fixed ? [fixed, ...rest] : rest;
  }, [fieldMap, prefs.columns]);

  // 隠れた列の検索・並べ替えは外す（効いている理由が画面に見えなくなるため）。
  // 列が変わったときだけ外す（読み込みの失敗で前の条件に戻したときに外し直すと、取得を繰り返す）
  useEffect(() => {
    if (!info || !prefsReady) return;
    const shown = new Set(visibleColumns.map((f) => f.name));
    setQuery((prev) => {
      const hiddenSearch = Object.keys(prev.search).some((f) => !shown.has(f));
      const hiddenSort = prev.sort.some((s) => !shown.has(s.field));
      if (!hiddenSearch && !hiddenSort) return prev;
      return {
        ...prev,
        search: Object.fromEntries(
          Object.entries(prev.search).filter(([f]) => shown.has(f)),
        ),
        sort: prev.sort.filter((s) => shown.has(s.field)),
        page: hiddenSearch ? 1 : prev.page,
      };
    });
  }, [info, prefsReady, visibleColumns, setQuery]);
  const widthOf = useCallback(
    (f: UserFieldDef) => prefs.widths[f.name] ?? defaultWidth(f),
    [prefs.widths],
  );
  const isWidthSet = useCallback(
    (f: UserFieldDef) => prefs.widths[f.name] !== undefined,
    [prefs.widths],
  );

  const pages = Math.max(1, Math.ceil(total / limit));
  const hasSearch = Object.keys(query.search).length > 0;
  const showClear = hasSearch && sameSearch(draft, query.search, selectFields);
  const selectedIds = useMemo(() => Array.from(selected), [selected]);
  const hasSelection = selectedIds.length > 0;
  const pageAllSelected =
    records.length > 0 && records.every((r) => selected.has(r.id));
  const allMatchingSelected =
    hasSelection && selectedIds.length >= (selectAllCap ?? total);

  const changeStatus = (status: UserStatus) => {
    if (status !== query.status) setNotice(null);
    setQuery((prev) =>
      prev.status === status ? prev : { ...prev, status, page: 1 },
    );
  };

  const applySearch = (search: UserSearch = draft) => {
    setQuery((prev) => ({
      ...prev,
      search: cleanSearch(search, selectFields),
      page: 1,
    }));
  };

  const clearSearch = () => {
    setDraft({});
    setQuery((prev) => ({ ...prev, search: {}, page: 1 }));
  };

  const onDraftChange = (field: string, value: string) => {
    setDraft((prev) => ({ ...prev, [field]: value }));
  };

  const goToPage = (page: number) => {
    setQuery((prev) => ({ ...prev, page: Math.min(Math.max(1, page), pages) }));
  };

  const toggleRow = (id: number, checked: boolean) => {
    setSelected((prev) => {
      const next = new Set(prev);
      if (checked) next.add(id);
      else next.delete(id);
      return next;
    });
  };

  const togglePage = (checked: boolean) => {
    setSelected((prev) => {
      const next = new Set(prev);
      records.forEach((r) => (checked ? next.add(r.id) : next.delete(r.id)));
      return next;
    });
  };

  const selectAllMatching = async () => {
    const requestedKey = conditionKey;
    try {
      const result = await fetchIds(shownQuery);
      // 待つ間に条件が変わったら、今の一覧に無いユーザーを選ばないよう捨てる
      if (conditionKeyRef.current !== requestedKey) return;
      setSelected(new Set(result.ids));
      setSelectAllCap(result.truncated ? result.ids.length : null);
      // ID は上限（5,000 人）までしか返らない
      if (result.truncated) {
        setNotice({
          type: "warning",
          text: formatLabel(t("LBL_USERS_SELECT_ALL_TRUNCATED"), {
            total: result.total,
            max: result.ids.length,
          }),
        });
      }
    } catch (e: unknown) {
      setError(errorText(e));
    }
  };

  // 1 人ずつ保存するので人数に上限がある
  const massEditLimit = info?.mass_edit_limit ?? 0;
  const openMassEdit = () => {
    if (massEditLimit > 0 && selectedIds.length > massEditLimit) {
      setNotice({
        type: "warning",
        text: formatLabel(t("LBL_USERS_MASS_EDIT_LIMIT"), {
          max: massEditLimit,
        }),
      });
      return;
    }
    setMassError(null);
    setDialog({ kind: "mass-edit", ids: selectedIds });
  };

  // 右上に出せないとき（CRM の画面の外）は一覧の上に出す
  const notifySuccess = (text: string) => {
    if (showSuccessToast(text)) {
      setNotice(null);
    } else {
      setNotice({ type: "success", text });
    }
  };

  // targetIds を渡すとその分だけ選択を外す（省略時は全解除）
  const finish = (
    result: UserBulkResult,
    text: string,
    targetIds?: number[],
  ) => {
    const describe = (s: UserBulkItem) =>
      `${s.name || names.current.get(s.id) || `#${s.id}`}: ${s.reason}`;
    const notes = result.notes ?? [];
    if (result.skipped.length || notes.length) {
      setNotice({
        type: "success",
        text,
        details: result.skipped.length
          ? result.skipped.map(describe)
          : undefined,
        notes: notes.length ? notes.map(describe) : undefined,
      });
    } else {
      notifySuccess(text);
    }
    if (targetIds) {
      setSelected((prev) => {
        const next = new Set(prev);
        targetIds.forEach((id) => next.delete(id));
        return next;
      });
    } else {
      setSelected(new Set());
      setSelectAllCap(null);
    }
    setDialog(null);
    refreshInfo();
    reload();
  };

  const run = async (task: () => Promise<void>) => {
    setNotice(null);
    setIsProcessing(true);
    try {
      await task();
    } catch (e: unknown) {
      setDialog(null);
      setNotice({ type: "danger", text: errorText(e) });
    } finally {
      setIsProcessing(false);
    }
  };

  // 削除は行からだけなので、ほかの選択は残す
  const runDelete = (
    ids: number[],
    transferUserId: number,
    permanent: boolean,
  ) =>
    run(async () => {
      const result = await deleteUsers(ids, transferUserId, permanent);
      finish(
        result,
        formatLabel(t("LBL_USERS_DONE"), { count: result.done.length }),
        ids,
      );
    });

  const runActivate = (ids: number[], fromRow: boolean) =>
    run(async () => {
      const result = await activateUsers(ids);
      finish(
        result,
        formatLabel(t("LBL_USERS_DONE"), { count: result.done.length }),
        fromRow ? ids : undefined,
      );
    });

  const runMassEdit = async (ids: number[], values: Record<string, string>) => {
    setMassError(null);
    setIsProcessing(true);
    try {
      const result = await massEditUsers(ids, values);
      finish(result, massEditDoneText(result, Object.keys(values).length, t));
    } catch (e: unknown) {
      // 入力の誤りはダイアログを開いたまま見せる
      setMassError(errorText(e));
    } finally {
      setIsProcessing(false);
    }
  };

  const exportList = (mode: UserExportMode) => {
    setDialog(null);
    exportUsers(mode, shownQuery, limit, selectedIds);
  };

  const onResize = (field: string, width: number, commit: boolean) => {
    updatePrefs(
      (prev) => ({ ...prev, widths: { ...prev.widths, [field]: width } }),
      commit,
    );
  };

  if (!info) {
    return (
      <div className="users-list" style={{ padding: 15 }}>
        {error ? (
          <span className="text-danger">{t(error)}</span>
        ) : (
          t("LBL_USERS_LOADING")
        )}
      </div>
    );
  }

  const from = total === 0 ? 0 : (query.page - 1) * limit + 1;
  const to = Math.min(total, query.page * limit);
  const menuAction = (fn: () => void) => () => {
    setMoreOpen(false);
    fn();
  };
  const statusTabs: { value: UserStatus; label: string }[] = [
    { value: "Active", label: t("LBL_ACTIVE_USERS") },
    { value: "Inactive", label: t("LBL_INACTIVE_USERS") },
  ];

  return (
    <div className="users-list">
      <div className="row">
        <div className="col-md-3">
          <div className="btn-group listViewActionsContainer" role="group">
            <button
              type="button"
              className="btn btn-default"
              title={t("LBL_EDIT")}
              aria-label={t("LBL_EDIT")}
              disabled={!hasSelection}
              onClick={openMassEdit}
            >
              <i className="fa fa-pencil" aria-hidden="true" />
            </button>
            {/* 削除は担当の付け替えがあるので、行から 1 人ずつ */}
            <div
              ref={moreRef}
              className={`btn-group listViewMassActions${moreOpen ? " open" : ""}`}
              role="group"
            >
              <button
                type="button"
                className="btn btn-default btn-sm dropdown-toggle"
                aria-haspopup="menu"
                aria-expanded={moreOpen}
                onClick={() => setMoreOpen((v) => !v)}
              >
                {t("LBL_MORE")}&nbsp;
                <span className="caret" />
              </button>
              <ul className="dropdown-menu" role="menu">
                {hasSelection && shownQuery.status === "Inactive" && (
                  <>
                    <MenuItem
                      onSelect={menuAction(() =>
                        setDialog({
                          kind: "activate",
                          ids: selectedIds,
                          fromRow: false,
                        }),
                      )}
                    >
                      {t("LBL_RESTORE_USER")}
                    </MenuItem>
                    <MenuSeparator />
                  </>
                )}
                <MenuItem
                  onSelect={menuAction(() => setDialog({ kind: "export" }))}
                >
                  {t("LBL_EXPORT")}
                </MenuItem>
                <MenuItem
                  onSelect={menuAction(() => {
                    updatePrefs((prev) => ({ ...prev, widths: {} }));
                    notifySuccess(t("LBL_USERS_WIDTHS_RESET"));
                  })}
                >
                  {t("LBL_USERS_RESET_WIDTHS")}
                </MenuItem>
              </ul>
            </div>
          </div>
        </div>

        <div
          className="col-md-6"
          style={{ paddingTop: 5, textAlign: "center" }}
        >
          <div className="btn-group userFilter" style={{ textAlign: "center" }}>
            {statusTabs.map((tab) => (
              <button
                key={tab.value}
                type="button"
                className={`btn btn-default${query.status === tab.value ? " btn-primary" : ""}`}
                aria-pressed={query.status === tab.value}
                onClick={() => changeStatus(tab.value)}
              >
                {tab.label}
              </button>
            ))}
          </div>
          {pageAllSelected &&
            !allMatchingSelected &&
            total > records.length && (
              <div className="ul-selmsg">
                <a
                  href="#"
                  onClick={(e) => {
                    e.preventDefault();
                    void selectAllMatching();
                  }}
                >
                  {`${t("LBL_SELECT_ALL")} ${t("Users")} (${total})`}
                </a>
              </div>
            )}
          {allMatchingSelected && total > records.length && (
            <div className="ul-selmsg">
              <a
                href="#"
                onClick={(e) => {
                  e.preventDefault();
                  setSelected(new Set());
                  setSelectAllCap(null);
                }}
              >
                {t("LBL_DESELECT_ALL_RECORDS")}
              </a>
            </div>
          )}
        </div>

        <div className="col-md-3">
          <div className="listViewActions">
            <div className="btn-group pull-right">
              <button
                type="button"
                className="btn btn-default"
                disabled={query.page <= 1}
                aria-label={t("LBL_USERS_PREVIOUS")}
                onClick={() => goToPage(query.page - 1)}
              >
                <i className="fa fa-caret-left" aria-hidden="true" />
              </button>
              <div
                ref={jumpRef}
                className={`btn-group${jumpOpen ? " open" : ""}`}
              >
                <button
                  type="button"
                  className="btn btn-default"
                  title={t("LBL_LISTVIEW_PAGE_JUMP")}
                  aria-label={t("LBL_LISTVIEW_PAGE_JUMP")}
                  aria-expanded={jumpOpen}
                  onClick={() => {
                    setJumpPage("");
                    setJumpOpen((v) => !v);
                  }}
                >
                  <i className="fa fa-ellipsis-h icon" aria-hidden="true" />
                </button>
                <ul className="dropdown-menu dropdown-menu-right ul-page-jump">
                  <li>
                    <div className="listview-pagenum">
                      <span>{t("LBL_PAGE")}</span>&nbsp;
                      <strong>{query.page}</strong>&nbsp;
                      <span>{t("LBL_OF")}</span>&nbsp;
                      <strong>{pages}</strong>
                    </div>
                    <form
                      className="listview-pagejump"
                      onSubmit={(e) => {
                        e.preventDefault();
                        const page = Number(jumpPage);
                        if (
                          !Number.isInteger(page) ||
                          page < 1 ||
                          page > pages
                        ) {
                          showCrmNotification("error", "JS_PAGE_NOT_EXIST");
                          return;
                        }
                        if (page === query.page) {
                          showCrmNotification(
                            "alert",
                            "JS_YOU_ARE_IN_PAGE_NUMBER",
                            ` ${page}`,
                          );
                          return;
                        }
                        goToPage(page);
                        setJumpOpen(false);
                      }}
                    >
                      <input
                        type="text"
                        inputMode="numeric"
                        className="listViewPagingInput text-center"
                        placeholder={t("LBL_LISTVIEW_JUMP_TO")}
                        value={jumpPage}
                        aria-label={t("LBL_LISTVIEW_JUMP_TO")}
                        onChange={(e) => setJumpPage(e.target.value.trim())}
                      />
                      &nbsp;
                      <button
                        type="submit"
                        className="btn btn-success ul-page-jump-go text-center"
                      >
                        GO
                      </button>
                    </form>
                  </li>
                </ul>
              </div>
              <button
                type="button"
                className="btn btn-default"
                disabled={query.page >= pages}
                aria-label={t("LBL_USERS_NEXT")}
                onClick={() => goToPage(query.page + 1)}
              >
                <i className="fa fa-caret-right" aria-hidden="true" />
              </button>
            </div>
            <span
              className="pageNumbers pull-right"
              style={{ position: "relative", top: 7 }}
            >
              {/* .pageNumbersText だと updatePagination が「NaN to NaN」に書き換える */}
              <span>
                {total
                  ? `${from} ${t("LBL_to")} ${to} ${t("LBL_OF")} ${total}`
                  : ""}
              </span>
              &nbsp;&nbsp;
            </span>
          </div>
        </div>
      </div>

      <div className="list-content">
        {(notice || error) && (
          <div
            className={`alert alert-${error ? "danger" : (notice?.type ?? "success")} alert-dismissible`}
            role={error || notice?.type === "danger" ? "alert" : "status"}
            style={{ margin: "0 0 8px" }}
          >
            <button
              type="button"
              className="close"
              aria-label={t("LBL_USERS_CLOSE")}
              onClick={() => {
                setNotice(null);
                setError(null);
              }}
            >
              &times;
            </button>
            {t(error ?? notice?.text ?? "")}
            {!error && notice?.details && (
              <>
                <div style={{ marginTop: 4, fontWeight: "bold" }}>
                  {t("LBL_USERS_FAILED")}
                </div>
                <ul style={{ margin: 0, paddingLeft: 18 }}>
                  {notice.details.map((d, i) => (
                    // 同じ文の行が並ぶことがあるので番号を key に
                    <li key={i}>{d}</li>
                  ))}
                </ul>
              </>
            )}
            {!error && notice?.notes && (
              <>
                <div style={{ marginTop: 4, fontWeight: "bold" }}>
                  {t("LBL_USERS_NOT_CHANGED")}
                </div>
                <ul style={{ margin: 0, paddingLeft: 18 }}>
                  {notice.notes.map((d, i) => (
                    <li key={i}>{d}</li>
                  ))}
                </ul>
              </>
            )}
          </div>
        )}

        <UsersListTable
          t={t}
          columns={visibleColumns}
          widthOf={widthOf}
          isWidthSet={isWidthSet}
          sort={query.sort}
          draft={draft}
          showClear={showClear}
          records={records}
          isLoading={isLoading}
          hasLoaded={hasLoaded}
          selectedIds={selected}
          currentUserId={info.current_user_id}
          ownerUserId={info.owner_user_id}
          onToggleSort={(field, order) => {
            if (isSortLimitReached(query.sort, field)) {
              setAlertText(t("LBL_USERS_SORT_LIMIT"));
              return;
            }
            setQuery((prev) => ({
              ...prev,
              sort: toggleSort(prev.sort, field, order),
            }));
          }}
          onRemoveSort={(field) =>
            setQuery((prev) => ({
              ...prev,
              sort: removeSort(prev.sort, field),
            }))
          }
          onDraftChange={onDraftChange}
          onApplySearch={() => applySearch()}
          onClearSearch={clearSearch}
          onToggleRow={toggleRow}
          onTogglePage={togglePage}
          onQuickView={setQuickViewId}
          onDelete={(id) =>
            setDialog({
              kind: "delete-confirm",
              ids: [id],
              permanent:
                records.find((r) => r.id === id)?.status === "Inactive",
            })
          }
          onActivate={(id) =>
            setDialog({ kind: "activate", ids: [id], fromRow: true })
          }
          onResize={onResize}
          onOpenColumns={() => setDialog({ kind: "columns" })}
          createUrl={info.create_url ?? null}
          importUrl={info.import_url ?? null}
        />
      </div>

      {alertText && (
        <AlertDialog
          message={alertText}
          closeLabel={t("LBL_USERS_CLOSE")}
          onClose={() => setAlertText(null)}
        />
      )}
      {dialog?.kind === "delete-confirm" && (
        <DeleteConfirmDialog
          t={t}
          permanent={dialog.permanent}
          onNext={() =>
            setDialog({
              kind: "delete",
              ids: dialog.ids,
              permanent: dialog.permanent,
            })
          }
          onCancel={() => setDialog(null)}
        />
      )}
      {dialog?.kind === "delete" && (
        <DeleteDialog
          ids={dialog.ids}
          info={info}
          t={t}
          permanent={dialog.permanent}
          nameOf={(id) => names.current.get(id) ?? null}
          isProcessing={isProcessing}
          onConfirm={(transferUserId, permanent) =>
            void runDelete(dialog.ids, transferUserId, permanent)
          }
          onCancel={() => setDialog(null)}
        />
      )}
      {dialog?.kind === "activate" && (
        <ActivateDialog
          ids={dialog.ids}
          t={t}
          isProcessing={isProcessing}
          onConfirm={() => void runActivate(dialog.ids, dialog.fromRow)}
          onCancel={() => setDialog(null)}
        />
      )}
      {dialog?.kind === "mass-edit" && (
        <UsersMassEdit
          t={t}
          fields={info.fields}
          blocks={info.blocks}
          isProcessing={isProcessing}
          error={massError && t(massError)}
          onSave={(values) => void runMassEdit(dialog.ids, values)}
          onCancel={() => setDialog(null)}
        />
      )}
      {dialog?.kind === "export" && (
        <UsersExportDialog
          t={t}
          hasSelection={hasSelection}
          onExport={exportList}
          onCancel={() => setDialog(null)}
        />
      )}
      {dialog?.kind === "columns" && (
        <UsersColumnsDialog
          t={t}
          fields={info.fields}
          blocks={info.blocks}
          columns={visibleColumns
            .map((c) => c.name)
            .filter((n) => n !== FIXED_COLUMN)}
          onSave={(columns) => {
            updatePrefs((prev) => ({
              ...prev,
              columns: keepHiddenColumns(columns, prev.columns, (name) =>
                fieldMap.has(name),
              ),
            }));
            setDialog(null);
          }}
          onCancel={() => setDialog(null)}
        />
      )}

      {quickViewId !== null && (
        <UsersQuickView
          recordId={quickViewId}
          query={shownQuery}
          fields={info.fields}
          t={t}
          onNavigate={setQuickViewId}
          onClose={() => setQuickViewId(null)}
        />
      )}
    </div>
  );
};
