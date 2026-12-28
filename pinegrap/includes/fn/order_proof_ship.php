<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order line that waits for its proof is not shipped: what every door that
 * records a parcel, marks goods as sent or buys a label asks first.
 *
 *   pg_order_proof_ship_lines()    the waiting lines of an order or address
 *   pg_order_proof_ship_check()    whether a save of update_order() sends one
 *   pg_order_proof_ship_release()  the reason for which it is sent all the same
 *   pg_order_proof_ship_log()      the activity log's line about that
 *
 * Whether a line waits is includes/fn/order_proofs.php's answer.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

// The longest reason, in characters.
define('PG_ORDER_PROOF_REASON_MAX', 500);

/**
 * The lines of an order that wait for a proof.
 *
 * @param int $order_id
 * @param int $ship_to_id one address, 0 for the whole order
 * @return array order item id => id, ship_to_id, name (plain text),
 *               shipped_quantity, typed (a shipped quantity was typed)
 */
function pg_order_proof_ship_lines($order_id, $ship_to_id = 0)
{
    if (((int) $order_id <= 0) || !pg_order_proofs_ready()) {
        return array();
    }

    $lines = array();

    foreach ((array) db_items(
        "SELECT
            order_items.id,
            order_items.ship_to_id,
            order_items.product_name,
            order_items.shipped_quantity,
            order_items.show_shipped_quantity,
            " . pg_order_line_title_sql() . " AS short_description
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')"
            . (((int) $ship_to_id > 0) ? " AND (order_items.ship_to_id = '" . (int) $ship_to_id . "')" : '') . "
            AND " . pg_order_proof_line_waits_sql('order_items') . "
        ORDER BY order_items.ship_to_id, order_items.id") as $line) {
        $name = pg_product_title_text($line['short_description']);
        $lines[(int) $line['id']] = array(
            'id' => (int) $line['id'],
            'ship_to_id' => (int) $line['ship_to_id'],
            'name' => ($name !== '') ? $name : (string) $line['product_name'],
            'shipped_quantity' => (int) $line['shipped_quantity'],
            'typed' => ((int) $line['show_shipped_quantity'] !== 0) || ((int) $line['shipped_quantity'] > 0),
        );
    }

    return $lines;
}

/**
 * The waiting lines of one address that a save would send. Pure.
 *
 * A higher shipped quantity sends its line. A parcel added, a delivery
 * entered, or a marketplace order's first ship date sends every line that
 * says no quantity of its own: a line whose shipped quantity is typed, 0 too,
 * says itself what is in the parcel, so the rest of the address can go first.
 *
 * @param array $lines   pg_order_proof_ship_lines() of the address
 * @param array $request the address's part of update_order()'s request
 * @param array $stored  numbers (of its parcels), left (a parcel of the shop
 *                       has left), ship_date, delivery_date (Y-m-d)
 * @param bool  $marketplace
 * @param string $today  Y-m-d
 * @return array the lines sent, by id
 */
function pg_order_proof_ship_sends(array $lines, array $request, array $stored, $marketplace, $today)
{
    $kept = array_map('pg_shipment_number_key', (array) $stored['numbers']);
    $address_sent = !empty($stored['left']);

    foreach ((array) ($request['tracking_numbers'] ?? array()) as $entry) {
        $key = pg_shipment_number_key(pg_shipment_number_clean(is_array($entry) ? ($entry['number'] ?? '') : $entry));
        $address_sent = $address_sent || (($key !== '') && !in_array($key, $kept, true));
    }

    if (isset($request['delivery_date']) && pg_shipment_delivery_entered((string) $stored['delivery_date'], (string) $request['delivery_date'], $today)) {
        $address_sent = true;
    }

    if ($marketplace && isset($request['ship_date']) && (pg_shipment_date((string) $request['ship_date']) !== '') && (pg_shipment_date((string) $stored['ship_date']) === '')) {
        $address_sent = true;
    }

    $asked = array();

    foreach ((array) ($request['items'] ?? array()) as $item) {
        if (is_array($item) && isset($item['id'], $item['shipped_quantity']) && is_scalar($item['shipped_quantity'])) {
            $asked[(int) $item['id']] = trim((string) $item['shipped_quantity']);
        }
    }

    return array_filter($lines, function ($line) use ($asked, $address_sent) {
        $quantity = $asked[$line['id']] ?? null;

        if (($quantity !== null) && ((int) $quantity > $line['shipped_quantity'])) {
            return true;
        }

        return $address_sent && (($quantity !== null) ? ($quantity === '') : !$line['typed']);
    });
}

/**
 * Whether a save of update_order() may be written: a waiting line it sends
 * refuses it, unless its address was released with a reason.
 *
 * @param int   $order_id
 * @param array $recipients the request's addresses
 * @return array refusal (a sentence, '' to go on), lines (the waiting lines
 *               that are sent all the same, for pg_order_proof_ship_log())
 */
function pg_order_proof_ship_check($order_id, $recipients)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $waiting = array();

    foreach (pg_order_proof_ship_lines($order_id) as $id => $line) {
        $waiting[$line['ship_to_id']][$id] = $line;
    }

    $sent = array();

    if ($waiting) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
        $marketplace = ((string) db_value("SELECT type FROM orders WHERE id = '" . (int) $order_id . "'") === 'marketplace');
    }

    foreach ($waiting ? (array) $recipients : array() as $request) {
        $ship_to_id = is_array($request) ? (int) ($request['id'] ?? 0) : 0;

        if (($ship_to_id <= 0) || !isset($waiting[$ship_to_id])) {
            continue;
        }

        $parcels = pg_shipment_rows($ship_to_id);
        $address = db_item("SELECT ship_date, delivery_date FROM ship_tos WHERE id = '" . $ship_to_id . "'");
        $sent += pg_order_proof_ship_sends($waiting[$ship_to_id], $request, array(
            'numbers' => array_column($parcels, 'number'),
            'left' => (bool) array_filter($parcels, function ($parcel) {
                return ((string) ($parcel['source'] ?? '') !== 'marketplace') && pg_shipment_left_shop($parcel);
            }),
            'ship_date' => $address['ship_date'] ?? '',
            'delivery_date' => $address['delivery_date'] ?? '',
        ), $marketplace, date('Y-m-d'));
    }

    return array('refusal' => pg_order_proof_ship_refusal($sent), 'lines' => $sent);
}

/**
 * Why these waiting lines cannot be sent, '' when there is none or their
 * addresses were released with a reason.
 *
 * @param array $lines pg_order_proof_ship_lines()
 * @return string plain text
 */
function pg_order_proof_ship_refusal(array $lines)
{
    $held = array_filter($lines, function ($line) {
        return pg_order_proof_ship_release($line['ship_to_id']) === '';
    });

    return $held ? pg_order_proof_ship_text($held) : '';
}

/**
 * The sentence that names the lines a proof holds back.
 *
 * @param array $lines pg_order_proof_ship_lines()
 * @return string plain text
 */
function pg_order_proof_ship_text(array $lines)
{
    return lang(array('string' => 'Not shipped: the buyer has not approved the proof of {var:1} yet.', 'vars' => array(pg_order_proof_ship_names($lines))));
}

/**
 * The names of some lines in one text, a long list cut.
 *
 * @param array $lines pg_order_proof_ship_lines()
 * @return string plain text
 */
function pg_order_proof_ship_names(array $lines)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');

    return pg_bulk_result_names(array_values(array_unique(array_column($lines, 'name'))), 5);
}

/**
 * The reason for which an address's waiting lines are shipped all the same,
 * in this request only. A door that asked a person who manages commerce for
 * one hands it in before it ships.
 *
 * @param int         $ship_to_id
 * @param string|null $reason null to read it, '' to hold the address again
 * @param string      $by     the username the log names where nobody is signed
 *                            in (the API), '' for the person signed in
 * @return string '' when the address was not released
 */
function pg_order_proof_ship_release($ship_to_id, $reason = null, $by = '')
{
    return pg_order_proof_ship_released($ship_to_id, is_string($reason)
        ? array('reason' => mb_substr(trim((string) preg_replace('/\s+/u', ' ', $reason)), 0, PG_ORDER_PROOF_REASON_MAX, 'UTF-8'), 'by' => (string) $by)
        : null)['reason'];
}

/**
 * The release of an address as this request keeps it.
 *
 * @param int        $ship_to_id
 * @param array|null $release reason and by, null to read
 * @return array reason and by
 */
function pg_order_proof_ship_released($ship_to_id, $release = null)
{
    static $releases = array();

    if ($release !== null) {
        $releases[(int) $ship_to_id] = $release;
    }

    return $releases[(int) $ship_to_id] ?? array('reason' => '', 'by' => '');
}

/**
 * The activity log's line for each address whose lines were shipped before
 * their proof was approved, with the reason.
 *
 * @param int   $order_id
 * @param array $lines pg_order_proof_ship_lines(), those sent
 */
function pg_order_proof_ship_log($order_id, array $lines)
{
    $addresses = array();

    foreach ($lines as $line) {
        if (pg_order_proof_ship_release($line['ship_to_id']) !== '') {
            $addresses[$line['ship_to_id']][] = $line;
        }
    }

    foreach ($addresses as $ship_to_id => $sent) {
        log_activity(lang(array(
            'string' => 'Order ({var:1}) was shipped before the proof of {var:2} was approved. Reason: {var:3}',
            'vars' => array(db_value("SELECT order_number FROM orders WHERE id = '" . (int) $order_id . "'"), pg_order_proof_ship_names($sent), pg_order_proof_ship_release($ship_to_id)),
        )), pg_order_proof_ship_released($ship_to_id)['by']);
    }
}
