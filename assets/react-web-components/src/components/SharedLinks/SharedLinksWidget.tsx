import React from "react";
import type {
  SharedLinkWidgetItem,
  SharedLinkWidgetLabels,
} from "@/types/sharedLinks";
import { openSharedLink } from "./utils/openSharedLink";
import type { OpenEnvironment } from "./utils/openSharedLink";

interface SharedLinksWidgetProps {
  /** 表示するリンク（サーバーで公開範囲の判定と値の解決を済ませたもの） */
  links?: SharedLinkWidgetItem[];
  labels?: Partial<SharedLinkWidgetLabels>;
  /** 管理者のときだけ渡す。0 件のときに設定画面へのボタンを出す */
  settingsUrl?: string;
  /** テストでブラウザの機能を差し替える */
  environment?: OpenEnvironment;
}

type VtigerWindow = Window & {
  app?: {
    helper?: { showErrorNotification?: (o: { message: string }) => void };
  };
  csrfMagicName?: string;
};

/** 右端に出す開き方の印 */
const OPEN_MODE_ICONS: Record<SharedLinkWidgetItem["openMode"], string> = {
  tab: "fa-external-link",
  window: "fa-clone",
  self: "fa-angle-right",
};

function defaultEnvironment(): OpenEnvironment {
  const w = window as VtigerWindow;
  return {
    window,
    document,
    notify: (message) => {
      if (w.app?.helper?.showErrorNotification) {
        w.app.helper.showErrorNotification({ message });
      } else {
        window.alert(message);
      }
    },
    csrfName: w.csrfMagicName,
  };
}

/**
 * ダッシュボードのウィジェット「共有リンク」の中身
 *
 * vtiger の共通 CSS に .group（margin 付き）があるため、Tailwind の group は名前付き（group/link）で使う。
 *
 * 1 件 = 1 枚のカードで、カード全体がリンク。カードは 1 行に 1 枚、縦に並べる。
 * カードは薄い灰色の背景と角丸で、左にタイトル（太字・2 行まで）と説明（2 行まで）、右に開き方の印を丸の中に出す。
 * カードに乗ると背景が薄い青になり、タイトルが濃い青に、右の丸が青地に白の印になる。
 * 色は青（#1667a8 の系統）と灰色だけにする（リンクごとの色分けはしない）。
 * デザイン: claude.ai のデザイン「共有リンク ウィジェット」（改善版 / 0件のとき）
 * 公開範囲の判定とユーザー情報の差し込みはサーバーで済んでいる（公開範囲外のリンクは渡ってこない）。
 * 仕様: docs/specs/shared_links_widget.md 3.2 / 3.3
 */
export const SharedLinksWidget: React.FC<SharedLinksWidgetProps> = ({
  links = [],
  labels = {},
  settingsUrl,
  environment,
}) => {
  const items = Array.isArray(links) ? links : [];

  if (items.length === 0) {
    return (
      <div
        className="sharedLinksEmpty"
        style={{
          display: "flex",
          flexDirection: "column",
          alignItems: "center",
          gap: 12,
          padding: "32px 24px",
          textAlign: "center",
        }}
      >
        <span
          aria-hidden="true"
          style={{
            display: "flex",
            alignItems: "center",
            justifyContent: "center",
            width: 56,
            height: 56,
            borderRadius: 12,
            background: "#e6f0fa",
            color: "#1667a8",
            fontSize: 24,
          }}
        >
          <i className="fa fa-link" />
        </span>
        <p
          style={{
            margin: "4px 0 0",
            fontSize: 14,
            fontWeight: 700,
            lineHeight: 1.5,
            color: "#1f2d3d",
          }}
        >
          {labels.empty}
        </p>
        {settingsUrl && (
          <a
            className="no-underline hover:bg-[#0f4f82] hover:text-white hover:no-underline focus:text-white focus:no-underline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#1667a8]"
            href={settingsUrl}
            style={{
              display: "inline-flex",
              alignItems: "center",
              gap: 6,
              marginTop: 4,
              padding: "8px 16px",
              borderRadius: 6,
              background: "#1667a8",
              color: "#fff",
              fontSize: 13,
              fontWeight: 500,
            }}
          >
            <i className="fa fa-cog" aria-hidden="true" />
            {labels.settings}
          </a>
        )}
      </div>
    );
  }

  const handleClick = (
    e: React.MouseEvent<HTMLAnchorElement>,
    link: SharedLinkWidgetItem,
  ) => {
    const plainClick =
      e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey;
    const handled = openSharedLink(
      link,
      plainClick,
      environment ?? defaultEnvironment(),
      {
        popupBlocked: labels.popupBlocked ?? "",
        postBlocked: labels.postBlocked ?? "",
      },
    );
    if (handled) {
      e.preventDefault();
    }
  };

  return (
    <div
      className="sharedLinksList"
      style={{
        display: "flex",
        flexDirection: "column",
        gap: 6,
        padding: 4,
      }}
    >
      {items.map((link) => {
        const isGet = link.method === "GET";
        const isSelf = link.openMode === "self";
        const openLabel =
          link.openMode === "window"
            ? labels.openInNewWindow
            : isSelf
              ? labels.openInSameWindow
              : labels.openInNewTab;
        return (
          <a
            key={link.id}
            className={[
              "sharedLink group/link flex items-center no-underline",
              "border border-solid border-[#eef1f4] bg-[#f6f8fa] text-[#1f2d3d]",
              "transition-colors duration-150",
              // 乗ると背景を薄い青にし、枠線も青に寄せる
              "hover:border-[#b9d4ec] hover:bg-[#eaf3fb] hover:text-[#1f2d3d] hover:no-underline",
              "focus:border-[#b9d4ec] focus:bg-[#eaf3fb] focus:text-[#1f2d3d] focus:no-underline",
              "focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#1667a8]",
            ].join(" ")}
            style={{
              gap: 12,
              minWidth: 0,
              padding: "12px 14px",
              borderRadius: 8,
            }}
            href={isGet ? link.url : "#"}
            {...(!isGet
              ? { role: "button" }
              : isSelf
                ? // 同じウィンドウ: target を付けず、CRM の画面からそのまま移る
                  link.noreferrer
                  ? { rel: "noreferrer" }
                  : {}
                : {
                    target: "_blank",
                    rel: link.noreferrer ? "noopener noreferrer" : "noopener",
                  })}
            onClick={(e) => handleClick(e, link)}
          >
            <span
              style={{
                display: "flex",
                flexDirection: "column",
                gap: 2,
                flex: "1 1 auto",
                minWidth: 0,
              }}
            >
              <span
                className="sharedLinkTitle text-[#1f2d3d] group-hover/link:text-[#0f4f82] group-focus/link:text-[#0f4f82]"
                style={{
                  display: "-webkit-box",
                  WebkitBoxOrient: "vertical",
                  WebkitLineClamp: 2,
                  overflow: "hidden",
                  fontSize: 14,
                  fontWeight: 700,
                  lineHeight: 1.5,
                  wordBreak: "break-all",
                }}
              >
                {link.title}
              </span>
              {link.description !== "" && (
                <span
                  className="sharedLinkDescription"
                  style={{
                    display: "-webkit-box",
                    WebkitBoxOrient: "vertical",
                    WebkitLineClamp: 2,
                    overflow: "hidden",
                    fontSize: 12,
                    lineHeight: 1.5,
                    color: "#5f6b7a",
                    whiteSpace: "pre-wrap",
                    wordBreak: "break-all",
                  }}
                >
                  {link.description}
                </span>
              )}
            </span>
            <span
              className="sharedLinkOpen border border-solid border-[#e1e6eb] bg-white text-[#1667a8] transition-colors duration-150 group-hover/link:border-[#1667a8] group-hover/link:bg-[#1667a8] group-hover/link:text-white group-focus/link:border-[#1667a8] group-focus/link:bg-[#1667a8] group-focus/link:text-white"
              title={openLabel}
              style={{
                display: "flex",
                alignItems: "center",
                justifyContent: "center",
                flex: "0 0 auto",
                width: 28,
                height: 28,
                boxSizing: "border-box",
                borderRadius: 999,
                fontSize: 12,
              }}
            >
              <i
                className={`fa ${OPEN_MODE_ICONS[link.openMode] ?? "fa-external-link"}`}
                aria-hidden="true"
              />
              <span
                style={{
                  position: "absolute",
                  width: 1,
                  height: 1,
                  overflow: "hidden",
                  clip: "rect(0, 0, 0, 0)",
                }}
              >
                {openLabel}
              </span>
            </span>
          </a>
        );
      })}
    </div>
  );
};
