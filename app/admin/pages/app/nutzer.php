<?php
$pageTitle = 'Nutzerverwaltung';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($action === 'sperren' && $userId) {
        $grund = trim($_POST['grund'] ?? '');
        if (strlen($grund) < 5) {
            $err = 'Bitte einen aussagekräftigen Grund angeben (mind. 5 Zeichen).';
        } else {
            $pdo->prepare("INSERT INTO gesperrte_nutzer (user_id, gesperrt_von, grund) VALUES (?,?,?) ON DUPLICATE KEY UPDATE gesperrt_von=VALUES(gesperrt_von), grund=VALUES(grund), gesperrt_am=NOW()")
                ->execute([$userId, $_SESSION['user_id'], $grund]);
            audit_log('user_sperren', 'bekannte_nutzer', $userId, ['grund' => $grund]);
            header('Location: nutzer.php');
            exit;
        }
    } elseif ($action === 'entsperren' && $userId) {
        $pdo->prepare("DELETE FROM gesperrte_nutzer WHERE user_id=?")->execute([$userId]);
        audit_log('user_entsperren', 'bekannte_nutzer', $userId);
        header('Location: nutzer.php');
        exit;
    }
}

// App-Nutzungs-Filter
$filterApp = $_GET['app'] ?? 'all';
$validFilters = ['all', 'ever', '30d', '7d', 'never'];
if (!in_array($filterApp, $validFilters, true)) $filterApp = 'all';

$where = [];
$params = [];
switch ($filterApp) {
    case 'ever':  $where[] = 'b.letzter_login IS NOT NULL'; break;
    case '30d':   $where[] = 'b.letzter_login >= NOW() - INTERVAL 30 DAY'; break;
    case '7d':    $where[] = 'b.letzter_login >= NOW() - INTERVAL 7 DAY'; break;
    case 'never': $where[] = 'b.letzter_login IS NULL'; break;
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// Counts pro Filter (für Chip-Labels)
$counts = [];
foreach ([
    'all'   => '1=1',
    'ever'  => 'b.letzter_login IS NOT NULL',
    '30d'   => 'b.letzter_login >= NOW() - INTERVAL 30 DAY',
    '7d'    => 'b.letzter_login >= NOW() - INTERVAL 7 DAY',
    'never' => 'b.letzter_login IS NULL',
] as $key => $cond) {
    try { $counts[$key] = (int)$pdo->query("SELECT COUNT(*) FROM bekannte_nutzer b WHERE $cond")->fetchColumn(); }
    catch (Throwable $e) { $counts[$key] = 0; }
}

$stmt = $pdo->prepare("
    SELECT b.user_id, b.name, b.rolle, b.status, COALESCE(b.aktiv,1) AS aktiv,
           b.letzter_login, b.sichtbar, b.hide_statistics, b.membership_no,
           b.app_version,
           (SELECT COUNT(*) FROM push_subscriptions ps WHERE ps.user_id = b.user_id) AS push_subs,
           g.grund, g.gesperrt_am, g.gesperrt_von,
           bg.name AS gesperrt_von_name
    FROM bekannte_nutzer b
    LEFT JOIN gesperrte_nutzer g  ON g.user_id = b.user_id
    LEFT JOIN bekannte_nutzer bg  ON bg.user_id = g.gesperrt_von
    $whereSql
    ORDER BY b.aktiv DESC, b.letzter_login DESC, b.name ASC
");
$stmt->execute($params);
$nutzer = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php if (!empty($err)): ?><div class="alert alert-danger"><?= htmlspecialchars($err) ?></div><?php endif; ?>

<!-- Fahrtenbuch Sync -->
<div class="card mb-3">
  <div class="card-body d-flex align-items-center gap-3">
    <div>
      <div class="fw-bold">Mitglieder-Sync</div>
      <div class="text-muted small">Alle Mitglieder aus dem Fahrtenbuch importieren (bekannte_nutzer)</div>
    </div>
    <button class="btn btn-primary ms-auto" id="sync-btn">Jetzt syncen</button>
    <span id="sync-result" class="text-muted small"></span>
  </div>
</div>
<script>
document.getElementById('sync-btn')?.addEventListener('click', async () => {
  const btn = document.getElementById('sync-btn');
  const res = document.getElementById('sync-result');
  btn.disabled = true; btn.textContent = 'Lädt…';
  try {
    const r = await fetch('<?= $adminRoot ?>../../api/admin/sync_mitglieder.php', {
      method: 'POST', credentials: 'include',
      headers: { 'X-CSRF-Token': '<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>' }
    });
    const d = await r.json();
    res.textContent = r.ok ? d.synced + ' Mitglieder importiert' : (d.error ?? 'Fehler');
    if (r.ok) setTimeout(() => location.reload(), 1000);
  } catch(e) { res.textContent = 'Verbindungsfehler'; }
  btn.disabled = false; btn.textContent = 'Jetzt syncen';
});
</script>

<div class="card mb-3">
  <div class="card-body py-2">
    <div class="d-flex gap-2 align-items-center flex-wrap">
      <span class="text-muted small">App-Nutzung:</span>
      <?php foreach ([
        'all'   => 'Alle',
        'ever'  => 'Jemals eingeloggt',
        '30d'   => 'Letzte 30 Tage',
        '7d'    => 'Letzte 7 Tage',
        'never' => 'Nie eingeloggt',
      ] as $key => $label): ?>
        <a href="?app=<?= $key ?>"
           class="badge text-decoration-none <?= $filterApp === $key ? 'bg-primary' : 'bg-secondary' ?>"
           style="<?= $filterApp === $key ? 'background:' . CLUB_COLOR_PRIMARY . '!important' : '' ?>">
          <?= $label ?> <span class="opacity-75">(<?= $counts[$key] ?? 0 ?>)</span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title">Bekannte Nutzer (<?= count($nutzer) ?>)</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Name</th><th>Status</th><th>Letzter Login</th><th>App-Version</th><th>Push</th><th>Verzeichnis</th><th>Statistik</th><th>Sperre</th><th>Aktionen</th></tr></thead>
      <tbody>
      <?php
        // Doppelten-Erkennung: gleiche Mitgliedsnummer mehrfach?
        $mnCounts = [];
        foreach ($nutzer as $u2) {
            $mn = $u2['membership_no'] ?? null;
            if ($mn) $mnCounts[$mn] = ($mnCounts[$mn] ?? 0) + 1;
        }
      ?>
      <?php foreach ($nutzer as $u): ?>
      <?php $isDup = !empty($u['membership_no']) && ($mnCounts[$u['membership_no']] ?? 0) > 1; ?>
      <tr<?= $isDup ? ' style="background:#fff8e1"' : '' ?>>
        <td>
          <div class="fw-bold"><?= htmlspecialchars($u['name']) ?>
            <?php if ($isDup): ?>
              <span class="badge bg-warning text-dark ms-1" title="Diese Mitgliedsnummer existiert mehrfach in YCom">⚠ Duplikat</span>
            <?php endif; ?>
          </div>
          <div class="text-muted small">
            ID: <?= $u['user_id'] ?>
            <?php if (!empty($u['membership_no'])): ?>
              · Mitgl-Nr: <code><?= htmlspecialchars($u['membership_no']) ?></code>
            <?php endif; ?>
          </div>
        </td>
        <td>
          <?php
            $status = $u['status'] ?? '';
            $isVorstand = $u['rolle'] === 'vorstand' || $status === 'Vorstand';
            if ($isVorstand) {
                echo '<span class="badge" style="background:' . CLUB_COLOR_PRIMARY . ';color:#fff">Vorstand</span>';
            } elseif ($status === 'Ex-Mitglied') {
                echo '<span class="badge" style="background:#fde2e2;color:#a51c1c">Ex-Mitglied</span>';
            } elseif ($status === 'Jugendmitglied') {
                echo '<span class="badge" style="background:#fff4d6;color:#8a6100">Jugend</span>';
            } elseif ($status === 'Gastmitglied') {
                echo '<span class="badge" style="background:#dceefb;color:#1e4f78">Gast</span>';
            } elseif ($status === 'Passivmitglied') {
                echo '<span class="badge" style="background:#e8e8e8;color:#444">Passiv</span>';
            } elseif ($status === 'Vollmitglied' || !$status) {
                echo '<span class="badge" style="background:#d6f1de;color:#1f6f3c">' . ($status ?: 'Mitglied') . '</span>';
            } else {
                echo '<span class="badge" style="background:#e8e8e8;color:#222">' . htmlspecialchars($status) . '</span>';
            }
          ?>
        </td>
        <td class="text-muted"><?= $u['letzter_login'] ? date('d.m.Y H:i', strtotime($u['letzter_login'])) : '–' ?></td>
        <td class="text-muted small"><?= $u['app_version'] ? htmlspecialchars($u['app_version']) : '–' ?></td>
        <td class="text-center"><?= (int)$u['push_subs'] > 0
            ? '<span class="badge bg-success" title="' . (int)$u['push_subs'] . ' aktive Subscription(s)">🔔 ' . (int)$u['push_subs'] . '</span>'
            : '<span class="text-muted">–</span>' ?></td>
        <td><?= $u['sichtbar']
              ? '<span class="badge" style="background:#d6f1de;color:#1f6f3c">Sichtbar</span>'
              : '<span class="badge" style="background:#eee;color:#666">Verborgen</span>' ?></td>
        <td><?= ($u['hide_statistics'] === '1' || $u['hide_statistics'] === 1)
              ? '<span class="badge" style="background:#fff4d6;color:#8a6100">Unsichtbar</span>'
              : '<span class="badge" style="background:#d6f1de;color:#1f6f3c">Sichtbar</span>' ?></td>
        <td>
          <?php if ($u['gesperrt_am']):
            $tip = ($u['grund'] ?? '') .
                   ($u['gesperrt_von_name'] ? ' · gesperrt von ' . $u['gesperrt_von_name'] : '') .
                   ' · ' . date('d.m.Y H:i', strtotime($u['gesperrt_am']));
          ?>
            <span class="badge" style="background:#fde2e2;color:#a51c1c" title="<?= htmlspecialchars($tip) ?>">Gesperrt</span>
            <div class="text-muted small mt-1" style="max-width:200px">
              <?= htmlspecialchars($u['grund'] ?? '') ?><br>
              <?= $u['gesperrt_von_name'] ? '<em>von ' . htmlspecialchars($u['gesperrt_von_name']) . '</em> · ' : '' ?>
              <?= date('d.m.Y', strtotime($u['gesperrt_am'])) ?>
            </div>
          <?php elseif (!$u['aktiv']): ?>
            <span class="badge" style="background:#eee;color:#666">Inaktiv</span>
          <?php else: ?>
            <span class="badge" style="background:#d6f1de;color:#1f6f3c">Aktiv</span>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($u['gesperrt_am']): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="entsperren">
              <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
              <button type="submit" class="btn btn-sm btn-success">Entsperren</button>
            </form>
          <?php else: ?>
            <button class="btn btn-sm btn-danger" onclick="document.getElementById('sperr-form-<?= $u['user_id'] ?>').style.display='block';this.style.display='none'">Sperren</button>
            <form id="sperr-form-<?= $u['user_id'] ?>" method="post" style="display:none;margin-top:6px" class="d-flex gap-2">
              <input type="hidden" name="action" value="sperren">
              <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
              <input type="text" name="grund" class="form-control form-control-sm" placeholder="Grund (Pflicht)" required style="flex:1">
              <button type="submit" class="btn btn-sm btn-danger">OK</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
