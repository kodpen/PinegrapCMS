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
 * back from the browser's history or its tab is shown again.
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
    // The server refuses a site form sent within three seconds of its values.
    var READ = 3000;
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

    function fresh() {
        return came > 0 && Date.now() - came < FRESH;
    }

    function fill(token) {
        forms().forEach(function (form) {
            var box = field(form, 'token');

            if (box) {
                box.value = token;
            }
        });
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
            fill(token);
            waiting.forEach(function (one) { one(token !== ''); });
        }

        if (typeof window.fetch !== 'function') {
            end(null);
            return;
        }
        window.fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'forms=' + encodeURIComponent(kinds())
        }).then(function (answer) {
            return answer.ok ? answer.json() : null;
        }).then(end, function () { end(null); });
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

        // A site form is not sent sooner than the server takes it.
        var rest = (filled && press.form.getAttribute('data-pg-values').indexOf('form:') === 0) ? READ - (Date.now() - came) : 0;

        setTimeout(function () {
            if (held !== press) {
                return;
            }
            clearTimeout(press.slow);
            say(false);
            held = null;
            send(press.form, press.button, press.bare);
        }, Math.max(0, rest));
    }

    // Whether the form goes as it is; otherwise it is held until it has its
    // values. bare: a script sent it, not a button.
    function goes(form, button, bare) {
        if (!held && fresh() && !(form.getAttribute('data-pg-values').indexOf('form:') === 0 && Date.now() - came < READ)) {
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

        if (form !== going && ours(form) && !goes(form, e.submitter || ((pressed && pressed.form === form) ? pressed : null), false)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);

    forms().forEach(function (form) {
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
