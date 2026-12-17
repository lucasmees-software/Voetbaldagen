<?php
require_once __DIR__ . '/../Includes/Beveiliging.php';
vereistInloggen();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Deze actie kan alleen via het formulier worden uitgevoerd.');
}

controleerCsrf();
require_once __DIR__ . '/../Database/Connection.php';

$editieId = filter_var(
    $_POST['editie_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($editieId === false || $editieId === null) {
    http_response_code(400);
    exit('Kies een geldige editie.');
}

$stmt = $pdo->prepare(
    'SELECT editie_id FROM editie WHERE editie_id = ? LIMIT 1'
);
$stmt->execute([$editieId]);
$gevondenId = $stmt->fetchColumn();

if (!$gevondenId) {
    http_response_code(404);
    exit('De gekozen editie bestaat niet.');
}

// Beide sessienamen worden bijgewerkt voor compatibiliteit met bestaande pagina’s.
$_SESSION['actieve_editie_id'] = (int) $gevondenId;
$_SESSION['huidige_editie_id'] = (int) $gevondenId;

// Alleen terugsturen naar een lokaal pad binnen deze website.
$terug = (string) ($_POST['terug'] ?? '/voetbaldagen/Index.php');
$parsed = parse_url($terug);
$pad = $parsed['path'] ?? '';
$query = isset($parsed['query']) ? '?' . $parsed['query'] : '';

if (
    !is_string($pad)
    || strpos($pad, '/voetbaldagen/') !== 0
    || str_contains($pad, "\r")
    || str_contains($pad, "\n")
) {
    $pad = '/voetbaldagen/Index.php';
    $query = '';
}

header('Location: ' . $pad . $query);
exit;
