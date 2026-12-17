<?php

/**
 * マイグレーション: restore_layout_editor_locked_field_settings
 * 生成日時: 20261126160000
 *
 * 項目設定の編集ダイアログの不具合で変わった値のうち、画面から変えられない値をインストール直後の値に戻す
 * （変わっていれば不具合によるものと判断できる）。対象は displaytype = 1 の項目。
 * 一覧は e2e/fixtures/e2e_base_install.sql の vtiger_field から作った。
 *
 * 戻さないもの
 * - 管理者が画面で切り替えられる値（不具合で変わったか見分けられないため）
 * - displaytype = 2 の項目（インストーラーによって初期値が違うことがあるため）
 * - displaytype = 5 の明細の項目（一括編集の画面に出ないため影響がない）
 * - Users（一括編集は別のマイグレーションで整理する）
 */

require_once dirname(__FILE__) . '/../FRMigrationClass.php';

class Migration20261126160000_RestoreLayoutEditorLockedFieldSettings extends FRMigrationClass
{
    /** インストール直後に一括編集が 0（常に不可）の項目（モジュール => 項目名） */
    private const MASS_EDIT_LOCKED = [
        'Accounts' => ['account_id', 'account_no', 'campaignrelstatus'],
        'Assets' => ['asset_no'],
        'Campaigns' => ['campaignrelstatus', 'campaign_no'],
        'Contacts' => ['campaignrelstatus', 'contact_id', 'contact_no', 'imagename'],
        'Dailyreports' => ['assigned_user_id'],
        'Documents' => ['filelocationtype', 'filename', 'notecontent', 'note_no'],
        'Emails' => ['bccmail', 'ccmail', 'createdtime', 'parent_id', 'saved_toid'],
        'Faq' => ['comments', 'faq_no'],
        'HelpDesk' => ['comments', 'solution', 'ticket_no'],
        'Invoice' => ['invoice_no', 'salesorder_id'],
        'Leads' => ['campaignrelstatus', 'lead_no'],
        'Potentials' => ['forecast_amount', 'potential_no'],
        'PriceBooks' => ['currency_id', 'pricebook_no'],
        'Products' => ['imagename', 'product_no', 'unit_price'],
        'Project' => ['project_no'],
        'ProjectMilestone' => ['projectmilestone_no'],
        'ProjectTask' => ['projecttask_no'],
        'PurchaseOrder' => ['purchaseorder_no'],
        'Quotes' => ['quote_no'],
        'SalesOrder' => [
            'enable_recurring', 'end_period', 'invoicestatus', 'payment_duration', 'quote_id',
            'recurring_frequency', 'salesorder_no', 'start_period',
        ],
        'ServiceContracts' => ['contract_no'],
        'Services' => ['service_no', 'unit_price'],
        'Vendors' => ['vendor_no'],
    ];

    /** インストール直後に必須で、モジュールの「必ず必須」の一覧にある項目（モジュール => 項目名） */
    private const COMPULSORY_MANDATORY = [
        'Accounts' => ['accountname', 'assigned_user_id'],
        'Assets' => ['assetname', 'assigned_user_id', 'product'],
        'Calendar' => ['assigned_user_id', 'date_start', 'due_date', 'subject', 'taskstatus'],
        'Campaigns' => ['assigned_user_id', 'campaignname'],
        'Contacts' => ['assigned_user_id', 'lastname'],
        'Documents' => ['assigned_user_id', 'notes_title'],
        'Emails' => ['assigned_user_id', 'subject'],
        'Events' => ['activitytype', 'assigned_user_id', 'date_start', 'due_date', 'eventstatus', 'subject'],
        'Faq' => ['faq_answer', 'question'],
        'HelpDesk' => ['assigned_user_id', 'ticketpriorities', 'ticketstatus', 'ticket_title'],
        'Invoice' => ['assigned_user_id', 'subject'],
        'Leads' => ['assigned_user_id', 'lastname'],
        'ModComments' => ['commentcontent'],
        'Potentials' => ['assigned_user_id', 'potentialname'],
        'PriceBooks' => ['bookname', 'currency_id'],
        'Products' => ['assigned_user_id', 'productname'],
        'Project' => ['assigned_user_id', 'projectname'],
        'ProjectMilestone' => ['assigned_user_id', 'projectid', 'projectmilestonename'],
        'ProjectTask' => ['assigned_user_id', 'projectid', 'projecttaskname'],
        'PurchaseOrder' => ['assigned_user_id', 'subject', 'vendor_id'],
        'Quotes' => ['assigned_user_id', 'subject'],
        'SalesOrder' => ['assigned_user_id', 'subject'],
        'ServiceContracts' => ['assigned_user_id', 'subject'],
        'Services' => ['servicename'],
        'SMSNotifier' => ['assigned_user_id', 'message'],
        'Vendors' => ['assigned_user_id', 'vendorname'],
    ];

    /**
     * COMPULSORY_MANDATORY のうち、インストール直後に「項目を表示する」が 2（表示）の項目（モジュール => 項目名）。
     * ほかの COMPULSORY_MANDATORY の項目は 0（常に表示）
     */
    private const COMPULSORY_MANDATORY_PRESENCE_VISIBLE = [
        'Assets' => ['assigned_user_id', 'product'],
        'Faq' => ['faq_answer', 'question'],
        'HelpDesk' => ['ticketpriorities', 'ticketstatus'],
        'Potentials' => ['assigned_user_id'],
        'Project' => ['assigned_user_id', 'projectname'],
        'ProjectMilestone' => ['assigned_user_id', 'projectmilestonename'],
        'ProjectTask' => ['assigned_user_id', 'projecttaskname'],
        'ServiceContracts' => ['assigned_user_id'],
        'Vendors' => ['assigned_user_id'],
    ];

    /** インストール直後にクイック作成が 0（常に表示）の項目（モジュール => 項目名） */
    private const QUICK_CREATE_LOCKED = [
        'Accounts' => ['accountname', 'assigned_user_id'],
        'Assets' => [
            'account', 'assetname', 'assetstatus', 'assigned_user_id', 'contact', 'dateinservice', 'datesold',
            'product', 'serialnumber',
        ],
        'Calendar' => ['assigned_user_id', 'date_start', 'subject', 'taskstatus'],
        'Campaigns' => ['assigned_user_id', 'campaignname'],
        'Contacts' => ['assigned_user_id', 'lastname'],
        'Dailyreports' => ['assigned_user_id'],
        'Documents' => ['assigned_user_id', 'filelocationtype', 'filename', 'notes_title'],
        'Events' => ['activitytype', 'assigned_user_id', 'date_start', 'due_date', 'eventstatus', 'subject'],
        'HelpDesk' => ['assigned_user_id', 'ticket_title'],
        'Leads' => ['assigned_user_id', 'lastname'],
        'ModComments' => ['assigned_user_id', 'commentcontent'],
        'Potentials' => ['assigned_user_id', 'potentialname', 'related_to'],
        'PriceBooks' => ['bookname', 'currency_id'],
        'Products' => ['assigned_user_id', 'productname', 'qtyinstock'],
        'Project' => ['assigned_user_id', 'projectname', 'startdate', 'targetenddate'],
        'ProjectMilestone' => ['assigned_user_id', 'projectid', 'projectmilestonedate', 'projectmilestonename'],
        'ProjectTask' => [
            'assigned_user_id', 'enddate', 'projectid', 'projecttaskname', 'projecttaskstatus', 'startdate',
        ],
        'ServiceContracts' => ['subject'],
        'Services' => ['servicename'],
        'Vendors' => ['vendorname'],
    ];

    /** インストール直後に必須でなく、必須を切り替えられない項目（自動で振られる番号など。モジュール => 項目名） */
    private const MANDATORY_LOCKED_OPTIONAL = [
        'Accounts' => ['account_no', 'isconvertedfromlead'],
        'Assets' => ['asset_no'],
        'Calendar' => ['reminder_time'],
        'Campaigns' => ['campaign_no'],
        'Contacts' => ['contact_no', 'isconvertedfromlead'],
        'Documents' => ['filelocationtype', 'filename', 'folderid', 'note_no', 'notecontent'],
        'Emails' => ['createdtime'],
        'Events' => ['recurringtype', 'reminder_time'],
        'Faq' => ['faq_no'],
        'HelpDesk' => ['ticket_no'],
        'Invoice' => ['invoice_no'],
        'Leads' => ['lead_no'],
        'Potentials' => ['isconvertedfromlead', 'potential_no'],
        'PriceBooks' => ['pricebook_no'],
        'Products' => ['product_no', 'taxclass'],
        'Project' => ['isconvertedfrompotential', 'project_no'],
        'ProjectMilestone' => ['projectmilestone_no'],
        'ProjectTask' => ['projecttask_no'],
        'PurchaseOrder' => ['purchaseorder_no'],
        'Quotes' => ['quote_no'],
        'SalesOrder' => ['salesorder_no'],
        'ServiceContracts' => ['contract_no'],
        'Services' => ['assigned_user_id', 'service_no', 'taxclass'],
        'Vendors' => ['vendor_no'],
    ];

    /** インストール直後にクイック作成が 3（出せない）の項目。クイック作成のあるモジュールだけ（モジュール => 項目名） */
    private const QUICK_CREATE_NOT_PERMITTED = [
        'Accounts' => ['account_no'],
        'Assets' => ['asset_no'],
        'Campaigns' => ['campaign_no'],
        'Contacts' => ['contact_no', 'imagename'],
        'Documents' => ['note_no'],
        'HelpDesk' => ['solution', 'ticket_no'],
        'Leads' => ['lead_no'],
        'Potentials' => ['potential_no'],
        'PriceBooks' => ['pricebook_no'],
        'Products' => ['imagename', 'product_no'],
        'Project' => ['project_no'],
        'ProjectMilestone' => ['projectmilestone_no'],
        'ProjectTask' => ['projecttask_no'],
        'ServiceContracts' => ['contract_no'],
        'Services' => ['service_no'],
        'Vendors' => ['vendor_no'],
    ];

    /** インストール直後に関連一覧に表示が 0 で、切り替えられない項目（名前の項目と税区分。モジュール => 項目名） */
    private const HEADER_LOCKED = [
        'Accounts' => ['accountname'],
        'Assets' => ['assetname'],
        'Calendar' => ['subject'],
        'Campaigns' => ['campaignname'],
        'Contacts' => ['firstname', 'lastname'],
        'Dailyreports' => ['dailyreportsname'],
        'Documents' => ['notes_title'],
        'Emails' => ['subject'],
        'Faq' => ['question'],
        'HelpDesk' => ['ticket_title'],
        'Invoice' => ['subject'],
        'Leads' => ['firstname', 'lastname'],
        'ModComments' => ['commentcontent'],
        'Potentials' => ['potentialname'],
        'PriceBooks' => ['bookname'],
        'Products' => ['productname', 'taxclass'],
        'Project' => ['projectname'],
        'ProjectMilestone' => ['projectmilestonename'],
        'ProjectTask' => ['projecttaskname'],
        'PurchaseOrder' => ['subject'],
        'Quotes' => ['subject'],
        'SMSNotifier' => ['message'],
        'SalesOrder' => ['subject'],
        'ServiceContracts' => ['subject'],
        'Services' => ['servicename', 'taxclass'],
        'Vendors' => ['vendorname'],
    ];

    /** インストール直後に主要項目に表示がオン（1）の、カレンダー・活動の項目（モジュール => 項目名） */
    private const SUMMARY_LOCKED_ON = [
        'Calendar' => ['assigned_user_id', 'date_start', 'description', 'due_date', 'parent_id', 'subject'],
        'Events' => ['activitytype', 'assigned_user_id', 'date_start', 'description', 'due_date', 'parent_id', 'subject'],
    ];

    /** インストール直後に主要項目に表示がオフ（0）の、カレンダー・活動の項目（モジュール => 項目名） */
    private const SUMMARY_LOCKED_OFF = [
        'Calendar' => [
            'contact_id', 'location', 'reminder_time', 'sendnotification', 'taskpriority', 'taskstatus', 'visibility',
        ],
        'Events' => [
            'common_memo', 'contact_id', 'eventstatus', 'location', 'recurringtype', 'reminder_time', 'send_mail',
            'sendnotification', 'taskpriority', 'visibility',
        ],
    ];

    public function process(): void
    {
        $this->restoreColumn(self::MASS_EDIT_LOCKED, 'masseditable', [1, 2], 0, '一括編集を常に不可（0）');
        $this->restoreMandatory(self::COMPULSORY_MANDATORY, 'M', '必須項目（必須）');
        $this->restoreColumn(
            $this->excludeFields(self::COMPULSORY_MANDATORY, self::COMPULSORY_MANDATORY_PRESENCE_VISIBLE),
            'presence',
            [1],
            0,
            '必ず必須の項目の表示を常に表示（0）'
        );
        $this->restoreColumn(self::COMPULSORY_MANDATORY_PRESENCE_VISIBLE, 'presence', [1], 2, '必ず必須の項目の表示を表示（2）');
        $this->restoreMandatory(self::MANDATORY_LOCKED_OPTIONAL, 'O', '必須項目（必須でない）');
        $this->restoreColumn(self::QUICK_CREATE_LOCKED, 'quickcreate', [1, 2], 0, 'クイック作成を常に表示（0）');
        $this->restoreColumn(self::QUICK_CREATE_NOT_PERMITTED, 'quickcreate', [1, 2], 3, 'クイック作成を出せない（3）');
        $this->restoreColumn(self::HEADER_LOCKED, 'headerfield', [1], 0, '関連一覧に表示をオフ（0）');
        $this->restoreColumn(self::SUMMARY_LOCKED_ON, 'summaryfield', [0], 1, 'カレンダー・活動の主要項目に表示をオン（1）');
        $this->restoreColumn(self::SUMMARY_LOCKED_OFF, 'summaryfield', [1], 0, 'カレンダー・活動の主要項目に表示をオフ（0）');
        $this->log('マイグレーション restore_layout_editor_locked_field_settings が正常に完了しました');
    }

    /**
     * 一覧の項目の列の値が $from のどれかになっていたら、$to に戻す
     *
     * @param array<string, list<string>> $fieldList モジュール => 項目名
     * @param 'masseditable'|'quickcreate'|'headerfield'|'summaryfield'|'presence' $column
     * @param list<int> $from
     */
    private function restoreColumn(array $fieldList, string $column, array $from, int $to, string $label): void
    {
        $restored = [];
        foreach ($this->findFields($fieldList, $column . ' IN (' . generateQuestionMarks($from) . ')', $from) as $row) {
            $this->db->pquery("UPDATE vtiger_field SET {$column} = ? WHERE fieldid = ?", [$to, $row['fieldid']]);
            $restored[] = $row['name'];
        }
        $this->logRestored($label, $restored);
    }

    /**
     * $fieldList から $excluded の項目を除いた一覧を返す
     *
     * @param array<string, list<string>> $fieldList モジュール => 項目名
     * @param array<string, list<string>> $excluded モジュール => 項目名
     * @return array<string, list<string>>
     */
    private function excludeFields(array $fieldList, array $excluded): array
    {
        $result = [];
        foreach ($fieldList as $module => $fieldNames) {
            $remaining = array_values(array_diff($fieldNames, $excluded[$module] ?? []));
            if (!empty($remaining)) {
                $result[$module] = $remaining;
            }
        }
        return $result;
    }

    /**
     * 一覧の項目の必須（typeofdata の 2 つ目）が $mandatory でなくなっていたら、$mandatory に戻す
     *
     * @param array<string, list<string>> $fieldList モジュール => 項目名
     * @param 'M'|'O' $mandatory
     */
    private function restoreMandatory(array $fieldList, string $mandatory, string $label): void
    {
        $restored = [];
        foreach ($this->findFields($fieldList, '1 = 1', []) as $row) {
            $parts = explode('~', $row['typeofdata']);
            if (!isset($parts[1]) || $parts[1] === $mandatory) {
                continue;
            }
            $parts[1] = $mandatory;
            $this->db->pquery('UPDATE vtiger_field SET typeofdata = ? WHERE fieldid = ?', [implode('~', $parts), $row['fieldid']]);
            $restored[] = $row['name'];
        }
        $this->logRestored($label, $restored);
    }

    /**
     * 一覧の項目のうち、編集ダイアログを開ける（displaytype = 1）もので、条件に合うものを返す
     *
     * @param array<string, list<string>> $fieldList モジュール => 項目名
     * @param list<int> $params $condition の ? に入れる値
     * @return list<array{fieldid: string, typeofdata: string, name: string}>
     */
    private function findFields(array $fieldList, string $condition, array $params): array
    {
        $rows = [];
        foreach ($fieldList as $module => $fieldNames) {
            $tabId = getTabid($module);
            if (empty($tabId)) {
                continue;
            }
            $result = $this->db->pquery(
                'SELECT fieldid, fieldname, typeofdata FROM vtiger_field WHERE tabid = ? AND displaytype = 1'
                    . ' AND fieldname IN (' . generateQuestionMarks($fieldNames) . ') AND ' . $condition,
                array_merge([$tabId], $fieldNames, $params)
            );
            // typeofdata をそのまま書き戻すため、HTML エスケープせずに読む
            while ($row = $this->db->fetchByAssoc($result, -1, false)) {
                $rows[] = [
                    'fieldid' => (string) $row['fieldid'],
                    'typeofdata' => (string) $row['typeofdata'],
                    'name' => $module . '.' . $row['fieldname'],
                ];
            }
        }
        return $rows;
    }

    /**
     * @param list<string> $restored
     */
    private function logRestored(string $label, array $restored): void
    {
        $this->log(empty($restored)
            ? "{$label}に戻す項目はありませんでした"
            : "{$label}に戻しました: " . implode(', ', $restored));
    }
}
