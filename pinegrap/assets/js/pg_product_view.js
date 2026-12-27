/**
 * Pinegrap - Enterprise Website Platform
 *
 * The control a shopper switches how the products are seen with (a lamp lit
 * and unlit) in a designed Catalog List and over the pictures of a product
 * page; what it works on is printed by includes/fn/product_view_shop.php.
 *
 * The choice is kept in the session storage of the browser, for the visit and
 * all pages of the shop. The file is loaded before the list or the product,
 * not deferred, and sets each picture as the page is read: a page opened with
 * a choice shows no other picture first. After that a picture is put in only
 * once it has loaded.
 *
 * Where two meet on a card, the first of these gives its picture: a dot of the
 * card (pg_catalog_choice.js, which holds the image by img.pgHeld and gives it
 * back by img.pgRedraw()), the picture shown while the card is pointed at or
 * has the focus, the view switched last that this product has a picture for,
 * the picture the page was drawn with.
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads. Under
 * Node (tests/product_view_shop_test.php) it exports its functions and starts
 * nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    var KEY = 'pg-product-view';

    // The visit's choices as stored: [[attribute, option], …], the last one
    // made at the end; anything else is none.
    function read(text) {
        var list;

        try { list = JSON.parse(text); } catch (_) { list = null; }
        return Array.isArray(list) ? list.filter(function (one) {
            return Array.isArray(one) && one[0] > 0 && one[1] > 0;
        }).map(function (one) { return [String(one[0]), String(one[1])]; }) : [];
    }

    // The choices with one more, which becomes the last.
    function chosen(list, attribute, option) {
        return list.filter(function (one) { return one[0] !== String(attribute); }).concat([[String(attribute), String(option)]]);
    }

    // The picture the choices give a product, '' for none: of the option
    // chosen last that it has one for, not counting an attribute standing at
    // its first option. `now` is attribute => option of the controls drawn,
    // `first` attribute => first option; `opens` when the first option's
    // picture counts too, after all others.
    function pick(pictures, list, now, first, opens) {
        var i, id;

        for (i = list.length - 1; i >= 0; i--) {
            id = list[i][0];
            if (pictures[id] && now[id] && now[id] !== first[id] && pictures[id][now[id]]) return pictures[id][now[id]];
        }
        if (opens) {
            for (id in pictures) {
                if (first[id] && pictures[id][first[id]]) return pictures[id][first[id]];
            }
        }
        return '';
    }

    // A srcset with another picture in it: each copy keeps its size, format
    // and descriptor.
    function mapped(srcset, address) {
        return srcset.split(/,\s+/).map(function (part) {
            var bits = part.trim().split(/\s+/);
            var copy = (bits[0].split('?')[1] || '').split('&').filter(function (one) { return /^(?:w=\d+|f=[a-z]+)$/.test(one); });

            if (copy.length) bits[0] = address + (address.indexOf('?') === -1 ? '?' : '&') + copy.join('&');
            else bits[0] = address;
            return bits.join(' ');
        }).join(', ');
    }

    // Whether two addresses are one file, whatever version or copy each asks for.
    function same(a, b) {
        function path(address) {
            var bare = String(address || '').split(/[?#]/)[0].replace(/^(?:https?:)?\/\/[^/]+/, '');
            try { return decodeURIComponent(bare); } catch (_) { return bare; }
        }
        return path(a) !== '' && path(a) === path(b);
    }

    // The option the keys move to from `at` of `count`; -1 for another key.
    function moved(key, at, count, rtl) {
        if (key === 'ArrowDown' || key === (rtl ? 'ArrowLeft' : 'ArrowRight')) return (at + 1) % count;
        if (key === 'ArrowUp' || key === (rtl ? 'ArrowRight' : 'ArrowLeft')) return (at + count - 1) % count;
        if (key === 'Home') return 0;
        if (key === 'End') return count - 1;
        return -1;
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { read: read, chosen: chosen, pick: pick, mapped: mapped, same: same, moved: moved };
        return;
    }

    var doc = root.document;
    var CARD = '[data-pg-view-pictures],[data-pg-view-hover]';
    var list = [];
    var pages = [];
    var watch = null;

    try { list = read(root.sessionStorage.getItem(KEY)); } catch (_) { list = []; }

    function all(node, selector) {
        return Array.prototype.slice.call(node.querySelectorAll(selector));
    }

    function near(node, selector) {
        return node && node.closest ? node.closest(selector) : null;
    }

    function json(node, name) {
        try { return JSON.parse(node.getAttribute(name) || '') || {}; } catch (_) { return {}; }
    }

    // ── A picture ───────────────────────────────────────────────────────

    function sources(img) {
        var box = img.parentNode;
        return (box && box.nodeName === 'PICTURE') ? all(box, 'source') : [];
    }

    // What the image had before a view took it; read again when another
    // script gave it another picture.
    function base(img) {
        var src = img.getAttribute('src') || '';

        if (!img.pgView || img.pgView.now !== src) {
            img.pgView = {
                now: src,
                next: '',
                src: src,
                alt: img.getAttribute('alt'),
                srcset: img.getAttribute('srcset'),
                sources: sources(img).map(function (node) { return node.getAttribute('srcset') || ''; })
            };
        }
        return img.pgView;
    }

    // The address in the image and its sets; a <picture>'s sources with it.
    function write(img, kept, address) {
        var own = (address === kept.src);

        sources(img).forEach(function (node, i) {
            if (kept.sources[i]) node.setAttribute('srcset', own ? kept.sources[i] : mapped(kept.sources[i], address));
        });
        if (kept.srcset !== null) img.setAttribute('srcset', own ? kept.srcset : mapped(kept.srcset, address));
        img.setAttribute('src', address);
    }

    // What a picture, or the link that opens it, is called: the text of the
    // picture it shows now, else what stood there without one.
    function say(node, name, own, was, text) {
        var value = own ? was : (text || (node.hasAttribute('data-pg-alt') ? node.getAttribute('data-pg-alt') : was));

        if (value === null) node.removeAttribute(name);
        else node.setAttribute(name, value);
    }

    // Calls back once the copy the image would show has loaded.
    function load(img, kept, address, done) {
        var box = sources(img).length ? img.parentNode.cloneNode(true) : img.cloneNode(false);
        var copy = box.nodeName === 'IMG' ? box : box.querySelector('img');

        copy.removeAttribute('loading');
        copy.onload = function () { done(true); };
        copy.onerror = function () { done(false); };
        write(copy, kept, address);
    }

    function put(img, address, at_once, texts) {
        var kept = base(img);
        var text = (texts || {})[address] || '';

        address = (address === '' || same(address, kept.src)) ? kept.src : address;
        if (kept.now === address) { kept.next = ''; return; }
        if (!at_once && kept.next === address) return;
        kept.next = address;

        function show(loaded) {
            if (img.pgView !== kept || kept.next !== address || img.pgHeld) return;
            kept.next = '';
            if (!loaded) return;
            kept.now = address;
            write(img, kept, address);
            say(img, 'alt', address === kept.src, kept.alt, text);
            if (watch) watch.takeRecords();
        }

        if (at_once) show(true);
        else load(img, kept, address, show);
    }

    // ── The controls ────────────────────────────────────────────────────

    function buttons(control) {
        return all(control, '[data-pg-view-option]').filter(function (one) { return !one.hidden; });
    }

    // attribute => option of the controls of a list or a page, and the first
    // of each.
    function state(controls) {
        var now = {}, first = {};

        controls.forEach(function (control) {
            var id = control.getAttribute('data-pg-view-control');
            var ids = buttons(control).map(function (one) { return one.getAttribute('data-pg-view-option'); });
            var mine = list.filter(function (one) { return one[0] === id; })[0];

            if (control.hidden || !ids.length) return;
            first[id] = ids[0];
            now[id] = (mine && ids.indexOf(mine[1]) !== -1) ? mine[1] : ids[0];
        });
        return { now: now, first: first };
    }

    function mark(control, option) {
        buttons(control).forEach(function (one) {
            var on = one.getAttribute('data-pg-view-option') === option;

            one.setAttribute('aria-checked', on ? 'true' : 'false');
            one.tabIndex = on ? 0 : -1;
        });
    }

    // data-pg-view-<name> of a list's root or the page's body.
    function tell(node, controls, now) {
        var values = {};

        controls.forEach(function (control) {
            var name = 'data-pg-view-' + control.getAttribute('data-pg-view-name');
            values[name] = now[control.getAttribute('data-pg-view-control')] || values[name] || '';
        });
        Object.keys(values).forEach(function (name) {
            if (values[name] === '') node.removeAttribute(name);
            else if (node.getAttribute(name) !== values[name]) node.setAttribute(name, values[name]);
        });
    }

    function tellBody() {
        var controls = all(doc, '[data-pg-view-control]');
        if (doc.body) tell(doc.body, controls, state(controls).now);
    }

    // ── A list ──────────────────────────────────────────────────────────

    function drawCard(img, at_once, set) {
        var box = near(img, '[data-pg-view-box]');
        var hover = (box && (box.pgPointed || box.pgFocused)) ? img.getAttribute('data-pg-view-hover') : '';
        var scope;

        if (img.pgHeld) return;
        if (!img.pgRedraw) img.pgRedraw = function () { drawCard(img, false); };
        if (!hover && img.hasAttribute('data-pg-view-pictures')) {
            scope = near(img, '[data-pg-view-list]');
            set = set || state(scope ? all(scope, '[data-pg-view-control]') : []);
            hover = pick(json(img, 'data-pg-view-pictures'), list, set.now, set.first, false);
        }
        put(img, hover || '', at_once, json(img, 'data-pg-view-texts'));
    }

    function drawList(scope, at_once) {
        var controls = all(scope, '[data-pg-view-control]');
        var set = state(controls);

        controls.forEach(function (control) { mark(control, set.now[control.getAttribute('data-pg-view-control')]); });
        tell(scope, controls, set.now);
        all(scope, '[data-pg-view-pictures]').forEach(function (img) { drawCard(img, at_once, set); });
    }

    // ── A product page ──────────────────────────────────────────────────

    function outer(node) {
        return near(node, 'form') || near(node, '.software_catalog_detail') || doc;
    }

    // The slide with the picture in front; false when no slide has it.
    function front(gallery, address, at_once) {
        var slides = all(gallery, '.carousel-item');
        var moving = gallery.querySelector('.carousel');
        var at = -1;

        slides.forEach(function (slide, i) {
            var img = slide.querySelector('img');
            if (at === -1 && img && same(img.getAttribute('src'), address)) at = i;
        });
        if (at === -1) return false;

        if (!at_once && moving && root.bootstrap && root.bootstrap.Carousel) {
            root.bootstrap.Carousel.getOrCreateInstance(moving).to(at);
            return true;
        }
        slides.forEach(function (slide, i) { slide.classList.toggle('active', i === at); });
        all(gallery, '.pg-carousel-thumb').forEach(function (thumb, i) { thumb.classList.toggle('active', i === at); });
        all(gallery, '.carousel-indicators [data-bs-slide-to]').forEach(function (dot, i) {
            dot.classList.toggle('active', i === at);
            if (i === at) dot.setAttribute('aria-current', 'true');
            else dot.removeAttribute('aria-current');
        });
        return true;
    }

    // A picture that is on no slide takes the first one's place, with the
    // address its link opens and its zoom reads.
    function stand(gallery, address, at_once, texts) {
        var slide = gallery.querySelector('.carousel-item');
        var img = slide ? slide.querySelector('img') : null;
        var full;

        if (!img) return;
        full = address || base(img).src;
        put(img, address, at_once, texts);
        [near(img, 'a[data-fancybox]'), near(img, '[data-pg-zoom-src]')].forEach(function (node, i) {
            if (!node) return;
            node.setAttribute(i ? 'data-pg-zoom-src' : 'href', full);
            if (i || !node.hasAttribute('aria-label')) return;
            if (node.pgName === undefined) node.pgName = node.getAttribute('aria-label');
            say(node, 'aria-label', address === '', node.pgName, (texts || {})[address]);
        });
        if (address) front(gallery, address, at_once) || front(gallery, base(img).src, at_once);
    }

    function drawPage(page, at_once) {
        var data = page.pgData || (page.pgData = json(page, 'data-pg-view-page'));
        var of = (data.of || {})[data.now || data.first] || {};
        var texts = (data.texts || {})[data.now || data.first] || {};
        var controls = all(page, '[data-pg-view-control]');
        var gallery = outer(page).querySelector('.pg-carousel-wrapper');
        var img = outer(page).querySelector('[data-pg-view-picture]');
        var set, address, stood;

        controls.forEach(function (control) {
            var mine = of[control.getAttribute('data-pg-view-control')] || {};
            var with_picture = 0;

            all(control, '[data-pg-view-option]').forEach(function (one, i) {
                var has = !!mine[one.getAttribute('data-pg-view-option')];
                one.hidden = i > 0 && !has;
                if (i > 0 && has) with_picture++;
            });
            control.hidden = with_picture === 0;
        });
        set = state(controls);
        controls.forEach(function (control) { mark(control, set.now[control.getAttribute('data-pg-view-control')]); });
        address = pick(of, list, set.now, set.first, !!data.now);

        if (img) { put(img, address, at_once, texts); return; }
        if (!gallery) return;

        stood = gallery.querySelector('.carousel-item img');
        // Back from a view to a product with no picture of the first option.
        if (address === '') {
            if (data.shown) { stand(gallery, '', at_once); if (stood) front(gallery, base(stood).src, at_once); }
            data.shown = '';
            return;
        }
        if (stood && stood.pgView && stood.pgView.now !== stood.pgView.src && !same(stood.pgView.now, address)) stand(gallery, '', true);
        if (doc.readyState === 'loading' || at_once) {
            if (!front(gallery, address, true) && doc.readyState !== 'loading') stand(gallery, address, true, texts);
        } else if (!front(gallery, address, false)) {
            stand(gallery, address, false, texts);
        }
        data.shown = address;
    }

    // The page shows another product: the first of `ids` (all that still fit
    // the shopper's picks) with a picture by a view, as the one shown when it
    // is the only one.
    function product(page, ids) {
        var data = page.pgData || (page.pgData = json(page, 'data-pg-view-page'));

        data.now = (ids.length === 1) ? ids[0] : 0;
        if (ids.length && ids.indexOf(String(data.first)) === -1) {
            data.first = ids.filter(function (id) { return (data.of || {})[id]; })[0] || ids[0];
        }
        data.shown = '';
        seen();
        drawPage(page, true);
        tellBody();
    }

    // Another script gave the page's picture another file: that is what the
    // view stands on from now on.
    function seen() {
        (watch ? watch.takeRecords() : []).forEach(function (record) { record.target.pgView = null; });
    }

    // ── While the page is read, and after ───────────────────────────────

    function added(node) {
        var controls, scopes = [];

        if (node.nodeType !== 1) return;

        controls = all(node, '[data-pg-view-control]').concat(node.matches('[data-pg-view-control]') ? [node] : []);
        controls.forEach(function (control) {
            var page = near(control, '[data-pg-view-page]');
            var scope = near(control, '[data-pg-view-list]');

            if (page) { if (pages.indexOf(page) === -1) pages.push(page); }
            else if (scope) { control.hidden = false; if (scopes.indexOf(scope) === -1) scopes.push(scope); }
        });
        all(node, CARD).concat(node.matches(CARD) ? [node] : []).forEach(function (img) { drawCard(img, true); });
        scopes.forEach(function (scope) { drawList(scope, true); });
        return controls.length > 0;
    }

    function follow() {
        pages.forEach(function (page) {
            var img = outer(page).querySelector('[data-pg-view-picture]');

            if (!img || img.pgWatched || !root.MutationObserver) return;
            img.pgWatched = true;
            watch = watch || new root.MutationObserver(function (records) {
                records.forEach(function (record) { record.target.pgView = null; });
                pages.forEach(function (one) { drawPage(one, true); });
            });
            watch.observe(img, { attributes: true, attributeFilter: ['src'] });
        });
    }

    if (root.MutationObserver) {
        new root.MutationObserver(function (records) {
            var controls = false;

            records.forEach(function (record) {
                Array.prototype.forEach.call(record.addedNodes, function (node) { controls = added(node) || controls; });
            });
            if (doc.readyState === 'loading') pages.forEach(function (page) { drawPage(page, true); });
            if (controls) tellBody();
        }).observe(doc.documentElement, { childList: true, subtree: true });
    }

    function start() {
        var $ = root.software_$;

        if (doc.body) added(doc.body);
        pages.forEach(function (page) { drawPage(page, true); });
        follow();
        tellBody();

        // A classic page's attributes (software.init_product_attributes()).
        function matched() {
            var ids = ((root.software || {}).matched_products || []).map(function (one) { return String(one.id); });
            if (ids.length) pages.forEach(function (page) { if (near(page, '.software_catalog_detail')) product(page, ids); });
        }

        if ($ && pages.length) {
            $('body').on('attribute_update', matched);
            matched();
        }
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();

    // ── What the shopper does ───────────────────────────────────────────

    function choose(button) {
        var control = near(button, '[data-pg-view-control]');

        list = chosen(list, control.getAttribute('data-pg-view-control'), button.getAttribute('data-pg-view-option'));
        try { root.sessionStorage.setItem(KEY, JSON.stringify(list)); } catch (_) { /* the choice holds on this page */ }
        all(doc, '[data-pg-view-list]').forEach(function (scope) { drawList(scope, false); });
        pages.forEach(function (page) { drawPage(page, false); });
        tellBody();
    }

    function hold(event, name, on) {
        var box = near(event.target, '[data-pg-view-box]');

        if (!box || !!box[name] === on || (!on && event.relatedTarget && box.contains(event.relatedTarget))) return;
        box[name] = on;
        all(box, '[data-pg-view-hover]').concat(box.matches('[data-pg-view-hover]') ? [box] : []).forEach(function (img) { drawCard(img, false); });
    }

    doc.addEventListener('click', function (event) {
        var button = near(event.target, '[data-pg-view-option]');
        if (button) choose(button);
    });

    doc.addEventListener('keydown', function (event) {
        var button = near(event.target, '[data-pg-view-option]');
        var row, to;

        if (!button || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        row = buttons(near(button, '[data-pg-view-control]'));
        to = moved(event.key, row.indexOf(button), row.length, root.getComputedStyle(button).direction === 'rtl');
        if (to < 0) return;
        event.preventDefault();
        choose(row[to]);
        row[to].focus();
    });

    // A finger points at nothing: it would leave the picture on.
    doc.addEventListener('pointerover', function (event) { if (event.pointerType !== 'touch') hold(event, 'pgPointed', true); });
    doc.addEventListener('pointerout', function (event) { hold(event, 'pgPointed', false); });
    doc.addEventListener('focusin', function (event) { hold(event, 'pgFocused', true); });
    doc.addEventListener('focusout', function (event) { hold(event, 'pgFocused', false); });

    // A designed page's variant picker (pg_civ_variants.js).
    doc.addEventListener('pg-civ-product-change', function (event) {
        pages.forEach(function (page) {
            if (event.target.contains(page) && event.detail) product(page, [String(event.detail.productId)]);
        });
    });
})(typeof window !== 'undefined' ? window : this);
