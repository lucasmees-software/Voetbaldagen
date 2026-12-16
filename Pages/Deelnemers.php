
<?php

require_once __DIR__ . '/../Includes/Beveiliging.php';

vereistBeheerToegang();

require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/Deelnemers.php';

$deelnemers = new Deelnemers($pdo);

$melding = '';
$meldingType = 'fout';

// HTML veilig weergeven.
function deelnemerH($waarde): string
{
    return htmlspecialchars((string) ($waarde ?? ''), ENT_QUOTES, 'UTF-8');
}

// POST-acties verwerken.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    controleerCsrf();

    $actie = trim($_POST['actie'] ?? '');
    $id = filter_var(
        $_POST['deelnemer_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    $id = ($id !== false && $id > 0) ? $id : 0;

    // DEELNEMER VERWIJDEREN
    if ($actie === 'verwijderen' && $id > 0) {
        try {
            $deelnemers->verwijderen($id);

            header('Location: Deelnemers.php?melding=verwijderd');
            exit;

        } catch (Throwable $e) {
            error_log('Deelnemer verwijderen: ' . $e->getMessage());
            $melding = 'De deelnemer kon niet worden verwijderd.';
        }
    }

    // DEELNEMER TOEVOEGEN OF AANPASSEN
    elseif (in_array($actie, ['toevoegen', 'aanpassen'], true)) {

        $roepnaam = trim($_POST['roepnaam'] ?? '');
        $voorvoegsel = trim($_POST['voorvoegsel'] ?? '');
        $achternaam = trim($_POST['achternaam'] ?? '');
        $geboortedatum = trim($_POST['geboortedatum'] ?? '');
        $woonplaats = trim($_POST['woonplaats'] ?? '');
        $telefoon = trim($_POST['telefoon'] ?? '');
        $geslacht = trim($_POST['geslacht'] ?? '');
        $adres = trim($_POST['adres'] ?? '');
        $postcode = trim($_POST['postcode'] ?? '');
        $telefoon2 = trim($_POST['telefoon2'] ?? '');

        if ($roepnaam === '' || $achternaam === '') {
            $melding = 'Vul minimaal een roepnaam en achternaam in.';
        } elseif ($actie === 'aanpassen' && $id <= 0) {
            $melding = 'Geen geldige deelnemer geselecteerd.';
        } else {

            // Geboortedatum controleren.
            $datum = null;

            if ($geboortedatum !== '') {
                $datum = DateTimeImmutable::createFromFormat(
                    '!Y-m-d',
                    $geboortedatum
                );

                if (
                    !$datum ||
                    $datum->format('Y-m-d') !== $geboortedatum
                ) {
                    $melding = 'Vul een geldige geboortedatum in.';
                }
            }

            if ($melding === '') {

                $gegevens = [
                    'roepnaam' => $roepnaam,
                    'voorvoegsel' => $voorvoegsel,
                    'achternaam' => $achternaam,
                    'geboortedatum' => $geboortedatum !== ''
                        ? $geboortedatum
                        : null,
                    'woonplaats' => $woonplaats,
                    'telefoon' => $telefoon,
                    'geslacht' => $geslacht,
                    'adres' => $adres,
                    'postcode' => $postcode,
                    'telefoon2' => $telefoon2,
                ];

                try {
                    if ($actie === 'aanpassen') {
                        $deelnemers->aanpassen($id, $gegevens);
                    } else {
                        $deelnemers->toevoegen($gegevens);
                    }

                    header('Location: Deelnemers.php?melding=opgeslagen');
                    exit;

                } catch (Throwable $e) {
                    error_log('Deelnemer opslaan: ' . $e->getMessage());
                    $melding = 'Het opslaan van de deelnemer is niet gelukt.';
                }
            }
        }
    } else {
        $melding = 'Ongeldige actie.';
    }
}

// Meldingen na doorsturen.
if (isset($_GET['melding'])) {
    if ($_GET['melding'] === 'opgeslagen') {
        $melding = 'De deelnemer is opgeslagen.';
        $meldingType = 'succes';
    } elseif ($_GET['melding'] === 'verwijderd') {
        $melding = 'De deelnemer is verwijderd.';
        $meldingType = 'succes';
    }
}

// Deelnemer ophalen om aan te passen.
$bewerkId = filter_var(
    $_GET['bewerk'] ?? null,
    FILTER_VALIDATE_INT
);

$bewerk = false;

if ($bewerkId !== false && $bewerkId > 0) {
    $bewerk = $deelnemers->ophalenEen($bewerkId);

    if (!$bewerk) {
        $melding = 'Deze deelnemer bestaat niet.';
        $meldingType = 'fout';
    }
}

// Alle deelnemers ophalen.
$lijst = $deelnemers->ophalen();

?>

<!DOCTYPE html>
<html lang="nl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Deelnemers | Jeugdvoetbaldagen</title>

    <link rel="stylesheet" href="../Css/Stylesheet.css?v=12">
    <style>
        .deelnemer-alle-velden { display:grid; grid-template-columns:minmax(120px, 1fr) 2fr; gap:4px 12px; margin:10px 0; min-width:220px; }
        .deelnemer-alle-velden dt { font-weight:700; color:#536153; }
        .deelnemer-alle-velden dd { margin:0; overflow-wrap:anywhere; }
        .deelnemers-overzicht details summary { cursor:pointer; font-weight:600; }
    </style>
</head>

<body class="page-deelnemers">

    <?php include __DIR__ . '/../Includes/Navigatie.php'; ?>

    <main class="deelnemers-page">

        <h1>
            <?= $bewerk ? 'Deelnemer aanpassen' : 'Deelnemers beheren' ?>
        </h1>

        <?php if ($melding !== ''): ?>
            <p class="melding <?= deelnemerH($meldingType) ?>">
                <?= deelnemerH($melding) ?>
            </p>
        <?php endif; ?>

        <section class="formulier-container">

            <h2>
                <?= $bewerk ? 'Gegevens aanpassen' : 'Nieuwe deelnemer toevoegen' ?>
            </h2>

            <form method="post" class="formulier">

                <?php csrfVeld(); ?>

                <input
                    type="hidden"
                    name="actie"
                    value="<?= $bewerk ? 'aanpassen' : 'toevoegen' ?>"
                >

                <input
                    type="hidden"
                    name="deelnemer_id"
                    value="<?= deelnemerH($bewerk['deelnemer_id'] ?? '') ?>"
                >

                <label for="roepnaam">Roepnaam *</label>
                <input
                    type="text"
                    id="roepnaam"
                    name="roepnaam"
                    maxlength="100"
                    value="<?= deelnemerH($bewerk['roepnaam'] ?? '') ?>"
                    required
                >

                <label for="voorvoegsel">Voorvoegsel</label>
                <input
                    type="text"
                    id="voorvoegsel"
                    name="voorvoegsel"
                    maxlength="40"
                    value="<?= deelnemerH($bewerk['voorvoegsel'] ?? '') ?>"
                >

                <label for="achternaam">Achternaam *</label>
                <input
                    type="text"
                    id="achternaam"
                    name="achternaam"
                    maxlength="120"
                    value="<?= deelnemerH($bewerk['achternaam'] ?? '') ?>"
                    required
                >

                <label for="geboortedatum">Geboortedatum</label>
                <input
                    type="date"
                    id="geboortedatum"
                    name="geboortedatum"
                    value="<?= deelnemerH($bewerk['geboortedatum'] ?? '') ?>"
                >

                <label for="woonplaats">Woonplaats</label>
                <input
                    type="text"
                    id="woonplaats"
                    name="woonplaats"
                    maxlength="120"
                    value="<?= deelnemerH($bewerk['woonplaats'] ?? '') ?>"
                >

                <label for="telefoon">Telefoon</label>
                <input
                    type="text"
                    id="telefoon"
                    name="telefoon"
                    maxlength="35"
                    value="<?= deelnemerH($bewerk['telefoon'] ?? '') ?>"
                >

                <label for="telefoon2">Tweede telefoonnummer</label>
                <input
                    type="text"
                    id="telefoon2"
                    name="telefoon2"
                    maxlength="35"
                    value="<?= deelnemerH($bewerk['telefoon2'] ?? '') ?>"
                >

                <label for="geslacht">Geslacht</label>
                <input
                    type="text"
                    id="geslacht"
                    name="geslacht"
                    maxlength="20"
                    value="<?= deelnemerH($bewerk['geslacht'] ?? '') ?>"
                >

                <label for="adres">Adres</label>
                <input
                    type="text"
                    id="adres"
                    name="adres"
                    maxlength="150"
                    value="<?= deelnemerH($bewerk['adres'] ?? '') ?>"
                >

                <label for="postcode">Postcode</label>
                <input
                    type="text"
                    id="postcode"
                    name="postcode"
                    maxlength="20"
                    value="<?= deelnemerH($bewerk['postcode'] ?? '') ?>"
                >

                <button type="submit">
                    <?= $bewerk ? 'Wijzigingen opslaan' : 'Deelnemer toevoegen' ?>
                </button>

                <?php if ($bewerk): ?>
                    <a href="Deelnemers.php">Annuleren</a>
                <?php endif; ?>

            </form>

        </section>

        <section class="deelnemers-overzicht">

            <h2>Alle deelnemers</h2>

            <?php if (empty($lijst)): ?>

                <p>Er zijn nog geen deelnemers toegevoegd.</p>

            <?php else: ?>

                <table>

                    <thead>
                        <tr>
                            <th>Naam</th>
                            <th>Geboortedatum</th>
                            <th>Woonplaats</th>
                            <th>Telefoon</th>
                            <th>Alle velden</th>
                            <th>Acties</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($lijst as $deelnemer): ?>

                            <tr>

                                <td>
                                    <?= deelnemerH(trim(
                                        ($deelnemer['roepnaam'] ?? '') . ' ' .
                                        ($deelnemer['voorvoegsel'] ?? '') . ' ' .
                                        ($deelnemer['achternaam'] ?? '')
                                    )) ?>
                                </td>

                                <td>
                                    <?= deelnemerH($deelnemer['geboortedatum'] ?? '') ?>
                                </td>

                                <td>
                                    <?= deelnemerH($deelnemer['woonplaats'] ?? '') ?>
                                </td>

                                <td>
                                    <?= deelnemerH($deelnemer['telefoon'] ?? '') ?>
                                </td>

                                <td>
                                    <details>
                                        <summary>Alle velden bekijken</summary>
                                        <dl class="deelnemer-alle-velden">
                                            <?php foreach ($deelnemer as $veldNaam => $veldWaarde): ?>
                                                <dt><?= deelnemerH(ucfirst(str_replace('_', ' ', (string) $veldNaam))) ?></dt>
                                                <dd><?= deelnemerH($veldWaarde === null || $veldWaarde === '' ? '—' : $veldWaarde) ?></dd>
                                            <?php endforeach; ?>
                                        </dl>
                                    </details>
                                </td>

                                <td>

                                    <a href="Deelnemers.php?bewerk=<?= (int) $deelnemer['deelnemer_id'] ?>">
                                        Aanpassen
                                    </a>

                                    <form
                                        method="post"
                                        class="verwijder"
                                        onsubmit="return confirm('Weet je zeker dat je deze deelnemer wilt verwijderen?');"
                                    >

                                        <?php csrfVeld(); ?>

                                        <input
                                            type="hidden"
                                            name="actie"
                                            value="verwijderen"
                                        >

                                        <input
                                            type="hidden"
                                            name="deelnemer_id"
                                            value="<?= (int) $deelnemer['deelnemer_id'] ?>"
                                        >

                                        <button type="submit">
                                            Verwijderen
                                        </button>

                                    </form>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>

            <?php endif; ?>

        </section>

    </main>

</body>
</html>
