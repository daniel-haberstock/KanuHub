<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$tage = max(1, min(365, (int)($_GET['tage'] ?? 30)));

try {
    $pdo = db();
    $st = $pdo->prepare("
        SELECT user_id, name, geburtstag,
               DAYOFYEAR(geburtstag) AS doy,
               DAYOFYEAR(CURDATE()) AS today_doy
        FROM bekannte_nutzer
        WHERE geburtstag IS NOT NULL
          AND COALESCE(aktiv,1) = 1
    ");
    $st->execute();
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    $heute = new DateTimeImmutable('today');
    $bis   = $heute->modify("+$tage days");
    $list = [];
    foreach ($rows as $r) {
        $g = $r['geburtstag'];
        $monatTag = substr($g, 5);   // MM-DD
        $jahrHeute = (int)$heute->format('Y');
        $kandidat = $jahrHeute . '-' . $monatTag;
        $kDt = DateTimeImmutable::createFromFormat('Y-m-d', $kandidat);
        if (!$kDt) continue;
        if ($kDt < $heute) {
            $kDt = $kDt->modify('+1 year');
        }
        if ($kDt > $bis) continue;
        $alter = (int)$kDt->format('Y') - (int)substr($g, 0, 4);
        $list[] = [
            'user_id'   => (int)$r['user_id'],
            'name'      => $r['name'],
            'datum'     => $kDt->format('Y-m-d'),
            'alter'     => $alter,
            'tage_bis'  => (int)$heute->diff($kDt)->days,
        ];
    }
    usort($list, fn($a, $b) => $a['datum'] <=> $b['datum']);
    json_ok($list);
} catch (Throwable $e) {
    json_error(500, $e->getMessage());
}
