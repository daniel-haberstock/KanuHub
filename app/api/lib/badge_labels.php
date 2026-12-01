<?php
/**
 * Badge-Labels: schön geschriebene Bezeichnungen pro Badge-Key.
 *
 * Quelle: Fahrtenbuch-API liefert beim Aufruf von get-by-membership.php pro Key
 * ein 'label'-Feld (von BadgeRenderer::getLabel). Wir cachen das 1h, damit der
 * Feed-Endpoint nicht bei jedem Request einen HTTP-Roundtrip macht.
 *
 * Fallback-Kette: Live-Cache → lokale Spiegelung (badges_config.php) → raw key
 */

require_once __DIR__ . '/../../config/config.php';

const BADGE_LABELS_CACHE_TTL = 3600; // 1h

function badge_labels_cache_path(): string {
    $dir = __DIR__ . '/../../../sessions';
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
    return $dir . '/badge_labels.json';
}

/**
 * Liefert die key→label-Map. Versucht zuerst den File-Cache, refreshed
 * gegen das Fahrtenbuch wenn abgelaufen, fällt auf die lokale Spiegelung zurück.
 *
 * @param string|int|null $membershipNo  Mitgliedsnummer für den Fahrtenbuch-Call.
 *                                        Beliebige gültige nimmt — wir brauchen nur
 *                                        die Liste aller Keys + Labels.
 * @return array<string,string>           Map: badge_key → schön geschriebenes Label
 */
function badge_labels_load($membershipNo = null): array {
    $cachePath = badge_labels_cache_path();

    // 1) Cache lesen wenn frisch
    if (is_file($cachePath) && (time() - filemtime($cachePath)) < BADGE_LABELS_CACHE_TTL) {
        $cached = @json_decode((string)@file_get_contents($cachePath), true);
        if (is_array($cached) && $cached) return $cached;
    }

    // 2) Live vom Fahrtenbuch holen
    if ($membershipNo && defined('FAHRTENBUCH_API_URL') && defined('FAHRTENBUCH_API_KEY') && FAHRTENBUCH_API_KEY) {
        $url = rtrim(FAHRTENBUCH_API_URL, '/')
             . '/api/badges/get-by-membership.php?membership_no=' . urlencode((string)$membershipNo);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . FAHRTENBUCH_API_KEY],
            CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
        ]);
        $raw  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && $raw) {
            $data = json_decode($raw, true);
            if (is_array($data) && !empty($data['badges'])) {
                $map = [];
                foreach ($data['badges'] as $b) {
                    if (!empty($b['key']) && isset($b['label'])) {
                        $label = is_array($b['label']) ? trim(implode(' ', $b['label'])) : (string)$b['label'];
                        // Optional: aus zwei CAPS-Zeilen einen lesbaren Titel machen
                        $map[$b['key']] = badge_label_humanize($label);
                    }
                }
                if ($map) {
                    @file_put_contents($cachePath, json_encode($map, JSON_UNESCAPED_UNICODE));
                    return $map;
                }
            }
        }
    }

    // 3) Letzter Cache-Stand auch wenn abgelaufen (besser als nichts)
    if (is_file($cachePath)) {
        $cached = @json_decode((string)@file_get_contents($cachePath), true);
        if (is_array($cached) && $cached) return $cached;
    }

    // 4) Lokale Spiegelung als Default-Fallback
    $local = @include __DIR__ . '/badges_config.php';
    if (is_array($local)) {
        $map = [];
        foreach ($local as $key => $cfg) {
            $map[$key] = $cfg['ms'] ?? badge_label_humanize($key);
        }
        return $map;
    }

    return [];
}

/**
 * Macht aus „CANO- EIST" → „Cano-Eist", aus „ERSTES TRAINING" → „Erstes Training" etc.
 * Akzeptiert auch Underscore-Keys als Notlösung („erstes_training" → „Erstes Training").
 */
function badge_label_humanize(string $s): string {
    $s = trim($s);
    if ($s === '') return '';
    // Underscore/Bindestrich → Space
    $hasSeparator = preg_match('/[_\-]/', $s);
    $clean = preg_replace('/[_\-]+/', ' ', $s);
    $clean = preg_replace('/\s+/', ' ', trim($clean));
    // Wenn alles UPPERCASE → Title-Case
    if ($clean === mb_strtoupper($clean)) {
        $clean = mb_convert_case(mb_strtolower($clean), MB_CASE_TITLE, 'UTF-8');
    } elseif ($hasSeparator && $clean === mb_strtolower($clean)) {
        // raw key wie „erstes_training" → Title-Case
        $clean = mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }
    return $clean;
}
