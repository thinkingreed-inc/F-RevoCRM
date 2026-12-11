<?php
/**
 * 電子帳簿保存法対応 API
 *
 * 電帳法メタデータの保存、関連チェック、ハッシュ検証、監査ログ取得を提供する。
 */
require_once 'modules/Documents/utils/FileHasher.php';
require_once 'modules/Documents/utils/AuditLogger.php';
require_once 'modules/Documents/utils/ComplianceChecker.php';
require_once 'modules/Documents/utils/DeadlineCalculator.php';
require_once 'modules/Documents/utils/FolderPermission.php';

class Documents_ComplianceAPI_Api extends Vtiger_Api_Controller {

    public function requiresPermission(Vtiger_Request $request) {
        $permissions = parent::requiresPermission($request);
        $mode = $request->get('mode');
        if (in_array($mode, array('batch_verify_hash', 'compliance_report'))) {
            $permissions[] = array('module_parameter' => 'module', 'action' => 'DetailView', 'is_admin' => true);
        } else {
            $permissions[] = array('module_parameter' => 'module', 'action' => 'DetailView');
        }
        return $permissions;
    }

    /**
     * 読み取り系以外（電帳法情報の保存、ハッシュ検証＝監査ログへの記録）は POST と CSRF トークンを必須にする。
     * 既定（validateReadAccess）は Referer しか見ず、GET でも通るため、罠のリンクを踏ませるだけで実行させられる
     */
    public function validateRequest(Vtiger_Request $request) {
        if (in_array($request->get('mode'), array('check_related', 'get_audit_log', 'compliance_report', 'check_compliance'), true)) {
            return $request->validateReadAccess();
        }
        return $request->validateWriteAccess();
    }

    protected function processApi(Vtiger_Request $request) {
        $mode = $request->get('mode');
        switch ($mode) {
            case 'save_compliance':
                return $this->sendSuccess($this->saveCompliance($request));
            case 'check_related':
                return $this->sendSuccess($this->checkRelated($request));
            case 'verify_hash':
                return $this->sendSuccess($this->verifyHash($request));
            case 'batch_verify_hash':
                return $this->sendSuccess($this->batchVerifyHash($request));
            case 'get_audit_log':
                return $this->sendSuccess($this->getAuditLog($request));
            case 'compliance_report':
                return $this->sendSuccess($this->complianceReport($request));
            case 'check_compliance':
                return $this->sendSuccess($this->checkCompliance($request));
            default:
                $this->sendError('Invalid mode: ' . $mode, 400);
        }
    }

    /**
     * 電帳法メタデータの保存
     */
    private function saveCompliance(Vtiger_Request $request) {
        $notesId = $this->getAccessibleNotesId($request);

        // 参照のみのフォルダに入っているドキュメントは電帳法情報も変更させない
        if (!Documents_FolderPermission::canEditDocument($notesId)) {
            throw new Exception(vtranslate('LBL_DOCUMENT_READONLY', 'Documents'));
        }

        $db = PearDatabase::getInstance();

        // 変更前の値を取得（監査ログ用）
        $beforeSnapshot = Documents_AuditLogger::snapshotFields($notesId);

        // 更新カラム組み立て
        $updates = array();
        $params = array();

        // 数値として解釈できない解像度は保存前に弾く（例外になる）
        $rawResolution = $request->get('scan_resolution_dpi');
        $resolution = (trim((string) $rawResolution) === '')
            ? $rawResolution
            : Documents_ComplianceChecker::normalizeResolution($rawResolution);

        $fields = array(
            'document_category' => $request->get('document_category'),
            'preservation_type' => $request->get('preservation_type'),
            'receipt_date' => $request->get('receipt_date'),
            'scan_resolution_dpi' => $resolution,
            'scan_color_type' => $request->get('scan_color_type'),
            'original_paper_size' => $request->get('original_paper_size'),
            // スキャン実施者・スキャン日時もこの経路で保存する
            'scanned_by' => $request->get('scanned_by'),
            'scanned_at' => $request->get('scanned_at'),
        );

        foreach ($fields as $field => $value) {
            if ($value !== null && $value !== '') {
                $updates[] = "$field = ?";
                $params[] = $value;
            }
        }

        if (!empty($updates)) {
            $params[] = $notesId;
            $result = $db->pquery(
                "UPDATE vtiger_notes SET " . implode(', ', $updates) . " WHERE notesid = ?",
                $params
            );
            if ($result === false) {
                throw new Exception(vtranslate('LBL_COMPLIANCE_SAVE_FAILED', 'Documents'));
            }
        }

        // 入力期限の自動計算（スキャナ保存で受領日がある場合。対象外になったら値を消す）
        $deadline = Documents_DeadlineCalculator::recalculate($notesId);

        // 監査ログ記録（項目値が実際に変わった場合のみ）
        $afterSnapshot = Documents_AuditLogger::snapshotFields($notesId);
        Documents_AuditLogger::logFieldChanges($notesId, $beforeSnapshot, $afterSnapshot);

        // 適合チェック実行
        $complianceResult = Documents_ComplianceChecker::check($notesId);

        return array(
            'success' => true,
            'notesid' => $notesId,
            'compliance_status' => $complianceResult['status'],
            'issues' => $complianceResult['issues'],
            'input_deadline' => $deadline['input_deadline'],
            'input_deadline_status' => $deadline['input_deadline_status'],
        );
    }

    /**
     * 関連レコードチェック
     */
    private function checkRelated(Vtiger_Request $request) {
        $notesId = $this->getAccessibleNotesId($request);
        return Documents_ComplianceChecker::checkRelatedRecords($notesId);
    }

    /**
     * リクエストのドキュメントIDを取り出し、参照できることを確認する
     *
     * フォルダ権限が無いドキュメントは、存在の有無を漏らさないため
     * 「見つからない」として扱う。
     *
     * @param Vtiger_Request $request
     * @return int
     * @throws Exception
     */
    private function getAccessibleNotesId(Vtiger_Request $request) {
        $notesId = (int) $request->get('notesid');
        if (empty($notesId)) {
            throw new Exception('notesid is required');
        }
        if (!Documents_FolderPermission::canAccessDocument($notesId)) {
            throw new Exception('Document not found');
        }
        return $notesId;
    }

    /**
     * ハッシュ検証
     */
    private function verifyHash(Vtiger_Request $request) {
        $notesId = $this->getAccessibleNotesId($request);

        $result = Documents_FileHasher::verifyHash($notesId);

        // 監査ログ記録
        Documents_AuditLogger::logVerify($notesId, $result['valid'], $result['message']);

        return $result;
    }

    /**
     * 一括ハッシュ検証
     */
    private function batchVerifyHash(Vtiger_Request $request) {
        $notesIds = $request->get('notesids');
        if (!is_array($notesIds)) {
            throw new Exception('notesids array is required');
        }
        // 0件の指定はエラーではなく、件数0の結果を返す
        // 参照できないドキュメントは対象から除く（存在の有無を漏らさない）
        $notesIds = Documents_FolderPermission::filterAccessibleDocuments($notesIds);

        $results = array();
        $valid = 0;
        $invalid = 0;
        $errors = 0;

        foreach ($notesIds as $notesId) {
            $notesId = (int) $notesId;
            $result = Documents_FileHasher::verifyHash($notesId);
            Documents_AuditLogger::logVerify($notesId, $result['valid'], $result['message']);

            if ($result['valid']) {
                $valid++;
            } elseif ($result['current_hash'] === null) {
                $errors++;
            } else {
                $invalid++;
            }
            $results[] = array_merge(array('notesid' => $notesId), $result);
        }

        return array(
            'total' => count($notesIds),
            'valid' => $valid,
            'invalid' => $invalid,
            'errors' => $errors,
            'results' => $results,
        );
    }

    /**
     * 変更履歴取得
     *
     * vtiger 標準の更新履歴（ModTracker）と電帳法の監査ログを1本にまとめて返す。
     */
    private function getAuditLog(Vtiger_Request $request) {
        $notesId = $this->getAccessibleNotesId($request);
        $page = max(1, (int) $request->get('page', 1));
        $limit = min(100, max(1, (int) $request->get('limit', 20)));

        require_once 'modules/Documents/utils/HistoryLog.php';
        return Documents_HistoryLog::getHistory($notesId, $page, $limit);
    }

    /**
     * 適合状態レポート
     */
    private function complianceReport(Vtiger_Request $request) {
        $db = PearDatabase::getInstance();

        // 統計情報
        $result = $db->pquery(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN compliance_status = 'compliant' THEN 1 ELSE 0 END) AS compliant_count,
                SUM(CASE WHEN compliance_status = 'non_compliant' THEN 1 ELSE 0 END) AS non_compliant_count,
                SUM(CASE WHEN input_deadline_status = 'overdue' THEN 1 ELSE 0 END) AS overdue_count
            FROM vtiger_notes
            INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_notes.notesid
            WHERE " . Documents_ComplianceChecker::TARGET_SQL_CONDITION . "
              AND vtiger_crmentity.deleted = 0",
            array()
        );

        if ($result === false) {
            throw new Exception(vtranslate('LBL_REPORT_GENERATION_FAILED', 'Documents'));
        }

        $row = $db->query_result_rowdata($result, 0);
        return array(
            'total' => (int) $row['total'],
            'compliant' => (int) $row['compliant_count'],
            'non_compliant' => (int) $row['non_compliant_count'],
            'overdue' => (int) $row['overdue_count'],
        );
    }

    /**
     * 適合チェック実行
     */
    private function checkCompliance(Vtiger_Request $request) {
        $notesId = $this->getAccessibleNotesId($request);
        return Documents_ComplianceChecker::check($notesId);
    }
}
