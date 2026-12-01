<?php
/**
 * Admin: MCP-Server (Claude-Datenzugriff) ein-/ausschalten
 *
 * Eingeschaltet ist der Server MCP_ACTIVE_HOURS Stunden erreichbar, danach
 * automatisch wieder aus. Zusätzlich ist immer der Token aus config.php nötig.
 */

require_once __DIR__ . '/auth_check.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/McpAccess.php';

$db = Database::getInstance()->getConnection();

// ── CSRF-Token ─────────────────────────────────────────────────
if (empty($_SESSION['csrf_mcp'])) {
    $_SESSION['csrf_mcp'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['csrf_mcp'];

$errors  = [];
$message = null;
$admin   = $_SESSION['admin_username'] ?? 'unknown';

// ── POST: Ein / Aus ────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $errors[] = 'Ungültiger CSRF-Token. Bitte Seite neu laden.';
    } elseif (!McpAccess::isConfigured()) {
        $errors[] = 'MCP_TOKEN ist in config/config.php nicht gesetzt (mind. 32 Zeichen).';
    } else {
        try {
            if (($_POST['action'] ?? '') === 'on') {
                $until = McpAccess::activate($db);
                McpAccess::log("ADMIN on admin=$admin bis " . date('Y-m-d H:i', $until));
                $message = 'MCP-Server eingeschaltet bis ' . date('d.m.Y H:i', $until) . ' Uhr.';
            } elseif (($_POST['action'] ?? '') === 'off') {
                McpAccess::deactivate($db);
                McpAccess::log("ADMIN off admin=$admin");
                $message = 'MCP-Server ausgeschaltet.';
            }
        } catch (Throwable $e) {
            error_log('[Kanuhub admin/mcp.php] ' . $e->getMessage());
            $errors[] = 'Speichern fehlgeschlagen: ' . $e->getMessage();
        }
    }
}

$activeUntil = 0;
try {
    $activeUntil = McpAccess::activeUntil($db);
} catch (Throwable $e) {
    $errors[] = 'Status konnte nicht gelesen werden: ' . $e->getMessage();
}
$isActive   = $activeUntil > time();
$configured = McpAccess::isConfigured();
$hours      = McpAccess::activeHours();

$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$endpoint = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'DEINE-DOMAIN') . APP_BASE_PATH . '/' . (defined('MCP_DIR') ? MCP_DIR : 'mcp') . '/';
$token    = $configured ? (string)MCP_TOKEN : '<MCP_TOKEN>';

$cmdClaudeCode = sprintf(
    'claude mcp add --transport http --scope user kh-fahrtenbuch %s --header "Authorization: Bearer %s"',
    $endpoint,
    $token
);
$desktopConfig = json_encode([
    'mcpServers' => [
        'kh-fahrtenbuch' => [
            'command' => 'npx',
            'args'    => ['-y', 'mcp-remote', $endpoint, '--header', 'Authorization:${KH_MCP_AUTH}'],
            'env'     => ['KH_MCP_AUTH' => 'Bearer ' . $token],
        ],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

$logLines = McpAccess::tail(40);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= CLUB_NAME ?> Fahrtenbuch - MCP-Server</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        pre.snippet { white-space: pre-wrap; word-break: break-all; font-size: .8rem; }
        .log-box { max-height: 360px; overflow: auto; font-size: .75rem; }
    </style>
</head>
<body>
<nav class="navbar navbar-dark bg-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="<?= APP_BASE_PATH ?>/admin/">
            <i class="bi bi-gear"></i> <?= CLUB_NAME ?> Fahrtenbuch - Administration
        </a>
        <div>
            <a href="<?= APP_BASE_PATH ?>/admin/" class="btn btn-outline-light btn-sm me-2">
                <i class="bi bi-arrow-left"></i> Zurück
            </a>
            <span class="text-light me-2 small">
                <i class="bi bi-person-circle"></i> <?= htmlspecialchars($admin) ?>
            </span>
        </div>
    </div>
</nav>

<div class="container mt-4" style="max-width: 900px;">
    <h2><i class="bi bi-robot"></i> MCP-Server (Claude-Datenzugriff)</h2>
    <p class="text-muted">
        Gibt Claude <strong>nur lesenden</strong> SQL-Zugriff auf die Fahrtenbuch-Datenbank für Auswertungen.
        Nach dem Einschalten ist der Server <?= $hours ?> Stunden erreichbar und schaltet sich danach selbst ab.
        Passwort-Hashes, E-Mail-Adressen, Tracker-Tokens und Nonces werden nie ausgegeben.
    </p>

    <?php if ($message): ?>
        <div class="alert alert-success"><i class="bi bi-check-circle-fill"></i> <?= htmlspecialchars($message) ?></div>
    <?php endif; ?>
    <?php foreach ($errors as $e): ?>
        <div class="alert alert-danger"><i class="bi bi-exclamation-triangle-fill"></i> <?= htmlspecialchars($e) ?></div>
    <?php endforeach; ?>
    <?php if (!$configured): ?>
        <div class="alert alert-warning">
            <i class="bi bi-key"></i> In <code>config/config.php</code> ist kein <code>MCP_TOKEN</code> (mind. 32 Zeichen) gesetzt —
            der MCP-Server bleibt komplett gesperrt.
        </div>
    <?php endif; ?>

    <!-- Status + Schalter -->
    <div class="card mb-4 border-<?= $isActive ? 'success' : 'secondary' ?>">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <i class="bi bi-<?= $isActive ? 'broadcast' : 'power' ?> display-6 text-<?= $isActive ? 'success' : 'secondary' ?>"></i>
            <div>
                <?php if ($isActive): ?>
                    <span class="badge bg-success fs-6">Eingeschaltet</span>
                    <div class="mt-1">
                        bis <strong><?= date('d.m.Y H:i', $activeUntil) ?> Uhr</strong>
                        — noch <strong id="mcp-remaining" data-until="<?= $activeUntil ?>"></strong>
                    </div>
                <?php else: ?>
                    <span class="badge bg-secondary fs-6">Ausgeschaltet</span>
                    <?php if ($activeUntil > 0): ?>
                        <div class="mt-1 small text-muted">Abgelaufen am <?= date('d.m.Y H:i', $activeUntil) ?> Uhr</div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            <form method="post" class="ms-auto d-flex gap-2">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
                <button name="action" value="on" class="btn btn-success" <?= $configured ? '' : 'disabled' ?>>
                    <i class="bi bi-play-circle"></i> <?= $isActive ? "Auf {$hours} h verlängern" : "Einschalten ({$hours} h)" ?>
                </button>
                <?php if ($isActive): ?>
                    <button name="action" value="off" class="btn btn-outline-danger">
                        <i class="bi bi-stop-circle"></i> Ausschalten
                    </button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <!-- Verbindung -->
    <div class="card mb-4">
        <div class="card-header"><i class="bi bi-plug"></i> Verbindung einrichten</div>
        <div class="card-body">
            <p class="mb-1"><strong>Endpunkt:</strong> <code><?= htmlspecialchars($endpoint) ?></code></p>
            <p class="small text-muted">Authentifizierung per Header <code>Authorization: Bearer &lt;MCP_TOKEN&gt;</code>.
                Der Token steht in <code>config/config.php</code>; zum Wechseln dort ändern und in Claude neu eintragen.</p>

            <details class="mb-3">
                <summary>Token und fertige Befehle anzeigen</summary>

                <h6 class="mt-3">Claude Code</h6>
                <pre class="snippet bg-light p-2 border rounded"><?= htmlspecialchars($cmdClaudeCode) ?></pre>

                <h6>Claude Desktop</h6>
                <p class="small text-muted mb-1">
                    Einstellungen → Entwickler → Konfiguration bearbeiten (<code>claude_desktop_config.json</code>).
                    Benötigt Node.js (<code>npx</code>). Danach Claude Desktop neu starten.
                </p>
                <pre class="snippet bg-light p-2 border rounded"><?= htmlspecialchars($desktopConfig) ?></pre>
            </details>

            <p class="small mb-0">
                <i class="bi bi-info-circle"></i> Für Auswertungen gibt es den Claude-Skill <code>kh-fahrtenbuch</code>
                (Ordner <code>.claude/skills/kh-fahrtenbuch</code> im Projekt), der das Datenmodell erklärt.
            </p>
        </div>
    </div>

    <!-- Protokoll -->
    <div class="card mb-5">
        <div class="card-header"><i class="bi bi-journal-text"></i> Letzte Zugriffe (logs/mcp.log)</div>
        <div class="card-body p-0">
            <?php if (!$logLines): ?>
                <p class="text-muted p-3 mb-0">Noch keine Einträge.</p>
            <?php else: ?>
                <pre class="log-box m-0 p-3"><?= htmlspecialchars(implode("\n", $logLines)) ?></pre>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    var el = document.getElementById('mcp-remaining');
    if (!el) return;
    var until = parseInt(el.dataset.until, 10) * 1000;
    function tick() {
        var s = Math.max(0, Math.floor((until - Date.now()) / 1000));
        if (s === 0) { location.reload(); return; }
        var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), sec = s % 60;
        el.textContent = h + ' h ' + String(m).padStart(2, '0') + ' min ' + String(sec).padStart(2, '0') + ' s';
    }
    tick();
    setInterval(tick, 1000);
})();
</script>
</body>
</html>
