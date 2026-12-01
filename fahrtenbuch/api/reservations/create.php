<?php
/**
 * API: Reservierung erstellen
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../_auth_write.php';
$auth = requireWriteAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

$db = null;
try {
    $db = Database::getInstance()->getConnection();
    $tz = new DateTimeZone('Europe/Berlin');

    $boatId     = (int)($_POST['boat'] ?? 0);
    $memberName = trim($_POST['member_name'] ?? '');
    $memberId   = (int)($_POST['member_id'] ?? 0) ?: null;
    $startDate  = trim($_POST['start_date'] ?? '');
    $startTime  = substr(trim($_POST['start_time'] ?? ''), 0, 5);
    $endDate    = trim($_POST['end_date'] ?? '');
    $endTime    = substr(trim($_POST['end_time'] ?? ''), 0, 5);
    $reason     = trim($_POST['reason'] ?? '');
    $phone      = trim($_POST['phone'] ?? '') ?: null;
    $waterId    = (int)($_POST['water_id'] ?? 0) ?: null;
    // Admin-Override (kein 14-Tage-Limit) nur für Server-zu-Server-Aufrufe mit API-Token
    $adminOverride = ($auth['via'] ?? '') === 'bearer'
        && isset($_POST['admin_override']) && $_POST['admin_override'] === 'true';

    if (!$boatId || $memberName === '' || $reason === '' || !$startDate || !$startTime || !$endDate || !$endTime) {
        jsonResponse(['success' => false, 'message' => 'Alle Pflichtfelder müssen ausgefüllt sein'], 400);
    }
    $start = DateTime::createFromFormat('!Y-m-d H:i', "$startDate $startTime", $tz);
    $end   = DateTime::createFromFormat('!Y-m-d H:i', "$endDate $endTime", $tz);
    if (!$start || !$end) {
        jsonResponse(['success' => false, 'message' => 'Ungültiges Datum oder Uhrzeit'], 400);
    }
    if ($end <= $start) {
        jsonResponse(['success' => false, 'message' => 'Das Ende muss nach dem Beginn liegen'], 400);
    }
    if ($start < new DateTime('-15 minutes', $tz)) {
        jsonResponse(['success' => false, 'message' => 'Der Beginn liegt in der Vergangenheit'], 400);
    }
    if (!$adminOverride) {
        // Einheitliche Regel (App, Proxy, Fahrtenbuch): Starttag höchstens heute + 14 Kalendertage
        if ($start > new DateTime('today +14 days 23:59:59', $tz)) {
            jsonResponse(['success' => false, 'message' => 'Reservierungen können nur bis zu 14 Tage im Voraus erstellt werden'], 400);
        }
        if ((clone $start)->modify('+14 days') < $end) {
            jsonResponse(['success' => false, 'message' => 'Eine Reservierung darf höchstens 14 Tage dauern'], 400);
        }
    }

    $startSql = $start->format('Y-m-d H:i:s');
    $endSql   = $end->format('Y-m-d H:i:s');

    $db->beginTransaction();

    // Boot sperren (serialisiert parallele Reservierungen desselben Boots)
    $st = $db->prepare("SELECT id, boat_name FROM boats WHERE id = :id AND (valid_until IS NULL OR valid_until >= CURDATE()) FOR UPDATE");
    $st->execute(['id' => $boatId]);
    $boat = $st->fetch();
    if (!$boat) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Boot nicht gefunden'], 404);
    }

    // Boot wegen Schaden gesperrt?
    $st = $db->prepare("SELECT damage_description FROM boat_damages
                        WHERE boat_id = :id AND is_fixed = 0 AND damage_type = 'Boot nicht nutzbar'
                        ORDER BY created_at DESC LIMIT 1");
    $st->execute(['id' => $boatId]);
    $lock = $st->fetchColumn();
    if ($lock !== false) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Boot ist gesperrt: ' . $lock], 409);
    }

    // Überschneidung mit bestehenden Einzel-Reservierungen (halboffene Intervalle:
    // 10–12 und 12–14 überschneiden sich nicht)
    $st = $db->prepare("SELECT COALESCE(CONCAT(m.first_name, ' ', m.last_name), br.member_name) AS who,
                               DATE_FORMAT(br.reservation_start, '%d.%m. %H:%i') AS von,
                               DATE_FORMAT(br.reservation_end,   '%d.%m. %H:%i') AS bis
                        FROM boat_reservations br
                        LEFT JOIN members m ON m.id = br.member_id
                        WHERE br.boat_id = :id
                          AND COALESCE(br.reservation_type, 'ONETIME') = 'ONETIME'
                          AND br.reservation_start < :end_dt AND br.reservation_end > :start_dt
                        LIMIT 1");
    $st->execute(['id' => $boatId, 'start_dt' => $startSql, 'end_dt' => $endSql]);
    if ($c = $st->fetch()) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => sprintf('%s ist bereits reserviert (%s – %s, %s)',
            $boat['boat_name'], $c['von'], $c['bis'], $c['who'])], 409);
    }

    // Boot gerade auf dem Wasser und Reservierung beginnt in Kürze?
    if ($start < new DateTime('+30 minutes', $tz)) {
        $st = $db->prepare("SELECT 1 FROM trips WHERE boat_id = :id AND is_completed = 0 LIMIT 1");
        $st->execute(['id' => $boatId]);
        if ($st->fetchColumn()) {
            $db->rollBack();
            jsonResponse(['success' => false, 'message' => $boat['boat_name'] . ' ist gerade auf dem Wasser'], 409);
        }
    }

    $stmt = $db->prepare("
        INSERT INTO boat_reservations (boat_id, member_id, member_name, reservation_start, reservation_end, reason, phone, water_id)
        VALUES (:boat_id, :member_id, :member_name, :reservation_start, :reservation_end, :reason, :phone, :water_id)
    ");
    $stmt->execute([
        'boat_id'           => $boatId,
        'member_id'         => $memberId,
        'member_name'       => $memberName,
        'reservation_start' => $startSql,
        'reservation_end'   => $endSql,
        'reason'            => $reason,
        'phone'             => $phone,
        'water_id'          => $waterId,
    ]);
    $newId = (int)$db->lastInsertId();
    $db->commit();

    jsonResponse(['success' => true, 'message' => 'Reservierung erfolgreich erstellt', 'reservation_id' => $newId]);

} catch (\Throwable $e) {
    if ($db && $db->inTransaction()) $db->rollBack();
    error_log('[Kanuhub api/reservations/create.php] Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Reservierung konnte nicht gespeichert werden'], 500);
}
