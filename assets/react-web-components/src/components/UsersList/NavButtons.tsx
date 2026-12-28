import React from "react";

/** 前後のユーザーへ移る ◀ ▶（詳細画面・クイック参照） */
export const NavButtons: React.FC<{
  previous: number | null | undefined;
  next: number | null | undefined;
  previousLabel: string;
  nextLabel: string;
  small?: boolean;
  onNavigate: (id: number) => void;
}> = ({ previous, next, previousLabel, nextLabel, small, onNavigate }) => {
  const button = (
    targetId: number | null | undefined,
    icon: string,
    label: string,
  ) => (
    <button
      type="button"
      className={`btn btn-default${small ? " btn-xs" : ""}`}
      disabled={!targetId}
      title={label}
      aria-label={label}
      onClick={() => {
        if (targetId) onNavigate(targetId);
      }}
    >
      <i className={`fa ${icon}`} aria-hidden="true" />
    </button>
  );

  return (
    <div className="btn-group">
      {button(previous, "fa-chevron-left", previousLabel)}
      {button(next, "fa-chevron-right", nextLabel)}
    </div>
  );
};
