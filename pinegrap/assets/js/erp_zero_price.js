/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - asks about the lines at 0.00 of an invoice that is about to be issued.
 *
 * The server refused the issue and sent the form back with the question
 * and a box to tick (erp_zero_price_ask(), includes/erp/zero_price.php). Here
 * the panel's dialog takes the box's place as the page opens: a yes ticks it
 * and presses the same button again, a no leaves the form to be corrected.
 *
 * Loaded with a plain <script src> by that markup; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var box = document.querySelector('[data-erp-zero-price]');
    var mark = box ? box.querySelector('input[name="zero_price_ok"]') : null;

    if (!mark) {
        return;
    }

    box.hidden = true;

    function ask() {
        var button = document.querySelector(box.getAttribute('data-erp-zero-price'));

        if (!button || !button.form) {
            box.hidden = false;
            return;
        }

        var answer = (typeof window.pgConfirm === 'function')
            ? window.pgConfirm({
                look: 'a',
                afterClose: true,
                variant: 'warning',
                title: box.getAttribute('data-title'),
                message: box.getAttribute('data-message'),
                confirmText: box.getAttribute('data-yes'),
                cancelText: box.getAttribute('data-no')
            })
            : Promise.resolve(window.confirm(box.getAttribute('data-title') + '\n\n' + box.getAttribute('data-message')));

        answer.then(function (yes) {
            if (!yes) {
                return;
            }

            mark.checked = true;

            // The answer is for the form as it was sent. The panel may hold a
            // submit back and send it a moment later, so the answer stays until
            // a field is edited or the browser stops the press at a wrong one.
            ['input', 'change', 'invalid'].forEach(function (type) {
                button.form.addEventListener(type, function () { mark.checked = false; }, true);
            });

            button.click();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', ask);
    } else {
        ask();
    }
})();
