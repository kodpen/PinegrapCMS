<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the name and tax number a receipt, a payment, a cheque and a note
 * were written to.
 *
 * The row keeps its own copy, as an invoice does, so an account that is
 * renamed leaves last year's paper as it was. A row whose copy is empty reads
 * the account. The name and the tax number always come from one source: a copy
 * with a name and no tax number is whole.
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
 * Whether the table has the columns of the copy yet.
 *
 * @param string $table  erp_cash_transactions | erp_cheques
 * @return bool
 */
function erp_account_copy_ready($table)
{
    return function_exists('waf_table_has_column') && waf_table_has_column($table, 'account_title')
        && waf_table_has_column($table, 'account_tax_number');
}

/**
 * The copy a new row keeps: the account's name and tax number as they are.
 *
 * @param string $table
 * @param int    $account_id
 * @return array  column => value; empty when the row names no account, the
 *                account has no name, or the columns are not there yet
 */
function erp_account_copy($table, $account_id)
{
    if (((int) $account_id <= 0) || !erp_account_copy_ready($table)) {
        return array();
    }

    $account = db_item("SELECT title, tax_number FROM erp_accounts WHERE id = '" . (int) $account_id . "' LIMIT 1");
    $title = is_array($account) ? trim((string) $account['title']) : '';

    if ($title === '') {
        return array();
    }

    return array(
        'account_title' => mb_substr($title, 0, 255),
        'account_tax_number' => mb_substr(trim((string) $account['tax_number']), 0, 32),
    );
}

/**
 * The copy a row holds, for the row that takes it back (a cancellation, a
 * bounced cheque). An empty copy is handed on empty, so both rows go on
 * reading the account.
 *
 * @param string $table
 * @param int    $id
 * @return array  column => value; empty when the row holds none
 */
function erp_account_copy_held($table, $id)
{
    if (!erp_account_copy_ready($table)) {
        return array();
    }

    $row = db_item("SELECT account_title, account_tax_number FROM " . $table . " WHERE id = '" . (int) $id . "' LIMIT 1");

    if (!is_array($row) || (trim((string) $row['account_title']) === '')) {
        return array();
    }

    return array('account_title' => (string) $row['account_title'], 'account_tax_number' => (string) $row['account_tax_number']);
}

/**
 * The columns account_title and account_tax_number of a read: the row's own
 * copy, or the account's while the copy is empty. Written after the row's
 * star, whose columns of the same names they take the place of.
 *
 * @param string $table
 * @param string $row      The row's alias
 * @param string $account  The alias of its account, joined by the caller
 * @return string
 */
function erp_account_copy_select($table, $row, $account)
{
    if (!erp_account_copy_ready($table)) {
        return $account . ".title AS account_title, " . $account . ".tax_number AS account_tax_number";
    }

    $kept = "CASE WHEN TRIM(" . $row . ".account_title) <> '' THEN " . $row . ".";

    return $kept . "account_title ELSE " . $account . ".title END AS account_title, "
        . $kept . "account_tax_number ELSE " . $account . ".tax_number END AS account_tax_number";
}

/**
 * The name columns a search looks in: the account's present name and the one
 * the row was written to, so a renamed account is found by both.
 *
 * @param string $table
 * @param string $row
 * @param string $account
 * @return string[]
 */
function erp_account_copy_search_columns($table, $row, $account)
{
    return erp_account_copy_ready($table) ? array($account . '.title', $row . '.account_title') : array($account . '.title');
}
