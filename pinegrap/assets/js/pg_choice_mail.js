/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Send the answer by choice" of the visual designer's Custom Form Settings
 * (window.PGChoiceMail): who gets the answer of each choice of the page's own
 * form. The server sends the stored addresses with the form settings
 * (`choice_mail`, pg_cf_choice_mail_load()); none of them enters the tree.
 *
 * An address is held by the choice's element: p.choiceMail.at says of each
 * element (`<widget>:<_id>`) what its choice was when it was read, and
 * formSettings.choice_mail_to holds the lists typed since, so an unsaved
 * address is an unsaved change like the notification address. The Options
 * panel leaves a choice its element's id (_sdWriteChoices()), and so do undo
 * and redo.
 *
 * - same(): which choice of one list is which of another, the twin of
 *   pg_cf_same_choices().
 * - bind(), bindAll(): read the stored addresses onto the elements, before
 *   the first change and again after a save.
 * - send(): a page's form settings as a save sends them.
 * - any(): whether a choice has an address.
 * - partHtml(), foreignHtml(), wire(): the part of the panel, the same for
 *   another page's form to read, and its boxes' handlers.
 *
 * Called with the editor's readings of the form (K). It is loaded with the
 * core, not on first use: a choice has to be read before the first change
 * and sent with the save. A source of the designer's bundle, before the core
 * (pg_js_bundles()). tests/designer_choice_mail_test.php runs it in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

window.PGChoiceMail = function (K) {
    'use strict';

    var esc = K.esc;
    var _sdT = K._sdT;
    var opened = {};   // the fields unfolded in the panel, by lead id

    // Which stored choice each choice of a list is: array index => index.
    // Twin of pg_cf_same_choices().
    function same(stored, options) {
        var out = {}, taken = {};
        var t = function (c, k) { return String(c[k] === null || c[k] === undefined ? '' : c[k]).trim(); };
        [
            function (a, b) { return t(a, 'value') === t(b, 'value') && t(a, 'label') === t(b, 'label'); },
            function (a, b) { return t(a, 'value') === t(b, 'value'); }
        ].forEach(function (is) {
            options.forEach(function (o, i) {
                if (out[i] !== undefined) return;
                for (var k = 0; k < stored.length; k++) {
                    if (taken[k] || !is(stored[k], o)) continue;
                    out[i] = k;
                    taken[k] = true;
                    return;
                }
            });
        });
        var left = function (list, used) {
            var by = {};
            list.forEach(function (c, i) {
                if (used(i) || t(c, 'label') === '') return;
                (by['=' + t(c, 'label')] = by['=' + t(c, 'label')] || []).push(i);
            });
            return by;
        };
        var olds = left(stored, function (k) { return !!taken[k]; });
        var news = left(options, function (i) { return out[i] !== undefined; });
        Object.keys(news).forEach(function (l) {
            if (news[l].length === 1 && olds[l] && olds[l].length === 1) out[news[l][0]] = olds[l][0];
        });
        return out;
    }

    // The fields with choices of page `p`'s own form, each with its choices
    // as the save stores them: { sid, field, choices: [{ key, value, label }] }.
    function fieldsOf(p) {
        var out = [], names = {};
        K._cfWidgetsOn(K._pgTreeOf(p)).forEach(function (w) {
            if (!w.owns) return;
            var texts = {};
            K._cfControls(w.tree).forEach(function (c) { texts[c.node._id] = c.label ? c.label.text : ''; });
            K._cfFieldsOf(w.tree).forEach(function (f) {
                if (names[f.key] || ['pick list', 'radio button', 'check box'].indexOf(f.type) === -1) return;
                names[f.key] = true;
                var choices = [], seen = {};
                if (f.check) {
                    f.members.forEach(function (n) {
                        var v = String(K._cfNodeAttr(n, 'value') || '').trim();
                        if (v === '' || seen['=' + v] || K._cfIsOtherInput(n)) return;
                        seen['=' + v] = true;
                        choices.push({ key: w.sid + ':' + n._id, value: v, label: texts[n._id] || v });
                    });
                } else {
                    K._sdReadChoices(f.lead).forEach(function (c) {
                        var v = String(c.value || '').trim();
                        if (v !== '') choices.push({ key: w.sid + ':' + c.cid, value: v, label: String(c.label || '').trim() || v });
                    });
                }
                if (choices.length) out.push({ sid: w.sid, field: f, choices: choices });
            });
        });
        return out;
    }

    // Reads the stored addresses of page `p` onto the elements of its
    // choices, once. saveState() calls it before every change, so a choice
    // is known by its element before its text can differ from what is stored.
    // After a save the fresh settings are read again: what was sent
    // (`_sent`) tells which stored choice an element is, whatever was typed
    // while the save ran, and an address typed meanwhile stays.
    function bind(p) {
        var fs = p && p.formSettings;
        if (!fs || (p.choiceMail && p.choiceMail.of === fs)) return !!fs;
        var stored = Array.isArray(fs.choice_mail) ? fs.choice_mail : [];
        var fields = fieldsOf(p);
        // The widget's tree is still on its way.
        if (stored.length && !fields.length) return false;
        var before = p.choiceMail || {}, sent = before.sent || {}, at = {};
        fields.forEach(function (row) {
            var rec = (row.field.lead.props && row.field.lead.props._cf) || {};
            var id = (p.page_id > 0 && rec.ids) ? (parseInt(rec.ids[String(p.page_id)], 10) || 0) : 0;
            var name = String((sent[row.choices[0].key] || {}).field || row.field.name).toLowerCase();
            var hit = stored.filter(function (s) { return id > 0 && parseInt(s.id, 10) === id; })[0] ||
                      stored.filter(function (s) { return String(s.name || '').toLowerCase() === name; })[0];
            if (!hit || !Array.isArray(hit.options)) return;
            var match = same(hit.options, row.choices.map(function (c) { return sent[c.key] || c; }));
            row.choices.forEach(function (c, i) {
                if (match[i] === undefined || (before.sent && !sent[c.key])) return;
                var o = hit.options[match[i]];
                at[c.key] = { field: row.field.key, value: String(o.value), label: String(o.label), mail: String(o.mail || '') };
            });
        });
        // An address typed while the save ran is not in the fresh settings.
        var typed = before.to || {};
        Object.keys(typed).forEach(function (key) {
            if (typed[key] === (sent[key] || {}).mail) return;
            if (!fs.choice_mail_to) fs.choice_mail_to = {};
            fs.choice_mail_to[key] = typed[key];
        });
        p.choiceMail = { of: fs, at: at, bad: before.bad || {}, to: fs.choice_mail_to || {} };
        return true;
    }

    function bindAll() {
        K.pages().forEach(function (p) {
            if (p.formSettings && !(p.choiceMail && p.choiceMail.of === p.formSettings) &&
                Array.isArray(p.formSettings.choice_mail) && p.formSettings.choice_mail.length) bind(p);
        });
    }

    // The fields of fieldsOf() with what each choice was (`from`, null
    // for a new one), its stored addresses (`was`) and its addresses now
    // (`mail`). A choice whose element is another one now (moved by cut and
    // paste, a widget copied for this page) is found by its text among the
    // ones whose element is gone.
    function rowsOf(p) {
        if (!bind(p)) return [];
        var cm = p.choiceMail, to = p.formSettings.choice_mail_to || {}, rows = fieldsOf(p), here = {};
        rows.forEach(function (row) { row.choices.forEach(function (c) { here[c.key] = true; }); });
        var gone = Object.keys(cm.at).filter(function (k) { return !here[k]; });
        rows.forEach(function (row) {
            row.choices.forEach(function (c) {
                if (!cm.at[c.key]) {
                    for (var i = 0; i < gone.length; i++) {
                        var o = cm.at[gone[i]];
                        if (o.field !== row.field.key || o.value !== c.value || o.label !== c.label) continue;
                        cm.at[c.key] = o;
                        if (to[gone[i]] !== undefined && to[c.key] === undefined) to[c.key] = to[gone[i]];
                        gone.splice(i, 1);
                        break;
                    }
                }
                var was = cm.at[c.key] || null;
                c.from = was ? { value: was.value, label: was.label } : null;
                c.was  = was ? was.mail : '';
                c.mail = to[c.key] !== undefined ? to[c.key] : c.was;
                c.bad  = cm.bad[c.key];
            });
        });
        return rows;
    }

    // Whether a choice of page `p`'s form has an address: that form tells
    // somebody without a notification address.
    function any(p) {
        var rows = p ? rowsOf(p) : [];
        if (rows.length) return rows.some(function (r) { return r.choices.some(function (c) { return c.mail !== ''; }); });
        // The widget's tree is still on its way: what is stored.
        return ((p && p.formSettings && p.formSettings.choice_mail) || []).some(function (f) {
            return (f.options || []).some(function (o) { return String(o.mail || '') !== ''; });
        });
    }

    // The settings of page `p` as a save sends them: what every choice was
    // and is in place of the editor's own books. Without them (the widget's
    // tree never arrived) the server keeps what is stored.
    function send(p) {
        var out = {}, fs = p.formSettings || {}, sent = {}, list = [];
        Object.keys(fs).forEach(function (k) { if (k !== 'choice_mail' && k !== 'choice_mail_to') out[k] = fs[k]; });
        if (!bind(p)) return out;
        rowsOf(p).forEach(function (row) {
            row.choices.forEach(function (c) {
                list.push({ field: row.field.name, value: c.value, label: c.label, from: c.from, was: c.was, mail: c.mail });
                sent[c.key] = { field: row.field.name, value: c.value, label: c.label, mail: c.mail };
            });
        });
        // A page never saved has nothing stored to compare with.
        if (!(p.page_id > 0)) list.forEach(function (e) { e.was = ''; });
        p.choiceMail.sent = sent;
        out.choice_mail = list;
        return out;
    }

    // What the box of a choice holds: { mail, error }. The check is the
    // field screen's (validate_email_address()), one address or several with
    // commas, and no more than the column takes.
    function read(text) {
        var seen = {}, list = [], bad = '';
        String(text || '').split(',').forEach(function (a) {
            a = a.trim();
            if (a === '' || seen[a.toLowerCase()]) return;
            seen[a.toLowerCase()] = true;
            if (!/^([-!#$%&'*+.\/0-9=?A-Z^_`a-z{|}~])+@([-!#$%&'*+\/0-9=?A-Z^_`a-z{|}~]+\.)+([a-zA-Z]{2,63}|xn--[a-zA-Z0-9-]{1,59})$/i.test(a)) bad = bad || a;
            list.push(a);
        });
        var mail = list.join(', ');
        if (bad) return { mail: mail, error: _sdT('{var} is not an e-mail address. The list is not saved until it is corrected.', bad) };
        if (mail.length > 100) return { mail: mail, error: _sdT('The addresses of one choice take at most {var} characters. The list is not saved until it is shorter.', 100) };
        return { mail: mail, error: '' };
    }

    // The part of Custom Form Settings, '' while the form has no field with
    // choices. A field folds its choices.
    function partHtml(p, row) {
        var rows = rowsOf(p);
        if (!rows.length) return '';
        // Under its label (.sd-row-stack): a list of addresses needs the
        // panel's full width.
        return row(_sdT('Send the answer by choice'),
            rows.map(function (r) {
                var n = r.choices.filter(function (c) { return c.mail !== ''; }).length;
                var lead = r.field.lead._id;
                return '<details class="sd-cf-mail mb-1" data-node="' + esc(lead) + '"' + (opened[lead] ? ' open' : '') + '>' +
                    '<summary style="font-size:.72rem">' + esc(r.field.label) +
                        ' <span class="sd-cf-mail-n" style="color:#888">' + esc(_sdT('{var:1} of {var:2} with an address', [n, r.choices.length])) + '</span></summary>' +
                    r.choices.map(function (c, i) {
                        var id = 'sd-cf-mail-' + lead + '-' + i, shown = c.bad !== undefined ? c.bad : c.mail;
                        var error = c.bad !== undefined ? read(c.bad).error : '';
                        return '<div class="mt-1"><label for="' + esc(id) + '" style="font-size:.68rem">' + esc(c.label) + '</label>' +
                            '<input type="text" inputmode="email" autocomplete="off" class="form-control form-control-sm sd-cf-mail-to' + (error ? ' is-invalid' : '') + '" id="' + esc(id) + '" data-key="' + esc(c.key) + '"' +
                                ' value="' + esc(shown) + '" placeholder="' + esc(_sdT('sample@site.com')) + '" aria-describedby="' + esc(id) + '-e"' + (error ? ' aria-invalid="true"' : '') + '>' +
                            '<div class="invalid-feedback" id="' + esc(id) + '-e" style="font-size:.68rem;line-height:1.45">' + esc(error) + '</div></div>';
                    }).join('') +
                '</details>';
            }).join('') +
            '<div style="font-size:.66rem;color:#888;margin-top:3px;line-height:1.45">' +
                esc(_sdT('Whoever picks a choice, the answer also goes to its addresses. Separate several with commas. They are kept with this page\'s form, not in the design.')) +
            '</div>').replace('<div class="sd-prop-row', '<div class="sd-prop-row sd-row-stack');
    }

    // The same for another page's form, to read only.
    function foreignHtml(foreign, pageName) {
        var lines = [];
        ((foreign && foreign.settings && foreign.settings.choice_mail) || []).forEach(function (f) {
            var shown = (f.options || []).filter(function (o) { return String(o.mail || '') !== ''; });
            if (!shown.length) return;
            var field = (foreign.fields || []).filter(function (x) { return parseInt(x.id, 10) === parseInt(f.id, 10); })[0];
            lines.push('<div style="font-size:.7rem">' + esc((field && field.label) || f.name) + '</div>' +
                '<ul class="list-unstyled mb-1" style="font-size:.68rem;line-height:1.6;overflow-wrap:anywhere">' +
                shown.map(function (o) { return '<li>' + esc(o.label) + ': ' + esc(o.mail) + '</li>'; }).join('') + '</ul>');
        });
        if (!lines.length) return '';
        return lines.join('') + '<div style="font-size:.66rem;color:#888;line-height:1.45">' +
            esc(_sdT('These addresses belong to the form of the page {var} and are changed there.', pageName)) + '</div>';
    }

    function wire() {
        document.querySelectorAll('.sd-cf-mail').forEach(function (el) {
            el.addEventListener('toggle', function () { opened[el.dataset.node] = el.open; });
        });
        document.querySelectorAll('.sd-cf-mail-to').forEach(function (el) {
            el.addEventListener('change', function () {
                var p = K._pgActivePage();
                if (!p || !bind(p)) return;
                var key = el.dataset.key, got = read(el.value), fs = p.formSettings;
                var was = (p.choiceMail.at[key] || {}).mail || '';
                if (got.error) {
                    p.choiceMail.bad[key] = el.value;
                } else {
                    delete p.choiceMail.bad[key];
                    if (!fs.choice_mail_to || Array.isArray(fs.choice_mail_to)) fs.choice_mail_to = {};
                    fs.choice_mail_to[key] = got.mail;
                    // Back to what is stored is no change.
                    if (got.mail === was) delete fs.choice_mail_to[key];
                    if (!Object.keys(fs.choice_mail_to).length) delete fs.choice_mail_to;
                    p.choiceMail.to = fs.choice_mail_to || {};
                    el.value = got.mail;
                }
                el.classList.toggle('is-invalid', !!got.error);
                if (got.error) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
                var says = document.getElementById(el.id + '-e');
                if (says) says.textContent = got.error;
                var silent = document.getElementById('sd-cf-silent-warn');
                if (silent) silent.style.display = K.silent() ? '' : 'none';
                var box = el.closest('.sd-cf-mail'), count = box ? box.querySelector('.sd-cf-mail-n') : null;
                if (count) {
                    rowsOf(p).forEach(function (r) {
                        if (r.field.lead._id !== box.dataset.node) return;
                        count.textContent = _sdT('{var:1} of {var:2} with an address', [r.choices.filter(function (c) { return c.mail !== ''; }).length, r.choices.length]);
                    });
                }
            });
        });
    }

    return {
        same: same, bind: bind, bindAll: bindAll, rowsOf: rowsOf, any: any, send: send, read: read,
        partHtml: partHtml, foreignHtml: foreignHtml, wire: wire
    };
};
