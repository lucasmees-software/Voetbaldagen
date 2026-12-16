<?php
/**
 * Maakt uitsluitend herkenbare test-edities aan.
 *
 * Windows Laragon (vanuit de projectmap):
 *   set JVD_SEED_DEMO_EDITIONS=1
 *   php Scripts/maak-test-edities.php
 *
 * Dit script is alleen via CLI uitvoerbaar en voegt geen deelnemers of
 * wedstrijdgegevens toe aan de operationele tabellen.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('JVD_SEED_DEMO_EDITIONS') !== '1') {
    fwrite(STDERR, "Veiligheidscontrole: stel JVD_SEED_DEMO_EDITIONS=1 in om test-edities toe te voegen.\n");
    exit(1);
}

require_once __DIR__ . '/../Database/Connection.php';

try {
    $kolommen = $pdo->query('SHOW COLUMNS FROM editie')->fetchAll(PDO::FETCH_COLUMN);
    $vereist = ['naam', 'begindatum', 'einddatum', 'capaciteit_deelnemers'];
    $ontbreekt = array_values(array_diff($vereist, $kolommen));

    if ($ontbreekt) {
        throw new RuntimeException(
            'De tabel editie mist verwachte kolommen: ' . implode(', ', $ontbreekt)
        );
    }

    $testEdities = [
        ['DEMO 2023 - Historische testresultaten', '2023-07-10', '2023-07-14', 160],
        ['DEMO 2024 - Historische testresultaten', '2024-07-08', '2024-07-12', 170],
        ['DEMO 2025 - Historische testresultaten', '2025-07-07', '2025-07-11', 180],
    ];

    $controle = $pdo->prepare('SELECT editie_id FROM editie WHERE naam = ? LIMIT 1');
    $toevoegen = $pdo->prepare(
        'INSERT INTO editie (naam, begindatum, einddatum, capaciteit_deelnemers)
         VALUES (?, ?, ?, ?)'
    );

    $aantal = 0;
    $pdo->beginTransaction();

    foreach ($testEdities as $editie) {
        $controle->execute([$editie[0]]);
        if ($controle->fetchColumn()) {
            fwrite(STDOUT, "Bestaat al, overgeslagen: {$editie[0]}\n");
            continue;
        }

        $toevoegen->execute($editie);
        $aantal++;
        fwrite(STDOUT, "Aangemaakt: {$editie[0]}\n");
    }

    $pdo->commit();
    fwrite(STDOUT, "\nKlaar. {$aantal} test-edities toegevoegd.\n");
    fwrite(STDOUT, "De DEMO-resultaten op Edities.php zijn fictieve voorbeeldcijfers.\n");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Test-edities aanmaken mislukt: " . $e->getMessage() . "\n");
    exit(1);
}
