<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistBeheerToegang();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { controleerCsrf(); }

// Verbinding
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Includes/Edities.php';

$melding = '';

// Editie
$editie = haalGeselecteerdeEditie($pdo);
if (!$editie) {
    exit('Er is nog geen editie aangemaakt.');
}
$editie_id = (int) $editie['editie_id'];

// Automatisch
if (isset($_POST['auto_koppelen'])) {
    $toernooi_id = (int) $_POST['editie_toernooi_id'];

    // Ploegen
    $stmt = $pdo->prepare("SELECT tp.toernooi_ploeg_id
        FROM toernooi_ploeg tp
        JOIN editie_toernooi et ON et.editie_toernooi_id = tp.editie_toernooi_id
        WHERE tp.editie_toernooi_id = ? AND et.editie_id = ?
        AND tp.toernooi_ploeg_id NOT IN (SELECT toernooi_ploeg_id FROM wedstrijdteam WHERE editie_id = ?)");
    $stmt->execute([$toernooi_id, $editie_id, $editie_id]);
    $vrijePloegIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Basisteams
    $stmt = $pdo->prepare("SELECT b.basisteam_id
        FROM basisteam b
        JOIN basisteam_deelnemer bd ON bd.basisteam_id = b.basisteam_id
        WHERE b.editie_id = ?
        AND b.basisteam_id NOT IN (SELECT basisteam_id FROM wedstrijdteam WHERE editie_id = ? AND editie_toernooi_id = ?)
        GROUP BY b.basisteam_id
        ORDER BY b.basisteam_id");
    $stmt->execute([$editie_id, $editie_id, $toernooi_id]);
    $vrijeTeamIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($vrijePloegIds) == 0) {
        $melding = 'Geen vrije ploegen. Koppel eerst de ploegen op deze pagina.';
    } elseif (count($vrijeTeamIds) == 0) {
        $melding = 'Geen basisteams met spelers. Deel eerst in op de pagina Indelen.';
    } else {
        // Willekeurig
        shuffle($vrijePloegIds);
        $aantal = min(count($vrijePloegIds), count($vrijeTeamIds));

        try {
            $pdo->beginTransaction();

            for ($i = 0; $i < $aantal; $i++) {
                // Team
                $stmt = $pdo->prepare("INSERT INTO wedstrijdteam (editie_id, editie_toernooi_id, toernooi_ploeg_id, basisteam_id)
                                       VALUES (?, ?, ?, ?)");
                $stmt->execute([$editie_id, $toernooi_id, $vrijePloegIds[$i], $vrijeTeamIds[$i]]);
                $wedstrijdteam_id = $pdo->lastInsertId();

                // Spelers
                $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                                       SELECT editie_id, ?, basisteam_id, inschrijving_id, ?
                                       FROM basisteam_deelnemer WHERE editie_id = ? AND basisteam_id = ?");
                $stmt->execute([$toernooi_id, $wedstrijdteam_id, $editie_id, $vrijeTeamIds[$i]]);
            }

            $pdo->commit();
            $melding = $aantal . ' teams gekoppeld.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $melding = 'Koppelen mislukt: ' . $e->getMessage();
        }
    }
}

// Genereren
if (isset($_POST['genereren'])) {
    $toernooi_id = (int) $_POST['editie_toernooi_id'];
    $duur = max(1, (int) $_POST['duur']);
    $tijd = new DateTime(str_replace('T', ' ', $_POST['start']));

    // Teams
    $stmt = $pdo->prepare("SELECT wedstrijdteam_id FROM wedstrijdteam
                           WHERE editie_id = ? AND editie_toernooi_id = ? ORDER BY wedstrijdteam_id");
    $stmt->execute([$editie_id, $toernooi_id]);
    $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Velden
    $stmt = $pdo->prepare("SELECT veld_id FROM veld WHERE editie_id = ? ORDER BY naam");
    $stmt->execute([$editie_id]);
    $veldIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (count($ids) < 2) {
        $melding = 'Koppel eerst minstens twee teams.';
    } elseif (count($veldIds) == 0) {
        $melding = 'Maak eerst een veld aan.';
    } else {
        // Bestaand
        $stmt = $pdo->prepare("SELECT thuis_wedstrijdteam_id, uit_wedstrijdteam_id FROM wedstrijd
                               WHERE editie_id = ? AND editie_toernooi_id = ?");
        $stmt->execute([$editie_id, $toernooi_id]);
        $bestaand = [];
        foreach ($stmt->fetchAll() as $rij) {
            $paar = [$rij['thuis_wedstrijdteam_id'], $rij['uit_wedstrijdteam_id']];
            sort($paar);
            $bestaand[$paar[0] . '-' . $paar[1]] = true;
        }

        // Rondes
        $lijst = $ids;
        if (count($lijst) % 2 == 1) {
            $lijst[] = null;
        }
        $n = count($lijst);
        $rondes = [];

        for ($r = 0; $r < $n - 1; $r++) {
            $ronde = [];

            for ($i = 0; $i < $n / 2; $i++) {
                $a = $lijst[$i];
                $b = $lijst[$n - 1 - $i];

                // Rust
                if ($a === null || $b === null) {
                    continue;
                }

                // Wisselen
                if ($r % 2 == 1) {
                    [$a, $b] = [$b, $a];
                }

                // Dubbel
                $paar = [$a, $b];
                sort($paar);
                if (isset($bestaand[$paar[0] . '-' . $paar[1]])) {
                    continue;
                }

                $ronde[] = [$a, $b];
            }

            $rondes[] = $ronde;

            // Draaien
            $laatste = array_pop($lijst);
            array_splice($lijst, 1, 0, [$laatste]);
        }

        // Opslaan
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("INSERT INTO wedstrijd
                (editie_id, editie_toernooi_id, thuis_wedstrijdteam_id, uit_wedstrijdteam_id, veld_id, gepland_vanaf, status, score_versie)
                VALUES (?, ?, ?, ?, ?, ?, 'GEPLAND', 0)");

            $aantal = 0;
            foreach ($rondes as $ronde) {
                // Blokken
                foreach (array_chunk($ronde, count($veldIds)) as $blok) {
                    foreach ($blok as $nummer => $wedstrijd) {
                        $stmt->execute([
                            $editie_id, $toernooi_id, $wedstrijd[0], $wedstrijd[1],
                            $veldIds[$nummer], $tijd->format('Y-m-d H:i:s')
                        ]);
                        $aantal++;
                    }
                    $tijd->modify('+' . $duur . ' minutes');
                }
            }

            $pdo->commit();
            $melding = $aantal . ' wedstrijden aangemaakt.';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $melding = 'Genereren mislukt: ' . $e->getMessage();
        }
    }
}

// Wissen
if (isset($_POST['wissen'])) {
    $stmt = $pdo->prepare("DELETE FROM wedstrijd WHERE editie_id = ? AND editie_toernooi_id = ? AND status = 'GEPLAND'");
    $stmt->execute([$editie_id, (int) $_POST['editie_toernooi_id']]);
    $melding = $stmt->rowCount() . ' geplande wedstrijden verwijderd.';
}

// Team
if (isset($_POST['team_maken'])) {
    $toernooi_id = (int) $_POST['editie_toernooi_id'];

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("INSERT INTO wedstrijdteam (editie_id, editie_toernooi_id, toernooi_ploeg_id, basisteam_id)
                               VALUES (?, ?, ?, ?)");
        $stmt->execute([$editie_id, $toernooi_id, $_POST['toernooi_ploeg_id'], $_POST['basisteam_id']]);
        $wedstrijdteam_id = $pdo->lastInsertId();

        // Spelers
        $stmt = $pdo->prepare("INSERT INTO wedstrijdteam_deelnemer (editie_id, editie_toernooi_id, basisteam_id, inschrijving_id, wedstrijdteam_id)
                               SELECT editie_id, ?, basisteam_id, inschrijving_id, ?
                               FROM basisteam_deelnemer WHERE editie_id = ? AND basisteam_id = ?");
        $stmt->execute([$toernooi_id, $wedstrijdteam_id, $editie_id, $_POST['basisteam_id']]);

        $pdo->commit();
        $melding = 'Team gekoppeld.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $melding = 'Koppelen mislukt: ' . $e->getMessage();
    }
}

// Verwijderen
if (isset($_POST['team_verwijderen'])) {
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("DELETE FROM wedstrijdteam_deelnemer WHERE editie_id = ? AND wedstrijdteam_id = ?");
        $stmt->execute([$editie_id, $_POST['wedstrijdteam_id']]);

        $stmt = $pdo->prepare("DELETE FROM wedstrijdteam WHERE editie_id = ? AND wedstrijdteam_id = ?");
        $stmt->execute([$editie_id, $_POST['wedstrijdteam_id']]);

        $pdo->commit();
        $melding = 'Team verwijderd.';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $melding = 'Niet mogelijk, het team zit in een wedstrijd.';
    }
}

// Wedstrijd
if (isset($_POST['wedstrijd_maken'])) {
    if ($_POST['thuis'] == $_POST['uit']) {
        $melding = 'Kies twee verschillende teams.';
    } else {
        $veld = $_POST['veld_id'] == '' ? null : $_POST['veld_id'];
        $tijd = $_POST['tijd'] == '' ? null : str_replace('T', ' ', $_POST['tijd']) . ':00';

        try {
            $stmt = $pdo->prepare("INSERT INTO wedstrijd
                (editie_id, editie_toernooi_id, thuis_wedstrijdteam_id, uit_wedstrijdteam_id, veld_id, gepland_vanaf, status, score_versie)
                VALUES (?, ?, ?, ?, ?, ?, 'GEPLAND', 0)");
            $stmt->execute([$editie_id, $_POST['editie_toernooi_id'], $_POST['thuis'], $_POST['uit'], $veld, $tijd]);
            $melding = 'Wedstrijd gepland.';
        } catch (PDOException $e) {
            $melding = 'Plannen mislukt: ' . $e->getMessage();
        }
    }
}

// Wedstrijd weg
if (isset($_POST['wedstrijd_verwijderen'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM wedstrijd WHERE editie_id = ? AND wedstrijd_id = ?");
        $stmt->execute([$editie_id, $_POST['wedstrijd_id']]);
        $melding = 'Wedstrijd verwijderd.';
    } catch (PDOException $e) {
        $melding = 'Niet mogelijk, er zijn al scores gewijzigd.';
    }
}

// Toernooien
$stmt = $pdo->prepare("SELECT et.editie_toernooi_id, tv.naam
    FROM editie_toernooi et
    JOIN toernooivorm tv ON tv.toernooivorm_id = et.toernooivorm_id
    WHERE et.editie_id = ?
    ORDER BY et.editie_toernooi_id");
$stmt->execute([$editie_id]);
$toernooien = $stmt->fetchAll();

// Basisteams
$stmt = $pdo->prepare("SELECT b.basisteam_id, b.naam, COUNT(bd.inschrijving_id) AS aantal
    FROM basisteam b
    LEFT JOIN basisteam_deelnemer bd ON bd.basisteam_id = b.basisteam_id
    WHERE b.editie_id = ?
    GROUP BY b.basisteam_id, b.naam
    ORDER BY b.basisteam_id");
$stmt->execute([$editie_id]);
$basisteams = $stmt->fetchAll();

// Ploegen
$stmt = $pdo->prepare("SELECT tp.toernooi_ploeg_id, tp.editie_toernooi_id, p.naam
    FROM toernooi_ploeg tp
    JOIN ploeg p ON p.ploeg_id = tp.ploeg_id
    JOIN editie_toernooi et ON et.editie_toernooi_id = tp.editie_toernooi_id
    WHERE et.editie_id = ?
    AND tp.toernooi_ploeg_id NOT IN (SELECT toernooi_ploeg_id FROM wedstrijdteam WHERE editie_id = ?)
    ORDER BY p.naam");
$stmt->execute([$editie_id, $editie_id]);

$ploegen = [];
foreach ($stmt->fetchAll() as $rij) {
    $ploegen[$rij['editie_toernooi_id']][] = $rij;
}

// Teams
$stmt = $pdo->prepare("SELECT wt.wedstrijdteam_id, wt.editie_toernooi_id, wt.basisteam_id,
        b.naam AS team, p.naam AS ploeg,
        (SELECT COUNT(*) FROM wedstrijdteam_deelnemer wd WHERE wd.wedstrijdteam_id = wt.wedstrijdteam_id) AS aantal
    FROM wedstrijdteam wt
    JOIN basisteam b ON b.basisteam_id = wt.basisteam_id
    JOIN toernooi_ploeg tp ON tp.toernooi_ploeg_id = wt.toernooi_ploeg_id
    JOIN ploeg p ON p.ploeg_id = tp.ploeg_id
    WHERE wt.editie_id = ?
    ORDER BY p.naam");
$stmt->execute([$editie_id]);

$teams = [];
$gebruikt = [];
foreach ($stmt->fetchAll() as $rij) {
    $teams[$rij['editie_toernooi_id']][] = $rij;
    $gebruikt[$rij['editie_toernooi_id']][] = $rij['basisteam_id'];
}

// Velden
$stmt = $pdo->prepare("SELECT veld_id, naam FROM veld WHERE editie_id = ? ORDER BY naam");
$stmt->execute([$editie_id]);
$velden = $stmt->fetchAll();

// Wedstrijden
$stmt = $pdo->prepare("SELECT w.wedstrijd_id, w.gepland_vanaf, w.status, w.score_thuis, w.score_uit,
        v.naam AS veld, tv.naam AS toernooi,
        CONCAT(pth.naam, ' (', bth.naam, ')') AS thuis,
        CONCAT(puit.naam, ' (', buit.naam, ')') AS uit
    FROM wedstrijd w
    JOIN editie_toernooi et ON et.editie_toernooi_id = w.editie_toernooi_id
    JOIN toernooivorm tv ON tv.toernooivorm_id = et.toernooivorm_id
    JOIN wedstrijdteam wth ON wth.wedstrijdteam_id = w.thuis_wedstrijdteam_id
    JOIN basisteam bth ON bth.basisteam_id = wth.basisteam_id
    JOIN toernooi_ploeg tph ON tph.toernooi_ploeg_id = wth.toernooi_ploeg_id
    JOIN ploeg pth ON pth.ploeg_id = tph.ploeg_id
    JOIN wedstrijdteam wuit ON wuit.wedstrijdteam_id = w.uit_wedstrijdteam_id
    JOIN basisteam buit ON buit.basisteam_id = wuit.basisteam_id
    JOIN toernooi_ploeg tpuit ON tpuit.toernooi_ploeg_id = wuit.toernooi_ploeg_id
    JOIN ploeg puit ON puit.ploeg_id = tpuit.ploeg_id
    LEFT JOIN veld v ON v.veld_id = w.veld_id
    WHERE w.editie_id = ?
    ORDER BY v.naam, w.gepland_vanaf");
$stmt->execute([$editie_id]);
$wedstrijden = $stmt->fetchAll();

// Genereerbaar
$genereerbaar = [];
foreach ($toernooien as $toernooi) {
    if (count($teams[$toernooi['editie_toernooi_id']] ?? []) >= 2) {
        $genereerbaar[] = $toernooi;
    }
}
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Wedstrijden</title>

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

        main form.rij-form input[type="datetime-local"] {
            width: auto !important;
            padding: 6px !important;
        }

        main form.rij-form input[type="number"] {
            width: 90px !important;
            padding: 6px !important;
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

        main p.tip {
            background: #ffffff;
            border-left: 5px solid #b3222e;
            border-radius: 6px;
            padding: 12px 16px;
            max-width: 640px;
        }
    </style>
</head>

<body>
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

    <?php include __DIR__ . '/../Includes/Navigatie.php' ?>

    <main>
        <h1>Wedstrijden</h1>

        <?php if ($melding != '') { ?>
            <p style="font-weight:bold;"><?= htmlspecialchars($melding) ?></p>
        <?php } ?>

        <?php if (count($toernooien) == 0) { ?>
            <p class="tip">
                Er is nog geen toernooi. Maak eerst een toernooi aan op de pagina
                <a href="Toernooien.php">Toernooien</a>.
            </p>
        <?php } ?>

        <?php if (count($basisteams) == 0) { ?>
            <p class="tip">
                Er zijn nog geen basisteams. Deel eerst deelnemers in op de pagina
                <a href="Indelen.php">Indelen</a>.
            </p>
        <?php } ?>

        <?php if (count($velden) == 0) { ?>
            <p class="tip">
                Er zijn nog geen velden. Voeg ze toe op de pagina
                <a href="Toernooien.php">Toernooien</a>.
            </p>
        <?php } ?>

        <?php if (count($genereerbaar) > 0) { ?>
            <h2>Wedstrijden genereren</h2>

            <form class="rij-form" action="Wedstrijden.php" method="post">
                <label for="gen_toernooi">Toernooi</label>
                <select id="gen_toernooi" name="editie_toernooi_id">
                    <?php foreach ($genereerbaar as $toernooi) { ?>
                        <option value="<?= $toernooi['editie_toernooi_id'] ?>">
                            <?= htmlspecialchars($toernooi['naam']) ?>
                            (<?= count($teams[$toernooi['editie_toernooi_id']]) ?> teams)
                        </option>
                    <?php } ?>
                </select>

                <label for="gen_start">Start</label>
                <input type="datetime-local" id="gen_start" name="start" required>

                <label for="gen_duur">Minuten per wedstrijd</label>
                <input type="number" id="gen_duur" name="duur" value="10" min="1" required>

                <button type="submit" name="genereren">Genereer</button>
                <button type="submit" name="wissen" formnovalidate
                    onclick="return confirm('Alle geplande wedstrijden van dit toernooi verwijderen?');">
                    Geplande wissen
                </button>
            </form>
        <?php } ?>

        <?php foreach ($toernooien as $toernooi) {
            $id = $toernooi['editie_toernooi_id'];
            $lijst = $teams[$id] ?? [];
            $vrijePloegen = $ploegen[$id] ?? [];
            $bezet = $gebruikt[$id] ?? [];

            // Vrije basisteams
            $vrijeTeams = 0;
            foreach ($basisteams as $b) {
                if ($b['aantal'] > 0 && !in_array($b['basisteam_id'], $bezet)) {
                    $vrijeTeams++;
                }
            }
        ?>
            <h2><?= htmlspecialchars($toernooi['naam']) ?></h2>

            <?php if (count($lijst) == 0 && count($vrijePloegen) == 0) { ?>
                <p class="tip">
                    Aan dit toernooi zijn nog geen ploegen gekoppeld. Doe dat op de pagina
                    <a href="Toernooien.php">Toernooien</a>.
                </p>
            <?php } ?>

            <?php if (count($vrijePloegen) > 0 && $vrijeTeams > 0) { ?>
                <form class="rij-form" action="Wedstrijden.php" method="post"
                    onsubmit="return confirm('Basisteams willekeurig aan de vrije ploegen koppelen?');">
                    <input type="hidden" name="editie_toernooi_id" value="<?= $id ?>">
                    <button type="submit" name="auto_koppelen">Automatisch koppelen</button>
                    <span><?= $vrijeTeams ?> basisteams, <?= count($vrijePloegen) ?> vrije ploegen</span>
                </form>
            <?php } ?>

            <table>
                <thead>
                    <tr>
                        <th>Ploeg</th>
                        <th>Basisteam</th>
                        <th>Spelers</th>
                        <th>Verwijderen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lijst as $team) { ?>
                        <tr>
                            <td><?= htmlspecialchars($team['ploeg']) ?></td>
                            <td><?= htmlspecialchars($team['team']) ?></td>
                            <td><?= $team['aantal'] ?></td>
                            <td>
                                <form class="rij-form" action="Wedstrijden.php" method="post"
                                    onsubmit="return confirm('Team verwijderen?');">
                                    <input type="hidden" name="wedstrijdteam_id" value="<?= $team['wedstrijdteam_id'] ?>">
                                    <button type="submit" name="team_verwijderen">Verwijderen</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>

            <?php if (count($vrijePloegen) > 0 && count($basisteams) > 0) { ?>
                <form class="rij-form" action="Wedstrijden.php" method="post">
                    <input type="hidden" name="editie_toernooi_id" value="<?= $id ?>">

                    <label>Basisteam</label>
                    <select name="basisteam_id" required>
                        <?php foreach ($basisteams as $b) {
                            if (in_array($b['basisteam_id'], $bezet)) {
                                continue;
                            }
                        ?>
                            <option value="<?= $b['basisteam_id'] ?>">
                                <?= htmlspecialchars($b['naam']) ?> (<?= $b['aantal'] ?>)
                            </option>
                        <?php } ?>
                    </select>

                    <label>wordt</label>
                    <select name="toernooi_ploeg_id" required>
                        <?php foreach ($vrijePloegen as $p) { ?>
                            <option value="<?= $p['toernooi_ploeg_id'] ?>"><?= htmlspecialchars($p['naam']) ?></option>
                        <?php } ?>
                    </select>

                    <button type="submit" name="team_maken">Koppelen</button>
                </form>
            <?php } ?>

            <?php if (count($lijst) == 1) { ?>
                <p class="tip">Koppel minstens twee teams om een wedstrijd te kunnen plannen.</p>
            <?php } ?>

            <?php if (count($lijst) >= 2) { ?>
                <form class="rij-form" action="Wedstrijden.php" method="post">
                    <input type="hidden" name="editie_toernooi_id" value="<?= $id ?>">

                    <label>Wedstrijd</label>
                    <select name="thuis" required>
                        <?php foreach ($lijst as $team) { ?>
                            <option value="<?= $team['wedstrijdteam_id'] ?>"><?= htmlspecialchars($team['ploeg']) ?></option>
                        <?php } ?>
                    </select>

                    <label>tegen</label>
                    <select name="uit" required>
                        <?php foreach ($lijst as $team) { ?>
                            <option value="<?= $team['wedstrijdteam_id'] ?>"><?= htmlspecialchars($team['ploeg']) ?></option>
                        <?php } ?>
                    </select>

                    <label>op</label>
                    <select name="veld_id">
                        <option value="">Geen veld</option>
                        <?php foreach ($velden as $veld) { ?>
                            <option value="<?= $veld['veld_id'] ?>"><?= htmlspecialchars($veld['naam']) ?></option>
                        <?php } ?>  
                    </select>

                    <input type="datetime-local" name="tijd">

                    <button type="submit" name="wedstrijd_maken">Plannen</button>
                </form>
            <?php } ?>
        <?php } ?>

        <h2>Planning per veld</h2>

        <table>
            <thead>
                <tr>
                    <th>Veld</th>
                    <th>Tijd</th>
                    <th>Toernooi</th>
                    <th>Thuis</th>
                    <th>Uit</th>
                    <th>Score</th>
                    <th>Status</th>
                    <th>Verwijderen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($wedstrijden as $w) { ?>
                    <tr>
                        <td><?= htmlspecialchars($w['veld'] ?? '-') ?></td>
                        <td><?= $w['gepland_vanaf'] ? date('d-m H:i', strtotime($w['gepland_vanaf'])) : '-' ?></td>
                        <td><?= htmlspecialchars($w['toernooi']) ?></td>
                        <td><?= htmlspecialchars($w['thuis']) ?></td>
                        <td><?= htmlspecialchars($w['uit']) ?></td>
                        <td><?= $w['score_thuis'] !== null ? $w['score_thuis'] . ' - ' . $w['score_uit'] : '-' ?></td>
                        <td><?= htmlspecialchars([
                            'GEPLAND' => 'Gepland',
                            'LIVE' => 'Gestart',
                            'AFGEROND' => 'Afgerond',
                            'GEANNULEERD' => 'Geannuleerd',
                        ][$w['status']] ?? $w['status'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <form class="rij-form" action="Wedstrijden.php" method="post"
                                onsubmit="return confirm('Wedstrijd verwijderen?');">
                                <input type="hidden" name="wedstrijd_id" value="<?= $w['wedstrijd_id'] ?>">
                                <button type="submit" name="wedstrijd_verwijderen">Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </main>
</body>
</html>