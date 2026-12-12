/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items (edit_featured_and_new_items.php): the view, the
 * search and the page are drawn on the server, one page of rows at a time.
 * A link or the search that opens another view or page asks first when a box
 * of this page was changed and not saved, as its value would be lost.
 *
 * Loaded with a plain <script src> by the screen; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var form = document.getElementById('pg_fn_form');

    if (!form) {
        return;
    }

    // A box differs from what the page was drawn with (the date picker
    // writes its value without an input event, so it is read at the click).
    function changed() {
        return Array.prototype.some.call(form.querySelectorAll('[data-pg-fn-order], [data-pg-fn-new]'), function (box) {
            return box.value !== box.defaultValue;
        });
    }

    function stay(event) {
        if (changed() && !window.confirm(form.getAttribute('data-pg-fn-confirm') || '')) {
            event.preventDefault();
        }
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[data-pg-fn-leave]') : null;
        if (link) {
            stay(event);
        }
    });

    document.addEventListener('submit', function (event) {
        if (event.target.hasAttribute && event.target.hasAttribute('data-pg-fn-leave')) {
            stay(event);
        }
    });
}());
