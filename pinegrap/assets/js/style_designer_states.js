/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the states part: the Options panel under the state
 * chosen in the Style tab's "State" row (Hover, Focus, Pressed). Color and
 * background (its background layers too, for one element), Border and
 * corner and Shadow and effect show and write the state's rule on the
 * element's custom style class in User Styles (window.PGOptionStates); Text, Spacing and Size and display stay closed
 * and dimmed, the same in every state; Transition stays open, one value
 * for every state; Transform and the effects show the state's own
 * values. The canvas shows the state on the selected element, and while
 * a Transform row is used the place the element keeps. On Normal it rings
 * the section heads a state changes. With several elements selected a
 * row reads each element's own class: one value when they agree,
 * "— Multiple —" when they differ; a change is written to each.
 * Not needed to open a page: the core runs this file the first time a
 * state is chosen or an element holding a state's rule is shown
 * (_sdPartLoad(), pg_designer_parts()) and hands it the panel through a
 * host (_sdStateHost()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('states', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;
    var S = window.PGOptionStates;

    // The sections a state writes, and the ones that keep one value for
    // every state.
    var WRITE = { colors: true, border: true, styling: true };
    var SAME = { text: true, spacing: true, display: true };
    var HINT_KEY = 'sd_state_hint';
    var VIEW_ID = 'sd-state-view';

    // The host of the last drawing: the panel's listeners read the state
    // and write through it.
    var cur = null;

    function names(list) {
        if (list.length < 2) return list[0] || '';
        return _sdT('{var:1} and {var:2}', [list.slice(0, -1).join(', '), list[list.length - 1]]);
    }

    // Whether the host is the panel of several elements.
    function many(host) {
        return !!(host.nodes && host.nodes.length > 1);
    }

    // The custom style classes the host's elements hold ('' dropped).
    function classes(host) {
        return many(host) ? host.clsList().filter(Boolean) : [host.cls()].filter(Boolean);
    }

    function hintSeen() {
        if (K._sdTipsOff()) return true;
        try { return localStorage.getItem(HINT_KEY) === '1'; } catch (e) { return true; }
    }

    // A row's control a state writes: a class group's select or a class
    // switch. Returns { el, group, value } or null.
    function ctrlOf(row) {
        var sel = row.querySelector('select[data-stylegroup]');
        if (sel) {
            return { el: sel, group: String(sel.getAttribute('data-stylegroup')).split(','), value: sel.value };
        }
        var cb = row.querySelector('input[type="checkbox"][data-util-toggle]');
        if (cb) {
            var c = cb.getAttribute('data-util-toggle');
            return { el: cb, group: [c], value: cb.checked ? c : '' };
        }
        return null;
    }

    function writable(ctrl) {
        return !!ctrl && ctrl.group.some(function (c) { return S.decls(c) !== null; });
    }

    // The visible trigger of a colour picker follows its hidden select.
    function cpSync(sel) {
        var wrap = sel.closest('.sd-cp');
        if (!wrap) return;
        var opt = wrap.querySelector('.sd-cp-option[data-val="' + sel.value + '"]');
        var trig = wrap.querySelector('.sd-cp-trigger');
        if (!opt || !trig) return;
        var lbl = opt.querySelector('.sd-cp-opt-lbl');
        var tDot = trig.querySelector('.sd-color-preview');
        var tLbl = trig.querySelector('.sd-cp-label');
        if (tDot) tDot.outerHTML = K._sdDotHtml(sel.value);
        if (lbl && tLbl) tLbl.textContent = lbl.textContent;
        wrap.querySelectorAll('.sd-cp-option').forEach(function (o) {
            o.classList.toggle('sd-cp-opt-active', o === opt);
            o.setAttribute('aria-selected', String(o === opt));
        });
    }

    function unmark(root) {
        root.querySelectorAll('.sd-prop-modified').forEach(function (l) {
            l.classList.remove('sd-prop-modified');
            delete l.dataset.resetVal;
            delete l.dataset.resetKind;
            delete l.dataset.resetSizes;
        });
    }

    // A row no state writes: dimmed in place, its controls off.
    function dimRow(row) {
        row.classList.add('sd-state-off');
        unmark(row);
        row.querySelectorAll('input, select, textarea, button').forEach(function (c) { c.disabled = true; });
    }

    // A section the same in every state: closed, dimmed, not opened.
    function dimCard(card) {
        card.classList.add('sd-state-dim');
        card.setAttribute('data-sd-sum', _sdT('same in every state'));
        var hdr = card.querySelector(':scope > .sd-sect-hdr');
        var body = card.querySelector(':scope > .sd-sect-body');
        if (hdr) {
            hdr.classList.remove('sd-sect-open');
            hdr.setAttribute('aria-expanded', 'false');
            hdr.setAttribute('aria-disabled', 'true');
        }
        if (body) body.style.display = 'none';
        unmark(card);
    }

    // The line under the State row: how many options the state sets, with
    // "Reset this state"; the first time, what a state is for.
    function lineHtml(host, n) {
        var name = host.name(host.state);
        var h = '';
        if (!hintSeen()) {
            h += '<div class="sd-state-hint" role="note">' +
                '<span>' + esc(_sdT('What you set under a state holds only while the element is hovered, focused or pressed. The canvas shows the chosen state on this element.')) + '</span>' +
                '<button type="button" class="sd-state-got">' + esc(_sdT('Got it')) + '</button>' +
            '</div>';
        }
        h += '<div class="sd-state-line">';
        if (!n) {
            h += '<span>' + esc(_sdT('Nothing is set for {var}.', name)) + '</span>';
        } else {
            h += '<span>' + esc(n === 1 ? _sdT('1 option set for {var}', name) : _sdT('{var:1} options set for {var:2}', [n, name])) + '</span>' +
                '<button type="button" class="sd-state-reset"' + (host.locked() ? ' disabled' : '') + '>' + esc(_sdT('Reset this state')) + '</button>';
        }
        return h + '</div>';
    }

    // Normal: a ring on the head of each section a state changes, its tip
    // naming the states.
    function rings(host) {
        var list = classes(host);
        if (!list.length) return;
        var text = host.text();
        var by = {};
        list.forEach(function (cls) {
            var one = S.sections(text, cls);
            Object.keys(one).forEach(function (key) {
                by[key] = by[key] || [];
                one[key].forEach(function (st) { if (by[key].indexOf(st) === -1) by[key].push(st); });
            });
        });
        Object.keys(by).forEach(function (key) {
            if (!by[key].length) return;
            var card = host.panel.querySelector('[data-sd-otab="style"] [data-sd-key="' + key + '"]');
            var title = card ? card.querySelector(':scope > .sd-sect-hdr .sd-sect-title') : null;
            if (!title) return;
            var tip = _sdT('{var} change this section', names(by[key].map(host.name)));
            if (by[key].length === 1) tip = _sdT('{var} changes this section', host.name(by[key][0]));
            title.insertAdjacentHTML('beforeend', '<span class="sd-state-ring" title="' + esc(tip) + '" role="img" aria-label="' + esc(tip) + '"></span>');
        });
    }

    // The panel under the chosen state.
    function underState(host) {
        var pane = host.panel.querySelector('[data-sd-otab="style"]');
        var several = many(host);
        var clsList = several ? host.clsList() : [];
        var maps = several ? S.readAll(host.text(), clsList, host.state) : null;
        var cls = several ? '' : host.cls();
        var map = cls ? S.read(host.text(), cls, host.state) : {};
        // Several elements: the line counts the rows any of them sets.
        if (several) maps.forEach(function (m) { Object.keys(m).forEach(function (p) { map[p] = m[p]; }); });
        if (!pane) return;
        host.panel.classList.add('sd-state-on');
        // Transform and the effects: the state's own values, Normal's in
        // grey until set.
        var tfBox = pane.querySelector('[data-sd-tf-box]');
        if (tfBox && cls) {
            var text = host.text();
            tfBox.insertAdjacentHTML('afterend', host.tfHtml(host.node, S.tfRead(text, cls, host.state), S.tfRead(text, cls, ''),
                S.fxRead(text, cls, host.state), S.fxRead(text, cls, '')));
            tfBox.parentNode.removeChild(tfBox);
            tfBox = pane.querySelector('[data-sd-tf-box]');
            if (tfBox) host.tfMark(tfBox);
        }
        var layerImg = cls ? S.bgRead(host.text(), cls, host.state)['background-image'] : '';
        var row = pane.querySelector('[data-sd-state-row]');
        if (row) row.insertAdjacentHTML('afterend', lineHtml(host, S.count(map)));
        pane.querySelectorAll('[data-sd-key]').forEach(function (card) {
            var key = card.getAttribute('data-sd-key');
            if (SAME[key]) { dimCard(card); return; }
            if (!WRITE[key]) return;
            var set = 0;
            // The corners as five rows (the corner box writes classes).
            var rd = card.querySelector('.sd-rd-rows');
            if (rd) rd.hidden = false;
            // The background layers: the state's own for one element (the
            // part 'bglayers' reads the state's rule); the same in every
            // state for several.
            card.querySelectorAll('[data-sd-bgl-box]').forEach(function (box) {
                if (!several) {
                    if (layerImg) set++;
                    return;
                }
                dimRow(box);
                var note = box.querySelector('.sd-bgl-same');
                if (note) note.hidden = false;
            });
            card.querySelectorAll('.sd-prop-row').forEach(function (r) {
                if (r.closest('.sd-state-off') || r.closest('[data-sd-bgl-box]')) return;
                // Transition is one value for every state: open, its changed
                // dot on Normal only (the sub-head's mark says so, CSS).
                if (r.closest('[data-sd-trans-box]')) { unmark(r); return; }
                // Transform rows are drawn for the state above.
                if (r.closest('[data-sd-tf-box]')) {
                    if (r.querySelector('.sd-prop-modified')) set++;
                    return;
                }
                var c = ctrlOf(r);
                if (!writable(c)) { dimRow(r); return; }
                var lbl = r.querySelector('.sd-prop-label');
                unmark(r);
                if (several) {
                    var all = S.rowAll(maps, c.group);
                    if (!all.held) { r.classList.add('sd-state-normal'); return; }
                    if (all.mixed) host.mixed(c.el, all.values, r);
                    else {
                        if (c.el.type === 'checkbox') c.el.checked = all.value !== '';
                        else c.el.value = all.value;
                        if (c.el.classList.contains('sd-cp-select')) cpSync(c.el);
                    }
                    if (lbl) { lbl.classList.add('sd-prop-modified'); lbl.dataset.resetKind = 'state'; }
                    set++;
                    return;
                }
                // The state's own background layers hold the image the
                // Gradient row would read: the row is not set by them.
                var byLayers = layerImg && c.group.indexOf('bg-gradient') !== -1;
                if (S.holds(map, c.group) && !byLayers) {
                    var v = S.match(map, c.group);
                    if (c.el.type === 'checkbox') c.el.checked = v !== '';
                    else c.el.value = v;
                    if (c.el.classList.contains('sd-cp-select')) cpSync(c.el);
                    if (lbl) { lbl.classList.add('sd-prop-modified'); lbl.dataset.resetKind = 'state'; }
                    set++;
                } else {
                    r.classList.add('sd-state-normal');
                }
            });
            if (!set) card.setAttribute('data-sd-sum', _sdT('as Normal'));
        });
        host.segSync(pane);
        host.resetButtons(pane);
        pane.querySelectorAll('.sd-prop-label[data-reset-kind="state"]').forEach(function (lbl) {
            var b = lbl.previousElementSibling;
            if (!b || !b.classList.contains('sd-chg-reset')) return;
            var name = (lbl.textContent || '').trim();
            b.title = _sdT('Reset to Normal');
            b.setAttribute('aria-label', _sdT('Reset {var} to Normal', name));
        });
        view(host, several ? host.nodes.map(function (n, i) { return { id: n._id, cls: clsList[i], map: maps[i] }; })
            : [{ id: host.node._id, cls: cls, map: map }]);
    }

    // The canvas: each selected element drawn in the state with its own
    // values, its toolbar naming it. Canvas only; nothing of it is saved.
    // `list`: [{ id, cls, map }].
    function view(host, list) {
        var doc = host.canvasDoc;
        if (!doc || !doc.head) return;
        var el = doc.getElementById(VIEW_ID);
        if (!el) {
            el = doc.createElement('style');
            el.id = VIEW_ID;
            doc.head.appendChild(el);
        }
        var name = String(host.name(host.state)).replace(/["\\\n]/g, '');
        var css = '';
        list.forEach(function (t) {
            var sel = '[data-sd-id="' + String(t.id || '').replace(/["\\]/g, '') + '"]';
            var cls = t.cls, map = t.map || {};
            var decl = Object.keys(map).map(function (p) { return p + ': ' + map[p] + ' !important;'; }).join(' ');
            // A line's width and colour fallbacks first, as on the site, so
            // the state's own Width and Color win over them.
            if (cls && S.lineIn(map)) css += S.fillCss([sel + ' > .' + cls, '.' + cls + sel]);
            if (cls && decl) css += sel + ' > .' + cls + ', .' + cls + sel + ' { ' + decl + ' }\n';
            css += sel + '.sd-selected > .sd-tb::before { content: "' + name + '";' +
                ' display: flex; align-items: center; padding: 0 6px; height: 18px; font-size: 9px; font-weight: 700;' +
                ' text-transform: uppercase; letter-spacing: .04em; color: #fff; background: rgba(0,0,0,.25); }\n';
        });
        el.textContent = css;
    }

    function leave(doc) {
        var el = doc ? doc.getElementById(VIEW_ID) : null;
        if (el && el.parentNode) el.parentNode.removeChild(el);
        tfHide(doc);
    }

    // ── Transform on the canvas ──
    // While a Transform row is dragged or holds the focus: a dashed
    // outline of the place the element keeps in the layout (its box with
    // no transform of its own), named, and the row's value as a tip. A
    // dragged slider shows its value on the element at once (inline, with
    // !important over the state's view); the next drawing drops it.
    var TF_PROP = { s: 'scale', r: 'rotate' };
    var GHOST_ID = 'sd-tf-ghost';
    var tfDragged = null;

    function tfTip(host, key, v) {
        var dash = function (x) { return String(x).replace(/^-/, '\u2212'); };
        var t = S.tfRead(host.text(), host.cls() || '', host.state || '');
        var get = function (k, d) { return k === key && v !== '' && v !== undefined ? v : (t[k] !== '' ? t[k] : d); };
        if (key === 's') return _sdT('Scale (size)', null, 'Scale') + ' ' + get('s', 1);
        if (key === 'r') return _sdT('Rotate') + ' ' + dash(get('r', 0)) + '\u00b0';
        if (key === 'tx' || key === 'ty') return _sdT('Move') + ' ' + dash(String(get('tx', '0px')).replace(/px$/, '')) + ' \u00b7 ' + dash(String(get('ty', '0px')).replace(/px$/, ''));
        if (key === 'skx' || key === 'sky') return _sdT('Skew') + ' ' + dash(get('skx', 0)) + '\u00b0 \u00b7 ' + dash(get('sky', 0)) + '\u00b0';
        return _sdT('Origin (of a transform)', null, 'Origin') + ' ' + host.tfOrigins()[Number(get('o', 4))];
    }

    function tfShow(host, key, v) {
        var doc = host.canvasDoc, el = host.canvasEl ? host.canvasEl() : null;
        if (!doc || !doc.body || !el || !el.getBoundingClientRect) return;
        var win = doc.defaultView || window;
        if (TF_PROP[key] && v !== '' && v !== undefined && isFinite(Number(v))) {
            el.style.setProperty(TF_PROP[key], Number(v) + (key === 'r' ? 'deg' : ''), 'important');
            tfDragged = { el: el, prop: TF_PROP[key] };
        }
        // The box with no transform: read with the element's own turned off.
        var keep = ['transform', 'translate', 'rotate', 'scale'].map(function (p) {
            var was = [p, el.style.getPropertyValue(p), el.style.getPropertyPriority(p)];
            el.style.setProperty(p, 'none', 'important');
            return was;
        });
        var r = el.getBoundingClientRect();
        keep.forEach(function (w) { if (w[1]) el.style.setProperty(w[0], w[1], w[2]); else el.style.removeProperty(w[0]); });
        var g = doc.getElementById(GHOST_ID);
        if (!g) {
            g = doc.createElement('div');
            g.id = GHOST_ID;
            g.setAttribute('aria-hidden', 'true');
            g.style.cssText = 'position:absolute;z-index:2147483000;pointer-events:none;border:1.5px dashed rgba(37,99,235,.85);border-radius:4px;box-sizing:border-box;';
            g.innerHTML = '<span style="position:absolute;left:0;top:100%;margin-top:4px;padding:1px 6px;font:600 10px/16px system-ui,sans-serif;color:#1e3a8a;background:rgba(219,234,254,.95);border-radius:4px;white-space:nowrap"></span>' +
                '<span style="position:absolute;right:0;bottom:100%;margin-bottom:6px;padding:2px 7px;font:600 11px/16px system-ui,sans-serif;color:#fff;background:#111827;border-radius:5px;white-space:nowrap"></span>';
            doc.body.appendChild(g);
        }
        g.style.left = (r.left + win.pageXOffset) + 'px';
        g.style.top = (r.top + win.pageYOffset) + 'px';
        g.style.width = r.width + 'px';
        g.style.height = r.height + 'px';
        g.firstChild.textContent = _sdT('The place it keeps');
        g.lastChild.textContent = tfTip(host, key, v);
    }

    function tfHide(doc) {
        var g = doc ? doc.getElementById(GHOST_ID) : null;
        if (g && g.parentNode) g.parentNode.removeChild(g);
        if (tfDragged) {
            tfDragged.el.style.removeProperty(tfDragged.prop);
            tfDragged = null;
        }
    }

    // Once per panel: under a state a change of a writable row writes the
    // state's rule instead of the element's class; a dimmed section's head
    // does not open; the line's buttons.
    function bind(panel) {
        if (panel._sdStates) return;
        panel._sdStates = true;
        panel.addEventListener('change', function (e) {
            if (!cur || !cur.state || !panel.classList.contains('sd-state-on')) return;
            var t = e.target;
            var card = t && t.closest ? t.closest('[data-sd-key]') : null;
            if (!card || !WRITE[card.getAttribute('data-sd-key')]) return;
            var row = t.closest('.sd-prop-row');
            var c = row ? ctrlOf(row) : null;
            if (!c || c.el !== t || !writable(c)) return;
            e.stopImmediatePropagation();
            var st = cur.state;
            cur.write(function (text, cls) { return S.write(text, cls, st, c.group, c.value); });
        }, true);
        var block = function (e) {
            if (!panel.classList.contains('sd-state-on')) return;
            var hdr = e.target && e.target.closest ? e.target.closest('.sd-state-dim > .sd-sect-hdr') : null;
            if (!hdr) return;
            if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
            e.preventDefault();
            e.stopImmediatePropagation();
        };
        panel.addEventListener('click', block, true);
        panel.addEventListener('keydown', block, true);
        panel.addEventListener('click', function (e) {
            var b = e.target && e.target.closest ? e.target.closest('.sd-state-reset, .sd-state-got') : null;
            if (!b || b.disabled || !cur) return;
            if (b.classList.contains('sd-state-got')) {
                try { localStorage.setItem(HINT_KEY, '1'); } catch (ex) {}
                var hint = b.closest('.sd-state-hint');
                if (hint) hint.remove();
                return;
            }
            var st = cur.state;
            cur.write(function (text, cls) { return S.clear(text, cls, st); });
        });
    }

    function after(host) {
        if (!S || !host.panel || !host.node) return;
        cur = host;
        bind(host.panel);
        host.panel.classList.remove('sd-state-on');
        if (!host.state) { leave(host.canvasDoc); rings(host); return; }
        underState(host);
    }

    // The dot's arrow on a state's row: that one value out of the state.
    function resetRow(host, row) {
        var c = row ? ctrlOf(row) : null;
        if (!S || !host.state || !c) return;
        var st = host.state;
        host.write(function (text, cls) { return S.write(text, cls, st, c.group, ''); });
    }

    // The states holding values, for "Only what I changed".
    function review(host) {
        var cls = host.node ? host.cls() : '';
        if (!S || !cls || !host.held().length) return [];
        var text = host.text();
        return S.STATES.map(function (st) {
            return { state: st, name: host.name(st), count: S.count(S.read(text, cls, st)) };
        }).filter(function (e) { return e.count > 0; });
    }

    // "Reset all" of "Only what I changed": every state's rule out. Called
    // inside the core's one undo step; returns how many values went.
    function clearAll(host) {
        var n = review(host).reduce(function (s, e) { return s + e.count; }, 0);
        if (!n) return 0;
        host.write(function (text, cls) {
            S.STATES.forEach(function (st) { text = S.clear(text, cls, st); });
            return text;
        });
        return n;
    }

    return { after: after, leave: leave, resetRow: resetRow, review: review, clearAll: clearAll, tfShow: tfShow, tfHide: tfHide };
});
