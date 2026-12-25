/**
 * Pinegrap - Enterprise Website Platform
 *
 * Typing in a script written with an input method (Japanese, Chinese,
 * Korean), for every screen of the panel; loaded before the other scripts.
 *
 *   window.pgTyping.length(text)   letters typed, as a search box counts them
 *
 * A key that belongs to a word still being written reaches no screen's own
 * key handler (composingKey()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (window) {
    'use strict';

    // Enter takes the word, Escape drops it, the arrows and Tab walk its
    // suggestions. A box that saves, sends or picks on Enter read the first of
    // them as its own: the half-written name was saved. So these keys end
    // here, before any listener of the page; the browser and the input method
    // still get them. Safari reports the Enter that ends the word after the
    // composition has ended, known only by its keyCode 229. The code editors
    // and the rich text editor follow the composition themselves.
    var KEYS = { Enter: 1, Escape: 1, Tab: 1, ArrowUp: 1, ArrowDown: 1, ArrowLeft: 1, ArrowRight: 1 };

    function composingKey(event) {
        var el = event.target;

        if ((!event.isComposing && event.keyCode !== 229) || !KEYS[event.key]) {
            return;
        }

        if (el && el.closest && el.closest('.cm-editor, .cke_editable')) {
            return;
        }

        event.stopImmediatePropagation();
    }

    window.addEventListener('keydown', composingKey, true);

    // A letter of a script without blanks between words and a Korean syllable
    // say as much as two Latin letters. Twin of pg_search_text_length().
    var UNSPACED = /[\u0E00-\u0EFF\u1000-\u109F\u1100-\u11FF\u1780-\u17FF\u3005-\u3007\u3041-\u3096\u30A1-\u30FA\u3131-\u318E\u3400-\u4DBF\u4E00-\u9FFF\uAC00-\uD7A3\uF900-\uFAFF\uFF66-\uFF9D]/g;

    function length(text) {
        text = String(text === null || text === undefined ? '' : text);

        return text.length + (text.match(UNSPACED) || []).length;
    }

    window.pgTyping = { length: length };
})(window);
