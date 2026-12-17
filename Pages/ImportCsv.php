<?php
// IMPORTCSV-FIX-2026-12-16
// Beginwaarden direct bovenaan, vóór includes en vóór alle HTML.
$melding = '';
$resultaten = [];
$aantalNieuw = 0;
$aantalBestaand = 0;
$aantalDubbel = 0;
$aantalFout = 0;

require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();

// Verbinding
require_once __DIR__ . '/../Database/Connection.php';
$editie = actieveEditie($pdo);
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
    $tekst = trim((string)($tekst ?? ''));
    return $tekst === '' ? null : $tekst;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();


    if (!isset($_FILES['csvbestand']) || $_FILES['csvbestand']['error'] !== UPLOAD_ERR_OK || (int)($_FILES['csvbestand']['size'] ?? 0) > 5000000) {
        $melding = 'Upload mislukt. Kies een CSV-bestand.';
    } else {
        // Gebruik de centraal geselecteerde editie.
        $editie = actieveEditie($pdo);

        if (!$editie) {
            $melding = 'Er is nog geen editie aangemaakt in de database.';
        } else {
            $editie_id = (int) $editie['editie_id'];

            $bestand = fopen($_FILES['csvbestand']['tmp_name'], 'r');

            if ($bestand === false) {
                $melding = 'Het CSV-bestand kon niet worden geopend. Probeer het bestand opnieuw te uploaden.';
            } else {

            // Scheidingsteken bepalen op basis van de eerste niet-lege regel.
            // Dit werkt met zowel puntkomma- als komma-gescheiden CSV-bestanden.
            $eersteRegel = '';
            while (($regel = fgets($bestand)) !== false) {
                if (trim($regel) !== '') {
                    $eersteRegel = $regel;
                    break;
                }
            }

            $scheiding = (substr_count($eersteRegel, ';') > substr_count($eersteRegel, ',')) ? ';' : ',';
            rewind($bestand);

            // Eventuele lege regels boven de kopregel overslaan.
            do {
                $kop = fgetcsv($bestand, 0, $scheiding, '"', '\\');
            } while (
                $kop !== false &&
                count($kop) === 1 &&
                trim((string)($kop[0] ?? '')) === ''
            );

            if ($kop === false || count($kop) === 0) {
                $kop = [];
            }

            // UTF-8 BOM en eventuele spaties/hoofdletters uit kolomnamen verwijderen.
            foreach ($kop as $nummer => $naam) {
                $naam = (string)($naam ?? '');
                if ($nummer === 0) {
                    $naam = preg_replace('/^\xEF\xBB\xBF/', '', $naam) ?? $naam;
                }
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

                    $roepnaam      = trim((string)($data['roepnaam'] ?? ''));
                    $achternaam    = trim((string)($data['achternaam'] ?? ''));
                    $geboortedatum = maakDatum((string)($data['geboortedatum'] ?? ''));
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

                        // Direct opslaan; de inschrijving hoort bij de actieve editie.
                        $pdo->commit();
                        foreach ($extraNummers as $nummer) {
                            if (!isset($nieuweLidnummerKoppelingen[$nummer]) || (int) $nieuweLidnummerKoppelingen[$nummer] === (int) $deelnemer_id) {
                                $nieuweLidnummerKoppelingen[$nummer] = (int) $deelnemer_id;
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
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }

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
            if ($nieuweLidnummerKoppelingen !== $lidnummerKoppelingen || $lidnummerControles !== ($extraData['lidnummer_controles'] ?? [])) {
                $extraData['lidnummers'] = $nieuweLidnummerKoppelingen;
                $extraData['lidnummer_controles'] = $lidnummerControles;
                try {
                    $opslag->schrijf($extraData);
                } catch (Throwable $e) {
                    error_log('Lidnummeropslag: ' . $e->getMessage());
                    $melding = 'De import is uitgevoerd, maar de historische lidnummers of controlepunten konden niet worden opgeslagen. Controleer de map data.';
                }
            }
            } // einde: bestand succesvol geopend
        }
    }
}

// Laatste veilige standaardwaarden vóór de HTML-weergave.
$melding = isset($melding) && is_string($melding) ? $melding : '';
$resultaten = isset($resultaten) && is_array($resultaten) ? $resultaten : [];
$aantalNieuw = isset($aantalNieuw) ? (int)$aantalNieuw : 0;
$aantalBestaand = isset($aantalBestaand) ? (int)$aantalBestaand : 0;
$aantalDubbel = isset($aantalDubbel) ? (int)$aantalDubbel : 0;
$aantalFout = isset($aantalFout) ? (int)$aantalFout : 0;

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
        <p><strong>Actieve editie:</strong> <?= htmlspecialchars((string)($editie['naam'] ?? 'Geen editie gekozen'), ENT_QUOTES, 'UTF-8') ?></p>

        <p class="page-intro">
            Importeer hier het CSV-bestand uit het bestaande inschrijfsysteem. Deelnemers komen na de controle in de database.
        </p>
        <div class="notice notice-info">
            <strong>Actieve editie</strong><br>
            De import schrijft deelnemers in bij de editie die bovenaan in de navigatie is geselecteerd.
            De import herkent minimaal roepnaam, achternaam en geboortedatum.
        </div>

        <form action="ImportCsv.php" method="post" enctype="multipart/form-data">
            <?php csrfVeld(); ?>
            <label for="csvbestand">CSV-bestand</label>
            <input type="file" id="csvbestand" name="csvbestand" accept=".csv" required>
<input type="submit" value="Importeren">
        </form>

        <?php if (isset($melding) && is_string($melding) && $melding !== '') { ?>
            <p style="color:#b3222e; font-weight:bold;"><?= htmlspecialchars((string)($melding ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
        <?php } ?>

        <?php if (isset($resultaten) && is_array($resultaten) && count($resultaten) > 0) { ?>
            <h2>Resultaat</h2>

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
                            <td><?= (int)($r[0] ?? 0) ?></td>
                            <td><?= htmlspecialchars((string)($r[1] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td style="color:<?= htmlspecialchars($kleuren[$r[3] ?? ''] ?? '#333333', ENT_QUOTES, 'UTF-8') ?>; font-weight:bold;">
                                <?= htmlspecialchars((string)($r[2] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        <?php } ?>
    </main>

</body>
</html>