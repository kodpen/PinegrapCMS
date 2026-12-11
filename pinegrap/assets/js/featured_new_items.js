/**
 * Pinegrap - Enterprise Website Platform
 *
 * Edit Featured & New Items (edit_featured_and_new_items.php): the search over
 * the item rows and the All / Featured / New view. A row is only hidden, never
 * taken out of the form: the save reads every row's two boxes, so each one
 * stays posted. A found row is shown with the groups it sits under
 * (data-pg-fn-groups). The Featured and New counts follow what is typed.
 *
 * Loaded with a plain <script src> by the screen; no .min twin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var body = document.getElementById('pg_fn_rows');
    var search = document.getElementById('pg_fn_search');
    var none = document.getElementById('pg_fn_none');

    if (!body || !search || !none) {
        return;
    }

    var rows = Array.prototype.slice.call(body.querySelectorAll('tr'));
    var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-pg-fn-show]'));
    var view = 'all';

    // The row of each group by its id, for showing a found row's groups.
    var groupRows = {};
    rows.forEach(function (row) {
        var id = row.getAttribute('data-pg-fn-group');
        if (id) {
            groupRows[id] = row;
        }
    });

    function filled(row, attribute) {
        var box = row.querySelector('[' + attribute + ']');
        return !!(box && box.value.trim() !== '');
    }

    function matches(row, words) {
        if (view === 'featured' && !filled(row, 'data-pg-fn-order')) {
            return false;
        }
        if (view === 'new' && !filled(row, 'data-pg-fn-new')) {
            return false;
        }
        var text = row.getAttribute('data-pg-fn-text') || '';
        return words.every(function (word) {
            return text.indexOf(word) !== -1;
        });
    }

    function counts() {
        var featured = 0;
        var fresh = 0;
        rows.forEach(function (row) {
            if (filled(row, 'data-pg-fn-order')) {
                featured++;
            }
            if (filled(row, 'data-pg-fn-new')) {
                fresh++;
            }
        });
        document.querySelectorAll('[data-pg-fn-count="featured"]').forEach(function (el) {
            el.textContent = featured.toLocaleString(document.documentElement.lang || undefined);
        });
        document.querySelectorAll('[data-pg-fn-count="new"]').forEach(function (el) {
            el.textContent = fresh.toLocaleString(document.documentElement.lang || undefined);
        });
    }

    function apply() {
        var words = search.value.toLocaleLowerCase().split(/\s+/).filter(Boolean);
        var all = view === 'all' && words.length === 0;
        var shown = 0;

        rows.forEach(function (row) {
            row.hidden = !all;
        });

        if (!all) {
            rows.forEach(function (row) {
                if (!matches(row, words)) {
                    return;
                }
                row.hidden = false;
                shown++;
                (row.getAttribute('data-pg-fn-groups') || '').split(' ').forEach(function (id) {
                    if (id && groupRows[id]) {
                        groupRows[id].hidden = false;
                    }
                });
            });
        }

        if (!all && shown === 0) {
            none.textContent = none.getAttribute(words.length ? 'data-pg-fn-none-search' : 'data-pg-fn-none-' + view) || '';
            none.hidden = false;
        } else {
            none.hidden = true;
            none.textContent = '';
        }
    }

    search.addEventListener('input', apply);

    // Enter in the search box would send the whole form.
    search.addEventListener('keydown', function (event) {
        if (event.key === 'Enter') {
            event.preventDefault();
        }
    });

    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            view = button.getAttribute('data-pg-fn-show') || 'all';
            buttons.forEach(function (other) {
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            });
            apply();
        });
    });

    // The counts follow the boxes; the open view is redrawn only when the
    // view is changed, so a row does not vanish while its box is typed in.
    body.addEventListener('input', counts);
    body.addEventListener('change', counts);
}());
