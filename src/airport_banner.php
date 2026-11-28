<?php
/** Build an airport event banner using the published times from the original artwork. */
function airportBannerImage(int $id, string $season, bool $alternate = false): GdImage|false
{
    $designs = [
        1 => ['BERLIN', 'EDDB', 'DIENSTAG', '17:30–20:30Z', '18:30–21:30Z'],
        2 => ['BERLIN', 'EDDB', 'DIENSTAG', '17:30–20:30Z', '18:30–21:30Z'],
        3 => ['FRANKFURT', 'EDDF', 'FREITAG', '18:00–20:00Z', '19:00–21:00Z'],
        4 => ['FRANKFURT', 'EDDF', 'FREITAG', '18:00–20:00Z', '19:00–21:00Z'],
        5 => ['STUTTGART', 'EDDS', 'SONNTAG', '18:00–20:00Z', '19:00–21:00Z'],
        6 => ['KÖLN/BONN', 'EDDK', 'MITTWOCH', '17:00–20:00Z', '18:00–21:00Z'],
        7 => ['MÜNCHEN', 'EDDM', 'MITTWOCH', '17:30–20:30Z', '18:30–21:30Z'],
        8 => ['NÜRNBERG', 'EDDN', 'MONTAG', '17:30–20:30Z', '18:30–21:30Z'],
        29 => ['DÜSSELDORF', 'EDDL', 'MONTAG', '17:00–20:00Z', '18:00–21:00Z'],
        // The old entry says Thursday, while its artwork says Sunday.
        30 => ['STUTTGART', 'EDDS', 'DONNERSTAG', '', ''],
    ];
    $font = __DIR__ . '/../data/assets/fonts/Vatger-Bold.ttf';
    if (!isset($designs[$id]) || !in_array($season, ['sommer', 'winter'], true)
        || !function_exists('imagettftext') || !is_readable($font)) return false;
    [$airport, $icao, $day, $summerTime, $winterTime] = $designs[$id];

    $image = imagecreatetruecolor(400, 80);
    if (!$image) return false;
    $background = 0x2b3f55;
    $white = 0xf0f1f3;
    $muted = 0xc8ccd6;
    $accent = $season === 'sommer' ? 0xea5763 : 0x9ebbe0;
    imagefilledrectangle($image, 0, 0, 399, 79, $background);
    imagefilledrectangle($image, 0, 0, 3, 79, $accent);

    imagettftext($image, 7, 0, 16, 17, $muted, $font, 'VATSIM GERMANY  /  ' . $icao);
    indicatorText($image, $font, $alternate ? 'FRIDAY' : $airport, 15, 46, 18, $white, 215);
    imagefilledrectangle($image, 16, 57, 34, 59, $accent);
    $hours = $season === 'sommer' ? $summerTime : $winterTime;
    $schedule = $hours !== '' ? $day . '  /  ' . $hours : $day;
    indicatorText($image, $font, $schedule, 42, 63, 8, 0x9ebbe0, 190);
    $logo = @imagecreatefrompng(__DIR__ . '/../data/assets/img/vatger-indicator-logo.png');
    if ($logo) imagecopyresampled($image, $logo, 238, 12, 0, 0, 155, 61, imagesx($logo), imagesy($logo));
    roundIndicatorCorners($image, 9);
    return $image;
}

function serveAirportBanner(array $entry): bool
{
    $id = (int) ($entry['design_id'] ?? $entry['id']);
    $season = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('I') === '1' ? 'sommer' : 'winter';
    if ($id === 4) {
        $path = __DIR__ . '/../data/assets/airport-banners/frankfurt-' . $season . '.gif';
        if (!is_file($path)) return false;
        header('Content-Type: image/gif');
        return readfile($path) !== false;
    }
    $image = airportBannerImage($id, $season);
    if (!$image) return false;
    header('Content-Type: image/png');
    return imagepng($image);
}
