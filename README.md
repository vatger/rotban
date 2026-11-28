# RotBan

RotBan generates a URL that serves a randomly selected banner for use in a forum signature. The catalog is file-based; no database is required.

## Setup

PHP 8.0 or newer with the GD extension and FreeType support is required. Configure the web server's document root to `public/`; `src/` and `data/` must not be web-accessible. Set the `ROTBAN_BASE_URL` environment variable to the public URL (without a trailing slash), or edit `data/config.php`. The default is the existing production URL.

For local development, from the project root:

```sh
ROTBAN_BASE_URL=http://localhost:8000 php -S localhost:8000 -t public
```

In PowerShell, set `$env:ROTBAN_BASE_URL = 'http://localhost:8000'` before running `php -S localhost:8000 -t public`.

## Catalog

`data/catalog.php` contains the available local banners and returns `groups` and `images` arrays. Example entries:

```php
'groups' => [
    ['id' => 1, 'description' => 'Banners', 'sort' => 1],
],
'images' => [
    ['id' => 123, 'id_group' => 1, 'description' => 'Example',
     'sort' => 1, 'active' => true, 'cid_required' => false,
     'uri' => 'images/example.webp', 'uri_preview' => ''],
],
```

The catalog preserves the original database IDs and activation states. Temporary IDs used during local development had different meanings, so links generated before the database migration may need to be recreated. Keep catalog IDs stable once links are in use. The URI is relative to `public/` and local files must be under `public/images/`; HTTPS sources are also supported. `$cid` and `$time` in URIs are replaced with the VATSIM ID and `sommer` or `winter` according to Berlin daylight saving time. Optional `uri_preview` overrides the source for previews. A CID-required banner without a CID displays an error image.

PNG and JPEG images are resized to fit 400 × 80 and returned as PNG; WebP images are returned as WebP. GIFs retain their animation, and CID-dependent images pass through. Trusted local SVG files are served directly as SVG; size these assets appropriately. The application does not convert existing images to WebP or SVG. Forum image proxies and caches can affect rotation and supported formats; verify behavior on the target XenForo installation. Rotating responses request that caches do not store them, but a proxy may disregard that instruction.

The catalog controls which external HTTPS sources the server accesses. Only add trusted sources and trusted SVG files. The error images are excluded from the selectable catalog.

## External image cache

External HTTPS images are cached in `data/cache/` for at least 30 minutes per resolved URL (including VATSIM ID). Ensure the PHP process can create and write this directory; it must stay outside the web root. Requests for the same URL share a lock, and failed refreshes are also throttled for 30 minutes. A valid stale image is used if a refresh fails. If no cached image exists, the generator tries the other selected banners before showing a warning image. The cache is local to the server and does not coordinate between separate servers; size and retention should be monitored when many IDs are used.

## Built-in VATSIM online indicator

The built-in online indicator is catalog entry 1 and requires a VATSIM ID. It uses the public VATSIM v3 data feed, shared across all requested IDs, with at most one refresh attempt every two minutes per server. Pilot and controller callsigns, the last known aircraft type, and the filed departure and destination are displayed in a 400 × 80 PNG using the VATGER font. Aircraft and route information come from a filed flight plan when available; the indicator shows departure and destination, not the full airway route. Last observed endpoints are retained across offline and ATC sessions and marked as last. The banner uses a local SVG silhouette for supported ICAO types and a generic category silhouette for other types. The source and license are recorded in `data/assets/aircraft-svg/`. SVG polygon geometry is rendered with GD into the PNG banner. The preview uses example data and does not register a user.

The application records the last observed type, callsign, aircraft type, departure and destination, session logon time (when supplied), and feed observation time for each requested CID in `data/cache/indicator/`. Only requested CIDs are retained in the state file. On each refresh it updates all previously requested IDs. A newly requested CID may show an unknown status until the next shared feed refresh. This is observation-based history, not a complete login history: activity is missed when no indicator requests trigger refreshes. A successful fresh snapshot without the CID means offline; a feed older than three minutes or an unavailable feed is shown as unknown. Cache and history are local to each server and require persistent writable storage. Protect this directory from web access and manage its retention according to the deployment's privacy requirements.

Airport event banners automatically switch their UTC event times with the Europe/Berlin daylight-saving transition. Their schedules were carried over from the old banner artwork and should be checked when events change. The original Berlin Tuesday database ID is retained.
