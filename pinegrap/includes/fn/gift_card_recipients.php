<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The gift card recipient check of the order preview: each card a gift card
 * line issues (pg_order_gift_card_count()) is issued from its own
 * order_item_gift_cards row, so every unit needs that row with a valid
 * recipient e-mail address before the order is placed. The carts and the
 * order form write those rows through it too.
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
 * How many cards of the given gift card lines have no recipient: no row for
 * the unit, or a row whose e-mail address is empty or not valid. Only the
 * units the line issues cards for are asked for. Pure.
 *
 * @param array $lines order item id => quantity, gift card lines only
 * @param array $rows  order_item_gift_cards rows: order_item_id,
 *                     quantity_number, recipient_email_address
 * @return int
 */
function pg_gift_card_recipients_missing(array $lines, array $rows)
{
    $recipients = array();

    foreach ($rows as $row) {
        $recipients[(int) $row['order_item_id']][(int) $row['quantity_number']] = trim((string) $row['recipient_email_address']);
    }

    $missing = 0;

    foreach ($lines as $order_item_id => $quantity) {
        $cards = pg_order_gift_card_count($quantity);

        for ($quantity_number = 1; $quantity_number <= $cards; $quantity_number++) {
            $email = $recipients[(int) $order_item_id][$quantity_number] ?? '';

            if (($email === '') || !validate_email_address($email)) {
                $missing++;
            }
        }
    }

    return $missing;
}

/**
 * How many cards the order's active gift card lines would issue without a
 * recipient (pg_gift_card_recipients_missing()).
 *
 * @param int|string $order_id
 * @return int
 */
function pg_order_gift_card_recipients_missing($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return 0;
    }

    $lines = array();

    foreach (db_items(
        "SELECT order_items.id, order_items.quantity
        FROM order_items
        JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (products.gift_card = '1')"
            . pg_order_item_active_sql()) as $line) {
        $lines[(int) $line['id']] = (int) $line['quantity'];
    }

    if (!$lines) {
        return 0;
    }

    $rows = db_items(
        "SELECT order_item_id, quantity_number, recipient_email_address
        FROM order_item_gift_cards
        WHERE order_item_id IN (" . implode(', ', array_keys($lines)) . ")");

    return pg_gift_card_recipients_missing($lines, is_array($rows) ? $rows : array());
}

/**
 * Whether a unit of a gift card line keeps its recipient row: units 1 to the
 * number of cards the line issues (pg_order_gift_card_count()). A row above
 * it belongs to a unit the line no longer holds. Pure.
 *
 * @param int $quantity_number the unit, from 1
 * @param int $quantity        the line's quantity
 * @return bool
 */
function pg_gift_card_recipient_unit_kept($quantity_number, $quantity)
{
    $quantity_number = (int) $quantity_number;

    return ($quantity_number >= 1) && ($quantity_number <= pg_order_gift_card_count($quantity));
}

/**
 * Drops the recipient rows of a gift card line's units above its quantity,
 * so the order screen and its printout, which count a line's rows, show only
 * the cards the line issues.
 *
 * @param int $order_item_id
 * @param int $quantity the line's quantity
 * @return void
 */
function pg_order_item_gift_cards_trim($order_item_id, $quantity)
{
    db_q(
        "DELETE FROM order_item_gift_cards WHERE (order_item_id = ?) AND (quantity_number > ?)",
        array((string) (int) $order_item_id, (string) pg_order_gift_card_count($quantity)));
}

/**
 * Writes the recipients a gift card line's units were given, the new rows
 * before the old ones go, so a refused write leaves the recipients the
 * customer gave. A column that was not sent keeps what the unit has.
 *
 * @param int     $order_id
 * @param int     $order_item_id
 * @param array[] $cards unit number => the columns sent: from_name,
 *                       recipient_email_address, message, delivery_date
 * @param bool    $whole the units left out of $cards lose their row
 * @return bool false when the database refused
 */
function pg_order_item_gift_cards_write($order_id, $order_item_id, $cards, $whole)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_rows_replace.php');

    $old = array();
    $stored = array();
    $rows = array();

    foreach ((array) db_items("SELECT id, quantity_number, from_name, recipient_email_address, message, delivery_date
        FROM order_item_gift_cards WHERE order_item_id = '" . (int) $order_item_id . "' ORDER BY id") as $row) {
        if ($whole || isset($cards[(int) $row['quantity_number']])) {
            $old[] = (int) $row['id'];
            $stored[(int) $row['quantity_number']] = $row;
        }
    }

    foreach ($cards as $unit => $card) {
        $row = array('order_id' => (string) (int) $order_id, 'order_item_id' => (string) (int) $order_item_id, 'quantity_number' => (string) (int) $unit);

        foreach (array('from_name', 'recipient_email_address', 'message', 'delivery_date') as $column) {
            $row[$column] = (string) ($card[$column] ?? $stored[$unit][$column] ?? '');
        }

        $rows[] = $row;
    }

    return (pg_list_rows_insert('order_item_gift_cards', $rows) !== false) && pg_list_rows_delete('order_item_gift_cards', $old);
}

/**
 * The columns of one unit's recipient in a posted cart or order form, for
 * pg_order_item_gift_cards_write(): a field that is not on the form is left
 * out. A delivery date of today or earlier means at once and is stored blank.
 *
 * @param liveform $liveform
 * @param string   $prefix   'order_item_…_quantity_number_…_gift_card_'
 * @param array    $post     the posted form
 * @param string   $today    Y-m-d
 * @return array
 */
function pg_gift_card_recipient_posted($liveform, $prefix, $post, $today)
{
    $card = array();

    foreach (array('from_name', 'recipient_email_address', 'message', 'delivery_date') as $column) {
        $value = (string) $liveform->get_field_value($prefix . $column);

        if (($value !== '') || isset($post[$prefix . $column])) {
            $card[$column] = $value;
        }
    }

    if (isset($card['delivery_date'])) {
        $card['delivery_date'] = (string) prepare_form_data_for_input($card['delivery_date'], 'date');
        $card['delivery_date'] = ($card['delivery_date'] <= $today) ? '' : $card['delivery_date'];
    }

    return $card;
}

/**
 * A gift card's typed Delivery Date, read as the express order reads it: a
 * date that is no date or lies before today is refused. Today, like a blank
 * box, means at once and is stored blank. Pure.
 *
 * @param string $typed Y-m-d, or the site's day and month order
 * @param string $today Y-m-d
 * @return array the date to store (Y-m-d or ''), why it is refused ('' when
 *               it is not), what the date box shows of a refused one
 */
function pg_gift_card_delivery_date_check($typed, $today)
{
    $typed = trim((string) $typed);

    // The column's empty date, as an unset box may send it back.
    if (($typed === '') || ($typed === '0000-00-00')) {
        return array('', '', '');
    }

    if (!validate_date($typed)) {
        return array('', lang('Delivery Date must contain a valid date.'), $typed);
    }

    $date = (string) prepare_form_data_for_input($typed, 'date');

    if ($date < $today) {
        return array('', lang('Delivery Date may not contain a date in the past.'), $date);
    }

    return array(($date === $today) ? '' : $date, '', '');
}

/**
 * The error the order preview shows when a gift card has no recipient.
 *
 * @return string
 */
function pg_gift_card_recipients_missing_error()
{
    return lang('Please enter a valid recipient email address for every gift card in your cart.');
}
