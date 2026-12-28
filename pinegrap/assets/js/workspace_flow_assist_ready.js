/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the menu "Ready instructions" over the instruction of the
 * flow box "Complete with an assistant": a button beside the field's name
 * opens a list of ready texts (ws_assist_ready_instructions(), served with
 * the box's offer as `ready`); the one chosen is written into the
 * instruction, which the person then changes by hand. A text of their own
 * is replaced only once they agree. A text that needs the records of a list
 * says so under its row; picked while "Kind of job" is "One job", it offers
 * to change to "Over a list" and leads to "Which records".
 *
 * window.PGWsFlowAssistReady.attach(wrap, node, h) adds the menu to the
 * instruction's field wrap of the box node: h.K is window.PGWsKit, h.items
 * the ready texts (key, icon, label, text, records, suits), h.edit whether the flow is
 * being edited, h.changed() saves the box as the canvas does and
 * h.redraw(refocus) draws the panel again. window.PGWsFlowAssistReady.pure
 * holds what reads the texts without the page.
 *
 * Served in assets/js/workspace_flow.min.js after workspace_flow.js
 * (includes/asset_lists/js/workspace_flow.txt); after editing run
 * `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // Is asking needed before the text replaces the instruction? Not for
    // an empty one, nor for one that is still a ready text as written.
    function asks(current, items) {
        var text = String(current || '').trim();

        return (text !== '') && !items.some(function (item) { return String(item.text).trim() === text; });
    }

    // Is "Over a list" offered after the pick? For a text that needs the
    // records of a list while the job is one job.
    function offersList(item, mode) {
        return !!(item && item.records) && ((mode || 'single') !== 'list');
    }

    function attach(wrap, node, h) {
        var K = h.K;
        var t = K.t;
        var items = h.items || [];
        var caption = wrap.querySelector('label, .pg-field-label');

        if (!h.edit || !items.length || !caption) {
            return;
        }

        var id = 'assist-ready-' + node.id;
        var head = caption.closest('.wsf-field-head');
        // A "?" in the line already takes the free room to its left; a second
        // automatic margin would leave it standing in the middle.
        var asked = head && head.querySelector('.wsf-help-ask');
        var open = K.button('pg-button pg-button-ghost pg-button-sm flex-shrink-0' + (asked ? '' : ' ms-auto'), t('fl_assist_ready'));
        var list = K.el('div', 'wsf-values-list d-none');

        // The field's name and the button on one line.
        if (!head) {
            head = K.el('div', 'wsf-field-head mb-1');
            caption.parentNode.insertBefore(head, caption);
            caption.classList.add('mb-0');
            head.appendChild(caption);
        }

        head.appendChild(open);
        list.id = id + '-list';
        list.setAttribute('role', 'group');
        list.setAttribute('aria-label', t('fl_assist_ready'));
        open.setAttribute('aria-controls', list.id);
        open.setAttribute('aria-expanded', 'false');
        open.setAttribute('data-refocus', id);

        var close = function (focus) {
            list.classList.add('d-none');
            open.setAttribute('aria-expanded', 'false');

            if (focus) {
                open.focus();
            }
        };

        items.forEach(function (item) {
            var pick = K.button('wsf-values-pick', item.label, item.icon);

            // What the text needs, in a muted line under its words.
            if (item.records && item.suits) {
                pick.appendChild(K.el('span', 'd-block small fg-secondary', t('fl_assist_ready_needs', item.suits)));
            }

            pick.addEventListener('click', function () {
                if (asks(node.config.instruction, items) && !window.confirm(t('fl_assist_ready_replace'))) {
                    return;
                }

                node.config.instruction = String(item.text);

                // To "Over a list", and on to "Which records" (the control
                // "Go to the box" focuses for the records' problem).
                if (offersList(item, node.config.mode) && window.confirm(t('fl_assist_ready_list_ask'))) {
                    node.config.mode = 'list';
                    h.changed();
                    h.redraw('assist-source-' + node.id);
                    return;
                }

                h.changed();
                h.redraw(id);
            });
            list.appendChild(pick);
        });
        list.appendChild(K.el('div', 'small fg-secondary px-2 pt-1', t('fl_assist_ready_note')));

        open.addEventListener('click', function () {
            if (!list.classList.contains('d-none')) {
                close(false);
                return;
            }

            list.classList.remove('d-none');
            open.setAttribute('aria-expanded', 'true');
            list.querySelector('button').focus();
        });
        list.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                close(true);
            }
        });

        head.parentNode.insertBefore(list, head.nextSibling);
    }

    window.PGWsFlowAssistReady = {
        attach: attach,
        pure: { asks: asks, offersList: offersList }
    };
}());
