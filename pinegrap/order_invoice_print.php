<?php
/**
 * Pinegrap - The buyer's printable order summary.
 *
 * GET endpoint. Renders a print-friendly HTML page of the order that
 * the visitor can save as a PDF via the browser's "Print → Save as PDF"
 * dialog (Ctrl+P / Cmd+P). Auto-triggers the print dialog on load so
 * users land directly on the save sheet.
 *
 * It is no invoice: it has no invoice number. An order's ERP invoice is
 * opened by get_account_document.php (includes/fn/order_summary_sheet.php).
 *
 * Why HTML-print and not server-side PDF: pinegrap doesn't bundle a PDF
 * library (no tcpdf/mpdf/dompdf in assets/lib/). Shipping one would be
 * disproportionate for an order summary — browser print-to-PDF
 * is universal, looks identical, and needs zero extra dependencies.
 *
 * Request: GET order_id=N
 *   (no CSRF — pure read endpoint, no state changes)
 *
 * Security:
 *   1. The shop's placed orders must be open (pg_shop_part_open()): the
 *      shop is on, or it is off and still holds some.
 *   2. Ownership — the order's account (pg_order_rights_user_id()) must
 *      be the logged-in USER_ID, OR
 *      visitor is admin (USER_ROLE === 0). Guest orders cannot print
 *      via this endpoint (no auth mechanism); they must use the legacy
 *      retrieve-order flow.
 *
 * Sister endpoint: print_order.php is the BACKEND admin print view (gated
 * by validate_ecommerce_access). This file is the customer-facing
 * counterpart and intentionally bypasses the admin gate.
 *
 * @author      Erdal Güral (Kodpen)
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

pg_shop_part_refuse('orders');

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($order_id <= 0) {
    output_error(lang('Order id is missing.'));
}

$current_user_id = defined('USER_ID') ? (int)USER_ID : 0;
$is_admin        = defined('USER_ROLE') && (int)USER_ROLE === 0;

// Fetch order. Mirror the column list from _render_system_widget_order_view
// (legacy-safe SELECT — optional columns are probed separately below).
$order = db_item(
    "SELECT id, order_number, order_date, status,
            billing_first_name, billing_last_name, billing_company,
            billing_email_address, billing_phone_number, billing_salutation,
            billing_address_1, billing_address_2,
            billing_city, billing_state, billing_zip_code, billing_country,
            subtotal, discount, tax, shipping, surcharge, gift_card_discount, total,
            payment_method, transaction_id, special_offer_code,
            payment_installment, installment_charges,
            reference_code,
            user_id, contact_id
     FROM orders
     WHERE id = '" . e($order_id) . "'
     LIMIT 1"
);

// The order is its buyer's: the user_id of a counter sale is the cashier.
if ($order) {
    $order['user_id'] = pg_order_rights_user_id($order);
    $order['transaction_id'] = pg_payment_unanswered_shown($order['transaction_id']);
}

// Order ids are sequential: another customer's order answers as a missing
// one does, so a guessed id tells nothing about whether that order exists.
// The owner is checked before anything else of the order is read. Customer
// can print own; admin can print any (the same rule as cancel_order.php).
$order_lookup_refused = !$order
    || (!$is_admin && (($current_user_id <= 0) || ((int)$order['user_id'] !== $current_user_id)));

if ($order_lookup_refused && $order) {
    log_activity(pg_log_lang(array('string' => 'Access denied — non-owner attempted to print invoice for order #{var:1}', 'vars' => array($order_id))));
}

if ($order_lookup_refused) {
    output_error(lang('Order not found.'), 404);
}

// The parcel numbers, for the customer's own copy. They live in
// shipping_tracking_numbers, one row per parcel: this used to print
// orders.tracking_code, which is the campaign code the visitor arrived with
// (?t=, stored beside the utm_* fields) and reads on an invoice as the number
// the customer is supposed to hand to the courier.
$tracking_rows = db_items("SELECT ship_to_id, number FROM shipping_tracking_numbers
    WHERE (order_id = '" . e($order_id) . "') AND (TRIM(number) != '')
    ORDER BY id ASC");

// Items: the display name is the short description (falling back to the
// Product ID), the SKU column is the Product ID (order_items.product_name).
$items = db_items(
    "SELECT oi.id AS item_id, oi.ship_to_id, oi.product_name,
            oi.quantity, oi.price, oi.recurring_start_date, oi.calendar_event_id, oi.recurrence_number,
            " . pg_order_line_title_sql('oi', 'p') . " AS short_description, " . pg_order_line_recurring_sql('oi') . " AS recurring, p.start
     FROM order_items oi
     LEFT JOIN products p ON oi.product_id = p.id
     WHERE oi.order_id = '" . e($order_id) . "'
     ORDER BY oi.id ASC"
);
if (!is_array($items)) $items = array();

// The lines charged with the order make up the subtotal; recurring lines
// whose payments start later are listed apart, below the totals.
$print_lines = pg_order_print_lines(
    $items,
    (int)$order['order_date'],
    (ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'ClearCommerce')
);

// The shipping addresses, each with its own parcels when there are several.
$ship_tos = db_items(
    "SELECT id, first_name, last_name, company, phone_number,
            address_1, address_2, " . (pg_ship_to_district_ready() ? "district, " : "") . "city, state, zip_code, country
     FROM ship_tos
     WHERE order_id = '" . e($order_id) . "' AND complete = 1
     ORDER BY id ASC"
);
$shipping = pg_order_print_addresses(
    is_array($ship_tos) ? $ship_tos : array(),
    is_array($tracking_rows) ? $tracking_rows : array()
);

// Under a line of an order sent to several addresses: the one it goes to.
$line_address = function ($item) use ($shipping) {
    $address = $shipping['addresses'][(int)$item['ship_to_id']] ?? null;

    if (($address === null) || ($address['line_label'] === '')) {
        return '';
    }

    // "Shipping Address 2: " is the software's, the name after it is not.
    $label = $address['heading'] . ': ';
    $named = strpos($address['line_label'], $label) === 0;

    return '<div class="to">' . ($named ? h($label) . pg_rtl_isolate(h(substr($address['line_label'], strlen($label)))) : h($address['line_label'])) . '</div>';
};

// Under a line that reserved an event: which date, as the order page names it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_order_told.php');
$line_event = function ($item) {
    if ((CALENDARS != TRUE) || ((int)$item['calendar_event_id'] <= 0)) {
        return '';
    }

    $words = pg_order_view_told_event_words(pg_calendar_event_order_line((int)$item['calendar_event_id'], (int)$item['recurrence_number']));

    return '<div class="to">' . pg_rtl_isolate(h($words)) . '</div>';
};

// What a bundle held when it was sold, under its line.
$bundle_contents = pg_bundle_order_contents($order_id);
$line_contents = function ($item) use ($bundle_contents) {
    $contents = pg_bundle_contents_line($bundle_contents, $item['item_id']);
    return ($contents !== '') ? '<div class="to">' . pg_rtl_isolate(h($contents)) . '</div>' : '';
};

// The company as it was on the day of the order; without a name, the site's
// title, hostname as a last resort.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/company_renamed.php');
$company = pg_company_at((int)$order['order_date']);
$site_name = $company['name'];
if ($site_name === '' && defined('TITLE')) $site_name = trim((string)TITLE);
if ($site_name === '' && defined('HOSTNAME')) $site_name = (string)HOSTNAME;

// Every amount in the currency the order is kept in, whatever currency the
// visitor picked: a sheet printed years later shows what was charged and not
// today's rate of it.
$order_charged = pg_order_kept_in($order_id);
$fmt = function ($cents) use ($order_charged) {
    return pg_order_money($order_charged, (int)$cents);
};

// Order date — int unix timestamp, same as widget.
$order_date_ts = (int)$order['order_date'];
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/paper_date.php');
// The month as a word where the paper's language and the site differ on the
// order of day and month.
$paper_date = function ($time, $parts) {
    $worded = pg_paper_date(date('Y-m-d H:i:s', $time), ($parts === 'date') ? 'date' : 'date and time');

    return ($worded !== '') ? $worded : pg_short_time_text($time, $parts);
};
$order_date_str = $order_date_ts > 0 ? $paper_date($order_date_ts, 'date_and_time') : '';

// Billing one-liner blocks
$billing_lines = array_merge(
    pg_address_lines(array('salutation' => '', 'country_label' => pg_order_view_country($order['billing_country'])) + pg_address_of($order, 'billing_')),
    array_filter(array((string)$order['billing_phone_number'], pg_privacy_shown_address($order['billing_email_address'])), 'strlen')
);

// The state the order page shows: an unpaid order awaits its payment.
$order_state = pg_order_customer_state_of($order);

// What went back of it since, as the order page says it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
$order_refund = pg_order_print_refund(pg_order_print_refund_row($order_id) + $order);

// What the return paid of an exchange order and what is left of it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_names.php');
$exchange_due = pg_order_exchange_due($order_id);

// The seller's address, under its name.
$seller_lines = pg_order_summary_seller_lines($company);

// Whether the order's prices hold their tax: it is then said, not added.
$include_tax = pg_order_include_tax($order_id);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');
$tax_amount = function ($cents) use ($fmt, $include_tax) {
    return pg_order_tax_words($include_tax, $cents, '<bdi dir="ltr">' . h($fmt($cents)) . '</bdi>');
};

// The captions of the totals rows (pg_order_print_totals()); a gift card row
// brings its own.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');
$total_labels = array(
    'subtotal'            => lang('Subtotal'),
    'discount'            => lang('Discount'),
    'tax'                 => lang('Tax'),
    'shipping'            => lang('Shipping'),
    'surcharge'           => lang('Surcharge'),
    'installment_charges' => lang('Installment Charge'),
    'total'               => lang('Total'),
);

header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="<?= h(lang(array('info' => true))) ?>"<?= pg_tr_dir_attr(lang(array('info' => true))) ?>>
<head>
<meta charset="utf-8">
<title><?= h(lang('Order summary') . ' #' . (string)$order['order_number']) ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
    *,*::before,*::after{box-sizing:border-box}
    body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#212529;line-height:1.5;margin:0;padding:2rem;background:#f5f5f5}
    .invoice{max-width:820px;margin:0 auto;background:#fff;padding:2.5rem;box-shadow:0 0 10px rgba(0,0,0,.08)}
    .hdr{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #212529;padding-bottom:1rem;margin-bottom:1.5rem}
    .hdr h1{margin:0;font-size:1.75rem}
    .hdr .meta{text-align:end;font-size:.9rem;color:#6c757d}
    .hdr .meta strong{color:#212529;display:block;font-size:1.1rem}
    .addrs{display:flex;flex-wrap:wrap;gap:1.25rem 2rem;margin-bottom:1.5rem}
    .addrs .col{flex:1 1 13rem;min-width:0}
    .to{font-size:.85rem;color:#6c757d}
    .addrs h3{font-size:.85rem;text-transform:uppercase;color:#6c757d;letter-spacing:.05em;margin:0 0 .5rem}
    .addrs .lines{font-size:.95rem}
    table{width:100%;border-collapse:collapse;margin-bottom:1rem}
    th{text-align:start;font-size:.8rem;text-transform:uppercase;color:#6c757d;border-bottom:2px solid #dee2e6;padding:.5rem .25rem}
    td{padding:.65rem .25rem;border-bottom:1px solid #f1f3f5;vertical-align:top;font-size:.95rem;overflow-wrap:anywhere}
    .addrs .lines{overflow-wrap:anywhere}
    td.num,th.num{text-align:end;white-space:nowrap}
    .totals{margin-inline-start:auto;width:50%;max-width:320px;font-size:.95rem}
    .totals .row{display:flex;justify-content:space-between;padding:.4rem 0}
    .totals .grand{border-top:2px solid #212529;margin-top:.25rem;padding-top:.6rem;font-weight:700;font-size:1.1rem}
    .note{margin-bottom:1.5rem;font-size:.95rem;overflow-wrap:anywhere}
    h3.later{font-size:.85rem;text-transform:uppercase;color:#6c757d;letter-spacing:.05em;margin:1.5rem 0 .5rem}
    .meta-row{font-size:.85rem;color:#6c757d;margin-top:1.5rem;border-top:1px solid #dee2e6;padding-top:1rem;display:flex;justify-content:space-between;flex-wrap:wrap;gap:.5rem 1.5rem}
    .actions{max-width:820px;margin:0 auto 1rem;text-align:end}
    .actions button{background:#0d6efd;color:#fff;border:0;padding:.55rem 1.25rem;border-radius:.35rem;font-size:.95rem;cursor:pointer}
    .actions button:hover{background:#0b5ed7}
    /* On a phone the item name keeps room beside the figures, and the
       headings of a longer language do not push the Total column out. */
    @media screen and (max-width:600px){
        body{padding:.5rem}
        .invoice{padding:.75rem}
        th{font-size:.65rem;padding:.5rem .2rem}
        td{font-size:.85rem;padding:.65rem .2rem}
        th:first-child,td:first-child{min-width:6rem}
        th:nth-child(2),td:nth-child(2){min-width:3.5rem;overflow-wrap:anywhere}
        .totals{width:100%;max-width:none}
        .totals .row{gap:1rem}
    }
    @media print{
        body{padding:0;background:#fff}
        .invoice{box-shadow:none;padding:1rem;max-width:none}
        .actions{display:none}
        /* A line, the totals and an address never split between two
           sheets; the item heading (a <thead>) repeats on each. */
        tr,.totals,.addrs .col{break-inside:avoid}
    }
<?= pg_rtl_paper_css('.hdr .meta div,.to,.totals .row span,.meta-row div') ?></style>
</head>
<body>
<div class="actions">
    <button type="button" onclick="window.print()"><?= h(lang('Print')) ?></button>
</div>
<div class="invoice">
    <div class="hdr">
        <div>
            <h1><?= h(lang('Order summary')) ?></h1>
            <?php if ($site_name !== ''): ?>
                <div style="font-size:.95rem;color:#6c757d"><?= pg_rtl_isolate(h($site_name)) ?></div>
            <?php endif; ?>
            <?php foreach ($seller_lines as $seller_line): ?>
                <div class="to"><?= pg_rtl_isolate(h($seller_line)) ?></div>
            <?php endforeach; ?><?= ($company['phone'] !== '') ? '<div class="to">' . pg_organization_phone_html($company['phone'], false) . "</div>\n" : '' ?>
        </div>
        <div class="meta">
            <strong><?= pg_rtl_isolate(h('#' . (string)$order['order_number'])) ?></strong>
            <?php if ($order_date_str !== ''): ?>
                <div><?= h($order_date_str) ?></div>
            <?php endif; ?>
            <?php if (!empty($order['reference_code'])): ?>
                <div><?= h(lang('Reference Code')) ?>: <?= pg_rtl_isolate(h((string)$order['reference_code'])) ?></div>
            <?php endif; ?>
            <div><?= h(lang('Status')) ?>: <?= h($order_state['text']) ?></div>
            <?php if ($order_refund['words'] !== ''): ?>
                <div><?= h($order_refund['words']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="addrs">
        <div class="col">
            <h3><?= h(lang('Billing Address')) ?></h3>
            <div class="lines">
                <?php foreach ($billing_lines as $ln): ?>
                    <div><?= pg_rtl_isolate(h($ln)) ?></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php foreach ($shipping['addresses'] as $address): ?>
            <?php if (!empty($address['lines'])): ?>
                <div class="col">
                    <h3><?= h($address['heading']) ?></h3>
                    <div class="lines">
                        <?php foreach ($address['lines'] as $ln): ?>
                            <div><?= pg_rtl_isolate(h($ln)) ?></div>
                        <?php endforeach; ?>
                        <?php if (!empty($address['parcels'])): ?>
                            <div class="to"><?= h(lang('Tracking Numbers')) ?>: <?= implode(', ', array_map('pg_rtl_isolate', array_map('h', $address['parcels']))) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <?= pg_order_note_print_html(pg_order_note($order_id), '<h3 class="later">' . h(lang('Your note')) . '</h3>', 'note') ?>

    <table>
        <thead>
            <tr>
                <th><?= h(lang('Item')) ?></th>
                <th><?= h(lang('SKU')) ?></th>
                <th class="num"><?= h(lang('Qty')) ?></th>
                <th class="num"><?= h(lang('Price')) ?></th>
                <th class="num"><?= h(lang('Total')) ?></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($print_lines['charged'] as $it):
                $qty = (int)$it['quantity'];
                $unit = (int)$it['price'];
                $line = (int)$it['line_total'];
            ?>
                <tr>
                    <td><?= pg_rtl_isolate(h(trim((string)($it['short_description'] ?? '')) !== '' ? pg_tr_data_text((string)$it['short_description']) : (string)$it['product_name'])) ?><?= $line_event($it) ?><?= $line_contents($it) ?><?= $line_address($it) ?></td>
                    <td><?= pg_rtl_isolate(h((string)$it['product_name'])) ?></td>
                    <td class="num"><?= h((string)$qty) ?></td>
                    <td class="num"><?= pg_rtl_isolate(h($fmt($unit))) ?></td>
                    <td class="num"><?= pg_rtl_isolate(h($fmt($line))) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <div class="totals">
        <?php foreach (pg_order_print_totals($order, pg_credit_order_totals_lines((int) $order['id'], (int) $order['gift_card_discount'])) as $total_row):
            $total_amount = '<bdi dir="ltr">' . ($total_row['negative'] ? '-' : '') . h($fmt($total_row['amount'])) . '</bdi>';
        ?>
            <?php if ($total_row['key'] === 'tax'):
                foreach (pg_tax_rows(pg_order_tax_lines($order_id, $total_row['amount']), $total_labels['tax'], $tax_amount($total_row['amount']), $tax_amount) as $tax_row): ?>
            <div class="row"><span><?= $tax_row['label_html'] ?></span><span><?= $tax_row['amount'] ?></span></div>
            <?php endforeach;
                continue;
            endif; ?>
            <div class="row<?= $total_row['grand'] ? ' grand' : '' ?>"><span><?= h($total_row['label'] ?? $total_labels[$total_row['key']]) ?></span><span><?= $total_amount ?></span></div>
        <?php endforeach; ?>
        <?php foreach ($order_refund['rows'] as $refund_row): ?>
            <div class="row<?= $refund_row['grand'] ? ' grand' : '' ?>"><span><?= h($refund_row['label']) ?></span><span><bdi dir="ltr"><?= $refund_row['negative'] ? '-' : '' ?><?= h($fmt($refund_row['amount'])) ?></bdi></span></div>
        <?php endforeach; ?>
        <?php if ($exchange_due !== null): ?>
            <?php if ($exchange_due['paid'] > 0): ?>
            <div class="row"><span><?= h(lang('Paid by a return')) ?></span><span><bdi dir="ltr">-<?= h($fmt($exchange_due['paid'])) ?></bdi></span></div>
            <?php endif; ?>
            <div class="row grand"><span><?= h(lang('Still to pay')) ?></span><span><bdi dir="ltr"><?= h($fmt($exchange_due['left'])) ?></bdi></span></div>
        <?php endif; ?>
        <?php if ((int)$order['payment_installment'] > 1): ?>
            <div class="row" style="font-size:.85rem;color:#6c757d">
                <span><?= h((int)$order['payment_installment'] . ' ' . lang('Installments')) ?></span>
                <span><?= pg_rtl_isolate(h($fmt((int)round((int)$order['total'] / (int)$order['payment_installment'])))) ?> / <?= h(lang('month')) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!empty($print_lines['later'])): ?>
        <h3 class="later"><?= h(lang('Recurring Payments')) ?></h3>
        <table>
            <thead>
                <tr>
                    <th><?= h(lang('Item')) ?></th>
                    <th><?= h(lang('Start Date')) ?></th>
                    <th class="num"><?= h(lang('Qty')) ?></th>
                    <th class="num"><?= h(lang('Price')) ?></th>
                    <th class="num"><?= h(lang('Total')) ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($print_lines['later'] as $it): ?>
                    <tr>
                        <td><?= pg_rtl_isolate(h(trim((string)($it['short_description'] ?? '')) !== '' ? pg_tr_data_text((string)$it['short_description']) : (string)$it['product_name'])) ?><?= $line_event($it) ?><?= $line_contents($it) ?><?= $line_address($it) ?></td>
                        <td><?= h($paper_date(strtotime((string)$it['starts']), 'date')) ?></td>
                        <td class="num"><?= h((string)(int)$it['quantity']) ?></td>
                        <td class="num"><?= pg_rtl_isolate(h($fmt((int)$it['price']))) ?></td>
                        <td class="num"><?= pg_rtl_isolate(h($fmt((int)$it['line_total']))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="meta-row">
        <?php if (!empty($order['payment_method'])): ?>
            <div><?= h(lang('Payment Method')) ?>: <strong><?= h(pg_payment_method_label($order['payment_method'])) ?></strong></div>
        <?php endif; ?>
        <?php if (!empty($order['transaction_id'])): ?>
            <div><?= h(lang('Transaction ID')) ?>: <?= pg_rtl_isolate(h((string)$order['transaction_id'])) ?></div>
        <?php endif; ?>
        <?php if (!empty($shipping['parcels'])): ?>
            <div><?= h(lang('Tracking Numbers')) ?>: <?= implode(', ', array_map('pg_rtl_isolate', array_map('h', $shipping['parcels']))) ?></div>
        <?php endif; ?>
        <?php if (!empty($order['special_offer_code'])): ?>
            <div><?= h(lang('Special Offer Code')) ?>: <?= pg_rtl_isolate(h((string)$order['special_offer_code'])) ?></div>
        <?php endif; ?>
    </div>
</div>
<script>
    // Auto-open the print dialog once the page is fully rendered.
    // Wrapped in try/catch so blocked print() (very rare browser policy)
    // doesn't surface as an uncaught error to the visitor.
    window.addEventListener('load', function () {
        try { window.print(); } catch (e) {}
    });
</script>
</body>
</html>
