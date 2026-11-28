<?php
function findImage(array $catalog, string $id): ?array
{
    if (!preg_match('/^[0-9]+$/D', $id)) return null;
    foreach ($catalog['images'] as $image) {
        if ((string) $image['id'] === $id && !empty($image['active'])) return $image;
    }
    return null;
}

function validCid($cid): bool
{
    return is_string($cid) && ($cid === '' || preg_match('/^[0-9]{6,7}$/D', $cid) === 1);
}

function errorImage(string $name, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: image/png');
    header('Cache-Control: no-store');

    $messages = [
        'error_cid' => ['VATSIM-ID fehlt', 'Bitte gib deine VATSIM-ID an.'],
        'error_code' => ['Banner nicht gefunden', 'Bitte erstelle deinen Link erneut.'],
        'error_external' => ['Banner nicht verfügbar', 'Bitte versuche es später erneut.'],
    ];
    [$title, $detail] = $messages[$name] ?? $messages['error_external'];
    $image = imagecreatetruecolor(400, 80);
    imagefilledrectangle($image, 0, 0, 399, 79, 0x2b3f55);
    imagefilledrectangle($image, 0, 0, 3, 79, 0xea5763);
    $font = __DIR__ . '/../data/assets/fonts/Vatger-Bold.ttf';
    if (function_exists('imagettftext') && is_readable($font)) {
        imagettftext($image, 7, 0, 16, 19, 0xf0a1a5, $font, 'ROTBAN  /  HINWEIS');
        indicatorText($image, $font, $title, 16, 46, 15, 0xf0f1f3, 290);
        indicatorText($image, $font, $detail, 16, 67, 8, 0xc8ccd6, 290);
    } else {
        imagestring($image, 5, 16, 27, $title, 0xf0f1f3);
        imagestring($image, 2, 16, 56, $detail, 0xc8ccd6);
    }
    $logo = @imagecreatefrompng(__DIR__ . '/../data/assets/img/vatger-indicator-logo.png');
    if ($logo) imagecopyresampled($image, $logo, 323, 52, 0, 0, 73, 29, imagesx($logo), imagesy($logo));
    roundIndicatorCorners($image, 9);
    imagepng($image);
}

/** Cache by the complete resolved URL, including the CID. Failed refreshes are
 * throttled as well, so an unavailable upstream is not hammered on each view. */
function cachedRemoteImage(string $uri): string|false
{
    $directory = __DIR__ . '/../data/cache';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) return false;
    $key = hash('sha256', $uri);
    $cacheFile = $directory . '/' . $key . '.img';
    $lockFile = $directory . '/' . $key . '.lock';
    $lock = @fopen($lockFile, 'c+');
    if (!$lock) return false;
    if (!flock($lock, LOCK_EX)) { fclose($lock); return false; }
    try {
        clearstatcache(true, $cacheFile);
        clearstatcache(true, $lockFile);
        $cached = @file_get_contents($cacheFile);
        if ($cached !== false && !validRemoteImage($cached)) $cached = false;
        $lastAttempt = filemtime($lockFile);
        // A newly created lock has never been attempted; an empty lock records that state.
        $attempted = filesize($lockFile) > 0;
        if ($attempted && $lastAttempt !== false && time() - $lastAttempt < 1800) return $cached;

        // Persist the attempt before making the request, including failed attempts.
        rewind($lock);
        if (fwrite($lock, '1') !== 1 || !fflush($lock) || !touch($lockFile)) return $cached;
        $context = stream_context_create(['http' => ['timeout' => 5, 'follow_location' => 0]]);
        $bytes = @file_get_contents($uri, false, $context, 0, 8 * 1024 * 1024 + 1);
        // The interval starts after the request completes.
        @touch($lockFile);
        if ($bytes === false || !validRemoteImage($bytes)) return $cached;
        $temporary = @tempnam($directory, 'img-');
        if ($temporary === false) return $cached;
        if (@file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes) || !@rename($temporary, $cacheFile)) {
            @unlink($temporary);
            return $cached;
        }
        return $bytes;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function validRemoteImage(string $bytes): bool
{
    if (strlen($bytes) > 8 * 1024 * 1024) return false;
    $info = @getimagesizefromstring($bytes);
    if (!$info || !in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)
        || $info[0] * $info[1] > 20000000) return false;
    $decoded = @imagecreatefromstring($bytes);
    if (!$decoded) return false;
    return true;
}

function serveImage(array $image, string $cid, bool $preview = false): bool
{
    if (!empty($image['cid_required']) && $cid === '') {
        return false;
    }
    if (($image['type'] ?? '') === 'airport_banner') {
        return serveAirportBanner($image);
    }
    if (($image['type'] ?? '') === 'brand_banner') {
        return serveBrandBanner($image);
    }
    if (($image['type'] ?? '') === 'vatsim_indicator') {
        return serveVatsimIndicator($cid, $preview);
    }
    $uri = $preview && !empty($image['uri_preview']) ? $image['uri_preview'] : $image['uri'];
    $season = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('I') === '1' ? 'sommer' : 'winter';
    $uri = str_replace(['$cid', '$time'], [rawurlencode($cid), $season], $uri);
    // Local paths are relative to public/. External sources must use HTTPS.
    if (preg_match('~^https://~i', $uri)) {
        $bytes = cachedRemoteImage($uri);
        $extension = strtolower(pathinfo(parse_url($uri, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    } else {
        $root = realpath(__DIR__ . '/../public/images');
        $path = realpath(__DIR__ . '/../public/' . ltrim($uri, '/'));
        if (!$root || !$path || strpos($path, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
            return false;
        }
        $bytes = @file_get_contents($path, false, null, 0, 8 * 1024 * 1024 + 1);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    }
    if ($bytes === false || strlen($bytes) > 8 * 1024 * 1024) { return false; }
    // SVG must be a trusted local asset, never an external response.
    if ($extension === 'svg' && isset($path)) {
        header('Content-Type: image/svg+xml');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
        header('X-Content-Type-Options: nosniff');
        echo $bytes; return true;
    }
    $info = @getimagesizefromstring($bytes);
    $allowed = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
    if (!$info || !in_array($info['mime'], $allowed, true) || $info[0] * $info[1] > 20000000) { return false; }
    if ($info['mime'] === 'image/gif' || !empty($image['cid_required'])) {
        header('Content-Type: ' . $info['mime']); echo $bytes; return true;
    }
    $source = @imagecreatefromstring($bytes);
    if (!$source) { return false; }
    $scale = min(400 / $info[0], 80 / $info[1], 1);
    $width = max(1, (int) round($info[0] * $scale));
    $height = max(1, (int) round($info[1] * $scale));
    $result = imagecreatetruecolor($width, $height);
    imagealphablending($result, false); imagesavealpha($result, true);
    imagecopyresampled($result, $source, 0, 0, 0, 0, $width, $height, $info[0], $info[1]);
    if ($info['mime'] === 'image/webp' && function_exists('imagewebp')) {
        header('Content-Type: image/webp'); imagewebp($result);
    } else {
        header('Content-Type: image/png'); imagepng($result);
    }
    return true;
}
