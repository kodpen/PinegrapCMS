/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the list of My Tasks: the open tasks gathered by date under
 * labels that fold, a task one line; and the parts every task row draws.
 *
 * assets/js/workspace.js asks this file for the list and lends it its own
 * helpers (rowHelpers(): api, t, el, icon, button, progressBar, taskMenu, ...):
 *   PGWsMyTasks.list(container, tasks, grouped, helpers, onChange, fresh, counts)
 * and for the line that adds a task above the groups of the Mine view:
 *   PGWsMyTasks.addLine(helpers, { onAdded(taskId), openDrawer(title, onSaved) })
 *     -> { node, shown(on) }
 * A fresh task id opens the group that holds it for that drawing, without
 * keeping it open. counts is given while more tasks follow the ones read:
 * group => every task in it, the number its label says.
 *
 * The parts of a task's row are built here once, and row() below, taskRows()
 * in workspace.js and a Board card (taskCard(), workspace_board_channel.js)
 * only place them. Each gives a node, or null for a task that has none:
 *   PGWsMyTasks.parts.stage | priority | progress | madeBy | agentChannel
 *       (task, helpers)
 *   PGWsMyTasks.parts.files | notes (task, helpers, className)
 *   PGWsMyTasks.parts.fields(task, helpers, letters)
 *   PGWsMyTasks.parts.done(task, helpers, onChange, tick)
 *   PGWsMyTasks.parts.menu(node, task, helpers, onChange)
 *   PGWsMyTasks.parts.menuTask(item, blockers) -> what taskMenu() reads
 *   PGWsMyTasks.parts.mark(task, helpers, onChange) -> done, or the state of
 *     a task the reader may not change
 *   PGWsMyTasks.parts.keepRow(container, draw) -> draw() run, the row that
 *                              had the focus keeping it
 *   PGWsMyTasks.parts.refocus(container, kind) after rows were drawn again;
 *     kind 'today' for Today's card, else the rows of taskRows()
 *
 * The server sends each task's group (due_group: overdue, today, week,
 * later, none) worked out on the reader's day (ws_task_due_group(),
 * includes/workspace/tasks.php); the list keeps the server's order inside
 * a group. The groups folded stay folded in this browser (localStorage
 * 'ws-tasks-folded'). A channel's List, its Tasks tab and a record's window
 * keep the rows of taskRows() in workspace.js.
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

    var FOLD_KEY = 'ws-tasks-folded';

    // The place of the row whose Mark done circle held the focus: the list
    // drawn after the save puts the focus on the row now standing there, so
    // a keyboard does not fall back to the page's start.
    var refocus = null;

    // The groups in the order they stand, each with its label's text key.
    var GROUPS = [['overdue', 'mt_overdue'], ['today', 'today'], ['week', 'mt_week'], ['later', 'mt_later'], ['none', 'mt_no_date']];

    function readFolded() {
        try {
            var kept = JSON.parse(window.localStorage.getItem(FOLD_KEY) || '{}');

            return (kept && (typeof kept === 'object')) ? kept : {};
        } catch (error) {
            return {};
        }
    }

    function writeFolded(group, shut) {
        var kept = readFolded();

        if (shut) {
            kept[group] = 1;
        } else {
            delete kept[group];
        }

        try {
            window.localStorage.setItem(FOLD_KEY, JSON.stringify(kept));
        } catch (error) {
            // Not kept: the group opens again next time.
        }
    }

    // ── The parts of a task's row ──────────────────────────────────────

    function put(box, node) {
        if (node) {
            box.appendChild(node);
        }
    }

    // The channel's own column, named apart from its status, as a quiet chip
    // (channel_stages.php).
    function stageChip(task, h) {
        if (!task.stage_chip) {
            return null;
        }

        var chip = h.el('span', 'ws-stage-chip');

        chip.appendChild(h.el('span', 'ws-cb-dot ws-cb-tone-' + (task.stage_tone || 'gray')));
        chip.appendChild(h.el('span', 'ws-stage-chip-name', task.stage_chip));
        chip.title = task.stage_chip;

        return chip;
    }

    // High (amber) and Urgent (rose) alone, as a pill with the word.
    function priorityPill(task, h) {
        if ((task.priority !== 'urgent') && (task.priority !== 'high')) {
            return null;
        }

        return h.el('span', 'pg-pill ' + ((task.priority === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber'), (h.boot().priorities || {})[task.priority] || task.priority);
    }

    // An icon and a number, the words on hover; className is the place's own.
    function countMark(count, iconName, label, h, className) {
        if (!count) {
            return null;
        }

        var mark = h.el('span', 'ws-mt-count ' + className);

        mark.appendChild(h.icon(iconName));
        mark.appendChild(document.createTextNode(String(count)));
        mark.title = h.t(label, count);

        return mark;
    }

    // The files the task tags: a paper clip and the count, no picture.
    function filesMark(task, h, className) {
        return countMark(task.files_count, 'bi-paperclip', 'files_count', h, className);
    }

    function notesMark(task, h, className) {
        return countMark(task.notes_count, 'bi-chat-left-text', 'notes_count', h, className);
    }

    // The checklist's progress: the bar and the percent.
    function progressMark(task, h) {
        if (!task.progress) {
            return null;
        }

        var share = h.el('span', 'ws-row-progress');

        share.appendChild(h.progressBar(task.progress, true));
        share.appendChild(h.el('span', '', h.t('percent', task.progress.percent)));
        share.title = h.t('progress_text', task.progress.done, task.progress.total, task.progress.percent);

        return share;
    }

    // The badges of the fields its channel marks "On the card", drawn as on
    // a Board card (workspace_task_fields.js). letters: a person is drawn by
    // their letters, on a line that shows no photo.
    function fieldBadges(task, h, letters) {
        var parts = task.field_line || [];

        if (!parts.length || !window.PGWsTaskFields) {
            return null;
        }

        return window.PGWsTaskFields.cardLine(!letters ? parts : parts.map(function (part) {
            return part.person ? Object.assign({}, part, { person: Object.assign({}, part.person, { avatar: '' }) }) : part;
        }));
    }

    function robotMark(text, h) {
        if (!text) {
            return null;
        }

        var mark = h.el('span', 'ws-mt-sub-part');

        mark.appendChild(h.icon('bi-robot'));
        mark.appendChild(document.createTextNode(text));

        return mark;
    }

    // A task an application created says so.
    function madeBy(task, h) {
        return robotMark(task.made_by_label, h);
    }

    // A task of an agent channel names its channel, so one assigned to the
    // reader is told apart.
    function agentChannel(task, h) {
        return robotMark(task.agent_channel_name ? '#' + task.agent_channel_name : '', h);
    }

    // The Mark done button: the circle a My Tasks row starts with, or, with
    // tick, the ticked circle a taskRows() row ends with. None for a task the
    // reader may not change or a closed one.
    function doneButton(task, h, onChange, tick) {
        if (!task.can_edit || !task.open) {
            return null;
        }

        var node = h.button('pg-icon-button pg-icon-button-sm' + (tick ? '' : ' ws-mt-done'), '', tick ? 'bi-check2-circle' : 'bi-circle', h.t('mark_done'));

        if (!tick) {
            node.appendChild(h.icon('bi-check-circle', 'ws-mt-done-tick'));
        }

        node.setAttribute('aria-label', h.t('mark_done') + ': ' + task.title);

        node.addEventListener('click', function (event) {
            var focused = (document.activeElement === node);

            event.stopPropagation();
            node.disabled = true;

            function again() {
                if (focused) {
                    refocus = { at: rowPlace(node), until: Date.now() + 10000, list: listKind(node) };
                }

                onChange();
            }

            h.api('ws_task_status', { task_id: task.id, status: 'done' }).then(function () {
                h.toast(h.t('task_saved'), 'success');
                again();
            }).catch(function (error) {
                var active = document.activeElement;

                node.disabled = false;
                h.fail(error);

                // The server's refusal (its errors carry a field): the
                // task is not what the row says any more.
                if (error && ('field' in error)) {
                    again();
                } else if (focused && (!active || (active === document.body))) {
                    // A disabled button loses the focus: it takes it back.
                    node.focus();
                }
            });
        });

        return node;
    }

    // Up to three of the task's people, to write to.
    function peopleItems(task, h) {
        var people = task.assignees || [];

        return people.map(function (person) {
            return { icon: 'bi-chat-dots', label: h.t('direct_message_to', person.name), action: function () { h.directMessage(person.id); } };
        }).filter(function (item, index) {
            return (index < 3) && (people[index].id !== h.boot().me.id);
        });
    }

    // The row's tag, dragged into a writing box, and its menu: the task's
    // own with its people.
    function rowMenu(node, task, h, onChange) {
        h.refMark(node, 'task', task.id, task.title, 'bi-check2-square');
        h.onContext(node, function () {
            var people = peopleItems(task, h);

            return h.taskMenu(task, onChange, people.length ? ['-'].concat(people) : []);
        });
    }

    // What taskMenu() reads of a task drawn as a card or a bar. blockers are
    // the open tasks it waits for where the place has them; else they are
    // read once "Start work" is pressed. A Board card's own blocked_by is
    // bare ids, done tasks too, so it is never taken for them.
    function menuTask(item, blockers) {
        return {
            id: item.id,
            number: item.number,
            title: item.title,
            status: item.status,
            open: item.open,
            due_date: item.due_date || '',
            can_edit: item.can_edit,
            can_delete: item.can_delete,
            cover: item.cover || '',
            files_count: item.files_count,
            blocked_by: blockers || (window.PGWsTaskLinks ? window.PGWsTaskLinks.reader(item.id) : [])
        };
    }

    // ── The focus after a Mark done ────────────────────────────────────

    // Which list a row stands in: "With a notification", My Tasks' own,
    // Today's card, or the rows of taskRows().
    function listKind(node) {
        return node.closest('.ws-mt-noticed') ? 'noticed' : (node.closest('.ws-mt-list') ? 'list' : (node.closest('.ws-today-task') ? 'today' : 'rows'));
    }

    var ROWS = '.ws-mt-row, .ws-list-row, .ws-today-task';

    // The rows a keyboard reaches: those of an open group.
    function shownRows(box) {
        return Array.prototype.filter.call(box.querySelectorAll(ROWS), function (item) {
            var rows = item.closest('.ws-mt-rows');

            return !rows || !rows.hidden;
        });
    }

    // Rows drawn again by a reading nobody pressed for: the row that holds
    // the focus holds it again, wherever its task now stands.
    function keepRow(container, draw) {
        var active = document.activeElement;
        var held = (active && container.contains(active)) ? active.closest('[data-ws-task]') : null;

        draw();

        var again = held && container.querySelector('[data-ws-task="' + held.getAttribute('data-ws-task') + '"]');

        if (again) {
            again.focus({ preventScroll: true });
        }
    }

    function rowPlace(node) {
        var item = node.closest(ROWS);
        var box = item && (item.closest('.ws-mt-list') || item.parentNode);

        return box ? shownRows(box).indexOf(item) : -1;
    }

    // After a Mark done: the focus, lost with the old rows, goes to the row
    // that took the done one's place (the last one when it was the last).
    // Only while nothing else has taken the focus meanwhile. kind is
    // listKind() of the rows just drawn: each list keeps its own focus.
    function restoreFocus(box, kind) {
        var wanted = refocus;
        var active = document.activeElement;

        if (!wanted || (wanted.list !== kind)) {
            return;
        }

        refocus = null;

        if ((wanted.at < 0) || (Date.now() > wanted.until) || (active && (active !== document.body) && document.body.contains(active))) {
            return;
        }

        var rows = shownRows(box);

        if (rows.length) {
            var next = rows[Math.min(wanted.at, rows.length - 1)];

            // Today's row is no button itself: the one that opens the task is.
            (next.querySelector('.ws-today-task-open') || next).focus();
        }
    }

    // ── The list ───────────────────────────────────────────────────────

    // The start of a row: the Mark done circle. A task the reader may not
    // change, or a closed one, shows its state in its place instead.
    function doneMark(task, h, onChange) {
        var node = doneButton(task, h, onChange);

        if (node) {
            return node;
        }

        var mark = h.el('span', 'ws-mt-done is-still');

        mark.appendChild(h.icon(task.open ? 'bi-circle' : ((task.status === 'done') ? 'bi-check-circle-fill' : 'bi-dash-circle')));
        mark.title = task.status_label || '';

        return mark;
    }

    // One task: the circle, the number, the title, when it is due, the
    // priority (High and Urgent alone) and the people's initials; under it
    // only what the line cannot say, its fields, the agent channel, the application
    // that made it and the checklist's progress.
    function row(task, h, onChange) {
        // The task's unread notification lines (ws_notice_records()).
        var notice = parseInt(task.notice, 10) || 0;
        var node = h.el('div', 'pg-list-row ws-mt-row' + (task.open ? '' : ' is-read') + (notice ? ' is-noticed' : ''));
        var main = h.el('div', 'pg-list-row-main');
        var head = h.el('div', 'ws-mt-head');
        var name = h.el('span', 'pg-list-row-title ws-mt-name');
        var meta = h.el('span', 'ws-mt-meta');
        // An open task past its due date on the reader's day (ws_tasks).
        var late = !!task.overdue;

        node.setAttribute('data-ws-task', String(task.id));
        node.appendChild(doneMark(task, h, onChange));

        name.appendChild(h.el('span', 'ws-mt-number', task.number));
        name.appendChild(document.createTextNode(task.title));
        // The line cuts a long title: the whole one shows on hover.
        name.title = task.title;
        head.appendChild(name);

        // Its labels as tone dots after the title, three at most; the names
        // show on hover (workspace_task_labels.js).
        var labelDots = window.PGWsTaskLabels ? window.PGWsTaskLabels.dots(task.labels) : null;

        if (labelDots) {
            labelDots.classList.add('flex-shrink-0');
            head.appendChild(labelDots);
        }

        // A notification about it: the look's unread dot after the title,
        // named with the number of its lines; it goes when it is opened.
        if (notice) {
            head.appendChild(noticeDot(h, h.t('mt_notices', notice), 'ws-mt-dot'));
        }

        put(meta, stageChip(task, h));

        if (task.due_date) {
            meta.appendChild(h.el('span', 'ws-mt-due' + (late ? ' is-late' : ''), task.due_label));
        }

        put(meta, filesMark(task, h, 'ws-mt-files'));
        put(meta, priorityPill(task, h));

        // Letters only: a photo is not drawn on this line.
        if ((task.assignees || []).length) {
            meta.appendChild(h.avatarStack('ws-mt-people', task.assignees.map(function (person) {
                return { name: person.name, initials: person.initials, tone: person.tone, avatar_kind: person.avatar_kind };
            }), 3));
        }

        head.appendChild(meta);
        main.appendChild(head);

        // Under the line, which has no room beside the title for them.
        put(main, fieldBadges(task, h, true));

        var sub = h.el('div', 'ws-mt-sub');

        put(sub, agentChannel(task, h));

        // A sub-task: the parent's number (subtasks.php).
        if (task.parent) {
            sub.appendChild(h.el('span', 'ws-mt-sub-part', h.t('tr_part_of', task.parent.number)));
        }

        put(sub, madeBy(task, h));

        var share = progressMark(task, h);

        if (share) {
            share.classList.add('ws-mt-sub-part');
            sub.appendChild(share);
        }

        if (sub.firstChild) {
            main.appendChild(sub);
        }

        node.appendChild(main);

        // Opened, its lines are read (ws_task_get): the drawer calls read().
        function openTask() {
            h.openTask(task.id, onChange);
        }

        node.addEventListener('click', openTask);
        h.pressKeys(node, openTask);
        rowMenu(node, task, h, onChange);

        return node;
    }

    // The unread dot (.pg-unread-dot), a named image.
    function noticeDot(h, label, className) {
        var dot = h.el('span', 'pg-unread-dot ' + className);

        dot.title = label;
        dot.setAttribute('role', 'img');
        dot.setAttribute('aria-label', label);

        return dot;
    }

    // A task was opened, so its notifications were read: its row leaves the
    // group "With a notification" (the group with its last row), and every
    // dot of it goes, on a list row and on a Board card.
    function read(taskId) {
        var id = String(parseInt(taskId, 10) || 0);

        Array.prototype.forEach.call(document.querySelectorAll('.ws-mt-row[data-ws-task="' + id + '"]'), function (node) {
            var box = node.closest('[data-ws-due-group="noticed"]');

            if (box) {
                var rows = box.querySelector('.ws-mt-rows');
                var count = box.querySelector('.pg-group-label-count');

                passFocus(node, id);
                node.parentNode.removeChild(node);

                if (count) {
                    count.textContent = String(rows ? rows.children.length : 0);
                }

                if (rows && !rows.children.length) {
                    var pane = box.closest('.ws-mt-noticed');

                    box.parentNode.removeChild(box);

                    if (pane) {
                        pane.hidden = true;
                    }
                }

                return;
            }

            node.classList.remove('is-noticed');
            Array.prototype.forEach.call(node.querySelectorAll('.ws-mt-dot'), function (dot) {
                dot.parentNode.removeChild(dot);
            });
        });

        Array.prototype.forEach.call(document.querySelectorAll('[data-ws-cb-card="task:' + id + '"] .pg-unread-dot'), function (dot) {
            dot.parentNode.removeChild(dot);
        });
    }

    // A group: its label, a button that folds the rows under it, with the
    // count (count: every task in it where only a part was read); the rows.
    function group(key, label, tasks, h, onChange, shut, count) {
        var box = h.el('section', 'ws-mt-group');
        var heading = h.el('h2', 'ws-mt-group-head');
        var toggle = h.el('button', 'pg-group-label ws-mt-group-toggle');
        var chevron = h.icon(shut ? 'bi-chevron-right' : 'bi-chevron-down', 'ws-mt-group-chevron');
        var rows = h.el('div', 'ws-mt-rows');

        rows.id = h.nextId('ws-mt-rows-');
        rows.hidden = shut;
        box.setAttribute('data-ws-due-group', key);

        toggle.type = 'button';
        toggle.setAttribute('aria-controls', rows.id);
        toggle.appendChild(chevron);
        toggle.appendChild(document.createTextNode(label));
        toggle.appendChild(h.el('span', 'pg-group-label-count', String(Math.max(tasks.length, count || 0))));

        function set(folded) {
            shut = folded;
            rows.hidden = folded;
            toggle.setAttribute('aria-expanded', folded ? 'false' : 'true');
            toggle.title = folded ? h.t('side_expand') : h.t('side_collapse');
            chevron.classList.toggle('bi-chevron-right', folded);
            chevron.classList.toggle('bi-chevron-down', !folded);
        }

        toggle.addEventListener('click', function () {
            set(!shut);
            writeFolded(key, shut);
        });
        set(shut);

        tasks.forEach(function (task) {
            rows.appendChild(row(task, h, onChange));
        });

        heading.appendChild(toggle);
        box.appendChild(heading);
        box.appendChild(rows);

        return box;
    }

    // The list: grouped by date (the open tasks without a search), else
    // one list in the server's order. fresh is the id of a task just made
    // or saved: its group is drawn open even when it was left folded.
    function list(container, tasks, grouped, h, onChange, fresh, counts) {
        var box = h.el('div', 'ws-mt-list');
        var freshId = parseInt(fresh, 10) || 0;

        h.clear(container);

        if (!grouped) {
            tasks.forEach(function (task) {
                box.appendChild(row(task, h, onChange));
            });
            container.appendChild(box);
            restoreFocus(box, 'list');

            return;
        }

        var folded = readFolded();
        var known = {};

        GROUPS.forEach(function (item) {
            known[item[0]] = true;
        });

        GROUPS.forEach(function (item) {
            var inGroup = tasks.filter(function (task) {
                // A task the server sent without a group stands with those
                // without a date rather than out of the list.
                return (known[task.due_group] ? task.due_group : 'none') === item[0];
            });

            var holdsFresh = freshId && inGroup.some(function (task) {
                return (parseInt(task.id, 10) || 0) === freshId;
            });

            if (inGroup.length) {
                box.appendChild(group(item[0], h.t(item[1]), inGroup, h, onChange, !!folded[item[0]] && !holdsFresh, (counts || {})[item[0]]));
            }
        });

        container.appendChild(box);
        restoreFocus(box, 'list');
    }

    // The group "With a notification" over the list, in List and in Board:
    // every task the My Tasks cell counts (ws_tasks' noticed), whatever its
    // state, the view or the filters; it folds as the date groups do and
    // opens at first. With none, the pane is hidden: no heading, no text.
    function noticed(pane, tasks, h, onChange) {
        h.clear(pane);
        // The round look of the list's card, with its touch sizes on a phone.
        pane.classList.add('pg-round');
        pane.hidden = !(tasks && tasks.length);

        if (pane.hidden) {
            return;
        }

        var box = h.el('div', 'ws-mt-list');

        box.appendChild(group('noticed', h.t('mt_noticed'), tasks, h, onChange, !!readFolded().noticed));
        pane.appendChild(box);
        restoreFocus(box, 'noticed');
    }

    // A row of the group is about to go while it holds the focus: the next
    // row of the group takes it, else the one before, else the task's own
    // row or card under the group, so closing the task comes back there.
    function passFocus(node, id) {
        if (!node.contains(document.activeElement)) {
            return;
        }

        var next = node.nextElementSibling || node.previousElementSibling
            || Array.prototype.filter.call(document.querySelectorAll('.ws-mt-row[data-ws-task="' + id + '"], [data-ws-cb-card="task:' + id + '"]'), function (other) {
                return (other !== node) && (other.offsetParent !== null);
            })[0];

        if (next) {
            next.focus({ preventScroll: true });
        }
    }

    // The line above the groups that adds a task: a title and Enter make a
    // task given to the reader through the New task drawer's own action
    // (ws_task_save); Tab from a typed title opens that drawer with the
    // title in it. A refusal stands under the field in the server's words
    // until the title is changed.
    function addLine(h, opts) {
        var node = h.el('div', 'ws-mt-add');
        var field = h.el('label', 'pg-input ws-mt-add-field');
        var input = h.el('input');
        var hint = h.el('div', 'pg-field-help ws-mt-add-hint', h.t('mt_add_hint'));
        // Polite live region: a refusal is read out while the field keeps
        // the focus.
        var note = h.el('div', 'ws-mt-add-note');
        var busy = false;
        var lostTitle = false;

        hint.id = h.nextId('ws-mt-add-hint-');
        note.id = h.nextId('ws-mt-add-note-');
        note.setAttribute('aria-live', 'polite');

        input.type = 'text';
        input.maxLength = 255;
        input.autocomplete = 'off';
        input.placeholder = h.t('mt_add');
        input.setAttribute('aria-label', h.t('mt_add_label'));
        input.setAttribute('aria-describedby', hint.id + ' ' + note.id);

        field.appendChild(h.icon('bi-plus-lg', 'ws-mt-add-icon'));
        field.appendChild(input);
        node.appendChild(field);
        node.appendChild(hint);
        node.appendChild(note);

        // lost: the line names a title that is not in the field any more, so
        // it stays while the next one is typed.
        function refuse(message, lost) {
            h.clear(note);
            lostTitle = !!lost;

            if (message) {
                note.appendChild(h.el('div', 'pg-field-help pg-field-error', message));

                if (!lost) {
                    input.setAttribute('aria-invalid', 'true');
                }

                node.classList.add('is-refused');
            } else {
                input.removeAttribute('aria-invalid');
                node.classList.remove('is-refused');
            }
        }

        // A title saved from the drawer is cleared only if nothing new was
        // typed meanwhile.
        function done(title) {
            if (input.value.trim() === title) {
                input.value = '';
            }

            refuse('');
        }

        // A title not saved comes back to the field, unless the next one is
        // already there. True when it stands in the field.
        function giveBack(title) {
            if (!input.value.trim()) {
                input.value = title;
            }

            return input.value.trim() === title;
        }

        // The field is free for the next title while this one is saved. A
        // second Enter meanwhile holds that next title still (readOnly) and
        // saves it once this one is.
        function save(title) {
            busy = true;
            node.setAttribute('aria-busy', 'true');
            input.value = '';
            refuse('');

            h.api('ws_task_save', { title: title, assignees: [h.boot().me.id] }).then(function (result) {
                var next = free();

                // A clash with the reader's own leave or load: the drawer
                // shows it and asks, as it does for New task.
                if (result.needs_confirm) {
                    giveBack(title);
                    opts.openDrawer(title, function () { done(title); });
                    return;
                }

                h.toast(h.t('task_created'), 'success');
                opts.onAdded(result.task_id);

                if (next) {
                    save(next);
                }
            }).catch(function (error) {
                var message = (error && error.message) ? error.message : h.t('error_generic');

                free();

                if (giveBack(title)) {
                    refuse(message);
                } else {
                    refuse(h.t('mt_add_lost', title, message), true);
                }
            });
        }

        // The save was answered: the field takes words again. Gives the
        // title an Enter left waiting meanwhile, '' for none.
        function free() {
            var next = input.readOnly ? input.value.trim() : '';

            busy = false;
            input.readOnly = false;
            node.removeAttribute('aria-busy');

            return next;
        }

        input.addEventListener('input', function () {
            if (!lostTitle && node.classList.contains('is-refused')) {
                refuse('');
            }
        });

        input.addEventListener('keydown', function (event) {
            if (event.isComposing) {
                return;
            }

            var title = input.value.trim();

            if (event.key === 'Enter') {
                event.preventDefault();

                if (title && busy) {
                    input.readOnly = true;
                } else if (title) {
                    save(title);
                }

                return;
            }

            // Not while an Enter is saving a title: the drawer would open
            // over its answer.
            if ((event.key === 'Tab') && title && !busy && !event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey) {
                event.preventDefault();
                opts.openDrawer(title, function () { done(title); });
            }
        });

        return {
            node: node,
            shown: function (on) {
                node.hidden = !on;
            }
        };
    }

    window.PGWsMyTasks = {
        list: list,
        noticed: noticed,
        read: read,
        addLine: addLine,
        parts: {
            stage: stageChip,
            priority: priorityPill,
            files: filesMark,
            notes: notesMark,
            progress: progressMark,
            fields: fieldBadges,
            madeBy: madeBy,
            agentChannel: agentChannel,
            done: doneButton,
            mark: doneMark,
            menu: rowMenu,
            menuTask: menuTask,
            keepRow: keepRow,
            refocus: function (container, kind) { restoreFocus(container, kind || 'rows'); }
        }
    };
})();
