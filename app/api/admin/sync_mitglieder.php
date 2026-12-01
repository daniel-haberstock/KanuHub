<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../config/config.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

try {
    // YCom-DB direkt
    $ycom = new PDO(
        'mysql:host=' . YCOM_DB_HOST . ';dbname=' . YCOM_DB_NAME . ';charset=utf8mb4',
        YCOM_DB_USER, YCOM_DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $groupMap = [];
    foreach ($ycom->query("SELECT id, name, COALESCE(training_gruppe,0) AS training_gruppe FROM rex_ycom_group") as $g) {
        $groupMap[(int)$g['id']] = ['name' => $g['name'], 'training_gruppe' => (int)$g['training_gruppe']];
    }

    $ycomByNr = [];
    foreach ($ycom->query("SELECT mitglied_nr, ycom_groups FROM rex_ycom_user WHERE mitglied_nr IS NOT NULL AND mitglied_nr != ''") as $u) {
        $key = trim((string)$u['mitglied_nr']);
        if ($key === '') continue;
        $names = []; $pairs = [];
        foreach (explode(',', (string)$u['ycom_groups']) as $part) {
            $gid = (int)trim($part);
            if ($gid > 0 && isset($groupMap[$gid])) {
                $pairs[] = [$gid, $groupMap[$gid]['name']];
                $names[] = $groupMap[$gid]['name'];
            }
        }
        $ycomByNr[$key] = ['groups' => $names, 'pairs' => $pairs];
    }

    // Fahrtenbuch-Members API
    $apiUrl = rtrim(FAHRTENBUCH_API_URL, '/') . '/api/members/list.php';
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200) json_error(502, "Fahrtenbuch HTTP $code");

    $body      = json_decode($raw, true) ?? [];
    $fbMembers = $body['members'] ?? (is_array($body) ? $body : []);
} catch (Throwable $e) {
    json_error(502, 'Quellsystem nicht erreichbar: ' . $e->getMessage());
}

if (empty($fbMembers)) json_error(422, 'Keine Mitglieder gefunden');

$pdo = db();

// redaxo_gruppen spiegeln
$hasGruppenTable = (bool)$pdo->query("SHOW TABLES LIKE 'redaxo_gruppen'")->fetch();
if ($hasGruppenTable) {
    $upsertGruppe = $pdo->prepare("
        INSERT INTO redaxo_gruppen (id, name, training_gruppe) VALUES (?, ?, ?)
        ON DUPLICATE KEY UPDATE name=VALUES(name), training_gruppe=VALUES(training_gruppe)
    ");
    foreach ($groupMap as $gid => $g) {
        $upsertGruppe->execute([$gid, $g['name'], $g['training_gruppe']]);
    }
    if ($groupMap) {
        $ph = implode(',', array_fill(0, count($groupMap), '?'));
        $pdo->prepare("DELETE FROM redaxo_gruppen WHERE id NOT IN ($ph)")->execute(array_keys($groupMap));
    }
}
$hasUserGruppenTable = (bool)$pdo->query("SHOW TABLES LIKE 'bekannte_nutzer_gruppen'")->fetch();

$forceMns = [];
if (defined('FORCE_VORSTAND_MEMBER_NOS') && FORCE_VORSTAND_MEMBER_NOS !== '') {
    $forceMns = array_values(array_filter(array_map('trim', explode(',', FORCE_VORSTAND_MEMBER_NOS))));
}

$upsert = $pdo->prepare("
    INSERT INTO bekannte_nutzer (user_id, name, email, status, aktiv, rolle, letzter_login)
    VALUES (?, ?, ?, ?, ?, ?, NULL)
    ON DUPLICATE KEY UPDATE
        name=VALUES(name), email=VALUES(email), status=VALUES(status),
        aktiv=VALUES(aktiv), rolle=VALUES(rolle)
");
$deleteGruppen = $pdo->prepare("DELETE FROM bekannte_nutzer_gruppen WHERE user_id = ?");
$insertGruppe  = $pdo->prepare("INSERT IGNORE INTO bekannte_nutzer_gruppen (user_id, gruppe_id, gruppe_name) VALUES (?,?,?)");

$synced = 0; $vorstaende = 0; $deaktiviert = 0; $gruppenInserts = 0; $unmatched = 0;

foreach ($fbMembers as $m) {
    $uid   = (int)($m['id'] ?? 0);
    $name  = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
    $email = $m['email'] ?? '';
    $membershipNo = trim((string)($m['membership_no'] ?? ''));

    $groupPairs = []; $groupNames = [];
    if ($membershipNo !== '' && isset($ycomByNr[$membershipNo])) {
        $groupPairs = $ycomByNr[$membershipNo]['pairs'];
        $groupNames = $ycomByNr[$membershipNo]['groups'];
    } else {
        $unmatched++;
    }

    $isVorstand = in_array('Vorstand',    $groupNames, true);
    $isEx       = in_array('Ex-Mitglied', $groupNames, true);
    if ($membershipNo !== '' && in_array($membershipNo, $forceMns, true)) {
        $isVorstand = true;
        $isEx       = false;
    }
    $rolle = $isVorstand ? 'vorstand' : 'mitglied';
    $aktiv = $isEx       ? 0          : 1;
    if      ($isVorstand)     $primary = 'Vorstand';
    elseif  ($isEx)           $primary = 'Ex-Mitglied';
    elseif  ($groupNames)     $primary = $groupNames[0];
    else                      $primary = null;

    if ($uid && $name) {
        $upsert->execute([$uid, $name, $email, $primary, $aktiv, $rolle]);
        if ($hasUserGruppenTable) {
            $deleteGruppen->execute([$uid]);
            foreach ($groupPairs as [$gid, $gname]) {
                $insertGruppe->execute([$uid, $gid, $gname]);
                $gruppenInserts++;
            }
        }
        if ($isVorstand) $vorstaende++;
        if (!$aktiv)     $deaktiviert++;
        $synced++;
    }
}

json_ok([
    'synced'          => $synced,
    'vorstaende'      => $vorstaende,
    'deaktiviert'     => $deaktiviert,
    'gruppen_inserts' => $gruppenInserts,
    'unmatched_ycom'  => $unmatched,
]);
