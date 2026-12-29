<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The work of a script under Node, counted instead of timed: how often each
 * block of the script ran and how many typed array elements it made. The
 * same code gives the same figures on every machine, however busy.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// JavaScript for the top of a Node script, before the code it weighs: the
// blocks of code compiled earlier are counted in part only. It gives
// pgWork(fn) -> { blocks, elements }: how often V8 ran each block of this
// script file while fn() ran, added up, and the length of the typed arrays
// made meanwhile. Work inside the engine (sort(), slice(), JSON, a regular
// expression) is not in it.
function pg_test_work_js()
{
	return <<<'JS'
var pgWork = (function () {
    var inspector = require('inspector');
    var session = new inspector.Session();
    var elements = 0;

    // The answer of a post() is there when it returns.
    function ask(method, params) {
        var answer = null;

        session.post(method, params, function (error, result) {
            if (error) { throw new Error(method + ': ' + error.message); }
            answer = result;
        });

        return answer;
    }

    session.connect();
    ask('Profiler.enable');
    ask('Profiler.startPreciseCoverage', { callCount: true, detailed: true });

    ['Int8Array', 'Uint8Array', 'Int32Array', 'Uint32Array', 'Float64Array'].forEach(function (name) {
        global[name] = new Proxy(global[name], {
            construct: function (type, args) {
                var made = Reflect.construct(type, args);

                elements += made.length;

                return made;
            }
        });
    });

    return function (fn) {
        var blocks = 0;

        // Reading the counts sets them back to nothing.
        ask('Profiler.takePreciseCoverage');
        elements = 0;
        fn();

        var made = elements;

        ask('Profiler.takePreciseCoverage').result.forEach(function (script) {
            if (script.url.indexOf(__filename) < 0) { return; }

            script.functions.forEach(function (one) {
                one.ranges.forEach(function (range) { blocks += range.count; });
            });
        });

        return { blocks: blocks, elements: made };
    };
})();

JS;
}
