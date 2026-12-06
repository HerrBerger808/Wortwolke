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
    // Nur echte Downloads zählen – begrenzt, wie viele externe Abrufe ein Client auslösen kann
    if (rateLimitExceeded('symbol_fetch', 1200, 60)) {
        http_response_code(429);
        exit;
    }
    $local = (new WordCloudManager())->cacheRemoteImage($url);
}
if ($local === null) {
    http_response_code(404);
    exit;
}

header('Cache-Control: public, max-age=86400');
header('Location: ' . $local, true, 302);
