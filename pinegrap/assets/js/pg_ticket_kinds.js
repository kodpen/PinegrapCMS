/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Ticket kinds" of Create and Edit Event
 * (includes/forms/calendar_event_kinds_form.php): rows of products added from
 * a template, removed and put in order (pg_order_list.js). The first row's
 * product is posted as product_id, the others as kind_product[]. With one
 * plain row the part shows the product alone.
 *
 * Loaded with a plain <script src> after pg_order_list.js; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

window.pgTicketKinds = (function () {
    'use strict';

    // Whether rows read as one product: a single row that takes one place and
    // has no most per date. values: [[places, most], …].
    function single(values) {
        return values.length === 1
            && ['', '1'].indexOf(String(values[0][0]).trim()) !== -1
            && ['', '0'].indexOf(String(values[0][1]).trim()) !== -1;
    }

    function start(box, words) {
        if (!box) {
            return;
        }

        var body = box.querySelector('tbody');
        var add = box.querySelector('[data-kind-add]');
        var line = box.querySelector('[data-kind-places]');
        var spots = document.getElementById('number_of_initial_spots');
        var limited = document.getElementById('limit_reservations');
        var count = body.rows.length;

        function rows() {
            return Array.prototype.slice.call(body.rows);
        }

        function places() {
            var number = spots ? spots.value.trim() : '';
            line.textContent = (limited && limited.checked)
                ? line.getAttribute('data-limited').replace('{n}', number === '' ? '0' : number)
                : line.getAttribute('data-open');
        }

        // The names follow the order, and the table shows once it is needed.
        function draw() {
            var values = [];

            rows().forEach(function (row, index) {
                row.querySelector('.pg-tk-product').querySelector('[data-pg-picker-value], select').name = index ? 'kind_product[]' : 'product_id';
                values.push([row.querySelector('[name="kind_places[]"]').value, row.querySelector('[name="kind_max[]"]').value]);
            });
            box.classList.toggle('is-single', single(values));
            rows().forEach(function (row) {
                row.querySelector('[data-kind-remove]').disabled = values.length === 1;
            });
            add.hidden = values.length >= Number(box.getAttribute('data-most'));
            places();
        }

        add.addEventListener('click', function () {
            var holder = document.createElement('tbody');
            holder.innerHTML = box.querySelector('[data-kind-row]').innerHTML.replace(/__row__/g, String(count++));
            var row = holder.rows[0];
            body.appendChild(row);
            draw();
            var field = row.querySelector('.pg-tk-product input:not([type="hidden"]), .pg-tk-product select');
            if (field) {
                field.focus();
            }
        });

        body.addEventListener('click', function (event) {
            var remove = event.target.closest('[data-kind-remove]');

            if (!remove || body.rows.length < 2) {
                return;
            }
            var row = remove.closest('tr');
            var next = row.nextElementSibling || row.previousElementSibling;
            row.remove();
            draw();
            var button = next.querySelector('[data-kind-remove]');
            (button.disabled || button.offsetParent === null ? add : button).focus();
        });

        [spots, limited].forEach(function (field) {
            if (field) {
                field.addEventListener('input', places);
                field.addEventListener('change', places);
            }
        });

        window.pgOrderList.attach({
            list: body,
            rows: rows,
            box: function (row) { return row.querySelector('[data-kind-order]'); },
            words: words,
            changed: draw
        });
        draw();
    }

    return { single: single, start: start };
}());
