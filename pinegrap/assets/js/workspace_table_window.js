/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the "Add a table" window of the writing box's Insert menu.
 *
 * Insert's "Table" opens the window (a sheet from the bottom under 576 px).
 * Three choice cards stand one under the other, the chosen one ringed:
 *   - "Channel table": a Data table of this channel with its card in the
 *     conversation (action ws_wtable_channel_new, wtable_card.php). Under
 *     it the Data list's New table fields: Name, Start with and Add sample
 *     rows (shown for a starter that has them).
 *   - "Small table in the message": the size picker; a click on a size
 *     puts the table into the writing box and closes the window.
 *   - "Excel file": an empty .xlsx posted and opened in its preview
 *     (the composer's newOfficeFile('xlsx')).
 * The foot is Cancel and one filled button whose word follows the choice.
 * In a direct message, a thread or an older era there is no Channel table
 * card; the Excel card stands only where the composer may post an Office
 * file. A refusal is written under its field and the window stays open.
 *
 * assets/js/workspace.js calls open() from the Insert menu, lending its
 * helpers through window.PGWsKit and the composer's ways in the hooks
 * given. Every text comes from the #ws-config block
 * (ws_wtable_window_js_strings(), wtable_card.php).
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/asset_lists/js/workspace.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var PHONE = '(max-width: 575.98px)';
    var seq = 0;

    // The choice cards a writing box offers, in order: the channel table
    // where one may be made, the small table always, the Excel file where
    // an Office file may be posted. Pure (tests/workspace_table_window_js_test.php).
    function choiceKeys(where) {
        var keys = [];

        if (where && where.channel) {
            keys.push('channel');
        }

        keys.push('small');

        if (where && where.excel) {
            keys.push('excel');
        }

        return keys;
    }

    // The key of the foot button's word for a choice. Pure.
    function mainWord(choice) {
        if (choice === 'channel') {
            return 'tw_create_table';
        }

        return (choice === 'excel') ? 'tw_create_file' : 'tw_insert';
    }

    // Whether "Add sample rows" shows: only for a starter that has them.
    // Pure.
    function samplesShown(starters, key) {
        var found = (starters || []).filter(function (starter) { return starter.key === key; })[0];

        return !!found && !!found.samples;
    }

    // The name after Start with changes: the new starter's name while the
    // field is empty or still holds the starter's name it had, else what
    // was written. Pure.
    function nameAfterStarter(current, starters, from, to) {
        var names = {};

        (starters || []).forEach(function (starter) { names[starter.key] = starter.name; });

        var value = String(current || '');

        if ((value.trim() !== '') && (value !== (names[from] || ''))) {
            return value;
        }

        return names[to] || '';
    }

    // The field a refusal of the action is written under: Start with for a
    // starter, else Name (a name refused, or the channel's 500 tables, whose
    // field is not in the window). Pure.
    function refusalField(field) {
        return (field === 'starter') ? 'starter' : 'name';
    }

    // Where a failure of the create action is told: under its field while
    // the window is open, else '' for the page's message (the window was
    // closed while the action ran, or the failure has no words). Pure.
    function refusalPlace(open, error) {
        if (!open || !error || !error.message) {
            return '';
        }

        return refusalField(error.field);
    }

    // A function that runs on its first call only; a later call does
    // nothing and answers undefined. Pure.
    function firstOnly(fn) {
        var done = false;

        return function () {
            if (done) {
                return undefined;
            }

            done = true;

            return fn.apply(this, arguments);
        };
    }

    // A look A button: kind fill or ghost.
    function lookButton(kit, kind, label) {
        var node = kit.el('button', 'pg-button pg-button-' + kind + ' pg-button-sm');

        node.type = 'button';
        node.appendChild(kit.el('span', 'pg-btn-label', label));

        return node;
    }

    // A dialog, or under 576 px a drawer from the bottom, with a head, a
    // body and a foot, added to the page and removed once closed.
    function windowNode(kit) {
        var phone = !!(window.matchMedia && window.matchMedia(PHONE).matches);
        var kind = phone ? 'drawer' : 'dialog';
        var node = kit.el('dialog', phone ? 'drawer drawer-bottom ws-tw-window ws-tw-sheet' : 'dialog ws-tw-window');
        var id = 'ws-tw-title-' + (++seq);

        node.tabIndex = -1;
        node.setAttribute('aria-labelledby', id);
        node.innerHTML = '<div class="' + kind + '-header"><h5 class="' + kind + '-title text-truncate"></h5><button type="button" class="btn-close" data-bs-dismiss="' + kind + '"></button></div>'
            + '<div class="' + kind + '-body"></div><div class="' + kind + '-footer d-flex align-items-center gap-3"></div>';

        var heading = node.querySelector('.' + kind + '-title');

        heading.id = id;
        heading.textContent = kit.t('tw_title');
        node.querySelector('.btn-close').setAttribute('aria-label', kit.t('close'));
        document.body.appendChild(node);
        pgUI[kind].on(node, 'hidden', function () { node.remove(); });

        return {
            kind: kind,
            node: node,
            body: node.querySelector('.' + kind + '-body'),
            footer: node.querySelector('.' + kind + '-footer')
        };
    }

    // One choice card: a radio drawn by the card's mark, its title and its
    // muted line (look A's choice cards).
    function choiceCard(kit, group, key, checked, onPick) {
        var card = kit.el('div', 'form-field form-field-card');
        var radio = kit.el('input', 'radio');
        var head = kit.el('label', 'pg-start-head');
        var mark = kit.el('span', 'pg-start-mark');
        var help = kit.el('div', 'pg-text-2 fg-2', kit.t('tw_' + key + '_help'));
        var id = group + '-' + key;

        radio.type = 'radio';
        radio.name = group;
        radio.value = key;
        radio.id = id;
        radio.checked = checked;
        help.id = id + '-help';
        radio.setAttribute('aria-describedby', help.id);
        head.htmlFor = id;
        head.appendChild(kit.el('strong', '', kit.t('tw_' + key)));
        mark.setAttribute('aria-hidden', 'true');
        mark.appendChild(kit.icon('bi-check'));
        head.appendChild(mark);
        card.appendChild(radio);
        card.appendChild(head);
        card.appendChild(help);
        radio.addEventListener('change', function () {
            if (radio.checked) {
                onPick(key);
            }
        });

        return card;
    }

    // The size picker: six by six cells, the caption naming the size under
    // the pointer or the focus; a click picks it. marked() answers the size
    // shown, which the foot's Insert takes.
    function sizeGrid(kit, onPick) {
        var content = kit.el('div', 'ws-table-pick ws-tw-pick');
        var caption = kit.el('div', 'ws-table-pick-size');
        var grid = kit.el('div', 'ws-table-pick-grid');
        var cells = [];
        var shown = { rows: 3, columns: 3 };

        function mark(rows, columns) {
            shown = { rows: rows, columns: columns };
            cells.forEach(function (cell) {
                cell.classList.toggle('active', (cell.wsRows <= rows) && (cell.wsColumns <= columns));
            });
            caption.textContent = kit.t('table_size', columns, rows);
        }

        for (var r = 1; r <= 6; r++) {
            for (var c = 1; c <= 6; c++) {
                (function (rows, columns) {
                    var cell = kit.el('button', 'ws-table-pick-cell');

                    cell.type = 'button';
                    cell.wsRows = rows;
                    cell.wsColumns = columns;
                    cell.setAttribute('aria-label', kit.t('table_size', columns, rows));
                    cell.addEventListener('mouseenter', function () { mark(rows, columns); });
                    cell.addEventListener('focus', function () { mark(rows, columns); });
                    cell.addEventListener('click', function () { onPick(rows, columns); });
                    cells.push(cell);
                    grid.appendChild(cell);
                })(r, c);
            }
        }

        content.appendChild(caption);
        content.appendChild(grid);
        mark(3, 3);

        return {
            node: content,
            marked: function () { return shown; }
        };
    }

    // A refusal under its field; '' clears them all.
    function errorLines(kit, rows) {
        var lines = {};

        Object.keys(rows).forEach(function (key) {
            lines[key] = kit.form.error('');
            lines[key].setAttribute('role', 'alert');
            rows[key].appendChild(lines[key]);
        });

        return function (field, message, controls) {
            Object.keys(lines).forEach(function (key) {
                lines[key].classList.add('d-none');

                if (controls[key]) {
                    controls[key].removeAttribute('aria-invalid');
                }
            });

            if (!field || !lines[field]) {
                return;
            }

            lines[field].textContent = message;
            lines[field].classList.remove('d-none');

            if (controls[field]) {
                controls[field].setAttribute('aria-invalid', 'true');
                controls[field].focus();
            }
        };
    }

    // The busy state of the foot's button: kept label, disabled while its
    // request runs.
    function busy(buttonNode, on) {
        buttonNode.disabled = !!on;
        buttonNode.setAttribute('aria-busy', on ? 'true' : 'false');
    }

    /**
     * Open the "Add a table" window.
     *
     * @param {object} kit   window.PGWsKit
     * @param {object} hooks channelId, channel (a channel table may be made),
     *                       excel (an Office file may be posted), starters
     *                       ([{key, name, samples}]), nameMax, insertTable
     *                       (rows, columns), newExcel(), sync(), opened
     *                       (the table's card made: table_id, message_id)
     */
    function open(kit, hooks) {
        var keys = choiceKeys({ channel: hooks.channel, excel: hooks.excel });
        var choice = keys[0];
        var win = windowNode(kit);
        var group = 'ws-tw-choice-' + seq;
        var set = kit.el('fieldset');
        var cards = kit.el('div', 'pg-start pg-start-choice ws-tw-choices');
        var under = {};

        set.appendChild(kit.el('legend', 'visually-hidden', kit.t('tw_title')));
        keys.forEach(function (key) {
            cards.appendChild(choiceCard(kit, group, key, key === choice, pick));
        });
        set.appendChild(cards);
        win.body.appendChild(set);

        // Channel table: the Data list's New table fields.
        var name = kit.form.input('text', '');
        var starter = kit.form.select([['', kit.t('tw_empty_table')]].concat((hooks.starters || []).map(function (one) {
            return [one.key, one.name];
        })), '');
        var samples = kit.el('input', 'pg-checkbox');
        var samplesRow = kit.el('div', 'd-flex align-items-center gap-2 mt-4');
        var lastStarter = '';

        name.maxLength = hooks.nameMax || 100;
        name.required = true;
        name.setAttribute('aria-required', 'true');
        samples.type = 'checkbox';
        samples.checked = true;
        samples.id = 'ws-tw-samples-' + seq;
        samplesRow.appendChild(samples);

        var samplesLabel = kit.el('label', 'pg-text-2', kit.t('tw_samples'));

        samplesLabel.htmlFor = samples.id;
        samplesRow.appendChild(samplesLabel);

        var nameRow = kit.form.field(kit.t('tw_name'), name);
        var starterRow = kit.form.field(kit.t('tw_start_with'), starter);

        under.channel = kit.el('div', 'ws-tw-under');
        under.channel.appendChild(nameRow);
        under.channel.appendChild(starterRow);
        under.channel.appendChild(samplesRow);

        var refuse = errorLines(kit, { name: nameRow, starter: starterRow });
        var controls = { name: name, starter: starter };

        function showSamples() {
            samplesRow.classList.toggle('d-none', !samplesShown(hooks.starters, starter.value));
        }

        starter.addEventListener('change', function () {
            name.value = nameAfterStarter(name.value, hooks.starters, lastStarter, starter.value);
            lastStarter = starter.value;
            showSamples();
        });
        showSamples();

        // Small table: the size picker; a size clicked is put in at once.
        var grid = sizeGrid(kit, function (rows, columns) { insertSmall(rows, columns); });

        under.small = kit.el('div', 'ws-tw-under');
        under.small.appendChild(grid.node);

        Object.keys(under).forEach(function (key) {
            win.body.appendChild(under[key]);
        });

        win.footer.appendChild(kit.el('span', 'flex-grow-1'));

        var cancel = lookButton(kit, 'ghost', kit.t('cancel'));

        cancel.setAttribute('data-bs-dismiss', win.kind);
        win.footer.appendChild(cancel);

        var main = lookButton(kit, 'fill', kit.t(mainWord(choice)));
        var mainLabel = main.querySelector('.pg-btn-label');

        win.footer.appendChild(main);

        function pick(key) {
            choice = key;
            mainLabel.textContent = kit.t(mainWord(key));
            Object.keys(under).forEach(function (part) {
                under[part].classList.toggle('d-none', part !== key);
            });
            refuse('', '', controls);
        }

        // The result reaches the writing box only once the window has
        // closed: an open dialog keeps the page inert. Only the first close
        // runs its result: a double click on a size, Insert or "Create the
        // file" would put two tables in the message or post two files.
        var leaving = false;
        var closeThen = firstOnly(function (next) {
            leaving = true;
            pgUI[win.kind].hide(win.node).then(next);
        });

        // Cancel, Escape or the close button while the create action runs:
        // its refusal then goes to the page's message.
        var shown = true;

        // The choice and the fields as they stand: any of them changed is
        // a change the window asks about before it drops it.
        var state = function () {
            return JSON.stringify([choice, name.value, starter.value, samples.checked]);
        };
        var start = '';

        // A change asks in the look's confirm dialog, whichever way the
        // window is closed but its own main button or a size; a yes closes
        // it, anything else keeps it as it is.
        pgUI[win.kind].on(win.node, 'hide', function (event) {
            if (!leaving && state() !== start) {
                event.preventDefault();
                kit.ask(kit.t('window_close_unsaved'), kit.t('window_close_discard'), true).then(function (yes) {
                    if (yes) {
                        leaving = true;
                        pgUI[win.kind].hide(win.node);
                    }
                });
                return;
            }

            shown = false;
        });

        function insertSmall(rows, columns) {
            closeThen(function () { hooks.insertTable(rows, columns); });
        }

        function createTable() {
            // Enter in Name reaches here while the button is busy: a create
            // on its way is never sent twice (two tables, two cards).
            if (main.disabled) {
                return;
            }

            if (name.value.trim() === '') {
                refuse('name', kit.t('tw_name_needed'), controls);
                return;
            }

            busy(main, true);
            kit.api('ws_wtable_channel_new', {
                channel_id: hooks.channelId,
                name: name.value,
                starter: starter.value,
                samples: (samplesShown(hooks.starters, starter.value) && samples.checked) ? 1 : 0
            }).then(function (result) {
                closeThen(function () {
                    if (hooks.sync) {
                        hooks.sync();
                    }

                    if (hooks.opened) {
                        hooks.opened(result);
                    }
                });
            }).catch(function (error) {
                busy(main, false);

                var place = refusalPlace(shown, error);

                if (place !== '') {
                    refuse(place, error.message, controls);
                } else {
                    kit.fail(error);
                }
            });
        }

        main.addEventListener('click', function () {
            if (choice === 'channel') {
                createTable();
            } else if (choice === 'excel') {
                closeThen(function () { hooks.newExcel(); });
            } else {
                var size = grid.marked();

                insertSmall(size.rows, size.columns);
            }
        });

        // Enter in the name creates the table.
        name.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && !event.isComposing) {
                event.preventDefault();
                createTable();
            }
        });

        // The name takes the focus once the window stands; else the
        // chosen card's radio.
        pgUI[win.kind].on(win.node, 'shown', function () {
            if (choice === 'channel') {
                name.focus({ preventScroll: true });
            } else {
                win.node.querySelector('input[name="' + group + '"]:checked').focus({ preventScroll: true });
            }
        });

        pick(choice);
        start = state();
        pgUI[win.kind].show(win.node);
    }

    window.PGWsTableWindow = {
        open: open,
        choiceKeys: choiceKeys,
        mainWord: mainWord,
        samplesShown: samplesShown,
        nameAfterStarter: nameAfterStarter,
        refusalField: refusalField,
        firstOnly: firstOnly,
        refusalPlace: refusalPlace
    };
}());
