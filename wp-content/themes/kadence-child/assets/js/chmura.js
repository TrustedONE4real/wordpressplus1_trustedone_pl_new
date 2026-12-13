/**
 * Podstrona chmury trendów (wersja 2026): zakładki kategorii, chmura słów, ranking.
 * Konfiguracja w window.t1Cloud (inc/home-2026.php).
 */
(function () {
    'use strict';
    var cfg = window.t1Cloud || {};
    var root = document.querySelector('[data-t1-cloud]');
    if (!root) return;

    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var panel = root.querySelector('[role="tabpanel"]');
    var wordsEl = root.querySelector('[data-t1-words]');
    var rankEl = root.querySelector('[data-t1-rank]');
    var summaryEl = root.querySelector('[data-t1-summary]');
    var updatedEl = root.querySelector('[data-t1-updated]');
    var legend = cfg.legend || {};
    var timeL = cfg.time || {};
    var data = null, summary = null;
    var current = tabs.length ? tabs[0].getAttribute('data-k') : 'biezace';
    var ARROWS = { 'new': '↑', rising: '↗', falling: '↘', stable: '→' };
    var NOISE = /\b(ig|instagram|insta|tt|tiktok|tik tok|reels|stories|story)\b/i;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }
    function nb(s) {
        var re = /(^|[\s(„" ])([aiouwzAIOUWZ])\s+/g;
        return s.replace(re, '$1$2 ').replace(re, '$1$2 ').replace(/(\d)\s+(?=[^\s<])/g, '$1 ');
    }
    function status(t) { return ARROWS[t.status] ? t.status : 'stable'; }

    function timeLabel(v) {
        if (!v) return '';
        var s = String(v).trim().toLowerCase();
        if (s === 'now' || s === 'nowo') return timeL.now || '';
        var m = s.match(/^(\d+)\s*h/);
        if (m) return (timeL.hours || '%d h').replace('%d', m[1]);
        m = s.match(/^(\d+)\s*d/);
        if (m) return (timeL.days || '%d d').replace('%d', m[1]);
        return timeL.history || '';
    }

    function topics() {
        var list = data && data.categories && data.categories[current] && data.categories[current].topics;
        if (!Array.isArray(list)) return [];
        return list.filter(function (t) { return t && t.text && !NOISE.test(t.text); })
            .slice().sort(function (a, b) { return (Number(b.value) || 0) - (Number(a.value) || 0); });
    }

    function renderCloud(list) {
        var items = list.slice(0, 20);
        if (!items.length) {
            wordsEl.innerHTML = '<p class="t1-list__info">' + esc(cfg.empty || '') + '</p>';
            return;
        }
        var vals = items.map(function (t) { return Number(t.value) || 0; });
        var max = Math.max.apply(null, vals), min = Math.min.apply(null, vals);
        // Największe słowa w środku, mniejsze na zmianę po bokach.
        var ordered = [];
        items.forEach(function (t, i) { if (i % 2) ordered.push(t); else ordered.unshift(t); });
        wordsEl.innerHTML = ordered.map(function (t) {
            var v = Number(t.value) || 0;
            var k = max === min ? 0.6 : (v - min) / (max - min);
            var st = status(t);
            return '<span class="t1-word is-' + st + '" style="--k:' + k.toFixed(2) + '" title="' + esc((legend[st] || st)) + '">' + nb(esc(t.text)) + '</span>';
        }).join(' ');
    }

    function renderRank(list) {
        var items = list.slice(0, 12);
        rankEl.innerHTML = items.map(function (t) {
            var st = status(t);
            var time = timeLabel(t.timeOnList);
            return '<li><span class="t1-rank__t">' + nb(esc(t.text)) + '</span>' +
                '<span class="t1-rank__m"><i class="is-' + st + '">' + ARROWS[st] + ' ' + esc(legend[st] || st) + '</i>' +
                (time ? '<span>' + esc(time) + '</span>' : '') + '</span></li>';
        }).join('');
    }

    function renderSummary() {
        var s = summary && summary.sectors && summary.sectors[current];
        var text = s && (s.pl || '');
        summaryEl.hidden = !text;
        summaryEl.textContent = text ? nb(text) : '';
    }

    function renderUpdated() {
        if (!data || !data.generatedAt) { updatedEl.textContent = ''; return; }
        var dt = new Date(String(data.generatedAt).replace(' ', 'T'));
        if (isNaN(dt.getTime())) return;
        updatedEl.textContent = (cfg.updated || '') + ': ' +
            dt.toLocaleString('pl-PL', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }) + '.';
    }

    function render() {
        if (data === null) return;
        var list = topics();
        renderCloud(list);
        renderRank(list);
        renderSummary();
        renderUpdated();
    }

    function select(tab, focus) {
        current = tab.getAttribute('data-k');
        tabs.forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
        });
        if (panel) panel.setAttribute('aria-labelledby', tab.id);
        if (focus) tab.focus();
        render();
    }

    tabs.forEach(function (tab, i) {
        tab.addEventListener('click', function () { select(tab, false); });
        tab.addEventListener('keydown', function (e) {
            var next = null;
            if (e.key === 'ArrowRight') next = tabs[(i + 1) % tabs.length];
            if (e.key === 'ArrowLeft') next = tabs[(i - 1 + tabs.length) % tabs.length];
            if (next) { e.preventDefault(); select(next, true); }
        });
    });

    fetch(cfg.api, { credentials: 'omit' })
        .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
        .then(function (json) { data = json || {}; })
        .catch(function () { data = {}; })
        .then(render);

    if (cfg.summary) {
        fetch(cfg.summary, { credentials: 'omit' })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (json) { summary = json; render(); })
            .catch(function () {});
    }
})();
