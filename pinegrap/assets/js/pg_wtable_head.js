/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Data table's head (workspace_wtables.php?id=N): builds the shared
 * document head (window.pgDocHead) into the host the server drew
 * (ws_wtable_screen_bar(), [data-ws-wt-head]). The host holds the slot
 * (Table and Board, "Filter" with its box), the rows of "⋯" as hidden
 * entries and the New row link; each row runs by clicking its entry, so the
 * screen's own handlers (drawers, posts, the canvas, the downloads) still do
 * the work. The name renames in place through the "Name and description"
 * form, which only someone who may change the table is given.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (window) {
    'use strict';

    var doc = window.document;

    // Below this width the slot has a line of its own under the head.
    var PHONE_LINE = '(max-width: 575.98px)';

    /**
     * Runs an entry of the hidden rows: a drawer or dialog opens through
     * pgUI, anything else takes a click (a link, a post, the canvas).
     */
    function run(node) {
        var toggle = node.getAttribute('data-bs-toggle');
        var target = toggle ? doc.querySelector(node.getAttribute('data-bs-target')) : null;

        if (target && window.pgUI && (toggle === 'drawer' || toggle === 'dialog')) {
            window.pgUI.ready(function () {
                window.pgUI[toggle].show(target);
            });
            return;
        }

        node.click();
    }

    /**
     * The head's menu from the hidden rows: an entry keyed download, delete
     * or share goes to that place, the rest are the kind's own rows in their
     * order; a row under a header carries the header in its words.
     */
    function readRows(list) {
        var menu = { own: [] };
        var share = null;
        var header = '';

        if (!list) {
            return { menu: menu, share: share };
        }

        Array.prototype.forEach.call(list.children, function (li) {
            var head = li.querySelector('.menu-header');
            var entry = li.querySelector('.menu-item');

            if (head) {
                header = head.textContent.trim();
                return;
            }

            if (!entry) {
                header = '';
                return;
            }

            var icon = entry.querySelector('.bi');
            var found = icon ? icon.className.match(/\bbi-[\w-]+/) : null;
            var label = entry.textContent.trim();
            var row = {
                icon: found ? found[0] : undefined,
                label: header ? header + ': ' + label : label,
                onClick: function () {
                    run(entry);
                }
            };
            var key = entry.getAttribute('data-ws-wt-key');

            if (key === 'share') {
                share = { onClick: row.onClick };
            } else if (key === 'download' || key === 'delete') {
                menu[key] = row;
            } else {
                menu.own.push(row);
            }
        });

        return { menu: menu, share: share };
    }

    /**
     * Under 576 px Table / Board and "Filter" stand on a line under the head
     * (board L3 of the rounder look); from 576 px they are back in the head.
     */
    function placeSlot(api, host, holder, slot) {
        var line = doc.createElement('div');
        var query = window.matchMedia ? window.matchMedia(PHONE_LINE) : null;

        line.className = 'ws-wt-head-line';
        api.root.parentNode.insertBefore(line, api.root.nextSibling);

        function place() {
            var narrow = !!(query && query.matches);

            api.closeMenu();
            (narrow ? line : holder).appendChild(slot);
            line.hidden = !narrow;
        }

        place();

        if (query) {
            if (typeof query.addEventListener === 'function') {
                query.addEventListener('change', place);
            } else if (typeof query.addListener === 'function') {
                query.addListener(place);
            }
        }
    }

    /**
     * Notes the table as the latest opened in this browser, for the person
     * the page is for: Today's "My tables" reads the list (workspace.js,
     * homeTablesKept(), the same key). Six ids, latest first; a private
     * window keeps none.
     */
    function remember(options) {
        var id = parseInt(options.table, 10);

        if (!(id > 0)) {
            return;
        }

        var key = 'ws-wt-recent:' + String(window.location.pathname || '').replace(/[^/]*$/, '') + ':' + (parseInt(options.me, 10) || 0);

        try {
            var kept = JSON.parse(window.localStorage.getItem(key) || '[]');
            var list = [id];

            (Array.isArray(kept) ? kept : []).forEach(function (other) {
                if ((typeof other === 'number') && (other > 0) && (other !== id)) {
                    list.push(other);
                }
            });

            window.localStorage.setItem(key, JSON.stringify(list.slice(0, 6)));
        } catch (e) {
            // No storage: the table opens the same.
        }
    }

    function start() {
        var host = doc.querySelector('[data-ws-wt-head]');
        var options;

        if (!host || !window.pgDocHead || host.getAttribute('data-ws-wt-head-built')) {
            return;
        }

        try {
            options = JSON.parse(host.getAttribute('data-ws-wt-head'));
        } catch (e) {
            return;
        }

        host.setAttribute('data-ws-wt-head-built', '1');
        remember(options);

        var slot = host.querySelector('.ws-wt-head-slot');
        var rows = readRows(host.querySelector('.ws-wt-head-rows'));
        var newRow = host.querySelector('.ws-wt-head-new');
        var nameField = doc.getElementById('ws_wt_name');
        var head = {
            kind: options.kind,
            name: options.name,
            meta: options.meta,
            state: options.state || null,
            stateInfo: options.state === 'saved' ? { time: Date.now() } : { reason: options.reason || '' },
            menu: rows.menu
        };

        // The head holds the slot in a holder: under 576 px the slot moves
        // out of it to a line of its own under the head, so the head's menu
        // never takes it there.
        var holder = null;

        if (slot && slot.firstChild) {
            holder = doc.createElement('span');
            holder.className = 'ws-wt-head-holder';
            holder.appendChild(slot);
            head.slot = holder;
        }

        if (rows.share) {
            head.share = rows.share;
        }

        // New row follows its link: the screen's handler opens the row
        // drawer in place, or the link goes to the page that holds it.
        if (newRow) {
            head.main = {
                label: newRow.textContent,
                icon: 'bi-plus-lg',
                onClick: function () {
                    newRow.click();
                }
            };
        }

        // A new name is saved through the "Name and description" form.
        if (nameField && nameField.form) {
            if (nameField.maxLength > 0) {
                head.nameMax = nameField.maxLength;
            }

            head.rename = function (name) {
                nameField.value = name;
                api.setState('saving');

                if (typeof nameField.form.requestSubmit === 'function') {
                    nameField.form.requestSubmit();
                } else {
                    nameField.form.submit();
                }
            };
        }

        var api = window.pgDocHead.build(head);

        host.insertBefore(api.root, host.firstChild);

        // New row keeps its name as tooltip: under 576 px it is the round
        // filled plus alone.
        var main = api.root.querySelector('.pg-doc-head-main');

        if (main) {
            main.title = main.textContent;
        }

        if (holder) {
            placeSlot(api, host, holder, slot);
        }

        // A post from the page saves: the head says so till the page comes
        // back. A form whose submit another handler stopped (a confirm said
        // no) leaves the state as it is.
        window.addEventListener('submit', function (event) {
            var form = event.target;

            if (!event.defaultPrevented && form && String(form.method).toLowerCase() === 'post') {
                api.setState('saving');
            }
        });
    }

    if (doc.readyState === 'loading') {
        doc.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})(window);
