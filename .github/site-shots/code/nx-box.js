/* ------------------------------------------- home: what comes in the box */
/* Each tile's scene is drawn here, so the page holds only the words. A scene
   runs while it is on screen (.is-run) and rests otherwise. */
(function () {
    'use strict';
    var scenes = document.querySelectorAll('[data-nx-vis]');
    if (!scenes.length) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function el(tag, cls, html) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (html != null) { e.innerHTML = html; }
        return e;
    }
    function win(url, extra) {
        var w = el('div', 'nx-win');
        var top = el('div', 'nx-win-top', '<i></i><i></i><i></i><em>' + url + '</em>' + (extra || ''));
        w.appendChild(top);
        return w;
    }

    /* 1. a picture in five languages */
    var LANGS = [
        ['en', 'EN', 'New sound', 'Studio headphones, now $89', 'Shop now'],
        ['de', 'DE', 'Neuer Klang', 'Studio-Kopfhörer, jetzt 89 $', 'Jetzt kaufen'],
        ['tr', 'TR', 'Yeni ses', 'Stüdyo kulaklık, şimdi 89 $', 'Hemen al'],
        ['es', 'ES', 'Nuevo sonido', 'Auriculares de estudio, ahora 89 $', 'Comprar'],
        ['ja', 'JA', '新しいサウンド', 'スタジオヘッドホン、今なら89ドル', '今すぐ購入']
    ];
    function canvas(box) {
        var w = win('yoursite.com/<b>en</b>/studio-headphones');
        var body = el('div', 'nx-cv-body');
        body.appendChild(el('div', 'nx-cv-tools', '<i class="bi bi-cursor"></i><i class="bi bi-image"></i><i class="bi bi-fonts is-on"></i><i class="bi bi-vector-pen"></i><i class="bi bi-magic"></i><i class="bi bi-play-circle"></i>'));
        var stage = el('div', 'nx-cv-stage');
        var art = el('div', 'nx-cv-art');
        var h = el('div', 'nx-cv-l nx-cv-h'), s = el('div', 'nx-cv-l nx-cv-s'), b = el('div', 'nx-cv-l nx-cv-b');
        s.style.setProperty('--rd', '.12s'); b.style.setProperty('--rd', '.24s');
        art.appendChild(h); art.appendChild(s); art.appendChild(b); art.appendChild(el('div', 'nx-cv-sel'));
        stage.appendChild(art);
        body.appendChild(stage);
        var side = el('div', 'nx-cv-side', '<small>Layers</small>' +
            '<div class="nx-cv-layer is-text"><i class="bi bi-type"></i>Headline</div>' +
            '<div class="nx-cv-layer is-text"><i class="bi bi-type"></i>Offer</div>' +
            '<div class="nx-cv-layer is-text"><i class="bi bi-type"></i>Button</div>' +
            '<div class="nx-cv-layer"><i class="bi bi-image"></i>Headphones</div>' +
            '<div class="nx-cv-layer"><i class="bi bi-square"></i>Background</div>');
        body.appendChild(side);
        w.appendChild(body);
        var bar = el('div', 'nx-cv-langs', '<span><i class="bi bi-translate"></i>Picture language</span>');
        bar.setAttribute('role', 'group');
        bar.setAttribute('aria-label', 'Show the picture in another language');
        var buttons = LANGS.map(function (L, i) {
            var btn = el('button', '', L[1]);
            btn.type = 'button';
            btn.setAttribute('aria-pressed', i === 0 ? 'true' : 'false');
            btn.setAttribute('lang', L[0]);
            btn.addEventListener('click', function () { auto = false; show(i); });
            bar.appendChild(btn);
            return btn;
        });
        w.appendChild(bar);
        box.appendChild(w);
        var path = w.querySelector('.nx-win-top em b');
        var layers = side.querySelectorAll('.is-text');
        var cur = 0, auto = !reduce;
        function show(i) {
            cur = i;
            var L = LANGS[i];
            h.textContent = L[2]; s.textContent = L[3]; b.textContent = L[4];
            art.setAttribute('lang', L[0]);
            path.textContent = L[0];
            buttons.forEach(function (x, k) { x.setAttribute('aria-pressed', k === i ? 'true' : 'false'); });
            [h, s, b].forEach(function (x) { x.classList.remove('is-redraw'); void x.offsetWidth; x.classList.add('is-redraw'); });
            Array.prototype.forEach.call(layers, function (x) { x.classList.remove('is-flash'); void x.offsetWidth; x.classList.add('is-flash'); });
        }
        show(0);
        box._tick = function () { if (auto) { show((cur + 1) % LANGS.length); } };
        box._every = 2600;
    }

    /* 2. the canvas and the code */
    function code(box) {
        var w = win('Page Design Studio · Home', '<div class="nx-code-tabs"><span>Canvas</span><span class="is-on">HTML</span><span>CSS</span><span>JS</span></div>');
        var body = el('div', 'nx-code-body');
        body.appendChild(el('div', 'nx-code-page',
            '<div class="nx-np-nav">Clay Studio<i></i></div>' +
            '<div class="nx-np-hero"><b>Handmade ceramics</b><span>Thrown, glazed and fired in our own kiln.</span><em>Shop the kiln</em></div>' +
            '<div class="nx-np-row"><i></i><i></i></div>'));
        var L = [
            '<span class="nx-tk-t">&lt;section</span> <span class="nx-tk-a">class</span>=<span class="nx-tk-s">"hero<span class="nx-type"> fade-up</span><span class="nx-caret"></span>"</span><span class="nx-tk-t">&gt;</span>',
            '  <span class="nx-tk-t">&lt;h1&gt;</span>Handmade ceramics<span class="nx-tk-t">&lt;/h1&gt;</span>',
            '  <span class="nx-tk-t">&lt;p&gt;</span>Thrown, glazed and fired',
            '     in our own kiln.<span class="nx-tk-t">&lt;/p&gt;</span>',
            '  <span class="nx-tk-t">&lt;a</span> <span class="nx-tk-a">class</span>=<span class="nx-tk-s">"btn"</span> <span class="nx-tk-a">href</span>=<span class="nx-tk-s">"/shop"</span><span class="nx-tk-t">&gt;</span>',
            '    Shop the kiln<span class="nx-tk-t">&lt;/a&gt;</span>',
            '<span class="nx-tk-t">&lt;/section&gt;</span>',
            '<span class="nx-tk-t">&lt;section</span> <span class="nx-tk-a">class</span>=<span class="nx-tk-s">"grid"</span><span class="nx-tk-t">&gt;</span>',
            '  <span class="nx-tk-t">&lt;img</span> <span class="nx-tk-a">src</span>=<span class="nx-tk-s">"/mug.webp"</span> <span class="nx-tk-a">alt</span>=<span class="nx-tk-s">"Mug"</span><span class="nx-tk-t">&gt;</span>',
            '  <span class="nx-tk-t">&lt;img</span> <span class="nx-tk-a">src</span>=<span class="nx-tk-s">"/bowl.webp"</span> <span class="nx-tk-a">alt</span>=<span class="nx-tk-s">"Bowl"</span><span class="nx-tk-t">&gt;</span>',
            '<span class="nx-tk-t">&lt;/section&gt;</span>'
        ];
        var src = el('div', 'nx-code-src');
        L.forEach(function (line, i) {
            var d = el('div', i === 0 ? 'is-cur' : '', line);
            d.setAttribute('data-n', i + 1);
            src.appendChild(d);
        });
        body.appendChild(src);
        w.appendChild(body);
        box.appendChild(w);
    }

    /* 3. one order, start to finish */
    function store(box) {
        var o = el('div', 'nx-ord');
        o.innerHTML =
            '<div class="nx-ord-head"><i class="bi bi-bag-check"></i><div><b>Order #1042</b><small>Lucas M. · Denver</small></div><strong>$214.00</strong></div>' +
            '<ol class="nx-steps">' +
            '<li style="--sd:0s"><i class="bi bi-check-lg"></i><div><b>Paid with Stripe</b><small>Card, 3-D Secure</small></div></li>' +
            '<li style="--sd:1.4s"><i class="bi bi-check-lg"></i><div><b>Invoice issued by itself</b><small>INV-0312, e-mailed to the customer</small></div></li>' +
            '<li style="--sd:2.8s"><i class="bi bi-check-lg"></i><div><b>Label printed</b><small>UPS through Shippo, pickup booked</small></div></li>' +
            '<li style="--sd:4.2s"><i class="bi bi-check-lg"></i><div><b>Stock taken out</b><small>Main warehouse, 2 left</small></div></li>' +
            '</ol>';
        box.appendChild(o);
    }

    /* 4. a flow: the arrows are drawn between the boxes where they stand */
    function flow(box) {
        var f = el('div', 'nx-fl');
        var NS = 'http://www.w3.org/2000/svg';
        var svg = document.createElementNS(NS, 'svg');
        svg.setAttribute('aria-hidden', 'true');
        f.appendChild(svg);
        function node(cls, style, icon, small, big) {
            var n = el('div', 'nx-fl-n ' + cls, '<i class="bi ' + icon + '"></i><div><small>' + small + '</small><b>' + big + '</b></div>');
            n.setAttribute('style', style);
            f.appendChild(n);
            return n;
        }
        var a = node('', 'left:50%;top:4%;transform:translateX(-50%);--c:#34d399;--nd:0s', 'bi-table', 'WHEN A ROW IS ADDED', 'Quote requests');
        var b = node('', 'left:50%;top:38%;transform:translateX(-50%);--c:#a78bfa;--nd:1.3s', 'bi-stars', 'PINEGRAP AI', 'Sort the request');
        var c = node('', 'left:0;bottom:4%;--c:#6ea8fe;--nd:2.7s', 'bi-bell', 'LET PEOPLE KNOW', 'Sales team');
        var d = node('', 'right:0;bottom:4%;--c:#f5b54a;--nd:4.1s', 'bi-check2-square', 'OPEN A TASK', 'Call back');
        var o1 = el('span', 'nx-fl-o', 'Urgent'), o2 = el('span', 'nx-fl-o', 'This week');
        f.appendChild(o1); f.appendChild(o2);
        box.appendChild(f);
        var links = [[a, b, '0s', null], [b, c, '1.5s', o1], [b, d, '2.9s', o2]];
        function draw() {
            var r = f.getBoundingClientRect();
            if (!r.width) { return; }
            svg.setAttribute('viewBox', '0 0 ' + r.width + ' ' + r.height);
            svg.innerHTML = '';
            links.forEach(function (L) {
                var p = L[0].getBoundingClientRect(), q = L[1].getBoundingClientRect();
                var x1 = p.left + p.width / 2 - r.left, y1 = p.bottom - r.top;
                var x2 = q.left + q.width / 2 - r.left, y2 = q.top - r.top;
                var m = (y1 + y2) / 2;
                var dd = 'M' + x1 + ' ' + y1 + ' C ' + x1 + ' ' + m + ', ' + x2 + ' ' + m + ', ' + x2 + ' ' + y2;
                var base = document.createElementNS(NS, 'path'); base.setAttribute('d', dd); svg.appendChild(base);
                var run = document.createElementNS(NS, 'path'); run.setAttribute('d', dd); run.setAttribute('class', 'nx-run'); run.setAttribute('pathLength', '100'); run.style.setProperty('--pd', L[2]); svg.appendChild(run);
                if (L[3]) { L[3].style.left = ((x1 + x2) / 2) + 'px'; L[3].style.top = m + 'px'; }
            });
        }
        draw();
        box._draw = draw;
        window.addEventListener('resize', draw, { passive: true });
        window.addEventListener('load', draw);
    }

    /* 5. the AI hub */
    function ai(box) {
        var chips = [
            ['Claude', 50, 9, '#d97757', ''],
            ['ChatGPT', 88, 30, '#10a37f', ''],
            ['GitHub', 90, 72, '#8b949e', 'bi-github'],
            ['Notion', 50, 92, '#e5e7eb', ''],
            ['Linear', 11, 72, '#5e6ad2', ''],
            ['DeepWiki', 12, 30, '#38bdf8', '']
        ];
        var h = el('div', 'nx-hub');
        var svg = '<svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">';
        chips.forEach(function (c, i) {
            svg += '<line x1="' + c[1] + '" y1="' + c[2] + '" x2="50" y2="50" vector-effect="non-scaling-stroke"/>';
            svg += '<line class="nx-run" style="--pd:' + (i * 0.6).toFixed(1) + 's" x1="' + c[1] + '" y1="' + c[2] + '" x2="50" y2="50" vector-effect="non-scaling-stroke" pathLength="300"/>';
        });
        svg += '</svg>';
        h.innerHTML = svg + '<div class="nx-hub-core"><img src="/brand-pinegrap-mascot.svg" alt="" width="64" height="64"></div>';
        chips.forEach(function (c) {
            var chip = el('span', 'nx-hub-chip', (c[4] ? '<i class="bi ' + c[4] + '"></i>' : '') + c[0]);
            chip.style.left = c[1] + '%';
            chip.style.top = c[2] + '%';
            chip.style.setProperty('--dot', c[3]);
            h.appendChild(chip);
        });
        box.appendChild(h);
    }

    var make = { canvas: canvas, code: code, store: store, flow: flow, ai: ai };
    var timers = [];
    Array.prototype.forEach.call(scenes, function (box) {
        var kind = box.getAttribute('data-nx-vis');
        if (!make[kind] || box.childElementCount) { return; }
        make[kind](box);
    });

    function run(box, on) {
        box.classList.toggle('is-run', on);
        if (on && box._draw) { box._draw(); }
        if (!box._tick) { return; }
        window.clearInterval(box._timer);
        if (on && !reduce) { box._timer = window.setInterval(box._tick, box._every || 3000); }
    }
    if ('IntersectionObserver' in window) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { run(e.target, e.isIntersecting); });
        }, { threshold: 0.2 });
        Array.prototype.forEach.call(scenes, function (box) { io.observe(box); });
    } else {
        Array.prototype.forEach.call(scenes, function (box) { run(box, true); });
    }
})();
