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
        // basename() は PHP 7 以前ではロケール（Apache の既定は C）によって先頭のマルチバイト文字を落とすため使わない
        $destination = $uploadDir . (string) preg_replace('/^.*[\/\\\\]/su', '', $fileName);
        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return false;
        }
        copy($destination, $uploadDir . 'application.ico');
        return true;
    }

    /**
     * 保存用のファイル名を作る。拡張子は画像形式から付け直し、元の名前は次の文字だけ「_」に置き換えて使う
     * - 拡張子より前の「.」（x.php.png のような二重拡張子で PHP として実行させないため）
     * - Windows でファイル名に使えない文字と制御文字（パス区切りや、属性値を閉じる「"」「<」「>」を含む）
     * - 空白・「#」「%」「&」（ロゴの URL が壊れないように。sanitizeUploadFileName と同じ）
     * - 4 バイトの UTF-8 文字（logoname 列が utf8mb3 の環境では保存できないため）
     */
    private static function buildFileName(string $originalName, string $extension): string
    {
        $baseName = '';
        if (preg_match('//u', $originalName) === 1) {
            // basename() / pathinfo() はロケールによってマルチバイト文字を壊すため使わない
            $name = (string) preg_replace('/^.*[\/\\\\]/su', '', $originalName);
            $dotPos = strrpos($name, '.');
            $baseName = $dotPos === false ? $name : substr($name, 0, $dotPos);
            $baseName = (string) preg_replace('/[\x00-\x1F\x7F\\\\\/:*?"<>|.\s#%&\x{10000}-\x{10FFFF}]/u', '_', $baseName);
            // logoname 列（varchar(50)）に拡張子を含めて収まる長さにする
            $baseName = mb_substr($baseName, 0, 45, 'UTF-8');
        }
        if (trim($baseName, '_') === '' || strtolower($baseName) === 'application') {
            $baseName = 'logo';
        }
        return $baseName . '.' . $extension;
    }
}
