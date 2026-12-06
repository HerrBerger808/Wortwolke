<?php
define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/includes/bootstrap.php';
require_once __DIR__ . '/layout.php';
Auth::require();

$mgr     = new WordCloudManager();
$pdo     = DB::get();
$isAdmin = Auth::isAdmin();

// Benutzerfilter: Admin kann ?user_id=X übergeben, normaler Nutzer sieht nur eigene
$filterUserId = null;
$filterUser   = null;
if ($isAdmin && isset($_GET['user_id'])) {
    $filterUserId = (int) $_GET['user_id'];
    $row = $pdo->prepare("SELECT id, username FROM wordcloud_users WHERE id = :id");
    $row->execute([':id' => $filterUserId]);
    $filterUser = $row->fetch() ?: null;
    if (!$filterUser) $filterUserId = null;
} elseif (!$isAdmin) {
    $filterUserId = Auth::currentUserId() ?: null;
}

$sessions   = $mgr->getSessions(null, false, $filterUserId);
$active     = array_filter($sessions, fn($s) => $s['status'] === 'active');
$closed     = array_filter($sessions, fn($s) => $s['status'] === 'closed');
$guestCount = $isAdmin ? count($mgr->getSessions('active', true)) : 0;

adminHead('Übersicht');
adminNav('/admin/');
echo renderFlash();
?>
<?php if ($isAdmin && documentRootMismatch()): ?>
<div class="alert alert-danger small">
    <i class="bi bi-exclamation-octagon-fill me-2"></i><strong>Sicherheitswarnung:</strong>
    Der DocumentRoot des Webservers zeigt nicht auf <code>public/</code> – Datenbank, Konfiguration und
    <code>.git</code> könnten aus dem Internet abrufbar sein. Bitte die Webserver-Konfiguration korrigieren (siehe README).
</div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
    <h2 class="fw-bold mb-0">
        <i class="bi bi-grid-fill text-indigo me-2"></i>Wortwolken-Sitzungen
    </h2>
    <div class="d-flex gap-2">
        <a href="/admin/export.php?type=sessions" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-download me-1"></i>CSV-Export
        </a>
        <a href="/admin/create.php" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Neue Sitzung
        </a>
    </div>
</div>

<div class="alert alert-light border small py-2 mb-4">
    <i class="bi bi-info-circle text-primary me-2"></i>
    Teilnehmer öffnen <strong><?= e(($_SERVER['HTTP_HOST'] ?? 'ihre-schule.de')) ?>/</strong>
    und geben den 6-stelligen Code ein – oder direkt
    <strong>/join.php?code=XXXXXX</strong>
</div>

<?php if ($guestCount > 0): ?>
<div class="alert alert-warning border-0 py-2 mb-4 d-flex align-items-center gap-2">
    <i class="bi bi-person-plus-fill"></i>
    <span>
        <strong><?= $guestCount ?></strong> aktive Gastsitzung<?= $guestCount != 1 ? 'en' : '' ?> vorhanden.
        <a href="/admin/guests.php" class="alert-link ms-1">Gastsitzungen anzeigen →</a>
    </span>
</div>
<?php endif; ?>

<?php if (empty($sessions)): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <i class="bi bi-chat-square-text display-1 text-muted opacity-25"></i>
        <h5 class="mt-3 text-muted">Noch keine Sitzungen vorhanden</h5>
        <a href="/admin/create.php" class="btn btn-primary mt-2">
            <i class="bi bi-plus-lg me-1"></i>Erste Sitzung anlegen
        </a>
    </div>
</div>
<?php endif; ?>

<!-- Aktive Sitzungen -->
<?php if (!empty($active)): ?>
<h5 class="fw-semibold mb-3 d-flex align-items-center gap-2">
    <span class="badge bg-success rounded-pill">●</span>Aktive Sitzungen
</h5>
<div class="row g-3 mb-4">
<?php foreach ($active as $s): ?>
    <div class="col-md-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100 session-card">
            <div class="card-header d-flex align-items-center justify-content-between py-2 bg-white border-bottom">
                <span class="fw-semibold text-truncate"><?= e($s['title']) ?></span>
                <span class="badge bg-success ms-2 flex-shrink-0">Aktiv</span>
            </div>
            <div class="card-body pb-2">
                <!-- Code -->
                <div class="text-center mb-3">
                    <div class="text-muted small mb-1">Teilnehmer-Code</div>
                    <div class="code-display font-monospace"><?= e($s['session_code']) ?></div>
                    <div class="d-flex gap-1 justify-content-center mt-1 flex-wrap">
                        <button class="btn btn-xs btn-outline-secondary"
                                onclick="copyLink('<?= e($s['session_code']) ?>', this)">
                            <i class="bi bi-clipboard me-1"></i>Link kopieren
                        </button>
                        <button class="btn btn-xs btn-outline-secondary"
                                onclick="showQr('<?= e($s['session_code']) ?>')">
                            <i class="bi bi-qr-code me-1"></i>QR
                        </button>
                    </div>
                </div>
                <!-- Stats -->
                <div class="row g-2 text-center mb-3">
                    <div class="col-4">
                        <div class="stat-box">
                            <div class="stat-val"><?= $s['participant_count'] ?></div>
                            <div class="stat-lbl">Teiln.</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-box">
                            <div class="stat-val"><?= $s['total_votes'] ?></div>
                            <div class="stat-lbl">Stimmen</div>
                        </div>
                    </div>
                    <div class="col-4">
                        <div class="stat-box">
                            <div class="stat-val">
                                <?php
                                $ml = ['symbols'=>'<i class="bi bi-images"></i>','search'=>'<i class="bi bi-search"></i>','both'=>'<i class="bi bi-grid"></i>'];
                                echo $ml[$s['mode']] ?? e($s['mode']);
                                ?>
                            </div>
                            <div class="stat-lbl">Modus</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white border-top pt-0 pb-3 px-3">
                <?php
                $rv = $s['results_visibility'] ?? 'immediate';
                if ($rv !== 'immediate'):
                    $rvLabel = match (true) {
                        $rv === 'manual'                  => 'Freigabe ausstehend',
                        empty($s['results_visible_at'])   => 'Kein Freigabedatum',
                        default                           => 'Ab ' . fmtDateTime($s['results_visible_at']),
                    };
                    $rvColor = $rv === 'manual' ? 'warning' : 'info';
                ?>
                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
                    <span class="badge bg-<?= $rvColor ?> text-dark">
                        <i class="bi bi-eye-slash me-1"></i><?= e($rvLabel) ?>
                    </span>
                    <?php if (!$mgr->areResultsVisible($s)): ?>
                    <button class="btn btn-xs btn-success py-0 px-2" style="font-size:11px;"
                            onclick="doAction('release_results', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                        <i class="bi bi-eye me-1"></i>Freigeben
                    </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="d-flex gap-2">
                    <a href="/join.php?code=<?= urlencode($s['session_code']) ?>" target="_blank"
                       class="btn btn-sm btn-primary flex-grow-1">
                        <i class="bi bi-eye me-1"></i>Live-Ansicht
                    </a>
                    <button class="btn btn-sm btn-outline-secondary" title="Einbetten"
                            onclick="showEmbed('<?= e($s['session_code']) ?>', '<?= e(addslashes($s['title'])) ?>')">
                        <i class="bi bi-code-slash"></i>
                    </button>
                    <a href="/admin/edit.php?id=<?= $s['id'] ?>"
                       class="btn btn-sm btn-outline-secondary" title="Bearbeiten">
                        <i class="bi bi-pencil"></i>
                    </a>
                    <a href="/admin/votes.php?id=<?= $s['id'] ?>"
                       class="btn btn-sm btn-outline-secondary" title="Abstimmungen verwalten">
                        <i class="bi bi-list-check"></i>
                    </a>
                    <button class="btn btn-sm btn-outline-warning" title="Stimmen zurücksetzen"
                            onclick="doAction('reset', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </button>
                    <button class="btn btn-sm btn-outline-danger" title="Sitzung schließen"
                            onclick="doAction('close', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                        <i class="bi bi-stop-circle"></i>
                    </button>
                    <button class="btn btn-sm btn-danger" title="Löschen"
                            onclick="doAction('delete', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
                <div class="mt-2 text-muted" style="font-size:11px;">
                    <i class="bi bi-clock me-1"></i><?= fmtDateTime($s['created_at']) ?>
                    <?php if (!empty($s['closes_at'])): ?>
                    &nbsp;·&nbsp;<i class="bi bi-stop-circle me-1"></i>Schließt: <?= fmtDateTime($s['closes_at']) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Geschlossene Sitzungen -->
<?php if (!empty($closed)): ?>
<h5 class="fw-semibold mb-3 d-flex align-items-center gap-2 mt-4">
    <span class="badge bg-secondary rounded-pill">●</span>Geschlossene Sitzungen
</h5>
<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Titel</th>
                    <th>Code</th>
                    <th>Modus</th>
                    <th class="text-end">Teiln.</th>
                    <th class="text-end">Stimmen</th>
                    <th>Erstellt</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($closed as $s): ?>
            <tr>
                <td class="fw-semibold"><?= e($s['title']) ?></td>
                <td><code class="text-muted"><?= e($s['session_code']) ?></code></td>
                <td>
                    <?php
                    $badges = ['symbols'=>'secondary','search'=>'info','both'=>'primary'];
                    $labels = ['symbols'=>'Symbole','search'=>'Suche','both'=>'Beides'];
                    ?>
                    <span class="badge bg-<?= $badges[$s['mode']]??'secondary' ?>">
                        <?= $labels[$s['mode']]??e($s['mode']) ?>
                    </span>
                </td>
                <td class="text-end"><?= $s['participant_count'] ?></td>
                <td class="text-end"><?= $s['total_votes'] ?></td>
                <td class="text-muted small"><?= fmtDate($s['created_at']) ?></td>
                <td class="text-end">
                    <div class="btn-group btn-group-sm">
                        <?php if (!$mgr->areResultsVisible($s)): ?>
                        <button class="btn btn-outline-success" title="Ergebnisse freigeben"
                                onclick="doAction('release_results', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                            <i class="bi bi-eye"></i>
                        </button>
                        <?php endif; ?>
                        <a href="/results.php?code=<?= urlencode($s['session_code']) ?>" target="_blank"
                           class="btn btn-outline-secondary" title="Ergebnis ansehen">
                            <i class="bi bi-bar-chart"></i>
                        </a>
                        <a href="/admin/edit.php?id=<?= $s['id'] ?>"
                           class="btn btn-outline-secondary" title="Bearbeiten">
                            <i class="bi bi-pencil"></i>
                        </a>
                        <a href="/admin/votes.php?id=<?= $s['id'] ?>"
                           class="btn btn-outline-secondary" title="Abstimmungen verwalten">
                            <i class="bi bi-list-check"></i>
                        </a>
                        <button class="btn btn-outline-success" title="Wieder öffnen"
                                onclick="doAction('reopen', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                            <i class="bi bi-play-circle"></i>
                        </button>
                        <button class="btn btn-outline-danger" title="Löschen"
                                onclick="doAction('delete', <?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<!-- Embed-Code Modal -->
<div class="modal fade" id="embedModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-code-slash me-2"></i>Einbetten – <span id="embedTitle"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body pt-2">
                <p class="text-muted small mb-3">
                    Wähle den passenden iframe-Code und füge ihn in deine Website ein.
                </p>

                <!-- Link 1: Nur Abgabe -->
                <div class="mb-3">
                    <div class="fw-semibold small mb-1">
                        <i class="bi bi-pencil-square text-primary me-1"></i>Nur Abgabe
                    </div>
                    <div class="text-muted" style="font-size:11px;" class="mb-1">Zeigt nur das Abstimmungsformular – beim Ablauf automatisch das Ergebnis.</div>
                    <div class="input-group mt-1">
                        <input type="text" id="embedCodeAbgabe" class="form-control form-control-sm font-monospace" readonly>
                        <button class="btn btn-sm btn-outline-secondary" onclick="copyEmbed('embedCodeAbgabe', this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>

                <!-- Link 2: Nur Ergebnis -->
                <div class="mb-3">
                    <div class="fw-semibold small mb-1">
                        <i class="bi bi-bar-chart-fill text-success me-1"></i>Nur Ergebnis
                    </div>
                    <div class="text-muted" style="font-size:11px;" class="mb-1">Zeigt nur die Wortwolke live – keine Abstimmung möglich.</div>
                    <div class="input-group mt-1">
                        <input type="text" id="embedCodeErgebnis" class="form-control form-control-sm font-monospace" readonly>
                        <button class="btn btn-sm btn-outline-secondary" onclick="copyEmbed('embedCodeErgebnis', this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>

                <!-- Link 3: Abgabe + Ergebnis -->
                <div class="mb-1">
                    <div class="fw-semibold small mb-1">
                        <i class="bi bi-arrow-right-circle-fill text-warning me-1"></i>Abgabe → Ergebnis
                    </div>
                    <div class="text-muted" style="font-size:11px;" class="mb-1">Zeigt Abstimmung und Live-Wolke; wechselt automatisch zur Ergebnisansicht wenn abgelaufen.</div>
                    <div class="input-group mt-1">
                        <input type="text" id="embedCodeKombiniert" class="form-control form-control-sm font-monospace" readonly>
                        <button class="btn btn-sm btn-outline-secondary" onclick="copyEmbed('embedCodeKombiniert', this)">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Schließen</button>
            </div>
        </div>
    </div>
</div>

<!-- QR-Code Modal -->
<div class="modal fade" id="qrModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold"><i class="bi bi-qr-code me-2"></i>QR-Code</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body text-center pt-1">
                <img id="qrImg" src="" alt="QR-Code" style="width:220px;height:220px;">
                <div class="mt-2 text-muted small" id="qrUrl" style="word-break:break-all;font-size:11px;"></div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center">
                <button class="btn btn-sm btn-outline-secondary" onclick="copyLink(qrCurrentCode, this)">
                    <i class="bi bi-clipboard me-1"></i>Link kopieren
                </button>
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Schließen</button>
            </div>
        </div>
    </div>
</div>

<form id="actionForm" method="POST" action="/admin/action.php" class="d-none">
    <?= Auth::csrfInput() ?>
    <input type="hidden" name="action" id="fAction">
    <input type="hidden" name="id"     id="fId">
</form>

<script src="/assets/vendor/qrcode.js"></script>
<script>
let qrCurrentCode = '';

function doAction(action, id, title) {
    const msgs = {
        close:           `Sitzung "${title}" schließen?`,
        reopen:          `Sitzung "${title}" wieder öffnen?`,
        delete:          `Sitzung "${title}" und alle Stimmen dauerhaft löschen?`,
        reset:           `Alle Stimmen der Sitzung "${title}" zurücksetzen?`,
        release_results: null,
    };
    if (msgs[action] !== null && !confirm(msgs[action] || 'Aktion ausführen?')) return;
    document.getElementById('fAction').value = action;
    document.getElementById('fId').value     = id;
    document.getElementById('actionForm').submit();
}

function copyLink(code, btn) {
    const url = location.origin + '/join.php?code=' + code;
    navigator.clipboard.writeText(url).then(() => {
        if (btn) {
            const orig = btn.innerHTML;
            btn.innerHTML = '<i class="bi bi-check me-1"></i>Kopiert!';
            setTimeout(() => { btn.innerHTML = orig; }, 1800);
        }
    }).catch(() => { prompt('Link zum Kopieren:', url); });
}

function showQr(code) {
    qrCurrentCode = code;
    const url = location.origin + '/join.php?code=' + code;
    document.getElementById('qrUrl').textContent = url;
    const qr = qrcode(0, 'M');
    qr.addData(url);
    qr.make();
    document.getElementById('qrImg').src = qr.createDataURL(6, 0);
    new bootstrap.Modal(document.getElementById('qrModal')).show();
}

function showEmbed(code, title) {
    const base  = location.origin;
    const esc   = s => s.replace(/&/g,'&amp;').replace(/"/g,'&quot;');
    const t     = esc(title);

    const urlAbgabe     = `${base}/join.php?code=${code}&embed=1&hidecloud=1`;
    const urlErgebnis   = `${base}/results.php?code=${code}&embed=1`;
    const urlKombiniert = `${base}/join.php?code=${code}&embed=1`;

    document.getElementById('embedTitle').textContent = title;
    document.getElementById('embedCodeAbgabe').value     = `<iframe src="${urlAbgabe}" width="100%" height="500" style="border:none;" allowfullscreen loading="lazy" title="${t}"></iframe>`;
    document.getElementById('embedCodeErgebnis').value   = `<iframe src="${urlErgebnis}" width="100%" height="500" style="border:none;" allowfullscreen loading="lazy" title="${t} – Ergebnis"></iframe>`;
    document.getElementById('embedCodeKombiniert').value = `<iframe src="${urlKombiniert}" width="100%" height="600" style="border:none;" allowfullscreen loading="lazy" title="${t}"></iframe>`;
    new bootstrap.Modal(document.getElementById('embedModal')).show();
}

function copyEmbed(inputId, btn) {
    const val = document.getElementById(inputId).value;
    navigator.clipboard.writeText(val).then(() => {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check"></i>';
        setTimeout(() => { btn.innerHTML = orig; }, 1800);
    }).catch(() => { prompt('Code zum Kopieren:', val); });
}
</script>

<?php adminFoot(); ?>
