/* ------------------------------------------------ home: languages demo */
/* One page in five languages, its banner drawn again for each. The page
   changes language on its own while it is on screen; a language button
   picks one and stops the turns. */
(function () {
    'use strict';
    var box = document.getElementById('nx-lng');
    if (!box) { return; }
    var T = {
        en: { dir: '', nav1: 'Home', nav2: 'Shop', nav3: 'Events', h: 'Learn with us',
              p: 'Free online sessions for small business owners, every Thursday.', b: 'See all events',
              by: 'Source language', who: 'src', cov: '100 % of the page', w: 100, tag: 'English, as designed' },
        de: { dir: '/de', nav1: 'Start', nav2: 'Shop', nav3: 'Veranstaltungen', h: 'Lernen Sie mit uns',
              p: 'Kostenlose Online-Sitzungen für kleine Unternehmen, jeden Donnerstag.', b: 'Alle Veranstaltungen',
              by: 'Google Cloud Translation', who: 'google', cov: '100 % reviewed', w: 100, tag: 'Drawn again in German' },
        es: { dir: '/es', nav1: 'Inicio', nav2: 'Tienda', nav3: 'Eventos', h: 'Aprenda con nosotros',
              p: 'Sesiones en línea gratuitas para pequeñas empresas, todos los jueves.', b: 'Ver todos los eventos',
              by: 'Pinegrap AI', who: 'ai', cov: '92 % reviewed', w: 92, tag: 'Drawn again in Spanish' },
        fr: { dir: '/fr', nav1: 'Accueil', nav2: 'Boutique', nav3: 'Événements', h: 'Apprenez avec nous',
              p: 'Des sessions en ligne gratuites pour les petites entreprises, chaque jeudi.', b: 'Voir tous les événements',
              by: 'Claude', who: 'claude', cov: '100 % reviewed', w: 100, tag: 'Drawn again in French' },
        tr: { dir: '/tr', nav1: 'Ana sayfa', nav2: 'Mağaza', nav3: 'Etkinlikler', h: 'Bizimle öğrenin',
              p: 'Küçük işletmeler için her perşembe ücretsiz çevrim içi oturumlar.', b: 'Tüm etkinlikler',
              by: 'By hand', who: 'hand', cov: '100 % reviewed', w: 100, tag: 'Drawn again in Turkish' }
    };
    var ORDER = ['en', 'de', 'es', 'fr', 'tr'];
    var buttons = Array.prototype.slice.call(box.querySelectorAll('[data-lang]'));
    var imgs = Array.prototype.slice.call(box.querySelectorAll('.nx-lng-ban img'));
    var who = Array.prototype.slice.call(box.querySelectorAll('[data-who]'));
    var dir = box.querySelector('.nx-lng-dir');
    var bar = box.querySelector('.nx-lng-cov i');
    var body = box.querySelector('.nx-lng-text');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var cur = 0, timer = null, manual = false, seen = false, TURN = 3800;

    function show(i) {
        cur = (i + ORDER.length) % ORDER.length;
        var lang = ORDER[cur], t = T[lang];
        box.classList.add('is-switching');
        setTimeout(function () {
            box.querySelectorAll('[data-t]').forEach(function (el) { el.textContent = t[el.getAttribute('data-t')]; });
            if (body) { body.setAttribute('lang', lang); }
            if (dir) { dir.textContent = t.dir; }
            if (bar) { bar.style.width = t.w + '%'; }
            buttons.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-lang') === lang ? 'true' : 'false'); });
            imgs.forEach(function (im) { im.classList.toggle('is-on', im.getAttribute('data-lang-img') === lang); });
            who.forEach(function (w) { w.classList.toggle('is-on', w.getAttribute('data-who') === t.who); });
            box.classList.remove('is-switching');
            if (!reduce) { box.classList.remove('is-sweep'); void box.offsetWidth; box.classList.add('is-sweep'); }
        }, reduce ? 0 : 260);
    }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    function run() { stop(); if (manual || reduce || !seen) { return; } timer = setInterval(function () { show(cur + 1); }, TURN); }
    buttons.forEach(function (b) {
        b.addEventListener('click', function () { manual = true; stop(); show(ORDER.indexOf(b.getAttribute('data-lang'))); });
    });
    show(0);
    if (reduce) { return; }
    if (!('IntersectionObserver' in window)) { seen = true; run(); return; }
    new IntersectionObserver(function (es) {
        es.forEach(function (e) {
            if (e.isIntersecting) { seen = true; if (!timer) { run(); } } else { stop(); }
        });
    }, { threshold: .4 }).observe(box);
})();
