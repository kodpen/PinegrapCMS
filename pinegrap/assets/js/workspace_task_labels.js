/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - task labels on the task screens (includes/workspace/labels.php):
 *   PGWsTaskLabels.chips(labels, max, title)
 *     A task's labels as tone chips: the board card and My Tasks' card (three
 *     and a gray "+n" whose title lists the rest), a List view row, the
 *     drawer's value (every one, wrapping).
 *   PGWsTaskLabels.row(ctx, parts)
 *     The task drawer's value row "Labels" after "Task priority" and its
 *     picker: a search, the team's labels then the channel's as tick rows
 *     (a press ticks and saves at once, the picker stays open), "Make a label
 *     “name”" for who may, and a row's pencil opening the same small form
 *     filled, with "Move to the archive". ctx and parts are handed in by
 *     assets/js/workspace_task_read.js (its value row, redraw and checks).
 *   PGWsTaskLabels.float(h, task, anchor, changed)
 *     The same picker opened by "Labels…" of the task menu, in a floating
 *     box 280 px wide by the card (workspace_task_cover.js).
 *   PGWsTaskLabels.makeButton(h, channelId, done)
 *     "Make labels" beside the Board's lone "No label" column: the first
 *     labels in a floating box, for who may make a label in the channel.
 *   PGWsTaskLabels.filter(k, channelId, value, change)
 *     The "Label" field of a screen's Filter popover: "Every label", "No
 *     label", then the labels offered (the team's alone on My Tasks).
 *
 * A task's labels are written with ws_task_labels (the whole set, or add and
 * remove for a drop on the Board's "By label"), labels with ws_label_save and
 * ws_label_archive; the store's refusals are said as it words them.
 *
 * While the channel and the team have no label at all, ws_labels hands over
 * a first set (ws_label_starter_set(): six names in the panel's language,
 * each with its tone) for who may make a label in the channel: the picker
 * offers it under its search as chips, a chip makes that channel label and
 * ticks it, "Add all six" makes the missing ones and ticks none. Served
 * minified inside assets/js/workspace.min.js (pg_js_bundles()); after editing
 * run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var TONES = ['gray', 'blue', 'teal', 'green', 'amber', 'orange', 'rose', 'violet'];

    // The labels offered per channel, read once a screen and read again
    // after a label is made, changed or archived.
    var lists = {};

    // The first set a picker was offered, by channel: kept while that
    // picker stays open, so a chip made leaves the set and "Add all six"
    // makes the rest; a picker opened afresh asks the store again.
    var kept = {};

    function toneClass(tone) {
        return 'ws-lb-tone-' + ((TONES.indexOf(tone) === -1) ? 'gray' : tone);
    }

    function node(tag, className, text) {
        var item = document.createElement(tag);

        if (className) {
            item.className = className;
        }

        if (text !== undefined && text !== null) {
            item.textContent = String(text);
        }

        return item;
    }

    // A name as a chip shows it: 16 characters, then three dots
    // (ws_label_chip_name()).
    function chipName(name) {
        var chars = Array.from(String(name || ''));

        return (chars.length > 16) ? chars.slice(0, 16).join('').replace(/\s+$/, '') + '…' : chars.join('');
    }

    // The chips of a task's labels; max 0 draws them all. Null without labels.
    function chips(labels, max, title) {
        labels = labels || [];

        if (!labels.length) {
            return null;
        }

        var row = node('span', 'ws-lb-chips');
        var shown = (max > 0) ? labels.slice(0, max) : labels;
        var rest = (max > 0) ? labels.slice(max) : [];

        if (title) {
            row.setAttribute('aria-label', title);
        }

        shown.forEach(function (label) {
            var chip = node('span', 'ws-lb-chip ' + toneClass(label.tone), chipName(label.name));

            chip.title = label.name;
            row.appendChild(chip);
        });

        if (rest.length) {
            var more = node('span', 'ws-lb-chip ws-lb-more', '+' + rest.length);

            more.title = rest.map(function (label) { return label.name; }).join(', ');
            row.appendChild(more);
        }

        return row;
    }

    // A task's labels as tone dots, three at most (ws_label_dots()); the
    // names are the title. Null without labels.
    function dots(labels) {
        labels = (labels || []).slice(0, 3);

        if (!labels.length) {
            return null;
        }

        var names = labels.map(function (label) { return label.name; }).join(', ');
        var row = node('span', 'ws-lb-dots');

        row.title = names;
        row.setAttribute('role', 'img');
        row.setAttribute('aria-label', names);

        labels.forEach(function (label) {
            row.appendChild(node('span', 'ws-lb-dot ' + toneClass(label.tone)));
        });

        return row;
    }

    function ids(labels) {
        return (labels || []).map(function (label) { return label.id; });
    }

    // The chips of the first set still to make: those whose name no label
    // offered has, case not counted. Pure.
    function starterLeft(starter, data) {
        var names = ((data && data.team) || []).concat((data && data.channel) || []).map(function (label) {
            return String(label.name).toLowerCase();
        });

        return (starter || []).filter(function (item) {
            return names.indexOf(String(item.name).toLowerCase()) === -1;
        });
    }

    // What the picker says when no row is drawn for an empty search:
    // "start" the first set, "none_yet" no label exists and the reader may
    // make none, "nothing" today's "No label matches.". Pure.
    function emptyLine(data, left, words) {
        if (words) {
            return 'nothing';
        }

        if (left && left.length) {
            return 'start';
        }

        return (data && data.empty) ? 'none_yet' : 'nothing';
    }

    // Makes the given labels of the first set in the channel one after
    // another; resolves to the last label made. The labels are read afresh
    // first and a name the channel already holds is skipped: after a press
    // that failed part way the made ones would be refused as taken.
    function makeStarter(h, channelId, items) {
        var made = null;

        return read(h.api, channelId, true).then(function (data) {
            return starterLeft(items, data);
        }, function () {
            return items;
        }).then(function (left) {
            return left.reduce(function (chain, item) {
                return chain.then(function () {
                    return h.api('ws_label_save', { name: item.name, tone: item.tone, channel_id: channelId, scope: 'channel' }).then(function (answer) {
                        made = answer.label || made;
                    });
                });
            }, Promise.resolve());
        }).then(function () {
            return read(h.api, channelId, true).then(function () {
                return made;
            }, function () {
                return made;
            });
        });
    }

    // The first set: "No labels yet. Start with these:", a chip with a plus
    // for each label still to make, then "Add all six" under a hairline.
    // pressed(items, control) makes them; a refusal goes in the line below.
    function starterBlock(h, left, pressed) {
        var block = node('div', 'ws-lb-start');
        var chipsRow = node('div', 'ws-lb-start-set');
        var why = node('div', 'ws-lb-why ws-lb-start-why');
        var all = node('button', 'ws-tr-opt ws-lb-make ws-lb-add-all');
        var controls = [];

        function press(items, control) {
            controls.forEach(function (item) { item.disabled = true; });
            why.textContent = '';
            pressed(items, control).catch(function (error) {
                controls.forEach(function (item) { item.disabled = false; });
                why.textContent = (error && error.message) ? error.message : h.t('error_generic');
            });
        }

        block.appendChild(node('div', 'ws-lb-start-line', h.t('lb_start')));
        left.forEach(function (item) {
            var chip = node('button', 'ws-lb-start-chip ' + toneClass(item.tone));

            chip.type = 'button';
            chip.setAttribute('aria-label', h.t('lb_add_one', item.name));
            chip.appendChild(h.icon('bi-plus'));
            chip.appendChild(node('span', 'ws-lb-name', item.name));
            chip.addEventListener('click', function () { press([item], chip); });
            controls.push(chip);
            chipsRow.appendChild(chip);
        });
        block.appendChild(chipsRow);
        block.appendChild(why);
        block.appendChild(node('div', 'ws-lb-start-rule'));

        all.type = 'button';
        all.setAttribute('data-ws-tr-opt', '');
        all.appendChild(h.icon('bi-plus-lg'));
        all.appendChild(node('span', 'ws-lb-name', h.t('lb_add_all')));
        all.addEventListener('click', function () { press(left, all); });
        controls.push(all);
        block.appendChild(all);

        return block;
    }

    // The labels offered on a channel's tasks with what the person may make.
    function read(api, channelId, fresh) {
        var key = String(channelId || 0);

        if (fresh || !lists[key]) {
            lists[key] = api('ws_labels', { channel_id: channelId || 0 }).catch(function (error) {
                delete lists[key];
                throw error;
            });
        }

        return lists[key];
    }

    // ── The drawer's "Labels" ────────────────────────────────────────────

    function row(ctx, parts) {
        var h = ctx.h;
        var labels = ctx.task.labels || [];
        var value = chips(labels, 0, h.t('lb_labels')) || h.t('tr_none');

        return parts.valueRow(ctx, 'labels', h.t('lb_labels'), value, {
            empty: !labels.length,
            pick: function (box) { picker(ctx, parts, box); }
        });
    }

    // What a press in the picker changed: the label put on and the one taken
    // off (0 for none), never the whole set, so a label a colleague put on
    // the task since it was opened stays. Pure.
    function moved(before, chosen) {
        return {
            add: chosen.filter(function (id) { return before.indexOf(id) === -1; })[0] || 0,
            remove: before.filter(function (id) { return chosen.indexOf(id) === -1; })[0] || 0
        };
    }

    // Writes the change, then draws the page again from the stored
    // task with the picker open; a refusal says the store's sentence under
    // the row.
    function save(ctx, parts, chosen, words) {
        var h = ctx.h;
        var task = ctx.task;
        var drawer = ctx.drawer;

        h.api('ws_task_labels', Object.assign({ task_id: task.id }, moved(ids(task.labels), chosen))).then(function () {
            return h.api('ws_task_get', { task_id: task.id });
        }).then(function (got) {
            if (parts.stillShown(drawer, task.id)) {
                parts.redraw(ctx, got.task, { saved: true, focus: 'labels', reopen: 'labels', search: words });
            }

            drawer.changed();
        }).catch(function (error) {
            if (parts.stillShown(drawer, task.id)) {
                parts.redraw(ctx, task, { why: { key: 'labels', text: (error && error.message) ? error.message : h.t('error_generic') }, focus: 'labels', reopen: 'labels', search: words });
            }
        });
    }

    function picker(ctx, parts, box) {
        var h = ctx.h;
        var t = h.t;
        var channelId = ctx.task.channel ? ctx.task.channel.id : (ctx.task.channel_id || 0);
        var search = node('input', 'pg-input pg-input-sm ws-tr-search');
        var list = node('div', 'ws-tr-options ws-lb-options');
        var data = null;
        var keyOf = String(channelId || 0);

        box.classList.add('ws-lb-pick');
        search.type = 'search';
        search.placeholder = t('lb_search');
        search.setAttribute('aria-label', t('lb_search'));
        search.maxLength = 40;
        search.value = ctx.state.search || '';
        box.appendChild(search);
        box.appendChild(list);
        list.appendChild(node('div', 'ws-lb-quiet', t('loading')));

        // The rows of a group: the labels offered, and an archived one the
        // task still carries, so it can be taken off.
        function groupRows(scope, offered) {
            var rows = offered.slice();

            (ctx.task.labels || []).forEach(function (label) {
                if ((label.scope === scope) && (ids(rows).indexOf(label.id) === -1)) {
                    rows.push(label);
                }
            });

            return rows;
        }

        function tickRow(label, chosen, words) {
            var line = node('div', 'ws-lb-line');
            var on = chosen.indexOf(label.id) !== -1;
            var tick = node('button', 'ws-tr-opt ws-lb-opt' + (on ? ' is-on' : ''));
            var mark = node('span', 'ws-lb-box');

            tick.type = 'button';
            tick.setAttribute('data-ws-tr-opt', '');
            tick.setAttribute('role', 'checkbox');
            tick.setAttribute('aria-checked', on ? 'true' : 'false');
            mark.appendChild(h.icon('bi-check-lg'));
            tick.appendChild(mark);
            tick.appendChild(node('span', 'ws-lb-dot ' + toneClass(label.tone)));
            tick.appendChild(node('span', 'ws-lb-name', label.name));

            if (label.archived) {
                tick.appendChild(node('span', 'ws-lb-quiet', t('lb_archived')));
            }

            tick.addEventListener('click', function () {
                var next = chosen.filter(function (id) { return id !== label.id; });

                if (!on) {
                    next.push(label.id);
                }

                tick.disabled = true;
                save(ctx, parts, next, words);
            });
            line.appendChild(tick);

            if (label.can_change && !label.archived) {
                var pen = h.button('pg-icon-button pg-icon-button-sm ws-lb-pen', '', 'bi-pencil', t('lb_edit', label.name));

                pen.addEventListener('click', function (event) {
                    event.stopPropagation();
                    form(label, label.name);
                });
                line.appendChild(pen);
            }

            return line;
        }

        function draw() {
            var words = search.value.trim();
            var lower = words.toLowerCase();
            var turkish = words.toLocaleLowerCase('tr');
            var folded = window.PGWsKit.foldText(words);
            var chosen = ids(ctx.task.labels);
            var exact = false;
            var shown = 0;

            h.clear(list);
            search.hidden = false;

            [['team', t('lb_team'), data.team || []], ['channel', t('lb_channel'), data.channel || []]].forEach(function (group) {
                var rows = groupRows(group[0], group[2]).filter(function (label) {
                    // The server's rule for one name (ws_label_names_same()): either lower case.
                    if ((label.name.toLowerCase() === lower) || (label.name.toLocaleLowerCase('tr') === turkish)) {
                        exact = true;
                    }

                    return !folded || (window.PGWsKit.foldText(label.name).indexOf(folded) !== -1);
                });

                if (!rows.length) {
                    return;
                }

                list.appendChild(node('div', 'ws-lb-group', group[1]));
                rows.forEach(function (label) {
                    list.appendChild(tickRow(label, chosen, words));
                    shown++;
                });
            });

            var left = (!words && kept[keyOf]) ? starterLeft(kept[keyOf], data) : [];
            var line = emptyLine(data, left, words);

            if (words && !exact && (data.can_team || data.can_channel)) {
                var make = node('button', 'ws-tr-opt ws-lb-make');

                make.type = 'button';
                make.setAttribute('data-ws-tr-opt', '');
                make.appendChild(h.icon('bi-plus-lg'));
                make.appendChild(node('span', 'ws-lb-name', t('lb_make', words)));
                make.addEventListener('click', function () { form(null, words); });
                list.appendChild(make);
            } else if (line === 'start') {
                list.appendChild(starterBlock(h, left, startPressed));
            } else if (!shown) {
                list.appendChild(node('div', 'ws-lb-quiet', (line === 'none_yet') ? t('lb_none_yet') : t('lb_nothing')));
            }
        }

        // A chip makes its label in the channel and ticks it on the task;
        // "Add all six" makes the missing ones and ticks none.
        function startPressed(items) {
            return makeStarter(h, channelId, items).then(function (made) {
                if ((items.length === 1) && made) {
                    save(ctx, parts, ids(ctx.task.labels).concat([made.id]), '');
                    return;
                }

                return h.api('ws_task_get', { task_id: ctx.task.id }).then(function (got) {
                    if (parts.stillShown(ctx.drawer, ctx.task.id)) {
                        parts.redraw(ctx, got.task, { focus: 'labels', reopen: 'labels', search: '' });
                    }
                });
            });
        }

        // The small form that makes a label, or changes one (with "Move to
        // the archive"): the name, the eight tones, where it is offered.
        function form(label, name) {
            var used = (data.team || []).concat(data.channel || []).map(function (item) { return item.tone; });
            var tone = label ? label.tone : (data.tone || TONES.filter(function (item) { return used.indexOf(item) === -1; })[0] || 'gray');
            var scope = label ? label.scope : (data.can_channel ? 'channel' : 'team');
            var wrap = node('div', 'ws-lb-form');
            var field = node('input', 'pg-input pg-input-sm');
            var tones = node('div', 'ws-lb-tones');
            var why = node('div', 'ws-lb-why');
            var words = search.value.trim();

            h.clear(list);
            search.hidden = true;
            field.type = 'text';
            field.maxLength = data.name_max || 40;
            field.value = name;
            field.setAttribute('aria-label', t('lb_name'));
            wrap.appendChild(field);

            tones.setAttribute('role', 'radiogroup');
            tones.setAttribute('aria-label', t('lb_tone'));
            TONES.forEach(function (item) {
                var dot = node('button', 'ws-lb-tone ' + toneClass(item) + ((item === tone) ? ' is-on' : ''));

                dot.type = 'button';
                dot.title = t('lb_tone_' + item);
                dot.setAttribute('role', 'radio');
                dot.setAttribute('aria-checked', (item === tone) ? 'true' : 'false');
                dot.setAttribute('aria-label', t('lb_tone_' + item));
                dot.addEventListener('click', function () {
                    tone = item;
                    Array.prototype.forEach.call(tones.children, function (other) {
                        var mine = other === dot;

                        other.classList.toggle('is-on', mine);
                        other.setAttribute('aria-checked', mine ? 'true' : 'false');
                    });
                });
                tones.appendChild(dot);
            });
            wrap.appendChild(tones);

            // Where a new label is offered: "Team" only for who manages
            // the team's settings.
            var kitForm = window.PGWsKit && window.PGWsKit.form;

            if (!label && data.can_team && data.can_channel && kitForm) {
                var where = kitForm.seg(t('lb_where'), [['channel', t('lb_channel')], ['team', t('lb_team')]], function (value) {
                    scope = value;
                    pressed();
                }, 'ws-lb-where');

                var pressed = function () {
                    Object.keys(where.items).forEach(function (key) {
                        where.items[key].setAttribute('aria-pressed', (key === scope) ? 'true' : 'false');
                    });
                };

                pressed();
                wrap.appendChild(where.node);
            }

            wrap.appendChild(why);

            var foot = node('div', 'ws-lb-foot');
            var cancel = h.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
            var ok = h.button('pg-button pg-button-fill pg-button-sm', label ? t('lb_save') : t('lb_make_ok'));

            function refuse(error) {
                ok.disabled = false;
                why.textContent = (error && error.message) ? error.message : t('error_generic');
            }

            if (label) {
                var archive = h.button('pg-button pg-button-quiet pg-button-sm ws-lb-archive', t('lb_archive'), 'bi-archive');

                archive.addEventListener('click', function () {
                    archive.disabled = true;
                    h.api('ws_label_archive', { label_id: label.id }).then(function () {
                        return read(h.api, channelId, true);
                    }).then(function (fresh) {
                        data = fresh;
                        draw();
                        search.focus();
                    }).catch(function (error) {
                        archive.disabled = false;
                        refuse(error);
                    });
                });
                foot.appendChild(archive);
            }

            foot.appendChild(node('span', 'ws-lb-grow'));
            foot.appendChild(cancel);
            foot.appendChild(ok);
            wrap.appendChild(foot);
            list.appendChild(wrap);

            cancel.addEventListener('click', function () {
                draw();
                search.focus();
            });

            function submit() {
                var sent = { name: field.value, tone: tone, channel_id: channelId, scope: scope };

                if (label) {
                    sent.label_id = label.id;
                }

                ok.disabled = true;
                h.api('ws_label_save', sent).then(function (answer) {
                    read(h.api, channelId, true);

                    // A new label is ticked on the task at once.
                    if (!label && answer.label) {
                        save(ctx, parts, ids(ctx.task.labels).concat([answer.label.id]), '');
                        return;
                    }

                    return h.api('ws_task_get', { task_id: ctx.task.id }).then(function (got) {
                        if (parts.stillShown(ctx.drawer, ctx.task.id)) {
                            parts.redraw(ctx, got.task, { focus: 'labels', reopen: 'labels', search: words });
                        }
                    });
                }).catch(refuse);
            }

            ok.addEventListener('click', submit);
            field.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    submit();
                }
            });
            field.focus();
            field.select();
        }

        search.addEventListener('input', function () {
            if (data) {
                draw();
            }
        });
        search.addEventListener('keydown', function (event) {
            // Enter makes the label typed when nothing matches it.
            var make = list.querySelector('.ws-lb-make');

            if ((event.key === 'Enter') && make) {
                event.preventDefault();
                make.click();
            }
        });

        read(h.api, channelId, false).then(function (answer) {
            data = answer;

            if (answer.starter && answer.starter.length) {
                kept[keyOf] = answer.starter;
            } else if (!ctx.state.reopen) {
                delete kept[keyOf];
            }

            if (document.body.contains(box)) {
                draw();
            }
        }).catch(function (error) {
            h.clear(list);
            list.appendChild(node('div', 'ws-lb-why', (error && error.message) ? error.message : t('error_generic')));
        });
    }

    // ── The picker opened from the card ──────────────────────────────────

    // "Labels…" of the task menu: the drawer's picker in a floating box by
    // the card (PGWsTaskCover.floatBox()). A tick saves at once; the card
    // redraws behind the open box through changed().
    function float(h, task, anchor, changed) {
        var cover = window.PGWsTaskCover;

        if (!cover) {
            return;
        }

        h.api('ws_task_get', { task_id: task.id }).then(function (got) {
            var shell = cover.floatBox(h, anchor, 'ws-lb-pick ws-lb-float', h.t('lb_labels'));
            var ctx = { h: h, task: got.task, state: {}, drawer: { changed: changed || function () {} } };
            var parts = {
                stillShown: function () { return shell.box.isConnected; },
                redraw: function (same, fresh, state) {
                    if (!shell.box.isConnected) {
                        return;
                    }

                    ctx.task = fresh;
                    ctx.state = state || {};
                    fill();
                }
            };

            function fill() {
                h.clear(shell.box);

                if (ctx.state.why) {
                    shell.box.appendChild(node('div', 'ws-lb-why ws-lb-float-why', ctx.state.why.text));
                }

                picker(ctx, parts, shell.box);
                shell.place();

                var search = shell.box.querySelector('.ws-tr-search');

                if (search) {
                    search.focus({ preventScroll: true });
                }
            }

            fill();
        }).catch(h.fail);
    }

    // ── "Make labels" on the Board ───────────────────────────────────────

    // "Make labels": the dashed button beside the lone "No label" column of
    // "By label", shown once the store offers the first set. It opens the
    // set in a floating box under it; a chip makes that channel label, "Add
    // all six" the missing ones; then done() reads the board again.
    function makeButton(h, channelId, done) {
        var wrap = node('div', 'ws-cb-add-col ws-lb-make-col');
        var button = node('button', 'ws-cb-add-col-button');

        wrap.hidden = true;
        button.type = 'button';
        button.appendChild(h.icon('bi-tags'));
        button.appendChild(node('span', '', h.t('lb_make_labels')));
        wrap.appendChild(button);

        read(h.api, channelId, false).then(function (data) {
            if (data.starter && data.starter.length && window.PGWsTaskCover) {
                kept[String(channelId)] = data.starter;
                wrap.hidden = false;
            }
        }).catch(function () {});

        button.addEventListener('click', function () {
            var cover = window.PGWsTaskCover;
            var left = kept[String(channelId)] || [];

            if (!cover || !left.length) {
                return;
            }

            var shell = cover.floatBox(h, button, 'ws-lb-pick ws-lb-float', h.t('lb_make_labels'));

            shell.box.appendChild(starterBlock(h, left, function (items) {
                return makeStarter(h, channelId, items).then(function () {
                    shell.close();

                    if (done) {
                        done();
                    }
                });
            }));
            shell.place();

            var first = shell.box.querySelector('.ws-lb-start-chip');

            if (first) {
                first.focus({ preventScroll: true });
            }
        });

        return wrap;
    }

    // ── The "Label" of a Filter popover ──────────────────────────────────

    // A select: "Every label" (0), "No label" (-1), then the labels offered;
    // filled once they are read. change(value) when another is chosen.
    function filter(k, channelId, value, change) {
        var select = k.select([[0, k.t('lb_every')], [-1, k.t('lb_none')]], value || 0);

        select.classList.add('w-auto');
        select.setAttribute('aria-label', k.t('lb_label'));
        select.addEventListener('change', function () {
            change(parseInt(select.value, 10) || 0);
        });

        read(k.api, channelId, false).then(function (data) {
            (data.team || []).concat(data.channel || []).forEach(function (label) {
                var option = node('option', '', label.name);

                option.value = String(label.id);
                select.appendChild(option);
            });
            select.value = String(value || 0);

            // A label kept from before that is no longer offered.
            if (select.value !== String(value || 0)) {
                select.value = '0';
                change(0);
            }
        }).catch(function () {});

        return select;
    }

    window.PGWsTaskLabels = {
        chips: chips, dots: dots, row: row, float: float, filter: filter, makeButton: makeButton,
        toneClass: toneClass, ids: ids, moved: moved, starterLeft: starterLeft, emptyLine: emptyLine, makeStarter: makeStarter
    };
}());
