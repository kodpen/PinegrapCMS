/**
 * Pinegrap - Enterprise Website Platform
 *
 * The walk-in queue desk (queue_desk.php): reads the live part (the
 * now-serving block and the waiting rows) again every 15 seconds while the
 * tab is shown, so numbers taken meanwhile appear without a reload; the
 * reading and the line about a lost connection are queue_reads.js. A board
 * is not drawn over an open drawer or menu, or a button in focus. The
 * reading ends when the server says that this person is signed out or may
 * not open the desk any more.
 *
 * The buttons send the page's form here instead of leaving the page: when
 * no answer comes, the board stays and a line says that the press may not
 * have been done. Not here asks first.
 *
 * Loaded with a plain <script src> by the screen; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var live = document.querySelector('[data-pg-desk-live]');
    if (!live || !window.fetch) {
        return;
    }

    // How long a press may take before it counts as unanswered, in
    // milliseconds: a call also sends the person's notice.
    var LIMIT = 30000;
    var ended = document.querySelector('[data-pg-desk-ended]');
    var unsent = document.querySelector('[data-pg-desk-unsent]');
    var sending = false;

    function busy() {
        return sending
            || document.querySelector('dialog[open]')
            || document.querySelector('.menu.show')
            || live.contains(document.activeElement) && document.activeElement !== live;
    }

    var reads = window.PGQueueReads.start({
        url: live.getAttribute('data-pg-desk-live'),
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        seconds: 15,
        // The live part always starts with its cards; anything else (a
        // venue network's own sign-in page) is a failed read.
        answer: function (response) {
            return response.text().then(function (html) {
                return (html.indexOf('<section class="pg-card') === 0) ? html : null;
            });
        },
        draw: function (html) {
            if (busy()) {
                return false;
            }

            live.innerHTML = html;
        },
        // Named by a header: the firewall answers 403 too.
        over: function (response) {
            return response.headers.get('X-Queue-Desk') === 'ended';
        },
        ended: function () {
            if (ended) {
                ended.hidden = false;
            }
        }
    });

    // The press got no answer that says it was done. It may have been: the
    // answer can be lost after the work, so the line asks for a look at
    // the board and nothing is sent again by itself.
    function unanswered(button) {
        var drawer = document.querySelector('dialog[open]');

        sending = false;

        if (button) {
            button.disabled = false;
        }

        // Closed at once: the line stands behind an open drawer.
        if (drawer) {
            window.pgUI.drawer.hide(drawer);
        }

        if (unsent) {
            unsent.querySelector('[data-pg-desk-unsent-text]').textContent = unsent.getAttribute('data-pg-desk-unsent')
                .replace('{button}', button ? button.textContent.trim() : '');
            unsent.hidden = false;
            unsent.focus();
        }

        reads.read();
    }

    document.addEventListener('submit', function (event) {
        var form = event.target;
        var button = event.submitter || null;

        if (event.defaultPrevented || form.getAttribute('action') !== 'queue_desk.php') {
            return;
        }

        event.preventDefault();

        if (sending) {
            return;
        }

        var abort = window.AbortController ? new window.AbortController() : null;
        var body = new URLSearchParams(new FormData(form));
        var request = {method: 'POST', credentials: 'same-origin', redirect: 'manual', body: body};
        var limit = window.setTimeout(function () {
            if (abort) {
                abort.abort();
            }
        }, LIMIT);

        if (button && button.name) {
            body.append(button.name, button.value);
        }

        if (abort) {
            request.signal = abort.signal;
        }

        sending = true;

        if (unsent) {
            unsent.hidden = true;
        }

        if (button) {
            button.disabled = true;
        }

        // Every press the server took ends in a redirect to the desk, which
        // shows what was done; a signed-out one in the redirect to sign in.
        window.fetch('queue_desk.php', request).then(function (response) {
            return response.type === 'opaqueredirect';
        }, function () {
            return false;
        }).then(function (done) {
            window.clearTimeout(limit);

            if (done) {
                window.location.reload();
            } else {
                unanswered(button);
            }
        });
    });

    // The panel's confirm handler binds to the buttons there at load, before
    // a read replaces them: Not here (marked no-submit) asks here.
    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-pg-desk-live] button.no-submit[data-confirm-content]');
        if (button && !window.confirm(button.getAttribute('data-confirm-content'))) {
            event.preventDefault();
        }
    });
})();
