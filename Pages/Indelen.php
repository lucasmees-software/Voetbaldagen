<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistRol(['KADERLID', 'BEHEERDER']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') controleerCsrf();

require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';

$melding = '';
$fout = '';

$editie = $pdo->query("SELECT editie_id, naam, begindatum FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
if (!$editie) exit('Er is nog geen editie aangemaakt.');

$editieId = (int) $editie['editie_id'];
$editieDatum = $editie['begindatum'] ?: date('Y-m-d');

function indelingLeeftijdOpDatum(?string $geboortedatum, string $peildatum): ?int
{
    if (!$geboortedatum) return null;
    try {
        return (new DateTimeImmutable($geboortedatum))->diff(new DateTimeImmutable($peildatum))->y;
    } catch (Throwable $e) {
        return null;
    }
}

$opslag = new BestandsOpslag();
$organisatieData = $opslag->lees();
$editieData = $organisatieData[(string) $editieId] ?? [];
$wensenData = $editieData['deelnemers'] ?? [];
if (!is_array($wensenData)) $wensenData = [];

$aantalDeelnemersStmt = $pdo->prepare("SELECT COUNT(*) FROM inschrijving WHERE editie_id = ? AND status = 'INGESCHREVEN'");
$aantalDeelnemersStmt->execute([$editieId]);
$totaal = (int) $aantalDeelnemersStmt->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actie = tekstVeld($_POST, 'actie');

    if ($actie === 'indelen') {
        $maxPerTeam = max(2, min(40, (int) ($_POST['max_per_team'] ?? 12)));
        $maxKeepers = max(1, min(10, (int) ($_POST['max_keepers'] ?? 2)));

        try {
            $stmt = $pdo->prepare("SELECT i.inschrijving_id, i.keeper_voorkeur, d.roepnaam, d.voorvoegsel, d.achternaam, d.geboortedatum
                FROM inschrijving i
                JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
                WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN'
                ORDER BY i.inschrijving_id");
            $stmt->execute([$editieId]);
            $rijen = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (!$rijen) {
                $fout = 'Er zijn geen ingeschreven deelnemers om in te delen.';
            } else {
                // Deelnemers voorbereiden en gemiddelde leeftijd bepalen.
                $deelnemers = [];
                $leeftijden = [];
                $totaalKeepers = 0;

                foreach ($rijen as $rij) {
                    $id = (int) $rij['inschrijving_id'];
                    $rij['inschrijving_id'] = $id;
                    $rij['keeper_voorkeur'] = (int) $rij['keeper_voorkeur'] === 1 ? 1 : 0;
                    $rij['leeftijd'] = indelingLeeftijdOpDatum($rij['geboortedatum'] ?? null, $editieDatum);

                    if ($rij['leeftijd'] !== null) {
                        $leeftijden[] = $rij['leeftijd'];
                    }

                    $totaalKeepers += $rij['keeper_voorkeur'];
                    $deelnemers[$id] = $rij;
                }

                $gemiddeldeLeeftijd = $leeftijden
                    ? array_sum($leeftijden) / count($leeftijden)
                    : 0.0;

                foreach ($deelnemers as &$lid) {
                    $lid['leeftijd_balans'] = $lid['leeftijd'] === null
                        ? $gemiddeldeLeeftijd
                        : (float) $lid['leeftijd'];
                }
                unset($lid);

                /*
                 * Koppel deelnemers met teamwensen aan elkaar.
                 * Iedere deelnemer hoeft maar bij één van de twee gekozen vrienden te zitten.
                 * Een vriendengroep wordt nooit groter dan het ingestelde teammaximum.
                 */
                $ouder = [];
                $groepGrootte = [];

                foreach (array_keys($deelnemers) as $id) {
                    $ouder[$id] = $id;
                    $groepGrootte[$id] = 1;
                }

                $wortel = function (int $id) use (&$ouder, &$wortel): int {
                    if ($ouder[$id] !== $id) {
                        $ouder[$id] = $wortel($ouder[$id]);
                    }
                    return $ouder[$id];
                };

                $koppelingen = [];
                $wensenPerDeelnemer = [];

                foreach ($deelnemers as $id => $lid) {
                    $wens = $wensenData[(string) $id] ?? [];
                    if (!is_array($wens)) continue;

                    $doelen = [];

                    foreach (['wens1' => 1, 'wens2' => 2] as $veld => $volgorde) {
                        $doelId = (int) ($wens[$veld] ?? 0);

                        if ($doelId > 0 && $doelId !== (int) $id && isset($deelnemers[$doelId])) {
                            $doelen[] = $doelId;

                            $koppelingen[] = [
                                'van' => (int) $id,
                                'naar' => $doelId,
                                'volgorde' => $volgorde
                            ];
                        }
                    }

                    $wensenPerDeelnemer[(int) $id] = array_values(array_unique($doelen));
                }

                usort(
                    $koppelingen,
                    static fn($a, $b) =>
                        ($a['volgorde'] <=> $b['volgorde'])
                        ?: ($a['van'] <=> $b['van'])
                );

                foreach ($koppelingen as $koppeling) {
                    $a = $wortel($koppeling['van']);
                    $b = $wortel($koppeling['naar']);

                    if ($a === $b || $groepGrootte[$a] + $groepGrootte[$b] > $maxPerTeam) {
                        continue;
                    }

                    if ($groepGrootte[$a] < $groepGrootte[$b]) {
                        [$a, $b] = [$b, $a];
                    }

                    $ouder[$b] = $a;
                    $groepGrootte[$a] += $groepGrootte[$b];
                }

                $groepenPerWortel = [];

                foreach ($deelnemers as $id => $lid) {
                    $groepenPerWortel[$wortel((int) $id)][] = $lid;
                }

                $groepen = array_values($groepenPerWortel);

                // Grote vriendengroepen en leeftijdsextremen eerst verdelen.
                usort($groepen, static function ($a, $b) use ($gemiddeldeLeeftijd) {
                    $verschilAantal = count($b) <=> count($a);
                    if ($verschilAantal !== 0) return $verschilAantal;

                    $keepersA = array_sum(array_column($a, 'keeper_voorkeur'));
                    $keepersB = array_sum(array_column($b, 'keeper_voorkeur'));

                    if ($keepersA !== $keepersB) {
                        return $keepersB <=> $keepersA;
                    }

                    $leeftijdA = array_sum(array_column($a, 'leeftijd_balans')) / max(1, count($a));
                    $leeftijdB = array_sum(array_column($b, 'leeftijd_balans')) / max(1, count($b));

                    return abs($leeftijdB - $gemiddeldeLeeftijd)
                        <=> abs($leeftijdA - $gemiddeldeLeeftijd);
                });

                $aantalTeams = max(1, (int) ceil(count($deelnemers) / $maxPerTeam));
                $doelAantal = count($deelnemers) / $aantalTeams;
                $doelKeepers = $totaalKeepers / $aantalTeams;

                $verdeling = array_fill(0, $aantalTeams, []);
                $teamKeepers = array_fill(0, $aantalTeams, 0);
                $teamLeeftijden = array_fill(0, $aantalTeams, 0.0);

                // Kies steeds het team waarbij de totale balans het minst verslechtert.
                $plaatsGroep = function (array $groep) use (
                    &$verdeling,
                    &$teamKeepers,
                    &$teamLeeftijden,
                    $maxPerTeam,
                    $doelAantal,
                    $doelKeepers,
                    $gemiddeldeLeeftijd,
                    $maxKeepers
                ): bool {
                    $aantal = count($groep);
                    $keepers = (int) array_sum(array_column($groep, 'keeper_voorkeur'));
                    $leeftijdSom = (float) array_sum(array_column($groep, 'leeftijd_balans'));

                    $besteTeam = null;
                    $besteScore = PHP_FLOAT_MAX;

                    foreach ($verdeling as $index => $leden) {
                        $huidigAantal = count($leden);
                        $nieuwAantal = $huidigAantal + $aantal;

                        if ($nieuwAantal > $maxPerTeam) continue;

                        $huidigKeepers = $teamKeepers[$index];
                        $nieuwKeepers = $huidigKeepers + $keepers;

                        $huidigGemiddelde = $huidigAantal > 0
                            ? $teamLeeftijden[$index] / $huidigAantal
                            : $gemiddeldeLeeftijd;

                        $nieuwGemiddelde = (
                            $teamLeeftijden[$index] + $leeftijdSom
                        ) / max(1, $nieuwAantal);

                        $aantalScore = (
                            ($nieuwAantal - $doelAantal) ** 2
                            - ($huidigAantal - $doelAantal) ** 2
                        ) * 10;

                        $keeperScore = (
                            ($nieuwKeepers - $doelKeepers) ** 2
                            - ($huidigKeepers - $doelKeepers) ** 2
                        ) * 9;

                        $leeftijdScore = (
                            ($nieuwGemiddelde - $gemiddeldeLeeftijd) ** 2
                            - ($huidigGemiddelde - $gemiddeldeLeeftijd) ** 2
                        ) * 3;

                        $overschrijding = max(0, $nieuwKeepers - $maxKeepers);

                        $score = $aantalScore
                            + $keeperScore
                            + $leeftijdScore
                            + ($overschrijding ** 2) * 120
                            + ($index * 0.00001);

                        if ($score < $besteScore) {
                            $besteScore = $score;
                            $besteTeam = $index;
                        }
                    }

                    if ($besteTeam === null) return false;

                    foreach ($groep as $lid) {
                        $verdeling[$besteTeam][] = (int) $lid['inschrijving_id'];
                    }

                    $teamKeepers[$besteTeam] += $keepers;
                    $teamLeeftijden[$besteTeam] += $leeftijdSom;

                    return true;
                };

                $indelingsFout = false;

                foreach ($groepen as $groep) {
                    if ($plaatsGroep($groep)) continue;

                    // Als een grote groep niet meer past, worden de leden afzonderlijk verdeeld.
                    usort(
                        $groep,
                        static fn($a, $b) =>
                            ((int) $b['keeper_voorkeur'] <=> (int) $a['keeper_voorkeur'])
                            ?: (($b['leeftijd_balans'] ?? 0) <=> ($a['leeftijd_balans'] ?? 0))
                    );

                    foreach ($groep as $lid) {
                        if (!$plaatsGroep([$lid])) {
                            $indelingsFout = true;
                            break 2;
                        }
                    }
                }

                if ($indelingsFout) {
                    $fout = 'De deelnemers konden niet binnen het gekozen maximum worden verdeeld. Verhoog het maximum en probeer opnieuw.';
                } else {
                    // Controleer achteraf hoeveel deelnemers bij minstens één gewenste vriend zitten.
                    $teamVan = [];

                    foreach ($verdeling as $teamIndex => $ids) {
                        foreach ($ids as $id) {
                            $teamVan[(int) $id] = $teamIndex;
                        }
                    }

                    $wensenTotaal = 0;
                    $wensenGehaald = 0;

                    foreach ($wensenPerDeelnemer as $id => $doelen) {
                        if (!$doelen) continue;

                        $wensenTotaal++;

                        foreach ($doelen as $doelId) {
                            if (
                                isset($teamVan[$id], $teamVan[$doelId])
                                && $teamVan[$id] === $teamVan[$doelId]
                            ) {
                                $wensenGehaald++;
                                break;
                            }
                        }
                    }

                    $bestaandeStmt = $pdo->prepare(
                        'SELECT basisteam_id, naam
                         FROM basisteam
                         WHERE editie_id = ?
                         ORDER BY basisteam_id'
                    );
                    $bestaandeStmt->execute([$editieId]);
                    $bestaandeTeams = $bestaandeStmt->fetchAll(PDO::FETCH_ASSOC);

                    $namen = array_column($bestaandeTeams, 'naam');
                    $nummer = count($bestaandeTeams);

                    try {
                        $pdo->beginTransaction();

                        $stmt = $pdo->prepare(
                            'DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ?'
                        );
                        $stmt->execute([$editieId]);

                        $stmt = $pdo->prepare(
                            'DELETE FROM basisteam_deelnemer WHERE editie_id = ?'
                        );
                        $stmt->execute([$editieId]);

                        foreach ($verdeling as $index => $ids) {
                            if (isset($bestaandeTeams[$index])) {
                                $teamId = (int) $bestaandeTeams[$index]['basisteam_id'];

                                $stmt = $pdo->prepare(
                                    'UPDATE basisteam
                                     SET doel_aantal_deelnemers = ?
                                     WHERE basisteam_id = ? AND editie_id = ?'
                                );
                                $stmt->execute([$maxPerTeam, $teamId, $editieId]);
                            } else {
                                do {
                                    $nummer++;
                                    $teamNaam = 'Team ' . $nummer;
                                } while (in_array($teamNaam, $namen, true));

                                $namen[] = $teamNaam;

                                $stmt = $pdo->prepare(
                                    'INSERT INTO basisteam (editie_id, naam, doel_aantal_deelnemers)
                                     VALUES (?, ?, ?)'
                                );
                                $stmt->execute([$editieId, $teamNaam, $maxPerTeam]);
                                $teamId = (int) $pdo->lastInsertId();
                            }

                            $stmt = $pdo->prepare(
                                'INSERT INTO basisteam_deelnemer
                                    (editie_id, basisteam_id, inschrijving_id)
                                 VALUES (?, ?, ?)'
                            );

                            foreach ($ids as $inschrijvingId) {
                                $stmt->execute([$editieId, $teamId, (int) $inschrijvingId]);
                            }
                        }

                        // Verwijder extra lege teams alleen als ze niet aan een toernooi of kaderlid hangen.
                        for ($i = count($verdeling); $i < count($bestaandeTeams); $i++) {
                            $stmt = $pdo->prepare(
                                'DELETE FROM basisteam
                                 WHERE basisteam_id = ? AND editie_id = ?
                                   AND NOT EXISTS (
                                       SELECT 1 FROM wedstrijdteam wt
                                       WHERE wt.basisteam_id = basisteam.basisteam_id
                                         AND wt.editie_id = basisteam.editie_id
                                   )
                                   AND NOT EXISTS (
                                       SELECT 1 FROM kaderlid_toewijzing kt
                                       WHERE kt.basisteam_id = basisteam.basisteam_id
                                         AND kt.editie_id = basisteam.editie_id
                                   )'
                            );

                            $stmt->execute([
                                (int) $bestaandeTeams[$i]['basisteam_id'],
                                $editieId
                            ]);
                        }

                        // Werk ook de deelnemerskoppelingen van bestaande wedstrijdteams bij.
                        $stmt = $pdo->prepare(
                            'INSERT INTO wedstrijdteam_deelnemer
                                (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                             SELECT bd.editie_id,
                                    wt.editie_toernooi_id,
                                    bd.basisteam_id,
                                    bd.inschrijving_id,
                                    wt.wedstrijdteam_id
                             FROM basisteam_deelnemer bd
                             JOIN wedstrijdteam wt
                               ON wt.basisteam_id = bd.basisteam_id
                              AND wt.editie_id = bd.editie_id
                             WHERE bd.editie_id = ?'
                        );
                        $stmt->execute([$editieId]);

                        $pdo->commit();

                        $melding = 'De indeling is opgeslagen: '
                            . $aantalTeams
                            . ' teams. Leeftijd en keepers zijn zo gelijkmatig mogelijk verdeeld. Teamwensen: '
                            . $wensenGehaald
                            . ' van '
                            . $wensenTotaal
                            . ' deelnemers zitten bij minstens één gewenste vriend.';

                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) $pdo->rollBack();

                        error_log('Automatische teamindeling opslaan: ' . $e->getMessage());

                        $fout = 'Opslaan is niet gelukt. De vorige indeling is behouden. Controleer het PHP-foutlogboek.';
                    }
                }
            }

        } catch (Throwable $e) {
            error_log('Automatische teamindeling: ' . $e->getMessage());
            $fout = 'De deelnemers konden niet worden ingedeeld. Controleer de database en probeer opnieuw.';
        }

    } elseif ($actie === 'verplaats') {
        $inschrijvingId = (int) ($_POST['inschrijving_id'] ?? 0);
        $nieuwTeamId = (int) ($_POST['basisteam_id'] ?? 0);

        try {
            $checkInschrijving = $pdo->prepare(
                "SELECT 1
                 FROM inschrijving
                 WHERE inschrijving_id = ?
                   AND editie_id = ?
                   AND status = 'INGESCHREVEN'"
            );
            $checkInschrijving->execute([$inschrijvingId, $editieId]);

            $checkTeam = $pdo->prepare(
                'SELECT doel_aantal_deelnemers
                 FROM basisteam
                 WHERE basisteam_id = ? AND editie_id = ?'
            );
            $checkTeam->execute([$nieuwTeamId, $editieId]);
            $doel = $checkTeam->fetchColumn();

            if (!$checkInschrijving->fetchColumn() || $doel === false) {
                $fout = 'Kies een geldige deelnemer en een team uit de huidige editie.';
            } else {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*)
                     FROM basisteam_deelnemer
                     WHERE editie_id = ?
                       AND basisteam_id = ?
                       AND inschrijving_id <> ?'
                );
                $stmt->execute([$editieId, $nieuwTeamId, $inschrijvingId]);
                $bezet = (int) $stmt->fetchColumn();

                $stmt = $pdo->prepare(
                    'SELECT basisteam_id
                     FROM basisteam_deelnemer
                     WHERE editie_id = ? AND inschrijving_id = ?
                     LIMIT 1'
                );
                $stmt->execute([$editieId, $inschrijvingId]);
                $huidigTeamId = $stmt->fetchColumn();

                if ((int) $huidigTeamId === $nieuwTeamId) {
                    $melding = 'Deze deelnemer zit al in dit team.';
                } elseif ($bezet >= (int) $doel) {
                    $fout = 'Dit team zit al op het ingestelde maximum.';
                } else {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare(
                        'DELETE FROM wedstrijdteam_deelnemer
                         WHERE editie_id = ? AND inschrijving_id = ?'
                    );
                    $stmt->execute([$editieId, $inschrijvingId]);

                    if ($huidigTeamId === false) {
                        $stmt = $pdo->prepare(
                            'INSERT INTO basisteam_deelnemer
                                (editie_id, basisteam_id, inschrijving_id)
                             VALUES (?, ?, ?)'
                        );
                        $stmt->execute([$editieId, $nieuwTeamId, $inschrijvingId]);
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE basisteam_deelnemer
                             SET basisteam_id = ?
                             WHERE editie_id = ? AND inschrijving_id = ?'
                        );
                        $stmt->execute([$nieuwTeamId, $editieId, $inschrijvingId]);
                    }

                    $stmt = $pdo->prepare(
                        'INSERT INTO wedstrijdteam_deelnemer
                            (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                         SELECT editie_id, editie_toernooi_id, basisteam_id, ?, wedstrijdteam_id
                         FROM wedstrijdteam
                         WHERE editie_id = ? AND basisteam_id = ?'
                    );
                    $stmt->execute([$inschrijvingId, $editieId, $nieuwTeamId]);

                    $pdo->commit();
                    $melding = 'Deelnemer naar het andere team verplaatst.';
                }
            }

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();

            error_log('Deelnemer verplaatsen: ' . $e->getMessage());

            $fout = 'Verplaatsen is niet gelukt. De vorige indeling is behouden.';
        }

    } else {
        $fout = 'Ongeldige actie.';
    }
}

// Deelnemers, teams en bestaande teamindeling ophalen.
$deelnemersStmt = $pdo->prepare(
    "SELECT i.inschrijving_id,
            d.roepnaam,
            d.voorvoegsel,
            d.achternaam,
            b.basisteam_id,
            b.naam AS team_naam
     FROM inschrijving i
     JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
     LEFT JOIN basisteam_deelnemer bd
       ON bd.inschrijving_id = i.inschrijving_id
      AND bd.editie_id = i.editie_id
     LEFT JOIN basisteam b
       ON b.basisteam_id = bd.basisteam_id
      AND b.editie_id = bd.editie_id
     WHERE i.editie_id = ?
       AND i.status = 'INGESCHREVEN'
     ORDER BY d.achternaam, d.roepnaam"
);
$deelnemersStmt->execute([$editieId]);
$deelnemersLijst = $deelnemersStmt->fetchAll(PDO::FETCH_ASSOC);

$teamsStmt = $pdo->prepare(
    "SELECT b.basisteam_id,
            b.naam,
            b.doel_aantal_deelnemers,
            COUNT(bd.inschrijving_id) AS aantal,
            COALESCE(SUM(CASE WHEN i.keeper_voorkeur = 1 THEN 1 ELSE 0 END), 0) AS keepers
     FROM basisteam b
     LEFT JOIN basisteam_deelnemer bd
       ON bd.basisteam_id = b.basisteam_id
      AND bd.editie_id = b.editie_id
     LEFT JOIN inschrijving i
       ON i.inschrijving_id = bd.inschrijving_id
      AND i.editie_id = bd.editie_id
     WHERE b.editie_id = ?
     GROUP BY b.basisteam_id, b.naam, b.doel_aantal_deelnemers
     ORDER BY b.basisteam_id"
);
$teamsStmt->execute([$editieId]);
$teams = $teamsStmt->fetchAll(PDO::FETCH_ASSOC);

$ledenStmt = $pdo->prepare(
    "SELECT bd.basisteam_id,
            i.inschrijving_id,
            i.keeper_voorkeur,
            d.roepnaam,
            d.voorvoegsel,
            d.achternaam,
            d.geboortedatum
     FROM basisteam_deelnemer bd
     JOIN inschrijving i ON i.inschrijving_id = bd.inschrijving_id
     JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
     WHERE bd.editie_id = ?
       AND i.status = 'INGESCHREVEN'
     ORDER BY d.geboortedatum DESC, d.achternaam"
);
$ledenStmt->execute([$editieId]);

$leden = [];
foreach ($ledenStmt->fetchAll(PDO::FETCH_ASSOC) as $lid) {
    $leden[(int) $lid['basisteam_id']][] = $lid;
}

$nietIngedeeld = array_values(
    array_filter($deelnemersLijst, static fn($d) => empty($d['basisteam_id']))
);

$huidigMax = $teams
    ? max(2, (int) $teams[0]['doel_aantal_deelnemers'])
    : 12;

$huidigKeeperMax = 2;
?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Teamindeling | Jeugdvoetbaldagen</title>

    <link rel="stylesheet" href="../Css/Stylesheet.css?v=13">
</head>

<body class="page-indelen">

<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>

<main class="indeling-pagina">

    <div class="indeling-kop">
        <div>
            <span class="eyebrow">Organisatie / teams</span>
            <h1>Teamindeling</h1>
            <p>
                <?= h($editie['naam']) ?>
                · <?= (int) $totaal ?> ingeschreven deelnemers
            </p>
        </div>
    </div>

    <?php if ($melding !== ''): ?>
        <div class="melding"><?= h($melding) ?></div>
    <?php endif; ?>

    <?php if ($fout !== ''): ?>
        <div class="melding fout"><?= h($fout) ?></div>
    <?php endif; ?>

    <div class="indeling-grid">

        <section class="paneel">

            <h2>Automatisch indelen</h2>

            <p>
                De deelnemers blijven de hele week in hetzelfde team.
                Leeftijd en keepers worden zo gelijkmatig mogelijk verdeeld.
                Het systeem probeert iedere deelnemer bij minstens één gewenste vriend te plaatsen.
            </p>

            <form method="post" onsubmit="return confirm('De huidige teamindeling wordt vervangen. Weet je het zeker?');">

                <?php csrfVeld(); ?>

                <input type="hidden" name="actie" value="indelen">

                <div class="veld">
                    <label for="max_per_team">Maximum deelnemers per team</label>

                    <input
                        id="max_per_team"
                        name="max_per_team"
                        type="number"
                        min="2"
                        max="40"
                        value="<?= (int) $huidigMax ?>"
                        required
                    >
                </div>

                <div class="veld">
                    <label for="max_keepers">Streefmaximum keepers per team</label>

                    <input
                        id="max_keepers"
                        name="max_keepers"
                        type="number"
                        min="1"
                        max="10"
                        value="<?= (int) $huidigKeeperMax ?>"
                        required
                    >
                </div>

                <button class="actie-knop" type="submit">
                    Maak teamindeling
                </button>

            </form>

            <p class="uitleg">
                Het maximum deelnemers per team is een harde grens.
                Het keepersmaximum is een streefwaarde.
                Als teamwensen niet tegelijk passen of een vriendengroep te groot wordt,
                probeert het systeem minstens één wens per deelnemer te halen.
            </p>

            <div class="statusrij">
                <span class="status-chip">Leeftijd verdelen</span>
                <span class="status-chip">Keepers spreiden</span>
                <span class="status-chip">Teamwensen meenemen</span>
                <span class="status-chip">Handmatig aanpassen</span>
            </div>

        </section>

        <section class="paneel">

            <h2>Huidige verdeling</h2>

            <p>Verplaats deelnemers via het keuzemenu bij hun naam.</p>

            <?php if (!$teams): ?>

                <div class="team-leeg">
                    Er is nog geen teamindeling gemaakt.
                </div>

            <?php else: ?>

                <div class="teams-grid">

                    <?php foreach ($teams as $team): ?>

                        <?php
                        $teamId = (int) $team['basisteam_id'];
                        $teamLeden = $leden[$teamId] ?? [];
                        ?>

                        <article class="team-kaart">

                            <div class="team-kop">
                                <h3><?= h($team['naam']) ?></h3>

                                <small>
                                    <?= (int) $team['aantal'] ?>
                                    /
                                    <?= (int) $team['doel_aantal_deelnemers'] ?>
                                </small>
                            </div>

                            <div class="team-meta">
                                Keepers: <?= (int) $team['keepers'] ?>
                            </div>

                            <div class="team-inhoud">

                                <?php if (!$teamLeden): ?>
                                    <div class="team-leeg">Nog geen deelnemers</div>
                                <?php endif; ?>

                                <?php foreach ($teamLeden as $lid): ?>

                                    <div class="lid-regel">

                                        <div class="lid-naam">

                                            <?= h(trim(
                                                $lid['roepnaam']
                                                . ' '
                                                . ($lid['voorvoegsel'] ?? '')
                                                . ' '
                                                . $lid['achternaam']
                                            )) ?>

                                            <small>
                                                <?= $lid['geboortedatum']
                                                    ? (int) indelingLeeftijdOpDatum(
                                                        $lid['geboortedatum'],
                                                        $editieDatum
                                                    ) . ' jaar'
                                                    : 'Leeftijd onbekend' ?>
                                            </small>

                                        </div>

                                        <?php if ((int) $lid['keeper_voorkeur'] === 1): ?>
                                            <span class="keeper-label">Keeper</span>
                                        <?php endif; ?>

                                        <?php if (count($teams) > 1): ?>

                                            <form class="verplaats-form" method="post">

                                                <?php csrfVeld(); ?>

                                                <input type="hidden" name="actie" value="verplaats">

                                                <input
                                                    type="hidden"
                                                    name="inschrijving_id"
                                                    value="<?= (int) $lid['inschrijving_id'] ?>"
                                                >

                                                <select name="basisteam_id" aria-label="Verplaats naar team">

                                                    <?php foreach ($teams as $keuze): ?>

                                                        <?php if ((int) $keuze['basisteam_id'] === $teamId) continue; ?>

                                                        <option value="<?= (int) $keuze['basisteam_id'] ?>">
                                                            <?= h($keuze['naam']) ?>
                                                        </option>

                                                    <?php endforeach; ?>

                                                </select>

                                                <button type="submit" title="Verplaatsen">→</button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                <?php endforeach; ?>

                            </div>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

            <?php if ($nietIngedeeld): ?>

                <div class="niet-ingedeeld">

                    <strong>
                        <?= count($nietIngedeeld) ?>
                        deelnemers zijn nog niet ingedeeld:
                    </strong>

                    <ul>
                        <?php foreach ($nietIngedeeld as $deelnemer): ?>

                            <li>
                                <?= h(trim(
                                    $deelnemer['roepnaam']
                                    . ' '
                                    . ($deelnemer['voorvoegsel'] ?? '')
                                    . ' '
                                    . $deelnemer['achternaam']
                                )) ?>
                            </li>

                        <?php endforeach; ?>
                    </ul>

                </div>

            <?php endif; ?>

        </section>

    </div>

</main>

<style>
.indeling-pagina{max-width:1450px;margin:32px auto;padding:0 18px 40px}
.indeling-grid{display:grid;grid-template-columns:minmax(280px,360px) minmax(0,1fr);gap:20px;align-items:start}
.paneel{background:#fff;border:1px solid #e3e9e1;border-radius:14px;padding:20px}
.veld{margin:14px 0}
.veld label{display:block;font-weight:650;margin-bottom:6px}
.veld input{max-width:150px;padding:9px;border:1px solid #ccd6ca;border-radius:7px}
.actie-knop,.verplaats-form button{background:#183421;color:#fff;border:0;border-radius:7px;padding:10px 14px;cursor:pointer}
.teams-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(245px,1fr));gap:13px;margin-top:16px}
.team-kaart{border:1px solid #e0e7de;border-radius:10px;overflow:hidden;background:#fff}
.team-kop{display:flex;justify-content:space-between;gap:8px;background:#f4f7f2;padding:11px 13px}
.team-kop h3{margin:0}
.team-meta{font-size:12px;color:#667366;padding:7px 13px 0}
.team-inhoud{padding:7px 13px}
.lid-regel{display:flex;align-items:center;gap:7px;padding:8px 0;border-bottom:1px solid #edf0eb;flex-wrap:wrap}
.lid-naam{flex:1;min-width:120px;font-size:13px;font-weight:600}
.lid-naam small{display:block;color:#778176;font-weight:400}
.keeper-label{font-size:11px;background:#eaf2ff;color:#24528b;padding:4px 7px;border-radius:20px}
.verplaats-form{display:flex;gap:4px}
.verplaats-form select{max-width:100px;padding:5px;border:1px solid #d7dfd5;border-radius:6px}
.team-leeg{padding:12px;color:#7a8479;font-size:13px}
.statusrij{display:flex;gap:7px;flex-wrap:wrap}
.status-chip{background:#eef4eb;border-radius:20px;padding:6px 9px;font-size:12px}
.uitleg{font-size:13px;color:#667366}
.niet-ingedeeld{background:#fff8e9;border:1px solid #f0dfc0;border-radius:9px;padding:12px;margin-top:16px}
.melding.fout{background:#fff0ee;color:#a52a25}
@media(max-width:900px){.indeling-grid{grid-template-columns:1fr}}
</style>

</body>
</html>