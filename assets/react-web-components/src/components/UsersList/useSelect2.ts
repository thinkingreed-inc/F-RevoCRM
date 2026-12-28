import { useEffect, useRef } from "react";
import { crmWidget } from "./legacy";
import { useLatest } from "./useLatest";

/** select2 の値と文字列の値の変換。描画のたびに作らず、モジュールの定数で渡す */
export interface Select2Codec {
  /** $el.val() → 値 */
  fromVal: (selected: unknown) => string;
  /** select2("data") → 値 */
  fromData: (data: unknown) => string;
  /** 値 → select2("val", ...) に渡すもの */
  toVal: (value: string) => string | string[];
}

const NAMESPACE = ".usersListSelect2";

/** select2 を付ける（select2 が無いときは何もしない＝普通の <select>） */
export function useSelect2(
  ref: React.RefObject<HTMLSelectElement | null>,
  value: string,
  onChange: (value: string) => void,
  codec: Select2Codec,
): void {
  const onChangeRef = useLatest(onChange);
  const enhanced = useRef(false);

  useEffect(() => {
    const element = ref.current;
    const crm = element ? crmWidget(element, "select2") : null;
    if (!crm || !crm.utils.showSelect2ElementView) return;
    const { $el } = crm;
    crm.utils.showSelect2ElementView($el, {});
    enhanced.current = true;
    // select2 は jQuery の change を出す（React の onChange には届かない）
    $el.on(`change${NAMESPACE}`, () =>
      onChangeRef.current(codec.fromVal($el.val())),
    );
    return () => {
      $el.off(NAMESPACE);
      enhanced.current = false;
      try {
        $el.select2("destroy");
      } catch {
        // すでに外れていれば何もしない
      }
    };
  }, [ref, onChangeRef, codec]);

  // 元の <select> は React が新しい値にしており select2("val") も同じ値を返すため、select2("data") と比べる
  useEffect(() => {
    const element = ref.current;
    if (!enhanced.current || !element) return;
    const crm = crmWidget(element, "select2");
    if (!crm) return;
    if (codec.fromData(crm.$el.select2("data")) !== value) {
      crm.$el.select2("val", codec.toVal(value));
    }
  }, [ref, value, codec]);
}
