<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistBeheerToegang();
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Includes/Edities.php';
$editie = haalGeselecteerdeEditie($pdo);
if (!$editie) exit('Er is nog geen editie aangemaakt.');
$editieId = (int) $editie['editie_id'];
$type = $_GET['export'] ?? '';
if ($type === 'kleding') {
    $stmt = $pdo->prepare("SELECT d.roepnaam, d.voorvoegsel, d.achternaam, i.kledingmaat, i.vereniging, i.keeper_voorkeur,
            COALESCE(h.aantal_edities, 0) AS aantal_edities, b.naam AS basisteam
        FROM inschrijving i JOIN deelnemer d ON d.deelnemer_id = i.deelnemer_id
        LEFT JOIN basisteam_deelnemer bd ON bd.inschrijving_id = i.inschrijving_id AND bd.editie_id = i.editie_id
        LEFT JOIN basisteam b ON b.basisteam_id = bd.basisteam_id
        LEFT JOIN (SELECT deelnemer_id, COUNT(DISTINCT editie_id) AS aantal_edities FROM inschrijving WHERE status = 'INGESCHREVEN' GROUP BY deelnemer_id) h ON h.deelnemer_id = d.deelnemer_id
        WHERE i.editie_id = ? AND i.status = 'INGESCHREVEN' ORDER BY i.kledingmaat, d.achternaam, d.roepnaam");
    $stmt->execute([$editieId]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="kledinglijst-' . $editieId . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Roepnaam', 'Voorvoegsel', 'Achternaam', 'Kledingmaat', 'Vereniging', 'Keeper', 'Aantal edities', 'Basisteam'], ';');
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) fputcsv($out, [$r['roepnaam'], $r['voorvoegsel'], $r['achternaam'], $r['kledingmaat'], $r['vereniging'], (int)$r['keeper_voorkeur'] ? 'Ja' : 'Nee', $r['aantal_edities'], $r['basisteam']], ';');
    fclose($out);
    exit;
}
?>
<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Exports</title><link rel="stylesheet" href="../Css/Stylesheet.css?v=12"></head><body>
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main style="max-width:900px;margin:36px auto;padding:0 20px"><h1>Exporteren</h1><p><?= h($editie['naam']) ?></p>
<section class="card"><h2>Kledingleverancier</h2><p>Download een lijst met deelnemers, kledingmaat, vereniging, keepervoorkeur, basisteam en het aantal edities waaraan ze hebben meegedaan.</p><a class="button" href="?export=kleding">Download kledinglijst (CSV)</a></section>
<section class="card"><h2>e-Boekhouden</h2><p>Een betrouwbare e-Boekhouden-export is nog niet ingericht. Daarvoor moet eerst de exacte CSV-indeling van e-Boekhouden worden vastgelegd en getest. Er worden nu geen betaal- of IBAN-gegevens geëxporteerd.</p></section>
<section class="card"><h2>Historische deelname</h2><p>Bekijk de aantallen en uitslagen per editie op de pagina <a href="Edities.php">Edities &amp; resultaten</a>. De deelnamehistorie wordt berekend vanuit de inschrijvingen in de database.</p></section>
</main></body></html>
