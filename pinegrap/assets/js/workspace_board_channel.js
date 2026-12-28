/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Board tab of a channel: the channel's tasks as cards in
 * columns (ws_channel_board, includes/workspace/channel_board.php), grouped
 * by status, by the people on them, by when they are due or by their labels
 * (a drop on "By label" puts the column's label on and takes the one the
 * card came from off, ws_task_labels).
 *
 * A task card is moved to another column by dragging it, or from the
 * keyboard: Space picks it up, the left and right arrows choose the column,
 * Enter puts it down and Esc leaves it where it was. What a move does is
 * what the task's own actions do: another status (ws_task_status), other
 * people (ws_task_save, with the clash check and its question), another due
 * date (ws_task_move, with the planning board's question for the newest copy
 * of a repeating task). The planning board's helpers for that are lent by
 * assets/js/workspace.js through window.PGWsKit (moveTask, askSeries), as are
 * the task drawer, the menus and the dialogs.
 *
 * The channel screen mounts the board on its tab
 * (window.PGWsChannelBoard.mount()) and hands it the stamp its regular look
 * (ws_sync) brings back while the tab is open; when the stamp moves, the
 * board is read again. Every text comes from the #ws-config block.
 *
 * Above both views stand the four figures of ws_channel_board() (open
 * tasks, due this week, overdue, done in the last seven days); a figure is
 * a button that narrows both views to its tasks, a second press clears it.
 *
 * The tab has three views under one toolbar: Board, the columns; List,
 * the channel's task cards the Tasks tab showed, drawn by workspace.js
 * (hooks.listInto()); and Timeline, the tasks with a date as bars in rows
 * by column (assets/js/workspace_board_timeline.js, window.PGWsTimeline).
 * The toolbar holds the Segmented control of the three, the grouping
 * (Board), the open, closed or all tasks (List) or the scale "Week",
 * "Month", "Quarter" (Timeline), the search,
 * "Only mine", "Filter" (urgency, person, the cancelled ones) and the one
 * filled "New task", then the board's menu "⋯" ("Share the board…", or
 * the open link with "Stop sharing": boardMenuRows()). The view chosen is
 * kept in the browser.
 *
 * Where the person may set the board's rules (the board's answer says so:
 * ws_board_rules_gate(), includes/workspace/channel_board_rules.php), the
 * toolbar also holds "Automations" with the count of the rules that are on.
 * It opens a drawer of the ready rules and the channel's flows that start on
 * a task event, each a Switch row (on makes and publishes the rule's flow,
 * off pauses it), and the last runs. A status column a rule is tied to shows
 * one quiet line under its head.
 *
 * "By status" draws the channel's own columns when it made some
 * (includes/workspace/channel_stages.php), each tied to a status; a drop
 * writes the column (ws_task_stage). Who may change the channel's settings
 * gets a column menu ("⋯": the name as a field, colour, work limit,
 * move, delete) and "Add a column" after the last column of "Waiting";
 * the first change writes the channel's five columns on the server.
 *
 * The workflow tables screen (workspace_wtables.php) mounts the same board
 * over a table's rows by a status column (window.PGWsChannelBoard.mountSource()):
 * that screen does not load workspace.js, so the board brings its own small
 * kit, reads and writes through the source it is handed, and draws no
 * toolbar of its own.
 *
 * Served minified as assets/js/workspace_board_channel.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var GROUPS = ['status', 'person', 'date', 'label'];

    // A grouping the board no longer offers (the former "By kind") is read
    // as the first one.
    function knownGroup(group) {
        return (GROUPS.indexOf(group) === -1) ? GROUPS[0] : group;
    }

    // The view chosen last, Board, List or Timeline, kept per browser.
    var VIEW_KEY = 'ws-board-view';
    var VIEWS = ['board', 'list', 'timeline'];

    function knownView(view) {
        return (VIEWS.indexOf(view) === -1) ? 'board' : view;
    }

    function storedView() {
        try {
            return knownView(window.localStorage.getItem(VIEW_KEY));
        } catch (error) {
            return 'board';
        }
    }

    // The Timeline view's scale, "Month" at first, kept per browser.
    var SCALE_KEY = 'ws-board-scale';
    var SCALES = ['week', 'month', 'quarter'];

    function storedScale() {
        try {
            var scale = window.localStorage.getItem(SCALE_KEY);

            return (SCALES.indexOf(scale) === -1) ? 'month' : scale;
        } catch (error) {
            return 'month';
        }
    }

    function storeScale(scale) {
        try {
            window.localStorage.setItem(SCALE_KEY, scale);
        } catch (error) {
            // Private mode or a full store: the scale holds for this page.
        }
    }

    function storeView(view) {
        try {
            window.localStorage.setItem(VIEW_KEY, view);
        } catch (error) {
            // Private mode or a full store: the view holds for this page.
        }
    }

    // "Show covers", on at first, kept per browser like the view.
    var COVERS_KEY = 'ws-board-covers';

    function storedCovers() {
        try {
            return window.localStorage.getItem(COVERS_KEY) !== 'off';
        } catch (error) {
            return true;
        }
    }

    function storeCovers(on) {
        try {
            window.localStorage.setItem(COVERS_KEY, on ? 'on' : 'off');
        } catch (error) {
            // Private mode or a full store: the choice holds for this page.
        }

        showCovers(on);
    }

    // A task's card message in a conversation follows the same switch.
    function showCovers(on) {
        document.documentElement.classList.toggle('ws-covers-off', !on);
    }

    // How the reader last grouped and filtered, for the next channel opened
    // on this page.
    var prefs = { covers: storedCovers(), view: storedView(), scale: storedScale(), group: 'status', status: 'open', priority: '', mine: false, cancelled: false };

    showCovers(prefs.covers);

    // The board on the screen; one at a time.
    var board = null;

    function kit() {
        return (board && board.kit) || window.PGWsKit || null;
    }

    // What a board over a source needs of the kit when workspace.js is not
    // on the page: elements, a select, toasts through the panel's pgToast,
    // and the source's own words.
    function smallKit(texts) {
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

        function toast(message, kind) {
            if (typeof window.pgToast === 'function') {
                window.pgToast({ message: message, variant: kind || 'secondary' });
            }
        }

        return {
            t: function (key) {
                var text = Object.prototype.hasOwnProperty.call(texts, key) ? texts[key] : key;

                Array.prototype.slice.call(arguments, 1).forEach(function (value, index) {
                    text = text.split('{' + (index + 1) + '}').join(String(value));
                    // {s1}: the English plural's ending beside the count {1}.
                    text = text.split('{s' + (index + 1) + '}').join((String(value) === '1') ? '' : 's');
                });

                return text;
            },
            el: el,
            icon: icon,
            button: function (className, label, iconName, title) {
                var node = el('button', className);
                node.type = 'button';

                if (iconName) {
                    node.appendChild(icon(iconName, label ? 'me-1' : ''));
                }

                if (label) {
                    node.appendChild(document.createTextNode(label));
                }

                if (title) {
                    node.title = title;
                    node.setAttribute('aria-label', title);
                }

                return node;
            },
            select: function (options, value) {
                var node = el('select', 'pg-input pg-input-sm');

                options.forEach(function (option) {
                    var item = el('option', '', option[1]);
                    item.value = option[0];
                    item.selected = (String(option[0]) === String(value));
                    node.appendChild(item);
                });

                return node;
            },
            toast: toast,
            fail: function (error) {
                toast((error && error.message) ? error.message : (texts.error_generic || ''), 'danger');
            }
        };
    }

    function t() {
        var k = kit();

        return k ? k.t.apply(null, arguments) : String(arguments[0]);
    }

    function clear(node) {
        while (node.firstChild) {
            node.removeChild(node.firstChild);
        }

        return node;
    }

    // ── Reading ──

    // quiet: the List view's rows stay until the new ones are here, with
    // their scroll and focus (a look or a change of the channel's fields
    // asked, not the reader). Answers a promise of the reading.
    function load(target, quiet) {
        var k = kit();
        var self = target || board;

        if (!k || !self) {
            return null;
        }

        var mine = ++self.serial;

        self.late = null;

        if (self.filter) {
            self.filter.refresh();
        }

        // The List view: the Tasks pane's cards, narrowed by the toolbar and
        // the figure chosen; the figures are read on their own.
        if (!self.source && (prefs.view === 'list')) {
            var kept = (quiet && self.list && self.body.contains(self.list.node)) ? self.list.again() : null;

            if (!kept) {
                clear(self.body);
            }

            self.list = kept ? self.list : self.hooks.listInto(self.body, {
                status: prefs.status,
                q: self.q,
                priority: prefs.priority,
                person: self.person,
                mine: prefs.mine,
                figure: self.figure,
                label: self.label || 0,
                field: self.field ? self.field.id : 0,
                fieldValue: self.field ? self.field.value : '',
                onChange: function () {
                    if (self === board) {
                        reload();
                    }
                },
                onClear: narrowed(self) ? function () {
                    if (self === board) {
                        clearFilters(self);
                    }
                } : null
            });
            return Promise.all([kept, k.api('ws_channel_board', boardQuery(self, { figures_only: 1 })).then(function (data) {
                if ((mine === self.serial) && (self === board)) {
                    self.stamp = data.stamp;
                    fieldsOffered(self, data);
                    drawFigures(self, data.figures);
                    automations(self, data.automations);
                    boardShare(self, data.share);
                    boardTaskFields(self, data.task_fields);
                }
            }).catch(function (error) {
                if (self === board) {
                    k.fail(error);
                }
            })]);
        }

        prefs.group = knownGroup(prefs.group);

        // The Timeline view's rows are the columns "By status" draws.
        var reading = self.source ? self.source.load({ all: self.doneAll }) : k.api('ws_channel_board', boardQuery(self, timelineOn(self) ? { group_by: 'status' } : {}));

        return reading.then(function (data) {
            if ((mine !== self.serial) || (self !== board)) {
                return;
            }

            // A card in hand is not drawn away: the answer waits for it.
            if (self.drag || self.lifted) {
                self.late = function () { take(self, data); };
                return;
            }

            take(self, data);
        }).catch(function (error) {
            if (self === board) {
                k.fail(error);
            }
        });
    }

    // The board drawn as the answer has it.
    function take(self, data) {
        // What a column holds past its cards (total): kept apart from them,
        // so its count follows a card moved in or out.
        (data.columns || []).forEach(function (column) {
            column.unread = Math.max(0, (column.total || 0) - column.items.length);
        });

        self.data = data;
        // The cards as read, for a save that fails (asRead()).
        self.readItems = (data.columns || []).map(function (column) { return column.items.slice(); });
        self.stamp = data.stamp;

        if (self.timeline) {
            window.PGWsTimeline.settle(self.timeline);
        }

        drawFigures(self, data.figures);
        draw(self);
        partFocus(self, self.body);
        madeShown(self);

        if (!self.source) {
            fieldsOffered(self, data);
            automations(self, data.automations);
            boardShare(self, data.share);
            boardTaskFields(self, data.task_fields);
        }
    }

    // The card in hand is let go: what waited for that is drawn.
    function released(self) {
        var late = self.late;

        self.late = null;

        if (late && (self === board)) {
            late();
        }
    }

    function timelineOn(self) {
        return !self.source && (prefs.view === 'timeline') && !!window.PGWsTimeline;
    }

    // What the board is asked for: the toolbar's choices and the figure.
    function boardQuery(self, extra) {
        var query = {
            channel_id: self.channel.id,
            group_by: prefs.group,
            priority: prefs.priority,
            person: self.person,
            mine: prefs.mine ? 1 : 0,
            q: self.q,
            cancelled: prefs.cancelled ? 1 : 0,
            done_all: self.doneAll ? 1 : 0,
            figure: self.figure,
            label: self.label || 0,
            field: self.field ? self.field.id : 0,
            field_value: self.field ? self.field.value : ''
        };

        Object.keys(extra).forEach(function (key) {
            query[key] = extra[key];
        });

        // How far "Show more" opened each column, for what it was pressed
        // on: another filter, grouping or figure starts again.
        var asked = JSON.stringify(query);

        if (!query.figures_only) {
            if (self.rowsOf !== asked) {
                self.rowsOf = asked;
                self.rows = {};
            }

            query.rows = self.rows;
        }

        return query;
    }

    // ── A part of the tasks ──

    // How many more cards "Show more" asks for.
    var MORE_CARDS = 200;

    // Every task of a column, its card drawn or not.
    function held(column) {
        return column.items.length + (column.unread || 0);
    }

    // The count in a column's head: a source's column counts the rows its
    // answer left out too (more). A channel's Done column does not: there
    // more is the tasks finished earlier, named by their own button.
    function columnCount(self, column) {
        return held(column) + (self.source ? (column.more || 0) : 0);
    }

    // "50 of 340 tasks" and "Show more" for columns that hold more tasks
    // than cards; null when they show them all. key names the button, which
    // keeps the keyboard's focus after the reading it asked for.
    function partNode(self, columns, key) {
        var k = kit();
        var shown = 0;
        var all = 0;

        columns.forEach(function (column) {
            shown += column.items.length;
            all += held(column);
        });

        if (all <= shown) {
            return null;
        }

        var node = k.el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2 mt-2');
        var more = k.button('pg-button pg-button-quiet pg-button-sm', t('cb_part_more'), 'bi-chevron-down');

        node.appendChild(k.el('span', 'small fg-secondary', t('cb_part', shown, all)));
        more.setAttribute('data-ws-cb-part', key);
        more.addEventListener('click', function () {
            more.disabled = true;
            self.partFocus = key;
            columns.forEach(function (column) {
                if (column.unread) {
                    self.rows[column.key] = column.items.length + MORE_CARDS;
                }
            });
            load(self);
        });
        node.appendChild(more);

        return node;
    }

    // After the reading "Show more" asked for: the focus goes back to it,
    // or, with nothing left to show, to the last card it brought.
    function partFocus(self, pane) {
        var key = self.partFocus;

        self.partFocus = '';

        if (!key || (document.activeElement && (document.activeElement !== document.body))) {
            return;
        }

        var nodes = Array.prototype.filter.call(pane.querySelectorAll('[data-ws-cb-part]'), function (node) {
            return node.getAttribute('data-ws-cb-part') === key;
        });
        var at = -1;

        ((self.data && self.data.columns) || []).forEach(function (column, index) {
            if (column.key === key) {
                at = index;
            }
        });

        if (!nodes.length && (at >= 0) && self.columnNodes[at]) {
            nodes = Array.prototype.slice.call(self.columnNodes[at].querySelectorAll('[data-ws-cb-card]'), -1);
        }

        if (nodes.length) {
            nodes[0].focus({ preventScroll: true });
        }
    }

    function reload() {
        if (board) {
            load(board);

            if (board.hooks.refresh) {
                board.hooks.refresh();
            }
        }
    }

    // ── Drawing ──

    // The four figures: key, icon, tone of the icon tile.
    var FIGURES = [
        ['open', 'bi-list-check', 'pg-tone-blue'],
        ['week', 'bi-calendar-week', 'pg-tone-amber'],
        ['overdue', 'bi-exclamation-circle', 'pg-tone-rose'],
        ['done', 'bi-check2-circle', 'pg-tone-teal']
    ];

    // The figures above both views, drawn once a mount; drawFigures() puts
    // the counts in and marks the one chosen.
    function figuresNode(self) {
        var k = kit();
        var node = k.el('div', 'ws-cb-figures');

        node.setAttribute('role', 'group');
        node.setAttribute('aria-label', t('cb_figures'));
        self.figureNodes = {};

        FIGURES.forEach(function (figure) {
            var key = figure[0];
            var item = k.el('button', 'ws-cb-figure');
            var tile = k.el('span', 'pg-icon-tile pg-icon-tile-lg ' + figure[2]);
            var text = k.el('span', 'ws-cb-figure-text');
            var value = k.el('span', 'ws-cb-figure-value', '–');

            item.type = 'button';
            item.title = t('cb_figure_help');
            item.setAttribute('aria-pressed', 'false');
            tile.appendChild(k.icon(figure[1], ''));
            item.appendChild(tile);
            text.appendChild(value);
            text.appendChild(k.el('span', 'ws-cb-figure-label', t('cb_fig_' + key)));
            item.appendChild(text);
            item.addEventListener('click', function () {
                self.figure = (self.figure === key) ? '' : key;
                self.doneAll = false;
                markFigure(self);
                load(self);
            });

            self.figureNodes[key] = { item: item, value: value };
            node.appendChild(item);
        });

        return node;
    }

    function markFigure(self) {
        Object.keys(self.figureNodes || {}).forEach(function (key) {
            var on = self.figure === key;

            self.figureNodes[key].item.classList.toggle('active', on);
            self.figureNodes[key].item.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    function drawFigures(self, figures) {
        if (!self.figureNodes || !figures) {
            return;
        }

        Object.keys(self.figureNodes).forEach(function (key) {
            self.figureNodes[key].value.textContent = String(figures[key] || 0);
        });
        markFigure(self);
    }

    // The one toolbar of both views, drawn once a mount: the Segmented
    // control, the grouping or the task status, the search, "Only mine",
    // "Filter" and "New task"; what is set behind "Filter" is a tag under
    // it (self.filter.tags).
    function toolbar(self) {
        var k = kit();
        var bar = k.el('nav', 'pg-toolbar ws-bar ws-cb-bar');

        var views = k.form.seg(t('cb_view'), [['board', t('cb_view_board')], ['list', t('cb_view_list')], ['timeline', t('cb_view_timeline')]], function (view) {
            setView(self, view);
        }, 'ws-cb-views');
        var viewIcons = { board: 'bi-kanban', list: 'bi-list-ul', timeline: 'bi-bar-chart-steps' };

        // Each word in its own span: under 768 px the views not chosen show
        // their icon alone, the word kept for screen readers.
        Object.keys(views.items).forEach(function (view) {
            var item = views.items[view];
            var word = k.el('span', 'ws-cb-view-word', item.textContent);

            item.textContent = '';
            item.appendChild(k.icon(viewIcons[view], ''));
            item.appendChild(word);
        });
        self.views = views;
        bar.appendChild(views.node);

        // The grouping, in the Board view: chips, the pressed one filled.
        var groups = k.el('div', 'ws-cb-chips');
        groups.setAttribute('role', 'group');
        groups.setAttribute('aria-label', t('cb_group'));

        GROUPS.forEach(function (key) {
            var item = k.button('ws-cb-chip', t('cb_by_' + key));

            item.setAttribute('data-ws-cb-group', key);
            item.addEventListener('click', function () {
                if (prefs.group !== key) {
                    prefs.group = key;
                    self.current = 0;
                    self.data = null;
                    showView(self);
                    draw(self);
                    load(self);
                }
            });
            groups.appendChild(item);
        });

        self.groups = groups;
        bar.appendChild(groups);

        // The Timeline view's scale, in the place of the grouping.
        var scale = k.form.seg(t('cb_tl_scale'), SCALES.map(function (key) { return [key, t('cb_tl_scale_' + key)]; }), function (key) {
            if (prefs.scale !== key) {
                prefs.scale = key;
                storeScale(key);
                showView(self);
                draw(self);
            }
        }, 'ws-cb-scale');

        self.scale = scale;
        bar.appendChild(scale.node);

        // Open, closed or all tasks, in the List view, as the Tasks tab had;
        // and the channel's tasks in the bin, once the bin is there.
        var statuses = [['open', t('open_tasks')], ['closed', t('closed_tasks')], ['all', t('all_tasks')]];

        if ((k.cfg || {}).task_bin_days) {
            statuses.push(['deleted', t('task_bin_view')]);
        }

        var status = k.form.select(statuses, prefs.status, true);

        status.classList.add('w-auto');
        status.setAttribute('aria-label', t('task_status_filter'));
        status.addEventListener('change', function () {
            prefs.status = status.value;
            load(self);
        });
        self.status = status;
        bar.appendChild(status);

        var grow = k.el('div', 'pg-toolbar-grow');

        bar.appendChild(grow);

        var search = k.bar.search(t('cb_search'), function (value) {
            self.q = String(value).trim();
            load(self);
        });

        search.input.value = self.q;
        self.search = search.input;
        bar.appendChild(search);

        var mine = toggle(self, 'ws-cb-mine', t('cb_mine'), function () { return prefs.mine; }, function (on) { prefs.mine = on; });

        self.mineChip = mine;
        bar.appendChild(mine);

        // The same urgency choice as the planning board and the task lists.
        var urgency = k.priorityFilter(prefs.priority, function (value) {
            prefs.priority = value;
            load(self);
        });

        var people = [[0, t('cb_all_people')], [-1, t('cb_nobody')]];

        (self.channel.members || []).forEach(function (member) {
            people.push([member.id, member.name]);
        });

        var who = k.select(people, self.person);

        who.classList.add('w-auto');
        who.setAttribute('aria-label', t('who'));
        who.addEventListener('change', function () {
            self.person = parseInt(who.value, 10) || 0;
            load(self);
        });

        var cancelled = k.form.switchRow(t('cb_cancelled'), prefs.cancelled);

        cancelled.input.addEventListener('change', function () {
            prefs.cancelled = cancelled.input.checked;
            load(self);
        });

        self.cancelledField = {
            label: t('cb_cancelled'),
            row: cancelled.row,
            tag: function () { return prefs.cancelled ? t('cb_cancelled') : ''; },
            clear: function () { prefs.cancelled = false; cancelled.input.checked = false; }
        };
        // "Show covers" at the foot of "Filter": a way of drawing the cards,
        // not a filter, so it puts no tag under the bar and is not cleared.
        var covers = k.form.switchRow(t('cb_covers'), prefs.covers);

        covers.input.addEventListener('change', function () {
            prefs.covers = covers.input.checked;
            storeCovers(prefs.covers);
            draw(self);
        });

        self.coversField = {
            label: t('cb_covers'),
            row: covers.row,
            tag: function () { return ''; },
            clear: function () {}
        };
        self.filter = k.bar.filter({
            fields: [
                { label: t('priority'), control: urgency, tag: function () { return prefs.priority ? t('priority') + ': ' + k.bar.selectedText(urgency) : ''; }, clear: function () { prefs.priority = ''; urgency.value = ''; } },
                { label: t('who'), control: who, tag: function () { return self.person ? t('who') + ': ' + k.bar.selectedText(who) : ''; }, clear: function () { self.person = 0; who.value = '0'; } },
                labelField(self),
                taskField(self),
                self.cancelledField,
                self.coversField
            ].filter(Boolean),
            onChange: function () { load(self); }
        });
        bar.appendChild(self.filter.slot);

        var auto = autoButton(self);

        bar.appendChild(auto);

        // None where the reader may not write in the channel.
        var add = k.mayWriteIn(self.channel) ? k.button('pg-button pg-button-fill pg-button-sm ws-cb-new', t('new_task'), 'bi-plus-lg') : null;

        if (add) {
            add.addEventListener('click', function () {
                k.openTask(0, self.hooks.taskDefaults ? self.hooks.taskDefaults() : {}, reload);
            });
            bar.appendChild(add);
        }

        // The board's menu "⋯" after "New task" (boardMenuRows()).
        var more = boardMenuButton(self);

        bar.appendChild(more);

        barRows(bar, [views.node, groups, scale.node, status, grow, search, mine, self.filter.slot, auto, add, more], [search, add, more], [views.node, groups, scale.node, status, mine, self.filter.slot, auto]);

        return bar;
    }

    // Under 768 px the bar is two rows (ui/phone-bars-one-row.md): the
    // search with "New task", then the tools on one line that scrolls
    // sideways. The parts are moved, not reordered with CSS, so Tab follows
    // what is drawn; from 768 px up they are one wrapping bar again.
    function barRows(bar, wide, headParts, toolParts) {
        var k = kit();
        var head = k.el('div', 'ws-cb-bar-head');
        var tools = k.el('div', 'ws-cb-bar-tools');
        var query = window.matchMedia ? window.matchMedia('(max-width: 767.98px)') : null;

        // A part the reader is not offered ("New task") is null.
        wide = wide.filter(Boolean);
        headParts = headParts.filter(Boolean);

        function arrange() {
            if (!bar.isConnected && bar.parentNode) {
                stop();
                return;
            }

            var focused = document.activeElement;
            var narrow = !!(query && query.matches);

            if (narrow) {
                headParts.forEach(function (part) { head.appendChild(part); });
                toolParts.forEach(function (part) { tools.appendChild(part); });
                wide.forEach(function (part) {
                    if ((headParts.indexOf(part) < 0) && (toolParts.indexOf(part) < 0)) {
                        part.remove();
                    }
                });
                bar.appendChild(head);
                bar.appendChild(tools);
            } else {
                wide.forEach(function (part) { bar.appendChild(part); });
                head.remove();
                tools.remove();
            }

            if (focused && (focused !== document.activeElement) && bar.contains(focused)) {
                focused.focus();
            }
        }

        function stop() {
            if (query.removeEventListener) {
                query.removeEventListener('change', arrange);
            } else {
                query.removeListener(arrange);
            }
        }

        if (query) {
            if (query.addEventListener) {
                query.addEventListener('change', arrange);
            } else {
                query.addListener(arrange);
            }
        }

        arrange();
    }

    // The toolbar's parts for the view and grouping chosen: the pressed
    // segment and chip, the grouping or the task status, and "Show the
    // cancelled ones" only while the board is by status.
    function showView(self) {
        var list = prefs.view === 'list';
        var timeline = prefs.view === 'timeline';

        Object.keys(self.views.items).forEach(function (view) {
            self.views.items[view].setAttribute('aria-pressed', (view === prefs.view) ? 'true' : 'false');
        });
        Object.keys(self.scale.items).forEach(function (key) {
            self.scale.items[key].setAttribute('aria-pressed', (key === prefs.scale) ? 'true' : 'false');
        });
        Array.prototype.forEach.call(self.groups.children, function (item) {
            var on = item.getAttribute('data-ws-cb-group') === prefs.group;

            item.classList.toggle('active', on);
            item.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        self.groups.hidden = list || timeline;
        self.scale.node.hidden = !timeline;
        self.status.hidden = !list;
        self.cancelledField.off = list || (!timeline && (prefs.group !== 'status'));
        self.coversField.off = list || timeline;
        self.filter.refresh();
    }

    function setView(self, view) {
        if (prefs.view === view) {
            return;
        }

        prefs.view = view;
        storeView(view);
        showView(self);
        draw(self);
        load(self);

        if (self.hooks.viewChanged) {
            self.hooks.viewChanged();
        }
    }

    // Is the List narrowed by the figure, the search, "Only mine" or
    // "Filter"? Open, closed or all is the list's kind, not a filter.
    function narrowed(self) {
        return !!(self.figure || self.q || prefs.mine || self.filter.isSet());
    }

    // "Clear" of a List its filters left empty: every one of them goes, the
    // choice of open, closed or all stays.
    function clearFilters(self) {
        self.filter.reset();
        self.q = '';
        self.search.value = '';
        prefs.mine = false;
        self.mineChip.show();
        self.figure = '';
        markFigure(self);
        load(self);
        self.search.focus();
    }

    // A switch of the toolbar as a chip: a button that says whether it is
    // on; on a phone its icon alone, its word kept for screen readers.
    function toggle(self, id, label, isOn, set) {
        var k = kit();
        var chip = k.bar.label(k.button('ws-cb-chip', label, 'bi-person'));

        chip.id = id;
        chip.show = show;

        function show() {
            chip.classList.toggle('active', isOn());
            chip.setAttribute('aria-pressed', isOn() ? 'true' : 'false');
        }

        show();
        chip.addEventListener('click', function () {
            set(!isOn());
            show();
            load(self);
        });

        return chip;
    }

    function draw(self) {
        var k = kit();
        var pane = self.body;
        var hadFocus = focusedCard(pane);
        var active = document.activeElement;
        var hadBar = (active && pane.contains(active)) ? parseInt(active.getAttribute('data-ws-btl-bar'), 10) || 0 : 0;
        var elsewhere = !!active && (active !== document.body) && !hadBar;
        var hadPart = timelineOn(self) ? window.PGWsTimeline.focusedPart(pane) : '';
        // The columns stay scrolled sideways as they were.
        var scrolled = (self.colsNode && pane.contains(self.colsNode)) ? self.colsNode.scrollLeft : 0;

        // A column menu open on the old columns goes with them.
        if (self.stageMenu) {
            self.stageMenu.changed = false;
            stageMenuClose(self, false);
        }

        self.adding = false;
        // The cards are drawn anew: none of them is in hand.
        self.lifted = null;

        // The add line somebody types in stays where it is in the page, with
        // its column: taken out and put back, it would lose the focus, a
        // word being composed and the phone's keyboard.
        var typed = lineTyped(self);

        clearBut(pane, typed ? self.colsNode : null);

        // The List view draws itself once its tasks are read (load()).
        if (!self.source && (prefs.view === 'list')) {
            return;
        }

        if (!self.data) {
            pane.appendChild(k.el('div', 'small fg-secondary', t('loading')));
            return;
        }

        if (timelineOn(self)) {
            // A board read for another grouping waits for its own read.
            if (self.data.group_by !== 'status') {
                pane.appendChild(k.el('div', 'small fg-secondary', t('loading')));
                return;
            }

            self.timeline = self.timeline || window.PGWsTimeline.freshState();
            // The bar that had the keyboard keeps it, as a card does.
            self.timeline.focusId = window.PGWsTimeline.focusAfter(self.timeline.focusId, hadBar, elsewhere);
            self.timeline.focusPart = hadPart;

            // The Timeline empties its own place when it draws itself again;
            // what it does not show yet is said under it.
            var grid = k.el('div');
            var rest = partNode(self, self.data.columns || [], 'timeline');

            pane.appendChild(grid);

            if (rest) {
                pane.appendChild(rest);
            }

            window.PGWsTimeline.draw(grid, {
                k: k,
                t: t,
                data: self.data,
                scale: prefs.scale,
                state: self.timeline,
                open: function (item) { openCard(self, item); },
                // A row held (item) or let go (null): what is read meanwhile
                // waits, and near an edge the page scrolls.
                hold: function (item) {
                    self.drag = item ? { item: item } : null;

                    if (item) {
                        edgeStart(self, grid, null, false);
                    } else {
                        edgeStop(self);
                        released(self);
                    }
                },
                // The dates of a bar held (item) or let go (null): what is
                // read meanwhile waits.
                still: function (item) {
                    self.drag = item ? { item: item } : null;

                    if (!item) {
                        released(self);
                    }
                },
                near: function (x, y) {
                    if (self.edge) {
                        self.edge.move(x, y);
                    }
                },
                // A row put down, as a card dropped on the Board; null where
                // no place is kept.
                place: placing(self) ? function (item, from, to, after, before) {
                    self.drag = null;
                    edgeStop(self);
                    place(self, item, from, to, after, before);
                    draw(self);
                } : null,
                // A bar moved: saved as the board's date column saves, the
                // newest copy of a repeating task asking about the copies
                // after it; putBack when nothing was saved, saved before the
                // board is read again.
                move: function (request, putBack, saved) {
                    function go(series) {
                        if (series) {
                            request.data.series = series;
                        }

                        k.moveTask(request.data, false, function () {
                            saved();
                            reload();
                        }, request.action, null, putBack);
                    }

                    if (!request.series) {
                        go('');
                        return;
                    }

                    k.askSeries().then(function (series) {
                        if (series) {
                            go(series);
                        } else {
                            putBack();
                        }
                    });
                },
                again: function () { drawWhenFree(self); }
            });
            return;
        }

        var columns = self.data.columns || [];

        if (self.current >= columns.length) {
            self.current = 0;
        }

        // A table's board on a phone shows one column at a time, picked
        // here; the channel's columns scroll sideways.
        var picker = k.select(columns.map(function (column, index) {
            return [index, column.title + ' (' + columnCount(self, column) + ')'];
        }), self.current);
        picker.classList.add('w-auto', 'ws-cb-picker', 'mb-3');
        picker.setAttribute('aria-label', t('cb_column'));
        picker.addEventListener('change', function () {
            self.current = parseInt(picker.value, 10) || 0;
            Array.prototype.forEach.call(self.colsNode.children, function (node, index) {
                node.classList.toggle('ws-cb-col-current', index === self.current);
            });
        });
        if (self.source && (self.source.picker !== false)) {
            pane.appendChild(picker);
        }

        var cols = typed ? self.colsNode : k.el('div');
        // What the next column goes before: the column kept, until its turn.
        var ahead = typed ? typed.section : null;

        cols.className = 'ws-cb-cols ws-cb-by-' + self.data.group_by;
        self.colsNode = cols;
        self.columnNodes = [];
        clearBut(cols, ahead);

        columns.forEach(function (column, index) {
            if (typed && (column === typed.column)) {
                columnNode(self, column, index, typed.section);
                ahead = null;
            } else {
                cols.insertBefore(columnNode(self, column, index), ahead);
            }

            if (stageAddsAfter(self, column)) {
                cols.insertBefore(stageAddNode(self), ahead);
            }
        });

        // "By label" with only "No label": "Make labels" beside it, shown
        // when the store offers the first labels to this reader.
        if ((self.data.group_by === 'label') && (columns.length === 1) && self.channel && self.channel.id && window.PGWsTaskLabels && window.PGWsTaskLabels.makeButton) {
            cols.appendChild(window.PGWsTaskLabels.makeButton(k, self.channel.id, function () { load(self); }));
        }

        if (!typed) {
            pane.appendChild(cols);
        }

        if (scrolled) {
            cols.scrollLeft = scrolled;
        }

        // A card more above the line typed in does not push it out of sight.
        if (typed && typed.seen) {
            typed.line.node.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }

        self.live = k.el('div', 'visually-hidden');
        self.live.setAttribute('aria-live', 'assertive');
        pane.appendChild(self.live);

        // The card that had the keyboard keeps it after a new reading.
        if (hadFocus) {
            var again = cols.querySelector('[data-ws-cb-card="' + hadFocus + '"]');

            if (again) {
                again.focus();
            }
        }
    }

    // The card of the board that holds the keyboard's focus now, '' when
    // the focus is elsewhere (the search, a field, the task drawer): only
    // that card takes the focus back after a new reading.
    function focusedCard(pane) {
        var node = document.activeElement;

        return (node && (node !== pane) && pane.contains(node)) ? (node.getAttribute('data-ws-cb-card') || '') : '';
    }

    // kept: the column's node as it stands, filled anew around its add line,
    // which stays in the page (draw()).
    function columnNode(self, column, index, kept) {
        var k = kit();
        var node = kept || k.el('section');
        var line = lineIn(self, column) ? lineOf(self, column) : null;
        // What the next part goes before: the line kept, until its turn.
        var ahead = kept ? line.node : null;
        var head = k.el('header', 'ws-cb-col-head');

        node.className = 'ws-cb-col' + (index === self.current ? ' ws-cb-col-current' : '') + ((column.drop === null) ? ' ws-cb-nodrop' : '');
        clearBut(node, ahead);
        node.setAttribute('aria-label', column.title);

        if (column.person) {
            var face = k.avatar(column.person, '1.4rem');
            face.classList.add('ws-cb-face');
            head.appendChild(face);
        } else if (column.stage && !self.source) {
            // A column of the channel's board: the dot in the column's tone.
            head.appendChild(k.el('span', 'ws-cb-dot ws-cb-tone-' + column.stage.tone));
        } else if ((!self.source && (self.data.group_by === 'status')) || column.dot) {
            // A status column: the status's dot.
            head.appendChild(k.el('span', 'ws-cb-dot ws-cb-dot-' + column.key));
        } else if (column.label && window.PGWsTaskLabels) {
            // "By label": the dot in the label's tone, gray for "No label".
            head.appendChild(k.el('span', 'ws-cb-dot ws-lb-dot ' + window.PGWsTaskLabels.toneClass(column.label.tone)));
        } else {
            var mark = k.icon(column.icon || 'bi-columns', 'ws-cb-col-icon');

            // A table's status choice keeps its own colour.
            if (column.color) {
                mark.style.color = column.color;
            }

            head.appendChild(mark);
        }

        head.appendChild(k.el('span', 'ws-cb-col-title', column.title));
        head.appendChild(stageCount(self, column));

        // A new task with the column's value: its status, its person, its day.
        if (column.add && self.data.can_post) {
            var add = k.button('pg-icon-button pg-icon-button-sm ws-cb-add', '', 'bi-plus-lg', t('cb_add'));
            add.addEventListener('click', function () { newTask(self, column); });
            head.appendChild(add);
        }

        if (stageManaged(self, column)) {
            head.appendChild(stageMenuButton(self, column, node));
        }

        node.insertBefore(head, ahead);

        // The rules tied to a status column, each one quiet line.
        ruleLines(self, column).forEach(function (text) {
            var rule = k.el('div', 'ws-cb-rule');

            rule.appendChild(k.icon('bi-lightning-charge-fill', ''));
            rule.appendChild(k.el('span', '', text));
            node.insertBefore(rule, ahead);
        });

        var list = k.el('div', 'ws-cb-list');
        list.setAttribute('role', 'list');

        if (!column.items.length) {
            list.appendChild(k.el('div', 'ws-cb-empty', t('cb_empty')));
        }

        column.items.forEach(function (item) {
            list.appendChild(cardNode(self, item, column, index));
        });

        // The dashed drop place, shown while a card is over this column. A
        // board that keeps a card's place opens it at the pointer instead
        // (placeAt()), a ranked one where the board's order puts the card.
        if ((!self.source || self.source.slots) && (column.drop !== null) && !placing(self) && !ranked(self)) {
            var slot = k.el('div', 'ws-cb-slot');

            slot.setAttribute('aria-hidden', 'true');
            slot.appendChild(k.icon('bi-arrow-down-short', ''));
            slot.appendChild(document.createTextNode(dropText(self, column)));
            list.appendChild(slot);
        }

        node.insertBefore(list, ahead);

        var part = partNode(self, [column], column.key);

        if (part) {
            node.insertBefore(part, ahead);
        }

        if (line && !kept) {
            node.appendChild(line.node);
        }

        if (column.more) {
            var more = k.button('pg-button pg-button-ghost pg-button-sm align-self-start mt-2', t('cb_more_done', column.more));
            more.addEventListener('click', function () {
                self.doneAll = true;
                load(self);
            });
            node.appendChild(more);
        }

        // Dropped here with the mouse; on a board that keeps a card's place,
        // between the cards the pointer is over, its own column too. Set as
        // properties: a node filled anew takes the new column's in their place.
        node.ondragover = function (event) {
            if (self.drag && (column.drop !== null) && ((self.drag.column !== index) || placing(self))) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'move';
                node.classList.add('ws-cb-drop');

                if (placing(self)) {
                    placeAt(self, list, column, index, pointerBefore(self, list, event.clientY));
                } else if (ranked(self)) {
                    placeAt(self, list, column, index, rankBefore(list, column, self.drag.item));
                }

                markInSight(self, list);
            }
        };
        node.ondragleave = function (event) {
            if (!node.contains(event.relatedTarget)) {
                node.classList.remove('ws-cb-drop');

                if (self.placeNode && (self.placeNode.parentNode === list)) {
                    placeOff(self);
                }
            }
        };
        node.ondrop = function (event) {
            event.preventDefault();
            node.classList.remove('ws-cb-drop');

            if (self.drag) {
                var drag = self.drag;

                self.drag = null;

                if (placing(self)) {
                    dropAtPlace(self, drag, list, index);
                } else {
                    move(self, drag.item, drag.column, index);
                }
            }
        };

        self.columnNodes.push(node);

        return node;
    }

    // What dropping a card on a column does, in its words.
    function dropText(self, column) {
        switch (self.data.group_by) {
            case 'person':
                return (column.drop > 0) ? t('cb_drop_person', column.title) : t('cb_drop_nobody');

            case 'date':
                return (column.drop === '') ? t('cb_drop_no_date') : t('cb_drop_date', column.title);

            case 'label':
                return column.drop ? t('lb_drop', column.title) : t('lb_drop_none');
        }

        // A column the channel made itself: the column, not only a status.
        if (column.stage && (column.stage.id > 0)) {
            return t('cb_drop_stage', column.title);
        }

        return t('cb_drop_status', column.title);
    }

    function cardNode(self, item, column, columnIndex) {
        var k = kit();
        var card = k.el('div', 'ws-cb-card ws-cb-' + item.kind + (item.priority ? ' ws-cb-pri-' + item.priority : '') + ((item.kind === 'task' && !item.open) ? ' ws-cb-closed ws-cb-s-' + item.status : ''));
        var key = item.kind + ':' + item.id;

        card.tabIndex = 0;
        card.setAttribute('role', 'listitem');
        card.setAttribute('data-ws-cb-card', key);
        card.setAttribute('aria-label', (item.number ? item.number + ' ' : '') + item.title);

        if (item.kind === 'task') {
            taskCard(card, item);
        } else {
            rowCard(card, item);
        }

        var movable = !!item.can_edit;

        if (movable) {
            card.draggable = true;
            card.addEventListener('dragstart', function (event) {
                self.drag = { item: item, column: columnIndex, card: card, height: card.offsetHeight };
                card.classList.add('ws-cb-dragging');
                edgeStart(self, self.colsNode, self.colsNode, true);
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', String(item.id));

                // The card leaves its place, which stays open under the
                // pointer; after the browser has taken the drag's picture.
                if (placing(self)) {
                    window.setTimeout(function () {
                        if (self.drag && (self.drag.card === card)) {
                            placeAt(self, card.parentNode, column, columnIndex, card);
                            card.style.display = 'none';
                        }
                    }, 0);
                }
            });
            card.addEventListener('dragend', function () {
                card.classList.remove('ws-cb-dragging');
                card.style.display = '';
                self.drag = null;
                edgeStop(self);
                placeOff(self);
                self.columnNodes.forEach(function (node) { node.classList.remove('ws-cb-drop'); });
                released(self);
            });
        }

        // A task card carries its tag: dragged into a writing box, the tag
        // goes in there (workspace_ref_drag.js); the board's own places
        // keep taking the card's own drag.
        if ((item.kind === 'task') && window.PGWsRefDrag) {
            window.PGWsRefDrag.mark(card, 'task', item.id, item.title, 'bi-check2-square');
        }

        card.addEventListener('click', function () { openCard(self, item); });
        card.addEventListener('keydown', function (event) { cardKey(self, event, card, item, columnIndex, movable); });

        if ((item.kind === 'task') && takesDrops(self)) {
            fileDropCard(self, card, item, key);
        }

        // A card picked up with Space and left with the mouse goes back, as
        // Esc puts it: held, it kept the board from taking live changes.
        card.addEventListener('blur', function () {
            if (self.lifted && (self.lifted.item === item)) {
                putBack(self, card);
            }
        });

        // A source's task cards take the menu it builds, with a way to put
        // the card in another column ("Move to…").
        var menu = null;

        if ((item.kind === 'task') && self.source && self.source.menu) {
            menu = function () {
                return self.source.menu(item, function (drop) {
                    moveToDrop(self, item, columnIndex, drop);
                }, placeMoveItems(self, item, columnIndex));
            };
        } else if (item.kind === 'task') {
            menu = function () {
                return k.taskMenu(window.PGWsMyTasks.parts.menuTask(item), reload, stageMoveItems(self, item, columnIndex).concat(placeMoveItems(self, item, columnIndex)));
            };
        }

        if (menu) {
            k.onContext(card, menu);

            if (item.can_edit && k.ctxMenu) {
                moreButton(k, card, item, menu);
            }
        }

        return card;
    }

    // The card's "⋯" at the right end of its first line, for a task the
    // reader may change: the menu the right mouse button opens, under the
    // button with its right edge on the button's. Hidden at rest, shown
    // while the card is pointed at or holds the focus; always on a phone.
    function moreButton(k, card, item, menu) {
        var end = card.querySelector('.ws-cb-card-end');
        var more = k.button('pg-icon-button pg-icon-button-sm ws-cb-more', '', 'bi-three-dots', t('cv_more', item.number || item.title));

        if (!end) {
            return;
        }

        if (k.menuButton) {
            k.menuButton(more);
        }

        more.draggable = false;
        more.addEventListener('click', function (event) {
            var box = more.getBoundingClientRect();

            event.stopPropagation();

            if (k.menuSource) {
                k.menuSource(card);
            }

            k.ctxMenu(Math.max(8, box.right - 220), box.bottom + 4, menu());
        });
        // Enter and Space press the button, not the card.
        more.addEventListener('keydown', function (event) {
            event.stopPropagation();
        });
        end.appendChild(more);
    }

    // ── A file dropped on a card (board D) ──
    // Files dragged from the computer over the channel's Board, or over a
    // source's that takes them (files: true, My Tasks' Board): the card
    // under the pointer takes a ring and shows what a drop does (the cover
    // place for a picture, a line at its foot for another file); the drop
    // is sent as the drawer's "Add a file" by PGWsTaskCover.drop(). A card
    // being moved never shows these, and the columns' drop places never
    // show for files.

    // Whether the cards drawn take files: the channel Board's own columns
    // ("Board", not "List" or "Timeline", where the channel's drop into the
    // message box stays), and a source that asked for them.
    function takesDrops(self) {
        return self.source ? !!self.source.files : (prefs.view === 'board');
    }

    function fileDragged(self, event) {
        return takesDrops(self) && !!window.PGWsTaskCover && !!event.dataTransfer && window.PGWsTaskCover.dropTakes(event.dataTransfer.types, !!self.drag);
    }

    // Whether files dragged over this node are the Board's: the channel
    // screen then leaves its "drop to add to a message" overlay out.
    function takesFiles(target) {
        return !!(board && !board.source && (prefs.view === 'board') && target && board.pane.contains(target) && document.body.contains(board.pane));
    }

    // A source's board mixes channels: its card takes a file when its task
    // is in one, and the server says who may post there.
    function fileDropTaken(self, item, key) {
        return window.PGWsTaskCover.dropCard(item, {
            can_post: self.source ? (item.channel_id > 0) : !!(self.data && self.data.can_post),
            source: !takesDrops(self),
            phone: !!(window.matchMedia && window.matchMedia(PHONE).matches),
            busy: !!self.dropping[key]
        });
    }

    // Takes the ring and the drop's part off the card that had them.
    function fileOverEnd(self) {
        var over = self.fileOver;

        self.fileOver = null;

        if (over) {
            over.card.classList.remove('ws-cb-file-over', 'ws-cb-file-cover');

            if (over.part) {
                over.part.remove();
            }
        }
    }

    function fileOverStart(self, card, picture) {
        if (self.fileOver && (self.fileOver.card === card) && (self.fileOver.picture === picture)) {
            return;
        }

        fileOverEnd(self);

        var k = kit();
        var cover = card.querySelector('.ws-cb-cover');
        var part;

        if (picture) {
            // Over a cover shown: its picture dimmed under the same words.
            part = k.el('div', 'ws-cb-drop-place' + (cover ? ' ws-cb-drop-over' : ' ws-cb-cover'));
            part.appendChild(k.icon('bi-image', ''));
            part.appendChild(k.el('span', '', t('cv_drop_cover')));
            card.insertBefore(part, card.firstChild);
            card.classList.toggle('ws-cb-file-cover', !!cover);
        } else {
            part = k.el('div', 'ws-cb-drop-foot');
            part.appendChild(k.icon('bi-paperclip', ''));
            part.appendChild(k.el('span', '', t('cv_drop_file')));
            card.appendChild(part);
        }

        part.setAttribute('aria-hidden', 'true');
        card.classList.add('ws-cb-file-over');
        self.fileOver = { card: card, picture: picture, part: part };
    }

    // What the card shows while its files are on their way: the picture
    // at once in the cover's place with a bar along its foot, or the foot
    // line with the bar for another file.
    function fileDropView(self, card, key) {
        var k = kit();
        var part = null;
        var bar = null;
        var url = '';
        var replaced = null;

        return {
            start: function (picture) {
                self.dropping[key] = true;
                bar = k.el('span', 'ws-cb-drop-bar');
                bar.appendChild(k.el('b'));

                if (picture && window.URL && URL.createObjectURL) {
                    var cover = card.querySelector('.ws-cb-cover');
                    var img = k.el('img');

                    url = URL.createObjectURL(picture);
                    img.src = url;
                    img.alt = '';
                    part = k.el('div', 'ws-cb-cover ws-cb-drop-up');
                    part.appendChild(img);
                    part.appendChild(bar);

                    if (cover) {
                        replaced = cover;
                        cover.replaceWith(part);
                    } else {
                        card.insertBefore(part, card.firstChild);
                    }
                } else {
                    part = k.el('div', 'ws-cb-drop-foot ws-cb-drop-up');
                    part.appendChild(k.icon('bi-paperclip', ''));
                    part.appendChild(k.el('span', '', t('uploading')));
                    part.appendChild(bar);
                    card.appendChild(part);
                }

                card.setAttribute('aria-busy', 'true');
            },
            progress: function (loaded, total) {
                if (bar && total) {
                    bar.firstChild.style.width = Math.min(100, Math.round(loaded * 100 / total)) + '%';
                }
            },
            end: function () {
                delete self.dropping[key];
                card.removeAttribute('aria-busy');

                // A refusal gives the card back the cover it showed.
                if (part && replaced && part.parentNode) {
                    part.replaceWith(replaced);
                } else if (part) {
                    part.remove();
                }

                if (url) {
                    URL.revokeObjectURL(url);
                }
            }
        };
    }

    function fileDropCard(self, card, item, key) {
        card.addEventListener('dragover', function (event) {
            if (!fileDragged(self, event) || !fileDropTaken(self, item, key)) {
                return;
            }

            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            fileOverStart(self, card, window.PGWsTaskCover.dragPicture(event.dataTransfer.items));
        });
        card.addEventListener('dragleave', function (event) {
            if (self.fileOver && (self.fileOver.card === card) && !card.contains(event.relatedTarget)) {
                fileOverEnd(self);
            }
        });
        card.addEventListener('drop', function (event) {
            if (!fileDragged(self, event)) {
                return;
            }

            event.preventDefault();
            fileOverEnd(self);

            var files = event.dataTransfer.files;
            var k = kit();

            if (!files || !files.length || !fileDropTaken(self, item, key) || !k.readHelpers) {
                return;
            }

            window.PGWsTaskCover.drop(k.readHelpers(), item, files, fileDropView(self, card, key), reload);
        });
    }

    // Over the rest of the Board tab files are refused ("not allowed"), so the
    // browser does not open a file dropped beside a card.
    function fileDropBoard(self, node) {
        node.addEventListener('dragover', function (event) {
            if (!event.defaultPrevented && fileDragged(self, event)) {
                event.preventDefault();
                event.dataTransfer.dropEffect = 'none';

                if (self.fileOver && !self.fileOver.card.contains(event.target)) {
                    fileOverEnd(self);
                }
            }
        });
        node.addEventListener('dragleave', function (event) {
            if (!event.relatedTarget || !node.contains(event.relatedTarget)) {
                fileOverEnd(self);
            }
        });
        node.addEventListener('drop', function (event) {
            if (fileDragged(self, event)) {
                event.preventDefault();
                fileOverEnd(self);
            }
        });
    }

    function taskCard(card, item) {
        var k = kit();
        var top = k.el('div', 'ws-cb-card-top');
        var end = k.el('span', 'ws-cb-card-end');

        // The cover: the picture chosen in the task's "Files", else its first
        // one, across the card's top; a channel's Board and My Tasks' Board
        // send it.
        if (item.cover && prefs.covers) {
            var cover = k.el('img', 'ws-cb-cover');

            cover.src = item.cover;
            cover.alt = '';
            cover.loading = 'lazy';
            cover.decoding = 'async';
            cover.draggable = false;
            card.appendChild(cover);
            card.classList.add('ws-cb-has-cover');
        }

        top.appendChild(k.el('span', 'ws-cb-number', item.number));

        if (item.status === 'done') {
            var check = k.icon('bi-check-circle-fill', 'ws-cb-done-mark');
            check.title = t('cb_done');
            top.appendChild(check);
        }

        if (item.recurring) {
            var repeat = k.icon('bi-arrow-repeat', 'ws-cb-flag');
            repeat.title = t('cb_repeating');
            top.appendChild(repeat);
        }

        if (item.reminder) {
            var bell = k.icon('bi-bell', 'ws-cb-flag');
            bell.title = t('cb_reminder');
            top.appendChild(bell);
        }

        // On the status board the column says the status; elsewhere the card
        // does.
        if (!board || board.data.group_by !== 'status') {
            end.appendChild(k.el('span', 'ws-cb-status ws-s-' + item.status, item.status_label));
        }

        // Urgent and high as a small chip with a flag, at the right.
        if (item.priority === 'urgent' || item.priority === 'high') {
            var flag = k.el('span', 'ws-cb-priority ws-cb-priority-' + item.priority);

            flag.appendChild(k.icon('bi-flag-fill', ''));
            flag.appendChild(document.createTextNode(item.priority_label));
            end.appendChild(flag);
        }

        top.appendChild(end);
        card.appendChild(top);

        // My Tasks' Board: a notification about the task, the look's unread
        // dot after its title, named with the number of its lines. Title and
        // dot share a row, so a title cut to its lines never hides the dot.
        if (item.notice > 0) {
            var titleRow = k.el('div', 'ws-cb-title-row');
            var dot = k.el('span', 'pg-unread-dot ws-cb-dot');

            dot.title = t('mt_notices', item.notice);
            dot.setAttribute('role', 'img');
            dot.setAttribute('aria-label', dot.title);
            titleRow.appendChild(k.el('div', 'ws-cb-title', item.title));
            titleRow.appendChild(dot);
            card.appendChild(titleRow);
        } else {
            card.appendChild(k.el('div', 'ws-cb-title', item.title));
        }

        // The labels as tone chips, three and "+n" (workspace_task_labels.js).
        var labels = window.PGWsTaskLabels ? window.PGWsTaskLabels.chips(item.labels, 3, t('lb_labels')) : null;

        // Outside its own column (My Tasks' Board, a source whose columns
        // are the five statuses; "By person", "By date") the card names the
        // channel's column it stands in, before the labels; never inside it
        // (channel_stages.php).
        if (item.stage_chip && (!board || board.source || (board.data.group_by !== 'status'))) {
            if (!labels) {
                labels = k.el('span', 'ws-lb-chips');
            }

            labels.insertBefore(window.PGWsMyTasks.parts.stage(item, k), labels.firstChild);
        }

        if (labels) {
            labels.classList.add('ws-cb-labels');
            card.appendChild(labels);
        }

        // The fields marked "On the card", a badge each under the labels
        // (workspace_task_fields.js), on both boards.
        if (window.PGWsTaskFields && item.field_line && item.field_line.length) {
            card.appendChild(window.PGWsTaskFields.cardLine(item.field_line));
        }

        var meta = k.el('div', 'ws-cb-meta');

        // The due date as a chip: amber for today and tomorrow, rose with
        // the days late, green with a check once the task is closed.
        if (item.due_date) {
            var tone = item.due_tone || '';
            var due = k.el('span', 'ws-cb-due' + (tone ? ' ws-cb-due-' + tone : ''));
            var late = (tone === 'late') ? ((item.due_late === 1) ? t('cb_late_one') : t('cb_late', item.due_late)) : '';

            due.appendChild(k.icon((tone === 'done') ? 'bi-check2' : 'bi-calendar3', ''));
            due.appendChild(k.el('span', 'ws-cb-due-text', late || item.due_label));
            meta.appendChild(due);
        }

        if (item.progress) {
            var share = k.el('span', 'ws-cb-progress');
            var bar = k.el('span', 'progress ws-cb-progress-bar');
            var fill = k.el('span', 'progress-bar');
            var shareText = t('progress_text', item.progress.done, item.progress.total, item.progress.percent);

            // The bar is named with the sentence; the title only serves the mouse.
            bar.setAttribute('role', 'progressbar');
            bar.setAttribute('aria-label', shareText);
            bar.setAttribute('aria-valuemin', '0');
            bar.setAttribute('aria-valuemax', '100');
            bar.setAttribute('aria-valuenow', String(item.progress.percent));
            fill.style.width = item.progress.percent + '%';
            bar.appendChild(fill);
            share.appendChild(bar);
            share.appendChild(document.createTextNode(item.progress.done + '/' + item.progress.total));
            share.title = shareText;
            meta.appendChild(share);
        }

        // The notes and the files, as a task row counts them.
        if (item.notes_count) {
            meta.appendChild(window.PGWsMyTasks.parts.notes(item, k, 'ws-cb-notes'));
        }

        if (item.files_count) {
            meta.appendChild(window.PGWsMyTasks.parts.files(item, k, 'ws-cb-notes ws-cb-files'));
        }

        // The assistant or agent holding the task, as a task row shows it
        // (workspace_task_delegate.js; not on a table's board).
        if (item.delegate_name && window.PGWsTaskDelegate && k.avatar) {
            window.PGWsTaskDelegate.rowTag(meta, item, k);
        }

        if (item.assignees.length) {
            var faces = k.avatarStack('ws-cb-faces', item.assignees, 4);

            // The stack is row-reverse: the count goes in first to sit last.
            if (item.assignees.length > 4) {
                faces.insertBefore(k.el('span', 'ws-cb-more-faces', '+' + (item.assignees.length - 4)), faces.firstChild);
            }

            meta.appendChild(faces);
        }

        if (meta.childNodes.length) {
            card.appendChild(meta);
        }
    }

    // A table row: its title and a few of its other cells.
    function rowCard(card, item) {
        var k = kit();
        var top = k.el('div', 'ws-cb-card-top');

        top.appendChild(k.el('span', 'ws-cb-number', item.number));
        card.appendChild(top);
        card.appendChild(k.el('div', 'ws-cb-title', item.title));

        (item.lines || []).forEach(function (line) {
            var sub = k.el('div', 'ws-cb-sub');

            sub.appendChild(k.el('span', 'fg-secondary', line.label + ': '));
            sub.appendChild(document.createTextNode(line.text));
            card.appendChild(sub);
        });
    }

    // ── Acting ──

    function openCard(self, item) {
        var k = kit();

        if (self.source) {
            self.source.open(item);
        } else {
            k.openTask(item.id, null, reload);
        }
    }

    // What a new task of the column starts with: the channel's own part and
    // the column's person or day.
    function columnDefaults(self, column) {
        var defaults = self.hooks.taskDefaults();
        var add = column.add || {};

        if (!column.label) {
            Object.keys(add).forEach(function (key) {
                if (key !== 'status') {
                    defaults[key] = add[key];
                }
            });
        }

        return defaults;
    }

    // A new task starts as "to do", with no label; one made in another
    // column goes there once it is saved. The task stands either way, so a
    // refusal is only said.
    function columnTakes(self, column, taskId) {
        var k = kit();
        var add = column.add || {};
        var write = null;

        if (column.label) {
            if ((add.labels || []).length) {
                write = k.api('ws_task_labels', { task_id: taskId, labels: add.labels });
            }
        } else if (add.stage && ((add.status !== 'todo') || !column.stage.first)) {
            // A column of the channel's own: the task goes to that column.
            write = k.api('ws_task_stage', { task_id: taskId, stage: add.stage });
        } else if (add.status && (add.status !== 'todo')) {
            write = k.api('ws_task_status', { task_id: taskId, status: add.status });
        }

        return (write || Promise.resolve()).catch(k.fail);
    }

    // "New task" for the column; title fills it, saved runs once it is made.
    function newTask(self, column, title, saved) {
        var defaults = columnDefaults(self, column);

        if (title) {
            defaults.title = title;
        }

        kit().openTask(0, defaults, function (taskId) {
            if (saved) {
                saved();
            }

            (taskId ? columnTakes(self, column, taskId) : Promise.resolve()).then(reload);
        });
    }

    // ── The line at a column's foot ──
    // "Add a task…": a title and Enter make a task with what the column
    // stands for, and the line is free for the next title. My Tasks' line
    // (addLine() in workspace_my_tasks.js) for a column.

    function clearBut(node, kept) {
        Array.prototype.slice.call(node.childNodes).forEach(function (child) {
            if (child !== kept) {
                node.removeChild(child);
            }
        });
    }

    // Whether a column has the line: one a task can be added to, for a
    // reader who may write in the channel.
    function lineIn(self, column) {
        return !!(column.add && self.data.can_post && !self.source);
    }

    function lineKey(self, column) {
        return self.data.group_by + ':' + column.key;
    }

    // The column's line, one for as long as the board is open: what is typed
    // in it outlives every new reading.
    function lineOf(self, column) {
        var key = lineKey(self, column);

        self.lines[key] = self.lines[key] || addLine(self);
        self.lines[key].stands(column);

        return self.lines[key];
    }

    // The line that has the focus as the board is drawn again, with the
    // column's node it stands in; null for none, or when the board drawn now
    // has no such column.
    function lineTyped(self) {
        if (self.source || !self.data || (prefs.view !== 'board') || !self.colsNode || !self.body.contains(self.colsNode)) {
            return null;
        }

        var found = null;

        (self.data.columns || []).forEach(function (column) {
            var line = lineIn(self, column) ? self.lines[lineKey(self, column)] : null;

            if (line && line.node.contains(document.activeElement) && self.colsNode.contains(line.node)) {
                var box = line.node.getBoundingClientRect();

                found = { line: line, column: column, section: line.node.parentNode, seen: (box.top >= 0) && (box.bottom <= window.innerHeight) };
            }
        });

        return found;
    }

    var lineCount = 0;

    function addLine(self) {
        var k = kit();
        var node = k.el('div', 'ws-cb-line');
        var field = k.el('div', 'pg-input ws-cb-line-field');
        var input = k.el('input');
        var open = k.button('pg-icon-button pg-icon-button-sm ws-cb-line-open', '', 'bi-box-arrow-up-right', t('new_task'));
        // Polite live regions: a refusal, and where a new card stands, are
        // read out while the field keeps the focus.
        var note = k.el('div', 'ws-cb-line-note');
        var said = k.el('div', 'visually-hidden');
        var column = null;
        // Titles entered and not answered yet, the first one being saved.
        var waiting = [];
        // Refused titles that are not in the field: { title, message }.
        var lost = [];
        // The refused title that is back in the field.
        var back = null;

        lineCount += 1;
        note.id = 'ws-cb-line-note-' + lineCount;
        note.setAttribute('aria-live', 'polite');
        said.setAttribute('aria-live', 'polite');

        input.type = 'text';
        input.maxLength = 255;
        input.autocomplete = 'off';
        input.placeholder = t('mt_add');
        input.setAttribute('enterkeyhint', 'enter');
        input.setAttribute('aria-describedby', note.id);

        field.appendChild(k.icon('bi-plus-lg', 'ws-cb-line-icon'));
        field.appendChild(input);
        field.appendChild(open);
        node.appendChild(field);
        node.appendChild(note);
        node.appendChild(said);

        // What was refused, under the field in the server's words.
        function notes() {
            clear(note);

            if (back) {
                note.appendChild(k.el('div', 'pg-field-help pg-field-error', back.message));
                input.setAttribute('aria-invalid', 'true');
            } else {
                input.removeAttribute('aria-invalid');
            }

            lost.forEach(function (one) {
                note.appendChild(k.el('div', 'pg-field-help pg-field-error', t('mt_add_lost', one.title, one.message)));
            });

            // Below the screen's edge the reason would not be seen.
            if (note.firstChild && node.contains(document.activeElement)) {
                node.scrollIntoView({ block: 'nearest', inline: 'nearest' });
            }
        }

        // Nothing is on its way: a refused title goes back to an empty field.
        function settled() {
            open.disabled = false;
            node.removeAttribute('aria-busy');

            if (!input.value.trim() && lost.length) {
                back = lost.shift();
                input.value = back.title;
            }

            notes();
        }

        function refused(title, message) {
            // The line is not on the screen any more: said in a notice.
            if (!document.body.contains(node)) {
                k.toast(t('mt_add_lost', title, message), 'danger');
            }

            lost.push({ title: title, message: message });
        }

        // The drawer saved the title: it is not waiting here any more.
        function drawerSaved(title) {
            if (input.value.trim() === title) {
                input.value = '';
                back = null;
            }

            lost = lost.filter(function (one) { return one.title !== title; });
            settled();
        }

        function openDrawer(title) {
            newTask(self, column, title, function () { drawerSaved(title); });
        }

        // Saves the first title waiting, then the next: one task a title, in
        // the order they were entered.
        function next() {
            var one = waiting[0];
            var asks = null;

            var data = columnDefaults(self, one.column);

            data = { title: one.title, channel_id: data.channel_id, department_id: data.department_id, assignees: data.assignees, due_date: data.due_date };

            Object.keys(data).forEach(function (key) {
                if (data[key] === undefined) {
                    delete data[key];
                }
            });

            k.api('ws_task_save', data).then(function (result) {
                // A clash with somebody's leave or load: "New task" shows it
                // and asks. It asks for one title; the ones after it say why.
                if (result.needs_confirm) {
                    refused(one.title, ((result.check && result.check.items) || []).map(function (item) { return item.message; }).join(' ') || t('error_generic'));
                    asks = one.title;
                    return null;
                }

                return columnTakes(self, one.column, result.task_id).then(function () {
                    made(self, { id: result.task_id, title: one.title, column: one.column, say: function (text) { said.textContent = text; } });
                });
            }).catch(function (error) {
                refused(one.title, (error && error.message) ? error.message : t('error_generic'));
            }).then(function () {
                waiting.shift();

                if (waiting.length) {
                    notes();
                    next();
                    return;
                }

                settled();

                if (asks && (self === board) && document.body.contains(node)) {
                    openDrawer(asks);
                }
            });
        }

        // The rest of the pill is the field too.
        field.addEventListener('click', function (event) {
            if ((event.target !== input) && !open.contains(event.target)) {
                input.focus();
            }
        });

        open.addEventListener('click', function () { openDrawer(input.value.trim()); });

        input.addEventListener('input', function () {
            if (back) {
                back = null;
                notes();
            }
        });

        input.addEventListener('keydown', function (event) {
            // A key that belongs to a word being composed.
            if (event.isComposing || (event.keyCode === 229)) {
                return;
            }

            var title = input.value.trim();

            if (event.key === 'Enter') {
                event.preventDefault();

                if (title) {
                    input.value = '';
                    back = null;
                    notes();
                    open.disabled = true;
                    node.setAttribute('aria-busy', 'true');
                    waiting.push({ title: title, column: column });

                    if (waiting.length === 1) {
                        next();
                    }
                }

                return;
            }

            // The line is left; what is typed stays in it.
            if (event.key === 'Escape') {
                event.stopPropagation();
                input.blur();
                return;
            }

            // Not while a title is being saved: the drawer would open over
            // its answer.
            if ((event.key === 'Tab') && title && !waiting.length && !event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey) {
                event.preventDefault();
                openDrawer(title);
            }
        });

        return {
            node: node,
            stands: function (now) {
                column = now;
                input.setAttribute('aria-label', t('cb_add') + ': ' + now.title);
            }
        };
    }

    // A task the line made: the board is read again, and madeShown() says
    // where its card stands.
    function made(self, task) {
        if ((self !== board) || (prefs.view !== 'board') || !document.body.contains(self.pane)) {
            kit().toast(t('task_created'), 'success');
        } else {
            self.made.push(task);
        }

        if (self === board) {
            reload();
        }
    }

    // The cards of the tasks just made are on the board: their place is read
    // out. One the filters or a long column leave out is told by a notice.
    function madeShown(self) {
        self.made.splice(0).forEach(function (task) {
            var at = -1;
            var column = ((prefs.view === 'board') ? self.data.columns : []).filter(function (one) { return one.key === task.column.key; })[0];

            ((column && column.items) || []).forEach(function (item, index) {
                if (Number(item.id) === Number(task.id)) {
                    at = index;
                }
            });

            if (at < 0) {
                kit().toast(t('task_created'), 'success');
                return;
            }

            task.say(task.title + '. ' + t('cb_dropped', column.title) + '. ' + t('cb_place_at', at + 1, held(column)));
        });
    }

    // A card put in the column whose drop value is drop, from a menu.
    function moveToDrop(self, item, fromIndex, drop) {
        var columns = (self.data && self.data.columns) || [];

        for (var index = 0; index < columns.length; index++) {
            if (columns[index].drop === drop) {
                move(self, item, fromIndex, index);
                return;
            }
        }
    }

    // A card put in another column: what that column stands for is written
    // on the task, by the action that changes that part of it.
    function move(self, item, fromIndex, toIndex) {
        var k = kit();
        var columns = self.data.columns;
        var from = columns[fromIndex];
        var to = columns[toIndex];

        if (!from || !to || (fromIndex === toIndex)) {
            return;
        }

        if ((to.drop === null) || (to.drop === undefined)) {
            k.toast(t('cb_no_drop'), 'warning');
            return;
        }

        // A source writes the move itself; the board is read again either
        // way, so a refused move shows where the card really is.
        if (self.source) {
            self.source.move(item, to.drop).then(function (message) {
                if (message) {
                    k.toast(message, 'success');
                }

                reload();
            }).catch(function (error) {
                k.fail(error);
                reload();
            });
            return;
        }

        switch (self.data.group_by) {
            case 'status':
                k.api((to.stage && (to.stage.id > 0)) ? 'ws_task_stage' : 'ws_task_status', (to.stage && (to.stage.id > 0)) ? { task_id: item.id, stage: to.drop } : { task_id: item.id, status: to.drop }).then(function () {
                    k.toast(t('task_saved'), 'success');
                    reload();
                }).catch(k.fail);
                break;

            case 'person':
                // A person's column swaps the column's person for that one;
                // "Nobody yet" takes every person off, as its drop place says.
                var people = (to.drop > 0) ? item.assignees.map(function (person) { return person.id; }).filter(function (id) {
                    return id !== from.drop;
                }) : [];

                if ((to.drop > 0) && (people.indexOf(to.drop) === -1)) {
                    people.push(to.drop);
                }

                // The clash check and its question, as the planning board
                // asks them when work is handed over.
                k.moveTask({ task_id: item.id, assignees: people }, false, reload, 'ws_task_save');
                break;

            case 'date':
                if (to.drop === '') {
                    if (item.recurring) {
                        k.toast(t('cb_no_date_repeat'), 'warning');
                        return;
                    }

                    k.moveTask({ task_id: item.id, due_date: '' }, false, reload, 'ws_task_save');
                    return;
                }

                var day = { task_id: item.id, date: to.drop };

                if (!item.series_latest || (item.due_date === to.drop)) {
                    k.moveTask(day, false, reload);
                    return;
                }

                // The newest copy of a repeating task: that copy, or the
                // ones after it too - the planning board's question.
                k.askSeries().then(function (series) {
                    if (series) {
                        day.series = series;
                        k.moveTask(day, false, reload);
                    }
                });
                break;

            case 'label':
                // The column's label put on, the one it came from taken off;
                // the eleventh label is refused in the store's words.
                k.api('ws_task_labels', { task_id: item.id, add: to.drop, remove: from.drop }).then(function () {
                    k.toast(t('task_saved'), 'success');
                    reload();
                }).catch(function (error) {
                    k.fail(error);
                    reload();
                });
                break;
        }
    }

    // ── A card dropped between two (includes/workspace/board_place.php) ──
    // "By status" of a channel's Board keeps the place a card is put at,
    // the same for every reader: while a card is dragged, the place it will
    // take opens at the pointer, the card's size; the drop writes the
    // column and the place in one save (ws_task_place), and a refusal puts
    // the card back with the board read again. My Tasks' Board does the same
    // under "Mine", writing the reader's own place through source.place().
    function placing(self) {
        return !!(self.data && self.data.can_place) && (!self.source || !!self.source.place);
    }

    // A board whose cards keep its own order (My Tasks' other views): a
    // drag changes the column alone, and the place that opens is where that
    // order puts the card, by the rank each card carries.
    function ranked(self) {
        return !!(self.source && self.data && self.data.ranked);
    }

    // The card of the column a ranked card stands above, null at the end.
    function rankBefore(list, column, item) {
        var next = column.items.filter(function (entry) { return entry.rank > item.rank; })[0];

        return next ? cardOf(list, next) : null;
    }

    function cardOf(list, item) {
        return list.querySelector('[data-ws-cb-card="' + item.kind + ':' + item.id + '"]');
    }

    // A column's cards without the one in hand.
    function others(column, item) {
        return column.items.filter(function (entry) {
            return !((entry.kind === item.kind) && (entry.id === item.id));
        });
    }

    // The card the place opens above: the first one shown whose middle is
    // under the pointer; null for the column's end.
    function pointerBefore(self, list, y) {
        var cards = list.querySelectorAll('.ws-cb-card');

        for (var i = 0; i < cards.length; i++) {
            if ((self.drag && (cards[i] === self.drag.card)) || (cards[i].style.display === 'none')) {
                continue;
            }

            var box = cards[i].getBoundingClientRect();

            if (y < box.top + (box.height / 2)) {
                return cards[i];
            }
        }

        return null;
    }

    // Opens the place in list, above the card before (null: at the end),
    // the size of the card in hand; dashed and worded as the column's drop
    // place. Moved only when it stands elsewhere, so it does not flicker.
    function placeAt(self, list, column, index, before) {
        var k = kit();
        var node = self.placeNode;
        var height = (self.drag && self.drag.height) || (self.lifted && self.lifted.height) || 54;

        if (!list) {
            return;
        }

        if (!node) {
            node = k.el('div', 'ws-cb-slot ws-cb-place');
            node.setAttribute('aria-hidden', 'true');
            self.placeNode = node;
        }

        if (node.getAttribute('data-ws-cb-col') !== String(index)) {
            clear(node);

            // In its own column the place speaks of nothing but itself.
            if (!(self.drag && (self.drag.column === index)) && !(self.lifted && (self.lifted.item && (columnOfLifted(self) === index)))) {
                node.appendChild(k.icon('bi-arrow-down-short', ''));
                node.appendChild(document.createTextNode(dropText(self, column)));
            }

            node.setAttribute('data-ws-cb-col', String(index));
        }

        node.style.minHeight = height + 'px';
        node.style.display = 'flex';

        if ((node.parentNode === list) && (node.nextSibling === before)) {
            return;
        }

        list.insertBefore(node, before);
    }

    // The column the lifted card stands in.
    function columnOfLifted(self) {
        var columns = (self.data && self.data.columns) || [];

        for (var i = 0; i < columns.length; i++) {
            if (columns[i].items.indexOf(self.lifted.item) !== -1) {
                return i;
            }
        }

        return -1;
    }

    function placeOff(self) {
        if (self.placeNode && self.placeNode.parentNode) {
            self.placeNode.parentNode.removeChild(self.placeNode);
        }

        if (self.placeNode) {
            self.placeNode.removeAttribute('data-ws-cb-col');
            self.placeNode.style.marginTop = '';
        }
    }

    // ── The view moves while a card is held ──
    // Near an edge the page scrolls up and down and the board's own strip
    // sideways, for the mouse and for a finger's drag (the browser's own,
    // begun by a long press): both send dragover with the pointer's place,
    // again and again while it rests. One code for the channel's Board, My
    // Tasks' and a workflow table's.
    var EDGE = 72;
    var EDGE_SLOW = 120;
    var EDGE_FAST = 1400;
    // How long the last dragover counts: past it the pointer left the window.
    var EDGE_HOLD = 500;

    // The speed in px a second for a pointer at `at` between the edges start
    // and end, minus toward start; 0 away from both. Faster the nearer the
    // edge, fastest on it and a zone's width past it (the bar over the
    // page's top); a short stretch has narrower zones and a lower top speed,
    // so a phone's columns, one a screen, do not run past. Pure.
    function edgeSpeed(at, start, end) {
        var zone = Math.min(EDGE, (end - start) / 5);
        var near = Math.min(at - start, end - at);
        var fast = Math.min(EDGE_FAST, (end - start) * 1.6);

        if ((zone <= 0) || (near >= zone) || (near < -zone)) {
            return 0;
        }

        var speed = EDGE_SLOW + ((fast - EDGE_SLOW) * (1 - (Math.max(near, 0) / zone)));

        return ((at - start) < (end - at)) ? -speed : speed;
    }

    // What scrolls the board up and down: the pane around it, else the page.
    function pageOf(cols) {
        for (var node = cols.parentElement; node && (node !== document.body); node = node.parentElement) {
            if (/auto|scroll/.test(window.getComputedStyle(node).overflowY) && (node.scrollHeight > node.clientHeight + 1)) {
                return node;
            }
        }

        return document.scrollingElement || document.documentElement;
    }

    // The top and bottom of what is seen of it, under the panel's fixed bar.
    function pageView(page) {
        var bar = document.querySelector('.software-navbar.fixed-top');
        var top = bar ? Math.max(0, bar.getBoundingClientRect().bottom) : 0;
        var box = (page === (document.scrollingElement || document.documentElement)) ? null : page.getBoundingClientRect();

        return {
            top: box ? Math.max(top, box.top) : top,
            bottom: box ? Math.min(window.innerHeight, box.bottom) : window.innerHeight
        };
    }

    // node: what stands in the page scrolled up and down; cols: the strip
    // scrolled sideways, null for none; drags: the browser's own drag tells
    // the pointer's place, else whoever holds the row does (edge.move()).
    function edgeStart(self, node, cols, drags) {
        edgeStop(self);

        var edge = self.edge = { cols: cols, page: pageOf(node), x: 0, y: 0, seen: 0, last: 0, top: 0, left: 0, frame: 0, over: null, move: null };

        edge.move = function (x, y) {
            edge.x = x;
            edge.y = y;
            edge.seen = window.performance.now();

            if (!edge.frame) {
                edge.last = edge.seen;
                edge.top = edge.page.scrollTop;
                edge.left = cols ? cols.scrollLeft : 0;
                edge.frame = window.requestAnimationFrame(function (now) { edgeStep(self, edge, now); });
            }
        };

        if (drags) {
            edge.over = function (event) { edge.move(event.clientX, event.clientY); };
            document.addEventListener('dragover', edge.over, true);
        }

        // Snapping would pull each small step back.
        if (cols) {
            cols.classList.add('ws-cb-held');
        }
    }

    function edgeStop(self) {
        var edge = self.edge;

        self.edge = null;

        if (edge) {
            window.cancelAnimationFrame(edge.frame);

            if (edge.over) {
                document.removeEventListener('dragover', edge.over, true);
            }

            if (edge.cols) {
                edge.cols.classList.remove('ws-cb-held');
            }
        }
    }

    // Moves node by `by` px. Chromium scrolls by itself in the outermost
    // pixels: what it moved since `was` counts, or the two would add up.
    // Whole pixels, since a browser may drop the rest of each step.
    function edgeMove(node, key, by, was) {
        var moved = node[key] - was;
        var rest = Math.round(((by * moved) > 0) ? by - moved : by);

        if ((by * rest) > 0) {
            node[key] += rest;
        }

        return node[key];
    }

    function edgeStep(self, edge, now) {
        edge.frame = 0;

        if ((self.edge !== edge) || !self.drag || (edge.over && (now - edge.seen > EDGE_HOLD))) {
            return;
        }

        var seconds = Math.max(0, Math.min(now - edge.last, 50)) / 1000;
        var view = pageView(edge.page);
        var strip = edge.cols ? edge.cols.getBoundingClientRect() : null;
        var down = edgeSpeed(edge.y, view.top, view.bottom);
        var side = (strip && (edge.y >= strip.top) && (edge.y <= strip.bottom)) ? edgeSpeed(edge.x, Math.max(0, strip.left), Math.min(window.innerWidth, strip.right)) : 0;

        edge.last = now;

        edge.top = edgeMove(edge.page, 'scrollTop', down * seconds, edge.top);

        if (strip) {
            edge.left = edgeMove(edge.cols, 'scrollLeft', side * seconds, edge.left);
        }

        if (down || side) {
            edge.frame = window.requestAnimationFrame(function (next) { edgeStep(self, edge, next); });
        }
    }

    // The drop mark at a column's end stands above the pointer, out of sight
    // where the page is scrolled far down a taller column beside it: it moves
    // down the empty part of its column to where it is seen.
    function markInSight(self, list) {
        var mark = list.querySelector('.ws-cb-slot');
        var next = mark ? mark.nextElementSibling : null;

        if (!mark || !self.edge) {
            return;
        }

        mark.style.marginTop = '';

        // The held card itself, not drawn, may stand under it.
        while (next && !next.offsetHeight) {
            next = next.nextElementSibling;
        }

        var short = pageView(self.edge.page).top + 8 - mark.getBoundingClientRect().top;

        if (!next && (short > 0)) {
            mark.style.marginTop = Math.min(short, Math.max(0, list.parentNode.getBoundingClientRect().bottom - list.getBoundingClientRect().bottom)) + 'px';
        }
    }

    // The keyboard's place: opened in the column chosen, before the card
    // that stands at lifted.place without the one in hand.
    function keyPlace(self, lifted, card) {
        var column = self.data.columns[lifted.target];
        var list = self.columnNodes[lifted.target] && self.columnNodes[lifted.target].querySelector('.ws-cb-list');
        var rest = others(column, lifted.item);
        var at = rest[lifted.place];
        var before = at ? cardOf(list, at) : null;

        lifted.height = card.offsetHeight;

        // Where it stands already: no place opens.
        if ((lifted.target === columnOfLifted(self)) && (lifted.place === lifted.from)) {
            placeOff(self);
            return;
        }

        placeAt(self, list, column, lifted.target, before);
    }

    // The keyboard's place on a ranked board: where the order puts the card
    // in the column chosen, none in its own.
    function keyRank(self, lifted, card, columnIndex) {
        var column = self.data.columns[lifted.target];
        var list = self.columnNodes[lifted.target].querySelector('.ws-cb-list');

        lifted.height = card.offsetHeight;

        if ((lifted.target === columnIndex) || (column.drop === null)) {
            placeOff(self);
            return;
        }

        placeAt(self, list, column, lifted.target, rankBefore(list, column, lifted.item));
    }

    // The mouse's drop: the cards on either side of the open place name
    // where it goes. Put there at once; the board is read again after.
    function dropAtPlace(self, drag, list, toIndex) {
        var node = self.placeNode;

        if (!node || (node.parentNode !== list)) {
            move(self, drag.item, drag.column, toIndex);
            return;
        }

        var near = function (from, way) {
            for (var at = from[way]; at; at = at[way]) {
                if ((at !== drag.card) && at.classList.contains('ws-cb-card')) {
                    return at;
                }
            }

            return null;
        };
        var cardId = function (at) {
            return at ? parseInt(String(at.getAttribute('data-ws-cb-card')).split(':')[1], 10) || 0 : 0;
        };
        var above = near(node, 'previousElementSibling');
        var below = near(node, 'nextElementSibling');
        var after = cardId(above);
        var before = cardId(below);
        var rest = others(self.data.columns[toIndex], drag.item);
        var from = self.data.columns[drag.column].items.indexOf(drag.item);
        var still = (toIndex === drag.column) && ((rest[from - 1] ? rest[from - 1].id : 0) === after) && ((rest[from] ? rest[from].id : 0) === before);

        list.insertBefore(drag.card, node);
        drag.card.style.display = '';
        placeOff(self);

        if (!still) {
            place(self, drag.item, drag.column, toIndex, after, before);
            // Drawn once the drag has ended (dragend), on its own card.
            self.late = function () { draw(self); };
        }
    }

    // Puts a card in a column's cards as the save will: under after, else
    // above before, else first.
    function putIn(self, item, to, after, before) {
        self.data.columns.forEach(function (column) { column.items = others(column, item); });

        var ids = to.items.map(function (entry) { return entry.id; });
        var at = after ? ids.indexOf(after) + 1 : 0;

        if (!at && before) {
            at = Math.max(0, ids.indexOf(before));
        }

        to.items.splice(at, 0, item);
    }

    // The cards back in the order last read.
    function asRead(self) {
        self.data.columns.forEach(function (column, index) {
            column.items = ((self.readItems || [])[index] || column.items).slice();
        });

        drawWhenFree(self);
    }

    // The board drawn again, once nothing is in hand.
    function drawWhenFree(self) {
        if (self.drag || self.lifted) {
            self.late = self.late || function () { draw(self); };
        } else {
            draw(self);
        }
    }

    // Writes a card's column and its place among the cards after and
    // before (0: none), then reads the board again. The card stands there at
    // once, so the next one can be moved before the answer; the saves go one
    // after the other, since each names its neighbours as the last left them.
    function place(self, item, fromIndex, toIndex, after, before) {
        var k = kit();
        var data = self.data;
        var to = data.columns[toIndex];

        if (!to || (to.drop === null) || (to.drop === undefined)) {
            k.toast(t('cb_no_drop'), 'warning');
            reload();
            return;
        }

        var write = function () {
            return self.source ? self.source.place(item, to.drop, after, before) : k.api('ws_task_place', { task_id: item.id, stage: to.drop, after: after, before: before });
        };
        var written = function () {
            if (--self.writing === 0) {
                reload();
            }
        };

        // A reading asked before this drop does not know it.
        ++self.serial;
        self.late = null;
        self.writing++;
        putIn(self, item, to, after, before);

        self.writes = self.writes.then(write).then(function () {
            if (fromIndex !== toIndex) {
                k.toast(t('task_saved'), 'success');
            }

            written();
        }).catch(function (error) {
            k.fail(error);

            if ((self === board) && (self.data === data)) {
                asRead(self);
            }

            written();
        });
    }

    // "Move up" and "Move down" in a card's menu on a phone, where a card
    // is not dragged: one place in its column.
    function placeMoveItems(self, item, columnIndex) {
        var column = self.data && self.data.columns && self.data.columns[columnIndex];

        if (!placing(self) || !item.can_edit || !column || !(window.matchMedia && window.matchMedia(PHONE).matches)) {
            return [];
        }

        var items = column.items;
        var at = items.indexOf(item);
        var out = [];

        if (at > 0) {
            out.push({
                label: t('cb_move_up'),
                icon: 'bi-arrow-up',
                action: function () {
                    place(self, item, columnIndex, columnIndex, (at > 1) ? items[at - 2].id : 0, items[at - 1].id);
                    draw(self);
                }
            });
        }

        if ((at >= 0) && (at < items.length - 1)) {
            out.push({
                label: t('cb_move_down'),
                icon: 'bi-arrow-down',
                action: function () {
                    place(self, item, columnIndex, columnIndex, items[at + 1].id, (at + 2 < items.length) ? items[at + 2].id : 0);
                    draw(self);
                }
            });
        }

        return out.length ? ['-'].concat(out) : [];
    }

    // The keyboard: Enter opens a card; Space picks it up, the arrows choose
    // a column, Enter puts it down, Esc leaves it. Up and down go from card
    // to card, left and right from column to column.
    function cardKey(self, event, card, item, columnIndex, movable) {
        var lifted = self.lifted;
        var columns = self.data.columns;

        if (lifted && (lifted.item === item)) {
            if ((event.key === 'ArrowRight') || (event.key === 'ArrowLeft')) {
                event.preventDefault();

                var next = lifted.target + ((event.key === 'ArrowRight') ? 1 : -1);

                if ((next >= 0) && (next < columns.length)) {
                    lifted.target = next;
                    markTarget(self, next);
                    say(self, t('cb_target', columns[next].title));

                    if (lifted.place !== undefined) {
                        lifted.place = Math.min(lifted.place, others(columns[next], item).length);
                        keyPlace(self, lifted, card);
                    } else if (ranked(self)) {
                        keyRank(self, lifted, card, columnIndex);
                    }
                }
            } else if (((event.key === 'ArrowUp') || (event.key === 'ArrowDown')) && (lifted.place !== undefined)) {
                event.preventDefault();

                var step = lifted.place + ((event.key === 'ArrowDown') ? 1 : -1);

                if ((step >= 0) && (step <= others(columns[lifted.target], item).length)) {
                    lifted.place = step;
                    keyPlace(self, lifted, card);
                    say(self, t('cb_place_at', step + 1, others(columns[lifted.target], item).length + 1 + (columns[lifted.target].unread || 0)));
                }
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                self.lifted = null;
                card.classList.remove('ws-cb-lifted');
                markTarget(self, -1);
                placeOff(self);

                if (lifted.place !== undefined) {
                    var rest = others(columns[lifted.target], item);
                    var after = (lifted.place > 0) ? rest[lifted.place - 1].id : 0;
                    var before = (lifted.place < rest.length) ? rest[lifted.place].id : 0;

                    if ((lifted.target !== columnIndex) || (lifted.place !== lifted.from)) {
                        place(self, item, columnIndex, lifted.target, after, before);
                        draw(self);
                        say(self, t('cb_dropped', columns[lifted.target].title));
                    } else {
                        released(self);
                        say(self, t('cb_cancel_move'));
                    }
                } else if (lifted.target !== columnIndex) {
                    say(self, t('cb_dropped', columns[lifted.target].title));
                    move(self, item, columnIndex, lifted.target);
                } else {
                    released(self);
                    say(self, t('cb_cancel_move'));
                }
            } else if (event.key === 'Escape' || event.key === 'Tab') {
                if (event.key === 'Escape') {
                    event.preventDefault();
                    event.stopPropagation();
                }

                putBack(self, card);
            }

            return;
        }

        if (event.key === 'Enter') {
            event.preventDefault();
            openCard(self, item);
        } else if ((event.key === ' ') && movable) {
            event.preventDefault();
            self.lifted = { item: item, target: columnIndex };
            card.classList.add('ws-cb-lifted');

            // A board that keeps a card's place: up and down choose one.
            if (placing(self)) {
                self.lifted.from = columns[columnIndex].items.indexOf(item);
                self.lifted.place = self.lifted.from;
                say(self, t('cb_lifted_place', item.title));
            } else {
                say(self, t('cb_lifted', item.title));
            }
        } else if ((event.key === 'ArrowDown') || (event.key === 'ArrowUp')) {
            event.preventDefault();

            var sibling = (event.key === 'ArrowDown') ? card.nextElementSibling : card.previousElementSibling;

            if (sibling && sibling.classList.contains('ws-cb-card')) {
                sibling.focus();
            }
        } else if ((event.key === 'ArrowRight') || (event.key === 'ArrowLeft')) {
            event.preventDefault();

            var step = (event.key === 'ArrowRight') ? 1 : -1;

            for (var i = columnIndex + step; (i >= 0) && (i < self.columnNodes.length); i += step) {
                var first = self.columnNodes[i].querySelector('.ws-cb-card');

                if (first) {
                    first.focus();
                    break;
                }
            }
        }
    }

    // The card in hand goes back where it was, nothing written.
    function putBack(self, card) {
        self.lifted = null;
        card.classList.remove('ws-cb-lifted');
        markTarget(self, -1);
        placeOff(self);
        released(self);
        say(self, t('cb_cancel_move'));
    }

    function markTarget(self, index) {
        self.columnNodes.forEach(function (node, i) {
            node.classList.toggle('ws-cb-drop', i === index);
        });

        // On a phone the column being chosen is the one shown.
        if ((index >= 0) && self.colsNode) {
            self.columnNodes.forEach(function (node, i) {
                node.classList.toggle('ws-cb-col-current', i === index);
            });
        } else if (self.colsNode) {
            self.columnNodes.forEach(function (node, i) {
                node.classList.toggle('ws-cb-col-current', i === self.current);
            });
        }
    }

    function say(self, text) {
        if (self.live) {
            self.live.textContent = text;
        }
    }

    // ── A channel's own columns (includes/workspace/channel_stages.php) ──

    var PHONE = '(max-width: 767.98px)';

    // Whether the person may manage this column ("By status" of a channel).
    function stageManaged(self, column) {
        return !self.source && !!column.stage && !!(self.data.stages && self.data.stages.can_manage);
    }

    // The count in its pill; with a work limit "7/5", amber when over it.
    // Nothing is refused over the limit.
    function stageCount(self, column) {
        var k = kit();
        var count = columnCount(self, column);
        var limit = (column.stage && column.stage.takes_limit) ? (column.stage.work_limit || 0) : 0;
        var pill = k.el('span', 'ws-cb-col-count' + ((limit && (count > limit)) ? ' ws-cb-over' : ''), limit ? (count + '/' + limit) : String(count));

        if (limit) {
            pill.title = t('cb_limit_count', count, limit);
        }

        return pill;
    }

    // "Add a column" stands after the last column of "Waiting".
    function stageAddsAfter(self, column) {
        return stageManaged(self, column) && self.data.stages.can_add && (column.stage.status === 'waiting') && column.stage.last;
    }

    // The column's write, then the board read again. The column's facts
    // are kept in data while a menu stays open, so the menu reads them.
    function stageWrite(self, action, data) {
        var k = kit();

        data.channel_id = self.channel.id;

        return k.api(action, data).catch(function (error) {
            k.fail(error);
            load(self);
            throw error;
        });
    }

    // ── The board's menu "⋯" ──

    // The board's share facts from its read: the open link or null, and
    // whether this reader may make one; the "⋯" shows while a row is there.
    function boardShare(self, share) {
        self.share = share || null;

        if (self.moreNode) {
            self.moreNode.hidden = !boardMenuRows(self).length;
        }
    }

    // "Task fields" in the board's menu, for who may define the channel's
    // fields (workspace_task_fields.js); the board follows its changes
    // (followFields()).
    function boardTaskFields(self, on) {
        self.taskFields = !!on && !!window.PGWsTaskFields;

        if (self.moreNode) {
            self.moreNode.hidden = !boardMenuRows(self).length;
        }
    }

    function boardTaskFieldsRows(self) {
        if (!self.taskFields) {
            return [];
        }

        return [{ icon: 'bi-sliders2', label: t('tf_title'), press: function () {
            window.PGWsTaskFields.open(self.channel.id);
        } }];
    }

    // The rows of the board's menu, each { icon, label, press, tone } or a
    // { info, line } entry that takes no press. A step that adds a row to
    // the menu adds it here: "Share the board…" while no link is open, or
    // the open link's two lines and "Stop sharing" under a hairline.
    function boardMenuRows(self) {
        var rows = boardTaskFieldsRows(self);
        var share = self.share;

        if (share && share.open) {
            rows.push({ rule: true });
            rows.push({ info: t('sl_until', share.open.until), line: share.open.opened, icon: 'bi-link-45deg' });

            if (share.open.can_revoke) {
                rows.push({ icon: 'bi-x-circle', label: t('sl_stop'), tone: 'bad', press: function () { boardShareStop(self); } });
            }
        } else if (share && share.can_make) {
            rows.push({ icon: 'bi-link-45deg', label: t('cb_share_board'), press: function () { boardShareDialog(self); } });
        }

        // No hairline above the first row.
        while (rows.length && rows[0].rule) {
            rows.shift();
        }

        return rows;
    }

    function boardMenuButton(self) {
        var k = kit();
        var button = k.button('pg-icon-button pg-icon-button-sm ws-cb-more', '', 'bi-three-dots', t('cb_board_menu'));

        button.setAttribute('aria-haspopup', 'menu');
        button.setAttribute('aria-expanded', 'false');
        button.hidden = !boardMenuRows(self).length;
        button.addEventListener('click', function (event) {
            event.stopPropagation();

            if (self.stageMenu && (self.stageMenu.button === button)) {
                stageMenuClose(self, true);
                return;
            }

            boardMenuOpen(self, button);
        });
        self.moreNode = button;

        return button;
    }

    // The menu hangs under "⋯", its right edge on the button's; a bottom
    // sheet at phone width. It shares the column menu's layer and closing.
    function boardMenuOpen(self, button) {
        var k = kit();
        var phone = window.matchMedia && window.matchMedia(PHONE).matches;
        var layer = k.el('div', phone ? 'ws-cb-sheet-layer' : 'ws-cb-menu-layer');
        var menu = k.el('div', 'ws-cb-menu ws-cb-board-menu' + (phone ? ' ws-cb-sheet' : ''));
        var open = { button: button, layer: layer, changed: false };

        stageMenuClose(self, false);
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', t('cb_board_menu'));

        if (phone) {
            menu.appendChild(k.el('div', 'ws-cb-sheet-grab'));
        }

        boardMenuRows(self).forEach(function (entry) {
            if (entry.rule) {
                menu.appendChild(k.el('div', 'ws-cb-mi-rule'));
                return;
            }

            if (entry.info) {
                var info = k.el('div', 'ws-cb-mi ws-cb-mi-info');
                var words = k.el('div', 'ws-cb-mi-words');

                info.setAttribute('role', 'none');
                info.appendChild(k.icon(entry.icon, ''));
                words.appendChild(k.el('span', '', entry.info));
                words.appendChild(k.el('small', '', entry.line));
                info.appendChild(words);
                menu.appendChild(info);
                return;
            }

            var item = k.el('button', 'ws-cb-mi' + (entry.tone ? ' ws-cb-mi-' + entry.tone : ''));

            item.type = 'button';
            item.setAttribute('role', 'menuitem');
            item.appendChild(k.icon(entry.icon, ''));
            item.appendChild(k.el('span', '', entry.label));
            item.addEventListener('click', function () {
                stageMenuClose(self, false);
                entry.press();
            });
            menu.appendChild(item);
        });

        layer.appendChild(menu);
        document.body.appendChild(layer);

        if (!phone) {
            var box = button.getBoundingClientRect();

            menu.style.top = Math.min(box.bottom + 4, window.innerHeight - menu.offsetHeight - 8) + 'px';
            menu.style.left = Math.max(8, box.right - menu.offsetWidth) + 'px';
        }

        open.outside = function (event) {
            if (!menu.contains(event.target) && (event.target !== button) && !button.contains(event.target)) {
                stageMenuClose(self, false);
            }
        };
        open.keys = function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                stageMenuClose(self, true);
            }
        };
        document.addEventListener('mousedown', open.outside, true);
        document.addEventListener('keydown', open.keys, true);

        self.stageMenu = open;
        button.setAttribute('aria-expanded', 'true');

        var first = menu.querySelector('button');

        if (first) {
            first.focus({ preventScroll: true });
        }
    }

    // "Share the board…": the share links' dialog (the end as three
    // choices) with the switch "Show people's names", off; Create makes the
    // link, then the same dialog shows its address once.
    function boardShareDialog(self) {
        var k = kit();
        var choices = String(t('sl_day_choices')).split(',');
        var days = String(t('sl_day_default'));
        var seg = k.form.seg(t('sl_ends'), choices.map(function (day) {
            return [day, (day === '1') ? t('sl_day') : t('sl_days', day)];
        }), function (value) {
            days = value;
            press();
        }, 'ws-cb-share-days');

        function press() {
            Object.keys(seg.items).forEach(function (key) {
                seg.items[key].setAttribute('aria-pressed', (key === days) ? 'true' : 'false');
            });
        }

        press();

        var details = k.el('div', 'ws-cb-share');
        var people = k.form.switchRow(t('cb_share_people'), false);
        var help = k.el('small', 'ws-cb-share-help', t('cb_share_people_help'));

        details.appendChild(k.el('p', 'ws-cb-share-text', t('cb_share_text')));
        details.appendChild(k.form.group(t('sl_ends'), seg.node));
        people.row.classList.add('ws-cb-share-switch');
        people.row.appendChild(help);
        details.appendChild(people.row);

        k.ask(t('cb_share_title'), t('sl_create'), false, details).then(function (yes) {
            if (!yes) {
                return;
            }

            k.api('ws_share_link_board_make', { channel_id: self.channel.id, days: days, show_people: people.input.checked ? 1 : 0 }).then(function (data) {
                boardShare(self, data.share);
                k.askClosed().then(function () { boardShareShow(data.url, data.until); });
            }).catch(k.fail);
        });
    }

    // The address of the new link, this once, with Copy; Done closes it.
    function boardShareShow(url, until) {
        var k = kit();
        var row = k.el('div', 'ws-share-address');
        var field = k.form.input('text', url);
        var copy = k.lookButton('pg-button pg-button-quiet pg-button-sm', t('sl_copy'), 'bi-clipboard');

        field.readOnly = true;
        field.setAttribute('aria-label', t('sl_address'));
        field.addEventListener('focus', function () { field.select(); });
        copy.addEventListener('click', function () { k.copyText(url); });
        row.appendChild(field);
        row.appendChild(copy);

        k.ask(t('cb_share_shown_once', until), t('sl_done'), false, row, { info: true });
    }

    // "Stop sharing", asked once as the other share links ask; the address
    // stops working at once.
    function boardShareStop(self) {
        var k = kit();
        var open = self.share && self.share.open;

        if (!open) {
            return;
        }

        k.ask(t('sl_stop_ask'), t('sl_stop'), true).then(function (yes) {
            if (!yes) {
                return;
            }

            k.api('ws_share_link_revoke', { link_id: open.id }).then(function () {
                boardShare(self, { open: null, can_make: true });
                load(self);
            }).catch(k.fail);
        });
    }

    // The ghost "⋯" at the head's end: shown on hover and focus, always on
    // touch (the stylesheet).
    function stageMenuButton(self, column, node) {
        var k = kit();
        var button = k.button('pg-icon-button pg-icon-button-sm ws-cb-stage-more', '', 'bi-three-dots', t('cb_stage_menu', column.title));

        button.setAttribute('aria-haspopup', 'menu');
        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('click', function (event) {
            event.stopPropagation();

            if (self.stageMenu && (self.stageMenu.button === button)) {
                stageMenuClose(self, true);
                return;
            }

            stageMenuOpen(self, column, node, button);
        });

        return button;
    }

    function stageMenuClose(self, focus) {
        var open = self.stageMenu;

        if (!open) {
            return;
        }

        self.stageMenu = null;
        document.removeEventListener('mousedown', open.outside, true);
        document.removeEventListener('keydown', open.keys, true);

        // A name or a work limit not yet saved is saved as the menu goes.
        if (open.flush) {
            open.flush();
        }

        open.layer.remove();
        open.button.setAttribute('aria-expanded', 'false');

        if (focus && document.body.contains(open.button)) {
            open.button.focus();
        }

        // A name, a colour or a limit written while it was open: the board
        // is read again once those writes are in and no menu stands on it.
        if (open.changed) {
            Promise.all((open.writes || []).map(function (written) {
                return written.catch(function () {});
            })).then(function () { load(self); });
        }
    }

    // The work limit one step on: plus from "No limit" (0) gives 1, minus
    // at 1 gives "No limit" again; 999 at most.
    function stageLimitStep(limit, delta) {
        var value = parseInt(limit, 10);

        value = (isNaN(value) || (value < 0)) ? 0 : Math.min(value, 999);

        return Math.max(0, Math.min(999, value + delta));
    }

    // The menu under "⋯", its right edge on the button's; a bottom sheet
    // at phone width. From the top: the name as a field with the column's
    // dot, the eight tones, the work limit's stepper, the two moves side by
    // side, then "Delete the column". "Done" offers every part but "Work
    // limit"; "Cancelled" only the name and the tones. A tone saves at
    // once; the name on Enter or leaving the field; the limit a moment after
    // the last press. What is still unsaved is saved as the menu goes.
    function stageMenuOpen(self, column, node, button) {
        var k = kit();
        var stage = column.stage;
        var phone = window.matchMedia && window.matchMedia(PHONE).matches;
        var layer = k.el('div', phone ? 'ws-cb-sheet-layer' : 'ws-cb-menu-layer');
        var menu = k.el('div', 'ws-cb-menu ws-cb-stage-menu' + (phone ? ' ws-cb-sheet' : ''));
        var open = { button: button, layer: layer, changed: false, writes: [] };
        var write = function (data) {
            data.stage = stage.ref;
            open.changed = true;
            open.writes.push(stageWrite(self, 'ws_channel_stage_change', data));
        };

        stageMenuClose(self, false);
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', column.title);

        if (phone) {
            menu.appendChild(k.el('div', 'ws-cb-sheet-grab'));
        }

        // The name: a press puts the cursor in it; an empty name puts the
        // old one back.
        var nameBox = k.el('label', 'ws-cb-namefield');
        var nameDot = k.el('span', 'ws-cb-dot ws-cb-tone-' + stage.tone);
        var name = k.el('input', 'ws-cb-name');

        name.type = 'text';
        name.maxLength = 60;
        name.value = column.title;
        name.setAttribute('aria-label', t('cb_stage_name'));
        nameBox.appendChild(nameDot);
        nameBox.appendChild(name);
        nameBox.appendChild(k.icon('bi-pencil', 'ws-cb-namefield-icon'));
        menu.appendChild(nameBox);

        var saveName = function () {
            var value = name.value.replace(/\s+/g, ' ').trim();

            if (!value || (value === column.title)) {
                name.value = column.title;
                return;
            }

            column.title = value;
            name.value = value;
            menu.setAttribute('aria-label', value);

            var title = node.querySelector('.ws-cb-col-title');

            if (title) {
                title.textContent = value;
            }

            write({ name: value });
        };

        name.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') {
                event.preventDefault();
                saveName();
                stageMenuClose(self, true);
            }
        });
        name.addEventListener('blur', saveName);

        // The eight tones under a small label, each a target of its own;
        // the chosen one ringed with a tick in it.
        var tones = k.el('div', 'ws-cb-tonegrid');

        menu.appendChild(k.el('div', 'ws-cb-menu-label', t('cb_stage_colour')));
        tones.setAttribute('role', 'radiogroup');
        tones.setAttribute('aria-label', t('cb_stage_colour'));
        (self.data.stages.tones || []).forEach(function (tone) {
            var dot = k.el('button', 'ws-cb-tone ws-cb-tone-' + tone);

            dot.type = 'button';
            dot.setAttribute('role', 'radio');
            dot.setAttribute('aria-label', t('cb_tone_' + tone));
            dot.title = t('cb_tone_' + tone);
            dot.appendChild(k.icon('bi-check2', ''));
            dot.addEventListener('click', function () {
                if (tone === stage.tone) {
                    return;
                }

                stage.tone = tone;
                markTone();
                nameDot.className = 'ws-cb-dot ws-cb-tone-' + tone;

                var headDot = node.querySelector('.ws-cb-col-head .ws-cb-dot');

                if (headDot) {
                    headDot.className = 'ws-cb-dot ws-cb-tone-' + tone;
                }

                write({ tone: tone });
            });
            tones.appendChild(dot);
        });

        var markTone = function () {
            Array.prototype.forEach.call(tones.children, function (dot, index) {
                var on = (self.data.stages.tones[index] === stage.tone);

                dot.classList.toggle('ws-cb-tone-on', on);
                dot.setAttribute('aria-checked', on ? 'true' : 'false');
            });
        };

        markTone();
        menu.appendChild(tones);

        // The work limit as a stepper: minus, the number or "No limit",
        // plus. The head's pill follows each press.
        var saveLimit = function () {};

        if (stage.takes_limit) {
            var limitRow = k.el('div', 'ws-cb-mi ws-cb-mi-limit');
            var stepper = k.el('div', 'ws-cb-stepper');
            var less = k.button('ws-cb-step', '', 'bi-dash-lg', t('cb_stage_limit_less'));
            var shown = k.el('output', 'ws-cb-step-value');
            var more = k.button('ws-cb-step', '', 'bi-plus-lg', t('cb_stage_limit_more'));
            var saved = stage.work_limit || 0;
            var timer = 0;

            stepper.setAttribute('role', 'group');
            stepper.setAttribute('aria-label', t('cb_stage_limit'));
            shown.setAttribute('aria-live', 'polite');
            limitRow.setAttribute('role', 'none');
            limitRow.appendChild(k.icon('bi-speedometer2', ''));
            limitRow.appendChild(k.el('span', '', t('cb_stage_limit')));
            stepper.appendChild(less);
            stepper.appendChild(shown);
            stepper.appendChild(more);
            limitRow.appendChild(stepper);

            var showLimit = function () {
                var value = stage.work_limit || 0;

                shown.textContent = value ? String(value) : t('cb_stage_no_limit');
                less.disabled = !value;
                more.disabled = (value >= 999);
            };

            saveLimit = function () {
                clearTimeout(timer);

                var value = stage.work_limit || 0;

                if (value === saved) {
                    return;
                }

                saved = value;
                write({ work_limit: value });
            };

            var step = function (delta) {
                return function () {
                    stage.work_limit = stageLimitStep(stage.work_limit || 0, delta);
                    showLimit();

                    var pill = node.querySelector('.ws-cb-col-count');

                    if (pill) {
                        pill.replaceWith(stageCount(self, column));
                    }

                    clearTimeout(timer);
                    timer = setTimeout(saveLimit, 600);
                };
            };

            less.addEventListener('click', step(-1));
            more.addEventListener('click', step(1));
            showLimit();
            menu.appendChild(limitRow);
        }

        // What is typed or stepped but not yet saved, saved as the menu
        // goes: Firefox and Safari fire no blur on a field taken out of the
        // page, so a press outside the menu or Esc would drop it.
        open.flush = function () {
            saveName();
            saveLimit();
        };

        if (!stage.single) {
            var moves = k.el('div', 'ws-cb-moves');
            var moveButton = function (iconName, label, direction, off) {
                var item = k.el('button', 'ws-cb-move' + ((direction > 0) ? ' ws-cb-move-right' : ''));

                item.type = 'button';
                item.setAttribute('role', 'menuitem');
                item.appendChild(k.icon(iconName, ''));
                item.appendChild(k.el('span', '', label));

                if (off) {
                    item.disabled = true;
                    item.setAttribute('aria-disabled', 'true');
                } else {
                    item.addEventListener('click', function () {
                        stageMenuClose(self, false);
                        stageWrite(self, 'ws_channel_stage_move', { stage: stage.ref, direction: direction }).then(function () {
                            load(self);
                        }).catch(function () {});
                    });
                }

                moves.appendChild(item);
            };

            moveButton('bi-arrow-left', t('cb_stage_left'), -1, stage.first);
            moveButton('bi-arrow-right', t('cb_stage_right'), 1, stage.last);
            menu.appendChild(moves);
            menu.appendChild(k.el('div', 'ws-cb-mi-rule'));

            var alone = stage.first && stage.last;
            var remove = k.el('button', 'ws-cb-mi ws-cb-mi-bad' + (alone ? ' ws-cb-mi-off' : ''));

            remove.type = 'button';
            remove.setAttribute('role', 'menuitem');
            remove.appendChild(k.icon('bi-trash3', ''));
            remove.appendChild(k.el('span', '', t('cb_stage_delete')));

            if (alone) {
                remove.disabled = true;
                remove.setAttribute('aria-disabled', 'true');
                remove.title = t('cb_stage_last');
            } else {
                remove.addEventListener('click', function () {
                    stageMenuClose(self, false);
                    stageDelete(self, column, button);
                });
            }

            menu.appendChild(remove);
        }

        layer.appendChild(menu);
        document.body.appendChild(layer);

        if (!phone) {
            var box = button.getBoundingClientRect();
            var width = menu.offsetWidth;

            menu.style.top = Math.min(box.bottom + 4, window.innerHeight - menu.offsetHeight - 8) + 'px';
            menu.style.left = Math.max(8, box.right - width) + 'px';
        }

        open.outside = function (event) {
            if (!menu.contains(event.target) && (event.target !== button) && !button.contains(event.target)) {
                stageMenuClose(self, false);
            }
        };
        // Esc in the name gives the typed name up, then closes the menu.
        open.keys = function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();

                if (event.target === name) {
                    name.value = column.title;
                }

                stageMenuClose(self, true);
            }
        };
        document.addEventListener('mousedown', open.outside, true);
        document.addEventListener('keydown', open.keys, true);

        self.stageMenu = open;
        button.setAttribute('aria-expanded', 'true');

        // The first tone takes the focus, not the name: a field in focus
        // would raise a phone's keyboard over the sheet.
        var first = menu.querySelector('button:not([disabled])');

        if (first) {
            first.focus({ preventScroll: true });
        }
    }

    // "Delete the column" asks, naming the column its tasks go to.
    function stageDelete(self, column, button) {
        var k = kit();
        var stage = column.stage;
        var line = k.el('p', 'mb-0 fg-secondary', (stage.tasks === 1) ? t('cb_stage_delete_line_one', stage.heir) : t('cb_stage_delete_line', stage.tasks || 0, stage.heir));

        k.ask(t('cb_stage_delete_ask', column.title), t('cb_stage_delete_ok'), true, line).then(function (yes) {
            if (!yes) {
                if (document.body.contains(button)) {
                    button.focus();
                }

                return;
            }

            stageWrite(self, 'ws_channel_stage_delete', { stage: stage.ref }).then(function () {
                k.toast(t('cb_stage_deleted'), 'success');
                load(self);
            }).catch(function () {});
        });
    }

    // "Add a column": a dashed button that becomes a small form in its
    // place: the name, the status (not "Cancelled"), Cancel and Add.
    function stageAddNode(self) {
        var k = kit();
        var wrap = k.el('div', 'ws-cb-add-col');
        var button = k.el('button', 'ws-cb-add-col-button');

        button.type = 'button';
        button.appendChild(k.icon('bi-plus-lg', ''));
        button.appendChild(k.el('span', '', t('cb_stage_add')));
        button.addEventListener('click', function () {
            self.adding = true;
            wrap.replaceChildren(stageAddForm(self, wrap, button));
        });
        wrap.appendChild(button);

        return wrap;
    }

    function stageAddForm(self, wrap, button) {
        var k = kit();
        var options = self.data.stages;
        var form = k.el('form', 'ws-cb-add-form');
        var name = k.el('input', 'pg-input pg-input-sm');
        var picked = k.el('div', 'ws-cb-add-status');
        var dot = k.el('span', 'ws-cb-dot');
        var status = k.el('select', 'pg-input pg-input-sm');
        var foot = k.el('div', 'ws-cb-add-foot-row');
        var cancel = k.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
        var add = k.button('pg-button pg-button-fill pg-button-sm', t('cb_stage_add_ok'));
        var nameId = 'ws-cb-add-name';
        var statusId = 'ws-cb-add-status';
        var nameLabel = k.el('label', 'pg-field-label', t('cb_stage_name'));
        var statusLabel = k.el('label', 'pg-field-label', t('cb_stage_status'));

        name.type = 'text';
        name.maxLength = 60;
        name.id = nameId;
        nameLabel.htmlFor = nameId;
        status.id = statusId;
        statusLabel.htmlFor = statusId;

        (options.statuses || []).forEach(function (entry) {
            var option = k.el('option', '', entry.label);

            option.value = entry.key;
            status.appendChild(option);
        });
        status.value = 'doing';

        var tint = function () {
            var entry = (options.statuses || []).filter(function (one) { return one.key === status.value; })[0];

            dot.className = 'ws-cb-dot ws-cb-tone-' + (entry ? entry.tone : 'gray');
        };

        tint();
        status.addEventListener('change', tint);
        picked.appendChild(dot);
        picked.appendChild(status);

        cancel.type = 'button';
        add.type = 'submit';
        foot.appendChild(cancel);
        foot.appendChild(add);

        form.appendChild(nameLabel);
        form.appendChild(name);
        form.appendChild(statusLabel);
        form.appendChild(picked);
        form.appendChild(foot);

        var giveUp = function () {
            self.adding = false;
            wrap.replaceChildren(button);
            button.focus();
        };

        cancel.addEventListener('click', giveUp);
        form.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                giveUp();
            }
        });
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            var value = name.value.replace(/\s+/g, ' ').trim();

            if (!value) {
                name.focus();
                return;
            }

            add.disabled = true;
            stageWrite(self, 'ws_channel_stage_add', { name: value, status: status.value, tone: stageNextTone(self) }).then(function () {
                load(self);
            }).catch(function () {
                add.disabled = false;
            });
        });

        setTimeout(function () { name.focus(); }, 0);

        return form;
    }

    // The new column takes the first tone no column wears yet.
    function stageNextTone(self) {
        var used = {};

        (self.data.columns || []).forEach(function (column) {
            if (column.stage) {
                used[column.stage.tone] = true;
            }
        });

        var free = (self.data.stages.tones || []).filter(function (tone) { return !used[tone]; });

        return free.length ? free[0] : '';
    }

    // "Move to" in a card's menu (and its bottom sheet on a phone): the
    // columns of a board that made its own, a tick on the card's column; a
    // status with several columns names its status before each.
    function stageMoveItems(self, item, columnIndex) {
        var columns = (self.data && self.data.columns) || [];

        if (self.source || !item.can_edit || (self.data.group_by !== 'status') || !columns.some(function (column) { return column.stage && (column.stage.id > 0); })) {
            return [];
        }

        var shared = {};

        columns.forEach(function (column) {
            if (column.stage) {
                shared[column.stage.status] = (shared[column.stage.status] || 0) + 1;
            }
        });

        var items = ['-'];

        columns.forEach(function (column, index) {
            if (!column.stage || (column.drop === null)) {
                return;
            }

            items.push({
                label: (shared[column.stage.status] > 1) ? (column.stage.status_label + ' · ' + column.title) : column.title,
                checked: index === columnIndex,
                action: function () {
                    if (index !== columnIndex) {
                        move(self, item, columnIndex, index);
                    }
                }
            });
        });

        return items;
    }

    // ── Automations (includes/workspace/channel_board_rules.php) ──

    // "Automations" on the toolbar, with the count of the rules that are
    // on; hidden until the board's answer says the person may set them. On
    // a phone its icon and count, its word kept for screen readers.
    function autoButton(self) {
        var k = kit();
        var node = k.bar.label(k.button('pg-button pg-button-quiet pg-button-sm ws-cb-auto', t('cb_auto'), 'bi-lightning-charge-fill'));
        var count = k.el('span', 'pg-pill pg-tone-violet ws-cb-auto-count', '0');

        node.appendChild(count);
        node.hidden = true;
        node.setAttribute('aria-haspopup', 'dialog');
        node.addEventListener('click', function () {
            openRules(self);
        });
        self.autoNode = node;
        self.autoCount = count;

        return node;
    }

    // What the board's answer says of the rules: the button shown or not,
    // and the rules read once a mount for the count and the column lines.
    function automations(self, allowed) {
        if (!self.autoNode) {
            return;
        }

        self.autoNode.hidden = !allowed;

        if (!allowed) {
            if (self.rules) {
                self.rules = null;
                redrawBoard(self);
            }

            return;
        }

        if (!self.rulesAsked) {
            self.rulesAsked = true;
            readRules(self, false);
        }
    }

    // The rules, with the week's counts and the last runs for the drawer.
    function readRules(self, runs) {
        var k = kit();

        return k.api('ws_channel_board_rules', { channel_id: self.channel.id, runs: runs ? 1 : 0 }).then(function (data) {
            if (self === board) {
                takeRules(self, data);
            }
        }).catch(function (error) {
            if (runs && (self === board)) {
                k.fail(error);
            }
        });
    }

    function takeRules(self, data) {
        var before = JSON.stringify((self.rules && self.rules.lines) || {});

        self.rules = data;
        self.autoCount.textContent = String(data.on || 0);
        self.autoNode.title = (data.on === 1) ? t('cb_auto_on_one') : t('cb_auto_on', data.on || 0);

        if (JSON.stringify(data.lines || {}) !== before) {
            redrawBoard(self);
        }

        if (data.runs && self.drawer && self.drawer.open) {
            drawRules(self);
        }
    }

    // The columns drawn again for their rule lines, unless a card is in
    // the reader's hand.
    function redrawBoard(self) {
        if ((prefs.view === 'board') && self.data && !self.drag && !self.lifted && !self.stageMenu && !self.adding) {
            draw(self);
        }
    }

    // The lines of the rules that are on and tied to a column: a status's
    // rules under its first column, then the flows that wait for a task to
    // come to this own column ('stage:<id>', its key).
    function ruleLines(self, column) {
        if (self.source || !self.rules || !self.data || (self.data.group_by !== 'status')) {
            return [];
        }

        var lines = self.rules.lines || {};
        var keys = [(column.rule_key !== undefined) ? column.rule_key : column.key];

        if (column.stage && column.stage.id && (keys[0] !== column.key)) {
            keys.push(column.key);
        }

        return keys.reduce(function (all, key) {
            return (key && Object.prototype.hasOwnProperty.call(lines, key)) ? all.concat(lines[key]) : all;
        }, []);
    }

    // The drawer from the right: the automations' tile, its title and one
    // line under it; the rules are read again with their runs each time.
    function openRules(self) {
        var k = kit();
        var node = k.drawer.make('ws-cb-auto-drawer', t('cb_auto_title'));

        if (!node.querySelector('.ws-cb-auto-head')) {
            var head = node.querySelector('.drawer-header');
            var title = node.querySelector('.drawer-title');
            var words = k.el('div', 'flex-grow-1 min-w-0');
            var tile = k.el('span', 'pg-icon-tile pg-icon-tile-lg pg-tone-violet');

            head.classList.add('ws-cb-auto-head', 'gap-3', 'p-5');
            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(k.icon('bi-lightning-charge-fill', ''));
            title.id = 'ws-cb-auto-title';
            words.appendChild(title);
            words.appendChild(k.el('p', 'small fg-2 mb-0 mt-1', t('cb_auto_lead')));
            head.insertBefore(words, head.firstChild);
            head.insertBefore(tile, words);
            node.setAttribute('aria-labelledby', title.id);
            node.querySelector('.drawer-body').classList.add('p-5');
        }

        self.drawer = node;
        self.asking = '';
        clear(node.querySelector('.drawer-body'));
        node.querySelector('.drawer-body').appendChild(k.el('div', 'small fg-secondary', t('loading')));
        k.drawer.show(node);
        readRules(self, true);
    }

    function drawRules(self) {
        var k = kit();
        var body = self.drawer.querySelector('.drawer-body');
        var rules = self.rules || {};

        clear(body);

        // An archived channel's rules are shown only: they do not run and
        // nothing here changes them (ws_board_rules_frozen()).
        if (rules.archived) {
            var archived = k.el('p', 'pg-text-meta d-flex gap-2 mb-4');

            archived.appendChild(k.icon('bi-archive', ''));
            archived.appendChild(k.el('span', '', t('cb_auto_archived')));
            body.appendChild(archived);
        }

        body.appendChild(k.el('div', 'pg-group-label mb-2', t('cb_auto_ready')));

        var ready = k.el('div', 'pg-set-fold ws-cb-rules');

        (rules.ready || []).forEach(function (rule) {
            ready.appendChild(ruleRow(self, {
                id: 'key-' + rule.key,
                key: rule.key,
                flow: rule.flow,
                icon: rule.icon,
                tone: rule.tone,
                when: rule.when,
                then: rule.then,
                ran: rule.ran,
                on: rule.on,
                asks: rule.asks,
                askLabel: rule.ask_label
            }));
        });
        body.appendChild(ready);

        // Every other flow of the channel that starts on a task event,
        // whoever made it.
        if ((rules.flows || []).length) {
            var flows = k.el('div', 'pg-set-fold ws-cb-rules');

            body.appendChild(k.el('div', 'pg-group-label mt-4 mb-2', t('cb_auto_flows')));
            rules.flows.forEach(function (flow) {
                flows.appendChild(ruleRow(self, {
                    id: 'flow-' + flow.flow_id,
                    key: '',
                    flow: flow,
                    icon: 'bi-diagram-3',
                    tone: 'violet',
                    when: flow.when,
                    then: flow.name,
                    ran: flow.ran,
                    on: flow.on,
                    asks: ''
                }));
            });
            body.appendChild(flows);
        }

        // Your own rule: a new flow at home in this channel; none in an
        // archived one.
        if (!rules.archived) {
            drawOwnRule(self, body);
        }

        drawRuns(self, body);
    }

    function drawOwnRule(self, body) {
        var k = kit();
        var own = k.button('ws-cb-own', '');
        var ownTile = k.el('span', 'pg-icon-tile pg-tone-gray');
        var ownWords = k.el('span', 'pg-set-fold-text');

        ownTile.setAttribute('aria-hidden', 'true');
        ownTile.appendChild(k.icon('bi-plus-lg', ''));
        ownWords.appendChild(k.el('span', 'pg-set-fold-name', t('cb_auto_build')));
        ownWords.appendChild(k.el('span', 'pg-set-fold-line', t('cb_auto_build_line')));
        own.appendChild(ownTile);
        own.appendChild(ownWords);
        own.appendChild(k.icon('bi-arrow-up-right', 'ws-cb-own-go'));
        own.addEventListener('click', function () {
            openFlow(self, 0);
        });
        body.appendChild(k.el('div', 'pg-group-label mt-4 mb-2', t('cb_auto_own')));
        body.appendChild(own);
    }

    // The last runs, from the flows' own record.
    function drawRuns(self, body) {
        var k = kit();
        var rules = self.rules || {};

        body.appendChild(k.el('div', 'pg-group-label mt-4 mb-2', t('cb_auto_runs')));

        if (!(rules.runs || []).length) {
            body.appendChild(k.el('p', 'pg-text-meta mb-0', t('cb_auto_no_runs')));
            return;
        }

        var runs = k.el('ul', 'ws-cb-runs');

        rules.runs.forEach(function (run) {
            var item = k.el('li', 'ws-cb-run ws-cb-run-' + run.status);
            var parts = [runTime(run.at)];

            if (run.task) {
                parts.push('“' + run.task + '”');
            }

            parts.push(run.text);
            item.appendChild(k.icon(RUN_ICONS[run.status] || 'bi-hourglass-split', ''));
            item.appendChild(k.el('span', '', parts.join(' · ')));
            item.title = run.flow;
            runs.appendChild(item);
        });
        body.appendChild(runs);
    }

    var RUN_ICONS = {
        done: 'bi-check-circle-fill',
        failed: 'bi-x-circle-fill',
        cancelled: 'bi-slash-circle',
        left: 'bi-box-arrow-right'
    };

    // When a run started: its clock today, its day and clock before, the
    // year too in an earlier year, in the site's format and time zone.
    function runTime(at) {
        var zone = (kit().cfg || {}).timezone;
        var now = Date.now() / 1000;
        var day = window.PGWsDates.text(at, 'iso', zone);
        var today = window.PGWsDates.text(now, 'iso', zone);
        var parts = (day === today) ? 'time' : ((day.slice(0, 4) === today.slice(0, 4)) ? 'day_and_time' : 'date_and_time');

        return window.PGWsDates.text(at, parts, zone);
    }

    // One rule as a Switch row: its tile, the quiet "when", the bold "then",
    // how often it ran this week, a way to its flow in Flows, the switch. A
    // rule that needs an answer asks for it in its row when first turned on.
    function ruleRow(self, spec) {
        var k = kit();
        var flow = spec.flow || null;
        var id = 'ws-cb-rule-' + spec.id;
        var row = k.el('div', 'pg-set-switch-row ws-cb-rule-row' + (spec.on ? ' is-on' : ''));
        var tile = k.el('span', 'pg-icon-tile pg-icon-tile-lg pg-tone-' + spec.tone);
        var words = k.el('span', 'pg-set-fold-text');
        var name = k.el('label', 'pg-set-fold-name', spec.then);
        var lines = k.el('span', 'visually-hidden');
        var input = k.el('input', 'pg-switch');
        var note = '';

        tile.setAttribute('aria-hidden', 'true');
        tile.appendChild(k.icon(spec.icon, ''));
        name.htmlFor = id;
        lines.id = id + '-line';

        if (flow && !flow.edit) {
            note = t('cb_auto_owner');
        } else if (flow && !spec.key && (flow.status === 'draft')) {
            note = t('cb_auto_draft');
        } else if (spec.ran) {
            note = (spec.ran === 1) ? t('cb_auto_ran_one') : t('cb_auto_ran', spec.ran);
        }

        words.appendChild(k.el('span', 'pg-set-fold-line ws-cb-rule-when', spec.when));
        words.appendChild(name);

        if (note) {
            words.appendChild(k.el('span', 'pg-set-fold-line ws-cb-rule-ran', note));
        }

        // The switch's description: the "when" and the note.
        lines.textContent = spec.when + (note ? '. ' + note : '');
        words.appendChild(lines);
        row.appendChild(tile);
        row.appendChild(words);

        // Its flow, opened in Flows over the page.
        if (flow) {
            var open = k.button('pg-icon-button pg-icon-button-sm', '', 'bi-box-arrow-up-right', t('cb_auto_open', flow.name));

            open.addEventListener('click', function () {
                openFlow(self, flow.flow_id);
            });
            row.appendChild(open);
        }

        input.type = 'checkbox';
        input.id = id;
        input.checked = !!spec.on;
        input.setAttribute('role', 'switch');
        input.setAttribute('aria-describedby', lines.id);
        input.disabled = !!((self.rules && self.rules.archived) || (flow && (!flow.edit || (!spec.key && (flow.status === 'draft') && !spec.on))));
        row.classList.toggle('is-locked', input.disabled);
        row.appendChild(input);

        input.addEventListener('change', function () {
            if (input.checked && spec.asks) {
                input.checked = false;
                self.asking = spec.key;
                askRow(self, row, spec, input);
                return;
            }

            setRule(self, spec, input.checked, null, row);
        });

        if (spec.asks && (self.asking === spec.key) && !input.disabled) {
            askRow(self, row, spec, input);
        }

        return row;
    }

    // The answer a ready rule asks for when it is first turned on: who
    // approves (a person of the channel) or the next task's title; "Turn
    // on" is then the drawer's one filled button.
    function askRow(self, row, spec, input) {
        var k = kit();

        if (row.querySelector('.ws-cb-ask')) {
            return;
        }

        var ask = k.el('div', 'ws-cb-ask');
        var label = k.el('label', 'pg-field-label mb-0', spec.askLabel);
        var field;

        label.htmlFor = input.id + '-answer';

        if (spec.asks === 'person') {
            var people = [['', t('cb_auto_choose')]];

            (self.channel.members || []).forEach(function (member) {
                people.push([member.id, member.name]);
            });
            field = k.select(people, '');
            field.classList.add('w-auto');
        } else {
            field = k.el('input', 'pg-input pg-input-sm');
            field.type = 'text';
            field.maxLength = 200;
        }

        field.id = label.htmlFor;

        var cancel = k.button('pg-button pg-button-quiet pg-button-sm', t('cancel'));
        var go = k.button('pg-button pg-button-fill pg-button-sm', t('cb_auto_turn_on'));

        cancel.addEventListener('click', function () {
            self.asking = '';
            row.classList.remove('is-asking');
            ask.remove();
            input.focus();
        });
        go.addEventListener('click', function () {
            var value = String(field.value).trim();

            if (!value) {
                field.focus();
                return;
            }

            setRule(self, spec, true, (spec.asks === 'person') ? [parseInt(value, 10)] : value, row);
        });
        field.addEventListener('keydown', function (event) {
            if ((event.key === 'Enter') && (spec.asks === 'text')) {
                event.preventDefault();
                go.click();
            }
        });

        ask.appendChild(label);
        ask.appendChild(field);
        ask.appendChild(cancel);
        ask.appendChild(go);
        row.classList.add('is-asking');
        row.appendChild(ask);
        field.focus();
    }

    // A rule turned on or off (ws_channel_board_rule_set): on makes and
    // publishes its flow or resumes it, off pauses it. The drawer and the
    // columns are drawn again from the answer.
    function setRule(self, spec, on, answer, row) {
        var k = kit();
        var data = { channel_id: self.channel.id, on: on ? 1 : 0 };

        if (spec.key) {
            data.key = spec.key;
        } else {
            data.flow_id = spec.flow.flow_id;
        }

        if (answer !== null) {
            data.answer = answer;
        }

        Array.prototype.forEach.call(row.querySelectorAll('input, select, button'), function (node) {
            node.disabled = true;
        });

        k.api('ws_channel_board_rule_set', data).then(function (answered) {
            if (self === board) {
                self.asking = '';
                takeRules(self, answered);
            }
        }).catch(function (error) {
            k.fail(error);

            if ((self === board) && self.drawer && self.drawer.open) {
                drawRules(self);
            }
        });
    }

    // A flow in Flows over the page, or a new one at home in this channel;
    // the drawer closes first. Back on "Automations" the rules are read
    // again, as the flow may have changed.
    function openFlow(self, flowId) {
        var k = kit();
        var opener = self.autoNode;

        k.drawer.hide(self.drawer, function () {
            opener.addEventListener('focus', function () {
                readRules(self, false);
            }, { once: true });
            k.flowLayer(flowId, flowId ? { opener: opener } : { home: self.channel.id, opener: opener });
        });
    }

    // ── What the channel screen calls ──

    // ── Labels (includes/workspace/labels.php) ──

    // The "Label" of Filter: every label, none, or one of the channel's.
    function labelField(self) {
        var k = kit();

        if (!window.PGWsTaskLabels) {
            return null;
        }

        var select = window.PGWsTaskLabels.filter(k, self.channel.id, self.label || 0, function (value) {
            self.label = value;
            load(self);
        });

        return {
            label: t('lb_label'),
            control: select,
            tag: function () { return self.label ? t('lb_label') + ': ' + k.bar.selectedText(select) : ''; },
            clear: function () { self.label = 0; select.value = '0'; }
        };
    }

    // The "Field" of Filter: one of the channel's status, checkbox and person
    // fields with a value of it (PGWsTaskFields.filter()). It is left out
    // until a reading says the channel has one.
    function taskField(self) {
        if (!window.PGWsTaskFields) {
            return null;
        }

        var control = window.PGWsTaskFields.filter(self.channel.members || [], function (chosen) {
            self.field = chosen;
            load(self);
        });

        self.fieldControl = control;
        self.fieldField = {
            label: t('tf_filter'),
            control: control.node,
            off: true,
            tag: function () { return control.text(); },
            clear: function () { self.field = null; control.clear(); }
        };

        return self.fieldField;
    }

    // The fields a reading offers now. A filter whose field or choice was
    // deleted narrowed nothing in that reading: it goes from the toolbar.
    function fieldsOffered(self, data) {
        if (!self.fieldControl) {
            return;
        }

        if (self.field && !data.field_kept) {
            self.field = null;
            self.fieldControl.clear();
        }

        self.fieldControl.offer(data.filter_fields || []);
        self.fieldField.off = !(data.filter_fields || []).length;
        self.filter.refresh();
    }

    function state(pane, channel, hooks) {
        return {
            pane: pane,
            channel: channel,
            hooks: hooks || {},
            data: null,
            stamp: '',
            serial: 0,
            person: 0,
            // The task field asked for in Filter: { id, value }.
            field: null,
            q: '',
            doneAll: false,
            figure: '',
            // Column key => the cards "Show more" asked for, and the
            // question it was asked on (boardQuery()).
            rows: {},
            rowsOf: '',
            partFocus: '',
            figureNodes: null,
            current: 0,
            body: pane,
            drag: null,
            lifted: null,
            // What waits for the card in hand to be let go (released()).
            late: null,
            // The places on their way to be saved, one after the other.
            writes: Promise.resolve(),
            writing: 0,
            readItems: null,
            // Files dragged over a card (fileOver) and the cards whose
            // dropped files are on their way, by card key.
            fileOver: null,
            dropping: {},
            columnNodes: [],
            rules: null,
            rulesAsked: false,
            stageMenu: null,
            adding: false,
            // Read for a change of the channel's fields (followFields()).
            following: false,
            // What listInto() answered, while the List view is drawn.
            list: null,
            // The add lines by grouping and column (lineOf()), and the tasks
            // they made that no reading has shown yet.
            lines: {},
            made: [],
            autoNode: null,
            drawer: null
        };
    }

    // hooks: openMessage(id), openSummary(), taskDefaults(), refresh(),
    // listInto(body, filters) draws the List view and answers { node, again()
    // }, which reads it anew in its place (filters.onClear, while it is
    // narrowed, takes every filter off), viewChanged(), view
    // ('board', 'list', 'timeline' or '' for the one kept) the view to
    // open on.
    function mount(pane, channel, hooks) {
        board = state(pane, channel, hooks);
        // The Board tab takes the rounder look's pills and round icon
        // buttons (ui/look-rounder-tokens.md).
        pane.classList.add('pg-round');

        if (board.hooks.view) {
            prefs.view = knownView(board.hooks.view);
        }

        var frame = kit().el('div', 'ws-bar-frame');

        pane.appendChild(figuresNode(board));
        frame.appendChild(toolbar(board));
        pane.appendChild(frame);
        pane.appendChild(board.filter.tags);
        board.body = kit().el('div', 'ws-cb-body');
        pane.appendChild(board.body);
        fileDropBoard(board, pane);
        showView(board);
        draw(board);
        load(board);
        timelineWidth(board);
        followFields(pane);
    }

    // The Timeline view draws bars from 768 px and the list by week under
    // it: crossing the width draws it again.
    function timelineWidth(self) {
        var query = window.matchMedia ? window.matchMedia('(max-width: 767.98px)') : null;

        if (!query) {
            return;
        }

        function changed() {
            if (!document.body.contains(self.pane)) {
                if (query.removeEventListener) {
                    query.removeEventListener('change', changed);
                } else {
                    query.removeListener(changed);
                }
                return;
            }

            if ((self === board) && timelineOn(self) && self.data) {
                draw(self);
            }
        }

        if (query.addEventListener) {
            query.addEventListener('change', changed);
        } else {
            query.addListener(changed);
        }
    }

    // A board over another source of cards (a workflow table's rows, My
    // Tasks' Board layout).
    // source: texts, load({all}) -> Promise of the board's data,
    // move(item, drop) -> Promise of the sentence to show, open(item);
    // optional: picker (false: no column picker on a phone, the columns
    // scroll), slots (true: the dashed drop place), menu(item, moveTo,
    // places) -> a task card's menu items, moveTo(drop) putting it in that
    // column, places the items that move it up and down on a phone;
    // place(item, drop, after, before) -> Promise, writes a drop between two
    // cards where the data says can_place; fields: true where the cards show
    // task fields, so the board follows a change of them; rows: column key => the cards
    // "Show more" asked for, filled here and sent by load() where a column
    // carries total, every task in it. With ranked in the data, each
    // card's rank says where a drop in another column puts it.
    // A column with dot: true shows the status's dot for its key.
    function mountSource(pane, source) {
        board = state(pane, { id: 0 }, {});
        board.source = source;
        board.rows = source.rows || {};
        board.kit = window.PGWsKit || smallKit(source.texts || {});
        draw(board);
        load(board);

        if (source.fields) {
            followFields(pane);
        }
    }

    // Whether the reader is in the middle of something a new drawing would
    // take from under them.
    function inHand(self) {
        return !!(self.drag || self.lifted || self.writing || Object.keys(self.dropping).length || self.stageMenu || self.adding);
    }

    // The board on this pane is read again when a field of its channel (of
    // any channel, on a board of tasks from several) changed. The List view
    // over a source is not a board: its pane is hidden.
    function followFields(pane) {
        if (!window.PGWsTaskFields || pane.wsFollowsFields) {
            return;
        }

        pane.wsFollowsFields = true;
        window.PGWsTaskFields.follow(pane, function (channels) {
            if (!board || (board.pane !== pane) || pane.hidden || (!board.source && (channels.indexOf(Number(board.channel.id)) === -1))) {
                return null;
            }

            if (inHand(board)) {
                return false;
            }

            var self = board;

            // A look coming back meanwhile does not start a second reading.
            self.following = true;

            return load(self, true).then(function () { self.following = false; });
        });
    }

    // The channel screen's regular look brought a new stamp: the board is
    // read again when something on it changed, unless a card is in the
    // reader's hand.
    function stamp(value) {
        if (!board || !value || (value === board.stamp) || board.following || inHand(board) || !document.body.contains(board.pane)) {
            return;
        }

        board.stamp = value;
        load(board, true);
    }

    // Whether the channel's board is shared by link now, as the channel's
    // Sharing read it: the open board whose "⋯" menu says otherwise is read
    // again.
    function shareLook(open) {
        if (board && !board.source && board.share && (!!board.share.open !== !!open) && document.body.contains(board.pane)) {
            load(board, true);
        }
    }

    window.PGWsChannelBoard = {
        mount: mount,
        mountSource: mountSource,
        stamp: stamp,
        shareLook: shareLook,
        takesFiles: takesFiles,
        // The view the tab shows, for the screen's address.
        view: function () { return prefs.view; },
        // "Show covers" for another board that draws these cards (My
        // Tasks'): read with no argument, kept per browser when set.
        covers: function (on) {
            if (on !== undefined) {
                prefs.covers = !!on;
                storeCovers(prefs.covers);
            }

            return prefs.covers;
        },
        isOpen: function () { return !!(board && document.body.contains(board.pane)); }
    };
})();
