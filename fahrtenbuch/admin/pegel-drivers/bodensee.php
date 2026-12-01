<?php
/**
 * Pegel-Driver: Bodensee
 *
 * Implementiert kh_pegel_fetch() und kh_watertemp_fetch()
 * für die fetch-weather.php Cron-Infrastruktur.
 *
 * Für andere Gewässer diese Datei kopieren und anpassen:
 *   admin/pegel-drivers/rhein.php, neckar.php, ...
 * Danach PEGEL_DRIVER in config.php auf den neuen Namen setzen.
 *
 * Benötigte Config-Konstanten:
 *   PEGEL_HVZ_ID   — amtliche Stations-ID der HVZ Baden-Württemberg (z.B. '00215' = Radolfzell)
 *                    Stationssuche: https://www.hvz.baden-wuerttemberg.de/pegel.html
 *   WATERTEMP_URL  — VOWIS-Stationswrapper-URL
 */

/**
 * Liefert aktuellen Pegel in Zentimetern.
 * Quelle: HVZ Baden-Württemberg (Hochwasservorhersagezentrale).
 *
 * Die Pegelseite selbst ist JavaScript-gerendert, die Messwerte liegen aber in
 * einer statischen JS-Datei (hvz_peg_stmn.js) — alle Stationen, je eine Zeile,
 * keyed nach amtlicher Stations-ID. Kein JS-Rendering nötig, reines GET + Regex.
 *
 * Zeilenformat (Felder laut hvz_peg_var.js):
 *   ['00215','Radolfzell','Bodensee (Untersee)',1,'270','cm','25.05.2026 11:45 MESZ',...]
 *    0=ID    1=Name       2=Gewässer            3=FG 4=W   5=Dim 6=Zeit
 *
 * Radolfzell (00215) misst den Untersee direkt → keine Umrechnung nötig
 * (PEGEL_DELTA_CM = 0). Wert kommt in cm.
 */
function kh_pegel_fetch(): ?int {
    $id = defined('PEGEL_HVZ_ID') ? trim(PEGEL_HVZ_ID) : '';
    if ($id === '') return null;

    $body = fw_curl('https://www.hvz.baden-wuerttemberg.de/js/hvz_peg_stmn.js');
    if (!$body) return null;

    // Stationszeile finden und Feld 4 (Wasserstand, gefolgt von 'cm') auslesen.
    // 'cm' ist Pflicht — Stationen ohne aktuellen W-Wert haben hier '' und matchen nicht.
    $pat = '/\[\'' . preg_quote($id, '/')
         . '\',\'[^\']*\',\'[^\']*\',[^,]+,\'([^\']*)\',\'cm\'/';
    if (!preg_match($pat, $body, $m)) {
        fw_log('Pegel: Station ' . $id . ' ohne aktuellen cm-Wert (HVZ)');
        return null;
    }

    $val = str_replace(',', '.', $m[1]);
    if (!is_numeric($val)) return null;

    $delta = defined('PEGEL_DELTA_CM') ? (int)PEGEL_DELTA_CM : 0;
    return (int)round((float)$val) + $delta;
}

/**
 * Liefert aktuelle Wassertemperatur in °C.
 * Quelle: VOWIS Vorarlberg (stationswrapper/bodensee)
 */
function kh_watertemp_fetch(): ?float {
    $url = defined('WATERTEMP_URL') ? WATERTEMP_URL : '';
    if ($url === '') return null;

    $body = fw_curl($url);
    if (!$body) return null;

    // Versuch 1: eingebettetes JSON-Objekt (window.__DATA__ oder ähnlich)
    if (preg_match('/window\.__DATA__\s*=\s*(\{.+?\});/s', $body, $m)) {
        $jd = json_decode($m[1], true);
        $v  = $jd['temperature'] ?? $jd['temp'] ?? $jd['wasser_temp'] ?? null;
        if ($v !== null) return (float)$v;
    }

    // Versuch 2: JSON-Array in <script>
    if (preg_match('/<script[^>]*>\s*(\[\{.+?\}\])\s*<\/script>/s', $body, $m)) {
        $arr = json_decode($m[1], true);
        if (is_array($arr)) {
            foreach ($arr as $item) {
                if (isset($item['temperature'])) return (float)$item['temperature'];
                if (isset($item['temp']))        return (float)$item['temp'];
            }
        }
    }

    // Versuch 3: Regex auf sichtbaren Temperaturwert (z.B. "12,4 °C" oder "12.4°C")
    if (preg_match('/(\d{1,2}[.,]\d)\s*°?C/u', strip_tags($body), $m)) {
        return (float)str_replace(',', '.', $m[1]);
    }

    return null;
}
