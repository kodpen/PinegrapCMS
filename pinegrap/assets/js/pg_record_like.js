/**
 * Pinegrap - Enterprise Website Platform
 *
 * A member's like of a record on its record page. The server draws the
 * control in a small form (data-pg-record-like-form) and adds this file only
 * to a page that holds one (pg_record_like_inject()). A press is sent in
 * place to record_like.php; the control, the count
 * (data-pg-record-like-count) and the elements the design shows only while
 * the record has likes, or while the member likes it, follow the answer. A
 * like that is refused or fails is sent the plain way, whose page says why.
 *
 * Such an element stands between the comments <!--pg-like:has:N--> or
 * <!--pg-like:mine:N--> and <!--/pg-like:N-->; while it is not shown it
 * waits there in a <template>.
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var ELEMENT = 1, COMMENT = 8;

    function each(list, fn) {
        for (var i = 0; i < list.length; i++) fn(list[i]);
    }

    // Shows or puts away what stands between the marks under node.
    function show(node, state) {
        var child = node.firstChild;

        while (child) {
            var next = child.nextSibling;
            var mark = (child.nodeType === COMMENT) ? /^pg-like:(has|mine):(\d+)$/.exec(child.nodeValue) : null;

            if (mark) {
                var end = child.nextSibling, held = [];

                while (end && !(end.nodeType === COMMENT && end.nodeValue === '/pg-like:' + mark[2])) {
                    held.push(end);
                    end = end.nextSibling;
                }

                if (end) {
                    var box = (held.length === 1 && held[0].nodeName === 'TEMPLATE') ? held[0] : null;

                    if (state[mark[1]] && box) {
                        node.insertBefore(box.content, box);
                        node.removeChild(box);
                        // What was put back may hold marks of its own.
                        next = child.nextSibling;
                    } else if (!state[mark[1]] && !box) {
                        box = document.createElement('template');
                        each(held, function (part) { box.content.appendChild(part); });
                        node.insertBefore(box, end);
                        next = end.nextSibling;
                    }
                }
            } else if (child.nodeType === ELEMENT) {
                show(child, state);
            }

            child = next;
        }
    }

    // Writes the number where the words are: a bound heading or paragraph
    // may hold them in an element of its own (a <strong>), a button beside
    // an icon, which stays.
    function write(node, words) {
        var only = node.children, own = [], i;

        while (only.length === 1 && only[0].textContent === node.textContent && (node.textContent !== '' || !/^(svg|img|i)$/i.test(only[0].nodeName))) {
            node = only[0];
            only = node.children;
        }

        if (!only.length) {
            node.textContent = words;
            return;
        }

        for (i = 0; i < node.childNodes.length; i++) {
            if (node.childNodes[i].nodeType === 3) own.push(node.childNodes[i]);
        }

        // The words follow the icon, as the server prints them.
        if (!own.length) node.appendChild(own[0] = document.createTextNode(''));
        for (i = 0; i < own.length; i++) own[i].nodeValue = (i === own.length - 1) ? words : ' ';
    }

    function apply(id, data) {
        var liked = (data.liked === true);

        // First what is shown, so a control or a count coming back with it
        // is written too.
        show(document.body, { has: data.count !== '0', mine: liked });

        each(document.querySelectorAll('form[data-pg-record-like-form="' + id + '"]'), function (form) {
            form.elements.action.value = liked ? 'unlike' : 'like';
        });
        each(document.querySelectorAll('[data-pg-record-like="' + id + '"]'), function (control) {
            control.setAttribute('aria-pressed', liked ? 'true' : 'false');
            each(['pg-record-liked', 'active'], function (name) {
                if (liked) control.classList.add(name);
                else control.classList.remove(name);
            });
        });
        each(document.querySelectorAll('[data-pg-record-like-count="' + id + '"]'), function (count) {
            write(count, String(data.shown));
        });
    }

    function plain(form) {
        HTMLFormElement.prototype.submit.call(form);
    }

    // Sends the like in place; false when the browser cannot.
    function send(form) {
        var id = String(parseInt(form.getAttribute('data-pg-record-like-form'), 10) || 0);

        if (id === '0' || !window.fetch || !window.FormData) return false;
        if (form.getAttribute('aria-busy') === 'true') return true;
        form.setAttribute('aria-busy', 'true');

        var answered = false;

        function release() {
            form.removeAttribute('aria-busy');
        }

        function goPlain() {
            release();
            plain(form);
        }

        window.fetch(form.getAttribute('action'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        }).then(function (response) {
            answered = true;
            return response.json().then(function (data) {
                if (!response.ok || !data || data.error) throw new Error('refused');
                return data;
            });
        }).then(function (data) {
            release();
            var focused = document.activeElement;
            apply(id, data);
            // A control the design puts away with the like passes the focus
            // to the one that takes its place.
            if (focused && focused !== document.body && !document.body.contains(focused)) {
                var control = document.querySelector('[data-pg-record-like="' + id + '"]');
                if (control) control.focus();
            }
        })['catch'](function () {
            // Without a connection the browser's own error page would come
            // in place of this one: pg_send_once.js finds that out and says it.
            if (answered || typeof window.CustomEvent !== 'function'
                || window.dispatchEvent(new CustomEvent('pg-send-lost', { cancelable: true, detail: { stay: release, go: goPlain } }))) {
                goPlain();
            }
        });

        return true;
    }

    function formOf(node, test) {
        for (; node && node.nodeType === ELEMENT; node = node.parentNode) {
            if (node.hasAttribute(test)) return node;
        }
        return null;
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (form && form.hasAttribute && form.hasAttribute('data-pg-record-like-form') && send(form)) event.preventDefault();
    });

    // A link sends its form too, and answers the Space key as the button it
    // says it is.
    function press(event) {
        var link = formOf(event.target, 'data-pg-record-like');

        if (!link || link.nodeName !== 'A' || (event.type === 'keydown' && event.key !== ' ')) return;

        var form = formOf(link, 'data-pg-record-like-form');

        if (!form) return;
        event.preventDefault();
        if (!send(form)) plain(form);
    }

    document.addEventListener('click', press);
    document.addEventListener('keydown', press);
})();
