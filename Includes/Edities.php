<?php
/**
 * Haal alle beschikbare edities op.
 */
function haalEdities(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT editie_id, naam, begindatum, einddatum, capaciteit_deelnemers
         FROM editie
         ORDER BY begindatum DESC, editie_id DESC'
    );

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Kies de editie uit GET/POST, anders de laatst gekozen editie in de sessie,
 * en als laatste redmiddel de nieuwste editie.
 */
function haalGeselecteerdeEditie(PDO $pdo): ?array
{
    $edities = haalEdities($pdo);

    if (!$edities) {
        unset($_SESSION['geselecteerde_editie_id']);
        return null;
    }

    $aangevraagd = $_GET['editie_id'] ?? $_POST['editie_id'] ?? null;
    if ($aangevraagd !== null && $aangevraagd !== '') {
        $id = filter_var($aangevraagd, FILTER_VALIDATE_INT);
        if ($id !== false && $id > 0) {
            foreach ($edities as $editie) {
                if ((int) $editie['editie_id'] === (int) $id) {
                    $_SESSION['geselecteerde_editie_id'] = (int) $id;
                    return $editie;
                }
            }
        }
    }

    $sessieId = filter_var(
        $_SESSION['geselecteerde_editie_id'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($sessieId !== false && $sessieId > 0) {
        foreach ($edities as $editie) {
            if ((int) $editie['editie_id'] === (int) $sessieId) {
                return $editie;
            }
        }
    }

    // Kies bij voorkeur de nieuwste echte editie; een DEMO/TEST-editie
    // wordt alleen actief als er geen normale editie bestaat.
    $standaard = $edities[0];
    foreach ($edities as $kandidaat) {
        if (!preg_match('/^(DEMO|TEST)\\b/i', (string) $kandidaat['naam'])) {
            $standaard = $kandidaat;
            break;
        }
    }

    $_SESSION['geselecteerde_editie_id'] = (int) $standaard['editie_id'];
    return $standaard;
}

/**
 * Kleine herbruikbare dropdown. De huidige pagina blijft geopend.
 */
function toonEditieKeuze(array $edities, int $geselecteerdeId): void
{
    echo '<form method="get" class="editie-keuze-form">';
    echo '<label for="editie_id">Geselecteerde editie</label>';
    echo '<select name="editie_id" id="editie_id" onchange="this.form.submit()">';

    foreach ($edities as $editie) {
        $id = (int) $editie['editie_id'];
        $naam = htmlspecialchars((string) $editie['naam'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $selected = $id === $geselecteerdeId ? ' selected' : '';
        echo '<option value="' . $id . '"' . $selected . '>' . $naam . '</option>';
    }

    echo '</select>';
    echo '<noscript><button type="submit">Toon editie</button></noscript>';
    echo '</form>';
}
