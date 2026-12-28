/**
 * Pinegrap - Enterprise Website Platform
 *
 * A chosen list put in order by dragging, with the keyboard's way beside it:
 * each row carries a grip button (.pg-order-move); a drag (SortableJS) or the
 * arrow keys on the grip move the row, and the rows' order boxes are numbered
 * anew from the numbers they already hold (pgOrderList.places()), so the
 * posted names and the kind of value stay what the save reads. Used by
 * Create and Edit Product Group (Sorting) and Edit Featured & New Items
 * (Featured Order).
 *
 * Loaded with a plain <script src> after assets/lib/sortablejs/Sortable.min.js;
 * no .min twin. Without SortableJS the keyboard way still works.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The largest order the columns hold (smallint unsigned).
    var MAX = 65535;

    // The new order values for rows now in this order, from the values they
    // held ('' or anything not a whole number reads as 0): the same numbers
    // in rising order, each at least one above the one before, so a list
    // numbered 1, 2, 3 stays 1, 2, 3 and ties are broken. Past the column's
    // maximum the rows are numbered 1, 2, 3 instead.
    function places(values) {
        var numbers = [];
        var out = [];
        var i;

        for (i = 0; i < values.length; i++) {
            var text = String(values[i] == null ? '' : values[i]).trim();
            numbers.push(/^[0-9]{1,5}$/.test(text) ? parseInt(text, 10) : 0);
        }
        numbers.sort(function (a, b) { return a - b; });

        for (i = 0; i < numbers.length; i++) {
            out.push((i > 0 && numbers[i] <= out[i - 1]) ? out[i - 1] + 1 : numbers[i]);
        }

        if (out.length && out[out.length - 1] > MAX) {
            out = out.map(function (value, index) { return index + 1; });
        }

        return out.map(String);
    }

    // options:
    //   list     the element holding the rows (a tbody)
    //   rows()   the rows of the chosen list in the order shown
    //   box(row) the row's order box
    //   words    { position: 'Position {position} of {total}' }
    //   changed(row) called after a move, the moved row given
    //   renumber(row) optional, a list with entries that have no row: numbers
    //            them all after a move, in place of the numbering here
    //   position(row) optional, with it: { position, total } among them all
    function attach(options) {
        var list = options.list;

        if (!list) {
            return;
        }

        function renumber() {
            var rows = options.rows();
            var values = places(rows.map(function (row) { return options.box(row).value; }));

            rows.forEach(function (row, index) {
                var box = options.box(row);
                if (box.value !== values[index]) {
                    box.value = values[index];
                    box.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });

            return rows;
        }

        function announce(row) {
            var rows = options.rows();
            var place = options.position ? options.position(row) : { position: rows.indexOf(row) + 1, total: rows.length };
            var position = place.position;

            if (position > 0 && typeof window.pgAnnounce === 'function') {
                window.pgAnnounce(String(options.words.position || '')
                    .replace('{position}', position)
                    .replace('{total}', place.total));
            }
        }

        function moved(row) {
            if (options.renumber) {
                options.renumber(row);
            } else {
                renumber();
            }
            if (typeof options.changed === 'function') {
                options.changed(row);
            }
        }

        if (typeof window.Sortable !== 'undefined') {
            window.Sortable.create(list, {
                handle: '.pg-order-move',
                draggable: '.pg-order-row',
                animation: 150,
                ghostClass: 'pg-order-ghost',
                onEnd: function (event) {
                    if (event.oldIndex !== event.newIndex) {
                        moved(event.item);
                        announce(event.item);
                    }
                }
            });
        }

        // Up or Left earlier, Down or Right later; focus stays on the grip.
        list.addEventListener('keydown', function (event) {
            var grip = event.target.closest ? event.target.closest('.pg-order-move') : null;
            var step = { ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1 }[event.key];

            if (!grip || !step || !list.contains(grip)) {
                return;
            }
            event.preventDefault();

            var row = grip.closest('.pg-order-row');
            var rows = options.rows();
            var index = rows.indexOf(row);
            var other = rows[index + step];

            if (index === -1 || !other) {
                announce(row);
                return;
            }

            if (step < 0) {
                other.parentNode.insertBefore(row, other);
            } else {
                other.parentNode.insertBefore(row, other.nextSibling);
            }
            moved(row);
            grip.focus();
            announce(row);
        });
    }

    window.pgOrderList = { places: places, attach: attach };
}());
