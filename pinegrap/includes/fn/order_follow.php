<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order that follows another: the exchange order of a return, an order
 * sent again. It is an order of its own that names the first one
 * (orders.follows_order_id) and why it was made (orders.follows_kind); the
 * first order's lines are never changed.
 *
 * It is written on the terms of the first order: its buyer, billing and
 * delivery addresses, tax details, language, currency and rate. The caller
 * decides the lines and their prices. Nothing here applies an offer, a
 * coupon or a gift card: pg_order_complete() takes the prices as written.
 *
 * The steps, all under the caller's lock:
 *   pg_order_follow_first()     what the new order takes over
 *   pg_order_follow_write()     the order, incomplete, with its lines
 *   pg_order_follow_shipping()  what the checkout charges to send it
 *   pg_order_follow_complete()  its sums and payment; from here on it is an
 *                               order as any other
 *   pg_order_follow_remove()    takes back one that was not completed
 *
 * Loaded by the doors that make such orders, never by functions.php.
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
 * Whether the database keeps which order an order follows.
 *
 * @return bool
 */
function pg_order_follow_ready()
{
    return pg_schema_has('orders', 'follows_order_id') && pg_schema_has('orders', 'follows_kind');
}

/**
 * The values of orders.follows_kind. Pure.
 *
 * @return string[]
 */
function pg_order_follow_kinds()
{
    return array('exchange', 'resend_broken', 'resend_lost', 'resend_wrong', 'resend_other');
}

/**
 * What an order that follows another leaves out of what a completed sale
 * does. It is no new sale, so no "order completed" campaign, conversion or
 * experiment counts it, and a cart its buyer left stays a left cart. An
 * exchange gives what its own products give, as the return takes back what
 * the first ones gave; an order sent again gives nothing a second time.
 * Neither names an affiliate or a referral code, a visit or a subscription.
 * Pure.
 *
 * @param string $kind one of pg_order_follow_kinds()
 * @return string[] messages, receipt and new_order (the bell and its log
 *                  line): the door that sends again writes its own mail
 *                  and log line; order_campaigns,
 *                  product_campaigns, abandoned_campaigns, ad_conversion,
 *                  experiment, private_access (the shop's own private
 *                  folder) and products (pg_order_follow_lines_given())
 */
function pg_order_follow_leaves_out($kind)
{
    $both = array('order_campaigns', 'abandoned_campaigns', 'ad_conversion', 'experiment');

    return ($kind === 'exchange') ? $both : array_merge($both, array('messages', 'receipt', 'new_order', 'product_campaigns', 'private_access', 'products'));
}

/**
 * The lines as pg_order_complete() gets them: where the order gives nothing
 * a second time, without what their products give besides the goods. The
 * stock is taken either way. Pure.
 *
 * @param array    $lines    rows of pg_order_lines_sql()
 * @param string[] $left_out pg_order_follow_leaves_out()'s
 * @return array
 */
function pg_order_follow_lines_given(array $lines, array $left_out)
{
    if (!in_array('products', $left_out, true)) {
        return $lines;
    }

    $given = array_fill_keys(array('contact_group_id', 'membership_renewal', 'grant_private_access', 'reward_points',
        'gift_card', 'gives_tickets', 'reservations', 'submit_form', 'add_comment', 'email_page', 'recurring', 'access_when_paid'), 0);

    return array_map(function ($line) use ($given) {
        return array_intersect_key($given, $line) + $line;
    }, $lines);
}

/**
 * The billing columns an order that follows another takes over, as
 * pg_order_complete() reads them. Pure.
 *
 * @return string[]
 */
function pg_order_follow_billing_columns()
{
    return array(
        'billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
        'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state',
        'billing_zip_code', 'billing_country', 'billing_phone_number', 'billing_fax_number',
        'billing_email_address', 'custom_field_1', 'custom_field_2', 'po_number',
    );
}

/**
 * The order to follow, with all the steps below read of it.
 *
 * @param int $order_id
 * @return array|null order (the row), lines (order item id => row with
 *                    selection_type and gift_card), recipients (ship_tos id
 *                    => row), language, step (the smallest amount of its
 *                    currency); null when there is no such placed order
 */
function pg_order_follow_first($order_id)
{
    $order_id = (int) $order_id;
    $order = ($order_id > 0) ? db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'") : null;

    if (!is_array($order) || !$order || ((string) $order['status'] === 'incomplete')) {
        return null;
    }

    $first = array(
        'order'      => $order,
        'lines'      => array(),
        'recipients' => array(),
        'language'   => pg_subscription_renewal_language($order, pg_tr_served_languages()),
        'step'       => pg_order_money_step($order_id),
    );

    foreach ((array) db_items(
        "SELECT order_items.*, products.selection_type, products.gift_card, products.form_quantity_type
        FROM order_items
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE (order_items.order_id = '" . $order_id . "') AND (order_items.saved_for_later = 0)
        ORDER BY order_items.id") as $row) {
        $first['lines'][(int) $row['id']] = $row;
    }

    foreach ((array) db_items("SELECT * FROM ship_tos WHERE order_id = '" . $order_id . "' ORDER BY id") as $row) {
        $first['recipients'][(int) $row['id']] = $row;
    }

    return $first;
}

/**
 * The address that taxes a line of the first order. Pure.
 *
 * @param array $first      pg_order_follow_first()'s
 * @param int   $ship_to_id 0 for a line without a recipient
 * @return array ISO country, state
 */
function pg_order_follow_place(array $first, $ship_to_id)
{
    $recipient = $first['recipients'][(int) $ship_to_id] ?? null;

    return is_array($recipient)
        ? array((string) $recipient['country'], (string) $recipient['state'])
        : array((string) $first['order']['billing_country'], (string) $first['order']['billing_state']);
}

/**
 * The tax rate a product sold today in place of a line of the first order is
 * charged at: by the line's address, the buyer's VAT id or exemption as the
 * first order has them.
 *
 * @param array $first   pg_order_follow_first()'s
 * @param int   $item_id the line of the first order
 * @param array $product taxable, tax_rate, tax_class where the column exists
 * @param int   $now
 * @return float percent
 */
function pg_order_follow_rate(array $first, $item_id, array $product, $now)
{
    $line = $first['lines'][(int) $item_id];
    $ship_to_id = isset($first['recipients'][(int) $line['ship_to_id']]) ? (int) $line['ship_to_id'] : 0;
    $place = pg_order_follow_place($first, $ship_to_id);
    // An exemption that did not hold for the line does not hold now.
    $order = pg_tax_exempt_line_order($first['order'], (int) $line['tax_total']);

    return pg_subscription_tax_rate_today(array(
        'ship_to_id'      => $ship_to_id,
        'country'         => $place[0],
        'state'           => $place[1],
        'billing_country' => (string) $order['billing_country'],
        'billing_state'   => (string) $order['billing_state'],
        'taxable'         => $product['taxable'],
        'tax_rate'        => $product['tax_rate'],
        'tax_class'       => $product['tax_class'] ?? 'standard',
        'tax_exempt'      => $order['tax_exempt'] ?? '',
        'vat_id'          => $order['vat_id'] ?? '',
    ), date('Y-m-d', (int) $now));
}

/**
 * The columns of the new order's row before it is completed.
 *
 * @param array  $first pg_order_follow_first()'s
 * @param string $kind  one of pg_order_follow_kinds()
 * @param string $code  the new order's reference code
 * @param int    $now
 * @return array column => value
 */
function pg_order_follow_columns(array $first, $kind, $code, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_contact_gone.php');

    $order = $first['order'];
    $columns = array(
        'status'           => 'incomplete',
        'reference_code'   => (string) $code,
        'user_id'          => pg_order_rights_user_id($order),
        'contact_id'       => pg_order_contact_there((int) $order['id']),
        'currency_code'    => (string) $order['currency_code'],
        'follows_order_id' => (int) $order['id'],
        'follows_kind'     => (string) $kind,
        'opt_in'           => pg_order_opt_in_carried($order['opt_in'] ?? 0, $order['billing_email_address']),
    );

    // The first order's currency at the first order's rate: what was paid
    // then is worth the same now.
    foreach (array('market_id', 'charged_currency', 'charged_rate') as $column) {
        if (isset($order[$column])) {
            $columns[$column] = (string) $order[$column];
        }
    }

    foreach (pg_order_follow_billing_columns() as $column) {
        $columns[$column] = (string) $order[$column];
    }

    // The account the first order was billed to, where it named one: its
    // money pays for this order, and a receipt closes only an invoice of its
    // own account.
    if ((int) ($order['erp_account_id'] ?? 0) > 0) {
        $columns['erp_account_id'] = (int) $order['erp_account_id'];
    }

    if (array_key_exists('type', $order)) {
        $columns['type'] = 'online';
    }

    $columns += pg_subscription_renewal_tax_columns($order);

    // The language every later mail of the order reads. The buyer was shown
    // no document for it.
    if (array_key_exists('legal_acceptance', $order)) {
        $columns['legal_acceptance'] = pg_order_no_document_shown_json((int) $now, $first['language']);
    }

    return $columns;
}

/**
 * Whether an order that follows another is sold tax-exempt: as the first one
 * was, unless each line it stands for was taxed beside exempt ones. Pure.
 *
 * @param array $first    pg_order_follow_first()'s
 * @param int[] $item_ids lines of the first order
 * @return int 0 or 1
 */
function pg_order_follow_tax_exempt(array $first, array $item_ids)
{
    foreach ($item_ids as $item_id) {
        $sold = pg_tax_exempt_line_order($first['order'], $first['lines'][(int) $item_id]['tax_total'] ?? 0);

        if (!empty($sold['tax_exempt'])) {
            return 1;
        }
    }

    return 0;
}

/**
 * Writes the order, incomplete, with its recipients, its lines at the prices
 * given and the answers of their product forms.
 *
 * @param array  $first   pg_order_follow_first()'s
 * @param string $kind    one of pg_order_follow_kinds()
 * @param array  $lines   each item (the line of the first order it stands
 *                        for), product_id, product_name, quantity, price and
 *                        tax_total (minor units of the first order's
 *                        currency, the price of one piece and the tax of the
 *                        whole line), rate (percent); pieces, the numbers of
 *                        the first line's pieces whose form answers go along
 *                        (the first ones without it)
 * @param int    $now
 * @param array  $addresses recipient of the first order => columns of
 *                        ship_tos that stand in place of its own
 * @return int the order's id, 0 when it could not be written
 */
function pg_order_follow_write(array $first, $kind, array $lines, $now, array $addresses = array())
{
    if (!$lines || !in_array($kind, pg_order_follow_kinds(), true) || !pg_order_follow_ready()) {
        return 0;
    }

    $columns = pg_order_follow_columns($first, $kind, generate_order_reference_code(), $now);
    $columns['tax_exempt'] = pg_order_follow_tax_exempt($first, array_column($lines, 'item'));

    if (!pg_order_follow_insert('orders', $columns)) {
        return 0;
    }

    $order_id = (int) mysqli_insert_id(db::$con);
    $order = $first['order'];
    $date = date('Y-m-d', (int) $now);
    $recipients = array();
    $rates = array();
    $taxes = array();

    foreach ($lines as $line) {
        $item = $first['lines'][(int) $line['item']] ?? null;

        if ($item === null) {
            pg_order_follow_remove($order_id);

            return 0;
        }

        // The exemption and the member state are the line's own: one taxed
        // beside exempt lines stays taxed where it went.
        $sold = pg_tax_exempt_line_order($order, $item['tax_total']);
        $old_ship_to_id = isset($first['recipients'][(int) $item['ship_to_id']]) ? (int) $item['ship_to_id'] : 0;
        $address = (array) ($addresses[$old_ship_to_id] ?? array());
        $answers_of = 0;

        if (($old_ship_to_id > 0) && !isset($recipients[$old_ship_to_id])) {
            $recipients[$old_ship_to_id] = pg_order_follow_recipient_write($order_id, $old_ship_to_id, $address);
            // The answers of the shipping form go over once, and not to
            // another address: a note for the courier is wrong there.
            $answers_of = $address ? 0 : $old_ship_to_id;
        }

        $ship_to_id = ($old_ship_to_id > 0) ? $recipients[$old_ship_to_id] : 0;
        $place = pg_order_follow_place($first, $old_ship_to_id);

        if ($ship_to_id > 0) {
            $place = array((string) ($address['country'] ?? $place[0]), (string) ($address['state'] ?? $place[1]));
        }

        $quantity = max(1, (int) $line['quantity']);
        $row = array(
            'order_id'     => $order_id,
            'ship_to_id'   => $ship_to_id,
            'product_id'   => (int) $line['product_id'],
            'product_name' => (string) $line['product_name'],
            'quantity'     => $quantity,
            'price'        => (int) $line['price'],
            'tax'          => (int) round((int) $line['tax_total'] / $quantity),
            'tax_total'    => (int) $line['tax_total'],
        );

        if (pg_schema_has('order_items', 'tax_rate')) {
            $row['tax_rate'] = format_tax_rate($line['rate']);
        }

        if (pg_schema_has('order_items', 'tax_country')) {
            $row['tax_country'] = pg_subscription_renewal_tax_country($sold, $ship_to_id, $place[0], (string) pg_erp_store_country(), pg_tax_switched_on(), $date);
        }

        // And why it is charged none, as today's product and address have it.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_tax_reason.php');

        if (pg_order_tax_reason_ready()) {
            $row['tax_reason'] = pg_order_tax_reason_renewal($sold, (int) $line['product_id'], $ship_to_id, $place, $line['rate'], $date);
        }

        if ((($old_ship_to_id > 0) && ($ship_to_id === 0)) || !pg_order_follow_insert('order_items', $row)) {
            pg_order_follow_remove($order_id);

            return 0;
        }

        $line_id = (int) mysqli_insert_id(db::$con);
        $rates[$line_id] = array('rate' => $line['rate'], 'place' => $place);
        $taxes[$line_id] = (int) $line['tax_total'];

        db_q(pg_subscription_renewal_answers_sql(pg_schema_has('form_data', 'part_product_id')),
            pg_subscription_renewal_answers_params(array('id' => (int) $item['id'], 'ship_to_id' => $answers_of), $order_id, $ship_to_id, $line_id));
        $pieces = pg_order_follow_pieces($line['pieces'] ?? null, $quantity);
        pg_order_follow_pieces_write($order_id, $line_id, (string) ($item['form_quantity_type'] ?? ''), $pieces);
        pg_order_follow_part_pieces_write($order_id, $line_id, $item, $pieces);
    }

    // Once for all lines: it writes the order's parts anew.
    pg_order_line_tax_parts_save($order_id, $rates, $taxes, $first['step']);

    return $order_id;
}

/**
 * The pieces of the first order's line whose form answers go along, by the
 * number they get on the new one. Pure.
 *
 * @param array|null $pieces   numbers of the first line's pieces, null for its
 *                             first ones
 * @param int        $quantity pieces on the new line
 * @return array the first line's number => the new one's
 */
function pg_order_follow_pieces($pieces, $quantity)
{
    $numbers = is_array($pieces)
        ? array_values(array_unique(array_filter(array_map('intval', $pieces), function ($number) {
            return $number > 0;
        })))
        : range(1, max(1, (int) $quantity));

    $numbers = array_slice($numbers, 0, max(1, (int) $quantity));

    return $numbers ? array_combine($numbers, range(1, count($numbers))) : array();
}

/**
 * The pieces of a product inside a bundle that go along with the bundles
 * that do: with two cups in each, the second bundle holds cups 3 and 4. Pure.
 *
 * @param array $pieces pg_order_follow_pieces()'s, the bundles
 * @param int   $each   pieces of the product in one bundle
 * @return array the first line's number of the product's piece => the new one's
 */
function pg_order_follow_part_pieces(array $pieces, $each)
{
    $each = max(1, (int) $each);
    $numbers = array();

    foreach ($pieces as $old => $new) {
        for ($piece = 1; $piece <= $each; $piece++) {
            $numbers[($old - 1) * $each + $piece] = ($new - 1) * $each + $piece;
        }
    }

    return $numbers;
}

/**
 * Does for the copied answers about the products inside a bundle what
 * pg_order_follow_pieces_write() does for the line's own.
 *
 * @param int   $order_id
 * @param int   $line_id a line of the new order
 * @param array $item    the line of the first order: id, product_id
 * @param array $pieces  pg_order_follow_pieces()'s
 * @return void
 */
function pg_order_follow_part_pieces_write($order_id, $line_id, array $item, array $pieces)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $parts = !pg_form_data_part_ready() ? array() : (array) db_values(
        "SELECT DISTINCT part_product_id FROM form_data
        WHERE (order_id = '" . (int) $order_id . "') AND (order_item_id = '" . (int) $line_id . "') AND (part_product_id > 0)");

    if (!$parts) {
        return;
    }

    $contents = array();

    foreach (pg_order_form_part_contents(array((int) $item['id'] => (int) $item['product_id']))[(int) $item['id']] ?? array() as $row) {
        $part = (int) $row['product_id'];
        $contents[$part] = array(
            'each' => ($contents[$part]['each'] ?? 0) + max(1, (int) $row['quantity']),
            'type' => (string) $row['form_quantity_type']);
    }

    foreach ($parts as $part) {
        if (isset($contents[(int) $part])) {
            pg_order_follow_pieces_write($order_id, $line_id, $contents[(int) $part]['type'],
                pg_order_follow_part_pieces($pieces, $contents[(int) $part]['each']), (int) $part);
        }
    }
}

/**
 * Keeps the copied form answers of the pieces that go along, under their new
 * numbers. A product with one form for the whole line keeps it.
 *
 * @param int    $order_id
 * @param int    $line_id       a line of the new order
 * @param string $quantity_type products.form_quantity_type
 * @param array  $pieces        pg_order_follow_pieces()'s
 * @param int    $part          the product inside a bundle the answers are
 *                              about, 0 for the line's own form
 * @return void
 */
function pg_order_follow_pieces_write($order_id, $line_id, $quantity_type, array $pieces, $part = 0)
{
    if ($quantity_type !== 'One Form per Quantity') {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bundle_part_forms.php');

    $of_line = "(order_id = '" . (int) $order_id . "') AND (order_item_id = '" . (int) $line_id . "')" . pg_form_data_part_sql($part);
    db("DELETE FROM form_data WHERE " . $of_line . ($pieces ? " AND (quantity_number NOT IN (" . implode(',', array_keys($pieces)) . "))" : ""));

    $moved = array_filter($pieces, function ($new, $old) {
        return $new !== $old;
    }, ARRAY_FILTER_USE_BOTH);

    if ($moved) {
        $cases = '';

        foreach ($moved as $old => $new) {
            $cases .= " WHEN " . (int) $old . " THEN " . (int) $new;
        }

        db("UPDATE form_data SET quantity_number = CASE quantity_number" . $cases . " ELSE quantity_number END WHERE " . $of_line);
    }
}

/**
 * One row of a table.
 *
 * @param string $table   orders, ship_tos or order_items
 * @param array  $columns column => value
 * @return bool
 */
function pg_order_follow_insert($table, array $columns)
{
    return (bool) db_q("INSERT INTO " . $table . " (" . implode(', ', array_keys($columns)) . ")
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")", array_values($columns));
}

/**
 * A recipient of the first order on the new one: the same address and
 * delivery method, at no cost.
 *
 * @param int   $order_id
 * @param int   $old_ship_to_id
 * @param array $address        columns that stand in place of the first ones
 * @return int the recipient's id, 0 when it could not be written
 */
function pg_order_follow_recipient_write($order_id, $old_ship_to_id, array $address)
{
    if (!db_q(pg_subscription_renewal_recipient_sql(pg_ship_to_district_ready()), array((int) $order_id, (int) $old_ship_to_id))) {
        return 0;
    }

    $ship_to_id = (int) mysqli_insert_id(db::$con);

    // An address that was not kept must not leave the parcel on the old one:
    // no recipient, and the order is taken back (pg_order_follow_write()).
    if (($ship_to_id > 0) && $address && !db_q("UPDATE ship_tos SET " . implode(' = ?, ', array_keys($address)) . " = ? WHERE id = ?",
        array_merge(array_values($address), array($ship_to_id)))) {
        return 0;
    }

    return $ship_to_id;
}

/**
 * What the checkout charges today for sending a written, incomplete order,
 * with no offer on it. Each recipient keeps the first order's delivery
 * method while it can still be chosen; else it gets the cheapest one offered.
 *
 * @param int $order_id
 * @return int|null minor units of the order's currency; null when a
 *                  recipient has no delivery method or its price is not known
 */
function pg_order_follow_shipping($order_id)
{
    require_once(PG_FUNCTIONS_DIR . '/shipping.php');

    $order_id = (int) $order_id;
    $kept = $_SESSION['ecommerce'] ?? null;
    // The shipping functions price the cart of the session.
    $_SESSION['ecommerce']['order_id'] = $order_id;

    try {
        $known = pg_order_follow_shipping_write($order_id);
    } finally {
        if ($kept === null) {
            unset($_SESSION['ecommerce']);
        } else {
            $_SESSION['ecommerce'] = $kept;
        }
    }

    return $known ? pg_order_shipping_sum($order_id) : null;
}

/**
 * Writes each recipient's delivery method and cost, the offer on it taken
 * off again. Called with the order as the session's cart.
 *
 * @param int $order_id
 * @return bool false when a recipient's cost is not known
 */
function pg_order_follow_shipping_write($order_id)
{
    foreach ((array) db_items("SELECT * FROM ship_tos WHERE order_id = '" . (int) $order_id . "' ORDER BY id") as $recipient) {
        $ship_to_id = (int) $recipient['id'];
        $asked = array(
            'ship_to_id'         => $ship_to_id,
            'shipping_method_id' => (int) $recipient['shipping_method_id'],
            'address_1'          => (string) $recipient['address_1'],
            'state'              => (string) $recipient['state'],
            'zip_code'           => (string) $recipient['zip_code'],
            'country'            => (string) $recipient['country'],
            'arrival_date'       => '',
        );
        $method = check_shipping_method($asked);

        if (($method['status'] ?? '') !== 'success') {
            $offered = get_shipping_methods($asked);
            $cheapest = pg_order_follow_cheapest_method((array) ($offered['shipping_methods'] ?? array()));

            if ($cheapest === 0) {
                return false;
            }

            $asked['shipping_method_id'] = $cheapest;
            $method = check_shipping_method($asked);

            if (($method['status'] ?? '') !== 'success') {
                return false;
            }
        }

        db_q("UPDATE ship_tos SET shipping_method_id = ?, shipping_method_code = ?, zone_id = ?, complete = 1 WHERE id = ?", array(
            $asked['shipping_method_id'],
            (string) db_value("SELECT code FROM shipping_methods WHERE id = '" . $asked['shipping_method_id'] . "'"),
            (int) ($method['zone']['id'] ?? 0),
            $ship_to_id,
        ));
        update_shipping_cost_for_ship_to($ship_to_id);
        $priced = db_item("SELECT complete FROM ship_tos WHERE id = '" . $ship_to_id . "'");

        // A carrier that gave no price left the recipient open.
        if (empty($priced['complete'])) {
            return false;
        }

        db("UPDATE ship_tos SET shipping_cost = original_shipping_cost, original_shipping_cost = 0, offer_id = 0
            WHERE (id = '" . $ship_to_id . "') AND (offer_id > 0) AND (original_shipping_cost > 0)");
    }

    return true;
}

/**
 * The cheapest of the delivery methods the checkout offers. Pure.
 *
 * @param array $methods each id, cost
 * @return int a method's id, 0 for none
 */
function pg_order_follow_cheapest_method(array $methods)
{
    $id = 0;
    $least = null;

    foreach ($methods as $method) {
        if (isset($method['cost']) && is_numeric($method['cost']) && (($least === null) || ($method['cost'] < $least))) {
            $least = $method['cost'];
            $id = (int) $method['id'];
        }
    }

    return $id;
}

/**
 * Completes a written order: it gets its number, takes its stock, earns what
 * its sum earns and its mails go out in the first order's language. Its price
 * is what the lines were written at.
 *
 * @param int   $order_id
 * @param array $first   pg_order_follow_first()'s
 * @param array $amounts subtotal, discount, tax, shipping, total (minor units
 *                       of the order's currency) and due, the part of the
 *                       total the buyer still has to pay
 * @param int   $now
 * @return string|null the order's number, null when it was not completed
 */
function pg_order_follow_complete($order_id, array $first, array $amounts, $now)
{
    $order_id = (int) $order_id;
    $order = $first['order'];
    $written = db_item("SELECT reference_code, user_id, contact_id, follows_kind FROM orders WHERE (id = '" . $order_id . "') AND (status = 'incomplete')");

    if (!is_array($written) || !$written) {
        return null;
    }

    $result = db_q(pg_order_lines_sql(), array((string) $order_id));
    $lines = array();

    while ($result && ($line = mysqli_fetch_assoc($result))) {
        $lines[] = $line;
    }

    if (!$lines) {
        return null;
    }

    $left_out = pg_order_follow_leaves_out((string) $written['follows_kind']);
    $due = max(0, (int) ($amounts['due'] ?? 0));

    // The recipients and the order name the same cost.
    if ((int) $amounts['shipping'] === 0) {
        db("UPDATE ship_tos SET shipping_cost = 0, original_shipping_cost = 0 WHERE order_id = '" . $order_id . "'");
    }

    $page_id = pg_order_checkout_page_id($order['checkout_page_id'] ?? 0);
    // Without a checkout page the receipt's subject is lang()'s.
    $settings = pg_tr_in_language($first['language'], function () use ($page_id) {
        return pg_order_payment_page_settings(pg_order_checkout_page_row($page_id));
    });
    $values = array(
        'payment_method'          => ($due > 0) ? 'Offline Payment' : '',
        'subtotal'                => (int) $amounts['subtotal'],
        'discount'                => (int) $amounts['discount'],
        'tax'                     => (int) $amounts['tax'],
        'shipping'                => (int) $amounts['shipping'],
        'gift_card_discount'      => 0,
        'surcharge'               => 0,
        'total'                   => (int) $amounts['total'],
        'order_date'              => (int) $now,
        'user_id'                 => ((int) $written['user_id'] > 0) ? (int) $written['user_id'] : '',
        'last_modified_timestamp' => (int) $now,
        'transaction_id'          => '',
        'paid_at'                 => (int) $now,
        'affiliate_code'          => (string) ($amounts['affiliate_code'] ?? ''),
        'commission'              => (int) ($amounts['commission'] ?? 0),
    );

    if (array_key_exists('checkout_page_id', $order)) {
        $values['checkout_page_id'] = $page_id;
    }

    $order_number = pg_order_complete($order_id, $values, array(), array(
        'lines'            => pg_order_follow_lines_given($lines, $left_out),
        'order'            => array_intersect_key($order, array_flip(pg_order_follow_billing_columns())),
        'contact_id'       => (int) $written['contact_id'],
        'reference_code'   => (string) $written['reference_code'],
        'receipt'          => $settings['receipt'],
        'renewal'          => true,
        'legal_acceptance' => array('language' => $first['language']),
        'affiliate_rate'   => $amounts['affiliate_rate'] ?? null,
        'still_due'        => $due,
        'left_out'         => $left_out,
    ));

    if ($order_number === null) {
        return null;
    }

    pg_erp_auto_invoice($order_id, 'order_paid');

    return (string) $order_number;
}

/**
 * Takes back an order written here that was not completed. A placed order is
 * left as it is.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_follow_remove($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !db_value("SELECT id FROM orders WHERE (id = '" . $order_id . "') AND (status = 'incomplete') AND (follows_order_id > 0)")) {
        return;
    }

    db("DELETE FROM form_data WHERE order_id = '" . $order_id . "'");
    pg_order_tax_parts_delete($order_id);
    db("DELETE FROM order_items WHERE order_id = '" . $order_id . "'");
    db("DELETE FROM ship_tos WHERE order_id = '" . $order_id . "'");
    db("DELETE FROM orders WHERE (id = '" . $order_id . "') AND (status = 'incomplete')");
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('order_id', $order_id);
}
