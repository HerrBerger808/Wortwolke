<?php
// Shared form partial for create.php and edit.php
// Requires: $session array with 'title', 'mode', 'predefined_symbols', 'display_mode', 'max_symbols'
// Requires: $existingJs (JSON-encoded symbol array for JS)
?>
<div class="row g-4">

    <!-- Grundeinstellungen -->
    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header fw-semibold bg-white">
                <i class="bi bi-sliders me-2 text-secondary"></i>Grundeinstellungen
            </div>
            <div class="card-body">
                <div class="mb-4">
                    <label class="form-label fw-semibold">Titel <span class="text-danger">*</span></label>
                    <input type="text" name="title" class="form-control" autofocus maxlength="255"
                           value="<?= e($session['title']) ?>"
                           placeholder="z.B. Wie fühlst du dich heute?">
                </div>

                <div class="mb-2">
                    <label class="form-label fw-semibold">Modus</label>
                </div>

                <?php
                $modes = [
                    'symbols' => ['Nur Symbole', 'images',  'primary',
                        'Admin wählt Symbole vor. Teilnehmer klicken nur auf vorgegebene Bilder.'],
                    'search'  => ['Nur Suche',   'search',  'success',
                        'Teilnehmer suchen selbst nach ARASAAC-Symbolen und fügen sie der Wolke hinzu.'],
                    'both'    => ['Beides',       'grid',    'warning',
                        'Vorgegebene Symbole und freie Suche stehen gleichzeitig zur Verfügung.'],
                ];
                foreach ($modes as $val => [$lbl, $icon, $color, $desc]):
                ?>
                <label class="d-flex align-items-start gap-3 p-3 mb-2 border rounded cursor-pointer mode-opt">
                    <input type="radio" name="mode" value="<?= $val ?>" class="mt-1 flex-shrink-0"
                           <?= ($session['mode'] === $val) ? 'checked' : '' ?>>
                    <div>
                        <div class="fw-semibold">
                            <i class="bi bi-<?= $icon ?> text-<?= $color ?> me-1"></i><?= $lbl ?>
                        </div>
                        <small class="text-muted"><?= $desc ?></small>
                    </div>
                </label>
                <?php endforeach; ?>

                <div class="mt-4">
                    <label class="form-label fw-semibold">Darstellungsmodus</label>
                    <?php
                    $curDm = $session['display_mode'] ?? 'cloud';
                    $dmOpts = [
                        'cloud'   => ['bi-cloud-fill',     'Wolke',   'Spiralförmig, Größe nach Stimmenzahl'],
                        'list'    => ['bi-bar-chart-fill', 'Reihe',   'Von groß nach klein nebeneinander'],
                        'umfrage' => ['bi-list-ol',        'Umfrage', 'Rangliste mit Platz &amp; Stimmenzahl je Zeile'],
                    ];
                    foreach ($dmOpts as $val => [$icon, $lbl, $desc]):
                    ?>
                    <label class="d-flex align-items-start gap-3 p-2 mb-1 border rounded cursor-pointer mode-opt">
                        <input type="radio" name="display_mode" value="<?= $val ?>" class="mt-1 flex-shrink-0"
                               <?= ($curDm === $val) ? 'checked' : '' ?>>
                        <div>
                            <div class="fw-semibold small">
                                <i class="bi <?= $icon ?> text-indigo me-1"></i><?= $lbl ?>
                            </div>
                            <small class="text-muted"><?= $desc ?></small>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>

                <div class="mt-3">
                    <label class="form-label fw-semibold" for="maxSymbolsInput">Max. Auswahlmöglichkeiten</label>
                    <div class="input-group" style="max-width:220px;">
                        <input type="number" name="max_symbols" id="maxSymbolsInput"
                               class="form-control" min="0" max="<?= WordCloudManager::MAX_SYMBOLS_ABS ?>"
                               value="<?= (int)($session['max_symbols'] ?? 0) ?>">
                        <span class="input-group-text">pro Teilnehmer</span>
                    </div>
                    <div class="text-muted small mt-1">
                        0 = kein Limit · Teilnehmer können max. N Symbole auswählen
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Zeitsteuerung & Ergebnisse -->
    <div class="col-12 col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header fw-semibold bg-white">
                <i class="bi bi-clock-history me-2 text-warning"></i>Zeitsteuerung &amp; Ergebnisse
            </div>
            <div class="card-body">

                <label class="form-label fw-semibold">Ergebnisse sichtbar für Teilnehmer</label>
                <?php
                $curVis = $session['results_visibility'] ?? 'immediate';
                if (!in_array($curVis, ['immediate','manual','scheduled'])) $curVis = 'immediate';
                $visOpts = [
                    'immediate' => ['Sofort',         'Ergebnisse sind ab dem ersten Klick sichtbar.'],
                    'manual'    => ['Nach Freigabe',  'Admin gibt die Ergebnisse manuell frei.'],
                    'scheduled' => ['Ab Datum',       'Ergebnisse erscheinen automatisch ab dem eingestellten Zeitpunkt.'],
                ];
                foreach ($visOpts as $val => [$lbl, $desc]):
                ?>
                <label class="d-flex align-items-start gap-2 mb-2 cursor-pointer">
                    <input type="radio" name="results_visibility" value="<?= $val ?>"
                           class="mt-1 flex-shrink-0 results-vis-radio"
                           <?= ($curVis === $val) ? 'checked' : '' ?>>
                    <div>
                        <div class="fw-semibold small"><?= $lbl ?></div>
                        <small class="text-muted"><?= $desc ?></small>
                    </div>
                </label>
                <?php endforeach; ?>

                <div id="resultsVisibleAtDiv" class="mt-1 mb-3<?= $curVis !== 'scheduled' ? ' d-none' : '' ?>">
                    <label class="form-label small fw-semibold mb-1">Zeitpunkt</label>
                    <input type="datetime-local" name="results_visible_at" class="form-control form-control-sm"
                           value="<?= e(datetimeLocalVal($session['results_visible_at'] ?? null)) ?>">
                </div>

                <hr class="my-3">

                <label class="form-label fw-semibold">Abstimmung automatisch schließen</label>
                <?php $hasClosesAt = !empty($session['closes_at']); ?>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="closesAtEnabled"
                           name="closes_at_enabled" value="1"
                           <?= $hasClosesAt ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="closesAtEnabled">
                        Sitzung zu einem bestimmten Zeitpunkt schließen
                    </label>
                </div>
                <div id="closesAtDiv"<?= !$hasClosesAt ? ' class="d-none"' : '' ?>>
                    <input type="datetime-local" name="closes_at" class="form-control form-control-sm"
                           value="<?= e(datetimeLocalVal($session['closes_at'] ?? null)) ?>">
                    <div class="text-muted small mt-1">
                        Die Abstimmung schließt sich automatisch zu diesem Zeitpunkt.
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Symbol-Picker -->
    <div class="col-12 col-lg-7" id="symbolSection">
        <div class="card border-0 shadow-sm">
            <div class="card-header d-flex justify-content-between align-items-center fw-semibold bg-white">
                <span><i class="bi bi-images me-2 text-primary"></i>Symbole festlegen</span>
                <span class="badge bg-secondary" id="symCount">0 / <?= WordCloudManager::MAX_SYMBOLS_ABS ?></span>
            </div>
            <div class="card-body">

                <!-- ARASAAC-Suche -->
                <label class="form-label fw-semibold">ARASAAC-Symbol suchen</label>
                <div class="input-group mb-1">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="symSearch" class="form-control border-start-0 ps-0"
                           placeholder="z.B. essen, freude, schule …" autocomplete="off">
                    <select id="symLang" class="form-select" style="max-width:110px;">
                        <option value="de">🇩🇪 DE</option>
                        <option value="en">🇬🇧 EN</option>
                        <option value="es">🇪🇸 ES</option>
                        <option value="fr">🇫🇷 FR</option>
                    </select>
                </div>
                <div id="symHint" class="text-muted small mb-2">Mindestens 2 Zeichen eingeben.</div>
                <div id="symSpinner" class="text-center py-2 d-none">
                    <div class="spinner-border spinner-border-sm text-primary"></div>
                    <span class="text-muted small ms-2">Suche…</span>
                </div>
                <div id="symResults" class="sym-results mb-3"></div>

                <!-- Eigenes Bild hochladen (nur für Admin, nicht für Gäste) -->
                <?php if (empty($hideImageUpload)): ?>
                <div class="mb-3 pb-3 border-bottom">
                    <label class="form-label fw-semibold">Oder eigenes Bild hochladen</label>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="symUploadBtn">
                            <i class="bi bi-upload me-1"></i>Bild auswählen…
                        </button>
                        <span id="symUploadStatus" class="small text-muted"></span>
                    </div>
                    <input type="file" id="symUploadInput"
                           accept="image/jpeg,image/png,image/gif,image/webp" class="d-none">
                    <div class="text-muted" style="font-size:11px;margin-top:4px;">
                        JPG, PNG, GIF oder WEBP · max. 5 MB · wird auf max. 200 px Breite skaliert
                    </div>
                </div>
                <?php endif; ?>

                <!-- Auswahl -->
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <label class="form-label fw-semibold mb-0">Ausgewählte Symbole</label>
                    <small class="text-muted">Beschriftung editierbar</small>
                </div>
                <div id="symSelected" class="sym-selected-area">
                    <div id="symEmpty" class="text-center py-4 text-muted small">
                        <i class="bi bi-images display-6 d-block mb-2 opacity-25"></i>
                        Klicken Sie auf ein Suchergebnis, um es hinzuzufügen.
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
