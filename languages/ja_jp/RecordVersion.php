<?php

/**
 * 版管理（#1964）の言語ファイル
 */
$languageStrings = [
    'RecordVersion' => '版管理',
    'LBL_RECORD_VERSION' => '版',
    'LBL_REVISE' => '改版',
    'LBL_VERSION_HISTORY' => '版履歴',

    // 改版ダイアログ
    'LBL_CURRENT_VERSION_NO' => '現在の版',
    'LBL_NEXT_VERSION_NO' => '改版したあとの版',
    'LBL_REVISE_REASON' => '改版理由',
    'LBL_REVISE_REASON_PLACEHOLDER' => 'この版で何を変えるかを入力してください（1,000 文字まで）',
    'LBL_DO_REVISE' => '改版する',
    'LBL_REASON_REQUIRED' => '改版理由を入力してください',
    'LBL_REASON_TOO_LONG' => '改版理由は 1,000 文字以内で入力してください',
    'LBL_ALREADY_REVISED' => 'ほかの利用者が改版しました。画面を開き直してください',
    'LBL_RECORD_LOCKED' => 'ほかの処理がこのレコードを改版・更新しているため改版できません。しばらくしてからもう一度お試しください',
    'LBL_NOT_TARGET_MODULE' => 'このモジュールは版管理の対象ではありません',
    'LBL_REVISE_FAILED' => '改版できませんでした。もう一度お試しください',
    'LBL_TOO_MANY_RELATED_RECORDS' => '関連するレコードが多すぎるため改版できません',
    'LBL_REVISED' => '改版しました',

    // 版履歴
    'LBL_CURRENT_VERSION' => '現在の版',
    'LBL_VERSION' => '版',
    'LBL_REVISED_AT' => '改版日時',
    'LBL_REVISED_BY' => '改版者',
    'LBL_LAST_MODIFIED_AT' => '最終更新日時',
    'LBL_LAST_MODIFIED_BY' => '最終更新者',
    'LBL_NO_PAST_VERSIONS' => '過去の版はありません',

    // 過去の版の表示
    'LBL_VIEWING_VERSION' => '版 %s を表示しています（%s に %s が改版）。過去の版は変更できません。',
    'LBL_PREVIOUS_VERSION' => '前の版',
    'LBL_NEXT_VERSION' => '次の版',
    'LBL_BACK_TO_CURRENT' => '現在の版に戻る',
    'LBL_DELETED_FIELDS' => '削除された項目',
    'LBL_NO_RELATED_RECORDS' => '%sはありません',
    'LBL_OPEN_CURRENT_RECORD' => '今のレコードを開く',
    'LBL_NO_FILE' => 'ファイルはありません',
    'LBL_DOWNLOAD' => 'ダウンロード',
    'LBL_FILE' => '当時のファイル',
    'LBL_FILE_VERSION' => 'ファイルバージョン %s',
    'LBL_RELATED_RECORD_AT_THAT_TIME' => '当時の内容',
    'LBL_VERSION_NOT_FOUND' => '指定された版が見つかりません',
    'LBL_RECORD_NOT_FOUND' => 'レコードが見つかりません',
    'LBL_LINE_ITEMS' => '品目明細',
    'LBL_ITEM_NAME' => '品目名',
    'LBL_QUANTITY' => '数量',
    'LBL_LIST_PRICE' => '単価',
    'LBL_ITEM_DISCOUNT' => '値引',
    'LBL_ITEM_TOTAL' => '合計',
    'LBL_ITEM_TAX' => '税',
    'LBL_NET_PRICE' => '税込金額',
    'LBL_ITEMS_TOTAL' => '小計',
    'LBL_OVERALL_DISCOUNT' => '値引',
    'LBL_CHARGES' => '送料・手数料',
    'LBL_PRE_TAX_TOTAL' => '税抜合計',
    'LBL_TAX' => '税',
    'LBL_TAXES_FOR_CHARGES' => '送料・手数料の税',
    'LBL_ADJUSTMENT' => '調整',
    'LBL_GRAND_TOTAL' => '合計',
    'LBL_TAX_MODE' => '税の計算方法',
    'LBL_TAX_MODE_GROUP' => 'グループ',
    'LBL_TAX_MODE_INDIVIDUAL' => '個別',
    'LBL_CURRENCY' => '通貨',
    'LBL_CONVERSION_RATE' => '換算レート',
];

$jsLanguageStrings = [
    'JS_LBL_REASON_REQUIRED' => '改版理由を入力してください',
    'JS_LBL_REASON_TOO_LONG' => '改版理由は 1,000 文字以内で入力してください',
    'JS_LBL_REVISE_FAILED' => '改版できませんでした。もう一度お試しください',
];
