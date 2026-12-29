/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's search window (window.pgSearchWindow): a dialog with one
 * field, optional rows of filters and a list of found lines in groups. The
 * arrow keys move through the lines, Enter opens the active one, Esc closes.
 * It knows nothing of what is searched: its caller hands in the source, the
 * filters and what a choice does.
 *
 *   var box = pgSearchWindow({
 *     id: 'ws-palette',            the dialog's id, also of its list and lines
 *     text: function (key, n),     its words: label, placeholder, hint,
 *                                  nothing, count (n lines), failed, waiting
 *     delay: 300,                  ms between the last key and the search
 *     refuse: function (typed),    why these words are not searched, or ''
 *     before: function (),         the answer shown while the field is empty
 *     source: function (typed),    a Promise of the answer; null asks nothing
 *     filters: function (),        [{look: 'segment' | 'chips', value,
 *                                  options: [{key, label, icon, off}],
 *                                  pick: function (key)}]
 *     face: function (item),       a node in place of the icon, or null
 *     side: function (item),       a node at the line's end, or null
 *     choose: function (item, how) runs a choice; how.shift is Shift+Enter
 *   });
 *   box.open({query}); box.close(after); box.isOpen(); box.query(typed)
 *
 * An answer is {query, marks, note, empty, plain, later, groups: [{title, icon, count,
 * action: {label, run}, more: {label, load}, items: [{title, sub, icon,
 * date, overdue, done, …}]}]}: note stands above the groups, empty replaces
 * the "nothing" words, marks is the list of words marked in the lines where
 * the source looked for more than query as one phrase, plain leaves the words unmarked, count false leaves a
 * group's number out. unwatched on an item keeps its words from a watched screen (data-pg-secret). more draws a last line under the group; load() gives a
 * Promise of {items, more}, the lines that follow and the next such line, or
 * none. later is a Promise of further groups, drawn under the others when
 * they come and left out when they fail. choose() gets the item as it came; the function it returns runs once
 * the window has closed, nothing returned keeps the window open.
 *
 * What the source sends is written with textContent, the found words marked
 * with <mark> nodes built here. A source that fails rejects with the
 * server's answer or an Error carrying its message (pgPanelSearchFailText()
 * of backend.src.js reads it). pgSearchWindow.pure holds the helpers without
 * the DOM (tests/search_window_js_test.php runs them in Node).
 *
 * Part of the bundles that list it under includes/asset_lists/js/; after
 * editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    if (root.pgSearchWindow) {
        return;
    }

    // How long an answer may take before the waiting sign shows, so a quick
    // one does not make it blink.
    var SIGN_DELAY = 200;

    // ── Pure helpers ──

    // A letter with the marks written after it (i + U+0307, s + U+0327).
    var LETTERS = /[\s\S][\u0300-\u036f]*/g;

    var ACCENTS = /[\u0300-\u036f]/g;

    // The text folded by the panel's rule (pgFoldTR()) and its accents off,
    // as the database compares it ("cafe" finds "café"), and for each folded
    // character where its letter starts and ends in the text itself: the
    // fold may be shorter (a letter written as two) and still say where to
    // put a mark.
    function fold(text) {
        var out = { text: '', from: [], to: [] };
        var at = 0;

        (String(text).match(LETTERS) || []).forEach(function (letter) {
            var folded = root.pgFoldTR(letter.normalize('NFC')).normalize('NFD').replace(ACCENTS, '').normalize('NFC');

            for (var i = 0; i < folded.length; i++) {
                out.from.push(at);
                out.to.push(at + letter.length);
            }

            out.text += folded;
            at += letter.length;
        });

        return out;
    }

    // Where the words stand in the text: [[start, end], …], end not included.
    // query: what was typed as one phrase, or a list of the words and
    // phrases a source looked for, whose places join where they meet.
    function marks(text, query) {
        var hay = fold(text);
        var found = [];
        var out = [];

        (Array.isArray(query) ? query : [query]).forEach(function (words) {
            var needle = fold(String(words || '').trim()).text;
            var at = needle ? hay.text.indexOf(needle) : -1;

            while (at !== -1) {
                found.push([hay.from[at], hay.to[at + needle.length - 1]]);
                at = hay.text.indexOf(needle, at + needle.length);
            }
        });

        found.sort(function (a, b) { return a[0] - b[0]; }).forEach(function (place) {
            var last = out[out.length - 1];

            if (last && (place[0] < last[1])) {
                last[1] = Math.max(last[1], place[1]);
            } else {
                out.push(place);
            }
        });

        return out;
    }

    // ── Nodes ──

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }

        if ((text !== undefined) && (text !== null) && (text !== '')) {
            node.textContent = String(text);
        }

        return node;
    }

    function icon(name, extra) {
        var node = el('i', 'bi ' + name + (extra ? ' ' + extra : ''));
        node.setAttribute('aria-hidden', 'true');

        return node;
    }

    function clear(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }

        return node;
    }

    // The text with every place the words are found wrapped in a <mark>, as
    // nodes: nothing the source sent is read as markup.
    function marked(text, query) {
        var box = document.createDocumentFragment();
        var source = String(text || '');
        var at = 0;

        marks(source, query).forEach(function (place) {
            if (place[0] > at) {
                box.appendChild(document.createTextNode(source.slice(at, place[0])));
            }

            box.appendChild(el('mark', 'pg-search-window-mark', source.slice(place[0], place[1])));
            at = place[1];
        });

        if (at < source.length) {
            box.appendChild(document.createTextNode(source.slice(at)));
        }

        return box;
    }

    function searchWindow(options) {
        var ui = null;
        var state = {
            open: false,
            // The lines on the screen: {data, node}, or {more, node} for the
            // line that reads further ones of the group it holds.
            items: [],
            // The answer they were drawn from.
            shown: null,
            active: -1,
            serial: 0,
            // The serial of the last search for words, which reading more of
            // a group does not move on.
            words: 0,
            timer: null,
            // The serial of the search whose answer is still awaited, 0 for
            // none, and the timer that shows the waiting sign for it.
            waiting: 0,
            sign: null,
            after: null,
            atEnd: false,
            // Whether the field has taken the focus since the window opened.
            focused: false
        };

        // ── The window ──

        function build() {
            if (ui) {
                return ui;
            }

            var label = options.text('label');
            var head = el('div', 'pg-search-window-head');

            ui = {};
            ui.node = el('dialog', 'dialog dialog-lg pg-search-window');
            ui.node.id = options.id;
            ui.node.setAttribute('aria-label', label);

            // The magnifier turns into a spinner while an answer is awaited.
            ui.glass = el('span', 'pg-search-window-glass');
            ui.glass.appendChild(icon('bi-search'));
            head.appendChild(ui.glass);

            ui.input = el('input', 'pg-search-window-input');
            ui.input.type = 'search';
            ui.input.autocomplete = 'off';
            ui.input.spellcheck = false;
            ui.input.placeholder = options.text('placeholder');
            ui.input.setAttribute('aria-label', label);
            ui.input.setAttribute('role', 'combobox');
            ui.input.setAttribute('aria-autocomplete', 'list');
            ui.input.setAttribute('aria-controls', options.id + '-list');
            ui.input.setAttribute('aria-expanded', 'true');
            head.appendChild(ui.input);
            head.appendChild(el('kbd', 'pg-search-window-esc', 'Esc'));
            ui.node.appendChild(head);

            ui.filters = el('div', 'pg-search-window-filters');
            ui.node.appendChild(ui.filters);

            ui.list = el('div', 'pg-search-window-list');
            ui.list.id = options.id + '-list';
            ui.list.setAttribute('role', 'listbox');
            ui.list.setAttribute('aria-label', label);
            ui.node.appendChild(ui.list);

            ui.live = el('div', 'visually-hidden');
            ui.live.setAttribute('aria-live', 'polite');
            ui.node.appendChild(ui.live);

            ui.node.appendChild(el('div', 'pg-search-window-foot', options.text('hint')));
            document.body.appendChild(ui.node);

            ui.input.addEventListener('input', function () {
                clearTimeout(state.timer);
                state.timer = setTimeout(search, options.delay || 300);
            });

            ui.input.addEventListener('keydown', onKey);

            // Only a field the opening could not focus is focused here: letters
            // may already stand in the other, and a selection would have the
            // next key replace them.
            root.pgUI.dialog.on(ui.node, 'shown', function () {
                if (!state.focused) {
                    takeFocus();
                }
            });

            root.pgUI.dialog.on(ui.node, 'hidden', function () {
                var after = state.after;

                state.open = false;
                state.after = null;

                if (after) {
                    after();
                }
            });

            return ui;
        }

        // ── Filters ──

        function drawFilters() {
            var rows = options.filters ? options.filters() : [];

            clear(ui.filters);
            ui.filters.classList.toggle('d-none', !rows.length);

            rows.forEach(function (row) {
                var segment = (row.look === 'segment');
                var box = el('div', segment ? 'pg-seg pg-search-window-scope' : 'pg-search-window-kinds');

                box.setAttribute('role', 'group');
                row.options.forEach(function (option) {
                    box.appendChild(filterButton(row, option, segment));
                });
                ui.filters.appendChild(box);
            });
        }

        function filterButton(row, option, segment) {
            var on = (row.value === option.key);
            var item = el('button', segment ? 'pg-seg-item' : 'pg-search-window-kind' + (on ? ' active' : ''));

            item.type = 'button';
            item.disabled = !!option.off;
            item.setAttribute('aria-pressed', on ? 'true' : 'false');

            if (option.icon) {
                item.appendChild(icon(option.icon, 'me-1'));
            }

            // The look's segment never wraps: a long name is cut inside its
            // label, and shown whole in the title.
            if (segment) {
                item.appendChild(el('span', 'text-truncate', option.label));
                item.title = option.label;
            } else {
                item.appendChild(document.createTextNode(option.label));
            }

            item.addEventListener('click', function () {
                row.pick(option.key);
                drawFilters();
                search();
                ui.input.focus();
            });

            return item;
        }

        // ── Searching ──

        function search() {
            var typed = ui.input.value.trim();
            var mine = state.words = ++state.serial;

            clearTimeout(state.timer);
            state.timer = null;
            waitOver();

            if (!typed) {
                draw(options.before ? options.before() : {}, true);
                return;
            }

            var refused = options.refuse ? options.refuse(typed) : '';

            if (refused) {
                showNote(refused);
                return;
            }

            var asked = options.source(typed);

            if (!asked) {
                return;
            }

            wait(asked, mine, function (data) {
                draw(data || {}, false);

                if (data && data.later) {
                    join(data, mine);
                }
            }, showFailed);
        }

        // The groups that came after the answer, under those on the screen:
        // the active line stays the one it was.
        function join(data, mine) {
            data.later.then(function (groups) {
                if ((mine === state.words) && groups.length) {
                    data.groups = data.groups.concat(groups);
                    redraw(data, state.active);
                }
            }).catch(function () {});
        }

        // Waits for the answer of the search numbered mine, under the
        // waiting sign when it is slow; a newer search drops it.
        function wait(asked, mine, done, failed) {
            state.waiting = mine;
            state.sign = setTimeout(showWaiting, SIGN_DELAY);

            asked.then(function (data) {
                if (mine === state.serial) {
                    waitOver();
                    done(data);
                }
            }).catch(function (error) {
                if (mine === state.serial) {
                    waitOver();
                    failed(error);
                }
            });
        }

        // The lines that follow in a group, added under it: the first new
        // one is active. When they do not come, the reason stands above the
        // line that asks for them, which stays active to ask again.
        function loadMore(group) {
            // An answer on its way belongs to the words in the field.
            if (state.waiting || state.timer) {
                return;
            }

            var data = state.shown;

            wait(group.more.load(), ++state.serial, function (answer) {
                var next = lineOf(group);

                group.items = group.items.concat((answer && answer.items) || []);
                group.more = (answer && answer.more) || null;
                group.failed = '';
                redraw(data, next);
            }, function (error) {
                group.failed = failText(error);
                redraw(data, lineOf(group));
            });
        }

        // The place of a group's "more" line among the lines.
        function lineOf(group) {
            return state.items.findIndex(function (entry) { return entry.more === group; });
        }

        // The same answer drawn again with that line active, the list left
        // where it was scrolled to.
        function redraw(data, active) {
            var top = ui.list.scrollTop;

            draw(data, false);
            ui.list.scrollTop = top;
            setActive(Math.min(active, state.items.length - 1));
        }

        // The lines of the words before stay under the sign; where there is
        // none, the list says that it searches.
        function showWaiting() {
            clear(ui.glass).appendChild(el('span', 'spinner-border spinner-border-sm'));
            ui.glass.firstChild.setAttribute('aria-hidden', 'true');
            ui.list.setAttribute('aria-busy', 'true');

            if (!state.items.length) {
                showNote(options.text('waiting'));
            }

            ui.live.textContent = options.text('waiting');
        }

        function waitOver() {
            clearTimeout(state.sign);
            state.sign = null;
            state.waiting = 0;

            if (ui.list.getAttribute('aria-busy')) {
                ui.list.removeAttribute('aria-busy');
                ui.live.textContent = '';
                clear(ui.glass).appendChild(icon('bi-search'));
            }
        }

        function wipe() {
            clear(ui.list);
            state.items = [];
            setActive(-1);
        }

        function showNote(text) {
            wipe();
            ui.live.textContent = '';

            return ui.list.appendChild(el('div', 'pg-search-window-empty', text));
        }

        // The server's own reason, else the caller's words. A request that
        // never arrived rejects with a TypeError in the browser's words,
        // which are not the panel's.
        function failText(error) {
            return root.pgPanelSearchFailText((error instanceof TypeError) ? null : error, options.text('failed'));
        }

        function alarm(note) {
            note.classList.add('fg-danger');
            note.setAttribute('role', 'alert');
        }

        function showFailed(error) {
            alarm(showNote(failText(error)));
        }

        // resting: the answer of the empty field, whose first line is not
        // active and is not counted aloud.
        function draw(data, resting) {
            var count = 0;
            var others = false;

            wipe();
            state.shown = data;

            if (data.note) {
                ui.list.appendChild(el('div', 'pg-search-window-note', data.note));
            }

            (data.groups || []).forEach(function (group) {
                if (!group.items || !group.items.length) {
                    return;
                }

                ui.list.appendChild(groupHead(group));
                group.items.forEach(function (item) {
                    addRow(item, data.plain ? '' : ((data.marks && data.marks.length) ? data.marks : data.query));
                    count++;
                });

                if (group.failed) {
                    alarm(ui.list.appendChild(el('div', 'pg-search-window-note', group.failed)));
                }

                if (group.more) {
                    others = others || (group.count !== false);
                    addMore(group);
                }
            });

            if (!count) {
                ui.list.appendChild(el('div', 'pg-search-window-empty', data.empty || options.text('nothing')));
            }

            if (resting) {
                ui.live.textContent = '';
                return;
            }

            ui.live.textContent = count ? options.text('count', count + (others ? '+' : '')) : options.text('nothing');
            setActive(count ? 0 : -1);
        }

        function groupHead(group) {
            var head = el('div', 'pg-search-window-group');

            head.appendChild(icon(group.icon || 'bi-dot', 'me-1'));
            head.appendChild(document.createTextNode(group.title));

            if (group.count !== false) {
                // With others behind "more" the number is not all there is.
                head.appendChild(el('span', 'pg-search-window-count', group.items.length + (group.more ? '+' : '')));
            }

            if (group.action) {
                var button = el('button', 'pg-button pg-button-ghost pg-button-sm ms-auto pg-search-window-action', group.action.label);

                button.type = 'button';
                button.addEventListener('click', function () {
                    group.action.run();
                    search();
                    ui.input.focus();
                });
                head.appendChild(button);
            }

            return head;
        }

        function addRow(item, query) {
            var row = el('div', 'pg-search-window-item' + (item.done ? ' pg-search-window-done' : ''));
            var face = options.face ? options.face(item) : null;
            var side = options.side ? options.side(item) : null;

            if (!face) {
                face = el('span', 'pg-search-window-icon');
                face.appendChild(icon(item.icon || 'bi-dot'));
            }

            row.appendChild(face);
            // Words an assistant that watches the screen is not told.
            if (item.unwatched) {
                row.setAttribute('data-pg-secret', '');
            }

            var main = el('div', 'pg-search-window-main');
            var title = el('div', 'pg-search-window-title');
            title.appendChild(marked(item.title, query));
            main.appendChild(title);

            if (item.sub) {
                var sub = el('div', 'pg-search-window-sub');
                sub.appendChild(marked(item.sub, query));
                main.appendChild(sub);
            }

            row.appendChild(main);

            if (item.date) {
                row.appendChild(el('span', 'pg-search-window-date' + (item.overdue ? ' fg-danger' : ''), item.date));
            }

            if (side) {
                row.appendChild(side);
            }

            addLine(row, { data: item, node: row });
        }

        function addMore(group) {
            var row = el('div', 'pg-search-window-item pg-search-window-more');
            var sign = row.appendChild(el('span', 'pg-search-window-icon'));

            sign.appendChild(icon('bi-chevron-down'));
            row.appendChild(el('div', 'pg-search-window-main', group.more.label));
            // The window stays open after a press: the field keeps the focus, so
            // the arrows and the next words still reach it.
            row.addEventListener('mousedown', function (event) { event.preventDefault(); });
            addLine(row, { more: group, node: row });
        }

        // A line the arrow keys, the pointer and Enter reach.
        function addLine(row, entry) {
            var index = state.items.length;

            row.id = options.id + '-opt-' + index;
            row.setAttribute('role', 'option');
            row.setAttribute('aria-selected', 'false');

            row.addEventListener('mousemove', function () {
                if (state.active !== index) {
                    setActive(index);
                }
            });

            row.addEventListener('click', function () {
                choose(index, false);
            });

            state.items.push(entry);
            ui.list.appendChild(row);
        }

        // ── Keys and choices ──

        function setActive(index) {
            if (state.items[state.active]) {
                state.items[state.active].node.classList.remove('active');
                state.items[state.active].node.setAttribute('aria-selected', 'false');
            }

            state.active = index;

            if (state.items[index]) {
                var node = state.items[index].node;

                node.classList.add('active');
                node.setAttribute('aria-selected', 'true');
                ui.input.setAttribute('aria-activedescendant', node.id);

                if (node.scrollIntoView) {
                    node.scrollIntoView({ block: 'nearest' });
                }
            } else {
                ui.input.removeAttribute('aria-activedescendant');
            }
        }

        function onKey(event) {
            var count = state.items.length;

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();

                if (count) {
                    var step = (event.key === 'ArrowDown') ? 1 : -1;

                    // With no active line, up starts from the last one.
                    setActive((Math.max(state.active, (step > 0) ? -1 : 0) + step + count) % count);
                }

                return;
            }

            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();

                // Typed faster than the answer came: the search runs now,
                // and Enter waits for the next one. While the answer is on
                // its way the lines on the screen are those of the words
                // before, so Enter opens none of them.
                if (state.timer) {
                    search();
                    return;
                }

                if (state.waiting) {
                    return;
                }

                choose(state.active, event.shiftKey);
            }
        }

        function choose(index, shift) {
            var entry = state.items[index];

            if (entry && entry.more) {
                loadMore(entry.more);
                return;
            }

            var after = entry ? options.choose(entry.data, { shift: !!shift }) : null;

            if (after) {
                close(after);
            }
        }

        // ── Opening and closing ──

        // Words handed in keep the caret at their end, unselected, so the next
        // key adds to them; opened without, the field is selected and the next
        // key replaces the words of the last time.
        function takeFocus() {
            var end = ui.input.value.length;

            ui.input.focus();
            state.focused = (document.activeElement === ui.input);
            ui.input.setSelectionRange(state.atEnd ? end : 0, end);
        }

        // opening.query: the words to search for at once; without them the
        // field keeps its last ones.
        function open(opening) {
            var again = state.open;

            build();
            state.atEnd = !!(opening && (typeof opening.query === 'string'));

            if (state.atEnd) {
                ui.input.value = opening.query;
            }

            state.open = true;
            drawFilters();
            search();

            // Asked for once more while it is open, the window leaves the
            // caret where it stands.
            if (again) {
                return;
            }

            state.focused = false;
            root.pgUI.dialog.show(ui.node);

            // At once, not when the opening animation has ended: what is typed
            // meanwhile belongs in the field. The stylesheet keeps the field
            // visible in the dialog that is still hidden, or it could not take
            // the focus.
            if (!state.focused) {
                takeFocus();
            }
        }

        // after runs once the window has closed, at once when it is not open.
        function close(after) {
            if (!ui || !state.open) {
                if (after) {
                    after();
                }

                return;
            }

            state.after = after || null;
            root.pgUI.dialog.hide(ui.node);
        }

        return {
            open: open,
            close: close,
            isOpen: function () { return state.open; },
            // The words in the field; given some, they are searched for.
            query: function (typed) {
                if (ui && (typeof typed === 'string')) {
                    ui.input.value = typed;
                    search();
                    ui.input.focus();
                }

                return ui ? ui.input.value : '';
            }
        };
    }

    searchWindow.pure = { fold: fold, marks: marks };
    root.pgSearchWindow = searchWindow;
}(window));
