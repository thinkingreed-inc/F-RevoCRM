<?php
require_once 'modules/Documents/utils/ComplianceChecker.php';
require_once 'modules/Documents/utils/FolderPermission.php';
require_once 'modules/Documents/utils/OfficeEdit.php';
require_once 'modules/Documents/utils/OnlineEditor.php';

class Documents_DetailAPI_Api extends Vtiger_Api_Controller {

	public function requiresPermission(Vtiger_Request $request) {
		$permissions = parent::requiresPermission($request);
		$permissions[] = array('module_parameter' => 'module', 'action' => 'DetailView');
		return $permissions;
	}

	protected function processApi(Vtiger_Request $request) {
		$recordId = $request->get('record');
		if (empty($recordId)) {
			$this->sendError('Record ID is required', 400);
		}

		$result = $this->getDocumentDetail($recordId);
		return $this->sendSuccess($result);
	}

	private function getDocumentDetail($recordId) {
		$db = PearDatabase::getInstance();

		$currentUser = Users_Record_Model::getCurrentUserModel();
		$currentUserId = (int) $currentUser->getId();

		// フォルダ権限の絞り込み（一覧と同じ条件を使う）
		$folderPermission = Documents_FolderPermission::buildAccessibleCondition();
		$folderPermWhere = $folderPermission['sql'];

		$params = array_merge(array($recordId), $folderPermission['params']);
		$result = $db->pquery(
			"SELECT vtiger_notes.*, vtiger_crmentity.smownerid, vtiger_crmentity.modifiedtime,
				vtiger_crmentity.createdtime, vtiger_crmentity.modifiedby,
				vtiger_crmentity.description AS crm_description,
				vtiger_attachmentsfolder.foldername,
				CASE WHEN vtiger_users.id IS NOT NULL
					THEN CONCAT(vtiger_users.last_name, ' ', vtiger_users.first_name)
					ELSE vtiger_groups.groupname
				END AS assigned_user_name,
				u2.last_name AS modified_by_lastname, u2.first_name AS modified_by_firstname,
				CASE WHEN vtiger_crmentity_user_field.starred = '1' THEN 1 ELSE 0 END AS starred
			FROM vtiger_notes
			INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_notes.notesid
			LEFT JOIN vtiger_attachmentsfolder ON vtiger_attachmentsfolder.folderid = vtiger_notes.folderid
			LEFT JOIN vtiger_users ON vtiger_users.id = vtiger_crmentity.smownerid
			LEFT JOIN vtiger_groups ON vtiger_groups.groupid = vtiger_crmentity.smownerid
			LEFT JOIN vtiger_users u2 ON u2.id = vtiger_crmentity.modifiedby
			LEFT JOIN vtiger_crmentity_user_field
				ON vtiger_crmentity_user_field.recordid = vtiger_notes.notesid
				AND vtiger_crmentity_user_field.userid = " . $currentUserId . "
			WHERE vtiger_notes.notesid = ? AND vtiger_crmentity.deleted = 0" . $folderPermWhere,
			$params
		);

		if ($result === false || $db->num_rows($result) === 0) {
			throw new Exception('Document not found');
		}

		$row = $db->query_result_rowdata($result, 0);

		// ファイル詳細
		$fileDetails = array();
		$downloadUrl = '';
		$previewUrl = '';
		if ($row['filelocationtype'] === 'I' && !empty($row['filename'])) {
			$attachResult = $db->pquery(
				"SELECT vtiger_attachments.attachmentsid, vtiger_attachments.name, vtiger_attachments.type, vtiger_attachments.path, vtiger_attachments.storedname
				FROM vtiger_attachments
				INNER JOIN vtiger_seattachmentsrel ON vtiger_seattachmentsrel.attachmentsid = vtiger_attachments.attachmentsid
				WHERE vtiger_seattachmentsrel.crmid = ?",
				array($recordId)
			);
			if ($attachResult !== false && $db->num_rows($attachResult) > 0) {
				$fileDetails = $db->query_result_rowdata($attachResult, 0);
				$downloadUrl = 'index.php?module=Documents&action=DownloadFile&record=' . $recordId
					. '&fileid=' . $fileDetails['attachmentsid']
					. '&name=' . urlencode($fileDetails['name']);
				$previewUrl = 'index.php?module=Documents&view=FilePreview&record=' . $recordId;
			}
		}

		// 大きなファイルはブラウザ・サーバーともに解析しきれないためプレビューしない
		$previewable = $previewUrl !== ''
			&& Documents_Module_Model::isPreviewableSize((int) $row['filesize']);

		$moduleModel = Vtiger_Module_Model::getInstance('Documents');

		// 関連レコード（モジュール日本語名・取引サマリ付き）
		// ドキュメントを見られても、関連先のレコードを見られるとは限らない。詳細を見られるものだけ返す
		$relatedRecords = array();
		$relResult = $db->pquery(
			"SELECT vtiger_senotesrel.crmid, vtiger_crmentity.setype, vtiger_crmentity.label
			FROM vtiger_senotesrel
			INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_senotesrel.crmid
			WHERE vtiger_senotesrel.notesid = ? AND vtiger_crmentity.deleted = 0
			ORDER BY vtiger_crmentity.setype, vtiger_crmentity.label",
			array($recordId)
		);
		if ($relResult !== false) {
			$relRows = $db->num_rows($relResult);
			for ($i = 0; $i < $relRows; $i++) {
				$relRow = $db->query_result_rowdata($relResult, $i);
				$moduleName = $relRow['setype'];
				if (!Users_Privileges_Model::isPermitted($moduleName, 'DetailView', (int) $relRow['crmid'])) {
					continue;
				}
				$moduleLabel = $this->getModuleLabel($moduleName);
				$summary = $this->getTransactionSummary($db, (int) $relRow['crmid'], $moduleName);
				$relatedRecords[] = array(
					'id' => $relRow['crmid'],
					'module' => $moduleName,
					'module_label' => $moduleLabel,
					'label' => decode_html($relRow['label']),
					'summary' => $summary,
				);
			}
		}

		// 電帳法データ
		$compliance = null;
		if (!empty($row['document_category']) && $this->isFieldViewable($moduleModel, 'document_category')) {
			$compliance = array(
				'document_category' => $row['document_category'],
				'preservation_type' => $row['preservation_type'],
				'file_hash_algorithm' => $row['file_hash_algorithm'],
				'file_hash' => $row['file_hash'],
				'scan_resolution_dpi' => $row['scan_resolution_dpi'] !== null ? (int) $row['scan_resolution_dpi'] : null,
				'scan_color_type' => $row['scan_color_type'],
				'original_paper_size' => $row['original_paper_size'],
				'scanned_by' => $row['scanned_by'] !== null ? (int) $row['scanned_by'] : null,
				'scanned_at' => $row['scanned_at'],
				'receipt_date' => $row['receipt_date'],
				'input_deadline' => $row['input_deadline'],
				'input_deadline_status' => $row['input_deadline_status'],
				'compliance_status' => $row['compliance_status'],
				'compliance_checked_at' => $row['compliance_checked_at'],
				// 不適合理由は翻訳キーで保存されているため、表示用に翻訳する
				'compliance_notes' => Documents_ComplianceChecker::translateNotes(
					decode_html($row['compliance_notes']), false),
			);
			// プロファイルで非表示にした項目は値を返さない
			foreach (array_keys($compliance) as $complianceField) {
				if (!$this->isFieldViewable($moduleModel, $complianceField)) {
					$compliance[$complianceField] = null;
				}
			}
		}

		// 動的フィールド（Vtiger_Fieldに登録されたカスタムフィールド）
		$dynamicFields = array();
		$allFields = $moduleModel->getFields();
		foreach ($allFields as $fieldName => $fieldModel) {
			// プロファイルで非表示にした項目は値を返さない
			if ($fieldModel->isCustomField() && $fieldModel->get('table') === 'vtiger_notes' && $fieldModel->isViewable()) {
				$columnName = $fieldModel->get('column');
				$value = isset($row[$columnName]) ? $row[$columnName] : null;
				// 適合チェック備考は翻訳キーで保存されているため、表示用に翻訳する
				if ($fieldName === 'compliance_notes' && !empty($value)) {
					$value = Documents_ComplianceChecker::translateNotes(decode_html($value), false);
				}
				$dynamicFields[$fieldName] = $value;

				// ユーザー参照（uitype 52 / 53）はユーザー名を解決する
				// （ユーザーは vtiger_crmentity に無いため、参照レコードとしては引けない）
				$uitype = (int) $fieldModel->get('uitype');
				if (in_array($uitype, array(52, 53), true) && intval($value) > 0) {
					$userResult = $db->pquery(
						"SELECT CONCAT(last_name, ' ', first_name) AS name
						FROM vtiger_users WHERE id = ? AND deleted = 0",
						array(intval($value))
					);
					if ($userResult !== false && $db->num_rows($userResult) > 0) {
						$dynamicFields[$fieldName . '_display'] =
							decode_html($db->query_result($userResult, 0, 'name'));
						$dynamicFields[$fieldName . '_module'] = 'Users';
					}
					continue;
				}

				// 参照フィールド（uitype=10等）の場合、表示名を解決
				if ($fieldModel->isReferenceField() && !empty($value) && intval($value) > 0) {
					try {
						$refId = intval($value);
						$refModuleName = getSalesEntityType($refId);
						// 参照先を見られない場合は、ID だけ返して表示名は伏せる
						if ($refModuleName && Users_Privileges_Model::isPermitted($refModuleName, 'DetailView', $refId)) {
							$refLabel = Vtiger_Util_Helper::getRecordName($refId);
							$dynamicFields[$fieldName . '_display'] = $refLabel ? $refLabel : '';
							$dynamicFields[$fieldName . '_module'] = $refModuleName;
						}
					} catch (Exception $e) {
						// 参照レコードが見つからない場合は無視
					}
				}
			}
		}

		// 変更履歴（直近10件）— 全ドキュメント対象
		// vtiger 標準の更新履歴（ModTracker）と電帳法の監査ログを1本にまとめて返す
		$auditLog = array();
		require_once 'modules/Documents/utils/HistoryLog.php';
		$auditResult = Documents_HistoryLog::getHistory($recordId, 1, 10);
		$auditLog = $auditResult['records'];

		// ファイルバージョン — 全ドキュメント対象
		$fileVersions = array();
		{
			$versionResult = $db->pquery(
				"SELECT fv.*, CONCAT(u.last_name, ' ', u.first_name) AS creator_name
				FROM vtiger_notes_file_versions fv
				LEFT JOIN vtiger_users u ON u.id = fv.created_by
				WHERE fv.notesid = ?
				ORDER BY fv.version_number DESC",
				array($recordId)
			);
			if ($versionResult !== false) {
				$vRows = $db->num_rows($versionResult);
				for ($v = 0; $v < $vRows; $v++) {
					$vRow = $db->query_result_rowdata($versionResult, $v);
					// バージョン別ダウンロードURL生成（DownloadVersionアクション経由）
					$versionNum = (int) $vRow['version_number'];
					$vDownloadUrl = 'index.php?module=Documents&action=DownloadVersion&record=' . $recordId
						. '&version=' . $versionNum;
					$fileVersions[] = array(
						'version_number' => (int) $vRow['version_number'],
						'file_hash' => $vRow['file_hash'],
						'file_size' => (int) $vRow['file_size'],
						// 変更理由は翻訳キーで保存されている（旧データの日本語はそのまま返る）
						'change_reason' => !empty($vRow['change_reason'])
							? vtranslate(decode_html($vRow['change_reason']), 'Documents') : null,
						'created_by' => (int) $vRow['created_by'],
						'creator_name' => decode_html($vRow['creator_name']),
						'created_at' => $vRow['created_at'],
						'is_current' => (int) $vRow['is_current'] === 1,
						'download_url' => $vDownloadUrl,
					);
				}
			}
		}

		// フォルダパス（パンくず用）
		$folderPath = $this->getFolderPath($db, (int) $row['folderid']);

		$modifiedByName = '';
		if (!empty($row['modified_by_lastname'])) {
			$modifiedByName = decode_html($row['modified_by_lastname'] . ' ' . $row['modified_by_firstname']);
		}

		return array(
			'id' => $recordId,
			'title' => decode_html($row['title']),
			'filename' => decode_html($row['filename']),
			'filetype' => $row['filetype'],
			'filesize' => (int) $row['filesize'],
			'filelocationtype' => $row['filelocationtype'],
			'folderid' => (int) $row['folderid'],
			'foldername' => decode_html($row['foldername']),
			'folder_path' => $folderPath,
			'assigned_user_id' => $row['smownerid'],
			'assigned_user_name' => decode_html($row['assigned_user_name']),
			'modifiedtime' => $row['modifiedtime'],
			'createdtime' => $row['createdtime'],
			'modified_by_name' => $modifiedByName,
			'filedownloadcount' => (int) $row['filedownloadcount'],
			'filestatus' => (int) $row['filestatus'],
			'fileversion' => $row['fileversion'],
			'starred' => (int) $row['starred'] === 1,
			'notecontent' => $this->isFieldViewable($moduleModel, 'notecontent') ? decode_html($row['notecontent']) : '',
			'note_no' => $row['note_no'],
			'download_url' => $downloadUrl,
			'preview_url' => $previewUrl,
			'previewable' => $previewable,
			// 参照のみのフォルダなら変更できない。画面側で編集・削除を出さないために返す
			'can_edit' => Documents_FolderPermission::canEditDocument($recordId),
			// Word / Excel / PowerPoint で直接編集できるか・Office で編集中か
			'office_edit' => $this->getOfficeEditInfo($recordId, $row, $currentUser),
			'preview_max_size' => Documents_Module_Model::getPreviewMaxSizeInBytes(),
			'preview_max_size_label' => Documents_Module_Model::getEffectiveMaxUploadSizeLabel(
				Documents_Module_Model::getPreviewMaxSizeInBytes()
			),
			'related_records' => $relatedRecords,
			'compliance' => $compliance,
			'dynamic_fields' => $dynamicFields,
			'audit_log' => $auditLog,
			'file_versions' => $fileVersions,
		);
	}

	/**
	 * Office（デスクトップ版）での直接編集の情報を返す
	 *
	 * @param int $recordId
	 * @param array $row vtiger_notes の行
	 * @param Users_Record_Model $currentUser
	 * @return array{application: string|null, can_open: bool, lock: array|null}
	 */
	private function getOfficeEditInfo($recordId, $row, $currentUser) {
		$application = null;
		if ($row['filelocationtype'] === 'I' && !empty($row['filename'])) {
			$application = Documents_OfficeEdit::getApplication(decode_html($row['filename']));
		}
		$lock = null;
		try {
			$lock = Documents_OfficeEdit::describeLock($recordId, $currentUser);
		} catch (Exception $e) {
			// テーブル未作成（マイグレーション前）でも詳細は表示する
		}
		return array(
			'application' => $application,
			'can_open' => $application !== null
				&& Users_Privileges_Model::isPermitted('Documents', 'EditView', $recordId)
				&& Documents_FolderPermission::canEditDocument($recordId),
			'lock' => $lock,
			'online_edit_url' => $this->getOnlineEditUrl($recordId, $row),
		);
	}

	/**
	 * ブラウザでの編集画面の URL（編集サーバーが設定されていて、Office の形式のときだけ）
	 *
	 * 編集サーバーへの問い合わせ（discovery）は編集画面を開くときに行い、ここではしない
	 * （詳細の表示が編集サーバーの応答待ちで遅くならないように）。
	 */
	private function getOnlineEditUrl($recordId, $row) {
		if ($row['filelocationtype'] !== 'I' || empty($row['filename'])
				|| !Documents_OnlineEditor::isEnabled()
				|| !Documents_OnlineEditor::isEditableFormat(decode_html($row['filename']))) {
			return null;
		}
		return 'index.php?module=Documents&view=OnlineEdit&record=' . (int) $recordId;
	}

	/**
	 * モジュールの日本語ラベルを取得する
	 */
	private function getModuleLabel($moduleName) {
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		if ($moduleModel) {
			return vtranslate($moduleName, $moduleName);
		}
		return $moduleName;
	}

	/**
	 * Documents の項目を見られるか（プロファイルの項目権限）。項目として登録されていない値は見せてよいとみなす
	 *
	 * @param Vtiger_Module_Model $moduleModel
	 * @param string $fieldName
	 * @return bool
	 */
	private function isFieldViewable($moduleModel, $fieldName) {
		$fieldModel = $moduleModel->getField($fieldName);
		if (!$fieldModel) {
			return true;
		}
		return (bool) $fieldModel->isViewable();
	}

	/**
	 * 取引系モジュールのサマリ情報（日付・金額）を取得する
	 *
	 * 関連先のレコードを見られることは呼び出し側で確かめる。ここでは項目ごとの表示権限を見て、
	 * 見られない項目は null にする（両方見られなければサマリを返さない）
	 */
	private function getTransactionSummary($db, $crmId, $moduleName) {
		$fieldMap = array(
			'SalesOrder' => array('date' => 'duedate', 'amount' => 'hdnGrandTotal'),
			'Invoice' => array('date' => 'invoicedate', 'amount' => 'hdnGrandTotal'),
			'PurchaseOrder' => array('date' => 'duedate', 'amount' => 'hdnGrandTotal'),
			'Quotes' => array('date' => 'validtill', 'amount' => 'hdnGrandTotal'),
		);

		if (!isset($fieldMap[$moduleName])) {
			return null;
		}

		// 項目名から列名を引く（合計の項目名 hdnGrandTotal と列名 total は違う）
		$relatedModuleModel = Vtiger_Module_Model::getInstance($moduleName);
		if (!$relatedModuleModel) {
			return null;
		}
		$fields = array();
		foreach ($fieldMap[$moduleName] as $key => $fieldName) {
			$fieldModel = $relatedModuleModel->getField($fieldName);
			$fields[$key] = ($fieldModel && $fieldModel->isViewable()) ? $fieldModel->get('column') : null;
		}
		if ($fields['date'] === null && $fields['amount'] === null) {
			return null;
		}
		$tableMap = array(
			'SalesOrder' => 'vtiger_salesorder',
			'Invoice' => 'vtiger_invoice',
			'PurchaseOrder' => 'vtiger_purchaseorder',
			'Quotes' => 'vtiger_quotes',
		);
		$idMap = array(
			'SalesOrder' => 'salesorderid',
			'Invoice' => 'invoiceid',
			'PurchaseOrder' => 'purchaseorderid',
			'Quotes' => 'quoteid',
		);

		$table = $tableMap[$moduleName];
		$idCol = $idMap[$moduleName];

		// 列名は項目の定義（vtiger_field）から引いた値で、入力値は含まない
		$dateColumn = $fields['date'] !== null ? $fields['date'] : 'NULL';
		$amountColumn = $fields['amount'] !== null ? $fields['amount'] : 'NULL';
		$result = $db->pquery(
			"SELECT {$dateColumn} AS tx_date, {$amountColumn} AS tx_amount
			FROM $table WHERE $idCol = ?",
			array($crmId)
		);

		if ($result === false || $db->num_rows($result) === 0) {
			return null;
		}

		$row = $db->query_result_rowdata($result, 0);
		return array(
			'date' => $row['tx_date'],
			'amount' => $row['tx_amount'],
			'currency_symbol' => '¥',
		);
	}

	/**
	 * フォルダのパンくずを組み立てる
	 *
	 * 階層の深さで打ち切らない。ただし親子関係が循環しているデータでも
	 * 止まるよう、たどったフォルダを記録して二度目は打ち切る。
	 */
	private function getFolderPath($db, $folderId) {
		$path = array();
		$visited = array();
		$currentId = (int) $folderId;

		while ($currentId > 0 && !isset($visited[$currentId])) {
			$visited[$currentId] = true;
			$result = $db->pquery(
				"SELECT folderid, foldername, COALESCE(parent_folderid, 0) AS parent_folderid
				FROM vtiger_attachmentsfolder WHERE folderid = ?",
				array($currentId)
			);
			if ($result === false || $db->num_rows($result) === 0) break;

			$row = $db->query_result_rowdata($result, 0);
			array_unshift($path, array(
				'id' => (int) $row['folderid'],
				'name' => decode_html($row['foldername']),
			));
			$currentId = (int) $row['parent_folderid'];
		}
		return $path;
	}
}
