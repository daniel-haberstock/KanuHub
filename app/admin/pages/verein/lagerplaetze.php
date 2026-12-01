<?php
/**
 * Vereinsverwaltung – Bootslagerplätze & Spinde: Bestand, Belegung (über Privatboot oder Mieter), Warteliste.
 * Gebühr ergibt sich automatisch im Beitragslauf (Staffel 1./2./3. Platz pro Person).
 */
$pageTitle = 'Lagerplätze & Spinde';
require_once __DIR__ . '/_init.php';

$alle = vv_mitglieder(false);
$boote = [];
foreach (fb_db()->query("SELECT id, boat_name, boat_type, owner_member_id FROM boats WHERE owner_member_id IS NOT NULL AND (valid_until IS NULL OR valid_until >= CURDATE()) ORDER BY boat_name") as $b) $boote[(int)$b['id']] = $b;

if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    $pdo = db();
    $id = (int)($_POST['id'] ?? 0);
    if ($a === 'neu') {
        $anz = max(1, min(100, (int)($_POST['anzahl'] ?? 1)));
        $start = (int)($_POST['start'] ?? 1);
        $st = $pdo->prepare("INSERT INTO vv_lagerplaetze (typ, bezeichnung, bereich) VALUES (?,?,?)");
        $bereich = trim($_POST['bereich'] ?? '');
        for ($i = 0; $i < $anz; $i++) {
            $bez = $anz > 1 ? trim(($bereich ? "$bereich, " : '') . 'Platz ' . ($start + $i)) : trim($_POST['bezeichnung'] ?? '');
            if ($bez === '') continue;
            $st->execute([$_POST['typ'] ?? 'boot', $bez, $bereich ?: null]);
        }
        vv_redirect("$anz Platz/Plätze angelegt.");
    }
    if ($a === 'belegen' && $id) {
        $boat = (int)($_POST['boat_id'] ?? 0) ?: null;
        $mid = (int)($_POST['member_id'] ?? 0) ?: null;
        if ($boat) $mid = null; // Mieter ergibt sich aus Bootseigentümer
        $pdo->prepare("UPDATE vv_lagerplaetze SET boat_id=?, member_id=?, seit=IF(? IS NULL AND ? IS NULL, NULL, COALESCE(seit, CURDATE())), notiz=? WHERE id=?")
            ->execute([$boat, $mid, $boat, $mid, trim($_POST['notiz'] ?? '') ?: null, $id]);
        if ($boat) {
            $bez = $pdo->prepare("SELECT bezeichnung FROM vv_lagerplaetze WHERE id=?"); $bez->execute([$id]);
            fb_db()->prepare("UPDATE boats SET storage_location=? WHERE id=?")->execute([$bez->fetchColumn(), $boat]);
        }
        audit_log('vv_lagerplatz', 'vv_lagerplaetze', $id, ['boat' => $boat, 'member' => $mid]);
        vv_redirect('Belegung gespeichert.');
    }
    if ($a === 'loeschen' && $id) {
        $pdo->prepare("DELETE FROM vv_lagerplaetze WHERE id=?")->execute([$id]);
        vv_redirect('Platz gelöscht.');
    }
    if ($a === 'warteliste') {
        $pdo->prepare("INSERT INTO vv_warteliste (typ, member_id, eingetragen, notiz) VALUES (?,?,CURDATE(),?)")
            ->execute([$_POST['typ'] ?? 'boot', (int)$_POST['member_id'], trim($_POST['notiz'] ?? '') ?: null]);
        vv_redirect('Auf die Warteliste gesetzt.');
    }
    if ($a === 'warteliste_weg') {
        $pdo->prepare("DELETE FROM vv_warteliste WHERE id=?")->execute([$id]);
        vv_redirect('Von der Warteliste entfernt.');
    }
}

$plaetze = db()->query("SELECT * FROM vv_lagerplaetze ORDER BY typ, bereich, LENGTH(bezeichnung), bezeichnung")->fetchAll();
$warte = db()->query("SELECT * FROM vv_warteliste ORDER BY typ, eingetragen")->fetchAll();
$belegtBoote = array_filter(array_column($plaetze, 'boat_id'));
$ohnePlatz = array_filter($boote, fn($b) => !in_array($b['id'], $belegtBoote));
$jahr = (int)date('Y');
$frei = ['boot' => 0, 'spind' => 0]; $gesamt = ['boot' => 0, 'spind' => 0];
foreach ($plaetze as $p) { $gesamt[$p['typ']]++; if (!$p['boat_id'] && !$p['member_id']) $frei[$p['typ']]++; }
$fTyp = $_GET['typ'] ?? 'boot';
$fBer = $_GET['bereich'] ?? '';
$bereiche = array_unique(array_filter(array_column($plaetze, 'bereich')));
sort($bereiche);
$mitgliedOpt = fn($sel) => implode('', array_map(fn($m) => '<option value="' . (int)$m['member_id'] . '"' . ((int)$sel === (int)$m['member_id'] ? ' selected' : '') . '>' . $h($m['last_name'] . ', ' . $m['first_name']) . '</option>', $alle));
?>
<div class="row row-cards mb-3">
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Bootsplätze</div><div class="h2 mb-0"><?= $gesamt['boot'] - $frei['boot'] ?> / <?= $gesamt['boot'] ?> belegt</div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Spinde</div><div class="h2 mb-0"><?= $gesamt['spind'] - $frei['spind'] ?> / <?= $gesamt['spind'] ?> belegt</div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Privatboote ohne Platz</div><div class="h2 mb-0 <?= $ohnePlatz ? 'text-warning' : '' ?>"><?= count($ohnePlatz) ?></div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Warteliste</div><div class="h2 mb-0"><?= count($warte) ?></div></div></div></div>
</div>

<div class="row row-cards">
<div class="col-lg-8">
  <div class="card">
    <div class="card-header">
      <ul class="nav nav-pills card-header-pills">
        <li class="nav-item"><a class="nav-link <?= $fTyp === 'boot' ? 'active' : '' ?>" href="?typ=boot">Bootsplätze</a></li>
        <li class="nav-item"><a class="nav-link <?= $fTyp === 'spind' ? 'active' : '' ?>" href="?typ=spind">Spinde</a></li>
      </ul>
      <div class="card-actions"><form><input type="hidden" name="typ" value="<?= $h($fTyp) ?>"><select name="bereich" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">alle Bereiche</option><?php foreach ($bereiche as $b): ?><option <?= $fBer === $b ? 'selected' : '' ?>><?= $h($b) ?></option><?php endforeach; ?></select></form></div>
    </div>
    <div class="table-responsive"><table class="table card-table table-sm table-vcenter">
      <thead><tr><th>Platz</th><th><?= $fTyp === 'boot' ? 'Boot' : 'Mieter' ?></th><th>Mitglied</th><th>seit</th><th></th></tr></thead><tbody>
      <?php foreach ($plaetze as $p): if ($p['typ'] !== $fTyp || ($fBer && $p['bereich'] !== $fBer)) continue;
          $owner = $p['boat_id'] && isset($boote[(int)$p['boat_id']]) ? (int)$boote[(int)$p['boat_id']]['owner_member_id'] : (int)$p['member_id']; ?>
        <tr>
          <td><strong><?= $h($p['bezeichnung']) ?></strong></td>
          <td colspan="2">
            <form method="post" class="d-flex gap-1">
              <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="belegen"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
              <?php if ($fTyp === 'boot'): ?>
                <select name="boat_id" class="form-select form-select-sm"><option value="">– frei –</option>
                  <?php foreach ($boote as $b): ?><option value="<?= (int)$b['id'] ?>" <?= (int)$p['boat_id'] === (int)$b['id'] ? 'selected' : '' ?>><?= $h($b['boat_name'] . ' – ' . ($alle[(int)$b['owner_member_id']]['name'] ?? '?')) ?></option><?php endforeach; ?>
                </select>
              <?php else: ?>
                <select name="member_id" class="form-select form-select-sm"><option value="">– frei –</option><?= $mitgliedOpt($p['member_id']) ?></select>
              <?php endif; ?>
              <button class="btn btn-sm">✓</button>
            </form>
          </td>
          <td class="text-muted"><?= vv_d($p['seit']) ?></td>
          <td class="text-end"><form method="post" onsubmit="return confirm('Platz löschen?')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-ghost-danger">×</button></form></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </div>
</div>
<div class="col-lg-4">
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Plätze anlegen</h3></div><div class="card-body">
    <form method="post" class="row g-2">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="neu">
      <div class="col-6"><select name="typ" class="form-select"><option value="boot">Bootsplatz</option><option value="spind">Spind</option></select></div>
      <div class="col-6"><input name="bereich" class="form-control" placeholder="Bereich, z. B. Halle A"></div>
      <div class="col-12"><input name="bezeichnung" class="form-control" placeholder="Bezeichnung (bei Einzelplatz)"></div>
      <div class="col-6"><label class="form-label">Anzahl</label><input type="number" name="anzahl" class="form-control" value="1" min="1"></div>
      <div class="col-6"><label class="form-label">ab Nummer</label><input type="number" name="start" class="form-control" value="1"></div>
      <div class="col-12"><button class="btn btn-primary w-100">Anlegen</button></div>
    </form>
  </div></div>

  <?php if ($ohnePlatz): ?>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Privatboote ohne Lagerplatz</h3></div><div class="list-group list-group-flush">
    <?php foreach ($ohnePlatz as $b): ?><div class="list-group-item small"><?= $h($b['boat_name']) ?> <span class="text-muted">– <?= $h($alle[(int)$b['owner_member_id']]['name'] ?? 'ausgetreten?') ?></span></div><?php endforeach; ?>
  </div></div>
  <?php endif; ?>

  <div class="card"><div class="card-header"><h3 class="card-title">Warteliste</h3></div>
    <div class="list-group list-group-flush">
      <?php foreach ($warte as $w): ?>
        <div class="list-group-item d-flex justify-content-between"><span><?= $w['typ'] === 'spind' ? 'Spind' : 'Boot' ?>: <?= $h($alle[(int)$w['member_id']]['name'] ?? '?') ?> <span class="text-muted small">seit <?= vv_d($w['eingetragen']) ?></span></span>
          <form method="post"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="warteliste_weg"><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button class="btn btn-sm btn-ghost-danger">×</button></form></div>
      <?php endforeach; ?>
    </div>
    <div class="card-body">
      <form method="post" class="row g-2"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="warteliste">
        <div class="col-4"><select name="typ" class="form-select"><option value="boot">Boot</option><option value="spind">Spind</option></select></div>
        <div class="col-8"><select name="member_id" class="form-select"><?= $mitgliedOpt(0) ?></select></div>
        <div class="col-12"><button class="btn w-100">Eintragen</button></div>
      </form>
    </div>
  </div>
</div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
