<?php
define('APP_ROOT', dirname(__DIR__));
define('NO_SESSION', true);
require_once APP_ROOT . '/includes/bootstrap.php';

$code    = substr(preg_replace('/[^A-Z0-9]/', '', strtoupper(get('code', ''))), 0, 8);
$mgr     = new WordCloudManager();
$session = $code ? $mgr->getSessionByCode($code) : null;

$appTitle = appTitle();
$mode     = $session['mode']   ?? '';
$isActive = $session && WordCloudManager::isSessionOpen($session);
$isClosed = $session && !$isActive;

$impressumLink = impressumLink('color:#9ca3af;font-size:11px;text-decoration:none;');

$displayMode = 'cloud';
if ($session) {
    $dm = $session['display_mode'] ?? 'cloud';
    $displayMode = in_array($dm, ['cloud', 'list', 'umfrage']) ? $dm : 'cloud';
}

$embed     = !empty($_GET['embed']);
$hidecloud = $embed && !empty($_GET['hidecloud']);

// Presets als JSON für JS (image_url für eigene Bilder mitgeben)
$presetsJson = $session
    ? json_encode(
        array_map(fn($s) => [
            'id'        => (int) $s['arasaac_id'],
            'label'     => $s['label'],
            'image_url' => WordCloudManager::displayImageUrl((int) $s['arasaac_id'], $s['image_url'] ?? null) ?: null,
        ], $session['predefined_symbols'] ?? []),
        JSON_UNESCAPED_UNICODE
    )
    : '[]';

?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $session ? e($session['title']) . ' – ' : '' ?><?= e($appTitle) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="/assets/css/cloud.css">
    <style>
        /* ---- Layout ---- */
        html, body { height: 100%; margin: 0; }
        body { display: flex; flex-direction: column; background: #f0f2f8; font-family: system-ui, sans-serif; }

        /* ---- Top-Bar ---- */
        .topbar {
            background: linear-gradient(135deg, #4f46e5, #7c3aed);
            color: #fff;
            padding: 10px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
            flex-shrink: 0;
        }
        .topbar-title { font-size: 1.1rem; font-weight: 700; }
        .topbar-meta  { font-size: 12px; opacity: .8; }
        .topbar-right { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
        .code-badge   { background: rgba(255,255,255,.15); padding: 4px 12px;
                        border-radius: 20px; font-family: monospace; font-size: 1.2rem;
                        font-weight: 800; letter-spacing: 4px; }
        .live-pill    { display: flex; align-items: center; gap: 5px; font-size: 12px; opacity: .9; }
        .live-dot     { width: 7px; height: 7px; background: #4ade80; border-radius: 50%;
                        animation: blink 1.4s infinite; }
        @keyframes blink { 0%,100%{opacity:1;} 50%{opacity:.2;} }

        /* ---- Suchleiste ---- */
        .searchbar {
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
            padding: 12px 20px;
            flex-shrink: 0;
        }
        .searchbar .form-control { border-radius: 12px; }
        .search-drop {
            display: flex; flex-wrap: wrap; gap: 8px;
            max-height: 180px; overflow-y: auto;
            padding-top: 8px;
        }
        .search-item {
            display: flex; flex-direction: column; align-items: center;
            width: 74px; padding: 5px 4px; border: 2px solid #e5e7eb;
            border-radius: 10px; background: #fff; cursor: pointer;
            text-align: center; transition: border-color .12s, transform .1s;
            user-select: none;
        }
        .search-item:hover { border-color: #4f46e5; background: #f5f3ff; transform: translateY(-1px); }
        .search-item:active { transform: scale(.95); }
        .search-item img { width: 50px; height: 50px; object-fit: contain; }
        .search-item .kw { font-size: 10px; color: #555; margin-top: 2px;
                           white-space: nowrap; overflow: hidden; text-overflow: ellipsis; width: 100%; }

        /* ---- Preset-Leiste (Modus symbols/both) ---- */
        .presetbar {
            background: #fff;
            border-bottom: 1px solid #e5e7eb;
            padding: 12px 20px;
            flex-shrink: 0;
            max-height: 40vh; overflow-y: auto;   /* viele Symbole: Ergebnisbereich bleibt sichtbar */
        }
        .presetbar-label { font-size: 11px; font-weight: 600; text-transform: uppercase;
                           letter-spacing: 1px; color: #9ca3af; margin-bottom: 10px; }
        .preset-row { display: flex; flex-wrap: wrap; gap: 10px; }

        /* ---- Limit-Anzeige ---- */
        .vote-limit-bar {
            background: #fff; border-bottom: 1px solid #e5e7eb;
            padding: 9px 20px; display: flex; align-items: center;
            gap: 14px; flex-shrink: 0; font-size: 13px;
        }
        .vote-limit-label { font-weight: 700; color: #374151; white-space: nowrap; flex-shrink: 0; }
        .vote-limit-dots  { display: flex; gap: 7px; align-items: center; flex-wrap: wrap; }
        .vote-dot-slot {
            width: 18px; height: 18px; border-radius: 50%;
            background: #e5e7eb; border: 2px solid #d1d5db;
            transition: background .25s, border-color .25s;
        }
        .vote-dot-slot.filled { background: #4f46e5; border-color: #4f46e5; }
        .vote-limit-bar.at-limit .vote-dot-slot.filled { background: #f59e0b; border-color: #f59e0b; }
        .vote-limit-track {
            flex: 1; background: #e5e7eb; border-radius: 6px; height: 12px; min-width: 60px;
        }
        .vote-limit-fill {
            background: #4f46e5; border-radius: 6px; height: 12px;
            transition: width .4s ease; min-width: 0;
        }
        .vote-limit-bar.at-limit .vote-limit-fill { background: #f59e0b; }
        .vote-limit-counter {
            font-weight: 700; color: #4f46e5; white-space: nowrap;
            min-width: 44px; text-align: right; flex-shrink: 0;
        }
        .vote-limit-bar.at-limit .vote-limit-counter { color: #f59e0b; }
        .vote-limit-msg {
            font-size: 11px; color: #6b7280; white-space: nowrap; flex-shrink: 0;
        }
        .vote-limit-bar.at-limit .vote-limit-msg { color: #d97706; font-weight: 600; }

        /* ---- Wolken-Bereich ---- */
        .cloud-area {
            flex: 1 1 auto; overflow: hidden;
            position: relative;
            min-height: 240px;
        }
        #cloudCanvas {
            position: absolute; left: 0; top: 0;
            transform-origin: 0 0;
        }
        .cloud-empty { text-align: center; color: #9ca3af;
                       position: absolute; top: 50%; left: 50%;
                       transform: translate(-50%,-50%); width: 80%; pointer-events: none; }
        .cloud-empty i { font-size: 3.5rem; display: block; margin-bottom: 10px; }

        /* ---- Status-Footer ---- */
        .statusbar {
            background: #fff; border-top: 1px solid #e5e7eb;
            padding: 8px 20px; display: flex; align-items: center;
            justify-content: space-between; flex-shrink: 0;
            font-size: 12px; color: #6b7280;
        }

        /* ---- Statische Seiten (Fehler/Geschlossen) ---- */
        .static-page { flex: 1; display: flex; flex-direction: column;
                        align-items: center; justify-content: center;
                        text-align: center; padding: 40px; }
        .static-page i { font-size: 4rem; display: block; margin-bottom: 16px; }

        /* ---- Embed-Modus ---- */
        body.embed-mode { background: #fff; }
        body.embed-mode .topbar,
        body.embed-mode .statusbar { display: none !important; }
        body.embed-mode .presetbar { padding: 6px 10px; }
        body.embed-mode .searchbar { padding: 6px 10px; }
        /* hidecloud: Wolke und Zwischenstände während der Abstimmung ausblenden */
        body.hidecloud-mode .cloud-area,
        body.hidecloud-mode #presetRow .sym-votes { display: none !important; }

        /* ---- Eigene Auswahl (Such-Stimmen, wenn die Wolke nicht sichtbar ist) ---- */
        .my-choices { background: #fff; border-bottom: 1px solid #e5e7eb; padding: 8px 20px;
                      display: flex; align-items: center; gap: 10px; flex-wrap: wrap; flex-shrink: 0; }
        .my-choices-label { font-size: 12px; font-weight: 700; color: #374151; }
        .my-choices-list  { display: flex; gap: 8px; flex-wrap: wrap; }
        .my-choice { display: inline-flex; align-items: center; gap: 6px; border: 2px solid #4f46e5;
                     background: #ede9fe; color: #4f46e5; border-radius: 20px; padding: 3px 10px 3px 4px;
                     font-size: 13px; font-weight: 600; cursor: pointer; }
        .my-choice img { width: 26px; height: 26px; object-fit: contain; }
        .my-choice i   { font-size: 11px; opacity: .7; }
    </style>
</head>
<body<?= $embed ? ' class="embed-mode' . ($hidecloud ? ' hidecloud-mode' : '') . '"' : '' ?>>

<?php if (!$code || !$session): ?>
<!-- Kein/Ungültiger Code -->
<div class="static-page">
    <i class="bi bi-<?= $code ? 'emoji-frown' : 'chat-square-text-fill text-indigo' ?>"></i>
    <?php if ($code): ?>
        <h3 class="fw-bold">Code nicht gefunden</h3>
        <p class="text-muted">Der Code «<?= e($code) ?>» ist ungültig.</p>
    <?php else: ?>
        <h3 class="fw-bold"><?= e($appTitle) ?></h3>
        <p class="text-muted">Bitte Code eingeben:</p>
    <?php endif; ?>
    <form action="/join.php" method="GET" class="d-flex gap-2 mt-2">
        <input type="text" name="code" class="form-control form-control-lg font-monospace text-center"
               placeholder="XXXXXX" maxlength="8" style="width:180px;letter-spacing:4px;" autofocus>
        <button type="submit" class="btn btn-primary btn-lg">Öffnen</button>
    </form>
    <a href="/" class="text-muted small mt-3">← Zurück</a>
    <?php if ($impressumLink): ?>
    <div style="margin-top:24px;"><?= $impressumLink ?></div>
    <?php endif; ?>
</div>

<?php elseif ($isClosed): ?>
<!-- Geschlossene Sitzung – Ergebnis zeigen -->
<div class="topbar">
    <div>
        <div class="topbar-title"><?= e($session['title']) ?></div>
        <div class="topbar-meta">Sitzung beendet</div>
    </div>
    <div class="code-badge"><?= e($session['session_code']) ?></div>
</div>
<div class="static-page">
    <i class="bi bi-trophy-fill text-warning"></i>
    <h4 class="fw-bold">Sitzung beendet – Ergebnis</h4>
    <div id="finalCloud" class="d-flex flex-wrap gap-3 justify-content-center mt-3" style="max-width:700px;"></div>
    <div class="d-flex gap-3 mt-4 align-items-center flex-wrap justify-content-center">
        <button id="exportPngClosed" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-download me-1"></i>PNG exportieren
        </button>
        <a href="https://symbole.urff.app" target="_blank" rel="noopener"
           style="font-size:11px;color:#9ca3af;text-decoration:none;"
           title="Symbole von BildWort – Lizenzinfo">
            Symbole: © <span style="text-decoration:underline;">BildWort</span>
        </a>
        <?= $impressumLink ?>
    </div>
</div>

<!-- ARASAAC-Modal (geschlossene Sitzung) -->
<div id="arasaacModalClosed" style="
        display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:1001;
        align-items:center;justify-content:center;"
     onclick="this.style.display='none'">
    <div style="background:#fff;border-radius:16px;padding:28px;max-width:560px;width:92%;
                max-height:85vh;overflow-y:auto;"
         onclick="event.stopPropagation()">
        <h5 style="font-weight:700;margin-bottom:4px;">
            <i class="bi bi-info-circle-fill text-primary me-2"></i>BildWort-Symbole
        </h5>
        <p style="font-size:13px;color:#6b7280;margin-bottom:16px;">
            Die Piktogramme stammen von
            <a href="https://symbole.urff.app" target="_blank" rel="noopener">BildWort (symbole.urff.app)</a>
            und stehen unter der Lizenz
            <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>.
        </p>
        <div id="arasaacClosedList" style="display:flex;flex-wrap:wrap;gap:12px;"></div>
        <button onclick="document.getElementById('arasaacModalClosed').style.display='none'"
                style="margin-top:20px;background:#f3f4f6;border:none;border-radius:8px;
                       padding:8px 20px;cursor:pointer;">Schließen</button>
    </div>
</div>

<script src="/assets/vendor/html2canvas.min.js"></script>
<script>
const PLACEHOLDER_IMG = <?= json_encode(WordCloudManager::PLACEHOLDER_IMG) ?>;
let closedItems = [];
fetch('/api/data.php?code=<?= urlencode($session['session_code']) ?>')
    .then(r => r.ok ? r.json() : null)
    .then(data => {
        const c = document.getElementById('finalCloud');
        if (!data || !Array.isArray(data.items)) { c.innerHTML = '<p class="text-muted">Ergebnis konnte nicht geladen werden.</p>'; return; }
        if (data.results_visible === false) { c.innerHTML = '<p class="text-muted">Die Ergebnisse wurden noch nicht freigegeben.</p>'; return; }
        closedItems = data.items;
        if (!closedItems.length) { c.innerHTML = '<p class="text-muted">Keine Stimmen vorhanden.</p>'; return; }
        const mx = Math.max(...closedItems.map(i => +i.vote_count), 1);
        closedItems.forEach(item => {
            const sz     = calcSize(item.vote_count, mx);
            const imgSrc = esc(item.image_url || PLACEHOLDER_IMG);
            const d = document.createElement('div');
            d.style.cssText = 'display:flex;flex-direction:column;align-items:center;padding:8px;';
            d.innerHTML = `<img src="${imgSrc}"
                style="width:${sz.img}px;height:${sz.img}px;object-fit:contain;" alt="">
                <span style="font-size:${sz.font}px;color:#374151;margin-top:4px;">${esc(item.label)}</span>
                <span style="font-size:10px;color:#9ca3af;">${item.vote_count} ×</span>`;
            c.appendChild(d);
        });
    });

document.getElementById('exportPngClosed').addEventListener('click', function() {
    const area = document.getElementById('finalCloud');
    html2canvas(area, { backgroundColor: '#ffffff', useCORS: true }).then(canvas => {
        const a = document.createElement('a');
        a.href = canvas.toDataURL('image/png');
        a.download = 'ergebnis.png';
        a.click();
    });
});

document.querySelector('[onclick*="arasaacModalClosed"]').addEventListener('click', function() {
    const list = document.getElementById('arasaacClosedList');
    list.innerHTML = '';
    const seen = new Set();
    closedItems.forEach(item => {
        const aid = +item.arasaac_id;
        if (aid <= 0 || seen.has(aid)) return;
        seen.add(aid);
        const d = document.createElement('div');
        d.style.cssText = 'display:flex;flex-direction:column;align-items:center;width:72px;text-align:center;';
        d.innerHTML = `<img src="${esc(item.image_url || PLACEHOLDER_IMG)}"
            style="width:52px;height:52px;object-fit:contain;" loading="lazy" alt="">
            <span style="font-size:10px;color:#374151;margin-top:4px;word-break:break-word;">${esc(item.label)}</span>`;
        list.appendChild(d);
    });
    if (!seen.size) list.innerHTML = '<p style="color:#9ca3af;font-size:13px;">Keine Symbole.</p>';
});

function calcSize(v,mx){ const r=mx>0?v/mx:0; return {img:Math.round(60+r*80),font:Math.round(11+r*7)}; }
function esc(s){ return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
</script>

<?php else: /* === AKTIVE SITZUNG === */ ?>

<!-- Top-Bar -->
<div class="topbar">
    <div>
        <div class="topbar-title"><?= e($session['title']) ?></div>
        <div class="topbar-meta">
            <?php
            echo match($mode) {
                'symbols' => 'Vorgegebene Symbole',
                'search'  => 'Freie Symbolsuche',
                default   => 'Symbole + Suche',
            };
            ?>
        </div>
    </div>
    <div class="topbar-right">
        <div class="live-pill">
            <span class="live-dot"></span>
            <span id="liveCount">Live</span>
        </div>
        <div class="code-badge"><?= e($session['session_code']) ?></div>
        <button onclick="document.getElementById('qrOverlay').style.display='flex'"
                style="background:rgba(255,255,255,.15);border:none;border-radius:8px;
                       color:#fff;padding:5px 10px;cursor:pointer;font-size:13px;"
                title="QR-Code & Link anzeigen">
            <i class="bi bi-qr-code"></i>
        </button>
    </div>
</div>

<!-- QR-/Link-Overlay -->
<div id="qrOverlay" style="
        display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:1000;
        align-items:center;justify-content:center;flex-direction:column;gap:16px;"
     onclick="this.style.display='none'">
    <div style="background:#fff;border-radius:16px;padding:28px 32px;text-align:center;max-width:340px;width:90%;"
         onclick="event.stopPropagation()">
        <div style="font-size:13px;color:#6b7280;margin-bottom:4px;">Teilnehmer-Link</div>
        <div style="font-size:15px;font-weight:600;word-break:break-all;color:#4f46e5;margin-bottom:16px;"
             id="qrUrlText"></div>
        <img id="qrImgLive" src="" alt="QR-Code" style="width:220px;height:220px;display:block;margin:0 auto 16px;">
        <div style="font-size:11px;color:#9ca3af;">Zum Schließen irgendwo klicken</div>
    </div>
</div>
<script src="/assets/vendor/qrcode.js"></script>
<script>
(function(){
    const joinUrl = <?= json_encode(appBaseUrl() . '/join.php?code=' . $session['session_code']) ?>;
    document.getElementById('qrUrlText').textContent = joinUrl;
    const qr = qrcode(0, 'M');
    qr.addData(joinUrl);
    qr.make();
    document.getElementById('qrImgLive').src = qr.createDataURL(6, 0);
})();
</script>

<?php if ($mode === 'search' || $mode === 'both'): ?>
<!-- Suchleiste -->
<div class="searchbar">
    <div class="d-flex gap-2">
        <div class="input-group">
            <span class="input-group-text bg-white border-end-0">
                <i class="bi bi-search text-indigo"></i>
            </span>
            <input type="text" id="searchInput" class="form-control border-start-0 ps-0"
                   placeholder="Symbol suchen und zur Wolke hinzufügen …"
                   autocomplete="off" style="font-size:.95rem;">
        </div>
    </div>
    <div id="searchSpinner" class="py-1 d-none">
        <div class="spinner-border spinner-border-sm text-indigo"></div>
    </div>
    <div id="searchDrop" class="search-drop"></div>
</div>
<?php endif; ?>

<?php if (($mode === 'symbols' || $mode === 'both') && !empty($session['predefined_symbols'])): ?>
<!-- Preset-Symbole -->
<div class="presetbar">
    <div class="presetbar-label">
        <i class="bi bi-images me-1"></i>Symbole – anklicken zum Abstimmen
    </div>
    <div class="preset-row" id="presetRow">
        <?php foreach ($session['predefined_symbols'] as $sym): ?>
        <?php
            $aid    = (int)$sym['arasaac_id'];
            $imgUrl = WordCloudManager::displayImageUrl($aid, $sym['image_url'] ?? null)
                ?: WordCloudManager::PLACEHOLDER_IMG;
        ?>
        <div class="sym-card" id="p<?= $aid ?>"
             data-aid="<?= $aid ?>" data-label="<?= e($sym['label']) ?>">
            <img src="<?= e($imgUrl) ?>"
                 width="72" height="72" alt="<?= e($sym['label']) ?>" loading="lazy">
            <span class="sym-lbl" style="font-size:12px;"><?= e($sym['label']) ?></span>
            <span class="sym-votes" id="pv<?= $aid ?>"></span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Eigene Auswahl (Such-Stimmen) – sichtbar, wenn Wolke/Ergebnisse ausgeblendet sind -->
<div class="my-choices d-none" id="myChoices">
    <span class="my-choices-label"><i class="bi bi-check2-circle me-1"></i>Deine Auswahl:</span>
    <div class="my-choices-list" id="myChoicesList"></div>
</div>

<?php if (!empty($session['max_symbols'])): ?>
<!-- Limit-Anzeige -->
<div class="vote-limit-bar" id="voteLimitBar">
    <span class="vote-limit-label">
        <i class="bi bi-check2-square me-1"></i>Deine Auswahl
    </span>
    <?php if ((int)$session['max_symbols'] <= 10): ?>
    <div class="vote-limit-dots" id="voteDots">
        <?php for ($i = 0; $i < (int)$session['max_symbols']; $i++): ?>
        <div class="vote-dot-slot" id="dot<?= $i ?>"></div>
        <?php endfor; ?>
    </div>
    <?php else: ?>
    <div class="vote-limit-track"><div class="vote-limit-fill" id="voteLimitFill" style="width:0%"></div></div>
    <?php endif; ?>
    <span class="vote-limit-counter" id="voteLimitCounter">0&nbsp;/&nbsp;<?= (int)$session['max_symbols'] ?></span>
    <span class="vote-limit-msg" id="voteLimitMsg"><?= (int)$session['max_symbols'] ?> Auswahl<?= (int)$session['max_symbols'] !== 1 ? 'en' : '' ?> möglich</span>
</div>
<?php endif; ?>

<!-- Wortwolke -->
<div class="cloud-area" id="cloudArea">
    <div class="cloud-empty" id="cloudEmpty">
        <i class="bi bi-cursor-fill"></i>
        <p>
            <?= match($mode) {
                'symbols' => 'Klicke auf ein Symbol oben, um abzustimmen.',
                'search'  => 'Suche nach einem Symbol und klicke darauf.',
                default   => 'Klicke auf ein Symbol oder suche nach einem neuen.',
            } ?>
        </p>
    </div>
    <div id="cloudCanvas"></div>
</div>

<!-- Statuszeile -->
<div class="statusbar">
    <span id="myVotesInfo">Noch keine Stimme abgegeben.</span>
    <div class="d-flex align-items-center gap-3 flex-wrap">
        <span id="lastUpdate" class="text-muted"></span>
        <div class="btn-group">
            <button id="zoomOutBtn" class="btn btn-xs btn-outline-secondary py-0 px-2"
                    style="font-size:11px;" title="Verkleinern">
                <i class="bi bi-zoom-out"></i>
            </button>
            <button id="zoomFitBtn" class="btn btn-xs btn-outline-secondary py-0 px-2"
                    style="font-size:11px;" title="Einpassen">
                <i class="bi bi-fullscreen"></i>
            </button>
            <button id="zoomInBtn" class="btn btn-xs btn-outline-secondary py-0 px-2"
                    style="font-size:11px;" title="Vergrößern">
                <i class="bi bi-zoom-in"></i>
            </button>
        </div>
        <button id="exportPngBtn" class="btn btn-xs btn-outline-secondary py-0 px-2"
                style="font-size:11px;" title="Wolke als PNG speichern">
            <i class="bi bi-download me-1"></i>PNG
        </button>
        <button id="ttsBtn" class="btn btn-xs btn-outline-secondary py-0 px-2"
                style="font-size:11px;display:none;" title="Ergebnis vorlesen (Text-to-Speech)">
            <i class="bi bi-volume-up me-1"></i>Vorlesen
        </button>
        <a href="https://symbole.urff.app" target="_blank" rel="noopener"
           style="font-size:11px;color:#9ca3af;text-decoration:none;"
           title="Symbole von BildWort – Lizenzinfo">
            Symbole: © <span style="text-decoration:underline;">BildWort</span>
        </a>
        <?= $impressumLink ?>
    </div>
</div>

<!-- ARASAAC-Lizenz-Modal -->
<div id="arasaacModal" style="
        display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:1001;
        align-items:center;justify-content:center;"
     onclick="this.style.display='none'">
    <div style="background:#fff;border-radius:16px;padding:28px;max-width:560px;width:92%;
                max-height:85vh;overflow-y:auto;"
         onclick="event.stopPropagation()">
        <h5 style="font-weight:700;margin-bottom:4px;">
            <i class="bi bi-info-circle-fill text-primary me-2"></i>BildWort-Symbole
        </h5>
        <p style="font-size:13px;color:#6b7280;margin-bottom:16px;">
            Die Piktogramme stammen von
            <a href="https://symbole.urff.app" target="_blank" rel="noopener">BildWort (symbole.urff.app)</a>
            und stehen unter der Lizenz
            <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>.
        </p>
        <div id="arasaacSymbolList" style="display:flex;flex-wrap:wrap;gap:12px;"></div>
        <button onclick="document.getElementById('arasaacModal').style.display='none'"
                style="margin-top:20px;background:#f3f4f6;border:none;border-radius:8px;
                       padding:8px 20px;cursor:pointer;font-size:14px;">
            Schließen
        </button>
    </div>
</div>

<!-- Konfiguration & Runtime-JS -->
<script src="/assets/vendor/html2canvas.min.js"></script>
<script src="/assets/js/cloud.js"></script>
<script>
(function() {
    'use strict';

    const SESSION_ID      = <?= (int)$session['id'] ?>;
    const SESSION_CODE    = <?= json_encode($session['session_code']) ?>;
    const MODE            = <?= json_encode($mode) ?>;
    const PLACEHOLDER_IMG = <?= json_encode(WordCloudManager::PLACEHOLDER_IMG) ?>;
    const PRESETS         = <?= $presetsJson ?>;
    const POLL_MS         = <?= defined('POLL_MS') ? (int)POLL_MS : 3000 ?>;
    const DISPLAY_MODE    = <?= json_encode($displayMode) ?>;
    const MAX_VOTES       = <?= (int)($session['max_symbols'] ?? 0) ?>;
    const HIDECLOUD       = <?= $hidecloud ? 'true' : 'false' ?>;
    const esc             = WortwolkeCloud.esc;
    const presetIds       = new Set(PRESETS.map(p => p.id));

    const imageUrlMap = {};
    PRESETS.forEach(p => { if (p.image_url) imageUrlMap[p.id] = p.image_url; });
    function getImageUrl(aid, url) {
        return esc(url || imageUrlMap[aid] || PLACEHOLDER_IMG);
    }

    /* ---- Teilnehmer-Token ---- */
    let token = localStorage.getItem('wc_token_' + SESSION_ID);
    if (!token) {
        token = 'xxxxxxxxxxxx4xxxyxxxxxxxxxxxxxxx'.replace(/[xy]/g, c => {
            const r = crypto.getRandomValues(new Uint8Array(1))[0] & 0xf;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
        localStorage.setItem('wc_token_' + SESSION_ID, token);
    }

    /* ---- Zustand ---- */
    let myVotes        = new Set();
    let myItems        = [];       // eigene Stimmen mit Beschriftung/Bild (vom Server)
    let lastCloudItems = [];
    let resultsVisible = true;
    let searchTimer    = null;
    let pollTimer      = null;
    let stopped        = false;

    const cloud = WortwolkeCloud.create({
        area:        document.getElementById('cloudArea'),
        canvas:      document.getElementById('cloudCanvas'),
        empty:       document.getElementById('cloudEmpty'),
        displayMode: DISPLAY_MODE,
        placeholder: PLACEHOLDER_IMG,
        tts:         true,
        onToggle:    toggleVote,
        isVoted:     aid => myVotes.has(aid),
    });

    /* ---- Suche ---- */
    const searchInput = document.getElementById('searchInput');
    const searchDrop  = document.getElementById('searchDrop');
    const searchSpin  = document.getElementById('searchSpinner');

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(searchTimer);
            const q = this.value.trim();
            searchDrop.innerHTML = '';
            if (q.length < 2) return;
            searchTimer = setTimeout(() => doSearch(q), 380);
        });
    }

    function doSearch(q) {
        if (searchSpin) searchSpin.classList.remove('d-none');
        fetch('/api/search.php?q=' + encodeURIComponent(q) + '&lang=de')
            .then(r => r.ok ? r.json() : [])
            .then(data => {
                if (searchSpin) searchSpin.classList.add('d-none');
                searchDrop.innerHTML = '';
                if (!Array.isArray(data) || !data.length) {
                    searchDrop.innerHTML = '<small class="text-muted p-1">Keine Treffer.</small>';
                    return;
                }
                data.forEach(sym => {
                    const d = document.createElement('div');
                    d.className = 'search-item';
                    d.innerHTML = `<img src="${esc(sym.image_url)}" alt="" loading="lazy">
                        <span class="kw">${esc(sym.keywords[0] || '')}</span>`;
                    d.title = sym.keywords.slice(0, 4).join(', ');
                    d.addEventListener('click', () => {
                        imageUrlMap[sym.id] = sym.image_url;
                        toggleVote(sym.id);
                        if (searchInput) searchInput.value = '';
                        searchDrop.innerHTML = '';
                    });
                    searchDrop.appendChild(d);
                });
            })
            .catch(() => {
                if (searchSpin) searchSpin.classList.add('d-none');
                searchDrop.innerHTML = '<small class="text-danger p-1">Suche fehlgeschlagen.</small>';
            });
    }

    /* ---- Abstimmen ---- */
    function toggleVote(arasaacId) {
        if (stopped) return;
        if (MAX_VOTES > 0 && !myVotes.has(arasaacId) && myVotes.size >= MAX_VOTES) {
            return; // Limit erreicht – Server würde es ebenfalls ablehnen
        }
        fetch('/api/vote.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ code: SESSION_CODE, token, arasaac_id: arasaacId }),
        })
        .then(r => r.json())
        .then(res => {
            if (!res.success) { if (res.error) alert(res.error); return; }
            res.voted ? myVotes.add(arasaacId) : myVotes.delete(arasaacId);
            updateVoteUI();
            pollCloud();
        })
        .catch(() => alert('Verbindungsfehler beim Abstimmen.'));
    }

    /* ---- Hinweise im Ergebnisbereich ---- */
    function showNotice(id, icon, title, text) {
        let el = document.getElementById(id);
        if (!el) {
            el = document.createElement('div');
            el.id = id;
            el.className = 'cloud-empty';
            el.innerHTML = `<i class="bi ${icon}" style="font-size:3.5rem;color:#a5b4fc;display:block;margin-bottom:10px;"></i>`
                + `<div style="font-size:.95rem;font-weight:600;color:#374151;">${esc(title)}</div>`
                + `<div style="font-size:.8rem;color:#9ca3af;margin-top:4px;">${esc(text)}</div>`;
            document.getElementById('cloudArea')?.appendChild(el);
        }
        el.style.display = '';
        document.getElementById('cloudEmpty')?.classList.add('d-none');
    }
    function hideNotice(id) {
        const el = document.getElementById(id);
        if (el) el.style.display = 'none';
    }

    /* ---- Ergebnisse verborgen: keine Zwischenstände mehr zeigen ---- */
    function showResultsHidden() {
        lastCloudItems = [];
        cloud.clear();
        updatePresetCounts([]);
        showNotice('resultsHiddenMsg', 'bi-eye-slash-fill', 'Ergebnisse noch nicht sichtbar',
                   'Die Ergebnisse werden vom Organisator freigegeben.');
    }

    /* ---- Polling ---- */
    function pollCloud() {
        if (stopped) return;
        fetch('/api/data.php?code=' + encodeURIComponent(SESSION_CODE), { headers: { 'X-WC-Token': token } })
            .then(r => {
                if (r.status === 404) { stopPolling(); return null; }
                return r.ok ? r.json() : null;
            })
            .then(data => {
                if (!data || !Array.isArray(data.items)) return;   // Störung: letzten Stand behalten
                if (data.status === 'closed') { location.reload(); return; }
                myVotes = new Set((data.my_votes || []).map(Number));
                myItems = data.my_items || [];
                resultsVisible = data.results_visible !== false;
                if (!resultsVisible) {
                    showResultsHidden();
                } else {
                    hideNotice('resultsHiddenMsg');
                    lastCloudItems = data.items;
                    updatePresetCounts(lastCloudItems);
                    cloud.render(lastCloudItems);
                }
                renderMyChoices();
                updateVoteUI();
                updateLive(data.participants || 0);
                const el = document.getElementById('lastUpdate');
                if (el) el.textContent = 'Zuletzt: ' + new Date().toLocaleTimeString('de');
            })
            .catch(() => {});
    }

    /** Sitzung gelöscht: Polling beenden und Hinweis zeigen */
    function stopPolling() {
        stopped = true;
        clearInterval(pollTimer);
        lastCloudItems = [];
        cloud.clear();
        updatePresetCounts([]);
        hideNotice('resultsHiddenMsg');
        showNotice('sessionGoneMsg', 'bi-x-circle-fill', 'Sitzung nicht mehr verfügbar',
                   'Diese Abstimmung wurde beendet oder gelöscht.');
        document.querySelectorAll('#presetRow .sym-card').forEach(c => c.classList.add('vote-disabled'));
        const info = document.getElementById('myVotesInfo');
        if (info) info.textContent = 'Sitzung nicht mehr verfügbar.';
        const el = document.getElementById('lastUpdate');
        if (el) el.textContent = '';
        const live = document.getElementById('liveCount');
        if (live) live.textContent = 'Beendet';
    }

    /* ---- Stimmenzahlen auf den vorgegebenen Symbolen ---- */
    function updatePresetCounts(items) {
        if (MODE !== 'symbols' && MODE !== 'both') return;
        // „Nur Abgabe“ (hidecloud): keine Zwischenstände, auch nicht versteckt im HTML
        const counts = new Map(HIDECLOUD ? [] : items.map(i => [+i.arasaac_id, +i.vote_count]));
        PRESETS.forEach(p => {
            const v = document.getElementById('pv' + p.id);
            if (v) v.textContent = counts.get(p.id) > 0 ? counts.get(p.id) + ' ×' : '';
        });
    }

    /* ---- Eigene Such-Stimmen anzeigen, wenn die Wolke nicht sichtbar ist ---- */
    function renderMyChoices() {
        const bar  = document.getElementById('myChoices');
        const list = document.getElementById('myChoicesList');
        if (!bar || !list) return;
        const own  = myItems.filter(i => !presetIds.has(+i.arasaac_id));
        const show = own.length > 0 && (HIDECLOUD || !resultsVisible);
        bar.classList.toggle('d-none', !show);
        list.innerHTML = '';
        if (!show) return;
        own.forEach(i => {
            const chip = document.createElement('button');
            chip.type = 'button';
            chip.className = 'my-choice';
            chip.title = 'Stimme zurückziehen';
            chip.innerHTML = `<img src="${getImageUrl(+i.arasaac_id, i.image_url)}" alt="">`
                + `<span>${esc(i.label)}</span><i class="bi bi-x-lg"></i>`;
            chip.addEventListener('click', () => toggleVote(+i.arasaac_id));
            list.appendChild(chip);
        });
    }

    function updateVoteLimit() {
        if (!MAX_VOTES) return;
        const used    = myVotes.size;
        const atLimit = used >= MAX_VOTES;
        const bar     = document.getElementById('voteLimitBar');
        if (bar) bar.classList.toggle('at-limit', atLimit);

        for (let i = 0; i < MAX_VOTES; i++) {
            const d = document.getElementById('dot' + i);
            if (d) d.classList.toggle('filled', i < used);
        }
        const fill = document.getElementById('voteLimitFill');
        if (fill) fill.style.width = Math.round(used / MAX_VOTES * 100) + '%';

        const counter = document.getElementById('voteLimitCounter');
        if (counter) counter.innerHTML = used + '&nbsp;/&nbsp;' + MAX_VOTES;

        const msg = document.getElementById('voteLimitMsg');
        if (msg) {
            const rem = MAX_VOTES - used;
            msg.textContent = atLimit
                ? 'Limit erreicht'
                : rem + ' Auswahl' + (rem !== 1 ? 'en' : '') + ' verbleibend';
        }
    }

    function updateVoteUI() {
        if (stopped) return;
        const atLimit    = MAX_VOTES > 0 && myVotes.size >= MAX_VOTES;
        const isDisabled = aid => atLimit && !myVotes.has(aid);
        updateVoteLimit();

        PRESETS.forEach(p => {
            const card = document.getElementById('p' + p.id);
            if (!card) return;
            card.classList.toggle('voted',         myVotes.has(p.id));
            card.classList.toggle('vote-disabled', isDisabled(p.id));
        });
        cloud.refreshVoted(isDisabled);

        const n  = myVotes.size;
        const el = document.getElementById('myVotesInfo');
        if (el) {
            el.textContent = n === 0 ? 'Noch keine Stimme – klicke auf ein Symbol.'
                           : n === 1 ? '1 Symbol gewählt · Nochmals klicken = zurückziehen.'
                                     : n + ' Symbole gewählt · Nochmals klicken = zurückziehen.';
        }
    }

    function updateLive(n) {
        const el = document.getElementById('liveCount');
        if (el) el.textContent = n + ' Teilnehmer live';
    }

    /* ---- Preset-Karten: Klick und Vorlesen ---- */
    document.querySelectorAll('#presetRow .sym-card').forEach(card => {
        const ttsBtn = WortwolkeCloud.ttsButton(() => card.dataset.label);
        if (ttsBtn) card.appendChild(ttsBtn);
        card.addEventListener('click', () => toggleVote(+card.dataset.aid));
    });

    /* ---- BildWort-Symbolliste im Modal ---- */
    document.querySelector('[onclick*="arasaacModal"]')?.addEventListener('click', function() {
        const list = document.getElementById('arasaacSymbolList');
        if (!list) return;
        list.innerHTML = '';
        const seen = new Set();
        const add = (id, label, url) => {
            if (id <= 0 || seen.has(id)) return;
            seen.add(id);
            const d = document.createElement('div');
            d.style.cssText = 'display:flex;flex-direction:column;align-items:center;width:72px;text-align:center;';
            d.innerHTML = `<img src="${getImageUrl(id, url)}"
                style="width:52px;height:52px;object-fit:contain;" loading="lazy" alt="">
                <span style="font-size:10px;color:#374151;margin-top:4px;word-break:break-word;">${esc(label)}</span>`;
            list.appendChild(d);
        };
        PRESETS.forEach(p => add(p.id, p.label, p.image_url));
        lastCloudItems.forEach(i => add(+i.arasaac_id, i.label, i.image_url));
        if (!seen.size) list.innerHTML = '<p style="color:#9ca3af;font-size:13px;">Keine Symbole in dieser Sitzung.</p>';
    });

    /* ---- PNG-Export ---- */
    document.getElementById('exportPngBtn')?.addEventListener('click', function() {
        const area = document.getElementById('cloudArea');
        if (!area) return;
        if (typeof html2canvas === 'undefined') {
            alert('html2canvas nicht geladen.');
            return;
        }
        html2canvas(area, { backgroundColor: '#f0f2f8', useCORS: true }).then(canvas => {
            const a = document.createElement('a');
            a.href     = canvas.toDataURL('image/png');
            a.download = 'wortwolke.png';
            a.click();
        });
    });

    /* ---- Zoom-Steuerung ---- */
    document.getElementById('zoomInBtn')?.addEventListener('click',  () => cloud.zoomIn());
    document.getElementById('zoomOutBtn')?.addEventListener('click', () => cloud.zoomOut());
    document.getElementById('zoomFitBtn')?.addEventListener('click', () => cloud.zoomReset());

    /* ---- Vorlesefunktion (gesamtes Ergebnis) ---- */
    (function() {
        const btn = document.getElementById('ttsBtn');
        if (!btn || !('speechSynthesis' in window)) return;
        btn.style.display = '';
        let speaking = false;

        function stopTts() {
            window.speechSynthesis.cancel();
            speaking = false;
            btn.innerHTML = '<i class="bi bi-volume-up me-1"></i>Vorlesen';
            btn.classList.replace('btn-warning', 'btn-outline-secondary');
        }

        btn.addEventListener('click', function() {
            if (speaking) { stopTts(); return; }
            if (!lastCloudItems.length) return;

            const sorted = [...lastCloudItems].sort((a, b) => b.vote_count - a.vote_count);
            let text = DISPLAY_MODE === 'umfrage' ? 'Umfrageergebnis. ' : 'Wortwolken-Ergebnis. ';
            sorted.forEach((item, i) => {
                const v = +item.vote_count;
                const s = v !== 1 ? 'Stimmen' : 'Stimme';
                text += DISPLAY_MODE === 'umfrage'
                    ? `Platz ${i + 1}: ${item.label}, ${v} ${s}. `
                    : `${item.label}, ${v} ${s}. `;
            });

            const utt   = new SpeechSynthesisUtterance(text);
            utt.lang    = 'de-DE';
            utt.rate    = 0.9;
            utt.onend   = stopTts;
            utt.onerror = stopTts;
            window.speechSynthesis.cancel();
            window.speechSynthesis.speak(utt);
            speaking = true;
            btn.innerHTML = '<i class="bi bi-stop-circle me-1"></i>Stop';
            btn.classList.replace('btn-outline-secondary', 'btn-warning');
        });
    })();

    /* ---- Start ---- */
    pollCloud();
    pollTimer = setInterval(pollCloud, POLL_MS);
})();
</script>

<?php endif; ?>

<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
</body>
</html>
