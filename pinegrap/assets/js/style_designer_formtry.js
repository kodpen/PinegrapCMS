/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the formtry part: "Try the form" on the canvas.
 *
 * While the switch on a Custom Form widget's band is on, the core draws the
 * widget with a green frame and the line "Trying the form. Nothing is
 * sent." and hands the drawn widget to apply(). The part then lets its
 * controls take clicks and typing and acts as the site does: "Shown when"
 * and "Show this group if" / "Show this step if" hide and disable, "Required
 * when" sets required, a stepped form shows one step with Back / Next (the
 * built-in samples or the designed step buttons) and checks a step before
 * Next. Submit checks the form and says that nothing is sent. What is
 * decided comes from window.PgFormTry (assets/js/pg_form_try.js) and the
 * site's own rule twin window.PgFormRules (assets/js/pg_form_rules.js), the
 * first two files of this part.
 *
 * Nothing typed enters the tree, the save or the Preview: the values live in
 * this part's memory only, so a redraw while trying keeps them, and drop()
 * forgets them when the switch goes off. A click inside the widget selects
 * nothing while trying. Its listeners sit on the drawn widget, so a redraw
 * or the switch going off leaves none behind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
StyleDesigner.definePart('formtry', function (K) {
    'use strict';

    var T = window.PgFormTry;
    var R = window.PgFormRules;
    var _sdT = K._sdT;

    var CONTROLS = 'input, select, textarea';

    // What was typed per widget (sid): {vals: {slot: value}, step: index}.
    var memory = {};

    // The tree read through the designer's own helpers (PgFormTry's `A`).
    var A = {
        fields: function (top) { return K._cfFieldsOf(top); },
        rules: function (n) { return K._cfRulesOf(n); },
        isControl: function (n) { return K._cfIsFormControl(n); },
        name: function (n) { return K._cfControlName(n); },
        isBreak: function (n) { return K._sdIsFormStepBreak(n); },
        section: function (n) { return (n && n.props && n.props._bindings && n.props._bindings.section) || ''; },
        flag: function (n) { return (n && n.props && n.props._bindings && n.props._bindings.eo_visible_if) || ''; }
    };

    // The drawn wrapper of a node inside the widget, or null.
    function elOf(inner, n) {
        if (!n || !n._id) return null;
        var id = (window.CSS && CSS.escape) ? CSS.escape(String(n._id)) : String(n._id).replace(/"/g, '\\"');
        return inner.querySelector('[data-sd-id="' + id + '"]');
    }

    // The control a control node draws (its wrapper may be the control).
    function ctrlOf(inner, n) {
        var el = elOf(inner, n);
        if (!el) return null;
        return el.matches(CONTROLS) ? el : el.querySelector(CONTROLS);
    }

    // A control's answer: the values given, ticked or chosen ones only.
    function valuesOf(c) {
        if (!c) return [];
        var t = String(c.type || '').toLowerCase();
        if (t === 'radio' || t === 'checkbox') return c.checked ? [c.value] : [];
        if (c.tagName === 'SELECT') {
            return Array.prototype.filter.call(c.options, function (o) { return o.selected; }).map(function (o) { return o.value; });
        }
        return [c.value];
    }

    function isSubmit(b) {
        if (!b) return false;
        var t = String(b.getAttribute('type') || '').toLowerCase();
        if (b.tagName === 'BUTTON') return t === '' || t === 'submit';
        return b.tagName === 'INPUT' && (t === 'submit' || t === 'image');
    }

    // One widget being tried: the plan, its drawn parts and the step shown.
    function Trial(inner, formTree, sid) {
        var p = T.plan(formTree, A);
        var mem = memory[sid] || (memory[sid] = { vals: {}, step: 0 });
        var self = { inner: inner, p: p, mem: mem };

        self.fields = p.fields.map(function (f) {
            return {
                f: f,
                ctrls: f.members.map(function (m) { return ctrlOf(inner, m); }).filter(Boolean),
                boxes: f.rows.map(function (r) { return elOf(inner, r); }).filter(Boolean)
            };
        });
        self.groups = p.groups.map(function (g) {
            return g.nodes.map(function (n) { return elOf(inner, n); }).filter(Boolean);
        });
        p.dropped.forEach(function (n) {
            var el = elOf(inner, n);
            if (el) el.classList.add('sd-cf-try-off');
        });

        // A stepped form: each step's drawn parts (its title and contents)
        // and the canvas's built-in samples: the progress before the first
        // step and the Back / Next under each step.
        self.steps = p.steps.map(function (s) {
            return [s.brk].concat(s.kids).map(function (n) { return elOf(inner, n); }).filter(Boolean);
        });
        self.navs = p.steps.map(function () { return null; });
        self.progress = null;
        var boxEl = self.steps.length && self.steps[0][0] ? self.steps[0][0].parentElement : null;
        if (boxEl) {
            var at = -1;
            Array.prototype.forEach.call(boxEl.children, function (el) {
                for (var k = 0; k < self.steps.length; k++) {
                    if (self.steps[k].indexOf(el) !== -1) { at = k; return; }
                }
                if (!el.classList.contains('sd-section-sample')) return;
                if (el.querySelector('.pg-cf-progress')) { self.progress = el; return; }
                if (at !== -1 && !self.navs[at]) self.navs[at] = el;
            });
        }
        [self.progress].concat(self.navs).forEach(function (el) {
            if (!el) return;
            el.removeAttribute('inert');
            el.style.pointerEvents = '';
            Array.prototype.forEach.call(el.querySelectorAll('[tabindex="-1"]'), function (b) { b.removeAttribute('tabindex'); });
        });
        self.navBack = p.nav ? p.nav.back.map(function (n) { return elOf(inner, n); }).filter(Boolean) : [];
        self.navNext = p.nav ? p.nav.next.map(function (n) { return elOf(inner, n); }).filter(Boolean) : [];
        return self;
    }

    // Every control of the widget with the slot its value is kept under.
    function slots(t) {
        var out = [];
        t.fields.forEach(function (x) {
            x.ctrls.forEach(function (c, i) { out.push({ c: c, slot: x.f.key + '#' + i }); });
        });
        return out;
    }

    function keep(t) {
        slots(t).forEach(function (s) {
            var c = s.c, ty = String(c.type || '').toLowerCase();
            if (ty === 'file' || ty === 'password') return;
            if (ty === 'radio' || ty === 'checkbox') t.mem.vals[s.slot] = !!c.checked;
            else if (c.tagName === 'SELECT') t.mem.vals[s.slot] = valuesOf(c);
            else t.mem.vals[s.slot] = c.value;
        });
    }

    function restore(t) {
        slots(t).forEach(function (s) {
            if (!Object.prototype.hasOwnProperty.call(t.mem.vals, s.slot)) return;
            var v = t.mem.vals[s.slot], c = s.c, ty = String(c.type || '').toLowerCase();
            if (ty === 'radio' || ty === 'checkbox') c.checked = !!v;
            else if (c.tagName === 'SELECT') Array.prototype.forEach.call(c.options, function (o) { o.selected = v.indexOf(o.value) !== -1; });
            else c.value = v;
        });
    }

    // The rules, the required marks and the step shown, from the answers.
    function sync(t) {
        var answers = {};
        t.fields.forEach(function (x) {
            var vals = [];
            x.ctrls.forEach(function (c) { vals = vals.concat(valuesOf(c)); });
            answers[x.f.key] = vals;
        });
        var v = T.verdict(t.p, answers, R);
        t.fields.forEach(function (x) {
            var h = !!v.off[x.f.key];
            x.boxes.forEach(function (el) { el.classList.toggle('sd-cf-try-off', h); });
            x.ctrls.forEach(function (c) {
                if (h && !c.disabled) { c.disabled = true; c.setAttribute('data-sd-try-off', ''); }
                else if (!h && c.hasAttribute('data-sd-try-off')) { c.disabled = false; c.removeAttribute('data-sd-try-off'); }
                if (Object.prototype.hasOwnProperty.call(v.required, x.f.key)) c.required = v.required[x.f.key];
            });
        });
        t.p.groups.forEach(function (g, i) {
            if (g.step !== -1) return;
            t.groups[i].forEach(function (el) { el.classList.toggle('sd-cf-try-off', v.groupOff[i]); });
        });
        t.stepOff = v.stepOff;
        place(t);
    }

    // Show the step asked for, or the shown step that takes its place.
    function place(t) {
        if (!t.steps.length) return;
        var at = R.stepPlace(t.stepOff, t.mem.step);
        t.mem.step = at.to;
        t.steps.forEach(function (els, k) {
            els.forEach(function (el) { el.classList.toggle('sd-cf-try-step-off', k !== at.to); });
        });
        t.navs.forEach(function (el, k) {
            if (el) el.classList.toggle('sd-cf-try-step-off', k !== at.to);
        });
        t.navBack.forEach(function (el) { el.classList.toggle('sd-cf-try-off', at.prev === -1); });
        t.navNext.forEach(function (el) { el.classList.toggle('sd-cf-try-off', at.next === -1); });
        t.at = at;
        K._sdFormStepSamplesShow(t.progress, t.navs, at, t.stepOff);
    }

    // The shown controls inside `els` that the browser would refuse.
    function firstWrong(t, els) {
        var bad = null;
        t.fields.forEach(function (x) {
            x.ctrls.forEach(function (c) {
                if (bad || c.disabled || !c.willValidate || c.checkValidity()) return;
                if (els && !els.some(function (el) { return el.contains(c); })) return;
                bad = c;
            });
        });
        return bad;
    }

    // A refused control: its step (Next) or the form (Submit) shows the
    // checks, as the site's was-validated does, and the control says why.
    function refuse(t, c, els) {
        K._sdFormChecksShow(els || [t.inner.querySelector('form') || t.inner]);
        if (c.focus) c.focus();
        if (c.reportValidity) c.reportValidity();
    }

    function go(t, to) {
        if (to === -1) return;
        if (to > t.mem.step) {
            var bad = firstWrong(t, t.steps[t.mem.step]);
            if (bad) { refuse(t, bad, t.steps[t.mem.step]); return; }
        }
        t.mem.step = to;
        place(t);
        var first = t.steps[t.at.to].map(function (el) { return el.querySelector(CONTROLS); }).filter(function (c) { return c && !c.disabled; })[0];
        if (first && first.focus) first.focus();
    }

    // Submit: the form is checked as on the site; when it would be sent,
    // the line under the button says that nothing is.
    function submit(t, btn) {
        var bad = firstWrong(t, null);
        if (bad) {
            for (var k = 0; k < t.steps.length; k++) {
                if (t.steps[k].some(function (el) { return el.contains(bad); })) { t.mem.step = k; place(t); break; }
            }
            refuse(t, bad);
            return;
        }
        var host = btn.closest('.sd-wrap') || btn;
        var note = host.nextElementSibling;
        if (!note || !note.classList.contains('sd-cf-try-sent')) {
            note = btn.ownerDocument.createElement('div');
            note.className = 'sd-cf-try-note sd-cf-try-sent';
            note.setAttribute('role', 'status');
            note.textContent = _sdT('Trying the form. Nothing is sent.');
            host.parentNode.insertBefore(note, host.nextSibling);
        } else {
            note.classList.remove('sd-cf-try-flash');
            void note.offsetWidth;
            note.classList.add('sd-cf-try-flash');
        }
    }

    function onClick(t, e) {
        var tg = e.target;
        if (!tg || !tg.closest || tg.closest('.sd-system-template-band')) return;
        e.stopPropagation();
        var a = tg.closest('a[href]');
        if (a) e.preventDefault();
        var btn = tg.closest('button, input[type="submit"], input[type="image"], input[type="button"]');
        if (!btn) return;
        var inNav = function (list) { return list.some(function (el) { return el.contains(btn); }); };
        var sample = btn.closest('.sd-section-sample');
        if (sample && t.navs.indexOf(sample) !== -1) {
            e.preventDefault();
            go(t, btn.getAttribute('data-sd-step') === 'back' ? t.at.prev : t.at.next);
        } else if (inNav(t.navBack)) {
            e.preventDefault();
            go(t, t.at.prev);
        } else if (inNav(t.navNext)) {
            e.preventDefault();
            go(t, t.at.next);
        } else if (isSubmit(btn)) {
            e.preventDefault();
            submit(t, btn);
        }
    }

    // Runs on the widget the core has just drawn while trying.
    function apply(inner, formTree, sid) {
        if (!inner || !formTree || !T || !R) return;
        var t = Trial(inner, formTree, sid);
        restore(t);
        sync(t);
        var stop = function (e) {
            if (e.target && e.target.closest && e.target.closest('.sd-system-template-band')) return;
            e.stopPropagation();
        };
        inner.addEventListener('click', function (e) { onClick(t, e); }, true);
        ['mousedown', 'dblclick', 'contextmenu', 'dragstart'].forEach(function (type) {
            inner.addEventListener(type, stop, true);
        });
        var changed = function () { keep(t); sync(t); };
        inner.addEventListener('input', changed);
        inner.addEventListener('change', changed);
    }

    // Off: the rows of the fields, the groups and the steps a "Shown when"
    // rule may hide are marked to be drawn at 55 % (board C3 line 2).
    function fade(inner, formTree) {
        if (!inner || !formTree || !T) return;
        var p = T.plan(formTree, A);
        var mark = function (n) {
            var el = elOf(inner, n);
            if (el) el.classList.add('sd-cf-rule-fade');
        };
        p.fields.forEach(function (f) { if (f.shown) f.rows.forEach(mark); });
        p.groups.forEach(function (g) { g.nodes.forEach(mark); });
    }

    // The switch went off: what was typed is forgotten.
    function drop(sid) {
        delete memory[sid];
    }

    return { apply: apply, drop: drop, fade: fade };
});
