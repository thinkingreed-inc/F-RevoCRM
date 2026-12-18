<?php

/**
 * ドキュメントを Word / Excel / PowerPoint（デスクトップ版）で直接編集するための WebDAV エントリポイント
 *
 * URL: <site_URL>/webdav.php/<トークン>/<docid>/<ファイル名>
 * 詳細は modules/Documents/webdav/Server.php を参照。
 *
 * 実運用では HTTPS が必須（Windows の WebDAV クライアントは HTTP を嫌う）。
 * Web サーバーが PUT / LOCK / UNLOCK / PROPFIND / OPTIONS をこのスクリプトへ渡す設定にしておくこと。
 *
 * URL にはトークン（その間だけ本人とみなす合言葉）が入るため、アクセスログに URL を残さないこと。
 * Apache の例（サーバー設定に書く。.htaccess では設定できない）:
 *
 *   SetEnvIf Request_URI "/webdav\.php/" frevocrm_webdav
 *   CustomLog ${APACHE_LOG_DIR}/access.log combined env=!frevocrm_webdav
 *   # 残す場合は URL を含めない書式にする
 *   CustomLog ${APACHE_LOG_DIR}/webdav.log "%h %t \"%m webdav.php/*\" %>s %b \"%{User-Agent}i\"" env=frevocrm_webdav
 *
 * 前段にリバースプロキシ・ロードバランサーがある場合は、そちらのログも同様にする。
 */

// Change working directory to parent directory for compatibility
chdir(dirname(__DIR__));

if (!file_exists('vendor/autoload.php')) {
    http_response_code(500);
    echo 'Please install composer dependencies.';
    exit;
}

include_once 'config.php';
require_once 'vendor/autoload.php';
include_once 'include/Webservices/Relation.php';
include_once 'vtlib/Vtiger/Module.php';
include_once 'includes/Loader.php';
vimport('includes.runtime.EntryPoint');

require_once 'modules/Documents/webdav/Server.php';

Documents_WebDav_Server::handle();
