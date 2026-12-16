<?php
require_once __DIR__ . '/Includes/Beveiliging.php';
$ingelogd = !empty($_SESSION['account_id']);
if ($ingelogd) { vereistBeheerToegang(); }
$stats = ['deelnemers' => 0, 'teams' => 0, 'kaderleden' => 0, 'wedstrijden' => 0];
$editieNaam = 'Geen editie ingesteld';
$importPad = 'Pages/ImportCsv.php';

if ($ingelogd) {
    require_once __DIR__ . '/Database/Connection.php';
    require_once __DIR__ . '/Includes/Edities.php';
    try {
        $editie = haalGeselecteerdeEditie($pdo);
        if ($editie) {
            $editieId = (int) $editie['editie_id'];
            $editieNaam = (string) $editie['naam'];
            $queries = [
                'deelnemers' => ["SELECT COUNT(*) FROM inschrijving WHERE editie_id = ? AND status = 'INGESCHREVEN'", $editieId],
                'teams' => ["SELECT COUNT(*) FROM basisteam WHERE editie_id = ?", $editieId],
                'kaderleden' => ["SELECT COUNT(*) FROM kaderlid", null],
                'wedstrijden' => ["SELECT COUNT(*) FROM wedstrijd WHERE editie_id = ?", $editieId],
            ];
            foreach ($queries as $key => [$sql, $param]) {
                $stmt = $pdo->prepare($sql);
                $param === null ? $stmt->execute() : $stmt->execute([$param]);
                $stats[$key] = (int) $stmt->fetchColumn();
            }
            if (!empty($editie['begindatum'])) {
                $editieNaam .= ' · ' . date('Y', strtotime($editie['begindatum']));
            }
        }
    } catch (PDOException $e) {
        $dashboardFout = 'De gegevens konden niet worden geladen. Controleer de databaseverbinding.';
    }
}
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overzicht | Jeugdvoetbaldagen</title>
    <link rel="stylesheet" href="Css/Stylesheet.css">
</head>
<body>
<?php include __DIR__ . '/Includes/Navigatie.php'; ?>
<main class="dashboard">
    <?php if (!$ingelogd): ?>
        <section class="welcome-panel">
            <span class="eyebrow">Beheeromgeving</span>
            <h1>Jeugdvoetbaldagen</h1>
            <p>De centrale plek voor de organisatie. Log in om deelnemers, teams, kaderleden, lunchbestellingen en toernooien te beheren.</p>
            <button type="button" onclick="accountOpen('loginModal')">Inloggen</button>
        </section>
    <?php else: ?>
        <section class="dashboard-head">
            <div>
                <span class="eyebrow">Beheeromgeving / <?= h($editieNaam) ?></span>
                <h1>Goedemorgen!</h1>
                <p>Hier vind je alles wat je nodig hebt om de voetbaldagen soepel te organiseren. De gekozen editie blijft actief terwijl je door het beheersysteem navigeert.</p>
            </div>
            <a class="button" href="Pages/Edities.php">Edities &amp; resultaten bekijken</a>
            <a class="button" href="<?= h($importPad) ?>">+ Inschrijvingen importeren</a>
        </section>

        <?php if (!empty($dashboardFout)): ?>
            <div class="notice notice-warning"><?= h($dashboardFout) ?></div>
        <?php endif; ?>

        <section class="stats-grid">
            <a class="stat-card" href="Pages/Deelnemers.php"><span>Deelnemers</span><strong><?= $stats['deelnemers'] ?></strong><small>Ingeschreven voor deze editie</small></a>
            <a class="stat-card" href="Pages/Teams.php"><span>Teams</span><strong><?= $stats['teams'] ?></strong><small>Basisteams aangemaakt</small></a>
            <a class="stat-card" href="Pages/Kaderleden.php"><span>Kaderleden</span><strong><?= $stats['kaderleden'] ?></strong><small>In het systeem</small></a>
            <a class="stat-card" href="Pages/Wedstrijden.php"><span>Wedstrijden</span><strong><?= $stats['wedstrijden'] ?></strong><small>Gepland en gespeeld</small></a>
        </section>

        <section class="dashboard-section">
            <div class="section-heading">
                <div><span class="eyebrow">Snel naar</span><h2>Wat wil je doen?</h2></div>
            </div>
            <div class="action-grid">
                <a class="action-card" href="Pages/ImportCsv.php"><span class="action-icon">01</span><div><strong>Inschrijvingen importeren</strong><small>CSV-bestand uploaden en eerst controleren.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Deelnemers.php"><span class="action-icon">02</span><div><strong>Deelnemers bekijken</strong><small>Zoek gegevens op en bekijk inschrijvingen.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Indelen.php"><span class="action-icon">03</span><div><strong>Teams indelen</strong><small>Maak teams en pas de verdeling handmatig aan.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Kaderleden.php"><span class="action-icon">04</span><div><strong>Kaderleden beheren</strong><small>Beheer begeleiders en hun gegevens.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Broodjes.php"><span class="action-icon">05</span><div><strong>Broodjesbestellingen</strong><small>Bekijk aantallen en bestellingen per dag.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Wedstrijden.php"><span class="action-icon">06</span><div><strong>Toernooien & wedstrijden</strong><small>Teams koppelen, wedstrijden plannen en scores bijhouden.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Activiteiten.php"><span class="action-icon">07</span><div><strong>Activiteiten & gedrag</strong><small>Scores, teamwensen en gedragspuntaftrek.</small></div><span class="action-arrow">→</span></a>
                <a class="action-card" href="Pages/Exports.php"><span class="action-icon">08</span><div><strong>Exporteren</strong><small>Kledinglijst en deelnameoverzicht.</small></div><span class="action-arrow">→</span></a>
            </div>
        </section>
        <section class="workflow-panel">
            <span class="eyebrow">Werkwijze</span>
            <h2>Van inschrijving tot voetbaldagen</h2>
            <div class="workflow-steps">
                <div><b>1</b><strong>Importeren</strong><small>Haal de CSV uit het bestaande inschrijfsysteem en controleer de import.</small></div>
                <div><b>2</b><strong>Voorbereiden</strong><small>Controleer deelnemers, kaderleden en teamindeling.</small></div>
                <div><b>3</b><strong>Organiseren</strong><small>Verwerk lunch, toernooien, wedstrijden en scores.</small></div>
                <div><b>4</b><strong>Exporteren</strong><small>Maak de gegevens gereed voor de verdere administratie.</small></div>
            </div>
        </section>
    <?php endif; ?>
</main>
</body>
</html>