<?php
/**
 * Eenmalig het eerste kaderlid-account aanmaken.
 * Alleen uitvoeren via CLI vanuit de projectmap.
 *
 * Vereiste omgevingsvariabelen:
 * DB_HOST, DB_NAME, DB_USER, DB_PASSWORD, KADERLID_ID,
 * KADERLID_EMAIL en KADERLID_PASSWORD.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../Database/Connection.php';

$email = getenv('KADERLID_EMAIL') ?: '';
$password = getenv('KADERLID_PASSWORD') ?: '';
$kaderlidId = filter_var(getenv('KADERLID_ID'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || strlen($password) > 4096 || !$kaderlidId) {
    fwrite(STDERR, "Stel KADERLID_EMAIL, KADERLID_PASSWORD en een geldig KADERLID_ID in. Het wachtwoord moet minimaal 12 tekens zijn.\n");
    exit(1);
}

$check = $pdo->prepare('SELECT kaderlid_id FROM kaderlid WHERE kaderlid_id = ? LIMIT 1');
$check->execute([$kaderlidId]);
if (!$check->fetchColumn()) {
    fwrite(STDERR, "Het opgegeven kaderlid_id bestaat niet in de tabel kaderlid.\n");
    exit(1);
}

$email = strtolower(trim($email));
$hash = password_hash($password, PASSWORD_DEFAULT);
$existing = $pdo->prepare('SELECT account_id FROM account WHERE email = ? LIMIT 1');
$existing->execute([$email]);
$accountId = $existing->fetchColumn();

if ($accountId) {
    $stmt = $pdo->prepare("UPDATE account
                           SET wachtwoord_hash = ?, rol = 'KADERLID', kaderlid_id = ?, actief = 1
                           WHERE account_id = ?");
    $stmt->execute([$hash, $kaderlidId, $accountId]);
    fwrite(STDOUT, "Bestaand account omgezet naar een actief kaderlidaccount. Verwijder daarna dit bootstrap-script van de webserver.\\n");
} else {
    $stmt = $pdo->prepare("INSERT INTO account (email, wachtwoord_hash, rol, kaderlid_id, actief)
                           VALUES (?, ?, 'KADERLID', ?, 1)");
    $stmt->execute([$email, $hash, $kaderlidId]);
    fwrite(STDOUT, "Kaderlid-account aangemaakt. Verwijder daarna dit bootstrap-script van de webserver.\\n");
}
