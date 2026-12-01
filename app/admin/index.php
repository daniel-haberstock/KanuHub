<?php
// Redirect to login if not authenticated, to dashboard if logged in
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/auth.php';

session_init();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Login form submission
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $loginErr = '';

    if ($email && $password) {
        $ch = curl_init(FAHRTENBUCH_API_URL . '/api/statistics/login.php');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query(['email' => $email, 'password' => $password]),
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_SSL_VERIFYPEER => !DEBUG,
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200) {
            $data = json_decode($res, true);
            $mid  = $data['member_id'] ?? $data['id'] ?? null;
            $name = $data['member_name'] ?? $data['name'] ?? '';
            if ($mid) {
                require_once __DIR__ . '/../api/lib/db.php';
                $pdo = db();
                $debugInfo = [
                    'mid' => (int)$mid,
                    'name' => $name,
                    'force_vorstand_member_nos_raw' => defined('FORCE_VORSTAND_MEMBER_NOS') ? FORCE_VORSTAND_MEMBER_NOS : '(undefined)',
                ];
                try {
                    // Source of Truth: bekannte_nutzer.rolle (vom Sync gesetzt)
                    $stmt = $pdo->prepare("SELECT user_id, name, rolle, membership_no, COALESCE(aktiv,1) AS aktiv, status FROM bekannte_nutzer WHERE user_id = ?");
                    $stmt->execute([$mid]);
                    $bnRow = $stmt->fetch(PDO::FETCH_ASSOC);
                    $debugInfo['bekannte_nutzer_row'] = $bnRow ?: '(nicht in bekannte_nutzer!)';

                    // Force-Vorstand per Mitgliedsnummer (überlebt YCom-Re-Imports)
                    $forceMns = function_exists('force_vorstand_member_nos') ? force_vorstand_member_nos() : [];
                    $myMn     = (string)($bnRow['membership_no'] ?? '');
                    $forceMatch = $myMn !== '' && in_array($myMn, $forceMns, true);
                    $debugInfo['force_member_nos_parsed'] = $forceMns;
                    $debugInfo['my_membership_no']        = $myMn ?: '(leer)';
                    $debugInfo['force_match']             = $forceMatch;

                    $isVorstand = $forceMatch
                        || ($bnRow && $bnRow['rolle'] === 'vorstand' && (int)$bnRow['aktiv'] === 1);
                    $debugInfo['isVorstand'] = $isVorstand;
                } catch (Throwable $e) {
                    $loginErr  = 'DB-Tabellen fehlen — Migration 005/006/007 im Loader ausführen!';
                    $debugInfo['exception'] = $e->getMessage();
                    $isVorstand = false;
                }
                if ($isVorstand) {
                    $_SESSION['user_id'] = $mid;
                    $_SESSION['name']    = $name;
                    $_SESSION['rolle']   = 'vorstand';
                    // Update bekannte_nutzer
                    try {
                        $pdo->prepare("INSERT INTO bekannte_nutzer (user_id, name, rolle, letzter_login) VALUES (?,?,'vorstand',NOW()) ON DUPLICATE KEY UPDATE name=VALUES(name), rolle='vorstand', letzter_login=NOW()")
                            ->execute([$mid, $name]);
                    } catch (Throwable $e) { /* bekannte_nutzer fehlt evtl noch */ }
                    header('Location: index.php');
                    exit;
                } else if (empty($loginErr)) {
                    $loginErr = 'Kein Vorstand-Zugang.';
                }
            } else {
                $loginErr = 'Login fehlgeschlagen.';
            }
        } else {
            $loginErr = 'Ungültige Zugangsdaten.';
        }
    } else {
        $loginErr = 'Bitte alle Felder ausfüllen.';
    }
}

// Show login if not authenticated
if (!isset($_SESSION['user_id']) || ($_SESSION['rolle'] ?? '') !== 'vorstand') {
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login – Kanuhub Verwaltung</title>
  <link rel="stylesheet" href="assets/tabler.min.css">
</head>
<body class="antialiased d-flex flex-column">
<div class="page page-center">
  <div class="container container-tight py-4">
    <div class="text-center mb-4">
      <h1 class="fw-bold" style="color:<?= CLUB_COLOR_PRIMARY ?>">Kanuhub Verwaltung</h1>
      <p class="text-muted">Nur für Vorstandsmitglieder</p>
    </div>
    <div class="card card-md">
      <div class="card-body">
        <?php if (!empty($loginErr)): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($loginErr) ?></div>
        <?php endif; ?>
        <?php if (!empty($debugInfo) && defined('DEBUG') && DEBUG): ?>
          <div class="alert alert-warning" style="font-family:monospace;font-size:.78rem;white-space:pre-wrap;text-align:left">
<strong>Diagnose:</strong>
<?= htmlspecialchars(json_encode($debugInfo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>
          </div>
          <script>
            console.group('[Kanuhub Admin Login Diagnose]');
            console.log(<?= json_encode($debugInfo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>);
            console.groupEnd();
          </script>
        <?php endif; ?>
        <form method="post" action="index.php">
          <div class="mb-3">
            <label class="form-label">E-Mail</label>
            <input type="email" name="email" class="form-control" required autofocus>
          </div>
          <div class="mb-2">
            <label class="form-label">Passwort</label>
            <input type="password" name="password" class="form-control" required>
          </div>
          <div class="form-footer">
            <button type="submit" class="btn btn-primary w-100" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">Anmelden</button>
          </div>
        </form>
      </div>
    </div>
    <div class="text-center mt-3">
      <a href="<?= CLUB_WEBSITE_URL ?>/fahrtenbuch_bootshaus_beta/" class="text-muted" target="_blank" rel="noopener">← Zur App</a>
    </div>
  </div>
</div>
<script src="assets/tabler.min.js"></script>
</body>
</html>
<?php
    exit;
}

// Dashboard
require_once __DIR__ . '/../api/lib/db.php';
$pdo = db();
$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';

// Kennzahlen — gegen fehlende Tabellen abgesichert
function safe_count(PDO $pdo, string $sql): int {
    try { return (int)$pdo->query($sql)->fetchColumn(); }
    catch (Throwable $e) { return 0; }
}
$userHeute  = safe_count($pdo, "SELECT COUNT(*) FROM bekannte_nutzer WHERE DATE(letzter_login) = CURDATE()");
$newsAnzahl = safe_count($pdo, "SELECT COUNT(*) FROM news WHERE veroeffentlicht = 1");
$chatMsgs   = safe_count($pdo, "SELECT COUNT(*) FROM chat_nachrichten WHERE geloescht = 0 AND DATE(erstellt_am) = CURDATE()");
$offeneNews = safe_count($pdo, "SELECT COUNT(*) FROM news WHERE lesebestaetigung = 1 AND push_gesendet = 0");
?>

<div class="row row-deck row-cards">
  <div class="col-sm-6 col-lg-3">
    <div class="card">
      <div class="card-body">
        <div class="subheader">Aktive User heute</div>
        <div class="h1"><?= (int)$userHeute ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card">
      <div class="card-body">
        <div class="subheader">News gesamt</div>
        <div class="h1"><?= (int)$newsAnzahl ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card">
      <div class="card-body">
        <div class="subheader">Chat-Nachrichten heute</div>
        <div class="h1"><?= (int)$chatMsgs ?></div>
      </div>
    </div>
  </div>
  <div class="col-sm-6 col-lg-3">
    <div class="card">
      <div class="card-body">
        <div class="subheader">Offene Bestätigungen</div>
        <div class="h1"><?= (int)$offeneNews ?></div>
      </div>
    </div>
  </div>
</div>

<div class="row mt-4">
  <div class="col-12">
    <div class="card">
      <div class="card-header"><h3 class="card-title">Schnell-Links</h3></div>
      <div class="card-body">
        <div class="row g-3">
          <?php
          $links = [
            ['pages/app/news.php',            'News & Lesebestätigungen'],
            ['pages/app/termine.php',          'Termine & Teilnehmer'],
            ['pages/app/trainingsgruppen.php', 'Trainingsgruppen'],
            ['pages/app/chat.php',             'Chat-Kanäle'],
            ['pages/app/nutzer.php',           'Nutzerverwaltung'],
            ['pages/fahrtenbuch/fahrten.php',  'Letzte Fahrten'],
          ];
          foreach ($links as [$href, $label]):
          ?>
          <div class="col-sm-6 col-lg-4">
            <a href="<?= $href ?>" class="btn w-100" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff;border:none"><?= $label ?></a>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
