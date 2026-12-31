<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the order kind's ship action (ws_change_types(), changes.php):
 * "Mark as shipped" for one shipping address of an order, proposed on a card
 * and written as View Order's button writes it (pg_order_ship_mark_read(),
 * pg_order_ship_mark_request(), update_order()): every line of the address
 * shipped in full, less what a pack closed short left out, the ship date, and the tracking numbers with a carrier
 * for each. update_order() mails the customer where the shop does on
 * shipping, so the action is tier 3 (agent_tiers.php) and its card says so.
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
 * The parcels of a ship action as the field keeps them: a list of number and
 * carrier ('' for the carrier the shipping method names). Each item is a
 * number, "number carrier" is not split; an object or a list gives number and
 * carrier. Numbers come once, in the order given. Null when the value cannot
 * be one. Pure.
 *
 * @param mixed $value a list, a JSON list in a string, or numbers separated
 *                     by commas or lines
 * @param array $limit [at most, longest number]
 * @return array[]|null
 */
function ws_order_ship_parcels_value($value, $limit)
{
    if (is_string($value) && (substr(ltrim($value), 0, 1) === '[')) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : $value;
    }

    if (is_object($value) || (!is_array($value) && !is_scalar($value) && ($value !== null))) {
        return null;
    }

    $most = (int) ($limit[0] ?? 20);
    $longest = (int) ($limit[1] ?? 100);
    $out = array();
    $seen = array();

    foreach ((is_array($value) ? $value : preg_split('/[\r\n,]+/', (string) $value)) as $item) {
        if (is_array($item)) {
            $number = $item['number'] ?? ($item[0] ?? '');
            $carrier = $item['carrier'] ?? ($item[1] ?? '');
        } else {
            $number = $item;
            $carrier = '';
        }

        if (!is_scalar($number) || !is_scalar($carrier)) {
            return null;
        }

        $number = trim(preg_replace('/\s+/u', ' ', (string) $number));
        $carrier = trim(preg_replace('/\s+/u', ' ', (string) $carrier));

        if ($number === '') {
            continue;
        }

        // A carrier the parcel row keeps: 20 characters.
        if ((mb_strlen($number) > $longest) || (mb_strlen($carrier) > 20)) {
            return null;
        }

        if (isset($seen[$number])) {
            continue;
        }

        $seen[$number] = true;
        $out[] = array('number' => $number, 'carrier' => $carrier);
    }

    return (count($out) > $most) ? null : $out;
}

/**
 * The parcels as a card and a decision show them: "number (carrier)". Pure
 * but for lang().
 *
 * @param mixed $parcels ws_order_ship_parcels_value()
 * @return string
 */
function ws_order_ship_parcels_text($parcels)
{
    $parts = array();

    foreach ((array) $parcels as $parcel) {
        if (!is_array($parcel) || ((string) ($parcel['number'] ?? '') === '')) {
            continue;
        }

        $carrier = (string) ($parcel['carrier'] ?? '');
        $parts[] = (string) $parcel['number'] . (($carrier !== '') ? ' (' . $carrier . ')' : '');
    }

    return $parts ? implode(', ', $parts) : lang('(empty)');
}

/**
 * An address of the order as a refusal names it, its id first so a model
 * can name it in address_id: with the name alone, as others may read the
 * refusal. Or as the card shows it to a person: the name and the city. Pure.
 *
 * @param array $address ship_tos row: id, first_name, last_name, company, city
 * @param bool  $with_id
 * @return string
 */
function ws_order_ship_address_label($address, $with_id = true)
{
    $name = pg_person_name($address['first_name'] ?? '', $address['last_name'] ?? '', $address['country'] ?? '');
    $name = ($name !== '') ? $name : trim((string) ($address['company'] ?? ''));

    if (!$with_id) {
        $where = trim(implode(', ', array_filter(array($name, trim((string) ($address['city'] ?? ''))), 'strlen')));

        return ($where !== '') ? $where : '#' . (int) ($address['id'] ?? 0);
    }

    return (int) ($address['id'] ?? 0) . (($name !== '') ? ' (' . $name . ')' : '');
}

/**
 * The address a ship action is for: the one it names, else the order's only
 * one; 0 when it cannot be told. Pure.
 *
 * @param array $values    the action's fields
 * @param array $addresses the order's ship_tos rows: id
 * @return int
 */
function ws_order_ship_address_id($values, $addresses)
{
    $given = (int) ($values['address_id'] ?? 0);

    if ($given > 0) {
        return $given;
    }

    return (count($addresses) === 1) ? (int) $addresses[0]['id'] : 0;
}

/**
 * Why a ship action cannot be proposed or applied as it stands, by what it
 * names and the order's addresses, or ''. Whether the address still has a
 * line to ship is View Order's own rule (pg_order_ship_mark_read()),
 * checked against the database by ws_order_ship_check(). Pure but for lang().
 *
 * @param string $status    orders.status
 * @param array  $addresses the order's ship_tos rows: id, first_name,
 *                          last_name, company, city
 * @param array  $values    the action's fields: address_id, parcels, ship_date
 * @param string $today     Y-m-d
 * @return string
 */
function ws_order_ship_refusal($status, $addresses, $values, $today)
{
    if ((string) $status === 'cancelled') {
        return lang('A cancelled order does not ship.');
    }

    $addresses = array_values((array) $addresses);

    if (!$addresses) {
        return lang('This order has no shipping address to mark as shipped.');
    }

    $labels = implode(', ', array_map('ws_order_ship_address_label', $addresses));
    $address_id = ws_order_ship_address_id($values, $addresses);

    if ($address_id === 0) {
        return lang(array('string' => 'This order ships to more than one address: name one in address_id ({var:1}).', 'vars' => $labels));
    }

    if (!in_array($address_id, array_map('intval', array_column($addresses, 'id')), true)) {
        return lang(array('string' => 'That address is not one of this order\'s: {var:1}.', 'vars' => $labels));
    }

    foreach ((array) ($values['parcels'] ?? array()) as $parcel) {
        $refusal = pg_tracking_number_refusal((string) ($parcel['number'] ?? ''));

        if ($refusal !== '') {
            return $refusal;
        }
    }

    $date = (string) ($values['ship_date'] ?? '');

    if (($date !== '') && ($date > (string) $today)) {
        return lang('A shipment cannot be marked shipped on a day after today.');
    }

    return '';
}

/**
 * The update_order() recipient a ship action sends: what "Mark as shipped"
 * sends (every line of the address shipped in full), on the given ship date
 * or today, with each tracking number and the carrier chosen for it (the
 * carrier's key where the store knows it, else the name as typed; none
 * leaves the parcel's own). Pure but for the carrier list.
 *
 * @param array  $mark   pg_order_ship_mark_read(): recipient, items
 * @param array  $values the action's fields: parcels, ship_date
 * @param string $today  Y-m-d
 * @return array
 */
function ws_order_ship_request($mark, $values, $today)
{
    $numbers = array();

    foreach ((array) ($values['parcels'] ?? array()) as $parcel) {
        $carrier = trim((string) ($parcel['carrier'] ?? ''));
        $numbers[] = ($carrier === '')
            ? (string) $parcel['number']
            : array('number' => (string) $parcel['number'], 'carrier' => pg_shipment_carrier_value($carrier));
    }

    $date = (string) ($values['ship_date'] ?? '');

    return pg_order_ship_mark_request($mark['recipient'], $mark['items'], ($date !== '') ? $date : (string) $today, $numbers);
}

/**
 * The card's line about the customer's e-mail: said only where the shop
 * mails a shipment (an "Order Shipped" e-mail is on), the order has an
 * address to mail and is not a marketplace's, whose buyer the marketplace
 * tells. Pure but for lang().
 *
 * @param string $status pg_order_shipped_mail_status()
 * @param bool   $mails  pg_order_cancellation_mails_customer() of the order
 * @param string $address pg_order_ship_mail_address() of the order
 * @return string
 */
function ws_order_ship_mail_warning_of($status, $mails, $address)
{
    return (((string) $status === 'ready') && $mails && ((string) $address !== '')) ? lang('The customer is told by e-mail.') : '';
}

/**
 * Loads what View Order's mark uses: the mark's functions and update_order().
 */
function ws_order_ship_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    if (!function_exists('update_order')) {
        require_once(PG_FUNCTIONS_DIR . '/update_order.php');
    }
}

/**
 * The order's shipping addresses, oldest first.
 *
 * @param int $order_id
 * @return array[] id, first_name, last_name, company, city, country
 */
function ws_order_ship_addresses($order_id)
{
    $rows = db_items("SELECT id, first_name, last_name, company, city, country FROM ship_tos
        WHERE order_id = '" . (int) $order_id . "' ORDER BY id");

    return is_array($rows) ? $rows : array();
}

/**
 * The ship action's list as it is stored: the address it is for written in,
 * where the order has one only, so the card names it.
 *
 * @param array $record the order
 * @param array $list   [name, from, to]
 * @return array
 */
function ws_order_ship_fill($record, $list)
{
    foreach ($list as $item) {
        if ($item['name'] === 'address_id') {
            return $list;
        }
    }

    $addresses = ws_order_ship_addresses((int) $record['id']);

    if (count($addresses) === 1) {
        array_unshift($list, array('name' => 'address_id', 'from' => null, 'to' => (int) $addresses[0]['id']));
    }

    return $list;
}

/**
 * Whether the address takes the ship action: it is offered the mark, or
 * nothing of it is in the shop and nothing was counted, and the action tells
 * a tracking number, which is recorded wherever it is told. Pure.
 *
 * @param array $mark   pg_order_ship_mark_read(): items, offered, rest, not_in
 * @param array $values the action's fields: parcels
 * @return bool
 */
function ws_order_ship_takes($mark, $values)
{
    if ($mark['rest']) {
        return false;
    }

    return $mark['offered']
        || ($mark['not_in'] && !empty($values['parcels']) && !array_filter(array_column($mark['items'], 'show_shipped_quantity')));
}

/**
 * Why the ship action cannot be proposed or applied now, or '': its own
 * rules, then View Order's (the address still has a line to ship and the
 * order has no tracking number yet), read again. The rest of a pack closed
 * short is left to that screen: a card proposed for its box and applied after
 * the box was marked would mail the customer about it twice.
 *
 * @param array $record the order
 * @param array $values address_id, parcels, ship_date
 * @return string
 */
function ws_order_ship_check($record, $values)
{
    $addresses = ws_order_ship_addresses((int) $record['id']);
    $refusal = ws_order_ship_refusal((string) $record['status'], $addresses, $values, date('Y-m-d'));

    if ($refusal !== '') {
        return $refusal;
    }

    ws_order_ship_load();

    $mark = pg_order_ship_mark_read((int) $record['id'], ws_order_ship_address_id($values, $addresses));

    if (!is_array($mark) || !ws_order_ship_takes($mark, $values)) {
        return pg_order_ship_mark_refused_text($mark);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

    return pg_order_proof_ship_check((int) $record['id'], array(ws_order_ship_request($mark, $values, date('Y-m-d'))))['refusal'];
}

/**
 * Marks the address shipped through View Order's own write.
 *
 * @param array $viewer
 * @param array $record the order
 * @param array $values address_id, parcels, ship_date
 * @return array ok, error, id
 */
function ws_order_ship_write($viewer, $record, $values)
{
    ws_order_ship_load();

    // One mark of an order at a time: the panel's button may be marking it.
    if (!pg_order_ship_mark_lock((int) $record['id'])) {
        return array('ok' => false, 'error' => lang('The order could not be marked shipped.'), 'id' => 0);
    }

    $refusal = ws_order_ship_check($record, $values);

    if ($refusal !== '') {
        pg_order_ship_mark_unlock((int) $record['id']);

        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    $address_id = ws_order_ship_address_id($values, ws_order_ship_addresses((int) $record['id']));
    $mark = pg_order_ship_mark_read((int) $record['id'], $address_id);
    $outcome = update_order(array('order' => array(
        'id'         => (int) $record['id'],
        'recipients' => array(ws_order_ship_request($mark, $values, date('Y-m-d'))),
    )));
    pg_order_ship_mark_unlock((int) $record['id']);

    if (!is_array($outcome) || (($outcome['status'] ?? '') !== 'success')) {
        return array('ok' => false, 'error' => is_array($outcome) && ((string) ($outcome['message'] ?? '') !== '') ? (string) $outcome['message'] : lang('The order could not be marked shipped.'), 'id' => 0);
    }

    ws_change_log(lang(array('string' => 'Order ({var:1}) was marked as shipped in the Workspace, on Claude\'s proposal.', 'vars' => $record['order_number'])));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id']);
}

/**
 * A ship action's field as the card shows it, or null for any other.
 *
 * @param string $type
 * @param string $name
 * @param mixed  $value
 * @return string|null
 */
function ws_order_ship_show($type, $name, $value)
{
    if ($type !== 'order') {
        return null;
    }

    if ($name === 'parcels') {
        return ws_order_ship_parcels_text($value);
    }

    if (($name === 'address_id') && ((int) $value > 0)) {
        $address = db_item("SELECT id, first_name, last_name, company, city, country FROM ship_tos WHERE id = '" . (int) $value . "'");

        return is_array($address) ? ws_order_ship_address_label($address, false) : (string) (int) $value;
    }

    return null;
}

/**
 * The card's line about the customer's e-mail for an order, after what is
 * to be taken out of a packed box first and the units that are not in the
 * shop yet.
 *
 * @param int $order_id
 * @param int $address_id the address that is shipped, 0 for every one of
 *                        the order's, each named
 * @return string
 */
function ws_order_ship_mail_warning($order_id, $address_id = 0)
{
    ws_order_ship_load();

    $order = db_item("SELECT id, contact_id, billing_email_address, " . (pg_schema_has('orders', 'type') ? 'type' : "'' AS type") . " FROM orders WHERE id = '" . (int) $order_id . "'");

    $order = is_array($order) ? $order : array();

    $lines = array();
    $addresses = array_filter(ws_order_ship_addresses((int) $order_id), function ($address) use ($address_id) {
        return ((int) $address_id <= 0) || ((int) $address['id'] === (int) $address_id);
    });

    foreach ($addresses as $address) {
        $mark = pg_order_ship_mark_read((int) $order_id, (int) $address['id']);
        $texts = array_filter(array((string) ($mark['ask'] ?? ''), pg_units_waiting_text($mark['waits'] ?? 0)), 'strlen');

        if ($texts) {
            $lines[] = ((count($addresses) > 1) ? ws_order_ship_address_label($address, false) . ': ' : '') . implode(' ', $texts);
        }
    }

    $lines[] = ws_order_ship_mail_warning_of(pg_order_shipped_mail_status(), pg_order_cancellation_mails_customer($order), pg_order_ship_mail_address($order));

    return implode(' ', array_filter($lines, 'strlen'));
}
