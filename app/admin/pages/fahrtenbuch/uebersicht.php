<?php
$pageTitle = 'Fahrtenbuch – Übersicht';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/db.php';

$saisonStart = null;
$err = null;
$stats = [
    'aktive_mitglieder' => 0,
    'fahrten_saison'    => 0,
    'km_saison'         => 0.0,
    'fahrten_total'     => 0,
    'boote_gesamt'      => 0,
    'boote_aktiv'       => 0,
    'reservierungen_kommend' => 0,
    'schaeden_offen'    => 0,
    'letzte_fahrten'    => [],
    'top_paddler'       => [],
];

try {
    $fb = fb_db();

    // Saison-Start ermitteln: Saison läuft 1. Oktober → 30. September
    $now = new DateTime();
    $jahr = (int)$now->format('Y');
    $monat = (int)$now->format('n');
    $saisonStartJahr = $monat >= 10 ? $jahr : $jahr - 1;
    $saisonStart = $saisonStartJahr . '-10-01';

    $stats['aktive_mitglieder'] = (int)$fb->query("
        SELECT COUNT(*) FROM members
        WHERE valid_until IS NULL OR valid_until >= CURDATE()
    ")->fetchColumn();

    $stats['fahrten_saison'] = (int)$fb->prepare("SELECT COUNT(*) FROM trips WHERE start_date >= ?")->execute([$saisonStart]) ?: 0;
    $stmt = $fb->prepare("SELECT COUNT(*) FROM trips WHERE start_date >= ?");
    $stmt->execute([$saisonStart]);
    $stats['fahrten_saison'] = (int)$stmt->fetchColumn();

    $stmt = $fb->prepare("SELECT COALESCE(SUM(distance),0) FROM trips WHERE start_date >= ?");
    $stmt->execute([$saisonStart]);
    $stats['km_saison'] = (float)$stmt->fetchColumn();

    $stats['fahrten_total'] = (int)$fb->query("SELECT COUNT(*) FROM trips")->fetchColumn();

    $stats['boote_gesamt'] = (int)$fb->query("
        SELECT COUNT(*) FROM boats
        WHERE valid_until IS NULL OR valid_until >= CURDATE()
    ")->fetchColumn();

    // Boote die aktuell unterwegs sind (laufende Fahrten)
    $stats['boote_aktiv'] = (int)$fb->query("
        SELECT COUNT(DISTINCT boat_id) FROM trips
        WHERE is_completed = 0 AND boat_id IS NOT NULL
    ")->fetchColumn();

    $stats['reservierungen_kommend'] = (int)$fb->query("
        SELECT COUNT(*) FROM boat_reservations
        WHERE reservation_end >= NOW()
    ")->fetchColumn();

    $stats['schaeden_offen'] = (int)$fb->query("
        SELECT COUNT(*) FROM boat_damages WHERE is_fixed = 0
    ")->fetchColumn();

    // Letzte 5 Fahrten
    $stats['letzte_fahrten'] = $fb->query("
        SELECT t.id, t.start_date, t.start_time, t.distance, t.session_type,
               COALESCE(b.boat_name, t.boat_name) AS boat,
               COALESCE(t.route_custom, CONCAT(r.start_point,' → ',r.end_point)) AS strecke
        FROM trips t
        LEFT JOIN boats b ON b.id = t.boat_id
        LEFT JOIN routes r ON r.id = t.route_id
        ORDER BY t.start_date DESC, t.start_time DESC
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Top-Paddler Saison (über trip_crew)
    $stmt = $fb->prepare("
        SELECT m.first_name, m.last_name, COUNT(DISTINCT t.id) AS fahrten, COALESCE(SUM(t.distance),0) AS km
        FROM trips t
        JOIN trip_crew tc ON tc.trip_id = t.id
        JOIN members m ON m.id = tc.member_id
        WHERE t.start_date >= ?
        GROUP BY m.id
        ORDER BY km DESC
        LIMIT 5
    ");
    $stmt->execute([$saisonStart]);
    $stats['top_paddler'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    $err = $e->getMessage();
}
?>

<?php if ($err): ?>
  <div class="alert alert-danger">Datenbank-Fehler: <?= htmlspecialchars($err) ?></div>
<?php endif; ?>

<div class="text-muted small mb-3">Saison ab <?= htmlspecialchars($saisonStart ?? '–') ?> · Daten direkt aus der Fahrtenbuch-DB</div>

<div class="row row-deck row-cards mb-3">
  <div class="col-sm-6 col-lg-3">
    <div class="card"><div class="card-body">
      <div class="subheader">Aktive Mitglieder</div>
      <div class="h1"><?= (int)$stats['aktive_mitglieder'] ?></div>
    </div></div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card"><div class="card-body">
      <div class="subheader">Fahrten Saison</div>
      <div class="h1"><?= (int)$stats['fahrten_saison'] ?></div>
      <div class="text-muted small">gesamt <?= number_format((int)$stats['fahrten_total'], 0, ',', '.') ?></div>
    </div></div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card"><div class="card-body">
      <div class="subheader">Vereins-km Saison</div>
      <div class="h1"><?= number_format($stats['km_saison'], 0, ',', '.') ?> km</div>
    </div></div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card"><div class="card-body">
      <div class="subheader">Boote unterwegs</div>
      <div class="h1"><?= (int)$stats['boote_aktiv'] ?> / <?= (int)$stats['boote_gesamt'] ?></div>
    </div></div>
  </div>
</div>

<div class="row row-deck row-cards mb-4">
  <div class="col-sm-6">
    <div class="card"><div class="card-body">
      <div class="subheader">Kommende Reservierungen</div>
      <div class="h2"><?= (int)$stats['reservierungen_kommend'] ?></div>
      <a href="manage.php?table=boat_reservations" class="btn btn-sm btn-outline-secondary mt-1">Verwalten →</a>
    </div></div>
  </div>
  <div class="col-sm-6">
    <div class="card"><div class="card-body">
      <div class="subheader">Offene Schäden</div>
      <div class="h2" style="color:<?= $stats['schaeden_offen'] > 0 ? '#b71c1c' : 'inherit' ?>">
        <?= (int)$stats['schaeden_offen'] ?>
      </div>
      <a href="manage.php?table=boat_damages" class="btn btn-sm btn-outline-secondary mt-1">Verwalten →</a>
    </div></div>
  </div>
</div>

<div class="row">
  <div class="col-md-7">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Letzte Fahrten</h3></div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Datum</th><th>Boot</th><th>Strecke</th><th>km</th><th>Typ</th></tr></thead>
          <tbody>
          <?php foreach ($stats['letzte_fahrten'] as $f): ?>
            <tr>
              <td class="text-muted small">
                <?= date('d.m.Y', strtotime($f['start_date'])) ?>
                <?= $f['start_time'] ? substr($f['start_time'],0,5) : '' ?>
              </td>
              <td><?= htmlspecialchars($f['boat'] ?? '–') ?></td>
              <td class="text-muted small"><?= htmlspecialchars($f['strecke'] ?? '–') ?></td>
              <td><?= $f['distance'] ? number_format((float)$f['distance'], 1, ',', '.') : '–' ?></td>
              <td><span class="badge bg-secondary"><?= htmlspecialchars($f['session_type']) ?></span></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$stats['letzte_fahrten']): ?>
            <tr><td colspan="5" class="text-muted text-center py-3">Keine Fahrten.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-md-5">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Top Paddler Saison</h3></div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Name</th><th>Fahrten</th><th>km</th></tr></thead>
          <tbody>
          <?php foreach ($stats['top_paddler'] as $p): ?>
            <tr>
              <td><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></td>
              <td><?= (int)$p['fahrten'] ?></td>
              <td><?= number_format((float)$p['km'], 0, ',', '.') ?> km</td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$stats['top_paddler']): ?>
            <tr><td colspan="3" class="text-muted text-center py-3">Noch keine Daten.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
