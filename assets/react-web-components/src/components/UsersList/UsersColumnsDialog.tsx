import React, { useState } from "react";
import type { UserFieldBlock, UserFieldDef } from "@/types/userList";
import { FIXED_COLUMN } from "./columns";
import { Modal, ModalHeader } from "./UsersBulkDialog";

const DRAG_IMAGE = "layouts/v7/skins/images/drag.png";

interface UsersColumnsDialogProps {
  t: (key: string) => string;
  fields: UserFieldDef[];
  blocks: UserFieldBlock[];
  /** 表示中の列（「姓」を除く） */
  columns: string[];
  onSave: (columns: string[]) => void;
  onCancel: () => void;
}

/** 列の設定。「姓」は常に左端で外せない */
export const UsersColumnsDialog: React.FC<UsersColumnsDialogProps> = ({
  t,
  fields,
  blocks,
  columns,
  onSave,
  onCancel,
}) => {
  const [order, setOrder] = useState<string[]>(columns);
  const [query, setQuery] = useState("");
  const [openBlocks, setOpenBlocks] = useState<Set<string>>(
    () => new Set(blocks.length ? [blocks[0].key] : []),
  );
  const [dragKey, setDragKey] = useState<string | null>(null);
  const [dropTarget, setDropTarget] = useState<{
    key: string;
    after: boolean;
  } | null>(null);

  const fieldOf = (name: string) => fields.find((f) => f.name === name);
  const fixed = fieldOf(FIXED_COLUMN);
  const q = query.trim().toLowerCase();

  const toggleBlock = (key: string) =>
    setOpenBlocks((prev) => {
      const next = new Set(prev);
      if (next.has(key)) next.delete(key);
      else next.add(key);
      return next;
    });

  const drop = (target: string, after: boolean) => {
    if (!dragKey || dragKey === target) return;
    setOrder((prev) => {
      const next = prev.filter((k) => k !== dragKey);
      const index = next.indexOf(target);
      next.splice(index + (after ? 1 : 0), 0, dragKey);
      return next;
    });
  };

  const isAfter = (e: React.DragEvent<HTMLLIElement>) => {
    const rect = e.currentTarget.getBoundingClientRect();
    return e.clientY > rect.top + rect.height / 2;
  };

  const item = (field: UserFieldDef, removable: boolean) => (
    <li
      key={field.name}
      className={`item${
        dropTarget?.key === field.name
          ? dropTarget.after
            ? " ul-drop-after"
            : " ul-drop-before"
          : ""
      }`}
      draggable={removable}
      style={dragKey === field.name ? { opacity: 0.5 } : undefined}
      onDragStart={(e) => {
        setDragKey(field.name);
        e.dataTransfer.effectAllowed = "move";
        e.dataTransfer.setData("text/plain", field.name);
      }}
      onDragEnd={() => {
        setDragKey(null);
        setDropTarget(null);
      }}
      onDragOver={(e) => {
        if (!removable || !dragKey) return;
        e.preventDefault();
        setDropTarget({ key: field.name, after: isAfter(e) });
      }}
      onDragLeave={() => setDropTarget(null)}
      onDrop={(e) => {
        if (!removable) return;
        e.preventDefault();
        drop(field.name, isAfter(e));
        setDropTarget(null);
      }}
    >
      <span className="dragContainer">
        <img
          src={DRAG_IMAGE}
          className="cursorPointerMove"
          title={t("LBL_DRAG")}
          alt=""
        />
      </span>
      <span className="fieldLabel">{field.label}</span>
      {removable ? (
        <span
          className="pull-right removeField"
          role="button"
          tabIndex={0}
          aria-label={`${field.label}: ${t("LBL_REMOVE")}`}
          onClick={() =>
            setOrder((prev) => prev.filter((k) => k !== field.name))
          }
          onKeyDown={(e) => {
            if (e.key === "Enter" || e.key === " ") {
              e.preventDefault();
              setOrder((prev) => prev.filter((k) => k !== field.name));
            }
          }}
        >
          <i className="fa fa-times" title={t("LBL_REMOVE")} />
        </span>
      ) : (
        <span className="pull-right muted" style={{ fontSize: 11 }}>
          {t("LBL_USERS_ALWAYS_SHOWN")}
        </span>
      )}
    </li>
  );

  return (
    <Modal onClose={onCancel} closeOn="backdrop" labelledBy="ul-columns-title">
      <div className="modal-dialog modal-lg configColumnsContainer">
        <div className="modal-content">
          <ModalHeader
            id="ul-columns-title"
            title={`${t("LBL_CONFIG_COLUMNS")} - ${t("Users")}`}
            closeLabel={t("LBL_USERS_CLOSE")}
            onClose={onCancel}
          />
          <div className="modal-body">
            <div className="row">
              <div className="col-lg-6 selectedFieldsContainer">
                <h5>{t("LBL_SELECTED_FIELDS")}</h5>
                <div className="selectedFieldsListContainer">
                  <ul className="ul-selected-fields">
                    {fixed && item(fixed, false)}
                    {order.map((name) => {
                      const field = fieldOf(name);
                      return field ? item(field, true) : null;
                    })}
                  </ul>
                </div>
              </div>
              <div className="col-lg-6 availFiedlsContainer">
                <div className="row">
                  <div className="col-lg-10">
                    <h5>{t("LBL_AVAILABLE_FIELDS")}</h5>
                    <input
                      type="text"
                      className="inputElement searchAvailFields"
                      placeholder={t("LBL_SEARCH_FIELDS")}
                      aria-label={t("LBL_SEARCH_FIELDS")}
                      value={query}
                      onChange={(e) => setQuery(e.target.value)}
                    />
                    <div className="panel-group avialFieldsListContainer">
                      <div className="panel panel-default" id="avialFieldsList">
                        {blocks.map((block) => {
                          const available = fields.filter(
                            (f) =>
                              f.block === block.key &&
                              f.name !== FIXED_COLUMN &&
                              !order.includes(f.name) &&
                              (!q || f.label.toLowerCase().includes(q)),
                          );
                          const opened = openBlocks.has(block.key) || !!q;
                          return (
                            <div className="instafilta-section" key={block.key}>
                              <div className="availFieldBlock" role="tab">
                                <a
                                  className="fieldLabel"
                                  href="#"
                                  aria-expanded={opened}
                                  onClick={(e) => {
                                    e.preventDefault();
                                    toggleBlock(block.key);
                                  }}
                                >
                                  <i
                                    className={`fa ${opened ? "fa-caret-down" : "fa-caret-right"}`}
                                    aria-hidden="true"
                                  />
                                  <span>{block.label}</span>
                                </a>
                              </div>
                              <div
                                className={`panel-collapse collapse${opened ? " in" : ""}`}
                              >
                                <div className="panel-body">
                                  {available.length ? (
                                    available.map((f) => (
                                      <div
                                        key={f.name}
                                        className="instafilta-target item"
                                        role="button"
                                        tabIndex={0}
                                        onClick={() =>
                                          setOrder((prev) => [...prev, f.name])
                                        }
                                        onKeyDown={(e) => {
                                          if (
                                            e.key === "Enter" ||
                                            e.key === " "
                                          ) {
                                            e.preventDefault();
                                            setOrder((prev) => [
                                              ...prev,
                                              f.name,
                                            ]);
                                          }
                                        }}
                                      >
                                        <span className="fieldLabel">
                                          {f.label}
                                        </span>
                                      </div>
                                    ))
                                  ) : (
                                    <div
                                      className="muted"
                                      style={{ padding: "4px 0" }}
                                    >
                                      {t("LBL_USERS_NO_AVAILABLE_FIELDS")}
                                    </div>
                                  )}
                                </div>
                              </div>
                            </div>
                          );
                        })}
                      </div>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div className="modal-footer">
            <button
              type="button"
              className="btn btn-success"
              onClick={() => onSave(order)}
            >
              <strong>{t("LBL_UPDATE_LIST")}</strong>
            </button>
            <a
              href="#"
              className="cancelLink"
              onClick={(e) => {
                e.preventDefault();
                onCancel();
              }}
            >
              {t("LBL_CANCEL")}
            </a>
          </div>
        </div>
      </div>
    </Modal>
  );
};
