<?php
/**
 * Vereinsverwaltung – Listen & Meldungen: Verbandsmeldung (Alter × Geschlecht), Stimmberechtigte MV,
 * Geburtstage, Jubiläen, Ein-/Austritte, Ehrenmitglieder, fehlende Mandate/Geburtsdaten. Alle als CSV.
 */
require_once __DIR__ . '/../../../api/lib/verein.php';

function vv_listen_daten(string $liste, int $jahr): array {
    $arten = vv_arten();
    $alle = vv_mitglieder();
    $stich = "$jahr-01-01";
    $kopf = []; $zeilen = [];
    $aktiv = array_filter($alle, function ($m) use ($jahr, $arten) {
        [$a] = vv_effektive_art($m, $jahr, $arten);
        return vv_mitglied_im_jahr($m, $jahr) && !empty($arten[$a]['ist_mitglied']);
    });
    switch ($liste) {
        case 'verband':
            $gruppen = [[0, 6], [7, 14], [15, 18], [19, 26], [27, 40], [41, 60], [61, 200]];
            $kopf = ['Altersgruppe', 'männlich', 'weiblich', 'divers/unbekannt', 'gesamt'];
            $t = [];
            foreach ($aktiv as $m) {
                $alt = vv_alter($m['geburtsdatum'] ?? null, $stich);
                $g = 'unbekannt';
                if ($alt !== null) foreach ($gruppen as [$v, $b]) if ($alt >= $v && $alt <= $b) { $g = $b >= 200 ? "ab $v" : "{$v}–{$b}"; break; }
                $s = match ($m['geschlecht'] ?? null) { 'm' => 1, 'w' => 2, default => 3 };
                $t[$g] ??= [$g, 0, 0, 0, 0];
                $t[$g][$s]++; $t[$g][4]++;
            }
            $ord = array_merge(array_map(fn($x) => $x[1] >= 200 ? "ab {$x[0]}" : "{$x[0]}–{$x[1]}", $gruppen), ['unbekannt']);
            foreach ($ord as $o) if (isset($t[$o])) $zeilen[] = $t[$o];
            $sum = ['Summe', 0, 0, 0, 0];
            foreach ($zeilen as $z) for ($i = 1; $i <= 4; $i++) $sum[$i] += $z[$i];
            $zeilen[] = $sum;
            break;
        case 'stimmrecht':
            $kopf = ['Nr.', 'Name', 'Mitgliedsart', 'Alter', 'Stimmrecht', 'Unterschrift'];
            foreach ($aktiv as $m) {
                [$a] = vv_effektive_art($m, (int)date('Y'), $arten);
                $alt = vv_alter($m['geburtsdatum'] ?? null, date('Y-m-d'));
                $sr = $arten[$a]['stimmrecht'] ?? 'nein';
                $ja = $sr === 'ja' || ($sr === 'ab16' && $alt !== null && $alt >= 16);
                $zeilen[] = [$m['membership_no'], $m['last_name'] . ', ' . $m['first_name'], $arten[$a]['name'] ?? $a, $alt, $ja ? 'ja' : ($sr === 'ab16' ? 'über gesetzl. Vertreter' : 'nein (Rede-/Antragsrecht)'), ''];
            }
            usort($zeilen, fn($a, $b) => strcmp($a[1], $b[1]));
            break;
        case 'geburtstage':
            $kopf = ['Datum', 'Name', 'wird', 'rund'];
            foreach ($aktiv as $m) {
                if (empty($m['geburtsdatum'])) continue;
                $wird = $jahr - (int)substr($m['geburtsdatum'], 0, 4);
                $zeilen[] = [date('d.m.', strtotime($m['geburtsdatum'])), $m['name'], $wird, ($wird >= 18 && $wird % 10 === 0) || $wird === 18 ? 'ja' : '', substr($m['geburtsdatum'], 5)];
            }
            usort($zeilen, fn($a, $b) => strcmp($a[4], $b[4]));
            $zeilen = array_map(fn($z) => array_slice($z, 0, 4), $zeilen);
            break;
        case 'jubilaeen':
            $kopf = ['Name', 'Eintritt', 'Jahre Mitglied', 'Ehrungen bisher'];
            foreach ($aktiv as $m) {
                if (empty($m['eintritt'])) continue;
                $j = $jahr - (int)substr($m['eintritt'], 0, 4);
                if (in_array($j, [10, 25, 40, 50, 60, 70], true)) $zeilen[] = [$m['name'], vv_d($m['eintritt']), $j, $m['ehrungen'] ?? ''];
            }
            usort($zeilen, fn($a, $b) => $b[2] <=> $a[2]);
            break;
        case 'bewegung':
            $kopf = ['Name', 'Eintritt', 'Austritt', 'Kündigung eingegangen', 'Grund'];
            foreach ($alle as $m) {
                $ein = !empty($m['eintritt']) && substr($m['eintritt'], 0, 4) == $jahr;
                $aus = !empty($m['austritt']) && substr($m['austritt'], 0, 4) == $jahr;
                if ($ein || $aus) $zeilen[] = [$m['name'], vv_d($m['eintritt'] ?? null), vv_d($m['austritt'] ?? null), vv_d($m['kuendigung_eingang'] ?? null), $m['austritt_grund'] ?? ''];
            }
            break;
        case 'ehren':
            $kopf = ['Name', 'Mitgliedsart', 'Eintritt', 'Ehrungen'];
            foreach ($aktiv as $m) if (($m['art'] ?? '') === 'ehren' || !empty($m['ehrungen'])) $zeilen[] = [$m['name'], $arten[$m['art']]['name'] ?? $m['art'], vv_d($m['eintritt'] ?? null), $m['ehrungen'] ?? ''];
            break;
        case 'datenluecken':
            $kopf = ['Name', 'fehlt'];
            foreach ($aktiv as $m) {
                $f = [];
                if (empty($m['geburtsdatum'])) $f[] = 'Geburtsdatum';
                if (empty($m['geschlecht'])) $f[] = 'Geschlecht';
                if (empty($m['strasse']) || empty($m['ort'])) $f[] = 'Adresse';
                if (empty($m['email'])) $f[] = 'E-Mail';
                if (($m['zahlungsart'] ?? '') === 'lastschrift' && empty($m['familie_id']) && (empty($m['iban']) || empty($m['mandat_datum']))) $f[] = 'SEPA-Mandat';
                if (($m['art'] ?? '') === 'ermaessigt' && (empty($m['nachweis_bis']) || $m['nachweis_bis'] < date('Y-m-d'))) $f[] = 'Ermäßigungsnachweis';
                if ($f) $zeilen[] = [$m['name'], implode(', ', $f)];
            }
            break;
    }
    return [$kopf, $zeilen];
}

$listen = [
    'verband' => ['Verbandsmeldung', 'Bestand nach Altersgruppe und Geschlecht zum 1.1. (für KVBW/BSB/DKV-Meldung)'],
    'stimmrecht' => ['Stimmberechtigte MV', 'Anwesenheits-/Stimmliste für die Mitgliederversammlung'],
    'geburtstage' => ['Geburtstage', 'alle Geburtstage im Jahr, runde markiert'],
    'jubilaeen' => ['Jubiläen', 'Mitglieder mit 10/25/40/50/60/70 Jahren Mitgliedschaft im Jahr'],
    'bewegung' => ['Ein- und Austritte', 'Mitgliederbewegung im Jahr'],
    'ehren' => ['Ehrenmitglieder & Ehrungen', ''],
    'datenluecken' => ['Datenlücken', 'fehlende Geburtsdaten, Adressen, Mandate, Nachweise'],
];
$liste = array_key_exists($_GET['l'] ?? '', $listen) ? $_GET['l'] : 'verband';
$jahr = (int)($_GET['jahr'] ?? date('Y'));

if (($_GET['export'] ?? '') === 'csv') {
    require_once __DIR__ . '/_init_export.php';
    [$k, $z] = vv_listen_daten($liste, $jahr);
    vv_csv_senden("$liste-$jahr.csv", $k, $z);
}

$pageTitle = 'Listen & Meldungen';
require_once __DIR__ . '/_init.php';
[$kopf, $zeilen] = vv_listen_daten($liste, $jahr);
?>
<div class="row row-cards">
<div class="col-lg-3">
  <div class="list-group">
    <?php foreach ($listen as $k => [$t, $d]): ?>
      <a href="?l=<?= $k ?>&jahr=<?= $jahr ?>" class="list-group-item list-group-item-action <?= $k === $liste ? 'active' : '' ?>"><?= $h($t) ?></a>
    <?php endforeach; ?>
  </div>
</div>
<div class="col-lg-9">
  <div class="card">
    <div class="card-header">
      <div><h3 class="card-title"><?= $h($listen[$liste][0]) ?> <?= $jahr ?></h3><div class="text-muted small"><?= $h($listen[$liste][1]) ?></div></div>
      <div class="card-actions d-flex gap-2">
        <form><input type="hidden" name="l" value="<?= $h($liste) ?>"><select name="jahr" class="form-select form-select-sm" onchange="this.form.submit()"><?php for ($j = (int)date('Y') + 1; $j >= (int)date('Y') - 5; $j--): ?><option <?= $j === $jahr ? 'selected' : '' ?>><?= $j ?></option><?php endfor; ?></select></form>
        <a class="btn btn-sm" href="?l=<?= $h($liste) ?>&jahr=<?= $jahr ?>&export=csv">CSV</a>
        <button class="btn btn-sm" onclick="print()">Drucken</button>
      </div>
    </div>
    <div class="table-responsive"><table class="table card-table table-sm">
      <thead><tr><?php foreach ($kopf as $k): ?><th><?= $h($k) ?></th><?php endforeach; ?></tr></thead>
      <tbody><?php foreach ($zeilen as $z): ?><tr><?php foreach ($z as $v): ?><td><?= $h($v) ?></td><?php endforeach; ?></tr><?php endforeach; ?>
      <?php if (!$zeilen): ?><tr><td colspan="<?= count($kopf) ?>" class="text-muted">Keine Einträge.</td></tr><?php endif; ?></tbody>
    </table></div>
    <div class="card-footer text-muted small"><?= count($zeilen) ?> Zeilen</div>
  </div>
</div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php';
