import React, { useEffect, useRef } from "react";
import type { UserFieldOption } from "@/types/userList";
import { crmWidget, hourFormat } from "./legacy";
import { joinSelected, splitSelected } from "./listState";
import { useLatest } from "./useLatest";
import { useSelect2, type Select2Codec } from "./useSelect2";

/** CRM の jQuery 部品（vtUtils）を使う検索欄。無いとき（テストなど）は普通の入力欄 */

const NAMESPACE = ".usersListSearch";

const MULTI: Select2Codec = {
  fromVal: (selected) =>
    joinSelected(Array.isArray(selected) ? selected.map(String) : []),
  fromData: (data) =>
    joinSelected(
      Array.isArray(data)
        ? data.map((item) => String((item as { id?: unknown })?.id ?? ""))
        : [],
    ),
  toVal: splitSelected,
};

export const MultiSelectSearch: React.FC<{
  name: string;
  label: string;
  options: UserFieldOption[];
  value: string;
  onChange: (value: string) => void;
}> = ({ name, label, options, value, onChange }) => {
  const ref = useRef<HTMLSelectElement>(null);
  useSelect2(ref, value, onChange, MULTI);

  return (
    <div className="select2_search_div">
      <select
        ref={ref}
        multiple
        className="select2 listSearchContributor"
        name={name}
        aria-label={label}
        style={{ width: "100%" }}
        value={splitSelected(value)}
        onChange={(e) =>
          onChange(
            joinSelected(Array.from(e.target.selectedOptions, (o) => o.value)),
          )
        }
      >
        {options.map((o) => (
          <option key={o.value} value={o.value}>
            {o.label}
          </option>
        ))}
      </select>
    </div>
  );
};

export const DateRangeSearch: React.FC<{
  name: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  onApply: () => void;
}> = ({ name, label, value, onChange, onApply }) => {
  const ref = useRef<HTMLInputElement>(null);
  const onChangeRef = useLatest(onChange);

  useEffect(() => {
    const element = ref.current;
    const crm = element ? crmWidget(element, "dateRange") : null;
    if (!element || !crm || !crm.utils.registerEventForDateFields) return;
    const { $el } = crm;
    crm.utils.registerEventForDateFields($el);
    // 期間ピッカーは入力欄に「開始,終了」を書き込んで datepicker-change を出す
    $el.on(`datepicker-change${NAMESPACE}`, () =>
      onChangeRef.current(element.value),
    );
    return () => {
      $el.off(NAMESPACE);
      const picker = $el.data("dateRangePicker") as
        { destroy?: () => void } | undefined;
      try {
        picker?.destroy?.();
      } catch {
        // すでに外れていれば何もしない
      }
    };
  }, [onChangeRef]);

  useEffect(() => {
    const element = ref.current;
    if (!element || value !== "") return;
    const crm = crmWidget(element, "dateRange");
    const picker = crm?.$el.data("dateRangePicker") as
      { clear?: () => void } | undefined;
    try {
      picker?.clear?.();
    } catch {
      // ピッカーが無ければ何もしない
    }
  }, [value]);

  return (
    <input
      ref={ref}
      type="text"
      className="listSearchContributor inputElement dateField"
      name={name}
      data-calendar-type="range"
      autoComplete="off"
      value={value}
      aria-label={label}
      onChange={(e) => onChange(e.target.value)}
      onKeyDown={(e) => {
        if (e.key === "Enter") {
          e.preventDefault();
          onApply();
        }
      }}
    />
  );
};

export const TimeSearch: React.FC<{
  name: string;
  label: string;
  value: string;
  onChange: (value: string) => void;
  onApply: () => void;
}> = ({ name, label, value, onChange, onApply }) => {
  const ref = useRef<HTMLInputElement>(null);
  const onChangeRef = useLatest(onChange);

  useEffect(() => {
    const element = ref.current;
    const crm = element ? crmWidget(element, "time") : null;
    if (!element || !crm || !crm.utils.registerEventForTimeFields) return;
    const { $el } = crm;
    crm.utils.registerEventForTimeFields($el, false);
    // jQuery の changeTime / change は React の onChange に届かない
    $el.on(`changeTime${NAMESPACE} change${NAMESPACE}`, () =>
      onChangeRef.current(element.value),
    );
    return () => {
      $el.off(NAMESPACE);
      try {
        $el.timepicker("remove");
      } catch {
        // すでに外れていれば何もしない
      }
    };
  }, [onChangeRef]);

  return (
    <input
      ref={ref}
      type="text"
      className="timepicker-default listSearchContributor inputElement"
      name={name}
      data-format={hourFormat()}
      autoComplete="off"
      value={value}
      aria-label={label}
      onChange={(e) => onChange(e.target.value)}
      onKeyDown={(e) => {
        if (e.key === "Enter") {
          e.preventDefault();
          onApply();
        }
      }}
    />
  );
};
