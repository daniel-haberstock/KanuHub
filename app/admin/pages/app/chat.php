<?php
$pageTitle = 'Chat-Kanäle';
require_once __DIR__ . '/../../includes/header.php';

// Grundsatz (Datenschutz): Die Verwaltung zeigt KEINE Chat-Inhalte — für niemanden,
// auch nicht für Super-Admins. Hier werden nur Vereins-Kanäle verwaltet (anlegen,
// archivieren, sortieren, löschen). Moderation einzelner Nachrichten passiert in der App
// durch die Beteiligten selbst. Bitte keine Nachrichtenansicht wieder einbauen.
//
// 1:1- (typ=direkt) und Trainingsgruppen-Kanäle (zugang=trainingsgruppe) tauchen
// hier gar nicht erst auf.
function kanalErlaubt(PDO $pdo, int $kanalId): bool {
    $st = $pdo->prepare("SELECT typ, zugang FROM chat_kanaele WHERE id = ?");
    $st->execute([$kanalId]);
    $k = $st->fetch(PDO::FETCH_ASSOC);
    if (!$k) return false;
    return $k['typ'] !== 'direkt' && $k['zugang'] !== 'trainingsgruppe';
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Guard: keine Aktionen auf 1:1- und Trainingsgruppen-Kanäle
    $guardKanalId = isset($_POST['kanal_id']) ? (int)$_POST['kanal_id'] : null;
    if ($guardKanalId && !kanalErlaubt($pdo, $guardKanalId)) {
        http_response_code(403);
        exit('Kein Zugriff auf diesen Kanal.');
    }
    if ($action === 'archivieren') {
        $id  = (int)$_POST['kanal_id'];
        $val = (int)$_POST['archiviert'];
        $pdo->prepare("UPDATE chat_kanaele SET archiviert=? WHERE id=?")->execute([$val, $id]);
    } elseif ($action === 'kanal_sort') {
        $id    = (int)$_POST['kanal_id'];
        $delta = (int)$_POST['delta'];
        try {
            $cur = $pdo->prepare("SELECT COALESCE(sort_order,0) AS s FROM chat_kanaele WHERE id = ?");
            $cur->execute([$id]);
            $curS = (int)$cur->fetchColumn();
            $cmp = $delta < 0 ? '<' : '>';
            $ord = $delta < 0 ? 'DESC' : 'ASC';
            $nb = $pdo->prepare("SELECT id, COALESCE(sort_order,0) AS s FROM chat_kanaele
                                  WHERE COALESCE(sort_order,0) $cmp ?
                                  ORDER BY COALESCE(sort_order,0) $ord LIMIT 1");
            $nb->execute([$curS]);
            $neighbor = $nb->fetch(PDO::FETCH_ASSOC);
            if ($neighbor) {
                $pdo->prepare("UPDATE chat_kanaele SET sort_order = ? WHERE id = ?")
                    ->execute([(int)$neighbor['s'], $id]);
                $pdo->prepare("UPDATE chat_kanaele SET sort_order = ? WHERE id = ?")
                    ->execute([$curS, (int)$neighbor['id']]);
            } else {
                $pdo->prepare("UPDATE chat_kanaele SET sort_order = ? WHERE id = ?")
                    ->execute([$curS + $delta, $id]);
            }
        } catch (Throwable $e) {}
    } elseif ($action === 'kanal_anlegen') {
        $name      = trim($_POST['name']   ?? '');
        $typ       = $_POST['typ']         ?? 'gruppe';
        $zugang    = $_POST['zugang']      ?? 'alle';
        $gruppeId  = $zugang === 'trainingsgruppe' ? (int)($_POST['trainingsgruppe_id'] ?? 0) : null;
        if ($name && in_array($typ, ['gruppe','termin'], true) && in_array($zugang, ['alle','trainingsgruppe','vorstand'], true)) {
            $pdo->prepare("INSERT INTO chat_kanaele (name, erstellt_von, typ, zugang, trainingsgruppe_id) VALUES (?,?,?,?,?)")
                ->execute([$name, $_SESSION['user_id'], $typ, $zugang, $gruppeId]);
        }
    } elseif ($action === 'kanal_loeschen') {
        if (!is_super_admin()) {
            $err = 'Kanal löschen ist nur dem Super-Admin erlaubt.';
        } else {
            // Soft-Delete: Kanal ist für alle unsichtbar, Super-Admin kann ihn
            // wiederherstellen. Nachrichten werden auch dabei nicht angezeigt.
            $id = (int)$_POST['kanal_id'];
            $pdo->prepare("UPDATE chat_kanaele SET geloescht=1, geloescht_am=NOW(), geloescht_von=? WHERE id=?")
                ->execute([$_SESSION['user_id'], $id]);
            header('Location: chat.php');
            exit;
        }
    } elseif ($action === 'kanal_wiederherstellen') {
        if (!is_super_admin()) { $err = 'Nur Super-Admin'; }
        else {
            $id = (int)$_POST['kanal_id'];
            $pdo->prepare("UPDATE chat_kanaele SET geloescht=0, geloescht_am=NULL, geloescht_von=NULL WHERE id=?")
                ->execute([$id]);
            header('Location: chat.php?kanal=' . $id);
            exit;
        }
    }
    header('Location: chat.php' . (isset($_GET['kanal']) ? '?kanal=' . (int)$_GET['kanal'] : ''));
    exit;
}

// Trainingsgruppen für Zugang-Auswahl
$trainingsgruppen = $pdo->query("SELECT id, name FROM redaxo_gruppen WHERE training_gruppe = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);

// Sichtbarkeit:
//  - Niemand (auch nicht Super-Admin) sieht 1:1-Kanaele (typ='direkt') oder
//    Trainingsgruppen-Kanaele (zugang='trainingsgruppe') — Datenschutz.
//  - Super-Admin sieht zusaetzlich soft-geloeschte Vereins-Kanaele (Wiederherstellen).
$listWhere = "WHERE k.typ <> 'direkt' AND k.zugang <> 'trainingsgruppe'"
           . (is_super_admin() ? '' : ' AND k.geloescht = 0');
$kanaele = $pdo->query("
    SELECT k.*, COALESCE(k.sort_order, 0) AS sort_order,
           (SELECT COUNT(*) FROM chat_nachrichten WHERE kanal_id=k.id AND geloescht=0) AS msg_count,
           (SELECT MAX(erstellt_am) FROM chat_nachrichten WHERE kanal_id=k.id AND geloescht=0) AS letzte_aktivitaet
    FROM chat_kanaele k $listWhere
    ORDER BY k.geloescht ASC, k.archiviert ASC, COALESCE(k.sort_order,0) ASC, letzte_aktivitaet DESC
")->fetchAll(PDO::FETCH_ASSOC);

$kanalId = isset($_GET['kanal']) ? (int)$_GET['kanal'] : null;
$aktKanal = $kanalId ? $pdo->query("SELECT * FROM chat_kanaele WHERE id=$kanalId")->fetch(PDO::FETCH_ASSOC) : null;

// 1:1- und Trainingsgruppen-Kanäle auch nicht per direkter URL (?kanal=ID)
if ($aktKanal && ($aktKanal['typ'] === 'direkt' || $aktKanal['zugang'] === 'trainingsgruppe')) {
    $aktKanal = null;
}
if ($aktKanal) {
    // Nur Kennzahlen, keine Inhalte
    $st = $pdo->prepare("SELECT COUNT(*) AS n, COUNT(DISTINCT user_id) AS personen, MIN(erstellt_am) AS erste, MAX(erstellt_am) AS letzte
                         FROM chat_nachrichten WHERE kanal_id = ? AND geloescht = 0");
    $st->execute([(int)$aktKanal['id']]);
    $stats = $st->fetch(PDO::FETCH_ASSOC);
}
?>

<div class="row">
  <div class="col-md-4">
    <div class="card mb-3">
      <div class="card-header"><h3 class="card-title">Neuer Kanal</h3></div>
      <div class="card-body">
        <form method="post">
          <input type="hidden" name="action" value="kanal_anlegen">
          <div class="mb-2">
            <input type="text" name="name" class="form-control form-control-sm" placeholder="Kanalname" required maxlength="100">
          </div>
          <div class="mb-2">
            <select name="typ" class="form-select form-select-sm">
              <option value="gruppe">Gruppe</option>
              <option value="termin">Termin</option>
            </select>
          </div>
          <div class="mb-2">
            <select name="zugang" class="form-select form-select-sm" id="zugang-sel">
              <option value="alle">Alle Mitglieder</option>
              <option value="vorstand">Nur Vorstand</option>
              <option value="trainingsgruppe">Trainingsgruppe</option>
            </select>
          </div>
          <div class="mb-2" id="tg-row" style="display:none">
            <select name="trainingsgruppe_id" class="form-select form-select-sm">
              <option value="">– Trainingsgruppe wählen –</option>
              <?php foreach ($trainingsgruppen as $tg): ?>
                <option value="<?= (int)$tg['id'] ?>"><?= htmlspecialchars($tg['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-sm w-100" style="background:<?= CLUB_COLOR_PRIMARY ?>;color:#fff">Kanal anlegen</button>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h3 class="card-title">Kanäle</h3></div>
      <div class="list-group list-group-flush">
        <?php foreach ($kanaele as $k): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center <?= $k['id'] == $kanalId ? 'active' : '' ?>" style="<?= !empty($k['geloescht']) ? 'opacity:.5' : '' ?>">
          <a href="?kanal=<?= $k['id'] ?>" class="flex-fill text-decoration-none <?= $k['id'] == $kanalId ? 'text-white' : '' ?>" style="color:inherit">
            <div class="fw-bold"><?= htmlspecialchars($k['name']) ?></div>
            <small class="<?= $k['id'] == $kanalId ? 'text-white-50' : 'text-muted' ?>">
              <?= $k['msg_count'] ?> Nachrichten<?= $k['archiviert'] ? ' · archiviert' : '' ?><?= !empty($k['geloescht']) ? ' · GELÖSCHT' : '' ?>
            </small>
          </a>
          <span class="badge bg-secondary me-1"><?= $k['zugang'] ?></span>
          <div class="d-flex flex-column" style="gap:2px">
            <form method="post" style="margin:0">
              <input type="hidden" name="action" value="kanal_sort">
              <input type="hidden" name="kanal_id" value="<?= (int)$k['id'] ?>">
              <input type="hidden" name="delta" value="-1">
              <button type="submit" class="btn btn-sm py-0 px-1" title="Hoch" style="line-height:1">▲</button>
            </form>
            <form method="post" style="margin:0">
              <input type="hidden" name="action" value="kanal_sort">
              <input type="hidden" name="kanal_id" value="<?= (int)$k['id'] ?>">
              <input type="hidden" name="delta" value="1">
              <button type="submit" class="btn btn-sm py-0 px-1" title="Runter" style="line-height:1">▼</button>
            </form>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="col-md-8">
    <?php if ($aktKanal): ?>
    <div class="card">
      <div class="card-header">
        <h3 class="card-title"><?= htmlspecialchars($aktKanal['name']) ?></h3>
        <div class="card-options d-flex gap-2">
          <form method="post" style="display:inline">
            <input type="hidden" name="action" value="archivieren">
            <input type="hidden" name="kanal_id" value="<?= $aktKanal['id'] ?>">
            <input type="hidden" name="archiviert" value="<?= $aktKanal['archiviert'] ? '0' : '1' ?>">
            <button type="submit" class="btn btn-sm btn-ghost-secondary">
              <?= $aktKanal['archiviert'] ? 'Reaktivieren' : 'Archivieren' ?>
            </button>
          </form>
          <?php if (is_super_admin()): ?>
            <?php if (!empty($aktKanal['geloescht'])): ?>
              <form method="post" style="display:inline">
                <input type="hidden" name="action" value="kanal_wiederherstellen">
                <input type="hidden" name="kanal_id" value="<?= $aktKanal['id'] ?>">
                <button type="submit" class="btn btn-sm btn-ghost-success">Wiederherstellen</button>
              </form>
            <?php else: ?>
              <form method="post" style="display:inline" onsubmit="return confirm('Kanal löschen? Er verschwindet für alle Mitglieder.')">
                <input type="hidden" name="action" value="kanal_loeschen">
                <input type="hidden" name="kanal_id" value="<?= $aktKanal['id'] ?>">
                <button type="submit" class="btn btn-sm btn-ghost-danger">Kanal löschen</button>
              </form>
            <?php endif; ?>
          <?php endif; ?>
        </div>
      </div>
      <div class="card-body">
        <div class="row text-center">
          <div class="col"><div class="h2 mb-0"><?= (int)$stats['n'] ?></div><div class="text-muted small">Nachrichten</div></div>
          <div class="col"><div class="h2 mb-0"><?= (int)$stats['personen'] ?></div><div class="text-muted small">schreibende Personen</div></div>
          <div class="col"><div class="h2 mb-0"><?= $stats['letzte'] ? date('d.m.', strtotime($stats['letzte'])) : '–' ?></div><div class="text-muted small">letzte Aktivität</div></div>
        </div>
        <div class="text-muted small mt-3">
          Zugang: <strong><?= htmlspecialchars($aktKanal['zugang']) ?></strong> · Typ: <?= htmlspecialchars($aktKanal['typ']) ?>
          <?= $aktKanal['archiviert'] ? ' · archiviert' : '' ?><?= !empty($aktKanal['geloescht']) ? ' · gelöscht' : '' ?>
        </div>
        <div class="alert alert-info small mt-3 mb-0">
          🔒 Chat-Inhalte sind in der Verwaltung nicht einsehbar – auch nicht für Super-Admins.
          Nachrichten löschen die Verfasser – bzw. Vorstandsmitglieder in ihren Kanälen – direkt im Chat der App.
        </div>
      </div>
    </div>
    <?php else: ?>
    <div class="card card-body text-muted text-center py-5">
      Kanal aus der Liste wählen, um ihn zu verwalten.<br>
      <span class="small">Chat-Inhalte sind hier bewusst nicht einsehbar.</span>
    </div>
    <?php endif; ?>
  </div>
</div>

<script>
document.getElementById('zugang-sel')?.addEventListener('change', function() {
  document.getElementById('tg-row').style.display = this.value === 'trainingsgruppe' ? '' : 'none';
});
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
