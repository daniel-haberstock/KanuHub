<?php
/**
 * Kanuhub Fahrtenbuch — Admin: Wanderfahrten / Regatten / Trainingslager
 *
 * Loest die alte minimal-Variante ab und nutzt SessionGroupManager fuer
 * konsistente Datenmodell-Operationen.
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/SessionGroupManager.php';

$db = Database::getInstance()->getConnection();

$successMessage = null;
$errorMessage   = null;

// Admin-Aktionen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'force_complete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            try {
                $db->prepare("UPDATE session_groups SET is_completed = 1, completed_at = NOW() WHERE id = :id")
                   ->execute(['id' => $id]);
                $db->prepare("UPDATE trips SET is_completed = 1 WHERE session_group_id = :id AND is_completed = 0")
                   ->execute(['id' => $id]);
                $successMessage = "Tour #$id wurde administrativ abgeschlossen.";
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }
    } elseif ($action === 'reopen') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $db->prepare("UPDATE session_groups SET is_completed = 0, completed_at = NULL WHERE id = :id")
               ->execute(['id' => $id]);
            $successMessage = "Tour #$id wurde wieder geoeffnet.";
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            // Trips behalten, nur Verknuepfung entfernen — keine Daten-Loss
            $db->prepare("UPDATE trips SET session_group_id = NULL WHERE session_group_id = :id")
               ->execute(['id' => $id]);
            $db->prepare("DELETE FROM session_groups WHERE id = :id")
               ->execute(['id' => $id]);
            $successMessage = "Tour #$id geloescht (zugehoerige Trips wurden behalten).";
        }
    }
}

// Ueberfaellige Veranstaltungen: offen, obwohl das geplante Ende vorbei ist.
// Ohne diese Warnung bleiben sie unbemerkt im Dialog "Fahrt anschliessen" stehen.
$staleTours = SessionGroupManager::findStaleTours($db);

// Filter aus GET
$filterType   = $_GET['event_type'] ?? '';
$filterStatus = $_GET['status']     ?? '';

$where  = ['1=1'];
$params = [];
if ($filterType && in_array($filterType, SessionGroupManager::EVENT_TYPES, true)) {
    $where[] = 'sg.event_type = ?';
    $params[] = $filterType;
}
if ($filterStatus === 'active') {
    $where[] = 'sg.is_completed = 0';
} elseif ($filterStatus === 'completed') {
    $where[] = 'sg.is_completed = 1';
}

$sql = "SELECT sg.*,
               (SELECT COUNT(*) FROM trips WHERE session_group_id = sg.id) AS leg_count,
               (SELECT COALESCE(SUM(distance),0) FROM trips WHERE session_group_id = sg.id AND is_completed = 1) AS total_km,
               (SELECT COUNT(DISTINCT COALESCE(tc.member_id, tc.guest_id))
                  FROM trip_crew tc
                  JOIN trips t ON t.id = tc.trip_id
                  WHERE t.session_group_id = sg.id) AS participants_count
        FROM session_groups sg
        WHERE " . implode(' AND ', $where) . "
        ORDER BY sg.is_completed ASC, sg.start_date DESC, sg.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$tours = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Detail-Anzeige
$detailId = !empty($_GET['detail']) ? (int)$_GET['detail'] : 0;
$detail   = $detailId ? SessionGroupManager::getTour($detailId, $db) : null;

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Wanderfahrten &amp; Regatten — <?= CLUB_NAME ?> Fahrtenbuch</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="/admin/">
            <i class="bi bi-map"></i> Administration — Wanderfahrten &amp; Regatten
        </a>
        <a href="/admin/" class="btn btn-outline-light btn-sm">
            <i class="bi bi-arrow-left"></i> Zurück
        </a>
    </div>
</nav>

<div class="container-fluid mt-3">
    <?php if ($successMessage): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= e($successMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($errorMessage): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= e($errorMessage) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($staleTours)): ?>
        <div class="card border-warning mb-3">
            <div class="card-header bg-warning-subtle d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                    Überfällige Veranstaltungen
                    <span class="badge bg-warning text-dark"><?= count($staleTours) ?></span>
                </h5>
                <span class="small text-body-secondary">
                    Offen, obwohl das geplante Ende mehr als
                    <?= (int)SessionGroupManager::STALE_GRACE_DAYS ?> Tage zurückliegt
                </span>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Typ</th><th>Name</th><th>Geplantes Ende</th>
                            <th class="text-end">Überfällig</th>
                            <th class="text-end">Offene Etappen</th>
                            <th>Was tun?</th><th class="text-end">Aktion</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($staleTours as $s): ?>
                        <tr>
                            <td><span class="badge bg-secondary"><?= e($s['event_type']) ?></span></td>
                            <td><a href="?detail=<?= (int)$s['id'] ?>"><strong><?= e($s['name']) ?></strong></a></td>
                            <td class="small"><?= e(date('d.m.Y', strtotime($s['effective_end']))) ?></td>
                            <td class="text-end"><?= (int)$s['days_overdue'] ?> Tage</td>
                            <td class="text-end">
                                <?php if ($s['open_leg_count'] > 0): ?>
                                    <span class="badge bg-danger"><?= (int)$s['open_leg_count'] ?></span>
                                <?php else: ?>
                                    <span class="text-body-secondary">0</span>
                                <?php endif; ?>
                            </td>
                            <td class="small">
                                <?php if ($s['open_leg_count'] > 0): ?>
                                    <span class="text-danger">Etappen sind nie beendet worden — Distanzen prüfen, dann abschließen.</span>
                                <?php elseif ($s['leg_count'] === 0): ?>
                                    <span class="text-body-secondary">Keine Etappen — vermutlich Fehlanlage, ggf. löschen.</span>
                                <?php else: ?>
                                    <span class="text-body-secondary">Alle Etappen fertig — der Aufräum-Cron schließt sie beim nächsten Lauf.</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="?detail=<?= (int)$s['id'] ?>" class="btn btn-sm btn-outline-info" title="Details">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <form method="post" class="d-inline" onsubmit="return confirm('Veranstaltung administrativ abschließen? Alle offenen Etappen werden geschlossen.');">
                                    <input type="hidden" name="action" value="force_complete">
                                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                    <button class="btn btn-sm btn-warning" title="Jetzt abschließen">
                                        <i class="bi bi-check2-circle"></i> Abschließen
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer small text-body-secondary">
                Solange eine Veranstaltung offen ist, erscheint sie im Dialog
                <em>„Fahrt anschließen"</em>. Der Cron <code>admin/close-stale-tours.php</code>
                schließt überfällige Veranstaltungen ohne offene Etappen automatisch —
                Einträge mit offenen Etappen bleiben bewusst hier stehen, weil dabei sonst
                Distanzen verloren gingen.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($detail): ?>
        <!-- Detail-Ansicht einer Tour -->
        <div class="card mb-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="mb-1"><?= e($detail['name']) ?> <span class="badge bg-secondary"><?= e($detail['event_type']) ?></span></h5>
                    <div class="small text-muted">
                        <?= e(date('d.m.Y', strtotime($detail['start_date']))) ?> – <?= e(date('d.m.Y', strtotime($detail['end_date']))) ?>
                        <?php if ($detail['location']): ?>&middot; <?= e($detail['location']) ?><?php endif; ?>
                        <?php if ($detail['organizer']): ?>&middot; <?= e($detail['organizer']) ?><?php endif; ?>
                    </div>
                </div>
                <a href="?" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x"></i> Schliessen</a>
            </div>
            <div class="card-body">
                <div class="row mb-3">
                    <div class="col-md-3"><strong>Etappen:</strong> <?= (int)$detail['leg_count'] ?></div>
                    <div class="col-md-3"><strong>Gesamt:</strong> <?= number_format((float)$detail['total_km'], 1, ',', '.') ?> km</div>
                    <div class="col-md-3"><strong>Status:</strong>
                        <?php if ((int)$detail['is_completed'] === 1): ?>
                            <span class="badge bg-success">Abgeschlossen</span>
                        <?php else: ?>
                            <span class="badge bg-warning text-dark">Aktiv</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($detail['planned_distance']): ?>
                        <div class="col-md-3"><strong>Geplant:</strong> <?= number_format((float)$detail['planned_distance'], 1, ',', '.') ?> km</div>
                    <?php endif; ?>
                </div>

                <?php if ($detail['description']): ?>
                    <p><?= nl2br(e($detail['description'])) ?></p>
                <?php endif; ?>

                <h6 class="mt-3">Etappen</h6>
                <table class="table table-sm">
                    <thead>
                        <tr><th>#</th><th>Datum</th><th>Boot</th><th>Strecke</th><th class="text-end">km</th><th>Crew</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach (($detail['legs'] ?? []) as $i => $leg):
                        $crewNames = [];
                        foreach (($leg['crew'] ?? []) as $c) {
                            if ($c['first_name']) {
                                $crewNames[] = $c['first_name'] . ' ' . $c['last_name'];
                            } elseif ($c['guest_display_name']) {
                                $crewNames[] = $c['guest_display_name'] . ' (extern)';
                            } elseif ($c['member_name']) {
                                $crewNames[] = $c['member_name'];
                            }
                        }
                    ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td class="small"><?= e(date('d.m.Y', strtotime($leg['start_date']))) ?></td>
                            <td><?= e($leg['boat_name_from_dict'] ?: $leg['boat_name']) ?></td>
                            <td><?= e($leg['route_custom'] ?: '—') ?></td>
                            <td class="text-end"><?= $leg['distance'] !== null ? number_format((float)$leg['distance'], 1, ',', '.') : '—' ?></td>
                            <td class="small"><?= e(implode(', ', $crewNames)) ?></td>
                            <td>
                                <?php if ((int)$leg['is_completed'] === 1): ?>
                                    <span class="badge bg-success">Fertig</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Offen</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h5 class="mb-0">Touren-Liste</h5>
            <form class="d-flex gap-2" method="get">
                <select name="event_type" class="form-select form-select-sm">
                    <option value="">Alle Typen</option>
                    <?php foreach (SessionGroupManager::EVENT_TYPES as $t): ?>
                        <option value="<?= $t ?>" <?= $filterType === $t ? 'selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Alle Status</option>
                    <option value="active"    <?= $filterStatus === 'active'    ? 'selected' : '' ?>>Aktiv</option>
                    <option value="completed" <?= $filterStatus === 'completed' ? 'selected' : '' ?>>Abgeschlossen</option>
                </select>
                <button class="btn btn-sm btn-primary">Filter</button>
            </form>
        </div>
        <div class="card-body p-0">
            <?php if (empty($tours)): ?>
                <div class="text-muted text-center py-5">Keine Touren gefunden.</div>
            <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped mb-0">
                    <thead>
                        <tr>
                            <th>Typ</th><th>Name</th><th>Ort</th><th>Datum</th>
                            <th class="text-end">Etappen</th><th class="text-end">km</th>
                            <th class="text-center">Teilnehmer</th>
                            <th>Status</th><th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($tours as $t):
                        $typeColors = ['Wanderfahrt'=>'primary','Regatta'=>'warning','Trainingslager'=>'info','Anderes'=>'secondary'];
                        $color = $typeColors[$t['event_type']] ?? 'secondary';
                        $typeLabel = $t['event_type'] === 'Regatta' ? 'Rennveranstaltung' : $t['event_type'];
                    ?>
                        <tr>
                            <td><span class="badge bg-<?= $color ?>"><?= e($typeLabel) ?></span></td>
                            <td>
                                <a href="?detail=<?= (int)$t['id'] ?>"><strong><?= e($t['name']) ?></strong></a>
                                <?php if ($t['organizer']): ?>
                                    <div class="small text-muted"><?= e($t['organizer']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($t['location'] ?? '—') ?></td>
                            <td class="small">
                                <?= e(date('d.m.Y', strtotime($t['start_date']))) ?>
                                <?php if ($t['end_date'] && $t['end_date'] !== $t['start_date']): ?>
                                    – <?= e(date('d.m.Y', strtotime($t['end_date']))) ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= (int)$t['leg_count'] ?></td>
                            <td class="text-end"><?= number_format((float)$t['total_km'], 1, ',', '.') ?></td>
                            <td class="text-center"><?= (int)$t['participants_count'] ?></td>
                            <td>
                                <?php if ((int)$t['is_completed'] === 1): ?>
                                    <span class="badge bg-success">Abgeschlossen</span>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark">Aktiv</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="?detail=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-info" title="Details">
                                    <i class="bi bi-eye"></i>
                                </a>
                                <?php if ((int)$t['is_completed'] === 0): ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Tour administrativ abschließen? Alle offenen Etappen werden geschlossen.');">
                                        <input type="hidden" name="action" value="force_complete">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                        <button class="btn btn-sm btn-outline-success" title="Abschließen erzwingen"><i class="bi bi-check2-circle"></i></button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="d-inline" onsubmit="return confirm('Tour wieder oeffnen?');">
                                        <input type="hidden" name="action" value="reopen">
                                        <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                        <button class="btn btn-sm btn-outline-warning" title="Wieder oeffnen"><i class="bi bi-arrow-counterclockwise"></i></button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" class="d-inline" onsubmit="return confirm('Tour löschen? Die einzelnen Trips bleiben erhalten, nur die Tour-Verknüpfung wird entfernt.');">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger" title="Löschen"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="alert alert-info mt-3 small">
        <i class="bi bi-info-circle"></i>
        Touren werden vom Mitglied am Kiosk gestartet (Trip-Modal &rarr; Fahrtart: <em>Wanderfahrt/Regatta/Trainingslager</em>)
        und über die persönliche Profil-Seite (<code>/statistik/</code>) abgeschlossen.
        Admin-Aktionen sind nur für Ausnahmefälle gedacht (z.&nbsp;B. wenn ein User die Tour-Beendigung vergisst).
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
