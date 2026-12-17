<?php
/**
 * CSV-import voor Jeugdvoetbaldagen.
 * De gebruiker kiest zelf de editie.
 * Deelnemers worden direct opgeslagen.
 */

$melding = '';
$resultaten = [];
$aantalNieuw = 0;
$aantalBestaand = 0;
$aantalDubbel = 0;
$aantalFout = 0;

require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();
}

require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/BestandsOpslag.php';

$opslag = new BestandsOpslag();
$extraData = $opslag->lees();

if (!is_array($extraData)) {
    $extraData = [];
}

$lidnummerKoppelingen = $extraData['lidnummers'] ?? [];

if (!is_array($lidnummerKoppelingen)) {
    $lidnummerKoppelingen = [];
}

$nieuweLidnummerKoppelingen = $lidnummerKoppelingen;

$lidnummerControles = $extraData['lidnummer_controles'] ?? [];

if (!is_array($lidnummerControles)) {
    $lidnummerControles = [];
}


// DATUM OMZETTEN
function importCsvMaakDatum(string $waarde): ?string
{
    $waarde = trim($waarde);

    if ($waarde === '') {
        return null;
    }

    $formaten = [
        'Y-m-d',
        'd-m-Y',
        'j-n-Y',
        'd/m/Y',
        'j/n/Y'
    ];

    foreach ($formaten as $formaat) {

        $datum = DateTime::createFromFormat(
            '!' . $formaat,
            $waarde
        );

        $fouten = DateTime::getLastErrors();

        $ongeldig = is_array($fouten)
            && (
                ($fouten['warning_count'] ?? 0) > 0
                || ($fouten['error_count'] ?? 0) > 0
            );

        if (
            $datum instanceof DateTime
            && !$ongeldig
            && $datum->format($formaat) === $waarde
        ) {
            return $datum->format('Y-m-d');
        }
    }

    return null;
}


// LEGE WAARDEN
function importCsvLeegNaarNull($waarde): ?string
{
    $waarde = trim((string)($waarde ?? ''));

    return $waarde === '' ? null : $waarde;
}


// NAMEN VERGELIJKEN
function importCsvKlein(string $waarde): string
{
    return function_exists('mb_strtolower')
        ? mb_strtolower($waarde, 'UTF-8')
        : strtolower($waarde);
}


// HTML VEILIG WEERGEVEN
function importCsvH($waarde): string
{
    return htmlspecialchars(
        (string)($waarde ?? ''),
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// BESCHIKBARE EDITIES OPHALEN
$edities = $pdo->query(
    'SELECT editie_id, naam, begindatum
     FROM editie
     ORDER BY begindatum DESC, editie_id DESC'
)->fetchAll(PDO::FETCH_ASSOC);


// GESELECTEERDE EDITIE BEPALEN
$geselecteerdeEditieId = 0;

if (isset($_POST['editie_id'])) {

    $geselecteerdeEditieId = (int)$_POST['editie_id'];

} elseif (isset($_GET['editie_id'])) {

    $geselecteerdeEditieId = (int)$_GET['editie_id'];

} elseif (isset($_SESSION['huidige_editie_id'])) {

    $geselecteerdeEditieId = (int)$_SESSION['huidige_editie_id'];
}

$geselecteerdeEditie = null;

foreach ($edities as $editieOptie) {

    if (
        (int)$editieOptie['editie_id']
        === $geselecteerdeEditieId
    ) {
        $geselecteerdeEditie = $editieOptie;
        break;
    }
}


// BIJ EERSTE BEZOEK STANDAARD 2025 KIEZEN
if (
    $geselecteerdeEditie === null
    && $_SERVER['REQUEST_METHOD'] !== 'POST'
    && $edities
) {

    foreach ($edities as $editieOptie) {

        $naamHeeft2025 = stripos(
            (string)$editieOptie['naam'],
            '2025'
        ) !== false;

        $datumIs2025 = !empty($editieOptie['begindatum'])
            && substr(
                (string)$editieOptie['begindatum'],
                0,
                4
            ) === '2025';

        if ($naamHeeft2025 || $datumIs2025) {

            $geselecteerdeEditie = $editieOptie;
            break;
        }
    }

    if ($geselecteerdeEditie === null) {
        $geselecteerdeEditie = $edities[0];
    }

    $geselecteerdeEditieId = (int)$geselecteerdeEditie['editie_id'];
}


// GESELECTEERDE EDITIE ONTHOUDEN
if ($geselecteerdeEditie !== null) {

    $_SESSION['huidige_editie_id'] =
        (int)$geselecteerdeEditie['editie_id'];
}


// CSV-IMPORT UITVOEREN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if ($geselecteerdeEditie === null) {

        $melding = 'Kies eerst de editie waarvoor je de deelnemers wilt inschrijven.';

    } elseif (!isset($_FILES['csvbestand'])) {

        $melding = 'Kies eerst een CSV-bestand.';

    } elseif (
        ($_FILES['csvbestand']['error'] ?? UPLOAD_ERR_NO_FILE)
        !== UPLOAD_ERR_OK
    ) {

        $melding = 'Upload mislukt. Kies het CSV-bestand opnieuw.';

    } elseif (
        (int)($_FILES['csvbestand']['size'] ?? 0) <= 0
        || (int)$_FILES['csvbestand']['size'] > 5000000
    ) {

        $melding = 'Het CSV-bestand is leeg of groter dan 5 MB.';

    } else {

        // Dit is altijd de door de gebruiker gekozen editie.
        $editieId = (int)$geselecteerdeEditie['editie_id'];

        $bestand = fopen($_FILES['csvbestand']['tmp_name'], 'r');

        if ($bestand === false) {

            $melding = 'Het CSV-bestand kon niet worden geopend.';

        } else {

            try {

                // SCHEIDINGSTEKEN BEPALEN
                $eersteRegel = '';

                while (($regel = fgets($bestand)) !== false) {

                    if (trim($regel) !== '') {
                        $eersteRegel = $regel;
                        break;
                    }
                }

                $mogelijkheden = [
                    ';' => substr_count($eersteRegel, ';'),
                    ',' => substr_count($eersteRegel, ','),
                    "\t" => substr_count($eersteRegel, "\t")
                ];

                arsort($mogelijkheden);

                $scheiding = (string)array_key_first($mogelijkheden);

                rewind($bestand);


                // KOPREGEL UITLEZEN
                do {

                    $kop = fgetcsv(
                        $bestand,
                        0,
                        $scheiding,
                        '"',
                        '\\'
                    );

                } while (
                    $kop !== false
                    && count($kop) === 1
                    && trim((string)($kop[0] ?? '')) === ''
                );


                if ($kop === false || count($kop) === 0) {
                    $kop = [];
                }


                // KOLOMNAMEN OPSCHONEN
                foreach ($kop as $nummer => $kolomNaam) {

                    $kolomNaam = (string)($kolomNaam ?? '');

                    if ($nummer === 0) {

                        $kolomNaam = preg_replace(
                            '/^\xEF\xBB\xBF/',
                            '',
                            $kolomNaam
                        ) ?? $kolomNaam;
                    }

                    $kop[$nummer] = strtolower(trim($kolomNaam));
                }


                // VERPLICHTE KOLOMMEN
                $verplicht = [
                    'roepnaam',
                    'achternaam',
                    'geboortedatum'
                ];

                $ontbreekt = array_values(
                    array_diff($verplicht, $kop)
                );


                if (!$kop) {

                    $melding = 'Het CSV-bestand bevat geen kolomkopregel.';

                } elseif ($ontbreekt) {

                    $melding = 'Deze kolommen ontbreken in je CSV: '
                        . implode(', ', $ontbreekt);

                } else {

                    $regelNummer = 1;
                    $gezienInBestand = [];


                    // CSV-REGELS VERWERKEN
                    while (
                        ($rij = fgetcsv(
                            $bestand,
                            0,
                            $scheiding,
                            '"',
                            '\\'
                        )) !== false
                    ) {

                        $regelNummer++;


                        // LEGE REGELS OVERSLAAN
                        if (
                            count($rij) === 1
                            && trim((string)($rij[0] ?? '')) === ''
                        ) {
                            continue;
                        }


                        // AANTAL KOLOMMEN CONTROLEREN
                        if (count($rij) !== count($kop)) {

                            $resultaten[] = [
                                $regelNummer,
                                '-',
                                'Fout: aantal kolommen klopt niet',
                                'rood'
                            ];

                            $aantalFout++;

                            continue;
                        }


                        $data = array_combine($kop, $rij);

                        if (!is_array($data)) {

                            $resultaten[] = [
                                $regelNummer,
                                '-',
                                'Fout: CSV-regel kon niet worden gelezen',
                                'rood'
                            ];

                            $aantalFout++;

                            continue;
                        }


                        // VERPLICHTE GEGEVENS
                        $roepnaam = trim(
                            (string)($data['roepnaam'] ?? '')
                        );

                        $achternaam = trim(
                            (string)($data['achternaam'] ?? '')
                        );

                        $geboortedatum = importCsvMaakDatum(
                            (string)($data['geboortedatum'] ?? '')
                        );

                        $naam = trim($roepnaam . ' ' . $achternaam);


                        if (
                            $roepnaam === ''
                            || $achternaam === ''
                            || $geboortedatum === null
                        ) {

                            $resultaten[] = [
                                $regelNummer,
                                $naam,
                                'Fout: naam of geboortedatum ontbreekt of is ongeldig',
                                'rood'
                            ];

                            $aantalFout++;

                            continue;
                        }


                        // DUBBELE REGELS IN HET BESTAND HERKENNEN
                        $voorvoegselTekst = trim(
                            (string)($data['voorvoegsel'] ?? '')
                        );

                        $identiteit = importCsvKlein(
                            $roepnaam
                            . '|'
                            . $voorvoegselTekst
                            . '|'
                            . $achternaam
                            . '|'
                            . $geboortedatum
                        );

                        if (isset($gezienInBestand[$identiteit])) {

                            $resultaten[] = [
                                $regelNummer,
                                $naam,
                                'Dubbele regel in dit CSV-bestand; overgeslagen',
                                'oranje'
                            ];

                            $aantalDubbel++;

                            continue;
                        }

                        $gezienInBestand[$identiteit] = true;


                        // HISTORISCHE LIDNUMMERS
                        $lidnummerTekst = trim((string)(
                            $data['lidnummer']
                            ?? $data['lidnummer_oud']
                            ?? $data['oud_lidnummer']
                            ?? ''
                        ));

                        $oudeNummers = preg_split(
                            '/[|,;\s]+/',
                            trim((string)($data['oude_lidnummers'] ?? '')),
                            -1,
                            PREG_SPLIT_NO_EMPTY
                        ) ?: [];

                        if ($lidnummerTekst !== '') {
                            $oudeNummers[] = $lidnummerTekst;
                        }

                        $oudeNummers = array_values(
                            array_unique(
                                array_filter(
                                    array_map('trim', $oudeNummers)
                                )
                            )
                        );


                        // OPTIONELE DEELNEMERGEGEVENS
                        $voorvoegsel = importCsvLeegNaarNull(
                            $data['voorvoegsel'] ?? ''
                        );

                        $woonplaats = importCsvLeegNaarNull(
                            $data['woonplaats'] ?? ''
                        );

                        $telefoon = importCsvLeegNaarNull(
                            $data['telefoon'] ?? ''
                        );

                        $telefoon2 = importCsvLeegNaarNull(
                            $data['telefoon2'] ?? ''
                        );

                        $adres = importCsvLeegNaarNull(
                            $data['adres'] ?? ''
                        );

                        $postcode = importCsvLeegNaarNull(
                            $data['postcode'] ?? ''
                        );

                        $vereniging = importCsvLeegNaarNull(
                            $data['vereniging'] ?? ''
                        );

                        $kledingmaat = importCsvLeegNaarNull(
                            $data['kledingmaat'] ?? ''
                        );


                        // GESLACHT
                        $geslachtTekst = strtolower(
                            trim((string)($data['geslacht'] ?? ''))
                        );

                        if (
                            in_array(
                                $geslachtTekst,
                                ['m', 'man', 'jongen'],
                                true
                            )
                        ) {

                            $geslacht = 'man';

                        } elseif (
                            in_array(
                                $geslachtTekst,
                                ['v', 'vrouw', 'meisje'],
                                true
                            )
                        ) {

                            $geslacht = 'vrouw';

                        } else {

                            $geslacht = null;
                        }


                        // KEEPERVOORKEUR
                        $keeperTekst = strtolower(
                            trim((string)($data['keeper'] ?? ''))
                        );

                        $keeper = in_array(
                            $keeperTekst,
                            ['ja', '1', 'x', 'true', 'yes'],
                            true
                        ) ? 1 : 0;


                        try {

                            $pdo->beginTransaction();

                            $bestaandeDeelnemer = null;
                            $lidnummerConflict = false;


                            // BESTAANDE LIDNUMMERKOPPELING CONTROLEREN
                            foreach ($oudeNummers as $nummer) {

                                if (!isset($lidnummerKoppelingen[$nummer])) {
                                    continue;
                                }

                                $check = $pdo->prepare(
                                    'SELECT deelnemer_id, roepnaam, achternaam, geboortedatum
                                     FROM deelnemer
                                     WHERE deelnemer_id = ?'
                                );

                                $check->execute([
                                    (int)$lidnummerKoppelingen[$nummer]
                                ]);

                                $kandidaat = $check->fetch(PDO::FETCH_ASSOC);

                                if ($kandidaat) {

                                    $zelfdePersoon =
                                        (string)$kandidaat['geboortedatum'] === $geboortedatum
                                        && importCsvKlein(
                                            trim((string)$kandidaat['roepnaam'])
                                        ) === importCsvKlein($roepnaam)
                                        && importCsvKlein(
                                            trim((string)$kandidaat['achternaam'])
                                        ) === importCsvKlein($achternaam);

                                    if ($zelfdePersoon) {

                                        $bestaandeDeelnemer = $kandidaat;

                                    } else {

                                        $controleId = hash(
                                            'sha256',
                                            $nummer . '|' . $naam . '|' . $geboortedatum
                                        );

                                        $lidnummerControles[$controleId] = [
                                            'lidnummer' => $nummer,
                                            'roepnaam' => $roepnaam,
                                            'voorvoegsel' => $voorvoegsel ?? '',
                                            'achternaam' => $achternaam,
                                            'geboortedatum' => $geboortedatum,
                                            'gekoppeld_deelnemer_id' => (int)$kandidaat['deelnemer_id'],
                                            'gevonden_op' => date('Y-m-d H:i:s')
                                        ];

                                        $lidnummerConflict = true;
                                    }
                                }

                                break;
                            }


                            if ($lidnummerConflict) {

                                $pdo->rollBack();

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Controle nodig: dit lidnummer is aan andere gegevens gekoppeld',
                                    'oranje'
                                ];

                                $aantalDubbel++;

                                continue;
                            }


                            // BESTAANDE DEELNEMER OP IDENTITEIT ZOEKEN
                            if ($bestaandeDeelnemer === null) {

                                $zoek = $pdo->prepare(
                                    "SELECT deelnemer_id, roepnaam, voorvoegsel,
                                            achternaam, geboortedatum
                                     FROM deelnemer
                                     WHERE LOWER(roepnaam) = LOWER(?)
                                       AND LOWER(COALESCE(voorvoegsel, '')) = LOWER(?)
                                       AND LOWER(achternaam) = LOWER(?)
                                       AND geboortedatum = ?
                                     LIMIT 2"
                                );

                                $zoek->execute([
                                    $roepnaam,
                                    (string)($voorvoegsel ?? ''),
                                    $achternaam,
                                    $geboortedatum
                                ]);

                                $kandidaten = $zoek->fetchAll(PDO::FETCH_ASSOC);

                                if (count($kandidaten) > 1) {

                                    $pdo->rollBack();

                                    $resultaten[] = [
                                        $regelNummer,
                                        $naam,
                                        'Controle nodig: meerdere deelnemers komen overeen',
                                        'oranje'
                                    ];

                                    $aantalDubbel++;

                                    continue;
                                }

                                $bestaandeDeelnemer = $kandidaten[0] ?? null;
                            }


                            // BESTAANDE OF NIEUWE DEELNEMER
                            if ($bestaandeDeelnemer !== null) {

                                $deelnemerId = (int)$bestaandeDeelnemer['deelnemer_id'];
                                $soort = 'bestaand';

                            } else {

                                $nieuw = $pdo->prepare(
                                    'INSERT INTO deelnemer
                                        (
                                            roepnaam,
                                            voorvoegsel,
                                            achternaam,
                                            geboortedatum,
                                            woonplaats,
                                            telefoon,
                                            geslacht,
                                            adres,
                                            postcode,
                                            telefoon2
                                        )
                                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                                );

                                $nieuw->execute([
                                    $roepnaam,
                                    $voorvoegsel,
                                    $achternaam,
                                    $geboortedatum,
                                    $woonplaats,
                                    $telefoon,
                                    $geslacht,
                                    $adres,
                                    $postcode,
                                    $telefoon2
                                ]);

                                $deelnemerId = (int)$pdo->lastInsertId();
                                $soort = 'nieuw';
                            }


                            // CONTROLEREN OF DEELNEMER AL IN DEZE EDITIE ZIT
                            $dubbelCheck = $pdo->prepare(
                                'SELECT inschrijving_id
                                 FROM inschrijving
                                 WHERE editie_id = ?
                                   AND deelnemer_id = ?
                                 LIMIT 1'
                            );

                            $dubbelCheck->execute([
                                $editieId,
                                $deelnemerId
                            ]);

                            if ($dubbelCheck->fetchColumn()) {

                                $pdo->rollBack();

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Overgeslagen: al ingeschreven voor deze editie',
                                    'oranje'
                                ];

                                $aantalDubbel++;

                                continue;
                            }


                            // INSCHRIJVING IN DE GEKOZEN EDITIE OPSLAAN
                            $inschrijving = $pdo->prepare(
                                'INSERT INTO inschrijving
                                    (
                                        editie_id,
                                        deelnemer_id,
                                        vereniging,
                                        kledingmaat,
                                        keeper_voorkeur
                                    )
                                 VALUES (?, ?, ?, ?, ?)'
                            );

                            $inschrijving->execute([
                                $editieId,
                                $deelnemerId,
                                $vereniging,
                                $kledingmaat,
                                $keeper
                            ]);

                            $pdo->commit();


                            // LIDNUMMERKOPPELINGEN BIJWERKEN
                            foreach ($oudeNummers as $nummer) {

                                if (
                                    !isset($nieuweLidnummerKoppelingen[$nummer])
                                    || (int)$nieuweLidnummerKoppelingen[$nummer] === $deelnemerId
                                ) {

                                    $nieuweLidnummerKoppelingen[$nummer] = $deelnemerId;
                                }
                            }


                            if ($soort === 'nieuw') {

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Nieuwe deelnemer en inschrijving opgeslagen',
                                    'groen'
                                ];

                                $aantalNieuw++;

                            } else {

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Bestaande deelnemer ingeschreven voor deze editie',
                                    'blauw'
                                ];

                                $aantalBestaand++;
                            }


                        } catch (Throwable $e) {

                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }

                            if (
                                $e instanceof PDOException
                                && (string)$e->getCode() === '23000'
                            ) {

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Overgeslagen: al ingeschreven voor deze editie',
                                    'oranje'
                                ];

                                $aantalDubbel++;

                            } else {

                                error_log(
                                    'CSV-import regel '
                                    . $regelNummer
                                    . ': '
                                    . $e->getMessage()
                                );

                                $resultaten[] = [
                                    $regelNummer,
                                    $naam,
                                    'Fout in de database; bekijk het PHP-foutlogboek',
                                    'rood'
                                ];

                                $aantalFout++;
                            }
                        }
                    }


                    // LIDNUMMERS EN CONTROLEPUNTEN OPSLAAN
                    if (
                        $nieuweLidnummerKoppelingen !== $lidnummerKoppelingen
                        || $lidnummerControles !== ($extraData['lidnummer_controles'] ?? [])
                    ) {

                        $extraData['lidnummers'] = $nieuweLidnummerKoppelingen;
                        $extraData['lidnummer_controles'] = $lidnummerControles;

                        try {

                            $opslag->schrijf($extraData);

                        } catch (Throwable $e) {

                            error_log(
                                'Lidnummeropslag: '
                                . $e->getMessage()
                            );

                            $melding = 'De deelnemers zijn verwerkt, maar de historische lidnummers of controlepunten konden niet worden opgeslagen. Controleer de map data.';
                        }
                    }


                    if ($melding === '') {

                        $melding = 'Import afgerond voor '
                            . $geselecteerdeEditie['naam']
                            . '.';
                    }
                }

            } catch (Throwable $e) {

                error_log(
                    'CSV-import: '
                    . $e->getMessage()
                );

                $melding = 'De import kon niet worden afgerond. Controleer het CSV-bestand en de database-instellingen.';

            } finally {

                fclose($bestand);
            }
        }
    }
}


// KLEUREN
$kleuren = [
    'groen' => '#2e7d32',
    'blauw' => '#1b4d5f',
    'oranje' => '#c77700',
    'rood' => '#b3222e'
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

    <?php include __DIR__ . '/../Includes/Navigatie.php'; ?>

    <main>

        <h1>CSV importeren</h1>

        <p class="page-intro">
            Kies de editie waarin je de deelnemers wilt inschrijven.
            Nieuwe deelnemers worden direct opgeslagen.
            Bestaande deelnemers worden automatisch herkend.
        </p>

        <?php if ($melding !== ''): ?>

            <div class="notice notice-info">
                <?= importCsvH($melding) ?>
            </div>

        <?php endif; ?>


        <form
            action="ImportCsv.php"
            method="post"
            enctype="multipart/form-data"
        >

            <?php csrfVeld(); ?>


            <label for="editie_id">
                Kies de editie
            </label>

            <select
                id="editie_id"
                name="editie_id"
                required
            >

                <option value="">
                    -- Kies een editie --
                </option>

                <?php foreach ($edities as $editieOptie): ?>

                    <option
                        value="<?= (int)$editieOptie['editie_id'] ?>"
                        <?= (
                            (int)$editieOptie['editie_id']
                            === $geselecteerdeEditieId
                        ) ? 'selected' : '' ?>
                    >

                        <?= importCsvH($editieOptie['naam']) ?>

                    </option>

                <?php endforeach; ?>

            </select>


            <label for="csvbestand">
                CSV-bestand
            </label>

            <input
                type="file"
                id="csvbestand"
                name="csvbestand"
                accept=".csv,text/csv"
                required
            >


            <button type="submit">
                Deelnemers importeren
            </button>

        </form>


        <?php if (count($resultaten) > 0): ?>

            <h2>Importresultaat</h2>

            <p>
                <strong><?= $aantalNieuw ?></strong> nieuw,
                <strong><?= $aantalBestaand ?></strong> bestaand,
                <strong><?= $aantalDubbel ?></strong> overgeslagen,
                <strong><?= $aantalFout ?></strong> fouten.
            </p>

            <div style="overflow-x:auto">

                <table>

                    <thead>
                        <tr>
                            <th>Regel</th>
                            <th>Naam</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($resultaten as $resultaat): ?>

                            <tr>

                                <td>
                                    <?= (int)($resultaat[0] ?? 0) ?>
                                </td>

                                <td>
                                    <?= importCsvH($resultaat[1] ?? '') ?>
                                </td>

                                <td style="color:<?= importCsvH(
                                    $kleuren[$resultaat[3] ?? ''] ?? '#333333'
                                ) ?>; font-weight:bold;">

                                    <?= importCsvH($resultaat[2] ?? '') ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            </div>

        <?php endif; ?>

    </main>

</body>
</html>