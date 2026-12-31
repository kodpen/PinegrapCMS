<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 8 - Orders: the most recent orders.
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

function pg_dashboard_widget_8($request, $user)
{
    if ((ECOMMERCE == true) && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {
        $orders = pg_dashboard_recent_orders(50);

        $output_order_rows = '';


        if (!empty($orders)) {

            // loop through the orders, in order to output rows
            foreach ($orders as $order) {
                $output_link_url = 'view_order.php?id=' . $order['id'];

                $name = $order['name'];
                $shipped = $order['shipped'];
                $ship_icon_color = $shipped ? '#10b981' : '#a1a1a1';
                $ship_title = $shipped ? lang('Shipped') : (!empty($order['part_shipped']) ? lang('Partially shipped') : lang('Not shipped yet'));

                $order_canceled = ($order['status'] == 'cancelled');
                // Shipped and not-shipped are both ordinary states,
                // so the glyph separates them and the tile stays on
                // the card accent. Cancelled is not ordinary, so it
                // takes the tile.
                $output_order_rows .= pg_widget_row(array(
                    'href'  => $output_link_url,
                    'color' => $order_canceled ? '#dc3545' : '',
                    'badge' => $order_canceled
                        ? '<i class="bi bi-x-circle" aria-hidden="true" title="' . lang('Canceled') . '"></i>'
                        : '<i class="bi ' . ($shipped ? 'bi-truck' : 'bi-box-seam') . '" aria-hidden="true" title="' . $ship_title . '"></i>',
                    'name'  => h($name),
                    'aside' => pg_order_total_html(array('total' => $order['total'] / 100) + $order),
                    // The state is written out, since the glyph's title
                    // shows on mouse hover only.
                    'meta'  => h($order['order_number'])
                        . ($order_canceled
                            ? ' &mdash; <span class="fg-danger">' . lang('Canceled') . '</span>'
                            : ((ECOMMERCE_SHIPPING == true) ? ' &mdash; ' . $ship_title : ''))
                        . ' &middot; ' . get_relative_time(array('timestamp' => $order['timestamp'])),
                ));
            }
        } else {
            $output_order_rows = pg_widget_empty('bi-cart4', lang('No orders yet.'));
        }

        // An open order nobody put a line in is no cart, here as on the
        // Orders list (pg_order_cart_lines_sql()).
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cart.php');

        $carts = array();
        $query = "SELECT
                orders.id,
                orders.status,
                user.user_username as username,
                contacts.first_name,
                contacts.last_name,
                orders.reference_code,
                orders.order_date as timestamp" . (pg_order_charged_ready() ? ', orders.charged_currency' : '') . "
            FROM orders
            LEFT JOIN user ON orders.user_id = user.user_id
            LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
            WHERE orders.status = 'incomplete' AND " . pg_order_cart_lines_sql() . "
            ORDER BY orders.order_date DESC
            LIMIT 50";
        $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
        // loop through the result in order to prepare array of items
        while ($row = mysqli_fetch_assoc($result)) {
            $carts[] = $row;
        }

        // The carts' totals as the Orders list prints them, one read for the
        // card: a line saved for later is left out (pg_order_item_active_sql()).
        $cart_totals = pg_order_list_cart_totals($carts);

        $output_cart_rows = '';
        if (!empty($carts)) {
            // loop through the carts, in order to output rows
            foreach ($carts as $cart) {

                // Cart total in minor units; a cart whose every line is
                // saved for later has no row.
                $cart_total = $cart_totals[(int) $cart['id']] ?? 0;
                $total = pg_order_total_html(array('total' => $cart_total / 100) + $cart);

                $output_link_url = 'view_order.php?id=' . $cart['id'];

                $name = '';

                // if there is a username then use that for the name
                if ($cart['username'] != '') {
                    $name = $cart['username'];

                    // else there is not a username, so use contact name

                } else {
                    // if there is a first name, then add it to the name
                    if ($cart['first_name'] != '') {
                        $name .= $cart['first_name'];
                    }

                    // if there is a last name, then add it to the name
                    if ($cart['last_name'] != '') {
                        // if the name is not blank, then add space
                        if ($name != '') {
                            $name .= ' ';
                        }

                        $name .= $cart['last_name'];
                    }
                }

                // if the name is blank, then set it to placeholder
                if ($name == '') {
                    $name = '[' . lang('Visitor') . ']';
                }


                // Amber tile, not the card accent. Orders and carts
                // sit side by side now, and two lists of identically
                // green rows read as one list split down the middle.
                // The colour is the difference between what sold and
                // what did not, so it carries the distinction.
                $output_cart_rows .= pg_widget_row(array(
                    'href'  => $output_link_url,
                    'color' => '#f59e0b',
                    'badge' => '<i class="bi bi-cart"></i>',
                    'name'  => h($name),
                    'aside' => $total,
                    'meta'  => h($cart['reference_code'])
                        . ' &middot; ' . get_relative_time(array('timestamp' => $cart['timestamp'])),
                ));
            }
        } else {
            $output_cart_rows = pg_widget_empty('bi-basket', lang('No open shopping carts.'));
        }

        // Orders per day for the last eight -- the figure the
        // activity summary used to carry. Same status filter the
        // list below uses, so the headline and the rows cannot
        // disagree about what counts as an order.
        $output_headline = pg_widget_headline(array(
            'id' => 'w8_spark',
            'rgb' => '5,150,105',
            'unit' => lang('orders today'),
            'series' => pg_activity_daily('orders', 'orders.order_date', " AND (orders.status != 'incomplete')"),
        ));

        // Orders and carts side by side rather than behind tabs. They
        // are read together - an abandoned cart is only interesting
        // next to what did convert - and a tab hides half the card
        // behind a click that most operators never make. The fixed
        // 240px panes are gone with them: each half now fills the
        // card, so the widget matches every other one on the grid.
        $output_data = '
            <div class="card-body p-0 pg-split">
                <div class="pg-split-half">
                    ' . $output_headline . '
                    <div class="pg-list">' . $output_order_rows . '</div>
                </div>
                <div class="pg-split-half">
                    ' . pg_widget_row_heading(lang('Carts')) . '
                    <div class="pg-list">' . $output_cart_rows . '</div>
                </div>
            </div>';

        //return success json output
        $response = array(
            'status' => 'success',
            'message' => 'Action Success',
            'data' => $output_data,
        );
        return $response;


    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Access denied'
        );
        return $response;
    }
}

/**
 * Whose order it is, as the dashboard names it: the account's username, else
 * the contact's name, else "[Visitor]". A counter sale's account is the
 * cashier, so its buyer is the contact, or a walk-in customer. Pure.
 *
 * @param array $order username, first_name, last_name, company, type
 * @return string plain text
 */
function pg_dashboard_order_who(array $order)
{
    $counter_sale = ((string) ($order['type'] ?? '') === 'local');

    if (!$counter_sale && ((string) ($order['username'] ?? '') !== '')) {
        return (string) $order['username'];
    }

    $name = trim(($order['first_name'] ?? '') . ' ' . ($order['last_name'] ?? ''));

    if ($name !== '') {
        return $name;
    }

    if ($counter_sale) {
        return (trim((string) ($order['company'] ?? '')) !== '') ? trim((string) $order['company']) : lang('Walk-in customer');
    }

    return '[' . lang('Visitor') . ']';
}

/**
 * The latest orders past the cart, newest first, each with the name to show
 * (pg_dashboard_order_who()) and whether a
 * tracking number was recorded for it. Shared by this card and the new
 * dashboard's Orders card.
 *
 * @param int $limit
 * @return array[] id, order_number, status, total (minor units of the
 *                 order's own currency), charged_currency, timestamp,
 *                 name, shipped
 */
function pg_dashboard_recent_orders($limit)
{
    $orders = array();
    $query = "SELECT
            orders.id ,
            orders.order_number,
            orders.status,
            user.user_username as username,
            contacts.first_name,
            contacts.last_name,
            contacts.company,
            " . (pg_schema_has('orders', 'type') ? 'orders.type' : "''") . " AS type,
            orders.tracking_code,
            orders.total,
            orders.order_date as timestamp" . (pg_order_charged_ready() ? ', orders.charged_currency' : '') . "
        FROM orders
        LEFT JOIN user ON orders.user_id = user.user_id
        LEFT JOIN contacts ON orders.contact_id = contacts.id" . pg_contact_since_sql('orders', null) . "
        WHERE orders.status != 'incomplete'
        ORDER BY orders.order_date DESC
        LIMIT ?";
    $result = db_q($query, array((int) $limit)) or output_error('Query failed.');

    // loop through the result in order to prepare array of items
    while ($row = mysqli_fetch_assoc($result)) {
        $orders[] = $row;
    }

    // Shipped as the orders list's Shipping column says it.
    $sent = array();
    $part = array();

    if ($orders && (ECOMMERCE_SHIPPING == true)) {
        $sent = array_flip(array_map('intval', (array) db_values("SELECT orders.id FROM orders
            WHERE (orders.id IN (" . implode(',', array_map('intval', array_column($orders, 'id'))) . "))
                AND " . pg_order_list_quick_sql('sent', date('Y-m-d'), false, pg_shipment_rows_ready()))));
        $part = array_flip(pg_orders_part_shipped(array_diff(array_map('intval', array_column($orders, 'id')), array_keys($sent))));
    }

    foreach ($orders as $index => $order) {
        $name = pg_dashboard_order_who($order);

        $orders[$index]['name'] = $name;
        $orders[$index]['shipped'] = isset($sent[(int) $order['id']]);
        $orders[$index]['part_shipped'] = isset($part[(int) $order['id']]);
    }

    return $orders;
}
