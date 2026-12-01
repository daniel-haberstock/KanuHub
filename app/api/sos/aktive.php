<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$pdo = db();
$rows = $pdo->query("
    SELECT s.id, s.user_id, s.erstellt_am, s.bestaetigt_am, bn.name AS user_name
    FROM sos_events s
    LEFT JOIN bekannte_nutzer bn ON bn.user_id = s.user_id
    WHERE s.geloest_am IS NULL
    ORDER BY s.erstellt_am DESC
")->fetchAll(PDO::FETCH_ASSOC);

json_ok($rows);
