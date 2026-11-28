<?php
require __DIR__ . '/../src/bootstrap.php';
header('Cache-Control: no-store, no-cache, must-revalidate');
$ids = isset($_GET['img']) && is_string($_GET['img']) ? explode('_', ltrim($_GET['img'], '_')) : [];
$cid = $_GET['cid'] ?? '';
if (!$ids || count($ids) > 100 || !validCid($cid)) { errorImage('error_code'); exit; }
$images = [];
foreach ($ids as $id) {
    $image = findImage($catalog, $id);
    if ($image) {
        $images[] = $image;
    }
}
if (!$images) {
    errorImage('error_code');
    exit;
}
// Randomize once, then try each selected banner at most once.
for ($i = count($images) - 1; $i > 0; $i--) {
    $j = random_int(0, $i);
    [$images[$i], $images[$j]] = [$images[$j], $images[$i]];
}
foreach ($images as $image) {
    if (serveImage($image, $cid)) exit;
}
$missingCid = $cid === '' && count(array_filter($images, fn($image) => !empty($image['cid_required']))) === count($images);
errorImage($missingCid ? 'error_cid' : 'error_external');
