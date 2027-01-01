<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the delivery notes of an order whose goods go to several addresses, or
 * to one in parts, as the screens show them.
 *
 * Which address takes a note, with which goods, and what stands in its way is
 * decided in waybills.php (erp_waybill_order_deliveries(),
 * erp_waybill_address_note()) and waybill_units.php
 * (erp_waybill_units_state()). This file asks it for every address of an
 * order at once and turns the answers into the rows of the documents card and
 * of an issued invoice, the address question of New Delivery Note and the
 * order list of Delivery Notes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

/**
 * The addresses of an order that take delivery notes, with the open notes of
 * each and what is on none. Pure.
 *
 * An order that takes one note (none of its lines has an address, an open
 * note written for the whole order, one address whose goods are all on one
 * note or on none yet) has no rows: its note, if any, is in 'waybill'.
 *
 * @param array $items       order_items rows, see erp_waybill_order_deliveries()
 * @param array $recipients  ship_tos rows, in order
 * @param array $waybills    the order's open erp_waybills rows, oldest first,
 *                           with their lines (erp_waybill_units_notes())
 * @param array $units       pg_units_to_send() of the order; none where they
 *                           are not known: an address then takes one note
 * @param array $waits       erp_waybill_addresses_preorder(): the addresses whose
 *                           goods are on pre-order and not out yet
 * @return array several (bool: it has rows), rows (ship_to_id, title, place,
 *               lines, waybills: rows, waybill: the first or null, units:
 *               erp_waybill_units_state() or null, held:
 *               erp_waybill_units_held() or null, preorder: the day its goods
 *               ship from or ''), missing (ship_tos.id[] with goods on no
 *               note: those that can go now, those on pre-order, those that
 *               wait for a proof or are not in the shop), sent (how many of the notes went out
 *               as an e-document), waybill (the one note of an order without
 *               rows)
 */
function erp_waybill_addresses(array $items, array $recipients, array $waybills, array $units = array(), array $waits = array())
{
    $read = array('several' => false, 'rows' => array(), 'missing' => array(), 'sent' => 0, 'waybill' => erp_waybill_address_note($waybills, 0));

    if ($read['waybill'] !== null) {
        return $read;
    }

    $whole = erp_waybill_order_deliveries($items, $recipients);

    if (($whole['code'] !== 'ship_to_required') && ($whole['recipient'] === null)) {
        $read['waybill'] = $waybills ? reset($waybills) : null;

        return $read;
    }

    $waiting = array();
    $later = array();

    foreach ($recipients as $recipient) {
        $ship_to_id = (int) $recipient['id'];
        $own = erp_waybill_address_notes($waybills, $ship_to_id);
        $delivery = erp_waybill_order_deliveries($items, $recipients, $ship_to_id);

        // No goods go there. A note written before they were taken off the
        // order is still a document of it.
        if (($delivery['code'] !== '') && !$own) {
            continue;
        }

        $state = ($delivery['code'] === '') ? erp_waybill_units_state($delivery['items'], $units, $own) : null;
        $left = ($state === null) ? !$own : ($state['left'] > 0);

        // All of it was given back before it was sent.
        if (!$left && !$own) {
            continue;
        }

        $address = erp_waybill_recipient_address($recipient);
        $held = $left ? erp_waybill_units_held($delivery['items'], $units, $state) : null;

        $read['rows'][] = array(
            'ship_to_id' => $ship_to_id,
            'title' => $address['title'],
            'place' => implode(', ', array_filter(array($address['address'], $address['district'], $address['city']), 'strlen')),
            'lines' => count(($state === null) ? $delivery['lines'] : $state['lines']),
            'waybills' => $own,
            'waybill' => $own ? $own[0] : null,
            'units' => $state,
            'held' => $held,
            'preorder' => $left ? (string) ($waits[$ship_to_id] ?? '') : '',
        );

        if ($held !== null) {
            $waiting[] = $ship_to_id;
        } elseif ($left && isset($waits[$ship_to_id])) {
            $later[] = $ship_to_id;
        } elseif ($left) {
            $read['missing'][] = $ship_to_id;
        }

        foreach ($own as $waybill) {
            $read['sent'] += ((string) ($waybill['edoc_external_id'] ?? '') !== '') ? 1 : 0;
        }
    }

    $read['missing'] = array_merge($read['missing'], $later, $waiting);
    $one = (count($read['rows']) < 2);

    // One address on one note, or on none yet.
    if ($one && (($whole['code'] !== 'ship_to_required') || !$read['rows']) && ((count($waybills) === 0) || ((count($waybills) === 1) && !$read['missing']))) {
        return array('several' => false, 'rows' => array(), 'missing' => array(), 'sent' => 0, 'waybill' => $waybills ? reset($waybills) : null);
    }

    $read['several'] = true;

    return $read;
}

/**
 * erp_waybill_addresses() of an order, read from the database: as many
 * queries whatever the number of addresses, one when a note stands for all
 * of them.
 *
 * @param int $order_id
 * @return array
 */
function erp_waybill_addresses_read($order_id)
{
    $order_id = (int) $order_id;

    return erp_waybill_addresses_read_many(array($order_id))[$order_id];
}

/**
 * The addresses of these orders that wait for their goods as a whole: every
 * line with units still to send is a pre-order not out yet. To Ship leaves
 * the same addresses out (pg_preorder_address_waits_sql()).
 *
 * @param array $order_ids
 * @return array  ship_tos.id => the latest day (Y-m-d) its goods ship from
 */
function erp_waybill_addresses_preorder(array $order_ids)
{
    $order_ids = array_filter(array_map('intval', $order_ids));

    if (!$order_ids || !pg_preorder_address_ready()) {
        return array();
    }

    $today = pg_preorder_today();
    $active = pg_order_item_active_sql();
    $days = array();

    foreach ((array) db_items("SELECT order_items.ship_to_id, MAX(" . pg_preorder_line_day_sql() . ") AS day
        FROM ship_tos
        INNER JOIN order_items ON order_items.ship_to_id = ship_tos.id
        LEFT JOIN products ON products.id = order_items.product_id
        WHERE ship_tos.order_id IN (" . implode(', ', $order_ids) . ")" . $active . "
            AND " . pg_preorder_line_waits_sql($today) . "
            AND " . pg_order_line_units_left_sql('order_items') . "
            AND " . pg_preorder_address_waits_sql($today, $active) . "
        GROUP BY order_items.ship_to_id") as $row) {
        $days[(int) $row['ship_to_id']] = substr((string) $row['day'], 0, 10);
    }

    return $days;
}

/**
 * erp_waybill_addresses() of many orders at once: as many queries whatever
 * their number.
 *
 * @param array $order_ids
 * @return array  order id => erp_waybill_addresses()
 */
function erp_waybill_addresses_read_many(array $order_ids)
{
    $order_ids = array_values(array_unique(array_map('intval', $order_ids)));

    if (!$order_ids) {
        return array();
    }

    $by_order = function ($sql) {
        $grouped = array();

        foreach ((array) db_items($sql) as $row) {
            $grouped[(int) $row['order_id']][] = $row;
        }

        return $grouped;
    };

    $waybills = $by_order("SELECT * FROM erp_waybills WHERE order_id IN (" . implode(', ', $order_ids) . ") AND status <> 'cancelled' ORDER BY id ASC");

    // A note for the whole order answers without its addresses.
    $asked = array_filter($order_ids, function ($order_id) use ($waybills) {
        return erp_waybill_address_note($waybills[$order_id] ?? array(), 0) === null;
    });
    $recipients = $asked ? $by_order("SELECT * FROM ship_tos WHERE order_id IN (" . implode(', ', $asked) . ") ORDER BY id ASC") : array();

    // One recipient without a note takes one: which goods go there is not
    // needed.
    $several = array_keys(array_filter($recipients, function ($rows, $order_id) use ($waybills) {
        return (count($rows) > 1) || !empty($waybills[$order_id]);
    }, ARRAY_FILTER_USE_BOTH));

    // The lines erp_waybill_order_address() reads for a single address.
    $items = $several ? $by_order("SELECT order_items.id, order_items.order_id, order_items.product_id, order_items.product_name, order_items.quantity, order_items.ship_to_id,
            " . pg_order_line_title_sql() . " AS short_description, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id IN (" . implode(', ', $several) . ") AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC") : array();

    $units = erp_waybill_units_of_orders($several);
    $waits = erp_waybill_addresses_preorder($several);

    $lined = array();

    // Their notes' lines, in one query for all of them.
    foreach (erp_waybill_units_notes($several ? array_merge(array(), ...array_values(array_intersect_key($waybills, array_flip($several)))) : array()) as $waybill) {
        $lined[(int) $waybill['order_id']][] = $waybill;
    }

    $reads = array();

    foreach ($order_ids as $order_id) {
        $is_several = in_array($order_id, $several, true);

        $reads[$order_id] = erp_waybill_addresses(
            $is_several ? ($items[$order_id] ?? array()) : array(),
            $is_several ? $recipients[$order_id] : array(),
            $lined[$order_id] ?? ($waybills[$order_id] ?? array()),
            $units[$order_id] ?? array(),
            $waits
        );
    }

    return $reads;
}

/**
 * erp_waybill_goods() as an SQL condition on order_items: the line is no
 * donation. A line whose product is gone counts as goods.
 *
 * @return string
 */
function erp_waybill_goods_line_sql()
{
    return "NOT EXISTS (SELECT 1 FROM products WHERE products.id = order_items.product_id AND products.selection_type = 'donation')";
}

/**
 * An order whose open notes, all for an address, list fewer units than its
 * lines hold, as an SQL condition on orders. Rough on purpose: refunds and
 * measures are left to erp_waybill_addresses(). An order nothing is recorded
 * for and older than the units' reader answers for is left out; a pre-order
 * is counted from its own day, as that reader counts it.
 *
 * @param bool|null $preorders null reads whether order lines keep a pre-order day
 * @return string
 */
function erp_waybill_units_part_sql($preorders = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');

    return "orders.type <> 'local'
            AND NOT EXISTS (SELECT 1 FROM erp_waybills w WHERE w.order_id = orders.id AND w.status <> 'cancelled' AND w.ship_to_id = 0)
            AND (EXISTS (SELECT 1 FROM order_items WHERE order_items.order_id = orders.id AND " . pg_preorder_line_recent_sql(PG_PICK_WAITING_DAYS, time(), 'orders', 'order_items', $preorders) . ")
                OR EXISTS (SELECT 1 FROM order_items WHERE order_items.order_id = orders.id AND (order_items.show_shipped_quantity = 1 OR order_items.shipped_quantity > 0))
                OR EXISTS (SELECT 1 FROM shipping_tracking_numbers parcel WHERE parcel.order_id = orders.id))
            AND (SELECT COALESCE(SUM(l.quantity), 0) FROM erp_waybills w INNER JOIN erp_waybill_items l ON l.waybill_id = w.id
                    WHERE w.order_id = orders.id AND w.status <> 'cancelled')
                < (SELECT SUM(order_items.quantity) FROM order_items
                    WHERE order_items.order_id = orders.id AND order_items.saved_for_later = 0 AND order_items.ship_to_id > 0
                      AND " . erp_waybill_goods_line_sql() . ")";
}

/**
 * The orders a delivery note can still be written for, newest first: the
 * order list of Delivery Notes. Finished sales linked to a contact, the way
 * the invoice picker asks, with goods to deliver.
 *
 * The SQL only narrows: it drops an order whose note stands for all of it and
 * one with a note for each address that has goods, unless an address's notes
 * list fewer units than were ordered for it.
 * erp_waybill_open_orders_take() decides on the partly noted ones, so an
 * order it leaves out is made up for from the next rows and the list is cut
 * only where there are more.
 *
 * @param int $limit
 * @return array orders (rows for erp_waybill_open_order_label()), cut (bool:
 *               there are more than $limit)
 */
function erp_waybill_open_orders($limit)
{
    $limit = (int) $limit;
    $rows_read = $limit + 1;
    $noted = "EXISTS (SELECT 1 FROM erp_waybills w WHERE w.order_id = orders.id AND w.status <> 'cancelled')";

    // Before the upgrade that adds the column every note is a whole order's.
    $partly = waf_table_has_column('erp_waybills', 'ship_to_id')
        ? " OR (NOT EXISTS (SELECT 1 FROM erp_waybills w WHERE w.order_id = orders.id AND w.status <> 'cancelled' AND w.ship_to_id = 0)
            AND EXISTS (SELECT 1 FROM order_items
                INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id AND ship_tos.order_id = order_items.order_id
                WHERE order_items.order_id = orders.id AND order_items.saved_for_later = 0
                  AND " . erp_waybill_goods_line_sql() . "
                  AND NOT EXISTS (SELECT 1 FROM erp_waybills w WHERE w.order_id = orders.id AND w.status <> 'cancelled' AND w.ship_to_id = ship_tos.id)))
            OR (" . $noted . " AND " . erp_waybill_units_part_sql() . ")"
        : '';

    $orders = array();
    $offset = 0;

    // The goods line is asked with LIMIT 1 and no EXISTS: MariaDB answers an
    // EXISTS here by reading the lines of every order of the shop first.

    do {
        $rows = (array) db_items("SELECT orders.id, orders.order_number, orders.billing_first_name, orders.billing_last_name, orders.billing_country, orders.billing_company, orders.billing_email_address,
                contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name, contacts.business_country AS contact_country,
                COALESCE(contacts.company, '') AS contact_company,
                " . $noted . " AS noted
            FROM orders
            LEFT JOIN contacts ON contacts.id = orders.contact_id" . pg_contact_since_sql('orders', null) . "
            WHERE " . erp_order_billable_sql('orders.status') . "
              AND orders.contact_id > 0
              AND (SELECT 1 FROM order_items
                WHERE order_items.order_id = orders.id AND order_items.saved_for_later = 0
                  AND " . erp_waybill_goods_line_sql() . " LIMIT 1) IS NOT NULL
              AND (NOT " . $noted . $partly . ")
            ORDER BY orders.order_date DESC, orders.id DESC
            LIMIT " . $offset . ", " . $rows_read);

        $partly_noted = array_column(array_filter($rows, function ($row) {
            return (int) $row['noted'] === 1;
        }), 'id');

        $orders = array_merge($orders, erp_waybill_open_orders_take($rows, erp_waybill_addresses_read_many($partly_noted)));
        $offset += $rows_read;
    } while ((count($rows) === $rows_read) && (count($orders) <= $limit));

    return array('orders' => array_slice($orders, 0, $limit), 'cut' => (count($orders) > $limit));
}

/**
 * Which of the orders read still take a note, with how many addresses of a
 * partly noted one are left, or how much of its one address is noted. Pure.
 *
 * @param array $orders  order rows; noted: 1 when the order has an open note
 * @param array $reads   order id => erp_waybill_addresses(), of the noted ones
 * @return array  the rows kept, each with addresses_left (0 without a note)
 *                and part (erp_waybill_units_text() of an order of one address
 *                with a note, else '')
 */
function erp_waybill_open_orders_take(array $orders, array $reads)
{
    $taken = array();

    foreach ($orders as $order) {
        $order['addresses_left'] = 0;
        $order['part'] = '';

        if ((int) $order['noted'] === 1) {
            $read = $reads[(int) $order['id']] ?? array();
            $order['addresses_left'] = count($read['missing'] ?? array());
            $order['part'] = (count($read['rows'] ?? array()) === 1) ? erp_waybill_addresses_part($read['rows'][0]) : '';

            if ($order['addresses_left'] === 0) {
                continue;
            }
        }

        $taken[] = $order;
    }

    return $taken;
}

/**
 * An order in the order list of Delivery Notes: the picker's label, and how
 * many of its addresses are left when some have their note, or how much of its
 * one address is on a note.
 *
 * @param array $order  erp_waybill_open_orders() row
 * @return string  plain text
 */
function erp_waybill_open_order_label(array $order)
{
    $label = erp_order_picker_label($order);

    if ((string) ($order['part'] ?? '') !== '') {
        return $label . ' · ' . $order['part'];
    }

    return ($order['addresses_left'] > 0)
        ? $label . ' · ' . lang(array('string' => 'Addresses left: {var:1}', 'vars' => (string) $order['addresses_left']))
        : $label;
}

/**
 * How much of an address is on its notes ("8 of 10 on a note") while some is
 * on none; '' without a note and once all is noted. Pure.
 *
 * @param array $row  a row of erp_waybill_addresses()
 * @return string  plain text
 */
function erp_waybill_addresses_part(array $row)
{
    return ($row['waybills'] && ($row['units'] !== null) && ($row['units']['left'] > 0)) ? erp_waybill_units_text($row['units']) : '';
}

/**
 * What holds the order's next note: the goods that wait for their proof or
 * are not in the shop, once
 * no address with goods on no note can take one. Pure.
 *
 * @param array $read  erp_waybill_addresses()
 * @return array|null  erp_waybill_units_held() of all of them; null when a
 *                     note can be written or none is missing
 */
function erp_waybill_addresses_held(array $read)
{
    $held = array_filter(array_column($read['rows'], 'held'));

    if (!$held || (count($held) < count($read['missing']))) {
        return null;
    }

    return array(
        'names' => array_merge(...array_column($held, 'names')),
        'absent' => array_merge(...array_column($held, 'absent')),
        'ships' => !in_array(false, array_column($held, 'ships'), true),
    );
}

/**
 * An issued invoice's Delivery Note card.
 *
 * @param string $title   "n / m" addresses done, or ''
 * @param string $reason  plain text, or ''
 * @param string $button  HTML
 * @param string $rows    HTML
 * @return string  HTML
 */
function erp_waybill_invoice_card($title, $reason, $button = '', $rows = '')
{
    return '
            <div class="card my-7" id="erp_invoice_waybills">
                <div class="card-header bg-reset border-0 pg-title-section d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <span>' . lang('Delivery Note') . (($title !== '') ? ' <span class="fw-normal text-nowrap">' . h($title) . '</span>' : '') . '</span>
                    ' . $button . '
                </div>
                <div class="card-body pt-0">
                    ' . (($reason !== '') ? '<div class="small fg-secondary text-break">' . h($reason) . '</div>' : '') . '
                    ' . $rows . '
                </div>
            </div>';
}

/**
 * The delivery notes of an issued invoice whose order goes to several
 * addresses, or to one in parts: the documents card's Delivery Note step as a card of its own,
 * with the form in place of the step's action. Pure.
 *
 * @param array $read        erp_waybill_addresses() of the invoice's order
 * @param int   $invoice_id
 * @param bool  $open        as erp_waybill_addresses_step() takes it
 * @param bool  $can_write   false for who only reads: no button
 * @return string  HTML, '' for an order that takes one note and for one that
 *                 gets no more notes and has none
 */
function erp_waybill_addresses_invoice_card(array $read, $invoice_id, $open, $can_write)
{
    $step = erp_waybill_addresses_step(array(
        'state' => 'ready', 'title' => '', 'action' => $open ? 'waybill' : '', 'reason' => '',
        'links' => array(array('label' => lang('Issue the Delivery Note'), 'url' => 'add_erp_waybill.php?invoice_id=' . (int) $invoice_id)),
    ), $read, $open);

    if (empty($step['rows'])) {
        return '';
    }

    $button = '';

    foreach ($can_write ? $step['links'] : array() as $link) {
        $button .= '<a class="pg-button pg-button-ghost" href="' . h($link['url']) . '"><i class="bi bi-truck" aria-hidden="true"></i>' . h($link['label']) . '</a>';
    }

    return erp_waybill_invoice_card($step['title'], $can_write ? $step['reason'] : '', $button, erp_waybill_addresses_rows($step['rows']));
}

/**
 * The documents card's Delivery Note step for an order of several addresses,
 * or of one whose goods go in parts: a row for each address with its notes and
 * how much is on them, "n / m" addresses done, and the first one with goods on
 * no note as what the step writes. Where all of those wait for a proof the
 * step is blocked and says so. The step of any other order is returned as
 * it came. Pure.
 *
 * The action names the address (waybill:<ship_to_id>) and, for the rest of
 * one, its last note (waybill:<ship_to_id>-<note id>), as only an action the
 * card offers now is run: a page left open or a second click then finds its
 * address noted instead of writing the next note.
 *
 * @param array $step  the step as built for an order without a note
 * @param array $read  erp_waybill_addresses()
 * @param bool  $open  false for an order that gets no more notes (cancelled,
 *                     never finished): only what was written is listed
 * @return array
 */
function erp_waybill_addresses_step(array $step, array $read, $open)
{
    if (!$read['several']) {
        return $step;
    }

    $noted = count($read['rows']) - count($read['missing']);
    $title = (count($read['rows']) > 1) ? ($noted . ' / ' . count($read['rows'])) : '';

    if (!$open && !array_filter(array_column($read['rows'], 'waybills'))) {
        return $step;
    }

    $step['rows'] = array();

    foreach ($read['rows'] as $row) {
        if (!$open && ($row['waybill'] === null)) {
            continue;
        }

        $links = array();

        foreach ($row['waybills'] as $waybill) {
            $links[] = array('label' => (string) $waybill['full_number'], 'url' => 'edit_erp_waybill.php?id=' . (int) $waybill['id']);
            $links[] = array('label' => lang('PDF'), 'url' => 'get_erp_waybill_pdf.php?id=' . (int) $waybill['id'], 'blank' => true);
        }

        $step['rows'][] = array(
            'title' => $row['title'],
            'place' => $row['place'],
            'missing' => ($row['waybill'] === null) ? erp_waybill_addresses_none_label($row) : ($open ? erp_waybill_addresses_part($row) : ''),
            'links' => $links,
        );
    }

    if (!$open || !$read['missing']) {
        return array_merge($step, array(
            'state' => 'done',
            'title' => $open ? $title : '',
            'action' => '',
            'disabled_action' => '',
            'reason' => '',
            'links' => array(),
        ));
    }

    $step['title'] = $title;

    $held = erp_waybill_addresses_held($read);

    if (($step['action'] !== '') && ($held !== null)) {
        return array_merge($step, array(
            'state' => 'blocked',
            'action' => '',
            'disabled_action' => 'waybill',
            'reason' => erp_waybill_units_held_text($held),
            'links' => array(),
        ));
    }

    if ($step['action'] !== '') {
        $next = $read['missing'][0];
        $row = $read['rows'][array_search($next, array_column($read['rows'], 'ship_to_id'), true)];
        $step['action'] .= ':' . $next . ($row['waybills'] ? ('-' . (int) $row['waybills'][count($row['waybills']) - 1]['id']) : '');
        $step['reason'] = ($title !== '')
            ? lang(array('string' => 'Each address takes a note of its own, with its goods and the carrier recorded for it. Next: {var:1}.', 'vars' => erp_waybill_addresses_name($read, $next)))
            : '';

        if (($row['preorder'] ?? '') !== '') {
            $step['reason'] = trim($step['reason'] . ' ' . erp_waybill_addresses_preorder_text($row) . '.');
        }

        if ($row['units'] !== null && $row['waybills']) {
            $step['reason'] = trim($step['reason'] . ' ' . lang(array('string' => 'Units on no note yet: {var:1}. The next note lists {var:2}.', 'vars' => array(erp_quantity_text($row['units']['left']), erp_quantity_text($row['units']['offered'])))));
        }

        if ($row['units'] !== null) {
            $step['reason'] = trim($step['reason'] . ' ' . erp_waybill_units_waits_text($row['units']));
        }

        foreach ($step['links'] as $i => $link) {
            $step['links'][$i]['url'] .= '&ship_to_id=' . $next;
        }
    }

    return $step;
}

/**
 * What the pill of an address without a note says. Pure.
 *
 * @param array $row  a row of erp_waybill_addresses()
 * @return string  plain text
 */
function erp_waybill_addresses_none_label(array $row)
{
    if (!empty($row['held']['names'])) {
        return lang('Waiting for proof approval');
    }

    if (($row['preorder'] ?? '') !== '') {
        return erp_waybill_addresses_preorder_text($row);
    }

    return !empty($row['held']) ? lang('Waiting for stock') : lang('No delivery note yet');
}

/**
 * "Pre-order, ships from ..." of an address that waits for its goods. Pure.
 *
 * @param array $row  a row of erp_waybill_addresses() with its preorder day
 * @return string  plain text
 */
function erp_waybill_addresses_preorder_text(array $row)
{
    return (string) lang(array('string' => 'Pre-order, ships from {var:1}', 'vars' => array(pg_preorder_date_text($row['preorder']))));
}

/**
 * The documents card's e-Delivery Note step for an order of several
 * addresses: each note is sent by itself, the first unsent one next. Pure.
 *
 * @param array  $step            the step as built for an order without a note
 * @param array  $read            erp_waybill_addresses()
 * @param bool   $open            as erp_waybill_addresses_step() takes it
 * @param string $provider_label  the e-document provider's name
 * @return array
 */
function erp_waybill_addresses_send_step(array $step, array $read, $open, $provider_label)
{
    $entries = array();
    $written = 0;
    $unsent = array();

    foreach ($read['rows'] as $row) {
        foreach ($row['waybills'] as $waybill) {
            $external_id = (string) ($waybill['edoc_external_id'] ?? '');
            $entries[] = array($row['title'], trim($waybill['full_number'] . ' ' . $external_id), ($external_id === '') ? lang('Not sent') : '');
            $written++;

            if ($external_id === '') {
                $unsent[] = $waybill;
            }
        }

        if ($open && in_array($row['ship_to_id'], $read['missing'], true)) {
            $entries[] = array($row['title'], '', $row['waybills'] ? erp_waybill_addresses_part($row) : erp_waybill_addresses_none_label($row));
        }
    }

    // Nothing written yet, or a provider that sends none and never did.
    if (($written === 0) || (($step['state'] === 'unavailable') && ($read['sent'] === 0))) {
        return $step;
    }

    $step['title'] = $read['sent'] . ' / ' . count($entries);
    $step['rows'] = array();

    foreach ($entries as $entry) {
        $step['rows'][] = array('title' => $entry[0], 'place' => $entry[1], 'missing' => $entry[2], 'links' => array());
    }

    if (!$unsent && (!$open || !$read['missing'])) {
        return array_merge($step, array('state' => 'done', 'action' => '', 'reason' => ''));
    }

    if ($unsent && ($step['state'] !== 'unavailable')) {
        $step['state'] = 'ready';
        $step['action'] = 'ewaybill:' . (int) $unsent[0]['id'];
        $step['reason'] = lang(array('string' => 'Each delivery note is sent to {var:1} by itself. Next: {var:2}.', 'vars' => array($provider_label, (string) $unsent[0]['full_number'])));
    }

    return $step;
}

/**
 * An address of the order in a sentence: who it goes to, or where.
 *
 * @param array $read        erp_waybill_addresses()
 * @param int   $ship_to_id
 * @return string  plain text
 */
function erp_waybill_addresses_name(array $read, $ship_to_id)
{
    foreach ($read['rows'] as $row) {
        if ($row['ship_to_id'] === (int) $ship_to_id) {
            return ($row['title'] !== '') ? $row['title'] : $row['place'];
        }
    }

    return '';
}

/**
 * Sends one delivery note to the e-document provider, once: two requests at
 * the same moment both read it as unsent and both sent it.
 *
 * @param int $waybill_id
 * @param int $user_id
 * @return array  as erp_edoc_waybill_send()
 */
function erp_waybill_addresses_send($waybill_id, $user_id)
{
    if (!erp_start_lock('waybill_send', $waybill_id)) {
        return array('success' => false, 'message' => '', 'error' => lang('Another request is sending this delivery note. Try again in a moment.'));
    }

    try {
        return erp_edoc_waybill_send((int) $waybill_id, (int) $user_id);
    } finally {
        erp_start_unlock('waybill_send', $waybill_id);
    }
}

/**
 * The rows of a documents card step, one for each address.
 *
 * @param array $rows  title, place, missing (the pill's text or ''), links
 * @return string  HTML, '' without rows
 */
function erp_waybill_addresses_rows(array $rows)
{
    $output = '';

    foreach ($rows as $row) {
        $links = '';

        foreach ($row['links'] as $link) {
            $links .= '<a href="' . h($link['url']) . '" class="pg-button pg-button-quiet pg-button-sm"' . (!empty($link['blank']) ? ' target="_blank" rel="noopener"' : '') . '>' . h($link['label']) . '</a>';
        }

        $output .= '
                            <li class="d-flex flex-wrap align-items-center gap-3 py-3 border-top">
                                <div class="flex-grow-1 min-w-0" style="flex-basis: 10rem">
                                    <div class="text-break">' . h($row['title']) . '</div>
                                    ' . (($row['place'] !== '') ? '<div class="small fg-secondary text-break">' . h($row['place']) . '</div>' : '') . '
                                </div>
                                ' . (($row['missing'] !== '') ? pg_pill($row['missing'], 'warning') : '') . (($links !== '') ? '<div class="d-flex flex-wrap gap-3">' . $links . '</div>' : '') . '
                            </li>';
    }

    return ($output !== '') ? '<ul class="list-unstyled mb-0 mt-3">' . $output . '
                        </ul>' : '';
}

/**
 * What New Delivery Note does for an order: fills an address, asks which
 * one, or opens the note that is already there. Pure.
 *
 * @param array $read        erp_waybill_addresses()
 * @param int   $ship_to_id  the address asked for; 0 for none
 * @return array do (fill, choose, note), ship_to_id (for fill; 0 for an
 *               order that takes one note), waybill (for note), error (why
 *               the address asked for is not filled, with choose)
 */
function erp_waybill_address_pick(array $read, $ship_to_id)
{
    $ship_to_id = (int) $ship_to_id;
    $pick = array('do' => 'fill', 'ship_to_id' => 0, 'waybill' => $read['waybill'], 'error' => '');

    if (!$read['several']) {
        return ($read['waybill'] !== null) ? array_merge($pick, array('do' => 'note')) : $pick;
    }

    foreach ($read['rows'] as $row) {
        if (($row['ship_to_id'] === $ship_to_id) && ($row['waybill'] !== null) && !in_array($ship_to_id, $read['missing'], true)) {
            return array_merge($pick, array('do' => 'note', 'waybill' => $row['waybill']));
        }
    }

    if (!$read['missing']) {
        return array_merge($pick, array('do' => 'note', 'waybill' => $read['rows'][0]['waybill']));
    }

    if (in_array($ship_to_id, $read['missing'], true)) {
        return array_merge($pick, array('ship_to_id' => $ship_to_id));
    }

    if ($ship_to_id > 0) {
        return array_merge($pick, array('do' => 'choose', 'error' => lang('No line of this order goes to that shipping address.')));
    }

    return (count($read['missing']) === 1)
        ? array_merge($pick, array('ship_to_id' => $read['missing'][0]))
        : array_merge($pick, array('do' => 'choose'));
}

/**
 * New Delivery Note's question: which of the order's addresses. Each one with
 * goods on no note is a row that opens the form filled for it; one that waits
 * for a proof is no link.
 *
 * @param array  $read  erp_waybill_addresses()
 * @param string $url   the form's address, ending in its order or invoice
 * @return string  HTML
 */
function erp_waybill_address_choices(array $read, $url)
{
    $output = '';

    foreach ($read['rows'] as $row) {
        if (!in_array($row['ship_to_id'], $read['missing'], true)) {
            continue;
        }

        $part = erp_waybill_addresses_part($row);
        $held = (($row['held'] ?? null) !== null);
        $about = implode(' · ', array_filter(array($held ? '' : lang(array('string' => 'Lines: {var:1}', 'vars' => (string) $row['lines'])), $part, (!$held && (($row['preorder'] ?? '') !== '')) ? erp_waybill_addresses_preorder_text($row) : ''), 'strlen'));
        $output .= '
            ' . ($held ? '<div class="list-group-item d-flex align-items-center gap-5">'
                : '<a class="list-group-item list-group-item-action d-flex align-items-center gap-5" href="' . h($url . '&ship_to_id=' . $row['ship_to_id']) . '">') . '
                <i class="bi bi-geo-alt fg-secondary" aria-hidden="true"></i>
                <span class="flex-grow-1 min-w-0">
                    <span class="d-block fw-semibold text-break">' . h($row['title']) . '</span>
                    <span class="d-block small fg-secondary text-break">' . h($row['place']) . '</span>
                    ' . (($about !== '') ? '<span class="d-block small fg-secondary">' . h($about) . '</span>' : '') . '
                </span>
                ' . ($held ? pg_pill(erp_waybill_addresses_none_label($row), 'warning') . '
            </div>' : '<i class="bi bi-chevron-right fg-secondary" aria-hidden="true"></i>
            </a>');
    }

    return $output;
}
