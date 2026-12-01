<?php
$pageTitle = 'Paddelpartner';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

// Wieder einblenden (nur hier möglich — Mitglieder können sich nur selbst ausblenden)
$savedMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'einblenden') {
    $uid = (int)($_POST['user_id'] ?? 0);
    if ($uid > 0) {
        $pdo->prepare("UPDATE paddel_profile SET ausgeblendet = 0, ausgeblendet_am = NULL WHERE user_id = ?")->execute([$uid]);
        audit_log('paddelpartner_eingeblendet', 'paddel_profile', $uid);
        $savedMsg = 'Mitglied ist wieder unter „Paddelpartner finden“ sichtbar.';
    }
}

$tabelleFehlt = false;
$ausgeblendet = [];
$stats = ['profile' => 0, 'ausgeblendet' => 0];
try {
    $ausgeblendet = $pdo->query("
        SELECT pp.user_id, bn.name, pp.ausgeblendet_am
        FROM paddel_profile pp
        LEFT JOIN bekannte_nutzer bn ON bn.user_id = pp.user_id
        WHERE pp.ausgeblendet = 1
        ORDER BY pp.ausgeblendet_am DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    $stats['profile']      = (int)$pdo->query("SELECT COUNT(*) FROM paddel_profile WHERE ausgeblendet = 0")->fetchColumn();
    $stats['ausgeblendet'] = count($ausgeblendet);
} catch (Throwable $e) {
    $tabelleFehlt = true;
}
?>
<?php if ($savedMsg): ?>
  <div class="alert alert-success"><?= htmlspecialchars($savedMsg) ?></div>
<?php endif; ?>
<?php if ($tabelleFehlt): ?>
  <div class="alert alert-warning">Tabelle <code>paddel_profile</code> fehlt – bitte Migration <strong>047_paddel_profil.sql</strong> über den Loader ausführen.</div>
<?php else: ?>
<div class="alert alert-info small">
  „Paddelpartner finden“ zeigt alle aktiven Mitglieder mit Fahrten in der laufenden Saison (Opt-out).
  Ausgeschlossen sind Mitglieder mit verborgener Statistik und alle, die sich hier ausgeblendet haben.
  Wieder einblenden kann nur ein Admin.
</div>
<div class="row row-cards mb-3">
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
    <div class="subheader">Ausgefüllte Profile</div><div class="h2 mb-0"><?= $stats['profile'] ?></div>
  </div></div></div>
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body">
    <div class="subheader">Ausgeblendet</div><div class="h2 mb-0"><?= $stats['ausgeblendet'] ?></div>
  </div></div></div>
</div>
<div class="card">
  <div class="card-header"><h3 class="card-title">Ausgeblendete Mitglieder</h3></div>
  <div class="card-body p-0">
    <?php if (!$ausgeblendet): ?>
      <div class="p-3 text-muted">Niemand hat sich ausgeblendet.</div>
    <?php else: ?>
    <div class="table-responsive">
      <table class="table table-vcenter card-table">
        <thead><tr><th>Mitglied</th><th>Ausgeblendet am</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($ausgeblendet as $a): ?>
          <tr>
            <td><?= htmlspecialchars($a['name'] ?? ('#' . $a['user_id'])) ?></td>
            <td class="text-muted"><?= $a['ausgeblendet_am'] ? date('d.m.Y H:i', strtotime($a['ausgeblendet_am'])) : '–' ?></td>
            <td class="text-end">
              <form method="post" style="margin:0" onsubmit="return confirm('Mitglied wieder einblenden?')">
                <input type="hidden" name="action" value="einblenden">
                <input type="hidden" name="user_id" value="<?= (int)$a['user_id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-primary">Wieder einblenden</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>
<?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
