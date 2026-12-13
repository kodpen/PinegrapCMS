/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact groups card on Add Contact and Edit Contact
 * (pg_contact_form_groups_card(), includes/forms/contact_form.php): the
 * search box hides the groups whose name does not hold what was typed, and
 * the line in the card's head counts the chosen groups. Hidden groups keep
 * their switches, so a search never changes what is saved. A subscription
 * group's opt-in row shows while its group is on; hidden, its switch is
 * still posted.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The cell carries the name lower-cased by PHP (mb_strtolower turns İ
    // into i + U+0307, I into i); the panel's Turkish fold on both sides
    // lets "ist" find "İstanbul" and "ışık" find "Işıklar".
    function fold(text) {
        return (typeof window.pgFoldTR === 'function') ? window.pgFoldTR(text) : String(text).toLowerCase();
    }

    // Whether a group's name holds the typed words; blank words match all.
    window.pgContactGroupMatches = function (name, typed) {
        var words = fold(typed).trim();

        return (words === '') || (fold(name).indexOf(words) !== -1);
    };

    function setUp(card) {
        var search = card.querySelector('#contact_groups_search');
        var count = card.querySelector('[data-pg-contact-groups-count]');
        var none = card.querySelector('[data-pg-contact-groups-none]');
        var cells = card.querySelectorAll('[data-pg-contact-group]');
        var text = card.getAttribute('data-pg-count-text') || '{var:1} / {var:2}';

        function switchOf(cell) {
            return cell.querySelector('input[type="checkbox"][name^="contact_group_"]:not([name^="contact_group_opt_in_"])');
        }

        function recount() {
            var chosen = 0;

            Array.prototype.forEach.call(cells, function (cell) {
                var box = switchOf(cell);

                if (box && box.checked) {
                    chosen++;
                }
            });

            if (count) {
                count.textContent = cells.length ? text.replace('{var:1}', String(chosen)).replace('{var:2}', String(cells.length)) : '';
            }
        }

        function filter() {
            var typed = search ? search.value : '';
            var shown = 0;

            Array.prototype.forEach.call(cells, function (cell) {
                var match = window.pgContactGroupMatches(cell.getAttribute('data-pg-contact-group'), typed);

                cell.hidden = !match;

                if (match) {
                    shown++;
                }
            });

            if (none) {
                none.hidden = (shown > 0) || (cells.length === 0);
            }
        }

        if (search) {
            search.addEventListener('input', filter);

            // Enter in the search box would send the form.
            search.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                }
            });
        }

        if (!cells.length && search) {
            search.closest('label').hidden = true;
        }

        // The opt-in row under a group's switch follows the switch.
        function showOptIn(cell) {
            var row = cell.querySelector('[data-pg-contact-group-opt-in]');
            var box = switchOf(cell);

            if (row && box) {
                row.hidden = !box.checked;
            }
        }

        card.addEventListener('change', function (event) {
            var cell = event.target.closest ? event.target.closest('[data-pg-contact-group]') : null;

            if (cell) {
                showOptIn(cell);
            }

            recount();
        });

        Array.prototype.forEach.call(cells, showOptIn);
        recount();
    }

    function start() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-pg-contact-groups]'), setUp);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
