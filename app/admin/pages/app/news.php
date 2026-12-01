<?php
$pageTitle = 'News & Lesebestätigungen';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

// Toggle Lesebestätigung pro News
$savedMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_lesebestaetigung') {
    $id  = (int)($_POST['news_id'] ?? 0);
    $val = !empty($_POST['lesebestaetigung']) ? 1 : 0;
    if ($id > 0) {
        $pdo->prepare("UPDATE news SET lesebestaetigung = ? WHERE id = ?")->execute([$val, $id]);
        audit_log('news_lesebestaetigung_toggle', 'news', $id, ['neu' => (bool)$val]);
        $savedMsg = "Lesebestätigung für News #$id " . ($val ? 'aktiviert' : 'deaktiviert') . '.';
    }
}

$news = $pdo->query("
    SELECT n.id, n.titel, n.erstellt_am, n.lesebestaetigung,
           (SELECT COUNT(*) FROM news_lesebestaetigung WHERE news_id = n.id) AS bestaetigt,
           (SELECT COUNT(*) FROM bekannte_nutzer WHERE COALESCE(aktiv,1)=1) AS gesamt
    FROM news n WHERE COALESCE(n.veroeffentlicht,0) = 1
    ORDER BY n.erstellt_am DESC
")->fetchAll(PDO::FETCH_ASSOC);
?>
<?php if ($savedMsg): ?>
  <div class="alert alert-success"><?= htmlspecialchars($savedMsg) ?></div>
<?php endif; ?>
<div class="alert alert-info small">
  News kommen aus REDAXO (News-Addon). Hier kannst du pro News die <strong>Lesebestätigung</strong>
  aktivieren — Mitglieder müssen die News dann explizit als gelesen bestätigen, bevor sie den Inhalt sehen.
</div>
<div class="card">
  <div class="card-header">
    <h3 class="card-title">News-Übersicht</h3>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-vcenter card-table">
        <thead>
          <tr>
            <th>Titel</th><th>Datum</th><th>Lesebest.</th><th>Bestätigungen</th><th>Fortschritt</th><th>Aktionen</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($news as $n): ?>
          <?php
            $pct = $n['gesamt'] > 0 ? round($n['bestaetigt'] / $n['gesamt'] * 100) : 0;
          ?>
          <tr>
            <td><?= htmlspecialchars($n['titel']) ?></td>
            <td class="text-muted"><?= date('d.m.Y', strtotime($n['erstellt_am'])) ?></td>
            <td style="width:140px">
              <form method="post" style="margin:0;display:inline">
                <input type="hidden" name="action"  value="toggle_lesebestaetigung">
                <input type="hidden" name="news_id" value="<?= (int)$n['id'] ?>">
                <input type="hidden" name="lesebestaetigung" value="<?= $n['lesebestaetigung'] ? '0' : '1' ?>">
                <button type="submit" class="btn btn-sm <?= $n['lesebestaetigung'] ? 'btn-warning' : 'btn-outline-secondary' ?>">
                  <?= $n['lesebestaetigung'] ? '✓ Erforderlich' : '○ aktivieren' ?>
                </button>
              </form>
            </td>
            <td>
              <?php if ($n['lesebestaetigung']): ?>
                <span class="badge bg-blue"><?= $n['bestaetigt'] ?> / <?= $n['gesamt'] ?></span>
              <?php else: ?>
                <span class="text-muted">–</span>
              <?php endif; ?>
            </td>
            <td style="width:160px">
              <?php if ($n['lesebestaetigung']): ?>
                <div class="progress" style="height:6px">
                  <div class="progress-bar" style="width:<?= $pct ?>%;background:<?= CLUB_COLOR_PRIMARY ?>"></div>
                </div>
                <div class="mt-1 small text-muted"><?= $pct ?>%</div>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($n['lesebestaetigung'] && $n['bestaetigt'] > 0): ?>
                <button class="btn btn-sm" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff" onclick="showBestaetiger(<?= $n['id'] ?>, '<?= htmlspecialchars(addslashes($n['titel'])) ?>')">Details</button>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal -->
<div class="modal modal-blur fade" id="modal-bestaetiger" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="modal-titel">Lesebestätigungen</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" id="modal-body">
        <div class="text-muted">Lädt…</div>
      </div>
    </div>
  </div>
</div>

<script>
async function showBestaetiger(newsId, titel) {
  document.getElementById('modal-titel').textContent = 'Lesebestätigungen: ' + titel;
  document.getElementById('modal-body').innerHTML = '<div class="text-center"><div class="spinner-border text-primary"></div></div>';
  const modal = new bootstrap.Modal(document.getElementById('modal-bestaetiger'));
  modal.show();

  const res  = await fetch('../../api/admin/news_bestaetigungen.php?news_id=' + newsId);
  const data = await res.json();
  if (!data.length) {
    document.getElementById('modal-body').innerHTML = '<p class="text-muted">Noch keine Bestätigungen.</p>';
    return;
  }
  document.getElementById('modal-body').innerHTML = `
    <table class="table table-sm">
      <thead><tr><th>Name</th><th>Bestätigt am</th></tr></thead>
      <tbody>
        ${data.map(r => `<tr><td>${r.name ?? '–'}</td><td class="text-muted">${new Date(r.bestaetigt_am).toLocaleString('de-DE')}</td></tr>`).join('')}
      </tbody>
    </table>`;
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
