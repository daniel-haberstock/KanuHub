<?php
/**
 * Gemeinsame Lese-Helfer für Fahrten/Boote aus der Fahrtenbuch-DB (fb_db()).
 * Schreiben läuft über fb_client.php → Fahrtenbuch-API.
 */
require_once __DIR__ . '/db.php';

/** Vereinsboot = Name beginnt mit dem Vereinskürzel (wie CLUB_BOAT_PREFIX im Fahrtenbuch) */
function fb_is_club_boat(?string $name): bool {
    $prefix = defined('CLUB_SHORT_NAME') ? CLUB_SHORT_NAME : 'KH';
    return $name !== null && stripos(trim($name), $prefix) === 0;
}

/** Lesbares Streckenlabel aus Route oder Freitext */
function fb_route_label(array $r): ?string {
    if (!empty($r['route_description'])) return $r['route_description'];
    if (!empty($r['start_point']))       return $r['start_point'] . ' – ' . $r['end_point'];
    return $r['route_custom'] ?: null;
}

/**
 * Alle laufenden Fahrten (is_completed = 0) inkl. Crew.
 * Ältere Leichen (> 21 Tage) werden ignoriert (die räumt close-stale-tours auf).
 */
function fb_laufende_fahrten(PDO $fb, ?int $meId = null): array {
    $rows = $fb->query("
        SELECT t.id, t.boat_id, COALESCE(b.boat_name, t.boat_name) AS boat,
               COALESCE(b.boat_type, t.boat_type_custom) AS boat_type,
               b.owner_member_id, t.boat_id IS NULL AS is_foreign,
               t.start_date, t.start_time, t.end_date, t.end_time,
               t.session_type, t.session_group_id, t.route_id, t.route_custom,
               t.trip_group_id, tg.name AS trip_group_name,
               r.description AS route_description, r.start_point, r.end_point, r.distance AS route_distance
        FROM trips t
        LEFT JOIN boats  b ON b.id = t.boat_id
        LEFT JOIN routes r ON r.id = t.route_id
        LEFT JOIN trip_groups tg ON tg.id = t.trip_group_id
        WHERE t.is_completed = 0
          AND t.start_date >= CURDATE() - INTERVAL 21 DAY
        ORDER BY t.start_date DESC, t.start_time DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return [];

    $ids = array_map(fn($r) => (int)$r['id'], $rows);
    $in  = implode(',', $ids);
    $crewByTrip = [];
    foreach ($fb->query("
        SELECT tc.trip_id, tc.member_id, tc.seat_position,
               COALESCE(CONCAT(m.first_name, ' ', m.last_name), tc.member_name) AS name
        FROM trip_crew tc
        LEFT JOIN members m ON m.id = tc.member_id
        WHERE tc.trip_id IN ($in)
        ORDER BY tc.seat_position
    ")->fetchAll(PDO::FETCH_ASSOC) as $c) {
        $crewByTrip[(int)$c['trip_id']][] = [
            'member_id' => $c['member_id'] ? (int)$c['member_id'] : null,
            'name'      => $c['name'],
            'is_guest'  => !$c['member_id'],
        ];
    }

    $now = time();
    $out = [];
    foreach ($rows as $r) {
        $id   = (int)$r['id'];
        $crew = $crewByTrip[$id] ?? [];
        $startTs = strtotime($r['start_date'] . ' ' . $r['start_time']);
        $plannedTs = ($r['end_date'] && $r['end_time']) ? strtotime($r['end_date'] . ' ' . $r['end_time']) : null;
        $out[] = [
            'trip_id'       => $id,
            'boat'          => $r['boat'],
            'boat_id'       => $r['boat_id'] ? (int)$r['boat_id'] : null,
            'boat_type'     => $r['boat_type'],
            'is_club_boat'  => $r['boat_id'] && fb_is_club_boat($r['boat']),
            'is_private'    => $r['boat_id'] && !fb_is_club_boat($r['boat']),
            'is_foreign'    => (bool)$r['is_foreign'],
            'session_type'  => $r['session_type'],
            'is_tour'       => !empty($r['session_group_id']),
            // Gemeinsame Ausfahrt (trip_groups) — Boote, die zusammen unterwegs sind
            'group_id'      => $r['trip_group_id'] ? (int)$r['trip_group_id'] : null,
            'group_name'    => $r['trip_group_name'] ?: null,
            'since'         => date('H:i', $startTs),
            'since_ts'      => $startTs,
            'start_date'    => $r['start_date'],
            'planned_end'   => $plannedTs ? date('H:i', $plannedTs) : null,
            'is_overdue'    => $plannedTs !== null && $plannedTs < $now,
            'route_id'      => $r['route_id'] ? (int)$r['route_id'] : null,
            'route_custom'  => $r['route_custom'],
            'route_label'   => fb_route_label($r),
            'route_km'      => $r['route_distance'] !== null ? (float)$r['route_distance'] : null,
            'crew'          => $crew,
            'mine'          => $meId !== null && in_array($meId, array_column($crew, 'member_id'), true),
        ];
    }
    return $out;
}

/**
 * Rechte an laufenden Fahrten aus Sicht von $meId (Fahrtenbuch-member_id).
 *   can_end   — eigene Fahrt oder ein Boot derselben gemeinsamen Ausfahrt
 *   can_join  — fremde Fahrt, ich bin nicht auf dem Wasser, keine Wanderfahrt-Etappe
 * Setzt die beiden Flags direkt in $fahrten (Ergebnis von fb_laufende_fahrten).
 */
function fb_fahrt_rechte(array &$fahrten, ?int $meId): void {
    $meineGruppen = [];
    $binDraussen  = false;
    foreach ($fahrten as $f) {
        if (!$f['mine']) continue;
        $binDraussen = true;
        if ($f['group_id']) $meineGruppen[$f['group_id']] = true;
    }
    foreach ($fahrten as &$f) {
        $f['can_end']  = $meId !== null && ($f['mine'] || ($f['group_id'] && isset($meineGruppen[$f['group_id']])));
        $f['can_join'] = $meId !== null && !$binDraussen && !$f['is_tour'];
    }
    unset($f);
}

/** Darf $meId die laufende Fahrt $tripId beenden? Gleiche Regel wie can_end oben. */
function fb_darf_fahrt_beenden(PDO $fb, int $tripId, int $meId): bool {
    $st = $fb->prepare("
        SELECT 1 FROM trips t
        WHERE t.id = :tid AND t.is_completed = 0 AND (
              EXISTS (SELECT 1 FROM trip_crew tc WHERE tc.trip_id = t.id AND tc.member_id = :me1)
           OR (t.trip_group_id IS NOT NULL AND EXISTS (
                  SELECT 1 FROM trips t2 JOIN trip_crew tc2 ON tc2.trip_id = t2.id
                  WHERE t2.trip_group_id = t.trip_group_id AND t2.is_completed = 0 AND tc2.member_id = :me2)))
        LIMIT 1");
    $st->execute(['tid' => $tripId, 'me1' => $meId, 'me2' => $meId]);
    return (bool)$st->fetchColumn();
}

/** Alle Standardstrecken: [{id, label, km}] */
function fb_strecken(PDO $fb): array {
    $rows = $fb->query("
        SELECT id, start_point, end_point, description, distance
        FROM routes
        ORDER BY COALESCE(NULLIF(description, ''), CONCAT(start_point, ' – ', end_point))
    ")->fetchAll(PDO::FETCH_ASSOC);
    return array_map(fn($r) => [
        'id'    => (int)$r['id'],
        'label' => $r['description'] ?: ($r['start_point'] . ' – ' . $r['end_point']),
        'km'    => (float)$r['distance'],
    ], $rows);
}

/** Zuletzt gefahrene Strecken eines Mitglieds (je Strecke einmal): [{route_id, label, km}] */
function fb_zuletzt_gefahren(PDO $fb, int $memberId, int $limit = 5): array {
    $st = $fb->prepare("
        SELECT t.route_id, t.route_custom, MAX(t.distance) AS km,
               r.description AS route_description, r.start_point, r.end_point,
               MAX(CONCAT(t.start_date, ' ', t.start_time)) AS zuletzt
        FROM trips t
        JOIN trip_crew tc ON tc.trip_id = t.id AND tc.member_id = ?
        LEFT JOIN routes r ON r.id = t.route_id
        WHERE t.is_completed = 1 AND t.distance > 0
          AND (t.route_id IS NOT NULL OR (t.route_custom IS NOT NULL AND t.route_custom <> ''))
        GROUP BY t.route_id, t.route_custom, r.description, r.start_point, r.end_point
        ORDER BY zuletzt DESC
        LIMIT " . max(1, min(20, $limit)));
    $st->execute([$memberId]);
    return array_map(fn($r) => [
        'route_id' => $r['route_id'] ? (int)$r['route_id'] : null,
        'label'    => fb_route_label($r),
        'km'       => (float)$r['km'],
    ], $st->fetchAll(PDO::FETCH_ASSOC));
}


