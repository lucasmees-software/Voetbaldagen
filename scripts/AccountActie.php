<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';

$terug = $_POST['terug'] ?? '';
$toegestanePaginas = [
    '/voetbaldagen/Index.php',
    '/voetbaldagen/Pages/Edities.php',
    '/voetbaldagen/Pages/Deelnemers.php',
    '/voetbaldagen/Pages/Kaderleden.php',
    '/voetbaldagen/Pages/Teams.php',
    '/voetbaldagen/Pages/Wedstrijden.php',
    '/voetbaldagen/Pages/Broodjes.php',
];
$pad = is_string($terug) ? parse_url($terug, PHP_URL_PATH) : false;
$query = is_string($terug) ? parse_url($terug, PHP_URL_QUERY) : false;

if (!in_array($pad, $toegestanePaginas, true) || preg_match('/[\r\n\\\\]/', (string) $terug)) {
    $terug = '/voetbaldagen/Index.php';
} else {
    $terug = $pad . ($query ? '?' . $query : '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    controleerCsrf();
    $actie = tekstVeld($_POST, 'actie');

    if ($actie === 'uitloggen' && !empty($_SESSION['account_id'])) {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $cookie = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $cookie['path'], $cookie['domain'], $cookie['secure'], $cookie['httponly']);
        }

        session_destroy();
    } elseif ($actie === 'inloggen') {
        require_once __DIR__ . '/../Classes/Account.php';
        $account = new Account();
        $email = tekstVeld($_POST, 'email');
        $wachtwoord = $_POST['wachtwoord'] ?? '';
        $wachtwoord = is_string($wachtwoord) ? $wachtwoord : '';

        try {
            $gebruiker = $account->inloggen($email, $wachtwoord);

            if ($gebruiker) {
                startSessie($gebruiker);
            } else {
                $_SESSION['account_fout'] = 'E-mailadres of wachtwoord klopt niet, of het account is niet actief.';
                $_SESSION['account_modal'] = 'inloggen';
            }
        } catch (Throwable $e) {
            error_log('Inloggen: ' . $e->getMessage());
            $_SESSION['account_fout'] = 'Inloggen is tijdelijk niet mogelijk. Probeer het later opnieuw.';
            $_SESSION['account_modal'] = 'inloggen';
        }
    }
}

header('Location: ' . $terug);
exit;

function startSessie(array $gebruiker): void
{
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['account_id'] = $gebruiker['account_id'];
    $_SESSION['account_email'] = $gebruiker['email'];
    $_SESSION['account_rol'] = $gebruiker['rol'];
}