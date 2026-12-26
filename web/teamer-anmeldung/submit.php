<?php

/**
 * @file
 * Empfaenger fuer das statische Teamer-Bewerbungsformular.
 */

declare(strict_types=1);

const TEAMER_DATA_FILE = __DIR__ . '/data/bewerbungen.jsonl';

/**
 * Gibt eine einfache Fehlerseite aus und beendet die Ausfuehrung.
 */
function teamer_error(string $message): void
{
    http_response_code(400);
    header('Content-Type: text/html; charset=utf-8');

    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    echo '<!DOCTYPE html>' . "\n"
        . '<html lang="de">' . "\n"
        . '<head>' . "\n"
        . '<meta charset="utf-8">' . "\n"
        . '<meta name="viewport" content="width=device-width, initial-scale=1">' . "\n"
        . '<meta name="robots" content="noindex, nofollow">' . "\n"
        . '<title>Fehler – Watercraft Teamer-Programm</title>' . "\n"
        . '<style>'
        . 'body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;background:#f2f3f5;color:#1f2a24;line-height:1.6;}'
        . 'header{background:#0b3d2e;color:#fff;padding:2rem 1.25rem;}'
        . 'header .inner{max-width:720px;margin:0 auto;}'
        . 'header h1{margin:0;font-size:1.6rem;}'
        . 'main{max-width:720px;margin:2rem auto;padding:0 1.25rem;}'
        . '.card{background:#fff;border-radius:14px;padding:1.75rem 1.5rem;box-shadow:0 6px 24px rgba(11,61,46,.08);}'
        . 'a.btn{display:inline-block;margin-top:1.2rem;padding:.75rem 1.6rem;background:#c9a227;color:#1f2a24;font-weight:700;text-decoration:none;border-radius:999px;}'
        . 'footer{background:#0b3d2e;color:#d6e4dd;padding:1.5rem 1.25rem;margin-top:2.5rem;}'
        . 'footer .inner{max-width:720px;margin:0 auto;font-size:.9rem;}'
        . 'footer a{color:#f0d786;}'
        . '</style>' . "\n"
        . '</head>' . "\n"
        . '<body>' . "\n"
        . '<header><div class="inner"><h1>Watercraft Teamer-Programm</h1></div></header>' . "\n"
        . '<main><div class="card">' . "\n"
        . '<h2>Deine Bewerbung konnte nicht gesendet werden</h2>' . "\n"
        . '<p>' . $safeMessage . '</p>' . "\n"
        . '<a class="btn" href="index.html">Zurück zur Bewerbung</a>' . "\n"
        . '</div></main>' . "\n"
        . '<footer><div class="inner">'
        . '<a href="https://www.watercraft-fishing.com/impressum" target="_blank" rel="noopener">Impressum</a>'
        . ' &nbsp;·&nbsp; '
        . '<a href="https://www.watercraft-fishing.com/datenschutz" target="_blank" rel="noopener">Datenschutz</a>'
        . '</div></footer>' . "\n"
        . '</body>' . "\n"
        . '</html>' . "\n";
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: index.html', true, 302);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/x-www-form-urlencoded') !== 0) {
    teamer_error('Ungültiger Anfrage-Typ. Bitte sende das Formular erneut ab.');
}

if (($_COOKIE['teamer_form'] ?? '') !== '1') {
    teamer_error('Deine Sitzung konnte nicht bestätigt werden. Bitte stelle sicher, dass JavaScript aktiviert ist, lade die Bewerbungsseite neu und sende das Formular erneut.');
}

$name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
$email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
$consent = isset($_POST['consent']) && $_POST['consent'] === '1';
$honeypot = isset($_POST['website']) && is_string($_POST['website']) ? trim($_POST['website']) : '';

// Honeypot gefuellt: stiller Erfolg fuer Bots, nichts speichern.
if ($honeypot !== '') {
    header('Location: danke.html', true, 303);
    exit;
}

$nameLength = function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name);
if ($nameLength < 2 || $nameLength > 100) {
    teamer_error('Bitte gib einen Namen mit 2 bis 100 Zeichen an.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    teamer_error('Bitte gib eine gültige E-Mail-Adresse an.');
}

if (!$consent) {
    teamer_error('Bitte bestätige die Einwilligung zur Verarbeitung deiner Angaben.');
}

try {
    $now = new DateTimeImmutable('now', new DateTimeZone('Europe/Vienna'));
} catch (Exception $e) {
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
}

$entry = [
    'zeit' => $now->format('c'),
    'name' => $name,
    'email' => $email,
];

$json = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    teamer_error('Interner Fehler beim Verarbeiten der Angaben. Bitte versuche es später erneut.');
}

$dataDir = dirname(TEAMER_DATA_FILE);
if (!is_dir($dataDir) && !mkdir($dataDir, 0750, true) && !is_dir($dataDir)) {
    teamer_error('Interner Fehler beim Speichern der Bewerbung. Bitte versuche es später erneut.');
}

$written = @file_put_contents(TEAMER_DATA_FILE, $json . "\n", FILE_APPEND | LOCK_EX);
if ($written === false) {
    teamer_error('Interner Fehler beim Speichern der Bewerbung. Bitte versuche es später erneut.');
}

header('Location: danke.html', true, 303);
exit;
