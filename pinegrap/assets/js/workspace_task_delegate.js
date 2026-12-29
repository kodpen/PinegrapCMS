/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task handed to an assistant, on the screens.
 *
 * assets/js/workspace.js asks this file for its parts and lends it its own
 * helpers (api, ask, t, el, ...):
 *   PGWsTaskDelegate.drawer(task, helpers, onChange) the Assistant part of the
 *                                                    drawer: { node, update(delegation),
 *                                                    underHeading() }
 *   PGWsTaskDelegate.rowTag(container, task, helpers) the assistant on a task row
 *
 * The server keeps the runs and decides who may start, stop or take back
 * one (includes/workspace/delegation.php). What a run proposes waits under
 * its answer on the channel's own cards (changeCards() of
 * assets/js/workspace.js), for the person who asked to apply or set aside
 * (includes/workspace/changes.php); so does the card "Permission needed". What it
 * drew and wrote stands there on the Assistant's own cards
 * (pg_assistant_cards.js, made()), a live page on the channel's
 * (workspace_page_card.js); while something is still being drawn the part is
 * read again, and only the cards that changed are drawn anew. While a run is
 * under way the part reads it again every few seconds; a run of Pinegrap AI
 * is carried on by the screens waiting for it (ws_ai_kick), one call at a
 * time and not more often than every few seconds, as the channel screen does.
 *
 * An MCP server's alias is one of the assistants (key mcp:<server id>), run
 * by Pinegrap AI. A call of its tools that writes waits on the task as a
 * card of type mcp_call that only the person who asked can run, with their
 * own account; the card and the picker offer to connect that account, and
 * the service's sign-in comes back to the task. A server that is an agent
 * itself runs the task on its own (agent mcp): it is carried on the same way
 * as Pinegrap AI, by the screens waiting for it (ws_mcp_agent_kick). When
 * its tool changes things on the service, the run waits first as a card of
 * the same type, and once the person who asked applies it, the agent's
 * answer comes into the run.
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

    // A button of the look's recipes (.pg-button): its gap spaces the icon,
    // so the icon carries no margin.
    function lookButton(h, className, label, iconName, title) {
        var node = h.button(className, label, '', title);

        if (iconName) {
            node.insertBefore(h.icon(iconName, ''), node.firstChild);
        }

        return node;
    }

    var POLL_AI = 4000;
    var POLL_CLAUDE = 8000;

    // The call that carries a run on, by its assistant; Claude's routine
    // runs on its own.
    // A model agent's run is answered by the site's own engine, carried on
    // as Pinegrap AI's; an application agent answers from its own side.
    function kickFor(agent) {
        if ((agent === 'ai') || (String(agent || '').indexOf('model:') === 0)) {
            return 'ws_ai_kick';
        }

        return (agent === 'mcp') ? 'ws_mcp_agent_kick' : '';
    }

    // Is a key a registry agent's (agent:<id>, model:<id>)?
    function isAgentKey(key) {
        return /^(agent|model):[1-9][0-9]*$/.test(String(key || ''));
    }

    // Server-rendered markup: escaped on the PHP side before it got here.
    function html(node, markup) {
        node.innerHTML = markup || '';
        return node;
    }

    // who: a delegate or an assistant ({avatar, initials, tone, name}).
    function face(h, who, className) {
        var img = h.avatar(who || {}, '');
        img.classList.add(className);
        return img;
    }

    // The instruction being written, by task: the page is drawn again when a
    // file joins the task, and the words stay.
    var drafts = {};

    // How many files the runs attached, as they stand. Pure.
    function filesMade(delegation) {
        return ((delegation && delegation.runs) || []).reduce(function (count, item) {
            var made = item.made || {};

            return count + ['pictures', 'videos', 'designs', 'pages'].reduce(function (sum, kind) {
                return sum + (made[kind] || []).length;
            }, 0);
        }, 0);
    }

    // ── The drawer ─────────────────────────────────────────────────────

    function drawer(task, h, onChange) {
        var wrap = h.el('div', 'ws-task-delegate');
        var state = task.delegation;
        var timer = null;
        var busy = false;
        // The channel's cards, made with the first proposal drawn.
        var cards = null;
        // What each run made, by the run's id.
        var madeBoxes = {};
        // Where Stop stands when the place that draws the part has a heading
        // of its own (underHeading()); null: the part draws its own head.
        var bar = null;

        // Read again only while the drawer that holds the part is open: a
        // drawer drawn again for another task leaves this part behind.
        function visible() {
            var panel = wrap.closest('.drawer, dialog.drawer');

            return document.body.contains(wrap) && (!panel || pgUI.drawer.isOpen(panel) || panel.classList.contains('showing'));
        }

        function schedule() {
            if (timer) {
                clearTimeout(timer);
                timer = null;
            }

            if (!state || (!state.open && !state.drawing)) {
                return;
            }

            timer = setTimeout(function () {
                timer = null;

                if (!visible()) {
                    return;
                }

                var kick = kickFor(state.open_agent);
                var step = kick ? h.api(kick).catch(function () {}) : Promise.resolve();

                step.then(function () {
                    return h.api('ws_task_delegation', { task_id: task.id });
                }).then(function (data) {
                    var was = state.open;

                    // Nothing new: an open live page or a playing video of
                    // an earlier run goes on.
                    if (JSON.stringify(data.delegation) === JSON.stringify(state)) {
                        schedule();
                        return;
                    }

                    // Nothing runs, a drawing goes on: the box to write in
                    // stays as it is.
                    if (!was && !data.delegation.open) {
                        remade(data.delegation);
                    } else {
                        update(data.delegation);
                    }

                    if (was && !state.open && onChange) {
                        onChange();
                    }
                }).catch(function () {
                    schedule();
                });
            }, kickFor(state.open_agent) ? POLL_AI : POLL_CLAUDE);
        }

        // What an action answers: the whole task, whose people may have
        // changed too (a task nobody was on gets the person who handed it
        // over), so the drawer is drawn again then.
        function done(data, message) {
            var before = (task.assignees || []).map(function (person) { return person.id; }).join(',');
            var after = (data.task.assignees || []).map(function (person) { return person.id; }).join(',');

            if (message) {
                h.toast(message, 'success');
            }

            if (onChange) {
                onChange();
            }

            if (before !== after) {
                h.openTask(task.id);
                return;
            }

            task.delegate = data.task.delegate;
            task.delegate_name = data.task.delegate_name;
            task.delegate_icon = data.task.delegate_icon;
            update(data.task.delegation);
        }

        function act(action, payload, control, message, sent) {
            if (busy) {
                return Promise.resolve();
            }

            busy = true;

            if (control) {
                control.disabled = true;
            }

            payload.task_id = task.id;

            return h.api(action, payload).then(function (data) {
                busy = false;

                if (sent) {
                    sent();
                }

                done(data, message);
            }).catch(function (error) {
                busy = false;

                if (control) {
                    control.disabled = false;
                }

                h.fail(error);
            });
        }

        // What a run made, in a holder of its own so it is drawn anew alone.
        function madeBox(item) {
            var as = JSON.stringify(item.made || null);

            if (madeBoxes[item.id] && (madeBoxes[item.id].madeAs === as)) {
                return madeBoxes[item.id];
            }

            var box = h.el('div', 'ws-task-delegate-made');

            box.madeAs = as;

            if (item.made && window.pgAssistantCards) {
                box.appendChild(window.pgAssistantCards.made(item.made, {
                    done: reread,
                    again: reread
                }));
                (item.made.pages || []).forEach(function (page) {
                    if (page.file && page.file.page && window.PGWsPageCard) {
                        box.appendChild(h.pageCard(page));
                    }
                });
            }

            return box;
        }

        // The new state, whoever brought it: the reading above, an action's
        // answer, a posted note. The open task is drawn anew when a run's
        // file joined it, for "Files", the cover and the description.
        function take(delegation) {
            var files = filesMade(state);

            state = delegation;
            task.delegation = delegation;

            if (visible() && (filesMade(state) > files)) {
                h.freshTask(task.id);
            }
        }

        // The runs' cards that changed, in place; the rest is not touched.
        function remade(delegation) {
            take(delegation);
            state.runs.forEach(function (item) {
                var old = madeBoxes[item.id];
                var now = old ? madeBox(item) : null;

                if (now && (now !== old)) {
                    madeBoxes[item.id] = now;
                    old.replaceWith(now);
                }
            });
            schedule();
        }

        // Read at once: a piece was finished, or a new run started.
        function reread() {
            h.api('ws_task_delegation', { task_id: task.id }).then(function (data) {
                if (!state.open && !data.delegation.open) {
                    remade(data.delegation);
                } else {
                    update(data.delegation);
                }
            }).catch(function () {});
        }

        // What the task's own proposals stood at when they were last drawn:
        // id => status, of the kinds that change the task or its notes (a
        // call of an MCP server's tool leaves its decision as a note).
        function standing() {
            var out = {};

            (state ? state.runs : []).forEach(function (item) {
                (item.changes || []).forEach(function (change) {
                    if (((change.type === 'task') && (change.action === 'update')) || (change.type === 'task_note') || (change.type === 'mcp_call')) {
                        out[change.id] = change.status;
                    }
                });
            });

            return out;
        }

        // A proposal applied, set aside or a slice further: the runs are read
        // again, and the task drawn again when it was the task or its notes
        // that changed.
        function decided() {
            var before = standing();

            if (onChange) {
                onChange();
            }

            h.api('ws_task_delegation', { task_id: task.id }).then(function (data) {
                update(data.delegation);

                var after = standing();

                if (Object.keys(before).some(function (id) { return after[id] !== before[id]; })) {
                    h.openTask(task.id);
                }
            }).catch(function () {});
        }

        // A task has no decision message to say the warnings in, so they
        // stay on the screen until they are read.
        function told(answer, change) {
            var warnings = (answer && answer.warnings) || [];

            if (!warnings.length) {
                h.toast(h.t(change.agent ? 'mcp_agent_sent' : 'dg_change_done'), 'success');
                return;
            }

            var said = h.el('ul', 'small mb-0');

            warnings.forEach(function (line) {
                said.appendChild(h.el('li', '', line));
            });

            h.ask(h.t('dg_change_done'), '', false, said, { info: true });
        }

        function run(item) {
            var row = h.el('div', 'ws-task-note ws-task-delegate-run');
            var main = h.el('div', 'ws-task-note-main');
            var meta = h.el('div', 'ws-task-note-meta');

            row.appendChild(face(h, item.assistant, 'ws-task-note-avatar'));

            meta.appendChild(h.el('b', '', item.assistant.name));

            // An application's proposal was asked for by nobody: it names
            // the person its cards wait for, and has no instruction.
            if (item.proposal) {
                meta.appendChild(h.el('span', '', h.t('dg_proposed', item.asked_by, item.asked_at)));
                main.appendChild(meta);
            } else {
                meta.appendChild(h.el('span', '', h.t('dg_asked', item.asked_by, item.asked_at)));
                main.appendChild(meta);

                var asked = h.el('div', 'ws-task-delegate-ask');

                if (item.instruction) {
                    html(asked, item.instruction);
                } else {
                    asked.textContent = h.t('dg_no_instruction');
                    asked.classList.add('fg-secondary');
                }

                main.appendChild(asked);
            }

            if (item.answer) {
                main.appendChild(html(h.el('div', 'ws-msg-body ws-task-delegate-answer'), item.answer));
            }

            madeBoxes[item.id] = madeBox(item);
            main.appendChild(madeBoxes[item.id]);

            if (item.changes && item.changes.length) {
                cards = cards || h.changeCards({ task_id: task.id, sync: decided, told: told });

                var box = cards(item.changes, item.agent === 'ai', (item.agent === 'claude') ? '' : item.assistant.name);

                box.classList.add('ws-task-delegate-changes');
                main.appendChild(box);
            }

            if (item.permission && window.pgAssistantPermission) {
                main.appendChild(window.pgAssistantPermission.card(item.permission, null, decided));
            }

            if (!item.answer || item.open) {
                var line = h.el('div', 'ws-claude-state ws-claude-' + item.status);
                line.appendChild(h.icon(item.icon));
                line.appendChild(h.el('span', '', item.label));
                main.appendChild(line);
            }

            row.appendChild(main);

            return row;
        }

        // A new run: the assistant to hand the task to, or the one it is
        // with, and what it should do.
        function composer() {
            var form = h.el('div', 'ws-task-delegate-form');
            var withKey = (state.delegate && state.assistants.some(function (item) { return item.key === state.delegate.key; })) ? state.delegate.key : '';
            var picker = null;

            if (withKey === '') {
                var ready = state.assistants.filter(function (item) { return item.ready; });
                var options = state.assistants.map(function (item) {
                    var name = item.title ? (item.name + ' · ' + item.title) : item.name;

                    return [item.key, (item.ready || item.connect) ? name : (name + ' (' + h.t('dg_not_ready') + ')')];
                });

                // An assistant that is not set up stays in the list, so the
                // reader sees it exists, but cannot be chosen: the server
                // would only refuse it. An MCP server's alias that only
                // waits for the reader's own account can be chosen, and
                // offers to connect it. With none ready the picker opens on
                // nothing rather than on one that cannot work.
                if (!ready.length) {
                    options.unshift(['', h.t('dg_not_chosen')]);
                }

                picker = h.select(options, ready.length ? ready[0].key : '');

                Array.prototype.forEach.call(picker.options, function (option) {
                    option.disabled = (option.value !== '') && !state.assistants.some(function (item) {
                        return (item.key === option.value) && (item.ready || item.connect);
                    });
                });

                picker.setAttribute('aria-label', h.t('dg_title'));
                form.appendChild(picker);
            }

            var text = h.el('textarea', 'pg-input pg-input-sm');
            text.rows = 2;
            text.maxLength = state.max;
            text.placeholder = (withKey === '') ? h.t('dg_instruction') : h.t('dg_follow_hint');
            text.setAttribute('aria-label', (withKey === '') ? h.t('dg_hand') : h.t('dg_follow'));
            text.value = drafts[task.id] || '';
            text.addEventListener('input', function () { drafts[task.id] = text.value; });
            form.appendChild(text);

            var send = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', (withKey === '') ? h.t('dg_hand') : h.t('dg_send'), (withKey === '') ? 'bi-stars' : 'bi-send');
            var connect = lookButton(h, 'pg-button pg-button-quiet pg-button-sm d-none', h.t('mcp_connect_me'), 'bi-box-arrow-in-right');
            var hint = h.el('div', 'form-text mt-0 d-none');

            function chosen() {
                var key = withKey || (picker ? picker.value : '');

                return state.assistants.filter(function (item) { return item.key === key; })[0] || null;
            }

            // An alias whose sign-in waits for the reader's own account:
            // connect it first, then hand the task over.
            function refresh() {
                var item = chosen();
                var waits = !!(item && !item.ready && item.connect);

                send.classList.toggle('d-none', waits);
                connect.classList.toggle('d-none', !waits);
                hint.classList.toggle('d-none', !waits);
                hint.textContent = waits ? h.t('dg_connect_first', item.connect.alias) : '';
                send.disabled = !item;
            }

            send.addEventListener('click', function () {
                var agent = withKey || picker.value;

                if (agent === '') {
                    return;
                }

                act('ws_task_delegate', { agent: agent, text: text.value }, send, (withKey === '') ? h.t('dg_started') : h.t('dg_sent'), function () {
                    delete drafts[task.id];
                });
            });

            connect.addEventListener('click', function () {
                var item = chosen();

                if (!item || !item.connect) {
                    return;
                }

                connect.disabled = true;
                h.mcpConnect(item.connect.server_id, 0, function () {
                    connect.disabled = false;
                }, task.id);
            });

            if (picker) {
                picker.addEventListener('change', refresh);
            }

            text.addEventListener('keydown', function (event) {
                if ((event.key === 'Enter') && (event.ctrlKey || event.metaKey)) {
                    event.preventDefault();
                    send.click();
                }
            });

            var actions = h.el('div', 'ws-task-delegate-actions');
            actions.appendChild(send);
            actions.appendChild(connect);
            form.appendChild(hint);
            form.appendChild(actions);
            refresh();

            return form;
        }

        function draw() {
            h.clear(wrap);

            var head = bar;

            if (head) {
                h.clear(head);
            } else {
                head = h.el('div', 'ws-task-delegate-head');
                head.appendChild(h.icon('bi-stars', 'me-1'));
                head.appendChild(h.el('span', 'fw-semibold ws-grow', h.t('dg_title')));
                wrap.appendChild(head);
            }

            if (state.can_stop) {
                var stop = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('dg_stop'), 'bi-stop-circle');
                stop.addEventListener('click', function () {
                    h.ask(h.t('dg_stop_confirm'), h.t('dg_stop'), true).then(function (yes) {
                        if (yes) {
                            act('ws_task_delegation_stop', { undelegate: 0 }, stop, '');
                        }
                    });
                });
                head.appendChild(stop);
            }

            if (state.delegate) {
                var badge = h.el('div', 'ws-task-delegate-with');
                badge.appendChild(face(h, state.delegate, 'ws-task-delegate-face'));

                var who = h.el('div', 'ws-grow');
                who.appendChild(h.el('div', 'fw-semibold', h.t('dg_with', state.delegate.name)));
                who.appendChild(h.el('div', 'small fg-secondary', h.t('dg_with_meta', state.delegate.by, state.delegate.at)));
                badge.appendChild(who);

                if (state.can_take) {
                    var back = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', h.t('dg_take_back'), 'bi-arrow-return-left');
                    back.addEventListener('click', function () {
                        h.ask(h.t('dg_take_confirm'), h.t('dg_take_back'), true).then(function (yes) {
                            if (yes) {
                                act('ws_task_delegation_stop', { undelegate: 1 }, back, '');
                            }
                        });
                    });
                    badge.appendChild(back);
                }

                wrap.appendChild(badge);
                wrap.appendChild(h.el('div', 'form-text mt-0 mb-3', h.t('dg_responsible')));
            }

            if (state.waiting) {
                var waiting = h.el('div', 'ws-task-delegate-waiting');
                waiting.appendChild(h.icon('bi-hourglass-split', 'me-1'));
                waiting.appendChild(document.createTextNode(h.t('dg_waiting', state.waiting)));
                wrap.appendChild(waiting);
            }

            if (!state.runs.length) {
                wrap.appendChild(h.el('div', 'small fg-secondary mb-3', h.t('dg_none')));
            } else {
                var list = h.el('div', 'ws-task-note-list');

                // Oldest first, as a conversation reads.
                state.runs.slice().reverse().forEach(function (item) {
                    list.appendChild(run(item));
                });

                wrap.appendChild(list);
            }

            if (state.can_hand && !state.open) {
                wrap.appendChild(composer());
            }
        }

        function update(delegation) {
            if (!delegation) {
                return;
            }

            take(delegation);
            draw();
            schedule();
        }

        // The part stands under a heading that already names it: its own head
        // is left out, and Stop is drawn into the element answered here, for
        // the heading's row.
        function underHeading() {
            if (!bar) {
                bar = h.el('span', 'ws-task-delegate-bar');
                draw();
            }

            return bar;
        }

        draw();
        schedule();

        return { node: wrap, update: update, underHeading: underHeading };
    }

    // ── A task row ─────────────────────────────────────────────────────

    // An MCP server's alias carries its own icon (ws_assistant_mcp_icon()).
    function delegateIcon(task) {
        if (task.delegate === 'ai') {
            return 'bi-cpu';
        }

        // A registry agent (agent:<id>, model:<id>).
        if (/^(agent|model):[1-9][0-9]*$/.test(String(task.delegate || ''))) {
            return 'bi-robot';
        }

        if (String(task.delegate).indexOf('mcp:') === 0) {
            return /^bi-[a-z0-9-]+$/.test(task.delegate_icon || '') ? task.delegate_icon : 'bi-plug';
        }

        return 'bi-stars';
    }

    function rowTag(container, task, h) {
        if (task.delegate_name) {
            var tag = h.el('span', 'ws-task-delegate-tag ms-3');

            // A registry agent shows its face, as on its messages.
            if (task.delegate_avatar && isAgentKey(task.delegate)) {
                var holder = h.avatar({ avatar: task.delegate_avatar, avatar_kind: task.delegate_avatar_kind, name: task.delegate_name }, '1rem');
                holder.classList.add('me-1');
                tag.appendChild(holder);
            } else {
                tag.appendChild(h.icon(delegateIcon(task), 'me-1'));
            }

            tag.appendChild(document.createTextNode(task.delegate_name));
            tag.title = h.t('dg_with', task.delegate_name);
            container.appendChild(tag);
        }

        waitingTag(container, task, h);
    }

    // What the assistants proposed on a task and nobody has decided yet,
    // also on a task that was only asked about in a note.
    function waitingTag(container, task, h) {
        if (!task.waiting_changes) {
            return;
        }

        var tag = h.el('span', 'ws-task-delegate-tag ws-task-delegate-tag-waiting ms-3');
        tag.appendChild(h.icon('bi-hourglass-split', 'me-1'));
        tag.appendChild(document.createTextNode(h.t('dg_waiting_short', task.waiting_changes)));
        tag.title = h.t('dg_waiting', task.waiting_changes);
        container.appendChild(tag);
    }

    window.PGWsTaskDelegate = { drawer: drawer, rowTag: rowTag, delegateIcon: delegateIcon, kickFor: kickFor, isAgentKey: isAgentKey };
})();
