<?php
/**
 * Fahrtenbuch Termine API
 *
 * Liefert kommende Termine aus der rex_termine Tabelle
 *
 * Endpunkt: GET /api/fahrtenbuch/termine
 *
 * Query-Parameter:
 *   limit    — Max. Anzahl Termine (default: 20, max: 100)
 *   kategorie — Kategorie-Filter (1 oder 2), optional
 *   months   — Anzahl Monate im Voraus (default: 6, max: 12)
 *
 * Response (JSON):
 * {
 *   "success": true,
 *   "count": 5,
 *   "termine": [
 *     {
 *       "id": 1,
 *       "datum": "2026-04-15",
 *       "date_time": "2026-04-15 10:00:00",
 *       "bezeichnung": "Anpaddeln",
 *       "beschreibung": "Saisonstart ...",
 *       "kategorie": "1",
 *       "kategorie_titel": "Vereinstermine",
 *       "anmeldung": true,
 *       "anmeldung_email": "vorstand@example.org",
 *       "verantwortlich": "Max Mustermann",
 *       "ausschreibung": "media/termine/anpaddeln.pdf",
 *       "link_intern": "23",
 *       "link_intern_text": "Mehr Infos"
 *     }
 *   ]
 * }
 */

header('Content-Type: application/json');

// ── Erlaubte Aufrufer ───────────────────────────────────────────────────
$allowedOrigins = [
    'https://fahrtenbuch.example.org',
    'https://example.org',
    'https://www.example.org',
];

// CORS-Header
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($requestOrigin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $requestOrigin);
} else {
    header('Access-Control-Allow-Origin: https://fahrtenbuch.example.org');
}
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Herkunftsprüfung (Server-to-Server oder erlaubte Domains) ──────────
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
$isAllowed = empty($origin) && empty($referer);
if (!$isAllowed) {
    foreach ($allowedOrigins as $allowed) {
        if ($origin === $allowed || strpos($referer, $allowed) === 0) {
            $isAllowed = true;
            break;
        }
    }
}
if (!$isAllowed) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

// Bearer-Token-Authentifizierung (Server-to-Server)
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
// Gleicher Wert wie FAHRTENBUCH_API_KEY im Fahrtenbuch (mind. 32 Zeichen)
$expectedToken = getenv('FAHRTENBUCH_API_KEY') ?: 'HIER-EIGENEN-TOKEN-EINTRAGEN';
if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches) || $matches[1] !== $expectedToken) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Nur GET-Requests erlauben
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Nur GET-Requests erlaubt']);
    exit;
}

try {
    // Query-Parameter auswerten
    $limit = min(max((int)($_GET['limit'] ?? 20), 1), 100);
    $months = min(max((int)($_GET['months'] ?? 6), 1), 12);
    $kategorie = $_GET['kategorie'] ?? null;

    // Datumsgrenzen
    $dateFrom = date('Y-m-d');
    $dateTo = date('Y-m-d', strtotime("+{$months} months"));

    // SQL-Query zusammenbauen
    $sql = rex_sql::factory();

    $query = '
        SELECT
            t.id,
            t.datum,
            t.date_time,
            t.bezeichnung,
            t.beschreibung,
            t.kategorie,
            t.kategorie_titel,
            t.anmeldung,
            t.anmeldung_email,
            t.verantwortlich_extern,
            t.verantwortlich_extern_display,
            t.ausschreibung,
            t.link_intern,
            t.link_intern_text
        FROM
            rex_termine t
        WHERE
            t.datum >= :date_from
            AND t.datum <= :date_to
    ';

    $params = [
        'date_from' => $dateFrom,
        'date_to'   => $dateTo,
    ];

    // Optionaler Kategorie-Filter
    if ($kategorie !== null && in_array($kategorie, ['1', '2'])) {
        $query .= ' AND t.kategorie = :kategorie';
        $params['kategorie'] = $kategorie;
    }

    $query .= ' ORDER BY t.datum ASC LIMIT ' . $limit;

    $sql->setQuery($query, $params);

    // Ergebnisse aufbereiten
    $termine = [];
    for ($i = 0; $i < $sql->getRows(); $i++) {
        $termine[] = [
            'id'               => (int)$sql->getValue('id'),
            'datum'            => $sql->getValue('datum'),
            'date_time'        => $sql->getValue('date_time') ?: '',
            'bezeichnung'      => $sql->getValue('bezeichnung'),
            'beschreibung'     => $sql->getValue('beschreibung') ?: '',
            'kategorie'        => $sql->getValue('kategorie'),
            'kategorie_titel'  => $sql->getValue('kategorie_titel') ?: '',
            'anmeldung'        => !empty($sql->getValue('anmeldung')),
            'anmeldung_email'  => $sql->getValue('anmeldung_email') ?: '',
            'verantwortlich'   => $sql->getValue('verantwortlich_extern_display') ?: $sql->getValue('verantwortlich_extern') ?: '',
            'ausschreibung'    => $sql->getValue('ausschreibung') ?: '',
            'link_intern'      => $sql->getValue('link_intern') ?: '',
            'link_intern_text' => $sql->getValue('link_intern_text') ?: '',
        ];
        $sql->next();
    }

    echo json_encode([
        'success' => true,
        'count'   => count($termine),
        'termine' => $termine,
    ]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()]);
}
