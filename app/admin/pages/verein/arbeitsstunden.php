<?php
/**
 * Vereinsverwaltung – Arbeitsstunden: Soll/Ist je Mitglied (Ist aus Fahrtenbuch work_hours),
 * Befreiungen nach Alter/Mitgliedsart, Abrechnung der Fehlstunden als Forderung.
 */
require_once __DIR__ . '/../../../api/lib/verein.php';
if (($_GET['export'] ?? '') === 'csv') {
    require_once __DIR__ . '/_init_export.php';
    $jahr = (int)($_GET['jahr'] ?? date('Y'));
    $r = vv_arbeitsstunden_berechnen($jahr);
    vv_csv_senden("arbeitsstunden-$jahr.csv", ['Name', 'Alter', 'Mitgliedsart', 'Soll', 'Ist', 'Fehlstunden', 'Ersatzbetrag', 'befreit weil'],
        array_map(fn($z) => [$z['name'], $z['alter'], $z['art'], $z['soll'], $z['ist'], $z['fehl'], (float)$z['betrag'], $z['grund']], $r['zeilen']));
}

$pageTitle = 'Arbeitsstunden';
require_once __DIR__ . '/_init.php';
$jahr = (int)($_GET['jahr'] ?? $_POST['jahr'] ?? date('Y'));
$vorhanden = vv_lauf_existiert('arbeitsstunden', $jahr);

if (vv_post_ok() && ($_POST['aktion'] ?? '') === 'abrechnen') {
    try {
        if ($vorhanden) throw new RuntimeException("Arbeitsstunden $jahr wurden bereits abgerechnet.");
        $r = vv_arbeitsstunden_berechnen($jahr);
        $rech = vv_arbeitsstunden_rechnungen($jahr, $r['zeilen']);
        if (!$rech) throw new RuntimeException('Keine Fehlstunden – nichts abzurechnen.');
        $faellig = $_POST['faellig_am'] ?: date('Y-m-01', strtotime('first day of next month'));
        $lauf = vv_lauf_buchen('arbeitsstunden', $jahr, $rech, $faellig, $wer);
        audit_log('vv_arbeitsstunden_abrechnung', 'vv_laeufe', $lauf, ['jahr' => $jahr]);
        vv_redirect(count($rech) . " Ersatzrechnungen für $jahr angelegt.", 'success', "arbeitsstunden.php?jahr=$jahr");
    } catch (Throwable $e) {
        echo vv_flash_html(['danger', $e->getMessage()]);
    }
}

$r = vv_arbeitsstunden_berechnen($jahr);
$pflichtig = array_filter($r['zeilen'], fn($z) => !$z['grund']);
$erfuellt = array_filter($pflichtig, fn($z) => $z['fehl'] <= 0);
$summe = array_sum(array_column($r['zeilen'], 'betrag'));
$istGes = array_sum(array_column($r['zeilen'], 'ist'));
$filter = $_GET['f'] ?? 'pflichtig';
?>
<div class="card mb-3"><div class="card-body d-flex flex-wrap gap-3 align-items-center">
  <form class="d-flex gap-2 align-items-center"><label>Jahr</label><select name="jahr" class="form-select" onchange="this.form.submit()"><?php for ($j = (int)date('Y'); $j >= (int)date('Y') - 3; $j--): ?><option <?= $j === $jahr ? 'selected' : '' ?>><?= $j ?></option><?php endfor; ?></select></form>
  <span class="text-muted">Soll <?= rtrim(rtrim(number_format($r['soll'], 1, ',', ''), '0'), ',') ?> h · Alter <?= $h(vv_set('vv_arbeit_alter_von')) ?>–<?= (int)vv_set('vv_arbeit_alter_bis') - 1 ?> (Stichtag 1.1.) · <?= vv_euro($r['satz']) ?> je Fehlstunde</span>
  <a class="btn btn-outline-secondary ms-auto" href="?export=csv&jahr=<?= $jahr ?>">CSV</a>
  <a class="btn btn-outline-secondary" href="../fahrtenbuch/manage.php?table=work_hours">Stunden erfassen</a>
</div></div>

<div class="row row-cards mb-3">
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Pflichtig</div><div class="h1 mb-0"><?= count($pflichtig) ?></div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Soll erfüllt</div><div class="h1 mb-0 text-success"><?= count($erfuellt) ?></div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Geleistet gesamt</div><div class="h1 mb-0"><?= number_format($istGes, 1, ',', '.') ?> h</div></div></div></div>
  <div class="col-sm-3"><div class="card card-sm"><div class="card-body"><div class="subheader">Ersatzbeträge</div><div class="h1 mb-0"><?= vv_euro($summe) ?></div></div></div></div>
</div>

<div class="row row-cards">
<div class="col-lg-9">
<div class="card">
  <div class="card-header"><ul class="nav nav-pills card-header-pills">
    <?php foreach (['pflichtig' => 'pflichtig', 'offen' => 'Soll nicht erfüllt', 'befreit' => 'befreit', 'alle' => 'alle'] as $k => $l): ?><li class="nav-item"><a class="nav-link <?= $filter === $k ? 'active' : '' ?>" href="?jahr=<?= $jahr ?>&f=<?= $k ?>"><?= $l ?></a></li><?php endforeach; ?>
  </ul></div>
  <div class="table-responsive"><table class="table card-table table-sm">
    <thead><tr><th>Name</th><th>Alter</th><th>Art</th><th class="text-end">Soll</th><th class="text-end">Ist</th><th style="width:20%"></th><th class="text-end">Ersatz</th><th>Hinweis</th></tr></thead><tbody>
    <?php foreach ($r['zeilen'] as $z):
        if ($filter === 'pflichtig' && $z['grund']) continue;
        if ($filter === 'offen' && ($z['grund'] || $z['fehl'] <= 0)) continue;
        if ($filter === 'befreit' && !$z['grund']) continue;
        $pct = $z['soll'] > 0 ? min(100, round($z['ist'] / $z['soll'] * 100)) : 100; ?>
      <tr><td><a href="mitglieder.php?id=<?= (int)$z['member_id'] ?>"><?= $h($z['name']) ?></a></td><td><?= $z['alter'] ?></td><td class="small"><?= $h($z['art']) ?></td>
        <td class="text-end"><?= $z['soll'] ?></td><td class="text-end"><?= $z['ist'] ?></td>
        <td><div class="progress progress-sm"><div class="progress-bar <?= $pct >= 100 ? 'bg-success' : 'bg-warning' ?>" style="width:<?= $pct ?>%"></div></div></td>
        <td class="text-end"><?= $z['betrag'] > 0 ? vv_euro($z['betrag']) : '' ?></td><td class="small text-muted"><?= $h($z['grund']) ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div>
</div>
<div class="col-lg-3">
  <?php if ($vorhanden): ?>
    <div class="alert alert-info">Bereits abgerechnet am <?= vv_d($vorhanden['erstellt_am']) ?>: <?= (int)$vorhanden['anzahl'] ?> Rechnungen, <?= vv_euro($vorhanden['summe']) ?>.</div>
  <?php else: ?>
  <div class="card"><div class="card-header"><h3 class="card-title">Abrechnen</h3></div><div class="card-body">
    <form method="post" onsubmit="return confirm('Fehlstunden <?= $jahr ?> jetzt abrechnen?')">
      <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="abrechnen"><input type="hidden" name="jahr" value="<?= $jahr ?>">
      <label class="form-label">Einzug/Fälligkeit</label><input type="date" name="faellig_am" class="form-control mb-2" value="<?= date('Y-m-01', strtotime('first day of next month')) ?>">
      <button class="btn btn-primary w-100">Ersatzbeträge buchen</button>
      <div class="form-hint mt-2">BGO § 9: Abbuchung im Monat nach der Abrechnung. Befreiungen (Krankheit etc.) vorher im Stammdatenblatt eintragen.</div>
    </form>
  </div></div>
  <?php endif; ?>
</div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
