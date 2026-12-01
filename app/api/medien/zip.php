<?php
/**
 * Mehrere Mediendateien als ZIP (nur Vorstand, verlinkt aus der Verwaltung). Originale unverändert, Stream ohne Zwischendatei.
 *
 * GET  ?ordner=N[&user=M]     → ganzer Ordner (bzw. Beitrag einer Person)
 * POST ids[]=..&_csrf=..      → Auswahl (aus der Verwaltung / App)
 * Im ZIP: <Ordner>/[<Person>/]<Datei> — bei Sammelordnern je Person ein Unterordner.
 */
require_once __DIR__ . '/_init.php';

if (!$istVorstand) json_error(403, 'Nur Vorstand');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
    if (!$ids) json_error(400, 'Keine Dateien ausgewählt');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $wo = "d.id IN ($ph)"; $args = $ids;
} else {
    $oid = (int)($_GET['ordner'] ?? 0);
    if (!$oid) json_error(400, 'Ordner fehlt');
    $wo = 'd.ordner_id = ?'; $args = [$oid];
    if (!empty($_GET['user'])) { $wo .= ' AND d.user_id = ?'; $args[] = (int)$_GET['user']; }
}
session_write_close();

$st = $pdo->prepare("SELECT d.*, o.titel AS ordner_titel, o.typ AS ordner_typ, o.datum AS ordner_datum, bn.name AS user_name
                     FROM medien_dateien d JOIN medien_ordner o ON o.id = d.ordner_id
                     LEFT JOIN bekannte_nutzer bn ON bn.user_id = d.user_id
                     WHERE $wo AND d.status = 'fertig' ORDER BY o.id, bn.name, COALESCE(d.datei_datum, d.fertig_am), d.id");
$st->execute($args);
$dateien = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$dateien) json_error(404, 'Keine Dateien gefunden');

$ordnerIds = array_unique(array_column($dateien, 'ordner_id'));
$name = count($ordnerIds) === 1
    ? medien_dateiname(($dateien[0]['ordner_datum'] ? $dateien[0]['ordner_datum'] . ' ' : '') . $dateien[0]['ordner_titel']) . '.zip'
    : 'Kanuhub-Medien-' . date('Y-m-d') . '.zip';
audit_log('medien_zip', 'medien_dateien', null, ['anzahl' => count($dateien), 'ordner' => array_values($ordnerIds)]);
medien_zip_stream($name, medien_zip_eintraege($dateien, count($ordnerIds) > 1));
