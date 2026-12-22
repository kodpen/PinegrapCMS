/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the list of My Tasks: the open tasks gathered by date under
 * labels that fold, a task one line.
 *
 * assets/js/workspace.js asks this file for the list and lends it its own
 * helpers (api, t, el, icon, button, ...) and the parts of a task row it
 * keeps (the row's menu, the progress bar):
 *   PGWsMyTasks.list(container, tasks, grouped, helpers, parts, onChange, fresh)
 * and for the line that adds a task above the groups of the Mine view:
 *   PGWsMyTasks.addLine(helpers, { onAdded(taskId), openDrawer(title, onSaved) })
 *     -> { node, shown(on) }
 * A fresh task id opens the group that holds it for that drawing, without
 * keeping it open.
 *
 * The server sends each task's group (due_group: overdue, today, week,
 * later, none) worked out on the reader's day (ws_task_due_group(),
 * includes/workspace/tasks.php); the list keeps the server's order inside
 * a group. The groups folded stay folded in this browser (localStorage
 * 'ws-tasks-folded'). A channel's Tasks tab and a record's window keep the
 * rows of taskRows() in workspace.js.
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

    // The Mark done circle at the start of a row. A task the reader may not
    // change, or a closed one, shows its state in its place instead.
    function doneMark(task, h, onChange) {
        if (task.can_edit && task.open) {
            var node = h.button('pg-icon-button pg-icon-button-sm ws-mt-done', '', 'bi-circle', h.t('mark_done'));

            node.appendChild(h.icon('bi-check-circle', 'ws-mt-done-tick'));
            node.addEventListener('click', function (event) {
                var focused = (document.activeElement === node);

                event.stopPropagation();
                node.disabled = true;

                function again() {
                    if (focused) {
                        refocus = { at: rowPlace(node), until: Date.now() + 10000, noticed: !!node.closest('.ws-mt-noticed') };
                    }

                    onChange();
                }

                h.api('ws_task_status', { task_id: task.id, status: 'done' }).then(function () {
                    h.toast(h.t('task_saved'), 'success');
                    again();
                }).catch(function (error) {
                    node.disabled = false;
                    h.fail(error);

                    // The server's refusal (its errors carry a field): the
                    // task is not what the row says any more.
                    if (error && ('field' in error)) {
                        again();
                    }
                });
            });

            return node;
        }

        var mark = h.el('span', 'ws-mt-done is-still');

        mark.appendChild(h.icon(task.open ? 'bi-circle' : ((task.status === 'done') ? 'bi-check-circle-fill' : 'bi-dash-circle')));
        mark.title = task.status_label || '';

        return mark;
    }

    // The rows a keyboard reaches: those of an open group.
    function shownRows(box) {
        return Array.prototype.filter.call(box.querySelectorAll('.ws-mt-row'), function (item) {
            var rows = item.closest('.ws-mt-rows');

            return !rows || !rows.hidden;
        });
    }

    function rowPlace(node) {
        var box = node.closest('.ws-mt-list');

        return box ? shownRows(box).indexOf(node.closest('.ws-mt-row')) : -1;
    }

    // After a Mark done: the focus, lost with the old rows, goes to the row
    // that took the done one's place (the last one when it was the last).
    // Only while nothing else has taken the focus meanwhile. inNoticed says
    // the rows are those of "With a notification", which keep their own.
    function restoreFocus(box, inNoticed) {
        var wanted = refocus;
        var active = document.activeElement;

        if (!wanted || (wanted.noticed !== inNoticed)) {
            return;
        }

        refocus = null;

        if ((wanted.at < 0) || (Date.now() > wanted.until) || (active && (active !== document.body) && document.body.contains(active))) {
            return;
        }

        var rows = shownRows(box);

        if (rows.length) {
            rows[Math.min(wanted.at, rows.length - 1)].focus();
        }
    }

    // One task: the circle, the number, the title, when it is due, the
    // priority (High and Urgent alone) and the people's initials; under it
    // only what the line cannot say, the agent channel, the application
    // that made it and the checklist's progress.
    function row(task, h, parts, onChange) {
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

        // The channel's own column, named apart from its status, as a quiet
        // chip (channel_stages.php).
        if (task.stage_chip) {
            var stage = h.el('span', 'ws-stage-chip');

            stage.appendChild(h.el('span', 'ws-cb-dot ws-cb-tone-' + (task.stage_tone || 'gray')));
            stage.appendChild(h.el('span', 'ws-stage-chip-name', task.stage_chip));
            stage.title = task.stage_chip;
            meta.appendChild(stage);
        }

        if (task.due_date) {
            meta.appendChild(h.el('span', 'ws-mt-due' + (late ? ' is-late' : ''), task.due_label));
        }

        // The files it tags: a paper clip and the count, no picture.
        if (task.files_count) {
            var clip = h.el('span', 'ws-mt-files');

            clip.appendChild(h.icon('bi-paperclip'));
            clip.appendChild(document.createTextNode(String(task.files_count)));
            clip.title = h.t('files_count', task.files_count);
            meta.appendChild(clip);
        }

        if ((task.priority === 'urgent') || (task.priority === 'high')) {
            meta.appendChild(h.el('span', 'pg-pill ' + ((task.priority === 'urgent') ? 'pg-tone-rose' : 'pg-tone-amber'), (h.boot().priorities || {})[task.priority] || task.priority));
        }

        // Letters only: a photo is not drawn on this line.
        if ((task.assignees || []).length) {
            meta.appendChild(h.avatarStack('ws-mt-people', task.assignees.map(function (person) {
                return { name: person.name, initials: person.initials, tone: person.tone, avatar_kind: person.avatar_kind };
            }), 3));
        }

        head.appendChild(meta);
        main.appendChild(head);

        var sub = h.el('div', 'ws-mt-sub');

        if (task.agent_channel_name) {
            var channel = h.el('span', 'ws-mt-sub-part');

            channel.appendChild(h.icon('bi-robot'));
            channel.appendChild(document.createTextNode('#' + task.agent_channel_name));
            sub.appendChild(channel);
        }

        // A sub-task: the parent's number (subtasks.php).
        if (task.parent) {
            sub.appendChild(h.el('span', 'ws-mt-sub-part', h.t('tr_part_of', task.parent.number)));
        }

        if (task.made_by_label) {
            var madeBy = h.el('span', 'ws-mt-sub-part');

            madeBy.appendChild(h.icon('bi-robot'));
            madeBy.appendChild(document.createTextNode(task.made_by_label));
            sub.appendChild(madeBy);
        }

        if (task.progress) {
            var share = h.el('span', 'ws-mt-sub-part ws-row-progress');

            share.appendChild(parts.progressBar(task.progress, true));
            share.appendChild(h.el('span', '', h.t('percent', task.progress.percent)));
            share.title = h.t('progress_text', task.progress.done, task.progress.total, task.progress.percent);
            sub.appendChild(share);
        }

        if (sub.firstChild) {
            main.appendChild(sub);
        }

        node.appendChild(main);

        function openTask() {
            h.openTask(task.id, onChange);

            // Opened, its lines are read (ws_task_get): its dots go now.
            if (notice) {
                read(task.id);
            }
        }

        node.addEventListener('click', openTask);
        h.pressKeys(node, openTask);
        parts.menu(node, task, onChange);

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
    // count; the rows.
    function group(key, label, tasks, h, parts, onChange, shut) {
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
        toggle.appendChild(h.el('span', 'pg-group-label-count', String(tasks.length)));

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
            rows.appendChild(row(task, h, parts, onChange));
        });

        heading.appendChild(toggle);
        box.appendChild(heading);
        box.appendChild(rows);

        return box;
    }

    // The list: grouped by date (the open tasks without a search), else
    // one list in the server's order. fresh is the id of a task just made
    // or saved: its group is drawn open even when it was left folded.
    function list(container, tasks, grouped, h, parts, onChange, fresh) {
        var box = h.el('div', 'ws-mt-list');
        var freshId = parseInt(fresh, 10) || 0;

        h.clear(container);

        if (!grouped) {
            tasks.forEach(function (task) {
                box.appendChild(row(task, h, parts, onChange));
            });
            container.appendChild(box);
            restoreFocus(box, false);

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
                box.appendChild(group(item[0], h.t(item[1]), inGroup, h, parts, onChange, !!folded[item[0]] && !holdsFresh));
            }
        });

        container.appendChild(box);
        restoreFocus(box, false);
    }

    // The group "With a notification" over the list, in List and in Board:
    // every task the My Tasks cell counts (ws_tasks' noticed), whatever its
    // state, the view or the filters; it folds as the date groups do and
    // opens at first. With none, the pane is hidden: no heading, no text.
    function noticed(pane, tasks, h, parts, onChange) {
        h.clear(pane);
        // The round look of the list's card, with its touch sizes on a phone.
        pane.classList.add('pg-round');
        pane.hidden = !(tasks && tasks.length);

        if (pane.hidden) {
            return;
        }

        var box = h.el('div', 'ws-mt-list');

        box.appendChild(group('noticed', h.t('mt_noticed'), tasks, h, parts, onChange, !!readFolded().noticed));
        pane.appendChild(box);
        restoreFocus(box, true);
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

    window.PGWsMyTasks = { list: list, noticed: noticed, read: read, addLine: addLine };
})();
