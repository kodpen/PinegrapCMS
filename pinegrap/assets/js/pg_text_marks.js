/**
 * Pinegrap - Enterprise Website Platform
 *
 * The marks of a record's rich text on the site (the editor's Anchor
 * button). The filter prints a mark as id="t-<name>" and rewrites the links
 * to it inside the same text (_pg_rich_text_marks()); an address from
 * elsewhere - another page, an e-mail, a menu - still names #name. When no
 * element of the page has that name and the mark exists, this file puts the
 * mark's own name in the address, and the browser goes there as it goes to
 * any anchor: its scrolling, its keyboard place, the Back button.
 *
 * It also keeps the marks clear of a fixed or sticky header
 * (scroll-margin-top), looks once more where the page stopped (a picture
 * that loads on the way or a header that comes back moves the mark), and
 * scrolls at once under prefers-reduced-motion. The
 * server adds it only to a page that prints a mark
 * (pg_rich_text_marks_inject()).
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    if (window.pgTextMarkName) {
        return;
    }

    // The letters, marks and digits of every alphabet; a browser without
    // Unicode classes takes every character past ASCII for a letter.
    var LETTER = '\\p{L}\\p{N}';
    var SIGN = '\\p{M}';
    var SPACE = '\\s\\p{Z}';
    var FLAG = 'u';
    try {
        new RegExp('[' + LETTER + ']', FLAG);
    } catch (e) {
        LETTER = '0-9A-Za-z\\u0080-\\uffff';
        SIGN = '';
        SPACE = '\\s';
        FLAG = '';
    }

    // The twin of pg_rich_text_mark_name() (includes/fn/editor.php), for a
    // name already decoded.
    function cleanName(name) {
        name = String(name);
        if (name.normalize) name = name.normalize('NFC');
        name = name.replace(new RegExp('^[' + SPACE + ']+|[' + SPACE + ']+$', 'g' + FLAG), '')
            .replace(new RegExp('[^' + LETTER + SIGN + '_-]+', 'g' + FLAG), '-')
            .replace(new RegExp('^t-(?=.*[' + LETTER + '])', FLAG), '')
            .replace(new RegExp('^(.{100}).*$', FLAG), '$1');
        return new RegExp('[' + LETTER + ']', FLAG).test(name) ? name : '';
    }
    window.pgTextMarkName = cleanName;

    var root = document.documentElement;

    function marks() {
        return document.querySelectorAll('[id^="t-"]');
    }

    // Whether the browser finds the name itself.
    function known(name) {
        if (document.getElementById(name)) return true;
        var named = document.getElementsByName(name);
        for (var i = 0; i < named.length; i++) {
            if (named[i].nodeName === 'A') return true;
        }
        return false;
    }

    // The mark the address names, when nothing else on the page has the name.
    function markOfAddress() {
        var name;
        try {
            name = decodeURIComponent(window.location.hash.slice(1));
        } catch (e) {
            return null;
        }
        if (name === '' || known(name)) return null;
        name = cleanName(name);
        return name === '' ? null : document.getElementById('t-' + name);
    }

    // The mark the address names in its own form.
    function markNamed() {
        try {
            var name = decodeURIComponent(window.location.hash.slice(1));
            return name.indexOf('t-') === 0 ? document.getElementById(name) : null;
        } catch (e) {
            return null;
        }
    }

    // The foot of what stays at the top of the window while the page scrolls
    // under it: a fixed or sticky bar, or several stacked. A bar that hides
    // on the way down counts too, it is back on the way up. A side column, a
    // dialog and a bar at the bottom are none.
    function headerFoot(first) {
        var all = document.body.getElementsByTagName('*');
        var foot = 0;
        for (var i = 0; i < all.length; i++) {
            var style = window.getComputedStyle(all[i]);
            if (style.position !== 'fixed' && style.position !== 'sticky') continue;
            var top = parseFloat(style.top);
            var height = all[i].offsetHeight;
            if (isNaN(top) || !height
                || all[i].offsetWidth < window.innerWidth / 2
                || top + height > window.innerHeight / 2
                || all[i].contains(first)) continue;
            foot = Math.max(foot, top + height);
        }
        return foot;
    }

    // What the design keeps free at the top of the window by itself.
    function padding() {
        var top = window.getComputedStyle(root).scrollPaddingTop;
        return (parseFloat(top) || 0) * (/%$/.test(top) ? window.innerHeight / 100 : 1);
    }

    // Room above each mark for that bar. What the design already keeps free
    // (scroll-padding-top on the page, a margin of the mark's own) counts.
    function makeRoom() {
        var list = marks();
        if (!list.length) return;
        var foot = headerFoot(list[0]);
        var room = foot ? Math.ceil(foot + 8 - padding()) : 0;
        for (var i = 0; i < list.length; i++) {
            list[i].style.scrollMarginTop = '';
            if (room > (parseFloat(window.getComputedStyle(list[i]).scrollMarginTop) || 0)) {
                list[i].style.scrollMarginTop = room + 'px';
            }
        }
    }

    // Once the page stands still, the mark has to be where it belongs; when
    // it is not, the page goes there again, three times at most. The visitor's
    // own scrolling, typing or pressing ends it.
    var ticket = 0;
    function land(mark) {
        var mine = ++ticket;
        var last = null;
        var still = 0;
        var tries = 0;
        var looks = 0;
        function look() {
            if (mine !== ticket || ++looks > 60) return;
            var now = window.pageYOffset;
            still = now === last ? still + 1 : 0;
            last = now;
            if (still < 2) {
                window.setTimeout(look, 100);
                return;
            }
            makeRoom();
            if (!mark.getClientRects().length) return;
            var off = mark.getBoundingClientRect().top - padding()
                - (parseFloat(window.getComputedStyle(mark).scrollMarginTop) || 0);
            var foot = root.scrollHeight - window.innerHeight - now;
            if (Math.abs(off) <= 2 || (off > 0 && foot <= 2) || (off < 0 && now <= 0) || ++tries > 3) return;
            mark.scrollIntoView();
            still = 0;
            window.setTimeout(look, 100);
        }
        window.setTimeout(look, 100);
    }
    function leave() {
        ticket++;
    }

    function follow() {
        var mark = markOfAddress();
        if (!mark) return;
        makeRoom();
        // The whole address: a page with a <base> would read "#…" alone as
        // an address of another page.
        window.location.replace(window.location.href.split('#')[0] + '#' + encodeURIComponent(mark.id));
        land(mark);
    }

    // Back and Forward bring back the place the page was left at, so only a
    // press on a link to a mark is looked after.
    function press(event) {
        var link = event.target && event.target.closest ? event.target.closest('a[href*="#"]') : null;
        if (link) {
            window.setTimeout(function () {
                var mark = markNamed();
                if (mark && link.hash === window.location.hash) land(mark);
            }, 0);
        }
    }

    // A page opened anew, not one reloaded or come back to.
    function openedAnew() {
        var entry = window.performance && performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
        return !entry || entry.type === 'navigate';
    }

    function start() {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            root.style.scrollBehavior = 'auto';
        }
        makeRoom();
        var mark = markNamed();
        if (mark && openedAnew()) land(mark);
        follow();
    }

    window.addEventListener('hashchange', follow);
    document.addEventListener('click', press);
    ['wheel', 'touchstart', 'pointerdown', 'keydown'].forEach(function (type) {
        window.addEventListener(type, leave, { passive: true });
    });
    window.addEventListener('load', makeRoom);
    window.addEventListener('resize', makeRoom);

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
