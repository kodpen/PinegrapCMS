/**
 * Pinegrap - Enterprise Website Platform
 *
 * Designed form rules: window.PgFormRules.
 *
 * The browser twin of the PHP rule verdict (pg_cf_rule_holds() in
 * includes/fn/custom_form.php): whether a "Shown when" or "Required when"
 * rule holds for the answers of the fields it names, and where a step stands
 * among the steps a rule leaves (stepPlace()), and the first day a date box
 * takes beside another date (firstDay()). Pure; the site script
 * (pg_cf_validation_script()) carries it inline, and
 * tests/custom_form_rule_shape_test.php runs it under Node against the same
 * vectors file as the PHP (tests/fixtures/form_rules/vectors.json).
 *
 * A rule is {"join": "all"|"any", "conds": [{"field", "op", "answers"}]} or
 * the first shape {"field", "answers"}, read as one "is" condition. The
 * answers given are keyed by the condition's field, trimmed and lower-cased;
 * a field with no entry is gone and its condition asks nothing.
 *
 * On a page it also holds a number field to the min and max its design gives:
 * the field is a text box (pg_coll_input_attrs()), which has no bounds of its
 * own, so the browser's own words for them come from a number box beside it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    var NUM = /^[+-]?(?:\d+(?:[.,]\d*)?|[.,]\d+)$/;
    var DAY = /^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?)?$/;
    var TIME = /^\d{2}:\d{2}(?::\d{2})?$/;

    function norm(v) {
        return String(v).trim().toLowerCase();
    }

    // A value as a list of its trimmed texts: a box group or a multiple
    // pick list gives a list, any other field one text.
    function texts(v) {
        var out = [];
        if (v === null || v === undefined) return out;
        (Array.isArray(v) ? v : [v]).forEach(function (x) {
            var t = typeof x;
            if (t === 'string' || t === 'number') out.push(String(x).trim());
        });
        return out;
    }

    // -1, 0 or 1 for two numbers, two ISO dates or two times of day (HH:MM,
    // seconds optional), null for anything else.
    function compare(a, b) {
        if (NUM.test(a) && NUM.test(b)) {
            var x = parseFloat(a.replace(',', '.')), y = parseFloat(b.replace(',', '.'));
            return (x < y) ? -1 : ((x > y) ? 1 : 0);
        }
        if ((DAY.test(a) && DAY.test(b)) || (TIME.test(a) && TIME.test(b))) {
            a = a.replace('T', ' ');
            b = b.replace('T', ' ');
            return (a < b) ? -1 : ((a > b) ? 1 : 0);
        }
        return null;
    }

    // Whether one condition holds for the value of its field.
    function condHolds(cond, value) {
        var vals = texts(value), answers = texts(cond.answers), op = cond.op || 'is';
        if (op === 'filled') {
            return vals.some(function (v) { return v !== ''; });
        }
        if (op === 'gt' || op === 'lt') {
            if (!answers.length) return false;
            return vals.some(function (v) {
                var c = compare(v, answers[0]);
                return (c !== null) && (c === ((op === 'gt') ? 1 : -1));
            });
        }
        var want = answers.map(norm);
        var is = vals.some(function (v) { return want.indexOf(v.toLowerCase()) !== -1; });
        return (op === 'is_not') ? !is : is;
    }

    // A rule of either shape as {join, conds}.
    function conds(rule) {
        if (!rule || typeof rule !== 'object') return {join: 'all', conds: []};
        if (Array.isArray(rule.conds)) {
            return {join: (rule.join === 'any') ? 'any' : 'all', conds: rule.conds.filter(function (c) { return c && typeof c === 'object'; })};
        }
        if (rule.field !== undefined) {
            return {join: 'all', conds: [{field: rule.field, op: 'is', answers: rule.answers}]};
        }
        return {join: 'all', conds: []};
    }

    // true or false, or null when no condition names a field that is there
    // (the rule asks nothing).
    function ruleHolds(rule, values) {
        var r = conds(rule), seen = 0, any = false, all = true;
        values = values || {};
        r.conds.forEach(function (c) {
            var k = norm(c.field === undefined ? '' : c.field);
            if (!Object.prototype.hasOwnProperty.call(values, k) || values[k] === null || values[k] === undefined) return;
            var h = condHolds(c, values[k]);
            seen++;
            any = any || h;
            all = all && h;
        });
        if (!seen) return null;
        return (r.join === 'any') ? any : all;
    }

    // The first day a date box takes (its `min`) beside `other`, the answer of
    // the date field it may not come before: that day, or the next one when
    // the same day is not allowed, but never before `first`, the day drawn on
    // the box. `timed` is a date and time box; beside another one the moment
    // counts, and the next one is a minute later. Reckoned in UTC, so no
    // visitor's clock change moves a day.
    function firstDay(other, same, timed, first) {
        var m = /^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/.exec(String(other || '')), whole = !!(m && timed && m[4]);
        first = String(first || '');
        if (!m) return first;
        var d = new Date(0);
        d.setUTCFullYear(+m[1], +m[2] - 1, +m[3]);
        if (whole) d.setUTCHours(+m[4], +m[5]);
        if (!same) d.setTime(d.getTime() + (whole ? 60000 : 86400000));
        if (isNaN(d.getTime()) || d.getUTCFullYear() > 9999) return first;
        var iso = d.toISOString().slice(0, timed ? 16 : 10);
        return (iso > first) ? iso : first;
    }

    // Where step i stands among the steps a rule leaves (off[k] true for a
    // step "Show this step if" hides): {n, of} for "Step n of m", and the
    // indexes of the shown steps before and after it (-1 when none). A
    // hidden step i takes the place of the first shown step after it, else
    // before it; with every step hidden, i stands alone.
    function stepPlace(off, i) {
        var shown = [], prev = -1, next = -1, at = -1, k;
        off = off || [];
        for (k = 0; k < off.length; k++) {
            if (off[k]) continue;
            shown.push(k);
            if (k < i) prev = k;
            if (k > i && next === -1) next = k;
            if (k === i) at = shown.length;
        }
        if (at === -1) {
            var to = (next !== -1) ? next : prev;
            if (to === -1) return {n: 1, of: 1, prev: -1, next: -1, to: i};
            var p = stepPlace(off, to);
            p.to = to;
            return p;
        }
        return {n: at, of: shown.length, prev: prev, next: next, to: i};
    }

    // A typed number as the server reads it (pg_submitted_form_import_number()):
    // the last of the two marks is the decimal, a lone comma before three
    // digits groups thousands where the page writes a decimal point. '' for
    // what is no number, which the server answers in the page's language.
    function typedNumber(text, mark) {
        var t = String(text).replace(/[\s\u00a0'\u2019]/g, '');
        if (!/^[-+]?[0-9.,]+$/.test(t) || !/[0-9]/.test(t)) return '';
        var dot = t.lastIndexOf('.'), comma = t.lastIndexOf(',');
        if (dot !== -1 && comma !== -1) {
            t = (dot > comma) ? t.replace(/,/g, '') : t.replace(/\./g, '').replace(',', '.');
        } else if (/^[-+]?[1-9][0-9]{0,2}([.,])[0-9]{3}(?:\1[0-9]{3})+$/.test(t)
            || (mark !== ',' && /^[-+]?[1-9][0-9]{0,2},[0-9]{3}$/.test(t))) {
            t = t.replace(/[.,]/g, '');
        } else {
            t = t.replace(',', '.');
        }
        t = t.replace(/^\+/, '');
        return /^-?(?:[0-9]+\.?[0-9]*|\.[0-9]+)$/.test(t) ? String(parseFloat(t)) : '';
    }

    // The browser's sentence for a number outside a control's min and max,
    // '' when it fits them.
    function boundsMessage(control) {
        // 250.000 beside a decimal comma can be read two ways: the server
        // asks which, a sentence about min or max would only mislead.
        if (control.getAttribute('data-pg-number') === ',' && /^\s*[-+]?[1-9][0-9]{0,2}\.[0-9]{3}\s*$/.test(control.value)) return '';
        var probe = document.createElement('input');
        probe.type = 'number';
        probe.step = 'any';
        probe.min = control.getAttribute('min') || '';
        probe.max = control.getAttribute('max') || '';
        probe.value = typedNumber(control.value, control.getAttribute('data-pg-number'));
        return probe.validity.valid ? '' : probe.validationMessage;
    }

    function holdBounds(root) {
        Array.prototype.forEach.call(root.querySelectorAll('.pg-cf-form input[data-pg-number][min], .pg-cf-form input[data-pg-number][max]'), function (control) {
            control.setCustomValidity(boundsMessage(control));
        });
    }

    if (root && root.document) {
        // Before the form's own listeners, which read the verdict.
        ['input', 'change', 'submit'].forEach(function (type) {
            root.document.addEventListener(type, function () { holdBounds(root.document); }, true);
        });
        root.document.addEventListener('DOMContentLoaded', function () { holdBounds(root.document); });
    }

    var api = {conds: conds, condHolds: condHolds, ruleHolds: ruleHolds, stepPlace: stepPlace, firstDay: firstDay, typedNumber: typedNumber};

    if ((typeof module === 'object') && module.exports) {
        module.exports = api;
    }

    if (root) {
        root.PgFormRules = api;
    }
}((typeof window !== 'undefined') ? window : null));
