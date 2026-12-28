/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace button of a record's own screen (order, product, contact and
 * the rest) and the visual designer's "Workspace tasks", until the drawer is
 * first opened. A click on a [data-ws-record] opens the drawer at once with
 * loading rows, reads the drawer's settings (workspace_record_drawer.php,
 * which asks the reader's rights again), puts them in the page as #ws-config
 * and fetches the Workspace script, file after file in order. That script
 * then opens the record of the last click (window.PGWsPendingRecord) in the
 * same drawer, and answers every later click itself (PGWsRecordReady).
 *
 * A read, a file or a start-up that fails says so in the drawer in one
 * sentence with "Try again", which goes on from where it stopped. A drawer
 * closed while it loads stays closed.
 *
 * Its address and words come from the #ws-record-words block
 * (ws_record_loader(), includes/workspace/screen.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var wordsNode = document.getElementById('ws-record-words');

    if (!wordsNode || window.PGWsRecordWait) {
        return;
    }

    window.PGWsRecordWait = true;

    var words = JSON.parse(wordsNode.textContent || '{}');
    // What is left to put in the page, null until the settings are read.
    var steps = null;
    var working = false;
    // Set while the Workspace script waits for "Try again" (its start-up
    // request failed): goes on with it.
    var goOn = null;

    function el(tag, cls, text) {
        var node = document.createElement(tag);

        if (cls) {
            node.className = cls;
        }

        if (text) {
            node.textContent = text;
        }

        return node;
    }

    // The drawer workspace.js opens a record in (its offcanvas('ws-record')):
    // made here with the same parts, it is found there by its id and filled.
    function drawer() {
        var node = document.getElementById('ws-record');

        if (node) {
            return node;
        }

        node = el('dialog', 'drawer drawer-end ws-record-drawer');
        node.id = 'ws-record';
        node.tabIndex = -1;
        node.style.setProperty('--pg-drawer-width', '34rem');

        var head = el('div', 'drawer-header');
        var close = el('button', 'btn-close');

        head.appendChild(el('h5', 'drawer-title text-break'));
        close.type = 'button';
        close.setAttribute('data-bs-dismiss', 'drawer');
        close.setAttribute('aria-label', words.close);
        head.appendChild(close);
        node.appendChild(head);
        node.appendChild(el('div', 'drawer-body'));
        node.appendChild(el('div', 'drawer-footer d-none d-flex gap-3 justify-content-end'));
        document.body.appendChild(node);

        // The panel's chat bubble steps aside while the drawer is open.
        window.pgUI.drawer.on(node, 'show', function () {
            document.body.classList.add('ws-drawer-open');
        });
        window.pgUI.drawer.on(node, 'hidden', function () {
            document.body.classList.remove('ws-drawer-open');
            node.inert = false;
        });
        // On its way out it takes no more presses. Closed before the
        // Workspace script has started, it is not opened again by it.
        window.pgUI.drawer.on(node, 'hide', function (event) {
            Promise.resolve().then(function () {
                node.inert = !event.defaultPrevented && node.open;

                if (!event.defaultPrevented) {
                    window.PGWsPendingRecord = null;
                }
            });
        });

        return node;
    }

    function fill(content) {
        var body = drawer().querySelector('.drawer-body');

        body.textContent = '';
        body.appendChild(content);
    }

    // The loading rows workspace.js draws in a drawer (skeleton()).
    function wait() {
        var box = el('div', 'ws-skeleton ws-skeleton-sm');

        box.setAttribute('role', 'status');
        box.setAttribute('aria-busy', 'true');
        box.appendChild(el('span', 'visually-hidden', words.loading));

        for (var i = 0; i < 2; i++) {
            var row = el('div', 'ws-skeleton-row');

            row.setAttribute('aria-hidden', 'true');
            row.appendChild(el('span', 'ws-skeleton-dot'));
            row.appendChild(el('span', 'ws-skeleton-bar'));
            box.appendChild(row);
        }

        fill(box);
    }

    function failed(message) {
        var box = el('div', 'd-flex flex-column align-items-start gap-5');
        var line = el('p', 'pg-text-2 mb-0', message || words.failed);
        var again = el('button', 'pg-button pg-button-quiet pg-button-sm', words.again);

        working = false;
        line.setAttribute('role', 'alert');
        again.type = 'button';
        again.addEventListener('click', function () {
            // The button goes: the focus stays in the drawer.
            drawer().focus({ preventScroll: true });
            work();
        });
        box.appendChild(line);
        box.appendChild(again);
        fill(box);
    }

    // Asked by workspace.js when its start-up request fails on a record's
    // screen: resolved when the person presses "Try again".
    window.PGWsRecordFailed = function (message) {
        return new Promise(function (resolve) {
            goOn = resolve;
            failed(message);
        });
    };

    // Loads what is left, from the settings on.
    function work() {
        if (working) {
            return;
        }

        working = true;
        wait();

        if (goOn) {
            var resolve = goOn;

            goOn = null;
            resolve();
            return;
        }

        if (steps) {
            next();
            return;
        }

        var record = String(window.PGWsPendingRecord.getAttribute('data-ws-record')).split(':');

        fetch(words.read + '?type=' + encodeURIComponent(record[0]) + '&id=' + encodeURIComponent(record[1] || ''), {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        }).then(function (response) {
            return response.json();
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || !answer.config) {
                failed((answer && typeof answer.message === 'string') ? answer.message : '');
                return;
            }

            var config = el('script');

            config.type = 'application/json';
            config.id = 'ws-config';
            config.textContent = JSON.stringify(answer.config);
            document.body.appendChild(config);
            steps = tags(answer.tags).concat(window.pgFields ? [] : tags(answer.fields), tags(answer.scripts));
            next();
        }).catch(function () {
            failed('');
        });
    }

    // The tags in a piece of HTML, but for the files the page has.
    function tags(html) {
        var held = el('template');

        held.innerHTML = html || '';

        return Array.prototype.filter.call(held.content.children, function (node) {
            var file = node.getAttribute('src') || node.getAttribute('href');

            return !file || !Array.prototype.some.call(document.querySelectorAll('script[src], link[href]'), function (there) {
                return (there.getAttribute('src') || there.getAttribute('href')) === file;
            });
        });
    }

    // A script put in from a template never runs: each is made again with
    // its attributes, which carry the calendar's settings and labels. One
    // that fails to load is asked for again by "Try again".
    function next() {
        var step = steps[0];

        if (!step) {
            return;
        }

        if (step.tagName !== 'SCRIPT') {
            document.head.appendChild(document.importNode(step, true));
            steps.shift();
            next();
            return;
        }

        var node = el('script');

        Array.prototype.forEach.call(step.attributes, function (attr) {
            node.setAttribute(attr.name, attr.value);
        });
        node.text = step.text;

        if (!step.hasAttribute('src')) {
            document.head.appendChild(node);
            steps.shift();
            next();
            return;
        }

        node.onload = function () {
            steps.shift();
            next();
        };
        node.onerror = function () {
            node.remove();
            failed('');
        };
        document.head.appendChild(node);
    }

    document.addEventListener('click', function (event) {
        var trigger = event.target.closest ? event.target.closest('[data-ws-record]') : null;

        if (!trigger || window.PGWsRecordReady) {
            return;
        }

        event.preventDefault();

        window.pgUI.ready(function () {
            // The Workspace script took over while Bootstrap was on its way.
            if (window.PGWsRecordReady) {
                return;
            }

            var node = drawer();
            var label = trigger.getAttribute('data-ws-label') || '';

            window.PGWsPendingRecord = trigger;
            node.querySelector('.drawer-title').textContent = words.title + (label ? ' · ' + label : '');
            work();
            window.pgUI.drawer.show(node);
        });
    });
})();
