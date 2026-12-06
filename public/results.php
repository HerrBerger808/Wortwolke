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

        .sym-card {
            display: inline-flex; flex-direction: column; align-items: center;
            padding: 6px; cursor: default; border-radius: 10px;
            transition: transform .15s;
        }
        .sym-lbl   { text-align: center; color: #374151; word-break: break-word; max-width: 100px; }
        .sym-votes { font-size: 10px; color: #9ca3af; }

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

<div class="cloud-area" id="cloudArea">
    <div class="cloud-empty" id="cloudEmpty">
        <i class="bi bi-cursor-fill"></i>
        <p>Noch keine Stimmen abgegeben.</p>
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

<script>
(function () {
    'use strict';

    <?php if (!$session): ?>
    // no session
    <?php else: ?>

    const SESSION_ID   = <?= (int)$session['id'] ?>;
    const DATA_URL     = <?= json_encode('/api/data.php?code=' . urlencode($session['session_code'])) ?>;
    const DISPLAY_MODE = <?= json_encode($displayMode) ?>;
    const IS_CLOSED    = <?= $isClosed ? 'true' : 'false' ?>;
    const POLL_MS      = <?= defined('POLL_MS') ? (int)POLL_MS : 3000 ?>;

    const cloudLayout  = new Map();

    function esc(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function calcSize(v, mx) {
        const r = mx > 0 ? v / mx : 0;
        return { img: Math.round(60 + r * 100), font: Math.round(11 + r * 8) };
    }

    function getImageUrl(item) {
        return esc(item.image_url || <?= json_encode(WordCloudManager::PLACEHOLDER_IMG) ?>);
    }

    function renderCloud(items) {
        const area   = document.getElementById('cloudArea');
        const canvas = document.getElementById('cloudCanvas');
        const empty  = document.getElementById('cloudEmpty');
        if (!items.length) {
            empty.classList.remove('d-none');
            canvas.innerHTML = '';
            return;
        }
        empty.classList.add('d-none');
        const mx = Math.max(...items.map(i => +i.vote_count), 1);

        if (DISPLAY_MODE === 'list' || DISPLAY_MODE === 'umfrage') {
            renderList(items, mx, area, canvas);
        } else {
            renderWordCloud(items, mx, area, canvas);
        }
    }

    function renderList(items, mx, area, canvas) {
        const areaW = area.clientWidth || 600;
        canvas.style.cssText =
            `position:absolute;left:0;top:0;transform-origin:0 0;width:${areaW}px;` +
            `display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:center;` +
            `gap:10px;padding:16px;box-sizing:border-box;`;
        const sorted = [...items].sort((a, b) => b.vote_count - a.vote_count);
        canvas.innerHTML = '';
        sorted.forEach(item => {
            const aid = +item.arasaac_id;
            const sz  = calcSize(item.vote_count, mx);
            const c   = document.createElement('div');
            c.className = 'sym-card';
            c.innerHTML = `<img src="${getImageUrl(item)}" alt="" loading="lazy"
                style="width:${sz.img}px;height:${sz.img}px;object-fit:contain;">
                <span class="sym-lbl" style="font-size:${sz.font}px;">${esc(item.label)}</span>
                <span class="sym-votes">${item.vote_count} ×</span>`;
            canvas.appendChild(c);
        });
        autoFit(area, canvas);
    }

    function renderWordCloud(items, mx, area, canvas) {
        const areaW = area.clientWidth  || 600;
        const areaH = area.clientHeight || 400;
        const sorted = [...items].sort((a, b) => b.vote_count - a.vote_count);
        const existing = new Set([...canvas.children].map(c => c.dataset.aid));
        const incoming = new Set(sorted.map(i => String(+i.arasaac_id)));

        [...canvas.children].forEach(c => {
            if (!incoming.has(c.dataset.aid)) c.remove();
        });

        sorted.forEach((item, idx) => {
            const aid = String(+item.arasaac_id);
            const sz  = calcSize(item.vote_count, mx);
            let card  = canvas.querySelector(`[data-aid="${aid}"]`);
            if (!card) {
                card = document.createElement('div');
                card.className   = 'sym-card';
                card.dataset.aid = aid;
                card.style.position = 'absolute';
                canvas.appendChild(card);
            }
            card.innerHTML = `<img src="${getImageUrl(item)}" alt="" loading="lazy"
                style="width:${sz.img}px;height:${sz.img}px;object-fit:contain;">
                <span class="sym-lbl" style="font-size:${sz.font}px;">${esc(item.label)}</span>
                <span class="sym-votes">${item.vote_count} ×</span>`;

            if (!cloudLayout.has(aid)) {
                const angle = (idx * 137.5) * Math.PI / 180;
                const r     = Math.min(areaW, areaH) * 0.08 * Math.sqrt(idx + 1);
                const x     = Math.max(4, Math.min(areaW - sz.img - 4, (areaW / 2 - sz.img / 2) + r * Math.cos(angle)));
                const y     = Math.max(4, Math.min(areaH - sz.img - 4, (areaH / 2 - sz.img / 2) + r * Math.sin(angle)));
                cloudLayout.set(aid, { x, y });
            }
            const { x, y } = cloudLayout.get(aid);
            card.style.left = x + 'px';
            card.style.top  = y + 'px';
        });
        autoFit(area, canvas);
    }

    function autoFit(area, canvas) {
        if (!canvas.children.length) return;
        const areaW = area.clientWidth  || 600;
        const areaH = area.clientHeight || 400;
        const cntW  = canvas.scrollWidth  || areaW;
        const cntH  = canvas.scrollHeight || areaH;
        const scale = Math.min(areaW / (cntW + 8), areaH / (cntH + 8), 1.5);
        canvas.style.transform = `scale(${scale})`;
    }

    // Für geschlossene Sitzungen: einmalig laden
    if (IS_CLOSED) {
        fetch(DATA_URL)
            .then(r => r.json())
            .then(data => renderCloud(data.items || []))
            .catch(() => {});
    } else {
        // Für aktive Sitzungen: Polling
        function poll() {
            fetch(DATA_URL)
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'closed') { location.reload(); return; }
                    if (data.results_visible !== false) renderCloud(data.items || []);
                    const pi = document.getElementById('participantInfo');
                    if (pi) pi.textContent = (data.participants || 0) + ' Teilnehmer aktiv';
                    const lu = document.getElementById('lastUpdate');
                    if (lu) lu.textContent = new Date().toLocaleTimeString('de');
                })
                .catch(() => {});
        }
        poll();
        setInterval(poll, POLL_MS);
        window.addEventListener('resize', () => {
            const canvas = document.getElementById('cloudCanvas');
            const area   = document.getElementById('cloudArea');
            if (canvas && area) autoFit(area, canvas);
        });
    }

    <?php endif; ?>
})();
</script>

</body>
</html>
