<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cost of stock in a query. The average, the last cost and a move's unit
 * cost are kept in two columns: hundredths, and millionths where the cost is
 * finer than a hundredth (erp_price_pair(), includes/erp/money.php). A caller
 * that has the ERP loaded reads both columns (pg_stock_cost_columns()) and
 * asks erp_price_exact() for the cost; one that has not, or that compares and
 * sorts in the query, takes the cost from pg_stock_cost_sql(), its twin.
 * Nobody reads one of the two columns alone.
 *
 * Loaded by its callers.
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
 * The table a cost column is in.
 *
 * @param string $column avg_cost, last_cost or unit_cost
 * @return string
 */
function pg_stock_cost_table($column)
{
    return ($column === 'unit_cost') ? 'erp_stock_moves' : 'erp_product_costs';
}

/**
 * Whether the site keeps a cost finer than a hundredth: not before its update
 * has added the columns.
 *
 * @param string $column avg_cost, last_cost or unit_cost
 * @return bool
 */
function pg_stock_cost_fine($column = 'avg_cost')
{
    return pg_schema_has(pg_stock_cost_table($column), $column . '_fine');
}

/**
 * A cost's columns for a SELECT, as erp_price_exact() takes them.
 *
 * @param string $column avg_cost, last_cost or unit_cost
 * @param string $alias  the table's name in the query, '' for none
 * @return string
 */
function pg_stock_cost_columns($column, $alias = '')
{
    $name = (($alias === '') ? '' : $alias . '.') . $column;

    return $name . (pg_stock_cost_fine($column) ? ', ' . $name . '_fine' : '');
}

/**
 * A cost in hundredths with its decimals (0.85 for 0.0085), as SQL: the twin
 * of erp_price_exact(). The fine column counts only while it rounds to the
 * other one. NULL where the row is not there.
 *
 * @param string $column avg_cost, last_cost or unit_cost
 * @param string $alias  the table's name in the query, '' for none
 * @return string
 */
function pg_stock_cost_sql($column, $alias = '')
{
    $name = (($alias === '') ? '' : $alias . '.') . $column;

    return !pg_stock_cost_fine($column) ? $name
        : '(CASE WHEN ' . $name . '_fine <> 0 AND ROUND(' . $name . '_fine / 10000.0) = ' . $name . ' THEN ' . $name . '_fine / 10000.0 ELSE ' . $name . ' END)';
}

/**
 * A cost as pg_stock_cost_sql() gives it, as a number: whole hundredths stay
 * an integer. Pure.
 *
 * @param mixed $cost
 * @return int|float 0 for no cost
 */
function pg_stock_cost_number($cost)
{
    $cost = round((float) $cost, 4);

    return ($cost == (int) $cost) ? (int) $cost : $cost;
}

/**
 * What a number of units cost, rounded once, half away from zero, on the
 * exact product: 10,000 at 0.85 hundredths are 8,500. Pure.
 *
 * @param int|float $cost  pg_stock_cost_number()
 * @param int       $units
 * @return int hundredths
 */
function pg_stock_cost_total($cost, $units)
{
    return (int) pg_multiply_units(round((float) $cost * 10000), (int) $units, 10000);
}

/**
 * Whether a sale's move, or its return's, was written with a cost: 0 there is
 * not known, not nothing. A single screw at 0.004 costs 0.00 and has one: its
 * unit cost says so. Needs includes/erp/money.php. Pure.
 *
 * @param array $move  erp_stock_moves row: cost_total and the columns of
 *                     unit_cost (pg_stock_cost_columns())
 * @return bool
 */
function pg_stock_move_costed($move)
{
    return ((int) $move['cost_total'] > 0) || (erp_price_millionths(erp_price_exact($move, 'unit_cost')) > 0);
}
