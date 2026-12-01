<?php
/**
 * Medienarchiv (Vorstand): Ordner verwalten, Sammelordner anlegen/schließen,
 * Dateien ansehen, einzeln/ausgewählt/komplett herunterladen, löschen, Verwendung vermerken.
 * Dateien/ZIP kommen über api/medien/datei.php bzw. api/medien/zip.php (gleiche Rechteprüfung).
 */
$pageTitle = 'Medienarchiv';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';
require_once __DIR__ . '/../../../api/lib/medien.php';

medien_tabellen();
$uid  = (int)$_SESSION['user_id'];
$csrf = csrf_token();
$msg = null; $fehler = null;
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$gruppen = medien_trainingsgruppen();
$gruppenNamen = array_column($gruppen, 'name', 'id');

// ── Aktionen ──────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['_csrf'] ?? ''))) {
        $fehler = 'Sitzung abgelaufen – bitte Seite neu laden.';
    } else {
        $aktion = $_POST['aktion'] ?? '';
        $oid = (int)($_POST['ordner_id'] ?? 0);
        try {
            if ($aktion === 'sammel_anlegen') {
                $titel = trim($_POST['titel'] ?? '');
                if (mb_strlen($titel) < 3) throw new RuntimeException('Bitte einen Titel angeben.');
                $gid = (int)($_POST['gruppe_id'] ?? 0) ?: null;
                if ($gid && !isset($gruppenNamen[$gid])) $gid = null;
                $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['datum'] ?? '') ? $_POST['datum'] : null;
                $bis   = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['sichtbar_bis'] ?? '') ? $_POST['sichtbar_bis'] : null;
                $pdo->prepare("INSERT INTO medien_ordner (typ, titel, datum, beschreibung, gruppe_id, sichtbar_bis, erstellt_von) VALUES ('sammel', ?, ?, ?, ?, ?, ?)")
                    ->execute([mb_substr($titel, 0, 150), $datum, trim($_POST['beschreibung'] ?? '') ?: null, $gid, $bis, $uid]);
                $neu = (int)$pdo->lastInsertId();
                audit_log('medien_ordner_anlegen', 'medien_ordner', $neu, ['typ' => 'sammel', 'titel' => $titel, 'gruppe_id' => $gid]);
                $n = 0;
                if (!empty($_POST['push'])) {
                    require_once __DIR__ . '/../../../api/lib/push.php';
                    if ($gid) { $st = $pdo->prepare("SELECT user_id FROM bekannte_nutzer_gruppen WHERE gruppe_id = ?"); $st->execute([$gid]); }
                    else      { $st = $pdo->query("SELECT user_id FROM bekannte_nutzer WHERE COALESCE(aktiv,1) = 1"); }
                    $empf = array_values(array_diff(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)), [$uid]));
                    if ($empf) send_push('📷 Bilder gesucht: ' . $titel, 'Hast du Fotos oder Videos? Lade sie in den Sammelordner hoch.', '#/medien?ordner=' . $neu, null, null, $empf);
                    $n = count($empf);
                }
                $msg = 'Sammelordner „' . $titel . '“ angelegt' . ($n ? " · $n Mitglieder per Push informiert" : '') . '.';
            } elseif ($aktion === 'offen' && $oid) {
                $o = medien_ordner($oid);
                if ($o && $o['typ'] === 'sammel') {
                    $neuOffen = !empty($_POST['offen']) ? 1 : 0;
                    $pdo->prepare("UPDATE medien_ordner SET offen = ? WHERE id = ?")->execute([$neuOffen, $oid]);
                    audit_log($neuOffen ? 'medien_ordner_oeffnen' : 'medien_ordner_schliessen', 'medien_ordner', $oid, ['titel' => $o['titel']]);
                    $msg = '„' . $o['titel'] . '“ ' . ($neuOffen ? 'wieder geöffnet.' : 'geschlossen – für Mitglieder nicht mehr sichtbar.');
                }
            } elseif ($aktion === 'sichtbar_bis' && $oid) {
                $o = medien_ordner($oid);
                if ($o && $o['typ'] === 'sammel') {
                    $bis = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['sichtbar_bis'] ?? '') ? $_POST['sichtbar_bis'] : null;
                    $pdo->prepare("UPDATE medien_ordner SET sichtbar_bis = ? WHERE id = ?")->execute([$bis, $oid]);
                    audit_log('medien_ordner_sichtbar_bis', 'medien_ordner', $oid, ['titel' => $o['titel'], 'bis' => $bis]);
                    $msg = $bis ? 'Sichtbar für Mitglieder bis ' . date('d.m.Y', strtotime($bis)) . '.' : 'Sichtbarkeit ohne Enddatum.';
                }
            } elseif ($aktion === 'ordner_loeschen' && $oid) {
                $o = medien_ordner($oid);
                if ($o) {
                    $n = medien_ordner_loeschen($oid);
                    audit_log('medien_ordner_loeschen', 'medien_ordner', $oid, ['titel' => $o['titel'], 'dateien' => $n, 'vorstand' => true]);
                    $msg = 'Ordner „' . $o['titel'] . "“ mit $n Dateien gelöscht.";
                    $_GET['ordner'] = null;
                }
            } elseif (in_array($aktion, ['dateien_loeschen', 'verwendung'], true)) {
                $ids = array_values(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))));
                if (!$ids) throw new RuntimeException('Keine Dateien ausgewählt.');
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $st = $pdo->prepare("SELECT * FROM medien_dateien WHERE id IN ($ph)");
                $st->execute($ids);
                $dateien = $st->fetchAll(PDO::FETCH_ASSOC);
                if ($aktion === 'dateien_loeschen') {
                    foreach ($dateien as $d) {
                        medien_datei_loeschen($d);
                        audit_log('medien_datei_loeschen', 'medien_dateien', (int)$d['id'], ['name' => $d['original_name'], 'vorstand' => true]);
                    }
                    $msg = count($dateien) . ' Datei(en) gelöscht.';
                } else {
                    $kanal = $_POST['kanal'] ?? '';
                    $beschr = trim($_POST['beschreibung'] ?? '');
                    if (!isset(MEDIEN_VERWENDUNG[$kanal]) || mb_strlen($beschr) < 3) throw new RuntimeException('Bitte Kanal und eine kurze Beschreibung angeben.');
                    $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['verwendet_am'] ?? '') ? $_POST['verwendet_am'] : date('Y-m-d');
                    $link = preg_match('#^https?://#i', trim($_POST['link'] ?? '')) ? mb_substr(trim($_POST['link']), 0, 500) : null;
                    $r = medien_verwendung_erfassen($dateien, $kanal, $beschr, $datum, $link, !empty($_POST['benachrichtigen']), $uid);
                    audit_log('medien_verwendung', 'medien_dateien', null, ['ids' => array_column($dateien, 'id'), 'kanal' => $kanal, 'beschreibung' => $beschr]);
                    $msg = "Verwendung bei {$r['erfasst']} Datei(en) vermerkt" . ($r['benachrichtigt'] ? " · {$r['benachrichtigt']} Person(en) informiert" : '') . '.';
                }
            }
        } catch (RuntimeException $e) { $fehler = $e->getMessage(); }
    }
}

$namen = array_column($pdo->query("SELECT user_id, name FROM bekannte_nutzer")->fetchAll(PDO::FETCH_ASSOC), 'name', 'user_id');
$oid = (int)($_GET['ordner'] ?? 0);
$ordner = $oid ? medien_ordner($oid) : null;
?>
<?php if ($msg): ?><div class="alert alert-success"><?= $h($msg) ?></div><?php endif; ?>
<?php if ($fehler): ?><div class="alert alert-danger"><?= $h($fehler) ?></div><?php endif; ?>
<style>
  .md-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(170px,1fr)); gap:12px; }
  .md-item { border:1px solid #e6e7e9; border-radius:8px; overflow:hidden; background:#fff; position:relative; }
  .md-item img, .md-item .ph { width:100%; aspect-ratio:1; object-fit:cover; display:block; background:#f1f3f5; }
  .md-item .ph { display:flex; align-items:center; justify-content:center; font-size:2rem; }
  .md-item .sel { position:absolute; top:6px; left:6px; transform:scale(1.3); }
  .md-item .meta { padding:6px 8px; font-size:.75rem; line-height:1.35; }
  .md-item.checked { outline:3px solid var(--kh); }
  .md-badge { position:absolute; top:6px; right:6px; }
</style>

<?php if (!$ordner): ?>
<?php
  $filterTyp = $_GET['typ'] ?? '';
  $filterQ   = trim($_GET['q'] ?? '');
  $rows = $pdo->query("
      SELECT o.*,
             (SELECT COUNT(*) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS anzahl,
             (SELECT COALESCE(SUM(groesse),0) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS bytes,
             (SELECT COUNT(DISTINCT user_id) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS personen,
             (SELECT MAX(fertig_am) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS letzter
      FROM medien_ordner o
      ORDER BY (o.typ = 'sammel' AND o.offen = 1) DESC, COALESCE(o.datum, DATE(o.created_at)) DESC, o.id DESC
  ")->fetchAll(PDO::FETCH_ASSOC);
  $rows = array_values(array_filter($rows, function ($o) use ($filterTyp, $filterQ, $namen) {
      if ($filterTyp === 'sammel' && $o['typ'] !== 'sammel') return false;
      if ($filterTyp === 'eigen' && $o['typ'] !== 'eigen') return false;
      if ($filterTyp === 'geschlossen' && !($o['typ'] === 'sammel' && !$o['offen'])) return false;
      if ($filterQ !== '' && mb_stripos($o['titel'] . ' ' . ($namen[$o['erstellt_von']] ?? ''), $filterQ) === false) return false;
      return true;
  }));
  $gesamt = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(groesse),0) AS b FROM medien_dateien WHERE status = 'fertig'")->fetch(PDO::FETCH_ASSOC);
  $frei = @disk_free_space(medien_basis());
  $offen = $pdo->query("SELECT COUNT(*) FROM medien_dateien WHERE status = 'upload'")->fetchColumn();
?>
<div class="row row-cards mb-3">
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="h2 mb-0"><?= (int)$gesamt['n'] ?></div><div class="text-muted">Dateien im Archiv</div></div></div></div>
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="h2 mb-0"><?= $h(medien_groesse_text((float)$gesamt['b'])) ?></div><div class="text-muted">belegt</div></div></div></div>
  <div class="col-sm-4"><div class="card card-sm"><div class="card-body"><div class="h2 mb-0"><?= $frei !== false ? $h(medien_groesse_text((float)$frei)) : '–' ?></div><div class="text-muted">frei laut Server (Paket-Kontingent separat beachten)<?= $offen ? ' · ' . (int)$offen . ' Uploads laufen' : '' ?></div>
    <div class="text-muted small">Ablage: <?= str_contains(medien_basis(), '/uploads/medien') ? 'uploads/medien (im Webroot, per .htaccess gesperrt)' : 'außerhalb des Webroots' ?></div></div></div></div>
</div>

<div class="card mb-3">
  <div class="card-header"><h3 class="card-title">Neuer Sammelordner</h3></div>
  <div class="card-body">
    <form method="post" class="row g-2 align-items-end">
      <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="sammel_anlegen">
      <div class="col-md-4"><label class="form-label">Titel *</label><input name="titel" class="form-control" required maxlength="150" placeholder="z.B. Ausfahrt Walensee, Sommerfest 2026"></div>
      <div class="col-md-2"><label class="form-label">Datum</label><input type="date" name="datum" class="form-control"></div>
      <div class="col-md-3"><label class="form-label">Sichtbar für</label>
        <select name="gruppe_id" class="form-select"><option value="">Alle Mitglieder</option>
          <?php foreach ($gruppen as $g): ?><option value="<?= (int)$g['id'] ?>">Trainingsgruppe: <?= $h($g['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-md-3"><label class="form-check"><input type="checkbox" name="push" value="1" class="form-check-input" checked><span class="form-check-label">per Push informieren</span></label></div>
      <div class="col-md-3"><label class="form-label">Sichtbar für Mitglieder bis (optional)</label><input type="date" name="sichtbar_bis" class="form-control" min="<?= date('Y-m-d') ?>"></div>
      <div class="col-md-9 text-muted small" style="padding-top:28px">Danach können Mitglieder nichts mehr ablegen und sehen den Ordner nicht mehr. Vorstand: in der App noch <?= MEDIEN_VORSTAND_NACHLAUF ?> Tage, hier immer.</div>
      <div class="col-12"><label class="form-label">Beschreibung (optional)</label><input name="beschreibung" class="form-control" placeholder="z.B. Bitte besonders Gruppenfotos und Bilder auf dem Wasser"></div>
      <div class="col-12"><button class="btn" style="background:var(--kh);color:#fff">Sammelordner anlegen</button></div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-header">
    <h3 class="card-title">Ordner</h3>
    <form class="ms-auto d-flex gap-2" method="get">
      <select name="typ" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">Alle</option>
        <option value="sammel" <?= $filterTyp === 'sammel' ? 'selected' : '' ?>>Sammelordner</option>
        <option value="geschlossen" <?= $filterTyp === 'geschlossen' ? 'selected' : '' ?>>Geschlossene</option>
        <option value="eigen" <?= $filterTyp === 'eigen' ? 'selected' : '' ?>>Ordner von Mitgliedern</option>
      </select>
      <input name="q" class="form-control form-control-sm" placeholder="Suche Titel/Person" value="<?= $h($filterQ) ?>">
    </form>
  </div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Ordner</th><th>Datum</th><th>Angelegt von</th><th>Dateien</th><th>Größe</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $o): ?>
        <tr>
          <td><a href="?ordner=<?= (int)$o['id'] ?>"><strong><?= $h($o['titel']) ?></strong></a><br>
            <span class="text-muted small"><?= $o['typ'] === 'sammel' ? '👥 Sammelordner · ' . $h($o['gruppe_id'] ? 'Gruppe ' . ($gruppenNamen[$o['gruppe_id']] ?? '?') : 'alle Mitglieder') : '📁 Eigener Ordner' ?></span></td>
          <td class="text-muted"><?= $o['datum'] ? date('d.m.Y', strtotime($o['datum'])) : '–' ?></td>
          <td><?= $h($namen[$o['erstellt_von']] ?? '?') ?></td>
          <td><?= (int)$o['anzahl'] ?><?= $o['personen'] > 1 ? ' <span class="text-muted small">von ' . (int)$o['personen'] . ' Pers.</span>' : '' ?></td>
          <td class="text-muted"><?= $h(medien_groesse_text((float)$o['bytes'])) ?></td>
          <td><?php if ($o['typ'] === 'sammel'): ?>
              <?php if (!$o['offen']): ?><span class="badge bg-secondary">geschlossen</span>
              <?php elseif (medien_abgelaufen($o)): ?><span class="badge bg-warning">abgelaufen</span>
              <?php else: ?><span class="badge bg-success">offen</span><?php endif; ?>
              <?php if ($o['sichtbar_bis']): ?><div class="small text-muted">bis <?= date('d.m.Y', strtotime($o['sichtbar_bis'])) ?></div><?php endif; ?>
            <?php endif; ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm" href="?ordner=<?= (int)$o['id'] ?>">Öffnen</a>
            <?php if ($o['anzahl']): ?><a class="btn btn-sm" href="../../../api/medien/zip.php?ordner=<?= (int)$o['id'] ?>">⬇ ZIP</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="7" class="text-muted text-center py-4">Noch keine Ordner.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php else: ?>
<?php
  $st = $pdo->prepare("SELECT * FROM medien_dateien WHERE ordner_id = ? AND status = 'fertig' ORDER BY user_id, COALESCE(datei_datum, fertig_am), id");
  $st->execute([$oid]);
  $dateien = $st->fetchAll(PDO::FETCH_ASSOC);
  $st = $pdo->prepare("SELECT b.*, (SELECT COUNT(*) FROM medien_dateien d WHERE d.beitrag_id = b.id AND d.status = 'fertig') AS anzahl,
                              (SELECT MIN(fertig_am) FROM medien_dateien d WHERE d.beitrag_id = b.id AND d.status = 'fertig') AS erster,
                              (SELECT MAX(fertig_am) FROM medien_dateien d WHERE d.beitrag_id = b.id AND d.status = 'fertig') AS letzter
                       FROM medien_beitraege b WHERE b.ordner_id = ? ORDER BY b.created_at");
  $st->execute([$oid]);
  $beitraege = $st->fetchAll(PDO::FETCH_ASSOC);
  $verw = [];
  if ($dateien) {
      $ph = implode(',', array_fill(0, count($dateien), '?'));
      $st = $pdo->prepare("SELECT * FROM medien_verwendungen WHERE datei_id IN ($ph) ORDER BY verwendet_am");
      $st->execute(array_column($dateien, 'id'));
      foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $v) $verw[(int)$v['datei_id']][] = $v;
  }
  $beitragVon = array_column($beitraege, null, 'id');
  $api = '../../../api/medien/';
  $o = $ordner;
?>
<div class="mb-3"><a href="medien.php">← Alle Ordner</a></div>
<div class="card mb-3">
  <div class="card-body">
    <div class="d-flex flex-wrap gap-3 align-items-start">
      <div class="flex-fill">
        <h2 class="mb-1"><?= $o['typ'] === 'sammel' ? '👥' : '📁' ?> <?= $h($o['titel']) ?></h2>
        <div class="text-muted">
          <?= $o['datum'] ? date('d.m.Y', strtotime($o['datum'])) . ' · ' : '' ?>
          <?= $o['typ'] === 'sammel' ? 'Sammelordner für ' . $h($o['gruppe_id'] ? 'Trainingsgruppe ' . ($gruppenNamen[$o['gruppe_id']] ?? '?') : 'alle Mitglieder') : 'Eigener Ordner' ?>
          · angelegt von <?= $h($namen[$o['erstellt_von']] ?? '?') ?> am <?= date('d.m.Y H:i', strtotime($o['created_at'])) ?>
          <?php if ($o['typ'] === 'sammel'): ?> · <span class="badge <?= !$o['offen'] ? 'bg-secondary' : (medien_abgelaufen($o) ? 'bg-warning' : 'bg-success') ?>"><?= !$o['offen'] ? 'geschlossen' : (medien_abgelaufen($o) ? 'abgelaufen' : 'offen') ?></span><?php endif; ?>
        </div>
        <?php if ($o['typ'] === 'sammel'): ?>
          <form method="post" class="d-flex gap-2 align-items-center mt-2">
            <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="sichtbar_bis"><input type="hidden" name="ordner_id" value="<?= $oid ?>">
            <span class="small text-muted">Sichtbar für Mitglieder bis</span>
            <input type="date" name="sichtbar_bis" class="form-control form-control-sm" style="width:160px" value="<?= $h($o['sichtbar_bis'] ?? '') ?>">
            <button class="btn btn-sm">Speichern</button>
            <span class="small text-muted">(leer = unbegrenzt)</span>
          </form>
        <?php endif; ?>
        <?php if ($o['beschreibung']): ?><p class="mt-2 mb-0"><?= nl2br($h($o['beschreibung'])) ?></p><?php endif; ?>
      </div>
      <div class="d-flex gap-2 flex-wrap">
        <?php if ($dateien): ?><a class="btn" href="<?= $api ?>zip.php?ordner=<?= $oid ?>">⬇ Ganzen Ordner (ZIP)</a><?php endif; ?>
        <?php if ($o['typ'] === 'sammel'): ?>
          <form method="post"><input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="offen">
            <input type="hidden" name="ordner_id" value="<?= $oid ?>"><input type="hidden" name="offen" value="<?= $o['offen'] ? '' : '1' ?>">
            <button class="btn"><?= $o['offen'] ? '🔒 Schließen' : '🔓 Wieder öffnen' ?></button></form>
        <?php endif; ?>
        <form method="post" onsubmit="return confirm('Ordner „<?= $h(addslashes($o['titel'])) ?>“ mit <?= count($dateien) ?> Dateien endgültig löschen?')">
          <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>"><input type="hidden" name="aktion" value="ordner_loeschen"><input type="hidden" name="ordner_id" value="<?= $oid ?>">
          <button class="btn btn-outline-danger">🗑 Ordner löschen</button></form>
      </div>
    </div>
  </div>
</div>

<?php if ($beitraege): ?>
<div class="card mb-3">
  <div class="card-header"><h3 class="card-title">Beiträge</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Person</th><th>Freigabe</th><th>Kommentar</th><th>Dateien</th><th>Hochgeladen</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($beitraege as $b): ?>
        <tr>
          <td><strong><?= $h($namen[$b['user_id']] ?? '?') ?></strong></td>
          <td><?php foreach (medien_verwendung_liste($b['verwendung']) as $v): ?><span class="badge bg-blue-lt me-1"><?= $h(MEDIEN_VERWENDUNG[$v] ?? $v) ?></span><?php endforeach; ?></td>
          <td class="small" style="max-width:320px;white-space:pre-line"><?= $h($b['kommentar'] ?? '') ?></td>
          <td><?= (int)$b['anzahl'] ?></td>
          <td class="small text-muted"><?= $b['erster'] ? date('d.m.Y H:i', strtotime($b['erster'])) . ($b['letzter'] !== $b['erster'] ? ' – ' . date('d.m.Y H:i', strtotime($b['letzter'])) : '') : '–' ?></td>
          <td class="text-end"><?php if ($b['anzahl']): ?><a class="btn btn-sm" href="<?= $api ?>zip.php?ordner=<?= $oid ?>&user=<?= (int)$b['user_id'] ?>">⬇ ZIP</a><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<form method="post" id="md-form">
  <input type="hidden" name="_csrf" value="<?= $h($csrf) ?>">
  <input type="hidden" name="aktion" id="md-aktion" value="">
  <div class="card">
    <div class="card-header flex-wrap gap-2">
      <h3 class="card-title"><?= count($dateien) ?> Dateien</h3>
      <div class="ms-auto d-flex gap-2 flex-wrap align-items-center">
        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="md-alle"><span class="form-check-label">Alle auswählen</span></label>
        <span class="text-muted small" id="md-count">0 ausgewählt</span>
        <button type="button" class="btn btn-sm" id="md-zip" disabled>⬇ Ausgewählte (ZIP)</button>
        <button type="button" class="btn btn-sm" id="md-verw" disabled>📣 Verwendet …</button>
        <button type="button" class="btn btn-sm btn-outline-danger" id="md-del" disabled>🗑 Löschen</button>
      </div>
    </div>
    <div class="card-body border-bottom" id="md-verw-box" hidden>
      <div class="row g-2 align-items-end">
        <div class="col-md-2"><label class="form-label">Wo?</label>
          <select name="kanal" class="form-select"><?php foreach (MEDIEN_VERWENDUNG as $k => $l): ?><option value="<?= $k ?>"><?= $h($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><label class="form-label">Was?</label><input name="beschreibung" class="form-control" placeholder="z.B. Bericht Walensee, Südkurier 20.10."></div>
        <div class="col-md-2"><label class="form-label">Wann?</label><input type="date" name="verwendet_am" class="form-control" value="<?= date('Y-m-d') ?>"></div>
        <div class="col-md-2"><label class="form-label">Link</label><input name="link" class="form-control" placeholder="https://…"></div>
        <div class="col-md-2"><label class="form-check"><input type="checkbox" name="benachrichtigen" value="1" class="form-check-input" checked><span class="form-check-label">Person informieren</span></label></div>
        <div class="col-12"><button type="button" class="btn" id="md-verw-ok" style="background:var(--kh);color:#fff">Verwendung speichern</button></div>
      </div>
    </div>
    <div class="card-body">
      <div class="md-grid">
      <?php foreach ($dateien as $d): $v = $verw[(int)$d['id']] ?? []; $wer = $namen[$d['user_id']] ?? '?'; ?>
        <div class="md-item">
          <input type="checkbox" class="sel form-check-input" name="ids[]" value="<?= (int)$d['id'] ?>">
          <a href="<?= $api ?>datei.php?id=<?= (int)$d['id'] ?>" target="_blank" rel="noopener" title="Original ansehen">
            <?php if ($d['thumb_pfad']): ?><img src="<?= $api ?>datei.php?id=<?= (int)$d['id'] ?>&art=thumb" loading="lazy" alt="">
            <?php else: ?><div class="ph"><?= $d['typ'] === 'video' ? '🎬' : '🖼' ?></div><?php endif; ?>
          </a>
          <?php if ($d['typ'] === 'video'): ?><span class="badge bg-dark md-badge">Video</span><?php endif; ?>
          <div class="meta">
            <div class="text-truncate" title="<?= $h($d['original_name']) ?>"><strong><?= $h($d['original_name']) ?></strong></div>
            <div><?= $h(($d['typ'] === 'video' ? 'Video: ' : 'Foto: ') . $wer) ?></div>
            <div class="text-muted">hochgeladen <?= date('d.m.Y H:i', strtotime($d['fertig_am'])) ?></div>
            <?php if ($d['datei_datum']): ?><div class="text-muted">aufgenommen <?= date('d.m.Y H:i', strtotime($d['datei_datum'])) ?></div><?php endif; ?>
            <div class="text-muted"><?= $h(medien_groesse_text((float)$d['groesse'])) ?>
              · <?= $h(implode(', ', array_map(fn($x) => MEDIEN_VERWENDUNG[$x] ?? $x, medien_verwendung_liste($beitragVon[$d['beitrag_id']]['verwendung'] ?? '')))) ?></div>
            <?php foreach ($v as $x): ?><div style="color:#1f6f3c">✓ <?= $h((MEDIEN_VERWENDUNG[$x['kanal']] ?? $x['kanal']) . ': ' . $x['beschreibung'] . ' (' . date('d.m.Y', strtotime($x['verwendet_am'])) . ')') ?></div><?php endforeach; ?>
            <a href="<?= $api ?>datei.php?id=<?= (int)$d['id'] ?>&dl=1">⬇ Original</a>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$dateien): ?><div class="text-muted">Noch keine Dateien.</div><?php endif; ?>
      </div>
    </div>
  </div>
</form>
<script>
(() => {
  const form = document.getElementById('md-form');
  const boxes = [...form.querySelectorAll('.sel')];
  const count = document.getElementById('md-count');
  const btns = ['md-zip', 'md-verw', 'md-del'].map(id => document.getElementById(id));
  const upd = () => {
    const n = boxes.filter(b => b.checked).length;
    count.textContent = n + ' ausgewählt';
    btns.forEach(b => b.disabled = !n);
    boxes.forEach(b => b.closest('.md-item').classList.toggle('checked', b.checked));
  };
  boxes.forEach(b => b.addEventListener('change', upd));
  document.getElementById('md-alle').addEventListener('change', e => { boxes.forEach(b => b.checked = e.target.checked); upd(); });
  document.getElementById('md-zip').addEventListener('click', () => {
    // Download über die API (Stream) — eigenes Formular, damit die Seite stehen bleibt
    const f = document.createElement('form');
    f.method = 'post'; f.action = '<?= $api ?>zip.php';
    f.innerHTML = '<input type="hidden" name="_csrf" value="<?= $h($csrf) ?>">' +
      boxes.filter(b => b.checked).map(b => `<input type="hidden" name="ids[]" value="${b.value}">`).join('');
    document.body.appendChild(f); f.submit(); f.remove();
  });
  document.getElementById('md-verw').addEventListener('click', () => { document.getElementById('md-verw-box').hidden = false; });
  document.getElementById('md-verw-ok').addEventListener('click', () => { document.getElementById('md-aktion').value = 'verwendung'; form.submit(); });
  document.getElementById('md-del').addEventListener('click', () => {
    const n = boxes.filter(b => b.checked).length;
    if (!confirm(n + ' Datei(en) endgültig löschen?')) return;
    document.getElementById('md-aktion').value = 'dateien_loeschen'; form.submit();
  });
})();
</script>
<?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
