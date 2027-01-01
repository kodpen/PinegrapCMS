<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stock of an order that is cancelled: the units that have not left the
 * shop go back, those that left (pg_units_to_send()) stay out unless
 * the caller asks for them too. One count for the order screen's cancel box
 * and every path without a box: the customer, the orders list, the API, the
 * Workspace and the cancels of the software itself.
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
 * The units of each order line that a cancel counts as sent. A counter sale
 * was handed over as it was paid, but who cancels one expects the goods back
 * at the counter: none is sent. A line nobody recorded anything of counts as
 * still here. Pure.
 *
 * @param array $units pg_units_to_send() of the order
 * @param bool  $local a counter sale (orders.type = 'local')
 * @return array line id => units of the line, lines with none left out
 */
function pg_order_cancel_stock_sent(array $units, $local)
{
    $sent = array();

    foreach ($units as $line_id => $line) {
        if (!$local && $line['known'] && ($line['sent'] > 0)) {
            $sent[(int) $line_id] = (int) $line['sent'];
        }
    }

    return $sent;
}

/**
 * pg_order_cancel_stock_sent() of a stored order.
 *
 * @param int $order_id
 * @return array line id => units of the line
 */
function pg_order_cancel_stock_sent_of($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $order_id = (int) $order_id;
    $units = pg_orders_units_to_send(array($order_id));

    return pg_order_cancel_stock_sent(
        $units[$order_id] ?? array(),
        (string) db_value("SELECT type FROM orders WHERE id = '" . $order_id . "'") === 'local');
}

/**
 * What a cancel may put back, row by row: the units still here and those
 * that left with the sent units of their line. Pure.
 *
 * @param array $rows pg_orders_stock_put_back_rows() of the order
 * @param array $sent pg_order_cancel_stock_sent()
 * @return array here, sent (units)
 */
function pg_order_cancel_stock_split(array $rows, array $sent)
{
    $split = array('here' => 0, 'sent' => 0);

    foreach ($rows as $row) {
        if ((string) ($row['inventory'] ?? '') !== '1') {
            continue;
        }

        $parts = pg_stock_put_back_parts(pg_stock_taken_put_back($row['stock_taken'], $row['asked']), $row['each'], $sent[$row['item']] ?? 0, $row['settled'], $row['loose'] ?? 0);
        $split['here'] += $parts['here'];
        $split['sent'] += $parts['sent'];
    }

    return $split;
}

/**
 * pg_order_cancel_stock_split() of a stored order: what the cancel box asks.
 *
 * @param int $order_id
 * @return array here, sent (units)
 */
function pg_order_cancel_stock_offer($order_id)
{
    $rows = pg_orders_stock_put_back_rows(array((int) $order_id));

    return pg_order_cancel_stock_split($rows[(int) $order_id] ?? array(), pg_order_cancel_stock_sent_of($order_id));
}

/**
 * What who cancels an order reads of a parcel closed for its customer to
 * fetch: nothing says whether it was fetched, and what is in it counts as
 * units that have not left.
 *
 * @param int  $order_id
 * @param bool $back whether the units that have not left go back to the stock
 * @return array|null a lang() argument, null when no parcel is closed
 */
function pg_order_cancel_pickup_line($order_id, $back)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_parcels.php');

    if (!pg_pack_order_pickup_closed($order_id)) {
        return null;
    }

    return array('string' => $back
        ? 'A parcel of this order was closed for pickup. What is in it goes back to the stock.'
        : 'A parcel of this order was closed for pickup.');
}

/**
 * Put back what the cancel of an order gives, the write of
 * pg_order_cancel_stock_offer().
 *
 * @param int       $order_id
 * @param bool|null $here     the units that have not left: null (nobody was
 *                            asked) and true put them back, false does not
 * @param bool      $sent     the units that left too
 * @param string    $source   the writer, for pg_product_stock_changed()
 * @return int the units put back
 */
function pg_order_cancel_stock_back($order_id, $here, $sent, $source)
{
    $parts = array('here' => ($here === null) || (bool) $here, 'sent' => (bool) $sent);

    return in_array(true, $parts, true)
        ? (int) pg_order_stock_put_back($order_id, $source, '', pg_order_cancel_stock_sent_of($order_id), $parts)
        : 0;
}
