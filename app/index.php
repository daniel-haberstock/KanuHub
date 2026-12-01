<?php require_once __DIR__ . '/config/config.php'; require_once __DIR__ . '/api/lib/app_version.php'; ?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <title><?= htmlspecialchars(CLUB_NAME) ?> App</title>
  <meta name="theme-color" content="<?= htmlspecialchars(CLUB_COLOR_PRIMARY) ?>">
  <meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="mobile-web-app-capable" content="yes">
  <link rel="manifest" href="manifest.php">
  <link rel="icon" type="image/png" href="favicon.png">
  <link rel="apple-touch-icon" href="assets/img/icons/icon-192.png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700&family=Inter:wght@400;500;600;700&display=swap">
  <link rel="stylesheet" href="assets/css/app.css">
  <style>
    :root {
      --river: <?= htmlspecialchars(CLUB_COLOR_PRIMARY) ?>;
      --current: <?= htmlspecialchars(CLUB_COLOR_ACCENT) ?>;
    }
  </style>
  <script>
    window.KH_CONFIG = {
      vapidPublicKey: '<?= htmlspecialchars(VAPID_PUBLIC_KEY) ?>',
      clubName: '<?= htmlspecialchars(CLUB_NAME) ?>',
      clubShort: '<?= htmlspecialchars(CLUB_SHORT_NAME) ?>',
      colorPrimary: '<?= htmlspecialchars(CLUB_COLOR_PRIMARY) ?>',
      colorAccent: '<?= htmlspecialchars(CLUB_COLOR_ACCENT) ?>',
      logoUrl: '<?= htmlspecialchars(CLUB_LOGO_URL) ?>',
      websiteUrl: '<?= htmlspecialchars(CLUB_WEBSITE_URL) ?>',
      redaxoBackendUrl: '<?= htmlspecialchars(REDAXO_BACKEND_URL) ?>',
      pegelName: '<?= htmlspecialchars(defined('PEGEL_NAME') ? PEGEL_NAME : 'Pegelstand') ?>',
      appVersion: '<?= htmlspecialchars(app_version()) ?>',
      sosEnabled: <?php
        require_once __DIR__ . '/api/lib/db.php';
        require_once __DIR__ . '/api/lib/settings.php';
        echo app_setting_bool('sos_enabled', true) ? 'true' : 'false';
      ?>,
      debug: <?= (defined('DEBUG') && DEBUG) ? 'true' : 'false' ?>
    };
  </script>
</head>
<body>
  <div id="app">
    <div id="loading-screen">
      <div class="splash-logo">
        <img src="<?= htmlspecialchars(CLUB_LOGO_URL) ?>" alt="<?= htmlspecialchars(CLUB_SHORT_NAME) ?>" onerror="this.style.display='none'">
        <div class="splash-name"><?= htmlspecialchars(CLUB_SHORT_NAME) ?></div>
      </div>
    </div>
  </div>
  <script src="assets/js/app.js" type="module"></script>
</body>
</html>
