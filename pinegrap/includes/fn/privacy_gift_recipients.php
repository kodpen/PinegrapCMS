<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Other people's orders that went to the person of a personal data erasure
 * or export: a present's recipient has a name, a phone number and an
 * address, and no e-mail address or account that ties the row to anybody.
 * A recipient is named to the staff when the name is the person's and the
 * phone number or the full address is too; never by the name alone. Two
 * people can share a name and an address, so staff tick who is meant and
 * nothing is ticked by itself. A ticked recipient gets the replacement the
 * recipients of the person's own orders get, unless the goods are still to
 * be sent or in a tracked parcel on its way. The buyer's data stays.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_duplicates.php');

/**
 * The columns of an address, under the names a ship_tos row has.
 *
 * @return string[]
 */
function pg_privacy_gift_columns()
{
    return array('address_1', 'address_2', 'district', 'city', 'state', 'zip_code', 'country', 'phone_number');
}

/**
 * A contact's phone numbers and addresses as rows of
 * pg_privacy_gift_columns(). Pure.
 *
 * @param array $contact  a contacts row
 * @return array[]
 */
function pg_privacy_gift_contact_values(array $contact)
{
    $rows = array();

    foreach (array('home' => array('home_phone', 'mobile_phone'), 'business' => array('business_phone')) as $place => $phones) {
        $row = array();

        foreach (pg_privacy_gift_columns() as $column) {
            $row[$column] = $contact[$place . '_' . $column] ?? '';
        }

        foreach ($phones as $phone) {
            $country = trim((string) $row['country']);
            $rows[] = array('phone_number' => $contact[$phone] ?? '', 'country' => ($country !== '') ? $country : ($contact[($place === 'home') ? 'business_country' : 'home_country'] ?? '')) + $row;
        }
    }

    return $rows;
}

/**
 * One part of an address as two of them are compared: small letters without
 * Turkish letters and accents, letters and digits only. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_privacy_gift_fold($text)
{
    $text = strtr(pg_privacy_name_fold($text), array(
        'ş' => 's', 'ç' => 'c', 'ğ' => 'g', 'ö' => 'o', 'ô' => 'o', 'ü' => 'u', 'û' => 'u', 'â' => 'a', 'á' => 'a', 'à' => 'a', 'ä' => 'a',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ñ' => 'n',
    ));

    return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text);
}

/**
 * An address ready to be compared; null when it is not a full one: the
 * street and the town are both needed. Pure but for the shop's countries.
 *
 * @param array $row  see pg_privacy_gift_columns()
 * @return array|null
 */
function pg_privacy_gift_address(array $row)
{
    $address = array('street' => pg_privacy_gift_fold(($row['address_1'] ?? '') . ' ' . ($row['address_2'] ?? '')));

    foreach (array('city', 'district', 'state', 'zip_code') as $column) {
        $address[$column] = pg_privacy_gift_fold($row[$column] ?? '');
    }

    $address['country'] = pg_sms_country($row['country'] ?? '');

    return (($address['street'] === '') || ($address['city'] === '')) ? null : $address;
}

/**
 * Whether two addresses are one: the street and the town are the same, and
 * so is every other part both of them hold. Pure.
 *
 * @param array $one    pg_privacy_gift_address()
 * @param array $other
 * @return bool
 */
function pg_privacy_gift_same_address(array $one, array $other)
{
    foreach ($one as $part => $value) {
        if (($value !== $other[$part]) && (($value !== '') && ($other[$part] !== ''))) {
            return false;
        }
    }

    return true;
}

/**
 * What the person is known by: their phone numbers in one writing
 * (pg_contact_phone_key()) and their full addresses.
 *
 * @param array[] $rows  rows of pg_privacy_gift_columns()
 * @param string  $site  the shop's country
 * @return array  phones, addresses
 */
function pg_privacy_gift_values(array $rows, $site)
{
    $values = array('phones' => array(), 'addresses' => array());

    foreach ($rows as $row) {
        $phone = pg_contact_phone_key($row['phone_number'] ?? '', array($row['country'] ?? ''), $site);
        $address = pg_privacy_gift_address($row);

        if ($phone !== '') {
            $values['phones'][$phone] = $phone;
        }

        if ($address !== null) {
            $values['addresses'][implode('|', $address)] = $address;
        }
    }

    return array_map('array_values', $values);
}

/**
 * The recipients that are the person by their name together with their phone
 * number or their full address. Each keeps by which of the two.
 *
 * @param array[]  $rows    ship_tos rows by id
 * @param string[] $names   the person's names
 * @param array    $values  pg_privacy_gift_values()
 * @param string   $site    the shop's country
 * @return array[]  the rows kept, with by: phone and address, true or false
 */
function pg_privacy_gift_matches(array $rows, array $names, array $values, $site)
{
    $kept = array();

    foreach (pg_privacy_gift_named($rows, $names) as $id => $row) {
        $phone = pg_contact_phone_key($row['phone_number'] ?? '', array($row['country'] ?? ''), $site);
        $address = pg_privacy_gift_address($row);
        $by = array('phone' => ($phone !== '') && in_array($phone, $values['phones'], true), 'address' => false);

        foreach (($address === null) ? array() : $values['addresses'] as $own) {
            $by['address'] = $by['address'] || pg_privacy_gift_same_address($own, $address);
        }

        if ($by['phone'] || $by['address']) {
            $kept[$id] = array('by' => $by) + $row;
        }
    }

    return $kept;
}

/**
 * The rows whose name is one of the names and nothing more, in any case,
 * with or without Turkish letters. A recipient without a name of their own
 * goes by the name the buyer gave the address. Pure.
 *
 * @param array[]  $rows   first_name, last_name, ship_to_name
 * @param string[] $names
 * @return array[]
 */
function pg_privacy_gift_named(array $rows, array $names)
{
    $pattern = pg_privacy_names_pattern($names, true);

    return array_filter($rows, function ($row) use ($pattern) {
        $name = trim(($row['first_name'] ?? '') . ' ' . ($row['last_name'] ?? ''));

        return pg_privacy_name_stands(array(($name !== '') ? $name : (string) ($row['ship_to_name'] ?? '')), $pattern, true);
    });
}

/**
 * How far the goods of one recipient are: cancelled, arrived, on_way (a
 * tracked parcel that has not arrived, or comes back), untracked (sent, and
 * no parcel says whether it arrived), waiting (something is still to
 * send) or renews (a running subscription sends its next order there,
 * whatever became of this one). The word View Order gives the address decides
 * (pg_order_view_address_shipping()). Pure.
 *
 * @param array $order    status, type
 * @param array $address  lines, parcels (pg_order_list_addresses())
 * @param bool  $renews   pg_subscription_first_recipients_running() names it
 * @return string
 */
function pg_privacy_gift_state(array $order, array $address, $renews = false)
{
    if ($renews) {
        return 'renews';
    }

    if ((string) $order['status'] === 'cancelled') {
        return 'cancelled';
    }

    if ((string) $order['status'] === 'incomplete') {
        return 'waiting';
    }

    // A counter sale is handed over as it is paid.
    if ((string) ($order['type'] ?? '') === 'local') {
        return 'arrived';
    }

    $parcels = array_diff((array) ($address['parcels'] ?? array()), array('label'));
    $shipping = pg_order_view_address_shipping($address);

    if ($shipping === 'delivered') {
        return 'arrived';
    }

    if (array_diff($parcels, array('delivered'))) {
        return 'on_way';
    }

    return (($shipping === 'shipped') && !$parcels) ? 'untracked' : 'waiting';
}

/**
 * Whether a recipient may be replaced in this state. The only place that
 * says so. Of goods sent without a tracked parcel nobody can know the
 * arrival: whoever ticks the recipient decides.
 *
 * @param string $state  pg_privacy_gift_state()
 * @return bool
 */
function pg_privacy_gift_clears($state)
{
    return in_array((string) $state, array('cancelled', 'arrived', 'untracked'), true);
}

/**
 * The recipients ticked, as the form sent them. Pure.
 *
 * @param array $post
 * @return int[]
 */
function pg_privacy_gift_ticked(array $post)
{
    return is_array($post['gift_recipients'] ?? null) ? _pg_privacy_export_ids($post['gift_recipients']) : array();
}

/**
 * Which of the ticked recipients are replaced. An id that is none of the
 * matches refuses them all: the list was not the one shown. One that may
 * not be replaced yet is left out. Pure.
 *
 * @param array[] $rows    pg_privacy_gift_find()
 * @param int[]   $ticked
 * @return array  chosen, refused (ids)
 */
function pg_privacy_gift_choose(array $rows, array $ticked)
{
    $refused = array_values(array_diff($ticked, array_keys($rows)));

    return array(
        'chosen'  => $refused ? array() : array_values(array_filter($ticked, function ($id) use ($rows) {
            return pg_privacy_gift_clears($rows[$id]['state']);
        })),
        'refused' => $refused,
    );
}

/**
 * The person's phone numbers and addresses: their contacts', those on the
 * bills of their orders, and those of the recipients and address book
 * entries of their own that carry their name.
 *
 * @param array    $scope  see pg_privacy_erase_scope(), with names
 * @param array    $found  see pg_privacy_export_find()
 * @param string   $site   the shop's country
 * @return array  pg_privacy_gift_values()
 */
function pg_privacy_gift_person(array $scope, array $found, $site)
{
    $rows = array();

    foreach ((array) ($found['contacts'] ?? array()) as $contact) {
        $rows = array_merge($rows, pg_privacy_gift_contact_values($contact));
    }

    $columns = pg_privacy_gift_columns();
    $has = function ($table, $prefix) use ($columns) {
        $select = array();

        foreach ($columns as $column) {
            if (pg_schema_has($table, $prefix . $column)) {
                $select[] = $prefix . $column . ' AS ' . $column;
            }
        }

        return implode(', ', $select);
    };

    if ($scope['order_ids']) {
        $rows = array_merge($rows, db_items("SELECT " . $has('orders', 'billing_') . " FROM orders WHERE " . _pg_privacy_export_in('id', $scope['order_ids'])));
    }

    foreach (array('ship_tos' => array('order_id', 'order_ids'), 'address_book' => array('user', 'user_ids')) as $table => $by) {
        if ($scope[$by[1]]) {
            $rows = array_merge($rows, pg_privacy_gift_named(db_items("SELECT first_name, last_name, ship_to_name, " . $has($table, '') . " FROM " . $table . " WHERE " . _pg_privacy_export_in($by[0], $scope[$by[1]])), $scope['names']));
        }
    }

    return pg_privacy_gift_values($rows, $site);
}

/**
 * The recipients of other people's orders that are the person. No index of
 * ship_tos helps to find a name, so the table is read once from end to end:
 * under a second for a million recipients.
 *
 * @param array $scope  see pg_privacy_erase_scope(), with names
 * @param array $found  see pg_privacy_export_find()
 * @return array[]  ship_tos rows by id, with by, state, order_number
 */
function pg_privacy_gift_find(array $scope, array $found)
{
    $where = pg_privacy_names_like("CONCAT(first_name, ' ', last_name, ' ', ship_to_name)", $scope['names'], false, true);

    if (($where === '') || !pg_schema_has('ship_tos', 'order_id')) {
        return array();
    }

    $site = pg_sms_site_country();
    $values = pg_privacy_gift_person($scope, $found, $site);

    if (!$values['phones'] && !$values['addresses']) {
        return array();
    }

    $own = array_flip($scope['order_ids']);
    $rows = array();
    $last = 0;

    do {
        $piece = db_items("SELECT * FROM ship_tos WHERE id > " . $last . " AND " . $where . " ORDER BY id LIMIT 500");
        $of = array();

        foreach ($piece as $row) {
            $last = (int) $row['id'];

            if (!isset($own[(int) $row['order_id']])) {
                $of[$last] = $row;
            }
        }

        $rows += pg_privacy_gift_matches($of, $scope['names'], $values, $site);
    } while (count($piece) === 500);

    return pg_privacy_gift_states($rows);
}

/**
 * The recipients with the state of their goods and their order's number. A
 * row whose order is gone is left out.
 *
 * @param array[] $rows  ship_tos rows by id
 * @return array[]
 */
function pg_privacy_gift_states(array $rows)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_view.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_first_orders.php');

    $kept = array();

    foreach (array_chunk($rows, 500, true) as $chunk) {
        $order_ids = _pg_privacy_export_column($chunk, 'order_id');
        $orders = array();

        foreach (db_items("SELECT id, order_number, status" . (pg_schema_has('orders', 'type') ? ', type' : '') . " FROM orders WHERE " . _pg_privacy_export_in('id', $order_ids)) as $order) {
            $orders[(int) $order['id']] = $order;
        }

        $addresses = pg_order_addresses_refunded(pg_order_list_addresses(
            db_items(pg_order_list_ship_lines_sql($order_ids)),
            db_items(pg_order_list_parcels_sql($order_ids, pg_shipment_rows_ready()))
        ));

        $renewing = pg_schema_has('subscriptions', 'order_item_id') ? array_flip(pg_subscription_first_recipients_running($order_ids)) : array();

        foreach ($chunk as $id => $row) {
            $order_id = (int) $row['order_id'];

            if (isset($orders[$order_id])) {
                $kept[$id] = array(
                    'state'        => pg_privacy_gift_state($orders[$order_id], $addresses[$order_id][$id] ?? array(), isset($renewing[(int) $id])),
                    'order_number' => (string) $orders[$order_id]['order_number'],
                ) + $row;
            }
        }
    }

    return $kept;
}

/**
 * Where a recipient stands: the address itself, its shipping labels, its
 * delivery notes and the answers of the shipping form. Each is replaced as
 * on the person's own orders (pg_privacy_erase_tables()); of a delivery note
 * only the recipient, as its account is the buyer's.
 *
 * @param int[] $ids  ship_tos ids
 * @return array  table => where, fields (none: the rows go)
 */
function pg_privacy_gift_places(array $ids)
{
    $tables = pg_privacy_erase_tables();
    $of = _pg_privacy_export_in('ship_to_id', $ids);
    $places = array(
        'shipment_labels' => array('where' => $of, 'fields' => $tables['shipment_labels']['fields']),
        'erp_waybills'    => array('where' => '', 'fields' => array_filter($tables['erp_waybills']['fields'], function ($column) {
            return strpos($column, 'ship_to_') === 0;
        }, ARRAY_FILTER_USE_KEY)),
        'form_data'       => array('where' => $of, 'fields' => array()),
        // Last: by its name the notes are found, by an erasure finished
        // later too.
        'ship_tos'        => array('where' => _pg_privacy_export_in('id', $ids), 'fields' => $tables['ship_tos']['fields']),
    );

    if (pg_schema_has('erp_waybills', 'ship_to_id')) {
        $notes = db_values("SELECT id FROM erp_waybills WHERE " . $of);

        // A note of the whole order (no address of its own) is the
        // recipient's when it is addressed to their name.
        foreach (db_items("SELECT erp_waybills.id, erp_waybills.ship_to_title, ship_tos.first_name, ship_tos.last_name, ship_tos.ship_to_name
            FROM erp_waybills INNER JOIN ship_tos ON ship_tos.order_id = erp_waybills.order_id
            WHERE erp_waybills.ship_to_id = 0 AND " . _pg_privacy_export_in('ship_tos.id', $ids)) as $row) {
            $name = trim($row['first_name'] . ' ' . $row['last_name']);

            if (pg_privacy_gift_named(array(array('first_name' => $row['ship_to_title'])), array(($name !== '') ? $name : (string) $row['ship_to_name']))) {
                $notes[] = (int) $row['id'];
            }
        }

        $places['erp_waybills']['where'] = _pg_privacy_export_in('id', _pg_privacy_export_ids($notes));
    }

    return $places;
}

/**
 * Replace the chosen recipients, or count what that would do. The label
 * files and the uploads of the shipping form leave the disk.
 *
 * @param int[]  $ids    pg_privacy_gift_choose()
 * @param bool   $apply
 * @param string $name   what stands where the name was
 * @return array  table => rows
 */
function pg_privacy_gift_write(array $ids, $apply, $name)
{
    $done = array();

    // Read before anything is written: the notes are found by the name.
    foreach ($ids ? pg_privacy_gift_places($ids) : array() as $table => $place) {
        if (($place['where'] === '') || !pg_schema_has($table)) {
            continue;
        }

        $rows = (int) db_value("SELECT COUNT(*) FROM " . $table . " WHERE " . $place['where']);

        if ($rows === 0) {
            continue;
        }

        $done[$table] = $rows;

        if (!$apply) {
            continue;
        }

        if ($table === 'shipment_labels') {
            pg_shipment_label_remove_files($place['where']);
        }

        if ($table === 'form_data') {
            $files = pg_privacy_erase_form_file_ids($place['where'], array());

            if ($files) {
                _pg_privacy_erase_apply_files(_pg_privacy_export_in('id', $files), array(), array(), $name);
            }
        }

        _pg_privacy_erase_write($table, $place['where'], array_filter($place['fields'], function ($column) use ($table) {
            return pg_schema_has($table, $column);
        }, ARRAY_FILTER_USE_KEY), $name);
    }

    return $done;
}

/**
 * The papers of these recipients that are kept for the books as they are:
 * the contracts accepted with the orders, and the delivery notes with a PDF
 * or a note of their own.
 *
 * @param array[] $rows  pg_privacy_gift_find()
 * @return array  contracts (order ids), waybills (ids)
 */
function pg_privacy_gift_papers(array $rows)
{
    $papers = array('contracts' => array(), 'waybills' => array());

    if (!$rows) {
        return $papers;
    }

    if (pg_schema_has('order_documents', 'order_id')) {
        $papers['contracts'] = _pg_privacy_export_ids(db_values("SELECT DISTINCT order_id FROM order_documents WHERE " . _pg_privacy_export_in('order_id', _pg_privacy_export_column($rows, 'order_id'))));
    }

    $notes = pg_privacy_gift_places(array_keys($rows))['erp_waybills']['where'];

    if ($notes !== '') {
        $papers['waybills'] = _pg_privacy_export_ids(db_values("SELECT id FROM erp_waybills WHERE " . $notes . " AND (COALESCE(notes, '') <> ''"
            . (pg_schema_has('files', 'erp_doc_type') ? " OR EXISTS (SELECT 1 FROM files WHERE files.erp_doc_type = 'waybill' AND files.erp_doc_id = erp_waybills.id)" : '') . ")"));
    }

    return $papers;
}

/**
 * Whether recording the arrival of a parcel on its way e-mails the buyer: an
 * automatic e-mail for "Order Delivered" is switched on, or a live flow mails
 * the buyer at every delivery (pg_event_flow_mails()).
 *
 * @param array[] $rows  pg_privacy_gift_find()
 * @return bool  false too when no parcel is on its way
 */
function pg_privacy_gift_buyer_mail(array $rows)
{
    if (!in_array('on_way', array_column($rows, 'state'), true)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

    return (pg_schema_has('email_campaign_profiles', 'action')
            && ((int) db_value("SELECT COUNT(*) FROM email_campaign_profiles WHERE enabled = 1 AND action = 'order_delivered'") > 0))
        || pg_event_flow_mails('order.delivered', true);
}

/**
 * The recipients, which of them are replaced and what stays of them, for an
 * erasure.
 *
 * @param array $scope   see pg_privacy_copied_scope()
 * @param array $found   see pg_privacy_export_find()
 * @param int[] $ticked  pg_privacy_gift_ticked()
 * @return array  rows, chosen, refused, ticked, papers, buyer_mail
 *                (pg_privacy_gift_buyer_mail())
 */
function pg_privacy_gifts(array $scope, array $found, array $ticked)
{
    $rows = pg_privacy_gift_find($scope, $found);

    return array('rows' => $rows, 'ticked' => $ticked, 'papers' => pg_privacy_gift_papers($rows), 'buyer_mail' => pg_privacy_gift_buyer_mail($rows)) + pg_privacy_gift_choose($rows, $ticked);
}

/**
 * The recipients for the export's screen, which has no erasure to read the
 * person's names from.
 *
 * @param array $found  see pg_privacy_export_find()
 * @return array  pg_privacy_gifts()
 */
function pg_privacy_gifts_export(array $found)
{
    $scope = pg_privacy_erase_scope($found);
    $titles = $scope['account_ids'] ? (array) db_values("SELECT title FROM erp_accounts WHERE " . _pg_privacy_export_in('id', $scope['account_ids'])) : array();
    $scope['names'] = pg_privacy_person_names($found, $scope, $titles);

    return array('papers' => array('contracts' => array(), 'waybills' => array())) + array('rows' => pg_privacy_gift_find($scope, $found), 'ticked' => array(), 'chosen' => array(), 'refused' => array());
}

/**
 * The recipients an erasure keeps with its state until it is whole: those
 * of every run, as the ones whose order was the person's own are no longer
 * matched once that order is replaced. Pure.
 *
 * @param array[] $kept   of the runs before
 * @param array   $gifts  pg_privacy_gifts() of this run
 * @return array[]  ship_tos id => order_id, by, is: left, chosen, replaced
 *                  or told (replaced and in a line of the audit trail)
 */
function pg_privacy_gift_kept(array $kept, array $gifts)
{
    foreach ($gifts['rows'] as $id => $row) {
        if (($kept[$id]['is'] ?? 'left') === 'left') {
            $kept[$id] = array('order_id' => (int) $row['order_id'], 'by' => $row['by'], 'is' => in_array($id, $gifts['chosen'], true) ? 'chosen' : 'left');
        }
    }

    return $kept;
}

/**
 * The ids of the kept recipients in one of the given states. Pure.
 *
 * @param array[]         $kept  pg_privacy_gift_kept()
 * @param string|string[] $is
 * @return int[]
 */
function pg_privacy_gift_kept_ids(array $kept, $is)
{
    return array_keys(array_filter($kept, function ($gift) use ($is) {
        return in_array($gift['is'], (array) $is, true);
    }));
}

/**
 * The kept recipients with those of one state in the next. Pure.
 *
 * @param array[] $kept
 * @param string  $from
 * @param string  $to
 * @return array[]
 */
function pg_privacy_gift_kept_mark(array $kept, $from, $to)
{
    foreach (pg_privacy_gift_kept_ids($kept, $from) as $id) {
        $kept[$id]['is'] = $to;
    }

    return $kept;
}

/**
 * What the screen says once an erasure ran: the recipients of its earlier
 * runs too.
 *
 * @param array[] $kept
 * @param array   $gifts  pg_privacy_gifts() of this run
 * @return array
 */
function pg_privacy_gift_result(array $kept, array $gifts)
{
    $before = array_diff_key($kept, $gifts['rows']);

    if ($before && pg_schema_has('ship_tos', 'order_id')) {
        $rows = array();

        foreach (db_items("SELECT * FROM ship_tos WHERE " . _pg_privacy_export_in('id', array_keys($before))) as $row) {
            $rows[(int) $row['id']] = array('by' => $before[(int) $row['id']]['by']) + $row;
        }

        $gifts['rows'] += pg_privacy_gift_states($rows);
        $gifts['papers'] = pg_privacy_gift_papers($gifts['rows']);
    }

    return array('chosen' => pg_privacy_gift_kept_ids($kept, array('replaced', 'told'))) + $gifts;
}

/**
 * The recipients in the erasure's line of the audit trail: how many were
 * replaced since the line before and how many stay, each with the orders'
 * ids. Never a name. Pure.
 *
 * @param array[] $kept  pg_privacy_gift_kept()
 * @return array
 */
function pg_privacy_gift_entry(array $kept)
{
    $entry = array();

    foreach (array('gift_recipients_replaced' => 'replaced', 'gift_recipients' => array('left', 'chosen')) as $key => $is) {
        $rows = array_intersect_key($kept, array_flip(pg_privacy_gift_kept_ids($kept, $is)));

        if ($rows) {
            $entry[$key] = array('rows' => count($rows), 'ids' => implode(',', _pg_privacy_export_column($rows, 'order_id')));
        }
    }

    return $entry;
}

/**
 * The day goods without a tracked parcel were sent; '' for none and for a
 * day to come, which is the checkout's estimate. Pure.
 *
 * @param array  $row    ship_date
 * @param string $today  Y-m-d
 * @return string Y-m-d
 */
function pg_privacy_gift_ship_day(array $row, $today)
{
    $day = (string) ($row['ship_date'] ?? '');

    return (($day !== '') && ($day !== '0000-00-00') && ($day <= $today)) ? $day : '';
}

/**
 * What the screen says of a recipient's state.
 *
 * @param array $row   pg_privacy_gift_find()
 * @param bool  $erase  on an erasure's screen: say what is kept too
 * @return string
 */
function pg_privacy_gift_state_text(array $row, $erase)
{
    $texts = array(
        'cancelled' => lang('Cancelled'),
        'arrived'   => lang('Delivered'),
        'on_way'    => $erase ? lang('On its way: the recipient is kept') : lang('On its way'),
        'waiting'   => $erase ? lang('Not sent yet: the recipient is kept') : lang('Not sent yet'),
        'untracked' => lang('Sent, arrival not recorded'),
        'renews'    => $erase ? lang('A running subscription sends here: the recipient is kept') : lang('A running subscription sends here'),
    );
    $day = ($row['state'] === 'untracked') ? pg_privacy_gift_ship_day($row, date('Y-m-d')) : '';

    if ($day !== '') {
        return lang(array('string' => 'Shipped on {var:1}, arrival not recorded', 'vars' => array(get_absolute_time(array('timestamp' => strtotime($day), 'format' => 'plain_text', 'type' => 'date')))));
    }

    return $texts[$row['state']];
}

/**
 * The recipients as markup: how many, and each with the link to its order.
 *
 * @param array  $gifts  pg_privacy_gifts()
 * @param string $mode   'tick' with a box for each that may be replaced,
 *                       'done' after the erasure, 'export' for the count
 * @param string $form   the id of the form the boxes belong to, '' for the
 *                       one around them
 * @return string '' for none
 */
function pg_privacy_gift_html(array $gifts, $mode, $form = '')
{
    if (!$gifts['rows']) {
        return '';
    }

    $rows = '';
    $chosen = array_flip($gifts['chosen']);

    foreach ($gifts['rows'] as $id => $row) {
        $by = !$row['by']['phone'] ? lang('Same name and address') : ($row['by']['address'] ? lang('Same name, phone number and address') : lang('Same name and phone number'));
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $name = ($name !== '') ? $name : (string) $row['ship_to_name'];
        $order = lang('Order') . ' #' . (($row['order_number'] !== '') && ($row['order_number'] !== '0') ? $row['order_number'] : (int) $row['order_id']);
        $box = '';

        if (($mode === 'tick') && pg_privacy_gift_clears($row['state'])) {
            $box = '<input type="checkbox" class="pg-checkbox mt-1" name="gift_recipients[]" value="' . (int) $id . '"' . (($form !== '') ? ' form="' . h($form) . '"' : '')
                . (in_array((int) $id, $gifts['ticked'], true) ? ' checked' : '') . ' aria-label="' . h($order . ', ' . $name) . '">';
        }

        $state = pg_privacy_gift_state_text($row, $mode !== 'export');
        // A parcel the carrier never closes: staff record its arrival.
        $way = (($mode === 'tick') && ($row['state'] === 'on_way')) ? '<div class="pg-text-meta">' . h(!empty($gifts['buyer_mail'])
            ? lang('Has it arrived? Type its Delivery Date on the order, which sends the buyer the delivery e-mail; it can be ticked then.')
            : lang('Has it arrived? Type its Delivery Date on the order; it can be ticked then.')) . '</div>' : '';

        if (($mode === 'done') && pg_privacy_gift_clears($row['state'])) {
            $state = isset($chosen[$id]) ? lang('Recipient replaced') : lang('Not ticked: the recipient stays');
        }

        $rows .= '
                        <tr>
                            <td><div class="d-flex align-items-start gap-3">' . $box . '<div class="text-break"><a href="view_order.php?id=' . (int) $row['order_id'] . '">' . h($order) . '</a>
                                <div class="pg-text-meta">' . h($name) . ' · ' . h($by) . '</div>' . $way . '</div></div></td>
                            <td class="text-end">' . h($state) . '</td>
                        </tr>';
    }

    $said = array((count($gifts['rows']) === 1)
        ? lang('1 order of somebody else goes to a recipient with this name and this phone number or address. It may be another person.')
        : lang(array('string' => '{var:1} recipients of other people\'s orders have this name and this phone number or address. They may be another person.', 'vars' => array(pg_format_number(count($gifts['rows']), 0)))));

    if ($mode === 'tick') {
        $said[] = lang('Tick those that are this person: the erasure replaces the name, phone number and address there. The buyer\'s data stays. What is not ticked stays as it is and cannot be found from this person afterwards.');
    } elseif ($mode === 'export') {
        $said[] = lang('These orders are not in the file.');
    }

    return '
                <div class="table-responsive">
                    <table class="table table-hover mb-0 pg-card-table pg-card-table-fit">
                        <thead>
                            <tr>
                                <th>' . h(lang('Order')) . '</th>
                                <th class="text-end">' . h(lang('Status')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $rows . '
                        </tbody>
                    </table>
                </div>
                <div class="card-body pg-text-meta">' . implode('<br>', array_map('h', $said)) . pg_privacy_gift_papers_html($gifts['papers']) . '</div>';
}

/**
 * The papers that are kept, with their links.
 *
 * @param array $papers  pg_privacy_gift_papers()
 * @return string '' for none
 */
function pg_privacy_gift_papers_html(array $papers)
{
    $html = '';

    foreach (array(
        'contracts' => array(lang('Contracts accepted with these orders; they stay'), 'view_order.php?id=', 'commerce'),
        'waybills'  => array(lang('Delivery notes with a kept PDF or a note; they stay'), 'edit_erp_waybill.php?id=', 'erp'),
    ) as $kind => $of) {
        if ($papers[$kind]) {
            $html .= '<br>' . h($of[0]) . ' (' . pg_format_number(count($papers[$kind]), 0) . '): ' . implode(' ', array_map(function ($id) use ($of) {
                return pg_privacy_names_left_opens($of[2], 1) ? '<a href="' . h($of[1] . $id) . '">#' . (int) $id . '</a>' : '#' . (int) $id;
            }, $papers[$kind]));
        }
    }

    return $html;
}

/**
 * The same as a card of the two screens.
 *
 * @param array  $gifts
 * @param string $mode
 * @param string $form
 * @return string '' for none
 */
function pg_privacy_gift_card(array $gifts, $mode, $form = '')
{
    $html = pg_privacy_gift_html($gifts, $mode, $form);

    return ($html === '') ? '' : '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center gap-3">
                    <span>' . h(lang('Other people\'s orders sent to this person')) . '</span>
                    <span class="pg-text-meta">' . pg_format_number(count($gifts['rows']), 0) . '</span>
                </div>
                <div class="card-body p-0">' . $html . '
                </div>
            </div>';
}
