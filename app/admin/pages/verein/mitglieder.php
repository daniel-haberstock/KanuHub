<?php
/**
 * Vereinsverwaltung – Mitglieder: Liste mit Filtern, Stammdatenblatt, Neuaufnahme, Kündigung, CSV-Export.
 */
require_once __DIR__ . '/../../../api/lib/verein.php';
require_once __DIR__ . '/../../../api/lib/auth.php';

if (($_GET['export'] ?? '') === 'csv') {
    require_once __DIR__ . '/_init_export.php';
    $arten = vv_arten();
    $jahr = (int)date('Y');
    $z = [];
    foreach (vv_mitglieder() as $m) {
        [$art] = vv_effektive_art($m, $jahr, $arten);
        $z[] = [$m['membership_no'], $m['last_name'], $m['first_name'], $m['salutation'], $arten[$art]['name'] ?? $art, vv_d($m['geburtsdatum'] ?? null),
                $m['strasse'] ?? '', $m['plz'] ?? '', $m['ort'] ?? '', $m['email'], $m['telefon'] ?? '', vv_d($m['eintritt'] ?? null), vv_d($m['austritt'] ?? null),
                $m['zahlungsart'] ?? '', $m['iban'] ?? '', $m['mandatsreferenz'] ?? '', $m['befreiung_grund'] ?? ''];
    }
    vv_csv_senden('mitglieder-' . date('Y-m-d') . '.csv',
        ['Mitgliedsnr', 'Nachname', 'Vorname', 'Anrede', 'Mitgliedsart', 'Geburtsdatum', 'Straße', 'PLZ', 'Ort', 'E-Mail', 'Telefon', 'Eintritt', 'Austritt', 'Zahlungsart', 'IBAN', 'Mandatsreferenz', 'Beitragsbefreiung'], $z);
}

$pageTitle = 'Mitglieder (Verein)';
require_once __DIR__ . '/_init.php';

$arten = vv_arten();
$familien = db()->query("SELECT id, name FROM vv_familien ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
$jahr = (int)date('Y');
$id = (int)($_GET['id'] ?? 0);

/* ───── Aktionen ───── */
if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    $fb = fb_db();
    try {
        if ($a === 'neu') {
            $vn = trim($_POST['first_name'] ?? ''); $nn = trim($_POST['last_name'] ?? '');
            if ($vn === '' || $nn === '') throw new RuntimeException('Vor- und Nachname sind Pflicht.');
            $art = $_POST['art'] ?? 'erwachsen';
            $nr = trim($_POST['membership_no'] ?? '');
            if ($nr === '') $nr = (string)((int)$fb->query("SELECT COALESCE(MAX(CAST(membership_no AS UNSIGNED)),1000) FROM members")->fetchColumn() + 1);
            $fb->prepare("INSERT INTO members (first_name, last_name, salutation, status, membership_no, email) VALUES (?,?,?,?,?,?)")
               ->execute([$vn, $nn, $_POST['salutation'] ?? 'Herr', vv_art_zu_status($art), $nr, trim($_POST['email'] ?? '') ?: null]);
            $neuId = (int)$fb->lastInsertId();
            vv_sync();
            $regel = vv_regel($art, date('Y-m-d'));
            db()->prepare("UPDATE vv_mitglieder SET art=?, geburtsdatum=?, eintritt=?, aufnahme_status=?, aufnahme_raten=?, mandatsreferenz=? WHERE member_id=?")
                ->execute([$art, $_POST['geburtsdatum'] ?: null, $_POST['eintritt'] ?: date('Y-m-d'),
                           (float)$regel['aufnahme'] > 0 || !empty($_POST['familie_id']) ? 'offen' : 'keine', (int)($_POST['aufnahme_raten'] ?? 1), 'MV-' . $nr, $neuId]);
            audit_log('vv_mitglied_neu', 'members', $neuId, ['name' => "$vn $nn"]);
            vv_redirect("$vn $nn wurde aufgenommen (Nr. $nr).", 'success', '?id=' . $neuId);
        }
        if ($a === 'speichern' && $id) {
            $f = fn($k) => ($v = trim((string)($_POST[$k] ?? ''))) === '' ? null : $v;
            $iban = $f('iban') ? strtoupper(str_replace(' ', '', $f('iban'))) : null;
            if ($iban && !vv_iban_ok($iban)) throw new RuntimeException('Die IBAN ist ungültig (Prüfziffer).');
            $art = $_POST['art'] ?? 'erwachsen';
            db()->prepare("UPDATE vv_mitglieder SET art=?, geschlecht=?, geburtsdatum=?, eintritt=?, austritt=?, kuendigung_eingang=?, austritt_grund=?,
                    strasse=?, plz=?, ort=?, land=?, telefon=?, familie_id=?, zahlungsart=?, kontoinhaber=?, iban=?, bic=?, mandatsreferenz=?, mandat_datum=?,
                    befreiung_grund=?, befreiung_bis=?, nachweis_bis=?, aufnahme_status=?, aufnahme_raten=?, arbeit_befreit=?, ehrungen=?, notizen=?, geaendert_von=?
                    WHERE member_id=?")
                ->execute([$art, $f('geschlecht'), $f('geburtsdatum'), $f('eintritt'), $f('austritt'), $f('kuendigung_eingang'), $f('austritt_grund'),
                    $f('strasse'), $f('plz'), $f('ort'), strtoupper($f('land') ?? 'DE'), $f('telefon'), $f('familie_id'), $_POST['zahlungsart'] ?? 'lastschrift',
                    $f('kontoinhaber'), $iban, $f('bic') ? strtoupper($f('bic')) : null, $f('mandatsreferenz'), $f('mandat_datum'),
                    $f('befreiung_grund'), $f('befreiung_bis'), $f('nachweis_bis'), $_POST['aufnahme_status'] ?? 'bezahlt', (int)($_POST['aufnahme_raten'] ?? 1),
                    $f('arbeit_befreit'), $f('ehrungen'), $f('notizen'), $wer, $id]);
            // Stammdaten im Fahrtenbuch mitführen (Name, E-Mail, Status, Austritt)
            $fb->prepare("UPDATE members SET first_name=?, last_name=?, salutation=?, email=?, membership_no=?, status=?, valid_until=? WHERE id=?")
               ->execute([trim($_POST['first_name']), trim($_POST['last_name']), $_POST['salutation'] ?? 'Herr', $f('email'), $f('membership_no'),
                          vv_art_zu_status($art), $f('austritt'), $id]);
            audit_log('vv_mitglied_aendern', 'members', $id);
            vv_redirect('Gespeichert.');
        }
        if ($a === 'kuendigen' && $id) {
            $eingang = $_POST['kuendigung_eingang'] ?: date('Y-m-d');
            $j = (int)substr($eingang, 0, 4);
            $frist = vv_datum_im_jahr(vv_set('vv_kuendigung_frist'), $j);
            $austritt = $eingang <= $frist ? "$j-12-31" : ($j + 1) . '-12-31';
            db()->prepare("UPDATE vv_mitglieder SET kuendigung_eingang=?, austritt=?, austritt_grund=? WHERE member_id=?")
                ->execute([$eingang, $austritt, trim($_POST['austritt_grund'] ?? '') ?: 'Kündigung', $id]);
            $fb->prepare("UPDATE members SET valid_until=? WHERE id=?")->execute([$austritt, $id]);
            audit_log('vv_kuendigung', 'members', $id, ['austritt' => $austritt]);
            vv_redirect('Kündigung erfasst – wirksam zum ' . vv_d($austritt) . ($eingang > $frist ? ' (Frist ' . vv_d($frist) . ' verpasst).' : '.'));
        }
    } catch (Throwable $e) {
        $flash = ['danger', $e->getMessage()];
        echo vv_flash_html($flash);
    }
}

$alle = vv_mitglieder();

/* ───── Einzelansicht ───── */
if ($id && isset($alle[$id])) {
    $m = $alle[$id];
    [$effArt, $artHinweis] = vv_effektive_art($m, $jahr, $arten);
    $alter = vv_alter($m['geburtsdatum'] ?? null, date('Y-m-d'));
    $beleg = vv_belegung()[$id] ?? [];
    $st = db()->prepare("SELECT rechnungsnr, jahr, SUM(betrag) summe, MIN(status) status, MAX(mahnstufe) mahnstufe FROM vv_forderungen WHERE zahler_id=? AND status<>'storniert' GROUP BY rechnungsnr, jahr ORDER BY jahr DESC, rechnungsnr DESC");
    $st->execute([$id]);
    $rechnungen = $st->fetchAll();
    $sel = fn($a, $b) => (string)$a === (string)$b ? 'selected' : '';
    $v = fn($k) => $h($m[$k] ?? '');
    ?>
    <div class="mb-3"><a href="mitglieder.php" class="btn btn-sm">← Alle Mitglieder</a></div>
    <form method="post">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="speichern">
    <div class="row row-cards">
      <div class="col-lg-8">
        <div class="card mb-3"><div class="card-header"><h3 class="card-title"><?= $h($m['name']) ?> <span class="text-muted ms-2">Nr. <?= $v('membership_no') ?></span></h3>
          <div class="card-actions"><span class="badge bg-blue-lt"><?= $h($arten[$effArt]['name'] ?? $effArt) ?> <?= $jahr ?></span>
          <?php if (!empty($m['austritt'])): ?><span class="badge bg-danger ms-1">Austritt <?= vv_d($m['austritt']) ?></span><?php endif; ?></div></div>
          <div class="card-body">
            <?php if ($artHinweis): ?><div class="alert alert-warning py-2"><?= $h($artHinweis) ?></div><?php endif; ?>
            <div class="row g-2">
              <div class="col-md-2"><label class="form-label">Anrede</label><select name="salutation" class="form-select"><?php foreach (['Herr','Frau','Divers'] as $s): ?><option <?= $sel($m['salutation'], $s) ?>><?= $s ?></option><?php endforeach; ?></select></div>
              <div class="col-md-4"><label class="form-label">Vorname</label><input name="first_name" class="form-control" value="<?= $v('first_name') ?>" required></div>
              <div class="col-md-4"><label class="form-label">Nachname</label><input name="last_name" class="form-control" value="<?= $v('last_name') ?>" required></div>
              <div class="col-md-2"><label class="form-label">Mitgl.-Nr.</label><input name="membership_no" class="form-control" value="<?= $v('membership_no') ?>"></div>
              <div class="col-md-4"><label class="form-label">Geburtsdatum <?= $alter !== null ? "<span class=\"text-muted\">($alter J.)</span>" : '' ?></label><input type="date" name="geburtsdatum" class="form-control" value="<?= $v('geburtsdatum') ?>"></div>
              <div class="col-md-2"><label class="form-label">Geschlecht</label><select name="geschlecht" class="form-select"><option value=""></option><?php foreach (['m'=>'männlich','w'=>'weiblich','d'=>'divers'] as $k=>$l): ?><option value="<?= $k ?>" <?= $sel($m['geschlecht'] ?? '', $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
              <div class="col-md-6"><label class="form-label">E-Mail</label><input type="email" name="email" class="form-control" value="<?= $v('email') ?>"></div>
              <div class="col-md-6"><label class="form-label">Straße</label><input name="strasse" class="form-control" value="<?= $v('strasse') ?>"></div>
              <div class="col-md-2"><label class="form-label">PLZ</label><input name="plz" class="form-control" value="<?= $v('plz') ?>"></div>
              <div class="col-md-3"><label class="form-label">Ort</label><input name="ort" class="form-control" value="<?= $v('ort') ?>"></div>
              <div class="col-md-1"><label class="form-label">Land</label><input name="land" class="form-control" value="<?= $v('land') ?: 'DE' ?>" maxlength="2"></div>
              <div class="col-md-6"><label class="form-label">Telefon</label><input name="telefon" class="form-control" value="<?= $v('telefon') ?>"></div>
            </div>
          </div>
        </div>

        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Mitgliedschaft</h3></div><div class="card-body"><div class="row g-2">
          <div class="col-md-4"><label class="form-label">Mitgliedsart</label><select name="art" class="form-select"><?php foreach ($arten as $k => $a): ?><option value="<?= $h($k) ?>" <?= $sel($m['art'] ?? '', $k) ?>><?= $h($a['name']) ?></option><?php endforeach; ?></select>
            <div class="form-hint">Erwachsen/Jugend/Kind wird jährlich aus dem Alter am 1.1. bestimmt.</div></div>
          <div class="col-md-4"><label class="form-label">Familie</label><select name="familie_id" class="form-select"><option value="">– keine –</option><?php foreach ($familien as $fid => $fn): ?><option value="<?= $fid ?>" <?= $sel($m['familie_id'] ?? '', $fid) ?>><?= $h($fn) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-4"><label class="form-label">Ermäßigungsnachweis gültig bis</label><input type="date" name="nachweis_bis" class="form-control" value="<?= $v('nachweis_bis') ?>"></div>
          <div class="col-md-3"><label class="form-label">Eintritt</label><input type="date" name="eintritt" class="form-control" value="<?= $v('eintritt') ?>"></div>
          <div class="col-md-3"><label class="form-label">Kündigung eingegangen</label><input type="date" name="kuendigung_eingang" class="form-control" value="<?= $v('kuendigung_eingang') ?>"></div>
          <div class="col-md-3"><label class="form-label">Austritt zum</label><input type="date" name="austritt" class="form-control" value="<?= $v('austritt') ?>"></div>
          <div class="col-md-3"><label class="form-label">Austrittsgrund</label><input name="austritt_grund" class="form-control" value="<?= $v('austritt_grund') ?>"></div>
          <div class="col-md-4"><label class="form-label">Aufnahmegebühr</label><select name="aufnahme_status" class="form-select"><?php foreach (['offen'=>'offen (wird im Beitragslauf berechnet)','rate1'=>'1. Rate bezahlt','bezahlt'=>'bezahlt','keine'=>'keine'] as $k=>$l): ?><option value="<?= $k ?>" <?= $sel($m['aufnahme_status'] ?? '', $k) ?>><?= $l ?></option><?php endforeach; ?></select></div>
          <div class="col-md-2"><label class="form-label">Raten</label><select name="aufnahme_raten" class="form-select"><option value="1" <?= $sel($m['aufnahme_raten'] ?? 1, 1) ?>>1</option><option value="2" <?= $sel($m['aufnahme_raten'] ?? 1, 2) ?>>2</option></select></div>
          <div class="col-md-3"><label class="form-label">Beitragsbefreiung (Grund)</label><input name="befreiung_grund" class="form-control" list="befr" value="<?= $v('befreiung_grund') ?>">
            <datalist id="befr"><option>Vorstand</option><option>Partner Vorstand</option><option>Härtefall</option></datalist></div>
          <div class="col-md-3"><label class="form-label">befreit bis</label><input type="date" name="befreiung_bis" class="form-control" value="<?= $v('befreiung_bis') ?>"></div>
          <div class="col-md-6"><label class="form-label">Von Arbeitsstunden befreit (Grund)</label><input name="arbeit_befreit" class="form-control" value="<?= $v('arbeit_befreit') ?>" placeholder="z. B. Krankheit 2026"></div>
          <div class="col-md-6"><label class="form-label">Ehrungen</label><input name="ehrungen" class="form-control" value="<?= $v('ehrungen') ?>" placeholder="z. B. 25 Jahre (2024), Ehrennadel Silber"></div>
          <div class="col-12"><label class="form-label">Notizen (nur Vorstand)</label><textarea name="notizen" class="form-control" rows="2"><?= $v('notizen') ?></textarea></div>
        </div></div></div>
      </div>

      <div class="col-lg-4">
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Zahlung / SEPA-Mandat</h3></div><div class="card-body">
          <div class="mb-2"><label class="form-label">Zahlungsart</label><select name="zahlungsart" class="form-select"><option value="lastschrift" <?= $sel($m['zahlungsart'] ?? '', 'lastschrift') ?>>SEPA-Lastschrift</option><option value="ueberweisung" <?= $sel($m['zahlungsart'] ?? '', 'ueberweisung') ?>>Rechnung / Überweisung</option></select></div>
          <div class="mb-2"><label class="form-label">Kontoinhaber</label><input name="kontoinhaber" class="form-control" value="<?= $v('kontoinhaber') ?>" placeholder="leer = Mitglied selbst"></div>
          <div class="mb-2"><label class="form-label">IBAN</label><input name="iban" class="form-control font-monospace" value="<?= $v('iban') ?>"></div>
          <div class="mb-2"><label class="form-label">BIC</label><input name="bic" class="form-control font-monospace" value="<?= $v('bic') ?>"></div>
          <div class="mb-2"><label class="form-label">Mandatsreferenz</label><input name="mandatsreferenz" class="form-control font-monospace" value="<?= $v('mandatsreferenz') ?>"></div>
          <div class="mb-2"><label class="form-label">Mandat unterschrieben am</label><input type="date" name="mandat_datum" class="form-control" value="<?= $v('mandat_datum') ?>"></div>
          <div class="text-muted small"><?= (int)($m['mandat_erstlastschrift'] ?? 1) ? 'Nächster Einzug: Erstlastschrift (FRST)' : 'Folgelastschrift (RCUR)' ?></div>
        </div></div>

        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Lagerplätze & Spinde</h3></div><div class="list-group list-group-flush">
          <?php foreach (array_merge($beleg['boot'] ?? [], $beleg['spind'] ?? []) as $p): ?>
            <div class="list-group-item"><?= $p['typ'] === 'spind' ? 'Spind' : 'Boot' ?>: <?= $h($p['bezeichnung']) ?> <?= $p['boot_name'] ? '<span class="text-muted">(' . $h($p['boot_name']) . ')</span>' : '' ?></div>
          <?php endforeach; if (!$beleg): ?><div class="list-group-item text-muted">keine</div><?php endif; ?>
          <div class="list-group-item"><a href="lagerplaetze.php">Lagerplätze verwalten →</a></div>
        </div></div>

        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Rechnungen</h3></div><div class="list-group list-group-flush">
          <?php foreach ($rechnungen as $r): ?>
            <a class="list-group-item list-group-item-action d-flex justify-content-between" href="forderungen.php?nr=<?= urlencode($r['rechnungsnr']) ?>">
              <span><?= $h($r['rechnungsnr']) ?></span><span><?= vv_euro($r['summe']) ?>
              <span class="badge <?= $r['status'] === 'offen' ? 'bg-warning' : 'bg-success' ?> ms-1"><?= $r['status'] === 'offen' ? 'offen' : 'bezahlt' ?></span></span></a>
          <?php endforeach; if (!$rechnungen): ?><div class="list-group-item text-muted">noch keine</div><?php endif; ?>
        </div></div>
      </div>
    </div>
    <div class="d-flex gap-2 mb-4"><button class="btn btn-primary">Speichern</button></div>
    </form>

    <?php if (empty($m['austritt'])): ?>
    <div class="card mb-4"><div class="card-header"><h3 class="card-title">Kündigung erfassen</h3></div><div class="card-body">
      <form method="post" class="row g-2 align-items-end">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="kuendigen">
        <div class="col-md-3"><label class="form-label">Eingang der Kündigung</label><input type="date" name="kuendigung_eingang" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-5"><label class="form-label">Grund (optional)</label><input name="austritt_grund" class="form-control"></div>
        <div class="col-md-4"><button class="btn btn-outline-danger w-100">Kündigung buchen</button></div>
        <div class="col-12 form-hint">Frist: bis <?= $h(vv_set('vv_kuendigung_frist')) ?> zum Jahresende, sonst zum Ende des Folgejahres. Das Austrittsdatum wird auch im Fahrtenbuch gesetzt.</div>
      </form>
    </div></div>
    <?php endif; ?>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

/* ───── Liste ───── */
$q = trim($_GET['q'] ?? '');
$fArt = $_GET['art'] ?? '';
$fZeige = $_GET['zeige'] ?? 'aktiv';
$zeilen = [];
foreach ($alle as $m) {
    $aus = !empty($m['austritt']) && $m['austritt'] < date('Y-m-d');
    if ($fZeige === 'aktiv' && $aus) continue;
    if ($fZeige === 'ehemalig' && !$aus) continue;
    [$eff, $hin] = vv_effektive_art($m, $jahr, $arten);
    if ($fArt && $eff !== $fArt) continue;
    if ($q !== '' && stripos($m['name'] . ' ' . $m['membership_no'] . ' ' . $m['email'] . ' ' . ($m['ort'] ?? ''), $q) === false) continue;
    $prob = [];
    if ($hin) $prob[] = $hin;
    if (!empty($arten[$eff]['ist_mitglied']) && ($m['zahlungsart'] ?? '') === 'lastschrift' && (empty($m['iban']) || empty($m['mandat_datum'])) && !$m['familie_id']) $prob[] = 'Mandat fehlt';
    if (!empty($m['kuendigung_eingang']) && !$aus) $prob[] = 'gekündigt zum ' . vv_d($m['austritt']);
    $m['eff'] = $eff; $m['prob'] = $prob;
    $zeilen[] = $m;
}
?>
<div class="card mb-3"><div class="card-body">
  <form class="row g-2 align-items-end">
    <div class="col-md-4"><input name="q" class="form-control" placeholder="Name, Nr., E-Mail, Ort …" value="<?= $h($q) ?>"></div>
    <div class="col-md-3"><select name="art" class="form-select"><option value="">alle Mitgliedsarten</option><?php foreach ($arten as $k => $a): ?><option value="<?= $h($k) ?>" <?= $fArt === $k ? 'selected' : '' ?>><?= $h($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><select name="zeige" class="form-select"><?php foreach (['aktiv'=>'aktuelle','ehemalig'=>'ehemalige','alle'=>'alle'] as $k=>$l): ?><option value="<?= $k ?>" <?= $fZeige === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><button class="btn w-100">Filtern</button></div>
    <div class="col-md-2 text-end"><a href="?export=csv" class="btn btn-outline-secondary">CSV</a>
      <a href="#neu" class="btn btn-primary" data-bs-toggle="collapse">+ Aufnahme</a></div>
  </form>
</div></div>

<div class="collapse mb-3" id="neu"><div class="card"><div class="card-header"><h3 class="card-title">Neues Mitglied aufnehmen</h3></div><div class="card-body">
  <form method="post" class="row g-2">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="neu">
    <div class="col-md-2"><select name="salutation" class="form-select"><option>Herr</option><option>Frau</option><option>Divers</option></select></div>
    <div class="col-md-3"><input name="first_name" class="form-control" placeholder="Vorname" required></div>
    <div class="col-md-3"><input name="last_name" class="form-control" placeholder="Nachname" required></div>
    <div class="col-md-4"><input name="email" type="email" class="form-control" placeholder="E-Mail"></div>
    <div class="col-md-3"><label class="form-label">Mitgliedsart</label><select name="art" class="form-select"><?php foreach ($arten as $k => $a): ?><option value="<?= $h($k) ?>"><?= $h($a['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Geburtsdatum</label><input type="date" name="geburtsdatum" class="form-control"></div>
    <div class="col-md-2"><label class="form-label">Eintritt</label><input type="date" name="eintritt" class="form-control" value="<?= date('Y-m-d') ?>"></div>
    <div class="col-md-2"><label class="form-label">Aufnahme in Raten</label><select name="aufnahme_raten" class="form-select"><option value="1">1</option><option value="2">2</option></select></div>
    <div class="col-md-2"><label class="form-label">Mitgl.-Nr.</label><input name="membership_no" class="form-control" placeholder="automatisch"></div>
    <div class="col-12"><button class="btn btn-primary">Aufnehmen</button> <span class="form-hint ms-2">Wird auch im Fahrtenbuch angelegt. Bankdaten danach im Stammdatenblatt.</span></div>
  </form>
</div></div></div>

<div class="card">
  <div class="card-header"><h3 class="card-title"><?= count($zeilen) ?> Einträge</h3></div>
  <div class="table-responsive"><table class="table table-vcenter card-table table-sm">
    <thead><tr><th>Nr.</th><th>Name</th><th>Art <?= $jahr ?></th><th>Alter</th><th>Familie</th><th>Zahlung</th><th>Eintritt</th><th>Hinweise</th></tr></thead>
    <tbody>
    <?php foreach ($zeilen as $m): ?>
      <tr>
        <td class="text-muted"><?= $h($m['membership_no']) ?></td>
        <td><a href="?id=<?= (int)$m['member_id'] ?>"><?= $h($m['last_name'] . ', ' . $m['first_name']) ?></a></td>
        <td><?= $h($arten[$m['eff']]['name'] ?? $m['eff']) ?></td>
        <td><?= vv_alter($m['geburtsdatum'] ?? null, date('Y-m-d')) ?></td>
        <td><?= $h($familien[$m['familie_id'] ?? 0] ?? '') ?></td>
        <td><?= ($m['zahlungsart'] ?? '') === 'ueberweisung' ? 'Rechnung' : 'Lastschrift' ?><?= !empty($m['befreiung_grund']) ? ' <span class="badge bg-secondary">befreit</span>' : '' ?></td>
        <td><?= vv_d($m['eintritt'] ?? null) ?></td>
        <td><?php foreach ($m['prob'] as $p): ?><span class="badge bg-warning me-1"><?= $h($p) ?></span><?php endforeach; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
