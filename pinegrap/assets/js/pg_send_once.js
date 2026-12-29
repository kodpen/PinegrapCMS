/**
 * Pinegrap - Enterprise Website Platform
 *
 * A form of a site page is sent once. On a slow line the page stays as it
 * was after the button is pressed, so it is pressed again: the first post
 * has already added the product or opened the account, and the second does
 * it again or meets a token that no longer counts. While the answer of a
 * post is awaited, the same button does nothing more, and a line at the
 * foot of the window says that it is being sent. The line also comes by
 * itself when the answer takes long.
 *
 * Only a plain post into this window is watched: a script that sends the
 * form itself has stopped the event before it gets here. The button is
 * never disabled, so its name and value go with the form.
 *
 * Without a connection the browser would put its own error page in place of
 * the form and, on a tablet with no Back button, take what was typed with
 * it: the form stays and a line says why.
 *
 * pg_form_values.js holds a press until the form has its values: it asks for
 * the same line with the event pg-send-held (detail.on).
 *
 * A script that sends in place (a like, one's own comment) and gets no answer
 * asks with pg-send-lost before it goes the plain way: the site is asked, and
 * detail.go() is called when it answers, else the line says that there is no
 * connection and detail.stay() lets the control be pressed again.
 *
 * Printed by get_page_content.php; data-text and data-offline are the lines,
 * translated.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    // An answer that has not come by HOLD is not waited for any more: the
    // visitor may have stopped the page, or the post was a download. A
    // picked file goes up for minutes on a slow line.
    var HOLD = 20000;
    var HOLD_FILE = 180000;
    var SLOW = 3000;
    var script = document.currentScript;
    var text = (script && script.getAttribute('data-text')) || '';
    var offline = (script && script.getAttribute('data-offline')) || '';
    var reached = false;
    var sent = null;
    var line = null;

    function clear() {
        if (sent) {
            clearTimeout(sent.slow);
            clearTimeout(sent.end);
            sent = null;
        }
        if (line) {
            line.textContent = '';
            line.style.display = 'none';
        }
    }

    function say(words) {
        if (!words || !document.body) {
            return;
        }
        if (!line) {
            line = document.createElement('div');
            line.setAttribute('role', 'status');
            line.style.cssText = 'position:fixed;left:50%;bottom:1rem;transform:translateX(-50%);z-index:2147483001;display:none;'
                + 'box-sizing:border-box;width:max-content;max-width:calc(100vw - 2rem);padding:.75rem 1rem;border:1px solid #6c757d;border-radius:.5rem;'
                + 'background:#212529;color:#fff;font-size:1rem;line-height:1.4;text-align:center;pointer-events:none';
            document.body.appendChild(line);
        }
        line.style.display = 'block';
        line.textContent = words;
    }

    // The browser has no network. A site on this very machine answers all the
    // same, so it is asked, and then the form goes as it was pressed.
    function held(form, button) {
        if (reached || !window.navigator || window.navigator.onLine !== false || typeof window.fetch !== 'function' || typeof form.requestSubmit !== 'function') {
            return false;
        }
        window.fetch(script.src, { method: 'HEAD', cache: 'no-store' }).then(function () {
            reached = true;
            form.requestSubmit(button || undefined);
            reached = false;
        }, function () {});
        return true;
    }

    function opensHere(target) {
        target = (target || '').toLowerCase();
        return target === '' || target === '_self' || target === window.name.toLowerCase();
    }

    function carriesFile(form) {
        return Array.prototype.some.call(form.querySelectorAll('input[type="file"]'), function (field) {
            return field.value !== '';
        });
    }

    window.addEventListener('submit', function (e) {
        var form = e.target, button = e.submitter || null;

        if (e.defaultPrevented || !form || form.nodeName !== 'FORM') {
            return;
        }
        // A field named "method" or "target" hides the form's own property.
        if (((button && button.getAttribute('formmethod')) || form.getAttribute('method') || '').toLowerCase() !== 'post'
            || !opensHere((button && button.getAttribute('formtarget')) || form.getAttribute('target'))) {
            return;
        }
        if (sent && sent.form === form && sent.button === button) {
            e.preventDefault();
            say(text);
            return;
        }
        clear();
        if (held(form, button)) {
            e.preventDefault();
            say(offline);
            return;
        }
        sent = { form: form, button: button, slow: setTimeout(function () { say(text); }, SLOW), end: setTimeout(clear, carriesFile(form) ? HOLD_FILE : HOLD) };
    });

    window.addEventListener('pg-send-held', function (e) {
        clear();
        if (e.detail && e.detail.on) {
            say(text);
        }
    });

    window.addEventListener('pg-send-lost', function (e) {
        if (!offline || !e.detail || typeof window.fetch !== 'function') {
            return;
        }
        e.preventDefault();
        window.fetch(script.src, { method: 'HEAD', cache: 'no-store' }).then(e.detail.go, function () {
            e.detail.stay();
            clear();
            say(offline);
            // A browser that never noticed the loss tells of no return.
            if (!window.navigator || window.navigator.onLine !== false) {
                setTimeout(function () {
                    if (!sent) {
                        clear();
                    }
                }, HOLD);
            }
        });
    });

    // Back from the next page: everything can be sent again.
    window.addEventListener('pageshow', clear);

    window.addEventListener('online', function () {
        if (!sent) {
            clear();
        }
    });
})();
