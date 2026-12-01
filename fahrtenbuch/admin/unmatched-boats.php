<?php
/**
 * Kanuhub Fahrtenbuch - Fahrten mit Fremdboot / nicht zugeordnetem Boot
 *
 * Fahrten, deren Boot nicht im Bestand war (boat_id = NULL, nur Freitext-Name —
 * z.B. "Fremdboot" aus App/V2 oder freie Eingabe in V1), können hier nachträglich
 * einem inzwischen angelegten Boot zugeordnet werden. Zuordnung pro Fahrt.
 *
 * Aktionen:
 *   - Zuordnen:   trips.boat_id setzen (+ Name aus dem Bestand übernehmen)
 *   - Ignorieren: bleibt Fremdboot, wird ausgeblendet
 *   - Rückgängig: Zuordnung/Ignorieren zurücknehmen (Originalname wird wiederhergestellt)
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$db = Database::getInstance()->getConnection();

// Protokoll (auch für "Rückgängig") — Sicherheitsnetz wie bei unmatched-persons
$db->exec("
    CREATE TABLE IF NOT EXISTS trip_boat_mapping (
        id INT AUTO_INCREMENT PRIMARY KEY,
        trip_id INT NOT NULL,
        status ENUM('matched', 'ignored') NOT NULL,
        original_name VARCHAR(255) NULL,
        original_type VARCHAR(50) NULL,
        original_seats TINYINT NULL,
        boat_id INT NULL,
        mapped_by VARCHAR(100) NULL,
        mapped_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_trip (trip_id),
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
");

$admin = $_SESSION['admin_username'] ?? 'admin';
$message = '';
$messageType = '';
$action = $_POST['action'] ?? '';

// Spalten aus Migration 2026-10 vorhanden?
$hasCustomCols = (bool)$db->query("SHOW COLUMNS FROM trips LIKE 'boat_type_custom'")->fetch();
$customSel = $hasCustomCols ? 't.boat_type_custom, t.boat_seats_custom' : 'NULL AS boat_type_custom, NULL AS boat_seats_custom';

// ── Zuordnen ─────────────────────────────────────────────────────────────
if ($action === 'match') {
    $tripId = (int)($_POST['trip_id'] ?? 0);
    $boatId = (int)($_POST['boat_id'] ?? 0);
    $force  = !empty($_POST['force']);

    $st = $db->prepare("SELECT t.id, t.boat_id, t.boat_name, t.start_date, t.start_time, t.end_date, t.end_time, t.is_completed, $customSel,
                               (SELECT COUNT(*) FROM trip_crew WHERE trip_id = t.id) AS crew_count
                        FROM trips t WHERE t.id = :id");
    $st->execute(['id' => $tripId]);
    $trip = $st->fetch(PDO::FETCH_ASSOC);
    $st = $db->prepare("SELECT id, boat_name, seats FROM boats WHERE id = :id");
    $st->execute(['id' => $boatId]);
    $boat = $st->fetch(PDO::FETCH_ASSOC);

    if (!$trip || !$boat) {
        $message = 'Fahrt oder Boot nicht gefunden.'; $messageType = 'danger';
    } elseif ($trip['boat_id']) {
        $message = 'Diese Fahrt ist bereits einem Boot zugeordnet.'; $messageType = 'warning';
    } else {
        // Überschneidung: war das Boot laut Fahrtenbuch zur selben Zeit schon unterwegs?
        $start = $trip['start_date'] . ' ' . $trip['start_time'];
        $end   = ($trip['end_date'] && $trip['end_time']) ? $trip['end_date'] . ' ' . $trip['end_time'] : null;
        $ov = $db->prepare("
            SELECT id, DATE_FORMAT(start_date, '%d.%m.%Y') AS d, TIME_FORMAT(start_time, '%H:%i') AS von,
                   TIME_FORMAT(end_time, '%H:%i') AS bis
            FROM trips
            WHERE boat_id = :boat AND id <> :tid
              AND TIMESTAMP(start_date, start_time) < COALESCE(:end1, DATE_ADD(:start1, INTERVAL 1 MINUTE))
              AND COALESCE(TIMESTAMP(end_date, end_time), DATE_ADD(TIMESTAMP(start_date, start_time), INTERVAL 1 MINUTE)) > :start2
            LIMIT 1
        ");
        $ov->execute(['boat' => $boatId, 'tid' => $tripId, 'end1' => $end, 'start1' => $start, 'start2' => $start]);
        $conflict = $ov->fetch(PDO::FETCH_ASSOC);

        if ($conflict && !$force) {
            $message = sprintf('%s war zu dieser Zeit schon auf einer anderen Fahrt (#%d, %s %s–%s). '
                . 'Falls das trotzdem stimmt: „Trotz Überschneidung zuordnen“ anhaken.',
                htmlspecialchars($boat['boat_name']), $conflict['id'], $conflict['d'], $conflict['von'], $conflict['bis'] ?: 'offen');
            $messageType = 'warning';
        } else {
            $db->beginTransaction();
            try {
                $db->prepare("
                    INSERT INTO trip_boat_mapping (trip_id, status, original_name, original_type, original_seats, boat_id, mapped_by)
                    VALUES (:tid, 'matched', :name, :type, :seats, :boat, :by)
                    ON DUPLICATE KEY UPDATE status = 'matched', boat_id = VALUES(boat_id),
                        mapped_by = VALUES(mapped_by), mapped_at = NOW()
                ")->execute([
                    'tid' => $tripId, 'name' => $trip['boat_name'], 'type' => $trip['boat_type_custom'],
                    'seats' => $trip['boat_seats_custom'], 'boat' => $boatId, 'by' => $admin,
                ]);
                $sql = "UPDATE trips SET boat_id = :boat, boat_name = :name" . ($hasCustomCols ? ", boat_type_custom = NULL, boat_seats_custom = NULL" : "") . " WHERE id = :tid AND boat_id IS NULL";
                $db->prepare($sql)->execute(['boat' => $boatId, 'name' => $boat['boat_name'], 'tid' => $tripId]);
                $db->commit();
                $message = sprintf('Fahrt #%d („%s“) wurde %s zugeordnet.', $tripId,
                    htmlspecialchars($trip['boat_name'] ?? ''), htmlspecialchars($boat['boat_name']));
                if ((int)$trip['crew_count'] > (int)$boat['seats']) {
                    $message .= sprintf(' Hinweis: Die Fahrt hat %d Personen, das Boot nur %d Sitzplätze.', $trip['crew_count'], $boat['seats']);
                }
                $messageType = 'success';
            } catch (\Throwable $e) {
                $db->rollBack();
                error_log('[admin/unmatched-boats] ' . $e->getMessage());
                $message = 'Zuordnung fehlgeschlagen.'; $messageType = 'danger';
            }
        }
    }
}

// ── Ignorieren (bleibt Fremdboot) ────────────────────────────────────────
if ($action === 'ignore') {
    $tripId = (int)($_POST['trip_id'] ?? 0);
    $st = $db->prepare("SELECT boat_name FROM trips WHERE id = :id AND boat_id IS NULL");
    $st->execute(['id' => $tripId]);
    if (($name = $st->fetchColumn()) !== false) {
        $db->prepare("
            INSERT INTO trip_boat_mapping (trip_id, status, original_name, mapped_by)
            VALUES (:tid, 'ignored', :name, :by)
            ON DUPLICATE KEY UPDATE status = 'ignored', mapped_by = VALUES(mapped_by), mapped_at = NOW()
        ")->execute(['tid' => $tripId, 'name' => $name, 'by' => $admin]);
        $message = 'Fahrt bleibt als Fremdboot und wird ausgeblendet.'; $messageType = 'info';
    }
}

// ── Rückgängig ───────────────────────────────────────────────────────────
if ($action === 'revert') {
    $tripId = (int)($_POST['trip_id'] ?? 0);
    $st = $db->prepare("SELECT * FROM trip_boat_mapping WHERE trip_id = :id");
    $st->execute(['id' => $tripId]);
    if ($map = $st->fetch(PDO::FETCH_ASSOC)) {
        $db->beginTransaction();
        try {
            if ($map['status'] === 'matched') {
                $sql = "UPDATE trips SET boat_id = NULL, boat_name = :name"
                     . ($hasCustomCols ? ", boat_type_custom = :type, boat_seats_custom = :seats" : "")
                     . " WHERE id = :tid";
                $params = ['name' => $map['original_name'], 'tid' => $tripId];
                if ($hasCustomCols) { $params['type'] = $map['original_type']; $params['seats'] = $map['original_seats']; }
                $db->prepare($sql)->execute($params);
            }
            $db->prepare("DELETE FROM trip_boat_mapping WHERE trip_id = :id")->execute(['id' => $tripId]);
            $db->commit();
            $message = 'Zurückgesetzt – die Fahrt ist wieder offen.'; $messageType = 'info';
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('[admin/unmatched-boats] revert ' . $e->getMessage());
            $message = 'Zurücksetzen fehlgeschlagen.'; $messageType = 'danger';
        }
    }
}

// ── Daten laden ──────────────────────────────────────────────────────────
$filter = $_GET['status'] ?? 'pending';
if (!in_array($filter, ['pending', 'ignored', 'matched'], true)) $filter = 'pending';
$q = trim($_GET['q'] ?? '');

$crewSql = "(SELECT GROUP_CONCAT(COALESCE(CONCAT(m.first_name, ' ', m.last_name), tc.member_name) ORDER BY tc.seat_position SEPARATOR ', ')
             FROM trip_crew tc LEFT JOIN members m ON m.id = tc.member_id WHERE tc.trip_id = t.id)";

if ($filter === 'matched') {
    $sql = "SELECT t.id, t.start_date, t.start_time, t.distance, t.is_completed, $crewSql AS crew,
                   map.original_name, map.original_type, map.original_seats, map.mapped_by, map.mapped_at, b.boat_name AS mapped_boat
            FROM trip_boat_mapping map
            JOIN trips t ON t.id = map.trip_id
            LEFT JOIN boats b ON b.id = map.boat_id
            WHERE map.status = 'matched'" . ($q !== '' ? " AND map.original_name LIKE :q" : "") . "
            ORDER BY map.mapped_at DESC LIMIT 300";
} else {
    $sql = "SELECT t.id, t.boat_name, $customSel, t.start_date, t.start_time, t.end_time, t.distance, t.is_completed, $crewSql AS crew,
                   map.mapped_by, map.mapped_at
            FROM trips t
            LEFT JOIN trip_boat_mapping map ON map.trip_id = t.id
            WHERE t.boat_id IS NULL
              AND " . ($filter === 'ignored' ? "map.status = 'ignored'" : "map.trip_id IS NULL") .
              ($q !== '' ? " AND t.boat_name LIKE :q" : "") . "
            ORDER BY t.start_date DESC, t.start_time DESC LIMIT 300";
}
$st = $db->prepare($sql);
$st->execute($q !== '' ? ['q' => '%' . $q . '%'] : []);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

$counts = [
    'pending' => (int)$db->query("SELECT COUNT(*) FROM trips t LEFT JOIN trip_boat_mapping map ON map.trip_id = t.id WHERE t.boat_id IS NULL AND map.trip_id IS NULL")->fetchColumn(),
    'ignored' => (int)$db->query("SELECT COUNT(*) FROM trip_boat_mapping WHERE status = 'ignored'")->fetchColumn(),
    'matched' => (int)$db->query("SELECT COUNT(*) FROM trip_boat_mapping WHERE status = 'matched'")->fetchColumn(),
];

// Boote für die Auswahl (inkl. ausgeschiedener, damit auch alte Fahrten zugeordnet werden können)
$boats = $db->query("
    SELECT id, boat_name, boat_type, seats, (valid_until IS NOT NULL AND valid_until < CURDATE()) AS retired
    FROM boats WHERE boat_type <> 'Anhänger'
    ORDER BY retired, boat_name
")->fetchAll(PDO::FETCH_ASSOC);

/** Bestes Boot zum Freitext vorschlagen (gleicher bzw. enthaltener Name) */
function suggestBoat(?string $name, array $boats): ?int {
    $n = mb_strtolower(trim((string)$name));
    if ($n === '') return null;
    foreach ($boats as $b) if (mb_strtolower($b['boat_name']) === $n) return (int)$b['id'];
    foreach ($boats as $b) {
        $bn = mb_strtolower($b['boat_name']);
        if (mb_strlen($bn) >= 4 && (str_contains($n, $bn) || str_contains($bn, $n))) return (int)$b['id'];
    }
    return null;
}
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fremdboote zuordnen – <?= CLUB_NAME ?> Fahrtenbuch</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        .stat-card { text-align: center; padding: 15px; border-radius: 8px; }
        .stat-card .num { font-size: 2em; font-weight: bold; }
        td .form-select { min-width: 220px; }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="/admin/"><i class="bi bi-question-diamond"></i> Administration – Fremdboote zuordnen</a>
            <a href="/admin/" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Zurück</a>
        </div>
    </nav>

    <div class="container-fluid mt-4" style="max-width:1400px">
        <h2><i class="bi bi-question-diamond"></i> Fahrten mit Fremdboot / nicht zugeordnetem Boot</h2>
        <p class="text-muted">
            Fahrten, deren Boot beim Eintragen nicht im Bestand war (nur Freitext-Name). Wurde das Boot inzwischen
            angelegt, kann hier jede Fahrt einzeln dem richtigen Boot zugeordnet werden.
        </p>

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show">
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!$hasCustomCols): ?>
            <div class="alert alert-secondary small">Hinweis: Migration <code>2026-10_app_extension.sql</code> ist noch nicht ausgeführt – Bootstyp/Sitzplätze von Fremdbooten werden daher nicht angezeigt.</div>
        <?php endif; ?>

        <div class="row g-3 mb-3">
            <div class="col-md-4"><div class="stat-card bg-warning bg-opacity-10 border border-warning">
                <div class="num text-warning"><?= $counts['pending'] ?></div><small class="text-muted">Offen</small></div></div>
            <div class="col-md-4"><div class="stat-card bg-success bg-opacity-10 border border-success">
                <div class="num text-success"><?= $counts['matched'] ?></div><small class="text-muted">Zugeordnet</small></div></div>
            <div class="col-md-4"><div class="stat-card bg-secondary bg-opacity-10 border border-secondary">
                <div class="num text-secondary"><?= $counts['ignored'] ?></div><small class="text-muted">Bleibt Fremdboot</small></div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
            <ul class="nav nav-tabs flex-grow-1">
                <li class="nav-item"><a class="nav-link <?= $filter === 'pending' ? 'active' : '' ?>" href="?status=pending"><i class="bi bi-clock"></i> Offen <span class="badge bg-warning text-dark"><?= $counts['pending'] ?></span></a></li>
                <li class="nav-item"><a class="nav-link <?= $filter === 'matched' ? 'active' : '' ?>" href="?status=matched"><i class="bi bi-check-circle"></i> Zugeordnet</a></li>
                <li class="nav-item"><a class="nav-link <?= $filter === 'ignored' ? 'active' : '' ?>" href="?status=ignored"><i class="bi bi-eye-slash"></i> Bleibt Fremdboot</a></li>
            </ul>
            <form class="d-flex gap-2" method="get">
                <input type="hidden" name="status" value="<?= $e($filter) ?>">
                <input class="form-control form-control-sm" name="q" value="<?= $e($q) ?>" placeholder="Bootsname filtern …">
                <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-search"></i></button>
            </form>
        </div>

        <?php if (!$rows): ?>
            <div class="alert alert-info">Keine Einträge.</div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
            <?php if ($filter === 'matched'): ?>
                <tr><th>#</th><th>Datum</th><th>Ursprünglicher Name</th><th>Zugeordnet zu</th><th>Crew</th><th>km</th><th>Von / am</th><th></th></tr>
            <?php else: ?>
                <tr><th>#</th><th>Datum</th><th>Boot (Freitext)</th><th>Crew</th><th>km</th><th>Boot zuordnen</th><th></th></tr>
            <?php endif; ?>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="text-muted small"><?= (int)$r['id'] ?><?= !$r['is_completed'] ? ' <span class="badge bg-info">läuft</span>' : '' ?></td>
                    <td class="small text-nowrap"><?= date('d.m.Y', strtotime($r['start_date'])) ?> <?= substr($r['start_time'], 0, 5) ?></td>
                <?php if ($filter === 'matched'): ?>
                    <td><?= $e($r['original_name']) ?>
                        <?php if ($r['original_type'] || $r['original_seats']): ?><div class="small text-muted"><?= $e(trim(($r['original_type'] ?? '') . ' · ' . ($r['original_seats'] ? $r['original_seats'] . ' Pl.' : ''), ' ·')) ?></div><?php endif; ?></td>
                    <td><strong><?= $e($r['mapped_boat']) ?></strong></td>
                    <td class="small"><?= $e($r['crew']) ?></td>
                    <td class="small"><?= $r['distance'] !== null ? number_format((float)$r['distance'], 1, ',', '') : '–' ?></td>
                    <td class="small text-muted"><?= $e($r['mapped_by']) ?><br><?= date('d.m.Y H:i', strtotime($r['mapped_at'])) ?></td>
                    <td>
                        <form method="post" onsubmit="return confirm('Zuordnung zurücknehmen? Die Fahrt wird wieder zum Fremdboot.')">
                            <input type="hidden" name="action" value="revert"><input type="hidden" name="trip_id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise"></i> Rückgängig</button>
                        </form>
                    </td>
                <?php else: ?>
                    <?php $sugg = suggestBoat($r['boat_name'], $boats); ?>
                    <td><strong><?= $e($r['boat_name'] ?: '—') ?></strong>
                        <?php if ($r['boat_type_custom'] || $r['boat_seats_custom']): ?><div class="small text-muted"><?= $e(trim(($r['boat_type_custom'] ?? '') . ' · ' . ($r['boat_seats_custom'] ? $r['boat_seats_custom'] . ' Pl.' : ''), ' ·')) ?></div><?php endif; ?></td>
                    <td class="small"><?= $e($r['crew']) ?></td>
                    <td class="small"><?= $r['distance'] !== null ? number_format((float)$r['distance'], 1, ',', '') : '–' ?></td>
                    <td>
                        <form method="post" class="d-flex flex-wrap gap-2 align-items-center">
                            <input type="hidden" name="action" value="match">
                            <input type="hidden" name="trip_id" value="<?= (int)$r['id'] ?>">
                            <select name="boat_id" class="form-select form-select-sm" required>
                                <option value="">– Boot wählen –</option>
                                <?php foreach ($boats as $b): ?>
                                    <option value="<?= (int)$b['id'] ?>" <?= $sugg === (int)$b['id'] ? 'selected' : '' ?>>
                                        <?= $e($b['boat_name']) ?> (<?= $e($b['boat_type']) ?>, <?= (int)$b['seats'] ?> Pl.)<?= $b['retired'] ? ' – ausgeschieden' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <label class="small text-muted"><input type="checkbox" name="force" value="1"> trotz Überschneidung</label>
                            <button class="btn btn-sm btn-success"><i class="bi bi-link-45deg"></i> Zuordnen</button>
                        </form>
                        <?php if ($sugg): ?><div class="small text-success mt-1"><i class="bi bi-lightbulb"></i> Vorschlag anhand des Namens</div><?php endif; ?>
                    </td>
                    <td>
                        <?php if ($filter === 'pending'): ?>
                        <form method="post">
                            <input type="hidden" name="action" value="ignore"><input type="hidden" name="trip_id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary" title="Bleibt Fremdboot, ausblenden"><i class="bi bi-eye-slash"></i></button>
                        </form>
                        <?php else: ?>
                        <form method="post">
                            <input type="hidden" name="action" value="revert"><input type="hidden" name="trip_id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary" title="Wieder als offen anzeigen"><i class="bi bi-arrow-counterclockwise"></i></button>
                        </form>
                        <?php endif; ?>
                    </td>
                <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php if (count($rows) >= 300): ?><p class="small text-muted">Es werden die neuesten 300 Einträge angezeigt – bitte über den Namensfilter eingrenzen.</p><?php endif; ?>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
