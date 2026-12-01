<?php
/**
 * Tracker-API: Session verwerfen (manueller Abbruch per Taster am Gerät)
 * POST JSON { session_id }
 *
 * Setzt die Session auf 'aborted', den Tracker zurück auf 'idle' und löscht
 * die bereits eingegangenen GPS-Punkte dieser Session. Keine Statistik.
 */

require_once __DIR__ . '/_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['error' => 'method', 'message' => 'POST required'], 405);
}

[$db, $tracker, $raw] = trackerAuth();

$in = $raw !== '' ? json_decode($raw, true) : null;
$sessionId = (int)($in['session_id'] ?? 0);
if ($sessionId <= 0) {
    jsonResponse(['error' => 'bad_body', 'message' => 'session_id required'], 400);
}

$s = $db->prepare("SELECT id, tracker_id, status FROM tracker_sessions WHERE id = :id LIMIT 1");
$s->execute(['id' => $sessionId]);
$session = $s->fetch();
if (!$session || (int)$session['tracker_id'] !== (int)$tracker['id']) {
    jsonResponse(['error' => 'session_mismatch', 'message' => 'session does not belong to tracker'], 403);
}

$db->beginTransaction();
try {
    if ($session['status'] !== 'finished' && $session['status'] !== 'aborted') {
        $db->prepare("UPDATE tracker_sessions SET status = 'aborted', ended_at = COALESCE(ended_at, NOW()) WHERE id = :id")
           ->execute(['id' => $sessionId]);
    }
    // Verworfene Fahrt: rohe Punkte entfernen (keine Auswertung gewuenscht).
    $db->prepare("DELETE FROM tracker_points WHERE session_id = :id")
       ->execute(['id' => $sessionId]);
    // evtl. vorhandene Teil-Statistik ebenfalls weg
    $db->prepare("DELETE FROM tracker_stats WHERE session_id = :id")
       ->execute(['id' => $sessionId]);
    $db->prepare("UPDATE tracker SET status = 'idle' WHERE id = :id")
       ->execute(['id' => $tracker['id']]);
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    error_log('[Kanuhub tracker session-abort] ' . $e->getMessage());
    jsonResponse(['error' => 'db_error', 'message' => 'update failed'], 500);
}

trackerLog('session-abort', ['sid' => $sessionId, 'tid' => (int)$tracker['id']]);
jsonResponse(['ok' => true, 'aborted' => $sessionId]);
