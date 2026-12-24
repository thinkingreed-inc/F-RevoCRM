import { useCallback, useEffect, useRef, useState } from "react";
import type {
  UserListInfo,
  UserListQuery,
  UserListRecord,
} from "@/types/userList";
import { fetchInfo, fetchList } from "./api";
import { RELOAD_EVENT } from "./legacy";
import { loadQuery, saveQuery } from "./listState";

interface UseUsersListResult {
  info: UserListInfo | null;
  query: UserListQuery;
  /** 表示中の行を読んだ条件（読み込み中・失敗時は query と違う） */
  loadedQuery: UserListQuery | null;
  setQuery: (updater: (prev: UserListQuery) => UserListQuery) => void;
  records: UserListRecord[];
  total: number;
  limit: number;
  isLoading: boolean;
  /** 一覧を 1 度でも読めたか（読めていなければ 0 件の案内を出さない） */
  hasLoaded: boolean;
  error: string | null;
  setError: (message: string | null) => void;
  reload: () => void;
  /** 引き継ぎ先の候補などを取り直す（有効・無効にした後） */
  refreshInfo: () => void;
}

/** 一覧の取得。条件は sessionStorage に保存する */
export function useUsersList(userId: number): UseUsersListResult {
  const [info, setInfo] = useState<UserListInfo | null>(null);
  const [query, setQueryState] = useState<UserListQuery>(() =>
    loadQuery(userId),
  );
  const [records, setRecords] = useState<UserListRecord[]>([]);
  const [total, setTotal] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [hasLoaded, setHasLoaded] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [reloadKey, setReloadKey] = useState(0);
  const [loadedQuery, setLoadedQuery] = useState<UserListQuery | null>(null);
  const requestId = useRef(0);
  const lastLoadedQuery = useRef<UserListQuery | null>(null);
  const skipLoad = useRef(false);
  const infoLoaded = useRef(false);

  const limit = info?.page_limit ?? 20;
  // info を取り直すたびに一覧まで読み直さないよう、有無だけを見る
  const hasInfo = info !== null;

  // 続けて操作したとき、遅れて届いた古い応答で新しい候補を上書きしない
  const infoRequestId = useRef(0);
  const refreshInfo = useCallback(() => {
    const id = ++infoRequestId.current;
    fetchInfo()
      .then((next) => {
        if (id !== infoRequestId.current) return;
        infoLoaded.current = true;
        setInfo(next);
      })
      .catch((e: unknown) => {
        if (id !== infoRequestId.current) return;
        setError(e instanceof Error ? e.message : String(e));
        // 最初の info が読めないと一覧を読みに行かないため、読み込み中を終える
        if (!infoLoaded.current) setIsLoading(false);
      });
  }, []);

  useEffect(() => {
    refreshInfo();
  }, [refreshInfo]);

  const setQuery = useCallback(
    (updater: (prev: UserListQuery) => UserListQuery) => {
      setQueryState((prev) => {
        const next = updater(prev);
        saveQuery(userId, next);
        return next;
      });
    },
    [userId],
  );

  const reload = useCallback(() => setReloadKey((k) => k + 1), []);

  useEffect(() => {
    window.addEventListener(RELOAD_EVENT, reload);
    return () => window.removeEventListener(RELOAD_EVENT, reload);
  }, [reload]);

  useEffect(() => {
    if (!hasInfo) return;
    if (skipLoad.current) {
      skipLoad.current = false;
      return;
    }
    const id = ++requestId.current;
    setIsLoading(true);
    fetchList(query, limit)
      .then((result) => {
        if (id !== requestId.current) return;
        const pages = Math.max(1, Math.ceil(result.total / limit));
        // 件数が減ってページが無くなったら最後のページに戻す
        if (query.page > pages) {
          setQuery((prev) => ({ ...prev, page: pages }));
          return;
        }
        lastLoadedQuery.current = query;
        setLoadedQuery(query);
        setRecords(result.records);
        setTotal(result.total);
        setIsLoading(false);
        setHasLoaded(true);
        // 古いエラーが残ると操作結果のお知らせが隠れる
        setError(null);
      })
      .catch((e: unknown) => {
        if (id !== requestId.current) return;
        setError(e instanceof Error ? e.message : String(e));
        setIsLoading(false);
        // 表示中の行と、タブ・ページ・検索の表示をそろえる
        const last = lastLoadedQuery.current;
        if (last && last !== query) {
          skipLoad.current = true;
          saveQuery(userId, last);
          setQueryState(last);
        }
      });
  }, [hasInfo, query, limit, reloadKey, setQuery, userId]);

  return {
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
  };
}
