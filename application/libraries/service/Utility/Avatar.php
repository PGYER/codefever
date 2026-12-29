<?php
namespace service\Utility;

class Avatar
{
    const MAX_BYTES = 5242880;
    const MAX_PIXELS = 4194304;

    public static function store(array $file)
    {
        $tmp = $file['tmp_name'] ?? NULL;
        if (($file['error'] ?? NULL) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp)) {
            return FALSE;
        }
        $png = self::png($tmp);
        if ($png === FALSE) {
            return FALSE;
        }
        $storage = \Storage::factory('avatar');
        $key = UUID::getKey();
        $path = $storage->getPathByFileName($key);
        return $storage->writeFile($png, $path) ? $key : FALSE;
    }

    // Decode only bounded raster images and discard metadata and trailing bytes.
    // Run the same check on legacy avatars before serving them.
    public static function png(string $path)
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            return FALSE;
        }
        $bytes = file_get_contents($path, FALSE, NULL, 0, self::MAX_BYTES + 1);
        if (!$bytes || strlen($bytes) > self::MAX_BYTES) {
            return FALSE;
        }
        $info = @getimagesizefromstring($bytes);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF, IMAGETYPE_WEBP], TRUE)
            || !$info[0] || !$info[1] || max($info[0], $info[1]) > 4096
            || $info[0] * $info[1] > self::MAX_PIXELS) {
            return FALSE;
        }
        $image = @imagecreatefromstring($bytes);
        if (!$image) {
            return FALSE;
        }
        imagesavealpha($image, TRUE);
        ob_start();
        $ok = imagepng($image);
        $png = ob_get_clean();
        imagedestroy($image);
        return $ok && $png && strlen($png) <= self::MAX_BYTES ? $png : FALSE;
    }
}
