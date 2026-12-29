/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the time spent on tasks, on the screens.
 *
 * assets/js/workspace.js asks this file for its parts and lends it its own
 * helpers (api, ask, toast, t, el, ...), so nothing here talks to the server
 * or shows a text any other way:
 *   PGWsTaskTime.drawer(task, helpers, onChange)   the Time part of the drawer
 *   PGWsTaskTime.rowTags(container, task, helpers)  the time on a task row
 *   PGWsTaskTime.channelCard(channel, helpers)      the card on a channel's Summary tab
 *   PGWsTaskTime.cardRate(person, card, helpers)    the own hourly rate on a person's card
 *   PGWsTaskTime.myTime(container, helpers)         My time on the tasks screen
 *   PGWsTaskTime.boardTag(time, helpers)            planned and spent on a board row
 *
 * A running timer counts here, from the moment the server started it; the
 * server counts it again when it is stopped (includes/workspace/task_time.php),
 * so what is kept never depends on this page having stayed open.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // A button of the look's recipes (.pg-button): its gap spaces the icon,
    // so the icon carries no margin.
    function lookButton(h, className, label, iconName, title) {
        var node = h.button(className, label, '', title);

        if (iconName) {
            node.insertBefore(h.icon(iconName, ''), node.firstChild);
        }

        return node;
    }

    // h:mm:ss of a timer that has run so many seconds.
    function clock(seconds) {
        seconds = Math.max(0, Math.floor(seconds));

        var hours = Math.floor(seconds / 3600);
        var minutes = Math.floor((seconds % 3600) / 60);
        var rest = seconds % 60;

        return hours + ':' + (minutes < 10 ? '0' : '') + minutes + ':' + (rest < 10 ? '0' : '') + rest;
    }

    // Ticks once a second while the node is on the page, and stops by itself
    // once it is gone (the drawer drawn again, or closed and emptied).
    function ticker(node, startedAt, serverNow) {
        var offset = serverNow - (Date.now() / 1000);

        function draw() {
            node.textContent = clock((Date.now() / 1000) + offset - startedAt);
        }

        draw();

        var timer = setInterval(function () {
            if (!document.body.contains(node)) {
                clearInterval(timer);
                return;
            }

            draw();
        }, 1000);
    }

    // Named with the "spent of" sentence the drawer head prints.
    function shareBar(h, share, label) {
        var bar = h.el('div', 'progress ws-progress ws-task-time-bar' + (share.over ? ' ws-task-time-over' : ''));
        var fill = h.el('div', 'progress-bar');

        bar.setAttribute('role', 'progressbar');
        bar.setAttribute('aria-label', label);
        bar.setAttribute('aria-valuemin', '0');
        bar.setAttribute('aria-valuemax', '100');
        bar.setAttribute('aria-valuenow', String(share.percent));
        fill.style.width = share.percent + '%';
        bar.appendChild(fill);

        return bar;
    }

    // What the time offered for a forgotten timer stands on: the moment the
    // person was last seen at work, else the hours of their day.
    function offered(h, item) {
        var text = item.seen_at ? h.t('tt_seen', window.PGWsDates.text(item.seen_at, 'date_and_time')) : h.t('tt_day_hours');

        return h.el('div', 'small fg-secondary mt-1', item.suggest ? text : '');
    }

    // ── The drawer ─────────────────────────────────────────────────────

    function drawer(task, h, onChange) {
        var wrap = h.el('div', 'ws-task-time');

        function changed(time) {
            task.time = time;
            draw();

            if (onChange) {
                onChange();
            }
        }

        function draw() {
            var time = task.time;

            h.clear(wrap);

            var head = h.el('div', 'ws-task-time-head');
            head.appendChild(h.icon('bi-stopwatch', 'me-1'));
            head.appendChild(h.el('span', 'fw-semibold', h.t('tt_title')));
            head.appendChild(h.el('span', 'ws-grow'));

            var compare = h.el('span', 'fg-secondary' + (time.share && time.share.over ? ' fg-danger' : ''), time.compare);

            if (time.share && time.share.over) {
                compare.title = h.t('tt_over');
            }

            head.appendChild(compare);
            wrap.appendChild(head);

            if (time.share) {
                wrap.appendChild(shareBar(h, time.share, time.compare));
            }

            // A timer running here keeps its Stop for a person taken off
            // the task while it ran (timer_offer, task_time.php).
            if (time.timer_offer) {
                wrap.appendChild(timerRow(time));
            }

            if (time.can_log) {
                wrap.appendChild(addForm(time));
            }

            wrap.appendChild(entryList(time));
        }

        // A start stopped a timer forgotten on another task: says so, with
        // the way to correct it, and answers whether it did.
        function toldKept(time, number) {
            var kept = (time.kept || []).filter(function (item) { return item.number === number; })[0];

            if (kept) {
                h.toast(kept.line, 'warning', { delay: 20000, label: h.t('tt_correct'), onClick: function () { h.openTask(kept.task_id); } });
            }

            return !!kept;
        }

        // A forgotten timer (ws_task_time_question()): its row asks how
        // long the person worked. Cancel leaves it running.
        function questionForm(time, ask) {
            var form = h.el('div', 'ws-task-time-add row g-3 align-items-end mb-5');
            var box = h.el('div', 'col-12');
            var caption = h.el('label', 'pg-field-label', ask.text);
            var amount = h.el('input', 'pg-input pg-input-sm');

            amount.type = 'text';
            amount.placeholder = h.t('tt_placeholder');
            amount.maxLength = 20;
            amount.value = ask.suggest;
            amount.id = h.nextId('ws-task-time-');
            caption.htmlFor = amount.id;
            box.appendChild(caption);
            box.appendChild(amount);
            box.appendChild(offered(h, ask));
            form.appendChild(box);

            var foot = h.el('div', 'col-12 d-flex flex-wrap align-items-center gap-3');
            var away = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('tt_throw_away'), 'bi-trash');
            // Cancel and Save stay side by side where the line is too short.
            var pair = h.el('div', 'd-flex gap-3 ms-auto');
            var cancel = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cancel'));
            var save = lookButton(h, 'pg-button pg-button-fill pg-button-sm', h.t('save'), 'bi-check-lg');

            function send(action, data, said) {
                away.disabled = save.disabled = true;

                h.api(action, data).then(function (answer) {
                    if (said) {
                        h.toast(said, 'success');
                    }

                    changed(answer.time);
                }).catch(function (error) {
                    away.disabled = save.disabled = false;
                    h.fail(error);
                    amount.focus();
                });
            }

            function submit() {
                if (amount.value.trim() === '') {
                    amount.focus();
                    return;
                }

                send('ws_task_time_stop', { task_id: task.id, ask: 1, text: amount.value.trim() }, h.t('tt_saved'));
            }

            function close() {
                var row = timerRow(time);

                form.parentNode.replaceChild(row, form);
                row.querySelector('button').focus();
            }

            save.addEventListener('click', submit);
            cancel.addEventListener('click', close);
            away.addEventListener('click', function () {
                h.ask(h.t('tt_delete_confirm'), h.t('delete'), true).then(function (yes) {
                    if (yes) {
                        send('ws_task_time_delete', { entry_id: ask.entry_id }, '');
                    }
                });
            });
            form.addEventListener('keydown', function (event) {
                if (event.isComposing) {
                    return;
                }

                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    close();
                } else if ((event.key === 'Enter') && (event.target === amount)) {
                    event.preventDefault();
                    submit();
                }
            });

            foot.appendChild(away);
            pair.appendChild(cancel);
            pair.appendChild(save);
            foot.appendChild(pair);
            form.appendChild(foot);

            return { node: form, input: amount };
        }

        function timerRow(time) {
            var row = h.el('div', 'ws-task-time-timer');
            var timer = time.timer;

            if (time.timer_offer === 'stop') {
                var counter = h.el('span', 'ws-task-time-clock');
                row.appendChild(h.icon('bi-record-circle', 'fg-danger me-1'));
                row.appendChild(h.el('span', 'me-3', h.t('tt_running_here')));
                row.appendChild(counter);
                ticker(counter, timer.started_at, time.now);

                var stop = lookButton(h, 'pg-button pg-button-danger pg-button-sm ms-auto', h.t('tt_stop'), 'bi-stop-circle');
                stop.addEventListener('click', function () {
                    stop.disabled = true;
                    h.api('ws_task_time_stop', { task_id: task.id, ask: 1 }).then(function (data) {
                        if (data.ask) {
                            var form = questionForm(time, data.ask);

                            row.parentNode.replaceChild(form.node, row);
                            form.input.focus();
                            form.input.select();
                            return;
                        }

                        h.toast(h.t('tt_saved'), 'success');
                        changed(data.time);
                    }).catch(function (error) {
                        stop.disabled = false;
                        h.fail(error);
                    });
                });
                row.appendChild(stop);

                return row;
            }

            if (timer) {
                row.appendChild(h.el('span', 'small fg-secondary', h.t('tt_running_other', timer.number)));
            }

            var start = lookButton(h, 'pg-button pg-button-quiet pg-button-sm ms-auto', h.t('tt_start'), 'bi-play-circle');
            start.addEventListener('click', function () {
                start.disabled = true;
                h.api('ws_task_time_start', { task_id: task.id }).then(function (data) {
                    if (data.stopped && !toldKept(data.time, data.stopped)) {
                        h.toast(h.t('tt_stopped_other', data.stopped), 'info');
                    }

                    changed(data.time);
                }).catch(function (error) {
                    start.disabled = false;
                    h.fail(error);
                });
            });
            row.appendChild(start);

            return row;
        }

        function addForm(time) {
            var form = h.el('div', 'ws-task-time-add row g-3 align-items-end');

            function cell(className, label, control) {
                var box = h.el('div', className);
                var caption = h.el('label', 'pg-field-label', label);

                control.id = h.nextId('ws-task-time-');
                caption.htmlFor = control.id;
                box.appendChild(caption);
                box.appendChild(control);
                form.appendChild(box);

                return control;
            }

            var amount = h.el('input', 'pg-input pg-input-sm');
            amount.type = 'text';
            amount.placeholder = h.t('tt_placeholder');
            amount.maxLength = 20;
            cell('col-6 md:col-4', h.t('tt_time'), amount);

            var day = h.el('input', 'pg-input pg-input-sm');
            h.dateField(day, 'date');
            day.value = time.today;
            day.max = time.last_day;
            cell('col-6 md:col-4', h.t('tt_day'), day);

            var person = null;

            if (time.for_others) {
                var people = ((h.boot() || {}).people || []).map(function (member) { return [member.id, member.name]; });
                person = cell('col-12 md:col-4', h.t('tt_person'), h.select(people, h.boot().me.id));
            }

            var note = h.el('input', 'pg-input pg-input-sm');
            note.type = 'text';
            note.maxLength = 255;
            cell(person ? 'col-12' : 'col-12 md:col-4', h.t('tt_note'), note);

            var foot = h.el('div', 'col-12 d-flex align-items-center gap-3');
            var check = h.el('div', 'form-field mb-0');
            var billable = h.el('input', 'check');
            var billableLabel = h.el('label', 'small', h.t('tt_billable'));

            billable.type = 'checkbox';
            billable.checked = true;
            billable.id = h.nextId('ws-task-time-bill-');
            billableLabel.htmlFor = billable.id;
            check.appendChild(billable);
            check.appendChild(billableLabel);
            foot.appendChild(check);

            var add = lookButton(h, 'pg-button pg-button-quiet pg-button-sm ms-auto', h.t('tt_add'), 'bi-plus-lg');

            function submit() {
                if (amount.value.trim() === '') {
                    amount.focus();
                    return;
                }

                add.disabled = true;

                h.api('ws_task_time_add', {
                    task_id: task.id,
                    text: amount.value.trim(),
                    worked_on: day.value,
                    note: note.value.trim(),
                    billable: billable.checked ? 1 : 0,
                    user_id: person ? (parseInt(person.value, 10) || 0) : 0
                }).then(function (data) {
                    h.toast(h.t('tt_saved'), 'success');
                    changed(data.time);
                }).catch(function (error) {
                    add.disabled = false;
                    h.fail(error);

                    if (error.field === 'minutes') {
                        amount.focus();
                    }
                });
            }

            add.addEventListener('click', submit);
            amount.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') && !event.isComposing) {
                    event.preventDefault();
                    submit();
                }
            });
            foot.appendChild(add);
            form.appendChild(foot);

            return form;
        }

        // One row of the time list turned into a small form in place: the
        // entry's own time, day, note and billable, saved through the same
        // check as the API's update route. Only one row is in a form at a time.
        var editing = null;

        // Puts the row back. With giveFocus (Cancel, Escape) the row's Edit
        // button takes the focus again: the form held it, and once the form
        // leaves the page the browser drops it on the body.
        function closeEdit(giveFocus) {
            var button = editing ? editing.button : null;

            if (editing && editing.form.parentNode) {
                editing.form.parentNode.replaceChild(editing.row, editing.form);
            }

            editing = null;

            if (giveFocus && button && button.isConnected) {
                button.focus();
            }
        }

        // After a save the list is drawn again: the new row's Edit button of
        // the same entry takes the focus.
        function focusEditButton(entryId) {
            var button = wrap.querySelector('[data-ws-time-edit="' + String(entryId) + '"]');

            if (button) {
                button.focus();
            }
        }

        function editForm(time, entry, row, button) {
            closeEdit(false);

            var form = h.el('div', 'ws-task-time-add row g-3 align-items-end');

            function cell(className, label, control) {
                var box = h.el('div', className);
                var caption = h.el('label', 'pg-field-label', label);

                control.id = h.nextId('ws-task-time-');
                caption.htmlFor = control.id;
                box.appendChild(caption);
                box.appendChild(control);
                form.appendChild(box);

                return control;
            }

            // Above the fields: under one of them it would lift it off the line.
            if (entry.kept) {
                var hint = h.el('div', 'col-12');

                hint.appendChild(offered(h, entry));
                form.appendChild(hint);
            }

            var amount = h.el('input', 'pg-input pg-input-sm');
            amount.type = 'text';
            amount.placeholder = h.t('tt_placeholder');
            amount.maxLength = 20;
            amount.value = entry.kept ? entry.suggest : String(entry.minutes);
            cell('col-6 md:col-4', h.t('tt_time'), amount);

            var day = h.el('input', 'pg-input pg-input-sm');
            h.dateField(day, 'date');
            day.value = entry.worked_on;
            day.max = time.last_day;
            cell('col-6 md:col-4', h.t('tt_day'), day);

            var note = h.el('input', 'pg-input pg-input-sm');
            note.type = 'text';
            note.maxLength = 255;
            note.value = entry.note || '';
            cell('col-12 md:col-4', h.t('tt_note'), note);

            var foot = h.el('div', 'col-12 d-flex align-items-center gap-3');
            var check = h.el('div', 'form-field mb-0');
            var billable = h.el('input', 'check');
            var billableLabel = h.el('label', 'small', h.t('tt_billable'));

            billable.type = 'checkbox';
            billable.checked = !!(entry.billable || entry.kept);
            billable.id = h.nextId('ws-task-time-bill-');
            billableLabel.htmlFor = billable.id;
            check.appendChild(billable);
            check.appendChild(billableLabel);
            foot.appendChild(check);

            var cancel = h.button('pg-button pg-button-ghost pg-button-sm ms-auto', h.t('cancel'));
            var save = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('save'), 'bi-check-lg');

            function submit() {
                if (amount.value.trim() === '') {
                    amount.focus();
                    return;
                }

                save.disabled = true;

                h.api('ws_task_time_update', {
                    entry_id: entry.id,
                    text: amount.value.trim(),
                    worked_on: day.value,
                    note: note.value.trim(),
                    billable: billable.checked ? 1 : 0
                }).then(function (data) {
                    editing = null;
                    h.toast(h.t('tt_saved'), 'success');
                    changed(data.time);
                    focusEditButton(entry.id);
                }).catch(function (error) {
                    save.disabled = false;
                    h.fail(error);

                    if (error.field === 'minutes') {
                        amount.focus();
                    } else if (error.field === 'worked_on') {
                        day.focus();
                    }
                });
            }

            cancel.addEventListener('click', function () {
                closeEdit(true);
            });
            save.addEventListener('click', submit);
            form.addEventListener('keydown', function (event) {
                if (event.isComposing) {
                    return;
                }

                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                    closeEdit(true);
                } else if ((event.key === 'Enter') && (event.target.tagName === 'INPUT') && (event.target.type !== 'checkbox')) {
                    event.preventDefault();
                    submit();
                }
            });
            foot.appendChild(cancel);
            foot.appendChild(save);
            form.appendChild(foot);

            row.parentNode.replaceChild(form, row);
            editing = { row: row, form: form, button: button || null };
            amount.focus();
            amount.select();
        }

        function entryList(time) {
            var list = h.el('div', 'ws-task-time-list');

            editing = null;

            if (!time.entries.length) {
                list.appendChild(h.el('div', 'small fg-secondary', h.t('tt_none')));
                return list;
            }

            time.entries.forEach(function (entry) {
                var row = h.el('div', 'ws-task-time-row');

                row.appendChild(h.avatar(entry.person || {}));

                var main = h.el('div', 'ws-grow');
                var line = h.el('div', 'ws-task-time-row-head');
                line.appendChild(h.el('b', '', entry.person ? entry.person.name : ''));
                line.appendChild(h.el('span', 'fg-secondary', entry.day_label));

                if (!entry.billable) {
                    line.appendChild(h.el('span', 'badge badge-subtle theme-secondary', h.t('tt_not_billable')));
                }

                if (entry.invoice_id) {
                    line.appendChild(h.el('span', 'badge theme-secondary', h.t(entry.on_draft ? 'tt_on_draft' : 'tt_on_invoice')));
                }

                main.appendChild(line);

                if (entry.note) {
                    main.appendChild(h.el('div', 'small', entry.note));
                }

                if (entry.kept && entry.can_edit) {
                    main.appendChild(h.el('div', 'small fg-secondary', h.t('tt_kept')));

                    var correct = h.button('pg-button pg-button-quiet pg-button-sm mt-2', h.t('tt_correct'));
                    correct.addEventListener('click', function () {
                        editForm(time, entry, row, correct);
                    });
                    main.appendChild(correct);
                }

                row.appendChild(main);
                row.appendChild(h.el('span', 'ws-task-time-amount' + (entry.running ? ' fg-danger' : ''), entry.label));

                if (entry.can_edit) {
                    var edit = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-pencil', h.t('edit'));
                    edit.setAttribute('data-ws-time-edit', String(entry.id));
                    edit.addEventListener('click', function () {
                        editForm(time, entry, row, edit);
                    });
                    row.appendChild(edit);
                }

                if (entry.can_delete) {
                    var remove = h.button('pg-icon-button pg-icon-button-sm ws-tool-danger', '', 'bi-trash', h.t('delete'));
                    remove.addEventListener('click', function () {
                        h.ask(h.t('tt_delete_confirm'), h.t('delete'), true).then(function (yes) {
                            if (!yes) {
                                return;
                            }

                            h.api('ws_task_time_delete', { entry_id: entry.id }).then(function (data) {
                                changed(data.time);
                            }).catch(h.fail);
                        });
                    });
                    row.appendChild(remove);
                }

                list.appendChild(row);
            });

            (time.held_notes || []).forEach(function (note) {
                list.appendChild(h.el('div', 'small fg-secondary mt-2', note));
            });

            list.appendChild(h.el('div', 'ws-task-time-total', h.t('tt_total', time.total_label)));

            return list;
        }

        draw();

        return wrap;
    }

    // ── A task row ─────────────────────────────────────────────────────

    function rowTags(container, task, h) {
        if (!task.time_label) {
            return;
        }

        var tag = h.el('span', 'ws-task-time-tag ms-3');
        tag.appendChild(h.icon('bi-stopwatch', 'me-1'));
        tag.appendChild(document.createTextNode(task.time_label));
        tag.title = h.t('tt_title');
        container.appendChild(tag);
    }

    // ── A channel's Summary tab ────────────────────────────────────────

    function channelCard(channel, h) {
        var card = h.el('div', 'card ws-task-time-card');
        var header = h.el('div', 'card-header d-flex justify-content-between align-items-center');
        var body = h.el('div', 'card-body');

        // The Workspace card title: as the overview cards draw theirs.
        var heading = h.el('h3', 'h6 mb-0');
        heading.appendChild(h.icon('bi-stopwatch', 'me-1'));
        heading.appendChild(document.createTextNode(h.t('tt_card')));
        header.appendChild(heading);
        card.appendChild(header);
        card.appendChild(body);

        // Fills an open draft form again once the channel's rates are saved.
        var refill = null;

        function draw(data) {
            h.clear(body);
            refill = null;

            var stats = h.el('div', 'ws-task-time-stats');

            [[h.t('tt_month'), data.month_label], [h.t('tt_all'), data.total_label], [h.t('tt_unbilled'), data.unbilled_label]].forEach(function (item) {
                var stat = h.el('div', 'ws-task-time-stat');
                stat.appendChild(h.el('div', 'small fg-secondary', item[0]));
                stat.appendChild(h.el('div', 'fw-semibold', item[1]));
                stats.appendChild(stat);
            });

            body.appendChild(stats);

            if (data.people.length) {
                body.appendChild(h.el('div', 'small fw-semibold mt-5 mb-1', h.t('tt_by_person')));

                data.people.forEach(function (item) {
                    var line = h.el('div', 'ws-task-time-row');
                    line.appendChild(h.avatar(item.person || {}));
                    line.appendChild(h.el('span', 'ws-grow', item.person ? item.person.name : ''));
                    line.appendChild(h.el('span', 'ws-task-time-amount', item.label));
                    body.appendChild(line);
                });
            } else {
                body.appendChild(h.el('div', 'small fg-secondary mt-5', h.t('tt_none')));
            }

            if (data.invoices.length) {
                body.appendChild(h.el('div', 'small fw-semibold mt-5 mb-1', h.t('tt_invoices')));

                data.invoices.forEach(function (invoice) {
                    var line = h.el('div', 'ws-task-time-row mb-2');
                    var main = h.el('div', 'ws-grow');
                    var label = h.el(invoice.url ? 'a' : 'span', '', invoice.label);

                    if (invoice.url) {
                        label.href = invoice.url;
                    }

                    main.appendChild(label);

                    if (invoice.note) {
                        main.appendChild(h.el('div', 'small fg-secondary', invoice.note));
                    }

                    line.appendChild(main);
                    line.appendChild(h.el('span', 'ws-task-time-amount', invoice.time_label));

                    if (invoice.can_unlink) {
                        var unlink = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-link-45deg', h.t('tt_unlink'));
                        unlink.addEventListener('click', function () {
                            h.ask(invoice.confirm, h.t('tt_unlink'), true).then(function (yes) {
                                if (!yes) {
                                    return;
                                }

                                h.api('ws_task_time_unlink', { channel_id: channel.id, invoice_id: invoice.id }).then(function (result) {
                                    h.toast(h.t('tt_unlinked'), 'success');
                                    draw(result.card);
                                }).catch(h.fail);
                            });
                        });
                        line.appendChild(unlink);
                    }

                    body.appendChild(line);
                });
            }

            // Only where the ERP, the customer and the right are all there;
            // the server asks again when the draft is made.
            if (data.can_invoice && data.unbilled > 0) {
                var open = lookButton(h, 'pg-button pg-button-quiet pg-button-sm mt-5', h.t('tt_invoice'), 'bi-receipt');
                open.addEventListener('click', function () {
                    open.remove();
                    body.appendChild(invoiceForm(data));
                });
                body.appendChild(open);
            }

            // The channel's stored rates, for whoever may write in the ERP.
            if (data.can_rate) {
                var rates = lookButton(h, 'pg-button pg-button-ghost pg-button-sm mt-5', h.t('tt_rates'), 'bi-cash-coin');
                rates.addEventListener('click', function () {
                    rates.disabled = true;
                    h.api('ws_time_rates', { channel_id: channel.id }).then(function (answer) {
                        var form = ratesForm(answer);

                        rates.replaceWith(form);
                        form.querySelector('input').focus();
                    }).catch(function (error) {
                        rates.disabled = false;
                        h.fail(error);
                    });
                });
                body.appendChild(rates);
            }
        }

        // Everyone's rate, the people who have one of their own, and one more
        // person's; an empty box is no rate.
        function ratesForm(answer) {
            var form = h.el('div', 'ws-task-time-rates mt-5');
            var list = h.el('div', '');
            var boxes = {};
            var was = {};

            function box(id, label, value) {
                var line = h.el('div', 'ws-task-time-row mb-2');
                var name = h.el('label', 'ws-grow', label);
                var input = h.el('input', 'pg-input pg-input-sm ws-task-time-rate');

                input.type = 'text';
                input.inputMode = 'decimal';
                input.autocomplete = 'off';
                input.setAttribute('data-pg-secret', '');
                input.id = h.nextId('ws-time-rate-');
                input.value = value;
                name.htmlFor = input.id;
                line.appendChild(name);
                line.appendChild(input);
                list.appendChild(line);
                boxes[id] = input;

                return input;
            }

            (answer.rates || []).forEach(function (item) {
                was[item.id] = item.value;
                box(item.id, item.id ? item.name : h.t('tt_rate_everyone', answer.currency), item.value);
            });

            form.appendChild(h.el('div', 'small fw-semibold mb-1', h.t('tt_rates')));
            form.appendChild(h.el('div', 'small fg-secondary mb-3', h.t('tt_rates_help')));
            form.appendChild(list);

            var others = ((h.boot() || {}).people || []).filter(function (person) { return !boxes[person.id]; });

            if (others.length) {
                var caption = h.el('label', 'pg-field-label', h.t('tt_rate_add'));
                var pick = h.select([['', h.t('tt_rate_pick')]].concat(others.map(function (person) { return [person.id, person.name]; })), '');

                pick.className = 'pg-input pg-input-sm';
                pick.id = h.nextId('ws-time-rate-');
                caption.htmlFor = pick.id;
                pick.addEventListener('change', function () {
                    var chosen = pick.options[pick.selectedIndex];

                    if (!pick.value) {
                        return;
                    }

                    box(pick.value, chosen.textContent, '').focus();
                    chosen.remove();
                    pick.value = '';
                });
                form.appendChild(caption);
                form.appendChild(pick);
            }

            var save = lookButton(h, 'pg-button pg-button-quiet pg-button-sm mt-3', h.t('tt_rates_save'), 'bi-check-lg');

            save.addEventListener('click', function () {
                var rates = {};

                Object.keys(boxes).forEach(function (id) { rates[id] = boxes[id].value; });
                save.disabled = true;

                h.api('ws_time_rates_save', { channel_id: channel.id, rates: rates, was: was }).then(function (saved) {
                    h.toast(h.t('tt_rates_saved'), 'success');
                    form.replaceWith(ratesForm(saved));

                    if (refill) {
                        refill();
                    }
                }).catch(function (error) {
                    save.disabled = false;
                    h.fail(error);

                    var refused = /^rates\[(\d+)\]$/.exec(error.field || '');

                    if (refused && boxes[refused[1]]) {
                        boxes[refused[1]].focus();
                    }
                });
            });
            form.appendChild(save);

            // Rates kept from another base currency: they fill nothing.
            if (answer.other && answer.other.text) {
                var kept = h.el('div', 'small fg-secondary text-break mt-3 mb-2', answer.other.text);
                var drop = lookButton(h, 'pg-button pg-button-danger pg-button-sm', h.t('tt_rates_other_delete'), 'bi-trash');

                kept.setAttribute('data-pg-secret', '');
                drop.addEventListener('click', function () {
                    h.ask(h.t('tt_rates_other_ask'), h.t('delete'), true).then(function (yes) {
                        if (!yes) {
                            return;
                        }

                        h.api('ws_time_rates_save', { channel_id: channel.id, other: answer.other.currencies }).then(function (saved) {
                            h.toast(h.t('tt_rates_other_gone'), 'success');
                            form.replaceWith(ratesForm(saved));
                        }).catch(h.fail);
                    });
                });
                form.appendChild(kept);
                form.appendChild(drop);
            }

            return form;
        }

        function invoiceForm(data) {
            var form = h.el('div', 'ws-task-time-invoice row g-3 mt-3');

            function cell(label, control) {
                // Two a line at every width: the card is a narrow column.
                var box = h.el('div', 'col-6');
                var caption = h.el('label', 'pg-field-label', label);

                control.id = h.nextId('ws-task-time-inv-');
                caption.htmlFor = control.id;
                box.appendChild(caption);
                box.appendChild(control);
                form.appendChild(box);

                return control;
            }

            function input(type, value) {
                var node = h.el('input', 'pg-input pg-input-sm');
                node.type = type;
                node.value = value || '';
                return node;
            }

            function dayInput(value) {
                var node = input('text', value);
                return h.dateField(node, 'date');
            }

            form.appendChild(h.el('div', 'col-12 small fg-secondary', h.t('tt_invoice_help')));

            if (data.held_note) {
                form.appendChild(h.el('div', 'col-12 small fg-secondary', data.held_note));
            }

            var from = cell(h.t('tt_from'), dayInput(data.from));
            var to = cell(h.t('tt_to'), dayInput(data.today));
            var rate = cell(h.t('tt_rate', data.currency), input('text', ''));
            var tax = cell(data.tax.label, input('text', data.tax.rate));

            rate.inputMode = 'decimal';
            tax.inputMode = 'decimal';

            // A stored rate opens in its box with where it came from under it;
            // what is typed over it is kept while the days change.
            function fill(box, note, stored) {
                var typed = box.value !== (box.pgFilled || '');

                if (!typed) {
                    box.value = box.pgFilled = (stored || {}).rate || '';
                    box.pgFrom = (stored || {}).from || '';
                }

                sayFrom(box, note);
            }

            // Only while the box holds what was filled in.
            function sayFrom(box, note) {
                note.textContent = (box.pgFilled && (box.value === box.pgFilled)) ? box.pgFrom : '';
                note.classList.toggle('mb-2', note.textContent !== '');
            }

            function noteFor(box) {
                var note = h.el('div', 'small fg-secondary');

                note.id = h.nextId('ws-task-time-inv-');
                box.setAttribute('aria-describedby', note.id);
                box.setAttribute('data-pg-secret', '');
                box.addEventListener('input', function () { sayFrom(box, note); });

                return note;
            }

            var rateNote = noteFor(rate);
            rate.parentNode.appendChild(rateNote);

            // A rate for each person whose time the days hold: empty, with the
            // rate for everybody shown in it, where they have none of their own.
            var own = {};
            var notes = {};
            var people = [];
            var asked = 0;
            var group = h.el('fieldset', 'col-12 d-none');
            var list = h.el('div', '');
            var made = h.el('div', 'col-12 small fg-secondary');

            group.appendChild(h.el('legend', 'pg-field-label', h.t('tt_person_rates')));
            group.appendChild(list);
            group.appendChild(h.el('div', 'small fg-secondary', h.t('tt_person_rates_help')));
            made.setAttribute('role', 'status');

            // "200", "200,00" and "1.200" / "1200": one figure, told apart
            // only for the sentence; the server reads the typed text itself.
            function figure(text) {
                var parts = String(text).replace(/\s/g, '').match(/^(.*?)(?:[.,](\d{1,2}))?$/);
                return parts[1].replace(/[.,]/g, '') + '.' + (parts[2] || '').replace(/0+$/, '');
            }

            function typedRate(person) {
                return (own[person.id] ? own[person.id].value.trim() : '') || rate.value.trim();
            }

            function sayLines() {
                var differ = people.some(function (person) { return figure(typedRate(person)) !== figure(typedRate(people[0])); });

                people.forEach(function (person) { own[person.id].placeholder = rate.value.trim(); });
                made.textContent = people.length ? h.t(differ ? 'tt_lines_person' : 'tt_lines_task') : '';
            }

            function drawPeople(rows) {
                people = rows;
                h.clear(list);

                rows.forEach(function (person) {
                    var line = h.el('div', 'ws-task-time-row mb-2');
                    var name = h.el('label', 'ws-grow', person.name);
                    var box = own[person.id] || input('text', '');

                    if (!own[person.id]) {
                        box.id = h.nextId('ws-task-time-inv-');
                        box.inputMode = 'decimal';
                        box.classList.add('ws-task-time-rate');
                        box.addEventListener('input', sayLines);
                        own[person.id] = box;
                        notes[person.id] = noteFor(box);
                    }

                    fill(box, notes[person.id], person);

                    name.htmlFor = box.id;
                    line.appendChild(name);
                    line.appendChild(h.el('span', 'ws-task-time-amount', person.label));
                    line.appendChild(box);
                    list.appendChild(line);
                    list.appendChild(notes[person.id]);
                });

                // One person has the one rate.
                group.classList.toggle('d-none', rows.length < 2);
                sayLines();
            }

            function askPeople() {
                var turn = ++asked;

                h.api('ws_task_time_channel', { channel_id: channel.id, people: 1, from: from.value, to: to.value }).then(function (answer) {
                    if (turn === asked) {
                        fill(rate, rateNote, answer.everyone);
                        drawPeople(answer.people || []);
                    }
                }).catch(h.fail);
            }

            // The rates of the people shown, and of them alone; one person
            // takes the one rate, and is named as shown.
            function ownRates() {
                var rates = {};

                people.forEach(function (person) { rates[person.id] = (people.length > 1) ? own[person.id].value : ''; });

                return rates;
            }

            rate.addEventListener('input', sayLines);
            from.addEventListener('change', askPeople);
            to.addEventListener('change', askPeople);
            form.appendChild(group);
            form.appendChild(made);
            askPeople();
            refill = askPeople;

            var actions = h.el('div', 'col-12 d-flex gap-3');
            var save = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('tt_invoice'), 'bi-receipt');

            save.addEventListener('click', function () {
                save.disabled = true;

                h.api('ws_task_time_invoice', { channel_id: channel.id, from: from.value, to: to.value, rate: rate.value, rates: ownRates(), tax_rate: tax.value }).then(function (result) {
                    h.toast((result.entries === 1) ? h.t('tt_invoiced_one', result.invoice_id) : h.t('tt_invoiced', result.invoice_id, result.entries), 'success', { href: result.url, label: h.t('tt_open_draft') });
                    draw(result.card);
                }).catch(function (error) {
                    save.disabled = false;
                    h.fail(error);

                    var person = /^rates\[(\d+)\]$/.exec(error.field || '');
                    var field = person ? own[person[1]] : { rate: rate, tax_rate: tax, from: from, to: to }[error.field];

                    if (field) {
                        field.focus();
                    }
                });
            });
            actions.appendChild(save);
            form.appendChild(actions);

            return form;
        }

        h.api('ws_task_time_channel', { channel_id: channel.id }).then(function (data) {
            if (data.card) {
                draw(data.card);
            } else {
                card.remove();
            }
        }).catch(h.fail);

        return card;
    }

    // ── A person's card in a channel ───────────────────────────────────

    // The person's own hourly rate (time_rates.php): sent to whoever may
    // write rates, who change it here, and to the person themselves.
    function cardRate(person, card, h) {
        var rate = card.hourly_rate;
        var place = h.el('span', 'ws-agent-card-value');

        place.setAttribute('data-pg-secret', '');
        place.appendChild(document.createTextNode(rate.text || h.t('pc_rate_none')));

        if (!rate.can_edit) {
            return place;
        }

        var change = h.button('pg-icon-button pg-icon-button-sm ms-1', '', 'bi-pencil', h.t('pc_rate_change'));

        change.addEventListener('click', function (event) {
            // The button leaves the card with this press: the card's own
            // "pressed outside" would close it.
            event.stopPropagation();
            h.clear(place);

            var box = h.el('input', 'pg-input pg-input-sm ws-person-card-rate');
            var save = h.button('pg-icon-button pg-icon-button-sm ms-1', '', 'bi-check-lg', h.t('save'));

            box.type = 'text';
            box.inputMode = 'decimal';
            box.autocomplete = 'off';
            box.value = rate.value;
            box.setAttribute('aria-label', h.t('pc_rate_box', rate.currency));

            var send = function () {
                var rates = {};
                var was = {};

                rates[person.id] = box.value;
                was[person.id] = rate.value;
                save.disabled = true;
                h.api('ws_time_rates_save', { person_id: person.id, rates: rates, was: was }).then(function (answer) {
                    card.hourly_rate = answer.rate;
                    place.replaceWith(cardRate(person, card, h));
                    h.toast(h.t('tt_rates_saved'), 'success');
                }).catch(function (error) {
                    save.disabled = false;
                    h.fail(error);
                    box.focus();
                });
            };

            box.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    send();
                }
            });
            save.addEventListener('click', function (event) {
                event.stopPropagation();
                send();
            });
            place.appendChild(box);
            place.appendChild(save);
            box.focus();
        });
        place.appendChild(change);

        return place;
    }

    // ── My time ────────────────────────────────────────────────────────

    function myTime(container, h) {
        h.api('ws_task_time_mine', { weeks: 8 }).then(function (data) {
            var mine = data.mine;
            var box = h.clear(container);

            if (mine.running) {
                var running = h.el('div', 'ws-list-row');
                var counter = h.el('span', 'ws-task-time-clock ms-3');

                running.appendChild(h.icon('bi-record-circle', 'fg-danger'));
                running.appendChild(h.el('span', 'ws-grow', h.t('tt_running_on', mine.running.number)));
                running.appendChild(counter);
                ticker(counter, mine.running.started_at, mine.now);
                var openRunning = function () { h.openTask(mine.running.task_id); };

                running.addEventListener('click', openRunning);
                h.pressKeys(running, openRunning);
                box.appendChild(running);
            }

            // Forgotten timers whose time waits for a correction.
            (mine.kept || []).forEach(function (item) {
                var row = h.el('div', 'ws-list-row');
                var openKept = function () { h.openTask(item.task_id); };

                row.appendChild(h.icon('bi-exclamation-triangle', 'fg-warning'));
                row.appendChild(h.el('span', 'ws-grow', item.line));
                row.addEventListener('click', openKept);
                h.pressKeys(row, openKept);
                box.appendChild(row);
            });

            if (!mine.weeks.length) {
                var empty = h.el('div', 'ws-empty');
                empty.appendChild(h.icon('bi-stopwatch'));
                empty.appendChild(document.createTextNode(h.t('tt_my_time_empty')));
                box.appendChild(empty);
                return;
            }

            mine.weeks.forEach(function (week) {
                var head = h.el('div', 'ws-task-time-week');
                head.appendChild(h.el('span', 'ws-grow fw-semibold', week.label));
                head.appendChild(h.el('span', 'fw-semibold', week.total_label));
                box.appendChild(head);

                week.tasks.forEach(function (item) {
                    var row = h.el('div', 'ws-list-row');
                    var title = h.el('div', 'ws-grow ws-row-title');

                    title.appendChild(h.el('span', 'fg-secondary me-1', item.number));
                    title.appendChild(document.createTextNode(item.title));
                    row.appendChild(title);
                    row.appendChild(h.el('span', 'ws-task-time-amount', item.label));

                    if (item.visible) {
                        var openItem = function () { h.openTask(item.id); };

                        row.addEventListener('click', openItem);
                        h.pressKeys(row, openItem);
                    }

                    box.appendChild(row);
                });
            });
        }).catch(h.fail);
    }

    // ── The board ──────────────────────────────────────────────────────

    function boardTag(time, h) {
        var tag = h.el('small', 'ws-task-time-board' + (time.spent > time.planned ? ' fg-danger' : ''), h.t('tt_board', time.planned_label, time.spent_label));
        return tag;
    }

    window.PGWsTaskTime = {
        cardRate: cardRate,
        drawer: drawer,
        rowTags: rowTags,
        channelCard: channelCard,
        myTime: myTime,
        boardTag: boardTag
    };
})();
