<?php

/**
 * config.inc.php の $application_unique_key を作り直す。
 *
 * application_unique_key はセッションの照合や、メールの「ブラウザで表示」リンク・モバイルのトークンなどの
 * HMAC 署名の鍵に使う。setup.sh でのインストール時に環境ごとの鍵へ置き換える。
 */
class FRApplicationUniqueKey {

	/** 行頭（インデント可）で代入している行だけを対象にする。コメントアウトした行は対象外 */
	const PATTERN = '/^([ \t]*\$application_unique_key[ \t]*=[ \t]*)([\'"])[^\'"\r\n]*\2[ \t]*;/m';

	/**
	 * 新しい鍵（256 ビットの乱数を 16 進数 64 文字にしたもの）を作る
	 * @return string
	 */
	public static function generate() {
		return bin2hex(random_bytes(32));
	}

	/**
	 * 設定ファイルの内容の鍵を置き換える
	 * @param string $content config.inc.php の内容
	 * @param string $newKey 新しい鍵（16 進数）
	 * @return string 置き換えた内容
	 * @throws RuntimeException 鍵の形式が不正、または代入行がちょうど 1 行でないとき
	 */
	public static function replace($content, $newKey) {
		if (!is_string($newKey) || !preg_match('/^[0-9a-f]{32,}$/', $newKey)) {
			throw new RuntimeException('application_unique_key の形式が不正です。');
		}
		$count = preg_match_all(self::PATTERN, $content);
		if ($count !== 1) {
			throw new RuntimeException('$application_unique_key の代入行が見つからないか、複数あります（' . (int)$count . ' 行）。');
		}
		return preg_replace(self::PATTERN, '${1}\'' . $newKey . '\';', $content);
	}

	/**
	 * 設定ファイルの鍵を新しい鍵に置き換えて保存する
	 * @param string $configPath config.inc.php のパス
	 * @return string 新しい鍵
	 * @throws RuntimeException 読み書きできない、または鍵の行を特定できないとき
	 */
	public static function regenerate($configPath) {
		if (!is_file($configPath) || !is_readable($configPath)) {
			throw new RuntimeException($configPath . ' を読み込めません。');
		}
		$content = file_get_contents($configPath);
		if ($content === false) {
			throw new RuntimeException($configPath . ' を読み込めません。');
		}
		$newKey = self::generate();
		$replaced = self::replace($content, $newKey);
		if (!is_writable($configPath) || file_put_contents($configPath, $replaced, LOCK_EX) !== strlen($replaced)) {
			throw new RuntimeException($configPath . ' に書き込めません。');
		}
		return $newKey;
	}
}
