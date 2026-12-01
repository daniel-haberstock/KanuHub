<?php
/**
 * Medien-Ordner.
 *
 * GET                → Liste: eigene Ordner + sichtbare (offene) Sammelordner
 * GET ?alle=1        → (Vorstand) alle Ordner, auch fremde eigene und geschlossene Sammelordner
 *                      (abgelaufene Sammelordner nur bis sichtbar_bis + 30 Tage — danach nur in der Verwaltung)
 * GET ?id=N          → Ordner mit Beiträgen und Dateien (Sichtbarkeit: medien_darf_sehen)
 * GET ?gruppen=1     → (Vorstand) Trainingsgruppen für die Auswahl beim Sammelordner
 * Fotowettbewerb-Ordner (abstimmung_id) sehen Mitglieder hier nicht — nur über api/abstimmungen/.
 * POST {aktion:'anlegen', typ:'eigen'|'sammel', titel, datum?, beschreibung?, gruppe_id?, sichtbar_bis?,
 *       verwendung?: [..], kommentar?, push?: bool}
 * POST {aktion:'aendern', id, titel?, datum?, beschreibung?, offen?, gruppe_id?, sichtbar_bis?}
 * POST {aktion:'beitrag', id, verwendung: [..], kommentar?}   → eigene Freigabe/Kommentar im Ordner
 * POST {aktion:'loeschen', id, ganz?}  → eigener Ordner komplett bzw. eigener Beitrag im Sammelordner;
 *                                        Vorstand mit ganz=1: Sammelordner komplett
 */
require_once __DIR__ . '/_init.php';

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['gruppen'])) {
        if (!$istVorstand) json_error(403, 'Nur Vorstand');
        json_ok(['gruppen' => medien_trainingsgruppen()]);
    }

    $gruppenNamen = array_column(medien_trainingsgruppen(), 'name', 'id');
    $id = (int)($_GET['id'] ?? 0);
    if ($id) {
        $o = medien_ordner($id);
        if (!$o || !medien_darf_sehen($o, $uid, $istVorstand)) json_error(404, 'Ordner nicht gefunden');
        // Fotowettbewerb-Ordner: Mitglieder nur über die Abstimmung (dort ist die Anonymität geregelt)
        if (!empty($o['abstimmung_id']) && !$istVorstand) json_error(404, 'Ordner nicht gefunden');
        $eigen = $o['typ'] === 'eigen' && (int)$o['erstellt_von'] === $uid;

        $st = $pdo->prepare("SELECT * FROM medien_beitraege WHERE ordner_id = ? ORDER BY created_at");
        $st->execute([$id]);
        $beitraege = $st->fetchAll(PDO::FETCH_ASSOC);
        $st = $pdo->prepare("SELECT * FROM medien_dateien WHERE ordner_id = ? AND status = 'fertig' ORDER BY COALESCE(datei_datum, fertig_am), id");
        $st->execute([$id]);
        $dateien = $st->fetchAll(PDO::FETCH_ASSOC);

        $verw = [];
        if ($dateien) {
            $ids = array_column($dateien, 'id');
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st = $pdo->prepare("SELECT datei_id, kanal, beschreibung, link, verwendet_am FROM medien_verwendungen WHERE datei_id IN ($ph) ORDER BY verwendet_am");
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $v) $verw[(int)$v['datei_id']][] = $v;
        }
        $namen = medien_namen(array_merge(array_column($beitraege, 'user_id'), array_column($dateien, 'user_id'), [$o['erstellt_von']]));
        json_ok([
            'ordner' => [
                'id' => (int)$o['id'], 'typ' => $o['typ'], 'titel' => $o['titel'], 'datum' => $o['datum'],
                'beschreibung' => $o['beschreibung'], 'offen' => (bool)$o['offen'],
                'gruppe_id' => $o['gruppe_id'] ? (int)$o['gruppe_id'] : null,
                'gruppe' => $o['gruppe_id'] ? ($gruppenNamen[(int)$o['gruppe_id']] ?? 'Trainingsgruppe') : null,
                'sichtbar_bis' => $o['sichtbar_bis'], 'abgelaufen' => $o['typ'] === 'sammel' && medien_abgelaufen($o),
                'erstellt_von' => $namen[(int)$o['erstellt_von']] ?? '', 'created_at' => $o['created_at'],
                'darf_ablegen' => medien_darf_ablegen($o, $uid, $istVorstand),
                'darf_bearbeiten' => $eigen || ($istVorstand && $o['typ'] === 'sammel'),
            ],
            'beitraege' => array_map(fn($b) => [
                'id' => (int)$b['id'], 'user_id' => (int)$b['user_id'], 'user_name' => $namen[(int)$b['user_id']] ?? '',
                'verwendung' => medien_verwendung_liste($b['verwendung']), 'kommentar' => $b['kommentar'],
                'created_at' => $b['created_at'], 'mein' => (int)$b['user_id'] === $uid,
            ], $beitraege),
            'dateien' => array_map(fn($d) => medien_datei_json($d, $namen, $verw) + [
                'mein' => (int)$d['user_id'] === $uid,
                'darf_loeschen' => $istVorstand || ((int)$d['user_id'] === $uid && empty($verw[(int)$d['id']])),
            ], $dateien),
            'vorstand' => $istVorstand,
        ]);
    }

    $alle = $istVorstand && !empty($_GET['alle']);
    $rows = $pdo->query("
        SELECT o.*,
               (SELECT COUNT(*) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS anzahl,
               (SELECT COALESCE(SUM(groesse),0) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS bytes,
               (SELECT COUNT(DISTINCT user_id) FROM medien_dateien d WHERE d.ordner_id = o.id AND d.status = 'fertig') AS personen
        FROM medien_ordner o
        ORDER BY (o.typ = 'sammel' AND o.offen = 1) DESC, COALESCE(o.datum, DATE(o.created_at)) DESC, o.id DESC
    ")->fetchAll(PDO::FETCH_ASSOC);
    // Sichtbarkeit pro Ordner (Gruppenmitgliedschaft einmal laden statt pro Ordner)
    $st = $pdo->prepare("SELECT gruppe_id FROM bekannte_nutzer_gruppen WHERE user_id = ?");
    try { $st->execute([$uid]); $meineGruppen = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))); }
    catch (Throwable $e) { $meineGruppen = []; }
    $rows = array_values(array_filter($rows, function ($o) use ($alle, $uid, $meineGruppen, $istVorstand) {
        // Abgelaufene Sammelordner: Mitglieder ab Ende, Vorstand in der App nach 30 Tagen nicht mehr
        if ($o['typ'] === 'sammel' && medien_abgelaufen($o, $istVorstand ? MEDIEN_VORSTAND_NACHLAUF : 0)) return false;
        if ($alle) return true;
        if ($o['typ'] === 'eigen') return (int)$o['erstellt_von'] === $uid;
        return $o['offen'] && (!$o['gruppe_id'] || isset($meineGruppen[(int)$o['gruppe_id']]));
    }));

    // Vorschau: bis zu 4 Thumbnails je Ordner
    $thumbs = [];
    if ($rows) {
        $ids = array_column($rows, 'id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $pdo->prepare("SELECT id, ordner_id FROM medien_dateien WHERE ordner_id IN ($ph) AND status = 'fertig' AND thumb_pfad IS NOT NULL ORDER BY id DESC");
        $st->execute($ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $t) {
            if (count($thumbs[(int)$t['ordner_id']] ?? []) < 4) $thumbs[(int)$t['ordner_id']][] = (int)$t['id'];
        }
    }
    // Eigene Anzahl je Ordner (für "du hast 12 beigetragen")
    $st = $pdo->prepare("SELECT ordner_id, COUNT(*) FROM medien_dateien WHERE user_id = ? AND status = 'fertig' GROUP BY ordner_id");
    $st->execute([$uid]);
    $meine = array_map('intval', $st->fetchAll(PDO::FETCH_KEY_PAIR));

    $namen = medien_namen(array_column($rows, 'erstellt_von'));
    json_ok([
        'ordner' => array_map(fn($o) => [
            'id' => (int)$o['id'], 'typ' => $o['typ'], 'titel' => $o['titel'], 'datum' => $o['datum'],
            'beschreibung' => $o['beschreibung'], 'offen' => (bool)$o['offen'],
            'gruppe' => $o['gruppe_id'] ? ($gruppenNamen[(int)$o['gruppe_id']] ?? 'Trainingsgruppe') : null,
            'sichtbar_bis' => $o['sichtbar_bis'], 'abgelaufen' => $o['typ'] === 'sammel' && medien_abgelaufen($o),
            'erstellt_von' => $namen[(int)$o['erstellt_von']] ?? '',
            'mein' => (int)$o['erstellt_von'] === $uid,
            'anzahl' => (int)$o['anzahl'], 'bytes' => (int)$o['bytes'], 'personen' => (int)$o['personen'],
            'meine_anzahl' => $meine[(int)$o['id']] ?? 0,
            'thumbs' => $thumbs[(int)$o['id']] ?? [],
        ], $rows),
        'vorstand' => $istVorstand,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();
$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$aktion = $body['aktion'] ?? '';

$titelAus = function () use ($body): string {
    $t = trim((string)($body['titel'] ?? ''));
    if (mb_strlen($t) < 3) json_error(400, 'Bitte einen Titel angeben, z.B. „Ausfahrt Walensee“');
    return mb_substr($t, 0, 150);
};
$datumAus = function (string $feld = 'datum') use ($body): ?string {
    $d = trim((string)($body[$feld] ?? ''));
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : null;
};
$gruppeAus = function () use ($body): ?int {
    $g = (int)($body['gruppe_id'] ?? 0);
    if (!$g) return null;
    if (!in_array($g, array_map('intval', array_column(medien_trainingsgruppen(), 'id')), true)) json_error(400, 'Unbekannte Trainingsgruppe');
    return $g;
};

if ($aktion === 'anlegen') {
    $typ = ($body['typ'] ?? 'eigen') === 'sammel' ? 'sammel' : 'eigen';
    if ($typ === 'sammel' && !$istVorstand) json_error(403, 'Sammelordner legt der Vorstand an');
    $titel = $titelAus();
    $gruppe = $typ === 'sammel' ? $gruppeAus() : null;
    $verwendung = medien_verwendung_set($body['verwendung'] ?? []);
    if ($typ === 'eigen' && $verwendung === '') json_error(400, 'Bitte auswählen, wofür die Bilder verwendet werden dürfen');
    $bis = $typ === 'sammel' ? $datumAus('sichtbar_bis') : null;
    if ($bis && $bis < date('Y-m-d')) json_error(400, 'Das Sichtbarkeitsende liegt in der Vergangenheit');
    $pdo->prepare("INSERT INTO medien_ordner (typ, titel, datum, beschreibung, gruppe_id, sichtbar_bis, erstellt_von) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$typ, $titel, $datumAus(), trim((string)($body['beschreibung'] ?? '')) ?: null, $gruppe, $bis, $uid]);
    $id = (int)$pdo->lastInsertId();
    if ($typ === 'eigen') {
        medien_beitrag($id, $uid, $verwendung, trim((string)($body['kommentar'] ?? '')) ?: null);
    }
    audit_log('medien_ordner_anlegen', 'medien_ordner', $id, ['typ' => $typ, 'titel' => $titel, 'gruppe_id' => $gruppe]);

    $gepusht = 0;
    if ($typ === 'sammel' && !empty($body['push'])) {
        require_once __DIR__ . '/../lib/push.php';
        if ($gruppe) {
            $st = $pdo->prepare("SELECT user_id FROM bekannte_nutzer_gruppen WHERE gruppe_id = ? AND user_id <> ?");
            $st->execute([$gruppe, $uid]);
        } else {
            $st = $pdo->prepare("SELECT user_id FROM bekannte_nutzer WHERE COALESCE(aktiv,1) = 1 AND user_id <> ?");
            $st->execute([$uid]);
        }
        $empf = $st->fetchAll(PDO::FETCH_COLUMN);
        if ($empf) {
            send_push('📷 Bilder gesucht: ' . $titel, 'Hast du Fotos oder Videos? Lade sie in den Sammelordner hoch.', '#/medien?ordner=' . $id, null, null, $empf);
            $gepusht = count($empf);
        }
    }
    json_ok(['ok' => true, 'id' => $id, 'gepusht' => $gepusht]);
}

$id = (int)($body['id'] ?? 0);
$o  = $id ? medien_ordner($id) : null;
if (!$o || !medien_darf_sehen($o, $uid, $istVorstand)) json_error(404, 'Ordner nicht gefunden');
$eigen = $o['typ'] === 'eigen' && (int)$o['erstellt_von'] === $uid;

if ($aktion === 'aendern') {
    if (!$eigen && !($istVorstand && $o['typ'] === 'sammel')) json_error(403, 'Keine Berechtigung');
    $sets = []; $args = [];
    if (array_key_exists('titel', $body))        { $sets[] = 'titel = ?';        $args[] = $titelAus(); }
    if (array_key_exists('datum', $body))        { $sets[] = 'datum = ?';        $args[] = $datumAus(); }
    if (array_key_exists('beschreibung', $body)) { $sets[] = 'beschreibung = ?'; $args[] = trim((string)$body['beschreibung']) ?: null; }
    if ($o['typ'] === 'sammel') {
        if (array_key_exists('offen', $body))     { $sets[] = 'offen = ?';     $args[] = $body['offen'] ? 1 : 0; }
        if (array_key_exists('gruppe_id', $body)) { $sets[] = 'gruppe_id = ?'; $args[] = $gruppeAus(); }
        if (array_key_exists('sichtbar_bis', $body)) { $sets[] = 'sichtbar_bis = ?'; $args[] = $datumAus('sichtbar_bis'); }
    }
    if ($sets) {
        $args[] = $id;
        $pdo->prepare("UPDATE medien_ordner SET " . implode(', ', $sets) . " WHERE id = ?")->execute($args);
        if (array_key_exists('offen', $body)) {
            audit_log($body['offen'] ? 'medien_ordner_oeffnen' : 'medien_ordner_schliessen', 'medien_ordner', $id, ['titel' => $o['titel']]);
        }
    }
    json_ok(['ok' => true]);
}

if ($aktion === 'beitrag') {
    if (!medien_darf_ablegen($o, $uid, $istVorstand)) json_error(403, 'In diesen Ordner kannst du nichts ablegen');
    $verwendung = medien_verwendung_set($body['verwendung'] ?? []);
    if ($verwendung === '') json_error(400, 'Bitte auswählen, wofür die Bilder verwendet werden dürfen');
    $b = medien_beitrag($id, $uid, $verwendung);
    $pdo->prepare("UPDATE medien_beitraege SET verwendung = ?, kommentar = ? WHERE id = ?")
        ->execute([$verwendung, trim((string)($body['kommentar'] ?? '')) ?: null, (int)$b['id']]);
    json_ok(['ok' => true, 'beitrag_id' => (int)$b['id']]);
}

if ($aktion === 'loeschen') {
    // Bereits verwendete Dateien kann nur der Vorstand löschen
    $verwendet = function (string $wo, array $args) use ($pdo): int {
        $st = $pdo->prepare("SELECT COUNT(*) FROM medien_verwendungen v JOIN medien_dateien d ON d.id = v.datei_id WHERE $wo");
        $st->execute($args);
        return (int)$st->fetchColumn();
    };
    if ($eigen || ($istVorstand && !empty($body['ganz']))) {
        if (!$istVorstand && $verwendet('d.ordner_id = ?', [$id])) json_error(409, 'Einige Bilder wurden schon verwendet – bitte den Vorstand fragen');
        $n = medien_ordner_loeschen($id);
        audit_log('medien_ordner_loeschen', 'medien_ordner', $id, ['titel' => $o['titel'], 'dateien' => $n]);
        json_ok(['ok' => true, 'geloescht' => $n]);
    }
    if ($o['typ'] === 'sammel') {
        $st = $pdo->prepare("SELECT id FROM medien_beitraege WHERE ordner_id = ? AND user_id = ?");
        $st->execute([$id, $uid]);
        $bid = (int)$st->fetchColumn();
        if (!$bid) json_ok(['ok' => true, 'geloescht' => 0]);
        if ($verwendet('d.beitrag_id = ?', [$bid])) json_error(409, 'Einige Bilder wurden schon verwendet – bitte den Vorstand fragen');
        $n = medien_beitrag_loeschen($bid);
        audit_log('medien_beitrag_loeschen', 'medien_ordner', $id, ['titel' => $o['titel'], 'dateien' => $n]);
        json_ok(['ok' => true, 'geloescht' => $n]);
    }
    json_error(403, 'Keine Berechtigung');
}

json_error(400, 'Unbekannte Aktion');
