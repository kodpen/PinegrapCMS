/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Limits and approval" tab of the flow box "Complete with
 * an assistant" (ws_step_assist_normalize() keeps its keys): "Who decides
 * on rows that propose" (the flow's owner, chosen people with one or all
 * approving, everyone who writes in the channel); "Decision time", "When
 * the time ends", "Partial approval"; "Limits" (Most changes, Most records, Longest time, Turns a
 * record, Token budget, If the job before is still running); "Hours
 * changes may be applied" (day chips, from and to); "Report" (Report to,
 * Show progress live on the card, No card when there is nothing to do).
 *
 * window.PGWsFlowAssistLimits.draw(box, node, h) draws the tab into box for
 * the box node: h.K is window.PGWsKit, h.bounds the tab's bounds
 * (ws_step_assist_form() limits), h.records_max the most records a run
 * looks at, h.edit whether the flow is being edited, h.channelPick(config)
 * the canvas's channel select, h.channelNone(label, config) what stands in
 * its place while there is no channel to choose (null otherwise), h.peoplePick(holder, key, max, label) the
 * canvas's people list writing holder[key], h.changed() saves the box as the canvas
 * does and h.redraw(refocus) draws the panel again.
 * window.PGWsFlowAssistLimits.pure holds the functions that read the
 * settings without the page.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The shares of Pinegrap AI's daily allowance a token budget offers.
    var SHARES = [10, 20, 30, 50, 75, 100];

    // The day chips' words, Monday (1) first.
    var DAY_WORDS = ['fl_assist_day_mon', 'fl_assist_day_tue', 'fl_assist_day_wed', 'fl_assist_day_thu', 'fl_assist_day_fri', 'fl_assist_day_sat', 'fl_assist_day_sun'];

    // A whole number held between min and max, the default for anything else.
    function within(value, fallback, min, max) {
        var number = parseInt(value, 10);

        return isNaN(number) ? fallback : Math.max(min, Math.min(max, number));
    }

    // The box's hours as kept, every day all day when none
    // (ws_step_assist_hours_normalize()).
    function hoursOf(config) {
        var hours = (config && config.hours && (typeof config.hours === 'object')) ? config.hours : {};
        var time = function (value) {
            return (typeof value === 'string' && /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(value)) ? value : '00:00';
        };
        var days = Array.isArray(hours.days) ? hours.days : [1, 2, 3, 4, 5, 6, 7];

        days = days.map(function (day) { return parseInt(day, 10); })
            .filter(function (day, at, list) { return (day >= 1) && (day <= 7) && (list.indexOf(day) === at); })
            .sort();

        return { days: days, from: time(hours.from), to: time(hours.to) };
    }

    // The days with one turned on or off, in their order.
    function daysToggled(days, day) {
        var list = days.filter(function (one) { return one !== day; });

        if (list.length === days.length) {
            list.push(day);
        }

        return list.sort();
    }

    // The token budget as kept (ws_step_assist_tokens_normalize()).
    function tokensOf(config) {
        var tokens = (config && config.tokens && (typeof config.tokens === 'object')) ? config.tokens : {};
        var value = parseInt(tokens.value, 10) || 0;

        if ((tokens.kind === 'share') && (value >= 1)) {
            return { kind: 'share', value: Math.min(100, value) };
        }

        if ((tokens.kind === 'number') && (value >= 1)) {
            return { kind: 'number', value: value };
        }

        return { kind: 'none', value: 0 };
    }

    // "Who decides" as kept (ws_step_assist_deciders_normalize()).
    function decidersOf(config) {
        var deciders = (config && config.deciders && (typeof config.deciders === 'object')) ? config.deciders : {};
        var kind = (['owner', 'chosen', 'channel'].indexOf(deciders.kind) !== -1) ? deciders.kind : 'owner';
        var ids = (Array.isArray(deciders.ids) ? deciders.ids : [])
            .map(function (id) { return parseInt(id, 10); })
            .filter(function (id, at, list) { return (id > 0) && (list.indexOf(id) === at); })
            .slice(0, 10);

        // Chosen with nobody named stays chosen while the person picks.
        return { kind: kind, ids: (kind === 'chosen') ? ids : [], need: ((kind === 'chosen') && (deciders.need === 'all')) ? 'all' : 'one' };
    }

    // Whether "Apply" may be offered when the time ends: some area of the
    // Permissions tab reaches "Applies".
    function appliesSomewhere(config) {
        var areas = (config && config.areas && (typeof config.areas === 'object')) ? config.areas : {};

        return Object.keys(areas).some(function (key) { return areas[key] === 'apply'; });
    }

    // The turns a record (or the one job) takes by default.
    function stepsDefault(config) {
        return (config.mode === 'list') ? 6 : 12;
    }

    function draw(box, node, h) {
        var config = node.config;

        config.hours = hoursOf(config);
        config.tokens = tokensOf(config);
        config.deciders = decidersOf(config);

        drawDeciders(box, node, h);
        drawDecisions(box, node, h);
        drawLimits(box, node, h);
        drawHours(box, node, h);
        drawReport(box, node, h);
    }

    // A labelled field: its label, the control, a help line under it.
    function field(h, id, label, control, help) {
        var K = h.K;
        var wrap = K.el('div', 'wsf-assist-limit');
        var caption = K.el('label', 'pg-field-label', label);

        control.id = id;
        caption.htmlFor = id;
        control.setAttribute('data-refocus', id);
        control.disabled = control.disabled || !h.edit;
        wrap.appendChild(caption);
        wrap.appendChild(control);

        if (help) {
            wrap.appendChild(K.el('div', 'pg-field-help', help));
        }

        return wrap;
    }

    // A group's heading, with the quiet words after it.
    function heading(h, text, after) {
        var K = h.K;
        var head = K.el('div', 'wsf-assist-group-head', text);

        if (after) {
            head.appendChild(K.el('span', 'pg-text-meta', ' · ' + after));
        }

        return head;
    }

    // A number box that keeps its value between min and max on change.
    function number(h, value, min, max, fallback, save) {
        var input = h.K.form.input('number', value, true);

        input.min = min;
        input.max = max;
        input.addEventListener('change', function () {
            var kept = within(input.value, fallback, min, max);

            input.value = kept;
            save(kept);
            h.changed();
        });

        return input;
    }

    // "Who decides on rows that propose": the flow's owner, chosen people
    // (a people list, then one of them or every one of them), or everyone
    // who writes in the channel and may change the record.
    function drawDeciders(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var deciders = config.deciders;
        var part = K.el('div', 'wsf-assist-group mb-5');
        var id = 'assist-deciders-' + node.id;
        var pick = K.select([['owner', t('fl_assist_deciders_owner')], ['chosen', t('fl_assist_deciders_chosen')], ['channel', t('fl_assist_deciders_channel')]], deciders.kind, true);

        pick.addEventListener('change', function () {
            config.deciders = { kind: pick.value, ids: (pick.value === 'chosen') ? deciders.ids : [], need: deciders.need };
            h.changed();
            h.redraw(id);
        });
        var help = { owner: 'fl_assist_deciders_help_owner', chosen: 'fl_assist_deciders_help_chosen', channel: 'fl_assist_deciders_help_channel' };

        part.appendChild(field(h, id, t('fl_assist_deciders'), pick, t(help[deciders.kind])));

        if (deciders.kind === 'chosen') {
            var people = h.peoplePick(deciders, 'ids', 10, t('fl_assist_deciders_people'));

            people.classList.add('mt-2');
            part.appendChild(people);

            var seg = K.form.seg(t('fl_assist_deciders_need'), [['one', t('fl_assist_deciders_one')], ['all', t('fl_assist_deciders_all')]], function (value) {
                deciders.need = value;
                h.changed();
                h.redraw('assist-need-' + value + '-' + node.id);
            }, 'mt-2');

            Object.keys(seg.items).forEach(function (key) {
                var on = (deciders.need === key);

                seg.items[key].setAttribute('aria-pressed', on ? 'true' : 'false');
                seg.items[key].classList.toggle('is-active', on);
                seg.items[key].setAttribute('data-refocus', 'assist-need-' + key + '-' + node.id);
                seg.items[key].disabled = !h.edit;
            });
            part.appendChild(seg.node);
            part.appendChild(K.el('div', 'pg-field-help mt-1', t('fl_assist_deciders_need_help')));
        }

        box.appendChild(part);
    }

    // "Decision time": the hours a proposal waits for a decision; "When the
    // time ends" (Close, or Apply where an area reaches "Applies"); "Partial
    // approval".
    function drawDecisions(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var part = K.el('div', 'wsf-assist-group mb-5');
        var grid = K.el('div', 'wsf-assist-limits');
        var hours = number(h, config.closes_in || 24, 1, h.bounds.closes_max, 24, function (value) { config.closes_in = value; });
        var applies = appliesSomewhere(config);
        var closeOptions = [['dismiss', t('fl_assist_on_close_dismiss')]];

        // Apply is offered only where an area reaches "Applies"; one kept
        // from before still shows, so it can be turned back.
        if (applies || (config.on_close === 'apply')) {
            closeOptions.push(['apply', t('fl_assist_on_close_apply')]);
        }

        var onClose = K.select(closeOptions, (config.on_close === 'apply') ? 'apply' : 'dismiss', true);
        var partial = K.select([['go', t('fl_assist_partial_go')], ['none', t('fl_assist_partial_none')]], (config.partial === 'none') ? 'none' : 'go', true);

        onClose.addEventListener('change', function () {
            config.on_close = onClose.value;
            h.changed();
        });
        partial.addEventListener('change', function () {
            config.partial = partial.value;
            h.changed();
        });

        part.appendChild(heading(h, t('fl_assist_decisions')));

        // "Second pair of eyes" first, as drawn (workspace_flow_assist_second.js).
        if (h.second) {
            grid.appendChild(h.second('assist-second-' + node.id));
        }

        grid.appendChild(field(h, 'assist-closes-' + node.id, t('fl_assist_closes_in'), hours));
        grid.appendChild(field(h, 'assist-on-close-' + node.id, t('fl_assist_on_close'), onClose));
        var partialField = field(h, 'assist-partial-' + node.id, t('fl_assist_partial'), partial);

        // The third field takes the row, as the limits' last two do.
        partialField.classList.add('wsf-assist-limit-wide');
        grid.appendChild(partialField);
        part.appendChild(grid);
        part.appendChild(K.el('div', 'pg-field-help mt-1', applies ? t('fl_assist_on_close_help') : t('fl_assist_closes_in_help') + ' ' + t('fl_assist_on_close_none')));
        box.appendChild(part);
    }

    // "Limits": the job stops at the first it reaches and reports what it did.
    function drawLimits(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var bounds = h.bounds;
        var part = K.el('div', 'wsf-assist-group mb-5');
        var grid = K.el('div', 'wsf-assist-limits');
        var id = function (key) { return 'assist-' + key + '-' + node.id; };

        part.appendChild(heading(h, t('fl_assist_limits'), t('fl_assist_limits_after')));

        grid.appendChild(field(h, id('changes'), t('fl_assist_changes_max'),
            number(h, config.changes_max || 20, 1, bounds.changes_max, 20, function (value) { config.changes_max = value; })));

        // Records a run takes: only a job over a list has them.
        if (config.mode === 'list') {
            grid.appendChild(field(h, id('per-run'), t('fl_assist_per_run'),
                number(h, config.per_run || 20, 1, h.records_max, 20, function (value) { config.per_run = value; })));
        }

        grid.appendChild(field(h, id('time'), t('fl_assist_time'),
            number(h, Math.round((config.time || 1800) / 60), bounds.time_min, bounds.time_max, 30, function (value) { config.time = value * 60; })));
        grid.appendChild(field(h, id('steps'), t((config.mode === 'list') ? 'fl_assist_steps_record' : 'fl_assist_steps'),
            number(h, config.steps || stepsDefault(config), 2, bounds.steps_max, stepsDefault(config), function (value) { config.steps = value; })));
        var tokens = tokensField(node, h, id('tokens'));

        // The two choices take the row: their words are longer than a number.
        tokens.classList.add('wsf-assist-limit-wide');
        grid.appendChild(tokens);

        var overlap = K.select([['skip', t('fl_assist_overlap_skip')], ['queue', t('fl_assist_overlap_queue')]], (config.overlap === 'queue') ? 'queue' : 'skip', true);

        overlap.addEventListener('change', function () {
            config.overlap = overlap.value;
            h.changed();
        });
        var overlapField = field(h, id('overlap'), t('fl_assist_overlap'), overlap);

        overlapField.classList.add('wsf-assist-limit-wide');
        grid.appendChild(overlapField);
        part.appendChild(grid);
        box.appendChild(part);
    }

    // "Token budget": a share of the day's allowance for Pinegrap AI, a
    // number of tokens for another assistant; none keeps only the counters.
    function tokensField(node, h, id) {
        var K = h.K;
        var t = K.t;
        var config = node.config;

        if (config.assistant === 'ai') {
            var shares = [['0', t('fl_assist_tokens_none')]].concat(SHARES.map(function (share) { return [String(share), t('fl_assist_tokens_share', share)]; }));
            var now = (config.tokens.kind === 'share') ? String(config.tokens.value) : '0';

            // A share set by hand that the list lacks still shows.
            if (!shares.some(function (option) { return option[0] === now; })) {
                shares.push([now, t('fl_assist_tokens_share', now)]);
            }

            // So does a number of tokens set over the API.
            if (config.tokens.kind === 'number') {
                now = 'number';
                shares.push([now, t('fl_assist_tokens_number', String(config.tokens.value))]);
            }

            var pick = K.select(shares, now, true);

            pick.addEventListener('change', function () {
                var share = parseInt(pick.value, 10) || 0;

                if (pick.value === 'number') {
                    return;
                }

                config.tokens = (share > 0) ? { kind: 'share', value: share } : { kind: 'none', value: 0 };
                h.changed();
            });

            return field(h, id, t('fl_assist_tokens'), pick);
        }

        var count = number(h, (config.tokens.kind === 'number') ? config.tokens.value : 0, 0, h.bounds.tokens_max, 0, function (value) {
            config.tokens = (value > 0) ? { kind: 'number', value: value } : { kind: 'none', value: 0 };
        });

        return field(h, id, t('fl_assist_tokens'), count, t('fl_assist_tokens_number_help'));
    }

    // "Hours changes may be applied": the day chips, from and to, the note.
    function drawHours(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var part = K.el('div', 'wsf-assist-group mb-5');
        var days = K.el('div', 'wsf-assist-days');
        var range = K.el('div', 'wsf-assist-hours');

        part.appendChild(heading(h, t('fl_assist_hours')));
        days.setAttribute('role', 'group');
        days.setAttribute('aria-label', t('fl_assist_hours_days'));
        [1, 2, 3, 4, 5, 6, 7].forEach(function (day) {
            var on = config.hours.days.indexOf(day) !== -1;
            var key = 'assist-day-' + day + '-' + node.id;
            var chip = K.lookButton('pg-button pg-button-quiet pg-button-sm', t(DAY_WORDS[day - 1]), '');

            chip.setAttribute('aria-pressed', on ? 'true' : 'false');
            chip.setAttribute('data-refocus', key);
            chip.disabled = !h.edit;
            chip.addEventListener('click', function () {
                config.hours.days = daysToggled(config.hours.days, day);
                h.changed();
                h.redraw(key);
            });
            days.appendChild(chip);
        });
        part.appendChild(days);

        ['from', 'to'].forEach(function (end, at) {
            var input = K.form.input('time', config.hours[end], true);

            input.id = 'assist-hours-' + end + '-' + node.id;
            input.setAttribute('aria-label', t((end === 'from') ? 'fl_assist_hours_from' : 'fl_assist_hours_to'));
            input.setAttribute('data-refocus', input.id);
            input.disabled = !h.edit;
            input.addEventListener('change', function () {
                config.hours[end] = /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(input.value) ? input.value : '00:00';
                h.changed();
            });

            if (at === 1) {
                range.appendChild(K.el('span', 'pg-text-meta', '–'));
            }

            range.appendChild(input);
        });
        part.appendChild(range);
        part.appendChild(K.el('div', 'pg-field-help mt-1', t('fl_assist_hours_help')));
        box.appendChild(part);
    }

    // "Save what it makes in" and "Made things a run": where the pictures and
    // designs of a run go and how many it may make (assist_making.php).
    function madeFields(node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var now = config.made_folder_id ? String(config.made_folder_id) : '';
        var options = [['', t('fl_assist_made_folder_none')]].concat((h.made_folders || []).map(function (folder) { return [String(folder.id), folder.label]; }));
        var grid = K.el('div', 'wsf-assist-limits mt-4 mb-4');

        // A chosen folder that is not offered any more stays named, so the
        // tab does not change it unseen.
        if (now && !options.some(function (option) { return option[0] === now; })) {
            options.push([now, '#' + now]);
        }

        var folder = K.select(options, now, true);

        folder.addEventListener('change', function () {
            config.made_folder_id = parseInt(folder.value, 10) || 0;
            h.changed();
        });
        var wide = field(h, 'assist-made-folder-' + node.id, t('fl_assist_made_folder'), folder, t('fl_assist_made_folder_help'));

        wide.classList.add('wsf-assist-limit-wide');
        grid.appendChild(wide);
        var most = field(h, 'assist-made-max-' + node.id, t('fl_assist_made_max'),
            number(h, config.made_max || h.bounds.made || 5, 1, h.bounds.made_max || 20, h.bounds.made || 5, function (value) { config.made_max = value; }), t('fl_assist_made_max_help'));

        most.classList.add('wsf-assist-limit-wide');
        grid.appendChild(most);

        return grid;
    }

    // "Report": the channel the card goes to, then its two switches.
    function drawReport(box, node, h) {
        var K = h.K;
        var t = K.t;
        var config = node.config;
        var part = K.el('div', 'wsf-assist-group mb-5');
        var report = h.channelPick(config);

        report.classList.add('pg-input-sm');

        part.appendChild(heading(h, t('fl_assist_report_group')));
        report.addEventListener('change', function () {
            config.channel_id = parseInt(report.value, 10) || 0;
            h.changed();
        });
        // The group's heading names the field, as drawn; the select keeps
        // "Report to" as its name.
        report.id = 'assist-report-' + node.id;
        report.setAttribute('aria-label', t('fl_assist_report'));
        report.setAttribute('data-refocus', report.id);
        report.disabled = !h.edit;
        part.appendChild((h.channelNone && h.channelNone(t('fl_assist_report'), config)) || report);
        part.appendChild(K.el('div', 'pg-field-help mb-2', t('fl_assist_report_help')));
        part.appendChild(madeFields(node, h));

        [['live', 'fl_assist_live', true], ['quiet_nothing', 'fl_assist_quiet', false]].forEach(function (row) {
            var on = (typeof config[row[0]] === 'boolean') ? config[row[0]] : row[2];
            var sw = K.form.switchRow(t(row[1]), on);

            sw.row.classList.add('wsf-assist-switch');
            sw.input.disabled = !h.edit;
            sw.input.setAttribute('data-refocus', 'assist-' + row[0] + '-' + node.id);
            sw.input.addEventListener('change', function () {
                config[row[0]] = sw.input.checked;
                h.changed();
            });
            part.appendChild(sw.row);
        });
        box.appendChild(part);
    }

    window.PGWsFlowAssistLimits = {
        draw: draw,
        pure: { within: within, hoursOf: hoursOf, daysToggled: daysToggled, tokensOf: tokensOf, decidersOf: decidersOf, appliesSomewhere: appliesSomewhere }
    };
}());
