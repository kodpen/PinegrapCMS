/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - asks about the lines at 0.00 of an invoice that is about to be issued.
 *
 * The server refused the issue and sent the form back with the question
 * (erp_zero_price_ask(), includes/erp/zero_price.php). It is asked in the
 * panel's dialog as the page opens: a yes presses the same button again with
 * zero_price_ok in its form, a no leaves the form to be corrected.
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

    function ask() {
        var box = document.querySelector('[data-erp-zero-price]');
        var button = box ? document.querySelector(box.getAttribute('data-erp-zero-price')) : null;

        if (!button || !button.form) {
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

            var form = button.form;
            var mark = document.createElement('input');
            mark.type = 'hidden';
            mark.name = 'zero_price_ok';
            mark.value = '1';
            form.appendChild(mark);

            // The answer is for the form as it was sent. The panel may hold a
            // submit back and send it a moment later, so the answer stays until
            // a field is edited or the browser stops the press at a wrong one.
            ['input', 'change', 'invalid'].forEach(function (type) {
                form.addEventListener(type, function () { mark.remove(); }, true);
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
