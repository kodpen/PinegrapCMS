<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What stands on an ERP invoice and on a receipt: the one reader of
 * erp_settlements.
 *
 * An allocation of a closed period is never rewritten. What was taken back or
 * added later is a row of its own with the same invoice and the same movement,
 * dated the first day that was open, its amount below or above 0
 * (erp_settlement_write(), includes/erp/settlement.php). So one row says
 * nothing alone: the rows of a pair together are what stands, and the rows up
 * to a day are what stood on it. Every query that asks takes its SQL here.
 *
 * Here and not under includes/erp/, as the shop's own screens ask too. The
 * conditions handed in name the rows as e.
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
 * Whether money can be put on a line of an account's opening balance: a row
 * then names the line's ledger entry in opening_txn_id and has no invoice.
 *
 * @return bool false until the software update has run
 */
function pg_erp_settled_takes_openings()
{
    return function_exists('pg_schema_has') && pg_schema_has('erp_settlements', 'opening_txn_id');
}

/**
 * What stands, as a scalar subquery. Pure.
 *
 * @param string $where  over e: "e.invoice_id = i.id"
 * @param string $as_of  Y-m-d, only what stood on that day; '' for now
 * @param string $column amount, or amount_base in the home currency
 * @return string
 */
function pg_erp_settled_sql($where, $as_of = '', $column = 'amount')
{
    return "(SELECT COALESCE(SUM(e." . (($column === 'amount_base') ? 'amount_base' : 'amount') . "), 0) FROM erp_settlements e WHERE " . $where
        . ((preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $as_of) === 1) ? " AND e.doc_date <= '" . $as_of . "'" : '') . ")";
}

/**
 * The allocations that stand, one row for each invoice and movement, as a
 * derived table: id, doc_date and created_at of the allocation itself,
 * opening_txn_id where it is on an opening line and on no invoice, amount and
 * amount_base what is left of it, last_date the latest day something was
 * put on it. One taken back whole is not among them. The condition belongs in
 * here, not on the outer query, or every allocation is read.
 *
 * @param string $where over e: "e.invoice_id = '5'"
 * @param bool   $undone also those of which nothing is left
 * @return string
 */
function pg_erp_settlements_sql($where, $undone = false)
{
    $openings = pg_erp_settled_takes_openings();

    return "(SELECT MIN(e.id) AS id, e.invoice_id, " . ($openings ? 'e.opening_txn_id' : '0 AS opening_txn_id') . ", e.account_txn_id, MIN(e.doc_date) AS doc_date, MIN(e.created_at) AS created_at,
            MAX(CASE WHEN e.amount > 0 THEN e.doc_date END) AS last_date,
            SUM(e.amount) AS amount, SUM(e.amount_base) AS amount_base
        FROM erp_settlements e
        WHERE " . $where . "
        GROUP BY e.invoice_id, e.account_txn_id" . ($openings ? ', e.opening_txn_id' : '') . ($undone ? '' : "
        HAVING SUM(e.amount) <> 0") . ")";
}

/**
 * The buyer's own money on the ERP invoice of an exchange order, in minor
 * units of the order's currency. A receipt of the first order moved there
 * pays the return's part, by the rule erp_order_exchange_moved() applies, and
 * never more than that part: what stands beyond it is the buyer's. Pure.
 *
 * @param string $table the exchange order's table name or alias in the query
 * @param string $only  a further condition over e, '' for all of it
 * @return string a scalar subquery
 */
function pg_erp_settled_exchange_sql($table = 'orders', $only = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');

    // The first order may stand on an invoice with others; the exchange order
    // has one of its own.
    $moved = "(et.created_at < " . $table . ".order_date) OR ((ec.order_id > 0) AND (ec.order_id = " . $table . ".follows_order_id))
            OR EXISTS (SELECT 1 FROM erp_settlements ef INNER JOIN erp_invoices fi ON fi.id = ef.invoice_id
                WHERE (ef.account_txn_id = e.account_txn_id) AND " . erp_invoice_of_order_sql('fi', $table . '.follows_order_id') . ")";

    return "(SELECT COALESCE(GREATEST(SUM(CASE WHEN " . $moved . " THEN 0 ELSE e.amount END),
            SUM(e.amount) - CAST(" . $table . ".return_paid AS SIGNED), 0), 0)
        FROM erp_settlements e
        INNER JOIN erp_invoices ei ON (ei.id = e.invoice_id) AND (ei.doc_type = 'invoice') AND (ei.status <> 'cancelled')
        INNER JOIN erp_account_transactions et ON (et.id = e.account_txn_id) AND (et.doc_type = 'collection')
        LEFT JOIN erp_cash_transactions ec ON ec.id = et.doc_id
        WHERE (" . erp_invoice_one_order_sql('ei') . " = " . $table . ".id) AND (" . $table . ".follows_kind = 'exchange')" . (($only === '') ? '' : ' AND ' . $only) . ")";
}

/**
 * The days money was put on invoices (amount above 0) and taken off them
 * (below 0), as a derived table: id, invoice_id, opening_txn_id,
 * account_txn_id, doc_date, amount, amount_base, created_at.
 * For a reader that weighs each day by itself.
 *
 * @param string $where over e
 * @return string
 */
function pg_erp_settlement_days_sql($where)
{
    return "(SELECT e.id, e.invoice_id, " . (pg_erp_settled_takes_openings() ? 'e.opening_txn_id' : '0 AS opening_txn_id') . ", e.account_txn_id, e.doc_date, e.amount, e.amount_base, e.created_at FROM erp_settlements e WHERE " . $where . ")";
}

/**
 * Whether something was put on an invoice or taken off it after a day. Pure.
 *
 * @param string $invoice the invoice's id in the query: 'i.id'
 * @param string $after   conditions over e.doc_date, each a day in SQL
 * @return string
 */
function pg_erp_settled_after_sql($invoice, ...$after)
{
    return "EXISTS (SELECT 1 FROM erp_settlements e WHERE e.invoice_id = " . $invoice . " AND e.doc_date > " . implode(' AND e.doc_date > ', $after) . ")";
}

/**
 * The condition that names the allocations of one receipt by its till row. Pure.
 *
 * @param string $cash_id erp_cash_transactions.id in the query: 'c.id'
 * @return string over e
 */
function pg_erp_settled_receipt_sql($cash_id)
{
    return "e.account_txn_id IN (SELECT et.id FROM erp_account_transactions et WHERE et.doc_type = 'collection' AND et.doc_id = " . $cash_id . ")";
}

/**
 * The allocations of the given ids with what is left of each. Pure.
 *
 * @param int[] $ids erp_settlements.id of the allocations themselves
 * @return string as pg_erp_settlements_sql()
 */
function pg_erp_settlements_by_id_sql(array $ids)
{
    $pair = pg_erp_settled_takes_openings() ? array('e.invoice_id, e.opening_txn_id', 'a.invoice_id, a.opening_txn_id') : array('e.invoice_id', 'a.invoice_id');

    return pg_erp_settlements_sql("(" . $pair[0] . ", e.account_txn_id) IN (SELECT " . $pair[1] . ", a.account_txn_id FROM erp_settlements a
            WHERE a.id IN (" . implode(',', array_map('intval', $ids ?: array(0))) . "))");
}

/**
 * When the allocation a row e belongs to was made: what changed on it since
 * was written later. Pure.
 *
 * @return string a scalar subquery, unix time
 */
function pg_erp_settled_since_sql()
{
    return "(SELECT MIN(f.created_at) FROM erp_settlements f WHERE f.invoice_id = e.invoice_id AND f.account_txn_id = e.account_txn_id)";
}
