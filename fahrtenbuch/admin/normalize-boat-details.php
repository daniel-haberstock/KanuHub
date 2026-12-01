<?php
/**
 * Einmal-Skript: Steckbrief-Feld "stabilitaet" von Freitext auf 1–5 umstellen.
 * Aufruf: admin/normalize-boat-details.php            → Probelauf (nichts wird geändert)
 *         admin/normalize-boat-details.php?apply=1    → Änderungen speichern
 * Nicht erkennbare Werte bleiben unverändert und werden aufgelistet.
 */
require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: text/plain; charset=utf-8');

function stabilityFromText(string $v): ?int {
    if (ctype_digit($v)) return max(1, min(5, (int)$v));
    $t = mb_strtolower($v);
    if (str_contains($t, 'sehr kipp')) return 1;
    if (str_contains($t, 'sehr stabil') || str_contains($t, 'sehr hoch')) return 5;
    if (str_contains($t, 'kipp') || str_contains($t, 'gering') || str_contains($t, 'niedrig')) return 2;
    if (str_contains($t, 'stabil') || str_contains($t, 'hoch')) return 4;
    if (str_contains($t, 'mittel')) return 3;
    return null;
}

$apply = ($_GET['apply'] ?? '') === '1';
$db    = Database::getInstance()->getConnection();
$rows  = $db->query("SELECT id, boat_name, boat_details FROM boats WHERE boat_details IS NOT NULL")->fetchAll();

echo $apply ? "=== ÄNDERUNGEN WERDEN GESPEICHERT ===\n\n" : "=== PROBELAUF (mit ?apply=1 speichern) ===\n\n";
$changed = 0; $unknown = [];
$upd = $db->prepare("UPDATE boats SET boat_details = :d WHERE id = :id");
foreach ($rows as $r) {
    $d = json_decode($r['boat_details'], true);
    if (!is_array($d) || !isset($d['stabilitaet']) || $d['stabilitaet'] === '') continue;
    $old = (string)$d['stabilitaet'];
    if (ctype_digit($old) && (int)$old >= 1 && (int)$old <= 5) continue;
    $new = stabilityFromText($old);
    if ($new === null) { $unknown[] = sprintf('%-30s "%s"', $r['boat_name'], $old); continue; }
    printf("%-30s \"%s\" → %d\n", $r['boat_name'], $old, $new);
    $changed++;
    if ($apply) {
        $d['stabilitaet'] = (string)$new;
        $upd->execute(['d' => json_encode($d, JSON_UNESCAPED_UNICODE), 'id' => $r['id']]);
    }
}
echo "\n$changed Boot(e) " . ($apply ? 'aktualisiert' : 'würden aktualisiert') . ".\n";
if ($unknown) {
    echo "\nNicht erkannt (bitte in Boot bearbeiten von Hand 1–5 wählen):\n  " . implode("\n  ", $unknown) . "\n";
}
