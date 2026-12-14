<?php
// Verbinding
require_once '../Database/Connection.php';

$melding = '';

// Instellingen
$minPerTeam = 2;
$maxKeepers = 1;

// Editie
$editie = $pdo->query("SELECT editie_id FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
$editie_id = $editie['editie_id'];

// Totaal
$stmt = $pdo->prepare("SELECT COUNT(*) FROM inschrijving WHERE editie_id = ? AND status = 'INGESCHREVEN'");
$stmt->execute([$editie_id]);
$totaal = $stmt->fetchColumn();

// Maximum
$maxTeams = max(1, intdiv($totaal, $minPerTeam));

// Indelen
if (isset($_POST['indelen'])) {
    $aantalTeams = (int) $_POST['aantal_teams'];
    $extra = '';

    // Ingeschreven
    $stmt = $pdo->prepare("SELECT i.inschrijving_id, i.keeper_voorkeur
        FROM inschrijving i
        JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
        WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN'
        ORDER BY d.geboortedatum");
    $stmt->execute([$editie_id]);
    $mensen = $stmt->fetchAll();

    if (count($mensen) == 0) {
        $melding = 'Niemand om in te delen.';
    } else {
        $aantal = count($mensen);

        // Minimaal
        if ($aantalTeams < 1) {
            $aantalTeams = 1;
        }

        // Te veel
        if ($aantalTeams > $maxTeams) {
            $extra = ' Je vroeg ' . $aantalTeams . ' teams, maar met ' . $aantal . ' deelnemers kan dat niet (minimaal ' . $minPerTeam . ' per team).';
            $aantalTeams = $maxTeams;
        }

        // Groottes
        $basis = intdiv($aantal, $aantalTeams);
        $rest = $aantal % $aantalTeams;
        $grootte = [];
        $indeling = [];
        for ($i = 0; $i < $aantalTeams; $i++) {
            $grootte[$i] = $basis;
            if ($i < $rest) {
                $grootte[$i]++;
            }
            $indeling[$i] = [];
        }

        // Splitsen
        $capaciteit = $aantalTeams * $maxKeepers;
        $keepers = [];
        $overig = [];
        $teVeel = 0;
        foreach ($mensen as $mens) {
            if ($mens['keeper_voorkeur'] == 1 && count($keepers) < $capaciteit) {
                $keepers[] = $mens['inschrijving_id'];
            } else {
                $overig[] = $mens['inschrijving_id'];
                if ($mens['keeper_voorkeur'] == 1) {
                    $teVeel++;
                }
            }
        }

        // Meldingen
        if ($teVeel > 0) {
            $extra .= ' ' . $teVeel . ' keepers pasten niet (maximaal ' . $maxKeepers . ' per team) en zijn als gewone speler ingedeeld.';
        }
        if (count($keepers) < $aantalTeams) {
            $extra .= ' ' . ($aantalTeams - count($keepers)) . ' teams hebben geen keeper.';
        }

        // Keepers
        $t = 0;
        foreach ($keepers as $id) {
            $indeling[$t][] = $id;
            $t++;
            if ($t == $aantalTeams) {
                $t = 0;
            }
        }

        // Overige
        $t = 0;
        foreach ($overig as $id) {
            while (count($indeling[$t]) >= $grootte[$t]) {
                $t++;
            }
            $indeling[$t][] = $id;
        }

        // Bestaand
        $stmt = $pdo->prepare("SELECT basisteam_id, naam FROM basisteam WHERE editie_id = ? ORDER BY basisteam_id");
        $stmt->execute([$editie_id]);
        $bestaand = $stmt->fetchAll();
        $namen = array_column($bestaand, 'naam');
        $nummer = count($bestaand);

        try {
            $pdo->beginTransaction();

            // Leegmaken
            $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ?");
            $stmt->execute([$editie_id]);

            $stmt = $pdo->prepare("DELETE FROM basisteam_deelnemer WHERE editie_id = ?");
            $stmt->execute([$editie_id]);

            foreach ($indeling as $t => $ids) {
                if (isset($bestaand[$t])) {
                    // Bestaand
                    $basisteam_id = $bestaand[$t]['basisteam_id'];
                } else {
                    // Nieuw
                    do {
                        $nummer++;
                        $naam = 'Team ' . $nummer;
                    } while (in_array($naam, $namen));
                    $namen[] = $naam;

                    $stmt = $pdo->prepare("INSERT INTO basisteam (editie_id, naam) VALUES (?, ?)");
                    $stmt->execute([$editie_id, $naam]);
                    $basisteam_id = $pdo->lastInsertId();
                }

                // Opslaan
                foreach ($ids as $id) {
                    $stmt = $pdo->prepare("INSERT INTO basisteam_deelnemer (editie_id, basisteam_id, inschrijving_id) VALUES (?, ?, ?)");
                    $stmt->execute([$editie_id, $basisteam_id, $id]);
                }
            }

            // Overbodig
            for ($t = $aantalTeams; $t < count($bestaand); $t++) {
                $stmt = $pdo->prepare("DELETE FROM basisteam WHERE basisteam_id = ?
                    AND basisteam_id NOT IN (SELECT basisteam_id FROM wedstrijdteam WHERE editie_id = ?)");
                $stmt->execute([$bestaand[$t]['basisteam_id'], $editie_id]);
            }

            // Toernooi
            $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                SELECT bd.editie_id, wt.editie_toernooi_id, bd.basisteam_id, bd.inschrijving_id, wt.wedstrijdteam_id
                FROM basisteam_deelnemer bd
                JOIN wedstrijdteam wt ON wt.basisteam_id = bd.basisteam_id AND wt.editie_id = bd.editie_id
                WHERE bd.editie_id = ?");
            $stmt->execute([$editie_id]);

            $pdo->commit();
            $melding = 'Ingedeeld in ' . $aantalTeams . ' teams.' . $extra;
        } catch (PDOException $e) {
            $pdo->rollBack();
            $melding = 'Indelen mislukt: ' . $e->getMessage();
        }
    }
}

// Verplaatsen
if (isset($_POST['verplaats'])) {
    $nieuw = (int) $_POST['basisteam_id'];
    $inschrijving = (int) $_POST['inschrijving_id'];
    $mag = true;

    // Keeper
    $stmt = $pdo->prepare("SELECT keeper_voorkeur FROM inschrijving WHERE inschrijving_id = ?");
    $stmt->execute([$inschrijving]);
    $isKeeper = $stmt->fetchColumn();

    if ($isKeeper == 1) {
        // Tellen
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM basisteam_deelnemer bd
            JOIN inschrijving i ON i.inschrijving_id = bd.inschrijving_id
            WHERE bd.editie_id = ? AND bd.basisteam_id = ? AND i.keeper_voorkeur = 1 AND bd.inschrijving_id <> ?");
        $stmt->execute([$editie_id, $nieuw, $inschrijving]);

        if ($stmt->fetchColumn() >= $maxKeepers) {
            $mag = false;
            $melding = 'Dit team heeft al ' . $maxKeepers . ' keeper.';
        }
    }

    if ($mag) {
        try {
            $pdo->beginTransaction();

            // Loskoppelen
            $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ? AND inschrijving_id = ?");
            $stmt->execute([$editie_id, $inschrijving]);

            // Verplaatsen
            $stmt = $pdo->prepare("UPDATE basisteam_deelnemer SET basisteam_id = ? WHERE editie_id = ? AND inschrijving_id = ?");
            $stmt->execute([$nieuw, $editie_id, $inschrijving]);

            // Terugzetten
            $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                SELECT editie_id, editie_toernooi_id, basisteam_id, ?, wedstrijdteam_id
                FROM wedstrijdteam WHERE editie_id = ? AND basisteam_id = ?");
            $stmt->execute([$inschrijving, $editie_id, $nieuw]);

            $pdo->commit();
            $melding = 'Verplaatst.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $melding = 'Verplaatsen mislukt: ' . $e->getMessage();
        }
    }
}

// Wissen
if (isset($_POST['wissen'])) {
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ?");
        $stmt->execute([$editie_id]);

        $stmt = $pdo->prepare("DELETE FROM basisteam_deelnemer WHERE editie_id = ?");
        $stmt->execute([$editie_id]);

        $pdo->commit();
        $melding = 'Indeling gewist.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $melding = 'Wissen mislukt: ' . $e->getMessage();
    }
}

// Teams
$stmt = $pdo->prepare("SELECT basisteam_id, naam FROM basisteam WHERE editie_id = ? ORDER BY basisteam_id");
$stmt->execute([$editie_id]);
$teams = $stmt->fetchAll();

// Leden
$stmt = $pdo->prepare("SELECT bd.basisteam_id, i.inschrijving_id, i.keeper_voorkeur,
        d.roepnaam, d.voorvoegsel, d.achternaam, d.geboortedatum
    FROM basisteam_deelnemer bd
    JOIN inschrijving i ON i.inschrijving_id = bd.inschrijving_id
    JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
    WHERE bd.editie_id = ?
    ORDER BY d.geboortedatum");
$stmt->execute([$editie_id]);

$leden = [];
foreach ($stmt->fetchAll() as $lid) {
    $leden[$lid['basisteam_id']][] = $lid;
}

// Standaard
$standaard = count($teams) > 0 ? count($teams) : 16;
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Teams indelen</title>

    <style>
        .teams {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 20px;
        }

        .team {
            background: white;
            border: 2px solid #ccc;
            border-radius: 8px;
            padding: 10px;
            width: 220px;
            min-height: 120px;
        }

        .team h2 {
            font-size: 16px;
            margin: 0 0 10px 0;
        }

        .speler {
            background: #eee;
            border-radius: 4px;
            padding: 6px;
            margin-bottom: 5px;
            font-size: 14px;
            cursor: grab;
        }

        .keeper {
            background: #ffe9a8;
        }

        .over {
            border-color: green;
            background: #eaffea;
        }
    </style>

    <script>
        var gepakt = 0;

        // Pakken
        function pak(id) {
            gepakt = id;
        }

        // Loslaten
        function laatLos(event, teamId) {
            event.preventDefault();
            document.getElementById('inschrijving_id').value = gepakt;
            document.getElementById('basisteam_id').value = teamId;
            document.getElementById('verplaatsForm').submit();
        }
    </script>
</head>

<body>
    <body>
        <div class="ball-layer" id="ballLayer" aria-hidden="true"></div>

    <div class="service-strip">
        <div class="service-strip-inner">
            <div class="service-items">
                <span>Toernooi-lunch geregeld</span>
                <span>Ma–do max. 2 broodjes (of 1 + krentenbol)</span>
                <span>Vrijdag 1 broodje + snack</span>
            </div>
            <div class="select-pill">
                <span>Voetbaldagen.</span>
                <span class="sub">Clubhuis &amp; Kantineservice</span>
            </div>
        </div>
    </div>
    <?php include('../Includes/Navigatie.php') ?>

    <main>
        <h1>Teams indelen</h1>

        <?php if ($melding != '') { ?>
            <p><b><?= htmlspecialchars($melding) ?></b></p>
        <?php } ?>

        <form action="Indelen.php" method="post"
            onsubmit="return confirm('Alles opnieuw indelen? Verplaatsingen gaan verloren.');">
            <label for="aantal_teams">Aantal teams</label>
            <input type="number" id="aantal_teams" name="aantal_teams" value="<?= $standaard ?>" min="1">
            <small>
                Maximaal <?= $maxTeams ?> teams mogelijk met <?= $totaal ?> deelnemers (minimaal <?= $minPerTeam ?> per team).
                Maximaal <?= $maxKeepers ?> keeper per team.
            </small>
            <br>
            <button type="submit" name="indelen">Opnieuw indelen</button>
        </form>

        <?php if (count($leden) > 0) { ?>
            <form action="Indelen.php" method="post" onsubmit="return confirm('Indeling wissen?');">
                <button type="submit" name="wissen">Indeling wissen</button>
            </form>
        <?php } ?>

        <!-- Slepen -->
        <form id="verplaatsForm" action="Indelen.php" method="post" style="display:none">
            <input type="hidden" name="verplaats" value="1">
            <input type="hidden" name="inschrijving_id" id="inschrijving_id">
            <input type="hidden" name="basisteam_id" id="basisteam_id">
        </form>

        <p>Sleep een deelnemer naar een ander team.</p>

        <div class="teams">
            <?php foreach ($teams as $team) {
                $teamLeden = $leden[$team['basisteam_id']] ?? [];

                // Keepers
                $aantalKeepers = 0;
                foreach ($teamLeden as $lid) {
                    if ($lid['keeper_voorkeur'] == 1) {
                        $aantalKeepers++;
                    }
                }
            ?>
                <div class="team"
                    ondragover="event.preventDefault(); this.classList.add('over');"
                    ondragleave="this.classList.remove('over');"
                    ondrop="laatLos(event, <?= $team['basisteam_id'] ?>)">

                    <h2><?= htmlspecialchars($team['naam']) ?> (<?= count($teamLeden) ?>, keepers: <?= $aantalKeepers ?>)</h2>

                    <?php foreach ($teamLeden as $lid) { ?>
                        <div class="speler <?= $lid['keeper_voorkeur'] == 1 ? 'keeper' : '' ?>"
                            draggable="true"
                            ondragstart="pak(<?= $lid['inschrijving_id'] ?>)">
                            <?= htmlspecialchars(trim($lid['roepnaam'] . ' ' . $lid['voorvoegsel'] . ' ' . $lid['achternaam'])) ?>
                            <?= $lid['keeper_voorkeur'] == 1 ? '(keeper)' : '' ?>
                            <br>
                            <small><?= date('d-m-Y', strtotime($lid['geboortedatum'])) ?></small>
                        </div>
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </main>

</body>

</html>