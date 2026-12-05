/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the work card of an assistant's job in a channel: the one
 * message a "Complete with an assistant" flow box posts in its report
 * channel. The server draws the card from the job for each reader
 * (includes/workspace/assist_card.php) and the conversation reads it again
 * with its tick while the job works; this file binds its buttons: a row's
 * approve and dismiss (today's change routes), See the difference (the
 * proposal's drawer, drawn by includes/workspace/assist_diff.php, with
 * Approve and apply, Edit, Dismiss and Open the record), Undo of a change the job applied, Approve all,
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

    // The proposal open in the difference drawer.
    var diff = null;

    // "See the difference": the drawer of one proposal, drawn on the server
    // for the reader (includes/workspace/assist_diff.php).
    function openDiff(message, view, h, changeId) {
        var node = h.offcanvas('ws-assist-diff', '');

        node.classList.add('ws-diff-drawer');
        node.style.width = 'min(60rem, 100vw)';
        diff = { message: message.id, change: changeId, node: node, view: view, h: h };

        if (!node.getAttribute('data-ws-diff-bound')) {
            node.setAttribute('data-ws-diff-bound', '1');
            node.addEventListener('click', diffClick);
        }

        loadDiff();

        if (!node.open) {
            h.showOffcanvas(node);
        }
    }

    function loadDiff() {
        var shown = diff;
        var body = shown.node.querySelector('.drawer-body');

        body.setAttribute('aria-busy', 'true');

        shown.h.api('ws_assist_diff', { change_id: shown.change }).then(function (answer) {
            if (diff === shown) {
                fillDiff(answer || {});
            }
        }).catch(function () {
            if (diff === shown) {
                fillDiff({ body: '' });
            }
        });
    }

    function fillDiff(answer) {
        var node = diff.node;
        var header = node.querySelector('.drawer-header');
        var close = header.querySelector('.btn-close');
        var body = node.querySelector('.drawer-body');
        var foot = node.querySelector('.drawer-footer');

        Array.prototype.slice.call(header.children).forEach(function (child) {
            if (child !== close) {
                child.remove();
            }
        });

        // Server-drawn: every word was escaped in assist_diff.php.
        close.insertAdjacentHTML('beforebegin', answer.head || '');
        body.removeAttribute('aria-busy');
        body.innerHTML = answer.body || '';

        if (!answer.body) {
            body.appendChild(diff.h.el('p', 'pg-text-2', diff.h.t('assist_gone')));
        }

        // The foot lays its buttons out from the left, Dismiss and Open the
        // record pushed to the right by a spacer.
        foot.classList.remove('justify-content-end');
        foot.innerHTML = answer.foot || '';
        foot.classList.toggle('d-none', !answer.foot);
        node.setAttribute('aria-label', (header.querySelector('.drawer-title') || {}).textContent || '');
    }

    // Edit: each field's box in place of the proposed words, Save and Cancel
    // in place of the other buttons of the foot.
    function editMode(on) {
        var node = diff.node;

        node.querySelectorAll('.ws-diff-input').forEach(function (input) {
            input.hidden = !on;
            input.parentNode.querySelector('[data-ws-diff-shown]').hidden = on;
        });
        node.querySelectorAll('.drawer-footer [data-ws-diff]').forEach(function (button) {
            var what = button.getAttribute('data-ws-diff');

            button.hidden = on ? ((what !== 'save') && (what !== 'cancel')) : ((what === 'save') || (what === 'cancel'));
        });

        var input = node.querySelector('.ws-diff-pane:not([hidden]) .ws-diff-input');

        if (on && input) {
            input.focus();
        }
    }

    // Each field typed again is saved in turn; the drawer and the card are
    // read again afterwards.
    function saveEdits(button) {
        var shown = diff;
        var edits = [];

        shown.node.querySelectorAll('.ws-diff-input').forEach(function (input) {
            if (input.value !== input.defaultValue) {
                edits.push({ field: input.closest('.ws-diff-pane').getAttribute('data-field'), value: input.value });
            }
        });

        if (!edits.length) {
            editMode(false);
            return;
        }

        button.disabled = true;

        edits.reduce(function (chain, edit) {
            return chain.then(function () {
                return shown.h.api('ws_assist_change_edit', { change_id: shown.change, field: edit.field, value: edit.value });
            });
        }, Promise.resolve()).then(function () {
            shown.h.toast(shown.h.t('assist_edited'), 'success');
        }).catch(function (error) {
            shown.h.fail(error);
        }).then(function () {
            button.disabled = false;
            shown.view.sync();

            if (diff === shown) {
                loadDiff();
            }
        });
    }

    function decide(button, action) {
        var shown = diff;

        button.disabled = true;
        shown.h.api(action, { change_id: shown.change }).catch(function (error) {
            shown.h.fail(error);
        }).then(function () {
            button.disabled = false;
            shown.view.sync();

            if (diff === shown) {
                loadDiff();
            }
        });
    }

    function diffClick(event) {
        var button = event.target.closest('[data-ws-diff]');

        if (!diff || !button || (button.tagName !== 'BUTTON') || button.disabled) {
            return;
        }

        var what = button.getAttribute('data-ws-diff');

        if (what === 'tab') {
            button.parentNode.querySelectorAll('[role="tab"]').forEach(function (tab) {
                var on = (tab === button);

                tab.setAttribute('aria-selected', on ? 'true' : 'false');
                tab.tabIndex = on ? 0 : -1;
                document.getElementById(tab.getAttribute('aria-controls')).hidden = !on;
            });
        } else if (what === 'go') {
            diff.change = parseInt(button.getAttribute('data-change') || '0', 10);
            loadDiff();
        } else if (what === 'apply') {
            decide(button, 'ws_ai_change_apply');
        } else if (what === 'dismiss') {
            decide(button, 'ws_ai_change_dismiss');
        } else if (what === 'edit') {
            editMode(true);
        } else if (what === 'cancel') {
            loadDiff();
        } else if (what === 'save') {
            saveEdits(button);
        }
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

            if (what === 'diff') {
                openDiff(message, view, h, changeId);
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

        return wrap;
    }

    window.PGWsAssist = { node: node };
})();
