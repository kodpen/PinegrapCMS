<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - an invoice typed in by hand.
 *
 * The order bridge raises an invoice from what the shop sold; this raises one
 * from what an operator types - a sale outside the shop, or a supplier's
 * invoice - in the base currency or in one the ERP allows.
 *
 * A typed invoice has two states. A draft is the header and its lines saved
 * so the operator can come back to them: no document number is taken and
 * nothing is posted to the account. Issuing turns the draft into a document:
 * the number, the recomputed totals and the movement on the account land in
 * one transaction, the same way the bridge does it. An issued invoice is not
 * edited afterwards.
 *
 * The figures are worked out here once, through the money helpers, and the
 * PHP is the authority: whatever a screen shows while the lines are being
 * typed is a preview of what this file will compute.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');

/**
 * The pseudo-series a draft is filed under.
 *
 * uniq_number(direction, series, number, issue_year) would let only one
 * blank-numbered row exist, so a draft carries this series, issue year 0 and
 * its own id as the number. No real series may be given this name; issuing
 * refuses to spend a number from it.
 */
if (!defined('ERP_DRAFT_SERIES')) {
    define('ERP_DRAFT_SERIES', '_D');
}

/** The most lines one typed invoice may carry. */
if (!defined('ERP_MANUAL_MAX_LINES')) {
    define('ERP_MANUAL_MAX_LINES', 200);
}

/**
 * The series an invoice is numbered in when it is issued.
 *
 * A sales invoice takes the invoice series (config.erp_default_series). A
 * purchase invoice cannot share it: the number printed on a document is what
 * identifies it, and on one series the year's first purchase bill and first
 * sales invoice would both read PGF2026000000001. The site may name a series
 * in config.php (ERP_PURCHASE_INVOICE_SERIES); otherwise it is the invoice
 * series with an A after it, the way delivery notes take an S and returns an
 * I. Bills already issued keep their numbers.
 *
 * @param string      $direction  sales | purchase
 * @param string|null $series     the invoice series to work it out for; null
 *                                for the one that is set
 * @return string
 */
function erp_invoice_series($direction = 'sales', $series = null)
{
    if ($series === null) {
        $series = defined('ERP_DEFAULT_SERIES') ? trim((string) ERP_DEFAULT_SERIES) : 'PGF';
    }

    if ((string) $direction !== 'purchase') {
        return $series;
    }

    if (defined('ERP_PURCHASE_INVOICE_SERIES') && (trim((string) ERP_PURCHASE_INVOICE_SERIES) !== '')) {
        return trim((string) ERP_PURCHASE_INVOICE_SERIES);
    }

    // No invoice series is no purchase series either: issuing refuses both.
    return ($series !== '') ? $series . 'A' : '';
}

/**
 * Work out the lines and the totals of a typed invoice.
 *
 * Pure: reads nothing and writes nothing, so a screen can show the result
 * before anything is saved and the same call is made again when a draft is
 * issued. Rows with nothing typed in them are skipped rather than refused.
 * A quantity is taken at the four places it is stored with
 * (erp_quantity_round()), so a line is priced with what is saved.
 *
 * Per line two discounts may apply, in this order: the store's campaign on
 * the product (offer_discount_rate, a rate on the line total) and the
 * discount the operator typed (discount_rate, a rate on what the campaign
 * left). discount_amount is their sum, so every reader of the amount - the
 * document, the return, the export - sees one discount. The taxes are worked
 * out on what is left after both. The document totals follow the contract
 * the order bridge writes: subtotal is the sum of the line totals before any
 * discount, discount_total the sum of the discounts, tax_total the sum of the
 * VAT, and grand_total = subtotal - discount_total + tax_total.
 *
 * The taxes are taken per group of lines, not line by line (erp_rate_vat()):
 * the VAT of the lines with one VAT rate and one withholding rate on their
 * sum, spread back over them, so a line's VAT may be a kurus off its own
 * rate x amount while the lines add up to the document's VAT. An e-document
 * provider that works the VAT out from the rates comes to the same totals.
 *
 * Where the store names a second tax (erp_tax2_name()), a line may carry it
 * too: its own rate on the same net as the first, taken on the sum of the
 * lines at that rate. A line's tax_total is the sum of both and tax2_amount
 * the second's part, so every reader of the tax - the ledger, the totals,
 * the export - sees the whole of it; the document breaks it down. The
 * document's tax2_total is the sum of the second taxes.
 *
 * A line may carry VAT withholding (includes/erp/withholding.php): a code and
 * its share of the line's VAT - the list's share for a code it knows, the
 * given one otherwise. The document's withholding is each group's VAT times
 * its share, rounded once for the document and spread over the withheld
 * lines; withholding_total comes off the grand total, because the buyer pays
 * that part to the tax office and owes the rest.
 *
 * In a currency without decimals every amount - a line's total, its
 * discounts, the taxes - is rounded to the whole unit where it is worked
 * out, so the lines still add up to the document; a unit price stays as it
 * was typed.
 *
 * A sales line paid on the customer's behalf (includes/erp/on_behalf.php)
 * carries no tax: whatever rate came with it is taken off here, for every
 * writer. A purchase line keeps the tax its supplier charged.
 *
 * A refused line says which field on which row is wrong ('field', in the
 * lines[n][name] shape the form posts), so the screen can mark it.
 *
 * @param array $lines_in  Each: description, quantity, unit_price (kurus),
 *                         tax_rate, and optionally unit_price_fine (a price
 *                         finer than a hundredth, erp_price_exact()),
 *                         product_id, unit_code,
 *                         discount_rate, offer_id, offer_discount_rate,
 *                         withholding_code, withholding_rate, tax2_rate,
 *                         source_line, on_behalf
 * @param int    $step      pg_currency_minor_step() of the document's currency
 * @param string $direction sales | purchase: a purchase line keeps its tax
 * @return array ['lines' => array, 'totals' => array, 'error' => string, 'field' => string]
 */
function erp_manual_lines_build($lines_in, $step = 1, $direction = 'sales')
{
    $fail = function ($message, $field = '_error') {
        return array('lines' => array(), 'totals' => array(), 'error' => $message, 'field' => $field);
    };

    $lines_in = array_values((array) $lines_in);

    if (count($lines_in) > ERP_MANUAL_MAX_LINES) {
        return $fail(lang(array('string' => 'An invoice can carry at most {var:1} lines.', 'vars' => ERP_MANUAL_MAX_LINES)));
    }

    $lines = array();
    // What erp_rate_vat() takes for each built line, under the same key.
    $taxed = array();
    $subtotal = 0;
    $discount_total = 0;
    $row_no = 0;
    $tax2_on = erp_tax2_enabled();

    foreach ($lines_in as $index => $line) {
        $row_no++;
        $line = erp_on_behalf_line($line, $direction);

        // The posted name of a field on this row, for the screen to mark.
        $field = function ($name) use ($index) {
            return 'lines[' . $index . '][' . $name . ']';
        };

        $description = mb_substr(trim((string) ($line['description'] ?? '')), 0, 255);
        // Priced at the places the line is stored with: an issue rebuilds
        // the lines from what was stored (erp_invoice_issue()).
        $quantity = erp_quantity_round($line['quantity'] ?? 0);
        $price = erp_price_exact($line, 'unit_price');
        $tax_rate = (float) ($line['tax_rate'] ?? 0);
        $tax2_rate = $tax2_on ? (float) ($line['tax2_rate'] ?? 0) : 0.0;
        $discount_rate = (float) ($line['discount_rate'] ?? 0);
        $offer_rate = (float) ($line['offer_discount_rate'] ?? 0);
        $offer_id = (int) ($line['offer_id'] ?? 0);
        $product_id = (int) ($line['product_id'] ?? 0);

        $unit_code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($line['unit_code'] ?? '')));
        $unit_code = ($unit_code === '') ? 'C62' : substr($unit_code, 0, 10);

        // A share without a code is nothing. A code the list knows carries
        // the list's share, whatever came with it; only a code the list does
        // not know keeps the share it was given.
        $withholding_code = substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($line['withholding_code'] ?? '')), 0, 10);
        $withholding_rate = ($withholding_code === '') ? 0.0 : erp_withholding_code_rate($withholding_code);
        if (($withholding_code !== '') && ($withholding_rate <= 0)) {
            $withholding_rate = (float) ($line['withholding_rate'] ?? 0);
        }

        // A row with nothing typed in it is an empty row, not an error.
        if (($description === '') && ($quantity == 0) && ($price === '0') && ($product_id === 0)) {
            continue;
        }

        if ($description === '') {
            return $fail(lang(array('string' => 'Line {var:1} needs a description.', 'vars' => $row_no)), $field('description'));
        }
        if ($quantity <= 0) {
            return $fail(lang(array('string' => 'Line {var:1} needs a quantity greater than zero.', 'vars' => $row_no)), $field('quantity'));
        }
        if ($price[0] === '-') {
            return $fail(lang(array('string' => 'Line {var:1}: the unit price cannot be negative.', 'vars' => $row_no)), $field('unit_price'));
        }
        // The store names no second tax any more. A line that was written with
        // one is refused rather than taxed at less than its document says.
        if (!$tax2_on && ((float) ($line['tax2_rate'] ?? 0) > 0)) {
            return $fail(lang(array(
                'string' => 'Line {var:1} carries a second tax of {var:2} and the store names none. Name it again in Site Settings › Accounting › Documents, or save the lines without it.',
                'vars' => array($row_no, erp_percent_text($line['tax2_rate'])),
            )), $field('tax2_rate'));
        }
        if (!erp_price_fits($price, $quantity)) {
            return $fail(lang(array('string' => 'Line {var:1}: the amount is too large.', 'vars' => $row_no)), $field(erp_line_amount_fits(0, $quantity) ? 'unit_price' : 'quantity'));
        }
        if (($tax_rate < 0) || ($tax_rate > 100)) {
            return $fail(lang(array('string' => 'Line {var:1}: the VAT rate must be between 0 and 100.', 'vars' => $row_no)), $field('tax_rate'));
        }
        if (($tax2_rate < 0) || ($tax2_rate > 100)) {
            return $fail(lang(array('string' => 'Line {var:1}: the {var:2} rate must be between 0 and 100.', 'vars' => array($row_no, erp_tax2_name()))), $field('tax2_rate'));
        }
        if (($discount_rate < 0) || ($discount_rate > 100)) {
            return $fail(lang(array('string' => 'Line {var:1}: the discount must be between 0 and 100.', 'vars' => $row_no)), $field('discount_rate'));
        }
        if (($offer_rate < 0) || ($offer_rate > 100)) {
            return $fail(lang(array('string' => 'Line {var:1}: the campaign discount must be between 0 and 100.', 'vars' => $row_no)), $field('offer_discount_rate'));
        }
        if (($withholding_code !== '') && (($withholding_rate <= 0) || ($withholding_rate > 100))) {
            return $fail(lang(array('string' => 'Line {var:1}: withholding code {var:2} is not in the list; its share has to be given.', 'vars' => array($row_no, $withholding_code))), $field('withholding_code'));
        }
        if (($withholding_code !== '') && ($tax_rate <= 0)) {
            return $fail(lang(array('string' => 'Line {var:1}: VAT withholding needs VAT on the line.', 'vars' => $row_no)), $field('withholding_code'));
        }

        // A campaign rate without a campaign is a typed discount in the wrong
        // box; a campaign without a rate is nothing.
        if ($offer_rate <= 0) {
            $offer_id = 0;
        }

        $line_total = pg_round_to_step(erp_price_line_total($price, $quantity), $step);
        $offer_amount = ($offer_rate > 0) ? pg_round_to_step(erp_apply_rate($line_total, $offer_rate), $step) : 0;
        $typed_amount = ($discount_rate > 0) ? pg_round_to_step(erp_apply_rate($line_total - $offer_amount, $discount_rate), $step) : 0;
        $discount_amount = $offer_amount + $typed_amount;

        // The taxes come once every line is read: they are taken per group.
        // Withholding is a share of the VAT, the first tax; the second is
        // never withheld.
        $taxed[] = array(
            'net' => $line_total - $discount_amount,
            'tax_rate' => $tax_rate,
            'withholding_rate' => $withholding_rate,
            'tax2_rate' => $tax2_rate,
        );

        $built_line = erp_price_fine_of($line, 'unit_price') + array(
            'product_id' => max(0, $product_id),
            'description' => $description,
            'quantity' => $quantity,
            'unit_code' => $unit_code,
            'unit_price' => erp_price_pair($price)['price'],
            'offer_id' => max(0, $offer_id),
            'offer_discount_rate' => $offer_rate,
            'offer_discount_amount' => $offer_amount,
            'discount_rate' => $discount_rate,
            'discount_amount' => $discount_amount,
            'tax_rate' => $tax_rate,
            'tax_total' => 0,
            'tax2_rate' => $tax2_rate,
            'tax2_amount' => 0,
            'withholding_code' => $withholding_code,
            'withholding_rate' => $withholding_rate,
            'withholding_amount' => 0,
            'line_total' => $line_total,
            'on_behalf' => erp_on_behalf_marked($line) ? 1 : 0,
        );

        // The purchase order line this line stands for, or an order line's
        // own key (includes/erp/purchase_orders.php): carried as it came,
        // never worked out, and left off a line that has none.
        $source_line = erp_source_line_key($line['source_line'] ?? '');
        if ($source_line !== '') {
            $built_line['source_line'] = $source_line;
        }

        $lines[] = $built_line;

        $subtotal += $line_total;
        $discount_total += $discount_amount;
    }

    $taxes = erp_rate_vat($taxed, $step);

    foreach (array_keys($lines) as $index) {
        $line_taxes = $taxes['lines'][$index];
        $lines[$index]['tax_total'] = $line_taxes['vat'] + $line_taxes['tax2'];
        $lines[$index]['tax2_amount'] = $line_taxes['tax2'];
        $lines[$index]['withholding_amount'] = $line_taxes['withholding'];
    }

    $tax_total = $taxes['vat'] + $taxes['tax2'];
    $tax2_total = $taxes['tax2'];
    $withholding_total = $taxes['withholding'];

    return array(
        'lines' => $lines,
        'totals' => array(
            'subtotal' => $subtotal,
            'discount_total' => $discount_total,
            'tax_total' => $tax_total,
            'tax2_total' => $tax2_total,
            'withholding_total' => $withholding_total,
            'grand_total' => $subtotal - $discount_total + $tax_total - $withholding_total,
        ),
        'error' => '',
        'field' => '',
    );
}

/**
 * A purchase order line key as it is stored (erp_invoice_items.source_line,
 * the order's line_data): letters and digits, at most 16 of them. Nothing
 * but zeros is no key: the editor empties a cleared row's hidden fields to 0.
 *
 * @param mixed $value
 * @return string  '' when there is no key
 */
function erp_source_line_key($value)
{
    $key = substr(preg_replace('/[^A-Za-z0-9]/', '', (string) $value), 0, 16);

    return (trim($key, '0') === '') ? '' : $key;
}

/**
 * Whether the line table carries the campaign columns (4.58).
 *
 * @return bool
 */
function erp_invoice_lines_have_offers()
{
    static $has = null;

    if ($has === null) {
        $has = function_exists('waf_table_has_column') && waf_table_has_column('erp_invoice_items', 'offer_discount_rate');
    }

    return $has;
}

/**
 * Whether the line table carries the purchase order line key (10.58).
 *
 * @return bool
 */
function erp_invoice_lines_have_source()
{
    static $has = null;

    if ($has === null) {
        $has = function_exists('waf_table_has_column') && waf_table_has_column('erp_invoice_items', 'source_line');
    }

    return $has;
}

/**
 * Read and check the header of a typed invoice.
 *
 * Shared by the draft save and the issue step so the two cannot drift apart
 * on what an acceptable account or currency is.
 *
 * @param array $data  See erp_invoice_draft_save()
 * @return array ['header' => array, 'error' => string]
 */
function erp_manual_header_build($data)
{
    $fail = function ($message, $field = '_error') {
        return array('header' => array(), 'error' => $message, 'field' => $field);
    };

    $direction = (($data['direction'] ?? 'sales') === 'purchase') ? 'purchase' : 'sales';
    $account_id = (int) ($data['account_id'] ?? 0);

    if (($account_id <= 0) || !is_array(erp_account($account_id))) {
        return $fail(lang('Choose an account.'), 'account_id');
    }

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($data['currency'] ?? $base)));

    if (!erp_fx_currency_allowed($currency)) {
        return $fail(lang('That currency is not enabled for the ERP.'), 'currency');
    }

    $exchange_rate = ($currency === $base) ? 1.0 : (float) ($data['exchange_rate'] ?? 0);

    if (($refusal = erp_exchange_rate_refusal($exchange_rate)) !== '') {
        return $fail($refusal, 'exchange_rate');
    }

    $today = date('Y-m-d');
    $issue_date = (string) ($data['issue_date'] ?? $today);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $issue_date)) {
        $issue_date = $today;
    }

    // No due date given: the account's payment term, or the store's default,
    // counted from the issue date.
    $due_date = (string) ($data['due_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $due_date)) {
        $due_date = erp_account_due_date($account_id, $issue_date);
    }

    $supplier_invoice_date = (string) ($data['supplier_invoice_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $supplier_invoice_date)) {
        $supplier_invoice_date = '0000-00-00';
    }

    return array(
        'header' => array(
            'direction' => $direction,
            'account_id' => $account_id,
            'currency' => $currency,
            'exchange_rate' => $exchange_rate,
            'exchange_rate_date' => (string) ($data['exchange_rate_date'] ?? $issue_date),
            'exchange_rate_source' => ($currency === $base) ? 'base' : (string) ($data['exchange_rate_source'] ?? ''),
            'issue_date' => $issue_date,
            'due_date' => $due_date,
            // The supplier's own number and date on a purchase bill; a sales
            // invoice has neither.
            'supplier_invoice_no' => ($direction === 'purchase') ? mb_substr(trim((string) ($data['supplier_invoice_no'] ?? '')), 0, 32) : '',
            'supplier_invoice_date' => ($direction === 'purchase') ? $supplier_invoice_date : '0000-00-00',
            'notes' => mb_substr(trim((string) ($data['notes'] ?? '')), 0, 5000),
            'series' => trim((string) ($data['series'] ?? (defined('ERP_DEFAULT_SERIES') ? ERP_DEFAULT_SERIES : 'PGF'))),
            'created_by' => (int) ($data['created_by'] ?? 0),
        ),
        'error' => '',
        'field' => '',
    );
}

/**
 * Whether a due date falls before the invoice's own date. No due date
 * (empty or 0000-00-00) is never early.
 *
 * @param string $issue_date  Y-m-d
 * @param string $due_date    Y-m-d
 * @return bool
 */
function erp_invoice_due_before_issue($issue_date, $due_date)
{
    $due_date = (string) $due_date;

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due_date) !== 1 || ($due_date === '0000-00-00')) {
        return false;
    }

    return ($due_date < (string) $issue_date);
}

/**
 * The due date a rewritten draft keeps when its date or account was changed.
 *
 * The form shows the stored due date back, so a due date worked out from
 * the payment term would stay on the old date, or on the old account's
 * term. When the stored due date is the one the stored account's term gives
 * the stored date and the box still holds it, it follows the posted date and
 * account; a due date someone typed stays.
 *
 * @param string $issue_date         The date posted now
 * @param string $due_date           The due date posted now
 * @param string $stored_issue_date  The draft's stored date
 * @param string $stored_due_date    The draft's stored due date
 * @param string $stored_term_due    The stored account's term for the stored date
 * @param string $term_due           The posted account's term for the posted date
 * @return string
 */
function erp_invoice_due_date_redated($issue_date, $due_date, $stored_issue_date, $stored_due_date, $stored_term_due, $term_due)
{
    // A new date or a new account both show as a new term due date.
    if ((((string) $issue_date !== (string) $stored_issue_date) || ((string) $term_due !== (string) $stored_term_due))
        && ((string) $due_date === (string) $stored_due_date)
        && ((string) $stored_due_date === (string) $stored_term_due)) {
        return (string) $term_due;
    }

    return (string) $due_date;
}

/**
 * Why a draft opened from a delivery note cannot be a purchase, or ''.
 *
 * A delivery note is written only for a sale (erp_waybill_invoice_refusal()):
 * its goods went out to the account, which owes for them. Turned into a
 * purchase bill, the draft would credit the account instead and move the
 * goods into stock. Pure.
 *
 * @param array  $waybills   erp_waybills_for_invoice() rows
 * @param string $direction  sales | purchase
 * @return string
 */
function erp_invoice_waybill_direction_refusal($waybills, $direction)
{
    if (((string) $direction !== 'purchase') || empty($waybills)) {
        return '';
    }

    $first = reset($waybills);

    return lang(array(
        'string' => 'This draft invoices delivery note {var:1}, which is written for a sale. Keep it a sales invoice, or delete the draft.',
        'vars' => (string) ($first['full_number'] ?? ''),
    ));
}

/**
 * Why a draft made from a purchase order or a late fee cannot change side,
 * or ''.
 *
 * A draft billed against a purchase order (purchase_order_id) is the
 * supplier's bill for the goods ordered: as a sale it would charge the
 * supplier, take the goods out of stock, and the order, which counts only
 * purchase invoices, would never see them come in. A late fee draft
 * (late_fee_through) charges the customer: as a purchase it would owe the
 * customer the fee, and its days would still count as charged. Pure.
 *
 * @param array  $invoice       The stored erp_invoices row
 * @param string $direction     sales | purchase, the side asked for
 * @param string $order_number  The purchase order's number, for the message
 * @return string
 */
function erp_invoice_source_direction_refusal($invoice, $direction, $order_number = '')
{
    $invoice = (array) $invoice;
    $direction = ((string) $direction === 'purchase') ? 'purchase' : 'sales';

    if (((int) ($invoice['purchase_order_id'] ?? 0) > 0) && ($direction !== 'purchase')) {
        return lang(array(
            'string' => 'This draft is billed against purchase order {var:1}. Keep it a purchase invoice, or delete the draft.',
            'vars' => (string) $order_number,
        ));
    }

    $through = (string) ($invoice['late_fee_through'] ?? '');

    if (($direction === 'purchase') && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $through) === 1) && ($through !== '0000-00-00')) {
        return lang('This draft charges a late fee to the customer. Keep it a sales invoice, or delete the draft.');
    }

    return '';
}

/**
 * The refusal of erp_invoice_source_direction_refusal() for a stored draft,
 * with the purchase order's number looked up when it is needed.
 *
 * @param array  $invoice    The stored erp_invoices row
 * @param string $direction  sales | purchase
 * @return string
 */
function erp_invoice_source_direction_check($invoice, $direction)
{
    if (erp_invoice_source_direction_refusal($invoice, $direction) === '') {
        return '';
    }

    $order_id = (int) ($invoice['purchase_order_id'] ?? 0);
    $number = ($order_id > 0) ? (string) db_value("SELECT full_number FROM erp_purchase_orders WHERE id = '" . $order_id . "' LIMIT 1") : '';

    return erp_invoice_source_direction_refusal($invoice, $direction, ($number !== '') ? $number : ('#' . $order_id));
}

/**
 * What the screen says when a purchase invoice carries a supplier's number
 * that another document of the same account carries: the same paper typed
 * twice is owed, and paid, twice. A word and no refusal, as a supplier may
 * begin its numbers anew. Pure.
 *
 * @param string $number the supplier's invoice number
 * @param array  $other  full_number of the other document, '' for a draft
 * @param string $url    where the other document opens
 * @return string  HTML
 */
function erp_supplier_invoice_twice_text($number, $other, $url)
{
    $name = '<a href="' . h($url) . '">' . h(((string) $other['full_number'] !== '') ? (string) $other['full_number'] : lang('Draft')) . '</a>';

    return lang(array('string' => 'The supplier\'s invoice number {var:1} is on another invoice of this account too: {var:2}. Check that the same invoice is not recorded twice.', 'vars' => array(h((string) $number), $name)));
}

/**
 * erp_supplier_invoice_twice_text() of a stored purchase invoice, found by
 * the account and the number as the incoming e-invoices find theirs
 * (erp_edoc_inbox_proposal()).
 *
 * @param int $invoice_id
 * @return string  HTML, '' when the number stands alone
 */
function erp_supplier_invoice_twice_warning($invoice_id)
{
    $invoice = db_item("SELECT id, account_id, supplier_invoice_no FROM erp_invoices
        WHERE id = '" . (int) $invoice_id . "' AND direction = 'purchase' AND doc_type = 'invoice' AND supplier_invoice_no <> ''");

    if (!is_array($invoice)) {
        return '';
    }

    $other = db_item("SELECT id, full_number, status FROM erp_invoices
        WHERE direction = 'purchase' AND doc_type = 'invoice' AND account_id = '" . (int) $invoice['account_id'] . "'
          AND supplier_invoice_no = '" . escape((string) $invoice['supplier_invoice_no']) . "'
          AND id <> '" . (int) $invoice['id'] . "' AND status <> 'cancelled'
        ORDER BY (status = 'draft'), id LIMIT 1");

    if (!is_array($other)) {
        return '';
    }

    $url = (((string) $other['status'] === 'draft') ? 'edit_erp_invoice_draft.php' : 'edit_erp_invoice.php') . '?id=' . (int) $other['id'];

    return erp_supplier_invoice_twice_text($invoice['supplier_invoice_no'], $other, $url);
}

/**
 * Whether the line table keeps a unit price finer than a hundredth
 * (11.0.397).
 *
 * @return bool
 */
function erp_invoice_lines_have_fine_price()
{
    return pg_schema_has('erp_invoice_items', 'unit_price_fine');
}

/**
 * The fine unit price of a line for the write of its row, beside unit_price.
 *
 * @param array $line
 * @return string  '' while the column is missing
 */
function erp_invoice_line_fine_price_sql($line)
{
    if (!erp_invoice_lines_have_fine_price()) {
        return '';
    }

    return "
                unit_price_fine = '" . (int) (erp_price_fine_of($line, 'unit_price')['unit_price_fine'] ?? 0) . "',";
}

/**
 * What a draft holds, as one digest: the header fields and the lines its form
 * writes. What the save works out itself (the totals, the copy of the
 * account) and the rows' ids are left out, so a save that changes nothing
 * leaves the digest as it was. Pure.
 *
 * @param array $invoice the erp_invoices row
 * @param array $lines   its erp_invoice_items rows in line order
 * @return string
 */
function erp_invoice_draft_digest($invoice, $lines)
{
    $pick = function ($row, $fields) {
        $out = array();
        foreach ($fields as $field) {
            $out[] = (string) ($row[$field] ?? '');
        }
        return $out;
    };

    $parts = array($pick($invoice, array('direction', 'account_id', 'issue_date', 'due_date', 'currency', 'exchange_rate',
        'supplier_invoice_no', 'supplier_invoice_date', 'notes')));

    foreach ($lines as $line) {
        $part = $pick($line, array('product_id', 'description', 'quantity', 'unit_code', 'unit_price', 'offer_id',
            'offer_discount_rate', 'discount_rate', 'tax_rate', 'tax2_rate', 'withholding_code', 'withholding_rate', 'source_line'));

        // Only a marked line says so: a form opened before the update has the
        // digest of the same draft without the mark.
        if (erp_on_behalf_marked($line)) {
            $part[] = 'on_behalf';
        }

        $parts[] = $part;
    }

    // Only the lines that have a fine price, so the digest of any other draft
    // is what a form already open was given.
    foreach (array_values($lines) as $index => $line) {
        foreach (erp_price_fine_of($line, 'unit_price') as $fine) {
            $parts[] = array((string) $index, (string) $fine);
        }
    }

    // serialize() rather than json_encode(): it takes a text that is not
    // valid UTF-8 as it is.
    return sha1(serialize($parts));
}

/**
 * Save a typed invoice as a draft, or rewrite an existing draft.
 *
 * A draft takes no number and posts nothing: it is the header and the lines,
 * kept so the operator can come back. The lines are rewritten whole on every
 * save - a draft has no returns hanging on its lines, so nothing refers to
 * them by id.
 *
 * A foreign-currency draft may be saved without a rate; the rate is
 * required when the draft is issued.
 *
 * @param array $data        direction ('sales'|'purchase'), account_id,
 *                           currency, exchange_rate, exchange_rate_date,
 *                           exchange_rate_source, issue_date, due_date,
 *                           supplier_invoice_no, supplier_invoice_date, notes,
 *                           series, lines (see erp_manual_lines_build()),
 *                           created_by; quote_id, purchase_order_id and
 *                           late_fee_through only when the caller names them;
 *                           stored_was, the digest the draft had when it was
 *                           opened (erp_invoice_draft_digest()): another one
 *                           refuses the save
 * @param int   $invoice_id  0 to create, otherwise the draft to rewrite
 * @return array ['success' => bool, 'invoice_id' => int, 'error' => string],
 *               with 'stale' => true and 'stored_digest' on that refusal
 */
function erp_invoice_draft_save($data, $invoice_id = 0)
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'invoice_id' => 0, 'error' => $message, 'field' => $field);
    };

    $invoice_id = (int) $invoice_id;

    $built_header = erp_manual_header_build($data);
    if ($built_header['error'] !== '') {
        return $fail($built_header['error'], $built_header['field']);
    }
    $header = $built_header['header'];

    // An invoice due before its own date would be overdue the day it is
    // issued, in the reminders and the aging alike.
    if (erp_invoice_due_before_issue($header['issue_date'], $header['due_date'])) {
        return $fail(lang('The invoice cannot fall due before its date.'), 'due_date');
    }

    // A draft opened from a delivery note stays with the note's account,
    // and stays a sale.
    if (($invoice_id > 0) && function_exists('erp_waybills_for_invoice')) {
        if (($refusal = erp_waybill_account_refusal(erp_waybills_for_invoice($invoice_id), (int) $header['account_id'])) !== '') {
            return $fail($refusal, 'account_id');
        }
        if (($refusal = erp_invoice_waybill_direction_refusal(erp_waybills_for_invoice($invoice_id), $header['direction'])) !== '') {
            return $fail($refusal, 'direction');
        }
    }

    // A caller that does not know the on-behalf mark leaves the stored one.
    $lines_in = erp_on_behalf_fill_lines($data['lines'] ?? array(), erp_on_behalf_invoice_lines($invoice_id));
    $built = erp_manual_lines_build($lines_in, pg_currency_minor_step($header['currency']), $header['direction']);
    if ($built['error'] !== '') {
        return $fail($built['error'], $built['field']);
    }
    if (empty($built['lines'])) {
        return $fail(lang('Enter at least one line.'), 'lines[0][description]');
    }

    $totals = $built['totals'];
    $base = erp_base_currency();

    if (($header['currency'] !== $base) && !erp_base_amount_fits($totals['grand_total'], $header['exchange_rate'])) {
        return $fail(lang('The total is too large in the home currency.'), 'exchange_rate');
    }

    $grand_total_base = ($header['currency'] === $base)
        ? $totals['grand_total']
        : (($header['exchange_rate'] > 0) ? erp_home_value($totals['grand_total'], $header['exchange_rate']) : 0);

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $header_sql = "
            direction = '" . $header['direction'] . "',
            account_id = '" . $header['account_id'] . "',
            issue_date = '" . escape($header['issue_date']) . "',
            due_date = '" . escape($header['due_date']) . "',
            supplier_invoice_no = '" . escape($header['supplier_invoice_no']) . "',
            supplier_invoice_date = '" . escape($header['supplier_invoice_date']) . "',
            currency = '" . escape($header['currency']) . "',
            exchange_rate = '" . escape(erp_rate_text($header['exchange_rate'])) . "',
            exchange_rate_date = '" . escape($header['exchange_rate_date']) . "',
            exchange_rate_source = '" . escape($header['exchange_rate_source']) . "',
            subtotal = '" . (int) $totals['subtotal'] . "',
            discount_total = '" . (int) $totals['discount_total'] . "',
            shipping_total = 0,
            surcharge_total = 0,
            gift_card_total = 0,
            tax_total = '" . (int) $totals['tax_total'] . "'," . erp_tax2_total_sql($totals) . "
            withholding_total = '" . (int) $totals['withholding_total'] . "',
            grand_total = '" . (int) $totals['grand_total'] . "',
            grand_total_base = '" . (int) $grand_total_base . "',
            notes = '" . escape($header['notes']) . "',
            updated_at = '" . time() . "'";

    // The quote the draft was made from (8.58). Written only when the caller
    // names it: rewriting a draft from its form leaves the link as it was.
    if (array_key_exists('quote_id', $data) && waf_table_has_column('erp_invoices', 'quote_id')) {
        $header_sql .= ",
            quote_id = '" . (int) $data['quote_id'] . "'";
    }

    // The purchase order the draft was made from (10.58), the same way: its
    // lines name the order's lines in source_line.
    if (array_key_exists('purchase_order_id', $data) && waf_table_has_column('erp_invoices', 'purchase_order_id')) {
        $header_sql .= ",
            purchase_order_id = '" . (int) $data['purchase_order_id'] . "'";
    }

    // The last day a late fee draft charges for (10.61,
    // includes/erp/late_fee.php), the same way.
    if (array_key_exists('late_fee_through', $data) && waf_table_has_column('erp_invoices', 'late_fee_through')) {
        $through = (string) $data['late_fee_through'];
        $header_sql .= ",
            late_fee_through = " . ((preg_match('/^\d{4}-\d{2}-\d{2}$/', $through) === 1) ? "'" . escape($through) . "'" : "NULL");
    }

    // A withholding makes it a TEVKIFAT document; taking the last one off
    // makes it a sale again. Any other type (a purchase taken in from an
    // incoming e-invoice as IADE, say) is left as it was.
    $type_sql = ((int) $totals['withholding_total'] > 0)
        ? "'TEVKIFAT'"
        : "IF(invoice_type = 'TEVKIFAT', 'SATIS', invoice_type)";

    if ($invoice_id > 0) {

        $existing = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

        if (!is_array($existing)) {
            erp_tx_rollback();
            return $fail(lang('The invoice could not be found.'));
        }
        if ((string) $existing['status'] !== 'draft') {
            erp_tx_rollback();
            return $fail(lang('Only a draft can be edited. An issued invoice is corrected with a return.'));
        }

        // Every save writes the draft whole, so one from a screen opened
        // before somebody else's save would take that person's lines away.
        // The lines are read with a lock: a plain read inside a transaction
        // begun earlier would still see them as they were then.
        if ((string) ($data['stored_was'] ?? '') !== '') {
            $stored_digest = erp_invoice_draft_digest($existing, (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "' ORDER BY line_no ASC, id ASC FOR UPDATE"));

            if ($stored_digest !== (string) $data['stored_was']) {
                erp_tx_rollback();
                return array_merge(
                    $fail(lang('Somebody changed this draft while you were editing it, so it was neither saved nor issued. What you typed is still here: look at the saved draft in another tab, then save or issue again to replace it.')),
                    array('stale' => true, 'stored_digest' => $stored_digest)
                );
            }
        }

        // A draft made from a purchase order stays a purchase, a late fee
        // draft a sale.
        if (($refusal = erp_invoice_source_direction_check($existing, $header['direction'])) !== '') {
            erp_tx_rollback();
            return $fail($refusal, 'direction');
        }

        $ok = erp_query("UPDATE erp_invoices SET invoice_type = " . $type_sql . ", " . $header_sql . " WHERE id = '" . $invoice_id . "'");

        if (($ok === false) || (erp_query("DELETE FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "'") === false)
            || !erp_document_tax_parts_delete($invoice_id)) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

    } else {

        // The number is set to the row's own id right after the insert.
        // Until then it is a random one from the upper half of the column,
        // above any id in use: under one placeholder for all, drafts saved at
        // the same moment (several people, an API client, the repeats' job)
        // waited for each other on the unique key and the database refused
        // some of them with a deadlock.
        $ok = erp_query("INSERT INTO erp_invoices SET
            doc_type = 'invoice',
            invoice_type = '" . (((int) $totals['withholding_total'] > 0) ? 'TEVKIFAT' : 'SATIS') . "',
            series = '" . escape(ERP_DRAFT_SERIES) . "',
            number = 2147483648 + FLOOR(RAND() * 2147483647),
            issue_year = 0,
            full_number = '',
            order_id = 0,
            status = 'draft',
            is_internet_sale = 0,
            created_by = '" . $header['created_by'] . "',
            created_at = '" . time() . "'," . $header_sql);

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        $invoice_id = (int) mysqli_insert_id(db::$con);

        if (erp_query("UPDATE erp_invoices SET number = '" . $invoice_id . "' WHERE id = '" . $invoice_id . "'") === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');
    $line_no = 0;
    $written = array();

    foreach ($built['lines'] as $line) {
        $line_no++;

        $ok = erp_query("INSERT INTO erp_invoice_items SET
                invoice_id = '" . $invoice_id . "',
                line_no = '" . $line_no . "',
                product_id = '" . (int) $line['product_id'] . "',
                description = '" . escape($line['description']) . "',
                quantity = '" . number_format($line['quantity'], 4, '.', '') . "',
                unit_code = '" . escape($line['unit_code']) . "',
                unit_price = '" . (int) $line['unit_price'] . "'," . erp_invoice_line_fine_price_sql($line)
                . (erp_invoice_lines_have_offers() ? "
                offer_id = '" . (int) $line['offer_id'] . "',
                offer_discount_rate = '" . escape(number_format($line['offer_discount_rate'], 3, '.', '')) . "'," : "") . "
                discount_rate = '" . escape(number_format($line['discount_rate'], 3, '.', '')) . "',
                discount_amount = '" . (int) $line['discount_amount'] . "',
                tax_rate = '" . escape(number_format($line['tax_rate'], 3, '.', '')) . "',
                tax_total = '" . (int) $line['tax_total'] . "'," . erp_tax2_line_sql($line) . "
                " . erp_india_line_hs_code_sql($line) . "vat_exemption_code = '" . escape(erp_vat_line_exemption_code($line)) . "',
                withholding_code = '" . escape($line['withholding_code']) . "',
                withholding_rate = '" . escape(number_format($line['withholding_rate'], 3, '.', '')) . "',"
                . (erp_invoice_lines_have_withholding() ? "
                withholding_amount = '" . (int) $line['withholding_amount'] . "'," : "")
                . (erp_invoice_lines_have_source() ? "
                source_line = '" . escape((string) ($line['source_line'] ?? '')) . "'," : "") . erp_on_behalf_sql($line) . "
                line_total = '" . (int) $line['line_total'] . "'");

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        $written[(int) mysqli_insert_id(db::$con)] = $line;
    }

    if (!erp_typed_tax_parts_save($invoice_id, $header['direction'], $header['account_id'], $header['currency'], $written)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // The account as it reads now, so the draft shows what will be printed;
    // issuing copies it once more.
    if (!erp_invoice_snapshot_account($invoice_id, $header['account_id'])) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('Choose an account.'));
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    return array('success' => true, 'invoice_id' => $invoice_id, 'error' => '');
}

/**
 * A draft as the e-document buyer check at issue reads it.
 *
 * A draft carries the copy of its account taken when it was last saved,
 * and erp_edoc_invoice_party() reads that copy when it has a title. The
 * issue copies the card as it is now, so the check drops the saved copy and
 * the card is judged: a card completed after the draft was saved is issued,
 * and a card emptied since is refused before a number is spent. Pure.
 *
 * @param array $invoice  The erp_invoices row
 * @return array
 */
function erp_invoice_issue_party_row($invoice)
{
    $invoice = (array) $invoice;

    foreach (array('account_title', 'account_tax_number', 'account_tax_office', 'account_address', 'account_district',
        'account_city', 'account_state', 'account_postcode', 'account_country_code', 'account_email') as $column) {
        $invoice[$column] = '';
    }

    $invoice['account_id'] = (int) ($invoice['account_id'] ?? 0);

    return $invoice;
}

/**
 * Turn a draft into an issued invoice.
 *
 * Takes the next number of the series, rewrites the header with totals
 * recomputed from the stored lines, posts the movement on the account and
 * refreshes its balance - all in one transaction, so a failed step leaves the
 * draft as it was and the series untouched. The header totals are never
 * trusted: the lines are the document, the totals are derived from them.
 *
 * Refused when the row is not a draft, the account is passive or is not the
 * one of the delivery note the draft was opened from, there are no lines, or
 * a foreign-currency document has no rate and none is recorded for its issue
 * date. Lines that come to 0 are named in a refusal of their own
 * ('zero_price') until the caller says they were seen (zero_price.php).
 *
 * @param int  $invoice_id
 * @param int  $created_by
 * @param bool $zero_price_ok  The lines at 0 were seen: issue them as they are
 * @param string $digest  erp_invoice_draft_digest() of the draft the person was shown: a draft changed since is not issued
 * @return array ['success' => bool, 'invoice_id' => int, 'full_number' => string, 'error' => string,
 *               'zero_price' => bool (on a refusal: the lines at 0 are what it asks about),
 *               'written_back' => array (erp_waybill_write_back(), on success)]
 */
function erp_invoice_issue($invoice_id, $created_by = 0, $zero_price_ok = false, $digest = '')
{
    $invoice_id = (int) $invoice_id;
    $created_by = (int) $created_by;

    $fail = function ($message) use ($invoice_id) {
        return array('success' => false, 'invoice_id' => $invoice_id, 'full_number' => '', 'error' => $message);
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($invoice)) {
        erp_tx_rollback();
        return $fail(lang('The invoice could not be found.'));
    }

    if ((string) $invoice['status'] !== 'draft') {
        erp_tx_rollback();
        return $fail(lang('Only a draft can be issued.'));
    }

    $account = erp_account((int) $invoice['account_id']);

    if (!is_array($account)) {
        erp_tx_rollback();
        return $fail(lang('Choose an account.'));
    }
    if ((string) $account['status'] !== 'active') {
        erp_tx_rollback();
        return $fail(lang('That account is passive. Make it active before invoicing it.'));
    }

    // A draft opened from a delivery note goes to the note's account only,
    // as a sale.
    if (function_exists('erp_waybills_for_invoice')) {
        $refusal = erp_waybill_account_refusal(erp_waybills_for_invoice($invoice_id), (int) $invoice['account_id']);

        if ($refusal === '') {
            $refusal = erp_invoice_waybill_direction_refusal(erp_waybills_for_invoice($invoice_id), (string) $invoice['direction']);
        }
        if ($refusal !== '') {
            erp_tx_rollback();
            return $fail($refusal);
        }
    }

    // A draft made from a purchase order or a late fee keeps its side.
    if (($refusal = erp_invoice_source_direction_check($invoice, (string) $invoice['direction'])) !== '') {
        erp_tx_rollback();
        return $fail($refusal);
    }

    // A draft saved before the due date was checked against the date.
    if (erp_invoice_due_before_issue((string) $invoice['issue_date'], (string) $invoice['due_date'])) {
        erp_tx_rollback();
        return $fail(lang('The invoice cannot fall due before its date.'));
    }

    // A buyer the e-document provider will refuse is caught here, where
    // nothing has happened yet, rather than at the moment of sending. The
    // copy an invoice carries is taken from the card a few lines below and
    // never changes afterwards, so a card completed later would not reach a
    // document that already exists - and the number would already be gone
    // from the series. The card is what is judged, not the copy the draft
    // was saved with: that one is replaced by the card at issue.
    $edoc_missing = erp_edoc_invoice_party_missing(erp_invoice_issue_party_row($invoice));

    if (!empty($edoc_missing['fields'])) {
        erp_tx_rollback();
        return $fail(lang(array(
            'string' => '{var:1} will not take an invoice until these are on the account card: {var:2}. Fill the card in and issue it again — no number has been used.',
            'vars' => array($edoc_missing['label'], implode(', ', $edoc_missing['fields'])),
        )));
    }

    $rows = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "' ORDER BY line_no ASC, id ASC");

    if (($digest !== '') && ($digest !== erp_invoice_draft_digest($invoice, $rows))) {
        erp_tx_rollback();
        return $fail(lang('The draft changed after this was proposed, so it was not issued. Read its amount again before you issue it.'));
    }
    $built = erp_manual_lines_build($rows, pg_currency_minor_step((string) $invoice['currency']), (string) $invoice['direction']);

    if ($built['error'] !== '') {
        erp_tx_rollback();
        return $fail($built['error']);
    }
    if (empty($built['lines'])) {
        erp_tx_rollback();
        return $fail(lang('Enter at least one line.'));
    }

    $totals = $built['totals'];

    $direction = ((string) $invoice['direction'] === 'purchase') ? 'purchase' : 'sales';

    // A Turkish e-document knows VAT and the taxes GİB lists, not a second
    // tax of the store's naming; a sale that carries one stays on paper. A
    // supplier's bill never goes to the provider, so it is recorded as it is.
    if (($direction === 'sales') && ((int) ($totals['tax2_total'] ?? 0) > 0) && (erp_edoc_active() !== '')) {
        erp_tx_rollback();
        return $fail(lang(array('string' => 'The {var:1} on the lines cannot go on an e-document. Take it off, or switch the e-document provider off first.', 'vars' => erp_tax2_name())));
    }

    $issue_date = (string) $invoice['issue_date'];
    $series = erp_invoice_series($direction);

    if (($refusal = erp_lock_refusal($issue_date)) !== '') {
        erp_tx_rollback();
        return $fail($refusal);
    }

    if (($series === '') || ($series === ERP_DRAFT_SERIES)) {
        erp_tx_rollback();
        return $fail(lang('No invoice series is set.'));
    }

    // The rate: the one on the draft, or the recorded rate of the issue date
    // when the draft was saved without one.
    $base = erp_base_currency();
    $currency = strtoupper(trim((string) $invoice['currency']));
    $exchange_rate = ($currency === $base) ? 1.0 : (float) $invoice['exchange_rate'];
    $rate_date = ($currency === $base) ? $issue_date : (string) $invoice['exchange_rate_date'];
    $rate_source = ($currency === $base) ? 'base' : (string) $invoice['exchange_rate_source'];

    // A currency taken off the ERP's list after the draft was saved is
    // refused as the save would refuse it.
    if (!erp_fx_currency_allowed($currency)) {
        erp_tx_rollback();
        return $fail(lang('That currency is not enabled for the ERP.'));
    }

    if (($currency !== $base) && ($exchange_rate <= 0)) {
        $recorded = erp_fx_rate_for($currency, $issue_date);

        if (!is_array($recorded)) {
            erp_tx_rollback();
            return $fail(lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
                'vars' => array($currency, prepare_form_data_for_output($issue_date, 'date')),
            )));
        }

        $exchange_rate = (float) $recorded['rate'];
        $rate_date = (string) $recorded['rate_date'];
        $rate_source = (string) $recorded['source'];
    }

    // A draft stored before the rate was bounded, or a recorded rate, is
    // checked again: the conversion below must stay an integer.
    if (($currency !== $base) && ((erp_exchange_rate_refusal($exchange_rate) !== '')
        || !erp_base_amount_fits($totals['grand_total'], $exchange_rate))) {
        erp_tx_rollback();
        return $fail(lang('The total is too large in the home currency.'));
    }

    $grand_total_base = ($currency === $base) ? $totals['grand_total'] : erp_home_value($totals['grand_total'], $exchange_rate);

    // Asked last but for the credit limit: whatever else is wrong is said
    // before the question, so a yes is not met by another refusal.
    if (!$zero_price_ok && (($refusal = erp_zero_price_refusal($built['lines'], $currency, $direction)) !== '')) {
        erp_tx_rollback();
        return array_merge($fail($refusal), array('zero_price' => true));
    }

    $numbered = erp_next_number($series, ($direction === 'sales') ? 'sales_invoice' : 'purchase_invoice', $issue_date);

    if (!$numbered['success']) {
        erp_tx_rollback();
        return $fail($numbered['error']);
    }

    // A customer's credit limit (includes/erp/credit.php): where the store
    // blocks, a sale past it is refused here, and the rollback gives the
    // number back. The account is read with a locking read so an invoice
    // issued to it meanwhile is counted; it comes after the series lock, the
    // order an order's invoice takes the two in.
    if (($direction === 'sales') && function_exists('erp_credit_refusal_locked')
        && (($refusal = erp_credit_refusal_locked((int) $invoice['account_id'], erp_credit_adding($invoice, (int) $totals['grand_total'], (int) $grand_total_base))) !== '')) {
        erp_tx_rollback();
        return $fail($refusal);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    // A supplier's bill says what the supplier charged, whatever this shop does.
    $no_tax_charged = ($direction === 'sales')
        && erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features(), array_map(function ($line, $row) {
            return array('vat_exemption_code' => erp_vat_line_exemption_code(array('vat_exemption_code' => $row['vat_exemption_code'] ?? '') + $line)) + $line;
        }, $built['lines'], array_intersect_key($rows, $built['lines'])));

    // One of 0 owes nothing and is paid from its issue.
    $issued = erp_invoice_issue_state((int) $totals['grand_total'], $issue_date, (string) ($invoice['payment_date'] ?? '0000-00-00'));

    $ok = erp_query("UPDATE erp_invoices SET
            series = '" . escape($series) . "'," . erp_no_tax_charged_sql($no_tax_charged) . "
            number = '" . (int) $numbered['number'] . "',
            issue_year = '" . (int) $numbered['year'] . "',
            full_number = '" . escape($numbered['full']) . "',
            exchange_rate = '" . escape(erp_rate_text($exchange_rate)) . "',
            exchange_rate_date = '" . escape($rate_date) . "',
            exchange_rate_source = '" . escape($rate_source) . "',
            subtotal = '" . (int) $totals['subtotal'] . "',
            discount_total = '" . (int) $totals['discount_total'] . "',
            tax_total = '" . (int) $totals['tax_total'] . "'," . erp_tax2_total_sql($totals) . "
            withholding_total = '" . (int) $totals['withholding_total'] . "',
            invoice_type = " . (((int) $totals['withholding_total'] > 0) ? "'TEVKIFAT'" : "IF(invoice_type = 'TEVKIFAT', 'SATIS', invoice_type)") . ",
            grand_total = '" . (int) $totals['grand_total'] . "',
            grand_total_base = '" . (int) $grand_total_base . "',
            status = '" . escape($issued['status']) . "',
            payment_date = '" . escape($issued['payment_date']) . "',
            updated_at = '" . time() . "'
        WHERE id = '" . $invoice_id . "' AND status = 'draft'");

    if (($ok === false) || (mysqli_affected_rows(db::$con) !== 1)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('Only a draft can be issued.'));
    }

    // The counterparty as it reads at the moment of issue; the document
    // prints this copy, however the card is edited afterwards.
    if (!erp_invoice_snapshot_account($invoice_id, (int) $invoice['account_id'])) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');

    $written = array();
    $tax_changed = false;

    // The stored per-line figures are rewritten from the same computation
    // the totals came from, so a line never disagrees with its document.
    foreach ($built['lines'] as $index => $line) {
        if (!isset($rows[$index])) {
            continue;
        }

        // A zero-rated line saved before the store named its exemption code
        // takes it now, so the issued document says why it carries no VAT.
        $exemption = erp_vat_line_exemption_code(array(
            'tax_rate' => $line['tax_rate'],
            'product_id' => $line['product_id'],
            'vat_exemption_code' => (string) ($rows[$index]['vat_exemption_code'] ?? ''),
        ));
        // And its product's HS code, unless the draft holds one.
        $hs_code = trim((string) ($rows[$index]['gtip'] ?? ''));
        $hs_code_sql = erp_india_line_hs_code_sql(array('product_id' => $line['product_id']) + (($hs_code !== '') ? array('gtip' => $hs_code) : array()));

        $ok = erp_query("UPDATE erp_invoice_items SET
                discount_amount = '" . (int) $line['discount_amount'] . "',
                tax_total = '" . (int) $line['tax_total'] . "'," . erp_tax2_line_sql($line) . "
                " . $hs_code_sql . "vat_exemption_code = '" . escape($exemption) . "',
                withholding_rate = '" . escape(number_format($line['withholding_rate'], 3, '.', '')) . "',"
                . (erp_invoice_lines_have_withholding() ? "
                withholding_amount = '" . (int) $line['withholding_amount'] . "'," : "") . "
                line_total = '" . (int) $line['line_total'] . "'
            WHERE id = '" . (int) $rows[$index]['id'] . "'");

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }

        $written[(int) $rows[$index]['id']] = $line;
        $tax_changed = $tax_changed || ((int) $rows[$index]['tax_total'] !== (int) $line['tax_total']);
    }

    // The names the draft was saved with stay, unless a line's tax came out
    // another: its parts would no longer add up to it.
    if ($tax_changed && (!erp_document_tax_parts_delete($invoice_id)
        || !erp_typed_tax_parts_save($invoice_id, $direction, (int) $invoice['account_id'], $currency, $written))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A sale is owed to the shop; a purchase is owed by it.
    $posted = erp_account_post(array(
        'account_id' => (int) $invoice['account_id'],
        'doc_date' => $issue_date,
        'kind' => 'invoice',
        'direction' => ($direction === 'sales') ? 'debit' : 'credit',
        'amount' => (int) $totals['grand_total'],
        'currency' => $currency,
        'exchange_rate' => $exchange_rate,
        'exchange_rate_date' => $rate_date,
        'exchange_rate_source' => $rate_source,
        'amount_base' => (int) $grand_total_base,
        'doc_type' => 'invoice',
        'doc_id' => $invoice_id,
        'description' => $numbered['full'],
        'created_by' => $created_by,
    ));

    if (($posted === false) || !erp_account_refresh_balance((int) $invoice['account_id'])) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // Goods in on a purchase, out on a typed sale (includes/erp/stock.php);
    // the count itself changes once the document is committed.
    if (!erp_stock_post_invoice($invoice_id, $created_by)) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A delivery note the draft was opened from (erp_waybill_invoice())
    // hands over its ship date and carrier where the invoice has none, as an
    // order's note does, before the event and the e-document read it.
    $written_back = array();

    if (function_exists('erp_waybill_write_back')) {
        foreach (erp_waybills_for_invoice($invoice_id) as $waybill) {
            $written_back = array_merge($written_back, erp_waybill_write_back((int) $waybill['id']));
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    erp_stock_apply_pending();

    erp_event_invoice($invoice_id, 'erp.invoice.created');

    return array('success' => true, 'invoice_id' => $invoice_id, 'full_number' => $numbered['full'], 'error' => '', 'written_back' => $written_back);
}

/**
 * Delete a draft.
 *
 * A draft is deleted, not cancelled: it never had a number or a movement, so
 * there is nothing to reverse and nothing a register would miss.
 *
 * @param int $invoice_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_invoice_draft_delete($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    $fail = function ($message) {
        return array('success' => false, 'error' => $message);
    };

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $invoice = db_item("SELECT id, status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1 FOR UPDATE");

    if (!is_array($invoice)) {
        erp_tx_rollback();
        return $fail(lang('The invoice could not be found.'));
    }

    if ((string) $invoice['status'] !== 'draft') {
        erp_tx_rollback();
        return $fail(lang('Only a draft can be deleted. An issued invoice is cancelled instead.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    if ((erp_query("DELETE FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "'") === false)
        || !erp_document_tax_parts_delete($invoice_id)
        || (erp_query("DELETE FROM erp_invoices WHERE id = '" . $invoice_id . "' AND status = 'draft'") === false)
        // A repeat that wrote this draft no longer points at it.
        || (function_exists('erp_invoice_recurring_ready') && erp_invoice_recurring_ready()
            && (erp_query("UPDATE erp_invoice_recurrences SET last_invoice_id = 0 WHERE last_invoice_id = '" . $invoice_id . "'") === false))) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // A delivery note that was waiting on this draft is waiting again.
    if (function_exists('erp_waybill_unlink_invoice')) {
        erp_waybill_unlink_invoice($invoice_id);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');
    erp_hours_list_let_go($invoice_id);

    return array('success' => true, 'error' => '');
}

/**
 * Raise an invoice from typed lines in one call.
 *
 * The draft save and the issue step in a single transaction, for callers that
 * have the whole document in hand and want no draft left behind on failure.
 * A foreign-currency document needs a rate above zero.
 *
 * @param array $data  See erp_invoice_draft_save(); lines each carry
 *                     description, quantity, unit_price in kurus, tax_rate;
 *                     zero_price_ok (bool) as erp_invoice_issue() takes it
 * @return array ['success' => bool, 'invoice_id' => int, 'full_number' => string, 'error' => string,
 *               'zero_price' => bool (on a refusal, see erp_invoice_issue())]
 */
function erp_invoice_create_manual($data)
{
    $fail = function ($message, $field = '_error') {
        return array('success' => false, 'invoice_id' => 0, 'full_number' => '', 'error' => $message, 'field' => $field);
    };

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) ($data['currency'] ?? $base)));

    if (($currency !== $base) && ((float) ($data['exchange_rate'] ?? 0) <= 0)) {
        return $fail(lang('Enter an exchange rate greater than zero.'), 'exchange_rate');
    }

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $saved = erp_invoice_draft_save($data, 0);

    if (!$saved['success']) {
        erp_tx_rollback();
        return $fail($saved['error'], $saved['field'] ?? '_error');
    }

    $issued = erp_invoice_issue($saved['invoice_id'], (int) ($data['created_by'] ?? 0), !empty($data['zero_price_ok']));

    if (!$issued['success']) {
        erp_tx_rollback();
        return array_merge($fail($issued['error']), array('zero_price' => !empty($issued['zero_price'])));
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    // The issue step ran inside this transaction, so its stock waited for it.
    erp_stock_apply_pending();

    return array('success' => true, 'invoice_id' => (int) $saved['invoice_id'], 'full_number' => $issued['full_number'], 'error' => '');
}

/**
 * A note as it is stored: one trimmed text of at most 5,000 characters; a
 * value that is not one text (an array posted for it) is no note.
 *
 * @param mixed $notes
 * @return string
 */
function erp_invoice_notes_clean($notes)
{
    if (!is_scalar($notes)) {
        return '';
    }

    return mb_substr(trim((string) $notes), 0, 5000);
}

/**
 * Save the internal note of an issued invoice.
 *
 * The note is the one field of an issued invoice that may still change, and
 * it is internal: the copy kept at issue (PDF, download, e-mail attachment,
 * public link, accountant pack) is not drawn again, so the note never reaches
 * it. A change is announced as erp.invoice.note_changed, which writes the
 * audit trail line. A draft's note is saved with the draft.
 *
 * @param int   $invoice_id
 * @param mixed $notes
 * @return array ['success' => bool, 'changed' => bool, 'error' => string]
 */
function erp_invoice_notes_save($invoice_id, $notes)
{
    $invoice_id = (int) $invoice_id;
    $notes = erp_invoice_notes_clean($notes);

    $invoice = ($invoice_id > 0)
        ? db_item("SELECT id, status, notes FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1")
        : null;

    if (!is_array($invoice)) {
        return array('success' => false, 'changed' => false, 'error' => lang('The invoice could not be found.'));
    }

    if ((string) $invoice['status'] === 'draft') {
        return array('success' => false, 'changed' => false, 'error' => lang('The note could not be saved.'));
    }

    // Saving the same text again is no change and leaves no line in the trail.
    if ((string) $invoice['notes'] === $notes) {
        return array('success' => true, 'changed' => false, 'error' => '');
    }

    if (erp_query("UPDATE erp_invoices SET notes = '" . escape($notes) . "', updated_at = '" . time() . "' WHERE id = '" . $invoice_id . "'") === false) {
        return array('success' => false, 'changed' => false, 'error' => lang('The note could not be saved.'));
    }

    erp_event_invoice($invoice_id, 'erp.invoice.note_changed', array('notes' => $notes));

    return array('success' => true, 'changed' => true, 'error' => '');
}
