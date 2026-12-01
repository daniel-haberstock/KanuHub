<?php
$pageTitle = 'Audit-Log';
require_once __DIR__ . '/../../includes/header.php';

// Filter
$filterAktion = trim($_GET['aktion'] ?? '');
$filterUser   = trim($_GET['user'] ?? '');
$filterTage   = (int)($_GET['tage'] ?? 7);
if ($filterTage < 1)   $filterTage = 1;
if ($filterTage > 365) $filterTage = 365;

$where  = ['a.erstellt_am >= NOW() - INTERVAL ? DAY'];
$params = [$filterTage];
if ($filterAktion !== '') {
    $where[] = 'a.aktion LIKE ?';
    $params[] = $filterAktion . '%';
}
if ($filterUser !== '') {
    if (ctype_digit($filterUser)) {
        $where[] = 'a.actor_user_id = ?';
        $params[] = (int)$filterUser;
    } else {
        $where[] = 'a.actor_name LIKE ?';
        $params[] = '%' . $filterUser . '%';
    }
}

$tableExists = true;
try {
    $pdo->query('SELECT 1 FROM audit_log LIMIT 1');
} catch (Throwable $e) {
    $tableExists = false;
}

$rows = [];
$aktionen = [];
if ($tableExists) {
    $sql = "SELECT a.* FROM audit_log a
            WHERE " . implode(' AND ', $where) . "
            ORDER BY a.id DESC
            LIMIT 500";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $aktionen = $pdo->query("SELECT aktion, COUNT(*) c FROM audit_log
                             WHERE erstellt_am >= NOW() - INTERVAL 30 DAY
                             GROUP BY aktion ORDER BY c DESC")->fetchAll(PDO::FETCH_ASSOC);
}
?>

<?php if (!$tableExists): ?>
  <div class="alert alert-warning">
    Tabelle <code>audit_log</code> existiert noch nicht. Bitte Migration <code>021_audit_log.sql</code> via
    <a href="<?= $adminRoot ?>../../database/loader.php">Database-Loader</a> ausführen.
  </div>
<?php else: ?>

<form method="get" class="card mb-3">
  <div class="card-body row g-2 align-items-end">
    <div class="col-md-3">
      <label class="form-label">Aktion (Prefix)</label>
      <input type="text" name="aktion" class="form-control" value="<?= htmlspecialchars($filterAktion) ?>" placeholder="z.B. login, push">
    </div>
    <div class="col-md-3">
      <label class="form-label">User (ID oder Name)</label>
      <input type="text" name="user" class="form-control" value="<?= htmlspecialchars($filterUser) ?>" placeholder="ID oder Namensteil">
    </div>
    <div class="col-md-2">
      <label class="form-label">Letzte (Tage)</label>
      <input type="number" name="tage" class="form-control" value="<?= (int)$filterTage ?>" min="1" max="365">
    </div>
    <div class="col-md-2">
      <button type="submit" class="btn btn-primary w-100">Filtern</button>
    </div>
    <div class="col-md-2">
      <a href="?" class="btn btn-outline-secondary w-100">Reset</a>
    </div>
  </div>
</form>

<?php if ($aktionen): ?>
<div class="card mb-3">
  <div class="card-body">
    <div class="text-muted small mb-2">Letzte 30 Tage — Top-Aktionen:</div>
    <div class="d-flex gap-2 flex-wrap">
      <?php foreach ($aktionen as $a): ?>
        <a href="?aktion=<?= urlencode($a['aktion']) ?>&tage=<?= $filterTage ?>"
           class="badge bg-<?= str_starts_with($a['aktion'], 'login_fail') || str_starts_with($a['aktion'], 'login_blocked') ? 'danger' : (str_starts_with($a['aktion'], 'push') ? 'info' : 'secondary') ?> text-decoration-none">
          <?= htmlspecialchars($a['aktion']) ?> <span class="opacity-75">(<?= (int)$a['c'] ?>)</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="table-responsive">
    <table class="table table-vcenter table-sm">
      <thead>
        <tr>
          <th style="width:140px">Zeit</th>
          <th>Aktion</th>
          <th>Akteur</th>
          <th>Ziel</th>
          <th>Details</th>
          <th>IP</th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="text-muted">Keine Einträge im gewählten Zeitraum.</td></tr>
      <?php else: foreach ($rows as $r): ?>
        <tr>
          <td class="text-muted small"><?= htmlspecialchars($r['erstellt_am']) ?></td>
          <td>
            <span class="badge bg-<?= str_starts_with($r['aktion'], 'login_fail') || str_starts_with($r['aktion'], 'login_blocked') || str_contains($r['aktion'], 'sperren') ? 'danger' : (str_starts_with($r['aktion'], 'push') ? 'info' : 'secondary') ?>">
              <?= htmlspecialchars($r['aktion']) ?>
            </span>
          </td>
          <td>
            <?php if ($r['actor_name']): ?>
              <?= htmlspecialchars($r['actor_name']) ?>
              <span class="text-muted small">#<?= (int)$r['actor_user_id'] ?></span>
            <?php elseif ((int)$r['actor_user_id'] === 0): ?>
              <span class="text-muted">System</span>
            <?php else: ?>
              <span class="text-muted">#<?= (int)$r['actor_user_id'] ?></span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['zielobjekt']): ?>
              <code><?= htmlspecialchars($r['zielobjekt']) ?></code>
              <?php if ($r['ziel_id']): ?> <span class="text-muted small">#<?= htmlspecialchars($r['ziel_id']) ?></span><?php endif; ?>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($r['details']): ?>
              <details>
                <summary class="text-muted small" style="cursor:pointer">JSON</summary>
                <pre class="small mb-0" style="white-space:pre-wrap;word-break:break-all"><?= htmlspecialchars($r['details']) ?></pre>
              </details>
            <?php endif; ?>
          </td>
          <td class="text-muted small font-monospace"><?= htmlspecialchars($r['actor_ip'] ?? '') ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
  <?php if (count($rows) >= 500): ?>
  <div class="card-footer text-muted small">Anzeige auf 500 neueste Einträge limitiert. Filter verwenden, um ältere zu sehen.</div>
  <?php endif; ?>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
