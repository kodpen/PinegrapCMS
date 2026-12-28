/**
 * Pinegrap - Enterprise Website Platform
 *
 * The product screen's Content switch. While the operator types, api.php
 * (product_unit_price) is asked for the line under the amount and the unit:
 * the unit price the shop shows, or why it shows none. No figure is worked
 * out here. A save with a content the server is known to refuse is stopped,
 * so nothing typed is lost; pg_pb_validate_product_post() refuses it again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var row = document.getElementById('pg_pb_content');
    var form = document.getElementById('pg_pb_form');

    if (!row || !form || !window.pgTokenFetch) {
        return;
    }

    var names = ['price', 'content_amount', 'content_unit', 'selection_type', 'gift_card', 'bundle', 'bundle_pricing'];
    var line = document.getElementById('content_line');
    var amount = document.getElementById('content_amount');
    var unit = document.getElementById('content_unit');
    var power = document.getElementById('content_enabled');
    var timer = null;

    // The values the line on the screen was worked out from, and the field the
    // server refuses them for ('' for none).
    var told = '';
    var refused = '';

    function values() {
        var asked = {};

        names.forEach(function (name) {
            var field = document.getElementById(name);

            asked[name] = !field ? '' : ((field.type === 'checkbox') ? (field.checked ? '1' : '') : field.value);
        });

        return asked;
    }

    // A gift card and a donation never show a unit price; their row is away
    // and the save keeps what is stored.
    function offered(asked) {
        return (asked.gift_card === '') && (asked.selection_type !== 'donation');
    }

    function mark() {
        [amount, unit].forEach(function (field) {
            field.classList.toggle('is-invalid', field.id === refused);
            field.setAttribute('aria-invalid', (field.id === refused) ? 'true' : 'false');
        });
    }

    function show(asked, answer) {
        told = JSON.stringify(asked);
        refused = answer.refused || '';
        line.textContent = answer.text;
        mark();
    }

    function ask() {
        clearTimeout(timer);

        var asked = values();
        var key = JSON.stringify(asked);

        if (!power.checked || !offered(asked) || (key === told)) {
            return;
        }

        window.pgTokenFetch(Object.assign({ action: 'product_unit_price', product_id: row.getAttribute('data-pg-product') }, asked)).then(function (answer) {
            // Typed on since: the newer values get their own answer.
            if (JSON.stringify(values()) !== key) {
                return;
            }

            show(asked, (answer && (answer.status === 'success')) ? answer : { text: row.getAttribute('data-pg-failed') });
        }).catch(function () {
            if (JSON.stringify(values()) === key) {
                show(asked, { text: row.getAttribute('data-pg-failed') });
                told = '';
            }
        });
    }

    // The line of the values before is no longer true once one is changed.
    function changed() {
        var asked = values();

        row.classList.toggle('d-none', !offered(asked));

        row.querySelectorAll('[data-pg-content]').forEach(function (help) {
            var off = !power.checked && !!row.querySelector('[data-pg-content="off"]');

            help.classList.toggle('d-none', (help.getAttribute('data-pg-content') === 'off') !== off);
        });

        clearTimeout(timer);

        if (power.checked && offered(asked) && (JSON.stringify(asked) !== told)) {
            line.textContent = '…';
            refused = '';
            mark();
            timer = setTimeout(ask, 400);
        }
    }

    form.addEventListener('input', function (event) {
        if ((names.indexOf(event.target.id) !== -1) || (event.target === power)) {
            changed();
        }
    });

    // jQuery's own "change", which the form's scripts raise on a field they
    // set, reaches no listener added with addEventListener.
    window.jQuery(form).on('change', '#' + names.concat('content_enabled').join(', #'), changed);
    window.jQuery(form).on('pg-record-followed', changed);

    // The browser fills the fields again after the scripts have run; what the
    // server drew is told for the values it drew.
    told = JSON.stringify(values());
    window.addEventListener('pageshow', changed);

    form.addEventListener('submit', function (event) {
        var asked = values();

        if (event.defaultPrevented || !refused || !power.checked || !offered(asked)
            || (JSON.stringify(asked) !== told) || row.parentNode.classList.contains('d-none')) {
            return;
        }

        event.preventDefault();
        amount.scrollIntoView({ behavior: 'smooth', block: 'center' });
        ((refused === 'content_unit') ? unit : amount).focus();
    });
})();
