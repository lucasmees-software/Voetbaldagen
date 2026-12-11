<?php
// Login
require_once __DIR__ . '/../Includes/Beveiliging.php';

// Verbinding
require_once __DIR__ . '/../Database/Connection.php';

// Classes
require_once __DIR__ . '/../Classes/Deelnemer.php';
require_once __DIR__ . '/../Classes/BroodjesLijst.php';

$lijst = new BroodjesLijst();
$deelnemers = Deelnemer::alle($pdo);
$melding = '';

// Opslaan
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fout = $lijst->bewaar($_POST, $deelnemers);
    $melding = $fout == '' ? 'Opgeslagen!' : $fout;
}

// Gegevens
$opgeslagen = $lijst->lees();
$totalen = $lijst->totalen($opgeslagen);
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>Broodjes bestellen</title>

    <style>
        main form.breed {
            max-width: none;
        }

        .totalen {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin: 20px 0;
        }

        .totaal {
            background: var(--vlak-licht, #eee);
            border: 1px solid var(--rand, #ccc);
            border-radius: 6px;
            padding: 10px 14px;
            font-size: 13px;
        }

        .totaal b {
            display: block;
            margin-bottom: 4px;
        }

        .zoekbalk {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 15px;
            margin: 20px 0;
        }

        .zoekbalk input[type="text"] {
            width: 300px;
            max-width: 100%;
            margin: 0;
        }

        .zoekbalk label {
            display: flex;
            align-items: center;
            margin: 0;
        }

        table th {
            position: sticky;
            top: 0;
            z-index: 2;
        }

        .opslaan-balk {
            position: sticky;
            bottom: 0;
            background: var(--vlak, white);
            border-top: 1px solid var(--rand, #ccc);
            padding: 12px 0;
        }
    </style>
</head>

<body>
    <?php include('../Includes/Navigatie.php') ?>

    <main>
        <h1>Broodjes bestellen</h1>

        <?php if ($melding != '') { ?>
            <p class="melding"><?= htmlspecialchars($melding) ?></p>
        <?php } ?>

        <!-- Totalen -->
        <div class="totalen">
            <?php foreach ($totalen as $momentNaam => $soorten) { ?>
                <div class="totaal">
                    <b><?= $momentNaam ?></b>
                    <?php foreach ($soorten as $soort => $aantal) { ?>
                        <?= ucfirst($soort) ?>: <?= $aantal ?><br>
                    <?php } ?>
                    <?php if (count($soorten) == 0) { ?>
                        Nog niets besteld
                    <?php } ?>
                </div>
            <?php } ?>
        </div>

        <!-- Zoeken -->
        <div class="zoekbalk">
            <input type="text" id="zoek" placeholder="Zoek op naam..." oninput="zoekFilter()">

            <label>
                <input type="checkbox" id="onvolledig" onchange="zoekFilter()">
                Alleen onvolledig
            </label>

            <span id="teller"></span>
        </div>

        <form method="post" class="breed">
            <table>
                <tr>
                    <th>Deelnemer</th>
                    <th>Moment</th>
                    <th>Broodje 1</th>
                    <th>Broodje 2</th>
                    <th>Krentenbol</th>
                    <th>Snack</th>
                </tr>

                <?php foreach ($deelnemers as $deelnemer) {
                    $eerste = true;
                    $onvolledig = $lijst->isOnvolledig($opgeslagen, $deelnemer->id);

                    foreach ($lijst->momenten as $moment) {
                        $o = $opgeslagen[$moment->sleutel][$deelnemer->id] ?? Bestelling::leeg($deelnemer, $moment);
                ?>
                        <tr class="rij <?= $eerste ? 'eerste' : '' ?>"
                            data-naam="<?= htmlspecialchars($deelnemer->naam) ?>"
                            data-onvolledig="<?= $onvolledig ? 1 : 0 ?>">

                            <?php if ($eerste) { ?>
                                <td rowspan="<?= count($lijst->momenten) ?>"><strong><?= htmlspecialchars($deelnemer->naam) ?></strong></td>
                                <?php $eerste = false; ?>
                            <?php } ?>

                            <td><?= $moment->naam ?></td>

                            <td>
                                <select name="broodje1[<?= $moment->sleutel ?>][<?= $deelnemer->id ?>]">
                                    <option value="">-</option>
                                    <?php foreach ($lijst->broodjes as $b) { ?>
                                        <option value="<?= $b ?>" <?= $o->broodje1 == $b ? 'selected' : '' ?>><?= ucfirst($b) ?></option>
                                    <?php } ?>
                                </select>
                            </td>

                            <?php if (!$moment->isVrijdag()) { ?>
                                <td>
                                    <select name="broodje2[<?= $moment->sleutel ?>][<?= $deelnemer->id ?>]">
                                        <option value="">-</option>
                                        <?php foreach ($lijst->broodjes as $b) { ?>
                                            <option value="<?= $b ?>" <?= $o->broodje2 == $b ? 'selected' : '' ?>><?= ucfirst($b) ?></option>
                                        <?php } ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="checkbox" name="krentenbol[<?= $moment->sleutel ?>][<?= $deelnemer->id ?>]" <?= $o->krentenbol == 1 ? 'checked' : '' ?>>
                                </td>
                                <td>-</td>
                            <?php } else { ?>
                                <td>-</td>
                                <td>-</td>
                                <td>
                                    <select name="snack[<?= $moment->sleutel ?>][<?= $deelnemer->id ?>]">
                                        <option value="kroket" <?= $o->snack == 'kroket' ? 'selected' : '' ?>>Kroket</option>
                                        <option value="frikandel" <?= $o->snack == 'frikandel' ? 'selected' : '' ?>>Frikandel</option>
                                    </select>
                                </td>
                            <?php } ?>
                        </tr>
                <?php
                    }
                } ?>
            </table>

            <div class="opslaan-balk">
                <button type="submit">Opslaan</button>
            </div>
        </form>
    </main>

    <script>
        // Filter
        function zoekFilter() {
            var zoek = document.getElementById('zoek').value.toLowerCase();
            var alleen = document.getElementById('onvolledig').checked;
            var rijen = document.querySelectorAll('.rij');
            var zichtbaar = 0;

            for (var i = 0; i < rijen.length; i++) {
                var rij = rijen[i];
                var toon = rij.dataset.naam.toLowerCase().indexOf(zoek) != -1;

                if (alleen && rij.dataset.onvolledig == '0') {
                    toon = false;
                }

                rij.style.display = toon ? '' : 'none';

                if (toon && rij.classList.contains('eerste')) {
                    zichtbaar++;
                }
            }

            var totaal = document.querySelectorAll('.eerste').length;
            document.getElementById('teller').innerText = zichtbaar + ' van ' + totaal + ' deelnemers';
        }

        zoekFilter();
    </script>
</body>

</html>