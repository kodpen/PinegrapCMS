/**
 * Pinegrap - Enterprise Website Platform
 *
 * Cells changed in the grid of one Data table (workspace_wtables.php?id=N),
 * for a person who may write the table. A double click, Enter or F2 on a
 * cell the server marked (td[data-ws-wt-edit]: text, number, money, date,
 * checkbox, status) turns it into its field; Enter or leaving the field
 * saves that one cell with the row's revision through the screen's
 * row_cell action, Escape gives it up, Tab and Shift+Tab save and go to the
 * next or the previous cell. The answer draws the row's cells as they are
 * now; a refusal stands under the field in the store's words, and a row
 * somebody changed meanwhile is drawn as it is now with that said under the
 * cell. Any other cell opens the row drawer, as a single click on a row
 * does; the arrow keys move between the cells. A grid with totals lines
 * names the rows it shows with each save, and the answer brings the lines
 * worked out again.
 *
 * A person cell and a record link cell open a search dropdown under the
 * cell instead (td[data-ws-wt-edit="person"|"link"]): the team searched in
 * the page, or the records of the column's kinds searched on the server
 * (the screen's ?wt_pick= answer), the kind as a segmented control when
 * the column takes several, the chosen one as a chip with a remove button.
 * Choosing saves the cell; kind:id typed in the search is taken as it is.
 * The row drawer's record link field (input[data-ws-wt-pick]) gets the
 * same search under it, and keeps kind:id as its value.
 *
 * sameValue(), step(), incomplete(), typedLink() and matchPeople() are
 * pure (tests/workspace_wtable_grid_js_test.php runs them in Node). Its own bundle, workspace_wtable_grid.min.js
 * (pg_js_bundles(), includes/fn/output.php), printed by this screen only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // ------------------------------------------------------------------
    // Pure parts.
    // ------------------------------------------------------------------

    /**
     * Is the value in the field the one the cell opened with? A box is
     * ticked or not; other values count without the spaces around them,
     * which the server drops.
     */
    function sameValue(kind, before, after) {
        if (kind === 'checkbox') {
            return (String(before) === '1') === (String(after) === '1');
        }

        return String(before == null ? '' : before).trim() === String(after == null ? '' : after).trim();
    }

    /**
     * The place of the cell Tab (1) or Shift+Tab (-1) goes to among count
     * cells from the one at index; -1 past either end.
     */
    function step(count, index, direction) {
        var next = index + (direction < 0 ? -1 : 1);

        return (index < 0 || next < 0 || next >= count) ? -1 : next;
    }

    /**
     * Does a date or date-and-time field hold what the browser cannot read
     * (a date typed in part)? Its value is then empty, and sending it would
     * empty the cell.
     */
    function incomplete(kind, badInput) {
        return (kind === 'date' || kind === 'datetime') && !!badInput;
    }

    /**
     * The record a search's text names as kind:id (or kind #id), when the
     * column takes that kind (any kind when it names none); '' when the
     * text is a search.
     */
    function typedLink(text, kinds) {
        var parts = /^([a-z_]{1,32})\s*[:#]\s*([0-9]{1,18})$/.exec(String(text == null ? '' : text).trim().toLowerCase());
        var id = parts ? parts[2].replace(/^0+/, '') : '';

        if (!parts || id === '' || (kinds && kinds.length && kinds.indexOf(parts[1]) === -1)) {
            return '';
        }

        return parts[1] + ':' + id;
    }

    // A text without case or accents, the Turkish dotless i as i.
    function fold(text) {
        return String(text == null ? '' : text).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\u0131/g, 'i');
    }

    /**
     * The people the picker lists for a query: every word in the name, the
     * chosen person first, eight at most.
     */
    function matchPeople(people, query, chosen) {
        var words = fold(query).split(/\s+/).filter(Boolean);
        var found = (people || []).filter(function (person) {
            var name = fold(person.name);

            return words.every(function (word) { return name.indexOf(word) !== -1; });
        });

        found.sort(function (a, b) {
            return (String(b.id) === String(chosen) ? 1 : 0) - (String(a.id) === String(chosen) ? 1 : 0);
        });

        return found.slice(0, 8);
    }

    /**
     * Is a row refused as changed meanwhile only because of this cell's own
     * save, whose answer was lost? One change since, and the cell holds the
     * value that was sent.
     */
    function ownChange(kind, before, now, stored, sent) {
        return (stored !== null) && (now === before + 1) && sameValue(kind, stored, sent);
    }

    var pure = { sameValue: sameValue, ownChange: ownChange, step: step, incomplete: incomplete, typedLink: typedLink, matchPeople: matchPeople };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = pure;
    }

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }

    window.PGWsWtableGrid = pure;

    // ------------------------------------------------------------------
    // The grid.
    // ------------------------------------------------------------------

    var node = document.getElementById('ws-wt-grid-config');

    if (!node) {
        return;
    }

    var config = JSON.parse(node.textContent);
    var texts = config.texts || {};
    var pickCount = 0;

    // ------------------------------------------------------------------
    // The search dropdown of a person or a record link.
    // ------------------------------------------------------------------

    function make(tag, className, text) {
        var item = document.createElement(tag);

        if (className) {
            item.className = className;
        }

        if (text != null) {
            item.textContent = text;
        }

        return item;
    }

    /**
     * Builds a picker: the chosen one as a chip, the kinds as a segmented
     * control, the search, the rows. opts: column (its name, its kinds
     * and a note where it names none the site has),
     * person (the team instead of records), value and label (the chosen
     * one), choose(value, label), close(). The list waits in box.list;
     * the caller places the box.
     */
    function picker(opts) {
        var id = 'ws-wt-pick-' + (++pickCount);
        var column = opts.column || {};
        var kinds = opts.person ? [] : (column.kinds || []);
        var kind = kinds.length ? kinds[0].key : '';
        var rows = [];
        var active = -1;
        var timer = 0;
        var asked = 0;
        var box = make('div', 'ws-wt-pick');
        var chips = make('div', 'ws-wt-pick-chips');
        var search = make('label', 'pg-input pg-input-sm ws-wt-pick-search');
        var input = make('input');
        var list = make('ul', 'ws-wt-pick-list');
        var status = make('div', 'ws-wt-pick-status');
        var keyLine = make('div', 'ws-wt-pick-keys', texts.pick_keys || '');

        keyLine.id = id + '-keys';
        input.type = 'search';
        input.autocomplete = 'off';
        input.placeholder = texts.search || '';
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-expanded', 'true');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', id + '-list');
        input.setAttribute('aria-label', (column.name || '') + ': ' + (texts.search || ''));
        input.setAttribute('aria-describedby', keyLine.id);
        search.appendChild(make('i', 'bi bi-search'));
        search.firstChild.setAttribute('aria-hidden', 'true');
        search.appendChild(input);
        list.id = id + '-list';
        list.setAttribute('role', 'listbox');
        list.setAttribute('aria-label', column.name || '');
        status.setAttribute('role', 'status');

        function drawChip() {
            chips.textContent = '';

            if (!opts.value) {
                chips.hidden = true;

                return;
            }

            var chip = make('span', 'pg-pill ws-wt-pick-chip');
            var remove = make('button', 'pg-icon-button pg-icon-button-sm');

            chip.appendChild(make('span', 'ws-wt-pick-chip-name', opts.label || opts.value));
            remove.type = 'button';
            remove.setAttribute('aria-label', (texts.remove || '') + ': ' + (opts.label || opts.value));
            remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
            remove.addEventListener('click', function () { opts.choose('', ''); });
            chip.appendChild(remove);
            chips.appendChild(chip);
            chips.hidden = false;
        }

        function kindLabel(key) {
            for (var i = 0; i < kinds.length; i++) {
                if (kinds[i].key === key) {
                    return kinds[i].label;
                }
            }

            return key;
        }

        function mark(index) {
            var items = list.children;
            active = (index < 0 || index >= items.length) ? -1 : index;

            Array.prototype.forEach.call(items, function (item, place) {
                item.classList.toggle('active', place === active);
                item.setAttribute('aria-selected', place === active ? 'true' : 'false');
            });

            if (active >= 0) {
                input.setAttribute('aria-activedescendant', items[active].id);
                items[active].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        }

        function draw(found) {
            rows = found;
            list.textContent = '';
            status.textContent = found.length ? '' : (column.note || texts.nothing || '');

            found.forEach(function (row, place) {
                var item = make('li', 'menu-item ws-wt-pick-row');
                var name = make('span', 'ws-wt-pick-name');

                item.id = id + '-' + place;
                item.setAttribute('role', 'option');
                name.appendChild(make('span', 'ws-wt-pick-label', row.label));

                if (row.detail) {
                    name.appendChild(make('span', 'ws-wt-pick-detail', row.detail));
                }

                item.appendChild(name);

                if (row.kind) {
                    item.appendChild(make('span', 'pg-pill pg-tone-gray', kindLabel(row.kind)));
                    item.appendChild(make('span', 'ws-wt-pick-id', '#' + row.id));
                }

                if (row.value === String(opts.value || '')) {
                    item.classList.add('ws-wt-pick-chosen');
                }

                item.addEventListener('click', function () { pick(place); });
                list.appendChild(item);
            });

            mark(found.length ? 0 : -1);
        }

        function run() {
            var query = input.value;
            var typed = opts.person ? '' : typedLink(query, kinds.map(function (item) { return item.key; }));

            if (opts.person) {
                draw(matchPeople(config.people || [], query, opts.value).map(function (person) {
                    return { value: String(person.id), label: person.name, detail: person.detail || '' };
                }));

                return;
            }

            if (typed) {
                var parts = typed.split(':');
                draw([{ value: typed, kind: parts[0], id: parts[1], label: typed, detail: '' }]);

                return;
            }

            if (!kind) {
                draw([]);

                return;
            }

            var ask = ++asked;
            status.textContent = rows.length ? '' : (texts.searching || '');
            list.classList.add('is-waiting');

            fetch(config.url + '?id=' + encodeURIComponent(config.table) + '&wt_pick=' + encodeURIComponent(opts.columnId)
                + '&kind=' + encodeURIComponent(kind) + '&q=' + encodeURIComponent(query.trim()), { credentials: 'same-origin' })
                .then(function (response) { return response.json(); })
                .catch(function () { return { ok: false, items: [] }; })
                .then(function (answer) {
                    if (ask === asked) {
                        list.classList.remove('is-waiting');
                        draw((answer && answer.items) || []);
                    }
                });
        }

        function pick(place) {
            var row = rows[place];

            if (row) {
                opts.choose(row.value, row.kind ? row.label + ' (' + kindLabel(row.kind) + ' #' + row.id + ')' : row.label);
            }
        }

        drawChip();
        box.appendChild(chips);

        if (kinds.length > 1) {
            var seg = make('div', 'pg-seg ws-wt-pick-kinds');
            seg.setAttribute('role', 'group');
            seg.setAttribute('aria-label', texts.kind || '');

            kinds.forEach(function (item) {
                var button = make('button', 'pg-seg-item', item.label);
                button.type = 'button';
                button.setAttribute('aria-pressed', item.key === kind ? 'true' : 'false');
                button.addEventListener('click', function () {
                    kind = item.key;
                    Array.prototype.forEach.call(seg.children, function (other) {
                        other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
                    });
                    rows = [];
                    run();
                    input.focus();
                });
                seg.appendChild(button);
            });

            box.appendChild(seg);
        }

        box.appendChild(search);
        box.list = make('div', 'ws-wt-pick-results');
        box.list.appendChild(list);
        box.list.appendChild(status);
        box.list.appendChild(keyLine);
        box.appendChild(box.list);
        box.input = input;
        box.run = run;
        box.setValue = function (value, label) {
            opts.value = value;
            opts.label = label;
            drawChip();
        };

        // A press inside the dropdown keeps the focus in its search.
        box.addEventListener('mousedown', function (e) {
            if (e.target !== input) {
                e.preventDefault();
            }
        });

        input.addEventListener('input', function () {
            window.clearTimeout(timer);
            timer = window.setTimeout(run, opts.person ? 0 : 200);
        });

        // Its keys on the window, ahead of Bootstrap's handler of every
        // .menu (ui/own-menu-dropdown-keydown.md); a closed drawer field
        // leaves Enter and Escape to its form and drawer.
        function keys(e) {
            if (e.target !== input || (box.isOpen && !box.isOpen())) {
                return;
            }

            e.stopPropagation();

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                mark(Math.max(0, Math.min(rows.length - 1, active + (e.key === 'ArrowDown' ? 1 : -1))));
            } else if (e.key === 'Enter') {
                e.preventDefault();
                window.clearTimeout(timer);

                var typed = opts.person ? '' : typedLink(input.value, kinds.map(function (item) { return item.key; }));

                if (typed) {
                    opts.choose(typed, typed);
                } else if (active >= 0) {
                    pick(active);
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                opts.close(true);
            } else if (e.key === 'Tab') {
                opts.close(false);
            }
        }

        window.addEventListener('keydown', keys, true);
        box.dispose = function () {
            window.removeEventListener('keydown', keys, true);
            box.remove();
        };

        input.addEventListener('blur', function () {
            window.setTimeout(function () {
                if (document.activeElement !== input && !box.contains(document.activeElement)) {
                    opts.close(false);
                }
            }, 0);
        });

        return box;
    }

    // Under the cell, within the window.
    function placeUnder(box, anchor) {
        var rect = anchor.getBoundingClientRect();
        var width = Math.min(Math.max(rect.width, 288), window.innerWidth - 16);

        box.style.width = width + 'px';
        box.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
        box.style.top = Math.min(rect.bottom + 4, Math.max(8, window.innerHeight - box.offsetHeight - 8)) + 'px';
    }

    // The row drawer's record link fields: the typed field becomes the
    // value the form posts, the chip and the search stand in its place.
    Array.prototype.forEach.call(document.querySelectorAll('input[data-ws-wt-pick]'), function (field) {
        var columnId = field.dataset.wsWtPick;
        var holder = make('div', 'ws-wt-pick-field');
        var box = picker({
            column: (config.columns || {})[columnId] || {},
            columnId: columnId,
            value: field.value,
            label: field.dataset.wsWtPickLabel || field.value,
            choose: function (value, label) {
                field.value = value;
                field.classList.remove('is-invalid');
                box.setValue(value, label);
                box.input.value = '';
                holder.classList.remove('is-open');
                box.input.focus();
            },
            close: function () { holder.classList.remove('is-open'); }
        });

        box.list.classList.add('menu', 'show');
        box.isOpen = function () { return holder.classList.contains('is-open'); };
        box.input.id = field.id;
        field.removeAttribute('id');
        field.type = 'hidden';
        field.parentNode.insertBefore(holder, field);
        holder.appendChild(box);

        function open() {
            if (!holder.classList.contains('is-open')) {
                holder.classList.add('is-open');
                box.run();
            }
        }

        box.input.addEventListener('focus', open);
        box.input.addEventListener('input', open);
    });

    var grid = document.querySelector('.ws-wt-grid');

    if (!grid) {
        return;
    }

    var editing = null;
    var pending = Promise.resolve(true);
    var openTimer = 0;

    // What a save says, read aloud; the keys of a field, named by it.
    var live = document.createElement('div');
    live.className = 'visually-hidden';
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    grid.parentNode.insertBefore(live, grid.nextSibling);

    var keys = document.createElement('div');
    keys.className = 'visually-hidden';
    keys.id = 'ws-wt-grid-keys';
    keys.textContent = texts.keys || '';
    grid.parentNode.insertBefore(keys, live);

    function say(text) {
        live.textContent = '';
        window.setTimeout(function () { live.textContent = text || ''; }, 30);
    }

    function editableCells() {
        return Array.prototype.slice.call(grid.querySelectorAll('tbody td[data-ws-wt-edit]'));
    }

    function openRow(row) {
        window.clearTimeout(openTimer);

        // A save on its way first: a refused one stays on the screen in
        // its field.
        pending.then(function () {
            if (!editing && row.dataset.wsWtOpen) {
                window.location.href = row.dataset.wsWtOpen;
            }
        });
    }

    function makeField(cell) {
        var kind = cell.dataset.wsWtEdit;
        var column = (config.columns || {})[cell.dataset.wsWtCol] || {};
        var value = cell.dataset.wsWtValue || '';
        var field;

        if (kind === 'status') {
            field = document.createElement('select');
            field.className = 'pg-input pg-input-sm';
            field.appendChild(new Option(texts.none || '', ''));
            (column.choices || []).forEach(function (choice) {
                field.appendChild(new Option(choice.label, choice.key));
            });
            field.value = value;
        } else if (kind === 'checkbox') {
            field = document.createElement('input');
            field.type = 'checkbox';
            field.className = 'check';
            field.checked = (value === '1');
        } else {
            field = document.createElement('input');
            field.type = (kind === 'date') ? 'date' : ((kind === 'datetime') ? 'datetime-local' : 'text');
            field.className = 'pg-input pg-input-sm';
            field.autocomplete = 'off';
            field.value = value;

            if (kind === 'number' || kind === 'money') {
                field.inputMode = 'decimal';
            }
        }

        field.setAttribute('aria-label', column.currency ? column.name + ' (' + column.currency + ')' : (column.name || ''));
        field.setAttribute('aria-describedby', keys.id);

        return field;
    }

    function fieldValue(state) {
        if (state.box) {
            return state.value;
        }

        return (state.kind === 'checkbox') ? (state.field.checked ? '1' : '0') : state.field.value;
    }

    // A person or a record link cell: its dropdown over the page, under
    // the cell; choosing saves the cell, Escape or leaving gives it up.
    function startPick(state) {
        var cell = state.cell;
        var shown = cell.querySelector('.ws-wt-cell');

        state.value = cell.dataset.wsWtValue || '';
        state.box = picker({
            column: (config.columns || {})[cell.dataset.wsWtCol] || {},
            columnId: cell.dataset.wsWtCol,
            person: state.kind === 'person',
            value: state.value,
            label: shown ? (shown.title || shown.textContent) : state.value,
            choose: function (value) {
                state.value = value;
                finish(state, 0);
            },
            close: function (focus) {
                if (editing === state && !state.busy) {
                    close(state, focus);
                }
            }
        });
        state.box.classList.add('menu', 'show', 'ws-wt-pick-float');
        state.field = state.box.input;
        document.body.appendChild(state.box);
        placeUnder(state.box, cell);
        // It follows its cell while the grid or the page scrolls.
        state.place = function () { placeUnder(state.box, cell); };
        window.addEventListener('scroll', state.place, true);
        window.addEventListener('resize', state.place);
        state.box.run();
        state.field.focus();
    }

    function dropPick(state) {
        if (state.box) {
            window.removeEventListener('scroll', state.place, true);
            window.removeEventListener('resize', state.place);
            state.box.dispose();
        }
    }

    function dropNotes(cell) {
        cell.querySelectorAll('.ws-wt-cell-note').forEach(function (note) { note.remove(); });
    }

    function startEdit(cell) {
        if (!cell || !cell.dataset.wsWtEdit || (editing && editing.cell === cell)) {
            return;
        }

        if (editing) {
            // Another cell open: it is saved first, and this one opens
            // once it is.
            if (!editing.busy) {
                finish(editing, 0);
            }

            if (editing) {
                pending.then(function () {
                    if (!editing) {
                        startEdit(cell);
                    }
                });

                return;
            }
        }

        window.clearTimeout(openTimer);
        dropNotes(cell);

        var state = { cell: cell, kind: cell.dataset.wsWtEdit, view: cell.innerHTML, busy: false };
        editing = state;

        if (state.kind === 'person' || state.kind === 'link') {
            cell.classList.add('ws-wt-editing');
            startPick(state);

            return;
        }

        state.field = makeField(cell);
        cell.textContent = '';
        cell.classList.add('ws-wt-editing');
        cell.appendChild(state.field);
        editing = state;
        state.field.focus();

        if (state.field.type === 'text') {
            state.field.select();
        }
    }

    // The cell as it was drawn, the field gone.
    function close(state, focus) {
        if (editing === state) {
            editing = null;
        }

        dropPick(state);
        state.cell.classList.remove('ws-wt-editing');
        state.cell.innerHTML = state.view;

        if (focus) {
            state.cell.focus();
        }
    }

    // The row's cells as the server drew them now, but the one whose field
    // still holds a refused value.
    function redraw(row, answer, keep) {
        if (typeof answer.revision === 'number') {
            row.dataset.wsWtRevision = String(answer.revision);
        }

        Object.keys(answer.cells || {}).forEach(function (id) {
            var old = row.querySelector('td[data-ws-wt-col="' + id + '"]');

            if (!old || old === keep) {
                return;
            }

            var holder = document.createElement('tbody');
            holder.innerHTML = '<tr>' + answer.cells[id] + '</tr>';

            var cell = holder.querySelector('td');

            if (cell) {
                old.replaceWith(cell);
            }
        });

        redrawTotals(answer.totals);
    }

    // A column's value in the row's cells as the server drew them.
    function storedIn(answer, columnId) {
        var holder = document.createElement('tbody');

        holder.innerHTML = '<tr>' + ((answer.cells || {})[columnId] || '') + '</tr>';

        var cell = holder.querySelector('td');

        return cell ? (cell.dataset.wsWtValue || '') : null;
    }

    // The totals lines as they are after the save. One cell is saved at a
    // time (startEdit() waits for pending), so no older answer comes after
    // a newer one.
    function redrawTotals(html) {
        var foot = grid.querySelector('tfoot');
        var holder = document.createElement('table');

        if (foot && html) {
            holder.innerHTML = html;
            foot.replaceWith(holder.querySelector('tfoot'));
        }
    }

    function goTo(row, columnId, direction) {
        var cells = editableCells();
        var at = row ? row.querySelector('td[data-ws-wt-col="' + columnId + '"]') : null;
        var next = step(cells.length, cells.indexOf(at), direction);

        if (next >= 0) {
            startEdit(cells[next]);
        } else if (at) {
            at.focus();
        }
    }

    function post(row, state, value) {
        var body = new FormData();
        body.append('wt_action', 'row_cell');
        body.append('wt_table', config.table);
        body.append('wt_column', state.cell.dataset.wsWtCol);
        body.append('wt_row', row.dataset.wsWtRow);
        body.append('revision', row.dataset.wsWtRevision || '0');
        body.append('value', value);
        // What the cell held when its field opened: the server tells the
        // person's change from one somebody else made on the row meanwhile.
        body.append('was', state.cell.dataset.wsWtValue || '');

        // With totals lines under the grid: over which rows they stand.
        if (grid.querySelector('tfoot')) {
            body.append('wt_back', config.back || '');
            body.append('shown', Array.prototype.map.call(grid.querySelectorAll('tbody tr[data-ws-wt-row]'), function (item) {
                return item.dataset.wsWtRow;
            }).join(','));
        }

        // The server refuses a form token before it writes anything, with an
        // error page where every other answer is JSON: the token is then
        // renewed and the cell sent once more.
        function send() {
            body.set('token', window.software_token || config.token);

            return fetch(config.url, { method: 'POST', body: body, credentials: 'same-origin' });
        }

        return send().then(function (response) {
            return response.json().catch(function () {
                return window.pgPanelToken.renew().then(send).then(function (again) { return again.json(); });
            });
        }).catch(function (error) {
            // A renewal the server refused has its reason; anything else is a
            // lost answer, which finish() asks for once more.
            var said = (error && error.answer && error.answer.message) || '';

            return { ok: false, error: said ? '' : 'no_answer', message: said || texts.error || '' };
        });
    }

    // Saves the field's cell when its value changed; direction 1 or -1
    // then opens the next or the previous cell, 0 leaves the focus on the
    // cell, null (the field left by the pointer) leaves it where it went.
    function finish(state, direction) {
        if (state.busy) {
            return;
        }

        // A refused value left again unchanged is not sent again.
        if (direction === null && state.refused === fieldValue(state)) {
            return;
        }

        var row = state.cell.closest('tr');
        var columnId = state.cell.dataset.wsWtCol;
        var value = fieldValue(state);

        // A date typed in part reads as empty: held back with the reason,
        // never sent as an emptied cell.
        if (incomplete(state.kind, state.field.validity && state.field.validity.badInput)) {
            refuse(state, row, columnId, texts.date || texts.error || '', direction);

            return;
        }

        if (sameValue(state.kind, state.cell.dataset.wsWtValue || '', value)) {
            close(state, direction === 0);

            if (direction) {
                goTo(row, columnId, direction);
            }

            return;
        }

        state.busy = true;
        state.cell.setAttribute('aria-busy', 'true');
        state.field.readOnly = true;
        say(texts.saving);

        var before = parseInt(row.dataset.wsWtRevision, 10) || 0;

        pending = post(row, state, value).then(function (answer) {
            if (answer.error !== 'no_answer') {
                return answer;
            }

            // No answer: asked once more by itself after a moment.
            state.unanswered = value;

            return new Promise(function (resolve) {
                window.setTimeout(resolve, 1500);
            }).then(function () {
                return post(row, state, value);
            });
        }).then(function (answer) {
            state.busy = false;
            state.cell.removeAttribute('aria-busy');
            state.field.readOnly = false;

            // The save whose answer was lost had been stored: the change
            // the row is refused for is this one.
            if ((answer.error === 'changed_meanwhile') && (state.unanswered === value) && ownChange(state.kind, before, answer.revision, storedIn(answer, columnId), value)) {
                answer.ok = true;
            }

            if (answer.ok || answer.error === 'changed_meanwhile') {
                // Saved, or somebody changed the row meanwhile: the row as
                // it is now, the field gone.
                if (editing === state) {
                    editing = null;
                }

                dropPick(state);
                redraw(row, answer, null);

                var cell = row.querySelector('td[data-ws-wt-col="' + columnId + '"]');

                // Refused, or saved rounded to the column's decimals.
                if ((!answer.ok || answer.rounded) && cell) {
                    var note = document.createElement('div');
                    note.className = 'ws-wt-cell-note small ' + (answer.ok ? 'fg-secondary' : 'fg-danger');
                    note.textContent = answer.message || '';
                    cell.appendChild(note);
                }

                say(answer.ok && !answer.rounded ? texts.saved : answer.message);

                if (answer.ok && direction) {
                    goTo(row, columnId, direction);
                } else if (cell && direction !== null) {
                    cell.focus();
                }

                return !!answer.ok;
            }

            // Refused: the typed value stays in its field, the reason
            // under it.
            state.refused = value;
            refuse(state, row, columnId, answer.message || texts.error || '', direction);

            return false;
        });
    }

    // A refusal under the field, which stays open with what was typed.
    function refuse(state, row, columnId, text, direction) {
        var message = state.cell.querySelector('.ws-wt-cell-note');

        if (!message) {
            message = document.createElement('div');
            message.className = 'ws-wt-cell-note invalid-feedback d-block';
            message.id = 'ws-wt-cell-note-' + row.dataset.wsWtRow + '-' + columnId;
            state.cell.appendChild(message);
        }

        message.textContent = text;
        state.field.classList.add('is-invalid');
        state.field.setAttribute('aria-invalid', 'true');
        state.field.setAttribute('aria-describedby', message.id + ' ' + keys.id);
        say(text);

        if (editing !== state) {
            editing = state;
        }

        // Left by the pointer: the focus stays where it went.
        if (direction !== null) {
            state.field.focus();
        }
    }

    // The field's keys: Enter saves, Escape gives it up, Tab moves on.
    grid.addEventListener('keydown', function (e) {
        var state = editing;

        if (!state || state.box || e.target !== state.field) {
            return;
        }

        if (e.key === 'Enter') {
            e.preventDefault();
            finish(state, 0);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();

            if (!state.busy) {
                close(state, true);
            }
        } else if (e.key === 'Tab') {
            e.preventDefault();
            finish(state, e.shiftKey ? -1 : 1);
        }
    });

    // A field left for anything outside its cell is saved.
    grid.addEventListener('focusout', function (e) {
        var state = editing;

        if (!state || state.box || e.target !== state.field || (e.relatedTarget && state.cell.contains(e.relatedTarget))) {
            return;
        }

        finish(state, null);
    });

    // A cell's keys: Enter or F2 turns it into its field (or opens the row
    // drawer for a cell the grid does not change); the arrows move.
    grid.addEventListener('keydown', function (e) {
        var cell = e.target.closest ? e.target.closest('td[data-ws-wt-col]') : null;

        if (!cell || e.target !== cell) {
            return;
        }

        var row = cell.closest('tr');

        if (e.key === 'Enter' || e.key === 'F2') {
            e.preventDefault();

            if (cell.dataset.wsWtEdit) {
                startEdit(cell);
            } else {
                openRow(row);
            }

            return;
        }

        var target = null;

        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
            var cells = Array.prototype.slice.call(row.querySelectorAll('td[data-ws-wt-col]'));
            target = cells[cells.indexOf(cell) + (e.key === 'ArrowLeft' ? -1 : 1)] || null;
        } else if (e.key === 'ArrowUp' || e.key === 'ArrowDown') {
            var other = (e.key === 'ArrowUp') ? row.previousElementSibling : row.nextElementSibling;
            target = other ? other.querySelector('td[data-ws-wt-col="' + cell.dataset.wsWtCol + '"]') : null;
        }

        if (target) {
            e.preventDefault();
            target.focus();
        }
    });

    // From the grid's box or a row's number, an arrow goes into the cells.
    grid.addEventListener('keydown', function (e) {
        if (!/^Arrow(Down|Right)$/.test(e.key) || (e.target !== grid && !e.target.matches('a.ws-wt-open'))) {
            return;
        }

        var from = (e.target === grid) ? grid.querySelector('tbody tr') : e.target.closest('tr');
        var first = from ? from.querySelector('td[data-ws-wt-col]') : null;

        if (first) {
            e.preventDefault();
            first.focus();
        }
    });

    // A click on a row opens it in the row drawer. On a cell the grid
    // changes it waits for a second click, which turns the cell into its
    // field instead. A link or button of the row, a field, or a click that
    // ends a text selection keeps its own meaning.
    function editableTarget(e) {
        var cell = e.target.closest('td[data-ws-wt-edit]');

        return (cell && cell.closest('tr[data-ws-wt-open]') && !e.target.closest('a, button, input, select, textarea, label')) ? cell : null;
    }

    // A double click on such a cell selects no word of it.
    grid.addEventListener('mousedown', function (e) {
        if (e.detail >= 2 && editableTarget(e)) {
            e.preventDefault();
        }
    });

    grid.addEventListener('click', function (e) {
        var row = e.target.closest('tr[data-ws-wt-open]');

        if (!row || e.target.closest('a, button, input, select, textarea, label, .ws-wt-handle')) {
            return;
        }

        var cell = editableTarget(e);

        if (cell && e.detail >= 2) {
            window.clearTimeout(openTimer);
            startEdit(cell);

            return;
        }

        if (window.getSelection && String(window.getSelection()) !== '') {
            return;
        }

        if (cell) {
            window.clearTimeout(openTimer);
            cell.focus();
            openTimer = window.setTimeout(function () { openRow(row); }, 400);

            return;
        }

        openRow(row);
    });
})();

// The page's drawers (a row, New row, the columns) are posted by their own
// button: their cross, Escape or a press beside them asks before it drops a
// typed text.
(function () {
    if (!window.pgFormKeeper || !window.pgUI) {
        return;
    }

    document.querySelectorAll('dialog.ws-wt-drawer').forEach(function (node) {
        window.pgFormKeeper.guardWindow(node, { ui: window.pgUI.drawer });
    });
})();
