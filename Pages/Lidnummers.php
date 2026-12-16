<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistBeheerToegang();
if ($_SERVER['REQUEST_METHOD'] === 'POST') controleerCsrf();
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';
$opslag = new BestandsOpslag();
$data = $opslag->lees();
$aliases = $data['lidnummers'] ?? [];
$controles = $data['lidnummer_controles'] ?? [];
$melding = '';
$fout = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actie = $_POST['actie'] ?? '';
    $controleId = (string) ($_POST['controle_id'] ?? '');
    if (isset($controles[$controleId]) && $actie === 'koppelen') {
        $deelnemerId = (int) ($_POST['deelnemer_id'] ?? 0);
        $check = $pdo->prepare('SELECT deelnemer_id FROM deelnemer WHERE deelnemer_id = ?');
        $check->execute([$deelnemerId]);
        if (!$check->fetchColumn()) {
            $fout = 'Kies een bestaande deelnemer.';
        } else {
            $aliases[$controles[$controleId]['lidnummer']] = $deelnemerId;
            unset($controles[$controleId]);
            $data['lidnummers'] = $aliases;
            $data['lidnummer_controles'] = $controles;
            $opslag->schrijf($data);
            $melding = 'Lidnummer gekoppeld.';
        }
    } elseif (isset($controles[$controleId]) && $actie === 'negeren') {
        unset($controles[$controleId]);
        $data['lidnummer_controles'] = $controles;
        $opslag->schrijf($data);
        $melding = 'Controlepunt verwijderd.';
    }
}
$deelnemers = $pdo->query("SELECT deelnemer_id, roepnaam, voorvoegsel, achternaam, geboortedatum FROM deelnemer ORDER BY achternaam, roepnaam")->fetchAll();
$namen = [];
foreach ($deelnemers as $d) $namen[(string)$d['deelnemer_id']] = trim($d['roepnaam'].' '.($d['voorvoegsel']??'').' '.$d['achternaam']);
$perDeelnemer = [];
foreach ($aliases as $nummer => $id) $perDeelnemer[(string)$id][] = (string)$nummer;
?>
<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Lidnummers controleren</title><link rel="stylesheet" href="../Css/Stylesheet.css?v=12"><style>
.lid-wrap{max-width:1100px;margin:34px auto;padding:0 20px}.lid-card{background:#fff;border:1px solid #e4e9e3;border-radius:12px;padding:20px;margin:18px 0}.lid-card form{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.lid-card select,.lid-card button{padding:9px;border:1px solid #d5ddd3;border-radius:7px}.lid-card button{background:#183421;color:#fff;cursor:pointer}.lid-notice{padding:12px;background:#eef7e9;border-radius:8px}.lid-error{background:#fff0ef;color:#a52a25}.lid-muted{font-size:13px;color:#667267}
</style></head><body><?php include __DIR__ . '/../Includes/Navigatie.php'; ?><main class="lid-wrap"><h1>Historische lidnummers</h1><p class="lid-muted">Meerdere oude en nieuwe lidnummers kunnen aan dezelfde deelnemer worden gekoppeld. De koppelingen worden buiten MySQL bewaard.</p>
<?php if($melding): ?><p class="lid-notice"><?= h($melding) ?></p><?php endif; ?><?php if($fout): ?><p class="lid-notice lid-error"><?= h($fout) ?></p><?php endif; ?>
<section class="lid-card"><h2>Controle nodig</h2><?php if(!$controles): ?><p>Er staan geen openstaande lidnummerconflicten.</p><?php else: ?>
<?php foreach($controles as $id=>$c): ?><div style="padding:14px 0;border-bottom:1px solid #edf0ec"><strong>Lidnummer <?= h($c['lidnummer']) ?></strong><p><?= h(trim($c['roepnaam'].' '.$c['voorvoegsel'].' '.$c['achternaam'])) ?> · <?= h($c['geboortedatum']) ?></p><p class="lid-muted">Dit nummer staat al gekoppeld aan <?= h($namen[(string)$c['gekoppeld_deelnemer_id']] ?? ('deelnemer #'.$c['gekoppeld_deelnemer_id'])) ?>.</p>
<form method="post"><?php csrfVeld(); ?><input type="hidden" name="controle_id" value="<?= h($id) ?>"><input type="hidden" name="actie" value="koppelen"><select name="deelnemer_id" required><option value="">Kies de juiste deelnemer</option><?php foreach($deelnemers as $d): ?><option value="<?= (int)$d['deelnemer_id'] ?>"><?= h($namen[(string)$d['deelnemer_id']].' · '.$d['geboortedatum']) ?></option><?php endforeach; ?></select><button type="submit">Lidnummer koppelen</button></form>
<form method="post" style="margin-top:7px"><?php csrfVeld(); ?><input type="hidden" name="controle_id" value="<?= h($id) ?>"><input type="hidden" name="actie" value="negeren"><button type="submit">Negeren</button></form></div><?php endforeach; ?><?php endif; ?></section>
<section class="lid-card"><h2>Gekoppelde lidnummers</h2><table><thead><tr><th>Deelnemer</th><th>Historische nummers</th></tr></thead><tbody><?php foreach($perDeelnemer as $id=>$nummers): ?><tr><td><?= h($namen[$id] ?? ('Deelnemer #'.$id)) ?></td><td><?= h(implode(', ', $nummers)) ?></td></tr><?php endforeach; ?><?php if(!$perDeelnemer): ?><tr><td colspan="2">Nog geen historische lidnummers opgeslagen.</td></tr><?php endif; ?></tbody></table></section>
</main></body></html>
