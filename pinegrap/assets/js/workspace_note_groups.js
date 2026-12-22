/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - note groups on the My Notes screen: the person's groups drawn
 * as folders in the My notes list (colour dot, name, count, chevron; a lock
 * when locked), each holding its notes - pinned ones first, then the group's
 * order - and the notes in no group under them as before. A folder opens and
 * closes with a click; which ones are closed is kept in the browser. New
 * group, the group's menu (change its name and colour, delete it) and Move
 * to group in a note's menu.
 *
 * Drag and drop: a note into a folder, out of one onto the loose notes,
 * along a folder's order or into another folder; a folder along the list.
 * A move into or out of a shared group, or a shared note into a locked one,
 * asks first; somebody else's note into a shared group is refused. The
 * keyboard and touch ways are the menus: Move to group, Move up and Move
 * down (a long press opens a row's menu).
 *
 * assets/js/workspace.js asks for the list and the menu items through
 * window.PGWsNoteGroups and hands over its helpers and its own note row
 * (startNotes()). The groups are the person's own; the server reads and
 * writes only theirs (includes/workspace/note_groups.php). Every text comes
 * from the #ws-config block.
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

    // Where the browser keeps the ids of the closed folders.
    var CLOSED_KEY = 'pg_ws_note_groups_closed';

    function closedRead() {
        try {
            var value = JSON.parse(window.localStorage.getItem(CLOSED_KEY) || '[]');

            return Array.isArray(value) ? value.map(Number) : [];
        } catch (error) {
            return [];
        }
    }

    function closedWrite(ids) {
        try {
            window.localStorage.setItem(CLOSED_KEY, JSON.stringify(ids));
        } catch (error) {
            // A private window or blocked storage: folders open each time.
        }
    }

    function isClosed(groupId) {
        return closedRead().indexOf(Number(groupId)) !== -1;
    }

    function setClosed(groupId, closed) {
        var ids = closedRead().filter(function (id) { return id !== Number(groupId); });

        if (closed) {
            ids.push(Number(groupId));
        }

        closedWrite(ids);
    }

    // The notes of a group, as a folder lists them: pinned first, then the
    // group's own order.
    function groupNotes(notes, groupId) {
        return notes.filter(function (note) {
            return Number(note.group_id || 0) === Number(groupId);
        }).sort(function (a, b) {
            if (!!a.pinned !== !!b.pinned) {
                return a.pinned ? -1 : 1;
            }

            return (Number(a.group_sort || 0) - Number(b.group_sort || 0)) || (Number(a.id) - Number(b.id));
        });
    }

    // What is being dragged in the list: { kind: 'note', note } or
    // { kind: 'group', group }; null otherwise, so a file dragged in from
    // the desktop (the import) is left alone.
    var drag = null;

    function clearMarks() {
        Array.prototype.forEach.call(document.querySelectorAll('.ws-nb-drop-into, .ws-nb-drop-before, .ws-nb-drop-after, .ws-nb-dragging'), function (node) {
            node.classList.remove('ws-nb-drop-into', 'ws-nb-drop-before', 'ws-nb-drop-after', 'ws-nb-dragging');
        });
    }

    function startDrag(node, value, event) {
        drag = value;
        node.classList.add('ws-nb-dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', 'ws-note-' + value.kind);
        event.stopPropagation();
    }

    function draggable(node, value) {
        node.draggable = true;
        node.addEventListener('dragstart', function (event) { startDrag(node, value(), event); });
        node.addEventListener('dragend', function () {
            drag = null;
            clearMarks();
        });
    }

    // A drop target: accepts(drag) says whether this drag may land here;
    // halves splits the node in a top and bottom half (before / after),
    // else the whole node takes it (into); dropped(drag, after) acts.
    function dropTarget(node, accepts, halves, dropped) {
        function side(event) {
            var rect = node.getBoundingClientRect();

            return (event.clientY - rect.top) > (rect.height / 2);
        }

        node.addEventListener('dragover', function (event) {
            if (!drag || !accepts(drag)) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();
            event.dataTransfer.dropEffect = 'move';
            clearMarks();

            if (halves(drag)) {
                node.classList.add(side(event) ? 'ws-nb-drop-after' : 'ws-nb-drop-before');
            } else {
                node.classList.add('ws-nb-drop-into');
            }
        });

        node.addEventListener('dragleave', function (event) {
            if (!node.contains(event.relatedTarget)) {
                node.classList.remove('ws-nb-drop-into', 'ws-nb-drop-before', 'ws-nb-drop-after');
            }
        });

        node.addEventListener('drop', function (event) {
            if (!drag || !accepts(drag)) {
                return;
            }

            var held = drag;
            var after = halves(held) ? side(event) : false;

            event.preventDefault();
            event.stopPropagation();
            drag = null;
            clearMarks();
            dropped(held, after);
        });
    }

    // A move made from a menu draws the list again, so the row the menu
    // came from is gone and the focus falls back to the page: it goes to
    // the moved note's row or group's folder once the list is drawn.
    function refocus(selector) {
        var held = document.activeElement;

        if (held && held !== document.body && held.isConnected) {
            return;
        }

        var node = document.querySelector(selector);

        if (node) {
            node.focus({ preventScroll: false });
        }
    }

    function reloadThenFocus(ctx, selector) {
        return Promise.resolve(ctx.reload()).then(function () {
            refocus(selector);
        });
    }

    function noteSelector(noteId) {
        return '.ws-nb-section-groups [data-note-id="' + Number(noteId) + '"]';
    }

    function groupSelector(groupId) {
        return '.ws-nb-group-toggle[data-group-id="' + Number(groupId) + '"]';
    }

    function groupById(ctx, groupId) {
        return (ctx.groups || []).filter(function (group) { return Number(group.id) === Number(groupId); })[0] || null;
    }

    // The notes of a group in its own order (group_sort), pinned or not, as
    // the server counts a place, leaving out the note being moved.
    function sortedIds(ctx, groupId, movingId) {
        return ctx.notes.filter(function (note) {
            return (Number(note.group_id || 0) === Number(groupId)) && (Number(note.id) !== Number(movingId));
        }).sort(function (a, b) {
            return (Number(a.group_sort || 0) - Number(b.group_sort || 0)) || (Number(a.id) - Number(b.id));
        }).map(function (note) { return Number(note.id); });
    }

    // The place to send for a note that is to stand at index `at` of the
    // folder as drawn (groupNotes(), the moving note left out). Pinned notes
    // stand first whatever their place, so the folder shows the note before
    // the first note at or after `at` that is pinned as it is; -1 (the last)
    // when there is none.
    function placeShown(ctx, groupId, moving, shown, at) {
        var pinned = !!(moving && moving.pinned);

        for (var index = Math.max(0, at); index < shown.length; index++) {
            if (!!shown[index].pinned === pinned) {
                return sortedIds(ctx, groupId, moving ? moving.id : 0).indexOf(Number(shown[index].id));
            }
        }

        return -1;
    }

    function noteById(ctx, noteId) {
        return ctx.notes.filter(function (note) { return Number(note.id) === Number(noteId); })[0] || null;
    }

    // A note's place in a group's own order when it goes before or after
    // another note of the group as the folder shows it (pinned first); -1
    // the last. During a search the list holds only the notes found, while
    // the server counts the place among all the group's notes: the note goes
    // last.
    function positionBy(ctx, groupId, movingId, targetId, after) {
        if (ctx.search) {
            return -1;
        }

        var shown = groupNotes(ctx.notes, groupId).filter(function (note) { return Number(note.id) !== Number(movingId); });
        var at = -1;

        shown.forEach(function (note, index) {
            if (Number(note.id) === Number(targetId)) {
                at = index;
            }
        });

        return (at === -1) ? -1 : placeShown(ctx, groupId, noteById(ctx, movingId), shown, at + (after ? 1 : 0));
    }

    // Puts a note into a group (0 none) at a position, asking first what a
    // shared or locked group means for it.
    function placeNote(ctx, note, groupId, position) {
        var kit = ctx.kit;
        var from = Number(note.group_id || 0);
        var to = groupById(ctx, groupId);
        var left = groupById(ctx, from);
        var said = [];

        if ((from === Number(groupId)) && (position === -1)) {
            return;
        }

        if (from !== Number(groupId)) {
            if (to && to.shared && note.access !== 'owner') {
                kit.toast(kit.t('notes_group_own_only'), 'danger');

                return;
            }

            // A locked note is shared with nobody: it goes in, unseen by the
            // group until it is unlocked.
            if (to && to.shared) {
                said.push(kit.t(note.locked ? 'notes_group_into_shared_shut' : 'notes_group_into_shared', to.name));
            }

            if (left && left.shared) {
                said.push(kit.t('notes_group_out_shared', left.name));
            }

            if (to && to.locked && ((note['with'] || []).length || (note['in'] || []).length)) {
                said.push(kit.t('notes_group_into_locked', to.name));
            }
        }

        var asked = said.length
            ? kit.ask(kit.t('notes_group_move'), kit.t('notes_group_move'), false, kit.el('div', '', said.join(' ')))
            : Promise.resolve(true);

        asked.then(function (yes) {
            if (!yes) {
                return;
            }

            kit.api('ws_note_place', { note_id: note.id, group_id: Number(groupId), position: position }).then(function () {
                if (Number(groupId)) {
                    setClosed(Number(groupId), false);
                }

                return reloadThenFocus(ctx, noteSelector(note.id));
            }).catch(kit.fail);
        });
    }

    // Sends the groups' order with one group moved to sit before or after
    // another (or one place up or down).
    function orderGroups(ctx, movingId, targetId, after) {
        var ids = (ctx.groups || []).map(function (group) { return Number(group.id); }).filter(function (id) { return id !== Number(movingId); });
        var index = ids.indexOf(Number(targetId));

        if (index === -1) {
            return;
        }

        ids.splice(index + (after ? 1 : 0), 0, Number(movingId));

        ctx.kit.api('ws_note_group_order', { group_ids: ids }).then(function (data) {
            ctx.setGroups(data.groups || []);
            refocus(groupSelector(movingId));
        }).catch(ctx.kit.fail);
    }

    // A note's row in My notes: dragged anywhere in the list, and taking a
    // note dropped on it into its own group (0: the loose notes), before or
    // after it in a folder.
    function noteRow(ctx, note, groupId) {
        var item = ctx.drawItem(note);

        item.dataset.noteId = String(note.id);
        draggable(item, function () { return { kind: 'note', note: note }; });
        dropTarget(item, function (held) {
            return (held.kind === 'note') && (Number(held.note.id) !== Number(note.id));
        }, function () {
            return Number(groupId) > 0;
        }, function (held, after) {
            placeNote(ctx, held.note, groupId, Number(groupId) > 0 ? positionBy(ctx, groupId, held.note.id, note.id, after) : -1);
        });

        return item;
    }

    // The name and colour fields of the New group and Change the group
    // dialogs; value() answers { name, color }.
    function groupFields(ctx, group) {
        var kit = ctx.kit;
        var box = kit.el('div', 'ws-nb-group-form');
        var label = kit.el('label', 'pg-field-label', kit.t('notes_group_name'));
        var input = kit.el('input', 'pg-input pg-input-sm mb-4');
        var picker = ctx.colorPicker ? ctx.colorPicker(group ? group.color : 0) : null;

        input.type = 'text';
        input.maxLength = 100;
        input.value = group ? group.name : '';
        input.id = 'ws-nb-group-name';
        label.htmlFor = input.id;

        box.appendChild(label);
        box.appendChild(input);

        if (picker && (kit.cfg.palette || []).length) {
            box.appendChild(kit.el('div', 'pg-field-label', kit.t('color')));
            box.appendChild(picker);
        }

        input.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();

                var ok = document.querySelector('#ws-ask [data-ws-ask-ok]');

                if (ok) {
                    ok.click();
                }
            }
        });

        window.setTimeout(function () { input.focus(); }, 60);

        box.value = function () {
            return { name: input.value, color: (picker && picker.value) ? picker.value() : 0 };
        };

        return box;
    }

    function editGroup(ctx, group) {
        var kit = ctx.kit;
        var fields = groupFields(ctx, group);

        kit.ask(kit.t(group ? 'notes_group_edit' : 'notes_group_new'), kit.t('save'), false, fields).then(function (yes) {
            if (!yes) {
                return;
            }

            var value = fields.value();
            var sent = { name: value.name, color: value.color };

            if (group) {
                sent.group_id = group.id;
            }

            kit.api('ws_note_group_save', sent).then(function (data) {
                ctx.setGroups(data.groups || []);
                refocus(group ? groupSelector(group.id) : '.ws-nb-group-add');
            }).catch(kit.fail);
        });
    }

    function deleteGroup(ctx, group) {
        var kit = ctx.kit;

        kit.ask(kit.t('notes_group_delete_ask', group.name), kit.t('delete'), true).then(function (yes) {
            if (!yes) {
                return;
            }

            function deleted() {
                setClosed(group.id, false);

                return reloadThenFocus(ctx, '.ws-nb-group-add');
            }

            kit.api('ws_note_group_delete', { group_id: group.id }).then(deleted, function (error) {
                // A locked group behind the closed notes lock: its notes
                // would come out, so the PIN is asked and the delete sent
                // again with it.
                if (error && error.code === 'note_locked' && window.PGWsNoteLock && window.PGWsNoteLock.withPin) {
                    return window.PGWsNoteLock.withPin(ctx, kit.t('nlock_delete_ask', group.name), kit.t('delete'), function (pin) {
                        return kit.api('ws_note_group_delete', { group_id: group.id, pin: pin });
                    }, true).then(function (answer) {
                        return answer ? deleted() : null;
                    });
                }

                throw error;
            }).catch(kit.fail);
        });
    }

    function groupMenu(ctx, group) {
        var kit = ctx.kit;
        var groups = ctx.groups || [];
        var index = groups.indexOf(group);
        var items = [
            { header: group.name },
            { icon: 'bi-pencil', label: kit.t('notes_group_edit'), action: function () { editGroup(ctx, group); } }
        ];

        // The keyboard's way of ordering the folders.
        if (index > 0) {
            items.push({ icon: 'bi-arrow-up', label: kit.t('notes_group_up'), action: function () { orderGroups(ctx, group.id, groups[index - 1].id, false); } });
        }

        if ((index !== -1) && (index < groups.length - 1)) {
            items.push({ icon: 'bi-arrow-down', label: kit.t('notes_group_down'), action: function () { orderGroups(ctx, group.id, groups[index + 1].id, true); } });
        }

        // Lock / Unlock and Share the group (workspace_note_lock.js,
        // workspace_note_group_shares.js), handed over by the screen.
        if (ctx.groupMenuExtra) {
            items = items.concat(ctx.groupMenuExtra(group) || []);
        }

        return items.concat([
            '-',
            { icon: 'bi-trash', label: kit.t('notes_group_delete'), danger: true, action: function () { deleteGroup(ctx, group); } }
        ]);
    }

    function folder(ctx, group, notes) {
        var kit = ctx.kit;
        // A search opens every folder holding what was found.
        var open = ctx.search ? true : !isClosed(group.id);
        var box = kit.el('div', 'ws-nb-group' + (open ? ' open' : ''));
        var head = kit.el('div', 'ws-nb-group-head');
        // The folder's group label: a click or Enter folds it.
        var toggle = kit.el('button', 'pg-group-label ws-nb-fold ws-nb-group-toggle');
        var body = kit.el('div', 'ws-nb-group-body');
        var dot = kit.el('span', 'ws-nb-group-dot' + (group.hex ? '' : ' ws-nb-group-dot-none'));

        body.id = 'ws-nb-group-' + group.id;
        // The folder's notes are read as one group named after it.
        body.setAttribute('role', 'group');
        body.setAttribute('aria-label', group.name);
        toggle.type = 'button';
        toggle.dataset.groupId = String(group.id);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.setAttribute('aria-controls', body.id);
        toggle.appendChild(kit.icon('bi-chevron-down', 'ws-nb-fold-chevron'));

        if (group.hex) {
            dot.style.background = group.hex;
        }

        dot.setAttribute('aria-hidden', 'true');
        toggle.appendChild(dot);
        toggle.appendChild(kit.el('span', 'ws-nb-group-name', group.name));

        if (group.locked) {
            var lock = kit.icon('bi-lock-fill', 'ws-nb-group-lock');
            // A named image: kit.icon() hides it from screen readers.
            lock.title = kit.t('notes_group_locked');
            lock.removeAttribute('aria-hidden');
            lock.setAttribute('role', 'img');
            lock.setAttribute('aria-label', kit.t('notes_group_locked'));
            toggle.appendChild(lock);
        } else {
            toggle.appendChild(kit.el('span', 'pg-group-label-count', String(ctx.search ? notes.length : group.count)));
        }

        toggle.addEventListener('click', function () {
            open = !box.classList.contains('open');
            box.classList.toggle('open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            setClosed(group.id, !open);
        });

        head.appendChild(toggle);

        var more = kit.button('ws-nb-item-more', '', 'bi-three-dots', kit.t('more'));
        // Every folder has one: the name tells them apart.
        more.setAttribute('aria-label', kit.t('more') + ': ' + group.name);
        more.setAttribute('aria-haspopup', 'menu');
        more.addEventListener('click', function (event) {
            var rect = more.getBoundingClientRect();

            event.stopPropagation();
            ctx.ctxMenu(rect.left, rect.bottom + 4, groupMenu(ctx, group));
        });
        head.appendChild(more);
        kit.onContext(head, function () { return groupMenu(ctx, group); });

        // A locked group while the lock is closed lists no notes: its body
        // offers the PIN instead (ctx.lockedBody, workspace_note_lock.js).
        if (group.lock_closed && ctx.lockedBody && !notes.length) {
            body.appendChild(ctx.lockedBody(group));
        } else if (!notes.length) {
            body.appendChild(kit.el('div', 'ws-nb-section-empty', kit.t('notes_group_empty')));
        }

        notes.forEach(function (note) {
            body.appendChild(noteRow(ctx, note, group.id));
        });

        // The head takes a note in, last, or a folder before or after it;
        // the folder's open body takes a note in, last.
        draggable(head, function () { return { kind: 'group', group: group }; });
        dropTarget(head, function (held) {
            // A note over its own folder's head stays (and the list does
            // not read it as dropped out of the folder).
            return (held.kind === 'group') ? (Number(held.group.id) !== Number(group.id)) : true;
        }, function (held) {
            return held.kind === 'group';
        }, function (held, after) {
            if (held.kind === 'group') {
                orderGroups(ctx, held.group.id, group.id, after);
            } else {
                placeNote(ctx, held.note, group.id, -1);
            }
        });
        dropTarget(body, function (held) {
            return held.kind === 'note';
        }, function () {
            return false;
        }, function (held) {
            placeNote(ctx, held.note, group.id, -1);
        });

        box.appendChild(head);
        box.appendChild(body);

        return box;
    }

    // New group, in the list card's head (startNotes() in workspace.js).
    function addButton(ctx) {
        var add = ctx.kit.lookButton('pg-button pg-button-ghost pg-button-sm ws-nb-group-add', ctx.kit.t('notes_group_new'), 'bi-folder-plus');

        add.addEventListener('click', function () { editGroup(ctx, null); });

        return add;
    }

    // The My notes section under its group label (ctx.section(), which
    // folds it) with the person's groups as folders, then their own notes in
    // no group, in the order ctx.mine holds them. ctx: kit (window.PGWsKit),
    // groups, notes (every note listed: own and shared, each with group_id),
    // mine (own notes), search, section(key, title, count, extraClass),
    // title, emptyText, drawItem(note), ctxMenu, colorPicker,
    // setGroups(groups), reload().
    function mine(ctx) {
        var kit = ctx.kit;
        var groups = ctx.groups || [];
        var known = {};

        groups.forEach(function (group) { known[group.id] = true; });

        // A note whose group the list does not hold is drawn in no group.
        var loose = ctx.mine.filter(function (note) { return !known[Number(note.group_id || 0)]; });

        // Each folder with its notes; a search shows only the folders that
        // hold what it found.
        var folders = groups.map(function (group) {
            return { group: group, notes: groupNotes(ctx.notes, group.id) };
        }).filter(function (one) {
            return !ctx.search || one.notes.length;
        });

        // The notes in the folders, shared ones kept there included.
        var foundInFolders = folders.reduce(function (sum, one) { return sum + one.notes.length; }, 0);

        // The count is every note drawn under the section: the loose ones
        // and each folder's.
        var parts = ctx.section('mine', ctx.title, loose.length + foundInFolders, 'ws-nb-section-groups');
        var section = parts.box;

        folders.forEach(function (one) {
            parts.body.appendChild(folder(ctx, one.group, one.notes));
        });

        // "No note matches." only when the search found nothing here, in a
        // folder or out of one.
        if (!loose.length && (ctx.search ? !foundInFolders : !groups.length)) {
            parts.body.appendChild(kit.el('div', 'ws-nb-section-empty', ctx.emptyText));
        }

        loose.forEach(function (note) {
            parts.body.appendChild(noteRow(ctx, note, 0));
        });

        // Dropped anywhere else in My notes, a note leaves its group.
        dropTarget(section, function (held) {
            return (held.kind === 'note') && (Number(held.note.group_id || 0) > 0);
        }, function () {
            return false;
        }, function (held) {
            placeNote(ctx, held.note, 0, -1);
        });

        return section;
    }

    // Shared notes the person keeps in a group of theirs are drawn in that
    // folder, so the Shared with me list leaves them out.
    function sharedLoose(ctx, shared) {
        var known = {};

        (ctx.groups || []).forEach(function (group) { known[group.id] = true; });

        return shared.filter(function (note) { return !known[Number(note.group_id || 0)]; });
    }

    function moveNote(ctx, note) {
        var kit = ctx.kit;
        var options = [['0', kit.t('notes_group_none')]].concat((ctx.groups || []).map(function (group) {
            return [String(group.id), group.name];
        }));
        var select = kit.select(options, String(Number(note.group_id || 0)));

        kit.ask(kit.t('notes_group_move_to', note.name), kit.t('notes_group_move'), false, select).then(function (yes) {
            if (!yes || (Number(select.value) === Number(note.group_id || 0))) {
                return;
            }

            placeNote(ctx, note, Number(select.value), -1);
        });
    }

    // One place up or down in the note's group as the folder shows it:
    // past the next note pinned as it is (a pinned note stays above the
    // rest, the rest below it); nothing when there is none.
    function stepNote(ctx, note, step) {
        var groupId = Number(note.group_id || 0);
        var shown = groupNotes(ctx.notes, groupId);
        var index = -1;

        shown.forEach(function (one, at) {
            if (Number(one.id) === Number(note.id)) {
                index = at;
            }
        });

        if (index === -1) {
            return;
        }

        var near = index + step;

        while ((near >= 0) && (near < shown.length) && (!!shown[near].pinned !== !!note.pinned)) {
            near += step;
        }

        if ((near < 0) || (near >= shown.length)) {
            return;
        }

        var position = sortedIds(ctx, groupId, note.id).indexOf(Number(shown[near].id)) + ((step > 0) ? 1 : 0);

        ctx.kit.api('ws_note_place', { note_id: note.id, group_id: groupId, position: position }).then(function () {
            return reloadThenFocus(ctx, noteSelector(note.id));
        }).catch(ctx.kit.fail);
    }

    // Move to group for a note's menu; nothing until the person has a group.
    function menuItems(ctx, note) {
        if (!note.id || !(ctx.groups || []).length) {
            return [];
        }

        var items = [{ icon: 'bi-folder-symlink', label: ctx.kit.t('notes_group_move'), action: function () { moveNote(ctx, note); } }];
        var groupId = Number(note.group_id || 0);

        // The keyboard's way of ordering a folder's notes; not during a
        // search, which lists only part of the folder (positionBy()).
        if (!ctx.search && groupById(ctx, groupId) && (groupNotes(ctx.notes, groupId).length > 1)) {
            items.push({ icon: 'bi-arrow-up', label: ctx.kit.t('notes_group_up'), action: function () { stepNote(ctx, note, -1); } });
            items.push({ icon: 'bi-arrow-down', label: ctx.kit.t('notes_group_down'), action: function () { stepNote(ctx, note, 1); } });
        }

        return items;
    }

    // A new note written while a note of a group is open goes into that
    // group, last.
    function placeNew(ctx, noteId, groupId) {
        if (!noteId || !groupId) {
            return Promise.resolve();
        }

        return ctx.kit.api('ws_note_place', { note_id: noteId, group_id: groupId, position: -1 }).then(function () {
            ctx.reload();
        }).catch(ctx.kit.fail);
    }

    window.PGWsNoteGroups = {
        mine: mine,
        addButton: addButton,
        sharedLoose: sharedLoose,
        menuItems: menuItems,
        placeNew: placeNew,
        groupNotes: groupNotes
    };
}());
