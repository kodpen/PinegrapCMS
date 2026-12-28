/**
 * Pinegrap - Enterprise Website Platform
 *
 * The forms of a page that came from the page cache. Such a page holds no
 * visitor's token: it is asked for (form_values.php) when a marked form is
 * first touched, in one call for every form of the page, and never by just
 * reading the page: a form in the footer is on every page.
 *
 * A form sent before its values came waits for them and then goes with the
 * same button. The press is held after the browser's own validation and
 * before any other script sees it, so the form's own scripts run once, on the
 * press that goes. A form a script sends itself (form.submit(), which fires no
 * event) waits the same way. When the values cannot be had, the form goes without them,
 * as from a browser without scripts: the server keeps what was typed and asks
 * to press the button again.
 *
 * Values count for ten minutes, and are asked for again after a page comes
 * back from the browser's history or its tab is shown again. A site form
 * (form:12) then takes the new token alone: its drawing's key stays with it,
 * by which the server knows the same form sent twice, and so does its drawn
 * time until the server would refuse it as old. Its CAPTCHA question, for
 * which the copy has only the place, stays while the server can take its
 * answer: the call names it, and a new one comes only when it cannot.
 *
 * Printed by includes/fn/page_cache_forms.php; data-url is the address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var FRESH = 600000;
    var WAIT = 10000;
    // The longest wait for the answer of the call that counts the view.
    var VIEW = 3000;
    // The server refuses a site form sent within three seconds of its drawn
    // time, which is when its values were given, or more than a day after it.
    var READ = 3000;
    var DAY = 86400000;
    // A press held longer than this says that it is being sent.
    var QUIET = 400;

    var script = document.currentScript;
    var url = (script && script.getAttribute('data-url')) || '';
    var folder = url.slice(0, url.lastIndexOf('/') + 1);
    var came = 0;
    var call = 0;
    var asking = null;
    var held = null;
    var going = null;
    var pressed = null;

    // A field named "action" hides the form's own property, so attributes are
    // read. The token is given only to a form that posts to this site's own
    // software folder.
    function ours(form) {
        if (!form || form.nodeName !== 'FORM' || !form.getAttribute('data-pg-values') || !field(form, 'pg_kept')) {
            return false;
        }
        var action = form.getAttribute('action') || '';

        return folder !== '' && action.indexOf(folder) === 0 && action.slice(folder.length).indexOf('/') === -1;
    }

    function field(form, name) {
        return form.querySelector('input[name="' + name + '"]');
    }

    function forms() {
        return Array.prototype.filter.call(document.querySelectorAll('form[data-pg-values]'), ours);
    }

    function kinds() {
        var list = [];

        forms().forEach(function (form) {
            var kind = form.getAttribute('data-pg-values');

            if (list.indexOf(kind) === -1) {
                list.push(kind);
            }
        });

        return list.slice(0, 10).join(',');
    }

    // The key of the question each form with a place for one holds.
    function questions() {
        return forms().map(function (form) {
            var key = form.querySelector('[data-pg-captcha]') ? field(form, 'captcha_validation') : null;

            return key ? '&' + encodeURIComponent('captcha[' + form.getAttribute('data-pg-values') + ']') + '=' + encodeURIComponent(key.value) : '';
        }).join('');
    }

    function fresh() {
        return came > 0 && Date.now() - came < FRESH;
    }

    function site(form) {
        return form.getAttribute('data-pg-values').indexOf('form:') === 0;
    }

    // The keys of the page's drawings in this entry of the browser's history,
    // by each form's place on the page: the shape pg_cf_drawing_field()
    // writes, as Back may bring the page drawn afresh in place of the copy.
    function keys() {
        return Object.assign({}, (history.state || {}).pgFormDrawing);
    }

    function place(box) {
        return Array.prototype.indexOf.call(document.getElementsByName('pg_form_drawing'), box) + 1;
    }

    // The question goes into its place: the label of the answer box, which
    // asks for an answer from then on. The block keeps its height, and so does a label
    // that stands above its box, so nothing moves; the question then stands
    // right above the box. Only a question in place of another is told.
    function putQuestion(form, question) {
        var box = field(form, 'captcha_submitted_answer');
        var key = field(form, 'captcha_validation');
        var label = form.querySelector('[data-pg-captcha]');
        var line = form.querySelector('[data-pg-captcha-changed]');
        var block = label ? label.closest('.captcha') : null;

        if (!box || !key || !label || !question || !question.key) {
            return;
        }
        var place = label.getBoundingClientRect();

        if (block) {
            block.style.minHeight = block.getBoundingClientRect().height + 'px';
        }
        if (label !== box && box.getBoundingClientRect().top >= place.bottom - 1) {
            label.style.cssText = 'display:inline-flex;align-items:flex-end;min-height:' + place.height + 'px';
        }
        if (line) {
            line.textContent = key.value ? line.getAttribute('data-pg-captcha-changed') : '';
        }
        // A classic layout may ask in the box itself.
        if (label === box) {
            box.placeholder = question.question;
        } else {
            label.textContent = ' ' + question.question;
        }
        field(form, 'captcha_correct_answer').value = question.fake;
        key.value = question.key;
        box.value = '';
        if (box.hasAttribute('data-pg-required')) {
            box.required = true;
        }

        // Entered before it had a question: entered again, so a screen reader
        // says it.
        if (document.activeElement === box) {
            box.blur();
            box.focus();
        }
    }

    function fillOne(form, given) {
        var issued = field(form, 'pg_form_issued');
        var drawing = field(form, 'pg_form_drawing');
        var kept;

        if (issued && given.pg_form_issued && (!issued.value || Date.now() - issued.pgCame > DAY - 2 * FRESH)) {
            issued.value = given.pg_form_issued;
            issued.pgCame = Date.now();
        }
        putQuestion(form, given.captcha);
        if (drawing && !drawing.value && given.pg_form_drawing) {
            drawing.value = given.pg_form_drawing;
            try {
                kept = keys();
                kept[place(drawing)] = drawing.value;
                history.replaceState(Object.assign({}, history.state, { pgFormDrawing: kept }), '');
            } catch (e) {}
        }
    }

    function fill(token, given) {
        forms().forEach(function (form) {
            var box = field(form, 'token');

            if (box) {
                box.value = token;
            }
            if (token !== '') {
                fillOne(form, given[form.getAttribute('data-pg-values')] || {});
            }
        });
    }

    // How long a site form still has to wait before the server takes it.
    function rest(form) {
        var issued = site(form) ? field(form, 'pg_form_issued') : null;

        return (issued && issued.value) ? Math.max(0, READ - (Date.now() - issued.pgCame)) : 0;
    }

    // A site form checks itself when it is sent (pg_cf_validation_script()):
    // one that will not go is not held, so it says at once what is missing.
    function refused(form, button) {
        return site(form) && !(button && button.hasAttribute('formnovalidate'))
            && !HTMLFormElement.prototype.checkValidity.call(form);
    }

    // The call that counts the view of the page (pg_page_cache_beacon_inject())
    // starts the session of a first visit, as the call for the values does. Two
    // at once start two, and the answer that comes last is the one that stays:
    // the token would be the other's.
    function afterView(go) {
        var view = window.pgPageView;
        var gone = false;
        var timer;

        function once() {
            if (!gone) {
                gone = true;
                clearTimeout(timer);
                go();
            }
        }

        if (!view) {
            go();
            return;
        }
        timer = setTimeout(once, VIEW);
        view.then(once);
    }

    // One call at a time; done(true) once the forms are filled, done(false)
    // when they could not be: they are left empty then, which the server
    // answers by drawing the form again.
    function ask(done) {
        if (asking) {
            asking.push(done);
            return;
        }
        asking = [done];

        var mine = ++call;
        var timer = setTimeout(function () { end(null); }, WAIT);

        function end(answer) {
            if (mine !== call || !asking) {
                return;
            }
            clearTimeout(timer);

            var waiting = asking;
            var token = (answer && typeof answer.token === 'string') ? answer.token : '';

            asking = null;
            call++;
            came = (token !== '') ? Date.now() : 0;
            fill(token, (answer && answer.forms) || {});
            waiting.forEach(function (one) { one(token !== ''); });
        }

        if (typeof window.fetch !== 'function') {
            end(null);
            return;
        }
        afterView(function () {
            window.fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'forms=' + encodeURIComponent(kinds()) + questions()
            }).then(function (answer) {
                return answer.ok ? answer.json() : null;
            }).then(end, function () { end(null); });
        });
    }

    // The form a field or a button belongs to, one outside it that names it
    // (form="") included.
    function formOf(target) {
        var part = (target && target.closest) ? target.closest('button, input, select, textarea') : null;

        return (part && part.form) || ((target && target.closest) ? target.closest('form') : null);
    }

    function touched(e) {
        if (!fresh() && !asking && ours(formOf(e.target))) {
            ask(function () {});
        }
    }

    function say(on) {
        window.dispatchEvent(new CustomEvent('pg-send-held', { detail: { on: on } }));
    }

    function send(form, button, bare) {
        going = form;
        try {
            if (bare) {
                HTMLFormElement.prototype.submit.call(form);
            } else if (typeof form.requestSubmit === 'function') {
                form.requestSubmit((button && button.form === form) ? button : undefined);
            } else if (button) {
                button.click();
            } else {
                HTMLFormElement.prototype.submit.call(form);
            }
        } finally {
            going = null;
        }
    }

    function release(filled) {
        var press = held;

        if (!press) {
            return;
        }

        setTimeout(function () {
            if (held !== press) {
                return;
            }
            clearTimeout(press.slow);
            say(false);
            held = null;
            send(press.form, press.button, press.bare);
        }, (filled && (press.bare || !refused(press.form, press.button))) ? rest(press.form) : 0);
    }

    // Whether the form goes as it is; otherwise it is held until it has its
    // values. bare: a script sent it, not a button.
    function goes(form, button, bare) {
        if (!held && fresh() && rest(form) === 0) {
            return true;
        }
        if (!held) {
            held = { form: form, button: button, bare: bare, slow: setTimeout(function () { say(true); }, QUIET) };

            if (fresh()) {
                release(true);
            } else {
                ask(release);
            }
        }
        return false;
    }

    function drop() {
        if (held) {
            clearTimeout(held.slow);
            say(false);
            held = null;
        }
    }

    // Back to a copy that was loaded anew: its forms are the drawings they were.
    try {
        if (performance.getEntriesByType('navigation')[0].type === 'back_forward') {
            forms().filter(site).forEach(function (form) {
                var drawing = field(form, 'pg_form_drawing');

                if (drawing) {
                    drawing.value = keys()[place(drawing)] || '';
                }
            });
        }
    } catch (e) {}

    ['focusin', 'pointerdown', 'input', 'change'].forEach(function (type) {
        document.addEventListener(type, touched, { capture: true, passive: true });
    });

    // The button of a press, for a browser whose submit event does not name it.
    document.addEventListener('click', function (e) {
        var part = (e.target && e.target.closest) ? e.target.closest('button, input') : null;

        pressed = (part && part.form && (part.type === 'submit' || part.type === 'image')) ? part : null;
    }, true);

    window.addEventListener('submit', function (e) {
        var form = e.target;

        if (form === going || !ours(form)) {
            return;
        }
        var button = e.submitter || ((pressed && pressed.form === form) ? pressed : null);

        if (!refused(form, button) && !goes(form, button, false)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    // A field named "submit" hides the method and cannot be replaced: no script
    // sends such a form by itself.
    forms().forEach(function (form) {
        if (typeof form.submit !== 'function') {
            return;
        }
        form.submit = function () {
            if (!ours(form) || goes(form, null, true)) {
                HTMLFormElement.prototype.submit.call(form);
            }
        };
    });

    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            drop();
            came = 0;
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && !held) {
            came = 0;
        }
    });
})();
