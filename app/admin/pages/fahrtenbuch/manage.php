<?php
require_once __DIR__ . '/../../lib/fb_tables.php';
require_once __DIR__ . '/../../../api/lib/db.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

$tables = fb_tables();
$tbl    = $_GET['table'] ?? '';
if (!isset($tables[$tbl])) {
    $pageTitle = 'Fahrtenbuch-Verwaltung';
    require_once __DIR__ . '/../../includes/header.php';
    ?>
    <div class="alert alert-warning">Tabelle nicht definiert. <a href="verwaltung.php">Zurück zur Übersicht</a></div>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$def       = $tables[$tbl];
$pageTitle = 'Fahrtenbuch: ' . $def['label'];
require_once __DIR__ . '/../../includes/header.php';

// FB-DB-Connection
try {
    $fb = fb_db();
} catch (Throwable $e) {
    echo '<div class="alert alert-danger">Verbindung zur Fahrtenbuch-DB fehlgeschlagen: ' . htmlspecialchars($e->getMessage()) . '</div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit;
}

$cols = $def['columns'];
$pk   = $def['pk'] ?? 'id';
$msg  = null; $err = null;

// ── POST: Speichern / Löschen ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['fb_action'] ?? '';
    $id     = (int)($_POST[$pk] ?? 0);

    try {
        if ($action === 'delete' && $id > 0) {
            $fb->prepare("DELETE FROM `{$def['table']}` WHERE `$pk` = ?")->execute([$id]);
            audit_log('fb_delete', $def['table'], $id);
            $msg = "Eintrag #$id gelöscht.";
        } elseif ($action === 'save') {
            $data = [];
            foreach ($cols as $name => $c) {
                if ($name === $pk || ($c['type'] ?? '') === 'readonly') continue;
                $val = $_POST[$name] ?? null;
                if ($c['type'] === 'bool') {
                    $data[$name] = !empty($val) ? 1 : 0;
                } elseif ($c['type'] === 'number') {
                    $data[$name] = ($val === '' || $val === null) ? null : (float)$val;
                } elseif (in_array($c['type'], ['date','datetime','time'], true)) {
                    $data[$name] = ($val === '' || $val === null) ? null : $val;
                    if ($c['type'] === 'datetime' && $data[$name]) {
                        // <input type="datetime-local"> liefert "YYYY-MM-DDTHH:MM" → MySQL kompatibel machen
                        $data[$name] = str_replace('T', ' ', $data[$name]);
                        if (strlen($data[$name]) === 16) $data[$name] .= ':00';
                    }
                } elseif ($c['type'] === 'fk') {
                    $data[$name] = ($val === '' || $val === '0' || $val === null) ? null : (int)$val;
                } elseif ($c['type'] === 'json') {
                    if ($val === '' || $val === null) {
                        $data[$name] = null;
                    } else {
                        json_decode($val); // Validierung
                        if (json_last_error() !== JSON_ERROR_NONE) {
                            throw new RuntimeException("Ungültiges JSON in $name");
                        }
                        $data[$name] = $val;
                    }
                } else {
                    $data[$name] = ($val === '' || $val === null) ? null : (string)$val;
                    if (!empty($c['maxlen'])) {
                        $data[$name] = mb_substr($data[$name] ?? '', 0, $c['maxlen']);
                    }
                }
            }

            // Passwort-Hashing wenn pw_field definiert
            if (!empty($def['pw_field']) && isset($data[$def['pw_field']])) {
                if ($data[$def['pw_field']] !== null && $data[$def['pw_field']] !== '') {
                    $data[$def['pw_field']] = password_hash($data[$def['pw_field']], PASSWORD_BCRYPT);
                } else {
                    unset($data[$def['pw_field']]); // leer = nicht ändern
                }
            }

            if ($id > 0) {
                $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
                $stmt = $fb->prepare("UPDATE `{$def['table']}` SET $set WHERE `$pk` = ?");
                $stmt->execute([...array_values($data), $id]);
                audit_log('fb_update', $def['table'], $id, ['felder' => array_keys($data)]);
                $msg = "Eintrag #$id aktualisiert.";
            } else {
                if (!$data) { $err = 'Keine Daten zum Speichern.'; }
                else {
                    $colsL = implode(', ', array_map(fn($k) => "`$k`", array_keys($data)));
                    $placeL = implode(', ', array_fill(0, count($data), '?'));
                    $stmt = $fb->prepare("INSERT INTO `{$def['table']}` ($colsL) VALUES ($placeL)");
                    $stmt->execute(array_values($data));
                    $newId = (int)$fb->lastInsertId();
                    audit_log('fb_insert', $def['table'], $newId);
                    $msg = "Neuer Eintrag angelegt (ID $newId).";
                }
            }
        }
    } catch (Throwable $e) {
        $err = 'Fehler: ' . $e->getMessage();
    }
}

// ── FK-Optionen vorladen ─────────────────────────────────────────────────
$fkOptions = [];
foreach ($cols as $name => $c) {
    if (($c['type'] ?? '') !== 'fk') continue;
    $fkT   = $c['fk']['table'];
    $fkLbl = $c['fk']['label_col'];
    try {
        $rows = $fb->query("SELECT id, $fkLbl AS label FROM `$fkT` ORDER BY label")->fetchAll(PDO::FETCH_ASSOC);
        $fkOptions[$name] = $rows;
    } catch (Throwable $e) { $fkOptions[$name] = []; }
}

// ── Edit-Eintrag laden (falls ?edit=ID) ──────────────────────────────────
$editRow = null;
$editId  = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
if ($editId > 0) {
    $st = $fb->prepare("SELECT * FROM `{$def['table']}` WHERE `$pk` = ?");
    $st->execute([$editId]);
    $editRow = $st->fetch(PDO::FETCH_ASSOC);
}
$showNew = isset($_GET['new']);

// ── Liste laden ──────────────────────────────────────────────────────────
$order = $def['order'] ?? "$pk DESC";
$rows  = $fb->query("SELECT * FROM `{$def['table']}` ORDER BY $order LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);

// Liste der Spalten in Listen-Ansicht
$listCols = array_filter($cols, fn($c) => !empty($c['list']));
?>

<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($err): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<?php if (!empty($def['note'])): ?>
  <div class="alert alert-info small"><?= htmlspecialchars($def['note']) ?></div>
<?php endif; ?>

<?php if ($editRow || $showNew): ?>
  <div class="card mb-3">
    <div class="card-header">
      <h3 class="card-title"><?= $editRow ? 'Bearbeiten (ID ' . (int)$editRow[$pk] . ')' : 'Neuer Eintrag' ?></h3>
      <div class="card-actions">
        <a href="?table=<?= urlencode($tbl) ?>" class="btn btn-sm btn-outline-secondary">Abbrechen</a>
      </div>
    </div>
    <div class="card-body">
      <form method="post">
        <input type="hidden" name="fb_action" value="save">
        <?php if ($editRow): ?>
          <input type="hidden" name="<?= htmlspecialchars($pk) ?>" value="<?= (int)$editRow[$pk] ?>">
        <?php endif; ?>
        <div class="row g-3">
          <?php foreach ($cols as $name => $c):
            if ($name === $pk || ($c['type'] ?? '') === 'readonly') continue;
            $val = $editRow[$name] ?? '';
            $reqAttr = !empty($c['required']) ? 'required' : '';
          ?>
            <div class="col-md-6">
              <label class="form-label"><?= htmlspecialchars($c['label']) ?><?= !empty($c['required']) ? ' *' : '' ?></label>
              <?php switch ($c['type']):
                case 'textarea': ?>
                  <textarea class="form-control" name="<?= htmlspecialchars($name) ?>" rows="3" <?= $reqAttr ?>><?= htmlspecialchars((string)$val) ?></textarea>
                  <?php break;
                case 'enum': ?>
                  <select class="form-select" name="<?= htmlspecialchars($name) ?>" <?= $reqAttr ?>>
                    <?php foreach ($c['enum'] as $opt): ?>
                      <option value="<?= htmlspecialchars($opt) ?>" <?= (string)$val === (string)$opt ? 'selected' : '' ?>>
                        <?= $opt === '' ? '— leer —' : htmlspecialchars($opt) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <?php break;
                case 'fk': ?>
                  <select class="form-select" name="<?= htmlspecialchars($name) ?>">
                    <option value="">— leer —</option>
                    <?php foreach (($fkOptions[$name] ?? []) as $opt): ?>
                      <option value="<?= (int)$opt['id'] ?>" <?= (int)$val === (int)$opt['id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($opt['label']) ?> (#<?= (int)$opt['id'] ?>)
                      </option>
                    <?php endforeach; ?>
                  </select>
                  <?php break;
                case 'bool': ?>
                  <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="<?= htmlspecialchars($name) ?>" value="1" <?= !empty($val) ? 'checked' : '' ?>>
                  </div>
                  <?php break;
                case 'number': ?>
                  <input type="number" class="form-control" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars((string)$val) ?>"
                         step="<?= htmlspecialchars($c['step'] ?? '1') ?>" <?= $reqAttr ?>>
                  <?php break;
                case 'date': ?>
                  <input type="date" class="form-control" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars($val ? substr((string)$val,0,10) : '') ?>" <?= $reqAttr ?>>
                  <?php break;
                case 'datetime': ?>
                  <input type="datetime-local" class="form-control" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars($val ? str_replace(' ','T',substr((string)$val,0,16)) : '') ?>" <?= $reqAttr ?>>
                  <?php break;
                case 'time': ?>
                  <input type="time" class="form-control" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars($val ? substr((string)$val,0,5) : '') ?>" <?= $reqAttr ?>>
                  <?php break;
                case 'color': ?>
                  <input type="color" class="form-control form-control-color" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars($val ?: '#28a745') ?>">
                  <?php break;
                case 'json': ?>
                  <textarea class="form-control font-monospace" name="<?= htmlspecialchars($name) ?>" rows="4"
                            placeholder='z.B. {"modell":"X","hersteller":"Y"}'><?= htmlspecialchars((string)$val) ?></textarea>
                  <?php break;
                default: ?>
                  <input type="text" class="form-control" name="<?= htmlspecialchars($name) ?>"
                         value="<?= htmlspecialchars((string)$val) ?>"
                         <?= !empty($c['maxlen']) ? 'maxlength="' . (int)$c['maxlen'] . '"' : '' ?>
                         <?= $reqAttr ?>>
              <?php endswitch; ?>
              <?php if (!empty($c['help'])): ?>
                <div class="form-text small"><?= htmlspecialchars($c['help']) ?></div>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="mt-3">
          <button type="submit" class="btn btn-primary" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">
            <?= $editRow ? 'Speichern' : 'Anlegen' ?>
          </button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>

<div class="card">
  <div class="card-header">
    <h3 class="card-title"><?= htmlspecialchars($def['label']) ?> (<?= count($rows) ?>)</h3>
    <div class="card-actions">
      <a href="?table=<?= urlencode($tbl) ?>&new=1" class="btn btn-sm btn-primary"
         style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">+ Neu</a>
    </div>
  </div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead>
        <tr>
          <?php foreach ($listCols as $name => $c): ?>
            <th><?= htmlspecialchars($c['label']) ?></th>
          <?php endforeach; ?>
          <th style="width:140px">Aktionen</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <?php foreach ($listCols as $name => $c):
            $v = $r[$name] ?? '';
            if ($c['type'] === 'bool') $v = $v ? '✓' : '–';
            elseif ($c['type'] === 'fk') {
              $opt = array_filter($fkOptions[$name] ?? [], fn($o) => (int)$o['id'] === (int)$v);
              $v = $opt ? (array_values($opt)[0]['label'] . ' (#' . (int)$v . ')') : (string)$v;
            }
            elseif (in_array($c['type'], ['datetime'], true)) $v = $v ? date('d.m.Y H:i', strtotime((string)$v)) : '';
            elseif ($c['type'] === 'date') $v = $v ? date('d.m.Y', strtotime((string)$v)) : '';
          ?>
            <td><?= htmlspecialchars((string)$v) ?></td>
          <?php endforeach; ?>
          <td>
            <a href="?table=<?= urlencode($tbl) ?>&edit=<?= (int)$r[$pk] ?>" class="btn btn-sm btn-outline-primary">Bearbeiten</a>
            <form method="post" style="display:inline" onsubmit="return confirm('Wirklich löschen?')">
              <input type="hidden" name="fb_action" value="delete">
              <input type="hidden" name="<?= htmlspecialchars($pk) ?>" value="<?= (int)$r[$pk] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">🗑</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <tr><td colspan="<?= count($listCols) + 1 ?>" class="text-muted text-center py-3">Keine Einträge.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
