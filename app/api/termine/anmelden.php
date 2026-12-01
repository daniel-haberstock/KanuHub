<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['POST', 'DELETE'])) json_error(405, 'Nur POST/DELETE erlaubt');

csrf_check();

$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$termin_id = trim($body['termin_id']    ?? $_GET['termin_id']    ?? '');
$termin_dt = trim($body['termin_datum'] ?? $_GET['termin_datum'] ?? '');
if (!$termin_id) json_error(400, 'termin_id erforderlich');
if (!$termin_dt || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_dt)) {
    json_error(400, 'termin_datum (YYYY-MM-DD) erforderlich');
}

$pdo = db();

if ($method === 'POST') {
    // Abgesagte Termine blockieren
    try {
        $stmtCancel = $pdo->prepare("SELECT abgesagt_am, abgesagt_grund FROM termine_meta WHERE termin_id_extern = ?");
        $stmtCancel->execute([$termin_id]);
        $cancelRow = $stmtCancel->fetch(PDO::FETCH_ASSOC);
        if ($cancelRow && !empty($cancelRow['abgesagt_am'])) {
            json_error(410, "Termin abgesagt: " . ($cancelRow['abgesagt_grund'] ?? ''));
        }
    } catch (Throwable $e) { /* Spalte nicht da — Migration 032 fehlt */ }

    // Kapazitätsprüfung wenn max_teilnehmer in termine_meta gesetzt
    try {
        $stmtMax = $pdo->prepare("SELECT max_teilnehmer FROM termine_meta WHERE termin_id_extern = ?");
        $stmtMax->execute([$termin_id]);
        $max = $stmtMax->fetchColumn();
        if ($max !== false && $max !== null && (int)$max > 0) {
            $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM termin_anmeldungen
                WHERE termin_id = ? AND termin_datum = ? AND status = 'angemeldet' AND user_id <> ?");
            $stmtCnt->execute([$termin_id, $termin_dt, $user['user_id']]);
            if ((int)$stmtCnt->fetchColumn() >= (int)$max) {
                json_error(409, "Termin ist ausgebucht ($max Plätze)");
            }
        }
    } catch (Throwable $e) { /* termine_meta evtl. nicht da — egal */ }

    $stmt = $pdo->prepare("
        INSERT INTO termin_anmeldungen (termin_id, termin_datum, user_id, status)
        VALUES (?, ?, ?, 'angemeldet')
        ON DUPLICATE KEY UPDATE status = 'angemeldet'
    ");
    $stmt->execute([$termin_id, $termin_dt, $user['user_id']]);
    json_ok(['ok' => true]);
}

// DELETE
$stmt = $pdo->prepare("
    UPDATE termin_anmeldungen SET status = 'abgemeldet'
    WHERE termin_id = ? AND termin_datum = ? AND user_id = ?
");
$stmt->execute([$termin_id, $termin_dt, $user['user_id']]);
json_ok(['ok' => true]);
