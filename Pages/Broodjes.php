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
    <style>
        :root {
            --bol-blue: #0000a4;
            --bol-blue-hover: #000080;
            --bol-blue-light: #e8ecff;
            --bol-green-soft: #5ec29f;
            --bol-green-bg: #dff3ec;
            --bol-green-screen: linear-gradient(180deg, #56c29d 0%, #6ec9aa 35%, #88d6bc 70%, #a4e3ce 100%);
            --bol-card: #ffffff;
            --bol-border: #cde2da;
            --bol-text: #16231e;
            --bol-muted: #4b635a;
            --bol-ok: #146c43;
            --bol-ok-bg: #e6f6ed;
            --bol-err: #b42318;
            --bol-err-bg: #fef3f2;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0 0 64px;
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Arial, sans-serif;
            background: var(--bol-green-screen);
            min-height: 100vh;
            color: var(--bol-text);
            line-height: 1.5;
            position: relative;
            overflow-x: hidden;
        }

        /* Rollende voetballen over het hele groene scherm */
        .ball-layer {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 5;
            overflow: hidden;
        }

        .football {
            position: absolute;
            top: -36px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            user-select: none;
            opacity: 0.55;
            filter: drop-shadow(0 3px 5px rgba(17, 78, 57, 0.18));
            animation-name: balOverGroenScherm;
            animation-timing-function: ease-in-out;
            animation-iteration-count: infinite;
        }

        @keyframes balOverGroenScherm {
            0% {
                transform: translate3d(0, -36px, 0) rotate(0deg);
            }
            25% {
                transform: translate3d(24px, 26vh, 0) rotate(135deg);
            }
            50% {
                transform: translate3d(-14px, 52vh, 0) rotate(270deg);
            }
            75% {
                transform: translate3d(22px, 78vh, 0) rotate(405deg);
            }
            100% {
                transform: translate3d(-10px, 108vh, 0) rotate(540deg);
            }
        }

        /* Bovenste servicebalk */
        .service-strip {
            background-color: #ffffff;
            border-bottom: 1px solid var(--bol-border);
            font-size: 12px;
            color: var(--bol-muted);
            position: relative;
            z-index: 20;
        }

        .service-strip-inner {
            max-width: 1280px;
            margin: 0 auto;
            padding: 7px 24px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }

        .service-items {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            font-weight: 500;
        }

        .select-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background-color: var(--bol-blue);
            color: #ffffff;
            font-weight: 700;
            font-size: 11px;
            padding: 3px 10px;
            border-radius: 999px;
        }

        .select-pill span.sub {
            font-weight: 500;
            color: #dce2ff;
        }

        /* Blauwe merkheader */
        .topbar {
            background-color: var(--bol-blue);
            color: #ffffff;
            padding: 15px 24px;
            position: relative;
            z-index: 20;
        }

        .topbar-inner {
            max-width: 1280px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
        }

        .brand {
            display: inline-flex;
            align-items: baseline;
            gap: 2px;
            font-size: 28px;
            font-weight: 900;
            letter-spacing: -0.6px;
            color: #ffffff;
        }

        .brand-dot {
            color: #7cc4ff;
            font-size: 32px;
            line-height: 1;
        }

        .brand-tag {
            margin-left: 10px;
            font-size: 12px;
            font-weight: 700;
            background-color: rgba(255, 255, 255, 0.16);
            padding: 4px 10px;
            border-radius: 999px;
            color: #ffffff;
        }

        .matchday-pill {
            font-size: 12px;
            font-weight: 700;
            background-color: rgba(255, 255, 255, 0.14);
            border: 1px solid rgba(255, 255, 255, 0.28);
            padding: 5px 12px;
            border-radius: 999px;
            color: #ffffff;
        }

        /* Navbar netjes ONDER de blauwe header */
        .nav-bar {
            background-color: #ffffff;
            border-bottom: 1px solid var(--bol-border);
            box-shadow: 0 2px 6px rgba(22, 35, 30, 0.05);
            position: relative;
            z-index: 19;
        }

        .nav {
            max-width: 1280px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            flex-wrap: wrap;
            gap: 22px;
            font-size: 13px;
            font-weight: 600;
        }

        .nav a {
            color: var(--bol-text);
            text-decoration: none;
            padding: 12px 0;
            border-bottom: 3px solid transparent;
            transition: color 0.15s ease, border-color 0.15s ease;
        }

        .nav a:hover {
            color: var(--bol-blue);
        }

        .nav a.active {
            color: var(--bol-blue);
            font-weight: 700;
            border-bottom-color: var(--bol-blue);
        }

        .container {
            max-width: 1280px;
            margin: 24px auto 0;
            padding: 0 24px;
            position: relative;
            z-index: 10;
        }

        .hero-card {
            background: rgba(255, 255, 255, 0.86);
            backdrop-filter: blur(4px);
            border: 2px solid rgba(255, 255, 255, 0.85);
            border-radius: 16px;
            padding: 26px 30px;
            margin-bottom: 20px;
            box-shadow: 0 8px 20px rgba(17, 78, 57, 0.12);
            position: relative;
            overflow: hidden;
        }

        .hero-card::after {
            content: "";
            position: absolute;
            right: -45px;
            top: 50%;
            transform: translateY(-50%);
            width: 210px;
            height: 210px;
            border-radius: 50%;
            border: 2px solid rgba(0, 0, 164, 0.09);
            pointer-events: none;
        }

        .hero-kicker {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background-color: var(--bol-green-bg);
            color: #124c38;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
            padding: 4px 11px;
            border-radius: 999px;
            margin-bottom: 8px;
        }

        .card {
            background-color: rgba(255, 255, 255, 0.96);
            border: 1px solid var(--bol-border);
            border-radius: 14px;
            padding: 24px 28px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px rgba(17, 78, 57, 0.08);
        }

        h1 {
            margin: 0 0 6px;
            font-size: 27px;
            font-weight: 900;
            color: var(--bol-blue);
            letter-spacing: -0.3px;
        }

        .uitleg {
            margin: 0 0 20px;
            color: #123629;
            font-size: 14px;
            font-weight: 500;
            max-width: 920px;
        }

        h2 {
            margin: 0 0 14px;
            font-size: 18px;
            font-weight: 800;
            color: var(--bol-text);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        h2::before {
            content: "";
            display: inline-block;
            width: 8px;
            height: 18px;
            border-radius: 4px;
            background-color: var(--bol-blue);
        }

        h3 {
            margin: 0 0 8px;
            font-size: 14px;
            font-weight: 800;
            color: var(--bol-blue);
        }

        .alert-success {
            background-color: var(--bol-ok-bg);
            border: 1px solid #9ad8b6;
            color: var(--bol-ok);
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .alert-error {
            background-color: var(--bol-err-bg);
            border: 1px solid #f5b5b0;
            color: var(--bol-err);
            padding: 12px 16px;
            border-radius: 8px;
            margin-bottom: 18px;
            font-weight: 600;
        }

        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
            position: relative;
            z-index: 2;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        label {
            font-size: 12px;
            font-weight: 700;
            color: var(--bol-text);
        }

        input[type="text"],
        input[type="date"],
        select {
            background-color: #ffffff;
            border: 1.5px solid #bdd8ce;
            color: var(--bol-text);
            padding: 9px 12px;
            border-radius: 8px;
            font-size: 14px;
            min-width: 150px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        input[type="text"]:focus,
        input[type="date"]:focus,
        select:focus {
            outline: none;
            border-color: var(--bol-blue);
            box-shadow: 0 0 0 3px rgba(0, 0, 164, 0.14);
        }

        input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--bol-blue);
            cursor: pointer;
        }

        .checkbox-wrap {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            font-weight: 600;
            color: var(--bol-text);
            cursor: pointer;
        }

        button,
        .btn-link {
            background-color: var(--bol-blue);
            border: 1.5px solid var(--bol-blue);
            color: #ffffff;
            padding: 9px 18px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 0.15s ease, border-color 0.15s ease, transform 0.1s ease;
            display: inline-block;
        }

        button:hover,
        .btn-link:hover {
            background-color: var(--bol-blue-hover);
            border-color: var(--bol-blue-hover);
            transform: translateY(-1px);
        }

        .btn-secondary {
            background-color: #ffffff;
            border-color: var(--bol-blue);
            color: var(--bol-blue);
        }

        .btn-secondary:hover {
            background-color: var(--bol-blue-light);
            color: var(--bol-blue);
        }

        button.btn-danger {
            background-color: #ffffff;
            border-color: #d92d20;
            color: var(--bol-err);
            padding: 6px 13px;
            font-size: 12px;
        }

        button.btn-danger:hover {
            background-color: var(--bol-err-bg);
        }

        .menu-overzicht {
            margin-top: 14px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
            font-size: 13px;
            color: var(--bol-muted);
        }

        .weken-balk {
            margin-top: 16px;
            padding-top: 14px;
            border-top: 1px solid #cce3da;
            font-size: 13px;
            color: #15382c;
            font-weight: 600;
            position: relative;
            z-index: 2;
        }

        .weken-balk a {
            display: inline-block;
            margin-left: 6px;
            margin-top: 4px;
            padding: 4px 12px;
            border-radius: 999px;
            background-color: #ffffff;
            border: 1px solid #86cbb3;
            color: var(--bol-text);
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.15s ease;
        }

        .weken-balk a:hover {
            background-color: var(--bol-blue);
            border-color: var(--bol-blue);
            color: #ffffff;
        }

        .table-wrap {
            overflow-x: auto;
            border: 1px solid var(--bol-border);
            border-radius: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background-color: #ffffff;
        }

        thead th {
            background-color: var(--bol-blue);
            color: #ffffff;
            font-size: 12px;
            font-weight: 700;
            text-align: left;
            padding: 12px 14px;
            white-space: nowrap;
        }

        tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid #e6f0ec;
            color: var(--bol-text);
            font-size: 14px;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tbody tr:hover {
            background-color: #f3fbf8;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            background-color: var(--bol-green-bg);
            color: #155e46;
        }

        .acties {
            display: flex;
            gap: 8px;
            align-items: center;
        }

        .totalen-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(185px, 1fr));
            gap: 14px;
            margin-top: 8px;
            margin-bottom: 22px;
        }

        .totalen-box {
            background-color: #f6fcf9;
            border: 1px solid var(--bol-border);
            border-top: 3px solid var(--bol-green-soft);
            border-radius: 10px;
            padding: 14px 16px;
        }

        .totalen-box ul,
        .totaal-week-lijst {
            margin: 6px 0 0;
            padding-left: 18px;
            color: var(--bol-text);
            font-size: 14px;
        }

        .totalen-box li,
        .totaal-week-lijst li {
            margin-bottom: 4px;
        }
    </style>
</head>
<body>
    <div class="ball-layer" id="ballLayer" aria-hidden="true"></div>

    <div class="service-strip">
        <div class="service-strip-inner">
            <div class="service-items">
                <span>⚽ Toernooi-lunch geregeld</span>
                <span>🥖 Ma–do max. 2 broodjes (of 1 + krentenbol)</span>
                <span>🍟 Vrijdag 1 broodje + snack</span>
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
            <div class="hero-kicker">⚽ Voetbaldagen Horst • Lunch &amp; Snacks</div>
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
