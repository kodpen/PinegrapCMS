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

        if (options.back && options.back.url) {
            head.back = {
                label: options.back.label,
                onClick: function () {
                    window.location.href = options.back.url;
                }
            };
        }

        if (slot && slot.firstChild) {
            head.slot = slot;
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
