<?php
/**
 * Vereinsverwaltung – Übersicht: Kennzahlen, To-dos im Jahreslauf (Fristen aus Satzung/BGO), Prüfhinweise.
 */
$pageTitle = 'Vereinsverwaltung';
require_once __DIR__ . '/_init.php';

$jahr = (int)date('Y');
$heute = date('Y-m-d');
$arten = vv_arten();
$alle = vv_mitglieder();
$proArt = []; $aktiv = 0; $mandatFehlt = 0; $gebFehlt = 0; $kuendigungen = []; $neu = 0; $nachweis = [];
foreach ($alle as $m) {
    if (!vv_mitglied_im_jahr($m, $jahr)) continue;
    [$a] = vv_effektive_art($m, $jahr, $arten);
    if (empty($arten[$a]['ist_mitglied'])) continue;
    $aktiv++;
    $proArt[$a] = ($proArt[$a] ?? 0) + 1;
    if (($m['zahlungsart'] ?? '') === 'lastschrift' && empty($m['familie_id']) && (empty($m['iban']) || empty($m['mandat_datum']))) $mandatFehlt++;
    if (empty($m['geburtsdatum'])) $gebFehlt++;
    if (!empty($m['kuendigung_eingang']) && !empty($m['austritt']) && $m['austritt'] >= $heute) $kuendigungen[] = $m;
    if (!empty($m['eintritt']) && substr($m['eintritt'], 0, 4) == $jahr) $neu++;
    if (($m['art'] ?? '') === 'ermaessigt' && (empty($m['nachweis_bis']) || $m['nachweis_bis'] < vv_datum_im_jahr(vv_set('vv_faelligkeit'), $jahr + ($heute > vv_datum_im_jahr(vv_set('vv_faelligkeit'), $jahr) ? 1 : 0)))) $nachweis[] = $m;
}
$offen = vv_offene_rechnungen();
$offenSumme = array_sum(array_column($offen, 'offen'));
$ueberfaellig = array_filter($offen, fn($r) => $r['ueberfaellig_tage'] > 0);
$ausschluss = array_filter($offen, fn($r) => $r['ausschluss']);
$laufBeitrag = vv_lauf_existiert('beitrag', $jahr);
$laufArbeit = vv_lauf_existiert('arbeitsstunden', $jahr - 1);
$platz = db()->query("SELECT typ, COUNT(*) n, SUM(boat_id IS NULL AND member_id IS NULL) frei FROM vv_lagerplaetze GROUP BY typ")->fetchAll(PDO::FETCH_UNIQUE);
$warte = (int)db()->query("SELECT COUNT(*) FROM vv_warteliste")->fetchColumn();

// Jahreslauf (BGO/Satzung)
$termine = [
    ["$jahr-01-01", 'Neue Beiträge/Gebühren gültig · Stichtag Alter'],
    ["$jahr-01-31", 'Frist Anträge zur Mitgliederversammlung'],
    [vv_datum_im_jahr(vv_set('vv_faelligkeit'), $jahr), 'Beitrag fällig · Frist Ermäßigungsnachweise'],
    ["$jahr-04-30", 'Ordentliche Mitgliederversammlung (spätestens; Einladung 4 Wochen + 2 Werktage vorher)'],
    [vv_datum_im_jahr(vv_set('vv_kuendigung_frist'), $jahr), 'Letzter Tag für Kündigungen zum Jahresende'],
    ["$jahr-12-01", 'Arbeitsstunden-Abrechnung vorbereiten'],
];
$todo = [];
if (!$laufBeitrag) $todo[] = ['warning', "Beitragslauf $jahr noch nicht gebucht", 'beitragslauf.php'];
if (!$laufArbeit && date('n') <= 3) $todo[] = ['warning', 'Arbeitsstunden ' . ($jahr - 1) . ' noch nicht abgerechnet', 'arbeitsstunden.php?jahr=' . ($jahr - 1)];
if ($mandatFehlt) $todo[] = ['danger', "$mandatFehlt Mitglieder mit Lastschrift, aber ohne vollständiges SEPA-Mandat", 'listen.php?l=datenluecken'];
if ($gebFehlt) $todo[] = ['warning', "$gebFehlt Mitglieder ohne Geburtsdatum (Beitrag/Arbeitsstunden nicht sicher berechenbar)", 'listen.php?l=datenluecken'];
if ($nachweis) $todo[] = ['warning', count($nachweis) . ' ermäßigte Mitglieder ohne gültigen Nachweis', 'mitglieder.php?art=ermaessigt'];
if ($ueberfaellig) $todo[] = ['warning', count($ueberfaellig) . ' überfällige Rechnungen', 'forderungen.php?f=ueberfaellig'];
if ($ausschluss) $todo[] = ['danger', count($ausschluss) . ' Rechnungen > ' . vv_set('vv_ausschluss_monate') . ' Monate trotz Mahnung offen – Ausschluss nach § 16 möglich (Vorstand entscheidet)', 'forderungen.php?f=ueberfaellig'];
?>
<div class="row row-cards mb-3">
  <div class="col-sm-6 col-lg-3"><a class="card card-link card-sm" href="mitglieder.php"><div class="card-body"><div class="subheader">Mitglieder <?= $jahr ?></div><div class="h1 mb-0"><?= $aktiv ?></div><div class="text-muted small"><?= $neu ?> neu · <?= count($kuendigungen) ?> gekündigt</div></div></a></div>
  <div class="col-sm-6 col-lg-3"><a class="card card-link card-sm" href="forderungen.php"><div class="card-body"><div class="subheader">Offene Posten</div><div class="h1 mb-0"><?= vv_euro($offenSumme) ?></div><div class="text-muted small"><?= count($offen) ?> Rechnungen · <?= count($ueberfaellig) ?> überfällig</div></div></a></div>
  <div class="col-sm-6 col-lg-3"><a class="card card-link card-sm" href="lagerplaetze.php"><div class="card-body"><div class="subheader">Bootsplätze frei</div><div class="h1 mb-0"><?= (int)($platz['boot']['frei'] ?? 0) ?> / <?= (int)($platz['boot']['n'] ?? 0) ?></div><div class="text-muted small"><?= $warte ?> auf Warteliste</div></div></a></div>
  <div class="col-sm-6 col-lg-3"><a class="card card-link card-sm" href="beitragslauf.php"><div class="card-body"><div class="subheader">Beitragslauf <?= $jahr ?></div><div class="h1 mb-0"><?= $laufBeitrag ? vv_euro($laufBeitrag['summe']) : '–' ?></div><div class="text-muted small"><?= $laufBeitrag ? 'gebucht ' . vv_d($laufBeitrag['erstellt_am']) : 'noch offen' ?></div></div></a></div>
</div>

<div class="row row-cards">
  <div class="col-lg-6">
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Zu erledigen</h3></div>
      <div class="list-group list-group-flush">
        <?php foreach ($todo as [$t, $txt, $link]): ?><a href="<?= $h($link) ?>" class="list-group-item list-group-item-action"><span class="badge bg-<?= $t ?> me-2">!</span><?= $h($txt) ?></a><?php endforeach; ?>
        <?php if (!$todo): ?><div class="list-group-item text-success">Alles erledigt ✓</div><?php endif; ?>
      </div>
    </div>
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Jahreslauf <?= $jahr ?></h3></div>
      <div class="list-group list-group-flush">
        <?php foreach ($termine as [$d, $txt]): $vorbei = $d < $heute; ?>
          <div class="list-group-item d-flex gap-3 <?= $vorbei ? 'text-muted' : '' ?>"><strong style="width:60px"><?= date('d.m.', strtotime($d)) ?></strong><span><?= $h($txt) ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card mb-3"><div class="card-header"><h3 class="card-title">Mitglieder nach Art (<?= $jahr ?>)</h3></div>
      <table class="table card-table table-sm"><tbody>
        <?php foreach ($arten as $k => $a): if (empty($proArt[$k])) continue; ?>
          <tr><td><a href="mitglieder.php?art=<?= $h($k) ?>"><?= $h($a['name']) ?></a></td><td class="text-end"><?= (int)$proArt[$k] ?></td><td style="width:45%"><div class="progress progress-sm"><div class="progress-bar" style="width:<?= round($proArt[$k] / max(1, $aktiv) * 100) ?>%;background:var(--kh)"></div></div></td></tr>
        <?php endforeach; ?>
      </tbody></table>
    </div>
    <?php if ($kuendigungen): ?>
    <div class="card"><div class="card-header"><h3 class="card-title">Laufende Kündigungen</h3></div><div class="list-group list-group-flush">
      <?php foreach ($kuendigungen as $m): ?><a class="list-group-item list-group-item-action" href="mitglieder.php?id=<?= (int)$m['member_id'] ?>"><?= $h($m['name']) ?> <span class="text-muted">zum <?= vv_d($m['austritt']) ?></span></a><?php endforeach; ?>
    </div></div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
