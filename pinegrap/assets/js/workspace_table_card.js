/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel Data table's card in the conversation.
 *
 * The card is look A's plain card as wide as the message column. Its head:
 * the Data tile, the table's name as a link to its screen, a quiet small
 * "Open" and the ⋯ menu (Open, New row for who may write, Download as
 * Excel, Copy link). Its body: the column names as a head line and the
 * first three rows, at most four columns, each cell the text the grid
 * shows (a status as its chip); a fifth column and more are said as
 * "+N columns" at the head line's end. An empty table says "No rows yet."
 * with a quiet small "New row" for who may write. Its foot is one muted
 * line: the row count, who changed the table last and when. Under 576 px
 * the rows scroll sideways inside the card, never the page.
 *
 * A table in the bin keeps its head; the body says so and, for a manager,
 * a quiet "Restore" leads to Deleted tables. A table deleted for good says
 * so and nothing else.
 *
 * The card is drawn from the message's table_card (ws_wtable_cards_map(),
 * includes/workspace/wtable_card.php) and drawn again on the next sync
 * when the table changes. "Download as Excel" is the table screen's export
 * (workspace_wtables.php?id=N&download=xlsx); "New row" opens the table
 * screen's row drawer (#ws-wt-row-form).
 *
 * assets/js/workspace.js calls card() (cardNode()) from tableCardNode(), lending its
 * helpers through window.PGWsKit and the screen's menu and clipboard
 * through the hooks given. Every text comes from the #ws-config block
 * (ws_wtable_card_js_strings()).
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

    // The table screen's address for one of the card's ways in: the table,
    // its row drawer empty (New row), its Excel download, or the Deleted
    // tables list (Restore). Pure (tests/workspace_table_card_js_test.php).
    function tableUrl(card, what) {
        var url = (card && card.url) ? String(card.url) : '';

        if (url === '') {
            return '';
        }

        if (what === 'new_row') {
            return url + '#ws-wt-row-form';
        }

        if (what === 'download') {
            return url + '&download=xlsx';
        }

        if (what === 'bin') {
            return url.split('?')[0] + '?view=deleted';
        }

        return url;
    }

    // Whether the reader may add a row from the card: a live table they may
    // write in that has a column (with none, the table screen has no row
    // drawer). Pure.
    function mayAddRow(card) {
        return !!card && (card.state === 'live') && !!card.can_write && !!card.columns && (card.columns.length > 0);
    }

    // The ⋯ menu's items a reader gets, in order: a live table opens, takes
    // a new row from who may write, downloads and copies its link; a binned
    // or deleted one offers nothing. Pure.
    function menuItems(card) {
        if (!card || (card.state !== 'live')) {
            return [];
        }

        var items = ['open'];

        if (mayAddRow(card)) {
            items.push('new_row');
        }

        items.push('download', 'copy');
        return items;
    }

    // The head line's end: "+N columns" when the table has more columns
    // than the card shows, '' otherwise. Pure.
    function moreColumns(card, t) {
        var more = (card && card.more_columns > 0) ? card.more_columns : 0;

        return more ? t(more === 1 ? 'tc_more_column' : 'tc_more_columns', more) : '';
    }

    // How long ago a moment was, in the foot's words: just now, minutes,
    // hours, days, then the date. Seconds since 1970 both; '' for none.
    // Pure.
    function agoWords(seconds, now, t, dateText) {
        if (!(seconds > 0)) {
            return '';
        }

        var past = Math.max(0, now - seconds);
        var steps = [[3600, 60, 'tc_minute_ago', 'tc_minutes_ago'], [86400, 3600, 'tc_hour_ago', 'tc_hours_ago'], [7 * 86400, 86400, 'tc_day_ago', 'tc_days_ago']];

        if (past < 60) {
            return t('tc_just_now');
        }

        for (var i = 0; i < steps.length; i++) {
            if (past < steps[i][0]) {
                var count = Math.floor(past / steps[i][1]);

                return t(count === 1 ? steps[i][2] : steps[i][3], count);
            }
        }

        return dateText ? dateText(seconds) : '';
    }

    // The foot's words in order: the row count, who changed the table last,
    // and when. Pure.
    function footWords(card, t, now, dateText) {
        var words = [];
        var rows = (card && card.row_count > 0) ? card.row_count : 0;

        words.push(t(rows === 1 ? 'tc_row' : 'tc_rows', rows));

        if (card && card.changed_by && card.changed_by.name) {
            words.push(t('tc_changed_by', card.changed_by.name));
        }

        var ago = agoWords(card ? card.changed_at : 0, now, t, dateText);

        if (ago) {
            words.push(ago);
        }

        return words;
    }

    // A status chip's colour as the column keeps it, '' when it is no
    // six-figure hex colour. Pure.
    function chipColor(color) {
        return /^#[0-9a-fA-F]{6}$/.test(String(color || '')) ? String(color) : '';
    }

    // The day of a moment in the reader's language, for a change older than
    // a week.
    function dayText(kit) {
        return function (seconds) {
            var date = new Date(seconds * 1000);

            try {
                return date.toLocaleDateString(kit.cfg.locale || undefined, { timeZone: kit.cfg.timezone || undefined });
            } catch (error) {
                return date.toLocaleDateString(kit.cfg.locale || undefined);
            }
        };
    }

    // Look A's small quiet button with its label span.
    function quietButton(kit, label, iconName) {
        var node = kit.el('button', 'pg-button pg-button-quiet pg-button-sm');

        node.type = 'button';

        if (iconName) {
            node.appendChild(kit.icon(iconName));
        }

        node.appendChild(kit.el('span', 'pg-btn-label', label));
        return node;
    }

    function go(url) {
        if (url) {
            window.location.href = url;
        }
    }

    // The rows as a small table: the column names, then each row's cells.
    function rowsNode(kit, card) {
        var scroll = kit.el('div', 'ws-tc-scroll');
        var table = kit.el('table', 'ws-tc-table');
        var head = kit.el('thead');
        var headRow = kit.el('tr');
        var more = moreColumns(card, kit.t);

        scroll.setAttribute('role', 'region');
        scroll.setAttribute('aria-label', kit.t('tc_rows_region', card.name));
        scroll.tabIndex = 0;

        card.columns.forEach(function (column) {
            var cell = kit.el('th', 'text-truncate', column.name);

            cell.scope = 'col';
            cell.title = column.name;
            headRow.appendChild(cell);
        });

        if (more) {
            headRow.appendChild(kit.el('th', 'ws-tc-more pg-text-meta', more));
        }

        head.appendChild(headRow);
        table.appendChild(head);

        var body = kit.el('tbody');

        card.rows.forEach(function (row) {
            var line = kit.el('tr');

            card.columns.forEach(function (column, index) {
                var value = (row.cells || [])[index] || { text: '', color: '' };
                var cell = kit.el('td', 'text-truncate');

                if ((column.type === 'status') && value.text) {
                    var chip = kit.el('span', 'pg-pill', value.text);
                    var color = chipColor(value.color);

                    if (color) {
                        chip.style.background = color;
                        chip.style.color = '#fff';
                    } else {
                        chip.classList.add('pg-tone-gray');
                    }

                    cell.appendChild(chip);
                } else {
                    cell.textContent = value.text;

                    if (['number', 'money', 'formula'].indexOf(column.type) !== -1) {
                        cell.classList.add('text-end', 'pg-tabular');
                    }
                }

                cell.title = value.text;
                line.appendChild(cell);
            });

            if (more) {
                line.appendChild(kit.el('td'));
            }

            body.appendChild(line);
        });

        table.appendChild(body);
        scroll.appendChild(table);
        return scroll;
    }

    // The message under a card's head: the words and, when given, one quiet
    // button after them.
    function stateNode(kit, words, action) {
        var box = kit.el('div', 'ws-tc-state');

        box.appendChild(kit.el('span', 'pg-text-2', words));

        if (action) {
            box.appendChild(action);
        }

        return box;
    }

    /**
     * The card of a channel's table in its message.
     *
     * @param {object} kit   window.PGWsKit
     * @param {object} card  the message's table_card
     * @param {object} hooks menu(opener, x, y, items), copy(text), absolute(url)
     * @return {HTMLElement}
     */
    function cardNode(kit, card, hooks) {
        var box = kit.el('div', 'pg-card ws-tc-card');

        box.setAttribute('data-ws-table-card', String(card.table_id || 0));

        if (card.state === 'gone') {
            var gone = kit.el('div', 'ws-tc-head');

            gone.appendChild(tile(kit));
            gone.appendChild(kit.el('span', 'ws-grow pg-text-2', kit.t('tc_gone')));
            box.appendChild(gone);
            return box;
        }

        var top = kit.el('div', 'ws-tc-head');
        var name = (card.state === 'live') ? kit.el('a', 'ws-tc-name ws-grow text-truncate', card.name) : kit.el('span', 'ws-tc-name ws-grow text-truncate', card.name);

        top.appendChild(tile(kit));

        if (card.state === 'live') {
            name.href = tableUrl(card, 'open');
        }

        name.title = card.name;
        top.appendChild(name);

        var items = menuItems(card);

        if (items.length) {
            // Under 576 px its icon only (the stylesheet), so the name keeps
            // the line.
            var open = quietButton(kit, kit.t('tc_open'), 'bi-box-arrow-up-right');

            open.classList.add('ws-tc-open');
            open.setAttribute('aria-label', kit.t('tc_open'));
            open.title = kit.t('tc_open');

            open.addEventListener('click', function (event) {
                event.stopPropagation();
                go(tableUrl(card, 'open'));
            });
            top.appendChild(open);

            var more = kit.el('button', 'pg-icon-button pg-icon-button-sm');

            more.type = 'button';
            more.setAttribute('aria-label', kit.t('tc_menu'));
            more.setAttribute('aria-haspopup', 'menu');
            more.title = kit.t('tc_menu');
            more.appendChild(kit.icon('bi-three-dots'));
            more.addEventListener('click', function (event) {
                var place = more.getBoundingClientRect();
                var actions = {
                    open: { icon: 'bi-box-arrow-up-right', label: kit.t('tc_open'), action: function () { go(tableUrl(card, 'open')); } },
                    new_row: { icon: 'bi-plus-lg', label: kit.t('tc_new_row'), action: function () { go(tableUrl(card, 'new_row')); } },
                    download: { icon: 'bi-file-earmark-excel', label: kit.t('tc_download'), action: function () { go(tableUrl(card, 'download')); } },
                    copy: { icon: 'bi-link-45deg', label: kit.t('tc_copy_link'), action: function () { hooks.copy(hooks.absolute(tableUrl(card, 'open'))); } }
                };

                event.stopPropagation();
                hooks.menu(more, place.left, place.bottom + 4, items.map(function (key) { return actions[key]; }));
            });
            top.appendChild(more);
        }

        box.appendChild(top);

        if (card.state === 'binned') {
            var restore = null;

            if (card.can_restore) {
                restore = quietButton(kit, kit.t('tc_restore'), 'bi-arrow-counterclockwise');
                restore.addEventListener('click', function (event) {
                    event.stopPropagation();
                    go(tableUrl(card, 'bin'));
                });
            }

            box.appendChild(stateNode(kit, kit.t('tc_binned'), restore));
            return box;
        }

        if (card.rows && card.rows.length) {
            box.appendChild(rowsNode(kit, card));
        } else {
            var add = null;

            if (mayAddRow(card)) {
                add = quietButton(kit, kit.t('tc_new_row'), 'bi-plus-lg');
                add.addEventListener('click', function (event) {
                    event.stopPropagation();
                    go(tableUrl(card, 'new_row'));
                });
            }

            box.appendChild(stateNode(kit, kit.t('tc_empty'), add));
        }

        var line = footWords(card, kit.t, Math.floor(Date.now() / 1000), dayText(kit)).join(' · ');
        var foot = kit.el('div', 'ws-tc-foot pg-text-meta text-truncate', line);

        foot.title = line;
        box.appendChild(foot);
        return box;
    }

    // The Data tile: the table icon on the Data screen's teal.
    function tile(kit) {
        var node = kit.el('span', 'pg-icon-tile pg-tone-teal');

        node.setAttribute('aria-hidden', 'true');
        node.appendChild(kit.icon('bi-table'));
        return node;
    }

    window.PGWsTableCard = {
        card: cardNode,
        tableUrl: tableUrl,
        menuItems: menuItems,
        footWords: footWords
    };
}());
