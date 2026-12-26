<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ERP's Delivery Notes list (erp_waybills.php), read from the server a
 * batch at a time by the list table driver (includes/fn/list_table.php). One
 * source, pg_erp_waybill_list_source(), serves the screen, the driver's
 * list_table_rows action and the Excel export alike.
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
 * The status filter's choices.
 *
 * @return array filter => label
 */
function pg_erp_waybill_list_filters()
{
    return array(
        'open' => lang('Not yet invoiced'),
        'drafted' => lang('Invoice drafted'),
        'invoiced' => lang('Invoiced'),
        'cancelled' => lang('Cancelled'),
    );
}

/**
 * The filter asked for, '' for every note.
 *
 * @param mixed $filter
 * @return string
 */
function pg_erp_waybill_list_filter($filter)
{
    return (is_string($filter) && isset(pg_erp_waybill_list_filters()[$filter])) ? $filter : '';
}

/**
 * The words of a note's status pill.
 *
 * @return array state (pg_erp_waybill_list_state_sql()) => label
 */
function pg_erp_waybill_list_states()
{
    return pg_erp_waybill_list_filters() + array(
        'outside' => lang('Invoiced outside Pinegrap'),
        'sent_again' => lang('Sent again: waits for no invoice'),
        'before' => lang('Before the books start'),
    );
}

/**
 * The state a row shows, the SQL twin of erp_waybill_invoice_state() and,
 * for a note without an invoice, of erp_order_kept_out(). The invoice's state
 * is read through the join: a note whose invoice was cancelled, or whose
 * draft was thrown away, is back to waiting.
 *
 * @param string $outside erp_order_outside_sql('o')
 * @param string $before  erp_order_before_books_sql('o')
 * @param string $again   erp_order_sent_again_sql('o')
 * @return string
 */
function pg_erp_waybill_list_state_sql($outside, $before, $again = '(1 = 0)')
{
    return "CASE WHEN w.status = 'cancelled' THEN 'cancelled'
        WHEN i.id IS NOT NULL AND i.status = 'draft' THEN 'drafted'
        WHEN i.id IS NOT NULL AND i.status <> 'cancelled' THEN 'invoiced'
        WHEN o.id IS NOT NULL AND " . $outside . " THEN 'outside'
        WHEN o.id IS NOT NULL AND " . $again . " THEN 'sent_again'
        WHEN o.id IS NOT NULL AND " . $before . " THEN 'before'
        ELSE 'open' END";
}

/**
 * The condition of a filter. A note whose invoice is still a draft is neither
 * waiting nor invoiced, and a note of an order kept out is not waiting either.
 *
 * @param string $filter pg_erp_waybill_list_filter()
 * @param string $state  pg_erp_waybill_list_state_sql()
 * @return string
 */
function pg_erp_waybill_list_where($filter, $state)
{
    return ($filter === '') ? '1 = 1' : '(' . $state . ") = '" . $filter . "'";
}

/**
 * What the text cells show, as SQL. A question mark in a translated word is
 * left out: db_q() would read it as a placeholder.
 *
 * @return array column key => SQL
 */
function pg_erp_waybill_list_text_sql()
{
    $word = function ($text) {
        return "'" . escape(str_replace('?', '', $text)) . "'";
    };
    $account = "IF(TRIM(w.account_title) <> '', w.account_title, COALESCE(a.title, ''))";

    return array(
        'account' => $account,
        'ship_to' => "IF(TRIM(w.ship_to_title) <> '' AND TRIM(w.ship_to_title) <> TRIM(" . $account . "),
            CONCAT(TRIM(w.ship_to_title), IF(TRIM(w.ship_to_city) <> '', CONCAT(', ', TRIM(w.ship_to_city)), '')), TRIM(w.ship_to_city))",
        'order' => "CASE WHEN w.order_id = 0 THEN ''
            WHEN o.id IS NULL THEN CONCAT('#', w.order_id, ' ', " . $word(lang('(deleted)')) . ")
            ELSE COALESCE(CAST(o.order_number AS CHAR), CONCAT('#', o.id)) END",
        'invoice' => "CASE WHEN i.id IS NULL OR i.status = 'cancelled' THEN ''
            WHEN i.status = 'draft' THEN " . $word(lang('Draft')) . '
            ELSE i.full_number END',
    );
}

/** How many lines a note has, as SQL. */
function pg_erp_waybill_list_lines_sql()
{
    return '(SELECT COUNT(*) FROM erp_waybill_items l WHERE l.waybill_id = w.id)';
}

/**
 * The list's columns; each sorts by what its cell shows.
 *
 * @param string $state pg_erp_waybill_list_state_sql()
 * @return array key => spec
 */
function pg_erp_waybill_list_columns($state)
{
    $text = pg_erp_waybill_list_text_sql();

    return array(
        'number' => array('heading' => lang('Document Number'), 'kind' => 'link', 'sort' => pg_commerce_list_text_sort_sql('w.full_number')),
        'date' => array('heading' => lang('Date'), 'kind' => 'date', 'sort' => 'w.issue_date'),
        'ship_date' => array('heading' => lang('Shipment Date'), 'kind' => 'date', 'sort' => 'w.ship_date', 'card' => true),
        'account' => array('heading' => lang('Account'), 'sort' => pg_commerce_list_text_sort_sql($text['account']), 'card' => true),
        'ship_to' => array('heading' => lang('Delivered to'), 'sort' => pg_commerce_list_text_sort_sql($text['ship_to']), 'card' => true),
        'carrier' => array('heading' => lang('Carrier'), 'sort' => pg_commerce_list_text_sort_sql('w.carrier_title')),
        'lines' => array('heading' => lang('Lines'), 'kind' => 'number', 'sort' => pg_erp_waybill_list_lines_sql()),
        // By the number, not by its digits as text. An order without a
        // number, or gone, comes before the numbered ones by its id.
        'order' => array('heading' => lang('Order'), 'sort' => '(CASE WHEN w.order_id = 0 THEN NULL
            WHEN o.id IS NULL OR o.order_number IS NULL THEN CAST(w.order_id AS SIGNED) - 4294967296
            ELSE CAST(o.order_number AS SIGNED) END)'),
        'invoice' => array('heading' => lang('Invoice'), 'sort' => pg_commerce_list_text_sort_sql($text['invoice'])),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'sort' => pg_list_label_order($state, pg_erp_waybill_list_states()), 'card' => true),
        'actions' => array('heading' => lang('Action'), 'kind' => 'actions'),
    );
}

/** The sort a first visit opens with: the newest note first. */
function pg_erp_waybill_list_default_sort()
{
    return array('sort' => 'date', 'order' => 'desc');
}

/**
 * A searched word when a day written in digits can hold it, else ''. Pure.
 *
 * @param mixed $term
 * @return string
 */
function pg_erp_waybill_list_day_term($term)
{
    return preg_match('/^[0-9\/]{1,10}$/', (string) $term) ? (string) $term : '';
}

/**
 * A searched word when a count of lines can hold it, else ''. Pure.
 *
 * @param mixed $term
 * @return string
 */
function pg_erp_waybill_list_count_term($term)
{
    return preg_match('/^[0-9]{1,5}$/', (string) $term) ? (string) $term : '';
}

/**
 * What the search reads: the cells as they are shown, hidden columns too.
 *
 * @param string $state pg_erp_waybill_list_state_sql()
 * @return array pg_list_table_source()'s 'search'
 */
function pg_erp_waybill_list_search($state)
{
    $text = pg_erp_waybill_list_text_sql();
    // As prepare_form_data_for_output() writes a day.
    $format = (DATE_FORMAT === 'month_day') ? '%c/%e/%Y' : '%e/%c/%Y';
    $day = function ($column) use ($format) {
        return array('expr' => 'DATE_FORMAT(' . $column . ", '" . $format . "')", 'term' => 'pg_erp_waybill_list_day_term');
    };

    return array(
        'columns' => array_merge(array(
            'w.full_number',
            $day('w.issue_date'),
            $day('w.ship_date'),
            pg_name_search_column($text['account']),
            pg_name_search_column($text['ship_to']),
            pg_name_search_column('w.carrier_title'),
            array('expr' => pg_erp_waybill_list_lines_sql(), 'term' => 'pg_erp_waybill_list_count_term'),
            $text['order'],
            $text['invoice'],
        ), pg_commerce_list_letter_i_search(array($text['account'], $text['ship_to'], 'w.carrier_title'))),
        'labels' => array(array('expr' => $state, 'labels' => pg_erp_waybill_list_states())),
    );
}

/**
 * The rows of a batch.
 *
 * @param array  $waybills records of pg_erp_waybill_list_source()'s read
 * @param string $back     the list's address, for a note's back arrow
 * @return array rows for the list table driver
 */
function pg_erp_waybill_list_rows(array $waybills, $back)
{
    $list_rows = array();
    $books_start_time = erp_books_start_time(erp_books_start_date());

    foreach ($waybills as $waybill) {
        $id = (int) $waybill['id'];
        $is_cancelled = ((string) $waybill['status'] === 'cancelled');
        $invoice_state = erp_waybill_invoice_state($waybill);

        if ($is_cancelled) {
            $output_state = pg_pill(lang('Cancelled'), 'danger');
        } elseif ($invoice_state === 'invoiced') {
            $output_state = pg_pill(lang('Invoiced'), 'success');
        } elseif ($invoice_state === 'draft') {
            $output_state = pg_pill(lang('Invoice drafted'), 'warning');
        } else {
            $kept_out = erp_order_kept_out($waybill, $books_start_time);
            $output_state = ($kept_out === 'invoiced_outside')
                ? pg_pill(lang('Invoiced outside Pinegrap'))
                : (($kept_out === 'before_books') ? pg_pill(lang('Before the books start'))
                    : (($kept_out === 'sent_again') ? pg_pill(lang('Sent again: waits for no invoice')) : pg_pill(lang('Not yet invoiced'), 'primary')));
        }

        $output_invoice = '';
        if ((int) $waybill['invoice_id'] > 0 && $invoice_state !== 'none') {
            $output_invoice = ($invoice_state === 'draft')
                ? '<a href="edit_erp_invoice_draft.php?id=' . (int) $waybill['invoice_id'] . '" class="fst-italic">' . lang('Draft') . '</a>'
                : '<a href="edit_erp_invoice.php?id=' . (int) $waybill['invoice_id'] . '">' . h($waybill['invoice_number']) . '</a>';
        }

        $output_order = erp_order_link_html($waybill['order_id'], $waybill['order_number'], $waybill['order_exists'] !== null);

        $account_title = erp_waybill_account_title($waybill);
        $ship_to = trim((string) $waybill['ship_to_city']);
        if (trim((string) $waybill['ship_to_title']) !== '' && trim((string) $waybill['ship_to_title']) !== trim($account_title)) {
            $ship_to = trim((string) $waybill['ship_to_title']) . (($ship_to !== '') ? ', ' . $ship_to : '');
        }

        $list_rows[] = array(
            'id' => $id,
            'class' => $is_cancelled ? 'fg-secondary' : '',
            'cells' => erp_list_export_waybill(array(
                'number' => pg_list_cell('<a href="' . h('edit_erp_waybill.php?id=' . $id . '&send_to=' . urlencode($back)) . '" class="pg-link-body-emphasis" data-pg-open>' . h($waybill['full_number']) . '</a>', 'align-middle text-nowrap', array('data-pg-sort-value' => (string) $waybill['full_number'])),
                'date' => pg_list_cell(h(prepare_form_data_for_output($waybill['issue_date'], 'date')), 'align-middle text-nowrap', array('data-pg-sort-value' => (string) $waybill['issue_date'])),
                'ship_date' => pg_list_cell(h(prepare_form_data_for_output($waybill['ship_date'], 'date')), 'align-middle text-nowrap', array('data-pg-sort-value' => (string) $waybill['ship_date'])),
                'account' => pg_list_cell(h($account_title), 'align-middle text-nowrap text-truncate'),
                'ship_to' => pg_list_cell(h($ship_to), 'align-middle text-nowrap text-truncate'),
                'carrier' => pg_list_cell(h($waybill['carrier_title']), 'align-middle text-nowrap text-truncate'),
                'lines' => pg_list_cell((string) (int) $waybill['line_count'], 'align-middle', array('data-pg-sort-value' => (int) $waybill['line_count'])),
                'order' => pg_list_cell($output_order),
                'invoice' => pg_list_cell($output_invoice),
                'status' => pg_list_cell($output_state),
                'actions' => pg_list_cell(erp_drawer_button($id)),
            ), $waybill),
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
 *                    open the list
 */
function pg_erp_waybill_list_source($user, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');

    if (!pg_erp_account_list_allowed($user)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/drawer.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');

    $filter = pg_erp_waybill_list_filter(is_array($params) ? ($params['filter'] ?? '') : '');
    $state = pg_erp_waybill_list_state_sql(erp_order_outside_sql('o'), erp_order_before_books_sql('o'), erp_order_sent_again_sql('o'));
    $columns = pg_erp_waybill_list_columns($state);
    $list_state = pg_list_state('erp_waybills', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_erp_waybill_list_default_sort());
    // The rows after the first batch are built by another address, so the way
    // back is written out instead of read from the request.
    $back = PATH . SOFTWARE_DIRECTORY . '/erp_waybills.php' . (($filter !== '') ? '?filter=' . $filter : '');

    return pg_list_table_source(array(
        'list' => 'erp_waybills',
        'columns' => $columns,
        'from' => 'erp_waybills w',
        // Each joined by its key, so a note stays one row.
        'joins' => array(
            'a' => 'LEFT JOIN erp_accounts a ON a.id = w.account_id',
            'o' => 'LEFT JOIN orders o ON o.id = w.order_id',
            'i' => 'LEFT JOIN erp_invoices i ON i.id = w.invoice_id',
        ),
        'where' => pg_erp_waybill_list_where($filter, $state),
        'id' => 'w.id',
        'id_order' => 'desc',
        'select' => 'w.*, a.title AS live_account_title, o.order_number, o.id AS order_exists, o.order_date, '
            . (erp_invoiced_outside_ready() ? 'o.erp_invoiced_outside' : '0') . ' AS erp_invoiced_outside, '
            . (pg_schema_has('orders', 'follows_kind') ? 'o.follows_kind' : "''") . ' AS follows_kind,
            i.full_number AS invoice_number, i.status AS invoice_status, ' . pg_erp_waybill_list_lines_sql() . ' AS line_count',
        'search' => pg_erp_waybill_list_search($state),
        'levels' => $list_state['sorts'],
        'rows' => function ($records) use ($back) {
            return pg_erp_waybill_list_rows($records, $back);
        },
        'params_out' => array('filter' => $filter),
    ));
}
