<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - delivery notes (sevk irsaliyesi).
 *
 * A delivery note records that goods left: which account they went to, where,
 * when, with which carrier and driver, and what was on the vehicle. It carries
 * no money. It is written once, numbered in its own series, and afterwards it
 * is either turned into an invoice or cancelled; the goods on it are what the
 * invoice then bills.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// Loaded from includes/erp/bootstrap.php, never on its own.
//
// Only the internal document. An e-delivery note (e-İrsaliye) would need an
// endpoint that turns a shipment document into a tax-authority document, and
// the Paraşüt API does not offer one; the erp_waybills table carries no e-doc
// columns for that reason and nothing here pretends otherwise.
if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/measure_units.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_units.php');

/** The most lines one delivery note may carry. */
if (!defined('ERP_WAYBILL_MAX_LINES')) {
    define('ERP_WAYBILL_MAX_LINES', 200);
}

/**
 * The series delivery notes are numbered in.
 *
 * A note cannot share the invoice series: the number printed on a document is
 * what identifies it. The site may name a series in config.php
 * (ERP_WAYBILL_SERIES); otherwise it is the invoice series with an S after it,
 * the way returns take an I.
 *
 * @param string|null $invoice_series  the invoice series to work it out for;
 *                                     null for the one that is set
 * @return string
 */
function erp_waybill_series($invoice_series = null)
{
    if (defined('ERP_WAYBILL_SERIES') && (trim((string) ERP_WAYBILL_SERIES) !== '')) {
        return trim((string) ERP_WAYBILL_SERIES);
    }

    return erp_invoice_series('sales', $invoice_series) . 'S';
}

/**
 * One delivery note with the live account title and, when it has been
 * invoiced, the invoice's number and status.
 *
 * The live title is named apart from the note's own account_title: in an
 * associative row the last column of a name hides the one before it.
 *
 * @param int $waybill_id
 * @return array|null
 */
function erp_waybill($waybill_id)
{
    $waybill_id = (int) $waybill_id;

    if ($waybill_id <= 0) {
        return null;
    }

    $row = db_item("SELECT w.*, a.title AS live_account_title, o.order_number, o.id AS order_exists,
            i.full_number AS invoice_number, i.status AS invoice_status
        FROM erp_waybills w
        LEFT JOIN erp_accounts a ON a.id = w.account_id
        LEFT JOIN orders o ON o.id = w.order_id
        LEFT JOIN erp_invoices i ON i.id = w.invoice_id
        WHERE w.id = '" . $waybill_id . "' LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The account's name on a delivery note: as it was when the note was saved,
 * or as it is today for a note that has no copy. Pure.
 *
 * @param array $waybill  erp_waybills row with live_account_title
 * @return string
 */
function erp_waybill_account_title($waybill)
{
    $kept = (string) ($waybill['account_title'] ?? '');

    return (trim($kept) !== '') ? $kept : (string) ($waybill['live_account_title'] ?? '');
}

/**
 * The customer a delivery note prints: the note's own copy, or the account as
 * it is today for a note that has none. Never a mix of the two: a copy
 * without a state prints no state, though the account has one now.
 *
 * @param array $waybill  Row from erp_waybill()
 * @return array  title, tax_number, tax_office, address, district, city,
 *                state, country, postcode
 */
function erp_waybill_account($waybill)
{
    if (trim((string) ($waybill['account_title'] ?? '')) !== '') {
        $source = array('title' => $waybill['account_title']);

        foreach (array('tax_number', 'tax_office', 'address', 'district', 'city', 'state', 'country_code', 'postcode') as $name) {
            $source[$name] = $waybill['account_' . $name] ?? '';
        }
    } else {
        $source = erp_account((int) $waybill['account_id']) ?: array('title' => $waybill['live_account_title'] ?? '');
    }

    return array(
        'title' => (string) $source['title'],
        'tax_number' => (string) ($source['tax_number'] ?? ''),
        'tax_office' => (string) ($source['tax_office'] ?? ''),
        'address' => (string) ($source['address'] ?? ''),
        'district' => (string) ($source['district'] ?? ''),
        'city' => (string) ($source['city'] ?? ''),
        'state' => (string) ($source['state'] ?? ''),
        'country' => (string) ($source['country_code'] ?? ''),
        'postcode' => (string) ($source['postcode'] ?? ''),
    );
}

/**
 * The account as it reads right now, as the columns of a new delivery note,
 * the way erp_invoice_snapshot_account() copies it onto an invoice.
 *
 * '' on a site whose upgrade has not added the columns yet (the last one
 * added is asked for) and when the account is missing: such a note reads the
 * account live.
 *
 * @param int $account_id
 * @return string  "column = 'value'," pairs for the INSERT's SET list
 */
function erp_waybill_account_copy_sql($account_id)
{
    if (!waf_table_has_column('erp_waybills', 'account_postcode')) {
        return '';
    }

    $account = erp_account((int) $account_id);

    if (!is_array($account)) {
        return '';
    }

    return "account_title = '" . escape(mb_substr((string) $account['title'], 0, 255)) . "',
            account_tax_number = '" . escape(mb_substr((string) $account['tax_number'], 0, 32)) . "',
            account_tax_office = '" . escape(mb_substr((string) $account['tax_office'], 0, 100)) . "',
            account_address = '" . escape(mb_substr(trim((string) ($account['address'] ?? '')), 0, 255)) . "',
            account_district = '" . escape(mb_substr((string) ($account['district'] ?? ''), 0, 100)) . "',
            account_city = '" . escape(mb_substr((string) $account['city'], 0, 100)) . "',
            account_state = '" . escape(mb_substr((string) ($account['state'] ?? ''), 0, 100)) . "',
            account_country_code = '" . escape(substr((string) $account['country_code'], 0, 2)) . "',
            account_postcode = '" . escape(mb_substr((string) ($account['postcode'] ?? ''), 0, 20)) . "',";
}

/**
 * The order cell of an invoice or delivery note: the order's number linked
 * to view_order.php while the order is still there, "#N (deleted)" as plain
 * text once it is gone (deleting an order leaves order_id on the document),
 * and '' when the document has no order. view_order.php asks for commerce
 * rights at its own door, so an ERP clerk without them reads the number as
 * plain text instead of a link that ends in "Access denied".
 *
 * @param int $order_id
 * @param string|null $order_number  orders.order_number from the join
 * @param bool $exists  whether the joined order row is still there
 * @param string $class  CSS class of the link
 * @param bool|null $can_open  whether the viewer may open view_order.php;
 *                             null reads the signed-in viewer's commerce right
 * @return string  HTML
 */
function erp_order_link_html($order_id, $order_number, $exists, $class = '', $can_open = null)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return '';
    }

    if (!$exists) {
        return '<span class="fg-secondary">' . h('#' . $order_id . ' ' . lang('(deleted)')) . '</span>';
    }

    $label = ((string) $order_number !== '') ? (string) $order_number : ('#' . $order_id);

    if ($can_open === null) {
        // USER_MANAGE_ECOMMERCE is true for every role below 3 as well.
        $can_open = defined('USER_MANAGE_ECOMMERCE') && USER_MANAGE_ECOMMERCE;
    }

    if (!$can_open) {
        return h($label);
    }

    return '<a href="view_order.php?id=' . $order_id . '"' . (($class !== '') ? ' class="' . h($class) . '"' : '') . '>' . h($label) . '</a>';
}

/**
 * The orders an invoice stands for, each as erp_order_link_html().
 *
 * @param array  $invoice  erp_invoices row (id, order_id)
 * @param string $class    class of the links
 * @return string[]  empty on a typed invoice
 */
function erp_invoice_order_links_html($invoice, $class = '')
{
    $ids = erp_invoice_orders($invoice);
    $numbers = $ids ? array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(', ', $ids) . ")"), 'order_number', 'id') : array();
    $links = array();

    foreach ($ids as $id) {
        $links[] = erp_order_link_html($id, $numbers[$id] ?? '', array_key_exists($id, $numbers), $class);
    }

    return $links;
}

/**
 * Whether the viewer may open a receipt (erp_receipt.php): the screen is
 * cash-gated, so a role-3 clerk needs USER_MANAGE_ERP_CASH.
 *
 * @param bool|null $can_open Given answer; null reads USER_MANAGE_ERP_CASH
 *                            (false when it is not set).
 * @return bool
 */
function erp_can_open_receipt($can_open = null)
{
    if ($can_open === null) {
        return defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;
    }

    return (bool) $can_open;
}

/**
 * Whether the viewer may record a receipt or payment (add_erp_receipt.php):
 * the screen is cash-gated and saving refuses the read-only accountant, so a
 * Record button for anyone else would end on a refusal.
 *
 * @param bool|null $can_cash  Given cash right; null reads USER_MANAGE_ERP_CASH.
 * @param bool|null $read_only Given read-only right; null reads USER_ERP_READONLY.
 * @return bool
 */
function erp_can_record_receipt($can_cash = null, $read_only = null)
{
    if ($can_cash === null) {
        $can_cash = defined('USER_MANAGE_ERP_CASH') && USER_MANAGE_ERP_CASH;
    }

    if ($read_only === null) {
        $read_only = defined('USER_ERP_READONLY') && USER_ERP_READONLY;
    }

    return $can_cash && !$read_only;
}

/**
 * The Record button's words for an invoice: a purchase invoice is paid, a
 * sales invoice is collected.
 *
 * @param string $direction 'sales' or 'purchase'.
 * @return string
 */
function erp_record_receipt_label($direction)
{
    return ((string) $direction === 'purchase') ? lang('Record a Payment') : lang('Record a Receipt');
}

/**
 * A receipt or payment for an ERP list, statement or trail line: a link to
 * erp_receipt.php when the viewer may open it, otherwise the label as plain
 * text. The receipt screens are cash-gated, so a clerk without the cash right
 * would end on "Access denied".
 *
 * @param int         $receipt_id The receipt's id.
 * @param string      $label      Plain text to show; "#id" when empty.
 * @param string      $class      Class of the link.
 * @param bool|null   $can_open   Whether the viewer may open it; null reads
 *                                USER_MANAGE_ERP_CASH (no link when unset).
 * @return string  HTML
 */
function erp_receipt_link_html($receipt_id, $label, $class = '', $can_open = null)
{
    $receipt_id = (int) $receipt_id;
    $label = ((string) $label !== '') ? (string) $label : ('#' . $receipt_id);

    if (!erp_can_open_receipt($can_open) || ($receipt_id <= 0)) {
        return h($label);
    }

    return '<a href="erp_receipt.php?id=' . $receipt_id . '"' . (($class !== '') ? ' class="' . h($class) . '"' : '') . '>' . h($label) . '</a>';
}

/**
 * The lines of a delivery note, with the live product name beside the
 * description that was written.
 *
 * @param int $waybill_id
 * @return array
 */
function erp_waybill_lines($waybill_id)
{
    return (array) db_items("SELECT l.*, p.name AS product_name
        FROM erp_waybill_items l
        LEFT JOIN products p ON p.id = l.product_id
        WHERE l.waybill_id = '" . (int) $waybill_id . "'
        ORDER BY l.line_no ASC, l.id ASC");
}

/**
 * Where a delivery note stands with its invoice.
 *
 * A note whose invoice was cancelled, or whose draft was thrown away, is back
 * to being uninvoiced: the goods still have to be billed.
 *
 * @param array $waybill  Row from erp_waybill()
 * @return string  'none' | 'draft' | 'invoiced'
 */
function erp_waybill_invoice_state($waybill)
{
    if (((int) ($waybill['invoice_id'] ?? 0) <= 0) || !isset($waybill['invoice_status']) || ($waybill['invoice_status'] === null)) {
        return 'none';
    }

    $status = (string) $waybill['invoice_status'];

    if ($status === 'cancelled') {
        return 'none';
    }

    return ($status === 'draft') ? 'draft' : 'invoiced';
}

/**
 * Where a delivery note's invoice opens, by the same state the list and the
 * full page read: nothing for a cancelled or missing invoice, the draft
 * editor for a draft, the invoice page for an issued one.
 *
 * @param array $waybill  Row from erp_waybill()
 * @return string  Relative URL, or '' when there is no live invoice
 */
function erp_waybill_invoice_url($waybill)
{
    $state = erp_waybill_invoice_state($waybill);

    if ($state === 'none') {
        return '';
    }

    $id = (int) $waybill['invoice_id'];

    return (($state === 'draft') ? 'edit_erp_invoice_draft.php?id=' : 'edit_erp_invoice.php?id=') . $id;
}

/**
 * The unit codes offered on a line of a note, an invoice, a quote or a
 * purchase order, UN/ECE Recommendation 20 codes as the e-document side
 * expects them; free text is still accepted. One list here, loaded with the
 * ERP, so the note's screen, drawer and PDF name the unit the form offered
 * (before, they knew only C62 unless the invoice form was loaded).
 *
 * @return array  code => label
 */
function erp_waybill_unit_codes()
{
    return array(
        'C62' => lang('piece'),
        'KGM' => lang('kilogram'),
        'GRM' => lang('gram'),
        'TNE' => lang('tonne'),
        'MTR' => lang('metre'),
        'MTK' => lang('square metre'),
        'MTQ' => lang('cubic metre'),
        'LTR' => lang('litre'),
        'KWH' => lang('kilowatt hour'),
        'HUR' => lang('hour'),
        'DAY' => lang('day'),
        'MON' => lang('month'),
        'SET' => lang('set'),
        'PA' => lang('package'),
        'BX' => lang('box'),
    );
}

/**
 * The units of a store that weighs in pounds and measures in feet, in the
 * same codes. Named on every site, as a supplier's document may carry them.
 *
 * @return array  code => label
 */
function erp_waybill_pound_unit_codes()
{
    return array(
        'LBR' => lang('pound'),
        'ONZ' => lang('ounce'),
        'INH' => lang('inch'),
        'FOT' => lang('foot'),
        'YRD' => lang('yard'),
        'FTK' => lang('square foot'),
        'YDQ' => lang('cubic yard'),
        'GLL' => lang('gallon'),
    );
}

/**
 * The units the unit box of a line offers: pounds and feet too, after the
 * others, where the site's Units choice (Site Settings > Ecommerce >
 * Shipping) is pounds and inches.
 *
 * @param bool|null $metric  null asks pg_site_metric_units()
 * @return array  code => label
 */
function erp_waybill_unit_choices($metric = null)
{
    $metric = ($metric === null) ? pg_site_metric_units() : $metric;

    return erp_waybill_unit_codes() + ($metric ? array() : erp_waybill_pound_unit_codes());
}

/**
 * The unit as a person reads it: "piece" for C62. A code the list does not
 * know is shown as it is, so nothing is hidden.
 *
 * @param string $code
 * @return string
 */
function erp_waybill_unit_label($code)
{
    $code = (string) $code;
    $codes = erp_waybill_unit_codes() + erp_waybill_pound_unit_codes();

    return isset($codes[$code]) ? (string) $codes[$code] : $code;
}

/**
 * Work out the lines of a delivery note from what was typed.
 *
 * Pure: reads nothing and writes nothing. A row with nothing in it is skipped;
 * a row with something in it has to say what and how much.
 *
 * @param array $lines_in  Each: description, quantity, and optionally
 *                         product_id, unit_code
 * @return array ['lines' => array, 'error' => string, 'field' => string,
 *               'rows' => int[], the place each line was typed at (on success)]
 */
function erp_waybill_lines_build($lines_in)
{
    $lines_in = array_values((array) $lines_in);

    // The refusal names the box it is about (lines[n][quantity], n counted
    // from 0 in the order posted, as the form draws its rows again), so the
    // screen can mark it.
    $fail = function ($message, $field = '_error') {
        return array('lines' => array(), 'error' => $message, 'field' => $field);
    };

    if (count($lines_in) > ERP_WAYBILL_MAX_LINES) {
        return $fail(lang(array('string' => 'A delivery note can carry at most {var:1} lines.', 'vars' => ERP_WAYBILL_MAX_LINES)));
    }

    $lines = array();
    $rows = array();
    $row_no = 0;

    foreach ($lines_in as $index => $line) {
        $row_no++;
        $field = function ($name) use ($index) {
            return 'lines[' . $index . '][' . $name . ']';
        };

        // One value per field, from the form or the API alike: one sent as
        // an array is not given, rather than a line described as "Array".
        $line = pg_request_row_values($line);

        $description = mb_substr(trim((string) ($line['description'] ?? '')), 0, 255);
        $quantity_raw = trim((string) ($line['quantity'] ?? ''));
        // Digits and separators only; the separators are read the way the
        // store's country writes them (erp_quantity_in()).
        $quantity_valid = (preg_match('/^[0-9][0-9., ]*$/', $quantity_raw) === 1);
        // Judged at the four places the line is stored with: 0.00001 passed
        // as above zero and was stored as 0, a line the invoice refuses.
        $quantity = $quantity_valid ? erp_quantity_round(erp_quantity_in($quantity_raw)) : 0.0;
        $product_id = (int) ($line['product_id'] ?? 0);

        $unit_code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($line['unit_code'] ?? '')));
        $unit_code = ($unit_code === '') ? 'C62' : substr($unit_code, 0, 10);

        if (($description === '') && ($quantity_raw === '') && ($product_id === 0)) {
            continue;
        }

        if ($description === '') {
            return $fail(lang(array('string' => 'Line {var:1} needs a description.', 'vars' => $row_no)), $field('description'));
        }
        if (($quantity <= 0) || !$quantity_valid) {
            return $fail(lang(array('string' => 'Line {var:1} needs a quantity greater than zero.', 'vars' => $row_no)), $field('quantity'));
        }
        // The DECIMAL(15,4) quantity column holds less than ERP_MAX_QUANTITY:
        // a larger figure was stored clipped, or failed with the database's
        // own error, and the note's invoice refused the line.
        if (!erp_line_amount_fits(0, $quantity)) {
            return $fail(lang(array('string' => 'Line {var:1}: the quantity is too large.', 'vars' => $row_no)), $field('quantity'));
        }

        $lines[] = array(
            'product_id' => max(0, $product_id),
            'description' => $description,
            'quantity' => $quantity,
            'unit_code' => $unit_code,
        );
        $rows[] = $index;
    }

    return array('lines' => $lines, 'error' => '', 'field' => '', 'rows' => $rows);
}

/**
 * Why an order gets no delivery note, or '' when it does: only a finished
 * sale ships, the statuses the invoice writer bills (complete, exported). A
 * cancelled order or a cart never checked out has nothing that left the door.
 * The order screen's documents card already said so; the writer did not, so
 * New Delivery Note with ?order_id=, the API, or a form opened before the
 * order was cancelled numbered a note that could never be invoiced.
 *
 * @param string $status  orders.status
 * @return string
 */
function erp_waybill_order_refusal($status)
{
    $status = (string) $status;

    if (in_array($status, erp_order_billable_statuses(), true)) {
        return '';
    }

    return ($status === 'cancelled')
        ? lang('A cancelled order gets no delivery note.')
        : lang('The order has not been completed yet; the delivery note is written once it is.');
}

/**
 * A Turkish carrier VKN/TCKN or driver TCKN as digits, judged as typed. Pure.
 *
 * The digits are counted before anything is cut: before, the number was cut
 * to eleven digits first, so a mistyped twelve-digit number passed the check
 * and was saved as a valid-looking one.
 *
 * @param string $raw      What was typed; spaces and other marks are dropped
 * @param int[]  $lengths  The digit counts that are accepted
 * @return string|null  The digits, '' when nothing was typed, null when the
 *                      count is not one of $lengths
 */
function erp_waybill_id_digits($raw, $lengths)
{
    $digits = preg_replace('/\D/', '', (string) $raw);

    if ($digits === '') {
        return '';
    }

    return in_array(strlen($digits), (array) $lengths, true) ? $digits : null;
}

/**
 * Why a delivery note cannot be cancelled, or '' when it can. Pure.
 *
 * An invoiced note is not cancelled: the invoice is reversed instead. A note
 * whose invoice is still a draft is cancelled once the draft is deleted (the
 * delete unlinks it); before, it was told to cancel or return an invoice that
 * was never issued.
 *
 * @param array $waybill  Row from erp_waybill()
 * @return string
 */
function erp_waybill_cancel_refusal($waybill)
{
    if ((string) ($waybill['status'] ?? '') === 'cancelled') {
        return lang('This delivery note is already cancelled.');
    }

    $state = erp_waybill_invoice_state($waybill);

    if ($state === 'draft') {
        return lang('This delivery note has a draft invoice. Delete the draft first, then cancel the note.');
    }
    if ($state !== 'none') {
        return lang('This delivery note has been invoiced. Cancel or return the invoice instead.');
    }

    return '';
}

/**
 * Read and check the header of a delivery note.
 *
 * @param array $data  account_id, order_id, ship_to_id, issue_date (Y-m-d), ship_date
 *                     (Y-m-d, empty = issue date), ship_time (HH:MM, may be
 *                     empty), carrier_title, carrier_vkn, plate, driver_name,
 *                     driver_tckn, ship_to_title, ship_to_address,
 *                     ship_to_district, ship_to_city, ship_to_state,
 *                     ship_to_country, notes
 * @param bool  $account_required  false lets account_id 0 through, for a
 *                                 note whose account is still to be opened
 *                                 from the order's customer; an account
 *                                 that is named has to exist either way
 * @return array ['header' => array, 'error' => string]
 */
function erp_waybill_header_build($data, $account_required = true)
{
    // The refusal names the box it is about, for the screen to mark.
    $fail = function ($message, $field = '_error') {
        return array('header' => array(), 'error' => $message, 'field' => $field);
    };

    $account_id = (int) ($data['account_id'] ?? 0);

    if (($account_required || ($account_id > 0)) && (($account_id <= 0) || !is_array(erp_account($account_id)))) {
        return $fail(lang('Choose an account.'), 'account_id');
    }

    $is_date = function ($value) {
        $value = (string) $value;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        $parts = explode('-', $value);
        return checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    };

    $issue_date = trim((string) ($data['issue_date'] ?? ''));
    if ($issue_date === '') {
        $issue_date = date('Y-m-d');
    }
    if (!$is_date($issue_date)) {
        return $fail(lang('Please enter a valid date.'), 'issue_date');
    }

    $ship_date = trim((string) ($data['ship_date'] ?? ''));
    if ($ship_date === '') {
        $ship_date = $issue_date;
    }
    if (!$is_date($ship_date)) {
        return $fail(lang('Please enter a valid shipment date.'), 'ship_date');
    }

    // The hour the goods left, as the printed note states it. Optional.
    $ship_time = trim((string) ($data['ship_time'] ?? ''));
    if ($ship_time !== '') {
        if (preg_match('/^(\d{1,2}):(\d{2})$/', $ship_time, $m) !== 1 || ((int) $m[1] > 23) || ((int) $m[2] > 59)) {
            return $fail(lang('Please enter the shipment time as HH:MM.'), 'ship_time');
        }
        $ship_time = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
    } else {
        $ship_time = '00:00:00';
    }

    // The carrier and the driver are held to the store's country's rules:
    // in Turkey a VKN/TCKN and an eleven-digit TCKN (e-İrsaliye asks for
    // both); elsewhere what was written - a carrier's tax id, a driver's
    // licence - within the column.
    if (erp_account_country('') === 'TR') {
        $carrier_vkn = erp_waybill_id_digits((string) ($data['carrier_vkn'] ?? ''), array(10, 11));
        if ($carrier_vkn === null) {
            return $fail(lang('The carrier tax number has to be 10 or 11 digits.'), 'carrier_vkn');
        }

        $driver_tckn = erp_waybill_id_digits((string) ($data['driver_tckn'] ?? ''), array(11));
        if ($driver_tckn === null) {
            return $fail(lang('The driver ID number has to be 11 digits.'), 'driver_tckn');
        }
    } else {
        $carrier = erp_tax_number_check((string) ($data['carrier_vkn'] ?? ''));
        if ($carrier['error'] !== '') {
            return $fail(lang('The carrier tax number:') . ' ' . $carrier['error'], 'carrier_vkn');
        }
        $carrier_vkn = $carrier['value'];
        $driver_tckn = mb_substr(trim((string) ($data['driver_tckn'] ?? '')), 0, 32);
    }

    $country = strtoupper(trim((string) ($data['ship_to_country'] ?? '')));
    if ($country === '') {
        $country = erp_default_country_code();
    }
    if (strlen($country) !== 2) {
        // A name rather than a code: the store's country list knows it.
        $code = db_value("SELECT code FROM countries WHERE name = '" . escape($country) . "' LIMIT 1");
        $country = (is_string($code) && (strlen($code) === 2)) ? strtoupper($code) : erp_default_country_code();
    }

    $text = function ($key, $length) use ($data) {
        return mb_substr(trim((string) ($data[$key] ?? '')), 0, $length);
    };

    return array('header' => array(
        'account_id' => $account_id,
        'order_id' => max(0, (int) ($data['order_id'] ?? 0)),
        'ship_to_id' => max(0, (int) ($data['ship_to_id'] ?? 0)),
        'invoice_id' => max(0, (int) ($data['invoice_id'] ?? 0)),
        'issue_date' => $issue_date,
        'ship_date' => $ship_date,
        'ship_time' => $ship_time,
        'carrier_title' => $text('carrier_title', 255),
        'carrier_vkn' => $carrier_vkn,
        'plate' => strtoupper($text('plate', 20)),
        'driver_name' => $text('driver_name', 100),
        'driver_tckn' => $driver_tckn,
        'ship_to_title' => $text('ship_to_title', 255),
        'ship_to_address' => $text('ship_to_address', 255),
        'ship_to_district' => $text('ship_to_district', 100),
        'ship_to_city' => $text('ship_to_city', 100),
        // A Turkish address has no state: the province is the city.
        'ship_to_state' => ($country === 'TR') ? '' : $text('ship_to_state', 100),
        'ship_to_country' => $country,
        'notes' => erp_waybill_long_address_notes((string) ($data['ship_to_address'] ?? ''), (string) ($data['notes'] ?? '')),
    ), 'error' => '', 'field' => '');
}

/**
 * The notes of a delivery note, with the whole address before them when it
 * is longer than the 255 characters the note's address holds: the door
 * number and the floor stand at the end that is cut. Pure.
 *
 * @param string $address  The address as given, not cut
 * @param string $notes
 * @return string  At most 5,000 characters
 */
function erp_waybill_long_address_notes($address, $notes)
{
    $address = trim((string) $address);
    $notes = trim((string) $notes);

    if ((mb_strlen($address) > 255) && (mb_strpos($notes, $address) === false)) {
        $notes = rtrim(lang(array('string' => 'The whole delivery address: {var:1}', 'vars' => $address)) . "\n" . $notes);
    }

    return mb_substr($notes, 0, 5000);
}

/**
 * The delivery notes already written for an order, cancelled ones left out.
 *
 * @param int $order_id
 * @return array  Rows: id, full_number, status, invoice_id, ship_date, ship_to_id
 *                (missing before the upgrade that adds it)
 */
function erp_waybills_for_order($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    return (array) db_items("SELECT id, full_number, status, invoice_id, ship_date" . (waf_table_has_column('erp_waybills', 'ship_to_id') ? ', ship_to_id' : '') . " FROM erp_waybills
        WHERE order_id = '" . $order_id . "' AND status <> 'cancelled'
        ORDER BY id ASC");
}

/**
 * The order's open note that stands in the way of one for an address, or
 * null. Pure.
 *
 * A note bound to no address (ship_to_id 0) was written for the whole order,
 * so its goods are on paper already and it stands in the way of every address
 * until it is cancelled. An address's own note stands in the way where its
 * units are not known; where they are, the units left on no note decide
 * (erp_waybill_units_state()).
 *
 * @param array $waybills    erp_waybills_for_order() rows
 * @param int   $ship_to_id  ship_tos.id; 0 looks for a whole order's note only
 * @return array|null
 */
function erp_waybill_address_note(array $waybills, $ship_to_id)
{
    foreach ($waybills as $waybill) {
        if (in_array((int) ($waybill['ship_to_id'] ?? 0), array(0, (int) $ship_to_id), true)) {
            return $waybill;
        }
    }

    return null;
}

/**
 * The notes tied to an invoice that keep another from being tied to it. Pure.
 *
 * An order has one invoice, its own or one it shares, and a note for each
 * address, so the notes of the invoice's orders are left to
 * erp_waybill_address_note(). Any other invoice takes one note.
 *
 * @param array     $waybills        erp_waybills_for_invoice() rows
 * @param int       $order_id        The order of the note being written
 * @param int|int[] $invoice_orders  erp_invoice_orders(), or the one order
 * @return array
 */
function erp_waybill_invoice_other_notes(array $waybills, $order_id, $invoice_orders)
{
    $invoice_orders = array_map('intval', (array) $invoice_orders);

    if (((int) $order_id <= 0) || !in_array((int) $order_id, $invoice_orders, true)) {
        return $waybills;
    }

    return array_values(array_filter($waybills, function ($waybill) use ($invoice_orders) {
        return !in_array((int) ($waybill['order_id'] ?? 0), $invoice_orders, true);
    }));
}

/**
 * Write a delivery note: number, header and lines in one transaction.
 *
 * Each shipping address of an order takes a note for each part its goods go
 * in. Together its open notes never list more than was ordered less what was
 * given back before it was sent (erp_waybill_units_refusal()), so no unit is
 * on paper twice; a cancelled note gives its units back. An order of one
 * address needs no ship_to_id in $data, one of several does
 * (erp_waybill_order_deliveries()).
 *
 * The note is tied to its invoice from the start when there is one: the one
 * named in $data (a note written from an invoice), otherwise the invoice the
 * order already carries. The usual order of things is invoice first, note
 * second, and the operator should not have to link the two by hand. Once
 * written, what the note knows is written back where it was missing (see
 * erp_waybill_write_back()); 'written_back' says what.
 *
 * @param array $data  See erp_waybill_header_build(), plus lines (see
 *                     erp_waybill_lines_build()), invoice_id and created_by
 * @return array ['success' => bool, 'waybill_id' => int, 'full_number' => string, 'error' => string, 'field' => string, 'written_back' => array,
 *               'code' => string, on a refusal: see erp_waybill_order_address() and erp_waybill_units_refusal()]
 */
function erp_waybill_create($data)
{
    // The looks for an earlier note and the insert are separate statements:
    // two requests for one order at the same moment (two people, a sender
    // that tries again) each saw none and each wrote one. One at a time.
    $order_id = (int) ($data['order_id'] ?? 0);
    $invoice_id = (int) ($data['invoice_id'] ?? 0);
    $kind = ($order_id > 0) ? 'waybill_order' : 'waybill_invoice';
    $lock_id = ($order_id > 0) ? $order_id : $invoice_id;

    if ($lock_id <= 0) {
        return erp_waybill_create_locked($data);
    }

    if (!erp_start_lock($kind, $lock_id)) {
        return array('success' => false, 'waybill_id' => 0, 'full_number' => '', 'error' => lang('Another request is writing this delivery note. Try again in a moment.'), 'field' => '_error', 'written_back' => array());
    }

    try {
        return erp_waybill_create_locked($data);
    } finally {
        erp_start_unlock($kind, $lock_id);
    }
}

/**
 * erp_waybill_create() under the lock of its order or invoice.
 *
 * @param array $data
 * @return array
 */
function erp_waybill_create_locked($data)
{
    $fail = function ($message, $field = '_error', $code = '') {
        return array('success' => false, 'waybill_id' => 0, 'full_number' => '', 'error' => $message, 'field' => $field, 'written_back' => array(), 'code' => $code);
    };

    $built_header = erp_waybill_header_build($data);
    if ($built_header['error'] !== '') {
        return $fail($built_header['error'], $built_header['field']);
    }
    $header = $built_header['header'];

    $built = erp_waybill_lines_build($data['lines'] ?? array());
    if ($built['error'] !== '') {
        return $fail($built['error'], $built['field']);
    }
    if (empty($built['lines'])) {
        return $fail(lang('Enter at least one line.'));
    }

    $order_waybills = erp_waybills_for_order($header['order_id']);

    if (erp_waybill_address_note($order_waybills, 0) !== null) {
        return $fail(lang('This order already has a delivery note. Cancel it first to write another.'));
    }

    // Only a finished sale ships, checked here and not only where the form
    // is opened: a form opened before the order was cancelled still posts.
    if ($header['order_id'] > 0) {
        $order_status = db_value("SELECT status FROM orders WHERE id = '" . (int) $header['order_id'] . "' LIMIT 1");
        $order_refusal = is_string($order_status) ? erp_waybill_order_refusal($order_status) : lang('Order not found.');

        if ($order_refusal !== '') {
            return $fail($order_refusal);
        }

        $address = erp_waybill_order_address($header['order_id'], $header['ship_to_id']);

        if ($address['code'] !== '') {
            return $fail($address['error'], '_error', $address['code']);
        }

        $header['ship_to_id'] = (int) ($address['recipient']['id'] ?? 0);

        // Read under the order's lock, so two savers at once cannot both
        // take the units that are left.
        if ($address['units'] !== null) {
            $refusal = erp_waybill_units_refusal($address['units'], $built['lines'], $built['rows']);

            if ($refusal['code'] !== '') {
                return $fail($refusal['error'], $refusal['field'], $refusal['code']);
            }
        }

        $address_note = ($address['units'] === null) ? erp_waybill_address_note($order_waybills, $header['ship_to_id']) : null;

        if ($address_note !== null) {
            return $fail(lang(array('string' => 'This address already has delivery note {var:1}. Cancel it first to write another.', 'vars' => (string) $address_note['full_number'])));
        }
    } else {
        $header['ship_to_id'] = 0;
    }

    // A named invoice is checked again on save, not only when the form was
    // opened: the form's account can be changed, and a second tab or a
    // resent form would tie a second note to it.
    if ((int) $header['invoice_id'] > 0) {
        $named = db_item("SELECT id, full_number, account_id, order_id, direction, doc_type, status FROM erp_invoices WHERE id = '" . (int) $header['invoice_id'] . "' LIMIT 1");

        if (is_array($named) && ((string) $named['status'] !== 'cancelled')) {
            $invoice_orders = erp_invoice_orders($named);

            // A note of no order would list goods the orders' notes list too.
            if (count($invoice_orders) > 1) {
                $pick = erp_invoice_waybill_pick((string) $named['full_number'], $invoice_orders, $header['order_id']);

                if ($pick['code'] !== '') {
                    return $fail($pick['error'], '_error', $pick['code']);
                }
            }

            $refusal = erp_waybill_invoice_refusal($named, (int) $header['account_id'],
                erp_waybill_invoice_other_notes(erp_waybills_for_invoice((int) $named['id']), $header['order_id'], $invoice_orders));

            if ($refusal !== '') {
                return $fail($refusal);
            }
        }
    }

    // The invoice the note belongs to: named, or the order's. A named invoice
    // that is gone or cancelled is not linked; a note is still written.
    $invoice_id = (int) $header['invoice_id'];
    if (($invoice_id <= 0) && ($header['order_id'] > 0) && function_exists('erp_invoice_for_order')) {
        $invoice_id = (int) erp_invoice_for_order($header['order_id']);
    }
    if ($invoice_id > 0) {
        $invoice_status = (string) db_value("SELECT status FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");
        if (($invoice_status === '') || ($invoice_status === 'cancelled')) {
            $invoice_id = 0;
        }
    }

    $series = erp_waybill_series();
    $now = time();

    if (!erp_tx_begin()) {
        return $fail(erp_tx_error());
    }

    $numbered = erp_next_number($series, 'waybill', $header['issue_date']);

    if (!$numbered['success']) {
        erp_tx_rollback();
        return $fail($numbered['error']);
    }

    $ok = erp_query("INSERT INTO erp_waybills SET
            series = '" . escape($series) . "',
            number = '" . (int) $numbered['number'] . "',
            issue_year = '" . (int) $numbered['year'] . "',
            full_number = '" . escape($numbered['full']) . "',
            account_id = '" . (int) $header['account_id'] . "',
            " . erp_waybill_account_copy_sql((int) $header['account_id']) . "
            order_id = '" . (int) $header['order_id'] . "',
            " . (waf_table_has_column('erp_waybills', 'ship_to_id') ? "ship_to_id = '" . (int) $header['ship_to_id'] . "'," : '') . "
            invoice_id = '" . $invoice_id . "',
            issue_date = '" . escape($header['issue_date']) . "',
            ship_date = '" . escape($header['ship_date']) . "',
            ship_time = '" . escape($header['ship_time']) . "',
            carrier_title = '" . escape($header['carrier_title']) . "',
            carrier_vkn = '" . escape($header['carrier_vkn']) . "',
            plate = '" . escape($header['plate']) . "',
            driver_name = '" . escape($header['driver_name']) . "',
            driver_tckn = '" . escape($header['driver_tckn']) . "',
            ship_to_title = '" . escape($header['ship_to_title']) . "',
            ship_to_address = '" . escape($header['ship_to_address']) . "',
            ship_to_district = '" . escape($header['ship_to_district']) . "',
            ship_to_city = '" . escape($header['ship_to_city']) . "',
            " . (waf_table_has_column('erp_waybills', 'ship_to_state') ? "ship_to_state = '" . escape($header['ship_to_state']) . "'," : '') . "
            ship_to_country = '" . escape($header['ship_to_country']) . "',
            status = 'issued',
            notes = '" . escape($header['notes']) . "',
            created_by = '" . (int) ($data['created_by'] ?? 0) . "',
            created_at = '" . $now . "',
            updated_at = '" . $now . "'");

    if ($ok === false) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail($error);
    }

    $waybill_id = (int) mysqli_insert_id(db::$con);
    $line_no = 0;

    foreach ($built['lines'] as $line) {
        $line_no++;

        $ok = erp_query("INSERT INTO erp_waybill_items SET
                waybill_id = '" . $waybill_id . "',
                line_no = '" . $line_no . "',
                product_id = '" . (int) $line['product_id'] . "',
                description = '" . escape($line['description']) . "',
                quantity = '" . number_format((float) $line['quantity'], 4, '.', '') . "',
                unit_code = '" . escape($line['unit_code']) . "'");

        if ($ok === false) {
            $error = erp_db_error();
            erp_tx_rollback();
            return $fail($error);
        }
    }

    if (!erp_tx_commit()) {
        $error = erp_db_error();
        erp_tx_rollback();
        return $fail(($error !== '') ? $error : lang('The delivery note could not be saved.'));
    }

    $written_back = erp_waybill_write_back($waybill_id);

    erp_event_waybill($waybill_id);
    erp_waybill_parts_redraw($header['order_id'], $header['ship_to_id'], $order_waybills);

    return array('success' => true, 'waybill_id' => $waybill_id, 'full_number' => $numbered['full'], 'error' => '', 'written_back' => $written_back);
}

/**
 * Carry what a delivery note knows to the records that were still missing
 * it, so the shipment is written once.
 *
 * The recipient the note is for gets the ship date when it has none yet - the
 * order screen shows it as the day the goods left; a note for the whole order
 * gives it to every recipient. The invoice gets the
 * shipment date and the carrier when its own are empty - the VUK 509 fields
 * an e-archive document has to state. Nothing that already says something is
 * overwritten: a date the order screen recorded, a carrier the invoice
 * already named, stand. An invoice of several orders takes neither from one
 * order's note, but what all of them say (erp_invoice_orders_shipment()).
 *
 * @param int $waybill_id
 * @return array  Keys present for what was written: 'order_ship_date',
 *                'invoice_shipment_date', 'invoice_carrier'
 */
function erp_waybill_write_back($waybill_id)
{
    $waybill = erp_waybill((int) $waybill_id);
    $written = array();

    if (!is_array($waybill) || ((string) $waybill['status'] === 'cancelled')) {
        return $written;
    }

    $ship_date = (string) $waybill['ship_date'];
    $has_ship_date = (($ship_date !== '') && ($ship_date !== '0000-00-00'));

    if ($has_ship_date && ((int) $waybill['order_id'] > 0)) {
        $only = ((int) ($waybill['ship_to_id'] ?? 0) > 0) ? " AND id = '" . (int) $waybill['ship_to_id'] . "'" : '';

        if (erp_query("UPDATE ship_tos SET ship_date = '" . escape($ship_date) . "'
            WHERE order_id = '" . (int) $waybill['order_id'] . "' AND (ship_date IS NULL OR ship_date = '0000-00-00')" . $only) !== false
            && (mysqli_affected_rows(db::$con) > 0)) {
            $written['order_ship_date'] = $ship_date;
        }
    }

    if ((int) $waybill['invoice_id'] > 0) {
        $invoice = db_item("SELECT id, order_id, status, shipment_date, carrier_title, carrier_vkn FROM erp_invoices WHERE id = '" . (int) $waybill['invoice_id'] . "' LIMIT 1");

        if (is_array($invoice) && ((string) $invoice['status'] !== 'cancelled')) {
            $sets = array();
            $says = $waybill;
            $invoice_orders = erp_invoice_orders($invoice);

            if (count($invoice_orders) > 1) {
                $says = erp_invoice_orders_shipment($invoice_orders);
                $ship_date = $says['shipment_date'];
                $has_ship_date = ($ship_date !== '0000-00-00');
            }

            if ($has_ship_date && (((string) $invoice['shipment_date'] === '') || ((string) $invoice['shipment_date'] === '0000-00-00'))) {
                $sets[] = "shipment_date = '" . escape($ship_date) . "'";
                $written['invoice_shipment_date'] = $ship_date;
            }
            if ((trim((string) $invoice['carrier_title']) === '') && (trim((string) $says['carrier_title']) !== '')) {
                $sets[] = "carrier_title = '" . escape(mb_substr((string) $says['carrier_title'], 0, 255)) . "'";
                $sets[] = "carrier_vkn = '" . escape(mb_substr((string) $says['carrier_vkn'], 0, 32)) . "'";
                $written['invoice_carrier'] = (string) $says['carrier_title'];
            }

            if ($sets !== array()) {
                erp_query("UPDATE erp_invoices SET " . implode(', ', $sets) . " WHERE id = '" . (int) $invoice['id'] . "'");
            }
        }
    }

    return $written;
}

/**
 * What a delivery note for an invoice would say, before anything is written.
 *
 * An invoice written from an order hands over to the order's reading, with
 * the invoice attached; one of several orders to that of the order asked for
 * (erp_invoice_waybill_pick()). A typed invoice gives its own lines and its account's
 * address; the carrier and the shipment date are what the invoice already
 * states, when it states them.
 *
 * @param int  $invoice_id
 * @param int  $created_by
 * @param bool $open_account  See erp_waybill_data_from_order()
 * @param int  $ship_to_id    See erp_waybill_data_from_order()
 * @param int  $order_id      Which order of an invoice of several; 0 where
 *                            $ship_to_id says it
 * @return array ['success' => bool, 'data' => array, 'error' => string,
 *               'code' => string, for an order's invoice: also
 *               order_required and order_unknown]
 */
function erp_waybill_data_from_invoice($invoice_id, $created_by = 0, $open_account = true, $ship_to_id = 0, $order_id = 0)
{
    $invoice_id = (int) $invoice_id;

    $fail = function ($message) {
        return array('success' => false, 'data' => array(), 'error' => $message);
    };

    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . $invoice_id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return $fail(lang('The invoice could not be found.'));
    }
    if ((string) $invoice['status'] === 'cancelled') {
        return $fail(lang('A cancelled invoice cannot be shipped against.'));
    }
    if ((string) $invoice['status'] === 'draft') {
        return $fail(lang('Issue the invoice first; a draft has no number for the delivery note to name.'));
    }
    if ((string) ($invoice['direction'] ?? 'sales') !== 'sales') {
        return $fail(lang('A delivery note is written for a sale; a purchase bill has none.'));
    }

    $invoice_orders = erp_invoice_orders($invoice);

    if ($invoice_orders) {
        $address_order_id = ((count($invoice_orders) > 1) && ((int) $order_id <= 0) && ((int) $ship_to_id > 0))
            ? (int) db_value("SELECT order_id FROM ship_tos WHERE id = '" . (int) $ship_to_id . "' LIMIT 1") : 0;
        $pick = erp_invoice_waybill_pick((string) $invoice['full_number'], $invoice_orders, $order_id, $address_order_id);

        if ($pick['code'] !== '') {
            return array('code' => $pick['code']) + $fail($pick['error']);
        }

        $from_order = erp_waybill_data_from_order($pick['order_id'], $created_by, $open_account, $ship_to_id);

        if ($from_order['success']) {
            $from_order['data']['invoice_id'] = $invoice_id;

            // The invoice knows the carrier when the order's shipping method
            // does not name one.
            if ((trim((string) $from_order['data']['carrier_title']) === '') && (trim((string) $invoice['carrier_title']) !== '')) {
                $from_order['data']['carrier_title'] = (string) $invoice['carrier_title'];
                $from_order['data']['carrier_vkn'] = (string) $invoice['carrier_vkn'];
            }
        }

        return $from_order;
    }

    $items = (array) db_items("SELECT product_id, description, quantity, unit_code,
            (SELECT products.selection_type FROM products WHERE products.id = erp_invoice_items.product_id) AS product_selection_type
        FROM erp_invoice_items WHERE invoice_id = '" . $invoice_id . "' ORDER BY line_no ASC, id ASC");

    if (empty($items)) {
        return $fail(lang('This invoice has no lines.'));
    }

    $items = erp_waybill_goods($items);

    if (!$items) {
        return array('code' => 'no_goods') + $fail(erp_waybill_no_goods_text());
    }

    $lines = array();
    foreach ($items as $item) {
        $lines[] = array(
            'product_id' => (int) $item['product_id'],
            'description' => (string) $item['description'],
            'quantity' => (float) $item['quantity'],
            'unit_code' => (string) $item['unit_code'],
        );
    }

    $account = erp_account((int) $invoice['account_id']);
    $shipment_date = (string) ($invoice['shipment_date'] ?? '');

    return array('success' => true, 'error' => '', 'data' => array(
        'account_id' => (int) $invoice['account_id'],
        'order_id' => 0,
        'invoice_id' => $invoice_id,
        'issue_date' => date('Y-m-d'),
        'ship_date' => (($shipment_date !== '') && ($shipment_date !== '0000-00-00')) ? $shipment_date : date('Y-m-d'),
        'ship_time' => '',
        'carrier_title' => (string) ($invoice['carrier_title'] ?? ''),
        'carrier_vkn' => (string) ($invoice['carrier_vkn'] ?? ''),
        'plate' => '',
        'driver_name' => '',
        'driver_tckn' => '',
        'ship_to_title' => is_array($account) ? (string) $account['title'] : '',
        'ship_to_address' => is_array($account) ? erp_waybill_account_address($account) : '',
        'ship_to_district' => is_array($account) ? (string) $account['district'] : '',
        'ship_to_city' => is_array($account) ? (string) $account['city'] : '',
        'ship_to_state' => is_array($account) ? (string) ($account['state'] ?? '') : '',
        'ship_to_country' => is_array($account) ? (string) $account['country_code'] : '',
        'notes' => '',
        'lines' => $lines,
    ));
}

/**
 * The delivery notes written against an invoice, cancelled ones left out.
 *
 * @param int $invoice_id
 * @return array  Rows: id, full_number, status, order_id, account_id, account_title
 */
function erp_waybills_for_invoice($invoice_id)
{
    return (array) db_items("SELECT w.id, w.full_number, w.status, w.order_id, w.account_id, a.title AS account_title
        FROM erp_waybills w
        LEFT JOIN erp_accounts a ON a.id = w.account_id
        WHERE w.invoice_id = '" . (int) $invoice_id . "' AND w.status <> 'cancelled' ORDER BY w.id ASC");
}

/**
 * Why a delivery note cannot be tied to an invoice, or '' when it can: the
 * note is for what that invoice sold, so the invoice has to be a sales
 * invoice of the note's account with no note yet. One invoice, one note; an
 * invoice of orders takes one for each of their addresses
 * (erp_waybill_invoice_other_notes()). An invoice with no account yet (an order's, whose
 * account opens with the note) is not judged by account.
 *
 * @param array $invoice     erp_invoices row: full_number, account_id,
 *                           direction, doc_type
 * @param int   $account_id  The note's account
 * @param array $waybills    erp_waybills_for_invoice() rows
 * @return string
 */
function erp_waybill_invoice_refusal($invoice, $account_id, $waybills)
{
    $number = (string) ($invoice['full_number'] ?? '');

    if (((string) ($invoice['doc_type'] ?? 'invoice') !== 'invoice') || ((string) ($invoice['direction'] ?? 'sales') !== 'sales')) {
        return lang(array('string' => 'A delivery note is written only for a sales invoice; {var:1} is not one.', 'vars' => $number));
    }

    $invoice_account = (int) ($invoice['account_id'] ?? 0);

    if (($invoice_account > 0) && ((int) $account_id !== $invoice_account)) {
        return lang(array('string' => 'Invoice {var:1} belongs to another account; the delivery note has to be for the same account.', 'vars' => $number));
    }

    if (!empty($waybills)) {
        $first = reset($waybills);
        return lang(array('string' => 'Invoice {var:1} already has delivery note {var:2}.', 'vars' => array($number, (string) ($first['full_number'] ?? ''))));
    }

    return '';
}

/**
 * Why a draft opened from a delivery note cannot go to another account: the
 * note was written for its account, and the invoice is what that account
 * owes for the goods on it. Changing the draft's account would tie the note
 * to another account's invoice. Empty when every note is for the account.
 *
 * @param array $waybills    erp_waybills_for_invoice() rows
 * @param int   $account_id  The draft's account
 * @return string
 */
function erp_waybill_account_refusal($waybills, $account_id)
{
    foreach ((array) $waybills as $waybill) {
        if ((int) ($waybill['account_id'] ?? 0) !== (int) $account_id) {
            return lang(array(
                'string' => 'This draft invoices delivery note {var:1}, written for {var:2}. Choose that account again, or delete the draft and invoice the note again.',
                'vars' => array((string) ($waybill['full_number'] ?? ''), (string) ($waybill['account_title'] ?? '')),
            ));
        }
    }

    return '';
}

/**
 * An order's recipient as a delivery note addresses one: the company, else
 * the person, else the name chosen in the cart; the street with its postcode.
 * The checkout's city and state are read by the recipient's country, the way
 * the account card is filled from a contact; the recipient's own district
 * comes first.
 *
 * @param array $recipient ship_tos row
 * @return array title, address, district, city, state, country
 */
function erp_waybill_recipient_address(array $recipient)
{
    $who = trim((string) ($recipient['company'] ?? ''));
    if ($who === '') {
        $who = trim(trim((string) ($recipient['first_name'] ?? '')) . ' ' . trim((string) ($recipient['last_name'] ?? '')));
    }
    if ($who === '') {
        $who = trim((string) ($recipient['ship_to_name'] ?? ''));
    }
    $address = trim(trim((string) ($recipient['address_1'] ?? '')) . ' ' . trim((string) ($recipient['address_2'] ?? '')));
    $country = trim((string) ($recipient['country'] ?? ''));
    $place = erp_address_from_ship_to((string) ($recipient['city'] ?? ''), (string) ($recipient['state'] ?? ''), $country, (string) ($recipient['district'] ?? ''));

    return array(
        'title' => $who,
        'address' => trim($address . ' ' . trim((string) ($recipient['zip_code'] ?? ''))),
        'district' => $place['district'],
        'city' => $place['city'],
        'state' => $place['state'],
        'country' => $country,
    );
}

/**
 * The lines a delivery note can carry: all but donations, which are money
 * and no goods. Pure.
 *
 * @param array $items rows with product_selection_type (products.selection_type,
 *                     null for a line without a product)
 * @return array the rows, in their order
 */
function erp_waybill_goods(array $items)
{
    return array_values(array_filter($items, function ($item) {
        return (string) ($item['product_selection_type'] ?? '') !== 'donation';
    }));
}

/**
 * What an order or an invoice of nothing but donations answers.
 *
 * @return string
 */
function erp_waybill_no_goods_text()
{
    return lang('There are no goods to deliver here, only donations, so no delivery note is written.');
}

/**
 * The lines of an order that go to one of its addresses, as a delivery note
 * writes them. Pure.
 *
 * Each address the goods go to takes notes of its own, with the lines that
 * go there. A line without an address (ship_to_id 0) is then on no note, and
 * an address no line goes to does not count. An order of one address answers
 * for it unasked; one of several has to be told which, since one note would
 * say that all the goods go to the first.
 *
 * An order none of whose lines has an address (a counter sale, a store
 * without shipping, an order brought in without one) takes one note with all
 * its lines and no recipient: the account's card is the address.
 *
 * A donation is on no note (erp_waybill_goods()), and an order of nothing
 * but donations takes none.
 *
 * @param array $items      order_items rows: product_id, product_name,
 *                          short_description, quantity, ship_to_id,
 *                          product_selection_type
 * @param array $recipients ship_tos rows, in order
 * @param int   $ship_to_id ship_tos.id; 0 for an order of one address
 * @return array lines, items (the rows they are of), recipient (ship_tos row;
 *               null for the whole order's note), error, code ('' or no_items,
 *               no_goods, ship_to_required, ship_to_unknown)
 */
function erp_waybill_order_deliveries(array $items, array $recipients, $ship_to_id = 0)
{
    $fail = function ($code, $message) {
        return array('lines' => array(), 'items' => array(), 'recipient' => null, 'error' => $message, 'code' => $code);
    };

    $line = function ($item) {
        return array(
            'product_id' => (int) $item['product_id'],
            'description' => (string) ($item['short_description'] ?: $item['product_name']),
            'quantity' => max(1, (int) $item['quantity']),
            'unit_code' => 'C62',
        );
    };

    $ship_to_id = (int) $ship_to_id;
    $goods = erp_waybill_goods($items);

    if ($items && !$goods) {
        return $fail('no_goods', erp_waybill_no_goods_text());
    }

    $items = $goods;
    $used = array_map('intval', array_column($items, 'ship_to_id'));
    $served = array();

    foreach ($recipients as $recipient) {
        if (in_array((int) $recipient['id'], $used, true)) {
            $served[(int) $recipient['id']] = $recipient;
        }
    }

    if (!$items) {
        return $fail('no_items', lang('This order has no items.'));
    }

    $addressed = array_filter($served, function ($recipient) {
        return erp_waybill_recipient_address($recipient)['address'] !== '';
    });

    if (!$addressed) {
        return ($ship_to_id > 0)
            ? $fail('ship_to_unknown', lang('No line of this order goes to that shipping address.'))
            : array('lines' => array_map($line, array_values($items)), 'items' => array_values($items), 'recipient' => null, 'error' => '', 'code' => '');
    }
    if (($ship_to_id <= 0) && (count($served) > 1)) {
        return $fail('ship_to_required', lang('The goods of this order go to several addresses, and each address takes a delivery note of its own: one note for the whole order is not written.'));
    }

    $recipient = ($ship_to_id > 0) ? ($served[$ship_to_id] ?? null) : reset($served);

    if ($recipient === null) {
        return $fail('ship_to_unknown', lang('No line of this order goes to that shipping address.'));
    }

    $items = array_values(array_filter($items, function ($item) use ($recipient) {
        return (int) $item['ship_to_id'] === (int) $recipient['id'];
    }));

    return array('lines' => array_map($line, $items), 'items' => $items, 'recipient' => $recipient, 'error' => '', 'code' => '');
}

/**
 * What a delivery note for an order would say, before anything is written.
 *
 * The account is the order's; the goods and the address are those of one
 * recipient, or the whole order's at the account's address when no line has
 * one (erp_waybill_order_deliveries()); the carrier and the ship date
 * are what the order screen recorded for that recipient when the goods left
 * (today when nothing has left yet, which the operator sees on the form and
 * can correct, and for a part after the first). An
 * address whose goods go in parts gives the units on no note yet
 * (erp_waybill_units_state()).
 *
 * @param int  $order_id
 * @param int  $created_by    Who opens an account for the contact if it has none
 * @param bool $open_account  false reads without writing anything: a
 *                            customer with no account yet answers
 *                            account_id 0 where true would open one from
 *                            the customer record
 * @param int  $ship_to_id    ship_tos.id; 0 for an order of one address
 * @return array ['success' => bool, 'data' => array, 'error' => string,
 *               'code' => string, 'units' => array|null (on success), see
 *               erp_waybill_order_address()]
 */
function erp_waybill_data_from_order($order_id, $created_by = 0, $open_account = true, $ship_to_id = 0)
{
    $order_id = (int) $order_id;

    $fail = function ($message, $code = '') {
        return array('success' => false, 'data' => array(), 'error' => $message, 'code' => $code);
    };

    $order = db_item("SELECT * FROM orders WHERE id = '" . $order_id . "' LIMIT 1");
    if (!is_array($order)) {
        return $fail(lang('Order not found.'));
    }

    $order_refusal = erp_waybill_order_refusal((string) $order['status']);
    if ($order_refusal !== '') {
        return $fail($order_refusal);
    }

    // Before an account is opened: an order that takes no note opens none.
    $delivery = erp_waybill_order_address($order_id, $ship_to_id);
    if ($delivery['code'] !== '') {
        return $fail($delivery['error'], $delivery['code']);
    }

    $contact_id = (int) $order['contact_id'];
    $account_id = (int) ($order['erp_account_id'] ?? 0);
    $long_address = '';
    if (($account_id <= 0) && $open_account) {
        $account_id = erp_account_for_contact($contact_id, (int) $created_by, $order, $long_address);
    } elseif (($account_id <= 0) && ($contact_id > 0)) {
        $account_id = (int) db_value("SELECT id FROM erp_accounts WHERE contact_id = '" . $contact_id . "' LIMIT 1");
    }
    // Read without writing, a customer record that can still open the
    // account is as good as the account.
    $opens = (!$open_account && ($account_id <= 0) && ($contact_id > 0)) ? erp_account_data_for_contact($contact_id, $order) : null;
    $to_open = ($opens !== null);
    if (($long_address !== '') || ($to_open && erp_account_address_too_long($opens['address']))) {
        return $fail(erp_notice_sentence('account_address_long', array(erp_account_address_max())));
    }
    if (($account_id <= 0) && !$to_open) {
        return $fail(($contact_id > 0)
            ? lang('The contact this order belongs to no longer exists, so there is no account to bill.')
            : lang('This order is not linked to a contact, so there is no account to bill.'));
    }

    $ship_to = erp_waybill_recipient_address((array) $delivery['recipient']);

    // No recipient, or one with no address, is not a place to deliver to: the
    // account's card stands in, name and address both.
    if (($ship_to['title'] === '') || ($ship_to['address'] === '')) {
        $account = erp_account($account_id);
        if (is_array($account)) {
            if (($ship_to['title'] === '') || ($ship_to['address'] === '')) {
                $ship_to['title'] = (string) $account['title'];
            }
            if ($ship_to['address'] === '') {
                $ship_to['address'] = (string) $account['address'];
                $ship_to['district'] = (string) $account['district'];
                $ship_to['city'] = (string) $account['city'];
                $ship_to['state'] = (string) ($account['state'] ?? '');
                $ship_to['country'] = (string) $account['country_code'];
            }
        }
    }

    $shipment = erp_order_shipment($order_id, (int) ($delivery['recipient']['id'] ?? 0));
    // What is recorded is the day the first part left: it is not the day of
    // a part after it.
    $noted_on = (string) ($delivery['units']['last_ship_date'] ?? '');
    $ship_date = (($shipment['shipment_date'] !== '0000-00-00') && ($shipment['shipment_date'] > $noted_on))
        ? $shipment['shipment_date'] : date('Y-m-d');

    return array('success' => true, 'error' => '', 'units' => $delivery['units'], 'data' => array(
        'account_id' => $account_id,
        'order_id' => $order_id,
        'ship_to_id' => (int) ($delivery['recipient']['id'] ?? 0),
        'invoice_id' => 0,
        'issue_date' => date('Y-m-d'),
        'ship_date' => $ship_date,
        'ship_time' => '',
        'carrier_title' => $shipment['carrier_title'],
        'carrier_vkn' => $shipment['carrier_vkn'],
        'plate' => '',
        'driver_name' => '',
        'driver_tckn' => '',
        'ship_to_title' => $ship_to['title'],
        'ship_to_address' => $ship_to['address'],
        'ship_to_district' => $ship_to['district'],
        'ship_to_city' => $ship_to['city'],
        'ship_to_state' => $ship_to['state'],
        'ship_to_country' => $ship_to['country'],
        'notes' => '',
        'lines' => $delivery['lines'],
    ));
}

/**
 * The address of an order a delivery note is for, with the lines of the next
 * note, read from the order: erp_waybill_order_deliveries(), less the units
 * its open notes hold.
 *
 * @param int $order_id
 * @param int $ship_to_id  ship_tos.id; 0 for an order of one address
 * @return array  erp_waybill_order_deliveries() with units
 *                (erp_waybill_units_state(); null where they are not known or
 *                the note is the whole order's: one note, with every line).
 *                Its codes, no_goods also for goods all given back before
 *                they were sent, nothing_left: the open notes hold all, and
 *                proof_waits: goods are left, and the buyer has not approved
 *                their proof; goods_wait: they are not in the shop yet
 *                (erp_waybill_units_held())
 */
function erp_waybill_order_address($order_id, $ship_to_id = 0)
{
    $order_id = (int) $order_id;

    $items = (array) db_items("SELECT order_items.id, order_items.product_id, order_items.product_name, order_items.quantity, order_items.ship_to_id,
            " . pg_order_line_title_sql() . " AS short_description, products.selection_type AS product_selection_type
        FROM order_items
        LEFT JOIN products ON order_items.product_id = products.id
        WHERE order_items.order_id = '" . $order_id . "' AND order_items.saved_for_later = 0
        ORDER BY order_items.id ASC");

    $wait = function (array $delivery, array $units) {
        $held = erp_waybill_units_held($delivery['items'], $units, $delivery['units']);

        if ($held === null) {
            return $delivery;
        }

        // Goods without an address have no shipment on the order screen.
        $held['ships'] = $held['ships'] && ($delivery['recipient'] !== null);

        return array('code' => erp_waybill_units_held_code($held), 'error' => erp_waybill_units_held_text($held)) + $delivery;
    };

    $delivery = array('units' => null) + erp_waybill_order_deliveries($items, (array) db_items("SELECT * FROM ship_tos WHERE order_id = '" . $order_id . "' ORDER BY id ASC"), $ship_to_id);

    // Several addresses, and everything given back before any of it was sent.
    if ($delivery['code'] === 'ship_to_required') {
        $state = erp_waybill_units_state(erp_waybill_goods($items), erp_waybill_units_of_orders(array($order_id))[$order_id] ?? array(), array());

        return (($state !== null) && ($state['left'] <= 0) && !erp_waybills_for_order($order_id))
            ? array('code' => 'no_goods', 'error' => erp_waybill_units_none_text($state)) + $delivery : $delivery;
    }

    if ($delivery['code'] !== '') {
        return $delivery;
    }

    $waybills = erp_waybills_for_order($order_id);

    if (erp_waybill_address_note($waybills, 0) !== null) {
        return $delivery;
    }

    $units = erp_waybill_units_of_orders(array($order_id))[$order_id] ?? array();

    if ($delivery['recipient'] === null) {
        $delivery = erp_waybill_units_counter_delivery($delivery, $units);

        return ($delivery['code'] !== '') ? $delivery : $wait($delivery, $units);
    }

    $own = erp_waybill_units_notes(erp_waybill_address_notes($waybills, (int) $delivery['recipient']['id']));
    $delivery['units'] = erp_waybill_units_state($delivery['items'], $units, $own);

    if ($delivery['units'] === null) {
        return $own ? $delivery : $wait($delivery, $units);
    }

    $delivery['units']['last_ship_date'] = $own ? (string) max(array_column($own, 'ship_date')) : '';
    $delivery['lines'] = $delivery['units']['lines'];

    if ($delivery['units']['left'] <= 0) {
        $delivery['code'] = $own ? 'nothing_left' : 'no_goods';
        $delivery['error'] = erp_waybill_units_none_text($delivery['units']);

        return $delivery;
    }

    return $wait($delivery, $units);
}

/**
 * Cancel a delivery note.
 *
 * The row stays and keeps its number; the series is not reopened. A note that
 * has been invoiced is not cancelled - the invoice is the document that says
 * what was sold, and it is the one to reverse.
 *
 * @param int $waybill_id
 * @return array ['success' => bool, 'error' => string]
 */
function erp_waybill_cancel($waybill_id)
{
    $waybill = erp_waybill($waybill_id);

    if (!is_array($waybill)) {
        return array('success' => false, 'error' => lang('The delivery note could not be found.'));
    }
    $refusal = erp_waybill_cancel_refusal($waybill);
    if ($refusal !== '') {
        return array('success' => false, 'error' => $refusal);
    }

    $before = erp_waybills_for_order((int) $waybill['order_id']);

    if (erp_query("UPDATE erp_waybills SET status = 'cancelled', updated_at = '" . time() . "' WHERE id = '" . (int) $waybill['id'] . "'") === false) {
        return array('success' => false, 'error' => erp_db_error());
    }

    erp_event_waybill((int) $waybill['id'], 'erp.waybill.cancelled');
    erp_waybill_parts_redraw((int) $waybill['order_id'], (int) ($waybill['ship_to_id'] ?? 0), $before);

    return array('success' => true, 'error' => '');
}

/**
 * The recipient of a note left empty is the account: the goods go to the
 * customer at the address on its card.
 *
 * @param array $data  See erp_waybill_header_build()
 * @return array  $data with the recipient filled where it was empty
 */
function erp_waybill_ship_to_default($data)
{
    if (trim((string) ($data['ship_to_title'] ?? '')) !== '') {
        return $data;
    }

    $account = erp_account((int) ($data['account_id'] ?? 0));

    return is_array($account) ? erp_waybill_ship_to_fill($data, $account, erp_default_country_code()) : $data;
}

/**
 * The country a note's address names, in the language of the labels beside
 * it; '' for the store's own country, which is left out.
 *
 * @param string $country_code
 * @return string Plain text
 */
function erp_waybill_country_label($country_code)
{
    $country = erp_account_country($country_code);

    return (($country === '') || ($country === erp_default_country_code())) ? '' : pg_geo_country_label_site($country);
}

/**
 * A street kept with its postcode behind it, in two: a note has no field for
 * the postcode. One that is not the end of the street splits nothing. Pure.
 *
 * @param string   $street
 * @param string[] $postcodes the postcodes it may end with
 * @return array street, postcode ('' for none)
 */
function erp_waybill_street_postcode($street, array $postcodes)
{
    $street = trim((string) $street);

    foreach ($postcodes as $postcode) {
        $postcode = trim((string) $postcode);

        if (($postcode !== '') && (substr($street, -strlen($postcode) - 1) === ' ' . $postcode)) {
            return array(rtrim(substr($street, 0, -strlen($postcode)), " ,\t"), $postcode);
        }
    }

    return array($street, '');
}

/**
 * The lines of the address a note's goods go to (erp_address_lines()). In
 * the United States, and in a country with an order of its own, the postcode
 * kept behind the street is set where that country writes it.
 *
 * @param array $waybill erp_waybills row
 * @return string[] plain text
 */
function erp_waybill_ship_to_lines($waybill)
{
    $country = (string) $waybill['ship_to_country'];
    $parts = array('address' => (string) $waybill['ship_to_address']);

    foreach (array('district', 'city', 'state') as $name) {
        $parts[$name] = (string) ($waybill['ship_to_' . $name] ?? '');
    }

    $code = erp_account_country($country);

    if (($code === 'US') || pg_address_order_differs(array('address_1' => $parts['address'], 'country' => $code) + $parts)) {
        $postcodes = ((int) ($waybill['order_id'] ?? 0) > 0)
            ? (array) db_values("SELECT zip_code FROM ship_tos WHERE order_id = '" . (int) $waybill['order_id'] . "'") : array();
        $postcodes[] = erp_waybill_account($waybill)['postcode'];
        list($parts['address'], $parts['postcode']) = erp_waybill_street_postcode($parts['address'], $postcodes);
    }

    return erp_address_lines($parts, $country, erp_waybill_country_label($country));
}

/**
 * The place line of a note's address: erp_address_locality() followed by
 * erp_waybill_country_label().
 *
 * @param array  $parts  postcode, district, city, state
 * @param string $country_code
 * @return string Plain text
 */
function erp_waybill_place_line($parts, $country_code)
{
    return implode(', ', array_filter(array(
        erp_address_locality($parts, $country_code, false),
        erp_waybill_country_label($country_code),
    ), 'strlen'));
}

/**
 * The street of an account's own address as a delivery note takes it: with
 * the postcode behind it, as erp_waybill_recipient_address() writes an
 * order's; the note has no field for one. Pure.
 *
 * @param array $account  erp_accounts row: address, postcode
 * @return string
 */
function erp_waybill_account_address($account)
{
    $address = trim((string) ($account['address'] ?? ''));
    $postcode = trim((string) ($account['postcode'] ?? ''));

    if (($postcode === '') || preg_match('/(?<![\p{L}\p{N}])' . preg_quote($postcode, '/') . '(?![\p{L}\p{N}])/iu', $address)) {
        return $address;
    }

    return trim($address . ' ' . $postcode);
}

/**
 * Fill an empty recipient from the account. Pure.
 *
 * The account's street, district, city and state are taken only when none of
 * them was typed: a typed city or state is kept (before, only the street was
 * looked at and a typed München, Bayern was replaced without a word). The
 * country is the account's only when the box is empty or still on the form's
 * default; a country chosen by hand stays.
 *
 * @param array  $data             See erp_waybill_header_build()
 * @param array  $account          erp_accounts row: title, address,
 *                                 district, city, state, postcode, country_code
 * @param string $default_country  The country the form starts with
 * @return array
 */
function erp_waybill_ship_to_fill($data, $account, $default_country = '')
{
    if (trim((string) ($data['ship_to_title'] ?? '')) !== '') {
        return $data;
    }

    $data['ship_to_title'] = (string) ($account['title'] ?? '');

    $parts = array('ship_to_address' => 'address', 'ship_to_district' => 'district', 'ship_to_city' => 'city', 'ship_to_state' => 'state');
    $typed = false;
    foreach ($parts as $key => $column) {
        if (trim((string) ($data[$key] ?? '')) !== '') {
            $typed = true;
        }
    }

    if ($typed) {
        return $data;
    }

    foreach ($parts as $key => $column) {
        $data[$key] = ($column === 'address') ? erp_waybill_account_address($account) : (string) ($account[$column] ?? '');
    }

    $country = strtoupper(trim((string) ($data['ship_to_country'] ?? '')));
    if ((($country === '') || ($country === strtoupper((string) $default_country))) && (trim((string) ($account['country_code'] ?? '')) !== '')) {
        $data['ship_to_country'] = (string) $account['country_code'];
    }

    return $data;
}

/**
 * Turn a delivery note into an invoice.
 *
 * A note written for an order is billed the way the order is billed: through
 * the order bridge, at the order's own figures, so the invoice and the order
 * come to the same money. If the order was invoiced already, the note is
 * simply tied to that invoice. A note typed by hand carries quantities and no
 * prices, so it becomes a draft invoice with the lines carried over and the
 * catalogue prices filled in where a product is known; the operator finishes
 * the prices and issues it from the draft editor.
 *
 * @param int $waybill_id
 * @param int $created_by
 * @return array ['success' => bool, 'invoice_id' => int, 'draft' => bool, 'error' => string]
 */
function erp_waybill_invoice($waybill_id, $created_by = 0)
{
    // One at a time for a note, so the second request finds the invoice the
    // first one made instead of making another.
    if (!erp_start_lock('waybill_billing', (int) $waybill_id)) {
        return array('success' => false, 'invoice_id' => 0, 'draft' => false, 'error' => lang('Another request is invoicing this delivery note. Try again in a moment.'));
    }

    try {
        return erp_waybill_invoice_locked($waybill_id, $created_by);
    } finally {
        erp_start_unlock('waybill_billing', (int) $waybill_id);
    }
}

/**
 * What the invoice draft made from a note says of it, in the language the
 * account is written to in.
 *
 * @param string $number    The note's number
 * @param string $language  erp_account_language(); '' for the site's
 * @return string
 */
function erp_waybill_invoice_note($number, $language)
{
    return erp_outsider_lang($language, function () use ($number) {
        return lang(array('string' => 'Delivery note {var:1}', 'vars' => $number));
    });
}

/**
 * erp_waybill_invoice() under the note's lock.
 *
 * @param int $waybill_id
 * @param int $created_by
 * @return array
 */
function erp_waybill_invoice_locked($waybill_id, $created_by)
{
    $fail = function ($message) {
        return array('success' => false, 'invoice_id' => 0, 'draft' => false, 'error' => $message);
    };

    $waybill = erp_waybill($waybill_id);

    if (!is_array($waybill)) {
        return $fail(lang('The delivery note could not be found.'));
    }
    if ((string) $waybill['status'] === 'cancelled') {
        return $fail(lang('A cancelled delivery note cannot be invoiced.'));
    }
    if (erp_waybill_invoice_state($waybill) !== 'none') {
        return $fail(lang('This delivery note has been invoiced already.'));
    }

    $waybill_id = (int) $waybill['id'];
    $order_id = (int) $waybill['order_id'];

    if ($order_id > 0) {
        $invoice_id = erp_invoice_for_order($order_id);

        if ($invoice_id <= 0) {
            $result = erp_invoice_from_order($order_id, array('created_by' => (int) $created_by));

            if (!$result['success']) {
                return $fail($result['error']);
            }

            $invoice_id = (int) $result['invoice_id'];
        }

        if (erp_query("UPDATE erp_waybills SET invoice_id = '" . $invoice_id . "', updated_at = '" . time() . "' WHERE id = '" . $waybill_id . "'") === false) {
            return $fail(erp_db_error());
        }

        // What the note knows (ship date, carrier) goes onto the invoice
        // where it is still empty, as the order card's invoice step does: an
        // invoice made from the order has no ship date later than today.
        $written_back = erp_waybill_write_back($waybill_id);

        return array('success' => true, 'invoice_id' => $invoice_id, 'draft' => false, 'error' => '', 'written_back' => $written_back);
    }

    $lines = array();

    foreach (erp_waybill_lines($waybill_id) as $line) {
        $product = ((int) $line['product_id'] > 0)
            ? db_item("SELECT * FROM products WHERE id = '" . (int) $line['product_id'] . "' LIMIT 1")
            : null;

        // The price and the rate the invoice editor and POST /erp/invoices
        // start a line with (erp_product_for_line()): the product's own
        // rate, or the account's zone rate when the product leaves it to the
        // zone. A NULL rate is "the zone's", not 0%.
        $start = is_array($product) ? erp_storefront_line_product(erp_product_for_line($product, (int) $waybill['account_id'])) : null;

        $lines[] = array(
            'product_id' => (int) $line['product_id'],
            'description' => (string) $line['description'],
            'quantity' => (float) $line['quantity'],
            'unit_code' => (string) $line['unit_code'],
            'tax_rate' => is_array($start) ? (float) $start['tax_rate'] : 0,
        ) + erp_storefront_line_figures($start);
    }

    $result = erp_invoice_draft_save(array(
        'direction' => 'sales',
        'account_id' => (int) $waybill['account_id'],
        'currency' => erp_base_currency(),
        'issue_date' => date('Y-m-d'),
        'due_date' => '',
        'notes' => erp_waybill_invoice_note((string) $waybill['full_number'], erp_account_language((int) $waybill['account_id'])),
        'lines' => $lines,
        'created_by' => (int) $created_by,
    ));

    if (!$result['success']) {
        return $fail($result['error']);
    }

    if (erp_query("UPDATE erp_waybills SET invoice_id = '" . (int) $result['invoice_id'] . "', updated_at = '" . time() . "' WHERE id = '" . $waybill_id . "'") === false) {
        return $fail(erp_db_error());
    }

    return array('success' => true, 'invoice_id' => (int) $result['invoice_id'], 'draft' => true, 'error' => '');
}

/**
 * Forget the invoice a delivery note pointed at, when that invoice ceases to
 * exist. Called by the draft delete; a cancelled invoice keeps the link and
 * the state function reads through it.
 *
 * @param int $invoice_id
 * @return void
 */
function erp_waybill_unlink_invoice($invoice_id)
{
    $invoice_id = (int) $invoice_id;

    if ($invoice_id > 0) {
        erp_query("UPDATE erp_waybills SET invoice_id = 0, updated_at = '" . time() . "' WHERE invoice_id = '" . $invoice_id . "'");
    }
}

/**
 * The captions the printed delivery note uses, in the document's language.
 *
 * @return array
 */
function erp_waybill_document_labels()
{
    return array(
        'waybill_no' => lang('Delivery Note No'),
        'waybill_date' => lang('Date'),
        'ship_date' => lang('Shipment Date'),
        'ship_time' => lang('Shipment Time'),
        'order_no' => lang('Order No'),
        'order' => lang('Order'),
        'invoice_no' => lang('Invoice No'),
        // The seller's number is named by the store's country, the
        // customer's by theirs (set per note).
        'tax_id' => erp_tax_id_label(),
        'account_tax_id' => erp_tax_id_label(),
        'tax_office' => lang('Tax Office'),
        'bill_to' => lang('Customer'),
        'ship_to' => lang('Delivered to'),
        'description' => lang('Description'),
        'product_code' => lang('Product ID / SKU'),
        'quantity' => lang('Quantity'),
        'unit' => lang('Unit'),
        'no_lines' => lang('No lines'),
        'carrier' => lang('Carrier'),
        'carrier_tax_id' => (erp_account_country('') === 'TR') ? lang('Carrier VKN') : lang('Carrier tax number'),
        'plate' => (lang(array('string' => 'Plate (of a vehicle)', 'if_known' => true)) ?? lang('Plate')),
        'driver' => lang('Driver'),
        'driver_id' => lang('Driver ID No'),
        'note' => lang('Note'),
        'received_by' => lang('Received by (name, date, signature)'),
        'delivered_by' => lang('Delivered by (name, signature)'),
        'generated_at' => lang('Generated'),
        'cancelled' => lang('CANCELLED'),
    );
}

/**
 * Everything the delivery note template prints, keyed the way the template
 * names it: seller, account, waybill, ship_to, lines, label.
 *
 * @param int $waybill_id
 * @return array|false
 */
function erp_waybill_document_data($waybill_id)
{
    $waybill = erp_waybill($waybill_id);

    if (!is_array($waybill)) {
        return false;
    }

    $constant = function ($name) {
        return defined($name) ? trim((string) constant($name)) : '';
    };

    $logo = erp_document_logo();

    $seller = array(
        'title' => $constant('ORGANIZATION_NAME'),
        'address_1' => $constant('ORGANIZATION_ADDRESS_1'),
        'address_2' => $constant('ORGANIZATION_ADDRESS_2'),
        'city' => $constant('ORGANIZATION_CITY'),
        'state' => $constant('ORGANIZATION_STATE'),
        'zip_code' => $constant('ORGANIZATION_ZIP_CODE'),
        'country' => $constant('ORGANIZATION_COUNTRY'),
        'vkn' => $constant('ERP_SELLER_VKN'),
        'tax_office' => $constant('ERP_SELLER_TAX_OFFICE'),
        'web_address' => $constant('ERP_WEB_ADDRESS'),
        'email' => $constant('ECOMMERCE_EMAIL_ADDRESS'),
        'logo_url' => $logo['url'],
        'logo_data_uri' => $logo['data_uri'],
    );

    // A note is issued as it is saved. One drawn again after the company
    // changed its details (a cancelled one, one without a kept copy) names
    // the company it was issued by.
    $seller = (array) erp_document_seller_kept((int) $waybill['created_at']) + $seller;
    // The organization's phone number is no field of a delivery note.
    unset($seller['phone']);
    $seller['locality'] = erp_seller_locality($seller);
    $seller['address_lines'] = erp_template_text_rows(erp_seller_lines($seller));

    $account = erp_waybill_account($waybill);
    $account['locality'] = erp_waybill_place_line($account, $account['country']);
    $account['address_lines'] = erp_template_text_rows(erp_address_lines($account, $account['country'], erp_waybill_country_label($account['country'])));

    $order_number = '';
    if ((int) $waybill['order_id'] > 0) {
        $order_number = ((string) $waybill['order_number'] !== '') ? (string) $waybill['order_number'] : ('#' . (int) $waybill['order_id']);
    }

    $ship_time = (string) $waybill['ship_time'];
    $ship_time = ($ship_time !== '' && $ship_time !== '00:00:00') ? substr($ship_time, 0, 5) : '';

    $invoice_state = erp_waybill_invoice_state($waybill);

    $document = array(
        'id' => (int) $waybill['id'],
        'full_number' => (string) $waybill['full_number'],
        'title' => lang('DELIVERY NOTE'),
        'issue_date' => erp_document_date($waybill['issue_date']),
        'ship_date' => erp_document_date($waybill['ship_date']),
        'ship_time' => $ship_time,
        'order_number' => $order_number,
        'invoice_number' => ($invoice_state !== 'none') ? (string) $waybill['invoice_number'] : '',
        'carrier_title' => (string) $waybill['carrier_title'],
        'carrier_vkn' => (string) $waybill['carrier_vkn'],
        'plate' => (string) $waybill['plate'],
        'driver_name' => (string) $waybill['driver_name'],
        'driver_tckn' => (string) $waybill['driver_tckn'],
        'has_transport' => (trim((string) $waybill['carrier_title'] . $waybill['plate'] . $waybill['driver_name']) !== ''),
        'notes' => (string) ($waybill['notes'] ?? ''),
        // '' for the only note of its address.
        'part' => erp_waybill_part_text($waybill),
        'is_cancelled' => ((string) $waybill['status'] === 'cancelled'),
    );

    $ship_to = array(
        'title' => (string) $waybill['ship_to_title'],
        'address' => (string) $waybill['ship_to_address'],
        'district' => (string) $waybill['ship_to_district'],
        'city' => (string) $waybill['ship_to_city'],
        'state' => (string) ($waybill['ship_to_state'] ?? ''),
        'country' => (string) $waybill['ship_to_country'],
    );
    $ship_to['locality'] = erp_waybill_place_line($ship_to, $ship_to['country']);
    $ship_to['address_lines'] = erp_template_text_rows(erp_waybill_ship_to_lines($waybill));

    $lines = array();

    foreach (erp_waybill_lines((int) $waybill['id']) as $row) {
        $lines[] = array(
            'no' => (int) $row['line_no'],
            'description' => (string) $row['description'],
            // erp_waybill_lines() names the product by its code. Empty when
            // the line has no product or its description says it.
            'product_code' => erp_line_code_shown($row['product_name'] ?? '', $row['description']),
            'quantity' => erp_quantity_text($row['quantity']),
            'unit' => erp_waybill_unit_label($row['unit_code']),
        );
    }

    return array(
        'seller' => $seller,
        'account' => $account,
        'waybill' => $document,
        'ship_to' => $ship_to,
        'lines' => $lines,
        'label' => array_merge(erp_waybill_document_labels(), array('account_tax_id' => erp_tax_id_label((string) ($account['country'] ?? '')))),
        'language' => (string) lang(array('info' => '')),
        'paper' => erp_paper_size(),
        'generated_at' => erp_document_date(date('Y-m-d H:i:s'), 'date and time'),
    );
}

/**
 * The built-in delivery note template, as shipped.
 *
 * @return string
 */
function erp_waybill_default_template()
{
    $path = PG_FUNCTIONS_DIR . '/includes/erp/templates/waybill_default.html';
    $contents = is_file($path) ? @file_get_contents($path) : false;

    return ($contents === false) ? '' : $contents;
}

/**
 * The template the notes are printed from: the one saved on the ERP settings
 * screen when there is one (4.60), otherwise the built-in file.
 *
 * @return string
 */
function erp_waybill_template()
{
    if (function_exists('waf_table_has_column') && waf_table_has_column('config', 'erp_waybill_template')) {
        $saved = db_value("SELECT erp_waybill_template FROM config LIMIT 1");

        if (is_string($saved) && (trim($saved) !== '')) {
            return $saved;
        }
    }

    return erp_waybill_default_template();
}

/**
 * The delivery note as a complete HTML document, in the language of its
 * order or its account (erp_mail_invoice_lang()).
 *
 * @param int $waybill_id
 * @return string|false  false when the note does not exist
 */
function erp_waybill_html($waybill_id, $template = null)
{
    $waybill = erp_waybill($waybill_id);

    if ($waybill === null) {
        return false;
    }

    // The language the order was placed in, where the site keeps it.
    if (((int) $waybill['order_id'] > 0) && pg_schema_has('orders', 'legal_acceptance')) {
        $waybill['legal_acceptance'] = db_value("SELECT legal_acceptance FROM orders WHERE id = '" . (int) $waybill['order_id'] . "' LIMIT 1");
    }

    return erp_mail_invoice_lang($waybill, function () use ($waybill_id, $template) {
        $data = erp_waybill_document_data($waybill_id);

        return ($data === false) ? false : erp_template_render(($template === null) ? erp_waybill_template() : (string) $template, $data);
    });
}
