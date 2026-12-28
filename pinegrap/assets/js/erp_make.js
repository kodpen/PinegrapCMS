/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the result of a make while it is typed (add_erp_make.php).
 *
 * The figures are the server's: the form is sent with preview=1, which writes
 * nothing, and the answer is shown under the two lists. The lists themselves
 * are erp_invoice_editor.js, which tells of a changed line with
 * erp-lines:changed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var form = document.getElementById('erp_make_form');
    var result = document.getElementById('erp_make_result');

    if (!form || !result || !window.fetch || !window.FormData) {
        return;
    }

    var timer = null;
    var request = 0;
    var shown = contents();

    // What the result is worked out from, to ask only when that changed.
    function contents() {
        var values = [];
        Array.prototype.forEach.call(form.elements, function (field) {
            if (/^(out|in)\[|^(make_date|share_by)$/.test(field.name || '')) {
                values.push(field.name + '=' + field.value);
            }
        });
        return values.join('\n');
    }

    function ask() {
        var now = contents();
        if (now === shown) {
            return;
        }
        var mine = ++request;
        var data = new FormData(form);
        data.append('preview', '1');
        fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (response) {
                return response.ok ? response.json() : null;
            })
            .then(function (answer) {
                // The answer to figures typed over since is dropped.
                if (mine !== request || !answer || !answer.html) {
                    return;
                }
                shown = now;
                result.innerHTML = answer.html;
            })
            .catch(function () {});
    }

    function changed() {
        window.clearTimeout(timer);
        timer = window.setTimeout(ask, 400);
    }

    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    form.addEventListener('erp-lines:changed', changed);

    // The date picker raises its change through jQuery only.
    if (window.jQuery) {
        window.jQuery(document.getElementById('make_date')).on('change', changed);
    }
}());
