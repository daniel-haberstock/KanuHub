<?php
$pageTitle = 'Fahrtenbuch — Verwaltung';
require_once __DIR__ . '/../../includes/header.php';

$fbBase = rtrim(FAHRTENBUCH_API_URL, '/');

// Lokal verwaltbare Tabellen (über manage.php)
$lokal = [
    ['Boote',              'boats',              'Bootsname, Typ, Plätze, Bild, Steckbrief.'],
    ['Reservierungen',     'boat_reservations',  'Alle Boot-Reservierungen ansehen / korrigieren.'],
    ['Boots-Schäden',      'boat_damages',       'Schadensmeldungen + Reparatur-Status.'],
    ['Gewässer',           'waters',             'Gewässer-Stammdaten (Bezug für Strecken).'],
    ['Strecken',           'routes',             'Vordefinierte Strecken mit Distanzen.'],
    ['Lokale Events',      'local_events',       'Wiederkehrende und einmalige Vereinsevents.'],
    ['Arbeitsdienst',      'work_hours',         'Arbeitsdienst-Stunden pro Mitglied.'],
    ['Administratoren',    'admins',             'Fahrtenbuch-Admin-Accounts (Passwort-Hash automatisch).'],
    ['System-Meldungen',   'system_messages',    'Banner / Hinweise für Fahrtenbuch + App.'],
];

// Funktionen die im Fahrtenbuch komplex sind (Workflow/Sync) — externer Link
$extern = [
    ['Mitglieder verwalten',     'admin/members.php',           'Mitglieder-Stammdaten (komplex: YCom-Sync).'],
    ['Import: Nicht zugeordnet', 'admin/unmatched-persons.php', 'Beim YCom-Import nicht zugeordnete Personen.'],
    ['DKV eFB-Sync',             'admin/efb-sync.php',          'Synchronisierung mit dem Deutschen Kanu-Verband.'],
    ['Fahrten korrigieren',      'admin/trips.php',             'Bestehende Fahrteneinträge bearbeiten.'],
    ['Historische Fahrten',      'admin/import.php',            'Altdaten-Import.'],
    ['Anhänger-Statistik',       'admin/trailer-statistics.php','Anhänger-Nutzungsstatistik.'],
];
?>

<div class="alert alert-success d-flex align-items-start gap-2">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22" class="mt-1 flex-shrink-0">
    <polyline points="20 6 9 17 4 12"/>
  </svg>
  <div>
    <strong>Integrierte Vereinsverwaltung.</strong>
    Die Verwaltungs-Tools sind direkt in die App eingebunden (gemeinsame Fahrtenbuch-DB).
    Komplexere Workflows (Mitglieder-Sync, Import, DKV-eFB, Fahrten-Korrektur) bleiben im Fahrtenbuch-Backend
    — Login per SSO über YCom.
  </div>
</div>

<div class="card mb-3">
  <div class="card-header"><h3 class="card-title">Lokal verwalten</h3></div>
  <div class="card-body">
    <div class="row g-3">
      <?php foreach ($lokal as $row):
        list($label, $tbl, $desc) = $row;
      ?>
        <div class="col-md-6 col-lg-4">
          <a href="manage.php?table=<?= urlencode($tbl) ?>"
             class="card card-link h-100" style="text-decoration:none;color:inherit;border:1px solid var(--tblr-border-color,#dee2e6)">
            <div class="card-body">
              <div class="fw-bold"><?= htmlspecialchars($label) ?></div>
              <div class="text-muted small mt-1"><?= htmlspecialchars($desc) ?></div>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Komplexe Tools — im Fahrtenbuch-Backend</h3>
  </div>
  <div class="card-body">
    <p class="text-muted small">
      Diese Tools beinhalten Workflows die enger mit dem Fahrtenbuch verzahnt sind und werden dort gepflegt.
      Login ist derselbe (SSO über YCom).
    </p>
    <div class="row g-3">
      <?php foreach ($extern as $row):
        list($label, $path, $desc) = $row;
        $href = $fbBase . '/' . ltrim($path, '/');
      ?>
        <div class="col-md-6 col-lg-4">
          <a href="<?= htmlspecialchars($href) ?>" target="_blank" rel="noopener"
             class="card card-link h-100" style="text-decoration:none;color:inherit;border:1px solid var(--tblr-border-color,#dee2e6)">
            <div class="card-body">
              <div class="fw-bold"><?= htmlspecialchars($label) ?> <span class="text-muted small">↗</span></div>
              <div class="text-muted small mt-1"><?= htmlspecialchars($desc) ?></div>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
