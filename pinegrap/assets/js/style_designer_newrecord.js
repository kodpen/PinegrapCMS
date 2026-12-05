/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - "New post": the Pages window's view opened by the
 * "New post" / "New record" button of a group of the "Content" tab. It asks
 * the Title and the required fields the record page prints nowhere (the
 * page's spots, PGRecordEditSpots), shows under the Title the address the
 * record will get, which can be typed when the collection has a slug field,
 * and "Create and write" makes the record through the item's own writer,
 * saved for later (designer/record_new_create, includes/fn/record_new.php),
 * then opens it on its page in the Preview with "Edit content here" on, as
 * a row of the tab does. A refusal stands under its field; nothing is made.
 * Not needed to open a page: the core runs this file the first time the
 * button is pressed (_sdPartLoad()) and hands it a host (_pgNewRecordHost()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
StyleDesigner.definePart('newrecord', function (K) {
    'use strict';

    var _sdT = K._sdT;
    var esc = K.esc;

    // The window's state while its view is open: host, the read's answer
    // (read), what was typed (values, address), whether the address is
    // being typed (addrOpen), the address the server gave (addr), refusals
    // by field id or 'address' (errors), the record page's spots (spots:
    // field ids, null when unknown), a request on its way (busy).
    var S = null;

    // ── Pure parts ──

    // The fields the window asks, in the form's order: the first Title
    // field always, every other required field the page has no spot for
    // and the window has a control for; `later` the required fields
    // without a spot it cannot ask. The twin of pg_rec_new_asked().
    function _nrAsked(fields, spots) {
        var spot = {}, title = 0, asked = [], later = [];
        (spots || []).forEach(function (id) { spot[id] = true; });
        (fields || []).forEach(function (f) { if (!title && f.rss === 'title' && f.control) title = f.id; });
        (fields || []).forEach(function (f) {
            if (f.id === title) { asked.push(f); return; }
            if (!f.required || spot[f.id]) return;
            (f.control ? asked : later).push(f);
        });
        return { asked: asked, later: later, title: title };
    }

    // The ids of the fields the spots show, once each.
    function _nrSpotIds(list) {
        var out = [];
        (list || []).forEach(function (s) { if (out.indexOf(s.field) === -1) out.push(s.field); });
        return out;
    }

    // The words of the window for the blog's form or another collection.
    function _nrWords(blog) {
        return blog ? { title: _sdT('New post'), line: _sdT('The post starts as a draft. Visitors see it after Publish.') }
                    : { title: _sdT('New record'), line: _sdT('The record starts as a draft. Visitors see it after Publish.') };
    }

    // ── Drawing ──

    function _nrLabel(f) {
        return f.label || f.name;
    }

    function _nrControl(f, last) {
        var v = S.values[f.id] !== undefined ? S.values[f.id] : (f.value || '');
        var bad = S.errors[f.id] ? ' aria-invalid="true" aria-describedby="sd-nr-bad-' + f.id + '"' : '';
        var at = ' id="sd-nr-f' + f.id + '" data-field="' + f.id + '"' + (last ? ' data-last="1"' : '') + bad;
        if (f.control === 'choice') {
            return '<select class="sd-nc-input"' + at + '><option value="">' + esc(_sdT('Choose…')) + '</option>' +
                   f.options.map(function (o, i) { return '<option value="' + esc(o) + '"' + (o === v ? ' selected' : '') + '>' + esc((f.labels && f.labels[i]) || o) + '</option>'; }).join('') + '</select>';
        }
        if (f.control === 'rich' || f.multiline) {
            return '<textarea class="sd-nc-input sd-nr-area" rows="4"' + at + '>' + esc(v) + '</textarea>';
        }
        var type = f.control === 'date' ? 'date' : 'text';
        return '<input type="' + type + '" class="sd-nc-input" autocomplete="off"' + (f.control === 'number' ? ' inputmode="decimal"' : '') +
               (f.id === S.set.title ? ' maxlength="255" placeholder="' + esc(_sdT('Write the title')) + '"' : '') + at + ' value="' + esc(v) + '">';
    }

    function _nrBad(key) {
        return S.errors[key] ? '<div class="sd-nc-bad" id="sd-nr-bad-' + key + '" role="alert">' + esc(S.errors[key]) + '</div>' : '';
    }

    // The address line under the Title: the page's address and the one the
    // record gets, muted; "Change" opens it to be typed when the collection
    // has a slug field.
    function _nrAddress() {
        var form = S.read.form;
        if (!form.pretty) return '';
        var shown = S.addr.address || '…';
        if (S.addrOpen) {
            return '<div class="sd-nc-addr sd-nr-addr"><span aria-hidden="true">' + esc(form.base || '/') + '</span>' +
                   '<input type="text" class="sd-nc-input" id="sd-nr-address" maxlength="255" autocomplete="off" value="' + esc(S.address) + '" placeholder="' + esc(S.addr.address || '') + '"' +
                   ' aria-label="' + esc(_sdT('Address')) + '"' + (S.errors.address ? ' aria-invalid="true" aria-describedby="sd-nr-bad-address"' : '') + '></div>' + _nrBad('address');
        }
        return '<div class="sd-nr-addr sd-nc-sub"><span class="sd-nr-url">' + esc((form.base || '/') + shown) + '</span>' +
               (form.slug ? ' <button type="button" class="sd-nc-link" data-act="address">' + esc(_sdT('Change')) + '</button>' : '') + '</div>';
    }

    function _nrBody() {
        var r = S.read;
        if (!r) return '<div class="sd-pw-empty">' + esc(S.failed ? _sdT('The collection could not be loaded.') : _sdT('Loading…')) + '</div>';
        if (r.status !== 'ok') {
            var h = '<div class="sd-pw-empty">' + esc(r.message || _sdT('The collection could not be loaded.')) + '</div>';
            if (r.status === 'approval') h += '<p class="sd-nc-hint"><a href="' + esc(S.host.itemUrl()) + '" target="_blank" rel="noopener">' + esc(_sdT('Add it on its own screen')) + '</a></p>';
            return h;
        }
        var asked = S.set.asked, h2 = '';
        asked.forEach(function (f, i) {
            h2 += '<label class="sd-nc-label" for="sd-nr-f' + f.id + '">' + esc(_nrLabel(f)) + (f.required || f.id === S.set.title ? '<span class="sd-nr-req" aria-hidden="true">*</span>' : '') + '</label>' +
                  _nrControl(f, i === asked.length - 1) + _nrBad(f.id);
            if (f.id === S.set.title) h2 += _nrAddress();
        });
        if (S.set.later.length) {
            h2 += '<p class="sd-nc-hint">' + esc(_sdT('Filled beside the page afterwards: {names}.').replace('{names}', function () { return S.set.later.map(_nrLabel).join(', '); })) + '</p>';
        }
        if (S.errors.form) h2 += '<div class="sd-nc-bad" role="alert">' + esc(S.errors.form) + '</div>';
        return h2 + '<p class="sd-nc-hint sd-nr-line">' + esc(_nrWords(S.host.group.blog).line) + '</p>';
    }

    function _nrDraw() {
        var v = S.view, words = _nrWords(S.host.group.blog), ok = S.read && S.read.status === 'ok';
        v.setAttribute('aria-label', words.title);
        v.innerHTML = '<div class="sd-pw-head sd-nc-head">' +
            '<button type="button" class="sd-pw-close sd-nc-back" data-act="back" title="' + esc(_sdT('Back')) + '" aria-label="' + esc(_sdT('Back')) + '"><span class="bi bi-arrow-left" aria-hidden="true"></span></button>' +
            '<span class="sd-nr-titles"><span class="sd-pw-title">' + esc(words.title) + '</span><span class="sd-nc-sub">' + esc(S.host.group.name) + '</span></span></div>' +
            '<div class="sd-nc-body">' + _nrBody() + '</div>' +
            '<div class="sd-pw-foot sd-nc-foot"><button type="button" class="sd-nc-btn" data-act="back">' + esc(_sdT('Cancel')) + '</button>' +
            (ok ? '<button type="button" class="sd-nc-btn sd-nc-primary" data-act="create"' + (S.busy ? ' disabled' : '') + '>' + esc(S.busy ? _sdT('Creating…') : _sdT('Create and write')) + '</button>' : '') + '</div>';
    }

    // Draws again, keeping the field being typed in and its caret.
    function _nrRedraw() {
        var a = document.activeElement, id = a && S.view.contains(a) ? a.id : '';
        var pos = (a && typeof a.selectionStart === 'number') ? [a.selectionStart, a.selectionEnd] : null;
        _nrDraw();
        var el = id ? S.view.querySelector('#' + id) : null;
        if (el) {
            el.focus({ preventScroll: true });
            if (pos && typeof el.setSelectionRange === 'function') { try { el.setSelectionRange(pos[0], pos[1]); } catch (e) { /* a date field */ } }
        }
    }

    // ── Server ──

    function _nrLoad() {
        var g = S.host.group;
        S.host.api('read', { form: g.form_page_id, page: g.page_id }).then(function (res) {
            if (!S) return;
            var r = (res && res.status === 'success') ? res.record_new : null;
            if (!r) { S.failed = true; _nrRedraw(); return; }
            S.read = r;
            if (r.status !== 'ok') { _nrRedraw(); return; }
            var edit = r.fields.filter(function (f) { return f.edit; }).map(function (f) {
                return { id: f.id, name: f.name, label: f.label, control: f.edit, rss: f.rss };
            });
            return S.host.spots(edit).then(function (list) {
                if (!S) return;
                S.spots = list ? _nrSpotIds(list) : null;
                S.set = _nrAsked(r.fields, S.spots);
                _nrDraw();
                _nrAddressAsk();
                var first = S.view.querySelector('[data-field]');
                if (first) first.focus({ preventScroll: true });
            });
        }, function () {
            if (!S) return;
            S.failed = true;
            _nrRedraw();
        });
    }

    // The address the Title (or the typed address) gives, asked after a
    // pause; an answer a later ask overtook is dropped.
    function _nrAddressAsk() {
        if (!S || !S.read || S.read.status !== 'ok' || !S.read.form.pretty) return;
        clearTimeout(S.timer);
        S.timer = setTimeout(function () {
            var ask = ++S.ask, title = S.values[S.set.title] || '';
            S.host.api('address', { form: S.host.group.form_page_id, title: title, address: S.addrOpen ? S.address : '' }).then(function (res) {
                if (!S || ask !== S.ask) return;
                var a = (res && res.status === 'success') ? res.record_new : null;
                if (!a || a.status !== 'ok') return;
                S.addr = { address: a.address, taken: !!a.taken };
                var key = S.addrOpen && S.address ? 'address' : S.set.title;
                delete S.errors[S.addrOpen ? S.set.title : 'address'];
                if (a.taken) S.errors[key] = _sdT('Another record has this address. Change the title or the address.');
                else if (S.errors[key] === _sdT('Another record has this address. Change the title or the address.')) delete S.errors[key];
                _nrRedraw();
            });
        }, 300);
    }

    function _nrCreate() {
        if (!S || S.busy || !S.read || S.read.status !== 'ok') return;
        var values = {};
        S.set.asked.forEach(function (f) { values[f.id] = S.values[f.id] !== undefined ? S.values[f.id] : (f.value || ''); });
        S.errors = {};
        // A collection without a Title field has no Title to ask for.
        if (S.set.title && !String(values[S.set.title] || '').trim()) {
            S.errors[S.set.title] = _sdT('Write a title first.');
            _nrRedraw();
            var t = S.view.querySelector('#sd-nr-f' + S.set.title);
            if (t) t.focus();
            return;
        }
        S.busy = true;
        _nrRedraw();
        S.host.api('create', { form: S.host.group.form_page_id, values: values, address: S.addrOpen ? S.address : '', spots: S.spots || [] }).then(function (res) {
            if (!S) return;
            S.busy = false;
            var c = (res && res.status === 'success') ? res.record_new : null;
            if (c && c.status === 'created') {
                var host = S.host;
                S = null;
                host.done(c.record);
                return;
            }
            if (c && c.status === 'invalid') {
                (c.errors || []).forEach(function (e) { S.errors[e.field_id === 'address' || S.set.asked.some(function (f) { return f.id === e.field_id; }) ? e.field_id : 'form'] = e.message; });
                if (S.errors.address && !S.addrOpen) { S.errors[S.set.title] = S.errors.address; delete S.errors.address; }
            } else {
                S.errors.form = (c && c.message) || _sdT('The record could not be made. Please try again.');
            }
            _nrRedraw();
            var bad = S.view.querySelector('[aria-invalid="true"]');
            if (bad) bad.focus();
        }, function () {
            if (!S) return;
            S.busy = false;
            S.errors.form = _sdT('The record could not be made. Please try again.');
            _nrRedraw();
        });
    }

    // ── Events ──

    function _nrBind(v) {
        v.addEventListener('click', function (e) {
            var b = e.target.closest('[data-act]');
            if (!b || !S) return;
            // The window's own handler would close it on the back arrow.
            e.stopPropagation();
            var act = b.getAttribute('data-act');
            if (act === 'back') { _nrClose(); return; }
            if (act === 'create') { _nrCreate(); return; }
            if (act === 'address') {
                S.addrOpen = true;
                S.address = S.addr.address || '';
                _nrDraw();
                var a = v.querySelector('#sd-nr-address');
                if (a) { a.focus(); a.select(); }
            }
        });
        var typed = function (e) {
            if (!S) return;
            var t = e.target;
            if (t.id === 'sd-nr-address') {
                S.address = t.value;
                delete S.errors.address;
                _nrAddressAsk();
                return;
            }
            var id = parseInt(t.getAttribute('data-field'), 10);
            if (!id) return;
            S.values[id] = t.value;
            if (S.errors[id]) { delete S.errors[id]; t.removeAttribute('aria-invalid'); var m = v.querySelector('#sd-nr-bad-' + id); if (m) m.remove(); }
            if (id === S.set.title) _nrAddressAsk();
        };
        v.addEventListener('input', typed);
        v.addEventListener('change', typed);
        // Enter in a line goes to the next field; in the last one it creates.
        v.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && S) { e.preventDefault(); e.stopPropagation(); _nrClose(); return; }
            if (e.key !== 'Enter' || e.shiftKey || e.isComposing || !S) return;
            var t = e.target;
            if (t.tagName === 'TEXTAREA' || t.tagName === 'BUTTON' || t.tagName === 'A') return;
            if (!t.closest('.sd-nc-body')) return;
            e.preventDefault();
            var all = [].slice.call(v.querySelectorAll('.sd-nc-body [data-field], #sd-nr-address'));
            var i = all.indexOf(t);
            if (t.getAttribute('data-last') === '1' || i === -1 || i === all.length - 1) _nrCreate();
            else all[i + 1].focus();
        });
    }

    function _nrClose() {
        if (!S) return;
        var host = S.host;
        clearTimeout(S.timer);
        S.view.remove();
        S = null;
        host.back();
    }

    // Opens the view in the Pages window `win`; host: group (form_page_id,
    // name, blog, page_id, sid), api(op, body), spots(fields), back(),
    // done(record), itemUrl().
    function open(win, host) {
        if (S && S.view && S.view.parentNode) S.view.remove();
        var v = document.createElement('div');
        v.className = 'sd-nc sd-nr';
        v.setAttribute('role', 'group');
        win.appendChild(v);
        S = { win: win, view: v, host: host, read: null, failed: false, set: { asked: [], later: [], title: 0 }, spots: null,
              values: {}, address: '', addrOpen: false, addr: { address: '', taken: false }, errors: {}, busy: false, timer: 0, ask: 0 };
        _nrBind(v);
        _nrDraw();
        var back = v.querySelector('[data-act="back"]');
        if (back) back.focus({ preventScroll: true });
        _nrLoad();
    }

    function close() {
        if (!S) return;
        clearTimeout(S.timer);
        if (S.view) S.view.remove();
        S = null;
    }

    return { open: open, close: close, _asked: _nrAsked, _spotIds: _nrSpotIds };
});
