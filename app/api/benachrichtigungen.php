<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/response.php';

require_auth();
$pdo    = db();
$userId = (int)$_SESSION['user_id'];

// GET → aktuelle Praeferenzen liefern
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Chat: Liste aller Kanäle, auf die der User Zugriff hat, mit notify-Flag
    require_once __DIR__ . '/lib/chat_zugang.php';
    $chatStmt = $pdo->prepare("
        SELECT k.id, k.name, k.typ, k.zugang, k.trainingsgruppe_id,
               COALESCE(b.notify, 1) AS notify,
               (SELECT bn.name FROM chat_direkt_mitglieder m
                  JOIN bekannte_nutzer bn ON bn.user_id = m.user_id
                 WHERE m.kanal_id = k.id AND m.user_id != ? LIMIT 1) AS peer_name
        FROM chat_kanaele k
        LEFT JOIN chat_benachrichtigungen b ON b.user_id = ? AND b.kanal_id = k.id
        WHERE k.archiviert = 0 AND COALESCE(k.geloescht,0) = 0
        ORDER BY k.name ASC
    ");
    $chatStmt->execute([$userId, $userId]);
    $isVorstand = is_vorstand();
    // Nur Kanaele, die der User selbst sehen darf (keine fremden DMs / Gruppen)
    $chat = array_values(array_filter($chatStmt->fetchAll(PDO::FETCH_ASSOC),
        fn($k) => chat_darf_kanal_sehen($pdo, $k, $userId, $isVorstand)));
    foreach ($chat as &$k) {
        if ($k['typ'] === 'direkt' && $k['peer_name']) $k['name'] = '💬 ' . $k['peer_name'];
    }
    unset($k);

    // Brett-Allgemein-Toggle (kategorie_id=0)
    $brettAllgemein = $pdo->prepare("SELECT notify FROM brett_benachrichtigungen WHERE user_id=? AND kategorie_id=0");
    $brettAllgemein->execute([$userId]);
    $allgemein = $brettAllgemein->fetchColumn();
    $allgemein = ($allgemein === false) ? 1 : (int)$allgemein;

    // Brett pro Kategorie
    $brettStmt = $pdo->prepare("
        SELECT k.id, k.name,
               COALESCE(b.notify, ?) AS notify
        FROM brett_kategorien k
        LEFT JOIN brett_benachrichtigungen b ON b.user_id = ? AND b.kategorie_id = k.id
        WHERE k.aktiv = 1
        ORDER BY k.name ASC
    ");
    $brettStmt->execute([$allgemein, $userId]);
    $brett = $brettStmt->fetchAll(PDO::FETCH_ASSOC);

    json_ok([
        'chat'             => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'notify' => (bool)$r['notify']], $chat),
        'brett_allgemein'  => (bool)$allgemein,
        'brett'            => array_map(fn($r) => ['id' => (int)$r['id'], 'name' => $r['name'], 'notify' => (bool)$r['notify']], $brett),
    ]);
}

// POST → Praeferenz setzen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $typ    = $body['typ']    ?? '';   // 'chat' | 'brett' | 'brett_allgemein'
    $id     = isset($body['id']) ? (int)$body['id'] : 0;
    $notify = !empty($body['notify']) ? 1 : 0;

    if ($typ === 'chat' && $id > 0) {
        $pdo->prepare("
            INSERT INTO chat_benachrichtigungen (user_id, kanal_id, notify) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE notify = VALUES(notify)
        ")->execute([$userId, $id, $notify]);
    } elseif ($typ === 'brett' && $id > 0) {
        $pdo->prepare("
            INSERT INTO brett_benachrichtigungen (user_id, kategorie_id, notify) VALUES (?,?,?)
            ON DUPLICATE KEY UPDATE notify = VALUES(notify)
        ")->execute([$userId, $id, $notify]);
    } elseif ($typ === 'brett_allgemein') {
        $pdo->prepare("
            INSERT INTO brett_benachrichtigungen (user_id, kategorie_id, notify) VALUES (?,0,?)
            ON DUPLICATE KEY UPDATE notify = VALUES(notify)
        ")->execute([$userId, $notify]);
    } else {
        json_error(400, 'Ungültiger Typ oder ID');
    }
    json_ok(['ok' => true]);
}

json_error(405, 'Methode nicht erlaubt');
