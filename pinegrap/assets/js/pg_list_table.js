/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's list table driver in the browser (window.PGListTable). A list
 * printed by pg_list_table_html() (includes/fn/list_table.php) comes alive
 * here: the next rows load as the list scrolls (or from "Show more"), a
 * heading click sorts without a reload, rows are selected as in the File
 * Manager (click, Ctrl/Cmd toggles, Shift a range, arrow keys), Ctrl+A
 * selects the whole list by its condition, and a selection that replaced
 * two or more rows can be undone for 10 seconds.
 *
 * The selection is kept by record id, never by the rows on screen, so
 * loading, sorting or searching does not drop it. PGListTable.Selection is
 * the pure model (no DOM; tests/list_table_js_test.php runs it in Node); its
 * payload() is what pg_list_table_selection_parse() reads.
 *
 * A screen listens to 'pg-list-table:selection' on the list's root element
 * (detail: count, payload) to enable its bulk actions, and may put them in
 * the bar's .pg-list-table-actions box. root.pgListTable is the driver.
 *
 * The bar's columns menu shows, hides and orders the columns, and its
 * details switch opens a panel with every column of the current row; both
 * choices are kept per user and list in localStorage
 * (pg.list.<user id>.<list>). Below 1024 px the panel is a sheet over the
 * list: it follows only the switch pressed on that page and opens once a
 * row is picked (detailsOpen()). A lazy column (a submitted form's answer)
 * starts hidden and its cells are read only while it is shown: the rows
 * request names the ones shown, and fillLazy() asks for the cells of rows
 * already on screen. A filter button
 * (data-pg-list-filter, PGListTable's bindFilters()) narrows the list by one
 * column: a list printed whole keeps the rows whose cell carries that
 * data-pg-filter value, a server list sends it with its parameters. Below
 * 768 px each row is drawn
 * as a card, every cell under its column's name (data-pg-label), a cell
 * with no value left out (data-pg-empty), and the page scrolls instead of
 * the rows' box: the observers that load rows and pictures watch the
 * window there (watchRoot()). Pictures
 * named by img[data-pg-thumb] load as they come into sight, six at a time.
 *
 * The bar's "Export this view to Excel" on a server list posts a hidden
 * form into a hidden frame (the list_table_export action): the shown
 * columns in their order, the parameters, search, sort and selection. A
 * list printed whole asks a ticket for the shown columns and the ids of
 * its rows in their shown order (list_table_export_ticket), then loads its
 * own address with pg_list_view_export=<ticket> into the frame, and the
 * screen sends the file. A file comes with the pg_download cookie, which
 * ends the wait; a refusal loads into the frame as JSON and is shown as the
 * list's other failures.
 *
 * Served minified as assets/js/pg_list_table.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var UNDO_MS = 10000;

    // A long press: how long the finger rests, and how far it may stray
    // before the touch is a scroll.
    var HOLD_MS = 500;
    var HOLD_SLIP = 8;

    // The line that names the long press shows this often in a browser.
    var HOLD_HINTS = 3;
    var HOLD_HINT_KEY = 'pg.list.hold_hint';

    function has(object, key) {
        return Object.prototype.hasOwnProperty.call(object, key);
    }

    function keys(object) {
        var list = [];

        for (var key in object) {
            if (has(object, key)) {
                list.push(key);
            }
        }

        return list;
    }

    // ------------------------------------------------------------------
    // The selection model.
    // ------------------------------------------------------------------

    /**
     * Either a set of ids, or the whole list by its condition less the
     * exceptions, as of a moment (Unix seconds) and up to the highest id
     * counted then, in a list that cannot say when a row was made.
     */
    function Selection() {
        this.all = false;
        this.ids = {};
        this.except = {};
        this.asOf = 0;
        this.upTo = 0;
        this.anchor = null;
    }

    Selection.prototype.has = function (id) {
        id = String(id);

        return this.all ? !has(this.except, id) : has(this.ids, id);
    };

    /** The rows selected, out of total rows of the condition. */
    Selection.prototype.count = function (total) {
        return this.all ? Math.max(0, total - keys(this.except).length) : keys(this.ids).length;
    };

    Selection.prototype.snapshot = function () {
        return {
            all: this.all,
            ids: keys(this.ids),
            except: keys(this.except),
            asOf: this.asOf,
            upTo: this.upTo,
            anchor: this.anchor
        };
    };

    Selection.prototype.restore = function (snapshot) {
        var self = this;

        this.all = !!snapshot.all;
        this.ids = {};
        this.except = {};
        this.asOf = snapshot.asOf || 0;
        this.upTo = snapshot.upTo || 0;
        this.anchor = (snapshot.anchor === undefined) ? null : snapshot.anchor;
        snapshot.ids.forEach(function (id) { self.ids[id] = true; });
        snapshot.except.forEach(function (id) { self.except[id] = true; });
    };

    /**
     * A change that replaces the selection: answers the selection before it
     * when that held two or more rows (it can be undone), else null.
     */
    Selection.prototype.replaced = function (total, change) {
        var before = (this.count(total) >= 2) ? this.snapshot() : null;

        change.call(this);

        return before;
    };

    Selection.prototype.clear = function () {
        this.all = false;
        this.ids = {};
        this.except = {};
        this.asOf = 0;
        this.upTo = 0;
        this.anchor = null;
    };

    /** A plain click: this row alone. */
    Selection.prototype.only = function (id) {
        this.clear();
        this.ids[String(id)] = true;
        this.anchor = String(id);
    };

    /** Ctrl/Cmd click: this row in or out; under Ctrl+A an exception. */
    Selection.prototype.toggle = function (id) {
        id = String(id);

        if (this.all) {
            if (has(this.except, id)) {
                delete this.except[id];
            } else {
                this.except[id] = true;
            }
        } else if (has(this.ids, id)) {
            delete this.ids[id];
        } else {
            this.ids[id] = true;
        }

        this.anchor = id;
    };

    /**
     * Shift click: the rows from the anchor to this one, in the order on
     * screen. additive (Ctrl+Shift) keeps what was selected besides.
     */
    Selection.prototype.range = function (order, id, additive) {
        id = String(id);

        var from = (this.anchor === null) ? -1 : order.indexOf(this.anchor);
        var to = order.indexOf(id);
        var anchor = this.anchor;

        if (to < 0) {
            return;
        }

        if (from < 0) {
            from = to;
            anchor = id;
        }

        if (!additive) {
            this.clear();
        }

        for (var i = Math.min(from, to); i <= Math.max(from, to); i++) {
            if (this.all) {
                delete this.except[order[i]];
            } else {
                this.ids[order[i]] = true;
            }
        }

        this.anchor = anchor;
    };

    /**
     * Ctrl+A: every row of the condition as it was counted, at a moment
     * (Unix seconds) and up to an id (0 when the list has a creation time).
     */
    Selection.prototype.selectAll = function (moment, upTo) {
        this.clear();
        this.all = true;
        this.asOf = Math.floor(moment);
        this.upTo = upTo || 0;
    };

    /**
     * Ctrl+A in a list printed whole: the rows the search shows, by id (the
     * server has no condition to resolve for such a list).
     */
    Selection.prototype.selectIds = function (ids) {
        var self = this;

        this.clear();
        ids.forEach(function (id) { self.ids[String(id)] = true; });
    };

    /**
     * What a bulk action sends: the ids, or the condition with its
     * exceptions and moment (pg_list_table_selection_parse()).
     */
    Selection.prototype.payload = function (condition) {
        if (!this.all) {
            return { ids: keys(this.ids) };
        }

        var payload = { condition: condition, except: keys(this.except), as_of: this.asOf };

        if (this.upTo > 0) {
            payload.up_to = this.upTo;
        }

        return payload;
    };

    // ------------------------------------------------------------------
    // Pure helpers.
    // ------------------------------------------------------------------

    /**
     * The seconds the server's clock runs ahead of the browser's, from the
     * time the server printed the list (data-pg-list-now); 0 without one.
     * A whole-list selection is a moment on the server's clock: the rows
     * created after it are left out.
     */
    function clockOffset(serverSeconds, localSeconds) {
        serverSeconds = Number(serverSeconds);

        return (isFinite(serverSeconds) && (serverSeconds > 0)) ? serverSeconds - Number(localSeconds) : 0;
    }

    /**
     * Two sort values of a list printed whole: numbers as numbers, the rest
     * by the collator (the page's language, so Turkish letters sort in their
     * place); an empty value comes first, as NULL does in MySQL.
     */
    function compareSortValues(a, b, collator) {
        var number = /^-?\d+(\.\d+)?$/;

        a = String(a);
        b = String(b);

        if ((a === '') || (b === '')) {
            return (a === b) ? 0 : ((a === '') ? -1 : 1);
        }

        if (number.test(a) && number.test(b)) {
            return parseFloat(a) - parseFloat(b);
        }

        return collator.compare(a, b);
    }

    /**
     * The ids of rows ({id, values: key => sort value}) in the order of the
     * sort levels; rows that tie keep their order.
     */
    function sortRows(rows, levels, collator) {
        return rows.map(function (row, index) {
            return { row: row, index: index };
        }).sort(function (a, b) {
            for (var i = 0; i < levels.length; i++) {
                var result = compareSortValues(a.row.values[levels[i].sort] || '', b.row.values[levels[i].sort] || '', collator);

                if (result !== 0) {
                    return (levels[i].order === 'desc') ? -result : result;
                }
            }

            return a.index - b.index;
        }).map(function (item) {
            return String(item.row.id);
        });
    }

    /** A text with '%n' written as the number. */
    function text(template, number) {
        return String(template || '').replace('%n', String(number));
    }

    /**
     * The sort levels after a heading click: a plain click sorts by the
     * column alone, turning it when it already leads alone; Shift adds it
     * as the next level or turns it (pg_list_sort_toggle()'s rule).
     */
    function sortAfterClick(levels, key, add) {
        var i;

        if (!add) {
            if ((levels.length >= 1) && (levels[0].sort === key)) {
                return [{ sort: key, order: (levels[0].order === 'asc') ? 'desc' : 'asc' }];
            }

            return [{ sort: key, order: 'asc' }];
        }

        levels = levels.map(function (level) { return { sort: level.sort, order: level.order }; });

        for (i = 0; i < levels.length; i++) {
            if (levels[i].sort === key) {
                if (levels[i].order === 'asc') {
                    levels[i].order = 'desc';
                } else if (levels.length > 1) {
                    levels.splice(i, 1);
                } else {
                    levels[i].order = 'asc';
                }

                return levels;
            }
        }

        levels.push({ sort: key, order: 'asc' });

        return levels;
    }

    function sortParse(value) {
        return String(value || '').split(',').filter(Boolean).map(function (pair) {
            var parts = pair.split(':');

            return { sort: decodeURIComponent(parts[0]), order: (parts[1] === 'desc') ? 'desc' : 'asc' };
        });
    }

    function sortValue(levels) {
        return levels.map(function (level) { return encodeURIComponent(level.sort) + ':' + level.order; }).join(',');
    }

    /**
     * The levels after a sort menu action, without Shift: 'reverse' turns
     * level at, 'remove' drops it (never the last one), 'add' puts key as the
     * next level in order (a key already sorted by is left where it is).
     */
    function sortEdit(levels, action, at, key, order) {
        levels = levels.map(function (level) { return { sort: level.sort, order: level.order }; });

        if ((action === 'reverse') && levels[at]) {
            levels[at].order = (levels[at].order === 'desc') ? 'asc' : 'desc';
        } else if ((action === 'remove') && levels[at] && (levels.length > 1)) {
            levels.splice(at, 1);
        } else if ((action === 'add') && key && !levels.some(function (level) { return level.sort === key; })) {
            levels.push({ sort: key, order: (order === 'desc') ? 'desc' : 'asc' });
        }

        return levels;
    }

    /**
     * What a sort mark on a heading shows: for each sorted column its place
     * (1, 2, ...) and direction. The place is shown only when there is more
     * than one level; the lead's direction is its aria-sort.
     */
    function sortMarks(levels) {
        var marks = {};

        levels.forEach(function (level, index) {
            marks[level.sort] = { level: index + 1, order: level.order, numbered: levels.length > 1 };
        });

        return marks;
    }

    /**
     * Whether the select all button stands as "Deselect all": the whole
     * condition is selected, or every row a list printed whole shows (shown,
     * its ids; null for a server list, whose loaded rows are not all of it).
     */
    function allSelected(selection, shown) {
        if (selection.all) {
            return true;
        }

        return !!shown && (shown.length > 0) && shown.every(function (id) { return selection.has(id); });
    }

    /**
     * The number beside the screen's title. A list printed a page at a time
     * counts the rows outside its page (outside) too, until a search or a
     * filter leaves fewer rows (count) than are printed.
     */
    function headTotal(count, printed, outside) {
        return (outside && (count === printed)) ? count + outside : count;
    }

    /**
     * What the paper says of a list that goes on past its loaded rows (more):
     * how many it holds of how many. total: null while nobody knows it, and
     * then, or when it is no higher than the rows held, that the list goes on.
     */
    function paperWords(held, total, more, texts) {
        var number = function (value) { return value.toLocaleString(document.documentElement.lang || undefined); };

        if (!more) {
            return '';
        }

        return ((total === null) || (total <= held)) ? text(texts.paperMore, number(held)) : text(texts.paper, number(held)).replace('%t', number(total));
    }

    // ------------------------------------------------------------------
    // Column preferences: order, shown or hidden, the details panel. Kept
    // in the browser per user and list (localStorage), never on the
    // server. Pure: a state object in, a new one out.
    // ------------------------------------------------------------------

    /** The localStorage key of a user's preferences for a list. */
    function prefsKey(user, list) {
        return 'pg.list.' + String(user || 0) + '.' + String(list || '');
    }

    /** A stored value read back as a state: order, hidden, details. */
    function prefsClean(value) {
        var state = { order: [], hidden: {}, details: false };

        if (!value || (typeof value !== 'object')) {
            return state;
        }

        if (Array.isArray(value.order)) {
            state.order = value.order.filter(function (key) { return typeof key === 'string'; });
        }

        if (value.hidden && (typeof value.hidden === 'object')) {
            keys(value.hidden).forEach(function (key) {
                if (typeof value.hidden[key] === 'boolean') {
                    state.hidden[key] = value.hidden[key];
                }
            });
        }

        state.details = (value.details === true);

        return state;
    }

    /**
     * The columns as the user sees them: the stored order for the keys the
     * list still has, then its new columns where the model puts them; each
     * hidden as stored, else as the model says. The first column (the
     * record's name) always leads and never hides, nor does a column that
     * is not hideable.
     */
    function columnsView(columns, state) {
        var byKey = {};
        var order = [];
        var first = columns.length ? columns[0].key : null;

        columns.forEach(function (column) {
            byKey[column.key] = column;
        });

        state.order.forEach(function (key) {
            if (has(byKey, key) && (key !== first) && (order.indexOf(key) < 0)) {
                order.push(key);
            }
        });

        columns.forEach(function (column, index) {
            if ((index > 0) && (order.indexOf(column.key) < 0)) {
                // A column the stored order does not know goes after the
                // column the model puts before it.
                var before = columns[index - 1].key;
                var at = order.indexOf(before);

                order.splice((at < 0) ? 0 : at + 1, 0, column.key);
            }
        });

        if (first !== null) {
            order.unshift(first);
        }

        return order.map(function (key) {
            var column = byKey[key];
            var copy = {};

            for (var name in column) {
                if (has(column, name)) {
                    copy[name] = column[name];
                }
            }

            copy.hidden = (key !== first) && (column.hideable !== false)
                && (has(state.hidden, key) ? state.hidden[key] : !!column.hidden);

            return copy;
        });
    }

    /** A column shown or hidden (one that cannot hide is left as it is). */
    function columnsToggle(columns, state, key) {
        var next = prefsClean(state);
        var view = columnsView(columns, next);

        view.forEach(function (column, index) {
            if ((column.key === key) && (index > 0) && (column.hideable !== false)) {
                next.hidden[key] = !column.hidden;
            }
        });

        return next;
    }

    /**
     * A column moved by delta places; the first column stays first. A stored
     * column the list does not have now (another form's answer) keeps its
     * place behind the column it followed.
     */
    function columnsMove(columns, state, key, delta) {
        var next = prefsClean(state);
        var order = columnsView(columns, next).map(function (column) { return column.key; });
        var from = order.indexOf(key);
        var to = from + delta;

        if ((from > 0) && (to > 0) && (to < order.length)) {
            order.splice(from, 1);
            order.splice(to, 0, key);
        }

        var kept = order.slice(1);

        next.order.forEach(function (stored, index) {
            if (kept.indexOf(stored) < 0) {
                kept.splice(index ? kept.indexOf(next.order[index - 1]) + 1 : 0, 0, stored);
            }
        });

        next.order = kept;

        return next;
    }

    /**
     * The keys of the shown columns whose cells the server reads only on
     * request (lazy), as the rows request names them.
     */
    function lazyShown(columns) {
        return columns.filter(function (column) {
            return column.lazy && !column.hidden;
        }).map(function (column) {
            return column.key;
        });
    }

    // ------------------------------------------------------------------
    // Several rows by touch: a finger has no Ctrl key.
    // ------------------------------------------------------------------

    /**
     * What a tap does: a finger adds or takes out its row while a long
     * press has begun a multi-selection, any other plain click picks its
     * row alone.
     */
    function tapToggles(pointer, holding) {
        return (pointer === 'touch') && !!holding;
    }

    /** Whether a finger moved so far that its touch is a scroll. */
    function holdSlipped(from, x, y) {
        return (Math.abs(x - from.x) > HOLD_SLIP) || (Math.abs(y - from.y) > HOLD_SLIP);
    }

    /**
     * Whether a tap is told of the long press: a finger outside a
     * multi-selection that leaves its one selected row for another, not yet
     * told on this page and fewer than HOLD_HINTS times in this browser.
     */
    function holdHintDue(pointer, selection, id, told, shown) {
        return (pointer === 'touch') && !told && !selection.all && (keys(selection.ids).length === 1)
            && !selection.has(id) && ((parseInt(shown, 10) || 0) < HOLD_HINTS);
    }

    /**
     * The details panel's sections, one rule for every list: the first
     * column (the record's name) as the title, then the row's buttons, the
     * pictures, a label/value line per other column, and last the section a
     * cell's link loads (the SEO analysis); a column whose cell holds
     * nothing is left out. columns: in the user's order; hasValue(key):
     * whether the row's cell shows anything; loads(key): whether the cell
     * names a fragment for the panel (data-pg-details-load), the first one
     * taken.
     */
    function detailsSections(columns, hasValue, loads) {
        var sections = { title: null, actions: [], pictures: [], fields: [], load: null };

        columns.forEach(function (column, index) {
            if (index === 0) {
                sections.title = column.key;
            } else if (!hasValue(column.key)) {
                return;
            } else if ((sections.load === null) && loads && loads(column.key)) {
                sections.load = column.key;
            } else if (column.kind === 'image') {
                sections.pictures.push(column.key);
            } else if (column.kind === 'actions') {
                sections.actions.push(column.key);
            } else {
                sections.fields.push(column.key);
            }
        });

        return sections;
    }

    /**
     * Whether a cell shows only a dash (a list's mark for "none"), which the
     * details panel leaves out like an empty cell. A dash beside a picture,
     * an icon, a field or a link is a value.
     */
    function cellDash(cell) {
        return /^[-\u2013\u2014]$/.test((cell.textContent || '').trim()) && !cell.querySelector('img, svg, i, input, select, textarea, button, a[href]');
    }

    /**
     * The address of a fragment a row's cell names, asked for the stored
     * answer (read=stored): the panel asks with every row it shows, and
     * the SEO analysis would otherwise be recalculated for each row a walk
     * down the list passes. The fragment's own buttons ask afresh.
     */
    function storedUrl(url) {
        url = String(url || '');

        return /[?&]read=stored(&|$)/.test(url) ? url : url + ((url.indexOf('?') === -1) ? '?' : '&') + 'read=stored';
    }

    /** The classes that draw a Bootstrap button, replaced by the look's. */
    var BUTTON_DRAW = /^(btn|btn-(sm|lg|solid|outline|ghost|text|link|subtle)|theme-[a-z-]+|pg-button(-[a-z]+)?|pg-icon-button(-[a-z]+)?|is-deleting|m[setbxy]?-([0-9]|auto))$/;

    /**
     * A button's classes in the look: the drawing classes (btn, its sizes
     * and variants, theme-*, the look's own, an outer margin) go, the
     * hooks a screen's script reads stay, then look's classes follow.
     */
    function buttonLook(className, look) {
        return String(className || '').split(/\s+/).filter(function (name) {
            return name && !BUTTON_DRAW.test(name);
        }).concat(look).join(' ');
    }

    /**
     * A button's visible words: its text without the icons, badges and the
     * words only a screen reader hears.
     */
    function buttonWords(button) {
        var words = '';

        Array.prototype.forEach.call(button.childNodes, function (node) {
            if (node.nodeType === 3) {
                words += node.textContent;
            } else if ((node.nodeType === 1) && !node.matches('i, svg, img, .bi, .badge, .visually-hidden')) {
                words += node.textContent;
            }
        });

        return words.trim();
    }

    /**
     * The question a row's control asks (data-confirm-content), asked for
     * its copy in the details panel. The panel copies the cells' markup, so
     * the handler backend.src.js binds to the row's buttons at page load
     * never reaches a copy, and a Delete pressed there went out unasked. A
     * .no-submit control is asked by a handler on the document, which
     * reaches the copy as well.
     *
     * @param {Element} control the copy
     * @param {Event} event its click
     * @param {Object} host window: pgConfirmClick(), else confirm()
     * @return {boolean} true when the click goes on now
     */
    function detailsAsk(control, event, host) {
        var question = control.getAttribute('data-confirm-content') || '';

        if ((question === '') || control.classList.contains('no-submit')) {
            return true;
        }

        if (typeof host.pgConfirmClick === 'function') {
            return host.pgConfirmClick(control, event);
        }

        if (host.confirm(question)) {
            return true;
        }

        event.preventDefault();
        return false;
    }

    /** A button's name: its aria-label, else its tooltip or title. */
    function buttonName(button) {
        return button.getAttribute('aria-label') || button.getAttribute('data-bs-title') || button.getAttribute('data-bs-original-title') || button.getAttribute('title') || '';
    }

    /** The model's columns again; the details panel keeps its state. */
    function columnsReset(state) {
        return { order: [], hidden: {}, details: prefsClean(state).details };
    }

    /**
     * Whether the details panel shows. A wide window follows the kept
     * switch. Below 1024 px the panel is a sheet that covers the list, so
     * it follows only the switch pressed on this page (the kept one, which
     * a desktop may have left on, would cover the list on every load), and
     * opens once a row is picked: an empty sheet would hide the rows to
     * pick from.
     */
    function detailsOpen(kept, narrow, sheet, picked) {
        return narrow ? (!!sheet && !!picked) : !!kept;
    }

    /**
     * Where focus goes when the details panel closes: the card's "Details"
     * button that opened it while it is still on the page, else the bar's
     * Details switch.
     */
    function detailsReturn(trigger, detailsSwitch) {
        return (trigger && trigger.isConnected) ? trigger : detailsSwitch;
    }

    /**
     * Whether a cell shows anything: text, a picture, an icon, a field, a
     * button or a link. White space and an empty wrapper are nothing,
     * which CSS :empty cannot tell.
     */
    function cellShows(cell) {
        return !!((cell.textContent || '').trim() || cell.querySelector('img, svg, i, input, select, textarea, button, a[href]'));
    }

    /**
     * Whether a row's cell is marked empty (data-pg-empty), which leaves it
     * out of the phone card. The name (first) and the row's buttons always
     * show; a quick edit field is a value even when it is empty.
     */
    function cellEmpty(cell, first) {
        if (first || (cell.getAttribute('data-pg-col') === 'actions') || cell.pgQuick) {
            return false;
        }

        return !cellShows(cell);
    }

    /** How many columns a phone card shows after the record's name. */
    var CARD_COLUMNS = 4;

    /** Whether a column holds the row's buttons. */
    function actionsColumn(column) {
        return (column.kind === 'actions') || (column.key === 'actions');
    }

    /**
     * Whether the columns stand as the list itself puts them: the same
     * order, and none hidden that the list shows. A further column shown
     * moves and hides nothing. columns: columnsView()'s result; model: the
     * list's own columns.
     */
    function ownOrder(columns, model) {
        return (columns.length === model.length) && columns.every(function (column, index) {
            return (column.key === model[index].key) && (!column.hidden || !!model[index].hidden);
        });
    }

    /**
     * The columns a phone card (below 768 px) shows, as { key: true }: the
     * record's name, CARD_COLUMNS columns (a picture and the SEO score
     * count) and the row's buttons. The columns are the ones the list names
     * (card: true) while the user keeps the list's own order, never a hidden
     * one and with no other in a missing one's place; else, and for a list
     * that names none, the first shown ones in the user's order.
     * While quick edit is on, every shown column: a field off the card
     * could not be typed in. It reads the order and the hidden set only,
     * never a row's values, so every card of a list shows the same columns.
     * columns: columnsView()'s result; model: the list's own columns.
     */
    function cardColumns(columns, quick, model) {
        var on = {};
        var taken = 0;
        var named = !quick && !!model && ownOrder(columns, model) && columns.some(function (column) {
            return !!column.card;
        });

        columns.forEach(function (column, index) {
            if ((index === 0) || actionsColumn(column)) {
                on[column.key] = true;
            } else if (!column.hidden && (quick || ((taken < CARD_COLUMNS) && (!named || column.card)))) {
                on[column.key] = true;
                taken++;
            }
        });

        return on;
    }

    /**
     * Whether a card draws its "Details" button: the row has a value the
     * card does not show, a hidden column's too, as the details sheet lists
     * it. onCard: cardColumns()'s result; hasValue(key): whether the row's
     * cell shows anything.
     */
    function cardMore(columns, onCard, hasValue) {
        return columns.some(function (column) {
            return !onCard[column.key] && !actionsColumn(column) && hasValue(column.key);
        });
    }

    /**
     * The root of the observers that load rows and pictures: below 768 px
     * the page scrolls (null, the window), from 768 px the rows' box.
     */
    function watchRoot(phone, scroll) {
        return phone ? null : scroll;
    }

    /**
     * How far the rows' box has to scroll so that a focused part stands
     * clear of what sticks over the rows (the heading, the name column, the
     * buttons column): { x, y }, in px. item and clear are boxes with left,
     * right, top and bottom; clear is the part of the box nothing covers. A
     * part larger than the clear space keeps its place on that axis.
     */
    function coverShift(item, clear) {
        function axis(start, end, from, to) {
            if ((end - start) > (to - from)) {
                return 0;
            }

            return (start < from) ? start - from : ((end > to) ? end - to : 0);
        }

        return {
            x: axis(item.left, item.right, clear.left, clear.right),
            y: axis(item.top, item.bottom, clear.top, clear.bottom)
        };
    }

    /**
     * The top the frame's height is measured from (--pg-list-table-top), in
     * px. A list that starts in the first screen with at least half the
     * window left below it fills the window from where it starts, so the
     * whole screen fits. A list drawn below other content (cards, charts)
     * would get only the 16rem floor that way; it is measured from the
     * panel's sticky top bar instead, so once scrolled into view it fills
     * the window under that bar.
     *
     * @param {number} top     The list's offset from the document's top.
     * @param {number} view    The window's height.
     * @param {number} bar     The sticky top bar's height.
     */
    function fitTop(top, view, bar) {
        top = Math.max(0, Math.round(top));

        return view - top >= view / 2 ? top : Math.max(0, Math.round(bar));
    }

    // ------------------------------------------------------------------
    // The driver.
    // ------------------------------------------------------------------

    /**
     * The keys of the columns shown, in their shown order: what the export
     * writes (pg_list_view_export_columns() keeps the ones the list has).
     */
    function exportColumns(columns) {
        return columns.filter(function (column) {
            return !column.hidden;
        }).map(function (column) {
            return column.key;
        });
    }

    function readJson(element, name, fallback) {
        try {
            var value = JSON.parse(element.getAttribute(name) || '');

            return (value === null) ? fallback : value;
        } catch (e) {
            return fallback;
        }
    }

    function Driver(root) {
        this.root = root;
        this.name = root.getAttribute('data-pg-list-table');
        this.browser = root.getAttribute('data-pg-list-mode') === 'browser';
        this.printed = root.getAttribute('data-pg-list-printed') === '1';
        this.model = readJson(root, 'data-pg-list-columns', []);
        this.storeKey = prefsKey(root.getAttribute('data-pg-list-user'), root.getAttribute('data-pg-list-table'));
        this.prefs = prefsClean(this.readPrefs());
        this.columns = columnsView(this.model, this.prefs);
        this.current = null;
        // The fragment a row's cell names, loaded into the details: { id, key, box }.
        this.loaded = null;
        // The details sheet below 1024 px: pressed on this page, never kept.
        this.sheet = false;
        this.narrowQuery = (typeof window.matchMedia === 'function') ? window.matchMedia('(max-width: 1023.98px)') : null;
        this.phoneQuery = (typeof window.matchMedia === 'function') ? window.matchMedia('(max-width: 767.98px)') : null;
        this.rowsWatch = null;
        this.params = readJson(root, 'data-pg-list-params', {});
        this.texts = readJson(root, 'data-pg-list-texts', {});
        this.levels = sortParse(root.getAttribute('data-pg-list-sort'));
        this.next = root.getAttribute('data-pg-list-next') || null;
        this.total = parseInt(root.getAttribute('data-pg-list-total'), 10) || 0;
        // Rows drawn before they were counted: until the number comes there
        // is no count beside the title, no Select all and no export.
        this.uncounted = (root.getAttribute('data-pg-list-total') === '');
        // When the total was counted, on the server's clock, and the highest
        // id in it: what Select all stands for, however long the list is open.
        this.counted = Date.now() / 1000 + clockOffset(root.getAttribute('data-pg-list-now'), Date.now() / 1000);
        this.newest = parseInt(root.getAttribute('data-pg-list-newest'), 10) || 0;
        this.search = '';
        this.filters = {};
        this.widthHeld = false;
        this.loading = false;
        this.request = 0;
        this.filling = false;
        this.selection = new Selection();
        this.undo = null;
        this.undoTimer = 0;

        // The kind of the last pointer on the rows, the long press being
        // timed, and whether one has begun a multi-selection.
        this.pointer = '';
        this.press = null;
        this.held = false;
        this.holding = false;
        this.hinted = false;
        this.hintTimer = 0;

        this.scroll = root.querySelector('.pg-list-table-scroll');
        this.table = root.querySelector('table');
        this.tbody = this.table.tBodies[0];
        this.empty = root.querySelector('.pg-list-table-empty');
        this.foot = root.querySelector('.pg-list-table-foot');
        this.bar = root.querySelector('.pg-list-table-bar');
        this.count = root.querySelector('.pg-list-table-count');
        this.live = root.querySelector('[data-pg-list-live]');
        this.menu = root.querySelector('.pg-list-table-columns-menu');
        this.details = root.querySelector('.pg-list-table-details');
        this.detailsBody = root.querySelector('.pg-list-table-details-body');
        this.detailsSwitch = root.querySelector('.pg-list-table-details-switch');
        this.thumbs = { waiting: [], running: 0 };

        if (this.browser) {
            // A list printed a page at a time holds more than its rows.
            this.outside = Math.max(0, this.total - this.tbody.rows.length);
            this.total = this.tbody.rows.length;
            this.next = null;

            // The kept sort may name a column the server could not order
            // by: the browser sorts the printed rows once.
            if (this.levels.length) {
                this.sortHere();
            }
        }

        this.build();
        this.bind();
        this.applyColumns();
        this.fit();
        this.paint();
        this.markEmpty(this.tbody.rows);
        this.lookButtons(this.tbody, this.bar);
        this.watchQuestions(root.querySelector('.pg-list-table-actions'));
        this.watch();
        this.watchThumbs(this.tbody);
        this.watchPhone();
        this.countLater();

        root.pgListTable = this;

        var list = this;

        // The records picked, for a drag of one of their rows into a writing
        // box (workspace_ref_drag.js): the rows on the page in their order.
        // One the page does not hold is in the count alone.
        root.pgRefPicked = function (row) {
            var picked = list.selection;

            if (!picked.has(row.getAttribute('data-pg-id'))) {
                return null;
            }

            return {
                refs: Array.prototype.filter.call(list.tbody.rows, function (each) {
                    return each.hasAttribute('data-pg-ref') && picked.has(each.getAttribute('data-pg-id'));
                }).map(function (each) {
                    return {
                        token: each.getAttribute('data-pg-ref'),
                        label: each.getAttribute('data-pg-ref-label') || '',
                        icon: each.getAttribute('data-pg-ref-icon') || ''
                    };
                }),
                count: picked.count(list.total)
            };
        };

        // Quick edit mode (pg_list_table_edit.js, bundled after this file).
        if (this.quickInit) {
            this.quickInit();
        }

        this.fillLazy();
    }

    /**
     * The row buttons and the bar's bulk buttons in the look, one way for
     * every list: a button of an actions column is a small icon button, a
     * small ghost button when it shows words; a bulk button is a small
     * ghost button, a deleting one (theme-danger) in the rose text tone.
     * Its name (aria-label, tooltip), its hooks and a badge stay. scope:
     * the table body or a row; the bar once, when the list is built.
     */
    Driver.prototype.lookButtons = function (scope, bar) {
        var selector = this.model.filter(actionsColumn).map(function (column) {
            return 'td[data-pg-col="' + String(column.key).replace(/["\\]/g, '') + '"] .btn';
        }).join(', ');

        if (selector && scope && scope.querySelectorAll) {
            Array.prototype.forEach.call(scope.querySelectorAll(selector), function (button) {
                button.className = buttonLook(button.className, buttonWords(button) ? 'pg-button pg-button-ghost pg-button-sm' : 'pg-icon-button pg-icon-button-sm');
            });
        }

        if (bar) {
            Array.prototype.forEach.call(bar.querySelectorAll('.pg-list-table-actions .btn'), function (button) {
                button.className = buttonLook(button.className, 'pg-button pg-button-ghost pg-button-sm' + (button.classList.contains('theme-danger') ? ' is-deleting' : ''));
            });
        }
    };

    Driver.prototype.build = function () {
        var self = this;

        // A sortable heading's text becomes a button.
        Array.prototype.forEach.call(this.table.tHead.rows[0].cells, function (th) {
            if (th.getAttribute('data-pg-sortable') !== '1') {
                return;
            }

            var button = document.createElement('button');

            button.type = 'button';
            button.className = 'pg-list-table-sort';
            button.title = self.texts.sort || '';
            button.textContent = th.textContent;
            th.textContent = '';
            th.appendChild(button);
        });

        this.more = document.createElement('button');
        this.more.type = 'button';
        this.more.className = 'pg-button pg-button-quiet pg-button-sm pg-list-table-more';
        this.more.textContent = this.texts.more || '';

        this.status = document.createElement('p');
        this.status.className = 'pg-list-table-status';
        this.status.setAttribute('role', 'status');

        this.sentinel = document.createElement('div');
        this.sentinel.className = 'pg-list-table-sentinel';

        this.foot.appendChild(this.status);
        this.foot.appendChild(this.more);
        this.foot.appendChild(this.sentinel);

        var clear = document.createElement('button');

        clear.type = 'button';
        clear.className = 'pg-icon-button pg-icon-button-sm pg-list-table-clear';
        clear.setAttribute('aria-label', this.texts.clear || '');
        clear.title = this.texts.clear || '';
        clear.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        this.clearButton = clear;

        // Select all does what Ctrl+A does; it reads "Deselect all" while
        // everything is selected.
        this.allButton = document.createElement('button');
        this.allButton.type = 'button';
        this.allButton.className = 'pg-button pg-button-ghost pg-button-sm pg-list-table-all';
        this.allButton.setAttribute('aria-keyshortcuts', 'Control+A');

        // The undo of a replaced selection is a small offer of its own: the
        // count and the bulk actions go at once, it stays for 10 seconds.
        this.undoButton = document.createElement('button');
        this.undoButton.type = 'button';
        this.undoButton.className = 'pg-button pg-button-ghost pg-button-sm pg-list-table-undo';
        this.undoButton.innerHTML = '<i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>';
        this.undoButton.appendChild(document.createTextNode(this.texts.undo || ''));
        this.undoButton.hidden = true;

        // The line that names the long press stands where the undo does. On
        // a phone it breaks in two inside the bar's second row.
        this.hint = document.createElement('span');
        this.hint.className = 'pg-list-table-undo';
        this.hint.setAttribute('role', 'status');
        this.hint.style.cssText = 'flex:9 1 0%;min-width:0;font-size:.75rem;line-height:1.2';
        this.hint.hidden = true;

        var tools = this.bar.querySelector('.pg-list-table-tools');

        this.bar.insertBefore(clear, this.bar.firstChild);
        this.bar.insertBefore(this.allButton, tools);
        this.bar.insertBefore(this.undoButton, tools);
        this.bar.insertBefore(this.hint, tools);
        this.buildSortMenu(tools);
        this.markSort();

        Array.prototype.forEach.call(this.tbody.rows, function (row) {
            row.tabIndex = -1;
        });

        this.exportButton = this.bar.querySelector('.pg-list-table-export');
        this.exporting = false;

        if (this.exportButton) {
            this.exportButton.addEventListener('click', function () {
                self.exportView();
            });
        }
    };

    Driver.prototype.bind = function () {
        var self = this;

        this.table.tHead.addEventListener('click', function (event) {
            var button = event.target.closest('.pg-list-table-sort');

            if (button) {
                self.sortBy(button.parentNode.getAttribute('data-pg-col'), event.shiftKey);
            }
        });

        // Read as the print window opens: right whatever was loaded, searched
        // or taken away before.
        window.addEventListener('beforeprint', function () { self.paperNote(); });

        this.bindHold();

        this.tbody.addEventListener('click', function (event) {
            var row = event.target.closest('tr[data-pg-id]');
            var loader = row ? event.target.closest('[data-pg-details-load]') : null;

            // A cell's link that names a fragment opens it in the details
            // panel (the SEO score), not in a dialog of its own.
            if (loader) {
                event.preventDefault();
                self.detailsFrom(row, loader);
                return;
            }

            // A card's "Details" picks its row and opens the details sheet.
            if (row && event.target.closest('[data-pg-card-more]')) {
                self.pick(row, {});

                if (!self.detailsPressed()) {
                    self.setDetails(true);
                }

                // The sheet covers the card: focus goes into it and comes
                // back to this button when it closes.
                if (self.details && !self.details.hidden) {
                    self.cardTrigger = event.target.closest('button') || null;
                    self.details.querySelector('.pg-list-table-details-close').focus();
                }

                return;
            }

            // A link, button or field inside a row does its own job.
            if (!row || event.target.closest('a, button, input, select, textarea, label')) {
                return;
            }

            self.pick(row, event);
        });

        this.tbody.addEventListener('dblclick', function (event) {
            var row = event.target.closest('tr[data-pg-id]');

            // Two quick taps in a multi-selection are two picks.
            if (row && !self.holding && !event.target.closest('a, button, input, select, textarea')) {
                self.open(row);
            }
        });

        this.table.addEventListener('keydown', function (event) {
            self.key(event);
        });

        // The browser scrolls a focused part to the box's edge, under the
        // columns and the heading that stick there; the next frame clears it.
        this.table.addEventListener('focusin', function (event) {
            window.requestAnimationFrame(function () {
                self.uncover(event.target);
            });
        });

        this.more.addEventListener('click', function () {
            self.load();
        });

        this.clearButton.addEventListener('click', function () {
            self.replace(function () { this.clear(); });
        });

        this.allButton.addEventListener('click', function () {
            if (self.allSelected()) {
                self.replace(function () { this.clear(); });
            } else {
                self.selectAll();
            }
        });

        if (this.sortMenu) {
            this.sortMenu.addEventListener('click', function (event) {
                var target = event.target.closest('[data-pg-sort-action]');

                if (target) {
                    self.sortAction(target);
                }
            });
        }

        this.undoButton.addEventListener('click', function () {
            if (self.undo) {
                self.selection.restore(self.undo);
                self.dropUndo();
                self.paint();
            }
        });

        window.addEventListener('resize', function () {
            self.fit();
        });

        // Pictures and charts above the list can move it once they load.
        window.addEventListener('load', function () {
            self.fit();
        });

        // Crossing 1024 px swaps the panel beside the rows for the sheet.
        if (this.narrowQuery) {
            var crossed = function () { self.showDetails(); };

            if (typeof this.narrowQuery.addEventListener === 'function') {
                this.narrowQuery.addEventListener('change', crossed);
            } else if (typeof this.narrowQuery.addListener === 'function') {
                this.narrowQuery.addListener(crossed);
            }
        }

        if (this.menu) {
            this.menu.addEventListener('click', function (event) {
                var target = event.target.closest('[data-pg-col-action]');

                if (target) {
                    self.columnAction(target.getAttribute('data-pg-col-action'), target.getAttribute('data-pg-col'));
                }
            });
        }

        if (this.detailsSwitch) {
            this.detailsSwitch.addEventListener('click', function () {
                self.setDetails(!self.detailsPressed());
            });
            var closer = this.details.querySelector('.pg-list-table-details-close');
            var closeDetails = function () {
                var back = detailsReturn(self.cardTrigger, self.detailsSwitch);

                self.cardTrigger = null;
                self.setDetails(false);
                back.focus();
            };

            closer.addEventListener('click', closeDetails);

            // Escape closes the sheet below 1024 px, where it covers the list.
            this.details.addEventListener('keydown', function (event) {
                if ((event.key === 'Escape') && self.narrow() && !self.details.hidden) {
                    event.preventDefault();
                    closeDetails();
                }
            });
        }

        // The details follow the row the keyboard is on.
        this.tbody.addEventListener('focusin', function (event) {
            var row = event.target.closest('tr[data-pg-id]');

            if (row && (row.getAttribute('data-pg-id') !== self.current)) {
                self.current = row.getAttribute('data-pg-id');
                self.showDetails();
            }
        });
    };

    Driver.prototype.readPrefs = function () {
        try {
            return JSON.parse(window.localStorage.getItem(this.storeKey) || 'null');
        } catch (e) {
            return null;
        }
    };

    Driver.prototype.savePrefs = function () {
        try {
            window.localStorage.setItem(this.storeKey, JSON.stringify(this.prefs));
        } catch (e) {
            // Private mode or a full storage: the choice lasts for this page.
        }
    };

    /** A column menu item: show or hide, move, or reset. */
    Driver.prototype.columnAction = function (action, key) {
        if (action === 'toggle') {
            this.prefs = columnsToggle(this.model, this.prefs, key);
        } else if ((action === 'up') || (action === 'down')) {
            this.prefs = columnsMove(this.model, this.prefs, key, (action === 'up') ? -1 : 1);
        } else if (action === 'reset') {
            this.prefs = columnsReset(this.prefs);
        } else {
            return;
        }

        this.savePrefs();
        this.columns = columnsView(this.model, this.prefs);
        this.applyColumns();
        this.fillLazy();

        var again = this.menu.querySelector('[data-pg-col-action="' + action + '"][data-pg-col="' + (key || '') + '"]');

        if (again) {
            again.focus();
        }
    };

    /**
     * The columns' order and visibility on the headings and every row, a
     * phone card's label on each cell, and the menu drawn again.
     */
    Driver.prototype.applyColumns = function () {
        var self = this;
        var labels = {};

        this.model.forEach(function (column) {
            labels[column.key] = column.heading;
        });

        Array.prototype.forEach.call([this.table.tHead.rows[0]].concat(Array.prototype.slice.call(this.tbody.rows)), function (row) {
            self.arrange(row, labels);
        });

        this.markCard(this.tbody.rows);
        this.drawMenu();
        this.showDetails();
    };

    Driver.prototype.arrange = function (row, labels) {
        var cells = {};

        Array.prototype.forEach.call(row.cells, function (cell) {
            cells[cell.getAttribute('data-pg-col')] = cell;
        });

        this.columns.forEach(function (column) {
            var cell = cells[column.key];

            // A lazy column's cell that was never read: a waiting one while
            // the column is shown, none while it is hidden.
            if (column.lazy && row.parentNode && (row.parentNode.tagName === 'TBODY')) {
                if (!cell && !column.hidden) {
                    cell = waitingCell(column);
                } else if (cell && column.hidden && cell.hasAttribute('data-pg-wait')) {
                    row.removeChild(cell);
                    cell = null;
                }
            }

            if (cell) {
                cell.hidden = column.hidden;

                if (cell.tagName === 'TD') {
                    cell.setAttribute('data-pg-label', labels[column.key] || '');
                }

                row.appendChild(cell);
            }
        });
    };

    Driver.prototype.drawMenu = function () {
        if (!this.menu) {
            return;
        }

        var self = this;
        var last = this.columns.length - 1;
        var html = '';

        function esc(value) {
            var div = document.createElement('div');

            div.textContent = String(value);

            return div.innerHTML.replace(/"/g, '&quot;');
        }

        this.columns.forEach(function (column, index) {
            if (index === 0) {
                return;
            }

            var key = esc(column.key);
            var name = esc(column.heading);

            html += '<div class="pg-list-table-column">'
                + '<label class="pg-list-table-column-name"><input type="checkbox" class="check me-2" data-pg-col-action="toggle" data-pg-col="' + key + '"'
                + (column.hidden ? '' : ' checked') + ((column.hideable === false) ? ' disabled' : '') + '>' + name + '</label>'
                + '<button type="button" class="btn btn-sm btn-text theme-secondary" data-pg-col-action="up" data-pg-col="' + key + '"' + ((index <= 1) ? ' disabled' : '')
                + ' aria-label="' + esc(self.texts.up || '') + ': ' + name + '" title="' + esc(self.texts.up || '') + '"><i class="bi bi-arrow-up" aria-hidden="true"></i></button>'
                + '<button type="button" class="btn btn-sm btn-text theme-secondary" data-pg-col-action="down" data-pg-col="' + key + '"' + ((index >= last) ? ' disabled' : '')
                + ' aria-label="' + esc(self.texts.down || '') + ': ' + name + '" title="' + esc(self.texts.down || '') + '"><i class="bi bi-arrow-down" aria-hidden="true"></i></button>'
                + '</div>';
        });

        html += '<hr class="my-1"><button type="button" class="menu-item" data-pg-col-action="reset" data-pg-col=""><i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i>' + esc(this.texts.reset || '') + '</button>';

        this.menu.innerHTML = html;
    };

    /** Whether the window is below 1024 px, where the panel is a sheet. */
    Driver.prototype.narrow = function () {
        return !!(this.narrowQuery && this.narrowQuery.matches);
    };

    /** The details switch's state for the window's width. */
    Driver.prototype.detailsPressed = function () {
        return this.narrow() ? this.sheet : this.prefs.details;
    };

    /**
     * The details panel opened or closed: the choice kept on a wide window,
     * for this page only below 1024 px.
     */
    Driver.prototype.setDetails = function (open) {
        if (this.narrow()) {
            this.sheet = !!open;
        } else {
            this.prefs.details = !!open;
            this.savePrefs();
        }

        this.showDetails();
    };

    /**
     * The details panel: every column of the current row, hidden ones too,
     * in the order the user put them.
     */
    Driver.prototype.showDetails = function () {
        if (!this.details) {
            return;
        }

        var row = (this.current === null) ? null : this.tbody.querySelector('tr[data-pg-id="' + String(this.current).replace(/["\\]/g, '') + '"]');
        var open = detailsOpen(this.prefs.details, this.narrow(), this.sheet, !!row);

        this.details.hidden = !open;
        this.root.classList.toggle('pg-list-table-with-details', open);
        this.detailsSwitch.setAttribute('aria-pressed', this.detailsPressed() ? 'true' : 'false');

        if (!open) {
            return;
        }

        var body = this.detailsBody;

        // A fragment loaded for one row goes once another row is shown.
        if (this.loaded && (!row || (this.loaded.id !== row.getAttribute('data-pg-id')))) {
            this.loaded = null;
        }

        body.textContent = '';

        if (!row) {
            var empty = document.createElement('p');

            empty.className = 'fg-secondary m-0';
            empty.textContent = this.texts.pick || '';
            body.appendChild(empty);
            return;
        }

        // The cell's own markup, escaped by the server where it was built;
        // a quick edit field shows what the cell holds.
        var cells = {};
        var headings = {};

        this.columns.forEach(function (column) {
            cells[column.key] = row.querySelector('td[data-pg-col="' + column.key + '"]');
            headings[column.key] = column.heading;
        });

        var markup = function (key) {
            return (typeof cells[key].pgQuickHtml === 'string') ? cells[key].pgQuickHtml : cells[key].innerHTML;
        };
        var sections = detailsSections(this.columns.filter(function (column) { return !!cells[column.key]; }), function (key) {
            return cellShows(cells[key]) && !cellDash(cells[key]);
        }, function (key) {
            return !!cells[key].querySelector('[data-pg-details-load]');
        });
        var block = function (className, keys) {
            if (!keys.length) {
                return null;
            }

            var div = document.createElement('div');

            div.className = className;
            div.innerHTML = keys.map(markup).join('');
            body.appendChild(div);
            return div;
        };

        if (sections.title) {
            var title = document.createElement('h3');

            title.className = 'pg-list-table-details-title';
            title.innerHTML = markup(sections.title);
            body.appendChild(title);
        }

        // The row's buttons under the name, each with its icon and its name.
        var actions = block('pg-list-table-details-actions', sections.actions);

        if (actions) {
            Array.prototype.forEach.call(actions.querySelectorAll('.pg-icon-button, .pg-button, .btn'), function (button) {
                var name = buttonName(button);

                button.className = buttonLook(button.className, 'pg-button pg-button-sm');

                if (name && !buttonWords(button)) {
                    var label = document.createElement('span');

                    label.className = 'pg-btn-label';
                    label.textContent = name;
                    button.appendChild(label);
                }
            });

            Array.prototype.forEach.call(actions.querySelectorAll('[data-confirm-content]'), function (control) {
                control.addEventListener('click', function (event) {
                    detailsAsk(control, event, window);
                });
            });
        }

        block('pg-list-table-details-pictures', sections.pictures);

        if (sections.fields.length) {
            var list = document.createElement('dl');

            sections.fields.forEach(function (key) {
                var term = document.createElement('dt');
                var value = document.createElement('dd');

                term.textContent = headings[key];
                value.innerHTML = markup(key);
                list.appendChild(term);
                list.appendChild(value);
            });

            body.appendChild(list);
        }

        // The fragment a cell names (the SEO analysis) as the last section,
        // under the column's heading, loaded with the row.
        if (sections.load) {
            var section = document.createElement('section');
            var heading = document.createElement('div');
            var trigger = cells[sections.load].querySelector('[data-pg-details-load]');

            section.className = 'pg-list-table-details-load';
            heading.className = 'pg-group-label';
            heading.textContent = headings[sections.load];
            section.appendChild(heading);
            section.appendChild(this.detailsLoad(row, sections.load, storedUrl(trigger.getAttribute('data-pg-details-load'))));
            body.appendChild(section);
        }
    };

    /**
     * The box of the fragment a row's cell names (data-pg-details-load,
     * the SEO analysis): the one already asked for while the same row is
     * shown, else a new one, asked for at once. Only an answer that is ok
     * and not a followed redirect (the sign-in page) is put in; anything
     * else is a translated alert in the box. The event pg-details-loaded
     * tells the page that the shown row's fragment arrived.
     */
    Driver.prototype.detailsLoad = function (row, key, url) {
        var id = row.getAttribute('data-pg-id');
        var texts = this.texts;
        var self = this;

        if (this.loaded && (this.loaded.id === id) && (this.loaded.key === key)) {
            return this.loaded.box;
        }

        var box = document.createElement('div');

        box.className = 'pg-list-table-details-more';
        box.setAttribute('aria-busy', 'true');
        box.innerHTML = '<div class="text-center py-3"><span class="spinner-border spinner-border-sm fg-secondary" role="status"></span></div>';
        this.loaded = { id: id, key: key, box: box };

        var failed = function (error) {
            var alert = document.createElement('div');

            alert.className = 'alert theme-danger small mb-0';
            alert.setAttribute('role', 'alert');
            alert.textContent = (error && ((error.status === 401) || (error.status === 403) || error.redirected)) ? (texts.sessionExpired || '') : (texts.loadFailed || '');
            box.replaceChildren(alert);
            box.removeAttribute('aria-busy');
        };

        if (!window.fetch) {
            failed(null);
            return box;
        }

        window.fetch(url, { credentials: 'same-origin' })
            .then(function (response) {
                if (!response.ok || response.redirected) {
                    throw response;
                }
                return response.text();
            })
            .then(function (html) {
                box.innerHTML = html;
                box.removeAttribute('aria-busy');

                if (self.loaded && (self.loaded.box === box) && (typeof CustomEvent === 'function')) {
                    box.dispatchEvent(new CustomEvent('pg-details-loaded', { bubbles: true }));
                }
            })
            .catch(failed);

        return box;
    };

    /**
     * A cell's link with data-pg-details-load (the SEO score): the row is
     * selected and the details panel opens with its fragment, which is
     * brought into sight.
     */
    Driver.prototype.detailsFrom = function (row, trigger) {
        var cell = trigger.closest('td[data-pg-col]');

        if (!cell || !this.details) {
            return;
        }

        // Its label asked for this click and would lie over the next rows, or
        // over the sheet of a phone. A tap opens it only after the click: it
        // is hidden once more when it has had the time to open.
        if (window.pgUI && window.pgUI.tooltip) {
            window.pgUI.tooltip.hide(trigger);
            window.setTimeout(function () { window.pgUI.tooltip.hide(trigger); }, 300);
        }

        this.pick(row, {});

        if (this.detailsPressed()) {
            this.showDetails();
        } else {
            this.setDetails(true);
        }

        var box = this.detailsLoad(row, cell.getAttribute('data-pg-col'), storedUrl(trigger.getAttribute('data-pg-details-load')));

        if (typeof box.scrollIntoView === 'function') {
            box.scrollIntoView({ block: 'nearest' });
        }
    };

    /**
     * Thumbnails (img[data-pg-thumb]) load as they come into sight, at most
     * six at a time, so a long list of pictures does not hold up the rows.
     * A picture a list's cell draws for the panel's lazy loader
     * (img.lazy[data-src], e.g. pg_product_image_cell_content()) is taken
     * over: that loader watches the window, and these rows scroll in their
     * own box, so it loaded the first screen only and never a later batch.
     */
    Driver.prototype.watchThumbs = function (scope) {
        var self = this;

        if (scope.querySelectorAll) {
            Array.prototype.forEach.call(scope.querySelectorAll('img.lazy[data-src]'), function (img) {
                img.setAttribute('data-pg-thumb', img.getAttribute('data-src'));
                img.removeAttribute('data-src');
                img.classList.remove('lazy');
            });
        }

        var images = scope.querySelectorAll ? scope.querySelectorAll('img[data-pg-thumb]') : [];

        if (!images.length) {
            return;
        }

        if (!this.thumbWatch) {
            if (!('IntersectionObserver' in window)) {
                Array.prototype.forEach.call(images, function (img) { self.queueThumb(img); });
                return;
            }

            this.thumbWatch = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    if (entry.isIntersecting) {
                        self.thumbWatch.unobserve(entry.target);
                        self.queueThumb(entry.target);
                    }
                });
            }, { root: watchRoot(this.phone(), this.scroll), rootMargin: '200px 0px' });
        }

        Array.prototype.forEach.call(images, function (img) {
            self.thumbWatch.observe(img);
        });
    };

    Driver.prototype.queueThumb = function (img) {
        // A picture watched again after the width crossed 768 px may
        // already wait.
        if (!img.getAttribute('data-pg-thumb') || (this.thumbs.waiting.indexOf(img) !== -1)) {
            return;
        }

        this.thumbs.waiting.push(img);
        this.pumpThumbs();
    };

    Driver.prototype.pumpThumbs = function () {
        var self = this;

        while ((this.thumbs.running < 6) && this.thumbs.waiting.length) {
            var img = this.thumbs.waiting.shift();
            var src = img.getAttribute('data-pg-thumb');

            img.removeAttribute('data-pg-thumb');
            this.thumbs.running++;

            var done = function (event) {
                this.removeEventListener('load', done);
                this.removeEventListener('error', done);

                // A picture that cannot load shows the panel's broken
                // picture square (backend.src.js), not the loading mark.
                if ((event.type === 'error') && window.pgLazyFailedSrc && (this.src !== window.pgLazyFailedSrc)) {
                    this.src = window.pgLazyFailedSrc;
                    this.classList.add('pg-lazy-failed');
                }

                self.thumbs.running--;
                self.pumpThumbs();
            };

            img.addEventListener('load', done);
            img.addEventListener('error', done);
            img.src = src;
        }
    };

    /** Rows load when the end of the list comes into sight. */
    Driver.prototype.watch = function () {
        var self = this;

        if (!('IntersectionObserver' in window)) {
            return;
        }

        if (this.rowsWatch) {
            this.rowsWatch.disconnect();
        }

        this.rowsWatch = new IntersectionObserver(function (entries) {
            if (entries[0].isIntersecting && self.next && !self.loading && !self.failed) {
                self.load();
            }
        }, { root: watchRoot(this.phone(), this.scroll), rootMargin: '0px 0px 400px 0px' });
        this.rowsWatch.observe(this.sentinel);
    };

    /** Below 768 px the page scrolls, not the rows' box (backend.src.css). */
    Driver.prototype.phone = function () {
        return !!(this.phoneQuery && this.phoneQuery.matches);
    };

    /**
     * When the width crosses 768 px the scrolling box changes, so the
     * observers of the rows and the pictures are made again on the other
     * root.
     */
    Driver.prototype.watchPhone = function () {
        var self = this;

        this.headingStops();

        if (!this.phoneQuery || !('IntersectionObserver' in window)) {
            return;
        }

        var crossed = function () {
            self.headingStops();
            self.watch();

            if (self.thumbWatch) {
                self.thumbWatch.disconnect();
                self.thumbWatch = null;
                self.watchThumbs(self.tbody);
            }
        };

        if (typeof this.phoneQuery.addEventListener === 'function') {
            this.phoneQuery.addEventListener('change', crossed);
        } else if (typeof this.phoneQuery.addListener === 'function') {
            this.phoneQuery.addListener(crossed);
        }
    };

    /**
     * On a phone the heading row is drawn for screen readers only, so its
     * sort buttons take no Tab stop there: the focus would go through a
     * column's worth of invisible buttons. The toolbar's Sort by menu sorts.
     */
    Driver.prototype.headingStops = function () {
        var phone = this.phone();

        Array.prototype.forEach.call(this.table.tHead.querySelectorAll('.pg-list-table-sort'), function (button) {
            if (phone) {
                button.tabIndex = -1;
            } else {
                button.removeAttribute('tabindex');
            }
        });
    };

    /** Scrolls the rows' box until nothing that sticks covers the focused part. */
    Driver.prototype.uncover = function (item) {
        var cell = item.closest ? item.closest('td, th') : null;
        var heading = this.table.tHead.rows[0];

        if (!heading || (document.activeElement !== item)) {
            return;
        }

        // On a phone the page scrolls, under the selection bar that sticks
        // below the top bar.
        if (this.phone()) {
            var hidden = this.bar.getBoundingClientRect().bottom - item.getBoundingClientRect().top;

            if (hidden > 0) {
                window.scrollBy(0, -hidden - 4);
            }

            return;
        }

        var box = this.scroll.getBoundingClientRect();
        var left = box.left + this.scroll.clientLeft;
        var top = box.top + this.scroll.clientTop;
        var clear = { left: left, right: left + this.scroll.clientWidth, top: top, bottom: top + this.scroll.clientHeight };
        var sticks = false;

        // The name column and the buttons column stand at the box's two
        // edges, on either side by the page's direction.
        [heading.cells[0], heading.querySelector('[data-pg-col="actions"]')].forEach(function (th) {
            var rect = th ? th.getBoundingClientRect() : null;

            if (!rect || !rect.width) {
                return;
            }

            sticks = sticks || (!!cell && (cell.cellIndex === th.cellIndex));

            if (Math.abs(rect.left - left) < 2) {
                clear.left = rect.right;
            } else if (Math.abs(rect.right - (left + box.width)) < 20) {
                clear.right = Math.min(clear.right, rect.left);
            }
        });

        var part = item.getBoundingClientRect();

        // The heading's cells stick, its row scrolls away.
        clear.top = heading.cells[0].getBoundingClientRect().bottom;

        var shift = coverShift(part, clear);

        if (shift.x && !sticks) {
            this.scroll.scrollLeft += shift.x;
        }

        if (shift.y && !this.table.tHead.contains(item)) {
            this.scroll.scrollTop += shift.y;
        }
    };

    /** Marks the cells with no value in the given rows (data-pg-empty). */
    Driver.prototype.markEmpty = function (rows) {
        Array.prototype.forEach.call(rows, function (row) {
            Array.prototype.forEach.call(row.cells, function (cell, index) {
                Driver.markCell(cell, index === 0);
            });
        });
    };

    /** One cell's mark, after it was drawn again (a quick edit). */
    Driver.markCell = function (cell, first) {
        if (cell.tagName !== 'TD') {
            return;
        }

        if (cellEmpty(cell, (first === undefined) ? (cell === cell.parentNode.cells[0]) : first)) {
            cell.setAttribute('data-pg-empty', '');
        } else {
            cell.removeAttribute('data-pg-empty');
        }
    };

    /**
     * The phone card's marks on the given rows: a cell off the card gets
     * data-pg-off-card, and a last cell holds the "Details" button, shown
     * when the row has a value the card leaves out. Set again when rows
     * load, when the columns menu changes and when quick edit turns on or
     * off (pg_list_table_edit.js). The stylesheet reads both below 768 px
     * only.
     */
    Driver.prototype.markCard = function (rows) {
        var columns = this.columns;
        var onCard = cardColumns(columns, !!this.quickOn, this.model);
        var label = this.texts.details || '';

        Array.prototype.forEach.call(rows, function (row) {
            var cells = {};
            var more = null;

            Array.prototype.forEach.call(row.cells, function (cell) {
                var key = cell.getAttribute('data-pg-col');

                if (cell.hasAttribute('data-pg-card-more')) {
                    more = cell;
                } else if ((cell.tagName === 'TD') && key) {
                    cells[key] = cell;

                    if (onCard[key]) {
                        cell.removeAttribute('data-pg-off-card');
                    } else {
                        cell.setAttribute('data-pg-off-card', '');
                    }
                }
            });

            if (!more) {
                var button = document.createElement('button');

                more = document.createElement('td');
                more.className = 'pg-list-table-card-more';
                more.setAttribute('data-pg-card-more', '');
                button.type = 'button';
                button.className = 'pg-button pg-button-quiet pg-button-sm';
                button.textContent = label;
                more.appendChild(button);
            }

            // Last, after the columns menu put the cells in order.
            row.appendChild(more);
            more.hidden = !cardMore(columns, onCard, function (key) {
                return !!cells[key] && cellShows(cells[key]);
            });
        });
    };

    /** The list fills the window from where it starts, or under the top bar (fitTop()). */
    Driver.prototype.fit = function () {
        var top = this.root.getBoundingClientRect().top + window.pageYOffset;
        var bar = parseFloat(window.getComputedStyle(this.root).getPropertyValue('--pg-navbar-h')) || 0;

        this.root.style.setProperty('--pg-list-table-top', fitTop(top, window.innerHeight, bar) + 'px');
    };

    /** The ids of the rows on screen, in order; rows the search hid are not. */
    Driver.prototype.order = function () {
        return Array.prototype.filter.call(this.tbody.rows, function (row) {
            return !row.hidden;
        }).map(function (row) {
            return row.getAttribute('data-pg-id');
        });
    };

    /** The next or previous row the search did not hide. */
    function shownSibling(row, down) {
        do {
            row = down ? row.nextElementSibling : row.previousElementSibling;
        } while (row && row.hidden);

        return row;
    }

    /**
     * A long press on a row, its links and buttons too, starts a
     * multi-selection. Told by the kind of the pointer, so a mouse on a
     * laptop with a touch screen works as ever. A field keeps its own long
     * press (the caret and the paste menu).
     */
    Driver.prototype.bindHold = function () {
        var self = this;
        var body = this.tbody;

        function drop() {
            if (self.press) {
                window.clearTimeout(self.press.timer);
                self.press = null;
            }
        }

        function hold() {
            var row = self.press.row;

            drop();
            self.held = true;
            self.hold(row);
        }

        // The browser's own link sheet on iOS answers to this alone.
        body.style.setProperty('-webkit-touch-callout', 'none');

        body.addEventListener('pointerdown', function (event) {
            var touch = (event.pointerType === 'touch');
            var row = event.target.closest('tr[data-pg-id]');
            var field = event.target.closest('input, select, textarea, [contenteditable]');
            var select = (touch && !field) ? 'none' : '';

            drop();
            self.pointer = event.pointerType || '';
            self.held = false;
            body.style.setProperty('-webkit-user-select', select);
            body.style.setProperty('user-select', select);

            // A second finger is a pinch.
            if (touch && row && !field && event.isPrimary) {
                self.press = { row: row, x: event.clientX, y: event.clientY, timer: window.setTimeout(hold, HOLD_MS) };
            }
        });

        body.addEventListener('pointermove', function (event) {
            if (self.press && holdSlipped(self.press, event.clientX, event.clientY)) {
                drop();
            }
        });

        ['pointerup', 'pointercancel'].forEach(function (name) {
            window.addEventListener(name, drop);
        });
        window.addEventListener('scroll', drop, true);

        // Some browsers call a long press sooner than HOLD_MS.
        body.addEventListener('contextmenu', function (event) {
            if ((self.pointer !== 'touch') || (!self.press && !self.held)) {
                return;
            }

            event.preventDefault();

            if (self.press) {
                hold();
            }
        });

        body.addEventListener('dragstart', function (event) {
            if ((self.pointer === 'touch') && (self.press || self.held)) {
                event.preventDefault();
            }
        });

        // The click a browser sends as the finger lifts is not a tap.
        body.addEventListener('click', function (event) {
            if (self.held) {
                self.held = false;
                event.preventDefault();
                event.stopPropagation();
            }
        }, true);
    };

    /** A long press: its row joins what is selected, and taps add rows. */
    Driver.prototype.hold = function (row) {
        var id = row.getAttribute('data-pg-id');

        this.current = id;
        this.holding = true;
        this.dropUndo();
        this.dropHint();

        if (!this.selection.has(id)) {
            this.selection.toggle(id);
        }

        row.focus();
        this.paint();
        this.showDetails();
    };

    /** The line that names the long press, for as long as an undo stays. */
    Driver.prototype.showHint = function () {
        var self = this;

        this.hinted = true;
        this.hint.hidden = false;
        this.hint.textContent = this.texts.hold;
        this.hintTimer = window.setTimeout(function () {
            self.dropHint();
            self.paint();
        }, UNDO_MS);

        try {
            window.localStorage.setItem(HOLD_HINT_KEY, String((parseInt(window.localStorage.getItem(HOLD_HINT_KEY), 10) || 0) + 1));
        } catch (error) {
            // Storage is off: once on each page.
        }
    };

    Driver.prototype.dropHint = function () {
        window.clearTimeout(this.hintTimer);
        this.hint.hidden = true;
        this.hint.textContent = '';
    };

    Driver.prototype.pick = function (row, event) {
        var id = row.getAttribute('data-pg-id');
        var pointer = event.pointerType || (event.type ? this.pointer : '');
        var shown = null;

        try {
            shown = window.localStorage.getItem(HOLD_HINT_KEY);
        } catch (error) {
            shown = null;
        }

        var hint = !!this.texts.hold && !this.holding && holdHintDue(pointer, this.selection, id, this.hinted, shown);

        this.dropHint();

        this.current = id;

        if (event.shiftKey) {
            this.selection.range(this.order(), id, event.ctrlKey || event.metaKey);
        } else if (event.ctrlKey || event.metaKey || tapToggles(pointer, this.holding)) {
            this.selection.toggle(id);
        } else {
            this.holding = false;
            this.replace(function () { this.only(id); });
        }

        if (hint) {
            this.showHint();
        }

        row.focus();
        this.paint();
        this.showDetails();
    };

    /** A change that replaces the selection, offering its undo. */
    Driver.prototype.replace = function (change) {
        var before = this.selection.replaced(this.total, change);

        this.dropUndo();

        if (before) {
            var self = this;

            this.undo = before;
            this.undoButton.hidden = false;
            this.undoTimer = window.setTimeout(function () {
                self.dropUndo();
                self.paint();
            }, UNDO_MS);
        }

        this.paint();
    };

    Driver.prototype.dropUndo = function () {
        window.clearTimeout(this.undoTimer);
        this.undo = null;
        this.undoButton.hidden = true;
    };

    /**
     * Ctrl+A or the select all button: the whole list by its condition (a
     * Ctrl+click then leaves a row out), or the rows a list printed whole
     * shows. The whole list is the rows counted: one made while the list was
     * open is in neither the count nor the action.
     */
    Driver.prototype.selectAll = function () {
        if (this.browser) {
            var shown = this.order();

            this.replace(function () { this.selectIds(shown); });
        } else if (!this.uncounted) {
            var counted = this.counted;
            var newest = this.newest;

            this.replace(function () { this.selectAll(counted, newest); });
        }
    };

    /**
     * The bar's bulk buttons ask their question (data-confirm-content) with
     * the number of rows selected. It is written on the press, on the way
     * down to the button, so every handler that asks reads it.
     */
    Driver.prototype.watchQuestions = function (actions) {
        var self = this;

        if (!actions) {
            return;
        }

        actions.addEventListener('click', function (event) {
            var control = event.target.closest('[data-confirm-content]');

            if (control) {
                self.countQuestion(control);
            }
        }, true);
    };

    /**
     * The number behind a control's question, in place of the one an earlier
     * press wrote. The screen may have worded the question again in between
     * (Submitted forms does, for the rows that go with a form): its words
     * are kept.
     */
    Driver.prototype.countQuestion = function (control) {
        var count = this.selection.count(this.total);
        var question = control.getAttribute('data-confirm-content') || '';
        var before = control.pgListCounted || '';
        var line = (count > 0) ? ' ' + text(this.texts.question, count.toLocaleString(document.documentElement.lang || undefined)) : '';

        if ((before !== '') && (question.slice(-before.length) === before)) {
            question = question.slice(0, -before.length);
        }

        control.pgListCounted = line;
        control.setAttribute('data-confirm-content', question + line);
    };

    Driver.prototype.allSelected = function () {
        return allSelected(this.selection, this.browser ? this.order() : null);
    };

    /** Double-click or Enter: the row's own link, its name's first. */
    Driver.prototype.open = function (row) {
        var link = row.querySelector('a[data-pg-open]') || row.querySelector('td a[href]:not([href^="javascript"])');

        if (link) {
            link.click();
        }
    };

    Driver.prototype.key = function (event) {
        var row = event.target.closest ? event.target.closest('tr[data-pg-id]') : null;
        var mod = event.ctrlKey || event.metaKey;
        // A field keeps every key (Space, the arrows, Ctrl+A on its text); a
        // control of the row (the name link, Preview, an e-mail address, the
        // SEO score, a row button) takes Enter and Space as its own. Before,
        // Enter on any of them opened the row's edit screen.
        var field = event.target.closest ? event.target.closest('input, select, textarea, [contenteditable]') : null;
        var control = event.target.closest ? event.target.closest('a, button, summary, [role="button"], [role="link"]') : null;

        if (field) {
            return;
        }

        if (control && ((event.key === 'Enter') || (event.key === ' '))) {
            return;
        }

        if (mod && ((event.key === 'a') || (event.key === 'A'))) {
            event.preventDefault();
            this.selectAll();
            return;
        }

        if (event.key === 'Escape') {
            if (this.selection.count(this.total) > 0) {
                event.preventDefault();
                this.replace(function () { this.clear(); });
            }
            return;
        }

        if (!row) {
            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            this.open(row);
        } else if (event.key === ' ') {
            event.preventDefault();
            this.selection.toggle(row.getAttribute('data-pg-id'));
            this.paint();
        } else if ((event.key === 'ArrowDown') || (event.key === 'ArrowUp')) {
            var to = shownSibling(row, event.key === 'ArrowDown');

            if (to) {
                event.preventDefault();
                to.focus();

                if (event.shiftKey) {
                    this.selection.range(this.order(), to.getAttribute('data-pg-id'), false);
                    this.paint();
                }
            }
        }
    };

    /** The rows, the bar and the foot drawn from the state. */
    Driver.prototype.paint = function () {
        var self = this;
        var count = this.selection.count(this.total);

        Array.prototype.forEach.call(this.tbody.rows, function (row) {
            row.classList.toggle('pg-list-table-selected', self.selection.has(row.getAttribute('data-pg-id')));
        });

        var all = this.allSelected();

        // The last row taken out ends a multi-selection.
        if (count === 0) {
            this.holding = false;
        }

        this.bar.classList.toggle('is-empty', count === 0);
        this.count.textContent = (count === 0) ? '' : text(this.selection.all ? this.texts.all : this.texts.selected, count);
        this.clearButton.hidden = (count === 0);
        this.allButton.innerHTML = '<i class="bi ' + (all ? 'bi-x-square' : 'bi-check2-all') + '" aria-hidden="true"></i>';
        // The label is a span of its own: on a phone it shortens with an
        // ellipsis rather than wrap the selection bar onto another row.
        var allLabel = document.createElement('span');

        allLabel.className = 'pg-btn-label';
        allLabel.textContent = (all ? this.texts.deselectAll : this.texts.selectAll) || '';
        this.allButton.appendChild(allLabel);

        // Beside the line on the long press a phone has room for the icon.
        var iconOnly = !this.hint.hidden && this.phone();

        allLabel.style.display = iconOnly ? 'none' : '';

        if (iconOnly) {
            this.allButton.setAttribute('aria-label', allLabel.textContent);
        } else {
            this.allButton.removeAttribute('aria-label');
        }

        this.allButton.hidden = this.browser ? (this.order().length === 0) : (this.total === 0);
        this.empty.hidden = this.browser ? (this.order().length > 0) : (this.tbody.rows.length > 0);
        this.more.hidden = !this.next || this.loading || !!this.failed;

        this.fillIds();
        this.headCount();
        this.paintExport(count);

        this.root.dispatchEvent(new CustomEvent('pg-list-table:selection', {
            detail: { count: count, payload: this.selection.payload(this.condition()) }
        }));
    };

    /**
     * The list's count beside the screen's title (#header .pg-navhead), on a
     * list screen (body.pg-measure-list) that holds this one list: the rows
     * of the condition, so it follows the search and the filters. A list
     * marked data-pg-list-head-count="0" (pg_list_table_no_head_count())
     * leaves the title alone.
     */
    Driver.prototype.headCount = function () {
        var head = document.querySelector('#header .pg-navhead');
        var title = head ? head.querySelector('.pg-navhead-title') : null;
        var count = headTotal(this.total, this.tbody.rows.length, this.outside || 0);
        var box;

        if (!title || this.uncounted || (this.root.getAttribute('data-pg-list-head-count') === '0') || !document.body.classList.contains('pg-measure-list') || (document.querySelectorAll('.pg-list-table').length !== 1)) {
            return;
        }

        box = head.querySelector('.pg-navhead-count');

        if (!box) {
            box = document.createElement('span');
            box.className = 'pg-navhead-count';
            title.insertAdjacentElement('afterend', box);
        }

        box.textContent = text((count === 1) ? this.texts.countOne : this.texts.countMany, count.toLocaleString(document.documentElement.lang || undefined));
    };

    /** The line above the rows on paper, taken away when every row is there. */
    Driver.prototype.paperNote = function () {
        var held = this.order().length;
        // Rows on other pages: a search of this page says nothing of them.
        var unknown = this.uncounted || (this.outside && (held !== this.tbody.rows.length));
        var words = paperWords(held, unknown ? null : headTotal(this.total, held, this.outside || 0), !!(this.next || this.outside), this.texts);

        if (!this.paper) {
            this.paper = document.createElement('p');
            this.paper.className = 'pg-paper-note px-3';
        }

        this.paper.textContent = words;

        if (words) {
            this.root.insertBefore(this.paper, this.root.firstChild);
        } else if (this.paper.parentNode) {
            this.paper.parentNode.removeChild(this.paper);
        }
    };

    /**
     * A printed list whose bulk endpoint reads a list of ids
     * (data-pg-list-ids-field, e.g. styles[]): one hidden field per selected
     * row, posted with the screen's form.
     */
    Driver.prototype.fillIds = function () {
        var name = this.root.getAttribute('data-pg-list-ids-field');
        var box = name ? this.root.querySelector('.pg-list-table-ids') : null;

        if (!box || this.selection.all) {
            return;
        }

        box.textContent = '';

        keys(this.selection.ids).forEach(function (id) {
            var input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = id;
            box.appendChild(input);
        });
    };

    /**
     * The tooltips (data-bs-toggle="tooltip") of rows that came after the
     * page: the panel binds those it was opened with (backend.js).
     */
    function bindTooltips(rows) {
        if (!window.pgUI || !window.pgUI.tooltip) {
            return;
        }

        rows.forEach(function (row) {
            Array.prototype.forEach.call(row.querySelectorAll('[data-bs-toggle="tooltip"]'), function (control) {
                window.pgUI.tooltip.get(control, { placement: 'auto' });
            });
        });
    }

    /**
     * A control's hover name. The panel's title popover (pgBindTitlePopovers()
     * in backend.js) moved the title to data-bs-original-title when it was
     * bound and reads it from there: it is changed there, and in an open
     * popover too.
     */
    function nameTip(control, name) {
        var tip = (window.pgUI && window.pgUI.popover) ? window.pgUI.popover.find(control) : null;

        if (!control.hasAttribute('data-bs-original-title')) {
            control.title = name;
            return;
        }

        control.setAttribute('data-bs-original-title', name);

        if (tip && tip.setContent) {
            try {
                tip.setContent({ '.popover-header': name });
            } catch (e) {
                // A popover not drawn yet reads the attribute when it opens.
            }
        }
    }

    /**
     * The export button's name follows the selection; it rests while a
     * file is made and on an empty list.
     */
    Driver.prototype.paintExport = function (count) {
        var name;

        if (!this.exportButton) {
            return;
        }

        name = ((count > 0) ? this.texts.exportSelected : this.texts.export) || '';
        this.exportButton.setAttribute('aria-label', name);
        nameTip(this.exportButton, name);
        this.exportButton.disabled = this.exporting || this.exportEmpty(count);
    };

    /** Nothing to write: no rows, or (printed whole) none shown or picked. */
    Driver.prototype.exportEmpty = function (count) {
        return this.browser ? ((count === 0) && (this.order().length === 0)) : (this.total === 0);
    };

    /**
     * The ids a list printed whole writes, in their shown order: the
     * selected rows (a row the search hid stays selected), or else the rows
     * the search shows.
     */
    Driver.prototype.exportIds = function () {
        var self = this;

        if (this.selection.count(this.total) === 0) {
            return this.order();
        }

        return Array.prototype.map.call(this.tbody.rows, function (row) {
            return row.getAttribute('data-pg-id');
        }).filter(function (id) {
            return self.selection.has(id);
        });
    };

    /**
     * What a load of the export's frame says when no download cookie came:
     * null to keep waiting (the frame's first blank document; a download
     * never loads a page into it), else the refusal's message, '' when the
     * answer holds none: a body left empty by a fatal error, an HTML page,
     * or the browser's own error page, which is of another origin.
     */
    function exportFrameAnswer(frame) {
        var href;
        var body;
        var answer = null;

        try {
            href = String(frame.contentWindow.location.href);
            body = (frame.contentDocument && frame.contentDocument.body) ? String(frame.contentDocument.body.textContent || '') : '';
        } catch (e) {
            return '';
        }

        if ((href === 'about:blank') && !body.trim()) {
            return null;
        }

        try {
            answer = JSON.parse(body);
        } catch (e) {
            answer = null;
        }

        return (answer && (typeof answer.message === 'string')) ? answer.message : '';
    }

    /** The address of the screen's second GET: this one with the ticket. */
    function exportAddress(href, ticket) {
        var url = new URL(href);

        url.searchParams.set('pg_list_view_export', ticket);
        url.hash = '';

        return url.toString();
    }

    /**
     * The fields of the export's form: what the rows action reads, the
     * shown columns in their order, the selection and the list's name.
     */
    Driver.prototype.exportFields = function () {
        var count = this.selection.count(this.total);

        return {
            action: 'list_table_export',
            token: window.software_token || '',
            list: this.name,
            params: JSON.stringify(this.params || {}),
            search: this.search,
            sort: sortValue(this.levels),
            columns: JSON.stringify(exportColumns(this.columns)),
            selection: (count > 0) ? JSON.stringify(this.selection.payload(this.condition())) : '',
            title: this.table.getAttribute('aria-label') || ''
        };
    };

    /**
     * Posts the view to the list_table_export action through a hidden
     * frame, so the browser downloads the file and the list stays. The
     * pg_download cookie (pg_download_marker_hook()) says the file went
     * out; a refusal is JSON loaded in the frame.
     */
    Driver.prototype.exportView = function () {
        var self = this;
        var fields;
        var frame;
        var form;
        var timer = 0;
        var cookie = /(?:^|;\s*)pg_download=/;

        if (!this.exportButton || this.exporting || this.exportEmpty(this.selection.count(this.total))) {
            return;
        }

        fields = this.browser ? null : this.exportFields();
        frame = document.createElement('iframe');
        frame.name = 'pg-list-export-' + Date.now();
        frame.hidden = true;
        frame.tabIndex = -1;
        frame.setAttribute('aria-hidden', 'true');

        form = document.createElement('form');
        form.method = 'post';
        form.action = 'api.php';
        form.enctype = 'multipart/form-data';
        form.target = frame.name;
        form.hidden = true;
        form.setAttribute('data-pg-no-curtain', '');

        keys(fields || {}).forEach(function (name) {
            var input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });

        var dropCookie = function () {
            document.cookie = 'pg_download=; Max-Age=0; Path=/; SameSite=Lax';
        };

        var finish = function (message, failed) {
            if (!self.exporting) {
                return;
            }

            self.exporting = false;
            window.clearInterval(timer);
            self.root.removeAttribute('aria-busy');
            self.setStatus(failed ? message : '', false);
            self.say(message);
            self.paint();

            // Later: a frame removed at once may cancel its download.
            window.setTimeout(function () {
                frame.remove();
                form.remove();
            }, 1000);
        };

        frame.addEventListener('load', function () {
            var message;

            if (cookie.test(document.cookie)) {
                dropCookie();
                finish(self.texts.exported || '', false);
                return;
            }

            message = exportFrameAnswer(frame);

            if (message !== null) {
                finish(message || self.texts.exportFailed || '', true);
            }
        });

        dropCookie();
        this.exporting = true;
        this.root.setAttribute('aria-busy', 'true');
        this.setStatus(this.texts.exporting || '', false);
        this.say(this.texts.exporting || '');
        this.paint();

        timer = window.setInterval(function () {
            if (cookie.test(document.cookie)) {
                dropCookie();
                finish(self.texts.exported || '', false);
            }
        }, 400);

        if (!this.browser) {
            document.body.appendChild(frame);
            document.body.appendChild(form);
            form.submit();
            return;
        }

        // A list printed whole: the ticket first, then the screen again.
        window.pgTokenFetch({
            action: 'list_table_export_ticket',
            list: this.name,
            columns: exportColumns(this.columns),
            ids: this.exportIds(),
            title: this.table.getAttribute('aria-label') || ''
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || !answer.ticket) {
                finish((answer && answer.message) || self.texts.exportFailed || '', true);
                return;
            }

            frame.src = exportAddress(window.location.href, answer.ticket);
            document.body.appendChild(frame);
        }).catch(function () {
            finish(self.texts.exportFailed || '', true);
        });
    };

    Driver.prototype.condition = function () {
        return { search: this.search, params: this.params };
    };

    Driver.prototype.say = function (message) {
        this.live.textContent = message;
    };

    Driver.prototype.setStatus = function (message, retry) {
        var self = this;

        this.status.textContent = message || '';

        if (retry) {
            var button = document.createElement('button');

            button.type = 'button';
            button.className = 'pg-button pg-button-ghost pg-button-sm';
            button.textContent = this.texts.retry || '';
            button.addEventListener('click', function () {
                if (typeof retry === 'function') {
                    retry();
                    return;
                }

                self.failed = false;
                self.load(self.pendingReset);
            });
            this.status.appendChild(document.createTextNode(' '));
            this.status.appendChild(button);
        }
    };

    /** A cell's content, classes and attributes as the server sent them. */
    function paintCell(td, column, cell) {
        var cls = ((cell.class || '') + ((column.align !== 'start') ? ' text-' + column.align : '')
            + ((column.kind === 'image') ? ' pg-list-col-image' : '')).trim();

        if (cls) {
            td.className = cls;
        }

        for (var name in (cell.attrs || {})) {
            if (has(cell.attrs, name) && /^[a-z][a-z0-9-]*$/.test(name)) {
                td.setAttribute(name, cell.attrs[name]);
            }
        }

        // The server escaped every cell where it built it.
        td.innerHTML = cell.html;
    }

    /** An empty cell of a column. */
    function emptyCell(column) {
        var td = document.createElement('td');

        td.setAttribute('role', 'cell');
        td.setAttribute('data-pg-col', column.key);
        td.setAttribute('data-pg-label', column.heading || '');
        td.hidden = !!column.hidden;

        return td;
    }

    /** The cell of a lazy column until its value arrives (fillLazy()). */
    function waitingCell(column) {
        var td = emptyCell(column);

        td.setAttribute('data-pg-wait', '');
        td.className = 'align-middle fg-secondary';
        td.textContent = '…';

        return td;
    }

    /**
     * Asks for the lazy cells the shown columns still wait for: one request
     * for up to 500 rows (pg_list_table_lazy_max()), then the next ones.
     * Runs when a lazy column is shown, on a list opened with one shown and
     * after rows loaded without it.
     */
    Driver.prototype.fillLazy = function () {
        var self = this;
        var waiting = {};
        var ids = [];

        if (this.browser || this.filling || this.loading || !lazyShown(this.columns).length) {
            return;
        }

        Array.prototype.forEach.call(this.tbody.rows, function (row) {
            var cells = (ids.length < 500) ? row.querySelectorAll('td[data-pg-wait]') : [];

            Array.prototype.forEach.call(cells, function (td) {
                waiting[td.getAttribute('data-pg-col')] = true;
            });

            if (cells.length) {
                ids.push(row.getAttribute('data-pg-id'));
            }
        });

        var shown = keys(waiting);

        if (!ids.length) {
            return;
        }

        this.filling = true;
        this.root.setAttribute('aria-busy', 'true');

        window.pgTokenFetch({
            action: 'list_table_rows',
            list: this.name,
            params: this.params,
            shown: shown,
            ids: ids
        }).catch(function () {
            return null;
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success')) {
                throw new Error((answer && answer.message) || '');
            }

            self.filling = false;
            self.takeLazy(ids, shown, answer.rows || []);
            self.fillLazy();
        }).catch(function (error) {
            self.filling = false;

            if (!self.loading) {
                self.root.removeAttribute('aria-busy');
                self.setStatus((error && error.message) || self.texts.failed, function () {
                    self.setStatus('', false);
                    self.fillLazy();
                });
            }
        });
    };

    /**
     * The lazy cells that arrived, put into their waiting cells. A row the
     * answer does not have (deleted meanwhile, or out of the filter) gets
     * empty cells, so it is not asked for again.
     */
    Driver.prototype.takeLazy = function (ids, shown, rows) {
        var asked = {};
        var filled = [];
        var columns = {};

        ids.forEach(function (id) { asked[id] = {}; });
        rows.forEach(function (row) { asked[row.id] = row.cells || {}; });
        this.columns.forEach(function (column) { columns[column.key] = column; });

        Array.prototype.forEach.call(this.tbody.rows, function (row) {
            var cells = asked[row.getAttribute('data-pg-id')];

            if (!cells) {
                return;
            }

            Array.prototype.forEach.call(row.querySelectorAll('td[data-pg-wait]'), function (td) {
                var key = td.getAttribute('data-pg-col');

                if (shown.indexOf(key) >= 0) {
                    td.removeAttribute('data-pg-wait');
                    td.className = '';
                    paintCell(td, columns[key], cells[key] || { html: '', class: '' });
                    Driver.markCell(td, false);
                }
            });

            filled.push(row);
        });

        if (!this.loading) {
            this.root.removeAttribute('aria-busy');
        }

        this.markCard(filled);
        this.showDetails();
    };

    /** A row built from the rows answer. */
    Driver.prototype.row = function (data) {
        var tr = document.createElement('tr');

        tr.setAttribute('role', 'row');
        tr.setAttribute('data-pg-id', data.id);
        tr.tabIndex = -1;

        if (data.class) {
            tr.className = data.class;
        }

        // The record's tag (pg_list_table_ref()): the row can be dragged
        // into the Assistant column's field (workspace_ref_drag.js).
        if (data.ref && data.ref.token) {
            tr.setAttribute('data-pg-ref', data.ref.token);
            tr.setAttribute('data-pg-ref-label', data.ref.label || '');

            if (data.ref.icon) {
                tr.setAttribute('data-pg-ref-icon', data.ref.icon);
            }
        }

        this.columns.forEach(function (column) {
            var cell = data.cells && data.cells[column.key];

            // A lazy column that was not read: a waiting cell while it is
            // shown (shown since the request was sent), none while hidden.
            if (column.lazy && !cell) {
                if (!column.hidden) {
                    tr.appendChild(waitingCell(column));
                }

                return;
            }

            var td = emptyCell(column);

            paintCell(td, column, cell || { html: '', class: '' });
            tr.appendChild(td);
        });

        return tr;
    };

    /**
     * The next batch, or the first one again (reset) after a sort or a
     * search. A later request wins over an earlier one still running.
     */
    Driver.prototype.load = function (reset) {
        var self = this;
        var number = ++this.request;
        var body = {
            action: 'list_table_rows',
            list: this.name,
            params: this.params,
            search: this.search,
            sort: sortValue(this.levels)
        };
        var shown = lazyShown(this.columns);

        if (shown.length) {
            body.shown = shown;
        }

        if (!reset) {
            if (!this.next) {
                return;
            }

            body.after = this.next;
        }

        this.loading = true;
        this.failed = false;
        this.pendingReset = !!reset;
        this.root.setAttribute('aria-busy', 'true');
        this.setStatus(this.texts.loading, false);
        this.paint();

        window.pgTokenFetch(body).catch(function () {
            // No answer, or not one of ours: the list's own sentence.
            return null;
        }).then(function (answer) {
            if (number !== self.request) {
                return;
            }

            if (!answer || (answer.status !== 'success')) {
                throw new Error((answer && answer.message) || '');
            }

            self.take(answer, reset || !!answer.restarted);
        }).catch(function (error) {
            if (number !== self.request) {
                return;
            }

            self.loading = false;
            self.failed = true;
            self.root.removeAttribute('aria-busy');
            self.setStatus((error && error.message) || self.texts.failed, true);
            self.paint();
            self.fillLazy();
        });
    };

    /** The number of rows, when they were counted and the highest id then. */
    Driver.prototype.setTotal = function (total, now, newest) {
        this.total = total;
        this.counted = now || (Date.now() / 1000);
        this.newest = newest || 0;
        this.uncounted = false;
    };

    /**
     * The count of a list drawn without one, sent by its screen as the event
     * 'pg-list-table:counted' (detail: total, now) on the list's root. A list
     * searched meanwhile has the count of its search and keeps it.
     */
    Driver.prototype.countLater = function () {
        var self = this;

        if (!this.uncounted) {
            return;
        }

        this.root.addEventListener('pg-list-table:counted', function (event) {
            var detail = event.detail || {};

            if (self.uncounted && (typeof detail.total === 'number')) {
                self.setTotal(detail.total, detail.now, 0);
                self.paint();
            }
        });
    };

    Driver.prototype.take = function (answer, reset) {
        var self = this;
        var fragment = document.createDocumentFragment();
        var rows = [];

        if (reset) {
            this.tbody.textContent = '';
            this.scroll.scrollTop = 0;
        }

        if (typeof answer.total === 'number') {
            this.setTotal(answer.total, answer.now, answer.newest);
        }

        answer.rows.forEach(function (data) {
            var tr = self.row(data);

            rows.push(tr);
            fragment.appendChild(tr);
        });

        this.tbody.appendChild(fragment);
        this.next = answer.next || null;
        this.loading = false;
        this.root.removeAttribute('aria-busy');
        this.setStatus('', false);

        // The look's buttons, lazy pictures, then hints and menus of the
        // new rows.
        rows.forEach(function (row) {
            self.lookButtons(row);
            self.watchThumbs(row);
        });

        if (rows.length && (typeof window.pgInitInjected === 'function') && window.jQuery) {
            window.pgInitInjected(window.jQuery(rows));
        }

        bindTooltips(rows);

        if (this.quickRows) {
            this.quickRows(rows);
        }

        // After quick edit made its fields: a field is a value.
        this.markEmpty(rows);
        this.markCard(rows);

        this.say(text(this.texts.loaded, this.tbody.rows.length));
        this.paint();

        if (reset) {
            this.showDetails();
        }

        this.fillLazy();
    };

    /** What a row says, to know whether it says something else when drawn again. */
    function rowSays(row) {
        // A row just drawn has no "Details" cell yet and may wait for others.
        return Array.prototype.filter.call(row.cells, function (cell) {
            return !cell.hasAttribute('data-pg-card-more') && !cell.hasAttribute('data-pg-wait');
        }).map(function (cell) {
            var box = cell;

            if (typeof cell.pgQuickHtml === 'string') {
                box = document.createElement('div');
                box.innerHTML = cell.pgQuickHtml;
            }

            return cell.getAttribute('data-pg-col') + ':' + box.textContent.replace(/\s+/g, ' ').trim();
        }).sort().join('\n');
    }

    /**
     * A mark beside the record's name until the list is loaded again: its
     * record changed and the list no longer holds it, or it was deleted.
     */
    Driver.prototype.markRow = function (row, gone) {
        var old = row.querySelector('[data-pg-row-told]');
        var pill = document.createElement('span');

        if (old && (old.getAttribute('data-pg-row-told') === (gone ? 'gone' : 'changed'))) {
            return false;
        }

        if (old) {
            old.parentNode.removeChild(old);
        }

        pill.className = 'pg-pill ' + (gone ? 'pg-tone-rose' : 'pg-tone-amber') + ' ms-2';
        pill.setAttribute('data-pg-row-told', gone ? 'gone' : 'changed');
        pill.title = (gone ? this.texts.goneHint : this.texts.changedHint) || '';
        pill.textContent = (gone ? this.texts.gone : this.texts.changed) || '';
        row.cells[0].appendChild(pill);

        return true;
    };

    /** The rows' data as the server has them now: null when they did not come. */
    Driver.prototype.rowsAgain = function (ids) {
        var name = this.name;
        var body = { action: 'list_table_rows', list: name, params: this.params, ids: ids, whole: 1 };
        var shown = lazyShown(this.columns);
        var follow = window.pgRecordFollow;

        // A list printed whole has no rows action: its screen is read again.
        if (this.browser) {
            return follow ? follow.page().then(function (page) {
                var root = page && page.querySelector('.pg-list-table[data-pg-list-table="' + name + '"]');

                return root ? Array.prototype.filter.call(root.querySelectorAll('tbody tr[data-pg-id]'), function (row) {
                    return ids.indexOf(row.getAttribute('data-pg-id')) >= 0;
                }) : null;
            }) : Promise.resolve(null);
        }

        if (shown.length) {
            body.shown = shown;
        }

        return window.pgTokenFetch(body).then(function (answer) {
            return (answer && (answer.status === 'success')) ? answer.rows : null;
        }, function () {
            return null;
        });
    };

    /**
     * Draws the rows of these records again in place, after they changed
     * elsewhere (pg_record_follow.js): the sort, the search, the selection,
     * the shown row and the scroll stay. One request for up to 500 rows, none
     * when no row of theirs is drawn. A row the answer lacks stays and is
     * marked, and so is one the person is typing in. Resolves to how many
     * rows say something else now, which is told once.
     *
     * @param {string[]} ids  record ids
     * @param {string[]} gone those of them that were deleted
     */
    Driver.prototype.again = function (ids, gone) {
        var self = this;
        var count = 0;
        var find = function (id) {
            return Array.prototype.filter.call(self.tbody.rows, function (row) {
                return row.getAttribute('data-pg-id') === id;
            })[0];
        };
        var asked = ids.filter(function (id) {
            var row = find(id);

            if (row && (gone.indexOf(id) >= 0)) {
                count += self.markRow(row, true) ? 1 : 0;
                return false;
            }

            return !!row;
        });
        var batches = [];

        for (var from = 0; from < asked.length; from += 500) {
            batches.push(asked.slice(from, from + 500));
        }

        return batches.reduce(function (before, batch) {
            return before.then(function () {
                return self.rowsAgain(batch);
            }).then(function (rows) {
                var came = {};

                (rows || []).forEach(function (data) {
                    came[data.id || data.getAttribute('data-pg-id')] = data;
                });
                batch.forEach(function (id) {
                    var row = find(id);

                    if (!row) {
                        return;
                    }

                    var typing = row.contains(document.activeElement) && /^(input|select|textarea)$/i.test(document.activeElement.tagName);

                    if (!came[id] || typing) {
                        count += self.markRow(row, false) ? 1 : 0;
                    } else {
                        count += self.redraw(row, came[id]) ? 1 : 0;
                    }
                });
            });
        }, Promise.resolve()).then(function () {
            if (count) {
                self.paint();
                self.showDetails();
                self.root.dispatchEvent(new CustomEvent('pg-list-table:again'));
                self.say((count === 1) ? self.texts.rowOne : text(self.texts.rowMany, count));
            }

            return count;
        });
    };

    /** A row in the place of its older self; true when it says something else. */
    Driver.prototype.redraw = function (old, data) {
        var row = data.cells && !data.tagName ? this.row(data) : document.importNode(data, true);
        var held = old.contains(document.activeElement);
        var said = rowSays(old);

        if (data.tagName) {
            var labels = {};

            this.columns.forEach(function (column) { labels[column.key] = column.heading; });
            this.arrange(row, labels);
        }

        var differs = said !== rowSays(row);

        row.tabIndex = old.tabIndex;
        old.parentNode.replaceChild(row, old);
        this.lookButtons(row);
        this.watchThumbs(row);

        if ((typeof window.pgInitInjected === 'function') && window.jQuery) {
            window.pgInitInjected(window.jQuery(row));
        }

        bindTooltips([row]);

        if (this.quickRows) {
            this.quickRows([row]);
        }

        this.markEmpty([row]);
        this.markCard([row]);
        row.classList.toggle('pg-list-table-selected', this.selection.has(row.getAttribute('data-pg-id')));

        // What the details panel loaded for it is of before.
        if (this.loaded && (this.loaded.id === row.getAttribute('data-pg-id'))) {
            this.loaded = null;
        }

        if (held) {
            row.focus({ preventScroll: true });
        }

        return differs;
    };

    /** A heading click: the server sorts, or the browser for a list printed whole. */
    Driver.prototype.sortBy = function (key, add) {
        this.setLevels(sortAfterClick(this.levels, key, add));
    };

    /** New sort levels, from a heading or the sort menu. */
    Driver.prototype.setLevels = function (levels) {
        if (!levels.length) {
            return;
        }

        this.levels = levels;
        this.markSort();
        this.drawSortMenu();

        if (this.browser) {
            this.sortHere();
            this.paint();
            this.keepSort();
        } else {
            this.load(true);
        }
    };

    /**
     * The headings' sort marks: aria-sort (and its arrow) on the lead; with
     * more than one level each sorted heading shows its place, and a later
     * level its direction.
     */
    Driver.prototype.markSort = function () {
        var lead = this.levels[0] || null;
        var marks = sortMarks(this.levels);

        Array.prototype.forEach.call(this.table.tHead.rows[0].cells, function (th) {
            var key = th.getAttribute('data-pg-col');
            var button = th.querySelector('.pg-list-table-sort');
            var old = button ? button.querySelector('.pg-list-table-sort-mark') : null;
            var mark = has(marks, key) ? marks[key] : null;

            if (lead && (key === lead.sort)) {
                th.setAttribute('aria-sort', (lead.order === 'desc') ? 'descending' : 'ascending');
            } else {
                th.removeAttribute('aria-sort');
            }

            if (old) {
                old.parentNode.removeChild(old);
            }

            if (!button || !mark || (!mark.numbered && (mark.level === 1))) {
                return;
            }

            var span = document.createElement('span');

            span.className = 'pg-list-table-sort-mark fg-secondary text-nowrap';
            span.setAttribute('aria-hidden', 'true');
            // The place, then (for a later level) the direction: the lead's
            // arrow is drawn after the button by the stylesheet.
            span.innerHTML = ((mark.level <= 9) ? '<i class="bi bi-' + mark.level + '-circle-fill small ms-1"></i>' : '')
                + ((mark.level > 1) ? '<span class="ms-1">' + ((mark.order === 'desc') ? '\u2193' : '\u2191') + '</span>' : '');
            button.appendChild(span);
        });
    };

    /**
     * The sort menu: the screen's toolbar menu for this list
     * ([data-pg-list-sort-menu], pg_list_sort_menu()) taken over so it
     * follows the headings, else one in the bar. It adds, turns and removes
     * levels without Shift.
     */
    Driver.prototype.buildSortMenu = function (tools) {
        var name = String(this.name || '').replace(/["\\]/g, '');
        var wrap = document.querySelector('[data-pg-list-sort-menu="' + name + '"]');
        var self = this;

        this.sortable = this.model.filter(function (column) {
            return self.table.tHead.querySelector('th[data-pg-col="' + String(column.key).replace(/["\\]/g, '') + '"][data-pg-sortable="1"]');
        });

        if (!this.sortable.length) {
            return;
        }

        if (wrap) {
            this.sortDefault = sortParse(wrap.getAttribute('data-pg-sort-default'));
        } else if (tools) {
            wrap = document.createElement('span');
            wrap.className = 'pg-menu-wrap';
            // Fixed, so the card's overflow does not cut a menu taller than a
            // short list, and it opens upwards with no room below.
            wrap.innerHTML = '<button type="button" class="btn btn-sm btn-text theme-secondary pg-menu-caret" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-strategy="fixed" data-bs-auto-close="outside" aria-expanded="false"></button>'
                + '<ul class="menu pg-menu-end" style="min-width: min(20rem, 90vw);"></ul>';
            tools.insertBefore(wrap, tools.firstChild);
            this.sortDefault = [];
        } else {
            return;
        }

        this.sortButton = wrap.querySelector('[data-bs-toggle]');
        this.sortMenu = wrap.querySelector('.menu');
        this.drawSortMenu();
    };

    Driver.prototype.drawSortMenu = function () {
        if (!this.sortMenu) {
            return;
        }

        var texts = this.texts;
        var headings = {};
        var levels = this.levels;
        var html = '';

        function esc(value) {
            var div = document.createElement('div');

            div.textContent = String(value);

            return div.innerHTML.replace(/"/g, '&quot;');
        }

        this.model.forEach(function (column) {
            headings[column.key] = column.heading;
        });

        levels.forEach(function (level, index) {
            var asc = (level.order !== 'desc');

            html += '<li class="d-flex align-items-center gap-1 px-5 py-1">'
                + '<span class="fg-secondary small">' + (index + 1) + '.</span>'
                + '<span class="flex-grow-1 text-truncate">' + esc(has(headings, level.sort) ? headings[level.sort] : level.sort) + '</span>'
                + '<button type="button" class="btn btn-sm btn-text theme-secondary text-nowrap" data-pg-sort-action="reverse" data-pg-sort-at="' + index + '" title="' + esc(texts.sortReverse || '') + '">'
                + '<i class="bi bi-caret-' + (asc ? 'up' : 'down') + '-fill me-1" aria-hidden="true"></i>' + esc((asc ? texts.ascending : texts.descending) || '') + '</button>'
                + ((levels.length > 1) ? '<button type="button" class="btn btn-sm btn-text theme-secondary" data-pg-sort-action="remove" data-pg-sort-at="' + index + '" title="' + esc(texts.sortRemove || '')
                    + '" aria-label="' + esc(texts.sortRemove || '') + '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>' : '')
                + '</li>';
        });

        var options = '';

        this.sortable.forEach(function (column) {
            if (levels.some(function (level) { return level.sort === column.key; })) {
                return;
            }

            ['asc', 'desc'].forEach(function (order) {
                options += '<option value="' + esc(column.key + ':' + order) + '">'
                    + esc(String(((order === 'asc') ? texts.sortAsc : texts.sortDesc) || '%s').replace('%s', function () { return column.heading; })) + '</option>';
            });
        });

        if (options !== '') {
            html += '<li class="d-flex gap-1 px-5 py-3">'
                + '<select class="form-control form-control-sm pg-list-table-sort-then" aria-label="' + esc(texts.sortThen || '') + '">'
                + '<option value="" selected>' + esc(texts.sortThen || '') + '</option>' + options + '</select>'
                + '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-pg-sort-action="add">' + esc(texts.sortAdd || '') + '</button></li>';
        }

        if (this.sortDefault.length && (sortValue(this.sortDefault) !== sortValue(levels))) {
            html += '<li><hr class="menu-divider"></li>'
                + '<li><button type="button" class="menu-item pg-link-body-emphasis" data-pg-sort-action="reset"><i class="bi bi-arrow-counterclockwise me-3" aria-hidden="true"></i>'
                + esc(texts.sortReset || '') + '</button></li>';
        }

        this.sortMenu.innerHTML = html;
        this.sortButton.innerHTML = '<i class="bi bi-sort-down me-1" aria-hidden="true"></i>' + esc(texts.sortBy || '')
            + ((levels.length > 1) ? ' <span class="badge rounded-pill theme-secondary">' + levels.length + '</span>' : '');
    };

    /** A sort menu button: reverse or remove a level, add one, or reset. */
    Driver.prototype.sortAction = function (target) {
        var action = target.getAttribute('data-pg-sort-action');
        var at = parseInt(target.getAttribute('data-pg-sort-at'), 10);
        var focus = null;

        if (action === 'reset') {
            this.setLevels(this.sortDefault);
        } else if (action === 'add') {
            var select = this.sortMenu.querySelector('.pg-list-table-sort-then');
            var pair = (select && select.value) ? select.value.split(':') : null;

            if (!pair) {
                if (select) {
                    select.focus();
                }

                return;
            }

            this.setLevels(sortEdit(this.levels, 'add', -1, pair[0], pair[1]));
            focus = '.pg-list-table-sort-then';
        } else {
            this.setLevels(sortEdit(this.levels, action, at));
            focus = '[data-pg-sort-action="' + action + '"][data-pg-sort-at="' + Math.min(at, this.levels.length - 1) + '"]';
        }

        // The menu was drawn again: the focus goes back into it.
        var again = focus ? this.sortMenu.querySelector(focus) : null;

        (again || this.sortButton).focus();
    };

    Driver.prototype.sortHere = function () {
        var collator = new Intl.Collator(document.documentElement.lang || undefined, { numeric: true, sensitivity: 'base' });
        var byId = {};
        var rows = Array.prototype.map.call(this.tbody.rows, function (row) {
            var values = {};

            Array.prototype.forEach.call(row.cells, function (cell) {
                var key = cell.getAttribute('data-pg-col');

                if (key) {
                    values[key] = sortCellValue(cell);
                }
            });

            byId[row.getAttribute('data-pg-id')] = row;

            return { id: row.getAttribute('data-pg-id'), values: values };
        });

        sortRows(rows, this.levels, collator).forEach(function (id) {
            this.tbody.appendChild(byId[id]);
        }, this);
    };

    /**
     * A printed list's sort, kept in the session for the screen's next
     * visit (the list_table_sort action). Nothing waits for the answer: the
     * rows are already sorted.
     */
    Driver.prototype.keepSort = function () {
        if (!this.printed || !window.fetch) {
            return;
        }

        window.pgTokenFetch({ action: 'list_table_sort', list: this.name, sort: sortValue(this.levels) }).catch(function () {
            // Offline: the sort lasts for this page.
        });
    };

    /**
     * The search box's words. A list printed whole hides the rows that do
     * not match (pgListTurkishMatch() of backend.js when it is there); a
     * server list asks again. A selection of the whole list belonged to the
     * old words, so it is replaced (with its undo).
     */
    Driver.prototype.setSearch = function (value) {
        value = String(value || '').trim();

        if (value === this.search) {
            return;
        }

        this.holdWidth();
        this.search = value;

        if (this.selection.all) {
            this.replace(function () { this.clear(); });
        }

        if (this.browser) {
            this.showHere();
            return;
        }

        this.load(true);
    };

    /**
     * A filter of one column ('' for every value). A list printed whole
     * hides the rows whose cell of that column does not carry the value in
     * data-pg-filter; a server list sends it with its parameters and asks
     * again. Like new search words, it replaces a whole-list selection.
     */
    Driver.prototype.setFilter = function (key, value) {
        value = String(value || '');

        if ((this.filters[key] || '') === value) {
            return;
        }

        this.holdWidth();

        if (value === '') {
            delete this.filters[key];
        } else {
            this.filters[key] = value;
        }

        if (this.selection.all) {
            this.replace(function () { this.clear(); });
        }

        if (this.browser) {
            this.showHere();
            return;
        }

        if (value === '') {
            delete this.params[key];
        } else {
            this.params[key] = value;
        }

        this.load(true);
    };

    /**
     * Whether a cell's data-pg-filter holds a filter value: one value, or
     * several separated by spaces when a row belongs to more than one
     * group of the same buttons (an offer is Active, With code and
     * Incomplete at once).
     */
    function filterHas(values, value) {
        return (' ' + String(values || '') + ' ').indexOf(' ' + value + ' ') !== -1;
    }

    var ICON_FONT = /(^|\s)material-(icons|symbols)/;
    var TYPED_INPUT = /^(text|search|number|email|url|tel|)$/;

    /**
     * The text of a row the search words are matched against: what a person
     * reads in it. An icon font's mark (<span class="material-icons"
     * role="img" aria-label="Evet">task_alt</span>, pg_list_table_check_cell())
     * reads as its label, never as its ligature word, which no one sees: "alt"
     * kept every row with a check mark and "Evet" none. A drawn mark
     * (role="img") reads as its label too. A field reads as what it holds and
     * a choice list as its choice, not as every option it offers (quick edit
     * mode). Pure on anything shaped like a DOM node.
     */
    function searchText(node) {
        var text = '';

        Array.prototype.forEach.call(node.childNodes || [], function (child) {
            if (child.nodeType === 3) {
                text += child.nodeValue;
                return;
            }

            if (child.nodeType !== 1) {
                return;
            }

            var tag = String(child.tagName).toUpperCase();
            var className = String(child.getAttribute('class') || '');

            // The phone card's "Details" button is not part of the record.
            if ((tag === 'SCRIPT') || (tag === 'STYLE') || (tag === 'TEMPLATE') || (child.getAttribute('data-pg-card-more') !== null)) {
                return;
            }

            if (ICON_FONT.test(className) || (child.getAttribute('role') === 'img')) {
                text += ' ' + (child.getAttribute('aria-label') || '') + ' ';
            } else if (tag === 'SELECT') {
                Array.prototype.forEach.call(child.options || [], function (option) {
                    text += option.selected ? ' ' + option.textContent + ' ' : '';
                });
            } else if ((tag === 'TEXTAREA') || ((tag === 'INPUT') && TYPED_INPUT.test(String(child.getAttribute('type') || '').toLowerCase()))) {
                text += ' ' + String(child.value || '') + ' ';
            } else if ((tag === 'TD') || (tag === 'TH')) {
                // Cells apart: the end of one and the start of the next are
                // not one word.
                text += ' ' + searchText(child) + ' ';
            } else {
                text += searchText(child);
            }
        });

        return text;
    }

    /**
     * The least width a list screen's box keeps while search words or a
     * filter narrow its rows: the width it had before them without an open
     * details panel beside the rows (panel), so the stylesheet adds the panel
     * again while it is open. The stylesheet takes the list measure when it
     * is wider and never more than the window (body.pg-measure-list #content,
     * backend.css).
     */
    function heldWidth(width, panel) {
        return Math.ceil(width - (panel || 0)) + 'px';
    }

    /**
     * A list screen's box is as wide as its rows need and centred: rows
     * hidden or loaded for search words or a filter narrowed it and centred
     * it again, so the toolbar in it moved and the search box slid away under
     * the pointer with each letter. Before the first words or filter change
     * the rows, the box keeps the width it has as its least width.
     */
    Driver.prototype.holdWidth = function () {
        var box = document.body.classList.contains('pg-measure-list') ? document.getElementById('content') : null;

        if (this.widthHeld || !box || !box.contains(this.root) || (box.style.getPropertyValue('--pg-list-held') !== '')) {
            return;
        }

        var width = box.getBoundingClientRect().width;
        var details = this.details;
        // Below 1024 px the panel is a sheet over the list, not beside it.
        var panel = (details && !details.hidden && window.getComputedStyle(details).position !== 'fixed') ? details.getBoundingClientRect().width : 0;

        this.widthHeld = true;

        if (width > 0) {
            box.style.setProperty('--pg-list-held', heldWidth(width, panel));
        }
    };

    /** A list printed whole: the rows the search words and the filters keep. */
    /**
     * The value a list printed whole sorts a cell by: the sort value the
     * server gave it, else what it shows, read as the search reads it (an
     * open quick edit field as the value it holds, a select as its choice).
     */
    function sortCellValue(cell) {
        if (cell.hasAttribute('data-pg-sort-value')) {
            return cell.getAttribute('data-pg-sort-value');
        }

        return searchText(cell).replace(/\s+/g, ' ').trim();
    }

    Driver.prototype.showHere = function () {
        var value = this.search;
        var filters = this.filters;
        var match = window.pgListTurkishMatch || function (term, haystack) {
            return haystack.toLowerCase().indexOf(term.toLowerCase()) !== -1;
        };
        var shown = 0;

        Array.prototype.forEach.call(this.tbody.rows, function (row) {
            var hidden = (value !== '') && !match(value, searchText(row));

            keys(filters).forEach(function (key) {
                var cell = row.querySelector('td[data-pg-col="' + key + '"]');

                hidden = hidden || !cell || !filterHas(cell.getAttribute('data-pg-filter'), filters[key]);
            });

            row.hidden = hidden;
            shown += hidden ? 0 : 1;
        });

        this.total = shown;
        this.paint();
    };

    Driver.prototype.reload = function () {
        this.load(true);
    };

    function init(scope) {
        Array.prototype.forEach.call((scope || document).querySelectorAll('.pg-list-table[data-pg-list-table]'), function (root) {
            if (!root.pgListTable) {
                new Driver(root);
            }
        });
    }

    // A search box names its list: <input data-pg-list-search="list name">.
    function bindSearch() {
        var timer = 0;

        document.addEventListener('input', function (event) {
            var input = event.target;
            var name = input && input.getAttribute && input.getAttribute('data-pg-list-search');

            if (!name) {
                return;
            }

            window.clearTimeout(timer);
            timer = window.setTimeout(function () {
                var root = document.querySelector('.pg-list-table[data-pg-list-table="' + name.replace(/["\\]/g, '') + '"]');

                if (root && root.pgListTable) {
                    root.pgListTable.setSearch(input.value);
                }
            }, 400);
        });
    }

    // A filter button names its list and column:
    // <button data-pg-list-filter="list name" data-pg-filter-column="key"
    // data-pg-filter-value="value">; '' shows every value. The buttons of one
    // list and column are a group: the pressed one is marked active.
    function bindFilters() {
        document.addEventListener('click', function (event) {
            var button = event.target && event.target.closest && event.target.closest('[data-pg-list-filter]');

            if (!button) {
                return;
            }

            var name = button.getAttribute('data-pg-list-filter').replace(/["\\]/g, '');
            var key = button.getAttribute('data-pg-filter-column') || '';
            var root = document.querySelector('.pg-list-table[data-pg-list-table="' + name + '"]');

            event.preventDefault();

            Array.prototype.forEach.call(document.querySelectorAll('[data-pg-list-filter="' + name + '"]'), function (other) {
                if ((other.getAttribute('data-pg-filter-column') || '') === key) {
                    other.classList.toggle('active', other === button);
                    other.setAttribute('aria-pressed', (other === button) ? 'true' : 'false');
                }
            });

            if (root && root.pgListTable && key) {
                root.pgListTable.setFilter(key, button.getAttribute('data-pg-filter-value'));
            }
        });
    }

    window.PGListTable = {
        Selection: Selection,
        Driver: Driver,
        text: text,
        sortAfterClick: sortAfterClick,
        sortParse: sortParse,
        sortValue: sortValue,
        sortEdit: sortEdit,
        sortMarks: sortMarks,
        allSelected: allSelected,
        headTotal: headTotal,
        paperWords: paperWords,
        tapToggles: tapToggles,
        holdSlipped: holdSlipped,
        holdHintDue: holdHintDue,
        filterHas: filterHas,
        searchText: searchText,
        sortCellValue: sortCellValue,
        heldWidth: heldWidth,
        compareSortValues: compareSortValues,
        clockOffset: clockOffset,
        sortRows: sortRows,
        prefsKey: prefsKey,
        prefsClean: prefsClean,
        columnsView: columnsView,
        columnsToggle: columnsToggle,
        columnsMove: columnsMove,
        columnsReset: columnsReset,
        lazyShown: lazyShown,
        detailsSections: detailsSections,
        cellDash: cellDash,
        buttonLook: buttonLook,
        detailsAsk: detailsAsk,
        storedUrl: storedUrl,
        detailsOpen: detailsOpen,
        cellEmpty: cellEmpty,
        CARD_COLUMNS: CARD_COLUMNS,
        cardColumns: cardColumns,
        cardMore: cardMore,
        detailsReturn: detailsReturn,
        watchRoot: watchRoot,
        coverShift: coverShift,
        fitTop: fitTop,
        exportColumns: exportColumns,
        exportAddress: exportAddress,
        exportFrameAnswer: exportFrameAnswer,
        init: init
    };

    if (typeof document !== 'undefined' && document.addEventListener) {
        bindSearch();
        bindFilters();

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () { init(); });
        } else {
            init();
        }
    }
}());
