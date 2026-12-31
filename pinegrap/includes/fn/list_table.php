<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's list table driver, server side.
 *
 * A list screen that moves to the driver describes its list once as a
 * "source": its columns (key, heading, width, kind, sortable, editable),
 * the FROM and WHERE of its own query with the user's rights already in
 * it, the record id, the search columns and a function that turns records
 * into rows of cells. From that source this module prints the first rows
 * with the page (pg_list_table_html()), answers the rows action that hands
 * the browser the next rows (pg_list_table_page(), pg_list_table_answer())
 * and resolves a selection - a list of ids, or the whole list by its
 * condition with exceptions - into the ids a bulk action acts on
 * (pg_list_table_selected_ids()).
 *
 * Rows come in batches by keyset, not by offset: the cursor holds the sort
 * values and the id of the last row handed out, and the next batch starts
 * after it. A row added or deleted meanwhile neither repeats nor skips one.
 * The count of the list runs once per condition, with the first batch.
 *
 * Row cells are pg_list_cell() cells (includes/fn/list_paging.php), keyed
 * by column key, so the browser can hide and reorder columns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most rows one action takes; pg_bulk_result_limit_text() says it.
const PG_LIST_SELECTION_MAX = 10000;

/**
 * The lists the rows action serves: list name => array('file' => the module
 * under PG_FUNCTIONS_DIR that holds the source function, 'source' => the
 * function's name). The source function takes ($user, $params) and answers
 * the list's source (pg_list_table_source()), or null when the user may not
 * open the list. A list joins this table in the step that moves its screen.
 *
 * @return array
 */
function pg_list_table_definitions()
{
    return array(
        'view_pages' => array('file' => 'includes/fn/page_list.php', 'source' => 'pg_page_list_source'),
        'view_users' => array('file' => 'includes/fn/user_list.php', 'source' => 'pg_user_list_source'),
        'view_contacts' => array('file' => 'includes/fn/contact_list.php', 'source' => 'pg_contact_list_source'),
        'view_comments' => array('file' => 'includes/fn/comment_list.php', 'source' => 'pg_comment_list_source'),
        'view_submitted_forms' => array('file' => 'includes/fn/submitted_form_list.php', 'source' => 'pg_submitted_form_list_source'),
        'view_products' => array('file' => 'includes/fn/product_list.php', 'source' => 'pg_product_list_source'),
        'duplicate_products' => array('file' => 'includes/fn/duplicate_product_list.php', 'source' => 'pg_duplicate_product_list_source'),
        'view_orders' => array('file' => 'includes/fn/order_list_figures.php', 'source' => 'pg_order_list_paged_source'),
        'view_orders_for_contact' => array('file' => 'includes/fn/contact_order_list.php', 'source' => 'pg_contact_order_list_source'),
        'view_withdrawals' => array('file' => 'includes/fn/withdrawal_panel.php', 'source' => 'pg_withdrawal_list_source'),
        'view_gift_cards' => array('file' => 'includes/fn/gift_card_list.php', 'source' => 'pg_gift_card_list_source'),
        'view_key_codes' => array('file' => 'includes/fn/key_code_list.php', 'source' => 'pg_key_code_list_source'),
        'view_verified_shipping_addresses' => array('file' => 'includes/fn/verified_shipping_address_list.php', 'source' => 'pg_verified_address_list_source'),
        'view_short_links' => array('file' => 'includes/fn/short_link_list.php', 'source' => 'pg_short_link_list_source'),
        'view_log' => array('file' => 'includes/fn/site_log_list.php', 'source' => 'pg_site_log_list_source'),
        'view_audit_log' => array('file' => 'includes/fn/audit_list.php', 'source' => 'pg_audit_list_source'),
        'view_not_found_log' => array('file' => 'includes/fn/not_found_log_list.php', 'source' => 'pg_not_found_log_list_source'),
        'view_waf_log' => array('file' => 'includes/fn/waf_log_list.php', 'source' => 'pg_waf_log_list_source'),
        'view_stock_moves' => array('file' => 'includes/fn/stock_moves.php', 'source' => 'pg_stock_move_list_source'),
        'view_commissions' => array('file' => 'includes/fn/commission_list.php', 'source' => 'pg_commission_list_source'),
        'view_recurring_commission_profiles' => array('file' => 'includes/fn/commission_list.php', 'source' => 'pg_commission_profile_list_source'),
        'messages_sends' => array('file' => 'includes/fn/messages_sends.php', 'source' => 'pg_messages_sends_list_source'),
        'view_content_review' => array('file' => 'includes/fn/content_review_list.php', 'source' => 'pg_content_review_list_source'),
        'marketplace_repricing' => array('file' => 'includes/fn/marketplace_repricing.php', 'source' => 'mp_repricing_product_list_source'),
        'marketplace_repricing_log' => array('file' => 'includes/fn/marketplace_repricing.php', 'source' => 'mp_repricing_log_list_source'),
        'erp_accounts' => array('file' => 'includes/fn/erp_account_list.php', 'source' => 'pg_erp_account_list_source'),
        'erp_waybills' => array('file' => 'includes/fn/erp_waybill_list.php', 'source' => 'pg_erp_waybill_list_source'),
        'erp_orders_to_invoice' => array('file' => 'includes/fn/erp_order_invoice_list.php', 'source' => 'pg_erp_order_invoice_list_source'),
        'erp_stock' => array('file' => 'includes/fn/erp_stock_list.php', 'source' => 'pg_erp_stock_list_source'),
        'erp_makes' => array('file' => 'includes/fn/erp_make_list.php', 'source' => 'pg_erp_make_list_source'),
        'customer_rhythm' => array('file' => 'includes/fn/customer_rhythm_report.php', 'source' => 'pg_customer_rhythm_list_source'),
    );
}

/**
 * A list's entry in pg_list_table_definitions(), or null for a name that
 * is not there.
 *
 * @param mixed $name
 * @return array|null array('file', 'source')
 */
function pg_list_table_definition($name)
{
    $definitions = pg_list_table_definitions();

    if (!is_string($name) || !isset($definitions[$name])) {
        return null;
    }

    return $definitions[$name];
}

/**
 * The rows one batch holds.
 *
 * @return int
 */
function pg_list_table_batch()
{
    return 100;
}

/**
 * The kinds of column the driver draws, each with the side its content
 * leans to.
 *
 * @return array kind => 'start'|'end'|'center'
 */
function pg_list_table_kinds()
{
    return array(
        'text' => 'start',
        'link' => 'start',
        'number' => 'end',
        'money' => 'end',
        'date' => 'start',
        'badge' => 'start',
        'image' => 'center',
        'check' => 'center',
        'actions' => 'end',
    );
}

/**
 * The kinds of input a quick-edit cell offers.
 *
 * @return array
 */
function pg_list_table_edit_kinds()
{
    return array('text', 'textarea', 'number', 'money', 'select', 'multiselect', 'check', 'date');
}

/**
 * One column of a list, its settings checked and filled in.
 *
 * @param string $key  the column's key: lower-case letters, digits and '_',
 *                     starting with a letter
 * @param array  $spec 'heading' (shown text, already translated), 'width'
 *                     (a CSS length: px, rem, em, ch or %), 'kind'
 *                     (pg_list_table_kinds(), default text), 'sort' (the SQL
 *                     expression the column sorts by; written into the query
 *                     as it is, so never from a request, and usable in WHERE:
 *                     no select alias), 'sortable' (default true when 'sort'
 *                     is given), 'editable' (a pg_list_table_edit_kinds()
 *                     input, or false), 'hideable' (default true), 'hidden'
 *                     (hidden until the user shows it, default false),
 *                     'lazy' (true for a column whose cells are read only
 *                     while it is shown, by the source's 'lazy' callable:
 *                     hidden at first, never sorted, never a field), 'card'
 *                     (true for a column the list names for its phone card,
 *                     at most four; a list that names none shows its first
 *                     four: cardColumns() in assets/js/pg_list_table.js)
 * @return array|null the column, or null when the key is not valid
 */
function pg_list_table_column($key, array $spec)
{
    $key = is_string($key) ? $key : '';

    if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
        return null;
    }

    $kinds = pg_list_table_kinds();
    $kind = (isset($spec['kind']) && is_string($spec['kind']) && isset($kinds[$spec['kind']])) ? $spec['kind'] : 'text';
    $width = (isset($spec['width']) && is_scalar($spec['width'])) ? trim((string) $spec['width']) : '';

    if (!preg_match('/^\d{1,4}(\.\d{1,2})?(px|rem|em|ch|%)$/', $width)) {
        $width = '';
    }

    $sort = (isset($spec['sort']) && is_string($spec['sort'])) ? trim($spec['sort']) : '';
    $sortable = ($sort !== '') && (!array_key_exists('sortable', $spec) || !empty($spec['sortable']));
    $editable = (isset($spec['editable']) && is_string($spec['editable']) && in_array($spec['editable'], pg_list_table_edit_kinds(), true)) ? $spec['editable'] : '';
    $lazy = !empty($spec['lazy']);

    if ($lazy) {
        $sortable = false;
        $editable = '';
    }

    return array(
        'key' => $key,
        'heading' => (isset($spec['heading']) && is_scalar($spec['heading'])) ? (string) $spec['heading'] : '',
        'width' => $width,
        'kind' => $kind,
        'align' => $kinds[$kind],
        'sortable' => $sortable,
        'sort' => $sortable ? $sort : '',
        'editable' => $editable,
        'hideable' => $lazy || !array_key_exists('hideable', $spec) || !empty($spec['hideable']),
        'hidden' => $lazy || !empty($spec['hidden']),
    ) + ($lazy ? array('lazy' => true) : array())
        + ((!empty($spec['card']) && ($kind !== 'actions')) ? array('card' => true) : array());
}

/**
 * A list's columns, in order. A column with a key that is not valid or
 * already taken is left out. The first column is the record's name: it can
 * never be hidden and is on every phone card without a mark.
 *
 * @param array $specs key => spec, as pg_list_table_column() takes them
 * @return array key => column
 */
function pg_list_table_columns(array $specs)
{
    $columns = array();

    foreach ($specs as $key => $spec) {
        $column = pg_list_table_column($key, is_array($spec) ? $spec : array());

        if (($column === null) || isset($columns[$column['key']])) {
            continue;
        }

        if (!$columns) {
            $column['hideable'] = false;
            $column['hidden'] = false;
            unset($column['card']);
        }

        $columns[$column['key']] = $column;
    }

    return $columns;
}

/**
 * The columns as the browser gets them: without the SQL they sort by.
 *
 * @param array $columns pg_list_table_columns()
 * @return array list of columns
 */
function pg_list_table_client_columns(array $columns)
{
    $client = array();

    foreach ($columns as $column) {
        unset($column['sort'], $column['read']);
        $client[] = $column;
    }

    return $client;
}

/**
 * The sortable columns as pg_list_state() takes them: key => heading.
 *
 * @param array $columns pg_list_table_columns()
 * @return array
 */
function pg_list_table_sort_columns(array $columns)
{
    $sort_columns = array();

    foreach ($columns as $key => $column) {
        if ($column['sortable']) {
            $sort_columns[$key] = $column['heading'];
        }
    }

    return $sort_columns;
}

/**
 * A list's source, checked and filled in.
 *
 * @param array $spec 'list' (the list's name in pg_list_table_definitions()
 *                    and its pg_list_state() key), 'columns' (specs, as
 *                    pg_list_table_columns() takes them), 'from' (the FROM
 *                    part with its joins), 'joins' (alias => LEFT JOIN of
 *                    a table that only adds columns, left out of 'from': a
 *                    batch is then picked with the ones its condition and
 *                    order name, and its rows are read with all of them;
 *                    neither they nor 'from' may hold a placeholder, and
 *                    'from' alone repeats no record), 'index_sort' (with
 *                    'joins': the sort code an index serves; sorted by
 *                    another, a condition that names a set of ids is
 *                    worked out before the sort), 'where' (the list's condition
 *                    with the user's rights in it, default '1 = 1'),
 *                    'params' (values bound to the placeholders in 'from'
 *                    and 'where', in order), 'id' (the record id's SQL),
 *                    'id_order' ('asc' or 'desc', the last sort level),
 *                    'select' (the columns the rows function reads),
 *                    'group' (true when the joins can repeat a record),
 *                    'search' (array('columns', 'labels') for
 *                    pg_list_search_where()), 'levels' (pg_list_state()'s
 *                    sorts), 'created' (SQL of the record's creation time
 *                    in Unix seconds, for a selection's "as of"; '' when the
 *                    list has none), 'rows' (callable: records => rows,
 *                    each array('id', 'class', 'cells' => key =>
 *                    pg_list_cell())), 'lazy' (callable: (ids, column keys)
 *                    => id => key => pg_list_cell(), or false when its
 *                    query failed; asked once a batch for the lazy columns
 *                    shown, never when none is; not for a list with its
 *                    own 'page'), 'all' (true for a small list printed
 *                    whole: the browser sorts and searches it itself),
 *                    'count_from' (the FROM the rows are counted in while
 *                    nothing is searched, for a 'from' whose joins add and
 *                    drop no row: it holds every table 'where', 'id' and
 *                    'created' name),
 *                    'branches' (instead of 'from': a list of
 *                    array('sql' => one SELECT, 'params') with the same
 *                    columns, read as their UNION ALL; each batch puts the
 *                    condition, the keyset bound, the order and the limit
 *                    into every branch and counts per branch, so a branch
 *                    reads only its own index range; a branch holds each
 *                    of its rows once; a branch may name in 'sorted' (sort
 *                    code => SELECT) the SELECT its rows are read with
 *                    while the list is sorted by that code, for a value too
 *                    dear to work out for every row otherwise; 'params'
 *                    then binds 'where' only), 'branch_id' (with 'branches': the
 *                    column holding a row's id within its branch, ordered
 *                    as 'id' there but a plain column an index can serve),
 *                    'page' (callable, for a list whose rows are not all
 *                    in the database: ($source, $terms, $cursor, $batch) =>
 *                    pg_list_table_page()'s answer; it then reads every
 *                    batch, and an export hands it the picked rows as the
 *                    source's 'selection'),
 *                    'next_where' (callable: the condition as it stands,
 *                    a selection's included => the same condition written
 *                    for reading on from a cursor, where only a batch is
 *                    read; not asked for the first batch, which counts,
 *                    nor for a search),
 *                    'count_where' (callable: 'where', the source => the
 *                    same condition written for a count, where every row
 *                    is read, with the same params; not asked for a search,
 *                    nor read with 'joins' or 'branches'),
 *                    'params_out' (the list parameters the browser sends
 *                    back with every rows request), 'edit' (quick edit:
 *                    array('url' => the screen pg_list_edit_request()
 *                    answers on, 'columns' => its field => definition);
 *                    left out for a viewer who may not change the list),
 *                    'records' (the kinds of record the rows are, as their
 *                    tags name them, e.g. 'product'; several by a space:
 *                    the row of one an assistant has just changed is drawn
 *                    again in place, assets/js/pg_record_follow.js; 'page*2'
 *                    where a row's id is twice the record's)
 * @return array
 */
function pg_list_table_source(array $spec)
{
    $joins = (isset($spec['joins']) && is_array($spec['joins'])) ? $spec['joins'] : array();
    $columns = pg_list_table_columns(isset($spec['columns']) && is_array($spec['columns']) ? $spec['columns'] : array());
    $branches = pg_list_table_branches($spec['branches'] ?? null);
    $from = (string) ($spec['from'] ?? '');
    $from_params = array();

    // The branches read whole are the source's FROM for every query that
    // is not a batch (the selection resolver).
    if ($branches) {
        $from = '(' . implode(' UNION ALL ', array_map(function ($branch) {
            return '(' . $branch['sql'] . ')';
        }, $branches)) . ') AS pg_lt_u';

        foreach ($branches as $branch) {
            $from_params = array_merge($from_params, $branch['params']);
        }
    }

    return array(
        'list' => (string) ($spec['list'] ?? ''),
        'columns' => $columns,
        'from' => pg_list_table_joined($from, $joins),
        'tables' => $from,
        'joins' => $joins,
        'index_sort' => (string) ($spec['index_sort'] ?? ''),
        'from_params' => $from_params,
        'count_from' => $branches ? '' : (string) ($spec['count_from'] ?? ''),
        'branches' => $branches,
        'branch_id' => (string) ($spec['branch_id'] ?? ''),
        'where' => (isset($spec['where']) && (trim((string) $spec['where']) !== '')) ? (string) $spec['where'] : '1 = 1',
        'params' => array_values(isset($spec['params']) && is_array($spec['params']) ? $spec['params'] : array()),
        'id' => (string) ($spec['id'] ?? ''),
        'id_order' => (($spec['id_order'] ?? '') === 'asc') ? 'asc' : 'desc',
        'select' => (string) ($spec['select'] ?? ''),
        'group' => !empty($spec['group']),
        'search' => array(
            'columns' => (array) ($spec['search']['columns'] ?? array()),
            'labels' => (array) ($spec['search']['labels'] ?? array()),
        ),
        'levels' => pg_list_table_levels(isset($spec['levels']) && is_array($spec['levels']) ? $spec['levels'] : array(), $columns),
        'created' => (string) ($spec['created'] ?? ''),
        'rows' => $spec['rows'] ?? null,
        'lazy' => (isset($spec['lazy']) && is_callable($spec['lazy'])) ? $spec['lazy'] : null,
        'all' => !empty($spec['all']),
        'page' => (isset($spec['page']) && is_callable($spec['page'])) ? $spec['page'] : null,
        'next_where' => (isset($spec['next_where']) && is_callable($spec['next_where'])) ? $spec['next_where'] : null,
        'count_where' => (isset($spec['count_where']) && is_callable($spec['count_where'])) ? $spec['count_where'] : null,
        // The line shown with no row, as HTML; '' for "No records found.".
        'empty' => (string) ($spec['empty'] ?? ''),
        'params_out' => isset($spec['params_out']) && is_array($spec['params_out']) ? $spec['params_out'] : array(),
        'edit' => pg_list_table_edit_spec($spec['edit'] ?? null, $columns),
        // Quick edit already on when the list opens (an address asked for
        // it); nothing is remembered for the next visit.
        'edit_on' => !empty($spec['edit_on']),
        'records' => (string) ($spec['records'] ?? ''),
    );
}

/**
 * A source with the lazy columns a request shows marked as read. Keys the
 * list has no lazy column for change nothing, so the browser's list of
 * shown columns can be handed over as it came. Pure.
 *
 * @param array $source pg_list_table_source()
 * @param mixed $keys   the shown column keys, a list or a comma list
 * @return array the source
 */
function pg_list_table_show(array $source, $keys)
{
    foreach (is_string($keys) ? explode(',', $keys) : (array) $keys as $key) {
        $key = is_string($key) ? trim($key) : '';

        if (!empty($source['columns'][$key]['lazy'])) {
            $source['columns'][$key]['read'] = true;
        }
    }

    return $source;
}

/**
 * The cells of the lazy columns marked as read (pg_list_table_show()), one
 * call of the source's 'lazy' for all the ids; a record without a value
 * gets an empty cell.
 *
 * @param array $source pg_list_table_source()
 * @param array $ids    record ids of the list, already read with its rights
 * @return array|false id => key => pg_list_cell(), empty when no lazy
 *                     column is shown; false when the read failed
 */
function pg_list_table_lazy_cells(array $source, array $ids)
{
    $keys = array();

    foreach ($source['columns'] as $key => $column) {
        if (!empty($column['read'])) {
            $keys[] = $key;
        }
    }

    if (!$keys || !$ids || !$source['lazy']) {
        return array();
    }

    $read = call_user_func($source['lazy'], $ids, $keys);

    if (!is_array($read)) {
        return false;
    }

    $cells = array();

    foreach ($ids as $id) {
        foreach ($keys as $key) {
            $cells[$id][$key] = $read[$id][$key] ?? pg_list_cell('');
        }
    }

    return $cells;
}

/**
 * The most rows one request asks the lazy cells of.
 *
 * @return int
 */
function pg_list_table_lazy_max()
{
    return 500;
}

/**
 * The lazy cells of rows already on screen, for a column shown after they
 * were read: the ids are read again with the list's own condition, so a
 * record the user may not reach (any more) has no row in the answer.
 *
 * @param array $source pg_list_table_show()'s source
 * @param array $ids    pg_list_table_ids()
 * @return array|false the rows action's answer, each row its id and its
 *                     lazy cells; false when a query failed
 */
function pg_list_table_lazy_answer(array $source, array $ids)
{
    $found = pg_list_table_selected_ids($source, array('mode' => 'ids', 'ids' => $ids), pg_list_table_lazy_max());
    $cells = ($found === false) ? false : pg_list_table_lazy_cells($source, $found['ids']);

    if ($cells === false) {
        return false;
    }

    $columns = array_filter($source['columns'], function ($column) {
        return !empty($column['read']);
    });
    $rows = array();

    foreach ($cells as $id => $row) {
        $rows[] = pg_list_table_row_data(array('id' => $id, 'cells' => $row), $columns);
    }

    return array('status' => 'success', 'rows' => $rows);
}

/**
 * Rows already on screen, read again after their records changed: the
 * batch's own query held to these ids, so the condition with the user's
 * rights, the columns and the cells are the list's. A record that left the
 * list (deleted, or out of its filter) has no row in the answer. The search
 * box is not asked: a row stays where it is until the list is loaded again.
 *
 * @param array $source pg_list_table_show()'s source
 * @param array $ids    pg_list_table_ids()
 * @return array|false the rows action's answer; false when a query failed
 */
function pg_list_table_again_answer(array $source, array $ids)
{
    if (!$ids) {
        return array('status' => 'success', 'rows' => array());
    }

    if (!empty($source['page'])) {
        // A list with a reader of its own takes the picked rows from here.
        $source['selection'] = array('mode' => 'ids', 'ids' => $ids);
    } else {
        $picked = pg_list_table_selection_where($source, array('mode' => 'ids', 'ids' => $ids));
        $source['where'] = '(' . $source['where'] . ') AND ' . $picked['sql'];
        $source['params'] = array_merge($source['params'], $picked['params']);
    }

    $page = pg_list_table_page($source, array(), null, count($ids));

    if ($page === false) {
        return false;
    }

    return array('status' => 'success', 'rows' => pg_list_table_answer($page, $source['columns'])['rows']);
}

/**
 * A source's branches, checked: each a SELECT with its bound values, and
 * its SELECT for a sort that needs more read (pg_list_table_branch_sql()).
 *
 * @param mixed $branches list of array('sql', 'params', 'sorted' => array(
 *                        sort code => SELECT with the same placeholders))
 * @return array
 */
function pg_list_table_branches($branches)
{
    $checked = array();

    foreach ((is_array($branches) ? $branches : array()) as $branch) {
        if (is_array($branch) && isset($branch['sql']) && is_string($branch['sql']) && (trim($branch['sql']) !== '')) {
            $checked[] = array(
                'sql' => $branch['sql'],
                'params' => array_values(isset($branch['params']) && is_array($branch['params']) ? $branch['params'] : array()),
                'sorted' => array_filter(isset($branch['sorted']) && is_array($branch['sorted']) ? $branch['sorted'] : array(), 'is_string'),
            );
        }
    }

    return $checked;
}

/**
 * The SELECT of a branch for one batch of rows: its 'sorted' one while the
 * list is sorted by a column it names, else its own. Pure.
 *
 * @param array $source pg_list_table_source()
 * @param array $branch one of its branches
 * @return string
 */
function pg_list_table_branch_sql(array $source, array $branch)
{
    foreach ($source['levels'] as $level) {
        $sort = $source['columns'][$level['sort']]['sort'];

        if (isset($branch['sorted'][$sort])) {
            return $branch['sorted'][$sort];
        }
    }

    return $branch['sql'];
}

/**
 * A source's quick edit, checked: the address and the definitions of the
 * fields a cell may change (pg_list_edit_table()), kept only while some
 * column of the list is editable. Null when nothing can change: the list
 * gets no quick edit button then.
 *
 * @param mixed $edit    array('url' => string, 'columns' => field => definition)
 * @param array $columns pg_list_table_columns()
 * @return array|null
 */
function pg_list_table_edit_spec($edit, array $columns)
{
    if (!is_array($edit) || !isset($edit['url']) || !is_string($edit['url']) || ($edit['url'] === '')
        || empty($edit['columns']) || !is_array($edit['columns'])) {
        return null;
    }

    foreach ($columns as $column) {
        if ($column['editable'] !== '') {
            return array('url' => $edit['url'], 'columns' => $edit['columns']);
        }
    }

    return null;
}

/**
 * Sort levels kept to the list's sortable columns, each 'asc' or 'desc'; a
 * column named twice counts once. May be empty: the id alone orders then.
 *
 * @param array $levels  list of array('sort' => key, 'order' => direction)
 * @param array $columns pg_list_table_columns()
 * @return array list of array('sort', 'order')
 */
function pg_list_table_levels(array $levels, array $columns)
{
    $clean = array();

    foreach ($levels as $level) {
        $key = (is_array($level) && isset($level['sort']) && is_scalar($level['sort'])) ? (string) $level['sort'] : '';

        if (!isset($columns[$key]) || !$columns[$key]['sortable'] || isset($clean[$key])) {
            continue;
        }

        $clean[$key] = array('sort' => $key, 'order' => (($level['order'] ?? '') === 'desc') ? 'desc' : 'asc');
    }

    return array_values($clean);
}

/**
 * A source sorted the way a rows request asks (a heading clicked in the
 * browser, no reload): the sort value as the address carries it
 * (pg_list_sort_value()). Columns that are not sortable are dropped; when
 * none is left, or no value was sent, the source keeps its levels.
 *
 * @param array $source pg_list_table_source()
 * @param mixed $value  e.g. 'name:asc,last_modified:desc'
 * @return array the source
 */
function pg_list_table_apply_sort(array $source, $value)
{
    if (!is_string($value) || ($value === '')) {
        return $source;
    }

    $levels = pg_list_table_levels(pg_list_sort_parse($value, pg_list_table_sort_columns($source['columns'])), $source['columns']);

    if ($levels) {
        $source['levels'] = $levels;
    }

    return $source;
}

/**
 * The source's sort kept in the session the way pg_list_state() keeps a
 * list's sort, so the screen comes back sorted the same way.
 *
 * @param array $source pg_list_table_source()
 * @return void
 */
function pg_list_table_keep_sort(array $source)
{
    if (($source['list'] === '') || !$source['levels']) {
        return;
    }

    $kept = $source['levels'][0];

    if (count($source['levels']) > 1) {
        $kept['then'] = array_slice($source['levels'], 1);
    }

    $_SESSION['software']['list_state'][$source['list']] = $kept;
}

/**
 * The tables of a list with its joins that add columns but pick no row: all
 * of them, or only the ones a piece of SQL names. Pure.
 *
 * @param string      $tables the tables every read needs
 * @param array       $joins  alias => 'LEFT JOIN … AS alias ON …'
 * @param string|null $sql    the SQL that reads them; null for every join
 * @return string
 */
function pg_list_table_joined($tables, array $joins, $sql = null)
{
    foreach ($joins as $alias => $join) {
        if (($sql === null) || preg_match('/\\b' . preg_quote((string) $alias, '/') . '\\./', $sql)) {
            $tables .= ' ' . $join;
        }
    }

    return $tables;
}

/**
 * The FROM of one read of a source: with 'joins', only the ones the read's
 * SQL names; else the source's own. Pure.
 *
 * @param array  $source pg_list_table_source()
 * @param string $sql    the select list, condition and order of the read
 * @return string
 */
function pg_list_table_from_for(array $source, $sql)
{
    return empty($source['joins']) ? $source['from'] : pg_list_table_joined($source['tables'], $source['joins'], $sql);
}

/**
 * The ORDER BY list of a source: its sort levels, then the id, so no two
 * rows ever tie and a cursor names one place in the list.
 *
 * @param array $source pg_list_table_source()
 * @return string
 */
function pg_list_table_order_sql(array $source, $id = null)
{
    $parts = array();

    foreach ($source['levels'] as $level) {
        $parts[] = $source['columns'][$level['sort']]['sort'] . ' ' . $level['order'];
    }

    $parts[] = (($id === null) ? $source['id'] : (string) $id) . ' ' . $source['id_order'];

    return implode(', ', $parts);
}

/**
 * The condition that keeps the rows after a cursor, in the source's order.
 * MySQL sorts NULL before every value, so in an ascending level a NULL is
 * the lowest value and in a descending one the highest: a row is after a
 * NULL cursor value going up when it has any value, and nothing is after it
 * going down but a further level.
 *
 * NULL is asked with <=>, never with IS NULL: in a WHERE, MariaDB (and MySQL
 * outside an OR) answers IS NULL with true for a NOT NULL date column that
 * holds 0000-00-00, so the rows with an empty date came again in every
 * batch. <=> is true for a real NULL only and uses the same index.
 *
 * @param array $source pg_list_table_source()
 * @param array $cursor pg_list_table_cursor_decode()'s answer
 * @return array array('sql', 'params')
 */
function pg_list_table_keyset_where(array $source, array $cursor)
{
    $levels = array();

    foreach ($source['levels'] as $number => $level) {
        $levels[] = array(
            'expr' => $source['columns'][$level['sort']]['sort'],
            'order' => $level['order'],
            'value' => $cursor['values'][$number] ?? null,
            'nullable' => true,
        );
    }

    // The id is never NULL: no NULL alternative for it.
    $levels[] = array('expr' => $source['id'], 'order' => $source['id_order'], 'value' => $cursor['id'], 'nullable' => false);

    $alternatives = array();
    $params = array();
    $equal_sql = array();
    $equal_params = array();

    foreach ($levels as $level) {
        $expr = $level['expr'];
        $value = $level['value'];
        $after = '';
        $after_params = array();

        if ($level['order'] === 'asc') {
            if ($value === null) {
                $after = $expr . ' IS NOT NULL';
            } else {
                $after = $expr . ' > ?';
                $after_params[] = $value;
            }
        } elseif ($value !== null) {
            $after = $level['nullable'] ? '(' . $expr . ' < ? OR ' . $expr . ' <=> NULL)' : $expr . ' < ?';
            $after_params[] = $value;
        }

        if ($after !== '') {
            $alternatives[] = '(' . implode(' AND ', array_merge($equal_sql, array($after))) . ')';
            $params = array_merge($params, $equal_params, $after_params);
        }

        if ($value === null) {
            $equal_sql[] = $expr . ' <=> NULL';
        } else {
            $equal_sql[] = $expr . ' = ?';
            $equal_params[] = $value;
        }
    }

    return array(
        'sql' => $alternatives ? '(' . implode(' OR ', $alternatives) . ')' : '(1 = 0)',
        'params' => $params,
    );
}

/**
 * The sort the cursor belongs to, so a cursor from another sort is not
 * read against this one.
 *
 * @param array $source pg_list_table_source()
 * @return string e.g. 'name:asc,last_modified:desc,#desc'
 */
function pg_list_table_sort_key(array $source)
{
    $pairs = array();

    foreach ($source['levels'] as $level) {
        $pairs[] = $level['sort'] . ':' . $level['order'];
    }

    $pairs[] = '#' . $source['id_order'];

    return implode(',', $pairs);
}

/**
 * The cursor after a row: its sort values and id, for the next batch.
 * Every value goes back to the query as a bound value, never as SQL.
 *
 * @param array $source pg_list_table_source()
 * @param array $values the row's sort values, one per level, in order
 * @param mixed $id     the row's id
 * @return string base64url text
 */
function pg_list_table_cursor_encode(array $source, array $values, $id)
{
    $values = array_map(function ($value) {
        return ($value === null) ? null : (string) $value;
    }, array_values($values));

    // Letters stay as they are (a Turkish letter written as \u00e7 takes six
    // bytes), so a long sort value (the Site Log's description) keeps under
    // pg_list_table_cursor_max().
    $json = json_encode(array('s' => pg_list_table_sort_key($source), 'v' => $values, 'i' => (string) $id), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
}

/**
 * The longest cursor read back. A sort value is a whole column value (the
 * Site Log sorts by its LONGTEXT description), so the cursor is as long as
 * the last row's value: at 4,096 a description of a few thousand letters
 * made the next batch restart, and the list jumped back to its first row
 * on every scroll. The cursor comes in the request body the server has
 * already read whole; this only bounds what is decoded.
 *
 * @return int bytes
 */
function pg_list_table_cursor_max()
{
    return 1048576;
}

/**
 * A cursor read back. A cursor that is not one, or belongs to another sort
 * (the user sorted again in another tab), answers null: the list starts
 * over from its first row.
 *
 * @param array $source pg_list_table_source()
 * @param mixed $cursor
 * @return array|null array('values' => list, 'id' => string)
 */
function pg_list_table_cursor_decode(array $source, $cursor)
{
    if (!is_string($cursor) || ($cursor === '') || (strlen($cursor) > pg_list_table_cursor_max()) || !preg_match('/^[A-Za-z0-9_-]+$/', $cursor)) {
        return null;
    }

    $data = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

    if (!is_array($data) || (($data['s'] ?? null) !== pg_list_table_sort_key($source))
        || !isset($data['v']) || !is_array($data['v']) || (count($data['v']) !== count($source['levels']))
        || !isset($data['i']) || !is_string($data['i']) || ($data['i'] === '')) {
        return null;
    }

    foreach ($data['v'] as $value) {
        if (($value !== null) && !is_string($value)) {
            return null;
        }
    }

    return array('values' => array_values($data['v']), 'id' => $data['i']);
}

/**
 * The words of a list's search box, cut one way for everything that reads
 * the list by them: its rows, their count, its export and a whole-list
 * selection (pg_list_table_selection_where()), or "Select all" would act on
 * other rows than the ones shown. In a list that searches a phone column by
 * its digits (pg_phone_search_column()) a number typed with spaces is one
 * word.
 *
 * @param array $source pg_list_table_source()
 * @param mixed $search the search box
 * @return array pg_list_search_terms()
 */
function pg_list_table_search_terms(array $source, $search)
{
    $phones = false;

    foreach ($source['search']['columns'] ?? array() as $column) {
        // The phone column of another table stands inside its subquery.
        $column = (is_array($column) && is_array($column['expr'] ?? null)) ? $column['expr'] : $column;
        $phones = $phones || (is_array($column) && (($column['term'] ?? '') === 'pg_phone_search_national'));
    }

    return pg_list_search_terms($search, $phones);
}

/**
 * The search condition of a source for the words of a search box. A word
 * starting with ! must be missing from the row, as in the browser search
 * (pgListTurkishMatch()): a lone ! or a one-letter !word is skipped and
 * quotes in it are dropped.
 *
 * @param array $source pg_list_table_source()
 * @param array $terms  pg_list_table_search_terms()
 * @return array array('sql', 'params'); 'sql' is '' without a word
 */
function pg_list_table_search_where(array $source, array $terms)
{
    $found = array();
    $missing = array();

    foreach ($terms as $term) {
        $term = (string) $term;

        if (substr($term, 0, 1) !== '!') {
            $found[] = $term;
            continue;
        }

        $term = str_replace('"', '', substr($term, 1));

        if (mb_strlen($term, 'UTF-8') >= 2) {
            $missing[] = $term;
        }
    }

    $parts = array();
    $params = array();

    if ($found) {
        $where = pg_list_search_where($found, $source['search']['columns'], $source['search']['labels']);
        $parts[] = $where['sql'];
        $params = $where['params'];
    }

    // pg_list_search_where() stays word-for-word, as the site search and
    // the catalog hand it whole strings. A NULL column makes the LIKE NULL,
    // and NOT NULL would drop the row; COALESCE keeps it, as the browser
    // keeps a row whose cell is empty.
    foreach ($missing as $term) {
        $where = pg_list_search_where(array($term), $source['search']['columns'], $source['search']['labels']);
        $parts[] = 'NOT COALESCE(' . $where['sql'] . ', 0)';
        $params = array_merge($params, $where['params']);
    }

    return array('sql' => implode(' AND ', $parts), 'params' => $params);
}

/**
 * The FROM a list's rows are counted in: the spec's 'count_from' while
 * nothing is searched, else the FROM the rows are read from. Joined one row
 * each, MySQL still looks every one up before it counts. Pure.
 *
 * @param array $source   pg_list_table_source()
 * @param bool  $searched a search term is part of the condition
 * @return string
 */
function pg_list_table_count_from(array $source, $searched)
{
    return (!$searched && (($source['count_from'] ?? '') !== '')) ? $source['count_from'] : $source['from'];
}

/**
 * The condition a list's rows are counted by: the one they are read by with
 * the search, or without a search the spec's 'count_where' form of it.
 *
 * @param array  $source pg_list_table_source()
 * @param string $search pg_list_table_search_where()'s SQL, '' for none
 * @return string
 */
function pg_list_table_count_where(array $source, $search)
{
    if ($search !== '') {
        return '(' . $source['where'] . ') AND ' . $search;
    }

    return '(' . (($source['count_where'] ?? null) ? call_user_func($source['count_where'], $source['where'], $source) : $source['where']) . ')';
}

/**
 * One batch of a list's rows: the first when there is no cursor, with the
 * count of the condition; else the rows after the cursor, uncounted. The
 * first batch is counted only when there is a next one: else it holds the
 * list, and a search with no result is read once.
 *
 * @param array       $source pg_list_table_source()
 * @param array       $terms  pg_list_table_search_terms()
 * @param string|null $cursor the cursor the browser sent back, or null
 * @param int|null    $batch  the rows of a batch; null for
 *                            pg_list_table_batch() (the export reads more)
 * @return array|false array('rows', 'next' => cursor or null, 'total' =>
 *                     int, or null when not counted, 'restarted' => true
 *                     when a cursor was sent but could not be read) or
 *                     false when a query failed
 */
function pg_list_table_page(array $source, array $terms, $cursor = null, $batch = null)
{
    $batch = ($batch === null) ? pg_list_table_batch() : max(1, (int) $batch);

    if (!empty($source['page'])) {
        return call_user_func($source['page'], $source, $terms, $cursor, $batch);
    }

    $after = ($cursor === null) ? null : pg_list_table_cursor_decode($source, $cursor);
    $search = pg_list_table_search_where($source, $terms);
    $where = '(' . $source['where'] . ')';
    $params = $source['params'];

    if ($search['sql'] !== '') {
        $where .= ' AND ' . $search['sql'];
        $params = array_merge($params, $search['params']);
    }

    if ($source['branches'] && !$source['all']) {
        return pg_list_table_branch_page($source, $after, $where, $params, $cursor, $batch);
    }

    $params = array_merge($source['from_params'], $params);
    $total = null;
    $counted = null;
    $newest = null;

    if ($source['joins'] && !$source['all']) {
        return pg_list_table_joined_page($source, $where, $params, $after, $cursor, $batch);
    }

    if ($after === null) {
        $counted = time();
        $count_params = $params;
    } else {
        if (($source['next_where'] ?? null) && ($search['sql'] === '')) {
            $where = call_user_func($source['next_where'], $where);
        }

        $keyset = pg_list_table_keyset_where($source, $after);
        $where .= ' AND ' . $keyset['sql'];
        $params = array_merge($params, $keyset['params']);
    }

    $limit = $source['all'] ? null : $batch;

    $result = db_q(
        'SELECT ' . pg_list_table_select_sql($source)
        . ' FROM ' . $source['from']
        . ' WHERE ' . $where
        . ($source['group'] ? ' GROUP BY ' . $source['id'] : '')
        . ' ORDER BY ' . pg_list_table_order_sql($source)
        . (($limit === null) ? '' : ' LIMIT ' . ($limit + 1)),
        $params);

    if (!$result) {
        return false;
    }

    list($records, $next) = pg_list_table_cut($source, pg_list_table_records($result), $limit);

    if ($after === null) {
        $count = ($next === null)
            ? pg_list_table_count_read($source, $records)
            : pg_list_table_count($source, pg_list_table_count_from($source, $search['sql'] !== ''), pg_list_table_count_where($source, $search['sql']), $count_params);

        if ($count === false) {
            return false;
        }

        list($total, $newest) = $count;
    }

    $page = pg_list_table_page_records($source, $records, $next, $total, ($cursor !== null) && ($after === null));

    return ($page === false) ? false : $page + array('counted' => $counted, 'newest' => $newest);
}

/**
 * pg_list_table_count() of a list whose every record was read. Pure.
 *
 * @param array $source  pg_list_table_source()
 * @param array $records the records, each with its id as 'pg_lt_id'
 * @return array array(int, int or null)
 */
function pg_list_table_count_read(array $source, array $records)
{
    $ids = array_unique(array_column($records, 'pg_lt_id'));

    return array(count($ids), ($ids && ($source['created'] === '')) ? max(array_map('intval', $ids)) : null);
}

/**
 * How many records a condition holds, and the highest id among them.
 *
 * @param array  $source pg_list_table_source()
 * @param string $from   the tables the condition reads
 * @param string $where
 * @param array  $params its values
 * @return array|false array(int, int or null), false when the query failed
 */
function pg_list_table_count(array $source, $from, $where, array $params)
{
    // Without its joins a source with 'joins' repeats no record, and
    // DISTINCT has nothing to do.
    $counts = ($source['joins'] && ($from === $source['tables'])) ? 'COUNT(*)' : 'COUNT(DISTINCT ' . $source['id'] . ')';

    // A list that cannot say when a row was made names the highest id it
    // counted, so a whole-list selection leaves out the rows made later.
    $result = db_q('SELECT ' . $counts . (($source['created'] === '') ? ', MAX(' . $source['id'] . ')' : '')
        . ' FROM ' . $from . ' WHERE ' . $where, $params);

    if (!$result) {
        return false;
    }

    $count = mysqli_fetch_row($result);

    return array((int) $count[0], isset($count[1]) ? (int) $count[1] : null);
}

/**
 * A batch read back: its rows, the cursor after the last one, the count.
 *
 * @param array         $source    pg_list_table_source()
 * @param mysqli_result $result    the batch query's result
 * @param int|null      $limit     the batch size, null when printed whole
 * @param int|null      $total     the count, null when not counted
 * @param bool          $restarted a cursor was sent but could not be read
 * @return array|false as pg_list_table_page() answers
 */
function pg_list_table_page_answer(array $source, $result, $limit, $total, $restarted)
{
    list($records, $next) = pg_list_table_cut($source, pg_list_table_records($result), $limit);

    return pg_list_table_page_records($source, $records, $next, $total, $restarted);
}

/**
 * @param mysqli_result $result
 * @return array its rows
 */
function pg_list_table_records($result)
{
    $records = array();

    while ($record = mysqli_fetch_assoc($result)) {
        $records[] = $record;
    }

    return $records;
}

/**
 * The records read cut to a batch, and the cursor after the last one; null
 * when no record is left for a next batch. Pure.
 *
 * @param array    $source  pg_list_table_source()
 * @param array    $records one more than $limit when there is a next batch
 * @param int|null $limit   the batch size, null when printed whole
 * @return array array(records, cursor or null)
 */
function pg_list_table_cut(array $source, array $records, $limit)
{
    if (($limit === null) || (count($records) <= $limit)) {
        return array($records, null);
    }

    $records = array_slice($records, 0, $limit);
    $last = end($records);
    $values = array();

    foreach (array_keys($source['levels']) as $number) {
        $values[] = $last['pg_lt_k' . $number];
    }

    return array($records, pg_list_table_cursor_encode($source, $values, $last['pg_lt_id']));
}

/**
 * One batch of a source with 'joins', in two reads: the ids and sort values
 * of the batch, with only the joins its condition and order name, then the
 * whole rows of those ids. In one read the server joined, grouped and sorted
 * every row of the list with all its columns to keep a hundred. The first
 * batch is counted only when there is a next one: else it holds the list.
 *
 * @param array       $source pg_list_table_source() with joins
 * @param string      $where  the condition with the search
 * @param array       $params its values
 * @param array|null  $after  the decoded cursor, null for the first batch
 * @param string|null $cursor the cursor as sent
 * @param int         $limit  the batch size
 * @return array|false as pg_list_table_page() answers
 */
function pg_list_table_joined_page(array $source, $where, array $params, $after, $cursor, $limit)
{
    $counted = ($after === null) ? time() : null;
    $total = null;
    $newest = null;
    $count_where = $where;
    $count_params = $params;

    if ($after !== null) {
        $keyset = pg_list_table_keyset_where($source, $after);
        $where .= ' AND ' . $keyset['sql'];
        $params = array_merge($params, $keyset['params']);
    }

    $order = pg_list_table_order_sql($source);
    $from = pg_list_table_joined($source['tables'], $source['joins'], $where . ' ' . $order);

    // Sorted by a column no index serves, the servers sorted the whole table
    // first and asked each row for its set after; grouping reads the set first.
    $group = $source['group'] && (($from !== $source['tables'])
        || ((strpos($source['where'], ' IN (SELECT ') !== false) && (($source['levels'][0]['sort'] ?? '') !== $source['index_sort'])));

    $result = db_q(
        'SELECT ' . pg_list_table_select_sql(array('select' => '') + $source)
        . ' FROM ' . $from
        . ' WHERE ' . $where
        . ($group ? ' GROUP BY ' . $source['id'] : '')
        . ' ORDER BY ' . $order
        . ' LIMIT ' . ($limit + 1),
        $params);

    if (!$result) {
        return false;
    }

    $places = array();

    while ($place = mysqli_fetch_assoc($result)) {
        $places[] = $place;
    }

    // The cursor comes from this read: a row deleted before the next one is
    // left out, and the list still goes on after it.
    list($places, $next) = pg_list_table_cut($source, $places, $limit);

    if ($after === null) {
        if ($next === null) {
            list($total, $newest) = pg_list_table_count_read($source, $places);
        } else {
            $count = pg_list_table_count($source, pg_list_table_joined($source['tables'], $source['joins'], $count_where), $count_where, $count_params);

            if ($count === false) {
                return false;
            }

            list($total, $newest) = $count;
        }
    }

    $records = array();

    if ($places) {
        // The sort values are read; a join only the order named is left out.
        $select = pg_list_table_select_sql(array('levels' => array()) + $source);
        $result = db_q(
            'SELECT ' . $select
            . ' FROM ' . pg_list_table_joined($source['tables'], $source['joins'], $select)
            . ' WHERE ' . $source['id'] . ' IN (' . implode(', ', array_fill(0, count($places), '?')) . ')'
            . ($source['group'] ? ' GROUP BY ' . $source['id'] : ''),
            array_column($places, 'pg_lt_id'));

        if (!$result) {
            return false;
        }

        $read = array();

        while ($record = mysqli_fetch_assoc($result)) {
            $read[$record['pg_lt_id']] = $record;
        }

        foreach ($places as $place) {
            if (isset($read[$place['pg_lt_id']])) {
                $records[] = $place + $read[$place['pg_lt_id']];
            }
        }
    }

    $page = pg_list_table_page_records($source, $records, $next, $total, ($cursor !== null) && ($after === null));

    return ($page === false) ? false : $page + array('counted' => $counted, 'newest' => $newest);
}

/**
 * The records of a batch as pg_list_table_page() answers them.
 *
 * @param array       $source    pg_list_table_source()
 * @param array       $records   the batch
 * @param string|null $next      the cursor of the next one
 * @param int|null    $total     the count, null when not counted
 * @param bool        $restarted a cursor was sent but could not be read
 * @return array|false
 */
function pg_list_table_page_records(array $source, array $records, $next, $total, $restarted)
{
    $rows = is_callable($source['rows']) ? array_values((array) call_user_func($source['rows'], $records)) : array();
    $lazy = pg_list_table_lazy_cells($source, array_column($rows, 'id'));

    if ($lazy === false) {
        return false;
    }

    foreach ($rows as $number => $row) {
        $rows[$number]['cells'] = ($row['cells'] ?? array()) + ($lazy[$row['id'] ?? ''] ?? array());
    }

    return array(
        'rows' => $rows,
        'next' => $next,
        'total' => $total,
        'restarted' => (bool) $restarted,
    );
}

/**
 * The SELECT list of a batch: the id, each sort level's value, the rows
 * function's columns.
 *
 * @param array $source pg_list_table_source()
 * @return string
 */
function pg_list_table_select_sql(array $source)
{
    $select = array($source['id'] . ' AS pg_lt_id');

    foreach ($source['levels'] as $number => $level) {
        $select[] = $source['columns'][$level['sort']]['sort'] . ' AS pg_lt_k' . $number;
    }

    if ($source['select'] !== '') {
        $select[] = $source['select'];
    }

    return implode(', ', $select);
}

/**
 * One batch of a source read as branches: every branch gets the
 * condition, the keyset bound, the order and the batch's limit inside
 * itself (a derived table the server merges, so the bound and the order
 * reach the branch's index), and the count is the sum of each branch's,
 * asked only when there is a next batch.
 * The rows of the branches are then sorted once more and cut to a batch.
 *
 * @param array       $source pg_list_table_source() with branches
 * @param array|null  $after  the decoded cursor, null for the first batch
 * @param string      $where  the condition with the search
 * @param array       $params its values
 * @param string|null $cursor the cursor as sent
 * @param int|null    $batch  the rows of a batch; null for pg_list_table_batch()
 * @return array|false as pg_list_table_page() answers
 */
function pg_list_table_branch_page(array $source, $after, $where, array $params, $cursor, $batch = null)
{
    $total = null;
    $counts = array();
    $count_params = array();

    if ($after === null) {
        foreach ($source['branches'] as $branch) {
            // A branch holds each of its rows once, so COUNT(*) is exact and
            // spares the temporary table DISTINCT builds on a computed id.
            $counts[] = '(SELECT COUNT(*) AS pg_lt_n FROM (' . $branch['sql'] . ') AS pg_lt_b WHERE ' . $where . ')';
            $count_params = array_merge($count_params, $branch['params'], $params);
        }
    } else {
        $keyset = pg_list_table_keyset_where($source, $after);
        $where .= ' AND ' . $keyset['sql'];
        $params = array_merge($params, $keyset['params']);
    }

    $limit = ($batch === null) ? pg_list_table_batch() : max(1, (int) $batch);
    $order = pg_list_table_order_sql($source);
    $branch_order = pg_list_table_order_sql($source, ($source['branch_id'] !== '') ? $source['branch_id'] : null);
    $parts = array();
    $all_params = array();

    foreach ($source['branches'] as $branch) {
        $parts[] = '(SELECT * FROM (' . pg_list_table_branch_sql($source, $branch) . ') AS pg_lt_b WHERE ' . $where . ' ORDER BY ' . $branch_order . ' LIMIT ' . ($limit + 1) . ')';
        $all_params = array_merge($all_params, $branch['params'], $params);
    }

    $result = db_q(
        'SELECT ' . pg_list_table_select_sql($source)
        . ' FROM (' . implode(' UNION ALL ', $parts) . ') AS pg_lt_u'
        . ' ORDER BY ' . $order
        . ' LIMIT ' . ($limit + 1),
        $all_params);

    if (!$result) {
        return false;
    }

    list($records, $next) = pg_list_table_cut($source, pg_list_table_records($result), $limit);

    if (($after === null) && ($next === null)) {
        $total = count($records);
    } elseif ($after === null) {
        $result = db_q('SELECT SUM(pg_lt_n) FROM (' . implode(' UNION ALL ', $counts) . ') AS pg_lt_c', $count_params);

        if (!$result) {
            return false;
        }

        $total = (int) mysqli_fetch_row($result)[0];
    }

    return pg_list_table_page_records($source, $records, $next, $total, ($cursor !== null) && ($after === null));
}

/**
 * A row as the browser gets it: its id, classes and cells by column key;
 * a cell the row lacks is empty, a cell of no column is dropped, and a lazy
 * column that was not read has no cell at all.
 *
 * @param array $row     array('id', 'class', 'cells' => key => pg_list_cell(),
 *                       'ref' => pg_list_table_ref(), optional)
 * @param array $columns pg_list_table_columns()
 * @return array
 */
function pg_list_table_row_data(array $row, array $columns)
{
    $cells = array();

    foreach ($columns as $key => $column) {
        if (!empty($column['lazy']) && empty($column['read'])) {
            continue;
        }

        $cell = $row['cells'][$key] ?? pg_list_cell('');
        $data = array('html' => (string) ($cell['html'] ?? ''), 'class' => (string) ($cell['class'] ?? ''));

        if (!empty($cell['attributes'])) {
            $data['attrs'] = $cell['attributes'];
        }

        $cells[$key] = $data;
    }

    $data = array('id' => (string) ($row['id'] ?? ''), 'class' => (string) ($row['class'] ?? ''), 'cells' => $cells);

    if (!empty($row['ref']['token'])) {
        $data['ref'] = $row['ref'];
    }

    return $data;
}

/**
 * A row's record tag, as the Workspace's # list writes it (<#kind:id>), with
 * the words and the icon a drop shows: the row can then be dragged into the
 * Assistant column's field and its menu's "Ask the assistant" puts the tag
 * there (assets/js/workspace_ref_drag.js). The kind is one ws_ref_types()
 * tags. Pure.
 *
 * @param string     $kind  e.g. 'product', 'order', 'contact'
 * @param int|string $id
 * @param string     $label the record's name as plain text
 * @param string     $icon  a Bootstrap icon class ('bi-box-seam')
 * @return array array('token', 'label', 'icon'); empty when the kind or the
 *               id is not one
 */
function pg_list_table_ref($kind, $id, $label, $icon)
{
    $kind = (string) $kind;
    $id = (string) $id;

    if (!preg_match('/^[a-z][a-z_]{0,29}$/', $kind) || !preg_match('/^[1-9][0-9]{0,9}$/', $id)) {
        return array();
    }

    $label = trim((string) preg_replace('/\s+/u', ' ', (string) $label));

    if (function_exists('mb_substr')) {
        $label = mb_substr($label, 0, 120, 'UTF-8');
    }

    return array(
        'token' => '<#' . $kind . ':' . $id . '>',
        'label' => $label,
        'icon' => preg_match('/^bi-[a-z0-9-]{1,60}$/', (string) $icon) ? (string) $icon : '',
    );
}

/**
 * "Ask the assistant" of a row's menu (pg_list_row_menu()): opens the
 * Assistant column with the row's tag (pg_list_table_ref()) in its field.
 * Shown only on a screen with the column (body.pg-assistant-on,
 * backend.src.css).
 *
 * @return string HTML, one <li>
 */
function pg_list_row_ask_item()
{
    return '<li data-pg-ref-ask><button type="button" class="menu-item"><i class="bi bi-stars me-3" aria-hidden="true"></i>' . h(lang('Ask the assistant')) . '</button></li>';
}

/**
 * A row's menu holding its own items and "Ask the assistant"; with no item
 * of its own the whole menu is shown only where the column is.
 *
 * @param string $items the menu's own <li> rows, already escaped
 * @return string HTML
 */
function pg_list_row_ask_menu($items = '')
{
    $menu = pg_list_row_menu($items . pg_list_row_ask_item());

    return ($items === '') ? preg_replace('/^<span /', '<span data-pg-ref-ask-menu ', $menu, 1) : $menu;
}

/**
 * The answer of the rows action.
 *
 * @param array $page    pg_list_table_page()
 * @param array $columns pg_list_table_columns()
 * @return array
 */
function pg_list_table_answer(array $page, array $columns)
{
    $rows = array();

    foreach ($page['rows'] as $row) {
        $rows[] = pg_list_table_row_data($row, $columns);
    }

    $answer = array('status' => 'success', 'rows' => $rows, 'next' => $page['next']);

    if ($page['total'] !== null) {
        $answer['total'] = (int) $page['total'];

        // The moment of the count and its highest id, which a whole-list
        // selection is held to.
        if (!empty($page['counted'])) {
            $answer['now'] = (int) $page['counted'];
        }

        if (!empty($page['newest'])) {
            $answer['newest'] = (int) $page['newest'];
        }
    }

    if (!empty($page['restarted'])) {
        $answer['restarted'] = true;
    }

    return $answer;
}

/**
 * A row as table markup, its cells in the columns' order.
 *
 * @param array $row     array('id', 'class', 'cells' => key => pg_list_cell(),
 *                       'ref' => pg_list_table_ref(), optional)
 * @param array $columns pg_list_table_columns()
 * @return string
 */
function pg_list_table_row_html(array $row, array $columns)
{
    $data = pg_list_table_row_data($row, $columns);
    $output = '<tr role="row" data-pg-id="' . h($data['id']) . '"' . (($data['class'] !== '') ? ' class="' . h($data['class']) . '"' : '');

    if (isset($data['ref'])) {
        $output .= ' data-pg-ref="' . h($data['ref']['token']) . '" data-pg-ref-label="' . h($data['ref']['label'] ?? '') . '"'
            . (!empty($data['ref']['icon']) ? ' data-pg-ref-icon="' . h($data['ref']['icon']) . '"' : '');
    }

    $output .= '>';

    foreach ($data['cells'] as $key => $cell) {
        // A picture cell is marked, so the look sizes its thumbnail.
        $class = trim($cell['class'] . (($columns[$key]['align'] !== 'start') ? ' text-' . $columns[$key]['align'] : '')
            . (($columns[$key]['kind'] === 'image') ? ' pg-list-col-image' : ''));
        $output .= '<td role="cell" data-pg-col="' . h($key) . '"' . (($class !== '') ? ' class="' . h($class) . '"' : '');

        foreach ($cell['attrs'] ?? array() as $name => $value) {
            if (preg_match('/^[a-z][a-z0-9-]*$/', (string) $name)) {
                $output .= ' ' . $name . '="' . h($value) . '"';
            }
        }

        $output .= ($columns[$key]['hidden'] ? ' hidden' : '') . '>' . $cell['html'] . '</td>';
    }

    return $output . '</tr>';
}

/**
 * The aria-sort value of a column: 'ascending' or 'descending' when it
 * leads the sort, '' otherwise (the attribute belongs to one heading).
 *
 * @param array  $levels pg_list_table_levels()
 * @param string $key
 * @return string
 */
function pg_list_table_aria_sort(array $levels, $key)
{
    if (!$levels || ($levels[0]['sort'] !== (string) $key)) {
        return '';
    }

    return ($levels[0]['order'] === 'desc') ? 'descending' : 'ascending';
}

/**
 * The driver's texts, translated here; '%n' stands for a number the
 * browser writes in.
 *
 * @return array
 */
function pg_list_table_texts()
{
    return array(
        'more' => lang('Show more'),
        'loading' => lang('Loading...'),
        'failed' => lang('The list could not be loaded.'),
        'retry' => lang('Try again'),
        'loaded' => lang(array('string' => '{var:1} rows loaded', 'vars' => array('%n'))),
        // On paper, while the list goes on past the rows loaded.
        'paper' => lang(array('string' => 'This print holds {var:1} of {var:2} rows.', 'vars' => array('%n', '%t'))),
        'paperMore' => lang(array('string' => 'This print holds {var:1} rows and the list goes on.', 'vars' => array('%n'))),
        'countOne' => lang(array('string' => '{var:1} record', 'vars' => array('%n'))),
        'countMany' => lang(array('string' => '{var:1} records', 'vars' => array('%n'))),
        'selected' => lang(array('string' => '{var:1} selected', 'vars' => array('%n'))),
        'all' => lang(array('string' => 'All {var:1} rows selected', 'vars' => array('%n'))),
        // After the question of a bulk action; worded so that it holds for
        // one row and for many.
        'question' => lang(array('string' => 'Rows selected: {var:1}', 'vars' => array('%n'))),
        'clear' => lang('Clear selection'),
        'undo' => lang('Undo the previous selection'),
        'hold' => lang('Press and hold a row to select more than one'),
        'sort' => lang('Sort (Shift+click adds a level)'),
        'sortBy' => lang('Sort by'),
        'ascending' => lang('Ascending'),
        'descending' => lang('Descending'),
        'sortAsc' => lang(array('string' => '{var:1}, ascending', 'vars' => array('%s'))),
        'sortDesc' => lang(array('string' => '{var:1}, descending', 'vars' => array('%s'))),
        'sortReverse' => lang('Reverse the direction'),
        'sortRemove' => lang('Remove this sort level'),
        'sortThen' => lang('Then sort by'),
        'sortAdd' => lang('Add'),
        'sortReset' => lang('Reset the sort order'),
        'selectAll' => lang('Select all'),
        'deselectAll' => lang('Deselect all'),
        'columns' => lang('Columns'),
        'details' => lang('Details'),
        'close' => lang('Close'),
        'up' => lang('Move up'),
        'down' => lang('Move down'),
        'reset' => lang('Reset'),
        'pick' => lang('Select a row to see its details.'),
        'loadFailed' => lang('Something went wrong. Please try again.'),
        'sessionExpired' => lang('Your session has expired. Please sign in again.'),
        'quick' => lang('Quick edit'),
        'quickOn' => lang('Quick edit is on: a changed cell is saved as soon as you leave it.'),
        'quickOff' => lang('Quick edit is off.'),
        'saved' => lang('Saved'),
        'saveFailed' => lang('The change could not be saved. Check the connection and try again.'),
        'undoChange' => lang('Undo the last change'),
        'undone' => lang('The last change was undone.'),
        'apply' => lang(array('string' => 'Apply to {var:1} selected rows', 'vars' => array('%n'))),
        'applied' => lang(array('string' => '{var:1} rows changed', 'vars' => array('%n'))),
        'applyFailed' => lang(array('string' => '{var:1} rows could not be changed', 'vars' => array('%n'))),
        'export' => lang('Export this view to Excel'),
        'exportSelected' => lang('Export the selected rows to Excel'),
        'exporting' => lang('Preparing the Excel file…'),
        'exported' => lang('The Excel file is ready.'),
        'exportFailed' => lang('The Excel file could not be written.'),
        // A row whose record changed while the list was open.
        'changed' => lang('Changed'),
        'changedHint' => lang('This record changed and may no longer be in this list. Reload the page to see it.'),
        'gone' => lang('Deleted'),
        'goneHint' => lang('This record was deleted or put in the Recycle Bin.'),
        'rowOne' => lang('1 row was updated.'),
        'rowMany' => lang(array('string' => '{var:1} rows were updated.', 'vars' => array('%n'))),
    );
}

/**
 * Whether a list's bar offers "Export this view to Excel", on a PHP that
 * can write a workbook (ZipArchive): a list read in batches from the server
 * (the list_table_export action walks them), or a named list printed whole
 * (the list_table_export_ticket action, then the screen's second GET).
 *
 * @param array $source pg_list_table_source()
 * @return bool
 */
function pg_list_table_exports(array $source)
{
    if (!class_exists('ZipArchive')) {
        return false;
    }

    // A list printed whole is written by its own screen on a second GET
    // (pg_list_view_export_printed()); a server list by the action, which
    // finds it in pg_list_table_definitions().
    return empty($source['all'])
        ? (pg_list_table_definition($source['list'] ?? '') !== null)
        : (bool) preg_match('/^[a-z][a-z0-9_]{0,63}$/', (string) ($source['list'] ?? ''));
}

/**
 * The lists whose screen keeps its title without the count beside it
 * (assets/js/pg_list_table.js, headCount()): a screen whose look may not
 * change until its owner has seen the count there. None today.
 *
 * @return array list names (data-pg-list-table)
 */
function pg_list_table_no_head_count()
{
    return array();
}

/**
 * A list printed with its first batch: the headings, the rows, the empty
 * line and the live region; the column model, the list's parameters, the
 * cursor of the next batch and the count ride on data attributes for the
 * browser part (assets/js/pg_list_table.js).
 *
 * @param array  $source  pg_list_table_source()
 * @param array  $page    pg_list_table_page() of the first batch
 * @param string $label   the list's name for assistive technology
 * @param string $actions the screen's bulk action buttons for the selection
 *                        bar (markup, escaped by the screen)
 * @return string
 */
function pg_list_table_html(array $source, array $page, $label, $actions = '')
{
    $columns = $source['columns'];
    $json = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;

    $output = '<div class="pg-list-table pg-card" data-pg-list-table="' . h($source['list']) . '"'
        . (($source['records'] !== '') ? ' data-pg-records="' . h($source['records']) . '"' : '')
        . ' data-pg-list-mode="' . ($source['all'] ? 'browser' : 'server') . '"'
        . (!empty($source['printed']) ? ' data-pg-list-printed="1"' : '')
        . (!empty($source['ids_field']) ? ' data-pg-list-ids-field="' . h($source['ids_field']) . '"' : '')
        . ' data-pg-list-columns="' . h((string) json_encode(pg_list_table_client_columns($columns), $json)) . '"'
        . ' data-pg-list-params="' . h((string) json_encode((object) $source['params_out'], $json)) . '"'
        . ' data-pg-list-sort="' . h(pg_list_sort_value($source['levels'])) . '"'
        . ' data-pg-list-next="' . h((string) $page['next']) . '"'
        // Empty while the rows are not counted: the screen says it later
        // ('pg-list-table:counted' of assets/js/pg_list_table.js).
        . ' data-pg-list-total="' . (($page['total'] === null) ? '' : (int) $page['total']) . '"'
        // The server's clock, so a whole-list selection's moment is read on it.
        . ' data-pg-list-now="' . (int) ($page['counted'] ?? time()) . '"'
        . (!empty($page['newest']) ? ' data-pg-list-newest="' . (int) $page['newest'] . '"' : '')
        . (in_array((string) $source['list'], pg_list_table_no_head_count(), true) ? ' data-pg-list-head-count="0"' : '')
        . ' data-pg-list-user="' . (defined('USER_ID') ? (int) USER_ID : 0) . '"'
        . ' data-pg-list-texts="' . h((string) json_encode(pg_list_table_texts(), $json)) . '"'
        . ($source['edit'] ? pg_list_edit_table($source['edit']['url'], $source['edit']['columns']) : '')
        . (($source['edit'] && !empty($source['edit_on'])) ? ' data-pg-edit-on="1"' : '') . '>';

    // The bar stays above the rows: the selection's count and bulk actions
    // while rows are selected, the columns menu and the details switch
    // always (quick edit and columns as icon buttons, Details by its name). The rows scroll in their own box under a sticky heading row,
    // so the list fills the window; the details panel stands beside them.
    $output .= '<div class="pg-list-table-bar is-empty"><span class="pg-list-table-count" aria-live="polite"></span>'
        . '<span class="pg-list-table-actions">' . $actions . '</span>'
        . '<span class="pg-list-table-tools">'
        . ($source['edit'] ? '<button type="button" class="pg-icon-button pg-icon-button-sm pg-list-table-quick" aria-pressed="false" aria-keyshortcuts="F2"'
            . ' aria-label="' . h(lang('Quick edit')) . '" title="' . h(lang('Quick edit')) . ' (F2)">'
            . '<i class="bi bi-pencil-square" aria-hidden="true"></i></button>' : '')
        . (pg_list_table_exports($source) ? '<button type="button" class="pg-icon-button pg-icon-button-sm pg-list-table-export"'
            . ' aria-label="' . h(lang('Export this view to Excel')) . '" title="' . h(lang('Export this view to Excel')) . '">'
            . '<i class="bi bi-file-earmark-excel" aria-hidden="true"></i></button>' : '')
        // Fixed: the card's overflow would cut the menu under a short list.
        . '<span class="pg-menu-wrap"><button type="button" class="pg-icon-button pg-icon-button-sm pg-list-table-columns" data-bs-toggle="menu" data-bs-strategy="fixed" data-bs-auto-close="outside" aria-expanded="false"'
        . ' aria-label="' . h(lang('Columns')) . '" title="' . h(lang('Columns')) . '">'
        . '<i class="bi bi-layout-three-columns" aria-hidden="true"></i></button>'
        . '<div class="menu pg-menu-end pg-list-table-columns-menu"></div></span>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-list-table-details-switch" aria-pressed="false">'
        . '<i class="bi bi-layout-sidebar-reverse" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Details')) . '</span></button>'
        . '</span></div>';
    $output .= '<div class="pg-list-table-body">';
    $output .= '<div class="pg-list-table-scroll" tabindex="-1">';
    $output .= '<table class="table pg-list-table-grid" role="table" aria-label="' . h($label) . '">';
    $output .= '<thead role="rowgroup"><tr role="row">';

    foreach ($columns as $key => $column) {
        $class = 'pg-list-col-' . $column['kind'] . (($column['align'] !== 'start') ? ' text-' . $column['align'] : '');
        $aria_sort = pg_list_table_aria_sort($source['levels'], $key);

        $output .= '<th role="columnheader" scope="col" data-pg-col="' . h($key) . '" class="' . h($class) . '"'
            . ($column['sortable'] ? ' data-pg-sortable="1"' : '')
            . (($aria_sort !== '') ? ' aria-sort="' . $aria_sort . '"' : '')
            . (($column['width'] !== '') ? ' style="width: ' . h($column['width']) . '"' : '')
            . ($column['hidden'] ? ' hidden' : '')
            . '>' . h($column['heading']) . '</th>';
    }

    $output .= '</tr></thead><tbody role="rowgroup">';

    foreach ($page['rows'] as $row) {
        $output .= pg_list_table_row_html($row, $columns);
    }

    $output .= '</tbody></table>';
    $output .= '<p class="pg-list-table-empty fg-secondary"' . ($page['rows'] ? ' hidden' : '') . '>' . ((($source['empty'] ?? '') !== '') ? $source['empty'] : h(lang('No records found.'))) . '</p>';
    $output .= '<div class="pg-list-table-foot"></div></div>';
    $output .= '<aside class="pg-list-table-details" aria-label="' . h(lang('Details')) . '" hidden>'
        . '<div class="pg-list-table-details-head"><strong>' . h(lang('Details')) . '</strong>'
        . '<button type="button" class="pg-icon-button pg-icon-button-sm pg-list-table-details-close" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>'
        . '<div class="pg-list-table-details-body"></div></aside></div>';
    $output .= '<div class="visually-hidden" aria-live="polite" data-pg-list-live></div>';

    if (!empty($source['ids_field'])) {
        $output .= '<span class="pg-list-table-ids" hidden></span>';
    }

    return $output . '</div>';
}

/**
 * Record ids from a request: whole numbers above 0, each once, at most
 * $max of them.
 *
 * @param mixed $value
 * @param int   $max
 * @return array|null list of ints, or null when there are more than $max
 */
function pg_list_table_ids($value, $max)
{
    $ids = array();

    foreach (is_array($value) ? $value : array() as $id) {
        if ((is_int($id) || (is_string($id) && ctype_digit($id))) && ((int) $id > 0) && ((string) (int) $id === (string) $id)) {
            $ids[(int) $id] = (int) $id;
        }
    }

    return (count($ids) > $max) ? null : array_values($ids);
}

/**
 * A selection as the browser sends it, checked: either the rows picked one
 * by one, array('ids' => [...]), or the whole list by its condition,
 * array('condition' => array('search' => the search box, 'params' => the
 * list's parameters), 'except' => ids left out, 'as_of' => Unix time the
 * list's rows were counted, 'up_to' => the highest id counted, sent by a
 * list without a creation time). A condition never reaches past its moment:
 * rows created later are not in it.
 *
 * @param mixed $input the decoded request value
 * @param int   $now   the current Unix time
 * @param int   $max   the most ids a list of ids or exceptions may hold
 * @return array|null array('mode' => 'ids', 'ids') or array('mode' =>
 *                    'condition', 'search', 'params', 'except', 'as_of',
 *                    'up_to' when one was sent),
 *                    or null when it is not a selection
 */
function pg_list_table_selection_parse($input, $now, $max = PG_LIST_SELECTION_MAX)
{
    if (!is_array($input)) {
        return null;
    }

    if (array_key_exists('ids', $input)) {
        $ids = pg_list_table_ids($input['ids'], $max);

        return ($ids === null) ? null : array('mode' => 'ids', 'ids' => $ids);
    }

    if (!isset($input['condition']) || !is_array($input['condition'])) {
        return null;
    }

    $except = pg_list_table_ids($input['except'] ?? array(), $max);
    $as_of = $input['as_of'] ?? null;

    if (($except === null) || !(is_int($as_of) || (is_string($as_of) && ctype_digit($as_of))) || ((int) $as_of <= 0)) {
        return null;
    }

    $search = $input['condition']['search'] ?? '';
    $params = $input['condition']['params'] ?? array();
    $up_to = pg_list_table_ids(array($input['up_to'] ?? null), 1);

    return array(
        'mode' => 'condition',
        'search' => is_scalar($search) ? (string) $search : '',
        'params' => is_array($params) ? $params : array(),
        'except' => $except,
        'as_of' => min((int) $as_of, (int) $now),
    ) + ($up_to ? array('up_to' => $up_to[0]) : array());
}

/**
 * The condition a selection adds to its list's own: the ids picked, or the
 * list's search, less the exceptions, up to the moment of the selection.
 * The list's own WHERE, with the user's rights, always comes first, so a
 * picked id the user may not reach is never in it.
 *
 * @param array $source    pg_list_table_source(), built from the
 *                         selection's parameters
 * @param array $selection pg_list_table_selection_parse()
 * @return array array('sql', 'params')
 */
function pg_list_table_selection_where(array $source, array $selection)
{
    if ($selection['mode'] === 'ids') {
        if (!$selection['ids']) {
            return array('sql' => '(1 = 0)', 'params' => array());
        }

        return array(
            'sql' => $source['id'] . ' IN (' . implode(', ', array_fill(0, count($selection['ids']), '?')) . ')',
            'params' => $selection['ids'],
        );
    }

    $parts = array();
    $params = array();
    $search = pg_list_table_search_where($source, pg_list_table_search_terms($source, $selection['search']));

    if ($search['sql'] !== '') {
        $parts[] = $search['sql'];
        $params = $search['params'];
    }

    if ($selection['except']) {
        $parts[] = $source['id'] . ' NOT IN (' . implode(', ', array_fill(0, count($selection['except']), '?')) . ')';
        $params = array_merge($params, $selection['except']);
    }

    if ($source['created'] !== '') {
        $parts[] = '(' . $source['created'] . ' <= ?)';
        $params[] = $selection['as_of'];
    } elseif (!empty($selection['up_to'])) {
        $parts[] = '(' . $source['id'] . ' <= ?)';
        $params[] = $selection['up_to'];
    }

    return array('sql' => $parts ? implode(' AND ', $parts) : '(1 = 1)', 'params' => $params);
}

/**
 * The ids a selection stands for, read with the list's own query and the
 * user's rights, lowest first.
 *
 * @param array $source    pg_list_table_source()
 * @param array $selection pg_list_table_selection_parse()
 * @param int   $limit     the most ids handed back
 * @return array|false array('ids' => list of ints, 'more' => true when
 *                     the selection holds more than $limit) or false when
 *                     the query failed
 */
function pg_list_table_selected_ids(array $source, array $selection, $limit = PG_LIST_SELECTION_MAX)
{
    $limit = max(1, (int) $limit);
    $where = pg_list_table_selection_where($source, $selection);

    $result = db_q(
        'SELECT DISTINCT ' . $source['id'] . ' AS pg_lt_id FROM ' . pg_list_table_from_for($source, $source['id'] . ' ' . $source['where'] . ' ' . $where['sql'])
        . ' WHERE (' . $source['where'] . ') AND ' . $where['sql']
        . ' ORDER BY pg_lt_id LIMIT ' . ($limit + 1),
        array_merge($source['from_params'], $source['params'], $where['params']));

    if (!$result) {
        return false;
    }

    $ids = array();

    while ($row = mysqli_fetch_row($result)) {
        $ids[] = (int) $row[0];
    }

    $more = count($ids) > $limit;

    return array('ids' => array_slice($ids, 0, $limit), 'more' => $more);
}

/**
 * The lists a screen prints whole without a rows action (browser mode):
 * their sort is kept in the session by the list_table_sort action
 * (pg_list_table_printed_sort()). A list joins this table in the step that
 * moves its screen.
 *
 * @return array list names, as pg_list_state() keys them
 */
function pg_list_table_printed_lists()
{
    return array(
        'view_menus',
        'view_shipping_methods',
        'view_styles', 'view_themes', 'view_design_files', 'view_containers',
        'view_regions_all_ad_regions', 'view_regions_all_login_regions', 'view_regions_all_dynamic_regions',
        'view_regions_all_designer_regions', 'view_regions_all_common_regions', 'view_ads', 'view_fields',
        'view_product_attributes', 'view_cart_quotes', 'view_returns', 'view_subscriptions', 'edit_subscriptions',
        'view_arrival_dates', 'view_ship_date_adjustments', 'view_order_reports',
        'view_countries', 'view_states', 'view_zones', 'view_tax_zones', 'view_currencies', 'view_markets', 'view_referral_sources',
        'view_contact_groups', 'view_calendars', 'view_calendar_event_locations', 'view_auto_dialogs',
        'view_email_campaigns', 'view_email_campaign_history', 'view_email_campaign_profiles', 'view_sms_campaigns', 'view_visitor_reports',
        'backups', 'cloudflare_dns', 'database_engine',
        'erp_invoices', 'erp_cash', 'erp_inbox', 'erp_accountant_sales', 'erp_accountant_purchases',
        'erp_account_sync_differ', 'erp_account_sync_provider_only', 'erp_account_sync_erp_only',
        'erp_account_sync_same', 'erp_account_sync_ignored',
        'view_offers',
        'view_bookings', 'view_products_variant_sets',
        'view_courses', 'edit_course_learners',
        'view_supplier_feeds',
        'workspace_wtables',
        'messages_automatic',
        'view_application_programs',
        'view_queue_places',
        'view_volunteer_programmes', 'volunteer_applications', 'volunteer_people',
        'privacy_requests',
        'delivery_problems',
        'view_pick_waves',
    );
}

/**
 * A second line of a cell that only the phone card shows (below 768 px): a
 * word that stands in another column of the wide table, which the card has
 * no room for. The file (pg_list_view_export_text()) leaves it out. The
 * browser's sort reads a cell's text, so a cell of a printed list with such
 * a line names its data-pg-sort-value.
 *
 * @param string $html The line, already escaped, with no <div> in it (the
 *                     file cuts at the first closing one); '' prints nothing.
 *
 * @return string
 */
function pg_list_cell_phone_line($html)
{
    return ((string) $html === '') ? '' : '<div class="md:d-none">' . $html . '</div>';
}

/**
 * A small list printed whole: the browser sorts and searches it itself
 * (browser mode), so no SQL comes with it. The screen reads its records with
 * its own query and rights and hands the rows over already built.
 *
 * Every column sorts in the browser unless its spec says 'sortable' =>
 * false, or it is an actions or image column; a cell can carry the value it
 * sorts by in a data-pg-sort-value attribute (pg_list_cell()'s attributes),
 * e.g. a Unix time behind a relative date.
 *
 * @param array $spec 'list' (the list's name, its pg_list_state() key and
 *                    one of pg_list_table_printed_lists()), 'columns'
 *                    (key => spec as pg_list_table_column() takes it, without
 *                    'sort'), 'levels' (the sort, e.g. pg_list_state()'s
 *                    'sorts'), 'rows' (list of array('id', 'class', 'cells'
 *                    => key => pg_list_cell())), 'edit' (quick edit, as
 *                    pg_list_table_source() takes it), 'ids_field' (the
 *                    name of the form field the selected ids are posted in,
 *                    e.g. 'styles[]', for a screen whose bulk endpoint reads
 *                    a list of ids: the driver keeps one hidden field per
 *                    selected row inside the list)
 * @return array array('source' => pg_list_table_source(), 'page' => the
 *               page pg_list_table_html() prints)
 */
function pg_list_table_printed(array $spec)
{
    $specs = isset($spec['columns']) && is_array($spec['columns']) ? $spec['columns'] : array();
    $source = pg_list_table_source(array(
        'list' => $spec['list'] ?? '',
        'columns' => $specs,
        'all' => true,
        'edit' => $spec['edit'] ?? null,
        'records' => $spec['records'] ?? '',
    ));

    foreach ($source['columns'] as $key => $column) {
        $own = is_array($specs[$key] ?? null) ? $specs[$key] : array();

        $source['columns'][$key]['sort'] = '';
        $source['columns'][$key]['sortable'] = !in_array($column['kind'], array('actions', 'image'), true)
            && (!array_key_exists('sortable', $own) || !empty($own['sortable']));
    }

    $source['levels'] = pg_list_table_levels(isset($spec['levels']) && is_array($spec['levels']) ? $spec['levels'] : array(), $source['columns']);
    $source['printed'] = in_array($source['list'], pg_list_table_printed_lists(), true);
    $source['ids_field'] = (isset($spec['ids_field']) && is_string($spec['ids_field']) && preg_match('/^[a-z][a-z0-9_]*(\[\])?$/', $spec['ids_field'])) ? $spec['ids_field'] : '';
    $rows = array_values(isset($spec['rows']) && is_array($spec['rows']) ? $spec['rows'] : array());

    // "Export this view to Excel": the screen's second GET carries the
    // session's ticket; for this list the file is sent and the request ends.
    if (isset($_GET['pg_list_view_export']) && is_string($_GET['pg_list_view_export'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
        pg_list_view_export_printed($source, $rows);
    }

    return array(
        'source' => $source,
        'page' => array('rows' => $rows, 'next' => null, 'total' => count($rows), 'restarted' => false),
    );
}

/**
 * The sort codes of a printed list for pg_list_state() and
 * pg_list_sort_menu(): every column that sorts in the browser, keyed by
 * itself, with its heading.
 *
 * @param array $columns key => spec, as pg_list_table_printed() takes them
 * @return array key => heading
 */
function pg_list_table_printed_sort_columns(array $columns)
{
    $sort_columns = array();

    foreach ($columns as $key => $spec) {
        $kind = (string) ($spec['kind'] ?? 'text');

        if (in_array($kind, array('actions', 'image'), true) || (array_key_exists('sortable', $spec) && empty($spec['sortable']))) {
            continue;
        }

        $sort_columns[$key] = (string) ($spec['heading'] ?? '');
    }

    return $sort_columns;
}

/**
 * Keeps the sort a printed list was given by a heading click in the
 * browser, the way pg_list_state() keeps a list's sort, so the screen comes
 * back sorted the same way. pg_list_state() checks every level against the
 * screen's own columns when it reads them, so only the list's name and the
 * form of the keys are checked here.
 *
 * @param mixed $list  one of pg_list_table_printed_lists()
 * @param mixed $value the sort as the address carries it, e.g.
 *                     'name:asc,created:desc' (pg_list_sort_value())
 * @return bool false when the list or the sort was refused
 */
function pg_list_table_printed_sort($list, $value)
{
    if (!is_string($list) || !in_array($list, pg_list_table_printed_lists(), true) || !is_string($value) || ($value === '')) {
        return false;
    }

    $levels = array();

    foreach (array_slice(explode(',', $value), 0, 5) as $item) {
        $parts = explode(':', trim($item), 2);
        $key = trim($parts[0]);

        if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key)) {
            return false;
        }

        if (!isset($levels[$key])) {
            $levels[$key] = array('sort' => $key, 'order' => (strtolower(trim($parts[1] ?? '')) === 'desc') ? 'desc' : 'asc');
        }
    }

    $levels = array_values($levels);
    $kept = $levels[0];

    if (count($levels) > 1) {
        $kept['then'] = array_slice($levels, 1);
    }

    $_SESSION['software']['list_state'][$list] = $kept;

    return true;
}

/**
 * The search box of a list in the screen's toolbar: the driver hears it by
 * the list's name (data-pg-list-search).
 *
 * @param string $list the list's name, as the source gives it
 * @return string
 */
function pg_list_table_search_box($list)
{
    return '<label class="form-control form-control-sm form-adorn rounded-pill pg-toolbar-search">'
        . '<span class="form-adorn-text" aria-hidden="true"><i class="bi bi-search"></i></span>'
        . '<input type="search" class="form-ghost" data-pg-list-search="' . h($list) . '" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '">'
        . '</label>';
}

/**
 * A date cell of a printed list: the relative time and who made the change,
 * sorted by the time itself. A view exported to Excel holds the moment (no
 * "by <user>"), or an empty cell when the time is not known.
 *
 * @param mixed  $timestamp Unix seconds
 * @param string $username  '' when not known
 * @return array pg_list_cell()
 */
function pg_list_table_when_cell($timestamp, $username = '')
{
    return pg_list_cell_export(pg_list_cell(pg_list_when($timestamp, (string) $username), 'align-middle', array('data-pg-sort-value' => (int) $timestamp)), 'datetime', pg_list_export_time($timestamp));
}

/**
 * A yes/no cell of a printed list: a check mark that says Yes, or nothing;
 * sorted by 1 or 0. A view exported to Excel holds Yes or an empty cell.
 *
 * @param mixed $on
 * @return array pg_list_cell()
 */
function pg_list_table_check_cell($on)
{
    $cell = pg_list_cell($on ? '<span class="material-icons" role="img" aria-label="' . h(lang('Yes')) . '">task_alt</span>' : '',
        'align-middle', array('data-pg-sort-value' => $on ? 1 : 0));

    return pg_list_cell_export($cell, 'text', $on ? lang('Yes') : '');
}

/**
 * A row's "More actions" menu: the three-dot toggle and its menu, for the
 * actions cell of a list.
 *
 * The actions cell, the list's scroll box and its card all clip their
 * overflow, so an absolutely placed menu showed only its top edge. Floating
 * UI with the fixed strategy places it against the window instead: it opens
 * whole below the button, or above it on the last rows, and stays inside the
 * window's edges. The menu stays in the row's markup, so its submit buttons
 * still post the list's form. Each sticky actions cell is a layer of its
 * own, so the wrapper carries .menu-wrapper: the list's rule for an actions
 * cell holding an open menu lifts that cell over the rows below it.
 *
 * @param string $items the menu's <li> rows, already escaped
 * @return string HTML
 */
function pg_list_row_menu($items)
{
    return '<span class="pg-menu-wrap menu-wrapper"><button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="menu" data-bs-placement="bottom-end" data-bs-strategy="fixed" aria-expanded="false" aria-label="' . h(lang('More actions')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
        . '<ul class="menu">' . $items . '</ul></span>';
}

/**
 * The SEO column of a list: its heading, a narrow width and the score it
 * sorts by. The bar sits in this column of its own, never under the
 * record's name, so rows keep one height.
 *
 * @param string $sort the SQL expression of the score ('' when the list
 *                     does not sort by it)
 * @return array spec, as pg_list_table_column() takes it
 */
function pg_list_table_seo_column($sort)
{
    return array('heading' => lang('SEO'), 'width' => '7.5rem', 'kind' => 'badge', 'sort' => (string) $sort);
}

/**
 * The SEO column's cell: the score bar with its number. A click selects the
 * row and loads the record's analysis into the Details panel under this
 * column's line (data-pg-details-load, pg_list_table.js); a fresh analysis
 * redraws the bar (data-pg-seo-bar). The link's label is the only one: a
 * title on the bar inside it would open a second box over the first. Needs
 * seo.php. In an Excel export the score is a number.
 *
 * @param string $type 'page' or 'product'
 * @param int    $id
 * @param array  $row  the record with seo_score, seo_flags and
 *                     seo_analysis_current
 * @return array pg_list_cell()
 */
function pg_list_table_seo_cell($type, $id, array $row)
{
    $key = $type . ':' . (int) $id;
    $url = 'get_seo_analysis.php?type=' . rawurlencode($type) . '&amp;id=' . (int) $id . get_token_query_string_field() . '&amp;fragment=checklist';

    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    $scored = pg_seo_row_scored($row);
    $name = h(pg_seo_link_name($row));
    $cell = pg_list_cell('<a href="javascript:void(0)" class="pg-list-table-seo text-decoration-none no-popover" data-bs-toggle="tooltip" data-pg-seo-bar="' . h($key) . '"'
        . ' aria-label="' . $name . '" title="' . $name . '" data-pg-details-load="' . $url . '">'
        . pg_seo_render_bar($row, false) . '</a>',
        'align-middle', array('data-pg-sort-value' => $scored ? (int) $row['seo_score'] : -1));

    // The score is a number in an Excel export; a record not scored yet
    // keeps its dash.
    return $scored ? pg_list_cell_export($cell, 'number', (int) $row['seo_score']) : $cell;
}
