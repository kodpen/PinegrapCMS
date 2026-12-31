<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what an e-document says of the orders its invoice stands for.
 *
 * Both drivers ask here for an invoice's orders: their numbers and days, what
 * the order screen already wrote for them at Paraşüt, the days they were paid
 * and left. Which orders those are is includes/erp/invoice_orders.php's
 * answer, never the header's order alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

/**
 * Puts on an invoice what its document needs of its orders, for
 * erp_edoc_order_rows(). An invoice whose header names its order gets the
 * order's facts as fields of its own (order_number, order_date,
 * order_shipment_id, order_parasut_invoice_id), each only where the caller
 * gave none; one that stands for several orders gets a row an order
 * (order_facts). A typed invoice comes back as it was.
 *
 * @param array      $invoice  An erp_invoices row (id, order_id)
 * @param array|null $lines    Its lines, when the caller has them; null asks the
 *                             database which orders it stands for
 * @return array  The invoice
 */
function erp_edoc_with_orders($invoice, $lines = null)
{
    if (isset($invoice['order_facts'])) {
        return $invoice;
    }

    $invoice += array('order_id' => 0);
    $ids = ($lines === null) ? erp_invoice_orders($invoice) : erp_invoice_orders_from($invoice, (array) $lines);

    if ($ids === array()) {
        return $invoice;
    }

    if ((int) $invoice['order_id'] > 0) {
        if (isset($invoice['order_date'], $invoice['order_number'], $invoice['order_shipment_id'], $invoice['order_parasut_invoice_id'])) {
            return $invoice;
        }

        $order = db_item("SELECT order_number, order_date, parasut_shipment_id, parasut_invoice_id FROM orders WHERE id = '" . (int) $ids[0] . "' LIMIT 1");
        $order = is_array($order) ? $order : array('order_number' => '', 'order_date' => 0, 'parasut_shipment_id' => '', 'parasut_invoice_id' => '');

        return $invoice + array(
            'order_number' => trim((string) $order['order_number']),
            'order_date' => erp_edoc_order_day($order['order_date']),
            'order_shipment_id' => trim((string) $order['parasut_shipment_id']),
            'order_parasut_invoice_id' => trim((string) $order['parasut_invoice_id']),
        );
    }

    $orders = array();

    foreach ((array) db_items("SELECT id, order_number, order_date, parasut_shipment_id, parasut_invoice_id, type, paid_at, payment_method, transaction_id
        FROM orders WHERE id IN (" . implode(', ', array_map('intval', $ids)) . ")") as $order) {
        $orders[(int) $order['id']] = $order;
    }

    $products = array_unique(array_filter(array_map('intval', array_column((array) $lines, 'product_id'))));
    $tracked = ($products === array()) ? array()
        : array_map('intval', (array) db_values("SELECT id FROM products WHERE inventory = 1 AND id IN (" . implode(', ', $products) . ")"));
    $goods = array();

    foreach ((array) $lines as $line) {
        if (in_array((int) ($line['product_id'] ?? 0), $tracked, true)) {
            $goods[erp_invoice_line_order($invoice, $line)] = true;
        }
    }

    $invoice['order_facts'] = array();

    foreach ($ids as $id) {
        $order = ($orders[$id] ?? array()) + array('order_number' => '', 'order_date' => 0, 'parasut_shipment_id' => '', 'parasut_invoice_id' => '', 'type' => '');
        $invoice['order_facts'][] = array(
            'id' => (int) $id,
            'number' => trim((string) $order['order_number']),
            'date' => erp_edoc_order_day($order['order_date']),
            'shipment_id' => trim((string) $order['parasut_shipment_id']),
            'parasut_invoice_id' => trim((string) $order['parasut_invoice_id']),
            'goods' => isset($goods[$id]),
            'internet' => ((int) erp_order_internet_sale($order)['is_internet_sale'] === 1),
            'payment_date' => erp_order_payment_date($order),
        );
    }

    return $invoice;
}

/**
 * The day of an order's UNIX time.
 *
 * @param int|string $stamp  orders.order_date
 * @return string  'Y-m-d', '' for none
 */
function erp_edoc_order_day($stamp)
{
    return ((int) $stamp > 0) ? date('Y-m-d', (int) $stamp) : '';
}

/**
 * The orders an invoice's document speaks of, with what
 * erp_edoc_with_orders() put on it. Pure.
 *
 * @param array $invoice  An erp_invoices row
 * @param array $lines    Its lines, for an invoice that did not pass there
 * @return array  Rows of id, number, date, shipment_id, parasut_invoice_id, goods (it
 *                holds a product whose stock is counted), in the order of the lines;
 *                empty for a typed invoice
 */
function erp_edoc_order_rows($invoice, $lines = array())
{
    if (isset($invoice['order_facts'])) {
        return array_values((array) $invoice['order_facts']);
    }

    $invoice += array('order_id' => 0);
    $one = ((int) $invoice['order_id'] > 0);
    $rows = array();

    foreach (erp_invoice_orders_from($invoice, (array) $lines) as $id) {
        $rows[] = array(
            'id' => (int) $id,
            'number' => $one ? trim((string) ($invoice['order_number'] ?? '')) : '',
            'date' => $one ? trim((string) ($invoice['order_date'] ?? '')) : '',
            'shipment_id' => $one ? trim((string) ($invoice['order_shipment_id'] ?? '')) : '',
            'parasut_invoice_id' => $one ? trim((string) ($invoice['order_parasut_invoice_id'] ?? '')) : '',
            'goods' => true,
        );
    }

    return $rows;
}

/**
 * The description a document carries at the provider: the ERP number, and the
 * numbers of its orders (orders.order_number, the ones on their receipts),
 * never their row ids. An order without a number is not named. Several
 * numbers stop where the next one would not fit whole, and the rest are
 * counted. The same invoice always gives the same words: the record of a send
 * that got no answer is found by them. Pure.
 *
 * @param array $invoice  An erp_invoices row that passed erp_edoc_with_orders()
 * @param int   $limit    The most characters several orders may take
 * @return string
 */
function erp_edoc_document_description($invoice, $limit = 255)
{
    $number = (string) $invoice['full_number'];
    $orders = array_values(array_filter(array_column(erp_edoc_order_rows($invoice), 'number'), 'strlen'));

    if (count($orders) <= 1) {
        return trim($number . (($orders !== array()) ? ' / ' . lang(array('string' => 'Order #{var:1}', 'vars' => $orders[0])) : ''));
    }

    for ($shown = count($orders); $shown > 0; $shown--) {
        $list = '#' . implode(', #', array_slice($orders, 0, $shown));
        $left = count($orders) - $shown;
        $text = trim($number . ' / ' . (($left > 0)
            ? lang(array('string' => 'Orders {var:1} and {var:2} more', 'vars' => array($list, $left)))
            : lang(array('string' => 'Orders {var:1}', 'vars' => $list))));

        if (mb_strlen($text) <= $limit) {
            return $text;
        }
    }

    return trim($number);
}

/**
 * A sentence about one order, named by its number when the invoice stands for
 * several. Pure.
 *
 * @param array  $row   One of erp_edoc_order_rows()
 * @param int    $many  How many orders the invoice stands for
 * @param string $text
 * @return string
 */
function erp_edoc_order_said($row, $many, $text)
{
    if (($many <= 1) || ($text === '')) {
        return $text;
    }

    return lang(array('string' => 'Order #{var:1}: {var:2}', 'vars' => array(($row['number'] !== '') ? $row['number'] : $row['id'], $text)));
}

/**
 * The last of several days, or '' when one of them is not known. Pure.
 *
 * @param array $days  'Y-m-d' each; '' or '0000-00-00' for one not known
 * @return string
 */
function erp_edoc_last_day($days)
{
    $known = array_filter($days, function ($day) {
        return ((string) $day !== '') && ((string) $day !== '0000-00-00');
    });

    return (($known === array()) || (count($known) < count($days))) ? '' : max($known);
}

/**
 * An internet sale of several orders as its e-Archive document states it, for
 * every reader of what the document says or misses: the orders' shipments are
 * read here as for the invoice's own row (erp_invoice_order_shipments()), and erp_edoc_orders_sale_decided() says the rest. Any other
 * invoice comes back as it was.
 *
 * @param array $invoice  An erp_invoices row that passed erp_edoc_with_orders()
 * @return array  The invoice
 */
function erp_edoc_orders_sale_facts($invoice)
{
    if ((count((array) ($invoice['order_facts'] ?? array())) < 2) || ((int) ($invoice['is_internet_sale'] ?? 0) !== 1)) {
        return $invoice;
    }

    $unread = array_filter($invoice['order_facts'], function ($row) {
        return !isset($row['shipment_date']);
    });
    $shipments = erp_invoice_order_shipments(array_column($unread, 'id'));

    foreach ($unread as $key => $row) {
        $invoice['order_facts'][$key] += $shipments[(int) $row['id']];
    }

    return erp_edoc_orders_sale_decided($invoice);
}

/**
 * The value of each fact an e-Archive document of several orders states once,
 * where the header left it empty because its orders differ. A fact the header
 * holds stays. Pure.
 *
 * The payment day and the dispatch day are the last of the orders', so none of
 * them was paid or left after it; while one order's day is not known the field
 * stays empty and the driver states the issue date, as it does for one order.
 * Orders paid in different ways go as "other". The carrier, name and number
 * together, is the one whose shipment has the dispatch day; where no order
 * left on that day, or those that did went by different carriers, it stays
 * empty and carriers_differ names them.
 *
 * @param array $invoice  An erp_invoices row with order_facts, each row with its
 *                        payment_date, shipment_date, carrier_title and carrier_vkn
 * @return array  The invoice; carriers_differ is set only where they are the reason
 */
function erp_edoc_orders_sale_decided($invoice)
{
    $rows = (array) $invoice['order_facts'];
    $empty = function ($day) {
        return in_array((string) $day, array('', '0000-00-00'), true);
    };

    foreach (array('payment_date', 'shipment_date') as $field) {
        if ($empty($invoice[$field] ?? '')) {
            $invoice[$field] = erp_edoc_last_day(array_column($rows, $field)) ?: '0000-00-00';
        }
    }

    if (trim((string) ($invoice['payment_method'] ?? '')) === '') {
        $invoice['payment_method'] = 'DIGER';
    }

    if (trim(($invoice['carrier_title'] ?? '') . ($invoice['carrier_vkn'] ?? '')) !== '') {
        return $invoice;
    }

    $all = array();
    $of_day = array();

    foreach ($rows as $row) {
        $title = trim((string) ($row['carrier_title'] ?? ''));
        $number = trim((string) ($row['carrier_vkn'] ?? ''));
        $name = trim($title . (($number !== '') ? ' (' . $number . ')' : ''));
        $carrier = array('carrier_title' => $title, 'carrier_vkn' => $number);

        if ($name !== '') {
            $all[$name] = $name;
        }

        if (!$empty($invoice['shipment_date']) && ((string) $row['shipment_date'] === (string) $invoice['shipment_date'])) {
            $of_day[$name] = $carrier;
        }
    }

    if (count($of_day) === 1) {
        return array_merge($invoice, reset($of_day));
    }

    if (count($all) > 1) {
        $invoice['carriers_differ'] = implode(', ', $all);
    }

    return $invoice;
}

/**
 * The name of the missing carrier field, with the carriers of the orders where
 * they are why it is empty (erp_edoc_orders_sale_decided()). Pure.
 *
 * @param array $invoice
 * @return string
 */
function erp_edoc_carrier_missing_label($invoice)
{
    $differ = (string) ($invoice['carriers_differ'] ?? '');

    return ($differ === '') ? lang('Carrier') : lang(array(
        'string' => 'Carrier (the orders of this invoice went by different ones: {var:1}; write the one the document states)',
        'vars' => $differ,
    ));
}

/**
 * Why an invoice of several orders cannot go as one e-Archive document, or ''
 * when it can: some of its orders are internet sales and some are not, and the
 * document either states the web address, the payment and the carrier for the
 * whole invoice or for none of it. Pure.
 *
 * @param array  $invoice  An erp_invoices row that passed erp_edoc_with_orders()
 * @param string $kind     'einvoice', which states none of them, 'earchive', or '' for not known
 * @return string
 */
function erp_edoc_orders_mixed_refusal($invoice, $kind)
{
    $internet = array_column((array) ($invoice['order_facts'] ?? array()), 'internet');

    if (($kind === 'einvoice') || !in_array(true, $internet, true) || !in_array(false, $internet, true)) {
        return '';
    }

    return lang('Some orders of this invoice are internet sales and some are not, and an e-Archive invoice states the web address, the payment and the carrier of an internet sale for the whole document. Cancel this invoice and invoice the internet sales apart from the others.');
}
