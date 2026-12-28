/**
 * Pinegrap - Enterprise Website Platform
 *
 * The visual editor's "Turning object" (data-pg-turn="<views>"): a drag or
 * the arrow keys show the next view of the picture in the box. Put on a page
 * that holds one by pg_turning_object_inject().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    function bind(box) {
        var img = box.querySelector('img'), n = +box.getAttribute('data-pg-turn');
        if (box.pgTurn || !img || !(n > 1)) return;
        box.pgTurn = true;
        var cols = Math.ceil(Math.sqrt(n)), rows = Math.ceil(n / cols);
        var at = 0, from = 0, x = 0, held = null, run = 0, used = false;

        function show(i) {
            at = ((i % n) + n) % n;
            img.style.transform = 'translate(' + -(at % cols) * 100 / cols + '%,' + -Math.floor(at / cols) * 100 / rows + '%)';
            box.setAttribute('aria-valuenow', at + 1);
            box.setAttribute('aria-valuetext', Math.round(at * 360 / n) + '°');
        }
        // A carousel around the box reads the same drags and keys.
        function on(type, act) {
            box.addEventListener(type, function (e) { e.stopPropagation(); act(e); });
        }
        function stop() { used = true; cancelAnimationFrame(run); }
        function end(e) { if (e.pointerId === held) held = null; }

        on('pointerdown', function (e) {
            if (held !== null || e.button) return;
            stop();
            held = e.pointerId;
            x = e.clientX;
            from = at;
            box.setPointerCapture(held);
        });
        on('pointermove', function (e) {
            if (e.pointerId === held) show(from + Math.round((e.clientX - x) / box.clientWidth * n));
        });
        on('pointerup', end);
        on('pointercancel', end);
        box.addEventListener('keydown', function (e) {
            var to = { ArrowRight: at + 1, ArrowUp: at + 1, ArrowLeft: at - 1, ArrowDown: at - 1, Home: 0, End: n - 1 }[e.key];
            if (to === undefined || e.altKey || e.ctrlKey || e.metaKey) return;
            e.preventDefault();
            e.stopPropagation();
            stop();
            show(to);
        });

        // A picture that is gone leaves its words, and nothing to turn. One
        // may have failed before this script ran.
        function there() {
            box.tabIndex = 0;
            box.setAttribute('role', 'slider');
        }
        function gone() {
            box.removeAttribute('role');
            box.removeAttribute('tabindex');
        }
        if (!img.complete || img.naturalWidth) there();
        img.addEventListener('load', there);
        img.addEventListener('error', gone);
        box.setAttribute('aria-label', img.alt);
        box.setAttribute('aria-valuemin', 1);
        box.setAttribute('aria-valuemax', n);
        show(0);

        // Once around, 3 seconds, when the box comes into view.
        if (!box.hasAttribute('data-pg-turn-once') || !window.IntersectionObserver || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        var seen = new IntersectionObserver(function (list) {
            if (!list[list.length - 1].isIntersecting) return;
            seen.disconnect();
            function go() {
                if (used) return;
                var start = 0;
                run = requestAnimationFrame(function step(now) {
                    start = start || now;
                    var part = Math.min(1, (now - start) / 3000);
                    show(Math.round(part * n));
                    if (part < 1) run = requestAnimationFrame(step);
                });
            }
            if (img.complete) go(); else img.addEventListener('load', go);
        }, { threshold: 0.3 });
        seen.observe(box);
    }

    function all() { document.querySelectorAll('[data-pg-turn]').forEach(bind); }
    all();
    // A dialog's content joins the page when it opens.
    new MutationObserver(all).observe(document.body, { childList: true, subtree: true });
}());
