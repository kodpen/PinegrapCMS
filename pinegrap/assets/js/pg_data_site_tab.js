/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site access tab of a Data table's Share window (workspace_wtables.php,
 * drawn by includes/fn/data_site_tab.php). A stop chosen on a permission's
 * reach scale turns its row at once: the knob and the fill move, the
 * sentence of the level shows (or the warning while "Named people" names
 * nobody), the people picker shows at "Named people", the captcha switch at
 * Everyone on Add. The summary card says in one sentence who may do what,
 * counts what is missing and marks the ready set-up the four levels are; a
 * set-up pressed sets the four scales at once. Left and Right move a
 * scale's stop, Home and End go to its ends. A fixed value is typed only
 * when "This value" is chosen. summary() and presetOf() are the twins of
 * pg_data_site_summary() and pg_data_site_preset_of().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var ACTIONS = ['view', 'add', 'update', 'delete'];
    var LETTERS = { view: 'v', add: 'a', update: 'u', delete: 'd' };

    // A word list's template with its values put in ({var:1}, {var:2}).
    function fill(template, values) {
        values.forEach(function (value, index) {
            template = template.split('{var:' + (index + 1) + '}').join(String(value));
        });
        return template;
    }

    // Which ready set-up four levels are: the card whose levels they equal,
    // else "custom". Twin of pg_data_site_preset_of().
    function presetOf(levels, presets) {
        var keys = Object.keys(presets);
        for (var i = 0; i < keys.length; i++) {
            var set = presets[keys[i]];
            if (!set || typeof set !== 'object') { continue; }
            var same = Object.keys(set).every(function (action) {
                return (parseInt(levels[action], 10) || 0) === parseInt(set[action], 10);
            });
            if (same) { return keys[i]; }
        }
        return 'custom';
    }

    // The summary from what is chosen: sentence, state, pill and missing
    // lines. Twin of pg_data_site_summary(); the same words come from the
    // page (pg_data_site_summary_words()).
    function summary(levels, named, sees, fills, words) {
        var audience = {};
        var any = false;
        ACTIONS.forEach(function (action) {
            var level = parseInt(levels[action], 10) || 0;
            var ids = [];
            ((named && named[action]) || []).forEach(function (id) {
                id = parseInt(id, 10) || 0;
                if (ids.indexOf(id) === -1) { ids.push(id); }
            });
            ids.sort(function (a, b) { return a - b; });
            any = any || (level !== 0);
            if (level === 3) {
                audience[action] = 'everyone';
            } else if (level === 2) {
                audience[action] = 'members';
            } else if (level === 1 && ids.length) {
                audience[action] = 'named:' + ids.join(',');
            } else {
                audience[action] = '';
            }
        });

        function join(items) {
            items = items.slice();
            var text = String(items.shift());
            var last = items.length ? items.pop() : null;
            items.forEach(function (item) { text = fill(words.comma, [text, item]); });
            return (last === null) ? text : fill(words.and, [text, last]);
        }

        var sentences = [];
        var closed = [];
        var runs = [];
        var previous = null;
        ACTIONS.forEach(function (action) {
            if (audience[action] === '') {
                closed.push(words['closed_' + action]);
                previous = null;
                return;
            }
            if (previous !== null && audience[previous] === audience[action]) {
                runs[runs.length - 1].push(action);
            } else {
                runs.push([action]);
            }
            previous = action;
        });

        runs.forEach(function (run) {
            var who = audience[run[0]];
            var code = run.map(function (action) { return LETTERS[action]; }).join('');
            if (who === 'members' && /[ud]/.test(code)) { code += '_own'; }
            var subject;
            if (who.indexOf('named:') === 0) {
                var count = who.slice(6).split(',').length;
                subject = (count === 1) ? words.person : fill(words.people, [count]);
            } else {
                subject = words[who];
            }
            sentences.push(fill(words[code], [subject]));
        });

        if (!sentences.length) {
            sentences.push(words.all_closed);
        } else if (closed.length) {
            var list = join(closed);
            var chars = Array.from(list);
            list = chars.length ? chars[0].toUpperCase() + chars.slice(1).join('') : list;
            sentences.push(fill(words[closed.length === 1 ? 'closed_one' : 'closed_many'], [list]));
        }

        var missing = [];
        ACTIONS.forEach(function (action) {
            if ((parseInt(levels[action], 10) || 0) === 1 && audience[action] === '') {
                missing.push({ key: 'people:' + action, text: fill(words.no_people, [words['label_' + action]]) });
            }
        });
        if ((parseInt(levels.view, 10) || 0) !== 0 && (parseInt(sees, 10) || 0) === 0) {
            missing.push({ key: 'sees', text: words.no_sees });
        }
        var add = (parseInt(levels.add, 10) || 0) !== 0;
        var update = (parseInt(levels.update, 10) || 0) !== 0;
        if ((add || update) && (parseInt(fills, 10) || 0) === 0) {
            missing.push({ key: 'fills', text: words[add ? (update ? 'no_fills_both' : 'no_fills_add') : 'no_fills_update'] });
        }

        var state = missing.length ? 'missing' : (any ? 'open' : 'closed');
        return {
            state: state,
            icon: (state === 'closed') ? 'bi-lock' : 'bi-globe2',
            tone: { closed: 'pg-tone-gray', open: 'pg-tone-teal', missing: 'pg-tone-amber' }[state],
            pill: (state === 'missing') ? fill(words.pill_missing, [missing.length]) : words['pill_' + state],
            sentence: sentences.join(' '),
            missing: missing
        };
    }

    window.PGDataSiteTab = { summary: summary, presetOf: presetOf };

    // The scale's look from its checked radio: the stop index, the passed
    // stops and the closed end.
    function drawScale(scale) {
        var stops = scale.querySelectorAll('.pg-reach-stop');
        var at = 0;
        Array.prototype.forEach.call(stops, function (stop, index) {
            if (stop.querySelector('input').checked) { at = index; }
        });
        Array.prototype.forEach.call(stops, function (stop, index) {
            stop.classList.toggle('is-passed', index < at);
        });
        scale.style.setProperty('--pg-reach-at', String(at));
        scale.classList.toggle('is-closed', at === 0);
    }

    function chosen(row) {
        return row.querySelector('[data-ws-site-level]:checked');
    }

    // The line under a row: the level's sentence, or the warning while
    // "Named people" is chosen and nobody is named; none under a closed row.
    function drawLine(row) {
        var level = chosen(row);
        var line = row.querySelector('[data-ws-site-price-line]');
        var picker = row.querySelector('[data-ws-site-people] select');
        var grid = row.closest('[data-ws-site-grid]');
        if (!level || !line) { return; }
        var missing = (level.value === '1') && picker && (picker.selectedOptions.length === 0);
        line.hidden = (level.value === '0');
        line.classList.toggle('is-missing', !!missing);
        line.textContent = missing ? '' : level.dataset.wsSitePrice;
        if (missing) {
            var icon = document.createElement('i');
            icon.className = 'bi bi-exclamation-triangle me-1';
            icon.setAttribute('aria-hidden', 'true');
            line.appendChild(icon);
            line.appendChild(document.createTextNode(grid ? grid.dataset.wsSiteMissing : ''));
        }
    }

    function drawRow(row) {
        var level = chosen(row);
        if (!level) { return; }
        drawScale(level.closest('[data-pg-reach]'));
        drawLine(row);
        // The picker hides at another stop and keeps who was chosen.
        row.querySelector('[data-ws-site-people]').hidden = (level.value !== '1');
        var captcha = row.querySelector('[data-ws-site-captcha]');
        if (captcha) { captcha.hidden = (level.value !== '3'); }
        drawSummary(row.closest('form'));
    }

    // The tab's summary card and set-ups stand just before its form.
    function cardOf(form) {
        var card = form ? form.previousElementSibling : null;
        while (card && !card.matches('[data-ws-site-summary]')) { card = card.previousElementSibling; }
        return card;
    }

    function presetsOf(form) {
        var presets = form ? form.previousElementSibling : null;
        return (presets && presets.matches('[data-ws-site-presets]')) ? presets : null;
    }

    // What the form holds now: the four levels, who is named, how many
    // columns are ticked to see and to fill in.
    function readForm(form) {
        var levels = {};
        var named = {};
        ACTIONS.forEach(function (action) {
            var level = form.querySelector('input[name="site_level[' + action + ']"]:checked');
            var picker = form.querySelector('select[name="site_people[' + action + '][]"]');
            levels[action] = level ? parseInt(level.value, 10) : 0;
            named[action] = picker ? Array.prototype.map.call(picker.selectedOptions, function (option) { return option.value; }) : [];
        });
        return {
            levels: levels,
            named: named,
            sees: form.querySelectorAll('input[name="site_columns[]"]:checked').length,
            fills: form.querySelectorAll('input[name="site_write[]"]:checked').length
        };
    }

    // Sentence, tile, pill, the missing lines and the chosen set-up follow
    // every choice, before any save.
    function drawSummary(form) {
        var card = cardOf(form);
        if (!card) { return; }
        var words = JSON.parse(card.dataset.wsSiteWords || '{}');
        var now = readForm(form);
        var sum = summary(now.levels, now.named, now.sees, now.fills, words);
        var tile = card.querySelector('[data-ws-site-sum-tile]');
        var pill = card.querySelector('[data-ws-site-sum-pill]');
        ['pg-tone-gray', 'pg-tone-teal', 'pg-tone-amber'].forEach(function (tone) {
            tile.classList.toggle(tone, tone === sum.tone);
            pill.classList.toggle(tone, tone === sum.tone);
        });
        tile.querySelector('i').className = 'bi ' + sum.icon;
        pill.textContent = sum.pill;
        card.querySelector('[data-ws-site-sum-text]').textContent = sum.sentence;
        var issues = card.querySelector('[data-ws-site-sum-issues]');
        var list = issues.querySelector('ul');
        list.textContent = '';
        sum.missing.forEach(function (item) {
            var li = document.createElement('li');
            var icon = document.createElement('i');
            var link = document.createElement('a');
            icon.className = 'bi bi-exclamation-triangle';
            icon.setAttribute('aria-hidden', 'true');
            link.href = '#';
            link.dataset.wsSiteGoto = item.key;
            link.textContent = item.text;
            li.appendChild(icon);
            li.appendChild(link);
            list.appendChild(li);
        });
        issues.hidden = !sum.missing.length;
        var presets = presetsOf(form);
        if (presets) {
            var key = presetOf(now.levels, JSON.parse(presets.dataset.wsSitePresets || '{}'));
            var radio = presets.querySelector('input[value="' + key + '"]');
            if (radio && !radio.checked) {
                radio.checked = true;
                showChosen(presets);
            }
        }
    }

    // On a phone the set-ups slide in one row: the chosen one is brought
    // into view, without moving the drawer.
    function showChosen(presets) {
        var card = presets.querySelector('input:checked');
        card = card ? card.closest('.form-field-card') : null;
        if (!card || presets.scrollWidth <= presets.clientWidth) { return; }
        var left = card.offsetLeft - presets.offsetLeft;
        if (left < presets.scrollLeft || left + card.offsetWidth > presets.scrollLeft + presets.clientWidth) {
            presets.scrollLeft = left - 4;
        }
    }

    // A set-up pressed sets the four scales at once. An empty column list
    // is filled with every column the site may read (when View opens) or
    // write (when Add or Update opens; a column with a fixed value stays
    // out); a list with something ticked is left. "Custom" changes nothing.
    function applyPreset(radio) {
        var presets = radio.closest('[data-ws-site-presets]');
        var form = presets.nextElementSibling;
        while (form && form.tagName !== 'FORM') { form = form.nextElementSibling; }
        var set = JSON.parse(presets.dataset.wsSitePresets || '{}')[radio.value];
        if (!form || !set) {
            drawSummary(form);
            return;
        }
        ACTIONS.forEach(function (action) {
            var stop = form.querySelector('input[name="site_level[' + action + ']"][value="' + set[action] + '"]');
            if (stop && !stop.checked) {
                stop.checked = true;
                stop.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
        if (set.view && !form.querySelector('input[name="site_columns[]"]:checked')) {
            Array.prototype.forEach.call(form.querySelectorAll('input[name="site_columns[]"]'), function (box) { box.checked = true; });
        }
        if ((set.add || set.update) && !form.querySelector('input[name="site_write[]"]:checked')) {
            Array.prototype.forEach.call(form.querySelectorAll('input[name="site_write[]"]'), function (box) {
                var fixed = form.querySelector('select[name="site_fixed[' + box.value + ']"]');
                box.checked = !(fixed && fixed.value !== '');
            });
        }
        drawSummary(form);
    }

    // A missing line scrolls to its place and gives it the focus.
    document.addEventListener('click', function (e) {
        var link = e.target.closest ? e.target.closest('[data-ws-site-goto]') : null;
        if (!link) { return; }
        var card = link.closest('[data-ws-site-summary]');
        var form = card ? card.nextElementSibling : null;
        while (form && form.tagName !== 'FORM') { form = form.nextElementSibling; }
        if (!form) { return; }
        e.preventDefault();
        var key = link.dataset.wsSiteGoto;
        var place = null;
        if (key.indexOf('people:') === 0) {
            var row = form.querySelector('[data-ws-site-action="' + key.slice(7) + '"]');
            place = row ? row.querySelector('[data-ws-site-people]') : null;
            var field = place ? (place.querySelector('input:not([type=hidden]), .select2-selection, select')) : null;
            if (place) { place.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            if (field) { field.focus({ preventScroll: true }); }
            return;
        }
        place = form.querySelector('input[name="' + (key === 'sees' ? 'site_columns[]' : 'site_write[]') + '"]');
        if (place) {
            place.scrollIntoView({ block: 'center', behavior: 'smooth' });
            place.focus({ preventScroll: true });
        }
    });

    document.addEventListener('change', function (e) {
        var target = e.target;
        if (!target.closest) { return; }
        if (target.matches('[data-ws-site-presets] input[type=radio]')) {
            applyPreset(target);
            return;
        }
        if (target.matches('#ws_wt_site_form input[type=checkbox]') || target.matches('#ws_wt_site_form [data-ws-site-fixed] select')) {
            drawSummary(target.closest('form'));
        }
    });

    // The set-ups' row is hidden till the tab opens: bring the chosen card
    // into view once it shows.
    if (typeof IntersectionObserver === 'function') {
        var watch = function () {
            Array.prototype.forEach.call(document.querySelectorAll('[data-ws-site-presets]'), function (presets) {
                new IntersectionObserver(function (entries) {
                    if (entries.some(function (entry) { return entry.isIntersecting; })) { showChosen(presets); }
                }).observe(presets);
            });
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', watch);
        } else {
            watch();
        }
    }

    document.addEventListener('change', function (e) {
        var target = e.target;
        if (!target.closest) { return; }
        var row = target.closest('[data-ws-site-action]');
        if (row && (target.matches('[data-ws-site-level]') || target.closest('[data-ws-site-people]'))) {
            drawRow(row);
        }
        var mode = target.closest('[data-ws-site-fixed] select');
        if (mode) {
            var value = mode.closest('[data-ws-site-fixed]').querySelector('input');
            value.hidden = (mode.value !== 'value');
            if (!value.hidden) { value.focus(); }
        }
    });

    // Left and Right move one stop and stop at the ends; Home and End go
    // to them. Up and Down keep the browser's own radio keys.
    document.addEventListener('keydown', function (e) {
        var radio = (e.target.matches && e.target.matches('[data-pg-reach] input[type=radio]')) ? e.target : null;
        if (!radio || e.altKey || e.ctrlKey || e.metaKey) { return; }
        var radios = Array.prototype.slice.call(radio.closest('[data-pg-reach]').querySelectorAll('input[type=radio]'));
        var index = radios.indexOf(radio);
        var rtl = (window.getComputedStyle(radio).direction === 'rtl');
        var next = {
            ArrowLeft: index + (rtl ? 1 : -1),
            ArrowRight: index + (rtl ? -1 : 1),
            Home: 0,
            End: radios.length - 1
        }[e.key];
        if (next === undefined) { return; }
        e.preventDefault();
        next = Math.max(0, Math.min(radios.length - 1, next));
        if (next === index) { return; }
        radios[next].checked = true;
        radios[next].focus();
        radios[next].dispatchEvent(new Event('change', { bubbles: true }));
    });

    // Any scale drawn on the page (the Design examples screen too) wears
    // its look after a change, also outside the tab.
    document.addEventListener('change', function (e) {
        var scale = (e.target.closest && e.target.matches('input[type=radio]')) ? e.target.closest('[data-pg-reach]') : null;
        if (scale && !scale.closest('[data-ws-site-action]')) { drawScale(scale); }
    });
}());
