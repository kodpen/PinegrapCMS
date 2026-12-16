/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - a shared component's options: the "Options" rows of
 * the "Shared Component" section. An option is a switch or a list of
 * choices; each sets a class or an attribute on one element of the
 * component, chosen on the canvas. The options live on the component's
 * root (props._options, the model in assets/js/pg_component_overrides.js)
 * and are saved with the component; a place picks its values under "This
 * place" (the part 'overrides', props._choices). Run by the core the first
 * time the section is drawn, after the part 'overrides' that brings the
 * model (_sdPartLoad(), pg_designer_parts()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('compoptions', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;
    var CO = window.PGComponentOverrides;
    var MAX_OPTIONS = 12;
    var MAX_CHOICES = 12;

    // The option whose form is open, the canvas pick under way
    // ({ sid, id, off }), the last Result line ({ sid, text, undo }) and
    // whether its Undo takes the focus when drawn.
    var st = { open: '', picking: null, result: null, focusUndo: false, focusField: '' };

    function compTree(sid) {
        var c = K.sharedCache[sid];
        return c && c.tree ? c.tree : null;
    }

    function rawOptions(root, create) {
        if (!root.props || typeof root.props !== 'object') root.props = {};
        if (!Array.isArray(root.props._options)) {
            if (!create) return [];
            root.props._options = [];
        }
        return root.props._options;
    }

    // The stored entries the list shows: objects with an id.
    function shownOptions(root) {
        return rawOptions(root, false).filter(function (o) { return o && typeof o === 'object' && typeof o.id === 'string'; });
    }

    function rawIndex(root, id) {
        var list = rawOptions(root, false);
        for (var i = 0; i < list.length; i++) {
            if (list[i] && list[i].id === id) return i;
        }
        return -1;
    }

    function findById(root, id) {
        var hit = null;
        (function walk(n, top) {
            if (hit || !n || typeof n !== 'object') return;
            if (!top && String(n._id) === String(id)) { hit = n; return; }
            if (!top && n.type === 'shared_ref') return;
            (n.children || []).forEach(function (k) { walk(k, false); });
        })(root, true);
        return hit;
    }

    // One change to option `id` of component `sid`: `fn(entry, list, root)`
    // runs on the stored entry as the editor has it now (Undo puts a new
    // copy of the tree in place), with an undo step and the editor drawn.
    function writeOption(sid, id, fn) {
        var root = compTree(sid);
        if (!root || rawIndex(root, id) === -1) return;
        K._sdCoWrite(sid, function () {
            var list = rawOptions(root, false);
            fn(list[rawIndex(root, id)], list, root);
        });
    }

    function kindName(kind) {
        return kind === 'choices' ? _sdT('List of choices') : _sdT('Switch');
    }

    // Why an option draws nothing yet, or '' when it is complete.
    function missing(root, entry, cleanIds) {
        if (cleanIds[entry.id]) return '';
        if (!entry.node || !findById(root, entry.node)) return _sdT('Choose an element on the canvas.');
        if (entry.set === 'attr' && !CO.optionAttrOk(entry.attr)) return _sdT('Give an attribute this option may set.');
        return _sdT('Give it at least two values.');
    }

    function newOption(list) {
        var taken = list.map(function (o) { return o && o.id; });
        return {
            id: CO.newFieldId(taken, 'op_'),
            label: _sdT('Option {var}', list.length + 1),
            kind: 'switch',
            node: '',
            set: 'class',
            choices: [{ label: _sdT('Off'), value: '' }, { label: _sdT('On'), value: '' }]
        };
    }

    // The choices an option keeps when its kind changes: a switch two, off
    // first; a list at least two.
    function choicesFor(kind, choices) {
        var list = (Array.isArray(choices) ? choices : []).filter(function (c) { return c && typeof c === 'object'; }).map(function (c) {
            return { label: typeof c.label === 'string' ? c.label : '', value: typeof c.value === 'string' ? c.value : '' };
        });
        if (kind === 'switch') {
            list = list.slice(0, 2);
            while (list.length < 2) list.push({ label: '', value: '' });
            list[0].label = _sdT('Off');
            list[1].label = _sdT('On');
            return list;
        }
        while (list.length < 2) list.push({ label: '', value: '' });
        list.forEach(function (c, i) { if (!c.label || c.label === _sdT('Off') || c.label === _sdT('On')) c.label = _sdT('Choice {var}', i + 1); });
        return list;
    }

    function row(label, control, forId) {
        return '<div class="sd-prop-row sd-co-orow-field"><label class="sd-prop-label"' + (forId ? ' for="' + forId + '"' : '') + '>' + esc(label) + '</label>' +
            '<div class="sd-prop-control">' + control + '</div></div>';
    }

    function formHtml(root, entry, sid) {
        var id = esc(entry.id);
        var picking = st.picking && st.picking.sid === sid && st.picking.id === entry.id;
        var node = entry.node ? findById(root, entry.node) : null;
        var h = '<div class="sd-co-oform" data-co-oform="' + id + '">';
        h += row(_sdT('Label'), '<input type="text" class="form-control form-control-sm" maxlength="60" id="sd-co-ol-' + id + '" data-co-o="label" value="' + esc(entry.label || '') + '">', 'sd-co-ol-' + id);
        h += row(_sdT('Kind'), '<select class="form-control form-control-sm" id="sd-co-ok-' + id + '" data-co-o="kind">' +
            '<option value="switch"' + (entry.kind !== 'choices' ? ' selected' : '') + '>' + esc(_sdT('Switch')) + '</option>' +
            '<option value="choices"' + (entry.kind === 'choices' ? ' selected' : '') + '>' + esc(_sdT('List of choices')) + '</option></select>', 'sd-co-ok-' + id);
        h += row(_sdT('Element'), picking
            ? '<div class="sd-co-opick" role="status"><span>' + esc(_sdT('Click an element of the component on the canvas.')) + '</span>' +
                '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-co-opick-off>' + esc(_sdT('Cancel')) + '</button></div>'
            : '<div class="sd-co-opick"><span class="sd-co-oel">' + esc(node ? K.getNodeLabel(node) : _sdT('None yet')) + '</span>' +
                '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-co-opick>' + esc(_sdT('Choose on the canvas')) + '</button></div>');
        h += row(_sdT('What it sets'), '<select class="form-control form-control-sm" id="sd-co-os-' + id + '" data-co-o="set">' +
            '<option value="class"' + (entry.set !== 'attr' ? ' selected' : '') + '>' + esc(_sdT('A class')) + '</option>' +
            '<option value="attr"' + (entry.set === 'attr' ? ' selected' : '') + '>' + esc(_sdT('An attribute')) + '</option></select>', 'sd-co-os-' + id);
        if (entry.set === 'attr') {
            var bad = typeof entry.attr === 'string' && entry.attr !== '' && !CO.optionAttrOk(entry.attr);
            h += row(_sdT('Attribute'), '<input type="text" class="form-control form-control-sm' + (bad ? ' is-invalid' : '') + '" maxlength="64" id="sd-co-oa-' + id + '" data-co-o="attr"' +
                ' placeholder="data-size" value="' + esc(entry.attr || '') + '">' +
                (bad ? '<div class="invalid-feedback d-block">' + esc(_sdT('Use a data- or aria- attribute, or role, title, target, rel, loading, hidden, lang, dir or tabindex.')) + '</div>' : ''), 'sd-co-oa-' + id);
        }
        h += '<p class="sd-co-sub">' + esc(_sdT('Values')) + '</p><div class="sd-co-ochoices">';
        var choices = Array.isArray(entry.choices) ? entry.choices : [];
        var hint = entry.set === 'attr' ? _sdT('Value (empty: no attribute)') : _sdT('Class names (empty: none)');
        choices.forEach(function (c, i) {
            c = c || {};
            h += '<div class="sd-co-ochoice">' +
                (entry.kind === 'switch'
                    ? '<span class="sd-co-oname">' + esc(i === 0 ? _sdT('Off') : _sdT('On')) + '</span>'
                    : '<input type="text" class="form-control form-control-sm" maxlength="60" data-co-cl="' + i + '" aria-label="' + esc(_sdT('Label of choice {var}', i + 1)) + '" value="' + esc(c.label || '') + '">') +
                '<input type="text" class="form-control form-control-sm" maxlength="200" data-co-cv="' + i + '" placeholder="' + esc(hint) + '"' +
                    ' aria-label="' + esc(_sdT('Value of choice {var}', i + 1)) + '" value="' + esc(c.value || '') + '">' +
                (entry.kind === 'choices' && choices.length > 2
                    ? '<button type="button" class="sd-co-more bi bi-x-lg" data-co-cdel="' + i + '" aria-label="' + esc(_sdT('Remove choice {var}', i + 1)) + '"></button>' : '') +
            '</div>';
        });
        h += '</div>';
        if (entry.kind === 'choices' && choices.length < MAX_CHOICES) {
            h += '<button type="button" class="btn btn-sm btn-outline theme-secondary sd-co-oadd" data-co-cadd><span class="bi bi-plus-lg" aria-hidden="true"></span> ' + esc(_sdT('Add a choice')) + '</button>';
        }
        h += '<div class="sd-co-ofoot"><button type="button" class="btn btn-sm btn-outline theme-secondary" data-co-odone>' + esc(_sdT('Done')) + '</button>' +
            '<button type="button" class="btn btn-sm btn-outline theme-secondary sd-co-odel" data-co-odel>' + esc(_sdT('Delete the option')) + '</button></div>';
        return h + '</div>';
    }

    function optsHtml(sid) {
        var root = compTree(sid);
        if (!root) return '';
        var list = shownOptions(root);
        var cleanIds = {};
        CO.options(root).forEach(function (o) { cleanIds[o.id] = true; });
        var h = '';
        if (st.result && st.result.sid === sid) {
            h += '<div class="pg-result sd-co-result" role="status"><span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span>' +
                '<span class="pg-result-line">' + esc(st.result.text) + '</span>' +
                '<button type="button" class="btn btn-sm btn-outline theme-secondary" data-co-oundo>' + esc(_sdT('Undo')) + '</button></div>';
        }
        if (!list.length) h += '<p class="sd-co-none">' + esc(_sdT('A switch or a choice each place makes, setting a class or an attribute on an element.')) + '</p>';
        h += '<div class="sd-co-rows" role="list" aria-label="' + esc(_sdT('Options')) + '">';
        list.forEach(function (o) {
            var why = missing(root, o, cleanIds);
            var node = o.node ? findById(root, o.node) : null;
            var sum = kindName(o.kind) + (node ? ' · ' + K.getNodeLabel(node) : '');
            var open = st.open === o.id;
            h += '<div class="sd-co-row sd-co-oprow' + (open ? ' is-on' : '') + '" role="listitem" tabindex="0" data-co-opt="' + esc(o.id) + '" aria-expanded="' + (open ? 'true' : 'false') + '">' +
                '<span class="sd-co-ki bi ' + (o.kind === 'choices' ? 'bi-ui-radios' : 'bi-toggle-on') + '" aria-hidden="true"></span>' +
                '<b class="sd-co-label">' + esc((typeof o.label === 'string' && o.label.trim()) || _sdT('Untitled option')) + '</b>' +
                '<small class="sd-co-vcount">' + esc(sum) + '</small>' +
                '<button type="button" class="sd-co-more bi bi-three-dots" data-co-omore aria-haspopup="menu" aria-label="' + esc(_sdT('More actions')) + '"></button>' +
            '</div>' +
            (why ? '<div class="sd-co-vwarn sd-co-owarn"><span class="bi bi-exclamation-triangle" aria-hidden="true"></span><span>' + esc(why) + '</span></div>' : '') +
            (open ? formHtml(root, o, sid) : '');
        });
        h += '</div>';
        if (list.length < MAX_OPTIONS) {
            h += '<button type="button" class="btn btn-sm btn-outline theme-secondary sd-co-vadd" data-co-oadd><span class="bi bi-plus-lg" aria-hidden="true"></span> ' + esc(_sdT('Add an option')) + '</button>';
        }
        return h;
    }

    function addOption(sid) {
        var root = compTree(sid);
        if (!root || shownOptions(root).length >= MAX_OPTIONS) return;
        var entry = newOption(shownOptions(root));
        st.open = entry.id;
        st.result = null;
        st.focusField = 'label';
        K._sdCoWrite(sid, function () { rawOptions(root, true).push(entry); });
    }

    function deleteOption(sid, id) {
        var root = compTree(sid);
        var i = root ? rawIndex(root, id) : -1;
        if (i === -1) return;
        var kept = JSON.parse(JSON.stringify(rawOptions(root, false)[i]));
        if (st.open === id) st.open = '';
        stopPick();
        writeOption(sid, id, function (entry, list, r) {
            list.splice(i, 1);
            if (!list.length) delete r.props._options;
        });
        st.result = { sid: sid, text: _sdT('The option “{var}” was deleted. Places that chose a value for it drop it at their next save.', kept.label || _sdT('Untitled option')), undo: function () {
            var r = compTree(sid);
            if (!r) return;
            K._sdCoWrite(sid, function () {
                var list = rawOptions(r, true);
                list.splice(Math.min(i, list.length), 0, kept);
            });
        } };
        st.focusUndo = true;
        K.renderProperties();
    }

    // A field of the open form changed: the stored entry takes it.
    function setField(sid, id, key, value) {
        writeOption(sid, id, function (e) {
            if (key === 'label') e.label = String(value).trim().slice(0, 60);
            else if (key === 'kind') { e.kind = value === 'choices' ? 'choices' : 'switch'; e.choices = choicesFor(e.kind, e.choices); }
            else if (key === 'set') {
                e.set = value === 'attr' ? 'attr' : 'class';
                if (e.set === 'attr' && typeof e.attr !== 'string') e.attr = '';
                if (e.set === 'class') delete e.attr;
            } else if (key === 'attr') e.attr = String(value).trim().toLowerCase();
        });
    }

    function setChoice(sid, id, i, key, value) {
        writeOption(sid, id, function (e) {
            if (!Array.isArray(e.choices) || !e.choices[i]) return;
            e.choices[i][key] = key === 'label' ? String(value).trim().slice(0, 60) : String(value).trim();
        });
    }

    // ── The element chosen on the canvas ─────────────────────────────────

    function stopPick() {
        if (!st.picking) return;
        if (st.picking.off) st.picking.off();
        st.picking = null;
    }

    // The place being edited is the selected one: the next click on one of
    // its elements on the canvas becomes the option's element. Escape or
    // Cancel leaves it as it was.
    function startPick(sid, id) {
        stopPick();
        var doc = K.canvasDoc, ref = K.selectedNode;
        if (!doc || !ref || ref.type !== 'shared_ref') return;
        var onClick = function (e) {
            var wrap = doc.querySelector('[data-sd-id="' + String(ref._id).replace(/"/g, '') + '"]');
            var el = (e.target && e.target.closest) ? e.target.closest('[data-sd-id]') : null;
            if (!wrap || !el || el === wrap || !wrap.contains(el)) return;
            var root = compTree(sid), node = root ? findById(root, el.getAttribute('data-sd-id')) : null;
            if (!node) return;
            e.preventDefault();
            e.stopPropagation();
            stopPick();
            writeOption(sid, id, function (entry) { entry.node = String(node._id); });
        };
        var onKey = function (e) {
            if (e.key !== 'Escape') return;
            e.preventDefault();
            e.stopPropagation();
            stopPick();
            K.renderProperties();
        };
        doc.addEventListener('click', onClick, true);
        doc.addEventListener('keydown', onKey, true);
        document.addEventListener('keydown', onKey, true);
        st.picking = { sid: sid, id: id, off: function () {
            doc.removeEventListener('click', onClick, true);
            doc.removeEventListener('keydown', onKey, true);
            document.removeEventListener('keydown', onKey, true);
        } };
        K.renderProperties();
    }

    function optionMenu(sid, id, btn) {
        var r = btn.getBoundingClientRect();
        K.showCtxMenu(r.left, r.bottom + 4, [
            { icon: 'bi-pencil', label: esc(_sdT('Edit')), handler: function () { st.open = id; K.renderProperties(); } },
            { sep: true },
            { icon: 'bi-trash', label: esc(_sdT('Delete')), danger: true, handler: function () { deleteOption(sid, id); } }
        ]);
    }

    // Draws the options of component `sid` into `el`, the holder of the
    // "Shared Component" section.
    function fillOptions(el, sid) {
        if (st.result && st.result.sid !== sid) st.result = null;
        if (st.picking && st.picking.sid !== sid) stopPick();
        var root = compTree(sid);
        if (st.open && (!root || rawIndex(root, st.open) === -1)) st.open = '';
        el.innerHTML = optsHtml(sid);
        if (el.isConnected) {
            var want = st.focusUndo ? el.querySelector('[data-co-oundo]')
                : (st.focusField && st.open ? el.querySelector('[data-co-oform] [data-co-o="' + st.focusField + '"]') : null);
            st.focusUndo = false;
            st.focusField = '';
            if (want) { want.focus(); if (want.select) want.select(); }
        }
        if (el._sdCoOpts === sid) return;
        var bound = !!el._sdCoOpts;
        el._sdCoOpts = sid;
        if (bound) return;
        var sidOf = function () { return el._sdCoOpts; };
        var optOf = function (t) {
            var box = t.closest('[data-co-oform]');
            return box ? box.getAttribute('data-co-oform') : '';
        };
        el.addEventListener('click', function (e) {
            var t = e.target, sid2 = sidOf(), id = optOf(t);
            if (t.closest('[data-co-oundo]')) {
                var res = st.result;
                st.result = null;
                if (res && res.sid === sid2) res.undo();
                return;
            }
            if (t.closest('[data-co-oadd]')) { addOption(sid2); return; }
            if (id) {
                if (t.closest('[data-co-opick]')) { startPick(sid2, id); return; }
                if (t.closest('[data-co-opick-off]')) { stopPick(); K.renderProperties(); return; }
                if (t.closest('[data-co-odone]')) { stopPick(); st.open = ''; K.renderProperties(); return; }
                if (t.closest('[data-co-odel]')) { deleteOption(sid2, id); return; }
                if (t.closest('[data-co-cadd]')) {
                    writeOption(sid2, id, function (en) {
                        if (!Array.isArray(en.choices)) en.choices = [];
                        if (en.choices.length < MAX_CHOICES) en.choices.push({ label: _sdT('Choice {var}', en.choices.length + 1), value: '' });
                    });
                    return;
                }
                var del = t.closest('[data-co-cdel]');
                if (del) {
                    var at = parseInt(del.getAttribute('data-co-cdel'), 10);
                    writeOption(sid2, id, function (en) { if (Array.isArray(en.choices) && en.choices.length > 2) en.choices.splice(at, 1); });
                }
                return;
            }
            var orow = t.closest('.sd-co-oprow');
            if (!orow) return;
            var oid = orow.getAttribute('data-co-opt');
            var more = t.closest('[data-co-omore]');
            if (more) { optionMenu(sid2, oid, more); return; }
            st.open = st.open === oid ? '' : oid;
            if (!st.open) stopPick();
            K.renderProperties();
        });
        el.addEventListener('change', function (e) {
            var t = e.target, id = optOf(t), sid2 = sidOf();
            if (!id) return;
            e.stopPropagation();
            if (t.hasAttribute('data-co-o')) setField(sid2, id, t.getAttribute('data-co-o'), t.value);
            else if (t.hasAttribute('data-co-cl')) setChoice(sid2, id, parseInt(t.getAttribute('data-co-cl'), 10), 'label', t.value);
            else if (t.hasAttribute('data-co-cv')) setChoice(sid2, id, parseInt(t.getAttribute('data-co-cv'), 10), 'value', t.value);
        });
        el.addEventListener('input', function (e) {
            if (optOf(e.target)) e.stopPropagation();
        });
        el.addEventListener('keydown', function (e) {
            var t = e.target;
            if (t.tagName === 'INPUT' && optOf(t)) {
                e.stopPropagation();
                if (e.key === 'Enter') { e.preventDefault(); t.blur(); }
                else if (e.key === 'Escape') { e.preventDefault(); t.value = t.defaultValue; t.blur(); }
                return;
            }
            var orow = t.classList && t.classList.contains('sd-co-oprow') ? t : null;
            if (!orow) return;
            var rows = Array.prototype.slice.call(el.querySelectorAll('.sd-co-oprow'));
            var at = rows.indexOf(orow);
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                var to = rows[at + (e.key === 'ArrowDown' ? 1 : -1)];
                if (to) to.focus();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                orow.click();
            } else if (e.key === 'Delete' || e.key === 'Backspace') {
                e.preventDefault();
                e.stopPropagation();
                deleteOption(sidOf(), orow.getAttribute('data-co-opt'));
            }
        });
    }

    return {
        fillOptions: fillOptions,
        addOption: addOption,
        deleteOption: deleteOption,
        choicesFor: choicesFor,
        startPick: startPick,
        stopPick: stopPick
    };
});
