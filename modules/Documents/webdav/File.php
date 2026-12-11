<?php

/**
 * WebDAV で Office に見せるドキュメントのファイル
 *
 * GET  : 現在の版のファイルを返す（参照権限が必要。ダウンロードとして監査ログに記録）
 * PUT  : Office での上書き保存。通常の保存処理（Documents_Record_Model::save）を通して
 *        新しい版として登録する。版の採番・vtiger_attachments への登録・ハッシュ・
 *        監査ログ・電帳法の判定・フォルダ権限の確認は画面からの差し替えと同じ経路で行われる。
 */
require_once __DIR__ . '/../utils/FileHasher.php';
require_once __DIR__ . '/../utils/OfficeEdit.php';
require_once __DIR__ . '/../utils/FolderPermission.php';
require_once __DIR__ . '/../utils/AuditLogger.php';

use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\InsufficientStorage;
use Sabre\DAV\Exception\NotFound;

class Documents_WebDav_File extends Sabre\DAV\File
{
    /** @var int */
    private $notesId;

    /** @var array<string, mixed> vtiger_notes の行 */
    private $row;

    /** @var string 版の変更理由（言語キー） */
    private $changeReason = 'LBL_VERSION_OFFICE_EDIT';

    /** @var string 監査ログに残す取得経路 */
    private $accessVia = 'office';

    /**
     * @param int $notesId
     * @throws NotFound ドキュメントが無い・削除済み・外部URLの場合
     */
    public function __construct($notesId)
    {
        $this->notesId = (int) $notesId;
        $this->row = self::loadRow($this->notesId);
    }

    /**
     * ドキュメントの行を読み込む
     *
     * @param int $notesId
     * @return array<string, mixed>
     * @throws NotFound
     */
    private static function loadRow($notesId)
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery(
            "SELECT n.filename, n.filetype, n.filesize, n.filelocationtype, n.file_hash, e.modifiedtime
            FROM vtiger_notes n
            INNER JOIN vtiger_crmentity e ON e.crmid = n.notesid
            WHERE n.notesid = ? AND e.deleted = 0",
            [$notesId]
        );
        if ($result === false || $db->num_rows($result) === 0) {
            throw new NotFound('Document not found');
        }
        $row = $db->query_result_rowdata($result, 0);
        if ($row['filelocationtype'] !== 'I' || $row['filename'] === '') {
            throw new NotFound('Document has no internal file');
        }
        return $row;
    }

    /**
     * 保存したときの版の変更理由（言語キー）を変える（ブラウザでの編集など）
     */
    public function setChangeReason(string $reasonKey): void
    {
        $this->changeReason = $reasonKey;
    }

    /**
     * 取得したときに監査ログへ残す経路を変える（ブラウザでの編集など）
     */
    public function setAccessVia(string $via): void
    {
        $this->accessVia = $via;
    }

    /**
     * 保存されているファイルの更新時刻（版が変わったときだけ変わる）
     *
     * 版ごとに別のファイルとして保存されるため、項目だけの更新では変わらない。
     */
    public function getFileModifiedTime(): int
    {
        $path = Documents_FileHasher::getFilePathForRecord($this->notesId);
        if ($path === false) {
            return $this->getLastModified();
        }
        $time = @filemtime($path);
        return $time !== false ? $time : $this->getLastModified();
    }

    /**
     * 現在の版を表す値（ハッシュ。無ければ ETag）
     */
    public function getVersionId(): string
    {
        $hash = $this->column('file_hash');
        return $hash !== '' ? $hash : trim($this->getETag(), '"');
    }

    public function getName()
    {
        return decode_html($this->column('filename'));
    }

    public function getSize()
    {
        return (int) $this->column('filesize');
    }

    /**
     * 拡張子から決めた Content-Type を返す
     *
     * 保存されている filetype はアップロード時にブラウザが送った値で、利用者が自由に決められる。
     * そのまま返すと text/html などとして表示させられる（XSS）ため使わない。
     */
    public function getContentType()
    {
        return Documents_OfficeEdit::getMimeType($this->getName());
    }

    /**
     * vtiger_notes の行の値を文字列で返す
     */
    private function column(string $key): string
    {
        $value = $this->row[$key] ?? '';
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * ハッシュを ETag にする（版が変われば必ず変わる）
     *
     * ハッシュが無い（計算前の古いデータ）場合は、サイズと更新日時から作る。
     *
     * @return string
     */
    public function getETag()
    {
        $hash = $this->column('file_hash');
        if ($hash !== '') {
            return '"' . $hash . '"';
        }
        return '"' . md5($this->getSize() . ':' . $this->getLastModified()) . '"';
    }

    /**
     * @return int
     */
    public function getLastModified()
    {
        $time = strtotime($this->column('modifiedtime'));
        return $time !== false ? $time : 0;
    }

    /**
     * ファイルを返す
     *
     * @return resource
     */
    public function get()
    {
        $this->assertReadable();
        $path = Documents_FileHasher::getFilePathForRecord($this->notesId);
        if ($path === false) {
            throw new NotFound('File not found on disk');
        }
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new NotFound('File cannot be opened');
        }
        // HEAD でも sabre/dav は get() を呼ぶため、実際に取得したときだけ記録する
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if (is_string($method) && strtoupper($method) === 'GET') {
            $this->logAccess();
        }
        return $handle;
    }

    /**
     * Office での上書き保存を新しい版として登録する
     *
     * @param resource|string $data
     * @return string 新しい ETag
     */
    public function put($data)
    {
        $this->assertWritable();

        if (!ini_get('safe_mode')) {
            @set_time_limit(0);
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'frwebdav');
        if ($tmpPath === false) {
            throw new InsufficientStorage('Cannot create temporary file');
        }
        try {
            $size = $this->writeTempFile($data, $tmpPath);
            if ($size === 0) {
                // 空の PUT（ロック前の作成確認など）は版にしない
                return $this->getETag();
            }
            $this->saveAsNewVersion($tmpPath, $size);
        } finally {
            if (is_file($tmpPath)) {
                @unlink($tmpPath);
            }
        }

        $this->row = self::loadRow($this->notesId);
        return $this->getETag();
    }

    /**
     * 受け取った内容を一時ファイルへ書き出す
     *
     * @param resource|string $data
     * @param string $tmpPath
     * @return int 書き出したバイト数
     * @throws InsufficientStorage 上限超過・書き込み失敗
     */
    private function writeTempFile($data, $tmpPath)
    {
        $maxSize = Documents_Module_Model::getChunkUploadMaxSizeInBytes();
        $out = fopen($tmpPath, 'wb');
        if ($out === false) {
            throw new InsufficientStorage('Cannot write temporary file');
        }
        $size = 0;
        try {
            if (is_resource($data)) {
                while (!feof($data)) {
                    $chunk = fread($data, 1048576);
                    if ($chunk === false) {
                        break;
                    }
                    $size += strlen($chunk);
                    if ($maxSize > 0 && $size > $maxSize) {
                        throw new InsufficientStorage('File exceeds the upload limit');
                    }
                    if (fwrite($out, $chunk) === false) {
                        throw new InsufficientStorage('Cannot write temporary file');
                    }
                }
            } else {
                $size = strlen((string) $data);
                if ($maxSize > 0 && $size > $maxSize) {
                    throw new InsufficientStorage('File exceeds the upload limit');
                }
                fwrite($out, (string) $data);
            }
        } finally {
            fclose($out);
        }
        return $size;
    }

    /**
     * 一時ファイルを添付ファイルとして通常の保存処理に渡す
     *
     * @param string $tmpPath
     * @param int $size
     */
    private function saveAsNewVersion($tmpPath, $size): void
    {
        $fileName = $this->getName();
        // Documents::save_module() / insertIntoAttachment() が $_FILES を読むため、
        // 画面からのアップロード・分割アップロードと同じ形で渡す
        $previousFiles = $_FILES;
        $_FILES = [
            'filename' => [
                'name' => $fileName,
                'type' => $this->getContentType(),
                'tmp_name' => $tmpPath,
                'error' => UPLOAD_ERR_OK,
                'size' => $size,
                // Office からの保存である印（ロック中の差し替え禁止・変更理由に使う）
                'webdav' => true,
                'change_reason' => $this->changeReason,
            ],
        ];
        $_REQUEST['filename_hidden'] = $fileName;
        try {
            $recordModel = Vtiger_Record_Model::getInstanceById($this->notesId, 'Documents');
            $recordModel->set('mode', 'edit');
            $recordModel->set('id', $this->notesId);
            $recordModel->save();
        } catch (Exception $e) {
            self::logError("Documents WebDAV save failed for record {$this->notesId}: " . $e->getMessage());
            throw new Forbidden($e->getMessage());
        } finally {
            $_FILES = $previousFiles;
            unset($_REQUEST['filename_hidden']);
        }
    }

    public function delete(): void
    {
        throw new Forbidden('Documents cannot be deleted via WebDAV');
    }

    public function setName($name): void
    {
        throw new Forbidden('Documents cannot be renamed via WebDAV');
    }

    /**
     * 参照権限（標準の権限 + フォルダ権限）を確認する
     *
     * トークン発行後に権限が外された場合に備え、リクエストごとに確認する。
     */
    private function assertReadable(): void
    {
        if (!Users_Privileges_Model::isPermitted('Documents', 'DetailView', $this->notesId)
                || !Documents_FolderPermission::canAccessDocument($this->notesId)) {
            throw new Forbidden('Permission denied');
        }
    }

    /**
     * 変更権限（標準の権限 + フォルダ権限）を確認する
     */
    private function assertWritable(): void
    {
        if (!Users_Privileges_Model::isPermitted('Documents', 'EditView', $this->notesId)
                || !Documents_FolderPermission::canEditDocument($this->notesId)) {
            throw new Forbidden('Permission denied');
        }
    }

    /**
     * Office での取得をダウンロードとして記録する
     */
    private function logAccess(): void
    {
        try {
            Documents_AuditLogger::log($this->notesId, 'download', [
                'action_detail' => ['via' => $this->accessVia],
            ]);
        } catch (Exception $e) {
            self::logError("Documents WebDAV audit log failed for record {$this->notesId}: " . $e->getMessage());
        }
    }

    /**
     * エラーをログに残す
     */
    private static function logError(string $message): void
    {
        global $log;
        if (is_object($log) && method_exists($log, 'error')) {
            $log->error($message);
        }
    }
}
