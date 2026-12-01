<?php
/**
 * Termin absagen (POST) bzw. reaktivieren (DELETE).
 *
 * - POST:   Nur Vorstand. Setzt termine_meta.abgesagt_* + sendet Push an Teilnehmer
 *           (sowohl explizit Angemeldete als auch Opt-out-Trainingsgruppen-Mitglieder).
 * - DELETE: Nur Super-Admin. Reaktiviert den Termin (kein Push).
 *
 * Body / Query: termin_id (Pflicht), grund (POST, mind. 3 Zeichen)
 */

require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/push.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['POST', 'DELETE'], true)) json_error(405, 'Nur POST/DELETE');
csrf_check();

$body         = json_decode(file_get_contents('php://input'), true) ?? [];
$termin_id    = trim($body['termin_id']    ?? $_GET['termin_id']    ?? '');
$termin_datum = trim($body['termin_datum'] ?? $_GET['termin_datum'] ?? '');
if ($termin_id === '')    json_error(400, 'termin_id erforderlich');
if ($termin_datum === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
    json_error(400, 'termin_datum (YYYY-MM-DD) erforderlich — wiederkehrende Termine werden pro Datum abgesagt');
}

$pdo = db();

if ($method === 'POST') {
    if (($user['rolle'] ?? '') !== 'vorstand') {
        json_error(403, 'Nur Vorstand kann Termine absagen');
    }
    $grund = trim($body['grund'] ?? '');
    if (mb_strlen($grund) < 3) json_error(400, 'Bitte einen Grund angeben (mind. 3 Zeichen)');
    if (mb_strlen($grund) > 500) json_error(400, 'Grund zu lang (max. 500 Zeichen)');

    // Absage pro (termin_id, termin_datum) — wiederkehrende Termine treffen nur dieses Vorkommen.
    try {
        $pdo->prepare("INSERT INTO termine_abgesagt
                          (termin_id, termin_datum, abgesagt_am, abgesagt_von, abgesagt_grund)
                       VALUES (?, ?, NOW(), ?, ?)
                       ON DUPLICATE KEY UPDATE
                          abgesagt_am    = NOW(),
                          abgesagt_von   = VALUES(abgesagt_von),
                          abgesagt_grund = VALUES(abgesagt_grund)")
            ->execute([$termin_id, $termin_datum, $user['user_id'], mb_substr($grund, 0, 500)]);
    } catch (Throwable $e) {
        json_error(500, 'Migration 040 fehlt? ' . $e->getMessage());
    }

    // Empfänger sammeln: explizit Angemeldete (für dieses Datum) + Opt-out-Trainingsgruppen-Mitglieder
    $userIds = [];
    try {
        $st = $pdo->prepare("SELECT DISTINCT user_id FROM termin_anmeldungen
                              WHERE termin_id = ? AND termin_datum = ? AND status = 'angemeldet'");
        $st->execute([$termin_id, $termin_datum]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $uid) $userIds[(int)$uid] = true;

        $meta = $pdo->prepare("SELECT trainingsgruppe_id, anmeldemodus FROM termine_meta WHERE termin_id_extern = ?");
        $meta->execute([$termin_id]);
        $metaRow = $meta->fetch(PDO::FETCH_ASSOC);
        if ($metaRow && !empty($metaRow['trainingsgruppe_id']) && $metaRow['anmeldemodus'] === 'opt_out') {
            // Opt-out-Mitglieder, die sich für DIESES Datum nicht abgemeldet haben
            $sg = $pdo->prepare("SELECT bng.user_id FROM bekannte_nutzer_gruppen bng
                                  JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                  LEFT JOIN training_abmeldungen ta
                                       ON ta.user_id = bng.user_id
                                      AND ta.termin_id = ?
                                      AND ta.termin_datum = ?
                                  WHERE bng.gruppe_id = ?
                                    AND COALESCE(bn.aktiv,1) = 1
                                    AND ta.user_id IS NULL");
            $sg->execute([$termin_id, $termin_datum, $metaRow['trainingsgruppe_id']]);
            foreach ($sg->fetchAll(PDO::FETCH_COLUMN) as $uid) $userIds[(int)$uid] = true;
        }

        // Auch alle die den Termin (für dieses Datum) vorgemerkt haben sollen Bescheid bekommen
        try {
            $sm = $pdo->prepare("SELECT DISTINCT user_id FROM termin_merken
                                  WHERE termin_id = ? AND termin_datum = ?");
            $sm->execute([$termin_id, $termin_datum]);
            foreach ($sm->fetchAll(PDO::FETCH_COLUMN) as $uid) $userIds[(int)$uid] = true;
        } catch (Throwable $e) { /* termin_merken evtl. nicht da */ }
    } catch (Throwable $e) { /* fail-silent für Empfänger-Sammlung */ }

    // Termin-Name aus Cache für aussagekräftige Push-Nachricht
    $name = null;
    try {
        $st = $pdo->prepare("SELECT name FROM termin_cache WHERE termin_id = ? LIMIT 1");
        $st->execute([$termin_id]);
        $name = $st->fetchColumn() ?: null;
    } catch (Throwable $e) {}

    if ($userIds) {
        $titel = '⚠ Abgesagt' . ($name ? ': ' . $name : '');
        $bodyTxt = 'Grund: ' . mb_substr($grund, 0, 100);
        send_push($titel, $bodyTxt, '#/termine', null, null, array_keys($userIds));
    }

    audit_log('termin_absagen', 'termine_meta', $termin_id, [
        'grund' => $grund,
        'empfaenger_count' => count($userIds),
    ]);

    json_ok(['ok' => true, 'empfaenger' => count($userIds)]);
}

// DELETE: Reaktivieren (nur Super-Admin) — pro (termin_id, termin_datum)
if (!is_super_admin()) {
    json_error(403, 'Reaktivierung nur durch Super-Admin');
}
try {
    $pdo->prepare("DELETE FROM termine_abgesagt
                   WHERE termin_id = ? AND termin_datum = ?")
        ->execute([$termin_id, $termin_datum]);
    // Legacy-Absagen aus termine_meta defensiv mit aufheben (für alte Serien-Absagen)
    $pdo->prepare("UPDATE termine_meta
                   SET abgesagt_am = NULL, abgesagt_von = NULL, abgesagt_grund = NULL
                   WHERE termin_id_extern = ?")->execute([$termin_id]);
    audit_log('termin_reaktivieren', 'termine_abgesagt', $termin_id . '|' . $termin_datum);
    json_ok(['ok' => true]);
} catch (Throwable $e) {
    json_error(500, 'Fehler: ' . $e->getMessage());
}
