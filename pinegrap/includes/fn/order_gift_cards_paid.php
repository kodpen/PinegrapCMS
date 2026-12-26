<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The gift cards of an order that waits for its money. The order's completion
 * marks their lines (pg_order_paid_access_line_hold()) and the opening of a
 * paid order makes and mails the cards (pg_order_paid_access_open()). Here:
 * making them, which cards still wait, what the buyer reads meanwhile, and
 * the store sending them from View Order without waiting for the payment.
 *
 * A gift card is money to spend, so no call of an app connected by sign-in
 * makes one: the API routes refuse it first (api_orders_payment_cards_gate())
 * and what still gets here waits for a person of the store.
 *
 * Until it is made a card is no row, no code and no debt.
 *
 * Loaded by includes/fn/order_access_paid.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once __DIR__ . '/order_line_title.php';

/**
 * Whether this request may make no gift card: an app connected by sign-in
 * over MCP, the caller the money tools are closed to. False for the panel,
 * the storefront, the REST API, an application key and a team devices
 * session; includes/mcp/tools.php is loaded only over MCP.
 *
 * @return bool
 */
function pg_order_gift_cards_caller_closed()
{
    return function_exists('pg_mcp_caller_money_closed') && pg_mcp_caller_money_closed();
}

/**
 * Leaves a line of a paid order waiting for a person of the store to send its
 * gift cards.
 *
 * @param array $line pg_order_paid_access_lines()
 * @return bool false when it waited for one already, or waits no more
 */
function pg_order_gift_cards_line_hold(array $line)
{
    db_q(
        "UPDATE order_items SET access_from = ? WHERE (id = ?) AND (access_from = ?)",
        array(PG_ACCESS_WAITS_PERSON, (string) $line['order_item_id'], PG_ACCESS_WAITS_PAYMENT));

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * The bell row of a paid order whose gift cards wait for a person of the
 * store.
 *
 * @param int        $order_id
 * @param string|int $order_number
 * @return int|false the notification id, false for none
 */
function pg_order_gift_cards_held_notify($order_id, $order_number)
{
    return create_notification(array(
        'action'   => 'gift_cards_wait',
        'type'     => 'warning',
        'title'    => (string) $order_number,
        'order_id' => (int) $order_id,
        'user'     => 'system',
    ));
}

/**
 * The later of the day the buyer chose for a card and the day its order was
 * paid or its cards were released. A card without a chosen day keeps none and
 * goes at once. Pure.
 *
 * @param string|null $delivery_date Y-m-d, 0000-00-00 for none
 * @param string      $today         Y-m-d in the site's time zone
 * @return string|null
 */
function pg_order_gift_card_later_day($delivery_date, $today)
{
    if (((string) $delivery_date === '') || ((string) $delivery_date === '0000-00-00')) {
        return $delivery_date;
    }

    return ((string) $delivery_date < (string) $today) ? (string) $today : (string) $delivery_date;
}

/**
 * Whether an order line sold gift cards, as an SQL condition over order_items
 * and products: its product is one, or was when it was sold, as the
 * recipients kept with the line say. A product deleted or changed before the
 * payment takes no card away.
 *
 * @return string
 */
function pg_order_gift_card_line_sql()
{
    return "((IFNULL(products.gift_card, 0) = 1) OR EXISTS (
                SELECT 1 FROM order_item_gift_cards WHERE order_item_gift_cards.order_item_id = order_items.id))";
}

/**
 * The units of an order line that have their card. A locking read: inside a
 * transaction it sees what another request committed since that began.
 *
 * @param int $order_item_id
 * @return int[] quantity numbers
 */
function pg_order_gift_card_units_made($order_item_id)
{
    $units = db_values("SELECT quantity_number FROM gift_cards WHERE order_item_id = '" . (int) $order_item_id . "' FOR UPDATE");

    return array_map('intval', is_array($units) ? $units : array());
}

/**
 * Makes the cards of a line that waited, in the language the buyer ordered
 * in: whoever records the payment or releases them reads the panel's.
 *
 * @param array  $line    pg_order_paid_access_lines(), quantity the units left
 * @param array  $order   orders row
 * @param int    $user_id who released them, 0 at the payment
 * @param string $actor   the user name on the Site Log
 * @return void
 */
function pg_order_gift_cards_make(array $line, array $order, $user_id = 0, $actor = '')
{
    if (empty($line['gift_card']) || !empty($line['cards_sent']) || ((int) $line['quantity'] <= 0)) {
        return;
    }

    $line['gift_card_from'] = pg_preorder_today();

    pg_order_mail_lang($order, function () use ($line, $order, $user_id, $actor) {
        // The product was deleted since.
        if ((string) $line['gift_card_email_subject'] === '') {
            $line['gift_card_email_subject'] = lang('Gift Card');
        }

        pg_order_complete_line_gift_cards($line, (int) $order['id'], (int) $user_id, $actor);
    });
}

/**
 * The lines of a completed order whose gift cards are not made yet: its
 * payment has not arrived, or it has and they wait for a person of the store.
 *
 * @param int $order_id
 * @return array order item id => array(cards, amount) amount in minor units of
 *               the order's currency
 */
function pg_order_gift_cards_waiting($order_id)
{
    if (!pg_order_paid_access_ready()) {
        return array();
    }

    $order = db_item(
        "SELECT id, " . pg_order_paid_access_settled_sql() . " AS settled FROM orders
        WHERE (id = '" . (int) $order_id . "') AND (status IN ('complete', 'exported'))");

    if (!is_array($order) || empty($order['id'])) {
        return array();
    }

    $waiting = array();

    foreach (pg_order_paid_access_lines($order_id) as $line) {
        $waits = !empty($line['gift_card']) && (empty($order['settled']) || !empty($line['waits_person']));
        $cards = $waits ? pg_order_gift_cards_left($line) : 0;

        if ($cards > 0) {
            $waiting[(int) $line['order_item_id']] = array('cards' => $cards, 'amount' => $cards * (int) $line['price'], 'paid' => !empty($order['settled']));
        }
    }

    return $waiting;
}

/**
 * How many cards of a line are not made yet.
 *
 * @param array $line order_item_id, quantity (the units left after returns),
 *                    cards_sent
 * @return int
 */
function pg_order_gift_cards_left(array $line)
{
    $units = empty($line['cards_sent']) ? pg_order_gift_card_count($line['quantity']) : 0;

    if ($units === 0) {
        return 0;
    }

    $made = db_values("SELECT quantity_number FROM gift_cards WHERE order_item_id = '" . (int) $line['order_item_id'] . "'");

    return count(array_diff(range(1, $units), array_map('intval', is_array($made) ? $made : array())));
}

/**
 * What the buyer reads on the line of a gift card that is not made yet. The
 * receipt e-mail is drawn before the order's lines are marked, so there the
 * product and what the order owes decide.
 *
 * @param int $order_id
 * @return array order item id => plain text
 */
function pg_order_gift_card_waiting_labels($order_id)
{
    return array_map(function () {
        return (string) lang('Sent when your payment arrives');
    }, pg_order_gift_card_waiting_lines($order_id));
}

/**
 * The same sentence for the messages a receipt prints above its lines.
 *
 * @param int $order_id
 * @return array product id => HTML
 */
function pg_order_gift_card_waiting_messages($order_id)
{
    $texts = array();

    foreach (pg_order_gift_card_waiting_lines($order_id) as $line) {
        if ((int) $line['product_id'] > 0) {
            $texts[(int) $line['product_id']] = '<p>' . h((string) pg_tr_data_text((string) $line['name'])) . ': ' . h(lang('Sent when your payment arrives')) . '</p>';
        }
    }

    return $texts;
}

/**
 * The word that stands as the delivery date of a card without a day of its
 * own: at once, or with the payment its order waits for. A card that waits
 * past its chosen day goes with the payment too.
 *
 * @param int         $order_item_id
 * @param string|null $delivery_date Y-m-d, 0000-00-00 for none
 * @return string plain text, '' when the chosen day stands
 */
function pg_order_gift_card_delivery_word($order_item_id, $delivery_date)
{
    $chosen = ((string) $delivery_date !== '') && ((string) $delivery_date !== '0000-00-00');

    if ($chosen && ((string) $delivery_date >= pg_preorder_today())) {
        return '';
    }

    $order_id = (int) db_value("SELECT order_id FROM order_items WHERE id = '" . (int) $order_item_id . "'");

    if (isset(pg_order_gift_card_waiting_lines($order_id)[(int) $order_item_id])) {
        return (string) lang('When the payment arrives');
    }

    return $chosen ? '' : (string) lang('Immediate');
}

/**
 * The lines whose cards the buyer still waits for.
 *
 * @param int $order_id
 * @return array order item id => row: order_item_id, product_id, name,
 *               quantity (the units left), cards_sent
 */
function pg_order_gift_card_waiting_lines($order_id)
{
    if (((int) $order_id <= 0) || !pg_order_paid_access_ready()) {
        return array();
    }

    $placing = (pg_order_receipt_audience() !== 'screen');

    $lines = db_items(
        "SELECT
            order_items.id AS order_item_id,
            order_items.quantity,
            order_items.product_id,
            " . pg_order_line_title_sql() . " AS name,
            " . pg_order_paid_access_waits_sql(true) . " AS cards_sent
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        INNER JOIN orders ON orders.id = order_items.order_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND " . pg_order_gift_card_line_sql() . "
            AND (orders.status <> 'cancelled')
            AND (orders.refund_status <> 'refunded')
            AND (" . pg_order_paid_access_waits_sql() . ($placing ? " OR ((order_items.access_from IS NULL) AND (products.gift_card = 1))" : '') . ")
            AND NOT " . pg_order_paid_access_settled_sql() . pg_order_item_active_sql());

    if (!is_array($lines) || ($lines === array())) {
        return array();
    }

    $waiting = array();

    foreach (pg_order_folder_access_held($lines, pg_credit_points_order_refunded((int) $order_id)['returned']) as $line) {
        if (pg_order_gift_cards_left($line) > 0) {
            $waiting[(int) $line['order_item_id']] = $line;
        }
    }

    return $waiting;
}

/**
 * A line's note with the gift card's sentence behind it. Pure.
 *
 * @param string $label the line's other note, '' for none
 * @param array  $cards pg_order_gift_card_waiting_labels()
 * @param int    $order_item_id
 * @return string plain text
 */
function pg_order_gift_card_label_with($label, array $cards, $order_item_id)
{
    $card = (string) ($cards[(int) $order_item_id] ?? '');

    return implode(' - ', array_filter(array((string) $label, $card), 'strlen'));
}

/**
 * The question asked before the cards of an order are sent by hand. Plain text
 * the caller escapes. Pure.
 *
 * @param string $amount what the cards are worth in all, as written
 * @param bool   $paid   the order is paid and the cards wait for a person
 * @return string
 */
function pg_order_gift_cards_send_question($amount, $paid = false)
{
    if ($paid) {
        return lang(array(
            'string' => 'Send the gift cards of this order now, {var:1} in all? The order is paid. A card with a later send date goes on that day.',
            'vars'   => array((string) $amount),
        ));
    }

    return lang(array(
        'string' => 'Send the gift cards of this order now, {var:1} in all? This order is not paid: the cards can be spent before the money arrives. A card with a later send date goes on that day.',
        'vars'   => array((string) $amount),
    ));
}

/**
 * Makes and sends the gift cards of an order that is not paid, or that was
 * paid without them (PG_ACCESS_WAITS_PERSON), on the word of the store. Each
 * line is claimed as the payment claims it, so of the two only the first makes
 * its cards. A line that also sells access goes on waiting for the payment
 * with that alone, and opens at once when the order is paid.
 *
 * @param int    $order_id
 * @param int    $user_id
 * @param string $actor the user name on the Site Log
 * @return int the cards made, 0 when none waits any more
 */
function pg_order_gift_cards_send($order_id, $user_id, $actor)
{
    $waiting = pg_order_gift_cards_caller_closed() ? array() : pg_order_gift_cards_waiting($order_id);

    if ($waiting === array()) {
        return 0;
    }

    $order = db_item("SELECT *, " . pg_order_paid_access_settled_sql() . " AS settled FROM orders WHERE id = '" . (int) $order_id . "'");
    $made = 0;

    mysqli_begin_transaction(db::$con);

    try {
        foreach (pg_order_paid_access_lines($order_id) as $line) {
            $id = (int) $line['order_item_id'];

            if (!isset($waiting[$id]) || !pg_order_paid_access_line_claim($line, pg_order_paid_access_sells($line))) {
                continue;
            }

            $before = count(pg_order_gift_card_units_made($id));
            pg_order_gift_cards_make($line, $order, $user_id, $actor);
            $made += count(pg_order_gift_card_units_made($id)) - $before;
        }

        mysqli_commit(db::$con);
    } catch (Throwable $error) {
        mysqli_rollback(db::$con);

        throw $error;
    }

    if ($made > 0) {
        log_activity(pg_log_lang(array(
            'string' => !empty($order['settled'])
                ? 'The gift cards of order #{var:1} were sent by the store ({var:2} card(s)).'
                : 'The gift cards of order #{var:1} were sent before its payment arrived ({var:2} card(s)).',
            'vars'   => array(pg_order_log_number($order), $made))), $actor);
    }

    // The access a line sold beside its cards; nothing while the order owes.
    pg_order_paid_access_open($order_id);

    return $made;
}

/**
 * What an order's cards still hold, for the question asked before its payment
 * is taken back: they stay as they are.
 *
 * @param array $order orders row
 * @return string '' when it has no card with money on it, else the sentence
 */
function pg_order_gift_cards_stay_text(array $order)
{
    $cards = db_item(
        "SELECT COUNT(*) AS cards, SUM(balance) AS balance
        FROM gift_cards
        WHERE (order_id = '" . (int) ($order['id'] ?? 0) . "') AND (order_item_id > 0) AND (balance > 0)
            AND ((expiration_date = '0000-00-00') OR (expiration_date >= '" . e(pg_preorder_today()) . "'))");

    if (!is_array($cards) || ((int) $cards['cards'] <= 0)) {
        return '';
    }

    // A card is kept in the store's base currency.
    return lang(array(
        'string' => 'The gift cards made for this order stay valid: {var:1} card(s), {var:2} left on them.',
        'vars'   => array((int) $cards['cards'], html_entity_decode(pg_format_money((int) $cards['balance'] / 100, BASE_CURRENCY_SYMBOL), ENT_QUOTES, 'UTF-8')),
    ));
}
