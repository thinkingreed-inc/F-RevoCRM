<?php

require_once 'include/events/include.inc';
require_once 'modules/ModTracker/ModTracker.php';

/**
 * 改版の処理（詳細画面の「改版」と、ほかの機能からの呼び出しの両方で使う）
 *
 * 使い方（ほかの機能から）:
 *   $result = RecordVersion_Revision_Model::revise($recordId, '改版理由');
 *   if (!$result['success']) { ... $result['message'] ... }
 *
 * 処理の流れ（仕様 表B）
 * 1. 改版理由・版管理の対象・権限を確かめる
 * 2. 「改版の前」のイベント（止める理由が返れば改版しない）
 * 3. 1 回のトランザクションで、行ロックをかけて版番号を確かめ、
 *    過去の版の保存・版番号の更新・更新履歴への 1 件の記録を行う（途中で失敗したら何も変えない）
 *    ワークフローは動かさない（レコードの保存処理は通さない）
 * 4. 「改版のあと」のイベント（失敗しても改版は取り消さない）
 */
class RecordVersion_Revision_Model
{
    public const EVENT_BEFORE = 'recordversion.beforerevise';
    public const EVENT_AFTER = 'recordversion.afterrevise';

    /** @var int|null 過去の版の JSON の大きさの上限（バイト）。null なら DB の設定から決める。テストで小さくするために使う */
    public static ?int $maxSnapshotBytes = null;

    /** 行ロックが取れなかったときの MySQL のエラー番号（ロック待ちの時間切れ・デッドロック） */
    private const LOCK_ERROR_CODES = [1205, 1213];

    /** 改版のトランザクションを開いているか */
    private static bool $transactionOpen = false;

    /** 処理が止まったときにトランザクションを閉じる関数を登録したか */
    private static bool $shutdownRegistered = false;

    /**
     * @param int $recordId 改版するレコード
     * @param string $reason 改版理由（必須、1,000 文字まで）
     * @param int|null $expectedVersionNo 画面で見ていた版番号（違えば「ほかの利用者が改版しました」で止める）。確かめないなら null
     * @param int|null $revisedBy 改版者のユーザー ID。null なら処理を動かしている利用者
     * @param bool $checkPermission 呼んだ利用者の編集権限を確かめるか（利用者のいない呼び出しでは false にできる）
     * @return array{success: bool, message: string, version_no: int}
     */
    public static function revise(int $recordId, string $reason, ?int $expectedVersionNo = null, ?int $revisedBy = null, bool $checkPermission = true): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            return self::failure('LBL_REASON_REQUIRED');
        }
        if (mb_strlen($reason) > RecordVersion_Config_Model::MAX_REASON_LENGTH) {
            return self::failure('LBL_REASON_TOO_LONG');
        }

        $moduleName = self::getActiveRecordModule($recordId);
        if ($moduleName === '') {
            return self::failure('LBL_RECORD_NOT_FOUND');
        }
        if (!RecordVersion_Config_Model::isEnabled($moduleName)) {
            return self::failure('LBL_NOT_TARGET_MODULE');
        }
        if ($checkPermission && !Users_Privileges_Model::isPermitted($moduleName, 'EditView', $recordId)) {
            return self::failure('LBL_PERMISSION_DENIED', 'Vtiger');
        }
        $userId = $revisedBy ?? self::getCurrentUserId();

        $currentVersionNo = max(1, RecordVersion_Config_Model::getCurrentVersionNo($recordId));
        if ($expectedVersionNo !== null && $expectedVersionNo !== $currentVersionNo) {
            return self::failure('LBL_ALREADY_REVISED');
        }

        $event = new RecordVersion_ReviseEvent_Model($recordId, $moduleName, $currentVersionNo, $currentVersionNo + 1, $reason, $userId);
        self::triggerEvent(self::EVENT_BEFORE, $event);
        if ($event->isStopped()) {
            return ['success' => false, 'message' => $event->getStopReason(), 'version_no' => $currentVersionNo];
        }

        $saved = self::saveRevision($recordId, $moduleName, $reason, $userId, $expectedVersionNo);
        if (!$saved['success']) {
            return $saved;
        }

        $afterEvent = new RecordVersion_ReviseEvent_Model($recordId, $moduleName, $saved['version_no'] - 1, $saved['version_no'], $reason, $userId);
        try {
            self::triggerEvent(self::EVENT_AFTER, $afterEvent);
        } catch (Throwable $e) {
            // 改版は確定しているので取り消さない（仕様 動作定義 No.25）
            global $log;
            $log->error('RecordVersion: afterrevise handler failed for record ' . $recordId . ': ' . $e->getMessage());
        }
        return $saved;
    }

    /**
     * 過去の版の保存と版番号の更新を、1 回のトランザクションで行う
     *
     * @return array{success: bool, message: string, version_no: int}
     */
    private static function saveRevision(int $recordId, string $moduleName, string $reason, int $userId, ?int $expectedVersionNo): array
    {
        $db = PearDatabase::getInstance();
        self::beginTransaction();
        try {
            // 行ロックをかけて、ほかの改版と同時に進まないようにする（同じ利用者の別の画面・ボタンの 2 度押しも含む）
            $lockResult = $db->pquery(
                'SELECT ' . RecordVersion_Config_Model::FIELD_COLUMN . ' AS version_no, createdtime FROM ' . RecordVersion_Config_Model::FIELD_TABLE
                . ' WHERE crmid = ? AND deleted = 0 FOR UPDATE',
                [$recordId]
            );
            if ($lockResult === false) {
                // 行ロックが取れない（ほかの処理がロックしたまま）ときは、レコードが無いのとは分けて伝える
                $errorNo = RecordVersion_Util_Helper::toInt($db->database->ErrorNo());
                return self::rollback(in_array($errorNo, self::LOCK_ERROR_CODES, true) ? 'LBL_RECORD_LOCKED' : 'LBL_REVISE_FAILED');
            }
            $rows = RecordVersion_Util_Helper::fetchRawRows($lockResult);
            if (empty($rows)) {
                return self::rollback('LBL_RECORD_NOT_FOUND');
            }
            $currentVersionNo = max(1, RecordVersion_Util_Helper::toInt($rows[0]['version_no'] ?? 0));
            if ($expectedVersionNo !== null && $expectedVersionNo !== $currentVersionNo) {
                return self::rollback('LBL_ALREADY_REVISED');
            }
            $newVersionNo = $currentVersionNo + 1;
            $now = date('Y-m-d H:i:s');
            $validFrom = self::getValidFrom($recordId, RecordVersion_Util_Helper::toStr($rows[0]['createdtime'] ?? ''), $now);

            $record = Vtiger_Record_Model::getInstanceById($recordId, $moduleName);
            $revisedByName = RecordVersion_Util_Helper::toStr(getUserFullName($userId));
            $snapshot = self::runAsAdmin(function () use ($record, $currentVersionNo, $revisedByName): array {
                return RecordVersion_Snapshot_Model::build($record, $currentVersionNo, $revisedByName);
            });

            // 大きすぎて DB に保存できない（関連するレコードが多すぎる）ときは、何も変えずに止める
            $json = RecordVersion_Version_Model::encodeSnapshot($snapshot);
            unset($snapshot);
            if (strlen($json) > self::getMaxSnapshotBytes()) {
                return self::rollback('LBL_TOO_MANY_RELATED_RECORDS');
            }
            RecordVersion_Version_Model::insert($recordId, $moduleName, $currentVersionNo, $reason, $userId, $validFrom, $now, $json);
            $db->pquery(
                'UPDATE ' . RecordVersion_Config_Model::FIELD_TABLE . ' SET ' . RecordVersion_Config_Model::FIELD_COLUMN
                . ' = ?, modifiedtime = ?, modifiedby = ? WHERE crmid = ?',
                [$newVersionNo, $now, $userId, $recordId]
            );
            self::recordModTracker($recordId, $moduleName, $userId, $now, $currentVersionNo, $newVersionNo);

            if ($db->database->HasFailedTrans()) {
                return self::rollback('LBL_REVISE_FAILED');
            }
            self::$transactionOpen = false;
            if (!$db->database->CompleteTrans()) {
                return self::failure('LBL_REVISE_FAILED');
            }
        } catch (Throwable $e) {
            global $log;
            $log->error('RecordVersion: revise failed for record ' . $recordId . ': ' . $e->getMessage());
            if ($e->getCode() === RecordVersion_Snapshot_Model::ERROR_TOO_LARGE) {
                return self::rollback('LBL_TOO_MANY_RELATED_RECORDS');
            }
            return self::rollback('LBL_REVISE_FAILED');
        } finally {
            // どの道を通っても、開いたままのトランザクションを残さない
            self::rollbackOpenTransaction();
        }
        return ['success' => true, 'message' => '', 'version_no' => $newVersionNo];
    }

    /**
     * 改版のトランザクションを開く
     *
     * PearDatabase::startTransaction() は何もしない（AUTOCOMMIT のまま）ため、ADOdb のトランザクションを直接使う。
     * 処理が途中で止まった（die()・exit・Fatal error。catch・finally は動かない）ときにも閉じるよう、
     * 終了時に動く関数を登録する。DB の接続が持続的接続のときは、閉じないとトランザクションと行ロックが
     * 接続に残り、以後の改版が止まるため。
     */
    private static function beginTransaction(): void
    {
        if (!self::$shutdownRegistered) {
            register_shutdown_function([self::class, 'rollbackOpenTransaction']);
            self::$shutdownRegistered = true;
        }
        PearDatabase::getInstance()->database->StartTrans();
        self::$transactionOpen = true;
    }

    /**
     * 開いたままの改版のトランザクションがあれば、ロールバックして閉じる（開いていなければ何もしない）
     *
     * 処理が止まったときに PHP から呼ばれるため public にしている。
     */
    public static function rollbackOpenTransaction(): void
    {
        if (!self::$transactionOpen) {
            return;
        }
        self::$transactionOpen = false;
        $db = PearDatabase::getInstance();
        $db->database->FailTrans();
        $db->database->CompleteTrans();
    }

    /**
     * 今回保存する版が有効になった日時（前の版を改版した日時。前の版が無ければレコードの作成日時）
     */
    private static function getValidFrom(int $recordId, string $createdTime, string $now): string
    {
        $db = PearDatabase::getInstance();
        $rows = RecordVersion_Util_Helper::fetchRawRows($db->pquery(
            'SELECT revised_at FROM ' . RecordVersion_Config_Model::VERSIONS_TABLE . ' WHERE crmid = ? ORDER BY version_no DESC LIMIT 1',
            [$recordId]
        ));
        $previous = RecordVersion_Util_Helper::toStr($rows[0]['revised_at'] ?? '');
        if ($previous !== '') {
            return $previous;
        }
        return $createdTime !== '' ? $createdTime : $now;
    }

    /**
     * 過去の版の JSON の大きさの上限
     *
     * DB が 1 回に受け取れる大きさ（max_allowed_packet）の半分にする。値は SQL の中に埋め込まれ、
     * 引用符などのエスケープで大きくなるため、余裕を持たせる。
     */
    private static function getMaxSnapshotBytes(): int
    {
        if (self::$maxSnapshotBytes !== null) {
            return self::$maxSnapshotBytes;
        }
        $db = PearDatabase::getInstance();
        $rows = RecordVersion_Util_Helper::fetchRawRows($db->pquery('SELECT @@max_allowed_packet AS packet', []));
        $packet = RecordVersion_Util_Helper::toInt($rows[0]['packet'] ?? 0);
        // 読めなかったときは MySQL 8 の既定値（64MB）として扱う
        return intdiv($packet > 0 ? $packet : 67108864, 2);
    }

    /**
     * 更新履歴に「版 1→2」を 1 件だけ記録する（更新履歴を使っていないモジュールでは記録しない）
     */
    private static function recordModTracker(int $recordId, string $moduleName, int $userId, string $now, int $from, int $to): void
    {
        if (!ModTracker::isTrackingEnabledForModule($moduleName)) {
            return;
        }
        $db = PearDatabase::getInstance();
        $id = $db->getUniqueId('vtiger_modtracker_basic');
        $db->pquery(
            'INSERT INTO vtiger_modtracker_basic (id, crmid, module, whodid, changedon, status) VALUES (?, ?, ?, ?, ?, ?)',
            [$id, $recordId, $moduleName, $userId, $now, ModTracker::$UPDATED]
        );
        $db->pquery(
            'INSERT INTO vtiger_modtracker_detail (id, fieldname, prevalue, postvalue) VALUES (?, ?, ?, ?)',
            [$id, RecordVersion_Config_Model::FIELD_NAME, (string) $from, (string) $to]
        );
    }

    /**
     * 過去の版には、改版した人の権限に関係なくすべての項目・関連レコードを保存する（表示するときに今の権限で絞る）
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private static function runAsAdmin(callable $callback): mixed
    {
        global $current_user;
        $savedUser = $current_user;
        $admin = Users::getActiveAdminUser();
        // global で宣言した変数への代入は $GLOBALS['current_user'] にも反映される（vglobal() と同じ）
        $current_user = $admin;
        try {
            return $callback();
        } finally {
            $current_user = $savedUser;
        }
    }

    private static function triggerEvent(string $eventName, RecordVersion_ReviseEvent_Model $event): void
    {
        $manager = new VTEventsManager(PearDatabase::getInstance());
        $manager->triggerEvent($eventName, $event);
    }

    /**
     * 削除されていないレコードのモジュール名（無ければ空）
     */
    private static function getActiveRecordModule(int $recordId): string
    {
        if ($recordId <= 0) {
            return '';
        }
        $db = PearDatabase::getInstance();
        $rows = RecordVersion_Util_Helper::fetchRows($db->pquery(
            'SELECT setype FROM vtiger_crmentity WHERE crmid = ? AND deleted = 0',
            [$recordId]
        ));
        return empty($rows) ? '' : RecordVersion_Util_Helper::toStr($rows[0]['setype'] ?? '');
    }

    private static function getCurrentUserId(): int
    {
        global $current_user;
        if (is_object($current_user) && isset($current_user->id)) {
            return RecordVersion_Util_Helper::toInt($current_user->id);
        }
        return RecordVersion_Util_Helper::toInt(Users::getActiveAdminId());
    }

    /**
     * @return array{success: bool, message: string, version_no: int}
     */
    private static function rollback(string $messageKey): array
    {
        self::rollbackOpenTransaction();
        return self::failure($messageKey);
    }

    /**
     * @return array{success: bool, message: string, version_no: int}
     */
    private static function failure(string $messageKey, string $module = RecordVersion_Config_Model::MODULE_NAME): array
    {
        return [
            'success' => false,
            'message' => RecordVersion_Util_Helper::toStr(vtranslate($messageKey, $module)),
            'version_no' => 0,
        ];
    }
}
