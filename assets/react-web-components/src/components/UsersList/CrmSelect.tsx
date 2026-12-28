import React, { useRef } from "react";
import type { UserFieldOption } from "@/types/userList";
import { useSelect2, type Select2Codec } from "./useSelect2";

const SINGLE: Select2Codec = {
  fromVal: (selected) => (selected == null ? "" : String(selected)),
  fromData: (data) => String((data as { id?: unknown } | null)?.id ?? ""),
  toVal: (value) => value,
};

/** select2 付きの単一選択。select2 が無いとき（テストなど）は普通の <select> */
export const CrmSelect: React.FC<{
  id?: string;
  name?: string;
  className?: string;
  value: string;
  options: UserFieldOption[];
  /** 先頭の空の選択肢のラベル */
  emptyLabel?: string;
  ariaLabel?: string;
  onChange: (value: string) => void;
}> = ({
  id,
  name,
  className,
  value,
  options,
  emptyLabel,
  ariaLabel,
  onChange,
}) => {
  const ref = useRef<HTMLSelectElement>(null);
  useSelect2(ref, value, onChange, SINGLE);

  return (
    <select
      ref={ref}
      id={id}
      name={name}
      className={`select2${className ? ` ${className}` : ""}`}
      style={{ width: "100%" }}
      aria-label={ariaLabel}
      value={value}
      onChange={(e) => onChange(e.target.value)}
    >
      {emptyLabel != null && <option value="">{emptyLabel}</option>}
      {options.map((o) => (
        <option key={o.value} value={o.value}>
          {o.label}
        </option>
      ))}
    </select>
  );
};
