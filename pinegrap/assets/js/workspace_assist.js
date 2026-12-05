/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work card of an assistant's job in a channel: the one
 * message a "Complete with an assistant" flow box posts in its report
 * channel. The server draws the card from the job for each reader
 * (includes/workspace/assist_card.php) and the conversation reads it again
 * with its tick while the job works; this file binds its buttons: a row's
 * approve and dismiss (today's change routes), View change (today's change
 * card in a drawer), Undo of a change the job applied, Approve all,
 * Dismiss all, Undo this run and Stop.
 *
 * assets/js/workspace.js draws the conversation and calls in here with its
 * own helpers. What a reader may do is decided by the server and checked
 * again when it is sent. Every text comes from the #ws-config block.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The change shown in the drawer, so a redraw of its card brings the
    // drawer up to date too.
    var shown = null;

    // Today's card of one proposal (workspace.js changesNode()), in a drawer.
    function viewChange(message, view, h, changeId) {
        var node = h.offcanvas('ws-assist-change', h.t('assist_change'));

        shown = { message: message.id, change: changeId, node: node };
        fillChange(message, view, h);
        h.clear(node.querySelector('.drawer-footer')).classList.add('d-none');
        h.showOffcanvas(node);
    }

    function fillChange(message, view, h) {
        var body = h.clear(shown.node.querySelector('.drawer-body'));
        var entry = ((message.assist && message.assist.changes) || {})[shown.change];

        if (!entry) {
            body.appendChild(h.el('p', 'pg-text-2', h.t('assist_gone')));
            return;
        }

        var changes = view.changesNode({ id: message.id, sender: message.sender, changes: [entry] });
        var title = changes.querySelector('.ws-drafts-title');

        // The drawer's head names it; the box's own head names the writer
        // of a reply, which a work card is not.
        if (title) {
            title.remove();
        }

        body.appendChild(changes);
    }

    // One request at a time: the buttons wait while it runs, and every
    // answer ends in a fresh read of the conversation.
    function send(buttons, view, h, action, data, done) {
        buttons.forEach(function (button) { button.disabled = true; });

        h.api(action, data).then(function (answer) {
            if (done) {
                done(answer || {});
            }

            view.sync();
        }).catch(function (error) {
            buttons.forEach(function (button) { button.disabled = false; });
            h.fail(error);
            view.sync();
        });
    }

    function node(message, view, h) {
        var card = message.assist;
        var wrap = h.el('div', 'ws-assist-wrap');

        // Server-drawn: every word was escaped in assist_card.php.
        wrap.innerHTML = card.html || '';

        var all = function () {
            return Array.prototype.slice.call(wrap.querySelectorAll('button[data-ws-assist]'));
        };

        wrap.addEventListener('click', function (event) {
            var button = event.target.closest('[data-ws-assist]');

            if (!button || !wrap.contains(button) || (button.tagName !== 'BUTTON')) {
                return;
            }

            event.stopPropagation();

            var what = button.getAttribute('data-ws-assist');
            var changeId = parseInt(button.getAttribute('data-change') || '0', 10);

            if (what === 'view') {
                viewChange(message, view, h, changeId);
            } else if (what === 'apply') {
                send([button], view, h, 'ws_ai_change_apply', { change_id: changeId });
            } else if (what === 'dismiss') {
                send([button], view, h, 'ws_ai_change_dismiss', { change_id: changeId });
            } else if (what === 'apply-all') {
                h.ask(h.t('assist_apply_ask', button.getAttribute('data-count')), h.t('assist_apply_all')).then(function (yes) {
                    if (yes) {
                        send(all(), view, h, 'ws_assist_decide_all', { job_id: card.job_id, decision: 'apply' }, function (answer) {
                            h.toast(answer.text, answer.left || answer.failed ? 'warning' : 'success');
                        });
                    }
                });
            } else if (what === 'dismiss-all') {
                send(all(), view, h, 'ws_assist_decide_all', { job_id: card.job_id, decision: 'dismiss' }, function (answer) {
                    h.toast(answer.text, answer.left ? 'warning' : 'success');
                });
            } else if (what === 'undo') {
                send([button], view, h, 'ws_agent_change_undo', { change_id: changeId }, function () {
                    h.toast(h.t('assist_undone'), 'success');
                });
            } else if (what === 'undo-run') {
                h.ask(h.t('assist_undo_ask', button.getAttribute('data-count')), h.t('assist_undo_run'), true).then(function (yes) {
                    if (yes) {
                        send(all(), view, h, 'ws_assist_undo_run', { job_id: card.job_id }, function (answer) {
                            h.toast(answer.text, answer.failed ? 'warning' : 'success');
                        });
                    }
                });
            } else if (what === 'stop') {
                h.ask(h.t('assist_stop_ask'), h.t('assist_stop'), true).then(function (yes) {
                    if (yes) {
                        send([button], view, h, 'ws_assist_stop', { job_id: card.job_id }, function () {
                            h.toast(h.t('assist_stopped'), 'success');
                        });
                    }
                });
            }
        });

        // The drawer of a change of this card follows the card.
        if (shown && (shown.message === message.id) && shown.node.open) {
            fillChange(message, view, h);
        }

        return wrap;
    }

    window.PGWsAssist = { node: node };
})();
