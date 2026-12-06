<?php
/**
 * Bild-Proxy für BildWort-Symbole
 * GET /api/symbol.php?f=<dateiname>
 *
 * Lädt das Bild einmalig auf den Server (public/cache/symbols/) und leitet dorthin weiter.
 * So rufen die Browser der Teilnehmenden den externen Server nie selbst auf (Datenschutz).
 */
define('APP_ROOT', dirname(__DIR__, 2));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

$f   = is_string($_GET['f'] ?? null) ? $_GET['f'] : '';
$url = WordCloudManager::SYMBOL_IMAGE_BASE . $f;
if (!WordCloudManager::isRemoteSymbolUrl($url)) {
    http_response_code(404);
    exit;
}

$local = WordCloudManager::cachedPathFor($url);
if ($local === null) {
    $mgr = new WordCloudManager();
    // Nur Bilder nachladen, die die Anwendung kennt (Suchergebnis oder vordefiniertes Symbol) –
    // beliebige Dateinamen lösen keine externen Abrufe aus
    if (!$mgr->isKnownSymbolImage($url)) {
        http_response_code(404);
        exit;
    }
    if (rateLimitExceeded('symbol_fetch', 1200, 60)) {
        http_response_code(429);
        exit;
    }
    $local = $mgr->cacheRemoteImage($url);
}
if ($local === null) {
    http_response_code(404);
    exit;
}

// Weiterleitung nicht zwischenspeichern – die Bilddatei selbst darf der Browser cachen
header('Cache-Control: no-cache');
header('Location: ' . $local, true, 302);
