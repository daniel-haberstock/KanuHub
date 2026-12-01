<?php
/**
 * Push-Helper: Versendet Web-Push an alle Subscriptions, die je nach Scope
 * (chat/brett) und ihren Praeferenzen (chat_benachrichtigungen / brett_benachrichtigungen)
 * Empfangsbereit sind.
 *
 * Fail-Silent: wenn VAPID/Composer fehlt, passiert einfach nichts (kein Throw).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/audit.php';
require_once __DIR__ . '/../../config/config.php';

/**
 * Nachtruhe für automatische Pushes (Crons): 23:00–06:59 Uhr (Europe/Berlin).
 * Gilt NICHT für SOS und Chat — die gehen immer sofort raus.
 * Crons verschieben ihre Pushes in dieser Zeit auf den nächsten Lauf ab 7 Uhr.
 */
const PUSH_RUHE_VON = 23;
const PUSH_RUHE_BIS = 7;
function push_ruhezeit(?DateTimeInterface $t = null): bool {
    $t = $t ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
    $h = (int)$t->format('G');
    return $h >= PUSH_RUHE_VON || $h < PUSH_RUHE_BIS;
}

function send_push(
    string $titel,
    string $body,
    string $url = '/',
    ?string $scope = null,
    ?int $refId = null,
    ?array $userIds = null   // wenn gesetzt, Push nur an diese User-IDs
): void {
    // Voraussetzungen pruefen — fail-silent
    if (!defined('VAPID_PUBLIC_KEY') || !VAPID_PUBLIC_KEY || !defined('VAPID_PRIVATE_KEY') || !VAPID_PRIVATE_KEY) {
        return;
    }
    $autoload = __DIR__ . '/../../lib/vendor/autoload.php';
    if (!file_exists($autoload)) {
        return;
    }
    require_once $autoload;
    if (!class_exists('Minishlink\\WebPush\\WebPush')) return;

    try {
        $pdo = db();

        // user_ids-Filter: gezielte Empfaenger (z.B. Termin-Erinnerung an einen User)
        if (is_array($userIds) && count($userIds) > 0) {
            $userIds = array_values(array_filter(array_map('intval', $userIds)));
            if (!$userIds) return;
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $stmt = $pdo->prepare("SELECT * FROM push_subscriptions WHERE user_id IN ($ph)");
            $stmt->execute($userIds);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        // Empfaenger nach Scope filtern
        elseif ($scope === 'chat') {
            // Chat-Push NIE als Broadcast: nur gezielt an Kanal-Berechtigte (userIds-Zweig oben).
            // Leere Empfaengerliste / fehlende userIds → kein Push.
            return;
        } elseif ($scope === 'brett' && $refId) {
            $stmt = $pdo->prepare("
                SELECT ps.* FROM push_subscriptions ps
                LEFT JOIN brett_benachrichtigungen bk ON bk.user_id = ps.user_id AND bk.kategorie_id = ?
                LEFT JOIN brett_benachrichtigungen ba ON ba.user_id = ps.user_id AND ba.kategorie_id = 0
                WHERE COALESCE(bk.notify, ba.notify, 1) = 1
            ");
            $stmt->execute([$refId]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = $pdo->query("SELECT * FROM push_subscriptions")->fetchAll(PDO::FETCH_ASSOC);
        }
        if (!$rows) return;

        $webPush = new \Minishlink\WebPush\WebPush([
            'VAPID' => [
                'subject'    => VAPID_SUBJECT,
                'publicKey'  => VAPID_PUBLIC_KEY,
                'privateKey' => VAPID_PRIVATE_KEY,
            ],
        ]);

        $payload = json_encode(['title' => $titel, 'body' => $body, 'url' => $url], JSON_UNESCAPED_UNICODE);

        foreach ($rows as $row) {
            $sub = \Minishlink\WebPush\Subscription::create([
                'endpoint'        => $row['endpoint'],
                'contentEncoding' => 'aesgcm',
                'keys'            => ['p256dh' => $row['p256dh'], 'auth' => $row['auth_key']],
            ]);
            $webPush->queueNotification($sub, $payload);
        }

        $abgelaufen = [];
        foreach ($webPush->flush() as $report) {
            if (!$report->isSuccess() && $report->isSubscriptionExpired()) {
                $abgelaufen[] = $report->getEndpoint();
            }
        }
        if ($abgelaufen) {
            $ph = implode(',', array_fill(0, count($abgelaufen), '?'));
            $pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint IN ($ph)")->execute($abgelaufen);
        }

        audit_log('push_versenden', $scope, $refId, [
            'titel'           => mb_substr($titel, 0, 80),
            'empfaenger'      => count($rows),
            'abgelaufen'      => count($abgelaufen),
            'gezielt'         => is_array($userIds) ? count($userIds) : null,
        ]);
    } catch (Throwable $e) {
        error_log('[Kanuhub push] ' . $e->getMessage());
    }
}

/**
 * News-Push: an alle aktiven User mit news_benachrichtigung=1.
 * Wird vom News-Sync-Cron und vom News-POST-Endpoint verwendet.
 */
function send_push_news(string $titel, string $body, string $url): void {
    try {
        $pdo = db();
        $stmt = $pdo->query("SELECT user_id FROM bekannte_nutzer
                              WHERE COALESCE(aktiv,1) = 1 AND COALESCE(news_benachrichtigung,1) = 1");
        $userIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$userIds) return;
        send_push($titel, $body, $url, 'news', null, $userIds);
    } catch (Throwable $e) {
        error_log('[Kanuhub news_push] ' . $e->getMessage());
    }
}

/**
 * Push mit Tagesgrenze pro User pro Kategorie.
 * Wenn ein User heute schon einen Push in dieser Kategorie bekommen hat → wird übersprungen.
 * Schreibt Eintrag in push_taeglich (zählt anzahl hoch, falls schon da).
 *
 * @param string $kategorie  z.B. 'neuer_termin', 'reminder_2w', 'news'
 * @param int[]  $userIds    Empfänger-Liste (gefiltert wird hier)
 * @return int[]             Liste der User-IDs die tatsächlich Push bekommen haben
 */
function send_push_daily(
    string $kategorie,
    string $titel,
    string $body,
    string $url,
    array $userIds
): array {
    if (!$userIds) return [];
    try {
        $pdo = db();
        $today = date('Y-m-d');
        $userIds = array_values(array_unique(array_map('intval', $userIds)));

        // Bereits gepushte heute filtern
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare("SELECT user_id FROM push_taeglich
                                WHERE datum = ? AND kategorie = ? AND user_id IN ($ph)");
        $stmt->execute([$today, $kategorie, ...$userIds]);
        $alreadySent = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        // Anzahl bei Schon-Empfängern hochzählen (für Statistik)
        if ($alreadySent) {
            $ph2 = implode(',', array_fill(0, count($alreadySent), '?'));
            $pdo->prepare("UPDATE push_taeglich SET anzahl = anzahl + 1
                            WHERE datum = ? AND kategorie = ? AND user_id IN ($ph2)")
                ->execute([$today, $kategorie, ...$alreadySent]);
        }

        $toSend = array_diff($userIds, $alreadySent);
        if (!$toSend) return [];

        // Push senden
        send_push($titel, $body, $url, null, null, array_values($toSend));

        // In push_taeglich eintragen
        $ins = $pdo->prepare("INSERT INTO push_taeglich (user_id, datum, kategorie)
                              VALUES (?, ?, ?)
                              ON DUPLICATE KEY UPDATE anzahl = anzahl + 1");
        foreach ($toSend as $uid) {
            $ins->execute([$uid, $today, $kategorie]);
        }
        return array_values($toSend);
    } catch (Throwable $e) {
        error_log('[Kanuhub push_daily] ' . $e->getMessage());
        return [];
    }
}

