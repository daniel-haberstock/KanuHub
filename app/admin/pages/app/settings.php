<?php
$pageTitle = 'App-Einstellungen';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../config/config.php';
require_once __DIR__ . '/../../../api/lib/settings.php';
require_once __DIR__ . '/../../../api/lib/audit.php';
require_once __DIR__ . '/../../../api/lib/app_version.php';

$runningVersion = app_version();

$msg = null;
$warn = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    set_app_setting('module_arbeitsstunden_aktiv', !empty($_POST['module_arbeitsstunden_aktiv']) ? '1' : '0');
    set_app_setting('module_challenge_aktiv',     !empty($_POST['module_challenge_aktiv'])     ? '1' : '0');
    set_app_setting('sos_enabled',                !empty($_POST['sos_enabled'])                ? '1' : '0');
    set_app_setting('arbeitsstunden_soll_jahr', (string)(int)($_POST['arbeitsstunden_soll_jahr'] ?? 10));
    set_app_setting('arbeitsstunden_satz_euro', (string)(float)($_POST['arbeitsstunden_satz_euro'] ?? 15));

    // App-Update-Steuerung
    $reqVersion = trim((string)($_POST['app_required_version'] ?? ''));
    // Sicherheit gegen Endlos-Update-Schleife: required darf nicht hoeher sein
    // als die aktuell ausgelieferte Code-Version.
    if ($reqVersion !== '' && version_compare($reqVersion, $runningVersion, '>')) {
        $warn = "Mindest-Version ($reqVersion) ist höher als die ausgelieferte Version ($runningVersion). "
              . "Das würde eine Endlos-Update-Schleife verursachen — Wert wurde auf $runningVersion begrenzt.";
        $reqVersion = $runningVersion;
    }
    set_app_setting('app_required_version', $reqVersion);
    set_app_setting('app_force_update', !empty($_POST['app_force_update']) ? '1' : '0');

    // SOS-Empfänger
    $sosIds = $_POST['sos_empfaenger'] ?? [];
    if (!is_array($sosIds)) $sosIds = [];
    $sosIds = array_values(array_unique(array_filter(array_map('intval', $sosIds))));
    set_app_setting('sos_empfaenger_user_ids', implode(',', $sosIds));

    audit_log('app_setting_admin', 'app_settings', null);
    $msg = 'Einstellungen gespeichert.';
}

$modul     = app_setting_bool('module_arbeitsstunden_aktiv', true);
$challenge = app_setting_bool('module_challenge_aktiv',     true);
$sosOn     = app_setting_bool('sos_enabled',                 true);
$soll      = app_setting_int('arbeitsstunden_soll_jahr', 10);
$satz      = app_setting_float('arbeitsstunden_satz_euro', 15);
$reqVer    = trim((string)app_setting('app_required_version', ''));
$forceUpd  = app_setting_bool('app_force_update', false);

// SOS-Empfänger-Daten
$sosKonfig = trim((string)app_setting('sos_empfaenger_user_ids', ''));
$sosAusgewaehlt = $sosKonfig !== '' ? array_map('intval', array_filter(explode(',', $sosKonfig))) : [];

$vorstand = [];
try {
    $vorstand = $pdo->query("
        SELECT bn.user_id, bn.name, bn.email,
               CASE WHEN EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bn.user_id) THEN 1 ELSE 0 END AS push
        FROM bekannte_nutzer bn
        WHERE bn.rolle = 'vorstand' AND COALESCE(bn.aktiv,1) = 1
        ORDER BY bn.name ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<?php if ($warn): ?><div class="alert alert-warning"><?= htmlspecialchars($warn) ?></div><?php endif; ?>

<form method="post">
  <div class="card mb-3">
    <div class="card-header"><h3 class="card-title">📲 App-Update</h3></div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        Die ausgelieferte App-Version ist <strong><?= htmlspecialchars($runningVersion) ?></strong>
        (aus <code>config/version.php</code> — bei jedem Release dort erhöhen).
        Clients mit einer älteren geladenen Version erhalten einen Update-Hinweis.
      </p>
      <div class="mb-3" style="max-width:280px">
        <label class="form-label" for="reqver"><strong>Mindest-Version</strong></label>
        <input type="text" name="app_required_version" id="reqver" class="form-control"
               value="<?= htmlspecialchars($reqVer) ?>" placeholder="<?= htmlspecialchars($runningVersion) ?>">
        <div class="form-text">Leer = automatisch die ausgelieferte Version (<?= htmlspecialchars($runningVersion) ?>). Darf nicht höher sein.</div>
      </div>
      <div class="form-check form-switch">
        <input type="checkbox" name="app_force_update" value="1" class="form-check-input"
               id="forceupd" <?= $forceUpd ? 'checked' : '' ?>>
        <label class="form-check-label" for="forceupd"><strong>🚨 Zwangsupdate</strong></label>
        <div class="form-text">
          An: Veraltete Clients sehen ein blockierendes Vollbild-Overlay und können erst nach dem Update weiterarbeiten.<br>
          Aus: Veraltete Clients sehen nur einen schließbaren Hinweis-Toast.
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header"><h3 class="card-title">🧩 Module ein-/ausblenden</h3></div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        Steuert sowohl die Mitglieder-App als auch den Admin-Bereich. Deaktivierte Module verschwinden aus Sidebar und Drawer, die zugehörigen APIs liefern 404.
      </p>
      <div class="form-check form-switch mb-2">
        <input type="checkbox" name="module_arbeitsstunden_aktiv" value="1" class="form-check-input"
               id="m1" <?= $modul ? 'checked' : '' ?>>
        <label class="form-check-label" for="m1"><strong>🛠️ Arbeitsdienst-Modul</strong></label>
        <div class="form-text">Drawer-Eintrag „Arbeitsstunden" + Admin-Sidebar „Arbeitsdienst"</div>
      </div>
      <div class="form-check form-switch mb-2">
        <input type="checkbox" name="module_challenge_aktiv" value="1" class="form-check-input"
               id="m2" <?= $challenge ? 'checked' : '' ?>>
        <label class="form-check-label" for="m2"><strong>🏆 Vereins-Challenge</strong></label>
        <div class="form-text">Home-Hero-Karte + Drawer-Eintrag + Admin-Sidebar „Vereins-Challenge" + Cron-Push</div>
      </div>
      <div class="form-check form-switch">
        <input type="checkbox" name="sos_enabled" value="1" class="form-check-input"
               id="m_sos" <?= $sosOn ? 'checked' : '' ?>>
        <label class="form-check-label" for="m_sos"><strong>🚨 Notfall-Button (SOS)</strong></label>
        <div class="form-text">Floating-Button auf Fahrt + Sektion „Notfall-Kontakte" in den Mitglied-Einstellungen.</div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header"><h3 class="card-title">🛠️ Arbeitsdienst-Konfiguration</h3></div>
    <div class="card-body">
      <p class="text-muted small mb-3">Nur relevant wenn Arbeitsdienst-Modul aktiv ist.</p>
      <div class="row g-3" style="max-width:560px">
        <div class="col-md-6">
          <label class="form-label">Soll-Stunden pro Jahr</label>
          <input type="number" name="arbeitsstunden_soll_jahr" class="form-control" min="0" step="1"
                 value="<?= (int)$soll ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Ausgleichs-Satz (€/h)</label>
          <input type="number" name="arbeitsstunden_satz_euro" class="form-control" min="0" step="0.5"
                 value="<?= number_format($satz, 2, '.', '') ?>">
        </div>
      </div>
    </div>
  </div>

  <div class="card mb-3">
    <div class="card-header"><h3 class="card-title">🚨 SOS-Empfänger</h3></div>
    <div class="card-body">
      <p class="text-muted small mb-3">
        Wer bekommt einen Push, wenn ein Mitglied SOS auslöst?
        <strong>Nichts ausgewählt</strong> = <strong>alle Vorstandsmitglieder</strong> (Default).
        Sonst nur die ausgewählten Personen.
      </p>
      <?php if (!$vorstand): ?>
        <div class="text-muted">Keine Vorstandsmitglieder gefunden.</div>
      <?php else: ?>
        <div class="row g-2">
          <?php foreach ($vorstand as $v): $uid = (int)$v['user_id']; ?>
            <div class="col-md-6">
              <label class="form-check d-flex align-items-center gap-2 p-2 border rounded" style="cursor:pointer">
                <input type="checkbox" name="sos_empfaenger[]" value="<?= $uid ?>"
                       class="form-check-input mt-0"
                       <?= in_array($uid, $sosAusgewaehlt, true) ? 'checked' : '' ?>>
                <div style="flex:1">
                  <div class="fw-bold"><?= htmlspecialchars($v['name']) ?></div>
                  <div class="text-muted small">
                    ID <?= $uid ?>
                    <?= $v['push'] ? ' · <span class="text-success">✓ Push aktiv</span>' : ' · <span class="text-warning">⚠ Kein Push</span>' ?>
                  </div>
                </div>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <button type="submit" class="btn btn-primary" style="background:<?= CLUB_COLOR_PRIMARY ?>;border-color:<?= CLUB_COLOR_PRIMARY ?>">
    Alle Einstellungen speichern
  </button>
</form>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
