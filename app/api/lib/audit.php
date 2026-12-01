<?php
// Audit-Log-Helper — sicherheits- und datenschutzrelevante Ereignisse loggen
// Verwendung:
//   require_once __DIR__ . '/audit.php';
//   audit_log('eintrag_loeschen', 'brett_eintraege', $id, ['titel' => $titel]);

require_once __DIR__ . '/db.php';

/**
 * Loggt eine Aktion ins audit_log.
 *
 * @param string      $aktion      z.B. 'login_ok', 'eintrag_loeschen'
 * @param string|null $zielobjekt  z.B. 'brett_eintraege', 'chat_kanaele'
 * @param mixed       $ziel_id     ID des Objekts (wird zu String konvertiert)
 * @param array|null  $details     Frei wählbares Kontext-Array (wird JSON-serialisiert)
 * @param int|null    $actor_id    User-ID; null = aus Session, 0 = System/Cron
 * @param string|null $actor_name  Name; null = aus Session
 *
 * Fehler werden geschluckt — Audit darf den Hauptpfad nicht brechen.
 */
function audit_log(
    string $aktion,
    ?string $zielobjekt = null,
    $ziel_id = null,
    ?array $details = null,
    ?int $actor_id = null,
    ?string $actor_name = null
): void {
    try {
        // Actor aus Session ableiten falls nicht übergeben
        if ($actor_id === null && isset($_SESSION['user_id'])) {
            $actor_id = (int)$_SESSION['user_id'];
        }
        if ($actor_name === null && isset($_SESSION['name'])) {
            $actor_name = (string)$_SESSION['name'];
        }

        $ip = $_SERVER['HTTP_X_FORWARDED_FOR']
            ?? $_SERVER['HTTP_X_REAL_IP']
            ?? $_SERVER['REMOTE_ADDR']
            ?? null;
        if ($ip && strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT'])
            ? mb_substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255)
            : null;

        $detailsJson = $details ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
        if ($detailsJson !== null && mb_strlen($detailsJson) > 6000) {
            // Sanity-Cap, sehr lange Payloads truncaten
            $detailsJson = mb_substr($detailsJson, 0, 6000) . '…[truncated]';
        }

        $pdo = db();
        $stmt = $pdo->prepare("
            INSERT INTO audit_log
                (actor_user_id, actor_name, actor_ip, aktion, zielobjekt, ziel_id, details, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $actor_id,
            $actor_name ? mb_substr($actor_name, 0, 120) : null,
            $ip ? mb_substr($ip, 0, 45) : null,
            mb_substr($aktion, 0, 80),
            $zielobjekt ? mb_substr($zielobjekt, 0, 80) : null,
            $ziel_id !== null ? mb_substr((string)$ziel_id, 0, 64) : null,
            $detailsJson,
            $ua,
        ]);
    } catch (Throwable $e) {
        // Schweigen — Audit-Fehler dürfen nichts kaputt machen.
        // Im DEBUG-Modus zumindest in error_log schreiben.
        if (defined('DEBUG') && DEBUG) {
            error_log('[audit] ' . $e->getMessage());
        }
    }
}
