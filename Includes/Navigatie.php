<?php
require_once __DIR__ . '/Beveiliging.php';

$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$base = '/voetbaldagen/';
$ingelogd = !empty($_SESSION['account_id']);
$rol = $_SESSION['account_rol'] ?? '';

$links = [
    'Index.php' => ['label' => 'Overzicht', 'url' => $base . 'Index.php'],
    'ImportCsv.php' => ['label' => 'Importeren', 'url' => $base . 'Pages/ImportCsv.php'],
    'Lidnummers.php' => ['label' => 'Lidnummers', 'url' => $base . 'Pages/Lidnummers.php'],
    'Deelnemers.php' => ['label' => 'Deelnemers', 'url' => $base . 'Pages/Deelnemers.php'],
    'Indelen.php' => ['label' => 'Indeling', 'url' => $base . 'Pages/Indelen.php'],
    'Teams.php' => ['label' => 'Teams', 'url' => $base . 'Pages/Teams.php'],
    'Kaderleden.php' => ['label' => 'Kaderleden', 'url' => $base . 'Pages/Kaderleden.php'],
    'Broodjes.php' => ['label' => 'Broodjes', 'url' => $base . 'Pages/Broodjes.php'],
    'Wedstrijden.php' => ['label' => 'Toernooi beheer', 'url' => $base . 'Pages/Wedstrijden.php'],
    'Scores.php' => ['label' => 'Wedstrijdscores', 'url' => $base . 'Pages/Scores.php'],
    'Activiteiten.php' => ['label' => 'Activiteiten', 'url' => $base . 'Pages/Activiteiten.php'],
    'Exports.php' => ['label' => 'Exporteren', 'url' => $base . 'Pages/Exports.php'],
];

if ($rol === 'BEHEERDER') {
    $links['Gebruikers.php'] = ['label' => 'Gebruikers', 'url' => $base . 'Pages/Gebruikers.php'];
}

$navEdities = [];
$navActieveEditie = null;

if ($ingelogd) {
    // Meestal is PDO al geladen door de pagina; anders hier laden.
    require_once __DIR__ . '/../Database/Connection.php';
    $navEdities = beschikbareEdities($pdo);
    $navActieveEditie = actieveEditie($pdo, $navEdities);
}

$fout = $_SESSION['account_fout'] ?? '';
$openModal = $_SESSION['account_modal'] ?? '';
unset($_SESSION['account_fout'], $_SESSION['account_modal']);
$actieUrl = $base . 'Scripts/AccountActie.php';
$editieActieUrl = $base . 'Scripts/EditieSelectie.php';
$terugNaar = $_SERVER['REQUEST_URI'] ?? ($base . 'Index.php');
?>
<style>
.nav-editie-switcher{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:9px 16px;background:#f4f7f2;border-top:1px solid #e3e9e1}
.nav-editie-switcher label{font-size:13px;font-weight:700;color:#28432d}
.nav-editie-switcher select{min-width:190px;max-width:100%;padding:8px 10px;border:1px solid #cbd6c8;border-radius:7px;background:#fff;color:#203326}
.nav-editie-switcher button{padding:8px 12px;border:0;border-radius:7px;background:#183421;color:#fff;font-weight:700;cursor:pointer}
.nav-editie-current{font-size:12px;color:#627064;margin-left:auto}
@media(max-width:650px){.nav-editie-switcher{align-items:stretch}.nav-editie-switcher select{flex:1;min-width:140px}.nav-editie-current{width:100%;margin-left:0}}
</style>
<header class="site-header" data-csrf="<?= h($_SESSION['csrf_token']) ?>">
    <div class="navbar">
        <a href="<?= $base ?>Index.php" class="nav-logo"><span class="logo-mark">V</span><span>Jeugdvoetbaldagen</span></a>
        <div class="nav-account">
            <?php if ($ingelogd): ?>
                <button type="button" class="account-button" onclick="accountOpen('accountModal')"><?= h($_SESSION['account_email'] ?? '') ?></button>
                <form class="nav-logout" method="post" action="<?= h($actieUrl) ?>">
                    <?php csrfVeld(); ?>
                    <input type="hidden" name="actie" value="uitloggen">
                    <input type="hidden" name="terug" value="<?= h($terugNaar) ?>">
                    <button type="submit" class="logout-button">Uitloggen</button>
                </form>
            <?php else: ?>
                <button type="button" onclick="accountOpen('loginModal')">Inloggen</button>
            <?php endif; ?>
        </div>
        <?php if ($ingelogd): ?>
            <nav class="nav-links" aria-label="Hoofdnavigatie">
                <?php foreach ($links as $file => $item): ?>
                    <a href="<?= h($item['url']) ?>" class="<?= $currentPage === $file ? 'active' : '' ?>"><?= h($item['label']) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>
    <?php if ($ingelogd && $navActieveEditie): ?>
        <form class="nav-editie-switcher" method="post" action="<?= h($editieActieUrl) ?>">
            <?php csrfVeld(); ?>
            <input type="hidden" name="terug" value="<?= h($terugNaar) ?>">
            <label for="globale-editie">Actieve editie</label>
            <select id="globale-editie" name="editie_id" required>
                <?php foreach ($navEdities as $navEditie): ?>
                    <option value="<?= (int) $navEditie['editie_id'] ?>" <?= (int) $navEditie['editie_id'] === (int) $navActieveEditie['editie_id'] ? 'selected' : '' ?>><?= h($navEditie['naam']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Toepassen</button>
            <span class="nav-editie-current">Alle editiegebonden pagina’s gebruiken deze keuze.</span>
        </form>
    <?php endif; ?>
</header>

<?php if ($ingelogd): ?>
<div class="modal" id="accountModal" style="display:none">
    <div class="modal-inhoud">
        <button type="button" class="modal-close" onclick="accountSluit('accountModal')" aria-label="Sluiten">×</button>
        <span class="eyebrow">Account</span>
        <h2>Mijn account</h2>
        <p><strong>E-mail</strong><br><?= h($_SESSION['account_email'] ?? '') ?></p>
        <p><strong>Rol</strong><br><?= h($rol) ?></p>
        <button type="button" onclick="accountSluit('accountModal')">Sluiten</button>
    </div>
</div>
<?php else: ?>
<div class="modal" id="loginModal" style="display:<?= $openModal === 'inloggen' ? 'flex' : 'none' ?>">
    <div class="modal-inhoud">
        <button type="button" class="modal-close" onclick="accountSluit('loginModal')" aria-label="Sluiten">×</button>
        <span class="eyebrow">Beveiligde omgeving</span>
        <h2>Inloggen</h2>
        <?php if ($fout && $openModal === 'inloggen'): ?><p class="notice notice-warning"><?= h($fout) ?></p><?php endif; ?>
        <form method="post" action="<?= h($actieUrl) ?>">
            <?php csrfVeld(); ?>
            <input type="hidden" name="actie" value="inloggen">
            <input type="hidden" name="terug" value="<?= h($terugNaar) ?>">
            <label for="login-email">E-mailadres</label><input id="login-email" type="email" name="email" autocomplete="username" required>
            <label for="login-wachtwoord">Wachtwoord</label><input id="login-wachtwoord" type="password" name="wachtwoord" autocomplete="current-password" required>
            <button type="submit">Inloggen</button>
        </form>
        <p class="wissel">Nog geen account? Vraag de beheerder om je kaderlidaccount klaar te zetten.</p>
    </div>
</div>
<?php endif; ?>
<script>
function accountOpen(id) {
    const scherm = document.getElementById(id);
    if (scherm) scherm.style.display = 'flex';
}
function accountSluit(id) {
    const scherm = document.getElementById(id);
    if (scherm) scherm.style.display = 'none';
}
document.addEventListener('DOMContentLoaded', function() {
    const header = document.querySelector('.site-header');
    if (!header) return;
    const token = header.dataset.csrf;
    document.querySelectorAll('form[method="post"], form:not([method])').forEach(function(form) {
        if (!form.querySelector('input[name="csrf_token"]')) {
            const veld = document.createElement('input');
            veld.type = 'hidden';
            veld.name = 'csrf_token';
            veld.value = token;
            form.appendChild(veld);
        }
    });
});
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        document.querySelectorAll('.modal').forEach(function(modal) {
            modal.style.display = 'none';
        });
    }
});
</script>
