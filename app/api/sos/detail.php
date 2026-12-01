<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error(400, 'id erforderlich');

$pdo = db();
$st = $pdo->prepare("SELECT s.*, bn.name AS user_name, bn.telefon AS user_tel
                     FROM sos_events s
                     LEFT JOIN bekannte_nutzer bn ON bn.user_id = s.user_id
                     WHERE s.id = ?");
$st->execute([$id]);
$sos = $st->fetch(PDO::FETCH_ASSOC);
if (!$sos) json_error(404, 'Nicht gefunden');

$istVorstand = ($user['rolle'] ?? '') === 'vorstand';
$istEigen    = (int)$sos['user_id'] === (int)$user['user_id'];

// Zugriff: Vorstand oder eigener User
if (!$istVorstand && !$istEigen) {
    json_error(403, 'Kein Zugriff');
}

// Notfall-Kontakte des Auslösers
$st = $pdo->prepare("SELECT prio, name, telefon, beziehung FROM notfall_kontakte
                     WHERE user_id = ? ORDER BY prio ASC");
$st->execute([(int)$sos['user_id']]);
$kontakte = $st->fetchAll(PDO::FETCH_ASSOC);

json_ok([
    'id'             => (int)$sos['id'],
    'user_id'        => (int)$sos['user_id'],
    'user_name'      => $sos['user_name'],
    'user_tel'       => $sos['user_tel'],
    'erstellt_am'    => $sos['erstellt_am'],
    'lat'            => $sos['lat'] !== null ? (float)$sos['lat'] : null,
    'lon'            => $sos['lon'] !== null ? (float)$sos['lon'] : null,
    'accuracy_m'     => $sos['accuracy_m'] !== null ? (int)$sos['accuracy_m'] : null,
    'kontext'        => $sos['kontext'],
    'aktive_trip_id' => $sos['aktive_trip_id'] !== null ? (int)$sos['aktive_trip_id'] : null,
    'bestaetigt_am'  => $sos['bestaetigt_am'],
    'geloest_am'     => $sos['geloest_am'],
    'geloest_grund'  => $sos['geloest_grund'],
    'notfall_kontakte' => $kontakte,
]);
