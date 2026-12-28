<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Where a store-run subscription goes: the delivery address chosen from the
 * customer's address book (subscriptions.address_book_id), else the first
 * order's recipient, and the e-mail address its mails go to.
 *
 * The choice is the entry, not a copy: an entry corrected later gives the
 * next renewal its corrected text, and one that was deleted or is no longer
 * the account's falls back to the first order's recipient.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   Which address
   --------------------------------------------------------------------------- */

/**
 * The columns an address book entry and an order's recipient share.
 *
 * @return string[]
 */
function pg_subscription_address_columns()
{
    return array('ship_to_name', 'salutation', 'first_name', 'last_name', 'company', 'address_1', 'address_2',
        'city', 'state', 'zip_code', 'country', 'phone_number', 'address_type');
}

/**
 * Whether an address book entry is the subscription's customer's own. Pure.
 *
 * @param array|null $subscription user_id
 * @param array|null $entry        address_book row
 * @return bool
 */
function pg_subscription_address_is_own($subscription, $entry)
{
    $user_id = is_array($subscription) ? (int) ($subscription['user_id'] ?? 0) : 0;

    return ($user_id > 0) && is_array($entry) && ((int) ($entry['id'] ?? 0) > 0) && ((int) ($entry['user'] ?? 0) === $user_id);
}

/**
 * The address a subscription goes to. Pure.
 *
 * @param array      $subscription user_id, address_book_id
 * @param array|null $entry        the address_book row chosen, null when gone
 * @param array|null $recipient    the ship_tos row of the first order's line,
 *                                 null when it is gone
 * @param bool       $sent         whether the first order's line had a
 *                                 recipient: a digital product has none
 * @return array source: chosen, first_order, or none (nothing is sent, or the
 *               address is gone); entry_id: the chosen entry, 0 for none;
 *               fell_back: an entry was chosen but cannot be used;
 *               address: pg_subscription_address_columns() values, null for none
 */
function pg_subscription_address_of($subscription, $entry, $recipient, $sent)
{
    $chosen = (int) ($subscription['address_book_id'] ?? 0);
    $own = $sent && ($chosen > 0) && pg_subscription_address_is_own($subscription, $entry) && ((int) $entry['id'] === $chosen);
    $from = $own ? $entry : (($sent && is_array($recipient)) ? $recipient : null);
    $address = null;

    if ($from !== null) {
        foreach (pg_subscription_address_columns() as $column) {
            $address[$column] = (string) ($from[$column] ?? '');
        }
    }

    return array(
        'source'    => $own ? 'chosen' : (($address !== null) ? 'first_order' : 'none'),
        'entry_id'  => $own ? $chosen : 0,
        'fell_back' => $sent && ($chosen > 0) && !$own,
        'address'   => $address,
    );
}

/**
 * The entries read in place of the stored choice while an address is only
 * looked at (pg_subscription_address_preview()).
 *
 * @return array by reference: subscription id => address_book row, null for
 *               the first order's address
 */
function &pg_subscription_address_tried()
{
    static $tried = array();

    return $tried;
}

/**
 * The entry chosen for a subscription while it is the account's own.
 *
 * @param int $id the subscription
 * @return array|null address_book row
 */
function pg_subscription_address_entry($id)
{
    $tried = pg_subscription_address_tried();

    if (array_key_exists((int) $id, $tried)) {
        return $tried[(int) $id];
    }

    if (((int) $id <= 0) || !pg_schema_has('subscriptions', 'address_book_id')) {
        return null;
    }

    $entry = db_item("SELECT ab.* FROM subscriptions AS s
        INNER JOIN address_book AS ab ON (ab.id = s.address_book_id) AND (ab.user = s.user_id)
        WHERE (s.id = '" . (int) $id . "') AND (s.user_id > 0)");

    return $entry ? $entry : null;
}

/**
 * The recipient of the first order's line.
 *
 * @param int $id the subscription
 * @return array|null ship_tos row; null when there is none or it is gone
 */
function pg_subscription_address_first_recipient($id)
{
    $recipient = db_item("SELECT st.* FROM subscriptions AS s
        INNER JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        INNER JOIN ship_tos AS st ON st.id = oi.ship_to_id
        WHERE s.id = '" . (int) $id . "'");

    return $recipient ? $recipient : null;
}

/**
 * The one answer to "which address does this subscription go to, and did it
 * fall back": the renewal, My Account, the panel and the API all ask here.
 *
 * @param int $id the subscription
 * @return array pg_subscription_address_of()
 */
function pg_subscription_address($id)
{
    $subscription = pg_subscriptions_ready() ? pg_subscription_address_row($id) : null;

    if ($subscription === null) {
        return pg_subscription_address_of(array(), null, null, false);
    }

    return pg_subscription_address_of($subscription, pg_subscription_address_entry($id),
        pg_subscription_address_first_recipient($id), (int) $subscription['ship_to_id'] > 0);
}

/**
 * What the choice of an address reads of a subscription.
 *
 * @param int $id
 * @return array|null id, user_id, status, product_id, address_book_id, and
 *                    the first line's ship_to_id
 */
function pg_subscription_address_row($id)
{
    $row = db_item("SELECT s.id, s.user_id, s.status, s.product_id, COALESCE(oi.ship_to_id, 0) AS ship_to_id, "
        . (pg_schema_has('subscriptions', 'address_book_id') ? 's.address_book_id' : 'NULL AS address_book_id') . "
        FROM subscriptions AS s
        LEFT JOIN order_items AS oi ON (oi.id = s.order_item_id) AND (oi.order_id = s.order_id)
        WHERE s.id = '" . (int) $id . "'");

    return $row ? $row : null;
}

/**
 * Whether two addresses are the same place, whoever receives there: what was
 * told about the place (a note for the courier, a district) holds only for
 * it. Pure.
 *
 * @param array|null $one
 * @param array|null $other
 * @return bool
 */
function pg_subscription_address_same_place($one, $other)
{
    if (!is_array($one) || !is_array($other)) {
        return false;
    }

    foreach (array('address_1', 'address_2', 'city', 'state', 'zip_code', 'country') as $column) {
        if (pg_list_search_fold(trim((string) ($one[$column] ?? ''))) !== pg_list_search_fold(trim((string) ($other[$column] ?? '')))) {
            return false;
        }
    }

    return true;
}

/* ---------------------------------------------------------------------------
   The e-mail address
   --------------------------------------------------------------------------- */

/**
 * The current e-mail address of a subscription's account.
 *
 * @param array $row the subscriptions row (user_id)
 * @return string '' when the account is gone or has none
 */
function pg_subscription_account_email($row)
{
    $user_id = (int) ($row['user_id'] ?? 0);
    $email = ($user_id > 0) ? trim((string) db_value("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'")) : '';

    return (strpos($email, '@') !== false) ? $email : '';
}

/**
 * The first order as a renewal copies it: with the account's current e-mail
 * address, where the receipt goes. As it is for an account without one.
 *
 * @param array $row   the subscriptions row (user_id)
 * @param array $order the first order
 * @return array
 */
function pg_subscription_address_order($row, $order)
{
    $email = pg_subscription_account_email($row);

    return ($email !== '') ? array_merge($order, array('billing_email_address' => $email)) : $order;
}

/* ---------------------------------------------------------------------------
   The renewal
   --------------------------------------------------------------------------- */

/**
 * What pg_subscription_price_today() read, with the country and state of the
 * chosen address in place of the first order's recipient's, so the tax rate
 * is the one of the address the renewal goes to.
 *
 * @param array|null $sale ship_to_id, recipient_id, country, state
 * @param int        $id   the subscription
 * @return array|null
 */
function pg_subscription_address_sale($sale, $id)
{
    if (!is_array($sale) || ((int) ($sale['ship_to_id'] ?? 0) <= 0)) {
        return $sale;
    }

    $entry = pg_subscription_address_entry($id);

    if ($entry === null) {
        return $sale;
    }

    return array_merge($sale, array(
        'recipient_id' => $sale['ship_to_id'],
        'country'      => (string) $entry['country'],
        'state'        => (string) $entry['state'],
    ));
}

/**
 * Where an address is taxed, to tell whether a line was sold for another
 * place. Pure.
 *
 * @param array|null $address country, state
 * @return string '' for no address
 */
function pg_subscription_address_tax_place($address)
{
    if (!is_array($address) || (trim((string) ($address['country'] ?? '')) === '')) {
        return '';
    }

    return mb_strtoupper(trim((string) $address['country']) . '|' . trim((string) ($address['state'] ?? '')), 'UTF-8');
}

/**
 * The first order's line with the place it was sold for and the one today's
 * rate stands for (tax_place), to be held against each other and the last
 * renewal's (pg_subscription_renewal_last_line()).
 *
 * @param array $row  the subscriptions row (id, currency)
 * @param array $item pg_subscription_renewal_first_order()'s line, with today
 * @return array
 */
function pg_subscription_address_tax_places($row, $item)
{
    if (((int) ($item['ship_to_id'] ?? 0) <= 0) || !is_array($item['today'] ?? null)) {
        return $item;
    }

    $id = (int) ($row['id'] ?? 0);
    $first = pg_subscription_address_first_recipient($id);
    $entry = pg_subscription_address_entry($id);

    $item['tax_place'] = pg_subscription_address_tax_place($first);
    $item['today']['tax_place'] = pg_subscription_address_tax_place(($entry !== null) ? $entry : $first);

    return $item;
}

/**
 * Whether a line was sold at the tax rate of another place than the renewal
 * goes to. Such a line does not split the amount any longer: the customer
 * pays the amount they were told, and the tax inside it is the one of the
 * place the parcel goes to. A changed rate of the same place waits for its
 * notice's date as before. Pure.
 *
 * @param array $line  price, quantity, tax_total, tax_rate, tax_place
 * @param array $today rate, step, tax_place
 * @return bool
 */
function pg_subscription_address_line_elsewhere($line, $today)
{
    $from = (string) ($line['tax_place'] ?? '');
    $to = (string) ($today['tax_place'] ?? '');

    return ($from !== '') && ($to !== '') && ($from !== $to)
        && !pg_subscription_line_taxed_at($line, (float) ($today['rate'] ?? 0), (int) ($today['step'] ?? 1));
}

/**
 * The shipping method a renewal to a chosen address is sent with: the first
 * order's while it serves the address's zones and, when a street address
 * became a post office box or the other way round, takes that kind, else the
 * only one of the shop's that serves it. With several the packer decides, as
 * nobody chose: none is written. Like the first order's it is read without
 * its status.
 *
 * @param int    $product_id
 * @param array  $address address_1, country, state
 * @param array  $first   the first order's recipient (address_1,
 *                        shipping_method_id, _code)
 * @return array shipping_method_id, shipping_method_code
 */
function pg_subscription_address_method($product_id, $address, $first)
{
    $method_id = (int) ($first['shipping_method_id'] ?? 0);

    $kind = get_address_type((string) $address['address_1']);

    if (($method_id > 0)
        && pg_subscription_address_method_ids($product_id, $address, $method_id, $kind !== get_address_type((string) ($first['address_1'] ?? '')))) {
        return array('shipping_method_id' => $method_id, 'shipping_method_code' => (string) ($first['shipping_method_code'] ?? ''));
    }

    $ids = pg_subscription_address_method_ids($product_id, $address);

    if (count($ids) !== 1) {
        return array('shipping_method_id' => 0, 'shipping_method_code' => '');
    }

    return array(
        'shipping_method_id'   => $ids[0],
        'shipping_method_code' => (string) db_value("SELECT code FROM shipping_methods WHERE id = '" . $ids[0] . "'"),
    );
}

/**
 * The shipping methods that carry a product to an address: one of their zones
 * is among those of both. Without $method_id only those the shop offers to
 * customers now, whatever the weekday, and no pickup.
 *
 * @param int   $product_id
 * @param array $address   address_1, country, state
 * @param int   $method_id 0 for all; else only whether this one does
 * @param bool  $by_kind   with $method_id: also whether it takes the kind of
 *                         address, a street or a post office box
 * @return int[]
 */
function pg_subscription_address_method_ids($product_id, $address, $method_id = 0, $by_kind = false)
{
    $zones = array_values(array_intersect(
        array_map('intval', get_valid_zones_for_destination((string) $address['country'], (string) $address['state'])),
        array_map('intval', (array) db_values("SELECT zone_id FROM products_zones_xref WHERE product_id = '" . (int) $product_id . "'"))));

    return $zones ? pg_subscription_address_zone_method_ids($zones, $address, $method_id, $by_kind) : array();
}

/**
 * The shipping methods of some zones that take an address.
 *
 * @param int[] $zones     at least one
 * @param array $address
 * @param int   $method_id one method, 0 for those the shop offers now
 * @param bool  $by_kind   whether that one has to take the kind of address
 * @return int[]
 */
function pg_subscription_address_zone_method_ids(array $zones, $address, $method_id = 0, $by_kind = false)
{
    $kind = "(m." . ((get_address_type((string) $address['address_1']) === 'po box') ? 'po_box' : 'street_address') . " = 1)";
    $offered = "(m.id = '" . (int) $method_id . "')" . ($by_kind ? ' AND ' . $kind : '');

    if ((int) $method_id <= 0) {
        $offered = "(m.status = 'enabled') AND (m.start_time <= NOW()) AND (m.end_time >= NOW()) AND (m.protected = 0)
            AND " . $kind
            . (pg_schema_has('shipping_methods', 'stock_location_id') ? " AND (m.stock_location_id = 0)" : '');
    }

    return array_map('intval', (array) db_values("SELECT DISTINCT m.id FROM shipping_methods AS m
        INNER JOIN shipping_methods_zones_xref AS x ON x.shipping_method_id = m.id
        WHERE " . $offered . " AND (x.zone_id IN (" . implode(', ', $zones) . "))
        ORDER BY m.id"));
}

/**
 * The ship_tos columns of a renewal that goes to a chosen address. The
 * district is the first order's only for the same place; in Turkey it is the
 * city box.
 *
 * @param int        $product_id
 * @param array      $address pg_subscription_address()'s address
 * @param array|null $first   the first order's recipient
 * @return array column => value
 */
function pg_subscription_address_ship_to($product_id, $address, $first)
{
    $columns = $address + pg_subscription_address_method($product_id, $address, is_array($first) ? $first : array());

    if (pg_ship_to_district_ready()) {
        $columns['district'] = pg_ship_to_district_value($first['district'] ?? '', $address['city'], $address['country'],
            pg_subscription_address_same_place($address, $first));
    }

    return $columns;
}

/**
 * Writes the recipient of a renewal order that goes to the address chosen.
 *
 * @param int $id       the subscription
 * @param int $order_id the renewal order
 * @param int $product_id
 * @param array|null $delivery pg_subscription_address() as read before the
 *                             charge; null to read it now
 * @return array|null ship_to_id, and same_place: whether it is the first
 *                    order's place, so its shipping form's answers still
 *                    hold; null when no address of its own is chosen
 */
function pg_subscription_address_write_recipient($id, $order_id, $product_id, $delivery = null)
{
    $delivery = is_array($delivery) ? $delivery : pg_subscription_address($id);

    if ($delivery['source'] !== 'chosen') {
        return null;
    }

    $first = pg_subscription_address_first_recipient($id);
    $columns = array('order_id' => (int) $order_id, 'complete' => 1) + pg_subscription_address_ship_to($product_id, $delivery['address'], $first);

    if (!db_q("INSERT INTO ship_tos (" . implode(', ', array_keys($columns)) . ")
        VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")", array_values($columns))) {
        return null;
    }

    return array(
        'ship_to_id' => (int) mysqli_insert_id(db::$con),
        'same_place' => pg_subscription_address_same_place($delivery['address'], $first),
    );
}

/* ---------------------------------------------------------------------------
   Choosing
   --------------------------------------------------------------------------- */

/**
 * Why an address cannot be chosen for a subscription. Pure.
 *
 * @param array|null $row     pg_subscription_address_row()
 * @param array|null $entry   the address_book row asked for; null for an id
 *                            that is not there
 * @param bool       $clears  the choice is taken back
 * @param int|null   $user_id the signed-in customer, null for the shop
 * @param array      $facts   what the database says: pickup (the first order
 *                            is collected), complete (the address has what a
 *                            parcel needs), delivered (a shipping method
 *                            carries the product there)
 * @return string '' when it can; not_found, closed, not_sent, pickup, entry,
 *                incomplete, not_delivered
 */
function pg_subscription_address_refusal($row, $entry, $clears, $user_id, array $facts)
{
    if (!is_array($row) || (($user_id !== null) && (((int) $user_id <= 0) || ((int) $row['user_id'] !== (int) $user_id)))) {
        return 'not_found';
    }

    if (!in_array((string) $row['status'], array('active', 'past_due', 'paused'), true)) {
        return 'closed';
    }

    if ($clears) {
        return '';
    }

    if ((int) $row['ship_to_id'] <= 0) {
        return 'not_sent';
    }

    // One answer for an entry that is gone and for another customer's.
    if (!pg_subscription_address_is_own($row, $entry)) {
        return 'entry';
    }

    foreach (array('pickup' => !empty($facts['pickup']), 'incomplete' => empty($facts['complete']), 'not_delivered' => empty($facts['delivered'])) as $code => $refused) {
        if ($refused) {
            return $code;
        }
    }

    return '';
}

/**
 * The words for a refusal.
 *
 * @param string $code pg_subscription_address_refusal(), or busy
 * @return string plain text, '' for none
 */
function pg_subscription_address_refusal_text($code)
{
    switch ((string) $code) {
        case 'not_found':
            return lang('The subscription was not found.');
        case 'closed':
            return lang('A cancelled or ended subscription cannot be changed.');
        case 'not_sent':
            return lang('Nothing is sent for this subscription, so it has no delivery address.');
        case 'pickup':
            return lang('This subscription is collected at a pickup location, so it has no delivery address.');
        case 'entry':
            return lang('The address was not found in the customer\'s address book.');
        case 'incomplete':
            return lang('The address is not complete. Please complete it in the address book first.');
        case 'not_delivered':
            return lang('This product is not delivered to that address.');
        case 'busy':
            return lang('The subscription changed meanwhile. Look at it again and retry.');
    }

    return '';
}

/**
 * The database behind pg_subscription_address_check() and _set().
 *
 * @return array
 */
function pg_subscription_address_io()
{
    $renewal = pg_subscription_renewal_io();

    return array(
        'lock'   => $renewal['lock'],
        'unlock' => $renewal['unlock'],
        'read'   => 'pg_subscription_address_row',
        'entry'  => function ($entry_id) {
            $entry = db_item("SELECT * FROM address_book WHERE id = '" . (int) $entry_id . "'");

            return $entry ? $entry : null;
        },
        'facts'  => 'pg_subscription_address_facts',
        'write'  => function ($id, $entry_id) {
            return (bool) db_q("UPDATE subscriptions SET address_book_id = " . (((int) $entry_id > 0) ? (int) $entry_id : 'NULL') . ", updated_at = ?
                WHERE (id = ?) AND (status IN ('active', 'past_due', 'paused'))", array(time(), (int) $id)) && (mysqli_affected_rows(db::$con) > 0);
        },
        'event'  => function ($id, $kind, $detail) {
            return pg_subscription_event_write($id, $kind, 0, 0, '', $detail);
        },
        // The amount is another at the new address: the customer is told at
        // once, not at the next daily run, so the 14 days begin now.
        'notice' => function ($id) use ($renewal) {
            $found = call_user_func($renewal['notice_read'], $id);

            return is_array($found) && (pg_subscription_price_notice_run_row($found, time(), $renewal) === 'noticed');
        },
    );
}

/**
 * What pg_subscription_address_refusal() asks of the database about an entry
 * of the customer's own.
 *
 * @param array $row   pg_subscription_address_row()
 * @param array $entry address_book row
 * @return array pickup, complete, delivered
 */
function pg_subscription_address_facts($row, $entry)
{
    $first = pg_subscription_address_first_recipient((int) $row['id']);
    $country = db_item("SELECT id, zip_code_required FROM countries WHERE code = '" . e((string) $entry['country']) . "'");

    return array(
        'pickup'    => (bool) pg_stock_pickup_method_locations(array((int) ($first['shipping_method_id'] ?? 0))),
        'complete'  => $country && pg_address_book_writable($entry,
            (int) db_value("SELECT COUNT(*) FROM states WHERE country_id = '" . (int) $country['id'] . "'") > 0,
            (int) $country['zip_code_required'] === 1),
        'delivered' => (bool) pg_subscription_address_method_ids((int) $row['product_id'], $entry),
    );
}

/**
 * Whether an address can be chosen for a subscription, without choosing it.
 *
 * @param int        $id       the subscription
 * @param int        $entry_id address_book.id, 0 to take the choice back
 * @param int|null   $user_id  the signed-in customer; null for the shop,
 *                             whose right to the subscription the caller checks
 * @param array|null $io       stand-ins for tests; null for the database
 * @return string pg_subscription_address_refusal()
 */
function pg_subscription_address_check($id, $entry_id, $user_id, $io = null)
{
    if ($io === null) {
        if (!pg_subscriptions_ready() || !pg_schema_has('subscriptions', 'address_book_id')) {
            return 'not_found';
        }

        $io = pg_subscription_address_io();
    }

    $row = call_user_func($io['read'], (int) $id);
    $entry = ((int) $entry_id > 0) ? call_user_func($io['entry'], (int) $entry_id) : null;
    $facts = (is_array($row) && pg_subscription_address_is_own($row, $entry)) ? (array) call_user_func($io['facts'], $row, $entry) : array();

    return pg_subscription_address_refusal($row, $entry, (int) $entry_id === 0, $user_id, $facts);
}

/**
 * What choosing an address would do to a subscription's amount, without
 * choosing it: the price notice is worked out as if the entry were chosen,
 * by the notice's own code, and nothing is written or sent. For a paused
 * row, a held one and one whose charge waits for the shop the amount is
 * known and its date is not: the notice is given once charges go on.
 *
 * @param int        $id    the subscription
 * @param array|null $entry the address_book row, null for the first order's
 *                          address
 * @param int|null   $now
 * @param array|null $io    pg_subscription_renewal_io() with stopped_read, or
 *                          stand-ins for tests
 * @return array|null amount (minor units); date (Y-m-d, '' when not known
 *                    yet); stays: a change already told is taken back and the
 *                    amount charged now goes on. Null when nothing is told
 */
function pg_subscription_address_preview($id, $entry, $now = null, $io = null)
{
    $id = (int) $id;
    $now = ($now === null) ? time() : (int) $now;
    $io = ($io === null) ? pg_subscription_renewal_io() + array(
        'stopped_read' => function ($id) {
            $result = db_q(pg_subscription_price_notice_sql(true, true), array((int) $id));

            return $result ? mysqli_fetch_assoc($result) : null;
        },
    ) : $io;
    $told = null;
    $dry = array(
        'lock'   => function () {
            return true;
        },
        'unlock' => function () {
        },
        'event'  => function ($id, $kind, $order_id, $amount, $detail) use (&$told) {
            $told = array('amount' => (int) $amount, 'detail' => (string) $detail);

            return 0;
        },
        'mail'   => function () {
        },
    ) + $io;
    $tried = &pg_subscription_address_tried();
    $tried[$id] = is_array($entry) ? $entry : null;

    try {
        $row = call_user_func($io['notice_read'], $id);
        $dated = is_array($row);

        if ($dated) {
            pg_subscription_price_notice_run_row($row, $now, $dry);
        }

        if (($told === null) && (!$dated || pg_subscription_renewal_is_due($row, $now))) {
            $dated = false;
            $row = call_user_func($io['stopped_read'], $id);

            if (is_array($row)) {
                // As if charges went on, on a day the notice can be given for.
                $row['status'] = 'active';
                $row['next_charge_at'] = max((int) $row['next_charge_at'], $now + (pg_subscription_price_notice_days() + 1) * 86400);
                $dry['notice_read'] = function () use ($row) {
                    return $row;
                };
                pg_subscription_price_notice_run_row($row, $now, $dry);
            }
        }
    } finally {
        unset($tried[$id]);
    }

    if ($told === null) {
        return null;
    }

    $change = pg_subscription_address_change_told((int) $row['amount'],
        array_merge(array($told), (array) call_user_func($io['price_notice'], $id)), date('Y-m-d', $now));

    return $dated ? $change : array('amount' => $told['amount'], 'date' => '', 'stays' => $told['amount'] === (int) $row['amount']);
}

/**
 * What the latest price notice says beside the amount charged now. Pure.
 *
 * @param int    $charged the amount the row holds
 * @param array  $notices pg_subscription_price_notices(), the latest first,
 *                        at least one
 * @param string $today   Y-m-d
 * @return array amount, date, stays (pg_subscription_address_preview())
 */
function pg_subscription_address_change_told($charged, array $notices, $today)
{
    $amount = (int) $notices[0]['amount'];

    return array(
        'amount' => $amount,
        'date'   => pg_subscription_notice_parts($notices[0]['detail'])['date'],
        'stays'  => ($amount === (int) $charged) && (pg_subscription_price_next_change($charged, $notices, $today) === null),
    );
}

/**
 * Chooses the address a subscription's renewals go to, or takes the choice
 * back. Under the renewal's lock, so a renewal being written keeps the
 * address its tax was worked out for. Writes the address_changed or
 * address_cleared event; an address with another tax is told through the
 * price notice and moves the amount only on its date.
 *
 * @param int        $id       the subscription
 * @param int        $entry_id address_book.id, 0 to go back to the first
 *                             order's address
 * @param int|null   $user_id  pg_subscription_address_check()
 * @param string     $detail   who did it, for the history: customer,
 *                             pg_subscription_operator_detail() or
 *                             api_subscription_move_detail(); never the address
 * @param array|null $io       stand-ins for tests; null for the database
 * @return array result: done, unchanged, or pg_subscription_address_refusal()'s
 *               code (busy: a renewal holds the row); reason: the words for a
 *               refusal; noticed: whether the customer was told of a new amount
 */
function pg_subscription_address_set($id, $entry_id, $user_id, $detail, $io = null)
{
    $id = (int) $id;
    $entry_id = (int) $entry_id;
    $refused = function ($code) {
        return array('result' => $code, 'reason' => pg_subscription_address_refusal_text($code), 'noticed' => false);
    };
    $code = pg_subscription_address_check($id, $entry_id, $user_id, $io);

    if ($code !== '') {
        return $refused($code);
    }

    $io = ($io === null) ? pg_subscription_address_io() : $io;

    if (!call_user_func($io['lock'], $id, 10)) {
        return $refused('busy');
    }

    try {
        // Read again inside the lock: a renewal may have ended the row.
        $code = pg_subscription_address_check($id, $entry_id, $user_id, $io);

        if ($code !== '') {
            return $refused($code);
        }

        $row = call_user_func($io['read'], $id);

        if ((int) ($row['address_book_id'] ?? 0) === $entry_id) {
            return array('result' => 'unchanged', 'reason' => '', 'noticed' => false);
        }

        if (!call_user_func($io['write'], $id, $entry_id)) {
            return $refused('busy');
        }

        call_user_func($io['event'], $id, ($entry_id > 0) ? 'address_changed' : 'address_cleared', (string) $detail);
    } finally {
        call_user_func($io['unlock'], $id);
    }

    // Takes the lock itself, and its mail renders a page.
    return array('result' => 'done', 'reason' => '', 'noticed' => (bool) call_user_func($io['notice'], $id));
}
