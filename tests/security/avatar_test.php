<?php
use service\Utility\Avatar;
require dirname(__DIR__, 2) . '/application/libraries/service/Utility/Avatar.php';

$path = tempnam(sys_get_temp_dir(), 'avatar-');
register_shutdown_function(function () use ($path) { unlink($path); });
function check($ok, $label) {
    if (!$ok) { throw new RuntimeException($label); }
}
foreach (['<html>fixture</html>', '<svg/>', 'text', "\x89PNG\r\n\x1a\n", str_repeat('x', Avatar::MAX_BYTES + 1)] as $invalid) {
    file_put_contents($path, $invalid);
    clearstatcache();
    check(Avatar::png($path) === FALSE, 'reject non-image or oversized legacy file');
}
$wide = imagecreatetruecolor(4097, 1);
imagepng($wide, $path);
clearstatcache();
check(Avatar::png($path) === FALSE, 'bound image dimensions');
$image = imagecreatetruecolor(3, 4);
foreach (['imagepng', 'imagejpeg', 'imagegif'] as $encode) {
    if (!function_exists($encode)) { continue; }
    $encode($image, $path);
    file_put_contents($path, 'trailing-fixture', FILE_APPEND);
    clearstatcache();
    $clean = Avatar::png($path);
    check($clean && getimagesizefromstring($clean)[2] === IMAGETYPE_PNG, 'raster re-encoded to PNG');
    check(strpos($clean, 'trailing-fixture') === FALSE, 'trailing content removed');
}
check(!Avatar::store(['tmp_name' => $path, 'error' => UPLOAD_ERR_OK]), 'non-upload denied');
echo "Avatar checks passed.\n";
