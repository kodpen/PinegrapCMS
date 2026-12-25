<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the number of a receipt and of a payment.
 *
 * Money received from an account and money given to one take a number from
 * the document series (erp_next_number()), each kind from a series of its
 * own, inside the transaction that writes the movement. A transfer, an
 * expense's payment, a reversal and the row that sends a bounced cheque back
 * are movements of a till and no documents of the store's, so they take none. A receipt written before the columns
 * were there has no number and is named by its id.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Whether the tills' movements have the columns of a number yet.
 *
 * @return bool
 */
function erp_receipt_numbers_ready()
{
    return function_exists('waf_table_has_column') && waf_table_has_column('erp_cash_transactions', 'series')
        && waf_table_has_column('erp_cash_transactions', 'issue_year')
        && waf_table_has_column('erp_cash_transactions', 'full_number');
}

/**
 * The series receipts or payments are numbered in: config.php may name one
 * (ERP_RECEIPT_SERIES, ERP_PAYMENT_SERIES); otherwise the invoice series with
 * an R after it for money received and a G for money given.
 *
 * An invoice series stored before its length was bounded may fill the whole
 * column. It is cut to leave room for the letter: money that comes in is
 * recorded whatever the series is called.
 *
 * @param string      $doc_kind        collection | payment
 * @param string|null $invoice_series  the invoice series to work it out for;
 *                                     null for the one that is set
 * @return string
 */
function erp_receipt_series($doc_kind, $invoice_series = null)
{
    $constant = ((string) $doc_kind === 'payment') ? 'ERP_PAYMENT_SERIES' : 'ERP_RECEIPT_SERIES';

    if (defined($constant) && (trim((string) constant($constant)) !== '')) {
        return trim((string) constant($constant));
    }

    return substr(erp_invoice_series('sales', $invoice_series), 0, 9) . (((string) $doc_kind === 'payment') ? 'G' : 'R');
}

/**
 * Read the settings a number is built from before the transaction starts:
 * its first plain read fixes what the later ones see, and has to come after
 * the locks (erp_post_receipt()). They are kept for the request.
 *
 * @param string $date  Y-m-d, the receipt's
 */
function erp_receipt_number_prepare($date)
{
    if (erp_receipt_numbers_ready()) {
        erp_number_years(erp_number_style(), $date);
    }
}

/**
 * Lock the counter a receipt of this date will take its number from. For a
 * step that locks the account itself before it calls erp_post_receipt(): the
 * series comes before the account (erp_lock_rows()).
 *
 * @param string $doc_kind  collection | payment
 * @param string $date      Y-m-d, the receipt's
 * @return bool  false with the reason in erp_db_error()
 */
function erp_receipt_series_lock($doc_kind, $date)
{
    if (!erp_receipt_numbers_ready()) {
        return true;
    }

    $locked = erp_series_row_lock(erp_receipt_series($doc_kind), $doc_kind, erp_number_years(erp_number_style(), $date)['row']);

    if ($locked['row'] === null) {
        erp_lock_refused($locked['error']);

        return false;
    }

    return true;
}

/**
 * Take the number of a receipt or a payment, inside the transaction that
 * writes it.
 *
 * @param string $doc_kind  collection | payment
 * @param string $date      Y-m-d, the receipt's
 * @return array|false  column => value; empty while the columns are not there;
 *                      false with the reason in erp_db_error()
 */
function erp_receipt_number_take($doc_kind, $date)
{
    if (!erp_receipt_numbers_ready()) {
        return array();
    }

    $series = erp_receipt_series($doc_kind);
    $numbered = erp_next_number($series, $doc_kind, $date);

    if (!$numbered['success']) {
        erp_lock_refused((string) $numbered['error']);

        return false;
    }

    return array('series' => $series, 'issue_year' => (int) $numbered['year'], 'full_number' => (string) $numbered['full']);
}

/**
 * What a receipt is called: its number, or "#12" for one without.
 *
 * @param array $receipt  erp_cash_transactions row: id, full_number
 * @return string
 */
function erp_receipt_name(array $receipt)
{
    $number = trim((string) ($receipt['full_number'] ?? ''));

    return ($number !== '') ? $number : ('#' . (int) ($receipt['id'] ?? 0));
}

/**
 * A receipt's line in a list: its number before what was written with it.
 * Pure.
 *
 * @param string $number       '' for a receipt without one
 * @param string $description
 * @return string  '' when it has neither
 */
function erp_receipt_line_text($number, $description)
{
    return implode(' · ', array_filter(array(trim((string) $number), trim((string) $description)), 'strlen'));
}

/**
 * The full_number of a read that names its columns, empty while the column is
 * not there.
 *
 * @param string $alias  of erp_cash_transactions
 * @return string
 */
function erp_receipt_number_select($alias)
{
    return erp_receipt_numbers_ready() ? $alias . '.full_number' : "''";
}

/**
 * The numbers of an account's receipts and payments.
 *
 * @param int $account_id
 * @return array  erp_cash_transactions id => full_number
 */
function erp_receipt_numbers_of_account($account_id)
{
    $numbers = array();

    if (!erp_receipt_numbers_ready()) {
        return $numbers;
    }

    foreach ((array) db_items("SELECT id, full_number FROM erp_cash_transactions
        WHERE account_id = '" . (int) $account_id . "' AND full_number <> ''") as $receipt) {
        $numbers[(int) $receipt['id']] = (string) $receipt['full_number'];
    }

    return $numbers;
}

/**
 * The statement's rows with the number of each receipt and payment, on the
 * row as full_number and before its description: "PGFR2026000000012 · Rent".
 * One written without a description is named by its kind and number. Pure.
 *
 * @param array $rows     erp_account_transactions rows
 * @param array $numbers  erp_receipt_numbers_of_account()
 * @return array
 */
function erp_statement_receipt_numbers(array $rows, array $numbers)
{
    $words = array('payment' => lang('Payment'), 'collection' => lang('Receipt'));

    foreach ($rows as $index => $row) {
        $word = $words[(string) $row['doc_type']] ?? '';
        $number = ($word !== '') ? (string) ($numbers[(int) $row['doc_id']] ?? '') : '';

        if ($number === '') {
            continue;
        }

        $rows[$index]['full_number'] = $number;
        $rows[$index]['description'] = (trim((string) $row['description']) === '')
            ? ($word . ' ' . $number) : erp_receipt_line_text($number, $row['description']);
    }

    return $rows;
}
