<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A recipient whose address and shipping method are already chosen: whether
 * they still hold for its lines when one comes back to it or the shopper goes
 * on to the checkout or to the payment, and what the shopper is told when they
 * do not. Used by cart_action.php, shopping_cart.php and submit_order.php.
 * Loaded by its callers.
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
 * What the shopper is told when a line came back to a recipient that cannot
 * be shipped as chosen.
 *
 * @param bool   $deliverable whether the product may go to the address at all
 * @param string $product     the line's name, plain text
 * @return string HTML
 */
function pg_cart_restored_shipping_text($deliverable, $product)
{
    if (!$deliverable) {
        return lang(array('string' => 'Sorry, {var:1} cannot be delivered to its shipping address. Please remove it or change the address.', 'vars' => array(h($product))));
    }

    return lang(array('string' => 'The shipping method you chose cannot be used with {var:1}. Please choose the shipping again.', 'vars' => array(h($product))));
}

/**
 * Checks the address and method of a complete recipient against its lines.
 * Shipping that still holds is charged for the lines there are now, by the
 * zone the method serves now; otherwise the recipient is marked incomplete,
 * which stops the order until the shopper has been through its shipping again
 * (submit_order.php).
 *
 * @param array $ship_to     the recipient's id, address_1, state, zip_code,
 *                           country, arrival_date and shipping_method_id
 * @param array $product_ids the products that must be allowed at the address
 * @param bool  $change      false to look only: nothing is charged or marked
 * @return string '' when the shipping holds, 'destination' or 'method'
 */
function pg_cart_shipping_problem($ship_to, $product_ids, $change = true)
{
    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $problem = '';

    foreach ($product_ids as $product_id) {
        if (!validate_product_for_destination($product_id, $ship_to['country'], $ship_to['state'])) {
            $problem = 'destination';
            break;
        }
    }

    if ($problem === '') {
        $check = check_shipping_method(array(
            'shipping_method_id' => $ship_to['shipping_method_id'],
            'ship_to_id' => $ship_to['id'],
            'address_1' => $ship_to['address_1'],
            'state' => $ship_to['state'],
            'zip_code' => $ship_to['zip_code'],
            'country' => $ship_to['country'],
            'arrival_date' => $ship_to['arrival_date']));

        if ($check['status'] === 'success') {
            if (!$change) {
                return '';
            }

            db("UPDATE ship_tos SET zone_id = '" . (int) ($check['zone']['id'] ?? 0) . "' WHERE id = '" . (int) $ship_to['id'] . "'");
            update_shipping_cost_for_ship_to($ship_to['id']);

            return '';
        }

        $problem = 'method';
    }

    if ($change) {
        db("UPDATE ship_tos SET complete = 0 WHERE id = '" . (int) $ship_to['id'] . "'");
    }

    return $problem;
}

/**
 * Checks a complete recipient again after a line came back to it.
 *
 * @param int    $ship_to_id
 * @param int    $product_id   the product that came back
 * @param string $product_name
 * @return string HTML of the message for the shopper, '' when the shipping holds
 */
function pg_cart_restored_shipping_check($ship_to_id, $product_id, $product_name)
{
    $ship_to = db_item(
        "SELECT id, address_1, state, zip_code, country, arrival_date, shipping_method_id, complete
        FROM ship_tos
        WHERE id = '" . (int) $ship_to_id . "'");

    if (!$ship_to || ($ship_to['complete'] != 1)) {
        return '';
    }

    $problem = pg_cart_shipping_problem($ship_to, array($product_id));

    return ($problem === '') ? '' : pg_cart_restored_shipping_text($problem !== 'destination', $product_name);
}

/**
 * Whether the arrival date a recipient asked for is still one the shop
 * offers, for the same day (pg_arrival_dates_offered_sql()). The shipping
 * method's own check does not look at the arrival date's row.
 *
 * @param array $ship_to the recipient's arrival_date and arrival_date_id
 * @return bool true as well when no day was asked for
 */
function pg_cart_arrival_date_offered($ship_to)
{
    $day = (string) $ship_to['arrival_date'];

    if (((int) $ship_to['arrival_date_id'] <= 0) || ($day === '') || ($day === '0000-00-00')) {
        return true;
    }

    $offered = db_item(
        "SELECT custom, arrival_date, custom_maximum_arrival_date
        FROM arrival_dates
        WHERE (id = '" . (int) $ship_to['arrival_date_id'] . "') AND " . pg_arrival_dates_offered_sql(defined('ECOMMERCE_END_OF_DAY_TIME') ? ECOMMERCE_END_OF_DAY_TIME : ''));

    if (!$offered) {
        return false;
    }

    // The buyer typed the day: any up to the latest one the shop takes.
    if ($offered['custom']) {
        $latest = (string) $offered['custom_maximum_arrival_date'];

        return ($latest === '') || ($latest === '0000-00-00') || ($day <= $latest);
    }

    return $day === (string) $offered['arrival_date'];
}

/**
 * Checks every complete recipient of the cart again on the way to the
 * checkout, from the classic cart (shopping_cart.php) and the designed one
 * (cart_action.php), and before the payment (pg_order_preview_shipping_check()): a line added
 * since, a day that closed or a method switched off since, may leave the
 * chosen shipping unusable. A recipient that fails is asked for its shipping
 * again; the others stay as they are.
 *
 * @param int  $order_id
 * @param bool $change   false to look only: nothing is charged or marked
 * @return array recipient id => what no longer holds, for
 *               pg_cart_shipping_change_text(): problem ('destination',
 *               'arrival_date', 'day', 'method' or 'rate'), day, day_name,
 *               method, product, and ship_to_name when the cart has several
 */
function pg_cart_checkout_shipping_check($order_id, $change = true)
{
    $ship_tos = (array) db_items(
        "SELECT id, ship_to_name, address_1, state, zip_code, country, arrival_date, arrival_date_id, shipping_method_id, complete
        FROM ship_tos
        WHERE (order_id = '" . (int) $order_id . "')" . pg_ship_to_active_sql() . "
        ORDER BY id");

    $changes = array();

    foreach ($ship_tos as $ship_to) {
        if ($ship_to['complete'] != 1) {
            continue;
        }

        $product_ids = (array) db_values(
            "SELECT DISTINCT order_items.product_id
            FROM order_items
            WHERE order_items.ship_to_id = '" . (int) $ship_to['id'] . "'" . pg_order_item_active_sql('order_items'));

        if (pg_cart_arrival_date_offered($ship_to)) {
            $problem = pg_cart_shipping_problem($ship_to, $product_ids, $change);
        } else {
            $problem = 'arrival_date';

            if ($change) {
                db("UPDATE ship_tos SET complete = 0 WHERE id = '" . (int) $ship_to['id'] . "'");
            }
        }

        // A live rate that cannot be had now marks the recipient incomplete
        // while it is priced.
        if ($change && ($problem === '') && ((string) db_value("SELECT complete FROM ship_tos WHERE id = '" . (int) $ship_to['id'] . "'") === '0')) {
            $problem = 'rate';
        }

        if ($problem !== '') {
            $changes[(int) $ship_to['id']] = pg_cart_shipping_change($ship_to, $problem, $product_ids)
                + array('ship_to_name' => (count($ship_tos) > 1) ? (string) $ship_to['ship_to_name'] : '');
        }
    }

    return $changes;
}

/**
 * The names pg_cart_shipping_change_text() tells the shopper: the product
 * that cannot go to the address, the method, and the day, when the method
 * still serves the address on another one.
 *
 * @param array  $ship_to     the recipient as pg_cart_checkout_shipping_check() reads it
 * @param string $problem
 * @param array  $product_ids the products sent to it
 * @return array problem, day, day_name, method, product
 */
function pg_cart_shipping_change($ship_to, $problem, $product_ids)
{
    $change = array('problem' => $problem, 'day' => '', 'day_name' => '', 'method' => '', 'product' => '');

    if ($problem === 'arrival_date') {
        $change['day'] = (string) $ship_to['arrival_date'];
    }

    if ($problem === 'destination') {
        foreach ($product_ids as $product_id) {
            if (!validate_product_for_destination($product_id, $ship_to['country'], $ship_to['state'])) {
                $item = (array) db_item(
                    "SELECT order_items.product_name, products.short_description
                    FROM order_items
                    LEFT JOIN products ON products.id = order_items.product_id
                    WHERE (order_items.ship_to_id = '" . (int) $ship_to['id'] . "') AND (order_items.product_id = '" . (int) $product_id . "')
                    LIMIT 1");
                $change['product'] = (trim((string) ($item['short_description'] ?? '')) !== '') ? (string) $item['short_description'] : (string) ($item['product_name'] ?? '');
                break;
            }
        }
    }

    if ($problem === 'method') {
        $change['method'] = (string) db_value("SELECT name FROM shipping_methods WHERE id = '" . (int) $ship_to['shipping_method_id'] . "'");

        if (!in_array((string) $ship_to['arrival_date'], array('', '0000-00-00'), true)) {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            $check = check_shipping_method(array('shipping_method_id' => $ship_to['shipping_method_id'], 'ship_to_id' => $ship_to['id'],
                'address_1' => $ship_to['address_1'], 'state' => $ship_to['state'], 'zip_code' => $ship_to['zip_code'],
                'country' => $ship_to['country'], 'arrival_date' => ''));

            if ($check['status'] === 'success') {
                $change['problem'] = 'day';
                $change['day'] = (string) $ship_to['arrival_date'];
            }
        }
    }

    // A day the shop named is told by that name too; one the buyer typed is
    // the date alone.
    if ($change['day'] !== '') {
        $arrival_date = (array) db_item("SELECT name, custom FROM arrival_dates WHERE id = '" . (int) $ship_to['arrival_date_id'] . "'");

        if (empty($arrival_date['custom'])) {
            $change['day_name'] = trim((string) ($arrival_date['name'] ?? ''));
        }
    }

    return $change;
}

/**
 * What the shopper reads when a recipient's shipping no longer holds, in the
 * language of the page.
 *
 * @param array $change     an entry of pg_cart_checkout_shipping_check()
 * @param bool  $at_payment false on the way from the cart to the checkout,
 *                          where no order was refused
 * @return string plain text
 */
function pg_cart_shipping_change_text($change, $at_payment = true)
{
    $day = ($change['day'] === '') ? '' : prepare_form_data_for_output($change['day'], 'date');
    $day_name = ($change['day_name'] === '') ? '' : pg_tr_data_text($change['day_name']);
    $method = pg_tr_data_text($change['method']);

    if (($day_name !== '') && ($day_name !== $day)) {
        $day = $day_name . ' (' . $day . ')';
    }

    if ($change['problem'] === 'destination') {
        $text = lang(array('string' => 'Sorry, {var:1} cannot be delivered to its shipping address. Please remove it or change the address.', 'vars' => array(pg_tr_data_text($change['product']))));
    } elseif ($change['problem'] === 'arrival_date') {
        $text = $at_payment
            ? lang(array('string' => 'Sorry, your order was not placed: the arrival date {var:1} is no longer offered. Please choose your shipping again.', 'vars' => array($day)))
            : lang(array('string' => 'Sorry, the arrival date {var:1} is no longer offered. Please choose your shipping again.', 'vars' => array($day)));
    } elseif ($change['problem'] === 'day') {
        $text = $at_payment
            ? lang(array('string' => 'Sorry, your order was not placed: {var:1} is no longer available for {var:2}. Please choose another arrival date or shipping method.', 'vars' => array($method, $day)))
            : lang(array('string' => 'Sorry, {var:1} is no longer available for {var:2}. Please choose another arrival date or shipping method.', 'vars' => array($method, $day)));
    } elseif ($change['problem'] === 'rate') {
        $text = lang('Sorry, we could not find a shipping method for this recipient because we could not get the real-time rate. Please check that the address is correct.  If it is already correct, then you might try again in a few minutes.');
    } else {
        $text = $at_payment
            ? lang(array('string' => 'Sorry, your order was not placed: the shipping method {var:1} is no longer available. Please choose your shipping again.', 'vars' => array($method)))
            : lang(array('string' => 'Sorry, the shipping method {var:1} is no longer available. Please choose your shipping again.', 'vars' => array($method)));
    }

    return $text . (($change['ship_to_name'] === '') ? '' : ' (' . $change['ship_to_name'] . ')');
}

/**
 * Puts what no longer holds on the shipping step the cart's Checkout opens.
 *
 * @param array $changes          see pg_cart_checkout_shipping_check()
 * @param int   $shipping_page_id the page of that step; an express order page
 *                                takes the shipping of every recipient itself
 */
function pg_cart_checkout_shipping_tell($changes, $shipping_page_id)
{
    if (!$changes) {
        return;
    }

    $texts = array();

    foreach ($changes as $change) {
        $texts[] = h(pg_cart_shipping_change_text($change, false));
    }

    $step_form = new liveform(pg_checkout_page_is_express($shipping_page_id) ? 'express_order' : 'shipping_address_and_arrival');
    $step_form->mark_error('incomplete_ship_tos_error', implode('<br>', $texts));
}

/**
 * Checks the shipping of an order again when Purchase Now is pressed on the
 * order preview, before any payment starts. A payment that was started and is
 * not known yet may have been taken: it is settled at the order as it was
 * shown (pg_payment_earlier()), so nothing is asked again meanwhile
 * (pg_order_preview_unpaid_shipping_check() does it after that).
 *
 * @param int $order_id
 * @return array see pg_cart_checkout_shipping_check()
 */
function pg_order_preview_shipping_check($order_id)
{
    if (!defined('ECOMMERCE_SHIPPING') || !ECOMMERCE_SHIPPING) {
        return array();
    }

    $order = db_item("SELECT status, transaction_id, payment_method FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!$order || ($order['status'] !== 'incomplete') || (pg_payment_earlier_driver($order) !== '')) {
        return array();
    }

    return pg_cart_checkout_shipping_check($order_id);
}

/**
 * Checks the shipping of an order that kept a started payment, once that
 * payment is known to have taken nothing and before a new one starts. Taken,
 * still open or not known, the order goes on as it was shown.
 *
 * Only looked at while the shipping holds: the order was totalled before, so
 * no recipient may be priced anew here.
 *
 * @param array    $order   the orders row before the payment was asked about
 * @param array    $earlier what pg_payment_earlier() answered
 * @param callable $ask     asks about a payment that is left to its own driver
 *                          (Stripe, PayPal), and answers like $earlier
 * @return array earlier (to go on with), changes (see
 *               pg_cart_checkout_shipping_check(); those recipients are
 *               incomplete now)
 */
function pg_order_preview_unpaid_shipping_check($order, $earlier, $ask)
{
    $go_on = array('earlier' => $earlier, 'changes' => array());

    if (!defined('ECOMMERCE_SHIPPING') || !ECOMMERCE_SHIPPING || ($earlier['answer'] !== null) || (pg_payment_earlier_driver($order) === '')) {
        return $go_on;
    }

    $changes = pg_cart_checkout_shipping_check($order['id'], false);

    if (!$changes) {
        return $go_on;
    }

    // Nobody asked yet, so "no answer" does not mean that nothing was paid.
    if (empty($earlier['unpaid'])) {
        $earlier = $ask();

        if (($earlier['answer'] !== null) || empty($earlier['unpaid'])) {
            return array('earlier' => $earlier, 'changes' => array());
        }
    }

    db("UPDATE ship_tos SET complete = 0 WHERE id IN (" . implode(', ', array_map('intval', array_keys($changes))) . ")");

    return array('earlier' => $earlier, 'changes' => $changes);
}
