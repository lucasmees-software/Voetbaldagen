<?php

$klassePad = __DIR__ . '/../Classes/BroodLijst.php';
if (!file_exists($klassePad)) {
    die('Bestand Classes/BroodLijst.php niet gevonden.');
}
require_once $klassePad;

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $host = '127.0.0.1';
    $dbName = 'voetbaldagen_horst';
    $username = 'root';
    $password = '';
    $charset = 'utf8mb4';

    try {
        $pdo = new PDO(
            "mysql:host={$host};dbname={$dbName};charset={$charset}",
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        die('Databaseverbinding mislukt: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8'));
    }
}

$lijst = new BroodLijst($pdo);

$weekStart = isset($_GET['week_start']) && $_GET['week_start'] !== ''
    ? BroodLijst::maandagVanWeek($_GET['week_start'])
    : BroodLijst::maandagVanWeek('2026-11-09');

$geselecteerdeDag = isset($_GET['dag']) && in_array($_GET['dag'], $lijst->dagen, true)
    ? $_GET['dag']
    : 'maandag';

$teamFilter = isset($_GET['team']) && $_GET['team'] !== ''
    ? (string) $_GET['team']
    : 'all';

$teamZoek = isset($_GET['team_zoek'])
    ? trim((string) $_GET['team_zoek'])
    : '';

$melding = '';
$foutmelding = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['voeg_broodje_toe'])) {
        $resultaat = $lijst->voegBroodjeToe($_POST['nieuw_broodje'] ?? '');
        if ($resultaat !== '') {
            $foutmelding = $resultaat;
        } else {
            $melding = 'Nieuw broodje toegevoegd aan het menu.';
        }
    } elseif (isset($_POST['bewaar_dag'])) {
        $resultaat = $lijst->bewaarDag(
            $_POST['naam'] ?? '',
            $_POST['week_start'] ?? $weekStart,
            $_POST['dag'] ?? $geselecteerdeDag,
            $_POST['broodje1'] ?? '',
            $_POST['broodje2'] ?? '',
            isset($_POST['krentenbol']) && $_POST['krentenbol'] === '1',
            $_POST['vrijdag_keuze'] ?? null
        );
        if ($resultaat !== '') {
            $foutmelding = $resultaat;
        } else {
            $melding = 'Bestelling opgeslagen.';
        }
    } elseif (isset($_POST['verwijder_dag'])) {
        $resultaat = $lijst->verwijderNaamDag(
            $_POST['naam'] ?? '',
            $_POST['week_start'] ?? $weekStart,
            $_POST['dag'] ?? $geselecteerdeDag
        );
        if ($resultaat !== '') {
            $foutmelding = $resultaat;
        } else {
            $melding = 'Bestelling verwijderd.';
        }
    }
}

$weken = $lijst->weken();
$teams = method_exists($lijst, 'teams') ? $lijst->teams() : [];
$deelnemers = method_exists($lijst, 'deelnemers') ? $lijst->deelnemers($teamFilter, $teamZoek) : [];
$data = $lijst->leesWeek($weekStart);
$rijen = $data['rijen'];
$perNaamDag = $data['per_naam_dag'];
$totalen = $lijst->totalen($rijen);
$isVrijdag = ($geselecteerdeDag === 'vrijdag');
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Broodjes - Voetbaldagen Horst</title>
<link rel="stylesheet" href="../Css/Stylesheet.css?v=10">
 </head>
<body>
    <div class="ball-layer" id="ballLayer" aria-hidden="true"></div>

    <div class="service-strip">
        <div class="service-strip-inner">
            <div class="service-items">
                <span>Toernooi-lunch geregeld</span>
                <span>Ma–do max. 2 broodjes (of 1 + krentenbol)</span>
                <span>Vrijdag 1 broodje + snack</span>
            </div>
            <div class="select-pill">
                <span>Voetbaldagen.</span>
                <span class="sub">Clubhuis &amp; Kantineservice</span>
            </div>
        </div>
    </div>

    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">
                <span>voetbaldagen</span><span class="brand-dot">.</span>
                <span class="brand-tag">Broodjesoverzicht</span>
            </div>
            <div class="matchday-pill">
                Speeldag: <?= htmlspecialchars(ucfirst($geselecteerdeDag), ENT_QUOTES, 'UTF-8') ?> • Week <?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?>
            </div>
        </div>
    </header>

    <div class="nav-bar">
        <nav class="nav">
            <a href="../index.php">Home</a>
            <a href="Deelnemers.php">Deelnemers</a>
            <a href="Teams.php">Teams</a>
            <a href="Wedstrijden.php">Wedstrijden</a>
            <a href="Kaderleden.php">Kaderleden</a>
            <a href="Broodjes.php" class="active">Broodjes</a>
            <a href="Inschrijven.php">Inschrijven</a>
            <a href="Indeling.php">Indeling</a>
            <a href="Toernooien.php">Toernooien</a>
            <a href="Scores.php">Scores</a>
        </nav>
    </div>

    <div class="container">
        <?php if ($melding !== ''): ?>
            <div class="alert-success"><?= htmlspecialchars($melding, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($foutmelding !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($foutmelding, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="hero-card">
            <div class="hero-kicker"> Voetbaldagen Horst • Lunch &amp; Snacks</div>
            <h1>Broodjes</h1>
            <p class="uitleg">
                Maandag t/m donderdag: maximaal 2 broodjes (uit het menu hieronder) — kies je een extra krentenbol, dan mag je maar 1 ander broodje kiezen. Vrijdag: 1 broodje + 1 snack (frikandel of kroket).
            </p>

            <form method="get" class="form-row">
                <div class="form-group">
                    <label for="week_start">Weekstart (maandag)</label>
                    <input type="date" id="week_start" name="week_start" value="<?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?>">
                </div>

                <div class="form-group">
                    <label for="dag">Dag</label>
                    <select id="dag" name="dag">
                        <?php foreach ($lijst->dagen as $dag): ?>
                            <option value="<?= htmlspecialchars($dag, ENT_QUOTES, 'UTF-8') ?>" <?= $geselecteerdeDag === $dag ? 'selected' : '' ?>>
                                <?= htmlspecialchars(ucfirst($dag), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="team">Filter op team</label>
                    <select id="team" name="team">
                        <option value="all" <?= $teamFilter === 'all' ? 'selected' : '' ?>>Alle teams</option>
                        <option value="zonder_team" <?= $teamFilter === 'zonder_team' ? 'selected' : '' ?>>Geen team</option>
                        <?php foreach ($teams as $team): ?>
                            <?php $tId = (string) ($team['basisteam_id'] ?? ''); ?>
                            <option value="<?= htmlspecialchars($tId, ENT_QUOTES, 'UTF-8') ?>" <?= $teamFilter === $tId ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) ($team['naam'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="team_zoek">Zoek teamnaam</label>
                    <input type="text" id="team_zoek" name="team_zoek" value="<?= htmlspecialchars($teamZoek, ENT_QUOTES, 'UTF-8') ?>" placeholder="Bijv. Team 1 of Testteam">
                </div>

                <div class="form-group">
                    <button type="submit">Filteren</button>
                </div>

                <div class="form-group">
                    <a href="Broodjes.php?week_start=<?= urlencode($weekStart) ?>&dag=<?= urlencode($geselecteerdeDag) ?>" class="btn-link btn-secondary">Reset</a>
                </div>
            </form>

            <?php if (!empty($weken)): ?>
                <div class="weken-balk">
                    Beschikbare weken:
                    <?php foreach ($weken as $w): ?>
                        <a href="?week_start=<?= urlencode($w) ?>&dag=<?= urlencode($geselecteerdeDag) ?>&team=<?= urlencode($teamFilter) ?>&team_zoek=<?= urlencode($teamZoek) ?>">
                            <?= htmlspecialchars($w, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Nieuw broodje toevoegen aan menu</h2>
            <form method="post" class="form-row">
                <div class="form-group">
                    <label for="nieuw_broodje">Naam nieuw broodje</label>
                    <input type="text" id="nieuw_broodje" name="nieuw_broodje" placeholder="Bijv. ham of jam" required>
                </div>
                <div class="form-group">
                    <button type="submit" name="voeg_broodje_toe" value="1">Broodje toevoegen</button>
                </div>
            </form>

            <div class="menu-overzicht">
                <span>Huidig broodjesmenu:</span>
                <?php foreach ($lijst->broodjes as $menuBroodje): ?>
                    <span class="badge"><?= htmlspecialchars($menuBroodje, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <h2>Alle deelnemers — <?= htmlspecialchars(ucfirst($geselecteerdeDag), ENT_QUOTES, 'UTF-8') ?> (week <?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?>)</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Deelnemer</th>
                        <th>Team</th>
                        <th>Broodje 1</th>
                        <?php if (!$isVrijdag): ?>
                            <th>Broodje 2</th>
                            <th>Extra krentenbol (max 1)</th>
                        <?php else: ?>
                            <th>Snack (vrijdag)</th>
                        <?php endif; ?>
                        <th>Actie</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($deelnemers)): ?>
                        <tr>
                            <td colspan="<?= !$isVrijdag ? 6 : 5 ?>">Geen deelnemers gevonden voor dit teamfilter.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($deelnemers as $deelnemer): ?>
                            <?php
                            $bestelling = $lijst->vindBestellingVoorDeelnemer($perNaamDag, $deelnemer, $geselecteerdeDag);
                            $huidigBroodje1 = $bestelling ? $bestelling->broodje1 : '';
                            $huidigBroodje2 = $bestelling ? $bestelling->broodje2 : '';
                            $heeftKrentenbol = $bestelling ? $bestelling->krentenbol : false;
                            $huidigeVrijdagKeuze = $bestelling ? (string) $bestelling->vrijdagKeuze : '';
                            $formId = 'rij-form-' . $deelnemer['id'];
                            ?>
                            <tr>
                                <td>
                                    <form id="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>" method="post">
                                        <input type="hidden" name="week_start" value="<?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="dag" value="<?= htmlspecialchars($geselecteerdeDag, ENT_QUOTES, 'UTF-8') ?>">
                                        <input type="hidden" name="naam" value="<?= htmlspecialchars($deelnemer['naam'], ENT_QUOTES, 'UTF-8') ?>">
                                    </form>
                                    <strong><?= htmlspecialchars($deelnemer['naam'], ENT_QUOTES, 'UTF-8') ?></strong>
                                </td>
                                <td>
                                    <span class="badge"><?= htmlspecialchars($deelnemer['team_naam'], ENT_QUOTES, 'UTF-8') ?></span>
                                </td>
                                <td>
                                    <select name="broodje1" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>">
                                        <option value="">-- geen --</option>
                                        <?php foreach ($lijst->broodjes as $broodje): ?>
                                            <option value="<?= htmlspecialchars($broodje, ENT_QUOTES, 'UTF-8') ?>" <?= $huidigBroodje1 === $broodje ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($broodje, ENT_QUOTES, 'UTF-8') ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>

                                <?php if (!$isVrijdag): ?>
                                    <td>
                                        <select name="broodje2" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>">
                                            <option value="">-- geen --</option>
                                            <?php foreach ($lijst->broodjes as $broodje): ?>
                                                <option value="<?= htmlspecialchars($broodje, ENT_QUOTES, 'UTF-8') ?>" <?= $huidigBroodje2 === $broodje ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($broodje, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <label class="checkbox-wrap">
                                            <input type="checkbox" name="krentenbol" value="1" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>" <?= $heeftKrentenbol ? 'checked' : '' ?>>
                                            <span>Ja (+1 krentenbol)</span>
                                        </label>
                                    </td>
                                <?php else: ?>
                                    <td>
                                        <select name="vrijdag_keuze" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>">
                                            <option value="">-- geen --</option>
                                            <?php foreach ($lijst->vrijdagKeuzes as $keuze): ?>
                                                <option value="<?= htmlspecialchars($keuze, ENT_QUOTES, 'UTF-8') ?>" <?= $huidigeVrijdagKeuze === $keuze ? 'selected' : '' ?>>
                                                    <?= htmlspecialchars($keuze, ENT_QUOTES, 'UTF-8') ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                <?php endif; ?>

                                <td>
                                    <div class="acties">
                                        <button type="submit" name="bewaar_dag" value="1" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>">Opslaan</button>
                                        <?php if ($bestelling !== null): ?>
                                            <button type="submit" name="verwijder_dag" value="1" form="<?= htmlspecialchars($formId, ENT_QUOTES, 'UTF-8') ?>" class="btn-danger" onclick="return confirm('Bestelling voor deze dag verwijderen?');">Wis</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <h2>Opgeslagen bestellingen week <?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?></h2>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Naam</th>
                        <th>Week start</th>
                        <th>Dag</th>
                        <th>Broodje 1</th>
                        <th>Broodje 2</th>
                        <th>Extra krentenbol</th>
                        <th>Snack (vrijdag)</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($rijen)): ?>
                        <tr>
                            <td colspan="7">Geen bestellingen gevonden voor deze week.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($rijen as $rij): ?>
                            <tr>
                                <td><?= htmlspecialchars($rij->naam, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($rij->weekStart, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($rij->dag, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($rij->broodje1, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($rij->broodje2, ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= $rij->krentenbol ? 'Ja' : '-' ?></td>
                                <td><?= htmlspecialchars((string) $rij->vrijdagKeuze, ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <h2>Totalen per dag</h2>
            <div class="totalen-grid">
                <?php foreach ($lijst->dagen as $dag): ?>
                    <div class="totalen-box">
                        <h3><?= htmlspecialchars(ucfirst($dag), ENT_QUOTES, 'UTF-8') ?></h3>
                        <ul>
                            <?php if (empty($totalen['per_dag'][$dag])): ?>
                                <li>Geen aantallen</li>
                            <?php else: ?>
                                <?php foreach ($totalen['per_dag'][$dag] as $soort => $aantal): ?>
                                    <li><?= htmlspecialchars($soort, ENT_QUOTES, 'UTF-8') ?>: <?= (int) $aantal ?></li>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </div>

            <h2>Totaal hele week (<?= htmlspecialchars($weekStart, ENT_QUOTES, 'UTF-8') ?>)</h2>
            <ul class="totaal-week-lijst">
                <?php if (empty($totalen['totaal_week'])): ?>
                    <li>Geen aantallen</li>
                <?php else: ?>
                    <?php foreach ($totalen['totaal_week'] as $soort => $aantal): ?>
                        <li><?= htmlspecialchars($soort, ENT_QUOTES, 'UTF-8') ?>: <?= (int) $aantal ?></li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <script>
        (function () {
            const layer = document.getElementById('ballLayer');
            if (!layer) return;

            const aantalBallen = 22;
            for (let i = 0; i < aantalBallen; i++) {
                const bal = document.createElement('span');
                bal.className = 'football';
                bal.textContent = '⚽';

                const grootte = (Math.random() * 10 + 14).toFixed(0);
                const links = (Math.random() * 100).toFixed(2);
                const duur = (Math.random() * 8 + 9).toFixed(2);
                const vertraging = (-Math.random() * 12).toFixed(2);

                bal.style.fontSize = grootte + 'px';
                bal.style.left = links + '%';
                bal.style.animationDuration = duur + 's';
                bal.style.animationDelay = vertraging + 's';

                layer.appendChild(bal);
            }
        })();
    </script>
</body>
</html>
