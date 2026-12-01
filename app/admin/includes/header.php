<?php
ob_start(); // Output-Buffer, damit header(Location:...) auch nach HTML-Output noch funktioniert
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

if (defined('DEBUG') && DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
    ini_set('log_errors',     '1');
    ini_set('error_log', __DIR__ . '/../admin_errors.log');
}

// Globaler Error-Handler: jeder fatale Fehler landet sichtbar im Browser + Log
set_exception_handler(function(Throwable $e) {
    http_response_code(500);
    $msg = '[' . date('Y-m-d H:i:s') . '] ' . get_class($e) . ': ' . $e->getMessage()
         . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() . "\n\n";
    @file_put_contents(__DIR__ . '/../admin_errors.log', $msg, FILE_APPEND);
    if (defined('DEBUG') && DEBUG) {
        echo '<pre style="background:#fee;color:#700;padding:16px;border:1px solid #c00;font-family:monospace;white-space:pre-wrap">'
           . htmlspecialchars($msg) . '</pre>';
    } else {
        echo '<h1>500 — siehe admin_errors.log</h1>';
    }
});

session_init();

// Admin redirect — don't use json_error(), redirect to login
$adminRoot = str_repeat('../', max(0, substr_count(str_replace('\\', '/', $_SERVER['PHP_SELF']), '/') - 2));
if (empty($_SESSION['user_id']) || ($_SESSION['rolle'] ?? '') !== 'vorstand') {
    header('Location: ' . $adminRoot . 'index.php');
    exit;
}

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$userName    = htmlspecialchars($_SESSION['name'] ?? 'Admin');
$pageTitle   = $pageTitle ?? 'Dashboard';

// PDO-Handle für alle Admin-Subpages
$pdo = db();

// Modul-Toggles (steuern Sidebar-Einträge)
require_once __DIR__ . '/../../api/lib/settings.php';
$modArb       = app_setting_bool('module_arbeitsstunden_aktiv', true);
$modChallenge = app_setting_bool('module_challenge_aktiv',     true);

function is_active(string $href): string {
    global $currentPage;
    return basename($href, '.php') === $currentPage ? 'active' : '';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($pageTitle) ?> – <?= htmlspecialchars(CLUB_SHORT_NAME) ?> Verwaltung</title>
  <link rel="stylesheet" href="<?= $adminRoot ?>assets/tabler.min.css">
  <style>
    :root { --kh: <?= CLUB_COLOR_PRIMARY ?>; }
    .sidebar { background: var(--kh) !important; }
    /* Tabler-Badges: bg-secondary hat keine Farbgebung in unserem Theme,
       daher hier explizit sichtbar machen. */
    .badge.bg-secondary { background:#5a6068 !important; color:#fff !important; }
    .badge.bg-success   { background:#1f6f3c !important; color:#fff !important; }
    .badge.bg-warning   { background:#fff4d6 !important; color:#8a6100 !important; }
    .badge.bg-danger    { background:#a51c1c !important; color:#fff !important; }
    .navbar-vertical .nav-link.active {
      background: rgba(255,255,255,.15) !important;
      color: #fff !important;
      font-weight: 600;
    }
    .navbar-vertical .nav-link { color: rgba(255,255,255,.8) !important; }
    .navbar-vertical .nav-link:hover { color: #fff !important; background: rgba(255,255,255,.08) !important; }
    .nav-section-label { font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: rgba(255,255,255,.45); padding: .5rem .75rem .25rem; }
  </style>
</head>
<body class="antialiased">
<div class="wrapper">
  <aside class="navbar navbar-vertical navbar-expand-lg" style="background:var(--kh)">
    <div class="container-fluid">
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#sidebar-menu">
        <span class="navbar-toggler-icon"></span>
      </button>
      <h1 class="navbar-brand">
        <a href="<?= str_repeat('../', substr_count($_SERVER['PHP_SELF'], '/') - 2) ?>index.php" style="color:#fff;text-decoration:none;font-size:.95rem;font-weight:700;display:flex;align-items:center;gap:8px">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
          <?= htmlspecialchars(CLUB_SHORT_NAME) ?> Verwaltung
        </a>
      </h1>
      <div class="collapse navbar-collapse" id="sidebar-menu">
        <ul class="navbar-nav pt-lg-3">
          <?php
          $adminRoot = str_repeat('../', substr_count($_SERVER['PHP_SELF'], '/') - 2);
          $currentBase = basename($_SERVER['PHP_SELF'], '.php');
          $currentTable = $_GET['table'] ?? null;

          // Einzelner Link
          function nav_link(string $href, string $svgPath, string $label, bool $external = false): void {
              global $adminRoot, $currentPage;
              $pg     = basename($href, '.php');
              $active = $pg === $currentPage ? 'active' : '';
              $url    = $external ? $href : ($adminRoot . $href);
              $target = $external ? ' target="_blank" rel="noopener"' : '';
              echo "<li class=\"nav-item\"><a href=\"" . htmlspecialchars($url) . "\"$target class=\"nav-link {$active}\"><span class=\"nav-link-icon d-md-none d-lg-inline-block\"><svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" width=\"20\" height=\"20\"><path d=\"{$svgPath}\"/></svg></span><span class=\"nav-link-title\">{$label}</span></a></li>";
          }

          // Aufklappbare Gruppe — items: [['label', 'href' (relativ ODER http(s)://), 'svg', 'manageTable'?], ...]
          // showWhenActive: zusätzlich aufklappen wenn currentPage einem item-href matcht
          function nav_group(string $id, string $label, string $groupSvg, array $items): void {
              global $adminRoot, $currentPage, $currentTable;

              // ist eine der Items aktiv? → Gruppe vorab aufklappen
              $isActive = false;
              foreach ($items as $it) {
                  if (!empty($it['manageTable']) && $currentTable === $it['manageTable']) { $isActive = true; break; }
                  $pg = isset($it['href']) ? basename($it['href'], '.php') : '';
                  if ($pg && $pg === $currentPage) { $isActive = true; break; }
              }
              $showClass = $isActive ? ' show' : '';
              $expanded  = $isActive ? 'true' : 'false';
              ?>
              <li class="nav-item">
                <a class="nav-link" data-bs-toggle="collapse" href="#nav-grp-<?= htmlspecialchars($id) ?>"
                   role="button" aria-expanded="<?= $expanded ?>" aria-controls="nav-grp-<?= htmlspecialchars($id) ?>">
                  <span class="nav-link-icon d-md-none d-lg-inline-block">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><path d="<?= htmlspecialchars($groupSvg) ?>"/></svg>
                  </span>
                  <span class="nav-link-title"><?= htmlspecialchars($label) ?></span>
                  <span class="ms-auto" style="transition:transform .2s;<?= $isActive ? 'transform:rotate(180deg)' : '' ?>">▾</span>
                </a>
                <div class="collapse<?= $showClass ?>" id="nav-grp-<?= htmlspecialchars($id) ?>">
                  <ul class="navbar-nav ps-3 ms-2" style="border-left:1px solid rgba(255,255,255,.15)">
                    <?php foreach ($items as $it):
                      $href = $it['href'];
                      $external = preg_match('#^https?://#i', $href);
                      $url = $external ? $href : ($adminRoot . ltrim($href, '/'));
                      $pg  = $external ? '' : basename($href, '.php');
                      $isItemActive = false;
                      if (!empty($it['manageTable'])) {
                          $isItemActive = ($currentTable === $it['manageTable']);
                      } else {
                          $isItemActive = ($pg && $pg === $currentPage);
                      }
                      $active = $isItemActive ? ' active' : '';
                      $target = $external ? ' target="_blank" rel="noopener"' : '';
                      $arrow  = $external ? ' ↗' : '';
                    ?>
                      <li class="nav-item">
                        <a href="<?= htmlspecialchars($url) ?>"<?= $target ?> class="nav-link<?= $active ?>" style="padding-left:8px">
                          <?php if (!empty($it['svg'])): ?>
                            <span class="nav-link-icon d-md-none d-lg-inline-block">
                              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="18" height="18"><path d="<?= htmlspecialchars($it['svg']) ?>"/></svg>
                            </span>
                          <?php endif; ?>
                          <span class="nav-link-title" style="font-size:.88rem"><?= htmlspecialchars($it['label']) ?><?= $arrow ?></span>
                        </a>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              </li>
              <?php
          }

          function nav_section(string $label): void {
              echo "<li class=\"nav-item\"><div class=\"nav-section-label\">{$label}</div></li>";
          }
          ?>
          <li class="nav-item">
            <a href="<?= $adminRoot ?>index.php" class="nav-link <?= basename($_SERVER['PHP_SELF'], '.php') === 'index' ? 'active' : '' ?>">
              <span class="nav-link-icon d-md-none d-lg-inline-block"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="20" height="20"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg></span>
              <span class="nav-link-title">Dashboard</span>
            </a>
          </li>

          <?php nav_section('Verein'); ?>

          <?php nav_group('verein', 'Vereinsverwaltung', 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z', [
              ['label' => 'Übersicht',          'href' => 'pages/verein/uebersicht.php',     'svg' => 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z'],
              ['label' => 'Mitglieder',         'href' => 'pages/verein/mitglieder.php',     'svg' => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z'],
              ['label' => 'Familien',           'href' => 'pages/verein/familien.php',       'svg' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z'],
              ['label' => 'Lagerplätze & Spinde','href' => 'pages/verein/lagerplaetze.php',  'svg' => 'M3 17l2.5-7h13L21 17H3'],
              ['label' => 'Arbeitsstunden',     'href' => 'pages/verein/arbeitsstunden.php', 'svg' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2'],
              ['label' => 'Listen & Meldungen', 'href' => 'pages/verein/listen.php',         'svg' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01'],
          ]); ?>

          <?php nav_group('finanzen', 'Beiträge & Finanzen', 'M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6', [
              ['label' => 'Beitragslauf',        'href' => 'pages/verein/beitragslauf.php',   'svg' => 'M12 1v22M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6'],
              ['label' => 'Offene Posten & Mahnwesen', 'href' => 'pages/verein/forderungen.php', 'svg' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zm0 0v6h6'],
              ['label' => 'Beitragsordnung',     'href' => 'pages/verein/beitragsordnung.php','svg' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z'],
          ]); ?>

          <?php nav_section('App'); ?>

          <?php nav_group('komm', 'Kommunikation', 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z', [
              ['label' => 'News',            'href' => 'pages/app/news.php',  'svg' => 'M4 22h16a2 2 0 0 0 2-2V4a2 2 0 0 0-2-2H8a2 2 0 0 0-2 2v16a2 2 0 0 1-2 2'],
              ['label' => 'Chat',            'href' => 'pages/app/chat.php',  'svg' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'],
              ['label' => 'Schwarzes Brett', 'href' => 'pages/app/brett.php', 'svg' => 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'],
              ['label' => 'Abstimmungen',    'href' => 'pages/app/abstimmungen.php', 'svg' => 'M9 11l3 3L22 4M3 12v7a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7'],
              ['label' => 'Medienarchiv',    'href' => 'pages/app/medien.php', 'svg' => 'M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2zM12 17a4 4 0 1 0 0-8 4 4 0 0 0 0 8z'],
          ]); ?>

          <?php nav_group('aktiv', 'Aktivitäten', 'M3 4h18v18H3V4zm0 6h18M8 2v4M16 2v4', [
              ['label' => 'Termine',           'href' => 'pages/app/termine.php',          'svg' => 'M3 4h18v18H3V4zm0 6h18M8 2v4M16 2v4'],
              ['label' => 'Trainingsgruppen',  'href' => 'pages/app/trainingsgruppen.php', 'svg' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M12 7a4 4 0 1 0 0-8 4 4 0 0 0 0 8z'],
          ]); ?>

          <?php
              $verwItems = [
                  ['label' => 'Nutzer',     'href' => 'pages/app/nutzer.php', 'svg' => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z'],
                  ['label' => 'Audit-Log',  'href' => 'pages/app/audit.php',  'svg' => 'M9 12l2 2 4-4M21 12c0 4.97-4.03 9-9 9s-9-4.03-9-9 4.03-9 9-9c1.43 0 2.78.34 4 .94'],
              ];
              if ($modChallenge) {
                  $verwItems[] = ['label' => 'Vereins-Challenge','href' => 'pages/app/challenge.php', 'svg' => 'M12 2l3 7 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z'];
              }
              $verwItems[] = ['label' => 'App-Module',      'href' => 'pages/app/settings.php',  'svg' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82'];
              nav_group('verw', 'Verwaltung', 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z', $verwItems);
          ?>

          <?php nav_section('Webseite'); ?>

          <?php nav_group('web-termine', 'Terminkalender', 'M3 4h18v18H3V4zm0 6h18M8 2v4M16 2v4', [
              ['label' => 'REDAXO-Termine', 'href' => 'pages/app/redaxo_termine.php', 'svg' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z'],
          ]); ?>

          <?php nav_section('Fahrtenbuch'); ?>

          <?php nav_link('pages/app/kiosk.php', 'M2 3h20v14H2zm6 18h8M12 17v4',
                        'Bootshaus-Kiosk'); ?>

          <?php nav_group('fb-stats', 'Statistik & Übersicht', 'M22 12h-4l-3 9L9 3l-3 9H2', [
              ['label' => 'Übersicht',  'href' => 'pages/fahrtenbuch/uebersicht.php',  'svg' => 'M22 12h-4l-3 9L9 3l-3 9H2'],
              ['label' => 'Mitglieder', 'href' => 'pages/fahrtenbuch/mitglieder.php', 'svg' => 'M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75'],
              ['label' => 'Boote',      'href' => 'pages/fahrtenbuch/boote.php',      'svg' => 'M3 17l2.5-7h13L21 17H3'],
              ['label' => 'Tool-Übersicht', 'href' => 'pages/fahrtenbuch/verwaltung.php', 'svg' => 'M3 12a9 9 0 1 1 18 0 9 9 0 0 1-18 0zm5-3h8v6H8z'],
          ]); ?>

          <?php
            // Boote & Fahrten (lokal verwaltbar)
            nav_group('fb-boats', 'Boote & Fahrten', 'M3 17l2.5-7h13L21 17H3', [
                ['label' => 'Boote',          'href' => 'pages/fahrtenbuch/manage.php?table=boats',             'svg' => 'M3 17l2.5-7h13L21 17H3', 'manageTable' => 'boats'],
                ['label' => 'Fahrten',        'href' => 'pages/fahrtenbuch/fahrten.php',                        'svg' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zm0 0v6h6m-4 1H8m8 4H8'],
                ['label' => 'Reservierungen', 'href' => 'pages/fahrtenbuch/manage.php?table=boat_reservations', 'svg' => 'M19 3H5c-1.1 0-2 .9-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2zM3 9h18', 'manageTable' => 'boat_reservations'],
                ['label' => 'Schäden',        'href' => 'pages/fahrtenbuch/manage.php?table=boat_damages',      'svg' => 'M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z', 'manageTable' => 'boat_damages'],
            ]);
            // Strecken & Gewässer
            nav_group('fb-routes', 'Strecken & Gewässer', 'M3 12a9 9 0 0 0 18 0M12 3v18', [
                ['label' => 'Strecken', 'href' => 'pages/fahrtenbuch/manage.php?table=routes', 'svg' => 'M3 12a9 9 0 0 0 18 0M12 3v18', 'manageTable' => 'routes'],
                ['label' => 'Gewässer', 'href' => 'pages/fahrtenbuch/manage.php?table=waters', 'svg' => 'M2 12s4-8 10-8 10 8 10 8-4 8-10 8S2 12 2 12z', 'manageTable' => 'waters'],
            ]);
            // Termine & Arbeitsdienst — Arbeitsdienst-Eintrag nur wenn Modul aktiv
            $eventsItems = [
                ['label' => 'Lokale Events', 'href' => 'pages/fahrtenbuch/manage.php?table=local_events', 'svg' => 'M3 4h18v18H3V4zm0 6h18M8 2v4M16 2v4', 'manageTable' => 'local_events'],
            ];
            if ($modArb) {
                $eventsItems[] = ['label' => 'Arbeitsdienst', 'href' => 'pages/fahrtenbuch/manage.php?table=work_hours', 'svg' => 'M22 12h-4l-3 9L9 3l-3 9H2', 'manageTable' => 'work_hours'];
            }
            nav_group('fb-events', $modArb ? 'Events & Arbeitsdienst' : 'Events',
                      'M3 4h18v18H3V4zm0 6h18M8 2v4M16 2v4', $eventsItems);
            // System
            nav_group('fb-system', 'System', 'M12 2l3 7 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z', [
                ['label' => 'FB-Admins',       'href' => 'pages/fahrtenbuch/manage.php?table=admins',          'svg' => 'M12 2l3 7 7 1-5 5 1 7-6-3-6 3 1-7-5-5 7-1z', 'manageTable' => 'admins'],
                ['label' => 'System-Meldungen','href' => 'pages/fahrtenbuch/manage.php?table=system_messages', 'svg' => 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z', 'manageTable' => 'system_messages'],
            ]);

            // Externe Workflow-Tools — direkt ins Fahrtenbuch
            $fbBase = rtrim(FAHRTENBUCH_API_URL, '/');
            nav_group('fb-extern', 'Externe Tools', 'M14 3h7v7M21 3l-9 9M5 5h6v6M5 13v6h6', [
                ['label' => 'Mitglieder verwalten',  'href' => $fbBase . '/admin/members.php',           'svg' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M11 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0z'],
                ['label' => 'Nicht zugeordnet',      'href' => $fbBase . '/admin/unmatched-persons.php', 'svg' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM6 21v-2a4 4 0 0 1 4-4h4'],
                ['label' => 'DKV eFB-Sync',          'href' => $fbBase . '/admin/efb-sync.php',          'svg' => 'M21 12a9 9 0 1 1-3-6.7l3-3v6h-6'],
                ['label' => 'Fahrten korrigieren',   'href' => $fbBase . '/admin/trips.php',             'svg' => 'M11 4H4v16h16v-7M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z'],
                ['label' => 'Historische Fahrten',   'href' => $fbBase . '/admin/import.php',            'svg' => 'M3 3v18h18M7 15l4-4 4 4 5-5'],
                ['label' => 'Anhänger-Statistik',    'href' => $fbBase . '/admin/trailer-statistics.php','svg' => 'M3 12h14v6H3z'],
            ]);
          ?>

        </ul>
        <div class="mt-auto pb-3 px-3" style="border-top:1px solid rgba(255,255,255,.15);padding-top:12px">
          <div style="color:rgba(255,255,255,.7);font-size:.82rem;margin-bottom:6px"><?= $userName ?></div>
          <a href="<?= $adminRoot ?>../../api/auth/logout.php" style="color:rgba(255,255,255,.55);font-size:.8rem;text-decoration:none">↩ Abmelden</a>
        </div>
      </div>
    </div>
  </aside>

  <div class="page-wrapper">
    <div class="page-header d-print-none">
      <div class="container-xl">
        <h2 class="page-title"><?= htmlspecialchars($pageTitle) ?></h2>
      </div>
    </div>
    <div class="page-body">
      <div class="container-xl">
