/**
 * Pinegrap - Enterprise Website Platform
 *
 * The older movements of an account's statement (edit_erp_account.php,
 * includes/erp/statement_card.php). "Show older" and "Show all" read the card
 * again with more movements and put its statement in the place of the one
 * shown, so what is typed in the form above stays. Before the page is
 * printed the whole statement is read: the sheet is handed to a customer.
 *
 * Loaded only by a card whose statement is not whole; not bundled.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var PARTS = ['.erp-paper-head', '#erp_statement_older', 'table[data-pg-sort]'];
    var loading = false;

    function tools() {
        return document.getElementById('erp_statement_older');
    }

    // The statement of a card just read. False when the answer is not one:
    // a sign-in page, say.
    function put(html) {
        var paper = document.querySelector('.erp-paper');
        var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('.erp-paper');

        if (!paper || !fresh || !fresh.querySelector('table[data-pg-sort]')) {
            return false;
        }

        PARTS.forEach(function (part) {
            var old = paper.querySelector(part);
            var now = fresh.querySelector(part);

            if (old && now) {
                old.parentNode.replaceChild(document.importNode(now, true), old);
            } else if (old) {
                old.parentNode.removeChild(old);
            }
        });

        if (window.pgSortTables) {
            window.pgSortTables(paper);
        }

        return true;
    }

    function busy(on) {
        var bar = tools();

        loading = on;

        if (bar) {
            bar.setAttribute('aria-busy', on ? 'true' : 'false');
            Array.prototype.forEach.call(bar.querySelectorAll('a'), function (link) {
                link.classList.toggle('disabled', on);
            });
        }
    }

    function failed() {
        var said = tools() && tools().querySelector('[data-failed]');

        if (said) {
            said.textContent = said.getAttribute('data-failed');
        }
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest ? event.target.closest('a[data-erp-statement-more]') : null;

        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();

        if (loading) {
            return;
        }

        busy(true);

        fetch(link.href, { credentials: 'same-origin' }).then(function (answer) {
            return answer.ok ? answer.text() : '';
        }).then(function (html) {
            var shown = put(html);
            var next = document.querySelector('#erp_statement_older a') || document.querySelector('.erp-paper .pg-sort-btn');

            busy(false);

            if (!shown) {
                failed();
            } else if (next) {
                next.focus({ preventScroll: true });
            }
        }).catch(function () {
            busy(false);
            failed();
        });
    });

    // The browser makes the sheet as soon as this returns, so the rest is
    // read here and waited for.
    window.addEventListener('beforeprint', function () {
        var all = document.querySelector('a[data-erp-statement-more="all"]');
        var request;

        if (!all) {
            return;
        }

        try {
            request = new XMLHttpRequest();
            request.open('GET', all.href, false);
            request.send();

            if ((request.status !== 200) || !put(request.responseText)) {
                failed();
            }
        } catch (error) {
            failed();
        }
    });
})();
