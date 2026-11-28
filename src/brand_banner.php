<?php
/** Draw the catalog's VATGER community and regional signature banners. */
function serveBrandBanner(array $entry): bool
{
    $font = __DIR__ . '/../data/assets/fonts/Vatger-Bold.ttf';
    if (!function_exists('imagettftext') || !is_readable($font)) return false;

    $id = (int) ($entry['design_id'] ?? $entry['id']);
    $designs = [
        9 => ['BREMEN', 'FLIGHT INFORMATION REGION', 'EDWW'],
        10 => ['LANGEN', 'FLIGHT INFORMATION REGION', 'EDGG'],
        11 => ['MÜNCHEN', 'FLIGHT INFORMATION REGION', 'EDMM'],
        12 => ['LANGEN', 'VATSIM GERMANY / FIR', 'EDGG'],
        14 => ['WEBSITE', 'VATSIM GERMANY', 'vatsim-germany.org'],
        15 => ['FACEBOOK', 'VATSIM GERMANY', 'facebook.com/vatger'],
        16 => ['TWITTER / X', 'VATSIM GERMANY', '@VATGER'],
        22 => ['WEBSITE', 'VATSIM GERMANY', 'vatsim-germany.org'],
        23 => ['FACEBOOK', 'VATSIM GERMANY', 'Vatsim Germany'],
        24 => ['INSTAGRAM', 'VATSIM GERMANY', '@vatger'],
        25 => ['TIKTOK', 'VATSIM GERMANY', '@VATGER'],
        26 => ['TWITCH', 'VATSIM GERMANY', 'VATSIMGermany'],
        27 => ['TWITTER / X', 'VATSIM GERMANY', '@VATGER'],
    ];
    if (!isset($designs[$id])) return false;
    [$title, $category, $tag] = $designs[$id];
    // Social and website banners lead with the account, followed by the service.
    if (in_array($id, [14, 15, 16, 22, 23, 24, 25, 26, 27], true)) {
        [$title, $tag] = [$tag, $title];
    }

    $image = imagecreatetruecolor(400, 80);
    if (!$image) return false;
    $background = 0x2b3f55;
    $white = 0xf0f1f3;
    $muted = 0xc8ccd6;
    $accent = 0xea5763;
    $blue = 0x9ebbe0;
    imagefilledrectangle($image, 0, 0, 399, 79, $background);
    imagefilledrectangle($image, 0, 0, 3, 79, $accent);

    imagettftext($image, 7, 0, 16, 17, $muted, $font, $category);
    indicatorText($image, $font, $title, 15, 46, 18, $white, 218);
    imagefilledrectangle($image, 16, 57, 34, 59, $accent);
    indicatorText($image, $font, $tag, 42, 63, 9, $blue, 188);

    $logo = @imagecreatefrompng(__DIR__ . '/../data/assets/img/vatger-indicator-logo.png');
    if ($logo) imagecopyresampled($image, $logo, 238, 12, 0, 0, 155, 61, imagesx($logo), imagesy($logo));
    roundIndicatorCorners($image, 9);
    header('Content-Type: image/png');
    imagepng($image);
    return true;
}
