/* Home "One package instead of a plugin stack": count the plugin stack up row by row. */
(function () {
    var box = document.querySelector('[data-nx-cmp]');
    if (!box) { return; }
    var rows = box.querySelectorAll('tbody tr');
    var plugs = box.querySelectorAll('.nx-plug');
    var num = box.querySelector('[data-nx-cmp-n]');
    var wait = box.querySelector('[data-nx-cmp-w]');
    var them = box.querySelector('.nx-cmp-tot.is-them');
    var total = plugs.length + 1;
    var timers = [];
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function each(list, fn) { Array.prototype.forEach.call(list, fn); }
    function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
    function stop() { timers.forEach(clearTimeout); timers = []; }
    function updates() {
        var n = 0;
        each(plugs, function (p, i) {
            if (i % 3 === 1) { n++; later(function () { p.classList.add('is-upd'); }, 300 + n * 220); }
        });
        wait.textContent = n;
    }
    function final() {
        stop();
        box.classList.remove('is-armed');
        each(rows, function (r) { r.classList.add('is-on'); });
        each(plugs, function (p, i) { p.classList.add('is-on'); if (i % 3 === 1) { p.classList.add('is-upd'); } });
        num.textContent = total;
        box.classList.add('is-done');
    }
    function reset() {
        stop();
        box.classList.add('is-armed');
        box.classList.remove('is-done');
        each(rows, function (r) { r.classList.remove('is-on'); });
        each(plugs, function (p) { p.classList.remove('is-on', 'is-upd'); });
        num.textContent = 1;
    }
    function run() {
        reset();
        var t = 250, count = 1;
        each(rows, function (r) {
            later(function () { r.classList.add('is-on'); }, t);
            t += 120;
            each(r.querySelectorAll('.nx-plug'), function (p) {
                later(function () {
                    p.classList.add('is-on');
                    count++;
                    num.textContent = count;
                    them.classList.remove('is-bump'); void them.offsetWidth; them.classList.add('is-bump');
                }, t);
                t += 100;
            });
            t += 40;
        });
        later(function () { box.classList.add('is-done'); updates(); }, t + 200);
    }
    if (reduce || !('IntersectionObserver' in window)) { final(); return; }
    reset();
    var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { run(); } else if (e.boundingClientRect.top > 0) { reset(); } });
    }, { threshold: 0.3 });
    io.observe(box);
})();
