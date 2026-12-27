/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the working notes kept with a flow box "Complete with an
 * assistant", under "Keep working notes" on its Job tab
 * (includes/workspace/assist_notes.php, panel action ws_flow_assist_notes):
 * a row for each note of a job whose words the person is told, with Delete.
 * Nothing is drawn while there is none.
 *
 * window.PGWsFlowAssistNotes.draw(box, node, h) draws the list into box for
 * the box node: h.K is window.PGWsKit, h.flow the flow.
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

    // The notes of each box as last read, kept while the panel is drawn again.
    var shown = {};

    function draw(box, node, h) {
        var part = h.K.el('div', 'wsf-assist-kept mt-3');
        var key = ((h.flow || {}).id || 0) + ':' + node.id;

        box.appendChild(part);

        if (!(h.flow || {}).id) {
            return;
        }

        if (shown[key]) {
            fill(part, node, h, key);
        }

        read(part, node, h, key, {});
    }

    function read(part, node, h, key, data) {
        return h.K.api('ws_flow_assist_notes', Object.assign({ flow_id: h.flow.id, node_id: node.id }, data)).then(function (answer) {
            shown[key] = (answer && answer.notes) || [];
            fill(part, node, h, key);
        }).catch(function (error) {
            h.K.clear(part);
            part.appendChild(h.K.el('p', 'pg-text-meta mb-0', (error && error.message) || h.K.t('error_generic')));
        });
    }

    function fill(part, node, h, key) {
        var K = h.K;
        var list = K.el('div', 'wsf-links');

        K.clear(part);

        if (!shown[key].length) {
            return;
        }

        part.appendChild(K.el('div', 'pg-field-label', K.t('fl_assist_notes_kept')));
        shown[key].forEach(function (one) {
            var row = K.el('div', 'wsf-link-row flex-nowrap align-items-start');
            var drop = K.el('button', 'pg-icon-button');

            row.appendChild(K.el('span', 'pg-text-meta flex-grow-1 text-break', one.note));
            drop.type = 'button';
            drop.setAttribute('aria-label', K.t('fl_assist_notes_kept_delete'));
            drop.title = K.t('fl_assist_notes_kept_delete');
            drop.appendChild(K.icon('bi-trash'));
            drop.addEventListener('click', function () {
                K.ask(K.t('fl_assist_notes_kept_ask'), K.t('fl_assist_notes_kept_delete'), true).then(function (yes) {
                    if (yes) {
                        read(part, node, h, key, { job_id: one.job_id, note: one.note });
                    }
                });
            });
            row.appendChild(drop);
            list.appendChild(row);
        });
        part.appendChild(list);
        part.appendChild(K.el('div', 'pg-field-help mt-1', K.t('fl_assist_notes_kept_help')));
    }

    window.PGWsFlowAssistNotes = { draw: draw };
})();
