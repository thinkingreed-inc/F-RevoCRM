<?php

/**
 * WebDAV のロックを vtiger_notes_webdav_locks に保存する sabre/dav のバックエンド
 *
 * 1 リクエストで扱うドキュメントは 1 件（トークンにひも付く）なので、
 * そのドキュメントのロックだけを読み書きする。
 * URL はユーザーごとに異なる（トークンを含む）が、sabre/dav から渡される uri は
 * トークン以降の「<docid>/<ファイル名>」なので、別ユーザーのロックとも突き合う。
 * これで別の人が同時に開いたときは読み取り専用で開かれる。
 */
require_once __DIR__ . '/../utils/OfficeEdit.php';

use Sabre\DAV\Locks\Backend\BackendInterface;
use Sabre\DAV\Locks\LockInfo;

class Documents_WebDav_LockBackend implements BackendInterface
{
    /** @var int */
    private $notesId;

    /** @var int */
    private $userId;

    /** @var int|null リクエストのトークン（ロックの間、期限を延ばす） */
    private $tokenId;

    /**
     * @param int $notesId 対象のドキュメント
     * @param int $userId 操作するユーザー（ロックの持ち主として記録する）
     * @param int|null $tokenId リクエストのトークン
     */
    public function __construct($notesId, $userId, $tokenId = null)
    {
        $this->notesId = (int) $notesId;
        $this->userId = (int) $userId;
        $this->tokenId = $tokenId !== null ? (int) $tokenId : null;
    }

    /**
     * {@inheritdoc}
     *
     * @return array<int, LockInfo>
     */
    public function getLocks($uri, $returnChildLocks)
    {
        $uri = trim((string) $uri, '/');
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT owner, token, timeout, created, scope, depth, uri
            FROM vtiger_notes_webdav_locks
            WHERE notesid = ? AND (timeout = 0 OR created + timeout > ?)",
            [$this->notesId, time()]
        );

        $locks = [];
        $count = $result ? $db->num_rows($result) : 0;
        for ($i = 0; $i < $count; $i++) {
            $row = $db->query_result_rowdata($result, $i);
            $lockUri = trim((string) $row['uri'], '/');
            if (!$this->matches($uri, $lockUri, (int) $row['depth'], $returnChildLocks)) {
                continue;
            }
            $lockInfo = new LockInfo();
            // ブラウザでの編集（WOPI）のロックは owner に WOPI のロック ID を入れているため、Office には見せない
            $lockInfo->owner = strpos((string) $row['token'], 'wopi:') === 0
                ? '' : decode_html((string) $row['owner']);
            $lockInfo->token = $row['token'];
            $lockInfo->timeout = (int) $row['timeout'];
            $lockInfo->created = (int) $row['created'];
            $lockInfo->scope = (int) $row['scope'];
            $lockInfo->depth = (int) $row['depth'];
            $lockInfo->uri = $lockUri;
            $locks[] = $lockInfo;
        }
        return $locks;
    }

    /**
     * 要求された uri に、そのロックが効くか
     *
     * @param string $uri 要求された uri
     * @param string $lockUri ロックされた uri
     * @param int $depth ロックの深さ（0 以外は配下にも効く）
     * @param bool $returnChildLocks 配下のロックも返すか
     * @return bool
     */
    private function matches($uri, $lockUri, $depth, $returnChildLocks)
    {
        if ($uri === $lockUri) {
            return true;
        }
        // 親がロックされている
        if ($depth !== 0 && ($lockUri === '' || strpos($uri, $lockUri . '/') === 0)) {
            return true;
        }
        // 配下がロックされている
        if ($returnChildLocks && ($uri === '' || strpos($lockUri, $uri . '/') === 0)) {
            return true;
        }
        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function lock($uri, LockInfo $lockInfo)
    {
        $uri = trim((string) $uri, '/');
        // ロック時間はシステム変数（DOCUMENTS_OFFICE_LOCK_MINUTES）で決める。
        // Office は長め（1時間など）を要求してくるが、応答で返した時間に合わせて更新し直す
        $maxTimeout = Documents_OfficeEdit::getLockTimeout();
        $timeout = (int) $lockInfo->timeout;
        if ($timeout <= 0 || $timeout > $maxTimeout) {
            $timeout = $maxTimeout;
        }
        $lockInfo->timeout = $timeout;
        $lockInfo->created = time();
        $lockInfo->uri = $uri;

        $db = PearDatabase::getInstance();
        $existing = $db->pquery(
            "SELECT lockid FROM vtiger_notes_webdav_locks WHERE token = ? AND notesid = ?",
            [$lockInfo->token, $this->notesId]
        );
        if ($existing && $db->num_rows($existing) > 0) {
            // 更新（Office は編集中、期限前に LOCK をやり直す）
            $db->pquery(
                "UPDATE vtiger_notes_webdav_locks
                SET owner = ?, timeout = ?, scope = ?, depth = ?, uri = ?, created = ?
                WHERE token = ? AND notesid = ?",
                [$lockInfo->owner, $timeout, (int) $lockInfo->scope, (int) $lockInfo->depth,
                    $uri, $lockInfo->created, $lockInfo->token, $this->notesId]
            );
        } else {
            $db->pquery(
                "INSERT INTO vtiger_notes_webdav_locks
                    (notesid, uri, token, owner, scope, depth, timeout, created, userid)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$this->notesId, $uri, $lockInfo->token, $lockInfo->owner, (int) $lockInfo->scope,
                    (int) $lockInfo->depth, $timeout, $lockInfo->created, $this->userId]
            );
        }
        $this->extendTokenUntil($lockInfo->created + $timeout);
        return true;
    }

    /**
     * 保存（PUT）した人のロックを、今からロック時間だけ延ばす
     *
     * Office は LOCK を更新し続けるが、保存したことは「まだ編集中」の確かな印なので、
     * 更新を待たずに延ばす。延ばすのは、このドキュメントを保存したユーザー自身の
     * まだ切れていないロックだけ（切れたロックを生き返らせたり、他人のロックを延ばしたりしない）。
     *
     * @return int 延ばしたロックの件数
     */
    public function refreshOwnLocks(): int
    {
        $now = time();
        $timeout = Documents_OfficeEdit::getLockTimeout();
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "UPDATE vtiger_notes_webdav_locks SET created = ?, timeout = ?
            WHERE notesid = ? AND userid = ? AND (timeout = 0 OR created + timeout > ?)",
            [$now, $timeout, $this->notesId, $this->userId, $now]
        );
        $count = $result !== false ? (int) $db->getAffectedRowCount($result) : 0;
        if ($count > 0) {
            $this->extendTokenUntil($now + $timeout);
        }
        return $count;
    }

    /**
     * 編集中（ロックの間）はトークンを切らさない
     *
     * 期限ちょうどだと更新の LOCK が間に合わないことがあるため、少し余裕を持たせる。
     *
     * @param int $lockExpiresAt ロックの期限（UNIX 時刻）
     */
    private function extendTokenUntil(int $lockExpiresAt): void
    {
        if ($this->tokenId !== null) {
            Documents_OfficeEdit::extendToken($this->tokenId, $lockExpiresAt + 60);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function unlock($uri, LockInfo $lockInfo)
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "DELETE FROM vtiger_notes_webdav_locks WHERE notesid = ? AND token = ?",
            [$this->notesId, $lockInfo->token]
        );
        return $result !== false && $db->getAffectedRowCount($result) > 0;
    }
}
