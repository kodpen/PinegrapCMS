<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What ended while it was on a cart: an offer whose last day passed (or that
 * was switched off or deleted) and a gift card past its expiration date. The
 * offer is taken off by apply_offers_to_cart(), the card here; the shopper
 * reads both on the next cart or checkout page (check_quantity(), through
 * pg_cart_gone_line_notices()), before a changed total surprises them at the
 * purchase. The submit has checks of its own. Loaded by its callers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_product_changes.php');

/**
 * The offers of a cart that ended: not running today, or opened by a key
 * code whose last day has passed. Pure.
 *
 * @param array  $offers     pg_order_used_offers()
 * @param string $today      Y-m-d
 * @param string $ended_code the offer code of the order's key code when that
 *                           key code has expired, '' otherwise
 * @return int[]
 */
function pg_cart_ended_offer_ids(array $offers, $today, $ended_code)
{
    $ids = array();

    foreach ($offers as $offer) {
        if (!pg_offer_is_running($offer, $today)
            || (((string) $ended_code !== '') && !empty($offer['require_code']) && pg_offer_codes_same($offer['code'], $ended_code))) {
            $ids[] = (int) $offer['id'];
        }
    }

    return $ids;
}

/**
 * Whether a gift card's last day has passed, as the submit reads it. Pure.
 *
 * @param string|null $expiration_date Y-m-d, 0000-00-00 or '' for no end
 * @param string      $today           Y-m-d
 * @return bool
 */
function pg_cart_gift_card_ended($expiration_date, $today)
{
    $expiration_date = (string) $expiration_date;

    return ($expiration_date !== '') && ($expiration_date !== '0000-00-00') && ($expiration_date < (string) $today);
}

/**
 * Whether a request tells what ended: when a cart or checkout page is drawn. The submit asks for itself, and an order being paid at a payment
 * service completes as it was sent. Pure.
 *
 * @param mixed  $ecommerce $_SESSION['ecommerce']
 * @param string $method    the request's method
 * @param bool   $returned  pg_payment_is_return_mode()
 * @return bool
 */
function pg_cart_ended_looks($ecommerce, $method, $returned)
{
    return (strtoupper((string) $method) !== 'POST') && !pg_cart_payment_waits($ecommerce, $method, $returned);
}

/**
 * Keeps the name of a part that ended until a page tells the shopper: a cart
 * is often priced in a request that shows nothing. In the session, per order.
 *
 * @param int    $order_id
 * @param string $kind 'offer' or 'gift_card'
 * @param string $name what the shopper knows it by
 * @return void
 */
function pg_cart_ended_keep($order_id, $kind, $name)
{
    $_SESSION['ecommerce']['ended_parts'][(int) $order_id][$kind . ':' . $name] = array('kind' => (string) $kind, 'name' => (string) $name);
}

/**
 * What the shopper reads about the parts kept for this order. HTML. They are
 * forgotten, those of an earlier cart too.
 *
 * @param int $order_id
 * @return string[]
 */
function pg_cart_ended_notices($order_id)
{
    $kept = $_SESSION['ecommerce']['ended_parts'][(int) $order_id] ?? array();
    unset($_SESSION['ecommerce']['ended_parts']);
    $notices = array();

    foreach (is_array($kept) ? $kept : array() as $part) {
        $notices[] = ($part['kind'] === 'gift_card')
            ? lang(array('string' => 'Sorry, we cannot accept the gift card ({var:1}) because it has expired. Therefore, the gift card has been removed from your order. You may try using a different gift card.', 'vars' => array(h($part['name']))))
            : lang(array('string' => 'The offer "{var:1}" has ended, so it was removed from your order. Please check the total before you continue.', 'vars' => array(h($part['name']))));
    }

    return $notices;
}

/**
 * Keeps the names of the offers on a cart that ended. An offer is kept once
 * in a request: a page looks before apply_offers_to_cart() takes it off, and
 * that looks again.
 *
 * @param int  $order_id
 * @param bool $tell false: the offers count as looked at, nothing is kept
 * @return void
 */
function pg_cart_ended_offers_keep($order_id, $tell = true)
{
    static $seen = array();
    $order_id = (int) $order_id;

    if (($order_id <= 0) || pg_cart_payment_waits($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''))) {
        return;
    }

    $offers = pg_order_used_offers($order_id);

    if (!$offers) {
        return;
    }

    $today = date('Y-m-d');
    $ended_code = '';
    $result = db_q("SELECT key_codes.offer_code
        FROM orders
        INNER JOIN key_codes ON key_codes.code = orders.special_offer_code
        WHERE (orders.id = ?) AND (orders.special_offer_code != '')
            AND (key_codes.expiration_date != '0000-00-00') AND (key_codes.expiration_date < ?)
        LIMIT 1", array($order_id, $today));

    if ($result && ($row = mysqli_fetch_assoc($result))) {
        $ended_code = (string) $row['offer_code'];
    }

    foreach (pg_cart_ended_offer_ids($offers, $today, $ended_code) as $offer_id) {
        if (isset($seen[$order_id][$offer_id])) {
            continue;
        }

        $seen[$order_id][$offer_id] = true;

        if (!$tell) {
            continue;
        }

        $name = pg_offer_public_label(db_item("SELECT code, description FROM offers WHERE id = '" . (int) $offer_id . "'"));

        // A deleted offer has no name left to tell.
        if ($name !== '') {
            pg_cart_ended_keep($order_id, 'offer', (string) pg_tr_data_text($name));
        }
    }
}

/**
 * Takes the gift cards whose last day has passed off a cart, so the total
 * stops counting on them. A customer's store credit is kept in step by its
 * own pass, and a Givex card is asked of its service at the submit.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_take_ended_gift_cards($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return;
    }

    $today = date('Y-m-d');
    $cards = (array) db_items("SELECT applied_gift_cards.id, applied_gift_cards.code, gift_cards.expiration_date" . pg_credit_owner_select_sql() . "
        FROM applied_gift_cards
        INNER JOIN gift_cards ON gift_cards.id = applied_gift_cards.gift_card_id
        WHERE (applied_gift_cards.order_id = '" . $order_id . "') AND (applied_gift_cards.givex = 0)
        ORDER BY applied_gift_cards.id");

    foreach ($cards as $card) {
        if (((int) ($card['user_id'] ?? 0) > 0) || !pg_cart_gift_card_ended($card['expiration_date'], $today)) {
            continue;
        }

        db_q("DELETE FROM applied_gift_cards WHERE id = ?", array((int) $card['id']));
        pg_cart_ended_keep($order_id, 'gift_card', protect_gift_card_code($card['code']));
    }
}

/**
 * The first look of a request that checks the cart (check_quantity()) at what
 * ended. A page keeps what the shopper is to read. A sent form only marks the
 * offers still on the cart: the submit takes them off with its own sentence,
 * and any other form is followed by a page.
 *
 * @param int $order_id
 * @return void
 */
function pg_cart_ended_look($order_id)
{
    $page = pg_cart_ended_looks($_SESSION['ecommerce'] ?? null, $_SERVER['REQUEST_METHOD'] ?? '', pg_payment_is_return_mode($_GET['mode'] ?? ''));

    pg_cart_ended_offers_keep($order_id, $page);

    if ($page) {
        pg_cart_take_ended_gift_cards($order_id);
    }
}
