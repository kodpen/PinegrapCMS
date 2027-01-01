<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the stock of an order cancelled by a change: the two switches
 * of the order screen's Cancel window (pg_order_cancel_stock_switches()) as
 * the fields restock and restock_sent, starting as the window starts them.
 * The units that are back already are not offered and not put back again
 * (pg_order_cancel_stock_offer()).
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
 * The fields of an order's cancellation and what the Cancel window calls
 * their switches. Pure.
 *
 * @return array field => key of pg_order_cancel_stock_offer()
 */
function ws_order_restock_fields()
{
    return array('restock' => 'here', 'restock_sent' => 'sent');
}

/**
 * The units a cancel of the order can put back.
 *
 * @param int    $order_id
 * @param string $status   orders.status
 * @return array here, sent; both 0 for an order a cancel does not reach
 */
function ws_order_restock_offer($order_id, $status)
{
    if (in_array((string) $status, array('', 'cancelled', 'incomplete'), true)) {
        return array('here' => 0, 'sent' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');

    return pg_order_cancel_stock_offer((int) $order_id);
}

/**
 * A cancellation's fields as they are stored: each switch the window would
 * draw named, as it starts there where the proposal leaves it out; one with
 * no unit behind it left out.
 *
 * @param int     $order_id
 * @param array[] $list     name, from, to
 * @return array[]
 */
function ws_order_restock_fill($order_id, $list)
{
    if ((string) (array_column((array) $list, 'to', 'name')['status'] ?? '') !== 'cancelled') {
        return $list;
    }

    return ws_order_restock_filled($list, ws_order_restock_offer($order_id, (string) db_value("SELECT status FROM orders WHERE id = '" . (int) $order_id . "'")));
}

/**
 * ws_order_restock_fill() without its read. Pure.
 *
 * @param array[] $list
 * @param array   $offer here, sent (units)
 * @return array[]
 */
function ws_order_restock_filled($list, $offer)
{
    foreach (ws_order_restock_fields() as $name => $part) {
        $named = in_array($name, array_column((array) $list, 'name'), true);

        if ((int) $offer[$part] <= 0) {
            $list = array_values(array_filter((array) $list, function ($item) use ($name) {
                return $item['name'] !== $name;
            }));
        } elseif (!$named) {
            $list[] = array('name' => $name, 'from' => null, 'to' => ($part === 'here'));
        }
    }

    return $list;
}

/**
 * A change's fields where nobody reads a card: without the switches the fill
 * named, unless the change was written with them. The cancel then does what
 * it does where nobody is asked. Pure.
 *
 * @param array[] $list    name, from, to
 * @param array   $written the fields as the change was written, name => value
 * @return array[]
 */
function ws_order_restock_unasked($list, $written)
{
    return array_values(array_filter((array) $list, function ($item) use ($written) {
        return !isset(ws_order_restock_fields()[$item['name']]) || array_key_exists($item['name'], (array) $written);
    }));
}

/**
 * The arguments of process_order_cancellation() a change's fields say. Pure.
 *
 * @param array $values field => value
 * @return array here (null while nobody was asked), sent
 */
function ws_order_restock_asked($values)
{
    return array(
        'here' => array_key_exists('restock', $values) ? (bool) $values['restock'] : null,
        'sent' => !empty($values['restock_sent']),
    );
}

/**
 * What a cancel does to the stock, in the Cancel window's words. Pure but
 * for lang().
 *
 * @param array $offer  here, sent (units)
 * @param bool  $local  a counter sale
 * @param array $values field => value
 * @return string '' when there is no unit to put back
 */
function ws_order_restock_words($offer, $local, $values)
{
    $asked = ws_order_restock_asked($values);
    $out = array();

    foreach (pg_order_cancel_stock_switches($offer, $local) as $switch) {
        $here = ($switch['name'] === 'put_stock_back');

        if ($here && ($asked['here'] !== false)) {
            $out = array_merge($out, array_map('lang', $switch['lines']));
        } elseif ($here) {
            $out[] = lang(array('string' => 'Not put back to the stock, units that have not left: {var:1}.', 'vars' => array($switch['units'])));
        } elseif ($asked['sent']) {
            $out[] = lang(array('string' => 'Put back to the stock, units that were sent: {var:1}. Leave it so only when the goods came back.', 'vars' => array($switch['units'])));
        } else {
            $out[] = lang(array('string' => 'Not put back to the stock, units that were sent: {var:1}.', 'vars' => array($switch['units'])));
        }
    }

    return implode(' ', $out);
}

/**
 * ws_order_restock_words() of a stored order, after what the Cancel window
 * says of a parcel closed for pickup (pg_order_cancel_pickup_line()).
 *
 * @param int   $order_id
 * @param array $values
 * @return string
 */
function ws_order_restock_warning($order_id, $values)
{
    $order = db_item("SELECT status, type FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order) || in_array((string) $order['status'], array('', 'cancelled', 'incomplete'), true)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_stock.php');

    $offer = ws_order_restock_offer($order_id, (string) $order['status']);

    $pickup = pg_order_cancel_pickup_line($order_id, ($offer['here'] > 0) && (ws_order_restock_asked($values)['here'] !== false));

    return trim((($pickup === null) ? '' : lang($pickup)) . ' ' . ws_order_restock_words($offer, (string) $order['type'] === 'local', $values));
}
