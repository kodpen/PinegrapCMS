/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Bring back from the archive". The server is asked to bring
 * the channel back; when a guest's link or a share link would work again
 * with it, nothing is written and its answer names them
 * (ws_channel_back_ask(), includes/workspace/channel_back.php). The window
 * lists them with "End their links", ticked, and asks again with the choice.
 * Somebody who may not keep them reads that they are ended.
 *
 * assets/js/workspace.js calls window.PGWsChannelBack.bring() from the
 * channel's menu and lends its helpers through window.PGWsKit. Every text
 * comes from the #ws-config block (ws_share_link_js_strings()).
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The rows a part names before "+n more".
    var SHOWN = 20;

    // One part of the window: its heading with the count, then a row each.
    function part(box, title, rows) {
        var h = window.PGWsKit;

        if (!rows.length) {
            return;
        }

        var list = h.el('ul', 'list-unstyled mb-3');

        box.appendChild(h.el('div', 'pg-field-label', title + ' · ' + rows.length));

        rows.slice(0, SHOWN).forEach(function (row) {
            var item = h.el('li', 'd-flex align-items-start gap-3 py-1');
            var text = h.el('div', 'ws-sharing-text');

            item.appendChild(h.icon(row.icon, 'fg-secondary'));
            text.appendChild(h.el('div', 'text-break', row.name));
            text.appendChild(h.el('div', 'pg-text-meta', row.line));
            item.appendChild(text);
            list.appendChild(item);
        });

        if (rows.length > SHOWN) {
            list.appendChild(h.el('li', 'pg-text-meta', h.t('cbk_more', rows.length - SHOWN)));
        }

        box.appendChild(list);
    }

    // What stands under the question, and what the person chose in it.
    function details(ask) {
        var h = window.PGWsKit;
        var node = h.el('div');
        var choice = h.el('div', 'ws-back-choice');
        var tick = null;

        part(node, h.t('cbk_guests'), ask.guests);
        part(node, h.t('cbk_links'), ask.links);

        if (ask.may_keep) {
            var row = h.el('label', 'd-flex align-items-center gap-2');

            tick = h.el('input', 'pg-checkbox');
            tick.type = 'checkbox';
            tick.checked = true;
            row.appendChild(tick);
            row.appendChild(h.el('span', 'pg-text-2', h.t('cbk_end')));
            choice.appendChild(row);
            choice.appendChild(h.el('div', 'pg-field-help', h.t('cbk_end_help')));
        } else {
            choice.appendChild(h.el('div', 'pg-field-help', h.t('cbk_ended')));
        }

        node.appendChild(choice);

        return {
            node: node,
            links: function () { return (tick && !tick.checked) ? 'keep' : 'end'; }
        };
    }

    // Brings the channel back; true once it is, false when the window was
    // closed without an answer.
    function bring(channel) {
        var h = window.PGWsKit;

        return h.api('ws_channel_archive', { channel_id: channel.id, archive: 0 }).then(function (data) {
            if (!data.ask) {
                return true;
            }

            var body = details(data.ask);

            return h.ask(h.t('cbk_title', data.ask.name), h.t('unarchive'), false, body.node, {
                run: function () {
                    return h.api('ws_channel_archive', { channel_id: channel.id, archive: 0, links: body.links() });
                }
            });
        });
    }

    window.PGWsChannelBack = { bring: bring };
}());
