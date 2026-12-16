
<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistBeheerToegang();

// Databaseverbinding
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Includes/Edities.php';

// CSRF-controle
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();
}

// Laatste editie ophalen
$editie = haalGeselecteerdeEditie($pdo);
if (!$editie) {
    exit('Er is nog geen editie aangemaakt.');
}
$editie_id = (int) $editie['editie_id'];

// Knoppen maken
function knop($id, $versie, $veld_id, $actie, $kant, $tekst)
{
    echo '<form class="rij-form" action="Scores.php" method="post">';

    csrfVeld();

    echo '<input type="hidden" name="wedstrijd_id" value="' . (int) $id . '">';
    echo '<input type="hidden" name="versie" value="' . (int) $versie . '">';
    echo '<input type="hidden" name="veld_id" value="' . (int) $veld_id . '">';
    echo '<input type="hidden" name="actie" value="' . htmlspecialchars($actie, ENT_QUOTES, 'UTF-8') . '">';
    echo '<input type="hidden" name="kant" value="' . htmlspecialchars($kant, ENT_QUOTES, 'UTF-8') . '">';

    echo '<button type="submit">' . htmlspecialchars($tekst, ENT_QUOTES, 'UTF-8') . '</button>';

    echo '</form>';
}

// Acties verwerken
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actie'])) {

    $id = (int) ($_POST['wedstrijd_id'] ?? 0);
    $versie = (int) ($_POST['versie'] ?? 0);
    $veld_id_post = (int) ($_POST['veld_id'] ?? 0);

    $actie = $_POST['actie'] ?? '';
    $kant = $_POST['kant'] ?? '';

    $account_id = (int) ($_SESSION['account_id'] ?? 0);

    $code = 'fout';
    $sql = '';
    $opmerking = '';

    // Alleen toegestane scorekolommen.
    $kolom = $kant === 'thuis' ? 'score_thuis' : 'score_uit';

    /*
     * ANNULEREN
     *
     * Dit staat apart van de andere acties.
     * Een wedstrijd mag zowel GEPLAND als LIVE geannuleerd worden.
     *
     * Er wordt bewust geen score_versie gecontroleerd:
     * een scorewijziging mag annuleren niet blokkeren.
     */
    if ($actie === 'annuleren') {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                UPDATE wedstrijd
                SET status = 'GEANNULEERD',
                    score_versie = score_versie + 1
                WHERE wedstrijd_id = ?
                  AND editie_id = ?
                  AND status IN ('GEPLAND', 'LIVE')
            ");

            $stmt->execute([
                $id,
                $editie_id
            ]);

            if ($stmt->rowCount() > 0) {

                // Scores ophalen voordat de transactie wordt afgesloten.
                $stmt = $pdo->prepare("
                    SELECT score_thuis, score_uit
                    FROM wedstrijd
                    WHERE wedstrijd_id = ?
                      AND editie_id = ?
                ");

                $stmt->execute([
                    $id,
                    $editie_id
                ]);

                $score = $stmt->fetch(PDO::FETCH_ASSOC);

                // Annulering definitief opslaan.
                $pdo->commit();

                $code = 'ok';

                // Geschiedenis apart opslaan.
                // Een fout hierin draait de annulering niet terug.
                try {

                    $stmt = $pdo->prepare("
                        INSERT INTO score_wijziging
                        (
                            wedstrijd_id,
                            gewijzigd_op,
                            score_thuis_na,
                            score_uit_na,
                            bron,
                            account_id,
                            opmerking
                        )
                        VALUES (?, NOW(6), ?, ?, 'APP', ?, 'Geannuleerd')
                    ");

                    $stmt->execute([
                        $id,
                        $score['score_thuis'] ?? 0,
                        $score['score_uit'] ?? 0,
                        $account_id > 0 ? $account_id : null
                    ]);

                } catch (Throwable $e) {

                    error_log(
                        'Geschiedenis annulering: ' . $e->getMessage()
                    );
                }

            } else {

                $pdo->rollBack();
                $code = 'versie';
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Annuleren wedstrijd: ' . $e->getMessage()
            );

            $code = 'fout';
        }

        header(
            'Location: Scores.php?veld_id=' .
            $veld_id_post .
            '&m=' . $code
        );

        exit;
    }

    // WEDSTRIJD STARTEN
    if ($actie === 'start') {

        $sql = "
            UPDATE wedstrijd
            SET status = 'LIVE',
                gestart_op = NOW(),
                score_thuis = 0,
                score_uit = 0,
                score_versie = score_versie + 1
            WHERE wedstrijd_id = ?
              AND editie_id = ?
              AND status = 'GEPLAND'
              AND score_versie = ?
        ";

        $opmerking = 'Gestart';

    // SCORE VERHOGEN
    } elseif ($actie === 'plus' && in_array($kant, ['thuis', 'uit'], true)) {

        $sql = "
            UPDATE wedstrijd
            SET $kolom = $kolom + 1,
                score_versie = score_versie + 1
            WHERE wedstrijd_id = ?
              AND editie_id = ?
              AND status = 'LIVE'
              AND score_versie = ?
        ";

        $opmerking = ($kant === 'thuis' ? 'Thuis' : 'Uit') . ' +1';

    // SCORE VERLAGEN
    } elseif ($actie === 'min' && in_array($kant, ['thuis', 'uit'], true)) {

        $sql = "
            UPDATE wedstrijd
            SET $kolom = $kolom - 1,
                score_versie = score_versie + 1
            WHERE wedstrijd_id = ?
              AND editie_id = ?
              AND status = 'LIVE'
              AND score_versie = ?
              AND $kolom > 0
        ";

        $opmerking = ($kant === 'thuis' ? 'Thuis' : 'Uit') . ' -1';

    // WEDSTRIJD AFRONDEN
    } elseif ($actie === 'afronden') {

        $sql = "
            UPDATE wedstrijd
            SET status = 'AFGEROND',
                afgerond_op = NOW(),
                score_versie = score_versie + 1
            WHERE wedstrijd_id = ?
              AND editie_id = ?
              AND status = 'LIVE'
              AND score_versie = ?
        ";

        $opmerking = 'Afgerond';
    }

    // Andere acties uitvoeren
    if ($sql !== '') {

        try {

            $pdo->beginTransaction();

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                $id,
                $editie_id,
                $versie
            ]);

            if ($stmt->rowCount() === 0) {

                $pdo->rollBack();
                $code = 'versie';

            } else {

                // Nieuwe score ophalen.
                $stmt = $pdo->prepare("
                    SELECT score_thuis, score_uit
                    FROM wedstrijd
                    WHERE wedstrijd_id = ?
                      AND editie_id = ?
                ");

                $stmt->execute([
                    $id,
                    $editie_id
                ]);

                $score = $stmt->fetch(PDO::FETCH_ASSOC);

                // Actie definitief opslaan.
                $pdo->commit();

                $code = 'ok';

                // Geschiedenis apart opslaan.
                try {

                    $stmt = $pdo->prepare("
                        INSERT INTO score_wijziging
                        (
                            wedstrijd_id,
                            gewijzigd_op,
                            score_thuis_na,
                            score_uit_na,
                            bron,
                            account_id,
                            opmerking
                        )
                        VALUES (?, NOW(6), ?, ?, 'APP', ?, ?)
                    ");

                    $stmt->execute([
                        $id,
                        $score['score_thuis'] ?? 0,
                        $score['score_uit'] ?? 0,
                        $account_id > 0 ? $account_id : null,
                        $opmerking
                    ]);

                } catch (Throwable $e) {

                    error_log(
                        'Geschiedenis score: ' . $e->getMessage()
                    );
                }
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log(
                'Scores actie: ' . $e->getMessage()
            );

            $code = 'fout';
        }
    }

    header(
        'Location: Scores.php?veld_id=' .
        $veld_id_post .
        '&m=' . $code
    );

    exit;
}

// Meldingen
$meldingen = [
    'ok' => 'De actie is succesvol opgeslagen.',
    'versie' => 'De wedstrijd is ondertussen gewijzigd. Vernieuw de pagina.',
    'fout' => 'Er is iets misgegaan bij het opslaan. Controleer de PHP-foutlog.'
];

$melding = $meldingen[$_GET['m'] ?? ''] ?? '';

// Velden ophalen
$stmt = $pdo->prepare("
    SELECT veld_id, naam
    FROM veld
    WHERE editie_id = ?
    ORDER BY naam
");

$stmt->execute([$editie_id]);

$velden = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Gekozen veld
if (isset($_GET['veld_id'])) {

    $veld_id = (int) $_GET['veld_id'];

} else {

    $veld_id = count($velden) > 0
        ? (int) $velden[0]['veld_id']
        : 0;
}

// Veldvoorwaarde
if ($veld_id === 0) {

    $voorwaarde = "w.veld_id IS NULL";
    $params = [$editie_id];

} else {

    $voorwaarde = "w.veld_id = ?";
    $params = [$editie_id, $veld_id];
}

// Wedstrijden ophalen
$stmt = $pdo->prepare("
    SELECT
        w.wedstrijd_id,
        w.gepland_vanaf,
        w.status,
        w.score_thuis,
        w.score_uit,
        w.score_versie,

        tv.naam AS toernooi,

        CONCAT(pth.naam, ' (', bth.naam, ')') AS thuis,
        CONCAT(puit.naam, ' (', buit.naam, ')') AS uit

    FROM wedstrijd w

    JOIN editie_toernooi et
        ON et.editie_toernooi_id = w.editie_toernooi_id

    JOIN toernooivorm tv
        ON tv.toernooivorm_id = et.toernooivorm_id

    JOIN wedstrijdteam wth
        ON wth.wedstrijdteam_id = w.thuis_wedstrijdteam_id

    JOIN basisteam bth
        ON bth.basisteam_id = wth.basisteam_id

    JOIN toernooi_ploeg tph
        ON tph.toernooi_ploeg_id = wth.toernooi_ploeg_id

    JOIN ploeg pth
        ON pth.ploeg_id = tph.ploeg_id

    JOIN wedstrijdteam wuit
        ON wuit.wedstrijdteam_id = w.uit_wedstrijdteam_id

    JOIN basisteam buit
        ON buit.basisteam_id = wuit.basisteam_id

    JOIN toernooi_ploeg tpuit
        ON tpuit.toernooi_ploeg_id = wuit.toernooi_ploeg_id

    JOIN ploeg puit
        ON puit.ploeg_id = tpuit.ploeg_id

    WHERE w.editie_id = ?
      AND $voorwaarde

    ORDER BY w.gepland_vanaf, w.wedstrijd_id
");

$stmt->execute($params);
$wedstrijden = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Geschiedenis ophalen
$stmt = $pdo->prepare("
    SELECT
        sw.wedstrijd_id,
        sw.gewijzigd_op,
        sw.score_thuis_na,
        sw.score_uit_na,
        sw.opmerking

    FROM score_wijziging sw

    JOIN wedstrijd w
        ON w.wedstrijd_id = sw.wedstrijd_id

    WHERE w.editie_id = ?
      AND $voorwaarde

    ORDER BY sw.gewijzigd_op DESC
");

$stmt->execute($params);

$geschiedenis = [];

foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $rij) {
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

    <?php include __DIR__ . '/../Includes/Navigatie.php'; ?>

    <main>
        <h1>Scores</h1>
        <?php if ($melding !== '') { ?>
            <p style="font-weight:bold;">
                <?= htmlspecialchars($melding, ENT_QUOTES, 'UTF-8') ?>
            </p>
        <?php } ?>

        <form class="veld-form" action="Scores.php" method="get">

            <label for="veld_id">Veld</label>

            <select
                id="veld_id"
                name="veld_id"
                onchange="this.form.submit()"
            >

                <?php foreach ($velden as $veld) { ?>

                    <option
                        value="<?= (int) $veld['veld_id'] ?>"
                        <?= (int) $veld['veld_id'] === $veld_id ? 'selected' : '' ?>
                    >
                        <?= htmlspecialchars($veld['naam'], ENT_QUOTES, 'UTF-8') ?>
                    </option>

                <?php } ?>

                <option
                    value="0"
                    <?= $veld_id === 0 ? 'selected' : '' ?>
                >
                    Geen veld
                </option>

            </select>

        </form>

        <?php if (count($wedstrijden) === 0) { ?>

            <p>
                Geen wedstrijden op dit veld.
                Plan ze op de pagina
                <a href="Wedstrijden.php">Wedstrijden</a>.
            </p>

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

                        $id = (int) $w['wedstrijd_id'];
                        $versie = (int) $w['score_versie'];
                        $status = $w['status'];
                        $statusLabels = [
                            'GEPLAND' => 'Gepland',
                            'LIVE' => 'Gestart',
                            'AFGEROND' => 'Afgerond',
                            'GEANNULEERD' => 'Geannuleerd',
                        ];

                    ?>

                        <tr>

                            <td>
                                <?= $w['gepland_vanaf']
                                    ? date('d-m H:i', strtotime($w['gepland_vanaf']))
                                    : '-' ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($w['toernooi'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($w['thuis'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td class="score">

                                <?php if ($status === 'LIVE') { ?>

                                    <?php
                                    knop($id, $versie, $veld_id, 'min', 'thuis', '-');

                                    echo '<span>' . (int) $w['score_thuis'] . '</span>';

                                    knop($id, $versie, $veld_id, 'plus', 'thuis', '+');

                                    echo ' : ';

                                    knop($id, $versie, $veld_id, 'min', 'uit', '-');

                                    echo '<span>' . (int) $w['score_uit'] . '</span>';

                                    knop($id, $versie, $veld_id, 'plus', 'uit', '+');
                                    ?>

                                <?php } elseif ($w['score_thuis'] !== null) { ?>

                                    <span><?= (int) $w['score_thuis'] ?></span>
                                    :
                                    <span><?= (int) $w['score_uit'] ?></span>

                                <?php } else { ?>

                                    -

                                <?php } ?>

                            </td>

                            <td>
                                <?= htmlspecialchars($w['uit'], ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>
                                <?= htmlspecialchars($statusLabels[$status] ?? $status, ENT_QUOTES, 'UTF-8') ?>
                            </td>

                            <td>

                                <?php if ($status === 'GEPLAND') { ?>

                                    <?php
                                    knop($id, $versie, $veld_id, 'start', '', 'Start');
                                    knop($id, $versie, $veld_id, 'annuleren', '', 'Annuleren');
                                    ?>

                                <?php } elseif ($status === 'LIVE') { ?>

                                    <?php
                                    knop($id, $versie, $veld_id, 'afronden', '', 'Afronden');
                                    knop($id, $versie, $veld_id, 'annuleren', '', 'Annuleren');
                                    ?>

                                <?php } ?>

                                <?php if (isset($geschiedenis[$id])) { ?>
                                    <details>
                                        <summary>Geschiedenis</summary>
                                        <?php foreach (array_slice($geschiedenis[$id], 0, 10) as $g) { ?>
                                            <div>
                                                <?= date('H:i:s', strtotime($g['gewijzigd_op'])) ?>
                                                -
                                                <?= (int) $g['score_thuis_na'] ?>:<?= (int) $g['score_uit_na'] ?>
                                                (<?= htmlspecialchars($g['opmerking'], ENT_QUOTES, 'UTF-8') ?>)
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
