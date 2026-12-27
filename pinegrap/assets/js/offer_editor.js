/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/*
 * Offer editor (edit_offer.php).
 *
 * One state object holds the offer, its condition rows and its result rows.
 * Every change re-renders the rows, the summary strip and the save button;
 * Save posts the whole state as JSON to api.php (action "offer_editor",
 * type "offer_save") and edit_offer_f.php writes the tables. The condition
 * and result type lists here mirror _pg_offer_condition_types() and
 * _pg_offer_action_types() in that file: a type missing on either side can
 * be neither added nor saved.
 *
 * Amounts travel as integer cents; the inputs show and accept decimals.
 * Dates travel as Y-m-d; the inputs show the site's date format.
 */
(function () {
    'use strict';

    var dataEl = document.getElementById('pg-offer-editor-data');
    var root = document.getElementById('pg-offer-editor');
    if (!dataEl || !root) {
        return;
    }
    var D = JSON.parse(dataEl.textContent);
    var L = D.labels;
    var S = D.state;
    var C = D.context;
    // The products the offer names; a search adds what it found.
    var PRODUCTS = D.products;
    var METHODS = D.shipping_methods;
    var GROUPS = D.product_groups || [];
    var CONTACT_GROUPS = D.contact_groups || [];
    var CONDITION_TYPES = D.condition_types;
    var ACTION_TYPES = D.action_types;
    var isNew = (S.offer.id <= 0);
    var templateChosen = false;
    // The template card opened again from "Start from another template",
    // and the template chosen last (focus goes back to it).
    var quickOpen = false;
    var lastTemplate = '';
    var dirty = false;
    var serverErrors = {};

    // ── helpers ──────────────────────────────────────────────────────────
    function $(sel, ctx) { return (ctx || root).querySelector(sel); }
    function $$(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
    function esc(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    // A toggle button kept by renderOptions(): .active fills it, aria-pressed
    // tells a screen reader the same.
    function pressed(button, on) {
        button.classList.toggle('active', on);
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
    }
    function fmt(template, vars) {
        return String(template).replace(/\{var(?::(\d+))?\}/g, function (m, n) {
            var i = n ? parseInt(n, 10) - 1 : 0;
            return (vars[i] === undefined || vars[i] === null) ? '' : String(vars[i]);
        });
    }
    // Cents to the site's money format (prepare_amount(): symbol and
    // separators as the panel's language writes them, two decimals; none for
    // a whole amount in a currency without a smaller unit, and a third that
    // is always 0 in one counted in thousandths).
    function money(cents) {
        var n = (parseInt(cents, 10) || 0) / 100;
        var neg = n < 0; if (neg) { n = -n; }
        var seps = C.money_separators || { decimal: '.', thousands: ',' };
        var parts = n.toFixed(((C.money_decimals === 0) && (n % 1 === 0)) ? 0 : 2).split('.');
        parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, seps.thousands);
        if (C.money_decimals === 3) { parts[1] += '0'; }
        return window.pgMoneyPlaced(C.money_sign, parts.join(seps.decimal), C.currency, '', neg);
    }
    // An amount for an input box: the site's decimal separator, no grouping,
    // no ".00" tail.
    function centsToInput(cents) {
        var n = (parseInt(cents, 10) || 0);
        var seps = C.money_separators || { decimal: '.', thousands: ',' };
        return n ? (n / 100).toFixed(2).replace(/\.00$/, '').replace('.', seps.decimal) : '';
    }
    // A typed amount → cents, read as the server reads one
    // (pg_typed_amount.js).
    function inputToCents(text) {
        var amount = window.pgTypedAmount(text, C.money_separators) || 0;
        // A third decimal goes to the server as part of a cent, which refuses
        // it by name; rounding it here would save another amount.
        return (C.money_decimals === 3) ? Math.round(amount * 1000) / 10 : Math.round(amount * 100);
    }
    // A typed count, 0 for an empty or unreadable box. "1.500" is 1500 where
    // the site groups thousands with a point; a fraction is kept so that
    // wholeError() can refuse it, never cut to 1.
    function count(text) {
        return window.pgTypedAmount(text, C.money_separators) || 0;
    }
    function wholeError(n) {
        return isWhole(n || 0) ? '' : L.numberWhole;
    }
    // The percentage as typed: a fraction is kept so that it can be refused
    // (the columns are whole), never rounded up into a larger discount.
    function pct(text) {
        var n = parseFloat(String(text || '').replace(',', '.'));
        return isNaN(n) ? 0 : n;
    }
    function isWhole(n) { return Math.floor(n) === n; }
    // The largest amount (minor units) or count a field takes; edit_offer_f.php
    // holds the same bound (PG_OFFER_MAX_NUMBER).
    var MAX_NUMBER = 2147483647;
    // An empty amount box shows zero in the site's own decimal separator, a
    // bare one in a currency without a smaller unit.
    function decimalPlaceholder() { return (C.money_decimals === 0) ? '0' : '0' + (C.money_separators || { decimal: '.' }).decimal + ((C.money_decimals === 3) ? '000' : '00'); }
    function amountMax() { return fmt(L.amountMax, [money(MAX_NUMBER)]); }
    function numberMax() { return fmt(L.numberMax, [MAX_NUMBER]); }
    function productLabel(id) {
        for (var i = 0; i < PRODUCTS.length; i++) {
            if (PRODUCTS[i].id == id) { return PRODUCTS[i].label; }
        }
        return '';
    }
    // full: the path ("Shop › Chairs"), for the picker. Short name
    // everywhere else, or a condition naming five groups fills the row.
    function groupLabel(id, full) {
        for (var i = 0; i < GROUPS.length; i++) {
            if (GROUPS[i].id == id) { return full ? GROUPS[i].label : GROUPS[i].name; }
        }
        return '';
    }
    function contactGroupLabel(id) {
        for (var i = 0; i < CONTACT_GROUPS.length; i++) {
            if (CONTACT_GROUPS[i].id == id) { return CONTACT_GROUPS[i].name; }
        }
        return '';
    }
    function methodName(id) {
        for (var i = 0; i < METHODS.length; i++) {
            if (METHODS[i].id == id) { return METHODS[i].name; }
        }
        return '';
    }
    // Chip label: a switched-off method stays listed but is marked, since
    // checkout never offers it.
    function methodLabel(id) {
        for (var i = 0; i < METHODS.length; i++) {
            if (METHODS[i].id == id) { return METHODS[i].name + (METHODS[i].enabled ? '' : ' [' + L.disabledMethod + ']'); }
        }
        return '';
    }
    // Y-m-d ↔ the site's display format (d/m/yyyy or m/d/yyyy).
    function isoToDisplay(iso) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
        if (!m) { return ''; }
        var d = String(parseInt(m[3], 10)), mo = String(parseInt(m[2], 10));
        return (C.date_format === 'month_day' ? (mo + '/' + d) : (d + '/' + mo)) + '/' + m[1];
    }
    function displayToIso(text) {
        var p = String(text || '').split(/[\/\-.]/);
        if (p.length !== 3) { return ''; }
        var d, mo, y = p[2];
        if (C.date_format === 'month_day') { mo = p[0]; d = p[1]; } else { d = p[0]; mo = p[1]; }
        if (!/^\d{4}$/.test(y) || !/^\d{1,2}$/.test(d) || !/^\d{1,2}$/.test(mo)) { return ''; }
        // A day the month does not have (31/2, 0/5, 1/13) is no date: the
        // server's checkdate() refuses it, so it is not passed on as one.
        var probe = new Date(Date.UTC(+y, +mo - 1, +d));
        if (probe.getUTCFullYear() !== +y || probe.getUTCMonth() !== +mo - 1 || probe.getUTCDate() !== +d) { return ''; }
        return y + '-' + ('0' + mo).slice(-2) + '-' + ('0' + d).slice(-2);
    }
    function icon(name) { return '<i class="bi ' + name + '" aria-hidden="true"></i>'; }
    // Bootstrap's display utilities beat the hidden attribute on anything that
    // also carries d-flex or a grid class, so visibility is toggled with
    // d-none throughout.
    function show(el, on) { if (el) { el.classList.toggle('d-none', !on); } }
    // One row of a section: the type on the left, its fields in grid columns,
    // the remove button pushed right, a note and the error under all of it.
    function rowHtml(kind, index, type, columns, err, removeAction, removeTitle, note) {
        return '<div class="list-group-item' + (err ? ' bg-subtle-danger' : '') + '" data-row="' + kind + '" data-index="' + index + '">' +
            '<div class="row g-3 align-items-center">' +
            '<div class="col-12 md:col-auto d-flex align-items-center gap-3">' + icon(type.icon) + '<span class="fw-medium">' + esc(type.label) + '</span></div>' +
            columns +
            '<div class="col-auto ms-auto"><button type="button" class="btn btn-sm btn-text theme-secondary" data-on="' + removeAction + '" data-index="' + index + '" title="' + esc(removeTitle) + '">' + icon('bi-x-lg') + '</button></div>' +
            (note || '') +
            '<div class="col-12 small fg-emphasis-danger' + (err ? '' : ' d-none') + '" data-error>' + esc(err) + '</div>' +
            '</div></div>';
    }
    function tagHtml(label, action, index, id, variant) {
        return '<span class="badge rounded-pill theme-' + variant + ' d-inline-flex align-items-center gap-1 fw-normal max-w-100 text-wrap text-break text-start">' + esc(label) +
            '<a href="#" class="fg-reset text-decoration-none" data-on="' + action + '" data-index="' + index + '" data-id="' + id + '" title="' + esc(L.remove) + '" aria-label="' + esc(L.remove + ': ' + label) + '"><span aria-hidden="true">&times;</span></a></span>';
    }

    // ── condition rows ───────────────────────────────────────────────────
    // What the server refused on save, keyed by the row ("actions.2.value").
    // It is only shown: it never blocks the next save, and it goes as soon as
    // its row is edited or removed.
    function serverRowError(list, index) {
        var key = list + '.' + index, found = '';
        Object.keys(serverErrors).some(function (k) {
            if (k === key || k.indexOf(key + '.') === 0) { found = serverErrors[k]; return true; }
            return false;
        });
        return found;
    }
    // A row was edited (removed: taken out): its server message goes, and on
    // removal the later rows' messages move up with their rows.
    function dropRowErrors(list, index, removed) {
        var next = {};
        Object.keys(serverErrors).forEach(function (k) {
            var m = /^(conditions|actions)\.(\d+)(\..*)?$/.exec(k);
            if (!m || m[1] !== list) { next[k] = serverErrors[k]; return; }
            var n = parseInt(m[2], 10);
            if (n === index) { return; }
            if (removed && n > index) { n--; }
            next[list + '.' + n + (m[3] || '')] = serverErrors[k];
        });
        serverErrors = next;
    }
    function rowEdited(on, index) {
        if (isNaN(index)) { return; }
        if (/^cond-/.test(on)) { dropRowErrors('conditions', index, on === 'cond-remove'); }
        if (/^(act|tier)-/.test(on)) { dropRowErrors('actions', index, on === 'act-remove'); }
    }
    function quantityError(n) {
        if (wholeError(n)) { return wholeError(n); }
        if (!(n >= 1)) { return L.enterQuantity; }
        if (n > MAX_NUMBER) { return numberMax(); }
        return '';
    }
    function conditionClientError(c) {
        if (c.type === 'subtotal') {
            if (!(c.amount > 0)) { return L.enterSubtotal; }
            if (c.amount > MAX_NUMBER) { return amountMax(); }
        }
        if (c.type === 'products') {
            if (!c.product_ids.length) { return L.selectProducts; }
            return quantityError(c.quantity);
        }
        if (c.type === 'product group') {
            if (!c.group_ids.length) { return L.selectGroups; }
            return quantityError(c.quantity);
        }
        if (c.type === 'cart quantity') {
            return quantityError(c.quantity);
        }
        if (c.type === 'usage limit') {
            if (wholeError(c.total_limit) || wholeError(c.customer_limit)) { return L.numberWhole; }
            if (!(c.total_limit >= 1) && !(c.customer_limit >= 1)) { return L.enterLimit; }
            if (c.total_limit > MAX_NUMBER || c.customer_limit > MAX_NUMBER) { return numberMax(); }
        }
        if (c.type === 'new customer') {
            if (c.mode !== 'no_orders') {
                if (wholeError(c.days)) { return wholeError(c.days); }
                if (!(c.days >= 1)) { return L.enterDays; }
                if (c.days > 3650) { return L.maxDays; }
            }
        }
        if (c.type === 'contact group') {
            if (!(c.group_id > 0) || !contactGroupLabel(c.group_id)) { return L.selectContactGroup; }
        }
        return '';
    }
    function conditionError(c, index) {
        return conditionClientError(c) || serverRowError('conditions', index);
    }
    // The up-sell nudge counts the customer down to a subtotal or a quantity
    // they can still reach; a condition about the customer gives it nothing to
    // count. edit_offer_f.php makes the same distinction on save.
    function cartConditions() {
        return S.conditions.filter(function (c) { return ['new customer', 'usage limit', 'contact group'].indexOf(c.type) < 0; });
    }
    function conditionText(c) {
        if (c.type === 'subtotal') {
            return fmt(L.subtotalText, ['<b>' + esc(money(c.amount)) + '</b>']);
        }
        if (c.type === 'product group') {
            var groups = c.group_ids.map(function (id) { return groupLabel(id); }).filter(Boolean);
            return fmt(L.groupsText, ['<b>' + esc(c.quantity || '?') + '</b>', '<b>' + esc(groups.length ? groups.join(' / ') : '?') + '</b>']);
        }
        if (c.type === 'cart quantity') {
            return fmt(L.cartQuantityText, ['<b>' + esc(c.quantity || '?') + '</b>']);
        }
        if (c.type === 'usage limit') {
            var bits = [];
            if (c.total_limit > 0) { bits.push(fmt(L.usageTotalText, ['<b>' + esc(c.total_limit) + '</b>'])); }
            if (c.customer_limit > 0) { bits.push(fmt(L.usageCustomerText, ['<b>' + esc(c.customer_limit) + '</b>'])); }
            return bits.length ? bits.join(' ' + esc(L.and) + ' ') : esc(L.noUsageLimit);
        }
        if (c.type === 'new customer') {
            if (c.mode === 'no_orders') { return esc(L.newCustomerNever); }
            var days = '<b>' + esc(c.days || '?') + '</b>';
            return fmt(c.mode === 'both' ? L.newCustomerBoth : L.newCustomerDays, [days]);
        }
        if (c.type === 'contact group') {
            return fmt(L.contactGroupText, ['<b>' + esc(contactGroupLabel(c.group_id) || '?') + '</b>']);
        }
        var names = c.product_ids.map(productLabel).filter(Boolean);
        return fmt(L.productsText, ['<b>' + esc(c.quantity || '?') + '</b>', '<b>' + esc(names.length ? names.join(' / ') : '?') + '</b>']);
    }
    // The list holds the row's own product; the others are searched on the
    // server while typing (data-pg-source, pg_fields.js).
    function productPicker(onchange, index, selectedId, placeholder) {
        var h = '<select class="form-control form-control-sm" style="width:100%" data-placeholder="' + esc(placeholder) + '" data-pg-combobox data-pg-source="' + esc(C.edit_url) + '?request=products" data-pg-min-length="2" aria-label="' + esc(placeholder) + '" data-on="' + esc(onchange) + '" data-index="' + index + '">';
        h += '<option value="">' + esc(placeholder) + '</option>';
        PRODUCTS.forEach(function (p) {
            // One in the Recycle Bin is named too, so the row keeps saying
            // what it holds; the search does not offer it.
            if (selectedId != p.id) { return; }
            h += '<option value="' + p.id + '" selected>' + esc(p.label) + (p.code ? ' · ' + esc(p.code) : '') + (p.recycled ? ' [' + esc(L.recycledProduct) + ']' : (p.enabled ? '' : ' [' + esc(L.disabledProduct) + ']')) + '</option>';
        });
        return h + '</select>';
    }
    function groupPicker(index, exclude) {
        var h = '<select class="form-control form-control-sm" aria-label="' + esc(L.addGroup) + '" data-on="cond-group-add" data-index="' + index + '">';
        h += '<option value="">' + esc(GROUPS.length ? L.addGroup : L.noGroups) + '</option>';
        GROUPS.forEach(function (g) {
            if (exclude && exclude.indexOf(g.id) >= 0) { return; }
            h += '<option value="' + g.id + '">' + esc(g.label) + '</option>';
        });
        return h + '</select>';
    }
    function renderConditions() {
        var box = $('#pg-if-conditions');
        var h = '';
        if (!S.conditions.length) {
            h = '<div class="list-group-item fg-secondary">' + icon('bi-info-circle') + ' ' + esc(L.noConditions) + '</div>';
        }
        S.conditions.forEach(function (c, i) {
            var t = CONDITION_TYPES[c.type] || { label: c.type, icon: 'bi-question' };
            var err = conditionError(c, i);
            var cols = '';
            if (c.type === 'subtotal') {
                cols = '<div class="col-7 sm:col-5 md:col-3 xl:col-2">' +
                    '<label class="form-control form-control-sm form-adorn form-adorn-end"><span class="form-adorn-text" aria-hidden="true">' + esc(C.currency) + '</span><input type="text" class="form-ghost text-end" inputmode="decimal" value="' + esc(centsToInput(c.amount)) + '" placeholder="' + esc(decimalPlaceholder()) + '" aria-label="' + esc(t.label) + '" data-on="cond-amount" data-index="' + i + '"></label>' +
                    '</div>';
            } else if (c.type === 'products') {
                var tags = c.product_ids.map(function (id) {
                    return tagHtml(productLabel(id) || ('#' + id), 'cond-product-remove', i, id, 'primary');
                }).join('');
                cols = (tags ? '<div class="col-12 lg:col-auto d-flex flex-wrap align-items-center gap-1">' + tags + '</div>' : '') +
                    '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3">' + productPicker('cond-product-add', i, 0, L.addProduct) + '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.atLeast) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" value="' + esc(c.quantity || '') + '" aria-label="' + esc(L.quantity) + '" data-on="cond-quantity" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.pieces) + '</div>';
            } else if (c.type === 'product group') {
                var gtags = c.group_ids.map(function (id) {
                    return tagHtml(groupLabel(id) || ('#' + id), 'cond-group-remove', i, id, 'primary');
                }).join('');
                cols = (gtags ? '<div class="col-12 lg:col-auto d-flex flex-wrap align-items-center gap-1">' + gtags + '</div>' : '') +
                    '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3">' + groupPicker(i, c.group_ids) + '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.atLeast) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" value="' + esc(c.quantity || '') + '" aria-label="' + esc(L.quantity) + '" data-on="cond-quantity" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.pieces) + '</div>';
            } else if (c.type === 'cart quantity') {
                // The type label already says "at least".
                cols = '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" value="' + esc(c.quantity || '') + '" aria-label="' + esc(L.quantity) + '" data-on="cond-quantity" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.pieces) + '</div>';
            } else if (c.type === 'usage limit') {
                cols = '<div class="col-auto fg-secondary small">' + esc(L.usageTotalLabel) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" placeholder="∞" value="' + esc(c.total_limit || '') + '" aria-label="' + esc(L.usageTotalLabel) + '" data-on="cond-total-limit" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.usageCustomerLabel) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" placeholder="∞" value="' + esc(c.customer_limit || '') + '" aria-label="' + esc(L.usageCustomerLabel) + '" data-on="cond-customer-limit" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-12 xl:col small fg-secondary">' + esc(L.usageHint) + '</div>';
            } else if (c.type === 'new customer') {
                var modes = L.newCustomerModes || {};
                var ms = '<select class="form-control form-control-sm" aria-label="' + esc(t.label) + '" data-on="cond-mode" data-index="' + i + '">';
                Object.keys(modes).forEach(function (key) {
                    ms += '<option value="' + esc(key) + '"' + (c.mode === key ? ' selected' : '') + '>' + esc(modes[key]) + '</option>';
                });
                ms += '</select>';
                cols = '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3">' + ms + '</div>' +
                    '<div class="col-auto fg-secondary small' + (c.mode === 'no_orders' ? ' d-none' : '') + '" data-days-label>' + esc(L.inTheLast) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1' + (c.mode === 'no_orders' ? ' d-none' : '') + '" data-days-input>' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" value="' + esc(c.days || '') + '" aria-label="' + esc(L.days) + '" data-on="cond-days" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small' + (c.mode === 'no_orders' ? ' d-none' : '') + '" data-days-unit>' + esc(L.days) + '</div>';
            } else if (c.type === 'contact group') {
                var gs = '<select class="form-control form-control-sm" aria-label="' + esc(L.contactGroupLabel) + '" data-on="cond-contact-group" data-index="' + i + '">';
                gs += '<option value="">' + esc(CONTACT_GROUPS.length ? L.contactGroupPlaceholder : L.noContactGroups) + '</option>';
                CONTACT_GROUPS.forEach(function (g) {
                    gs += '<option value="' + esc(g.id) + '"' + (c.group_id == g.id ? ' selected' : '') + '>' + esc(g.name) + '</option>';
                });
                gs += '</select>';
                cols = '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3">' + gs + '</div>' +
                    '<div class="col-12 xl:col small fg-secondary">' + esc(L.contactGroupHint) + '</div>';
            }
            h += rowHtml('condition', i, t, cols, err, 'cond-remove', L.removeCondition,
                (c.type === 'product group') ? groupReachNote(c.group_ids) : ((c.type === 'contact group') ? groupPaymentNote(c.group_id) : ''));
        });
        box.innerHTML = h;
        show($('#pg-if-conditions-all'), S.conditions.length > 1);
        // Add-condition menu: a type already in the offer is shown but cannot
        // be added twice (the schema holds one rule row per offer).
        var menu = $('#pg-if-add-condition-menu');
        var mh = '';
        Object.keys(CONDITION_TYPES).forEach(function (type) {
            var has = S.conditions.some(function (c) { return c.type === type; });
            mh += '<li><a class="menu-item d-flex align-items-center gap-3' + (has ? ' disabled' : '') + '" href="#" data-on="cond-add" data-type="' + esc(type) + '">' + icon(CONDITION_TYPES[type].icon) + ' <span>' + esc(CONDITION_TYPES[type].label) + '</span>' + (has ? '<span class="ms-auto small fg-secondary">' + esc(L.added) + '</span>' : '') + '</a></li>';
        });
        menu.innerHTML = mh;
    }

    // ── result rows ──────────────────────────────────────────────────────
    // A product discount takes a product off the shelf or a whole group off
    // the catalogue; everything else about the row is the same.
    function targetsGroup(a) {
        return (a.type === 'discount product') && (a.target === 'group');
    }
    function targetsCheapest(a) {
        return (a.type === 'discount product') && (a.target === 'cheapest');
    }
    // The conditions that count pieces: the largest quantity one asks, and
    // whether one names products or groups. The two switches of a "cheapest"
    // result lean on them (_pg_offer_cheapest_switch_error()).
    function countedConditions() {
        var counted = S.conditions.filter(function (c) { return ['products', 'product group', 'cart quantity'].indexOf(c.type) >= 0; });
        return {
            quantities: counted.map(function (c) { return c.quantity; }),
            named: counted.some(function (c) { return c.type !== 'cart quantity'; })
        };
    }
    function cheapestSwitchError(a) {
        var counted = countedConditions();
        if (a.repeat && !counted.quantities.some(function (n) { return n >= 2; })) { return L.cheapestRepeatError; }
        if (a.group && !counted.named) { return L.cheapestGroupError; }
        return '';
    }
    // Under the first switch: "6 pieces give one, 12 give two", when one
    // condition counts pieces.
    function repeatNote(a) {
        var n = countedConditions().quantities;
        return (a.repeat && n.length === 1 && n[0] >= 2 && isWhole(n[0])) ? fmt(L.cheapestRepeatN, [n[0], n[0] * 2]) : '';
    }
    function cheapestSwitches(a, i) {
        return [['repeat', L.cheapestRepeat], ['group', L.cheapestGroup]].map(function (s) {
            var id = 'pg-if-act-' + s[0] + '-' + i;
            return '<div class="col-12 d-flex flex-wrap align-items-center gap-3"><div class="form-field mb-0">' +
                '<div class="switch"><input type="checkbox" role="switch" id="' + id + '" data-on="' + (s[0] === 'group' ? 'act-group-only' : 'act-repeat') + '" data-index="' + i + '"' + (a[s[0]] ? ' checked' : '') + '></div>' +
                '<label for="' + id + '">' + esc(s[1]) + '</label></div>' +
                (s[0] === 'repeat' ? '<span class="small fg-secondary" data-repeat-note>' + esc(repeatNote(a)) + '</span>' : '') + '</div>';
        }).join('');
    }
    // "Spend 100 get 5%, spend 250 get 10%". Only an order discount charged as
    // a percentage can carry one, and only where the schema holds it.
    function hasTiers(a) {
        return (a.type === 'discount order') && !!(a.tiers && a.tiers.length);
    }
    function tiersAllowed(a) {
        return (a.type === 'discount order') && (a.unit === 'percent') && !!C.offer_conditions;
    }
    function tierError(tiers) {
        var seen = {};
        for (var t = 0; t < tiers.length; t++) {
            if (!(tiers[t].percent > 0) || tiers[t].percent > 100) { return L.tierPercent; }
            if (!isWhole(tiers[t].percent)) { return L.percentWhole; }
            if (tiers[t].min > MAX_NUMBER) { return amountMax(); }
            var min = Math.max(0, tiers[t].min || 0);
            if (seen[min]) { return L.tierDuplicate; }
            seen[min] = true;
        }
        return '';
    }
    function actionClientError(a) {
        if (targetsCheapest(a)) {
            // The cart picks the line; only the switches can lack something.
            if (cheapestSwitchError(a)) { return cheapestSwitchError(a); }
        } else if (targetsGroup(a)) {
            if (!(a.group_id > 0) || !groupLabel(a.group_id)) { return L.selectGroup; }
        } else if ((a.type === 'discount product' || a.type === 'add product') && (!(a.product_id > 0) || !productLabel(a.product_id))) { return L.selectProduct; }
        if (hasTiers(a)) { return tierError(a.tiers); }
        if (a.type !== 'add product' && !(a.value > 0)) { return L.enterValue; }
        if (a.value < 0) { return L.enterValue; }
        if (a.unit === 'percent' && a.value > 100) { return L.percentMax; }
        if (a.unit === 'percent' && !isWhole(a.value)) { return L.percentWhole; }
        if (a.unit === 'amount' && a.value > MAX_NUMBER) { return amountMax(); }
        if (a.type === 'add product' && wholeError(a.quantity)) { return wholeError(a.quantity); }
        if (a.type === 'add product' && a.quantity > MAX_NUMBER) { return numberMax(); }
        if (a.type === 'discount shipping' && !a.shipping_method_ids.length) { return L.selectMethod; }
        return '';
    }
    function actionError(a, index) {
        return actionClientError(a) || serverRowError('actions', index);
    }
    // A percentage in the panel language's order: L.percent is '{n}%' or '%{n}'.
    function percentText(value) {
        return L.percent.replace('{n}', String(parseInt(value, 10) || 0));
    }
    function valueText(a) {
        return a.unit === 'amount' ? money(a.value) : percentText(a.value);
    }
    function actionText(a) {
        var q = Math.max(1, parseInt(a.quantity, 10) || 1);
        switch (a.type) {
            case 'discount order':
                if (hasTiers(a)) {
                    return fmt(L.tiersText, ['<b>' + a.tiers.map(function (t) {
                        return esc(money(t.min)) + '+ → ' + esc(percentText(t.percent));
                    }).join('</b> · <b>') + '</b>']);
                }
                return fmt(L.orderText, ['<b>' + esc(valueText(a)) + '</b>']);
            case 'discount product':
                if (targetsCheapest(a)) {
                    var picked = (a.unit === 'percent' && a.value >= 100)
                        ? esc(a.group ? L.cheapestGroupFree : L.cheapestFree)
                        : fmt(a.group ? L.cheapestGroupText : L.cheapestText, ['<b>' + esc(valueText(a)) + '</b>']);
                    return a.repeat ? fmt(L.cheapestRepeatText, [picked]) : picked;
                }
                if (targetsGroup(a)) {
                    return fmt(L.groupProductText, ['<b>' + esc(valueText(a)) + '</b>', '<b>' + esc(groupLabel(a.group_id) || '?') + '</b>']);
                }
                return fmt(L.productText, ['<b>' + esc(valueText(a)) + '</b>', '<b>' + esc(productLabel(a.product_id) || '?') + '</b>']);
            case 'add product':
                if (a.unit === 'percent' && a.value >= 100) { return fmt(L.giftFree, ['<b>' + q + '</b>', '<b>' + esc(productLabel(a.product_id) || '?') + '</b>']); }
                if (!(a.value > 0)) { return fmt(L.giftFull, ['<b>' + q + '</b>', '<b>' + esc(productLabel(a.product_id) || '?') + '</b>']); }
                return fmt(L.giftDiscount, ['<b>' + q + '</b>', '<b>' + esc(productLabel(a.product_id) || '?') + '</b>', '<b>' + esc(valueText(a)) + '</b>']);
            case 'discount shipping':
                var names = a.shipping_method_ids.map(methodName).filter(Boolean);
                return fmt(L.shippingText, ['<b>' + esc(percentText(a.value)) + '</b>', esc(names.length ? names.join(', ') : '?')]);
        }
        return '';
    }
    // A choice in a segmented group: the chosen one is filled, and
    // aria-pressed says so to a screen reader as well.
    function choiceButton(on) {
        return 'class="btn ' + (on ? 'btn-solid' : 'btn-outline') + ' theme-secondary" aria-pressed="' + (on ? 'true' : 'false') + '"';
    }
    function unitToggle(a, i) {
        var units = (ACTION_TYPES[a.type] && ACTION_TYPES[a.type].units) || ['percent'];
        if (units.length < 2) {
            return '<span class="input-group-text">%</span>';
        }
        return '<button type="button" ' + choiceButton(a.unit === 'percent') + ' data-on="act-unit" data-index="' + i + '" data-unit="percent">%</button>' +
            '<button type="button" ' + choiceButton(a.unit === 'amount') + ' data-on="act-unit" data-index="' + i + '" data-unit="amount">' + esc(C.currency) + '</button>';
    }
    function valueInput(a, i) {
        var shown = a.unit === 'amount' ? centsToInput(a.value) : (a.value || '');
        return '<div class="col-7 sm:col-5 md:col-4 xl:col-3 2xl:col-2">' +
            '<div class="input-group input-group-sm"><input type="text" class="form-control text-end" inputmode="' + (a.unit === 'amount' ? 'decimal' : 'numeric') + '" value="' + esc(shown) + '" placeholder="0" aria-label="' + esc(L.discount) + '" data-on="act-value" data-index="' + i + '">' + unitToggle(a, i) + '</div>' +
            '</div>';
    }
    // Shown only where the schema can store a group (C.group_discount); on a
    // site that has not run the upgrade the result behaves as it always did.
    function targetToggle(a, i) {
        if (!C.group_discount && !C.cheapest_target) { return ''; }
        var on = targetsGroup(a);
        return '<div class="col-auto"><div class="btn-group btn-group-sm" role="group">' +
            '<button type="button" ' + choiceButton(!on && !targetsCheapest(a)) + ' data-on="act-target" data-index="' + i + '" data-target="product">' + esc(L.targetProduct) + '</button>' +
            '<button type="button" ' + choiceButton(on) + ' data-on="act-target" data-index="' + i + '" data-target="group">' + esc(L.targetGroup) + '</button>' +
            (C.cheapest_target
                ? '<button type="button" ' + choiceButton(targetsCheapest(a)) + ' data-on="act-target" data-index="' + i + '" data-target="cheapest">' + esc(L.targetCheapest) + '</button>'
                : '') +
            '</div></div>';
    }
    // An offer on a group reaches the products of the group and of every group
    // under it. The row says how many are on sale; with none the offer would
    // do nothing.
    function groupReachNote(ids) {
        return GROUPS.filter(function (g) { return ids.indexOf(g.id) >= 0; }).map(function (g) {
            return '<div class="col-12 small ' + (g.reach ? 'fg-secondary' : 'fg-emphasis-warning') + '">' + icon(g.reach ? 'bi-info-circle' : 'bi-exclamation-triangle') + ' ' +
                fmt(esc(L.groupReach), [esc(g.name), g.reach]) + '</div>';
        }).join('');
    }
    // Said of a contact group a product fills with the order, paid or not.
    function groupPaymentNote(id) {
        return CONTACT_GROUPS.some(function (g) { return (g.id == id) && g.before_payment; })
            ? '<div class="col-12 small fg-secondary">' + icon('bi-info-circle') + ' ' + esc(L.groupBeforePayment) + '</div>' : '';
    }
    function actionGroupPicker(a, i) {
        var h = '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3"><select class="form-control form-control-sm" aria-label="' + esc(L.selectGroupPlaceholder) + '" data-on="act-group" data-index="' + i + '">';
        h += '<option value="">' + esc(GROUPS.length ? L.selectGroupPlaceholder : L.noGroups) + '</option>';
        GROUPS.forEach(function (g) {
            h += '<option value="' + g.id + '"' + (a.group_id == g.id ? ' selected' : '') + '>' + esc(g.label) + '</option>';
        });
        return h + '</select></div>';
    }
    function tierToggle(a, i) {
        if (!tiersAllowed(a) && !hasTiers(a)) { return ''; }
        var on = hasTiers(a);
        return '<div class="col-auto"><div class="btn-group btn-group-sm" role="group">' +
            '<button type="button" ' + choiceButton(!on) + ' data-on="act-tier-mode" data-index="' + i + '" data-mode="flat">' + esc(L.flatRate) + '</button>' +
            '<button type="button" ' + choiceButton(on) + ' data-on="act-tier-mode" data-index="' + i + '" data-mode="tiers">' + esc(L.tiered) + '</button>' +
            '</div></div>';
    }
    function tierRows(a, i) {
        var h = '<div class="col-12"><div class="row g-3">';
        a.tiers.forEach(function (t, k) {
            h += '<div class="col-12">' +
                '<div class="row g-3 align-items-center">' +
                '<div class="col-auto fg-secondary small">' + esc(L.tierFrom) + '</div>' +
                '<div class="col-6 sm:col-4 md:col-3 xl:col-2">' +
                '<label class="form-control form-control-sm form-adorn form-adorn-end"><span class="form-adorn-text" aria-hidden="true">' + esc(C.currency) + '</span><input type="text" class="form-ghost text-end" inputmode="decimal" value="' + esc(centsToInput(t.min)) + '" placeholder="' + esc(decimalPlaceholder()) + '" aria-label="' + esc(L.tierMinLabel) + '" data-on="tier-min" data-index="' + i + '" data-tier="' + k + '"></label>' +
                '</div>' +
                '<div class="col-auto fg-secondary small">→</div>' +
                '<div class="col-4 sm:col-3 md:col-2 xl:col-1">' +
                '<label class="form-control form-control-sm form-adorn form-adorn-end"><span class="form-adorn-text" aria-hidden="true">%</span><input type="text" class="form-ghost text-end" inputmode="numeric" value="' + esc(t.percent || '') + '" aria-label="' + esc(L.tierPercentLabel) + '" data-on="tier-percent" data-index="' + i + '" data-tier="' + k + '"></label>' +
                '</div>' +
                '<div class="col-auto"><button type="button" class="btn btn-sm btn-text theme-secondary" data-on="tier-remove" data-index="' + i + '" data-tier="' + k + '" title="' + esc(L.remove) + '">' + icon('bi-x-lg') + '</button></div>' +
                '</div></div>';
        });
        h += '<div class="col-12"><button type="button" class="btn btn-sm btn-outline theme-secondary" data-on="tier-add" data-index="' + i + '">' + icon('bi-plus-lg') + ' ' + esc(L.addTier) + '</button>' +
            '<span class="ms-3 small fg-secondary">' + esc(L.tierHint) + '</span></div>';
        return h + '</div></div>';
    }
    function renderActions() {
        var box = $('#pg-if-actions');
        var h = '';
        if (!S.actions.length) {
            h = '<div class="list-group-item fg-emphasis-warning">' + icon('bi-exclamation-triangle') + ' ' + esc(L.noActions) + '</div>';
        }
        S.actions.forEach(function (a, i) {
            var t = ACTION_TYPES[a.type] || { label: a.type, icon: 'bi-question' };
            var err = actionError(a, i);
            var picker = '<div class="col-12 sm:col-7 lg:col-4 2xl:col-3">' + productPicker('act-product', i, a.product_id, L.selectProductPlaceholder) + '</div>';
            var cols = '';
            if (a.type === 'discount order') {
                cols = tierToggle(a, i) + (hasTiers(a) ? tierRows(a, i) : valueInput(a, i));
            } else if (a.type === 'discount product') {
                cols = targetToggle(a, i)
                    + (targetsCheapest(a) ? '' : (targetsGroup(a) ? actionGroupPicker(a, i) : picker))
                    + valueInput(a, i)
                    + (targetsCheapest(a) ? '<div class="col-12 xl:col small fg-secondary">' + esc(L.cheapestHint) + '</div>' : '');
            } else if (a.type === 'add product') {
                cols = picker +
                    '<div class="col-auto fg-secondary small">' + esc(L.quantity) + '</div>' +
                    '<div class="col-3 sm:col-2 lg:col-1">' +
                    '<input type="text" class="form-control form-control-sm text-center" inputmode="numeric" value="' + esc(a.quantity || 1) + '" aria-label="' + esc(L.quantity) + '" data-on="act-quantity" data-index="' + i + '">' +
                    '</div>' +
                    '<div class="col-auto fg-secondary small">' + esc(L.discount) + '</div>' + valueInput(a, i) +
                    '<div class="col-auto fg-secondary small">' + esc(L.giftHint) + '</div>';
            } else if (a.type === 'discount shipping') {
                var tags = a.shipping_method_ids.map(function (id) {
                    return tagHtml(methodLabel(id) || ('#' + id), 'act-method-remove', i, id, 'secondary');
                }).join('');
                var sel = '<select class="form-control form-control-sm" aria-label="' + esc(L.addMethod) + '" data-on="act-method-add" data-index="' + i + '"><option value="">' + esc(L.addMethod) + '</option>';
                METHODS.forEach(function (m) {
                    if (a.shipping_method_ids.indexOf(m.id) < 0) { sel += '<option value="' + m.id + '">' + esc(m.name) + (m.enabled ? '' : ' [' + esc(L.disabledMethod) + ']') + '</option>'; }
                });
                sel += '</select>';
                cols = valueInput(a, i) +
                    '<div class="col-auto fg-secondary small">' + esc(L.methods) + '</div>' +
                    (tags ? '<div class="col-12 lg:col-auto d-flex flex-wrap align-items-center gap-1">' + tags + '</div>' : '') +
                    (a.shipping_method_ids.length < METHODS.length ? '<div class="col-12 sm:col-7 lg:col-3 2xl:col-2">' + sel + '</div>' : '');
            }
            h += rowHtml('action', i, t, cols, err, 'act-remove', L.removeResult,
                targetsGroup(a) ? groupReachNote([a.group_id]) : (targetsCheapest(a) ? cheapestSwitches(a, i) : ''));
        });
        box.innerHTML = h;
        var menu = $('#pg-if-add-action-menu');
        var mh = '';
        Object.keys(ACTION_TYPES).forEach(function (type) {
            mh += '<li><a class="menu-item d-flex align-items-center gap-3" href="#" data-on="act-add" data-type="' + esc(type) + '">' + icon(ACTION_TYPES[type].icon) + ' <span>' + esc(ACTION_TYPES[type].label) + '</span></a></li>';
        });
        menu.innerHTML = mh;
    }

    // ── summary strip, options, save button ──────────────────────────────
    function hardErrorCount() {
        var n = 0;
        if (!S.offer.code.trim()) { n++; }
        S.conditions.forEach(function (c) { if (conditionClientError(c)) { n++; } });
        S.actions.forEach(function (a) { if (actionClientError(a)) { n++; } });
        if (S.offer.period === 'range' && (!S.offer.start_date || !S.offer.end_date)) { n++; }
        if (S.offer.period === 'range' && S.offer.start_date && S.offer.end_date && S.offer.start_date > S.offer.end_date) { n++; }
        if (upsellSubtotalError()) { n++; }
        if (upsellQuantityError()) { n++; }
        return n;
    }
    // The up-sell distances are stored in INT UNSIGNED columns, bounded like
    // every other amount and count.
    function upsellSubtotalError() { return S.offer.upsell.trigger_subtotal > MAX_NUMBER ? amountMax() : ''; }
    function upsellQuantityError() {
        var n = S.offer.upsell.trigger_quantity;
        return wholeError(n) || (n > MAX_NUMBER ? numberMax() : '');
    }
    function periodText() {
        if (S.offer.period === 'open') { return L.openEnded; }
        return (isoToDisplay(S.offer.start_date) || '?') + ' – ' + (isoToDisplay(S.offer.end_date) || '?');
    }
    function renderSummary() {
        var trigger = S.offer.require_code
            ? fmt(L.whenCode, ['<span class="fg-primary">' + esc(S.offer.code || '?') + '</span>'])
            : '<span class="fg-primary">' + esc(L.automatic) + '</span>';
        var conds = S.conditions.length ? S.conditions.map(conditionText).join(' ' + esc(L.and) + ' ') : esc(L.everyOrder);
        var acts = S.actions.length
            ? '<span class="fg-success">' + S.actions.map(actionText).join('</span> + <span class="fg-success">') + '</span>'
            : '<span class="fg-danger">' + esc(L.nothingHappens) + '</span>';
        var meta = [periodText(), S.offer.enabled ? L.enabledWord : L.disabledWord];
        if (S.offer.upsell.enabled && cartConditions().length) { meta.push(L.upsellOn); }
        $('#pg-if-sentence').innerHTML = trigger + ' · ' + conds + ' → ' + acts + ' <span class="fg-secondary">· ' + esc(meta.join(' · ')) + '</span>';

        var n = hardErrorCount();
        var btn = $('#pg-if-save');
        btn.disabled = n > 0;
        var verb = isNew ? L.create : L.save;
        var label = n ? (verb + ' · ' + fmt(L.incomplete, [n])) : verb;
        var slot = btn.querySelector('.pg-btn-label');
        if (slot) { slot.textContent = label; } else { btn.textContent = label; }
        btn.classList.toggle('theme-warning', n > 0);
        btn.classList.toggle('theme-success', n === 0);

        var status = $('#pg-if-status');
        var text, cls;
        if (!S.offer.enabled) {
            text = L.statusDisabled; cls = 'theme-secondary';
        } else if (S.offer.period === 'range' && S.offer.start_date > C.today) {
            text = L.statusScheduled; cls = 'theme-info';
        } else if (S.offer.period === 'range' && S.offer.end_date < C.today) {
            text = L.statusExpired; cls = 'theme-warning';
        } else {
            text = L.statusActive; cls = 'theme-success';
        }
        status.textContent = text + (dirty ? ' · ' + L.unsavedChanges : '');
        status.className = 'badge rounded-pill ' + cls;

        var os = [periodText(), (S.offer.upsell.enabled && cartConditions().length) ? L.upsellOn : L.upsellOff];
        if (C.same_code_count > 0 && S.offer.only_apply_best_offer) { os.push(L.bestOffer); }
        $('#pg-if-options-summary').textContent = os.join(' · ');
    }
    // Key codes hang off the offer by its code: while the saved code is being
    // changed, say that they will move with it (the save moves them). While
    // another offer shares the saved code they stay with that one, so no word.
    function renderCodeFollow() {
        var el = $('#pg-if-code-follow');
        if (!el) { return; }
        var on = !isNew && S.offer.code !== C.savedCode && C.key_code_count > 0 && !(C.same_code_count > 0);
        el.textContent = on ? fmt(L.keyCodesFollow, [C.key_code_count]) : '';
        show(el, on);
    }
    // Codes are generated for the saved offer, so the button waits for a save.
    // The code's line under its field: what the server refused it with, else
    // the empty code in the server's own words (_pg_offer_validate()).
    function codeError() {
        return serverErrors['offer.code'] || (S.offer.code.trim() ? '' : L.enterCode);
    }
    function renderCodeError() {
        var el = $('#pg-if-code-error'), field = $('#pg-if-code');
        if (!el || !field) { return; }
        var message = codeError();
        el.textContent = message;
        show(el, !!message);
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
    }
    // On an offer not saved yet the template choice stays reachable: the card
    // while nothing is in the offer (or after "Start from another template"),
    // else the row that opens it again. A saved offer shows neither.
    function renderQuick() {
        var folded = templateChosen || S.conditions.length > 0 || S.actions.length > 0;
        show($('#pg-if-quick'), isNew && (quickOpen || !folded));
        show($('#pg-if-quick-again'), isNew && !quickOpen && folded);
        show($('#pg-if-quick-cancel'), quickOpen);
    }
    function renderGenerate() {
        var generate = $('[data-on="keycodes-generate"]');
        if (!generate) { return; }
        generate.disabled = dirty;
        if (dirty) { generate.title = L.saveFirstCodes; } else { generate.removeAttribute('title'); }
    }
    function renderHeader() {
        $('#pg-if-code').value = S.offer.code;
        renderCodeError();
        renderCodeFollow();
        $('#pg-if-description').value = S.offer.description;
        $('#pg-if-enabled').checked = !!S.offer.enabled;
        $('#pg-if-require-code').checked = !!S.offer.require_code;
        $('#pg-if-require-code-hint').textContent = S.offer.require_code ? L.requireCodeOn : L.requireCodeOff;
        show($('#pg-if-keycodes'), S.offer.require_code && !isNew);
        renderGenerate();
        show($('#pg-if-orders'), !isNew && C.order_count > 0);
        $('#pg-if-orders-count').textContent = fmt(L.orderCount, [C.order_count]);
        $('#pg-if-keycodes-count').textContent = fmt(L.keyCodes, [C.key_code_count]);
        show($('#pg-if-keycodes-delete-wrap'), !isNew && C.key_code_count > 0);
        renderQuick();
        $$('[data-saved-only]').forEach(function (el) { show(el, !isNew); });
        renderSteps();
    }
    // The step numbers carry the state of their own section: green once the
    // section is answered, red while the offer cannot do anything at checkout.
    function renderSteps() {
        step('#pg-if-step-offer', S.offer.code.trim() !== '', false);
        step('#pg-if-step-conditions', S.conditions.length > 0 && !S.conditions.some(function (c, i) { return conditionError(c, i); }), false);
        step('#pg-if-step-actions', S.actions.length > 0 && !S.actions.some(function (a, i) { return actionError(a, i); }), !S.actions.length);
    }
    function step(sel, done, todo) {
        var el = $(sel);
        if (!el) { return; }
        // Bootstrap's stepper colours only .active items, so every step stays
        // active and its theme class carries the state.
        el.classList.toggle('theme-success', !!done && !todo);
        el.classList.toggle('theme-danger', !!todo);
        el.classList.toggle('theme-secondary', !done && !todo);
    }
    function renderOptions() {
        pressed($('#pg-if-period-open'), S.offer.period === 'open');
        pressed($('#pg-if-period-range'), S.offer.period === 'range');
        show($('#pg-if-dates'), S.offer.period === 'range');
        var startEl = $('#pg-if-start'), endEl = $('#pg-if-end');
        if (document.activeElement !== startEl) { startEl.value = isoToDisplay(S.offer.start_date); }
        if (document.activeElement !== endEl) { endEl.value = isoToDisplay(S.offer.end_date); }
        var dateErr = '';
        if (S.offer.period === 'range') {
            if (!S.offer.start_date || !S.offer.end_date) { dateErr = L.enterDates; }
            else if (S.offer.start_date > S.offer.end_date) { dateErr = L.dateOrder; }
        }
        var dateErrEl = $('#pg-if-dates-error');
        dateErrEl.textContent = dateErr || (serverErrors['offer.dates'] || '');
        show(dateErrEl, dateErrEl.textContent !== '');

        show($('#pg-if-upsell-row'), cartConditions().length > 0);
        $('#pg-if-upsell').checked = !!S.offer.upsell.enabled;
        show($('#pg-if-upsell-body'), S.offer.upsell.enabled && cartConditions().length > 0);
        if (document.activeElement !== $('#pg-if-upsell-message')) { $('#pg-if-upsell-message').value = S.offer.upsell.message; }
        if (document.activeElement !== $('#pg-if-upsell-subtotal')) { $('#pg-if-upsell-subtotal').value = centsToInput(S.offer.upsell.trigger_subtotal); }
        if (document.activeElement !== $('#pg-if-upsell-quantity')) { $('#pg-if-upsell-quantity').value = S.offer.upsell.trigger_quantity || ''; }
        if (document.activeElement !== $('#pg-if-upsell-button')) { $('#pg-if-upsell-button').value = S.offer.upsell.button_label; }
        upsellError('#pg-if-upsell-subtotal-error', upsellSubtotalError() || serverErrors['offer.upsell.trigger_subtotal']);
        upsellError('#pg-if-upsell-quantity-error', upsellQuantityError() || serverErrors['offer.upsell.trigger_quantity']);
        show($('#pg-if-upsell-quantity-wrap'), S.conditions.some(function (c) { return c.type === 'products' || c.type === 'product group'; }));

        show($('#pg-if-best-row'), C.same_code_count > 0);
        $('#pg-if-best-count').textContent = String(C.same_code_count);
        $('#pg-if-best').checked = !!S.offer.only_apply_best_offer;

        show($('#pg-if-scope-row'), C.multi_recipient);
        pressed($('#pg-if-scope-order'), S.offer.scope !== 'recipient');
        pressed($('#pg-if-scope-recipient'), S.offer.scope === 'recipient');
        show($('#pg-if-multiple-wrap'), S.offer.scope === 'recipient');
        $('#pg-if-multiple').checked = !!S.offer.multiple_recipients;
    }
    function upsellError(sel, message) {
        var el = $(sel);
        if (!el) { return; }
        el.textContent = message || '';
        show(el, !!message);
    }
    function enhance() {
        // A searchable combobox for a long product picker (pg_fields.js); the
        // grid column it sits in decides the width.
        $$('.list-group select.form-control').forEach(function (el) {
            if (el.options.length > 12) {
                el.setAttribute('data-pg-combobox', '');
                el.style.width = '100%';
            }
        });
        if (window.pgFields) { window.pgFields.init(root); }
    }
    // ── focus across a redraw ────────────────────────────────────────────
    // render() rebuilds the rows and both Add menus with innerHTML, so the
    // control that had focus is gone and focus would fall to <body>. A
    // control is named by its data-on, data-index and the attribute that
    // tells it from its siblings; render() takes a list of such names (or
    // functions returning an element), tries them in order on the new markup
    // and focuses the first one there.
    var FOCUS_ATTRS = ['data-tier', 'data-id', 'data-unit', 'data-target', 'data-mode', 'data-type'];
    function focusKey(el) {
        var key = '[data-on="' + el.getAttribute('data-on') + '"]';
        if (el.hasAttribute('data-index')) { key += '[data-index="' + el.getAttribute('data-index') + '"]'; }
        FOCUS_ATTRS.forEach(function (attr) {
            if (el.hasAttribute(attr)) { key += '[' + attr + '="' + el.getAttribute(attr) + '"]'; }
        });
        return key;
    }
    // The editor control that holds focus. A combobox toggle, or an item of
    // its menu, stands for the select it was drawn from (pg_fields.js puts
    // the toggle and the menu right after the select).
    function focusedControl() {
        var el = document.activeElement;
        if (!el || el === document.body || !root.contains(el)) { return null; }
        var box = el.closest('.pg-combobox-menu') || (el.classList.contains('pg-combobox') ? el : null);
        if (box) { el = box.parentNode.querySelector('select[data-on]') || el; }
        return el.closest('[data-on]');
    }
    function focusable(el) {
        if (!el || el.disabled || el.closest('.d-none')) { return null; }
        // People reach a long select through its combobox toggle.
        return el.pgComboboxToggle || el;
    }
    // force: the handler names where focus goes; otherwise focus moves only
    // when the redraw took it away.
    function restoreFocus(keys, force) {
        var current = document.activeElement;
        if (!force && current && current !== document.body && root.contains(current)) { return; }
        for (var n = 0; n < keys.length; n++) {
            var el = focusable(typeof keys[n] === 'function' ? keys[n]() : (keys[n] ? $(keys[n]) : null));
            if (el) { el.focus(); return; }
        }
    }
    function rowRemoveKey(kind, index) {
        return '[data-on="' + (kind === 'condition' ? 'cond-remove' : 'act-remove') + '"][data-index="' + index + '"]';
    }
    function addButton(kind) {
        return function () {
            var menu = $(kind === 'condition' ? '#pg-if-add-condition-menu' : '#pg-if-add-action-menu');
            return menu ? menu.previousElementSibling : null;
        };
    }
    // The first control of a row, its remove buttons and tag links aside.
    function firstField(kind, index) {
        return function () {
            var row = $('[data-row="' + kind + '"][data-index="' + index + '"]');
            if (!row) { return null; }
            var fields = $$('[data-on]', row).filter(function (el) {
                return !/-remove$/.test(el.getAttribute('data-on')) && !!focusable(el);
            });
            return fields[0] || null;
        };
    }
    // After a row goes: the row now at its place, else the one before it,
    // else the section's Add button.
    function afterRowRemove(kind, index) {
        return [rowRemoveKey(kind, index), rowRemoveKey(kind, index - 1), addButton(kind)];
    }
    // After a tag goes: the next tag's remove link, else the row's picker.
    function afterTagRemove(el, picker) {
        var tag = el.closest('.badge');
        var next = tag && tag.nextElementSibling ? tag.nextElementSibling.querySelector('[data-on]') : null;
        var index = el.getAttribute('data-index');
        return [next ? focusKey(next) : null, '[data-on="' + picker + '"][data-index="' + index + '"]',
            rowRemoveKey(picker.indexOf('cond-') === 0 ? 'condition' : 'action', index)];
    }
    function render(keys) {
        var force = !!keys;
        if (!keys) {
            var focused = focusedControl();
            var row = focused ? focused.closest('[data-row]') : null;
            keys = focused ? [focusKey(focused), row ? rowRemoveKey(row.getAttribute('data-row'), row.getAttribute('data-index')) : null] : [];
        }
        renderHeader();
        renderConditions();
        renderActions();
        renderOptions();
        renderSummary();
        enhance();
        if (keys.length) { restoreFocus(keys, force); }
    }
    function softRow(sel, err) {
        var row = $(sel);
        if (!row) { return; }
        row.classList.toggle('bg-subtle-danger', !!err);
        var em = row.querySelector('[data-error]');
        em.textContent = err;
        show(em, !!err);
    }
    // A keystroke inside a row updates the state and the texts that depend
    // on it without rebuilding the row, so the field keeps its focus.
    function soft() {
        S.conditions.forEach(function (c, i) {
            softRow('[data-row="condition"][data-index="' + i + '"]', conditionError(c, i));
        });
        S.actions.forEach(function (a, i) {
            softRow('[data-row="action"][data-index="' + i + '"]', actionError(a, i));
            var note = $('[data-row="action"][data-index="' + i + '"] [data-repeat-note]');
            if (note) { note.textContent = repeatNote(a); }
        });
        renderSummary();
        renderSteps();
    }
    function touch() { dirty = true; renderGenerate(); }
    // The server's date message is about the dates sent: an edit of a date
    // or of the period drops it, as editing a row drops the row's message.
    function datesEdited() { delete serverErrors['offer.dates']; touch(); }

    // ── events ───────────────────────────────────────────────────────────
    root.addEventListener('click', function (e) {
        var el = e.target.closest('[data-on]');
        if (!el) { return; }
        var on = el.getAttribute('data-on');
        var i = parseInt(el.getAttribute('data-index'), 10);
        if (el.tagName === 'A' || el.tagName === 'BUTTON') { e.preventDefault(); }
        if (el.classList.contains('disabled')) { return; }
        // A click into a text field changes nothing; a button or link does.
        if (el.tagName === 'A' || el.tagName === 'BUTTON') { rowEdited(on, i); }
        switch (on) {
            case 'cond-add':
                addCondition(el.getAttribute('data-type')); break;
            case 'cond-remove':
                S.conditions.splice(i, 1); touch(); render(afterRowRemove('condition', i)); break;
            case 'cond-group-remove':
                S.conditions[i].group_ids = S.conditions[i].group_ids.filter(function (id) { return id != el.getAttribute('data-id'); });
                touch(); render(afterTagRemove(el, 'cond-group-add')); break;
            case 'cond-product-remove':
                S.conditions[i].product_ids = S.conditions[i].product_ids.filter(function (id) { return id != el.getAttribute('data-id'); });
                touch(); render(afterTagRemove(el, 'cond-product-add')); break;
            case 'act-add':
                addAction(el.getAttribute('data-type')); break;
            case 'act-remove':
                S.actions.splice(i, 1); touch(); render(afterRowRemove('action', i)); break;
            case 'act-target':
                var target = el.getAttribute('data-target');
                if (S.actions[i].target !== target) {
                    S.actions[i].target = target;
                    S.actions[i].product_id = 0;
                    S.actions[i].group_id = 0;
                    S.actions[i].repeat = false;
                    S.actions[i].group = false;
                    touch(); render();
                }
                break;
            case 'act-tier-mode':
                var mode = el.getAttribute('data-mode');
                if (mode === 'tiers' && !hasTiers(S.actions[i])) {
                    S.actions[i].tiers = [{ min: 0, percent: S.actions[i].value > 0 ? S.actions[i].value : 5 }];
                    touch(); render();
                } else if (mode === 'flat' && hasTiers(S.actions[i])) {
                    S.actions[i].value = S.actions[i].tiers[0].percent || 0;
                    S.actions[i].tiers = [];
                    touch(); render();
                }
                break;
            case 'tier-add':
                var last = S.actions[i].tiers[S.actions[i].tiers.length - 1];
                S.actions[i].tiers.push({ min: last ? last.min + 10000 : 0, percent: last ? Math.min(100, last.percent + 5) : 5 });
                touch(); render(['[data-on="tier-min"][data-index="' + i + '"][data-tier="' + (S.actions[i].tiers.length - 1) + '"]']); break;
            case 'tier-remove':
                var tier = parseInt(el.getAttribute('data-tier'), 10);
                S.actions[i].tiers.splice(tier, 1);
                if (!S.actions[i].tiers.length) { S.actions[i].value = 0; }
                touch();
                render(['[data-on="tier-remove"][data-index="' + i + '"][data-tier="' + tier + '"]',
                    '[data-on="tier-remove"][data-index="' + i + '"][data-tier="' + (tier - 1) + '"]',
                    '[data-on="tier-add"][data-index="' + i + '"]', '[data-on="act-value"][data-index="' + i + '"]', rowRemoveKey('action', i)]);
                break;
            case 'act-unit':
                if (S.actions[i].unit !== el.getAttribute('data-unit')) {
                    S.actions[i].unit = el.getAttribute('data-unit');
                    S.actions[i].value = 0;
                    touch(); render();
                }
                break;
            case 'act-method-remove':
                S.actions[i].shipping_method_ids = S.actions[i].shipping_method_ids.filter(function (id) { return id != el.getAttribute('data-id'); });
                touch(); render(afterTagRemove(el, 'act-method-add')); break;
            case 'period':
                S.offer.period = el.getAttribute('data-period'); datesEdited(); render(); break;
            case 'scope':
                S.offer.scope = el.getAttribute('data-scope'); touch(); render(); break;
            case 'quick':
                chooseTemplate(el.getAttribute('data-template')); break;
            case 'quick-again':
                quickOpen = true; render(['[data-on="quick"][data-template="' + lastTemplate + '"]', '[data-on="quick"]']); break;
            case 'quick-cancel':
                quickOpen = false; render(['[data-on="quick-again"]']); break;
            case 'save':
                save(); break;
            case 'delete':
                remove(); break;
            case 'duplicate':
                if (!isNew) { window.location.href = C.edit_url + '?duplicate=' + S.offer.id; }
                break;
            case 'keycodes-generate':
                generateKeyCodes(el); break;
            case 'keycodes-delete':
                deleteKeyCodes(el); break;
        }
    });
    // Select2 and the datepicker announce their changes through jQuery, and a
    // jQuery-triggered event never reaches a native listener; so when jQuery
    // is on the page the change handler is bound through it (it sees native
    // events as well), and natively otherwise.
    function onChange(el) {
        var on = el.getAttribute('data-on');
        var i = parseInt(el.getAttribute('data-index'), 10);
        rowEdited(on, i);
        // A pick in a row's select redraws the row: focus goes back to the
        // same select (or its combobox toggle), else to the row's remove
        // button when the select is gone.
        var same = [focusKey(el), rowRemoveKey(on.indexOf('cond-') === 0 ? 'condition' : 'action', i)];
        switch (on) {
            case 'cond-product-add':
                if (el.value) { S.conditions[i].product_ids.push(parseInt(el.value, 10)); touch(); render(same); }
                break;
            case 'cond-group-add':
                if (el.value) { S.conditions[i].group_ids.push(parseInt(el.value, 10)); touch(); render(same); }
                break;
            case 'cond-contact-group':
                S.conditions[i].group_id = parseInt(el.value, 10) || 0; touch(); render(same); break;
            case 'cond-mode':
                S.conditions[i].mode = el.value;
                if (!(S.conditions[i].days >= 1)) { S.conditions[i].days = 30; }
                touch(); render(same); break;
            case 'act-product':
                S.actions[i].product_id = parseInt(el.value, 10) || 0; touch(); render(same); break;
            case 'act-group':
                S.actions[i].group_id = parseInt(el.value, 10) || 0; touch(); render(same); break;
            case 'act-repeat':
                S.actions[i].repeat = el.checked; touch(); render(same); break;
            case 'act-group-only':
                S.actions[i].group = el.checked; touch(); render(same); break;
            case 'act-method-add':
                if (el.value) { S.actions[i].shipping_method_ids.push(parseInt(el.value, 10)); touch(); render(same); }
                break;
            case 'enabled':
                S.offer.enabled = el.checked ? 1 : 0; touch(); renderSummary(); break;
            case 'require-code':
                S.offer.require_code = el.checked ? 1 : 0; touch(); renderHeader(); renderSummary(); break;
            case 'upsell':
                S.offer.upsell.enabled = el.checked ? 1 : 0; touch(); renderOptions(); renderSummary(); break;
            case 'upsell-page':
                S.offer.upsell.page_id = parseInt(el.value, 10) || 0; touch(); break;
            case 'best':
                S.offer.only_apply_best_offer = el.checked ? 1 : 0; touch(); renderSummary(); break;
            case 'multiple':
                S.offer.multiple_recipients = el.checked ? 1 : 0; touch(); break;
            case 'start':
                S.offer.start_date = displayToIso(el.value); datesEdited(); renderOptions(); renderSummary(); break;
            case 'end':
                S.offer.end_date = displayToIso(el.value); datesEdited(); renderOptions(); renderSummary(); break;
        }
    }
    if (window.jQuery) {
        jQuery(root).on('change', '[data-on]', function () { onChange(this); });
    } else {
        root.addEventListener('change', function (e) {
            var el = e.target.closest('[data-on]');
            if (el) { onChange(el); }
        });
    }
    root.addEventListener('input', function (e) {
        var el = e.target.closest('[data-on]');
        if (!el) { return; }
        var on = el.getAttribute('data-on');
        var i = parseInt(el.getAttribute('data-index'), 10);
        rowEdited(on, i);
        switch (on) {
            case 'code':
                S.offer.code = el.value; touch();
                delete serverErrors['offer.code'];
                renderCodeError();
                renderCodeFollow();
                renderSummary(); break;
            case 'description':
                S.offer.description = el.value; touch(); break;
            case 'cond-amount':
                S.conditions[i].amount = inputToCents(el.value); touch(); soft(); break;
            case 'cond-quantity':
                S.conditions[i].quantity = count(el.value); touch(); soft(); break;
            case 'cond-days':
                S.conditions[i].days = count(el.value); touch(); soft(); break;
            case 'cond-total-limit':
                S.conditions[i].total_limit = count(el.value); touch(); soft(); break;
            case 'cond-customer-limit':
                S.conditions[i].customer_limit = count(el.value); touch(); soft(); break;
            case 'tier-min':
                S.actions[i].tiers[parseInt(el.getAttribute('data-tier'), 10)].min = inputToCents(el.value); touch(); soft(); break;
            case 'tier-percent':
                S.actions[i].tiers[parseInt(el.getAttribute('data-tier'), 10)].percent = pct(el.value); touch(); soft(); break;
            case 'act-value':
                S.actions[i].value = S.actions[i].unit === 'amount' ? inputToCents(el.value) : pct(el.value); touch(); soft(); break;
            case 'act-quantity':
                S.actions[i].quantity = count(el.value); touch(); soft(); break;
            case 'upsell-message':
                S.offer.upsell.message = el.value; touch(); break;
            case 'upsell-subtotal':
                S.offer.upsell.trigger_subtotal = inputToCents(el.value); touch();
                delete serverErrors['offer.upsell.trigger_subtotal'];
                renderOptions(); renderSummary(); break;
            case 'upsell-quantity':
                S.offer.upsell.trigger_quantity = count(el.value); touch();
                delete serverErrors['offer.upsell.trigger_quantity'];
                renderOptions(); renderSummary(); break;
            case 'upsell-button':
                S.offer.upsell.button_label = el.value; touch(); break;
            case 'start':
                S.offer.start_date = displayToIso(el.value); datesEdited(); renderSummary(); break;
            case 'end':
                S.offer.end_date = displayToIso(el.value); datesEdited(); renderSummary(); break;
        }
    });
    // What a product list's search found: kept, so that a pick can be named,
    // and without the products the condition holds already.
    root.addEventListener('pgfields:results', function (e) {
        var on = e.target.getAttribute('data-on');
        if (on !== 'cond-product-add' && on !== 'act-product') { return; }
        e.detail.results.forEach(function (p) {
            if (!productLabel(p.id)) { PRODUCTS.push(p); }
        });
        if (on === 'cond-product-add') {
            var held = S.conditions[parseInt(e.target.getAttribute('data-index'), 10)].product_ids;
            e.detail.results = e.detail.results.filter(function (p) { return held.indexOf(p.id) < 0; });
        }
    });
    window.addEventListener('beforeunload', function (e) {
        if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });

    function addCondition(type) {
        if (!CONDITION_TYPES[type] || S.conditions.some(function (c) { return c.type === type; })) { return; }
        if (type === 'subtotal') { S.conditions.push({ type: 'subtotal', amount: 0 }); }
        if (type === 'products') { S.conditions.push({ type: 'products', product_ids: [], quantity: 1 }); }
        if (type === 'product group') { S.conditions.push({ type: 'product group', group_ids: [], quantity: 1 }); }
        if (type === 'cart quantity') { S.conditions.push({ type: 'cart quantity', quantity: 2 }); }
        // One per customer is what this condition is nearly always for.
        if (type === 'usage limit') { S.conditions.push({ type: 'usage limit', total_limit: 0, customer_limit: 1 }); }
        if (type === 'new customer') { S.conditions.push({ type: 'new customer', mode: 'no_orders', days: 30 }); }
        if (type === 'contact group') { S.conditions.push({ type: 'contact group', group_id: 0 }); }
        // The menu item that was pressed is rewritten, so focus goes to the
        // new row.
        touch(); render([firstField('condition', S.conditions.length - 1), addButton('condition')]);
    }
    function addAction(type) {
        if (!ACTION_TYPES[type]) { return; }
        var a = newAction(type, {});
        if (type === 'add product') { a.quantity = 1; a.value = 100; }
        if (type === 'discount shipping') { a.value = 100; a.shipping_method_ids = allMethods(); }
        S.actions.push(a);
        touch(); render([firstField('action', S.actions.length - 1), addButton('action')]);
    }
    // The templates on an empty offer: they fill rows, nothing more.
    // One place that knows the shape of an action row, so a template says what
    // it means instead of repeating ten defaults.
    function newAction(type, props) {
        var a = { id: 0, type: type, value: 0, unit: 'percent', target: 'product',
                  product_id: 0, group_id: 0, repeat: false, group: false, quantity: 0, tiers: [], shipping_method_ids: [] };
        for (var k in props) { if (Object.prototype.hasOwnProperty.call(props, k)) { a[k] = props[k]; } }
        return a;
    }
    function allMethods() {
        return METHODS.map(function (m) { return m.id; });
    }
    // A template over rows already in the offer replaces them, so the panel's
    // confirm asks first; on an empty offer it fills the rows at once.
    function chooseTemplate(key) {
        if (!S.conditions.length && !S.actions.length) { quickStart(key); return; }
        var ask = window.pgConfirm
            ? window.pgConfirm({ look: 'a', afterClose: true, title: L.templateReplaceTitle, message: L.templateReplaceMessage, confirmText: L.templateReplaceButton, cancelText: L.cancelButton, variant: 'primary' })
            : Promise.resolve(window.confirm(L.templateReplaceTitle + '\n' + L.templateReplaceMessage));
        ask.then(function (ok) { if (ok) { quickStart(key); } });
    }
    // The server's messages for rows that a template takes away.
    function dropListErrors() {
        Object.keys(serverErrors).forEach(function (k) {
            if (/^(conditions|actions)\./.test(k)) { delete serverErrors[k]; }
        });
    }
    function quickStart(key) {
        var firstProduct = D.first_product || 0;
        // A group under another is the likelier campaign target: the top of
        // the tree is usually "All product groups", with no product of its own.
        var firstGroup = 0;
        for (var gi = 0; gi < GROUPS.length; gi++) {
            if (GROUPS[gi].label.indexOf('\u203a') >= 0) { firstGroup = GROUPS[gi].id; break; }
        }
        if (!firstGroup && GROUPS.length) { firstGroup = GROUPS[0].id; }
        var hadRows = S.conditions.length > 0 || S.actions.length > 0;
        templateChosen = true;
        quickOpen = false;
        lastTemplate = key;
        // A template replaces the rows only; the code, the message and the
        // options stay as they are.
        S.conditions = [];
        S.actions = [];
        dropListErrors();
        // Picking a second template must not leave the first one's trigger
        // behind: only the two code templates ask the customer to type
        // something, so the switch is set from the template rather than left
        // as it was found.
        S.offer.require_code = (key === 'code' || key === 'oncecode') ? 1 : 0;
        if (key === 'blank') {
            if (hadRows) { touch(); }
            render(['#pg-if-code']);
            return;
        }
        // ── the plain ones ───────────────────────────────────────────────
        if (key === 'code') {
            S.offer.require_code = 1;
            S.actions = [newAction('discount order', { value: 10 })];
        } else if (key === 'basket') {
            S.conditions = [{ type: 'subtotal', amount: 50000 }];
            S.actions = [newAction('discount order', { value: 10 })];
        } else if (key === 'shipping') {
            S.conditions = [{ type: 'subtotal', amount: 25000 }];
            S.actions = [newAction('discount shipping', { value: 100, shipping_method_ids: allMethods() })];
        } else if (key === 'gift') {
            S.conditions = [{ type: 'products', product_ids: firstProduct ? [firstProduct] : [], quantity: 2 }];
            S.actions = [newAction('add product', { value: 100, quantity: 1 })];
        } else if (key === 'product') {
            S.actions = [newAction('discount product', { value: 10 })];
        } else if (key === 'group') {
            S.actions = [newAction('discount product', { value: 15, target: 'group', group_id: firstGroup })];

        // ── buy-and-get ──────────────────────────────────────────────────
        } else if (key === 'cheapest') {
            S.conditions = [{ type: 'cart quantity', quantity: 2 }];
            S.actions = [newAction('discount product', { value: 100, target: 'cheapest' })];
        } else if (key === 'groupcheapest') {
            S.conditions = [{ type: 'product group', group_ids: firstGroup ? [firstGroup] : [], quantity: 3 }];
            S.actions = [newAction('discount product', { value: 100, target: 'cheapest', group: true })];
        } else if (key === 'bigcart') {
            S.conditions = [{ type: 'cart quantity', quantity: 3 }];
            S.actions = [newAction('discount shipping', { value: 100, shipping_method_ids: allMethods() })];
        } else if (key === 'tiered') {
            S.actions = [newAction('discount order', {
                value: 5,
                tiers: [{ min: 10000, percent: 5 }, { min: 25000, percent: 10 }, { min: 50000, percent: 20 }]
            })];

        // ── who, and how often ───────────────────────────────────────────
        } else if (key === 'welcome') {
            // A welcome discount that a customer can take twice is not a
            // welcome discount, so the limit comes with it.
            S.conditions = [
                { type: 'new customer', mode: 'no_orders', days: 30 },
                { type: 'usage limit', total_limit: 0, customer_limit: 1 }];
            S.actions = [newAction('discount order', { value: 15 })];
        } else if (key === 'oncecode') {
            S.offer.require_code = 1;
            S.conditions = [{ type: 'usage limit', total_limit: 0, customer_limit: 1 }];
            S.actions = [newAction('discount order', { value: 15 })];
        } else if (key === 'firstorders') {
            S.conditions = [{ type: 'usage limit', total_limit: 100, customer_limit: 1 }];
            S.actions = [newAction('discount order', { value: 20 })];
        } else if (key === 'groupbuy') {
            S.conditions = [{ type: 'product group', group_ids: firstGroup ? [firstGroup] : [], quantity: 1 }];
            S.actions = [newAction('discount order', { value: 10 })];
        }
        // The template cards hide once a template is chosen, the pressed one
        // with them: focus goes to the first row it filled.
        touch(); render([firstField('condition', 0), firstField('action', 0), '#pg-if-code']);
    }

    // Codes the customer types instead of the offer code. The offer does not
    // need them; this is one button and a count, and the key code screen keeps
    // the rest.
    function generateKeyCodes(button) {
        if (isNew) { return; }
        if (dirty) { toast(L.saveFirstCodes, 'warning'); return; }
        // The stepper keeps the field in range while it is clicked, but the
        // field is typeable, so the value is clamped here as well. The server
        // clamps it again.
        var quantity = parseInt($('#pg-if-keycodes-quantity').value, 10) || 1;
        if (quantity < 1) { quantity = 1; }
        if (quantity > 100) { quantity = 100; }
        $('#pg-if-keycodes-quantity').value = quantity;
        button.disabled = true;
        api({ type: 'offer_key_codes', id: S.offer.id, quantity: quantity })
            .then(function (res) {
                button.disabled = false;
                if (res.status !== 'success') { toast(res.message || L.requestFailed, 'danger'); return; }
                C.key_code_count = res.count;
                renderHeader();
                var box = $('#pg-if-keycodes-new');
                $('#pg-if-keycodes-list').value = (res.codes || []).join('\n');
                show(box, (res.codes || []).length > 0);
                toast(res.message, 'success');
            })
            .catch(function () { button.disabled = false; toast(L.requestFailed, 'danger'); });
    }

    // Removes every key code that hangs off this offer's code. Permanent, so
    // it asks first and names the number it is about to remove.
    function deleteKeyCodes(button) {
        if (isNew || !(C.key_code_count > 0)) { return; }
        var go = function () {
            button.disabled = true;
            api({ type: 'offer_key_codes_delete', id: S.offer.id })
                .then(function (res) {
                    button.disabled = false;
                    if (res.status !== 'success') { toast(res.message || L.requestFailed, 'danger'); return; }
                    C.key_code_count = res.count;
                    show($('#pg-if-keycodes-new'), false);
                    $('#pg-if-keycodes-list').value = '';
                    var lost = !document.activeElement || document.activeElement === document.body || document.activeElement === button;
                    renderHeader();
                    // The Delete button hides with no codes left to delete.
                    if (lost) { restoreFocus(['[data-on="keycodes-generate"]', '#pg-if-keycodes-quantity'], true); }
                    toast(res.message, 'success');
                })
                .catch(function () { button.disabled = false; toast(L.requestFailed, 'danger'); });
        };
        var message = fmt(L.keyCodesDeleteConfirm, [C.key_code_count]);
        if (window.pgConfirm) {
            window.pgConfirm({ look: 'a', afterClose: true, title: L.keyCodesDeleteTitle, message: message, confirmText: L.deleteButton, cancelText: L.cancelButton, variant: 'danger' })
                .then(function (ok) { if (ok) { go(); } });
        } else if (window.confirm(message)) {
            go();
        }
    }

    // ── server ───────────────────────────────────────────────────────────
    function api(body) {
        body.action = 'offer_editor';
        // The page may have been open since before the form token was
        // renewed: the keeper sends the request again with the new one.
        return window.pgPanelToken.ask(function () {
            body.token = window.software_token || D.token;
            return fetch(C.api_url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(body)
            }).then(function (r) { return r.json(); });
        });
    }
    function toast(message, variant) {
        if (window.pgToast) { window.pgToast({ message: message, variant: variant || 'info' }); }
        else if (variant === 'danger') { window.alert(message); }
    }
    var saving = false;
    function save() {
        if (saving || hardErrorCount() > 0) { return; }
        saving = true;
        var btn = $('#pg-if-save');
        btn.disabled = true;
        serverErrors = {};
        api({ type: 'offer_save', offer: S.offer, conditions: S.conditions, actions: S.actions, opened: S.opened })
            .then(function (res) {
                saving = false;
                if (res.status === 'success') {
                    // The screen is done: the list is where the operator goes
                    // next, and it shows the offer they just wrote.
                    dirty = false;
                    window.location.href = C.list_url;
                } else {
                    serverErrors = res.errors || {};
                    render();
                    btn.disabled = false;
                    toast(res.message || L.requestFailed, 'danger');
                }
            })
            .catch(function () {
                saving = false;
                btn.disabled = false;
                toast(L.requestFailed, 'danger');
            });
    }
    function remove() {
        if (isNew) { return; }
        var go = function () {
            api({ type: 'offer_delete', id: S.offer.id }).then(function (res) {
                if (res.status === 'success') {
                    dirty = false;
                    window.location.href = C.list_url;
                } else {
                    toast(res.message || L.requestFailed, 'danger');
                }
            }).catch(function () { toast(L.requestFailed, 'danger'); });
        };
        if (window.pgConfirm) {
            window.pgConfirm({ look: 'a', afterClose: true, title: L.deleteTitle, message: L.deleteConfirm, confirmText: L.deleteButton, cancelText: L.cancelButton, variant: 'danger' })
                .then(function (ok) { if (ok) { go(); } });
        } else if (window.confirm(L.deleteConfirm)) {
            go();
        }
    }

    // The offer was changed elsewhere while it is open here
    // (pg_record_follow.js): with nothing typed the editor draws the page's
    // own data again, with something typed a line says so.
    root.pgRecordScreen = {
        typed: function () { return dirty || saving; },
        follow: function (fresh) {
            var el = fresh.getElementById('pg-offer-editor-data');
            if (!el) { return false; }
            if (el.textContent === dataEl.textContent) { return null; }
            dataEl.textContent = el.textContent;
            D = JSON.parse(el.textContent);
            S = D.state;
            C = D.context;
            PRODUCTS = D.products;
            METHODS = D.shipping_methods;
            GROUPS = D.product_groups || [];
            CONTACT_GROUPS = D.contact_groups || [];
            serverErrors = {};
            render();
        },
        gone: function () {
            dirty = false;
            // Its buttons are no submit buttons.
            $$('[data-on="save"], [data-on="delete"]').forEach(function (el) { el.disabled = true; show(el, false); });
        }
    };

    render();
})();
