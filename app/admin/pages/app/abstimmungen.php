<?php
/**
 * Abstimmungen & Fotowettbewerbe (Vorstand): anlegen/bearbeiten, Ergebnis + Beteiligung,
 * früher beenden, löschen, Fotos aus dem Wettbewerb entfernen, Ergebnis als CSV.
 * Geheime Abstimmungen: wer wie gestimmt hat, wird auch hier NICHT angezeigt (nur Zahlen).
 */
require_once __DIR__ . '/../../../api/lib/auth.php';
require_once __DIR__ . '/../../../api/lib/abstimmung.php';
require_once __DIR__ . '/../../../api/lib/medien.php';

// CSV-Export vor jeder HTML-Ausgabe
if (($_GET['csv'] ?? '') !== '') {
    session_init();
    if (empty($_SESSION['user_id']) || ($_SESSION['rolle'] ?? '') !== 'vorstand') { http_response_code(403); exit('Kein Zugriff'); }
    abst_tabellen(); medien_tabellen();
    $a = abst_laden((int)$_GET['csv']);
    if (!$a) { http_response_code(404); exit('Nicht gefunden'); }
    $v = abst_ansicht($a, (int)$_SESSION['user_id'], true, true);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="abstimmung-' . (int)$a['id'] . '.csv"');
    $out = fopen('php://output', 'w');
    // escape '' explizit — sonst Deprecated-Warnung ab PHP 8.4 (landet bei display_errors in der Datei)
    function zeile($fh, array $z): void { fputcsv($fh, $z, ';', '"', ''); }
    fwrite($out, "\xEF\xBB\xBF");
    zeile($out, [$a['titel']]);
    zeile($out, ['Beteiligung', $v['teilnehmer'] . ' von ' . $v['berechtigte']]);
    zeile($out, []);
    $zeilen = $a['typ'] === 'frage' ? $v['optionen'] : $v['beitraege'];
    zeile($out, array_merge([$a['typ'] === 'frage' ? 'Antwort' : 'Foto', 'Stimmen'], $a['oeffentlich'] ? ['Wer'] : []));
    foreach ($zeilen as $z) {
        $label = $a['typ'] === 'frage' ? $z['text'] : (($z['titel'] ?: 'ohne Titel') . ' – ' . $z['fotograf']);
        zeile($out, array_merge([$label, $z['stimmen']], $a['oeffentlich'] ? [implode(', ', $z['wer'] ?? [])] : []));
    }
    exit;
}

$pageTitle = 'Abstimmungen';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';
abst_tabellen(); medien_tabellen();
$uid = (int)$_SESSION['user_id'];
$csrf = csrf_token();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$msg = null; $fehler = null;
$gruppen = medien_trainingsgruppen();
$gruppenNamen = array_column($gruppen, 'name', 'id');
$PH = ['geplant' => ['bg-secondary', 'geplant'], 'einreichen' => ['bg-blue', 'Fotos einreichen'], 'abstimmung' => ['bg-success', 'läuft'], 'beendet' => ['bg-secondary', 'beendet']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['_csrf'] ?? ''))) {
        $fehler = 'Sitzung abgelaufen – bitte Seite neu laden.';
    } else {
        $aktion = $_POST['aktion'] ?? '';
        $id = (int)($_POST['id'] ?? 0);
        try {
            if ($aktion === 'speichern') {
                $in = $_POST;
                $in['optionen'] = preg_split('/\R/', (string)($_POST['optionen'] ?? ''));
                $neu = abst_speichern($in, $uid, $id ?: null);
                audit_log($id ? 'abstimmung_aendern' : 'abstimmung_anlegen', 'abstimmungen', $neu, ['titel' => $_POST['titel'] ?? '']);
                if (!$id) abst_pushes();
                $msg = $id ? 'Gespeichert.' : 'Angelegt.';
                $_GET['id'] = $neu; unset($_GET['neu']);
            } elseif ($aktion === 'beenden' && ($a = abst_laden($id))) {
                $pdo->prepare("UPDATE abstimmungen SET ende_at = NOW() WHERE id = ?")->execute([$id]);
                if ($a['typ'] === 'foto' && abst_phase($a) === 'einreichen') $pdo->prepare("UPDATE abstimmungen SET abstimmung_ab = NOW() - INTERVAL 1 SECOND WHERE id = ?")->execute([$id]);
                audit_log('abstimmung_beenden', 'abstimmungen', $id, ['titel' => $a['titel']]);
                $msg = 'Abstimmung beendet.';
            } elseif ($aktion === 'loeschen' && ($a = abst_laden($id))) {
                abst_loeschen($id);
                audit_log('abstimmung_loeschen', 'abstimmungen', $id, ['titel' => $a['titel']]);
                $msg = '„' . $a['titel'] . '“ gelöscht.'; $_GET['id'] = null;
            } elseif ($aktion === 'beitrag_entfernen') {
                $bid = (int)($_POST['beitrag_id'] ?? 0);
                $pdo->prepare("DELETE FROM abstimmung_stimmen WHERE abstimmung_id = ? AND beitrag_id = ?")->execute([$id, $bid]);
                $pdo->prepare("DELETE FROM abstimmung_beitraege WHERE abstimmung_id = ? AND id = ?")->execute([$id, $bid]);
                audit_log('abstimmung_beitrag_entfernen', 'abstimmungen', $id, ['beitrag_id' => $bid]);
                $msg = 'Foto aus dem Wettbewerb entfernt (Datei bleibt im Medienarchiv).';
            }
        } catch (RuntimeException $e) { $fehler = $e->getMessage(); }
    }
}

$id = (int)($_GET['id'] ?? 0);
$neuTyp = $_GET['neu'] ?? '';
$a = $id ? abst_laden($id) : null;
$bearbeiten = $a && !empty($_GET['edit']);
$dt = fn($s) => $s ? date('d.m.Y H:i', strtotime($s)) : '–';
$dl = fn($s) => $s ? str_replace(' ', 'T', substr($s, 0, 16)) : '';
?>
<?php if ($msg): ?><div class="alert alert-success"><?= $h($msg) ?></div><?php endif; ?>
<?php if ($fehler): ?><div class="alert alert-danger"><?= $h($fehler) ?></div><?php endif; ?>

<?php if ($neuTyp || $bearbeiten):
  $f = $a ?: ['typ' => $neuTyp === 'foto' ? 'foto' : 'frage', 'aenderbar' => 1, 'ergebnis_anzeigen' => 1, 'push' => 1, 'max_stimmen' => 1];
  if (!empty($_POST) && $fehler) $f = array_merge($f, $_POST);   // Eingaben nach Fehler behalten
  $foto = $f['typ'] === 'foto';
  $gesperrt = $a && abst_hat_stimmen((int)$a['id']);
  $optText = $a ? implode("\n", array_column($pdo->query("SELECT text FROM abstimmung_optionen WHERE abstimmung_id = " . (int)$a['id'] . " ORDER BY sort, id")->fetchAll(PDO::FETCH_ASSOC), 'text')) : ($_POST['optionen'] ?? '');
  $chk = function ($k, $label, $hint = '', $dis = false) use ($f, $h) {
      return '<div class="col-md-6"><input type="hidden" name="' . $k . '" value="0"><label class="form-check"><input type="checkbox" class="form-check-input" name="' . $k . '" value="1"'
           . (!empty($f[$k]) ? ' checked' : '') . ($dis ? ' disabled' : '') . '><span class="form-check-label">' . $h($label) . ($hint ? '<br><small class="text-muted">' . $h($hint) . '</small>' : '') . '</span></label></div>';
  };
  $start = $dl($f['start_at'] ?? '') ?: date('Y-m-d\TH:i');
?>
<div class="mb-3"><a href="abstimmungen.php">← Übersicht</a></div>
<div class="card">
  <div class="card-header"><h3 class="card-title"><?= $a ? 'Bearbeiten' : ($foto ? 'Neuer Fotowettbewerb' : 'Neue Abstimmung') ?></h3></div>
  <div class="card-body">
    <?php if ($gesperrt): ?><div class="alert alert-warning small">Es wurde schon abgestimmt: Antworten, öffentlich/geheim, Mehrfachwahl und Stimmenzahl sind gesperrt.</div><?php endif; ?>
    <form method="post" class="row g-3">
      <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="speichern">
      <input type="hidden" name="id" value="<?= (int)($a['id'] ?? 0) ?>"><input type="hidden" name="typ" value="<?= $h($f['typ']) ?>">
      <div class="col-12"><label class="form-label"><?= $foto ? 'Titel des Wettbewerbs' : 'Frage' ?> *</label><input name="titel" class="form-control" required maxlength="255" value="<?= $h($f['titel'] ?? '') ?>"></div>
      <div class="col-12"><label class="form-label">Erklärtext (optional)</label><textarea name="erklaerung" class="form-control" rows="3"><?= $h($f['erklaerung'] ?? '') ?></textarea></div>
      <div class="col-md-4"><label class="form-label"><?= $foto ? 'Sichtbar & Einreichen ab' : 'Start (sichtbar ab)' ?> *</label><input type="datetime-local" name="start_at" class="form-control" required value="<?= $h($start) ?>"></div>
      <?php if ($foto): ?><div class="col-md-4"><label class="form-label">Abstimmung ab (keine neuen Fotos) *</label><input type="datetime-local" name="abstimmung_ab" class="form-control" required value="<?= $h($dl($f['abstimmung_ab'] ?? '') ?: date('Y-m-d\T20:00', strtotime('+7 days'))) ?>"></div><?php endif; ?>
      <div class="col-md-4"><label class="form-label">Ende *</label><input type="datetime-local" name="ende_at" class="form-control" required value="<?= $h($dl($f['ende_at'] ?? '') ?: date('Y-m-d\T20:00', strtotime($foto ? '+14 days' : '+7 days'))) ?>"></div>
      <?php if (!$foto): ?>
        <div class="col-md-6"><label class="form-label">Antworten * <small class="text-muted">(eine pro Zeile)</small></label>
          <textarea name="optionen" class="form-control" rows="5" <?= $gesperrt ? 'readonly' : '' ?> placeholder="Ja&#10;Nein&#10;Enthaltung"><?= $h($optText) ?></textarea></div>
        <div class="col-md-6"><?= str_replace('col-md-6', '', $chk('mehrfach', 'Mehrere Antworten ankreuzbar', '', $gesperrt)) ?>
          <label class="form-label mt-2">Höchstens ankreuzbar (bei Mehrfachwahl)</label><input type="number" name="max_stimmen" min="1" max="20" class="form-control" style="width:120px" value="<?= (int)($f['max_stimmen'] ?? 2) ?>" <?= $gesperrt ? 'readonly' : '' ?>></div>
      <?php else: ?>
        <div class="col-md-4"><label class="form-label">Stimmen pro Person</label><input type="number" name="max_stimmen" min="1" max="20" class="form-control" value="<?= (int)($f['max_stimmen'] ?? 1) ?>" <?= $gesperrt ? 'readonly' : '' ?>></div>
      <?php endif; ?>
      <div class="col-md-4"><label class="form-label">Wer darf mitmachen?</label>
        <select name="gruppe_id" class="form-select"><option value="">Alle Mitglieder</option>
          <?php foreach ($gruppen as $g): ?><option value="<?= (int)$g['id'] ?>" <?= (int)($f['gruppe_id'] ?? 0) === (int)$g['id'] ? 'selected' : '' ?>>Trainingsgruppe: <?= $h($g['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-12"><div class="row">
        <?= $chk('aenderbar', 'Stimme bis zum Ende änderbar') ?>
        <?= $chk('zwischenergebnis', 'Zwischenergebnis direkt nach der eigenen Stimme') ?>
        <?= $chk('ergebnis_anzeigen', 'Ergebnis nach dem Ende für Mitglieder anzeigen', 'Aus = nur der Vorstand sieht das Ergebnis') ?>
        <?= $chk('oeffentlich', 'Öffentlich – man sieht, wer wie abgestimmt hat', 'Aus = geheim: niemand sieht es, auch nicht der Vorstand', $gesperrt) ?>
        <?php if ($foto): ?><?= $chk('fotograf_sichtbar', 'Fotografen während der Laufzeit anzeigen', 'Aus = anonym bis zum Ende') ?><?php endif; ?>
        <?= $chk('push', 'Push-Benachrichtigungen', 'Start' . ($foto ? ', Abstimmungsbeginn' : '') . ', Erinnerung 24 Std. vor Ende an Nicht-Abstimmer, Ergebnis') ?>
      </div></div>
      <div class="col-12"><button class="btn" style="background:var(--kh);color:#fff"><?= $a ? 'Speichern' : 'Anlegen' ?></button></div>
    </form>
  </div>
</div>

<?php elseif ($a):
  $v = abst_ansicht($a, $uid, true, true);
  [$cls, $lbl] = $PH[$v['phase']];
  $summe = array_sum(array_map(fn($z) => (int)$z['stimmen'], $a['typ'] === 'frage' ? $v['optionen'] : $v['beitraege']));
?>
<div class="mb-3"><a href="abstimmungen.php">← Übersicht</a></div>
<div class="card mb-3"><div class="card-body">
  <div class="d-flex flex-wrap gap-3 align-items-start">
    <div class="flex-fill">
      <h2 class="mb-1"><?= $a['typ'] === 'foto' ? '📸' : '🗳️' ?> <?= $h($a['titel']) ?> <span class="badge <?= $cls ?>"><?= $lbl ?></span></h2>
      <div class="text-muted small">
        Start <?= $dt($a['start_at']) ?><?= $a['abstimmung_ab'] ? ' · Abstimmung ab ' . $dt($a['abstimmung_ab']) : '' ?> · Ende <?= $dt($a['ende_at']) ?>
        · <?= $a['gruppe_id'] ? 'Trainingsgruppe ' . $h($gruppenNamen[$a['gruppe_id']] ?? '?') : 'alle Mitglieder' ?>
      </div>
      <div class="text-muted small mt-1">
        <?= $a['oeffentlich'] ? '👁 öffentlich' : '🔒 geheim' ?> · <?= $a['aenderbar'] ? 'Stimme änderbar' : 'Stimme endgültig' ?>
        · <?= $a['zwischenergebnis'] ? 'Zwischenergebnis nach Stimme' : 'kein Zwischenergebnis' ?> · <?= $a['ergebnis_anzeigen'] ? 'Ergebnis für Mitglieder' : 'Ergebnis nur Vorstand' ?>
        <?= $a['typ'] === 'foto' ? ' · ' . (int)$a['max_stimmen'] . ' Stimme(n) · Fotografen ' . ($a['fotograf_sichtbar'] ? 'sichtbar' : 'anonym') : ($a['mehrfach'] ? ' · Mehrfachwahl (max. ' . (int)$a['max_stimmen'] . ')' : '') ?>
      </div>
      <?php if ($a['erklaerung']): ?><p class="mt-2 mb-0"><?= nl2br($h($a['erklaerung'])) ?></p><?php endif; ?>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn" href="?id=<?= (int)$a['id'] ?>&edit=1">✏️ Bearbeiten</a>
      <a class="btn" href="?csv=<?= (int)$a['id'] ?>">⬇ Ergebnis (CSV)</a>
      <?php if ($a['medien_ordner_id']): ?><a class="btn" href="medien.php?ordner=<?= (int)$a['medien_ordner_id'] ?>">📷 Originale im Medienarchiv</a><?php endif; ?>
      <?php if ($v['phase'] !== 'beendet'): ?>
        <form method="post" onsubmit="return confirm('Abstimmung jetzt beenden?')"><input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="beenden"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn">⏹ Jetzt beenden</button></form>
      <?php endif; ?>
      <form method="post" onsubmit="return confirm('Abstimmung mit allen Stimmen löschen?')"><input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button class="btn btn-outline-danger">🗑 Löschen</button></form>
    </div>
  </div>
</div></div>

<div class="card">
  <div class="card-header"><h3 class="card-title">Ergebnis<?= $v['phase'] !== 'beendet' ? ' (Zwischenstand)' : '' ?></h3>
    <div class="ms-auto"><strong><?= (int)$v['teilnehmer'] ?></strong> von <?= (int)$v['berechtigte'] ?> haben abgestimmt
      (<?= $v['berechtigte'] ? round($v['teilnehmer'] / $v['berechtigte'] * 100) : 0 ?> %)</div></div>
  <div class="card-body">
    <?php if (!$a['oeffentlich']): ?><div class="alert alert-info small">🔒 Geheime Abstimmung – wer wie abgestimmt hat, wird nirgends angezeigt.</div><?php endif; ?>
    <?php if ($a['typ'] === 'frage'): ?>
      <?php foreach ($v['optionen'] as $o): $pct = $summe ? round($o['stimmen'] / $summe * 100) : 0; ?>
        <div class="mb-3">
          <div class="d-flex justify-content-between"><strong><?= $h($o['text']) ?></strong><span><?= (int)$o['stimmen'] ?> · <?= $pct ?> %</span></div>
          <div class="progress" style="height:8px"><div class="progress-bar" style="width:<?= $pct ?>%;background:var(--kh)"></div></div>
          <?php if ($a['oeffentlich'] && $o['wer']): ?><div class="small text-muted mt-1"><?= $h(implode(', ', $o['wer'])) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    <?php else:
      $bs = $v['beitraege']; usort($bs, fn($x, $y) => $y['stimmen'] <=> $x['stimmen']); ?>
      <div class="row row-cards">
      <?php foreach ($bs as $i => $b): ?>
        <div class="col-sm-6 col-md-4 col-lg-3"><div class="card">
          <a href="../../../api/medien/datei.php?id=<?= (int)$b['datei_id'] ?>&art=gross" target="_blank" rel="noopener"><img src="../../../api/medien/datei.php?id=<?= (int)$b['datei_id'] ?>&art=thumb" class="card-img-top" style="aspect-ratio:1;object-fit:cover" alt=""></a>
          <div class="card-body p-2 small">
            <div><strong><?= $b['stimmen'] && $i < 3 ? ['🥇', '🥈', '🥉'][$i] . ' ' : '' ?><?= $h($b['titel'] ?: 'ohne Titel') ?></strong></div>
            <div>📷 <?= $h($b['fotograf']) ?></div>
            <div><?= (int)$b['stimmen'] ?> Stimme(n)</div>
            <?php if ($a['oeffentlich'] && $b['wer']): ?><div class="text-muted"><?= $h(implode(', ', $b['wer'])) ?></div><?php endif; ?>
            <div class="mt-1"><a href="../../../api/medien/datei.php?id=<?= (int)$b['datei_id'] ?>&dl=1">⬇ Original</a></div>
            <?php if ($v['phase'] !== 'beendet'): ?>
              <form method="post" class="mt-1" onsubmit="return confirm('Foto aus dem Wettbewerb entfernen? Stimmen dafür werden gelöscht.')"><input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="beitrag_entfernen"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="beitrag_id" value="<?= (int)$b['id'] ?>"><button class="btn btn-sm btn-outline-danger">entfernen</button></form>
            <?php endif; ?>
          </div>
        </div></div>
      <?php endforeach; ?>
      <?php if (!$bs): ?><div class="text-muted">Noch keine Fotos eingereicht.</div><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php else:
  $rows = $pdo->query("SELECT a.*, (SELECT COUNT(DISTINCT user_id) FROM abstimmung_stimmen s WHERE s.abstimmung_id = a.id) AS teilnehmer,
                              (SELECT COUNT(*) FROM abstimmung_beitraege b WHERE b.abstimmung_id = a.id) AS fotos
                       FROM abstimmungen a ORDER BY a.ende_at < NOW(), a.start_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="d-flex gap-2 mb-3">
  <a class="btn" style="background:var(--kh);color:#fff" href="?neu=frage">🗳️ Neue Abstimmung</a>
  <a class="btn" href="?neu=foto">📸 Neuer Fotowettbewerb</a>
</div>
<div class="card"><div class="table-responsive">
  <table class="table table-vcenter card-table">
    <thead><tr><th>Abstimmung</th><th>Zeitraum</th><th>Für</th><th>Beteiligung</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): [$cls, $lbl] = $PH[abst_phase($r)]; ?>
      <tr>
        <td><a href="?id=<?= (int)$r['id'] ?>"><strong><?= $r['typ'] === 'foto' ? '📸' : '🗳️' ?> <?= $h($r['titel']) ?></strong></a>
          <div class="small text-muted"><?= $r['oeffentlich'] ? 'öffentlich' : 'geheim' ?><?= $r['typ'] === 'foto' ? ' · ' . (int)$r['fotos'] . ' Fotos' : '' ?></div></td>
        <td class="small text-muted"><?= $dt($r['start_at']) ?> – <?= $dt($r['ende_at']) ?></td>
        <td class="small"><?= $r['gruppe_id'] ? $h($gruppenNamen[$r['gruppe_id']] ?? 'Gruppe') : 'alle' ?></td>
        <td><?= (int)$r['teilnehmer'] ?></td>
        <td><span class="badge <?= $cls ?>"><?= $lbl ?></span></td>
        <td class="text-end"><a class="btn btn-sm" href="?id=<?= (int)$r['id'] ?>">Öffnen</a></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">Noch keine Abstimmungen.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div></div>
<?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
