<?php
$pageTitle = 'Termine & Teilnehmer';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

require_once __DIR__ . '/../../../api/lib/auth.php';

// POST: Termin absagen
$savedFor = null;
$cancelMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'termin_absagen') {
    $tid   = trim($_POST['termin_id'] ?? '');
    $tdat  = trim($_POST['termin_datum'] ?? '');
    $grund = trim($_POST['grund'] ?? '');
    if ($tid !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tdat) && mb_strlen($grund) >= 3) {
        // Absage pro (termin_id, termin_datum) — wirkt nur auf dieses Vorkommen
        $pdo->prepare("INSERT INTO termine_abgesagt
                          (termin_id, termin_datum, abgesagt_am, abgesagt_von, abgesagt_grund)
                       VALUES (?, ?, NOW(), ?, ?)
                       ON DUPLICATE KEY UPDATE
                          abgesagt_am    = NOW(),
                          abgesagt_von   = VALUES(abgesagt_von),
                          abgesagt_grund = VALUES(abgesagt_grund)")
            ->execute([$tid, $tdat, $_SESSION['user_id'] ?? 0, mb_substr($grund, 0, 500)]);

        // Push an Angemeldete + Opt-out-Trainingsgruppen-Mitglieder (für dieses Datum)
        try {
            require_once __DIR__ . '/../../../api/lib/push.php';
            $userIds = [];
            $st = $pdo->prepare("SELECT DISTINCT user_id FROM termin_anmeldungen
                                  WHERE termin_id = ? AND termin_datum = ? AND status = 'angemeldet'");
            $st->execute([$tid, $tdat]);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) $userIds[(int)$uid] = true;

            $meta = $pdo->prepare("SELECT trainingsgruppe_id, anmeldemodus FROM termine_meta WHERE termin_id_extern = ?");
            $meta->execute([$tid]);
            $metaRow = $meta->fetch(PDO::FETCH_ASSOC);
            if ($metaRow && !empty($metaRow['trainingsgruppe_id']) && $metaRow['anmeldemodus'] === 'opt_out') {
                $sg = $pdo->prepare("SELECT bng.user_id FROM bekannte_nutzer_gruppen bng
                                      JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                      LEFT JOIN training_abmeldungen ta
                                           ON ta.user_id = bng.user_id
                                          AND ta.termin_id = ?
                                          AND ta.termin_datum = ?
                                      WHERE bng.gruppe_id = ?
                                        AND COALESCE(bn.aktiv,1) = 1
                                        AND ta.user_id IS NULL");
                $sg->execute([$tid, $tdat, $metaRow['trainingsgruppe_id']]);
                foreach ($sg->fetchAll(PDO::FETCH_COLUMN) as $uid) $userIds[(int)$uid] = true;
            }

            if ($userIds) {
                send_push("⚠ Termin abgesagt", "Grund: " . mb_substr($grund, 0, 100),
                          '#/termine', null, null, array_keys($userIds));
            }
        } catch (Throwable $e) { /* fail-silent */ }

        audit_log('termin_absagen', 'termine_abgesagt', $tid . '|' . $tdat, ['grund' => $grund]);
        $cancelMsg = "Termin abgesagt (nur dieses Vorkommen), Push gesendet.";
    } else {
        $cancelMsg = "Bitte termin_datum (YYYY-MM-DD) und Grund (mind. 3 Zeichen) angeben.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'termin_reaktivieren') {
    if (!is_super_admin()) {
        $cancelMsg = "Reaktivierung nur durch Super-Admin.";
    } else {
        $tid  = trim($_POST['termin_id'] ?? '');
        $tdat = trim($_POST['termin_datum'] ?? '');
        if ($tid !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tdat)) {
            $pdo->prepare("DELETE FROM termine_abgesagt WHERE termin_id = ? AND termin_datum = ?")
                ->execute([$tid, $tdat]);
            // Legacy-Flag in termine_meta defensiv mit aufheben
            $pdo->prepare("UPDATE termine_meta
                           SET abgesagt_am = NULL, abgesagt_von = NULL, abgesagt_grund = NULL
                           WHERE termin_id_extern = ?")->execute([$tid]);
            audit_log('termin_reaktivieren', 'termine_abgesagt', $tid . '|' . $tdat);
            $cancelMsg = "Termin reaktiviert.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'meta_save') {
    $tid     = trim($_POST['termin_id'] ?? '');
    $typ     = $_POST['typ'] ?? 'Ausfahrt';
    $anm     = $_POST['anmeldung'] ?? 'ohne';
    $zg      = $_POST['zielgruppe'] ?? 'alle';
    $tgid    = (int)($_POST['trainingsgruppe_id'] ?? 0) ?: null;
    $kanalId = (int)($_POST['chat_kanal_id'] ?? 0) ?: null;
    $maxTn   = isset($_POST['max_teilnehmer']) && $_POST['max_teilnehmer'] !== '' ? (int)$_POST['max_teilnehmer'] : null;
    if ($maxTn !== null && $maxTn < 1) $maxTn = null;

    // Reminder-Modi (Mehrfach-Auswahl)
    $modiAlle = ['reminder_2w','reminder_1w','reminder_1d','reminder_2h'];
    $modi = array_values(array_intersect($modiAlle, (array)($_POST['reminder_modi'] ?? [])));
    $modiStr = $modi ? implode(',', $modi) : '';  // leer = MySQL nutzt DEFAULT

    if ($tid !== '') {
        $stmt = $pdo->prepare("
            INSERT INTO termine_meta
                (termin_id_extern, typ, anmeldung, zielgruppe, trainingsgruppe_id, chat_kanal_id, max_teilnehmer, reminder_modi)
            VALUES (?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
                typ=VALUES(typ), anmeldung=VALUES(anmeldung),
                zielgruppe=VALUES(zielgruppe), trainingsgruppe_id=VALUES(trainingsgruppe_id),
                chat_kanal_id=VALUES(chat_kanal_id), max_teilnehmer=VALUES(max_teilnehmer),
                reminder_modi=VALUES(reminder_modi)
        ");
        $stmt->execute([$tid, $typ, $anm, $zg, $tgid, $kanalId, $maxTn, $modiStr]);
        audit_log('termin_meta_save', 'termine_meta', $tid, [
            'typ' => $typ, 'anmeldung' => $anm, 'zielgruppe' => $zg,
            'tg_id' => $tgid, 'chat_kanal_id' => $kanalId, 'max_teilnehmer' => $maxTn,
            'reminder_modi' => $modi,
        ]);
        $savedFor = $tid;
    }
}

// Vorhandene Meta-Daten + Lookup-Tabellen vorab laden
$metaMap = [];
try {
    foreach ($pdo->query("SELECT * FROM termine_meta")->fetchAll(PDO::FETCH_ASSOC) as $m) {
        $metaMap[$m['termin_id_extern']] = $m;
    }
} catch (Throwable $e) { /* Tabelle evtl. ohne reminder_modi-Spalte */ }

// Absage pro (termin_id, termin_datum) — Composite-Key (Migration 040)
$abgesagtMap = [];
try {
    foreach ($pdo->query("SELECT termin_id, termin_datum, abgesagt_am, abgesagt_grund
                          FROM termine_abgesagt")->fetchAll(PDO::FETCH_ASSOC) as $a) {
        $abgesagtMap[$a['termin_id'] . '||' . $a['termin_datum']] = $a;
    }
} catch (Throwable $e) { /* Migration 040 evtl. noch nicht durch */ }
$kanaele = $pdo->query("SELECT id, name FROM chat_kanaele WHERE COALESCE(archiviert,0)=0 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$gruppen = [];
try { $gruppen = $pdo->query("SELECT id, name FROM redaxo_gruppen WHERE training_gruppe = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC); }
catch (Throwable $e) {}

// Termine direkt aus Bootshaus + REDAXO API laden (kein App-Auth nötig)
$termine = [];
$fbBase = rtrim(FAHRTENBUCH_API_URL, '/');

function admin_fetch_json(string $url, array $headers = [], int $timeout = 8): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        CURLOPT_USERAGENT      => 'Kanuhub-Admin/1.0',
        CURLOPT_SSL_VERIFYPEER => defined('DEBUG') ? !DEBUG : true,
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$raw) return null;
    $j = json_decode($raw, true);
    return is_array($j) ? $j : null;
}

// 1) Bootshaus-Events (alle Vorkommnisse — auch wiederkehrende)
$bs = admin_fetch_json($fbBase . '/api/events/upcoming.php?days=120&limit=200&per_event_limit=3');
foreach (($bs['events'] ?? []) as $e) {
    if (empty($e['id'])) continue;
    $datum = !empty($e['date']) ? substr($e['date'], 0, 10)
           : (!empty($e['date_time']) ? substr($e['date_time'], 0, 10) : '');
    $termine[] = [
        'id'        => (string)$e['id'],
        'datum'     => $datum,
        'date_time' => $e['date_time'] ?? $e['date'] ?? null,
        'name'      => $e['name'] ?? $e['title'] ?? '',
        'quelle'    => 'bootshaus',
    ];
}

// 2) REDAXO-Termine (falls API-Key konfiguriert)
if (defined('FAHRTENBUCH_API_KEY') && FAHRTENBUCH_API_KEY && REDAXO_TERMINE_API_URL) {
    $rx = admin_fetch_json(REDAXO_TERMINE_API_URL . '?months=6&limit=50',
                           ['Authorization: Bearer ' . FAHRTENBUCH_API_KEY]);
    foreach (($rx['termine'] ?? []) as $e) {
        if (empty($e['id'])) continue;
        $datum = !empty($e['date_time']) ? substr($e['date_time'], 0, 10)
               : (!empty($e['datum']) ? substr($e['datum'], 0, 10) : '');
        $termine[] = [
            'id'        => (string)$e['id'],
            'datum'     => $datum,
            'date_time' => $e['date_time'] ?? $e['datum'] ?? null,
            'name'      => $e['bezeichnung'] ?? '',
            'quelle'    => 'redaxo',
        ];
    }
}

// Duplikate entfernen: Bootshaus liefert REDAXO-Termine mit (gleiche ID + Datum)
$seen = [];
$termine = array_values(array_filter($termine, function($t) use (&$seen) {
    $key = $t['id'] . '||' . $t['datum'];
    if (isset($seen[$key])) return false;
    $seen[$key] = true;
    return true;
}));

// Sortieren + auf 50 begrenzen
usort($termine, fn($a, $b) => strcmp((string)$a['date_time'], (string)$b['date_time']));
$termine = array_slice($termine, 0, 50);
?>
<?php if ($savedFor !== null): ?>
  <div class="alert alert-success">Meta-Daten für Termin <code><?= htmlspecialchars($savedFor) ?></code> gespeichert.</div>
<?php endif; ?>
<?php if ($cancelMsg !== null): ?>
  <div class="alert alert-<?= strpos($cancelMsg, 'reaktiviert') !== false || strpos($cancelMsg, 'abgesagt') !== false ? 'warning' : 'danger' ?>">
    <?= htmlspecialchars($cancelMsg) ?>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h3 class="card-title">Termine & Anmeldungen</h3></div>
  <div class="accordion" id="termine-acc">
    <?php foreach ($termine as $i => $t):
      $terminId    = $t['id'] ?? '';
      $terminDatum = substr((string)($t['date_time'] ?? $t['date'] ?? ''), 0, 10);
      $anmeldungen = $pdo->prepare("
          SELECT a.user_id, a.status, bk.name, a.erstellt_am
          FROM termin_anmeldungen a
          LEFT JOIN bekannte_nutzer bk ON bk.user_id = a.user_id
          WHERE a.termin_id = ?
          ORDER BY a.erstellt_am ASC
      ");
      $anmeldungen->execute([$terminId]);
      $anmeldungen = $anmeldungen->fetchAll(PDO::FETCH_ASSOC);

      $abmeldungen = $pdo->prepare("
          SELECT ab.user_id, ab.grund, bk.name, ab.erstellt_am
          FROM training_abmeldungen ab
          LEFT JOIN bekannte_nutzer bk ON bk.user_id = ab.user_id
          WHERE ab.termin_id = ?
      ");
      $abmeldungen->execute([$terminId]);
      $abmeldungen = $abmeldungen->fetchAll(PDO::FETCH_ASSOC);

      $datum = date('d.m.Y', strtotime($t['date_time'] ?? $t['date'] ?? 'now'));
    ?>
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#termin-<?= $i ?>">
          <span class="me-2 text-muted"><?= $datum ?></span>
          <strong><?= htmlspecialchars($t['name'] ?? $t['titel'] ?? '') ?></strong>
          <?php if (count($anmeldungen)): ?>
            <span class="badge ms-2" style="background:<?= CLUB_COLOR_PRIMARY ?>"><?= count($anmeldungen) ?> Anmeldungen</span>
          <?php endif; ?>
          <?php if (count($abmeldungen)): ?>
            <span class="badge bg-warning ms-1"><?= count($abmeldungen) ?> Abmeldungen</span>
          <?php endif; ?>
        </button>
      </h2>
      <div id="termin-<?= $i ?>" class="accordion-collapse collapse">
        <div class="accordion-body p-0">
          <?php if ($anmeldungen): ?>
          <div class="p-3">
            <strong>Anmeldungen (<?= count($anmeldungen) ?>)</strong>
            <table class="table table-sm mt-2 mb-0">
              <thead><tr><th>Name</th><th>Status</th><th>Datum</th></tr></thead>
              <tbody>
              <?php foreach ($anmeldungen as $a): ?>
              <tr>
                <td><?= htmlspecialchars($a['name'] ?? 'ID:' . $a['user_id']) ?></td>
                <td><?= $a['status'] === 'angemeldet' ? '<span class="badge bg-success">Angemeldet</span>' : '<span class="badge bg-secondary">Abgemeldet</span>' ?></td>
                <td class="text-muted"><?= date('d.m.Y', strtotime($a['erstellt_am'])) ?></td>
              </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
          <?php if ($abmeldungen): ?>
          <div class="p-3 border-top">
            <strong>Training-Abmeldungen (<?= count($abmeldungen) ?>)</strong>
            <table class="table table-sm mt-2 mb-0">
              <thead><tr><th>Name</th><th>Grund</th></tr></thead>
              <tbody>
              <?php foreach ($abmeldungen as $a): ?>
              <tr>
                <td><?= htmlspecialchars($a['name'] ?? 'ID:' . $a['user_id']) ?></td>
                <td><?= htmlspecialchars($a['grund'] ?? '–') ?></td>
              </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
          <?php if (!$anmeldungen && !$abmeldungen): ?>
          <div class="p-3 text-muted">Keine Anmeldungen für diesen Termin.</div>
          <?php endif; ?>

          <?php $meta = $metaMap[$terminId] ?? null;
                $abgesagtKey = $terminId . '||' . $terminDatum;
                $abgesagt = $abgesagtMap[$abgesagtKey] ?? null;
                $isAbgesagt = $abgesagt !== null; ?>

          <?php if ($isAbgesagt): ?>
            <div class="p-3 border-top" style="background:#fff5f5">
              <div class="d-flex justify-content-between align-items-start gap-3">
                <div>
                  <strong style="color:#b71c1c">⚠ Abgesagt am <?= date('d.m.Y H:i', strtotime($abgesagt['abgesagt_am'])) ?> (Vorkommen <?= htmlspecialchars($terminDatum) ?>)</strong>
                  <div class="text-muted small mt-1"><em>Grund:</em> <?= htmlspecialchars($abgesagt['abgesagt_grund'] ?? '') ?></div>
                </div>
                <?php if (is_super_admin()): ?>
                  <form method="post" onsubmit="return confirm('Termin wieder reaktivieren? Es wird KEIN Push gesendet.')">
                    <input type="hidden" name="action" value="termin_reaktivieren">
                    <input type="hidden" name="termin_id" value="<?= htmlspecialchars($terminId) ?>">
                    <input type="hidden" name="termin_datum" value="<?= htmlspecialchars($terminDatum) ?>">
                    <button type="submit" class="btn btn-sm btn-success">↺ Reaktivieren</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          <?php else: ?>
            <div class="p-3 border-top">
              <details>
                <summary class="text-danger small" style="cursor:pointer">⚠ Termin absagen (nur Vorkommen <?= htmlspecialchars($terminDatum) ?>)</summary>
                <form method="post" class="row g-2 mt-2 align-items-end" onsubmit="return confirm('Termin wirklich absagen? Alle angemeldeten Mitglieder bekommen einen Push.\n\nNur dieses eine Vorkommen wird abgesagt.')">
                  <input type="hidden" name="action" value="termin_absagen">
                  <input type="hidden" name="termin_id" value="<?= htmlspecialchars($terminId) ?>">
                  <input type="hidden" name="termin_datum" value="<?= htmlspecialchars($terminDatum) ?>">
                  <div class="col-md-9">
                    <input type="text" name="grund" class="form-control form-control-sm" placeholder="Grund (Pflicht, mind. 3 Zeichen)" required minlength="3" maxlength="500">
                  </div>
                  <div class="col-md-3">
                    <button type="submit" class="btn btn-sm btn-danger w-100">Absagen + Push</button>
                  </div>
                </form>
              </details>
            </div>
          <?php endif; ?>

          <div class="p-3 border-top" style="background:#fafbfc">
            <strong>App-Verknüpfungen</strong>
            <form method="post" class="row g-2 mt-1 align-items-end">
              <input type="hidden" name="action" value="meta_save">
              <input type="hidden" name="termin_id" value="<?= htmlspecialchars($terminId) ?>">
              <div class="col-md-2">
                <label class="form-label small">Typ</label>
                <select name="typ" class="form-select form-select-sm">
                  <?php foreach (['Ausfahrt','Arbeitseinsatz','Feier','Versammlung','Meisterschaft'] as $t1): ?>
                    <option value="<?= $t1 ?>" <?= ($meta['typ'] ?? 'Ausfahrt') === $t1 ? 'selected' : '' ?>><?= $t1 ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label small">Anmeldung</label>
                <select name="anmeldung" class="form-select form-select-sm">
                  <option value="ohne"  <?= ($meta['anmeldung'] ?? 'ohne') === 'ohne'  ? 'selected' : '' ?>>ohne</option>
                  <option value="bitte" <?= ($meta['anmeldung'] ?? '')      === 'bitte' ? 'selected' : '' ?>>bitte anmelden</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label small">Zielgruppe</label>
                <select name="zielgruppe" class="form-select form-select-sm">
                  <option value="alle"            <?= ($meta['zielgruppe'] ?? 'alle')            === 'alle' ? 'selected' : '' ?>>alle</option>
                  <option value="trainingsgruppe" <?= ($meta['zielgruppe'] ?? '')                === 'trainingsgruppe' ? 'selected' : '' ?>>Trainingsgruppe</option>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label small">Trainingsgruppe</label>
                <select name="trainingsgruppe_id" class="form-select form-select-sm">
                  <option value="0">— keine —</option>
                  <?php foreach ($gruppen as $g): ?>
                    <option value="<?= (int)$g['id'] ?>" <?= ((int)($meta['trainingsgruppe_id'] ?? 0)) === (int)$g['id'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($g['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-2">
                <label class="form-label small">Chat-Kanal</label>
                <select name="chat_kanal_id" class="form-select form-select-sm">
                  <option value="0">— keiner —</option>
                  <?php foreach ($kanaele as $k): ?>
                    <option value="<?= (int)$k['id'] ?>" <?= ((int)($meta['chat_kanal_id'] ?? 0)) === (int)$k['id'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($k['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-1">
                <label class="form-label small" title="Max. Teilnehmer (leer = unbegrenzt)">Max.</label>
                <input type="number" name="max_teilnehmer" min="1" class="form-control form-control-sm"
                       value="<?= $meta['max_teilnehmer'] !== null && $meta['max_teilnehmer'] !== '' ? (int)$meta['max_teilnehmer'] : '' ?>"
                       placeholder="∞">
              </div>
              <div class="col-md-1">
                <label class="form-label small">&nbsp;</label>
                <button type="submit" class="btn btn-sm btn-primary w-100" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">Speichern</button>
              </div>

              <?php
                $aktiveModi = $meta['reminder_modi'] ?? 'reminder_1d,reminder_2h';
                $aktiveModi = array_filter(array_map('trim', explode(',', (string)$aktiveModi)));
                $modiOptionen = [
                    'reminder_2w' => '2 Wochen vorher',
                    'reminder_1w' => '1 Woche vorher',
                    'reminder_1d' => '1 Tag vorher (19h)',
                    'reminder_2h' => '2h vorher',
                ];
              ?>
              <div class="col-12 mt-1">
                <label class="form-label small text-muted mb-1">Erinnerungs-Pushes (User-Einstellung wird respektiert):</label>
                <div class="d-flex gap-3 flex-wrap">
                  <?php foreach ($modiOptionen as $mk => $ml): ?>
                    <label style="font-size:.82rem;cursor:pointer">
                      <input type="checkbox" name="reminder_modi[]" value="<?= $mk ?>"
                             <?= in_array($mk, $aktiveModi, true) ? 'checked' : '' ?>>
                      <?= htmlspecialchars($ml) ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$termine): ?>
    <div class="p-4 text-muted">Keine Termine geladen.</div>
    <?php endif; ?>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
