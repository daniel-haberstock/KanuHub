<?php
// Classic-Layout-Template — 1:1-Adaption von fahrtenbuch_bootshaus/index.php
// Alle Basis-Variablen kommen vom Router. Eigener Kiosk-Logout hier.

// Kiosk-Logout: bei Navigation zur Startseite Session beenden
if (!empty($_SESSION['stats_member_id']) || !empty($_SESSION['admin_logged_in'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    $loggedIn = false;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <?php require_once __DIR__ . '/../../includes/ui_token.php'; fb_ui_token_head(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Language" content="de-DE">
    <meta http-equiv="Cache-Control" content="no-cache, no-store, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">
    <title><?= htmlspecialchars(CLUB_NAME) ?> Fahrtenbuch</title>

    <!-- Lokale Vendor-Assets (kein CDN — Kiosk-kompatibel) -->
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/layouts/classic/css/style.css">
    <link rel="stylesheet" href="<?= APP_BASE_PATH ?>/layouts/classic/css/badges.css">
</head>
<body>
    <div class="container-fluid h-100">
        <!-- Header -->
        <div class="row bg-primary text-white py-3">
            <div class="col-12">
                <h2 class="mb-0 d-flex align-items-center">
                    <!-- Links: Kanuhub-Logo + Titel -->
                    <div class="d-flex align-items-center" style="flex:1 1 0; min-width:0;">
                        <img src="<?= APP_BASE_PATH ?>/assets/logo.png" alt="<?= htmlspecialchars(CLUB_NAME) ?>" height="36" style="filter: drop-shadow(0 0 0.1rem rgba(255, 255, 255, 1.8)); margin-right: 14px; padding-left: 20px;">
                        <span class="text-truncate"><?= htmlspecialchars(CLUB_NAME) ?> Fahrtenbuch</span>
                    </div>

                    <!-- Mitte: Kanu-Hub-Logo -->
                    <div class="d-inline-flex align-items-center justify-content-center mx-3" style="background:#fff; border-radius:8px; padding:4px 10px; line-height:0;">
                        <img src="<?= APP_BASE_PATH ?>/assets/kanuhub-logo.png" alt="Kanu-Hub" height="40">
                    </div>

                    <!-- Rechts: Uhr + Feedback + Admin -->
                    <div class="d-flex align-items-center justify-content-end" style="flex:1 1 0; min-width:0;">
                        <span id="header-clock" class="text-white text-nowrap"
                              style="font-size:1.05rem; font-weight:400; padding-right:20px; line-height:1.2; font-variant-numeric: tabular-nums;"
                              aria-live="off">
                            <span class="header-clock-date"></span>
                            <span class="header-clock-sep mx-2 opacity-75">·</span>
                            <span class="header-clock-time"></span>
                        </span>
                        <button type="button" onclick="openFeedbackModal()" title="Verbesserungsvorschlag senden"
                                class="text-white"
                                style="background:none; border:none; padding:0; font-size:1.5rem; padding-right:16px; line-height:1;">
                            <i class="bi bi-envelope-plus"></i>
                        </button>
                        <a href="<?= APP_BASE_PATH ?>/admin/" class="text-white" title="Administration" style="text-decoration: none; font-size: 1.5rem; padding-right: 20px;">
                            <i class="bi bi-gear"></i>
                        </a>
                    </div>
                </h2>
            </div>
        </div>

        <!-- Hauptbereich mit 3 Spalten -->
        <div class="row main-content">
            <!-- Linke Spalte: Verfügbare Boote -->
            <div class="col-md-3 boat-list-column">
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="bi bi-check-circle"></i> Verfügbare Boote</h5>
                    </div>
                    <div class="card-body p-0">
                        <!-- Suchfeld -->
                        <div class="p-2 border-bottom">
                            <input type="text" class="form-control" id="boat-search" placeholder="Boot suchen...">
                        </div>
                        <!-- Boot-Liste -->
                        <div class="scrollable-list" id="available-boats">
                            <div class="text-center p-3">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="visually-hidden">Lädt...</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mittlere Spalte: Aktionen -->
            <div class="col-md-6 action-column">
                <div class="d-flex flex-column gap-3 action-buttons">
                    <button class="btn btn-lg btn-primary" id="btn-new-trip">
                        <i class="bi bi-play-circle"></i> Neue Fahrt beginnen
                    </button>
                    <button class="btn btn-lg btn-outline-primary" id="btn-join-trip" onclick="openJoinTripModal()">
                        <i class="bi bi-people-fill"></i> Einer Fahrt anschließen
                    </button>
                    <button class="btn btn-lg btn-warning" id="btn-reserve-boat">
                        <i class="bi bi-calendar-check"></i> Boot reservieren
                    </button>
                    <button class="btn btn-lg btn-info" id="btn-add-backlog">
                        <i class="bi bi-journal-plus"></i> Fahrt nachtragen
                    </button>
                    <button class="btn btn-lg btn-secondary" id="btn-statistics"
                            data-bs-toggle="modal" data-bs-target="#memberLoginModal">
                        <i class="bi bi-person-circle"></i> Mitglieder-Bereich
                    </button>
                    <button class="btn btn-lg btn-info" id="btn-weather">
                        <i class="bi bi-cloud-sun"></i> Wetter<?php if (defined('STORM_WARNING_ENABLED') && STORM_WARNING_ENABLED): ?> &amp; Sturm<?php endif; ?>
                    </button>
                </div>

                <!-- ── Club-Fortschrittsbalken ────────────────────── -->
                <div class="card mt-3 club-progress-card">
                    <div class="card-header d-flex align-items-center gap-2 py-2 px-3" style="font-size: 14px;">
                        <i class="bi bi-trophy-fill"></i>
                        <span>Vereins-Fortschritt <strong><?= htmlspecialchars($currentSeason) ?></strong></span>
                    </div>
                    <div class="card-body py-2 px-3">

                        <!-- Saison gesamt -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <small class="text-muted fw-semibold">Saison gesamt</small>
                                <small>
                                    <strong><?= number_format($progressSeasonCurrent, 0, ',', '.') ?> km</strong>
                                    <?php if ($progressSeasonLast > 0): ?>
                                        <span class="<?= $_seasonDiff >= 0 ? 'text-success' : 'text-danger' ?> ms-1">
                                            <?= ($_seasonDiff >= 0 ? '+' : '') . number_format($_seasonDiff, 0, ',', '.') ?> km
                                        </span>
                                    <?php endif; ?>
                                </small>
                            </div>
                            <div class="progress" style="height: 12px; border-radius: 6px; background: #e9ecef;">
                                <div class="progress-bar <?= $_seasonPct >= 100 ? 'bg-success' : 'bg-info' ?>"
                                     role="progressbar"
                                     style="width: <?= $_seasonPct ?>%; border-radius: 6px; transition: width 1.2s ease;"
                                     title="<?= $_seasonPct ?>% des Vorjahres"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted" style="font-size:10px;">
                                    <?= number_format($progressSeasonCurrent, 0, ',', '.') ?> km aktuell
                                </small>
                                <small class="text-muted" style="font-size:10px;">
                                    Vorjahr: <?= number_format($progressSeasonLast, 0, ',', '.') ?> km
                                    <?php if ($_seasonPct > 0): ?>
                                        (<?= $_seasonPct ?>%)
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>

                        <!-- Aktueller Monat -->
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <small class="text-muted fw-semibold"><?= $_monthName ?> <?= $_currentYear ?></small>
                                <small>
                                    <strong><?= number_format($progressMonthCurrent, 0, ',', '.') ?> km</strong>
                                    <?php if ($progressMonthLast > 0): ?>
                                        <span class="<?= $_monthDiff >= 0 ? 'text-success' : 'text-danger' ?> ms-1">
                                            <?= ($_monthDiff >= 0 ? '+' : '') . number_format($_monthDiff, 0, ',', '.') ?> km
                                        </span>
                                    <?php endif; ?>
                                </small>
                            </div>
                            <div class="progress" style="height: 12px; border-radius: 6px; background: #e9ecef;">
                                <div class="progress-bar <?= $_monthPct >= 100 ? 'bg-success' : 'bg-warning' ?>"
                                     role="progressbar"
                                     style="width: <?= $_monthPct ?>%; border-radius: 6px; transition: width 1.2s ease;"
                                     title="<?= $_monthPct ?>% des Vorjahres-Monats"></div>
                            </div>
                            <div class="d-flex justify-content-between mt-1">
                                <small class="text-muted" style="font-size:10px;">
                                    <?= number_format($progressMonthCurrent, 0, ',', '.') ?> km aktuell
                                </small>
                                <small class="text-muted" style="font-size:10px;">
                                    Vorjahr: <?= number_format($progressMonthLast, 0, ',', '.') ?> km
                                    <?php if ($_monthPct > 0): ?>
                                        (<?= $_monthPct ?>%)
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Nächste Termine: dynamisch via events.js -->
                <div id="upcoming-events-container" class="w-100">
                    <!-- Wird von events.js befüllt -->
                </div>
            </div>

            <!-- Rechte Spalte: Status-Listen -->
            <div class="col-md-3 status-column">
                <!-- Boote auf Fahrt -->
                <div class="card mb-3">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0"><i class="bi bi-arrow-right-circle"></i> Boote auf Fahrt</h6>
                    </div>
                    <div class="card-body p-0 scrollable-list" id="boats-on-trip">
                        <div class="text-center p-2">
                            <div class="spinner-border spinner-border-sm text-primary" role="status">
                                <span class="visually-hidden">Lädt...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Beschädigte Boote -->
                <div class="card mb-3">
                    <div class="card-header bg-danger text-white">
                        <h6 class="mb-0"><i class="bi bi-exclamation-circle"></i> Beschädigte Boote</h6>
                    </div>
                    <div class="card-body p-0 scrollable-list" id="damaged-boats">
                        <div class="text-center p-2">
                            <div class="spinner-border spinner-border-sm text-danger" role="status">
                                <span class="visually-hidden">Lädt...</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Reservierte Boote -->
                <div class="card mb-3">
                    <div class="card-header bg-warning text-dark">
                        <h6 class="mb-0"><i class="bi bi-calendar"></i> Reservierte Boote</h6>
                    </div>
                    <div class="card-body p-0 scrollable-list" id="reserved-boats">
                        <div class="text-center p-2">
                            <div class="spinner-border spinner-border-sm text-warning" role="status">
                                <span class="visually-hidden">Lädt...</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->
    <?php include __DIR__ . '/../../includes/modals/new-trip-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/reserve-boat-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/damage-report-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/end-trip-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/statistics-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/member-login-modal-classic.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/boat-action-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/reservation-action-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/message-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/confirm-cancel-reservation-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/event-info-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/join-trip-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/feedback-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/trip-track-modal.php'; ?>
    <?php include __DIR__ . '/../../includes/modals/competition-result-modal.php'; ?>

    <!-- Lokale Vendor-Assets (kein CDN — Kiosk-kompatibel) -->
    <script src="<?= APP_BASE_PATH ?>/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script src="<?= APP_BASE_PATH ?>/assets/vendor/jquery/jquery.min.js"></script>

    <!-- APP_BASE_PATH + Konfiguration für JavaScript -->
    <script>
        window.APP_BASE_PATH = <?= json_encode(APP_BASE_PATH) ?>;
        window.FahrtenbuchConfig = {
            clubName:            <?= json_encode(CLUB_NAME) ?>,
            clubFullName:        <?= json_encode(CLUB_FULL_NAME) ?>,
            clubBoatPrefix:      <?= json_encode(CLUB_BOAT_PREFIX) ?>,
            windfinderLabel:     <?= json_encode(defined('WINDFINDER_LABEL')     ? WINDFINDER_LABEL     : '') ?>,
            stormWarningEnabled: <?= json_encode(defined('STORM_WARNING_ENABLED') && STORM_WARNING_ENABLED) ?>,
            stormWarningLabel:   <?= json_encode(defined('STORM_WARNING_LABEL')  ? STORM_WARNING_LABEL  : '') ?>,
            serverTimezone:      <?= json_encode(date_default_timezone_get()) ?>,
            basePath:            <?= json_encode(APP_BASE_PATH) ?>
        };
    </script>

    <?php $v = time(); ?>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/ui.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/autocomplete.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/boats.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/crew.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/trips.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/assets/js/competition.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/reservations.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/modals.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/feedback.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/events.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/weather.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/statistics.js?v=<?= $v ?>"></script>
    <script src="<?= APP_BASE_PATH ?>/layouts/classic/js/app.js?v=<?= $v ?>"></script>
</body>
</html>
