<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();
if ($_SERVER['REQUEST_METHOD'] === 'POST') controleerCsrf();
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/Kaderleden.php';

$melding = '';
$fout = '';
$editie = $pdo->query("SELECT editie_id, naam FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
$editieId = (int) ($editie['editie_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $editieId) {
    try {
        $actie = $_POST['actie'] ?? '';
        $kaderlidId = (int) ($_POST['kaderlid_id'] ?? 0);
        if ($actie === 'toewijzen') {
            $teamId = (int) ($_POST['basisteam_id'] ?? 0);
            $rol = $_POST['rol'] ?? 'LEIDER';
            if (!in_array($rol, ['LEIDER', 'COORDINATOR'], true)) throw new RuntimeException('Kies een geldige rol.');
            $check = $pdo->prepare('SELECT 1 FROM basisteam WHERE basisteam_id = ? AND editie_id = ?');
            $check->execute([$teamId, $editieId]);
            if (!$check->fetchColumn()) throw new RuntimeException('Kies een team uit de huidige editie.');
            $stmt = $pdo->prepare("INSERT INTO kaderlid_toewijzing (editie_id, kaderlid_id, basisteam_id, rol)
                VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE basisteam_id = VALUES(basisteam_id), rol = VALUES(rol)");
            $stmt->execute([$editieId, $kaderlidId, $teamId, $rol]);
            $melding = 'Kaderlid aan het team gekoppeld.';
        } elseif ($actie === 'loskoppelen') {
            $stmt = $pdo->prepare('DELETE FROM kaderlid_toewijzing WHERE editie_id = ? AND kaderlid_id = ?');
            $stmt->execute([$editieId, $kaderlidId]);
            $melding = 'Koppeling verwijderd.';
        }
    } catch (Throwable $e) {
        $fout = $e instanceof RuntimeException ? $e->getMessage() : 'De koppeling kon niet worden opgeslagen.';
    }
}

$kaderleden = (new Kaderleden())->getKaderleden($pdo);
$teams = [];
$toewijzingen = [];
if ($editieId) {
    $stmt = $pdo->prepare('SELECT basisteam_id, naam FROM basisteam WHERE editie_id = ? ORDER BY naam');
    $stmt->execute([$editieId]);
    $teams = $stmt->fetchAll();
    $stmt = $pdo->prepare("SELECT kt.kaderlid_id, kt.basisteam_id, kt.rol, b.naam AS team_naam
        FROM kaderlid_toewijzing kt JOIN basisteam b ON b.basisteam_id = kt.basisteam_id
        WHERE kt.editie_id = ? ORDER BY b.naam");
    $stmt->execute([$editieId]);
    foreach ($stmt->fetchAll() as $r) $toewijzingen[(int) $r['kaderlid_id']] = $r;
}
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kaderleden</title><link rel="stylesheet" href="../Css/Stylesheet.css?v=12">
<style>
.kader-wrap{max-width:1100px;margin:32px auto;padding:0 20px}.kader-card{background:#fff;border:1px solid #e5e9e3;border-radius:12px;padding:20px;margin:18px 0}.kader-form{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.kader-form select,.kader-form button{padding:9px;border:1px solid #d5ddd3;border-radius:7px}.kader-form button{background:#183421;color:#fff;border:0;cursor:pointer}.kader-notice{padding:12px;background:#eef7e9;border-radius:8px}.kader-error{background:#fff0ef;color:#a52a25}
</style>
</head>
<body>
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main class="kader-wrap">
<h1>Kaderleden</h1>
<?php if ($melding): ?><p class="kader-notice"><?= h($melding) ?></p><?php endif; ?>
<?php if ($fout): ?><p class="kader-notice kader-error"><?= h($fout) ?></p><?php endif; ?>
<?php if ($editie): ?><p><?= h($editie['naam']) ?> · Koppel kaderleden optioneel aan een basisteam.</p><?php endif; ?>
<div class="kader-card"><div style="overflow-x:auto"><table><thead><tr><th>Naam</th><th>E-mail</th><th>Telefoon</th><th>Team</th><th>Toewijzing</th></tr></thead><tbody>
<?php foreach ($kaderleden as $k): $toewijzing = $toewijzingen[(int)$k['kaderlid_id']] ?? null; ?>
<tr><td><?= h($k['voornaam'].' '.$k['achternaam']) ?></td><td><?= h($k['email'] ?? '') ?></td><td><?= h($k['telefoon'] ?? '') ?></td>
<td><?= h($toewijzing['team_naam'] ?? 'Niet gekoppeld') ?></td><td>
<?php if ($teams): ?><form method="post" class="kader-form"><?php csrfVeld(); ?><input type="hidden" name="actie" value="toewijzen"><input type="hidden" name="kaderlid_id" value="<?= (int)$k['kaderlid_id'] ?>">
<select name="basisteam_id" aria-label="Team"><?php foreach ($teams as $team): ?><option value="<?= (int)$team['basisteam_id'] ?>" <?= (int)($toewijzing['basisteam_id'] ?? 0)===(int)$team['basisteam_id']?'selected':'' ?>><?= h($team['naam']) ?></option><?php endforeach; ?></select>
<select name="rol" aria-label="Rol"><option value="LEIDER" <?= ($toewijzing['rol'] ?? '')==='LEIDER'?'selected':'' ?>>Leider</option><option value="COORDINATOR" <?= ($toewijzing['rol'] ?? '')==='COORDINATOR'?'selected':'' ?>>Coördinator</option></select><button type="submit">Opslaan</button></form>
<?php if ($toewijzing): ?><form method="post" class="kader-form" style="margin-top:5px"><?php csrfVeld(); ?><input type="hidden" name="actie" value="loskoppelen"><input type="hidden" name="kaderlid_id" value="<?= (int)$k['kaderlid_id'] ?>"><button type="submit">Loskoppelen</button></form><?php endif; ?>
<?php else: ?>Maak eerst basisteams aan.<?php endif; ?></td></tr>
<?php endforeach; ?>
<?php if (!$kaderleden): ?><tr><td colspan="5">Geen kaderleden gevonden.</td></tr><?php endif; ?>
</tbody></table></div></div>
</main></body></html>
