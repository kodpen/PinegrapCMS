/**
 * Pinegrap - Enterprise Website Platform
 *
 * The person's page of a walk-in queue number (queue.php): reads where the
 * number stands every 15 seconds while the page is shown, and stops once
 * the number is over. After two failed reads in a row it says that what it
 * shows may be out of date, until the next good answer. "Leave the queue"
 * asks first; "I'm on my way" goes once the number is no longer waiting.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var leave = document.querySelector('[data-pg-queue-leave]');
    var source = document.querySelector('[data-pg-queue-read]');
    var onWay = document.querySelector('[data-pg-queue-on-way]');
    var stale = document.querySelector('[data-pg-queue-stale]');
    var timer = null;
    // How long a read may take before it counts as failed, in milliseconds;
    // shorter than the 15 seconds between two reads.
    var LIMIT = 10000;
    // The newest read, the one under way (0: none) and how to end it.
    var newest = 0;
    var running = 0;
    var stop = null;
    var failed = 0;

    if (leave) {
        leave.addEventListener('submit', function (event) {
            if (!window.confirm(leave.getAttribute('data-pg-queue-leave'))) {
                event.preventDefault();
            }
        });
    }

    if (!source || !window.fetch) {
        return;
    }

    function show(status) {
        // The number too: "Send to another service" gives it the other
        // service's letter and count.
        ['number', 'headline', 'line', 'note'].forEach(function (name) {
            var field = document.querySelector('[data-pg-queue-field="' + name + '"]');
            var text = status[name] || '';

            if (field && (field.textContent !== text)) {
                field.textContent = text;
            }

            if (field && (name === 'note')) {
                field.hidden = (text === '');
            }
        });

        // Shown again when the number waits again: Not here moved it back,
        // or it was sent to another service.
        if (leave) {
            leave.hidden = (status.state !== 'waiting');
        }

        if (onWay) {
            onWay.hidden = !status.on_way;
        }

        if (status.final) {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', wake);
            window.removeEventListener('online', wake);
        }
    }

    // Ends read `id` with its answer, null when it failed. Only the newest
    // read counts: an older one that answers late may still say "waiting"
    // after the number was called.
    function finish(id, status) {
        if (id !== running) {
            return;
        }

        running = 0;
        stop();

        if (!status || !status.ok) {
            failed += 1;

            // Unhidden once, so a screen reader says it once.
            if (stale && stale.hidden && (failed > 1)) {
                stale.hidden = false;
            }

            return;
        }

        failed = 0;

        if (stale) {
            stale.hidden = true;
        }

        show(status);
    }

    function read() {
        var id = ++newest;
        var abort = window.AbortController ? new window.AbortController() : null;
        var options = {credentials: 'same-origin', cache: 'no-store'};
        var limit = window.setTimeout(function () {
            finish(id, null);
        }, LIMIT);

        if (abort) {
            options.signal = abort.signal;
        }

        if (running) {
            stop();
        }

        running = id;
        stop = function () {
            window.clearTimeout(limit);

            if (abort) {
                abort.abort();
            }
        };

        window.fetch(source.getAttribute('data-pg-queue-read'), options)
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (status) {
                finish(id, status);
            }, function () {
                finish(id, null);
            });
    }

    function tick() {
        if (!document.hidden && !running) {
            read();
        }
    }

    // Back in front, or the connection is back: read now, in place of a
    // read that may still hang on the lost connection.
    function wake() {
        if (!document.hidden) {
            read();
        }
    }

    timer = window.setInterval(tick, 15000);
    document.addEventListener('visibilitychange', wake);
    window.addEventListener('online', wake);
})();
