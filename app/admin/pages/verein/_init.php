<?php
/**
 * Gemeinsamer Einstieg für alle Seiten der Vereinsverwaltung.
 * Vor dem Einbinden kann $pageTitle gesetzt werden. Exporte (CSV/XML) müssen VOR diesem
 * Include passieren (siehe vv_export_auth()).
 */
require_once __DIR__ . '/../../../api/lib/verein.php';
require_once __DIR__ . '/../../../api/lib/auth.php';

/** Nach POST: Meldung merken und auf dieselbe Seite umleiten (Post/Redirect/Get). */
function vv_redirect(string $msg, string $typ = 'success', ?string $ziel = null): never {
    $_SESSION['vv_flash'] = [$typ, $msg];
    header('Location: ' . ($ziel ?? $_SERVER['REQUEST_URI']));
    exit;
}

function vv_post_ok(): bool {
    return $_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''));
}

if (!isset($skipHeader)) {
    require_once __DIR__ . '/../../includes/header.php';
}
require_once __DIR__ . '/../../../api/lib/audit.php';
vv_tabellen();
$csrf = csrf_token();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$wer = (string)($_SESSION['name'] ?? 'Vorstand');
$flash = $_SESSION['vv_flash'] ?? null;
unset($_SESSION['vv_flash']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($csrf, (string)($_POST['_csrf'] ?? ''))) {
    $flash = ['danger', 'Sitzung abgelaufen – bitte Seite neu laden.'];
}
function vv_flash_html(?array $flash): string {
    if (!$flash) return '';
    return '<div class="alert alert-' . htmlspecialchars($flash[0]) . ' alert-dismissible">' . htmlspecialchars($flash[1])
         . '<a class="btn-close" data-bs-dismiss="alert"></a></div>';
}
echo vv_flash_html($flash);
