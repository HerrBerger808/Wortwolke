/*
 * Wortwolke – gemeinsame Ergebnis-Darstellung für join.php und results.php
 * Modi: "cloud" (Wolke ohne Überlappung), "list" (Reihe), "umfrage" (Rangliste)
 *
 *   const view = WortwolkeCloud.create({ area, canvas, empty, displayMode, placeholder,
 *                                        tts, onToggle, isVoted });
 *   view.render(items);  view.refreshVoted(isDisabled);  view.zoomIn();  view.clear();
 */
(function (global) {
    'use strict';

    function esc(s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function calcSize(votes, mx) {
        const r = mx > 0 ? +votes / mx : 0;
        return { img: Math.round(62 + r * 98), font: Math.round(11 + r * 9) };
    }

    function speak(text) {
        if (!('speechSynthesis' in window)) return;
        window.speechSynthesis.cancel();
        const utt = new SpeechSynthesisUtterance(text);
        utt.lang = 'de-DE';
        utt.rate = 0.9;
        window.speechSynthesis.speak(utt);
    }

    /** Vorlese-Knopf; getLabel wird erst beim Klick gelesen (Beschriftung kann sich ändern) */
    function ttsButton(getLabel) {
        if (!('speechSynthesis' in window)) return null;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'sym-tts';
        btn.title = 'Vorlesen';
        btn.innerHTML = '<i class="bi bi-volume-up"></i>';
        btn.addEventListener('click', e => { e.stopPropagation(); speak(getLabel()); });
        return btn;
    }

    function create(opts) {
        const area        = opts.area;
        const canvas      = opts.canvas;
        const empty       = opts.empty;
        const mode        = opts.displayMode || 'cloud';
        const placeholder = opts.placeholder || '';
        const onToggle    = opts.onToggle || null;
        const isVoted     = opts.isVoted || (() => false);
        const layout      = new Map();
        let zoom      = 1;
        let layoutSig = '';
        let items     = [];

        function cardFor(aid) {
            return canvas.querySelector('[data-aid="' + aid + '"]');
        }

        function decorate(el, item) {
            const aid = +item.arasaac_id;
            el.id = 'c' + aid;
            el.dataset.aid = String(aid);
            el.dataset.label = item.label;
            if (opts.tts) {
                const b = ttsButton(() => el.dataset.label);
                if (b) el.appendChild(b);
            }
            if (onToggle) el.addEventListener('click', () => onToggle(aid));
        }

        function sortItems(list) {
            return [...list].sort((a, b) => (b.vote_count - a.vote_count)
                || String(a.label).localeCompare(String(b.label), 'de'));
        }

        function render(newItems) {
            items = newItems || [];
            if (!items.length) {
                clear();
                if (empty) empty.classList.remove('d-none');
                return;
            }
            if (empty) empty.classList.add('d-none');
            if (mode === 'list')         renderList();
            else if (mode === 'umfrage') renderSurvey();
            else                         renderCloud();
        }

        function clear() {
            items = [];
            canvas.innerHTML = '';
            layout.clear();
            layoutSig = '';
            canvas.style.transform = '';
        }

        /* ---- Reihe: von groß nach klein ---- */
        function renderList() {
            const areaW = area.clientWidth || 600;
            canvas.style.cssText =
                'position:absolute;left:0;top:0;transform-origin:0 0;width:' + areaW + 'px;' +
                'display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:center;' +
                'gap:10px;padding:16px;box-sizing:border-box;';
            const mx = Math.max(...items.map(i => +i.vote_count), 1);
            canvas.innerHTML = '';
            sortItems(items).forEach(item => {
                const sz   = calcSize(item.vote_count, mx);
                const card = document.createElement('div');
                card.className = 'sym-card';
                card.innerHTML =
                    '<img src="' + esc(item.image_url || placeholder) + '" alt=""' +
                    ' style="width:' + sz.img + 'px;height:' + sz.img + 'px;">' +
                    '<span class="sym-lbl" style="font-size:' + sz.font + 'px;">' + esc(item.label) + '</span>' +
                    '<span class="sym-votes">' + (+item.vote_count) + ' ×</span>';
                decorate(card, item);
                card.classList.toggle('voted', isVoted(+item.arasaac_id));
                canvas.appendChild(card);
            });
            requestAnimationFrame(fit);
        }

        /* ---- Umfrage: Rangliste mit Balken ---- */
        function renderSurvey() {
            const areaW = area.clientWidth || 600;
            canvas.style.cssText =
                'position:absolute;left:0;top:0;transform-origin:0 0;width:' + areaW + 'px;' +
                'padding:12px 16px;box-sizing:border-box;';
            const mx     = Math.max(...items.map(i => +i.vote_count), 1);
            const medals = ['🥇', '🥈', '🥉'];
            canvas.innerHTML = '';
            sortItems(items).forEach((item, idx) => {
                const votes = +item.vote_count;
                const pct   = Math.round(votes / mx * 100);
                const rank  = idx + 1;
                const row   = document.createElement('div');
                row.className = 'survey-row' + (isVoted(+item.arasaac_id) ? ' voted' : '');
                row.innerHTML =
                    '<div class="survey-rank' + (rank <= 3 ? ' top' + rank : '') + '">' +
                        (rank <= 3 ? medals[rank - 1] : rank + '.') + '</div>' +
                    '<img src="' + esc(item.image_url || placeholder) + '" class="survey-img" alt="">' +
                    '<div class="survey-info">' +
                        '<div class="survey-label">' + esc(item.label) + '</div>' +
                        '<div class="survey-bar-wrap"><div class="survey-bar" style="width:' + pct + '%"></div></div>' +
                    '</div>' +
                    '<div class="survey-votes">' + votes + '<span class="survey-votes-lbl">' +
                        (votes === 1 ? 'Stimme' : 'Stimmen') + '</span></div>';
                decorate(row, item);
                canvas.appendChild(row);
            });
            requestAnimationFrame(fit);
        }

        /* ---- Wolke: größtes Symbol in der Mitte, keine Überlappung ---- */
        function renderCloud() {
            const mx     = Math.max(...items.map(i => +i.vote_count), 1);
            const sorted = sortItems(items);
            // Neu anordnen nur, wenn sich Symbole oder Stimmenzahlen geändert haben
            const sig      = sorted.map(i => i.arasaac_id + ':' + i.vote_count).join('|');
            const relayout = sig !== layoutSig;
            // Größen sofort übernehmen (ohne Animation), damit vor dem Anordnen richtig gemessen wird
            if (relayout) canvas.classList.add('no-anim');

            const present = new Set();
            sorted.forEach(item => {
                const aid = +item.arasaac_id;
                present.add(aid);
                let card = cardFor(aid);
                if (!card) {
                    card = document.createElement('div');
                    card.className = 'sym-card';
                    card.style.cssText = 'position:absolute;visibility:hidden;left:0;top:0;';
                    card.innerHTML = '<img alt=""><span class="sym-lbl"></span><span class="sym-votes"></span>';
                    decorate(card, item);
                    canvas.appendChild(card);
                }
                updateCard(card, item, calcSize(item.vote_count, mx));
            });
            canvas.querySelectorAll('.sym-card').forEach(c => {
                if (!present.has(+c.dataset.aid)) { layout.delete(+c.dataset.aid); c.remove(); }
            });

            if (relayout) {
                layoutSig = sig;
                requestAnimationFrame(() => {
                    place(sorted);
                    fit();
                    requestAnimationFrame(() => canvas.classList.remove('no-anim'));
                });
            } else {
                requestAnimationFrame(fit);
            }
        }

        function updateCard(card, item, sz) {
            const img = card.querySelector('img');
            const lbl = card.querySelector('.sym-lbl');
            const vc  = card.querySelector('.sym-votes');
            const src = item.image_url || placeholder;
            if (img.getAttribute('src') !== src) img.setAttribute('src', src);
            img.style.width  = sz.img + 'px';
            img.style.height = sz.img + 'px';
            if (lbl.textContent !== item.label) lbl.textContent = item.label;
            lbl.style.fontSize = sz.font + 'px';
            vc.textContent     = (+item.vote_count) + ' ×';
            card.dataset.label = item.label;
            card.classList.toggle('voted', isVoted(+item.arasaac_id));
        }

        /** Spiralförmig um (0,0) anordnen; fit() verschiebt die Wolke danach in die Mitte */
        function place(sorted) {
            const pad    = 12;
            const aspect = Math.max(0.6, Math.min(2.2, (area.clientWidth || 600) / (area.clientHeight || 400)));
            const sx     = Math.sqrt(aspect);
            const placed = [];
            layout.clear();
            sorted.forEach(item => {
                const aid  = +item.arasaac_id;
                const card = cardFor(aid);
                if (!card) return;
                const w = card.offsetWidth  || 100;
                const h = card.offsetHeight || 120;
                let tx = -Math.round(w / 2);
                let ty = -Math.round(h / 2);
                let ok = placed.length === 0;
                for (let r = 24; !ok && r < 4000; r += 12) {
                    const steps  = Math.max(12, Math.ceil(2 * Math.PI * r / 36));
                    const offset = (r / 12) % 2 ? Math.PI / steps : 0;
                    for (let s = 0; s < steps && !ok; s++) {
                        const a = offset + 2 * Math.PI * s / steps;
                        tx = Math.round(r * Math.cos(a) * sx - w / 2);
                        ty = Math.round(r * Math.sin(a) / sx - h / 2);
                        ok = !placed.some(p =>
                            tx < p.x + p.w + pad && tx + w + pad > p.x &&
                            ty < p.y + p.h + pad && ty + h + pad > p.y);
                    }
                }
                placed.push({ x: tx, y: ty, w: w, h: h });
                layout.set(aid, { x: tx, y: ty });
                // Neue Karten direkt an ihren Platz setzen, bestehende gleiten (CSS-Transition)
                const isNew = card.style.visibility === 'hidden';
                if (isNew) card.style.transition = 'none';
                card.style.left = tx + 'px';
                card.style.top  = ty + 'px';
                card.style.visibility = 'visible';
                if (isNew) requestAnimationFrame(() => { card.style.transition = ''; });
            });
        }

        function fit() {
            const areaW = area.clientWidth  || 600;
            const areaH = area.clientHeight || 400;
            if (!canvas.children.length) return;

            if (mode === 'list' || mode === 'umfrage') {
                const cntW  = canvas.offsetWidth  || areaW;
                const cntH  = canvas.offsetHeight || areaH;
                const base  = Math.min(areaW / (cntW + 4), areaH / (cntH + 4));
                // Nicht unlesbar klein werden – lieber scrollen
                const scale = Math.max(0.6, Math.min(base * zoom, 2));
                const tx    = Math.max(0, Math.round((areaW - cntW * scale) / 2));
                const ty    = Math.max(0, Math.round((areaH - cntH * scale) / 2));
                area.style.overflowY = cntH * scale > areaH + 1 ? 'auto' : 'hidden';
                canvas.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')';
                return;
            }

            if (!layout.size) return;
            let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
            layout.forEach((pos, aid) => {
                const c = cardFor(aid);
                if (!c) return;
                minX = Math.min(minX, pos.x);
                minY = Math.min(minY, pos.y);
                maxX = Math.max(maxX, pos.x + c.offsetWidth);
                maxY = Math.max(maxY, pos.y + c.offsetHeight);
            });
            if (!isFinite(minX)) return;
            const PAD   = 16;
            const base  = Math.min(areaW / (maxX - minX + 2 * PAD), areaH / (maxY - minY + 2 * PAD));
            const scale = Math.max(0.15, Math.min(base, 1.5) * zoom);
            const tx    = Math.round(areaW / 2 - (maxX + minX) / 2 * scale);
            const ty    = Math.round(areaH / 2 - (maxY + minY) / 2 * scale);
            canvas.style.transform = 'translate(' + tx + 'px,' + ty + 'px) scale(' + scale + ')';
        }

        /** Markierung eigener Stimmen aktualisieren; isDisabled(aid) graut nicht wählbare Karten aus */
        function refreshVoted(isDisabled) {
            canvas.querySelectorAll('[data-aid]').forEach(el => {
                const aid = +el.dataset.aid;
                el.classList.toggle('voted', isVoted(aid));
                el.classList.toggle('vote-disabled', !!(isDisabled && isDisabled(aid)));
            });
        }

        window.addEventListener('resize', () => {
            if (!items.length) return;
            if (mode === 'list' || mode === 'umfrage') render(items);
            else fit();
        });

        return {
            render: render,
            clear: clear,
            refreshVoted: refreshVoted,
            fit: fit,
            zoomIn:    () => { zoom = Math.min(zoom * 1.25, 4);   fit(); },
            zoomOut:   () => { zoom = Math.max(zoom * 0.8, 0.25); fit(); },
            zoomReset: () => { zoom = 1; fit(); },
        };
    }

    global.WortwolkeCloud = { create: create, esc: esc, speak: speak, ttsButton: ttsButton };
})(window);
