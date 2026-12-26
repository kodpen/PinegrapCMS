/**
 * Pinegrap - Enterprise Website Platform
 *
 * The slider of a number filter on a designed Catalog List
 * (includes/fn/catalog_list_range.php): two range inputs over the form's two
 * boxes. The boxes are what the form sends, so everything works without this
 * file. A thumb writes its amount into its box with the page's decimal mark,
 * and empties it at the end of the line, where it holds nothing back; an
 * amount typed into a box moves its thumb. Apply sends the form.
 *
 * Plain ES5 and no jQuery: it has to work whatever the design loads. Under
 * Node (tests/catalog_list_range_test.php) it exports its functions and
 * starts nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // The number typed into a box, NaN for none. The server reads the box
    // again; this one only places the thumb.
    function typed(text, mark) {
        var clean = String(text).replace(/[\s\u00a0]/g, '');
        var other = (mark === ',') ? '.' : ',';

        if (clean.indexOf(mark) !== -1) clean = clean.split(other).join('');
        else if (/^-?[1-9]\d{0,2}[.,]\d{3}$/.test(clean)) clean = clean.replace(other, '');
        return /^-?\d*[.,]?\d+$/.test(clean) ? parseFloat(clean.replace(',', '.')) : NaN;
    }

    // What a box says for a thumb: '' at the end where it holds nothing back.
    function shown(value, end, mark) {
        return (parseFloat(value) === parseFloat(end)) ? '' : String(value).replace('.', mark);
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { typed: typed, shown: shown };
        return;
    }

    var doc = root.document;

    function start(form) {
        var line = form.querySelector('.pg-range-slider');
        var thumbs = line ? line.querySelectorAll('input[type="range"]') : [];
        var boxes = form.querySelectorAll('input[type="text"]');
        var mark = form.getAttribute('data-pg-range') || '.';
        var unit = form.querySelector('[data-pg-unit]');

        if (thumbs.length !== 2 || boxes.length !== 2) return;

        var low = parseFloat(thumbs[0].min), high = parseFloat(thumbs[0].max);

        function draw() {
            var from = parseFloat(thumbs[0].value), to = parseFloat(thumbs[1].value);

            line.style.setProperty('--pg-from', (from - low) / (high - low) * 100 + '%');
            line.style.setProperty('--pg-to', (to - low) / (high - low) * 100 + '%');
            // Where both stand at the far end only the first can move away.
            thumbs[0].classList.toggle('pg-range-over', from - low > (high - low) / 2);
            [0, 1].forEach(function (at) {
                thumbs[at].setAttribute('aria-valuetext', thumbs[at].value.replace('.', mark) + (unit ? ' ' + unit.textContent : ''));
            });
        }

        [0, 1].forEach(function (at) {
            thumbs[at].addEventListener('input', function () {
                var other = thumbs[1 - at];

                // A thumb stops at the other one.
                if (at ? parseFloat(thumbs[1].value) < parseFloat(other.value) : parseFloat(thumbs[0].value) > parseFloat(other.value)) thumbs[at].value = other.value;
                boxes[at].value = shown(thumbs[at].value, at ? high : low, mark);
                draw();
            });
            boxes[at].addEventListener('input', function () {
                var value = typed(boxes[at].value, mark);

                thumbs[at].value = isNaN(value) ? (at ? high : low) : value;
                draw();
            });
        });

        draw();
    }

    function startAll() {
        Array.prototype.forEach.call(doc.querySelectorAll('form[data-pg-range]'), start);
    }

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', startAll);
    else startAll();
})(typeof window !== 'undefined' ? window : this);
