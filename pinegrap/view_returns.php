<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Returns: the customers' return requests, newest first, filtered by status
 * (open ones by default). Staff open a request to answer it
 * (view_return.php) or approve several at once from here; each approval
 * takes the carrier and code the request's own screen would offer and mails
 * the customer (includes/fn/returns.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_ecommerce_access($user);

pg_shop_part_refuse('returns');

// One value: one sent as an array counts as not given.
pg_request_single_values(array('bulk'));

$liveform = new liveform('view_returns');

// Approve Selected.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    if (!pg_returns_ready()) {
        $liveform->mark_error('_error', h(lang('Returns are not installed yet: the database has to be updated first.')));
        go(PATH . SOFTWARE_DIRECTORY . '/view_returns.php');
    }

    if ((isset($_POST['bulk']) ? (string) $_POST['bulk'] : '') !== 'approve') {
        $liveform->mark_error('_error', h(lang('Invalid request.')));
        go(PATH . SOFTWARE_DIRECTORY . '/view_returns.php');
    }

    $result = pg_returns_bulk_approve(isset($_POST['returns']) ? (array) $_POST['returns'] : array(), (int) $user['id']);

    if ($result['approved'] > 0) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} return request(s) approved.', 'vars' => array($result['approved'])))));
    }

    if ($result['mailed'] < $result['approved']) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} of the customers could not be told by e-mail.', 'vars' => array($result['approved'] - $result['mailed'])))));
    }

    if ($result['skipped'] > 0) {
        $liveform->add_notice(h(lang(array('string' => '{var:1} return(s) were no longer waiting for an answer and were left as they are.', 'vars' => array($result['skipped'])))));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
    pg_bulk_result_errors($liveform, $result['errors']);

    if (($result['approved'] === 0) && ($result['skipped'] === 0) && empty($result['errors'])) {
        $liveform->mark_error('_error', h(lang('Choose at least one return request.')));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/view_returns.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');

// The tab "Withdrawals": what buyers stated online
// (includes/fn/withdrawal_panel.php).
if ((($_GET['tab'] ?? '') === 'withdrawals') && pg_withdrawal_panel_shown()) {
    echo pg_withdrawal_list_screen($user, is_string($_GET['status'] ?? null) ? $_GET['status'] : 'received');
    exit();
}

// The status filter is kept for the session, like the order list's.
if (isset($_GET['status']) && is_string($_GET['status'])) {
    $_SESSION['software']['ecommerce']['view_returns']['status'] = $_GET['status'];
}

$filter = isset($_SESSION['software']['ecommerce']['view_returns']['status']) ? (string) $_SESSION['software']['ecommerce']['view_returns']['status'] : 'open';

if (($filter !== 'open') && ($filter !== 'all') && (pg_return_status($filter) === '')) {
    $filter = 'open';
}

$ready = pg_returns_ready();

// Marked refunded with an exchange that was cancelled since, or was replaced by a cheaper one.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');
$owing = $ready ? pg_return_exchange_owing_ids() : array();
$rows = $ready ? pg_returns_panel_rows(pg_return_filter_statuses($filter), PG_RETURN_PANEL_LIMIT, ($filter === 'open') ? $owing : array()) : array();
$reasons = pg_return_reasons();
$today = date('Y-m-d');
$list_rows = array();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
$payments = pg_return_payments_of_returns($rows);

foreach ($rows as $row) {
    $id = (int) $row['id'];
    $status = (string) $row['status'];
    $quantity = 0;
    $names = array();

    foreach (array_map('pg_return_later_shown', $row['items']) as $item) {
        $quantity += (int) $item['quantity'];
        $names[] = (string) $item['name'] . ' × ' . (int) $item['quantity']
            . (!empty($item['exchange']) ? ' (' . lang(array('string' => 'Wants instead: {var:1}', 'vars' => array($item['exchange']))) . ')' : '');
    }

    $order_number = ((string) $row['order_number'] !== '') ? (string) $row['order_number'] : (string) (int) $row['order_id'];
    $refund_due = pg_return_refund_due($row, (string) $row['order_status'], $row['order_money']);
    $output_refund_due = '';

    if ($refund_due !== '') {
        $refund_waits = pg_return_refund_waits($row);
        $output_refund_due = (!$refund_waits && (strcmp($today, $refund_due) > 0))
            ? '<span class="fg-danger fw-semibold">' . h(pg_return_day_text($refund_due)) . '</span>'
            : h(pg_return_day_text($refund_due));

        // What of a part gives money back is worked out on the return's own
        // screen: the list only says that it is a part.
        $payment = $payments[(int) $row['order_id']]['payment'] ?? '';

        if ($payment !== '') {
            $output_refund_due .= '<div class="small fg-secondary text-wrap">' . h(($payment === 'none') ? pg_return_payment_unrecorded_text() : lang('Partially paid')) . '</div>';
        }

        $output_refund_due .= $refund_waits ? '<div class="small fg-secondary text-wrap">' . h(lang('May wait for the goods')) . '</div>' : '';
    }

    // The return's number opens it. Approve Selected acts on the requests
    // still waiting for an answer and leaves the others as they are.
    $list_rows[] = array(
        'id' => $id,
        'cells' => array(
            'return' => pg_list_cell('<a href="view_return.php?id=' . $id . '" data-pg-open>#' . $id . '</a>', 'align-middle', array('data-pg-sort-value' => $id)),
            'order' => pg_list_cell('<a href="view_order.php?id=' . (int) $row['order_id'] . '">' . h($order_number) . '</a>'),
            'customer' => pg_list_cell(h($row['customer']) . (((string) $row['email'] !== '') ? '<div class="small fg-secondary">' . h((string) $row['email']) . '</div>' : '')),
            'items' => pg_list_cell(h(lang(array('string' => '{var:1} item(s)', 'vars' => array($quantity)))) . (($names !== array()) ? '<div class="small fg-secondary text-wrap">' . h(implode(', ', $names)) . '</div>' : ''), 'align-middle', array('data-pg-sort-value' => $quantity)),
            'reason' => pg_list_cell(h(isset($reasons[(string) $row['reason']]) ? $reasons[(string) $row['reason']] : '')),
            'status' => pg_list_cell('<span class="' . h(pg_return_panel_badge_class($status)) . '">' . h(pg_return_status_label($status)) . '</span>'
                . (pg_return_without_goods($row) ? '<div class="small fg-secondary">' . h(lang('Without the goods')) . '</div>' : '')
                . (in_array($id, $owing, true) ? '<div class="small fg-secondary text-wrap">' . h(lang('Money still owed')) . '</div>' : '')),
            // The moment of the request and the refund's last day carry
            // their values for "Export this view to Excel".
            'requested' => pg_list_cell_export(pg_list_cell(h(pg_return_time_text($row['requested_at'])), 'align-middle', array('data-pg-sort-value' => (int) $row['requested_at'])), 'datetime', (int) $row['requested_at'] ?: null),
            'refund_due' => pg_list_cell_export(pg_list_cell($output_refund_due, 'align-middle', array('data-pg-sort-value' => $refund_due)), 'date', ($refund_due !== '') ? $refund_due : null),
        ),
    );
}

// Every return of the filter is printed: the list table driver sorts and
// searches them in the browser (browser mode). The status workflow (approve,
// receive, refund) runs on the return's own screen, so nothing changes in
// place here.
$columns = array(
    'return' => array('heading' => lang('Return No.')),
    'order' => array('heading' => lang('Order Number')),
    'customer' => array('heading' => lang('Customer'), 'card' => true),
    'items' => array('heading' => lang('Items')),
    'reason' => array('heading' => lang('Reason')),
    'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true),
    'requested' => array('heading' => lang('Requested on'), 'kind' => 'date', 'card' => true),
    'refund_due' => array('heading' => lang('Refund due by'), 'kind' => 'date', 'card' => true),
);
$sort_columns = array();

foreach ($columns as $key => $spec) {
    $sort_columns[$key] = $spec['heading'];
}

$list_state = pg_list_state('view_returns', $sort_columns, array('sort' => 'requested', 'order' => 'desc'));
$list = pg_list_table_printed(array('list' => 'view_returns', 'records' => 'return', 'columns' => $columns, 'levels' => $list_state['sorts'], 'rows' => $list_rows, 'ids_field' => 'returns[]'));

$output_not_ready = $ready ? '' : '
                <div class="alert theme-warning" role="status">' . h(lang('Returns are not installed yet: the database has to be updated first.')) . '</div>';

// What the returns brought back, apart from the list's filter.
$output_goods = '';

if ($ready) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');
    $output_goods = pg_return_goods_card($user, time());
}

$output_limit = (count($rows) >= PG_RETURN_PANEL_LIMIT) ? '
                <p class="small fg-secondary">' . h(lang(array('string' => 'The newest {var:1} returns are shown. Choose a status to narrow the list.', 'vars' => array(PG_RETURN_PANEL_LIMIT)))) . '</p>' : '';

// The customers' side is switched off: staff are reminded that only the
// requests they record or that came through the API will show up.
$output_customer_switch = (pg_returns_customer_enabled() || !$ready) ? '' : '
                <div class="alert theme-info small text-break" role="status"><i class="bi bi-info-circle me-3" aria-hidden="true"></i>' . h(lang('Customers cannot ask for returns from their account.')) . ' '
                . (((int) $user['role'] < 3) ? '<a href="#settings/commerce/pgset-store">' . h(lang('Switch it on in Site Settings')) . '</a>' : h(lang('A manager can turn it on.'))) . '</div>';

// Goods are on their way back or here, so a refund falls due, and nothing runs
// the job that reminds staff of it.
$output_unreminded = '';
$status_counts = $ready ? pg_return_status_counts() : array();

if ((int) ($status_counts['shipped'] ?? 0) + (int) ($status_counts['received'] ?? 0) > 0) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_cron_list.php');
    $output_unreminded = pg_maintenance_cron_unkept_now('return_reminder_job', $user['role']);

    if ($output_unreminded !== '') {
        $output_unreminded = '
                <div class="alert theme-warning small text-break" role="status">' . $output_unreminded . '</div>';
    }
}

echo
    pg_page_shell(array(
        'title'               => lang('Returns'),
        'extra classes'       => 'store pg-measure-list',
        'icon'                => 'store',
        'heading'             => lang('Returns'),
        'heading_description' => lang('Answer the customers\' return requests and follow the goods back.'),
        'cancel'              => array('enable' => 'true', 'url' => 'view_orders.php', 'title' => lang('All Orders')),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => lang('Returns')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->output_notices() . '
            ' . $output_not_ready . '
            ' . $output_customer_switch . $output_unreminded . '
            ' . pg_screen_toolbar(array(
                'primary' => $ready ? array('label' => lang('Record a Return'), 'url' => 'add_return.php', 'icon' => 'bi-plus-lg') : '',
                'secondary' => pg_withdrawal_tabs_html(false),
                'search'  => array(
                    pg_list_table_search_box('view_returns'),
                    pg_filter_select('status', pg_return_filter_options($status_counts, count($owing)), $filter, array('label' => lang('Status'), 'action' => 'view_returns.php', 'id' => 'status')),
                ),
            )) . '
            ' . $output_goods . '
            ' . $output_limit . '
            <form name="form" action="view_returns.php" method="post">
                ' . get_token_field() . '
                ' . pg_list_table_html($list['source'], $list['page'], lang('Returns'), '<button type="submit" name="bulk" value="approve" class="btn btn-sm btn-solid theme-primary" data-confirm-content="' . h(lang('The selected requests will be approved, each with the return carrier and code its own screen offers, and every customer is told by e-mail.')) . '"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>' . h(lang('Approve Selected')) . '</button>') . '
            </form>
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();

$liveform->remove_form();
