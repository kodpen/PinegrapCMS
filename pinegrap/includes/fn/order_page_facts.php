<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the classic order pages say of a placed order when it is opened later:
 * the receipt page (get_order_receipt.php), its plain text
 * (get_order_receipt_in_plain_text.php) and My Account's order page
 * (get_view_order_screen_content.php). They load this file themselves.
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
 * The price struck through beside a line an offer lowered. An order stores
 * the price the line was sold at and not the one before the offer, so for a
 * placed order it is the product's price recorded at the time; products.price
 * is what the product costs today. A cart is priced today and keeps it. In a
 * currency without decimals it is the whole price the shop asked, unless the
 * line itself was sold at a fraction. Pure.
 *
 * @param string           $status        orders.status
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param mixed            $recorded      the history row in force when the order was placed (price, currency)
 * @param string           $base          the base currency code
 * @return int|null null when there is none to print
 */
function pg_order_line_original_from($status, $product_minor, $line_minor, $recorded, $base)
{
    $line = (int) round((float) $line_minor);
    $step = pg_currency_minor_step($base);
    $step = ($line % $step === 0) ? $step : 1;

    if ((string) $status === 'incomplete') {
        return (int) pg_round_to_step((int) round((float) $product_minor), $step);
    }

    if (!is_array($recorded) || !isset($recorded['price']) || pg_price_history_row_other_currency($recorded, $base)) {
        return null;
    }

    $original = (int) pg_round_to_step((int) $recorded['price'], $step);

    return ($original > $line) ? $original : null;
}

/**
 * The shop's own price of a product at a time, from the price history. The
 * rows an offer wrote hold the lowered price and are left out. Pure.
 *
 * @param int $product_id
 * @param int $time       unix time
 * @return string SQL
 */
function pg_order_line_original_sql($product_id, $time)
{
    return "SELECT price, currency
        FROM product_price_history
        WHERE
            (product_id = '" . (int) $product_id . "')
            AND (channel = 'web')
            AND (source != 'offer')
            AND (changed_at <= '" . (int) $time . "')
        ORDER BY changed_at DESC, id DESC
        LIMIT 1";
}

/**
 * pg_order_line_original_from() for a line of an order.
 *
 * @param string           $status        orders.status
 * @param int              $order_date    orders.order_date
 * @param int              $product_id
 * @param int|float|string $product_minor products.price
 * @param int|float|string $line_minor    order_items.price
 * @param bool             $discounted    an offer lowered the line
 * @return int|null null when nothing is struck through
 */
function pg_order_line_original($status, $order_date, $product_id, $product_minor, $line_minor, $discounted)
{
    if (!$discounted) {
        return null;
    }

    $recorded = array();

    if (((string) $status !== 'incomplete') && pg_price_history_ready()) {
        $recorded = db_item(pg_order_line_original_sql($product_id, $order_date));
    }

    return pg_order_line_original_from($status, $product_minor, $line_minor, $recorded, pg_price_history_currency());
}

/**
 * How much of an order's payment came back, in the words of the designed
 * order page and the shop's order screen. A refund still to be made or one
 * the payment service refused reads "in progress"; otherwise what came back
 * of the payment and the gift cards says it (pg_order_refund_state()). Pure.
 *
 * @param array $order the orders row pg_order_refund_state() takes
 * @return string '' without a refund
 */
function pg_order_page_refund_words(array $order)
{
    $words = pg_sw_entity_refund_words((string) ($order['refund_status'] ?? ''));

    return ($words !== '') ? $words : pg_sw_entity_refund_words(pg_order_refund_state($order));
}

/**
 * What is left of an order's total, and what came off it: the money refunded
 * and, beside it, the goods its return invoices credit above that money. The
 * two are never added up twice, as the goods of a refund and of its return
 * invoice are the same goods (pg_customer_value_order_back()). View Order,
 * its print and My Account's order page all read it from here.
 *
 * @param array    $order the orders row: id, total, refunded_amount, erp_invoice_id
 * @param int|null $back  what came off the order when it is known, read when null
 * @return array refunded, credited, net; in the order's own minor units
 */
function pg_order_net_of(array $order, $back = null)
{
    $total = (int) ($order['total'] ?? 0);
    $refunded = max(0, (int) ($order['refunded_amount'] ?? 0));

    if ($back === null) {
        $back = pg_customer_value_order_back($order);
    }

    $credited = max(0, min($total, (int) $back) - $refunded);

    return array(
        'refunded' => $refunded,
        'credited' => $credited,
        'net' => $total - $refunded - $credited,
    );
}

/**
 * The notice of a cancelled or refunded order at the top of My Account's
 * order page. Drawn by the page and not by its layout, so that a custom
 * layout saved earlier carries it. Amounts print as the page's totals do.
 *
 * @param array $order the orders row: status, total, and once the schema has
 *                     them refunded_amount, refund_status, cancellation_reason,
 *                     what else pg_order_refund_state() reads, and the id
 *                     its return invoices are found by
 * @param callable|null $money minor units to HTML; null prints as the page does
 * @param int|null      $back  what came off the order (pg_order_net_of())
 * @return string HTML, '' when there is nothing to say
 */
function pg_order_page_state_html($order, $money = null, $back = null)
{
    if ($money === null) {
        $money = function ($minor) {
            return prepare_price_for_output($minor, false, '', 'html');
        };
    }

    $status = (string) ($order['status'] ?? '');

    if ($status === 'incomplete') {
        return '';
    }

    $cancelled = ($status === 'cancelled');
    $net = pg_order_net_of($order, $back);
    $refund_words = pg_order_page_refund_words($order);
    $reason = trim((string) ($order['cancellation_reason'] ?? ''));
    $lines = array();

    if ($cancelled) {
        $lines[] = '<strong>' . h(lang('This order was cancelled.')) . '</strong>';

        if ($reason !== '') {
            $lines[] = h(lang(array('string' => 'Cancellation reason: {var:1}', 'vars' => array($reason))));
        }
    }

    if ($refund_words !== '') {
        $lines[] = $cancelled ? h($refund_words) : '<strong>' . h($refund_words) . '</strong>';
    }

    if ($net['refunded'] > 0) {
        $lines[] = h(lang('Total Refunded')) . ': ' . $money($net['refunded']);
    }

    if ($net['credited'] > 0) {
        $lines[] = h(lang('Credited on return invoices')) . ': ' . $money($net['credited']);
    }

    if (($net['refunded'] > 0) || ($net['credited'] > 0)) {
        $lines[] = h(lang('Net Total')) . ': ' . $money(max(0, $net['net']));
    }

    if (!$lines) {
        return '';
    }

    return '<div class="order_state alert ' . ($cancelled ? 'alert-warning' : 'alert-info') . '" role="status" style="margin-bottom: 15px">'
        . implode('<br />', $lines) . '</div>';
}

/**
 * What went back of an order, as the buyer's printed summary says it: the
 * order page's words for the refund, and the rows under the total. An order
 * whose refund wrote no amount has the words alone. Pure when $back is given.
 *
 * @param array    $order the orders row with pg_order_print_refund_row()
 * @param int|null $back  what came off the order (pg_order_net_of())
 * @return array words ('' without a refund); rows of label, amount (minor
 *               units), negative and grand, as pg_order_print_totals() has them
 */
function pg_order_print_refund(array $order, $back = null)
{
    $net = pg_order_net_of($order, $back);
    $rows = array();

    foreach (array('refunded' => lang('Total Refunded'), 'credited' => lang('Credited on return invoices')) as $key => $label) {
        if ($net[$key] > 0) {
            $rows[] = array('label' => $label, 'amount' => $net[$key], 'negative' => true, 'grand' => false);
        }
    }

    if ($rows) {
        $rows[] = array('label' => lang('Net Total'), 'amount' => max(0, $net['net']), 'negative' => false, 'grand' => true);
    }

    return array('words' => pg_order_page_refund_words($order), 'rows' => $rows);
}

/**
 * The columns pg_order_print_refund() reads beside an order's total and
 * status, those a later upgrade brings left out while they are missing.
 *
 * @param int $order_id
 * @return array
 */
function pg_order_print_refund_row($order_id)
{
    $columns = array_filter(array('refunded_amount', 'refund_status', 'paid_at', 'erp_invoice_id'), function ($column) {
        return pg_schema_has('orders', $column);
    });
    $row = $columns ? db_item("SELECT " . implode(', ', $columns) . " FROM orders WHERE id = '" . (int) $order_id . "'") : null;

    return (is_array($row) ? $row : array()) + pg_order_refund_cards_of($order_id);
}

/**
 * Whether My Account's order page prints the products' order receipt
 * messages. They are written for a purchase that was made ("Thank you",
 * "Download now"): a cart has none yet, and of a cancelled order
 * pg_order_page_state_html() says what became of it. Pure.
 *
 * @param string $status orders.status
 * @return bool
 */
function pg_order_page_messages_shown($status)
{
    return !in_array((string) $status, array('incomplete', 'cancelled'), true);
}

/**
 * What the receipt page shows a browser that has not just completed an order.
 * The page only knows that this session has none, so it says when a receipt
 * is shown and nothing about whether an order exists.
 *
 * @param string|null $shop_url the shop's page, '' for none; null finds it
 * @return string HTML
 */
function pg_order_receipt_none_html($shop_url = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_link_landing.php');

    if ($shop_url === null) {
        // The shop's pages draw nothing while it is switched off.
        $shop_url = pg_shop_off() ? '' : pg_wishlist_widget_shop_url(0);
    }

    return '<div class="order_receipt_none">
            <p>' . h(lang('A receipt is shown on this page only right after an order. Its copy is sent by e-mail.')) . '</p>
            ' . pg_mail_link_way_on_html($shop_url, ((string) $shop_url !== '') ? lang('Continue Shopping') : '') . '
        </div>';
}

/**
 * How often a recurring line is charged, for the receipt e-mail, whose
 * recurring charges have no column for it. The words are those of the page's
 * column.
 *
 * @param string $frequency the payment period as stored, "Monthly"
 * @param bool   $email     the receipt is drawn for an e-mail
 * @return string HTML, '' on the page and for a line without one
 */
function pg_order_receipt_frequency_line($frequency, $email)
{
    if (!$email || ((string) $frequency === '')) {
        return '';
    }

    return '<div>' . h(lang('Frequency')) . ': ' . h(lang((string) $frequency)) . '</div>';
}

/**
 * The texts of one line of the plain-text receipt, joined by commas. An
 * empty one (a recurring product without a payment period) leaves no comma
 * behind. Pure.
 *
 * @param array $parts
 * @return string
 */
function pg_order_receipt_plain_parts(array $parts)
{
    return implode(', ', array_filter(array_map('strval', $parts), 'strlen'));
}

/**
 * The parcels of an address as My Account's order page lists them, oldest
 * first: each at the carrier and the link its row names, else the ones worked
 * out from the shipping method (pg_shipment_view()). A row without a number
 * is no parcel. The custom layout loops over the same list.
 *
 * @param array  $rows    rows of pg_shipment_rows()
 * @param string $method  the address's method (pg_shipment_methods())
 * @param string $default the site's default carrier (pg_shipping_default_carrier())
 * @return array list of pg_shipment_view() rows (number, carrier_name, url)
 */
function pg_order_page_parcels($rows, $method, $default)
{
    $parcels = array();

    foreach ((array) $rows as $row) {
        $view = pg_shipment_view($row, $method, $default);

        if ($view['number'] !== '') {
            $parcels[] = $view;
        }
    }

    return $parcels;
}

/**
 * The parcels' line under an address of My Account's order page: every number,
 * linked when there is a page to follow it at, with its carrier's name. Pure.
 *
 * @param array $parcels pg_order_page_parcels()
 * @return string HTML, '' without a parcel
 */
function pg_order_page_parcels_html(array $parcels)
{
    if (!$parcels) {
        return '';
    }

    $shown = array();

    foreach ($parcels as $parcel) {
        $number = h($parcel['number']);

        if ($parcel['url'] !== '') {
            $number = '<a href="' . h($parcel['url']) . '" target="_blank" rel="noopener">' . $number . '</a>';
        }

        $shown[] = $number . (($parcel['carrier_name'] !== '') ? ' (' . h($parcel['carrier_name']) . ')' : '');
    }

    return '<div style="margin-bottom: .5em">' . h(count($parcels) > 1 ? lang('Tracking Numbers') : lang('Tracking Number')) . ': ' . implode(', ', $shown) . '</div>';
}
