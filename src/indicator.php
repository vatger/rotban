<?php
/** Interpret only a complete, timestamped network snapshot. */
function indicatorSnapshot(array $feed, ?array $trackedCids = null): ?array
{
    $timestamp = $feed['general']['update_timestamp'] ?? null;
    if (!is_string($timestamp) || ($time = strtotime($timestamp)) === false || $time > time() + 60
        || !isset($feed['pilots'], $feed['controllers']) || !is_array($feed['pilots']) || !is_array($feed['controllers'])) return null;
    $online = [];
    foreach (['pilots' => 'PILOT', 'controllers' => 'ATC'] as $key => $type) {
        foreach ($feed[$key] as $entry) {
            $cid = (string) ($entry['cid'] ?? '');
            if ($trackedCids !== null && !array_key_exists($cid, $trackedCids)) continue;
            $callsign = $entry['callsign'] ?? '';
            if (!preg_match('/^[0-9]{6,7}$/D', $cid) || !is_string($callsign) || !preg_match('/^[A-Za-z0-9_-]{1,20}$/D', $callsign)) continue;
            $callsign = strtoupper($callsign);
            $observer = $type === 'ATC' && (in_array($entry['facility'] ?? null, [0, '0'], true) || str_ends_with($callsign, '_OBS'));
            $role = $observer ? 'OBSERVER' : $type;
            // A secondary observer connection must not hide an active pilot or controller.
            if ($observer && isset($online[$cid])) continue;
            $frequency = $entry['frequency'] ?? null;
            if ($role !== 'ATC' || !is_string($frequency) || !preg_match('/^1[1-3][0-9]\.[0-9]{3}$/D', $frequency)) $frequency = null;
            $logon = $entry['logon_time'] ?? null;
            $logonTime = is_string($logon) ? strtotime($logon) : false;
            $aircraft = $type === 'PILOT' ? ($entry['flight_plan']['aircraft_short'] ?? null) : null;
            if (!is_string($aircraft) || !preg_match('/^[A-Za-z0-9]{1,8}$/D', $aircraft)) $aircraft = null;
            $departure = $type === 'PILOT' ? ($entry['flight_plan']['departure'] ?? null) : null;
            $arrival = $type === 'PILOT' ? ($entry['flight_plan']['arrival'] ?? null) : null;
            $route = is_string($departure) && is_string($arrival)
                && preg_match('/^[A-Za-z0-9]{3,7}$/D', $departure)
                && preg_match('/^[A-Za-z0-9]{3,7}$/D', $arrival)
                ? ['departure' => strtoupper($departure), 'arrival' => strtoupper($arrival)] : null;
            $online[$cid] = ['route' => $route, 'aircraft' => $aircraft !== null ? strtoupper($aircraft) : null, 'type' => $role, 'callsign' => $callsign, 'frequency' => $frequency, 'last_seen' => gmdate('c', $time),
                'logon_time' => $logonTime !== false && $logonTime <= $time ? gmdate('c', $logonTime) : null];
        }
    }
    return ['time' => $time, 'online' => $online];
}

/** One shared fetch for all CIDs; update only CIDs requested by the application. */
function indicatorStatus(string $cid): ?array
{
    $dir = __DIR__ . '/../data/cache/indicator';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) return null;
    $lock = @fopen($dir . '/state.lock', 'c+');
    if (!$lock) return null;
    if (!flock($lock, LOCK_EX)) { fclose($lock); return null; }
    try {
        $path = $dir . '/state.json';
        $state = json_decode(@file_get_contents($path) ?: '', true);
        if (!is_array($state)) $state = [];
        $state['users'] = is_array($state['users'] ?? null) ? $state['users'] : [];
        $snapshot = is_array($state['snapshot'] ?? null) ? $state['snapshot'] : null;
        // Older state files contain the whole network snapshot. Keep only users
        // registered before this request, and preserve which CIDs were checked.
        if ($snapshot !== null) {
            $checked = is_array($snapshot['checked'] ?? null)
                ? array_intersect_key($snapshot['checked'], $state['users'])
                : array_fill_keys(array_keys($state['users']), true);
            $snapshot['online'] = array_intersect_key(
                is_array($snapshot['online'] ?? null) ? $snapshot['online'] : [],
                $state['users']
            );
            $snapshot['checked'] = $checked;
        }
        if (!array_key_exists($cid, $state['users'])) $state['users'][$cid] = null;
        if (time() - (int) ($state['last_attempt'] ?? 0) >= 120) {
            $state['last_attempt'] = time();
            $context = stream_context_create(['http' => ['timeout' => 8, 'follow_location' => 0, 'header' => "User-Agent: VATGER-RotBan/1.0\r\n"]]);
            $raw = @file_get_contents('https://data.vatsim.net/v3/vatsim-data.json', false, $context, 0, 30 * 1024 * 1024 + 1);
            $feed = $raw !== false && strlen($raw) <= 30 * 1024 * 1024 ? json_decode($raw, true) : null;
            $fresh = is_array($feed) ? indicatorSnapshot($feed, $state['users']) : null;
            if ($fresh !== null) $fresh['checked'] = array_fill_keys(array_keys($state['users']), true);
            // Never replace a newer snapshot with an older or malformed response.
            if ($fresh !== null && $fresh['time'] >= ($snapshot['time'] ?? 0)) $snapshot = $fresh;
        }
        if ($snapshot !== null) {
            foreach ($state['users'] as $trackedCid => $last) {
                if (isset($snapshot['online'][$trackedCid])) {
                    $activity = $snapshot['online'][$trackedCid];
                    // Retain the last known aircraft across ATC sessions or unfiled flight plans.
                    $activity['last_aircraft'] = $activity['aircraft'] ?? ($last['last_aircraft'] ?? $last['aircraft'] ?? null);
                    $activity['last_route'] = $activity['route'] ?? ($last['last_route'] ?? $last['route'] ?? null);
                    $state['users'][$trackedCid] = $activity;
                }
            }
        }
        $state['snapshot'] = $snapshot;
        $encoded = json_encode($state, JSON_UNESCAPED_SLASHES);
        $temporary = @tempnam($dir, 'state-');
        if ($encoded === false || $temporary === false || @file_put_contents($temporary, $encoded, LOCK_EX) !== strlen($encoded) || !@rename($temporary, $path)) {
            if ($temporary !== false) @unlink($temporary);
            return null;
        }
        $fresh = $snapshot !== null && isset($snapshot['checked'][$cid]) && time() - $snapshot['time'] <= 180;
        return ['status' => !$fresh ? 'unknown' : (isset($snapshot['online'][$cid]) ? 'online' : 'offline'), 'last' => $state['users'][$cid]];
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}


function indicatorPreview(string $variant): array
{
    $pilot = ['type' => 'PILOT', 'callsign' => 'DLH123', 'aircraft' => 'A320',
        'route' => ['departure' => 'EDDF', 'arrival' => 'EDDM']];
    $atc = ['type' => 'ATC', 'callsign' => 'EDDF_TWR', 'frequency' => '119.900'];
    $observer = ['type' => 'OBSERVER', 'callsign' => 'AB_OBS'];

    $exampleTimes = ['logon_time' => '2026-11-28T09:05:00Z', 'last_seen' => '2026-11-28T09:42:00Z'];
    $pilot += $exampleTimes;
    $atc += $exampleTimes;
    $observer += $exampleTimes;

    if (preg_match('/^(offline-)?atc-(twr|gnd|del|app|ctr)(?:-(eddf|eddm|eddb|eddl))?$/D', $variant, $position)) {
        [$atc['callsign'], $atc['frequency']] = match ($position[2]) {
            'gnd' => ['EDDF_GND', '121.800'],
            'del' => ['EDDF_DEL', '121.900'],
            'app' => ['EDDF_APP', '120.800'],
            'ctr' => ['EDGG_CTR', '123.275'],
            default => ['EDDF_TWR', '119.900'],
        };
        if (isset($position[3]) && $position[2] !== 'ctr') {
            $atc['callsign'] = strtoupper($position[3] . '_' . $position[2]);
            if ($position[3] !== 'eddf') unset($atc['frequency']);
        }
        return ['status' => $position[1] === '' ? 'online' : 'offline', 'last' => $atc];
    }

    return match ($variant) {
        'atc' => ['status' => 'online', 'last' => $atc],
        'observer' => ['status' => 'online', 'last' => $observer],
        'offline-pilot' => ['status' => 'offline', 'last' => $pilot],
        'offline-atc' => ['status' => 'offline', 'last' => $atc],
        'offline-observer' => ['status' => 'offline', 'last' => $observer],
        'offline' => ['status' => 'offline', 'last' => null],
        'unknown' => ['status' => 'unknown', 'last' => null],
        default => ['status' => 'online', 'last' => $pilot],
    };
}

function indicatorText(GdImage $image, string $font, string $text, int $x, int $baseline, int $size, int $color, int $width): int
{
    while ($size > 7) {
        $box = imagettfbbox($size, 0, $font, $text);
        if (!$box || $box[2] - $box[0] <= $width) break;
        $size--;
    }
    $box = imagettftext($image, $size, 0, $x, $baseline, $color, $font, $text);
    return $box ? $box[2] - $x : 0;
}

function indicatorAtcPosition(string $callsign): array
{
    $callsignParts = explode('_', $callsign);
    $position = end($callsignParts);
    $airport = $callsignParts[0];
    $tower = null;
    if (in_array($position, ['DEL', 'GND', 'TWR', 'APP'], true)
        && preg_match('/^[A-Z]{4}$/D', $airport)
        && is_file(__DIR__ . '/../data/assets/atc-svg/' . $airport . '.svg')) {
        $tower = 'atc-svg/' . $airport;
    }
    return match ($position) {
        'DEL' => ['Delivery', $tower],
        'GND' => ['Ground', $tower],
        'TWR' => ['Tower', $tower],
        'DEP' => ['Departure', null],
        'APP' => ['Approach', $tower],
        'CTR' => ['Center', null],
        'FSS' => ['Flight service', null],
        default => ['Air traffic control', null],
    };
}

/** Render the polygon, polyline and circle primitives used by RotBan's own SVGs. */
function drawIndicatorIcon(GdImage $image, string $name, int $background): void
{
    $path = __DIR__ . '/../data/assets/' . $name . '.svg';
    $svg = @file_get_contents($path);
    if ($svg === false || !preg_match('/^<svg\b[^>]*\bfill="#([a-fA-F0-9]{6})"/', $svg, $palette)) return;
    $color = (int) hexdec($palette[1]);

    // Render at 3x scale and downsample for smooth edges on the small PNG.
    $scale = 3;
    $size = 48 * $scale;
    $icon = imagecreatetruecolor($size, $size);
    imagefill($icon, 0, 0, $background);
    $stroke = (int) round(2.8 * $scale);
    imagesetthickness($icon, $stroke);
    preg_match_all('/<(polygon|polyline|circle)\b([^>]+)\/>/', $svg, $shapes, PREG_SET_ORDER);
    foreach ($shapes as [, $shape, $attributes]) {
        $paint = $shape === 'polyline' ? 'stroke' : 'fill';
        $shapeColor = preg_match('/\b' . $paint . '="#([a-fA-F0-9]{6})"/', $attributes, $override)
            ? (int) hexdec($override[1]) : $color;

        if ($shape === 'circle') {
            if (!preg_match('/cx="([0-9.]+)" cy="([0-9.]+)" r="([0-9.]+)"/', $attributes, $circle)) continue;
            [, $x, $y, $radius] = array_map('floatval', $circle);
            $cutout = str_contains($attributes, 'stroke="none"');
            $diameter = (int) round(2 * $radius * $scale) + ($cutout ? 0 : $stroke);
            imagefilledellipse($icon, (int) round($x * $scale), (int) round($y * $scale),
                $diameter, $diameter, $cutout ? $background : $shapeColor);
            continue;
        }

        if (!preg_match('/points="([0-9 ,]+)"/', $attributes, $points)) continue;
        $coordinates = array_map(fn($value) => (int) $value * $scale, preg_split('/[ ,]+/', $points[1]));
        if ($shape === 'polygon') {
            imagefilledpolygon($icon, $coordinates, $shapeColor);
            continue;
        }
        for ($i = 0; $i < count($coordinates); $i += 2) {
            [$x, $y] = [$coordinates[$i], $coordinates[$i + 1]];
            if ($i > 0) imageline($icon, $coordinates[$i - 2], $coordinates[$i - 1], $x, $y, $shapeColor);
            imagefilledellipse($icon, $x, $y, $stroke, $stroke, $shapeColor);
        }
    }
    imagecopyresampled($image, $icon, 225, 11, 0, 0, 58, 58, $size, $size);
}

function renderVatsimIndicator(array $status): GdImage|false
{
    $font = __DIR__ . '/../data/assets/fonts/Vatger-Bold.ttf';
    if (!function_exists('imagettftext') || !is_readable($font)) return false;

    $last = $status['last'] ?? [];
    $callsign = $last['callsign'] ?? '';
    $role = $last['type'] ?? '';
    // Older cached observer sessions were stored as ATC.
    if ($role === 'ATC' && str_ends_with($callsign, '_OBS')) $role = 'OBSERVER';
    $online = $status['status'] === 'online';
    $statusLabel = match ($status['status']) {
        'online' => 'ONLINE',
        'offline' => 'OFFLINE',
        default => 'STATUS UNKNOWN',
    };
    // VATGER brandbook tokens converted from OKLCH to 8-bit sRGB.
    [$roleLabel, $accent] = match ($role) {
        'PILOT' => ['PILOT', 0x9ebbe0], // primary-300
        'ATC' => ['ATC', 0xf0a1a5], // accent-300
        'OBSERVER' => ['OBSERVER', 0xc8ccd6], // secondary-200
        default => ['VATSIM NETWORK', 0xc8ccd6],
    };

    $image = imagecreatetruecolor(400, 80);
    if (!$image) return false;
    $background = 0x2b3f55; // primary-900
    $white = 0xf0f1f3; // secondary-50
    $muted = 0xc8ccd6; // secondary-200
    $panel = 0x162330; // primary-950
    $statusColor = $online ? 0x88e8a7 : $muted; // success-300

    imagefilledrectangle($image, 0, 0, 399, 79, $background);
    $stripeColor = $online ? 0xea5763 : $muted; // accent-500 or secondary-200
    imagefilledrectangle($image, 0, 0, 3, 79, $stripeColor);
    $compact = $callsign === '';
    $statusOffset = $compact ? 5 : 0;
    $statusBox = imagettfbbox(7, 0, $font, $statusLabel);
    $badgeRight = 40 + ($statusBox ? $statusBox[2] : 94);
    imagefilledrectangle($image, 15, 8 + $statusOffset, $badgeRight, 24 + $statusOffset, $panel);
    imagefilledellipse($image, 23, 16 + $statusOffset, 6, 6, $statusColor);
    indicatorText($image, $font, $statusLabel, 32, 20 + $statusOffset, 7, $statusColor, 94);
    $caption = !$compact && !$online ? 'LAST ' . $roleLabel : $roleLabel;
    indicatorText($image, $font, $caption, $badgeRight + 10, 20 + $statusOffset, 8, $accent, 122);

    $title = $callsign ?: 'No activity recorded';
    if ($compact && $status['status'] === 'unknown') $title = 'Live feed unavailable';
    indicatorText($image, $font, $title, 16, $compact ? 57 : 49, 18, $white, $compact ? 250 : 194);

    $aircraftLabel = '';
    $iconName = null;
    if ($role === 'PILOT') {
        $aircraft = $last['aircraft'] ?? $last['last_aircraft'] ?? '';
        $route = $last['route'] ?? $last['last_route'] ?? null;
        if (preg_match('/^[A-Z0-9]{1,8}$/D', $aircraft)) {
            if (!drawAircraftSvg($image, $aircraft)) drawAircraftIllustration($image, $aircraft, $muted, $accent);
            $aircraftLabel = $online && empty($last['aircraft']) ? 'LAST ' . $aircraft : $aircraft;
        }
        $detail = 'No filed route';
        if (is_array($route) && preg_match('/^[A-Z0-9]{3,7}$/D', $route['departure'] ?? '')
            && preg_match('/^[A-Z0-9]{3,7}$/D', $route['arrival'] ?? '')) {
            $prefix = $online && empty($last['route']) ? 'LAST ' : '';
            $detail = $prefix . $route['departure'] . '  >  ' . $route['arrival'];
        }
    } elseif ($role === 'ATC') {
        [$detail, $iconName] = indicatorAtcPosition($callsign);
        if (isset($last['frequency'])) $detail .= '  ·  ' . $last['frequency'] . ' MHz';
    } elseif ($role === 'OBSERVER') {
        $detail = 'Network observation';
    } else {
        $detail = '';
    }
    if ($detail !== '') {
        $detailWidth = indicatorText($image, $font, $detail, 16, 68, 9, $muted, $aircraftLabel !== '' ? 126 : 194);
        if ($aircraftLabel !== '') {
            $separator = 25 + $detailWidth;
            imagefilledellipse($image, $separator, 64, 3, 3, $muted);
            indicatorText($image, $font, $aircraftLabel, $separator + 9, 68, 9, $accent, max(55, 211 - ($separator + 9)));
        }
    }

    if ($iconName !== null) {
        drawIndicatorIcon($image, $iconName, $background);
    }
    $sessionStart = $online ? ($last['logon_time'] ?? null) : null;
    $timestamp = $sessionStart ?? ($last['last_seen'] ?? null);
    if (is_string($timestamp) && ($time = strtotime($timestamp)) !== false) {
        $label = $sessionStart !== null ? 'ONLINE SINCE' : 'LAST SEEN';
        $timeText = gmdate('d M H:i', $time) . 'Z';
        indicatorText($image, $font, $label, 301, 19, 7, $muted, 90);
        indicatorText($image, $font, $timeText, 301, 35, 8, $white, 90);
    }

    $logo = @imagecreatefrompng(__DIR__ . '/../data/assets/img/vatger-indicator-logo.png');
    if ($logo) {
        imagecopyresampled($image, $logo, 323, 52, 0, 0, 73, 29, imagesx($logo), imagesy($logo));
    }
    roundIndicatorCorners($image, 9);
    return $image;
}

/** Clip the corners after drawing, with partial alpha along the curve. */
function roundIndicatorCorners(GdImage $image, int $radius): void
{
    imagealphablending($image, false);
    imagesavealpha($image, true);
    $right = imagesx($image) - 1;
    $bottom = imagesy($image) - 1;

    for ($y = 0; $y < $radius; $y++) {
        for ($x = 0; $x < $radius; $x++) {
            $inside = 0;
            for ($sy = 0; $sy < 4; $sy++) {
                for ($sx = 0; $sx < 4; $sx++) {
                    $dx = $radius - ($x + ($sx + 0.5) / 4);
                    $dy = $radius - ($y + ($sy + 0.5) / 4);
                    if ($dx * $dx + $dy * $dy <= $radius * $radius) $inside++;
                }
            }
            if ($inside === 16) continue;

            $alpha = (int) round(127 * (16 - $inside) / 16);
            foreach ([[$x, $y], [$right - $x, $y], [$x, $bottom - $y], [$right - $x, $bottom - $y]] as [$px, $py]) {
                $rgb = imagecolorat($image, $px, $py) & 0xffffff;
                imagesetpixel($image, $px, $py, ($alpha << 24) | $rgb);
            }
        }
    }
}

function serveVatsimIndicator(string $cid, bool $preview, string $variant = ''): bool
{
    if ($cid === '' || !validCid($cid)) return false;
    $status = $preview ? indicatorPreview($variant) : indicatorStatus($cid);
    if ($status === null || !($image = renderVatsimIndicator($status))) return false;

    header('Content-Type: image/png');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    return imagepng($image);
}
