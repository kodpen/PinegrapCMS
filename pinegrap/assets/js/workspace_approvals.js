/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - approval requests on the channel screen: the card under a
 * request, the form that asks for one, the overview's list of requests
 * (and of agent questions) waiting for the reader, and the box of a scheduled action that asks for
 * one in a channel.
 *
 * assets/js/workspace.js draws the conversation and calls in here with its
 * own helpers (api, t, el, button, avatar, offcanvas, the people picker and
 * the formatted text field), so the card looks like the rest of the screen.
 * Everything the card offers is decided by the server
 * (includes/workspace/approvals.php): approve and reject only for the people
 * asked, take back for the person who asked, close for staff, a new link for
 * a customer who has not answered (approval_guests.php); the server checks
 * each again when it is sent. Every text comes from the #ws-config block.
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

    var STATES = {
        pending: ['bi-hourglass-split', 'apv_pending'],
        approved: ['bi-check-circle-fill', 'apv_has_approved'],
        rejected: ['bi-x-circle-fill', 'apv_has_rejected']
    };

    // Somebody asked who had not answered when the request closed: nobody
    // waits for them any more.
    var UNANSWERED = ['bi-dash-circle', 'apv_unanswered'];

    function personState(approval, decision) {
        if (STATES[decision] && (decision !== 'pending')) {
            return STATES[decision];
        }

        return approval.open ? STATES.pending : UNANSWERED;
    }

    // Where the e-mail to somebody outside the team stands, when it has not
    // gone: it waits for Send, could not be handed over, or never goes.
    var MAILS = {
        waiting: ['bi-envelope-exclamation', 'apv_mail_waiting'],
        failed: ['bi-envelope-x', 'apv_mail_failed'],
        not_sent: ['bi-envelope-slash', 'apv_mail_not_sent']
    };

    var OUTCOMES = {
        approved: ['bi-patch-check-fill', 'apv_approved'],
        rejected: ['bi-patch-exclamation-fill', 'apv_rejected'],
        expired: ['bi-hourglass-bottom', 'apv_expired'],
        withdrawn: ['bi-slash-circle', 'apv_withdrawn']
    };

    // After an answer: the card drawn again from the server's word, and the
    // conversation read for the decision it may have written.
    function refreshed(view, data) {
        if (data && data.message) {
            view.replaceMessage(data.message);
        }

        view.sync(true);
    }

    // Which parts a request card's foot holds: Approve and Reject for the
    // people asked, the result once decided, and "⋯" with Take back (the
    // asker) or Close (staff).
    function footKeys(approval) {
        var keys = [];

        if (approval.can_decide) {
            keys.push('approve', 'reject');
        }

        if (approval.result_id) {
            keys.push('result');
        }

        if (approval.can_withdraw || approval.can_close) {
            keys.push('more');
        }

        return keys;
    }

    // The e-mails of an application's request that wait for a person of the
    // staff: the words as they will go and the one button that sends them
    // all. Who may not send reads only that they wait.
    function mails(approval, view, h) {
        var t = h.t;
        var el = h.el;
        var box = el('div', 'ws-approval-mail');

        box.appendChild(el('div', '', t('apv_mails_wait')));

        if (approval.mails.subject) {
            var words = el('div', 'ws-approval-mail-words');

            words.tabIndex = 0;
            words.setAttribute('role', 'group');
            words.setAttribute('aria-label', t('apv_mails_preview'));
            words.appendChild(el('div', 'ws-approval-mail-subject', approval.mails.subject));
            words.appendChild(el('div', '', approval.mails.body));
            box.appendChild(el('div', 'ws-card-sub', t('apv_mails_preview')));
            box.appendChild(words);

            if (approval.mails.waiting > 1) {
                box.appendChild(el('div', 'ws-card-sub', t('apv_mails_each')));
            }
        }

        if (approval.mails.can_send) {
            // Approve stays the one filled button for a reader who is asked.
            var send = lookButton(h, 'pg-button pg-button-sm ' + (approval.can_decide ? 'pg-button-quiet' : 'pg-button-fill'), t('apv_mails_send'), 'bi-send');

            send.addEventListener('click', function () {
                send.disabled = true;
                h.api('ws_approval_guests_send', { approval_id: approval.id, seal: approval.mails.seal }).then(function (data) {
                    h.toast(data.problem || t('apv_mails_sent'), data.problem ? 'warning' : 'success');
                    refreshed(view, data);
                }).catch(function (error) {
                    send.disabled = false;
                    h.fail(error);
                });
            });
            box.appendChild(send);
        }

        return box;
    }

    // The card under a request message: the channel cards' shell, its head
    // a tile (the outcome's sign once decided), "Approval request", who
    // asked and the rule, then the count, then the closing time.
    function card(message, view, h) {
        var approval = message.approval;
        var t = h.t;
        var el = h.el;
        var box = el('div', 'ws-approval ws-card ws-approval-' + (approval.open ? 'open' : approval.outcome));
        var head = el('div', 'ws-card-head');
        var tile = el('span', 'ws-card-tile');
        var heading = el('div', 'ws-card-heading');
        var asked = el('div', 'ws-card-sub');
        var counted = el('div', 'ws-card-sub');

        tile.appendChild(h.icon(approval.open ? 'bi-patch-question' : (OUTCOMES[approval.outcome] || OUTCOMES.withdrawn)[0], ''));
        head.appendChild(tile);
        heading.appendChild(el('div', 'ws-card-title', t('apv_card')));

        if (approval.asker) {
            asked.appendChild(el('span', 'ws-approval-asker', t('apv_asked_by', approval.asker.name)));
        }

        asked.appendChild(el('span', 'ws-approval-tag', approval.rule_label));
        heading.appendChild(asked);

        var when = approval.open
            ? (approval.closes ? t('apv_closes_on', approval.closes) : '')
            : t((OUTCOMES[approval.outcome] || OUTCOMES.withdrawn)[1]) + ' · ' + t('apv_closed_on', approval.closed_on);

        counted.appendChild(el('span', '', t('apv_count', approval.counts.approved, (approval.people || []).length)));

        heading.appendChild(counted);

        // The closing time, or the outcome and when it closed: a line of its
        // own, so a wrap never starts a line with the parting dot.
        if (when) {
            var closing = el('div', 'ws-card-sub');

            closing.appendChild(el('span', 'ws-approval-when', when));
            heading.appendChild(closing);
        }
        head.appendChild(heading);
        box.appendChild(head);

        // The record it is about: its chip opens where else it came up; a
        // task opens in its drawer.
        if (approval.record) {
            var record = h.button('ws-approval-record', '', approval.record.icon || 'bi-link-45deg');

            if ((approval.record.type === 'task') && h.openTask) {
                record.addEventListener('click', function () { h.openTask(approval.record.id); });
            } else {
                record.setAttribute('data-ws-record', approval.record.type + ':' + approval.record.id);
            }

            record.setAttribute('data-ws-label', approval.record.label);
            record.appendChild(el('span', 'ws-approval-record-label', approval.record.label));

            if (approval.record.meta) {
                record.appendChild(el('span', 'ws-approval-record-meta', approval.record.meta));
            }

            box.appendChild(record);
        }

        // The change of the reader's own flow, whole: the message above names
        // the fields the channel is not given the values of.
        if (approval.change) {
            var change = el('div', 'ws-approval-change');

            change.appendChild(el('div', 'ws-card-sub', t('apv_change')));
            change.appendChild(el('div', '', approval.change));
            box.appendChild(change);
        }

        var list = el('ul', 'ws-approval-people');

        (approval.people || []).forEach(function (person) {
            var state = MAILS[person.mail] || personState(approval, person.decision);
            var row = el('li', 'ws-approval-person ws-approval-' + person.decision);
            // An agent with no picture of its own shows the robot, as its
            // tag does (approval_agents.php).
            var face = (person.agent && !person.avatar) ? h.icon(person.icon || 'bi-robot') : h.avatar(person);

            face.classList.add('ws-approval-face');
            row.appendChild(face);
            row.appendChild(el('span', 'ws-approval-name', person.name));

            // Somebody outside the team: asked by e-mail; staff see the
            // address and the link it went through on hover.
            if (person.agent) {
                row.appendChild(el('span', 'badge rounded-pill badge-subtle theme-info ws-approval-agent', t('apv_agent_badge')));

                if (person.handle) {
                    row.title = person.handle;
                }
            }

            if (person.guest) {
                row.appendChild(el('span', 'badge rounded-pill badge-subtle theme-secondary ws-approval-guest', t('apv_guest_badge')));

                var detail = [person.email, person.audit].filter(function (part) { return part; }).join(' · ');

                if (detail) {
                    row.title = detail;
                }
            }

            var badge = el('span', 'ws-approval-state');
            badge.appendChild(h.icon(state[0], 'me-1'));
            badge.appendChild(document.createTextNode(t(state[1]) + (person.time ? ' · ' + person.time : '')));
            row.appendChild(badge);

            // An address nothing went to yet is read before it is written to.
            if (MAILS[person.mail] && person.email) {
                row.appendChild(el('span', 'ws-approval-address', person.email));
            }

            if (person.can_resend) {
                var again = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-envelope', t('apv_guest_resend'));

                again.addEventListener('click', function () {
                    again.disabled = true;
                    h.api('ws_approval_guest_resend', { approval_id: approval.id, guest_id: person.guest_id }).then(function (data) {
                        h.toast(t('apv_guest_resent'));
                        refreshed(view, data);
                    }).catch(function (error) {
                        again.disabled = false;
                        h.fail(error);
                    });
                });
                row.appendChild(again);
            }

            if (person.note) {
                row.appendChild(el('span', 'ws-approval-note', person.note));
            }

            list.appendChild(row);
        });

        box.appendChild(list);

        if (approval.mails) {
            box.appendChild(mails(approval, view, h));
        }

        var keys = footKeys(approval);

        if (!keys.length) {
            return box;
        }

        // Approve is the one filled button of the channel's cards: the card
        // waits for it. The two share the line evenly.
        var foot = el('div', 'ws-card-foot' + (approval.can_decide ? ' ws-card-foot-even' : ''));
        var menu = [];

        if (approval.can_decide) {
            var approve = lookButton(h, 'pg-button pg-button-fill pg-button-sm', t('apv_approve'), 'bi-check2');
            var reject = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', t('apv_reject'), 'bi-x-lg');

            var decide = function () {
                approve.disabled = true;
                h.api('ws_approval_decide', { approval_id: approval.id, decision: 'approve', note: '' }).then(function (data) {
                    refreshed(view, data);
                }).catch(function (error) {
                    approve.disabled = false;
                    h.fail(error);
                });
            };

            approve.addEventListener('click', function () {
                // A flow's approval box may ask for an answer with the
                // approval: required, a number when it asks for one (the
                // server checks it again).
                if (approval.answer !== 'text' && approval.answer !== 'number') {
                    decide();
                    return;
                }

                var answer = el('input', 'pg-input pg-input-sm');

                answer.type = 'text';
                answer.maxLength = 255;
                answer.required = true;
                answer.placeholder = t(approval.answer === 'number' ? 'apv_answer_number' : 'apv_answer');
                answer.setAttribute('aria-label', approval.answer_label || answer.placeholder);

                if (approval.answer === 'number') {
                    answer.inputMode = 'decimal';
                }

                // Sent from the question itself, which stays open with what
                // was typed when the server refuses the answer (left empty,
                // or no number).
                h.ask(approval.answer_label || t('apv_answer_confirm'), t('apv_approve'), false, answer, {
                    run: function () {
                        return h.api('ws_approval_decide', { approval_id: approval.id, decision: 'approve', note: answer.value }).then(function (data) {
                            refreshed(view, data);
                        });
                    }
                });
            });

            reject.addEventListener('click', function () {
                var note = el('input', 'pg-input pg-input-sm');

                note.type = 'text';
                note.maxLength = 255;
                note.placeholder = t('apv_reject_note');
                note.setAttribute('aria-label', note.placeholder);

                h.ask(t('apv_reject_confirm'), t('apv_reject'), true, note).then(function (yes) {
                    if (!yes) {
                        return;
                    }

                    h.api('ws_approval_decide', { approval_id: approval.id, decision: 'reject', note: note.value }).then(function (data) {
                        refreshed(view, data);
                    }).catch(h.fail);
                });
            });

            foot.appendChild(approve);
            foot.appendChild(reject);
        }

        if (approval.result_id) {
            var result = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', t('apv_result'), 'bi-patch-check');
            result.addEventListener('click', function () { view.jumpTo(approval.result_id, true); });
            foot.appendChild(result);
        }

        if (approval.can_withdraw || approval.can_close) {
            var label = approval.can_withdraw ? t('apv_withdraw') : t('apv_close');

            menu.push({ icon: 'bi-slash-circle', label: label, danger: true, action: function () {
                h.ask(approval.can_withdraw ? t('apv_withdraw_confirm') : t('apv_close_confirm'), label, true).then(function (yes) {
                    if (!yes) {
                        return;
                    }

                    h.api('ws_approval_close', { approval_id: approval.id }).then(function (data) {
                        refreshed(view, data);
                    }).catch(h.fail);
                });
            } });

            var more = h.menuButton(h.button('pg-icon-button pg-icon-button-sm ws-card-push', '', 'bi-three-dots', t('tr_more_actions')));

            more.addEventListener('click', function (event) {
                var place = more.getBoundingClientRect();

                event.stopPropagation();
                h.menu(Math.max(8, place.right - 220), place.bottom + 4, menu);
            });
            foot.appendChild(more);
        }

        box.appendChild(foot);

        return box;
    }

    // The form behind "Ask for approval" in the writing box's + menu: the
    // people are the channel's (a discussion's own people in a discussion).
    // /approval opens it with fill (title, text, approvers) and done, called
    // once the request is posted.
    function form(view, h, fill, done) {
        var t = h.t;
        var el = h.el;
        var channel = view.channel;
        var node = h.offcanvas('ws-approval-form', t('apv_form_title'));
        var body = h.clear(node.querySelector('.drawer-body'));
        var footer = h.clear(node.querySelector('.drawer-footer'));

        footer.classList.remove('d-none');

        var title = el('input', 'pg-input pg-input-sm');
        title.type = 'text';
        title.maxLength = 255;
        title.id = h.nextId('ws-apv-title-');
        title.value = (fill && fill.title) || '';
        body.appendChild(h.formRow(t('apv_title'), title, t('apv_title_help')));

        // The details take @ and # like the writing box does.
        var wrap = el('div', 'ws-note-compose');
        var rich = h.richField(wrap, { placeholder: t('apv_text') });
        var area = null;

        if (rich) {
            rich.set((fill && fill.text) || '', {});
            wrap.appendChild(rich.input);
            wrap.appendChild(rich.tools(false));
        } else {
            area = el('textarea', 'pg-input pg-input-sm');
            area.rows = 3;
            area.value = (fill && fill.text) || '';
            wrap.appendChild(area);
        }

        var textRow = el('div', 'mb-5');
        textRow.appendChild(el('div', 'pg-field-label', t('apv_text')));
        textRow.appendChild(wrap);
        textRow.appendChild(el('div', 'form-text', t('apv_text_help')));
        body.appendChild(textRow);

        var members = (channel.members || []).map(function (member) { return member.id; });
        var people = h.peoplePicker((fill && fill.approvers) || [], members);
        var peopleRow = el('div', 'mb-5');

        peopleRow.appendChild(el('div', 'pg-field-label', t('apv_people')));
        peopleRow.appendChild(people);
        peopleRow.appendChild(el('div', 'form-text', t('apv_people_help')));
        body.appendChild(peopleRow);

        // The channel's agents, under the people: each one asked is woken at
        // once (approval_agents.php). Drawn as the people are.
        var agents = agentPicker(h, channel.approval_agents || []);

        if (agents) {
            var agentsRow = el('div', 'mb-5');

            agentsRow.appendChild(el('div', 'pg-field-label', t('apv_agents')));
            agentsRow.appendChild(agents);
            agentsRow.appendChild(el('div', 'form-text', t('apv_agents_help')));
            body.appendChild(agentsRow);
        }

        // Customers outside the team, for staff: a name and an e-mail each.
        var guests = guestRows(h, (h.cfg.approvals && h.cfg.approvals.guests) || 0);

        if (guests) {
            body.appendChild(guests.node);
        }

        var ruleRow = el('div', 'mb-5');
        var group = h.nextId('ws-apv-rule-');
        var rule = 'any';

        ruleRow.appendChild(el('div', 'pg-field-label', t('apv_rule')));

        [['any', t('apv_rule_any')], ['all', t('apv_rule_all')]].forEach(function (item) {
            var line = el('div', 'form-field');
            var radio = el('input', 'radio');
            var caption = el('label', '', item[1]);

            radio.type = 'radio';
            radio.name = group;
            radio.id = h.nextId('ws-apv-rule-opt-');
            radio.checked = (item[0] === rule);
            radio.addEventListener('change', function () { rule = item[0]; });
            caption.htmlFor = radio.id;
            line.appendChild(radio);
            line.appendChild(caption);
            ruleRow.appendChild(line);
        });

        body.appendChild(ruleRow);

        var grid = el('div', 'row g-3');
        var dateCell = el('div', 'col-7');
        var timeCell = el('div', 'col-5');
        var date = el('input', 'pg-input pg-input-sm');
        var time = el('input', 'pg-input pg-input-sm');

        h.dateField(date, 'date');
        date.id = h.nextId('ws-apv-date-');
        date.min = h.cfg.today;
        h.dateField(time, 'time');
        time.id = h.nextId('ws-apv-time-');
        time.value = '18:00';
        dateCell.appendChild(h.formRow(t('apv_closes'), date, t('apv_closes_help')));
        timeCell.appendChild(h.formRow(t('apv_closes_time'), time));
        grid.appendChild(dateCell);
        grid.appendChild(timeCell);
        body.appendChild(grid);

        var outcome = el('div', 'ws-poll-note');
        outcome.appendChild(h.icon('bi-patch-check', 'me-1'));
        outcome.appendChild(document.createTextNode(t('apv_result_help')));
        body.appendChild(outcome);

        var cancel = h.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
        cancel.setAttribute('data-bs-dismiss', 'drawer');
        footer.appendChild(cancel);

        var send = lookButton(h, 'pg-button pg-button-fill pg-button-sm', t('apv_send'), 'bi-send');
        send.addEventListener('click', function () {
            send.disabled = true;

            h.api('ws_approval_create', {
                channel_id: channel.id,
                title: title.value,
                text: rich ? rich.value() : area.value,
                approvers: people.value(),
                agents: agents ? agents.value() : [],
                guests: guests ? guests.value() : [],
                rule: rule,
                closes_date: date.value,
                closes_time: time.value || '18:00'
            }).then(function (data) {
                send.disabled = false;
                h.hideOffcanvas(node);
                view.sync(true);

                if (data && data.unsent) {
                    h.toast(t('tap_unsent', data.unsent), 'warning');
                }

                if (done) {
                    done();
                }
            }).catch(function (error) {
                send.disabled = false;
                h.fail(error);
            });
        });
        footer.appendChild(send);

        h.showOffcanvas(node);

        if (!h.touchScreen()) {
            setTimeout(function () { title.focus(); }, 250);
        }
    }

    // The agents of the channel as toggles, the people picker's look; null
    // when the channel has none. value() gives their request values.
    function agentPicker(h, list) {
        if (!list.length) {
            return null;
        }

        var box = h.el('div', 'ws-people-select');
        var chosen = {};

        box.setAttribute('role', 'group');
        box.setAttribute('aria-label', h.t('apv_agents'));

        list.forEach(function (agent) {
            var toggle = h.el('button', 'ws-person-toggle');

            toggle.type = 'button';
            toggle.setAttribute('aria-pressed', 'false');
            toggle.title = agent.name;
            toggle.appendChild(agent.avatar ? h.avatar({ name: agent.name, avatar: agent.avatar }) : h.icon('bi-robot'));
            toggle.appendChild(document.createTextNode(agent.handle));
            toggle.addEventListener('click', function () {
                chosen[agent.value] = !chosen[agent.value];
                toggle.classList.toggle('active', chosen[agent.value]);
                toggle.setAttribute('aria-pressed', chosen[agent.value] ? 'true' : 'false');
            });
            box.appendChild(toggle);
        });

        box.value = function () {
            return Object.keys(chosen).filter(function (value) { return chosen[value]; });
        };

        return box;
    }

    // The rows of the form that name customers outside the team, up to `max`;
    // null when the reader may not ask them. value() is what the server reads.
    function guestRows(h, max) {
        if (!max) {
            return null;
        }

        var t = h.t;
        var el = h.el;
        var box = el('div', 'mb-5 ws-approval-guests');
        var list = el('div', 'ws-approval-guest-rows');
        var rows = [];
        var add = lookButton(h, 'pg-button pg-button-ghost pg-button-sm', t('apv_guest_add'), 'bi-plus-lg');

        function row() {
            var line = el('div', 'row g-1 mb-1 align-items-center');
            var nameCell = el('div', 'col-5');
            var mailCell = el('div', 'col-6');
            var dropCell = el('div', 'col-1 text-end');
            var name = el('input', 'pg-input pg-input-sm');
            var mail = el('input', 'pg-input pg-input-sm');
            var drop = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('apv_guest_remove'));
            var item = { name: name, mail: mail };

            name.type = 'text';
            name.maxLength = 60;
            name.placeholder = t('apv_guest_name');
            name.setAttribute('aria-label', name.placeholder);
            mail.type = 'email';
            mail.maxLength = 255;
            mail.placeholder = t('apv_guest_email');
            mail.setAttribute('aria-label', mail.placeholder);
            mail.autocomplete = 'off';

            drop.addEventListener('click', function () {
                rows.splice(rows.indexOf(item), 1);
                line.remove();

                if (!rows.length) {
                    row();
                }

                add.classList.toggle('d-none', rows.length >= max);
            });

            nameCell.appendChild(name);
            mailCell.appendChild(mail);
            dropCell.appendChild(drop);
            line.appendChild(nameCell);
            line.appendChild(mailCell);
            line.appendChild(dropCell);
            list.appendChild(line);
            rows.push(item);
            add.classList.toggle('d-none', rows.length >= max);
        }

        add.addEventListener('click', function () {
            row();
            rows[rows.length - 1].name.focus();
        });

        box.appendChild(el('div', 'pg-field-label', t('apv_guests')));
        box.appendChild(list);
        box.appendChild(add);
        box.appendChild(el('div', 'form-text', t('apv_guests_help')));
        row();

        return {
            node: box,
            value: function () {
                return rows.map(function (item) {
                    return { name: item.name.value, email: item.mail.value };
                });
            }
        };
    }

    // The requests waiting for the reader's answer, as rows of the
    // Today page's Waiting for you card; answers how many it put there.
    function homeRows(data, view, h, into) {
        var items = (data && data.approvals) || [];
        var t = h.t;
        var el = h.el;

        items.forEach(function (item) {
            var row = h.button('ws-today-row ws-today-unread');
            var text = el('span', 'ws-today-row-text');
            var meta = el('small', 'ws-today-row-meta');

            var sign = el('span', 'ws-today-sign');
            sign.appendChild(h.icon('bi-patch-question'));
            row.appendChild(sign);
            meta.appendChild(el('b', '', item.asker));
            meta.appendChild(document.createTextNode(' ' + t('apv_home_asks') + ' · '));
            meta.appendChild(h.icon(item.channel['private'] ? 'bi-lock' : 'bi-hash'));
            meta.appendChild(document.createTextNode(item.channel.name + ' · ' + item.time + (item.closes ? ' · ' + t('apv_home_until', item.closes) : '')));
            text.appendChild(meta);
            text.appendChild(el('span', 'ws-today-row-quote', item.title));
            row.appendChild(text);
            row.title = t('apv_home');
            row.addEventListener('click', function () { view.open(item.channel.id, item.message_id); });
            into.appendChild(row);
        });

        // The agent questions asked of the reader and not answered yet
        // (includes/workspace/agent_question.php): the asking agent's face,
        // the question, and the box opens the message to answer it there.
        var questions = (data && data.questions) || [];

        questions.forEach(function (item) {
            var row = h.button('ws-today-row ws-today-unread');
            var text = el('span', 'ws-today-row-text');
            var meta = el('small', 'ws-today-row-meta');
            var face = el('span', 'ws-today-sign ws-today-face');

            face.appendChild(h.avatar(item.asker));
            row.appendChild(face);
            meta.appendChild(el('b', '', item.asker ? item.asker.name : ''));
            meta.appendChild(document.createTextNode(' ' + t('home_question') + ' · '));
            // The channel's name never breaks at its hyphen.
            var place = el('span', 'ws-today-row-place');
            place.appendChild(h.icon(item.channel['private'] ? 'bi-lock' : 'bi-hash'));
            place.appendChild(document.createTextNode(item.channel.name + ' · ' + item.time));
            meta.appendChild(place);
            text.appendChild(meta);
            text.appendChild(el('span', 'ws-today-row-quote', item.question));
            row.appendChild(text);
            row.title = t('home_question_title');
            row.addEventListener('click', function () { view.open(item.channel.id, item.message_id); });
            into.appendChild(row);
        });

        return items.length + questions.length;
    }

    window.PGWsApprovals = {
        card: card,
        footKeys: footKeys,
        personState: personState,
        form: form,
        homeRows: homeRows
    };
})();
