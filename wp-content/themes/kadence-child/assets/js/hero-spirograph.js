/**
 * Tło hero: spirograf rysowany na żywo w <svg id="spg">.
 * Koło A toczy się wewnątrz pierścienia, koło B wewnątrz A, pióro siedzi na B.
 * Proporcje losowane przy każdym wejściu, więc wzór się nie powtarza.
 * Starsze linie stopniowo blakną i znikają, więc tło nigdy nie zarasta.
 * Animacja zatrzymuje się, gdy hero jest poza ekranem albo karta jest ukryta.
 */
(function () {
    'use strict';
    var svg = document.getElementById('spg');
    if (!svg) return;

    var NS = 'http://www.w3.org/2000/svg', C = 200, R = 188;
    function mk(tag, attrs) {
        var el = document.createElementNS(NS, tag);
        for (var k in attrs) el.setAttribute(k, attrs[k]);
        svg.appendChild(el);
        return el;
    }
    function rnd(a, b) { return a + Math.random() * (b - a); }

    var a = R * rnd(0.48, 0.64), b = a * rnd(0.34, 0.52), d = b * rnd(0.55, 0.95);
    var w2 = rnd(1.3, 2.1) * (Math.random() < 0.5 ? -1 : 1);
    // Ślad dzielony na odcinki: najstarszy prawie niewidoczny, najnowszy najmocniejszy.
    var FADE = 10, trail = [];
    for (var f = 0; f < FADE; f++) {
        trail.push(mk('path', { opacity: (0.01 + 0.17 * Math.pow((f + 1) / FADE, 1.6)).toFixed(3), 'stroke-width': 0.7 }));
    }
    var freshPath = mk('path', { opacity: 0.5, 'stroke-width': 0.9 });
    mk('circle', { cx: C, cy: C, r: R, opacity: 0.35 });
    var A = mk('circle', { r: a, opacity: 0.45 });
    var B = mk('circle', { r: b, opacity: 0.7 });
    var pen = mk('circle', { r: 5, fill: '#538ea6', stroke: 'none' });

    var t = 0, pts = [], MAX = 2600, REC = 600;
    function step(dt) {
        t += dt;
        var ax = C + (R - a) * Math.cos(t), ay = C + (R - a) * Math.sin(t), rotA = -(R - a) / a * t;
        var ph = rotA + w2 * t, bx = ax + (a - b) * Math.cos(ph), by = ay + (a - b) * Math.sin(ph);
        var rotB = rotA - (a - b) / b * (w2 * t);
        return [ax, ay, bx, by, bx + d * Math.cos(rotB), by + d * Math.sin(rotB)];
    }
    function seg(list) {
        var out = '';
        for (var i = 0; i < list.length; i++) out += (i ? 'L' : 'M') + list[i][0].toFixed(1) + ' ' + list[i][1].toFixed(1);
        return out;
    }
    function draw(s) {
        A.setAttribute('cx', s[0]); A.setAttribute('cy', s[1]);
        B.setAttribute('cx', s[2]); B.setAttribute('cy', s[3]);
        pen.setAttribute('cx', s[4]); pen.setAttribute('cy', s[5]);
        var older = Math.max(pts.length - REC, 0), size = Math.ceil(older / FADE);
        for (var k = 0; k < FADE; k++) {
            var from = k * size, to = Math.min(from + size + 1, older + 1);
            trail[k].setAttribute('d', from < to - 1 ? seg(pts.slice(from, to)) : '');
        }
        freshPath.setAttribute('d', seg(pts.slice(-REC)));
    }

    var s, i;
    if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        for (i = 0; i < 1600; i++) { s = step(0.012); pts.push([s[4], s[5]]); }
        draw(s);
        return;
    }

    for (i = 0; i < 1200; i++) { s = step(0.012); pts.push([s[4], s[5]]); }
    draw(s);

    var visible = true, running = false, last = 0, acc = 0;
    function loop(now) {
        if (!visible || document.hidden) { running = false; return; }
        var dt = Math.min(now - last, 100) / 1000;
        last = now; acc += dt;
        if (acc >= 1 / 30) {
            var n = Math.round(acc * 30);
            for (var j = 0; j < n; j++) { s = step(0.0045); pts.push([s[4], s[5]]); }
            if (pts.length > MAX) pts.splice(0, pts.length - MAX);
            draw(s);
            acc = 0;
        }
        requestAnimationFrame(loop);
    }
    function start() {
        if (running || !visible || document.hidden) return;
        running = true; last = performance.now();
        requestAnimationFrame(loop);
    }
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (entries) {
            visible = entries[0].isIntersecting;
            start();
        }).observe(svg);
    }
    document.addEventListener('visibilitychange', start);
    start();
})();
