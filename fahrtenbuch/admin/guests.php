<?php
/**
 * Kanuhub Fahrtenbuch — Admin: Externe (Gäste) verwalten
 *
 * Zentrale Liste aller automatisch über GuestRegistry erfassten externen
 * Crew-Mitglieder, inkl. Statistik (trip_count, total_km), Display-Name-
 * Bearbeitung und Merge-Tool für Duplikate.
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/GuestRegistry.php';

$db = Database::getInstance()->getConnection();

$successMessage = null;
$errorMessage   = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'update') {
            $id = (int)($_POST['id'] ?? 0);
            $name = trim((string)($_POST['display_name'] ?? ''));
            $note = trim((string)($_POST['note'] ?? ''));
            if ($id > 0 && $name !== '') {
                $norm = GuestRegistry::normalizeName($name);
                $db->prepare("UPDATE guests SET display_name = :name, normalized_name = :norm, note = :note WHERE id = :id")
                   ->execute(['name' => $name, 'norm' => $norm, 'note' => $note ?: null, 'id' => $id]);
                $successMessage = "Gast #$id aktualisiert.";
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                // FK ON DELETE SET NULL — Trips behalten member_name als Display
                $db->prepare("DELETE FROM guests WHERE id = :id")->execute(['id' => $id]);
                $successMessage = "Gast #$id geloescht.";
            }
        } elseif ($action === 'merge') {
            $keepId   = (int)($_POST['keep_id'] ?? 0);
            $mergeIds = array_map('intval', $_POST['merge_ids'] ?? []);
            $mergeIds = array_values(array_filter($mergeIds, fn($i) => $i > 0 && $i !== $keepId));
            if ($keepId > 0 && !empty($mergeIds)) {
                $db->beginTransaction();
                $ph = implode(',', array_fill(0, count($mergeIds), '?'));
                $db->prepare("UPDATE trip_crew SET guest_id = ? WHERE guest_id IN ($ph)")
                   ->execute(array_merge([$keepId], $mergeIds));
                $db->prepare("UPDATE trailer_trip_crew SET guest_id = ? WHERE guest_id IN ($ph)")
                   ->execute(array_merge([$keepId], $mergeIds));
                $db->prepare("DELETE FROM guests WHERE id IN ($ph)")->execute($mergeIds);
                // Stats von keep neu berechnen
                GuestRegistry::recomputeStats($keepId, $db);
                $db->commit();
                $successMessage = "Gäste zusammengeführt (" . count($mergeIds) . " in #$keepId integriert).";
            } else {
                $errorMessage = 'Merge: keep_id und mind. ein merge_id Pflicht.';
            }
        }
    } catch (\Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        $errorMessage = $e->getMessage();
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$params = [];
$where  = '1=1';
if ($search !== '') {
    $where = 'display_name LIKE :q OR normalized_name LIKE :q';
    $params['q'] = '%' . strtolower($search) . '%';
}

$stmt = $db->prepare(
    "SELECT * FROM guests WHERE $where
     ORDER BY last_seen IS NULL, last_seen DESC, display_name ASC"
);
$stmt->execute($params);
$guests = $stmt->fetchAll(PDO::FETCH_ASSOC);

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Externe (Gäste) — <?= CLUB_NAME ?> Fahrtenbuch</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="/admin/">
            <i class="bi bi-person-badge"></i> Administration — Externe (Gäste)
        </a>
        <a href="/admin/" class="btn btn-outline-light btn-sm">
            <i class="bi bi-arrow-left"></i> Zurück
        </a>
    </div>
</nav>

<div class="container mt-3">
    <?php if ($successMessage): ?><div class="alert alert-success alert-dismissible fade show"><?= e($successMessage) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
    <?php if ($errorMessage):   ?><div class="alert alert-danger alert-dismissible fade show"><?= e($errorMessage) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

    <div class="alert alert-info small mb-3">
        <i class="bi bi-info-circle"></i>
        Externe werden automatisch erfasst, wenn ein Crew-Mitglied am Kiosk frei eingetragen wird
        (kein Treffer im Mitglieder-Dropdown). Wiedererkennung erfolgt über einen normalisierten Namen
        (lowercase, Umlaute aufgelöst, Whitespace normalisiert).
        <br><strong>Merge:</strong> Mehrere Einträge markieren und in einen kanonischen zusammenführen — die
        Statistik wird automatisch neu berechnet.
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Gäste-Liste (<?= count($guests) ?>)</h5>
            <form class="d-flex gap-2" method="get">
                <input type="search" name="q" value="<?= e($search) ?>" placeholder="Suche…" class="form-control form-control-sm">
                <button class="btn btn-sm btn-primary">Suchen</button>
                <?php if ($search): ?><a href="?" class="btn btn-sm btn-outline-secondary">Reset</a><?php endif; ?>
            </form>
        </div>

        <form method="post" id="mergeForm">
            <input type="hidden" name="action" value="merge">
            <input type="hidden" name="keep_id" id="keep_id">

            <div class="card-body p-0">
                <?php if (empty($guests)): ?>
                    <div class="text-muted text-center py-5">Keine Externe-Einträge vorhanden.</div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped mb-0">
                        <thead>
                            <tr>
                                <th style="width:40px;"><input type="checkbox" id="checkAll" title="Alle"></th>
                                <th>Name</th><th class="small text-muted">Normalisiert</th>
                                <th class="text-end">Fahrten</th>
                                <th class="text-end">Gesamt-km</th>
                                <th>Erstes Mal</th><th>Letztes Mal</th>
                                <th>Notiz</th><th>Aktionen</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($guests as $g): ?>
                            <tr>
                                <td><input type="checkbox" name="merge_ids[]" value="<?= (int)$g['id'] ?>" class="merge-check"></td>
                                <td><strong><?= e($g['display_name']) ?></strong></td>
                                <td class="small text-muted"><?= e($g['normalized_name']) ?></td>
                                <td class="text-end"><?= (int)$g['trip_count'] ?></td>
                                <td class="text-end"><?= number_format((float)$g['total_km'], 1, ',', '.') ?></td>
                                <td class="small"><?= $g['first_seen'] ? e(date('d.m.Y', strtotime($g['first_seen']))) : '—' ?></td>
                                <td class="small"><?= $g['last_seen']  ? e(date('d.m.Y', strtotime($g['last_seen']))) : '—' ?></td>
                                <td class="small text-muted" style="max-width:200px;"><?= e($g['note']) ?></td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#editModal-<?= (int)$g['id'] ?>" title="Bearbeiten">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary keep-btn" data-id="<?= (int)$g['id'] ?>" title="Als kanonischer Eintrag für Merge wählen">
                                        <i class="bi bi-bookmark-check"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <div class="card-footer text-end">
                <span id="mergeHint" class="text-muted me-2"></span>
                <button type="submit" class="btn btn-warning" id="mergeSubmit" disabled
                        onclick="return confirm('Markierte Gäste in den ausgewählten kanonischen Eintrag zusammenführen? Diese Aktion kann nicht rückgängig gemacht werden.');">
                    <i class="bi bi-arrow-bar-down"></i> Markierte zusammenführen
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit-Modals (eines pro Gast) -->
<?php foreach ($guests as $g): ?>
<div class="modal fade" id="editModal-<?= (int)$g['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="post">
                <div class="modal-header">
                    <h5 class="modal-title">Gast bearbeiten</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                    <div class="mb-3">
                        <label class="form-label">Anzeigename</label>
                        <input type="text" class="form-control" name="display_name" value="<?= e($g['display_name']) ?>" required maxlength="255">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notiz (intern)</label>
                        <textarea class="form-control" name="note" rows="2"><?= e($g['note']) ?></textarea>
                    </div>
                    <div class="small text-muted">
                        <strong>Normalisiert:</strong> <code><?= e($g['normalized_name']) ?></code>
                        — wird beim Speichern aus dem Anzeigenamen neu berechnet.
                    </div>
                </div>
                <div class="modal-footer">
                    <form method="post" class="me-auto" onsubmit="return confirm('Wirklich löschen?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int)$g['id'] ?>">
                        <button class="btn btn-outline-danger" type="submit"><i class="bi bi-trash"></i> Löschen</button>
                    </form>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Abbrechen</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check-circle"></i> Speichern</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function() {
    var keepBtns = document.querySelectorAll('.keep-btn');
    var checks   = document.querySelectorAll('.merge-check');
    var checkAll = document.getElementById('checkAll');
    var keepInput= document.getElementById('keep_id');
    var hint     = document.getElementById('mergeHint');
    var submit   = document.getElementById('mergeSubmit');
    var keepId   = null;

    function updateHint() {
        var selected = Array.from(checks).filter(function(c) { return c.checked && parseInt(c.value, 10) !== keepId; }).length;
        if (!keepId) {
            hint.textContent = 'Klicke das Lesezeichen-Icon, um den kanonischen Eintrag zu wählen';
            submit.disabled = true;
        } else if (selected === 0) {
            hint.textContent = 'Wähle weitere Einträge zum Zusammenführen';
            submit.disabled = true;
        } else {
            hint.textContent = selected + ' Eintrag/Einträge → in #' + keepId;
            submit.disabled = false;
        }
    }

    keepBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            keepId = parseInt(btn.getAttribute('data-id'), 10);
            keepInput.value = keepId;
            keepBtns.forEach(function(b) { b.classList.remove('btn-primary'); b.classList.add('btn-outline-primary'); });
            btn.classList.remove('btn-outline-primary'); btn.classList.add('btn-primary');
            // den keep-Eintrag aus Checkbox-Selection ausschliessen
            checks.forEach(function(c) {
                if (parseInt(c.value, 10) === keepId) { c.checked = false; c.disabled = true; }
                else { c.disabled = false; }
            });
            updateHint();
        });
    });

    checks.forEach(function(c) { c.addEventListener('change', updateHint); });
    if (checkAll) {
        checkAll.addEventListener('change', function() {
            checks.forEach(function(c) { if (!c.disabled) c.checked = checkAll.checked; });
            updateHint();
        });
    }
    updateHint();
})();
</script>
</body>
</html>
