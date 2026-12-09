/* ------------------------------------------- home: design to approval */
/* The steps take turns while the section is on screen; a pointer over it
   holds the turn, a click or the arrow keys pick a step and stop the turns.
   Every .nx-try box on the page runs on its own (home #try and #erp). A box
   with a .nx-flow-cap shows the picked step's title and text in it. */
(function () {
'use strict';
Array.prototype.forEach.call(document.querySelectorAll('.nx-try'), tour);
function tour(box) {
    var tabs = Array.prototype.slice.call(box.querySelectorAll('[role=tab]'));
    var pics = Array.prototype.slice.call(box.querySelectorAll('.nx-try-pic'));
    var url = box.querySelector('.nx-try-url');
    var cap = box.querySelector('.nx-flow-cap');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var TURN = 6500, cur = 0, timer = null, left = TURN, startedAt = 0, seen = false, manual = false;

    function show(i, focus) {
        cur = (i + tabs.length) % tabs.length;
        tabs.forEach(function (t, n) {
            var on = n === cur;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            /* restart the progress line */
            var em = t.querySelector('em');
            if (em && on) { em.style.display = 'none'; void em.offsetWidth; em.style.display = ''; }
        });
        pics.forEach(function (p, n) { p.classList.toggle('is-on', n === cur); p.setAttribute('aria-hidden', n === cur ? 'false' : 'true'); });
        if (url) { url.innerHTML = tabs[cur].getAttribute('data-url') || ''; }
        if (cap) {
            var b = tabs[cur].querySelector('b'), sm = tabs[cur].querySelector('small');
            cap.innerHTML = '<b>' + (b ? b.innerHTML : '') + '</b> <span>' + (sm ? sm.innerHTML : '') + '</span>';
        }
        if (focus) { tabs[cur].focus(); }
    }
    function stop() { if (timer) { clearTimeout(timer); timer = null; } }
    function run(ms) {
        stop();
        if (manual || reduce || !seen) { return; }
        left = ms || TURN; startedAt = Date.now();
        timer = setTimeout(function () { show(cur + 1); run(); }, left);
    }
    function pick(i, focus) {
        manual = true; stop(); box.classList.remove('is-auto', 'is-paused'); show(i, focus);
    }
    tabs.forEach(function (t, n) {
        t.addEventListener('click', function () { pick(n); });
        t.addEventListener('keydown', function (e) {
            var k = e.key;
            if (k === 'ArrowDown' || k === 'ArrowRight') { e.preventDefault(); pick(cur + 1, true); }
            else if (k === 'ArrowUp' || k === 'ArrowLeft') { e.preventDefault(); pick(cur - 1, true); }
            else if (k === 'Home') { e.preventDefault(); pick(0, true); }
            else if (k === 'End') { e.preventDefault(); pick(tabs.length - 1, true); }
        });
    });
    box.addEventListener('mouseenter', function () {
        if (!timer) { return; }
        stop(); left = Math.max(400, left - (Date.now() - startedAt)); box.classList.add('is-paused');
    });
    box.addEventListener('mouseleave', function () {
        if (manual || reduce || !seen) { return; }
        box.classList.remove('is-paused'); run(left);
    });
    show(0);
    if (reduce) { return; }
    box.style.setProperty('--nx-try-t', TURN + 'ms');
    if (!('IntersectionObserver' in window)) { seen = true; box.classList.add('is-auto'); run(); return; }
    new IntersectionObserver(function (es) {
        es.forEach(function (e) {
            if (e.isIntersecting && e.intersectionRatio > .35) {
                if (!seen) { seen = true; if (!manual) { box.classList.add('is-auto'); show(cur); run(); } }
                else if (!manual && !timer) { box.classList.remove('is-paused'); show(cur); run(); }
            } else if (seen) { stop(); }
        });
    }, { threshold: [0, .35, .6] }).observe(box);
}
})();
