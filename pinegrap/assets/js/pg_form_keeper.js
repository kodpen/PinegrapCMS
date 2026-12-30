/**
 * Pinegrap - Enterprise Website Platform
 *
 * Keeps what a person typed in a panel form until it is saved. One script
 * for every screen whose form is posted to the server:
 *
 * - leaving the page while the form differs from what it was before the
 *   person's first key or press asks first (the browser's own question on
 *   beforeunload);
 * - Save asks session_state.php first. When the sign-in has ended, somebody
 *   else signed in in this browser, or the connection is gone, nothing is
 *   sent: the page stays with every field as it is and a dialog says why.
 *   When the same person signed in again, the form gets the new form token
 *   and goes out;
 * - a save under way is not sent a second time.
 *
 * A form takes part when it is posted and has a submit button. A screen that
 * saves on its own and stays or moves on by script calls
 * window.pgFormKeeper.saved(form).
 *
 * window.PGFormKeeper holds the rules without a page, also loaded by Node in
 * tests/form_keeper_test.php; window.pgFormKeeper is the page's keeper.
 *
 * Served minified in assets/js/backend.min.js, after backend.src.js
 * (pg_js_bundles(), includes/fn/asset_lists.php); the landing builds it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // How long a second Save of the same form is held back. The page is gone
    // long before, unless the server is slow; then a second press would make
    // a second record.
    var HOLD_MS = 30000;

    // How long the question to session_state.php may take. A slow answer is
    // no reason to keep a save back: the form is sent and the server decides.
    var ASK_MS = 6000;

    // How far the start of the page that answers a send may lie from it.
    var SEND_MS = 10000;

    // Whether a press on a form that was sent just before is held back.
    //   it: {until, pressed}, pressed the button it was sent by, null for
    //       one with typed work (pressedBy())
    // Typed work goes once, whichever button sends it: "Save" and "Save &
    // Continue" would make two records. Without any, each button asks for
    // something of its own (the download of one backup, then of another).
    function holds(it, button, now) {
        return (now < it.until) && !(it.pressed && button && (it.pressed !== button));
    }

    // The button a send is remembered by, null when it takes typed work along.
    // One marked data-pg-file only fetches a file, so ticked rows or a chosen
    // date sent with it are not work a second send could store twice.
    function pressedBy(button, typed) {
        return (button && (!typed || button.hasAttribute('data-pg-file'))) ? button : null;
    }

    // The answer of a send turned out to be a file, so the page stays: the same
    // button may ask for it again. Typed work stays held: the sign of a file is
    // a cookie, and a download of another tab leaves the same one.
    function fileCame(it) {
        if (it && it.pressed) {
            it.until = 0;
            return true;
        }

        return false;
    }

    // Whether a control's value counts as the person's work.
    //   control: {name, type, id, disabled}
    //   edited:  whether a rich text or code editor holds the control's text
    function counts(control, edited) {
        if (!control.name || (control.name === 'token') || edited) {
            return false;
        }

        return ['submit', 'button', 'image', 'reset', 'search', 'fieldset', 'object', 'output'].indexOf(control.type) === -1;
    }

    // One control as text; '' for one that would not be sent, so an unticked
    // box and a box that was never there read the same.
    function read(control) {
        var value;

        if ((control.type === 'checkbox') || (control.type === 'radio')) {
            if (!control.checked) {
                return '';
            }

            value = control.value;
        } else if (control.type === 'file') {
            value = Array.prototype.map.call(control.files || [], function (file) {
                return file.name + ':' + file.size;
            }).join('|');

            if (value === '') {
                return '';
            }
        } else if (control.type === 'select-multiple') {
            value = Array.prototype.filter.call(control.options || [], function (option) {
                return option.selected;
            }).map(function (option) {
                return option.value;
            }).join('|');
        } else {
            value = String(control.value).replace(/\r\n?/g, '\n');
        }

        return encodeURIComponent(control.name) + '=' + encodeURIComponent(value);
    }

    // The form as one text. edited(control) tells the text areas an editor
    // keeps; skip(control) the ones nobody typed in (a filled-in password).
    function snapshot(controls, edited, skip) {
        return Array.prototype.filter.call(controls, function (control) {
            return counts(control, edited(control)) && !skip(control);
        }).map(read).filter(function (text) {
            return text !== '';
        }).join('&');
    }

    // Whether a send waits for session_state.php's answer: typed work always.
    // A form nobody changed goes out at once, but not without a connection,
    // where the browser's own error page would take the screen's place.
    function asksFirst(url, typed, online) {
        return !!url && (typed || !online);
    }

    // What a save does with session_state.php's answer.
    //   answer: {signed_in, view, user}, or null when the request failed
    //   page:   {view, user} as this page was drawn; user 0 when not known
    // 'send', 'renew' (the same person signed in again: a new form token
    // first), 'ended', 'other' or 'offline'.
    function decide(answer, page) {
        if (!answer) {
            return 'offline';
        }

        if (answer.signed_in !== true) {
            return 'ended';
        }

        if ((page.view === '') || (answer.view === page.view)) {
            return 'send';
        }

        return (page.user > 0) && (answer.user === page.user) ? 'renew' : 'other';
    }

    // The answer in a response of session_state.php. A 503 comes from a site
    // whose database is away (includes/db_guard.php) and says nothing about
    // the sign-in, whatever its body holds: null, as with no connection.
    function heard(response) {
        return (response.status === 503) ? Promise.resolve(null) : response.json();
    }

    // Whether one of the page's error boxes tells of a refused save. A box a
    // screen keeps for a later fault, empty or put away, tells nothing.
    //   text: what it says; away: it or what holds it is .d-none or [hidden]
    function tellsError(text, away) {
        return !away && (String(text).trim() !== '');
    }

    // A short digest: enough to tell two forms apart, nothing to read back.
    function digest(text) {
        var sum = 2166136261;

        for (var i = 0; i < text.length; i++) {
            sum = Math.imul(sum ^ text.charCodeAt(i), 16777619);
        }

        return (sum >>> 0).toString(36);
    }

    // What a form is known by when its page is drawn anew: its id, its
    // address and its hidden and submit fields. Names stay readable, values
    // (the query of the address too) are digests; the form token and what a
    // person types in are left out.
    //   form: {id, to: path and query it is sent to, controls}
    function markOf(form) {
        var to = form.to.split('?');
        var names = [];
        var values = [digest(to.slice(1).join('?'))];

        Array.prototype.forEach.call(form.controls, function (control) {
            if (control.name && (control.name !== 'token') && ((control.type === 'hidden') || (control.type === 'submit'))) {
                names.push(control.name);
                values.push(digest(String(control.value)));
            }
        });

        return { id: form.id, to: to[0], names: names.join(' '), values: values };
    }

    // Forms of one kind: a row's form and the next row's.
    function alike(a, b) {
        return (a.id === b.id) && (a.to === b.to) && (a.names === b.names) && (a.values.length === b.values.length);
    }

    function equal(a, b) {
        return alike(a, b) && (a.values.join() === b.values.join());
    }

    // The mark of the form that is sent, with how many of its page are of
    // its kind, how many equal it, and its place among the equal ones.
    function sentMark(marks, index) {
        var mine = marks[index];
        var same = function (mark) {
            return equal(mine, mark);
        };

        return {
            id: mine.id,
            to: mine.to,
            names: mine.names,
            values: mine.values,
            kind: marks.filter(function (mark) {
                return alike(mine, mark);
            }).length,
            same: marks.filter(same).length,
            place: marks.slice(0, index).filter(same).length
        };
    }

    // The place of the sent form among the marks of the page now, or -1.
    function findSent(sent, marks) {
        var all = marks.map(function (mark, index) {
            return index;
        });
        var hits = all.filter(function (index) {
            return sent.id && (marks[index].id === sent.id);
        });

        if (hits.length === 1) {
            return hits[0];
        }

        hits = all.filter(function (index) {
            return alike(sent, marks[index]);
        });

        // A value all of them share (the way back, a count) may have changed
        // with the new page and tells no form from another. With fewer forms
        // than before the sent one may be gone, so every value has to agree.
        var fewer = hits.length < sent.kind;
        var telling = sent.values.map(function (value, at) {
            return fewer || hits.some(function (index) {
                return marks[index].values[at] !== marks[hits[0]].values[at];
            });
        });

        hits = hits.filter(function (index) {
            return sent.values.every(function (value, at) {
                return !telling[at] || (marks[index].values[at] === value);
            });
        });

        return (hits.length === sent.same) ? hits[sent.place] : -1;
    }

    // The forms of the page, by their place, that hold the refused work: the
    // one that was sent. When it is not there any more, those on screen
    // beside the error, else none.
    //   sent:  sentMark() of the page before, null when not known
    //   forms: [{mark, shown, near: whether it stands beside an error}]
    function refusedForms(sent, forms) {
        if (forms.length === 1) {
            return [0];
        }

        var found = sent ? findSent(sent, forms.map(function (form) {
            return form.mark;
        })) : -1;

        if (found !== -1) {
            return [found];
        }

        return forms.map(function (form, index) {
            return (form.shown && form.near) ? index : -1;
        }).filter(function (index) {
            return index !== -1;
        });
    }

    // Whether a page was opened by the send itself. Its age counts from the
    // moment the send began, however slow the server was; a page opened later
    // on (the send was a download, its tab was closed) is another visit.
    //   when: time of the send; now: time now; age: ms since the page's start
    function answersSend(when, now, age) {
        return Math.abs(now - age - when) < SEND_MS;
    }

    var rules = {
        HOLD_MS: HOLD_MS, holds: holds, pressedBy: pressedBy, fileCame: fileCame, tellsError: tellsError, markOf: markOf, sentMark: sentMark, refusedForms: refusedForms, answersSend: answersSend,
        counts: counts, read: read, snapshot: snapshot, asksFirst: asksFirst, decide: decide, heard: heard
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = rules;
        return;
    }

    root.PGFormKeeper = rules;

    // Loaded twice (a screen inside a frame of its own has its own window).
    if (root.pgFormKeeper) {
        return;
    }

    var doc = root.document;
    var kept = new WeakMap();
    var page = { view: '', user: 0, texts: null };
    var stateUrl = '';
    var ready = false;
    var early = false;
    var delivered = 0;
    var REFUSED = 'pg_form_sent';

    // The changed form that was sent last from this page.
    var last = null;
    var held = null;            // the form sent last, changed or not

    function record(form) {
        var it = kept.get(form);

        if (!it) {
            it = { baseline: null, mark: null, sent: false, refused: false, asking: false, until: 0, pressed: null, keyed: new WeakSet() };
            kept.set(form, it);
        }

        return it;
    }

    // Attributes are read, not properties: a button named "id" or "method"
    // stands in front of the form's own.
    function takesPart(form) {
        if (!form || (form.nodeName !== 'FORM') || (String(form.getAttribute('method')).toLowerCase() !== 'post')) {
            return false;
        }

        // The settings dialog tracks its own panes (pgSettingsModal.unsaved()).
        if (form.closest('#pg_settings_modal')) {
            return false;
        }

        return Array.prototype.some.call(form.elements, function (control) {
            return control.type === 'submit';
        });
    }

    function forms() {
        return Array.prototype.filter.call(doc.querySelectorAll('form'), takesPart);
    }

    function richEditor(control) {
        var all = root.CKEDITOR && root.CKEDITOR.instances;

        return (control.nodeName === 'TEXTAREA') && all && control.id && Object.prototype.hasOwnProperty.call(all, control.id)
            ? all[control.id] : null;
    }

    function edited(control) {
        return (control.nodeName === 'TEXTAREA')
            && !!(richEditor(control) || (root.pgCodeEditors && control.id && root.pgCodeEditors[control.id]));
    }

    function read_form(form, it) {
        return snapshot(form.elements, edited, function (control) {
            return (control.type === 'password') && !it.keyed.has(control);
        });
    }

    function richChanged(form) {
        return Array.prototype.some.call(form.elements, function (control) {
            var editor = richEditor(control);

            try {
                return !!editor && editor.checkDirty();
            } catch (e) {
                return false;
            }
        });
    }

    // Closed dialogs and folded screens keep their forms; what is not on
    // screen was put away by the person. A form may stand empty while its
    // fields are elsewhere and name it (form="...": an order's staff note).
    function shown(form) {
        return form.isConnected && ((form.getClientRects().length > 0) || Array.prototype.some.call(form.elements, function (control) {
            return !form.contains(control) && (control.getClientRects().length > 0);
        }));
    }

    function changed(form) {
        var it = record(form);

        if (it.sent || !shown(form)) {
            return false;
        }

        return it.refused || ((it.baseline !== null) && (read_form(form, it) !== it.baseline)) || richChanged(form);
    }

    // As the page was drawn: scripts and buttons add hidden fields later.
    function mark(form) {
        var it = record(form);

        if (!it.mark) {
            var to = form.getAttribute('action') || root.location.pathname;

            try {
                to = new URL(to, root.location.href);
                to = to.pathname + to.search;
            } catch (e) {}

            it.mark = markOf({ id: form.getAttribute('id') || '', to: to, controls: form.elements });
        }

        return it.mark;
    }

    // The mark a send left in this tab for this address, or null.
    function left() {
        try {
            var kept = JSON.parse(root.sessionStorage.getItem(REFUSED));

            return (kept && (kept.at === root.location.pathname)) ? kept : null;
        } catch (e) {
            return null;
        }
    }

    function forget() {
        try {
            root.sessionStorage.removeItem(REFUSED);
        } catch (e) {}
    }

    function baselines() {
        forms().forEach(function (form) {
            var it = record(form);

            mark(form);

            if (it.baseline === null) {
                it.baseline = read_form(form, it);
            }
        });
    }

    // The first key or press of a person: what scripts filled in by then is
    // not their work. A form that comes later (a dialog's) gets its own at
    // the next one.
    function gesture(e) {
        if (!e.isTrusted) {
            return;
        }

        if (!ready) {
            early = true;
            return;
        }

        baselines();

        var control = e.target;
        var form = control && control.form;

        if (form && (e.type !== 'pointerdown') && takesPart(form)) {
            var it = record(form);

            if (control.type === 'password') {
                it.keyed.add(control);
            }
        }
    }

    ['pointerdown', 'keydown', 'beforeinput'].forEach(function (type) {
        doc.addEventListener(type, gesture, true);
    });

    // Typing after a form was sent (an answer that was a download, a save a
    // script took over) is unsaved work again.
    function again(e) {
        var form = e.isTrusted && e.target && e.target.form;

        if (form && kept.has(form)) {
            record(form).sent = false;
        }
    }

    doc.addEventListener('input', again, true);
    doc.addEventListener('change', again, true);

    root.addEventListener('beforeunload', function (e) {
        if (!ready || !(forms().some(changed) || Array.from(windows.keys()).some(windowTyped) || (root.pgSettingsModal && root.pgSettingsModal.unsaved && root.pgSettingsModal.unsaved()))) {
            // A screen's own guard (the product, a code field) saw its submit
            // stopped while session_state.php was asked and takes the save
            // for a refused one. This listener was added before theirs.
            if (Date.now() - delivered < 5000) {
                e.stopImmediatePropagation();
            }

            return;
        }

        e.preventDefault();
        e.returnValue = '';
    });

    // A script's form.submit() fires no submit event.
    var send = root.HTMLFormElement.prototype.submit;

    root.HTMLFormElement.prototype.submit = function () {
        leaves(this);
        return send.apply(this, arguments);
    };

    function elsewhere(form, submitter) {
        var target = (submitter && submitter.getAttribute('formtarget')) || form.getAttribute('target');

        return !!target && (target.toLowerCase() !== '_self');
    }

    // The form goes to the server now.
    function leaves(form) {
        if (!takesPart(form)) {
            return;
        }

        var it = record(form);
        // Sent once more as it is: still the same work on its way.
        var was = changed(form) || (it.sent && (last === form));

        it.sent = true;

        // The answer opens in another window or frame; this page stays.
        if (elsewhere(form)) {
            return;
        }

        last = was ? form : null;
        forget();

        if (was) {
            var list = forms();

            try {
                root.sessionStorage.setItem(REFUSED, JSON.stringify({
                    at: root.location.pathname,
                    when: Date.now(),
                    form: sentMark(list.map(mark), list.indexOf(form))
                }));
            } catch (e) {}
        }
    }

    function ask() {
        return new Promise(function (resolve) {
            var timer = root.setTimeout(function () {
                resolve(undefined);
            }, ASK_MS);

            root.fetch(stateUrl, { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json' } }).then(function (response) {
                return heard(response);
            }).then(function (answer) {
                root.clearTimeout(timer);
                resolve(answer);
            }, function (error) {
                root.clearTimeout(timer);
                // An answer that is not JSON came from a server that is there.
                resolve((error instanceof SyntaxError) ? undefined : null);
            });
        });
    }

    // 'send' when a save may go out now, with the token renewed if it had to
    // be; else why not ('ended', 'other', 'offline').
    function clear() {
        return ask().then(function (answer) {
            // undefined: no answer in time, or not one to read.
            var what = (answer === undefined) ? 'send' : decide(answer, page);

            if (answer && answer.texts) {
                page.texts = answer.texts;
            }

            if (what !== 'renew') {
                return what;
            }

            return root.pgPanelToken.renew().then(function () {
                page.view = answer.view;
                return 'send';
            }, function () {
                return 'ended';
            });
        });
    }

    // Who this page was drawn for, and the sentences a save may need when
    // the server can no longer be asked.
    function know() {
        if (!stateUrl || page.texts) {
            return;
        }

        ask().then(function (answer) {
            if (answer) {
                page.texts = answer.texts || null;
                page.user = (answer.view === page.view) ? answer.user : 0;
            }
        });
    }

    function reason(what) {
        return (page.texts && page.texts[what]) || root.pgLang('The change could not be saved. Check the connection and try again.');
    }

    function tell(what, retry) {
        var text = (page.texts && page.texts[what]) || '';
        var signIn = (what === 'ended') || (what === 'other');

        if (!root.pgConfirm || !text) {
            root.alert(reason(what));
            return;
        }

        root.pgConfirm({
            title: page.texts.title,
            message: text,
            confirmText: signIn ? page.texts.sign_in : page.texts.again,
            cancelText: page.texts.stay,
            variant: 'primary',
            look: 'a',
            afterClose: true
        }).then(function (yes) {
            if (yes && signIn) {
                root.open(stateUrl.replace(/session_state\.php.*$/, 'index.php'), '_blank');
            } else if (yes) {
                retry();
            }
        });
    }

    // Sent without a second submit event: the handlers of the screen have
    // run. The pressed button's name, value and address go along as the
    // browser would send them.
    function deliver(form, submitter) {
        var added = null;
        var own;

        if (submitter) {
            if (submitter.name) {
                added = doc.createElement('input');
                added.type = 'hidden';
                added.name = submitter.name;
                added.value = submitter.value;
                form.appendChild(added);
            }

            if (submitter.hasAttribute('formaction')) {
                own = form.getAttribute('action');
                form.setAttribute('action', submitter.getAttribute('formaction'));
            }
        }

        leaves(form);
        delivered = Date.now();
        send.call(form);

        if (own !== undefined) {
            if (own === null) {
                form.removeAttribute('action');
            } else {
                form.setAttribute('action', own);
            }
        }

        if (added) {
            added.remove();
        }
    }

    // On window and registered after the panel's own guard: every handler of
    // the screen has run, and a form one of them took over is left alone.
    root.addEventListener('submit', function (e) {
        var form = e.target;

        if (!takesPart(form)) {
            return;
        }

        var it = record(form);

        if (e.defaultPrevented) {
            // Taken over by a script, or refused by one. A field marked wrong
            // is a refusal: the work is still unsaved.
            root.setTimeout(function () {
                if (!it.asking && !form.querySelector('.is-invalid, [aria-invalid="true"]')) {
                    it.sent = true;
                }
            }, 0);
            return;
        }

        if (elsewhere(form, e.submitter)) {
            return;
        }

        if (it.asking || holds(it, e.submitter, Date.now())) {
            e.preventDefault();
            return;
        }

        if (!asksFirst(stateUrl, changed(form), root.navigator.onLine !== false)) {
            it.pressed = pressedBy(e.submitter, changed(form));
            leaves(form);
            it.until = Date.now() + HOLD_MS;
            held = form;
            return;
        }

        e.preventDefault();
        it.asking = true;

        clear().then(function (what) {
            it.asking = false;

            if (what === 'send') {
                it.until = Date.now() + HOLD_MS;
                held = form;
                it.pressed = pressedBy(e.submitter, changed(form));
                deliver(form, e.submitter);
                return;
            }

            if (root.pgSubmitGuardForget) {
                root.pgSubmitGuardForget(form);
            }

            tell(what, function () {
                root.pgSubmitConfirmed(form, e.submitter);
            });
        });
    });

    // Sent by the leaving bar (pg_preloader_markup()) once a download begins.
    // The guard of a double press (backend.src.js) lets the button go too.
    root.addEventListener('pg:file-came', function () {
        if (held && fileCame(record(held)) && root.pgSubmitGuardForget) {
            root.pgSubmitGuardForget(held);
        }
    });

    root.addEventListener('pageshow', function (e) {
        if (!e.persisted) {
            return;
        }

        var refused = left();

        forget();

        forms().forEach(function (form) {
            var it = record(form);

            it.until = 0;

            // Straight back from the page the save was refused on. Another
            // form a script had stored before is not part of it.
            if (refused && it.sent && (form === last)) {
                it.sent = false;
                it.refused = true;
            }
        });
    });

    function cameBack() {
        try {
            return root.performance.getEntriesByType('navigation')[0].type === 'back_forward';
        } catch (e) {
            return false;
        }
    }

    // A page that says its form was stored ([data-pg-form-saved], the sheet
    // with an application's new key) reports a fault beside the save, not of it.
    function errors() {
        return doc.querySelector('[data-pg-form-saved]') ? [] : Array.prototype.filter.call(doc.querySelectorAll('.software_error, .alert.theme-danger, .invalid-feedback.d-block'), function (box) {
            return tellsError(box.textContent, !!box.closest('.d-none, [hidden]'));
        });
    }

    // A field of the form is marked wrong, or an error box stands in the
    // form or in the same window or card.
    function near(form, boxes) {
        return !!form.querySelector('.is-invalid, [aria-invalid="true"]') || boxes.some(function (box) {
            var part = box.closest('dialog, .card');

            return form.contains(box) || (!!part && part.contains(form));
        });
    }

    function start() {
        var host = doc.getElementById('pg-preloader');
        var list = forms();

        ready = true;

        if (host) {
            page.view = host.getAttribute('data-pg-view') || '';
            stateUrl = host.getAttribute('data-pg-session') || '';
        }

        // Back on the screen its own form was sent from, with an error on it,
        // or by the browser's Back from the error page the save answered
        // with: what the fields hold was refused, so it is still unsaved.
        var sent = left();
        var boxes = errors();

        list.forEach(mark);

        if (sent && (cameBack() || (boxes.length && answersSend(sent.when, Date.now(), root.performance.now())))) {
            refusedForms(sent.form, list.map(function (form) {
                return { mark: mark(form), shown: shown(form), near: near(form, boxes) };
            })).forEach(function (index) {
                record(list[index]).refused = true;
            });
        }

        // The error page has no form; the mark waits for the way back.
        if (!sent || list.length) {
            forget();
        }

        if (early) {
            baselines();
        }

        root.pgPanelToken.hold(function (token) {
            doc.querySelectorAll('form input[type="hidden"][name="token"]').forEach(function (field) {
                field.value = token;
            });
        });

        if (list.length) {
            know();
        }
    }

    if (doc.readyState === 'complete') {
        start();
    } else {
        root.addEventListener('load', function () {
            root.setTimeout(start, 0);
        });
    }

    // Windows that ask before a close drops what was typed in them: node =>
    // {start: the texts as they were when the person came to them, leaving}.
    var windows = new Map();

    function isText(control) {
        return control.isContentEditable || (control.nodeName === 'TEXTAREA')
            || ((control.nodeName === 'INPUT') && ['text', 'email', 'url', 'tel', 'number'].indexOf(control.type) !== -1);
    }

    function textOf(control) {
        return control.isContentEditable ? control.innerText.trim() : control.value;
    }

    // Only boxes still in the window count: one drawn again, or taken out
    // after its text was saved, is not lost by the close.
    function windowTyped(node) {
        var typed = false;
        var it = windows.get(node);

        if (it && !it.leaving && node.isConnected && node.open && (!it.when || it.when(node))) {
            it.start.forEach(function (before, control) {
                // A box of a form just sent is on its way to the server.
                var sent = control.form && kept.has(control.form) && record(control.form).sent;

                typed = typed || (!sent && node.contains(control) && (textOf(control) !== before));
            });
        }

        return typed;
    }

    function askDrop() {
        var texts = page.texts || {};

        if (!root.pgConfirm || !texts.drop) {
            return Promise.resolve(root.confirm(texts.drop || root.pgLang('Confirm')));
        }

        return root.pgConfirm({ title: texts.unsaved, message: texts.drop, confirmText: texts.discard, cancelText: texts.edit, variant: 'danger', look: 'a' });
    }

    root.pgFormKeeper = {
        // For a screen that sends its form itself: know() when the person
        // comes to it, maySend(retry, says) before the request; it resolves to
        // whether to send, and a dialog has said why when not. says(text)
        // is given the same reason, for the window the form stands in.
        know: know,
        maySend: function (retry, says) {
            if (!stateUrl) {
                return Promise.resolve(true);
            }

            return clear().then(function (what) {
                if (what !== 'send') {
                    if (says) {
                        says(reason(what));
                    }

                    tell(what, retry);
                }

                return what === 'send';
            });
        },
        // node: a dialog or drawer whose own buttons save it. options:
        //   ui    pgUI.dialog or pgUI.drawer
        //   ask   () => Promise of true when the text may be dropped; the
        //         panel's own question when left out
        //   when  (node) => false while the window holds nothing to lose (a
        //         record that saves itself)
        guardWindow: function (node, options) {
            if (windows.has(node)) {
                return;
            }

            var it = { start: new Map(), leaving: false, asking: false, when: options.when || null };

            windows.set(node, it);

            node.addEventListener('beforeinput', function (e) {
                var control = e.target.closest ? (e.target.closest('[contenteditable="true"]') || e.target) : null;

                if (e.isTrusted && control && isText(control) && !it.start.has(control)) {
                    it.start.set(control, textOf(control));
                }
            }, true);

            options.ui.on(node, 'hide', function (e) {
                if (e.target !== node || e.defaultPrevented || !windowTyped(node)) {
                    return;
                }

                e.preventDefault();

                if (it.asking) {
                    return;
                }

                it.asking = true;
                (options.ask || askDrop)().then(function (yes) {
                    it.asking = false;

                    if (yes) {
                        it.leaving = true;
                        options.ui.hide(node);
                    }
                });
            });

            options.ui.on(node, 'hidden', function (e) {
                if (e.target === node) {
                    it.start.clear();
                    it.leaving = false;
                }
            });
        },
        // The window is about to be closed by the screen itself: its work is
        // saved, or handed on.
        windowDone: function (node) {
            if (windows.has(node)) {
                windows.get(node).leaving = true;
            }
        },
        // A screen's own send stored nothing: the work is still unsaved.
        refused: function (form) {
            record(form).sent = false;
        },
        // The screen's own send was stored and the page is about to move on.
        leaving: function (form) {
            var it = record(form);

            it.sent = true;
            it.refused = false;
            delivered = Date.now();
        },
        // What the form holds now is saved.
        saved: function (form) {
            var it = record(form);

            it.baseline = read_form(form, it);
            it.refused = false;
            it.sent = false;
            it.until = 0;
        },
        changed: changed
    };
}(typeof window !== 'undefined' ? window : this));
