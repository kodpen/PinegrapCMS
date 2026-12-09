/* ------------------------------------------------ download: four ways in */
/* The ways take turns while the section is on screen; the terminal types the
   steps of the chosen way. A click or the arrow keys pick a way and stop the
   turns. The server check, the wizard strip and the update card run once
   when they come into view. */
(function () {
    'use strict';
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var REPO = 'https://github.com/kodpen/PinegrapCMS';
    var CLONE = 'git clone ' + REPO + '.git';

    function onView(el, fn, ratio) {
        if (!el) { return; }
        if (reduce || !('IntersectionObserver' in window)) { fn(); return; }
        var io = new IntersectionObserver(function (es) {
            es.forEach(function (e) { if (e.isIntersecting && e.intersectionRatio >= (ratio || .3)) { io.disconnect(); fn(); } });
        }, { threshold: [0, .3, .5] });
        io.observe(el);
    }

    /* ---------------------------------------------- ways + terminal */
    var box = document.getElementById('nx-dl-ways');
    if (box) {
        var WAYS = {
            zip: {
                t: 'Release archive',
                go: [REPO + '/releases/latest', 'bi-file-earmark-zip', 'Latest release on GitHub'],
                l: [['say', 'Download the ZIP of the latest release from GitHub'], ['say', 'Unpack it on your computer'],
                    ['say', 'Upload the files over FTP or the file manager of your hosting panel'], ['say', 'Open your-domain.com/pinegrap/install/'],
                    ['ok', 'The installation wizard opens']]
            },
            assistant: {
                t: 'download_assistant.php',
                go: ['https://raw.githubusercontent.com/kodpen/PinegrapCMS/main/download_assistant.php', 'bi-download', 'Get download_assistant.php'],
                l: [['say', 'Upload download_assistant.php to your web root'], ['say', 'Open your-domain.com/download_assistant.php'],
                    ['say', 'Click Install: the latest stable release goes into pinegrap/'], ['ok', 'The installation wizard opens'],
                    ['say', 'Later, the same file updates the site']]
            },
            docker: {
                t: 'Terminal',
                go: [REPO + '#try-it-with-docker', 'bi-box-seam', 'Docker in the README'],
                l: [['cmd', CLONE + ' && cd PinegrapCMS'], ['cmd', 'docker compose -f docker/docker-compose.yml up -d'],
                    ['ok', 'web, app, cron and MariaDB 10.11 started'], ['say', 'Open http://localhost:8080/pinegrap/install/ (database host: db)']]
            },
            git: {
                t: 'Terminal',
                go: [REPO, 'bi-github', 'Repository on GitHub'],
                l: [['cmd', 'cd /var/www/html'], ['cmd', CLONE + ' .'], ['say', 'Create an empty MySQL or MariaDB database'],
                    ['say', 'Open your-domain.com/pinegrap/install/'], ['ok', 'The installation wizard opens']]
            }
        };
        var tabs = Array.prototype.slice.call(box.querySelectorAll('[role=tab]'));
        var term = box.querySelector('.nx-dl-term');
        var lines = box.querySelector('.nx-dl-lines');
        var title = box.querySelector('.nx-dl-term-t');
        var copy = box.querySelector('.nx-dl-copy');
        var go = box.querySelector('.nx-dl-go');
        var TURN = 7000, cur = 0, timer = null, typing = null, seen = false, manual = false, left = TURN, startedAt = 0;

        var stopType = function () { if (typing) { clearTimeout(typing); typing = null; } };
        var type = function (way) {
            stopType();
            lines.innerHTML = '';
            var items = way.l.map(function (l) {
                var li = document.createElement('li'), sp = document.createElement('span');
                li.className = l[0] === 'cmd' ? '' : 'is-' + l[0];
                li.appendChild(sp); lines.appendChild(li);
                return { li: li, sp: sp, s: l[1], cmd: l[0] === 'cmd' };
            });
            if (reduce || !seen) {
                items.forEach(function (it) { it.sp.textContent = it.s; it.li.classList.add('is-on'); });
                return;
            }
            var i = 0, c = 0;
            var step = function () {
                if (i >= items.length) { return; }
                var it = items[i];
                if (c === 0) { it.li.classList.add('is-on', 'is-typing'); }
                if (it.cmd) {
                    c = Math.min(it.s.length, c + 2);
                    it.sp.textContent = it.s.slice(0, c);
                    if (c < it.s.length) { typing = setTimeout(step, 22); return; }
                } else {
                    it.sp.textContent = it.s;
                }
                it.li.classList.remove('is-typing');
                i++; c = 0;
                typing = setTimeout(step, it.cmd ? 380 : 520);
            };
            typing = setTimeout(step, 250);
        };
        var show = function (i, focus) {
            cur = (i + tabs.length) % tabs.length;
            tabs.forEach(function (t, n) {
                var on = n === cur;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                var em = t.querySelector('em');
                if (em && on) { em.style.display = 'none'; void em.offsetWidth; em.style.display = ''; }
            });
            var key = tabs[cur].getAttribute('data-way'), way = WAYS[key];
            if (!way) { return; }
            title.textContent = way.t;
            var cmds = way.l.filter(function (l) { return l[0] === 'cmd'; }).map(function (l) { return l[1]; });
            copy.hidden = !cmds.length;
            copy.setAttribute('data-text', cmds.join('\n'));
            go.href = way.go[0];
            go.innerHTML = '<i class="bi ' + way.go[1] + '" aria-hidden="true"></i><span></span>';
            go.querySelector('span').textContent = way.go[2];
            if (tabs[cur].id) { term.setAttribute('aria-labelledby', tabs[cur].id); }
            type(way);
            if (focus) { tabs[cur].focus(); }
        };
        var stop = function () { if (timer) { clearTimeout(timer); timer = null; } };
        var run = function (ms) {
            stop();
            if (manual || reduce || !seen) { return; }
            left = ms || TURN; startedAt = Date.now();
            timer = setTimeout(function () { show(cur + 1); run(); }, left);
        };
        var pick = function (i, focus) { manual = true; stop(); box.classList.remove('is-auto', 'is-paused'); show(i, focus); };
        tabs.forEach(function (t, n) {
            t.id = t.id || 'nx-dl-way-' + t.getAttribute('data-way');
            t.addEventListener('click', function () { pick(n); });
            t.addEventListener('keydown', function (e) {
                var k = e.key;
                if (k === 'ArrowDown' || k === 'ArrowRight') { e.preventDefault(); pick(cur + 1, true); }
                else if (k === 'ArrowUp' || k === 'ArrowLeft') { e.preventDefault(); pick(cur - 1, true); }
                else if (k === 'Home') { e.preventDefault(); pick(0, true); }
                else if (k === 'End') { e.preventDefault(); pick(tabs.length - 1, true); }
            });
        });
        copy.addEventListener('click', function () {
            var txt = copy.getAttribute('data-text') || '', lab = copy.querySelector('span');
            var done = function () { lab.textContent = 'Copied'; setTimeout(function () { lab.textContent = 'Copy'; }, 1600); };
            if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(txt).then(done, function () {}); }
        });
        box.addEventListener('mouseenter', function () {
            if (!timer) { return; }
            stop(); left = Math.max(400, left - (Date.now() - startedAt)); box.classList.add('is-paused');
        });
        box.addEventListener('mouseleave', function () {
            if (manual || reduce || !seen) { return; }
            box.classList.remove('is-paused'); run(left);
        });
        box.addEventListener('focusin', function () { if (timer) { stop(); box.classList.add('is-paused'); } });
        show(0);
        if (!reduce) {
            box.style.setProperty('--nx-dl-t', TURN + 'ms');
            onView(box, function () { seen = true; box.classList.add('is-auto'); show(cur); run(); }, .35);
        }
    }

    /* ---------------------------------------------- server check */
    var chk = document.getElementById('nx-dl-check');
    if (chk) {
        var items = Array.prototype.slice.call(chk.querySelectorAll('.nx-dl-check-list li'));
        var state = chk.querySelector('.nx-dl-check-s');
        var finish = function () {
            items.forEach(function (li) { li.classList.remove('is-now'); li.classList.add('is-done'); });
            chk.classList.add('is-done');
            if (state) { state.textContent = items.length + ' of ' + items.length + ' passed'; }
        };
        onView(chk, function () {
            if (reduce) { finish(); return; }
            var i = 0;
            var next = function () {
                if (i > 0) { items[i - 1].classList.remove('is-now'); items[i - 1].classList.add('is-done'); }
                if (i >= items.length) { finish(); return; }
                items[i].classList.add('is-now');
                if (state) { state.textContent = 'Checking ' + (i + 1) + ' of ' + items.length + '…'; }
                i++;
                setTimeout(next, 420);
            };
            setTimeout(next, 300);
        });
    }

    /* ---------------------------------------------- wizard strip */
    var wiz = document.getElementById('nx-dl-wiz');
    if (wiz) {
        var steps = Array.prototype.slice.call(wiz.querySelectorAll('span'));
        var paint = function (n) {
            steps.forEach(function (s, i) { s.classList.toggle('is-done', i < n); s.classList.toggle('is-now', i === n); });
        };
        onView(wiz, function () {
            if (reduce) { paint(steps.length); return; }
            var n = 0;
            var tick = function () {
                paint(n);
                n = n >= steps.length ? 0 : n + 1;
                setTimeout(tick, n === 0 ? 2600 : 900);
            };
            tick();
        }, .5);
    }

    /* ---------------------------------------------- update card */
    var upd = document.getElementById('nx-dl-upd');
    if (upd) {
        var rows = Array.prototype.slice.call(upd.querySelectorAll('ol > li'));
        var bar = upd.querySelector('.nx-dl-upd-bar');
        var set = function (n) {
            rows.forEach(function (r, i) { r.classList.toggle('is-done', i < n); r.classList.toggle('is-now', i === n); });
            if (bar) { bar.style.setProperty('--p', String(n / rows.length)); }
            upd.classList.toggle('is-run', n < rows.length);
        };
        onView(upd, function () {
            if (reduce) { set(rows.length); return; }
            var n = 0;
            var tick = function () {
                set(n);
                if (n < rows.length) { n++; setTimeout(tick, 1100); }
            };
            tick();
        }, .4);
    }
})();
