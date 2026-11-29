<?php
// Verbinding
require_once '../Database/Connection.php';

$melding = '';

// Editie
$editie = $pdo->query("SELECT editie_id FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
$editie_id = $editie['editie_id'];

// Toernooi
if (isset($_POST['toernooi_maken'])) {
    $stmt = $pdo->prepare("SELECT soort_ploeg FROM toernooivorm WHERE toernooivorm_id = ?");
    $stmt->execute([$_POST['toernooivorm_id']]);
    $vorm = $stmt->fetch();

    if (!$vorm) {
        $melding = 'Kies een vorm.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO editie_toernooi (editie_id, toernooivorm_id, soort_ploeg, deelnemers_per_wedstrijdteam)
                                   VALUES (?, ?, ?, ?)");
            $stmt->execute([$editie_id, $_POST['toernooivorm_id'], $vorm['soort_ploeg'], (int) $_POST['per_team']]);
            $melding = 'Toernooi aangemaakt.';
        } catch (PDOException $e) {
            $melding = 'Toernooi aanmaken mislukt.';
        }
    }
}

// Ploeg
if (isset($_POST['ploeg_maken'])) {
    $naam = trim($_POST['naam']);

    if ($naam == '') {
        $melding = 'Vul een naam in.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO ploeg (soort, naam) VALUES (?, ?)");
            $stmt->execute([$_POST['soort'], $naam]);
            $melding = 'Ploeg toegevoegd.';
        } catch (PDOException $e) {
            $melding = 'Ploeg bestaat al of is ongeldig.';
        }
    }
}

// Koppelen
if (isset($_POST['ploeg_koppelen'])) {
    $stmt = $pdo->prepare("SELECT soort_ploeg FROM editie_toernooi WHERE editie_toernooi_id = ? AND editie_id = ?");
    $stmt->execute([$_POST['editie_toernooi_id'], $editie_id]);
    $toernooi = $stmt->fetch();

    if ($toernooi) {
        try {
            $stmt = $pdo->prepare("INSERT INTO toernooi_ploeg (editie_toernooi_id, ploeg_id, soort_ploeg) VALUES (?, ?, ?)");
            $stmt->execute([$_POST['editie_toernooi_id'], $_POST['ploeg_id'], $toernooi['soort_ploeg']]);
            $melding = 'Ploeg gekoppeld.';
        } catch (PDOException $e) {
            $melding = 'Koppelen mislukt, controleer de soort ploeg.';
        }
    }
}

// Ontkoppelen
if (isset($_POST['ploeg_ontkoppelen'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM toernooi_ploeg WHERE toernooi_ploeg_id = ?");
        $stmt->execute([$_POST['toernooi_ploeg_id']]);
        $melding = 'Ploeg losgekoppeld.';
    } catch (PDOException $e) {
        $melding = 'Niet mogelijk, de ploeg wordt nog gebruikt.';
    }
}

// Veld
if (isset($_POST['veld_maken'])) {
    $naam = trim($_POST['veld_naam']);

    if ($naam == '') {
        $melding = 'Vul een veldnaam in.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO veld (editie_id, naam) VALUES (?, ?)");
            $stmt->execute([$editie_id, $naam]);
            $melding = 'Veld toegevoegd.';
        } catch (PDOException $e) {
            $melding = 'Veld bestaat al.';
        }
    }
}

// Verwijderen
if (isset($_POST['veld_verwijderen'])) {
    try {
        $stmt = $pdo->prepare("DELETE FROM veld WHERE veld_id = ? AND editie_id = ?");
        $stmt->execute([$_POST['veld_id'], $editie_id]);
        $melding = 'Veld verwijderd.';
    } catch (PDOException $e) {
        $melding = 'Niet mogelijk, het veld wordt nog gebruikt.';
    }
}

// Vormen
$vormen = $pdo->query("SELECT toernooivorm_id, naam, soort_ploeg FROM toernooivorm ORDER BY naam")->fetchAll();

// Ploegen
$ploegen = $pdo->query("SELECT ploeg_id, naam, soort FROM ploeg ORDER BY naam")->fetchAll();

// Toernooien
$stmt = $pdo->prepare("SELECT et.editie_toernooi_id, et.soort_ploeg, et.deelnemers_per_wedstrijdteam, tv.naam
    FROM editie_toernooi et
    JOIN toernooivorm tv ON tv.toernooivorm_id = et.toernooivorm_id
    WHERE et.editie_id = ?
    ORDER BY et.editie_toernooi_id");
$stmt->execute([$editie_id]);
$toernooien = $stmt->fetchAll();

// Gekoppeld
$stmt = $pdo->prepare("SELECT tp.toernooi_ploeg_id, tp.editie_toernooi_id, tp.ploeg_id, p.naam
    FROM toernooi_ploeg tp
    JOIN ploeg p ON p.ploeg_id = tp.ploeg_id
    JOIN editie_toernooi et ON et.editie_toernooi_id = tp.editie_toernooi_id
    WHERE et.editie_id = ?
    ORDER BY p.naam");
$stmt->execute([$editie_id]);

$gekoppeld = [];
foreach ($stmt->fetchAll() as $rij) {
    $gekoppeld[$rij['editie_toernooi_id']][] = $rij;
}

// Velden
$stmt = $pdo->prepare("SELECT veld_id, naam FROM veld WHERE editie_id = ? ORDER BY naam");
$stmt->execute([$editie_id]);
$velden = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Toernooien</title>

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

        main form.rij-form input[type="text"] {
            width: 220px !important;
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
    </style>
</head>

<body>
    <?php include('../Includes/Navigatie.php') ?>

    <main>
        <h1>Toernooien</h1>

        <?php if ($melding != '') { ?>
            <p style="font-weight:bold;"><?= htmlspecialchars($melding) ?></p>
        <?php } ?>

        <h2>Nieuw toernooi</h2>

        <form class="rij-form" action="Toernooien.php" method="post">
            <label for="toernooivorm_id">Vorm</label>
            <select id="toernooivorm_id" name="toernooivorm_id" required>
                <?php foreach ($vormen as $vorm) { ?>
                    <option value="<?= $vorm['toernooivorm_id'] ?>">
                        <?= htmlspecialchars($vorm['naam']) ?> (<?= $vorm['soort_ploeg'] ?>)
                    </option>
                <?php } ?>
            </select>

            <label for="per_team">Deelnemers per wedstrijdteam</label>
            <input type="number" id="per_team" name="per_team" value="8" min="1" required>

            <button type="submit" name="toernooi_maken">Aanmaken</button>
        </form>

        <h2>Nieuwe ploeg</h2>

        <form class="rij-form" action="Toernooien.php" method="post">
            <label for="naam">Naam</label>
            <input type="text" id="naam" name="naam" required>

            <select name="soort">
                <option value="LAND">Land</option>
                <option value="CLUB">Club</option>
            </select>

            <button type="submit" name="ploeg_maken">Toevoegen</button>
        </form>

        <?php foreach ($toernooien as $toernooi) {
            $id = $toernooi['editie_toernooi_id'];
            $lijst = $gekoppeld[$id] ?? [];

            // Gebruikt
            $gebruikt = [];
            foreach ($lijst as $rij) {
                $gebruikt[] = $rij['ploeg_id'];
            }
        ?>
            <h2><?= htmlspecialchars($toernooi['naam']) ?> (<?= $toernooi['soort_ploeg'] ?>, <?= $toernooi['deelnemers_per_wedstrijdteam'] ?> per wedstrijdteam)</h2>

            <table>
                <thead>
                    <tr>
                        <th>Ploeg</th>
                        <th>Loskoppelen</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lijst as $rij) { ?>
                        <tr>
                            <td><?= htmlspecialchars($rij['naam']) ?></td>
                            <td>
                                <form class="rij-form" action="Toernooien.php" method="post"
                                    onsubmit="return confirm('Ploeg loskoppelen?');">
                                    <input type="hidden" name="toernooi_ploeg_id" value="<?= $rij['toernooi_ploeg_id'] ?>">
                                    <button type="submit" name="ploeg_ontkoppelen">Loskoppelen</button>
                                </form>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>

            <form class="rij-form" action="Toernooien.php" method="post">
                <input type="hidden" name="editie_toernooi_id" value="<?= $id ?>">
                <select name="ploeg_id" required>
                    <?php foreach ($ploegen as $ploeg) {
                        if ($ploeg['soort'] != $toernooi['soort_ploeg'] || in_array($ploeg['ploeg_id'], $gebruikt)) {
                            continue;
                        }
                    ?>
                        <option value="<?= $ploeg['ploeg_id'] ?>"><?= htmlspecialchars($ploeg['naam']) ?></option>
                    <?php } ?>
                </select>
                <button type="submit" name="ploeg_koppelen">Ploeg koppelen</button>
            </form>
        <?php } ?>

        <h2>Velden</h2>

        <table>
            <thead>
                <tr>
                    <th>Veld</th>
                    <th>Verwijderen</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($velden as $veld) { ?>
                    <tr>
                        <td><?= htmlspecialchars($veld['naam']) ?></td>
                        <td>
                            <form class="rij-form" action="Toernooien.php" method="post"
                                onsubmit="return confirm('Veld verwijderen?');">
                                <input type="hidden" name="veld_id" value="<?= $veld['veld_id'] ?>">
                                <button type="submit" name="veld_verwijderen">Verwijderen</button>
                            </form>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>

        <form class="rij-form" action="Toernooien.php" method="post">
            <label for="veld_naam">Nieuw veld</label>
            <input type="text" id="veld_naam" name="veld_naam" placeholder="Veld 1" required>
            <button type="submit" name="veld_maken">Toevoegen</button>
        </form>
    </main>

</body>
</html>