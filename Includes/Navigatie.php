<?php
require_once __DIR__ . '/Beveiliging.php';

$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$base = '/voetbaldagen/';
$ingelogd = !empty($_SESSION['account_id']);
$rol = $_SESSION['account_rol'] ?? '';
$links = [
    'Index.php' => ['label' => 'Overzicht', 'url' => $base . 'Index.php'],
    'Edities.php' => ['label' => 'Edities & resultaten', 'url' => $base . 'Pages/Edities.php'],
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
$fout = $_SESSION['account_fout'] ?? '';
$openModal = $_SESSION['account_modal'] ?? '';
unset($_SESSION['account_fout'], $_SESSION['account_modal']);
$actieUrl = $base . 'Scripts/AccountActie.php';
?>
<header class="site-header" data-csrf="<?= h($_SESSION['csrf_token']) ?>">
    <div class="navbar">
        <a href="<?= $base ?>Index.php" class="nav-logo"><span class="logo-mark">V</span><span>Jeugdvoetbaldagen</span></a>
        <div class="nav-account">
            <?php if ($ingelogd): ?>
                <button type="button" class="account-button" onclick="accountOpen('accountModal')"><?= h($_SESSION['account_email'] ?? '') ?></button>
                <form class="nav-logout" method="post" action="<?= h($actieUrl) ?>">
                    <?php csrfVeld(); ?>
                    <input type="hidden" name="actie" value="uitloggen">
                    <input type="hidden" name="terug" value="<?= h($_SERVER['REQUEST_URI'] ?? $base . 'Index.php') ?>">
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
            <input type="hidden" name="terug" value="<?= h($_SERVER['REQUEST_URI'] ?? $base . 'Index.php') ?>">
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
