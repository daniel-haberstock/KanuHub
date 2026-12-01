<?php
$pageTitle = 'Trainingsgruppen';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../../api/lib/audit.php';

// POST-Aktionen fuer Termin-Mappings
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'mapping_anlegen') {
        $pat   = trim($_POST['name_pattern'] ?? '');
        $gid   = (int)($_POST['trainingsgruppe_id'] ?? 0);
        $modus = ($_POST['anmeldemodus'] ?? 'opt_in') === 'opt_out' ? 'opt_out' : 'opt_in';
        if ($pat !== '') {
            $pdo->prepare("INSERT INTO termin_mapping (name_pattern, trainingsgruppe_id, anmeldemodus, aktiv)
                            VALUES (?, ?, ?, 1)")
                ->execute([$pat, $gid > 0 ? $gid : null, $modus]);
            audit_log('mapping_anlegen', 'termin_mapping', (int)$pdo->lastInsertId(), [
                'pattern' => $pat, 'tg_id' => $gid, 'modus' => $modus,
            ]);
        }
    } elseif ($action === 'mapping_loeschen') {
        // Soft-Delete (nur wenn nicht schon gelöscht)
        $mid = (int)$_POST['mapping_id'];
        try {
            $pdo->prepare("UPDATE termin_mapping
                            SET aktiv = 0, geloescht_am = NOW(), geloescht_von = ?
                            WHERE id = ? AND geloescht_am IS NULL")
                ->execute([$_SESSION['user_id'] ?? 0, $mid]);
        } catch (Throwable $e) {
            // Fallback wenn Migration 028 noch nicht durch
            $pdo->prepare("UPDATE termin_mapping SET aktiv = 0 WHERE id = ?")->execute([$mid]);
        }
        audit_log('mapping_loeschen', 'termin_mapping', $mid);
    } elseif ($action === 'mapping_wiederherstellen') {
        // Nur Super-Admin
        if (!is_super_admin()) {
            header('Location: trainingsgruppen.php?err=nur_super_admin'); exit;
        }
        $mid = (int)$_POST['mapping_id'];
        try {
            $pdo->prepare("UPDATE termin_mapping
                            SET aktiv = 1, geloescht_am = NULL, geloescht_von = NULL
                            WHERE id = ?")->execute([$mid]);
        } catch (Throwable $e) {
            $pdo->prepare("UPDATE termin_mapping SET aktiv = 1 WHERE id = ?")->execute([$mid]);
        }
        audit_log('mapping_wiederherstellen', 'termin_mapping', $mid);
    } elseif ($action === 'mapping_toggle') {
        $mid = (int)$_POST['mapping_id'];
        $pdo->prepare("UPDATE termin_mapping SET aktiv = 1 - aktiv WHERE id = ? AND geloescht_am IS NULL")->execute([$mid]);
    }
    $back = 'trainingsgruppen.php' . (isset($_GET['gruppe']) ? '?gruppe=' . (int)$_GET['gruppe'] : '')
          . ((isset($_GET['gruppe']) ? '&' : '?') . (isset($_GET['show_geloescht']) ? 'show_geloescht=1' : ''));
    header('Location: ' . rtrim($back, '?'));
    exit;
}

$showGeloescht = !empty($_GET['show_geloescht']) && is_super_admin();

// Nur Gruppen mit training_gruppe=1, Mitgliederzahl per Aggregat
$gruppen = $pdo->query("
    SELECT g.id, g.name, COUNT(bg.user_id) AS mitglieder
    FROM redaxo_gruppen g
    LEFT JOIN bekannte_nutzer_gruppen bg ON bg.gruppe_id = g.id
    LEFT JOIN bekannte_nutzer bn        ON bn.user_id = bg.user_id AND COALESCE(bn.aktiv,1) = 1
    WHERE g.training_gruppe = 1
    GROUP BY g.id, g.name
    ORDER BY g.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$detailGid = isset($_GET['gruppe']) ? (int)$_GET['gruppe'] : 0;

// Mappings (Übersicht oben). Standard: nur nicht-gelöschte. Super-Admin kann mit ?show_geloescht=1 alles sehen.
$mappingsAlle = [];
$geloeschteCount = 0;
try {
    $whereGel = $showGeloescht ? '' : 'WHERE m.geloescht_am IS NULL';
    $mappingsAlle = $pdo->query("SELECT m.*, g.name AS gruppe_name,
                                        bg.name AS geloescht_von_name
                                  FROM termin_mapping m
                                  LEFT JOIN redaxo_gruppen g ON g.id = m.trainingsgruppe_id
                                  LEFT JOIN bekannte_nutzer bg ON bg.user_id = m.geloescht_von
                                  $whereGel
                                  ORDER BY m.geloescht_am IS NULL DESC, m.aktiv DESC, m.name_pattern")
                       ->fetchAll(PDO::FETCH_ASSOC);
    $geloeschteCount = (int)$pdo->query("SELECT COUNT(*) FROM termin_mapping WHERE geloescht_am IS NOT NULL")->fetchColumn();
} catch (Throwable $e) {
    // Fallback wenn Migration 028 noch nicht durch
    try {
        $mappingsAlle = $pdo->query("SELECT m.*, g.name AS gruppe_name FROM termin_mapping m
                                      LEFT JOIN redaxo_gruppen g ON g.id = m.trainingsgruppe_id
                                      ORDER BY m.aktiv DESC, m.name_pattern")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e2) {}
}
?>

<?php if (is_super_admin() && $geloeschteCount > 0): ?>
<div class="d-flex justify-content-end mb-2">
  <?php if ($showGeloescht): ?>
    <a href="?<?= isset($_GET['gruppe']) ? 'gruppe=' . (int)$_GET['gruppe'] : '' ?>" class="btn btn-sm btn-outline-secondary">
      Gelöschte ausblenden
    </a>
  <?php else: ?>
    <a href="?show_geloescht=1<?= isset($_GET['gruppe']) ? '&gruppe=' . (int)$_GET['gruppe'] : '' ?>"
       class="btn btn-sm btn-outline-warning">
      🗑 Gelöschte zeigen (<?= $geloeschteCount ?>)
    </a>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="alert alert-info d-flex align-items-center">
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22" class="me-2">
    <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
  </svg>
  <div>
    <strong>Verwaltung erfolgt im REDAXO-Backend.</strong>
    Trainingsgruppen werden in REDAXO unter <em>YCom → Gruppen</em> angelegt
    (Flag <code>training_gruppe = 1</code>). Mitglieder werden ebenfalls dort zugeordnet.
    Diese Übersicht zeigt nur den letzten Sync-Stand — manuelle Änderungen hier sind nicht möglich.
  </div>
</div>

<div class="card">
  <div class="card-header"><h3 class="card-title"><?= count($gruppen) ?> Trainingsgruppen</h3></div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Gruppe</th><th>YCom-ID</th><th class="text-end">Aktive Mitglieder</th><th>Aktion</th></tr></thead>
      <tbody>
      <?php foreach ($gruppen as $g): ?>
      <tr>
        <td class="fw-bold"><?= htmlspecialchars($g['name']) ?></td>
        <td class="text-muted">#<?= (int)$g['id'] ?></td>
        <td class="text-end"><?= (int)$g['mitglieder'] ?></td>
        <td>
          <a href="?gruppe=<?= (int)$g['id'] ?>" class="btn btn-sm btn-ghost-primary">Mitglieder anzeigen</a>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$gruppen): ?>
      <tr><td colspan="4" class="text-muted text-center py-3">
        Keine Trainingsgruppen — entweder noch kein Sync gelaufen oder keine Gruppe in REDAXO mit <code>training_gruppe = 1</code> markiert.
      </td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php
if ($detailGid > 0) {
    $stmt = $pdo->prepare("
        SELECT bn.user_id, bn.name, bn.email, bn.status, COALESCE(bn.aktiv,1) AS aktiv, g.name AS gruppe_name
        FROM bekannte_nutzer_gruppen bg
        JOIN bekannte_nutzer bn  ON bn.user_id = bg.user_id
        JOIN redaxo_gruppen g    ON g.id = bg.gruppe_id
        WHERE bg.gruppe_id = ?
        ORDER BY bn.aktiv DESC, bn.name ASC
    ");
    $stmt->execute([$detailGid]);
    $mitglieder = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $gname = $mitglieder[0]['gruppe_name'] ?? "Gruppe #{$detailGid}";
?>

<!-- Termin-Mappings: Bootshaus/REDAXO-Termine zu dieser Gruppe oder offen für alle -->
<div class="card mt-3">
  <div class="card-header"><h3 class="card-title"><?= htmlspecialchars($gname) ?> — Termin-Mappings</h3></div>
  <div class="card-body">
    <div class="alert alert-info" style="font-size:.85rem">
      Hier werden die wiederkehrenden Termine aus dem <strong>Fahrtenbuch</strong> dieser Trainingsgruppe zugeordnet.
      Der Pattern wird im Termin-Namen gesucht (z.B. <code>"Jugendtraining"</code> matcht alle Termine, deren Name das enthält).
      Mit <strong>"Offen für alle"</strong> wird der Termin allen Mitgliedern angezeigt — ohne Trainingsgruppen-Filter.
    </div>

    <h4 style="font-size:.95rem">Aktive Mappings für diese Gruppe</h4>
    <table class="table table-vcenter">
      <thead><tr><th>Pattern</th><th>Modus</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php
        $myMappings = array_filter($mappingsAlle, fn($m) => (int)$m['trainingsgruppe_id'] === $detailGid);
        foreach ($myMappings as $m):
      ?>
      <?php $isGel = !empty($m['geloescht_am']); ?>
      <tr <?= $isGel ? 'style="background:#fdecea"' : ($m['aktiv'] ? '' : 'style="opacity:.5"') ?>>
        <td>
          <code><?= htmlspecialchars($m['name_pattern']) ?></code>
          <?php if ($isGel): ?>
            <div class="text-muted small mt-1">
              🗑 gelöscht <?= date('d.m.Y H:i', strtotime($m['geloescht_am'])) ?>
              <?php if (!empty($m['geloescht_von_name'])): ?> · von <?= htmlspecialchars($m['geloescht_von_name']) ?><?php endif; ?>
            </div>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($m['anmeldemodus'] === 'opt_out'): ?>
            <span class="badge" style="background:#e6f4f1;color:#1f6f3c">Opt-out (Abmelden)</span>
          <?php else: ?>
            <span class="badge" style="background:#fff4d6;color:#8a6100">Opt-in (Anmelden)</span>
          <?php endif; ?>
        </td>
        <td>
          <?php if (!$isGel): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="mapping_toggle">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-ghost-secondary"><?= $m['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button>
            </form>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($isGel && is_super_admin()): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="mapping_wiederherstellen">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-success">↺ Wiederherstellen</button>
            </form>
          <?php elseif (!$isGel): ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Mapping löschen? (Super-Admin kann wiederherstellen)')">
              <input type="hidden" name="action" value="mapping_loeschen">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-ghost-danger">🗑</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if (!$myMappings): ?>
      <tr><td colspan="4" class="text-muted text-center py-3">Noch kein Mapping für diese Gruppe.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>

    <hr>

    <h4 class="mt-3" style="font-size:.95rem">Neues Mapping</h4>
    <form method="post" class="row g-2 mt-1">
      <input type="hidden" name="action" value="mapping_anlegen">
      <input type="hidden" name="trainingsgruppe_id" value="<?= (int)$detailGid ?>">
      <div class="col-md-7">
        <label class="form-label">Termin-Pattern (Name-Suche, Teilstring)</label>
        <input type="text" name="name_pattern" class="form-control" required placeholder="z.B. Jugendtraining">
        <div class="text-muted small mt-1">Findet alle Bootshaus-Termine, deren Name diesen Text enthält (Groß-/Kleinschreibung egal).</div>
      </div>
      <div class="col-md-5">
        <label class="form-label">Anmelde-Modus</label>
        <select name="anmeldemodus" class="form-select">
          <option value="opt_out" selected>Opt-out — Mitglieder müssen sich abmelden (Standard für Trainings)</option>
          <option value="opt_in">Opt-in — Mitglieder müssen sich anmelden</option>
        </select>
      </div>
      <div class="col-12 mt-2">
        <button type="submit" class="btn" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff">Mapping anlegen</button>
      </div>
    </form>
  </div>
</div>

<!-- Mapping "offen für alle" - separater Bereich -->
<div class="card mt-3">
  <div class="card-header"><h3 class="card-title">Termine "offen für alle" (übergreifend)</h3></div>
  <div class="card-body">
    <p class="text-muted small">
      Termine, die mit dem Pattern matchen, werden allen Mitgliedern angezeigt — ohne Trainingsgruppen-Filter.
      Praktisch für allgemeine Vereinstermine.
    </p>
    <table class="table table-vcenter">
      <thead><tr><th>Pattern</th><th>Modus</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php
        $offenMappings = array_filter($mappingsAlle, fn($m) => empty($m['trainingsgruppe_id']));
        foreach ($offenMappings as $m):
      ?>
      <?php $isGel = !empty($m['geloescht_am']); ?>
      <tr <?= $isGel ? 'style="background:#fdecea"' : ($m['aktiv'] ? '' : 'style="opacity:.5"') ?>>
        <td>
          <code><?= htmlspecialchars($m['name_pattern']) ?></code>
          <?php if ($isGel): ?>
            <div class="text-muted small mt-1">
              🗑 gelöscht <?= date('d.m.Y H:i', strtotime($m['geloescht_am'])) ?>
              <?php if (!empty($m['geloescht_von_name'])): ?> · von <?= htmlspecialchars($m['geloescht_von_name']) ?><?php endif; ?>
            </div>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($m['anmeldemodus'] === 'opt_out'): ?>
            <span class="badge" style="background:#e6f4f1;color:#1f6f3c">Opt-out</span>
          <?php else: ?>
            <span class="badge" style="background:#fff4d6;color:#8a6100">Opt-in</span>
          <?php endif; ?>
        </td>
        <td>
          <?php if (!$isGel): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="mapping_toggle">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-ghost-secondary"><?= $m['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?></button>
            </form>
          <?php endif; ?>
        </td>
        <td>
          <?php if ($isGel && is_super_admin()): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="mapping_wiederherstellen">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-success">↺ Wiederherstellen</button>
            </form>
          <?php elseif (!$isGel): ?>
            <form method="post" style="display:inline" onsubmit="return confirm('Mapping löschen? (Super-Admin kann wiederherstellen)')">
              <input type="hidden" name="action" value="mapping_loeschen">
              <input type="hidden" name="mapping_id" value="<?= (int)$m['id'] ?>">
              <button type="submit" class="btn btn-sm btn-ghost-danger">🗑</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach ?>
      <?php if (!$offenMappings): ?>
      <tr><td colspan="4" class="text-muted text-center py-3">Keine "offen für alle"-Mappings.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
    <hr>
    <form method="post" class="row g-2 mt-1">
      <input type="hidden" name="action" value="mapping_anlegen">
      <input type="hidden" name="trainingsgruppe_id" value="0">
      <div class="col-md-7">
        <label class="form-label">Pattern (offen für alle)</label>
        <input type="text" name="name_pattern" class="form-control" required placeholder="z.B. Vereinstour, Anpaddeln">
      </div>
      <div class="col-md-5">
        <label class="form-label">Modus</label>
        <select name="anmeldemodus" class="form-select">
          <option value="opt_in" selected>Opt-in</option>
          <option value="opt_out">Opt-out</option>
        </select>
      </div>
      <div class="col-12 mt-2">
        <button type="submit" class="btn btn-secondary">Mapping anlegen</button>
      </div>
    </form>
  </div>
</div>
<div class="card mt-3">
  <div class="card-header">
    <h3 class="card-title"><?= htmlspecialchars($gname) ?> — <?= count($mitglieder) ?> Mitglieder</h3>
  </div>
  <div class="table-responsive">
    <table class="table table-vcenter card-table">
      <thead><tr><th>Name</th><th>E-Mail</th><th>Status</th><th>Aktiv</th></tr></thead>
      <tbody>
      <?php foreach ($mitglieder as $m): ?>
      <tr>
        <td class="fw-bold"><?= htmlspecialchars($m['name']) ?></td>
        <td class="text-muted small"><?= htmlspecialchars($m['email'] ?? '') ?></td>
        <td><span class="badge" style="background:#e8e8e8;color:#222"><?= htmlspecialchars($m['status'] ?? '–') ?></span></td>
        <td>
          <?= $m['aktiv']
              ? '<span class="badge" style="background:#d6f1de;color:#1f6f3c">Aktiv</span>'
              : '<span class="badge" style="background:#eee;color:#666">Inaktiv</span>' ?>
        </td>
      </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php } ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
