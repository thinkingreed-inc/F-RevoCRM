/** CRM 側の JS（jQuery・vtUtils・Settings_Users_List_Js）の呼び出し */

/** List.js（loadListViewRecords）が一覧の読み直しに出すイベント */
export const RELOAD_EVENT = "users-list:reload";

interface CrmElement {
  on(events: string, handler: () => void): CrmElement;
  off(events: string): CrmElement;
  val(): unknown;
  data(key: string): unknown;
  select2(...args: unknown[]): unknown;
  timepicker(...args: unknown[]): unknown;
}

interface CrmUtils {
  showSelect2ElementView?: (element: CrmElement, params?: object) => unknown;
  registerEventForDateFields?: (
    element: CrmElement,
    params?: object,
  ) => unknown;
  registerEventForTimeFields?: (
    element: CrmElement,
    registerForAddon?: boolean,
    params?: object,
  ) => unknown;
}

interface CrmWindow {
  jQuery?: ((element: Element) => CrmElement) & {
    fn?: Record<string, unknown>;
  };
  vtUtils?: CrmUtils;
  app?: {
    getHourFormat?: () => unknown;
    vtranslate?: (key: string) => unknown;
    helper?: {
      showSuccessNotification?: (options: { message: string }) => unknown;
      showErrorNotification?: (options: { message: string }) => unknown;
      showAlertNotification?: (options: { message: string }) => unknown;
      showProgress?: () => unknown;
      hideProgress?: () => unknown;
    };
  };
}

/** CRM の通知を JS 用の文言（JS_*）で出す */
export function showCrmNotification(
  kind: "error" | "alert",
  jsLabel: string,
  suffix = "",
): void {
  const app = (window as CrmWindow).app;
  const show =
    kind === "error"
      ? app?.helper?.showErrorNotification
      : app?.helper?.showAlertNotification;
  if (typeof show !== "function") return;
  const text =
    typeof app?.vtranslate === "function"
      ? String(app.vtranslate(jsLabel))
      : jsLabel;
  try {
    show.call(app?.helper, { message: text + suffix });
  } catch {
    // 通知が出せなくても操作は続ける
  }
}

/** CRM の読み込み中のくるくる */
export function showCrmProgress(visible: boolean): void {
  const helper = (window as CrmWindow).app?.helper;
  const toggle = visible ? helper?.showProgress : helper?.hideProgress;
  if (typeof toggle !== "function") return;
  try {
    toggle.call(helper);
  } catch {
    // くるくるが出せなくても読み込みは続ける
  }
}

/** 右上に成功のお知らせを出す。CRM の画面の外では false */
export function showSuccessToast(message: string): boolean {
  const helper = (window as CrmWindow).app?.helper;
  if (typeof helper?.showSuccessNotification !== "function") return false;
  try {
    helper.showSuccessNotification({ message });
    return true;
  } catch {
    return false;
  }
}

type CrmWidget = "select2" | "dateRange" | "time";

const WIDGET_PLUGINS: Record<CrmWidget, string> = {
  select2: "select2",
  dateRange: "dateRangePicker",
  time: "timepicker",
};

/** 部品が無ければ null（普通の入力欄のまま） */
export function crmWidget(
  element: Element,
  widget: CrmWidget,
): { $el: CrmElement; utils: CrmUtils } | null {
  const w = window as CrmWindow;
  const jq = w.jQuery;
  if (
    !jq ||
    !w.vtUtils ||
    typeof jq.fn?.[WIDGET_PLUGINS[widget]] !== "function"
  ) {
    return null;
  }
  return { $el: jq(element), utils: w.vtUtils };
}

export function hourFormat(): "12" | "24" {
  const format = (window as CrmWindow).app?.getHourFormat?.();
  return String(format) === "24" ? "24" : "12";
}

interface LegacyUsersList {
  triggerChangePassword?: (url: string) => void;
  triggerChangeUsername?: (url: string) => void;
}

function getLegacy(): LegacyUsersList | null {
  const legacy = (window as { Settings_Users_List_Js?: LegacyUsersList })
    .Settings_Users_List_Js;
  return legacy ?? null;
}

export function detailUrl(id: number): string {
  return `index.php?module=Users&parent=Settings&view=Detail&record=${id}&parentblock=LBL_USER_MANAGEMENT`;
}

export function editUrl(id: number): string {
  return `index.php?module=Users&parent=Settings&view=Edit&record=${id}&parentblock=LBL_USER_MANAGEMENT`;
}

export function roleUrl(roleId: string): string {
  return `index.php?module=Roles&parent=Settings&view=Edit&record=${encodeURIComponent(roleId)}`;
}

export function openChangePassword(id: number): void {
  getLegacy()?.triggerChangePassword?.(
    `index.php?module=Users&view=EditAjax&mode=changePassword&recordId=${id}`,
  );
}

export function openChangeUsername(id: number): void {
  getLegacy()?.triggerChangeUsername?.(
    `index.php?module=Users&view=EditAjax&mode=changeUsername&record=${id}`,
  );
}
