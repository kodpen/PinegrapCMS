<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the delivery notes of an invoice that stands for several orders.
 *
 * A note is of one order and one of its addresses, also when it is written
 * from an invoice the order shares: the orders can go to different places on
 * different days. So a note from such an invoice asks first whose goods
 * leave; what is left of them is read from the order, as for a note written
 * from the order itself.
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

/**
 * The order a delivery note written from an invoice is for. An invoice of one
 * order answers with it. One of several needs the order named, or one of its
 * addresses, and is refused without: the first is never taken. Pure.
 *
 * @param string $number            The invoice's number, for the sentence
 * @param int[]  $orders            erp_invoice_orders(), one or more
 * @param int    $order_id          The order asked for; 0 for none
 * @param int    $address_order_id  The order of the address asked for; 0 for none
 * @return array order_id (0 when refused), code ('', order_required,
 *               order_unknown), error
 */
function erp_invoice_waybill_pick($number, array $orders, $order_id, $address_order_id = 0)
{
    $asked = ((int) $order_id > 0) ? (int) $order_id : (int) $address_order_id;

    if (count($orders) === 1) {
        return array('order_id' => (int) reset($orders), 'code' => '', 'error' => '');
    }

    if ($asked <= 0) {
        return array('order_id' => 0, 'code' => 'order_required', 'error' => lang(array(
            'string' => 'Invoice {var:1} stands for several orders, and each takes delivery notes of its own. Choose the order whose goods leave.',
            'vars' => (string) $number,
        )));
    }

    if (!in_array($asked, $orders, true)) {
        return array('order_id' => 0, 'code' => 'order_unknown', 'error' => lang(array(
            'string' => 'That order is not on invoice {var:1}.',
            'vars' => (string) $number,
        )));
    }

    return array('order_id' => $asked, 'code' => '', 'error' => '');
}

/**
 * The orders of an invoice with goods on no delivery note, in the order given.
 * One that gets no note (cancelled, or nothing but donations) is left out.
 *
 * @param int[] $order_ids  erp_invoice_orders()
 * @return array  Rows: order_id, order_number, title and place (where its
 *                goods go; '' for several addresses and for none), addresses
 *                (how many still take a note), part ("8 of 10 on a note" or
 *                ''), held (what the pill of an order that waits says, or '')
 */
function erp_invoice_waybill_orders_left(array $order_ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');

    $order_ids = array_map('intval', $order_ids);

    if (!$order_ids) {
        return array();
    }

    $orders = array_column((array) db_items("SELECT id, order_number, status FROM orders WHERE id IN (" . implode(', ', $order_ids) . ")"), null, 'id');
    $reads = erp_waybill_addresses_read_many($order_ids);
    $left = array();

    // The goods of an order without a note, which the reading above leaves out.
    $unread = array_keys(array_filter($reads, function ($read) {
        return !$read['several'] && ($read['waybill'] === null);
    }));
    $items = array();
    $recipients = array();

    if ($unread) {
        foreach ((array) db_items("SELECT order_items.id, order_items.order_id, order_items.product_id, order_items.product_name, order_items.quantity, order_items.ship_to_id,
                " . pg_order_line_title_sql() . " AS short_description, products.selection_type AS product_selection_type
            FROM order_items
            LEFT JOIN products ON order_items.product_id = products.id
            WHERE order_items.order_id IN (" . implode(', ', $unread) . ") AND order_items.saved_for_later = 0
            ORDER BY order_items.id ASC") as $item) {
            $items[(int) $item['order_id']][] = $item;
        }

        foreach ((array) db_items("SELECT * FROM ship_tos WHERE order_id IN (" . implode(', ', $unread) . ") ORDER BY id ASC") as $recipient) {
            $recipients[(int) $recipient['order_id']][] = $recipient;
        }
    }

    $units = $unread ? erp_waybill_units_of_orders($unread) : array();

    foreach ($order_ids as $order_id) {
        $read = $reads[$order_id];

        if (!isset($orders[$order_id]) || (erp_waybill_order_refusal((string) $orders[$order_id]['status']) !== '')
            || ($read['several'] ? !$read['missing'] : ($read['waybill'] !== null))) {
            continue;
        }

        $row = array('order_id' => $order_id, 'order_number' => (string) $orders[$order_id]['order_number'],
            'title' => '', 'place' => '', 'addresses' => count($read['missing']), 'part' => '', 'held' => '');

        if ($read['several']) {
            $waiting = array_values(array_filter($read['rows'], function ($address) use ($read) {
                return in_array($address['ship_to_id'], $read['missing'], true);
            }));

            if (count($waiting) === 1) {
                $row['title'] = $waiting[0]['title'];
                $row['place'] = $waiting[0]['place'];
                $row['part'] = erp_waybill_addresses_part($waiting[0]);
            }

            $row['held'] = (erp_waybill_addresses_held($read) !== null) ? erp_waybill_addresses_none_label($waiting[0]) : '';
        } else {
            $delivery = erp_waybill_order_deliveries($items[$order_id] ?? array(), $recipients[$order_id] ?? array());
            $goods = $units[$order_id] ?? array();

            if (($delivery['code'] === '') && ($delivery['recipient'] === null)) {
                $delivery = erp_waybill_units_counter_delivery($delivery, $goods);
            }

            $state = (($delivery['code'] === '') && ($delivery['recipient'] !== null)) ? erp_waybill_units_state($delivery['items'], $goods, array()) : null;

            // No goods, or all of them given back before they were sent.
            if (($delivery['code'] !== '') || (($state !== null) && ($state['left'] <= 0))) {
                continue;
            }

            $held = erp_waybill_units_held($delivery['items'], $goods, $state);
            $address = erp_waybill_recipient_address((array) $delivery['recipient']);
            $row['title'] = $address['title'];
            $row['place'] = implode(', ', array_filter(array($address['address'], $address['district'], $address['city']), 'strlen'));
            $row['addresses'] = 1;
            $row['held'] = ($held !== null) ? erp_waybill_addresses_none_label(array('held' => $held)) : '';
        }

        $left[] = $row;
    }

    return $left;
}

/**
 * New Delivery Note's question for an invoice of several orders: whose goods
 * leave. Each row opens the form for its order; one that waits is no link.
 *
 * @param array  $left  erp_invoice_waybill_orders_left()
 * @param string $url   The form's address, ending in its invoice
 * @return string  HTML
 */
function erp_invoice_waybill_order_choices(array $left, $url)
{
    $output = '';

    foreach ($left as $row) {
        $held = ($row['held'] !== '');
        $about = implode(' · ', array_filter(array(
            $row['title'],
            $row['place'],
            ($row['addresses'] > 1) ? lang(array('string' => 'Addresses left: {var:1}', 'vars' => (string) $row['addresses'])) : '',
            $row['part'],
        ), 'strlen'));
        $output .= '
            ' . ($held ? '<div class="list-group-item d-flex align-items-center gap-5">'
                : '<a class="list-group-item list-group-item-action d-flex align-items-center gap-5" href="' . h($url . '&order_id=' . $row['order_id']) . '">') . '
                <i class="bi bi-cart fg-secondary" aria-hidden="true"></i>
                <span class="flex-grow-1 min-w-0">
                    <span class="d-block fw-semibold text-break">' . h(lang(array('string' => 'Order #{var:1}', 'vars' => $row['order_number']))) . '</span>
                    ' . (($about !== '') ? '<span class="d-block small fg-secondary text-break">' . h($about) . '</span>' : '') . '
                </span>
                ' . ($held ? pg_pill($row['held'], 'warning') . '
            </div>' : '<i class="bi bi-chevron-right fg-secondary" aria-hidden="true"></i>
            </a>');
    }

    return $output;
}
