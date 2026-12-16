<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistBeheerToegang();
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Includes/Edities.php';

$edities = haalEdities($pdo);
$editie = haalGeselecteerdeEditie($pdo);

if (!$editie) {
    $fout = 'Er zijn nog geen edities aangemaakt. Maak eerst een editie aan in de database.';
    $editieId = 0;
} else {
    $fout = '';
    $editieId = (int) $editie['editie_id'];
}

$demoBestand = __DIR__ . '/../data/demo-resultaten.json';
$demoData = [];
if (is_file($demoBestand)) {
    $gelezen = json_decode((string) file_get_contents($demoBestand), true);
    if (is_array($gelezen)) {
        $demoData = $gelezen;
    }
}

$demoJaar = null;
if ($editie && preg_match('/^DEMO\\s+(20\\d{2})\\b/i', (string) $editie['naam'], $match)) {
    $demoJaar = $match[1];
}
$isDemo = $demoJaar !== null && isset($demoData[$demoJaar]);

$stats = [
    'deelnemers' => 0,
    'teams' => 0,
    'velden' => 0,
    'wedstrijden' => 0,
    'afgerond' => 0,
    'geannuleerd' => 0,
    'doelpunten' => 0,
];
$stand = [];
$databaseFout = '';

if ($editie && $isDemo) {
    $stats = array_merge($stats, $demoData[$demoJaar]);
    $stand = $demoData[$demoJaar]['stand'] ?? [];
} elseif ($editie) {
    try {

    $queries = [
        'deelnemers' => ["SELECT COUNT(*) FROM inschrijving WHERE editie_id = ? AND status = 'INGESCHREVEN'", $editieId],
        'teams' => ["SELECT COUNT(*) FROM basisteam WHERE editie_id = ?", $editieId],
        'velden' => ["SELECT COUNT(*) FROM veld WHERE editie_id = ?", $editieId],
        'wedstrijden' => ["SELECT COUNT(*) FROM wedstrijd WHERE editie_id = ?", $editieId],
        'afgerond' => ["SELECT COUNT(*) FROM wedstrijd WHERE editie_id = ? AND status = 'AFGEROND'", $editieId],
        'geannuleerd' => ["SELECT COUNT(*) FROM wedstrijd WHERE editie_id = ? AND status = 'GEANNULEERD'", $editieId],
        'doelpunten' => ["SELECT COALESCE(SUM(COALESCE(score_thuis,0) + COALESCE(score_uit,0)),0) FROM wedstrijd WHERE editie_id = ? AND status = 'AFGEROND'", $editieId],
    ];

    foreach ($queries as $key => [$sql, $parameter]) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$parameter]);
        $stats[$key] = (int) $stmt->fetchColumn();
    }

    // Ranglijst op basis van afgeronde wedstrijden, 3 punten voor winst en 1 voor gelijkspel.
    $sqlStand = "
        SELECT team_naam,
               SUM(gespeeld) AS gespeeld,
               SUM(gewonnen) AS gewonnen,
               SUM(gelijk) AS gelijk,
               SUM(verloren) AS verloren,
               SUM(doelpunten_voor) AS voor,
               SUM(doelpunten_tegen) AS tegen,
               SUM(punten) AS punten
        FROM (
            SELECT b.naam AS team_naam,
                   COUNT(w.wedstrijd_id) AS gespeeld,
                   SUM(CASE WHEN w.score_thuis > w.score_uit THEN 1 ELSE 0 END) AS gewonnen,
                   SUM(CASE WHEN w.score_thuis = w.score_uit THEN 1 ELSE 0 END) AS gelijk,
                   SUM(CASE WHEN w.score_thuis < w.score_uit THEN 1 ELSE 0 END) AS verloren,
                   SUM(COALESCE(w.score_thuis,0)) AS doelpunten_voor,
                   SUM(COALESCE(w.score_uit,0)) AS doelpunten_tegen,
                   SUM(CASE WHEN w.score_thuis > w.score_uit THEN 3 WHEN w.score_thuis = w.score_uit THEN 1 ELSE 0 END) AS punten
            FROM wedstrijd w
            JOIN wedstrijdteam wt ON wt.wedstrijdteam_id = w.thuis_wedstrijdteam_id
            JOIN basisteam b ON b.basisteam_id = wt.basisteam_id
            WHERE w.editie_id = ? AND w.status = 'AFGEROND'
            GROUP BY b.basisteam_id, b.naam

            UNION ALL

            SELECT b.naam AS team_naam,
                   COUNT(w.wedstrijd_id) AS gespeeld,
                   SUM(CASE WHEN w.score_uit > w.score_thuis THEN 1 ELSE 0 END) AS gewonnen,
                   SUM(CASE WHEN w.score_uit = w.score_thuis THEN 1 ELSE 0 END) AS gelijk,
                   SUM(CASE WHEN w.score_uit < w.score_thuis THEN 1 ELSE 0 END) AS verloren,
                   SUM(COALESCE(w.score_uit,0)) AS doelpunten_voor,
                   SUM(COALESCE(w.score_thuis,0)) AS doelpunten_tegen,
                   SUM(CASE WHEN w.score_uit > w.score_thuis THEN 3 WHEN w.score_uit = w.score_thuis THEN 1 ELSE 0 END) AS punten
            FROM wedstrijd w
            JOIN wedstrijdteam wt ON wt.wedstrijdteam_id = w.uit_wedstrijdteam_id
            JOIN basisteam b ON b.basisteam_id = wt.basisteam_id
            WHERE w.editie_id = ? AND w.status = 'AFGEROND'
            GROUP BY b.basisteam_id, b.naam
        ) resultaten
        GROUP BY team_naam
        ORDER BY punten DESC, (voor - tegen) DESC, voor DESC, team_naam
        LIMIT 10
    ";
    $stmt = $pdo->prepare($sqlStand);
    $stmt->execute([$editieId, $editieId]);
    $stand = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        error_log('Edities overzicht: ' . $e->getMessage());
        $databaseFout = 'De resultaten konden niet uit de database worden geladen. Controleer de databasestructuur met Scripts/controleer-database.php.';
    }
}

$koploper = $isDemo
    ? (string) ($demoData[$demoJaar]['koploper'] ?? 'Nog geen koploper')
    : (string) ($stand[0]['team_naam'] ?? 'Nog geen koploper');
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edities & resultaten | Jeugdvoetbaldagen</title>
    <link rel="stylesheet" href="../Css/Stylesheet.css?v=12">
    <style>
        .edities-wrap{max-width:1180px;margin:34px auto;padding:0 22px 70px}
        .edities-kop{display:flex;justify-content:space-between;align-items:end;gap:24px;flex-wrap:wrap}
        .editie-keuze-form{display:flex;align-items:end;gap:12px;flex-wrap:wrap;background:#fff;border:1px solid #e0dccd;padding:16px 18px;max-width:560px;margin:0 0 24px}
        .editie-keuze-form label{margin:0}
        .editie-keuze-form select{min-width:260px;width:auto;margin:0}
        .editie-statistieken{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin:24px 0}
        .editie-stat{background:#fff;border:1px solid #e0dccd;padding:18px;border-radius:4px}
        .editie-stat span{display:block;color:#4b554d;font-size:13px;font-weight:600}
        .editie-stat strong{display:block;font:800 36px/1.1 var(--kop);margin-top:5px}
        .editie-panel{background:#fff;border:1px solid #e0dccd;padding:22px;margin:20px 0}
        .editie-panel h2{margin-top:0}
        .editie-demo{display:inline-block;background:#fff2bf;color:#493b00;border:1px solid #e8c94f;padding:5px 9px;font-size:12px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}
        .editie-stand{width:100%;border-collapse:collapse}
        .editie-stand th,.editie-stand td{padding:11px 12px;border-bottom:1px solid #e9e6dc;text-align:left}
        .editie-stand th{background:#f4f2eb;font-size:12px;text-transform:uppercase;letter-spacing:.06em}
        .editie-meta{color:#5d685f;font-size:14px}
        .editie-empty{padding:16px;background:#f7f5ef;border-left:5px solid var(--geel)}
        @media(max-width:760px){.editie-statistieken{grid-template-columns:repeat(2,minmax(0,1fr))}.edities-wrap{padding-left:16px;padding-right:16px}.editie-stand{min-width:650px}.editie-table-scroll{overflow-x:auto}}
    </style>
</head>
<body>
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main class="edities-wrap">
    <div class="edities-kop">
        <div>
            <span class="eyebrow">Overzicht / historie</span>
            <h1>Edities &amp; resultaten</h1>
            <p>Kies een editie om de deelnemersaantallen, wedstrijden en uitslagen van dat jaar te bekijken.</p>
        </div>
    </div>

    <?php if ($fout !== ''): ?>
        <p class="editie-empty"><?= h($fout) ?></p>
    <?php else: ?>
        <?php toonEditieKeuze($edities, $editieId); ?>

        <?php if ($databaseFout !== ''): ?>
            <p class="editie-empty"><?= h($databaseFout) ?></p>
        <?php endif; ?>

        <section class="editie-panel">
            <div style="display:flex;justify-content:space-between;gap:16px;align-items:start;flex-wrap:wrap">
                <div>
                    <h2><?= h($editie['naam']) ?></h2>
                    <p class="editie-meta">
                        <?= h($editie['begindatum'] ? date('d-m-Y', strtotime($editie['begindatum'])) : 'Begindatum onbekend') ?>
                        –
                        <?= h($editie['einddatum'] ? date('d-m-Y', strtotime($editie['einddatum'])) : 'Einddatum onbekend') ?>
                        · Capaciteit: <?= (int) ($editie['capaciteit_deelnemers'] ?? 0) ?> deelnemers
                    </p>
                </div>
                <?php if ($isDemo): ?>
                    <span class="editie-demo">Fictieve testresultaten</span>
                <?php endif; ?>
            </div>

            <div class="editie-statistieken">
                <div class="editie-stat"><span>Ingeschreven deelnemers</span><strong><?= (int) $stats['deelnemers'] ?></strong></div>
                <div class="editie-stat"><span>Basisteams</span><strong><?= (int) $stats['teams'] ?></strong></div>
                <div class="editie-stat"><span>Wedstrijden gepland</span><strong><?= (int) $stats['wedstrijden'] ?></strong></div>
                <div class="editie-stat"><span>Doelpunten</span><strong><?= (int) $stats['doelpunten'] ?></strong></div>
            </div>

            <p class="editie-meta">
                Velden: <?= (int) $stats['velden'] ?> ·
                Afgeronde wedstrijden: <?= (int) $stats['afgerond'] ?> ·
                Geannuleerd: <?= (int) $stats['geannuleerd'] ?> ·
                Koploper: <strong><?= h($koploper) ?></strong>
            </p>
        </section>

        <section class="editie-panel">
            <h2>Wedstrijduitslagen en stand</h2>
            <p class="editie-meta">De stand is gebaseerd op wedstrijdpunten: 3 punten voor winst en 1 punt voor gelijkspel.</p>
            <?php if (!$stand): ?>
                <p class="editie-empty">Voor deze editie zijn nog geen afgeronde wedstrijden met uitslagen beschikbaar.</p>
            <?php else: ?>
                <div class="editie-table-scroll">
                    <table class="editie-stand">
                        <thead>
                            <tr><th>#</th><th>Team</th><th>Gespeeld</th><th>W</th><th>G</th><th>V</th><th>Voor</th><th>Tegen</th><th>Punten</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stand as $index => $team): ?>
                                <tr>
                                    <td><?= $index + 1 ?></td>
                                    <td><strong><?= h($team['team'] ?? $team['team_naam'] ?? '') ?></strong></td>
                                    <td><?= (int) $team['gespeeld'] ?></td>
                                    <td><?= (int) $team['gewonnen'] ?></td>
                                    <td><?= (int) $team['gelijk'] ?></td>
                                    <td><?= (int) $team['verloren'] ?></td>
                                    <td><?= (int) ($team['voor'] ?? $team['doelpunten_voor'] ?? 0) ?></td>
                                    <td><?= (int) ($team['tegen'] ?? $team['doelpunten_tegen'] ?? 0) ?></td>
                                    <td><strong><?= (int) $team['punten'] ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($isDemo): ?>
            <p class="editie-meta">Let op: dit zijn realistisch opgebouwde voorbeeldcijfers om de editie- en resultatenweergave te testen. Ze zijn geen historische uitslagen uit de echte administratie.</p>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
