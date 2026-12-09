<?php

/**
 * WOPI の窓口（ブラウザでの編集・同時編集）
 *
 * 編集サーバー（Collabora Online など）から呼ばれる。利用者のブラウザからは呼ばれない。
 * 詳細は modules/Documents/wopi/Host.php を参照。
 *
 * access_token は URL のクエリに入って届くため、Web サーバーのアクセスログに残る。
 * webdav.php と同じく、ログから除くか別のログに分けること。Apache の例:
 *
 *   SetEnvIf Request_URI "/(webdav|wopi)\.php/" frevocrm_office
 *   CustomLog ${APACHE_LOG_DIR}/access.log combined env=!frevocrm_office
 *   CustomLog ${APACHE_LOG_DIR}/office.log "%h %t \"%m %U\" %>s %b" env=frevocrm_office
 *
 * （%U はクエリを含まないパス）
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

require_once 'modules/Documents/wopi/Host.php';

Documents_Wopi_Host::handle();
