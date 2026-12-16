<?php

/**
 * CSV-import voor Jeugdvoetbaldagen.
 * Behoudt: testmodus, nieuwe/bestaande deelnemers, dubbele inschrijvingen,
 * keepervoorkeur, lidnummerkoppelingen en importresultaten.
 */

// Alle weergavevariabelen direct initialiseren.
$melding = '';
$resultaten = [];
$aantalNieuw = 0;
$aantalBestaand = 0;
$aantalDubbel = 0;
$aantalFout = 0;
$testModus = false;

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

/**
 * Zet een datum uit CSV om naar YYYY-MM-DD.
 */
function csvImportMaakDatum(string $waarde): ?string
{
    $waarde = trim($waarde);

    if ($waarde === '') {
        return null;
    }

    $formaten = ['Y-m-d', 'd-m-Y', 'j-n-Y', 'd/m/Y', 'j/n/Y'];

    foreach ($formaten as $formaat) {
        $datum = DateTime::createFromFormat('!' . $formaat, $waarde);
        $fouten = DateTime::getLastErrors();

        $heeftFouten = is_array($fouten)
            && (
                ($fouten['warning_count'] ?? 0) > 0
                || ($fouten['error_count'] ?? 0) > 0
            );

        if (
            $datum instanceof DateTime
            && !$heeftFouten
            && $datum->format($formaat) === $waarde
        ) {
            return $datum->format('Y-m-d');
        }
    }

    return null;
}

/**
 * Lege CSV-waarden opslaan als NULL.
 */
function csvImportLeegNaarNull($waarde): ?string
{
    $waarde = trim((string)($waarde ?? ''));

    return $waarde === '' ? null : $waarde;
}

/**
 * Vergelijk namen ongevoelig voor hoofdletters.
 */
function csvImportKlein(string $waarde): string
{
    return function_exists('mb_strtolower')
        ? mb_strtolower($waarde, 'UTF-8')
        : strtolower($waarde);
}

/**
 * Voeg één regel toe aan het importoverzicht.
 */
function csvImportResultaat(
    array &$resultaten,
    int &$teller,
    int $regel,
    string $naam,
    string $status,
    string $kleur
): void {
    $resultaten[] = [$regel, $naam, $status, $kleur];
    $teller++;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $testModus = isset($_POST['testmodus']);

    // Upload controleren.
    $uploadFout = $_FILES['csvbestand']['error'] ?? UPLOAD_ERR_NO_FILE;
    $uploadGrootte = (int)($_FILES['csvbestand']['size'] ?? 0);
    $tijdelijkBestand = $_FILES['csvbestand']['tmp_name'] ?? '';

    if (
        $uploadFout !== UPLOAD_ERR_OK
        || $tijdelijkBestand === ''
        || !is_uploaded_file($tijdelijkBestand)
    ) {
        $melding = 'Upload mislukt. Kies opnieuw een CSV-bestand.';
    } elseif ($uploadGrootte <= 0 || $uploadGrootte > 5 * 1024 * 1024) {

        $melding = 'Het CSV-bestand is leeg of groter dan 5 MB.';
    } else {

        $bestand = fopen($tijdelijkBestand, 'r');

        if ($bestand === false) {

            $melding = 'Het CSV-bestand kon niet worden geopend.';
        } else {

            try {

                // Bepaal het scheidingsteken aan de hand van de eerste niet-lege regel.
                $eersteRegel = '';

                while (($regel = fgets($bestand)) !== false) {
                    if (trim($regel) !== '') {
                        $eersteRegel = $regel;
                        break;
                    }
                }

                $scheidingstekens = [';', ',', "\t"];
                $scheiding = ';';
                $meesteKolommen = 0;

                foreach ($scheidingstekens as $kandidaat) {

                    $velden = str_getcsv(
                        $eersteRegel,
                        $kandidaat,
                        '"',
                        '\\'
                    );

                    $aantalVelden = is_array($velden)
                        ? count($velden)
                        : 0;

                    if ($aantalVelden > $meesteKolommen) {
                        $meesteKolommen = $aantalVelden;
                        $scheiding = $kandidaat;
                    }
                }

                rewind($bestand);

                // Kopregel lezen; lege regels bovenaan overslaan.
                $kop = false;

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

                // BOM, spaties en hoofdletters uit kopnamen verwijderen.
                foreach ($kop as $index => $kolomNaam) {

                    $kolomNaam = (string)($kolomNaam ?? '');

                    if ($index === 0) {
                        $kolomNaam = preg_replace(
                            '/^\xEF\xBB\xBF/',
                            '',
                            $kolomNaam
                        ) ?? $kolomNaam;
                    }

                    $kop[$index] = strtolower(trim($kolomNaam));
                }

                $verplicht = [
                    'roepnaam',
                    'achternaam',
                    'geboortedatum'
                ];

                $ontbrekendeKolommen = array_values(
                    array_diff($verplicht, $kop)
                );

                if (count($kop) === 0) {

                    $melding = 'Het CSV-bestand bevat geen kolomkopregel.';
                } elseif (count($ontbrekendeKolommen) > 0) {

                    $melding = 'Deze kolommen ontbreken in je CSV: '
                        . implode(', ', $ontbrekendeKolommen);
                } else {

                    // Nieuwste editie selecteren.
                    $editieQuery = $pdo->query(
                        'SELECT editie_id
                         FROM editie
                         ORDER BY begindatum DESC
                         LIMIT 1'
                    );

                    $editie = $editieQuery->fetch(PDO::FETCH_ASSOC);

                    if (!$editie) {

                        $melding = 'Er is nog geen editie aangemaakt in de database.';
                    } else {

                        $editieId = (int)$editie['editie_id'];
                        $regelNummer = 1;
                        $gezienInBestand = [];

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

                            // Lege regels negeren.
                            if (
                                count($rij) === 1
                                && trim((string)($rij[0] ?? '')) === ''
                            ) {
                                continue;
                            }

                            // Elke rij moet evenveel waarden hebben als de kopregel.
                            if (count($rij) !== count($kop)) {

                                csvImportResultaat(
                                    $resultaten,
                                    $aantalFout,
                                    $regelNummer,
                                    '-',
                                    'Fout: aantal kolommen klopt niet',
                                    'rood'
                                );

                                continue;
                            }

                            $rijData = array_combine($kop, $rij);

                            if (!is_array($rijData)) {

                                csvImportResultaat(
                                    $resultaten,
                                    $aantalFout,
                                    $regelNummer,
                                    '-',
                                    'Fout: CSV-regel kon niet worden gelezen',
                                    'rood'
                                );

                                continue;
                            }

                            foreach ($rijData as $veld => $waarde) {
                                $rijData[$veld] = trim((string)($waarde ?? ''));
                            }

                            $roepnaam = $rijData['roepnaam'] ?? '';
                            $achternaam = $rijData['achternaam'] ?? '';

                            $geboortedatum = csvImportMaakDatum(
                                $rijData['geboortedatum'] ?? ''
                            );

                            $naam = trim($roepnaam . ' ' . $achternaam);

                            // Lidnummers uit de verschillende mogelijke CSV-kolommen halen.
                            $lidnummer = trim((string)(
                                $rijData['lidnummer']
                                ?? $rijData['lidnummer_oud']
                                ?? $rijData['oud_lidnummer']
                                ?? ''
                            ));

                            $oudeLidnummers = preg_split(
                                '/[|,;\s]+/',
                                trim((string)($rijData['oude_lidnummers'] ?? '')),
                                -1,
                                PREG_SPLIT_NO_EMPTY
                            ) ?: [];

                            if ($lidnummer !== '') {
                                $oudeLidnummers[] = $lidnummer;
                            }

                            $oudeLidnummers = array_values(
                                array_unique(
                                    array_filter(
                                        array_map('trim', $oudeLidnummers)
                                    )
                                )
                            );

                            if (
                                $roepnaam === ''
                                || $achternaam === ''
                                || $geboortedatum === null
                            ) {

                                csvImportResultaat(
                                    $resultaten,
                                    $aantalFout,
                                    $regelNummer,
                                    $naam,
                                    'Fout: naam of geboortedatum ontbreekt of is ongeldig',
                                    'rood'
                                );

                                continue;
                            }

                            // Dezelfde persoon niet tweemaal uit één CSV-bestand importeren.
                            $voorvoegselRuw = trim(
                                (string)($rijData['voorvoegsel'] ?? '')
                            );

                            $identiteit = csvImportKlein(
                                $roepnaam
                                    . '|'
                                    . $voorvoegselRuw
                                    . '|'
                                    . $achternaam
                                    . '|'
                                    . $geboortedatum
                            );

                            if (isset($gezienInBestand[$identiteit])) {

                                csvImportResultaat(
                                    $resultaten,
                                    $aantalDubbel,
                                    $regelNummer,
                                    $naam,
                                    'Dubbele regel in dit CSV-bestand; overgeslagen',
                                    'oranje'
                                );

                                continue;
                            }

                            $gezienInBestand[$identiteit] = true;

                            // Optionele deelnemergegevens.
                            $voorvoegsel = csvImportLeegNaarNull(
                                $rijData['voorvoegsel'] ?? ''
                            );

                            $woonplaats = csvImportLeegNaarNull(
                                $rijData['woonplaats'] ?? ''
                            );

                            $telefoon = csvImportLeegNaarNull(
                                $rijData['telefoon'] ?? ''
                            );

                            $telefoon2 = csvImportLeegNaarNull(
                                $rijData['telefoon2'] ?? ''
                            );

                            $adres = csvImportLeegNaarNull(
                                $rijData['adres'] ?? ''
                            );

                            $postcode = csvImportLeegNaarNull(
                                $rijData['postcode'] ?? ''
                            );

                            $vereniging = csvImportLeegNaarNull(
                                $rijData['vereniging'] ?? ''
                            );

                            $kledingmaat = csvImportLeegNaarNull(
                                $rijData['kledingmaat'] ?? ''
                            );

                            // Geslacht normaliseren.
                            $geslachtTekst = csvImportKlein(
                                trim((string)($rijData['geslacht'] ?? ''))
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

                            // Keepervoorkeur normaliseren.
                            $keeperTekst = csvImportKlein(
                                trim((string)($rijData['keeper'] ?? ''))
                            );

                            $keeper = in_array(
                                $keeperTekst,
                                ['ja', '1', 'x', 'true', 'yes'],
                                true
                            ) ? 1 : 0;

                            try {

                                $bestaandeDeelnemer = null;
                                $lidnummerConflict = false;

                                // Eerst bestaande lidnummerkoppelingen controleren.
                                foreach ($oudeLidnummers as $nummer) {

                                    if (!isset($lidnummerKoppelingen[$nummer])) {
                                        continue;
                                    }

                                    $gekoppeldDeelnemerId = (int)$lidnummerKoppelingen[$nummer];

                                    $controleQuery = $pdo->prepare(
                                        'SELECT deelnemer_id, roepnaam, voorvoegsel,
                                                achternaam, geboortedatum
                                         FROM deelnemer
                                         WHERE deelnemer_id = ?'
                                    );

                                    $controleQuery->execute([
                                        $gekoppeldDeelnemerId
                                    ]);

                                    $gekoppeldeDeelnemer = $controleQuery->fetch(
                                        PDO::FETCH_ASSOC
                                    );

                                    if (!$gekoppeldeDeelnemer) {
                                        break;
                                    }

                                    $zelfdePersoon =
                                        (string)$gekoppeldeDeelnemer['geboortedatum'] === $geboortedatum
                                        && csvImportKlein(
                                            trim((string)$gekoppeldeDeelnemer['roepnaam'])
                                        ) === csvImportKlein($roepnaam)
                                        && csvImportKlein(
                                            trim((string)$gekoppeldeDeelnemer['achternaam'])
                                        ) === csvImportKlein($achternaam);

                                    if ($zelfdePersoon) {

                                        $bestaandeDeelnemer = $gekoppeldeDeelnemer;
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
                                            'gekoppeld_deelnemer_id' => $gekoppeldDeelnemerId,
                                            'gevonden_op' => date('Y-m-d H:i:s')
                                        ];

                                        $lidnummerConflict = true;
                                    }

                                    break;
                                }

                                if ($lidnummerConflict) {

                                    csvImportResultaat(
                                        $resultaten,
                                        $aantalDubbel,
                                        $regelNummer,
                                        $naam,
                                        'Controle nodig: dit lidnummer is aan andere gegevens gekoppeld',
                                        'oranje'
                                    );

                                    continue;
                                }

                                // Als er geen geldige lidnummerkoppeling is, zoek op volledige identiteit.
                                if ($bestaandeDeelnemer === null) {

                                    $zoekQuery = $pdo->prepare(
                                        "SELECT deelnemer_id, roepnaam, voorvoegsel,
                                                achternaam, geboortedatum
                                         FROM deelnemer
                                         WHERE LOWER(roepnaam) = LOWER(?)
                                           AND LOWER(COALESCE(voorvoegsel, '')) = LOWER(?)
                                           AND LOWER(achternaam) = LOWER(?)
                                           AND geboortedatum = ?
                                         LIMIT 2"
                                    );

                                    $zoekQuery->execute([
                                        $roepnaam,
                                        (string)($voorvoegsel ?? ''),
                                        $achternaam,
                                        $geboortedatum
                                    ]);

                                    $gevondenDeelnemers = $zoekQuery->fetchAll(
                                        PDO::FETCH_ASSOC
                                    );

                                    if (count($gevondenDeelnemers) > 1) {

                                        csvImportResultaat(
                                            $resultaten,
                                            $aantalDubbel,
                                            $regelNummer,
                                            $naam,
                                            'Controle nodig: meerdere deelnemers komen overeen',
                                            'oranje'
                                        );

                                        continue;
                                    }

                                    $bestaandeDeelnemer = $gevondenDeelnemers[0] ?? null;
                                }

                                // De deelnemer opzoeken of nieuw aanmaken.
                                if ($bestaandeDeelnemer !== null) {

                                    $deelnemerId = (int)$bestaandeDeelnemer['deelnemer_id'];
                                    $soortDeelnemer = 'bestaand';
                                } else {

                                    $soortDeelnemer = 'nieuw';
                                }

                                // Per regel in een transactie, zodat testmodus exact kan terugdraaien.
                                $pdo->beginTransaction();

                                if ($soortDeelnemer === 'nieuw') {

                                    $nieuwQuery = $pdo->prepare(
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

                                    $nieuwQuery->execute([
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
                                }

                                // Inschrijving voor de geselecteerde nieuwste editie toevoegen.
                                $inschrijvingQuery = $pdo->prepare(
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

                                $inschrijvingQuery->execute([
                                    $editieId,
                                    $deelnemerId,
                                    $vereniging,
                                    $kledingmaat,
                                    $keeper
                                ]);

                                if ($testModus) {

                                    $pdo->rollBack();
                                } else {

                                    $pdo->commit();

                                    // Lidnummers pas koppelen na een echte import.
                                    foreach ($oudeLidnummers as $nummer) {

                                        if (
                                            !isset($nieuweLidnummerKoppelingen[$nummer])
                                            || (int)$nieuweLidnummerKoppelingen[$nummer] === $deelnemerId
                                        ) {
                                            $nieuweLidnummerKoppelingen[$nummer] = $deelnemerId;
                                        }
                                    }
                                }

                                if ($soortDeelnemer === 'nieuw') {

                                    csvImportResultaat(
                                        $resultaten,
                                        $aantalNieuw,
                                        $regelNummer,
                                        $naam,
                                        'Nieuwe deelnemer + inschrijving',
                                        'groen'
                                    );
                                } else {

                                    csvImportResultaat(
                                        $resultaten,
                                        $aantalBestaand,
                                        $regelNummer,
                                        $naam,
                                        'Bestaande deelnemer gekoppeld; inschrijving toegevoegd',
                                        'blauw'
                                    );
                                }
                            } catch (Throwable $fout) {

                                if ($pdo->inTransaction()) {
                                    $pdo->rollBack();
                                }

                                $sqlState = $fout instanceof PDOException
                                    ? (string)$fout->getCode()
                                    : '';

                                if ($sqlState === '23000') {

                                    csvImportResultaat(
                                        $resultaten,
                                        $aantalDubbel,
                                        $regelNummer,
                                        $naam,
                                        'Overgeslagen: al ingeschreven voor deze editie',
                                        'oranje'
                                    );
                                } else {

                                    error_log(
                                        'CSV-import regel '
                                            . $regelNummer
                                            . ': '
                                            . $fout->getMessage()
                                    );

                                    csvImportResultaat(
                                        $resultaten,
                                        $aantalFout,
                                        $regelNummer,
                                        $naam,
                                        'Fout in de database; bekijk het PHP-foutlogboek',
                                        'rood'
                                    );
                                }
                            }
                        }

                        // Lidnummers en eventuele conflictcontroles bewaren bij een echte import.
                        if (
                            !$testModus
                            && (
                                $nieuweLidnummerKoppelingen !== $lidnummerKoppelingen
                                || $lidnummerControles !== ($extraData['lidnummer_controles'] ?? [])
                            )
                        ) {

                            $extraData['lidnummers'] = $nieuweLidnummerKoppelingen;
                            $extraData['lidnummer_controles'] = $lidnummerControles;

                            try {

                                $opslag->schrijf($extraData);
                            } catch (Throwable $opslagFout) {

                                error_log(
                                    'Lidnummeropslag: '
                                        . $opslagFout->getMessage()
                                );

                                $melding = 'De deelnemers zijn verwerkt, maar de historische lidnummers of controlepunten konden niet worden opgeslagen. Controleer de map data.';
                            }
                        }
                    }
                }
            } catch (Throwable $fout) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log('CSV-import: ' . $fout->getMessage());

                $melding = 'De import kon niet worden uitgevoerd. Controleer het CSV-bestand en de database-instellingen.';
            } finally {

                fclose($bestand);
            }
        }
    }
}

// Veiligheidsnet voor alle variabelen die in de HTML worden getoond.
$melding = isset($melding) && is_string($melding) ? $melding : '';
$resultaten = isset($resultaten) && is_array($resultaten) ? $resultaten : [];

$aantalNieuw = isset($aantalNieuw) ? (int)$aantalNieuw : 0;
$aantalBestaand = isset($aantalBestaand) ? (int)$aantalBestaand : 0;
$aantalDubbel = isset($aantalDubbel) ? (int)$aantalDubbel : 0;
$aantalFout = isset($aantalFout) ? (int)$aantalFout : 0;

$testModus = isset($testModus) ? (bool)$testModus : false;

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
            Importeer hier het CSV-bestand uit het bestaande inschrijfsysteem.
            Deelnemers komen na de controle in de database.
        </p>

        <div class="notice notice-info">
            <strong>Veilig importeren</strong><br>
            Laat "Alleen testen" aangevinkt om eerst te controleren.
            Pas als het resultaat klopt, haal je het vinkje weg en voer je de import opnieuw uit.
            De import herkent minimaal roepnaam, achternaam en geboortedatum.
            Historische lidnummers kunnen worden meegegeven als lidnummer of oude_lidnummers.
            Conflicten kun je controleren op de pagina Lidnummers.
        </div>

        <form action="ImportCsv.php" method="post" enctype="multipart/form-data">

            <?php csrfVeld(); ?>

            <label for="csvbestand">CSV-bestand</label>

            <input
                type="file"
                id="csvbestand"
                name="csvbestand"
                accept=".csv,text/csv"
                required>

            <label>
                <input
                    type="checkbox"
                    name="testmodus"
                    value="1"
                    checked>
                Alleen testen — niets opslaan
            </label>

            <input type="submit" value="Importeren">

        </form>

        <?php if ($melding !== ''): ?>

            <p style="color:#b3222e; font-weight:bold;">
                <?= htmlspecialchars(
                    $melding,
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                ) ?>
            </p>

        <?php endif; ?>

        <?php if (count($resultaten) > 0): ?>

            <h2>
                Resultaat
                <?= $testModus ? '(test, niets opgeslagen)' : '' ?>
            </h2>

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

                    <?php foreach ($resultaten as $resultaat): ?>

                        <tr>

                            <td>
                                <?= (int)($resultaat[0] ?? 0) ?>
                            </td>

                            <td>
                                <?= htmlspecialchars(
                                    (string)($resultaat[1] ?? ''),
                                    ENT_QUOTES | ENT_SUBSTITUTE,
                                    'UTF-8'
                                ) ?>
                            </td>

                            <td style="color:<?= htmlspecialchars(
                                                    $kleuren[$resultaat[3] ?? ''] ?? '#333333',
                                                    ENT_QUOTES,
                                                    'UTF-8'
                                                ) ?>; font-weight:bold;">

                                <?= htmlspecialchars(
                                    (string)($resultaat[2] ?? ''),
                                    ENT_QUOTES | ENT_SUBSTITUTE,
                                    'UTF-8'
                                ) ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </main>

</body>

</html> 