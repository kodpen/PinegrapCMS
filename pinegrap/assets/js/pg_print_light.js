/**
 * Pinegrap - Enterprise Website Platform
 *
 * Paper is light: a dark panel is printed in the light scheme and goes back
 * to its own when the print window closes. Only the attribute changes; the
 * person's choice in the account menu stays as it is. A rich text field
 * (CKEditor's frame scrolls its text) is as tall as its text meanwhile.
 * Boxes that scroll and cards taller than a sheet are marked for the print
 * block of backend.src.css, which opens the first and lets the second break.
 * Part of backend.min.js (includes/asset_lists/js/backend.txt).
 */
(function () {
    var root = document.documentElement;
    var kept = null;
    var fields = [];
    var marked = [];

    // An A4 sheet across is about 1045 px wide and 718 px high, one upright
    // 718 px wide: a card higher than this may not fit on a sheet.
    var PAPER_WIDTH = 718;
    var PAPER_TALL = 640;

    function mark(box, name) {
        box.setAttribute(name, '');
        marked.push([box, name]);
    }

    // A box that scrolls prints only the part in view, without a word.
    function markScrollBoxes() {
        document.querySelectorAll('#content *').forEach(function (box) {
            if (/^(TEXTAREA|SELECT|INPUT|IFRAME)$/i.test(box.tagName) || !box.getClientRects().length) {
                return;
            }

            var style = window.getComputedStyle(box);

            if (!/auto|scroll/.test(style.overflowX + style.overflowY)) {
                return;
            }

            mark(box, 'data-pg-paper-open');

            if (box.scrollHeight > box.clientHeight + 1) {
                mark(box, 'data-pg-paper-whole');
            }
        });
    }

    // What the print block keeps in one piece, when it is taller than a
    // sheet, goes whole to the next one and leaves the first empty. Its
    // words take more lines on the narrower paper.
    function markTallBoxes() {
        document.querySelectorAll('#content :is(.card, .pg-card, .pg-kpi, .list-group-item, .form-field, tr)').forEach(function (box) {
            var place = box.getClientRects()[0];

            if (!place) {
                return;
            }

            if (box.scrollHeight * Math.max(1, place.width / PAPER_WIDTH) > PAPER_TALL || box.querySelector('[data-pg-paper-whole]')) {
                mark(box, 'data-pg-paper-tall');
            }
        });
    }

    window.addEventListener('beforeprint', function () {
        var theme = root.getAttribute('data-bs-theme');

        if (kept === null && theme && theme !== 'light') {
            kept = theme;
            root.setAttribute('data-bs-theme', 'light');
        }

        if (!marked.length) {
            markScrollBoxes();
            markTallBoxes();
        }

        if (fields.length) {
            return;
        }

        document.querySelectorAll('iframe.cke_wysiwyg_frame').forEach(function (frame) {
            var box = frame.parentElement;
            var words = frame.contentDocument && frame.contentDocument.body;

            if (words && box && words.scrollHeight > box.clientHeight) {
                fields.push([box, box.style.height]);
                box.style.height = (words.scrollHeight + 40) + 'px';
            }
        });
    });

    window.addEventListener('afterprint', function () {
        if (kept !== null) {
            root.setAttribute('data-bs-theme', kept);
            kept = null;
        }

        marked.splice(0).forEach(function (one) {
            one[0].removeAttribute(one[1]);
        });

        fields.splice(0).forEach(function (field) {
            field[0].style.height = field[1];
        });
    });
})();
