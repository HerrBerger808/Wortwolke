<?php
/**
 * BildWort-Suchproxy
 * GET /api/search.php?q=essen
 * Kein Login erforderlich.
 */
define('APP_ROOT', dirname(__DIR__, 2));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$q    = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$lang = is_string($_GET['lang'] ?? null) ? $_GET['lang'] : (defined('APP_LANG') ? APP_LANG : 'de');
$lang = preg_replace('/[^a-z]/', '', strtolower($lang)) ?: 'de';

if (mb_strlen($q) < 2 || mb_strlen($q) > 100) {
    echo '[]';
    exit;
}

// Schutz vor Missbrauch des Proxys (großzügig – ganze Klassen teilen sich oft eine IP)
if (rateLimitExceeded('search', 300, 60)) {
    http_response_code(429);
    echo '[]';
    exit;
}

$mgr = new WordCloudManager();
echo json_encode($mgr->searchArasaac($q, $lang), JSON_UNESCAPED_UNICODE);
