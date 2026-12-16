<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistRol(['BEHEERDER']);
require_once __DIR__ . '/../Database/Connection.php';
require_once __DIR__ . '/../Classes/Account.php';

$account = new Account();
$melding = '';
$fout = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();
    $actie = tekstVeld($_POST, 'actie');
    try {
        if ($actie === 'aanmaken') {
            $email = strtolower(tekstVeld($_POST, 'email'));
            $wachtwoord = $_POST['wachtwoord'] ?? '';
            $wachtwoord = is_string($wachtwoord) ? $wachtwoord : '';
            $rol = strtoupper(tekstVeld($_POST, 'rol'));
            $kaderlidId = null;

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Vul een geldig e-mailadres in.');
            }
            if (strlen($wachtwoord) < 12 || strlen($wachtwoord) > 4096) {
                throw new RuntimeException('Gebruik een wachtwoord van minimaal 12 tekens.');
            }
            if (!in_array($rol, ['BEHEERDER', 'KADERLID'], true)) {
                throw new RuntimeException('Kies een geldige rol.');
            }
            if ($account->emailBestaat($email)) {
                throw new RuntimeException('Er bestaat al een account met dit e-mailadres.');
            }
            if ($rol === 'KADERLID') {
                $kaderlidId = positiefGetal($_POST['kaderlid_id'] ?? null);
                if ($kaderlidId === false) {
                    throw new RuntimeException('Kies het kaderlid dat bij dit account hoort.');
                }
            }
            $account->aanmaken($email, $wachtwoord, $rol, $kaderlidId);
            $melding = 'Gebruiker is aangemaakt.';
        } elseif ($actie === 'status') {
            $id = positiefGetal($_POST['account_id'] ?? null);
            $actief = ($_POST['actief'] ?? '') === '1' ? 1 : 0;
            if (!$id || $id === (int) $_SESSION['account_id'] && $actief === 0) {
                throw new RuntimeException('Je kunt je eigen account niet uitschakelen.');
            }
            $account->statusWijzigen((int) $id, $actief);
            $melding = $actief ? 'Account geactiveerd.' : 'Account uitgeschakeld.';
        } elseif ($actie === 'wachtwoord') {
            $id = positiefGetal($_POST['account_id'] ?? null);
            $wachtwoord = $_POST['nieuw_wachtwoord'] ?? '';
            if (!$id || !is_string($wachtwoord) || strlen($wachtwoord) < 12 || strlen($wachtwoord) > 4096) {
                throw new RuntimeException('Kies een wachtwoord van minimaal 12 tekens.');
            }
            $account->wachtwoordWijzigen((int) $id, $wachtwoord);
            $melding = 'Wachtwoord is gewijzigd.';
        } elseif ($actie === 'verwijderen') {
            $id = positiefGetal($_POST['account_id'] ?? null);
            if (!$id || (int) $id === (int) $_SESSION['account_id']) {
                throw new RuntimeException('Je kunt je eigen account niet verwijderen.');
            }
            $account->verwijderen((int) $id);
            $melding = 'Account verwijderd.';
        } else {
            throw new RuntimeException('Ongeldige actie.');
        }
    } catch (RuntimeException | InvalidArgumentException $e) {
        $fout = $e->getMessage();
    } catch (PDOException $e) {
        error_log('Gebruikersbeheer: ' . $e->getMessage());
        $fout = 'Opslaan is niet gelukt. Controleer de database-instellingen en of het e-mailadres al bestaat.';
    }
}

$gebruikers = $account->gebruikers();
$kaderleden = $account->kaderledenZonderAccount();
?>
<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gebruikersbeheer | Voetbaldagen</title>
    <link rel="stylesheet" href="../Css/Stylesheet.css">
    <style>
    .users-wrap{max-width:1180px;margin:40px auto;padding:0 22px}
    .users-heading{display:flex;justify-content:space-between;align-items:end;gap:20px;margin-bottom:26px}
    .users-heading h1{margin:0}.users-sub{color:#718071;margin:8px 0 0}
    .users-card{background:#fff;border:1px solid #e4e9e3;border-radius:12px;padding:24px;margin:20px 0;box-shadow:0 8px 26px #14201508}
    .users-form{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;align-items:end}
    .users-form label,.users-card label{display:block;font-size:13px;font-weight:700;margin-bottom:6px}
    .users-form input,.users-form select,.users-card input{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid #d9e0d8;border-radius:7px;background:#fbfcfa}
    .users-form button,.user-action{border:0;border-radius:7px;padding:11px 14px;background:#183421;color:#fff;font-weight:700;cursor:pointer}
    .users-table-wrap{overflow-x:auto}.users-table{width:100%;border-collapse:collapse;min-width:650px}
    .users-table th,.users-table td{text-align:left;padding:13px 12px;border-bottom:1px solid #edf0ec;font-size:14px}
    .role-pill{display:inline-block;padding:5px 8px;border-radius:20px;background:#edf4e8;font-size:11px;font-weight:800}
    .user-actions{display:flex;flex-wrap:wrap;gap:7px}.user-actions form{margin:0}
    .user-action.secondary{background:#eef1ed;color:#26372a}.user-action.danger{background:#fff0ef;color:#a52a25}
    .notice{padding:12px 15px;border-radius:8px;background:#eef7e9;color:#315d25}.error{background:#fff0ef;color:#a52a25}
    .muted{color:#7a857a;font-size:12px}\n    [hidden]{display:none!important}
    @media(max-width:850px){.users-form{grid-template-columns:1fr 1fr}.users-heading{display:block}}
    @media(max-width:520px){.users-form{grid-template-columns:1fr}.users-card{padding:16px}}
    </style>
</head>
<body>
<div class="ball-layer" id="ballLayer" aria-hidden="true"></div>
<?php include __DIR__ . '/../Includes/Navigatie.php'; ?>
<main class="users-wrap">
    <div class="users-heading">
        <div><p class="login-eyebrow">BEHEEROMGEVING</p><h1>Gebruikersbeheer</h1><p class="users-sub">Beheer wie toegang heeft tot de Jeugdvoetbaldagen.</p></div>
        <span class="role-pill"><?= count($gebruikers) ?> accounts</span>
    </div>

    <?php if ($melding): ?><p class="notice"><?= h($melding) ?></p><?php endif; ?>
    <?php if ($fout): ?><p class="notice error"><?= h($fout) ?></p><?php endif; ?>

    <section class="users-card">
        <h2>Nieuw account</h2>
        <p class="muted">Accounts kunnen alleen door een beheerder worden aangemaakt. Deel het tijdelijke wachtwoord veilig met de gebruiker.</p>
        <form method="post" class="users-form">
            <?php csrfVeld(); ?><input type="hidden" name="actie" value="aanmaken">
            <div><label for="email">E-mailadres</label><input id="email" name="email" type="email" required></div>
            <div><label for="wachtwoord">Tijdelijk wachtwoord</label><input id="wachtwoord" name="wachtwoord" type="password" minlength="12" autocomplete="new-password" required></div>
            <div><label for="rol">Rol</label><select id="rol" name="rol" onchange="document.getElementById('kaderlid-keuze').hidden=this.value!=='KADERLID'"><option value="KADERLID">Kaderlid</option><option value="BEHEERDER">Beheerder</option></select></div>
            <div id="kaderlid-keuze" hidden><label for="kaderlid_id">Kaderlid koppelen</label><select id="kaderlid_id" name="kaderlid_id"><option value="">Selecteer kaderlid</option><?php foreach ($kaderleden as $k): ?><option value="<?= (int)$k['kaderlid_id'] ?>"><?= h(trim($k['voornaam'].' '.$k['achternaam']).' — '.$k['email']) ?></option><?php endforeach; ?></select></div>
            <div><button type="submit">Account aanmaken</button></div>
        </form>
        <?php if (!$kaderleden): ?><p class="muted">Alle bekende kaderleden hebben al een account of er zijn nog geen kaderleden geregistreerd.</p><?php endif; ?>
    </section>

    <section class="users-card">
        <h2>Bestaande accounts</h2>
        <div class="users-table-wrap">
        <table class="users-table">
            <thead><tr><th>Gebruiker</th><th>Rol</th><th>Status</th><th>Acties</th></tr></thead>
            <tbody>
            <?php foreach ($gebruikers as $u): ?>
                <tr>
                    <td><strong><?= h($u['email']) ?></strong><?php if ($u['kaderlid_id']): ?><br><span class="muted"><?= h(trim($u['kaderlid_naam'])) ?></span><?php endif; ?></td>
                    <td><span class="role-pill"><?= h($u['rol']) ?></span></td>
                    <td><?= (int)$u['actief'] === 1 ? 'Actief' : 'Uitgeschakeld' ?></td>
                    <td><div class="user-actions">
                        <?php if ((int)$u['account_id'] !== (int)$_SESSION['account_id']): ?>
                        <form method="post"><?php csrfVeld(); ?><input type="hidden" name="actie" value="status"><input type="hidden" name="account_id" value="<?= (int)$u['account_id'] ?>"><input type="hidden" name="actief" value="<?= (int)$u['actief'] === 1 ? '0' : '1' ?>"><button class="user-action secondary" type="submit"><?= (int)$u['actief'] === 1 ? 'Uitschakelen' : 'Activeren' ?></button></form>
                        <form method="post" onsubmit="return confirm('Weet je zeker dat je dit account wilt verwijderen?')"><?php csrfVeld(); ?><input type="hidden" name="actie" value="verwijderen"><input type="hidden" name="account_id" value="<?= (int)$u['account_id'] ?>"><button class="user-action danger" type="submit">Verwijderen</button></form>
                        <?php endif; ?>
                        <button class="user-action" type="button" onclick="document.getElementById('pw-<?= (int)$u['account_id'] ?>').hidden=false">Wachtwoord resetten</button>
                        </div>
                        <form id="pw-<?= (int)$u['account_id'] ?>" method="post" hidden style="margin-top:10px;display:flex;gap:8px;max-width:360px"><?php csrfVeld(); ?><input type="hidden" name="actie" value="wachtwoord"><input type="hidden" name="account_id" value="<?= (int)$u['account_id'] ?>"><input type="password" name="nieuw_wachtwoord" minlength="12" placeholder="Nieuw wachtwoord" required><button class="user-action" type="submit">Opslaan</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$gebruikers): ?><tr><td colspan="4">Er zijn nog geen accounts.</td></tr><?php endif; ?>
            </tbody>
        </table>
        </div>
    </section>
</main>
</body>
</html>
