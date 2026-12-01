<?php
/**
 * Upload in Stücken — Originale kommen bit-genau an, auch bei vielen/großen Dateien.
 *
 * POST ?schritt=start  JSON {ordner_id, name, groesse, mime, datei_datum?: ISO}
 *      → {id, empfangen, teil_groesse}   (empfangen > 0 = abgebrochener Upload wird fortgesetzt)
 *      → {schon_da: true}                (gleiche Datei liegt schon fertig im Ordner)
 * POST ?schritt=teil&id=N&offset=B   Rohdaten, Header X-Teil-Sha256 (SHA-256 des Stücks)
 *      → {empfangen, fertig, doppelt?}   Offset passt nicht → 409 mit {empfangen} zum Wiederaufsetzen
 * POST ?schritt=thumb&id=N[&art=gross] JPEG-Vorschau (erzeugt das Gerät, kann auch HEIC/Video);
 *                                    art=gross = Anzeigebild ca. 1600 px (Fotowettbewerb, Ansicht)
 *
 * Voraussetzung: eigener Beitrag im Ordner mit Verwendungsfreigabe (ordner.php aktion=beitrag).
 * Fotowettbewerb-Ordner (abstimmung_id): nur Fotos, eines pro Person.
 */
require_once __DIR__ . '/_init.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();
// Session danach sofort freigeben — sonst blockieren sich parallele Uploads (Session-Lock)
session_write_close();
$pdo = db();
$schritt = $_GET['schritt'] ?? '';

/** Größte Stückgröße, die post_max_size zulässt */
function medien_teil_groesse(): int {
    $ini = ini_get('post_max_size') ?: '8M';
    $n = (float)$ini;
    $e = strtoupper(substr(trim($ini), -1));
    $bytes = (int)($n * ($e === 'G' ? 1 << 30 : ($e === 'M' ? 1 << 20 : ($e === 'K' ? 1 << 10 : 1))));
    if ($bytes <= 0) $bytes = MEDIEN_CHUNK_MAX;
    return max(512 * 1024, min(MEDIEN_CHUNK_MAX, $bytes - 64 * 1024));
}

function medien_eigene_upload(int $id, int $uid): array {
    $d = medien_datei($id);
    if (!$d || (int)$d['user_id'] !== $uid) json_error(404, 'Upload nicht gefunden');
    return $d;
}

if ($schritt === 'start') {
    $b = json_decode(file_get_contents('php://input'), true) ?? [];
    $o = medien_ordner((int)($b['ordner_id'] ?? 0));
    if (!$o || !medien_darf_ablegen($o, $uid, $istVorstand)) json_error(403, 'In diesen Ordner kannst du nichts ablegen');
    $st = $pdo->prepare("SELECT * FROM medien_beitraege WHERE ordner_id = ? AND user_id = ?");
    $st->execute([(int)$o['id'], $uid]);
    $beitrag = $st->fetch(PDO::FETCH_ASSOC);
    if (!$beitrag || $beitrag['verwendung'] === '') json_error(409, 'Bitte zuerst auswählen, wofür die Bilder verwendet werden dürfen');

    $name    = medien_dateiname((string)($b['name'] ?? ''));
    $groesse = (int)($b['groesse'] ?? 0);
    $mime    = preg_match('#^[\w.+-]+/[\w.+-]+$#', (string)($b['mime'] ?? '')) ? $b['mime'] : 'application/octet-stream';
    if ($groesse <= 0) json_error(400, 'Leere Datei');
    if ($groesse > MEDIEN_DATEI_MAX) json_error(413, 'Datei zu groß (max. ' . medien_groesse_text(MEDIEN_DATEI_MAX) . ')');
    $typ = medien_typ($mime, $name);
    if ($typ === 'sonstig') json_error(415, 'Nur Bilder und Videos');
    if (!empty($o['abstimmung_id'])) {
        // Fotowettbewerb: ein Foto pro Person
        if ($typ !== 'bild') json_error(415, 'Beim Fotowettbewerb sind nur Fotos erlaubt');
        $st = $pdo->prepare("SELECT 1 FROM medien_dateien WHERE ordner_id = ? AND user_id = ? AND status = 'fertig' LIMIT 1");
        $st->execute([(int)$o['id'], $uid]);
        if ($st->fetchColumn()) json_error(409, 'Du hast schon ein Foto eingereicht – zuerst zurückziehen, dann neu einreichen');
    }

    // Gleiche Datei schon fertig hier? (erneut ausgewählt) → überspringen
    $st = $pdo->prepare("SELECT id FROM medien_dateien WHERE ordner_id = ? AND user_id = ? AND original_name = ? AND groesse = ? AND status = 'fertig' LIMIT 1");
    $st->execute([(int)$o['id'], $uid, $name, $groesse]);
    if ($st->fetchColumn()) json_ok(['schon_da' => true]);

    // Abgebrochener Upload derselben Datei → fortsetzen
    $st = $pdo->prepare("SELECT id FROM medien_dateien WHERE ordner_id = ? AND user_id = ? AND original_name = ? AND groesse = ? AND status = 'upload' ORDER BY id DESC LIMIT 1");
    $st->execute([(int)$o['id'], $uid, $name, $groesse]);
    $id = (int)$st->fetchColumn();
    if (!$id) {
        $frei = @disk_free_space(medien_basis());
        if ($frei !== false && $frei < $groesse + 2 * 1024 * 1024 * 1024) json_error(507, 'Der Speicherplatz auf dem Server ist knapp – bitte den Vorstand informieren');
        if (mt_rand(1, 20) === 1) medien_aufraeumen();
        $datum = !empty($b['datei_datum']) && strtotime($b['datei_datum']) ? date('Y-m-d H:i:s', strtotime($b['datei_datum'])) : null;
        $pdo->prepare("INSERT INTO medien_dateien (ordner_id, beitrag_id, user_id, original_name, mime, typ, groesse, datei_datum)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([(int)$o['id'], (int)$beitrag['id'], $uid, $name, $mime, $typ, $groesse, $datum]);
        $id = (int)$pdo->lastInsertId();
    }
    if (!is_dir(medien_pfad('teile'))) @mkdir(medien_pfad('teile'), 0750, true);
    $teil = medien_pfad("teile/$id.part");
    clearstatcache(true, $teil);
    $empfangen = is_file($teil) ? filesize($teil) : 0;
    json_ok(['id' => $id, 'empfangen' => $empfangen, 'teil_groesse' => medien_teil_groesse()]);
}

if ($schritt === 'teil') {
    @set_time_limit(120);
    $d = medien_eigene_upload((int)($_GET['id'] ?? 0), $uid);
    if ($d['status'] === 'fertig') json_ok(['empfangen' => (int)$d['groesse'], 'fertig' => true]);
    $offset = (int)($_GET['offset'] ?? -1);
    $daten  = file_get_contents('php://input');
    $len    = strlen($daten);
    if ($len === 0) json_error(400, 'Leeres Stück');
    if (!hash_equals(strtolower((string)($_SERVER['HTTP_X_TEIL_SHA256'] ?? '')), hash('sha256', $daten))) {
        json_error(422, 'Prüfsumme stimmt nicht – Stück wird erneut gesendet');
    }

    $teil = medien_pfad('teile/' . (int)$d['id'] . '.part');
    $fh = fopen($teil, 'c+b');
    if (!$fh || !flock($fh, LOCK_EX)) json_error(503, 'Upload gerade belegt');
    fseek($fh, 0, SEEK_END);
    $ist = ftell($fh);
    if ($offset !== $ist) {
        flock($fh, LOCK_UN); fclose($fh);
        // Antwort ging verloren und das Stück ist schon da → einfach weitermachen
        if ($offset >= 0 && $offset + $len <= $ist) json_ok(['empfangen' => $ist, 'fertig' => false]);
        json_error(409, 'Stück passt nicht', ['empfangen' => $ist]);
    }
    if ($ist + $len > (int)$d['groesse']) { flock($fh, LOCK_UN); fclose($fh); json_error(400, 'Mehr Daten als angekündigt'); }
    fwrite($fh, $daten);
    fflush($fh);
    $ist += $len;
    flock($fh, LOCK_UN);
    fclose($fh);
    $pdo->prepare("UPDATE medien_dateien SET empfangen = ? WHERE id = ?")->execute([$ist, (int)$d['id']]);
    if ($ist < (int)$d['groesse']) json_ok(['empfangen' => $ist, 'fertig' => false]);

    // ── Fertig: Prüfsummen, Duplikat-Check, an den endgültigen Platz ──
    @set_time_limit(600);
    $sha = hash_file('sha256', $teil);
    $crc = hash_file('crc32b', $teil);
    $st = $pdo->prepare("SELECT id FROM medien_dateien WHERE ordner_id = ? AND sha256 = ? AND status = 'fertig' LIMIT 1");
    $st->execute([(int)$d['ordner_id'], $sha]);
    if ($st->fetchColumn()) {
        medien_datei_loeschen($d);
        json_ok(['empfangen' => $ist, 'fertig' => true, 'doppelt' => true]);
    }
    $rel = 'o' . (int)$d['ordner_id'] . '/' . (int)$d['id'] . '_' . $d['original_name'];
    if (!is_dir(dirname(medien_pfad($rel)))) @mkdir(dirname(medien_pfad($rel)), 0750, true);
    if (!@rename($teil, medien_pfad($rel))) json_error(500, 'Datei konnte nicht abgelegt werden');
    $pdo->prepare("UPDATE medien_dateien SET status = 'fertig', pfad = ?, sha256 = ?, crc32 = ?, fertig_am = NOW() WHERE id = ?")
        ->execute([$rel, $sha, $crc, (int)$d['id']]);
    json_ok(['empfangen' => $ist, 'fertig' => true, 'id' => (int)$d['id']]);
}

if ($schritt === 'thumb') {
    $d = medien_eigene_upload((int)($_GET['id'] ?? 0), $uid);
    $gross = ($_GET['art'] ?? '') === 'gross';
    $daten = file_get_contents('php://input');
    if (strlen($daten) === 0 || strlen($daten) > MEDIEN_THUMB_MAX * ($gross ? 3 : 1)) json_error(400, 'Vorschau ungültig');
    $info = @getimagesizefromstring($daten);
    if (!$info || $info[2] !== IMAGETYPE_JPEG) json_error(415, 'Vorschau muss JPEG sein');
    $rel = 'o' . (int)$d['ordner_id'] . '/thumbs/' . (int)$d['id'] . ($gross ? '_gross' : '') . '.jpg';
    if (!is_dir(dirname(medien_pfad($rel)))) @mkdir(dirname(medien_pfad($rel)), 0750, true);
    file_put_contents(medien_pfad($rel), $daten);
    $pdo->prepare("UPDATE medien_dateien SET " . ($gross ? 'gross_pfad' : 'thumb_pfad') . " = ? WHERE id = ?")->execute([$rel, (int)$d['id']]);
    json_ok(['ok' => true]);
}

json_error(400, 'Unbekannter Schritt');
