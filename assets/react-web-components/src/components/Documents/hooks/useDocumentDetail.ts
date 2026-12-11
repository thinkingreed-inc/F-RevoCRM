import { useState, useCallback, useEffect } from "react";
import type { DocumentDetail } from "../types/documents";

interface UseDocumentDetailResult {
  document: DocumentDetail | null;
  isLoading: boolean;
  error: string | null;
  /**
   * 詳細を読み直す
   *
   * silent を指定すると読み込み中の表示にしない（Office から戻ったときの再取得で、
   * プレビューが消えてちらつかないようにするため）。
   */
  reload: (options?: { silent?: boolean }) => void;
}

export function useDocumentDetail(
  recordId: number | null,
): UseDocumentDetailResult {
  const [document, setDocument] = useState<DocumentDetail | null>(null);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const fetchDetail = useCallback(
    async (options?: { silent?: boolean }) => {
      if (!recordId) {
        setDocument(null);
        return;
      }

      const silent = options?.silent === true;
      if (!silent) {
        setIsLoading(true);
        setError(null);
      }

      try {
        const url = new URLSearchParams({
          module: "Documents",
          api: "DetailAPI",
          record: String(recordId),
        });

        const response = await fetch(`index.php?${url.toString()}`, {
          method: "GET",
          credentials: "same-origin",
          headers: { Accept: "application/json" },
        });

        const data = await response.json();
        if (data.success === false || data.error) {
          throw new Error(data.error?.message || "Failed to fetch document");
        }

        setDocument(data.result || data);
      } catch (e: unknown) {
        // 静かな再取得の失敗では、表示中の内容を消さない
        if (!silent) {
          setError((e instanceof Error && e.message) || "Unknown error");
        }
      } finally {
        if (!silent) setIsLoading(false);
      }
    },
    [recordId],
  );

  useEffect(() => {
    fetchDetail();
  }, [fetchDetail]);

  return { document, isLoading, error, reload: fetchDetail };
}
