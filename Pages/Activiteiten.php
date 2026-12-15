<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();
if ($_SERVER['REQUEST_METHOD'] === 'POST') controleerCsrf();
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';

$editie = $pdo->query("SELECT editie_id, naam FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
if (!$editie) exit('Er is nog geen editie aangemaakt.');
$editieId = (int) $editie['editie_id'];
$opslag = new BestandsOpslag();
$alleData = $opslag->lees();
$key = (string) $editieId;
$editieData = $alleData[$key] ?? ['max_aftrek' => 3, 'deelnemers' => []];
$melding = '';
$fout = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['actie'] ?? '') === 'bewaar') {
    $maxAftrek = max(0, min(3, (int) ($_POST['max_aftrek'] ?? 3)));
    $deelnemersData = [];
    $ids = $_POST['inschrijving_id'] ?? [];
    foreach ($ids as $rawId) {
        $id = (int) $rawId;
        if ($id < 1) continue;
        $aftrek = max(0, min($maxAftrek, (int) ($_POST['aftrek'][$id] ?? 0)));
        $spelregels = max(0, min(100, (int) ($_POST['spelregels'][$id] ?? 0)));
        $quiz = max(0, min(100, (int) ($_POST['quiz'][$id] ?? 0)));
        $snelheid = max(0, min(300, (float) str_replace(',', '.', (string) ($_POST['snelheid'][$id] ?? 0))));
        $penalty = max(0, min(12, (int) ($_POST['penalty'][$id] ?? 0)));
        $wens1 = (int) ($_POST['wens1'][$id] ?? 0);
        $wens2 = (int) ($_POST['wens2'][$id] ?? 0);
        if ($wens1 === $id) $wens1 = 0;
        if ($wens2 === $id || $wens2 === $wens1) $wens2 = 0;
        $deelnemersData[(string) $id] = [
            'aftrek' => $aftrek,
            'spelregels' => $spelregels,
            'quiz' => $quiz,
            'snelheid' => $snelheid,
            'speed_points' => (int) round(($snelheid / 10) * 0.8, 0, PHP_ROUND_HALF_UP),
            'penalty' => $penalty,
            'wens1' => $wens1,
            'wens2' => $wens2,
            'geen_koningvoetbal' => isset($_POST['geen_koningvoetbal'][$id]),
        ];
    }
    $alleData[$key] = ['max_aftrek' => $maxAftrek, 'deelnemers' => $deelnemersData];
    try {
        $opslag->schrijf($alleData);
        $editieData = $alleData[$key];
        $melding = 'Gegevens opgeslagen.';
    } catch (Throwable $e) {
        $fout = 'Opslaan is niet gelukt. Controleer of de map data schrijfbaar is.';
    }
}

$stmt = $pdo->prepare("SELECT i.inschrijving_id, d.roepnaam, d.voorvoegsel, d.achternaam, b.basisteam_id, b.naam AS team_naam
    FROM inschrijving i JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
    LEFT JOIN basisteam_deelnemer bd ON bd.inschrijving_id = i.inschrijving_id AND bd.editie_id = i.editie_id
    LEFT JOIN basisteam b ON b.basisteam_id = bd.basisteam_id
    WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN'
    ORDER BY d.achternaam, d.roepnaam");
$stmt->execute([$editieId]);
$deelnemers = $stmt->fetchAll();
?>
<!doctype html>
<html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Activiteiten en gedrag</title><link rel="stylesheet" href="../Css/Stylesheet.css?v=12">
<style>
.act-wrap{max-width:1450px;margin:32px auto;padding:0 18px}.act-card{background:#fff;border:1px solid #e4e9e3;border-radius:12px;padding:20px;margin:18px 0}.act-table{width:100%;border-collapse:collapse;min-width:1120px}.act-table th,.act-table td{padding:9px;border-bottom:1px solid #e8ede7;text-align:left;font-size:13px}.act-table input,.act-table select{width:74px;padding:7px;border:1px solid #d5ddd3;border-radius:6px}.act-table select{width:110px}.act-scroll{overflow:auto}.act-help{color:#667267;font-size:13px}.act-save{background:#183421;color:#fff;border:0;border-radius:8px;padding:12px 18px;font-weight:700;cursor:pointer}.act-msg{padding:12px;border-radius:8px;background:#eef7e9}.act-error{background:#fff0ef;color:#a52a25}.act-check{width:auto!important}
</style></head><body>
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main class="act-wrap"><h1>Activiteiten, teamwensen en gedrag</h1><p><?= h($editie['naam']) ?> · <?= count($deelnemers) ?> deelnemers</p>
<?php if ($melding): ?><p class="act-msg"><?= h($melding) ?></p><?php endif; ?><?php if ($fout): ?><p class="act-msg act-error"><?= h($fout) ?></p><?php endif; ?>
<div class="act-card"><p class="act-help">Vul per deelnemer de behaalde scores in. Spelregelloop en quiz tellen het aantal goede antwoorden. Speedcheck wordt automatisch berekend met (snelheid / 10) × 0,8 en afgerond op een heel punt. Penaltybokaal telt maximaal 12 raak geschoten penalty's. De gedragspuntaftrek en Koning Voetbal-uitsluiting worden apart geregistreerd; er is nog geen totaalprijzenlijst of totaalscore over alle onderdelen ingesteld.</p>
<form method="post"><?php csrfVeld(); ?><input type="hidden" name="actie" value="bewaar"><label for="max_aftrek"><strong>Maximale gedragspuntaftrek per vast moment</strong></label> <input id="max_aftrek" name="max_aftrek" type="number" min="0" max="3" value="<?= (int)($editieData['max_aftrek'] ?? 3) ?>" style="width:75px;padding:8px">
<div class="act-scroll"><table class="act-table"><thead><tr><th>Deelnemer</th><th>Team</th><th>Teamwens 1</th><th>Teamwens 2</th><th>Aftrek</th><th>Spelregels goed</th><th>Quiz goed</th><th>Speed km/u</th><th>Speed punten</th><th>Penalty raak</th><th>Geen Koning Voetbal</th></tr></thead><tbody>
<?php foreach ($deelnemers as $d): $id=(int)$d['inschrijving_id']; $v=$editieData['deelnemers'][(string)$id] ?? []; $naam=trim($d['roepnaam'].' '.($d['voorvoegsel']??'').' '.$d['achternaam']); ?>
<tr><td><strong><?= h($naam) ?></strong><input type="hidden" name="inschrijving_id[]" value="<?= $id ?>"></td><td><?= h($d['team_naam'] ?? 'Nog niet ingedeeld') ?></td>
<?php foreach (['wens1','wens2'] as $w): ?><td><select name="<?= $w ?>[<?= $id ?>]"><option value="0">Geen wens</option><?php foreach ($deelnemers as $opt): $oid=(int)$opt['inschrijving_id']; if($oid===$id) continue; $on=trim($opt['roepnaam'].' '.($opt['voorvoegsel']??'').' '.$opt['achternaam']); ?><option value="<?= $oid ?>" <?= (int)($v[$w]??0)===$oid?'selected':'' ?>><?= h($on) ?></option><?php endforeach; ?></select></td><?php endforeach; ?>
<td><input type="number" name="aftrek[<?= $id ?>]" min="0" max="<?= (int)($editieData['max_aftrek'] ?? 3) ?>" value="<?= (int)($v['aftrek']??0) ?>"></td><td><input type="number" name="spelregels[<?= $id ?>]" min="0" max="100" value="<?= (int)($v['spelregels']??0) ?>"></td><td><input type="number" name="quiz[<?= $id ?>]" min="0" max="100" value="<?= (int)($v['quiz']??0) ?>"></td><td><input type="number" name="snelheid[<?= $id ?>]" min="0" max="300" step="0.1" value="<?= h($v['snelheid']??0) ?>"></td><td><?= (int)round((((float)($v['snelheid']??0))/10)*0.8,0,PHP_ROUND_HALF_UP) ?></td><td><input type="number" name="penalty[<?= $id ?>]" min="0" max="12" value="<?= (int)($v['penalty']??0) ?>"></td><td><input class="act-check" type="checkbox" name="geen_koningvoetbal[<?= $id ?>]" value="1" <?= !empty($v['geen_koningvoetbal'])?'checked':'' ?>></td></tr>
<?php endforeach; ?><?php if (!$deelnemers): ?><tr><td colspan="11">Geen ingeschreven deelnemers gevonden.</td></tr><?php endif; ?></tbody></table></div><p><button class="act-save" type="submit">Alle gegevens opslaan</button></p></form></div>
</main></body></html>
