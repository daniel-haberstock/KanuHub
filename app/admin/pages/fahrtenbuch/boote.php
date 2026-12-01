<?php
$pageTitle = 'Fahrtenbuch – Boote';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/db.php';

$err = null;
$rows = [];
$filter = $_GET['filter'] ?? 'aktiv';

try {
    $fb = fb_db();
    $where = "1=1";
    if ($filter === 'aktiv')    $where = "(valid_until IS NULL OR valid_until >= CURDATE())";
    elseif ($filter === 'archiv') $where = "(valid_until IS NOT NULL AND valid_until < CURDATE())";

    // Boote + aktuelle Belegung (laufende Fahrten) + offene Schäden
    $rows = $fb->query("
        SELECT b.*,
               (SELECT COUNT(*) FROM trips t WHERE t.boat_id = b.id AND t.is_completed = 0) AS aktive_fahrten,
               (SELECT COUNT(*) FROM boat_damages d WHERE d.boat_id = b.id AND d.is_fixed = 0) AS offene_schaeden
        FROM boats b
        WHERE $where
        ORDER BY b.boat_type, b.boat_name
        LIMIT 500
    ")->fetchAll(PDO::FETCH_ASSOC);

    $countActive  = (int)$fb->query("SELECT COUNT(*) FROM boats WHERE valid_until IS NULL OR valid_until >= CURDATE()")->fetchColumn();
    $countArchiv  = (int)$fb->query("SELECT COUNT(*) FROM boats WHERE valid_until IS NOT NULL AND valid_until < CURDATE()")->fetchColumn();
    $countTotal   = (int)$fb->query("SELECT COUNT(*) FROM boats")->fetchColumn();
} catch (Throwable $e) {
    $err = $e->getMessage();
}
?>

<?php if ($err): ?><div class="alert alert-danger">DB-Fehler: <?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card mb-3">
  <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
    <span class="text-muted small">Status:</span>
    <?php foreach ([
        'aktiv'  => "Aktiv ($countActive)",
        'archiv' => "Archiv ($countArchiv)",
        'alle'   => "Alle ($countTotal)",
    ] as $k => $l): ?>
      <a href="?filter=<?= $k ?>" class="badge text-decoration-none <?= $filter === $k ? '' : 'bg-secondary' ?>"
         style="<?= $filter === $k ? 'background:' . CLUB_COLOR_PRIMARY . '!important' : '' ?>"><?= $l ?></a>
    <?php endforeach; ?>
    <a href="manage.php?table=boats&new=1" class="btn btn-sm btn-primary ms-auto" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">+ Neues Boot</a>
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title">Boote (<?= count($rows) ?>)</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead>
        <tr><th>Name</th><th>Typ</th><th>Plätze</th><th>Lagerort</th><th>Status</th><th>Aktionen</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $b):
        $isArchiv = !empty($b['valid_until']) && $b['valid_until'] < date('Y-m-d');
      ?>
        <tr<?= $isArchiv ? ' style="opacity:.55"' : '' ?>>
          <td>
            <div class="fw-bold"><?= htmlspecialchars($b['boat_name']) ?></div>
            <div class="text-muted small">ID: <?= (int)$b['id'] ?></div>
          </td>
          <td><span class="badge bg-secondary"><?= htmlspecialchars($b['boat_type']) ?></span></td>
          <td><?= (int)$b['seats'] ?></td>
          <td class="text-muted small"><?= htmlspecialchars($b['storage_location'] ?? '') ?></td>
          <td>
            <?php if ($b['aktive_fahrten'] > 0): ?>
              <span class="badge bg-warning">🚣 unterwegs</span>
            <?php else: ?>
              <span class="badge bg-success">verfügbar</span>
            <?php endif; ?>
            <?php if ($b['offene_schaeden'] > 0): ?>
              <span class="badge bg-danger"><?= (int)$b['offene_schaeden'] ?> Schaden</span>
            <?php endif; ?>
          </td>
          <td>
            <a href="manage.php?table=boats&edit=<?= (int)$b['id'] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
            <?php if ($b['boat_image']): ?>
              <a href="<?= htmlspecialchars(preg_match('#^https?://#i', $b['boat_image']) ? $b['boat_image'] : rtrim(FAHRTENBUCH_API_URL, '/') . '/' . ltrim($b['boat_image'], '/')) ?>"
                 target="_blank" class="btn btn-sm btn-outline-secondary">🖼</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="text-muted text-center py-3">Keine Boote im Filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
