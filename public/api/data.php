<?php
/**
 * Aktuelle Cloud-Daten abrufen (Polling)
 * GET /api/data.php?code=XXXXXX   (Header X-WC-Token: Teilnehmer-Token, optional)
 * Kein Login erforderlich.
 */
define('APP_ROOT', dirname(__DIR__, 2));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

$code  = is_string($_GET['code'] ?? null)  ? strtoupper(trim($_GET['code'])) : '';
// Token im Header statt in der URL – landet so nicht in Server-Logs
$token = is_string($_SERVER['HTTP_X_WC_TOKEN'] ?? null) ? trim($_SERVER['HTTP_X_WC_TOKEN']) : '';

$mgr     = new WordCloudManager();
$session = preg_match('/^[A-Z0-9]{4,8}$/', $code) ? $mgr->getSessionByCode($code) : null;

if (!$session) {
    jsonResponse(['error' => 'Sitzung nicht gefunden'], 404);
}

$sessionId      = (int) $session['id'];
$resultsVisible = $mgr->areResultsVisible($session);
$myItems        = WordCloudManager::isValidToken($token)
    ? $mgr->getParticipantVoteItems($sessionId, $token, $session['predefined_symbols']) : [];

jsonResponse([
    'status'          => WordCloudManager::isSessionOpen($session) ? 'active' : 'closed',
    'results_visible' => $resultsVisible,
    'items'           => $resultsVisible ? $mgr->getCloudData($sessionId, $session['predefined_symbols']) : [],
    'my_votes'        => array_column($myItems, 'arasaac_id'),
    'my_items'        => $myItems,
    'participants'    => $mgr->activeParticipants($sessionId),
]);
