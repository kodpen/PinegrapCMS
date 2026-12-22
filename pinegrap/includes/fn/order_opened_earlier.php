<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * View Order saved from a screen opened earlier: the screen posts what it
 * was opened with in hidden "<field>_was" fields, so the save hands
 * update_order() only what was changed on it. (A refund sent from such a
 * screen: pg_order_refund_moved_error(), includes/fn/payments.php.)
 *
 * A form without the "_was" fields is written as posted.
 *
 * Loaded by view_order.php, not by functions.php.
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
 * The hidden field that carries the value a field was opened with.
 *
 * @param string $name  the field's name
 * @param string $value what is stored as the screen is drawn
 * @return string HTML
 */
function pg_order_opened_field($name, $value)
{
    return '<input type="hidden" name="' . h($name) . '_was" value="' . h((string) $value) . '" autocomplete="off">';
}

/**
 * The value a field stands for: what is stored now while the field was left
 * as it was opened, else what was posted. Pure.
 *
 * @param string|null $posted  null when the field was not posted
 * @param string|null $was     null when the form carried no "_was" field
 * @param string      $current what is stored now
 * @return string
 */
function pg_order_opened_value($posted, $was, $current)
{
    if ($posted === null) {
        return (string) $current;
    }

    if (($was !== null) && (trim((string) $posted) === trim((string) $was))) {
        return (string) $current;
    }

    return (string) $posted;
}

/**
 * A stored date as the fields compare it: '' for no date. Pure.
 *
 * @param mixed $date Y-m-d
 * @return string
 */
function pg_order_opened_day($date)
{
    $date = trim((string) $date);

    return ($date === '0000-00-00') ? '' : $date;
}

/**
 * A line's shipped quantity as its field shows it: '' while it is hidden.
 * Pure.
 *
 * @param array $item show_shipped_quantity, shipped_quantity
 * @return string
 */
function pg_order_opened_quantity(array $item)
{
    return ((int) $item['show_shipped_quantity'] === 1) ? (string) (int) $item['shipped_quantity'] : '';
}

/**
 * The numbers of a tracking field (comma separated), each once, by the number
 * as the table's unique key compares it. Pure.
 *
 * @param string|array $numbers
 * @return array lower-cased number => number
 */
function pg_order_opened_numbers($numbers)
{
    $list = array();

    foreach (is_array($numbers) ? $numbers : explode(',', (string) $numbers) as $number) {
        $number = trim((string) $number);
        $key = mb_strtolower($number);

        if (($number !== '') && !isset($list[$key])) {
            $list[$key] = $number;
        }
    }

    return $list;
}

/**
 * The tracking numbers an address has once the changes made on the screen are
 * laid over what is stored now: a number the screen never showed stays, one
 * it showed and somebody removed since stays removed, one left alone keeps
 * the spelling stored now. Pure.
 *
 * @param string|null $posted  the field, null when it was not posted
 * @param string|null $was     the numbers the screen was opened with
 * @param array       $current the numbers stored now
 * @return array numbers (lower-cased => number), changed (bool)
 */
function pg_order_opened_merge_numbers($posted, $was, array $current)
{
    $current = pg_order_opened_numbers($current);

    if ($posted === null) {
        return array('numbers' => $current, 'changed' => false);
    }

    $posted = pg_order_opened_numbers($posted);

    if ($was === null) {
        return array('numbers' => $posted, 'changed' => true);
    }

    $was = pg_order_opened_numbers($was);
    $numbers = array();
    $changed = (array_diff_key($was, $posted) !== array());

    foreach ($posted as $key => $number) {
        if (!isset($was[$key]) || ($was[$key] !== $number)) {
            $numbers[$key] = $number;
            $changed = true;
        } elseif (isset($current[$key])) {
            $numbers[$key] = $current[$key];
        }
    }

    foreach ($current as $key => $number) {
        if (!isset($posted[$key]) && !isset($was[$key])) {
            $numbers[$key] = $number;
        }
    }

    return array('numbers' => $numbers, 'changed' => $changed);
}

/**
 * The tracking part of an address's update_order() request. The keys are
 * left out when nothing about the parcels was changed; with
 * tracking_numbers_shown only a number the screen had shown may be removed.
 * Pure.
 *
 * @param array $post       the posted fields
 * @param int   $ship_to_id
 * @param array $rows       pg_shipment_rows() of the address now
 * @return array tracking_numbers and tracking_numbers_shown, or neither
 */
function pg_order_opened_tracking_request(array $post, $ship_to_id, array $rows)
{
    $post = array_filter($post, 'is_scalar');
    $field = 'ship_to_id_' . (int) $ship_to_id . '_tracking_numbers';
    $current = array();
    $carriers = array();

    foreach ($rows as $row) {
        $number = trim((string) $row['number']);

        if ($number === '') {
            continue;
        }

        $current[] = $number;
        $select = 'ship_to_id_' . (int) $ship_to_id . '_carrier_' . (int) $row['id'];

        // The carrier chosen in the select of a number the address has. A
        // number typed in this save has no select yet and takes the
        // automatic carrier.
        if (isset($post[$select])
            && (!isset($post[$select . '_was']) || ((string) $post[$select] !== (string) $post[$select . '_was']))
        ) {
            $carriers[mb_strtolower($number)] = (string) $post[$select];
        }
    }

    $was = isset($post[$field . '_was']) ? (string) $post[$field . '_was'] : null;
    $merged = pg_order_opened_merge_numbers(isset($post[$field]) ? (string) $post[$field] : null, $was, $current);

    if (!$merged['changed'] && ($carriers === array())) {
        return array();
    }

    $entries = array();

    foreach ($merged['numbers'] as $key => $number) {
        $entries[] = isset($carriers[$key]) ? array('number' => $number, 'carrier' => $carriers[$key]) : $number;
    }

    $request = array('tracking_numbers' => $entries);

    if ($was !== null) {
        $request['tracking_numbers_shown'] = array_values(pg_order_opened_numbers($was));
    }

    return $request;
}

/**
 * One address's part of the update_order() request a Save sends: only what
 * was changed on the screen. Pure but for lang().
 *
 * A date that is not a real day (a two-digit year, 32/13, free text), a
 * delivery before the shipment and a shipped quantity that is no whole number
 * from 0 to the ordered one are refused on their own field, before anything
 * is saved.
 *
 * @param array $post        the posted fields
 * @param array $address     id, ship_date, delivery_date as stored now
 * @param array $rows        pg_shipment_rows() of the address now
 * @param array $items       its lines now: id, quantity, shipped_quantity,
 *                           show_shipped_quantity
 * @param bool  $month_first DATE_FORMAT is 'month_day'
 * @return array request, field and error ('' when nothing is refused)
 */
function pg_order_opened_save_request(array $post, array $address, array $rows, array $items, $month_first)
{
    $post = array_filter($post, 'is_scalar');
    $id = (int) $address['id'];
    $request = array('id' => $address['id'], 'items' => array());
    $refuse = function ($field, $error) use ($request) {
        return array('request' => $request, 'field' => $field, 'error' => $error);
    };

    // Only an address whose shipping fields were on the screen is written.
    // One that was not (an address with no order lines is not drawn) would
    // otherwise be saved as "no tracking numbers" and lose the ones it has.
    if (isset($post['ship_to_id_' . $id . '_tracking_numbers'])) {

        $dates = array();
        $changed = false;

        foreach (array('ship_date', 'delivery_date') as $column) {
            $field = 'ship_to_id_' . $id . '_' . $column;
            $parsed = pg_order_ship_date_parse($post[$field] ?? '', $month_first);

            if (!$parsed['ok']) {
                return $refuse($field, lang('Enter the date as day, month and a four-digit year, a date that exists.'));
            }

            $was = isset($post[$field . '_was']) ? (string) $post[$field . '_was'] : null;
            $stored = pg_order_opened_day($address[$column]);
            $dates[$column] = pg_order_opened_value($parsed['date'], $was, $stored);
            $changed = $changed || ($was === null) || ($dates[$column] !== $stored);
        }

        // update_order() writes the two together, so one left alone goes
        // back as it is stored.
        if ($changed) {
            if (!pg_order_ship_dates_in_order($dates['ship_date'], $dates['delivery_date'])) {
                return $refuse('ship_to_id_' . $id . '_delivery_date', lang('The delivery date cannot be before the ship date.'));
            }

            $request += $dates;
        }

        $request += pg_order_opened_tracking_request($post, $id, $rows);
    }

    foreach ($items as $item) {
        $field = 'order_item_id_' . (int) $item['id'] . '_shipped_quantity';

        if (!isset($post[$field])) {
            continue;
        }

        $was = isset($post[$field . '_was']) ? (string) $post[$field . '_was'] : null;
        $stored = pg_order_opened_quantity($item);
        $quantity = trim(pg_order_opened_value((string) $post[$field], $was, $stored));

        if (($was !== null) && ($quantity === $stored)) {
            continue;
        }

        if (!pg_order_shipped_quantity($quantity, $item['quantity'])['ok']) {
            return $refuse($field, lang(array('string' => 'The shipped quantity must be a whole number from 0 to {var:1}.', 'vars' => array((int) $item['quantity']))));
        }

        $request['items'][] = array('id' => $item['id'], 'shipped_quantity' => $quantity);
    }

    return array('request' => $request, 'field' => '', 'error' => '');
}
