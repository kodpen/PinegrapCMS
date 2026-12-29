<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The part of an address after "#" through a sign-in. A browser never sends
 * it, so the screen that sent the visitor to sign in could not name it in
 * send_to; it stands in the sign-in page's own address, where the browser
 * carried it, and only a script there can add it.
 *
 * Loaded by the sign-in and registration screens and widgets alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The script of a sign-in or registration page that adds the "#..." of the
 * page's address to the return address the page was opened with, wherever the
 * page carries it: a hidden send_to, a link with it (forgot password, a
 * provider's button), the passkey button. A refused attempt comes back with
 * the posted address, so the next try still knows it.
 * A return address of the page's own choice, or one that names a part already,
 * is left alone. Printed twice on a page it still adds the part once.
 *
 * @return string a script element
 */
function pg_sign_in_fragment_script()
{
    return '<script>' . pg_sign_in_fragment_js() . '</script>';
}

/**
 * The code of that script.
 *
 * @return string
 */
function pg_sign_in_fragment_js()
{
    return <<<'JS'
(function () {
    var part = window.location.hash;
    var asked = (part.length > 1 && window.URLSearchParams) ? new URLSearchParams(window.location.search).get('send_to') : '';
    if (!asked || asked.indexOf('#') !== -1) { return; }
    function keep() {
        document.querySelectorAll('input[name="send_to"]').forEach(function (field) {
            if (field.value === asked) { field.value += part; }
        });
        document.querySelectorAll('[data-send-to]').forEach(function (button) {
            if (button.getAttribute('data-send-to') === asked) { button.setAttribute('data-send-to', asked + part); }
        });
        document.querySelectorAll('a[href*="send_to="]').forEach(function (link) {
            var url = new URL(link.href);
            if (url.origin === window.location.origin && url.searchParams.get('send_to') === asked) {
                url.searchParams.set('send_to', asked + part);
                link.href = url.href;
            }
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', keep); } else { keep(); }
})();
JS;
}
