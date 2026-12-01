<?php
$pageTitle = 'Fahrtenbuch – Fahrten';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/db.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

$err = null;
$rows = [];
$filter = $_GET['filter'] ?? 'aktiv';
$msg = null;

try {
    $fb = fb_db();

    // Aktionen
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a  = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($a === 'complete' && $id > 0) {
            $fb->prepare("UPDATE trips SET is_completed = 1,
                            end_date = COALESCE(end_date, CURDATE()),
                            end_time = COALESCE(end_time, CURTIME())
                          WHERE id = ?")->execute([$id]);
            audit_log('fb_trip_complete', 'trips', $id);
            $msg = "Fahrt #$id abgeschlossen.";
        } elseif ($a === 'delete' && $id > 0) {
            $fb->prepare("DELETE FROM trips WHERE id = ?")->execute([$id]);
            audit_log('fb_trip_delete', 'trips', $id);
            $msg = "Fahrt #$id gelöscht.";
        }
    }

    // Filter
    $where = "1=1";
    if ($filter === 'aktiv')      $where = "t.is_completed = 0";
    elseif ($filter === 'fertig') $where = "t.is_completed = 1";
    elseif ($filter === 'overdue') $where = "t.is_overdue = 1 AND t.is_completed = 0";
    elseif ($filter === 'backlog') $where = "t.is_backlog = 1";

    $rows = $fb->query("
        SELECT t.id, t.start_date, t.start_time, t.end_date, t.end_time, t.distance, t.session_type,
               t.is_completed, t.is_overdue, t.is_backlog, t.comments,
               COALESCE(b.boat_name, t.boat_name) AS boat,
               COALESCE(t.route_custom, CONCAT(r.start_point,' → ',r.end_point)) AS strecke,
               (SELECT GROUP_CONCAT(CONCAT(m.first_name,' ',SUBSTRING(m.last_name,1,1),'.') SEPARATOR ', ')
                FROM trip_crew tc JOIN members m ON m.id = tc.member_id
                WHERE tc.trip_id = t.id) AS crew
        FROM trips t
        LEFT JOIN boats b ON b.id = t.boat_id
        LEFT JOIN routes r ON r.id = t.route_id
        WHERE $where
        ORDER BY t.start_date DESC, t.start_time DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC);

    $countActive   = (int)$fb->query("SELECT COUNT(*) FROM trips WHERE is_completed = 0")->fetchColumn();
    $countFertig   = (int)$fb->query("SELECT COUNT(*) FROM trips WHERE is_completed = 1")->fetchColumn();
    $countOverdue  = (int)$fb->query("SELECT COUNT(*) FROM trips WHERE is_overdue = 1 AND is_completed = 0")->fetchColumn();
} catch (Throwable $e) {
    $err = $e->getMessage();
}
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger">DB-Fehler: <?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card mb-3">
  <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
    <span class="text-muted small">Filter:</span>
    <?php foreach ([
        'aktiv'   => "Aktiv ($countActive)",
        'overdue' => "Überfällig ($countOverdue)",
        'fertig'  => "Abgeschlossen ($countFertig)",
        'backlog' => "Nachträge",
        'alle'    => "Alle",
    ] as $k => $l): ?>
      <a href="?filter=<?= $k ?>" class="badge text-decoration-none <?= $filter === $k ? '' : 'bg-secondary' ?>"
         style="<?= $filter === $k ? 'background:' . CLUB_COLOR_PRIMARY . '!important' : ($k === 'overdue' && $countOverdue > 0 ? 'background:#b71c1c!important' : '') ?>">
        <?= $l ?>
      </a>
    <?php endforeach; ?>
    <a href="<?= FAHRTENBUCH_API_URL ?>/admin/trips.php" target="_blank" class="btn btn-sm btn-outline-secondary ms-auto">Komplex-Edit im Fahrtenbuch ↗</a>
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title">Fahrten (<?= count($rows) ?>)</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead>
        <tr><th>Start</th><th>Ende</th><th>Boot</th><th>Strecke</th><th>Crew</th><th>km</th><th>Status</th><th>Aktionen</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $t): ?>
        <tr<?= !empty($t['is_overdue']) && empty($t['is_completed']) ? ' style="background:#fff5f5"' : '' ?>>
          <td class="text-muted small">
            <?= date('d.m.Y', strtotime($t['start_date'])) ?><br>
            <?= $t['start_time'] ? substr($t['start_time'],0,5) : '' ?>
          </td>
          <td class="text-muted small">
            <?= $t['end_date'] ? date('d.m.Y', strtotime($t['end_date'])) : '–' ?><br>
            <?= $t['end_time'] ? substr($t['end_time'],0,5) : '' ?>
          </td>
          <td><?= htmlspecialchars($t['boat'] ?? '–') ?></td>
          <td class="text-muted small" style="max-width:180px">
            <?= htmlspecialchars($t['strecke'] ?? '–') ?>
          </td>
          <td class="text-muted small" style="max-width:200px">
            <?= htmlspecialchars($t['crew'] ?? '–') ?>
          </td>
          <td><?= $t['distance'] ? number_format((float)$t['distance'], 1, ',', '.') : '–' ?></td>
          <td>
            <?php if (!empty($t['is_completed'])): ?>
              <span class="badge bg-success">✓ abgeschlossen</span>
            <?php elseif (!empty($t['is_overdue'])): ?>
              <span class="badge bg-danger">⚠ überfällig</span>
            <?php else: ?>
              <span class="badge bg-warning">🚣 läuft</span>
            <?php endif; ?>
            <?php if (!empty($t['is_backlog'])): ?>
              <br><span class="badge bg-secondary mt-1">Nachtrag</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if (empty($t['is_completed'])): ?>
              <form method="post" style="display:inline" onsubmit="return confirm('Fahrt jetzt abschließen?')">
                <input type="hidden" name="action" value="complete">
                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-success" title="Jetzt abschließen">✓</button>
              </form>
            <?php endif; ?>
            <a href="<?= FAHRTENBUCH_API_URL ?>/admin/trips.php?edit=<?= (int)$t['id'] ?>"
               target="_blank" class="btn btn-sm btn-outline-primary" title="Im FB bearbeiten">✏️↗</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Fahrt WIRKLICH löschen?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="8" class="text-muted text-center py-3">Keine Fahrten im Filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
