<?php
require __DIR__ . '/../src/bootstrap.php';
$id = $_GET['id'] ?? '';
$image = is_string($id) ? findImage($catalog, $id) : null;
if (!$image) { errorImage('error_code', 404); exit; }
if (($image['type'] ?? '') === 'vatsim_indicator') {
    $variant = $_GET['variant'] ?? '';
    if (!serveVatsimIndicator($config['preview_cid'], true, is_string($variant) ? $variant : '')) errorImage('error_external');
    exit;
}
if (!serveImage($image, $config['preview_cid'], true)) errorImage('error_external');
