<?php
/**
 * Kanuhub Fahrtenbuch - Admin: Geisterfahrten beenden
 *
 * Listet Fahrten ohne Ende (end_date/end_time NULL, is_completed = 0), deren
 * Start laenger zurueckliegt als die eingestellte Karenz. Solche Fahrten
 * blockieren Boot und Crew in der Ueberschneidungspruefung
 * (includes/TripOverlap.php) und stehen dauerhaft in "Auf dem Wasser".
 *
 * Bewusst KEINE erfundenen Dauern: Standard-Endzeit ist die Startzeit
 * (Dauer 0 = "unbekannt"). Kennt der Admin das echte Ende, kann er es pro
 * Zeile eintragen. `distance` bleibt unangetastet.
 *
 * Abgrenzung zu close-stale-tours.php: der Cronjob schliesst ueberfaellige
 * VERANSTALTUNGEN (session_groups). Hier geht es um einzelne Fahrten.
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$db = Database::getInstance()->getConnection();

// Karenz in Stunden — ab wann gilt eine offene Fahrt als Geisterfahrt
$minAgeH = isset($_GET['min_age']) ? max(0, (int)$_GET['min_age']) : 48;

$successMessage = null;
$errorMessage   = null;

/** Erlaubte Tabellen — verhindert Injection ueber den Formularwert. */
function gt_tables(string $key): ?array
{
    $map = [
        'trips'   => ['trips',         'trip_crew',         'Fahrt'],
        'trailer' => ['trailer_trips', 'trailer_trip_crew', 'Anhänger'],
    ];
    return $map[$key] ?? null;
}

// ── Aktionen ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? null;

    if ($action === 'close') {
        // Erwartet: ids[] = "trips:123" plus optional end[trips:123] = "2026-09-09T17:30"
        $ids     = $_POST['ids'] ?? [];
        $ends    = $_POST['end'] ?? [];
        $closed  = 0;
        $skipped = [];

        foreach ((array)$ids as $key) {
            [$tableKey, $rawId] = array_pad(explode(':', (string)$key, 2), 2, null);
            $tables = gt_tables((string)$tableKey);
            $id     = (int)$rawId;

            if (!$tables || $id <= 0) {
                $skipped[] = htmlspecialchars((string)$key) . ' (ungültiger Schlüssel)';
                continue;
            }
            [$tripTable] = $tables;

            // Aktuellen Stand holen — nur wirklich offene Fahrten anfassen
            $stmt = $db->prepare("SELECT id, start_date, start_time, end_date, end_time, is_completed, comments
                                  FROM $tripTable WHERE id = :id LIMIT 1");
            $stmt->execute(['id' => $id]);
            $trip = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$trip) {
                $skipped[] = "#$id (nicht gefunden)";
                continue;
            }
            if ($trip['is_completed'] || ($trip['end_date'] && $trip['end_time'])) {
                $skipped[] = "#$id (inzwischen schon beendet)";
                continue;
            }

            $start = $trip['start_date'] . ' ' . $trip['start_time'];

            // Endzeit: Eingabe des Admins, sonst Startzeit (Dauer unbekannt)
            $raw = trim((string)($ends[$key] ?? ''));
            if ($raw !== '') {
                $ts = strtotime(str_replace('T', ' ', $raw));
                if ($ts === false) {
                    $skipped[] = "#$id (Endzeit nicht lesbar)";
                    continue;
                }
                $end = date('Y-m-d H:i:s', $ts);
                if ($end < $start) {
                    $skipped[] = "#$id (Ende liegt vor dem Start)";
                    continue;
                }
            } else {
                $end = $start;
            }

            $note = 'Administrativ beendet am ' . date('d.m.Y H:i')
                  . ($raw === '' ? ' (Dauer unbekannt)' : '');
            $comments = trim((string)$trip['comments']);
            $comments = $comments === '' ? $note : $comments . "\n" . $note;

            $upd = $db->prepare("UPDATE $tripTable
                                 SET end_date = :ed, end_time = :et,
                                     is_completed = 1, is_overdue = 0,
                                     comments = :comments
                                 WHERE id = :id");
            $upd->execute([
                'ed'       => substr($end, 0, 10),
                'et'       => substr($end, 11, 8),
                'comments' => $comments,
                'id'       => $id,
            ]);

            $closed++;
            error_log("[ghost-trips] $tripTable #$id beendet: $start -> $end");
        }

        if ($closed > 0) {
            $successMessage = $closed === 1
                ? '1 Geisterfahrt beendet.'
                : "$closed Geisterfahrten beendet.";
        }
        if ($skipped) {
            $errorMessage = 'Übersprungen: ' . implode(', ', $skipped);
        }
        if ($closed === 0 && !$skipped) {
            $errorMessage = 'Nichts ausgewählt.';
        }
    }
}

// ── Geisterfahrten laden ────────────────────────────────────────────
/** @return array<int,array<string,mixed>> */
function gt_load(PDO $db, string $tripTable, string $crewTable, string $kind, int $minAgeH): array
{
    $sql = "
        SELECT t.id,
               COALESCE(b.boat_name, t.boat_name, '—') AS boat,
               t.start_date, t.start_time, t.session_type, t.is_backlog,
               TIMESTAMPDIFF(HOUR, TIMESTAMP(t.start_date, t.start_time), NOW()) AS age_h,
               GROUP_CONCAT(
                   COALESCE(CONCAT(m.first_name, ' ', m.last_name), g.display_name, c.member_name)
                   ORDER BY c.seat_position SEPARATOR ', '
               ) AS crew
        FROM $tripTable t
        LEFT JOIN boats     b ON b.id = t.boat_id
        LEFT JOIN $crewTable c ON c.trip_id = t.id
        LEFT JOIN members   m ON m.id = c.member_id
        LEFT JOIN guests    g ON g.id = c.guest_id
        WHERE (t.end_date IS NULL OR t.end_time IS NULL)
          AND t.is_completed = 0
          AND TIMESTAMP(t.start_date, t.start_time) < DATE_SUB(NOW(), INTERVAL " . (int)$minAgeH . " HOUR)
        GROUP BY t.id
        ORDER BY t.start_date ASC, t.start_time ASC
    ";
    $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['kind']      = $kind;
        $r['table_key'] = $tripTable === 'trailer_trips' ? 'trailer' : 'trips';
    }
    return $rows;
}

$ghosts = array_merge(
    gt_load($db, 'trips',         'trip_crew',         'Fahrt',    $minAgeH),
    gt_load($db, 'trailer_trips', 'trailer_trip_crew', 'Anhänger', $minAgeH)
);

usort($ghosts, fn($a, $b) => [$a['start_date'], $a['start_time']] <=> [$b['start_date'], $b['start_time']]);

/**
 * Abgeschlossene Fahrten mit unplausibler Dauer — meist ein vertipptes Jahr
 * im Enddatum. Solche Zeilen sind KEINE Geisterfahrten (sie haben ein Ende),
 * blockieren aber ueber ihre gesamte Scheindauer jede Ueberschneidungspruefung.
 * Nur Anzeige: das Enddatum korrigiert man in /admin/trips.php.
 */
function gt_overlong(PDO $db, string $tripTable, string $crewTable, string $kind, int $maxDays): array
{
    $sql = "
        SELECT t.id,
               COALESCE(b.boat_name, t.boat_name, '—') AS boat,
               t.start_date, t.start_time, t.end_date, t.end_time, t.session_type,
               DATEDIFF(t.end_date, t.start_date) AS span_days,
               GROUP_CONCAT(
                   COALESCE(CONCAT(m.first_name, ' ', m.last_name), g.display_name, c.member_name)
                   ORDER BY c.seat_position SEPARATOR ', '
               ) AS crew
        FROM $tripTable t
        LEFT JOIN boats     b ON b.id = t.boat_id
        LEFT JOIN $crewTable c ON c.trip_id = t.id
        LEFT JOIN members   m ON m.id = c.member_id
        LEFT JOIN guests    g ON g.id = c.guest_id
        WHERE t.end_date IS NOT NULL AND t.end_time IS NOT NULL
          AND DATEDIFF(t.end_date, t.start_date) > " . (int)$maxDays . "
        GROUP BY t.id
        ORDER BY span_days DESC
    ";
    $rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['kind'] = $kind;
    }
    return $rows;
}

// 30 Tage: laenger als jede reale Wanderfahrt des Vereins
$overlongMaxDays = 30;
$overlong = array_merge(
    gt_overlong($db, 'trips',         'trip_crew',         'Fahrt',    $overlongMaxDays),
    gt_overlong($db, 'trailer_trips', 'trailer_trip_crew', 'Anhänger', $overlongMaxDays)
);
usort($overlong, fn($a, $b) => $b['span_days'] <=> $a['span_days']);

$multiDay = ['Wanderfahrt', 'Regatta', 'Trainingslager'];
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Geisterfahrten - <?= CLUB_NAME ?> Fahrtenbuch</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        .age-old  { color: #b45309; font-weight: 600; }
        .age-very { color: #b91c1c; font-weight: 700; }
        td.nowrap { white-space: nowrap; }
        .crew-cell { max-width: 260px; }
    </style>
</head>
<body>
    <nav class="navbar navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="/admin/">
                <i class="bi bi-ghost"></i> Administration – Geisterfahrten
            </a>
            <a href="/admin/" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left"></i> Zurück</a>
        </div>
    </nav>

    <div class="container mt-4 mb-5">
        <h2><i class="bi bi-ghost"></i> Geisterfahrten beenden</h2>
        <p class="text-muted">
            Fahrten ohne Endzeit, die nie abgeschlossen wurden. Sie stehen dauerhaft in
            „Auf dem Wasser“ und blockieren Boot und Crew bei neuen Fahrten.
        </p>

        <?php if ($successMessage): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle"></i> <?= htmlspecialchars($successMessage) ?></div>
        <?php endif; ?>
        <?php if ($errorMessage): ?>
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i> <?= $errorMessage ?></div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-body">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-auto">
                        <label class="form-label mb-1">Mindestalter</label>
                        <select name="min_age" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ([0 => 'alle offenen', 12 => 'älter als 12 h', 48 => 'älter als 48 h',
                                            168 => 'älter als 7 Tage', 504 => 'älter als 21 Tage'] as $h => $label): ?>
                                <option value="<?= $h ?>" <?= $minAgeH === $h ? 'selected' : '' ?>><?= $label ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <span class="text-muted small">
                            <?= count($ghosts) ?> Treffer.
                            Die Überschneidungsprüfung ignoriert offene Fahrten ab 48 h
                            (Wanderfahrt/Regatta/Trainingslager ab 21 Tagen).
                        </span>
                    </div>
                </form>
            </div>
        </div>

        <?php if (!$ghosts): ?>
            <div class="alert alert-info">
                <i class="bi bi-check2-circle"></i> Keine Geisterfahrten in diesem Zeitraum.
            </div>
        <?php else: ?>
        <form method="post" onsubmit="return confirm('Ausgewählte Fahrten beenden?');">
            <input type="hidden" name="action" value="close">

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle bg-white">
                    <thead class="table-light">
                        <tr>
                            <th style="width:2rem"><input type="checkbox" id="checkAll" class="form-check-input"></th>
                            <th>Art</th>
                            <th>Boot</th>
                            <th>Crew</th>
                            <th class="nowrap">Start</th>
                            <th class="nowrap">offen seit</th>
                            <th>Fahrtart</th>
                            <th style="width:14rem">Ende (optional)</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($ghosts as $g):
                        $key   = $g['table_key'] . ':' . $g['id'];
                        $days  = (int)floor(((int)$g['age_h']) / 24);
                        $cls   = $days >= 30 ? 'age-very' : ($days >= 2 ? 'age-old' : '');
                        $isMd  = in_array($g['session_type'], $multiDay, true);
                    ?>
                        <tr>
                            <td><input type="checkbox" class="form-check-input row-check"
                                       name="ids[]" value="<?= htmlspecialchars($key) ?>"></td>
                            <td class="nowrap">
                                <?php if ($g['kind'] === 'Anhänger'): ?>
                                    <span class="badge bg-secondary">Anhänger</span>
                                <?php else: ?>
                                    <span class="badge bg-light text-dark">Fahrt</span>
                                <?php endif; ?>
                                <span class="text-muted small">#<?= (int)$g['id'] ?></span>
                            </td>
                            <td><?= htmlspecialchars((string)$g['boat']) ?></td>
                            <td class="crew-cell small"><?= htmlspecialchars((string)($g['crew'] ?? '—')) ?></td>
                            <td class="nowrap"><?= date('d.m.Y H:i', strtotime($g['start_date'] . ' ' . $g['start_time'])) ?></td>
                            <td class="nowrap <?= $cls ?>">
                                <?= $days >= 1 ? $days . ' Tage' : (int)$g['age_h'] . ' h' ?>
                            </td>
                            <td class="nowrap small">
                                <?= htmlspecialchars((string)$g['session_type']) ?>
                                <?php if ($isMd): ?><i class="bi bi-calendar-range text-muted" title="mehrtägige Fahrtart"></i><?php endif; ?>
                                <?php if ($g['is_backlog']): ?><span class="badge bg-info text-dark">Nachtrag</span><?php endif; ?>
                            </td>
                            <td>
                                <input type="datetime-local" class="form-control form-control-sm"
                                       name="end[<?= htmlspecialchars($key) ?>]">
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex gap-2 align-items-center mt-3">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2-square"></i> Ausgewählte beenden
                </button>
                <span class="text-muted small">
                    Ohne Eintrag im Feld „Ende“ wird die <strong>Startzeit</strong> als Ende gesetzt
                    (Dauer 0 = unbekannt). Die Distanz bleibt unverändert — es werden keine
                    Kilometer erfunden. Jede Änderung wird in den Bemerkungen vermerkt.
                </span>
            </div>
        </form>
        <?php endif; ?>

        <?php if ($overlong): ?>
        <hr class="my-5">
        <h4><i class="bi bi-calendar-x"></i> Unplausibel lange Fahrten</h4>
        <p class="text-muted">
            Abgeschlossene Fahrten mit mehr als <?= (int)$overlongMaxDays ?> Tagen Dauer — fast immer
            ein vertipptes Jahr im Enddatum. Das sind keine Geisterfahrten, sie haben ein Ende.
            Sie blockieren aber über ihre ganze Scheindauer jede neue Fahrt mit demselben Boot
            oder derselben Crew. Enddatum in <a href="/admin/trips.php">Fahrten verwalten</a> korrigieren.
        </p>
        <div class="table-responsive">
            <table class="table table-sm table-hover align-middle bg-white">
                <thead class="table-light">
                    <tr>
                        <th>Art</th><th>Boot</th><th>Crew</th>
                        <th class="nowrap">Start</th><th class="nowrap">Ende</th>
                        <th class="nowrap">Dauer</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($overlong as $o): ?>
                    <tr>
                        <td class="nowrap">
                            <span class="badge bg-light text-dark"><?= htmlspecialchars((string)$o['kind']) ?></span>
                            <span class="text-muted small">#<?= (int)$o['id'] ?></span>
                        </td>
                        <td><?= htmlspecialchars((string)$o['boat']) ?></td>
                        <td class="crew-cell small"><?= htmlspecialchars((string)($o['crew'] ?? '—')) ?></td>
                        <td class="nowrap"><?= date('d.m.Y H:i', strtotime($o['start_date'] . ' ' . $o['start_time'])) ?></td>
                        <td class="nowrap"><?= date('d.m.Y H:i', strtotime($o['end_date'] . ' ' . $o['end_time'])) ?></td>
                        <td class="nowrap age-very"><?= (int)$o['span_days'] ?> Tage</td>
                        <td><a class="btn btn-sm btn-outline-secondary"
                               href="/admin/trips.php?search=<?= urlencode((string)$o['boat']) ?>">
                               <i class="bi bi-pencil"></i> korrigieren</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <p class="text-muted small mt-4">
            Zum Löschen statt Beenden: <a href="/admin/trips.php">Fahrten verwalten</a>.
            Überfällige Veranstaltungen (Wanderfahrten, Regatten) schließt
            <a href="/admin/session-groups.php">Veranstaltungen</a> bzw. der Cronjob
            <code>close-stale-tours.php</code>.
        </p>
    </div>

    <script>
        document.getElementById('checkAll')?.addEventListener('change', function () {
            document.querySelectorAll('.row-check').forEach(cb => { cb.checked = this.checked; });
        });
    </script>
</body>
</html>
