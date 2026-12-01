<?php
/**
 * Vereinsverwaltung – Beitragslauf: Vorschau aller Rechnungen eines Jahres, Prüfhinweise, Freigabe.
 * Nach der Freigabe entstehen Forderungen (Offene Posten); Einzug per SEPA unter "Offene Posten".
 */
require_once __DIR__ . '/../../../api/lib/verein.php';
if (($_GET['export'] ?? '') === 'csv') {
    require_once __DIR__ . '/_init_export.php';
    $jahr = (int)($_GET['jahr'] ?? date('Y'));
    $b = vv_beitragslauf_berechnen($jahr);
    $z = [];
    foreach ($b['rechnungen'] as $r) foreach ($r['positionen'] as $p) $z[] = [$r['zahler_name'], $r['familie'] ?? '', $p['typ'], $p['bezeichnung'], (float)$p['betrag'], $r['zahlungsart']];
    vv_csv_senden("beitragslauf-vorschau-$jahr.csv", ['Zahler', 'Familie', 'Typ', 'Position', 'Betrag', 'Zahlungsart'], $z);
}

$pageTitle = 'Beitragslauf';
require_once __DIR__ . '/_init.php';

$jahr = (int)($_GET['jahr'] ?? $_POST['jahr'] ?? date('Y'));
$vorhanden = vv_lauf_existiert('beitrag', $jahr);

if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    try {
        if ($a === 'buchen') {
            if ($vorhanden) throw new RuntimeException("Für $jahr gibt es bereits einen Beitragslauf. Erst stornieren.");
            $b = vv_beitragslauf_berechnen($jahr);
            $faellig = $_POST['faellig_am'] ?: $b['faellig'];
            $lauf = vv_lauf_buchen('beitrag', $jahr, $b['rechnungen'], $faellig, $wer);
            audit_log('vv_beitragslauf', 'vv_laeufe', $lauf, ['jahr' => $jahr, 'summe' => $b['summe']]);
            vv_redirect("Beitragslauf $jahr gebucht: " . count($b['rechnungen']) . ' Rechnungen, ' . vv_euro($b['summe']) . '. Weiter unter „Offene Posten“.', 'success', "beitragslauf.php?jahr=$jahr");
        }
        if ($a === 'stornieren') {
            vv_lauf_stornieren((int)$_POST['lauf_id']);
            audit_log('vv_lauf_storno', 'vv_laeufe', (int)$_POST['lauf_id']);
            vv_redirect('Lauf storniert. Hinweis: Aufnahmegebühr-Status der Mitglieder ggf. manuell prüfen.', 'warning');
        }
    } catch (Throwable $e) {
        echo vv_flash_html(['danger', $e->getMessage()]);
    }
}

$b = vv_beitragslauf_berechnen($jahr);
$laeufe = db()->query("SELECT * FROM vv_laeufe ORDER BY jahr DESC, id DESC LIMIT 20")->fetchAll();
$ohneMandat = array_filter($b['rechnungen'], fn($r) => $r['zahlungsart'] === 'lastschrift' && !$r['mandat_ok'] && $r['summe'] > 0);
$mitHinweis = array_filter($b['rechnungen'], fn($r) => $r['hinweise']);
$typSumme = [];
foreach ($b['rechnungen'] as $r) foreach ($r['positionen'] as $p) $typSumme[$p['typ']] = ($typSumme[$p['typ']] ?? 0) + $p['betrag'];
$typNamen = ['beitrag' => 'Mitgliedsbeiträge (nach Familiendeckel)', 'aufnahme' => 'Aufnahmegebühren', 'lager' => 'Bootslagerplätze', 'spind' => 'Spinde'];
?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
  <form class="d-flex gap-2 align-items-center"><label>Beitragsjahr</label>
    <select name="jahr" class="form-select" onchange="this.form.submit()"><?php for ($j = (int)date('Y') + 1; $j >= (int)date('Y') - 3; $j--): ?><option <?= $j === $jahr ? 'selected' : '' ?>><?= $j ?></option><?php endfor; ?></select></form>
  <span class="text-muted">Stichtag Alter: 01.01.<?= $jahr ?> · fällig am <?= vv_d($b['faellig']) ?></span>
  <a class="btn btn-outline-secondary ms-auto" href="?export=csv&jahr=<?= $jahr ?>">Vorschau als CSV</a>
</div></div>

<?php if ($vorhanden): ?>
  <div class="alert alert-info">Für <?= $jahr ?> wurde am <?= vv_d($vorhanden['erstellt_am']) ?> bereits ein Beitragslauf gebucht (<?= (int)$vorhanden['anzahl'] ?> Rechnungen, <?= vv_euro($vorhanden['summe']) ?>).
    Die Vorschau unten zeigt den heutigen Stand. <a href="forderungen.php">→ Offene Posten</a></div>
<?php endif; ?>

<div class="row row-cards mb-3">
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Rechnungen</div><div class="h1 mb-0"><?= count($b['rechnungen']) ?></div></div></div></div>
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Gesamtsumme</div><div class="h1 mb-0"><?= vv_euro($b['summe']) ?></div></div></div></div>
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Mandat fehlt</div><div class="h1 mb-0 <?= $ohneMandat ? 'text-danger' : 'text-success' ?>"><?= count($ohneMandat) ?></div></div></div></div>
  <div class="col-sm-6 col-lg-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Mit Hinweisen</div><div class="h1 mb-0 <?= $mitHinweis ? 'text-warning' : '' ?>"><?= count($mitHinweis) ?></div></div></div></div>
</div>

<div class="row row-cards">
<div class="col-lg-8">
  <div class="card">
    <div class="card-header"><h3 class="card-title">Vorschau <?= $jahr ?></h3>
      <div class="card-actions"><label class="form-check form-switch m-0"><input class="form-check-input" type="checkbox" id="nurHinweise"><span class="form-check-label">nur mit Hinweisen</span></label></div></div>
    <div class="table-responsive"><table class="table card-table table-sm" id="vorschau">
      <thead><tr><th>Zahler</th><th>Positionen</th><th class="text-end">Summe</th></tr></thead><tbody>
      <?php foreach ($b['rechnungen'] as $r): ?>
        <tr data-hinweis="<?= $r['hinweise'] ? 1 : 0 ?>">
          <td style="min-width:180px"><a href="mitglieder.php?id=<?= (int)$r['zahler_id'] ?>"><?= $h($r['zahler_name']) ?></a>
            <?php if ($r['familie']): ?><div class="text-muted small">Familie <?= $h($r['familie']) ?></div><?php endif; ?>
            <div class="small"><?= $r['zahlungsart'] === 'lastschrift' ? ($r['mandat_ok'] ? '<span class="text-success">Lastschrift ✓</span>' : '<span class="text-danger">Lastschrift – Mandat fehlt</span>') : 'Rechnung' ?></div></td>
          <td class="small">
            <?php foreach ($r['positionen'] as $p): ?><div class="d-flex justify-content-between gap-3"><span><?= $h($p['bezeichnung']) ?></span><span class="text-nowrap"><?= vv_euro($p['betrag']) ?></span></div><?php endforeach; ?>
            <?php foreach ($r['hinweise'] as $hw): ?><div class="text-warning">⚠ <?= $h($hw) ?></div><?php endforeach; ?>
          </td>
          <td class="text-end fw-bold text-nowrap"><?= vv_euro($r['summe']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody></table></div>
  </div>
</div>
<div class="col-lg-4">
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Zusammensetzung</h3></div>
    <table class="table card-table table-sm"><tbody>
      <?php foreach ($typSumme as $t => $s): ?><tr><td><?= $h($typNamen[$t] ?? $t) ?></td><td class="text-end"><?= vv_euro($s) ?></td></tr><?php endforeach; ?>
      <tr class="fw-bold"><td>Gesamt</td><td class="text-end"><?= vv_euro($b['summe']) ?></td></tr>
    </tbody></table>
  </div>
  <?php if ($b['hinweise']): ?><div class="alert alert-warning"><?php foreach ($b['hinweise'] as $hw): ?><div><?= $h($hw) ?></div><?php endforeach; ?></div><?php endif; ?>
  <?php if (!$vorhanden): ?>
  <div class="card mb-3"><div class="card-header"><h3 class="card-title">Freigeben</h3></div><div class="card-body">
    <form method="post" onsubmit="return confirm('Beitragslauf <?= $jahr ?> jetzt buchen?')">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="buchen"><input type="hidden" name="jahr" value="<?= $jahr ?>">
      <div class="mb-2"><label class="form-label">Fälligkeit</label><input type="date" name="faellig_am" class="form-control" value="<?= $b['faellig'] ?>"></div>
      <button class="btn btn-primary w-100">Beitragslauf <?= $jahr ?> buchen</button>
      <div class="form-hint mt-2">Legt Rechnungen als offene Posten an. Danach: SEPA-Datei erzeugen bzw. Rechnungen versenden. Der Status der Aufnahmegebühren wird fortgeschrieben.</div>
    </form>
  </div></div>
  <?php endif; ?>
  <div class="card"><div class="card-header"><h3 class="card-title">Bisherige Läufe</h3></div>
    <table class="table card-table table-sm"><tbody>
    <?php foreach ($laeufe as $l): ?>
      <tr class="<?= $l['storniert'] ? 'text-muted text-decoration-line-through' : '' ?>"><td><?= $l['typ'] === 'beitrag' ? 'Beiträge' : 'Arbeitsstd.' ?> <?= (int)$l['jahr'] ?></td><td><?= (int)$l['anzahl'] ?></td><td class="text-end"><?= vv_euro($l['summe']) ?></td>
        <td class="text-end"><?php if (!$l['storniert']): ?><form method="post" onsubmit="return confirm('Lauf stornieren? Nur möglich, solange nichts exportiert/bezahlt ist.')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="stornieren"><input type="hidden" name="lauf_id" value="<?= (int)$l['id'] ?>"><input type="hidden" name="jahr" value="<?= $jahr ?>"><button class="btn btn-sm btn-ghost-danger">Storno</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table>
  </div>
</div>
</div>
<script>
document.getElementById('nurHinweise').addEventListener('change', e => {
  document.querySelectorAll('#vorschau tbody tr').forEach(tr => tr.style.display = e.target.checked && tr.dataset.hinweis === '0' ? 'none' : '');
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php';
