<?php
/**
 * Kanuhub Fahrtenbuch - Ein/Aus-Zustand und Protokoll des MCP-Servers
 *
 * Der Zustand liegt als Unix-Timestamp in app_settings ('mcp_active_until').
 * 0 bzw. Vergangenheit = ausgeschaltet. Einschalten im Admin setzt
 * jetzt + MCP_ACTIVE_HOURS.
 */

class McpAccess
{
    public const SETTING_KEY = 'mcp_active_until';
    public const LOG_FILE    = __DIR__ . '/../logs/mcp.log';
    private const LOG_MAX_BYTES = 5 * 1024 * 1024;

    public static function isConfigured(): bool
    {
        return defined('MCP_TOKEN') && strlen((string)MCP_TOKEN) >= 32;
    }

    public static function activeHours(): int
    {
        return defined('MCP_ACTIVE_HOURS') ? max(1, (int)MCP_ACTIVE_HOURS) : 6;
    }

    /** Timestamp bis wann der Server aktiv ist (0 = aus). */
    public static function activeUntil(PDO $db): int
    {
        $stmt = $db->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([self::SETTING_KEY]);
        return (int)$stmt->fetchColumn();
    }

    public static function isActive(PDO $db): bool
    {
        return self::activeUntil($db) > time();
    }

    /** Schaltet ein (bzw. verlängert) — gilt ab jetzt für MCP_ACTIVE_HOURS. */
    public static function activate(PDO $db): int
    {
        $until = time() + self::activeHours() * 3600;
        self::store($db, (string)$until);
        return $until;
    }

    public static function deactivate(PDO $db): void
    {
        self::store($db, '0');
    }

    private static function store(PDO $db, string $value): void
    {
        $db->prepare(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        )->execute([self::SETTING_KEY, $value]);
    }

    /** Hängt eine Zeile ans MCP-Protokoll an (einfache Rotation bei 5 MB). */
    public static function log(string $message): void
    {
        $file = self::LOG_FILE;
        if (is_file($file) && filesize($file) > self::LOG_MAX_BYTES) {
            @rename($file, $file . '.1');
        }
        $line = sprintf("[%s] %s\n", date('Y-m-d H:i:s'), str_replace(["\r", "\n"], ' ', $message));
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /** Letzte $n Protokollzeilen (neueste zuerst). */
    public static function tail(int $n = 30): array
    {
        if (!is_readable(self::LOG_FILE)) {
            return [];
        }
        $lines = file(self::LOG_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        return array_reverse(array_slice($lines, -$n));
    }
}
