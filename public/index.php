<?php
require __DIR__ . '/../src/bootstrap.php';
$images = array_values(array_filter($catalog['images'], fn($image) => !empty($image['active']) && ($image['visible'] ?? true)));
$groups = array_values(array_filter($catalog['groups'], fn($group) =>
    count(array_filter($images, fn($image) => $image['id_group'] == $group['id'])) > 0));
usort($groups, fn($a, $b) => ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0));
usort($images, fn($a, $b) => ($a['sort'] ?? 0) <=> ($b['sort'] ?? 0));
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Erstelle deinen persönlichen rotierenden Banner für das VATSIM Germany Forum.">
    <title>RotBan | VATSIM Germany</title>
    <link rel="icon" href="favicon.ico">
    <link rel="stylesheet" href="assets/css/styles.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="https://www.vatsim-germany.org/" aria-label="VATSIM Germany Startseite"><img src="assets/img/vatger-logo.svg" alt="VATSIM Germany"></a>
        <span class="header-label">COMMUNITY TOOLS <span>/</span> ROTBAN</span>
        <a class="header-link" href="https://board.vatger.de/">Zum Forum <span aria-hidden="true">↗</span></a>
    </div>
</header>
<main>
    <section class="hero">
        <div class="hero-inner">
            <div class="hero-content">
                <p class="eyebrow"><span></span> DEINE SIGNATUR. DEIN STIL.</p>
                <h1>Ein Banner.<br><em>Viele Möglichkeiten.</em></h1>
                <p class="hero-copy">Mach deine Signatur im VATSIM Germany Forum zu deiner eigenen. Wähle deine Lieblingsbanner und lass sie bei jedem Aufruf rotieren.</p>
                <a class="hero-button" href="#banner">Banner auswählen <span aria-hidden="true">↓</span></a>
            </div>
            <div class="hero-art" aria-hidden="true">
                <div class="art-orbit orbit-one"></div><div class="art-orbit orbit-two"></div>
                <div class="art-card art-card-back"><span>VATSIM GERMANY</span><strong>YOUR COMMUNITY.</strong><small>CONNECTED BY AVIATION</small></div>
                <div class="art-card art-card-front"><span>YOUR SIGNATURE</span><strong>READY FOR<br>DEPARTURE<span class="art-dot">.</span></strong><small>ROTATING BANNER GENERATOR</small></div>
                <span class="art-cross cross-one">✳</span><span class="art-cross cross-two">+</span>
            </div>
        </div>
    </section>
    <form id="rotban_form" class="workspace">
        <div class="intro" id="banner">
            <div><p class="eyebrow dark-eyebrow"><span></span> BANNER-KATALOG</p><h2>Stell dir deinen RotBan zusammen<span class="accent">.</span></h2><p>Wähle ein oder mehrere Motive. Dein RotBan zeigt sie abwechselnd in deiner Signatur.</p></div>
            <div class="catalog-count"><strong><?= count($images) ?></strong><span>Banner<br>zur Auswahl</span></div>
        </div>
        <?php if (!$images): ?><p class="empty-state">Derzeit sind keine Banner verfügbar.</p><?php endif; ?>
        <div class="catalog-layout">
            <aside class="sidebar" aria-label="Bannerkategorien">
                <p>KATEGORIEN</p>
                <nav><?php foreach ($groups as $group): ?><a href="#group-<?= h($group['id']) ?>"><?= h($group['description']) ?></a><?php endforeach; ?></nav>
                <div class="sidebar-note"><span>✳</span><p>Deine Auswahl kannst du jederzeit anpassen.</p></div>
            </aside>
            <div class="catalog">
                <?php foreach ($groups as $group): $groupImages = array_values(array_filter($images, fn($image) => $image['id_group'] == $group['id'])); if (!$groupImages) continue; ?>
                <section class="catalog-section" id="group-<?= h($group['id']) ?>">
                    <div class="section-heading"><div><p class="section-kicker">ENTDECKE DIE AUSWAHL</p><h3><?= h($group['description']) ?></h3></div><span><?= count($groupImages) ?> <?= count($groupImages) === 1 ? 'Banner' : 'Banner' ?></span></div>
                    <div class="banner-grid">
                        <?php foreach ($groupImages as $image): ?>
                        <label class="banner-card">
                            <input type="checkbox" name="<?= h($image['id']) ?>" value="0" aria-label="<?= h($image['description']) ?> auswählen">
                            <span class="preview"><img src="preview.php?id=<?= h($image['id']) ?>" alt="" loading="lazy"></span>
                            <span class="card-footer"><span><?= h($image['description']) ?><?php if (!empty($image['cid_required'])): ?> <small class="cid-tag">VATSIM-ID erforderlich</small><?php endif; ?></span><span class="checkmark" aria-hidden="true">✓</span></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endforeach; ?>
            </div>
        </div>
        <section class="generator" id="generator" aria-labelledby="generator-title">
            <div class="generator-heading"><div><p class="eyebrow"><span></span> FAST GESCHAFFT</p><h2 id="generator-title">Dein Link zum Abheben<span class="accent">.</span></h2><p>Auswahl getroffen? Erstelle deinen persönlichen RotBan-Link für deine Forum-Signatur.</p></div><div class="selected-badge"><strong id="selection-count">0</strong><span>ausgewählt</span></div></div>
            <div class="generator-controls"><div class="field"><label for="cid">VATSIM-ID <span>optional</span></label><input type="text" id="cid" name="cid" inputmode="numeric" pattern="[0-9]{6,7}" minlength="6" maxlength="7" placeholder="z. B. 123456" aria-describedby="cid-help"><small id="cid-help">Nur für Online-Indicators erforderlich.</small></div><button class="primary-button" type="submit">RotBan-Link generieren</button></div>
            <p class="form-message" id="form-message" role="status" aria-live="polite"></p>
            <div class="result" id="result" hidden><label for="rotban_url">Dein RotBan-Link</label><div class="result-row"><input id="rotban_url" readonly><button type="button" id="copy-button">Link kopieren</button></div><p>Füge diesen Link als Bild in deine Forum-Signatur ein.</p></div>
        </section>
    </form>
</main>
<footer class="site-footer"><div><span>Ein Service von <strong>VATSIM Germany</strong></span><span>Für unsere Community gemacht <span class="accent">♥</span></span><a href="https://board.vatger.de/">board.vatger.de</a></div></footer>
<div class="selection-bar" id="selection-bar" hidden><div><span class="selection-icon">✓</span><strong id="bar-count">0 Banner ausgewählt</strong><a href="#generator">Link erstellen</a></div></div>
</body>
</html>
