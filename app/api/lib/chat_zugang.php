<?php
/**
 * Chat-Zugriffsregeln — gemeinsame Quelle fuer Kanal-Liste, Nachrichten,
 * Benachrichtigungs-Einstellungen und Push-Empfaenger.
 *
 *  - direkt:          nur die beiden Teilnehmer (chat_direkt_mitglieder)
 *  - vorstand:        nur Vorstand
 *  - trainingsgruppe: Mitglieder der Gruppe + Vorstand
 *  - alle:            alle aktiven Mitglieder
 *
 * Es gibt KEINE Sonderrechte (auch nicht fuer Super-Admin) auf fremde Direkt-Chats.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

function chat_darf_kanal_sehen(PDO $pdo, array $k, int $userId, bool $isVorstand): bool {
    if (($k['typ'] ?? '') === 'direkt') {
        $m = $pdo->prepare("SELECT 1 FROM chat_direkt_mitglieder WHERE kanal_id=? AND user_id=?");
        $m->execute([(int)$k['id'], $userId]);
        return (bool)$m->fetchColumn();
    }
    if (($k['zugang'] ?? 'alle') === 'vorstand') return $isVorstand;
    if (($k['zugang'] ?? 'alle') === 'trainingsgruppe') {
        if ($isVorstand) return true;
        $m = $pdo->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE gruppe_id=? AND user_id=?");
        $m->execute([(int)$k['trainingsgruppe_id'], $userId]);
        return (bool)$m->fetchColumn();
    }
    return true;
}

/** User-IDs aller Vorstandsmitglieder (Rolle aus Sync + Force-Liste per Mitgliedsnummer). */
function chat_vorstand_ids(PDO $pdo): array {
    $ids = array_map('intval', $pdo->query("SELECT user_id FROM bekannte_nutzer
                                             WHERE rolle = 'vorstand' AND COALESCE(aktiv,1) = 1")
                                   ->fetchAll(PDO::FETCH_COLUMN));
    $force = force_vorstand_member_nos();
    if ($force) {
        $ph = implode(',', array_fill(0, count($force), '?'));
        $st = $pdo->prepare("SELECT user_id FROM bekannte_nutzer WHERE membership_no IN ($ph)");
        $st->execute($force);
        $ids = array_merge($ids, array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    }
    return array_values(array_unique($ids));
}

/** Alle User-IDs, die einen Kanal lesen duerfen. */
function chat_kanal_berechtigte(PDO $pdo, int $kanalId): array {
    $st = $pdo->prepare("SELECT id, typ, zugang, trainingsgruppe_id FROM chat_kanaele WHERE id = ?");
    $st->execute([$kanalId]);
    $k = $st->fetch(PDO::FETCH_ASSOC);
    if (!$k) return [];

    if ($k['typ'] === 'direkt') {
        $st = $pdo->prepare("SELECT user_id FROM chat_direkt_mitglieder WHERE kanal_id = ?");
        $st->execute([$kanalId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }
    if ($k['zugang'] === 'vorstand') return chat_vorstand_ids($pdo);
    if ($k['zugang'] === 'trainingsgruppe') {
        $st = $pdo->prepare("SELECT bng.user_id FROM bekannte_nutzer_gruppen bng
                              JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                              WHERE bng.gruppe_id = ? AND COALESCE(bn.aktiv,1) = 1");
        $st->execute([(int)$k['trainingsgruppe_id']]);
        $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        return array_values(array_unique(array_merge($ids, chat_vorstand_ids($pdo))));
    }
    return array_map('intval', $pdo->query("SELECT user_id FROM bekannte_nutzer WHERE COALESCE(aktiv,1) = 1")
                                   ->fetchAll(PDO::FETCH_COLUMN));
}

/** Push-Empfaenger fuer neue Nachricht: Berechtigte ohne Autor, mit notify != 0 fuer den Kanal. */
function chat_push_empfaenger(PDO $pdo, int $kanalId, int $autorId): array {
    $ids = array_values(array_diff(chat_kanal_berechtigte($pdo, $kanalId), [$autorId]));
    if (!$ids) return [];
    $st = $pdo->prepare("SELECT user_id FROM chat_benachrichtigungen WHERE kanal_id = ? AND notify = 0");
    $st->execute([$kanalId]);
    $aus = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    return array_values(array_diff($ids, $aus));
}
