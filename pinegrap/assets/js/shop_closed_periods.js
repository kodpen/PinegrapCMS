/**
 * Pinegrap - Enterprise Website Platform
 *
 * The list of the shop's closed periods in a form
 * (includes/fn/shop_closed_periods.php): adds a row from the <template> and
 * takes one away. Nothing is saved here: the form posts the rows. The focus
 * goes to the new row's first day, or after a removal to the next row's
 * Remove button, else to "Add a period".
 *
 * Loaded with a plain <script src> by the form; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var part = document.querySelector('[data-pg-closed]');

    if (!part) {
        return;
    }

    var list = part.querySelector('[data-pg-closed-list]');
    var next = parseInt(part.getAttribute('data-next'), 10) || 0;

    // An empty list draws no box.
    function show() {
        list.hidden = list.children.length === 0;
    }

    part.addEventListener('click', function (event) {
        var button = event.target.closest('button');

        if (!button) {
            return;
        }

        if (button.hasAttribute('data-pg-closed-add')) {
            var holder = document.createElement('div');
            holder.innerHTML = part.querySelector('[data-pg-closed-template]').innerHTML.replace(/__row__/g, String(next++));
            var row = holder.firstElementChild;
            var first = row.querySelector('input');

            list.appendChild(row);
            show();

            first.focus();

            if (window.pgFields) {
                window.pgFields.init(row);

                // The calendar loads with the first date field of a page: the
                // typed box takes the native input's place only then.
                if (window.pgDateTime && !window.pgDateTime.ready()) {
                    window.pgUI.ready(function () {
                        window.pgDateTime.whenReady(function () { window.pgFields.focus(first); });
                    });
                } else {
                    window.pgFields.focus(first);
                }
            }
        } else if (button.hasAttribute('data-pg-closed-remove')) {
            var gone = button.closest('[data-pg-closed-row]');
            var other = gone.nextElementSibling || gone.previousElementSibling;

            gone.remove();
            show();
            (other ? other.querySelector('[data-pg-closed-remove]') : part.querySelector('[data-pg-closed-add]')).focus();
        }
    });

    show();
})();
