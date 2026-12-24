/**
 * Pinegrap - Enterprise Website Platform
 *
 * Value Options of a form field (Create Field, Edit Field): which line of the
 * box was which line when the screen opened. The box is plain text, so
 * nothing in it says that "İstanbul" is the option that was "Istanbul". A
 * line stays itself while only its text changes; one that is taken out and
 * one that is typed anew are two options. The hidden box `options_were`
 * holds, for every line, the line it was, or null for a new one
 * (pg_field_form_option_lines()).
 *
 * tests/form_option_names_test.php runs window.PGOptionLines.follow() in Node.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

window.PGOptionLines = (function () {
    'use strict';

    function split(text) {
        return String(text).replace(/\r\n?/g, '\n').split('\n');
    }

    // What each line of `now` was, from what the lines of `before` were.
    // Lines moved within the change are known by their text, and a single
    // line in place of a single line is that line under a new text.
    function follow(before, were, now) {
        var a = 0, b = 0;
        while (a < before.length && a < now.length && before[a] === now[a]) a++;
        while (b < before.length - a && b < now.length - a && before[before.length - 1 - b] === now[now.length - 1 - b]) b++;
        var gone = before.slice(a, before.length - b), old = were.slice(a, before.length - b);
        var came = now.slice(a, now.length - b);
        var middle = came.map(function (line) {
            if (gone.length === 1 && came.length === 1) return old[0];
            var at = line === '' ? -1 : gone.indexOf(line);
            if (at === -1) return null;
            gone[at] = null;
            return old[at];
        });
        return were.slice(0, a).concat(middle, were.slice(before.length - b));
    }

    function start(box, held) {
        var lines = split(box.defaultValue), were = lines.slice();
        // Sent back by a refused save: the lines were followed before it.
        try {
            var kept = JSON.parse(held.value);
            if (Array.isArray(kept) && kept.length === lines.length) were = kept;
        } catch (e) {}
        var read = function () {
            var now = split(box.value);
            were = follow(lines, were, now);
            lines = now;
            held.value = JSON.stringify(were);
        };
        box.addEventListener('input', read);
        read();
    }

    if (typeof document !== 'undefined') {
        var box = document.getElementById('options'), held = document.getElementById('options_were');
        if (box && held) start(box, held);
    }

    return { follow: follow };
})();
