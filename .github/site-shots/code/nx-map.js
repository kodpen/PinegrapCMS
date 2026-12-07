/* ------------------------------------------- home: sales on a world map */
/* The dashboard's Sales map card on the world map the software ships. The
   figure box walks the best countries, an order pings where it comes from,
   and pointing at a country shows its own figures. Sample data. */
(function () {
    'use strict';
    var box = document.querySelector('[data-nx-map]');
    if (!box || box.childElementCount) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var src = box.getAttribute('data-src') || '/pinegrap/assets/maps/world-countries.svg';

    // code: name, sales, orders, map x, map y, a city for the order feed
    var D = {
        US: ['United States', 40576, 512, 449, 253, 'Denver'], GB: ['United Kingdom', 17133, 221, 985, 171, 'Leeds'],
        DE: ['Germany', 16636, 204, 1057, 186, 'Hamburg'], CA: ['Canada', 14500, 176, 436, 148, 'Toronto'],
        AU: ['Australia', 9928, 121, 1746, 625, 'Melbourne'], FR: ['France', 8410, 102, 1013, 212, 'Lyon'],
        NL: ['Netherlands', 6220, 81, 1030, 180, 'Utrecht'], ES: ['Spain', 5120, 66, 980, 248, 'Valencia'],
        IT: ['Italy', 4890, 61, 1067, 230, 'Milan'], SE: ['Sweden', 3960, 48, 1092, 119, 'Gothenburg'],
        JP: ['Japan', 3400, 37, 1760, 273, 'Osaka'], BR: ['Brazil', 2900, 35, 705, 541, 'São Paulo'],
        MX: ['Mexico', 2300, 29, 430, 342, 'Monterrey'], IE: ['Ireland', 2100, 27, 955, 174, 'Cork'],
        CH: ['Switzerland', 2050, 22, 1045, 211, 'Basel'], TR: ['Türkiye', 1900, 24, 1197, 256, 'Izmir'],
        PL: ['Poland', 1700, 23, 1107, 180, 'Kraków'], NO: ['Norway', 1500, 17, 1080, 109, 'Bergen'],
        DK: ['Denmark', 1420, 18, 1052, 157, 'Aarhus'], BE: ['Belgium', 1380, 17, 1026, 189, 'Ghent'],
        KR: ['South Korea', 1300, 14, 1710, 270, 'Busan'], AT: ['Austria', 1200, 15, 1079, 206, 'Graz'],
        NZ: ['New Zealand', 1100, 13, 1947, 731, 'Wellington'], IN: ['India', 980, 16, 1442, 347, 'Pune'],
        AE: ['United Arab Emirates', 900, 9, 1301, 342, 'Dubai'], ZA: ['South Africa', 760, 10, 1140, 645, 'Cape Town'],
        PT: ['Portugal', 600, 8, 955, 252, 'Porto'], FI: ['Finland', 560, 7, 1146, 110, 'Tampere'], CZ: ['Czechia', 540, 7, 1085, 194, 'Brno']
    };
    var codes = Object.keys(D).sort(function (a, b) { return D[b][1] - D[a][1]; });
    var total = 0, orders = 0;
    codes.forEach(function (c) { total += D[c][1]; orders += D[c][2]; });
    function money(n, cents) { return '$' + n.toLocaleString('en-US', { minimumFractionDigits: cents ? 2 : 0, maximumFractionDigits: cents ? 2 : 0 }); }

    box.innerHTML = '<div class="nx-map-top"><div><b>Sales map</b><span>Last 30 days · ' + orders.toLocaleString('en-US') + ' orders · ' + money(total) + '</span></div>' +
        '<div class="nx-map-key">Few <i style="--c:var(--m1)"></i><i style="--c:var(--m2)"></i><i style="--c:var(--m3)"></i><i style="--c:var(--m4)"></i> Many</div></div>' +
        '<div class="nx-map-stage"><div class="nx-map-fig"></div></div><div class="nx-map-feed" aria-hidden="true"></div>';
    var stage = box.querySelector('.nx-map-stage'), fig = box.querySelector('.nx-map-fig'), feed = box.querySelector('.nx-map-feed');
    var svg = null, paths = {}, cur = -1, held = null, tCycle = 0, tPing = 0;

    function select(code) {
        if (!svg) { return; }
        Object.keys(paths).forEach(function (c) { paths[c].classList.toggle('is-sel', c === code); });
        var d = D[code];
        fig.innerHTML = '<b>' + d[0] + '</b><span>' + money(d[1]) + ' · ' + d[2] + ' orders · ' + Math.round(d[1] * 100 / total) + '% of sales</span>';
        fig.style.left = (d[3] / 20) + '%';
        fig.style.top = (d[4] / 7.974) + '%';
        fig.classList.add('is-in');
    }
    function next() {
        if (held) { return; }
        cur = (cur + 1) % 8;
        select(codes[cur]);
    }
    function ping() {
        if (!svg) { return; }
        var r = Math.random() * total, i = 0;
        while (i < codes.length - 1 && (r -= D[codes[i]][1]) > 0) { i++; }
        var c = codes[i], d = D[c];
        var p = document.createElement('span');
        p.className = 'nx-ping';
        p.style.left = ((d[3] + (Math.random() - 0.5) * 14) / 20) + '%';
        p.style.top = ((d[4] + (Math.random() - 0.5) * 10) / 7.974) + '%';
        stage.appendChild(p);
        window.setTimeout(function () { p.remove(); }, 2600);
        var amount = Math.round((40 + Math.random() * 260) * 100) / 100;
        var chip = document.createElement('span');
        chip.innerHTML = '<i class="bi bi-bag-check"></i>' + money(amount, true) + ' · ' + d[5] + ', ' + d[0];
        feed.insertBefore(chip, feed.firstChild);
        while (feed.children.length > 4) { feed.removeChild(feed.lastChild); }
    }
    function run(on) {
        box.classList.toggle('is-run', on);
        window.clearInterval(tCycle); window.clearInterval(tPing);
        if (!on || !svg) { return; }
        if (reduce) { select(codes[0]); return; }
        next();
        tCycle = window.setInterval(next, 2800);
        ping();
        tPing = window.setInterval(ping, 1300);
    }

    fetch(src).then(function (r) { return r.ok ? r.text() : Promise.reject(r.status); }).then(function (t) {
        var i = t.indexOf('<svg');
        if (i < 0) { return; }
        stage.insertAdjacentHTML('afterbegin', t.slice(i));
        svg = stage.querySelector('svg');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        codes.forEach(function (c, n) {
            var p = svg.getElementById ? svg.getElementById(c) : svg.querySelector('#' + c);
            if (!p) { return; }
            paths[c] = p;
            p.setAttribute('class', 'nx-m' + (4 - Math.floor(n * 4 / codes.length)));
        });
        svg.addEventListener('pointerover', function (e) {
            var c = e.target && e.target.id;
            if (D[c]) { held = c; select(c); }
        });
        svg.addEventListener('pointerleave', function () { held = null; });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (es) { es.forEach(function (e) { run(e.isIntersecting); }); }, { threshold: 0.3 }).observe(box);
        } else {
            run(true);
        }
    }).catch(function () { box.style.display = 'none'; });
})();
