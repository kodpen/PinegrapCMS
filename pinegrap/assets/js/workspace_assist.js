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
 * Approve and apply, Edit, Dismiss, Have the assistant correct it and Open
 * the record), Undo of a change the job applied, Approve all, Dismiss all,
 * Undo this run and Stop, and the answers to a question of the job (a
 * choice, Leave it or a typed answer, includes/workspace/assist_answers.php).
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

    // The proposal open in the difference drawer: change is the one drawn (0
    // before the first answer), the one its buttons act on; asked the one read
    // last and turn its number, so only that answer is drawn.
    var diff = null;

    // "See the difference": the drawer of one proposal, drawn on the server
    // for the reader (includes/workspace/assist_diff.php).
    function openDiff(message, view, h, changeId) {
        var node = h.offcanvas('ws-assist-diff', '');

        node.classList.add('ws-diff-drawer');
        node.style.setProperty('--pg-drawer-width', '60rem');
        diff = { message: message.id, change: 0, asked: 0, turn: 0, node: node, view: view, h: h };

        if (!node.getAttribute('data-ws-diff-bound')) {
            node.setAttribute('data-ws-diff-bound', '1');
            node.addEventListener('click', diffClick);
            node.addEventListener('keydown', diffKey);
        }

        // The proposal the drawer showed last is not this one.
        fillDiff({ said: ' ' });
        loadDiff(changeId);

        if (!node.open) {
            h.showOffcanvas(node);
        }
    }

    function loadDiff(change) {
        var shown = diff;
        var body = shown.node.querySelector('.drawer-body');
        var turn = ++shown.turn;

        shown.asked = change;

        // Until the answer is in, the one drawn stays and its buttons mean it.
        function draw(answer) {
            if ((diff === shown) && (turn === shown.turn)) {
                shown.change = change;
                fillDiff(answer);
            }
        }

        body.setAttribute('aria-busy', 'true');

        shown.h.api('ws_assist_diff', { change_id: change }).then(function (answer) {
            draw(answer || {});
        }).catch(function (error) {
            // A proposal that is gone says so in the server's words; a line
            // that failed says that, not that the proposal is gone.
            draw({ said: error && error.message });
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
        keepChoices(body);

        if (!answer.body) {
            body.appendChild(diff.h.el('p', 'pg-text-2', answer.said || diff.h.t('assist_gone')));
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

        // Another proposal still on its way would take the boxes' place.
        diff.turn++;
        diff.asked = diff.change;
        node.querySelector('.drawer-body').removeAttribute('aria-busy');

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
        var change = shown.change;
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

        // A refused value keeps the boxes open with what was typed, so it
        // can be put right; reading the drawer again would drop it.
        var kept = false;

        edits.reduce(function (chain, edit) {
            return chain.then(function () {
                return shown.h.api('ws_assist_change_edit', { change_id: change, field: edit.field, value: edit.value });
            });
        }, Promise.resolve()).then(function () {
            shown.h.toast(shown.h.t('assist_edited'), 'success');
        }).catch(function (error) {
            kept = true;
            shown.h.fail(error);
        }).then(function () {
            button.disabled = false;
            shown.view.sync();

            if ((diff === shown) && (shown.asked === change) && !kept) {
                loadDiff(change);
            }
        });
    }

    // What an applied change's write had to say (changeApplied()), as the
    // server gives it to this reader. One general line alone, in place of what
    // they may not read, is said in the corner.
    function appliedSaid(h, answer) {
        var lines = (answer && answer.warnings) || [];

        if ((lines.length === 1) && ((lines[0] === h.t('assist_decided_for')) || (lines[0] === h.t('assist_decided_none')))) {
            h.toast(lines[0], 'success');
        } else {
            h.changeApplied(answer, '');
        }
    }

    // What the person set before this drawing is set again
    // (pg_assistant_cards.js).
    function keepChoices(place) {
        if (window.pgAssistantCards) {
            window.pgAssistantCards.choices(place);
        }
    }

    // What the person set beside the button (change_choices.php), or null
    // while a tick the change needs is not set.
    function chosen(place) {
        var missing = place ? place.querySelector('[data-ws-choice]:invalid') : null;

        if (missing) {
            missing.reportValidity();
            return null;
        }

        return Array.prototype.map.call(place ? place.querySelectorAll('[data-ws-choice]:checked, [data-ws-choice][type=email]') : [], function (box) {
            return box.getAttribute('data-ws-choice') + (box.type === 'email' ? '=' + box.value : '');
        });
    }

    // The question of a yes that has one (ws_change_press_asks()), with what
    // was chosen beside the button after it, as the change's own card asks.
    function asksFirst(h, button, place) {
        var question = button.getAttribute('data-asks');

        if (!question) {
            return Promise.resolve(true);
        }

        return h.ask([question].concat(Array.prototype.map.call(place.querySelectorAll('.ws-change-choice'), function (choice) {
            var typed = choice.querySelector('[data-ws-choice][type=email]');

            return typed ? choice.querySelector('label').textContent + ': ' + typed.value + '.' : choice.querySelector('.ws-change-warning').textContent;
        })).join(' '), button.textContent.trim() || h.t('change_apply'), true);
    }

    function decide(button, action) {
        var shown = diff;
        var change = shown.change;
        var choices = (action === 'ws_ai_change_apply') ? chosen(shown.node) : [];

        if (!choices) {
            return;
        }

        asksFirst(shown.h, button, shown.node).then(function (yes) {
            if (yes) {
                decided(shown, change, button, action, choices);
            }
        });
    }

    function decided(shown, change, button, action, choices) {
        button.disabled = true;
        shown.h.api(action, (action === 'ws_ai_change_apply') ? { change_id: change, choices: choices } : { change_id: change }).then(function (answer) {
            appliedSaid(shown.h, answer);
        }).catch(function (error) {
            shown.h.fail(error);
        }).then(function () {
            button.disabled = false;
            shown.view.sync();

            // Moved on to another proposal meanwhile: that one stays.
            if ((diff === shown) && (shown.asked === change)) {
                loadDiff(change);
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
            loadDiff(parseInt(button.getAttribute('data-change') || '0', 10));
        } else if (what === 'apply') {
            decide(button, 'ws_ai_change_apply');
        } else if (what === 'dismiss') {
            decide(button, 'ws_ai_change_dismiss');
        } else if (what === 'edit') {
            editMode(true);
        } else if (what === 'cancel') {
            loadDiff(diff.change);
        } else if (what === 'save') {
            saveEdits(button);
        } else if (what === 'correct') {
            correct(button);
        }
    }

    // The field tabs keep one stop in the Tab order: arrow keys, Home and
    // End move between them and show the tab reached.
    function diffKey(event) {
        var tab = event.target.closest ? event.target.closest('[data-ws-diff="tab"]') : null;

        if (!diff || !tab) {
            return;
        }

        var all = Array.prototype.slice.call(tab.parentNode.querySelectorAll('[data-ws-diff="tab"]'));
        var at = all.indexOf(tab);
        var back = (document.dir === 'rtl') ? 'ArrowRight' : 'ArrowLeft';
        var on = (back === 'ArrowLeft') ? 'ArrowRight' : 'ArrowLeft';
        var to = -1;

        if (event.key === on) {
            to = (at + 1) % all.length;
        } else if (event.key === back) {
            to = (at - 1 + all.length) % all.length;
        } else if (event.key === 'Home') {
            to = 0;
        } else if (event.key === 'End') {
            to = all.length - 1;
        }

        if (to >= 0) {
            event.preventDefault();
            all[to].click();
            all[to].focus();
        }
    }

    // "Have the assistant correct it": a reply to the card in the writing
    // box, the record named; a decider's reply is read by the job.
    function correct(button) {
        var shown = diff;
        var view = shown.view;

        if (!view.channel || !view.channel.can_post || !view.drawReplyBar) {
            return;
        }

        shown.h.hideOffcanvas(shown.node);
        view.reply = (view.findMessage && view.findMessage(shown.message)) || { id: shown.message };
        view.drawReplyBar();
        view.insertText((button.getAttribute('data-title') || '') + ': ');
    }

    // One request at a time: the buttons wait while it runs, and every
    // answer ends in a fresh read of the conversation. A done request draws
    // the card anew without them; one that left something as it was (a run
    // whose undo was refused answers so too) may change nothing on the card,
    // so they are given back.
    function send(buttons, view, h, action, data, done) {
        var off = function (on) {
            buttons.forEach(function (button) { button.disabled = on; });
        };

        off(true);

        h.api(action, data).then(function (answer) {
            answer = answer || {};

            if (done) {
                done(answer);
            }

            if (answer.failed || answer.left || (answer.done === 0)) {
                off(false);
            }

            view.sync();
        }).catch(function (error) {
            off(false);
            h.fail(error);
            view.sync();
        });
    }

    function node(message, view, h) {
        var card = message.assist;
        var wrap = h.el('div', 'ws-assist-wrap');

        // Server-drawn: every word was escaped in assist_card.php.
        wrap.innerHTML = card.html || '';
        keepChoices(wrap);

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

            var itemId = parseInt(button.getAttribute('data-item') || '0', 10);

            if ((what === 'answer') || (what === 'leave') || (what === 'answer-text')) {
                answer(wrap, button, view, h, card.job_id, itemId, what);
            } else if (what === 'diff') {
                openDiff(message, view, h, changeId);
            } else if ((what === 'apply') || (what === 'for-good')) {
                // for-good: applied, and not asked again.
                var row = button.closest('.ws-assist-row');
                var choices = chosen(row);

                if (choices) {
                    asksFirst(h, button, row).then(function (yes) {
                        if (yes) {
                            send(Array.prototype.slice.call(row.querySelectorAll('[data-ws-assist="apply"], [data-ws-assist="for-good"], [data-ws-assist="dismiss"]')), view, h, 'ws_ai_change_apply', { change_id: changeId, choices: choices, for_good: (what === 'for-good') ? 1 : 0 }, function (answer) { appliedSaid(h, answer); });
                        }
                    });
                }
            } else if (what === 'dismiss') {
                send([button], view, h, 'ws_ai_change_dismiss', { change_id: changeId });
            } else if (what === 'apply-all') {
                // "Approve all" carries no choice: one that is set is said to stay behind.
                var set = wrap.querySelector('[data-ws-choice]:checked');
                var left = set ? ' ' + set.getAttribute('data-alone') : '';
                // So is what was cut off while it was written.
                left += button.getAttribute('data-cut') ? ' ' + button.getAttribute('data-cut') : '';
                // The changes the card names now, not one proposed while the question stands.
                var listed = Array.prototype.map.call(wrap.querySelectorAll('[data-ws-assist="apply"]'), function (one) { return one.getAttribute('data-change'); }).join(',');

                h.ask(h.t('assist_apply_ask', button.getAttribute('data-count')) + left, h.t('assist_apply_all')).then(function (yes) {
                    if (yes) {
                        send(all(), view, h, 'ws_assist_decide_all', { job_id: card.job_id, decision: 'apply', listed: listed }, function (answer) {
                            // Not every yes wrote something: refused, waiting, or nothing to change.
                            h.toast(answer.text, answer.left || answer.failed || answer.waiting || answer.nothing || answer.refused || answer.cut ? 'warning' : 'success');
                        });
                    }
                });
            } else if (what === 'dismiss-all') {
                send(all(), view, h, 'ws_assist_decide_all', { job_id: card.job_id, decision: 'dismiss' }, function (answer) {
                    h.toast(answer.text, answer.left ? 'warning' : 'success');
                });
            } else if (what === 'open-flow') {
                // A scheduled action opens as a flow of the one it waits for.
                send([button], view, h, 'ws_flow_from_draft', { change_id: changeId }, function (answer) { h.flowOpened(answer); });
            } else if (what === 'undo') {
                // A record with no Recycle Bin asks first.
                asksFirst(h, button, button).then(function (yes) {
                    if (yes) {
                        send([button], view, h, 'ws_agent_change_undo', { change_id: changeId }, function (answer) {
                            h.changeApplied(answer, h.t('assist_undone'));
                        });
                    }
                });
            } else if (what === 'undo-run') {
                h.ask(h.t('assist_undo_ask', button.getAttribute('data-count')), h.t('assist_undo_run'), true).then(function (yes) {
                    if (yes) {
                        send(all(), view, h, 'ws_assist_undo_run', { job_id: card.job_id }, function (answer) {
                            h.toast(answer.text, answer.failed ? 'warning' : 'success');
                        });
                    }
                });
            } else if (what === 'rule-add') {
                // "Add to memory": the rule offered goes into the box's working notes.
                send([button], view, h, 'ws_assist_rule_add', { job_id: card.job_id });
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

        // Enter in a typed answer sends it.
        wrap.addEventListener('keydown', function (event) {
            var input = event.target.closest('[data-ws-assist-input]');

            if (input && (event.key === 'Enter') && !event.isComposing) {
                event.preventDefault();
                event.stopPropagation();

                var go = wrap.querySelector('[data-ws-assist="answer-text"][data-item="' + input.getAttribute('data-ws-assist-input') + '"]');

                if (go && !go.disabled) {
                    go.click();
                }
            }
        });

        return wrap;
    }

    // A question answered: a choice, Leave it or the typed words; the job
    // works again for the record unless it is left.
    function answer(wrap, button, view, h, jobId, itemId, what) {
        var input = wrap.querySelector('[data-ws-assist-input="' + itemId + '"]');
        var words = (what === 'answer') ? (button.getAttribute('data-answer') || '') : ((what === 'answer-text') && input ? input.value.trim() : '');

        if ((what === 'answer-text') && !words) {
            if (input) {
                input.focus();
            }

            return;
        }

        var buttons = Array.prototype.slice.call(wrap.querySelectorAll('button[data-item="' + itemId + '"]'));

        send(buttons, view, h, 'ws_assist_answer', { job_id: jobId, item_id: itemId, answer: words, leave: (what === 'leave') ? 1 : 0 }, function () {
            h.toast(h.t('assist_answered'), 'success');
        });
    }

    window.PGWsAssist = { node: node };
})();
