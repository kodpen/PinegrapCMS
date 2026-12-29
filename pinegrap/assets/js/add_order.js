/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counter sale screen (add_order.php): the request queue, the barcode
 * scanner, the product and customer search, the payment card and the
 * keyboard.
 *
 * Every change goes to the server as one POST and comes back as the parts of
 * the screen it changed; this script only places them. It works out nothing
 * the server owns - lines, totals, VAT - and keeps only what is the
 * operator's own: the view, the payment method and till, the amount handed
 * over and the change.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var root = document.getElementById('pg_sale');
    var configNode = document.getElementById('pg_sale_config');

    if (!root || !configNode) {
        return;
    }

    var cfg = JSON.parse(configNode.textContent);
    var t = cfg.i18n;

    function byId(id) {
        return document.getElementById(id);
    }

    function fill(text, vars) {
        return String(text).replace(/\{var:(\d+)\}/g, function (all, n) {
            var value = vars[Number(n) - 1];
            return (value === undefined) ? all : value;
        });
    }

    function esc(value) {
        return String(value).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    // Browser storage is a convenience here (the view, the error sound); a
    // private window that refuses it just gets the defaults.
    function remember(key, value) {
        try {
            if (value === undefined) {
                return window.localStorage.getItem(key);
            }
            window.localStorage.setItem(key, value);
        } catch (e) {}
        return null;
    }

    // Scanners and keyboards say "Enter"; some synthetic events only carry
    // the key code.
    function isEnter(event) {
        return (event.key === 'Enter') || (event.keyCode === 13);
    }

    function toast(message, variant) {
        if (!message) {
            return;
        }
        if (typeof window.pgToast === 'function') {
            window.pgToast({ message: message, variant: variant || 'info', delay: 3500 });
        }
    }

    var el = {
        product: byId('pg_sale_product'),
        qty: byId('pg_sale_qty'),
        add: byId('pg_sale_add'),
        foot: byId('pg_sale_product_foot'),
        results: byId('pg_sale_results'),
        customer: byId('pg_sale_customer'),
        agreed: byId('pg_sale_agreed'),
        credit: byId('pg_sale_credit'),
        limit: byId('pg_sale_limit'),
        taxExempt: byId('pg_sale_tax_exempt'),
        rows: byId('pg_sale_rows'),
        head: byId('pg_sale_head'),
        count: byId('pg_sale_count'),
        summary: byId('pg_sale_summary'),
        summaryCard: byId('pg_sale_summary_card'),
        pay: byId('pg_sale_pay'),
        invoice: byId('pg_sale_invoice'),
        walkin: byId('pg_sale_walkin'),
        ledger: byId('pg_sale_ledger'),
        done: byId('pg_sale_done'),
        complete: byId('pg_sale_complete'),
        received: byId('pg_sale_received'),
        quick: byId('pg_sale_quick'),
        change: byId('pg_sale_change'),
        till: byId('pg_sale_till'),
        extra: byId('pg_sale_extra'),
        savebar: byId('pg_sale_savebar'),
        barTotal: byId('pg_sale_bar_total'),
        barHow: byId('pg_sale_bar_how'),
        barGo: byId('pg_sale_bar_go'),
        clearBtn: byId('pg_sale_clear_btn'),
        recentBtn: byId('pg_sale_recent_btn'),
        recent: byId('pg_sale_recent'),
        recentBody: byId('pg_sale_recent_body'),
        info: byId('pg_sale_info'),
        live: byId('pg_sale_live'),
        soundTick: byId('pg_sale_sound_tick'),
        accountModal: byId('pg_sale_account_modal'),
        accountForm: byId('pg_sale_account_form')
    };

    var payBody = el.pay ? el.pay.querySelector('.pg-sale-pay') : null;

    var state = {
        total: Number(cfg.total) || 0,
        cartId: Number(cfg.cartId) || 0,
        customer: cfg.customer || {},
        taxExempt: !!cfg.taxExempt,
        // The credit warning the operator was shown last.
        creditKey: '',
        // The warning of a sale past a product's maximum for one customer.
        limitKey: '',
        count: el.rows.querySelectorAll('tr[data-line]').length,
        pending: 0,
        done: false,
        completing: false,
        customerHtml: el.customer.innerHTML,
        picker: false,
        sound: remember('pg_sale_sound') !== '0',
        method: payBody ? (payBody.getAttribute('data-method') || 'cash') : 'cash',
        tillTouched: false
    };

    /* ── Money, as local_sale_money() writes it ───────────────────────── */

    // The separators come from the server: the panel language's with the
    // ERP on (1.234,56 / 1,234.56), the store's e-commerce format otherwise.
    var decimalMark = (typeof cfg.decimal === 'string' && cfg.decimal !== '') ? cfg.decimal : '.';
    var thousandsMark = (typeof cfg.thousands === 'string') ? cfg.thousands : ',';
    // The currency's smallest unit in hundredths: 100 without decimals.
    var moneyStep = (cfg.step > 1) ? cfg.step : 1;

    // whole: a chip's round figure, without decimals.
    function amountText(cents, whole) {
        var parts = (Math.abs(cents) / 100).toFixed(2).split('.');
        // A whole amount of a currency without decimals prints none.
        var fraction = (whole || (moneyStep > 1) && (cents % moneyStep === 0)) ? '' : (decimalMark + parts[1] + ((cfg.decimals === 3) ? '0' : ''));
        return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thousandsMark) + fraction;
    }

    function money(cents, whole) {
        return window.pgMoneyPlaced(cfg.sign, amountText(cents, whole), cfg.symbol, '', cents < 0);
    }

    // A typed amount in thousandths, by the site's own decimal mark
    // (pg_typed_amount.js).
    function thousandths(text) {
        return Math.round((window.pgTypedAmount(text, { decimal: decimalMark }) || 0) * 1000);
    }

    // "2500", "2.500", "2500,5" and "1,666.20" all read as people meant them:
    // the last separator followed by one or two digits is the decimal one.
    // A minus is not an amount received: the box reads as nothing taken
    // rather than the figure without its sign.
    function parseAmount(value) {
        if (String(value || '').indexOf('-') > -1) {
            return 0;
        }
        var text = String(value || '').replace(/[^\d.,]/g, '');
        if (text === '') {
            return 0;
        }
        // Three digits behind the decimal mark are a fraction in a currency
        // counted in thousandths (1.250); the amount is kept to two.
        if (cfg.decimals === 3) {
            return Math.floor(thousandths(text) / 10);
        }
        var at = Math.max(text.lastIndexOf(','), text.lastIndexOf('.'));
        var whole = text;
        var fraction = '';
        if ((at > -1) && ((text.length - at - 1) <= 2)) {
            whole = text.slice(0, at);
            fraction = text.slice(at + 1);
        }
        whole = whole.replace(/[.,]/g, '');
        var cents = Math.round(parseFloat((whole || '0') + '.' + (fraction || '0')) * 100);
        return Math.round(cents / moneyStep) * moneyStep;
    }

    // An amount as cash pays it, rounded to the smallest coin
    // (pg_cash_rounding_apply()); as it is in a currency without such a rule.
    function cashOf(cents) {
        var rule = cfg.rounding;
        if (!rule || (cents <= 0)) {
            return cents;
        }
        var over = cents % rule.step;
        var down = (rule.way === 'down') || (2 * over < rule.step) || ((2 * over === rule.step) && (rule.way === 'near_down'));
        var rounded = cents - over + ((down || (over === 0)) ? 0 : rule.step);
        return (rounded > 0) ? rounded : cents;
    }

    // In a currency without decimals a box left with a fraction in it shows
    // the whole amount it counts as; one with a third decimal other than 0
    // shows its two decimals and says why.
    function showWholeAmount(input) {
        var third = (cfg.decimals === 3) && (thousandths(input.value) % 10 !== 0);
        var cents = ((moneyStep > 1) || third) ? parseAmount(input.value) : 0;
        if (third) {
            toast(cfg.i18n.thousandths, 'warning');
        }
        if (cents > 0) {
            input.value = amountText(cents).split(thousandsMark).join('');
        }
    }

    /* ── Sound and announcements ──────────────────────────────────────── */

    var audio = null;

    // A short low tone when a scan fails: at a till people look at the goods,
    // not the screen.
    function beep() {
        if (!state.sound) {
            return;
        }
        try {
            audio = audio || new (window.AudioContext || window.webkitAudioContext)();
            var osc = audio.createOscillator();
            var gain = audio.createGain();
            osc.type = 'square';
            osc.frequency.value = 220;
            gain.gain.value = 0.05;
            osc.connect(gain);
            gain.connect(audio.destination);
            osc.start();
            osc.stop(audio.currentTime + 0.18);
        } catch (e) {}
    }

    var announceTimer = null;

    function announce(text) {
        clearTimeout(announceTimer);
        announceTimer = setTimeout(function () {
            el.live.textContent = text;
        }, 150);
    }

    /* ── The product box's foot line: ready, working, or what went wrong ─ */

    var footError = '';

    function renderFoot() {
        if (footError !== '') {
            el.foot.className = 'pg-sale-foot is-error';
            el.foot.setAttribute('role', 'alert');
            el.foot.innerHTML = '<i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>' + esc(footError) + '</span>';
            return;
        }
        el.foot.className = 'pg-sale-foot';
        el.foot.removeAttribute('role');
        el.foot.innerHTML = '<span class="pg-sale-dot" aria-hidden="true"></span><span>' + esc(state.pending > 0 ? t.working : t.ready) + '</span><kbd>F2</kbd>';
    }

    function productError(message) {
        footError = message || '';
        renderFoot();
    }

    /* ── The request queue ────────────────────────────────────────────────
       Requests go one at a time, in the order they were made: ten fast scans
       are ten adds in a row, never two answers crossing. Each answer carries
       the whole cart, so the last one to land is always the truth. */

    var queue = Promise.resolve();

    function busy() {
        root.classList.toggle('is-busy', state.pending > 0);
        if (footError === '') {
            renderFoot();
        }
    }

    function post(action, data) {
        var body = new FormData();
        body.append('action', action);
        // What the screen shows, for a session that ended meanwhile
        // (local_sale_resume()).
        body.append('cart_id', state.cartId);
        body.append('cart_contact_id', state.customer.contact_id || 0);
        body.append('cart_account_id', state.customer.account_id || 0);
        body.append('cart_tax_exempt', state.taxExempt ? 1 : 0);
        body.append('cart_separate', state.customer.separate ? 1 : 0);
        // The total on the screen as the request leaves (a scan before it
        // has answered by then): a sale is refused when it moved meanwhile
        // (pg_local_order_check()).
        body.append('shown_total', state.total);
        Object.keys(data || {}).forEach(function (key) {
            body.append(key, data[key]);
        });

        // Read as it leaves: the page's keeper (pg_token_retry.js) renews a
        // token that ran out while the screen was left open and sends again.
        return window.pgPanelToken.ask(function () {
            body.set('token', window.software_token);

            return fetch(cfg.url, {
                method: 'POST',
                body: body,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            }).then(function (response) {
                return response.text().then(function (text) {
                    try {
                        return JSON.parse(text);
                    } catch (e) {
                        throw { kind: 'bad' };
                    }
                });
            }, function () {
                throw { kind: 'offline' };
            });
        });
    }

    function send(action, data, options) {
        options = options || {};
        state.pending++;
        busy();

        var job = queue.then(function () {
            return post(action, data).then(function (answer) {
                apply(answer, options);
                return answer;
            }, function (error) {
                fault(error);
                return null;
            });
        });

        queue = job.then(function () {
            state.pending--;
            busy();
            refreshButtons();
        });

        return job;
    }

    function getJson(params) {
        var query = Object.keys(params).map(function (key) {
            return encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
        }).join('&');

        return fetch(cfg.url + '?' + query, {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (response) {
            return response.json();
        });
    }

    // The screen may no longer match the server after a failed request, so
    // it is redrawn from the server rather than guessed. It names the cart it
    // shows: one completed meanwhile comes back as the sale
    // (local_sale_finished()). Resolves to whether an answer came.
    function refresh() {
        return getJson({ request: 'state', cart_id: state.cartId }).then(function (answer) {
            apply(answer, { quiet: true });
            return true;
        }).catch(function () {
            return false;
        });
    }

    // A request without an answer may have done its work, so until the cart
    // has come again the screen says that it may be out of date, and takes no
    // further product: the last one, scanned again, would be sold twice.
    // behind: the sentence for when the cart is there; '' when it is.
    var behind = '';
    var reloadTimer = null;
    var reloading = false;

    function reloadCart() {
        clearTimeout(reloadTimer);

        if ((behind === '') || reloading) {
            return;
        }

        reloading = true;

        refresh().then(function (came) {
            reloading = false;

            if (!came) {
                reloadTimer = setTimeout(reloadCart, 3000);
                return;
            }

            productError(behind);
            behind = '';
        });
    }

    function fault(error) {
        behind = (error && error.kind === 'bad') ? t.badAnswer : t.offline;
        productError(t.behind);
        beep();
        reloadCart();
    }

    // Whether a product has to wait for the cart; says so.
    function heldBack() {
        if (behind === '') {
            return false;
        }

        productError(t.behind);
        beep();
        reloadCart();

        return true;
    }

    window.addEventListener('online', reloadCart);

    function showSession(message) {
        productError(message || t.session);
        toast(message || t.session, 'danger');
    }

    /* ── Placing an answer ────────────────────────────────────────────── */

    function apply(d, options) {
        options = options || {};

        if (!d) {
            return;
        }

        if ((d.code === 'session') || (d.code === 'token') || (d.code === 'denied')) {
            showSession(d.message);
            return;
        }

        if (d.cart) {
            renderCart(d.cart);
        }
        if (d.customer) {
            renderCustomer(d.customer);
        }
        if (d.tax_exempt) {
            renderTaxExempt(d.tax_exempt);
        }
        if (d.credit_key) {
            state.creditKey = d.credit_key;
        }
        if (d.limit_key) {
            state.limitKey = d.limit_key;
        }
        if (d.result) {
            showDone(d.result);
        }
        if ((typeof d.recent === 'string') && el.recentBody) {
            el.recentBody.innerHTML = d.recent;
        }

        if (options.quiet) {
            return;
        }

        // What came onto the cart or left it with the product: seen by who
        // looks at the product box, not at the rows.
        if (d.notice) {
            toast(d.notice, (d.level === 'warning') ? 'warning' : 'info');
        }

        var lineError = !d.ok && (d.line_id > 0);

        if (!d.ok && ((d.field === 'product') || (!lineError && (options.field === 'product')))) {
            productError(d.message);
            beep();
        } else if (lineError) {
            // The row carries the message itself.
            beep();
            announce(d.message);
        } else if (!d.ok) {
            toast(d.message, (d.level === 'warning') ? 'warning' : ((d.level === 'info') ? 'info' : 'danger'));
            if (d.level !== 'info') {
                beep();
            }
        } else if (options.announce && d.message) {
            announce(d.message + ' ' + fill(t.cartTotal, [d.cart ? d.cart.total_text : money(state.total)]));
        } else if (options.toast && d.message) {
            toast(d.message, (d.level === 'success') ? 'success' : 'info');
        }
    }

    /* ── Focus across redraws ─────────────────────────────────────────── */

    // The attributes that name a control in the parts every answer rewrites
    // (cart rows, quick-amount chips, customer card). The control that had
    // focus goes with the old markup, so its key is taken before the rewrite
    // and the same control is focused in the fresh markup.
    var focusAttrs = ['data-sale-inc', 'data-sale-dec', 'data-sale-qty', 'data-sale-rm', 'data-sale-date', 'data-sale-recv', 'data-sale-cust', 'data-sale-separate', 'data-sale-exempt'];

    // The line id of the first cart row from this sibling on, walking
    // forward or back.
    function lineFrom(row, back) {
        while (row && !row.hasAttribute('data-line')) {
            row = back ? row.previousElementSibling : row.nextElementSibling;
        }
        return row ? row.getAttribute('data-line') : '';
    }

    function saveFocus(container) {
        var node = document.activeElement;
        if (!container || !node || (node === container) || !container.contains(node)) {
            return null;
        }
        for (var i = 0; i < focusAttrs.length; i++) {
            if (node.hasAttribute(focusAttrs[i])) {
                var row = node.closest('tr[data-line]');
                return {
                    attr: focusAttrs[i],
                    value: node.getAttribute(focusAttrs[i]),
                    line: row ? row.getAttribute('data-line') : '',
                    next: row ? lineFrom(row.nextElementSibling, false) : '',
                    prev: row ? lineFrom(row.previousElementSibling, true) : ''
                };
            }
        }
        return null;
    }

    function usable(node) {
        return node && !node.disabled && !node.hidden;
    }

    function rowQty(line) {
        return line ? el.rows.querySelector('tr[data-line="' + line + '"] [data-sale-qty]') : null;
    }

    // The control to focus after a rewrite: the same one, else the nearest
    // sensible one - the line's quantity box (its + went disabled), the next
    // or previous line's box (the line is gone), the product box (the cart
    // is empty); the Received box for a chip; the Pick button for the
    // customer card (Remove the customer leaves only that one).
    function focusTarget(container, key) {
        var same = container.querySelector('[' + key.attr + '="' + String(key.value).replace(/["\\]/g, '\\$&') + '"]');
        if (usable(same)) {
            return same;
        }
        if (key.attr === 'data-sale-recv') {
            return el.received;
        }
        if (key.attr === 'data-sale-exempt') {
            return el.product;
        }
        // The other of the two choices took its place.
        if (key.attr === 'data-sale-separate') {
            return container.querySelector('[data-sale-separate]') || el.product;
        }
        if (key.attr === 'data-sale-cust') {
            return container.querySelector('[data-sale-cust="change"]') || el.product;
        }
        return rowQty(key.line) || rowQty(key.next) || rowQty(key.prev) || el.product;
    }

    function restoreFocus(container, key) {
        if (!key || (document.activeElement && container.contains(document.activeElement))) {
            return;
        }
        var target = focusTarget(container, key);
        if (target) {
            target.focus({ preventScroll: true });
        }
    }

    function renderCart(cart) {
        var focus = saveFocus(el.rows);
        el.rows.innerHTML = cart.rows;
        restoreFocus(el.rows, focus);
        el.count.textContent = cart.count_text || '';
        el.summary.innerHTML = cart.summary;
        if (el.agreed) {
            el.agreed.textContent = cart.agreed || '';
            el.agreed.hidden = !cart.agreed;
        }
        renderCredit(cart.credit);
        renderLimit(cart.limit);
        state.cartId = Number(cart.id) || 0;
        state.total = Number(cart.total_cents) || 0;
        state.count = Number(cart.count) || 0;
        // An empty cart is one row across every column: its headings would
        // stand on widths of their own and jump with the first line.
        if (el.head) {
            el.head.hidden = (state.count === 0);
        }

        var flash = el.rows.querySelector('.pg-sale-flash');
        if (flash) {
            setTimeout(function () {
                flash.classList.remove('pg-sale-flash');
            }, 1600);
        }

        refreshButtons();
        applyWhen();
        refreshChange();
        refreshSplit();
        refreshSavebar();
    }

    // What the sale does to the account's credit limit when it is collected
    // later (local_sale_credit_note()).
    function renderCredit(credit) {
        if (el.credit) {
            el.credit.innerHTML = (credit && credit.html) || '';
        }
        state.creditKey = (credit && credit.key) || '';
    }

    // A sale past a product's maximum for one customer (local_sale_limit_note()).
    function renderLimit(limit) {
        if (el.limit) {
            el.limit.innerHTML = (limit && limit.html) || '';
        }
        refreshPayCard();
        state.limitKey = (limit && limit.key) || '';
    }

    function renderCustomer(customer) {
        state.customerHtml = customer.html;
        state.customer = customer;
        if (!state.picker && (el.customer.innerHTML !== customer.html)) {
            var focus = saveFocus(el.customer);
            el.customer.innerHTML = customer.html;
            restoreFocus(el.customer, focus);
        }
        if (el.invoice) {
            el.invoice.innerHTML = customer.invoice || '';
        }
        if (el.ledger) {
            el.ledger.innerHTML = customer.ledger || '';
        }
        applyWhen();
        refreshWalkin();
    }

    // Always written again: the switch shows what the server has, also after
    // it was refused.
    function renderTaxExempt(taxExempt) {
        state.taxExempt = !!taxExempt.on;
        t.vatIncluded = taxExempt.price_label;
        root.querySelectorAll('[data-sale-price-label]').forEach(function (label) {
            label.textContent = taxExempt.price_label;
        });
        if (el.taxExempt) {
            var focus = saveFocus(el.taxExempt);
            el.taxExempt.innerHTML = taxExempt.html;
            restoreFocus(el.taxExempt, focus);
        }
    }

    /* ── Done / new sale ──────────────────────────────────────────────── */

    // The way of paying the next sale starts from: a split and "Collect
    // later" are this buyer's (the next sale has no customer yet), so they
    // fall back to cash, as the server remembers it (local_sale_next_method()).
    function nextSaleMethod(method) {
        return ((method === 'split') || (method === 'later')) ? 'cash' : method;
    }

    function showDone(result) {
        // The sale stands: nothing is left to try again.
        productError('');
        el.done.innerHTML = result.html;
        el.done.hidden = false;
        el.summaryCard.hidden = true;
        if (el.pay) {
            el.pay.hidden = true;
        }
        el.ledger.hidden = true;
        state.done = true;
        if (el.received) {
            el.received.value = '';
        }
        if (state.method === 'split') {
            resetSplit();
        }
        if (nextSaleMethod(state.method) !== state.method) {
            setMethod(nextSaleMethod(state.method), false);
            pickTill(state.method, true);
        }
        refreshChange();
        refreshSavebar();
        el.product.focus();

        var head = el.done.querySelector('.pg-sale-done-head b');
        if (head) {
            announce(head.textContent);
        }
    }

    function newSale() {
        if (!state.done) {
            return;
        }
        state.done = false;
        el.done.hidden = true;
        el.done.innerHTML = '';
        el.summaryCard.hidden = false;
        if (el.pay) {
            el.pay.hidden = false;
        }
        el.ledger.hidden = false;
        refreshSavebar();
        el.product.focus();
    }

    /* ── Buttons, save bar, toolbar line ──────────────────────────────── */

    function methodLabel() {
        var label = cfg.methods[state.method] || '';
        if (state.method === 'split') {
            var names = splitParts().map(function (part) {
                return (cfg.methods[part.method] || '') + ' ' + money(part.amount);
            });
            return names.length ? label + ' · ' + names.join(' + ') : label;
        }
        if ((state.method !== 'later') && el.till && el.till.selectedIndex > -1 && !isHiddenByMethod(el.till)) {
            label += ' · ' + el.till.options[el.till.selectedIndex].text;
        }
        return label;
    }

    // data-sale-when and data-sale-when-not hold one method or several,
    // separated by spaces.
    function methodIn(list) {
        return String(list || '').split(/\s+/).indexOf(state.method) > -1;
    }

    // Lines in the cart and a total of 0 (a free visit under guarantee): no
    // money is taken, owed or recorded.
    function nothingToPay(sale) {
        return (sale.count > 0) && (sale.total === 0);
    }

    function isHiddenByMethod(node) {
        var box = node.closest('[data-sale-when-not]');
        return !!box && (nothingToPay(state) || methodIn(box.getAttribute('data-sale-when-not')));
    }

    function refreshButtons() {
        var empty = (state.count === 0) && (state.pending === 0);
        if (el.complete) {
            el.complete.disabled = empty || state.completing;
            el.complete.classList.toggle('is-working', state.completing);
            var label = el.complete.querySelector('span');
            if (label) {
                label.textContent = state.completing ? t.completing : t.complete;
            }
        }
        if (el.barGo) {
            el.barGo.disabled = empty || state.completing;
        }
        if (el.clearBtn) {
            el.clearBtn.disabled = (state.count === 0);
        }
    }

    // The floating bar shows while the cart has a line and the sale is open.
    function savebarHidden(sale) {
        return sale.done || (sale.count === 0);
    }

    function refreshSavebar() {
        if (!el.savebar) {
            return;
        }
        el.savebar.hidden = savebarHidden(state);
        // Below lg the bar carries "Complete the sale"; the payment card's
        // own button is left out while it shows (CSS, .has-savebar).
        root.classList.toggle('has-savebar', !el.savebar.hidden);
        el.barTotal.textContent = money(state.total);
        el.barHow.textContent = cfg.erp ? methodLabel() : '';
        if (el.info) {
            el.info.textContent = (cfg.erp && payBody && payBody.querySelector('[data-sale-method]')) ? methodLabel() : '';
        }
    }

    /* ── Payment: method, till, amount received, change ───────────────── */

    // Every part that shows by the way of paying is about money, so none of
    // them shows while there is nothing to pay.
    function applyWhen() {
        var nothing = nothingToPay(state);
        root.querySelectorAll('[data-sale-when]').forEach(function (node) {
            node.hidden = nothing || !methodIn(node.getAttribute('data-sale-when'));
        });
        root.querySelectorAll('[data-sale-when-not]').forEach(function (node) {
            node.hidden = nothing || methodIn(node.getAttribute('data-sale-when-not'));
        });
        refreshPayCard();
    }

    // With accounting off the card holds the amount received alone. With
    // nothing to pay its heading goes; below lg, where its button goes too,
    // the bare card is not drawn (CSS, .is-bare), unless it says something
    // about a product's maximum.
    function refreshPayCard() {
        if (!el.pay) {
            return;
        }
        var idle = !cfg.erp && nothingToPay(state);
        el.pay.querySelector('.card-header').hidden = idle;
        el.pay.classList.toggle('is-bare', idle && !(el.limit && el.limit.innerHTML));
    }

    var tillKinds = {
        cash: ['cash'],
        card: ['pos', 'credit_card', 'bank'],
        transfer: ['bank'],
        cheque: ['cash', 'bank'],
        other: ['cash', 'bank', 'pos', 'credit_card']
    };

    // Whether the till picked in this list can hold money paid that way.
    function tillFits(select, method) {
        var option = select.options[select.selectedIndex];
        var kinds = tillKinds[method];
        return !kinds || (!!option && (kinds.indexOf(option.getAttribute('data-kind')) !== -1));
    }

    // A till picked by hand, or left from the sale before (keep), stays while
    // it can hold the money: cash never stays on the card terminal.
    function pickTill(method, keep) {
        if (!el.till || ((keep || state.tillTouched) && tillFits(el.till, method))) {
            return;
        }
        pickTillIn(el.till, method);
    }

    function pickTillIn(select, method) {
        var kinds = tillKinds[method];
        if (!select || !kinds) {
            return;
        }
        for (var k = 0; k < kinds.length; k++) {
            for (var i = 0; i < select.options.length; i++) {
                if (select.options[i].getAttribute('data-kind') === kinds[k]) {
                    select.selectedIndex = i;
                    return;
                }
            }
        }
    }

    /* ── Split payment: two ways of paying, the rest on the account ───── */

    var splitBox = payBody ? payBody.querySelector('.pg-sale-split') : null;
    var splitRows = splitBox ? Array.prototype.slice.call(splitBox.querySelectorAll('[data-sale-part]')) : [];

    function splitParts() {
        return (splitRows || []).map(function (row) {
            return {
                method: row.querySelector('[data-part-method]').value,
                till: row.querySelector('[data-part-till]').value,
                amount: parseAmount(row.querySelector('[data-part-amount]').value)
            };
        }).filter(function (part) {
            return part.amount > 0;
        });
    }

    // The parts as the server counts them (local_sale_split_parts()): cash
    // typed as the coins handed over stands for what the other part leaves.
    function countedParts() {
        var parts = splitParts();
        var sum = parts.reduce(function (all, part) {
            return all + part.amount;
        }, 0);
        parts.forEach(function (part) {
            var exact = state.total - (sum - part.amount);
            if ((part.method === 'cash') && (exact > 0) && (exact !== part.amount) && (cashOf(exact) === part.amount)) {
                part.amount = exact;
                sum = state.total;
            }
        });
        return parts;
    }

    // "Cash to take", only while no coin pays the amount itself.
    function refreshCash() {
        var line = byId('pg_sale_cash');
        if (!line) {
            return;
        }
        var exact = 0;
        var cash = 0;
        if (state.method === 'cash') {
            exact = state.total;
            cash = cashOf(state.total);
        } else if (state.method === 'split') {
            countedParts().forEach(function (part) {
                if (part.method === 'cash') {
                    exact += part.amount;
                    cash += cashOf(part.amount);
                }
            });
        }
        line.hidden = (exact === cash);
        line.querySelector('span').textContent = line.hidden ? '' : fill(t.cashToTake, [money(cash)]);
    }

    // Whether the sale leaves an amount owed with nobody picked to owe it:
    // collected later, or a split whose parts (sum) do not cover the total.
    function walkinOwes(sale, sum) {
        if (sale.customer.contact_id || sale.customer.account_id) {
            return false;
        }
        if (sale.method === 'split') {
            return (sum > 0) && (sum < sale.total);
        }
        return (sale.method === 'later') && ((sale.count === 0) || (sale.total > 0));
    }

    // The line that says the walk-in account owes it. Its box is a live
    // region, so it is written only when it comes or goes.
    function refreshWalkin() {
        if (!el.walkin) {
            return;
        }
        var owes = walkinOwes(state, (state.method === 'split') ? partsSum() : 0);
        if (el.walkin.hidden === owes) {
            el.walkin.querySelector('span').textContent = owes ? t.walkinOwes : '';
            el.walkin.hidden = !owes;
        }
    }

    // What the split parts cover, in cents.
    function partsSum() {
        return countedParts().reduce(function (all, part) {
            return all + part.amount;
        }, 0);
    }

    // The second part follows what the first leaves until someone types in
    // it; the line under the parts says what stays on the account.
    function refreshSplit() {
        if (!splitBox) {
            return;
        }
        if (splitRows[1] && !splitRows[1].hasAttribute('data-touched')) {
            var first = parseAmount(splitRows[0].querySelector('[data-part-amount]').value);
            var rest = Math.max(0, state.total - first);
            splitRows[1].querySelector('[data-part-amount]').value = (first > 0 && rest > 0) ? amountText(rest).split(thousandsMark).join('') : '';
        }
        var sum = partsSum();
        refreshCash();
        refreshWalkin();
        var line = byId('pg_sale_split_rest');
        if (line) {
            var over = sum > state.total;
            line.classList.toggle('fg-danger', over);
            line.textContent = (sum <= 0) ? '' : (over ? t.splitOver : ((sum === state.total) ? t.splitPaid : fill(t.splitRest, [money(state.total - sum)])));
        }
    }

    function resetSplit() {
        splitRows.forEach(function (row, index) {
            row.removeAttribute('data-touched');
            row.removeAttribute('data-till-touched');
            row.querySelector('[data-part-amount]').value = '';
            row.querySelector('[data-part-method]').value = (index === 0) ? 'cash' : 'card';
            pickTillIn(row.querySelector('[data-part-till]'), row.querySelector('[data-part-method]').value);
        });
        refreshSplit();
    }

    splitRows.forEach(function (row, index) {
        var method = row.querySelector('[data-part-method]');
        var till = row.querySelector('[data-part-till]');
        var amount = row.querySelector('[data-part-amount]');
        method.addEventListener('change', function () {
            if (!row.hasAttribute('data-till-touched')) {
                pickTillIn(till, method.value);
            }
            refreshSplit();
            refreshSavebar();
        });
        till.addEventListener('change', function () {
            row.setAttribute('data-till-touched', '1');
        });
        amount.addEventListener('input', function () {
            if (index > 0) {
                row.setAttribute('data-touched', '1');
            }
            refreshSplit();
            refreshSavebar();
        });
        amount.addEventListener('change', function () {
            showWholeAmount(amount);
        });
        amount.addEventListener('keydown', function (event) {
            if (isEnter(event)) {
                event.preventDefault();
                complete();
            }
        });
    });

    function setMethod(method, fromUser) {
        var again = (state.method === method);
        state.method = method;
        if (payBody) {
            payBody.setAttribute('data-method', method);
            payBody.querySelectorAll('.pg-sale-method[data-sale-method]').forEach(function (button) {
                button.setAttribute('aria-pressed', String(button.getAttribute('data-sale-method') === method));
            });
        }
        if (el.extra) {
            var extra = (method === 'cheque') || (method === 'other');
            el.extra.value = extra ? method : '';
            if (!extra && fromUser) {
                el.extra.hidden = true;
                var show = root.querySelector('[data-sale-extra-show]');
                if (show) {
                    show.hidden = false;
                }
            }
        }
        if (fromUser && !(again && state.tillTouched)) {
            pickTill(method);
        }
        applyWhen();
        if ((method === 'split') && fromUser && splitRows[0]) {
            refreshSplit();
            splitRows[0].querySelector('[data-part-amount]').focus();
        }
        refreshChange();
        refreshSavebar();
    }

    function quickAmounts(total) {
        var lira = Math.ceil(total / 100);
        var out = [];
        [50, 100, 500, 1000].forEach(function (step) {
            var value = Math.ceil(lira / step) * step;
            // Above the total itself: 100 covers 99.50 though 99.50 rounds
            // up to 100.
            if (((value * 100) > total) && (out.indexOf(value) === -1) && (out.length < 3)) {
                out.push(value);
            }
        });
        return out;
    }

    function refreshChange() {
        refreshCash();
        refreshWalkin();
        if (!el.received) {
            return;
        }

        var due = cashOf(state.total);

        if (el.quick) {
            var chips = '';
            if (state.total > 0) {
                chips += '<button type="button" class="no-submit" data-sale-recv="' + due + '">' + esc(t.exact) + '</button>';
                quickAmounts(due).forEach(function (value) {
                    chips += '<button type="button" class="no-submit" data-sale-recv="' + (value * 100) + '">' + esc(money(value * 100, true)) + '</button>';
                });
            }
            var focus = saveFocus(el.quick);
            el.quick.innerHTML = chips;
            restoreFocus(el.quick, focus);
        }

        var received = parseAmount(el.received.value);
        var box = el.change;

        if ((received <= 0) || (state.total <= 0) || state.done) {
            box.hidden = true;
            return;
        }

        box.hidden = false;
        var missing = cashShort();
        box.classList.toggle('is-short', missing > 0);
        box.querySelector('span').textContent = (missing > 0) ? t.short : t.change;
        box.querySelector('b').textContent = money((missing > 0) ? missing : Math.max(0, received - due));
    }

    /* ── Adding products ──────────────────────────────────────────────── */

    // The quantity for the next product: a whole number from 1 to 9999, as a
    // line's own box takes it, or null. 1.5, 0 and 10000 are refused rather
    // than cut to 1 or 9999 behind the operator's back; an empty box is 1.
    // The box is a text box: a number box drops a typed comma and
    // reads 0,385 as 385.
    function qtyValue() {
        var raw = String(el.qty.value).trim();
        if (raw === '') {
            return 1;
        }
        if (!/^\d{1,4}$/.test(raw) || (parseInt(raw, 10) < 1)) {
            return null;
        }
        return parseInt(raw, 10);
    }

    // Shows why the next product's quantity is refused and puts the cursor
    // in its box; true when it is fine.
    function qtyOk() {
        if (qtyValue() !== null) {
            return true;
        }
        productError(t.qtyInvalid);
        beep();
        el.qty.focus();
        el.qty.select();
        return false;
    }

    function addItem(what, quantity) {
        if ((quantity === null) && !qtyOk()) {
            return;
        }
        if (heldBack()) {
            return;
        }
        newSale();
        productError('');
        what.quantity = quantity || 1;
        el.qty.value = 1;
        send('add_item', what, { announce: true, field: 'product' }).then(function (answer) {
            if (answer && answer.ok && answer.ask_date) {
                askDate(answer.ask_date);
            }
        });
    }

    /* A small combobox: a text box, a listbox under it, arrow keys moving an
       active option that aria-activedescendant points at. Used by the product
       search and the customer search. */
    function combo(input, list, onPick) {
        var items = [];
        var active = -1;

        function paint() {
            list.querySelectorAll('[role="option"]').forEach(function (node, index) {
                var on = (index === active);
                node.classList.toggle('is-active', on);
                node.setAttribute('aria-selected', String(on));
                if (on) {
                    input.setAttribute('aria-activedescendant', node.id);
                    node.scrollIntoView({ block: 'nearest' });
                }
            });
            if (active < 0) {
                input.removeAttribute('aria-activedescendant');
            }
        }

        list.addEventListener('mousedown', function (event) {
            // Keep the focus in the box, or the blur closes the list first.
            event.preventDefault();
        });

        list.addEventListener('click', function (event) {
            var node = event.target.closest('[role="option"]');
            if (!node || node.getAttribute('aria-disabled') === 'true') {
                return;
            }
            onPick(items[Number(node.getAttribute('data-index'))]);
        });

        return {
            show: function (html, data) {
                items = data;
                active = -1;
                list.innerHTML = html;
                list.hidden = false;
                input.setAttribute('aria-expanded', 'true');
                paint();
            },
            close: function () {
                items = [];
                active = -1;
                list.hidden = true;
                list.innerHTML = '';
                input.setAttribute('aria-expanded', 'false');
                input.removeAttribute('aria-activedescendant');
            },
            open: function () {
                return !list.hidden;
            },
            move: function (delta) {
                if (!items.length) {
                    return;
                }
                active = (active < 0)
                    ? ((delta > 0) ? 0 : items.length - 1)
                    : (active + delta + items.length) % items.length;
                paint();
            },
            current: function () {
                return (active > -1) ? items[active] : null;
            }
        };
    }

    var productList = combo(el.product, el.results, function (item) {
        if (!item || !qtyOk()) {
            return;
        }
        el.product.value = '';
        productList.close();
        addItem({ product_id: item.id }, qtyValue());
        el.product.focus();
    });

    var productTimer = null;
    var productTicket = 0;

    // What the list under the product box does for the text typed so far:
    // closed for an empty box, a request for one more letter for a single
    // one (the search needs two; one Chinese, Japanese or Korean letter is
    // a word or a family name), a search otherwise. Enter and the scanner
    // read the box as a barcode whatever this says.
    function productBoxState(q) {
        if (q.length === 0) {
            return 'closed';
        }
        return (window.pgTyping.length(q) < 2) ? 'more' : 'search';
    }

    function searchProducts() {
        var q = el.product.value.trim();
        var ticket = ++productTicket;
        var state = productBoxState(q);

        if (state === 'closed') {
            productList.close();
            return;
        }
        if (state === 'more') {
            productList.show('<div class="pg-sale-res-empty">' + esc(t.typeMore) + '</div>', []);
            return;
        }

        getJson({ request: 'search_products', q: q }).then(function (data) {
            if ((ticket !== productTicket) || (el.product.value.trim() !== q)) {
                return;
            }
            var results = (data && data.results) || [];
            if (!results.length) {
                productList.show('<div class="pg-sale-res-empty">' + esc(t.noProductsEnter) + '</div>', []);
                announce(t.noProductsEnter);
                return;
            }
            var html = results.map(function (p, index) {
                var title = p.short_description || p.name;
                var out = (p.inventory === 1) && (p.backorder !== 1) && (p.inventory_quantity <= 0);
                var sub = (p.name !== title) ? '<span class="font-monospace">' + esc(p.name) + '</span>' : '';
                if (p.refusal) {
                    // A product the counter cannot sell (a gift card): the
                    // reason replaces the stock, and a pick still reaches the
                    // server, which says the same.
                    out = true;
                    sub += (sub ? ' · ' : '') + '<span class="fg-emphasis-danger">' + esc(p.refusal) + '</span>';
                } else if (p.inventory === 1) {
                    sub += (sub ? ' · ' : '') + (out ? '<span class="fg-emphasis-danger">' + esc(t.outOfStock) + '</span>' : esc(fill(t.inStock, [p.inventory_quantity])));
                }
                return '<div class="pg-sale-res" role="option" id="pg_sale_opt_' + index + '" data-index="' + index + '" aria-selected="false"' + (out ? ' aria-disabled="true"' : '') + '>'
                    + '<b>' + esc(title) + '</b><small>' + sub + '</small>'
                    + '<span class="pg-sale-res-price">' + esc(p.price_text) + '<small>' + esc(t.vatIncluded) + '</small></span></div>';
            }).join('');
            productList.show(html, results);
        }).catch(function () {
            if (ticket === productTicket) {
                productList.show('<div class="pg-sale-res-empty">' + esc(t.searchFailed) + '</div>', []);
                announce(t.searchFailed);
            }
        });
    }

    function addFromBox() {
        var code = el.product.value.trim();
        var picked = productList.current();

        // First, or the list covers the reason a quantity is refused.
        clearTimeout(productTimer);
        productTicket++;
        productList.close();

        if ((picked || (code !== '')) && !qtyOk()) {
            return;
        }

        if (picked) {
            el.product.value = '';
            addItem({ product_id: picked.id }, qtyValue());
            return;
        }
        if (code === '') {
            return;
        }
        el.product.value = '';
        addItem({ barcode: code.replace(/\*/g, '-') }, qtyValue());
    }

    el.product.addEventListener('input', function () {
        if (footError !== '') {
            productError('');
        }
        clearTimeout(productTimer);
        productTimer = setTimeout(searchProducts, 250);
    });

    el.product.addEventListener('keydown', function (event) {
        if ((event.key === 'ArrowDown') || (event.key === 'ArrowUp')) {
            if (productList.open()) {
                event.preventDefault();
                productList.move(event.key === 'ArrowDown' ? 1 : -1);
            }
        } else if (isEnter(event)) {
            if (event.ctrlKey || event.metaKey) {
                return;
            }
            event.preventDefault();
            if ((el.product.value.trim() === '') && state.done) {
                newSale();
                return;
            }
            addFromBox();
        } else if (event.key === 'Escape') {
            if (productList.open()) {
                event.stopPropagation();
                productList.close();
            } else if (el.product.value !== '') {
                el.product.value = '';
            }
        }
    });

    el.product.addEventListener('blur', function () {
        setTimeout(productList.close, 120);
    });

    el.add.addEventListener('click', function () {
        addFromBox();
        // A refused quantity keeps the cursor in its own box.
        if (qtyValue() !== null) {
            el.product.focus();
        }
    });

    /* ── The cart ─────────────────────────────────────────────────────── */

    el.rows.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button) {
            return;
        }
        var row = button.closest('tr[data-line]');
        var input = row ? row.querySelector('[data-sale-qty]') : null;
        var current = input ? (parseInt(input.value, 10) || 0) : 0;

        if (button.hasAttribute('data-sale-inc')) {
            send('set_qty', { item_id: button.getAttribute('data-sale-inc'), quantity: current + 1 });
        } else if (button.hasAttribute('data-sale-dec')) {
            send('set_qty', { item_id: button.getAttribute('data-sale-dec'), quantity: Math.max(0, current - 1) });
        } else if (button.hasAttribute('data-sale-rm')) {
            send('set_qty', { item_id: button.getAttribute('data-sale-rm'), quantity: 0 }, { toast: true });
        } else if (button.hasAttribute('data-sale-date')) {
            askDate(button.getAttribute('data-sale-date'));
        }
    });

    // A whole number from 0 (remove the line) to 9999. Anything else (empty,
    // a letter, a minus, 12,50, 99999) puts the box back to its quantity with
    // a warning, never removes the line or cuts the figure.
    function sendQty(input) {
        var value = String(input.value).trim();
        if (!/^\d{1,4}$/.test(value)) {
            input.value = input.defaultValue;
            input.removeAttribute('data-sale-sent');
            toast(t.qtyInvalid, 'warning');
            return;
        }
        send('set_qty', { item_id: input.getAttribute('data-sale-qty'), quantity: value });
    }

    // The quantity one step up or down from the box: from the line's own
    // quantity while the box holds no whole number (emptied to type, a
    // letter), so a stray Arrow Down never reads it as 0 and removes the line.
    function qtyStep(input, delta) {
        var value = String(input.value).trim();
        var base = /^\d{1,4}$/.test(value) ? parseInt(value, 10) : (parseInt(input.defaultValue, 10) || 0);
        return Math.max(0, base + delta);
    }

    // The next product's quantity one step up or down, from 1 to 9999.
    function nextQtyStep(delta) {
        return Math.min(9999, Math.max(1, qtyStep(el.qty, delta)));
    }

    el.qty.addEventListener('keydown', function (event) {
        if ((event.key === 'ArrowUp') || (event.key === 'ArrowDown')) {
            event.preventDefault();
            el.qty.value = nextQtyStep((event.key === 'ArrowUp') ? 1 : -1);
        }
    });

    el.rows.addEventListener('change', function (event) {
        var input = event.target.closest('[data-sale-qty]');
        // Enter already sent this value.
        if (!input || (input.getAttribute('data-sale-sent') === input.value)) {
            return;
        }
        sendQty(input);
    });

    el.rows.addEventListener('keydown', function (event) {
        var input = event.target.closest('[data-sale-qty]');
        if (!input) {
            return;
        }
        if (isEnter(event)) {
            // Send the typed quantity and keep the focus here; the answer's
            // redraw focuses the fresh box (restoreFocus).
            event.preventDefault();
            if (input.value !== input.defaultValue) {
                input.setAttribute('data-sale-sent', input.value);
                sendQty(input);
            }
        } else if ((event.key === 'ArrowUp') || (event.key === 'ArrowDown')) {
            event.preventDefault();
            send('set_qty', { item_id: input.getAttribute('data-sale-qty'), quantity: qtyStep(input, (event.key === 'ArrowUp') ? 1 : -1) });
        }
    });

    /* ── The customer ─────────────────────────────────────────────────── */

    var customerList = null;
    var customerTimer = null;
    var customerTicket = 0;
    var customerQuery = '';

    function openPicker() {
        if (state.picker) {
            byId('pg_sale_cust_q').focus();
            return;
        }
        state.picker = true;
        el.customer.innerHTML =
            '<div class="pg-sale-ig pg-sale-ig-sm form-control">'
            + '<span class="pg-sale-ig-icon" aria-hidden="true"><i class="bi bi-person"></i></span>'
            + '<input type="text" id="pg_sale_cust_q" autocomplete="off" spellcheck="false" role="combobox" aria-expanded="false" aria-controls="pg_sale_cust_results" aria-autocomplete="list" aria-labelledby="pg_sale_customer_label" placeholder="' + esc(t.customerPlaceholder) + '">'
            + '<button type="button" class="btn btn-sm btn-text theme-secondary no-submit" data-sale-cust="cancel" aria-label="' + esc(t.cancel) + '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>'
            + '</div>'
            + '<div class="pg-sale-results" id="pg_sale_cust_results" role="listbox" hidden></div>';

        var input = byId('pg_sale_cust_q');
        customerList = combo(input, byId('pg_sale_cust_results'), pickCustomer);

        input.addEventListener('input', function () {
            clearTimeout(customerTimer);
            customerTimer = setTimeout(searchCustomers, 250);
        });
        input.addEventListener('keydown', function (event) {
            if ((event.key === 'ArrowDown') || (event.key === 'ArrowUp')) {
                event.preventDefault();
                customerList.move(event.key === 'ArrowDown' ? 1 : -1);
            } else if (isEnter(event)) {
                event.preventDefault();
                var picked = customerList.current();
                if (picked) {
                    pickCustomer(picked);
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                closePicker();
                el.product.focus();
            }
        });
        input.focus();
    }

    function closePicker() {
        if (!state.picker) {
            return;
        }
        state.picker = false;
        customerTicket++;
        clearTimeout(customerTimer);
        el.customer.innerHTML = state.customerHtml;
    }

    function searchCustomers() {
        var input = byId('pg_sale_cust_q');
        if (!input) {
            return;
        }
        var q = input.value.trim();
        var ticket = ++customerTicket;
        customerQuery = q;

        if (window.pgTyping.length(q) < 2) {
            if (cfg.canErp && (q.length > 0)) {
                showCustomers([], q, null);
            } else {
                customerList.close();
            }
            return;
        }

        getJson({ request: 'search_customers', q: q }).then(function (data) {
            if (ticket === customerTicket) {
                showCustomers((data && data.results) || [], q, data && data.number);
            }
        }).catch(function () {
            if (ticket === customerTicket) {
                customerList.show('<div class="pg-sale-res-empty">' + esc(t.searchFailed) + '</div>', []);
                announce(t.searchFailed);
            }
        });
    }

    // number: whether an account already has the text typed as its tax number
    // (local_sale_number_held()), and what to do when it is not in the list.
    function showCustomers(results, q, number) {
        number = number || { held: false, note: '' };
        var items = results.slice();
        var html = results.map(function (c, index) {
            return '<div class="pg-sale-res" role="option" id="pg_sale_copt_' + index + '" data-index="' + index + '" aria-selected="false">'
                + '<b><i class="bi ' + (c.kind === 'account' ? 'bi-journal-text' : 'bi-person') + ' me-3" aria-hidden="true"></i>' + esc(c.label) + '</b>'
                + (c.sub ? '<small>' + esc(c.sub) + '</small>' : '') + '</div>';
        }).join('');

        // A plain line in the list is not an option, so it is read out.
        if (number.note) {
            html += '<div class="pg-sale-res-empty text-break">' + esc(number.note) + '</div>';
            announce(number.note);
        } else if (!results.length) {
            html = '<div class="pg-sale-res-empty">' + esc(t.noCustomers) + '</div>';
            announce(t.noCustomers);
        }

        // Somebody the shop has not met yet: a new account from the name typed.
        // A second account of a tax number would be refused.
        if (cfg.canErp && el.accountModal && !number.held) {
            var index = items.length;
            items.push({ kind: 'new' });
            html += '<div class="pg-sale-res pg-sale-res-new" role="option" id="pg_sale_copt_' + index + '" data-index="' + index + '" aria-selected="false">'
                + '<b><i class="bi bi-person-plus me-3" aria-hidden="true"></i>' + esc(q ? fill(t.newAccount, [q]) : t.newAccountEmpty) + '</b></div>';
        }

        customerList.show(html, items);
    }

    function pickCustomer(item) {
        if (!item) {
            return;
        }
        if (item.kind === 'new') {
            openAccountModal(customerQuery);
            return;
        }
        state.picker = false;
        el.customer.innerHTML = state.customerHtml;
        send('set_customer', { contact_id: item.contact_id, account_id: item.account_id }, { toast: true });
        el.product.focus();
    }

    el.customer.addEventListener('click', function (event) {
        var separate = event.target.closest('[data-sale-separate]');
        if (separate) {
            send('set_separate', { separate: separate.getAttribute('data-sale-separate') }, { toast: true });
            return;
        }
        var button = event.target.closest('[data-sale-cust]');
        if (!button) {
            return;
        }
        var what = button.getAttribute('data-sale-cust');
        if (what === 'change') {
            openPicker();
        } else if (what === 'cancel') {
            closePicker();
            el.product.focus();
        } else if (what === 'clear') {
            send('clear_customer', {}, { toast: true });
        }
    });

    if (el.taxExempt) {
        el.taxExempt.addEventListener('change', function (event) {
            if (event.target.hasAttribute('data-sale-exempt')) {
                newSale();
                send('set_tax_exempt', { tax_exempt: event.target.checked ? 1 : 0 }, { announce: true });
            }
        });
    }

    /* ── Quick account ────────────────────────────────────────────────── */

    function openAccountModal(name) {
        if (!el.accountModal || !window.pgUI) {
            return;
        }
        var form = el.accountForm;
        form.reset();
        form.querySelectorAll('.is-invalid').forEach(function (node) {
            node.classList.remove('is-invalid');
        });
        form.elements.title.value = name || '';
        pgUI.dialog.show(el.accountModal);
    }

    if (el.accountModal) {
        pgUI.dialog.on(el.accountModal, 'shown', function () {
            el.accountForm.elements.title.focus();
        });

        el.accountForm.addEventListener('submit', function (event) {
            event.preventDefault();
            var form = el.accountForm;
            var go = byId('pg_sale_account_go');
            form.querySelectorAll('.is-invalid').forEach(function (node) {
                node.classList.remove('is-invalid');
            });
            go.disabled = true;

            send('quick_account', {
                title: form.elements.title.value,
                is_person: form.querySelector('input[name="is_person"]:checked').value,
                phone: form.elements.phone.value,
                email: form.elements.email.value,
                tax_number: form.elements.tax_number.value
            }, { quiet: true }).then(function (answer) {
                go.disabled = false;
                if (!answer) {
                    return;
                }
                if (answer.ok) {
                    state.picker = false;
                    el.customer.innerHTML = state.customerHtml;
                    toast(answer.message, 'success');
                    // The product field takes the focus once the window has
                    // closed: until then the page under it is inert.
                    pgUI.dialog.hide(el.accountModal).then(function () { el.product.focus(); });
                    return;
                }
                var errors = answer.field_errors || {};
                var first = null;
                Object.keys(errors).forEach(function (field) {
                    var input = form.elements[field];
                    var feedback = form.querySelector('[data-sale-error="' + field + '"]');
                    if (input) {
                        input.classList.add('is-invalid');
                        first = first || input;
                    }
                    if (feedback) {
                        feedback.textContent = errors[field];
                    }
                });
                if (first) {
                    first.focus();
                } else {
                    toast(answer.message, 'danger');
                }
            });
        });
    }

    /* ── The account drawer (the ERP's own, from get_erp_drawer.php) ──── */

    // Each opening counts, so the answer for an earlier customer's account
    // never lands in the drawer of the one opened now.
    var ledgerOpened = 0;

    root.addEventListener('click', function (event) {
        var button = event.target.closest('[data-sale-ledger]');
        var panel = byId('erp_drawer');
        if (!button || !panel || !window.pgUI) {
            return;
        }
        var title = byId('erp_drawer_title');
        var body = byId('erp_drawer_body');
        var open = byId('erp_drawer_open');
        var ticket = ++ledgerOpened;
        // Named by its title while the account loads (see erp_lists.js).
        title.textContent = t.loading;
        panel.setAttribute('aria-busy', 'true');
        open.classList.add('d-none');
        body.innerHTML = '<div class="d-flex justify-content-center py-12"><span class="spinner-border fg-secondary" style="font-size:2rem" role="status"><span class="visually-hidden"></span></span></div>';
        body.querySelector('.visually-hidden').textContent = t.loading;
        pgUI.drawer.show(panel);

        fetch(cfg.drawerUrl + '?type=account&id=' + encodeURIComponent(button.getAttribute('data-sale-ledger')), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            return response.json();
        }).then(function (data) {
            if (ticket !== ledgerOpened) {
                return;
            }
            panel.removeAttribute('aria-busy');
            if (!data || data.error || !data.html) {
                throw new Error('drawer');
            }
            title.textContent = data.title || '';
            open.setAttribute('href', data.url);
            open.classList.remove('d-none');
            body.innerHTML = data.html;
        }).catch(function () {
            if (ticket !== ledgerOpened) {
                return;
            }
            panel.removeAttribute('aria-busy');
            body.innerHTML = '<div class="alert theme-warning mb-0"></div>';
            body.firstChild.textContent = t.loadFailed;
        });
    });

    /* ── Payment controls ─────────────────────────────────────────────── */

    if (payBody) {
        payBody.addEventListener('click', function (event) {
            var method = event.target.closest('[data-sale-method]');
            if (method) {
                setMethod(method.getAttribute('data-sale-method'), true);
                return;
            }
            if (event.target.closest('[data-sale-extra-show]')) {
                event.target.closest('[data-sale-extra-show]').hidden = true;
                el.extra.hidden = false;
                el.extra.focus();
                return;
            }
            var chip = event.target.closest('[data-sale-recv]');
            if (chip) {
                var cents = Number(chip.getAttribute('data-sale-recv'));
                el.received.value = amountText(cents).split(thousandsMark).join('');
                refreshChange();
            }
        });
    }

    if (el.extra) {
        el.extra.addEventListener('change', function () {
            if (el.extra.value) {
                setMethod(el.extra.value, true);
            }
        });
    }

    if (el.till) {
        el.till.addEventListener('change', function () {
            state.tillTouched = true;
            refreshSavebar();
        });
    }

    if (el.received) {
        el.received.addEventListener('input', refreshChange);
        el.received.addEventListener('change', function () {
            showWholeAmount(el.received);
        });
        el.received.addEventListener('keydown', function (event) {
            if (isEnter(event)) {
                event.preventDefault();
                complete();
            }
        });
    }

    /* ── Completing the sale ──────────────────────────────────────────── */

    // How much the cash received falls short of the total, in cents; 0 when
    // the box is empty (the whole total taken) or covers it. The server
    // refuses the same (local_sale_cash_short()): the exact total is enough
    // where the rounded one is more.
    function cashShort() {
        if ((state.method !== 'cash') || !el.received) {
            return 0;
        }
        var received = parseAmount(el.received.value);
        return (received > 0) ? Math.max(0, Math.min(state.total, cashOf(state.total)) - received) : 0;
    }

    // The payment as the server is told it. With nothing to pay, what was
    // typed before the total became 0 stays out: a split without an amount
    // is refused, and cash received would be told as change due.
    function paymentSent(sale, received, parts) {
        var nothing = nothingToPay(sale);
        var method = (nothing && (sale.method === 'split')) ? 'cash' : sale.method;
        return {
            method: method,
            received: nothing ? 0 : received,
            parts: (method === 'split') ? JSON.stringify(parts) : ''
        };
    }

    function complete() {
        if (state.done || state.completing || ((state.count === 0) && (state.pending === 0))) {
            return;
        }
        var missing = cashShort();
        if (missing > 0) {
            toast(fill(t.cashShort, [money(missing)]), 'warning');
            beep();
            el.received.focus();
            el.received.select();
            return;
        }
        state.completing = true;
        refreshButtons();
        var payment = paymentSent(state, el.received ? parseAmount(el.received.value) : 0, splitParts());

        send('complete', {
            pay_method: payment.method,
            pay_till: el.till ? el.till.value : 0,
            received: payment.received,
            pay_parts: payment.parts,
            credit_seen: state.creditKey,
            limit_seen: state.limitKey
        }).then(function () {
            state.completing = false;
            refreshButtons();
        });
    }

    if (el.complete) {
        el.complete.addEventListener('click', complete);
    }
    if (el.barGo) {
        el.barGo.addEventListener('click', complete);
    }

    el.done.addEventListener('click', function (event) {
        if (event.target.closest('[data-sale-new]')) {
            newSale();
        }
    });

    // Issue a missing invoice: the retry on the done card, and the button on
    // a recent sale that has none.
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-sale-invoice]');
        if (!button) {
            return;
        }
        button.disabled = true;
        send('issue_invoice', { order_id: button.getAttribute('data-sale-invoice') }, { toast: true }).then(function (answer) {
            if (answer && answer.ok && el.done.contains(button)) {
                var note = document.createElement('span');
                note.className = 'badge theme-success align-self-center';
                note.textContent = answer.message;
                button.replaceWith(note);
            } else {
                button.disabled = false;
            }
        });
    });

    /* ── Toolbar ──────────────────────────────────────────────────────── */

    function setMode(mode) {
        if ((mode === 'belge') && !cfg.canErp) {
            mode = 'kasa';
        }
        root.setAttribute('data-mode', mode);
        root.querySelectorAll('[data-sale-mode]').forEach(function (button) {
            var on = (button.getAttribute('data-sale-mode') === mode);
            button.classList.toggle('active', on);
            button.setAttribute('aria-pressed', String(on));
        });
    }

    root.querySelectorAll('[data-sale-mode]').forEach(function (button) {
        button.addEventListener('click', function () {
            var mode = button.getAttribute('data-sale-mode');
            setMode(mode);
            remember('pg_sale_mode', mode);
        });
    });

    if (el.clearBtn) {
        el.clearBtn.addEventListener('click', function () {
            pgUI.dialog.show(byId('pg_sale_clear'));
        });
        byId('pg_sale_clear_go').addEventListener('click', function () {
            send('clear_cart', {}, { toast: true });
            // As above: the focus goes back to the product field once the
            // window has closed, or it lands on the Clear button again.
            pgUI.dialog.hide(byId('pg_sale_clear')).then(function () { el.product.focus(); });
        });
    }

    /* ── The date of a ticket ─────────────────────────────────────────────
       A ticket's line has no date until one is picked here, among the dates
       with places left (pg_counter_event_window()). */

    var date = {
        window: byId('pg_sale_date'),
        body: byId('pg_sale_date_body'),
        error: byId('pg_sale_date_error'),
        go: byId('pg_sale_date_go'),
        line: 0,
        asked: 0
    };

    function dateError(message) {
        date.error.textContent = message || '';
        date.error.hidden = !message;
    }

    function pickedDate() {
        return date.body.querySelector('[data-tm-date]:checked');
    }

    function loadDates(from, limit) {
        var number = ++date.asked;

        date.go.disabled = true;
        getJson({ request: 'event_dates', item_id: date.line, from: from || '', limit: limit || '' }).then(function (answer) {
            if (number !== date.asked) {
                return;
            }
            date.body.innerHTML = answer.html || '';
            dateError(answer.ok ? '' : answer.message);
            if (window.pgFields) {
                window.pgFields.init(date.body);
            }
        }).catch(function () {
            if (number === date.asked) {
                dateError(t.offline);
            }
        });
    }

    function askDate(line) {
        date.line = line;
        date.body.textContent = '';
        dateError('');
        pgUI.dialog.show(date.window);
        loadDates();
    }

    if (date.window) {
        // The next scan goes to the product box, whichever way it closed.
        pgUI.dialog.on(date.window, 'hidden', function () { el.product.focus(); });
        date.body.addEventListener('change', function (event) {
            if (event.target.id === 'pg_sale_date_from') {
                loadDates(event.target.value);
            } else if (event.target.matches('[data-tm-date]')) {
                date.go.disabled = false;
            }
        });
        date.body.addEventListener('click', function (event) {
            var later = event.target.closest('[data-tm-limit]');
            if (later) {
                loadDates(byId('pg_sale_date_from').value, later.getAttribute('data-tm-limit'));
            }
        });
        date.go.addEventListener('click', function () {
            var picked = pickedDate();
            if (!picked) {
                return;
            }
            date.go.disabled = true;
            send('set_date', { item_id: date.line, event_date: picked.value }, { quiet: true }).then(function (answer) {
                date.go.disabled = false;
                if (answer && answer.ok) {
                    pgUI.dialog.hide(date.window);
                } else {
                    dateError(answer ? answer.message : t.offline);
                }
            });
        });
    }

    /* ── The pasted list ──────────────────────────────────────────────────
       The server reads the list back (pg_counter_list_check()); only what was
       read back can be added, so a change of the text asks for a new
       reading. */

    var list = {
        window: byId('pg_sale_list'),
        text: byId('pg_sale_list_text'),
        result: byId('pg_sale_list_result'),
        check: byId('pg_sale_list_check'),
        add: byId('pg_sale_list_add'),
        key: ''
    };

    function showList(answer) {
        list.result.innerHTML = answer ? answer.html : '';
        list.key = answer ? answer.key : '';
        list.add.hidden = (list.key === '');
        list.check.hidden = !list.add.hidden;
    }

    function sendList(action) {
        // The text stays in the window, which opens again from its button.
        if ((action === 'add_list') && heldBack()) {
            pgUI.dialog.hide(list.window);
            return;
        }

        list.check.disabled = true;
        list.add.disabled = true;
        list.text.readOnly = true;

        send(action, { list: list.text.value, list_key: list.key }, { quiet: true }).then(function (answer) {
            list.check.disabled = false;
            list.add.disabled = false;
            list.text.readOnly = false;

            if (!answer || !answer.list) {
                pgUI.dialog.hide(list.window);
                if (answer && answer.message) {
                    toast(answer.message, 'danger');
                }
                return;
            }
            if (action === 'add_list') {
                list.text.value = answer.list.rest;
                if (answer.message) {
                    toast(answer.message, answer.ok ? 'success' : 'warning');
                }
                if (answer.notice) {
                    toast(answer.notice, (answer.level === 'warning') ? 'warning' : 'info');
                }
                if (answer.list.rest === '') {
                    showList(null);
                    pgUI.dialog.hide(list.window).then(function () { el.product.focus(); });
                    return;
                }
            }
            showList(answer.list);
            list.result.focus();
        });
    }

    if (list.window) {
        byId('pg_sale_list_btn').addEventListener('click', function () {
            pgUI.dialog.show(list.window);
        });
        pgUI.dialog.on(list.window, 'shown', function () { list.text.focus(); });
        list.text.addEventListener('input', function () { showList(null); });
        list.check.addEventListener('click', function () { sendList('read_list'); });
        list.add.addEventListener('click', function () { sendList('add_list'); });
    }

    document.querySelectorAll('[data-sale-keys]').forEach(function (button) {
        button.addEventListener('click', function () {
            pgUI.dialog.show(byId('pg_sale_keys'));
        });
    });

    document.querySelectorAll('[data-sale-sound]').forEach(function (button) {
        button.addEventListener('click', function (event) {
            event.preventDefault();
            state.sound = !state.sound;
            remember('pg_sale_sound', state.sound ? '1' : '0');
            el.soundTick.style.visibility = state.sound ? 'visible' : 'hidden';
        });
    });

    if (el.recent && window.pgUI) {
        el.recentBtn.addEventListener('click', function () {
            pgUI.drawer.show(el.recent);
        });
        pgUI.drawer.on(el.recent, 'show', function () {
            document.body.classList.add('pg-side-panel-open');
            el.recentBody.innerHTML = '<div class="d-flex justify-content-center py-12"><span class="spinner-border fg-secondary" style="font-size:2rem" role="status"><span class="visually-hidden"></span></span></div>';
            el.recentBody.querySelector('.visually-hidden').textContent = t.loading;
            getJson({ request: 'recent' }).then(function (data) {
                el.recentBody.innerHTML = (data && data.html) ? data.html : '';
            }).catch(function () {
                el.recentBody.innerHTML = '<div class="alert theme-warning m-5"></div>';
                el.recentBody.firstChild.textContent = t.loadFailed;
            });
        });
        pgUI.drawer.on(el.recent, 'hidden', function () {
            document.body.classList.remove('pg-side-panel-open');
        });
    }

    /* ── Keyboard ─────────────────────────────────────────────────────── */

    document.addEventListener('keydown', function (event) {
        if (pgUI.anyOpen('dialog')) {
            return;
        }
        if (event.key === 'F2') {
            event.preventDefault();
            el.product.focus();
            el.product.select();
        } else if (event.key === 'F4') {
            event.preventDefault();
            openPicker();
        } else if ((event.key === 'F9') || (isEnter(event) && (event.ctrlKey || event.metaKey))) {
            event.preventDefault();
            complete();
        } else if ((event.key === 'Escape') && state.picker) {
            closePicker();
        }
    });

    // Another tab (or a sale completed elsewhere) may have changed the cart
    // while this one was hidden.
    document.addEventListener('visibilitychange', function () {
        if ((document.visibilityState === 'visible') && (state.pending === 0) && !state.completing && !state.picker) {
            refresh();
        }
    });

    /* ── The barcode scanner ──────────────────────────────────────────────
       A scanner types fast and ends with Enter. With the product box focused
       its own Enter handles the code; anywhere else on the page the detector
       below catches it, so the operator never has to click the box first. */

    /*
     * jQuery Scanner Detection
     * Copyright (c) 2013 Julien Maurel — MIT License
     * https://github.com/julien-maurel/jQuery-Scanner-Detection
     * Version: 1.2.1
     */
    !function(e){e.fn.scannerDetection=function(n){if("string"==typeof n)return this.each(function(){this.scannerDetectionTest(n)}),this;if(!1===n)return this.each(function(){this.scannerDetectionOff()}),this;var t={onComplete:!1,onError:!1,onReceive:!1,onKeyDetect:!1,timeBeforeScanTest:200,avgTimeByChar:30,minLength:2,endChar:[9,13],startChar:[],ignoreIfFocusOn:!1,scanButtonKeyCode:!0,scanButtonLongPressThreshold:3,onScanButtonLongPressed:!1,stopPropagation:!1,preventDefault:!1};return"function"==typeof n&&(n={onComplete:n}),n="object"!=typeof n?e.extend({},t):e.extend({},t,n),this.each(function(){var t=this,o=e(t),r=0,i=0,c="",s=!1,a=!1,f=0,u=function(){r=0,c="",f=0};t.scannerDetectionOff=function(){o.unbind("keydown.scannerDetection"),o.unbind("keypress.scannerDetection")},t.isFocusOnIgnoredElement=function(){if(!n.ignoreIfFocusOn)return!1;if("string"==typeof n.ignoreIfFocusOn)return e(":focus").is(n.ignoreIfFocusOn);if("object"==typeof n.ignoreIfFocusOn&&n.ignoreIfFocusOn.length)for(var t=e(":focus"),o=0;o<n.ignoreIfFocusOn.length;o++)if(t.is(n.ignoreIfFocusOn[o]))return!0;return!1},t.scannerDetectionTest=function(e){return e&&(r=i=0,c=e),f||(f=1),c.length>=n.minLength&&i-r<c.length*n.avgTimeByChar?(n.onScanButtonLongPressed&&f>n.scanButtonLongPressThreshold?n.onScanButtonLongPressed.call(t,c,f):n.onComplete&&n.onComplete.call(t,c,f),o.trigger("scannerDetectionComplete",{string:c}),u(),!0):(n.onError&&n.onError.call(t,c),o.trigger("scannerDetectionError",{string:c}),u(),!1)},o.data("scannerDetection",{options:n}).unbind(".scannerDetection").bind("keydown.scannerDetection",function(e){if(!1!==n.scanButtonKeyCode&&e.which==n.scanButtonKeyCode)f++,e.preventDefault(),e.stopImmediatePropagation();else if(r&&-1!==n.endChar.indexOf(e.which)||!r&&-1!==n.startChar.indexOf(e.which)){var i=jQuery.Event("keypress",e);i.type="keypress.scannerDetection",o.triggerHandler(i),e.preventDefault(),e.stopImmediatePropagation()}n.onKeyDetect&&n.onKeyDetect.call(t,e),o.trigger("scannerDetectionKeyDetect",{evt:e})}).bind("keypress.scannerDetection",function(e){this.isFocusOnIgnoredElement()||(n.stopPropagation&&e.stopImmediatePropagation(),n.preventDefault&&e.preventDefault(),r&&-1!==n.endChar.indexOf(e.which)?(e.preventDefault(),e.stopImmediatePropagation(),s=!0):r||-1===n.startChar.indexOf(e.which)?(void 0!==e.which&&(c+=String.fromCharCode(e.which)),s=!1):(e.preventDefault(),e.stopImmediatePropagation(),s=!1),r||(r=Date.now()),i=Date.now(),a&&clearTimeout(a),s?(t.scannerDetectionTest(),a=!1):a=setTimeout(t.scannerDetectionTest,n.timeBeforeScanTest),n.onReceive&&n.onReceive.call(t,e),o.trigger("scannerDetectionReceive",{evt:e}))})}),this}}(jQuery);

    if (window.jQuery && jQuery.fn.scannerDetection) {
        jQuery(document).scannerDetection({
            timeBeforeScanTest: 200,
            avgTimeByChar: 100,
            ignoreIfFocusOn: 'input, textarea, select, [contenteditable="true"], [contenteditable=""]',
            onComplete: function (code) {
                // A code made only of blanks (Space or Enter pressed twice on
                // a focused button) is not a scan.
                if (pgUI.anyOpen('dialog') || String(code).trim() === '') {
                    return;
                }
                var dot = el.foot.querySelector('.pg-sale-dot');
                if (dot) {
                    dot.classList.remove('is-pulse');
                    void dot.offsetWidth;
                    dot.classList.add('is-pulse');
                }
                addItem({ barcode: String(code).replace(/\*/g, '-') }, qtyValue());
            }
        });
    }

    /* ── First paint ──────────────────────────────────────────────────── */

    setMode(root.getAttribute('data-mode') || cfg.defaultMode);
    el.soundTick.style.visibility = state.sound ? 'visible' : 'hidden';
    resetSplit();
    renderCredit(cfg.credit);
    renderLimit(cfg.limit);
    setMethod(state.method, false);
    renderFoot();
    refreshButtons();
    refreshChange();
    refreshSavebar();
    el.product.focus();
})();
