<?php
$pageTitle = 'Schwarzes Brett';
require_once __DIR__ . '/../../includes/header.php';

// === POST-Aktionen ===
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'kategorie_anlegen') {
        $name = trim($_POST['name'] ?? '');
        $typ  = $_POST['typ'] ?? 'text';
        if ($name && in_array($typ, ['text','verkauf'], true)) {
            $pdo->prepare("INSERT INTO brett_kategorien (name, typ, erstellt_von, aktiv) VALUES (?,?,?,1)")
                ->execute([$name, $typ, $_SESSION['user_id']]);
        }
    } elseif ($action === 'kategorie_toggle') {
        $id  = (int)$_POST['kategorie_id'];
        $val = (int)$_POST['aktiv'];
        $pdo->prepare("UPDATE brett_kategorien SET aktiv=? WHERE id=?")->execute([$val, $id]);
    } elseif ($action === 'kategorie_typ') {
        $id  = (int)$_POST['kategorie_id'];
        $typ = $_POST['typ'] ?? 'text';
        if (in_array($typ, ['text','verkauf'], true)) {
            $pdo->prepare("UPDATE brett_kategorien SET typ = ? WHERE id = ?")->execute([$typ, $id]);
        }
    } elseif ($action === 'kategorie_sort') {
        $id    = (int)$_POST['kategorie_id'];
        $delta = (int)$_POST['delta'];   // -1 = hoch, +1 = runter
        try {
            // Tausch mit Nachbar — sauberer als nur Wert ändern
            $cur = $pdo->prepare("SELECT COALESCE(sort_order,0) AS s FROM brett_kategorien WHERE id = ?");
            $cur->execute([$id]);
            $curS = (int)$cur->fetchColumn();

            // Nachbar finden
            $cmp = $delta < 0 ? '<' : '>';
            $ord = $delta < 0 ? 'DESC' : 'ASC';
            $nb = $pdo->prepare("SELECT id, COALESCE(sort_order,0) AS s FROM brett_kategorien
                                  WHERE COALESCE(sort_order,0) $cmp ?
                                  ORDER BY COALESCE(sort_order,0) $ord LIMIT 1");
            $nb->execute([$curS]);
            $neighbor = $nb->fetch(PDO::FETCH_ASSOC);
            if ($neighbor) {
                $pdo->prepare("UPDATE brett_kategorien SET sort_order = ? WHERE id = ?")
                    ->execute([(int)$neighbor['s'], $id]);
                $pdo->prepare("UPDATE brett_kategorien SET sort_order = ? WHERE id = ?")
                    ->execute([$curS, (int)$neighbor['id']]);
            } else {
                // kein Nachbar — gewünschten Bereich verlassen
                $pdo->prepare("UPDATE brett_kategorien SET sort_order = ? WHERE id = ?")
                    ->execute([$curS + $delta, $id]);
            }
        } catch (Throwable $e) {}
    } elseif ($action === 'kategorie_umbenennen') {
        $id   = (int)$_POST['kategorie_id'];
        $name = trim($_POST['name'] ?? '');
        if ($name) $pdo->prepare("UPDATE brett_kategorien SET name = ? WHERE id = ?")->execute([$name, $id]);
    } elseif ($action === 'kategorie_loeschen') {
        if (!is_super_admin()) {
            // Vorstand kann nicht löschen — nur Super-Admin
        } else {
            // Soft-Delete der Kategorie + alle Eintraege bleiben erhalten
            $id = (int)$_POST['kategorie_id'];
            $pdo->prepare("UPDATE brett_kategorien SET geloescht=1, geloescht_am=NOW(), geloescht_von=?, aktiv=0 WHERE id=?")
                ->execute([$_SESSION['user_id'], $id]);
        }
    } elseif ($action === 'kategorie_wiederherstellen' && is_super_admin()) {
        $id = (int)$_POST['kategorie_id'];
        $pdo->prepare("UPDATE brett_kategorien SET geloescht=0, geloescht_am=NULL, geloescht_von=NULL, aktiv=1 WHERE id=?")
            ->execute([$id]);
    } elseif ($action === 'eintrag_loeschen') {
        // Soft-Delete: aktiv=0 + Metadata. Inhalt bleibt erhalten.
        $id = (int)$_POST['eintrag_id'];
        $pdo->prepare("UPDATE brett_eintraege SET aktiv=0, geloescht_am=NOW(), geloescht_von=? WHERE id=?")
            ->execute([$_SESSION['user_id'], $id]);
    } elseif ($action === 'eintrag_wiederherstellen' && is_super_admin()) {
        $id = (int)$_POST['eintrag_id'];
        $pdo->prepare("UPDATE brett_eintraege SET aktiv=1, geloescht_am=NULL, geloescht_von=NULL WHERE id=?")
            ->execute([$id]);
    }
    header('Location: brett.php' . (isset($_GET['kategorie']) ? '?kategorie=' . (int)$_GET['kategorie'] : ''));
    exit;
}

// === Daten laden ===
// Super-Admin sieht auch geloeschte Kategorien
$katFilter = is_super_admin() ? '' : 'WHERE COALESCE(k.geloescht,0) = 0';
$kategorien = $pdo->query("
    SELECT k.id, k.name, k.typ, k.aktiv, COALESCE(k.geloescht,0) AS geloescht,
           COALESCE(k.sort_order, 0) AS sort_order,
           (SELECT COUNT(*) FROM brett_eintraege WHERE kategorie_id = k.id) AS eintraege
    FROM brett_kategorien k
    $katFilter
    ORDER BY k.geloescht ASC, k.aktiv DESC, COALESCE(k.sort_order,0) ASC, k.name ASC
")->fetchAll(PDO::FETCH_ASSOC);

$kategorieId = isset($_GET['kategorie']) ? (int)$_GET['kategorie'] : null;
$aktKategorie = null;
$eintraege = [];
if ($kategorieId) {
    $stmt = $pdo->prepare("SELECT * FROM brett_kategorien WHERE id = ?");
    $stmt->execute([$kategorieId]);
    $aktKategorie = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($aktKategorie) {
        // Vorstand sieht nur aktiv=1; Super-Admin sieht alle
        $entryFilter = is_super_admin() ? '' : 'AND e.aktiv = 1';
        $stmt = $pdo->prepare("
            SELECT e.*, bn.name AS user_name
            FROM brett_eintraege e
            LEFT JOIN bekannte_nutzer bn ON bn.user_id = e.user_id
            WHERE e.kategorie_id = ? $entryFilter
            ORDER BY e.erstellt_am DESC
        ");
        $stmt->execute([$kategorieId]);
        $eintraege = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<div class="row">
  <div class="col-md-4">
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">Neue Kategorie</h3></div>
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="action" value="kategorie_anlegen">
          <div class="mb-2">
            <input type="text" name="name" class="form-control form-control-sm" placeholder="Kategoriename" required maxlength="100">
          </div>
          <div class="mb-2">
            <select name="typ" class="form-select form-select-sm">
              <option value="text">Text-Posts</option>
              <option value="verkauf">Verkauf (mit Preis &amp; Zustand)</option>
            </select>
          </div>
          <button type="submit" class="btn btn-sm w-100" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff">Kategorie anlegen</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h3 class="card-title">Kategorien</h3></div>
      <div class="list-group list-group-flush">
        <?php foreach ($kategorien as $k): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center <?= $k['id'] == $kategorieId ? 'active' : '' ?>">
          <a href="?kategorie=<?= (int)$k['id'] ?>" class="text-decoration-none flex-fill <?= $k['id'] == $kategorieId ? 'text-white' : '' ?>" style="color:inherit">
            <div class="fw-bold"><?= htmlspecialchars($k['name']) ?></div>
            <small class="<?= $k['id'] == $kategorieId ? 'text-white-50' : 'text-muted' ?>">
              <?= (int)$k['eintraege'] ?> Einträge · <?= htmlspecialchars($k['typ']) ?><?= $k['aktiv'] ? '' : ' · inaktiv' ?>
            </small>
          </a>
          <?php if (!$k['aktiv']): ?>
            <span class="badge bg-secondary ms-2">aus</span>
          <?php endif; ?>
          <div class="d-flex flex-column ms-2" style="gap:2px">
            <form method="post" style="margin:0">
              <input type="hidden" name="action" value="kategorie_sort">
              <input type="hidden" name="kategorie_id" value="<?= (int)$k['id'] ?>">
              <input type="hidden" name="delta" value="-1">
              <button type="submit" class="btn btn-sm py-0 px-1" title="Hoch" style="line-height:1">▲</button>
            </form>
            <form method="post" style="margin:0">
              <input type="hidden" name="action" value="kategorie_sort">
              <input type="hidden" name="kategorie_id" value="<?= (int)$k['id'] ?>">
              <input type="hidden" name="delta" value="1">
              <button type="submit" class="btn btn-sm py-0 px-1" title="Runter" style="line-height:1">▼</button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
        <?php if (!$kategorien): ?>
        <div class="list-group-item text-muted text-center py-3">Noch keine Kategorien.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-md-8">
    <?php if ($aktKategorie): ?>
    <!-- Kategorie-Eigenschaften: Name + Typ -->
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">Kategorie-Eigenschaften</h3></div>
      <div class="card-body">
        <div class="row g-2">
          <div class="col-md-7">
            <form method="post" class="d-flex gap-2">
              <input type="hidden" name="action" value="kategorie_umbenennen">
              <input type="hidden" name="kategorie_id" value="<?= (int)$aktKategorie['id'] ?>">
              <label class="form-label me-2 mb-0 align-self-center" style="white-space:nowrap">Name:</label>
              <input type="text" name="name" class="form-control form-control-sm" required maxlength="100"
                     value="<?= htmlspecialchars($aktKategorie['name']) ?>">
              <button type="submit" class="btn btn-sm" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff">Speichern</button>
            </form>
          </div>
          <div class="col-md-5">
            <form method="post" class="d-flex gap-2">
              <input type="hidden" name="action" value="kategorie_typ">
              <input type="hidden" name="kategorie_id" value="<?= (int)$aktKategorie['id'] ?>">
              <label class="form-label me-2 mb-0 align-self-center" style="white-space:nowrap">Typ:</label>
              <select name="typ" class="form-select form-select-sm">
                <option value="text"    <?= $aktKategorie['typ'] === 'text'    ? 'selected' : '' ?>>Text-Posts (z.B. Mitfahrt)</option>
                <option value="verkauf" <?= $aktKategorie['typ'] === 'verkauf' ? 'selected' : '' ?>>Verkauf (mit Preis)</option>
              </select>
              <button type="submit" class="btn btn-sm" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff">OK</button>
            </form>
          </div>
        </div>
        <div class="text-muted small mt-2">
          <strong>Text-Posts</strong>: ohne Preis-Feld (Mitfahrgelegenheit, Diskussion, Aushänge).<br>
          <strong>Verkauf</strong>: mit Preis und Zustand (z.B. „Boote-Markt", „Paddel & Zubehör").
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-header">
        <h3 class="card-title"><?= htmlspecialchars($aktKategorie['name']) ?></h3>
        <div class="card-options d-flex gap-2">
          <?php if (empty($aktKategorie['geloescht'])): ?>
            <form method="post" style="display:inline">
              <input type="hidden" name="action" value="kategorie_toggle">
              <input type="hidden" name="kategorie_id" value="<?= (int)$aktKategorie['id'] ?>">
              <input type="hidden" name="aktiv" value="<?= $aktKategorie['aktiv'] ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm btn-ghost-secondary">
                <?= $aktKategorie['aktiv'] ? 'Deaktivieren' : 'Aktivieren' ?>
              </button>
            </form>
          <?php endif; ?>
          <?php if (is_super_admin()): ?>
            <?php if (!empty($aktKategorie['geloescht'])): ?>
              <form method="post" style="display:inline">
                <input type="hidden" name="action" value="kategorie_wiederherstellen">
                <input type="hidden" name="kategorie_id" value="<?= (int)$aktKategorie['id'] ?>">
                <button type="submit" class="btn btn-sm btn-ghost-success">Wiederherstellen</button>
              </form>
            <?php else: ?>
              <form method="post" style="display:inline" onsubmit="return confirm('Kategorie als gelöscht markieren? Inhalt bleibt zur Forensik erhalten.')">
                <input type="hidden" name="action" value="kategorie_loeschen">
                <input type="hidden" name="kategorie_id" value="<?= (int)$aktKategorie['id'] ?>">
                <button type="submit" class="btn btn-sm btn-ghost-danger">Kategorie löschen</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="table-responsive">
        <table class="table table-vcenter card-table">
          <thead><tr><th>Titel</th><th>Autor</th><th>Datum</th><?= $aktKategorie['typ'] === 'verkauf' ? '<th>Preis</th>' : '' ?><th></th></tr></thead>
          <tbody>
          <?php foreach ($eintraege as $e): ?>
          <tr <?= !$e['aktiv'] ? 'style="opacity:.5"' : '' ?>>
            <td>
              <div class="fw-bold"><?= htmlspecialchars($e['titel']) ?>
                <?php if (!$e['aktiv']): ?>
                  <span class="badge ms-1" style="background:#fde2e2;color:#a51c1c">gelöscht</span>
                <?php endif; ?>
              </div>
              <?php if (!empty($e['beschreibung'])): ?>
                <div class="text-muted small"><?= nl2br(htmlspecialchars(mb_substr($e['beschreibung'], 0, 200))) ?><?= mb_strlen($e['beschreibung']) > 200 ? '…' : '' ?></div>
              <?php endif; ?>
            </td>
            <td class="text-muted small"><?= htmlspecialchars($e['user_name'] ?? 'ID:' . $e['user_id']) ?></td>
            <td class="text-muted small" style="white-space:nowrap"><?= date('d.m.Y', strtotime($e['erstellt_am'])) ?></td>
            <?php if ($aktKategorie['typ'] === 'verkauf'): ?>
              <td><?= $e['preis'] !== null ? number_format((float)$e['preis'], 2, ',', '.') . ' €' : '–' ?></td>
            <?php endif; ?>
            <td>
              <?php if ($e['aktiv']): ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Eintrag löschen? Inhalt bleibt zur Forensik erhalten.')">
                  <input type="hidden" name="action" value="eintrag_loeschen">
                  <input type="hidden" name="eintrag_id" value="<?= (int)$e['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-ghost-danger py-0">🗑</button>
                </form>
              <?php elseif (is_super_admin()): ?>
                <form method="post" style="display:inline">
                  <input type="hidden" name="action" value="eintrag_wiederherstellen">
                  <input type="hidden" name="eintrag_id" value="<?= (int)$e['id'] ?>">
                  <button type="submit" class="btn btn-sm btn-ghost-success py-0" title="Wiederherstellen">↻</button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
          <?php if (!$eintraege): ?>
          <tr><td colspan="<?= $aktKategorie['typ'] === 'verkauf' ? 5 : 4 ?>" class="text-muted text-center py-3">Keine Einträge.</td></tr>
          <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php else: ?>
    <div class="card card-body text-muted text-center py-5">
      Kategorie aus der Liste wählen, um Einträge zu sehen.
    </div>
    <?php endif; ?>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
