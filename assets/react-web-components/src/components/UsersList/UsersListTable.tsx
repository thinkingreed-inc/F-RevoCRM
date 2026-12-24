import React, {
  useCallback,
  useEffect,
  useLayoutEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import type {
  PicklistChip,
  SortCondition,
  UserFieldDef,
  UserListRecord,
  UserSearch,
} from "@/types/userList";
import { cellText, fullName } from "./cellText";
import { CrmSelect } from "./CrmSelect";
import {
  ACTION_COLUMN_WIDTH,
  FIXED_COLUMN,
  MIN_COLUMN_WIDTH,
  fitColumnWidths,
} from "./columns";
import { FloatingMenu, MenuItem } from "./DropdownMenu";
import {
  detailUrl,
  editUrl,
  openChangePassword,
  openChangeUsername,
  roleUrl,
} from "./legacy";
import { formatLabel, sortOrderFromIconClick } from "./listState";
import {
  DateRangeSearch,
  MultiSelectSearch,
  TimeSearch,
} from "./SearchControls";

export interface UsersListTableProps {
  t: (key: string) => string;
  /** 先頭は左に固定する「姓」 */
  columns: UserFieldDef[];
  widthOf: (field: UserFieldDef) => number;
  /** 幅を決めた列か。決めていない列は、余った幅に合わせて広げる */
  isWidthSet: (field: UserFieldDef) => boolean;
  sort: SortCondition[];
  draft: UserSearch;
  /** 検索ボタンの代わりに「クリア」を出す */
  showClear: boolean;
  records: UserListRecord[];
  isLoading: boolean;
  /** 一覧を 1 度でも読めたか。読み込みに失敗しただけなら 0 件の案内を出さない */
  hasLoaded: boolean;
  selectedIds: Set<number>;
  currentUserId: number;
  ownerUserId: number;
  onToggleSort: (field: string, order?: SortCondition["order"]) => void;
  onRemoveSort: (field: string) => void;
  /** すぐには検索しない */
  onDraftChange: (field: string, value: string) => void;
  onApplySearch: () => void;
  onClearSearch: () => void;
  onToggleRow: (id: number, checked: boolean) => void;
  onTogglePage: (checked: boolean) => void;
  onQuickView: (id: number) => void;
  onDelete: (id: number) => void;
  onActivate: (id: number) => void;
  onResize: (field: string, width: number, commit: boolean) => void;
  onOpenColumns: () => void;
  /** 0 件のときのリンク先（出さないときは null） */
  createUrl: string | null;
  importUrl: string | null;
}

const HeaderCell: React.FC<{
  column: UserFieldDef;
  sort: SortCondition[];
  t: (key: string) => string;
  onToggleSort: (field: string, order?: SortCondition["order"]) => void;
  onRemoveSort: (field: string) => void;
}> = ({ column, sort, t, onToggleSort, onRemoveSort }) => {
  const index = sort.findIndex((s) => s.field === column.name);
  const condition = index >= 0 ? sort[index] : null;
  const fixed = column.name === FIXED_COLUMN;
  return (
    <th
      className={fixed ? "fix-title-column ul-name" : undefined}
      style={fixed ? { left: ACTION_COLUMN_WIDTH } : undefined}
      aria-sort={
        condition
          ? condition.order === "ASC"
            ? "ascending"
            : "descending"
          : undefined
      }
    >
      {column.sortable ? (
        <a
          href="#"
          className="listViewContentHeaderValues"
          title={t("LBL_USERS_SORT_HINT")}
          onClick={(e) => {
            e.preventDefault();
            const target = e.target as HTMLElement;
            if (target.tagName === "I" && target.classList.contains("fa")) {
              const rect = target.getBoundingClientRect();
              onToggleSort(
                column.name,
                sortOrderFromIconClick(e.clientY, rect.top, rect.height),
              );
              return;
            }
            onToggleSort(column.name);
          }}
        >
          <i
            className={`fa fa-sort ${
              condition
                ? condition.order === "DESC"
                  ? "fa-sort-desc"
                  : "fa-sort-asc"
                : "customsort"
            }`}
            aria-hidden="true"
          />
          {condition && (
            <span className="badge ul-sort-rank" aria-hidden="true">
              {index + 1}
            </span>
          )}
          &nbsp;{column.label}&nbsp;
        </a>
      ) : (
        <span className="listViewContentHeaderValues">{column.label}</span>
      )}
      {condition && (
        <a
          href="#"
          className="removeSorting"
          title={t("LBL_USERS_REMOVE_SORT")}
          aria-label={`${column.label}: ${t("LBL_USERS_REMOVE_SORT")}`}
          onClick={(e) => {
            e.preventDefault();
            onRemoveSort(column.name);
          }}
        >
          <i className="fa fa-remove" aria-hidden="true" />
        </a>
      )}
    </th>
  );
};

const SearchCell: React.FC<{
  column: UserFieldDef;
  value: string;
  t: (key: string) => string;
  onChange: (field: string, value: string) => void;
  onApply: () => void;
}> = ({ column, value, t, onChange, onApply }) => {
  const fixed = column.name === FIXED_COLUMN;
  const change = (next: string) => onChange(column.name, next);
  let control: React.ReactNode = null;
  if (!column.searchable) {
    control = null;
  } else if (
    column.search_type === "picklist" ||
    column.search_type === "multipicklist"
  ) {
    control = (
      <MultiSelectSearch
        name={column.name}
        label={column.label}
        options={column.options}
        value={value}
        onChange={change}
      />
    );
  } else if (column.search_type === "date") {
    control = (
      <DateRangeSearch
        name={column.name}
        label={column.label}
        value={value}
        onChange={change}
        onApply={onApply}
      />
    );
  } else if (column.search_type === "time") {
    control = (
      <TimeSearch
        name={column.name}
        label={column.label}
        value={value}
        onChange={change}
        onApply={onApply}
      />
    );
  } else if (column.search_type === "checkbox") {
    control = (
      <CrmSelect
        name={column.name}
        className="listSearchContributor"
        value={value}
        options={column.options}
        emptyLabel={t("LBL_SELECT_OPTION")}
        ariaLabel={column.label}
        onChange={change}
      />
    );
  } else {
    control = (
      <input
        type="text"
        className="listSearchContributor inputElement"
        name={column.name}
        value={value}
        aria-label={column.label}
        onChange={(e) => change(e.target.value)}
        onKeyDown={(e) => {
          if (e.key === "Enter") {
            e.preventDefault();
            onApply();
          }
        }}
      />
    );
  }
  return (
    <th
      className={fixed ? "fix-title-column ul-name" : undefined}
      style={fixed ? { left: ACTION_COLUMN_WIDTH } : undefined}
    >
      {control}
    </th>
  );
};

const RowMenu: React.FC<{
  record: UserListRecord;
  t: (key: string) => string;
  isProtected: boolean;
  onDelete: (id: number) => void;
  onActivate: (id: number) => void;
}> = ({ record, t, isProtected, onDelete, onActivate }) => {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const close = () => setAnchor(null);
  const run = (fn: () => void) => () => {
    close();
    fn();
  };
  const isActive = record.status === "Active";
  return (
    <span className={`more dropdown action${anchor ? " open" : ""}`}>
      <span
        className="dropdown-toggle"
        role="button"
        tabIndex={0}
        aria-haspopup="menu"
        aria-expanded={anchor !== null}
        aria-label={`${fullName(record)}: ${t("LBL_USERS_OTHER_ACTIONS")}`}
        onClick={(e) => setAnchor(anchor ? null : e.currentTarget)}
        onKeyDown={(e) => {
          if (e.key === "Enter" || e.key === " ") {
            e.preventDefault();
            setAnchor(anchor ? null : e.currentTarget);
          }
        }}
      >
        <i
          className="fa fa-ellipsis-v icon"
          title={t("LBL_USERS_OTHER_ACTIONS")}
        />
      </span>
      {anchor && (
        <FloatingMenu
          anchor={anchor}
          onClose={close}
          label={t("LBL_USERS_OTHER_ACTIONS")}
        >
          <MenuItem href={detailUrl(record.id)} onSelect={close}>
            {t("LBL_DETAILS")}
          </MenuItem>
          {isActive ? (
            <>
              {record.can_change_username && (
                <MenuItem onSelect={run(() => openChangeUsername(record.id))}>
                  {t("LBL_CHANGE_USERNAME")}
                </MenuItem>
              )}
              <MenuItem onSelect={run(() => openChangePassword(record.id))}>
                {t("LBL_CHANGE_PASSWORD")}
              </MenuItem>
              <MenuItem href={editUrl(record.id)} onSelect={close}>
                {t("LBL_EDIT")}
              </MenuItem>
            </>
          ) : (
            <MenuItem onSelect={run(() => onActivate(record.id))}>
              {t("LBL_RESTORE_USER")}
            </MenuItem>
          )}
          {!isProtected && (
            <MenuItem onSelect={run(() => onDelete(record.id))}>
              {t("LBL_DELETE")}
            </MenuItem>
          )}
        </FloatingMenu>
      )}
    </span>
  );
};

const PicklistChips: React.FC<{ chips: PicklistChip[] }> = ({ chips }) => (
  <>
    {chips.map((chip, i) => (
      <React.Fragment key={i}>
        {i > 0 && ", "}
        <span
          className="picklist-color"
          style={
            chip.color
              ? { backgroundColor: chip.color, color: chip.text_color }
              : undefined
          }
        >
          {chip.label}
        </span>
      </React.Fragment>
    ))}
  </>
);

const ValueCell: React.FC<{
  record: UserListRecord;
  column: UserFieldDef;
}> = ({ record, column }) => {
  const text = cellText(record, column.name);
  const fixed = column.name === FIXED_COLUMN;
  const chips = record.colors?.[column.name];
  let content: React.ReactNode = text;
  if (chips && chips.length > 0) {
    content = <PicklistChips chips={chips} />;
  }
  if (fixed) {
    content = (
      <>
        <div className="userIconDiv">
          {record.image_url ? (
            <img src={record.image_url} alt="" />
          ) : (
            <i className="fa fa-user userDefaultIcon" aria-hidden="true" />
          )}
        </div>
        <a href={detailUrl(record.id)}>{text}</a>
      </>
    );
  } else if (column.name === "first_name") {
    content = <a href={detailUrl(record.id)}>{text}</a>;
  } else if (column.type === "email" && text) {
    content = (
      <a className="emailField" href={`mailto:${text}`}>
        {text}
      </a>
    );
  } else if (column.name === "roleid" && record.roleid) {
    content = <a href={roleUrl(record.roleid)}>{text}</a>;
  } else if (column.type === "image") {
    content = record.image_url ? (
      <img className="ul-image" src={record.image_url} alt="" />
    ) : null;
  }
  return (
    <td
      className={`listViewEntryValue${fixed ? " fix-data-column ul-name" : ""}`}
      style={fixed ? { left: ACTION_COLUMN_WIDTH } : undefined}
      title={text || undefined}
      data-field={column.name}
    >
      <span className="fieldValue">
        <span className="value">{content}</span>
      </span>
    </td>
  );
};

/** 列幅の取っ手（表の高さいっぱい） */
const ResizeLayer: React.FC<{
  columns: UserFieldDef[];
  widthOf: (field: UserFieldDef) => number;
  width: number;
  height: number;
  /** スクロール位置はここだけで持つ（表全体を描き直さない） */
  scrollRef: React.RefObject<HTMLDivElement | null>;
  t: (key: string) => string;
  onResize: (field: string, width: number, commit: boolean) => void;
  onDragStart: (field: string) => void;
  onDragEnd: () => void;
}> = ({
  columns,
  widthOf,
  width,
  height,
  scrollRef,
  t,
  onResize,
  onDragStart,
  onDragEnd,
}) => {
  const [scrollLeft, setScrollLeft] = useState(0);
  useEffect(() => {
    const box = scrollRef.current;
    if (!box) return;
    const onScroll = () => setScrollLeft(box.scrollLeft);
    box.addEventListener("scroll", onScroll, { passive: true });
    return () => box.removeEventListener("scroll", onScroll);
  }, [scrollRef]);
  const [dragging, setDragging] = useState<string | null>(null);
  let x = ACTION_COLUMN_WIDTH;

  const startResize = (
    e: React.PointerEvent<HTMLSpanElement>,
    column: UserFieldDef,
  ) => {
    e.preventDefault();
    e.stopPropagation();
    const handle = e.currentTarget;
    const startX = e.clientX;
    const startWidth = widthOf(column);
    handle.setPointerCapture?.(e.pointerId);
    setDragging(column.name);
    onDragStart(column.name);
    // 広げて見せていた幅から始める（決めた幅になるので、それ以上は広げない）
    const widthAt = (clientX: number) =>
      Math.max(MIN_COLUMN_WIDTH, Math.round(startWidth + clientX - startX));
    // 押しただけでは幅を決めない（画面の幅に合わせて広がるまま）
    let moved = false;
    // pointercancel でも後片付けし、最後の位置の幅で確定する
    let lastX = startX;
    const onMove = (ev: PointerEvent) => {
      lastX = ev.clientX;
      if (!moved && ev.clientX === startX) return;
      moved = true;
      onResize(column.name, widthAt(ev.clientX), false);
    };
    const onEnd = (ev: PointerEvent) => {
      handle.removeEventListener("pointermove", onMove);
      handle.removeEventListener("pointerup", onEnd);
      handle.removeEventListener("pointercancel", onEnd);
      setDragging(null);
      onDragEnd();
      const endX = ev.type === "pointercancel" ? lastX : ev.clientX;
      if (!moved && endX === startX) return;
      onResize(column.name, widthAt(endX), true);
    };
    handle.addEventListener("pointermove", onMove);
    handle.addEventListener("pointerup", onEnd);
    handle.addEventListener("pointercancel", onEnd);
  };

  // 固定列の下に入った境目は出さない（固定列の上に取っ手が乗ってしまう）
  const fixedColumn = columns.find((c) => c.name === FIXED_COLUMN);
  const fixedRight =
    ACTION_COLUMN_WIDTH + (fixedColumn ? widthOf(fixedColumn) : 0);

  return (
    <div className="ul-rz-layer" style={{ width, height }}>
      {columns.map((c) => {
        x += widthOf(c);
        const isFixed = c.name === FIXED_COLUMN;
        if (!isFixed && x - scrollLeft < fixedRight + 4) return null;
        // 「姓」の境目は横スクロールしても列と一緒にとどめる
        const left = x - 4 + (isFixed ? scrollLeft : 0);
        return (
          <span
            key={c.name}
            role="separator"
            aria-orientation="vertical"
            aria-label={`${c.label}: ${t("LBL_USERS_RESIZE")}`}
            title={t("LBL_USERS_RESIZE")}
            className={`ul-rz${dragging === c.name ? " ul-drag" : ""}`}
            style={{ left }}
            onPointerDown={(e) => startResize(e, c)}
          />
        );
      })}
    </div>
  );
};

export const UsersListTable: React.FC<UsersListTableProps> = (props) => {
  const {
    t,
    columns,
    widthOf: baseWidthOf,
    isWidthSet,
    sort,
    draft,
    showClear,
    records,
    isLoading,
    hasLoaded,
    selectedIds,
    currentUserId,
    ownerUserId,
  } = props;
  const scrollRef = useRef<HTMLDivElement>(null);
  const tableRef = useRef<HTMLTableElement>(null);
  const mainCheckRef = useRef<HTMLInputElement>(null);
  const [tableHeight, setTableHeight] = useState(0);
  // 0 件の文の中央寄せと、列を右端まで広げるのに使う
  const [viewWidth, setViewWidth] = useState(0);
  // ドラッグ中はほかの列を止める（左の列まで広がって境目が指からずれるため）
  const [frozen, setFrozen] = useState<{
    field: string;
    widths: Map<string, number>;
  } | null>(null);

  const fitted = useMemo(
    () =>
      fitColumnWidths(
        columns,
        baseWidthOf,
        (c) => c.name !== FIXED_COLUMN && !isWidthSet(c),
        // 最後の列の取っ手が右に半分（4px）はみ出し、横スクロールが出ないように
        viewWidth - ACTION_COLUMN_WIDTH - 4,
      ),
    [columns, baseWidthOf, isWidthSet, viewWidth],
  );
  const widthOf = useCallback(
    (c: UserFieldDef) =>
      (frozen && c.name !== frozen.field
        ? frozen.widths.get(c.name)
        : undefined) ??
      fitted.get(c.name) ??
      baseWidthOf(c),
    [frozen, fitted, baseWidthOf],
  );

  const tableWidth =
    ACTION_COLUMN_WIDTH + columns.reduce((sum, c) => sum + widthOf(c), 0);
  const pageSelectedCount = records.filter((r) => selectedIds.has(r.id)).length;
  const pageAllSelected =
    records.length > 0 && pageSelectedCount === records.length;

  useLayoutEffect(() => {
    if (mainCheckRef.current) {
      mainCheckRef.current.indeterminate =
        pageSelectedCount > 0 && !pageAllSelected;
    }
  });

  useLayoutEffect(() => {
    const table = tableRef.current;
    const box = scrollRef.current;
    if (!table || !box) return;
    const measure = () => {
      setTableHeight(table.offsetHeight);
      setViewWidth(box.clientWidth);
    };
    measure();
    if (typeof ResizeObserver === "undefined") return;
    const observer = new ResizeObserver(measure);
    observer.observe(table);
    observer.observe(box);
    return () => observer.disconnect();
  }, []);

  const onRowClick = (e: React.MouseEvent<HTMLTableRowElement>, id: number) => {
    const target = e.target as HTMLElement;
    // ︙ メニュー（ポータル）のクリックも React では行まで届くので無視する
    if (!e.currentTarget.contains(target)) return;
    // 先頭の列は余白のクリックも無視する
    if (
      target.closest(
        "a, button, input, select, textarea, td.listViewRecordActions",
      )
    )
      return;
    if (window.getSelection()?.toString()) return;
    window.location.href = detailUrl(id);
  };

  return (
    <div ref={scrollRef} className="table-container ul-scroll">
      <table
        ref={tableRef}
        className={`table listview-table ul-table${records.length === 0 ? " listview-table-norecords" : ""}`}
        // 列の合計が狭いときは最後の dummy 列で右端まで広げる
        style={{ width: "100%", minWidth: tableWidth }}
      >
        <colgroup>
          <col style={{ width: ACTION_COLUMN_WIDTH }} />
          {columns.map((c) => (
            <col key={c.name} style={{ width: widthOf(c) }} />
          ))}
          <col />
        </colgroup>
        <thead>
          <tr className="listViewContentHeader">
            <th className="fix-title-column">
              <div className="table-actions">
                <div className="dropdown" style={{ float: "left" }}>
                  <span className="input">
                    <input
                      ref={mainCheckRef}
                      className="listViewEntriesMainCheckBox"
                      type="checkbox"
                      checked={pageAllSelected}
                      disabled={records.length === 0}
                      onChange={(e) => props.onTogglePage(e.target.checked)}
                      title={t("LBL_USERS_SELECT_PAGE")}
                      aria-label={t("LBL_USERS_SELECT_PAGE")}
                    />
                  </span>
                </div>
                <div style={{ float: "left", marginLeft: 10 }}>
                  <div
                    className="listColumnFilter"
                    role="button"
                    tabIndex={0}
                    title={t("LBL_CLICK_HERE_TO_MANAGE_LIST_COLUMNS")}
                    aria-label={t("LBL_CONFIG_COLUMNS")}
                    style={{ cursor: "pointer" }}
                    onClick={props.onOpenColumns}
                    onKeyDown={(e) => {
                      if (e.key === "Enter" || e.key === " ") {
                        e.preventDefault();
                        props.onOpenColumns();
                      }
                    }}
                  >
                    <i className="fa fa-th-large" aria-hidden="true" />
                  </div>
                </div>
              </div>
            </th>
            {columns.map((c) => (
              <HeaderCell
                key={c.name}
                column={c}
                sort={sort}
                t={t}
                onToggleSort={props.onToggleSort}
                onRemoveSort={props.onRemoveSort}
              />
            ))}
            <th className="dummy" aria-hidden="true" />
          </tr>
          <tr className="searchRow listViewSearchContainer">
            <th className="inline-search-btn fix-title-column">
              <div className="table-actions">
                {showClear ? (
                  <button
                    type="button"
                    className="searchAndClearButton t-btn-sm btn btn-danger"
                    onClick={props.onClearSearch}
                  >
                    <i className="fa fa-close" aria-hidden="true" />
                    &nbsp;{t("LBL_CLEAR")}
                  </button>
                ) : (
                  <button
                    type="button"
                    className="btn btn-success btn-sm"
                    onClick={props.onApplySearch}
                  >
                    <i className="fa fa-search" aria-hidden="true" /> &nbsp;
                    <span className="s2-btn-text">{t("LBL_SEARCH")}</span>
                  </button>
                )}
              </div>
            </th>
            {columns.map((c) => (
              <SearchCell
                key={c.name}
                column={c}
                value={draft[c.name] ?? ""}
                t={t}
                onChange={props.onDraftChange}
                onApply={props.onApplySearch}
              />
            ))}
            <th className="dummy" aria-hidden="true" />
          </tr>
        </thead>
        <tbody className={`overflow-y${isLoading ? " ul-loading" : ""}`}>
          {records.map((record) => {
            const selected = selectedIds.has(record.id);
            const name = fullName(record);
            const isProtected =
              record.id === currentUserId || record.id === ownerUserId;
            return (
              <tr
                key={record.id}
                className="listViewEntries"
                data-id={record.id}
                onClick={(e) => onRowClick(e, record.id)}
              >
                <td className="listViewRecordActions fix-data-column">
                  <div className="table-actions">
                    <span className="input">
                      <input
                        type="checkbox"
                        className="listViewEntriesCheckBox"
                        checked={selected}
                        onChange={(e) =>
                          props.onToggleRow(record.id, e.target.checked)
                        }
                        aria-label={formatLabel(t("LBL_USERS_SELECT_ROW"), {
                          name,
                        })}
                      />
                    </span>
                    <span>
                      <a
                        href="#"
                        className="quickView fa fa-eye icon action"
                        title={t("LBL_QUICK_VIEW")}
                        aria-label={`${name}: ${t("LBL_QUICK_VIEW")}`}
                        onClick={(e) => {
                          e.preventDefault();
                          props.onQuickView(record.id);
                        }}
                      />
                    </span>
                    <RowMenu
                      record={record}
                      t={t}
                      isProtected={isProtected}
                      onDelete={props.onDelete}
                      onActivate={props.onActivate}
                    />
                  </div>
                </td>
                {columns.map((c) => (
                  <ValueCell key={c.name} record={record} column={c} />
                ))}
                <td className="dummy" />
              </tr>
            );
          })}
          {hasLoaded && !isLoading && records.length === 0 && (
            <tr className="emptyRecordsDiv ul-empty">
              <td colSpan={columns.length + 2}>
                <div
                  className="emptyRecordsContent ul-empty-inner"
                  // セルは画面外まで続くので、見えている幅の中央に出す
                  style={viewWidth > 0 ? { width: viewWidth } : undefined}
                >
                  <center>
                    {t("LBL_USERS_NOT_FOUND")}
                    {props.createUrl && (
                      <>
                        {" "}
                        <a style={{ color: "blue" }} href={props.createUrl}>
                          {t("LBL_CREATE")}
                        </a>
                        {props.importUrl && (
                          <>
                            {" "}
                            {t("LBL_OR")}{" "}
                            <a style={{ color: "blue" }} href={props.importUrl}>
                              {t("LBL_IMPORT")}
                            </a>
                          </>
                        )}
                      </>
                    )}
                  </center>
                </div>
              </td>
            </tr>
          )}
        </tbody>
      </table>
      <ResizeLayer
        columns={columns}
        widthOf={widthOf}
        width={tableWidth}
        height={tableHeight}
        scrollRef={scrollRef}
        t={t}
        onResize={props.onResize}
        onDragStart={(field) =>
          setFrozen({
            field,
            widths: new Map(columns.map((c) => [c.name, widthOf(c)])),
          })
        }
        onDragEnd={() => setFrozen(null)}
      />
    </div>
  );
};
