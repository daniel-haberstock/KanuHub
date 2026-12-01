<?php
/**
 * Einzelne Mediendatei.
 *
 * GET ?id=N&art=thumb          → Vorschau (JPEG)
 * GET ?id=N&art=gross          → Anzeigebild ~1600 px (JPEG; Fallback: kleine Vorschau)
 * GET ?id=N                    → Original zum Ansehen (inline, mit Range → Videos abspielbar)
 * GET ?id=N&dl=1               → Original herunterladen (Vorstand und eigene Dateien)
 *     Ansehen darf, wer den Ordner sehen darf (medien_darf_sehen).
 *
 * POST {aktion:'loeschen', ids: [..]}                     → eigene (unverwendete) bzw. Vorstand alle
 * POST {aktion:'verwendung', ids: [..], kanal, beschreibung, verwendet_am, link?, benachrichtigen?}  (Vorstand)
 *      → hält fest, wo eine Datei verwendet wurde, und informiert die Person per Push
 * POST {aktion:'verwendung_loeschen', verwendung_id}    (Vorstand)
 */
require_once __DIR__ . '/_init.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    session_write_close();   // Downloads dürfen die App nicht blockieren
    $d = medien_datei((int)($_GET['id'] ?? 0));
    $o = $d ? medien_ordner((int)$d['ordner_id']) : null;
    if (!$d || !$o || $d['status'] !== 'fertig' || !medien_darf_sehen($o, $uid, $istVorstand)) {
        http_response_code(404); echo 'Nicht gefunden'; exit;
    }
    $art = $_GET['art'] ?? '';
    if ($art === 'thumb' || $art === 'gross') {
        $pfad = ($art === 'gross' && !empty($d['gross_pfad'])) ? $d['gross_pfad'] : $d['thumb_pfad'];
        if (!$pfad) { http_response_code(404); echo 'Keine Vorschau'; exit; }
        medien_ausliefern(medien_pfad($pfad), 'image/jpeg', pathinfo($d['original_name'], PATHINFO_FILENAME) . '.jpg', false);
    }
    $dl = !empty($_GET['dl']);
    if ($dl && !$istVorstand && (int)$d['user_id'] !== $uid) { http_response_code(403); echo 'Download nur für den Vorstand'; exit; }
    if ($dl) audit_log('medien_download', 'medien_dateien', (int)$d['id'], ['name' => $d['original_name']]);
    medien_ausliefern(medien_pfad($d['pfad']), $d['mime'], $d['original_name'], $dl);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$aktion = $body['aktion'] ?? '';
$ids    = array_values(array_unique(array_filter(array_map('intval', (array)($body['ids'] ?? [])))));

/** Dateien laden, nur sichtbare */
$laden = function (array $ids) use ($pdo, $uid, $istVorstand): array {
    if (!$ids) json_error(400, 'Keine Dateien ausgewählt');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $st = $pdo->prepare("SELECT d.*, o.titel AS ordner_titel, o.typ AS ordner_typ FROM medien_dateien d
                         JOIN medien_ordner o ON o.id = d.ordner_id WHERE d.id IN ($ph)");
    $st->execute($ids);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) {
        $o = medien_ordner((int)$d['ordner_id']);
        if ($o && medien_darf_sehen($o, $uid, $istVorstand)) $out[] = $d;
    }
    return $out;
};

if ($aktion === 'loeschen') {
    $n = 0; $gesperrt = 0;
    foreach ($laden($ids) as $d) {
        if (!$istVorstand) {
            if ((int)$d['user_id'] !== $uid) continue;
            $st = $pdo->prepare("SELECT COUNT(*) FROM medien_verwendungen WHERE datei_id = ?");
            $st->execute([(int)$d['id']]);
            if ($st->fetchColumn()) { $gesperrt++; continue; }
        }
        medien_datei_loeschen($d);
        audit_log('medien_datei_loeschen', 'medien_dateien', (int)$d['id'], ['name' => $d['original_name'], 'ordner' => $d['ordner_titel']]);
        $n++;
    }
    if (!$n && $gesperrt) json_error(409, 'Bereits verwendete Bilder kann nur der Vorstand löschen');
    json_ok(['ok' => true, 'geloescht' => $n, 'gesperrt' => $gesperrt]);
}

if ($aktion === 'verwendung') {
    if (!$istVorstand) json_error(403, 'Nur Vorstand');
    $kanal = $body['kanal'] ?? '';
    if (!isset(MEDIEN_VERWENDUNG[$kanal])) json_error(400, 'Bitte angeben, wo die Datei verwendet wurde');
    $beschr = trim((string)($body['beschreibung'] ?? ''));
    if (mb_strlen($beschr) < 3) json_error(400, 'Bitte kurz beschreiben, z.B. „Südkurier-Artikel Walensee“');
    $datum = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($body['verwendet_am'] ?? '')) ? $body['verwendet_am'] : date('Y-m-d');
    $link  = trim((string)($body['link'] ?? ''));
    $link  = preg_match('#^https?://#i', $link) ? mb_substr($link, 0, 500) : null;
    $info  = !empty($body['benachrichtigen']);

    $dateien = $laden($ids);
    $r = medien_verwendung_erfassen($dateien, $kanal, $beschr, $datum, $link, $info, $uid);
    audit_log('medien_verwendung', 'medien_dateien', null, ['ids' => array_column($dateien, 'id'), 'kanal' => $kanal, 'beschreibung' => $beschr]);
    json_ok(['ok' => true] + $r);
}

if ($aktion === 'verwendung_loeschen') {
    if (!$istVorstand) json_error(403, 'Nur Vorstand');
    $vid = (int)($body['verwendung_id'] ?? 0);
    $pdo->prepare("DELETE FROM medien_verwendungen WHERE id = ?")->execute([$vid]);
    audit_log('medien_verwendung_loeschen', 'medien_verwendungen', $vid);
    json_ok(['ok' => true]);
}

json_error(400, 'Unbekannte Aktion');
