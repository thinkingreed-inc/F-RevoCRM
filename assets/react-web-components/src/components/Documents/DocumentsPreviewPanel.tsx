import React, { useState, useEffect } from "react";
import type { DocumentDetail } from "./types/documents";
import { FilePreviewRenderer } from "./FilePreviewRenderer";
import { useOptionalTranslation } from "../../hooks/useTranslation";
import { htmlToPlainText } from "./utils/richText";
import {
  OfficeEditButton,
  OfficeEditLockNotice,
  OnlineEditButton,
} from "./OfficeEditControls";

interface DocumentsPreviewPanelProps {
  document: DocumentDetail | null;
  isLoading: boolean;
  onEdit?: (doc: DocumentDetail) => void;
  onBack?: () => void;
  /** 詳細を読み直す（Office で編集した版・編集中の表示を反映する） */
  onReload?: () => void;
}

function formatFileSize(bytes: number): string {
  if (!bytes || bytes === 0) return "—";
  if (bytes < 1024) return bytes + " B";
  if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(0) + " KB";
  return (bytes / (1024 * 1024)).toFixed(1) + " MB";
}

function getLocationLabel(t: (key: string) => string, type: string): string {
  switch (type) {
    case "I":
      return t("LBL_LOCATION_INTERNAL");
    case "E":
      return t("LBL_LOCATION_EXTERNAL");
    case "W":
      return "Web";
    default:
      return type;
  }
}

function useIsMobile(breakpoint = 768) {
  const [isMobile, setIsMobile] = useState(window.innerWidth <= breakpoint);
  useEffect(() => {
    const handler = () => setIsMobile(window.innerWidth <= breakpoint);
    window.addEventListener("resize", handler);
    return () => window.removeEventListener("resize", handler);
  }, [breakpoint]);
  return isMobile;
}

const InfoRow: React.FC<{ label: string; value: string }> = ({
  label,
  value,
}) => (
  <div style={{ display: "flex", gap: 8, padding: "4px 0", fontSize: 13 }}>
    <span style={{ width: 100, flexShrink: 0, color: "#718096" }}>{label}</span>
    <span style={{ color: "#2D3748", wordBreak: "break-all" }}>{value}</span>
  </div>
);

export const DocumentsPreviewPanel: React.FC<DocumentsPreviewPanelProps> = ({
  document: doc,
  isLoading,
  onEdit,
  onBack,
  onReload,
}) => {
  const { t } = useOptionalTranslation();
  const isMobile = useIsMobile();
  const [showMobilePreview, setShowMobilePreview] = useState(false);

  if (isLoading) {
    return (
      <div
        style={{
          flex: 1,
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          color: "#A0AEC0",
        }}
      >
        {t("LBL_LOADING")}
      </div>
    );
  }

  if (!doc) {
    return (
      <div
        style={{
          flex: 1,
          display: "flex",
          alignItems: "center",
          justifyContent: "center",
          color: "#A0AEC0",
          flexDirection: "column",
          gap: 8,
          padding: 40,
        }}
      >
        <div style={{ fontSize: 14 }}>{t("LBL_SELECT_DOCUMENT")}</div>
        <div style={{ fontSize: 12 }}>{t("LBL_SELECT_DOCUMENT_HELP")}</div>
      </div>
    );
  }

  const folderPathStr =
    doc.folder_path?.map((f) => f.name).join(" / ") || doc.foldername;
  // 中身が空でも <p><br /></p> が入るため、テキストにしてから有無を判断する
  const noteText = htmlToPlainText(doc.notecontent);

  return (
    <div
      style={{
        flex: 1,
        display: "flex",
        flexDirection: "column",
        overflow: "hidden",
      }}
    >
      {/* ヘッダー */}
      <div
        style={{
          display: "flex",
          justifyContent: "space-between",
          alignItems: "center",
          padding: isMobile ? "8px 12px" : "10px 16px",
          borderBottom: "1px solid #EDF2F7",
          flexWrap: isMobile ? "wrap" : "nowrap",
          gap: isMobile ? 6 : 0,
        }}
      >
        <div
          style={{
            display: "flex",
            alignItems: "center",
            gap: 8,
            flex: isMobile ? "1 1 100%" : undefined,
          }}
        >
          {onBack && (
            <button
              onClick={onBack}
              style={{
                padding: "4px 10px",
                border: "1px solid #E2E8F0",
                borderRadius: 4,
                fontSize: 12,
                color: "#4A5568",
                backgroundColor: "#fff",
                cursor: "pointer",
              }}
            >
              {t("LBL_BACK_TO_LIST")}
            </button>
          )}
          <div
            style={{
              fontSize: 12,
              color: "#A0AEC0",
              overflow: "hidden",
              textOverflow: "ellipsis",
              whiteSpace: "nowrap",
            }}
          >
            {folderPathStr}
          </div>
        </div>
        <div style={{ display: "flex", gap: 6, flexShrink: 0 }}>
          <button
            onClick={() => onEdit?.(doc)}
            style={{
              padding: "4px 12px",
              border: "1px solid #E2E8F0",
              borderRadius: 4,
              fontSize: 12,
              color: "#4A5568",
              backgroundColor: "#fff",
              cursor: "pointer",
            }}
          >
            {t("LBL_EDIT")}
          </button>
          {!isMobile && (
            <OfficeEditButton
              doc={doc}
              onReload={onReload}
              style={{
                padding: "4px 12px",
                border: "none",
                borderRadius: 4,
                fontSize: 12,
                color: "#fff",
                backgroundColor: "#2f6fb3",
                cursor: "pointer",
              }}
            />
          )}
          <OnlineEditButton
            doc={doc}
            onReload={onReload}
            style={{
              padding: "4px 12px",
              border: "1px solid #2f6fb3",
              borderRadius: 4,
              fontSize: 12,
              color: "#2f6fb3",
              backgroundColor: "#fff",
              cursor: "pointer",
            }}
          />
          {doc.filelocationtype === "I" && doc.download_url && (
            <a
              href={doc.download_url}
              style={{
                padding: "4px 12px",
                border: "none",
                borderRadius: 4,
                fontSize: 12,
                color: "#fff",
                textDecoration: "none",
                backgroundColor: "#38A169",
              }}
            >
              {t("Download")}
            </a>
          )}
        </div>
      </div>

      <OfficeEditLockNotice doc={doc} onReload={onReload} />

      {/* スマホ: プレビュー拡大モーダル（FilePreviewRenderer の FullscreenModal を利用） */}
      {isMobile && showMobilePreview && (
        <FilePreviewRenderer
          filetype={doc.filetype}
          filelocationtype={doc.filelocationtype}
          filename={doc.filename}
          downloadUrl={doc.download_url}
          previewUrl={doc.preview_url}
          previewable={doc.previewable !== false}
          previewMaxSizeLabel={doc.preview_max_size_label}
          title={doc.title}
          expandOnMount
          onExpandClose={() => setShowMobilePreview(false)}
        />
      )}

      {/* コンテンツ */}
      <div style={{ flex: 1, overflowY: "auto", padding: isMobile ? 12 : 16 }}>
        {/* PC: プレビューエリア直接表示 / スマホ: プレビューボタン */}
        {isMobile ? (
          doc.filelocationtype === "I" && doc.download_url ? (
            <button
              onClick={() => setShowMobilePreview(true)}
              style={{
                width: "100%",
                padding: "10px 0",
                marginBottom: 12,
                border: "1px solid #4299E1",
                borderRadius: 6,
                fontSize: 14,
                color: "#4299E1",
                backgroundColor: "#EBF8FF",
                cursor: "pointer",
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                gap: 6,
              }}
            >
              {"\u26F6 " + t("LBL_PREVIEW")}
            </button>
          ) : null
        ) : (
          <div
            style={{
              backgroundColor: "#F7FAFC",
              borderRadius: 8,
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
              marginBottom: 20,
              minHeight: 160,
              padding: doc.filetype?.startsWith("image/") ? 40 : 0,
              overflow: "hidden",
            }}
          >
            <FilePreviewRenderer
              filetype={doc.filetype}
              filelocationtype={doc.filelocationtype}
              filename={doc.filename}
              downloadUrl={doc.download_url}
              previewUrl={doc.preview_url}
              previewable={doc.previewable !== false}
              previewMaxSizeLabel={doc.preview_max_size_label}
              title={doc.title}
              maxHeight={400}
            />
          </div>
        )}

        {/* ドキュメント情報 */}
        <h3
          style={{
            fontSize: isMobile ? 15 : 16,
            fontWeight: 600,
            color: "#2D3748",
            margin: "0 0 4px",
          }}
        >
          {doc.title}
        </h3>
        <div style={{ fontSize: 12, color: "#A0AEC0", marginBottom: 12 }}>
          {doc.filename}
        </div>

        <div style={{ borderTop: "1px solid #EDF2F7", paddingTop: 12 }}>
          <InfoRow label={t("File Type")} value={doc.filetype || "—"} />
          <InfoRow label={t("Folder Name")} value={folderPathStr} />
          <InfoRow label={t("Assigned To")} value={doc.assigned_user_name} />
          <InfoRow label={t("Modified Time")} value={doc.modifiedtime} />
          <InfoRow
            label={t("File Size")}
            value={formatFileSize(doc.filesize)}
          />
          <InfoRow
            label={t("Download Type")}
            value={getLocationLabel(t, doc.filelocationtype)}
          />
          {doc.filedownloadcount > 0 && (
            <InfoRow
              label={t("Download Count")}
              value={t("LBL_DOWNLOAD_COUNT_SUFFIX", doc.filedownloadcount)}
            />
          )}
        </div>

        {/* メモ（リッチテキストの HTML なので、テキストにしてから出す） */}
        {noteText !== "" && (
          <div
            style={{
              marginTop: 12,
              borderTop: "1px solid #EDF2F7",
              paddingTop: 12,
            }}
          >
            <div
              style={{
                fontSize: 12,
                fontWeight: 600,
                color: "#718096",
                marginBottom: 6,
              }}
            >
              {t("Note")}
            </div>
            <div
              style={{
                fontSize: 13,
                color: "#4A5568",
                lineHeight: 1.6,
                whiteSpace: "pre-wrap",
              }}
            >
              {noteText}
            </div>
          </div>
        )}

        {/* 関連レコード */}
        {doc.related_records && doc.related_records.length > 0 && (
          <div
            style={{
              marginTop: 12,
              borderTop: "1px solid #EDF2F7",
              paddingTop: 12,
            }}
          >
            <div
              style={{
                fontSize: 12,
                fontWeight: 600,
                color: "#718096",
                marginBottom: 6,
              }}
            >
              {t("LBL_RELATED_RECORDS")}
            </div>
            <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
              {doc.related_records.map((rel) => (
                <a
                  key={rel.id}
                  href={`index.php?module=${rel.module}&view=Detail&record=${rel.id}`}
                  style={{
                    padding: "3px 10px",
                    backgroundColor: "#EDF2F7",
                    borderRadius: 12,
                    fontSize: 12,
                    color: "#4A5568",
                    textDecoration: "none",
                  }}
                >
                  [{rel.module}] {rel.label}
                </a>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
