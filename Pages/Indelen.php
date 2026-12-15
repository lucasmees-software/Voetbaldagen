<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();
}
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';

$melding = '';
$fout = '';
$editie = $pdo->query("SELECT editie_id, naam, begindatum FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
if (!$editie) {
    exit('Er is nog geen editie aangemaakt.');
}
$editieId = (int) $editie['editie_id'];
$editieDatum = $editie['begindatum'] ?: date('Y-m-d');

$aantalDeelnemersStmt = $pdo->prepare("SELECT COUNT(*) FROM inschrijving WHERE editie_id = ? AND status = 'INGESCHREVEN'");
$aantalDeelnemersStmt->execute([$editieId]);
$totaal = (int) $aantalDeelnemersStmt->fetchColumn();

function leeftijdOpDatum(?string $geboortedatum, string $peildatum): int
{
    if (!$geboortedatum) return 0;
    return (new DateTime($geboortedatum))->diff(new DateTime($peildatum))->y;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actie = $_POST['actie'] ?? '';

    if ($actie === 'indelen') {
        $maxPerTeam = max(2, min(40, (int) ($_POST['max_per_team'] ?? 12)));
        $maxKeepers = max(1, min(10, (int) ($_POST['max_keepers'] ?? 2)));
        $stmt = $pdo->prepare("SELECT i.inschrijving_id, i.keeper_voorkeur, d.roepnaam, d.voorvoegsel, d.achternaam, d.geboortedatum
            FROM inschrijving i JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
            WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN'");
        $stmt->execute([$editieId]);
        $rijen = $stmt->fetchAll();

        if (!$rijen) {
            $fout = 'Er zijn geen ingeschreven deelnemers om in te delen.';
        } else {
            $deelnemers = [];
            foreach ($rijen as $rij) {
                $rij['leeftijd'] = leeftijdOpDatum($rij['geboortedatum'], $editieDatum);
                $deelnemers[(int) $rij['inschrijving_id']] = $rij;
            }
            $groepen = array_map(static fn($deelnemer) => [$deelnemer], array_values($deelnemers));
            usort($groepen, static function ($a, $b) {
                return ($b[0]['leeftijd'] <=> $a[0]['leeftijd']) ?: ((int) $b[0]['keeper_voorkeur'] <=> (int) $a[0]['keeper_voorkeur']);
            });
            $aantalTeams = max(1, (int) ceil(count($deelnemers) / $maxPerTeam));
            $gemiddeldeLeeftijd = array_sum(array_column($deelnemers, 'leeftijd')) / max(1, count($deelnemers));
            $teamsVerdeling = array_fill(0, $aantalTeams, []);
            $teamKeepers = array_fill(0, $aantalTeams, 0);
            $teamLeeftijden = array_fill(0, $aantalTeams, 0);

            foreach ($groepen as $groep) {
                $groepKeepers = 0;
                $groepLeeftijd = 0;
                foreach ($groep as $lid) {
                    $groepKeepers += (int) $lid['keeper_voorkeur'];
                    $groepLeeftijd += (int) $lid['leeftijd'];
                }
                $besteTeam = null;
                $besteScore = PHP_FLOAT_MAX;
                foreach ($teamsVerdeling as $index => $leden) {
                    $nieuwAantal = count($leden) + count($groep);
                    if ($nieuwAantal > $maxPerTeam) continue;
                    $nieuwKeepers = $teamKeepers[$index] + $groepKeepers;
                    $nieuwGemiddelde = ($teamLeeftijden[$index] + $groepLeeftijd) / max(1, $nieuwAantal);
                    $score = ($nieuwAantal * 20) + ($nieuwKeepers * 18);
                    $score += abs($nieuwGemiddelde - $gemiddeldeLeeftijd) * 3;
                    $score += abs($nieuwAantal - (count($deelnemers) / $aantalTeams)) * 5;
                    if ($nieuwKeepers > $maxKeepers) $score += 1000 + (($nieuwKeepers - $maxKeepers) * 100);
                    if ($score < $besteScore) {
                        $besteScore = $score;
                        $besteTeam = $index;
                    }
                }
                if ($besteTeam === null) {
                    $fout = 'De deelnemers passen niet binnen het gekozen maximum. Verhoog het maximum.';
                    break;
                }
                foreach ($groep as $lid) $teamsVerdeling[$besteTeam][] = (int) $lid['inschrijving_id'];
                $teamKeepers[$besteTeam] += $groepKeepers;
                $teamLeeftijden[$besteTeam] += $groepLeeftijd;
            }

            if ($fout === '') {
                $extraData = (new BestandsOpslag())->lees();
                $wensen = $extraData[(string) $editieId]['deelnemers'] ?? [];
                $teamVan = [];
                foreach ($teamsVerdeling as $teamIndex => $ids) {
                    foreach ($ids as $id) $teamVan[(string) $id] = $teamIndex;
                }
                foreach ($wensen as $idTekst => $wens) {
                    $id = (int) $idTekst;
                    if (!isset($teamVan[(string) $id])) continue;
                    $doelen = array_values(array_filter([(int) ($wens['wens1'] ?? 0), (int) ($wens['wens2'] ?? 0)]));
                    $voldoet = false;
                    foreach ($doelen as $doelId) {
                        if (isset($teamVan[(string) $doelId]) && $teamVan[(string) $doelId] === $teamVan[(string) $id]) $voldoet = true;
                    }
                    if ($voldoet) continue;
                    foreach ($doelen as $doelId) {
                        if (!isset($teamVan[(string) $doelId])) continue;
                        $bronTeam = $teamVan[(string) $id];
                        $doelTeam = $teamVan[(string) $doelId];
                        if ($bronTeam === $doelTeam || count($teamsVerdeling[$doelTeam]) >= $maxPerTeam) continue;
                        $teamsVerdeling[$bronTeam] = array_values(array_filter($teamsVerdeling[$bronTeam], static fn($lidId) => (int) $lidId !== $id));
                        $teamsVerdeling[$doelTeam][] = $id;
                        $teamVan[(string) $id] = $doelTeam;
                        break;
                    }
                }
            }

            if ($fout === '') {
                $stmt = $pdo->prepare("SELECT basisteam_id, naam FROM basisteam WHERE editie_id = ? ORDER BY basisteam_id");
                $stmt->execute([$editieId]);
                $bestaand = $stmt->fetchAll();
                $namen = array_column($bestaand, 'naam');
                $nummer = count($bestaand);
                try {
                    $pdo->beginTransaction();
                    $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ?");
                    $stmt->execute([$editieId]);
                    $stmt = $pdo->prepare("DELETE FROM basisteam_deelnemer WHERE editie_id = ?");
                    $stmt->execute([$editieId]);

                    foreach ($teamsVerdeling as $index => $ids) {
                        if (isset($bestaand[$index])) {
                            $teamId = (int) $bestaand[$index]['basisteam_id'];
                            $teamNaam = $bestaand[$index]['naam'];
                            $stmt = $pdo->prepare("UPDATE basisteam SET doel_aantal_deelnemers = ? WHERE basisteam_id = ?");
                            $stmt->execute([$maxPerTeam, $teamId]);
                        } else {
                            do { $nummer++; $teamNaam = 'Team ' . $nummer; } while (in_array($teamNaam, $namen, true));
                            $namen[] = $teamNaam;
                            $stmt = $pdo->prepare("INSERT INTO basisteam (editie_id, naam, doel_aantal_deelnemers) VALUES (?, ?, ?)");
                            $stmt->execute([$editieId, $teamNaam, $maxPerTeam]);
                            $teamId = (int) $pdo->lastInsertId();
                        }
                        foreach ($ids as $inschrijvingId) {
                            $stmt = $pdo->prepare("INSERT INTO basisteam_deelnemer (editie_id, basisteam_id, inschrijving_id) VALUES (?, ?, ?)");
                            $stmt->execute([$editieId, $teamId, $inschrijvingId]);
                        }
                    }

                    for ($i = count($teamsVerdeling); $i < count($bestaand); $i++) {
                        $stmt = $pdo->prepare("DELETE FROM basisteam WHERE basisteam_id = ? AND basisteam_id NOT IN (SELECT basisteam_id FROM wedstrijdteam WHERE editie_id = ?)");
                        $stmt->execute([(int) $bestaand[$i]['basisteam_id'], $editieId]);
                    }
                    $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                        SELECT bd.editie_id, wt.editie_toernooi_id, bd.basisteam_id, bd.inschrijving_id, wt.wedstrijdteam_id
                        FROM basisteam_deelnemer bd JOIN wedstrijdteam wt ON wt.basisteam_id = bd.basisteam_id AND wt.editie_id = bd.editie_id
                        WHERE bd.editie_id = ?");
                    $stmt->execute([$editieId]);
                    $pdo->commit();
                    $melding = 'De indeling is opgeslagen: ' . $aantalTeams . ' teams. Leeftijd, keepers en teamwensen zijn zoveel mogelijk meegenomen.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $fout = 'Opslaan is niet gelukt. Controleer de database en probeer opnieuw.';
                }
            }
        }
    }

    if ($actie === 'verplaats') {
        $inschrijvingId = (int) ($_POST['inschrijving_id'] ?? 0);
        $nieuwTeamId = (int) ($_POST['basisteam_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT doel_aantal_deelnemers FROM basisteam WHERE basisteam_id = ? AND editie_id = ?");
        $stmt->execute([$nieuwTeamId, $editieId]);
        $doel = $stmt->fetchColumn();
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM basisteam_deelnemer WHERE editie_id = ? AND basisteam_id = ? AND inschrijving_id <> ?");
        $stmt->execute([$editieId, $nieuwTeamId, $inschrijvingId]);
        $bezet = (int) $stmt->fetchColumn();
        if (!$doel || $bezet >= (int) $doel) {
            $fout = 'Dit team zit al op het ingestelde maximum.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ? AND inschrijving_id = ?");
                $stmt->execute([$editieId, $inschrijvingId]);
                $stmt = $pdo->prepare("UPDATE basisteam_deelnemer SET basisteam_id = ? WHERE editie_id = ? AND inschrijving_id = ?");
                $stmt->execute([$nieuwTeamId, $editieId, $inschrijvingId]);
                $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                    SELECT editie_id, editie_toernooi_id, basisteam_id, ?, wedstrijdteam_id FROM wedstrijdteam WHERE editie_id = ? AND basisteam_id = ?");
                $stmt->execute([$inschrijvingId, $editieId, $nieuwTeamId]);
                $pdo->commit();
                $melding = 'Deelnemer naar het andere team verplaatst.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $fout = 'Verplaatsen is niet gelukt.';
            }
        }
    }
}

$deelnemersStmt = $pdo->prepare("SELECT i.inschrijving_id, d.roepnaam, d.voorvoegsel, d.achternaam
    FROM inschrijving i JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
    WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN' ORDER BY d.achternaam, d.roepnaam");
$deelnemersStmt->execute([$editieId]);
$deelnemersLijst = $deelnemersStmt->fetchAll();

$teamsStmt = $pdo->prepare("SELECT b.basisteam_id, b.naam, b.doel_aantal_deelnemers,
    COUNT(bd.inschrijving_id) AS aantal,
    SUM(CASE WHEN i.keeper_voorkeur = 1 THEN 1 ELSE 0 END) AS keepers
    FROM basisteam b LEFT JOIN basisteam_deelnemer bd ON bd.basisteam_id = b.basisteam_id AND bd.editie_id = b.editie_id
    LEFT JOIN inschrijving i ON i.inschrijving_id = bd.inschrijving_id
    WHERE b.editie_id = ? GROUP BY b.basisteam_id ORDER BY b.basisteam_id");
$teamsStmt->execute([$editieId]);
$teams = $teamsStmt->fetchAll();

$ledenStmt = $pdo->prepare("SELECT bd.basisteam_id, i.inschrijving_id, i.keeper_voorkeur,
    d.roepnaam, d.voorvoegsel, d.achternaam, d.geboortedatum
    FROM basisteam_deelnemer bd JOIN inschrijving i ON i.inschrijving_id = bd.inschrijving_id
    JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id WHERE bd.editie_id = ? ORDER BY d.geboortedatum DESC, d.achternaam");
$ledenStmt->execute([$editieId]);
$leden = [];
foreach ($ledenStmt->fetchAll() as $lid) $leden[(int) $lid['basisteam_id']][] = $lid;

$huidigMax = 12;
if ($teams) $huidigMax = max(2, (int) $teams[0]['doel_aantal_deelnemers']);
$huidigKeeperMax = 2;
?>
<!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Teamindeling | Jeugdvoetbaldagen</title>
<link rel="stylesheet" href="../Css/Stylesheet.css?v=11">

</head>
<body class="page-indelen">
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main class="indeling-pagina">
    <div class="indeling-kop"><div><span class="eyebrow">Organisatie / teams</span><h1>Teamindeling</h1><p><?= h($editie['naam'] ?? 'Huidige editie') ?> · <?= $totaal ?> ingeschreven deelnemers</p></div></div>
    <?php if ($melding): ?><div class="melding"><?= h($melding) ?></div><?php endif; ?>
    <?php if ($fout): ?><div class="melding fout"><?= h($fout) ?></div><?php endif; ?>

    <div class="indeling-grid">
        <section class="paneel">
            <h2>Automatisch indelen</h2>
            <p>De deelnemers blijven de hele week in hetzelfde team. Je kunt de verdeling daarna zelf aanpassen.</p>
            <form method="post" onsubmit="return confirm('De huidige teamindeling wordt vervangen. Weet je het zeker?');">
                <?php csrfVeld(); ?><input type="hidden" name="actie" value="indelen">
                <div class="veld"><label for="max_per_team">Maximum deelnemers per team</label><input id="max_per_team" name="max_per_team" type="number" min="2" max="40" value="<?= $huidigMax ?>" required></div>
                <div class="veld"><label for="max_keepers">Streefmaximum keepers per team</label><input id="max_keepers" name="max_keepers" type="number" min="1" max="10" value="<?= $huidigKeeperMax ?>" required></div>
                <button class="actie-knop" type="submit">Maak teamindeling</button>
            </form>
            <p class="uitleg">Het systeem verdeelt leeftijden en keepers zo gelijkmatig mogelijk en probeert opgeslagen teamwensen mee te nemen. Als een gewenst team vol zit, blijft de balans leidend.</p>
            <div class="statusrij"><span class="status-chip">Vaste teams voor de hele week</span><span class="status-chip">Handmatig aanpassen</span></div>
        </section>

        <section class="paneel">
            <h2>Huidige verdeling</h2>
            <p>Verplaats deelnemers via het keuzemenu bij hun naam.</p>
            <?php if (!$teams): ?><div class="team-leeg">Er is nog geen teamindeling gemaakt.</div><?php else: ?>
                <div class="teams-grid">
                    <?php foreach ($teams as $team): $teamLeden = $leden[(int) $team['basisteam_id']] ?? []; ?>
                    <article class="team-kaart">
                        <div class="team-kop"><h3><?= h($team['naam']) ?></h3><small><?= (int) $team['aantal'] ?> / <?= (int) $team['doel_aantal_deelnemers'] ?></small></div>
                        <div class="team-inhoud">
                            <?php if (!$teamLeden): ?><div class="team-leeg">Nog geen deelnemers</div><?php endif; ?>
                            <?php foreach ($teamLeden as $lid): ?>
                            <div class="lid-regel">
                                <div class="lid-naam"><?= h(trim($lid['roepnaam'] . ' ' . ($lid['voorvoegsel'] ?? '') . ' ' . $lid['achternaam'])) ?><small><?= $lid['geboortedatum'] ? leeftijdOpDatum($lid['geboortedatum'], $editieDatum) . ' jaar' : 'Leeftijd onbekend' ?></small></div>
                                <?php if ((int) $lid['keeper_voorkeur'] === 1): ?><span class="keeper-label">Keeper</span><?php endif; ?>
                                <form class="verplaats-form" method="post">
                                    <?php csrfVeld(); ?><input type="hidden" name="actie" value="verplaats"><input type="hidden" name="inschrijving_id" value="<?= (int) $lid['inschrijving_id'] ?>">
                                    <select name="basisteam_id" aria-label="Verplaats naar team">
                                        <?php foreach ($teams as $keuze): if ((int) $keuze['basisteam_id'] === (int) $team['basisteam_id']) continue; ?>
                                        <option value="<?= (int) $keuze['basisteam_id'] ?>"><?= h($keuze['naam']) ?></option>
                                        <?php endforeach; ?>
                                    </select><button type="submit" title="Verplaatsen">→</button>
                                </form>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

</main>
</body>
</html>
