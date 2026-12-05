<?php
/**
 * Temporäres Debug-Skript – nach Diagnose löschen!
 * Aufruf: /api/search_debug.php?q=hund
 */
define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/includes/bootstrap.php';

// Nur für eingeloggte Admins oder wenn kein Login-System aktiv
header('Content-Type: text/plain; charset=utf-8');

$q   = trim($_GET['q'] ?? 'hund');
$url = 'https://symbole.urff.app/api/v1/search?q=' . rawurlencode($q) . '&limit=5&images=origin';

echo "=== BildWort API Debug ===\n";
echo "URL: $url\n\n";

// cURL-Test
echo "--- cURL ---\n";
if (!function_exists('curl_init')) {
    echo "cURL: NICHT verfügbar\n";
} else {
    echo "cURL: verfügbar\n";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => 'Wortwolke/1.0',
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_VERBOSE        => false,
    ]);
    $raw   = curl_exec($ch);
    $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err   = curl_error($ch);
    $errno = curl_errno($ch);
    curl_close($ch);

    echo "HTTP-Code: $code\n";
    if ($err) echo "Fehler ($errno): $err\n";
    if ($raw !== false) {
        echo "Antwort (erste 500 Zeichen):\n" . substr($raw, 0, 500) . "\n";
    } else {
        echo "Keine Antwort erhalten\n";
    }
}

echo "\n--- allow_url_fopen ---\n";
echo "allow_url_fopen: " . (ini_get('allow_url_fopen') ? 'On' : 'Off') . "\n";

echo "\n--- PHP-Version ---\n";
echo PHP_VERSION . "\n";

echo "\n--- Netzwerk-Test (DNS) ---\n";
$ip = @gethostbyname('symbole.urff.app');
echo "symbole.urff.app -> " . ($ip === 'symbole.urff.app' ? 'DNS-Auflösung fehlgeschlagen' : $ip) . "\n";
