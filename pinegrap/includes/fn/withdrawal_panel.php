<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The buyers' statements of withdrawal in the panel: the tab "Withdrawals" of
 * the Returns screen (view_returns.php?tab=withdrawals), read a batch at a
 * time by the list table driver, and the parts of one statement's screen
 * (view_withdrawal.php). The moves are includes/fn/withdrawal_staff.php.
 *
 * Loaded by its callers with require_once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_staff.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/name_search.php');

/**
 * Whether the panel shows the statements: the function is switched on, or
 * one was made while it was.
 *
 * @return bool
 */
function pg_withdrawal_panel_shown()
{
    return pg_withdrawals_ready()
        && ((pg_config_text('withdrawal_online') === '1') || (bool) db_value("SELECT 1 FROM order_withdrawals LIMIT 1"));
}

/**
 * @param string $status
 * @return string plain text
 */
function pg_withdrawal_status_label($status)
{
    $labels = array('received' => lang('Waits for an answer'), 'handled' => lang('Handled'), 'refused' => lang('Refused'));

    return $labels[$status] ?? (string) $status;
}

/**
 * The state of a statement as a pill.
 *
 * @param string $status
 * @return string HTML
 */
function pg_withdrawal_status_pill($status)
{
    $tones = array('received' => 'amber', 'handled' => 'teal', 'refused' => 'gray');

    return '<span class="pg-pill pg-tone-' . ($tones[$status] ?? 'gray') . '">' . h(pg_withdrawal_status_label($status)) . '</span>';
}

/**
 * How many statements are in each state.
 *
 * @return array status => number
 */
function pg_withdrawal_status_counts()
{
    return array_map('intval', array_column((array) db_items("SELECT status, COUNT(*) AS number FROM order_withdrawals GROUP BY status"), 'number', 'status'))
        + array_fill_keys(pg_withdrawal_statuses(), 0);
}

/**
 * The tabs of the Returns screen.
 *
 * @param bool $withdrawals the second one is open
 * @return string HTML, '' for a site with no statement and the function off
 */
function pg_withdrawal_tabs_html($withdrawals)
{
    if (!pg_withdrawal_panel_shown()) {
        return '';
    }

    $open = (int) db_value("SELECT COUNT(*) FROM order_withdrawals WHERE status = 'received'");
    $tab = function ($url, $label, $on, $count) {
        return '<a class="pg-seg-item' . ($on ? ' is-active" aria-current="page' : '') . '" href="' . $url . '">' . h($label)
            . (($count > 0) ? '<span class="pg-seg-count pg-tabular">' . h(pg_format_number($count, 0)) . '</span>' : '') . '</a>';
    };

    return '<nav class="pg-seg" aria-label="' . h(lang('Returns')) . '">'
        . $tab('view_returns.php?tab=returns', lang('Returns'), !$withdrawals, 0)
        . $tab('view_returns.php?tab=withdrawals', lang('Withdrawals'), $withdrawals, $open) . '</nav>';
}

/* ---------------------------------------------------------------------------
   The list
   --------------------------------------------------------------------------- */

/**
 * The choices of the list's filter.
 *
 * @return array value => label
 */
function pg_withdrawal_list_filters()
{
    $options = array();
    $counts = pg_withdrawal_status_counts();

    foreach (pg_withdrawal_statuses() as $status) {
        $options[$status] = lang(array('string' => '{var:1} ({var:2})', 'vars' => array(pg_withdrawal_status_label($status), $counts[$status])));
    }

    return $options + array('all' => lang(array('string' => 'All ({var:1})', 'vars' => array(array_sum($counts)))));
}

/**
 * The rows of a batch.
 *
 * @param array $records order_withdrawals rows with order_number
 * @return array rows as the list table driver takes them
 */
function pg_withdrawal_list_rows(array $records)
{
    $pieces = array();
    $rows = array();

    foreach ($records ? (array) db_items("SELECT withdrawal_id, order_item_id, quantity FROM order_withdrawal_items WHERE withdrawal_id IN (" . implode(',', array_map('intval', array_column($records, 'id'))) . ") ORDER BY id") : array() as $row) {
        $pieces[(int) $row['withdrawal_id']][(int) $row['order_item_id']] = (int) $row['quantity'];
    }

    $names = pg_withdrawal_line_names(array_keys(array_replace(array(), ...array_values($pieces))));

    $dues = pg_withdrawals_money_due($records);

    foreach ($records as $row) {
        $rows[] = array('id' => (int) $row['id'], 'cells' => pg_withdrawal_list_cells($row, $pieces[(int) $row['id']] ?? array(), $names, date('Y-m-d'), $dues[(int) $row['id']]));
    }

    return $rows;
}

/**
 * The cells of a row. Pure but for lang().
 *
 * @param array  $row   an order_withdrawals row with order_number
 * @param array  $lines order line id => pieces
 * @param array  $names pg_withdrawal_line_names()
 * @param string $today Y-m-d
 * @param array  $due   pg_withdrawals_money_due() of the statement
 * @return array column key => pg_list_cell()
 */
function pg_withdrawal_list_cells(array $row, array $lines, array $names, $today, array $due)
{
    $id = (int) $row['id'];
    $status = (string) $row['status'];
    // One nobody answered is late too, though the money may wait.
    $late = ($due['day'] !== '') && (strcmp($today, $due['day']) > 0) && (($status === 'received') || !$due['waits']);
    $email = pg_privacy_shown_address($row['email'], 'words');

    return array(
        'order' => pg_list_cell('<a href="view_withdrawal.php?id=' . $id . '" data-pg-open>' . h($row['order_number']) . '</a>'),
        'buyer' => pg_list_cell(h($row['name']) . (($email !== '') ? '<div class="small fg-secondary text-break">' . h($email) . '</div>' : '')),
        'stated' => pg_list_cell_export(pg_list_cell(h(pg_return_time_text($row['submitted_at']))), 'datetime', (int) $row['submitted_at'] ?: null),
        'lines' => pg_list_cell(h(((int) $row['whole'] === 1) ? lang('The whole order') : lang(array('string' => '{var:1} item(s)', 'vars' => array(array_sum($lines)))))
            . '<div class="small fg-secondary text-wrap">' . h(implode(', ', pg_withdrawal_lines_text($lines, $names))) . '</div>'),
        'status' => pg_list_cell(pg_withdrawal_status_pill($status)
            . (($due['day'] !== '') ? '<div class="small text-wrap ' . ($late ? 'fg-danger' : 'fg-secondary') . '">' . h(lang(array('string' => 'Money due by {var:1}', 'vars' => array(pg_return_day_text($due['day']))))) . '</div>' : '')
            . ((($due['day'] !== '') && $due['waits'] && ($status !== 'received')) ? '<div class="small fg-secondary text-wrap">' . h(lang('May wait for the goods')) . '</div>' : '')
            . (((int) $row['receipt_sent_at'] === 0) ? '<div class="small fg-secondary text-wrap">' . h(lang('Receipt not sent yet')) . '</div>' : '')),
    );
}

/**
 * The list's columns.
 *
 * @return array key => spec, as pg_list_table_columns() takes them
 */
function pg_withdrawal_list_columns()
{
    return array(
        'order' => array('heading' => lang('Order Number'), 'sort' => 'order_withdrawals.order_id'),
        'buyer' => array('heading' => lang('Buyer'), 'sort' => 'order_withdrawals.name', 'card' => true),
        'stated' => array('heading' => lang('Stated on'), 'kind' => 'date', 'sort' => 'order_withdrawals.submitted_at', 'card' => true),
        'lines' => array('heading' => lang('Items'), 'sortable' => false),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'sort' => 'order_withdrawals.status', 'card' => true),
    );
}

/**
 * The list as the driver reads it; the tab's gate, asked again on every
 * batch.
 *
 * @param array $user
 * @param array $params status: one of pg_withdrawal_statuses() or all
 * @return array|null pg_list_table_source(), null when the user may not open
 *                    the list
 */
function pg_withdrawal_list_source($user, $params)
{
    if ((((int) ($user['role'] ?? 9) > 2) && (($user['manage_ecommerce'] ?? false) != true)) || !pg_shop_part_open('returns') || !pg_withdrawals_ready()) {
        return null;
    }

    $status = (isset($params['status']) && in_array($params['status'], pg_withdrawal_statuses(), true)) ? $params['status'] : 'all';
    $labels = array();

    foreach (pg_withdrawal_statuses() as $each) {
        $labels[$each] = pg_withdrawal_status_label($each);
    }

    $columns = pg_withdrawal_list_columns();
    $sorts = array_map(function ($column) { return $column['heading']; }, array_diff_key($columns, array('lines' => 1)));

    return pg_list_table_source(array(
        'list' => 'view_withdrawals',
        'columns' => $columns,
        'from' => 'order_withdrawals',
        'joins' => array('orders' => 'LEFT JOIN orders ON orders.id = order_withdrawals.order_id'),
        'where' => ($status === 'all') ? '1 = 1' : 'order_withdrawals.status = ?',
        'params' => ($status === 'all') ? array() : array($status),
        'id' => 'order_withdrawals.id',
        'select' => 'order_withdrawals.*, orders.order_number',
        'search' => array(
            'columns' => array('orders.order_number', pg_name_search_column('order_withdrawals.name'), 'order_withdrawals.email'),
            'labels' => array(array('expr' => 'order_withdrawals.status', 'labels' => $labels)),
        ),
        'levels' => pg_list_state('view_withdrawals', $sorts, array('sort' => 'stated', 'order' => 'desc'))['sorts'],
        'created' => 'order_withdrawals.submitted_at',
        'rows' => 'pg_withdrawal_list_rows',
        'params_out' => array('status' => $status),
    ));
}

/**
 * The tab "Withdrawals", the whole screen.
 *
 * @param array  $user
 * @param string $filter the state asked for
 * @return string HTML
 */
function pg_withdrawal_list_screen($user, $filter)
{
    $source = pg_withdrawal_list_source($user, array('status' => $filter));
    $page = ($source === null) ? false : pg_list_table_page($source, array(), null);

    if ($page === false) {
        output_error(lang('Query failed.'));
    }

    return pg_page_shell(array(
        'title'               => lang('Withdrawals'),
        'extra classes'       => 'store pg-measure-list',
        'icon'                => 'store',
        'heading'             => lang('Returns'),
        'heading_description' => lang('Buyers who withdrew from an order online. Answer each one: nothing is cancelled or refunded by itself.'),
        'cancel'              => array('enable' => 'true', 'url' => 'view_orders.php', 'title' => lang('All Orders')),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => lang('Returns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php?tab=returns'),
            array('label' => lang('Withdrawals')),
        ),
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . pg_screen_toolbar(array(
                'secondary' => pg_withdrawal_tabs_html(true),
                'search'    => array(
                    pg_list_table_search_box('view_withdrawals'),
                    pg_filter_select('status', pg_withdrawal_list_filters(), $source['params_out']['status'], array('label' => lang('Status'), 'action' => 'view_returns.php', 'hidden' => array('tab' => 'withdrawals'), 'id' => 'status')),
                ),
            )) . '
            ' . pg_list_table_html($source, $page, lang('Withdrawals')) . '
        </div>
    </div>
</main>
' . pg_js_bundle_tags('assets/js/pg_list_table.min.js') . output_footer();
}

/* ---------------------------------------------------------------------------
   The order's screen
   --------------------------------------------------------------------------- */

/**
 * The statements of an order that wait for an answer, for its Returns card.
 *
 * @param int $order_id
 * @return string HTML, '' for none
 */
function pg_withdrawals_order_lines_html($order_id)
{
    $html = '';

    foreach (pg_withdrawals_of_order($order_id) as $id => $statement) {
        if ((string) $statement['status'] === 'received') {
            $html .= '<div class="row align-items-center mb-3">
                        <span class="col"><a class="pg-link-secondary" href="view_withdrawal.php?id=' . (int) $id . '">' . h(lang(array('string' => 'Withdrawal #{var:1}', 'vars' => array((int) $id)))) . '</a>
                        <span class="d-block small fg-secondary">' . h(pg_return_time_text($statement['submitted_at'])) . '</span></span>
                        <span class="col-auto">' . pg_withdrawal_status_pill('received') . '</span>
                    </div>';
        }
    }

    return $html;
}

/* ---------------------------------------------------------------------------
   One statement
   --------------------------------------------------------------------------- */

/**
 * A card of the screen.
 *
 * @param string $title plain text
 * @param string $body  HTML
 * @return string HTML
 */
function pg_withdrawal_card_html($title, $body)
{
    return '
            <section class="card mb-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h($title) . '</h2>
                <div class="card-body">' . $body . '
                </div>
            </section>';
}

/**
 * How the statement stands to the period, in a sentence.
 *
 * @param array $timing pg_withdrawal_timing()
 * @return string plain text
 */
function pg_withdrawal_timing_text(array $timing)
{
    $day = pg_return_day_text($timing['until']);

    if ($timing['late']) {
        return ($day !== '')
            ? lang(array('string' => 'Late: the last day was {var:1}.', 'vars' => array($day)))
            : lang('Late: the period of some of its items had ended.');
    }

    if ($day === '') {
        return lang('In time: no arrival of the goods is recorded, so the period has not ended.');
    }

    return $timing['estimated']
        ? lang(array('string' => 'In time by estimate: the last day is about {var:1}, as no arrival of the goods is recorded.', 'vars' => array($day)))
        : lang(array('string' => 'In time: the last day is {var:1}.', 'vars' => array($day)));
}

/**
 * The lines of a statement as a table.
 *
 * @param array $statement pg_withdrawal_load()
 * @return string HTML
 */
function pg_withdrawal_lines_html(array $statement)
{
    $ids = array_keys($statement['lines']);
    $names = pg_withdrawal_line_names($ids, true);
    $ordered = $ids ? array_column((array) db_items("SELECT id, quantity FROM order_items WHERE id IN (" . implode(',', $ids) . ")"), 'quantity', 'id') : array();
    $refunded = pg_credit_points_lines_counted((int) $statement['order_id']);
    $rows = '';

    foreach ($statement['lines'] as $id => $quantity) {
        $by_screen = (int) ($refunded[$id]['screen'] ?? 0);
        $rows .= '
                            <tr>
                                <td class="text-break">' . h($names[$id] ?? '#' . $id) . (($by_screen > 0) ? '<div class="small fg-secondary">' . h(lang(array('string' => '{var:1} refunded on the order\'s screen', 'vars' => array($by_screen)))) . '</div>' : '') . '</td>
                                <td class="text-end">' . (isset($ordered[$id]) ? (int) $ordered[$id] : '') . '</td>
                                <td class="text-end fw-semibold">' . (int) $quantity . '</td>
                            </tr>';
    }

    return '
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th scope="col">' . h(lang('Product')) . '</th>
                                    <th scope="col" class="text-end">' . h(lang('Ordered')) . '</th>
                                    <th scope="col" class="text-end">' . h(lang('Withdrawn from')) . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $rows . '
                            </tbody>
                        </table>
                    </div>';
}

/**
 * One delivery of the statement: what of it can come back and the form that
 * opens its return, or why there is none.
 *
 * @param array    $statement  pg_withdrawal_load()
 * @param int      $ship_to_id
 * @param array    $delivery   a delivery of pg_withdrawal_standing()
 * @param bool     $unpaid     pg_withdrawal_standing()'s waits_for_payment
 * @param bool     $first      the screen's one filled button is here
 * @param callable $value      (field, default) => what was typed
 * @param bool     $on_order   the order's screen can refund its payment
 * @return string HTML
 */
function pg_withdrawal_delivery_html(array $statement, $ship_to_id, array $delivery, $unpaid, $first, callable $value, $on_order)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

    $title = ($ship_to_id > 0)
        ? (($delivery['name'] !== '') ? lang(array('string' => 'Goods for {var:1}', 'vars' => array($delivery['name']))) : lang('Goods for an address'))
        : lang('Not sent to an address');
    $names = pg_withdrawal_line_names(array_keys($delivery['stated']), true);
    $quantities = array_map(function ($line) { return $line['quantity']; }, $delivery['lines']);
    $list = '
                    <p class="mb-5">' . implode('<br>', array_map('h', pg_withdrawal_lines_text($quantities ? $quantities : $delivery['stated'], $names))) . '</p>';

    if (!$quantities) {
        if (($ship_to_id === 0) && $unpaid) {
            $why = pg_return_unpaid_text();
        } elseif ($delivery['unsent']) {
            return pg_withdrawal_unsent_html($title, $delivery['unsent'], $names, $on_order);
        } elseif (($ship_to_id > 0) && !$delivery['sent']) {
            $why = pg_withdrawal_unsent_text($on_order, false);
        } else {
            $why = lang('These cannot be returned here. Settle them on the order\'s screen, then mark the statement as handled.');
        }

        return pg_withdrawal_card_html($title, $list . '
                    <p class="form-text mt-0 mb-0">' . h($why) . '</p>');
    }

    $fields = '';

    if ($ship_to_id > 0) {
        $suggested = pg_return_suggested_approval(array('id' => 0, 'order_id' => $statement['order_id'], 'ship_to_id' => $ship_to_id));
        $carrier = (string) $value('carrier_' . $ship_to_id, $suggested['carrier']);
        $options = '<option value="">' . h(lang('None')) . '</option>';

        foreach (pg_shipping_carriers() + (($carrier !== '') ? array($carrier => array('name' => $carrier)) : array()) as $key => $entry) {
            $options .= '<option value="' . h($key) . '"' . (((string) $key === $carrier) ? ' selected' : '') . '>' . h($entry['name']) . '</option>';
        }

        $fields = '
                        <div class="row g-5">
                            <div class="col-12 md:col-6">
                                <label class="pg-field-label" for="carrier_' . $ship_to_id . '">' . h(lang('Return carrier')) . '</label>
                                <select class="pg-input" id="carrier_' . $ship_to_id . '" name="carrier_' . $ship_to_id . '" data-pg-return-codes="' . h(json_encode((object) pg_return_approval_codes(pg_return_previous_approvals(0)))) . '">' . $options . '</select>
                            </div>
                            <div class="col-12 md:col-6">
                                <label class="pg-field-label" for="carrier_code_' . $ship_to_id . '">' . h(lang('Return code')) . '</label>
                                <input type="text" class="pg-input" id="carrier_code_' . $ship_to_id . '" name="carrier_code_' . $ship_to_id . '" maxlength="64" autocomplete="off" value="' . h($value('carrier_code_' . $ship_to_id, $suggested['carrier_code'])) . '">
                            </div>
                            <div class="col-12">
                                <label class="pg-field-label" for="note_' . $ship_to_id . '">' . h(lang('Note to the customer')) . '</label>
                                <textarea class="pg-input" id="note_' . $ship_to_id . '" name="note_' . $ship_to_id . '" rows="2" maxlength="' . PG_RETURN_NOTE_MAX . '">' . h($value('note_' . $ship_to_id, '')) . '</textarea>
                            </div>
                        </div>';
        $does = lang('A return of these is opened and approved, and the buyer is mailed how to send them. The money goes back from the return, once the goods are here.');
    } else {
        $does = lang('A return of these is opened and recorded as received at once, as nothing was sent to an address. The buyer is not mailed. The money goes back from the return.');
    }

    return pg_withdrawal_card_html($title, $list . '
                    <form method="post" action="view_withdrawal.php">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . (int) $statement['id'] . '">
                        <input type="hidden" name="ship_to_id" value="' . (int) $ship_to_id . '">' . $fields . '
                        <p class="form-text">' . h($does) . '</p>
                        <button type="submit" name="action" value="return" class="pg-button ' . ($first ? 'pg-button-fill' : 'pg-button-quiet') . '"><i class="bi bi-arrow-return-left" aria-hidden="true"></i>' . h(lang('Open the return')) . '</button>
                    </form>') . ($delivery['unsent'] ? pg_withdrawal_unsent_html($title, $delivery['unsent'], $names, $on_order) : '');
}

/**
 * What to do with withdrawn goods that never left the shop. Pure but for
 * lang().
 *
 * @param bool $on_order the order's screen can refund its payment
 *                       (pg_payment_refund_on_order_screen())
 * @param bool $sent     other goods of the address left
 * @return string plain text
 */
function pg_withdrawal_unsent_text($on_order, $sent)
{
    if (!$on_order) {
        return lang('Not sent yet, so there is nothing to come back. Do not send these goods. This payment cannot be refunded on the order\'s screen: give the money back by hand, then mark the statement as handled and write there how it went back.');
    }

    return $sent
        ? lang('Not sent yet, so there is nothing to come back. Do not send these goods; refund them on the order\'s screen, then mark the statement as handled.')
        : lang('Not sent yet, so there is nothing to come back. Do not send these goods; refund them on the order\'s screen, or cancel the order when the buyer keeps nothing of it.');
}

/**
 * The pieces of a statement that never left the shop, of an address other
 * goods left for: what to do with them, as no return can.
 *
 * @param string $title  the delivery's
 * @param array  $unsent order line id => pieces
 * @param array  $names  pg_withdrawal_line_names()
 * @param bool   $on_order the order's screen can refund its payment
 * @return string HTML
 */
function pg_withdrawal_unsent_html($title, array $unsent, array $names, $on_order)
{
    return pg_withdrawal_card_html($title, '
                    <p class="mb-5">' . implode('<br>', array_map('h', pg_withdrawal_lines_text($unsent, $names))) . '</p>
                    <p class="form-text mt-0 mb-0">' . h(pg_withdrawal_unsent_text($on_order, true)) . '</p>');
}

/**
 * The moves of a statement that waits: a card for each.
 *
 * @param array    $statement pg_withdrawal_load()
 * @param array    $standing  pg_withdrawal_standing()
 * @param callable $value     (field, default) => what was typed
 * @return string HTML
 */
function pg_withdrawal_moves_html(array $statement, array $standing, callable $value)
{
    $html = '';
    $first = true;

    if ($standing['cancel']) {
        $html .= pg_withdrawal_card_html(lang('Cancel the order'), '
                    <p>' . h(lang('The goods have not left yet, and the buyer keeps nothing of this order. The order\'s screen opens with its cancellation, which says what happens to the payment and the stock before you confirm it. The statement is then handled.')) . '</p>
                    <a class="pg-button pg-button-fill" href="view_order.php?id=' . (int) $statement['order_id'] . '#order-cancel-modal"><i class="bi bi-x-circle" aria-hidden="true"></i>' . h(lang('Cancel the order')) . '</a>');
        $first = false;
    }

    $on_order = $standing['deliveries']
        && pg_payment_refund_on_order_screen((array) db_item("SELECT * FROM orders WHERE id = '" . (int) $statement['order_id'] . "'"));

    foreach ($standing['deliveries'] as $ship_to_id => $delivery) {
        // What the cancellation answers whole is not explained again.
        if ($standing['cancel'] && !$delivery['lines']) {
            continue;
        }

        $html .= pg_withdrawal_delivery_html($statement, $ship_to_id, $delivery, $standing['waits_for_payment'], $first, $value, $on_order);
        $first = $first && !$delivery['lines'];
    }

    $form = function ($action, $label, $help, $button, $class, $confirm) use ($statement, $value) {
        return '
                    <form method="post" action="view_withdrawal.php">
                        ' . get_token_field() . '
                        <input type="hidden" name="id" value="' . (int) $statement['id'] . '">
                        <label class="pg-field-label" for="' . $action . '_note">' . h($label) . '</label>
                        <textarea class="pg-input" id="' . $action . '_note" name="' . $action . '_note" rows="2" maxlength="' . PG_WITHDRAWAL_NOTE_MAX . '" required aria-describedby="' . $action . '_help">' . h($value($action . '_note', '')) . '</textarea>
                        <p class="form-text" id="' . $action . '_help">' . h($help) . '</p>
                        <button type="submit" name="action" value="' . $action . '" class="pg-button ' . $class . '" data-confirm-content="' . h($confirm) . '">' . h($button) . '</button>
                    </form>';
    };

    $html .= pg_withdrawal_card_html(lang('Answered another way'), $form('handled', lang('What was done'),
        lang('For your own records: the buyer is not mailed. Nothing is refunded or cancelled by this.'), lang('Mark handled'), 'pg-button-quiet',
        lang('The statement is marked as handled. This cannot be taken back.')));

    return $html . ($standing['refuse'] ? pg_withdrawal_card_html(lang('Refuse'), $form('refused', lang('Reason'),
        lang('The buyer is mailed this reason, and can name these items again. A withdrawal within the legal period needs no reason and cannot be refused.'), lang('Refuse'), 'pg-button-danger',
        lang('The statement is refused and the buyer is mailed the reason. This cannot be taken back.'))) : '');
}
