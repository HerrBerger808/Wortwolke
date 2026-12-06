<?php
/**
 * Aktuelle Cloud-Daten abrufen (Polling)
 * GET /api/data.php?code=XXXXXX&token=xxxxx
 * Kein Login erforderlich.
 */
define('APP_ROOT', dirname(__DIR__, 2));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

$code  = is_string($_GET['code'] ?? null)  ? strtoupper(trim($_GET['code'])) : '';
$token = is_string($_GET['token'] ?? null) ? trim($_GET['token']) : '';

$mgr     = new WordCloudManager();
$session = preg_match('/^[A-Z0-9]{4,8}$/', $code) ? $mgr->getSessionByCode($code) : null;

if (!$session) {
    jsonResponse(['error' => 'Sitzung nicht gefunden'], 404);
}

$sessionId      = (int) $session['id'];
$resultsVisible = $mgr->areResultsVisible($session);

jsonResponse([
    'status'          => WordCloudManager::isSessionOpen($session) ? 'active' : 'closed',
    'results_visible' => $resultsVisible,
    'items'           => $resultsVisible ? $mgr->getCloudData($sessionId, $session['predefined_symbols']) : [],
    'my_votes'        => WordCloudManager::isValidToken($token) ? $mgr->getParticipantVotes($sessionId, $token) : [],
    'participants'    => $mgr->activeParticipants($sessionId),
]);
