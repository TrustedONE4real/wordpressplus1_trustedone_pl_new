/**
 * Strona główna 2026: nagłówek, menu mobilne, trendy branżowe.
 */
(function () {
    'use strict';
    var cfg = window.t1Home || {};
    var L = cfg.labels || {};

    /* Nagłówek: tło po przewinięciu */
    var header = document.querySelector('[data-t1-header]');
    if (header) {
        var onScroll = function () { header.classList.toggle('is-scrolled', window.scrollY > 40); };
        window.addEventListener('scroll', onScroll, { passive: true });
        onScroll();
    }

    /* Menu mobilne */
    var burger = document.querySelector('[data-t1-burger]');
    var nav = document.querySelector('[data-t1-nav]');
    if (burger && nav) {
        var setOpen = function (open) {
            burger.setAttribute('aria-expanded', open ? 'true' : 'false');
            document.body.classList.toggle('t1-menu-open', open);
        };
        burger.addEventListener('click', function () {
            setOpen(burger.getAttribute('aria-expanded') !== 'true');
        });
        nav.addEventListener('click', function (e) {
            if (e.target.closest('a')) setOpen(false);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setOpen(false);
        });
        window.addEventListener('resize', function () {
            if (window.innerWidth > 860) setOpen(false);
        });
    }

    /* Trendy branżowe */
    var root = document.querySelector('[data-t1-trends]');
    if (!root) return;

    var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
    var panel = root.querySelector('[role="tabpanel"]');
    var lists = { media: root.querySelector('[data-t1-list="media"]'), search: root.querySelector('[data-t1-list="search"]') };
    var summaryEl = root.querySelector('[data-t1-summary]');
    var updatedEl = root.querySelector('[data-t1-updated]');
    var perList = Number(cfg.perList || 5);
    var data = { media: null, search: null, summary: null };
    var current = tabs.length ? tabs[0].getAttribute('data-k') : 'biznes';
    var NOISE = /\b(ig|instagram|insta|tt|tiktok|tik tok|reels|stories|story)\b/i;

    function esc(s) {
        return String(s).replace(/[&<>"']/g, function (ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    // Twarde spacje po jednoliterowych słowach i liczbach (bez sierot na końcu wiersza).
    function nb(html) {
        var re = /(^|[\s(„"\u00a0])([aiouwzAIOUWZ])\s+/g;
        return html.replace(re, '$1$2\u00a0').replace(re, '$1$2\u00a0').replace(/(\d)\s+(?=[^\s<])/g, '$1\u00a0');
    }

    function topicsFor(source, key) {
        var d = data[source];
        if (!d || !d.categories || !d.categories[key] || !Array.isArray(d.categories[key].topics)) return [];
        return d.categories[key].topics
            .filter(function (t) { return t && t.text && !NOISE.test(t.text); })
            .slice()
            .sort(function (x, y) { return (Number(y.value) || 0) - (Number(x.value) || 0); })
            .slice(0, perList);
    }

    var ARROWS = { 'new': '↑', rising: '↗', falling: '↘', stable: '→' };

    function renderList(source, key) {
        var el = lists[source];
        if (!el) return;
        if (data[source] === null) return;
        var items = topicsFor(source, key);
        if (!items.length) {
            el.innerHTML = '<li class="t1-list__info">' + esc(L.empty || '') + '</li>';
            return;
        }
        el.innerHTML = items.map(function (t) {
            var st = ARROWS[t.status] ? t.status : 'stable';
            var cls = (st === 'new' || st === 'rising') ? ' class="is-up"' : '';
            return '<li><span>' + nb(esc(t.text)) + '</span><i' + cls + '>' + ARROWS[st] + ' ' + esc(L[st] || st) + '</i></li>';
        }).join('');
    }

    function renderSummary(key) {
        if (!summaryEl) return;
        var s = data.summary && data.summary.sectors && data.summary.sectors[key];
        var text = s && (s[cfg.lang] || s.pl);
        if (text) {
            summaryEl.textContent = nb(text);
            summaryEl.hidden = false;
        } else {
            summaryEl.hidden = true;
        }
    }

    function formatDate(value) {
        if (!value) return '';
        var dt = new Date(String(value).replace(' ', 'T'));
        if (isNaN(dt.getTime())) return '';
        try {
            return dt.toLocaleString(cfg.lang === 'en' ? 'en-GB' : 'pl-PL', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            return '';
        }
    }

    function renderUpdated() {
        if (!updatedEl) return;
        var times = [data.media && data.media.generatedAt, data.search && data.search.generatedAt]
            .filter(Boolean).sort();
        var latest = formatDate(times[times.length - 1]);
        updatedEl.textContent = latest ? (L.updated || '') + ': ' + latest + '.' : '';
    }

    function render() {
        renderList('media', current);
        renderList('search', current);
        renderSummary(current);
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

    function load(source, url) {
        if (!url) { data[source] = {}; return Promise.resolve(); }
        return fetch(url, { credentials: 'omit' })
            .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
            .then(function (json) { data[source] = json || {}; })
            .catch(function () { data[source] = source === 'summary' ? null : {}; })
            .then(render);
    }

    var started = false;
    function start() {
        if (started) return;
        started = true;
        load('media', cfg.media);
        load('search', cfg.search);
        load('summary', cfg.summary);
    }

    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting) { io.disconnect(); start(); }
        }, { rootMargin: '600px 0px' });
        io.observe(root);
    } else {
        start();
    }
})();
