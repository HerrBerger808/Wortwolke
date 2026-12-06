<?php
define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/includes/bootstrap.php';
require_once __DIR__ . '/layout.php';
Auth::require();

$mgr     = new WordCloudManager();
$errors  = [];
$defDm   = $mgr->getSetting('cloud_display_mode', 'cloud');
if (!in_array($defDm, ['cloud','list','umfrage'])) $defDm = 'cloud';
$session = ['title' => '', 'mode' => 'both', 'predefined_symbols' => [], 'display_mode' => $defDm, 'max_symbols' => 0, 'results_visibility' => 'immediate', 'results_visible_at' => null, 'closes_at' => null];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::requireCsrf();

    $session['title']        = clampText(post('title'), 255);
    $session['mode']         = post('mode', 'both');
    $session['display_mode'] = in_array(post('display_mode', ''), ['cloud','list','umfrage'])
        ? post('display_mode') : 'cloud';
    $session['max_symbols']  = max(0, min(WordCloudManager::MAX_SYMBOLS_ABS, (int)($_POST['max_symbols'] ?? 0)));
    if (!in_array($session['mode'], ['symbols','search','both'])) $session['mode'] = 'both';
    $resultsVisibility = in_array(post('results_visibility', ''), ['immediate','manual','scheduled'])
        ? post('results_visibility') : 'immediate';
    $resultsVisibleAt  = null;
    if ($resultsVisibility === 'scheduled' && !empty($_POST['results_visible_at'])) {
        $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('results_visible_at'));
        $resultsVisibleAt = $dt ? $dt->format('Y-m-d H:i:s') : null;
    }
    $closesAt = null;
    if (!empty($_POST['closes_at_enabled']) && !empty($_POST['closes_at'])) {
        $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('closes_at'));
        $closesAt = $dt ? $dt->format('Y-m-d H:i:s') : null;
    }
    $session['results_visibility'] = $resultsVisibility;
    $session['results_visible_at'] = $resultsVisibleAt;
    $session['closes_at']          = $closesAt;

    // Symbole auch im Modus „Nur Suche“ behalten – sie werden dort nur nicht angezeigt
    $symbols = [];
    {
        $ids       = (array) ($_POST['symbol_id']        ?? []);
        $labels    = (array) ($_POST['symbol_label']     ?? []);
        $imageUrls = (array) ($_POST['symbol_image_url'] ?? []);
        foreach ($ids as $i => $rawId) {
            $id       = (int) $rawId;
            $label    = is_string($labels[$i] ?? null) ? clampText($labels[$i], 80) : '';
            $imageUrl = is_string($imageUrls[$i] ?? null) ? trim($imageUrls[$i]) : '';
            if ($id !== 0 && $label !== '') {
                $sym = ['arasaac_id' => $id, 'label' => $label];
                $imageUrl = WordCloudManager::sanitizeImageUrl($id, $imageUrl);
                if ($imageUrl !== '') $sym['image_url'] = $imageUrl;
                $symbols[] = $sym;
            }
            if (count($symbols) >= WordCloudManager::MAX_SYMBOLS_ABS) break;
        }
        $session['predefined_symbols'] = $symbols;
    }

    if (empty($session['title'])) $errors[] = 'Bitte einen Titel eingeben.';
    if ($resultsVisibility === 'scheduled' && !$resultsVisibleAt)
        $errors[] = 'Bitte für „Ergebnisse ab Datum“ einen Zeitpunkt angeben.';
    if ($session['mode'] === 'symbols' && empty($symbols))
        $errors[] = 'Im Modus "Nur Symbole" muss mindestens ein Symbol hinzugefuegt werden.';

    if (empty($errors)) {
        $result = $mgr->createSession(
            $session['title'], $session['mode'], $symbols,
            Auth::currentUserId() ?: null, $session['display_mode'], $session['max_symbols'],
            $resultsVisibility, $resultsVisibleAt, $closesAt
        );
        setFlash('success', 'Sitzung angelegt. Code: <strong class="font-monospace">'
            . htmlspecialchars($result['code']) . '</strong>');
        header('Location: /admin/');
        exit;
    }
}

$existingJs = json_encode(
    array_map(fn($s) => [
        'id'        => (int)$s['arasaac_id'],
        'label'     => $s['label'],
        'image_url' => WordCloudManager::displayImageUrl((int) $s['arasaac_id'], $s['image_url'] ?? null),
    ], $session['predefined_symbols']),
    JSON_UNESCAPED_UNICODE
);

adminHead('Neue Sitzung');
adminNav('/admin/create.php');
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h2 class="fw-bold mb-0"><i class="bi bi-plus-circle-fill text-indigo me-2"></i>Neue Sitzung</h2>
    <a href="/admin/" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left me-1"></i>Zurück</a>
</div>

<?php if (!empty($errors)): ?>
<div class="alert alert-danger">
    <ul class="mb-0"><?php foreach($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<form method="POST" id="mainForm">
    <?= Auth::csrfInput() ?>
    <?php include __DIR__ . '/_session_form.php'; ?>
    <div class="mt-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check2 me-2"></i>Sitzung erstellen
        </button>
        <a href="/admin/" class="btn btn-outline-secondary">Abbrechen</a>
    </div>
</form>

<?php
require __DIR__ . '/_session_form_js.php';
adminFoot();
?>
