<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { controleerCsrf(); }

// Verbinding
require_once '../Database/Connection.php';

// Editie
$editie = $pdo->query("SELECT editie_id FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();
$editie_id = $editie['editie_id'];

// Knop
function knop($id, $versie, $veld_id, $actie, $kant, $tekst)
{
    echo '<form class="rij-form" action="Scores.php" method="post">';
    echo '<input type="hidden" name="wedstrijd_id" value="' . $id . '">';
    echo '<input type="hidden" name="versie" value="' . $versie . '">';
    echo '<input type="hidden" name="veld_id" value="' . $veld_id . '">';
    echo '<input type="hidden" name="actie" value="' . $actie . '">';
    echo '<input type="hidden" name="kant" value="' . $kant . '">';
    echo '<button type="submit">' . $tekst . '</button>';
    echo '</form>';
}

// Actie
if (isset($_POST['actie'])) {
    $id = (int) $_POST['wedstrijd_id'];
    $versie = (int) $_POST['versie'];
    $actie = $_POST['actie'];
    $kolom = ($_POST['kant'] ?? '') == 'thuis' ? 'score_thuis' : 'score_uit';
    $code = 'fout';
    $sql = '';
    $opmerking = '';

    if ($actie == 'start') {
        $sql = "UPDATE wedstrijd SET status = 'LIVE', gestart_op = NOW(), score_thuis = 0, score_uit = 0,
                score_versie = score_versie + 1
                WHERE wedstrijd_id = ? AND editie_id = ? AND status = 'GEPLAND' AND score_versie = ?";
        $opmerking = 'Gestart';
    } elseif ($actie == 'plus') {
        $sql = "UPDATE wedstrijd SET $kolom = $kolom + 1, score_versie = score_versie + 1
                WHERE wedstrijd_id = ? AND editie_id = ? AND status = 'LIVE' AND score_versie = ?";
        $opmerking = ($kolom == 'score_thuis' ? 'Thuis' : 'Uit') . ' +1';
    } elseif ($actie == 'min') {
        $sql = "UPDATE wedstrijd SET $kolom = $kolom - 1, score_versie = score_versie + 1
                WHERE wedstrijd_id = ? AND editie_id = ? AND status = 'LIVE' AND score_versie = ? AND $kolom > 0";
        $opmerking = ($kolom == 'score_thuis' ? 'Thuis' : 'Uit') . ' -1';
    } elseif ($actie == 'afronden') {
        $sql = "UPDATE wedstrijd SET status = 'AFGEROND', afgerond_op = NOW(), score_versie = score_versie + 1
                WHERE wedstrijd_id = ? AND editie_id = ? AND status = 'LIVE' AND score_versie = ?";
        $opmerking = 'Afgerond';
    } elseif ($actie == 'annuleren') {
        $sql = "UPDATE wedstrijd SET status = 'GEANNULEERD', score_versie = score_versie + 1
                WHERE wedstrijd_id = ? AND editie_id = ? AND status IN ('GEPLAND', 'LIVE') AND score_versie = ?";
        $opmerking = 'Geannuleerd';
    }

    if ($sql != '') {
        try {
            // Transactie
            $pdo->beginTransaction();

            $stmt = $pdo->prepare($sql);
            $stmt->execute([$id, $editie_id, $versie]);

            if ($stmt->rowCount() == 0) {
                // Verouderd
                $pdo->rollBack();
                $code = 'versie';
            } else {
                // Scores
                $stmt = $pdo->prepare("SELECT score_thuis, score_uit FROM wedstrijd WHERE wedstrijd_id = ?");
                $stmt->execute([$id]);
                $score = $stmt->fetch();

                // Logboek
                $stmt = $pdo->prepare("INSERT INTO score_wijziging
                    (wedstrijd_id, gewijzigd_op, score_thuis_na, score_uit_na, bron, account_id, opmerking)
                    VALUES (?, NOW(6), ?, ?, 'APP', NULL, ?)");
                $stmt->execute([$id, $score['score_thuis'] ?? 0, $score['score_uit'] ?? 0, $opmerking]);

                $pdo->commit();
                $code = 'ok';
            }
        } catch (PDOException $e) {
            $pdo->rollBack();
            $code = 'fout';
        }
    }

    // Terug
    header('Location: Scores.php?veld_id=' . (int) $_POST['veld_id'] . '&m=' . $code);
    exit;
}

// Meldingen
$meldingen = [
    'ok'     => 'Opgeslagen.',
    'versie' => 'Iemand was je voor of de status is veranderd. Bekijk de nieuwe stand.',
    'fout'   => 'Er ging iets mis.',
];
$melding = $meldingen[$_GET['m'] ?? ''] ?? '';

// Velden
$stmt = $pdo->prepare("SELECT veld_id, naam FROM veld WHERE editie_id = ? ORDER BY naam");
$stmt->execute([$editie_id]);
$velden = $stmt->fetchAll();

// Gekozen
if (isset($_GET['veld_id'])) {
    $veld_id = (int) $_GET['veld_id'];
} else {
    $veld_id = count($velden) > 0 ? $velden[0]['veld_id'] : 0;
}

// Voorwaarde
if ($veld_id == 0) {
    $voorwaarde = "w.veld_id IS NULL";
    $params = [$editie_id];
} else {
    $voorwaarde = "w.veld_id = ?";
    $params = [$editie_id, $veld_id];
}

// Wedstrijden
$stmt = $pdo->prepare("SELECT w.wedstrijd_id, w.gepland_vanaf, w.status, w.score_thuis, w.score_uit, w.score_versie,
        tv.naam AS toernooi,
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
    WHERE w.editie_id = ? AND $voorwaarde
    ORDER BY w.gepland_vanaf, w.wedstrijd_id");
$stmt->execute($params);
$wedstrijden = $stmt->fetchAll();

// Geschiedenis
$stmt = $pdo->prepare("SELECT sw.wedstrijd_id, sw.gewijzigd_op, sw.score_thuis_na, sw.score_uit_na, sw.opmerking
    FROM score_wijziging sw
    JOIN wedstrijd w ON w.wedstrijd_id = sw.wedstrijd_id
    WHERE w.editie_id = ? AND $voorwaarde
    ORDER BY sw.gewijzigd_op DESC");
$stmt->execute($params);

$geschiedenis = [];
foreach ($stmt->fetchAll() as $rij) {
    $geschiedenis[$rij['wedstrijd_id']][] = $rij;
}
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Scores</title>

    <!-- Formulieren -->
    <style>
        main form.rij-form {
            display: inline-flex !important;
            flex-direction: row !important;
            align-items: center !important;
            gap: 6px !important;
            width: auto !important;
            max-width: none !important;
            margin: 0 !important;
        }

        main form.veld-form {
            display: flex !important;
            flex-direction: row !important;
            align-items: center !important;
            gap: 10px !important;
            width: auto !important;
            max-width: none !important;
            margin: 14px 0 20px 0 !important;
        }

        main form.veld-form select {
            width: auto !important;
            margin: 0 !important;
            padding: 6px !important;
        }

        main form.veld-form label {
            margin: 0 !important;
        }

        main form.rij-form button {
            padding: 8px 14px !important;
            font-size: 12px !important;
        }

        main td.score {
            white-space: nowrap;
            font-size: 18px;
            font-weight: bold;
        }

        main td.score span {
            display: inline-block;
            min-width: 26px;
            text-align: center;
        }

        main details {
            margin-top: 8px;
            font-size: 12px;
        }

        main details summary {
            cursor: pointer;
        }
    </style>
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
            <h1>Scores</h1>

            <?php if ($melding != '') { ?>
                <p style="font-weight:bold;"><?= htmlspecialchars($melding) ?></p>
            <?php } ?>

            <form class="veld-form" action="Scores.php" method="get">
                <label for="veld_id">Veld</label>
                <select id="veld_id" name="veld_id" onchange="this.form.submit()">
                    <?php foreach ($velden as $veld) { ?>
                        <option value="<?= $veld['veld_id'] ?>" <?= $veld['veld_id'] == $veld_id ? 'selected' : '' ?>>
                            <?= htmlspecialchars($veld['naam']) ?>
                        </option>
                    <?php } ?>
                    <option value="0" <?= $veld_id == 0 ? 'selected' : '' ?>>Geen veld</option>
                </select>
            </form>

            <?php if (count($wedstrijden) == 0) { ?>
                <p>Geen wedstrijden op dit veld. Plan ze op de pagina <a href="Wedstrijden.php">Wedstrijden</a>.</p>
            <?php } else { ?>
                <table>
                    <thead>
                        <tr>
                            <th>Tijd</th>
                            <th>Toernooi</th>
                            <th>Thuis</th>
                            <th>Score</th>
                            <th>Uit</th>
                            <th>Status</th>
                            <th>Acties</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($wedstrijden as $w) {
                            $id = $w['wedstrijd_id'];
                            $versie = $w['score_versie'];
                            $status = $w['status'];
                        ?>
                            <tr>
                                <td><?= $w['gepland_vanaf'] ? date('d-m H:i', strtotime($w['gepland_vanaf'])) : '-' ?></td>
                                <td><?= htmlspecialchars($w['toernooi']) ?></td>
                                <td><?= htmlspecialchars($w['thuis']) ?></td>

                                <td class="score">
                                    <?php if ($status == 'LIVE') {
                                        knop($id, $versie, $veld_id, 'min', 'thuis', '-');
                                        echo '<span>' . $w['score_thuis'] . '</span>';
                                        knop($id, $versie, $veld_id, 'plus', 'thuis', '+');
                                        echo ' : ';
                                        knop($id, $versie, $veld_id, 'min', 'uit', '-');
                                        echo '<span>' . $w['score_uit'] . '</span>';
                                        knop($id, $versie, $veld_id, 'plus', 'uit', '+');
                                    } elseif ($w['score_thuis'] !== null) {
                                        echo '<span>' . $w['score_thuis'] . '</span> : <span>' . $w['score_uit'] . '</span>';
                                    } else {
                                        echo '-';
                                    } ?>
                                </td>
                                <td><?= htmlspecialchars($w['uit']) ?></td>
                                <td><?= $status ?></td>
                                <td>
                                    <?php
                                    if ($status == 'GEPLAND') {
                                        knop($id, $versie, $veld_id, 'start', '', 'Start');
                                        knop($id, $versie, $veld_id, 'annuleren', '', 'Annuleren');
                                    } elseif ($status == 'LIVE') {
                                        knop($id, $versie, $veld_id, 'afronden', '', 'Afronden');
                                        knop($id, $versie, $veld_id, 'annuleren', '', 'Annuleren');
                                    }
                                    ?>

                                    <?php if (isset($geschiedenis[$id])) { ?>
                                        <details>
                                            <summary>Geschiedenis</summary>
                                            <?php foreach (array_slice($geschiedenis[$id], 0, 10) as $g) { ?>
                                                <div>
                                                    <?= date('H:i:s', strtotime($g['gewijzigd_op'])) ?>
                                                    - <?= $g['score_thuis_na'] ?>:<?= $g['score_uit_na'] ?>
                                                    (<?= htmlspecialchars($g['opmerking']) ?>)
                                                </div>
                                            <?php } ?>
                                        </details>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </main>
    </body>

</html>