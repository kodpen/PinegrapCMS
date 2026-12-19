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
    // page (pg_data_site_summary_words()); stale names the columns whose
    // stored fixed value they can no longer hold.
    function summary(levels, named, sees, fills, words, stale) {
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
        (stale || []).forEach(function (name) {
            missing.push({ key: 'fixed', text: fill(words.fixed_stale, [String(name)]) });
        });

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

    // A whole number with its thousands grouped. Twin of
    // pg_data_site_group_digits().
    function groupDigits(number, separator) {
        var digits = String(Math.max(0, Math.floor(Math.abs(number))));
        var out = '';
        while (digits.length > 3) {
            out = separator + digits.slice(-3) + out;
            digits = digits.slice(0, -3);
        }
        return (number < 0 ? '-' : '') + digits + out;
    }

    // How the column list stands with the levels: dim box columns, amber
    // heads, the notes under the list. Twin of pg_data_site_cols_state().
    function colsState(levels, sees, fills) {
        var open = {};
        var any = false;
        ACTIONS.forEach(function (action) {
            open[action] = (parseInt(levels[action], 10) || 0) !== 0;
            any = any || open[action];
        });
        var state = {
            sees_dim: !open.view,
            fills_dim: !open.add && !open.update,
            sees_missing: open.view && (parseInt(sees, 10) || 0) === 0,
            fills_missing: (open.add || open.update) && (parseInt(fills, 10) || 0) === 0,
            notes: []
        };
        if (!any) {
            state.notes.push('note_closed');
            return state;
        }
        if (state.sees_missing) { state.notes.push('sees_missing'); }
        if (state.fills_missing) { state.notes.push('fills_missing_' + (open.add ? (open.update ? 'both' : 'add') : 'update')); }
        if (state.sees_dim) { state.notes.push('note_view_closed'); }
        if (state.fills_dim) { state.notes.push('note_write_closed'); }
        return state;
    }

    // The Advanced rows' sub-lines: what is set, else "Nothing set" / "No
    // limits set". Twin of pg_data_site_advanced_lines().
    function advancedLines(fixed, checks, limits, words) {
        function joined(list) {
            var text = String(list[0]);
            list.slice(1).forEach(function (item) { text = fill(words.list, [text, item]); });
            return text;
        }
        function names(list) {
            list = (list || []).map(String);
            if (!list.length) { return words.nothing_set; }
            return fill(words[list.length === 1 ? 'column' : 'columns'], [list.length, joined(list)]);
        }
        var parts = [];
        [['rows_per_member', 'per_member'], ['adds_per_day', 'per_day'], ['rows', 'rows']].forEach(function (pair) {
            var count = Math.max(0, parseInt((limits || {})[pair[0]], 10) || 0);
            if (count > 0) { parts.push(fill(words[pair[1]], [groupDigits(count, words.thousands)])); }
        });
        var limit = words.no_limits;
        if (parts.length) {
            var chars = Array.from(joined(parts));
            limit = chars[0].toUpperCase() + chars.slice(1).join('');
        }
        return { fixed: names(fixed), checks: names(checks), limits: limit };
    }

    window.PGDataSiteTab = { summary: summary, presetOf: presetOf, colsState: colsState, advancedLines: advancedLines };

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
        drawAll(row.closest('form'));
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
        var sum = summary(now.levels, now.named, now.sees, now.fills, words, JSON.parse(card.dataset.wsSiteStale || '[]'));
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

    function moreWords(form) {
        try { return JSON.parse(form.dataset.wsSiteMoreWords || '{}'); } catch (err) { return {}; }
    }

    // The "Fills in" boxes a press may tick: not those of a column with a
    // fixed value, which wears its pin in their place.
    function writable(form) {
        return Array.prototype.filter.call(form.querySelectorAll('input[name="site_write[]"]'), function (box) { return !box.hidden; });
    }

    function boxesOf(form, key) {
        return (key === 'sees') ? Array.prototype.slice.call(form.querySelectorAll('input[name="site_columns[]"]')) : writable(form);
    }

    // The column list follows the levels: a box column dim while its
    // permission is closed, its head amber while open with nothing ticked,
    // the notes and the cure under the list.
    function drawCols(form, now) {
        var list = form.querySelector('[data-ws-site-columns]');
        var notes = form.querySelector('[data-ws-site-cols-notes]');
        if (!list || !notes) { return; }
        var words = moreWords(form);
        var state = colsState(now.levels, now.sees, now.fills);
        ['sees', 'fills'].forEach(function (key) {
            Array.prototype.forEach.call(list.querySelectorAll('[data-ws-site-cell="' + key + '"]'), function (cell) {
                cell.classList.toggle('is-dim', state[key + '_dim']);
            });
            var head = list.querySelector('[data-ws-site-all="' + key + '"]');
            if (head) {
                head.classList.toggle('is-dim', state[key + '_dim']);
                head.classList.toggle('is-missing', state[key + '_missing']);
            }
        });
        notes.textContent = '';
        state.notes.forEach(function (key) {
            var p = document.createElement('p');
            p.className = 'pg-text-meta mt-2 mb-0';
            if (key.indexOf('note_') === 0) {
                p.textContent = words[key] || '';
            } else {
                var cure = (key.indexOf('sees') === 0) ? 'sees' : 'fills';
                var icon = document.createElement('i');
                var link = document.createElement('a');
                p.classList.add('pg-site-missing');
                icon.className = 'bi bi-exclamation-triangle me-1';
                icon.setAttribute('aria-hidden', 'true');
                link.href = '#';
                link.dataset.wsSiteCure = cure;
                link.textContent = words['cure_' + cure] || '';
                p.appendChild(icon);
                p.appendChild(document.createTextNode((words[key] || '') + ' '));
                p.appendChild(link);
            }
            notes.appendChild(p);
        });
    }

    // A column's pin stands in place of its "Fills in" box while it has a
    // fixed value: the box is cleared, as the save refuses a column both
    // fixed and written; its tooltip says the value.
    function drawFixed(form) {
        var words = moreWords(form);
        Array.prototype.forEach.call(form.querySelectorAll('[data-ws-site-fixed-pin]'), function (pin) {
            var id = pin.dataset.wsSiteFixedPin;
            var mode = form.querySelector('select[name="site_fixed[' + id + ']"]');
            var value = form.querySelector('input[name="site_fixed_value[' + id + ']"]');
            var box = form.querySelector('input[name="site_write[]"][value="' + id + '"]');
            var fixed = !!(mode && mode.value !== '');
            var tip = !fixed ? '' : (mode.value === 'now' ? words.fixed_now : (mode.value === 'elapsed' ? words.fixed_elapsed : fill(words.fixed_value || '', [value ? value.value : ''])));
            pin.hidden = !fixed;
            pin.title = tip || '';
            pin.setAttribute('aria-label', tip || '');
            if (box) {
                if (fixed && !box.hidden) {
                    // The tick is kept to come back with the box.
                    box.dataset.wsSiteWas = box.checked ? '1' : '';
                    box.checked = false;
                } else if (!fixed && box.hidden && box.dataset.wsSiteWas !== undefined) {
                    box.checked = (box.dataset.wsSiteWas === '1');
                }
                box.hidden = fixed;
            }
        });
    }

    // The Advanced rows' sub-lines from what their fields hold now.
    function drawAdvanced(form) {
        var fixed = [];
        var checks = [];
        var limits = {};
        Array.prototype.forEach.call(form.querySelectorAll('[data-ws-site-fixed]'), function (place) {
            var mode = place.querySelector('select');
            var label = place.querySelector('label');
            if (mode && mode.value !== '' && label) { fixed.push(label.textContent.trim()); }
        });
        Array.prototype.forEach.call(form.querySelectorAll('[data-ws-site-check]'), function (place) {
            var set = Array.prototype.some.call(place.querySelectorAll('input, textarea'), function (field) { return field.value.trim() !== ''; });
            var name = place.querySelector('.pg-text-meta');
            if (set && name) { checks.push(name.textContent.trim()); }
        });
        Array.prototype.forEach.call(form.querySelectorAll('input[name^="site_limit["]'), function (field) {
            limits[field.name.slice(11, -1)] = field.value;
        });
        var lines = advancedLines(fixed, checks, limits, moreWords(form));
        [['fixed', 'ws-wt-site-fixed'], ['checks', 'ws-wt-site-checks'], ['limits', 'ws-wt-site-limits']].forEach(function (pair) {
            var line = form.querySelector('[data-pg-fold="' + pair[1] + '"] .pg-set-fold-line');
            if (line) { line.textContent = lines[pair[0]]; }
        });
    }

    // What the form would post, to tell a change from the page as it came.
    function formState(form) {
        return new URLSearchParams(new FormData(form)).toString();
    }

    function footOf(form) {
        var drawer = form.closest('dialog');
        return drawer ? drawer.querySelector('[data-ws-site-foot]') : null;
    }

    // A stored fixed value its column no longer holds is drawn as not
    // fixed, so the page already differs from what is stored: Save opens
    // to clear it.
    function changed(form) {
        var card = cardOf(form);
        var stale = card ? JSON.parse(card.dataset.wsSiteStale || '[]') : [];
        return form.dataset.wsSiteStart !== undefined && (stale.length > 0 || formState(form) !== form.dataset.wsSiteStart);
    }

    // Save is shut till something changed (or a stale fixed value waits to
    // be cleared); then "Unsaved changes" stands at its left.
    function drawFoot(form) {
        var foot = footOf(form);
        if (!foot) { return; }
        var now = changed(form);
        var save = foot.querySelector('[data-ws-site-save]');
        var status = foot.querySelector('[data-ws-site-unsaved]');
        if (save) { save.disabled = !now; }
        if (status && (status.childNodes.length > 0) !== now) {
            status.textContent = '';
            if (now) {
                var dot = document.createElement('i');
                dot.className = 'pg-site-unsaved-dot';
                dot.setAttribute('aria-hidden', 'true');
                status.appendChild(dot);
                status.appendChild(document.createTextNode(moreWords(form).unsaved || ''));
            }
        }
    }

    function drawAll(form) {
        if (!form) { return; }
        drawFixed(form);
        drawSummary(form);
        if (form.querySelector('[data-ws-site-columns]')) {
            var now = readForm(form);
            drawCols(form, now);
            var use = form.querySelector('[data-ws-site-use]');
            if (use) {
                use.hidden = !ACTIONS.some(function (action) { return now.levels[action] !== 0; });
            }
            drawAdvanced(form);
            drawFoot(form);
        }
    }

    // A head ticks every box of its column, or clears them when all are
    // ticked; a cure ticks them all.
    document.addEventListener('click', function (e) {
        var button = e.target.closest ? e.target.closest('[data-ws-site-all], [data-ws-site-cure], [data-ws-site-fixed-pin]') : null;
        var form = button ? button.closest('form') : null;
        if (!form) { return; }
        e.preventDefault();
        if (button.dataset.wsSiteFixedPin) {
            // The pin opens "Fixed values" at its column.
            var fold = form.querySelector('[data-pg-fold="ws-wt-site-fixed"]');
            var mode = form.querySelector('select[name="site_fixed[' + button.dataset.wsSiteFixedPin + ']"]');
            if (fold && !fold.classList.contains('is-open')) {
                if (typeof window.pgSettingsFoldOpen === 'function') {
                    window.pgSettingsFoldOpen(fold);
                } else {
                    fold.querySelector('.pg-set-fold-head').click();
                }
            }
            if (mode) {
                mode.scrollIntoView({ block: 'center', behavior: 'smooth' });
                mode.focus({ preventScroll: true });
            }
            return;
        }
        var key = button.dataset.wsSiteAll || button.dataset.wsSiteCure;
        var boxes = boxesOf(form, key);
        var tick = !!button.dataset.wsSiteCure || !boxes.every(function (box) { return box.checked; });
        boxes.forEach(function (box) { box.checked = tick; });
        drawAll(form);
        if (button.dataset.wsSiteCure && boxes.length) { boxes[0].focus(); }
    });

    document.addEventListener('input', function (e) {
        var form = (e.target.closest && e.target.closest('#ws_wt_site_form')) || null;
        if (form && e.target.matches('input[type=text], input[type=number], textarea')) { drawAll(form); }
    });

    // Closing the window with changes asks first, in the Workspace's words;
    // "Discard the changes" puts the form back as the page brought it.
    function guard(form) {
        var drawer = form.closest('dialog');
        var leaving = false;
        if (!drawer || !window.pgUI) { return; }
        window.pgUI.drawer.on(drawer, 'hide', function (event) {
            if (leaving || !changed(form) || typeof window.pgConfirm !== 'function') { return; }
            event.preventDefault();
            var words = moreWords(form);
            window.pgConfirm({ title: words.close_title, message: words.close_text, confirmText: words.close_discard, cancelText: words.cancel, variant: 'danger', look: 'a', afterClose: true }).then(function (yes) {
                if (!yes) { return; }
                leaving = true;
                form.reset();
                Array.prototype.forEach.call(form.querySelectorAll('input[name="site_write[]"]'), function (box) { delete box.dataset.wsSiteWas; });
                Array.prototype.forEach.call(form.querySelectorAll('[data-ws-site-action]'), function (row) {
                    var people = row.querySelector('[data-ws-site-people] select');
                    // The panel's combobox reads its items only when drawn:
                    // a person named since the page came would stay shown.
                    if (people && window.pgCombobox) { window.pgCombobox.refresh(people); }
                    drawRow(row);
                });
                Array.prototype.forEach.call(form.querySelectorAll('[data-ws-site-fixed]'), function (place) {
                    var mode = place.querySelector('select');
                    place.querySelector('input').hidden = !mode || mode.value !== 'value';
                });
                drawAll(form);
                window.pgUI.drawer.hide(drawer);
            });
        });
        window.pgUI.drawer.on(drawer, 'hidden', function () { leaving = false; });
    }

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('form[data-ws-site-more-words]'), function (form) {
            if (form.dataset.wsSiteStart !== undefined) { return; }
            form.dataset.wsSiteStart = formState(form);
            drawFoot(form);
            if (window.pgUI && window.pgUI.ready) { window.pgUI.ready(function () { guard(form); }); } else { guard(form); }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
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
            drawAll(form);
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
                box.checked = !box.hidden && !(fixed && fixed.value !== '');
            });
        }
        drawAll(form);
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
        if (key === 'fixed') {
            // A fixed value its column no longer holds: open "Fixed values".
            var fold = form.querySelector('[data-pg-fold="ws-wt-site-fixed"]');
            if (fold && !fold.classList.contains('is-open')) {
                if (typeof window.pgSettingsFoldOpen === 'function') {
                    window.pgSettingsFoldOpen(fold);
                } else {
                    fold.querySelector('.pg-set-fold-head').click();
                }
            }
            if (fold) { fold.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
            return;
        }
        place = boxesOf(form, key === 'sees' ? 'sees' : 'fills')[0] || null;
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
            drawAll(target.closest('form'));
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
