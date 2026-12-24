/**
 * Pinegrap - Enterprise Website Platform
 *
 * The repeated read of a walk-in queue screen that staff or the waiting
 * room looks at: the lobby screen (queue_lobby.js) and the desk
 * (queue_desk.js). PGQueueReads.start() reads on a beat while the page is
 * shown. After two failed reads in a row it shows the line printed by
 * pg_waiting_stale_line(), with the time of the board on the screen, until
 * the next good read; it goes on trying, slower after a few failures. Only
 * the newest read's answer counts.
 *
 * Loaded with a plain <script src> before the screen's own script; no .min
 * twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // How long a read may take before it counts as failed, in milliseconds.
    var LIMIT = 10000;
    // Failed reads in a row before the beat slows, and the longest wait
    // between two reads, in seconds.
    var PATIENT = 3;
    var LONGEST = 60;

    // Beats to leave out after so many failed reads in a row: none at
    // first, then the wait doubles up to LONGEST. Pure.
    function skipped(failed, seconds) {
        if (failed <= PATIENT) {
            return 0;
        }

        return Math.max(0, Math.min(Math.pow(2, Math.min(failed - PATIENT, 10)), Math.floor(LONGEST / seconds)) - 1);
    }

    // A time as the page's language writes it, with the day when it was not
    // today: a screen may have been cut off overnight. Pure.
    function moment(time, now, language) {
        var parts = {hour: 'numeric', minute: '2-digit'};

        if (time.toDateString() !== now.toDateString()) {
            parts.day = 'numeric';
            parts.month = 'long';
        }

        try {
            return new Intl.DateTimeFormat(language || undefined, parts).format(time);
        } catch (error) {
            return time.toLocaleString();
        }
    }

    /**
     * options: url; headers (optional); seconds between two reads;
     * answer(response), a promise of what was read, or null when the answer
     * is not the board; draw(read), false when the board could not be drawn
     * now; over(response) (optional), true when no later read can succeed;
     * ended() (optional), called then. Gives back read(), a read at once.
     */
    function start(options) {
        var stale = document.querySelector('[data-pg-queue-stale]');
        var since = document.querySelector('[data-pg-queue-since]');
        var drawn = new Date();
        var timer = null;
        var over = false;
        var failed = 0;
        var skip = 0;
        // The newest read, the one under way (0: none) and how to end it.
        var newest = 0;
        var running = 0;
        var stop = null;

        function good(read) {
            failed = 0;
            skip = 0;

            // A board that could not be drawn leaves the old one on the
            // screen, and the line with it.
            if (options.draw(read) === false) {
                return;
            }

            drawn = new Date();

            if (stale) {
                stale.hidden = true;
            }
        }

        function bad() {
            failed += 1;
            skip = skipped(failed, options.seconds);

            // Unhidden once, so a screen reader says it once.
            if (stale && stale.hidden && (failed > 1)) {
                if (since) {
                    since.textContent = since.getAttribute('data-pg-queue-since')
                        .replace('{time}', moment(drawn, new Date(), document.documentElement.lang));
                }

                stale.hidden = false;
            }
        }

        function end() {
            over = true;
            window.clearInterval(timer);

            if (stale) {
                stale.hidden = true;
            }

            options.ended();
        }

        // Ends read `id`. An older read that answers late may still hold
        // the board from before a call, so it is not looked at.
        function finish(id, how, read) {
            if (id !== running) {
                return;
            }

            running = 0;
            stop();
            how(read);
        }

        function read() {
            if (over) {
                return;
            }

            var id = ++newest;
            var abort = window.AbortController ? new window.AbortController() : null;
            var request = {credentials: 'same-origin', cache: 'no-store', headers: options.headers || {}};
            var limit = window.setTimeout(function () {
                finish(id, bad);
            }, LIMIT);

            if (abort) {
                request.signal = abort.signal;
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

            window.fetch(options.url, request).then(function (response) {
                if (options.over && options.over(response)) {
                    finish(id, end);
                    return null;
                }

                return response.ok ? options.answer(response) : null;
            }).then(function (read) {
                finish(id, (read === null) ? bad : good, read);
            }, function () {
                finish(id, bad);
            });
        }

        function tick() {
            if (document.hidden || running) {
                return;
            }

            if (skip > 0) {
                skip -= 1;
                return;
            }

            read();
        }

        // Back in front, or the connection is back: read now, in place of a
        // read that may still hang on the lost connection.
        function wake() {
            if (!document.hidden) {
                read();
            }
        }

        timer = window.setInterval(tick, options.seconds * 1000);
        document.addEventListener('visibilitychange', wake);
        window.addEventListener('online', wake);

        return {read: read};
    }

    window.PGQueueReads = {start: start, skipped: skipped, moment: moment};
})();
