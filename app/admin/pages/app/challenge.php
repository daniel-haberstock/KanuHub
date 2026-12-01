<?php
$pageTitle = 'Vereins-Challenge';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';
require_once __DIR__ . '/../../../api/lib/settings.php';

// Modul-Toggle: wenn Vereins-Challenge deaktiviert, freundlich darauf hinweisen
if (!app_setting_bool('module_challenge_aktiv', true)) {
    echo '<div class="alert alert-info">Das Vereins-Challenge-Modul ist deaktiviert. '
       . 'Aktiviere es unter <a href="settings.php">App-Module</a>, um Challenges anzulegen.</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$msg = null; $err = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a  = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($a === 'save') {
            $titel  = trim($_POST['titel'] ?? '');
            $besch  = trim($_POST['beschreibung'] ?? '') ?: null;
            $metric = in_array($_POST['metric'] ?? 'km', ['km','fahrten','teilnehmer']) ? $_POST['metric'] : 'km';
            $ziel   = (float)($_POST['ziel_wert'] ?? 0);
            $ss     = trim($_POST['saison_start'] ?? '');
            $se     = trim($_POST['saison_ende']  ?? '');
            $aktiv  = !empty($_POST['aktiv']) ? 1 : 0;
            $icon   = trim($_POST['icon'] ?? '') ?: null;
            if ($titel === '' || $ziel <= 0 || !$ss || !$se) {
                $err = 'Titel, Ziel, Start- und End-Datum sind Pflicht.';
            } elseif ($id > 0) {
                $pdo->prepare("UPDATE vereins_challenges
                               SET titel=?, beschreibung=?, metric=?, ziel_wert=?, saison_start=?, saison_ende=?, aktiv=?, icon=?
                               WHERE id = ?")
                    ->execute([$titel, $besch, $metric, $ziel, $ss, $se, $aktiv, $icon, $id]);
                audit_log('challenge_update', 'vereins_challenges', $id);
                $msg = "Challenge #$id gespeichert.";
            } else {
                $pdo->prepare("INSERT INTO vereins_challenges (titel, beschreibung, metric, ziel_wert, saison_start, saison_ende, aktiv, icon)
                               VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([$titel, $besch, $metric, $ziel, $ss, $se, $aktiv, $icon]);
                $nid = (int)$pdo->lastInsertId();
                audit_log('challenge_insert', 'vereins_challenges', $nid);
                $msg = "Neue Challenge #$nid angelegt.";
            }
        } elseif ($a === 'delete' && $id > 0) {
            $pdo->prepare("DELETE FROM vereins_challenges WHERE id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM vereins_challenges_meilensteine WHERE challenge_id = ?")->execute([$id]);
            audit_log('challenge_delete', 'vereins_challenges', $id);
            $msg = "Challenge #$id gelöscht.";
        }
    } catch (Throwable $e) {
        $err = $e->getMessage();
    }
}

$rows = $pdo->query("SELECT * FROM vereins_challenges ORDER BY aktiv DESC, saison_start DESC")->fetchAll(PDO::FETCH_ASSOC);
$edit = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = $edit > 0 ? array_values(array_filter($rows, fn($r) => (int)$r['id'] === $edit))[0] ?? null : null;
$showNew = isset($_GET['new']);
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="alert alert-info small">
  Setze ein gemeinsames Saison-Ziel. Alle App-User sehen den Fortschritt auf dem Home-Screen.
  Bei 25%/50%/75%/100% wird automatisch ein Push gesendet (1× pro Meilenstein).
</div>

<?php if ($editRow || $showNew): ?>
<div class="card mb-3">
  <div class="card-header">
    <h3 class="card-title"><?= $editRow ? 'Challenge bearbeiten' : 'Neue Challenge' ?></h3>
    <div class="card-actions"><a href="?" class="btn btn-sm btn-outline-secondary">Abbrechen</a></div>
  </div>
  <div class="card-body">
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>"><?php endif; ?>
      <div class="row g-3">
        <div class="col-md-9">
          <label class="form-label">Titel *</label>
          <input type="text" name="titel" class="form-control" required maxlength="120"
                 value="<?= htmlspecialchars($editRow['titel'] ?? '') ?>"
                 placeholder='z.B. "Saison 2026/27 — gemeinsam 30.000 km"'>
        </div>
        <div class="col-md-3">
          <label class="form-label">Icon</label>
          <input type="text" name="icon" class="form-control" maxlength="40"
                 value="<?= htmlspecialchars($editRow['icon'] ?? '🚣') ?>" placeholder="🚣">
        </div>
        <div class="col-12">
          <label class="form-label">Beschreibung</label>
          <textarea name="beschreibung" class="form-control" rows="2"><?= htmlspecialchars($editRow['beschreibung'] ?? '') ?></textarea>
        </div>
        <div class="col-md-3">
          <label class="form-label">Metrik *</label>
          <select name="metric" class="form-select" required>
            <?php foreach (['km' => 'Kilometer', 'fahrten' => 'Fahrten', 'teilnehmer' => 'Aktive Teilnehmer'] as $k => $l): ?>
              <option value="<?= $k ?>" <?= ($editRow['metric'] ?? 'km') === $k ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Ziel-Wert *</label>
          <input type="number" name="ziel_wert" class="form-control" step="0.01" required
                 value="<?= htmlspecialchars($editRow['ziel_wert'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Saison-Start *</label>
          <input type="date" name="saison_start" class="form-control" required
                 value="<?= htmlspecialchars($editRow['saison_start'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Saison-Ende *</label>
          <input type="date" name="saison_ende" class="form-control" required
                 value="<?= htmlspecialchars($editRow['saison_ende'] ?? '') ?>">
        </div>
        <div class="col-12">
          <div class="form-check form-switch">
            <input type="checkbox" name="aktiv" value="1" class="form-check-input" <?= !empty($editRow['aktiv']) || !$editRow ? 'checked' : '' ?>>
            <label class="form-check-label">Aktiv</label>
          </div>
        </div>
      </div>
      <div class="mt-3">
        <button type="submit" class="btn btn-primary" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>"><?= $editRow ? 'Speichern' : 'Anlegen' ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Challenges (<?= count($rows) ?>)</h3>
    <div class="card-actions"><a href="?new=1" class="btn btn-sm btn-primary" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">+ Neu</a></div>
  </div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Titel</th><th>Metrik</th><th>Ziel</th><th>Saison</th><th>Status</th><th>Aktionen</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['icon'] ?? '') ?> <strong><?= htmlspecialchars($r['titel']) ?></strong></td>
          <td><?= htmlspecialchars($r['metric']) ?></td>
          <td><?= number_format((float)$r['ziel_wert'], 0, ',', '.') ?></td>
          <td class="text-muted small"><?= date('d.m.Y', strtotime($r['saison_start'])) ?> – <?= date('d.m.Y', strtotime($r['saison_ende'])) ?></td>
          <td><?= $r['aktiv'] ? '<span class="badge bg-success">Aktiv</span>' : '<span class="badge bg-secondary">Inaktiv</span>' ?></td>
          <td>
            <a href="?edit=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Wirklich löschen?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
