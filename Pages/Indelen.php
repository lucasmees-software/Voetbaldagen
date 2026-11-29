<?php
// Verbinding
require_once '../Database/Connection.php';

$melding = '';

// Editie
$editie = $pdo->query("SELECT editie_id FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
$editie_id = $editie['editie_id'];

// Indelen
if (isset($_POST['indelen'])) {
    $perTeam = max(1, (int) $_POST['per_team']);

    // Ingeschreven
    $stmt = $pdo->prepare("SELECT i.inschrijving_id, i.keeper_voorkeur
        FROM inschrijving i
        JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
        WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN'
        AND i.inschrijving_id NOT IN (SELECT inschrijving_id FROM basisteam_deelnemer WHERE editie_id = ?)
        ORDER BY d.geboortedatum");
    $stmt->execute([$editie_id, $editie_id]);
    $rijen = $stmt->fetchAll();

    if (count($rijen) == 0) {
        $melding = 'Niemand om in te delen.';
    } else {
        // Splitsen
        $keepers = [];
        $overig = [];
        foreach ($rijen as $r) {
            if ($r['keeper_voorkeur'] == 1) {
                $keepers[] = $r['inschrijving_id'];
            } else {
                $overig[] = $r['inschrijving_id'];
            }
        }

        // Grootte
        $aantal = count($rijen);
        $aantalTeams = (int) ceil($aantal / $perTeam);
        $basis = intdiv($aantal, $aantalTeams);
        $rest = $aantal % $aantalTeams;
        $grootte = [];
        $indeling = [];
        for ($t = 0; $t < $aantalTeams; $t++) {
            $grootte[$t] = $basis + ($t < $rest ? 1 : 0);
            $indeling[$t] = [];
        }

        // Keepers
        $aantalKeepers = count($keepers);
        foreach ($keepers as $j => $id) {
            $t = intdiv($j * $aantalTeams, $aantalKeepers);
            while (count($indeling[$t]) >= $grootte[$t]) {
                $t = ($t + 1) % $aantalTeams;
            }
            $indeling[$t][] = $id;
        }

        // Overige
        $t = 0;
        foreach ($overig as $id) {
            while (count($indeling[$t]) >= $grootte[$t]) {
                $t++;
            }
            $indeling[$t][] = $id;
        }

        // Nummering
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM basisteam WHERE editie_id = ?");
        $stmt->execute([$editie_id]);
        $start = $stmt->fetchColumn();

        // Opslaan
        try {
            $pdo->beginTransaction();

            foreach ($indeling as $t => $ids) {
                $stmt = $pdo->prepare("INSERT INTO basisteam (editie_id, naam, doel_aantal_deelnemers) VALUES (?, ?, ?)");
                $stmt->execute([$editie_id, 'Team ' . ($start + $t + 1), $perTeam]);
                $basisteam_id = $pdo->lastInsertId();

                foreach ($ids as $id) {
                    $stmt = $pdo->prepare("INSERT INTO basisteam_deelnemer (editie_id, basisteam_id, inschrijving_id) VALUES (?, ?, ?)");
                    $stmt->execute([$editie_id, $basisteam_id, $id]);
                }
            }

            $pdo->commit();
            $melding = 'Ingedeeld.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $melding = 'Indelen mislukt.';
        }
    }
}

// Verplaatsen
if (isset($_POST['verplaats'])) {
    $stmt = $pdo->prepare("UPDATE basisteam_deelnemer SET basisteam_id = ? WHERE editie_id = ? AND inschrijving_id = ?");
    $stmt->execute([$_POST['basisteam_id'], $editie_id, $_POST['inschrijving_id']]);
    $melding = 'Verplaatst.';
}

// Wissen
if (isset($_POST['wissen'])) {
    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM basisteam_deelnemer WHERE editie_id = ?")->execute([$editie_id]);
        $pdo->prepare("DELETE FROM basisteam WHERE editie_id = ?")->execute([$editie_id]);
        $pdo->commit();
        $melding = 'Indeling gewist.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $melding = 'Wissen mislukt, de teams worden nog gebruikt.';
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
?>
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Teams indelen</title>

    <!-- Formulieren -->
    <style>
        main form.rij-form {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            flex-wrap: wrap !important;
            gap: 10px !important;
            width: auto !important;
            max-width: none !important;
            margin: 14px 0 0 0 !important;
        }

        main form.rij-form label,
        main form.rij-form input,
        main form.rij-form select {
            margin: 0 !important;
        }

        main form.rij-form input[type="number"] {
            width: 90px !important;
        }

        main form.rij-form select {
            width: auto !important;
            padding: 6px !important;
        }

        main form.rij-form button {
            padding: 8px 14px !important;
            font-size: 11px !important;
        }

        main table form.rij-form {
            margin: 0 !important;
        }

        main table form.rij-form select {
            padding: 4px !important;
            font-size: 12px;
        }
    </style>
</head>

<body>
    <?php include('../Includes/Navigatie.php') ?>

    <main>
        <h1>Teams indelen</h1>

        <?php if ($melding != '') { ?>
            <p style="font-weight:bold;"><?= htmlspecialchars($melding) ?></p>
        <?php } ?>

        <form class="rij-form" action="Indelen.php" method="post">
            <label for="per_team">Deelnemers per team</label>
            <input type="number" id="per_team" name="per_team" value="16" min="1" required>
            <button type="submit" name="indelen">Indelen</button>
        </form>

        <?php if (count($teams) > 0) { ?>
            <form class="rij-form" action="Indelen.php" method="post"
                onsubmit="return confirm('Hele indeling wissen?');">
                <button type="submit" name="wissen">Indeling wissen</button>
            </form>
        <?php } ?>

        <?php foreach ($teams as $team) {
            $teamLeden = $leden[$team['basisteam_id']] ?? [];
            $aantalKeepers = 0;
            foreach ($teamLeden as $lid) {
                if ($lid['keeper_voorkeur'] == 1) {
                    $aantalKeepers++;
                }
            }
        ?>
            <h2><?= htmlspecialchars($team['naam']) ?> (<?= count($teamLeden) ?> deelnemers, <?= $aantalKeepers ?> keepers)</h2>

            <table>
                <thead>
                    <tr>
                        <th>Naam</th>
                        <th>Geboortedatum</th>
                        <th>Keeper</th>
                        <th>Verplaatsen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teamLeden as $lid) { ?>
                        <tr>
                            <td><?= htmlspecialchars(trim($lid['roepnaam'] . ' ' . $lid['voorvoegsel'] . ' ' . $lid['achternaam'])) ?></td>
                            <td><?= date('d-m-Y', strtotime($lid['geboortedatum'])) ?></td>
                            <td><?= $lid['keeper_voorkeur'] == 1 ? 'Ja' : '' ?></td>
                            <td>
                                <form class="rij-form" action="Indelen.php" method="post">
                                    <input type="hidden" name="inschrijving_id" value="<?= $lid['inschrijving_id'] ?>">
                                    <select name="basisteam_id">
                                        <?php foreach ($teams as $optie) { ?>
                                            <option value="<?= $optie['basisteam_id'] ?>"
                                                <?= $optie['basisteam_id'] == $team['basisteam_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($optie['naam']) ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                    <button type="submit" name="verplaats">Verplaats</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
</body>
</html>