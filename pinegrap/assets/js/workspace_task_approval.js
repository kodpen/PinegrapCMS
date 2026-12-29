/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the customer asked to approve a task, in the task's drawer.
 *
 * assets/js/workspace.js asks this file for its part and lends it its own
 * helpers (api, t, el, button, toast, ...):
 *   PGWsTaskApproval.drawer(task, helpers, onChange)  the Customer approval part
 *
 * The part lists the approval requests about the task - who was asked and
 * how each answered - and, for staff who may post in the task's channel,
 * asks a customer: a name, an e-mail address, what is to be approved and an
 * optional message and deadline. The server writes the request into the
 * task's channel and sends the link (includes/workspace/approval_guests.php);
 * what it sends back is drawn again.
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

    // Where the e-mail to somebody outside the team stands, when it has not
    // gone: it waits for Send, could not be handed over, or never goes.
    var MAILS = {
        waiting: ['bi-envelope-exclamation', 'apv_mail_waiting'],
        failed: ['bi-envelope-x', 'apv_mail_failed'],
        not_sent: ['bi-envelope-slash', 'apv_mail_not_sent']
    };

    var OUTCOMES = {
        approved: 'bi-patch-check-fill fg-success',
        rejected: 'bi-patch-exclamation-fill fg-danger',
        expired: 'bi-hourglass-bottom fg-secondary',
        withdrawn: 'bi-slash-circle fg-secondary'
    };

    // The words of a form not sent yet, by task: the page draws its parts
    // again after every save, a sent link and a second opening, and the form
    // comes back as it was left. Sent or cancelled, they go.
    var drafts = {};

    // The part drawn last: an answer that comes after a redraw is drawn there.
    var shown = null;

    // The first day a deadline can be, as the date field reads it, in the
    // reader's own time: it falls at 18:00 of its day and has to be more than
    // a minute away (ws_approval_deadline_problem()), so today, then tomorrow.
    function firstDay(now) {
        if ((now.getHours() * 60 + now.getMinutes()) >= (18 * 60 - 2)) {
            now = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
        }

        var pad = function (value) { return (value < 10 ? '0' : '') + value; };

        return now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());
    }

    function drawer(task, h, onChange) {
        var t = h.t;
        var el = h.el;
        var wrap = el('div', 'ws-task-approvals');

        function changed(approvals, focus) {
            if (approvals) {
                task.approvals = approvals;
            }

            draw(focus);

            if (approvals && onChange) {
                onChange();
            }
        }

        // The part of this task on the page now, this one or the one a
        // redraw put in its place.
        function current() {
            return (shown && (shown.id === task.id)) ? shown.changed : changed;
        }

        function person(item, who) {
            var state = MAILS[who.mail] || STATES[who.decision] || STATES.pending;
            var row = el('div', 'ws-task-approvals-person ws-approval-' + who.decision);
            var face = h.avatar(who);

            face.classList.add('ws-approval-face');
            row.appendChild(face);
            row.appendChild(el('span', 'ws-approval-name', who.name));

            if (who.guest) {
                row.appendChild(el('span', 'badge rounded-pill badge-subtle theme-secondary ws-approval-guest', t('apv_guest_badge')));

                var detail = [who.email, who.audit].filter(function (part) { return part; }).join(' · ');

                if (detail) {
                    row.title = detail;
                }
            }

            var badge = el('span', 'ws-approval-state');
            badge.appendChild(h.icon(state[0], 'me-1'));
            badge.appendChild(document.createTextNode(t(state[1]) + (who.time ? ' · ' + who.time : '')));
            row.appendChild(badge);

            if (who.can_resend) {
                var again = h.button('pg-icon-button pg-icon-button-sm', '', 'bi-envelope', t('apv_guest_resend'));

                again.addEventListener('click', function () {
                    again.disabled = true;
                    h.api('ws_approval_guest_resend', { approval_id: item.id, guest_id: who.guest_id, task_id: task.id }).then(function (data) {
                        h.toast(t('apv_guest_resent'));
                        current()(data.approvals);
                    }).catch(function (error) {
                        again.disabled = false;
                        h.fail(error);
                    });
                });
                row.appendChild(again);
            }

            if (who.note) {
                row.appendChild(el('span', 'ws-approval-note', who.note));
            }

            return row;
        }

        function request(item) {
            var box = el('div', 'ws-task-approvals-item');
            var head = el('div', 'ws-task-approvals-item-head');

            head.appendChild(h.icon(item.open ? 'bi-patch-question fg-warning' : (OUTCOMES[item.outcome] || OUTCOMES.withdrawn)));
            head.appendChild(el('span', 'fw-semibold ws-grow text-truncate', item.title));
            head.appendChild(el('span', 'ws-task-links-tag', item.state + ((item.open && item.closes) ? ' · ' + t('apv_closes_on', item.closes) : '')));
            box.appendChild(head);

            (item.people || []).forEach(function (who) {
                box.appendChild(person(item, who));
            });

            if (item.url) {
                var open = el('a', 'small', t('tap_open'));
                open.href = item.url;
                box.appendChild(open);
            }

            return box;
        }

        function form(ask) {
            var box = el('div', 'ws-task-approvals-form');
            var field = function (label, input, help) {
                var row = el('div', 'mb-3');
                var caption = el('label', 'pg-field-label', label);

                input.id = h.nextId('ws-tap-');
                caption.htmlFor = input.id;
                row.appendChild(caption);
                row.appendChild(input);

                if (help) {
                    row.appendChild(el('div', 'form-text', help));
                }

                return row;
            };
            var input = function (type, max, value) {
                var node = el('input', 'pg-input pg-input-sm');

                node.type = type;
                node.maxLength = max;
                node.value = value || '';

                return node;
            };

            var draft = drafts[task.id] || (drafts[task.id] = { title: task.title });
            var subject = input('text', 255, draft.title);
            var name = input('text', 60, draft.name);
            var mail = input('email', 255, draft.mail);
            var text = el('textarea', 'pg-input pg-input-sm');
            var date = h.dateField(input('text', 10, draft.date), 'date');
            var grid = el('div', 'row g-3');
            var nameCell = el('div', 'sm:col-5');
            var mailCell = el('div', 'sm:col-7');

            mail.autocomplete = 'off';
            text.rows = 3;
            text.maxLength = 3000;
            text.value = draft.text || '';
            date.min = firstDay(new Date());

            nameCell.appendChild(field(t('apv_guest_name'), name));
            mailCell.appendChild(field(t('apv_guest_email'), mail));
            grid.appendChild(nameCell);
            grid.appendChild(mailCell);

            box.appendChild(field(t('tap_subject'), subject));
            box.appendChild(grid);
            box.appendChild(field(t('tap_text'), text, t('tap_text_help')));
            box.appendChild(field(t('tap_deadline'), date, t('tap_deadline_help')));
            box.appendChild(el('div', 'form-text mb-3', t('tap_help')));

            var buttons = el('div', 'd-flex gap-1 justify-content-end');
            var cancel = h.button('pg-button pg-button-ghost pg-button-sm', t('cancel'));
            var send = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', t('tap_send'), 'bi-send');

            function keep() {
                draft.title = subject.value;
                draft.name = name.value;
                draft.mail = mail.value;
                draft.text = text.value;
                draft.date = date.value;
            }

            box.addEventListener('input', keep);
            box.addEventListener('change', keep);

            cancel.addEventListener('click', function () {
                delete drafts[task.id];
                box.remove();
                ask.classList.remove('d-none');
                ask.focus();
            });

            // Still on its way since before the page was drawn again.
            send.disabled = !!draft.sending;

            send.addEventListener('click', function () {
                keep();
                send.disabled = true;
                draft.sending = true;
                h.api('ws_task_approval_create', {
                    task_id: task.id,
                    title: subject.value,
                    text: text.value,
                    guest_name: name.value,
                    guest_email: mail.value,
                    closes_date: date.value,
                    closes_time: '18:00'
                }).then(function (data) {
                    if (data.unsent) {
                        h.toast(t('tap_unsent', data.unsent), 'warning');
                    } else {
                        h.toast(t('tap_sent'));
                    }

                    delete drafts[task.id];
                    current()(data.approvals, true);
                }).catch(function (error) {
                    draft.sending = false;
                    send.disabled = false;

                    if (!box.isConnected) {
                        current()();
                    }

                    h.fail(error);
                });
            });

            buttons.appendChild(cancel);
            buttons.appendChild(send);
            box.appendChild(buttons);

            return { node: box, focus: function () { name.focus(); } };
        }

        function draw(focus) {
            var data = task.approvals;

            h.clear(wrap);

            var head = el('div', 'ws-task-links-head');
            head.appendChild(h.icon('bi-patch-check', 'me-1'));
            head.appendChild(el('span', 'fw-semibold', t('tap_title')));
            wrap.appendChild(head);

            if (!data.items.length) {
                wrap.appendChild(el('div', 'small fg-secondary mt-1', t('tap_none')));
            }

            data.items.forEach(function (item) {
                wrap.appendChild(request(item));
            });

            if (data.can_ask) {
                var ask = lookButton(h, 'pg-button pg-button-quiet pg-button-sm mt-3', t('tap_ask'), 'bi-envelope-paper');

                var open = function () {
                    var opened = form(ask);

                    ask.classList.add('d-none');
                    wrap.appendChild(opened.node);

                    return opened;
                };

                ask.addEventListener('click', function () { open().focus(); });
                wrap.appendChild(ask);

                if (drafts[task.id]) {
                    open();
                } else if (focus) {
                    ask.focus();
                }
            }
        }

        shown = { id: task.id, changed: changed };
        draw();

        return wrap;
    }

    window.PGWsTaskApproval = {
        drawer: drawer,
        firstDay: firstDay
    };
})();
