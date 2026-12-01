<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/settings.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

if (!app_setting_bool('module_arbeitsstunden_aktiv', true)) {
    json_error(404, 'Modul deaktiviert');
}

$mn = $user['membership_no'] ?? null;
if (!$mn) json_error(400, 'Mitgliedsnummer fehlt');

$soll  = app_setting_int('arbeitsstunden_soll_jahr', 10);
$satz  = app_setting_float('arbeitsstunden_satz_euro', 15);
$jahr  = (int)($_GET['jahr'] ?? date('Y'));

try {
    $fb = fb_db();
    $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
    $st->execute([$mn]);
    $memberId = (int)$st->fetchColumn();
    if (!$memberId) json_error(404, 'Mitglied nicht gefunden');

    $st = $fb->prepare("SELECT id, work_date, hours, description, work_leader, created_by
                        FROM work_hours
                        WHERE member_id = ? AND YEAR(work_date) = ?
                        ORDER BY work_date DESC, id DESC");
    $st->execute([$memberId, $jahr]);
    $eintraege = $st->fetchAll(PDO::FETCH_ASSOC);

    $ist = 0.0;
    foreach ($eintraege as $e) $ist += (float)$e['hours'];

    $diff = $soll - $ist;
    $ausgleich = max(0, $diff * $satz);

    json_ok([
        'jahr'          => $jahr,
        'soll'          => $soll,
        'ist'           => round($ist, 1),
        'differenz'     => round($diff, 1),
        'ausgleich_eur' => round($ausgleich, 2),
        'satz_eur'      => $satz,
        'eintraege'     => $eintraege,
    ]);
} catch (Throwable $e) {
    json_error(500, $e->getMessage());
}
