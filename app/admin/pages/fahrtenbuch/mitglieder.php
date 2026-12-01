<?php
$pageTitle = 'Fahrtenbuch – Mitglieder';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/db.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

$msg = null; $err = null;
$rows = [];
$countActive = $countInactive = $countTotal = 0;
$editRow = null;
$showNew = isset($_GET['new']);
$filter = $_GET['filter'] ?? 'aktiv';

try {
    $fb = fb_db();

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $a  = $_POST['action'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        if ($a === 'delete' && $id > 0) {
            $fb->prepare("DELETE FROM members WHERE id = ?")->execute([$id]);
            audit_log('fb_member_delete', 'members', $id);
            $msg = "Mitglied #$id gelöscht.";
        } elseif ($a === 'invalidate' && $id > 0) {
            $fb->prepare("UPDATE members SET valid_until = CURDATE() WHERE id = ?")->execute([$id]);
            audit_log('fb_member_invalidate', 'members', $id);
            $msg = "Mitglied #$id zum heutigen Datum auf inaktiv gesetzt.";
        } elseif ($a === 'save') {
            $first  = trim($_POST['first_name'] ?? '');
            $last   = trim($_POST['last_name']  ?? '');
            $sal    = $_POST['salutation'] ?? 'Herr';
            $status = $_POST['status']     ?? 'Aktiv';
            $mnr    = trim($_POST['membership_no'] ?? '') ?: null;
            $email  = trim($_POST['email'] ?? '')         ?: null;
            $vu     = trim($_POST['valid_until'] ?? '')   ?: null;
            if ($first === '' || $last === '') {
                $err = 'Vor- und Nachname sind Pflicht.';
            } elseif ($id > 0) {
                $fb->prepare("UPDATE members SET first_name=?, last_name=?, salutation=?, status=?, membership_no=?, email=?, valid_until=? WHERE id = ?")
                   ->execute([$first, $last, $sal, $status, $mnr, $email, $vu, $id]);
                audit_log('fb_member_update', 'members', $id);
                $msg = "Mitglied #$id gespeichert.";
            } else {
                $fb->prepare("INSERT INTO members (first_name, last_name, salutation, status, membership_no, email, valid_until) VALUES (?,?,?,?,?,?,?)")
                   ->execute([$first, $last, $sal, $status, $mnr, $email, $vu]);
                $newId = (int)$fb->lastInsertId();
                audit_log('fb_member_insert', 'members', $newId);
                $msg = "Neues Mitglied #$newId angelegt.";
            }
        }
    }

    // Edit-Mode
    $editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
    if ($editId > 0) {
        $s = $fb->prepare("SELECT * FROM members WHERE id = ?");
        $s->execute([$editId]);
        $editRow = $s->fetch(PDO::FETCH_ASSOC);
    }

    // Filter
    $where  = "1=1";
    if ($filter === 'aktiv')   $where = "(valid_until IS NULL OR valid_until >= CURDATE())";
    elseif ($filter === 'inaktiv') $where = "(valid_until IS NOT NULL AND valid_until < CURDATE())";
    $rows = $fb->query("SELECT * FROM members WHERE $where ORDER BY last_name ASC, first_name ASC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);

    $countActive = (int)$fb->query("SELECT COUNT(*) FROM members WHERE valid_until IS NULL OR valid_until >= CURDATE()")->fetchColumn();
    $countInactive = (int)$fb->query("SELECT COUNT(*) FROM members WHERE valid_until IS NOT NULL AND valid_until < CURDATE()")->fetchColumn();
    $countTotal = (int)$fb->query("SELECT COUNT(*) FROM members")->fetchColumn();
} catch (Throwable $e) {
    $err = 'DB-Fehler: ' . $e->getMessage();
}
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="card mb-3">
  <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
    <span class="text-muted small">Status:</span>
    <?php foreach ([
        'aktiv'   => "Aktiv ($countActive)",
        'inaktiv' => "Inaktiv ($countInactive)",
        'alle'    => "Alle ($countTotal)",
    ] as $k => $l): ?>
      <a href="?filter=<?= $k ?>" class="badge text-decoration-none <?= $filter === $k ? '' : 'bg-secondary' ?>"
         style="<?= $filter === $k ? 'background:' . CLUB_COLOR_PRIMARY . '!important' : '' ?>"><?= $l ?></a>
    <?php endforeach; ?>
    <a href="?new=1" class="btn btn-sm btn-primary ms-auto" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">+ Neues Mitglied</a>
  </div>
</div>

<?php if ($editRow || $showNew): ?>
<div class="card mb-3">
  <div class="card-header">
    <h3 class="card-title"><?= $editRow ? 'Mitglied bearbeiten (#' . (int)$editRow['id'] . ')' : 'Neues Mitglied' ?></h3>
    <div class="card-actions">
      <a href="?" class="btn btn-sm btn-outline-secondary">Abbrechen</a>
    </div>
  </div>
  <div class="card-body">
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($editRow): ?>
        <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>">
      <?php endif; ?>
      <div class="row g-3">
        <div class="col-md-2">
          <label class="form-label">Anrede</label>
          <select name="salutation" class="form-select">
            <?php foreach (['Herr','Frau','Divers'] as $s): ?>
              <option <?= ($editRow['salutation'] ?? '') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-5">
          <label class="form-label">Vorname *</label>
          <input type="text" name="first_name" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editRow['first_name'] ?? '') ?>">
        </div>
        <div class="col-md-5">
          <label class="form-label">Nachname *</label>
          <input type="text" name="last_name" class="form-control" required maxlength="100" value="<?= htmlspecialchars($editRow['last_name'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Mitgl-Nr.</label>
          <input type="text" name="membership_no" class="form-control" maxlength="50" value="<?= htmlspecialchars($editRow['membership_no'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <?php foreach (['Aktiv','Jugendmitglied','Gastmitglied','Passiv','Ehrenmitglied'] as $s): ?>
              <option <?= ($editRow['status'] ?? 'Aktiv') === $s ? 'selected' : '' ?>><?= $s ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">E-Mail</label>
          <input type="email" name="email" class="form-control" maxlength="255" value="<?= htmlspecialchars($editRow['email'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Gültig bis</label>
          <input type="date" name="valid_until" class="form-control" value="<?= htmlspecialchars($editRow['valid_until'] ?? '') ?>">
          <div class="form-text small">Leer = unbegrenzt</div>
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
  <div class="card-header"><h3 class="card-title">Mitglieder (<?= count($rows) ?>)</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead>
        <tr>
          <th>Name</th><th>Mitgl-Nr.</th><th>Status</th><th>E-Mail</th><th>Gültig bis</th><th>Aktionen</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $m):
        $isInactive = !empty($m['valid_until']) && $m['valid_until'] < date('Y-m-d');
      ?>
        <tr<?= $isInactive ? ' style="opacity:.6"' : '' ?>>
          <td>
            <div class="fw-bold"><?= htmlspecialchars(($m['salutation'] ? $m['salutation'].' ' : '') . $m['first_name'] . ' ' . $m['last_name']) ?></div>
            <div class="text-muted small">ID: <?= (int)$m['id'] ?></div>
          </td>
          <td><code><?= htmlspecialchars($m['membership_no'] ?? '–') ?></code></td>
          <td><span class="badge bg-secondary"><?= htmlspecialchars($m['status']) ?></span></td>
          <td class="text-muted small"><?= htmlspecialchars($m['email'] ?? '') ?></td>
          <td class="text-muted small"><?= $m['valid_until'] ? date('d.m.Y', strtotime($m['valid_until'])) : '–' ?></td>
          <td>
            <a href="?edit=<?= (int)$m['id'] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
            <?php if (!$isInactive): ?>
              <form method="post" style="display:inline" onsubmit="return confirm('Mitglied auf heute auf inaktiv setzen? (kein Löschen)')">
                <input type="hidden" name="action" value="invalidate">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <button type="submit" class="btn btn-sm btn-outline-warning" title="Auf inaktiv setzen">Deaktivieren</button>
              </form>
            <?php endif; ?>
            <form method="post" style="display:inline" onsubmit="return confirm('WIRKLICH löschen? (Fahrten/Anmeldungen bleiben verwaist!)')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="text-muted text-center py-3">Keine Mitglieder im Filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
