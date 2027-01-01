<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The costed products of ERP > Stock and cost (erp_stock.php), read from the
 * server a batch at a time by the list table driver
 * (includes/fn/list_table.php). One source, pg_erp_stock_list_source(),
 * serves the screen, the driver's list_table_rows action and the Excel
 * export alike. What the stock is worth is of every costed product, not of
 * the rows read, so the database adds it up (pg_erp_stock_list_figures()).
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_closed_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_cost.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_supplier_held.php');

/**
 * What narrows the list: 'supplier' for the products that have units at a
 * supplier, '' for every costed product.
 *
 * @param mixed $show
 * @return string
 */
function pg_erp_stock_list_show($show)
{
    return ($show === 'supplier') ? 'supplier' : '';
}

/**
 * The tables and the condition of the costed products, those of
 * erp_stock_costed_products(): a bundle with a cost from before it became
 * one is left out.
 *
 * @param bool $bundles pg_bundles_ready()
 * @return array 'from', 'where'
 */
function pg_erp_stock_list_tables($bundles)
{
    return array(
        'from' => 'erp_product_costs c INNER JOIN products p ON p.id = c.product_id',
        'where' => $bundles ? '(p.bundle = 0)' : '(1 = 1)',
    );
}

/**
 * What a product's row is worked out from, as SQL: the twin of
 * erp_stock_worth() and erp_stock_worth_whole(). A cost can be finer than a
 * hundredth, so a product's units are multiplied and rounded once, and its
 * units for sale are what the closed ones leave of it.
 *
 * @param string $average pg_stock_cost_sql('avg_cost', 'c')
 * @param string $own    SQL of the units for sale that are the shop's own
 *                       (pg_stock_own_units_sql())
 * @param string $closed SQL of the units at locations closed to sale, '0'
 *                       on a site without such units
 * @param int    $unit   the base currency's smallest unit (erp_home_unit())
 * @return array closed_units, total_exact and closed_exact (to the
 *               hundredth, as they are added up), total and closed (as a row
 *               shows them), sale
 */
function pg_erp_stock_list_worth_sql($average, $own, $closed, $unit)
{
    $unit = max(1, (int) $unit);
    $worth = function ($units) use ($average) {
        // The count is unsigned: signed, a cost below zero is no error.
        return '(CASE WHEN p.inventory = 1 THEN ROUND(' . $average . ' * CAST(' . $units . ' AS SIGNED)) ELSE 0 END)';
    };
    $whole = function ($amount) use ($unit) {
        return ($unit === 1) ? $amount : '(ROUND(' . $amount . ' / ' . $unit . '.0) * ' . $unit . ')';
    };
    $shut = ($closed === '0') ? '0' : $worth($closed);
    $exact = $worth(($closed === '0') ? $own : '(' . $own . ' + ' . $closed . ')');
    $total = $whole($exact);

    return array(
        'closed_units' => ($closed === '0') ? '0' : '(CASE WHEN p.inventory = 1 THEN ' . $closed . ' ELSE 0 END)',
        'total_exact' => $exact,
        'closed_exact' => $shut,
        'total' => $total,
        'closed' => ($shut === '0') ? '0' : $whole($shut),
        'sale' => ($shut === '0') ? $total : '(' . $total . ' - ' . $whole($shut) . ')',
    );
}

/**
 * The query behind pg_erp_stock_list_figures(): one row over every costed
 * product. The closed units are grouped once and joined, not asked product
 * by product.
 *
 * @param array  $tables      pg_erp_stock_list_tables()
 * @param string $average     pg_stock_cost_sql('avg_cost', 'c')
 * @param string $held        pg_stock_supplier_held_where()
 * @param string $own         pg_stock_own_units_sql()
 * @param string $closed_from pg_stock_closed_from_sql()
 * @return string
 */
function pg_erp_stock_list_figures_sql(array $tables, $average, $held, $own, $closed_from)
{
    $closed = ($closed_from === '') ? '0' : 'COALESCE(shut.units, 0)';
    $worth = pg_erp_stock_list_worth_sql($average, $own, $closed, 1);

    return 'SELECT COUNT(*) AS products,
            SUM(CASE WHEN ' . $held . ' THEN 1 ELSE 0 END) AS supplier,
            SUM(' . $closed . ') AS closed_units,
            SUM(' . $worth['total_exact'] . ') AS total,
            SUM(' . $worth['closed_exact'] . ') AS closed
        FROM ' . $tables['from']
        . (($closed_from === '') ? '' : '
            LEFT JOIN ' . pg_stock_closed_units_sql($closed_from) . ' AS shut ON shut.product_id = c.product_id') . '
        WHERE ' . $tables['where'];
}

/**
 * The figures over the list, of every costed product whatever it shows: how
 * many there are, how many of them have units at a supplier, the units at locations
 * closed to sale, and what the stock is worth. Each product's value to
 * the hundredth is added up and the sums made whole, never the rows' own
 * whole amounts.
 *
 * @return array products, supplier, closed_units, and worth: total, closed
 *               and sale (minor units, erp_stock_worth_whole())
 */
function pg_erp_stock_list_figures()
{
    $row = !erp_stock_ready() ? null : db_item(pg_erp_stock_list_figures_sql(
        pg_erp_stock_list_tables(pg_bundles_ready()),
        pg_stock_cost_sql('avg_cost', 'c'),
        pg_stock_supplier_held_where('c.product_id'),
        pg_stock_own_units_sql('c.product_id', 'p.inventory_quantity'),
        pg_erp_stock_list_closed_from()
    ));
    return array(
        'products' => (int) ($row['products'] ?? 0),
        'supplier' => (int) ($row['supplier'] ?? 0),
        'closed_units' => (int) ($row['closed_units'] ?? 0),
        'worth' => erp_stock_worth_whole(array('total' => (int) ($row['total'] ?? 0), 'closed' => (int) ($row['closed'] ?? 0)), erp_home_unit()),
    );
}

/**
 * pg_stock_closed_from_sql() of the shop's locations, '' on a site that
 * keeps none closed to sale.
 *
 * @return string
 */
function pg_erp_stock_list_closed_from()
{
    return pg_stock_has_locations() ? pg_stock_closed_from_sql(pg_stock_locations()) : '';
}

/**
 * Whether a costed product has units at a location closed to sale: the list
 * then parts its count and its value.
 *
 * @return bool
 */
function pg_erp_stock_list_has_closed()
{
    $from = pg_erp_stock_list_closed_from();

    if ($from === '') {
        return false;
    }

    // The closed locations' own query already leaves the bundles out.
    return (int) db_value('SELECT 1 FROM erp_product_costs c INNER JOIN ' . pg_stock_closed_units_sql($from) . ' AS shut ON shut.product_id = c.product_id LIMIT 1') === 1;
}

/**
 * The list's columns; each sorts by what its cell shows. What lies closed to
 * sale has columns of its own only while something does.
 *
 * @param array $worth      pg_erp_stock_list_worth_sql()
 * @param array $costs      pg_erp_stock_list_costs_sql()
 * @param bool  $has_closed pg_erp_stock_list_has_closed()
 * @return array key => spec
 */
function pg_erp_stock_list_columns(array $worth, array $costs, $has_closed)
{
    // A product whose stock is not tracked stands before an empty shelf.
    $tracked = function ($sql) {
        return '(CASE WHEN p.inventory = 1 THEN ' . $sql . ' ELSE -1 END)';
    };
    $columns = array(
        'product' => array('heading' => lang('Product'), 'kind' => 'link', 'sort' => pg_erp_stock_list_name_sql()),
        'stock' => array('heading' => $has_closed ? lang('Open to sale') : lang('Stock'), 'kind' => 'number', 'sort' => $tracked('CAST(p.inventory_quantity AS SIGNED)')),
        'closed' => array('heading' => lang('Closed to sale'), 'kind' => 'number', 'sort' => $worth['closed_units']),
        'avg_cost' => array('heading' => lang('Average cost'), 'kind' => 'money', 'sort' => $costs['avg_cost']),
        'last_cost' => array('heading' => lang('Last purchase'), 'kind' => 'money', 'sort' => $costs['last_cost']),
        'value_sale' => array('heading' => lang('Value for sale'), 'kind' => 'money', 'sort' => $worth['sale']),
        'value_closed' => array('heading' => lang('Value closed to sale'), 'kind' => 'money', 'sort' => $worth['closed']),
        'value' => array('heading' => lang('Stock value'), 'kind' => 'money', 'sort' => $worth['total']),
    );

    return $has_closed ? $columns : array_diff_key($columns, array('closed' => 1, 'value_sale' => 1, 'value_closed' => 1));
}

/**
 * The two unit costs of a product with their decimals, as SQL.
 *
 * @return array avg_cost, last_cost
 */
function pg_erp_stock_list_costs_sql()
{
    return array('avg_cost' => pg_stock_cost_sql('avg_cost', 'c'), 'last_cost' => pg_stock_cost_sql('last_cost', 'c'));
}

/** The name a product is listed under, as SQL (erp_stock_product_label()). */
function pg_erp_stock_list_name_sql()
{
    return "COALESCE(NULLIF(p.short_description, ''), p.name)";
}

/** The sort a first visit opens with: by name. */
function pg_erp_stock_list_default_sort()
{
    return array('sort' => 'product', 'order' => 'asc');
}

/**
 * A searched word when a figure can hold it, else ''. Pure.
 *
 * @param mixed $term
 * @return string
 */
function pg_erp_stock_list_figure_term($term)
{
    return preg_match('/[0-9]/', (string) $term) ? (string) $term : '';
}

/**
 * What the search reads: the cells as they are shown.
 *
 * @param array  $worth      pg_erp_stock_list_worth_sql()
 * @param array  $costs      pg_erp_stock_list_costs_sql()
 * @param bool   $has_closed pg_erp_stock_list_has_closed()
 * @param string $held       pg_stock_supplier_held_where()
 * @param array  $marks      erp_currency_marks() of the base currency
 * @param array  $separators erp_number_separators()
 * @return array pg_list_table_source()'s 'search'
 */
function pg_erp_stock_list_search(array $worth, array $costs, $has_closed, $held, array $marks, array $separators)
{
    list($symbol, $suffix) = array_map('pg_erp_account_list_text_sql', explode('|', pg_money_placed('|', $marks['symbol'], $marks['suffix'])));
    $figure = function ($sql, $shown = '1 = 1') {
        return array('expr' => '(CASE WHEN ' . $shown . ' THEN ' . $sql . ' END)', 'term' => 'pg_erp_stock_list_figure_term');
    };
    $amount = function ($sql) use ($symbol, $suffix, $separators) {
        return pg_erp_account_list_amount_sql($sql, $symbol, $suffix, $separators);
    };
    // A cost finer than a hundredth is written with its decimals (0.0085).
    $cost = function ($sql) use ($amount, $symbol, $suffix, $separators) {
        return '(CASE WHEN ' . $sql . ' = ROUND(' . $sql . ') THEN ' . $amount($sql)
            . ' ELSE ' . pg_erp_account_list_amount_sql($sql, $symbol, $suffix, $separators, ERP_PRICE_DECIMALS) . ' END)';
    };
    // FORMAT() writes 1,234; the shop's own mark stands between its thousands.
    $count = function ($sql) use ($separators) {
        return 'REPLACE(FORMAT(' . $sql . ", 0), ',', " . pg_erp_account_list_text_sql($separators['thousands']) . ')';
    };
    // As prepare_form_data_for_output() writes a day.
    $day = "DATE_FORMAT(c.last_cost_date, '" . ((DATE_FORMAT === 'month_day') ? '%c/%e/%Y' : '%e/%c/%Y') . "')";
    $columns = array(
        pg_name_search_column('p.short_description'),
        'p.name',
        $figure($count('p.inventory_quantity'), 'p.inventory = 1'),
        $figure($cost($costs['avg_cost'])),
        $figure($cost($costs['last_cost']), "(c.last_cost <> 0 OR c.last_cost_date > '0000-00-00')"),
        $figure($day, "c.last_cost_date > '0000-00-00'"),
        $figure($amount($worth['total']), 'p.inventory = 1'),
    );

    if ($has_closed) {
        $columns[] = $figure($count($worth['closed_units']), 'p.inventory = 1');
        $columns[] = $figure($amount($worth['sale']), 'p.inventory = 1');
        $columns[] = $figure($amount($worth['closed']), 'p.inventory = 1');
    }

    return array('columns' => $columns, 'labels' => array(
        array('expr' => 'p.inventory', 'labels' => array('0' => lang('Stock not tracked'))),
        array('expr' => '(CASE WHEN p.inventory = 1 AND ' . $held . ' THEN 1 ELSE 0 END)', 'labels' => array('1' => lang('At the supplier'))),
    ));
}

/**
 * The rows of a batch. The product opens its movements.
 *
 * @param array $products   rows of erp_stock_costed_products()'s shape
 * @param bool  $has_closed pg_erp_stock_list_has_closed()
 * @param int   $unit       erp_home_unit()
 * @return array rows for the list table driver
 */
function pg_erp_stock_list_rows(array $products, $has_closed, $unit)
{
    $list_rows = array();
    $dash = '<span class="fg-secondary">—</span>';

    foreach ($products as $row) {
        $name = erp_stock_product_label($row);
        $tracked = ((int) $row['inventory'] === 1);
        $worth = erp_stock_worth_whole(erp_stock_worth($row), $unit);
        $value = $worth['total'];
        $own = (int) ($row['own_quantity'] ?? 0);
        $at_supplier = ($own > 0)
            ? lang(array('string' => 'At the supplier: {var:1}', 'vars' => erp_quantity_text(max(0, (int) $row['inventory_quantity'] - $own))))
            : lang('At the supplier');

        $list_rows[] = array(
            'id' => (int) $row['product_id'],
            'cells' => erp_list_export_stock(array(
                'product' => pg_list_cell('<a href="erp_stock.php?product_id=' . (int) $row['product_id'] . '#erp_stock_moves" data-pg-open>' . h($name) . '</a>'
                    . ((trim((string) $row['product_sku']) !== '') ? '<div class="pg-text-meta font-monospace">' . h($row['product_sku']) . '</div>' : ''), 'align-middle text-wrap text-break', array('data-pg-sort-value' => $name)),
                'stock' => pg_list_cell($tracked ? h(erp_quantity_text($row['inventory_quantity'])) . (!empty($row['supplier_held']) ? '<div class="pg-text-meta">' . h($at_supplier) . '</div>' : '') : '<span class="fg-secondary">' . lang('Stock not tracked') . '</span>', 'align-middle', array('data-pg-sort-value' => (string) ($tracked ? (int) $row['inventory_quantity'] : -1))),
                'avg_cost' => pg_list_cell(h(erp_stock_cost_text($row, 'avg_cost')), 'align-middle', array('data-pg-sort-value' => (string) erp_stock_cost_millionths($row, 'avg_cost'))),
                'last_cost' => pg_list_cell((((int) $row['last_cost'] === 0) && ((string) $row['last_cost_date'] <= '0000-00-00')) ? '<span class="fg-secondary">—</span>' : h(erp_stock_cost_text($row, 'last_cost'))
                    . (((string) $row['last_cost_date'] > '0000-00-00') ? '<div class="pg-text-meta">' . h(prepare_form_data_for_output((string) $row['last_cost_date'], 'date')) . '</div>' : ''), 'align-middle', array('data-pg-sort-value' => (string) erp_stock_cost_millionths($row, 'last_cost'))),
                'value' => pg_list_cell($tracked ? h(erp_money_out($value)) : '<span class="fg-secondary">—</span>', 'align-middle fw-bold', array('data-pg-sort-value' => (string) $value)),
            ) + ($has_closed ? array(
                'closed' => pg_list_cell($tracked ? h(erp_quantity_text($worth['closed_units'])) : $dash, 'align-middle', array('data-pg-sort-value' => (string) $worth['closed_units'])),
                'value_sale' => pg_list_cell($tracked ? h(erp_money_out($worth['sale'])) : $dash, 'align-middle', array('data-pg-sort-value' => (string) $worth['sale'])),
                'value_closed' => pg_list_cell($tracked ? h(erp_money_out($worth['closed'])) : $dash, 'align-middle', array('data-pg-sort-value' => (string) $worth['closed'])),
            ) : array()), $row, $value, $has_closed ? $worth : array()),
        );
    }

    return $list_rows;
}

/**
 * The records of a batch as erp_stock_costed_products() gives them: with
 * their closed units and the ones a supplier holds.
 *
 * @param array $records
 * @return array
 */
function pg_erp_stock_list_records(array $records)
{
    return pg_stock_supplier_attach(pg_stock_closed_attach($records));
}

/**
 * The list as the driver's source. It is the screen's gate too, asked on
 * every batch: the ERP switched on and the right to see it
 * (validate_erp_access()). The accountant's read-only right reads the list.
 *
 * @param mixed $user   the signed-in user
 * @param mixed $params the list's parameters: 'show'
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_erp_stock_list_source($user, $params)
{
    if (!pg_erp_account_list_allowed($user)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');

    $ready = erp_stock_ready();
    $show = pg_erp_stock_list_show(is_array($params) ? ($params['show'] ?? '') : '');
    $held = pg_stock_supplier_held_where('c.product_id');
    $has_closed = $ready && pg_erp_stock_list_has_closed();
    $unit = erp_home_unit();
    $tables = pg_erp_stock_list_tables(pg_bundles_ready());
    // Asked product by product: only a sort or a search by it reads it.
    $costs = pg_erp_stock_list_costs_sql();
    $worth = pg_erp_stock_list_worth_sql($costs['avg_cost'], pg_stock_own_units_sql('c.product_id', 'p.inventory_quantity'), !$has_closed ? '0'
        : pg_stock_closed_units_sql(pg_erp_stock_list_closed_from(), 'c.product_id'), $unit);
    $columns = pg_erp_stock_list_columns($worth, $costs, $has_closed);
    $state = pg_list_state('erp_stock', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_erp_stock_list_default_sort());

    return pg_list_table_source(array(
        'list' => 'erp_stock',
        'columns' => $columns,
        'from' => $tables['from'],
        'where' => $tables['where'] . (($show === 'supplier') ? ' AND ' . $held : ''),
        'id' => 'c.product_id',
        'id_order' => 'asc',
        'select' => 'c.product_id, ' . pg_stock_cost_columns('avg_cost', 'c') . ', ' . pg_stock_cost_columns('last_cost', 'c') . ', c.last_cost_date, p.name AS product_sku, p.short_description AS product_name, p.inventory, p.inventory_quantity',
        'search' => pg_erp_stock_list_search($worth, $costs, $has_closed, $held, erp_currency_marks(erp_base_currency()), erp_number_separators()),
        'levels' => $state['sorts'],
        'rows' => function ($records) use ($has_closed, $unit) {
            return pg_erp_stock_list_rows(pg_erp_stock_list_records($records), $has_closed, $unit);
        },
        // Before the software update there is no cost to read.
        'page' => $ready ? null : function ($source) {
            return pg_list_table_page_records($source, array(), null, 0, false);
        },
        'params_out' => array('show' => $show),
    ));
}
