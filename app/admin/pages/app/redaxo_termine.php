<?php
$pageTitle = 'REDAXO-Terminkalender';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

$msg = null;
$err = null;

// Verbindung zur REDAXO-DB (über YCOM_DB_*)
function rex_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        if (YCOM_DB_HOST === '') {
            throw new RuntimeException('REDAXO-Anbindung nicht konfiguriert (YCOM_DB_* in .env setzen).');
        }
        $pdo = new PDO(
            'mysql:host=' . YCOM_DB_HOST . ';dbname=' . YCOM_DB_NAME . ';charset=utf8mb4',
            YCOM_DB_USER, YCOM_DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

try {
    $rex = rex_db();
} catch (Throwable $e) {
    echo '<div class="alert alert-danger">Verbindung zur REDAXO-DB fehlgeschlagen: ' . htmlspecialchars($e->getMessage()) . '</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

// YCom-Gruppen für anmeldung_status-Dropdown
$ycomGroups = [];
try {
    $ycomGroups = $rex->query("SELECT id, name FROM rex_ycom_group ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* ignore */ }

// Anmeldung-Choice-Werte
$anmChoices = [
    '0'  => '0 — Nein',
    '1'  => '1 — Ja (Kanuhub-intern)',
    '2'  => '2 — Ja-Extern (anderer Veranstalter, NICHT in App)',
    '91' => '91 — unbekannt (= Nein)',
];

// ── POST-Aktionen ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);
    try {
        if ($action === 'delete' && $id > 0) {
            $rex->prepare("DELETE FROM rex_termine WHERE id = ?")->execute([$id]);
            audit_log('rex_termin_delete', 'rex_termine', $id);
            $msg = "Termin #$id gelöscht.";
        } elseif ($action === 'save') {
            $bezeichnung = trim($_POST['bezeichnung'] ?? '');
            $dateTime    = trim($_POST['date_time']   ?? '');
            $beschreib   = trim($_POST['beschreibung'] ?? '');

            if ($bezeichnung === '' || $dateTime === '' || $beschreib === '') {
                $err = 'Bezeichnung, Datum & Uhrzeit und Beschreibung sind Pflichtfelder.';
            } else {
                // <input type="datetime-local"> liefert "YYYY-MM-DDTHH:MM" → in MySQL-Format
                $dt = str_replace('T', ' ', $dateTime);
                if (strlen($dt) === 16) $dt .= ':00';
                $datum = substr($dt, 0, 10);

                $kategorieTitel = trim($_POST['kategorie_titel'] ?? '') ?: null;
                $anmeldung      = isset($_POST['anmeldung']) && in_array((string)$_POST['anmeldung'], ['0','1','2','91'], true) ? (int)$_POST['anmeldung'] : 0;
                $anmAnzahl      = $_POST['anmeldung_anzahl'] !== '' ? (int)$_POST['anmeldung_anzahl'] : null;
                $anmEmail       = trim($_POST['anmeldung_email'] ?? '') ?: null;
                $verant         = trim($_POST['verantwortlich'] ?? '') ?: null;
                $verantE        = trim($_POST['verantwortlich_extern'] ?? '') ?: null;
                $verantED       = trim($_POST['verantwortlich_extern_display'] ?? '') ?: null;
                $anmNoetig      = !empty($_POST['anmeldung_noetig']) ? 1 : 0;
                $anmPlaetze     = $_POST['anmeldung_plaetze_gesamt'] !== '' ? (int)$_POST['anmeldung_plaetze_gesamt'] : null;
                $anmStatus      = trim($_POST['anmeldung_status'] ?? '') ?: null;

                if ($id > 0) {
                    $sql = "UPDATE rex_termine SET
                        date_time = ?, datum = ?, bezeichnung = ?, kategorie_titel = ?, beschreibung = ?,
                        anmeldung = ?, anmeldung_anzahl = ?, anmeldung_email = ?,
                        verantwortlich = ?, verantwortlich_extern = ?, verantwortlich_extern_display = ?,
                        anmeldung_noetig = ?, anmeldung_plaetze_gesamt = ?, anmeldung_status = ?
                        WHERE id = ?";
                    $rex->prepare($sql)->execute([
                        $dt, $datum, $bezeichnung, $kategorieTitel, $beschreib,
                        $anmeldung, $anmAnzahl, $anmEmail,
                        $verant, $verantE, $verantED,
                        $anmNoetig, $anmPlaetze, $anmStatus,
                        $id
                    ]);
                    audit_log('rex_termin_update', 'rex_termine', $id);
                    $msg = "Termin #$id gespeichert.";
                } else {
                    $sql = "INSERT INTO rex_termine (
                        date_time, datum, bezeichnung, kategorie_titel, beschreibung,
                        anmeldung, anmeldung_anzahl, anmeldung_email,
                        verantwortlich, verantwortlich_extern, verantwortlich_extern_display,
                        anmeldung_noetig, anmeldung_plaetze_gesamt, anmeldung_status
                    ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
                    $rex->prepare($sql)->execute([
                        $dt, $datum, $bezeichnung, $kategorieTitel, $beschreib,
                        $anmeldung, $anmAnzahl, $anmEmail,
                        $verant, $verantE, $verantED,
                        $anmNoetig, $anmPlaetze, $anmStatus
                    ]);
                    $newId = (int)$rex->lastInsertId();
                    audit_log('rex_termin_insert', 'rex_termine', $newId);
                    $msg = "Neuer Termin #$newId angelegt.";
                }
            }
        }
    } catch (Throwable $e) {
        $err = 'DB-Fehler: ' . $e->getMessage();
    }
}

// ── Edit-Mode? ───────────────────────────────────────────────────────────
$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editRow = null;
if ($editId > 0) {
    $st = $rex->prepare("SELECT * FROM rex_termine WHERE id = ?");
    $st->execute([$editId]);
    $editRow = $st->fetch(PDO::FETCH_ASSOC);
}
$showNew = isset($_GET['new']);

// ── Filter (kommend / vergangen / alle) ──────────────────────────────────
$filter = $_GET['filter'] ?? 'kommend';
$where  = "1=1";
if ($filter === 'kommend')   $where = "datum >= CURDATE()";
elseif ($filter === 'vergangen') $where = "datum < CURDATE()";

$rows = $rex->query("SELECT * FROM rex_termine WHERE $where ORDER BY date_time ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);

$cKomm = (int)$rex->query("SELECT COUNT(*) FROM rex_termine WHERE datum >= CURDATE()")->fetchColumn();
$cVerg = (int)$rex->query("SELECT COUNT(*) FROM rex_termine WHERE datum < CURDATE()")->fetchColumn();
$cTot  = (int)$rex->query("SELECT COUNT(*) FROM rex_termine")->fetchColumn();
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<div class="alert alert-info small">
  Direktbearbeitung der REDAXO-Tabelle <code>rex_termine</code>. Änderungen wirken sofort
  in App und Vereinswebseite. <strong>anmeldung=2 (Ja-Extern)</strong> wird in der App
  bewusst <strong>nicht</strong> angezeigt — für externe Veranstaltungen.
</div>

<div class="card mb-3">
  <div class="card-body py-2 d-flex gap-2 flex-wrap align-items-center">
    <span class="text-muted small">Filter:</span>
    <?php foreach ([
        'kommend'   => "Kommende ($cKomm)",
        'vergangen' => "Vergangene ($cVerg)",
        'alle'      => "Alle ($cTot)",
    ] as $k => $l): ?>
      <a href="?filter=<?= $k ?>" class="badge text-decoration-none <?= $filter === $k ? '' : 'bg-secondary' ?>"
         style="<?= $filter === $k ? 'background:' . CLUB_COLOR_PRIMARY . '!important' : '' ?>"><?= $l ?></a>
    <?php endforeach; ?>
    <a href="?new=1" class="btn btn-sm btn-primary ms-auto" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">+ Neuer Termin</a>
  </div>
</div>

<?php if ($editRow || $showNew): ?>
<div class="card mb-3">
  <div class="card-header">
    <h3 class="card-title"><?= $editRow ? "Termin bearbeiten (#" . (int)$editRow['id'] . ")" : "Neuer Termin" ?></h3>
    <div class="card-actions"><a href="?" class="btn btn-sm btn-outline-secondary">Abbrechen</a></div>
  </div>
  <div class="card-body">
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($editRow): ?><input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>"><?php endif; ?>
      <div class="row g-3">
        <div class="col-md-9">
          <label class="form-label">Bezeichnung *</label>
          <input type="text" name="bezeichnung" class="form-control" required maxlength="255"
                 value="<?= htmlspecialchars($editRow['bezeichnung'] ?? '') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Datum & Uhrzeit *</label>
          <?php
            $dtVal = '';
            if (!empty($editRow['date_time'])) {
                $dtVal = str_replace(' ', 'T', substr($editRow['date_time'], 0, 16));
            }
          ?>
          <input type="datetime-local" name="date_time" class="form-control" required
                 value="<?= htmlspecialchars($dtVal) ?>">
          <div class="form-text small">`datum` wird automatisch befüllt</div>
        </div>

        <div class="col-12">
          <label class="form-label">Beschreibung *</label>
          <textarea name="beschreibung" class="form-control" rows="4" required><?= htmlspecialchars($editRow['beschreibung'] ?? '') ?></textarea>
        </div>

        <div class="col-md-6">
          <label class="form-label">Kategorie der Veranstaltung</label>
          <input type="text" name="kategorie_titel" class="form-control" maxlength="255"
                 placeholder="z.B. Ausfahrt, Wettkampf, Sommerfest"
                 value="<?= htmlspecialchars($editRow['kategorie_titel'] ?? '') ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Anmeldung-Modus</label>
          <select name="anmeldung" class="form-select">
            <?php foreach ($anmChoices as $val => $label): ?>
              <option value="<?= $val ?>" <?= (string)($editRow['anmeldung'] ?? '0') === (string)$val ? 'selected' : '' ?>>
                <?= htmlspecialchars($label) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-3">
          <div class="form-check form-switch mt-4">
            <input type="checkbox" name="anmeldung_noetig" value="1" class="form-check-input" id="anN"
                   <?= !empty($editRow['anmeldung_noetig']) ? 'checked' : '' ?>>
            <label class="form-check-label" for="anN">Anmeldung nötig</label>
          </div>
        </div>
        <div class="col-md-3">
          <label class="form-label">Anzahl Plätze</label>
          <input type="number" name="anmeldung_plaetze_gesamt" class="form-control" min="0"
                 value="<?= htmlspecialchars((string)($editRow['anmeldung_plaetze_gesamt'] ?? '')) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">Anmeldung-Anzahl (Counter)</label>
          <input type="number" name="anmeldung_anzahl" class="form-control" min="0"
                 value="<?= htmlspecialchars((string)($editRow['anmeldung_anzahl'] ?? '')) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">YCom Benutzergruppe</label>
          <select name="anmeldung_status" class="form-select">
            <option value="">— alle —</option>
            <?php foreach ($ycomGroups as $g): ?>
              <option value="<?= htmlspecialchars($g['id']) ?>"
                      <?= (string)($editRow['anmeldung_status'] ?? '') === (string)$g['id'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($g['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12">
          <label class="form-label">Anmeldung E-Mail / Externe URL</label>
          <input type="text" name="anmeldung_email" class="form-control" maxlength="255"
                 value="<?= htmlspecialchars($editRow['anmeldung_email'] ?? '') ?>">
        </div>

        <div class="col-md-4">
          <label class="form-label">Zuständig (Intern)</label>
          <input type="text" name="verantwortlich" class="form-control" maxlength="255"
                 value="<?= htmlspecialchars($editRow['verantwortlich'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Verantwortlicher (auf HP sichtbar)</label>
          <input type="text" name="verantwortlich_extern" class="form-control" maxlength="255"
                 value="<?= htmlspecialchars($editRow['verantwortlich_extern'] ?? '') ?>">
        </div>
        <div class="col-md-4">
          <label class="form-label">Kontaktadresse (Anzeige)</label>
          <input type="text" name="verantwortlich_extern_display" class="form-control" maxlength="255"
                 value="<?= htmlspecialchars($editRow['verantwortlich_extern_display'] ?? '') ?>">
        </div>
      </div>

      <div class="mt-3">
        <button type="submit" class="btn btn-primary"
                style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">
          <?= $editRow ? 'Speichern' : 'Anlegen' ?>
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h3 class="card-title">REDAXO-Termine (<?= count($rows) ?>)</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead>
        <tr>
          <th>Datum</th><th>Bezeichnung</th><th>Kategorie</th><th>Anmeldung</th><th>Plätze</th><th>Aktionen</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r):
        $anm   = (int)($r['anmeldung'] ?? 0);
        $extern = $anm === 2;
      ?>
        <tr<?= $extern ? ' style="opacity:.55;background:#f0f0f0"' : '' ?>>
          <td class="text-muted small">
            <?= $r['date_time'] ? date('d.m.Y H:i', strtotime($r['date_time'])) : '–' ?>
          </td>
          <td>
            <div class="fw-bold"><?= htmlspecialchars($r['bezeichnung'] ?? '') ?></div>
            <div class="text-muted small">ID: <?= (int)$r['id'] ?></div>
          </td>
          <td><?= htmlspecialchars($r['kategorie_titel'] ?? '') ?></td>
          <td>
            <?php
              $anmLabel = ['0'=>'Nein','1'=>'Ja','2'=>'Extern','91'=>'?'];
              $col = $anm===1 ? 'success' : ($anm===2 ? 'secondary' : 'light');
            ?>
            <span class="badge bg-<?= $col ?>"><?= $anmLabel[(string)$anm] ?? $anm ?></span>
            <?php if (!empty($r['anmeldung_noetig'])): ?>
              <span class="badge bg-warning ms-1">Pflicht</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if (!empty($r['anmeldung_plaetze_gesamt'])): ?>
              <?= (int)($r['anmeldung_anzahl'] ?? 0) ?> / <?= (int)$r['anmeldung_plaetze_gesamt'] ?>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td>
            <a href="?edit=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Termin wirklich löschen?')">
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="6" class="text-muted text-center py-3">Keine Termine im Filter.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
