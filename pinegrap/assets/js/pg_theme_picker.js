/**
 * Pinegrap - Enterprise Website Platform
 *
 * The theme picker (window.PGThemePicker): ready themes first (a look and a
 * colour palette worn together by one press), then the looks and the
 * palettes one by one under a fold, each card a small page drawn in the
 * look and the palette. One script for the installer's Design step, the New
 * design window and the designer; it uses no jQuery and nothing of the
 * panel or the editor.
 *
 * PGThemePicker.mount(host, options) draws the picker into host:
 *   catalog        pg_design_theme_catalog(): looks, palettes, customLooks,
 *                  customPalettes, families, tones, emptyPlaces, bootstrap,
 *                  bootstrapDark, pairs
 *   templatePairs  the template's pairs in order ([] or none: no first group)
 *   look, palette  the worn keys ('' is "No theme" and "Bootstrap")
 *   width          'wide', 'column' or 'drawer'
 *   open           whether the fold starts open
 *   own            whether "Yours" and the two dashed tiles show
 *   head           false leaves the head out (a host drawing its own)
 *   mode           'light' or 'dark', the cards' colours at the start
 *   templateLimit  how many of the template's pairs show (6 wide, 4 else)
 *   first          a card of the host's drawn first among the ready themes,
 *                  {look, palette, name, icon} (the New design window's
 *                  "Each template in its own theme"); it takes one of the
 *                  six places, and a press on it is a 'theme' pick
 *   cardsOnly      true draws the template's cards alone: no group line,
 *                  no other ready themes, no fold (the installer's block)
 *   texts          the words, already translated by the host
 * It answers with events on host, and writes nothing of the host's:
 *   pg-theme-picker-pick  detail {look, palette, kind: 'theme'|'look'|'palette'}
 *   pg-theme-picker-new   detail {kind: 'look'|'palette'} (a dashed tile)
 *   pg-theme-picker-mode  detail {mode}
 * The returned object: set(look, palette), mode(m), update(options),
 * destroy(), element.
 *
 * PGThemePicker.page(preview, colors, opts) is a card's small page as HTML;
 * PGThemePicker.pure holds the list helpers the tests run under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    // The `preview` row of "No theme" (twin of pg_design_plain_look_preview()).
    var PLAIN_PREVIEW = { radius: 6, btn_radius: 6, shadow: 'none', border: 1, heading: 'sans', weight: 500, caps: false };

    var FONTS = {
        sans:    'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif',
        serif:   '"Iowan Old Style", "Palatino Linotype", Palatino, Georgia, serif',
        rounded: '"Nunito", ui-rounded, "SF Pro Rounded", system-ui, sans-serif',
        mono:    'ui-monospace, SFMono-Regular, Menlo, Consolas, monospace',
        grotesk: '"Space Grotesk", "Archivo", "Helvetica Neue", Helvetica, Arial, sans-serif'
    };

    // The grey a look card is drawn in, whatever the palette.
    var NEUTRAL = {
        light: { primary: '#495057', secondary: '#868e96', accent: '#ced4da', paper: '#ffffff' },
        dark:  { primary: '#ced4da', secondary: '#868e96', accent: '#495057', paper: '#212529', dark: true }
    };

    var DEFAULT_TEXTS = {
        theme: 'Theme',
        light: 'Light',
        dark: 'Dark',
        madeFor: 'Made for this template',
        otherReady: 'Other ready themes',
        showAll: 'Show all {n}',
        fold: 'Choose the look and the colours one by one',
        foldCount: '{looks} looks, {palettes} palettes',
        look: 'Look',
        lookHint: 'corners, shadows, lines and type',
        palette: 'Colour palette',
        all: 'All',
        yours: 'Yours',
        search: 'Search palettes',
        noMatch: 'No palette matches',
        clearSearch: 'Clear the search',
        noLook: 'No theme',
        noLookDescription: 'Plain Bootstrap, as it comes.',
        noPalette: 'Bootstrap',
        newLook: 'Make your own look',
        newPalette: 'Your own colours',
        families: 'Look families',
        tones: 'Palette tones'
    };

    // ── Small helpers ─────────────────────────────────────────────────────

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function own(o, k) {
        return !!o && Object.prototype.hasOwnProperty.call(o, k);
    }

    function list(v) {
        return Array.isArray(v) ? v : [];
    }

    // Lower case without accents, Turkish dotted and dotless i alike, for
    // the palette search.
    function fold(s) {
        s = String(s == null ? '' : s).replace(/İ/g, 'i').replace(/I/g, 'i').replace(/ı/g, 'i').toLowerCase();
        if (s.normalize) s = s.normalize('NFD').replace(/[̀-ͯ]/g, '');
        return s.replace(/\s+/g, ' ').trim();
    }

    // The text on a colour: white unless dark text reads better (the rule of
    // pg_design_palette_css() for amber-like colours).
    function onColor(hex) {
        var m = /^#?([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i.exec(hex || '');
        if (!m) return '#fff';
        var lum = function (v) { v = parseInt(v, 16) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); };
        var L = 0.2126 * lum(m[1]) + 0.7152 * lum(m[2]) + 0.0722 * lum(m[3]);
        var cw = 1.05 / (L + 0.05), ci = (L + 0.05) / (0.0116 + 0.05);
        return (cw >= 4.5 || cw >= ci) ? '#fff' : '#111827';
    }

    function fill(text, vars) {
        return String(text).replace(/\{(\w+)\}/g, function (all, k) { return own(vars, k) ? String(vars[k]) : all; });
    }

    // ── The catalogue as lists (pure) ─────────────────────────────────────

    function findLook(cat, key) {
        if (key === '') return { key: '', name: null, family: (cat.emptyPlaces && cat.emptyPlaces.family) || 'plain', preview: PLAIN_PREVIEW, empty: true };
        var hit = null;
        list(cat.looks).some(function (l) { if (l.key === key) { hit = l; return true; } return false; });
        if (hit) return hit;
        list(cat.customLooks).some(function (l) { if (l.key === key) { hit = l; return true; } return false; });
        if (!hit) return null;
        var base = null;
        list(cat.looks).some(function (l) { if (l.key === hit.base) { base = l; return true; } return false; });
        return { key: hit.key, name: hit.name, family: 'yours', custom: true, description: base ? base.name : '', preview: base ? base.preview : PLAIN_PREVIEW };
    }

    function findPalette(cat, key) {
        var bs = cat.bootstrap || { primary: '#0d6efd', secondary: '#6c757d' };
        if (key === '') {
            return { key: '', name: null, tone: (cat.emptyPlaces && cat.emptyPlaces.tone) || 'cool', primary: bs.primary, secondary: bs.secondary,
                     paper: '', accent: '', dark: cat.bootstrapDark || null, empty: true };
        }
        var hit = null;
        list(cat.palettes).some(function (p) { if (p.key === key) { hit = p; return true; } return false; });
        if (hit) return hit;
        list(cat.customPalettes).some(function (p) { if (p.key === key) { hit = p; return true; } return false; });
        if (!hit) return null;
        return { key: hit.key, name: hit.name, tone: 'yours', custom: true, primary: hit.primary, secondary: hit.secondary, paper: '', accent: '', dark: hit.dark || null };
    }

    function pairKnown(cat, p) {
        return !!p && typeof p.look === 'string' && typeof p.palette === 'string' && !!findLook(cat, p.look) && !!findPalette(cat, p.palette);
    }

    function samePair(a, b) {
        return a.look === b.look && a.palette === b.palette;
    }

    // The template's pairs the picker shows: known ones, no pair twice, at
    // most limit.
    function templatePairs(cat, pairs, limit) {
        var out = [];
        list(pairs).forEach(function (p) {
            if (out.length >= limit || !pairKnown(cat, p)) return;
            if (out.some(function (q) { return samePair(p, q); })) return;
            out.push({ look: p.look, palette: p.palette });
        });
        return out;
    }

    // The ready pairs in the catalogue's order, less those the template's
    // group already shows.
    function otherPairs(cat, shown) {
        return list(cat.pairs).filter(function (p) {
            return pairKnown(cat, p) && !list(shown).some(function (q) { return samePair(p, q); });
        }).map(function (p) { return { look: p.look, palette: p.palette }; });
    }

    // Every look in chip order: the catalogue's looks, "No theme" last of
    // its family's, then one's own.
    function allLooks(cat) {
        var out = list(cat.looks).map(function (l) { return findLook(cat, l.key); });
        var place = (cat.emptyPlaces && cat.emptyPlaces.family) || 'plain';
        var at = -1;
        out.forEach(function (l, i) { if (l.family === place) at = i; });
        out.splice(at + 1 || out.length, 0, findLook(cat, ''));
        list(cat.customLooks).forEach(function (l) { out.push(findLook(cat, l.key)); });
        return out;
    }

    function allPalettes(cat) {
        var out = list(cat.palettes).map(function (p) { return findPalette(cat, p.key); });
        var place = (cat.emptyPlaces && cat.emptyPlaces.tone) || 'cool';
        var at = -1;
        out.forEach(function (p, i) { if (p.tone === place) at = i; });
        out.splice(at + 1 || out.length, 0, findPalette(cat, ''));
        list(cat.customPalettes).forEach(function (p) { out.push(findPalette(cat, p.key)); });
        return out;
    }

    // The looks of a family chip ('all', a family key or 'yours'), in the
    // catalogue's order. Without ownItems one's own are left out.
    function looksOf(cat, family, ownItems) {
        return allLooks(cat).filter(function (l) {
            if (l.custom && !ownItems) return false;
            if (family === 'all' || !family) return !l.custom;
            return l.family === family;
        });
    }

    function palettesOf(cat, tone, ownItems) {
        return allPalettes(cat).filter(function (p) {
            if (p.custom && !ownItems) return false;
            if (tone === 'all' || !tone) return !p.custom;
            return p.tone === tone;
        });
    }

    // The palettes a search finds: every tone, one's own too, by name.
    // An empty search answers null (the chip decides then).
    function searchPalettes(cat, query, names, ownItems) {
        var q = fold(query);
        if (!q) return null;
        return allPalettes(cat).filter(function (p) {
            if (p.custom && !ownItems) return false;
            var name = p.empty ? (names && names.noPalette) || DEFAULT_TEXTS.noPalette : p.name;
            return fold(name).indexOf(q) >= 0;
        });
    }

    // The chips with their counts: "All", the families or tones in order,
    // "Yours" when there is one.
    function chips(cat, kind, ownItems) {
        var items = kind === 'look' ? allLooks(cat) : allPalettes(cat);
        var keyOf = kind === 'look' ? 'family' : 'tone';
        var out = [{ key: 'all', count: items.filter(function (i) { return !i.custom; }).length }];
        list(kind === 'look' ? cat.families : cat.tones).forEach(function (c) {
            out.push({ key: c.key, name: c.name, count: items.filter(function (i) { return i[keyOf] === c.key; }).length });
        });
        var mine = items.filter(function (i) { return i.custom; }).length;
        if (ownItems && mine) out.push({ key: 'yours', count: mine });
        return out;
    }

    // "Terracotta · Elegant": the palette's name, then the look's.
    function pairName(cat, look, palette, texts) {
        texts = texts || DEFAULT_TEXTS;
        var l = findLook(cat, look), p = findPalette(cat, palette);
        var ln = l ? (l.empty ? texts.noLook : l.name) : look;
        var pn = p ? (p.empty ? texts.noPalette : p.name) : palette;
        return pn + ' · ' + ln;
    }

    // The colours a card is drawn in: the palette's four, or its dark ones.
    function paletteColors(p, mode) {
        if (!p) p = { primary: '#0d6efd', secondary: '#6c757d', paper: '', accent: '' };
        if (mode === 'dark') {
            var d = p.dark || {};
            return { primary: d.primary || p.primary, secondary: d.secondary || p.secondary, paper: d.paper || '#212529',
                     accent: d.accent || '', dark: true };
        }
        return { primary: p.primary, secondary: p.secondary, paper: p.paper || '', accent: p.accent || '', dark: false };
    }

    // ── A card's small page ───────────────────────────────────────────────

    // A menu line, a heading in the look's type, two text lines, a filled
    // and an outlined button in the look's corner, a card in the look's
    // corner, line and shadow with an accent square. opts.aa draws the large
    // "Aa" of a look card; opts.button a label on the filled button.
    function page(pv, colors, opts) {
        pv = pv || PLAIN_PREVIEW;
        colors = colors || {};
        opts = opts || {};
        var dark = !!colors.dark;
        var p = colors.primary || '#0d6efd', s = colors.secondary || '#6c757d';
        var a = colors.accent || s;
        var bg = colors.paper || (dark ? '#212529' : '#ffffff');
        var shadows = {
            none:  'none',
            soft:  '0 4px 10px -3px rgba(16,24,40,.18)',
            crisp: '0 1px 3px rgba(0,0,0,.18)',
            glow:  '0 6px 14px -6px ' + p,
            hard:  '3px 3px 0 0 ' + (dark ? '#000' : '#111'),
            deep:  '0 8px 16px -6px rgba(0,0,0,.35)'
        };
        var num = function (v, def) { v = parseInt(v, 10); return isNaN(v) ? def : v; };
        var r = Math.min(Math.max(0, num(pv.radius, 0)), 14), br = Math.min(Math.max(0, num(pv.btn_radius, 0)), 99);
        var bw = Math.min(3, Math.max(0, num(pv.border, 1)));
        var line = pv.shadow === 'hard' ? (dark ? '#000' : '#111') : (dark ? 'rgba(255,255,255,.16)' : 'rgba(0,0,0,.14)');
        var style = '--pgtp-pg-bg:' + bg + ';--pgtp-pg-ink:' + (dark ? '#e9ecef' : '#212529') + ';' +
                    '--pgtp-pg-mute:' + (dark ? 'rgba(255,255,255,.22)' : 'rgba(0,0,0,.12)') + ';' +
                    '--pgtp-pg-card:' + (dark ? '#2b3035' : '#ffffff') + ';' +
                    '--pgtp-pg-p:' + p + ';--pgtp-pg-s:' + s + ';--pgtp-pg-a:' + a + ';--pgtp-pg-on:' + onColor(p) + ';' +
                    '--pgtp-pg-r:' + r + 'px;--pgtp-pg-br:' + br + 'px;--pgtp-pg-sh:' + (own(shadows, pv.shadow) ? shadows[pv.shadow] : 'none') + ';' +
                    '--pgtp-pg-bw:' + bw + 'px;--pgtp-pg-bc:' + line + ';' +
                    '--pgtp-pg-hf:' + (own(FONTS, pv.heading) ? FONTS[pv.heading] : FONTS.sans) + ';' +
                    '--pgtp-pg-hw:' + Math.min(900, Math.max(100, num(pv.weight, 500))) + ';--pgtp-pg-tt:' + (pv.caps ? 'uppercase' : 'none');
        return '<span class="pgtp-page' + (opts.aa ? ' pgtp-page-aa' : '') + '" style="' + esc(style) + '" aria-hidden="true"><span class="pgtp-page-in">' +
                   '<span class="pgtp-page-menu"><i class="pgtp-page-logo"></i><i></i><i></i><i></i></span>' +
                   '<span class="pgtp-page-body">' +
                       '<span class="pgtp-page-main">' +
                           '<span class="pgtp-page-h">Aa</span>' +
                           '<span class="pgtp-page-line"></span><span class="pgtp-page-line pgtp-page-line-s"></span>' +
                           '<span class="pgtp-page-btns"><span class="pgtp-page-btn">' + esc(opts.button || '') + '</span><span class="pgtp-page-btn pgtp-page-btn-o"></span></span>' +
                       '</span>' +
                       '<span class="pgtp-page-card"><i class="pgtp-page-mark"></i><span class="pgtp-page-line"></span><span class="pgtp-page-line pgtp-page-line-s"></span></span>' +
                   '</span>' +
               '</span></span>';
    }

    // The ready themes shown before "Show all": six places, one of them
    // the host's first card when it has one; all of them once opened.
    function readyShown(others, more, hasFirst) {
        var all = list(others);
        return more ? all : all.slice(0, hasFirst ? 5 : 6);
    }

    var pure = {
        fold: fold,
        readyShown: readyShown,
        onColor: onColor,
        findLook: findLook,
        findPalette: findPalette,
        templatePairs: templatePairs,
        otherPairs: otherPairs,
        looksOf: looksOf,
        palettesOf: palettesOf,
        searchPalettes: searchPalettes,
        chips: chips,
        pairName: pairName,
        paletteColors: paletteColors
    };

    // ── The picker ────────────────────────────────────────────────────────

    var uid = 0;

    function mount(host, options) {
        if (!host || !host.ownerDocument) return null;
        var doc = host.ownerDocument;
        var id = 'pgtp' + (++uid);
        var o = {}, t = {};
        var st = { look: '', palette: '', mode: 'light', open: false, family: 'all', tone: 'all', query: '', more: false };

        function setOptions(opts) {
            o = opts || {};
            o.catalog = o.catalog || {};
            o.width = ['wide', 'column', 'drawer'].indexOf(o.width) >= 0 ? o.width : 'wide';
            t = {};
            Object.keys(DEFAULT_TEXTS).forEach(function (k) { t[k] = (o.texts && typeof o.texts[k] === 'string') ? o.texts[k] : DEFAULT_TEXTS[k]; });
        }

        setOptions(options);
        st.look = typeof o.look === 'string' ? o.look : '';
        st.palette = typeof o.palette === 'string' ? o.palette : '';
        st.mode = o.mode === 'dark' ? 'dark' : 'light';
        st.open = !!o.open;
        // One's own look or palette worn: its chip "Yours" is the chosen one.
        if (o.own && /^file-/.test(st.look)) st.family = 'yours';
        if (o.own && /^file-/.test(st.palette)) st.tone = 'yours';

        var el = doc.createElement('div');
        el.className = 'pgtp pgtp-w-' + o.width;
        el.id = id;
        host.innerHTML = '';
        host.appendChild(el);

        function emit(name, detail) {
            var ev;
            if (typeof root.CustomEvent === 'function') {
                ev = new root.CustomEvent(name, { bubbles: true, detail: detail });
            } else {
                ev = doc.createEvent('CustomEvent');
                ev.initCustomEvent(name, true, false, detail);
            }
            host.dispatchEvent(ev);
        }

        function chipName(kind, c) {
            if (c.key === 'all') return t.all;
            if (c.key === 'yours') return t.yours;
            return c.name;
        }

        function cardHead(strong, quiet, on) {
            return '<span class="pgtp-name"><strong>' + esc(strong) + '</strong>' + (quiet ? '<span class="pgtp-quiet">' + esc(quiet) + '</span>' : '') +
                   (on ? '<span class="bi bi-check-circle-fill pgtp-tick" aria-hidden="true"></span>' : '') + '</span>';
        }

        function pairCard(pair, small) {
            var cat = o.catalog;
            var l = findLook(cat, pair.look), p = findPalette(cat, pair.palette);
            var on = pair.look === st.look && pair.palette === st.palette;
            return '<button type="button" class="pgtp-card' + (small ? ' pgtp-card-sm' : '') + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + on + '"' +
                       ' data-pgtp-look="' + esc(pair.look) + '" data-pgtp-palette="' + esc(pair.palette) + '" aria-label="' + esc(pairName(cat, pair.look, pair.palette, t)) + '">' +
                       '<span class="pgtp-pic">' + page(l.preview, paletteColors(p, st.mode)) + '</span>' +
                       cardHead(p.empty ? t.noPalette : p.name, l.empty ? t.noLook : l.name, on) +
                   '</button>';
        }

        // The host's first card: its icon in place of a small page.
        function firstCard() {
            var f = o.first;
            var on = f.look === st.look && f.palette === st.palette;
            return '<button type="button" class="pgtp-card pgtp-card-sm pgtp-card-first' + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + on + '"' +
                       ' data-pgtp-look="' + esc(f.look) + '" data-pgtp-palette="' + esc(f.palette) + '" aria-label="' + esc(f.name) + '">' +
                       '<span class="pgtp-pic pgtp-pic-icon" aria-hidden="true"><span class="bi ' + esc(f.icon || 'bi-stars') + '"></span></span>' +
                       cardHead(f.name, '', on) +
                   '</button>';
        }

        function lookCard(l) {
            var on = l.key === st.look;
            return '<button type="button" class="pgtp-card pgtp-card-look' + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + on + '" data-pgtp-look="' + esc(l.key) + '">' +
                       '<span class="pgtp-pic">' + page(l.preview, NEUTRAL[st.mode === 'dark' ? 'dark' : 'light'], { aa: true }) + '</span>' +
                       cardHead(l.empty ? t.noLook : l.name, '', on) +
                   '</button>';
        }

        function paletteCard(p) {
            var on = p.key === st.palette;
            var c = paletteColors(p, st.mode);
            var cols = [c.primary, c.secondary].concat(c.accent ? [c.accent] : [], (p.paper || st.mode === 'dark') && c.paper ? [c.paper] : []);
            return '<button type="button" class="pgtp-card pgtp-card-pal' + (on ? ' is-on' : '') + '" role="radio" aria-checked="' + on + '" data-pgtp-palette="' + esc(p.key) + '">' +
                       '<span class="pgtp-strip" aria-hidden="true">' + cols.map(function (col, i) {
                           return '<i' + (i === 0 ? ' class="pgtp-strip-main"' : '') + ' style="background:' + esc(col) + '"></i>';
                       }).join('') + '</span>' +
                       cardHead(p.empty ? t.noPalette : p.name, '', on) +
                   '</button>';
        }

        function newTile(kind) {
            return '<button type="button" class="pgtp-card pgtp-new" data-pgtp-new="' + kind + '">' +
                       '<span class="bi ' + (kind === 'look' ? 'bi-sliders' : 'bi-plus-lg') + '" aria-hidden="true"></span>' +
                       '<span class="pgtp-name"><strong>' + esc(kind === 'look' ? t.newLook : t.newPalette) + '</strong></span>' +
                   '</button>';
        }

        function group(cls, label, cards) {
            return '<div class="pgtp-grid ' + cls + '" role="radiogroup" aria-label="' + esc(label) + '">' + cards + '</div>';
        }

        function chipRow(kind, current) {
            var label = kind === 'look' ? t.families : t.tones;
            return '<span class="pgtp-seg" role="tablist" aria-label="' + esc(label) + '">' + chips(o.catalog, kind, !!o.own).map(function (c) {
                var on = c.key === current;
                return '<button type="button" class="pgtp-seg-item" role="tab" aria-selected="' + on + '" tabindex="' + (on ? '0' : '-1') + '"' +
                           ' aria-controls="' + id + '-' + kind + 's" data-pgtp-chip="' + kind + '" data-key="' + esc(c.key) + '">' +
                           esc(chipName(kind, c)) + ' <span class="pgtp-seg-count">' + c.count + '</span></button>';
            }).join('') + '</span>';
        }

        function draw() {
            var cat = o.catalog;
            var h = '';
            if (o.head !== false) {
                h += '<div class="pgtp-head">' +
                         '<span class="pgtp-tile" aria-hidden="true"><span class="bi bi-palette2"></span></span>' +
                         '<span class="pgtp-head-text"><span class="pgtp-title">' + esc(t.theme) + '</span>' +
                         '<span class="pgtp-worn" data-pgtp-worn>' + esc(pairName(cat, st.look, st.palette, t)) + '</span></span>' +
                         '<span class="pgtp-seg pgtp-mode" role="group" aria-label="' + esc(t.light + ' / ' + t.dark) + '">' +
                             '<button type="button" class="pgtp-seg-item" aria-pressed="' + (st.mode === 'light') + '" data-pgtp-mode="light"><span class="bi bi-sun" aria-hidden="true"></span>' + esc(t.light) + '</button>' +
                             '<button type="button" class="pgtp-seg-item" aria-pressed="' + (st.mode === 'dark') + '" data-pgtp-mode="dark"><span class="bi bi-moon" aria-hidden="true"></span>' + esc(t.dark) + '</button>' +
                         '</span>' +
                     '</div>';
            }

            var limit = typeof o.templateLimit === 'number' ? o.templateLimit : (o.width === 'wide' ? 6 : 4);
            var mine = templatePairs(cat, o.templatePairs, limit);
            if (mine.length) {
                h += (o.cardsOnly ? '' : '<div class="pgtp-group"><span class="bi bi-stars" aria-hidden="true"></span>' + esc(t.madeFor) + '</div>') +
                     group('pgtp-grid-tpl', t.madeFor, mine.map(function (pr) { return pairCard(pr, false); }).join(''));
            }
            var others = o.cardsOnly ? [] : otherPairs(cat, mine);
            var first = !o.cardsOnly && !!(o.first && typeof o.first.look === 'string' && typeof o.first.palette === 'string');
            if (others.length || first) {
                var shown = readyShown(others, st.more, first);
                h += '<div class="pgtp-group">' + esc(t.otherReady) +
                     (others.length > shown.length ? '<button type="button" class="pgtp-link" data-pgtp-more>' + esc(fill(t.showAll, { n: list(cat.pairs).length })) + '</button>' : '') +
                     '</div>' +
                     group('pgtp-grid-ready', t.otherReady, (first ? firstCard() : '') + shown.map(function (pr) { return pairCard(pr, true); }).join(''));
            }

            // The fold's count is what the "All" chips count: "No theme"
            // and "Bootstrap" included, one's own left out.
            if (!o.cardsOnly) h += '<button type="button" class="pgtp-fold" aria-expanded="' + st.open + '" aria-controls="' + id + '-fold">' +
                     '<span class="bi bi-chevron-right pgtp-chev" aria-hidden="true"></span>' +
                     '<span class="pgtp-fold-text">' + esc(t.fold) + '</span>' +
                     '<span class="pgtp-quiet">' + esc(fill(t.foldCount, { looks: chips(cat, 'look', false)[0].count, palettes: chips(cat, 'palette', false)[0].count })) + '</span>' +
                 '</button>';
            if (!o.cardsOnly) h += '<div class="pgtp-fold-body" id="' + id + '-fold"' + (st.open ? '' : ' hidden') + '>';
            if (st.open && !o.cardsOnly) {
                // Look
                var looks = looksOf(cat, st.family, !!o.own);
                var worn = findLook(cat, st.look);
                h += '<div class="pgtp-sec-head"><span class="pgtp-sec-title">' + esc(t.look) + '</span><span class="pgtp-quiet">' + esc(t.lookHint) + '</span>' +
                     chipRow('look', st.family) + '</div>';
                h += '<div class="pgtp-grid pgtp-grid-looks" role="radiogroup" id="' + id + '-looks" aria-label="' + esc(t.look) + '">' +
                     looks.map(lookCard).join('') + (o.own ? newTile('look') : '') + '</div>';
                if (worn) {
                    h += '<p class="pgtp-about"><strong>' + esc(worn.empty ? t.noLook : worn.name) + '</strong> ' +
                         esc(worn.empty ? t.noLookDescription : (worn.description || '')) + '</p>';
                }
                // Colour palette
                var found = searchPalettes(cat, st.query, t, !!o.own);
                var pals = found || palettesOf(cat, st.tone, !!o.own);
                h += '<div class="pgtp-sec-head"><span class="pgtp-sec-title">' + esc(t.palette) + '</span>' + chipRow('palette', st.tone) +
                     '<span class="pgtp-search"><span class="bi bi-search" aria-hidden="true"></span>' +
                     '<input type="search" class="pgtp-search-input" data-pgtp-search placeholder="' + esc(t.search) + '" aria-label="' + esc(t.search) + '" value="' + esc(st.query) + '"></span></div>';
                if (found && !found.length) {
                    h += '<div class="pgtp-empty" id="' + id + '-palettes"><span>' + esc(t.noMatch) + '</span>' +
                         '<button type="button" class="pgtp-button" data-pgtp-clear>' + esc(t.clearSearch) + '</button></div>';
                } else {
                    h += '<div class="pgtp-grid pgtp-grid-pals" role="radiogroup" id="' + id + '-palettes" aria-label="' + esc(t.palette) + '">' +
                         pals.map(paletteCard).join('') + (o.own && !found ? newTile('palette') : '') + '</div>';
                }
            }
            if (!o.cardsOnly) h += '</div>';
            el.innerHTML = h;
            el.className = 'pgtp pgtp-w-' + o.width + (st.mode === 'dark' ? ' pgtp-cards-dark' : '');
            // One card of each radio group takes the Tab key: the worn one,
            // else the first.
            Array.prototype.forEach.call(el.querySelectorAll('[role="radiogroup"]'), function (g) {
                var cards = g.querySelectorAll('[role="radio"]');
                var on = g.querySelector('[role="radio"][aria-checked="true"]') || cards[0];
                Array.prototype.forEach.call(cards, function (c) { c.tabIndex = c === on ? 0 : -1; });
            });
        }

        // Redraws, then puts the focus back on the element it was on.
        function redraw(focusSel) {
            var a = doc.activeElement;
            var sel = focusSel || null;
            if (!sel && a && el.contains(a)) {
                if (a.hasAttribute('data-pgtp-search')) sel = '[data-pgtp-search]';
                else if (a.hasAttribute('data-pgtp-chip')) sel = '[data-pgtp-chip="' + a.getAttribute('data-pgtp-chip') + '"][aria-selected="true"]';
                else if (a.hasAttribute('data-pgtp-mode')) sel = '[data-pgtp-mode="' + a.getAttribute('data-pgtp-mode') + '"]';
                else if (a.hasAttribute('data-pgtp-new')) sel = '[data-pgtp-new="' + a.getAttribute('data-pgtp-new') + '"]';
                else if (a.getAttribute('role') === 'radio') {
                    var g = a.closest('[role="radiogroup"]');
                    sel = (g && g.id ? '#' + g.id + ' ' : (g ? '.' + g.className.split(' ').pop() + ' ' : '')) + '[role="radio"][tabindex="0"]';
                } else if (a.classList.contains('pgtp-fold')) sel = '.pgtp-fold';
            }
            var caret = (a && a.hasAttribute && a.hasAttribute('data-pgtp-search')) ? a.selectionStart : null;
            draw();
            if (!sel) return;
            var n = el.querySelector(sel);
            if (n) {
                n.focus();
                if (caret !== null && n.setSelectionRange) n.setSelectionRange(caret, caret);
            }
        }

        // One's own look or palette the host has just worn (a builder's
        // save in the designer's drawer) shows only under "Yours": that
        // chip is chosen, so the worn card is in sight.
        function showOwn(look, palette) {
            if (!o.own) return;
            if (look !== st.look && /^file-/.test(look)) st.family = 'yours';
            if (palette !== st.palette && /^file-/.test(palette)) { st.tone = 'yours'; st.query = ''; }
        }

        function pick(look, palette, kind) {
            st.look = look;
            st.palette = palette;
            redraw();
            emit('pg-theme-picker-pick', { look: look, palette: palette, kind: kind });
        }

        function onClick(e) {
            var b = e.target.closest ? e.target.closest('button') : null;
            if (!b || !el.contains(b)) return;
            if (b.hasAttribute('data-pgtp-mode')) {
                var m = b.getAttribute('data-pgtp-mode');
                if (m !== st.mode) { st.mode = m; redraw(); emit('pg-theme-picker-mode', { mode: m }); }
            } else if (b.hasAttribute('data-pgtp-more')) {
                st.more = true;
                redraw('.pgtp-grid-ready [role="radio"]:nth-child(7)');
            } else if (b.classList.contains('pgtp-fold')) {
                st.open = !st.open;
                redraw('.pgtp-fold');
            } else if (b.hasAttribute('data-pgtp-chip')) {
                chipSelect(b);
            } else if (b.hasAttribute('data-pgtp-clear')) {
                st.query = '';
                redraw('[data-pgtp-search]');
            } else if (b.hasAttribute('data-pgtp-new')) {
                emit('pg-theme-picker-new', { kind: b.getAttribute('data-pgtp-new') });
            } else if (b.getAttribute('role') === 'radio') {
                var hasLook = b.hasAttribute('data-pgtp-look'), hasPal = b.hasAttribute('data-pgtp-palette');
                var look = hasLook ? b.getAttribute('data-pgtp-look') : st.look;
                var pal = hasPal ? b.getAttribute('data-pgtp-palette') : st.palette;
                if (b.getAttribute('aria-checked') === 'true') return;
                pick(look, pal, hasLook && hasPal ? 'theme' : (hasLook ? 'look' : 'palette'));
            }
        }

        function chipSelect(b) {
            var kind = b.getAttribute('data-pgtp-chip'), key = b.getAttribute('data-key');
            if (kind === 'look') st.family = key; else { st.tone = key; st.query = ''; }
            redraw('[data-pgtp-chip="' + kind + '"][data-key="' + key + '"]');
        }

        function onKey(e) {
            var b = e.target;
            if (!b || !b.getAttribute) return;
            var k = e.key;
            var dir = (k === 'ArrowRight' || k === 'ArrowDown') ? 1 : ((k === 'ArrowLeft' || k === 'ArrowUp') ? -1 : 0);
            var rtl = root.getComputedStyle && root.getComputedStyle(el).direction === 'rtl';
            if (rtl && (k === 'ArrowRight' || k === 'ArrowLeft')) dir = -dir;
            if (b.getAttribute('role') === 'radio') {
                var g = b.closest('[role="radiogroup"]');
                var cards = g ? Array.prototype.slice.call(g.querySelectorAll('[role="radio"]')) : [];
                var i = cards.indexOf(b), to = -1;
                if (dir) to = (i + dir + cards.length) % cards.length;
                else if (k === 'Home') to = 0;
                else if (k === 'End') to = cards.length - 1;
                if (to >= 0 && cards[to]) {
                    // The arrows move; Space or Enter picks.
                    e.preventDefault();
                    cards.forEach(function (c) { c.tabIndex = -1; });
                    cards[to].tabIndex = 0;
                    cards[to].focus();
                }
            } else if (b.getAttribute('role') === 'tab' && b.hasAttribute('data-pgtp-chip')) {
                var tabs = Array.prototype.slice.call(b.parentNode.querySelectorAll('[role="tab"]'));
                var j = tabs.indexOf(b), tj = -1;
                if (dir) tj = (j + dir + tabs.length) % tabs.length;
                else if (k === 'Home') tj = 0;
                else if (k === 'End') tj = tabs.length - 1;
                if (tj >= 0) {
                    e.preventDefault();
                    chipSelect(tabs[tj]);
                }
            } else if (b.hasAttribute('data-pgtp-search') && k === 'Escape' && st.query) {
                e.preventDefault();
                st.query = '';
                redraw('[data-pgtp-search]');
            }
        }

        function onInput(e) {
            if (!e.target.hasAttribute || !e.target.hasAttribute('data-pgtp-search')) return;
            st.query = e.target.value;
            redraw('[data-pgtp-search]');
        }

        el.addEventListener('click', onClick);
        el.addEventListener('keydown', onKey);
        el.addEventListener('input', onInput);
        draw();

        return {
            element: el,
            // The host wore another pair (its own field, an undo).
            set: function (look, palette) {
                look = typeof look === 'string' ? look : st.look;
                palette = typeof palette === 'string' ? palette : st.palette;
                showOwn(look, palette);
                st.look = look;
                st.palette = palette;
                redraw();
            },
            mode: function (m) {
                if (m === 'light' || m === 'dark') { st.mode = m; redraw(); }
                return st.mode;
            },
            update: function (opts) {
                var next = {};
                Object.keys(o).forEach(function (k) { next[k] = o[k]; });
                Object.keys(opts || {}).forEach(function (k) { next[k] = opts[k]; });
                setOptions(next);
                showOwn(own(opts, 'look') ? String(opts.look || '') : st.look, own(opts, 'palette') ? String(opts.palette || '') : st.palette);
                if (own(opts, 'look')) st.look = String(opts.look || '');
                if (own(opts, 'palette')) st.palette = String(opts.palette || '');
                if (own(opts, 'open')) st.open = !!opts.open;
                if (own(opts, 'mode')) st.mode = opts.mode === 'dark' ? 'dark' : 'light';
                redraw();
            },
            destroy: function () {
                el.removeEventListener('click', onClick);
                el.removeEventListener('keydown', onKey);
                el.removeEventListener('input', onInput);
                if (el.parentNode) el.parentNode.removeChild(el);
            }
        };
    }

    root.PGThemePicker = { mount: mount, page: page, pure: pure, plainPreview: PLAIN_PREVIEW };
})(typeof window !== 'undefined' ? window : this);
