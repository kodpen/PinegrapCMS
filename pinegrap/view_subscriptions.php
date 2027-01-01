<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Subscriptions: the store-run recurring payments (includes/fn/subscriptions.php)
 * with their customer, product, amount, period, status, next charge and
 * card, filtered by status, payment service and next-charge range and
 * searched by customer.
 * ?id= shows one subscription: its facts, its history and its renewal
 * orders, with the moves staff may make for a customer who asks (pause,
 * resume, cancel at the end of the paid period:
 * includes/fn/subscriptions_operator.php). A renewal held because the payment
 * service gave no answer is settled there too
 * (includes/fn/subscription_renewal_settle.php). Refunds stay on the renewal
 * order's own screen.
 * Staff change its product, quantity and form answers on edit_subscription.php.
 * The same two moves for every subscription of a product: edit_subscriptions.php.
 * Staff also see and choose the address the renewals are delivered to
 * (includes/fn/subscription_address_shop.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_card_account.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_line.php');

$user = validate_user();
validate_ecommerce_access($user);

pg_shop_part_refuse('subscriptions');

$liveform = new liveform('view_subscriptions');
$subscription_id = is_scalar($_GET['id'] ?? null) ? max(0, (int) $_GET['id']) : 0;

// The filtered list the row was opened from: its page, its forms and their
// reloads keep it, so the back arrow returns to that view.
$send_to_query = pg_subscription_send_to_query();
$list_url = pg_send_to_list_url(PATH . SOFTWARE_DIRECTORY . '/view_subscriptions.php');

// Another delivery address, from the row page.
if (($_SERVER['REQUEST_METHOD'] === 'POST') && (($_POST['action'] ?? '') === 'address')) {
    validate_token_field();

    $subscription_id = is_scalar($_POST['id'] ?? null) ? max(0, (int) $_POST['id']) : 0;
    $change = pg_subscription_address_shop_change($subscription_id, $_POST['entry_id'] ?? null, pg_subscription_operator_detail($user));

    if ($change['done']) {
        $liveform->add_notice(h($change['text']));
    } else {
        $liveform->mark_error('_error', h($change['text']));
    }

    // A row that is gone has no page to show the error on.
    $exists = pg_subscriptions_ready() && (pg_subscription_address_row($subscription_id) !== null);

    go($exists ? PATH . SOFTWARE_DIRECTORY . '/view_subscriptions.php?id=' . $subscription_id . $send_to_query : $list_url);
}

// Pause, resume, skip, take a skip back or cancel at the end of the period, from the row page.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    $subscription_id = is_scalar($_POST['id'] ?? null) ? max(0, (int) $_POST['id']) : 0;
    $action = is_scalar($_POST['action'] ?? null) ? (string) $_POST['action'] : '';

    if (in_array($action, pg_subscription_settle_actions(), true)) {
        $number = $_POST['payment_number'] ?? '';
        $settled = pg_subscriptions_ready() ? pg_subscription_settle_action($user, $subscription_id, $action, $number, time()) : array('result' => 'refused', 'text' => lang('The subscription was not found.'));

        if (in_array($settled['result'], array('refused', 'number'), true)) {
            $liveform->mark_error(($settled['result'] === 'number') ? 'payment_number' : '_error', h($settled['text']));
            $liveform->assign_field_value('payment_number', is_scalar($number) ? mb_substr(trim((string) $number), 0, 90) : '');
        } elseif ($settled['result'] === 'unanswered') {
            $liveform->add_warning(h($settled['text']));
        } else {
            $liveform->add_notice(h($settled['text']));
        }

        go(PATH . SOFTWARE_DIRECTORY . '/view_subscriptions.php?id=' . $subscription_id . $send_to_query);
    }

    $result = pg_subscription_operator_action($user, $subscription_id, $action, null, $_POST['day'] ?? null);

    // A row that is gone has no page to show the error on: the list shows
    // it and clears it, so it never waits for a later visit.
    if ($result['result'] === 'not_found') {
        $subscription_id = 0;
    }

    if ($result['result'] === 'done') {
        $ends = ($action === 'cancel') && pg_subscription_cancelled_is_over(db_item(pg_subscription_with_skip_facts_sql($subscription_id)), time());
        $notices = array(
            'pause'  => lang('The subscription was paused. Nothing is charged until it is resumed.'),
            'resume' => lang('The subscription was resumed. It is charged again from its next charge date.'),
            'skip'   => lang('The next delivery is skipped. The subscription is charged again from its new next charge date.'),
            'unskip' => lang('The skip is taken back. The subscription is charged again from its next charge date.'),
            'cancel' => $ends ? lang('The subscription was cancelled. Nothing more is charged and it ends.')
                : lang('The subscription was cancelled. Nothing more is charged; it runs until the end of the period already paid.'),
        );
        $liveform->add_notice(h($notices[$action]));
    } else {
        $liveform->mark_error('_error', h($result['reason']));
    }

    go(($subscription_id > 0) ? PATH . SOFTWARE_DIRECTORY . '/view_subscriptions.php?id=' . $subscription_id . $send_to_query : $list_url);
}

$ready = pg_subscriptions_ready();
$limit = 500;
$badges = array('active' => 'badge theme-success', 'past_due' => 'badge theme-warning', 'paused' => 'badge theme-secondary', 'cancelled' => 'badge theme-danger', 'ended' => 'badge theme-secondary');

$output_amount = function ($amount, $currency) {
    return h(trim(pg_money_figure((int) $amount / 100, (string) $currency) . ' ' . (string) $currency));
};

$output_date = function ($time) {
    return ((int) $time > 0) ? h(get_absolute_time(array('timestamp' => (int) $time, 'type' => 'date', 'format' => 'plain_text'))) : '<span class="fg-secondary">&ndash;</span>';
};

$output_customer = function ($row) {
    $name = ((string) $row['customer_name'] !== '') ? pg_person_name($row['billing_first_name'], $row['billing_last_name'], $row['billing_country']) : (string) $row['customer_username'];

    if ($name === '') {
        $name = '#' . (int) $row['user_id'];
    }

    return h($name) . (((string) $row['customer_email'] !== '') ? '<div class="small fg-secondary">' . h(pg_privacy_shown_address($row['customer_email'], 'words')) . '</div>' : '')
        . (!empty($row['account_deleted']) ? '<div class="small fg-secondary">' . h(lang('Account deleted')) . '</div>' : '');
};

$output_status = function ($status) use ($badges) {
    return '<span class="' . h($badges[(string) $status] ?? 'badge theme-secondary') . '">' . h(pg_subscription_customer_status_label((string) $status)) . '</span>';
};

$output_not_ready = $ready ? '' : '
            <div class="alert theme-warning" role="status">' . h(lang('Subscriptions are not installed yet: the database has to be updated first.')) . '</div>';

$shop_off_line = pg_shop_off_subscriptions_line();
$output_shop_off = ($shop_off_line !== '') ? '
            <div class="alert theme-warning" role="status">' . h($shop_off_line) . '</div>' : '';

$breadcrumb = array(array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'));
$cancel_url = 'view_orders.php';
$cancel_title = lang('All Orders');

if ($subscription_id > 0) {

    // One subscription.
    $record = pg_subscription_operator_record($subscription_id);

    if ($record === null) {
        output_error(lang('The subscription was not found.') . ' <a href="view_subscriptions.php">' . h(lang('All subscriptions')) . '</a>', 404);
    }

    $row = $record['row'];
    $status = (string) $row['status'];
    $actions = pg_subscription_operator_actions($row);
    $next_label = (($status === 'cancelled') && ((int) $row['retry_count'] === 0)) ? lang('Runs until') : (($status === 'paused') ? lang('Next charge if resumed') : lang('Next charge'));

    $moved = pg_subscription_card_moved_from($row, $record['events']);

    // What a skip or a resume leaves without access, asked before it and said
    // beside the next charge.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');
    $skip_date = function ($time) {
        return get_absolute_time(array('timestamp' => $time, 'type' => 'date', 'format' => 'plain_text'));
    };
    $row['skip_ends'] = pg_subscription_skip_ends(array($row))[(int) $row['id']] ?? array();
    $row['resume_ends'] = pg_subscription_resume_ends(array($row))[(int) $row['id']] ?? array();
    $skip_ends = pg_subscription_skip_ends_shop_beside($row, $skip_date);

    $facts = array(
        array(lang('Customer'), $output_customer($row)),
        array(lang('Product'), pg_subscription_operator_product_html($row)),
        array(lang('Amount'), $output_amount($row['amount'], $row['currency'])),
        array(lang('Period'), h(pg_subscription_operator_period_label((string) $row['period']))),
        array(lang('Status'), $output_status($status)
            . (((int) $row['retry_count'] > 0) ? ' <span class="small fg-secondary">' . h(lang(array('string' => 'Failed payment attempts: {var:1}', 'vars' => array((int) $row['retry_count'])))) . '</span>' : '')),
        array($next_label, $output_date(pg_subscription_operator_next_charge($row))
            . (($skip_ends === '') ? '' : '<div class="small fg-secondary">' . h($skip_ends) . '</div>')),
        array(lang('Card'), ((string) $row['card_last4'] !== '') ? h(lang(array('string' => 'Card ending {var:1}', 'vars' => array((string) $row['card_last4'])))) : $output_date(0)),
        array(lang('Payment service'), h(pg_subscription_driver_name($row['driver']))
            . (($moved === null) ? '' : ' <span class="small fg-secondary">' . h(lang(array('string' => 'moved from {var:1} on {var:2}', 'vars' => array(
                pg_subscription_driver_name($moved['from']),
                get_absolute_time(array('timestamp' => $moved['at'], 'type' => 'date', 'format' => 'plain_text')),
            )))) . '</span>')),
        // Plain text once the order is gone, as in the history.
        array(lang('First order'), ((int) $row['order_id'] > 0)
            ? pg_subscription_operator_order_cell($row['order_id'], $row['order_number'], (int) $row['order_row'] > 0)
            : $output_date(0)),
        array(lang('Started'), $output_date($row['created_at'])),
    );

    // What the customer answered on the product's form, as the next order
    // carries it, under the product.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_answers.php');
    $output_answers = pg_subscription_answers_html(pg_subscription_answers_rows($row['id']));

    if ($output_answers !== '') {
        array_splice($facts, 2, 0, array(array(lang('Form answers'), $output_answers)));
    }

    // A price change told to the customer, charged from its date on.
    $pending = in_array($status, array('active', 'past_due', 'paused'), true) ? pg_subscription_price_pending($row) : null;

    if ($pending !== null) {
        $facts[] = array(lang('New amount'), $output_amount($pending['amount'], $row['currency'])
            . ' <span class="small fg-secondary">' . h(lang(array('string' => 'from {var:1}', 'vars' => array(prepare_form_data_for_output($pending['date'], 'date', false))))) . '</span>');
    }

    // Why nothing is charged for tax, and whether it stays so.
    $tax_fact = in_array($status, array('active', 'past_due', 'paused'), true) ? pg_subscription_tax_fact_of($row, $pending) : '';

    if ($tax_fact !== '') {
        // The ways left when no other number of the customer counts.
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_vat_other.php');
        $tax_ways = pg_subscription_vat_ways_of($row);
        $facts[] = array(lang('Tax'), h($tax_fact) . (($tax_ways === '') ? '' : '<div class="small fg-secondary">' . h($tax_ways) . '</div>'));
    }

    // A renewal is an order like any other to the product's maximum for one
    // customer, but it is never refused.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_quantity_screens.php');

    if (in_array($status, array('active', 'past_due', 'paused'), true) && pg_customer_quantity_counts((int) $row['product_id'])) {
        $facts[] = array(lang('Max. Quantity'), h(lang('Renewals count to the maximum of this product for one customer. A renewal is never refused.')));
    }

    // Where its renewals are delivered; none for a product that is not sent.
    $address = pg_subscription_address_shop_state($row);

    if ($address !== null) {
        $facts[] = array(lang('Delivery address'), pg_subscription_address_shop_fact($address));
    }

    if ((int) $row['cancelled_at'] > 0) {
        $facts[] = array(lang('Cancelled'), $output_date($row['cancelled_at']));
    }

    if ((int) $row['ended_at'] > 0) {
        $facts[] = array(lang('Ended'), $output_date($row['ended_at']));
    }

    $output_facts = '';

    foreach ($facts as $fact) {
        $output_facts .= '
                        <dt class="sm:col-4 lg:col-3 fg-secondary fw-normal">' . h($fact[0]) . '</dt>
                        <dd class="sm:col-8 lg:col-9">' . $fact[1] . '</dd>';
    }

    // Each move is its own small form beside the others, never in a table.
    // The first is the bar's primary action; the others stand in its tools,
    // which a phone scrolls sideways, as the head row holds one action.
    $buttons = array(
        'pause'  => array('label' => lang('Pause'), 'icon' => 'pause-circle', 'class' => 'pg-button-quiet', 'confirm' => lang('Nothing is charged until the subscription is resumed. The customer is not e-mailed.')),
        'resume' => array('label' => lang('Resume'), 'icon' => 'play-circle', 'class' => 'pg-button-fill', 'confirm' => pg_subscription_resume_shop_question($row, $skip_date)),
        'skip'   => array('label' => lang('Skip next delivery'), 'icon' => 'skip-end-circle', 'class' => 'pg-button-quiet', 'confirm' => !in_array('skip', $actions, true) ? '' : pg_subscription_skip_shop_question($row, $skip_date)),
        'unskip' => array('label' => lang('Take back the skip'), 'icon' => 'arrow-counterclockwise', 'class' => 'pg-button-quiet', 'confirm' => !in_array('unskip', $actions, true) ? '' : pg_subscription_skip_back_shop_question($row, $skip_date)),
        'cancel' => array('label' => lang('Cancel at the end of the period'), 'icon' => 'x-circle', 'class' => 'pg-button-danger', 'confirm' => pg_subscription_cancel_ends_now($row)
            ? lang('Nothing more is charged and the subscription ends; the customer is e-mailed. This cannot be undone.')
            : lang('Nothing more is charged. The subscription runs until the end of the period already paid, and the customer is e-mailed. This cannot be undone.')),
    );
    $output_primary = '';
    $output_secondary = '';

    foreach ($actions as $action) {
        $button = $buttons[$action];
        $form = '
                <form action="view_subscriptions.php?id=' . (int) $row['id'] . h($send_to_query) . '" method="post" class="d-inline-block disable_shortcut">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . (int) $row['id'] . '">
                    <input type="hidden" name="action" value="' . h($action) . '">' . ((pg_subscription_skip_shown_day($row, $action) !== '') ? '
                    <input type="hidden" name="day" value="' . h(pg_subscription_skip_shown_day($row, $action)) . '">' : '') . '
                    <button type="submit" class="pg-button ' . $button['class'] . '" data-confirm-content="' . h($button['confirm']) . '"' . (($action === 'cancel') ? ' data-confirm-cancels' : '') . '><i class="bi bi-' . $button['icon'] . '" aria-hidden="true"></i>' . h($button['label']) . '</button>
                </form>';

        if ($output_primary === '') {
            $output_primary = $form;
        } else {
            $output_secondary .= $form;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change.php');
    $changed = pg_subscription_line_ready() ? call_user_func(pg_subscription_change_io()['read'], (int) $row['id']) : null;

    if (is_array($changed) && (pg_subscription_change_refusal($changed) === '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_change_shop.php');
        $output_secondary .= '
                <a class="pg-button pg-button-quiet" href="' . h(pg_subscription_change_shop_url($row['id']) . $send_to_query) . '"><i class="bi bi-arrow-left-right" aria-hidden="true"></i>' . h(lang('Change product or quantity')) . '</a>';
    }

    $output_address = '';

    if ($address !== null) {
        $output_secondary .= '
                <button type="button" class="pg-button pg-button-quiet" data-bs-toggle="dialog" data-bs-target="#subscription_address_dialog"><i class="bi bi-geo-alt" aria-hidden="true"></i>' . h(lang('Change address')) . '</button>';
        $output_address = pg_subscription_address_shop_dialog($row, $address, get_token_field());
    }

    $output_events = '';

    foreach ($record['events'] as $event) {
        $label = pg_subscription_operator_event_label((string) $event['kind'], (string) $event['detail']);
        $output_events .= '
                            <tr>
                                <td class="text-nowrap">' . h(get_absolute_time(array('timestamp' => (int) $event['created_at'], 'format' => 'plain_text'))) . '</td>
                                <td>' . h(($label !== '') ? $label : (string) $event['kind']) . '</td>
                                <td>' . pg_subscription_operator_order_cell($event['order_id'], $event['order_number'], (int) $event['order_row'] > 0) . '</td>
                                <td class="text-end text-nowrap">' . (((int) $event['amount'] > 0) ? $output_amount($event['amount'], $row['currency']) : '') . '</td>
                                <td class="small text-break">' . h(pg_subscription_operator_event_detail((string) $event['kind'], (string) $event['detail'])) . '</td>
                            </tr>';
    }

    $output_orders = '';

    foreach ($record['orders'] as $order) {
        $output_orders .= '
                            <tr>
                                <td>' . pg_subscription_operator_order_cell($order['id'], $order['order_number'], true) . '</td>
                                <td class="text-nowrap">' . (((int) $order['order_date'] > 0) ? h(get_absolute_time(array('timestamp' => (int) $order['order_date'], 'format' => 'plain_text'))) : '') . '</td>
                                <td>' . h(pg_subscription_operator_order_status_label((string) $order['status'])) . '</td>
                                <td class="text-end text-nowrap">' . $output_amount($order['total'], $row['currency']) . '</td>
                            </tr>';
    }

    // The renewal waits for a card the customer saves again.
    $output_card_unknown = (in_array($status, array('active', 'past_due', 'paused'), true) && (pg_subscriptions_card_unknown(array((int) $row['id'])) !== array())) ? '
            <div class="alert theme-warning" role="status">' . h(pg_subscription_card_unknown_note((string) $row['driver'])) . '</div>' : '';

    // A refused payment number opens its dialog again, with what was typed.
    $output_held = pg_subscription_settle_html($user, $row['id'], $liveform->check_field_error('payment_number') ? (string) $liveform->get_field_value('payment_number') : null);

    $title = lang('Subscription') . ' #' . (int) $row['id'];
    $breadcrumb[] = array('label' => lang('Subscriptions'), 'url' => $list_url);
    $breadcrumb[] = array('label' => $title);
    $cancel_url = pg_send_to_url('view_subscriptions.php');
    $cancel_title = lang('Subscriptions');

    $output_content = '
            ' . pg_screen_toolbar(array('primary' => $output_primary, 'secondary' => $output_secondary)) . $output_card_unknown . $output_held . '
            <div class="card pg-card my-7">
                <div class="card-body">
                    <dl class="row mb-0">' . $output_facts . '
                    </dl>
                </div>
            </div>' . $output_address . '
            <div class="card pg-card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Renewal orders')) . '</h2>
                <div class="card-body p-0 table-responsive">' . (($output_orders !== '') ? '
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>' . h(lang('Order')) . '</th>
                                <th>' . h(lang('Date')) . '</th>
                                <th>' . h(lang('Status')) . '</th>
                                <th class="text-end">' . h(lang('Total')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_orders . '
                        </tbody>
                    </table>' : '
                    <p class="p-12 mb-0 fg-secondary">' . h(lang('No renewal order yet.')) . '</p>') . '
                </div>
            </div>
            <div class="card pg-card my-7">
                <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('History')) . '</h2>
                <div class="card-body p-0 table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>' . h(lang('Date')) . '</th>
                                <th>' . h(lang('Event type')) . '</th>
                                <th>' . h(lang('Order')) . '</th>
                                <th class="text-end">' . h(lang('Amount')) . '</th>
                                <th>' . h(lang('Details')) . '</th>
                            </tr>
                        </thead>
                        <tbody>' . $output_events . '
                        </tbody>
                    </table>
                </div>
            </div>';

} else {

    // The list.
    $title = lang('Subscriptions');
    $breadcrumb[] = array('label' => $title);
    $filter = pg_subscription_operator_filter($_GET);
    $rows = pg_subscription_rows_addresses($ready ? pg_subscription_operator_rows($filter, $limit) : array());
    // Every subscription of the filter is printed: the list table driver
    // sorts and searches them in the browser (browser mode). Pause, resume
    // and cancel are moves with their own checks and mails on the
    // subscription's page, so nothing changes in place here.
    $list_rows = array();
    // An Excel export writes the amounts as numbers only while every
    // subscription is charged in the base currency; else each keeps its
    // shown text with its currency.
    $base = strtoupper(defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '');
    $one_currency = true;

    foreach ($rows as $row) {
        $currency = strtoupper(trim((string) $row['currency']));
        $one_currency = $one_currency && (($currency === '') || ($currency === $base));
    }

    $unmailed = false;
    $card_unknown = pg_subscriptions_card_unknown(array_column($rows, 'id'));

    foreach (pg_subscription_rows_price_pending($rows) as $row) {
        $id = (int) $row['id'];
        $status = (string) $row['status'];
        $pending = in_array($status, array('active', 'past_due', 'paused'), true) ? $row['price_pending'] : null;
        $unmailed = $unmailed || ($pending !== null);
        $next = in_array($status, array('active', 'past_due', 'paused'), true) ? pg_subscription_operator_next_charge($row) : 0;
        $amount = pg_list_cell($output_amount($row['amount'], $row['currency']) . (($pending === null) ? '' : '<div class="small fg-secondary">'
            . h(lang(array('string' => 'New amount from {var:1}: {var:2}', 'vars' => array(get_absolute_time(array('timestamp' => (int) strtotime($pending['date']), 'type' => 'date', 'format' => 'plain_text')),
                trim(pg_money_figure($pending['amount'] / 100, (string) $row['currency']) . ' ' . (string) $row['currency']))))) . '</div>'), 'align-middle text-nowrap', array('data-pg-sort-value' => (int) $row['amount']));
        $amount = $one_currency ? pg_list_cell_export($amount, 'money', (int) $row['amount']) : $amount;
        $list_rows[] = array(
            'id' => $id,
            'cells' => array(
                'subscription' => pg_list_cell('<a href="' . h('view_subscriptions.php?id=' . $id . '&send_to=' . urlencode(REQUEST_URL)) . '" data-pg-open aria-label="' . h(lang('Subscription') . ' #' . $id) . '">#' . $id . '</a>', 'align-middle', array('data-pg-sort-value' => $id)),
                'customer' => pg_list_cell($output_customer($row)),
                'product' => pg_list_cell(pg_subscription_operator_product_html($row)),
                'amount' => $amount,
                'period' => pg_list_cell(h(pg_subscription_operator_period_label((string) $row['period']))),
                // A running row without a next charge waits for a renewal's outcome.
                'status' => pg_list_cell($output_status($status) . (pg_subscription_renewal_is_held($row, (string) $row['driver'])
                    ? '<div class="small fg-secondary">' . h(lang('Renewal payment not settled')) . '</div>' : '')
                    . ((isset($card_unknown[$id]) && in_array($status, array('active', 'past_due', 'paused'), true))
                    ? '<div class="small fg-secondary">' . h(lang('Card has to be saved again')) . '</div>' : '')),
                // The day of the next charge, as the screen shows it.
                'next_charge' => pg_list_cell_export(pg_list_cell($output_date($next), 'align-middle', array('data-pg-sort-value' => $next)), 'date', $next ?: null),
                'card' => pg_list_cell(h((string) $row['card_last4'])),
                'service' => pg_list_cell(h(pg_subscription_driver_name($row['driver']))),
                'address' => pg_list_cell(h(pg_subscription_address_line($row['delivery']['address'] ?? null))),
            ),
        );
    }

    $columns = array(
        'subscription' => array('heading' => lang('Subscription')),
        'customer' => array('heading' => lang('Customer'), 'card' => true),
        'product' => array('heading' => lang('Product')),
        'amount' => array('heading' => lang('Amount'), 'kind' => 'money', 'card' => true),
        'period' => array('heading' => lang('Period')),
        'status' => array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true),
        'next_charge' => array('heading' => lang('Next charge'), 'kind' => 'date', 'card' => true),
        'card' => array('heading' => lang('Card')),
        'service' => array('heading' => lang('Payment service')),
        'address' => array('heading' => lang('Delivery address'), 'hidden' => true),
    );
    $sort_columns = array();

    foreach ($columns as $key => $spec) {
        $sort_columns[$key] = $spec['heading'];
    }

    $list_state = pg_list_state('view_subscriptions', $sort_columns, array('sort' => 'subscription', 'order' => 'desc'));
    $list = pg_list_table_printed(array('list' => 'view_subscriptions', 'columns' => $columns, 'levels' => $list_state['sorts'], 'rows' => $list_rows));

    $status_options = array('' => lang('All statuses'));

    foreach (pg_subscription_statuses() as $status) {
        $status_options[$status] = pg_subscription_customer_status_label($status);
    }

    $output_driver_options = '';

    foreach (pg_subscription_operator_driver_options($filter['driver'] ?? '') as $value => $label) {
        $output_driver_options .= '<option value="' . h((string) $value) . '"' . ((($filter['driver'] ?? '') === (string) $value) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $output_status_options = '';

    foreach ($status_options as $value => $label) {
        $output_status_options .= '<option value="' . h($value) . '"' . (($filter['status'] === $value) ? ' selected' : '') . '>' . h($label) . '</option>';
    }

    $filtered = ($filter !== pg_subscription_operator_filter(array()));

    // The address of a product's subscriptions (a product switched off links
    // here): said above the list, and kept by the filter form.
    $output_renews = '';
    $output_renews_field = '';

    if ($filter['renews']) {
        $renewed = array();

        foreach ((array) db_items('SELECT name, short_description FROM products WHERE id IN (' . implode(',', $filter['renews']) . ') ORDER BY short_description, name') as $product) {
            $renewed[] = pg_bundle_item_label($product);
        }

        $output_renews = '
            <p class="small fg-secondary">' . h(lang(array('string' => 'Only the subscriptions that go on renewing: {var:1}', 'vars' => array(implode(', ', $renewed))))) . '</p>';
        $output_renews_field = '<input type="hidden" name="renews" value="' . h(implode(',', $filter['renews'])) . '">';
    }

    $output_limit = (count($rows) >= $limit) ? '
            <p class="small fg-secondary">' . h(lang(array('string' => 'The first {var:1} subscriptions are shown. Narrow the list with the filters.', 'vars' => array($limit)))) . '</p>' : '';

    // A deleted account's subscriptions go on being charged, and only this
    // screen can still cancel them.
    $deleted_accounts = pg_subscription_operator_deleted_accounts();
    $output_deleted_accounts = ($deleted_accounts > 0) ? '
            <div class="alert theme-warning" role="status">' . h(lang(array('string' => 'Running subscriptions whose account was deleted: {var:1}. They go on being charged until they are cancelled here.', 'vars' => pg_format_number($deleted_accounts, 0)))) . '</div>' : '';

    // New amounts wait for their date and nothing tells the customers.
    $output_unmailed = ($unmailed && !pg_subscription_price_mail_on()) ? '
            <div class="alert theme-warning" role="status">' . pg_subscription_price_unmailed_html(pg_subscription_price_mail_door($user)) . '</div>' : '';

    $output_content = '
            ' . pg_screen_toolbar(array(
                'secondary' => (!$ready || !pg_subscription_line_ready()) ? '' : '<a class="pg-button pg-button-quiet" href="edit_subscriptions.php"><i class="bi bi-collection" aria-hidden="true"></i>' . h(lang('Skip or change for a product')) . '</a>',
                // Below 768 px the search field is the head row and the
                // filter form the tools row, which scrolls sideways.
                'search'    => array(
                    pg_list_table_search_box('view_subscriptions'),
                    '<form action="view_subscriptions.php" method="get" class="d-flex flex-wrap align-items-center gap-1 row-gap-3" role="search">
                    ' . $output_renews_field . '
                    <select name="status" class="form-control form-control-sm w-auto" aria-label="' . h(lang('Status')) . '">' . $output_status_options . '</select>
                    <select name="driver" class="form-control form-control-sm w-auto" aria-label="' . h(lang('Payment service')) . '">' . $output_driver_options . '</select>
                    <span class="d-inline-flex flex-nowrap align-items-center gap-1 max-w-100 position-relative">
                        <input type="date" data-pg-date name="next_from" value="' . h($filter['next_from']) . '" class="form-control form-control-sm w-auto flex-fill min-w-0" aria-label="' . h(lang('Next charge from')) . '" title="' . h(lang('Next charge from')) . '">
                        <span class="fg-secondary">&ndash;</span>
                        <input type="date" data-pg-date name="next_to" value="' . h($filter['next_to']) . '" class="form-control form-control-sm w-auto flex-fill min-w-0" aria-label="' . h(lang('Next charge to')) . '" title="' . h(lang('Next charge to')) . '">
                    </span>
                    <input type="search" name="q" value="' . h($filter['q']) . '" maxlength="100" class="form-control form-control-sm w-auto" placeholder="' . h(lang('Customer name or e-mail')) . '" aria-label="' . h(lang('Customer name or e-mail')) . '">
                    <button type="submit" class="pg-button pg-button-fill"><i class="bi bi-funnel" aria-hidden="true"></i>' . h(lang('Filter')) . '</button>
                    ' . ($filtered ? '<a class="pg-button pg-button-ghost" href="view_subscriptions.php">' . h(lang('Clear')) . '</a>' : '') . '
                </form>',
                ),
            ), array('class' => 'navigation')) . '
            ' . $output_deleted_accounts . $output_unmailed . '
            ' . $output_renews . $output_limit . '
            ' . pg_list_table_html($list['source'], $list['page'], $title) . '
';
}

echo
    pg_page_shell(array(
        'title'               => $title,
        'extra classes'       => 'store pg-measure-list',
        'icon'                => 'store',
        'heading'             => $title,
        'heading_description' => lang('Recurring payments the store charges from the customer\'s stored card.'),
        'cancel'              => array('enable' => 'true', 'url' => $cancel_url, 'title' => $cancel_title),
        'breadcrumb'          => $breadcrumb,
    )) . '
<main id="content" class="container-fluid">
    <div class="row">
        <div class="col-12">
            ' . $liveform->output_errors() . '
            ' . $liveform->get_warnings() . '
            ' . $liveform->output_notices() . '
            ' . $output_not_ready . $output_shop_off . '
            ' . $output_content . '
        </div>
    </div>
</main>' . (($subscription_id > 0) ? '' : pg_js_bundle_tags('assets/js/pg_list_table.min.js')) . get_date_picker_format() . pg_fields_script() . output_footer();

$liveform->remove_form();
