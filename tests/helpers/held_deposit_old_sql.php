<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The deposits an account holds as one SQL expression, the way they were asked
 * for before they were read once (includes/erp/held_deposit.php): slow, and
 * the measure the reading of today has to agree with to the minor unit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
	exit;
}

function old_held_squared_sql($alias, $as_of = '')
{
    $by = function ($row) use ($as_of) {
        return ($as_of !== '') ? ' AND ' . $row . ".doc_date <= '" . escape($as_of) . "'" : '';
    };
    $square = function ($row) use ($alias, $by) {
        return "SELECT 1 FROM erp_account_transactions " . $row . " INNER JOIN erp_account_transactions " . $row . "k ON " . $row . "k.id = " . $row . ".doc_id AND " . $row . "k.currency = " . $alias . ".currency
                    WHERE " . $row . ".account_id = " . $alias . ".account_id AND " . $row . ".kind = 'fx_diff' AND " . $row . ".doc_type IN ('fx_square', 'fx_square_held') AND " . $row . ".id > " . $alias . ".id" . $by($row);
    };
    $undone = function ($row, $more = '') use ($by) {
        return "EXISTS (SELECT 1 FROM erp_account_transactions " . $row . "c WHERE " . $row . "c.kind = 'fx_diff' AND " . $row . "c.doc_type = 'cancel' AND " . $row . "c.doc_id = " . $row . ".id" . $by($row . 'c') . $more . ")";
    };

    return "EXISTS (" . $square('hq') . " AND NOT " . $undone('hq') . "
                    AND NOT EXISTS (" . $square('hj') . " AND hj.id < hq.id AND " . $undone('hj', ' AND hjc.id > hq.id') . "))";
}

function old_held_base_sql($alias, $as_of = '')
{
    $day = ($as_of !== '') ? " AND %s.doc_date <= '" . escape($as_of) . "'" : '';
    $counted = function ($column) use ($alias, $as_of, $day) {
        return "COALESCE((SELECT SUM(hb." . $column . ") FROM erp_cash_transactions hg
                INNER JOIN erp_account_transactions hb ON hb.doc_type = hg.doc_type AND hb.doc_id = hg.id
                WHERE hg.account_id = " . $alias . ".account_id AND " . erp_held_deposit_tie_sql('hg') . " = " . $alias . ".doc_id" . str_replace('%s', 'hb', $day) . "
                  AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions hc
                      WHERE hc.doc_type = 'cancel' AND hc.doc_id = hg.id" . str_replace('%s', 'hc', $day) . ")
                  AND " . old_held_squared_sql('hb', $as_of) . "), 0)";
    };
    $plain = $alias . ".amount_base - " . erp_held_deposit_free_sql($alias, $as_of, 'amount_base');
    $unit = pg_currency_minor_step(erp_base_currency());

    return "IF(" . $alias . ".held_deposit = 1 AND " . $alias . ".currency <> '" . escape(erp_base_currency()) . "' AND " . $counted('amount') . " > 0,
            ROUND(" . $alias . ".amount_base * 1.0 * (" . $alias . ".amount - " . erp_held_deposit_free_sql($alias, $as_of) . " - " . $counted('amount') . ") / " . $alias . ".amount / " . $unit . ") * " . $unit . " + " . $counted('amount_base') . ",
            " . $plain . ")";
}

function old_held_position_sql($account_id, $currency = '', $as_of = '')
{
    if (!erp_held_deposit_ready()) {
        return '0';
    }

    $worth = ($currency === '') ? old_held_base_sql('hp', $as_of) : 'hp.amount - ' . erp_held_deposit_free_sql('hp', $as_of);

    return "(SELECT COALESCE(SUM(IF(hp.direction = 'debit', 1, -1) * (" . $worth . ")), 0)
        FROM erp_account_transactions hp
        WHERE hp.account_id = " . $account_id . " AND hp.held_deposit > 0"
            . (($currency !== '') ? " AND hp.currency = '" . escape($currency) . "'" : '')
            . (($as_of !== '') ? " AND hp.doc_date <= '" . escape($as_of) . "'" : '') . ")";
}

function old_held_given_sql($alias, $as_of = '')
{
    $day = ($as_of !== '') ? " AND %s.doc_date <= '" . escape($as_of) . "'" : '';

    return "COALESCE((SELECT SUM(hg.amount) FROM erp_cash_transactions hg
                WHERE hg.account_id = " . $alias . ".account_id AND " . erp_held_deposit_tie_sql('hg') . " = " . $alias . ".doc_id" . str_replace('%s', 'hg', $day) . "
                  AND NOT EXISTS (SELECT 1 FROM erp_cash_transactions hc
                      WHERE hc.doc_type = 'cancel' AND hc.doc_id = hg.id" . str_replace('%s', 'hc', $day) . ")), 0)";
}
