/**
 * Pinegrap - Enterprise Website Platform
 *
 * Create Product's "Shown in" (includes/fn/product_shown_in.php): a box in
 * the first section that holds the same choice as a field of "Parent Product
 * Groups", which is the one posted. Loaded with defer: the choices are copied
 * once the whole page is read and before the panel draws its comboboxes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    function same(one, other) {
        return JSON.stringify(window.pgCombobox.get(one)) === JSON.stringify(window.pgCombobox.get(other));
    }

    // set() sends a change of its own, which finds the two alike and stops.
    function follow(from, to) {
        window.pgFields.onChange(from, function () {
            if (!same(from, to)) {
                window.pgCombobox.set(to, window.pgCombobox.get(from));
            }
        });
    }

    Array.prototype.forEach.call(document.querySelectorAll('select[data-pg-shown-in]'), function (box) {
        var field = document.getElementById(box.getAttribute('data-pg-shown-in'));

        if (!field || !window.pgCombobox || !window.pgFields) {
            return;
        }

        Array.prototype.forEach.call(field.options, function (option) {
            var copy = option.cloneNode(true);
            box.appendChild(copy);
            copy.selected = option.selected;
        });

        follow(field, box);
        follow(box, field);

        // The browser gives the posted field its value back without an event.
        window.addEventListener('pageshow', function () {
            if (!same(field, box)) {
                window.pgCombobox.set(box, window.pgCombobox.get(field));
            }
        });
    });
}());
