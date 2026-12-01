<?php
/**
 * Check and Apply Migrations
 * This script checks if required database columns exist and applies migrations if needed
 */

require_once __DIR__ . '/../config/database.php';

header('Content-Type: text/plain; charset=utf-8');

try {
    $db = Database::getInstance()->getConnection();

    echo "=== Checking Database Structure ===\n\n";

    // Check if water_id and water_custom columns exist in trailer_trips table
    $checkQuery = "
        SELECT COLUMN_NAME
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
        AND TABLE_NAME = 'trailer_trips'
        AND COLUMN_NAME IN ('water_id', 'water_custom')
    ";

    $stmt = $db->prepare($checkQuery);
    $stmt->execute();
    $existingColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $hasWaterId = in_array('water_id', $existingColumns);
    $hasWaterCustom = in_array('water_custom', $existingColumns);

    echo "Checking trailer_trips table:\n";
    echo "  - water_id column: " . ($hasWaterId ? "EXISTS ✓" : "MISSING ✗") . "\n";
    echo "  - water_custom column: " . ($hasWaterCustom ? "EXISTS ✓" : "MISSING ✗") . "\n\n";

    if (!$hasWaterId || !$hasWaterCustom) {
        echo "=== Applying Migration: add_water_fields_to_trailer_trips ===\n\n";

        // Read migration file
        $migrationFile = __DIR__ . '/migrations/add_water_fields_to_trailer_trips.sql';
        if (!file_exists($migrationFile)) {
            throw new Exception("Migration file not found: $migrationFile");
        }

        $sql = file_get_contents($migrationFile);

        // Remove comments and split into individual statements
        $sql = preg_replace('/--.*$/m', '', $sql); // Remove single-line comments
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            function($stmt) { return !empty($stmt); }
        );

        foreach ($statements as $statement) {
            // Skip if column already exists
            if (strpos($statement, 'ADD COLUMN water_id') !== false && $hasWaterId) {
                echo "Skipping: water_id column already exists\n";
                continue;
            }
            if (strpos($statement, 'ADD COLUMN water_custom') !== false && $hasWaterCustom) {
                echo "Skipping: water_custom column already exists\n";
                continue;
            }

            try {
                $db->exec($statement);
                echo "✓ Executed: " . substr($statement, 0, 60) . "...\n";
            } catch (PDOException $e) {
                // Check if error is about duplicate column
                if (strpos($e->getMessage(), 'Duplicate column name') !== false) {
                    echo "⊘ Skipped (already exists): " . substr($statement, 0, 60) . "...\n";
                } else {
                    throw $e;
                }
            }
        }

        echo "\n=== Migration Completed Successfully ===\n";
    } else {
        echo "=== No Migration Needed ===\n";
        echo "All required columns exist.\n";
    }

    // Verify after migration
    $stmt->execute();
    $existingColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "\n=== Final Status ===\n";
    echo "water_id: " . (in_array('water_id', $existingColumns) ? "✓" : "✗") . "\n";
    echo "water_custom: " . (in_array('water_custom', $existingColumns) ? "✓" : "✗") . "\n";

    // ── app_settings Migration ──────────────────────────────────────────
    echo "\n=== Checking app_settings Table ===\n\n";

    $tableCheck = $db->query(
        "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_settings'"
    );
    $tableExists = (int)$tableCheck->fetchColumn() > 0;

    echo "app_settings table: " . ($tableExists ? "EXISTS ✓" : "MISSING ✗") . "\n";

    if (!$tableExists) {
        echo "\n=== Applying Migration: 2026-05_app_settings ===\n\n";

        $migrationFile = __DIR__ . '/migrations/2026-05_app_settings.sql';
        if (!file_exists($migrationFile)) {
            throw new Exception("Migration file not found: $migrationFile");
        }

        $sql        = file_get_contents($migrationFile);
        $sql        = preg_replace('/--.*$/m', '', $sql);
        $statements = array_filter(
            array_map('trim', explode(';', $sql)),
            function($s) { return !empty($s); }
        );

        foreach ($statements as $statement) {
            try {
                $db->exec($statement);
                echo "✓ Executed: " . substr($statement, 0, 80) . "...\n";
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'already exists') !== false) {
                    echo "⊘ Skipped (already exists): " . substr($statement, 0, 60) . "...\n";
                } else {
                    throw $e;
                }
            }
        }

        echo "\n=== app_settings Migration Completed ===\n";
    } else {
        // Sicherstellen dass Default-Eintrag vorhanden
        $db->exec("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('ui_layout', 'v2')");
        $uiLayout = $db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'ui_layout'")->fetchColumn();
        echo "ui_layout setting: " . ($uiLayout !== false ? "'{$uiLayout}' ✓" : "MISSING ✗") . "\n";
    }

} catch (Exception $e) {
    echo "\n=== ERROR ===\n";
    echo $e->getMessage() . "\n";
    exit(1);
}
