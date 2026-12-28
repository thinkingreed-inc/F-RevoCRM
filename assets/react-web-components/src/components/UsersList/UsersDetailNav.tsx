import React, { useEffect, useState } from "react";
import type { UserNeighborsResult } from "@/types/userList";
import { fetchNeighbors } from "./api";
import { detailUrl } from "./legacy";
import { loadQuery } from "./listState";
import { NavButtons } from "./NavButtons";

interface UsersDetailNavProps {
  recordId?: number;
  currentUserId?: number;
  /** テンプレートから渡す（API で取ると重い mode=info を毎回取るため） */
  labels?: Record<string, string>;
}

/** 詳細画面の ◀ ▶。一覧で最後に使った条件（sessionStorage）の並び順で移る */
export const UsersDetailNav: React.FC<UsersDetailNavProps> = ({
  recordId,
  currentUserId,
  labels,
}) => {
  const [neighbors, setNeighbors] = useState<UserNeighborsResult | null>(null);

  useEffect(() => {
    if (!recordId) return;
    let cancelled = false;
    fetchNeighbors(loadQuery(currentUserId ?? 0), recordId)
      .then((n) => !cancelled && setNeighbors(n))
      .catch(() => !cancelled && setNeighbors(null));
    return () => {
      cancelled = true;
    };
  }, [recordId, currentUserId]);

  // 一覧の条件に当てはまらないユーザーでは出さない
  if (!neighbors || neighbors.position == null) return null;
  const t = (key: string) =>
    (labels && typeof labels === "object" ? labels[key] : undefined) ?? key;

  return (
    <NavButtons
      previous={neighbors.previous}
      next={neighbors.next}
      previousLabel={t("LBL_USERS_PREVIOUS")}
      nextLabel={t("LBL_USERS_NEXT")}
      onNavigate={(id) => (window.location.href = detailUrl(id))}
    />
  );
};
