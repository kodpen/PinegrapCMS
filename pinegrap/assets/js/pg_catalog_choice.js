/**
 * Pinegrap - Enterprise Website Platform
 *
 * The choices of a designed Catalog List drawn by the kind of their
 * attribute (includes/fn/catalog_list_choice.php): the dots of a card, and
 * the filter's options. Each option is a link, so everything works without
 * this file; it adds two things.
 *
 * A dot shows its member's picture on the card while it is pointed at or has
 * the focus, and the card's own picture comes back when neither holds. The
 * picture is asked for at the size the card's own one was (the ?w= and ?f=
 * of a responsive copy), and is put in only once it has loaded: for a missing
 * file the card shows its own. While a dot has the picture the image is held
 * (img.pgHeld) and pg_product_view.js leaves it; given back, that script draws
 * it as the page's view says (img.pgRedraw()).
 *
 * A group of options is one stop of the Tab key: the arrows move in it (Home
 * and End to its ends), Enter and Space open the option.
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads. Under
 * Node (tests/catalog_list_choice_test.php) it exports its functions and
 * starts nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    var GROUP = '.pg-attr-options[role="radiogroup"]';
    var OPTION = 'a.pg-attr-option[role="radio"]';

    // The address of a picture at the size and format of the copy shown now;
    // as it is when either lies on another site or none is a copy.
    function sized(address, shown) {
        var own = /^\/(?!\/)/.test(address);
        var here = root.location ? root.location.origin + '/' : 'http://localhost/';
        var query = (shown || '').split('#')[0].split('?')[1] || '';
        var copy = query.split('&').filter(function (part) { return /^(?:w=\d+|f=[a-z]+)$/.test(part); });

        if (!own || !copy.length || (shown.indexOf(here) !== 0 && !/^\/(?!\/)/.test(shown))) return address;
        return address + (address.indexOf('?') === -1 ? '?' : '&') + copy.join('&');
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
        module.exports = { sized: sized, moved: moved };
        return;
    }

    var doc = root.document;

    function near(node, selector) {
        return node && node.closest ? node.closest(selector) : null;
    }

    function options(group) {
        return Array.prototype.slice.call(group.querySelectorAll(OPTION));
    }

    // One option of the group is the Tab key's stop: `on`, else the checked
    // one, else the first.
    function stop(group, on) {
        var all = options(group);

        on = on || group.querySelector(OPTION + '[aria-checked="true"]') || all[0];
        all.forEach(function (option) { option.tabIndex = (option === on) ? 0 : -1; });
    }

    // The picture of the card the dots stand on: the nearest one above them.
    function pictureOf(dots) {
        var node = dots.parentNode, found = null;

        while (node && node.querySelector && !(found = node.querySelector('[data-pg-card-picture]'))) node = node.parentNode;
        return found;
    }

    function sources(img) {
        var box = img.parentNode;
        return (box && box.nodeName === 'PICTURE') ? Array.prototype.slice.call(box.querySelectorAll('source')) : [];
    }

    // A picture's alt text, set as a value; null is no alt at all.
    function say(img, text) {
        if (text === null) img.removeAttribute('alt');
        else img.setAttribute('alt', text);
    }

    function restore(dots) {
        var kept = dots.pgPicture;
        var img = kept ? kept.img : pictureOf(dots);

        dots.pgWanted = '';
        dots.pgPicture = null;
        if (kept) {
            kept.sources.forEach(function (one) { one.node.setAttribute('srcset', one.srcset); });
            if (kept.sizes !== null) img.setAttribute('sizes', kept.sizes);
            if (kept.srcset !== null) img.setAttribute('srcset', kept.srcset);
            img.setAttribute('src', kept.src);
            say(img, kept.alt);
        }
        if (img && img.pgHeld) {
            img.pgHeld = false;
            if (img.pgRedraw) img.pgRedraw();
        }
    }

    function put(dots, img, address, text) {
        if (!dots.pgPicture) {
            dots.pgPicture = {
                img: img,
                src: img.getAttribute('src'),
                alt: img.getAttribute('alt'),
                srcset: img.getAttribute('srcset'),
                sizes: img.getAttribute('sizes'),
                sources: sources(img).map(function (node) { return { node: node, srcset: node.getAttribute('srcset') || '' }; })
            };
            // A set of the card's own picture would win over the new address.
            dots.pgPicture.sources.forEach(function (one) { one.node.removeAttribute('srcset'); });
            img.removeAttribute('srcset');
            img.removeAttribute('sizes');
        }
        img.setAttribute('src', address);
        // A picture without a text has what the card says of any: not the
        // text of the picture before it.
        say(img, text || (img.hasAttribute('data-pg-alt') ? img.getAttribute('data-pg-alt') : dots.pgPicture.alt));
    }

    function show(option) {
        var dots = near(option, '[data-pg-dots]');
        var img = dots ? pictureOf(dots) : null;
        var address = option.getAttribute('data-pg-picture-of') || '';

        if (!img) return;
        if (address === '') { restore(dots); return; }

        address = sized(address, dots.pgPicture ? dots.pgPicture.shown : (img.currentSrc || img.src));
        if (dots.pgWanted === address) return;
        dots.pgWanted = address;
        img.pgHeld = true;

        var shown = dots.pgPicture ? dots.pgPicture.shown : (img.currentSrc || img.src);
        var next = new root.Image();

        next.onload = function () {
            if (dots.pgWanted !== address) return;
            put(dots, img, address, option.getAttribute('data-pg-picture-text') || '');
            dots.pgPicture.shown = shown;
        };
        next.onerror = function () { if (dots.pgWanted === address) restore(dots); };
        next.src = address;
    }

    // The option that still holds the card's picture: the focused one.
    function settle(dots) {
        var focused = near(doc.activeElement, OPTION);

        if (focused && dots.contains(focused)) show(focused);
        else restore(dots);
    }

    doc.addEventListener('mouseover', function (event) {
        var option = near(event.target, OPTION);
        if (option) show(option);
    });

    doc.addEventListener('mouseout', function (event) {
        var dots = near(event.target, '[data-pg-dots]');
        if (dots && !(event.relatedTarget && dots.contains(event.relatedTarget))) settle(dots);
    });

    doc.addEventListener('focusin', function (event) {
        var option = near(event.target, OPTION);
        var group = near(option, GROUP);

        if (!group) return;
        stop(group, option);
        show(option);
    });

    doc.addEventListener('focusout', function (event) {
        var dots = near(event.target, '[data-pg-dots]');
        if (dots && !(event.relatedTarget && dots.contains(event.relatedTarget))) restore(dots);
    });

    doc.addEventListener('keydown', function (event) {
        var option = near(event.target, OPTION);
        var group = near(option, GROUP);

        if (!group || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (event.key === ' ') {
            event.preventDefault();
            option.click();
            return;
        }

        var all = options(group);
        var to = moved(event.key, all.indexOf(option), all.length, root.getComputedStyle(group).direction === 'rtl');

        if (to < 0) return;
        event.preventDefault();
        all[to].focus();
    });

    function start() {
        Array.prototype.forEach.call(doc.querySelectorAll(GROUP), function (group) { if (group.querySelector(OPTION)) stop(group); });
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', start);
    else start();
})(typeof window !== 'undefined' ? window : this);
