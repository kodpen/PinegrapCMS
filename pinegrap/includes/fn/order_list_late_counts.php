<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The counts of the Orders list's quick filters (view_orders.php) over a
 * period of many orders: the screen opens with a waiting mark in their place
 * and asks for all of them in one request. Which orders wait for a payment, a
 * proof or a parcel is a walk over the lines of each order, most of the time
 * the screen took. A list of such orders (To ship, Shipped, Delivered, the
 * proofs) needs that walk for its own total: its rows are drawn at once and
 * its figures come the same way.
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
 * Whether the counts come after the screen.
 *
 * @param array    $filter pg_order_page_list_filter()
 * @param int|null $limit  pg_order_list_late_limit() when null
 * @return bool
 */
function pg_order_list_counts_late(array $filter, $limit = null)
{
    foreach (pg_order_list_late_probes($filter, ($limit === null) ? pg_order_list_late_limit() : (int) $limit) as $sql) {
        if (!db_value($sql)) {
            return false;
        }
    }

    return true;
}

/**
 * Whether the list's own figures wait too, when its counts do: the quick
 * filters that walk over the lines of every order. Pure.
 *
 * @param string $quick the quick filter in use, '' for All
 * @return bool
 */
function pg_order_list_figures_late($quick)
{
    return in_array((string) $quick, array('to_ship', 'shipped', 'delivered', 'proof'), true);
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
 * @param array  $counts  the counts already known: n_all and that of
 *                        $current; none while the list's figures wait, and
 *                        the places are then as wide as $most
 * @param string $list_tab
 * @param bool   $proofs  whether the shop asks for proofs; without it their
 *                        filter is shown only if the counts find one, as
 *                        those of the exempt orders without a certificate
 *                        and of the counter's goods to hand over are
 * @param int    $most    a number no count is above
 * @return string
 */
function pg_order_list_quick_late_html($current, array $counts, $list_tab, $proofs, $most = 0)
{
    $current = pg_order_list_quick_value($current);
    $width = strlen(pg_format_number((int) ($counts['n_all'] ?? $most), 0));
    $items = '';

    foreach (pg_order_list_quick_filters() as $code => $label) {
        $key = 'n_' . (($code === '') ? 'all' : $code);
        $count = isset($counts[$key]) && (($code === '') || ($code === $current))
            ? '<span class="pg-seg-count pg-tabular">' . pg_format_number((int) $counts[$key], 0) . '</span>'
            : '<span class="pg-seg-count pg-seg-count-late pg-tabular" data-count="' . (($code === '') ? 'all' : h($code)) . '">' . pg_order_list_late_mark_html() . '</span>';
        $items .= '<a class="pg-seg-item' . (($code === $current) ? ' is-active" aria-current="true"' : '"')
            . (((($code === 'proof') && !$proofs) || (in_array($code, array('no_certificate', 'hand_over'), true) && ($code !== $current))) ? ' hidden' : '')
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
 * The counts as the page writes them, code => text ('all' for All). Pure.
 *
 * @param array $quick n_<code> => count (pg_order_list_figures())
 * @return array
 */
function pg_order_list_late_counts(array $quick)
{
    $counts = array();

    foreach (array_keys(pg_order_list_quick_filters()) as $code) {
        $code = ($code === '') ? 'all' : $code;
        $counts[$code] = pg_format_number((int) ($quick['n_' . $code] ?? 0), 0);
    }

    return $counts;
}

/**
 * Answers the figures of a list whose rows were drawn before they were known
 * in JSON and ends the request: the HTML of each place of the page
 * (pg_order_list_late_place()), the number of rows with the moment they were
 * counted, and what the sparklines are drawn from. Asked and gated as
 * pg_order_list_late_reply().
 *
 * @param array $user
 * @param mixed $list_tab the request's 'list_tab'
 */
function pg_order_list_late_figures_reply($user, $list_tab)
{
    $state = pg_list_tab_state('view_orders', $list_tab);
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($state === null) {
        http_response_code(409);
        echo encode_json(array('places' => null));
        exit;
    }

    $filter = pg_order_page_list_filter($state, $user);
    $quick = pg_order_list_quick_value($state['quick'] ?? '');
    $days = pg_order_list_spark_days($state);
    $now = time();
    $filter['from_lines'] = pg_order_list_from_lines_asked($quick, $filter, !empty($state['advanced_filters'])) && pg_order_list_from_lines($filter);
    $figures = pg_order_list_figures_read($filter, $quick, $days['bucket'], false, false);
    $before = pg_order_list_figures_read($filter, $quick, "''", true);

    echo encode_json(array(
        'places' => pg_order_list_late_places($figures, $before, (string) $list_tab),
        'code' => $quick,
        'total' => $figures['n'],
        'now' => $now,
        'spark' => pg_order_list_spark_data($days['keys'], $figures['buckets']),
    ));
    exit;
}

/**
 * The HTML of each place that waits for the figures, name => HTML.
 *
 * @param array  $figures  pg_order_list_figures() of the list
 * @param array  $before   the same of the period before
 * @param string $list_tab
 * @return array
 */
function pg_order_list_late_places(array $figures, array $before, $list_tab)
{
    $note = pg_order_list_hidden_note($figures['n'], $figures['without_type'], $figures['without_status'], $figures['without_both']);

    return array(
        'total' => prepare_amount($figures['total'] / 100),
        'count' => h(pg_format_number($figures['n'], 0)),
        'change_total' => pg_order_list_change_html($figures['total'], $before['total']),
        'change_count' => pg_order_list_change_html($figures['n'], $before['n']),
        // The rows are on the screen: only the line above them is wanted.
        'hidden' => ($note['state'] === 'note') ? pg_order_list_hidden_html($note, false, true, $list_tab) : '',
        'refunded' => pg_order_list_refunded_note_html($figures['total'], $figures['refunded']),
    );
}

/**
 * A place of the page that waits for one of the figures. A figure shows the
 * waiting mark. A line of its own keeps its height, with or without a
 * sentence in the end: the rows under it do not move while one is pressed.
 *
 * @param string $name a key of pg_order_list_late_places()
 * @return string
 */
function pg_order_list_late_place($name)
{
    if (in_array($name, array('hidden', 'refunded'), true)) {
        return '<div class="pg-orders-late-line" data-late="' . h($name) . '"></div>';
    }

    $figure = in_array($name, array('total', 'count'), true);

    return '<span class="' . ($figure ? 'pg-figure-late' : 'pg-figure-note') . '" data-late="' . h($name) . '">' . ($figure ? pg_order_list_late_mark_html() : '') . '</span>';
}

/**
 * The script that asks for what the page waits for, once each, and writes it
 * in its places. Without an answer the marks go: the filters work without a
 * number, a figure shows a dash, and the list has no Select all. A page that
 * is left stops asking; shown again from the browser's memory, it asks once
 * more.
 *
 * @return string
 */
function pg_order_list_late_script()
{
    return '<script>
        (function () {
            if (!window.fetch) { return; }

            var ask = function (box, write) {
                if (!box || !box.hasAttribute("data-src")) { return; }
                var asking = null;
                var start = function () {
                    var own = asking = window.AbortController ? new AbortController() : {};
                    var done = function (answer) {
                        if (asking !== own) { return; }
                        asking = null;
                        write(answer);
                        box.removeAttribute("aria-busy");
                    };
                    fetch(box.getAttribute("data-src"), { credentials: "same-origin", signal: own.signal, headers: { "X-Requested-With": "XMLHttpRequest" } })
                        .then(function (response) {
                            if (!response.ok) { throw new Error(String(response.status)); }
                            return response.json();
                        })
                        .then(function (answer) { ready(function () { done(answer); }); })
                        .catch(function () { ready(function () { done(null); }); });
                };

                window.addEventListener("pagehide", function () {
                    var left = asking;
                    asking = null;
                    if (left && left.abort) { left.abort(); }
                });
                window.addEventListener("pageshow", function (event) {
                    if (event.persisted && box.hasAttribute("aria-busy")) { start(); }
                });
                start();
            };

            // The answer may come before the end of the page is read.
            var ready = function (run) {
                if (document.readyState === "loading") { document.addEventListener("DOMContentLoaded", run); } else { run(); }
            };
            var strip = document.getElementById("pg_orders_quick");
            var count = function (code, value) {
                var place = strip ? strip.querySelector("[data-count=\"" + code + "\"]") : null;
                if (!place) { return; }
                place.textContent = value || "";
                if (value && value !== "0") { place.parentNode.hidden = false; }
            };

            ask(strip, function (answer) {
                var counts = (answer && answer.counts) || {};
                strip.querySelectorAll("[data-count]").forEach(function (place) {
                    var code = place.getAttribute("data-count");
                    if (counts[code] || place.querySelector(".spinner-border")) { count(code, counts[code]); }
                });
            });

            ask(document.getElementById("pg_orders_figures"), function (answer) {
                var places = (answer && answer.places) || { total: "\u2013", count: "\u2013" };
                document.querySelectorAll("[data-late]").forEach(function (place) {
                    var html = places[place.getAttribute("data-late")] || "";
                    if (place.tagName === "DIV") { place.innerHTML = html; } else { place.outerHTML = html; }
                });
                // The hidden name of the mark was measured with the figure.
                if (window.pgInitInjected) { window.pgInitInjected(document.getElementById("pg_orders_figures")); }
                if (!answer || !answer.places) { return; }
                count(answer.code, answer.places.count);
                if (window.pgOrdersSpark) { window.pgOrdersSpark(answer.spark); }
                var list = document.querySelector(".pg-list-table[data-pg-list-table=\"view_orders\"]");
                if (list) {
                    if (!list.pgListTable) {
                        list.setAttribute("data-pg-list-total", answer.total);
                        list.setAttribute("data-pg-list-now", answer.now);
                    }
                    list.dispatchEvent(new CustomEvent("pg-list-table:counted", { detail: { total: answer.total, now: answer.now } }));
                }
            });
        })();
        </script>';
}
