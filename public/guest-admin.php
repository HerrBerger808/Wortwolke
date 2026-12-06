<?php
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/includes/bootstrap.php';

$token    = $_GET['token'] ?? post('token', '');
$token    = is_string($token) ? trim($token) : '';
$mgr      = new WordCloudManager();
$appTitle = appTitle();

if (!$token) {
    header('Location: /guest.php');
    exit;
}

$session = $mgr->getSessionByGuestToken($token);

if (!$session) {
    $err = 'Sitzung nicht gefunden oder abgelaufen.';
}

// Aktionen
$flash = '';
if ($session && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = post('csrf_token', '');
    if (!$csrf || !hash_equals($_SESSION['guest_csrf_admin_' . substr($token, 0, 8)] ?? '', $csrf)) {
        $flash = '<div class="alert alert-danger">Sicherheitsfehler.</div>';
    } else {
        $action = post('action', '');
        if ($action === 'edit_settings') {
            $rv = post('results_visibility', 'immediate');
            if (!in_array($rv, ['immediate','manual','scheduled'])) $rv = 'immediate';
            $rva = null;
            if ($rv === 'scheduled' && !empty($_POST['results_visible_at'])) {
                $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('results_visible_at'));
                if ($dt) $rva = $dt->format('Y-m-d H:i:s');
            }
            $ca = null;
            if (!empty($_POST['closes_at_enabled']) && !empty($_POST['closes_at'])) {
                $dt = \DateTime::createFromFormat('Y-m-d\TH:i', post('closes_at'));
                if ($dt) $ca = $dt->format('Y-m-d H:i:s');
            }
            if ($rv === 'scheduled' && !$rva) {
                $flash = '<div class="alert alert-danger">Bitte für „Ergebnisse ab Datum“ einen Zeitpunkt angeben.</div>';
            } else {
                $mgr->updateGuestSessionSettings((int)$session['id'], $rv, $rva, $ca);
                $flash = '<div class="alert alert-success">Einstellungen gespeichert.</div>';
            }
            $session = $mgr->getSessionByGuestToken($token);
        } else {
            match ($action) {
                'close'  => $mgr->closeSession((int)$session['id']),
                'reopen' => WordCloudManager::isGuestExpired($session) ? null : $mgr->reopenSession((int)$session['id']),
                'reset'  => $mgr->resetVotes((int)$session['id']),
                default  => null,
            };
            if ($action) {
                header('Location: /guest-admin.php?token=' . urlencode($token));
                exit;
            }
        }
    }
    $session = $mgr->getSessionByGuestToken($token);
}

// CSRF
$csrfKey = 'guest_csrf_admin_' . substr($token, 0, 8);
if (empty($_SESSION[$csrfKey])) {
    $_SESSION[$csrfKey] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION[$csrfKey];

$baseUrl = appBaseUrl();

$cloudData    = $session ? $mgr->getCloudData((int)$session['id'], $session['predefined_symbols']) : [];
$participants = $session ? $mgr->activeParticipants((int)$session['id']) : 0;
$totalVotes   = array_sum(array_column($cloudData, 'vote_count'));
$isActive     = $session && WordCloudManager::isSessionOpen($session);

// Ablauf-Infos
$expiresTs  = $session && $session['expires_at'] ? strtotime($session['expires_at']) : null;
$expiredNow = $expiresTs && $expiresTs < time();
$remaining  = $expiresTs ? max(0, (int)ceil(($expiresTs - time()) / 3600)) : null;
?><!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gast-Admin – <?= e($appTitle) ?></title>
    <link rel="stylesheet" href="/assets/vendor/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/css/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .session-header {
            background: linear-gradient(135deg,#4f46e5,#7c3aed);
            color:#fff; border-radius:16px; padding:28px 28px 24px;
        }
        .session-header .code-pill {
            background:rgba(255,255,255,.18); border-radius:30px;
            padding:4px 16px; font-family:monospace; font-size:1.3rem;
            font-weight:800; letter-spacing:5px;
        }
        .stat-tile { text-align:center; padding:16px 8px; }
        .stat-tile .stat-num { font-size:1.8rem; font-weight:800; color:#4f46e5; line-height:1; }
        .stat-tile .stat-lbl { font-size:.72rem; text-transform:uppercase; letter-spacing:.7px; color:#9ca3af; margin-top:4px; }
        .link-card { border-radius:12px; overflow:hidden; }
        .link-card .link-header { padding:10px 16px; font-size:.8rem; font-weight:700; text-transform:uppercase; letter-spacing:.7px; }
        .link-card .link-url { padding:8px 16px; font-family:monospace; font-size:.78rem; color:#374151; word-break:break-all; background:#f9fafb; }
        .link-card .link-footer { padding:8px 16px; background:#fff; }
        .result-row { display:flex; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid #f3f4f6; }
        .result-row:last-child { border-bottom:none; }
        .result-bar-wrap { flex:1; background:#e5e7eb; border-radius:4px; height:10px; }
        .result-bar { background:linear-gradient(90deg,#4f46e5,#7c3aed); border-radius:4px; height:10px; min-width:4px; transition:width .5s ease; }
        .result-votes { font-size:1.1rem; font-weight:700; color:#374151; min-width:36px; text-align:right; }
        .action-btn { border-radius:10px; padding:10px 20px; font-weight:600; }
    </style>
</head>
<body class="bg-light">

<nav class="navbar navbar-dark" style="background:linear-gradient(135deg,#4f46e5,#7c3aed);">
    <div class="container-fluid px-4">
        <span class="navbar-brand fw-bold fs-6">
            <i class="bi bi-shield-lock-fill me-2"></i><?= e($appTitle) ?> · Gast-Admin
        </span>
        <a href="/" class="btn btn-sm btn-outline-light">
            <i class="bi bi-house me-1"></i>Startseite
        </a>
    </div>
</nav>

<div class="container py-4" style="max-width:800px;">

<?php if (!empty($err)): ?>
    <div class="card border-0 shadow-sm text-center py-5">
        <i class="bi bi-emoji-frown display-1 text-muted opacity-25 d-block mb-3"></i>
        <h4 class="fw-bold text-muted"><?= e($err) ?></h4>
        <a href="/guest.php" class="btn btn-primary mt-3">Neue Sitzung erstellen</a>
    </div>
<?php else: ?>

<?= $flash ?>

<!-- Session-Header -->
<div class="session-header shadow mb-4">
    <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
        <div>
            <h2 class="fw-bold mb-2" style="font-size:1.5rem;"><?= e($session['title']) ?></h2>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="code-pill"><?= e($session['session_code']) ?></span>
                <?php if ($isActive): ?>
                <span class="badge bg-success">● Aktiv</span>
                <?php else: ?>
                <span class="badge bg-secondary">Geschlossen</span>
                <?php endif; ?>
                <span class="badge" style="background:rgba(255,255,255,.2);">Gast</span>
            </div>
        </div>
        <a href="<?= e('/join.php?code=' . $session['session_code']) ?>" target="_blank"
           class="btn btn-light fw-semibold">
            <i class="bi bi-eye me-1"></i>Live-Ansicht
        </a>
    </div>

    <?php if ($expiresTs): ?>
    <div class="mt-3 pt-3 border-top border-white border-opacity-25 d-flex align-items-center gap-2 flex-wrap" style="font-size:.85rem; opacity:.9;">
        <i class="bi bi-clock"></i>
        <?php if ($expiredNow): ?>
            <span>Abgelaufen am <?= date('d.m.Y H:i', $expiresTs) ?></span>
        <?php elseif ($remaining !== null): ?>
            <span>Läuft ab am <?= date('d.m.Y H:i', $expiresTs) ?></span>
            <span class="badge" style="background:rgba(255,255,255,.2);">noch <?= fmtHours($remaining) ?></span>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="row g-4">

    <!-- Linke Spalte: Links + Ergebnisse -->
    <div class="col-12 col-lg-7">

        <!-- Links -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header fw-semibold bg-white py-2">
                <i class="bi bi-link-45deg me-2 text-indigo"></i>Links
            </div>
            <div class="card-body p-3">
                <div class="mb-3">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge bg-success">Teilnehmer</span>
                        <span class="text-muted small">Diesen Link für Teilnehmer freigeben</span>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <code class="flex-grow-1 small text-break bg-light rounded px-2 py-1 d-block" id="pUrl">
                            <?= e($baseUrl . '/join.php?code=' . $session['session_code']) ?>
                        </code>
                        <button class="btn btn-sm btn-outline-success flex-shrink-0" onclick="copyText('pUrl',this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
                <div class="mb-3">
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge bg-warning text-dark">Admin</span>
                        <span class="text-muted small">Nur für dich – sicher aufbewahren!</span>
                    </div>
                    <div class="d-flex gap-2 align-items-center">
                        <code class="flex-grow-1 small text-break bg-light rounded px-2 py-1 d-block" id="aUrl">
                            <?= e($baseUrl . '/guest-admin.php?token=' . $token) ?>
                        </code>
                        <button class="btn btn-sm btn-outline-warning flex-shrink-0" onclick="copyText('aUrl',this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
                <hr class="my-2">
                <div class="mb-2 fw-semibold small d-flex align-items-center gap-1">
                    <i class="bi bi-code-slash text-indigo"></i> Einbetten (iframe)
                </div>

                <!-- Nur Abgabe -->
                <div class="mb-2">
                    <div class="text-muted small mb-1"><i class="bi bi-pencil-square me-1"></i>Nur Abgabe (zeigt Ergebnis wenn abgelaufen)</div>
                    <div class="d-flex gap-2 align-items-center">
                        <code class="flex-grow-1 small text-break bg-light rounded px-2 py-1 d-block" id="gaEmbedAbgabe" style="font-size:10px;">
                            &lt;iframe src="<?= e($baseUrl . '/join.php?code=' . $session['session_code'] . '&embed=1&hidecloud=1') ?>" width="100%" height="500" style="border:none;" allowfullscreen loading="lazy"&gt;&lt;/iframe&gt;
                        </code>
                        <button class="btn btn-sm btn-outline-secondary flex-shrink-0" onclick="copyText('gaEmbedAbgabe',this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>

                <!-- Nur Ergebnis -->
                <div class="mb-2">
                    <div class="text-muted small mb-1"><i class="bi bi-bar-chart-fill me-1"></i>Nur Ergebnis (live Wortwolke)</div>
                    <div class="d-flex gap-2 align-items-center">
                        <code class="flex-grow-1 small text-break bg-light rounded px-2 py-1 d-block" id="gaEmbedErgebnis" style="font-size:10px;">
                            &lt;iframe src="<?= e($baseUrl . '/results.php?code=' . $session['session_code'] . '&embed=1') ?>" width="100%" height="500" style="border:none;" allowfullscreen loading="lazy"&gt;&lt;/iframe&gt;
                        </code>
                        <button class="btn btn-sm btn-outline-secondary flex-shrink-0" onclick="copyText('gaEmbedErgebnis',this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>

                <!-- Abgabe + Ergebnis -->
                <div>
                    <div class="text-muted small mb-1"><i class="bi bi-arrow-right-circle-fill me-1"></i>Abgabe → Ergebnis (Abstimmung + live Wolke)</div>
                    <div class="d-flex gap-2 align-items-center">
                        <code class="flex-grow-1 small text-break bg-light rounded px-2 py-1 d-block" id="gaEmbedKombiniert" style="font-size:10px;">
                            &lt;iframe src="<?= e($baseUrl . '/join.php?code=' . $session['session_code'] . '&embed=1') ?>" width="100%" height="600" style="border:none;" allowfullscreen loading="lazy"&gt;&lt;/iframe&gt;
                        </code>
                        <button class="btn btn-sm btn-outline-secondary flex-shrink-0" onclick="copyText('gaEmbedKombiniert',this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ergebnisse -->
        <?php if (!empty($cloudData)):
            $maxVotes = max(1, ...array_map('intval', array_column($cloudData, 'vote_count')));
            usort($cloudData, fn($a, $b) => $b['vote_count'] - $a['vote_count']);
        ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header fw-semibold bg-white py-2 d-flex justify-content-between align-items-center">
                <span><i class="bi bi-bar-chart-fill me-2 text-indigo"></i>Aktuelle Ergebnisse</span>
                <span class="badge bg-light text-muted border"><?= count($cloudData) ?> Symbole</span>
            </div>
            <div class="card-body px-3 py-2">
                <?php foreach ($cloudData as $i => $row):
                    $aid    = (int)$row['arasaac_id'];
                    $imgUrl = $row['image_url'];
                    $pct    = $maxVotes > 0 ? round($row['vote_count'] / $maxVotes * 100) : 0;
                    $rank   = $i + 1;
                    $medals = ['🥇','🥈','🥉'];
                ?>
                <div class="result-row">
                    <div style="min-width:28px; text-align:center; font-size:.9rem; font-weight:700; color:#9ca3af;">
                        <?= $rank <= 3 ? $medals[$rank-1] : $rank . '.' ?>
                    </div>
                    <img src="<?= e($imgUrl) ?>" style="width:38px;height:38px;object-fit:contain;flex-shrink:0;" alt="">
                    <div style="flex:1;min-width:0;">
                        <div style="font-weight:600;font-size:.88rem;color:#374151;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            <?= e($row['label']) ?>
                        </div>
                        <div class="result-bar-wrap mt-1">
                            <div class="result-bar" style="width:<?= $pct ?>%;"></div>
                        </div>
                    </div>
                    <div class="result-votes"><?= $row['vote_count'] ?></div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-4 text-muted">
                <i class="bi bi-bar-chart display-5 d-block mb-2 opacity-25"></i>
                Noch keine Abstimmungen.
            </div>
        </div>
        <?php endif; ?>

    </div>

    <!-- Rechte Spalte: Stats + Aktionen -->
    <div class="col-12 col-lg-5">

        <!-- Statistik -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header fw-semibold bg-white py-2">
                <i class="bi bi-graph-up me-2 text-indigo"></i>Statistik
            </div>
            <div class="card-body p-0">
                <div class="row g-0 text-center">
                    <div class="col-4 border-end">
                        <div class="stat-tile">
                            <div class="stat-num"><?= $participants ?></div>
                            <div class="stat-lbl">Teilnehmer</div>
                        </div>
                    </div>
                    <div class="col-4 border-end">
                        <div class="stat-tile">
                            <div class="stat-num"><?= $totalVotes ?></div>
                            <div class="stat-lbl">Stimmen</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-tile">
                            <div class="stat-num"><?= count($cloudData) ?></div>
                            <div class="stat-lbl">Symbole</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Aktionen -->
        <div class="card border-0 shadow-sm mb-4">
            <div class="card-header fw-semibold bg-white py-2">
                <i class="bi bi-sliders me-2 text-indigo"></i>Aktionen
            </div>
            <div class="card-body d-flex flex-column gap-2">

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="token"      value="<?= e($token) ?>">
                    <?php if ($isActive): ?>
                    <input type="hidden" name="action" value="close">
                    <button type="submit" class="btn btn-warning action-btn w-100"
                            onclick="return confirm('Abstimmung schließen?')">
                        <i class="bi bi-stop-circle me-2"></i>Abstimmung schließen
                    </button>
                    <?php elseif ($expiredNow): ?>
                    <button type="button" class="btn btn-secondary action-btn w-100" disabled>
                        <i class="bi bi-hourglass-bottom me-2"></i>Sitzung abgelaufen
                    </button>
                    <?php else: ?>
                    <input type="hidden" name="action" value="reopen">
                    <button type="submit" class="btn btn-success action-btn w-100">
                        <i class="bi bi-play-circle me-2"></i>Abstimmung wieder öffnen
                    </button>
                    <?php endif; ?>
                </form>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="token"      value="<?= e($token) ?>">
                    <input type="hidden" name="action"     value="reset">
                    <button type="submit" class="btn btn-outline-danger action-btn w-100"
                            onclick="return confirm('Alle Stimmen zurücksetzen? Das kann nicht rückgängig gemacht werden.')">
                        <i class="bi bi-arrow-counterclockwise me-2"></i>Stimmen zurücksetzen
                    </button>
                </form>

                <hr class="my-1">

                <a href="<?= e('/join.php?code=' . $session['session_code']) ?>" target="_blank"
                   class="btn btn-outline-primary action-btn w-100">
                    <i class="bi bi-eye me-2"></i>Live-Ansicht öffnen
                </a>

            </div>
        </div>

        <!-- Einstellungen bearbeiten -->
        <?php
        $curVis    = $session['results_visibility'] ?? 'immediate';
        if (!in_array($curVis, ['immediate','manual','scheduled'])) $curVis = 'immediate';
        $hasCA     = !empty($session['closes_at']);
        ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header fw-semibold bg-white py-2">
                <i class="bi bi-clock-history me-2 text-warning"></i>Einstellungen
            </div>
            <div class="card-body">
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="token"      value="<?= e($token) ?>">
                    <input type="hidden" name="action"     value="edit_settings">

                    <label class="form-label fw-semibold small">Ergebnisse sichtbar für Teilnehmer</label>
                    <?php
                    $visOpts = [
                        'immediate' => ['Sofort',        'Ab dem ersten Klick sichtbar.'],
                        'manual'    => ['Nach Freigabe', 'Manuell freigeben.'],
                        'scheduled' => ['Ab Datum',      'Automatisch ab einem Zeitpunkt.'],
                    ];
                    foreach ($visOpts as $val => [$lbl, $desc]):
                    ?>
                    <label class="d-flex align-items-start gap-2 mb-2 cursor-pointer">
                        <input type="radio" name="results_visibility" value="<?= $val ?>"
                               class="mt-1 flex-shrink-0 ga-rv-radio"
                               <?= ($curVis === $val) ? 'checked' : '' ?>>
                        <div>
                            <div class="fw-semibold small"><?= $lbl ?></div>
                            <small class="text-muted"><?= $desc ?></small>
                        </div>
                    </label>
                    <?php endforeach; ?>

                    <div id="gaRvaDiv" class="mt-1 mb-3<?= $curVis !== 'scheduled' ? ' d-none' : '' ?>">
                        <label class="form-label small fw-semibold mb-1">Zeitpunkt</label>
                        <input type="datetime-local" name="results_visible_at" class="form-control form-control-sm"
                               value="<?= e(datetimeLocalVal($session['results_visible_at'] ?? null)) ?>">
                    </div>

                    <hr class="my-3">

                    <label class="form-label fw-semibold small">Abstimmung automatisch schließen</label>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" id="gaClosesAtEnabled"
                               name="closes_at_enabled" value="1" <?= $hasCA ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="gaClosesAtEnabled">
                            Zu einem bestimmten Zeitpunkt schließen
                        </label>
                    </div>
                    <div id="gaClosesAtDiv"<?= !$hasCA ? ' class="d-none"' : '' ?>>
                        <input type="datetime-local" name="closes_at" class="form-control form-control-sm"
                               value="<?= e(datetimeLocalVal($session['closes_at'] ?? null)) ?>">
                        <div class="text-muted small mt-1">Die Abstimmung schließt sich automatisch.</div>
                    </div>

                    <button type="submit" class="btn btn-primary btn-sm w-100 mt-3">
                        <i class="bi bi-save me-1"></i>Speichern
                    </button>
                </form>
            </div>
        </div>

    </div>
</div>

<?php endif; ?>
</div>

<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script>
function copyText(id, btn) {
    const text = document.getElementById(id).textContent.trim();
    navigator.clipboard.writeText(text).then(() => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check"></i>';
        btn.classList.add('btn-success');
        setTimeout(() => { btn.innerHTML = orig; btn.classList.remove('btn-success'); }, 1800);
    }).catch(() => { prompt('Manuell kopieren:', text); });
}

// Einstellungen: Show/hide datetime pickers
document.querySelectorAll('.ga-rv-radio').forEach(r => {
    r.addEventListener('change', () => {
        document.getElementById('gaRvaDiv').classList.toggle('d-none', r.value !== 'scheduled');
    });
});
const gaCACheck = document.getElementById('gaClosesAtEnabled');
if (gaCACheck) {
    gaCACheck.addEventListener('change', () => {
        document.getElementById('gaClosesAtDiv').classList.toggle('d-none', !gaCACheck.checked);
    });
}
</script>
</body>
</html>
