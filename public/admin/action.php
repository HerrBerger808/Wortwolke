<?php
define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/includes/bootstrap.php';
Auth::require();
Auth::requireCsrf();

$action = post('action');
$id     = (int) post('id');

if (!$id || !in_array($action, ['close','reopen','delete','reset','release_results'], true)) {
    setFlash('danger', 'Ungültige Anfrage.');
    header('Location: /admin/');
    exit;
}

$mgr     = new WordCloudManager();
$session = $mgr->getSession($id);

if (!$session) {
    setFlash('danger', 'Sitzung nicht gefunden.');
    header('Location: /admin/');
    exit;
}

// Lehrer dürfen nur eigene, nicht-Gast-Sitzungen verwalten
if (!Auth::isAdmin()) {
    if (!empty($session['is_guest'])) {
        setFlash('danger', 'Keine Berechtigung.');
        header('Location: /admin/');
        exit;
    }
    if ((int)($session['created_by'] ?? 0) !== Auth::currentUserId()) {
        setFlash('danger', 'Keine Berechtigung.');
        header('Location: /admin/');
        exit;
    }
}

$title = $session['title'];

$t = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
match ($action) {
    'close'           => [$mgr->closeSession($id),    setFlash('success', 'Sitzung "<strong>' . $t . '</strong>" geschlossen.')],
    'reopen'          => [$mgr->reopenSession($id, true), setFlash('success', 'Sitzung "<strong>' . $t . '</strong>" wieder geöffnet.')],
    'delete'          => [$mgr->deleteSession($id),   setFlash('success', 'Sitzung "<strong>' . $t . '</strong>" gelöscht.')],
    'reset'           => [$mgr->resetVotes($id),      setFlash('success', 'Stimmen der Sitzung "<strong>' . $t . '</strong>" zurückgesetzt.')],
    'release_results' => [$mgr->releaseResults($id),  setFlash('success', 'Ergebnisse für "<strong>' . $t . '</strong>" freigegeben.')],
    default           => null,
};

header('Location: /admin/');
exit;
