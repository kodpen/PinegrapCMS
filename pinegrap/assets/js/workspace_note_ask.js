/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - which line of a note asks an assistant: one with a picked
 * tag, or with a name typed by hand (@ai, /ai, @claude, /claude, the @handle
 * of a model assistant). assets/js/workspace.js asks when Enter ends a line
 * (startNotes(), askClaude()) and sends that line alone, so a name typed
 * long ago is not asked because the note is written on.
 *
 * asks() reads a line as the server does (ws_note_asking_text() with
 * ws_ai_asked() and ws_claude_asked(), includes/workspace/): a line it
 * passes is never refused there for naming nobody, and one it leaves out
 * asks nobody. Both are held to one table of lines by
 * tests/workspace_note_ask_test.php.
 *
 * Served minified inside assets/js/workspace.min.js (pg_js_bundles(),
 * includes/fn/output.php); after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The server reads this much of a line (ws_note_claude_ask()).
    var LINE_MAX = 2000;

    // A code span, a link's address and a web address: no name is read there.
    var KEPT = /`[^`]*`|\]\([^)\s]*\)|(?:https?:\/\/|www\.)\S+/gu;

    // The sign a line opens a block of code with, '' for none.
    function fence(line) {
        var match = /^\s*(`{3,}|~{3,})[ \t]*([^\r\n]*?)\s*$/.exec(line);

        return (match && !(match[1].charAt(0) === '`' && match[2].indexOf('`') !== -1)) ? match[1] : '';
    }

    // Whether the line stands in the note only inside blocks of code.
    function inCode(line, body) {
        var open = '';
        var found = false;

        return !String(body || '').split('\n').some(function (written) {
            var code = open !== '';

            if (code) {
                var close = /^\s*(`{3,}|~{3,})\s*$/.exec(written);

                open = (close && close[1].charAt(0) === open.charAt(0) && close[1].length >= open.length) ? '' : open;
            } else {
                open = fence(written);
                code = open !== '';
            }

            if (written.trim() !== line.trim()) {
                return false;
            }

            found = true;

            return !code;
        }) && found;
    }

    // Whether a line asks an assistant by a name typed in it. names: ai,
    // claude (whether the site knows them), handles (the model assistants'
    // "@handle"), fold (a word as a handle is compared).
    function typed(line, body, names) {
        var text = String(line || '').slice(0, LINE_MAX);

        if (/^[ \t]*>(?:[ \t]|$)/.test(text) || fence(text) || inCode(text, body)) {
            return false;
        }

        // Nothing left out leaves a space: what follows it starts no word.
        text = text.replace(KEPT, '`');

        var called = ['ai', 'claude'].some(function (name) {
            return names[name] && (new RegExp('(^|[\\s(])@' + name + '(?![\\p{L}\\p{N}_])', 'iu').test(text) || new RegExp('^\\s*/' + name + '(\\s|$)', 'iu').test(text));
        });

        if (called) {
            return true;
        }

        var handles = (names.handles || []).map(function (handle) { return names.fold(String(handle).replace(/^@+/, '')); });
        var word = /(^|[^\p{L}\p{N}_@.<-])@([\p{L}\p{N}_][\p{L}\p{N}_.-]*)/gu;
        var match;

        while ((match = word.exec(text))) {
            // A dot or a hyphen after the name is the sentence's, unless the
            // handle holds it.
            if ([match[2], match[2].replace(/[.-]+$/, '')].some(function (name) { return handles.indexOf(names.fold(name)) !== -1; })) {
                return true;
            }
        }

        return false;
    }

    // Whether a line asks an assistant: a picked tag (tokens) wherever it
    // stands, or a typed name.
    function asks(line, body, tokens, names) {
        return tokens.some(function (token) { return String(line || '').indexOf(token) !== -1; }) || typed(line, body, names);
    }

    // The lines to send when Enter has ended one. before: the text up to
    // where Enter was pressed, body: the note after it. The ended line alone
    // when it asks; otherwise the lines with a picked tag, so that one left
    // without Enter is still asked. A line asked before is known to the
    // server.
    function ended(before, body, tokens, names) {
        var line = String(before || '').split('\n').pop().trim();
        var lines = String(body || '').split('\n');

        if (line && lines.some(function (written) { return written.trim() === line; }) && asks(line, body, tokens, names)) {
            return [line];
        }

        return lines.filter(function (written) {
            return tokens.some(function (token) { return written.indexOf(token) !== -1; });
        });
    }

    window.PGWsNoteAsk = { asks: asks, ended: ended };
})();
