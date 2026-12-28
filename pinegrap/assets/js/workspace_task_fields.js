/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own task fields on the task screens
 * (includes/workspace/task_fields.php):
 *   PGWsTaskFields.part(ctx, parts, out) / .addForm(ctx, parts, cancel)
 *     The task page's part "Fields" (out: fieldCells() of the page): a
 *     cell a field in the channel's order, its name over its control in
 *     place (a text box, the choice pill, the people picker, the month, the
 *     switch), saved at once; a reader reads the values as text. For who
 *     manages the channel "Edit fields" opens the window and the dashed
 *     "Add a field" the window's add form in the part; addForm() is that
 *     form, also opened by the tile "New field" of "Add" when the channel
 *     has no field. ctx and parts are handed in by
 *     assets/js/workspace_task_read.js.
 *     New task draws the same part (parts.hold given): a value is kept
 *     for the task it makes instead of written.
 *   PGWsTaskFields.filter(members, change)
 *     The control "Field" of the Board's Filter: a status, checkbox or
 *     person field and one value of it.
 *   PGWsTaskFields.follow(node, read)
 *     What shows a task's fields says how it is read again: after a change
 *     of a channel's fields, made here or in another tab of the browser,
 *     read(channelIds) is called for as long as node is in the page.
 *   PGWsTaskFields.open(channelId, closed)
 *     The window "Task fields": the count "4 of 10" in its head, a row a
 *     field (its type's tile, name, type, the switch "On the card", a "⋯"
 *     menu with Rename, Choices, Move up, Move down, Delete the field), and
 *     at its foot "Add a field". A bottom sheet at phone width.
 *   PGWsTaskFields.cardLine(parts)
 *     The badges of the fields marked "On the card", one a field, on a
 *     Board card and on a list row. The task card message has the same
 *     ones from the server, ws_task_field_badges_html(): a change of one is
 *     a change of both.
 *
 * A value is written with ws_task_field_value (the task's own write path),
 * fields with ws_task_fields, ws_task_field_save, ws_task_field_move and
 * ws_task_field_delete; refusals are said in the store's words. Served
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

    var ICONS = {
        text: 'bi-type', number: 'bi-123', money: 'bi-cash-coin', date: 'bi-calendar3',
        person: 'bi-person', status: 'bi-record-circle', checkbox: 'bi-check2-square'
    };

    function kit() {
        return window.PGWsKit || null;
    }

    function t(key, value) {
        var k = kit();

        if (!k) {
            return key;
        }

        return (value === undefined) ? k.t(key) : k.t(key, value);
    }

    function rowKey(row) {
        return 'tf-' + row.id;
    }

    // A status's tone dot: the choice's own colour, gray without one.
    function dot(el, tone) {
        var node = el('span', 'ws-tf-dot');

        if (tone) {
            node.style.setProperty('--ws-tf-tone', tone);
        }

        return node;
    }

    // ── What is open follows a change of a channel's fields ──────────────

    // Boards, lists, the open task and the conversation (follow()), each
    // { node, read, seen, due }: due holds the channels changed since its
    // last reading.
    var followers = [];
    var following = false;
    var waiting = null;
    var FOLLOW_KEY = 'ws-task-fields';
    // How long a follower that is busy, or an answer that does not come,
    // is waited for.
    var FOLLOW_BUSY_MS = 1000;
    var FOLLOW_LOST_MS = 20000;

    // A follower whose node has left the page is forgotten.
    function followersHere() {
        followers = followers.filter(function (one) {
            one.seen = one.seen || one.node.isConnected;

            return one.node.isConnected || !one.seen;
        });
    }

    // read(channelIds) answers a promise of its reading, or nothing when it
    // has none to do. false, at once or by the promise, says a person is in
    // the middle of something it would take away (a card in hand, an open
    // form): it is asked again.
    function follow(node, read) {
        followersHere();
        followers.push({ node: node, read: read, seen: node.isConnected, due: [] });
    }

    function followLater(one, channels) {
        one.due = one.due.concat(channels.filter(function (id) { return one.due.indexOf(id) === -1; }));
        waiting = waiting || setTimeout(followRound, FOLLOW_BUSY_MS);
    }

    // One round of readings at a time: the changes saved meanwhile are read
    // together by the next one. A hidden tab reads when it is looked at.
    function followRound() {
        clearTimeout(waiting);
        waiting = null;

        if (following || document.hidden) {
            return;
        }

        var asked = [];

        followersHere();
        followers.forEach(function (one) {
            if (!one.due.length) {
                return;
            }

            var channels = one.due;
            var answer = null;

            one.due = [];
            answer = one.read(channels);

            if (answer === false) {
                followLater(one, channels);
            } else if (answer) {
                // What could not be read is read at the next change.
                asked.push(answer.then(function (read) {
                    if (read === false) {
                        followLater(one, channels);
                    }
                }, function () {}));
            }
        });

        if (!asked.length) {
            return;
        }

        following = true;
        Promise.race([Promise.all(asked), new Promise(function (done) { setTimeout(done, FOLLOW_LOST_MS); })]).then(function () {
            following = false;

            // What was busy is asked again by its own timer.
            if (!waiting && followers.some(function (one) { return one.due.length > 0; })) {
                followRound();
            }
        });
    }

    function fieldsChanged(channelId) {
        followers.forEach(function (one) {
            if (one.due.indexOf(channelId) === -1) {
                one.due.push(channelId);
            }
        });
        followRound();
    }

    // The person's other tabs hear it from the browser, with no request.
    function tellTabs(channelId) {
        try {
            window.localStorage.setItem(FOLLOW_KEY, channelId + ':' + Date.now() + ':' + Math.random());
        } catch (error) {
            // Private mode or a full store: another tab follows when it is
            // next read.
        }
    }

    window.addEventListener('storage', function (event) {
        var channelId = (event.key === FOLLOW_KEY) ? parseInt(event.newValue, 10) : 0;

        if (channelId > 0) {
            fieldsChanged(channelId);
        }
    });

    document.addEventListener('visibilitychange', followRound);

    // ── The part "Fields" on the task page ───────────────────────────────

    // The field's text box being typed in as the part is drawn again after
    // another value's save: { key, value } for the new box, null for none
    // or for the box of the value saved (saved: its key), which shows the
    // value as stored. The box is marked so its blur, as the drawing
    // removes it, saves nothing.
    function typedBox(saved) {
        var box = document.activeElement;

        if (!box || !box.classList || !box.classList.contains('ws-tf-input') || (box.type !== 'text') || !box.getAttribute('data-ws-tr-key')
            || (box.getAttribute('data-ws-tr-key') === saved)) {
            return null;
        }

        box.wsTfStay = true;

        return { key: box.getAttribute('data-ws-tr-key'), value: box.value };
    }

    // Writes one value, then draws the page again from the stored task with
    // its "Saved" mark; a refusal stands under the field's control in the
    // store's words and the stored value comes back. focus: the control
    // focused after the drawing ('' for none). New task writes nothing
    // yet: parts.hold() keeps the value for the task it makes.
    function save(ctx, parts, row, value, focus) {
        if (parts.hold) {
            parts.hold(ctx, row, value, (focus === undefined) ? rowKey(row) : focus);
            return;
        }

        var h = ctx.h;
        var task = ctx.task;
        var drawer = ctx.drawer;
        var key = rowKey(row);
        var next = (focus === undefined) ? key : focus;

        h.api('ws_task_field_value', { task_id: task.id, field_id: row.id, value: value }).then(function () {
            return h.api('ws_task_get', { task_id: task.id });
        }).then(function (got) {
            // A box left by a press on another field's picker: that picker
            // opened meanwhile and opens again over the new drawing. A box
            // typed in meanwhile keeps its text and the focus.
            if (parts.stillShown(drawer, task.id)) {
                var typed = typedBox(key);

                parts.redraw(ctx, got.task, { saved: true, focus: typed ? typed.key : next, reopen: parts.pickerOn(next) ? 'field' : '', typed: typed });
            }

            drawer.changed();
        }).catch(function (error) {
            if (parts.stillShown(drawer, task.id)) {
                parts.redraw(ctx, task, { why: { key: key, text: (error && error.message) ? error.message : h.t('error_generic') }, focus: key });
            }
        });
    }

    function choose(ctx, parts, row, value) {
        parts.closePicker(true);

        if (String(value) !== String(row.form)) {
            save(ctx, parts, row, value);
        }
    }

    function pickStatus(ctx, parts, row, box) {
        var h = ctx.h;
        var none = h.el('span', 'pg-text-meta', t('tf_none_choice'));

        box.classList.add('ws-tf-menu');
        box.appendChild(parts.option(ctx, none, row.form === '', function () { choose(ctx, parts, row, ''); }));

        ((row.options && row.options.choices) || []).forEach(function (choice) {
            var words = h.el('span', 'ws-tf-choice');

            words.appendChild(dot(h.el, choice.color));
            words.appendChild(document.createTextNode(choice.label));
            box.appendChild(parts.option(ctx, words, String(choice.key) === String(row.form), function () {
                choose(ctx, parts, row, choice.key);
            }));
        });
    }

    function pickPerson(ctx, parts, row, box) {
        var h = ctx.h;
        var search = h.el('input', 'pg-input pg-input-sm ws-tr-search');
        var list = h.el('div', 'ws-tr-options');

        search.type = 'search';
        search.placeholder = h.t('tr_search_people');
        search.setAttribute('aria-label', h.t('tr_search_people'));

        function draw() {
            var words = window.PGWsKit.foldText(search.value.trim());

            h.clear(list);
            list.appendChild(parts.option(ctx, h.el('span', 'pg-text-meta', t('tf_none_choice')), row.form === '', function () {
                choose(ctx, parts, row, '');
            }));

            (h.boot().people || []).forEach(function (member) {
                if (words && window.PGWsKit.foldText(member.name).indexOf(words) === -1) {
                    return;
                }

                var face = h.el('span', 'ws-tr-person');

                face.appendChild(h.avatar(member));
                face.appendChild(document.createTextNode(member.name));
                list.appendChild(parts.option(ctx, face, String(member.id) === String(row.form), function () {
                    choose(ctx, parts, row, String(member.id));
                }));
            });
        }

        search.addEventListener('input', draw);
        box.appendChild(search);
        box.appendChild(list);
        draw();
    }

    // A date with the time: the type's date box, "Clear" and "Save". A day
    // alone opens the task page's month (parts.month()).
    function pickDateTime(ctx, parts, row, box) {
        var h = ctx.h;
        var field = kit().form.input('datetime-local', row.form, true);
        var foot = h.el('div', 'ws-tr-pick-foot');
        var clear = h.button('pg-button pg-button-ghost pg-button-sm', t('tf_clear'));
        var ok = h.button('pg-button pg-button-fill pg-button-sm', t('tf_save'), 'bi-check2');

        field.classList.add('ws-tf-input');
        field.setAttribute('aria-label', row.name);
        box.appendChild(field);

        // The date is typed in the box pg_fields.js draws over the hidden
        // field, which it writes only when the box is left: written here
        // before the value is read.
        function typed() {
            var shownBox = field.pgParts && field.pgParts.box;

            if (shownBox) {
                shownBox.dispatchEvent(new Event('change'));
            }

            return field.value;
        }

        // A press on the foot keeps the focus, so the calendar under the box
        // stays and its buttons stay under the pointer until the click.
        foot.addEventListener('mousedown', function (event) {
            event.preventDefault();
        });
        clear.addEventListener('click', function () { choose(ctx, parts, row, ''); });
        ok.addEventListener('click', function () { choose(ctx, parts, row, typed()); });
        box.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && (event.target.tagName === 'INPUT')) {
                event.preventDefault();
                choose(ctx, parts, row, typed());
            }
        });
        foot.appendChild(clear);
        foot.appendChild(ok);
        box.appendChild(foot);
    }

    // Text, number and money: a box of the look; Enter or leaving it saves,
    // Esc puts the stored value back. Number and money ask for the numeric
    // keypad; money has its currency after the box.
    function textControl(ctx, parts, row, cell) {
        var h = ctx.h;
        var field = h.el('input', 'pg-input ws-tf-input' + ((row.type === 'text') ? '' : ' is-figure'));
        var sent = false;
        var typed = ctx.state && ctx.state.typed;

        field.type = 'text';
        // What the box makes of the stored value: it takes no line break, so a
        // text written over the API reads differently here, and leaving the box
        // untouched must not save that reading.
        field.value = row.form;

        var shown = field.value;

        field.value = (typed && (typed.key === rowKey(row))) ? typed.value : row.form;
        field.setAttribute('aria-label', row.name);
        field.setAttribute('data-ws-tr-key', rowKey(row));
        field.inputMode = (row.type === 'text') ? 'text' : 'decimal';

        if (row.type === 'text') {
            field.maxLength = 500;
        }

        function commit(focus) {
            var value = field.value.trim();

            if (sent || (field.value === shown) || (value === String(row.form))) {
                return;
            }

            sent = true;
            save(ctx, parts, row, value, focus);
        }

        field.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && !event.isComposing) {
                event.preventDefault();
                commit(rowKey(row));
            } else if ((event.key === 'Escape') && (field.value !== shown)) {
                event.preventDefault();
                event.stopPropagation();
                field.value = row.form;
            }
        });

        // Leaving the box for another control of the page keeps the focus
        // there once the page is drawn again.
        field.addEventListener('blur', function (event) {
            var next = event.relatedTarget && event.relatedTarget.getAttribute && event.relatedTarget.getAttribute('data-ws-tr-key');

            if (field.wsTfStay) {
                return;
            }

            commit(next || '');
        });

        if ((row.type === 'money') && row.options && row.options.currency) {
            var wrap = h.el('div', 'ws-tf-money');

            wrap.appendChild(field);
            wrap.appendChild(h.el('span', 'pg-text-meta ws-tf-unit', row.options.currency));
            cell.appendChild(wrap);
        } else {
            cell.appendChild(field);
        }

        return field;
    }

    // A button opening its picker under the cell; a second press closes it.
    function pickButton(ctx, parts, row, cell, className, fill) {
        var button = ctx.h.el('button', className);

        button.type = 'button';
        button.setAttribute('aria-haspopup', 'dialog');
        button.setAttribute('aria-expanded', 'false');
        button.setAttribute('data-ws-tr-key', rowKey(row));
        button.setAttribute('data-ws-tr-name', row.name);
        button.addEventListener('click', function () {
            parts.toggle(ctx, cell, button, fill);
        });
        cell.appendChild(button);

        return button;
    }

    // A quiet word in a button that holds no value.
    function quiet(h, words) {
        return h.el('span', 'ws-tr-quiet', words);
    }

    // The control of one field by its type, for who may change the task.
    function control(ctx, parts, row, cell) {
        var h = ctx.h;
        var button = null;

        if (row.type === 'checkbox') {
            var on = h.el('input', 'pg-switch ws-tf-switch');
            var line = h.el('div', 'ws-tf-switch-line');

            on.type = 'checkbox';
            on.checked = String(row.form) === '1';
            on.setAttribute('role', 'switch');
            on.setAttribute('aria-label', row.name);
            on.setAttribute('data-ws-tr-key', rowKey(row));
            on.addEventListener('change', function () {
                on.disabled = true;
                save(ctx, parts, row, on.checked ? '1' : '');
            });
            line.appendChild(on);
            cell.appendChild(line);

            return on;
        }

        if (row.type === 'status') {
            button = pickButton(ctx, parts, row, cell, 'ws-tr-status ws-tf-status', function (box) { pickStatus(ctx, parts, row, box); });

            if (row.tone) {
                button.style.setProperty('--pg-tone', row.tone);
            }

            button.appendChild(h.el('span', 'ws-tr-status-dot'));
            button.appendChild((row.text === '') ? h.el('span', 'ws-tf-ellipsis', t('tf_none_choice')) : h.el('span', 'ws-tf-ellipsis', row.text));
            button.appendChild(h.icon('bi-chevron-down', 'ws-tr-caret'));
            button.title = row.text;

            return button;
        }

        if (row.type === 'person') {
            button = pickButton(ctx, parts, row, cell, 'pg-input ws-tf-pick', function (box) { pickPerson(ctx, parts, row, box); });

            if (row.form === '') {
                button.appendChild(quiet(h, t('tf_nobody')));
            } else {
                var person = ((h.boot().people || []).filter(function (member) { return String(member.id) === String(row.form); })[0]) || { id: row.form, name: row.text };

                button.appendChild(h.avatar(person));
                button.appendChild(h.el('span', 'ws-tf-ellipsis', String(person.name || row.text).split(' ')[0]));
                button.title = row.text;
            }

            return button;
        }

        if (row.type === 'date') {
            var withTime = !!(row.options && row.options.time);

            button = pickButton(ctx, parts, row, cell, 'pg-input ws-tf-pick', function (box, open) {
                if (withTime) {
                    pickDateTime(ctx, parts, row, box);
                    return;
                }

                parts.month(ctx, box, { value: String(row.form || '').slice(0, 10), choose: function (iso) { choose(ctx, parts, row, iso); } }, open);
            });
            button.appendChild(h.icon('bi-calendar3', 'ws-tr-chip-icon'));
            button.appendChild((row.text === '') ? quiet(h, t('tf_no_date')) : h.el('span', 'ws-tf-ellipsis', row.text));

            return button;
        }

        return textControl(ctx, parts, row, cell);
    }

    function fieldRows(ctx) {
        return (ctx.task.field_drawer && ctx.task.field_drawer.rows) || [];
    }

    // The part "Fields" under the chips (out: fieldCells() of
    // workspace_task_read.js): its heading with "Edit fields" for who manages
    // the channel, a cell a field (the name over its control, or its value
    // as text for a reader), the dashed "Add a field" after the last.
    function part(ctx, parts, out) {
        var h = ctx.h;
        var section = h.el('section', 'ws-tr-fields');
        var label = h.el('div', 'ws-tr-label');
        var grid = h.el('div', 'ws-tf-cells');

        label.appendChild(h.el('h3', 'ws-tr-label-name', t('tf_part')));

        if (out.edit && ctx.task.channel_id) {
            var edit = h.button('pg-icon-button pg-icon-button-sm ws-tf-edit', '', 'bi-sliders2', t('tf_edit'));

            edit.title = t('tf_edit');
            edit.setAttribute('data-ws-tr-key', 'tf-edit');
            edit.addEventListener('click', function () {
                parts.closePicker(true);
                open(ctx.task.channel_id, function () { parts.focusOn(ctx, 'tf-edit'); });
            });
            label.appendChild(edit);
        }

        section.appendChild(label);

        out.cells.forEach(function (cell) {
            var box = h.el('div', 'ws-tf-cell');
            var name = h.el('div', 'ws-tf-cell-name', cell.name);
            var made = null;

            name.title = cell.name;
            box.setAttribute('data-ws-tr-row', cell.key);
            box.appendChild(name);

            if (cell.read) {
                box.appendChild(h.el('div', 'ws-tf-read' + ((cell.text === '\u2014') ? ' ws-tr-quiet' : ''), cell.text));
            } else {
                made = control(ctx, parts, cell.row, box);
                parts.why(ctx, box, cell.key, made);
            }

            grid.appendChild(box);
        });

        if (out.add) {
            var add = h.button('ws-tf-add-cell', t('tf_add'), 'bi-plus-lg');

            add.setAttribute('data-ws-tr-key', 'tf-add');
            add.addEventListener('click', function () {
                var place = h.el('div', 'ws-tf-cell ws-tf-form-cell');

                parts.closePicker(true);
                add.replaceWith(place);
                place.appendChild(addForm(ctx, parts, function () {
                    place.replaceWith(add);
                    add.focus();
                }));
            });
            grid.appendChild(add);
        }

        section.appendChild(grid);

        return section;
    }

    // The window's add form on the task page (in the part, or in the box of
    // "Add" for a channel with no field): after "Add" the page is read again
    // with the new field's control focused.
    function addForm(ctx, parts, cancel) {
        var k = kit();
        var asked = newFieldFields(k);
        var known = fieldRows(ctx).map(function (row) { return String(row.id); });

        return formNode(k, asked.node, t('tf_add_ok'), cancel, function () {
            var data = asked.values();

            data.channel_id = ctx.task.channel_id;

            return k.api('ws_task_field_save', data).then(function (answer) {
                var made = ((answer && answer.fields) || []).filter(function (field) { return known.indexOf(String(field.id)) === -1; })[0];

                parts.closePicker(true);
                parts.refresh(ctx, { saved: true, focus: made ? 'tf-' + made.id : '' });
                tellTabs(Number(ctx.task.channel_id));
            });
        });
    }

    // ── The window "Task fields" ─────────────────────────────────────────

    function typeOptions() {
        return (t('tf_types') || []).map(function (pair) { return [pair[0], pair[1]]; });
    }

    // What the workflow tables' column form asks for a type: decimals and a
    // currency, the time, or the choices one a line.
    function optionFields(k, type, form) {
        var box = k.el('div', 'ws-tf-options');
        var part = k.form;
        var take = {};

        if ((type === 'number') || (type === 'money')) {
            take.decimals = part.input('number', (form && form.decimals !== undefined) ? String(form.decimals) : ((type === 'money') ? '2' : '0'), true);
            take.decimals.min = '0';
            take.decimals.max = (type === 'money') ? '3' : '6';
            box.appendChild(part.field(t('tf_decimals'), take.decimals));
        }

        if (type === 'money') {
            take.currency = part.input('text', (form && form.currency) || '', true);
            take.currency.maxLength = 3;
            box.appendChild(part.field(t('tf_currency'), take.currency, t('tf_currency_help')));
        }

        if (type === 'date') {
            var time = part.switchRow(t('tf_time'), !!(form && form.time));

            take.time = time.input;
            box.appendChild(time.row);
        }

        if (type === 'status') {
            take.choices = part.textarea((form && form.choices) || '', 4);
            box.appendChild(part.field(t('tf_choices'), take.choices, t('tf_choices_help')));
        }

        return { node: box, take: take };
    }

    function optionValues(take) {
        var data = { options: 1 };

        Object.keys(take).forEach(function (name) {
            data[name] = (take[name].type === 'checkbox') ? (take[name].checked ? '1' : '') : take[name].value;
        });

        return data;
    }

    // A form of the window: its fields, the store's sentence, "Cancel" and
    // the filled button; Enter in a box sends it. send() answers a promise.
    function formNode(k, fields, saveLabel, cancelled, send) {
        var form = k.el('div', 'ws-tf-form');
        var error = k.form.error('');
        var actions = k.el('div', 'ws-tf-form-foot');
        var cancel = k.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
        var ok = k.form.save(saveLabel);

        form.appendChild(fields);
        form.appendChild(error);
        cancel.addEventListener('click', cancelled);
        ok.addEventListener('click', go);
        form.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && (event.target.tagName === 'INPUT')) {
                event.preventDefault();
                go();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                cancelled();
            }
        });
        actions.appendChild(cancel);
        actions.appendChild(ok);
        form.appendChild(actions);

        function go() {
            ok.disabled = true;
            send().catch(function (failed) {
                ok.disabled = false;
                error.textContent = (failed && failed.message) ? failed.message : t('error_generic');
                error.classList.remove('d-none');
            });
        }

        window.requestAnimationFrame(function () {
            var first = form.querySelector('input, select, textarea');

            if (first) {
                first.focus();
            }
        });

        return form;
    }

    // "Add a field": Name, Type (seven types), the type's options, "The type
    // is chosen once."; values() gives what ws_task_field_save takes.
    function newFieldFields(k) {
        var fields = k.el('div', 'ws-tf-fields');
        var name = k.form.input('text', '', true);
        var type = k.form.select(typeOptions(), 'text', true);
        var extra = k.el('div', 'ws-tf-extra');
        var asked = optionFields(k, 'text', null);
        var pair = k.el('div', 'ws-plan-pair');

        name.maxLength = 64;
        pair.appendChild(k.form.field(t('tf_name'), name));
        pair.appendChild(k.form.field(t('tf_type'), type, t('tf_type_once')));
        fields.appendChild(pair);
        extra.appendChild(asked.node);
        fields.appendChild(extra);
        type.addEventListener('change', function () {
            asked = optionFields(k, type.value, null);
            k.clear(extra).appendChild(asked.node);
        });

        return {
            node: fields,
            values: function () {
                var data = optionValues(asked.take);

                data.name = name.value;
                data.type = type.value;

                return data;
            }
        };
    }

    // closed: called once the window has gone. What is open behind it was
    // read again at each save.
    function open(channelId, closed) {
        var k = kit();

        if (!k) {
            return;
        }

        var phone = window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches;
        var node = k.el('dialog', 'dialog ws-tf-window' + (phone ? ' ws-tf-sheet' : ' pg-dialog-centered'));
        var head = k.el('div', 'dialog-header');
        var title = k.el('h5', 'dialog-title');
        var count = k.el('span', 'pg-text-meta ws-tf-count');
        var close = k.el('button', 'btn-close');
        var body = k.el('div', 'dialog-body');
        var state = { data: null, menu: null, renameStop: null };

        node.tabIndex = -1;
        title.appendChild(document.createTextNode(t('tf_title') + ' '));
        title.appendChild(count);
        title.id = 'ws-tf-title';
        node.setAttribute('aria-labelledby', title.id);
        close.type = 'button';
        close.setAttribute('data-bs-dismiss', 'dialog');
        close.setAttribute('aria-label', t('close'));
        head.appendChild(title);
        head.appendChild(close);
        node.appendChild(head);
        node.appendChild(body);
        body.appendChild(k.el('div', 'pg-text-meta py-3', t('loading')));
        document.body.appendChild(node);

        pgUI.dialog.on(node, 'hidden', function () {
            node.remove();

            if (closed) {
                closed();
            }
        }, { once: true });

        // A key pressed in a row's menu or a form stays there: Esc closes
        // the menu or gives the form up, never the window.
        node.addEventListener('keydown', function (event) {
            if ((event.key === 'Escape') && (state.menu || event.target.closest('.ws-tf-form, .ws-tf-rename'))) {
                event.preventDefault();
                event.stopPropagation();

                if (state.menu) {
                    menuClose(true);
                } else {
                    // The browser blurs the name field as the rows are drawn
                    // again; Rename must not take that blur for a save.
                    if (state.renameStop) {
                        state.renameStop();
                    }

                    draw();
                }
            }
        }, true);

        function call(action, data) {
            data.channel_id = channelId;

            return k.api(action, data).then(function (answer) {
                var active = document.activeElement;
                var held = (active && body.contains(active)) ? active.closest('.ws-tf-row') : null;
                var id = held ? held.getAttribute('data-ws-tf-field') : data.field_id;
                var part = (held ? active.classList.contains('ws-tf-switch') : ('on_card' in data)) ? '.ws-tf-switch' : '.ws-tf-more';

                state.data = answer;
                draw();

                // The control pressed was drawn anew: the keyboard stays on
                // it, or goes to "Add a field" where its row is no more.
                var row = id ? body.querySelector('[data-ws-tf-field="' + id + '"]') : null;
                var next = row ? row.querySelector(part) : body.querySelector('.ws-tf-add');

                if (next) {
                    next.focus({ preventScroll: true });
                }

                fieldsChanged(Number(channelId));
                tellTabs(Number(channelId));

                return answer;
            });
        }

        function draw() {
            var data = state.data;

            menuClose(false);
            k.clear(body);
            count.textContent = data.count_text;

            var list = k.el('div', 'ws-tf-list');

            if (data.fields.length) {
                list.appendChild(k.el('div', 'ws-tf-head', t('tf_on_card')));
            } else {
                list.appendChild(k.el('p', 'pg-text-meta ws-tf-empty', t('tf_empty')));
            }

            data.fields.forEach(function (field, index) {
                list.appendChild(fieldRow(field, index));
            });

            body.appendChild(list);
            body.appendChild(foot());
        }

        function fieldRow(field, index) {
            var row = k.el('div', 'ws-tf-row');
            var tile = k.el('span', 'ws-tf-tile');
            var words = k.el('div', 'ws-tf-words');
            var on = k.el('input', 'pg-switch ws-tf-switch');
            var more = k.button('pg-icon-button pg-icon-button-sm ws-tf-more', '', 'bi-three-dots', t('tf_menu', field.name));

            row.setAttribute('data-ws-tf-field', field.id);
            tile.appendChild(k.icon(ICONS[field.type] || 'bi-dot', ''));
            words.appendChild(k.el('span', 'ws-tf-name', field.name));
            words.appendChild(k.el('small', 'pg-text-meta', field.type_label));
            on.type = 'checkbox';
            on.setAttribute('role', 'switch');
            on.checked = !!field.on_card;
            on.disabled = !state.data.manage;
            on.setAttribute('aria-label', t('tf_on_card') + ': ' + field.name);
            on.addEventListener('change', function () {
                call('ws_task_field_save', { field_id: field.id, on_card: on.checked ? '1' : '0' }).catch(function (error) {
                    on.checked = !on.checked;
                    k.fail(error);
                });
            });
            more.setAttribute('aria-haspopup', 'menu');
            more.setAttribute('aria-expanded', 'false');
            more.addEventListener('click', function (event) {
                event.stopPropagation();

                if (state.menu && (state.menu.button === more)) {
                    menuClose(true);
                    return;
                }

                menuOpen(field, index, row, more);
            });
            row.appendChild(tile);
            row.appendChild(words);
            row.appendChild(on);
            row.appendChild(more);

            return row;
        }

        function menuOpen(field, index, row, button) {
            var menu = k.el('div', 'ws-cb-menu ws-tf-row-menu');
            var last = state.data.fields.length - 1;
            var entries = [{ icon: 'bi-pencil', label: t('tf_rename'), press: function () { rename(field, row); } }];

            menuClose(false);

            if (field.type === 'status') {
                entries.push({ icon: 'bi-list-ul', label: t('tf_choices'), press: function () { choicesForm(field); } });
            }

            entries.push({ icon: 'bi-arrow-up', label: t('tf_move_up'), off: index === 0, press: function () { call('ws_task_field_move', { field_id: field.id, direction: 'up' }).catch(k.fail); } });
            entries.push({ icon: 'bi-arrow-down', label: t('tf_move_down'), off: index === last, press: function () { call('ws_task_field_move', { field_id: field.id, direction: 'down' }).catch(k.fail); } });
            entries.push({ rule: true });
            entries.push({ icon: 'bi-trash3', label: t('tf_delete'), tone: 'bad', press: function () { remove(field); } });

            menu.setAttribute('role', 'menu');
            entries.forEach(function (entry) {
                if (entry.rule) {
                    menu.appendChild(k.el('div', 'ws-cb-mi-rule'));
                    return;
                }

                var item = k.el('button', 'ws-cb-mi' + (entry.tone ? ' ws-cb-mi-' + entry.tone : '') + (entry.off ? ' ws-cb-mi-off' : ''));

                item.type = 'button';
                item.disabled = !!entry.off;
                item.setAttribute('role', 'menuitem');
                item.appendChild(k.icon(entry.icon, ''));
                item.appendChild(k.el('span', '', entry.label));
                item.addEventListener('click', function () {
                    menuClose(false);
                    entry.press();
                });
                menu.appendChild(item);
            });

            row.appendChild(menu);
            // Under the last rows the menu runs past the window's foot: the
            // list scrolls it into view.
            menu.scrollIntoView({ block: 'nearest' });
            button.setAttribute('aria-expanded', 'true');
            state.menu = { button: button, node: menu };
            state.menu.outside = function (event) {
                if (state.menu && !menu.contains(event.target) && !button.contains(event.target)) {
                    menuClose(false);
                }
            };
            document.addEventListener('mousedown', state.menu.outside, true);
            menu.querySelector('button:not([disabled])').focus({ preventScroll: true });
        }

        function menuClose(focus) {
            var open = state.menu;

            if (!open) {
                return;
            }

            state.menu = null;
            document.removeEventListener('mousedown', open.outside, true);
            open.node.remove();
            open.button.setAttribute('aria-expanded', 'false');

            if (focus) {
                open.button.focus();
            }
        }

        // "Rename": the name becomes a field in place, as a column's does.
        function rename(field, row) {
            var words = row.querySelector('.ws-tf-words');
            var name = k.form.input('text', field.name, true);
            var done = false;

            state.renameStop = function () {
                done = true;
                state.renameStop = null;
            };
            name.classList.add('ws-tf-rename');
            name.setAttribute('aria-label', t('tf_new_name'));
            words.replaceChild(name, words.firstChild);
            name.focus();
            name.select();

            function finish() {
                if (done) {
                    return;
                }

                done = true;
                state.renameStop = null;

                if (name.value.trim() === '' || name.value.trim() === field.name) {
                    draw();
                    return;
                }

                call('ws_task_field_save', { field_id: field.id, name: name.value }).catch(function (error) {
                    k.fail(error);
                    draw();
                });
            }

            name.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    finish();
                }
            });
            name.addEventListener('blur', finish);
        }

        // "Delete the field" asks once, naming how many tasks hold a value.
        function remove(field) {
            k.api('ws_task_field_delete', { channel_id: channelId, field_id: field.id, ask: 1 }).then(function (answer) {
                var held = answer.tasks || 0;
                var line = k.el('p', 'pg-text-meta mb-0', held === 0 ? t('tf_delete_none') : ((held === 1) ? t('tf_delete_one') : t('tf_delete_some', held)));

                return k.ask(t('tf_delete_ask', field.name), t('delete'), true, line);
            }).then(function (yes) {
                if (yes) {
                    return call('ws_task_field_delete', { field_id: field.id });
                }
            }).catch(k.fail);
        }

        // The foot: "Add a field", or the form in its place; at the most
        // fields a channel keeps a quiet line says so.
        function foot() {
            var box = k.el('div', 'ws-tf-foot');

            if (!state.data.manage) {
                return box;
            }

            if (!state.data.can_add) {
                box.appendChild(k.el('p', 'pg-text-meta mb-0', t('tf_full', t('tf_max'))));
                return box;
            }

            var add = k.button('pg-button pg-button-quiet pg-button-sm ws-tf-add', t('tf_add'), 'bi-plus-lg');

            add.addEventListener('click', function () { addForm(box); });
            box.appendChild(add);

            return box;
        }

        function formBox(box, fields, saveLabel, send) {
            k.clear(box);
            box.appendChild(formNode(k, fields, saveLabel, draw, send));
        }

        function addForm(box) {
            var asked = newFieldFields(k);

            formBox(box, asked.node, t('tf_add_ok'), function () {
                return call('ws_task_field_save', asked.values());
            });
        }

        // "Choices": a status field's choices in the box "Choices, one a
        // line", in the foot's place.
        function choicesForm(field) {
            var asked = optionFields(k, 'status', { choices: field.choices_text });
            var box = body.querySelector('.ws-tf-foot');

            formBox(box, asked.node, t('tf_save'), function () {
                var data = optionValues(asked.take);

                data.field_id = field.id;

                return call('ws_task_field_save', data);
            });
        }

        k.api('ws_task_fields', { channel_id: channelId }).then(function (answer) {
            state.data = answer;
            draw();
        }).catch(function (error) {
            pgUI.dialog.hide(node);
            k.fail(error);
        });

        pgUI.dialog.get(node).show();
    }

    // ── The card's badges ────────────────────────────────────────────────

    // A text as a badge shows it: 32 characters, then three dots; the title
    // holds all of it.
    function badgeText(text) {
        var chars = Array.from(String(text || ''));

        return (chars.length > 32) ? chars.slice(0, 32).join('') + '\u2026' : chars.join('');
    }

    // What a badge writes after its field's name. A person is their first
    // name; "Former member", drawn for who left, is not a name to cut.
    function badgeValue(part) {
        if (part.type === 'person') {
            return (part.person && !part.person.gone) ? String(part.text).trim().split(/\s+/)[0] : part.text;
        }

        return (part.type === 'text') ? badgeText(part.text) : part.text;
    }

    // One field: its name quiet, then the value in the card's ink, a status
    // with its choice's dot, a person with their face; a ticked checkbox is
    // a check and the name. It is one image to a screen reader, named
    // "name: value", and never takes the focus: a press on it is a press on
    // the card. Name and value are each written in their own direction.
    function badge(part) {
        var k = kit();
        var node = k.el('span', 'ws-tf-badge');
        var name = k.el('span', 'ws-tf-badge-name', part.name);

        node.title = k.t('tf_named', part.name, part.tick ? k.t('tf_ticked') : part.text);
        node.setAttribute('role', 'img');
        node.setAttribute('aria-label', node.title);
        name.dir = 'auto';

        if (part.tick) {
            node.appendChild(k.icon('bi-check2', 'ws-tf-badge-tick'));
            node.appendChild(name);

            return node;
        }

        node.appendChild(name);

        if (part.status) {
            node.appendChild(dot(k.el, part.tone));
        } else if (part.person) {
            var face = k.avatar(part.person, '16px');
            var photo = face.querySelector('img');

            // A drag begun on the photo takes the card, not the picture.
            if (photo) {
                photo.draggable = false;
            }

            node.appendChild(face);
        }

        // A few characters keep their width; a longer value gives way to a
        // long name down to a few characters and an ellipsis.
        var text = badgeValue(part);
        var value = k.el('span', 'ws-tf-badge-value' + ((Array.from(text).length < 5) ? ' is-short' : ''), text);

        value.dir = 'auto';
        node.appendChild(value);

        return node;
    }

    // The row of a card's badges, in the order of the window "Task fields".
    function cardLine(parts) {
        var row = kit().el('div', 'ws-tf-badges');

        (parts || []).forEach(function (part) {
            row.appendChild(badge(part));
        });

        return row;
    }

    // ── The "Field" of the Board's Filter ────────────────────────────────

    // One control for all the fields offered: a button with "name: value"
    // that opens a list in the box under it, the fields first, then the
    // values of the one pressed. members: the people the person fields
    // offer; change({ id, value } or null) when another value is chosen.
    // Answers node, offer(fields), text() ('' while nothing is chosen) and
    // clear(), neither of which calls change.
    function filter(members, change) {
        var k = kit();
        var node = k.el('div', 'ws-tf-filter');
        var button = k.el('button', 'pg-input pg-input-sm ws-tf-filter-button');
        var words = k.el('span', 'ws-tf-ellipsis');
        var list = k.el('div', 'ws-tf-filter-list');
        var fields = [];
        var chosen = null;
        // The field whose values the open list shows; null for the fields.
        var inside = null;

        button.type = 'button';
        button.setAttribute('aria-expanded', 'false');
        words.dir = 'auto';
        button.appendChild(words);
        button.appendChild(k.icon('bi-chevron-down', 'ws-tf-filter-mark'));
        list.setAttribute('role', 'group');
        list.hidden = true;
        node.appendChild(button);
        node.appendChild(list);

        // A field's values: { value, label, dot and tone, or person }.
        function valuesOf(field) {
            if (field.type === 'status') {
                return field.choices.map(function (choice) {
                    return { value: choice.key, label: choice.label, dot: true, tone: choice.color };
                });
            }

            if (field.type === 'checkbox') {
                return [{ value: '1', label: t('tf_ticked') }, { value: '0', label: t('tf_unticked') }];
            }

            return [{ value: '-1', label: t('tf_nobody') }].concat(members.map(function (member) {
                return { value: String(member.id), label: member.name, person: member };
            }));
        }

        function text() {
            var field = chosen && fields.filter(function (item) { return item.id === chosen.id; })[0];
            var value = field && valuesOf(field).filter(function (item) { return item.value === chosen.value; })[0];

            return value ? k.t('tf_named', field.name, value.label) : '';
        }

        function show() {
            words.textContent = text() || t('tf_filter_every');
            button.title = text();
            button.setAttribute('aria-label', k.t('tf_named', t('tf_filter'), words.textContent));
        }

        function row(content, on, press) {
            var item = k.el('button', 'ws-tr-opt' + (on ? ' is-on' : ''));

            item.type = 'button';
            item.appendChild(content);
            // The list is drawn anew under the press: the box closes on a
            // press outside it and must not see a row that is gone.
            item.addEventListener('click', function (event) {
                event.stopPropagation();
                press();
            });
            list.appendChild(item);

            return item;
        }

        // A row's words, after a mark (an icon, a dot, a face) or alone.
        function line(label, mark) {
            var node = k.el('span', 'ws-tf-filter-row');
            var name = k.el('span', 'ws-tf-ellipsis', label);

            name.dir = 'auto';
            name.title = label;

            if (mark) {
                node.appendChild(mark);
            }

            node.appendChild(name);

            return node;
        }

        function valueRow(content, on, press) {
            var item = row(content, on, press);

            item.setAttribute('aria-pressed', on ? 'true' : 'false');
            item.appendChild(k.icon('bi-check-lg', 'ws-tr-opt-check'));
        }

        function pick(next) {
            var same = JSON.stringify(next) === JSON.stringify(chosen);

            chosen = next;
            show();
            close(true);

            if (!same) {
                change(next);
            }
        }

        function draw() {
            while (list.firstChild) {
                list.removeChild(list.firstChild);
            }

            list.setAttribute('aria-label', inside ? inside.name : t('tf_filter'));

            if (!inside) {
                valueRow(line(t('tf_filter_every')), !chosen, function () { pick(null); });
                fields.forEach(function (field) {
                    var item = row(line(field.name, k.icon(ICONS[field.type], 'ws-tf-filter-mark')), !!chosen && (chosen.id === field.id), function () {
                        inside = field;
                        draw();
                        focusRow();
                    });

                    item.setAttribute('aria-expanded', 'false');
                    item.setAttribute('data-ws-tf-field', field.id);
                    item.appendChild(k.icon('bi-chevron-right', 'ws-tf-filter-mark'));
                });

                return;
            }

            var field = inside;

            row(line(field.name, k.icon('bi-chevron-left', 'ws-tf-filter-mark')), false, backToFields)
                .setAttribute('aria-label', k.t('tf_named', k.t('menu_back'), field.name));

            valuesOf(field).forEach(function (item) {
                var mark = item.dot ? dot(k.el, item.tone) : (item.person ? k.avatar(item.person, '20px') : null);

                valueRow(line(item.label, mark), !!chosen && (chosen.id === field.id) && (chosen.value === item.value), function () {
                    pick({ id: field.id, value: item.value });
                });
            });
            place();
        }

        // The chosen row takes the focus, or the first one.
        function focusRow() {
            (list.querySelector('.is-on') || list.firstChild).focus();
        }

        function backToFields() {
            var from = inside;

            inside = null;
            draw();
            (list.querySelector('[data-ws-tf-field="' + from.id + '"]') || list.firstChild).focus();
        }

        // The floating box the control stands in: Escape goes back one list
        // before it closes the box, which moves up when the open list
        // reaches past the window's foot.
        function hold(on) {
            var box = node.closest('.ws-ctx');

            if (!box) {
                return;
            }

            if (!on) {
                delete box.wsBack;
                return;
            }

            box.wsBack = function () {
                if (inside) {
                    backToFields();
                } else {
                    close(true);
                }
            };
            place();
        }

        // The values are often a longer list than the fields: the box is
        // placed again at every drawing, or its end lies under the window.
        function place() {
            var box = list.hidden ? null : node.closest('.ws-ctx');

            if (box) {
                box.style.top = Math.max(8, Math.min(parseFloat(box.style.top) || 8, window.innerHeight - box.offsetHeight - 8)) + 'px';
            }
        }

        function close(focus) {
            list.hidden = true;
            inside = null;
            button.setAttribute('aria-expanded', 'false');
            hold(false);

            if (focus) {
                button.focus();
            }
        }

        button.addEventListener('click', function () {
            // Left open as the box closed over it, it is still open here.
            if (!list.hidden) {
                close(false);
                return;
            }

            draw();
            list.hidden = false;
            button.setAttribute('aria-expanded', 'true');
            hold(true);
            focusRow();
        });

        list.addEventListener('keydown', function (event) {
            var rows = Array.prototype.slice.call(list.children);
            var at = rows.indexOf(document.activeElement);
            var to = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: rows.length - 1 }[event.key];

            if ((to !== undefined) && (at !== -1)) {
                event.preventDefault();
                rows[(to + rows.length) % rows.length].focus();
            }
        });

        show();

        return {
            node: node,
            text: text,
            offer: function (next) {
                if (JSON.stringify(next) === JSON.stringify(fields)) {
                    return;
                }

                fields = next;
                show();

                // Changed under an open list: it starts at the fields again.
                if (!list.hidden) {
                    close(list.contains(document.activeElement));
                }
            },
            clear: function () {
                chosen = null;
                show();

                if (!list.hidden) {
                    close(false);
                }
            }
        };
    }

    window.PGWsTaskFields = { part: part, addForm: addForm, open: open, follow: follow, cardLine: cardLine, filter: filter, typedBox: typedBox };
})();
