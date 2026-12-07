/* ------------------------------------------- home: security and status */
/* The System Status card is the panel's own gauge (pg_health_gauge(98,
   'dash') with its flow), then the checks and a fix; beside it a Security
   Scan run. Each plays when it comes on screen and rests when it leaves. */
(function () {
    'use strict';
    var boxes = document.querySelectorAll('[data-nx-sec]');
    if (!boxes.length) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    function el(tag, cls, html) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (html != null) { e.innerHTML = html; }
        return e;
    }
    function win(url) {
        var w = el('div', 'nx-win');
        w.appendChild(el('div', 'nx-win-top', '<i></i><i></i><i></i><em>' + url + '</em>'));
        return w;
    }
    function num(n) { return Math.round(n).toLocaleString('en-US'); }

    /* the gauge, as the panel writes it for a score of 98 */
    var SKEL = '<div class="pg-health" style="--pg-health-ink:52, 211, 153;--pg-health-ink-text:5, 150, 105;--pg-health-d1:#34d399;--pg-health-l1:#059669;--pg-health-d2:#2dd4bf;--pg-health-l2:#0d9488;--pg-health-d3:#22d3ee;--pg-health-l3:#0891b2;--pg-health-d4:#818cf8;--pg-health-l4:#4f46e5"><div class="pg-health-dial" data-pg-health-score="98"><svg class="pg-health-layer pg-health-layer-base" viewBox="8 8 124 72" aria-hidden="true" focusable="false"><defs><linearGradient id="pg_health_gradient" gradientUnits="userSpaceOnUse" x1="122" y1="70" x2="18.1" y2="73.27"><stop offset="0%" stop-color="var(--pg-health-s1)"/><stop offset="25.44%" stop-color="var(--pg-health-s2)"/><stop offset="74.56%" stop-color="var(--pg-health-s3)"/><stop offset="100%" stop-color="var(--pg-health-s4)"/></linearGradient><linearGradient id="pg_health_gradient_m" gradientUnits="userSpaceOnUse" x1="18" y1="70" x2="121.9" y2="66.73"><stop offset="0%" stop-color="var(--pg-health-s1)"/><stop offset="25.44%" stop-color="var(--pg-health-s2)"/><stop offset="74.56%" stop-color="var(--pg-health-s3)"/><stop offset="100%" stop-color="var(--pg-health-s4)"/></linearGradient><filter id="pg_health_glow" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="4.5"/></filter><filter id="pg_health_bloom" x="-70%" y="-70%" width="240%" height="240%"><feGaussianBlur stdDeviation="9"/></filter><filter id="pg_health_cell_glow" x="-40%" y="-40%" width="180%" height="180%"><feGaussianBlur stdDeviation="2.1"/></filter><clipPath id="pg_health_track_clip" clipPathUnits="userSpaceOnUse"><path clip-rule="evenodd" d="M0 0H140V90H0ZM126.897 66.735a5 5 0 1 0 -10 0a5 5 0 1 0 10 0Z"/></clipPath></defs><g clip-path="url(#pg_health_track_clip)"><circle class="pg-health-track" cx="70" cy="70" r="52" stroke-width="10" stroke-dasharray="3.27 326.73" stroke-dashoffset="-160.09"></circle></g></svg><svg class="pg-health-layer pg-health-layer-bloom" viewBox="8 8 124 72" aria-hidden="true" focusable="false"><circle class="pg-health-bloom" cx="70" cy="70" r="52" stroke-width="10" stroke="url(#pg_health_gradient)" filter="url(#pg_health_bloom)" stroke-dasharray="160.09 326.73"></circle></svg><svg class="pg-health-layer pg-health-layer-glow" viewBox="8 8 124 72" aria-hidden="true" focusable="false"><circle class="pg-health-glow" cx="70" cy="70" r="52" stroke-width="10" stroke="url(#pg_health_gradient)" filter="url(#pg_health_glow)" stroke-dasharray="160.09 326.73"></circle></svg><svg class="pg-health-layer pg-health-layer-halo" viewBox="8 8 124 72" aria-hidden="true" focusable="false"><g class="pg-health-cell-glow" fill="url(#pg_health_gradient_m)" filter="url(#pg_health_cell_glow)">{G}</g></svg><svg class="pg-health-gauge" viewBox="8 8 124 72" role="img" aria-label="Overall System Health 98%"><defs><clipPath id="pg_health_cell_clip" clipPathUnits="userSpaceOnUse"><path d="M13 70A57 57 0 0 1 126.888 66.421A5 5 0 0 1 116.907 67.049A47 47 0 0 0 23 70A5 5 0 0 1 13 70Z"/></clipPath></defs><g class="pg-health-cells" fill="url(#pg_health_gradient_m)" clip-path="url(#pg_health_cell_clip)">{C}</g><circle class="pg-health-inner" cx="70" cy="70" r="42" stroke-width="2" stroke="url(#pg_health_gradient)" stroke-dasharray="129.31 263.89"></circle></svg><div class="pg-health-readout"><div class="pg-health-score">98<span>%</span></div><div class="pg-health-label">Overall System Health</div></div></div></div>';
    function gauge(host, score) {
        var step = 2.6, size = 2.05, half = size / 2, t0 = Math.PI, t1 = Math.PI + Math.PI * score / 100, edge = 6.6;
        var p0x = 70 + 52 * Math.cos(t0), p0y = 70 + 52 * Math.sin(t0), p1x = 70 + 52 * Math.cos(t1), p1y = 70 + 52 * Math.sin(t1);
        var c = '', g = '', i = 0, gx, gy;
        for (gy = 8.0; gy <= 76.0; gy += step) {
            for (gx = 6.0; gx <= 134.0; gx += step) {
                var cx = gx + half, cy = gy + half, dx = cx - 70, dy = cy - 70, rr = Math.sqrt(dx * dx + dy * dy), ang = Math.atan2(dy, dx), on;
                if (ang < 0) { ang += 2 * Math.PI; }
                if (ang >= t0 && ang <= t1) {
                    on = Math.abs(rr - 52) <= edge;
                } else {
                    var a = cx - p0x, b = cy - p0y, d = cx - p1x, f = cy - p1y;
                    on = (a * a + b * b) <= edge * edge || (d * d + f * f) <= edge * edge;
                }
                if (!on) { continue; }
                i++;
                var tm = Math.round((2.6 + ((i * 0.75488) % 1) * 3.0) * 100) / 100;
                var ph = Math.round((((i * 0.61803) % 1) * tm) * 100) / 100;
                var bx = ' x="' + (Math.round(gx * 100) / 100) + '" y="' + (Math.round(gy * 100) / 100) + '" width="2.05" height="2.05" rx="0.45"';
                c += '<rect' + bx + ' style="animation-delay:-' + ph + 's;animation-duration:' + tm + 's"/>';
                g += '<rect' + bx + '/>';
            }
        }
        host.innerHTML = SKEL.replace('{C}', c).replace('{G}', g);
    }

    /* 1. System Status */
    var CHECKS = [
        ['bi-file-earmark-check', 'File integrity', 'all match', 'success'],
        ['bi-shield-check', 'Firewall', 'on', 'success'],
        ['bi-key', 'Password settings', 'strong', 'success'],
        ['bi-lock', 'SSL', '71 days left', 'success'],
        ['bi-filetype-php', 'php.ini', '1 suggestion', 'warning'],
        ['bi-robot', 'Bot filter', 'active', 'success'],
        ['bi-hdd-rack', 'Server rules', 'in place', 'success'],
        ['bi-patch-check', 'CAPTCHA', 'active', 'success'],
        ['bi-database', 'Database', '12 ms', 'success'],
        ['bi-cloud-arrow-up', 'Backup', '3 days ago', 'warning'],
        ['bi-broadcast', 'Search engine ping', 'connected', 'success'],
        ['bi-clock-history', 'Scheduled jobs', 'running', 'success']
    ];
    function status(box) {
        var w = win('yoursite.com/pinegrap/ &rsaquo; <b>System Status</b>');
        var body = el('div', 'nx-sys');
        var g = el('div', 'nx-sys-g');
        gauge(g, 98);
        var score = g.querySelector('.pg-health-score');
        var sum = el('p', 'nx-sys-sum', '');
        var list = el('div', 'pg-checks');
        var chips = CHECKS.map(function (c) {
            var chip = el('span', 'pg-check', '<i class="bi"></i><span class="pg-check-name">' + c[1] + '</span><span class="pg-check-value"></span>');
            list.appendChild(chip);
            return chip;
        });
        var job = el('div', 'nx-sys-job', '<i class="bi bi-cloud-arrow-up"></i><span><b>Backup</b>The last backup is 3 days old.</span><button type="button" class="nx-btn" tabindex="-1">Back up now</button>');
        body.appendChild(g);
        body.appendChild(sum);
        body.appendChild(list);
        body.appendChild(job);
        w.appendChild(body);
        box.appendChild(w);

        var jobText = job.querySelector('span'), jobBtn = job.querySelector('button'), jobIcon = job.querySelector('i');
        function chip(i, state) {
            var c = CHECKS[i], e = chips[i];
            if (state === 'wait') {
                e.className = 'pg-check pg-check-secondary is-wait';
                e.firstChild.className = 'bi bi-arrow-repeat nx-spin';
                e.lastChild.textContent = 'checking';
            } else {
                e.className = 'pg-check pg-check-' + (state || c[3]);
                e.firstChild.className = 'bi ' + c[0];
                e.lastChild.textContent = state === 'success' && i === 9 ? 'just now' : c[2];
            }
        }
        function setScore(v) { score.firstChild.nodeValue = String(Math.round(v)); }
        function counts(fine) { sum.textContent = '12 checks · ' + fine + ' fine · ' + (12 - fine) + (12 - fine === 1 ? ' suggestion' : ' suggestions'); }
        function jobState(s) {
            job.classList.toggle('is-ok', s === 'ok');
            jobBtn.classList.remove('is-press');
            if (s === 'ok') {
                jobIcon.className = 'bi bi-check-circle-fill';
                jobText.innerHTML = '<b>Backup</b>A backup was made just now.';
                jobBtn.style.display = 'none';
            } else {
                jobIcon.className = 'bi bi-cloud-arrow-up';
                jobText.innerHTML = '<b>Backup</b>The last backup is 3 days old.';
                jobBtn.style.display = '';
                jobBtn.disabled = false;
                jobBtn.innerHTML = s === 'busy' ? '<i class="bi bi-arrow-repeat nx-spin"></i>Backing up' : 'Back up now';
            }
        }
        var timers = [];
        function at(ms, fn) { timers.push(window.setTimeout(fn, ms)); }
        box._reset = function () {
            timers.forEach(window.clearTimeout); timers = [];
            CHECKS.forEach(function (c, i) { chip(i, 'wait'); });
            setScore(0); sum.textContent = ''; job.classList.remove('is-in'); jobState('');
        };
        box._final = function () {
            CHECKS.forEach(function (c, i) { chip(i); });
            setScore(98); counts(10); job.classList.add('is-in'); jobState('');
        };
        box._play = function () {
            box._reset();
            var t0 = Date.now();
            (function count() {
                var p = Math.min(1, (Date.now() - t0) / 1700);
                setScore(98 * (1 - Math.pow(1 - p, 3)));
                if (p < 1) { timers.push(window.setTimeout(count, 40)); }
            })();
            CHECKS.forEach(function (c, i) { at(250 + i * 120, function () { chip(i); }); });
            at(1900, function () { counts(10); });
            at(2700, function () { job.classList.add('is-in'); });
            at(4300, function () { jobBtn.classList.add('is-press'); });
            at(4600, function () { jobState('busy'); });
            at(7100, function () { jobState('ok'); chip(9, 'success'); counts(11); });
        };
        box._reset();
    }

    /* 2. Security Scan */
    var FIND = [
        [4, 'Critical', 'A file in the upload folders whose name lets the server run it.', 'data/files/invoice.php.jpg'],
        [3, 'High', 'A picture with PHP code inside.', 'data/files/summer-banner.png', 'What to do: a real picture never holds PHP code. Quarantine the file.'],
        [2, 'Medium', 'A script is loaded from a host the site does not otherwise use.', 'Page · Spring sale']
    ];
    function scan(box) {
        var w = win('Site Settings &rsaquo; Firewall and HTTPS &rsaquo; <b>Security Scan</b>');
        var s = el('div', 'nx-scan');
        s.innerHTML = '<div class="nx-scan-head"><span class="nx-scan-ico"><i class="bi bi-shield-shaded"></i></span><div><b>Security Scan</b><span class="nx-scan-state"></span></div><button type="button" class="nx-btn" tabindex="-1">Scan now</button></div>' +
            '<div class="nx-scan-bar"><i></i></div>' +
            '<div class="nx-scan-parts"><span><i class="bi bi-files"></i>Files <b>0</b></span><span><i class="bi bi-file-earmark-richtext"></i>Stored content <b>0</b></span><span><i class="bi bi-people"></i>Accounts and settings</span></div>' +
            '<ul class="nx-scan-list"></ul>' +
            '<div class="nx-scan-confirm"><p>The file is moved to a folder the server never runs, and the site goes on without it. Restore puts it back.</p><div><button type="button" class="nx-btn" tabindex="-1">Cancel</button><button type="button" class="nx-btn nx-btn-danger" tabindex="-1"><i class="bi bi-archive"></i>Quarantine</button></div></div>' +
            '<p class="nx-scan-foot"><i class="bi bi-robot"></i><span>AI assistants can read the findings through MCP. Quarantine and Ignore stay a person’s clicks.</span></p>';
        w.appendChild(s);
        box.appendChild(w);
        var state = s.querySelector('.nx-scan-state'), now = s.querySelector('.nx-scan-head .nx-btn');
        var parts = s.querySelectorAll('.nx-scan-parts span'), list = s.querySelector('.nx-scan-list'), confirm = s.querySelector('.nx-scan-confirm');
        var rows = FIND.map(function (f) {
            var li = el('li', 'nx-scan-f', '<span class="nx-sev nx-sev-' + f[0] + '">' + f[1] + '</span><div class="nx-scan-txt"><p>' + f[2] + '</p><code>' + f[3] + '</code>' +
                (f[4] ? '<small>' + f[4] + '</small>' : '') + '</div>' +
                '<div class="nx-scan-acts"><button type="button" class="nx-btn" tabindex="-1"><i class="bi bi-archive"></i>Quarantine</button><button type="button" class="nx-btn" tabindex="-1"><i class="bi bi-eye-slash"></i>Ignore</button></div>');
            list.appendChild(li);
            return li;
        });
        if (FIND[2][3].indexOf('Page') === 0) { rows[2].querySelector('.nx-btn').innerHTML = '<i class="bi bi-box-arrow-up-right"></i>Open'; }
        var f = 0, timer = 0;
        function part(i, on, done) { parts[i].classList.toggle('is-on', on); parts[i].classList.toggle('is-done', done); }
        function quarantined(on) {
            var li = rows[1], sev = li.querySelector('.nx-sev'), acts = li.querySelector('.nx-scan-acts');
            li.classList.toggle('is-q', on);
            sev.className = 'nx-sev ' + (on ? 'nx-sev-q' : 'nx-sev-3');
            sev.textContent = on ? 'Quarantined' : 'High';
            acts.innerHTML = on ? '<button type="button" class="nx-btn" tabindex="-1"><i class="bi bi-arrow-counterclockwise"></i>Restore</button>'
                : '<button type="button" class="nx-btn" tabindex="-1"><i class="bi bi-archive"></i>Quarantine</button><button type="button" class="nx-btn" tabindex="-1"><i class="bi bi-eye-slash"></i>Ignore</button>';
        }
        function place() {
            var r = rows[1].getBoundingClientRect(), b = s.getBoundingClientRect();
            confirm.style.top = (r.bottom - b.top + 6) + 'px';
        }
        function draw() {
            var p;
            if (f <= 40) {
                p = f / 40;
                state.textContent = 'Checking files: ' + num(4182 * (1 - Math.pow(1 - p, 2))) + ' so far';
                parts[0].lastChild.textContent = num(4182 * (1 - Math.pow(1 - p, 2)));
                part(0, true, false); part(1, false, false); part(2, false, false);
                s.style.setProperty('--nx-scan', (p * 0.62).toFixed(3));
            } else if (f <= 54) {
                p = (f - 40) / 14;
                state.textContent = 'Reading stored content: ' + num(318 * p) + ' records so far';
                parts[0].lastChild.textContent = num(4182);
                parts[1].lastChild.textContent = num(318 * p);
                part(0, false, true); part(1, true, false); part(2, false, false);
                s.style.setProperty('--nx-scan', (0.62 + p * 0.26).toFixed(3));
            } else if (f <= 61) {
                p = (f - 54) / 7;
                state.textContent = 'Checking accounts and settings';
                parts[1].lastChild.textContent = num(318);
                part(1, false, true); part(2, true, false);
                s.style.setProperty('--nx-scan', (0.88 + p * 0.12).toFixed(3));
            } else {
                state.textContent = 'Finished just now · 3 findings, the worst first';
                part(2, false, true);
                s.style.setProperty('--nx-scan', '1');
            }
            now.innerHTML = f < 62 ? '<i class="bi bi-arrow-repeat nx-spin"></i>Scanning' : 'Scan now';
            rows[0].classList.toggle('is-in', f >= 17);
            rows[1].classList.toggle('is-in', f >= 31);
            rows[2].classList.toggle('is-in', f >= 49);
            var qb = rows[1].querySelector('.nx-scan-acts .nx-btn');
            if (qb) { qb.classList.toggle('is-press', f >= 72 && f < 76); }
            if (f === 76) { place(); }
            confirm.classList.toggle('is-in', f >= 76 && f < 90);
            confirm.querySelector('.nx-btn-danger').classList.toggle('is-press', f >= 86 && f < 90);
            if (f === 90) { quarantined(true); }
            if (f === 0) { quarantined(false); }
        }
        box._reset = function () { window.clearInterval(timer); f = 0; quarantined(false); draw(); };
        box._final = function () { f = 92; quarantined(true); draw(); };
        box._play = function () {
            box._reset();
            timer = window.setInterval(function () {
                f++;
                draw();
                if (f >= 92) { window.clearInterval(timer); }
            }, 110);
        };
        box._reset();
    }

    var make = { status: status, scan: scan };
    Array.prototype.forEach.call(boxes, function (box) {
        var kind = box.getAttribute('data-nx-sec');
        if (!make[kind] || box.childElementCount) { return; }
        make[kind](box);
    });

    function run(box, on) {
        box.classList.toggle('is-run', on);
        if (on === box._on) { return; }
        box._on = on;
        if (reduce) { box._final(); return; }
        if (on) { box._play(); } else { box._reset(); }
    }
    if ('IntersectionObserver' in window && !reduce) {
        var io = new IntersectionObserver(function (entries) {
            entries.forEach(function (e) { run(e.target, e.isIntersecting); });
        }, { threshold: 0.35 });
        Array.prototype.forEach.call(boxes, function (box) { io.observe(box); });
    } else {
        Array.prototype.forEach.call(boxes, function (box) { box.classList.add('is-run'); box._final(); });
    }
    if (window.PgHealthFlow) { window.PgHealthFlow.mount(); }
})();
/* The panel's gauge flow (pinegrap/assets/js/pg_health_flow.js, MIT). */
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The System Status gauge's flow (served as pg_health_flow.min.js, loaded by
 * pg_health_gauge_flow_script() in includes/fn/health_gauge.php). The gauge
 * is written by PHP as SVG and stays complete without this script; with it
 * the bar reads as a slit cut in the card, a sheet of lit data drifting
 * under it and its light leaking out round the slit.
 *
 *   • Four canvases go into the dial, under the SVG that holds the hairline:
 *     the squares, and three smaller copies the stylesheet blurs (halo, glow
 *     and bloom, the same three blurs the SVG layers they replace carry).
 *   • The data is one sheet of squares on the gauge's own grid, drifting up
 *     and to the right. Runs of neighbouring squares are lit together, each
 *     one shimmers, and now and then one flares towards white.
 *   • The pace follows the score: 1.0 unit a second at 10, 4.0 at 50 and 9.0
 *     at 100.
 *   • While a security check is failing (data-pg-health-alert on the dial) a
 *     few squares flare red in spells, whatever the score.
 *
 * Colours and strengths are the stylesheet's (--pg-health-s1..s4 and
 * --pg-health-flow-*, backend_health_flow.src.css), so the theme and the
 * score's palette reach the flow without a word here. A dial off screen is
 * not drawn, reduced motion gets one still frame, and a browser that cannot
 * draw it keeps the SVG.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
!function(){"use strict";if(window.PgHealthFlow)window.PgHealthFlow.mount();else{var t=2*Math.PI,e=124,a=70,i=70,o=2.6,r=1.025,n=Math.cos(-.42),h=Math.sin(-.42),l=0,s=0,c=0,u=0,d=null;L.prototype.size=function(t){var a=Math.max(2,Math.round(e*t)),i=Math.max(2,Math.round(72*a/e));this.c.width===a&&this.c.height===i||(this.c.width=a,this.c.height=i),this.s=a/e},L.prototype.clear=function(){var t=this.ctx;t.setTransform(1,0,0,1,0,0),t.globalAlpha=1,t.globalCompositeOperation="source-over",t.clearRect(0,0,this.c.width,this.c.height)},L.prototype.base=function(){var t=this.s;this.ctx.setTransform(t,0,0,t,-8*t,-8*t)};var f=null;G.prototype.canvases=function(){return[this.bloom.c,this.glow.c,this.halo.c,this.main.c]},G.prototype.resize=function(){var t=this.dial.clientWidth;if(t){var a=t/e,i=Math.min(window.devicePixelRatio||1,2);this.k=a,this.dpr=window.devicePixelRatio||1,this.main.size(a*i),this.plate.size(a*i),this.halo.size(Math.max(1.2,.9*a)),this.glow.size(Math.max(.6,.45*a)),this.bloom.size(Math.max(.4,.3*a)),this.halo.c.style.filter="blur("+(2.1*a).toFixed(2)+"px)",this.glow.c.style.filter="blur("+(4.5*a).toFixed(2)+"px)",this.bloom.c.style.filter="blur("+(9*a).toFixed(2)+"px)",this.stale=!0,this.fresh=!0}else this.k=0},G.prototype.restyle=function(){var t=function(t){for(var e=window.getComputedStyle(t),a=[[34,211,238],[129,140,248],[192,132,252],[232,121,249]],i=[],o=0;o<4;o++)i.push(z(e.getPropertyValue("--pg-health-s"+(o+1)))||a[o]);return{stops:i,floor:R(e,"--pg-health-flow-floor",0),shade:R(e,"--pg-health-flow-shade",.5),rim:R(e,"--pg-health-flow-rim",.3),flare:R(e,"--pg-health-flow-flare",1),alert:z(e.getPropertyValue("--pg-health-flow-alert"))||[255,59,59]}}(this.dial),e=function(t){return t.stops.map(F).join("|")+"|"+[t.floor,t.shade,t.rim,t.flare].join("|")+"|"+F(t.alert)}(t);if(e===this.key)return!1;this.look=t,this.key=e,this.lut.length=0,this.luts.length=0;for(var a=0;a<128;a++){var i=a/127*3,o=Math.min(2,Math.floor(i)),r=i-o,n=t.stops[o],h=t.stops[o+1],l=[n[0]+(h[0]-n[0])*r,n[1]+(h[1]-n[1])*r,n[2]+(h[2]-n[2])*r];this.lut.push(l),this.luts.push(F(l))}return this.stale=!0,this.fresh=!0,!0},G.prototype.sweep=function(e){var o=this.geo,r=this.luts,n=o.reach/t;if(n<.002)return r[0];if(!e.createConicGradient){var h=e.createLinearGradient(o.p0x,o.p0y,o.p1x,o.p1y);return h.addColorStop(0,r[0]),h.addColorStop(1/3,r[42]),h.addColorStop(2/3,r[85]),h.addColorStop(1,r[127]),h}var l=e.createConicGradient(Math.PI,a,i);return l.addColorStop(0,r[0]),l.addColorStop(n/3,r[42]),l.addColorStop(2*n/3,r[85]),l.addColorStop(n,r[127]),l.addColorStop(.94,r[127]),l.addColorStop(.97,r[0]),l.addColorStop(1,r[0]),l},G.prototype.drawPlate=function(){var e=this.plate,a=e.ctx,i=this.geo,o=this.look;e.clear(),e.base(),o.shade>0&&(i.score<100&&(q(a,e.s,O,i,Math.min(1,1.2*o.shade)),a.globalCompositeOperation="destination-out",a.beginPath(),a.arc(i.p1x,i.p1y,5,0,t),a.fillStyle="#000",a.fill(),a.globalCompositeOperation="source-over"),q(a,e.s,k,i,o.shade)),o.rim>0&&(a.beginPath(),k(a,i),a.lineWidth=.3,a.strokeStyle=this.sweep(a),a.globalAlpha=Math.min(1,o.rim),a.stroke(),a.globalAlpha=1),this.stale=!1},G.prototype.tinted=function(t,e,a){var i=this.lut[t],o=this.look.alert,r=i[0]+(o[0]-i[0])*a,n=i[1]+(o[1]-i[1])*a,h=i[2]+(o[2]-i[2])*a;return"rgb("+Math.round(r+(255-r)*e)+","+Math.round(n+(255-n)*e)+","+Math.round(h+(255-h)*e)+")"},G.prototype.collect=function(e){var d=this.geo,f=this.cells,p=this.glints,g=0,m=this.travel*n,v=this.travel*h,w=Math.floor((1-v)/o)-1,M=Math.ceil((69-v)/o),b=Math.floor((5-m)/o),y=Math.ceil((123-m)/o);p.length=0,u=this.red;for(var x=w;x<=M;x++){var P=8+x*o+v+r,S=P-i;if(!(S<-59||S>7))for(var C=b;C<=y;C++){var A=6+C*o+m+r,I=A-a,k=Math.sqrt(I*I+S*S);if(!(k<45.4||k>58.6)){var O=Math.atan2(S,I);if(O<Math.PI/2&&(O+=t),!(O<d.t0-.16||O>d.t1+.16)){var z=E(C,x,e);f[g++]=A,f[g++]=P,f[g++]=z,f[g++]=l,f[g++]=d.reach>0?Math.round(127*Math.max(0,Math.min(1,(O-d.t0)/d.reach))):0,f[g++]=c,s>.05&&p.push(A,P,s)}}}}this.n=g},G.prototype.frame=function(t,e){if(this.k){this.look||this.restyle(),this.stale&&this.drawPlate(),this.collect(t);var a,i=this.geo,o=this.cells,n=this.n,h=this.look,l=this.luts,s=h.floor,c=h.flare,u=this.main,d=u.ctx;for(u.clear(),u.base(),d.save(),d.beginPath(),k(d,i),d.clip(),a=0;a<n;a+=6){var p=o[a+3]*c;d.globalAlpha=o[a+2]+(1-o[a+2])*s,d.fillStyle=p>.01||o[a+5]>.01?this.tinted(o[a+4],Math.min(1,p),o[a+5]):l[o[a+4]],N(d,o[a],o[a+1],r,.45)}if(c>0&&this.glints.length){var g=this.glints,m=function(){if(!f){(f=document.createElement("canvas")).width=f.height=64;var t=f.getContext("2d"),e=t.createRadialGradient(32,32,0,32,32,32);e.addColorStop(0,"rgba(255,255,255,1)"),e.addColorStop(.25,"rgba(255,255,255,.5)"),e.addColorStop(1,"rgba(255,255,255,0)"),t.fillStyle=e,t.fillRect(0,0,64,64)}return f}();for(d.globalCompositeOperation="lighter",a=0;a<g.length;a+=3)d.globalAlpha=Math.min(1,.5*g[a+2]*c),d.drawImage(m,g[a]-3,g[a+1]-3,6,6)}d.restore(),d.globalCompositeOperation="source-over",d.globalAlpha=1,d.setTransform(1,0,0,1,0,0),d.drawImage(this.plate.c,0,0),(e||this.fresh)&&(this.lights(t),this.fresh=!1),this.shown||(this.shown=!0,this.dial.classList.add("is-flowing"))}},G.prototype.lights=function(e){var a,i,o,n=this.geo,h=this.cells,l=this.n,s=this.luts;for((i=this.halo).clear(),i.base(),(o=i.ctx).save(),o.beginPath(),k(o,n),o.clip(),a=0;a<l;a+=6)o.globalAlpha=h[a+2],o.fillStyle=h[a+5]>.01?this.tinted(h[a+4],0,h[a+5]):s[h[a+4]],N(o,h[a],h[a+1],r,0);o.restore();var c=.9333-.0667*Math.cos(t*(e+2.4)/5.1);for((i=this.glow).clear(),i.base(),(o=i.ctx).save(),o.beginPath(),k(o,n),o.clip(),a=0;a<l;a+=6)o.globalAlpha=Math.min(1,.42+.72*h[a+2])*c,o.fillStyle=h[a+5]>.01?this.tinted(h[a+4],0,h[a+5]):s[h[a+4]],N(o,h[a],h[a+1],1.36,0);o.restore(),(i=this.bloom).clear(),i.ctx.globalAlpha=.8889-.1111*Math.cos(t*(e+6.1)/7.1),i.ctx.drawImage(this.glow.c,0,0,i.c.width,i.c.height)},G.prototype.remove=function(){this.canvases().forEach(function(t){t.parentNode&&t.parentNode.removeChild(t)}),this.dial.classList.remove("is-flowing"),"on"===this.dial.getAttribute("data-pg-health-flow")&&this.dial.removeAttribute("data-pg-health-flow")};var p=[],g=!1,m=0,v=0,w=!1,M=window.matchMedia?window.matchMedia("(prefers-reduced-motion: reduce)"):null,b=null,y=null,x=!1;window.PgHealthFlow={mount:K},"loading"===document.readyState?document.addEventListener("DOMContentLoaded",K):K()}function P(t){return t=Math.imul(2654435769^t,2246822507),t^=t>>>13,t=Math.imul(t,3266489909),((t^=t>>>16)>>>0)/4294967296}function S(t,e){return P(Math.imul(t,73856093)^Math.imul(e,19349663))}function C(t,e,a){return P(Math.imul(t,73856093)^Math.imul(e,19349663)^Math.imul(a,83492791))}function A(t,e){var a=Math.floor(t),i=t-a,o=i*i*(3-2*i);return S(a,e)*(1-o)+S(a+1,e)*o}function I(t,e,a){var i=Math.max(0,Math.min(1,(a-t)/(e-t)));return i*i*(3-2*i)}function E(e,a,i){var o=16*a,r=I(.4,.5,.65*A(.21*e,o+1)+.35*A(.53*e,o+2)),n=.1+.14*S(e,o+3),h=n+(.78+.22*S(e,o+4)-n)*r;S(e,o+5)>.94&&(h=Math.max(h,.95)),h*=1-.3*(.5+.5*Math.sin(i*(1+1.8*S(e,o+6))+t*S(e,o+7))),l=.8*Math.max(0,h-.72),s=0;var d=i/1.2+S(e,o+8),f=Math.floor(d);if(C(e,o+9,f)<.012){var p=Math.sin(Math.PI*(d-f));p*=p,h=Math.min(1,h+.9*p),l=Math.max(l,.8*p),s=p}if(c=0,u>0){var g=i/1.5+S(e,o+10),m=Math.floor(g),v=1.5*(m-S(e,o+10)),w=I(.45,.8,.5+.5*Math.sin(t*v/7));if(C(e,o+11,m)<w*u){var M=Math.sin(Math.PI*(g-m));M*=M,h=Math.min(1,h+M),c=M,l*=1-M}}return h}function k(e,o){e.moveTo(a+57*Math.cos(o.t0),i+57*Math.sin(o.t0)),e.arc(a,i,57,o.t0,o.t1,!1),e.arc(o.p1x,o.p1y,5,o.t1,o.t1+Math.PI,!1),e.arc(a,i,47,o.t1,o.t0,!0),e.arc(o.p0x,o.p0y,5,o.t0+Math.PI,o.t0+t,!1),e.closePath()}function O(e,o){e.moveTo(a+57*Math.cos(o.t1),i+57*Math.sin(o.t1)),e.arc(a,i,57,o.t1,t,!1),e.arc(122,i,5,0,Math.PI,!1),e.arc(a,i,47,t,o.t1,!0),e.closePath()}function z(t){d||(d=document.createElement("canvas").getContext("2d")),d.fillStyle="#000001",d.fillStyle=String(t).trim();var e=String(d.fillStyle);if("#000001"===e)return null;if("#"===e.charAt(0))return[parseInt(e.substr(1,2),16),parseInt(e.substr(3,2),16),parseInt(e.substr(5,2),16)];var a=e.match(/[\d.]+/g);return a&&a.length>=3?[Number(a[0]),Number(a[1]),Number(a[2])]:null}function F(t){return"rgb("+Math.round(t[0])+","+Math.round(t[1])+","+Math.round(t[2])+")"}function R(t,e,a){var i=parseFloat(t.getPropertyValue(e));return isNaN(i)?a:i}function L(t){this.c=t,this.ctx=t.getContext("2d"),this.s=1}function N(t,e,a,i,o){o&&t.roundRect?(t.beginPath(),t.roundRect(e-i,a-i,2*i,2*i,o),t.fill()):t.fillRect(e-i,a-i,2*i,2*i)}function q(t,e,a,i,o){t.save(),t.beginPath(),a(t,i),t.clip(),t.shadowColor="rgba(0,0,0,"+o+")",t.shadowBlur=1.5*e,t.shadowOffsetX=0,t.shadowOffsetY=.7*e,t.beginPath(),t.rect(-32,-32,204,152),a(t,i),t.fillStyle="#000",t.fill("evenodd"),t.restore()}function T(t,e,a){var i=document.createElement("canvas");return i.className="pg-health-flow pg-health-flow-"+e,i.setAttribute("aria-hidden","true"),t.insertBefore(i,a),new L(i)}function G(t){var e=t.querySelector(".pg-health-gauge"),o=Math.max(0,Math.min(100,parseInt(t.getAttribute("data-pg-health-score"),10)||0));this.dial=t,this.geo=function(t){var e=Math.PI*t/100,o=Math.PI,r=Math.PI+e;return{score:t,reach:e,t0:o,t1:r,p0x:a+52*Math.cos(o),p0y:i+52*Math.sin(o),p1x:a+52*Math.cos(r),p1y:i+52*Math.sin(r)}}(o),this.speed=function(t){return t*t/3600+7*t/120+7/18}(o),this.red="1"===t.getAttribute("data-pg-health-alert")?Math.min(.2,3/Math.max(12,2.35*o)):0,this.bloom=T(t,"bloom",e),this.glow=T(t,"glow",e),this.halo=T(t,"halo",e),this.main=T(t,"cells",e),this.plate=new L(document.createElement("canvas")),this.cells=[],this.n=0,this.glints=[],this.lut=[],this.luts=[],this.look=null,this.key="",this.k=0,this.dpr=0,this.travel=0,this.seen=!0,this.stale=!0,this.fresh=!0,this.shown=!1}function H(){return!(!M||!M.matches)}function V(t){for(var e=0;e<p.length;e++)if(p[e].dial===t)return p[e];return null}function j(t){var e=p.indexOf(t);-1!==e&&p.splice(e,1),b&&b.unobserve(t.dial),y&&y.unobserve(t.dial),t.remove()}function B(t,e){try{t.frame(m,e)}catch(e){t.dial.setAttribute("data-pg-health-flow","off"),j(t)}}function W(){for(var t=p.length-1;t>=0;t--)document.documentElement.contains(p[t].dial)||j(p[t])}function D(t){g=!1,W();var e,a=!1;for(e=0;e<p.length;e++)a=a||p[e].seen;if(a&&!H()&&(g=!0,window.requestAnimationFrame(D),!(t-v<28))){var i=Math.min(.1,Math.max(0,(t-v)/1e3));for(v=t,m+=i,w=!w,e=p.length-1;e>=0;e--){var o=p[e];o.seen&&(o.travel+=i*o.speed,B(o,w))}}}function X(){g||H()||!p.length||(g=!0,v=window.performance.now(),window.requestAnimationFrame(D))}function Y(t){B(t,!0),X()}function J(){p.slice().forEach(function(t){t.restyle()&&Y(t)})}function K(){W();var t=document.querySelectorAll(".pg-health-dial[data-pg-health-score]:not([data-pg-health-flow])");t.length&&function(){if(!window.requestAnimationFrame||!window.performance||!Math.imul)return!1;if(window.matchMedia&&window.matchMedia("(forced-colors: active)").matches)return!1;var t=document.createElement("canvas");return!(!t.getContext||!t.getContext("2d"))}()&&(!b&&"IntersectionObserver"in window&&(b=new IntersectionObserver(function(t){t.forEach(function(t){var e=V(t.target);e&&(e.seen=t.isIntersecting)}),X()})),!y&&"ResizeObserver"in window&&(y=new ResizeObserver(function(t){t.forEach(function(t){var e=V(t.target);e&&(e.resize(),Y(e))})})),function(){if(!x&&(x=!0,"MutationObserver"in window&&new MutationObserver(J).observe(document.documentElement,{attributes:!0,attributeFilter:["data-bs-theme","class"]}),window.addEventListener("resize",function(){var t=window.devicePixelRatio||1;p.slice().forEach(function(e){y&&e.dpr===t||(e.resize(),Y(e))})}),M)){var t=function(){p.slice().forEach(Y)};M.addEventListener?M.addEventListener("change",t):M.addListener&&M.addListener(t)}}(),Array.prototype.forEach.call(t,function(t){if(t.querySelector(".pg-health-gauge")){t.setAttribute("data-pg-health-flow","on");var e=new G(t);p.push(e);try{e.resize(),e.restyle()}catch(a){return t.setAttribute("data-pg-health-flow","off"),void j(e)}b&&b.observe(t),y&&y.observe(t),Y(e)}}))}}();
