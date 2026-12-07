/* ------------------------------------------- home: looks and palettes */
/* The looks, palettes and ready themes the Visual Page Editor ships
   (includes/fn/design_themes.php: pg_design_looks(), pg_design_palettes()
   with the shades its stylesheets work out, pg_design_theme_pairs()); the
   sample site only imitates them. The ready themes play until a click. */
(function () {
    'use strict';
    var box = document.querySelector('[data-nx-theme]');
    if (!box || box.childElementCount) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    // key, name, family, radius, button radius, shadow, border, heading, weight, capitals
    var LOOKS = [["modern-soft", "Modern Soft", "soft", 12, 10, "soft", 1, "sans", 700, 0], ["modern-sharp", "Modern Sharp", "sharp", 0, 0, "none", 1, "sans", 800, 1], ["minimal", "Minimal", "plain", 6, 5, "none", 1, "sans", 500, 0], ["corporate", "Corporate", "plain", 6, 5, "crisp", 1, "sans", 600, 0], ["elegant", "Elegant", "serif", 2, 0, "none", 1, "serif", 400, 1], ["playful", "Playful", "soft", 20, 99, "glow", 0, "rounded", 800, 0], ["bold", "Brutalist", "sharp", 8, 8, "hard", 2, "sans", 900, 0], ["editorial", "Editorial", "serif", 2, 2, "none", 1, "serif", 800, 0], ["technical", "Technical", "sharp", 0, 0, "crisp", 1, "mono", 600, 1], ["organic", "Organic", "soft", 16, 14, "soft", 0, "rounded", 700, 0], ["luxe", "Luxe", "serif", 4, 0, "deep", 1, "serif", 300, 1], ["glass", "Glass", "soft", 14, 99, "deep", 0, "grotesk", 600, 0], ["display", "Display Headlines", "soft", 20, 99, "soft", 0, "sans", 200, 0], ["precision", "Precision", "sharp", 0, 0, "none", 1, "sans", 300, 1], ["pill", "Pill", "soft", 22, 99, "soft", 0, "sans", 700, 0], ["layered", "Layered", "soft", 18, 14, "deep", 0, "sans", 800, 0], ["paper", "Paper", "serif", 10, 8, "none", 2, "serif", 600, 0]];
    // key, name, tone, primary, secondary, paper, accent, on primary, primary text, secondary text,
    // primary text (dark), secondary text (dark), primary line (dark), secondary line (dark), on accent, on secondary
    var PALS = [["terracotta", "Terracotta", "warm", "#a8492a", "#2f3e46", "#fbf6f0", "#e9c46a", "#ffffff", "#a8492a", "#2f3e46", "#c88c79", "#929a9e", "#b5644a", "#788287", "#1c1d22", "#ffffff"], ["olive", "Olive Grove", "nature", "#5a6b2f", "#3a2e25", "#f8f6ec", "#d9a441", "#ffffff", "#5a6b2f", "#3a2e25", "#919d75", "#9e9994", "#73814e", "#7f7771", "#1c1d22", "#ffffff"], ["ink-sand", "Ink and Sand", "neutral", "#1f2933", "#946026", "#f7f3ea", "#d1495b", "#ffffff", "#1f2933", "#946026", "#999ea2", "#b49067", "#797f85", "#9f703c", "#ffffff", "#ffffff"], ["deep-teal", "Deep Teal", "cool", "#0b5563", "#a84a1a", "#f1f8f8", "#f4b942", "#ffffff", "#0b5563", "#a84a1a", "#76a0a8", "#c88d6f", "#548892", "#b5653c", "#1c1d22", "#ffffff"], ["plum", "Plum", "purple", "#6d2e5b", "#2d3047", "#faf5f8", "#e0a458", "#ffffff", "#6d2e5b", "#2d3047", "#b291a9", "#989aa5", "#996d8c", "#777887", "#1c1d22", "#ffffff"], ["nordic", "Nordic", "cool", "#2e4a62", "#4f6f66", "#f3f7f9", "#e07a5f", "#ffffff", "#2e4a62", "#4f6f66", "#8a9aa7", "#8a9f99", "#6d8091", "#69857d", "#1c1d22", "#ffffff"], ["rosewood", "Rosewood", "warm", "#a23b4a", "#3d405b", "#fdf6f4", "#81b29a", "#ffffff", "#a23b4a", "#3d405b", "#c88a93", "#999ba9", "#b5626e", "#77798c", "#1c1d22", "#ffffff"], ["pine", "Pine", "nature", "#1f5c4a", "#23302b", "#f2f8f4", "#e9b44c", "#ffffff", "#1f5c4a", "#23302b", "#7a9e93", "#939a97", "#578577", "#7b8380", "#1c1d22", "#ffffff"], ["royal", "Royal", "cool", "#3a3fa8", "#111827", "#f5f6fd", "#f2a65a", "#ffffff", "#3a3fa8", "#111827", "#9193ce", "#9b9ea4", "#7579c2", "#7c8088", "#1c1d22", "#ffffff"], ["clay-sky", "Clay and Sky", "warm", "#96553a", "#2f6690", "#faf6f2", "#86bbd8", "#ffffff", "#96553a", "#2f6690", "#b98e7c", "#7c9fb9", "#a66f58", "#4e7da1", "#1c1d22", "#ffffff"], ["warm-mono", "Warm Mono", "neutral", "#262220", "#7a6f66", "#f8f5f1", "#c8553d", "#ffffff", "#262220", "#7a6f66", "#9c9a9a", "#a29a94", "#7d7a79", "#81766e", "#ffffff", "#ffffff"], ["berry", "Berry", "warm", "#b0224f", "#1b3a4b", "#fdf5f7", "#f6ae2d", "#ffffff", "#b0224f", "#1b3a4b", "#d3839c", "#8f9ea7", "#c4597b", "#6b7f8a", "#1c1d22", "#ffffff"], ["classic", "Classic Blue", "cool", "#2563eb", "#475569", "", "", "#ffffff", "#2563eb", "#475569", "#6e97f2", "#929aa6", "#3b73ed", "#75808f", "", "#ffffff"], ["ocean", "Ocean", "cool", "#0f766e", "#1e3a8a", "", "", "#ffffff", "#0f766e", "#1e3a8a", "#5fa49f", "#8998c2", "#338b84", "#6d7fb3", "", "#ffffff"], ["emerald", "Emerald", "nature", "#047857", "#1f2937", "", "", "#ffffff", "#047857", "#1f2937", "#58a58f", "#999ea4", "#2a8c70", "#797f87", "", "#ffffff"], ["forest", "Forest", "nature", "#3f6212", "#78350f", "", "", "#ffffff", "#3f6212", "#78350f", "#8da272", "#b89581", "#658141", "#a17257", "", "#ffffff"], ["sunset", "Sunset", "warm", "#c2410c", "#6b21a8", "", "", "#ffffff", "#c2410c", "#6b21a8", "#d6815d", "#b18ad1", "#c85424", "#9764c2", "", "#ffffff"], ["coral", "Coral", "warm", "#e11d48", "#0f766e", "", "", "#ffffff", "#e11d48", "#0f766e", "#ec718c", "#5fa49f", "#e4345a", "#338b84", "", "#ffffff"], ["lavender", "Lavender", "purple", "#7c3aed", "#be185d", "", "", "#ffffff", "#7c3aed", "#be185d", "#ac83f4", "#db7ea4", "#9058f0", "#ce5286", "", "#ffffff"], ["midnight", "Midnight", "cool", "#1e3a8a", "#b45309", "", "", "#ffffff", "#1e3a8a", "#b45309", "#8998c2", "#cd8d5b", "#6d7fb3", "#bc6422", "", "#ffffff"], ["burgundy", "Burgundy", "warm", "#9f1239", "#57534e", "", "", "#ffffff", "#9f1239", "#57534e", "#cd8397", "#9b9996", "#bc5974", "#817e7a", "", "#ffffff"], ["amber", "Amber", "warm", "#d97706", "#1c1917", "", "", "#111827", "#ae5f05", "#1c1917", "#e4a051", "#989695", "#d97706", "#82817f", "", "#ffffff"], ["sky", "Sky", "cool", "#0369a1", "#4338ca", "", "", "#ffffff", "#0369a1", "#4338ca", "#60a1c4", "#9690e1", "#2980af", "#726ad7", "", "#ffffff"], ["fuchsia", "Fuchsia", "purple", "#a21caf", "#312e81", "", "", "#ffffff", "#a21caf", "#312e81", "#cb80d2", "#9a99c1", "#b955c3", "#7977ad", "", "#ffffff"], ["graphite", "Graphite", "neutral", "#18181b", "#71717a", "", "", "#ffffff", "#18181b", "#71717a", "#969697", "#9c9ca2", "#808082", "#787881", "", "#ffffff"], ["aurora", "Northern Lights", "cool", "#4f46e5", "#0e7490", "", "", "#ffffff", "#4f46e5", "#0e7490", "#9691f0", "#5fa3b5", "#726bea", "#26829b", "", "#ffffff"], ["cobalt", "Cobalt", "cool", "#0047ab", "#0f172a", "", "", "#ffffff", "#0047ab", "#0f172a", "#799ed3", "#9a9ea6", "#4d7ec4", "#7b7f8a", "", "#ffffff"], ["crimson", "Crimson", "warm", "#b91c1c", "#1f2937", "", "", "#ffffff", "#b91c1c", "#1f2937", "#d88080", "#999ea4", "#cb5555", "#797f87", "", "#ffffff"], ["sage", "Sage", "nature", "#4a6b53", "#9a3412", "", "", "#ffffff", "#4a6b53", "#9a3412", "#879d8d", "#c68d7a", "#65816d", "#b3674d", "", "#ffffff"], ["cocoa", "Cocoa", "warm", "#6f4e37", "#0f766e", "", "", "#ffffff", "#6f4e37", "#0f766e", "#a99688", "#5fa49f", "#937a69", "#338b84", "", "#ffffff"], ["steel", "Steel", "cool", "#3e5c76", "#0f766e", "", "", "#ffffff", "#3e5c76", "#0f766e", "#8c9ead", "#5fa49f", "#657d91", "#338b84", "", "#ffffff"], ["onyx", "Onyx", "neutral", "#0b0b0f", "#0062ff", "", "", "#ffffff", "#0b0b0f", "#0062ff", "#99999a", "#5597ff", "#79797b", "#1a72ff", "", "#ffffff"], ["silver", "Silver", "neutral", "#c4c8d0", "#16171c", "", "", "#111827", "#6c6e72", "#16171c", "#d6d9de", "#9d9ea0", "#c4c8d0", "#7f7f82", "", "#ffffff"], ["electric", "Electric Blue", "cool", "#0062ff", "#a1a6b0", "", "", "#ffffff", "#0062ff", "#71747b", "#5597ff", "#bdc1c8", "#1a72ff", "#a1a6b0", "", "#111827"]];
    var PAIRS = [["modern-soft", "classic"], ["organic", "pine"], ["display", "onyx"], ["luxe", "plum"], ["bold", "amber"], ["minimal", "nordic"], ["elegant", "terracotta"], ["editorial", "ink-sand"], ["technical", "graphite"], ["playful", "coral"], ["corporate", "steel"], ["glass", "aurora"]];
    var FAMS = [["soft", "Soft"], ["sharp", "Sharp"], ["serif", "Classic"], ["plain", "Plain"]];
    var TONES = [["warm", "Warm"], ["nature", "Nature"], ["cool", "Cool"], ["purple", "Purple"], ["neutral", "Neutral"]];
    var SHADOW = {
        none: 'none',
        soft: '0 .5rem 1.5rem rgb(0 0 0 / .08)',
        crisp: '0 1px 2px rgb(0 0 0 / .14), 0 2px 6px rgb(0 0 0 / .06)',
        glow: '0 .6rem 1.6rem color-mix(in srgb, var(--t-primary) 35%, transparent)',
        hard: '4px 4px 0 currentColor',
        deep: '0 1.4rem 2.6rem -0.8rem rgb(0 0 0 / .35)'
    };
    var FONT = {
        sans: 'inherit',
        serif: 'Georgia, "Times New Roman", serif',
        rounded: 'ui-rounded, "Nunito", "Varela Round", "Arial Rounded MT Bold", system-ui, sans-serif',
        mono: 'ui-monospace, "SFMono-Regular", Menlo, Consolas, monospace',
        grotesk: '"Helvetica Neue", Helvetica, Arial, sans-serif'
    };
    function find(list, key) { for (var i = 0; i < list.length; i++) { if (list[i][0] === key) { return list[i]; } } return list[0]; }
    function el(tag, cls, html) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (html != null) { e.innerHTML = html; } return e; }

    var state = { look: PAIRS[0][0], pal: PAIRS[0][1], dark: false, pair: 0 };

    var view = el('div', 'nx-th-view');
    var mock = el('div', 'nx-th-mock');
    var bar = el('div', 'nx-th-bar', '<i></i><i></i><i></i><em>harbourandco.com</em><span class="nx-th-mode" role="group" aria-label="Colour mode"><button type="button" data-mode="light"><i class="bi bi-sun"></i>Light</button><button type="button" data-mode="dark"><i class="bi bi-moon-stars"></i>Dark</button></span>');
    var site = el('div', 'nx-th-site');
    site.setAttribute('aria-label', 'A sample site in the chosen look and palette');
    site.innerHTML = '<div class="nx-th-nav"><strong>Harbour &amp; Co.</strong><span>Shop</span><span>Journal</span><span>About</span><b class="nx-th-btn is-sm">Order now</b></div>' +
        '<div class="nx-th-hero"><div><p class="nx-th-eyebrow">Roasted every week</p><h3>Small-batch coffee, from the harbour to your cup</h3><p>Single-origin beans, roasted in small batches and sent out within two days.</p>' +
        '<div class="nx-th-acts"><b class="nx-th-btn">Shop the beans</b><b class="nx-th-btn is-outline">Our story</b></div></div><div class="nx-th-art"><span class="nx-th-mark">New roast</span></div></div>' +
        '<div class="nx-th-cards"><div class="nx-th-card"><span class="nx-th-mark">−20%</span><i></i><strong>Ethiopia Guji</strong><span>250 g · $14.00</span><b class="nx-th-btn is-sm">Add to cart</b></div>' +
        '<div class="nx-th-card"><i></i><strong>Colombia Huila</strong><span>250 g · $12.50</span><b class="nx-th-btn is-sm">Add to cart</b></div>' +
        '<div class="nx-th-card"><i></i><strong>House Espresso</strong><span>500 g · $21.00</span><b class="nx-th-btn is-sm">Add to cart</b></div></div>' +
        '<div class="nx-th-news"><b>The roast calendar, once a month</b><u>you@example.com</u><b class="nx-th-btn is-sm">Sign up</b></div>';
    mock.appendChild(bar);
    mock.appendChild(site);
    view.appendChild(mock);
    var now = el('p', 'nx-th-now');
    view.appendChild(now);

    var ctl = el('div', 'nx-th-ctl');
    ctl.appendChild(el('p', 'nx-th-lbl', 'Ready themes<span>' + PAIRS.length + '</span>'));
    var pairsBox = el('div', 'nx-th-pairs');
    pairsBox.setAttribute('role', 'radiogroup');
    pairsBox.setAttribute('aria-label', 'Ready themes');
    PAIRS.forEach(function (pr, i) {
        var l = find(LOOKS, pr[0]), p = find(PALS, pr[1]);
        var b = el('button', 'nx-th-pair', '<i class="nx-th-thumb"><b></b><u></u><em></em><s></s></i><span>' + l[1] + '</span><small>' + p[1] + '</small>');
        b.type = 'button';
        b.setAttribute('role', 'radio');
        b.dataset.i = i;
        b.style.cssText = '--p:' + p[3] + ';--s:' + p[4] + ';--pa:' + (p[5] || '#fff') + ';--ac:' + (p[6] || 'transparent') + ';--r:' + Math.min(l[3], 10) + 'px;--br:' + Math.min(l[4], 99) + 'px';
        b.addEventListener('click', function () { stop(); state.look = pr[0]; state.pal = pr[1]; apply(); });
        pairsBox.appendChild(b);
    });
    ctl.appendChild(pairsBox);

    ctl.appendChild(el('p', 'nx-th-lbl', 'Looks<span>' + LOOKS.length + '</span>'));
    FAMS.forEach(function (f) {
        var g = el('div', 'nx-th-group', '<small>' + f[1] + '</small>');
        var chips = el('div', 'nx-th-chips');
        chips.setAttribute('role', 'radiogroup');
        chips.setAttribute('aria-label', f[1] + ' looks');
        LOOKS.forEach(function (l) {
            if (l[2] !== f[0]) { return; }
            var b = el('button', 'nx-th-look', l[1]);
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.dataset.key = l[0];
            b.style.fontFamily = FONT[l[7]] || 'inherit';
            b.style.fontWeight = Math.max(400, Math.min(l[8], 700));
            b.addEventListener('click', function () { stop(); state.look = l[0]; apply(); });
            chips.appendChild(b);
        });
        g.appendChild(chips);
        ctl.appendChild(g);
    });

    ctl.appendChild(el('p', 'nx-th-lbl', 'Palettes<span>' + PALS.length + '</span>'));
    TONES.forEach(function (t) {
        var g = el('div', 'nx-th-group', '<small>' + t[1] + '</small>');
        var chips = el('div', 'nx-th-chips');
        chips.setAttribute('role', 'radiogroup');
        chips.setAttribute('aria-label', t[1] + ' palettes');
        PALS.forEach(function (p) {
            if (p[2] !== t[0]) { return; }
            var b = el('button', 'nx-th-sw' + (p[5] ? ' has-paper' : ''));
            b.type = 'button';
            b.setAttribute('role', 'radio');
            b.dataset.key = p[0];
            b.title = p[1];
            b.setAttribute('aria-label', p[1]);
            b.style.cssText = '--p:' + p[3] + ';--s:' + p[4] + (p[5] ? ';--pa:' + p[5] + ';--ac:' + p[6] : '');
            b.addEventListener('click', function () { stop(); state.pal = p[0]; apply(); });
            chips.appendChild(b);
        });
        g.appendChild(chips);
        ctl.appendChild(g);
    });
    ctl.appendChild(el('p', 'nx-th-own', 'Twelve palettes also bring a paper and an accent colour. <b>Make your own look</b> from fonts, corners, buttons, shadows and spacing, or start from <b>your own colours</b>.'));

    box.appendChild(view);
    box.appendChild(ctl);

    var modeBtns = bar.querySelectorAll('[data-mode]');
    Array.prototype.forEach.call(modeBtns, function (b) {
        b.addEventListener('click', function () { state.dark = b.getAttribute('data-mode') === 'dark'; apply(); });
    });

    function apply() {
        var l = find(LOOKS, state.look), p = find(PALS, state.pal), s = site.style, d = state.dark;
        s.setProperty('--t-radius', l[3] + 'px');
        s.setProperty('--t-btn-radius', l[4] + 'px');
        s.setProperty('--t-shadow', SHADOW[l[5]] || 'none');
        s.setProperty('--t-btn-shadow', l[5] === 'hard' ? '3px 3px 0 currentColor' : (l[5] === 'glow' ? SHADOW.glow : 'none'));
        s.setProperty('--t-border', l[6] + 'px');
        s.setProperty('--t-font', FONT[l[7]] || 'inherit');
        s.setProperty('--t-weight', l[8]);
        s.setProperty('--t-caps', l[9] ? 'uppercase' : 'none');
        s.setProperty('--t-tracking', l[9] ? '.06em' : '0');
        s.setProperty('--t-primary', p[3]);
        s.setProperty('--t-secondary', p[4]);
        s.setProperty('--t-on-primary', p[7]);
        s.setProperty('--t-pfg', d ? p[10] : p[8]);
        s.setProperty('--t-sfg', d ? p[11] : p[9]);
        s.setProperty('--t-sline', d ? p[13] : p[9]);
        s.setProperty('--t-accent', p[6] || (d ? p[11] : p[4]));
        s.setProperty('--t-on-accent', p[6] ? p[14] : p[15]);
        if (p[5] && !d) { s.setProperty('--t-paper', p[5]); } else { s.removeProperty('--t-paper'); }
        site.classList.toggle('is-dark', d);
        Array.prototype.forEach.call(modeBtns, function (b) { b.setAttribute('aria-pressed', (b.getAttribute('data-mode') === 'dark') === d ? 'true' : 'false'); });
        Array.prototype.forEach.call(ctl.querySelectorAll('.nx-th-look'), function (b) { b.setAttribute('aria-checked', b.dataset.key === state.look ? 'true' : 'false'); });
        Array.prototype.forEach.call(ctl.querySelectorAll('.nx-th-sw'), function (b) { b.setAttribute('aria-checked', b.dataset.key === state.pal ? 'true' : 'false'); });
        Array.prototype.forEach.call(pairsBox.children, function (b) {
            var pr = PAIRS[+b.dataset.i];
            b.setAttribute('aria-checked', pr[0] === state.look && pr[1] === state.pal ? 'true' : 'false');
        });
        now.innerHTML = '<span><b>' + l[1] + '</b> look · <b>' + p[1] + '</b> palette · ' + (d ? 'dark' : 'light') + '</span><span>' + LOOKS.length + ' × ' + PALS.length + ' = ' + (LOOKS.length * PALS.length) + ' pairs, each in light and dark</span>';
    }

    var timer = 0, playing = !reduce;
    function step() { state.pair = (state.pair + 1) % PAIRS.length; state.look = PAIRS[state.pair][0]; state.pal = PAIRS[state.pair][1]; apply(); }
    function stop() { playing = false; window.clearInterval(timer); }
    function run(on) {
        window.clearInterval(timer);
        if (on && playing) { timer = window.setInterval(step, 3200); }
    }
    apply();
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (es) { es.forEach(function (e) { run(e.isIntersecting); }); }, { threshold: 0.25 }).observe(box);
    }
})();
