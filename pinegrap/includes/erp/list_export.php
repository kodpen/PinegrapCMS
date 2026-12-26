<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - the typed cells of the ERP lists for "Export this view to Excel".
 *
 * The lists print amounts and dates as formatted text ("1.250,00 ₺",
 * "08.12.2026"). A spreadsheet can neither add up nor sort that text, so each
 * list's row gives the driver the value behind the cell as well, through
 * pg_list_cell_export(). The value is read from the record the row was built
 * from, never parsed back from the shown text; the cell's HTML stays as it is.
 *
 * Money is typed only while every row of the list is in the home currency:
 * a column that mixes currencies has no sum, so it keeps the shown text.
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
 * Whether every currency code of a list is the home currency. An empty code
 * is a record written before currencies were kept: the home currency.
 *
 * @param array  $codes One currency code per row.
 * @param string $base  The home currency code (erp_base_currency()).
 *
 * @return bool
 */
function erp_list_one_currency(array $codes, $base)
{
    $base = strtoupper(trim((string) $base));

    foreach ($codes as $code) {
        $code = strtoupper(trim((string) $code));

        if (($code !== '') && ($code !== $base)) {
            return false;
        }
    }

    return true;
}

/**
 * Sets a cell's export value when the row has that cell.
 *
 * @param array  $cells The row's cells, keyed by column.
 * @param string $key   The column key.
 * @param string $type  number, money, date or datetime.
 * @param mixed  $value The record's value.
 *
 * @return array The cells.
 */
function erp_list_export_set(array $cells, $key, $type, $value)
{
    if (isset($cells[$key]) && is_array($cells[$key])) {
        $cells[$key] = pg_list_cell_export($cells[$key], $type, $value);
    }

    return $cells;
}

/**
 * Accounts (erp_accounts.php): the balance in the home currency, signed as it
 * is stored: positive is owed to the shop, negative is owed by the shop. The
 * screen shows the amount without its sign and says the side in Direction;
 * the file keeps the sign, so a sum over the column is the net position.
 *
 * @param array $cells   The row's cells.
 * @param array $account The erp_accounts row.
 *
 * @return array
 */
function erp_list_export_account(array $cells, array $account)
{
    return erp_list_export_set($cells, 'balance', 'money', (int) ($account['balance'] ?? 0));
}

/**
 * Invoices (erp_invoices.php): the issue date, the due date where the screen
 * shows one (a numbered invoice, not a draft or a return), and the tax, the
 * total and the outstanding amount in the document's own currency.
 *
 * @param array $cells       The row's cells.
 * @param array $invoice     The erp_invoices row with its effective_due.
 * @param int   $open        The outstanding amount the row shows.
 * @param bool  $money_typed Whether every document of the list is in the home currency.
 *
 * @return array
 */
function erp_list_export_invoice(array $cells, array $invoice, $open, $money_typed)
{
    $cells = erp_list_export_set($cells, 'date', 'date', (string) ($invoice['issue_date'] ?? ''));

    $due_shown = ((string) ($invoice['status'] ?? '') !== 'draft') && ((string) ($invoice['doc_type'] ?? '') === 'invoice');
    $cells = erp_list_export_set($cells, 'due', 'date', $due_shown ? (string) ($invoice['effective_due'] ?? '') : '');

    if ($money_typed) {
        $cells = erp_list_export_set($cells, 'tax', 'money', (int) ($invoice['tax_total'] ?? 0));
        $cells = erp_list_export_set($cells, 'total', 'money', (int) ($invoice['grand_total'] ?? 0));
        $cells = erp_list_export_set($cells, 'outstanding', 'money', (int) $open);
    }

    return $cells;
}

/**
 * Delivery notes (erp_waybills.php): the issue date, the shipment date and
 * the count of lines.
 *
 * @param array $cells   The row's cells.
 * @param array $waybill The erp_waybills row with its line_count.
 *
 * @return array
 */
function erp_list_export_waybill(array $cells, array $waybill)
{
    $cells = erp_list_export_set($cells, 'date', 'date', (string) ($waybill['issue_date'] ?? ''));
    $cells = erp_list_export_set($cells, 'ship_date', 'date', (string) ($waybill['ship_date'] ?? ''));

    return erp_list_export_set($cells, 'lines', 'number', (int) ($waybill['line_count'] ?? 0));
}

/**
 * Tills (erp_cash.php): the count of movements and the balance, signed.
 *
 * @param array $cells       The row's cells.
 * @param array $till        The erp_cash_accounts row.
 * @param int   $movements   The count of movements the row shows.
 * @param bool  $money_typed Whether every till of the list is shown in the home currency.
 *
 * @return array
 */
function erp_list_export_till(array $cells, array $till, $movements, $money_typed)
{
    $cells = erp_list_export_set($cells, 'movements', 'number', (int) $movements);

    if ($money_typed) {
        $cells = erp_list_export_set($cells, 'balance', 'money', (int) ($till['balance'] ?? 0));
    }

    return $cells;
}

/**
 * Incoming e-invoices (erp_inbox.php): the document's date and its total.
 *
 * @param array $cells       The row's cells.
 * @param array $row         The erp_edoc_inbox row.
 * @param bool  $money_typed Whether every document of the list is in the home currency.
 *
 * @return array
 */
function erp_list_export_inbox(array $cells, array $row, $money_typed)
{
    $cells = erp_list_export_set($cells, 'date', 'date', (string) ($row['issue_date'] ?? ''));

    if ($money_typed) {
        $cells = erp_list_export_set($cells, 'total', 'money', (int) ($row['total'] ?? 0));
    }

    return $cells;
}

/**
 * Stock and cost (erp_stock.php): the count on hand, the average and the last
 * purchase cost, and the stock's value, in the home currency. A product whose
 * stock is not tracked shows a word for its count and a dash for its value:
 * those cells keep their text. The last purchase's date under its cost is
 * not in the file: the cell is the amount.
 *
 * @param array $cells The row's cells.
 * @param array $row   The costed product row (erp_stock_costed_products()).
 * @param int   $value The stock value the row shows.
 * @param array $worth erp_stock_worth(), when the list shows apart what lies
 *                     closed to sale.
 *
 * @return array
 */
function erp_list_export_stock(array $cells, array $row, $value, array $worth = array())
{
    $tracked = ((int) ($row['inventory'] ?? 0) === 1);

    return pg_list_cells_export($cells, (!$worth ? array() : array(
        'closed' => array('number', $tracked ? $worth['closed_units'] : false),
        'value_sale' => array('money', $tracked ? $worth['sale'] : false),
        'value_closed' => array('money', $tracked ? $worth['closed'] : false),
    )) + array(
        'stock' => array('number', $tracked ? (int) ($row['inventory_quantity'] ?? 0) : false),
        'avg_cost' => erp_list_export_cost($row, 'avg_cost'),
        'last_cost' => erp_list_export_cost($row, 'last_cost'),
        'value' => array('money', $tracked ? (int) $value : false),
    ));
}

/**
 * A unit cost for a file: money, or a plain number where it has more decimals
 * than money keeps, those the screen shows (erp_stock_cost_shown()). Pure.
 *
 * @param array  $row
 * @param string $column avg_cost or last_cost
 *
 * @return array
 */
function erp_list_export_cost(array $row, $column)
{
    $shown = erp_stock_cost_shown($row, $column);
    $pair = erp_price_pair($shown);

    return ($pair['fine'] === 0) ? array('money', (int) $pair['price']) : array('number', $shown);
}

/**
 * Minimum stock (erp_stock_minimums.php): the count on hand and the minimum.
 * The "Low" badge beside the count is not in the file; a product without a
 * minimum shows a dash, which keeps its text.
 *
 * @param array $cells The row's cells.
 * @param array $row   The row of erp_stock_minimum_rows().
 *
 * @return array
 */
function erp_list_export_stock_minimum(array $cells, array $row)
{
    $minimum = (int) ($row['min_quantity'] ?? 0);

    return pg_list_cells_export($cells, array(
        'stock' => array('number', (int) ($row['inventory_quantity'] ?? 0)),
        'min_quantity' => array('number', ($minimum > 0) ? $minimum : false),
    ));
}

/**
 * Stock plan (erp_stock_plan.php): the count on hand, units a day to the two
 * decimals the screen shows, days left, the run-out and order-by days as
 * dates, and the quantity to order. A product with no sales history, and a
 * day or count the plan has none for, shows a dash that keeps its text. The
 * season line under units a day is not in the file.
 *
 * @param array $cells The row's cells.
 * @param array $row   The row of erp_stock_plan_screen_rows().
 *
 * @return array
 */
function erp_list_export_stock_plan(array $cells, array $row)
{
    $planned = ((string) ($row['state'] ?? '') !== 'no_history');
    $day = function ($value) {
        return (($value === null) || ((string) $value === '')) ? false : (string) $value;
    };

    return pg_list_cells_export($cells, array(
        'stock' => array('number', (int) ($row['inventory_quantity'] ?? 0)),
        'units_day' => array('number', $planned ? round((float) ($row['units_day'] ?? 0), 2) : false),
        'days_left' => array('number', (($row['days_left'] ?? null) === null) ? false : (int) $row['days_left']),
        'runout_day' => array('date', $day($row['runout_day'] ?? null)),
        'order_by_day' => array('date', $day($row['order_by_day'] ?? null)),
        'quantity' => array('number', (int) ($row['quantity'] ?? 0)),
    ));
}

/**
 * An account's prices (erp_account_prices.php): the list price, the
 * account's own price and the net price in the home currency, and the discount as a percent
 * (12.5 for 12.5 %). An account price or a discount the account does not have
 * shows a dash, which keeps its text.
 *
 * @param array $cells The row's cells.
 * @param array $row   The row of erp_account_price_rows(), with its 'net' (an
 *                     exact price). A price finer than a hundredth is written
 *                     as a plain number, which keeps every decimal.
 *
 * @return array
 */
function erp_list_export_account_price(array $cells, array $row)
{
    $rate = round((float) ($row['discount_rate'] ?? 0), 3);
    $written = function ($price) {
        return erp_price_is_fine($price) ? array('number', $price) : array('money', (int) erp_price_pair($price)['price']);
    };

    return pg_list_cells_export($cells, array(
        'list_price' => array('money', (int) ($row['list_price'] ?? 0)),
        'price' => erp_account_terms_own_price($row) ? $written(erp_price_exact($row, 'price')) : array('money', false),
        'net' => isset($row['net']) ? $written((string) $row['net']) : array('money', false),
        'discount' => array('number', ($rate > 0) ? $rate : false),
    ));
}
