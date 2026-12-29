<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - exporting accounts, invoices and receipts as files.
 *
 * The ledger is not the last stop for its own figures: an accountant's
 * package, a tax adviser, a spreadsheet all want them in their own shape. A
 * profile describes one such shape - the columns, how a row of ours maps onto
 * them, how money and dates are written - and the screen only chooses a
 * profile and a range. Adding a program to export to is adding a profile, not
 * a screen.
 *
 * Two families ship: plain CSV in the conventions the import screen reads
 * back (UTF-8 with a byte order mark, semicolons, ISO dates, a dot decimal),
 * and the Excel sheets Paraşüt hands out for its own import: their help
 * text and heading rows are written from code (includes/fn/parasut_sheet.php)
 * and the data from the fourth row, as that program expects them.
 *
 * Nothing here reads the request or prints HTML, so the profiles can be run
 * against fixture rows from the command line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_settled.php');

/**
 * How many rows one export may carry. A larger book belongs in several runs.
 */
if (!defined('ERP_EXPORT_MAX_ROWS')) {
    define('ERP_EXPORT_MAX_ROWS', 20000);
}

/**
 * How many records (an invoice with its lines) are read and written at a time.
 */
if (!defined('ERP_EXPORT_READ_AT_ONCE')) {
    define('ERP_EXPORT_READ_AT_ONCE', 500);
}

// -- profiles ------------------------------------------------------------------

/**
 * The shapes a file can take.
 *
 * entity    accounts | invoices | receipts - what the profile is fed
 * format    csv | xlsx
 * group     generic | parasut - how the screen groups the choice
 * decimal   the decimal separator for CSV text (spreadsheet cells are numeric)
 * date      the PHP date format the profile writes
 * currency_map  ISO code => the code the target program uses
 * sheet     the Paraşüt import sheet whose head is written above the rows
 *           (pg_parasut_sheet_layout(): invoices | contacts), or ''
 * first_row the first data row under that head
 * directions  the invoice directions the profile writes, the first one the
 *           default; a profile without the key has no direction
 *
 * @return array  profile id => definition
 */
function erp_export_profiles()
{
    static $profiles = null;

    if ($profiles !== null) {
        return $profiles;
    }

    $csv = array('format' => 'csv', 'group' => 'generic', 'decimal' => '.', 'date' => 'Y-m-d', 'currency_map' => array(), 'sheet' => '', 'first_row' => 2);
    $parasut = array('format' => 'xlsx', 'group' => 'parasut', 'decimal' => '.', 'date' => 'd.m.Y', 'currency_map' => array('TRY' => 'TRL'), 'first_row' => PG_PARASUT_SHEET_FIRST_ROW);

    $profiles = array(
        'csv_invoices' => $csv + array('entity' => 'invoices', 'label' => lang('Invoices (CSV, one row per line)'), 'file' => 'invoices', 'directions' => array('sales', 'purchase')),
        'csv_accounts' => $csv + array('entity' => 'accounts', 'label' => lang('Accounts (CSV)'), 'file' => 'accounts'),
        'csv_receipts' => $csv + array('entity' => 'receipts', 'label' => lang('Receipts and payments (CSV)'), 'file' => 'receipts'),
    );

    // Paraşüt is Turkish software; its import sheets are offered to a store
    // that could use them.
    if (erp_turkish_features()) {
        $profiles['parasut_invoices'] = $parasut + array('entity' => 'invoices', 'label' => lang('Paraşüt - sales invoices (Excel)'), 'file' => 'parasut_satis_faturalari', 'directions' => array('sales'), 'sheet' => 'invoices');
        $profiles['parasut_contacts'] = $parasut + array('entity' => 'accounts', 'label' => lang('Paraşüt - customers and suppliers (Excel)'), 'file' => 'parasut_musteri_ve_tedarikciler', 'sheet' => 'contacts');
    }

    return $profiles;
}

/**
 * One profile, or null for an id that is not one.
 *
 * @param string $id
 * @return array|null
 */
function erp_export_profile($id)
{
    $profiles = erp_export_profiles();

    if (!isset($profiles[$id])) {
        return null;
    }

    $profile = $profiles[$id];
    $profile['id'] = $id;

    return $profile;
}

/**
 * Whether a user may run a profile: a receipts file lists every collection
 * and payment with its till, which is the cash right's (manage_erp_cash), as
 * on the till and receipt screens. Without it the ERP right alone wrote the
 * whole cash book into a file.
 *
 * @param array $profile
 * @param bool  $can_cash  the cash right (erp_can_open_receipt())
 * @return bool
 */
function erp_export_profile_allowed($profile, $can_cash)
{
    return ((string) ($profile['entity'] ?? '') !== 'receipts') || (bool) $can_cash;
}

/**
 * The column headings a profile writes.
 *
 * For a Paraşüt profile these are the headings of its sheet, written in the
 * sheet's head (erp_export_write_xlsx()).
 *
 * @param array $profile
 * @return array
 */
function erp_export_columns($profile)
{
    switch ($profile['id']) {
        case 'csv_accounts':
            // The same headings the import screen maps by itself, so a file
            // exported here can be loaded back.
            return array(lang('Name'), lang('Type'), lang('Taxpayer'), erp_tax_id_label(), lang('Tax Office'), lang('E-mail Address'),
                lang('Phone Number'), lang('Address'), lang('District'), lang('City'), lang('State / Province'), lang('Postal Code'), lang('Country'),
                lang('Currency'), lang('Status'), lang('Notes'), lang('Payment Term (days)'), lang('Reminder threshold (days)'), lang('Remind the customer'), lang('Balance (base currency)'), lang('Account ID'),
                lang('Document language'));

        case 'csv_invoices':
            // A second tax, where the store names one, adds its columns at the
            // end, after the withholding ones.
            $tax2_columns = erp_tax2_enabled()
                ? array(lang(array('string' => '{var:1} rate', 'vars' => erp_tax2_name())), erp_tax2_name(), lang(array('string' => 'Invoice {var:1} total', 'vars' => erp_tax2_name())))
                : array();

            // Outside Turkey no rule of the store is called VAT withholding.
            // The columns stay, for a program that reads them by place.
            $withholding = erp_turkish_features()
                ? array(lang('VAT Withholding Code'), lang('VAT Withholding'), lang('Invoice VAT Withholding'))
                : array(lang('Withholding Code'), lang('Withholding'), lang('Invoice Withholding'));

            return array_merge(array(lang('Invoice Number'), lang('Date'), lang('Due Date'), lang('Direction'), lang('Document Type'), lang('Status'),
                lang('Account'), erp_tax_id_label(), lang('Tax Office'), lang('Country'), lang('Currency'), lang('Exchange Rate'),
                lang('Line No'), lang('Description'), lang('Quantity'), lang('Unit'), lang('Unit Price'), lang('Discount'), erp_tax_label('rate'),
                erp_tax_label('tax'), lang('Line Total'), lang('Invoice Subtotal'), erp_tax_label('invoice_tax'), lang('Invoice Total'),
                lang('Invoice Total (base currency)'), lang('Paid'), lang('Order Number'), lang('Invoice ID')),
                $withholding, $tax2_columns,
                erp_export_names_taxes() ? array(lang('Taxes by name')) : array());

        case 'csv_receipts':
            return array(lang('Date'), lang('Direction'), lang('Account'), erp_tax_id_label(), lang('Till or Bank Account'),
                lang('Payment Method'), lang('Amount'), lang('Currency'), lang('Exchange Rate'), lang('Amount (base currency)'),
                lang('Description'), lang('Receipt ID'), lang('Cancelled receipt ID'), lang('Document number'));

        case 'parasut_contacts':
        case 'parasut_invoices':
            // Paraşüt's own heading row (includes/fn/parasut_sheet.php).
            $layout = pg_parasut_sheet_layout(($profile['id'] === 'parasut_contacts') ? 'contacts' : 'invoices');

            return array_map('trim', $layout['head'][3]['cells']);
    }

    return array();
}

// -- the single formatting point -------------------------------------------------

/**
 * Kurus as the profile writes money.
 *
 * Text with two decimals for CSV; a number for a spreadsheet cell, where the
 * reader's own locale decides how it is shown.
 *
 * @param int   $kurus
 * @param array $profile
 * @return string|float
 */
function erp_export_amount($kurus, $profile)
{
    $value = ((int) $kurus) / 100;

    if ($profile['format'] === 'xlsx') {
        return round($value, 2);
    }

    return number_format($value, 2, $profile['decimal'], '');
}

/**
 * A rate (VAT, discount, exchange) without trailing zeros.
 *
 * @param float|string $rate
 * @param array        $profile
 * @param int          $decimals  Most decimals to keep
 * @return string|float|int
 */
function erp_export_rate($rate, $profile, $decimals = 6)
{
    $rate = round((float) $rate, $decimals);

    if ($profile['format'] === 'xlsx') {
        return ($rate == floor($rate)) ? (int) $rate : $rate;
    }

    $text = rtrim(rtrim(number_format($rate, $decimals, '.', ''), '0'), '.');

    return ($profile['decimal'] === '.') ? $text : str_replace('.', $profile['decimal'], $text);
}

/**
 * A stored Y-m-d date as the profile writes it; the zero date is nothing.
 *
 * @param string $ymd
 * @param array  $profile
 * @return string
 */
function erp_export_date($ymd, $profile)
{
    $ymd = (string) $ymd;

    if (($ymd === '') || (strpos($ymd, '0000-00-00') === 0)) {
        return '';
    }

    $time = strtotime($ymd . ' 00:00:00');

    return ($time === false) ? '' : date($profile['date'], $time);
}

/**
 * A currency code as the target program spells it.
 *
 * @param string $code
 * @param array  $profile
 * @return string
 */
function erp_export_currency($code, $profile)
{
    $code = strtoupper(trim((string) $code));

    if ($code === '') {
        $code = erp_base_currency();
    }

    return isset($profile['currency_map'][$code]) ? $profile['currency_map'][$code] : $code;
}

// -- fetching ---------------------------------------------------------------------

/**
 * The invoice direction a run of a profile writes: the posted one when the
 * profile lists it, else the profile's first direction, else 'sales'. The
 * Paraşüt sales invoice template is filled with sales invoices only; a
 * purchase run wrote suppliers as its customers.
 *
 * @param array|null $profile
 * @param mixed      $posted
 * @return string  sales | purchase
 */
function erp_export_direction($profile, $posted)
{
    $directions = (is_array($profile) && !empty($profile['directions']) && is_array($profile['directions'])) ? $profile['directions'] : array('sales');

    return in_array($posted, $directions, true) ? (string) $posted : (string) reset($directions);
}

/**
 * Whether a posted direction is one the profile cannot write: a profile
 * with directions refuses another one; nothing posted (a disabled
 * selector) and a profile without a direction refuse nothing.
 *
 * @param array|null $profile
 * @param mixed      $posted
 * @return bool
 */
function erp_export_direction_refused($profile, $posted)
{
    if (!is_array($profile) || empty($profile['directions']) || !is_array($profile['directions'])) {
        return false;
    }

    if (!is_string($posted) || ($posted === '')) {
        return false;
    }

    return !in_array($posted, $profile['directions'], true);
}

/**
 * The filters a run is made with, cleaned.
 *
 * @param array      $input    from, to, direction, include_drafts,
 *                             include_passive, not_exported
 * @param array|null $profile  the profile the run writes; its directions
 *                             bound the direction
 * @return array
 */
function erp_export_filters($input, $profile = null)
{
    $date = function ($value) {
        $value = trim((string) $value);
        return (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) ? $value : '';
    };

    return array(
        'from' => $date($input['from'] ?? ''),
        'to' => $date($input['to'] ?? ''),
        'direction' => ($profile === null)
            ? ((($input['direction'] ?? 'sales') === 'purchase') ? 'purchase' : 'sales')
            : erp_export_direction($profile, $input['direction'] ?? ''),
        'include_drafts' => !empty($input['include_drafts']),
        'include_passive' => !empty($input['include_passive']),
        'not_exported' => !empty($input['not_exported']),
    );
}

/**
 * SQL that leaves out records already written by this profile.
 *
 * @param string $entity  account | invoice | receipt
 * @param string $id_column
 * @param array  $profile
 * @return string
 */
function erp_export_not_exported_sql($entity, $id_column, $profile)
{
    return " AND NOT EXISTS (SELECT 1 FROM erp_export_log l
        WHERE l.entity = '" . escape($entity) . "' AND l.doc_id = " . $id_column . " AND l.profile = '" . escape($profile['id']) . "')";
}

/**
 * Which accounts an accounts profile writes, by title. Their rows are read a
 * part at a time (erp_export_load_accounts()).
 *
 * @param array $filters
 * @param array $profile
 * @return array ids
 */
function erp_export_fetch_accounts($filters, $profile)
{
    $where = "1 = 1";

    if (!$filters['include_passive']) {
        $where .= " AND a.status = 'active'";
    }

    if ($filters['not_exported']) {
        $where .= erp_export_not_exported_sql('account', 'a.id', $profile);
    }

    return array_map('intval', (array) db_values("SELECT a.id FROM erp_accounts a WHERE " . $where . " ORDER BY a.title ASC, a.id ASC LIMIT " . (int) ERP_EXPORT_MAX_ROWS));
}

/**
 * The accounts of a part of the file, in the order of $ids.
 *
 * @param array $ids
 * @return array|null null when one of them could not be read
 */
function erp_export_load_accounts($ids)
{
    $accounts = (array) db_items("SELECT * FROM erp_accounts WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")", 'id');

    return erp_export_in_order($ids, $accounts);
}

/**
 * Rows read by id, put in the order of $ids. Pure.
 *
 * @param array $ids
 * @param array $rows id => row, in any order
 * @return array|null null when one of them is missing
 */
function erp_export_in_order($ids, $rows)
{
    $ordered = array();

    foreach ($ids as $id) {
        if (!isset($rows[$id])) {
            return null;
        }

        $ordered[] = $rows[$id];
    }

    return $ordered;
}

/**
 * Which invoices an invoices profile writes, oldest first. Their rows are
 * read a part at a time (erp_export_load_invoices()).
 *
 * Cancelled documents never leave: they are reversed in the ledger and a
 * program that received them would carry a document ours does not. Returns are
 * counted and left out - the spreadsheet templates have no row for them - and
 * the count is handed back so the screen can say so.
 *
 * @param array $filters
 * @param array $profile
 * @return array ['ids' => array, 'returns_skipped' => int]
 */
function erp_export_fetch_invoices($filters, $profile)
{
    $where = "i.direction = '" . escape($filters['direction']) . "' AND i.status <> 'cancelled'";

    $statuses = array('issued', 'partially_paid', 'paid');
    if ($filters['include_drafts']) {
        $statuses[] = 'draft';
    }
    $where .= " AND i.status IN ('" . implode("','", $statuses) . "')";

    if ($filters['from'] !== '') {
        $where .= " AND i.issue_date >= '" . escape($filters['from']) . "'";
    }
    if ($filters['to'] !== '') {
        $where .= " AND i.issue_date <= '" . escape($filters['to']) . "'";
    }

    $returns_skipped = (int) db_value("SELECT COUNT(*) FROM erp_invoices i WHERE " . $where . " AND i.doc_type = 'return'");

    $where .= " AND i.doc_type <> 'return'";

    if ($filters['not_exported']) {
        $where .= erp_export_not_exported_sql('invoice', 'i.id', $profile);
    }

    $ids = array();

    foreach ((array) db_items("SELECT i.id
        FROM erp_invoices i
        WHERE " . $where . "
        ORDER BY i.issue_date ASC, i.id ASC
        LIMIT " . (int) ERP_EXPORT_MAX_ROWS) as $row) {
        $ids[] = (int) $row['id'];
    }

    return array('ids' => $ids, 'returns_skipped' => $returns_skipped);
}

/**
 * The invoices of a list of ids with what their rows are written from: the
 * live card beside the document's copy, the order's number, the lines and
 * what was collected in the base currency.
 *
 * @param array $ids
 * @return array|null  In the order asked for, or null when one was not read
 */
function erp_export_load_invoices($ids)
{
    $list = implode(',', array_map('intval', $ids));
    $invoices = (array) db_items("SELECT i.*, a.title AS live_title, a.tax_number AS live_tax_number, a.tax_office AS live_tax_office,
            a.country_code AS live_country_code, a.is_person, o.order_number
        FROM erp_invoices i
        LEFT JOIN erp_accounts a ON i.account_id = a.id
        LEFT JOIN orders o ON i.order_id = o.id
        WHERE i.id IN (" . $list . ")
        ORDER BY i.issue_date ASC, i.id ASC", 'id');

    if (count($invoices) !== count($ids)) {
        return null;
    }

    foreach ($invoices as $id => $unused) {
        $invoices[$id]['lines'] = array();
        $invoices[$id]['settled_base'] = 0;
    }

    $lines = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id IN (" . $list . ") ORDER BY invoice_id ASC, line_no ASC, id ASC");

    if (erp_db_error() !== '') {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

    $taxes = erp_document_tax_parts($ids);

    foreach ($lines as $line) {
        $line['taxes'] = $taxes[(int) $line['invoice_id']][(int) $line['id']] ?? array();
        $invoices[(int) $line['invoice_id']]['lines'][] = $line;
    }

    // What was collected against a foreign-currency invoice, in the base
    // currency: the figure the accounting side books the receipt at.
    $settled = (array) db_items("SELECT s.invoice_id, SUM(s.amount_base) AS settled_base FROM " . pg_erp_settlements_sql('e.invoice_id IN (' . $list . ')') . " s GROUP BY s.invoice_id");

    if (erp_db_error() !== '') {
        return null;
    }

    foreach ($settled as $row) {
        $invoices[(int) $row['invoice_id']]['settled_base'] = (int) $row['settled_base'];
    }

    return array_values($invoices);
}

/**
 * The file's rows for a list of records, read a part at a time as the writer
 * asks for them, so a long list is never held whole.
 *
 * @param array    $ids
 * @param callable $load    A part's ids to its records, null when not read
 *                          (erp_export_load_invoices() and its likes)
 * @param callable $mapper  The profile's row mapper, given the records
 * @param object   $tally   rows is counted up; failed is set when a part was
 *                          not read, and the rows end there
 * @return Generator
 */
function erp_export_part_rows($ids, $load, $mapper, $tally)
{
    foreach (array_chunk($ids, ERP_EXPORT_READ_AT_ONCE) as $part) {
        $records = $load($part);

        if ($records === null) {
            $tally->failed = true;
            return;
        }

        foreach ($mapper($records) as $row) {
            $tally->rows++;
            yield $row;
        }
    }
}

/**
 * Which collections and payments a receipts profile writes, oldest first.
 * Their rows are read a part at a time (erp_export_load_receipts()).
 *
 * @param array $filters
 * @param array $profile
 * @return array ids
 */
function erp_export_fetch_receipts($filters, $profile)
{
    // A cancelled receipt stays in the file with the movement that took it
    // back, so the file adds up to the till ledgers and a cancel made after
    // the receipt was exported reaches the next file on its own id.
    $where = "(c.doc_type IN ('collection','payment') OR (c.doc_type = 'cancel' AND o.doc_type IN ('collection','payment')))";

    if ($filters['from'] !== '') {
        $where .= " AND c.doc_date >= '" . escape($filters['from']) . "'";
    }
    if ($filters['to'] !== '') {
        $where .= " AND c.doc_date <= '" . escape($filters['to']) . "'";
    }

    if ($filters['not_exported']) {
        $where .= erp_export_not_exported_sql('receipt', 'c.id', $profile);
    }

    return array_map('intval', (array) db_values("SELECT c.id
        FROM erp_cash_transactions c
        LEFT JOIN erp_cash_transactions o ON c.doc_type = 'cancel' AND o.id = c.doc_id
        WHERE " . $where . "
        ORDER BY c.doc_date ASC, c.id ASC
        LIMIT " . (int) ERP_EXPORT_MAX_ROWS));
}

/**
 * The receipts of a part of the file with their account's and till's names,
 * in the order of $ids.
 *
 * @param array $ids
 * @return array|null null when one of them could not be read
 */
function erp_export_load_receipts($ids)
{
    $receipts = (array) db_items("SELECT c.*, " . erp_account_copy_select('erp_cash_transactions', 'c', 'a') . ", t.name AS till_name,
            o.doc_type AS cancelled_doc_type
        FROM erp_cash_transactions c
        LEFT JOIN erp_cash_transactions o ON c.doc_type = 'cancel' AND o.id = c.doc_id
        LEFT JOIN erp_accounts a ON c.account_id = a.id
        LEFT JOIN erp_cash_accounts t ON c.cash_account_id = t.id
        WHERE c.id IN (" . implode(',', array_map('intval', $ids)) . ")", 'id');

    return erp_export_in_order($ids, $receipts);
}

// -- row mappers -----------------------------------------------------------------

/**
 * The words the generic files use for an account's kind, taxpayer and status.
 *
 * Written as the import screen reads them, so the file loads back.
 *
 * @return array
 */
function erp_export_account_words()
{
    return array(
        'kind' => array('customer' => lang('Customer'), 'supplier' => lang('Supplier'), 'both' => lang('Customer and supplier')),
        'person' => array(1 => lang('Person'), 0 => lang('Company')),
        'status' => array('active' => lang('Active'), 'passive' => lang('Passive')),
    );
}

/**
 * Rows for the generic accounts file.
 *
 * @param array $accounts
 * @param array $profile
 * @return array
 */
function erp_export_rows_csv_accounts($accounts, $profile)
{
    $words = erp_export_account_words();
    $rows = array();

    foreach ($accounts as $a) {
        $rows[] = array(
            pg_csv_formula_guard($a['title']),
            isset($words['kind'][$a['kind']]) ? $words['kind'][$a['kind']] : (string) $a['kind'],
            $words['person'][((int) $a['is_person'] === 1) ? 1 : 0],
            pg_csv_formula_guard($a['tax_number']),
            pg_csv_formula_guard($a['tax_office']),
            pg_csv_formula_guard(pg_privacy_shown_address($a['email'])),
            pg_csv_formula_guard($a['phone']),
            pg_csv_formula_guard($a['address']),
            pg_csv_formula_guard($a['district']),
            pg_csv_formula_guard($a['city']),
            pg_csv_formula_guard($a['state'] ?? ''),
            pg_csv_formula_guard($a['postcode']),
            strtoupper((string) $a['country_code']),
            erp_export_currency($a['currency'], $profile),
            isset($words['status'][$a['status']]) ? $words['status'][$a['status']] : (string) $a['status'],
            pg_csv_formula_guard($a['notes']),
            (string) (int) ($a['payment_days'] ?? 0),
            (string) (int) ($a['overdue_notify_days'] ?? 0),
            ((int) ($a['overdue_notify_customer'] ?? 1) === 1) ? lang('Yes') : lang('No'),
            erp_export_amount($a['balance'], $profile),
            (string) (int) $a['id'],
            erp_account_language_known($a['language'] ?? ''),
        );
    }

    return $rows;
}

/**
 * Whether the invoices file has the column of the taxes by name: once a
 * document of the site keeps names, so every other site's file stays as it is.
 *
 * @return bool
 */
function erp_export_names_taxes()
{
    static $names = null;

    if ($names === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

        $names = erp_document_taxes_named();
    }

    return $names;
}

/**
 * Rows for the generic invoices file: one row per line, the header repeated.
 *
 * @param array $invoices  From erp_export_load_invoices()
 * @param array $profile
 * @return array
 */
function erp_export_rows_csv_invoices($invoices, $profile)
{
    $rows = array();
    $direction_words = array('sales' => lang('Sales'), 'purchase' => lang('Purchase'));
    $type_words = array('invoice' => lang('Invoice'), 'proforma' => lang('Proforma'), 'return' => lang('Return'));

    // tax_total holds both taxes of a document. The second one stands in its
    // own columns, so it is taken out of the first one's.
    $tax2 = erp_tax2_enabled();

    foreach ($invoices as $i) {
        $header = erp_export_invoice_party($i);
        $lines = !empty($i['lines']) ? $i['lines'] : array(array('line_no' => 0, 'description' => '', 'quantity' => 0, 'unit_code' => '', 'unit_price' => 0, 'discount_amount' => 0, 'tax_rate' => 0, 'tax_total' => 0, 'line_total' => 0));

        foreach ($lines as $line) {
            $rows[] = array(
                pg_csv_formula_guard($i['full_number']),
                erp_export_date($i['issue_date'], $profile),
                erp_export_date($i['due_date'], $profile),
                isset($direction_words[$i['direction']]) ? $direction_words[$i['direction']] : (string) $i['direction'],
                isset($type_words[$i['doc_type']]) ? $type_words[$i['doc_type']] : (string) $i['doc_type'],
                erp_invoice_status_label($i['status']),
                pg_csv_formula_guard($header['title']),
                pg_csv_formula_guard($header['tax_number']),
                pg_csv_formula_guard($header['tax_office']),
                pg_csv_formula_guard($header['country']),
                erp_export_currency($i['currency'], $profile),
                erp_export_rate($i['exchange_rate'], $profile, ERP_RATE_DECIMALS),
                (string) (int) $line['line_no'],
                pg_csv_formula_guard($line['description']),
                erp_export_rate($line['quantity'], $profile, 4),
                pg_csv_formula_guard($line['unit_code']),
                // Finer than a hundredth as it is: quantity x price is the line.
                erp_decimal_text(erp_price_exact($line, 'unit_price'), array('decimal' => $profile['decimal'], 'thousands' => ''), 2),
                erp_export_amount($line['discount_amount'], $profile),
                erp_export_rate($line['tax_rate'], $profile, 3),
                erp_export_amount((int) $line['tax_total'] - ($tax2 ? (int) ($line['tax2_amount'] ?? 0) : 0), $profile),
                erp_export_amount($line['line_total'], $profile),
                erp_export_amount($i['subtotal'], $profile),
                erp_export_amount((int) $i['tax_total'] - ($tax2 ? (int) ($i['tax2_total'] ?? 0) : 0), $profile),
                erp_export_amount($i['grand_total'], $profile),
                erp_export_amount($i['grand_total_base'], $profile),
                erp_export_amount($i['paid_total'], $profile),
                pg_csv_formula_guard($i['order_number'] ?? ''),
                (string) (int) $i['id'],
                // Added after the columns above, so a file read by position
                // keeps reading them where they were.
                pg_csv_formula_guard($line['withholding_code'] ?? ''),
                erp_export_amount($line['withholding_amount'] ?? 0, $profile),
                erp_export_amount($i['withholding_total'] ?? 0, $profile),
            );

            if ($tax2) {
                $row = array_pop($rows);
                $row[] = erp_export_rate($line['tax2_rate'] ?? 0, $profile, 3);
                $row[] = erp_export_amount($line['tax2_amount'] ?? 0, $profile);
                $row[] = erp_export_amount($i['tax2_total'] ?? 0, $profile);
                $rows[] = $row;
            }

            if (erp_export_names_taxes()) {
                require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_parts_lines.php');

                $rows[count($rows) - 1][] = pg_csv_formula_guard(implode('; ', array_map(function ($tax) use ($profile) {
                    return pg_tax_line_name($tax) . ': ' . number_format($tax['amount'] / 100, 2, $profile['decimal'], '');
                }, $line['taxes'] ?? array())));
            }
        }
    }

    return $rows;
}

/**
 * A receipt's payment method in the words the receipt screen and the
 * accountant pack use; an unknown code is written as it is.
 *
 * @param string $method
 * @return string
 */
function erp_export_payment_method_label($method)
{
    $words = array(
        'cash' => lang('Cash'),
        'transfer' => lang('Bank transfer'),
        'card' => lang('Card'),
        'cheque' => lang('Cheque'),
        'other' => lang('Other'),
    );

    return $words[(string) $method] ?? (string) $method;
}

/**
 * Rows for the generic receipts file.
 *
 * @param array $receipts
 * @param array $profile
 * @return array
 */
function erp_export_rows_csv_receipts($receipts, $profile)
{
    $rows = array();
    $direction_words = array('collection' => lang('Receipt'), 'payment' => lang('Payment'), 'cancel' => lang('Cancellation'));

    foreach ($receipts as $r) {
        // A cancellation takes its receipt's amount back: written negative,
        // the two rows add up to nothing, as they do in the till ledger.
        $cancel = ((string) $r['doc_type'] === 'cancel');
        $sign = $cancel ? -1 : 1;

        $rows[] = array(
            erp_export_date($r['doc_date'], $profile),
            isset($direction_words[$r['doc_type']]) ? $direction_words[$r['doc_type']] : (string) $r['doc_type'],
            pg_csv_formula_guard($r['account_title'] ?? ''),
            pg_csv_formula_guard($r['account_tax_number'] ?? ''),
            pg_csv_formula_guard($r['till_name'] ?? ''),
            erp_export_payment_method_label($r['payment_method']),
            erp_export_amount($sign * (int) $r['amount'], $profile),
            erp_export_currency($r['currency'], $profile),
            erp_export_rate($r['exchange_rate'], $profile, ERP_RATE_DECIMALS),
            erp_export_amount($sign * (int) $r['amount_base'], $profile),
            pg_csv_formula_guard($r['description']),
            (string) (int) $r['id'],
            $cancel ? (string) (int) ($r['doc_id'] ?? 0) : '',
            pg_csv_formula_guard($r['full_number'] ?? ''),
        );
    }

    return $rows;
}

/**
 * Who an invoice was made out to: the copy taken when it was issued, or the
 * live card for documents older than the copy.
 *
 * @param array $invoice
 * @return array title, tax_number, tax_office, country, is_person
 */
function erp_export_invoice_party($invoice)
{
    $snapshot = (trim((string) ($invoice['account_title'] ?? '')) !== '');

    return array(
        'title' => $snapshot ? (string) $invoice['account_title'] : (string) ($invoice['live_title'] ?? ''),
        'tax_number' => $snapshot ? (string) $invoice['account_tax_number'] : (string) ($invoice['live_tax_number'] ?? ''),
        'tax_office' => $snapshot ? (string) $invoice['account_tax_office'] : (string) ($invoice['live_tax_office'] ?? ''),
        'country' => strtoupper($snapshot ? (string) $invoice['account_country_code'] : (string) ($invoice['live_country_code'] ?? '')),
        'is_person' => ((int) ($invoice['is_person'] ?? 1) === 1),
    );
}

/**
 * Rows for Paraşüt's customers and suppliers template.
 *
 * A company is identified by tax office and tax number, a person by the
 * national identity number, and the template keeps them in different
 * columns. The opening balance columns are left empty on purpose: balances
 * here are the sum of movements, and handing the figure over as an opening
 * entry would count it twice on the other side.
 *
 * @param array $accounts
 * @param array $profile
 * @return array
 */
function erp_export_rows_parasut_contacts($accounts, $profile)
{
    $rows = array();

    foreach ($accounts as $a) {
        $person = ((int) $a['is_person'] === 1);
        $address = trim((string) $a['address']);
        if (trim((string) $a['postcode']) !== '') {
            $address = trim($address . ' ' . $a['postcode']);
        }

        $rows[] = array(
            (string) $a['title'],
            '',
            ((string) $a['kind'] === 'supplier') ? 'T' : 'M',
            pg_privacy_shown_address($a['email']),
            '',
            $address,
            (string) $a['district'],
            (string) $a['city'],
            (string) $a['phone'],
            '',
            $person ? '' : (string) $a['tax_office'],
            $person ? '' : (string) $a['tax_number'],
            $person ? (string) $a['tax_number'] : '',
            '', '', '', '',
        );
    }

    return $rows;
}

/**
 * Rows for Paraşüt's sales invoices template.
 *
 * The header columns are written on a document's first line only; the lines
 * that follow carry the goods columns alone, which is how that template
 * reads a multi-line invoice. Unit prices are net: the template adds VAT
 * from the rate, and ours are stored net with the line tax beside them, so
 * nothing is backed out. The exchange rate goes only on a foreign-currency
 * document, and the base-currency figure of what was collected only where
 * that document has been paid against.
 *
 * @param array $invoices  From erp_export_load_invoices()
 * @param array $profile
 * @return array
 */
function erp_export_rows_parasut_invoices($invoices, $profile)
{
    $rows = array();
    $base = erp_base_currency();

    foreach ($invoices as $i) {
        $party = erp_export_invoice_party($i);
        $currency = strtoupper(trim((string) $i['currency']));
        $foreign = (($currency !== '') && ($currency !== $base));

        $kind = 'Fatura';
        if ((string) $i['status'] === 'draft') {
            $kind = 'Taslak';
        } elseif ((string) $i['doc_type'] === 'proforma') {
            $kind = 'Proforma';
        }

        $name = trim((string) $i['full_number']);
        if (trim((string) ($i['order_number'] ?? '')) !== '') {
            $name = trim($name . ' #' . $i['order_number']);
        }

        $header = array(
            $party['title'],
            $name,
            erp_export_date($i['issue_date'], $profile),
            erp_export_currency($currency, $profile),
            $foreign ? erp_export_rate($i['exchange_rate'], $profile, ERP_RATE_DECIMALS) : '',
            erp_export_date($i['due_date'], $profile),
            ($foreign && ((int) $i['settled_base'] > 0)) ? erp_export_amount($i['settled_base'], $profile) : '',
            $kind,
            (string) $i['series'],
            ((int) $i['number'] > 0) ? (int) $i['number'] : '',
            '',
        );
        $blank_header = array_fill(0, count($header), '');

        $lines = !empty($i['lines']) ? $i['lines'] : array();
        if (empty($lines)) {
            // A document without lines still has to appear, or the run would
            // silently drop it; one line naming the document carries the total.
            $lines[] = array('description' => $name, 'quantity' => 1, 'unit_price' => (int) $i['subtotal'], 'discount_amount' => (int) $i['discount_total'], 'tax_rate' => 0);
        }

        $first = true;
        foreach ($lines as $line) {
            // The sheet has no line total: Paraşüt multiplies the two.
            $line = erp_line_at_its_price($line);
            $goods = array(
                erp_line_sent_text($line),
                '',
                '',
                erp_export_rate($line['quantity'], $profile, 4),
                erp_export_amount($line['unit_price'], $profile),
                ((int) $line['discount_amount'] > 0) ? erp_export_amount($line['discount_amount'], $profile) : '',
                erp_export_rate($line['tax_rate'], $profile, 3),
                '',
                '',
            );

            $rows[] = array_merge($first ? $header : $blank_header, $goods);
            $first = false;
        }
    }

    return $rows;
}

/**
 * What the screen says when a run reached ERP_EXPORT_MAX_ROWS: the records
 * past the limit are not in the file. Without it a large book came out cut
 * at 20,000 records with nothing said, and a run without "only records not
 * yet exported" never reached the rest.
 *
 * @param int $count  records the run fetched
 * @return string  the warning, or '' below the limit
 */
function erp_export_limit_warning($count)
{
    if ((int) $count < (int) ERP_EXPORT_MAX_ROWS) {
        return '';
    }

    return lang(array(
        'string' => 'The file holds the first {var:1} records only. Record this run and export again with "Only records not yet exported in this format", or choose a shorter date range, to get the rest.',
        'vars' => pg_format_number((int) ERP_EXPORT_MAX_ROWS, 0),
    ));
}

/**
 * Run a profile over its records.
 *
 * @param array $profile
 * @param array $filters
 * @return array ['columns' => array, 'rows' => iterable (read once, by erp_export_write()),
 *                'tally' => object (rows, failed; whole only after the write),
 *                'ids' => array (record ids for the log), 'entity' => string,
 *                'returns_skipped' => int, 'warnings' => array]
 */
function erp_export_build($profile, $filters)
{
    $warnings = array();
    $returns_skipped = 0;
    $ids = array();
    $tally = (object) array('rows' => 0, 'failed' => false);
    $mapper = 'erp_export_rows_' . $profile['id'];

    switch ($profile['entity']) {
        case 'accounts':
            $ids = erp_export_fetch_accounts($filters, $profile);
            $load = 'erp_export_load_accounts';
            $entity = 'account';
            break;

        case 'receipts':
            $ids = erp_export_fetch_receipts($filters, $profile);
            $load = 'erp_export_load_receipts';
            $entity = 'receipt';
            break;

        default:
            $fetched = erp_export_fetch_invoices($filters, $profile);
            $ids = $fetched['ids'];
            $returns_skipped = (int) $fetched['returns_skipped'];
            $load = 'erp_export_load_invoices';
            $entity = 'invoice';
            break;
    }

    $rows = erp_export_part_rows($ids, $load, function ($part) use ($mapper, $profile) {
        return $mapper($part, $profile);
    }, $tally);

    // The Paraşüt templates know four currencies and spell the lira TRL. A
    // store whose base is something else still gets its file; the operator
    // is told the codes may need a hand on the other side.
    if (($profile['group'] === 'parasut') && !isset($profile['currency_map'][erp_base_currency()])) {
        $warnings[] = lang(array('string' => 'The base currency {var:1} is not one this template lists; check the currency column after uploading.', 'vars' => erp_base_currency()));
    }

    if (($limit_warning = erp_export_limit_warning(count($ids))) !== '') {
        $warnings[] = $limit_warning;
    }

    if ($returns_skipped > 0) {
        $warnings[] = lang(array('string' => '{var:1} return document(s) were not exported; this format has no row for them.', 'vars' => $returns_skipped));
    }

    return array(
        'columns' => erp_export_columns($profile),
        'rows' => $rows,
        'tally' => $tally,
        'ids' => $ids,
        'entity' => $entity,
        'returns_skipped' => $returns_skipped,
        'warnings' => $warnings,
    );
}

// -- writers -------------------------------------------------------------------

/**
 * One CSV line as a spreadsheet and erp_import_read() read it: a quote inside
 * a cell is doubled, also after a backslash, which is a letter like any
 * other. NUL is the escape no text holds; '' is taken from PHP 7.4 on only.
 *
 * @param resource $handle
 * @param array    $row
 * @param string   $delimiter
 */
function erp_export_csv_put($handle, $row, $delimiter)
{
    fputcsv($handle, array_map('strval', $row), $delimiter, '"', "\0");
}

/**
 * A CSV file: UTF-8 with a byte order mark, semicolons, the heading row first.
 *
 * @param array  $columns
 * @param iterable $rows
 * @param string $path
 * @return bool
 */
function erp_export_write_csv($columns, $rows, $path)
{
    $handle = @fopen($path, 'w');

    if ($handle === false) {
        return false;
    }

    // Each line is made in memory and its bytes counted into the file: the
    // caller marks the records as exported, so a file the disk cut off must
    // not pass for a whole one.
    $line = fopen('php://memory', 'w+');
    $delimiter = erp_csv_delimiter();
    $written = pg_stream_write_all($handle, "\xEF\xBB\xBF");
    $write = function ($row) use ($handle, $line, $delimiter) {
        ftruncate($line, 0);
        rewind($line);
        erp_export_csv_put($line, $row, $delimiter);
        rewind($line);

        return pg_stream_write_all($handle, (string) stream_get_contents($line));
    };

    $written = $written && $write($columns);

    if ($written) {
        foreach ($rows as $row) {
            if (!$write($row)) {
                $written = false;
                break;
            }
        }
    }

    fclose($line);

    return @fclose($handle) && $written;
}

/**
 * The column letters of a zero-based index: 0 => A, 26 => AA
 * (pg_xlsx_column_letter()).
 *
 * @param int $index
 * @return string
 */
function erp_export_column_letter($index)
{
    return pg_xlsx_column_letter($index);
}

/**
 * One value as XML text (pg_xlsx_xml()).
 *
 * @param string $value
 * @return string
 */
function erp_export_xml($value)
{
    return pg_xlsx_xml($value);
}

/**
 * A spreadsheet: the profile's Paraşüt sheet - its help note, headings and
 * column widths, kept as data in includes/fn/parasut_sheet.php - with our
 * rows from its first data row, or a plain sheet with a heading row for a
 * profile without one.
 *
 * @param array  $profile
 * @param array  $columns
 * @param array  $rows
 * @param string $path  Where to write the .xlsx
 * @return bool
 */
function erp_export_write_xlsx($profile, $columns, $rows, $path)
{
    if (!empty($profile['sheet'])) {
        $layout = pg_parasut_sheet_layout((string) $profile['sheet']);
        $layout['first_row'] = max(1, (int) $profile['first_row']);

        return pg_xlsx_write_layout($layout, $rows, $path);
    }

    return erp_export_write_plain_xlsx($columns, $rows, $path, $profile['label']);
}

/**
 * A one-sheet workbook from nothing: heading row in bold, data underneath
 * (pg_xlsx_write_plain(), shared with the workflow table download).
 *
 * @param array  $columns
 * @param array  $rows
 * @param string $path
 * @param string $sheet_title
 * @return bool
 */
function erp_export_write_plain_xlsx($columns, $rows, $path, $sheet_title)
{
    return pg_xlsx_write_plain($columns, $rows, $path, $sheet_title);
}

/**
 * Write a built export to a file in the profile's format.
 *
 * @param array  $profile
 * @param array  $built  From erp_export_build()
 * @param string $path
 * @return bool
 */
function erp_export_write($profile, $built, $path)
{
    if ($profile['format'] === 'xlsx') {
        $written = erp_export_write_xlsx($profile, $built['columns'], $built['rows'], $path);
    } else {
        $written = erp_export_write_csv($built['columns'], $built['rows'], $path);
    }

    // The rows of a long period are read while the file is written: a part
    // that was not read must not pass for a whole file.
    return $written && !$built['tally']->failed;
}

/**
 * The file name a run is downloaded as. ASCII only: a header cannot carry
 * the Turkish letters and a receiver must not have to guess.
 *
 * @param array  $profile
 * @param string $stamp  Y-m-d or similar
 * @return string
 */
function erp_export_file_name($profile, $stamp)
{
    $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $profile['file'] . '_' . $stamp);

    return trim($name, '_') . '.' . $profile['format'];
}

/**
 * The media type of a format.
 *
 * @param string $format
 * @return string
 */
function erp_export_mime($format)
{
    return ($format === 'xlsx')
        ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        : 'text/csv; charset=utf-8';
}

// -- the export log ----------------------------------------------------------------

/**
 * Record that these records went out in this run.
 *
 * @param string $entity  account | invoice | receipt
 * @param array  $ids
 * @param array  $profile
 * @param string $run_token  32 hex characters
 * @param int    $user_id
 * @return bool
 */
function erp_export_log_run($entity, $ids, $profile, $run_token, $user_id)
{
    if (empty($ids) || (preg_match('/^[a-f0-9]{32}$/', (string) $run_token) !== 1)) {
        return false;
    }

    $now = time();
    $values = array();

    foreach ($ids as $id) {
        $values[] = "('" . escape($entity) . "', '" . (int) $id . "', '" . escape($profile['id']) . "', '" . $run_token . "', '" . (int) $user_id . "', '" . $now . "')";
    }

    $ok = true;

    foreach (array_chunk($values, 500) as $chunk) {
        if (erp_query("INSERT INTO erp_export_log (entity, doc_id, profile, run_token, created_by, created_at) VALUES " . implode(', ', $chunk)) === false) {
            $ok = false;
        }
    }

    return $ok;
}

/**
 * The last runs, one row each.
 *
 * @param int $limit
 * @return array  run_token, entity, profile, rows, created_by, created_at
 */
function erp_export_recent_runs($limit = 20)
{
    return (array) db_items("SELECT run_token, MAX(entity) AS entity, MAX(profile) AS profile, COUNT(*) AS rows_written,
            MAX(created_by) AS created_by, MIN(created_at) AS created_at
        FROM erp_export_log
        GROUP BY run_token
        ORDER BY MIN(created_at) DESC, run_token DESC
        LIMIT " . (int) $limit);
}

/**
 * A fresh run token.
 *
 * @return string
 */
function erp_export_new_token()
{
    return bin2hex(random_bytes(16));
}

/**
 * Where a finished file waits to be downloaded.
 *
 * data/temp is denied to the web server and is where the rest of the panel
 * stages files.
 *
 * @param string $token
 * @param string $format
 * @return string  '' for a token that is not one of ours or a folder that cannot be written
 */
function erp_export_temp_path($token, $format)
{
    if ((preg_match('/^[a-f0-9]{32}$/', (string) $token) !== 1) || !in_array($format, array('csv', 'xlsx'), true)) {
        return '';
    }

    $directory = PG_FUNCTIONS_DIR . '/data/temp';

    if (!is_dir($directory)) {
        @mkdir($directory, 0755, true);
    }

    // pg_dir_writable(), not is_writable(): Windows folders (see there)
    if (!pg_dir_writable($directory)) {
        return '';
    }

    return $directory . '/erp_export_' . $token . '.' . $format;
}

/**
 * Remove finished files nobody downloaded.
 *
 * @param int $max_age  Seconds
 * @return int
 */
function erp_export_sweep($max_age = 86400)
{
    $directory = PG_FUNCTIONS_DIR . '/data/temp';
    $removed = 0;

    foreach (pg_glob_brace($directory . '/erp_export_*.{csv,xlsx}') as $file) {
        if (is_file($file) && ((time() - (int) @filemtime($file)) > $max_age) && @unlink($file)) {
            $removed++;
        }
    }

    return $removed;
}
