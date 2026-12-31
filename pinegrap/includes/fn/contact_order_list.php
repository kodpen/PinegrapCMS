<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The orders of one contact (view_orders_for_contact.php) read from the
 * server a batch at a time: what each column sorts by, the search over what
 * the cells show and the rows. An open cart (status incomplete) is not an
 * order yet: it has no number and a zero total, and the contacts list's My
 * Customers view leaves it out too.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proofs.php');

/** The columns this list sorts by, in the order the table shows them. */
function pg_contact_order_list_sort_columns()
{
    return array(
        'order_number' => lang('Order Number'),
        'total'        => lang('Total'),
        'status'       => lang('Status'),
        'order_date'   => lang('Order Date'),
    );
}

function pg_contact_order_list_sort_default()
{
    return array('sort' => 'order_date', 'order' => 'desc');
}

/**
 * Who may read a contact's orders: the screen's three rights, the contacts
 * area, commerce, and a contact group the contact is in.
 *
 * @param mixed $user       validate_user()'s answer
 * @param int   $contact_id
 * @return bool
 */
function pg_contact_order_list_allowed($user, $contact_id)
{
    return pg_commerce_list_allowed($user)
        && validate_contacts_access($user, true)
        && validate_contact_access($user, $contact_id);
}

/**
 * The Total cells of the search: the amount, typed with or without the sign
 * it is shown with, and the sign or the code of the currency alone. An order
 * of another currency is found by its own sign (pg_order_money()).
 *
 * @param array $signs currency code => sign, '' => the base currency's; the
 *                     base alone where no order has a currency of its own
 * @param bool  $charged pg_order_charged_ready()
 * @return array array('columns', 'labels') as pg_list_search_where() takes them
 */
function pg_contact_order_list_total_search(array $signs, $charged)
{
    $base = pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    $currency = $charged ? "IF(UPPER(TRIM(orders.charged_currency)) = '" . escape($base) . "', '', UPPER(TRIM(orders.charged_currency)))" : "''";
    $columns = array(pg_commerce_list_amount_search('orders.total'));
    $separators = pg_number_separators();

    if ($charged) {
        $columns[] = 'orders.charged_currency';

        foreach ($signs as $code => $sign) {
            if (($code !== '') && ($sign !== '')) {
                $columns[] = array(
                    'expr' => 'IF(' . $currency . " = '" . escape($code) . "', " . $columns[0]['expr'] . ", '')",
                    'term' => function ($term) use ($separators, $sign) {
                        return (strpos((string) $term, $sign) === false) ? '' : pg_order_page_list_amount_term($term, $separators, $sign);
                    },
                );
            }
        }
    }

    return array('columns' => $columns, 'labels' => array(array('expr' => $currency, 'labels' => $signs)));
}

/** The signs of the shop's currencies, the base currency's under ''. */
function pg_contact_order_list_signs()
{
    $base = pg_order_currency_code(defined('BASE_CURRENCY_CODE') ? BASE_CURRENCY_CODE : '');
    $signs = array();

    foreach ((array) db_items('SELECT code, symbol FROM currencies') as $row) {
        $code = pg_order_currency_code($row['code']);

        if (($code !== '') && ($code !== $base)) {
            $signs[$code] = trim(html_entity_decode((string) $row['symbol'], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
    }

    $signs[''] = defined('BASE_CURRENCY_SYMBOL') ? html_entity_decode((string) BASE_CURRENCY_SYMBOL, ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';

    return $signs;
}

/**
 * What the search reads: the cells as they are shown.
 *
 * @param bool  $paid_known pg_schema_has('orders', 'paid_at')
 * @param array $signs      pg_contact_order_list_signs()
 * @param bool  $charged    pg_order_charged_ready()
 * @return array pg_list_table_source()'s 'search'
 */
function pg_contact_order_list_search($paid_known, array $signs, $charged)
{
    $total = pg_contact_order_list_total_search($signs, $charged);
    $statuses = array();

    foreach (array('complete', 'exported', 'cancelled') as $status) {
        $statuses[$status] = pg_order_status_pill($status)[0];
    }

    $quick = function ($name) use ($paid_known) {
        return 'IF(' . pg_order_list_quick_sql($name, '', $paid_known, false) . ', 1, 0)';
    };
    $unsure = defined('ERP_EDOC_PARASUT_UNSURE') ? ERP_EDOC_PARASUT_UNSURE : '?';
    $labels = array(
        array('expr' => 'orders.status', 'labels' => $statuses),
        array('expr' => $quick('proof'), 'labels' => array('1' => lang('Waiting for proof approval'))),
        // The mark in hex: a ? in the SQL would be taken for a placeholder.
        array('expr' => 'IF(LEFT(TRIM(orders.parasut_invoice_id), ' . strlen($unsure) . ') = 0x' . bin2hex($unsure) . ', 1, 0)', 'labels' => array('1' => lang('Check Paraşüt'))),
    );

    if ($paid_known) {
        $labels[] = array('expr' => $quick('awaiting_payment'), 'labels' => array('1' => lang('Awaiting Payment')));
    }

    return array(
        'columns' => array_merge(array(
            // An order without a number shows its id.
            "COALESCE(orders.order_number, CONCAT('#', orders.id))",
            pg_commerce_list_moment_search('orders.order_date'),
        ), $total['columns']),
        'labels' => array_merge($labels, $total['labels']),
    );
}

/**
 * One order's row. Pure but for the names and the currencies.
 *
 * @param array  $row        the columns pg_order_contact_list_columns_sql()
 *                           reads, proof_waits and booking_gone
 * @param bool   $paid_known pg_schema_has('orders', 'paid_at')
 * @param array  $quick_edit pg_order_quick_edit_columns()
 * @param string $back       the list's address, which the order's screen
 *                           returns to
 * @return array
 */
function pg_contact_order_list_row(array $row, $paid_known, array $quick_edit, $back)
{
    $order_id = (int) $row['id'];
    $status = (string) $row['status'];

    return array(
        'id' => $order_id,
        'cells' => array(
            'order_number' => pg_list_cell('<a href="view_order.php?id=' . $order_id . '&amp;send_to=' . h(urlencode($back)) . '" data-pg-open>' . h(((string) $row['order_number'] !== '') ? $row['order_number'] : '#' . $order_id) . '</a>'),
            // A market's order prints in the currency it was charged in.
            'total' => pg_list_cell(pg_order_list_amount_html($status, $row['total'], null, $row), 'align-middle text-nowrap', array('data-pg-sort-value' => (int) $row['total'])),
            'status' => pg_list_cell(pg_order_list_status_html($row, $paid_known), 'align-middle text-nowrap',
                (isset($quick_edit['status']['options'][$status]) ? pg_list_edit_cell_attributes($quick_edit, 'status', $order_id, $status) : array()) + array('data-pg-sort-value' => $status)),
            'order_date' => pg_list_cell_export(pg_list_cell(get_relative_time(array('timestamp' => $row['order_date'])), 'align-middle text-nowrap', array('data-pg-sort-value' => (int) $row['order_date'])), 'datetime', pg_list_export_time($row['order_date'])),
        ),
    );
}

/**
 * The list's source, null for a user who may not read this contact's orders.
 *
 * @param mixed $user   validate_user()'s answer
 * @param mixed $params 'id': the contact
 * @return array|null pg_list_table_source()
 */
function pg_contact_order_list_source($user, $params)
{
    $contact_id = (is_array($params) && is_scalar($params['id'] ?? null)) ? (int) $params['id'] : 0;

    if (!pg_contact_order_list_allowed($user, $contact_id)) {
        return null;
    }

    // The Awaiting Payment pill reads paid_at, which an older schema lacks.
    $paid_known = pg_schema_has('orders', 'paid_at');
    $charged = pg_order_charged_ready();
    $quick_edit = pg_order_quick_edit_columns();
    $columns = pg_commerce_list_specs(array(
        'order_number' => array('heading' => lang('Order Number')),
        'total' => array('heading' => lang('Total'), 'kind' => 'money'),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge'),
        'order_date' => array('heading' => lang('Order Date'), 'kind' => 'date'),
    ), pg_contact_order_list_sort_columns(), $quick_edit);

    foreach (array(
        'order_number' => 'orders.order_number',
        'total' => 'orders.total',
        // As text: an enum is ordered by its place in the list but compared
        // as a word, so the next batch would not start where this one ends.
        'status' => 'CAST(orders.status AS CHAR)',
        'order_date' => 'orders.order_date',
    ) as $key => $sql) {
        $columns[$key]['sort'] = $sql;
    }

    $state = pg_list_state('view_orders_for_contact', pg_contact_order_list_sort_columns(), pg_contact_order_list_sort_default());
    $back = PATH . SOFTWARE_DIRECTORY . '/view_orders_for_contact.php?id=' . $contact_id;

    return pg_list_table_source(array(
        'list' => 'view_orders_for_contact',
        'records' => 'order',
        'columns' => $columns,
        'from' => 'orders',
        'where' => "orders.contact_id = ? AND orders.status != 'incomplete'" . pg_contact_since_sql('orders', $contact_id),
        'params' => array($contact_id),
        'id' => 'orders.id',
        'select' => pg_order_contact_list_columns_sql($charged, $paid_known, pg_order_gift_card_short_ready()),
        'search' => pg_contact_order_list_search($paid_known, pg_contact_order_list_signs(), $charged),
        'levels' => $state['sorts'],
        'created' => 'orders.order_date',
        'rows' => function ($records) use ($paid_known, $quick_edit, $back) {
            $proofs_waiting = pg_order_proofs_waiting(array_column($records, 'id'));
            $bookings_gone = pg_booking_cancel_order_marks(array_column($records, 'id'));

            return array_map(function ($row) use ($proofs_waiting, $bookings_gone, $paid_known, $quick_edit, $back) {
                return pg_contact_order_list_row($row + array('proof_waits' => isset($proofs_waiting[(int) $row['id']]), 'booking_gone' => isset($bookings_gone[(int) $row['id']])), $paid_known, $quick_edit, $back);
            }, $records);
        },
        'params_out' => array('id' => $contact_id),
        // The status changes in place as on the orders list, through its own
        // screen's answer (view_orders.php).
        'edit' => array('url' => 'view_orders.php', 'columns' => $quick_edit),
    ));
}
