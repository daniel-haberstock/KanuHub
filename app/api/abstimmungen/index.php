<?php
/**
 * Abstimmungen & Fotowettbewerbe (App).
 *
 * GET                → laufende/beendete Abstimmungen, die ich sehen darf (+ offen = noch nicht abgestimmt)
 * GET ?id=N          → Details inkl. Ergebnis nach den Regeln der Abstimmung (abst_ansicht)
 * GET ?gruppen=1     → (Vorstand) Trainingsgruppen für die Auswahl
 * POST {aktion:'abstimmen', id, ids: [option_id | beitrag_id …]}
 * POST {aktion:'einreichen', id, datei_id, titel?}   Fotowettbewerb, nach Upload in den Wettbewerbs-Ordner
 * POST {aktion:'zurueckziehen', id}                   eigenes Foto (nur in der Einreichphase)
 * POST {aktion:'speichern', id?, …felder}             (Vorstand) anlegen/ändern, siehe abst_speichern()
 * POST {aktion:'beenden', id} / {aktion:'loeschen', id} / {aktion:'beitrag_entfernen', id, beitrag_id}  (Vorstand)
 */
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../lib/audit.php';
require_once __DIR__ . '/../lib/abstimmung.php';
require_once __DIR__ . '/../lib/medien.php';

require_auth();
abst_tabellen();
medien_tabellen();
$uid = (int)$_SESSION['user_id'];
$istVorstand = is_vorstand();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['gruppen'])) {
        if (!$istVorstand) json_error(403, 'Nur Vorstand');
        json_ok(['gruppen' => medien_trainingsgruppen()]);
    }
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $a = abst_laden($id);
        if (!$a || !abst_sichtbar($a, $uid, $istVorstand)) json_error(404, 'Abstimmung nicht gefunden');
        json_ok(['abstimmung' => abst_ansicht($a, $uid, $istVorstand), 'vorstand' => $istVorstand]);
    }
    // Liste: laufende + bis 60 Tage nach Ende; Vorstand zusätzlich geplante
    $rows = $pdo->query("SELECT * FROM abstimmungen WHERE ende_at >= NOW() - INTERVAL 60 DAY ORDER BY ende_at < NOW(), ende_at, id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $st = $pdo->prepare("SELECT DISTINCT abstimmung_id FROM abstimmung_stimmen WHERE user_id = ?");
    $st->execute([$uid]);
    $gestimmt = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    $st = $pdo->prepare("SELECT DISTINCT abstimmung_id FROM abstimmung_beitraege WHERE user_id = ?");
    $st->execute([$uid]);
    $eingereicht = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    $out = [];
    foreach ($rows as $a) {
        if (!abst_sichtbar($a, $uid, $istVorstand)) continue;
        $phase = abst_phase($a);
        $id = (int)$a['id'];
        $berechtigt = abst_berechtigt($a, $uid);
        // "offen" = hier wartet etwas auf mich (Startseite)
        $offen = $berechtigt && (
            ($phase === 'abstimmung' && !isset($gestimmt[$id])) ||
            ($phase === 'einreichen' && !isset($eingereicht[$id])));
        $out[] = [
            'id' => $id, 'typ' => $a['typ'], 'titel' => $a['titel'], 'phase' => $phase,
            'start_at' => $a['start_at'], 'abstimmung_ab' => $a['abstimmung_ab'], 'ende_at' => $a['ende_at'],
            'hat_abgestimmt' => isset($gestimmt[$id]), 'hat_eingereicht' => isset($eingereicht[$id]),
            'offen' => $offen, 'gruppe' => (bool)$a['gruppe_id'],
        ];
    }
    json_ok(['abstimmungen' => $out, 'vorstand' => $istVorstand]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$aktion = $body['aktion'] ?? '';
$id     = (int)($body['id'] ?? 0);

if ($aktion === 'speichern') {
    if (!$istVorstand) json_error(403, 'Nur Vorstand');
    try { $neu = abst_speichern($body, $uid, $id ?: null); }
    catch (RuntimeException $e) { json_error(400, $e->getMessage()); }
    audit_log($id ? 'abstimmung_aendern' : 'abstimmung_anlegen', 'abstimmungen', $neu, ['titel' => $body['titel'] ?? '']);
    if (!$id) abst_pushes();   // startet sofort → Push gleich (Nachtruhe beachtet)
    json_ok(['ok' => true, 'id' => $neu]);
}

$a = $id ? abst_laden($id) : null;
if (!$a || !abst_sichtbar($a, $uid, $istVorstand)) json_error(404, 'Abstimmung nicht gefunden');
$phase = abst_phase($a);

if ($aktion === 'abstimmen') {
    if ($phase !== 'abstimmung') json_error(409, $phase === 'beendet' ? 'Die Abstimmung ist bereits beendet' : 'Die Abstimmung hat noch nicht begonnen');
    if (!abst_berechtigt($a, $uid)) json_error(403, 'Du bist für diese Abstimmung nicht stimmberechtigt');
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($body['ids'] ?? [])))));
    if (!$ids) json_error(400, 'Bitte eine Auswahl treffen');
    $max = $a['typ'] === 'frage' && !$a['mehrfach'] ? 1 : (int)$a['max_stimmen'];
    if (count($ids) > $max) json_error(400, $max === 1 ? 'Bitte nur eine Antwort wählen' : "Höchstens $max Stimmen");

    $ph = implode(',', array_fill(0, count($ids), '?'));
    if ($a['typ'] === 'frage') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM abstimmung_optionen WHERE abstimmung_id = ? AND id IN ($ph)");
        $st->execute([$id, ...$ids]);
        if ((int)$st->fetchColumn() !== count($ids)) json_error(400, 'Ungültige Antwort');
    } else {
        $st = $pdo->prepare("SELECT id, user_id FROM abstimmung_beitraege WHERE abstimmung_id = ? AND id IN ($ph)");
        $st->execute([$id, ...$ids]);
        $b = $st->fetchAll(PDO::FETCH_ASSOC);
        if (count($b) !== count($ids)) json_error(400, 'Ungültiges Foto');
        foreach ($b as $x) if ((int)$x['user_id'] === $uid) json_error(400, 'Für dein eigenes Foto kannst du nicht stimmen');
    }

    $pdo->beginTransaction();
    $st = $pdo->prepare("SELECT COUNT(*) FROM abstimmung_stimmen WHERE abstimmung_id = ? AND user_id = ? FOR UPDATE");
    $st->execute([$id, $uid]);
    if ((int)$st->fetchColumn() > 0) {
        if (!$a['aenderbar']) { $pdo->rollBack(); json_error(409, 'Du hast schon abgestimmt – die Stimme lässt sich bei dieser Abstimmung nicht ändern'); }
        $pdo->prepare("DELETE FROM abstimmung_stimmen WHERE abstimmung_id = ? AND user_id = ?")->execute([$id, $uid]);
    }
    $feld = $a['typ'] === 'foto' ? 'beitrag_id' : 'option_id';
    $ins = $pdo->prepare("INSERT INTO abstimmung_stimmen (abstimmung_id, user_id, $feld) VALUES (?, ?, ?)");
    foreach ($ids as $x) $ins->execute([$id, $uid, $x]);
    $pdo->commit();
    // bewusst kein Audit-Eintrag mit der Auswahl (geheime Abstimmungen)
    json_ok(['ok' => true, 'abstimmung' => abst_ansicht($a, $uid, $istVorstand)]);
}

if ($aktion === 'einreichen') {
    if ($a['typ'] !== 'foto' || $phase !== 'einreichen') json_error(409, 'Einreichen ist gerade nicht möglich');
    if (!abst_berechtigt($a, $uid)) json_error(403, 'Du kannst bei diesem Wettbewerb nicht teilnehmen');
    $d = medien_datei((int)($body['datei_id'] ?? 0));
    if (!$d || (int)$d['user_id'] !== $uid || (int)$d['ordner_id'] !== (int)$a['medien_ordner_id'] || $d['status'] !== 'fertig') {
        json_error(400, 'Foto nicht gefunden – bitte erneut hochladen');
    }
    $titel = mb_substr(trim((string)($body['titel'] ?? '')), 0, 150) ?: null;
    $st = $pdo->prepare("SELECT id, datei_id FROM abstimmung_beitraege WHERE abstimmung_id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    if ($alt = $st->fetch(PDO::FETCH_ASSOC)) {
        if ((int)$alt['datei_id'] !== (int)$d['id']) json_error(409, 'Du hast schon ein Foto eingereicht');
        $pdo->prepare("UPDATE abstimmung_beitraege SET titel = ? WHERE id = ?")->execute([$titel, (int)$alt['id']]);
    } else {
        $pdo->prepare("INSERT INTO abstimmung_beitraege (abstimmung_id, user_id, datei_id, titel) VALUES (?, ?, ?, ?)")
            ->execute([$id, $uid, (int)$d['id'], $titel]);
    }
    json_ok(['ok' => true]);
}

if ($aktion === 'titel') {
    // Titel des eigenen Fotos ändern (bis zur Abstimmung)
    if ($phase !== 'einreichen') json_error(409, 'Nur bis zum Beginn der Abstimmung');
    $pdo->prepare("UPDATE abstimmung_beitraege SET titel = ? WHERE abstimmung_id = ? AND user_id = ?")
        ->execute([mb_substr(trim((string)($body['titel'] ?? '')), 0, 150) ?: null, $id, $uid]);
    json_ok(['ok' => true]);
}

if ($aktion === 'zurueckziehen') {
    if ($phase !== 'einreichen') json_error(409, 'Zurückziehen geht nur bis zum Beginn der Abstimmung');
    $pdo->prepare("DELETE FROM abstimmung_beitraege WHERE abstimmung_id = ? AND user_id = ?")->execute([$id, $uid]);
    // Foto auch aus dem Wettbewerbs-Ordner entfernen (sonst blockiert es "ein Foto pro Person")
    $st = $pdo->prepare("SELECT * FROM medien_dateien WHERE ordner_id = ? AND user_id = ?");
    $st->execute([(int)$a['medien_ordner_id'], $uid]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) medien_datei_loeschen($d);
    json_ok(['ok' => true]);
}

// ── Vorstand ──
if (!$istVorstand) json_error(403, 'Nur Vorstand');

if ($aktion === 'beenden') {
    if ($phase === 'beendet') json_ok(['ok' => true]);
    $pdo->prepare("UPDATE abstimmungen SET ende_at = NOW() WHERE id = ?")->execute([$id]);
    if ($a['typ'] === 'foto' && $phase === 'einreichen') $pdo->prepare("UPDATE abstimmungen SET abstimmung_ab = NOW() - INTERVAL 1 SECOND WHERE id = ?")->execute([$id]);
    audit_log('abstimmung_beenden', 'abstimmungen', $id, ['titel' => $a['titel']]);
    json_ok(['ok' => true]);
}
if ($aktion === 'loeschen') {
    abst_loeschen($id);
    audit_log('abstimmung_loeschen', 'abstimmungen', $id, ['titel' => $a['titel']]);
    json_ok(['ok' => true]);
}
if ($aktion === 'beitrag_entfernen') {
    // Moderation: unpassendes Foto aus dem Wettbewerb nehmen (Datei bleibt im Medienarchiv)
    $bid = (int)($body['beitrag_id'] ?? 0);
    $pdo->prepare("DELETE FROM abstimmung_stimmen WHERE abstimmung_id = ? AND beitrag_id = ?")->execute([$id, $bid]);
    $pdo->prepare("DELETE FROM abstimmung_beitraege WHERE abstimmung_id = ? AND id = ?")->execute([$id, $bid]);
    audit_log('abstimmung_beitrag_entfernen', 'abstimmungen', $id, ['beitrag_id' => $bid]);
    json_ok(['ok' => true]);
}

json_error(400, 'Unbekannte Aktion');
