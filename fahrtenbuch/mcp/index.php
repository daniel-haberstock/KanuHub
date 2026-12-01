<?php
/**
 * Kanuhub Fahrtenbuch - MCP-Server (Model Context Protocol, Streamable HTTP, zustandslos)
 *
 * Ermöglicht Claude lesenden Zugriff auf die Fahrtenbuch-Datenbank für Analysen.
 *
 *   Endpunkt:  POST https://<domain>/<MCP_DIR>/   (Ordnername, siehe MCP_DIR)
 *   Auth:      Authorization: Bearer <MCP_TOKEN>   (config/config.php)
 *   Freigabe:  Admin → MCP-Server einschalten (gilt MCP_ACTIVE_HOURS Stunden)
 *
 * Absicherung:
 *   - ohne gültigen Token: 404 (Server gibt sich nicht zu erkennen), ausgeschaltet: 503 — jeweils die()
 *   - nur SELECT/WITH/SHOW/DESCRIBE/EXPLAIN, eine Anweisung pro Aufruf (McpSqlGuard)
 *   - jede Abfrage läuft in START TRANSACTION READ ONLY + ROLLBACK
 *   - eigene DB-Verbindung ohne Multi-Statements, max_statement_time 30 s
 *   - Passwort-Hashes/E-Mails/Tokens/Nonces werden maskiert, app_config ist gesperrt
 *   - jeder Tool-Aufruf wird in logs/mcp.log protokolliert
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/McpAccess.php';
require_once __DIR__ . '/../includes/McpSqlGuard.php';

const MCP_SERVER_VERSION   = '1.0.0';
const MCP_PROTOCOLS        = ['2025-06-18', '2025-03-26', '2024-11-05'];
const MCP_DEFAULT_ROWS     = 200;
const MCP_MAX_OUTPUT_BYTES = 400000;   // ~100k Tokens — schützt das Kontextfenster
const MCP_STATEMENT_SECS   = 30;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function mcp_die(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    die($message);
}

function mcp_client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '?';
}

function mcp_bearer_token(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
            }
        }
    }
    if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $header, $m)) {
        return $m[1];
    }
    // Fallback, falls der Hoster den Authorization-Header verschluckt
    return trim((string)($_SERVER['HTTP_X_MCP_TOKEN'] ?? ''));
}

// ── 1. Konfiguration + Token ───────────────────────────────────────────
if (!McpAccess::isConfigured()) {
    mcp_die(404, 'Not Found');
}
$token = mcp_bearer_token();
if ($token === '' || !hash_equals((string)MCP_TOKEN, $token)) {
    if ($token !== '') {
        McpAccess::log('DENY ip=' . mcp_client_ip() . ' falscher Token');
        usleep(500000); // Brute-Force bremsen
    }
    mcp_die(404, 'Not Found'); // für Crawler wie ein nicht existierender Ordner
}

// ── 2. Eigene, eingeschränkte DB-Verbindung ────────────────────────────
try {
    $db = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET,
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE                => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE     => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES       => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
        ]
    );
} catch (Throwable $e) {
    error_log('[Kanuhub MCP] DB-Verbindung fehlgeschlagen: ' . $e->getMessage());
    mcp_die(503, 'Datenbank nicht erreichbar.');
}

// ── 3. Im Admin eingeschaltet? ─────────────────────────────────────────
try {
    $activeUntil = McpAccess::activeUntil($db);
} catch (Throwable $e) {
    $activeUntil = 0;
}
if ($activeUntil <= time()) {
    mcp_die(503, 'MCP-Server ist ausgeschaltet. Bitte im Admin-Bereich (Admin → MCP-Server) einschalten.');
}

try {
    $db->exec('SET SESSION max_statement_time = ' . MCP_STATEMENT_SECS);
} catch (Throwable $e) {
    // Ältere Server ohne max_statement_time — dann ohne Zeitlimit
}

// ── 4. HTTP / JSON-RPC ─────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'OPTIONS') {
    header('Allow: POST');
    http_response_code(204);
    exit;
}
if ($method !== 'POST') {
    // Kein SSE-Stream: zustandsloser Server, Antworten kommen direkt als JSON
    header('Allow: POST');
    mcp_die(405, 'Method Not Allowed');
}

$raw     = (string)file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    mcp_send(400, mcp_error(null, -32700, 'Parse error'));
}

$isBatch   = $payload !== [] && array_keys($payload) === range(0, count($payload) - 1); // PHP 8.0: kein array_is_list
$messages  = $isBatch ? $payload : [$payload];
$responses = [];
foreach ($messages as $msg) {
    $resp = mcp_handle_message(is_array($msg) ? $msg : [], $db, $activeUntil);
    if ($resp !== null) {
        $responses[] = $resp;
    }
}

if (!$responses) {
    http_response_code(202); // nur Notifications/Responses
    exit;
}
mcp_send(200, $isBatch ? $responses : $responses[0]);

// ═══════════════════════════════════════════════════════════════════════

function mcp_send(int $code, array $body): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function mcp_error($id, int $code, string $message): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
}

function mcp_result($id, array $result): array
{
    return ['jsonrpc' => '2.0', 'id' => $id, 'result' => (object)$result];
}

function mcp_handle_message(array $msg, PDO $db, int $activeUntil): ?array
{
    $id     = $msg['id'] ?? null;
    $method = $msg['method'] ?? null;

    if (!is_string($method)) {
        // Antwort des Clients oder Müll — Antworten ignorieren, Müll melden
        return (isset($msg['result']) || isset($msg['error'])) ? null : mcp_error($id, -32600, 'Invalid Request');
    }
    if (!array_key_exists('id', $msg)) {
        return null; // Notification (z. B. notifications/initialized)
    }
    $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

    switch ($method) {
        case 'initialize':
            $requested = (string)($params['protocolVersion'] ?? '');
            return mcp_result($id, [
                'protocolVersion' => in_array($requested, MCP_PROTOCOLS, true) ? $requested : MCP_PROTOCOLS[0],
                'capabilities'    => ['tools' => ['listChanged' => false]],
                'serverInfo'      => [
                    'name'    => 'kanuhub-fahrtenbuch',
                    'title'   => CLUB_NAME . ' Fahrtenbuch',
                    'version' => MCP_SERVER_VERSION,
                ],
                'instructions' => mcp_instructions(),
            ]);

        case 'ping':
            return mcp_result($id, []);

        case 'tools/list':
            return mcp_result($id, ['tools' => mcp_tool_definitions()]);

        case 'tools/call':
            $name = (string)($params['name'] ?? '');
            $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
            return mcp_result($id, mcp_call_tool($name, $args, $db, $activeUntil));

        default:
            return mcp_error($id, -32601, "Method not found: $method");
    }
}

function mcp_instructions(): string
{
    return 'Lesender Zugriff auf die Datenbank des ' . CLUB_FULL_NAME . ' Fahrtenbuchs (MariaDB). '
        . 'Vorgehen: erst list_tables / describe_table, dann query mit SELECT. '
        . 'Kilometer stehen in trips.distance, Personen in trip_crew (member_id oder guest_id oder freier member_name). '
        . 'Saison beginnt am ' . SEASON_START_DAY . '.' . SEASON_START_MONTH . '. '
        . 'Passwort-Hashes, E-Mail-Adressen, Tokens und Nonces werden maskiert, app_config ist gesperrt. '
        . 'Ergebnisse sind auf ' . mcp_max_rows() . ' Zeilen begrenzt — lieber aggregieren (GROUP BY) statt Rohdaten zu laden.';
}

function mcp_max_rows(): int
{
    return defined('MCP_MAX_ROWS') ? max(1, (int)MCP_MAX_ROWS) : 5000;
}

function mcp_tool_definitions(): array
{
    $readOnly = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

    return [
        [
            'name'        => 'status',
            'title'       => 'Server-Status',
            'description' => 'Zeigt Laufzeit des MCP-Servers (aktiv bis), Datenbank-Version, Server-Zeit/Zeitzone, aktuelle Saison und Grenzen (max. Zeilen, gesperrte Spalten).',
            'inputSchema' => ['type' => 'object', 'properties' => (object)[]],
            'annotations' => $readOnly,
        ],
        [
            'name'        => 'list_tables',
            'title'       => 'Tabellen auflisten',
            'description' => 'Listet alle Tabellen der Fahrtenbuch-Datenbank mit Zeilenanzahl, Größe und Kommentar.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'exact_counts' => [
                        'type'        => 'boolean',
                        'description' => 'true = exakte Zeilenzahlen per COUNT(*) statt InnoDB-Schätzung (langsamer).',
                    ],
                ],
            ],
            'annotations' => $readOnly,
        ],
        [
            'name'        => 'describe_table',
            'title'       => 'Tabelle beschreiben',
            'description' => 'Spalten (Typ, NULL, Default, Kommentar), Indizes und Fremdschlüssel (ein- und ausgehend) einer Tabelle, optional mit Beispielzeilen.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'table'       => ['type' => 'string', 'description' => 'Tabellenname, z. B. trips'],
                    'sample_rows' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 20, 'description' => 'Anzahl Beispielzeilen (0–20, Standard 0)'],
                ],
                'required' => ['table'],
            ],
            'annotations' => $readOnly,
        ],
        [
            'name'        => 'query',
            'title'       => 'SQL-Abfrage (nur lesend)',
            'description' => 'Führt genau eine lesende SQL-Anweisung aus (SELECT, WITH, SHOW, DESCRIBE, EXPLAIN) — MariaDB-Dialekt. '
                . 'Läuft in einer READ-ONLY-Transaktion mit ' . MCP_STATEMENT_SECS . ' s Zeitlimit. '
                . 'Ergebnis als JSON (columns + rows) oder CSV. Für große Datenmengen serverseitig aggregieren.',
            'inputSchema' => [
                'type'       => 'object',
                'properties' => [
                    'sql'            => ['type' => 'string', 'description' => 'Die SQL-Anweisung'],
                    'max_rows'       => ['type' => 'integer', 'minimum' => 1, 'maximum' => mcp_max_rows(), 'description' => 'Max. Zeilen im Ergebnis (Standard ' . MCP_DEFAULT_ROWS . ', Maximum ' . mcp_max_rows() . ')'],
                    'format'         => ['type' => 'string', 'enum' => ['json', 'csv'], 'description' => 'Ausgabeformat (Standard json; csv spart Tokens bei vielen Zeilen)'],
                    'max_cell_chars' => ['type' => 'integer', 'minimum' => 50, 'maximum' => 100000, 'description' => 'Lange Textwerte (z. B. JSON-Spalten) werden danach gekürzt (Standard 2000)'],
                ],
                'required' => ['sql'],
            ],
            'annotations' => $readOnly,
        ],
    ];
}

function mcp_tool_text(string $text, bool $isError = false): array
{
    $result = ['content' => [['type' => 'text', 'text' => $text]]];
    if ($isError) {
        $result['isError'] = true;
    }
    return $result;
}

function mcp_json(array $data): string
{
    return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT);
}

function mcp_call_tool(string $name, array $args, PDO $db, int $activeUntil): array
{
    $started = microtime(true);
    $logInfo = '';
    try {
        switch ($name) {
            case 'status':
                $result = mcp_tool_status($db, $activeUntil);
                break;
            case 'list_tables':
                $result = mcp_tool_list_tables($db, !empty($args['exact_counts']));
                break;
            case 'describe_table':
                $logInfo = 'table=' . (string)($args['table'] ?? '');
                $result  = mcp_tool_describe_table($db, (string)($args['table'] ?? ''), (int)($args['sample_rows'] ?? 0));
                break;
            case 'query':
                $logInfo = 'sql=' . mb_substr((string)($args['sql'] ?? ''), 0, 1000);
                $result  = mcp_tool_query($db, $args);
                break;
            default:
                $result = mcp_tool_text("Unbekanntes Tool: $name", true);
        }
    } catch (Throwable $e) {
        $result = mcp_tool_text('Fehler: ' . $e->getMessage(), true);
    }

    McpAccess::log(sprintf(
        'CALL ip=%s tool=%s %s ms=%d%s',
        mcp_client_ip(),
        $name,
        $logInfo,
        (int)((microtime(true) - $started) * 1000),
        !empty($result['isError']) ? ' ERROR=' . mb_substr($result['content'][0]['text'] ?? '', 0, 300) : ''
    ));

    return $result;
}

// ── Tools ──────────────────────────────────────────────────────────────

function mcp_tool_status(PDO $db, int $activeUntil): array
{
    $info = $db->query('SELECT VERSION() AS version, DATABASE() AS db, NOW() AS db_now, @@session.time_zone AS db_time_zone')->fetch();

    $year  = (int)date('Y');
    $start = (int)date('n') >= SEASON_START_MONTH ? $year : $year - 1;
    $seasonStart = sprintf('%04d-%02d-%02d', $start, SEASON_START_MONTH, SEASON_START_DAY);
    $seasonEnd   = date('Y-m-d', strtotime($seasonStart . ' +1 year -1 day'));

    return mcp_tool_text(mcp_json([
        'server'                 => 'kanuhub-fahrtenbuch ' . MCP_SERVER_VERSION,
        'club'                   => CLUB_FULL_NAME,
        'active_until'           => date('Y-m-d H:i:s', $activeUntil),
        'remaining_minutes'      => (int)floor(($activeUntil - time()) / 60),
        'php_now'                => date('Y-m-d H:i:s T'),
        'db_now'                 => $info['db_now'],
        'db_time_zone'           => $info['db_time_zone'],
        'db_version'             => $info['version'],
        'database'               => $info['db'],
        'current_season'         => ['label' => $start . '/' . ($start + 1), 'start' => $seasonStart, 'end' => $seasonEnd],
        'max_rows'               => mcp_max_rows(),
        'statement_timeout_secs' => MCP_STATEMENT_SECS,
        'masked_columns'         => McpSqlGuard::SENSITIVE_COLUMNS,
        'blocked_tables'         => McpSqlGuard::BLOCKED_TABLES,
    ]));
}

function mcp_tool_list_tables(PDO $db, bool $exact): array
{
    $rows = $db->query(
        "SELECT TABLE_NAME AS name, TABLE_ROWS AS row_estimate,
                ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024) AS size_kb, TABLE_COMMENT AS comment
         FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
         ORDER BY TABLE_NAME"
    )->fetchAll();

    foreach ($rows as &$row) {
        $row['row_estimate'] = (int)$row['row_estimate'];
        $row['size_kb']      = (int)$row['size_kb'];
        if (in_array(strtolower($row['name']), McpSqlGuard::BLOCKED_TABLES, true)) {
            $row['blocked'] = true;
        } elseif ($exact) {
            $row['rows'] = (int)$db->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $row['name']) . '`')->fetchColumn();
        }
        if ($row['comment'] === '') {
            unset($row['comment']);
        }
    }
    unset($row);

    return mcp_tool_text(mcp_json(['tables' => $rows]));
}

function mcp_tool_describe_table(PDO $db, string $table, int $sampleRows): array
{
    $stmt = $db->prepare(
        "SELECT TABLE_NAME, TABLE_COMMENT FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->execute([$table]);
    $meta = $stmt->fetch();
    if (!$meta) {
        return mcp_tool_text("Tabelle '$table' existiert nicht. Verfügbare Tabellen: list_tables.", true);
    }
    $table = $meta['TABLE_NAME'];

    $stmt = $db->prepare(
        "SELECT COLUMN_NAME AS name, COLUMN_TYPE AS type, IS_NULLABLE AS nullable,
                COLUMN_KEY AS `key`, COLUMN_DEFAULT AS `default`, EXTRA AS extra, COLUMN_COMMENT AS comment
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         ORDER BY ORDINAL_POSITION"
    );
    $stmt->execute([$table]);
    $columns = [];
    foreach ($stmt->fetchAll() as $col) {
        // MariaDB liefert fehlende Defaults als String 'NULL'
        $col = array_filter($col, static fn($v) => $v !== '' && $v !== null && $v !== 'NULL');
        $col['nullable'] = ($col['nullable'] ?? 'NO') === 'YES';
        if (McpSqlGuard::isSensitiveColumn($col['name'])) {
            $col['masked'] = true;
        }
        $columns[] = $col;
    }

    $stmt = $db->prepare(
        "SELECT INDEX_NAME AS name, NON_UNIQUE AS non_unique,
                GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns
         FROM information_schema.STATISTICS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
         GROUP BY INDEX_NAME, NON_UNIQUE ORDER BY INDEX_NAME = 'PRIMARY' DESC, INDEX_NAME"
    );
    $stmt->execute([$table]);
    $indexes = array_map(static fn($i) => [
        'name'    => $i['name'],
        'unique'  => !(int)$i['non_unique'],
        'columns' => explode(',', $i['columns']),
    ], $stmt->fetchAll());

    $stmt = $db->prepare(
        "SELECT TABLE_NAME AS from_table, COLUMN_NAME AS from_column,
                REFERENCED_TABLE_NAME AS to_table, REFERENCED_COLUMN_NAME AS to_column
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
           AND (TABLE_NAME = ? OR REFERENCED_TABLE_NAME = ?)
         ORDER BY TABLE_NAME, COLUMN_NAME"
    );
    $stmt->execute([$table, $table]);
    $outgoing = $incoming = [];
    foreach ($stmt->fetchAll() as $fk) {
        if ($fk['from_table'] === $table) {
            $outgoing[] = "{$fk['from_column']} → {$fk['to_table']}.{$fk['to_column']}";
        }
        if ($fk['to_table'] === $table) {
            $incoming[] = "{$fk['from_table']}.{$fk['from_column']} → {$fk['to_column']}";
        }
    }

    $out = ['table' => $table];
    if ($meta['TABLE_COMMENT'] !== '') {
        $out['comment'] = $meta['TABLE_COMMENT'];
    }
    $out += ['columns' => $columns, 'indexes' => $indexes, 'foreign_keys_out' => $outgoing, 'foreign_keys_in' => $incoming];

    $sampleRows = max(0, min(20, $sampleRows));
    if ($sampleRows > 0) {
        if (in_array(strtolower($table), McpSqlGuard::BLOCKED_TABLES, true)) {
            $out['sample'] = 'gesperrt';
        } else {
            $sample = mcp_run_select($db, 'SELECT * FROM `' . str_replace('`', '', $table) . '` ORDER BY 1 DESC LIMIT ' . $sampleRows, $sampleRows, 300);
            $out['sample'] = ['columns' => $sample['columns'], 'rows' => $sample['rows']];
        }
    }

    return mcp_tool_text(mcp_json($out));
}

function mcp_tool_query(PDO $db, array $args): array
{
    $sql = trim((string)($args['sql'] ?? ''));
    if ($sql === '') {
        return mcp_tool_text('Parameter sql fehlt.', true);
    }
    $check = McpSqlGuard::check($sql);
    if (!$check['ok']) {
        return mcp_tool_text('Abgelehnt: ' . $check['error'], true);
    }

    $maxRows  = max(1, min(mcp_max_rows(), (int)($args['max_rows'] ?? MCP_DEFAULT_ROWS)));
    $maxCell  = max(50, min(100000, (int)($args['max_cell_chars'] ?? 2000)));
    $format   = ($args['format'] ?? 'json') === 'csv' ? 'csv' : 'json';

    $res = mcp_run_select($db, $check['sql'], $maxRows, $maxCell);

    $note = '';
    if ($res['truncated']) {
        $note = $res['truncated_reason'] === 'bytes'
            ? 'Ergebnis nach ' . $res['row_count'] . ' Zeilen abgeschnitten (Ausgabegröße). Bitte aggregieren oder Spalten/Zeilen einschränken.'
            : 'Ergebnis nach ' . $res['row_count'] . ' Zeilen abgeschnitten (max_rows). Weitere Zeilen vorhanden.';
    }

    if ($format === 'csv') {
        $fh = fopen('php://temp', 'r+');
        fputcsv($fh, $res['columns'], ',', '"', '\\');
        foreach ($res['rows'] as $row) {
            fputcsv($fh, array_map(static fn($v) => $v === null ? '' : (is_bool($v) ? (int)$v : $v), $row), ',', '"', '\\');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);
        $header = sprintf("-- %d Zeilen, %d ms%s\n", $res['row_count'], $res['elapsed_ms'], $note !== '' ? ' — ' . $note : '');
        return mcp_tool_text($header . $csv);
    }

    $out = [
        'columns'    => $res['columns'],
        'rows'       => $res['rows'],
        'row_count'  => $res['row_count'],
        'truncated'  => $res['truncated'],
        'elapsed_ms' => $res['elapsed_ms'],
    ];
    if ($note !== '') {
        $out['note'] = $note;
    }
    if ($res['masked']) {
        $out['masked_columns'] = $res['masked'];
    }
    return mcp_tool_text(json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Führt eine (bereits geprüfte) lesende Anweisung in einer READ-ONLY-Transaktion aus
 * und liest höchstens $maxRows Zeilen (ungepuffert, damit große Tabellen den
 * Speicher nicht sprengen).
 */
function mcp_run_select(PDO $db, string $sql, int $maxRows, int $maxCell): array
{
    $started   = microtime(true);
    $columns   = [];
    $sensitive = [];
    $rows      = [];
    $bytes     = 0;
    $truncated = false;
    $reason    = null;

    $db->exec('START TRANSACTION READ ONLY');
    $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
    try {
        $stmt = $db->query($sql);
        $colCount = $stmt->columnCount();
        for ($i = 0; $i < $colCount; $i++) {
            $name      = (string)($stmt->getColumnMeta($i)['name'] ?? "col$i");
            $columns[] = $name;
            if (McpSqlGuard::isSensitiveColumn($name)) {
                $sensitive[$i] = $name;
            }
        }

        while (($row = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
            if (count($rows) >= $maxRows) {
                $truncated = true;
                $reason    = 'rows';
                break;
            }
            foreach ($row as $i => $value) {
                if ($value === null) {
                    continue;
                }
                if (isset($sensitive[$i])) {
                    $row[$i] = '***';
                } elseif (is_string($value)) {
                    if (!mb_check_encoding($value, 'UTF-8')) {
                        $row[$i] = '[binär, ' . strlen($value) . ' Bytes]';
                    } elseif (mb_strlen($value) > $maxCell) {
                        $row[$i] = mb_substr($value, 0, $maxCell) . '… [+' . (mb_strlen($value) - $maxCell) . ' Zeichen]';
                    }
                }
            }
            $bytes += strlen((string)json_encode($row, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            if ($bytes > MCP_MAX_OUTPUT_BYTES) {
                $truncated = true;
                $reason    = 'bytes';
                break;
            }
            $rows[] = $row;
        }
        $stmt->closeCursor();
    } finally {
        $db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        try {
            $db->exec('ROLLBACK');
        } catch (Throwable $e) {
            // Verbindung evtl. durch Timeout weg — nichts zurückzurollen
        }
    }

    return [
        'columns'          => $columns,
        'rows'             => $rows,
        'row_count'        => count($rows),
        'truncated'        => $truncated,
        'truncated_reason' => $reason,
        'masked'           => array_values($sensitive),
        'elapsed_ms'       => (int)((microtime(true) - $started) * 1000),
    ];
}
