/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's own task fields on the task screens
 * (includes/workspace/task_fields.php):
 *   PGWsTaskFields.rows(ctx, parts)
 *     The task drawer's value rows after "Labels", one a field in the
 *     channel's order, each value edited in its row as that type's cell:
 *     a text or figure field in place (Enter and leaving save, Esc gives
 *     up), a menu of the choices, the people picker or a date box under the
 *     row, a checkbox ticked on the press. "None" when empty; under the last
 *     row the quiet link "Fields" for who may change the channel's settings.
 *     ctx and parts are handed in by assets/js/workspace_task_read.js.
 *   PGWsTaskFields.open(channelId, changed)
 *     The window "Task fields": the count "4 of 10" in its head, a row a
 *     field (its type's tile, name, type, the switch "On the card", a "⋯"
 *     menu with Rename, Choices, Move up, Move down, Delete the field), and
 *     at its foot "Add a field". A bottom sheet at phone width.
 *   PGWsTaskFields.cardLine(parts)
 *     The Board card's quiet line of the fields marked "On the card".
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

    // ── The drawer's rows ────────────────────────────────────────────────

    // A value as its row shows it, by type; null for "None".
    function shown(ctx, row) {
        var h = ctx.h;

        if (row.text === '') {
            return null;
        }

        // A status is a pill in its choice's tone, its own dot first; a long
        // choice ends in an ellipsis inside the row, its whole label the title.
        if (row.type === 'status') {
            var pill = h.el('span', 'pg-pill ws-tf-pill');

            pill.appendChild(h.el('span', 'ws-tf-ellipsis', row.text));
            pill.title = row.text;

            if (row.tone) {
                pill.style.setProperty('--pg-tone', row.tone);
            }

            return pill;
        }

        if (row.type === 'date') {
            var day = h.el('span', 'ws-tf-date');

            day.appendChild(h.icon('bi-calendar3'));
            day.appendChild(document.createTextNode(row.text));

            return day;
        }

        if (row.type === 'person') {
            var who = h.el('span', 'ws-tr-person');
            var person = ((h.boot().people || []).filter(function (member) { return String(member.id) === String(row.form); })[0]) || { id: row.form, name: row.text };

            who.appendChild(h.avatar(person));
            who.appendChild(document.createTextNode(row.text));

            return who;
        }

        return h.el('span', (row.type === 'number' || row.type === 'money') ? 'ws-tf-figure' : '', row.text);
    }

    // Writes one value, then draws the page again from the stored task; a
    // refusal stands under the row in the store's words.
    function save(ctx, parts, row, value) {
        var h = ctx.h;
        var task = ctx.task;
        var drawer = ctx.drawer;
        var key = rowKey(row);

        h.api('ws_task_field_value', { task_id: task.id, field_id: row.id, value: value }).then(function () {
            return h.api('ws_task_get', { task_id: task.id });
        }).then(function (got) {
            if (parts.stillShown(drawer, task.id)) {
                parts.redraw(ctx, got.task, { saved: true, focus: key });
            }

            drawer.changed();
        }).catch(function (error) {
            if (parts.stillShown(drawer, task.id)) {
                parts.redraw(ctx, task, { why: { key: key, text: (error && error.message) ? error.message : h.t('error_generic') }, focus: key });
            }
        });
    }

    // Text, number and money: the value turns into its field in the row.
    function inlineRow(ctx, parts, row) {
        var h = ctx.h;
        var key = rowKey(row);
        var value = shown(ctx, row);
        var wrap = parts.valueRow(ctx, key, row.name, value || h.t('tr_none'), { empty: !value });

        if (!ctx.editable) {
            return wrap;
        }

        var plain = wrap.querySelector('.ws-tr-row');
        var button = h.el('button', 'ws-tr-row');

        button.type = 'button';
        button.setAttribute('data-ws-tr-key', key);
        button.setAttribute('data-ws-tr-name', row.name);

        while (plain.firstChild) {
            button.appendChild(plain.firstChild);
        }

        button.appendChild(h.icon('bi-pencil', 'ws-tr-pen'));
        plain.parentNode.replaceChild(button, plain);
        button.addEventListener('click', function () {
            var field = h.el('input', 'pg-input pg-input-sm ws-tf-input' + ((row.type === 'text') ? '' : ' is-figure'));
            var edit = h.el('div', 'ws-tr-row is-editing');
            var done = false;

            field.type = 'text';
            field.value = row.form;
            field.setAttribute('aria-label', row.name);
            field.inputMode = (row.type === 'text') ? 'text' : 'decimal';
            edit.appendChild(h.el('span', 'ws-tr-k', row.name));
            edit.appendChild(field);

            if ((row.type === 'money') && row.options && row.options.currency) {
                edit.appendChild(h.el('span', 'pg-text-meta ws-tf-unit', row.options.currency));
            }

            function finish(keep) {
                if (done) {
                    return;
                }

                done = true;

                if (keep && (field.value.trim() !== String(row.form).trim())) {
                    save(ctx, parts, row, field.value);
                    return;
                }

                edit.parentNode.replaceChild(button, edit);
                button.focus();
            }

            field.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    finish(true);
                } else if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    finish(false);
                }
            });
            field.addEventListener('blur', function () { finish(true); });
            button.parentNode.replaceChild(edit, button);
            field.focus();
            field.select();
        });

        return wrap;
    }

    // A checkbox: its 16 px box, ticked or cleared on the press.
    function checkRow(ctx, parts, row) {
        var h = ctx.h;
        var box = h.el('input', 'check ws-tf-check');
        var wrap = parts.valueRow(ctx, rowKey(row), row.name, box, {});

        box.type = 'checkbox';
        box.checked = row.form === '1';
        box.disabled = !ctx.editable;
        box.setAttribute('aria-label', row.name);
        box.setAttribute('data-ws-tr-key', rowKey(row));
        box.addEventListener('change', function () {
            save(ctx, parts, row, box.checked ? '1' : '');
        });

        return wrap;
    }

    // Status, person and date: a picker under the row, as the drawer's own.
    function pickRow(ctx, parts, row) {
        var h = ctx.h;
        var value = shown(ctx, row);

        return parts.valueRow(ctx, rowKey(row), row.name, value || h.t('tr_none'), {
            empty: !value,
            pick: function (box) {
                if (row.type === 'status') {
                    pickStatus(ctx, parts, row, box);
                } else if (row.type === 'person') {
                    pickPerson(ctx, parts, row, box);
                } else {
                    pickDate(ctx, parts, row, box);
                }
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
            var words = search.value.trim().toLowerCase();

            h.clear(list);
            list.appendChild(parts.option(ctx, h.el('span', 'pg-text-meta', t('tf_none_choice')), row.form === '', function () {
                choose(ctx, parts, row, '');
            }));

            (h.boot().people || []).forEach(function (member) {
                if (words && member.name.toLowerCase().indexOf(words) === -1) {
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

    // The date box of the type (with the time when the field keeps one);
    // "Save" writes it, "Clear" empties the value.
    function pickDate(ctx, parts, row, box) {
        var h = ctx.h;
        var k = kit();
        var withTime = !!(row.options && row.options.time);
        var field = k.form.input(withTime ? 'datetime-local' : 'date', row.form, true);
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

        // In the drawer the calendar stands open under the box and closes
        // when the box loses focus; a press on the foot keeps the focus, so
        // its buttons stay under the pointer until the click.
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

    function rows(ctx, parts) {
        var h = ctx.h;
        var part = ctx.task.field_drawer;
        var list = document.createDocumentFragment();

        if (!part) {
            return list;
        }

        (part.rows || []).forEach(function (row) {
            if (row.type === 'checkbox') {
                list.appendChild(checkRow(ctx, parts, row));
            } else if ((row.type === 'status') || (row.type === 'person') || (row.type === 'date')) {
                list.appendChild(ctx.editable ? pickRow(ctx, parts, row) : parts.valueRow(ctx, rowKey(row), row.name, shown(ctx, row) || h.t('tr_none'), { empty: row.text === '' }));
            } else {
                list.appendChild(inlineRow(ctx, parts, row));
            }
        });

        // The quiet "Fields" under the last row opens the window; the page is
        // read again once it closes, for the rows it changed.
        if (part.manage && ctx.task.channel_id) {
            var link = h.button('pg-button pg-button-ghost pg-button-sm ws-tf-link', t('tf_fields'), 'bi-sliders2');
            var task = ctx.task;

            link.addEventListener('click', function () {
                open(task.channel_id, function () {
                    h.api('ws_task_get', { task_id: task.id }).then(function (got) {
                        if (parts.stillShown(ctx.drawer, task.id)) {
                            parts.redraw(ctx, got.task, {});
                        }
                    }).catch(function () {});
                });
            });
            list.appendChild(link);
        }

        return list;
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

    function open(channelId, changed) {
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
        var state = { data: null, menu: null, dirty: false, renameStop: null };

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

            if (state.dirty && changed) {
                changed();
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
                state.dirty = state.dirty || (action !== 'ws_task_fields');
                state.data = answer;
                draw();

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

        // The foot: "Add a field" and the card's limit, or the form in its
        // place; at ten fields a quiet line says so.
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
            box.appendChild(k.el('span', 'pg-text-meta ws-tf-hint', t('tf_card_hint', t('tf_card_max'))));

            return box;
        }

        function formBox(box, fields, saveLabel, send) {
            var form = k.el('div', 'ws-tf-form');
            var error = k.form.error('');
            var actions = k.el('div', 'ws-tf-form-foot');
            var cancel = k.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
            var ok = k.form.save(saveLabel);

            k.clear(box);
            form.appendChild(fields);
            form.appendChild(error);
            cancel.addEventListener('click', draw);
            ok.addEventListener('click', go);
            form.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') && (event.target.tagName === 'INPUT')) {
                    event.preventDefault();
                    go();
                }
            });
            actions.appendChild(cancel);
            actions.appendChild(ok);
            form.appendChild(actions);
            box.appendChild(form);

            function go() {
                ok.disabled = true;
                send().catch(function (failed) {
                    ok.disabled = false;
                    error.textContent = (failed && failed.message) ? failed.message : t('error_generic');
                    error.classList.remove('d-none');
                });
            }

            var first = form.querySelector('input, select, textarea');

            if (first) {
                first.focus();
            }
        }

        function addForm(box) {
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

            formBox(box, fields, t('tf_add_ok'), function () {
                var data = optionValues(asked.take);

                data.name = name.value;
                data.type = type.value;

                return call('ws_task_field_save', data);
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

    // ── The card's line ──────────────────────────────────────────────────

    // "Budget 12.000 TRY · Stage ● Review": the name quiet, the value in the
    // card's ink, a ticked checkbox as its name with a tick.
    function cardLine(parts) {
        var k = kit();
        var line = k.el('div', 'ws-tf-line');

        (parts || []).forEach(function (part, index) {
            var item = k.el('span', 'ws-tf-part');

            // The middle dot goes with the field after it, so a wrapped
            // line never ends on one.
            if (index > 0) {
                item.appendChild(k.el('span', 'ws-tf-sep', '\u00b7'));
            }

            item.appendChild(k.el('span', 'ws-tf-part-name ws-tf-ellipsis', part.name));

            if (part.tick) {
                item.appendChild(k.icon('bi-check2', 'ws-tf-tick'));
            } else {
                var value = k.el('span', 'ws-tf-part-value');

                if (part.status) {
                    value.appendChild(dot(k.el, part.tone));
                }

                // A long value ends in an ellipsis on the card's one line.
                value.appendChild(k.el('span', 'ws-tf-ellipsis', part.text));
                item.title = part.name + ' ' + part.text;
                item.appendChild(value);
            }

            line.appendChild(item);
        });

        return line;
    }

    window.PGWsTaskFields = { rows: rows, open: open, cardLine: cardLine };
})();
