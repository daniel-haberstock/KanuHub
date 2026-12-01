<?php
/**
 * Vereinsverwaltung – Offene Posten, Zahlungseingang, Rücklastschrift, Mahnwesen, SEPA-Export,
 * Rechnung/Mahnung als druckfertiger Brief, manuelle Forderung.
 */
require_once __DIR__ . '/../../../api/lib/verein.php';

/* ───── Downloads / Druck vor jeder HTML-Ausgabe ───── */
if (isset($_GET['druck']) || ($_GET['export'] ?? '') !== '') {
    require_once __DIR__ . '/_init_export.php';
    if (($_GET['export'] ?? '') === 'csv') {
        $st = db()->query("SELECT * FROM vv_forderungen WHERE status<>'storniert' ORDER BY rechnungsnr, id");
        $alle = vv_mitglieder();
        $z = [];
        foreach ($st as $f) $z[] = [$f['rechnungsnr'], $alle[(int)$f['zahler_id']]['name'] ?? '', $f['jahr'], $f['typ'], $f['bezeichnung'], (float)$f['betrag'], vv_d($f['faellig_am']), $f['status'], vv_d($f['bezahlt_am']), $f['zahlweg'], vv_mahnstufe_name((int)$f['mahnstufe'])];
        vv_csv_senden('forderungen-' . date('Y-m-d') . '.csv', ['Rechnung', 'Zahler', 'Jahr', 'Typ', 'Position', 'Betrag', 'fällig', 'Status', 'bezahlt am', 'Zahlweg', 'Mahnstufe'], $z);
    }
    if (($_GET['export'] ?? '') === 'sepa' && !empty($_SESSION['vv_sepa_xml'])) {
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $_SESSION['vv_sepa_name'] . '"');
        echo $_SESSION['vv_sepa_xml'];
        exit;
    }
    if (isset($_GET['druck'])) {
        $nr = (string)$_GET['druck'];
        $pos = array_values(array_filter(vv_positionen($nr), fn($p) => $p['status'] !== 'storniert'));
        if (!$pos) exit('Rechnung nicht gefunden');
        $alle = vv_mitglieder();
        $z = $alle[(int)$pos[0]['zahler_id']] ?? [];
        $stufe = max(array_column($pos, 'mahnstufe'));
        $offen = array_sum(array_map(fn($p) => $p['status'] === 'offen' ? (float)$p['betrag'] : 0, $pos));
        $summe = array_sum(array_column($pos, 'betrag'));
        $titel = $stufe > 0 && ($_GET['art'] ?? '') === 'mahnung' ? vv_mahnstufe_name((int)$stufe) : 'Rechnung';
        $lastschrift = ($z['zahlungsart'] ?? '') === 'lastschrift' && !empty($z['mandatsreferenz']);
        $e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
        ?><!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title><?= $e("$titel $nr") ?></title>
        <style>body{font:11pt/1.45 Arial,sans-serif;max-width:170mm;margin:15mm auto;color:#111}.kopf{display:flex;justify-content:space-between;border-bottom:2px solid <?= CLUB_COLOR_PRIMARY ?>;padding-bottom:6mm;margin-bottom:12mm}
        .abs{font-size:8pt;color:#555;text-decoration:underline}table{width:100%;border-collapse:collapse;margin:6mm 0}td,th{padding:2mm;border-bottom:1px solid #ddd;text-align:left}.r{text-align:right}.sum td{font-weight:bold;border-top:2px solid #111}
        .fuss{margin-top:15mm;font-size:8.5pt;color:#555;border-top:1px solid #ccc;padding-top:3mm}@media print{.np{display:none}body{margin:0 auto}}</style></head><body>
        <div class="np" style="margin-bottom:8mm"><button onclick="print()">Drucken / als PDF speichern</button> <?php if (!empty($z['email'])): ?><a href="mailto:<?= $e($z['email']) ?>?subject=<?= rawurlencode("$titel $nr – " . CLUB_NAME) ?>">E-Mail an <?= $e($z['email']) ?></a><?php endif; ?></div>
        <div class="kopf"><strong style="font-size:15pt;color:<?= CLUB_COLOR_PRIMARY ?>"><?= $e(CLUB_NAME) ?></strong><span><?= date('d.m.Y') ?></span></div>
        <div class="abs"><?= $e(CLUB_NAME) ?></div>
        <p><?= $e($z['kontoinhaber'] ?: ($z['name'] ?? '')) ?><br><?= $e($z['strasse'] ?? '') ?><br><?= $e(trim(($z['plz'] ?? '') . ' ' . ($z['ort'] ?? ''))) ?></p>
        <h2 style="margin-top:12mm"><?= $e($titel) ?> Nr. <?= $e($nr) ?></h2>
        <p>Mitgliedsnummer: <?= $e($z['membership_no'] ?? '') ?> · Fälligkeit: <?= vv_d($pos[0]['faellig_am']) ?></p>
        <?php if ($titel !== 'Rechnung'): ?><p>trotz Fälligkeit konnten wir bisher keinen Zahlungseingang für die folgenden Positionen feststellen. Bitte überweise den offenen Betrag innerhalb von <?= (int)vv_set('vv_mahn_tage') ?> Tagen.<?= $stufe >= 3 ? ' Nach § 16 der Satzung kann ein Mitglied ausgeschlossen werden, wenn es ' . (int)vv_set('vv_ausschluss_monate') . ' Monate nach Fälligkeit trotz Mahnung nicht gezahlt hat.' : '' ?></p><?php endif; ?>
        <table><tr><th>Position</th><th class="r">Betrag</th></tr>
        <?php foreach ($pos as $p): ?><tr><td><?= $e($p['bezeichnung']) ?><?= $p['status'] === 'bezahlt' ? ' <em>(bezahlt)</em>' : '' ?></td><td class="r"><?= vv_euro($p['betrag']) ?></td></tr><?php endforeach; ?>
        <tr class="sum"><td><?= $titel === 'Rechnung' ? 'Gesamtbetrag' : 'Offener Betrag' ?></td><td class="r"><?= vv_euro($titel === 'Rechnung' ? $summe : $offen) ?></td></tr></table>
        <?php if ($titel === 'Rechnung' && $lastschrift): ?>
          <p><strong>SEPA-Lastschrift-Vorankündigung:</strong> Wir ziehen den Betrag von <?= vv_euro($summe) ?> zum <?= vv_d($pos[0]['faellig_am']) ?> (bzw. dem folgenden Bankarbeitstag) von deinem Konto <?= $e(substr((string)$z['iban'], 0, 4) . ' **** ' . substr((string)$z['iban'], -4)) ?> ein.
          Gläubiger-ID: <?= $e(vv_set('vv_glaeubiger_id')) ?>, Mandatsreferenz: <?= $e($z['mandatsreferenz']) ?>. Bitte sorge für ausreichende Deckung.</p>
        <?php else: ?>
          <p>Bitte überweise den Betrag bis <?= $titel === 'Rechnung' ? vv_d($pos[0]['faellig_am']) : date('d.m.Y', strtotime('+' . (int)vv_set('vv_mahn_tage') . ' days')) ?> auf unser Konto <?= $e(vv_set('vv_konto_iban')) ?> (<?= $e(vv_set('vv_konto_bic')) ?>), Verwendungszweck <strong><?= $e($nr) ?></strong>.</p>
        <?php endif; ?>
        <p>Mit sportlichen Grüßen<br>Der Vorstand</p>
        <div class="fuss"><?= $e(CLUB_NAME) ?> · IBAN <?= $e(vv_set('vv_konto_iban')) ?> · BIC <?= $e(vv_set('vv_konto_bic')) ?> · Gläubiger-ID <?= $e(vv_set('vv_glaeubiger_id')) ?></div>
        </body></html><?php
        exit;
    }
    exit;
}

$pageTitle = 'Offene Posten & Mahnwesen';
require_once __DIR__ . '/_init.php';
$alle = vv_mitglieder();

if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    $nr = (string)($_POST['nr'] ?? '');
    try {
        if ($a === 'bezahlt' && $nr) {
            vv_rechnung_bezahlt($nr, $_POST['datum'] ?: date('Y-m-d'), $_POST['zahlweg'] ?? 'ueberweisung');
            audit_log('vv_bezahlt', 'vv_forderungen', $nr);
            vv_redirect("$nr als bezahlt markiert.");
        }
        if ($a === 'ruecklastschrift' && $nr) {
            vv_ruecklastschrift($nr, (float)str_replace(',', '.', $_POST['gebuehr'] ?? '0'), $_POST['datum'] ?: date('Y-m-d'));
            audit_log('vv_ruecklastschrift', 'vv_forderungen', $nr);
            vv_redirect("Rücklastschrift für $nr erfasst – Rechnung wieder offen.", 'warning');
        }
        if ($a === 'mahnen') {
            $liste = $nr ? [$nr] : (array)($_POST['auswahl'] ?? []);
            $n = 0;
            foreach ($liste as $x) { vv_mahnen((string)$x, $wer); $n++; }
            audit_log('vv_mahnen', 'vv_forderungen', null, ['rechnungen' => $liste]);
            vv_redirect("$n Rechnung(en) gemahnt. Brief über „Mahnung drucken“.");
        }
        if ($a === 'storno_pos') {
            db()->prepare("UPDATE vv_forderungen SET status='storniert', notiz=? WHERE id=?")->execute([trim($_POST['grund'] ?? '') ?: 'storniert', (int)$_POST['id']]);
            audit_log('vv_storno_position', 'vv_forderungen', (int)$_POST['id']);
            vv_redirect('Position storniert.');
        }
        if ($a === 'manuell') {
            $zahler = (int)$_POST['zahler_id'];
            if (!$zahler) throw new RuntimeException('Bitte zahlende Person wählen.');
            $j = (int)date('Y');
            $nrNeu = vv_naechste_rechnungsnr('R', $j);
            db()->prepare("INSERT INTO vv_forderungen (rechnungsnr, zahler_id, member_id, jahr, typ, bezeichnung, betrag, faellig_am) VALUES (?,?,?,?,?,?,?,?)")
                ->execute([$nrNeu, $zahler, $zahler, $j, $_POST['typ'] ?? 'sonstiges', trim($_POST['bezeichnung']), (float)str_replace(',', '.', $_POST['betrag']), $_POST['faellig_am'] ?: date('Y-m-d', strtotime('+14 days'))]);
            audit_log('vv_forderung_manuell', 'vv_forderungen', $nrNeu);
            vv_redirect("Rechnung $nrNeu angelegt.", 'success', 'forderungen.php?nr=' . urlencode($nrNeu));
        }
        if ($a === 'sepa') {
            $liste = (array)($_POST['auswahl'] ?? []);
            if (!$liste) throw new RuntimeException('Keine Rechnungen ausgewählt.');
            $einzug = $_POST['einzug'] ?: date('Y-m-d', strtotime('+5 weekdays'));
            $res = vv_sepa_erzeugen($liste, $einzug);
            if (!$res['xml']) throw new RuntimeException(implode(' ', $res['fehler']));
            vv_sepa_markieren($res, $einzug);
            $_SESSION['vv_sepa_xml'] = $res['xml'];
            $_SESSION['vv_sepa_name'] = 'sepa-lastschrift-' . date('Ymd-His') . '.xml';
            audit_log('vv_sepa_export', 'vv_forderungen', null, ['anzahl' => $res['anzahl'], 'summe' => $res['summe'], 'einzug' => $einzug]);
            $_SESSION['vv_sepa_info'] = $res['fehler'];
            vv_redirect("SEPA-Datei erstellt: {$res['anzahl']} Lastschriften, " . vv_euro($res['summe']) . ' zum ' . vv_d($einzug) . '. Datei im Online-Banking hochladen.', 'success', 'forderungen.php?sepa=1');
        }
    } catch (Throwable $e) {
        echo vv_flash_html(['danger', $e->getMessage()]);
    }
}

/* ───── Einzelrechnung ───── */
if (!empty($_GET['nr'])) {
    $nr = (string)$_GET['nr'];
    $pos = vv_positionen($nr);
    $z = $alle[(int)($pos[0]['zahler_id'] ?? 0)] ?? null;
    $offen = array_sum(array_map(fn($p) => $p['status'] === 'offen' ? (float)$p['betrag'] : 0, $pos));
    $mahn = db()->prepare("SELECT * FROM vv_mahnungen WHERE rechnungsnr=? ORDER BY datum"); $mahn->execute([$nr]);
    ?>
    <div class="mb-3"><a href="forderungen.php" class="btn btn-sm">← Offene Posten</a></div>
    <div class="row row-cards">
      <div class="col-lg-8"><div class="card">
        <div class="card-header"><h3 class="card-title">Rechnung <?= $h($nr) ?> – <?= $z ? '<a href="mitglieder.php?id=' . (int)$z['member_id'] . '">' . $h($z['name']) . '</a>' : '?' ?></h3>
          <div class="card-actions"><a class="btn btn-sm" target="_blank" href="?druck=<?= urlencode($nr) ?>">Rechnung drucken</a>
            <?php if (max(array_column($pos, 'mahnstufe') ?: [0]) > 0): ?><a class="btn btn-sm" target="_blank" href="?druck=<?= urlencode($nr) ?>&art=mahnung">Mahnung drucken</a><?php endif; ?></div></div>
        <table class="table card-table table-sm"><thead><tr><th>Position</th><th>fällig</th><th>Status</th><th class="text-end">Betrag</th><th></th></tr></thead><tbody>
        <?php foreach ($pos as $p): ?>
          <tr class="<?= $p['status'] === 'storniert' ? 'text-muted text-decoration-line-through' : '' ?>">
            <td><?= $h($p['bezeichnung']) ?><?= $p['notiz'] ? '<div class="small text-muted">' . $h($p['notiz']) . '</div>' : '' ?></td>
            <td><?= vv_d($p['faellig_am']) ?></td>
            <td><?= $p['status'] === 'bezahlt' ? '<span class="badge bg-success">bezahlt ' . vv_d($p['bezahlt_am']) . '</span> <span class="small text-muted">' . $h($p['zahlweg']) . '</span>' : ($p['status'] === 'offen' ? '<span class="badge bg-warning">offen</span>' : 'storniert') ?>
              <?= $p['ruecklastschrift_am'] ? '<span class="badge bg-danger">Rücklastschrift</span>' : '' ?></td>
            <td class="text-end"><?= vv_euro($p['betrag']) ?></td>
            <td class="text-end"><?php if ($p['status'] === 'offen'): ?><form method="post" onsubmit="return confirm('Position stornieren?')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="storno_pos"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-ghost-danger">Storno</button></form><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        <tr class="fw-bold"><td colspan="3">Offen</td><td class="text-end"><?= vv_euro($offen) ?></td><td></td></tr>
        </tbody></table>
      </div></div>
      <div class="col-lg-4">
        <?php if ($offen > 0): ?>
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Zahlungseingang</h3></div><div class="card-body">
          <form method="post" class="row g-2"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="bezahlt"><input type="hidden" name="nr" value="<?= $h($nr) ?>">
            <div class="col-6"><input type="date" name="datum" class="form-control" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-6"><select name="zahlweg" class="form-select"><option value="ueberweisung">Überweisung</option><option value="bar">bar</option><option value="lastschrift">Lastschrift</option><option value="paypal">PayPal</option></select></div>
            <div class="col-12"><button class="btn btn-success w-100">Als bezahlt markieren</button></div></form>
        </div></div>
        <div class="card mb-3"><div class="card-body">
          <form method="post"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="mahnen"><input type="hidden" name="nr" value="<?= $h($nr) ?>">
            <button class="btn btn-outline-warning w-100">Nächste Mahnstufe</button>
            <div class="form-hint mt-1">1 = Erinnerung, 2 = Mahnung (+<?= vv_euro(vv_gebuehr('mahnung', 1, date('Y-m-d'))) ?>), 3 = letzte Mahnung mit Hinweis auf § 16</div></form>
        </div></div>
        <?php endif; ?>
        <div class="card mb-3"><div class="card-header"><h3 class="card-title">Rücklastschrift</h3></div><div class="card-body">
          <form method="post" class="row g-2"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="ruecklastschrift"><input type="hidden" name="nr" value="<?= $h($nr) ?>">
            <div class="col-6"><input type="date" name="datum" class="form-control" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-6"><input name="gebuehr" class="form-control" placeholder="Bankgebühr €"></div>
            <div class="col-12"><button class="btn btn-outline-danger w-100">Rücklastschrift buchen</button></div></form>
        </div></div>
        <?php if ($mahn->rowCount()): ?><div class="card"><div class="card-header"><h3 class="card-title">Mahnhistorie</h3></div><div class="list-group list-group-flush">
          <?php foreach ($mahn as $mh): ?><div class="list-group-item small"><?= vv_d($mh['datum']) ?> – <?= vv_mahnstufe_name((int)$mh['stufe']) ?> (<?= vv_euro($mh['betrag_offen']) ?>) · <?= $h($mh['erstellt_von']) ?></div><?php endforeach; ?>
        </div></div><?php endif; ?>
      </div>
    </div>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

/* ───── Liste offene Posten ───── */
$filter = $_GET['f'] ?? '';
$liste = vv_offene_rechnungen($filter ?: null);
$summe = array_sum(array_column($liste, 'offen'));
$lsBereit = array_filter($liste, fn($r) => $r['mandat_ok'] && !$r['sepa_export_am'] && $r['offen'] > 0);
$sepaHinweise = $_SESSION['vv_sepa_info'] ?? [];
unset($_SESSION['vv_sepa_info']);
?>
<?php if (!empty($_GET['sepa']) && !empty($_SESSION['vv_sepa_xml'])): ?>
  <div class="alert alert-success d-flex justify-content-between align-items-center">SEPA-Datei ist bereit.
    <a class="btn btn-success" href="?export=sepa">⬇ <?= $h($_SESSION['vv_sepa_name']) ?> herunterladen</a></div>
  <?php foreach ($sepaHinweise as $sh): ?><div class="alert alert-warning py-2"><?= $h($sh) ?></div><?php endforeach; ?>
<?php endif; ?>

<div class="row row-cards mb-3">
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Offene Rechnungen</div><div class="h1 mb-0"><?= count($liste) ?></div></div></div></div>
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Offener Betrag</div><div class="h1 mb-0"><?= vv_euro($summe) ?></div></div></div></div>
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="subheader">Bereit für Lastschrift</div><div class="h1 mb-0"><?= count($lsBereit) ?> <span class="fs-4 text-muted"><?= vv_euro(array_sum(array_column($lsBereit, 'offen'))) ?></span></div></div></div></div>
</div>

<form method="post" id="liste">
<input type="hidden" name="_csrf" value="<?= $csrf ?>">
<div class="card">
  <div class="card-header">
    <ul class="nav nav-pills card-header-pills">
      <?php foreach (['' => 'alle offenen', 'ueberfaellig' => 'überfällig', 'lastschrift' => 'bereit für Lastschrift'] as $k => $l): ?>
        <li class="nav-item"><a class="nav-link <?= $filter === $k ? 'active' : '' ?>" href="?f=<?= $k ?>"><?= $l ?></a></li>
      <?php endforeach; ?>
    </ul>
    <div class="card-actions d-flex gap-2">
      <a href="?export=csv" class="btn btn-sm btn-outline-secondary">Alle Forderungen CSV</a>
      <a href="#manuell" class="btn btn-sm" data-bs-toggle="collapse">+ Einzelrechnung</a>
    </div>
  </div>
  <div class="table-responsive"><table class="table card-table table-sm table-vcenter">
    <thead><tr><th><input type="checkbox" class="form-check-input" onclick="document.querySelectorAll('.cb').forEach(c=>c.checked=this.checked)"></th><th>Rechnung</th><th>Zahler</th><th>fällig</th><th>Zahlweg</th><th>Mahnstufe</th><th class="text-end">offen</th></tr></thead><tbody>
    <?php foreach ($liste as $r): ?>
      <tr>
        <td><input type="checkbox" class="form-check-input cb" name="auswahl[]" value="<?= $h($r['rechnungsnr']) ?>"></td>
        <td><a href="?nr=<?= urlencode($r['rechnungsnr']) ?>"><?= $h($r['rechnungsnr']) ?></a> <span class="text-muted small"><?= $h(str_replace(',', ', ', $r['typen'])) ?></span></td>
        <td><?= $h($r['zahler_name']) ?></td>
        <td><?= vv_d($r['faellig_am']) ?><?= $r['ueberfaellig_tage'] > 0 ? ' <span class="badge bg-warning">' . $r['ueberfaellig_tage'] . ' T.</span>' : '' ?></td>
        <td class="small"><?= $r['zahlungsart'] === 'lastschrift' ? ($r['mandat_ok'] ? 'Lastschrift' : '<span class="text-danger">Mandat fehlt</span>') : 'Überweisung' ?>
          <?= $r['ruecklastschrift_am'] ? '<span class="badge bg-danger">Rücklastschrift</span>' : '' ?></td>
        <td><?= vv_mahnstufe_name((int)$r['mahnstufe']) ?><?= $r['letzte_mahnung'] ? ' <span class="small text-muted">' . vv_d($r['letzte_mahnung']) . '</span>' : '' ?>
          <?= $r['ausschluss'] ? ' <span class="badge bg-danger" title="Satzung § 16">Ausschluss möglich</span>' : '' ?></td>
        <td class="text-end fw-bold"><?= vv_euro($r['offen']) ?></td>
      </tr>
    <?php endforeach; if (!$liste): ?><tr><td colspan="7" class="text-muted">Keine offenen Posten. 🎉</td></tr><?php endif; ?>
    </tbody></table></div>
  <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
    <span class="text-muted">Auswahl:</span>
    <input type="date" name="einzug" class="form-control" style="width:auto" value="<?= date('Y-m-d', strtotime('+5 weekdays')) ?>" title="Einzugsdatum">
    <button name="aktion" value="sepa" class="btn btn-primary">SEPA-Lastschriftdatei erzeugen</button>
    <button name="aktion" value="mahnen" class="btn btn-outline-warning" onclick="return confirm('Ausgewählte Rechnungen eine Stufe weiter mahnen?')">Mahnen</button>
    <span class="form-hint ms-auto">SEPA: pain.008 (CORE) für Rechnungen mit gültigem Mandat. Exportierte Lastschriften gelten als bezahlt; Rücklastschriften in der Rechnung buchen.</span>
  </div>
</div>
</form>

<div class="collapse mt-3" id="manuell"><div class="card"><div class="card-header"><h3 class="card-title">Einzelrechnung / sonstige Forderung</h3></div><div class="card-body">
  <form method="post" class="row g-2 align-items-end">
    <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="manuell">
    <div class="col-md-3"><label class="form-label">Zahler</label><select name="zahler_id" class="form-select"><option value="">–</option><?php foreach ($alle as $m): ?><option value="<?= (int)$m['member_id'] ?>"><?= $h($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label">Typ</label><select name="typ" class="form-select"><option value="sonstiges">Sonstiges</option><option value="umlage">Umlage</option><option value="kurs">Kurs/Veranstaltung</option><option value="beitrag">Beitrag (Nachberechnung)</option></select></div>
    <div class="col-md-3"><label class="form-label">Bezeichnung</label><input name="bezeichnung" class="form-control" required></div>
    <div class="col-md-1"><label class="form-label">Betrag</label><input name="betrag" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label">fällig</label><input type="date" name="faellig_am" class="form-control" value="<?= date('Y-m-d', strtotime('+14 days')) ?>"></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Anlegen</button></div>
  </form>
</div></div></div>
<?php require_once __DIR__ . '/../../includes/footer.php';
