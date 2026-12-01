<?php
// v2-Layout-Template — alle Variablen kommen vom Router (index.php):
// $loggedIn, $memberId, $memberName, $currentSeason, $appData,
// $progressSeasonCurrent, $progressSeasonLast, $_seasonPct, $_seasonDiff,
// $progressMonthCurrent, $progressMonthLast, $_monthPct, $_monthDiff,
// $_monthName, $_currentYear

// Cache-Busting: ?v=<filemtime> pro lokaler Asset-Datei. Der Browser/Kiosk laedt
// eine Datei erst neu, wenn sie sich geaendert hat. Ohne das blieb altes JS/CSS
// gecacht — die neue Logik (Rennen/Wanderfahrt) kam nie an.
$asset = function (string $rel): string {
    $fs = __DIR__ . '/../../' . ltrim($rel, '/');
    $m  = @filemtime($fs);
    return APP_BASE_PATH . '/' . ltrim($rel, '/') . '?v=' . ($m ?: time());
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../../includes/ui_token.php'; fb_ui_token_head(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title><?= htmlspecialchars(CLUB_NAME) ?> Fahrtenbuch</title>

    <!-- PWA / Offline-Resilienz: Manifest + Service Worker (siehe app.js) -->
    <!-- crossorigin=use-credentials: App liegt hinter HTTP Basic Auth (.htaccess),
         sonst lädt der Browser das Manifest ohne Zugangsdaten → 401. -->
    <link rel="manifest" href="<?= APP_BASE_PATH ?>/manifest.webmanifest" crossorigin="use-credentials">
    <meta name="theme-color" content="#0b1f33">

    <!-- Lokale Vendor-Assets (kein CDN — Kiosk-kompatibel) -->
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= $asset('assets/css/fonts.css') ?>">

    <!-- App CSS (Design-Tokens + neues Layout) -->
    <link rel="stylesheet" href="<?= $asset('assets/css/app.css') ?>">
    <link rel="stylesheet" href="<?= $asset('assets/css/badges.css') ?>">
</head>
<body>

<!-- App-Daten für JavaScript -->
<script id="app-data" type="application/json"><?= json_encode($appData) ?></script>

<!-- Globale Konfiguration für JS (analog classic) -->
<script>
    window.FahrtenbuchConfig = {
        clubName:       <?= json_encode(CLUB_NAME) ?>,
        clubFullName:   <?= json_encode(CLUB_FULL_NAME) ?>,
        clubBoatPrefix: <?= json_encode(CLUB_BOAT_PREFIX) ?>,
        serverTimezone: <?= json_encode(date_default_timezone_get()) ?>,
        basePath:       <?= json_encode(APP_BASE_PATH) ?>,
    };
    // Fuer competition.js (Wettkampf-Ergebnis-Modal nach Rennveranstaltung)
    window.APP_BASE_PATH = <?= json_encode(APP_BASE_PATH) ?>;
</script>

<!-- ── LAYOUT-SHELL ────────────────────────────────────────── -->
<div class="kh-app">

    <!-- Header -->
    <?php require_once __DIR__ . '/partials/header.php'; ?>

    <!-- 3-Spalten-Hauptbereich -->
    <div class="kh-main">

        <!-- Linke Spalte: Bootsliste -->
        <aside class="kh-sidebar">
            <?php require_once __DIR__ . '/partials/boat_sidebar.php'; ?>
        </aside>

        <!-- Mittlere Spalte: Dashboard -->
        <main class="kh-content">
            <?php require_once __DIR__ . '/partials/dashboard.php'; ?>
        </main>

        <!-- Rechte Spalte: Status -->
        <aside class="kh-status">
            <?php require_once __DIR__ . '/partials/status_panel.php'; ?>
        </aside>

    </div><!-- .kh-main -->

</div><!-- .kh-app -->

<!-- ── MODALS ──────────────────────────────────────────────── -->
<?php require_once __DIR__ . '/partials/modals.php'; ?>

<!-- ── SCRIPTS ─────────────────────────────────────────────── -->
<script src="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="<?= $asset('assets/js/app.js') ?>"></script>
<script src="<?= $asset('assets/js/header.js') ?>"></script>
<script src="<?= $asset('assets/js/chart.js') ?>"></script>
<script src="<?= $asset('assets/js/wetter.js') ?>"></script>
<script src="<?= $asset('assets/js/boats.js') ?>"></script>
<script src="<?= $asset('assets/js/dashboard.js') ?>"></script>
<script src="<?= $asset('assets/js/status.js') ?>"></script>
<script src="<?= $asset('assets/js/boat-detail.js') ?>"></script>
<script src="<?= $asset('assets/js/competition.js') ?>"></script>
<script src="<?= $asset('assets/js/start-trip.js') ?>"></script>
<script src="<?= $asset('assets/js/track-minimap.js') ?>"></script>
<script src="<?= $asset('assets/js/end-trip.js') ?>"></script>
<script src="<?= $asset('assets/js/join-trip.js') ?>"></script>
<script src="<?= $asset('assets/js/trips.js') ?>"></script>
<script src="<?= $asset('assets/js/reserve.js') ?>"></script>
<script src="<?= $asset('assets/js/login.js') ?>"></script>

<?php if ($loggedIn): ?>
<script src="<?= $asset('assets/js/member.js') ?>"></script>
<?php endif; ?>

</body>
</html>
