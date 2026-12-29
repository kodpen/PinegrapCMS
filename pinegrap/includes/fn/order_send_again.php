<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Send again" on View Order: goods of a delivered order that arrived
 * broken, were lost or were the wrong ones go out once more at no price, on
 * an order of their own that names the first one (orders.follows_order_id,
 * orders.follows_kind). Here is what may be sent again and what is refused,
 * the dialog, the line under the heading of both orders, and the mail that
 * tells the customer a parcel comes again.
 *
 * Nothing here checks who is asking: View Order lets in staff who manage
 * commerce (validate_ecommerce_access()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');

/** The longest text "Another reason" takes. */
define('PG_ORDER_SEND_AGAIN_NOTE_LENGTH', 500);

/* ---------------------------------------------------------------------------
   What may be sent again
   --------------------------------------------------------------------------- */

/**
 * Why nothing of an order can be sent again, whatever its lines. Pure but
 * for lang().
 *
 * @param array $order       orders row: status, type, billing_email_address,
 *                           billing_first_name
 * @param bool  $marketplace a marketplace sold it (its package is on file)
 * @return string plain text, '' when it can
 */
function pg_order_send_again_refusal(array $order, $marketplace)
{
    if ($marketplace || ((string) ($order['type'] ?? '') === 'marketplace')) {
        return lang('A marketplace sold this order: goods are sent again from the marketplace\'s own panel.');
    }

    if (!in_array((string) ($order['status'] ?? ''), array('complete', 'exported'), true)) {
        return lang('Only goods of a completed order can be sent again.');
    }

    if (pg_privacy_order_erased($order)) {
        return lang('The customer of this order was erased, so there is nobody to send the goods to.');
    }

    return '';
}

/**
 * Whether a marketplace's package is on file for an order.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_send_again_marketplace($order_id)
{
    return pg_schema_has('marketplace_order_map', 'order_id')
        && (bool) db_value("SELECT id FROM marketplace_order_map WHERE order_id = '" . (int) $order_id . "' LIMIT 1");
}

/**
 * How many of a line may be sent again, and why none may. A gift card and a
 * ticket are codes that went by e-mail: the first ones still work, and a
 * second order would issue others. Pure but for lang().
 *
 * @param array $line gift_card, ticket, quantity, sent (null when nobody
 *                    recorded it), refunded, goods_left (the address's goods
 *                    left the shop)
 * @return array most (int), why (plain text, '' when most is above 0)
 */
function pg_order_send_again_most(array $line)
{
    if (!empty($line['gift_card'])) {
        return array('most' => 0, 'why' => lang('A gift card is a code sent by e-mail; the one issued still works.'));
    }

    if (!empty($line['ticket'])) {
        return array('most' => 0, 'why' => lang('A ticket is a code sent by e-mail; the one issued still works.'));
    }

    if (isset($line['sent'])) {
        $most = min((int) $line['quantity'], (int) $line['sent']);
    } else {
        $most = empty($line['goods_left']) ? 0 : max(0, (int) $line['quantity'] - (int) ($line['refunded'] ?? 0));
    }

    return array('most' => max(0, $most), 'why' => ($most > 0) ? '' : lang('Not sent yet'));
}

/**
 * Whether goods of an order may have left the shop: units were recorded, a
 * parcel has a number, or the day of dispatch has come. One read for the
 * button; what each line allows is read when the dialog is asked for.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_send_again_any_left($order_id)
{
    return (bool) db_value("SELECT ship_tos.id FROM ship_tos
        WHERE (ship_tos.order_id = '" . (int) $order_id . "')
            AND (((ship_tos.ship_date > '1970-01-01') AND (ship_tos.ship_date <= '" . e(date('Y-m-d')) . "'))
                OR EXISTS (SELECT 1 FROM order_items WHERE (order_items.ship_to_id = ship_tos.id) AND (order_items.shipped_quantity > 0))
                OR EXISTS (SELECT 1 FROM shipping_tracking_numbers WHERE (shipping_tracking_numbers.ship_to_id = ship_tos.id) AND (TRIM(shipping_tracking_numbers.number) != '')))
        LIMIT 1");
}

/**
 * The deliveries of an order with the lines of each. A line without a
 * delivery (a download, a service) is none of a parcel's, so it is not here.
 *
 * @param int $order_id
 * @return array ship_to_id => address (the ship_tos row), most (units that
 *               may be sent again), lines (order item id => the line of
 *               pg_return_order_lines() with ticket, goods_left, most, why,
 *               stock_parts)
 */
function pg_order_send_again_deliveries($order_id)
{
    $order_id = (int) $order_id;
    $lines = array_filter(pg_return_order_lines($order_id), function ($line) {
        return $line['ship_to_id'] > 0;
    });

    if (!$lines) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $in = implode(',', array_unique(array_map('intval', array_column($lines, 'ship_to_id'))));
    $units = pg_orders_units_to_send(array($order_id))[$order_id] ?? array();
    $tickets = array_column((array) db_items(
        "SELECT order_items.id, order_items.calendar_event_id, calendar_events.reservations"
            . (pg_schema_has('products', 'gives_tickets') ? ", products.gives_tickets" : "") . "
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        LEFT JOIN calendar_events ON calendar_events.id = order_items.calendar_event_id
        WHERE order_items.id IN (" . implode(',', array_map('intval', array_keys($lines))) . ")"), null, 'id');
    $deliveries = array();

    foreach ((array) db_items("SELECT * FROM ship_tos WHERE (order_id = '" . $order_id . "') AND (id IN (" . $in . ")) ORDER BY id") as $address) {
        $state = pg_return_delivery_state($order_id, (int) $address['id']);
        $deliveries[(int) $address['id']] = array(
            'address'    => $address,
            'goods_left' => !empty($state['goods_left']),
            'most'       => 0,
            'lines'      => array(),
        );
    }

    foreach ($lines as $id => $line) {
        $to = (int) $line['ship_to_id'];

        if (!isset($deliveries[$to])) {
            continue;
        }

        $line['ticket'] = pg_event_tickets_line_gives($tickets[$id] ?? array());
        $line['goods_left'] = $deliveries[$to]['goods_left'];
        $line['refunded'] = (int) ($units[$id]['refunded'] ?? 0);
        $line += pg_order_send_again_most($line);

        $deliveries[$to]['lines'][$id] = $line;
        $deliveries[$to]['most'] += $line['most'];
    }

    $wanted = array();

    foreach ($deliveries as $delivery) {
        foreach ($delivery['lines'] as $id => $line) {
            if ($line['most'] > 0) {
                $wanted[$id] = (int) $line['product_id'];
            }
        }
    }

    foreach (pg_order_send_again_stock_parts($order_id, $wanted) as $id => $parts) {
        $deliveries[(int) $lines[$id]['ship_to_id']]['lines'][$id]['stock_parts'] = $parts;
    }

    return array_filter($deliveries, function ($delivery) {
        return (bool) $delivery['lines'];
    });
}

/**
 * What a unit of each line takes from the stock: the product itself, a set as
 * the parts it goes out with (pg_bundle_items_to_send()).
 *
 * @param int   $order_id the order the goods were first sold with
 * @param int[] $products order item id => product id
 * @return array order item id => list of product_id, name, each (units of it
 *               in one of the line), stock (null when it is not counted)
 */
function pg_order_send_again_stock_parts($order_id, array $products)
{
    $sets = pg_bundle_ids_among($products);
    $each = array();

    foreach ($products as $id => $product_id) {
        $each[$id] = array($product_id => 1);

        if (isset($sets[$product_id])) {
            $each[$id] = array();

            foreach (pg_bundle_items_to_send(array('follows_order_id' => $order_id, 'follows_kind' => 'resend_other'), $product_id) as $part) {
                $each[$id][(int) $part['product_id']] = ($each[$id][(int) $part['product_id']] ?? 0) + max(1, (int) $part['quantity']);
            }
        }
    }

    $ids = array();

    foreach ($each as $units) {
        $ids += $units;
    }

    $rows = $ids ? array_column((array) db_items(
        "SELECT id, name, short_description, inventory, inventory_quantity FROM products WHERE id IN (" . implode(',', array_map('intval', array_keys($ids))) . ")"), null, 'id') : array();
    $parts = array();

    foreach ($each as $id => $units) {
        foreach (array_intersect_key($units, $rows) as $product_id => $quantity) {
            $row = $rows[$product_id];
            $title = trim((string) $row['short_description']);
            $parts[$id][] = array(
                'product_id' => $product_id,
                'name'       => ($title !== '') ? $title : (string) $row['name'],
                'each'       => $quantity,
                'stock'      => !empty($row['inventory']) ? (int) $row['inventory_quantity'] : null,
            );
        }
    }

    return $parts;
}

/**
 * How many of a line the stock covers now, a set by its scarcest part. Pure.
 *
 * @param array $parts pg_order_send_again_stock_parts()'s, of one line
 * @return int|null null when nothing of it is counted
 */
function pg_order_send_again_stock(array $parts)
{
    $covered = array();

    foreach ($parts as $part) {
        if ($part['stock'] !== null) {
            $covered[] = (int) floor(max(0, $part['stock']) / max(1, $part['each']));
        }
    }

    return $covered ? min($covered) : null;
}

/**
 * The products the stock does not cover, the lines taken together. Pure.
 *
 * @param array $wanted list of quantity, parts (pg_order_send_again_stock_parts()'s)
 * @return array product id => name, stock (what there is of it)
 */
function pg_order_send_again_short(array $wanted)
{
    $units = array();
    $short = array();

    foreach ($wanted as $line) {
        foreach ($line['parts'] as $part) {
            $id = (int) $part['product_id'];
            $units[$id] = ($units[$id] ?? 0) + $line['quantity'] * $part['each'];

            if (($part['stock'] !== null) && ($units[$id] > max(0, $part['stock']))) {
                $short[$id] = array('name' => $part['name'], 'stock' => max(0, $part['stock']));
            }
        }
    }

    return $short;
}

/**
 * The pieces of a line that can be named one by one: those with a product
 * form of their own (the name engraved on each of three cups). Pure.
 *
 * @param array $line forms (0 none, 1 one for the line), quantity
 * @return int[]
 */
function pg_order_send_again_pieces(array $line)
{
    return ((int) ($line['forms'] ?? 0) > 1) ? range(1, (int) $line['forms']) : array();
}

/**
 * What a sent form asks for, checked against the order as it is now. Pure
 * but for lang() and the piece list.
 *
 * @param array $sent       send_again_ship_to, send_again_qty (order item id
 *                          => quantity), send_again_piece (order item id =>
 *                          pieces), send_again_kind, send_again_note
 * @param array $deliveries pg_order_send_again_deliveries()
 * @return array errors (field => plain text), ship_to_id, kind, note, lines
 *               (list of order_item_id, quantity, pieces: int[], null when
 *               the whole line's answers go along)
 */
function pg_order_send_again_check(array $sent, array $deliveries)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    $text = function ($key) use ($sent) {
        return is_scalar($sent[$key] ?? null) ? trim((string) $sent[$key]) : '';
    };
    $out = array('errors' => array(), 'ship_to_id' => (int) $text('send_again_ship_to'), 'kind' => $text('send_again_kind'), 'note' => '', 'lines' => array());

    if (!isset($deliveries[$out['ship_to_id']])) {
        $out['errors']['send_again_ship_to'] = lang('Choose the delivery whose goods are sent again.');

        return $out;
    }

    $lines = $deliveries[$out['ship_to_id']]['lines'];
    $ticked = is_array($sent['send_again_piece'] ?? null) ? $sent['send_again_piece'] : array();
    $quantities = pg_return_pieces_quantities(
        (is_array($sent['send_again_qty'] ?? null) ? $sent['send_again_qty'] : array()) + array_fill_keys(array_keys($ticked), ''), $ticked);

    foreach ($quantities as $id => $quantity) {
        $quantity = is_scalar($quantity) ? trim((string) $quantity) : '';

        if (in_array($quantity, array('', '0'), true)) {
            continue;
        }

        if (!isset($lines[$id])) {
            $out['errors']['send_again_qty'] = lang('That line is not in the chosen delivery. Reload the page and try again.');
            break;
        }

        $line = $lines[$id];

        if (!preg_match('/^\d{1,9}$/D', $quantity) || ((int) $quantity > $line['most'])) {
            $out['errors']['send_again_qty'] = $line['name'] . ': ' . (($line['most'] > 0)
                ? lang(array('string' => 'at most {var:1} can be sent again.', 'vars' => array($line['most'])))
                : $line['why']);
            break;
        }

        $quantity = (int) $quantity;
        $pieces = pg_order_send_again_pieces($line);
        $said = pg_return_pieces_list($ticked[$id] ?? array());

        if ($pieces && (count($pieces) === $quantity) && !$said) {
            $said = $pieces;
        }

        if ($pieces && (array_diff($said, $pieces) || (count($said) !== min($quantity, count($pieces))))) {
            $out['errors']['send_again_qty'] = lang(array('string' => '{var:1}: tick which pieces are sent again, as many as the quantity ({var:2}).', 'vars' => array($line['name'], $quantity)));
            break;
        }

        $out['lines'][] = array('order_item_id' => (int) $id, 'quantity' => $quantity, 'pieces' => $pieces ? $said : null);
    }

    if (!$out['errors'] && !$out['lines']) {
        $out['errors']['send_again_qty'] = lang('Enter how many of at least one line are sent again.');
    }

    if (!isset(pg_order_send_again_reasons()[$out['kind']])) {
        $out['errors']['send_again_kind'] = lang('Choose why the goods are sent again.');
    } elseif ($out['kind'] === 'resend_other') {
        $out['note'] = (string) preg_replace('/\s+/u', ' ', $text('send_again_note'));

        if ($out['note'] === '') {
            $out['errors']['send_again_note'] = lang('Write the reason.');
        } elseif (mb_strlen($out['note'], 'UTF-8') > PG_ORDER_SEND_AGAIN_NOTE_LENGTH) {
            $out['errors']['send_again_note'] = lang(array('string' => 'The reason can be at most {var:1} characters long.', 'vars' => array(PG_ORDER_SEND_AGAIN_NOTE_LENGTH)));
        }
    }

    return $out;
}

/**
 * The boxes of "Change", as their ship_tos columns.
 *
 * @return string[]
 */
function pg_order_send_again_address_columns()
{
    return array('first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'zip_code', 'country', 'phone_number');
}

/**
 * A typed address, checked. Pure but for lang() and the column widths.
 *
 * @param mixed $typed  column => text
 * @param array $first  the first order's ship_tos row
 * @param array $states the states of the typed country: code, name
 * @return array errors (field => plain text), changed (columns to write over
 *               the first address, empty when it is the same)
 */
function pg_order_send_again_address(array $typed, array $first, array $states)
{
    $country = $typed['country'] ?? '';
    $widths = pg_address_text_fields($country);
    $errors = array();
    $address = array();
    $changed = array();

    foreach (pg_order_send_again_address_columns() as $column) {
        $address[$column] = is_scalar($typed[$column] ?? null) ? trim((string) $typed[$column]) : '';

        if (isset($widths[$column]) && (mb_strlen($address[$column], 'UTF-8') > $widths[$column][0])) {
            $errors['send_again_address'] = lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array($widths[$column][1], $widths[$column][0])));
        }
    }

    if ($address['zip_code'] !== trim((string) ($first['zip_code'] ?? ''))) {
        $address['zip_code'] = pg_address_postcode_tidy($address['zip_code'], $country);
    }

    foreach ($states as $state) {
        if (pg_state_is($state, $address['state'])) {
            $address['state'] = (string) $state['code'];
            $states = array();
            break;
        }
    }

    foreach (array(
        'address_1' => lang('Address 1 is required.'),
        'city'      => pg_address_required_error('city', $country),
        'country'   => lang('Country is required.')) as $column => $message) {
        if ($address[$column] === '') {
            $errors['send_again_address'] = $errors['send_again_address'] ?? $message;
        }
    }

    if (!$errors && $states) {
        $errors['send_again_address'] = pg_address_required_error('state', $country);
    } elseif (!$errors && (($address['first_name'] . $address['last_name'] . $address['company']) === '')) {
        $errors['send_again_address'] = lang('Enter a name or a company.');
    } elseif (!$errors && ($address['phone_number'] !== '') && ($address['phone_number'] !== trim((string) ($first['phone_number'] ?? '')))
        && !pg_phone_number_can_exist($address['phone_number'])) {
        $errors['send_again_address'] = lang(array('string' => '{var:1} is not a phone number: digits, spaces and + - ( ) only, 4 to 15 digits.', 'vars' => array($widths['phone_number'][1])));
    }

    foreach ($address as $column => $value) {
        if ($value !== trim((string) ($first[$column] ?? ''))) {
            $changed = $address;
        }
    }

    return array('errors' => $errors, 'changed' => $errors ? array() : $changed);
}

/**
 * The ship_tos columns a changed address writes: the address, checked by no
 * service yet, its district, and the method that carries every product
 * there (pg_subscription_address_method()), none when they differ.
 *
 * @param array $changed     pg_order_send_again_address()
 * @param array $first       the first order's ship_tos row
 * @param int[] $product_ids
 * @return array column => value
 */
function pg_order_send_again_recipient(array $changed, array $first, array $product_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_address.php');

    $methods = array();

    foreach (array_unique(array_map('intval', $product_ids)) as $product_id) {
        $method = pg_subscription_address_method($product_id, $changed, $first);
        $methods[$method['shipping_method_id']] = $method;
    }

    $columns = $changed + array('address_verified' => 0, 'address_type' => '')
        + ((count($methods) === 1) ? reset($methods) : array('shipping_method_id' => 0, 'shipping_method_code' => ''));

    if (pg_ship_to_district_ready()) {
        $columns['district'] = pg_ship_to_district_value('', $changed['city'], $changed['country'], false);
    }

    return $columns;
}

/* ---------------------------------------------------------------------------
   Which orders follow which
   --------------------------------------------------------------------------- */

/**
 * The newest order that follows an order. The dialog carries it, so a form
 * sent twice, or left open while a colleague sent the goods, is noticed.
 *
 * @param int $order_id
 * @return int 0 when none does
 */
function pg_order_send_again_newest($order_id)
{
    return (int) db_value("SELECT MAX(id) FROM orders WHERE (follows_order_id = '" . (int) $order_id . "') AND (follows_order_id > 0)");
}

/* ---------------------------------------------------------------------------
   The dialog
   --------------------------------------------------------------------------- */

/**
 * The countries as options by their code, in the reader's language.
 *
 * @param string $code the chosen country's code
 * @return string HTML
 */
function pg_order_send_again_countries($code)
{
    $rows = array();

    foreach ((array) db_items("SELECT name, code FROM countries") as $row) {
        $rows[] = array('id' => $row['code'], 'label' => pg_geo_country_label($row['name'], $row['code']), 'default_selected' => 0);
    }

    return pg_country_select_options(pg_geo_sort_by_label($rows), $code);
}

/**
 * One line of the dialog: its name, what was sent, the quantity box, and the
 * pieces that differ. Pure but for lang().
 *
 * @param array $line     pg_order_send_again_deliveries()'s line
 * @param mixed $quantity the quantity typed before, '' for none
 * @param int[] $ticked   the pieces ticked before
 * @return string HTML
 */
function pg_order_send_again_line_html(array $line, $quantity, array $ticked)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_sent.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    $id = (int) $line['id'];
    $meta = array_filter(array((string) $line['code'], ($line['why'] !== '') ? $line['why'] : pg_return_sent_text($line)), 'strlen');
    $pieces = '';

    if ($line['most'] > 0) {
        $meta[] = lang(array('string' => 'at most {var:1}', 'vars' => array($line['most'])));
        $stock = pg_order_send_again_stock($line['stock_parts'] ?? array());

        if ($stock !== null) {
            $meta[] = lang(array('string' => 'In stock: {var:1}', 'vars' => array($stock)));
        }

        foreach (pg_order_send_again_pieces($line) as $piece) {
            $field = 'send_again_piece_' . $id . '_' . $piece;
            $pieces .= '<div class="d-flex align-items-start gap-3 mt-2">
                <input type="checkbox" class="pg-checkbox" id="' . $field . '" name="send_again_piece[' . $id . '][]" value="' . $piece . '"' . (in_array($piece, $ticked, true) ? ' checked' : '') . '>
                <label class="small text-break min-w-0" for="' . $field . '">' . h(pg_return_piece_label($line, $piece)) . '</label>
            </div>';
        }
    }

    return '<div class="pg-card-inner-row align-items-start">
        <div class="flex-grow-1 min-w-0">
            <label class="pg-list-row-title d-block text-break" for="send_again_qty_' . $id . '">' . h($line['name']) . '</label>
            <div class="pg-text-meta text-break" id="send_again_qty_' . $id . '_help">' . h(implode(' · ', $meta)) . '</div>' . $pieces . '
        </div>
        <input type="number" class="form-control flex-shrink-0" style="width:5.5rem" id="send_again_qty_' . $id . '" name="send_again_qty[' . $id . ']" min="0" max="' . (int) $line['most'] . '" step="1" inputmode="numeric" value="' . h((string) $quantity) . '" placeholder="0" aria-describedby="send_again_qty_' . $id . '_help"' . (($line['most'] > 0) ? '' : ' disabled') . '>
    </div>';
}

/**
 * The address of a delivery, to read, with the boxes "Change" opens.
 *
 * @param int   $ship_to_id
 * @param array $address the ship_tos row
 * @param mixed $typed   the address sent before, null when none was
 * @return string HTML
 */
function pg_order_send_again_address_html($ship_to_id, array $address, $typed)
{
    $open = is_array($typed);
    $values = $open ? $typed : $address;
    $widths = pg_address_text_fields();
    $spans = array('company' => 12, 'address_1' => 12, 'address_2' => 12, 'zip_code' => 4);
    $boxes = '';
    $country = is_scalar($values['country'] ?? null) ? (string) $values['country'] : '';

    foreach (pg_order_send_again_address_columns() as $column) {
        $id = 'send_again_' . $column . '_' . (int) $ship_to_id;
        $name = 'send_again_address[' . $column . ']';
        $value = is_scalar($values[$column] ?? null) ? (string) $values[$column] : '';
        // The city, the state and the zip follow the address's country, as in the checkout.
        $label = in_array($column, array('city', 'state', 'zip_code'), true)
            ? pg_address_labels_html($widths[$column][1], ($column === 'zip_code') ? 'zip' : $column, 'send_again_address[country]', $country)
            : array('text' => h(($column === 'country') ? lang('Country') : $widths[$column][1]), 'attrs' => '');
        $required = in_array($column, array('address_1', 'city', 'country'), true) ? ' required' : '';
        $boxes .= '<div class="col-12 md:col-' . ($spans[$column] ?? 6) . '">
            <label class="form-label" for="' . $id . '"' . $label['attrs'] . '>' . $label['text'] . '</label>'
            . (($column === 'country')
                ? '<select class="form-control" id="' . $id . '" name="' . $name . '"' . $required . '>' . pg_order_send_again_countries($value) . '</select>'
                : '<input type="text" class="form-control" id="' . $id . '" name="' . $name . '" value="' . h($value) . '" maxlength="' . (int) $widths[$column][0] . '" autocomplete="off"' . $required . '>') . '
        </div>';
    }

    return '<div class="mt-5">
        <div class="d-flex align-items-start justify-content-between gap-3">
            <div class="min-w-0">
                <div class="form-label fw-semibold">' . h(lang('Shipping address')) . '</div>
                <div data-send-again="read"' . ($open ? ' hidden' : '') . '>' . pg_order_view_address_block($address) . '</div>
            </div>
            <button type="button" class="pg-button pg-button-ghost flex-shrink-0" data-send-again="change"' . ($open ? ' hidden' : '') . '>' . h(lang('Change')) . '</button>
        </div>
        <fieldset data-send-again="address"' . ($open ? '' : ' hidden disabled') . '>
            <legend class="visually-hidden">' . h(lang('Shipping address')) . '</legend>
            <div class="row g-3">' . $boxes . '</div>
        </fieldset>
    </div>';
}

/**
 * The dialog "Send again".
 *
 * @param int   $order_id
 * @param array $deliveries pg_order_send_again_deliveries()
 * @param array $typed      the form as it was refused, empty for a new one
 * @param int   $seen       pg_order_send_again_newest()
 * @param string $send_to
 * @param array $errors     field => plain text, what the refused form was
 *                          told
 * @return string HTML
 */
function pg_order_send_again_dialog($order_id, array $deliveries, array $typed, $seen, $send_to, array $errors = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_pieces.php');

    $chosen = (int) (is_scalar($typed['send_again_ship_to'] ?? null) ? $typed['send_again_ship_to'] : 0);
    $quantities = is_array($typed['send_again_qty'] ?? null) ? $typed['send_again_qty'] : array();
    $pieces = is_array($typed['send_again_piece'] ?? null) ? $typed['send_again_piece'] : array();
    $kind = is_scalar($typed['send_again_kind'] ?? null) ? (string) $typed['send_again_kind'] : '';
    $note = is_scalar($typed['send_again_note'] ?? null) ? (string) $typed['send_again_note'] : '';

    // The first delivery something can be sent again from.
    if (!isset($deliveries[$chosen])) {
        $open = array_filter($deliveries, function ($delivery) {
            return $delivery['most'] > 0;
        });
        $chosen = (int) key($open ? $open : $deliveries);
    }

    // Told under the part it is about.
    $told = function (array $fields) use ($errors) {
        $texts = array_unique(array_filter(array_intersect_key($errors, array_flip($fields)), 'strlen'));

        return $texts ? '<div class="invalid-feedback d-block" role="alert">' . h(implode(' ', $texts)) . '</div>' : '';
    };
    $options = '';
    $parts = '';

    foreach ($deliveries as $ship_to_id => $delivery) {
        $on = ($ship_to_id === $chosen);
        $lines = '';

        foreach ($delivery['lines'] as $id => $line) {
            $quantity = $quantities[$id] ?? '';
            $lines .= pg_order_send_again_line_html($line, is_scalar($quantity) ? (string) $quantity : '', pg_return_pieces_list($pieces[$id] ?? array()));
        }

        $address = $delivery['address'];
        $options .= '<option value="' . $ship_to_id . '"' . ($on ? ' selected' : '') . '>' . h(implode(', ', array_filter(array(
            pg_person_name($address['first_name'], $address['last_name'], $address['country']) ?: (string) $address['company'],
            (string) $address['address_1'],
            (string) $address['city']), 'strlen'))) . '</option>';
        $parts .= '<fieldset data-send-again="delivery" data-delivery="' . $ship_to_id . '"' . ($on ? '' : ' hidden disabled') . '>
            <legend class="form-label fw-semibold">' . h(lang('What is sent again?')) . '</legend>
            <div class="pg-card-inner">' . $lines . '</div>' . ($on ? $told(array('_error', 'send_again_ship_to', 'send_again_qty')) : '') . '
            ' . pg_order_send_again_address_html($ship_to_id, $address, ($on && is_array($typed['send_again_address'] ?? null)) ? $typed['send_again_address'] : null) . ($on ? $told(array('send_again_address')) : '') . '
        </fieldset>';
    }

    $radios = '';

    foreach (pg_order_send_again_reasons() as $value => $label) {
        $radios .= '<div class="form-field mt-2">
            <input type="radio" class="radio" name="send_again_kind" id="send_again_' . $value . '" value="' . $value . '" required' . (($value === $kind) ? ' checked' : '') . '>
            <label for="send_again_' . $value . '">' . h($label) . '</label>
        </div>';
    }

    return '<dialog class="dialog" id="order-send-again-modal" aria-labelledby="order-send-again-modal-label" data-pg-question>
        <form class="d-contents" method="post">
            ' . get_token_field() . '
            <input type="hidden" name="id" value="' . (int) $order_id . '">
            <input type="hidden" name="send_to" value="' . h($send_to) . '">
            <input type="hidden" name="send_again_seen" value="' . (int) $seen . '">
            <div class="dialog-header">
                <h5 class="dialog-title" id="order-send-again-modal-label">' . h(lang('Send again')) . '</h5>
                <button type="button" class="btn-close" data-bs-dismiss="dialog" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            <div class="dialog-body">
                <p class="pg-text-meta">' . h(lang('A new order is made at no price. It takes stock and is shipped as any other; the customer is told by e-mail.')) . '</p>
                ' . ((count($deliveries) > 1)
                    ? '<div class="mb-5"><label class="form-label fw-semibold" for="send_again_ship_to">' . h(lang('Delivery')) . '</label>
                        <select class="form-control" id="send_again_ship_to" name="send_again_ship_to">' . $options . '</select></div>'
                    : '<input type="hidden" name="send_again_ship_to" value="' . $chosen . '">') . '
                ' . $parts . '
                <fieldset class="mt-5" data-send-again="reason">
                    <legend class="form-label fw-semibold">' . h(lang('Why?')) . '</legend>
                    ' . $radios . $told(array('send_again_kind')) . '
                    <div class="mt-3" data-send-again="note"' . (($kind === 'resend_other') ? '' : ' hidden') . '>
                        <label class="form-label" for="send_again_note">' . h(lang('The reason')) . '</label>
                        <textarea class="form-control" id="send_again_note" name="send_again_note" rows="2" maxlength="' . PG_ORDER_SEND_AGAIN_NOTE_LENGTH . '" aria-describedby="send_again_note_help"' . (($kind === 'resend_other') ? ' required' : ' disabled') . '>' . h($note) . '</textarea>' . $told(array('send_again_note')) . '
                        <div class="form-text" id="send_again_note_help">' . h(lang('Only staff read it, in the order\'s staff note.')) . '</div>
                    </div>
                </fieldset>
            </div>
            <div class="dialog-footer">
                <button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="dialog">' . h(lang('Cancel')) . '</button>
                <button type="submit" name="submit_send_again" value="send" class="pg-button pg-button-fill">' . h(lang('Send again')) . '</button>
            </div>
        </form>
    </dialog>' . pg_order_send_again_script();
}

/**
 * The dialog's script: one delivery shown at a time, "Change" opens the
 * address, whose city and state labels follow the country picked in it (every
 * delivery has a country box of the same name, so the labels are found in the
 * fieldset and not by the control's name), "Another reason" its box, and a
 * refused form opens again.
 *
 * @return string HTML
 */
function pg_order_send_again_script()
{
    return '<script>
(function () {
    "use strict";
    var dialog = document.getElementById("order-send-again-modal");
    if (!dialog) { return; }
    var form = dialog.querySelector("form");
    var part = function (name, root) { return (root || dialog).querySelector("[data-send-again=\"" + name + "\"]"); };
    var show = function (element, on) { element.hidden = !on; element.disabled = !on; };
    var sent = false;
    form.addEventListener("change", function (event) {
        if (event.target.name === "send_again_ship_to") {
            dialog.querySelectorAll("[data-delivery]").forEach(function (delivery) {
                show(delivery, delivery.getAttribute("data-delivery") === event.target.value);
            });
        }
        if (event.target.name === "send_again_address[country]") {
            event.target.closest("[data-send-again=\"address\"]").querySelectorAll("[data-pg-addr-label]").forEach(function (label) {
                var turkish = label.getAttribute("data-pg-addr-codes").split(",").indexOf(event.target.value) !== -1;
                // The text alone: the panel adds the mark of a required box to the label.
                label.firstChild.nodeValue = label.getAttribute(turkish ? "data-pg-addr-tr" : (event.target.value === "GB" ? "data-pg-addr-gb" : "data-pg-addr-other"));
            });
        }
        if (event.target.name === "send_again_kind") {
            var other = (event.target.value === "resend_other");
            var box = document.getElementById("send_again_note");
            part("note").hidden = !other;
            box.disabled = !other;
            box.required = other;
        }
    });
    dialog.addEventListener("click", function (event) {
        var button = event.target.closest("[data-send-again=\"change\"]");
        if (!button) { return; }
        var delivery = button.closest("[data-delivery]");
        button.hidden = true;
        part("read", delivery).hidden = true;
        show(part("address", delivery), true);
        part("address", delivery).querySelector("input").focus();
    });
    form.addEventListener("submit", function (event) {
        if (sent) { event.preventDefault(); return; }
        sent = true;
    });
    window.addEventListener("pageshow", function () { sent = false; });
    document.addEventListener("DOMContentLoaded", function () {
        window.pgUI.ready(function () { window.pgUI.show("dialog", dialog); });
    });
})();
</script>';
}

/**
 * "Send again" on View Order: the menu row and its dialog, both empty for an
 * order nothing can be sent again from.
 *
 * @param array    $order    orders row
 * @param liveform $liveform the screen's form, which keeps a refused one
 * @return string[] menu row, dialog
 */
function pg_order_send_again_panel(array $order, $liveform)
{
    $order_id = (int) $order['id'];

    if (!pg_order_send_again_ready()
        || (pg_order_send_again_refusal($order, pg_order_send_again_marketplace($order_id)) !== '')) {
        return array('', '');
    }

    $typed = array();

    if (($liveform->get_field_value('submit_send_again') === 'send') && ((int) $liveform->get_field_value('id') === $order_id)) {
        foreach (array('ship_to', 'qty', 'piece', 'kind', 'note', 'address') as $field) {
            $typed['send_again_' . $field] = $liveform->get_field_value('send_again_' . $field);
        }
    }

    $send_to = is_scalar($_GET['send_to'] ?? null) ? (string) $_GET['send_to'] : '';
    $asked = $typed || !empty($_GET['send_again']);

    // Reading the lines and the addresses takes more than the rest of a
    // short order's screen, so a closed dialog is not drawn.
    if (!$asked && !pg_order_send_again_any_left($order_id)) {
        return array('', '');
    }

    $item = '<a class="menu-item pg-link-body-emphasis" href="view_order.php?id=' . $order_id . '&amp;send_to=' . h(urlencode($send_to)) . '&amp;send_again=1"><i class="bi bi-box-seam me-3" aria-hidden="true"></i>' . h(lang('Send again')) . '</a>';

    if (!$asked) {
        return array($item, '');
    }

    $deliveries = pg_order_send_again_deliveries($order_id);

    if (!array_sum(array_column($deliveries, 'most'))) {
        $liveform->mark_error('_error', h(lang('Nothing of this order was shipped, so nothing can be sent again.')));

        return array('', '');
    }

    return array(
        $item,
        pg_order_send_again_dialog($order_id, $deliveries, $typed, pg_order_send_again_newest($order_id), $send_to, $typed ? $liveform->field_error_texts() : array()),
    );
}
