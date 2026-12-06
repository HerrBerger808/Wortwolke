<?php
/**
 * Stimme umschalten (toggle)
 * POST /api/vote.php  (JSON-Body)
 * Body: { code, token, arasaac_id }
 * Kein Login erforderlich. Beschriftung und Bild bestimmt der Server.
 */
define('APP_ROOT', dirname(__DIR__, 2));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'error' => 'Method Not Allowed'], 405);
}

$body = json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true);
if (!is_array($body)) {
    jsonResponse(['success' => false, 'error' => 'Ungültiger JSON-Body'], 400);
}

$code      = is_string($body['code'] ?? null)  ? strtoupper(trim($body['code'])) : '';
$token     = is_string($body['token'] ?? null) ? trim($body['token']) : '';
$arasaacId = is_numeric($body['arasaac_id'] ?? null) ? (int) $body['arasaac_id'] : 0;

if (!preg_match('/^[A-Z0-9]{4,8}$/', $code))  jsonResponse(['success' => false, 'error' => 'Ungültiger Sitzungscode'], 400);
if (!WordCloudManager::isValidToken($token)) jsonResponse(['success' => false, 'error' => 'Ungültiges Token'], 400);
if ($arasaacId === 0)                         jsonResponse(['success' => false, 'error' => 'Ungültige Symbol-ID'], 400);

// Großzügig (ganze Klassen teilen sich oft eine IP), bremst aber automatisierte Massen-Stimmen
if (rateLimitExceeded('vote', 1200, 60)) {
    jsonResponse(['success' => false, 'error' => 'Zu viele Anfragen – bitte kurz warten.'], 429);
}

try {
    $mgr = new WordCloudManager();
    jsonResponse($mgr->toggleVote($code, $token, $arasaacId));
} catch (\Throwable $e) {
    error_log('Wortwolke vote: ' . $e->getMessage());
    jsonResponse(['success' => false, 'error' => 'Serverfehler beim Abstimmen'], 500);
}
