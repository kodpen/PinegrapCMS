/**
 * Pinegrap - Enterprise Website Platform
 *
 * Paper is light: a dark panel is printed in the light scheme and goes back
 * to its own when the print window closes. Only the attribute changes; the
 * person's choice in the account menu stays as it is. A rich text field
 * (CKEditor's frame scrolls its text) is as tall as its text meanwhile.
 * Part of backend.min.js (includes/asset_lists/js/backend.txt).
 */
(function () {
    var root = document.documentElement;
    var kept = null;
    var fields = [];

    window.addEventListener('beforeprint', function () {
        var theme = root.getAttribute('data-bs-theme');

        if (kept === null && theme && theme !== 'light') {
            kept = theme;
            root.setAttribute('data-bs-theme', 'light');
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

        fields.splice(0).forEach(function (field) {
            field[0].style.height = field[1];
        });
    });
})();
