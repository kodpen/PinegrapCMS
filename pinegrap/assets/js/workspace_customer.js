/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the customer card on a channel's Summary tab: who the channel's
 * customer is, the records tied to them, their latest orders, the balance of
 * their current accounts, their open sales and cart quotes, the forms they
 * sent and the visits that name them, "Remind me" for a follow-up on a day, and "New cart quote" for
 * the new cart quote screen on the customer's contact.
 *
 * assets/js/workspace.js asks this file for the card and lends it its own
 * helpers (api, t, el, ...), so nothing here talks to the server or shows a
 * text any other way:
 *   PGWsCustomer.card(channel, helpers)   the card, filled once it is read,
 *                                         with its History read on demand
 *
 * The server reads the card for the person looking (ws_customer_card(),
 * includes/workspace/customer.php): a section they hold no right to is not
 * sent, and a record they may not open comes without an address.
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

    // A record's name: a link when it comes with an address.
    function named(h, className, label, url) {
        var node = h.el(url ? 'a' : 'span', className, label);

        if (url) {
            node.href = url;
        }

        return node;
    }

    // The icon the tags give a kind of record.
    function kindIcon(h, type, fallback) {
        var types = h.boot().ref_types || {};

        return (types[type] || {}).icon || fallback;
    }

    function sectionTitle(h, text, iconName, count) {
        var head = h.el('div', 'small fw-semibold mt-5 mb-1 d-flex align-items-center gap-1');

        head.appendChild(h.icon(iconName, 'fg-secondary'));
        head.appendChild(h.el('span', '', text));

        if (count) {
            head.appendChild(h.el('span', 'badge rounded-pill badge-subtle theme-secondary border', count));
        }

        return head;
    }

    // One line of a section: the record, what is said about it, an amount.
    function line(h, label, url, notes, amount) {
        var row = h.el('div', 'd-flex align-items-baseline gap-3 small py-1 border-bottom');

        row.appendChild(named(h, 'text-truncate', label, url));
        row.appendChild(h.el('span', 'fg-secondary text-truncate flex-grow-1', notes.filter(Boolean).join(' · ')));

        if (amount) {
            row.appendChild(h.el('span', 'fw-semibold text-nowrap', amount));
        }

        return row;
    }

    function draw(h, body, data, channelId) {
        var sections = data.sections || {};
        var shown = false;

        h.clear(body);

        var who = h.el('div', 'd-flex align-items-center gap-3');
        var name = h.el('div', 'ws-grow');

        who.appendChild(h.icon(kindIcon(h, data.customer.type, 'bi-person-vcard'), 'fs-xl fg-secondary'));
        name.appendChild(named(h, 'fw-semibold', data.customer.label, data.customer.url));
        name.appendChild(h.el('div', 'small fg-secondary', [data.customer.kind, data.customer.detail].filter(Boolean).join(' · ')));
        who.appendChild(name);
        body.appendChild(who);

        if (data.links.length) {
            var ties = h.el('div', 'd-flex flex-wrap gap-5 small mt-3');

            data.links.forEach(function (link) {
                var tie = h.el('span', 'fg-secondary');

                tie.title = link.kind;
                tie.appendChild(h.icon(kindIcon(h, link.type, 'bi-link-45deg'), 'me-1'));
                tie.appendChild(named(h, '', link.label, link.url));
                ties.appendChild(tie);
            });

            body.appendChild(ties);
        }

        if (sections.orders) {
            body.appendChild(sectionTitle(h, h.t('cust_orders'), 'bi-bag-check', sections.orders.count));
            sections.orders.latest.forEach(function (order) {
                body.appendChild(line(h, '#' + order.number, order.url, [order.status_label, order.date_text], order.total_text));
            });
            shown = true;
        }

        if (sections.erp_accounts) {
            body.appendChild(sectionTitle(h, h.t('cust_balance'), 'bi-building', 0));
            sections.erp_accounts.forEach(function (account) {
                body.appendChild(line(h, account.title, account.url, [account.status_label], account.balance_text));

                // A deposit held in the balance, and what is owed without it;
                // the line of a customer that is the account says it already.
                if (account.deposit_text && String(data.customer.detail || '').indexOf(account.deposit_text) < 0) {
                    body.appendChild(h.el('div', 'small fg-secondary py-1', account.deposit_text));
                }
            });
            shown = true;
        }

        if (sections.sales_quotes) {
            body.appendChild(sectionTitle(h, h.t('cust_quotes'), 'bi-file-earmark-text', sections.sales_quotes.count));
            sections.sales_quotes.latest.forEach(function (quote) {
                body.appendChild(line(h, quote.number, quote.url, [quote.account_title, quote.valid_until_text], quote.total_text));
            });
            shown = true;
        }

        if (sections.cart_quotes) {
            body.appendChild(sectionTitle(h, h.t('cust_cart_quotes'), 'bi-cart3', sections.cart_quotes.count));
            sections.cart_quotes.latest.forEach(function (quote) {
                body.appendChild(line(h, quote.number, quote.url, [quote.lines_text, quote.valid_until_text], ''));
            });
            shown = true;
        }

        if (sections.forms) {
            body.appendChild(sectionTitle(h, h.t('cust_forms'), 'bi-ui-checks', 0));
            sections.forms.forEach(function (form) {
                body.appendChild(line(h, [form.name, form.reference_code].filter(Boolean).join(' '), form.url, [form.status_label, form.date_text], ''));
            });
            shown = true;
        }

        if (sections.visits) {
            body.appendChild(sectionTitle(h, h.t('cust_visits'), 'bi-geo-alt', 0));
            sections.visits.forEach(function (visit) {
                body.appendChild(line(h, visit.title, visit.url, [visit.date_text], ''));
            });
            shown = true;
        }

        // The table rows that link the customer, a sales pipeline's deals
        // among them: the row, its stage and table, the day it last changed.
        if (sections.table_rows) {
            body.appendChild(sectionTitle(h, h.t('cust_table_rows'), 'bi-table', 0));
            sections.table_rows.forEach(function (row) {
                body.appendChild(line(h, row.title, row.url, [row.status_text, row.table, row.date_text], ''));
            });
            shown = true;
        }

        // The person's own roadmaps for the customer, and those opened to
        // them: sent only to readers the plans' gate lets see them.
        if (sections.roadmaps) {
            body.appendChild(sectionTitle(h, h.t('cust_roadmaps'), 'bi-signpost-split', 0));
            sections.roadmaps.forEach(function (plan) {
                body.appendChild(line(h, plan.title, plan.url, [plan.owner_text, plan.date_text], plan.progress_text));
            });
            shown = true;
        }

        if (!shown) {
            body.appendChild(h.el('div', 'small fg-secondary mt-5', h.t('cust_empty')));
        }

        body.appendChild(historyPart(h, channelId));

        if (data.journey) {
            body.appendChild(journeyPart(h, data.journey));
        }
    }

    // The contact's journey, folded under the history: where they first
    // came from and the newest rows as the contact screen draws them, then
    // a way to the contact (pg_lead_journey_card()).
    function journeyPart(h, journey) {
        var part = h.el('details', 'mt-5 ws-customer-journey');
        var summary = h.el('summary', 'small fw-semibold d-flex align-items-center gap-1');
        var rows = h.el('div', 'mt-3');

        summary.appendChild(h.icon('bi-signpost', 'fg-secondary'));
        summary.appendChild(h.el('span', '', h.t('cust_journey')));
        part.appendChild(summary);

        if (journey.first) {
            var first = h.el('div', 'd-flex flex-wrap align-items-center gap-3 small mt-3');

            first.appendChild(h.el('span', 'fg-secondary', h.t('cust_journey_first')));
            first.appendChild(h.el('span', 'pg-pill pg-tone-blue', journey.first.channel));
            [journey.first.campaign, journey.first.landing_page].filter(Boolean).forEach(function (text) {
                first.appendChild(h.el('span', 'pg-text-meta text-break', text));
            });
            part.appendChild(first);
        }

        journey.rows.forEach(function (item) {
            var row = h.el('div', 'pg-list-row is-read');
            var tile = h.el('span', 'pg-icon-tile pg-tone-' + item.tone);
            var main = h.el('div', 'pg-list-row-main');
            var head = h.el('div', 'pg-list-row-head pg-list-row-head-wrap');

            tile.setAttribute('aria-hidden', 'true');
            tile.appendChild(h.icon(item.icon, ''));
            head.appendChild(named(h, 'pg-list-row-title', item.text, item.url));
            head.appendChild(h.el('span', 'pg-list-row-time', [item.day_text, item.time_text].join(' ')));
            main.appendChild(head);

            if (item.amount_text) {
                main.appendChild(h.el('div', 'pg-list-row-text fw-semibold', item.amount_text));
            }

            if (item.pages.length) {
                var pages = h.el('div', 'pg-gather');
                var toggle = h.el('button', 'pg-gather-toggle', h.t('cust_journey_pages'));

                pages.hidden = true;
                item.pages.forEach(function (page) {
                    var line = h.el('div', 'pg-gather-line');

                    line.appendChild(h.el('span', 'text-break', page.page));
                    line.appendChild(h.el('span', 'pg-gather-line-end', page.time_text));
                    pages.appendChild(line);
                });
                toggle.type = 'button';
                toggle.setAttribute('aria-expanded', 'false');
                toggle.addEventListener('click', function () {
                    pages.hidden = !pages.hidden;
                    toggle.setAttribute('aria-expanded', pages.hidden ? 'false' : 'true');
                });
                main.appendChild(pages);
                main.appendChild(toggle);
            }

            row.appendChild(tile);
            row.appendChild(main);
            rows.appendChild(row);
        });

        part.appendChild(rows);

        if (journey.contact_url) {
            var open = h.el('a', 'pg-button pg-button-quiet pg-button-sm mt-3', h.t('cust_journey_open'));

            open.href = journey.contact_url;
            part.appendChild(open);
        }

        return part;
    }

    // The kinds of entry in the history and their icons.
    var HISTORY_ICONS = {
        order: 'bi-bag-check',
        invoice: 'bi-receipt',
        sales_quote: 'bi-file-earmark-text',
        form: 'bi-ui-checks',
        message: 'bi-chat-left-text',
        task: 'bi-check2-square',
        note: 'bi-journal-text',
        wtable_row: 'bi-table',
        visit: 'bi-geo-alt',
        plan: 'bi-signpost-split',
        cart_quote: 'bi-cart3',
        whatsapp: 'bi-whatsapp'
    };

    // What happened with the customer, newest first, read only when asked
    // for and page by page (ws_customer_history(), customer_history.php).
    function historyPart(h, channelId) {
        var part = h.el('div', 'mt-5');
        var open = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('cust_history'), 'bi-clock-history');
        var list = h.el('div', '');

        function page(before) {
            var more = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cust_older'));

            return h.api('ws_channel_customer_history', { channel_id: channelId, before: before }).then(function (data) {
                var history = data.history;

                if (!history.entries.length && !before) {
                    list.appendChild(h.el('div', 'small fg-secondary', h.t('cust_history_empty')));
                }

                history.entries.forEach(function (entry) {
                    var row = h.el('div', 'd-flex align-items-baseline gap-3 small py-1 border-bottom');

                    row.appendChild(h.icon(HISTORY_ICONS[entry.kind] || 'bi-dot', 'fg-secondary'));
                    // A roadmap's kind is short and stays whole; its title gives way.
                    var roadmap = entry.kind === 'plan';

                    var title = named(h, 'text-truncate' + (roadmap ? ' flex-grow-1' : ''), entry.title, entry.url);
                    // A task's labels under its title, as a task row shows
                    // them: beside it they would leave the narrow card no
                    // room for the title.
                    var labelChips = (entry.labels && window.PGWsTaskLabels) ? window.PGWsTaskLabels.chips(entry.labels, 3) : null;

                    if (labelChips) {
                        var titled = h.el('div', 'd-flex flex-column gap-1 overflow-hidden');

                        titled.appendChild(title);
                        titled.appendChild(labelChips);
                        title = titled;
                    }

                    row.appendChild(title);
                    row.appendChild(h.el('span', 'fg-secondary ' + (roadmap ? 'text-nowrap flex-shrink-0' : 'text-truncate flex-grow-1'), [entry.status_label, entry.detail].filter(Boolean).join(' · ')));

                    if (entry.amount_text) {
                        row.appendChild(h.el('span', 'fw-semibold text-nowrap', entry.amount_text));
                    }

                    row.appendChild(h.el('span', 'fg-secondary text-nowrap', entry.at_text));
                    list.appendChild(row);
                });

                if (history.more) {
                    more.addEventListener('click', function () {
                        more.disabled = true;
                        page(history.before).then(function () {
                            more.remove();
                        }, function (error) {
                            more.disabled = false;
                            h.fail(error);
                        });
                    });
                    list.appendChild(more);
                }
            });
        }

        open.addEventListener('click', function () {
            open.disabled = true;
            page(0).then(function () {
                open.remove();
                part.appendChild(sectionTitle(h, h.t('cust_history'), 'bi-clock-history', 0));
                part.appendChild(list);
            }, function (error) {
                open.disabled = false;
                h.fail(error);
            });
        });

        part.appendChild(open);

        return part;
    }

    // A day a week from now, as a date field takes it.
    function weekAhead() {
        var day = new Date();

        day.setDate(day.getDate() + 7);

        return day.getFullYear() + '-' + ('0' + (day.getMonth() + 1)).slice(-2) + '-' + ('0' + day.getDate()).slice(-2);
    }

    // A field of the reminder form with its label.
    function field(h, label, input, className) {
        var wrap = h.el('div', className);
        var caption = h.el('label', 'pg-field-label', label);

        input.id = h.nextId('ws-cust-remind-');
        caption.htmlFor = input.id;
        wrap.appendChild(caption);
        wrap.appendChild(input);

        return wrap;
    }

    // "Remind me about this customer": a follow-up task for the reader on
    // the channel, tagged with the customer, due and reminded on the day they
    // pick (ws_customer_followup_open(), includes/workspace/followups.php).
    function remindPart(h, channel) {
        var part = h.el('div', 'card-body border-bottom d-none');
        var open = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('cust_remind'), 'bi-alarm', h.t('cust_remind_help'));

        function close() {
            h.clear(part);
            part.classList.add('d-none');
        }

        function done(task) {
            var row = h.el('div', 'd-flex flex-wrap align-items-center gap-3 small');
            var go = h.button('pg-button pg-button-ghost pg-button-sm', h.t('open_task'));

            go.addEventListener('click', function () {
                h.openTask(task.id);
            });

            row.appendChild(h.icon('bi-alarm', 'fg-success'));
            row.appendChild(h.el('span', '', h.t('cust_remind_done', task.number, task.due_label)));
            row.appendChild(go);
            h.clear(part);
            part.appendChild(row);
        }

        function form() {
            var box = h.el('form', 'd-flex flex-wrap align-items-end gap-3');
            var what = h.el('input', 'pg-input pg-input-sm');
            var day = h.el('input', 'pg-input pg-input-sm');
            var time = h.el('input', 'pg-input pg-input-sm');
            var save = h.el('button', 'pg-button pg-button-fill pg-button-sm', h.t('cust_remind_save'));
            var cancel = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cancel'));
            var actions = h.el('div', 'd-flex gap-3');
            var inputs = { title: what, due_date: day, due_time: time };

            what.type = 'text';
            what.maxLength = 255;
            what.placeholder = h.t('cust_remind_default', channel.name);
            h.dateField(day, 'date');
            day.required = true;
            day.value = weekAhead();
            h.dateField(time, 'time');
            save.type = 'submit';

            box.appendChild(field(h, h.t('cust_remind_what'), what, 'flex-grow-1'));
            box.appendChild(field(h, h.t('cust_remind_day'), day, ''));
            box.appendChild(field(h, h.t('cust_remind_time'), time, ''));
            actions.appendChild(save);
            actions.appendChild(cancel);
            box.appendChild(actions);
            box.appendChild(h.el('div', 'form-text w-100 mt-0', h.t('cust_remind_note')));

            cancel.addEventListener('click', close);
            box.addEventListener('submit', function (event) {
                event.preventDefault();
                save.disabled = true;

                h.api('ws_channel_customer_followup', {
                    channel_id: channel.id,
                    title: what.value,
                    due_date: day.value,
                    due_time: time.value
                }).then(function (data) {
                    done(data.task);
                }, function (error) {
                    save.disabled = false;
                    h.fail(error);
                    (inputs[error.field] || day).focus();
                });
            });

            return box;
        }

        open.addEventListener('click', function () {
            var shown = part.querySelector('form');

            close();

            if (!shown) {
                part.appendChild(form());
                part.classList.remove('d-none');
                part.querySelector('input').focus();
            }
        });

        return { button: open, part: part };
    }

    // "New cart quote": the new cart quote screen with the customer's contact
    // filled in. The address comes with the card, built on the server only
    // for whoever may make cart quotes and only for a contact they may see;
    // the quote is made, and its link shown once, on that screen.
    function cartQuoteLink(h, url) {
        var link = h.el('a', 'pg-button pg-button-quiet pg-button-sm');

        link.href = url;
        link.appendChild(h.icon('bi-cart-plus', ''));
        link.appendChild(document.createTextNode(h.t('cust_cart_quote_new')));

        return link;
    }

    // "New roadmap": an empty plan for the customer on My calendar, or a copy
    // of one of the person's own plans, starting today. Offered by the server
    // only to a team member who may open the customer's contact.
    function roadmapPart(h, offer) {
        var part = h.el('div', 'card-body border-bottom d-none');
        var open = lookButton(h, 'pg-button pg-button-quiet pg-button-sm', h.t('cust_roadmap_new'), 'bi-signpost-split');

        open.setAttribute('aria-expanded', 'false');
        open.addEventListener('click', function () {
            var shown = !part.classList.contains('d-none');

            h.clear(part);
            part.classList.toggle('d-none', shown);
            open.setAttribute('aria-expanded', shown ? 'false' : 'true');

            if (shown) {
                return;
            }

            var empty = h.el('a', 'pg-button pg-button-quiet pg-button-sm');
            empty.href = offer.new_url;
            empty.appendChild(h.icon('bi-plus-lg', ''));
            empty.appendChild(document.createTextNode(h.t('cust_roadmap_empty')));
            part.appendChild(empty);

            if (offer.copies.length) {
                part.appendChild(h.el('div', 'small fw-semibold mt-5 mb-1', h.t('cust_roadmap_copy')));
                // A copy opens the New plan drawer filled; nothing is written
                // before its Save.
                offer.copies.forEach(function (plan) {
                    var copy = h.el('a', 'pg-button pg-button-ghost pg-button-sm d-flex justify-content-start max-w-100');

                    copy.href = offer.new_url + '&from=' + plan.id;
                    copy.appendChild(h.icon('bi-copy', ''));
                    copy.appendChild(h.el('span', 'text-truncate', plan.title));
                    part.appendChild(copy);
                });
            }

            templatesPart(h, offer, part);
        });

        return { button: open, part: part };
    }

    // The team's roadmap templates under "New roadmap": each fills the New
    // plan drawer, the first step today; its maker (or a manager, once the
    // maker's account is gone) may delete it here.
    var TEMPLATE_ROWS = 5;

    function templatesPart(h, offer, part) {
        var box = h.el('div', 'ws-roadmap-templates');
        var all = false;

        // Drawn again after a delete, so the first five, "Show all (n)" and
        // the heading follow the templates that are left.
        function draw() {
            var templates = offer.templates || [];
            var rows = [];

            h.clear(box);

            if (!templates.length) {
                return;
            }

            box.appendChild(h.el('div', 'small fw-semibold mt-5 mb-1', h.t('cust_roadmap_templates')));

            templates.forEach(function (template, index) {
                var row = h.el('div', 'd-flex align-items-center gap-2 ws-roadmap-template' + ((!all && index >= TEMPLATE_ROWS) ? ' d-none' : ''));
                var use = h.el('a', 'pg-button pg-button-ghost pg-button-sm justify-content-start overflow-hidden flex-grow-1');

                use.href = offer.new_url + '&template=' + template.id;
                use.appendChild(h.icon('bi-signpost-2', ''));
                use.appendChild(h.el('span', 'text-truncate', template.title));
                row.appendChild(use);
                row.appendChild(h.el('span', 'pg-text-meta text-nowrap', h.t('cust_template_meta', template.steps, template.maker)));

                if (template.can_delete) {
                    var remove = h.el('button', 'pg-icon-button pg-icon-button-sm');

                    remove.type = 'button';
                    remove.title = h.t('cust_template_delete');
                    remove.setAttribute('aria-label', h.t('cust_template_delete'));
                    remove.appendChild(h.icon('bi-trash'));
                    remove.addEventListener('click', function () {
                        h.ask(h.t('cust_template_delete_ask', template.title), h.t('cust_template_delete'), true).then(function (yes) {
                            if (!yes) {
                                return;
                            }

                            h.api('ws_roadmap_template_delete', { template_id: template.id }).then(function () {
                                offer.templates = (offer.templates || []).filter(function (one) { return one.id !== template.id; });
                                draw();
                            }).catch(h.fail);
                        });
                    });
                    row.appendChild(remove);
                }

                rows.push(row);
                box.appendChild(row);
            });

            // The first five, then the rest on "Show all (n)".
            if (!all && templates.length > TEMPLATE_ROWS) {
                var more = h.button('pg-button pg-button-ghost pg-button-sm', h.t('cust_template_all', templates.length));

                more.addEventListener('click', function () {
                    all = true;
                    rows.forEach(function (row) { row.classList.remove('d-none'); });
                    more.remove();
                });
                box.appendChild(more);
            }
        }

        draw();
        part.appendChild(box);
    }

    function card(channel, h) {
        var node = h.el('div', 'card ws-customer-card');
        var header = h.el('div', 'card-header d-flex flex-wrap justify-content-between align-items-center gap-3');
        // The card's actions: one group under the title, wrapping from the left.
        var actions = h.el('div', 'd-flex flex-wrap gap-3 w-100');
        var body = h.el('div', 'card-body');

        // The Workspace card title: as the overview cards draw theirs.
        var heading = h.el('h3', 'h6 mb-0');
        heading.appendChild(h.icon('bi-person-vcard', 'me-1'));
        heading.appendChild(document.createTextNode(h.t('customer')));
        header.appendChild(heading);
        header.appendChild(actions);
        node.appendChild(header);

        // Only where the reader may write: the follow-up is a task of the channel.
        if (channel.can_post && !channel.archived) {
            var remind = remindPart(h, channel);

            actions.appendChild(remind.button);
            node.appendChild(remind.part);
        }

        node.appendChild(body);

        // No card for a customer gone since, or one the reader cannot read.
        h.api('ws_channel_customer', { channel_id: channel.id }).then(function (data) {
            if (data.card) {
                draw(h, body, data.card, channel.id);

                if (data.card.cart_quote_url) {
                    actions.insertBefore(cartQuoteLink(h, data.card.cart_quote_url), actions.firstChild);
                }

                if (data.card.roadmap) {
                    var roadmap = roadmapPart(h, data.card.roadmap);

                    actions.appendChild(roadmap.button);
                    node.insertBefore(roadmap.part, body);
                }
            } else {
                node.remove();
            }
        }).catch(function (error) {
            node.remove();
            h.fail(error);
        });

        return node;
    }

    window.PGWsCustomer = {
        card: card
    };
})();
