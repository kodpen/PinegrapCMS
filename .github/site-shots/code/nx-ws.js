/* ------------------------------------------------- home: Workspace frame */
/* The list is a set of tabs: each item shows its screenshot in the frame.
   While the frame is on screen and nobody is pointing at it, the next item
   follows by itself; a click or a key stops that. */
(function () {
    'use strict';
    var root = document.querySelector('[data-nx-ws]');
    if (!root) { return; }
    var items = root.querySelectorAll('.nx-ws-list > li');
    var shots = root.querySelectorAll('.nx-ws-shot');
    if (!items.length || items.length !== shots.length) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var list = root.querySelector('.nx-ws-list');
    var cur = -1, timer = null, auto = !reduce, inView = false, held = false, T = 6500;
    list.setAttribute('role', 'tablist');
    list.setAttribute('aria-label', 'What the Workspace does');
    Array.prototype.forEach.call(items, function (li, i) {
        li.id = li.id || ('nx-ws-t' + i);
        shots[i].id = shots[i].id || ('nx-ws-p' + i);
        li.setAttribute('role', 'tab');
        li.setAttribute('aria-controls', shots[i].id);
        shots[i].setAttribute('role', 'tabpanel');
        shots[i].setAttribute('aria-labelledby', li.id);
        li.addEventListener('click', function () { stop(); show(i, true); });
        li.addEventListener('keydown', function (e) {
            var k = e.key, n = null;
            if (k === 'ArrowDown' || k === 'ArrowRight') { n = (i + 1) % items.length; }
            if (k === 'ArrowUp' || k === 'ArrowLeft') { n = (i - 1 + items.length) % items.length; }
            if (k === 'Home') { n = 0; }
            if (k === 'End') { n = items.length - 1; }
            if (k === 'Enter' || k === ' ') { e.preventDefault(); stop(); show(i, true); return; }
            if (n !== null) { e.preventDefault(); stop(); show(n, true); items[n].focus(); }
        });
    });
    function show(i, byHand) {
        if (i === cur) { return; }
        cur = i;
        Array.prototype.forEach.call(items, function (li, k) {
            var on = k === i;
            li.classList.toggle('is-on', on);
            li.setAttribute('aria-selected', on ? 'true' : 'false');
            li.setAttribute('tabindex', on ? '0' : '-1');
            shots[k].classList.toggle('is-on', on);
            shots[k].hidden = false;
            shots[k].setAttribute('aria-hidden', on ? 'false' : 'true');
        });
        if (byHand && window.innerWidth < 992 && items[i].scrollIntoView) {
            list.scrollTo({ left: items[i].offsetLeft - list.offsetLeft, behavior: 'smooth' });
        }
        // restart the progress bar
        var li = items[i]; li.style.animation = 'none'; void li.offsetWidth; li.style.animation = '';
        plan();
    }
    function plan() {
        window.clearTimeout(timer);
        root.classList.toggle('is-auto', auto && inView);
        if (auto && inView && !held) { timer = window.setTimeout(function () { show((cur + 1) % items.length); }, T); }
    }
    function stop() { auto = false; root.classList.remove('is-auto'); window.clearTimeout(timer); }
    root.style.setProperty('--nx-ws-t', (T / 1000) + 's');
    root.addEventListener('mouseenter', function () { held = true; root.classList.add('is-held'); window.clearTimeout(timer); });
    root.addEventListener('mouseleave', function () { held = false; root.classList.remove('is-held'); if (auto && inView) { var li = items[cur]; li.classList.remove('is-on'); void li.offsetWidth; li.classList.add('is-on'); plan(); } });
    if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (es) { inView = es[0].isIntersecting; plan(); }, { threshold: 0.35 }).observe(root.querySelector('.nx-ws-stage'));
    }
    show(0);
})();
