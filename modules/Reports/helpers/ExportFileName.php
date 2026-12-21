<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  F-RevoCRM Open Source
 * The Initial Developer of the Original Code is F-RevoCRM.
 * Portions created by thinkingreed are Copyright (C) F-RevoCRM.
 * All Rights Reserved.
 *************************************************************************************/

/**
 * レポートのエクスポート（CSV / Excel）で使うダウンロードファイル名の組み立て
 */
class Reports_ExportFileName_Helper
{
    /**
     * Content-Disposition のファイル名部分を組み立てる
     *
     * ファイル名に含まれる二重引用符・バックスラッシュはヘッダーの構文を壊し、
     * 改行はヘッダーインジェクションになるため取り除く。
     * マルチバイトのファイル名は RFC 5987 形式（filename*）でも併記する。
     * filename* の値は rawurlencode する（urlencode だと空白が「+」になり、
     * ブラウザが filename* を優先するためそのままファイル名に残ってしまう）。
     *
     * @param string $downloadName
     * @return string
     */
    public static function buildContentDisposition($downloadName)
    {
        $name = str_replace(array("\r", "\n", "\0"), '', (string) $downloadName);
        // 引用符とバックスラッシュは quoted-string を壊すため除去する
        $quoted = str_replace(array('\\', '"'), '', $name);
        if ($quoted === '') {
            $quoted = 'download';
        }
        return 'filename="' . $quoted . '"; filename*=UTF-8\'\'' . rawurlencode($name);
    }
}
