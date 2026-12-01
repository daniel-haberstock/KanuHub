<?php
/**
 * Vereinsverwaltung – Beitragsordnung: Mitgliedsarten, versionierte Beitragsregeln, Gebühren, Einstellungen.
 * Änderungen werden nie überschrieben, sondern als neue Regel mit "gültig ab" + Beschluss angelegt.
 */
$pageTitle = 'Beitragsordnung';
require_once __DIR__ . '/_init.php';

$gebTypen = [
    'lager' => 'Bootslagerplatz (Staffel = 1./2./3. Platz)', 'spind' => 'Spind', 'arbeitsstunde' => 'Fehlende Arbeitsstunde',
    'mahnung' => 'Mahngebühr', 'familie_deckel' => 'Familienbeitrag (Deckel)', 'familie_aufnahme' => 'Aufnahmegebühr Familie',
];

if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    $pdo = db();
    if ($a === 'regel') {
        $pdo->prepare("INSERT INTO vv_beitragsregeln (art, beitrag, aufnahme, gueltig_ab, beschluss) VALUES (?,?,?,?,?)")
            ->execute([$_POST['art'], (float)str_replace(',', '.', $_POST['beitrag']), (float)str_replace(',', '.', $_POST['aufnahme']), $_POST['gueltig_ab'], trim($_POST['beschluss']) ?: null]);
        audit_log('vv_beitragsregel', 'vv_beitragsregeln', (int)$pdo->lastInsertId(), $_POST);
        vv_redirect('Neue Beitragsregel gespeichert.');
    }
    if ($a === 'gebuehr') {
        $pdo->prepare("INSERT INTO vv_gebuehren (typ, staffel, betrag, gueltig_ab, beschluss) VALUES (?,?,?,?,?)")
            ->execute([$_POST['typ'], max(1, (int)$_POST['staffel']), (float)str_replace(',', '.', $_POST['betrag']), $_POST['gueltig_ab'], trim($_POST['beschluss']) ?: null]);
        audit_log('vv_gebuehr', 'vv_gebuehren', (int)$pdo->lastInsertId(), $_POST);
        vv_redirect('Neue Gebühr gespeichert.');
    }
    if ($a === 'regel_loeschen') {
        $pdo->prepare("DELETE FROM vv_beitragsregeln WHERE id=?")->execute([(int)$_POST['id']]);
        vv_redirect('Regel gelöscht.');
    }
    if ($a === 'gebuehr_loeschen') {
        $pdo->prepare("DELETE FROM vv_gebuehren WHERE id=?")->execute([(int)$_POST['id']]);
        vv_redirect('Gebühr gelöscht.');
    }
    if ($a === 'arten') {
        $st = $pdo->prepare("UPDATE vv_mitgliedsarten SET name=?, beschreibung=?, ist_mitglied=?, nach_alter=?, stimmrecht=?, bootsnutzung=?, arbeitspflicht=?, sortierung=? WHERE schluessel=?");
        foreach ($_POST['art'] ?? [] as $k => $v) {
            $st->execute([trim($v['name']), trim($v['beschreibung']) ?: null, !empty($v['ist_mitglied']) ? 1 : 0, !empty($v['nach_alter']) ? 1 : 0,
                          $v['stimmrecht'], !empty($v['bootsnutzung']) ? 1 : 0, !empty($v['arbeitspflicht']) ? 1 : 0, (int)$v['sortierung'], $k]);
        }
        if (($neu = trim($_POST['neu_schluessel'] ?? '')) !== '') {
            $pdo->prepare("INSERT IGNORE INTO vv_mitgliedsarten (schluessel, name, sortierung) VALUES (?,?,80)")
                ->execute([preg_replace('/[^a-z0-9_]/', '', strtolower($neu)), trim($_POST['neu_name'] ?? $neu)]);
        }
        vv_redirect('Mitgliedsarten gespeichert.');
    }
    if ($a === 'einstellungen') {
        foreach (vv_einstellungen_def() as $k => $_) {
            if (isset($_POST[$k])) set_app_setting($k, trim((string)$_POST[$k]));
        }
        audit_log('vv_einstellungen', 'app_settings');
        vv_redirect('Einstellungen gespeichert.');
    }
}

$arten = vv_arten();
$regeln = db()->query("SELECT * FROM vv_beitragsregeln ORDER BY gueltig_ab DESC, art")->fetchAll();
$gebuehren = db()->query("SELECT * FROM vv_gebuehren ORDER BY typ, staffel, gueltig_ab DESC")->fetchAll();
$heute = date('Y-m-d');
$aktuell = [];
foreach ($arten as $k => $a) $aktuell[$k] = vv_regel($k, $heute);
?>
<ul class="nav nav-tabs mb-3" data-bs-toggle="tabs">
  <li class="nav-item"><a href="#t-beitrag" class="nav-link active" data-bs-toggle="tab">Beiträge</a></li>
  <li class="nav-item"><a href="#t-gebuehr" class="nav-link" data-bs-toggle="tab">Gebühren</a></li>
  <li class="nav-item"><a href="#t-arten" class="nav-link" data-bs-toggle="tab">Mitgliedsarten</a></li>
  <li class="nav-item"><a href="#t-einst" class="nav-link" data-bs-toggle="tab">Einstellungen & SEPA</a></li>
</ul>
<div class="tab-content">
<div class="tab-pane active show" id="t-beitrag">
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Aktuell gültig (<?= vv_d($heute) ?>)</h3></div>
    <table class="table card-table table-sm"><thead><tr><th>Mitgliedsart</th><th class="text-end">Beitrag/Jahr</th><th class="text-end">Aufnahmegebühr</th><th>gültig ab</th><th>Beschluss</th></tr></thead><tbody>
    <?php foreach ($arten as $k => $a): $r = $aktuell[$k]; ?>
      <tr><td><?= $h($a['name']) ?></td><td class="text-end"><?= vv_euro($r['beitrag']) ?></td><td class="text-end"><?= vv_euro($r['aufnahme']) ?></td><td><?= vv_d($r['gueltig_ab'] ?? null) ?></td><td class="text-muted"><?= $h($r['beschluss'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody></table>
  </div>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Beitragsänderung erfassen</h3></div><div class="card-body">
    <form method="post" class="row g-2 align-items-end">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="regel">
      <div class="col-md-3"><label class="form-label">Mitgliedsart</label><select name="art" class="form-select"><?php foreach ($arten as $k => $a): ?><option value="<?= $h($k) ?>"><?= $h($a['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2"><label class="form-label">Beitrag €</label><input name="beitrag" class="form-control" required></div>
      <div class="col-md-2"><label class="form-label">Aufnahme €</label><input name="aufnahme" class="form-control" value="0"></div>
      <div class="col-md-2"><label class="form-label">gültig ab</label><input type="date" name="gueltig_ab" class="form-control" value="<?= ((int)date('Y') + 1) ?>-01-01" required></div>
      <div class="col-md-3"><label class="form-label">Beschluss</label><input name="beschluss" class="form-control" placeholder="z. B. JHV 14.03.2027"></div>
      <div class="col-12"><button class="btn btn-primary">Regel hinzufügen</button><span class="form-hint ms-2">Ältere Jahre rechnen weiter mit der damals gültigen Regel.</span></div>
    </form>
  </div></div>
  <div class="card"><div class="card-header"><h3 class="card-title">Historie</h3></div>
    <table class="table card-table table-sm"><tbody>
    <?php foreach ($regeln as $r): ?>
      <tr><td><?= vv_d($r['gueltig_ab']) ?></td><td><?= $h($arten[$r['art']]['name'] ?? $r['art']) ?></td><td class="text-end"><?= vv_euro($r['beitrag']) ?></td><td class="text-end"><?= vv_euro($r['aufnahme']) ?></td><td class="text-muted"><?= $h($r['beschluss']) ?></td>
        <td class="text-end"><form method="post" onsubmit="return confirm('Regel löschen?')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="regel_loeschen"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn btn-sm btn-ghost-danger">×</button></form></td></tr>
    <?php endforeach; ?></tbody></table>
  </div>
</div>

<div class="tab-pane" id="t-gebuehr">
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Gebühren & Sonderregeln</h3></div>
    <table class="table card-table table-sm"><thead><tr><th>Typ</th><th>Staffel</th><th class="text-end">Betrag</th><th>gültig ab</th><th>Beschluss</th><th></th></tr></thead><tbody>
    <?php foreach ($gebuehren as $g): ?>
      <tr><td><?= $h($gebTypen[$g['typ']] ?? $g['typ']) ?></td><td><?= (int)$g['staffel'] ?></td><td class="text-end"><?= vv_euro($g['betrag']) ?></td><td><?= vv_d($g['gueltig_ab']) ?></td><td class="text-muted"><?= $h($g['beschluss']) ?></td>
        <td class="text-end"><form method="post" onsubmit="return confirm('Gebühr löschen?')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="gebuehr_loeschen"><input type="hidden" name="id" value="<?= (int)$g['id'] ?>"><button class="btn btn-sm btn-ghost-danger">×</button></form></td></tr>
    <?php endforeach; ?></tbody></table>
  </div>
  <div class="card"><div class="card-body">
    <form method="post" class="row g-2 align-items-end">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="gebuehr">
      <div class="col-md-4"><label class="form-label">Typ</label><select name="typ" class="form-select"><?php foreach ($gebTypen as $k => $l): ?><option value="<?= $k ?>"><?= $h($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-1"><label class="form-label">Staffel</label><input type="number" name="staffel" class="form-control" value="1" min="1"></div>
      <div class="col-md-2"><label class="form-label">Betrag €</label><input name="betrag" class="form-control" required></div>
      <div class="col-md-2"><label class="form-label">gültig ab</label><input type="date" name="gueltig_ab" class="form-control" value="<?= ((int)date('Y') + 1) ?>-01-01"></div>
      <div class="col-md-3"><label class="form-label">Beschluss</label><input name="beschluss" class="form-control"></div>
      <div class="col-12"><button class="btn btn-primary">Gebühr hinzufügen</button></div>
    </form>
  </div></div>
</div>

<div class="tab-pane" id="t-arten">
  <form method="post" class="card">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="arten">
    <div class="table-responsive"><table class="table card-table table-sm table-vcenter">
      <thead><tr><th>Schlüssel</th><th>Name</th><th>Beschreibung</th><th title="Zählt als Mitglied (Beitrag, Statistik)">Mitglied</th><th title="Kind/Jugend/Erwachsen automatisch aus Alter">nach Alter</th><th>Stimmrecht</th><th>Boote</th><th>Arbeitspflicht</th><th>Sort.</th></tr></thead><tbody>
      <?php foreach ($arten as $k => $a): $n = 'art[' . $h($k) . ']'; ?>
        <tr><td class="text-muted"><?= $h($k) ?></td>
          <td><input name="<?= $n ?>[name]" class="form-control form-control-sm" value="<?= $h($a['name']) ?>"></td>
          <td><input name="<?= $n ?>[beschreibung]" class="form-control form-control-sm" value="<?= $h($a['beschreibung']) ?>"></td>
          <td><input type="checkbox" class="form-check-input" name="<?= $n ?>[ist_mitglied]" <?= $a['ist_mitglied'] ? 'checked' : '' ?>></td>
          <td><input type="checkbox" class="form-check-input" name="<?= $n ?>[nach_alter]" <?= $a['nach_alter'] ? 'checked' : '' ?>></td>
          <td><select name="<?= $n ?>[stimmrecht]" class="form-select form-select-sm"><?php foreach (['ja'=>'ja','ab16'=>'ab 16','nein'=>'nein'] as $sk=>$sl): ?><option value="<?= $sk ?>" <?= $a['stimmrecht'] === $sk ? 'selected' : '' ?>><?= $sl ?></option><?php endforeach; ?></select></td>
          <td><input type="checkbox" class="form-check-input" name="<?= $n ?>[bootsnutzung]" <?= $a['bootsnutzung'] ? 'checked' : '' ?>></td>
          <td><input type="checkbox" class="form-check-input" name="<?= $n ?>[arbeitspflicht]" <?= $a['arbeitspflicht'] ? 'checked' : '' ?>></td>
          <td style="width:70px"><input name="<?= $n ?>[sortierung]" class="form-control form-control-sm" value="<?= (int)$a['sortierung'] ?>"></td></tr>
      <?php endforeach; ?>
      <tr><td><input name="neu_schluessel" class="form-control form-control-sm" placeholder="neuer_schluessel"></td><td colspan="8"><input name="neu_name" class="form-control form-control-sm" placeholder="Name der neuen Mitgliedsart"></td></tr>
      </tbody></table></div>
    <div class="card-footer"><button class="btn btn-primary">Speichern</button></div>
  </form>
</div>

<div class="tab-pane" id="t-einst">
  <form method="post" class="card">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="einstellungen">
    <div class="card-body"><div class="row g-3">
    <?php foreach (vv_einstellungen_def() as $k => [$label, $def, $hint]): ?>
      <div class="col-md-4"><label class="form-label"><?= $h($label) ?></label><input name="<?= $k ?>" class="form-control" value="<?= $h(vv_set($k)) ?>">
        <?php if ($hint): ?><div class="form-hint"><?= $h($hint) ?></div><?php endif; ?></div>
    <?php endforeach; ?>
    </div></div>
    <div class="card-footer"><button class="btn btn-primary">Speichern</button></div>
  </form>
</div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
