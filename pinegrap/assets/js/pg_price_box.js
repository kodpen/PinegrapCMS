/**
 * Pinegrap - Enterprise Website Platform
 *
 * A box for a price with more than two decimals: when it is left, the figure
 * is written out as it was read, and one that is thousands by the site's marks
 * and could be a slip for decimals (1.085 where a comma is written) has a line
 * under it that says so. Nothing is refused here.
 *
 * Works on every <input data-pg-price-box="…">, also one added later; the
 * attribute is erp_price_box_attributes() (includes/erp/price_box.php), whose
 * erp_price_box_scripts() loads this file. Load pg_typed_amount.js before it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // erp_price_typed(): the text of a box as an exact price, a decimal text
    // ("0.085"): '0' when it is empty, null for what is no figure or has more
    // than marks.places decimals.
    function read(raw, marks) {
        var text = String(raw === undefined || raw === null ? '' : raw).replace(/[\s\u00A0\u202F]+/g, '');
        if (text === '') {
            return '0';
        }
        text = text.replace(/^(?:\p{Sc}|[A-Z]{2,3})|(?:\p{Sc}|[A-Z]{2,3})$/gu, '');
        if (!/^-?(?=.*[0-9])[0-9.,]+$/.test(text)) {
            return null;
        }
        var parts = window.pgTypedFigure(text, { decimal: marks.decimal }).split('.');
        var fraction = (parts[1] || '').replace(/0+$/, '');
        if (fraction.length > marks.places) {
            return null;
        }
        var price = parts[0].replace(/^(-?)0+(?=[0-9])/, '$1') + (fraction ? '.' + fraction : '');
        return price === '-0' ? '0' : price;
    }

    // erp_price_box_text(): an exact price as the box is written: grouped, two
    // decimals at least. Two decimals behind a grouped figure leave no doubt
    // which mark is which, so read() gives the same price back.
    function text(price, marks) {
        var parts = String(price).split('.');
        var fraction = parts[1] || '';
        while (fraction.length < 2) {
            fraction += '0';
        }
        return parts[0].replace(/\B(?=(?:[0-9]{3})+$)/g, marks.thousands) + marks.decimal + fraction;
    }

    // The line under a figure that can be meant two ways, '' for any other:
    // the mark that is not the site's decimal mark once, one to three digits
    // before it that do not begin with 0 and three behind it.
    function told(raw, marks) {
        var match = /^([1-9][0-9]{0,2})([.,])([0-9]{3})$/.exec(String(raw).replace(/[^0-9.,\-]/g, ''));
        if (!match || match[2] === marks.decimal) {
            return '';
        }
        return marks.told.replace('{var:1}', function () {
            return text(match[1] + match[3], marks);
        }).replace('{var:2}', function () {
            return text(read(match[1] + marks.decimal + match[3], marks), marks);
        });
    }

    function marksOf(input) {
        try {
            return JSON.parse(input.getAttribute('data-pg-price-box'));
        } catch (error) {
            return null;
        }
    }

    // What the line stands under: the box, or the frame it shares with the
    // currency's code (.form-adorn), where the line would push the two apart.
    function frameOf(input) {
        return (input.closest && input.closest('.form-adorn')) || input;
    }

    function noteOf(input) {
        var next = frameOf(input).nextElementSibling;
        return (next && next.hasAttribute('data-pg-price-told')) ? next : null;
    }

    function describe(input, id, on) {
        var ids = (input.getAttribute('aria-describedby') || '').split(/\s+/).filter(function (one) {
            return one !== '' && one !== id;
        });
        if (on) {
            ids.push(id);
        }
        if (ids.length) {
            input.setAttribute('aria-describedby', ids.join(' '));
        } else {
            input.removeAttribute('aria-describedby');
        }
    }

    // Takes the line away once the box holds another figure than it speaks of.
    function settle(input) {
        var note = noteOf(input);
        if (note && input.value !== note.getAttribute('data-pg-price-told')) {
            describe(input, note.id, false);
            note.parentNode.removeChild(note);
        }
    }

    // Writes the box out as it was read, and says so where it could be meant
    // otherwise. A box that is empty or holds what is refused stays as typed.
    // A box another script draws has no attribute: the script passes its value.
    function leave(input, given) {
        var marks = given || marksOf(input);
        var price = marks ? read(input.value, marks) : null;
        if (price === null || String(input.value).trim() === '') {
            return;
        }
        var line = told(input.value, marks);
        input.value = text(price, marks);
        settle(input);
        if (line === '' || noteOf(input)) {
            return;
        }
        var note = document.createElement('div');
        note.className = 'form-text small';
        note.id = (input.id || input.name.replace(/\W+/g, '_')) + '_read';
        note.setAttribute('data-pg-price-told', input.value);
        note.setAttribute('role', 'status');
        var frame = frameOf(input);
        frame.parentNode.insertBefore(note, frame.nextSibling);
        describe(input, note.id, true);
        // A live region is read out when its text changes, not when it comes
        // with it.
        window.setTimeout(function () {
            note.textContent = line;
        }, 50);
    }

    function boxOf(event) {
        var target = event.target;
        return (target && target.matches && target.matches('input[data-pg-price-box]')) ? target : null;
    }

    window.pgPriceBox = { read: read, text: text, told: told, leave: leave, settle: settle };

    // In the capture phase, so that a screen's own listener works from the
    // figure as it is written out.
    document.addEventListener('change', function (event) {
        var input = boxOf(event);
        if (input) {
            leave(input);
        }
    }, true);
    document.addEventListener('input', function (event) {
        var input = boxOf(event);
        if (input) {
            settle(input);
        }
    }, true);
}());
