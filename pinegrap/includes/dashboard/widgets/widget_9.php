<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 9 - Operations Desk: what the shop owes its customers right
 * now, in three lanes -- parcels to send, refunds to pay back, products to
 * restock.
 *
 * The lanes were three cards: Pending Shipments (this id), Out of Stock
 * Products (12) and Refund Pending (26). They answer one question -- what is
 * waiting on us -- and a reader had to add three cards up in their head to
 * get the answer. The strip across the top is that sum: one number per lane,
 * the most urgent lane open underneath, the others a click away.
 *
 * Each lane keeps the reading of the card it came from; the reasons behind
 * each query are written beside it.
 *
 * Loaded and called by includes/dashboard/widgets.php; see that file for the
 * contract every widget follows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_WIDGETS')) {
    exit;
}

function pg_dashboard_widget_9($request, $user)
{
    if ((ECOMMERCE !== true) || (($user['role'] >= 3) && ($user['manage_ecommerce'] != true))) {
        return array('status' => 'error', 'message' => 'Access denied');
    }

    $lanes = array();

    if (defined('ECOMMERCE_SHIPPING') && (ECOMMERCE_SHIPPING === true)) {
        $lanes['ship'] = pg_dashboard_ops_shipping();
    }

    // The refund columns arrive with the 2026.1.27 upgrade. Without them
    // there is nothing to report and nothing is wrong: an installation that
    // has not been upgraded is not one with unpaid refunds.
    if (pg_schema_has('orders', 'refund_status')) {
        $lanes['refund'] = pg_dashboard_ops_refunds();
    }

    $lanes['stock'] = pg_dashboard_ops_stock();

    // The lane that opens. Money owed back comes first, because a customer
    // waiting on a refund escalates to a chargeback; then a parcel that has
    // waited two days; then anything waiting at all, in lane order.
    $default = '';

    if (isset($lanes['refund']) && ($lanes['refund']['count'] > 0)) {
        $default = 'refund';
    } elseif (isset($lanes['ship']) && $lanes['ship']['late']) {
        $default = 'ship';
    } else {
        foreach ($lanes as $key => $lane) {
            if ($lane['count'] > 0) {
                $default = $key;
                break;
            }
        }
    }

    return array(
        'status' => 'success',
        'message' => lang('Data Received successfully.'),
        'data' => pg_widget_lanes('ops', lang('Operations Desk'), $lanes, $default),
    );
}

/**
 * Which orders the shipping lane looks at: those the orders list's quick
 * filter "To ship" keeps (pg_order_quick_to_ship_sql()), placed within the window,
 * so the lane's count is the number of the list its link opens. The rows, the
 * Next up card and the daily digest read the same window.
 *
 * @return array window_days, since (the window's first moment), sql (to
 *               append after a WHERE)
 */
function pg_dashboard_ops_shipping_scope()
{
    // How far back to look: thirty days from midnight. A site that stops
    // filling in shipping information does not stop taking orders, and on
    // those installs every untouched order would stay outstanding for ever
    // and bury this week's real work under last year's. Anchored to midnight
    // so a row does not drop off mid-morning.
    $window_days = 30;
    $since = pg_dashboard_days_back(strtotime(date('Y-m-d')), $window_days);

    return array(
        'window_days' => $window_days,
        'since'       => (int) $since,
        'sql'         => " AND (orders.order_date >= " . (int) $since . ") AND " . pg_order_quick_to_ship_sql(),
    );
}

/**
 * The orders list on its quick filter "To ship" over the shipping lane's
 * window: the lane's "All Orders" link on the widget and the Operations Desk
 * card, and the Next up card's row.
 *
 * @param int $window_days
 * @param int $now
 * @return string
 */
function pg_dashboard_ops_shipping_list_url($window_days, $now)
{
    return pg_order_to_ship_list_url(pg_dashboard_days_back(strtotime(date('Y-m-d', $now)), (int) $window_days), $now);
}

/**
 * The condition that leaves out an address with only advance orders whose
 * products are not out yet: nothing of it is a package to send.
 *
 * @param string $address the address's id in the query, trusted SQL
 * @return string to append after a WHERE
 */
function pg_dashboard_ops_not_advance_sql($address)
{
    return pg_preorder_address_ready()
        ? ' AND NOT ' . pg_preorder_address_waits_sql(date('Y-m-d'), pg_order_item_active_sql('order_items'), $address)
        : '';
}

/**
 * The units still to send of some orders, by address (pg_units_to_send()).
 * An address with none left, or with only advance orders whose products are
 * not out yet, is not named.
 *
 * @param int[] $order_ids
 * @return array ship_to_id => units
 */
function pg_dashboard_ops_units_to_send(array $order_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $addresses = array();

    foreach (array_chunk($order_ids, 500) as $chunk) {
        $units = array();

        foreach (pg_orders_units_to_send($chunk) as $lines) {
            $units += $lines;
        }

        foreach ((array) db_items("SELECT a.id, a.ship_to_id FROM order_items AS a WHERE (a.order_id IN (" . implode(',', array_map('intval', $chunk)) . ")) AND (a.ship_to_id > 0)" . pg_dashboard_ops_not_advance_sql('a.ship_to_id')) as $line) {
            $left = (int) ($units[(int) $line['id']]['to_send'] ?? 0);

            if ($left > 0) {
                $addresses[(int) $line['ship_to_id']] = ($addresses[(int) $line['ship_to_id']] ?? 0) + $left;
            }
        }
    }

    return $addresses;
}

/**
 * The orders waiting to be sent, summed: what the lane's strip and the Next
 * up card count.
 *
 * @return array orders, packages, value (minor units), oldest, late, window_days
 */
function pg_dashboard_ops_shipping_summary()
{
    $scope = pg_dashboard_ops_shipping_scope();

    // One row an order, so its total is counted once however many addresses
    // it has. Each total is read in base (pg_order_base_sql()): a market's
    // order keeps it in the currency it was charged in.
    $summary = db_item(
        "SELECT
            COUNT(*) AS order_count,
            COALESCE(SUM(pending.units), 0) AS package_count,
            COALESCE(SUM(pending.order_total), 0) AS pending_value,
            MIN(pending.waiting_since) AS oldest
        FROM (
            SELECT " . pg_preorder_order_waiting_since_sql($scope['window_days'], time()) . " AS waiting_since, " . pg_order_base_sql('orders.total') . " AS order_total,
                (SELECT SUM(" . pg_order_line_units_to_send_sql() . ") FROM order_items AS l
                    WHERE l.order_id = orders.id AND l.ship_to_id > 0" . pg_dashboard_ops_not_advance_sql('l.ship_to_id') . ") AS units
            FROM orders
            WHERE (1 = 1)" . $scope['sql'] . "
        ) AS pending");

    $orders = (int) ($summary['order_count'] ?? 0);
    $oldest = (int) ($summary['oldest'] ?? 0);

    return array(
        'orders'      => $orders,
        'packages'    => (int) ($summary['package_count'] ?? 0),
        'value'       => (int) ($summary['pending_value'] ?? 0),
        'oldest'      => $oldest,
        // Two days is where a parcel stops being today's packing and starts
        // being one that was left behind.
        'late'        => (($orders > 0) && ($oldest > 0) && ($oldest < (time() - 172800))),
        'window_days' => $scope['window_days'],
    );
}

/**
 * The parcels waiting to be sent, oldest first, one row per recipient:
 * the lane's rows and the Operations Desk card's.
 *
 * @param int $limit
 * @return array ship_to_id, ship_to_name, shipping_method_code,
 *               shipping_method_name, order_id, order_number, order_date,
 *               waiting_since, pending_quantity
 */
function pg_dashboard_ops_shipments($limit)
{
    $scope = pg_dashboard_ops_shipping_scope();
    $limit = max(1, (int) $limit);

    // Every order kept has an address with a unit left, so this many orders
    // give at least this many rows.
    $orders = array_map('intval', (array) db_values(
        "SELECT orders.id
        FROM orders
        WHERE (1 = 1)" . $scope['sql'] . "
        ORDER BY orders.order_date ASC, orders.id ASC
        LIMIT " . $limit));
    $units = pg_dashboard_ops_units_to_send($orders);

    if (!$units) {
        return array();
    }

    // One row per recipient because the carrier lives on ship_tos: one order
    // going to two addresses can leave by two carriers.
    $rows = (array) db_items(
        "SELECT
            ship_tos.id AS ship_to_id,
            ship_tos.ship_to_name,
            ship_tos.shipping_method_code,
            shipping_methods.name AS shipping_method_name,
            orders.id AS order_id,
            orders.order_number,
            orders.order_date,
            " . pg_preorder_order_waiting_since_sql($scope['window_days'], time()) . " AS waiting_since
        FROM ship_tos
        INNER JOIN orders ON orders.id = ship_tos.order_id
        LEFT JOIN shipping_methods ON shipping_methods.id = ship_tos.shipping_method_id
        WHERE ship_tos.id IN (" . implode(',', array_keys($units)) . ")
        ORDER BY orders.order_date ASC, orders.id ASC, ship_tos.id ASC
        LIMIT " . $limit);

    foreach ($rows as $index => $row) {
        $rows[$index]['pending_quantity'] = $units[(int) $row['ship_to_id']];
    }

    return $rows;
}

/**
 * Orders paid for and not yet sent.
 *
 * @return array label, icon, color, count, sub, late, body
 */
function pg_dashboard_ops_shipping()
{
    $scope = pg_dashboard_ops_shipping_scope();
    $window_days = $scope['window_days'];
    $shipping = pg_dashboard_ops_shipping_summary();

    $order_count   = $shipping['orders'];
    $package_count = $shipping['packages'];
    $pending_value = $shipping['value'];

    // One row over the cap is fetched to know whether to offer the full list.
    $row_limit = 10;
    $shipments = pg_dashboard_ops_shipments($row_limit + 1);

    $more = (count($shipments) > $row_limit);
    $shipments = array_slice($shipments, 0, $row_limit);

    // An order shipping to several addresses puts its number on more than one
    // row; those rows name their recipient so they can be told apart.
    $rows_per_order = array();
    foreach ($shipments as $shipment) {
        $rows_per_order[$shipment['order_id']] = ($rows_per_order[$shipment['order_id']] ?? 0) + 1;
    }

    // A fixed palette keyed by a hash of the carrier name, so a carrier keeps
    // its colour across refreshes and installs without anyone choosing one.
    // The row is what the colour identifies here, not the card.
    $carrier_colors = array('#f59e0b', '#8b5cf6', '#3b82f6', '#10b981', '#ec4899', '#14b8a6');

    $output_rows = '';

    foreach ($shipments as $shipment) {
        $carrier = trim((string) $shipment['shipping_method_name']);
        if ($carrier === '') {
            $carrier = trim((string) $shipment['shipping_method_code']);
        }
        if ($carrier === '') {
            $carrier = lang('No Shipping Method');
        }

        $packages = (int) $shipment['pending_quantity'];
        $waited = time() - (int) $shipment['waiting_since'];

        $meta = '#' . h($shipment['order_number'])
            . ' &middot; ' . h(lang(array(
                'string' => '{var:1} package{suffix:1}',
                'vars' => pg_format_number($packages, 0),
                'suffix' => ($packages == 1 ? '' : 's'),
            )));

        if (($rows_per_order[$shipment['order_id']] ?? 0) > 1) {
            $meta .= ' &middot; ' . h($shipment['ship_to_name']);
        }

        $output_rows .= pg_widget_row(array(
            'href'  => 'view_order.php?id=' . (int) $shipment['order_id'],
            'badge' => '<i class="bi bi-box-seam"></i>',
            'color' => $carrier_colors[abs(crc32($carrier)) % count($carrier_colors)],
            'name'  => h($carrier),
            // Two days is where a parcel stops being today's packing and
            // starts being one that was left behind.
            'aside' => '<span class="' . (($waited >= 172800) ? 'fg-danger' : '') . '">'
                . get_relative_time(array('timestamp' => (int) $shipment['order_date'])) . '</span>',
            'meta'  => $meta,
        ));
    }

    if ($output_rows === '') {
        // Not "everything has been shipped": outside the window this lane
        // has not looked, so it says what was checked.
        $output_rows = pg_widget_empty('bi-check2-circle', lang(array(
            'string' => 'Nothing waiting from the last {var:1} days.',
            'vars' => $window_days,
        )), 'good');
    } elseif ($more) {
        // The orders to ship, not the last month of every order.
        $output_rows .= '<a class="pg-filter-more" href="' . h(pg_dashboard_ops_shipping_list_url($window_days, time())) . '">' . lang('All Orders') . ' <i class="bi bi-arrow-right-short"></i></a>';
    }

    // What waits from before the window: a quiet line, in no count.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/older_waiting.php');
    $older = pg_older_orders_line($scope['since']);

    if ($older !== null) {
        $output_rows .= '<a class="pg-filter-more pg-older-orders fg-2" href="' . h($older['url']) . '">' . h($older['text']) . ' <i class="bi bi-arrow-right-short" aria-hidden="true"></i></a>';
    }

    // Twelve slots is a readable meter at the narrowest column; past that the
    // count carries the magnitude and the meter just reads as full.
    $meter = '';
    for ($slot = 0; $slot < 12; $slot++) {
        $meter .= '<span' . (($slot < min($package_count, 12)) ? ' class="is-on"' : '') . '></span>';
    }

    $late = $shipping['late'];

    $sub = ($order_count > 0)
        ? h(lang(array(
            'string' => '{var:1} package{suffix:1}',
            'vars'   => pg_format_number($package_count, 0),
            'suffix' => ($package_count == 1 ? '' : 's'),
        ))) . ' &middot; ' . pg_format_money($pending_value / 100, BASE_CURRENCY_SYMBOL)
        : h(lang('All sent'));

    return array(
        'label'  => lang('To ship'),
        'icon'   => 'bi-truck',
        'color'  => '#d97706',
        'count'  => $order_count,
        'urgent' => $late,
        'late'   => $late,
        'sub'    => $sub,
        'body'   => (($order_count > 0) ? '<div class="pg-ops-meter pg-ship-meter">' . $meter . '</div>' : '')
            . '<div class="pg-list">' . $output_rows . '</div>',
    );
}

/**
 * The refund states that mean money has not gone back yet, as an SQL list.
 *
 * @return string
 */
function pg_dashboard_ops_refund_states_sql()
{
    // All three states mean money has not gone back yet; only 'refunded'
    // and '' are settled. No orders.status test: refund_status is written by
    // the cancellation path alone, and the condition would push the planner
    // off idx_refund_status for nothing.
    return "('manual_required', 'failed', 'pending')";
}

/**
 * Whether the refunds waiting are late: the first one has waited two days
 * since its cancellation, as each row is marked. Pure.
 *
 * @param int $waiting_since the earliest cancellation still owed, 0 for none
 * @param int $now
 * @return bool
 */
function pg_dashboard_ops_refund_late($waiting_since, $now)
{
    return ((int) $waiting_since > 0) && ((int) $waiting_since <= ((int) $now - 172800));
}

/**
 * The cancelled orders still owed money back, summed: what the lane's strip
 * and the Next up card count. The caller checks orders.refund_status exists.
 *
 * @return array count, owed (minor units, base currency), oldest (the
 *               earliest order date, where the orders list's range starts),
 *               waiting_since (the earliest cancellation, what the wait is
 *               measured from)
 */
function pg_dashboard_ops_refund_summary()
{
    // One sum of what each order still owes (pg_order_cancel_refund_owed():
    // the payment money only when a payment arrived, plus the gift card
    // part), each read in the store's base currency at its own rate: a
    // market's order keeps its amounts in the currency it was charged in
    // (pg_order_base_sql()), as the orders list's To refund card sums them.
    $summary = db_item(
        "SELECT COUNT(*) AS orders_count, SUM(" . pg_order_base_sql(pg_order_cancel_refund_owed_sql(pg_schema_has('orders', 'paid_at'), pg_schema_has('orders', 'refunded_amount'))) . ") AS orders_total, MIN(order_date) AS oldest,
            MIN(COALESCE(NULLIF(cancelled_at, 0), order_date)) AS waiting_since
         FROM orders
         WHERE refund_status IN " . pg_dashboard_ops_refund_states_sql());

    return array(
        'count'  => (int) ($summary['orders_count'] ?? 0),
        'owed'   => (int) round((float) ($summary['orders_total'] ?? 0)),
        'oldest' => (int) ($summary['oldest'] ?? 0),
        // A week-old order cancelled an hour ago has waited an hour: the
        // refund is owed from the cancellation, as the rows count it.
        'waiting_since' => (int) ($summary['waiting_since'] ?? 0),
    );
}

/**
 * The cancelled orders still owed money back, the oldest first: the lane's
 * rows and the Operations Desk card's. The caller checks
 * orders.refund_status exists.
 *
 * @param int $limit
 * @return array orders rows, with what pg_order_cancel_refund_owed() reads
 */
function pg_dashboard_ops_refund_list($limit)
{
    $states = pg_dashboard_ops_refund_states_sql();
    $has_paid_at = pg_schema_has('orders', 'paid_at');
    $has_refunded_amount = pg_schema_has('orders', 'refunded_amount');

    // Oldest first: the customer who has waited longest is the one closest
    // to opening a dispute.
    return db_items(
        "SELECT
            orders.id,
            orders.order_number,
            orders.billing_first_name,
            orders.billing_last_name,
            orders.billing_country,
            orders.total,
            orders.payment_method,
            orders.transaction_id,
            orders.order_date,
            orders.type,
            " . (pg_order_charged_ready() ? 'orders.charged_currency,' : '') . "
            " . pg_order_gift_card_owed_sql('orders.id', $has_refunded_amount) . " AS gift_card_owed,
            " . ($has_paid_at ? 'orders.paid_at,' : '') . "
            " . ($has_refunded_amount ? 'orders.refunded_amount,' : '') . "
            orders.cancelled_at,
            orders.refund_status
         FROM orders
         WHERE orders.refund_status IN " . $states . "
         ORDER BY orders.cancelled_at ASC, orders.id ASC
         LIMIT " . max(1, (int) $limit));
}

/**
 * Cancelled orders whose money has not gone back yet.
 *
 * cancel_order.php is customer-facing self-service. A customer cancels; the
 * gateway's automatic refund either fails or was never possible for that
 * payment method; process_order_cancellation() writes
 * orders.refund_status = 'manual_required'. The cancellation email has
 * already promised the customer a manual refund, so this lane is the
 * reminder to keep that promise.
 *
 * @return array label, icon, color, count, sub, body
 */
function pg_dashboard_ops_refunds()
{
    $summary = pg_dashboard_ops_refund_summary();
    $count = $summary['count'];
    $oldest = $summary['oldest'];

    $rows = pg_dashboard_ops_refund_list(10);

    $output_rows = '';
    $urgent = false;

    foreach ($rows as $row) {

        $waited = time() - (int) $row['cancelled_at'];
        $late = ($waited >= 172800);
        $urgent = $urgent || $late;

        $who = pg_person_name($row['billing_first_name'], $row['billing_last_name'], $row['billing_country'] ?? '');
        $number = ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : (string) (int) $row['id'];

        $output_rows .= pg_widget_row(array(
            'href'  => 'view_order.php?id=' . (int) $row['id'] . '&amp;send_to=' . h(urlencode(PATH . SOFTWARE_DIRECTORY . '/welcome.php')),
            'badge' => '<i class="bi bi-arrow-counterclockwise"></i>',
            'color' => '#ec4899',
            'name'  => h(($who !== '') ? $who : lang('Unknown')),
            'aside' => '<span class="' . ($late ? 'fg-danger' : 'fg-emphasis-warning') . '">'
                . get_relative_time(array('timestamp' => (int) $row['cancelled_at'])) . '</span>',
            // A market's order owes its money back in the currency it was
            // charged in, so the row names that currency; the lane's sum
            // above stays in base.
            'meta'  => '#' . h($number) . ' &middot; '
                . h(pg_order_money($row, pg_order_cancel_refund_owed($row)['total'])),
        ));
    }

    if ($output_rows === '') {
        $output_rows = pg_widget_empty('bi-check2-circle', lang('No refunds are waiting.'), 'good');
    } elseif ($count > count($rows)) {
        // Every type of order and from the oldest one waiting: the list's own
        // range is the last month of online orders, which would leave some of
        // the ones counted here off it.
        $more_url = pg_dashboard_list_url('view_orders.php', array(
            'reset'  => 'true',
            'status' => 'refund_pending',
            'type'   => 'any'), ($oldest > 0) ? $oldest : time(), time());

        $output_rows .= '<a class="pg-filter-more" href="' . h($more_url) . '">'
            . lang(array('string' => '{var:1} more waiting', 'vars' => pg_format_number($count - count($rows), 0)))
            . ' <i class="bi bi-arrow-right-short"></i></a>';
    }

    $sub = h(lang('Nothing owed'));

    if ($count > 0) {
        $sub = pg_format_money(((float) $summary['owed']) / 100, BASE_CURRENCY_SYMBOL);
    }

    return array(
        'label'  => lang('To refund'),
        'icon'   => 'bi-arrow-counterclockwise',
        'color'  => '#ec4899',
        'count'  => $count,
        'urgent' => $urgent,
        'sub'    => $sub,
        'body'   => '<div class="pg-list">' . $output_rows . '</div>',
    );
}

/**
 * The condition of a product running low, or '' when the shop has neither a
 * threshold nor a product with a minimum.
 *
 * @return string
 */
function pg_dashboard_ops_low_stock_where()
{
    // Running low, only where the shop has set a threshold or a product has a
    // minimum of its own: a made-up line would call a shop that keeps two of
    // everything short of stock every day. The products list's "Running low"
    // view reads the same condition.
    return pg_product_low_stock_site_where();
}

/**
 * Products out of stock and running low, counted: what the lane's strip and
 * the Next up card count.
 *
 * @return array out, low
 */
function pg_dashboard_ops_stock_counts()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

    // The products list's own condition, so both agree. Products in the
    // Recycle Bin are left out, as that list leaves them out of its rows and
    // its count.
    $out = (int) db_value("SELECT COUNT(*) FROM products WHERE " . pg_product_out_of_stock_where() . pg_catalog_bin_live_sql('products'));

    $low_where = pg_dashboard_ops_low_stock_where();
    $low = ($low_where !== '')
        ? (int) db_value("SELECT COUNT(*) FROM products WHERE " . $low_where . pg_catalog_bin_live_sql('products'))
        : 0;

    return array('out' => $out, 'low' => $low);
}

/**
 * The shop's stock now: products tracked with the pieces under them, their
 * value at the current price and the products out of stock. One aggregate,
 * read by dashboard widget 3 and the new dashboard's Stock part, so both
 * show the same figures. The value counts the pieces at locations closed to
 * sale too; the pieces are the ones for sale. A supplier's units are no
 * goods of the shop: they are in the pieces, not in the value.
 *
 * @return array pg_dashboard_stock_summary_from_row()
 */
function pg_dashboard_stock_summary()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

    // The out of stock count reads the products list's own condition, so it
    // agrees with the lane above and that list. Products in the
    // Recycle Bin are left out, as the products list leaves them out.
    //
    // A bundle's stock is worked out from its parts: counted as well, the
    // bottles of a case would be in the pieces and the value twice.
    $counted = 'products.inventory = 1' . (pg_bundles_ready() ? ' AND products.bundle = 0' : '');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');

    return pg_dashboard_stock_summary_from_row(db_item(
        "SELECT
            COALESCE(SUM(CASE WHEN " . pg_stock_supplier_held_where() . " AND " . $counted . " THEN products.price * products.inventory_quantity ELSE 0 END), 0) AS supplier_value,
            COALESCE(SUM(CASE WHEN " . $counted . " THEN 1 ELSE 0 END), 0) AS product_count,
            COALESCE(SUM(CASE WHEN " . $counted . " THEN products.inventory_quantity ELSE 0 END), 0) AS quantity_total,
            COALESCE(SUM(CASE WHEN " . $counted . " THEN products.price * products.inventory_quantity ELSE 0 END), 0) AS stock_value,
            COALESCE(SUM(CASE WHEN " . pg_product_out_of_stock_where() . " THEN 1 ELSE 0 END), 0) AS out_of_stock_count
        FROM products
        WHERE (1 = 1)" . pg_catalog_bin_live_sql('products')
    ), pg_stock_closed_sum(), pg_shop_money_step());
}

/**
 * The stock summary's row as integers; a failed query reads as zero. The
 * value is in minor units, rounded rather than cut, and leaves out what the
 * suppliers hold. Pure.
 *
 * @param array|false|null $row
 * @param array            $closed pg_stock_closed_sum()
 * @return array products, pieces (for sale), value (all of it), out,
 *               closed_pieces, closed_value (the part of value that is
 *               closed to sale)
 * @param int              $step   the shop currency's smallest unit in
 *                                 hundredths (pg_shop_money_step()): the values are
 *                                 summed exact and rounded to it once
 */
function pg_dashboard_stock_summary_from_row($row, array $closed = array(), $step = 1)
{
    $row = is_array($row) ? $row : array();
    $closed_value = (int) ($closed['value'] ?? 0);

    return array(
        'products' => (int) ($row['product_count'] ?? 0),
        'pieces'   => (int) ($row['quantity_total'] ?? 0),
        'value'    => pg_round_to_step((int) round((float) ($row['stock_value'] ?? 0) - (float) ($row['supplier_value'] ?? 0)) + $closed_value, $step),
        'out'      => (int) ($row['out_of_stock_count'] ?? 0),
        'closed_pieces' => (int) ($closed['pieces'] ?? 0),
        'closed_value'  => pg_round_to_step($closed_value, $step),
    );
}

/**
 * Products out of stock, the latest first: the lane's rows and the
 * Operations Desk card's.
 *
 * @param int $limit
 * @return array id, name, short_description, image_name, price, timestamp
 */
function pg_dashboard_ops_out_of_stock_list($limit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

    return db_items(
        "SELECT
            products.id,
            products.name,
            products.short_description,
            products.image_name,
            products.price,
            products.out_of_stock_timestamp AS timestamp
        FROM products
        WHERE " . pg_product_out_of_stock_where() . pg_catalog_bin_live_sql('products') . "
        ORDER BY products.out_of_stock_timestamp DESC
        LIMIT " . max(1, (int) $limit));
}

/**
 * Products out of stock, and the ones about to be.
 *
 * @return array label, icon, color, count, sub, body
 */
function pg_dashboard_ops_stock()
{
    $counts = pg_dashboard_ops_stock_counts();
    $count = $counts['out'];

    $rows = pg_dashboard_ops_out_of_stock_list(8);

    $low_count = $counts['low'];
    $low_rows = array();
    $low_where = pg_dashboard_ops_low_stock_where();

    if (($low_where !== '') && ($low_count > 0)) {
        $low_rows = db_items(
            "SELECT id, name, short_description, image_name, inventory_quantity
             FROM products
             WHERE " . $low_where . pg_catalog_bin_live_sql('products') . "
             ORDER BY inventory_quantity ASC, id ASC
             LIMIT 5");
    }

    // A picture deleted in the File Manager leaves image_name behind; the
    // badge then keeps its icon. Both lists are asked for together.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
    $pictures = pg_product_pictures_read(array_merge(array_column((array) $rows, 'image_name'), array_column((array) $low_rows, 'image_name')));

    $thumb = function ($row, $icon) use ($pictures) {
        $image = pg_product_picture_shown($row['image_name'], $pictures);

        return ($image !== '')
            ? '<img src="' . h(pg_product_picture_url($image, PATH)) . '" alt="">'
            : '<i class="bi ' . $icon . '"></i>';
    };

    $output_rows = '';

    foreach ($rows as $row) {
        $output_rows .= pg_widget_row(array(
            'href'  => 'edit_product.php?id=' . (int) $row['id'],
            'badge' => $thumb($row, 'bi-exclamation-diamond'),
            'color' => '#ef4444',
            'name'  => h(((string) $row['short_description'] !== '') ? $row['short_description'] : $row['name']),
            'aside' => prepare_amount($row['price'] / 100),
            'meta'  => h($row['name']) . ' &middot; ' . get_relative_time(array('timestamp' => (int) $row['timestamp'])),
        ));
    }

    if ($count > count($rows)) {
        $output_rows .= '<a class="pg-filter-more" href="view_products.php?filter=out_of_stock_products">'
            . lang(array('string' => '{var:1} more out of stock', 'vars' => pg_format_number($count - count($rows), 0)))
            . ' <i class="bi bi-arrow-right-short"></i></a>';
    }

    if (!empty($low_rows)) {
        $output_rows .= pg_widget_row_heading(lang('Running low'), pg_format_number($low_count, 0));

        foreach ($low_rows as $row) {
            $output_rows .= pg_widget_row(array(
                'small' => true,
                'href'  => 'edit_product.php?id=' . (int) $row['id'],
                'badge' => $thumb($row, 'bi-box-seam'),
                'color' => '#f59e0b',
                'name'  => h(((string) $row['short_description'] !== '') ? $row['short_description'] : $row['name']),
                'aside' => h(lang(array('string' => '{var:1} left', 'vars' => pg_format_number((int) $row['inventory_quantity'], 0)))),
            ));
        }
    }

    if ($output_rows === '') {
        $output_rows = pg_widget_empty('bi-check2-circle', lang('Every product is in stock.'), 'good');
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
        $closed_note = pg_stock_closed_note(pg_stock_closed_sum()['pieces']);
        $output_rows .= ($closed_note !== '') ? '<div class="pg-text-meta px-5 py-3">' . h($closed_note) . '</div>' : '';
    }

    $sub = ($low_count > 0)
        ? h(lang(array('string' => '{var:1} running low', 'vars' => pg_format_number($low_count, 0))))
        : h(($count > 0) ? lang('Not selling') : lang('All in stock'));

    return array(
        'label' => lang('Out of stock'),
        'icon'  => 'bi-exclamation-diamond',
        'color' => '#ef4444',
        'count' => $count,
        'sub'   => $sub,
        'body'  => '<div class="pg-list">' . $output_rows . '</div>',
    );
}
