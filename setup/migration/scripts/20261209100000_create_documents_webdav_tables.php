<?php

/**
 * マイグレーション: create_documents_webdav_tables
 * 生成日時: 20261209100000
 *
 * ドキュメントを Word / Excel / PowerPoint（デスクトップ版）で直接編集するための
 * WebDAV 用テーブルを作成する。
 *
 *   vtiger_notes_webdav_tokens  Office に渡す URL に埋め込む短時間トークン
 *                               （Office はブラウザのセッション Cookie を引き継げないため）
 *   vtiger_notes_webdav_locks   WebDAV の LOCK 情報。Office は LOCK できないと読み取り専用で開く。
 *                               画面からのファイル差し替えを止める判定にも使う
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261209100000_CreateDocumentsWebdavTables extends FRMigrationClass
{
    public function process()
    {
        if ($this->checkTableExists('vtiger_notes_webdav_tokens')) {
            $this->log("テーブル vtiger_notes_webdav_tokens は既に存在するためスキップします");
        } else {
            // トークンそのものは保存せず SHA-256 だけを持つ（DB が漏れても URL を作れないようにする）
            $this->db->pquery("CREATE TABLE vtiger_notes_webdav_tokens (
                tokenid INT AUTO_INCREMENT,
                token_hash CHAR(64) NOT NULL,
                notesid INT NOT NULL,
                userid INT NOT NULL,
                created_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                PRIMARY KEY (tokenid),
                UNIQUE INDEX idx_webdav_token_hash (token_hash),
                INDEX idx_webdav_token_expires (expires_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci", []);
            $this->log("vtiger_notes_webdav_tokens テーブルを作成しました");
        }

        if ($this->checkTableExists('vtiger_notes_webdav_locks')) {
            $this->log("テーブル vtiger_notes_webdav_locks は既に存在するためスキップします");
        } else {
            // created / timeout は sabre/dav の LockInfo に合わせて UNIX 時刻・秒で持つ
            $this->db->pquery("CREATE TABLE vtiger_notes_webdav_locks (
                lockid INT AUTO_INCREMENT,
                notesid INT NOT NULL,
                uri VARCHAR(1000) NOT NULL,
                token VARCHAR(100) NOT NULL,
                owner TEXT DEFAULT NULL,
                scope TINYINT NOT NULL DEFAULT 1,
                depth TINYINT NOT NULL DEFAULT 0,
                timeout INT UNSIGNED NOT NULL DEFAULT 0,
                created INT UNSIGNED NOT NULL DEFAULT 0,
                userid INT NOT NULL,
                PRIMARY KEY (lockid),
                UNIQUE INDEX idx_webdav_lock_token (token),
                INDEX idx_webdav_lock_notesid (notesid)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci", []);
            $this->log("vtiger_notes_webdav_locks テーブルを作成しました");
        }

        $this->log("マイグレーション create_documents_webdav_tables が正常に完了しました");
    }
}
