<?php
/**
 * Controleert alleen de databasestructuur; toont geen deelnemers- of accountgegevens.
 * Uitvoeren vanuit de projectmap: php Scripts/controleer-database.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../Database/Connection.php';

$verwacht = [
    'editie' => [
        'editie_id', 'naam', 'begindatum', 'einddatum', 'capaciteit_deelnemers',
    ],
    'account' => [
        'account_id', 'email', 'wachtwoord_hash', 'rol', 'kaderlid_id', 'actief',
    ],
    'kaderlid' => [
        'kaderlid_id',
    ],
    'deelnemer' => [
        'deelnemer_id', 'roepnaam', 'achternaam',
    ],
    'inschrijving' => [
        'inschrijving_id', 'editie_id', 'deelnemer_id', 'status',
    ],
    'basisteam' => [
        'basisteam_id', 'editie_id', 'naam', 'doel_aantal_deelnemers', 'kleedlokaal',
    ],
    'kaderlid_toewijzing' => [
        'editie_id', 'kaderlid_id', 'basisteam_id', 'rol',
    ],
    'veld' => [
        'veld_id', 'editie_id', 'naam',
    ],
    'wedstrijdteam' => [
        'wedstrijdteam_id', 'editie_id', 'editie_toernooi_id', 'toernooi_ploeg_id', 'basisteam_id',
    ],
    'wedstrijd' => [
        'wedstrijd_id', 'editie_id', 'editie_toernooi_id',
        'thuis_wedstrijdteam_id', 'uit_wedstrijdteam_id', 'veld_id', 'gepland_vanaf',
        'status', 'score_thuis', 'score_uit', 'score_versie', 'gestart_op', 'afgerond_op',
    ],
    'score_wijziging' => [
        'wedstrijd_id', 'gewijzigd_op', 'score_thuis_na', 'score_uit_na',
        'bron', 'account_id', 'opmerking',
    ],
];

try {
    $dbInfo = $pdo->query('SELECT DATABASE() AS database_naam, VERSION() AS mysql_versie')->fetch(PDO::FETCH_ASSOC);
    fwrite(STDOUT, "Database: {$dbInfo['database_naam']}\nMySQL/MariaDB: {$dbInfo['mysql_versie']}\n\n");

    $tabellen = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $tabellenLookup = array_fill_keys($tabellen, true);
    $problemen = 0;

    foreach ($verwacht as $tabel => $kolommen) {
        fwrite(STDOUT, "Tabel {$tabel}: ");
        if (!isset($tabellenLookup[$tabel])) {
            fwrite(STDOUT, "ONTBREEKT\n");
            $problemen++;
            continue;
        }

        $beschikbareKolommen = $pdo->query("SHOW COLUMNS FROM `$tabel`")->fetchAll(PDO::FETCH_COLUMN);
        $ontbrekend = array_values(array_diff($kolommen, $beschikbareKolommen));

        if ($ontbrekend) {
            fwrite(STDOUT, "kolommen ontbreken: " . implode(', ', $ontbrekend) . "\n");
            $problemen++;
        } else {
            fwrite(STDOUT, "OK\n");
        }

        if ($tabel === 'wedstrijd') {
            $statusKolom = $pdo->query("SHOW COLUMNS FROM `wedstrijd` LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
            fwrite(STDOUT, "  statuskolomtype: " . ($statusKolom['Type'] ?? 'onbekend') . "\n");
        }
    }

    fwrite(STDOUT, "\n");
    if ($problemen === 0) {
        fwrite(STDOUT, "Structuurcontrole: alle gecontroleerde tabellen en kolommen zijn aanwezig.\n");
    } else {
        fwrite(STDOUT, "Structuurcontrole: {$problemen} probleem/problemen gevonden. Deel deze uitvoer om de databasequeries gericht te kunnen aanpassen.\n");
        exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "Databasecontrole mislukt: " . $e->getMessage() . "\n");
    exit(1);
}
