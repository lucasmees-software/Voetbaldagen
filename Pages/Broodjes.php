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
    if (isset($_POST['bewaar_dag'])) {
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
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0 0 48px;
            font-family: 'Segoe UI', Arial, Helvetica, sans-serif;
            background-color: #0e0c1d;
            color: #f3f4f6;
            line-height: 1.5;
        }

        .topbar {
            background-color: #131026;
            border-bottom: 2px solid #6c3ef4;
            padding: 18px 32px;
        }

        .topbar-inner {
            max-width: 1280px;
            margin: 0 auto;
        }

        .brand {
            font-size: 20px;
            font-weight: 800;
            letter-spacing: 0.6px;
            color: #ffffff;
            text-transform: uppercase;
            margin-bottom: 12px;
        }

        .nav {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }

        .nav a {
            color: #d1d5db;
            text-decoration: none;
            padding-bottom: 4px;
        }

        .nav a:hover,
        .nav a.active {
            color: #ffffff;
            border-bottom: 2px solid #7c4dff;
        }

        .container {
            max-width: 1280px;
            margin: 32px auto 0;
            padding: 0 24px;
        }

        .card {
            background-color: #18142e;
            border: 1px solid #29224b;
            border-radius: 6px;
            padding: 28px 32px;
            margin-bottom: 24px;
        }

        h1 {
            margin: 0 0 8px;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            color: #ffffff;
        }

        .accent-bar {
            width: 56px;
            height: 4px;
            background-color: #6c3ef4;
            margin-bottom: 18px;
            border-radius: 2px;
        }

        .uitleg {
            margin: 0 0 20px;
            color: #c4b5fd;
            font-size: 14px;
        }

        h2 {
            margin: 0 0 14px;
            font-size: 18px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #ffffff;
        }

        h3 {
            margin: 0 0 8px;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #c4b5fd;
        }

        .alert-success {
            background-color: rgba(16, 185, 129, 0.14);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-weight: 600;
        }

        .alert-error {
            background-color: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.45);
            color: #fca5a5;
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-weight: 600;
        }

        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        label {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            color: #b8b3d1;
        }

        input[type="text"],
        input[type="date"],
        select {
            background-color: #110e22;
            border: 1px solid #332a5e;
            color: #ffffff;
            padding: 9px 12px;
            border-radius: 5px;
            font-size: 14px;
            min-width: 145px;
        }

        input[type="text"]:focus,
        input[type="date"]:focus,
        select:focus {
            outline: none;
            border-color: #7c4dff;
            box-shadow: 0 0 0 2px rgba(124, 77, 255, 0.25);
        }

        input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: #6c3ef4;
            cursor: pointer;
        }

        .checkbox-wrap {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #e5e7eb;
            cursor: pointer;
        }

        button,
        .btn-link {
            background-color: #6c3ef4;
            border: 1px solid #7c4dff;
            color: #ffffff;
            padding: 9px 16px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.6px;
            text-transform: uppercase;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease;
            display: inline-block;
        }

        button:hover,
        .btn-link:hover {
            background-color: #5b2ee0;
        }

        .btn-secondary {
            background-color: #231c42;
            border-color: #3a2f6b;
            color: #e9d5ff;
        }

        .btn-secondary:hover {
            background-color: #2f2659;
        }

        button.btn-danger {
            background-color: #4a1828;
            border-color: #8b2643;
            color: #fecdd3;
            padding: 6px 11px;
            font-size: 11px;
        }

        button.btn-danger:hover {
            background-color: #681e35;
        }

        .weken-balk {
            margin-top: 14px;
            font-size: 13px;
            color: #b8b3d1;
        }

        .weken-balk a {
            display: inline-block;
            margin-left: 6px;
            margin-top: 4px;
            padding: 4px 10px;
            border-radius: 4px;
            background-color: #231c42;
            border: 1px solid #3a2f6b;
            color: #e9d5ff;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
        }

        .weken-balk a:hover {
            background-color: #6c3ef4;
            border-color: #7c4dff;
            color: #ffffff;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }

        thead th {
            background-color: #6c3ef4;
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.7px;
            text-transform: uppercase;
            text-align: left;
            padding: 13px 14px;
        }

        tbody td {
            padding: 12px 14px;
            border-bottom: 1px solid #262044;
            color: #e5e7eb;
            font-size: 14px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background-color: #1f193b;
        }

        .badge {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            background-color: #231c42;
            border: 1px solid #3a2f6b;
            color: #e9d5ff;
        }

        .acties {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .totalen-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 14px;
            margin-top: 8px;
            margin-bottom: 22px;
        }

        .totalen-box {
            background-color: #120f24;
            border: 1px solid #2c2452;
            border-radius: 6px;
            padding: 14px 16px;
        }

        .totalen-box ul,
        .totaal-week-lijst {
            margin: 6px 0 0;
            padding-left: 18px;
            color: #e5e7eb;
        }

        .totalen-box li,
        .totaal-week-lijst li {
            margin-bottom: 4px;
        }
    </style>
</head>
<body>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand">Voetbaldagen Horst</div>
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
    </header>

    <div class="container">
        <?php if ($melding !== ''): ?>
            <div class="alert-success"><?= htmlspecialchars($melding, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($foutmelding !== ''): ?>
            <div class="alert-error"><?= htmlspecialchars($foutmelding, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="card">
            <h1>Broodjes</h1>
            <div class="accent-bar"></div>
            <p class="uitleg">
                Maandag t/m donderdag: maximaal 2 broodjes (hagelslag, kaas of vlees) — kies je een extra krentenbol, dan mag je maar 1 ander broodje kiezen. Vrijdag: 1 broodje + 1 snack (frikandel of kroket).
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
                                    <?= htmlspecialchars($deelnemer['naam'], ENT_QUOTES, 'UTF-8') ?>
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
</body>
</html>
