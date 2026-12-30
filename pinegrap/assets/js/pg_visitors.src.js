/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Visitors screen (visitors.php): the strip of tabs, the period field's
 * menu, and every [data-pg-chart] canvas is drawn with Chart.js
 * from the JSON next to it (pg_visitors_chart(), includes/visitors/shell.php),
 * again when the theme changes. Colours are the theme's ink tokens, resolved
 * through a probe element: Chart.js cannot read light-dark() text. The parts
 * a long period leaves for later ([data-pg-visitors-later],
 * includes/visitors/later.php) are asked for one after another.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var charts = [];

    // ── Tabs and the period field ─────────────────────────────────────────

    // A link from before the tabs names a section by its anchor alone; the
    // address of the tab that shows it is in the page. true when it leaves.
    function followAnchor() {
        var main = document.querySelector('[data-pg-visitors-anchors]');
        var map = main ? JSON.parse(main.getAttribute('data-pg-visitors-anchors')) : {};
        var name = window.location.hash.slice(1);

        if (!name || !Object.prototype.hasOwnProperty.call(map, name)) {
            return false;
        }

        window.location.replace(map[name]);

        return true;
    }

    // The open tab, and the chosen kind of the records table, is brought into
    // view where its strip scrolls sideways, and the strip's end fades while
    // there is more after it.
    function tabStrips(root) {
        root.querySelectorAll('.pg-visitors-tabs .pg-seg').forEach(tabStrip);
    }

    function tabStrip(strip) {
        var open = strip.querySelector('.is-active');

        var fade = function () {
            strip.classList.toggle('has-more', strip.scrollLeft + strip.clientWidth < strip.scrollWidth - 2);
        };

        if (open) {
            strip.scrollLeft = open.offsetLeft - (strip.clientWidth - open.offsetWidth) / 2;
        }

        strip.addEventListener('scroll', fade, { passive: true });
        window.addEventListener('resize', fade);
        fade();
    }

    function periodField() {
        var field = document.getElementById('pg_visitors_when');

        if (!field) {
            return;
        }

        var box = field.parentNode;
        var row = box.querySelector('[data-pg-visitors-range]');
        var range = document.getElementById('pg_visitors_range');
        var compare = box.querySelector('[data-pg-visitors-go]');

        row.addEventListener('click', function () {
            range.hidden = !range.hidden;
            row.setAttribute('aria-expanded', range.hidden ? 'false' : 'true');

            if (!range.hidden) {
                range.querySelector('.pg-input').focus();
            }
        });

        compare.addEventListener('change', function () {
            window.location.assign(compare.getAttribute('data-pg-visitors-go'));
        });

        // The calendar of a date field stands outside the menu: a click in it
        // does not close the menu.
        document.addEventListener('hide.bs.menu', function (event) {
            var click = event.clickEvent;

            if (click && box.contains(event.target) && click.target.closest && click.target.closest('[data-vc]')) {
                event.preventDefault();
            }
        });
    }

    // ── Long lists ────────────────────────────────────────────────────────

    // A table drawn with a limit (pg_visitors_table()) shows its first rows;
    // its button shows the rest and folds them away again.
    function moreButtons() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-pg-more]') : null;

            if (!button) {
                return;
            }

            var table = document.getElementById(button.getAttribute('data-pg-more'));

            if (!table) {
                return;
            }

            if (!button.hasAttribute('data-pg-all')) {
                button.setAttribute('data-pg-all', button.textContent);
            }

            var open = table.classList.toggle('is-collapsed') === false;

            button.setAttribute('aria-expanded', open ? 'true' : 'false');
            button.textContent = open ? button.getAttribute('data-pg-fewer') : button.getAttribute('data-pg-all');
        });
    }

    // A page's records in the Clicks list: the button of its row shows them.
    function unfoldButtons() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-pg-unfold]') : null;
            var rows = button ? document.getElementById(button.getAttribute('aria-controls')) : null;

            if (rows) {
                rows.hidden = !rows.hidden;
                button.setAttribute('aria-expanded', rows.hidden ? 'false' : 'true');
            }
        });
    }

    // ── Charts ────────────────────────────────────────────────────────────

    // A colour of the theme with some transparency, for an area under a line.
    function translucent(colour, alpha) {
        var parts = String(colour).match(/[\d.]+/g);

        return (parts && parts.length >= 3)
            ? 'rgba(' + parts[0] + ', ' + parts[1] + ', ' + parts[2] + ', ' + alpha + ')'
            : colour;
    }

    function inks() {
        var probe = document.createElement('span');
        var names = ['--pg-primary-ink', '--pg-secondary-ink', '--pg-success-ink', '--pg-warning-ink', '--pg-danger-ink', '--pg-info-ink'];
        var resolve = function (name) {
            probe.style.color = 'var(' + name + ')';
            return getComputedStyle(probe).color;
        };

        document.body.appendChild(probe);

        var colours = {
            text: resolve('--pg-fg-2'),
            grid: resolve('--pg-border-color-translucent'),
            series: names.map(resolve)
        };

        probe.remove();

        return colours;
    }

    function draw() {
        if (typeof Chart === 'undefined') {
            return;
        }

        charts.forEach(function (chart) {
            chart.destroy();
        });
        charts = [];

        var colours = inks();
        var locale = document.documentElement.lang || undefined;
        var format = function (value) {
            return Number(value).toLocaleString(locale, { maximumFractionDigits: 1 });
        };
        var withUnit = function (value, unit) {
            return format(value) + (unit ? ' ' + unit : '');
        };

        document.querySelectorAll('canvas[data-pg-chart]').forEach(function (canvas) {
            var source = document.getElementById(canvas.getAttribute('data-pg-chart'));
            var data;

            try {
                data = JSON.parse(source ? source.textContent : '');
            } catch (e) {
                return;
            }

            // Of a chart with a measure switch, the chosen measure's series.
            var group = document.querySelector('[data-pg-chart-switch="' + canvas.id + '"] .is-active');

            if (group) {
                data.series = data.series.filter(function (series) {
                    return series.group === group.getAttribute('data-pg-chart-group');
                });
            }

            // A card whose head names the lines needs no legend under them.
            var headed = !!group || !!data.headed;
            var right = false;
            // An axis is written in the unit of its first series.
            var units = { left: null, right: null };
            var line = (data.type === 'line');
            // A dot on every day of a month is noise: points show on hover
            // only, unless the line has a handful of them.
            var points = (data.labels.length <= 14) ? 2 : 0;
            var datasets = data.series.map(function (series, index) {
                var colour = (headed && series.dashed) ? colours.text : colours.series[index % colours.series.length];

                right = right || (series.axis === 'right');

                if (units[series.axis] === null) {
                    units[series.axis] = series.unit || '';
                }

                return {
                    label: series.label,
                    data: series.data,
                    unit: series.unit || '',
                    yAxisID: series.axis,
                    borderColor: colour,
                    // The first line of a chart sits on a light area of its
                    // own colour; the others, and the earlier period, do not.
                    backgroundColor: (line && (index === 0) && !series.dashed) ? translucent(colour, 0.12) : colour,
                    fill: (line && (index === 0) && !series.dashed) ? 'origin' : false,
                    borderWidth: series.dashed ? 1.5 : 2,
                    borderDash: series.dashed ? [5, 4] : [],
                    pointStyle: 'circle',
                    pointRadius: points,
                    pointHoverRadius: 4,
                    tension: 0.3,
                    spanGaps: false
                };
            });

            var axis = function (position, shown) {
                return {
                    position: position,
                    display: shown,
                    beginAtZero: true,
                    border: { display: false },
                    grid: { color: colours.grid, drawOnChartArea: position === 'left', drawTicks: false },
                    ticks: { color: colours.text, padding: 8, maxTicksLimit: 5, callback: function (value) { return withUnit(value, units[position]); } }
                };
            };

            charts.push(new Chart(canvas, {
                type: data.type,
                data: { labels: data.labels, datasets: datasets },
                options: {
                    maintainAspectRatio: false,
                    animation: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: !headed && (datasets.length > 1), position: 'bottom', align: 'start', labels: { color: colours.text, usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 16 } },
                        tooltip: {
                            callbacks: {
                                label: function (ctx) { return ctx.dataset.label + ': ' + withUnit(ctx.parsed.y, ctx.dataset.unit); },
                                footer: function (items) {
                                    var notes = data.notes || [];

                                    return (items.length && notes[items[0].dataIndex]) ? String(notes[items[0].dataIndex]).split('\n') : '';
                                }
                            }
                        }
                    },
                    scales: {
                        // Level day labels, as many as fit: thirty slanted
                        // dates were the busiest part of the screen.
                        x: { border: { display: false }, grid: { display: false }, ticks: { color: colours.text, maxRotation: 0, autoSkip: true, autoSkipPadding: 24 } },
                        left: axis('left', true),
                        right: axis('right', right)
                    }
                }
            }));
        });
    }

    function watchTheme() {
        var pending = null;
        var redraw = function () {
            clearTimeout(pending);
            pending = setTimeout(draw, 50);
        };

        new MutationObserver(redraw).observe(document.documentElement, { attributes: true, attributeFilter: ['data-bs-theme'] });

        if (window.matchMedia) {
            var media = window.matchMedia('(prefers-color-scheme: dark)');

            if (media.addEventListener) {
                media.addEventListener('change', redraw);
            }
        }
    }

    // ── Parts that come after the page ────────────────────────────────────

    // The "Most viewed" lines of a chart, into its data and its hidden table.
    function placeNotes(box, answer) {
        var chart = box.parentNode.querySelector('canvas[data-pg-chart]');
        var source = chart ? document.getElementById(chart.getAttribute('data-pg-chart')) : null;
        var data = source ? JSON.parse(source.textContent) : null;
        var table = box.parentNode.querySelector('.visually-hidden table');

        // Another number of points: the day changed since the page was drawn.
        if (!data || (answer.notes.length && (answer.notes.length !== data.labels.length))) {
            return false;
        }

        data.notes = answer.notes;
        source.textContent = JSON.stringify(data);

        if (table && answer.notes.some(Boolean)) {
            table.querySelectorAll('tr').forEach(function (row, index) {
                var cell = document.createElement(index ? 'td' : 'th');

                if (!index) {
                    cell.setAttribute('scope', 'col');
                }

                cell.textContent = index ? String(answer.notes[index - 1]).split('\n').join('; ') : answer.heading;
                row.appendChild(cell);
            });
        }

        box.remove();
        draw();

        return true;
    }

    function placeSection(box, html) {
        var holder = document.createElement('div');
        var section = box.closest('.pg-visitors-section');

        holder.innerHTML = html;

        var arrived = holder.firstElementChild;

        if (!arrived) {
            section.remove();
            return;
        }

        section.replaceWith(arrived);
        tabStrips(arrived);

        if (window.pgInitInjected) {
            window.pgInitInjected(arrived);
        }

        if (arrived.querySelector('canvas[data-pg-chart]')) {
            draw();
        }

        // An address that names a part inside the section: it was not there
        // when the page went to it.
        var named = (window.location.hash.length > 1) ? document.getElementById(window.location.hash.slice(1)) : null;

        if (named && (named !== arrived) && arrived.contains(named)) {
            named.scrollIntoView();
        }
    }

    // One request at a time: each reads many rows. The section the address
    // names is asked for first. A page that is left stops asking; shown again
    // from the browser's memory, it goes on.
    function laterParts() {
        var waiting = [];
        var asking = null;

        var state = function (box, busy) {
            var line = box.querySelector('[data-pg-visitors-wait]');
            var refusal = box.querySelector('[data-pg-visitors-refusal]');

            line.hidden = !busy;

            if (busy) {
                box.setAttribute('aria-busy', 'true');
            } else {
                box.removeAttribute('aria-busy');
            }

            if (refusal) {
                refusal.remove();
            }
        };

        var failed = function (box, message) {
            var line = document.createElement('p');
            var again = document.createElement('button');

            state(box, false);
            line.className = 'pg-visitors-later-line';
            line.setAttribute('data-pg-visitors-refusal', '');
            line.setAttribute('role', 'status');
            line.textContent = (message || box.getAttribute('data-failed')) + ' ';
            again.type = 'button';
            again.className = 'pg-button pg-button-quiet pg-button-sm';
            again.textContent = box.getAttribute('data-again');
            again.addEventListener('click', function () {
                state(box, true);
                waiting.push(box);
                next();
            });
            line.appendChild(again);
            box.appendChild(line);
        };

        var place = function (box, answer) {
            if (!answer || (answer.status !== 'success')) {
                failed(box, answer && (typeof answer.message === 'string') ? answer.message : '');
            } else if (Array.isArray(answer.notes)) {
                if (!placeNotes(box, answer)) {
                    failed(box);
                }
            } else {
                placeSection(box, String(answer.html));
            }
        };

        var next = function () {
            if (asking || !waiting.length) {
                return;
            }

            var box = waiting.shift();
            var own = asking = { box: box, abort: window.AbortController ? new AbortController() : null };
            var done = function (work) {
                if (asking === own) {
                    asking = null;

                    // The others are asked for whatever became of this one.
                    try {
                        work();
                    } finally {
                        next();
                    }
                }
            };

            fetch(box.getAttribute('data-pg-visitors-later'), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
                signal: own.abort ? own.abort.signal : undefined
            }).then(function (response) {
                return response.json();
            }).then(function (answer) {
                done(function () { place(box, answer); });
            }).catch(function () {
                done(function () { failed(box); });
            });
        };

        var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-pg-visitors-later]'));
        var order = ['content', 'pages', 'speed', 'traffic'];
        var rank = function (box) {
            var section = box.closest('.pg-visitors-section');

            return (section && (window.location.hash === '#' + section.id)) ? -1 : order.indexOf(box.getAttribute('data-part'));
        };

        waiting = boxes.sort(function (a, b) { return rank(a) - rank(b); });
        waiting.forEach(function (box) { state(box, true); });

        window.addEventListener('pagehide', function () {
            var left = asking;

            asking = null;

            if (left) {
                waiting.unshift(left.box);

                if (left.abort) {
                    left.abort.abort();
                }
            }
        });

        window.addEventListener('pageshow', function (event) {
            if (event.persisted) {
                next();
            }
        });

        next();
    }

    // A chart with a measure switch shows one group of its series at a time.
    function measures() {
        document.addEventListener('click', function (event) {
            var button = event.target.closest ? event.target.closest('[data-pg-chart-group]') : null;

            if (!button) {
                return;
            }

            button.parentNode.querySelectorAll('[data-pg-chart-group]').forEach(function (one) {
                one.classList.toggle('is-active', one === button);
                one.setAttribute('aria-pressed', (one === button) ? 'true' : 'false');
            });

            draw();
        });
    }

    function start() {
        if (followAnchor()) {
            return;
        }

        window.addEventListener('hashchange', followAnchor);
        tabStrips(document);
        periodField();
        measures();
        moreButtons();
        unfoldButtons();
        laterParts();

        if (document.querySelector('canvas[data-pg-chart], [data-pg-visitors-later]')) {
            draw();
            watchTheme();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
