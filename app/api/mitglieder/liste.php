<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$user = current_user();
$pdo  = db();

// Nur sichtbar wenn der Anfragende selbst sichtbar ist
$self = $pdo->prepare('SELECT sichtbar FROM bekannte_nutzer WHERE user_id = ?');
$self->execute([$user['user_id']]);
$row = $self->fetch(PDO::FETCH_ASSOC);

if (!$row || !$row['sichtbar']) {
    json_error(403, 'Nur sichtbare Mitglieder können das Verzeichnis einsehen');
}

$viewerIstVorstand = ($user['rolle'] ?? '') === 'vorstand';

// Sortierung: Vorstand zuerst, dann nach status (Vollmitglied → Jugend → Gast → Passiv), dann Name
// Gesperrte werden ebenfalls ausgeschlossen
// Zielgruppen-Spalten defensiv mit COALESCE auf 'privat' falls Migration 039 noch nicht durch ist
$stmt = $pdo->query("
    SELECT bn.user_id, bn.name, bn.email, bn.telefon, bn.rolle, bn.status,
           COALESCE(bn.email_sichtbar,0)              AS email_sichtbar,
           COALESCE(bn.telefon_sichtbar,0)            AS telefon_sichtbar,
           COALESCE(bn.email_zielgruppe,
                    CASE WHEN bn.email_sichtbar=1 THEN 'mitglieder' ELSE 'privat' END) AS email_zg,
           COALESCE(bn.telefon_zielgruppe,
                    CASE WHEN bn.telefon_sichtbar=1 THEN 'mitglieder' ELSE 'privat' END) AS telefon_zg
    FROM bekannte_nutzer bn
    LEFT JOIN gesperrte_nutzer gn ON gn.user_id = bn.user_id
    WHERE bn.sichtbar = 1
      AND COALESCE(bn.aktiv,1) = 1
      AND gn.user_id IS NULL
    ORDER BY
      CASE WHEN bn.rolle = 'vorstand' THEN 0 ELSE 1 END,
      CASE bn.status
        WHEN 'Vorstand'        THEN 0
        WHEN 'Vollmitglied'    THEN 1
        WHEN 'Jugendmitglied'  THEN 2
        WHEN 'Gastmitglied'    THEN 3
        WHEN 'Passivmitglied'  THEN 4
        ELSE 5
      END,
      bn.name ASC
");
$list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// darf der Anfragende den Wert sehen?
$canSee = function(string $zielgruppe) use ($viewerIstVorstand): bool {
    if ($zielgruppe === 'mitglieder') return true;
    if ($zielgruppe === 'vorstand')   return $viewerIstVorstand;
    return false; // 'privat'
};

$out = array_map(function($m) use ($canSee) {
    $emailVisible   = $m['email']   && $canSee($m['email_zg']);
    $telefonVisible = $m['telefon'] && $canSee($m['telefon_zg']);
    return [
        'user_id'            => (int)$m['user_id'],
        'name'               => $m['name'],
        'rolle'              => $m['rolle'] ?? 'mitglied',
        'email'              => $emailVisible   ? $m['email']   : null,
        'email_present'      => !empty($m['email']),
        'email_zielgruppe'   => $m['email_zg'],
        'telefon'            => $telefonVisible ? $m['telefon'] : null,
        'telefon_present'    => !empty($m['telefon']),
        'telefon_zielgruppe' => $m['telefon_zg'],
    ];
}, $list);

json_ok($out);
