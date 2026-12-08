<?php
/**
 * config.inc.php の $application_unique_key を環境ごとの新しい鍵に置き換える（setup.sh から実行）。
 * 失敗したら終了コード 1 で終わる。
 *
 * 使い方: php setup/regenerate_application_unique_key.php [config.inc.php のパス]
 */

if (PHP_SAPI !== 'cli') {
	exit(1);
}

require_once __DIR__ . '/utils/FRApplicationUniqueKey.php';

$configPath = isset($argv[1]) ? $argv[1] : dirname(__DIR__) . '/config.inc.php';

try {
	FRApplicationUniqueKey::regenerate($configPath);
	echo 'application_unique_key を新しい値に変更しました: ' . $configPath . PHP_EOL;
} catch (Exception $e) {
	fwrite(STDERR, 'application_unique_key の変更に失敗しました: ' . $e->getMessage() . PHP_EOL);
	exit(1);
}
