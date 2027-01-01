<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the booking whose deposit an order is, when the order is
 * cancelled from a card or the record drawer: whether it goes with the order
 * (the order kind's cancel_booking field), named on the card and in the
 * drawer, as View Order's cancel window asks it
 * (includes/fn/booking_deposit_back.php).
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
 * The booking a cancel of the order can take with it, for this person.
 *
 * @param array $viewer id, role
 * @param array $order  orders row: id, status
 * @return array|null pg_booking_deposit_cancel_offer(); null when there is
 *                    nothing to choose
 */
function ws_order_booking_offer($viewer, $order)
{
    if (!is_array($order) || in_array((string) ($order['status'] ?? ''), array('cancelled', 'incomplete'), true)) {
        return null;
    }

    $offer = pg_booking_deposit_cancel_offer((int) $order['id'], $viewer, time());

    return (($offer !== null) && $offer['asks']) ? $offer : null;
}

/**
 * A cancellation's fields as they are stored: cancel_booking always named,
 * and on when the proposal leaves it out, while there is a booking to choose
 * for; without one it is left out.
 *
 * @param array   $asker
 * @param int     $order_id
 * @param array[] $list     name, from, to
 * @return array[]
 */
function ws_order_booking_fill($asker, $order_id, $list)
{
    $values = array_column((array) $list, 'to', 'name');

    if ((string) ($values['status'] ?? '') !== 'cancelled') {
        return $list;
    }

    $offer = ws_order_booking_offer($asker, array('id' => (int) $order_id, 'status' => (string) db_value("SELECT status FROM orders WHERE id = '" . (int) $order_id . "'")));

    return ws_order_booking_filled($list, $offer !== null);
}

/**
 * ws_order_booking_fill() without its read. Pure.
 *
 * @param array[] $list
 * @param bool    $asks there is a booking to choose for
 * @return array[]
 */
function ws_order_booking_filled($list, $asks)
{
    $named = in_array('cancel_booking', array_column((array) $list, 'name'), true);

    if (!$asks) {
        return array_values(array_filter((array) $list, function ($item) {
            return $item['name'] !== 'cancel_booking';
        }));
    }

    return $named ? $list : array_merge((array) $list, array(array('name' => 'cancel_booking', 'from' => null, 'to' => true)));
}

/**
 * A change's fields where nobody reads a card (a scheduled action, a flow):
 * without the cancel_booking the fill named, unless the change was written
 * with it. Pure.
 *
 * @param array[] $list    name, from, to
 * @param array   $written the fields as the change was written, name => value
 * @return array[]
 */
function ws_order_booking_unasked($list, $written)
{
    return array_key_exists('cancel_booking', (array) $written) ? $list : ws_order_booking_filled($list, false);
}

/**
 * The card's sentence of the booking that rests on the order, '' for none.
 * The booking is named to those who may read it; the others read what
 * becomes of it.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values the change's fields: cancel_booking
 * @return string plain text
 */
function ws_order_booking_warning($viewer, $order_id, $values)
{
    $offer = pg_booking_deposit_cancel_offer((int) $order_id, $viewer, time());

    if ($offer === null) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');

    if (!ws_change_warning_names($viewer, 'booking', (int) ($offer['facts']['id'] ?? 0))) {
        return (!empty($values['cancel_booking']) && pg_booking_deposit_cancels($offer['facts'], time()))
            ? lang('A linked booking will be cancelled too.')
            : lang('A linked booking stays as it is.');
    }

    return trim(lang(array('string' => 'The order is the deposit of a booking: {var:1}.', 'vars' => array(pg_booking_deposit_name($offer['facts']))))
        . ' ' . pg_booking_deposit_cancel_line($offer, time()));
}
