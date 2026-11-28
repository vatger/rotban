<?php
/** Return an illustrative silhouette category for common ICAO aircraft types. */
function aircraftIllustration(string $type): string
{
    $type = strtoupper($type);
    if (in_array($type, ['C172', 'C152', 'C182', 'C206', 'PA28', 'PA24', 'DA40', 'DA42', 'SR22', 'BE58'], true)) return 'propeller';
    if (in_array($type, ['A332', 'A333', 'A338', 'A339', 'A342', 'A343', 'A346', 'A359', 'A35K', 'A388', 'B744', 'B748', 'B762', 'B763', 'B764', 'B772', 'B77W', 'B788', 'B789', 'B78X'], true)) return 'widebody';
    if (in_array($type, ['A318', 'A319', 'A320', 'A20N', 'A321', 'A21N', 'B731', 'B732', 'B733', 'B734', 'B735', 'B736', 'B737', 'B738', 'B739', 'B38M', 'B39M', 'E170', 'E175', 'E190', 'E195', 'CRJ7', 'CRJ9'], true)) return 'jet';
    return 'generic';
}

/** Draw a top-down silhouette, not a specific aircraft model. */
function drawAircraftIllustration(GdImage $image, string $type, int $color, int $detail): void
{
    $kind = aircraftIllustration($type);
    $x = 214; $y = 19;
    if ($kind === 'propeller') {
        imagefilledpolygon($image, [$x+30,$y+20,$x+12,$y+2,$x+18,$y+2,$x+46,$y+18,$x+30,$y+20], $color);
        imagefilledpolygon($image, [$x+30,$y+22,$x+12,$y+40,$x+18,$y+40,$x+46,$y+24,$x+30,$y+22], $color);
        imagefilledellipse($image, $x+40, $y+21, 68, 8, $color);
        imagefilledpolygon($image, [$x+12,$y+21,$x+3,$y+12,$x+8,$y+12,$x+23,$y+20,$x+23,$y+22,$x+8,$y+30,$x+3,$y+30], $color);
        imagefilledrectangle($image, $x+74, $y+13, $x+75, $y+29, $detail);
    } else {
        $span = $kind === 'widebody' ? 22 : 18;
        imagefilledpolygon($image, [$x+29,$y+19,$x+9,$y+21-$span,$x+17,$y+21-$span,$x+51,$y+18,$x+29,$y+19], $color);
        imagefilledpolygon($image, [$x+29,$y+23,$x+9,$y+21+$span,$x+17,$y+21+$span,$x+51,$y+24,$x+29,$y+23], $color);
        imagefilledellipse($image, $x+41, $y+21, 76, $kind === 'widebody' ? 10 : 8, $color);
        imagefilledpolygon($image, [$x+13,$y+21,$x+3,$y+10,$x+9,$y+10,$x+25,$y+19,$x+25,$y+23,$x+9,$y+32,$x+3,$y+32], $color);
        if ($kind !== 'generic') {
            imagefilledellipse($image, $x+31, $y+13, 12, 4, $detail);
            imagefilledellipse($image, $x+31, $y+29, 12, 4, $detail);
        }
    }
}

/** Render the trusted, generated Wingspan SVG polygon subset using GD. */
function drawAircraftSvg(GdImage $image, string $type): bool
{
    if (!preg_match('/^[A-Z0-9]{1,8}$/D', $type)) return false;
    $path = __DIR__ . '/../data/assets/aircraft-svg/' . $type . '.svg';
    $svg = @file_get_contents($path);
    if ($svg === false || !preg_match('/viewBox="([-0-9.]+) ([-0-9.]+) ([-0-9.]+) ([-0-9.]+)"/', $svg, $view)) return false;
    [, $vx, $vy, $vw, $vh] = array_map('floatval', $view);
    if ($vw <= 0 || $vh <= 0) return false;
    $scale = min(78 / $vw, 62 / $vh);
    $offsetX = 215 + (78 - $vw * $scale) / 2;
    $offsetY = 9 + (62 - $vh * $scale) / 2;
    if (!preg_match_all('/<path class="ws-(secondary|accent|primary)"[^>]* d="([^"]*)"/', $svg, $paths, PREG_SET_ORDER)) return false;
    $colors = [
        'secondary' => 0x9ebbe0, /* primary-300 */
        'accent' => 0xea5763, /* accent-500 */
        'primary' => 0xf0f1f3, /* secondary-50 */
    ];
    foreach ($paths as $item) {
        preg_match_all('/M([^Z]+)Z/', $item[2], $polygons);
        foreach ($polygons[1] as $polygon) {
            preg_match_all('/(-?\d+(?:\.\d+)?)\s+(-?\d+(?:\.\d+)?)/', $polygon, $points, PREG_SET_ORDER);
            $coordinates = [];
            foreach ($points as $point) {
                $coordinates[] = (int) round($offsetX + ((float) $point[1] - $vx) * $scale);
                $coordinates[] = (int) round($offsetY + ((float) $point[2] - $vy) * $scale);
            }
            if (count($coordinates) >= 6) imagefilledpolygon($image, $coordinates, $colors[$item[1]]);
        }
    }
    return true;
}
