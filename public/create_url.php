<?php
require __DIR__ . '/../src/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
$cid = $_POST['cid'] ?? '';
$ids = array_diff(array_keys($_POST), ['cid', 'rotban_url']);
if (!validCid($cid) || !$ids || count($ids) > 100) {
    http_response_code(400); echo 'Bitte mindestens ein Banner und eine gültige VATSIM-ID auswählen.'; exit;
}
foreach ($ids as $id) {
    if (!findImage($catalog, (string) $id)) { http_response_code(400); echo 'Ungültige Bannerauswahl.'; exit; }
}
$query = ['img' => '_' . implode('_', $ids)];
if ($cid !== '') $query['cid'] = $cid;
echo rtrim($config['base_url'], '/') . '/gen.php?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
