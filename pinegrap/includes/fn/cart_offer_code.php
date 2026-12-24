<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the designed cart says about an offer code it has taken: whether an
 * offer of the code holds for the cart, and the classic cart's sentence when
 * its conditions are not met (cart_action.php). And a link's code whose offer
 * does not run yet: how it waits in the session beside the cart, for
 * pg_cart_take_session_offer_code(). Loaded by its callers.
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
 * Whether a code gives the cart something: one of its offers is on the cart,
 * or its conditions are met. The offers on the cart are looked at first: a
 * product discount lowers the subtotal, and the offer that gave it may no
 * longer reach its own minimum. Pure but for $valid.
 *
 * @param array    $offers      the code's running offers (id, scope)
 * @param int[]    $used_ids    the offers on the cart
 * @param int[]    $ship_to_ids the cart's recipients
 * @param bool     $recipients  whether an offer may hold for one recipient alone
 * @param callable $valid       validate_offer(): offer id, recipient id
 * @return bool
 */
function pg_cart_offer_code_applies($offers, $used_ids, $ship_to_ids, $recipients, $valid)
{
    $used_ids = array_map('intval', $used_ids);

    foreach ($offers as $offer) {
        if (in_array((int) $offer['id'], $used_ids, true)) {
            return true;
        }
    }

    foreach ($offers as $offer) {
        $places = ($recipients && ($offer['scope'] !== 'order')) ? $ship_to_ids : array(0);

        foreach ($places as $ship_to_id) {
            if ($valid($offer['id'], $ship_to_id)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The classic cart's sentence for a code whose conditions are not met. The
 * code's offers are named by their messages, each once. Pure.
 *
 * @param array $offers the code's running offers (code, description)
 * @return string HTML
 */
function pg_cart_offer_code_not_met_text($offers)
{
    $names = array();

    foreach ($offers as $offer) {
        $name = (string) pg_tr_data_text(pg_offer_public_label($offer));
        $names += array(trim(mb_strtolower($name)) => h($name));
    }

    return lang(array(
        'string' => 'The {var:1} that you entered ({var:2}) is valid, but the offer cannot be applied to your {var:3} until the requirements of the offer are met.',
        'vars'   => array(h(lang('Special Offer Code')), implode(', ', $names), h(lang('Shopping Cart'))),
    ));
}

/**
 * What the shopper is told when the code just taken gives the cart nothing
 * yet. Asked after apply_offers_to_cart().
 *
 * @param int    $order_id
 * @param string $code the code as typed, an offer's or a key code
 * @return string HTML, '' when the code applies
 */
function pg_cart_offer_code_not_met($order_id, $code)
{
    $today = date('Y-m-d');
    $offers = array();

    foreach ((array) db_items("SELECT id, code, description, status, start_date, end_date, scope
        FROM offers WHERE code = '" . e(get_offer_code_for_special_offer_code($code)) . "'") as $offer) {
        if (pg_offer_is_running($offer, $today)) {
            $offers[] = $offer;
        }
    }

    $recipients = (ECOMMERCE_SHIPPING == true) && (ECOMMERCE_RECIPIENT_MODE != 'single recipient');
    $ship_to_ids = $recipients ? (array) db_values("SELECT id FROM ship_tos WHERE order_id = '" . (int) $order_id . "'") : array();

    if (pg_cart_offer_code_applies($offers, array_column(pg_order_used_offers($order_id), 'id'), $ship_to_ids, $recipients, 'validate_offer')) {
        return '';
    }

    return pg_cart_offer_code_not_met_text($offers);
}

/**
 * Where the offers that share a code stand on a day: 'running' when one of
 * them runs, 'later' when one has not begun or is switched off and its last
 * day has not passed, 'ended' when every last day has, '' without an offer.
 * Pure.
 *
 * @param array  $offers offers rows with status, start_date and end_date
 * @param string $today  Y-m-d in the site's time zone
 * @return string
 */
function pg_offers_state($offers, $today)
{
    if (pg_offers_any_running($offers, $today)) {
        return 'running';
    }

    foreach ((array) $offers as $offer) {
        $ends = (string) ($offer['end_date'] ?? '');

        if (($ends >= (string) $today) && ($ends >= (string) ($offer['start_date'] ?? ''))) {
            return 'later';
        }
    }

    return $offers ? 'ended' : '';
}

/**
 * pg_offers_state() of a special offer code (an offer's or a key code) today.
 *
 * @param string $code
 * @return string
 */
function pg_special_offer_code_state($code)
{
    $offer_code = (string) get_offer_code_for_special_offer_code($code);

    if ($offer_code === '') {
        return '';
    }

    $result = db_q("SELECT status, start_date, end_date FROM offers WHERE code = ?", array($offer_code));

    // A failed query is no answer about the offer: the code is kept.
    return ($result === false) ? 'later' : pg_offers_state(mysqli_fetch_all($result, MYSQLI_ASSOC), date('Y-m-d'));
}

/**
 * What a cart view does with the code that waits beside the cart: 'wait',
 * 'write' or 'drop'. A code taken after it, typed or from another link, is
 * the later choice and ends the wait; one that was on the order before is
 * replaced only when the waiting code gives this cart something. Pure but
 * for $keeps.
 *
 * @param array    $waiting    code, order_id and order_code (the code the
 *                             order had when the wait began)
 * @param int      $order_id   the visitor's order, 0 for none
 * @param string   $order_code the order's code now
 * @param string   $state      pg_offers_state() of the waiting code
 * @param callable $keeps      whether the order's code is better kept; asked
 *                             only when there is one and the waiting code runs
 * @return string
 */
function pg_waiting_offer_code_step($waiting, $order_id, $order_code, $state, $keeps)
{
    if (!in_array($state, array('running', 'later'), true)) {
        return 'drop';
    }

    if ((int) $order_id <= 0) {
        return 'wait';
    }

    $order_code = trim((string) $order_code);

    if (($order_code !== '') && (pg_offer_codes_same($order_code, $waiting['code'])
        || (((int) $waiting['order_id'] === (int) $order_id) && !pg_offer_codes_same($order_code, trim((string) $waiting['order_code']))))) {
        return 'drop';
    }

    if ($state !== 'running') {
        return 'wait';
    }

    return (($order_code !== '') && $keeps()) ? 'wait' : 'write';
}

/**
 * The code that waits beside the visitor's cart, looked at on a cart view:
 * written to the order, dropped or left waiting (pg_waiting_offer_code_step()).
 *
 * @param int $order_id the visitor's order, 0 for none
 * @return void
 */
function pg_cart_waiting_offer_code_look($order_id)
{
    $waiting = $_SESSION['ecommerce']['waiting_offer_code'] ?? null;

    if (!is_array($waiting)) {
        return;
    }

    $code = (string) $waiting['code'];
    $state = pg_special_offer_code_state($code);
    $order_code = ($order_id > 0) ? (string) db_value("SELECT special_offer_code FROM orders WHERE id = '" . (int) $order_id . "'") : '';
    $step = pg_waiting_offer_code_step($waiting, $order_id, $order_code, $state, function () use ($order_id, $order_code, $code) {
        return pg_special_offer_code_running($order_code) && (pg_cart_offer_code_not_met($order_id, $code) !== '');
    });

    if ($step === 'wait') {
        // Another cart of the visit starts from its own code.
        if (($order_id > 0) && ((int) $waiting['order_id'] !== (int) $order_id)) {
            $_SESSION['ecommerce']['waiting_offer_code'] = array('code' => $code, 'order_id' => (int) $order_id, 'order_code' => $order_code);
        }

        return;
    }

    if ($step === 'write') {
        db_q("UPDATE orders SET special_offer_code = ? WHERE id = ?", array($code, (string) $order_id)) or output_error(lang('Query failed.'));
    }

    unset($_SESSION['ecommerce']['waiting_offer_code']);
}
