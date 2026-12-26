<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counts of the Orders list's quick filters (view_orders.php) over a
 * period of many orders: the screen opens with a waiting mark in their place
 * and asks for all of them in one request. Which orders wait for a payment, a
 * proof or a parcel is a walk over the lines of each order, most of the time
 * the screen took.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * The orders a period may hold for its counts to be drawn with the screen.
 * Counting takes about a second for 70,000 orders on a fast server.
 *
 * @return int
 */
function pg_order_list_late_limit()
{
    return 50000;
}

/**
 * Whether the counts come after the screen. A list of To ship, Shipped,
 * Delivered or the proofs has asked every order already for its own total:
 * its counts cost nothing more and stay with the screen.
 *
 * @param array    $filter pg_order_page_list_filter()
 * @param string   $quick  the quick filter in use, '' for All
 * @param int|null $limit  pg_order_list_late_limit() when null
 * @return bool
 */
function pg_order_list_counts_late(array $filter, $quick, $limit = null)
{
    if (!in_array((string) $quick, array('', 'awaiting_payment'), true)) {
        return false;
    }

    foreach (pg_order_list_late_probes($filter, ($limit === null) ? pg_order_list_late_limit() : (int) $limit) as $sql) {
        if (!db_value($sql)) {
            return false;
        }
    }

    return true;
}

/**
 * The questions that say whether a period holds more orders than $limit, each
 * answered with a row when it may: every query stops at the limit. The order
 * date is read from its index. A period of ship or delivery dates has to look
 * at the orders, so a shop with fewer orders than that is not asked. Pure.
 *
 * @param array $filter pg_order_page_list_filter()
 * @param int   $limit
 * @return string[] SQL
 */
function pg_order_list_late_probes(array $filter, $limit)
{
    $period = (string) $filter['where_period'];
    $past = ' LIMIT 1 OFFSET ' . max(0, (int) $limit);

    if (($filter['date_type'] ?? 'order_date') === 'order_date') {
        return array('SELECT 1 FROM orders ' . $period . $past);
    }

    $ship_tos = (strpos($period, 'ship_tos.') !== false) ? 'LEFT JOIN ship_tos ON orders.id = ship_tos.order_id ' : '';

    return array('SELECT 1 FROM orders' . $past, 'SELECT 1 FROM orders ' . $ship_tos . $period . $past);
}

/**
 * The quick filters with a waiting mark for each count that is still to come:
 * pg_order_list_quick_html() with the count's place as wide as the count of
 * All, which none is above, so nothing moves when it arrives.
 *
 * @param string $current the quick filter in use, '' for All
 * @param array  $counts  the counts already known: n_all and that of $current
 * @param string $list_tab
 * @param bool   $proofs  whether the shop asks for proofs; without it their
 *                        filter is shown only if the counts find one
 * @return string
 */
function pg_order_list_quick_late_html($current, array $counts, $list_tab, $proofs)
{
    $current = pg_order_list_quick_value($current);
    $width = strlen(pg_format_number((int) ($counts['n_all'] ?? 0), 0));
    $items = '';

    foreach (pg_order_list_quick_filters() as $code => $label) {
        $key = 'n_' . (($code === '') ? 'all' : $code);
        $count = (($code === '') || ($code === $current))
            ? '<span class="pg-seg-count pg-tabular">' . pg_format_number((int) ($counts[$key] ?? 0), 0) . '</span>'
            : '<span class="pg-seg-count pg-seg-count-late pg-tabular" data-count="' . h($code) . '">' . pg_order_list_late_mark_html() . '</span>';
        $items .= '<a class="pg-seg-item' . (($code === $current) ? ' is-active" aria-current="true"' : '"')
            . ((($code === 'proof') && !$proofs) ? ' hidden' : '')
            . ' href="view_orders.php?quick=' . h($code) . pg_order_list_tab_query($list_tab) . '">' . h($label) . ' ' . $count . '</a>';
    }

    return '<div class="pg-seg pg-seg-wrap pg-orders-quick" role="group" aria-label="' . h(lang('Quick filters')) . '" style="--pg-seg-count-width: ' . $width . 'ch" id="pg_orders_quick" aria-busy="true" data-src="view_orders.php?counts=1' . pg_order_list_tab_query($list_tab) . '">' . $items . '</div>';
}

/** The waiting mark of a count, as the Design examples screen draws it. */
function pg_order_list_late_mark_html()
{
    return '<span class="spinner-border" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Loading...')) . '</span>';
}

/**
 * Whether an order of the shop can wait for a proof: a product asks for one
 * or a proof was sent.
 *
 * @return bool
 */
function pg_order_list_proofs_used()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

    return pg_order_proofs_ready()
        && (db_value('SELECT 1 FROM order_item_proofs LIMIT 1') || db_value('SELECT 1 FROM products WHERE proof_required = 1 LIMIT 1'));
}

/**
 * Answers the counts of a list in JSON and ends the request: code => the
 * number as the panel writes it. The filters are those of the page that asks
 * (its list_tab, a key of the filters themselves), so a page never gets the
 * counts of another choice. The caller has checked who asks.
 *
 * The session is only read and closed before the counting: an open one would
 * hold up the person's next click.
 *
 * @param array $user
 * @param mixed $list_tab the request's 'list_tab'
 */
function pg_order_list_late_reply($user, $list_tab)
{
    $state = pg_list_tab_state('view_orders', $list_tab);
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($state === null) {
        http_response_code(409);
        echo encode_json(array('counts' => null));
        exit;
    }

    // A query that fails ends the request with an error page: the page reads
    // no counts from it.
    $figures = pg_order_list_figures_read(pg_order_page_list_filter($state, $user), '', "''");
    echo encode_json(array('counts' => pg_order_list_late_counts($figures['quick'])));
    exit;
}

/**
 * The counts as the page writes them, code => text. Pure.
 *
 * @param array $quick n_<code> => count (pg_order_list_figures())
 * @return array
 */
function pg_order_list_late_counts(array $quick)
{
    $counts = array();

    foreach (array_keys(pg_order_list_quick_filters()) as $code) {
        if ($code !== '') {
            $counts[$code] = pg_format_number((int) ($quick['n_' . $code] ?? 0), 0);
        }
    }

    return $counts;
}

/**
 * The script that asks for the counts once and writes them in their places.
 * Without an answer the marks go and the filters work without a number. A
 * page that is left stops asking; shown again from the browser's memory, it
 * asks once more.
 *
 * @return string
 */
function pg_order_list_late_script()
{
    return '<script>
        (function () {
            var strip = document.getElementById("pg_orders_quick");
            if (!strip || !window.fetch) { return; }
            var asking = null;

            var fill = function (counts) {
                strip.querySelectorAll("[data-count]").forEach(function (place) {
                    var code = place.getAttribute("data-count");
                    place.textContent = counts[code] || "";
                    if (counts[code] && counts[code] !== "0") { place.parentNode.hidden = false; }
                });
                strip.removeAttribute("aria-busy");
            };

            var ask = function () {
                var own = asking = window.AbortController ? new AbortController() : {};
                fetch(strip.getAttribute("data-src"), { credentials: "same-origin", signal: own.signal, headers: { "X-Requested-With": "XMLHttpRequest" } })
                    .then(function (response) {
                        if (!response.ok) { throw new Error(String(response.status)); }
                        return response.json();
                    })
                    .then(function (answer) {
                        if (asking === own) { asking = null; fill(answer.counts || {}); }
                    })
                    .catch(function () {
                        if (asking === own) { asking = null; fill({}); }
                    });
            };

            window.addEventListener("pagehide", function () {
                var left = asking;
                asking = null;
                if (left && left.abort) { left.abort(); }
            });
            window.addEventListener("pageshow", function (event) {
                if (event.persisted && strip.hasAttribute("aria-busy")) { ask(); }
            });
            ask();
        })();
        </script>';
}
