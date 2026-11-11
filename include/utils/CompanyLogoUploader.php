<?php

/**
 * 会社ロゴのアップロード処理を一元化する
 *
 * public/logo/ は Web から直接参照されるため、アップロードファイルは
 * 中身が実画像であることを検証し、拡張子はサーバ側で画像形式から決め直す。
 * クライアント申告の Content-Type やファイル名の拡張子は信用しない。
 */
class CompanyLogoUploader
{
    public const LOGO_DIR = 'public/logo/';

    /** @var array<int, string> 許可する画像形式と保存時の拡張子 */
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
    ];

    /**
     * アップロードされたロゴを検証し、保存用の安全なファイル名を返す
     *
     * @param mixed $file $_FILES の 1 要素
     * @return string|false 検証 NG の場合は false
     */
    public static function validate($file)
    {
        if (!is_array($file) || !isset($file['tmp_name'], $file['name'], $file['size'])) {
            return false;
        }
        if (isset($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
            return false;
        }
        $tmpName = $file['tmp_name'];
        if (!is_string($tmpName) || !is_string($file['name']) || (int) $file['size'] <= 0) {
            return false;
        }
        if (!is_uploaded_file($tmpName)) {
            return false;
        }

        // 中身が許可した形式の画像であること
        $imageInfo = @getimagesize($tmpName);
        if ($imageInfo === false || !isset(self::ALLOWED_IMAGE_TYPES[$imageInfo[2]])) {
            return false;
        }

        // 画像に PHP コードが埋め込まれていないこと（短縮タグ <?= も対象）
        $contents = file_get_contents($tmpName);
        if ($contents === false || preg_match('/<\?(php|=)/i', $contents) === 1) {
            return false;
        }

        return self::buildFileName($file['name'], self::ALLOWED_IMAGE_TYPES[$imageInfo[2]]);
    }

    /**
     * 検証済みのロゴを public/logo/ に保存し、application.ico にも複製する
     *
     * @param array{tmp_name: string} $file $_FILES の 1 要素
     * @param string $fileName validate() が返したファイル名
     */
    public static function save(array $file, string $fileName): bool
    {
        global $root_directory;
        $uploadDir = rtrim(is_string($root_directory) ? $root_directory : '', '/') . '/' . self::LOGO_DIR;
        $destination = $uploadDir . basename($fileName);
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return false;
        }
        copy($destination, $uploadDir . 'application.ico');
        return true;
    }

    /**
     * 元のファイル名から拡張子を除いて英数字・_・- のみに整え、画像形式に応じた拡張子を付ける
     */
    private static function buildFileName(string $originalName, string $extension): string
    {
        $baseName = pathinfo(basename($originalName), PATHINFO_FILENAME);
        $baseName = (string) preg_replace('/[^A-Za-z0-9_-]/', '_', $baseName);
        $baseName = trim($baseName, '_');
        if ($baseName === '' || strtolower($baseName) === 'application') {
            $baseName = 'logo';
        }
        return $baseName . '.' . $extension;
    }
}
