<?php
$pageTitle = 'Kiosk-PC Bootshaus';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

$msg = null;

// POST: Neustart / Chromium-Restart anfordern oder Flag zurückziehen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $_POST['action'] ?? '';
    if ($a === 'neustart') {
        $grund = trim($_POST['grund'] ?? '') ?: null;
        $pdo->prepare("UPDATE kiosk_state
                       SET neustart_pending = 1,
                           neustart_angefordert_am = NOW(),
                           neustart_angefordert_von = ?,
                           neustart_bestaetigt_am = NULL
                       WHERE id = 1")->execute([$_SESSION['user_id'] ?? 0]);
        $pdo->prepare("INSERT INTO kiosk_reboot_log (angefordert_von, art, grund) VALUES (?, 'reboot', ?)")
            ->execute([$_SESSION['user_id'] ?? 0, $grund]);
        audit_log('kiosk_neustart', 'kiosk_state', 1, ['grund' => $grund]);
        $msg = 'Neustart angefordert — wird beim nächsten Heartbeat ausgeführt.';
    } elseif ($a === 'chromium_restart') {
        $grund = trim($_POST['grund'] ?? '') ?: null;
        $pdo->prepare("UPDATE kiosk_state
                       SET chromium_restart_pending = 1,
                           chromium_restart_angefordert_am = NOW(),
                           chromium_restart_angefordert_von = ?,
                           chromium_restart_bestaetigt_am = NULL
                       WHERE id = 1")->execute([$_SESSION['user_id'] ?? 0]);
        $pdo->prepare("INSERT INTO kiosk_reboot_log (angefordert_von, art, grund) VALUES (?, 'chromium', ?)")
            ->execute([$_SESSION['user_id'] ?? 0, $grund]);
        audit_log('kiosk_chromium_restart', 'kiosk_state', 1, ['grund' => $grund]);
        $msg = 'Chromium-Neustart angefordert — wird beim nächsten Heartbeat ausgeführt.';
    } elseif ($a === 'cancel' && is_super_admin()) {
        $pdo->prepare("UPDATE kiosk_state SET neustart_pending = 0 WHERE id = 1")->execute();
        audit_log('kiosk_neustart_cancel', 'kiosk_state', 1);
        $msg = 'Neustart-Anforderung zurückgezogen.';
    } elseif ($a === 'cancel_chromium' && is_super_admin()) {
        $pdo->prepare("UPDATE kiosk_state SET chromium_restart_pending = 0 WHERE id = 1")->execute();
        audit_log('kiosk_chromium_restart_cancel', 'kiosk_state', 1);
        $msg = 'Chromium-Neustart-Anforderung zurückgezogen.';
    } elseif ($a === 'reset_escalation') {
        $pdo->prepare("UPDATE kiosk_state
                       SET consecutive_black_screens = 0,
                           auto_restart_attempts = 0,
                           escalated_at = NULL
                       WHERE id = 1")->execute();
        audit_log('kiosk_eskalation_reset', 'kiosk_state', 1);
        $msg = 'Auto-Heilungs-Zähler zurückgesetzt.';
    }

    // Post-Redirect-Get: verhindert das "Erneut senden?"-Dialog bei Auto-Refresh
    // (Seite lädt sich alle 30 s neu, ohne PRG würde das Browser den POST wiederholen)
    if ($msg !== null) {
        $_SESSION['_flash_kiosk'] = $msg;
    }
    if (function_exists('ob_get_level') && ob_get_level() > 0) {
        @ob_end_clean();
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Flash-Message aus Session aufnehmen (nach Redirect)
if (!empty($_SESSION['_flash_kiosk'])) {
    $msg = $_SESSION['_flash_kiosk'];
    unset($_SESSION['_flash_kiosk']);
}

$state = $pdo->query("SELECT * FROM kiosk_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];

$hb        = $state['letzter_heartbeat'] ?? null;
$secAgo    = $hb ? (time() - strtotime($hb)) : null;
$online    = $hb && $secAgo < 600;        // < 10 Min
$warn      = $hb && $secAgo >= 600 && $secAgo < 1800;
$dead      = !$hb || $secAgo >= 1800;
$pending          = !empty($state['neustart_pending']);
$pendingChromium  = !empty($state['chromium_restart_pending']);
$shotPfad  = $state['screenshot_pfad'] ?? null;
$shotZeit  = $state['screenshot_updated_at'] ?? null;

$historie = $pdo->query("
    SELECT rl.*, bn.name AS angefordert_von_name
    FROM kiosk_reboot_log rl
    LEFT JOIN bekannte_nutzer bn ON bn.user_id = rl.angefordert_von
    ORDER BY rl.id DESC LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

function nice_duration(int $sec): string {
    if ($sec < 60)   return $sec . ' Sek';
    if ($sec < 3600) return floor($sec / 60) . ' Min';
    if ($sec < 86400) return floor($sec / 3600) . ' h ' . floor(($sec % 3600) / 60) . ' min';
    return floor($sec / 86400) . ' Tage';
}
?>
<?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">

    <!-- Status-Karte -->
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">📡 Status</h3>
        <span class="badge <?= $online ? 'bg-success' : ($warn ? 'bg-warning' : 'bg-danger') ?> fs-5 px-3">
          <?= $online ? '✓ ONLINE' : ($warn ? '⚠ VERZÖGERT' : '✗ OFFLINE') ?>
        </span>
      </div>
      <div class="card-body">
        <table class="table table-sm mb-0">
          <tr>
            <th style="width:200px">Letzter Heartbeat</th>
            <td>
              <?php if ($hb): ?>
                <?= date('d.m.Y H:i:s', strtotime($hb)) ?>
                <span class="text-muted">(vor <?= nice_duration((int)$secAgo) ?>)</span>
              <?php else: ?>
                <span class="text-muted">Noch nie</span>
              <?php endif; ?>
            </td>
          </tr>
          <tr>
            <th>IP-Adresse</th>
            <td><code><?= htmlspecialchars($state['letzte_ip'] ?? '–') ?></code></td>
          </tr>
          <tr>
            <th>User-Agent</th>
            <td class="text-muted small"><?= htmlspecialchars($state['letzte_user_agent'] ?? '–') ?></td>
          </tr>
          <tr>
            <th>Neustart-Status</th>
            <td>
              <?php if ($pending): ?>
                <span class="badge bg-warning">⏳ AUSSTEHEND</span>
                seit <?= htmlspecialchars(date('d.m.Y H:i', strtotime($state['neustart_angefordert_am']))) ?>
              <?php else: ?>
                <span class="text-muted">Kein Neustart angefordert</span>
                <?php if (!empty($state['neustart_bestaetigt_am'])): ?>
                  · letzter ausgeführt: <?= date('d.m.Y H:i', strtotime($state['neustart_bestaetigt_am'])) ?>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
          <tr>
            <th>Chromium-Restart</th>
            <td>
              <?php if ($pendingChromium): ?>
                <span class="badge bg-warning">⏳ AUSSTEHEND</span>
                seit <?= htmlspecialchars(date('d.m.Y H:i', strtotime($state['chromium_restart_angefordert_am']))) ?>
              <?php else: ?>
                <span class="text-muted">Kein Restart angefordert</span>
                <?php if (!empty($state['chromium_restart_bestaetigt_am'])): ?>
                  · letzter ausgeführt: <?= date('d.m.Y H:i', strtotime($state['chromium_restart_bestaetigt_am'])) ?>
                <?php endif; ?>
              <?php endif; ?>
            </td>
          </tr>
          <tr>
            <th>Bildschirm-Helligkeit</th>
            <td>
              <?php
                $br = $state['screenshot_avg_brightness'] ?? null;
                $countBlack = (int)($state['consecutive_black_screens'] ?? 0);
                $attempts   = (int)($state['auto_restart_attempts']     ?? 0);
                $escalated  = !empty($state['escalated_at']);
              ?>
              <?php if ($br !== null): ?>
                <?php
                  $cls = $br >= 8 ? 'bg-success' : ($br >= 3 ? 'bg-warning' : 'bg-danger');
                ?>
                <span class="badge <?= $cls ?>"><?= number_format((float)$br, 1) ?> %</span>
                <?php if ($countBlack > 0): ?>
                  <span class="text-warning small ms-2">⚠ <?= $countBlack ?>× schwarz in Folge</span>
                <?php endif; ?>
                <?php if ($attempts > 0 || $escalated): ?>
                  <div class="small mt-1">
                    <?php if ($escalated): ?>
                      <span class="badge bg-danger">🚨 ESKALIERT</span>
                      Auto-Heilung fehlgeschlagen — Super-Admin wurde per Push informiert
                      (<?= date('d.m.Y H:i', strtotime($state['escalated_at'])) ?>)
                    <?php else: ?>
                      Auto-Heilung läuft: <?= $attempts ?>/3 Versuche
                      <?php if (!empty($state['last_auto_restart_at'])): ?>
                        · zuletzt <?= date('d.m.Y H:i', strtotime($state['last_auto_restart_at'])) ?>
                      <?php endif; ?>
                    <?php endif; ?>
                    <form method="post" class="d-inline ms-2" onsubmit="return confirm('Zähler zurücksetzen?')">
                      <input type="hidden" name="action" value="reset_escalation">
                      <button type="submit" class="btn btn-sm btn-outline-secondary">Zurücksetzen</button>
                    </form>
                  </div>
                <?php endif; ?>
              <?php else: ?>
                <span class="text-muted">– (kein Screenshot ausgewertet)</span>
              <?php endif; ?>
            </td>
          </tr>
        </table>
      </div>
    </div>

    <!-- Screenshot -->
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center">
        <h3 class="card-title mb-0">📸 Aktueller Bildschirm</h3>
        <span class="text-muted small">
          <?= $shotZeit ? 'aufgenommen ' . date('d.m.Y H:i', strtotime($shotZeit)) : 'noch kein Screenshot' ?>
        </span>
      </div>
      <div class="card-body text-center" style="background:#1a1a1a">
        <?php if ($shotPfad && file_exists(__DIR__ . '/../../../' . $shotPfad)): ?>
          <img src="<?= str_repeat('../', 3) . htmlspecialchars($shotPfad) ?>?t=<?= htmlspecialchars((string)strtotime($shotZeit)) ?>"
               alt="Kiosk-Screenshot"
               style="max-width:100%;height:auto;border-radius:6px;box-shadow:0 2px 12px rgba(0,0,0,.4)">
        <?php else: ?>
          <div class="py-5 text-muted">
            <div style="font-size:3rem">📷</div>
            <div class="mt-2">Noch kein Screenshot — wartet auf nächsten Heartbeat</div>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Aktionen -->
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">⚡ Aktionen</h3></div>
      <div class="card-body">
        <?php if ($pending): ?>
          <div class="alert alert-warning mb-3">
            ⏳ <strong>Neustart wurde bereits angefordert.</strong> Der Kiosk führt ihn beim nächsten Heartbeat aus (max. 5 Min).
            <?php if (is_super_admin()): ?>
              <form method="post" class="d-inline ms-2" onsubmit="return confirm('Neustart-Anforderung zurückziehen?')">
                <input type="hidden" name="action" value="cancel">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Zurückziehen</button>
              </form>
            <?php endif; ?>
          </div>
        <?php elseif ($pendingChromium): ?>
          <div class="alert alert-warning mb-3">
            ⏳ <strong>Chromium-Neustart wurde bereits angefordert.</strong> Wird beim nächsten Heartbeat ausgeführt (max. 5 Min).
            <?php if (is_super_admin()): ?>
              <form method="post" class="d-inline ms-2" onsubmit="return confirm('Anforderung zurückziehen?')">
                <input type="hidden" name="action" value="cancel_chromium">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Zurückziehen</button>
              </form>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="row g-3">
            <div class="col-md-6">
              <form method="post" onsubmit="return confirm('Nur Chromium neu starten (kein Reboot)?\n\nWird beim nächsten Heartbeat ausgeführt (max. 5 Min).')">
                <input type="hidden" name="action" value="chromium_restart">
                <div class="mb-3">
                  <label class="form-label">Grund (optional)</label>
                  <input type="text" name="grund" class="form-control" maxlength="200" placeholder="z.B. „Browser hängt"">
                </div>
                <button type="submit" class="btn btn-warning w-100">🔁 Nur Chromium neu starten</button>
                <div class="text-muted small mt-2">Schneller (~30 s) — bei Browser-Problemen.</div>
              </form>
            </div>
            <div class="col-md-6">
              <form method="post" onsubmit="return confirm('Kiosk-PC im Bootshaus komplett neu starten lassen?\n\nDer Reboot wird beim nächsten Heartbeat (max. 5 Min) ausgeführt.')">
                <input type="hidden" name="action" value="neustart">
                <div class="mb-3">
                  <label class="form-label">Grund (optional)</label>
                  <input type="text" name="grund" class="form-control" maxlength="200" placeholder="z.B. „System hängt"">
                </div>
                <button type="submit" class="btn btn-danger w-100">🔄 Komplett-Neustart</button>
                <div class="text-muted small mt-2">Vollständiger Reboot (~90 s) — bei Systemproblemen.</div>
              </form>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>

  </div>

  <div class="col-lg-4">

    <!-- Historie -->
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">📋 Aktions-Historie</h3></div>
      <div class="card-body p-0">
        <?php if ($historie): ?>
          <table class="table table-sm mb-0">
            <thead class="small text-muted">
              <tr><th>Zeitpunkt</th><th>Art</th><th>Von</th><th>Grund</th></tr>
            </thead>
            <tbody>
            <?php foreach ($historie as $h): ?>
              <?php $art = $h['art'] ?? 'reboot'; ?>
              <tr>
                <td class="small">
                  <?= date('d.m.Y H:i', strtotime($h['angefordert_am'])) ?>
                  <?php if (!empty($h['bestaetigt_am'])): ?>
                    <span class="text-success">✓</span>
                  <?php else: ?>
                    <span class="text-muted">⏳</span>
                  <?php endif; ?>
                </td>
                <td class="small">
                  <?php if ($art === 'chromium'): ?>
                    <span class="badge bg-warning">🔁 Chromium</span>
                  <?php else: ?>
                    <span class="badge bg-danger">🔄 Reboot</span>
                  <?php endif; ?>
                </td>
                <td class="small"><?= htmlspecialchars($h['angefordert_von_name'] ?? 'System') ?></td>
                <td class="small text-muted"><?= htmlspecialchars($h['grund'] ?? '–') ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        <?php else: ?>
          <div class="p-3 text-muted small">Noch keine Aktions-Anforderungen.</div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Setup-Hinweis -->
    <div class="card">
      <div class="card-header"><h3 class="card-title">⚙️ Setup-Anleitung</h3></div>
      <div class="card-body small">
        <p>Der Kiosk-Pi braucht ein Heartbeat-Script + Cronjob. Setup-Files liegen im Repo unter <code>raspberry_bootshaus/raspberry/</code>:</p>
        <ol class="ps-3">
          <li>Per <code>scp</code> auf den Pi: <code>heartbeat.sh</code> + <code>heartbeat-setup.sh</code></li>
          <li>Auf dem Pi: <code>sudo bash heartbeat-setup.sh</code></li>
          <li>Token-Frage beantworten — Token findest du in <code>config.php → KIOSK_AUTH_TOKEN</code></li>
          <li>Der Installer richtet Cron, Logrotate, Pakete (scrot/curl) automatisch ein</li>
        </ol>
        <p class="text-muted">Volle Anleitung: <code>raspberry_bootshaus/raspberry/INSTALL.md</code> → Abschnitt „Remote-Heartbeat".</p>
      </div>
    </div>

  </div>
</div>

<script>
// Auto-Refresh alle 30 Sek
setTimeout(() => location.reload(), 30000);
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
