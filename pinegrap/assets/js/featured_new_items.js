/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items (edit_featured_and_new_items.php): the view, the
 * search and the page are drawn on the server, one page of rows at a time.
 * A link or the search that opens another view or page asks first when a box
 * of this page was changed and not saved, as its value would be lost. The
 * Featured view lists the featured items in their places, moved by a grip
 * (pg_order_list.js).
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

    // The Featured view's places: a grip moves an item by dragging or by
    // the arrow keys, and the featured boxes are numbered anew. A row whose
    // box was cleared is being taken off the list and is left out.
    var places = document.querySelector('#pg_fn_rows[data-pg-order]');

    if (places && window.pgOrderList) {
        window.pgOrderList.attach({
            list: places,
            rows: function () {
                return Array.prototype.filter.call(places.querySelectorAll('tr.pg-order-row'), function (row) {
                    var box = row.querySelector('[data-pg-fn-order]');
                    return box && box.value.trim() !== '';
                });
            },
            box: function (row) {
                return row.querySelector('[data-pg-fn-order]');
            },
            words: { position: places.getAttribute('data-pg-order') || '' }
        });
    }

    // A product chosen (or cleared) in the product field opens its own view:
    // the field's value belongs to the GET form pg_fn_product_form, which is
    // sent as a search is, asking first about changed boxes.
    var productForm = document.getElementById('pg_fn_product_form');

    document.addEventListener('change', function (event) {
        var value = event.target;
        if (!productForm || !value.matches || !value.matches('[data-pg-picker-value][form="pg_fn_product_form"]')) {
            return;
        }
        if (typeof productForm.requestSubmit === 'function') {
            productForm.requestSubmit();
        } else {
            productForm.submit();
        }
    });
}());
