<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();
if ($_SERVER['REQUEST_METHOD'] === 'POST') { controleerCsrf(); }

// Verbinding
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';
$opslag = new BestandsOpslag();
$extraData = $opslag->lees();
$lidnummerKoppelingen = $extraData['lidnummers'] ?? [];
$nieuweLidnummerKoppelingen = $lidnummerKoppelingen;
$lidnummerControles = $extraData['lidnummer_controles'] ?? [];
// $pdo = $db;

// Resultaten
$melding = '';
$resultaten = [];
$aantalNieuw = 0;
$aantalBestaand = 0;
$aantalDubbel = 0;
$aantalFout = 0;
$testModus = false;

// Datum
function maakDatum($tekst)
{
    $tekst = trim($tekst);
    $formaten = ['Y-m-d', 'd-m-Y', 'j-n-Y', 'd/m/Y', 'j/n/Y'];
    foreach ($formaten as $formaat) {
        $datum = DateTime::createFromFormat($formaat, $tekst);
        if ($datum && $datum->format($formaat) == $tekst) {
            return $datum->format('Y-m-d');
        }
    }
    return null;
}

// Leeg
function leegIsNull($tekst)
{
    $tekst = trim($tekst);
    return $tekst === '' ? null : $tekst;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();

    $testModus = isset($_POST['testmodus']);

    if (!isset($_FILES['csvbestand']) || $_FILES['csvbestand']['error'] !== UPLOAD_ERR_OK || (int)($_FILES['csvbestand']['size'] ?? 0) > 5000000) {
        $melding = 'Upload mislukt. Kies een CSV-bestand.';
    } else {
        // Editie
        $editie = $pdo->query("SELECT editie_id FROM editie ORDER BY begindatum DESC LIMIT 1")->fetch();

        if (!$editie) {
            $melding = 'Er is nog geen editie aangemaakt in de database.';
        } else {
            $editie_id = $editie['editie_id'];

            $bestand = fopen($_FILES['csvbestand']['tmp_name'], 'r');

            // Scheidingsteken
            $eersteRegel = fgets($bestand);
            $scheiding = (substr_count($eersteRegel, ';') > substr_count($eersteRegel, ',')) ? ';' : ',';
            rewind($bestand);

            // Kopregel
            $kop = fgetcsv($bestand, 0, $scheiding, '"', '\\');

            // Opschonen
            $kop[0] = preg_replace('/^\xEF\xBB\xBF/', '', $kop[0]);
            foreach ($kop as $nummer => $naam) {
                $kop[$nummer] = strtolower(trim($naam));
            }

            // Verplicht
            $verplicht = ['roepnaam', 'achternaam', 'geboortedatum'];
            $ontbreekt = array_diff($verplicht, $kop);

            if (count($ontbreekt) > 0) {
                $melding = 'Deze kolommen ontbreken in je CSV: ' . implode(', ', $ontbreekt);
            } else {
                $regelNummer = 1;
                $gezienInBestand = [];

                // Regels
                while (($rij = fgetcsv($bestand, 0, $scheiding, '"', '\\')) !== false) {
                    $regelNummer++;

                    // Leeg
                    if (count($rij) == 1 && trim($rij[0]) == '') {
                        continue;
                    }

                    // Kolommen
                    if (count($rij) != count($kop)) {
                        $resultaten[] = [$regelNummer, '-', 'Fout: aantal kolommen klopt niet', 'rood'];
                        $aantalFout++;
                        continue;
                    }

                    // Koppelen
                    $data = array_combine($kop, $rij);

                    $roepnaam      = trim($data['roepnaam']);
                    $achternaam    = trim($data['achternaam']);
                    $geboortedatum = maakDatum($data['geboortedatum']);
                    $naam          = $roepnaam . ' ' . $achternaam;
                    $lidnummerTekst = trim((string) ($data['lidnummer'] ?? $data['lidnummer_oud'] ?? $data['oud_lidnummer'] ?? ''));
                    $extraNummers = preg_split('/[|,;\s]+/', trim((string) ($data['oude_lidnummers'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                    if ($lidnummerTekst !== '') $extraNummers[] = $lidnummerTekst;
                    $extraNummers = array_values(array_unique(array_filter(array_map('trim', $extraNummers))));

                    // Controle
                    if ($roepnaam == '' || $achternaam == '' || $geboortedatum === null) {
                        $resultaten[] = [$regelNummer, $naam, 'Fout: naam of geboortedatum ontbreekt of is ongeldig', 'rood'];
                        $aantalFout++;
                        continue;
                    }

                    $identiteit = mb_strtolower(trim($roepnaam . '|' . ($data['voorvoegsel'] ?? '') . '|' . $achternaam . '|' . $geboortedatum));
                    if (isset($gezienInBestand[$identiteit])) {
                        $resultaten[] = [$regelNummer, $naam, 'Dubbele regel in dit CSV-bestand; overgeslagen', 'oranje'];
                        $aantalDubbel++;
                        continue;
                    }
                    $gezienInBestand[$identiteit] = true;

                    // Optioneel
                    $voorvoegsel = leegIsNull($data['voorvoegsel'] ?? '');
                    $woonplaats  = leegIsNull($data['woonplaats'] ?? '');
                    $telefoon    = leegIsNull($data['telefoon'] ?? '');
                    $telefoon2   = leegIsNull($data['telefoon2'] ?? '');
                    $adres       = leegIsNull($data['adres'] ?? '');
                    $postcode    = leegIsNull($data['postcode'] ?? '');
                    $vereniging  = leegIsNull($data['vereniging'] ?? '');
                    $kledingmaat = leegIsNull($data['kledingmaat'] ?? '');

                    // Geslacht
                    $geslacht = strtolower(trim($data['geslacht'] ?? ''));
                    if ($geslacht == 'm' || $geslacht == 'man' || $geslacht == 'jongen') {
                        $geslacht = 'man';
                    } elseif ($geslacht == 'v' || $geslacht == 'vrouw' || $geslacht == 'meisje') {
                        $geslacht = 'vrouw';
                    } else {
                        $geslacht = null;
                    }

                    // Keeper
                    $keeperTekst = strtolower(trim($data['keeper'] ?? ''));
                    $keeper = in_array($keeperTekst, ['ja', '1', 'x', 'true', 'yes']) ? 1 : 0;

                    try {
                        // Transactie
                        $pdo->beginTransaction();

                        // Bestaand lidnummer eerst controleren
                        $bestaand = null;
                        foreach ($extraNummers as $nummer) {
                            if (isset($lidnummerKoppelingen[$nummer])) {
                                $gekoppeldId = (int) $lidnummerKoppelingen[$nummer];
                                $check = $pdo->prepare("SELECT deelnemer_id, roepnaam, voorvoegsel, achternaam, geboortedatum FROM deelnemer WHERE deelnemer_id = ?");
                                $check->execute([$gekoppeldId]);
                                $kandidaat = $check->fetch();
                                if ($kandidaat && $kandidaat['geboortedatum'] === $geboortedatum && mb_strtolower(trim($kandidaat['roepnaam'])) === mb_strtolower($roepnaam) && mb_strtolower(trim($kandidaat['achternaam'])) === mb_strtolower($achternaam)) {
                                    $bestaand = $kandidaat;
                                } elseif ($kandidaat) {
                                    $pdo->rollBack();
                                    $controleId = hash('sha256', $nummer . '|' . $naam . '|' . $geboortedatum);
                                    $lidnummerControles[$controleId] = [
                                        'lidnummer' => $nummer,
                                        'roepnaam' => $roepnaam,
                                        'voorvoegsel' => $voorvoegsel ?? '',
                                        'achternaam' => $achternaam,
                                        'geboortedatum' => $geboortedatum,
                                        'gekoppeld_deelnemer_id' => $gekoppeldId,
                                        'gevonden_op' => date('Y-m-d H:i:s'),
                                    ];
                                    $resultaten[] = [$regelNummer, $naam, 'Controle nodig: dit lidnummer is aan andere gegevens gekoppeld', 'oranje'];
                                    $aantalDubbel++;
                                    continue 2;
                                }
                                break;
                            }
                        }

                        // Anders zoeken op volledige identiteit
                        if (!$bestaand) {
                            $stmt = $pdo->prepare("SELECT deelnemer_id, roepnaam, voorvoegsel, achternaam, geboortedatum FROM deelnemer
                                WHERE LOWER(roepnaam) = LOWER(?) AND LOWER(COALESCE(voorvoegsel, '')) = LOWER(?)
                                AND LOWER(achternaam) = LOWER(?) AND geboortedatum = ? LIMIT 2");
                            $stmt->execute([$roepnaam, (string) ($voorvoegsel ?? ''), $achternaam, $geboortedatum]);
                            $kandidaten = $stmt->fetchAll();
                            if (count($kandidaten) > 1) {
                                $pdo->rollBack();
                                $resultaten[] = [$regelNummer, $naam, 'Controle nodig: meerdere deelnemers komen overeen', 'oranje'];
                                $aantalDubbel++;
                                continue;
                            }
                            $bestaand = $kandidaten[0] ?? null;
                        }

                        if ($bestaand) {
                            $deelnemer_id = $bestaand['deelnemer_id'];
                            $soort = 'bestaand';
                        } else {
                            // Nieuw
                            $sql = "INSERT INTO deelnemer
                                    (roepnaam, voorvoegsel, achternaam, geboortedatum, woonplaats, telefoon, geslacht, adres, postcode, telefoon2)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute([
                                $roepnaam, $voorvoegsel, $achternaam, $geboortedatum, $woonplaats,
                                $telefoon, $geslacht, $adres, $postcode, $telefoon2
                            ]);
                            $deelnemer_id = $pdo->lastInsertId();
                            $soort = 'nieuw';
                        }

                        // Inschrijving
                        $sql = "INSERT INTO inschrijving (editie_id, deelnemer_id, vereniging, kledingmaat, keeper_voorkeur)
                                VALUES (?, ?, ?, ?, ?)";
                        $stmt = $pdo->prepare($sql);
                        $stmt->execute([$editie_id, $deelnemer_id, $vereniging, $kledingmaat, $keeper]);

                        // Test
                        if ($testModus) {
                            $pdo->rollBack();
                        } else {
                            $pdo->commit();
                            foreach ($extraNummers as $nummer) {
                                if (!isset($nieuweLidnummerKoppelingen[$nummer]) || (int) $nieuweLidnummerKoppelingen[$nummer] === (int) $deelnemer_id) {
                                    $nieuweLidnummerKoppelingen[$nummer] = (int) $deelnemer_id;
                                }
                            }
                        }

                        if ($soort == 'nieuw') {
                            $resultaten[] = [$regelNummer, $naam, 'Nieuwe deelnemer + inschrijving', 'groen'];
                            $aantalNieuw++;
                        } else {
                            $resultaten[] = [$regelNummer, $naam, 'Bestaande deelnemer gekoppeld; inschrijving toegevoegd', 'blauw'];
                            $aantalBestaand++;
                        }

                    } catch (PDOException $e) {
                        $pdo->rollBack();

                        // Dubbel
                        if ($e->getCode() == 23000) {
                            $resultaten[] = [$regelNummer, $naam, 'Overgeslagen: al ingeschreven voor deze editie', 'oranje'];
                            $aantalDubbel++;
                        } else {
                            $resultaten[] = [$regelNummer, $naam, 'Fout in de database', 'rood'];
                            $aantalFout++;
                        }
                    }
                }
            }

            fclose($bestand);
            if (!$testModus && ($nieuweLidnummerKoppelingen !== $lidnummerKoppelingen || $lidnummerControles !== ($extraData['lidnummer_controles'] ?? []))) {
                $extraData['lidnummers'] = $nieuweLidnummerKoppelingen;
                $extraData['lidnummer_controles'] = $lidnummerControles;
                try {
                    $opslag->schrijf($extraData);
                } catch (Throwable $e) {
                    error_log('Lidnummeropslag: ' . $e->getMessage());
                    $melding = 'De import is uitgevoerd, maar de historische lidnummers of controlepunten konden niet worden opgeslagen. Controleer de map data.';
                }
            }
        }
    }
}

// Kleuren
$kleuren = [
    'groen'  => '#2e7d32',
    'blauw'  => '#1b4d5f',
    'oranje' => '#c77700',
    'rood'   => '#b3222e',
];
?>
<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <title>CSV importeren</title>
</head>

<body>
    <?php include('../Includes/Navigatie.php') ?>

    <main>
        <h1>CSV importeren</h1>

        <p class="page-intro">
            Importeer hier het CSV-bestand uit het bestaande inschrijfsysteem. Deelnemers komen na de controle in de database.
        </p>
        <div class="notice notice-info">
            <strong>Veilig importeren</strong><br>
            Laat "Alleen testen" aangevinkt om eerst te controleren. Pas als het resultaat klopt, haal je het vinkje weg en voer je de import opnieuw uit.
            De import herkent minimaal roepnaam, achternaam en geboortedatum. Historische lidnummers kunnen worden meegegeven als lidnummer of oude_lidnummers. Conflicten kun je controleren op de pagina Lidnummers.
        </div>

        <form action="ImportCsv.php" method="post" enctype="multipart/form-data">
            <?php csrfVeld(); ?>
            <label for="csvbestand">CSV-bestand</label>
            <input type="file" id="csvbestand" name="csvbestand" accept=".csv" required>

            <label>
                <input type="checkbox" name="testmodus" value="1" checked>
                Alleen testen — niets opslaan
            </label>

            <input type="submit" value="Importeren">
        </form>

        <?php if ($melding != '') { ?>
            <p style="color:#b3222e; font-weight:bold;"><?= htmlspecialchars($melding) ?></p>
        <?php } ?>

        <?php if (count($resultaten) > 0) { ?>
            <h2>Resultaat <?= $testModus ? '(test, niets opgeslagen)' : '' ?></h2>

            <p>
                <strong><?= $aantalNieuw ?></strong> nieuw,
                <strong><?= $aantalBestaand ?></strong> bestaand,
                <strong><?= $aantalDubbel ?></strong> al ingeschreven,
                <strong><?= $aantalFout ?></strong> fout
            </p>

            <table>
                <thead>
                    <tr>
                        <th>Regel</th>
                        <th>Naam</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($resultaten as $r) { ?>
                        <tr>
                            <td><?= $r[0] ?></td>
                            <td><?= htmlspecialchars($r[1]) ?></td>
                            <td style="color:<?= $kleuren[$r[3]] ?>; font-weight:bold;">
                                <?= htmlspecialchars($r[2]) ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </main>

</body>
</html>