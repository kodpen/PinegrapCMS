/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Publish check's queue: every page's check is a render on the server,
 * so only a few run at once and the others wait their turn. No DOM and no
 * request of its own; loaded with the designer's `publishcheck` part.
 *
 * PgPublishQueue.make(limit) gives { add(work, wanted, dropped) }:
 * - `work()` begins the job and answers a promise. The place is given back
 *   when it ends, also when it failed or threw. One that ends with
 *   PgPublishQueue.AGAIN runs once more, after the jobs already waiting.
 * - `wanted()`, asked at the job's turn: false (or a throw) and the job
 *   never begins, `dropped()` is told instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
var PgPublishQueue = (function () {
    'use strict';

    var AGAIN = {};

    function make(limit) {
        var waiting = [];
        var running = 0;

        function isWanted(job) {
            if (!job.wanted) return true;
            try { return !!job.wanted(); } catch (e) { return false; }
        }

        function begin(job) {
            var end = function (got) {
                running--;
                if (got === AGAIN) waiting.push(job);
                next();
            };
            var got;
            running++;
            try { got = Promise.resolve(job.work()); } catch (e) { got = Promise.reject(e); }
            got.then(end, function () { end(); });
        }

        function next() {
            while (running < limit && waiting.length) {
                var job = waiting.shift();
                if (isWanted(job)) begin(job);
                else if (job.dropped) job.dropped();
            }
        }

        return {
            add: function (work, wanted, dropped) {
                waiting.push({ work: work, wanted: wanted, dropped: dropped });
                next();
            }
        };
    }

    return { make: make, AGAIN: AGAIN };
}());
