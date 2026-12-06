<?php
define('APP_ROOT', dirname(__DIR__));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

$code    = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(get('code', ''))), 0, 8);
$mgr     = new WordCloudManager();
$session = $code ? $mgr->getSessionByCode($code) : null;
$embed   = !empty($_GET['embed']);
$appTitle = appTitle();

$displayMode = 'cloud';
if ($session) {
    $dm = $session['display_mode'] ?? 'cloud';
    $displayMode = in_array($dm, ['cloud', 'list', 'umfrage']) ? $dm : 'cloud';
}
$isActive = $session && WordCloudManager::isSessionOpen($session);
$isClosed = $session && !$isActive;
$impressumLink = impressumLink('color:#9ca3af;font-size:11px;text-decoration:none;');
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $session ? e($session['title']) . ' – Ergebnisse' : e($appTitle) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/cloud.css">
    <style>
        html, body { height: 100%; margin: 0; }
        body { display: flex; flex-direction: column; background: #f0f2f8; font-family: system-ui, sans-serif; }

        .resultsbar {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: #fff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-shrink: 0;
        }
        .resultsbar-title { font-weight: 700; font-size: 1.05rem; }
        .resultsbar-meta  { font-size: 12px; opacity: .75; }

        .cloud-area {
            flex: 1 1 auto;
            overflow: hidden;
            position: relative;
            background: #fff;
        }
        #cloudCanvas {
            position: absolute; left: 0; top: 0;
            transform-origin: 0 0;
        }
        .cloud-empty {
            text-align: center; color: #9ca3af;
            position: absolute; top: 50%; left: 50%;
            transform: translate(-50%, -50%);
            width: 80%; pointer-events: none;
        }
        .cloud-empty i { font-size: 3.5rem; display: block; margin-bottom: 10px; }

        .statusbar {
            background: #fff; border-top: 1px solid #e5e7eb;
            padding: 6px 20px;
            display: flex; align-items: center; justify-content: space-between;
            font-size: 12px; color: #9ca3af;
            flex-shrink: 0;
        }

        body.embed-mode .resultsbar,
        body.embed-mode .statusbar { display: none !important; }
        body.embed-mode .cloud-area { background: #fff; }
    </style>
</head>
<body<?= $embed ? ' class="embed-mode"' : '' ?>>

<?php if (!$code || !$session): ?>
<div style="display:flex;align-items:center;justify-content:center;height:100%;flex-direction:column;gap:12px;color:#6b7280;">
    <i class="bi bi-exclamation-circle" style="font-size:3rem;"></i>
    <p style="margin:0;">Sitzung nicht gefunden.</p>
</div>
<?php else: ?>

<div class="resultsbar">
    <span class="resultsbar-title">
        <i class="bi bi-bar-chart-fill me-2 opacity-75"></i><?= e($session['title']) ?>
    </span>
    <span class="resultsbar-meta">
        <?= $isClosed ? 'Abgeschlossen' : 'Live' ?>
        <?php if (!$isClosed): ?>&nbsp;·&nbsp;<span id="lastUpdate"></span><?php endif; ?>
    </span>
</div>

<div class="cloud-area cloud-static" id="cloudArea">
    <div class="cloud-empty" id="cloudEmpty">
        <i class="bi bi-cursor-fill"></i>
        <p>Noch keine Stimmen abgegeben.</p>
    </div>
    <div class="cloud-empty d-none" id="cloudNotice">
        <i class="bi bi-eye-slash-fill"></i>
        <p id="cloudNoticeText"></p>
    </div>
    <div id="cloudCanvas"></div>
</div>

<?php if (!$embed): ?>
<div class="statusbar">
    <span id="participantInfo"></span>
    <div style="display:flex;align-items:center;gap:12px;">
        <a href="https://symbole.urff.app" target="_blank" rel="noopener"
           style="font-size:11px;color:#9ca3af;text-decoration:none;">
            Symbole: © <span style="text-decoration:underline;">BildWort</span>
        </a>
        <?= $impressumLink ?>
    </div>
</div>
<?php endif; ?>

<?php endif; ?>

<?php if ($session): ?>
<script src="/assets/js/cloud.js"></script>
<script>
(function () {
    'use strict';

    const DATA_URL  = <?= json_encode('/api/data.php?code=' . urlencode($session['session_code'])) ?>;
    const IS_CLOSED = <?= $isClosed ? 'true' : 'false' ?>;
    const POLL_MS   = <?= defined('POLL_MS') ? (int)POLL_MS : 3000 ?>;
    let pollTimer   = null;

    const view = WortwolkeCloud.create({
        area:        document.getElementById('cloudArea'),
        canvas:      document.getElementById('cloudCanvas'),
        empty:       document.getElementById('cloudEmpty'),
        displayMode: <?= json_encode($displayMode) ?>,
        placeholder: <?= json_encode(WordCloudManager::PLACEHOLDER_IMG) ?>,
    });

    function notice(text) {
        const el = document.getElementById('cloudNotice');
        document.getElementById('cloudNoticeText').textContent = text || '';
        el.classList.toggle('d-none', !text);
        if (text) {
            view.clear();
            document.getElementById('cloudEmpty').classList.add('d-none');
        }
    }

    function load() {
        fetch(DATA_URL)
            .then(r => {
                if (r.status === 404) {
                    clearInterval(pollTimer);
                    notice('Diese Abstimmung ist nicht mehr verfügbar.');
                    return null;
                }
                return r.ok ? r.json() : null;
            })
            .then(data => {
                if (!data || !Array.isArray(data.items)) return;   // Störung: letzten Stand behalten
                if (!IS_CLOSED && data.status === 'closed') { location.reload(); return; }
                if (data.results_visible === false) {
                    notice('Die Ergebnisse wurden noch nicht freigegeben.');
                } else {
                    notice('');
                    view.render(data.items);
                }
                const pi = document.getElementById('participantInfo');
                if (pi) pi.textContent = (data.participants || 0) + ' Teilnehmer aktiv';
                const lu = document.getElementById('lastUpdate');
                if (lu) lu.textContent = new Date().toLocaleTimeString('de');
            })
            .catch(() => {});
    }

    load();
    if (!IS_CLOSED) pollTimer = setInterval(load, POLL_MS);
})();
</script>
<?php endif; ?>

</body>
</html>
