<?php
/**
 * Eenmalig een beheerderaccount aanmaken wanneer er nog geen beheerder bestaat.
 * Alleen uitvoeren via CLI:
 * DB_HOST=... DB_NAME=... DB_USER=... DB_PASSWORD=... ADMIN_EMAIL=... ADMIN_PASSWORD=... php Scripts/maak-admin.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../Database/Connection.php';

$email = getenv('ADMIN_EMAIL') ?: '';
$password = getenv('ADMIN_PASSWORD') ?: '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || strlen($password) > 4096) {
    fwrite(STDERR, "Stel ADMIN_EMAIL en ADMIN_PASSWORD in. Het wachtwoord moet minimaal 12 tekens zijn.\n");
    exit(1);
}

$count = (int) $pdo->query("SELECT COUNT(*) FROM account WHERE rol = 'BEHEERDER'")->fetchColumn();
if ($count > 0) {
    fwrite(STDERR, "Er bestaat al een beheerderaccount. Gebruik het normale gebruikersbeheer.\n");
    exit(1);
}
$check = $pdo->prepare('SELECT 1 FROM account WHERE email = ?');
$check->execute([strtolower(trim($email))]);
if ($check->fetchColumn()) {
    fwrite(STDERR, "Dit e-mailadres is al in gebruik.\n");
    exit(1);
}

$stmt = $pdo->prepare("INSERT INTO account (email, wachtwoord_hash, rol, kaderlid_id, actief)
                       VALUES (?, ?, 'BEHEERDER', NULL, 1)");
$stmt->execute([strtolower(trim($email)), password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "Eerste beheerder is aangemaakt. Verwijder daarna dit bootstrap-script van de webserver.\n");
