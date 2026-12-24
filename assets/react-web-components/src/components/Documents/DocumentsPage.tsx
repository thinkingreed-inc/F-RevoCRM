import React, {
  useState,
  useCallback,
  useRef,
  useEffect,
  useMemo,
} from "react";
import { LayoutGrid, List, PanelLeft, type LucideIcon } from "lucide-react";
import type {
  SortConfig,
  FilterType,
  DocumentRecord,
  ViewMode,
  Folder,
  DocumentDetail,
} from "./types/documents";
import { DocumentsFolderTree } from "./DocumentsFolderTree";
import { DocumentsListView } from "./DocumentsListView";
import { DocumentsBulkActionBar } from "./DocumentsBulkActionBar";
import {
  buildListUrl,
  isSameListUrlState,
  parseListUrlState,
  type DocumentsListUrlState,
} from "./utils/listUrlState";
import { DocumentsGridView } from "./DocumentsGridView";
import { DocumentsPreviewView } from "./DocumentsPreviewView";
import { FolderDialog } from "./FolderDialog";
import { DocumentDetailModal } from "./DocumentDetailModal";
import { DocumentCreateEditModal } from "./DocumentCreateEditModal";
import { useDocumentsList } from "./hooks/useDocumentsList";
import { useDocumentDetail } from "./hooks/useDocumentDetail";
import { useFolderTree } from "./hooks/useFolderTree";
import { useViewMode } from "./hooks/useViewMode";
import { useFileUpload } from "./hooks/useFileUpload";
import { deleteDocument } from "./utils/deleteDocument";
import {
  UploadProgressBar,
  DuplicateConfirmDialog,
} from "./DocumentsUploadStatus";
import { TranslationProvider } from "../../contexts/TranslationContext";
import { useOptionalTranslation } from "../../hooks/useTranslation";

interface DocumentsPageProps {
  folderId?: number;
  userId?: string;
  initialViewMode?: string;
  /** 1ファイルあたりの最大アップロードサイズ（バイト）。テンプレートから渡される */
  maxUploadSize?: number;
}

const VIEW_MODE_ICONS: Record<ViewMode, LucideIcon> = {
  list: List,
  grid: LayoutGrid,
  preview: PanelLeft,
};

/** ツールバーに並ぶ操作要素の高さ。検索欄・フィルター・表示切替・追加ボタンをこれで揃える */
const TOOLBAR_CONTROL_HEIGHT = 30;

interface ToolbarSelectOption {
  value: string;
  label: string;
}

interface ToolbarSelectProps {
  value: string;
  options: ToolbarSelectOption[];
  onChange: (value: string) => void;
  /** 先頭の値に何も選ばれていないとき、意味が伝わらないセレクト用の補足 */
  label?: string;
}

/** ツールバー用の高さを揃えたセレクト（電帳法フィルターで使う） */
function ToolbarSelect({
  value,
  options,
  onChange,
  label,
}: ToolbarSelectProps) {
  return (
    <select
      aria-label={label}
      title={label}
      value={value}
      onChange={(e) => onChange(e.target.value)}
      style={{
        height: TOOLBAR_CONTROL_HEIGHT,
        margin: 0,
        padding: "0 4px",
        border: "1px solid #E2E8F0",
        borderRadius: 4,
        fontSize: 12,
        color: "#4A5568",
        backgroundColor: "#fff",
        boxSizing: "border-box",
      }}
    >
      {options.map((option) => (
        <option key={option.value} value={option.value}>
          {option.label}
        </option>
      ))}
    </select>
  );
}

function getCsrfToken(): { name: string; value: string } | null {
  const csrfName = (window as any).csrfMagicName;
  const csrfToken = (window as any).csrfMagicToken;
  if (csrfName && csrfToken) {
    return { name: csrfName, value: csrfToken };
  }
  return null;
}

// スマホ判定用フック
function useIsMobile(breakpoint = 768) {
  const [isMobile, setIsMobile] = useState(window.innerWidth <= breakpoint);
  useEffect(() => {
    const handler = () => setIsMobile(window.innerWidth <= breakpoint);
    window.addEventListener("resize", handler);
    return () => window.removeEventListener("resize", handler);
  }, [breakpoint]);
  return isMobile;
}

export const DocumentsPage: React.FC<DocumentsPageProps> = (props) => (
  <TranslationProvider module="Documents">
    <DocumentsPageInner {...props} />
  </TranslationProvider>
);

const DocumentsPageInner: React.FC<DocumentsPageProps> = ({
  folderId: initialFolderId,
  initialViewMode,
  maxUploadSize,
}) => {
  const { t } = useOptionalTranslation();
  const { viewMode, setViewMode } = useViewMode(initialViewMode);
  const isMobile = useIsMobile();
  const [mobileDrawerOpen, setMobileDrawerOpen] = useState(false);
  // フォルダ・ページ・絞り込み・検索はURLに反映し、ブラウザの戻る／進むで復元する
  const initialUrlState = useMemo<DocumentsListUrlState>(
    () =>
      parseListUrlState(window.location.search, {
        folderId: initialFolderId || "all",
        page: 1,
        filterType: "all",
        searchKeyword: "",
      }),
    // 初回のみ評価する（以降は state を正とする）
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [],
  );
  const [selectedFolderId, setSelectedFolderId] = useState<number | "all">(
    initialUrlState.folderId,
  );
  const [filterType, setFilterType] = useState<FilterType>(
    initialUrlState.filterType,
  );
  const [page, setPage] = useState(initialUrlState.page);
  // 一括操作で選択中のドキュメント
  const [selectedIds, setSelectedIds] = useState<number[]>([]);
  const [bulkMessage, setBulkMessage] = useState<string | null>(null);
  const [sort, setSort] = useState<SortConfig>({
    field: "modifiedtime",
    order: "DESC",
  });
  const [searchKeyword, setSearchKeyword] = useState(
    initialUrlState.searchKeyword,
  );
  const [searchInput, setSearchInput] = useState(initialUrlState.searchKeyword);
  const searchDebounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

  // 電帳法フィルター
  const [complianceFilter, setComplianceFilter] = useState(false);
  const [complianceCategoryFilter, setComplianceCategoryFilter] = useState("");
  const [complianceStatusFilter, setComplianceStatusFilter] = useState("");
  const [unrealatedFilter, setUnrelatedFilter] = useState("");
  const [deadlineStatusFilter, setDeadlineStatusFilter] = useState("");

  const {
    folders,
    totalCount,
    starredCount,
    isAdmin: isFolderAdmin,
    currentUserId,
    reload: reloadFolders,
  } = useFolderTree();

  const {
    records,
    total,
    isLoading,
    reload: reloadList,
  } = useDocumentsList({
    folderId: selectedFolderId,
    filterType,
    searchKeyword,
    sort,
    page,
    pageLimit: 20,
    complianceFilter,
    documentCategory: complianceCategoryFilter,
    complianceStatus: complianceStatusFilter,
    hasRelatedRecord: unrealatedFilter,
    inputDeadlineStatus: deadlineStatusFilter,
  });

  // 検索入力のdebounce
  // 初回描画では実行しない（URLで指定されたページを1ページ目に戻してしまうため）
  const isFirstSearchRef = useRef(true);
  useEffect(() => {
    if (isFirstSearchRef.current) {
      isFirstSearchRef.current = false;
      return;
    }
    if (searchDebounceRef.current) {
      clearTimeout(searchDebounceRef.current);
    }
    searchDebounceRef.current = setTimeout(() => {
      setSearchKeyword(searchInput);
      setPage(1);
    }, 300);
    return () => {
      if (searchDebounceRef.current) clearTimeout(searchDebounceRef.current);
    };
  }, [searchInput]);

  // フォルダダイアログ
  const [folderDialogOpen, setFolderDialogOpen] = useState(false);
  const [folderDialogMode, setFolderDialogMode] = useState<"create" | "edit">(
    "create",
  );
  const [folderDialogParentId, setFolderDialogParentId] = useState(0);
  const [folderDialogTarget, setFolderDialogTarget] = useState<Folder | null>(
    null,
  );

  // 詳細モーダル
  const [detailModalRecordId, setDetailModalRecordId] = useState<number | null>(
    null,
  );
  const {
    document: detailDocument,
    isLoading: detailLoading,
    reload: reloadDetail,
  } = useDocumentDetail(detailModalRecordId);

  // 登録/編集モーダル
  const [createEditModalOpen, setCreateEditModalOpen] = useState(false);
  const [createEditMode, setCreateEditMode] = useState<"create" | "edit">(
    "create",
  );
  const [editTargetDoc, setEditTargetDoc] = useState<DocumentDetail | null>(
    null,
  );

  // D&D
  const [isDragging, setIsDragging] = useState(false);
  const dragCountRef = useRef(0);
  const {
    isUploading,
    uploadProgress,
    error: uploadError,
    errorArgs: uploadErrorArgs,
    duplicatePrompt,
    respondDuplicate,
    cancel: cancelUpload,
    uploadDrop,
  } = useFileUpload(() => {
    reloadList();
    reloadFolders();
  });

  const handleDragEnter = useCallback((e: React.DragEvent) => {
    e.preventDefault();
    dragCountRef.current++;
    if (dragCountRef.current === 1) setIsDragging(true);
  }, []);

  const handleDragLeave = useCallback((e: React.DragEvent) => {
    e.preventDefault();
    dragCountRef.current--;
    if (dragCountRef.current === 0) setIsDragging(false);
  }, []);

  const handleDragOver = useCallback((e: React.DragEvent) => {
    e.preventDefault();
  }, []);

  const handleDrop = useCallback(
    (e: React.DragEvent) => {
      e.preventDefault();
      dragCountRef.current = 0;
      setIsDragging(false);
      // フォルダのドロップは dataTransfer.items から階層をたどる
      const targetFolder =
        typeof selectedFolderId === "number" ? selectedFolderId : 1;
      uploadDrop(e.dataTransfer, targetFolder);
    },
    [uploadDrop, selectedFolderId],
  );

  // 一覧の対象そのものが変わったら選択を解除する（別の絞り込みの内容を操作しないため）。
  // 電帳法フィルターも一覧の対象を変えるので同じ扱いにする。
  // ページ送りでは解除しない（ページをまたいで選択できるようにする）
  useEffect(() => {
    setSelectedIds([]);
  }, [
    selectedFolderId,
    searchKeyword,
    filterType,
    complianceFilter,
    complianceCategoryFilter,
    complianceStatusFilter,
    unrealatedFilter,
    deadlineStatusFilter,
  ]);

  // 表示状態をURLへ反映する（戻る／進むで前の状態に戻れるようにする）
  const urlState = useMemo<DocumentsListUrlState>(
    () => ({ folderId: selectedFolderId, page, filterType, searchKeyword }),
    [selectedFolderId, page, filterType, searchKeyword],
  );
  // 検索キーワードだけの変化は履歴を増やさない（入力のたびに戻る操作が必要になるため）
  const previousUrlStateRef = useRef<DocumentsListUrlState>(urlState);

  useEffect(() => {
    const url = buildListUrl(
      window.location.search,
      urlState,
      window.location.pathname,
    );
    const current = `${window.location.pathname}${window.location.search}`;
    if (url === current) {
      previousUrlStateRef.current = urlState;
      return;
    }

    const previous = previousUrlStateRef.current;
    const onlyKeywordChanged =
      previous.folderId === urlState.folderId &&
      previous.page === urlState.page &&
      previous.filterType === urlState.filterType;
    previousUrlStateRef.current = urlState;

    if (onlyKeywordChanged) {
      window.history.replaceState(null, "", url);
    } else {
      window.history.pushState(null, "", url);
    }
  }, [urlState]);

  // 戻る／進むでURLの状態に戻す
  useEffect(() => {
    const handlePopState = () => {
      const restored = parseListUrlState(window.location.search, {
        folderId: initialFolderId || "all",
        page: 1,
        filterType: "all",
        searchKeyword: "",
      });
      if (isSameListUrlState(restored, previousUrlStateRef.current)) {
        return;
      }
      previousUrlStateRef.current = restored;
      setSelectedFolderId(restored.folderId);
      setFilterType(restored.filterType);
      setPage(restored.page);
      setSearchKeyword(restored.searchKeyword);
      setSearchInput(restored.searchKeyword);
    };
    window.addEventListener("popstate", handlePopState);
    return () => window.removeEventListener("popstate", handlePopState);
  }, [initialFolderId]);

  const handleFolderSelect = useCallback((id: number | "all") => {
    setSelectedFolderId(id);
    setPage(1);
  }, []);

  const handleFilterTypeChange = useCallback((type: FilterType) => {
    setFilterType(type);
    setPage(1);
  }, []);

  const handleRecordClick = useCallback(
    (record: DocumentRecord) => {
      if (viewMode !== "preview") {
        setDetailModalRecordId(record.id);
      }
    },
    [viewMode],
  );

  const handleSortChange = useCallback((newSort: SortConfig) => {
    setSort(newSort);
    setPage(1);
  }, []);

  // フォルダ操作
  const handleFolderCreate = useCallback((parentId: number) => {
    setFolderDialogMode("create");
    setFolderDialogParentId(parentId);
    setFolderDialogTarget(null);
    setFolderDialogOpen(true);
  }, []);

  const handleFolderEdit = useCallback((folder: Folder) => {
    setFolderDialogMode("edit");
    setFolderDialogParentId(folder.parent_id);
    setFolderDialogTarget(folder);
    setFolderDialogOpen(true);
  }, []);

  const handleFolderSave = useCallback(
    async (data: {
      foldername: string;
      folderdesc: string;
      parent_folderid: number;
      savemode?: string;
      folderid?: number;
      permissions?: string;
    }) => {
      const csrf = getCsrfToken();
      const bodyParams = new URLSearchParams();
      if (csrf) bodyParams.append(csrf.name, csrf.value);
      bodyParams.append("module", "Documents");
      bodyParams.append("api", "FolderAPI");
      bodyParams.append("mode", "save");
      bodyParams.append("foldername", data.foldername);
      bodyParams.append("folderdesc", data.folderdesc);
      bodyParams.append("parent_folderid", String(data.parent_folderid));
      if (data.savemode) bodyParams.append("savemode", data.savemode);
      if (data.folderid) bodyParams.append("folderid", String(data.folderid));
      // 新規作成は権限を同梱する（作成前はフォルダIDが無いため）
      if (data.permissions) bodyParams.append("permissions", data.permissions);

      try {
        const response = await fetch("index.php", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/x-www-form-urlencoded",
          },
          body: bodyParams.toString(),
        });
        const result = await response.json();
        if (result.error) {
          alert(result.error.message || t("LBL_FOLDER_SAVE_FAILED"));
          return;
        }
        setFolderDialogOpen(false);
        reloadFolders();
        reloadList();
      } catch {
        alert(t("LBL_FOLDER_SAVE_FAILED"));
      }
    },
    [reloadFolders, reloadList, t],
  );

  const handleFolderDelete = useCallback(
    async (folderId: number) => {
      const csrf = getCsrfToken();
      const bodyParams = new URLSearchParams();
      if (csrf) bodyParams.append(csrf.name, csrf.value);
      bodyParams.append("module", "Documents");
      bodyParams.append("api", "FolderAPI");
      bodyParams.append("mode", "delete");
      bodyParams.append("folderid", String(folderId));

      try {
        const response = await fetch("index.php", {
          method: "POST",
          credentials: "same-origin",
          headers: {
            Accept: "application/json",
            "Content-Type": "application/x-www-form-urlencoded",
          },
          body: bodyParams.toString(),
        });
        const result = await response.json();
        if (result.error) {
          alert(result.error.message || t("LBL_FOLDER_DELETE_FAILED"));
          return;
        }
        setFolderDialogOpen(false);
        if (selectedFolderId === folderId) {
          setSelectedFolderId("all");
        }
        reloadFolders();
        reloadList();
      } catch {
        alert(t("LBL_FOLDER_DELETE_FAILED"));
      }
    },
    [selectedFolderId, reloadFolders, reloadList, t],
  );

  // パンくずリスト
  const selectedFolder = folders.find((f) => f.id === selectedFolderId);
  const getBreadcrumb = (): { id: number; name: string }[] => {
    if (selectedFolderId === "all") return [];
    const path: { id: number; name: string }[] = [];
    let current = folders.find((f) => f.id === selectedFolderId);
    while (current) {
      path.unshift({ id: current.id, name: current.name });
      current =
        current.parent_id > 0
          ? folders.find((f) => f.id === current!.parent_id)
          : undefined;
    }
    return path;
  };
  const breadcrumb = getBreadcrumb();

  const viewModeTitles: Record<string, string> = {
    list: t("LBL_VIEW_LIST"),
    grid: t("LBL_VIEW_GRID"),
    preview: t("LBL_VIEW_PREVIEW"),
  };

  return (
    <div
      style={{
        display: "flex",
        flexDirection: "column",
        height: "calc(100vh - 120px)",
        backgroundColor: "#fff",
      }}
      onDragEnter={handleDragEnter}
      onDragLeave={handleDragLeave}
      onDragOver={handleDragOver}
      onDrop={handleDrop}
    >
      {/* ツールバー */}
      <div
        style={{
          display: "flex",
          alignItems: "center",
          gap: isMobile ? 6 : 8,
          padding: isMobile ? "4px 8px" : "8px 16px",
          borderBottom: "1px solid #E2E8F0",
        }}
      >
        {/* スマホ: フォルダドロワー開閉ボタン */}
        {isMobile && (
          <button
            onClick={() => setMobileDrawerOpen(!mobileDrawerOpen)}
            style={{
              border: "none",
              background: "none",
              cursor: "pointer",
              fontSize: 18,
              padding: "2px 4px",
              color: "#4A5568",
              lineHeight: 1,
              flexShrink: 0,
            }}
          >
            ≡
          </button>
        )}

        {/* PC: パンくず */}
        {!isMobile && (
          <div
            style={{
              display: "flex",
              alignItems: "center",
              gap: 4,
              fontSize: 13,
              color: "#718096",
              flex: 1,
              overflow: "hidden",
            }}
          >
            <span
              onClick={() => {
                handleFolderSelect("all");
                handleFilterTypeChange("all");
              }}
              style={{ cursor: "pointer", color: "#4299E1" }}
            >
              {t("LBL_DOCUMENTS")}
            </span>
            {breadcrumb.map((item) => (
              <React.Fragment key={item.id}>
                <span style={{ color: "#CBD5E0" }}>&gt;</span>
                <span
                  onClick={() => handleFolderSelect(item.id)}
                  style={{
                    cursor: "pointer",
                    color: item.id === selectedFolderId ? "#2D3748" : "#4299E1",
                    fontWeight: item.id === selectedFolderId ? 600 : 400,
                  }}
                >
                  {item.name}
                </span>
              </React.Fragment>
            ))}
            {filterType === "starred" && (
              <>
                <span style={{ color: "#CBD5E0" }}>&gt;</span>
                <span style={{ fontWeight: 600 }}>{t("LBL_STARRED")}</span>
              </>
            )}
          </div>
        )}

        {/* 全文検索バー */}
        <div
          style={{
            position: "relative",
            flex: isMobile ? 1 : "0 1 300px",
            minWidth: isMobile ? 0 : 200,
            maxWidth: isMobile ? undefined : 360,
          }}
        >
          <input
            data-testid="documents-search-input"
            type="text"
            value={searchInput}
            onChange={(e) => setSearchInput(e.target.value)}
            onKeyDown={(e) => {
              if (e.key === "Enter") {
                if (searchDebounceRef.current)
                  clearTimeout(searchDebounceRef.current);
                setSearchKeyword(searchInput);
                setPage(1);
              }
            }}
            placeholder={t("LBL_SEARCH_DOCUMENTS")}
            style={{
              width: "100%",
              height: TOOLBAR_CONTROL_HEIGHT,
              margin: 0,
              padding: "0 30px 0 28px",
              border: "1px solid #E2E8F0",
              borderRadius: 4,
              fontSize: 13,
              outline: "none",
              boxSizing: "border-box",
            }}
          />
          <svg
            width="14"
            height="14"
            viewBox="0 0 24 24"
            fill="none"
            stroke="#A0AEC0"
            strokeWidth="2"
            strokeLinecap="round"
            strokeLinejoin="round"
            style={{
              position: "absolute",
              left: 8,
              top: "50%",
              transform: "translateY(-50%)",
              pointerEvents: "none",
            }}
          >
            <circle cx="11" cy="11" r="8" />
            <line x1="21" y1="21" x2="16.65" y2="16.65" />
          </svg>
          {searchInput && (
            <button
              onClick={() => {
                setSearchInput("");
                setSearchKeyword("");
                setPage(1);
              }}
              style={{
                position: "absolute",
                right: 6,
                top: "50%",
                transform: "translateY(-50%)",
                border: "none",
                background: "none",
                cursor: "pointer",
                fontSize: 14,
                color: "#A0AEC0",
                padding: "0 2px",
                lineHeight: 1,
              }}
            >
              ×
            </button>
          )}
        </div>

        {/* 電帳法フィルター（PCのみ） */}
        {!isMobile && (
          <div style={{ display: "flex", alignItems: "center", gap: 4 }}>
            <label
              style={{
                display: "flex",
                alignItems: "center",
                gap: 4,
                height: TOOLBAR_CONTROL_HEIGHT,
                margin: 0,
                fontSize: 12,
                fontWeight: "normal",
                lineHeight: 1,
                color: "#718096",
                cursor: "pointer",
                whiteSpace: "nowrap",
              }}
            >
              <input
                type="checkbox"
                checked={complianceFilter}
                onChange={(e) => {
                  setComplianceFilter(e.target.checked);
                  if (!e.target.checked) {
                    setComplianceCategoryFilter("");
                    setComplianceStatusFilter("");
                    setUnrelatedFilter("");
                    setDeadlineStatusFilter("");
                  }
                  setPage(1);
                }}
                style={{ margin: 0, flexShrink: 0 }}
              />
              {t("LBL_COMPLIANCE_FILTER_LABEL")}
            </label>
            {complianceFilter && (
              <>
                <ToolbarSelect
                  value={complianceCategoryFilter}
                  onChange={(value) => {
                    setComplianceCategoryFilter(value);
                    setPage(1);
                  }}
                  options={[
                    { value: "", label: t("LBL_ALL_CATEGORIES") },
                    { value: "invoice", label: t("LBL_CATEGORY_INVOICE") },
                    { value: "receipt", label: t("LBL_CATEGORY_RECEIPT") },
                    { value: "contract", label: t("LBL_CATEGORY_CONTRACT") },
                    { value: "estimate", label: t("LBL_CATEGORY_ESTIMATE") },
                    { value: "order", label: t("LBL_CATEGORY_ORDER") },
                    { value: "delivery", label: t("LBL_CATEGORY_DELIVERY") },
                    { value: "other", label: t("LBL_CATEGORY_OTHER") },
                  ]}
                />
                <ToolbarSelect
                  value={complianceStatusFilter}
                  onChange={(value) => {
                    setComplianceStatusFilter(value);
                    setPage(1);
                  }}
                  options={[
                    { value: "", label: t("LBL_ALL_STATUSES") },
                    { value: "compliant", label: t("LBL_STATUS_COMPLIANT") },
                    {
                      value: "non_compliant",
                      label: t("LBL_STATUS_NON_COMPLIANT"),
                    },
                  ]}
                />
                <ToolbarSelect
                  value={unrealatedFilter}
                  onChange={(value) => {
                    setUnrelatedFilter(value);
                    setPage(1);
                  }}
                  options={[
                    { value: "", label: t("LBL_ALL_RECORDS") },
                    { value: "false", label: t("LBL_UNRELATED_ONLY") },
                  ]}
                />
                <ToolbarSelect
                  label={t("LBL_INPUT_DEADLINE_STATUS")}
                  value={deadlineStatusFilter}
                  onChange={(value) => {
                    setDeadlineStatusFilter(value);
                    setPage(1);
                  }}
                  options={[
                    { value: "", label: t("LBL_ALL_DEADLINE_STATUSES") },
                    { value: "within", label: t("LBL_DEADLINE_WITHIN") },
                    { value: "warning", label: t("LBL_DEADLINE_WARNING") },
                    { value: "overdue", label: t("LBL_DEADLINE_OVERDUE") },
                  ]}
                />
              </>
            )}
          </div>
        )}

        {/* 表示モード切替（スマホでは非表示） */}
        {!isMobile && (
          <div
            style={{
              display: "flex",
              flexShrink: 0,
              height: TOOLBAR_CONTROL_HEIGHT,
              border: "1px solid #E2E8F0",
              borderRadius: 4,
              overflow: "hidden",
              boxSizing: "border-box",
            }}
          >
            {(["list", "grid", "preview"] as ViewMode[]).map((mode, index) => {
              const Icon = VIEW_MODE_ICONS[mode];
              return (
                <button
                  key={mode}
                  type="button"
                  onClick={() => setViewMode(mode)}
                  aria-pressed={viewMode === mode}
                  aria-label={viewModeTitles[mode]}
                  style={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "center",
                    width: 32,
                    height: "100%",
                    margin: 0,
                    padding: 0,
                    border: "none",
                    borderLeft: index === 0 ? "none" : "1px solid #E2E8F0",
                    backgroundColor: viewMode === mode ? "#4299E1" : "#fff",
                    color: viewMode === mode ? "#fff" : "#718096",
                    cursor: "pointer",
                  }}
                  title={viewModeTitles[mode]}
                >
                  <Icon size={15} strokeWidth={2} aria-hidden="true" />
                </button>
              );
            })}
          </div>
        )}

        {/* 新規追加ボタン */}
        <button
          data-testid="documents-add"
          onClick={() => {
            setCreateEditMode("create");
            setEditTargetDoc(null);
            setCreateEditModalOpen(true);
          }}
          style={{
            display: "flex",
            alignItems: "center",
            height: TOOLBAR_CONTROL_HEIGHT,
            margin: 0,
            padding: isMobile ? "0 10px" : "0 14px",
            backgroundColor: "#4299E1",
            color: "#fff",
            border: "none",
            borderRadius: 4,
            fontSize: 13,
            cursor: "pointer",
            whiteSpace: "nowrap",
            flexShrink: 0,
          }}
        >
          {isMobile ? "+" : t("LBL_ADD_DOCUMENT")}
        </button>
      </div>

      {/* 一括操作の結果（ツールバーの下に1行で表示する） */}
      {bulkMessage && (
        <div
          role="status"
          style={{
            display: "flex",
            alignItems: "center",
            justifyContent: "space-between",
            gap: 12,
            padding: "4px 12px",
            backgroundColor: "#F0FFF4",
            borderBottom: "1px solid #9AE6B4",
            fontSize: 12,
            color: "#22543D",
            flexShrink: 0,
          }}
        >
          <span>{bulkMessage}</span>
          <button
            type="button"
            onClick={() => setBulkMessage(null)}
            aria-label={t("LBL_CLOSE")}
            style={{
              border: "none",
              background: "transparent",
              color: "#22543D",
              cursor: "pointer",
              fontSize: 14,
              lineHeight: 1,
            }}
          >
            ×
          </button>
        </div>
      )}

      {/* メインエリア */}
      <div
        style={{
          flex: 1,
          display: "flex",
          overflow: "hidden",
          position: "relative",
        }}
      >
        {/* スマホ: フォルダドロワー（オーバーレイ） */}
        {isMobile && mobileDrawerOpen && (
          <>
            <div
              onClick={() => setMobileDrawerOpen(false)}
              style={{
                position: "absolute",
                inset: 0,
                backgroundColor: "rgba(0,0,0,0.3)",
                zIndex: 30,
              }}
            />
            <div
              style={{
                position: "absolute",
                left: 0,
                top: 0,
                bottom: 0,
                width: "80%",
                maxWidth: 320,
                backgroundColor: "#fff",
                zIndex: 31,
                boxShadow: "2px 0 8px rgba(0,0,0,0.15)",
                overflow: "auto",
              }}
            >
              <DocumentsFolderTree
                folders={folders}
                totalCount={totalCount}
                starredCount={starredCount}
                selectedFolderId={selectedFolderId}
                filterType={filterType}
                onFolderSelect={(id) => {
                  handleFolderSelect(id);
                  setMobileDrawerOpen(false);
                }}
                onFilterTypeChange={(type) => {
                  handleFilterTypeChange(type);
                  setMobileDrawerOpen(false);
                }}
                onFolderCreate={handleFolderCreate}
                onFolderEdit={handleFolderEdit}
                onFolderDelete={handleFolderDelete}
                fillWidth
              />
            </div>
          </>
        )}

        {/* PC: フォルダツリー（常時表示） */}
        {!isMobile && (
          <DocumentsFolderTree
            folders={folders}
            totalCount={totalCount}
            starredCount={starredCount}
            selectedFolderId={selectedFolderId}
            filterType={filterType}
            onFolderSelect={handleFolderSelect}
            onFilterTypeChange={handleFilterTypeChange}
            onFolderCreate={handleFolderCreate}
            onFolderEdit={handleFolderEdit}
            onFolderDelete={handleFolderDelete}
          />
        )}

        {/* スマホ時はグリッド固定、PC時は選択モードで表示 */}
        {(isMobile || viewMode === "grid") && (
          <DocumentsGridView
            records={records}
            total={total}
            page={page}
            pageLimit={20}
            isLoading={isLoading}
            folders={folders}
            selectedFolderId={selectedFolderId}
            onPageChange={setPage}
            onRecordClick={handleRecordClick}
            onFolderClick={handleFolderSelect}
          />
        )}
        {!isMobile && viewMode === "list" && (
          <DocumentsListView
            bulkActions={
              <DocumentsBulkActionBar
                selectedIds={selectedIds}
                folders={folders}
                onClear={() => setSelectedIds([])}
                onCompleted={(message) => {
                  setSelectedIds([]);
                  setBulkMessage(message);
                  reloadList();
                  reloadFolders();
                }}
                t={t}
              />
            }
            records={records}
            total={total}
            page={page}
            pageLimit={20}
            sort={sort}
            isLoading={isLoading}
            folders={folders}
            selectedFolderId={selectedFolderId}
            onSortChange={handleSortChange}
            onPageChange={setPage}
            onRecordClick={handleRecordClick}
            onFolderClick={handleFolderSelect}
            selectedIds={selectedIds}
            onSelectionChange={setSelectedIds}
          />
        )}
        {!isMobile && viewMode === "preview" && (
          <DocumentsPreviewView
            records={records}
            total={total}
            isLoading={isLoading}
            folderName={selectedFolder?.name || t("LBL_ALL_DOCUMENTS")}
            folders={folders}
            selectedFolderId={selectedFolderId}
            onFolderClick={handleFolderSelect}
            onEdit={(doc) => {
              setCreateEditMode("edit");
              setEditTargetDoc(doc);
              setCreateEditModalOpen(true);
            }}
          />
        )}

        {isDragging && (
          <div
            style={{
              position: "absolute",
              inset: 0,
              backgroundColor: "rgba(49, 130, 206, 0.08)",
              border: "2px dashed #3182CE",
              borderRadius: 8,
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              zIndex: 20,
              pointerEvents: "none",
            }}
          >
            <div style={{ fontSize: 16, color: "#3182CE", fontWeight: 600 }}>
              {t("LBL_DROP_FILES_HERE")}
            </div>
          </div>
        )}

        {isUploading && (
          <UploadProgressBar
            progress={uploadProgress}
            onCancel={cancelUpload}
            left={220}
          />
        )}

        {uploadError && (
          <div
            style={{
              position: "absolute",
              bottom: 0,
              left: 220,
              right: 0,
              padding: "8px 16px",
              backgroundColor: "#FED7D7",
              borderTop: "1px solid #FEB2B2",
              color: "#C53030",
              fontSize: 13,
              zIndex: 21,
            }}
          >
            {t(uploadError, ...uploadErrorArgs)}
          </div>
        )}
      </div>

      {/* 同名ファイルの上書き確認 */}
      {duplicatePrompt && (
        <DuplicateConfirmDialog
          prompt={duplicatePrompt}
          onRespond={respondDuplicate}
        />
      )}

      {/* フォルダ作成/編集ダイアログ */}
      <FolderDialog
        isOpen={folderDialogOpen}
        mode={folderDialogMode}
        folder={folderDialogTarget}
        parentFolderId={folderDialogParentId}
        folders={folders}
        isAdmin={isFolderAdmin}
        currentUserId={currentUserId}
        onSave={handleFolderSave}
        onDelete={handleFolderDelete}
        onClose={() => setFolderDialogOpen(false)}
      />

      {/* 詳細モーダル */}
      <DocumentDetailModal
        isOpen={detailModalRecordId !== null}
        document={detailDocument}
        isLoading={detailLoading}
        onReload={() => reloadDetail({ silent: true })}
        onClose={() => setDetailModalRecordId(null)}
        onEdit={(doc) => {
          setDetailModalRecordId(null);
          setTimeout(() => {
            setCreateEditMode("edit");
            setEditTargetDoc(doc);
            setCreateEditModalOpen(true);
          }, 100);
        }}
        onDelete={async (recordId) => {
          try {
            const result = await deleteDocument(recordId);
            if (!result.ok) {
              // 削除できなかったことを必ず伝える（電帳法対象など）
              alert(result.message || t("LBL_DELETE_FAILED"));
              return;
            }
            setDetailModalRecordId(null);
            reloadList();
            reloadFolders();
          } catch {
            alert(t("LBL_DELETE_FAILED"));
          }
        }}
        onRelationChanged={() => {
          // 適合状態が変わるため一覧も読み直す
          reloadDetail();
          reloadList();
        }}
      />

      {/* 登録/編集モーダル */}
      <DocumentCreateEditModal
        isOpen={createEditModalOpen}
        mode={createEditMode}
        document={editTargetDoc}
        folders={folders}
        defaultFolderId={
          typeof selectedFolderId === "number" ? selectedFolderId : 1
        }
        maxUploadSize={maxUploadSize}
        onSave={() => {
          setCreateEditModalOpen(false);
          setEditTargetDoc(null);
          reloadList();
          reloadFolders();
          // 編集した場合は詳細も更新
          if (detailModalRecordId) reloadDetail();
        }}
        onClose={() => {
          setCreateEditModalOpen(false);
          setEditTargetDoc(null);
        }}
      />
    </div>
  );
};
