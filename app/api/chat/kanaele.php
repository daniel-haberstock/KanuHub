<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_auth();

$userId     = $_SESSION['user_id'];
$isVorstand = is_vorstand();
$pdo        = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        // Source of Truth: bekannte_nutzer_gruppen (vom REDAXO-Sync gefuellt)
        $stmt = $pdo->prepare("SELECT gruppe_id FROM bekannte_nutzer_gruppen WHERE user_id = ?");
        $stmt->execute([$userId]);
        $meineGruppen = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Direkt-Chats des Users
        $directIds = [];
        try {
            $st2 = $pdo->prepare("SELECT kanal_id FROM chat_direkt_mitglieder WHERE user_id = ?");
            $st2->execute([$userId]);
            $directIds = array_map('intval', $st2->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) { /* Tabelle existiert evtl. noch nicht */ }

        $stmt = $pdo->prepare("
            SELECT k.id, k.name, k.typ, k.zugang, k.trainingsgruppe_id, k.archiviert,
                   COALESCE(g.letzte_nachricht_id, 0) AS gelesen_bis,
                   (SELECT MAX(n.id) FROM chat_nachrichten n
                    WHERE n.kanal_id = k.id AND n.geloescht = 0) AS letzte_id,
                   (SELECT COUNT(*) FROM chat_nachrichten n
                    WHERE n.kanal_id = k.id AND n.geloescht = 0
                      AND n.id > COALESCE(g.letzte_nachricht_id, 0)) AS ungelesen
            FROM chat_kanaele k
            LEFT JOIN chat_gelesen g ON g.kanal_id = k.id AND g.user_id = ?
            WHERE k.archiviert = 0 AND COALESCE(k.geloescht,0) = 0
            ORDER BY COALESCE(k.sort_order, 0) ASC, letzte_id DESC, k.erstellt_am ASC
        ");
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Peer-Namen fuer Direkt-Chats (zur Anzeige statt "DM Foo ↔ Bar")
        $peerNameMap = [];
        if ($directIds) {
            $ph = implode(',', array_fill(0, count($directIds), '?'));
            $st3 = $pdo->prepare("
                SELECT m.kanal_id, bn.name
                FROM chat_direkt_mitglieder m
                JOIN bekannte_nutzer bn ON bn.user_id = m.user_id
                WHERE m.kanal_id IN ($ph) AND m.user_id != ?
            ");
            $st3->execute([...$directIds, $userId]);
            foreach ($st3->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $peerNameMap[(int)$r['kanal_id']] = $r['name'];
            }
        }
    } catch (Throwable $e) {
        json_error(500, 'Datenbankfehler: ' . $e->getMessage());
    }

    $result = [];
    foreach ($rows as $k) {
        $zugang = $k['zugang'];
        $kid    = (int)$k['id'];

        if ($k['typ'] === 'direkt') {
            // Direkt-Chats sieht ausschliesslich, wer selbst Teilnehmer ist
            if (!in_array($kid, $directIds, true)) continue;
        } else {
            if ($zugang === 'vorstand' && !$isVorstand) continue;
            if ($zugang === 'trainingsgruppe' && !in_array((int)$k['trainingsgruppe_id'], $meineGruppen) && !$isVorstand) continue;
        }

        $result[] = [
            'id'        => $kid,
            'name'      => $k['typ'] === 'direkt' ? ($peerNameMap[$kid] ?? $k['name']) : $k['name'],
            'typ'       => $k['typ'],
            'zugang'    => $k['zugang'],
            'ungelesen' => (int)$k['ungelesen'],
        ];
    }
    json_ok($result);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_vorstand();
    csrf_check();
    $body   = json_decode(file_get_contents('php://input'), true);
    $name   = trim($body['name'] ?? '');
    $typ    = $body['typ']    ?? 'gruppe';
    $zugang = $body['zugang'] ?? 'alle';
    $gruppeId = isset($body['trainingsgruppe_id']) ? (int)$body['trainingsgruppe_id'] : null;

    if (!$name) json_error(400, 'Name fehlt');
    if (!in_array($typ, ['gruppe', 'termin'])) json_error(400, 'Ungültiger Typ');
    if (!in_array($zugang, ['alle', 'trainingsgruppe', 'vorstand'])) json_error(400, 'Ungültiger Zugang');

    $stmt = $pdo->prepare("INSERT INTO chat_kanaele (name, erstellt_von, typ, zugang, trainingsgruppe_id) VALUES (?,?,?,?,?)");
    $stmt->execute([$name, $userId, $typ, $zugang, $gruppeId]);
    json_ok(['id' => (int)$pdo->lastInsertId(), 'name' => $name]);
}

json_error(405, 'Method not allowed');
