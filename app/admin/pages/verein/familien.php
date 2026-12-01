<?php
/**
 * Vereinsverwaltung – Familien: Familienverbund mit zahlender Person (Familiendeckel, Familien-Aufnahmegebühr).
 */
$pageTitle = 'Familien';
require_once __DIR__ . '/_init.php';

$alle = vv_mitglieder(false);
$arten = vv_arten();
$jahr = (int)date('Y');

if (vv_post_ok()) {
    $a = $_POST['aktion'] ?? '';
    $pdo = db();
    if ($a === 'neu') {
        $name = trim($_POST['name'] ?? '');
        $zahler = (int)($_POST['zahler'] ?? 0) ?: null;
        if ($name === '') vv_redirect('Bitte einen Namen angeben.', 'danger');
        $pdo->prepare("INSERT INTO vv_familien (name, zahler_member_id) VALUES (?,?)")->execute([$name, $zahler]);
        $fid = (int)$pdo->lastInsertId();
        if ($zahler) $pdo->prepare("UPDATE vv_mitglieder SET familie_id=? WHERE member_id=?")->execute([$fid, $zahler]);
        audit_log('vv_familie_neu', 'vv_familien', $fid, ['name' => $name]);
        vv_redirect("Familie „{$name}“ angelegt.", 'success', '?id=' . $fid);
    }
    $fid = (int)($_POST['id'] ?? 0);
    if ($a === 'speichern' && $fid) {
        $pdo->prepare("UPDATE vv_familien SET name=?, zahler_member_id=?, notiz=? WHERE id=?")
            ->execute([trim($_POST['name']), (int)$_POST['zahler'] ?: null, trim($_POST['notiz'] ?? '') ?: null, $fid]);
        vv_redirect('Gespeichert.');
    }
    if ($a === 'hinzu' && $fid && ($mid = (int)($_POST['member_id'] ?? 0))) {
        $pdo->prepare("UPDATE vv_mitglieder SET familie_id=? WHERE member_id=?")->execute([$fid, $mid]);
        vv_redirect(($alle[$mid]['name'] ?? 'Mitglied') . ' hinzugefügt.');
    }
    if ($a === 'entfernen' && ($mid = (int)($_POST['member_id'] ?? 0))) {
        $pdo->prepare("UPDATE vv_mitglieder SET familie_id=NULL WHERE member_id=?")->execute([$mid]);
        $pdo->prepare("UPDATE vv_familien SET zahler_member_id=NULL WHERE zahler_member_id=?")->execute([$mid]);
        vv_redirect('Aus der Familie entfernt.');
    }
    if ($a === 'loeschen' && $fid) {
        $pdo->prepare("UPDATE vv_mitglieder SET familie_id=NULL WHERE familie_id=?")->execute([$fid]);
        $pdo->prepare("DELETE FROM vv_familien WHERE id=?")->execute([$fid]);
        audit_log('vv_familie_loeschen', 'vv_familien', $fid);
        vv_redirect('Familie aufgelöst.', 'success', 'familien.php');
    }
}

$familien = db()->query("SELECT * FROM vv_familien ORDER BY name")->fetchAll();
$mitglieder = [];
foreach ($alle as $m) if (!empty($m['familie_id'])) $mitglieder[(int)$m['familie_id']][] = $m;
$deckel = vv_gebuehr('familie_deckel', 1, "$jahr-01-01");
$optionen = '';
foreach ($alle as $m) $optionen .= '<option value="' . (int)$m['member_id'] . '">' . $h($m['last_name'] . ', ' . $m['first_name']) . '</option>';
$sel = (int)($_GET['id'] ?? 0);
?>
<div class="row row-cards">
  <div class="col-lg-4">
    <div class="card"><div class="card-header"><h3 class="card-title">Neue Familie</h3></div><div class="card-body">
      <form method="post">
        <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="neu">
        <div class="mb-2"><input name="name" class="form-control" placeholder="z. B. Familie Müller" required></div>
        <div class="mb-2"><label class="form-label">Zahlende Person</label><select name="zahler" class="form-select"><option value="">– später –</option><?= $optionen ?></select></div>
        <button class="btn btn-primary w-100">Anlegen</button>
      </form>
      <div class="form-hint mt-3">Die Grundbeiträge aller Familienmitglieder werden auf <strong><?= vv_euro($deckel) ?></strong> gedeckelt
        (Gebühren für Lagerplätze/Spinde nicht). Bei Neuaufnahme gilt die Familien-Aufnahmegebühr einmal pro Familie.
        Eine Rechnung pro Familie geht an die zahlende Person.</div>
    </div></div>
  </div>
  <div class="col-lg-8">
    <?php foreach ($familien as $f):
        $mit = $mitglieder[(int)$f['id']] ?? [];
        $summe = 0;
        foreach ($mit as $m) { [$art] = vv_effektive_art($m, $jahr, $arten); if (!vv_befreit($m, $jahr)) $summe += (float)vv_regel($art, "$jahr-01-01")['beitrag']; }
    ?>
    <div class="card mb-3" id="f<?= (int)$f['id'] ?>">
      <div class="card-header">
        <h3 class="card-title"><?= $h($f['name']) ?></h3>
        <div class="card-actions"><span class="text-muted">Beiträge <?= $jahr ?>: <?= vv_euro($summe) ?><?= $summe > $deckel ? ' → <strong>' . vv_euro($deckel) . '</strong>' : '' ?></span></div>
      </div>
      <div class="card-body">
        <form method="post" class="row g-2 mb-3">
          <input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="speichern"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
          <div class="col-md-4"><input name="name" class="form-control" value="<?= $h($f['name']) ?>"></div>
          <div class="col-md-4"><select name="zahler" class="form-select"><option value="">– zahlende Person –</option>
            <?php foreach ($alle as $m): ?><option value="<?= (int)$m['member_id'] ?>" <?= (int)$f['zahler_member_id'] === (int)$m['member_id'] ? 'selected' : '' ?>><?= $h($m['last_name'] . ', ' . $m['first_name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-md-3"><input name="notiz" class="form-control" placeholder="Notiz" value="<?= $h($f['notiz']) ?>"></div>
          <div class="col-md-1"><button class="btn w-100">✓</button></div>
        </form>
        <table class="table table-sm"><tbody>
          <?php foreach ($mit as $m): [$art] = vv_effektive_art($m, $jahr, $arten); ?>
            <tr><td><a href="mitglieder.php?id=<?= (int)$m['member_id'] ?>"><?= $h($m['name']) ?></a> <?= (int)$f['zahler_member_id'] === (int)$m['member_id'] ? '<span class="badge bg-blue-lt">zahlt</span>' : '' ?></td>
              <td><?= $h($arten[$art]['name'] ?? $art) ?></td><td><?= vv_alter($m['geburtsdatum'] ?? null, date('Y-m-d')) ?> J.</td>
              <td class="text-end"><form method="post" class="d-inline"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="entfernen"><input type="hidden" name="member_id" value="<?= (int)$m['member_id'] ?>"><button class="btn btn-sm btn-ghost-danger">entfernen</button></form></td></tr>
          <?php endforeach; ?>
        </tbody></table>
        <div class="d-flex gap-2">
          <form method="post" class="d-flex gap-2 flex-grow-1"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="hinzu"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
            <select name="member_id" class="form-select"><?= $optionen ?></select><button class="btn">hinzufügen</button></form>
          <form method="post" onsubmit="return confirm('Familie auflösen?')"><input type="hidden" name="_csrf" value="<?= $csrf ?>"><input type="hidden" name="aktion" value="loeschen"><input type="hidden" name="id" value="<?= (int)$f['id'] ?>"><button class="btn btn-outline-danger">auflösen</button></form>
        </div>
      </div>
    </div>
    <?php endforeach; if (!$familien): ?><div class="card"><div class="card-body text-muted">Noch keine Familien angelegt.</div></div><?php endif; ?>
  </div>
</div>
<?php if ($sel): ?><script>document.getElementById('f<?= $sel ?>')?.scrollIntoView();</script><?php endif; ?>
<?php require_once __DIR__ . '/../../includes/footer.php';
