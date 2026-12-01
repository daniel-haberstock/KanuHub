<?php
/**
 * Cleanup-Skript: Mitglieder ohne membership_no aus bekannte_nutzer entfernen.
 *
 * Anlass: Beim ersten Sync gab es einen Bug — User wurden ohne mitglied_nr
 * importiert. Die echten Mitglieder haben heute alle eine Nummer.
 *
 * Sicherheits-Regeln:
 * - Passwort-geschützt (LOADER_PASSWORD)
 * - Erst Diagnose anzeigen, dann mit Knopfdruck löschen
 * - User die irgendwo gepostet/aktiv sind → werden NICHT gelöscht (anonymisiert geloggt)
 * - Audit-Log-Eintrag pro Löschung
 * - Aufräumen: zugehörige push_subscriptions + bekannte_nutzer_gruppen werden mitgelöscht
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/audit.php';

session_name('kh_cleanup');
session_start();

// ── Auth ───────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (hash_equals(LOADER_PASSWORD, $_POST['password'])) {
        $_SESSION['cleanup_auth'] = true;
    } else {
        $authErr = 'Falsches Passwort';
    }
}
if (empty($_SESSION['cleanup_auth'])) {
    ?>
    <!doctype html><meta charset="utf-8"><title>Cleanup — Login</title>
    <style>body{font-family:system-ui;max-width:420px;margin:80px auto;padding:0 20px}
    input,button{display:block;width:100%;padding:10px;font-size:16px;margin:8px 0;box-sizing:border-box}
    .err{color:#b00;margin:8px 0}</style>
    <h1>Cleanup-Tool — Login</h1>
    <?php if (!empty($authErr)): ?><div class="err"><?= htmlspecialchars($authErr) ?></div><?php endif; ?>
    <form method="post">
      <input type="password" name="password" placeholder="LOADER_PASSWORD" required autofocus>
      <button>Login</button>
    </form>
    <?php
    exit;
}

$pdo = db();

// ── Diagnose: Kandidaten finden ────────────────────────────────────────────
$kandStmt = $pdo->query("
    SELECT user_id, name, email, rolle, status, COALESCE(aktiv,1) AS aktiv,
           letzter_login, erstellt_am
    FROM bekannte_nutzer
    WHERE membership_no IS NULL OR membership_no = ''
    ORDER BY name ASC
");
$kandidaten = $kandStmt->fetchAll(PDO::FETCH_ASSOC);

// Pro Kandidat prüfen ob er irgendwo Aktivität hat
function aktivitaet(PDO $pdo, int $uid): array {
    $aktiv = [];
    $checks = [
        'chat_nachrichten'      => "SELECT COUNT(*) FROM chat_nachrichten WHERE user_id = ?",
        'chat_kanaele'          => "SELECT COUNT(*) FROM chat_kanaele WHERE erstellt_von = ?",
        'brett_eintraege'       => "SELECT COUNT(*) FROM brett_eintraege WHERE user_id = ?",
        'news_lesebestaetigung' => "SELECT COUNT(*) FROM news_lesebestaetigung WHERE user_id = ?",
        'termin_anmeldungen'    => "SELECT COUNT(*) FROM termin_anmeldungen WHERE user_id = ?",
        'training_abmeldungen'  => "SELECT COUNT(*) FROM training_abmeldungen WHERE user_id = ?",
        'audit_log_actor'       => "SELECT COUNT(*) FROM audit_log WHERE actor_user_id = ?",
    ];
    foreach ($checks as $label => $sql) {
        try {
            $st = $pdo->prepare($sql);
            $st->execute([$uid]);
            $cnt = (int)$st->fetchColumn();
            if ($cnt > 0) $aktiv[$label] = $cnt;
        } catch (Throwable $e) { /* Tabelle evtl. nicht da */ }
    }
    return $aktiv;
}

// Aktivität anreichern
foreach ($kandidaten as &$k) {
    $k['aktivitaet'] = aktivitaet($pdo, (int)$k['user_id']);
    $k['darf_geloescht_werden'] = empty($k['aktivitaet']);
}
unset($k);

$loeschbar = array_filter($kandidaten, fn($k) => $k['darf_geloescht_werden']);
$gesperrt  = array_filter($kandidaten, fn($k) => !$k['darf_geloescht_werden']);

// ── DELETE auf Knopfdruck ──────────────────────────────────────────────────
$result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_all') {
    if (($_POST['confirm'] ?? '') !== 'JA LÖSCHEN') {
        $result = ['err' => 'Bestätigung "JA LÖSCHEN" fehlt — abgebrochen.'];
    } else {
        $deleted = 0; $errors = [];
        $pdo->beginTransaction();
        try {
            foreach ($loeschbar as $k) {
                $uid = (int)$k['user_id'];
                // Aufräumen vor DELETE
                try { $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM bekannte_nutzer_gruppen WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM gesperrte_nutzer WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM chat_benachrichtigungen WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM brett_benachrichtigungen WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM chat_kanal_gelesen WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM benachrichtigungen WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}
                try { $pdo->prepare("DELETE FROM push_taeglich WHERE user_id = ?")->execute([$uid]); } catch (Throwable $e) {}

                // DELETE bekannte_nutzer
                $stmt = $pdo->prepare("DELETE FROM bekannte_nutzer WHERE user_id = ? AND (membership_no IS NULL OR membership_no = '')");
                $stmt->execute([$uid]);
                if ($stmt->rowCount()) {
                    $deleted++;
                    audit_log('cleanup_user_ohne_mitglnr', 'bekannte_nutzer', $uid, [
                        'name'  => $k['name'],
                        'email' => $k['email'],
                        'letzter_login' => $k['letzter_login'],
                    ]);
                }
            }
            $pdo->commit();
            $result = ['ok' => true, 'deleted' => $deleted];
        } catch (Throwable $e) {
            $pdo->rollBack();
            $result = ['err' => 'Fehler: ' . $e->getMessage()];
        }
        // Listen neu berechnen
        header('Location: cleanup_no_membership.php?done=' . $deleted);
        exit;
    }
}

$justDone = isset($_GET['done']) ? (int)$_GET['done'] : null;
?>
<!doctype html>
<meta charset="utf-8">
<title>Cleanup: Mitglieder ohne membership_no</title>
<style>
body { font-family: system-ui; max-width: 1100px; margin: 30px auto; padding: 0 20px; color: #222; }
h1 { margin-top: 0; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th, td { border: 1px solid #ddd; padding: 6px 8px; text-align: left; vertical-align: top; }
th { background: #f4f4f4; }
.warn { background: #fff8e1; padding: 12px; border-left: 4px solid #f9a825; margin: 16px 0; }
.danger { background: #fdecea; padding: 12px; border-left: 4px solid #b71c1c; margin: 16px 0; }
.ok { background: #e8f5e9; padding: 12px; border-left: 4px solid #2e7d32; margin: 16px 0; }
.muted { color: #666; font-size: .85em; }
.act { background: #f9f9f9; padding: 4px 6px; border-radius: 4px; margin: 1px; display: inline-block; font-size: .8em; }
button.danger-btn { background: #b71c1c; color: #fff; border: none; padding: 12px 20px; font-size: 16px; cursor: pointer; border-radius: 4px; }
button.danger-btn:hover { background: #8a0000; }
input[type=text] { padding: 8px 10px; font-size: 14px; }
</style>

<h1>🧹 Cleanup: Mitglieder ohne membership_no</h1>

<?php if ($justDone !== null): ?>
  <div class="ok">✓ <?= $justDone ?> Nutzer gelöscht.</div>
<?php endif; ?>

<?php if ($result && !empty($result['err'])): ?>
  <div class="danger"><?= htmlspecialchars($result['err']) ?></div>
<?php endif; ?>

<div class="warn">
  <strong>Anlass:</strong> Beim ersten Sync wurden User ohne <code>membership_no</code> importiert.
  Die echten Mitglieder haben heute alle eine Nummer. Hier wird angezeigt, wer betroffen ist.
</div>

<h2>Übersicht</h2>
<ul>
  <li>Gesamt-Kandidaten (membership_no leer): <strong><?= count($kandidaten) ?></strong></li>
  <li>Davon <strong style="color:#2e7d32">löschbar</strong> (keine Aktivität): <strong><?= count($loeschbar) ?></strong></li>
  <li>Davon <strong style="color:#b71c1c">gesperrt</strong> (haben Aktivität — werden NICHT gelöscht): <strong><?= count($gesperrt) ?></strong></li>
</ul>

<?php if (count($loeschbar) > 0): ?>
<div class="danger">
  <strong>⚠ Achtung:</strong> Folgende Aktion ist nicht rückgängig zu machen.
  Es werden <?= count($loeschbar) ?> User samt zugehörigen push_subscriptions, gruppen, benachrichtigungen entfernt.
  <br><br>
  <form method="post" onsubmit="return confirm('Wirklich <?= count($loeschbar) ?> Nutzer endgültig löschen?')">
    <input type="hidden" name="action" value="delete_all">
    Tippe <strong>JA LÖSCHEN</strong> zur Bestätigung:
    <input type="text" name="confirm" placeholder="JA LÖSCHEN" required style="width:200px">
    <button type="submit" class="danger-btn">🗑 <?= count($loeschbar) ?> Nutzer löschen</button>
  </form>
</div>
<?php endif; ?>

<h2>📋 Löschbare Nutzer (<?= count($loeschbar) ?>)</h2>
<?php if (!$loeschbar): ?>
  <p class="muted">Keine löschbaren Nutzer — gut so.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>ID</th><th>Name</th><th>E-Mail</th><th>Status</th><th>Letzter Login</th>
  </tr></thead>
  <tbody>
  <?php foreach ($loeschbar as $k): ?>
    <tr>
      <td><?= (int)$k['user_id'] ?></td>
      <td><?= htmlspecialchars($k['name'] ?? '–') ?></td>
      <td class="muted"><?= htmlspecialchars($k['email'] ?? '–') ?></td>
      <td><?= htmlspecialchars($k['status'] ?? '–') ?> <?= !$k['aktiv'] ? '(inaktiv)' : '' ?></td>
      <td class="muted"><?= $k['letzter_login'] ? date('d.m.Y H:i', strtotime($k['letzter_login'])) : 'nie' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<h2>🔒 Gesperrte Nutzer — werden NICHT gelöscht (<?= count($gesperrt) ?>)</h2>
<?php if (!$gesperrt): ?>
  <p class="muted">Keine.</p>
<?php else: ?>
<table>
  <thead><tr>
    <th>ID</th><th>Name</th><th>Status</th><th>Letzter Login</th><th>Aktivität</th>
  </tr></thead>
  <tbody>
  <?php foreach ($gesperrt as $k): ?>
    <tr>
      <td><?= (int)$k['user_id'] ?></td>
      <td><?= htmlspecialchars($k['name'] ?? '–') ?></td>
      <td><?= htmlspecialchars($k['status'] ?? '–') ?></td>
      <td class="muted"><?= $k['letzter_login'] ? date('d.m.Y H:i', strtotime($k['letzter_login'])) : 'nie' ?></td>
      <td>
        <?php foreach ($k['aktivitaet'] as $tab => $n): ?>
          <span class="act"><?= htmlspecialchars($tab) ?>: <?= $n ?></span>
        <?php endforeach; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
<p class="muted">
  Diese User haben Inhalte hinterlassen. Wenn sie wirklich raus sollen, müssten ihre Beiträge
  zuerst manuell zugeordnet (oder mitgelöscht) werden — siehe Admin-UI je Modul.
</p>
<?php endif; ?>
