<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/db.php';

function session_init(): void {
    if (session_status() === PHP_SESSION_NONE) {
        // Server-side Session-Datei muss genauso lange leben wie der Cookie,
        // sonst loescht Strato sie nach Default-24min und der User wird trotz
        // gueltigem Cookie ausgeloggt.
        ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
        ini_set('session.cookie_lifetime', (string)SESSION_LIFETIME);

        // Eigenes Session-Verzeichnis ausserhalb des shared /tmp — verhindert
        // dass andere Strato-Kunden mit aggressiverem GC unsere Sessions killen.
        $sessDir = __DIR__ . '/../../../sessions';
        if (!is_dir($sessDir)) @mkdir($sessDir, 0700, true);
        if (is_dir($sessDir) && is_writable($sessDir)) {
            session_save_path($sessDir);
        }

        session_name('kh_app');
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'secure'   => getenv('SESSION_COOKIE_SECURE') !== '0',  // lokal (http) per Env abschaltbar
            'httponly' => true,
            // 'Lax' statt 'Strict': sonst werden Cookies bei Push-Click,
            // externen Link-Klicks und PWA-Homescreen-Start NICHT mitgesendet
            // → der User wirkt wie ausgeloggt obwohl die Session noch existiert.
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function require_auth(): void {
    session_init();
    if (empty($_SESSION['user_id'])) {
        json_error(401, 'Nicht angemeldet');
    }
    // Runtime-Sperr- und Aktiv-Check (greift auch bei bestehenden Sessions).
    // Wird einmal pro Request gecached.
    static $checked = false;
    if (!$checked) {
        $checked = true;
        $uid = (int)$_SESSION['user_id'];

        // 1) Manuell gesperrt?
        try {
            $stmt = db()->prepare('SELECT grund FROM gesperrte_nutzer WHERE user_id = ?');
            $stmt->execute([$uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $_SESSION = [];
                if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
                json_error(403, 'Konto gesperrt: ' . ($row['grund'] ?? ''));
            }
        } catch (Exception $e) { /* Tabelle noch nicht vorhanden */ }

        // 2) Status durch Sync auf inaktiv gesetzt? (Ex-Mitglied)
        // → Session wird beendet, User aus der App geworfen
        try {
            $stmt = db()->prepare('SELECT COALESCE(aktiv, 1) AS aktiv, status FROM bekannte_nutzer WHERE user_id = ?');
            $stmt->execute([$uid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row && (int)$row['aktiv'] === 0) {
                $_SESSION = [];
                if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
                $statusLabel = $row['status'] ?: 'Ex-Mitglied';
                json_error(403, 'Konto nicht mehr aktiv (' . $statusLabel . ')');
            }
        } catch (Exception $e) { /* Spalte evtl. noch nicht vorhanden */ }
    }
}

function force_vorstand_member_nos(): array {
    if (!defined('FORCE_VORSTAND_MEMBER_NOS') || FORCE_VORSTAND_MEMBER_NOS === '') return [];
    return array_values(array_filter(array_map('trim', explode(',', FORCE_VORSTAND_MEMBER_NOS))));
}

function super_admin_member_nos(): array {
    if (!defined('SUPER_ADMIN_MEMBER_NOS') || SUPER_ADMIN_MEMBER_NOS === '') return [];
    return array_values(array_filter(array_map('trim', explode(',', SUPER_ADMIN_MEMBER_NOS))));
}

function is_force_vorstand(): bool {
    $mn = $_SESSION['membership_no'] ?? null;
    if ($mn === null || $mn === '') return false;
    return in_array((string)$mn, force_vorstand_member_nos(), true);
}

function is_super_admin(): bool {
    if (empty($_SESSION['user_id'])) return false;
    $myMn = $_SESSION['membership_no'] ?? null;

    // Fallback: Wenn die Session keine Mitgliedsnummer hat (z.B. alte Session
    // oder Sync hatte sie beim Login noch nicht gesetzt), frisch aus
    // bekannte_nutzer nachladen und in die Session uebernehmen.
    if ($myMn === null || $myMn === '') {
        try {
            $st = db()->prepare('SELECT membership_no FROM bekannte_nutzer WHERE user_id = ? LIMIT 1');
            $st->execute([(int)$_SESSION['user_id']]);
            $fresh = $st->fetchColumn();
            if ($fresh !== false && $fresh !== null && $fresh !== '') {
                $myMn = $fresh;
                $_SESSION['membership_no'] = $fresh;
            }
        } catch (Throwable $e) { /* DB nicht verfuegbar — ignorieren */ }
    }

    if ($myMn !== null && $myMn !== '') {
        // Vergleich mit getrimmtem String-Wert (robust gegen int/whitespace)
        if (in_array(trim((string)$myMn), super_admin_member_nos(), true)) return true;
    }
    return false;
}

function require_super_admin(): void {
    require_auth();
    if (!is_super_admin()) json_error(403, 'Nur Super-Admin');
}

function require_vorstand(): void {
    require_auth();
    $uid = (int)($_SESSION['user_id'] ?? 0);

    // Force-Vorstand per Mitgliedsnummer: immer Zugriff
    if (is_force_vorstand()) {
        $_SESSION['rolle'] = 'vorstand';
        return;
    }

    // Live-Recheck aus bekannte_nutzer — Vorstandsstatus folgt strikt dem Sync.
    try {
        $stmt = db()->prepare('SELECT rolle, COALESCE(aktiv,1) AS aktiv FROM bekannte_nutzer WHERE user_id = ?');
        $stmt->execute([$uid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $_SESSION['rolle'] = $row['rolle'];
            if (!$row['aktiv']) json_error(403, 'Konto inaktiv');
        }
    } catch (Throwable $e) { /* Spalte fehlt evtl noch */ }
    if (($_SESSION['rolle'] ?? '') !== 'vorstand') {
        json_error(403, 'Keine Berechtigung');
    }
}

function is_vorstand(): bool {
    static $cache = null;
    if ($cache !== null) return $cache;
    if (empty($_SESSION['user_id'])) return $cache = false;
    $uid = (int)$_SESSION['user_id'];

    // Force-Liste per Mitgliedsnummer: immer Vorstand
    if (is_force_vorstand()) {
        $_SESSION['rolle'] = 'vorstand';
        return $cache = true;
    }
    try {
        $stmt = db()->prepare('SELECT rolle FROM bekannte_nutzer WHERE user_id = ?');
        $stmt->execute([$uid]);
        $rolle = $stmt->fetchColumn() ?: ($_SESSION['rolle'] ?? 'mitglied');
        $_SESSION['rolle'] = $rolle;
        return $cache = ($rolle === 'vorstand');
    } catch (Throwable $e) {
        return $cache = (($_SESSION['rolle'] ?? '') === 'vorstand');
    }
}

function current_user(): array {
    // Onboarding-Bedarf: noch keine bewusste Wahl bei Sichtbarkeit/Statistik getroffen.
    // hide_statistics === null bedeutet: vom Fahrtenbuch nichts geliefert UND in der App nie gesetzt.
    $onboardingNeeded = ($_SESSION['hide_statistics'] ?? null) === null
                     && empty($_SESSION['sichtbar']);

    // App-Module-Toggles (steuern Drawer, Home-Hero, etc.)
    $modules = ['arbeitsstunden' => true, 'challenge' => true];
    if (function_exists('app_setting_bool')) {
        $modules['arbeitsstunden'] = app_setting_bool('module_arbeitsstunden_aktiv', true);
        $modules['challenge']      = app_setting_bool('module_challenge_aktiv',     true);
    } else {
        @require_once __DIR__ . '/settings.php';
        if (function_exists('app_setting_bool')) {
            $modules['arbeitsstunden'] = app_setting_bool('module_arbeitsstunden_aktiv', true);
            $modules['challenge']      = app_setting_bool('module_challenge_aktiv',     true);
        }
    }

    return [
        'user_id'                          => $_SESSION['user_id'] ?? null,
        'name'                             => $_SESSION['name'] ?? '',
        'email'                            => $_SESSION['email'] ?? '',
        'membership_no'                    => $_SESSION['membership_no'] ?? null,
        'rolle'                            => $_SESSION['rolle'] ?? 'mitglied',
        'is_super_admin'                   => is_super_admin(),
        'trainingsgruppen'                 => $_SESSION['trainingsgruppen'] ?? [],
        'hide_statistics'                  => $_SESSION['hide_statistics'] ?? null,
        'hide_statistics_locked'           => $_SESSION['hide_statistics_locked'] ?? false,
        'hide_statistics_returned_visible' => $_SESSION['hide_statistics_returned_visible'] ?? false,
        'sichtbar'                         => $_SESSION['sichtbar'] ?? false,
        'hat_ausgeblendet'                 => $_SESSION['hat_ausgeblendet'] ?? false,
        'onboarding_needed'                => $onboardingNeeded,
        'app_modules'                      => $modules,
    ];
}

function csrf_token(): string {
    session_init();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_check(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN']
          ?? $_POST['_csrf']
          ?? '';
    if (!hash_equals(csrf_token(), $token)) {
        json_error(403, 'Ungültiger CSRF-Token');
    }
}
