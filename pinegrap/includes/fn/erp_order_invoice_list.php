<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Orders without an Invoice list (erp_orders_to_invoice.php), drawn by
 * the list table driver (includes/fn/list_table.php): the finished orders
 * with no invoice here, in the three groups of erp_order_to_invoice_sql() -
 * still to be invoiced, placed before the day the books start, invoiced
 * outside Pinegrap. One source serves the screen, the driver's rows action,
 * the Excel export and the bulk mark.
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

/**
 * The groups the list shows, as its filter names them.
 *
 * @return array group => label
 */
function pg_erp_order_invoice_list_groups()
{
    return array(
        'waiting' => lang('Waiting for an invoice'),
        'before' => lang('Before the books start'),
        'outside' => lang('Invoiced outside Pinegrap'),
    );
}

/**
 * The group asked for, 'waiting' for anything else. Pure.
 *
 * @param mixed $group
 * @return string
 */
function pg_erp_order_invoice_list_group($group)
{
    return in_array($group, array('before', 'outside'), true) ? $group : 'waiting';
}

/**
 * The list's columns for the list table driver (pg_list_table_columns()).
 *
 * @return array key => spec
 */
function pg_erp_order_invoice_list_columns()
{
    return array(
        'order' => array('heading' => lang('Order'), 'kind' => 'link', 'sort' => 'orders.order_number'),
        'date' => array('heading' => lang('Order Date'), 'kind' => 'date', 'sort' => 'orders.order_date'),
        'customer' => array('heading' => lang('Customer'), 'sort' => pg_erp_order_invoice_list_customer_sql()),
        'total' => array('heading' => lang('Total'), 'kind' => 'money', 'sort' => pg_order_base_sql('orders.total')),
        'payment' => array('heading' => lang('Payment'), 'kind' => 'badge', 'sortable' => false),
    );
}

/**
 * Who bought, for the sort and the search, in the order
 * erp_order_buyer_name() looks: a column of the order first, then its
 * contact, its account and its e-mail address.
 *
 * @return string SQL
 */
function pg_erp_order_invoice_list_customer_sql()
{
    return "COALESCE(NULLIF(TRIM(orders.billing_company), ''),
        NULLIF(TRIM(CONCAT(COALESCE(orders.billing_first_name, ''), ' ', COALESCE(orders.billing_last_name, ''))), ''),
        NULLIF(TRIM(contacts.company), ''),
        NULLIF(TRIM(CONCAT(COALESCE(contacts.first_name, ''), ' ', COALESCE(contacts.last_name, ''))), ''),
        NULLIF(TRIM(erp_accounts.title), ''),
        COALESCE(orders.billing_email_address, ''))";
}

/**
 * The sort a first visit opens with: the newest order first.
 *
 * @return array array('sort', 'order')
 */
function pg_erp_order_invoice_list_default_sort()
{
    return array('sort' => 'date', 'order' => 'desc');
}

/**
 * The line over the waiting orders while no day is set for the books to
 * start: the day is a setting only the manager role and above may change, so
 * somebody else reads who sets it. Pure but for lang().
 *
 * @param array $user role
 * @return string plain text
 */
function pg_erp_order_invoice_list_no_start_line(array $user)
{
    return ((int) ($user['role'] ?? 3) < 3)
        ? lang('If you started accounting here after you had been selling for a while, set the day the books start in Site Settings › Accounting › Web orders: older orders then leave this list.')
        : lang('If accounting started here after the shop had been selling for a while, a manager can set the day the books start: older orders then leave this list.');
}

/**
 * The rows of a batch.
 *
 * @param array  $records records of pg_erp_order_invoice_list_source()'s read
 * @param string $back    the list's address, for the way back
 * @param bool   $opens   whether the reader may open View Order, which asks
 *                        for the store right; without it the number is text
 * @return array list of array('id', 'class', 'cells')
 */
function pg_erp_order_invoice_list_rows(array $records, $back, $opens)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

    $rows = array();
    $bookings_gone = pg_booking_cancel_order_marks(array_column($records, 'id'));

    foreach ($records as $order) {
        $id = (int) $order['id'];
        $day = date('Y-m-d', (int) $order['order_date']);
        $home = (erp_order_invoice_currency($order, erp_base_currency())['source'] === 'base');
        $number = '#' . h($order['order_number']);
        $total = pg_list_cell(h($home ? erp_money_out((int) $order['total']) : erp_order_amount_out((int) $order['total'], $order)), 'align-middle text-nowrap');

        // The file writes a number only in the site's own currency; another
        // currency stays as the text the row shows.
        if ($home) {
            $total = pg_list_cell_export($total, 'money', (int) $order['total']);
        }

        $rows[] = array(
            'id' => $id,
            'class' => '',
            'cells' => array(
                'order' => pg_list_cell($opens ? '<a href="' . h('view_order.php?id=' . $id . '&send_to=' . urlencode($back)) . '" class="pg-link-body-emphasis" data-pg-open>' . $number . '</a>' : $number, 'align-middle text-nowrap'),
                'date' => pg_list_cell_export(pg_list_cell(h(prepare_form_data_for_output($day, 'date', false)), 'align-middle text-nowrap'), 'date', $day),
                'customer' => pg_list_cell(h(erp_order_buyer_name($order))),
                'total' => $total,
                'payment' => pg_list_cell(trim((pg_order_awaiting_payment($order) ? pg_pill(lang('Awaiting payment'), 'warning') : '')
                    . (isset($bookings_gone[$id]) ? ' ' . pg_booking_cancel_order_mark_html() : ''))),
            ),
        );
    }

    return $rows;
}

/**
 * The tables the list reads: an order with the contact it was made for and its
 * account, both joined by their key, so an order stays one row. An order older
 * than the day its contact number became today's holder's has no contact here
 * and shows its own billing name.
 *
 * @return string SQL
 */
function pg_erp_order_invoice_list_from()
{
    return "orders
        LEFT JOIN contacts ON contacts.id = orders.contact_id" . pg_contact_since_sql('orders', null) . "
        LEFT JOIN erp_accounts ON erp_accounts.id = orders.erp_account_id";
}

/**
 * The list as the driver's source, for the screen, the rows action, the
 * export and the bulk mark. It is the screen's gate too, asked on every
 * batch.
 *
 * @param array $user   the signed-in user
 * @param array $params the list's parameters: 'show', the group
 * @return array|null pg_list_table_source(), or null when the user may not
 *                    open the list
 */
function pg_erp_order_invoice_list_source($user, $params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_account_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    // The same right as the Accounts list; the read-only accountant reads.
    if (!pg_erp_account_list_allowed($user)) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    $group = pg_erp_order_invoice_list_group(is_array($params) ? ($params['show'] ?? '') : '');
    $columns = pg_erp_order_invoice_list_columns();
    $state = pg_list_state('erp_orders_to_invoice', pg_list_table_sort_columns(pg_list_table_columns($columns)), pg_erp_order_invoice_list_default_sort());
    $back = PATH . SOFTWARE_DIRECTORY . '/erp_orders_to_invoice.php?show=' . $group;
    $opens = ((int) $user['role'] < 3) || !empty($user['manage_ecommerce']);

    return pg_list_table_source(array(
        'list' => 'erp_orders_to_invoice',
        'columns' => $columns,
        'from' => pg_erp_order_invoice_list_from(),
        // A marked order is listed with or without a buyer: somebody marked it.
        'where' => erp_order_to_invoice_sql($group) . (($group === 'outside') ? '' : ' AND ' . erp_order_has_buyer_sql()),
        'id' => 'orders.id',
        'id_order' => 'desc',
        'select' => 'orders.id, orders.order_number, orders.order_date, orders.total, orders.status, orders.payment_method, orders.transaction_id, orders.paid_at, '
            . pg_order_gift_card_short_select_sql('orders', pg_order_gift_card_short_ready()) . ', '
            . (pg_order_charged_ready() ? 'orders.charged_currency, orders.charged_rate, ' : '')
            . 'orders.billing_company, orders.billing_first_name, orders.billing_last_name, orders.billing_country, orders.billing_email_address,
            contacts.company AS contact_company, contacts.first_name AS contact_first_name, contacts.last_name AS contact_last_name,
            contacts.business_country AS contact_country, erp_accounts.title AS account_title',
        'search' => array('columns' => array('orders.order_number', pg_erp_order_invoice_list_customer_sql(), 'orders.billing_email_address')),
        'levels' => $state['sorts'],
        'created' => 'orders.order_date',
        'rows' => function ($records) use ($back, $opens) {
            return pg_erp_order_invoice_list_rows($records, $back, $opens);
        },
        'params_out' => array('show' => $group),
    ));
}

/**
 * The orders the bulk mark acts on: the selection the list posted, read with
 * the list's own query and rights.
 *
 * @param array $user        the signed-in user
 * @param mixed $selection   the posted selection, JSON
 * @param mixed $list_params the posted list parameters, JSON ('show')
 * @return array|false|null order ids, false when the query failed, null for
 *                          more than 10,000
 */
function pg_erp_order_invoice_list_selected_ids($user, $selection, $list_params)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

    $selection = pg_list_table_selection_parse(is_string($selection) ? json_decode($selection, true) : null, time());

    if ($selection === null) {
        return array();
    }

    $params = ($selection['mode'] === 'condition') ? $selection['params'] : json_decode(is_string($list_params) ? $list_params : '', true);
    $source = pg_erp_order_invoice_list_source($user, is_array($params) ? $params : array());

    if ($source === null) {
        return array();
    }

    $selected = pg_list_table_selected_ids($source, $selection);

    if ($selected === false) {
        return false;
    }

    return $selected['more'] ? null : $selected['ids'];
}
