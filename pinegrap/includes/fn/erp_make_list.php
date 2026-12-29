<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP's Make entries list (erp_makes.php), read from the server a batch at
 * a time by the list table driver (includes/fn/list_table.php). One source,
 * pg_erp_make_list_source(), serves the screen, the driver's list_table_rows
 * action and the Excel export alike.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_list.php');

/**
 * The states of a make, the filter's choices and the words of the pill.
 *
 * @return array erp_makes.status => label
 */
function pg_erp_make_list_states()
{
    return array('done' => lang('Done'), 'cancelled' => lang('Undone'));
}

/**
 * The filter asked for, '' for every make.
 *
 * @param mixed $filter
 * @return string
 */
function pg_erp_make_list_filter($filter)
{
    return (is_string($filter) && isset(pg_erp_make_list_states()[$filter])) ? $filter : '';
}

/** What the goods of a make cost together, as SQL. */
function pg_erp_make_list_cost_sql()
{
    return "(SELECT COALESCE(SUM(c.cost_total), 0) FROM erp_make_items c WHERE c.make_id = m.id AND c.direction = 'in')";
}

/**
 * The first product of one side, which its cell begins with, as SQL.
 *
 * @param string $side 'out' or 'in'
 * @return string
 */
function pg_erp_make_list_first_sql($side)
{
    return "(SELECT f.product_name FROM erp_make_items f WHERE f.make_id = m.id AND f.direction = '" . (($side === 'in') ? 'in' : 'out') . "' ORDER BY f.sort, f.id LIMIT 1)";
}

/**
 * The list's columns; each sorts by what its cell shows.
 *
 * @return array key => spec
 */
function pg_erp_make_list_columns()
{
    return array(
        'number' => array('heading' => lang('Make entry'), 'kind' => 'link', 'sort' => 'm.id'),
        'date' => array('heading' => lang('Date'), 'kind' => 'date', 'sort' => 'm.make_date', 'card' => true),
        'out' => array('heading' => lang('What went in'), 'sort' => pg_commerce_list_text_sort_sql(pg_erp_make_list_first_sql('out'))),
        'in' => array('heading' => lang('What came out'), 'sort' => pg_commerce_list_text_sort_sql(pg_erp_make_list_first_sql('in')), 'card' => true),
        'cost' => array('heading' => lang('Cost'), 'kind' => 'number', 'sort' => pg_erp_make_list_cost_sql(), 'card' => true),
        'note' => array('heading' => lang('Note'), 'sort' => pg_commerce_list_text_sort_sql('m.note')),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'sort' => pg_list_label_order('m.status', pg_erp_make_list_states()), 'card' => true),
    );
}

/** The sort a first visit opens with: the newest make first. */
function pg_erp_make_list_default_sort()
{
    return array('sort' => 'date', 'order' => 'desc');
}

/**
 * What the search reads: the number as it is written ("Make 12"), the date,
 * the note, the state and every product by name and code, also those a cell
 * leaves out.
 *
 * @return array pg_list_table_source()'s 'search'
 */
function pg_erp_make_list_search()
{
    // The name of a make around its number, in the reader's language. A
    // question mark would be read as a placeholder.
    $name = explode('{id}', str_replace('?', '', lang(array('string' => 'Make {var:1}', 'vars' => '{id}'))), 2);

    return array(
        'columns' => array(
            "CONCAT('" . escape($name[0]) . "', m.id, '" . escape($name[1] ?? '') . "')",
            array('expr' => "DATE_FORMAT(m.make_date, '" . ((DATE_FORMAT === 'month_day') ? '%c/%e/%Y' : '%e/%c/%Y') . "')", 'term' => 'pg_erp_make_list_day_term'),
            'm.note',
            array('expr' => 's.product_name', 'in' => 'm.id IN (SELECT s.make_id FROM erp_make_items s WHERE 1 = 1'),
            array('expr' => 'p.name', 'in' => 'm.id IN (SELECT s.make_id FROM erp_make_items s INNER JOIN products p ON p.id = s.product_id WHERE 1 = 1'),
        ),
        'labels' => array(array('expr' => 'm.status', 'labels' => pg_erp_make_list_states())),
    );
}

/**
 * A searched word when a day written in digits can hold it, else ''. Pure.
 *
 * @param mixed $term
 * @return string
 */
function pg_erp_make_list_day_term($term)
{
    return preg_match('/^[0-9\/]{1,10}$/', (string) $term) ? (string) $term : '';
}

/**
 * The products of one side in a cell: the first two with their quantities and
 * their codes, since the sizes of a set can share one name.
 * Pure but for lang().
 *
 * @param array $items erp_make_items rows of the side, with product_code
 * @return string plain text
 */
function pg_erp_make_list_products_text(array $items)
{
    return erp_make_names(array_map(function ($item) {
        $code = erp_line_code_shown($item['product_code'] ?? '', $item['product_name']);

        return erp_quantity_text($item['quantity']) . ' × ' . $item['product_name'] . (($code === '') ? '' : ' (' . $code . ')');
    }, $items), 2);
}

/**
 * The date and the cost of a make as values, for the Excel export. Pure.
 *
 * @param array $make a record of pg_erp_make_list_source()'s read
 * @return array column => array(type, value)
 */
function pg_erp_make_list_figures(array $make)
{
    return array(
        'date' => array('date', (string) $make['make_date']),
        'cost' => array('money', (int) $make['cost_total']),
    );
}

/**
 * The rows of a batch.
 *
 * @param array  $makes records of pg_erp_make_list_source()'s read
 * @param string $back  the list's address, for a make's back arrow
 * @return array rows for the list table driver
 */
function pg_erp_make_list_rows(array $makes, $back)
{
    if (!$makes) {
        return array();
    }

    $items = array();
    $states = pg_erp_make_list_states();
    $list_rows = array();

    // The products of the whole batch in one read.
    foreach ((array) db_items("SELECT i.make_id, i.direction, i.product_name, p.name AS product_code, i.quantity
        FROM erp_make_items i LEFT JOIN products p ON p.id = i.product_id
        WHERE i.make_id IN (" . implode(',', array_map('intval', array_column($makes, 'id'))) . ") ORDER BY i.make_id, i.sort, i.id") as $item) {
        $items[(int) $item['make_id']][(string) $item['direction']][] = $item;
    }

    foreach ($makes as $make) {
        $id = (int) $make['id'];
        $status = (string) $make['status'];
        $number = erp_make_number($id);

        $list_rows[] = array(
            'id' => $id,
            'class' => ($status === 'cancelled') ? 'fg-secondary' : '',
            'cells' => pg_list_cells_export(array(
                'number' => pg_list_cell('<a href="' . h('erp_make.php?id=' . $id . '&send_to=' . urlencode($back)) . '" class="pg-link-body-emphasis" data-pg-open>' . h($number) . '</a>', 'align-middle text-nowrap', array('data-pg-sort-value' => $id)),
                'date' => pg_list_cell(h(prepare_form_data_for_output($make['make_date'], 'date')), 'align-middle text-nowrap', array('data-pg-sort-value' => (string) $make['make_date'])),
                'out' => pg_list_cell(h(pg_erp_make_list_products_text($items[$id]['out'] ?? array())), 'align-middle text-nowrap text-truncate'),
                'in' => pg_list_cell(h(pg_erp_make_list_products_text($items[$id]['in'] ?? array())), 'align-middle text-nowrap text-truncate'),
                'cost' => pg_list_cell(h(erp_money_out((int) $make['cost_total'])), 'align-middle text-nowrap', array('data-pg-sort-value' => (int) $make['cost_total'])),
                'note' => pg_list_cell(h((string) $make['note']), 'align-middle text-nowrap text-truncate'),
                'status' => pg_list_cell(pg_pill($states[$status] ?? $status, ($status === 'cancelled') ? 'danger' : 'success')),
            ), pg_erp_make_list_figures($make)),
        );
    }

    return $list_rows;
}

/**
 * The list as the driver's source. It is the screen's gate too, asked on
 * every batch: the ERP switched on and the right to see it
 * (validate_erp_access()). The accountant's read-only right reads the list.
 *
 * @param mixed $user   the signed-in user
 * @param mixed $params the list's parameters: 'filter'
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list or the tables are not there yet
 */
function pg_erp_make_list_source($user, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

    if (!pg_erp_account_list_allowed($user)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/make_screen.php');

    if (!erp_make_ready()) {
        return null;
    }

    $filter = pg_erp_make_list_filter(is_array($params) ? ($params['filter'] ?? '') : '');
    $columns = pg_erp_make_list_columns();
    $list_state = pg_list_state('erp_makes', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_erp_make_list_default_sort());
    // The rows after the first batch are built by another address, so the way
    // back is written out instead of read from the request.
    $back = PATH . SOFTWARE_DIRECTORY . '/erp_makes.php' . (($filter !== '') ? '?filter=' . $filter : '');

    return pg_list_table_source(array(
        'list' => 'erp_makes',
        'columns' => $columns,
        'from' => 'erp_makes m',
        'where' => ($filter === '') ? '1 = 1' : "m.status = '" . $filter . "'",
        'id' => 'm.id',
        'id_order' => 'desc',
        'select' => 'm.id, m.make_date, m.note, m.status, ' . pg_erp_make_list_cost_sql() . ' AS cost_total',
        'search' => pg_erp_make_list_search(),
        'levels' => $list_state['sorts'],
        'rows' => function ($records) use ($back) {
            return pg_erp_make_list_rows($records, $back);
        },
        'params_out' => array('filter' => $filter),
    ));
}
