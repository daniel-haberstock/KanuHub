<?php
/** Gemeinsamer Einstieg für api/medien/* — Login, Tabellen, $uid, $istVorstand */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/audit.php';
require_once __DIR__ . '/../lib/medien.php';

require_auth();
medien_tabellen();
$uid         = (int)$_SESSION['user_id'];
$istVorstand = is_vorstand();

/** Namen zu user_ids aus bekannte_nutzer */
function medien_namen(array $ids): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return [];
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = db()->prepare("SELECT user_id, name FROM bekannte_nutzer WHERE user_id IN ($ph)");
    $st->execute($ids);
    return array_column($st->fetchAll(PDO::FETCH_ASSOC), 'name', 'user_id');
}

/** Datei für die Ausgabe an die App */
function medien_datei_json(array $d, array $namen, array $verw = []): array {
    return [
        'id'           => (int)$d['id'],
        'name'         => $d['original_name'],
        'typ'          => $d['typ'],
        'mime'         => $d['mime'],
        'groesse'      => (int)$d['groesse'],
        'status'       => $d['status'],
        'empfangen'    => (int)$d['empfangen'],
        'hat_thumb'    => !empty($d['thumb_pfad']),
        'user_id'      => (int)$d['user_id'],
        'user_name'    => $namen[(int)$d['user_id']] ?? '',
        'hochgeladen'  => $d['fertig_am'] ?: $d['created_at'],
        'datei_datum'  => $d['datei_datum'],
        'verwendungen' => $verw[(int)$d['id']] ?? [],
    ];
}
