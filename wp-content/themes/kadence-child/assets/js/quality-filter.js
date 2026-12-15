/**
 * Sekcja „Jak pracuję”: strumień linii (treści) przechodzi przez trzy bramki kontroli jakości.
 * Część linii odpada i blednie, pozostałe wyrównują się w równoległe tory.
 * Animacja działa tylko, gdy canvas jest na ekranie. Przy ograniczeniu ruchu pokazuje jedną klatkę.
 */
(function () {
    'use strict';
    var cv = document.getElementById('t1-filter');
    if (!cv || !cv.getContext) return;

    var g = cv.getContext('2d'), W = cv.width, H = cv.height;
    var DARK = '#425359', ACC = '#538ea6', GREY = '#9aaab0';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var labels = [];
    try { labels = JSON.parse(cv.getAttribute('data-gates') || '[]'); } catch (e) { labels = []; }
    var gates = [0.26, 0.5, 0.74].map(function (x, i) { return { x: W * x, label: labels[i] || '' }; });

    var TOP = 74, BOTTOM = H - 28, LANES = 7, SPEED = 150, P = [];
    function rnd(a, b) { return a + Math.random() * (b - a); }
    function spawn(x) {
        return {
            x: x, y: rnd(TOP + 10, BOTTOM - 10), vy: rnd(-30, 30),
            drop: Math.random() < 0.55 ? Math.floor(Math.random() * 3) : -1,
            dead: 0, lane: TOP + 16 + ((BOTTOM - TOP - 32) / (LANES - 1)) * Math.floor(Math.random() * LANES),
            hist: []
        };
    }
    for (var i = 0; i < 110; i++) P.push(spawn(-Math.random() * W));

    function move(p, dt) {
        p.x += SPEED * dt;
        var passed = 0;
        for (var k = 0; k < 3; k++) if (p.x > gates[k].x) passed++;
        if (p.drop >= 0 && p.x > gates[p.drop].x) {
            p.dead += dt; p.y += 90 * dt * p.dead; p.x -= 110 * dt;
        } else if (passed > 0) {
            p.y += (p.lane - p.y) * Math.min(1, dt * 2.2 * passed);
        } else {
            p.y += p.vy * dt;
            if (p.y < TOP + 10 || p.y > BOTTOM - 10) p.vy *= -1;
            p.vy += rnd(-180, 180) * dt;
        }
        p.hist.push([p.x, p.y]);
        if (p.hist.length > 50) p.hist.shift();
        return p.x > W + 40 || p.dead > 1.6 ? spawn(-rnd(20, 100)) : p;
    }

    function paint() {
        // Na wąskim ekranie canvas jest mocno pomniejszony, więc napisy i linie rosną.
        var k = Math.max(1, Math.min(2.6, W / (cv.clientWidth || W) / 1.4));
        g.clearRect(0, 0, W, H);
        g.textAlign = 'center';
        g.font = Math.round(26 * Math.min(k, 1.25)) + 'px "T1 Newsreader", Georgia, serif';
        gates.forEach(function (gt) {
            g.globalAlpha = 0.35; g.strokeStyle = DARK; g.lineWidth = 1; g.setLineDash([4, 6]);
            g.beginPath(); g.moveTo(gt.x, TOP - 14); g.lineTo(gt.x, BOTTOM + 8); g.stroke();
            g.setLineDash([]);
            g.globalAlpha = 0.8; g.fillStyle = DARK; g.fillText(gt.label, gt.x, 44);
        });
        for (var i = 0; i < P.length; i++) {
            var p = P[i];
            if (p.hist.length < 2) continue;
            var clean = (p.drop < 0 || p.x < gates[p.drop].x) && p.x > gates[2].x;
            g.strokeStyle = clean ? ACC : (p.dead ? GREY : DARK);
            g.lineWidth = (clean ? 2 : 1) * k;
            g.globalAlpha = clean ? 0.85 : (p.dead ? Math.max(0, 0.35 - p.dead * 0.22) : 0.3);
            g.beginPath(); g.moveTo(p.hist[0][0], p.hist[0][1]);
            for (var j = 1; j < p.hist.length; j++) g.lineTo(p.hist[j][0], p.hist[j][1]);
            g.stroke();
        }
        g.globalAlpha = 1;
    }

    var raf = 0, last = 0, running = false;
    function frame(now) {
        var dt = Math.min((now - (last || now)) / 1000, 0.05);
        last = now;
        for (var i = 0; i < P.length; i++) P[i] = move(P[i], dt);
        paint();
        if (running) raf = requestAnimationFrame(frame);
    }
    function start() { if (running) return; running = true; last = 0; raf = requestAnimationFrame(frame); }
    function stop() { running = false; cancelAnimationFrame(raf); }

    // Przewinięcie symulacji, żeby od pierwszej klatki strumień wypełniał kadr.
    for (var s = 0; s < 240; s++) for (var n = 0; n < P.length; n++) P[n] = move(P[n], 1 / 30);
    paint();
    if (reduce) return;

    if ('IntersectionObserver' in window) {
        var onScreen = false;
        new IntersectionObserver(function (es) {
            es.forEach(function (e) { onScreen = e.isIntersecting; if (onScreen && !document.hidden) start(); else stop(); });
        }).observe(cv);
        document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else if (onScreen) start(); });
    } else {
        start();
    }
})();
