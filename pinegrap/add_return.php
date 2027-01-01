<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Record a return request for a customer who asked by phone, by e-mail or in
 * the shop (source panel). Opened from the Returns card of the order screen
 * (?order_id=) or from the Returns list, which first asks for the order
 * number.
 *
 * One delivery at a time: its lines with a box for how many go back, the
 * reason, the customer's words and, when the order has an e-mail address, a
 * box that sends the customer the request-received e-mail (off by default).
 * Staff are not held to the customer's timing rules: a delivery whose goods
 * have not left, that has no known date or whose return period has ended is
 * shown with a warning and can still be recorded.
 *
 * A line sent in part also asks how many of the units never left the shop;
 * those are recorded as a return of their own (includes/fn/return_never_left.php).
 *
 * The request is saved by pg_return_staff_record() (includes/fn/returns.php),
 * which writes the audit trail and the activity log; staff then land on the
 * request's own screen (view_return.php) to answer it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_ecommerce_access($user);

pg_shop_part_refuse('orders');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('order_id', 'order_number', 'ship_to_id', 'reason', 'note', 'notify'));

$liveform = new liveform('add_return');
$order_id = is_scalar($_REQUEST['order_id'] ?? null) ? (int) $_REQUEST['order_id'] : 0;

$self_url = PATH . SOFTWARE_DIRECTORY . '/add_return.php';
$list_url = PATH . SOFTWARE_DIRECTORY . '/view_returns.php';
$order_url = PATH . SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id;

// Sends the person to another screen with a message there. Nothing typed on
// this form stays in the session: the customer's words must not come back on
// the form of another order.
$leave = function ($form, $url, $message) use ($liveform) {
    $liveform->remove_form();
    $target = new liveform($form);
    $target->mark_error('_error', h($message));
    go($url);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    // What was typed comes back only with a refusal the form can fix.
    $liveform->add_fields_to_session();

    $ship_to_id = is_scalar($_POST['ship_to_id'] ?? null) ? (int) $_POST['ship_to_id'] : 0;
    $back_url = $self_url . '?order_id=' . $order_id . '&ship_to_id=' . $ship_to_id;

    // The boxes of the delivery's own lines, or of those without one
    // (ship_to_id 0); before the tables exist there are none, and the model refuses.
    $lines = pg_returns_ready() ? pg_return_staff_lines($order_id, $ship_to_id) : array();

    $asked = pg_return_staff_asked($lines, $_POST);

    // Of a line sent in part: the units that never left the shop.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
    $split = pg_return_never_left_split($lines, pg_return_never_left_rooms($order_id, $lines), $asked['quantities'], $_POST);
    $asked['errors'] += $split['errors'];

    if ($asked['errors']) {
        // The box is marked, the sentence stands at the top alone: under a box
        // this narrow it would run to ten lines.
        foreach ($asked['errors'] as $field => $message) {
            $liveform->mark_error($field, '');
            $liveform->mark_error('_error_' . $field, h($message));
        }

        go($back_url);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

    $recorded = pg_return_never_left_record(
        $order_id,
        $ship_to_id,
        $split,
        isset($_POST['reason']) ? (string) $_POST['reason'] : '',
        isset($_POST['note']) ? (string) $_POST['note'] : '',
        array('notify' => !empty($_POST['notify']), 'user_id' => (int) $user['id'], 'pieces' => pg_return_pieces_posted($lines, $_POST), 'exchange' => pg_return_exchange_posted($lines, $_POST), 'parts' => pg_return_later_posted(pg_return_later_typed($lines, $_POST)), 'stock' => ($ship_to_id === 0) ? $_POST : array()));

    if (!$recorded['ok']) {
        $refusal = pg_return_staff_refusal($recorded['code'], $recorded['error']);

        if ($refusal['to'] === 'list') {
            $leave('view_returns', $list_url, $refusal['message']);
        }

        if ($refusal['to'] === 'order') {
            $leave('view_order', $order_url, $refusal['message']);
        }

        $liveform->mark_error($refusal['field'], h($refusal['message']));
        go($back_url);
    }

    $liveform->remove_form();
    $liveform_return = new liveform('view_return');
    $beside = pg_return_never_left_beside_text($recorded);
    $liveform_return->add_notice(h(pg_return_staff_notice($recorded)));

    if (!$beside['ok']) {
        $liveform_return->add_warning(h($beside['text']));
    } elseif ($beside['text'] !== '') {
        $liveform_return->add_notice(h($beside['text']));
    }

    go(PATH . SOFTWARE_DIRECTORY . '/view_return.php?id=' . (int) $recorded['id']);
}

// ---------------------------------------------------------------------------
// Without an order: the order number first.
// ---------------------------------------------------------------------------

if ($order_id <= 0) {

    if (!pg_returns_ready()) {
        $leave('view_returns', $list_url, lang('Returns are not installed yet: the database has to be updated first.'));
    }

    $typed = isset($_GET['order_number']) ? trim((string) $_GET['order_number']) : '';

    if ($typed !== '') {
        $number = pg_return_order_number_input($typed);
        $found = null;

        if ($number !== '') {
            $found = db_item("SELECT id, status FROM orders WHERE order_number = '" . e($number) . "' ORDER BY id DESC LIMIT 1");

            // A number that is no order's number may be the order's id.
            if (!$found && (strlen($number) <= 9)) {
                $found = db_item("SELECT id, status FROM orders WHERE id = '" . (int) $number . "'");
            }
        }

        if (!$found) {
            $liveform->mark_error('order_number', h(lang('The order could not be found.')));
        } elseif (!in_array((string) $found['status'], array('complete', 'exported'), true)) {
            $liveform->mark_error('order_number', h(lang('Only a completed order can be returned.')));
        } else {
            $liveform->remove_form();
            go($self_url . '?order_id=' . (int) $found['id']);
        }

        $liveform->assign_field_value('order_number', $typed);
    }

    echo
        pg_page_shell(array(
            'title'               => lang('Record a Return Request'),
            'extra classes'       => 'store pg-measure-edit',
            'icon'                => 'store',
            'heading'             => lang('Record a Return Request'),
            'heading_description' => lang('For a return the customer asked for by phone, by e-mail or in the shop. Which order are the goods from?'),
            'cancel'              => array('enable' => 'true', 'url' => 'view_returns.php'),
            'breadcrumb'          => array(
                array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
                array('label' => lang('Returns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php'),
                array('label' => lang('Record a Return Request')),
            ),
        )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    <div class="row g-7">
        <div class="col-12 lg:col-8 2xl:col-9 order-1">
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Order')) . '</span>
                </div>
                <div class="card-body">
                    <form method="get" action="add_return.php" class="row g-5 align-items-end">
                        <div class="col-12 md:col-4">
                            <label for="order_number" class="form-label">' . h(lang('Order Number')) . '</label>
                            ' . $liveform->output_field(array('type' => 'text', 'name' => 'order_number', 'id' => 'order_number', 'maxlength' => '30', 'inputmode' => 'numeric', 'class' => 'form-control', 'autocomplete' => 'off', 'autofocus' => true, 'required' => 'required')) . '
                        </div>
                        <div class="col-12 md:col-auto">
                            <button type="submit" class="btn btn-solid theme-primary"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>' . h(lang('Continue')) . '</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>' . output_footer();

    $liveform->remove_form();

} else {

    // -----------------------------------------------------------------------
    // The order's form: one delivery at a time.
    // -----------------------------------------------------------------------

    $order = db_item(
        "SELECT id, order_number, status, type, payment_method, order_date,
            billing_first_name, billing_last_name, billing_company, billing_country, billing_email_address, billing_phone_number
        FROM orders
        WHERE id = '" . $order_id . "'");

    if (!$order) {
        $liveform->remove_form();
        output_error(lang('Record not found.'), 404);
    }

    if (!pg_returns_ready()) {
        $leave('view_order', $order_url, lang('Returns are not installed yet: the database has to be updated first.'));
    }

    if (!in_array((string) $order['status'], array('complete', 'exported'), true)) {
        $leave('view_order', $order_url, lang('Only a completed order can be returned.'));
    }

    $open = pg_return_staff_open($order_id, (string) $order['type'], date('Y-m-d'));
    $deliveries = $open['deliveries'];
    $unpaid = $open['unpaid'];

    if (empty($deliveries)) {
        $leave('view_order', $order_url, $open['empty']);
    }

    // The delivery asked for when it is one of them, else the first.
    $asked = is_scalar($_GET['ship_to_id'] ?? null) ? (int) $_GET['ship_to_id'] : 0;
    $delivery = isset($deliveries[$asked]) ? $deliveries[$asked] : reset($deliveries);
    $ship_to_id = (int) $delivery['ship_to_id'];
    $state = $delivery['state'];
    $timing = $delivery['timing'];

    // A counter sale's goods are here, and a line without a delivery has
    // nothing to send: the return is recorded as received and no request is
    // confirmed to the customer.
    $counter = !empty($state['counter']);
    $at_once = pg_return_received_at_once($state);

    $order_number = ((string) $order['order_number'] !== '') ? (string) $order['order_number'] : (string) $order_id;
    $customer = pg_return_customer_name($order);

    if ($counter && ($customer === '')) {
        $customer = lang('Walk-in customer');
    }

    // The lines of the delivery, each with a box up to what is left on it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $output_lines = '';
    $exchange_rule = true;
    $fields = array();

    foreach ($delivery['lines'] as $line) {
        foreach (array_keys($line['kept_parts']) as $product_id) {
            $field = 'kept_part_' . (int) $line['id'] . '_' . $product_id;
            $fields[$field] = $liveform->get_field_value($field);
        }
    }

    $typed = pg_return_later_typed($delivery['lines'], $fields);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
    $never_left_rooms = pg_return_never_left_rooms($order_id, $delivery['lines']);

    foreach (pg_return_exchange_lines($delivery['lines'], $order_id) as $line) {
        $id = (int) $line['id'];
        $left = (int) $line['returnable'];

        $output_box = ($left > 0)
            ? '<label for="qty_' . $id . '" class="visually-hidden">' . h(lang(array('string' => 'How many to return: {var:1}', 'vars' => array((string) $line['name'] . (((string) ($line['event'] ?? '') !== '') ? ' – ' . $line['event'] : ''))))) . '</label>'
                . $liveform->output_field(array('type' => 'text', 'name' => 'qty_' . $id, 'id' => 'qty_' . $id, 'value' => '0', 'maxlength' => '20', 'inputmode' => 'numeric', 'class' => 'form-control form-control-sm text-end', 'autocomplete' => 'off'))
            : '<span class="fg-secondary">&mdash;</span>';

        // On its own row, as wide as the table: the quantity cell is narrow.
        $output_exchange = pg_return_exchange_form_html($line, pg_return_exchange_kept($line, $liveform), true, $exchange_rule);
        $exchange_rule = $exchange_rule && ($output_exchange === '');
        $output_below = pg_return_never_left_form_html($line, $never_left_rooms[$id] ?? array(), array($liveform, 'get_field_value'), array($liveform, 'check_field_error')) . $output_exchange;

        $output_lines .= '
                                <tr' . (($output_below !== '') ? ' style="border-color:transparent"' : '') . '>
                                    <td class="text-break" style="min-width:6.5rem">' . h((string) $line['name']) . ((($line['code'] !== '') && ($line['code'] !== $line['name'])) ? '<div class="small fg-secondary">' . h((string) $line['code']) . '</div>' : '')
                                        . pg_return_sent_html($line, 'small fg-secondary') . pg_return_pieces_form_html($line, pg_return_pieces_kept($line, $liveform), true) . pg_return_later_form_html($line, $typed[$id] ?? array(), array($liveform, 'check_field_error')) . '</td>
                                    <td class="text-end">' . (int) $line['quantity'] . '</td>
                                    <td class="text-end">' . (((int) $line['held'] > 0) ? (int) $line['held'] : '<span class="fg-secondary">0</span>')
                                        . (!empty($line['withdrawn']) ? '<div class="small fg-secondary text-wrap">' . h(lang('Already withdrawn')) . '</div>' : '') . '</td>
                                    <td style="width:8rem">' . $output_box . '</td>
                                </tr>' . (($output_below !== '') ? '
                                <tr>
                                    <td colspan="4">' . $output_below . '</td>
                                </tr>' : '');
    }

    // Why less is left of a line than was ordered, where a closed return
    // may be what holds it.
    $kept = array_filter($delivery['lines'], function ($line) { return (int) $line['held'] > 0; })
        ? pg_return_kept_hint(array_filter(pg_returns_of_order($order_id), function ($row) use ($ship_to_id) { return (int) $row['ship_to_id'] === $ship_to_id; }))
        : '';

    // Where goods received at once go: they are here already.
    $output_stock = '';

    if ($at_once) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');

        $stock_items = array();

        foreach ($delivery['lines'] as $line) {
            if ((int) $line['returnable'] > 0) {
                $stock_items[] = array('order_item_id' => (int) $line['id'], 'quantity' => (int) $line['returnable'], 'name' => (string) $line['name']);
            }
        }

        $output_stock = pg_return_stock_short_html(
            pg_return_stock_lines(array('id' => 0, 'items' => $stock_items)),
            pg_stock_has_locations() ? pg_stock_locations() : array(),
            function ($field, $default) use ($liveform) {
                return $liveform->field_in_session($field) ? (string) $liveform->get_field_value($field) : (string) $default;
            });
    }

    // The customer's timing rule this delivery breaks: a customer could not
    // ask for it from their account, staff may still record it.
    $breach_text = pg_return_staff_breach_text($delivery['breach']);
    $unknown = ($delivery['breach'] === 'delivery_date_unknown');

    $output_breach = ($breach_text !== '') ? '
    <div class="alert ' . ($unknown ? 'theme-info' : 'theme-warning') . '" role="status"><i class="bi ' . ($unknown ? 'bi-info-circle' : 'bi-exclamation-triangle') . ' me-3" aria-hidden="true"></i>'
        . h($breach_text) . ' ' . h(lang('You can still record the request: staff are not held to the customer\'s timing rules.')) . '</div>' : '';

    $output_unpaid = $unpaid ? '
    <div class="alert theme-info" role="status"><i class="bi bi-info-circle me-3" aria-hidden="true"></i>' . h(pg_return_unpaid_text()) . '</div>' : '';

    $output_confirm = ($delivery['breach'] !== '')
        ? ' data-confirm-content="' . h(lang('The customer could not ask for this return from their account. Record it anyway?')) . '"'
        : '';

    // The e-mail box only when the request-received e-mail can be sent: the
    // customer has an address and the site a sender (pg_return_mail_context()).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $mail_to = pg_order_mail_address($order_id);
    $can_mail = pg_return_staff_mail_to($order_id) !== '';

    $output_notify = $at_once ? '' : ($can_mail ? '
                        <div class="form-field">
                            ' . $liveform->output_field(array('type' => 'checkbox', 'name' => 'notify', 'id' => 'notify', 'value' => '1', 'class' => 'check')) . '
                            <label class="" for="notify">' . h(lang(array('string' => 'Send the customer the request-received e-mail ({var:1})', 'vars' => array($mail_to)))) . '</label>
                        </div>' : '
                        <p class="small fg-secondary mb-0">' . h(lang('The customer cannot be told by e-mail: the order has no e-mail address, or the site has no sender address.')) . '</p>');

    // Several deliveries: one form at a time, switched in the toolbar.
    $output_switch = '';

    if (count($deliveries) > 1) {
        $switch_options = array();

        foreach ($deliveries as $choice) {
            $switch_options[$choice['ship_to_id']] = $choice['label'];
        }

        $output_switch = pg_filter_select('ship_to_id', $switch_options, (string) $ship_to_id, array('label' => lang('Delivery'), 'action' => 'add_return.php', 'keep' => array('order_id'), 'id' => 'ship_to_switch'));
    }

    // The delivery's parcels.
    $output_parcels = '';

    foreach ((!empty($state['parcels']) ? $state['parcels'] : array()) as $parcel) {
        $output_parcels .= '<li>' . h($parcel['number'])
            . (($parcel['carrier'] !== '') ? ' · ' . h(pg_return_carrier_label($parcel['carrier'])) : '')
            . (($parcel['delivered'] !== '') ? ' · ' . h(lang(array('string' => 'delivered on {var:1}', 'vars' => array(pg_return_day_text($parcel['delivered']))))) : '')
            . '</li>';
    }

    // When the return period ends, and whether a request recorded today
    // comes within it. A counter sale has none (only its day is shown), nor has
    // a line without a delivery.
    if ($counter) {
        $output_window = '
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Handed over')) . ':</span>
                            <span class="col text-end">' . h(pg_return_day_text($state['ship_to']['delivery_date'])) . '</span>
                        </div>';
    } elseif ($at_once) {
        $output_window = '
                        <p class="small fg-secondary mb-0">' . h(lang('There is nothing to send back. The return is recorded as received; the money is given back next.')) . '</p>';
    } elseif ($timing) {
        $output_window = '
                        <div class="row">
                            <span class="col fg-secondary">' . h($timing['estimated'] ? lang('Delivered (estimated)') : lang('Delivered')) . ':</span>
                            <span class="col text-end">' . h(pg_return_day_text($timing['delivered'])) . '</span>
                        </div>' . (($timing['legal_deadline'] !== '') ? '
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Legal period ends')) . ':</span>
                            <span class="col text-end">' . h(pg_return_day_text($timing['legal_deadline'])) . '</span>
                        </div>' : '') . '
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Return period ends')) . ':</span>
                            <span class="col text-end">' . h(pg_return_day_text($timing['deadline'])) . '</span>
                        </div>
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Today')) . ':</span>
                            <span class="col text-end">' . ($timing['in_time']
                                ? '<span class="fg-success">' . h(lang('within the return period')) . '</span>'
                                : '<span class="fg-danger">' . h($timing['estimated'] ? lang('after the return period (estimated)') : lang('after the return period')) . '</span>') . '</span>
                        </div>';
    } else {
        $output_window = '
                        <p class="small fg-secondary mb-0">' . h(lang('No delivery date is known for this delivery, so the return period cannot be worked out.')) . '</p>';
    }

    echo
        pg_page_shell(array(
            'title'               => lang('Record a Return Request'),
            'extra classes'       => 'store pg-measure-edit',
            'icon'                => 'store',
            'heading'             => lang('Record a Return Request'),
            'heading_description' => $counter
                ? lang('For goods sold at the counter that the customer brought back. They are recorded as received; the money is given back next.')
                : ($at_once
                    ? lang('For what the order gave without sending it, such as event tickets. It is recorded as received; the money is given back next.')
                    : lang('For a return the customer asked for by phone, by e-mail or in the shop. It then follows the same steps as one asked for from their account.')),
            'cancel'              => array('enable' => 'true', 'url' => 'view_order.php?id=' . $order_id),
            'breadcrumb'          => array(
                array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
                array('label' => lang(array('string' => 'Order {var:1}', 'vars' => array($order_number))), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_order.php?id=' . $order_id),
                array('label' => lang('Record a Return Request')),
            ),
        )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->output_notices() . '
    ' . pg_screen_toolbar(array('search' => $output_switch)) . '
    ' . $output_breach . $output_unpaid . '
    <form method="post" action="add_return.php" autocomplete="off" submitshortcut="submit_create">
        ' . get_token_field() . '
        <input type="hidden" name="order_id" value="' . $order_id . '">
        <input type="hidden" name="ship_to_id" value="' . $ship_to_id . '">
        <div class="row g-7">
            <div class="col-12 lg:col-8 2xl:col-9 order-1">
                <div class="card mb-7">
                    <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                        <span>' . h(lang('Items to Return')) . '</span>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th scope="col">' . h(lang('Product')) . '</th>
                                        <th scope="col" class="text-end">' . h(lang('Ordered')) . '</th>
                                        <th scope="col" class="text-end">' . h(lang('Already in a return')) . '</th>
                                        <th scope="col" class="text-end">' . h(lang('To return')) . '</th>
                                    </tr>
                                </thead>
                                <tbody>' . $output_lines . '
                                </tbody>
                            </table>
                        </div>' . (($kept !== '') ? '
                        <div class="form-text">' . h($kept) . '</div>' : '') . '
                    </div>
                </div>
                ' . $output_stock . '
                <div class="card mb-7">
                    <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                        <span>' . h(lang('Reason for the return')) . '</span>
                    </div>
                    <div class="card-body">
                        <div class="mb-5 pg-field-span-6">
                            <label for="reason" class="form-label">' . h(lang('Reason')) . '</label>
                            ' . $liveform->output_field(array('type' => 'select', 'name' => 'reason', 'id' => 'reason', 'options' => pg_return_reason_options(lang('Choose a reason')), 'class' => 'form-control', 'required' => 'required')) . '
                        </div>
                        <div class="mb-5">
                            <label for="note" class="form-label">' . h(lang('The customer\'s note')) . '</label>
                            ' . $liveform->output_field(array('type' => 'textarea', 'name' => 'note', 'id' => 'note', 'rows' => '3', 'maxlength' => PG_RETURN_NOTE_MAX, 'class' => 'form-control', 'aria-describedby' => 'note_help')) . '
                            <div id="note_help" class="form-text">' . h(lang('The customer\'s reason in their words. Needed with "Another reason". The customer can see it on their order page and in the e-mail.')) . '</div>
                        </div>
                        ' . $output_notify . '
                    </div>
                </div>
            </div>
            <div class="col-12 lg:col-4 2xl:col-3 order-2">
                <div class="position-sticky" style="top:3.3rem;">
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Order')) . '</h2>
                        <div class="card-body small">
                            <div class="row">
                                <span class="col fg-secondary">' . h(lang('Order Number')) . ':</span>
                                <span class="col text-end"><a href="view_order.php?id=' . $order_id . '">' . h($order_number) . '</a></span>
                            </div>
                            <div class="row">
                                <span class="col fg-secondary">' . h(lang('Order Date')) . ':</span>
                                <span class="col text-end">' . h(pg_return_time_text($order['order_date'])) . '</span>
                            </div>
                            ' . (((string) pg_payment_method_label($order['payment_method']) !== '') ? '<div class="row">
                                <span class="col fg-secondary">' . h(lang('Payment Method')) . ':</span>
                                <span class="col text-end">' . h(pg_payment_method_label($order['payment_method'])) . '</span>
                            </div>' : '') . '
                            <hr>
                            <div class="fw-semibold">' . h($customer) . '</div>
                            ' . (($mail_to !== '') ? '<div><a href="mailto:' . h($mail_to) . '">' . h($mail_to) . '</a></div>' : '') . '
                            ' . (((string) $order['billing_phone_number'] !== '') ? '<div>' . pg_phone_call_link($order['billing_phone_number']) . '</div>' : '') . '
                        </div>
                    </div>
                    <div class="card mb-7">
                        <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Delivery')) . '</h2>
                        <div class="card-body small">
                            <div class="fw-semibold mb-3">' . h($delivery['label']) . '</div>
                            ' . (($output_parcels !== '') ? '<ul class="ps-5 mb-3">' . $output_parcels . '</ul>' : '') . '
                            ' . $output_window . '
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" name="submit_create" value="1" class="btn my-1 btn-solid theme-primary"' . $output_confirm . '><i class="bi bi-arrow-return-left me-3" aria-hidden="true"></i><span class="pg-btn-label">' . h(lang('Record the Return Request')) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
</main>' . output_footer();

    $liveform->remove_form();
}
