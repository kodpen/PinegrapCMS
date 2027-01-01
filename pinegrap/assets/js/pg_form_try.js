/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Try the form" on the designer canvas: window.PgFormTry.
 *
 * The pure half of the designer part 'formtry'
 * (assets/js/style_designer_formtry.js). plan() reads a Custom Form
 * widget's tree once: its fields with their "Shown when" and "Required
 * when" rules, the row each field's controls stand in, the field groups and
 * steps with "Show this group if" / "Show this step if", the steps of a
 * stepped form and the designed step buttons. verdict() decides, for the
 * answers typed, which fields, groups and steps are hidden and which fields
 * are required, as the site does (pg_cf_validation_script(),
 * pg_cf_shown_when_hidden()): worked out from "all shown", a hidden field
 * answering nothing, only ever hiding more, so a cycle cannot flip. The
 * rules themselves are decided by window.PgFormRules
 * (assets/js/pg_form_rules.js), the site's own twin. A condition on a field
 * only staff see is left out of the rule of a field, a group or a step
 * visitors see, as the site does (pg_cf_rule_field_rows()).
 *
 * The tree is read through an accessor object `A`, so this file knows no
 * designer internals: fields(root) -> [{key, members, office_use_only}], rules(node),
 * isControl(node), name(node), isBreak(node), section(node), flag(node).
 * tests/form_try_canvas_test.php runs it under Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    function kids(n) {
        return (n && Array.isArray(n.children)) ? n.children : [];
    }

    function key(name) {
        return String(name === undefined || name === null ? '' : name).trim().toLowerCase();
    }

    // Every node under `top` (itself included), depth first.
    function each(top, fn) {
        (function walk(n, parent) {
            if (!n || typeof n !== 'object') return;
            fn(n, parent);
            kids(n).forEach(function (c) { walk(c, n); });
        })(top, null);
    }

    // The keys of the fields whose controls stand under the nodes `list`.
    function keysIn(list, A) {
        var out = [];
        list.forEach(function (top) {
            each(top, function (n) {
                if (!A.isControl(n)) return;
                var k = key(A.name(n));
                if (k && out.indexOf(k) === -1) out.push(k);
            });
        });
        return out;
    }

    // A rule as it is asked, null when nothing of it is: `seen` (visitors see
    // what it belongs to) leaves out its conditions on the fields `staff`.
    function asked(rule, staff, seen) {
        if (!rule || typeof rule !== 'object') return null;
        if (!seen) return rule;
        var open = function (c) { return !(c && staff[key(c.field)]); };
        if (!Array.isArray(rule.conds)) return open(rule) ? rule : null;
        var left = rule.conds.filter(open);
        return left.length ? { join: rule.join, conds: left } : null;
    }

    // The steps of the first container holding a step break, as the site
    // makes them (pg_cf_step_groups()): what stands before the first break
    // stays above every step, a step with nothing in it is left out. The
    // designed step buttons are no step's content. null without a break.
    function stepsOf(top, A) {
        var box = null;
        each(top, function (n) {
            if (!box && kids(n).some(function (c) { return A.isBreak(c); })) box = n;
        });
        if (!box) return null;
        var steps = [], cur = null, before = [];
        kids(box).forEach(function (c) {
            if (A.isBreak(c)) {
                if (cur && cur.kids.length) steps.push(cur);
                cur = { brk: c, kids: [] };
            } else if (A.section(c) === 'form_step_nav') {
                return;
            } else if (cur) {
                cur.kids.push(c);
            } else {
                before.push(c);
            }
        });
        if (cur && cur.kids.length) steps.push(cur);
        return { box: box, steps: steps, before: before };
    }

    // The row of a control: the largest box around it holding no control of
    // another field, up to the widget's root or the stepped container
    // (the site's row, pg_cf_validation_script()).
    function rowOf(ctrl, parents, stop, A) {
        var own = key(A.name(ctrl)), row = ctrl, p = parents.get(ctrl);
        while (p && p !== stop.root && p !== stop.box) {
            var other = false;
            each(p, function (n) {
                if (other || !A.isControl(n)) return;
                var k = key(A.name(n));
                if (k && k !== own) other = true;
            });
            if (other) break;
            row = p;
            p = parents.get(p);
        }
        return row;
    }

    // The canvas form `top` as the parts the switch acts on.
    function plan(top, A) {
        var parents = new Map();
        each(top, function (n, parent) { if (parent) parents.set(n, parent); });
        var st = stepsOf(top, A);
        var stop = { root: top, box: st ? st.box : null };
        var all = A.fields(top) || [], staff = {};
        all.forEach(function (f) { if (f.office_use_only) staff[key(f.key)] = true; });
        var fields = all.map(function (f) {
            var lead = f.members[0];
            var rules = A.rules(lead) || {};
            var rows = [];
            f.members.forEach(function (m) {
                var r = rowOf(m, parents, stop, A);
                if (rows.indexOf(r) === -1) rows.push(r);
            });
            return { key: key(f.key), members: f.members.slice(), rows: rows,
                shown: asked(rules.shown_when, staff, !f.office_use_only),
                required: asked(rules.required_when, staff, !f.office_use_only) };
        });

        var stepped = !!(st && st.steps.length > 1);
        var groups = [];
        // Visitors see a group or a step that holds a field they see, or no
        // field at all (pg_cf_nodes_seen()).
        var hold = function (rule, nodes, keys, step) {
            var seen = !keys.length || keys.some(function (k) { return !staff[k]; });
            rule = asked(rule, staff, seen);
            if (rule) groups.push({ rule: rule, nodes: nodes, keys: keys, step: step });
        };
        each(top, function (n) {
            if (A.isControl(n)) return;
            var rule = (A.rules(n) || {}).shown_when;
            if (!rule || typeof rule !== 'object') return;
            if (A.isBreak(n)) {
                // Only a break opening a step of the stepped container
                // carries a rule; one anywhere else hides nothing.
                var k = st ? st.steps.map(function (s) { return s.brk; }).indexOf(n) : -1;
                if (k === -1) return;
                var nodes = [n].concat(st.steps[k].kids);
                hold(rule, nodes, keysIn(st.steps[k].kids, A), stepped ? k : -1);
                return;
            }
            hold(rule, [n], keysIn([n], A), -1);
        });

        // Breaks the site leaves out: every break that opens no step.
        var opening = st ? st.steps.map(function (s) { return s.brk; }) : [];
        var dropped = [];
        each(top, function (n) {
            if (A.isBreak(n) && opening.indexOf(n) === -1) dropped.push(n);
        });

        var nav = null;
        each(top, function (n) {
            if (nav || A.section(n) !== 'form_step_nav') return;
            nav = { node: n, back: [], next: [] };
            each(n, function (b) {
                if (A.flag(b) === 'has_prev_step') nav.back.push(b);
                if (A.flag(b) === 'has_next_step') nav.next.push(b);
            });
        });

        return {
            fields: fields,
            groups: groups,
            steps: stepped ? st.steps : [],
            box: stepped ? st.box : null,
            dropped: dropped,
            nav: stepped ? nav : null
        };
    }

    // Which fields, groups and steps the answers hide, and which fields are
    // required. `answers` is keyed by field key, each a list of the values
    // given (ticked or chosen ones only); `R` is window.PgFormRules.
    // Returns {off: {key: true}, groupOff: [bool], stepOff: [bool],
    // required: {key: bool}} (required only for a field with a rule).
    function verdict(p, answers, R) {
        var off = {}, groupOff = [], more = true, guard = 0;
        var values = function () {
            var m = {};
            Object.keys(answers || {}).forEach(function (k) { m[k] = off[k] ? [] : answers[k]; });
            p.fields.forEach(function (f) { if (!(f.key in m)) m[f.key] = []; });
            return m;
        };
        while (more && guard++ < 100) {
            more = false;
            var v = values();
            p.fields.forEach(function (f) {
                if (off[f.key] || !f.shown) return;
                if (R.ruleHolds(f.shown, v) === false) { off[f.key] = true; more = true; }
            });
            p.groups.forEach(function (g, i) {
                if (groupOff[i] || R.ruleHolds(g.rule, v) !== false) return;
                groupOff[i] = true;
                more = true;
                g.keys.forEach(function (k) { off[k] = true; });
            });
        }
        var stepOff = p.steps.map(function () { return false; });
        p.groups.forEach(function (g, i) {
            groupOff[i] = !!groupOff[i];
            if (g.step !== -1 && groupOff[i]) stepOff[g.step] = true;
        });
        var required = {}, last = values();
        p.fields.forEach(function (f) {
            if (f.required) required[f.key] = !off[f.key] && R.ruleHolds(f.required, last) === true;
        });
        return { off: off, groupOff: groupOff, stepOff: stepOff, required: required };
    }

    var api = { plan: plan, verdict: verdict };

    if ((typeof module === 'object') && module.exports) {
        module.exports = api;
    }

    if (root) {
        root.PgFormTry = api;
    }
}((typeof window !== 'undefined') ? window : null));
