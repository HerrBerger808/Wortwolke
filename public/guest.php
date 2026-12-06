<?php
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/includes/bootstrap.php';

$mgr            = new WordCloudManager();
$guestEnabled   = $mgr->getSetting('guest_sessions_enabled', '0') === '1';
$guestHours     = max(1, (int) $mgr->getSetting('guest_session_hours', '24'));
$guestMaxActive = max(0, (int) $mgr->getSetting('guest_max_active', (string) WordCloudManager::DEFAULT_GUEST_MAX_ACTIVE));
$appTitle       = appTitle();

$errors  = [];
$created = null;

/** Gäste dürfen nur BildWort-Symbole (positive IDs) verwenden, keine Uploads */
function postedGuestSymbols(): array
{
    $ids       = (array) ($_POST['symbol_id']        ?? []);
    $labels    = (array) ($_POST['symbol_label']     ?? []);
    $imageUrls = (array) ($_POST['symbol_image_url'] ?? []);
    $symbols   = [];
    foreach ($ids as $i => $rawId) {
        $id    = (int) $rawId;
        $label = is_string($labels[$i] ?? null) ? clampText($labels[$i], 80) : '';
        if ($id <= 0 || $label === '') continue;
        $sym = ['arasaac_id' => $id, 'label' => $label];
        $url = WordCloudManager::sanitizeImageUrl($id, is_string($imageUrls[$i] ?? null) ? trim($imageUrls[$i]) : '');
        if ($url !== '') $sym['image_url'] = $url;
        $symbols[] = $sym;
        if (count($symbols) >= WordCloudManager::MAX_SYMBOLS_ABS) break;
    }
    return $symbols;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $guestEnabled) {
    // CSRF manuell (kein Auth::requireCsrf, da kein Admin-Login)
    $csrf = post('csrf_token', '');
    if (!$csrf || !hash_equals($_SESSION['guest_csrf'] ?? '', $csrf)) {
        $errors[] = 'Sicherheitsfehler – bitte Seite neu laden.';
    } else {
        $title      = clampText(post('title'), 255);
        $mode       = post('mode', 'both');
        $displayMode = post('display_mode', 'cloud');
        $maxSymbols  = max(0, (int)($_POST['max_symbols'] ?? 0));
        if (!in_array($mode, ['symbols', 'search', 'both'])) $mode = 'both';
        if (!in_array($displayMode, ['cloud', 'list', 'umfrage'])) $displayMode = 'cloud';

        $resultsVisibility = post('results_visibility', 'immediate');
        if (!in_array($resultsVisibility, ['immediate','manual','scheduled'])) $resultsVisibility = 'immediate';
        $resultsVisibleAt = null;
        if ($resultsVisibility === 'scheduled' && !empty($_POST['results_visible_at'])) {
            $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('results_visible_at'));
            if ($dt) $resultsVisibleAt = $dt->format('Y-m-d H:i:s');
        }
        $closesAt = null;
        if (!empty($_POST['closes_at_enabled']) && !empty($_POST['closes_at'])) {
            $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('closes_at'));
            if ($dt) $closesAt = $dt->format('Y-m-d H:i:s');
        }

        $symbols = postedGuestSymbols();

        if ($title === '') $errors[] = 'Bitte einen Titel eingeben.';
        if ($resultsVisibility === 'scheduled' && !$resultsVisibleAt)
            $errors[] = 'Bitte für „Ergebnisse ab Datum“ einen Zeitpunkt angeben.';
        if ($mode === 'symbols' && empty($symbols))
            $errors[] = 'Im Modus „Nur Symbole" muss mindestens ein Symbol hinzugefügt werden.';

        if (empty($errors) && rateLimitExceeded('guest_create', 10, 3600)) {
            $errors[] = 'Zu viele neue Gastsitzungen von diesem Anschluss. Bitte später erneut versuchen.';
        }

        if (empty($errors) && $guestMaxActive > 0) {
            if ($mgr->countActiveGuestSessions() >= $guestMaxActive) {
                $errors[] = 'Derzeit sind keine weiteren Gastsitzungen möglich (Maximum von '
                    . $guestMaxActive . ' aktiven Sitzungen erreicht). Bitte später versuchen.';
            }
        }

        if (empty($errors)) {
            $result  = $mgr->createGuestSession($title, $mode, $symbols, $guestHours, $displayMode, $maxSymbols, $resultsVisibility, $resultsVisibleAt, $closesAt);
            $created = $result;
        }
    }
}

// CSRF-Token für das Formular generieren
if (empty($_SESSION['guest_csrf'])) {
    $_SESSION['guest_csrf'] = bin2hex(random_bytes(32));
}

$existingJs = '[]';
if (!$created && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $existingJs = json_encode(array_map(fn($s) => [
        'id'        => $s['arasaac_id'],
        'label'     => $s['label'],
        'image_url' => WordCloudManager::displayImageUrl((int) $s['arasaac_id'], $s['image_url'] ?? null),
    ], postedGuestSymbols()), JSON_UNESCAPED_UNICODE);
}

$baseUrl = appBaseUrl();
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gast-Sitzung erstellen – <?= e($appTitle) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-indigo">
    <div class="container">
        <a class="navbar-brand fw-bold" href="/">
            <i class="bi bi-chat-square-text-fill me-2"></i><?= e($appTitle) ?>
        </a>
        <a href="/" class="btn btn-sm btn-outline-light">
            <i class="bi bi-house me-1"></i>Startseite
        </a>
    </div>
</nav>

<div class="container py-5" style="max-width:860px;">

<?php if (!$guestEnabled): ?>
    <div class="text-center py-5">
        <i class="bi bi-lock-fill display-1 text-muted opacity-25 d-block mb-3"></i>
        <h3 class="fw-bold">Gastsitzungen deaktiviert</h3>
        <p class="text-muted">Diese Funktion ist derzeit nicht verfügbar.</p>
        <a href="/" class="btn btn-primary mt-2">Zurück zur Startseite</a>
    </div>

<?php elseif ($created): ?>
    <!-- Erfolg: Links anzeigen -->
    <div class="card border-0 shadow-sm">
        <div class="card-body text-center py-5">
            <i class="bi bi-check-circle-fill text-success display-3 d-block mb-3"></i>
            <h3 class="fw-bold">Sitzung erstellt!</h3>
            <p class="text-muted mb-4">
                Deine Gastsitzung läuft automatisch nach
                <strong><?= fmtHours($guestHours) ?></strong> ab.
            </p>

            <div class="row g-3 justify-content-center mb-4">
                <div class="col-12 col-md-6">
                    <div class="card border-success">
                        <div class="card-body text-start">
                            <div class="fw-bold mb-1"><i class="bi bi-people-fill text-success me-2"></i>Teilnehmer-Link</div>
                            <div class="font-monospace small text-break mb-2" id="participantUrl">
                                <?= e($baseUrl . '/join.php?code=' . $created['code']) ?>
                            </div>
                            <button class="btn btn-sm btn-outline-success" onclick="copyText('participantUrl', this)">
                                <i class="bi bi-clipboard me-1"></i>Kopieren
                            </button>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-6">
                    <div class="card border-warning">
                        <div class="card-body text-start">
                            <div class="fw-bold mb-1"><i class="bi bi-shield-lock-fill text-warning me-2"></i>Dein Admin-Link</div>
                            <div class="font-monospace small text-break mb-2" id="adminUrl">
                                <?= e($baseUrl . '/guest-admin.php?token=' . $created['token']) ?>
                            </div>
                            <button class="btn btn-sm btn-outline-warning" onclick="copyText('adminUrl', this)">
                                <i class="bi bi-clipboard me-1"></i>Kopieren
                            </button>
                            <div class="text-muted mt-2" style="font-size:11px;">
                                <i class="bi bi-exclamation-triangle me-1"></i>Diesen Link sicher aufbewahren – er wird nur einmal angezeigt!
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mb-4">
                <div class="text-muted small mb-2">Teilnehmer-Code</div>
                <div class="display-6 fw-bold font-monospace text-indigo letter-spacing-wide">
                    <?= e($created['code']) ?>
                </div>
            </div>

            <div class="d-flex gap-2 justify-content-center flex-wrap">
                <a href="<?= e('/join.php?code=' . $created['code']) ?>" target="_blank"
                   class="btn btn-primary">
                    <i class="bi bi-eye me-1"></i>Zur Sitzung
                </a>
                <a href="<?= e('/guest-admin.php?token=' . $created['token']) ?>"
                   class="btn btn-warning text-dark">
                    <i class="bi bi-shield-lock me-1"></i>Sitzung verwalten
                </a>
                <a href="/guest.php" class="btn btn-outline-secondary">
                    <i class="bi bi-plus me-1"></i>Neue Sitzung
                </a>
            </div>
        </div>
    </div>

<?php else: ?>
    <div class="mb-4">
        <h2 class="fw-bold"><i class="bi bi-person-plus-fill text-success me-2"></i>Gast-Sitzung erstellen</h2>
        <p class="text-muted">
            Erstelle eine eigene Wortwolken-Sitzung ohne Anmeldung.
            Du erhältst einen Admin-Link und einen Teilnehmer-Link.
            Die Sitzung wird nach <strong><?= fmtHours($guestHours) ?></strong> automatisch gelöscht.
        </p>
    </div>

    <?php if (!empty($errors)): ?>
    <div class="alert alert-danger mb-4">
        <ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= e($e) ?></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>

    <form method="POST" id="guestForm">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['guest_csrf']) ?>">

        <?php
        // Formular-Partials wiederverwenden
        $defaultDm = $mgr->getSetting('cloud_display_mode', 'cloud');
        if (!in_array($defaultDm, ['cloud','list','umfrage'])) $defaultDm = 'cloud';
        $session = [
            'title'               => post('title', ''),
            'mode'                => post('mode', 'both'),
            'display_mode'        => post('display_mode', $defaultDm),
            'max_symbols'         => max(0, (int)($_POST['max_symbols'] ?? 0)),
            'predefined_symbols'  => [],
            'results_visibility'  => post('results_visibility', 'immediate'),
            'results_visible_at'  => post('results_visible_at') ?: null,
            'closes_at'           => !empty($_POST['closes_at_enabled']) && !empty($_POST['closes_at'])
                                        ? post('closes_at') : null,
        ];
        $hideImageUpload = true;
        include __DIR__ . '/admin/_session_form.php';
        ?>

        <div class="mt-4 d-flex gap-2 flex-wrap">
            <button type="submit" class="btn btn-success btn-lg">
                <i class="bi bi-check2 me-2"></i>Sitzung erstellen
            </button>
            <a href="/" class="btn btn-outline-secondary btn-lg">Abbrechen</a>
        </div>
    </form>

    <?php include __DIR__ . '/admin/_session_form_js.php'; ?>

<?php endif; ?>
</div>

<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script>
function copyText(id, btn) {
    const text = document.getElementById(id).textContent.trim();
    navigator.clipboard.writeText(text).then(() => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check me-1"></i>Kopiert!';
        setTimeout(() => { btn.innerHTML = orig; }, 1800);
    }).catch(() => { prompt('Bitte manuell kopieren:', text); });
}
</script>
</body>
</html>
