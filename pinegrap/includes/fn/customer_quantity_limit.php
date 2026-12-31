<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's maximum quantity that counts the customer's earlier orders
 * (products.maximum_quantity_scope 1), for all time or over the last days
 * (products.maximum_quantity_days). pg_customer_quantity_left() says how many
 * the customer may still take; the cart (check_quantity()), the checkout's
 * submit and POST /orders ask it here. Scope 0 is the maximum of one order
 * line, which check_quantity() alone holds.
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
 * Whether the products table has the two columns (2026.11.0).
 *
 * @return bool
 */
function pg_customer_quantity_ready()
{
    return pg_schema_has('products', 'maximum_quantity_scope') && pg_schema_has('products', 'maximum_quantity_days');
}

/**
 * How many of a product one customer may still take, and the sentence that
 * says it. A caller shows the figure left only when 'told' is true; the
 * sentence already keeps to that. Pure.
 *
 * @param array $product  maximum_quantity, maximum_quantity_scope,
 *                        maximum_quantity_days, name (as shown, plain text)
 * @param int   $taken    pieces in the customer's earlier orders
 * @param bool  $may_tell whether the reader is told how many are left
 * @return array limited (bool: false when the product has no such limit),
 *               left (int, null when not limited), told (bool), sentence
 *               (plain text, '' when not limited)
 */
function pg_customer_quantity_left(array $product, $taken, $may_tell)
{
    $maximum = (int) ($product['maximum_quantity'] ?? 0);

    if (((int) ($product['maximum_quantity_scope'] ?? 0) !== 1) || ($maximum <= 0)) {
        return array('limited' => false, 'left' => null, 'told' => false, 'sentence' => '');
    }

    $days = max(0, (int) ($product['maximum_quantity_days'] ?? 0));
    $left = max(0, $maximum - max(0, (int) $taken));
    $vars = array(pg_format_number($maximum, 0), (string) pg_tr_data_text((string) ($product['name'] ?? '')), pg_format_number($days, 0));

    if ($days === 0) {
        $sentence = lang(array('string' => 'At most {var:1} of {var:2} for one customer, earlier orders included.', 'vars' => array($vars[0], $vars[1])));
    } elseif ($days === 1) {
        $sentence = lang(array('string' => 'At most {var:1} of {var:2} for one customer in 24 hours, earlier orders included.', 'vars' => array($vars[0], $vars[1])));
    } else {
        $sentence = lang(array('string' => 'At most {var:1} of {var:2} for one customer in {var:3} days, earlier orders included.', 'vars' => $vars));
    }

    if ($may_tell) {
        $sentence .= ' ' . (($left > 0)
            ? lang(array('string' => '{var:1} can still be ordered.', 'vars' => array(pg_format_number($left, 0))))
            : lang('No more can be ordered now.'));
    }

    return array('limited' => true, 'left' => $left, 'told' => (bool) $may_tell, 'sentence' => $sentence);
}

/**
 * What a line counts together with: the lines of one product share one limit,
 * and a dated ticket has one for each date. Pure.
 *
 * @param array $line product_id, calendar_event_id, recurrence_number
 * @return string
 */
function pg_customer_quantity_key(array $line)
{
    $event_id = (int) ($line['calendar_event_id'] ?? 0);

    return (int) $line['product_id'] . ':' . $event_id . ':' . (($event_id > 0) ? (int) ($line['recurrence_number'] ?? 0) : 0);
}

/**
 * The quantity each line of an order keeps when the lines of one product
 * share what is left of it: the earlier line first. A line left with fewer
 * than its product's minimum keeps none. Pure.
 *
 * @param array $lines rows of id, quantity, minimum_quantity and what
 *                     pg_customer_quantity_key() reads, in the order's order
 * @param array $left  key => how many may be taken
 * @return array line id => quantity, only the lines that change
 */
function pg_customer_quantity_fit(array $lines, array $left)
{
    $changed = array();

    foreach ($lines as $line) {
        $key = pg_customer_quantity_key($line);

        if (!isset($left[$key])) {
            continue;
        }

        $quantity = (int) $line['quantity'];
        $keeps = min($quantity, max(0, (int) $left[$key]));

        if (($keeps < $quantity) && ($keeps < (int) ($line['minimum_quantity'] ?? 0))) {
            $keeps = 0;
        }

        $left[$key] -= $keeps;

        if ($keeps !== $quantity) {
            $changed[(int) $line['id']] = $keeps;
        }
    }

    return $changed;
}

/**
 * The named locks a sale holds from its count to the end of the request, so
 * that of two orders one customer places at the same moment the second counts
 * the first: one for the account and one for each address the earlier orders
 * are found by. Sorted, so two requests take them in the same order. Pure.
 *
 * @param int      $user_id 0 for none
 * @param string[] $emails  the account's address and the order's billing address
 * @param int      $contact_id the buyer's contact, 0 for none
 * @return string[]
 */
function pg_customer_quantity_lock_names($user_id, array $emails, $contact_id = 0)
{
    $names = array();

    if ((int) $user_id > 0) {
        $names[] = 'pg_customer_quantity_u' . (int) $user_id;
    }

    if ((int) $contact_id > 0) {
        $names[] = 'pg_customer_quantity_c' . (int) $contact_id;
    }

    foreach ($emails as $email) {
        $email = trim((string) $email);

        if ($email === '') {
            continue;
        }

        $folded = pg_referral_fold_email($email);
        $names[] = 'pg_customer_quantity_' . md5(($folded !== '') ? $folded : mb_strtolower($email, 'UTF-8'));
    }

    $names = array_values(array_unique($names));
    sort($names, SORT_STRING);

    return $names;
}

/**
 * Takes the locks of pg_customer_quantity_lock_names(). They go with the
 * request's connection.
 *
 * @param string[] $names
 * @return bool false when another order held one for longer than ten seconds
 */
function pg_customer_quantity_lock(array $names)
{
    foreach ($names as $name) {
        if ((int) db_value("SELECT GET_LOCK('" . e($name) . "', 10)") !== 1) {
            return false;
        }
    }

    return true;
}

/**
 * The pieces of a product in a customer's placed orders. A cancelled order
 * does not count, and neither does a piece that came back or was refunded on
 * a return. A line an offer gave is not the customer's own, and goods sent
 * again are the pieces of the first order.
 *
 * @param string $customer_sql pg_offer_customer_orders_sql(), '' for nobody
 *                             in particular, who has no earlier order
 * @param array  $line         what pg_customer_quantity_key() reads
 * @param int    $days         0 for all time
 * @param int    $order_id     the order being placed, which does not count itself
 * @return int
 */
function pg_customer_quantity_taken($customer_sql, array $line, $days, $order_id = 0)
{
    if ((string) $customer_sql === '') {
        return 0;
    }

    $event_id = (int) ($line['calendar_event_id'] ?? 0);
    $returned = '0';

    if (pg_schema_has('order_returns', 'received_at') && pg_schema_has('order_return_items', 'quantity')) {
        $returned = "COALESCE((SELECT SUM(order_return_items.quantity)
            FROM order_return_items
            INNER JOIN order_returns ON order_returns.id = order_return_items.return_id
            WHERE (order_return_items.order_item_id = order_items.id)
                AND ((order_returns.received_at > 0) OR (order_returns.refunded_at > 0))
                AND (order_returns.status NOT IN ('rejected', 'given_back'))), 0)";
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    return (int) db_value("SELECT SUM(GREATEST(0, CAST(order_items.quantity AS SIGNED) - CAST(" . $returned . " AS SIGNED)))
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        WHERE (order_items.product_id = '" . (int) $line['product_id'] . "')
            AND (orders.status IN ('complete', 'exported'))
            AND (orders.id != '" . (int) $order_id . "')
            AND (order_items.added_by_offer = 0)" . pg_order_item_active_sql() . pg_order_gave_sql()
            . (($event_id > 0) ? " AND (order_items.calendar_event_id = '" . $event_id . "') AND (order_items.recurrence_number = '" . (int) ($line['recurrence_number'] ?? 0) . "')" : '')
            . (((int) $days > 0) ? " AND (orders.order_date >= '" . (time() - ((int) $days * 86400)) . "')" : '') . "
            AND " . $customer_sql);
}

/**
 * The lines of an order whose product counts the customer's earlier orders,
 * without the ones an offer placed.
 *
 * @param int $order_id
 * @return array
 */
function pg_customer_quantity_lines($order_id)
{
    if (((int) $order_id <= 0) || !pg_customer_quantity_ready()) {
        return array();
    }

    return (array) db_items("SELECT
            order_items.id,
            order_items.product_id,
            order_items.quantity,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            order_items.ship_to_id,
            ship_tos.complete AS ship_to_complete,
            products.minimum_quantity,
            products.maximum_quantity,
            products.maximum_quantity_scope,
            products.maximum_quantity_days,
            IF(products.short_description != '', products.short_description, products.name) AS name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql() . "
            AND (order_items.added_by_offer = 0)
            AND (products.maximum_quantity_scope = 1)
            AND (products.maximum_quantity > 0)
        ORDER BY order_items.id ASC");
}

/**
 * Whether the shopper reads how many are left: a signed-in account whose
 * address is proven does, anybody else reads the shop's own rule.
 *
 * @return bool
 */
function pg_customer_quantity_may_tell()
{
    $user_id = pg_buyer()['id'];

    return ($user_id > 0)
        && (pg_proven_email_address($user_id, (string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'")) !== '');
}

/**
 * pg_customer_quantity_left() for each product (and date) of an order's lines.
 *
 * @param array  $lines        pg_customer_quantity_lines()
 * @param string $customer_sql
 * @param int    $order_id
 * @param bool   $may_tell
 * @return array key => the answer
 */
function pg_customer_quantity_answers(array $lines, $customer_sql, $order_id, $may_tell)
{
    $answers = array();

    foreach ($lines as $line) {
        $key = pg_customer_quantity_key($line);

        if (!isset($answers[$key])) {
            $answers[$key] = pg_customer_quantity_left($line, pg_customer_quantity_taken($customer_sql, $line, $line['maximum_quantity_days'], $order_id), $may_tell);
        }
    }

    return $answers;
}

/**
 * Keeps the lines of the shopper's cart at what the customer may still take
 * (check_quantity()): a line above it is lowered, one with nothing left goes.
 * A guest and an account without a proven address are held here to the
 * product's maximum alone; the submit counts the orders.
 *
 * @param object $liveform
 * @return void
 */
function pg_customer_quantity_hold_cart($liveform)
{
    $order_id = (int) ($_SESSION['ecommerce']['order_id'] ?? 0);
    $lines = pg_customer_quantity_lines($order_id);

    if (!$lines) {
        return;
    }

    $may_tell = pg_customer_quantity_may_tell();
    $answers = pg_customer_quantity_answers($lines, $may_tell ? pg_offer_current_customer_orders_sql() : '', $order_id, $may_tell);
    $left = array();

    foreach ($answers as $key => $answer) {
        $left[$key] = $answer['left'];
    }

    $changed = pg_customer_quantity_fit($lines, $left);
    $told = array();

    foreach ($lines as $line) {
        if (!isset($changed[(int) $line['id']])) {
            continue;
        }

        $quantity = $changed[(int) $line['id']];
        $told[pg_customer_quantity_key($line)] = true;

        if ($quantity === 0) {
            remove_order_item($line['id']);
            continue;
        }

        db("UPDATE order_items SET quantity = '" . $quantity . "' WHERE id = '" . (int) $line['id'] . "'");
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_form_uploads.php');
        pg_pfu_quantity_lowered($line['id'], $line['quantity'], $quantity);

        if ($line['ship_to_id'] && ($line['ship_to_complete'] == 1)) {
            require_once(PG_FUNCTIONS_DIR . '/shipping.php');
            update_shipping_cost_for_ship_to($line['ship_to_id']);
        }
    }

    foreach (array_keys($told) as $key) {
        $liveform->add_notice(h($answers[$key]['sentence'] . ' ' . lang('Your order has been updated.')));
    }
}

/**
 * The check a door that places an order makes before the payment, under the
 * locks of the customer: whether the lines are within what the customer may
 * still take. The locks stay until the request ends.
 *
 * @param array  $lines        rows as pg_customer_quantity_lines() gives them
 * @param string $customer_sql the customer's orders, '' for nobody in particular
 * @param array  $locks        pg_customer_quantity_lock_names()
 * @param int    $order_id     the order itself, 0 when it is not written yet
 * @param bool   $may_tell
 * @return array state ('ok', 'over' or 'busy') and over: the answers of
 *               pg_customer_quantity_left() the lines go past
 */
function pg_customer_quantity_check(array $lines, $customer_sql, array $locks, $order_id, $may_tell)
{
    if (!$lines) {
        return array('state' => 'ok', 'over' => array());
    }

    if (!pg_customer_quantity_lock($locks)) {
        return array('state' => 'busy', 'over' => array());
    }

    $wanted = array();

    foreach ($lines as $line) {
        $key = pg_customer_quantity_key($line);
        $wanted[$key] = ($wanted[$key] ?? 0) + (int) $line['quantity'];
    }

    $over = array();

    foreach (pg_customer_quantity_answers($lines, $customer_sql, $order_id, $may_tell) as $key => $answer) {
        if ($answer['limited'] && ($wanted[$key] > $answer['left'])) {
            $over[] = $answer;
        }
    }

    return array('state' => $over ? 'over' : 'ok', 'over' => $over);
}

/**
 * pg_customer_quantity_check() for the order the shopper submits, once its
 * billing address is written to it.
 *
 * @param int $order_id
 * @return array
 */
function pg_customer_quantity_check_order($order_id)
{
    $lines = pg_customer_quantity_lines($order_id);

    if (!$lines) {
        return array('state' => 'ok', 'over' => array());
    }

    $user_id = pg_buyer()['id'];
    $emails = array((string) db_value("SELECT billing_email_address FROM orders WHERE id = '" . (int) $order_id . "'"));
    $contact_id = 0;

    if ($user_id > 0) {
        $emails[] = (string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'");
        $contact_id = (int) db_value("SELECT user_contact FROM user WHERE user_id = '" . $user_id . "'");
    }

    return pg_customer_quantity_check($lines, pg_offer_current_customer_orders_sql(), pg_customer_quantity_lock_names($user_id, $emails, $contact_id), $order_id, pg_customer_quantity_may_tell());
}

/**
 * The orders of a contact a sale is made to, and the locks that go with them:
 * the orders of the contact's account, else of its address, and its own
 * counter sales, which carry the contact whether it has an account or not.
 *
 * @param int $contact_id 0 for nobody in particular
 * @return array sql, locks
 */
function pg_customer_quantity_contact($contact_id)
{
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return array('sql' => '', 'locks' => array());
    }

    $account = db_item("SELECT user_id, user_email FROM user WHERE user_contact = '" . $contact_id . "' ORDER BY user_id ASC LIMIT 1");
    $user_id = $account ? (int) $account['user_id'] : 0;
    $email = $account ? (string) $account['user_email'] : (string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "'");
    $orders = pg_offer_customer_orders_sql($user_id, $email, $contact_id);
    $own = "((orders.type = 'local') AND (orders.contact_id = '" . $contact_id . "')" . pg_contact_since_sql('orders', $contact_id) . ")";

    return array(
        'sql'   => ($orders === '') ? $own : "(" . $own . " OR " . $orders . ")",
        'locks' => pg_customer_quantity_lock_names($user_id, array($email), $contact_id),
    );
}

/**
 * What of an order goes past the maximum for the customer it is sold to, for
 * staff, who may go past it. They are told how many are left.
 *
 * @param int $order_id
 * @param int $contact_id the buyer's, 0 for nobody in particular
 * @return array text (plain, '' within it), key (what this warning is of)
 */
function pg_customer_quantity_staff($order_id, $contact_id)
{
    $none = array('text' => '', 'key' => '');
    $lines = pg_customer_quantity_lines($order_id);

    if (!$lines) {
        return $none;
    }

    $buyer = pg_customer_quantity_contact($contact_id);
    $check = pg_customer_quantity_check($lines, $buyer['sql'], array(), $order_id, true);

    if ($check['state'] !== 'over') {
        return $none;
    }

    $text = implode(' ', array_column($check['over'], 'sentence'));

    return array('text' => $text, 'key' => md5((int) $contact_id . '|' . $text . '|' . json_encode(array_column($lines, 'quantity', 'id'))));
}

/**
 * Writes on an order's history that it went past a product's maximum for one
 * customer, and who completed it so.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @param string     $text the sentences, '' writes nothing
 * @return bool
 */
function pg_customer_quantity_passed_log($order_id, $order_number, $text)
{
    return ((string) $text !== '')
        && pg_audit('update', 'order', (int) $order_id, array('past_maximum_quantity' => null), array('past_maximum_quantity' => (string) $text), (string) $order_number);
}

/**
 * An order the site took although it goes past a product's maximum for its
 * customer: another order of theirs was placed while this one was being paid
 * for. The order stands; staff get one bell line, and its history names the
 * product.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return bool whether it went past
 */
function pg_customer_quantity_paid_notify($order_id, $order_number)
{
    $lines = pg_customer_quantity_lines($order_id);

    if (!$lines) {
        return false;
    }

    $order = db_item("SELECT orders.user_id, orders.billing_email_address, user.user_email, user.user_contact
        FROM orders
        LEFT JOIN user ON user.user_id = orders.user_id
        WHERE orders.id = '" . (int) $order_id . "'");

    if (!$order) {
        return false;
    }

    $user_id = (int) $order['user_id'];
    $customer = pg_offer_customer_orders_sql($user_id, (string) (($user_id > 0) ? $order['user_email'] : $order['billing_email_address']), (int) $order['user_contact']);
    // Its sentences go on the order's history, which staff read.
    $check = pg_staff_lang(function () use ($lines, $customer, $order_id) {
        return pg_customer_quantity_check($lines, $customer, array(), $order_id, true);
    });

    if ($check['state'] !== 'over') {
        return false;
    }

    pg_customer_quantity_passed_log($order_id, $order_number, implode(' ', array_column($check['over'], 'sentence')));
    create_notification(array(
        'action'   => 'customer_quantity',
        'type'     => 'warning',
        'title'    => (string) $order_number,
        'order_id' => (int) $order_id,
        'user'     => 'system',
    ));

    return true;
}
