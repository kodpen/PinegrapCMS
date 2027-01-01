<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One return request, for whoever manages the orders: its lines, the
 * customer's reason and words, the delivery and its deadlines, and the moves
 * staff may make (includes/fn/returns.php, pg_return_staff_actions()):
 *
 *   action=approve   note (shown to the customer), carrier, carrier_code; the
 *                    note is required when neither of them is given and the
 *                    site has no address to name
 *   action=without_goods note: the goods are not wanted back (a request, which
 *                    is approved by it, or an approved return whose goods were
 *                    not sent); the refund follows without them
 *   action=reject    note (required: the customer is told why)
 *   action=shipped   tracking_number, carrier (the parcel left the customer)
 *   action=received  the goods are back; also on a return closed while its
 *                    parcel was on its way
 *   action=not_sent  on such a return: nothing was sent, its goods are free
 *   action=close     the case is settled outside these steps; goods_back (yes
 *                    or no) is asked once the goods were received: yes, they
 *                    went back to the customer, frees them to be returned
 *                    again, and may still be said on a closed return
 *   action=label     a return label from the carrier label service of the
 *                    approval's carrier; its code becomes the return code
 *   action=pieces    piece_<line>_<piece>: which pieces of a line come back
 *                    (includes/fn/return_pieces.php)
 *   action=received  the goods' stock as well: fit_<line>, fit_into_<line>,
 *                    unfit_into_<line>, unfit_reason_<line>, a set's
 *                    part_<line>_<product> and kept_<line>_<product>
 *                    (pg_return_stock_posted())
 *   action=stock     the same fields of a return already received, with
 *                    stock_seen (pg_return_stock_seen())
 *   action=refund    refund_amount, refund_method (driver, manual or credit),
 *                    refund_reference: the money back once the goods are
 *                    here, or are not wanted; put_stock_back, with
 *                    put_stock_back_shown: the units that never left the
 *                    shop go back into stock (return_refund_unsent.php)
 *
 * Every form also posts status_was, the status the page showed: a return
 * that is in another status by then is not moved (the page is shown again).
 *
 * Approving, rejecting and refunding mail the customer unless the form's tick
 * is taken out (notify, with notify_asked: includes/fn/return_mail_tick.php).
 * Every move is written to the audit trail and the activity log. A refund of
 * an order with an issued invoice goes on to its return invoice, filled in
 * with the same lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

if (pg_post_body_discarded()) {
    output_error(lang('The request was too large for this server and arrived empty.'), 413);
}

$user = validate_user();
validate_ecommerce_access($user);

pg_shop_part_refuse('returns');

// Each of these is one value: one sent as an array counts as not given.
pg_request_single_values(array('id', 'action', 'status_was', 'note', 'carrier', 'carrier_code', 'tracking_number', 'refund_amount', 'refund_method', 'refund_reference', 'refunded_was', 'goods_back', 'notify', 'notify_asked', 'put_stock_back', 'put_stock_back_shown'));

$liveform = new liveform('view_return');
$return_id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
$return = pg_return_load($return_id);

if (!$return) {
    output_error(lang('The return could not be found.') . ' <a href="view_returns.php">' . h(lang('All Returns')) . '</a>');
}

// Opening the return reads its bell rows for the person who opened it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_mail_tick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
pg_notification_record_opened('return', $return['id'], $user);

$return_id = (int) $return['id'];
$here = PATH . SOFTWARE_DIRECTORY . '/view_return.php?id=' . $return_id;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_token_field();

    // What was typed comes back only with a refusal; a move that went
    // through leaves the forms empty.
    $refuse = function ($field, $message) use ($liveform, $here) {
        $liveform->add_fields_to_session();
        $liveform->mark_error($field, h($message));
        go($here);
    };

    $targets = array(
        'approve'  => 'approved',
        'reject'   => 'rejected',
        'shipped'  => 'shipped',
        'received' => 'received',
        'close'    => 'closed',
    );

    $action = isset($_POST['action']) ? (string) $_POST['action'] : '';
    $notify = pg_return_mail_asked($_POST);

    // The status the page showed. A form without it was drawn before it
    // carried the status, and is refused like any other page left open while
    // the return moved. This check gives every such page one sentence; the
    // guard is the same comparison made again under the order's return lock
    // (status_was below, pg_return_move()), where a click that waited on a
    // refund is caught too. The refund re-reads under that lock as well and
    // takes only a received return (pg_return_refund()).
    $shown = (isset($_POST['status_was']) && is_string($_POST['status_was'])) ? $_POST['status_was'] : '';

    if (!pg_return_status_seen($shown, (string) $return['status'])) {
        $refuse('_error', lang('The return was changed in the meantime. Open it again.'));
    }

    // The Exchange card: its sums, and the order made of them.
    if (($action === 'exchange_sums') || ($action === 'exchange_make')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_card.php');
        $exchanged = pg_return_exchange_post($return_id, $action, $_POST, (int) $user['id']);

        if ($exchanged['error'] !== '') {
            $liveform->mark_error('_error', h($exchanged['error']));
        } elseif ($exchanged['ok']) {
            $liveform->add_notice(h($exchanged['notice']));
        }

        go($here . '#exchange');
    }

    // Where the goods of a received return went, said later or put right.
    if ($action === 'stock') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $stocked = pg_return_stock_save($return_id, pg_return_stock_posted(pg_return_stock_lines($return), $_POST), (int) $user['id'],
            array('seen' => is_string($_POST['stock_seen'] ?? null) ? $_POST['stock_seen'] : ''));

        if (!$stocked['ok']) {
            // What another person saved is shown, never this page's figures.
            if ($stocked['code'] === 'changed') {
                $liveform->mark_error('_error', h($stocked['error']));
                go($here);
            }

            $refuse('_error', $stocked['error']);
        }

        $liveform->add_notice(h($stocked['texts'] ? implode(' ', $stocked['texts']) : lang('Saved. No stock had to be moved.')));
        go($here);
    }

    // A return label for an approved request (pg_return_create_label()): the
    // request keeps its status, its return code becomes the label's code.
    if ($action === 'label') {
        $label = pg_return_create_label($return_id, (int) $user['id'], ($_POST['confirm_unclear'] ?? '') === '1');

        if (!$label['ok']) {
            $refuse('_error', $label['error']);
        }

        $liveform->add_notice(h($label['mailed']
            ? lang(array('string' => 'The return label was created. Its return code {var:1} was sent to the customer by e-mail.', 'vars' => array($label['code'])))
            : pg_return_mail_failure_text(lang(array('string' => 'The return label was created with the return code {var:1}, but the e-mail to the customer could not be sent.', 'vars' => array($label['code']))), $label['mail_error'])));
        go($here);
    }

    // The money back: its own path, because it moves money before it moves
    // the return (pg_return_refund()).
    if ($action === 'refund') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');

        $refund_asked = pg_return_refund_plan($return);
        $refund_currency = ($refund_asked !== null) ? pg_order_amount_currency($refund_asked['order'], BASE_CURRENCY_CODE) : '';
        $refund_typed = isset($_POST['refund_amount']) ? $_POST['refund_amount'] : '';
        $cents = pg_return_amount_cents($refund_typed, $refund_currency);

        if ($cents < 0) {
            $refuse('refund_amount', lang('Enter the amount to refund, such as 120 or 120.50.'));
        }

        if ($refund_asked !== null) {
            $fraction = pg_money_fraction_refusal(lang('Amount to refund'), $cents, $refund_currency, $refund_asked['suggested'], $refund_typed);

            if ($fraction !== '') {
                $refuse('refund_amount', $fraction);
            }
        }

        $refunded = pg_return_refund($return_id, array(
            'amount'    => $cents,
            'method'    => isset($_POST['refund_method']) ? (string) $_POST['refund_method'] : 'manual',
            'reference' => isset($_POST['refund_reference']) ? (string) $_POST['refund_reference'] : '',
            // The refunded total the card showed: a refund made since then,
            // from the order screen say, may have covered this return.
            'refunded_was' => $_POST['refunded_was'] ?? null,
            // The yes to the question below.
            'money_elsewhere' => pg_refund_elsewhere_posted($_POST),
            'notify' => $notify,
            'money_to_buyer' => pg_return_money_to_buyer_posted($_POST),
            'put_stock_back' => pg_order_cancel_stock_asked($_POST['put_stock_back_shown'] ?? '', $_POST['put_stock_back'] ?? ''),
        ), (int) $user['id']);

        // Part of the money pays another invoice by now: nothing was
        // refunded, and the screen asks once more.
        if ($refunded['code'] === 'money_elsewhere') {
            $refund_words = pg_return_refund_words(isset($_POST['refund_method']) ? (string) $_POST['refund_method'] : 'manual');
            pg_refund_elsewhere_keep('view_return.php', $return_id, $_POST, $refunded['elsewhere'], array(
                'title'  => $refund_words['again'],
                'button' => $refund_words['button'],
            ));
            $liveform->add_fields_to_session();
            $liveform->add_warning(h($refunded['error']) . ' ' . h(lang('Nothing has been refunded yet.')));
            go($here);
        }

        if (!$refunded['ok']) {
            $refuse('_error', $refunded['error']);
        }

        if ($refunded['amount'] === 0) {
            $done = lang('The return was marked as refunded.');
        } elseif (($refunded['mailed'] === false) && empty($refunded['credit']) && (pg_return_mail_context($return_id) === null)) {
            // A walk-in customer: there is no address to write to.
            $done = lang(array('string' => 'The refund of {var:1} was recorded.', 'vars' => array($refunded['amount_text'])));
        } elseif (!empty($refunded['credit'])) {
            $credit_vars = array($refunded['amount_text'], pg_return_money_text($refunded['credit']));
            $done = pg_return_mail_notice($refunded,
                lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}.', 'vars' => $credit_vars)),
                lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}. The customer was told by e-mail.', 'vars' => $credit_vars)),
                lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}, but the e-mail to the customer could not be sent.', 'vars' => $credit_vars)));
        } else {
            $done = pg_return_mail_notice($refunded,
                lang(array('string' => 'The refund of {var:1} was recorded.', 'vars' => array($refunded['amount_text']))),
                lang(array('string' => 'The refund of {var:1} was recorded. The customer was told by e-mail.', 'vars' => array($refunded['amount_text']))),
                lang(array('string' => 'The refund of {var:1} was recorded, but the e-mail to the customer could not be sent.', 'vars' => array($refunded['amount_text']))));
        }

        // Units staff had said never left the shop, and that were sent since.
        if ((string) $refunded['gone'] !== '') {
            $done .= ' ' . $refunded['gone'];
        }

        // An issued invoice gets its return invoice for the same lines next,
        // filled in; whoever may write in the ERP checks it and saves. Nothing is
        // issued without them.
        $erp = $refunded['erp'];

        if (is_array($erp) && ((int) $erp['invoice_id'] > 0) && !empty($erp['quantities']) && pg_return_erp_hand_off($user)) {

            $liveform_return = new liveform('add_erp_return');
            $liveform_return->add_notice(h($done) . ' ' . h(lang('Issue the return invoice for the same lines to finish.')));

            // Less was given back than the goods are worth, a course left
            // half way say: whole pieces would credit the rest as well.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
            $refund_less = pg_return_refund_less_text((int) $refunded['amount'], pg_return_refund_less_worth((array) $refund_asked), function ($amount) use ($refund_asked) {
                return pg_return_money_text($amount, $refund_asked['order']);
            }, in_array(0, $erp['quantities'], true));

            foreach (array_filter(array((string) $refunded['short'], $refund_less), 'strlen') as $refund_warning) {
                $liveform_return->add_warning(h($refund_warning));
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
            $erp['quantities'] = pg_return_refund_more_quantities(erp_order_refund_lines((int) $return['order_id']), $erp['quantities'], (int) $refunded['amount']);
            go(PATH . SOFTWARE_DIRECTORY . '/add_erp_return.php?' . http_build_query(array(
                'invoice_id' => (int) $erp['invoice_id'],
                'back_order' => (int) $return['order_id'],
                'refund'     => erp_return_hand_off_keep((int) $erp['invoice_id'], $erp['quantities'], (int) $return['id']),
            )));
        }

        $liveform->add_notice(h($done));

        if ((string) $refunded['short'] !== '') {
            $liveform->add_warning(h($refunded['short']));
        }

        go($here);
    }

    // Which pieces come back, said later or put right.
    if ($action === 'pieces') {
        $pieces_error = pg_return_pieces_save($return_id, $_POST, $shown);

        if ($pieces_error !== '') {
            $refuse('_error', $pieces_error);
        }

        $liveform->add_notice(h(lang('The pieces that come back were saved.')));
        go($here);
    }

    // The parcel of a closed return was never sent.
    if ($action === 'not_sent') {
        $freed = pg_return_not_sent($return_id, array('status_was' => $shown));

        if (!$freed['ok']) {
            $refuse('_error', $freed['error']);
        }

        $liveform->add_notice(h(lang('It was recorded that nothing was sent. The return no longer holds its goods.')));
        go($here);
    }

    // The goods are not wanted back: nothing is to be sent, and the refund
    // form opens at once.
    if ($action === 'without_goods') {
        $waived = pg_return_waive_goods($return_id, array(
            'status_was' => $shown,
            'note' => isset($_POST['note']) ? (string) $_POST['note'] : '',
            'notify' => $notify,
        ), (int) $user['id']);

        if (!$waived['ok']) {
            $refuse('_error', $waived['error']);
        }

        $liveform->add_notice(h(pg_return_mail_notice($waived,
            lang('The return goes on without the goods.'),
            lang('The return goes on without the goods. The customer was told by e-mail that nothing has to be sent back.'),
            lang('The return goes on without the goods, but the e-mail to the customer could not be sent.'))));
        go($here);
    }

    if (!isset($targets[$action])) {
        $refuse('_error', lang('Invalid request.'));
    }

    $to = $targets[$action];

    // Where the goods are is asked, never guessed: a return closed with them
    // in the shop holds them, one whose goods went back does not. Tickets that
    // were sent to no address never left the customer.
    $tickets_alone = false;

    if (($action === 'close') && pg_return_can_give_back($return)) {
        $tickets_alone = pg_return_tickets_alone(pg_return_delivery_state($return['order_id'], $return['ship_to_id']), pg_return_tickets_lines((array) $return['items'], $return_id));
        $goods_back = $tickets_alone ? 'yes' : (isset($_POST['goods_back']) ? (string) $_POST['goods_back'] : '');

        if (!in_array($goods_back, array('yes', 'no'), true)) {
            $refuse('goods_back', lang('Choose whether the goods went back to the customer.'));
        }

        $to = ($goods_back === 'yes') ? 'given_back' : 'closed';
    }

    // A target the status does not allow (the page showed this status, so
    // only a crafted request gets here): said plainly rather than as the two
    // statuses.
    if (!in_array($to, pg_return_staff_actions((string) $return['status'], $return), true)) {
        $refuse('_error', lang('This return was changed in the meantime and can no longer be moved that way.'));
    }

    $options = array('status_was' => $shown);

    if (($to === 'approved') || ($to === 'rejected')) {
        $options['note'] = isset($_POST['note']) ? (string) $_POST['note'] : '';
        $options['notify'] = $notify;
    }

    if ($to === 'approved') {
        $options['carrier'] = isset($_POST['carrier']) ? (string) $_POST['carrier'] : '';
        $options['carrier_code'] = isset($_POST['carrier_code']) ? (string) $_POST['carrier_code'] : '';
    }

    if ($to === 'shipped') {
        $options['tracking_number'] = isset($_POST['tracking_number']) ? (string) $_POST['tracking_number'] : '';

        // An empty choice keeps the carrier given with the approval.
        if (isset($_POST['carrier']) && (trim((string) $_POST['carrier']) !== '')) {
            $options['carrier'] = (string) $_POST['carrier'];
        }
    }

    if ($to === 'received') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
        $options['stock'] = pg_return_stock_posted(pg_return_stock_lines($return), $_POST);
    }

    $moved = pg_return_staff_move($return_id, $to, $options, (int) $user['id']);

    if (!$moved['ok']) {
        $refuse(($moved['code'] === 'note_required') ? 'note' : '_error', $moved['error']);
    }

    switch ($to) {
        case 'approved':
            $liveform->add_notice(h(pg_return_mail_notice($moved,
                lang('The return was approved.'),
                lang('The return was approved. The customer was told by e-mail how to send the goods.'),
                lang('The return was approved, but the e-mail to the customer could not be sent.'))));
            break;
        case 'rejected':
            $liveform->add_notice(h(pg_return_mail_notice($moved,
                lang('The return was rejected.'),
                lang('The return was rejected. The customer was told by e-mail.'),
                lang('The return was rejected, but the e-mail to the customer could not be sent.'))));
            break;
        case 'shipped':
            $liveform->add_notice(h(lang('The parcel was recorded as sent back.')));
            break;
        case 'received':
            $liveform->add_notice(h(implode(' ', array_merge(array(lang('The goods were marked as received.')), $moved['stock']['texts']))));
            break;
        case 'closed':
            $liveform->add_notice(h(lang('The return was closed.')));
            break;
        case 'given_back':
            $liveform->add_notice(h(implode(' ', array_merge(array($tickets_alone
                ? lang('The return was closed. Its tickets stay with the customer and can be returned again.')
                : lang('The goods were recorded as back with the customer. They can be returned again.')), $moved['stock']['texts']))));
            break;
    }

    go($here);
}

// ---------------------------------------------------------------------------
// What the screen shows.
// ---------------------------------------------------------------------------

$order = db_item(
    "SELECT id, order_number, status, (total + gift_card_discount) AS order_money, payment_method, order_date, user_id, contact_id,
        billing_first_name, billing_last_name, billing_company, billing_country, billing_email_address, billing_phone_number"
        . (pg_order_charged_ready() ? ', charged_currency' : '')
        . (pg_schema_has('orders', 'erp_on_account') ? ', erp_on_account' : '')
        . (pg_schema_has('orders', 'erp_invoice_id') ? ', erp_invoice_id' : '')
        . (pg_schema_has('orders', 'paid_at') ? ', paid_at' : '') . ", total, type, transaction_id, refunded_amount
    FROM orders
    WHERE id = '" . (int) $return['order_id'] . "'");
$order = $order ? pg_contact_since_rows('orders', array($order))[0] : $order;

$order_number = ($order && ((string) $order['order_number'] !== '')) ? (string) $order['order_number'] : (string) (int) $return['order_id'];
$status = (string) $return['status'];
$state = pg_return_delivery_state($return['order_id'], $return['ship_to_id']);
$lines = pg_return_order_lines($return['order_id'], $return['ship_to_id'], true);
$actions = pg_return_staff_actions($status, $return);
$without_goods = pg_return_without_goods($return);
// Units that never left the shop: no way back to choose, no goods to receive.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_never_left.php');
$never_left = pg_return_never_left($return);
$reasons = pg_return_reasons();
$carriers = function_exists('pg_shipping_carriers') ? pg_shipping_carriers() : array();
$people = pg_return_user_names(array($return['requested_by'], $return['decided_by']));

// What every form posts besides its own fields: the token, the return and the
// status this page shows. The status is printed from the row, never through
// the liveform: a refused post keeps its fields in the session, and a status
// filled back from there would send the stale one again on the next click.
// autocomplete="off" is outside the HTML spec on a hidden input, but it stops
// Firefox from restoring a status saved before a reload.
$form_keys = get_token_field() . '
                        <input type="hidden" name="id" value="' . $return_id . '">
                        <input type="hidden" name="status_was" value="' . h($status) . '" autocomplete="off">';

// The lines of the return, with what each one is in the order.
$output_lines = '';

$return_lines = pg_return_tickets_lines(pg_return_pieces_lines($return['items'], $return_id), $return_id);
$tickets_alone = pg_return_tickets_alone($state, $return_lines);

// What each set held when it was sold, and where the goods go or went
// (includes/fn/returns_stock.php).
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
$stock_read = pg_return_stock_lines($return);

foreach (array_map('pg_return_later_shown', $return_lines) as $item) {
    $output_pieces = '';
    $contents_text = isset($stock_read[(int) $item['order_item_id']]) ? pg_return_stock_contents_text($stock_read[(int) $item['order_item_id']], true) : '';

    if ($contents_text !== '') {
        $output_pieces .= '<div class="small fg-secondary">' . h($contents_text) . '</div>';
    }

    foreach (pg_return_pieces_told($item) as $told) {
        $output_pieces .= '<div class="small fg-secondary">' . h($told) . '</div>';
    }

    if (pg_return_pieces_unsaid($item)) {
        $output_pieces .= '<div class="small fg-secondary">' . h(lang('Which of its pieces come back was not said.'))
            . ((!empty($item['tickets']) && in_array($status, pg_return_open_statuses(), true)) ? ' ' . h(lang('The refund ends the tickets not checked in first.')) : '') . '</div>';
    }

    $line = isset($lines[(int) $item['order_item_id']]) ? $lines[(int) $item['order_item_id']] : null;

    $output_lines .= '
                            <tr>
                                <td class="text-break" style="min-width:6.5rem">' . h((string) $item['name']) . (($line && ($line['code'] !== '')) ? '<div class="small fg-secondary">' . h($line['code']) . '</div>' : '') . ($line ? pg_return_sent_html($line, 'small fg-secondary') : '') . $output_pieces . '</td>
                                <td class="text-end">' . ($line ? (int) $line['quantity'] : '') . '</td>
                                <td class="text-end fw-semibold">' . (int) $item['quantity'] . '</td>
                                <td class="text-end">' . ($line ? h(pg_return_money_text($line['price'], $order ? $order : null)) : '') . '</td>
                            </tr>';
}

// While the return is open: more is asked back than ever left the shop.
$sent_beyond = in_array($status, pg_return_open_statuses(), true)
    ? pg_return_sent_beyond_text(array_intersect_key($lines, array_flip(array_map('intval', array_column($return['items'], 'order_item_id')))),
        pg_payment_refund_on_order_screen((array) db_item("SELECT * FROM orders WHERE id = '" . (int) $return['order_id'] . "'")))
    : '';

// The carrier choices: the known carriers, plus the stored or suggested one
// when it is a name typed by hand.
$carrier_options = function ($current, $empty_label) use ($carriers) {
    $html = '<option value="">' . h($empty_label) . '</option>';
    $current = (string) $current;
    $found = false;

    foreach ($carriers as $key => $entry) {
        $selected = ($key === $current);
        $found = $found || $selected;
        $html .= '<option value="' . h($key) . '"' . ($selected ? ' selected' : '') . '>' . h((string) $entry['name']) . '</option>';
    }

    if (($current !== '') && !$found) {
        $html .= '<option value="' . h($current) . '" selected>' . h($current) . '</option>';
    }

    return $html;
};

$field_value = function ($field, $default) use ($liveform) {
    return $liveform->field_in_session($field) ? (string) $liveform->get_field_value($field) : (string) $default;
};

$output_forms = '';
// The tick beside the buttons that write to the customer. One such form
// stands on the page at a time; a refused post keeps the tick as it was sent,
// and every other time it is on.
$can_mail = (pg_return_mail_context($return_id) !== null);
$goods_went_to = pg_return_present_for($state, pg_return_customer_name($order));
$output_notify = pg_return_mail_tick_html($can_mail,
    !$liveform->field_in_session('notify_asked') || ((string) $liveform->get_field_value('notify') !== ''),
    $goods_went_to);
// A cancelled order's money does not go back with the return.
$order_open = $order && pg_return_refund_order_open((string) $order['status']);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');
$stock_open = pg_return_stock_open($return);
$stock_lines = ($stock_open || in_array('received', $actions, true)) ? $stock_read : array();
$stock_locations = pg_stock_has_locations() ? pg_stock_locations() : array();
// The lines whose pieces carry their own texts and do not all come back.
// A refused save shows the ticks as they were sent.
$output_choose = '';
$ticked_kept = $liveform->field_in_session('pieces_form');

foreach (pg_return_pieces_choosable($return) as $choosable) {
    $output_choose .= '
                        <div class="mb-5"><div class="text-break">' . h((string) $choosable['name']) . ' × ' . (int) $choosable['quantity'] . '</div>'
        . pg_return_pieces_form_html($choosable, $ticked_kept ? pg_return_pieces_kept($choosable, $liveform) : $choosable['pieces'], true) . '</div>';
}

$output_choose = ($output_choose !== '') ? '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Pieces that come back')) . '</div>
                <div class="card-body">
                    <form method="post" action="view_return.php">
                        ' . $form_keys . '
                        <input type="hidden" name="pieces_form" value="1">
                        ' . $output_choose . '
                        <button type="submit" name="action" value="pieces" class="pg-button pg-button-quiet">' . h(lang('Save')) . '</button>
                    </form>
                </div>
            </div>' : '';

// One return goes one way with all its lines.
$without_goods_help = lang('Without the goods: nothing is sent back and you can refund at once, for goods that arrived broken, for example. It counts for every item of this return. To have only some of them back, record two returns.');

// Approve or reject a request.
if (in_array('approved', $actions, true)) {
    $suggested = pg_return_suggested_approval($return, $state);
    $approval_codes = pg_return_approval_codes(pg_return_previous_approvals($return_id));

    // What the customer is told when no code is given. Without an address a
    // carrier's name is enough to approve.
    $came_back = pg_return_came_back($return);
    $send_address = pg_return_send_address();
    $send_address_hidden = !pg_return_needs_address($field_value('carrier_code', $suggested['carrier_code']))
        || (($send_address === '') && (trim($field_value('carrier', $suggested['carrier'])) !== ''));
    $send_address_text = ($send_address !== '')
        ? lang(array('string' => 'Without a return code the customer is told to send the goods to: {var:1}. Use the note only for what differs.', 'vars' => array($send_address)))
        : pg_return_approval_note_text();

    $output_forms .= '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Answer the Request')) . '</span>
                </div>
                <div class="card-body">
                    <form method="post" action="view_return.php">
                        ' . $form_keys . '
                        <div class="row g-5">
                            <div class="col-12">
                                <label for="note" class="form-label">' . h(lang('Note to the customer')) . '</label>
                                ' . $liveform->output_field(array('type' => 'textarea', 'name' => 'note', 'id' => 'note', 'rows' => '3', 'maxlength' => PG_RETURN_NOTE_MAX, 'class' => 'form-control', 'aria-describedby' => 'note_help')) . '
                                <div id="note_help" class="form-text">' . h(lang('Sent to the customer with the answer. Needed when you reject the request.')) . '</div>
                            </div>
                            ' . ($never_left ? '' : ($came_back ? '<div class="col-12"><div class="form-text mt-0">' . h(lang('The carrier brought the parcel back, so the customer is told that there is nothing to send.')) . '</div></div>' : '
                            <div class="col-12 md:col-6">
                                <label for="carrier" class="form-label">' . h(lang('Return carrier')) . '</label>
                                <select class="form-control" id="carrier" name="carrier" data-pg-return-codes="' . h(json_encode((object) $approval_codes)) . '">' . $carrier_options($field_value('carrier', $suggested['carrier']), lang('Not named')) . '</select>
                            </div>
                            <div class="col-12 md:col-4">
                                <label for="carrier_code" class="form-label">' . h(lang('Return code')) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'name' => 'carrier_code', 'id' => 'carrier_code', 'value' => $suggested['carrier_code'], 'maxlength' => '64', 'class' => 'form-control', 'autocomplete' => 'off', 'aria-describedby' => 'carrier_code_help')) . '
                                <div id="carrier_code_help" class="form-text">' . h(lang('The code the customer gives the carrier so that the shop pays for the parcel.')) . '</div>
                            </div>
                            <div class="col-12" aria-live="polite">
                                <div id="send_address_help" class="form-text mt-0 text-break" data-pg-address="' . (($send_address !== '') ? '1' : '0') . '"' . ($send_address_hidden ? ' hidden' : '') . '>' . h($send_address_text) . '</div>
                            </div>')) . '
                        </div>
                        ' . $output_notify . '
                        <div class="d-flex flex-wrap gap-3 mt-5">
                            ' . ($never_left ? '' : '<button type="submit" name="action" value="approve" class="btn btn-solid theme-primary"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>' . h(lang('Approve the Return')) . '</button>') . '
                            ' . (!$order_open ? '' : '<button type="submit" name="action" value="without_goods" class="btn ' . ($never_left ? 'btn-solid theme-primary' : 'btn-outline theme-secondary') . ' text-wrap" aria-describedby="without_goods_help" data-confirm-content="' . h(lang('The return is approved without the goods: nothing has to be sent back.')) . '"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>' . h(lang('Approve Without the Goods')) . '</button>') . '
                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline theme-warning align-self-center" data-confirm-content="' . h(lang('The request will be rejected.')) . '"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Reject the Return')) . '</button>
                        </div>
                        ' . ($order_open ? '<div id="without_goods_help" class="form-text">' . h($never_left ? lang('These units never left the shop, so there is nothing to send back. Once the return is refunded, the order no longer waits for them.') : $without_goods_help) . '</div>' : '') . '
                    </form>
                    <script>
                        // A return code belongs to its carrier: when staff pick
                        // another carrier, a code that is still the contracted
                        // code of the previous one (or empty) becomes the
                        // contracted code of the new one, or empty without one.
                        // A code typed by hand is left alone.
                        (function () {
                            var carrier = document.getElementById("carrier");
                            var code = document.getElementById("carrier_code");

                            if (!carrier || !code) {
                                return;
                            }

                            var codes = {};

                            try {
                                codes = JSON.parse(carrier.getAttribute("data-pg-return-codes") || "{}") || {};
                            } catch (error) {
                                codes = {};
                            }

                            var codeOf = function (key) {
                                return Object.prototype.hasOwnProperty.call(codes, key) ? String(codes[key]) : "";
                            };

                            var previous = carrier.value;
                            var address = document.getElementById("send_address_help");

                            // The address is told while there is no code, as
                            // pg_return_needs_address() says; that a note is
                            // needed, while there is no carrier either.
                            var showAddress = function () {
                                if (address) {
                                    address.hidden = (code.value.trim() !== "") || ((address.getAttribute("data-pg-address") !== "1") && (carrier.value.trim() !== ""));
                                }
                            };

                            code.addEventListener("input", showAddress);

                            carrier.addEventListener("change", function () {
                                var current = code.value.trim();

                                if ((current === "") || (current === codeOf(previous))) {
                                    code.value = codeOf(carrier.value);
                                }

                                previous = carrier.value;
                                showAddress();
                            });

                            showAddress();
                        })();
                    </script>
                </div>
            </div>';
}

// The goods on their way back, and their arrival.
$output_goods_card = '';

if (in_array('shipped', $actions, true) || in_array('received', $actions, true)) {
    $output_shipped = '';
    $output_not_sent = '';

    // Closed while the parcel was on its way: how it ended can still be said.
    if (pg_return_can_take_up($return)) {
        $output_shipped = '
                    <p class="small fg-secondary">' . h(lang('This return was closed before its parcel arrived, so its goods cannot be asked for again. Record how it ended.')) . '</p>';
        $output_not_sent = '
                    <form method="post" action="view_return.php" class="mt-5">
                        ' . $form_keys . '
                        <button type="submit" name="action" value="not_sent" class="pg-button pg-button-quiet" aria-describedby="not_sent_help" data-confirm-content="' . h(lang('The return stays closed and no longer holds its goods.')) . '"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>' . h(lang('Nothing Was Sent')) . '</button>
                        <div id="not_sent_help" class="form-text">' . h(lang('When the customer never handed the parcel over and still has the goods.')) . '</div>
                    </form>';
    }

    if (in_array('shipped', $actions, true)) {
        $output_shipped = '
                    <form method="post" action="view_return.php" class="mb-5">
                        ' . $form_keys . '
                        <div class="row g-5 align-items-end">
                            <div class="col-12 md:col-4">
                                <label for="tracking_number" class="form-label">' . h(lang('Tracking number of the parcel')) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'name' => 'tracking_number', 'id' => 'tracking_number', 'maxlength' => '100', 'class' => 'form-control', 'autocomplete' => 'off')) . '
                            </div>
                            <div class="col-12 md:col-6">
                                <label for="shipped_carrier" class="form-label">' . h(lang('Return carrier')) . '</label>
                                <select class="form-control" id="shipped_carrier" name="carrier">' . $carrier_options('', lang('As approved')) . '</select>
                            </div>
                            <div class="col-12 md:col-auto">
                                <button type="submit" name="action" value="shipped" class="btn btn-outline theme-secondary w-100">' . h(lang('Record as Sent Back')) . '</button>
                            </div>
                        </div>
                        <div class="form-text">' . h((pg_return_stated_at($return) > 0)
                            ? lang('When the customer says the parcel left without doing so on their order page. The money can then wait no longer: it is due 14 days after the withdrawal was stated, or the same day where those have passed.')
                            : lang('When the customer says the parcel left without doing so on their order page. The refund is due 14 days after the parcel reached the carrier.')) . '</div>
                    </form>';
    }

    // The approval asked for the goods, and nothing was sent yet. The note is
    // shown again: it may say where to send them.
    if (($status === 'approved') && !$without_goods && $order_open) {
        $output_not_sent = '
                    <form method="post" action="view_return.php" class="mt-7">
                        ' . $form_keys . '
                        <label for="without_goods_note" class="form-label">' . h(lang('Note to the customer')) . '</label>
                        <textarea name="note" id="without_goods_note" rows="2" maxlength="' . PG_RETURN_NOTE_MAX . '" class="form-control">' . h((string) $return['decision_note']) . '</textarea>
                        ' . $output_notify . '
                        <button type="submit" name="action" value="without_goods" class="mt-5 pg-button pg-button-quiet text-wrap" aria-describedby="without_goods_help" data-confirm-content="' . h(lang('Nothing has to be sent back any more, and you can refund at once.')) . '"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>' . h(lang('Refund Without the Goods')) . '</button>
                        <div id="without_goods_help" class="form-text">' . h($without_goods_help) . '</div>
                    </form>';
    } elseif ($without_goods) {
        $output_shipped = '
                    <p class="small fg-secondary">' . h(lang('Nothing has to be sent back. If a parcel comes all the same, mark its goods as received.')) . '</p>';
    }

    $output_received = in_array('received', $actions, true) ? '
                    <form method="post" action="view_return.php">
                        ' . $form_keys . '
                        ' . pg_return_stock_fields_html($stock_lines, $stock_locations, $field_value) . '
                        <button type="submit" name="action" value="received" class="btn ' . ($without_goods ? 'btn-outline theme-secondary' : 'btn-solid theme-primary') . ' text-wrap" data-confirm-content="' . h(lang('The goods of this return will be marked as received.')) . '"><i class="bi bi-box-seam me-1" aria-hidden="true"></i>' . h(lang('Mark the Goods Received')) . '</button>
                    </form>' : '';

    $output_goods_card = '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('The Goods')) . '</span>
                </div>
                <div class="card-body">
                    ' . $output_shipped . '
                    ' . $output_received . $output_not_sent . '
                </div>
            </div>';
}

// Without the goods the refund is the next step, so it stands first.
$output_forms .= $without_goods ? '' : $output_goods_card;

if ($stock_open) {
    $stock_refused = (bool) array_filter(array_keys($stock_lines), function ($id) use ($liveform, $stock_lines) {
        return $liveform->field_in_session('unfit_reason_' . $id) || $liveform->field_in_session('kept_' . $id . '_' . key($stock_lines[$id]['parts']));
    });

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');
    $unpaid_text = pg_return_later_unpaid_text($return);
    $output_forms .= (($unpaid_text !== '') ? '
            <div class="alert theme-warning mb-7" role="status">' . h($unpaid_text) . ' <a href="view_order.php?id=' . (int) $return['order_id'] . '">' . h(lang('Open the order')) . '</a></div>' : '')
        . pg_return_stock_card_html($stock_lines, $stock_locations, $field_value, $form_keys, $stock_refused);
}

// The request's return labels, and the button that makes one: shown while a
// carrier label service is on, or once the request has a label. When no
// service ships with the approval's carrier, staff read why and give the
// customer the code by hand.
$return_labels = pg_shipment_labels_ready() ? pg_shipment_label_return_rows($return_id) : array();
$label_drivers = (($status === 'approved') && !$without_goods && pg_shipment_labels_ready() && pg_shipment_labels_link_returns()) ? pg_shipment_label_drivers() : array();

if ($return_labels || $label_drivers) {
    $output_labels = '';

    foreach ($return_labels as $return_label) {
        $return_label_driver = pg_label_driver($return_label['driver']);
        $return_label_cancelled = ($return_label['state'] === 'cancelled');

        // One the service did not say it made has no code and no document.
        if (in_array($return_label['state'], array('asked', 'failed'), true)) {
            $output_labels .= '
                        <li class="d-flex flex-wrap align-items-center gap-3 py-2 border-bottom">
                            <span class="badge theme-danger text-wrap text-break">' . h(lang('The service did not say whether this label was created')) . '</span>
                            <span class="small fg-secondary">' . h($return_label_driver ? $return_label_driver['label'] : $return_label['driver']) . ' · ' . h(pg_return_time_text($return_label['created_at'])) . '</span>
                            ' . (($return_label['state'] === 'asked') ? '<span class="small w-100">' . h(lang('Check the shipment at the service. If the label is there, use its number; if it is not, create the label again.')) . '</span>' : '') . '
                        </li>';
            continue;
        }

        $output_labels .= '
                        <li class="d-flex flex-wrap align-items-center gap-3 py-2 border-bottom">
                            <span class="fw-medium text-break">' . h(pg_shipment_label_return_code($return_label)) . '</span>
                            <span class="small fg-secondary">' . h($return_label_driver ? $return_label_driver['label'] : $return_label['driver']) . ' · ' . h(pg_return_time_text($return_label['created_at'])) . '</span>
                            ' . ($return_label_cancelled ? '<span class="badge theme-secondary">' . h(lang('Cancelled')) . '</span>' : '') . '
                            <a class="btn btn-link pg-link-secondary py-0 ms-auto" href="shipment_label.php?id=' . (int) $return_label['id'] . '" target="_blank" rel="noopener"><i class="bi bi-printer me-1" aria-hidden="true"></i>' . h(lang('Print Label')) . '</a>
                        </li>';
    }

    // While one stands the button asks first and sends the yes.
    $label_asked = pg_shipment_label_asked_pick($return_labels, $return_id);
    $label_plan = $label_drivers ? pg_shipment_label_return_plan($return, $return_labels, $label_drivers, true) : null;
    $output_label_action = '';

    if ($label_plan && ($label_plan['driver'] !== '')) {
        $label_driver = pg_label_driver($label_plan['driver']);

        $output_label_action = '
                    <form method="post" action="view_return.php">
                        ' . $form_keys . '
                        ' . ($label_asked ? '<input type="hidden" name="confirm_unclear" value="1">' : '') . '
                        <button type="submit" name="action" value="label" class="btn btn-solid theme-primary" data-confirm-content="' . h(($label_asked ? pg_shipment_label_asked_refusal($label_asked)['error'] . ' ' : '') . lang(array('string' => 'A return label is created with {var:1}; the service may charge for it. Its code is sent to the customer by e-mail.', 'vars' => array($label_driver ? $label_driver['label'] : $label_plan['driver'])))) . '"><i class="bi bi-upc-scan me-1" aria-hidden="true"></i>' . h(lang('Create Return Label')) . '</button>
                    </form>';
    } elseif ($label_plan && ($label_plan['label_id'] === 0)) {
        $output_label_action = '
                    <p class="small fg-secondary mb-0">' . h($label_plan['error']) . '</p>';
    }

    $output_forms .= '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Return Label')) . '</span>
                </div>
                <div class="card-body">
                    ' . (($output_labels !== '') ? '<ul class="list-unstyled mb-5">' . $output_labels . '
                    </ul>' : '') . '
                    ' . $output_label_action . '
                    <div class="form-text">' . h(lang('A label is cancelled on the order\'s screen.')) . '</div>
                </div>
            </div>';
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_card.php');
$output_exchange = pg_return_exchange_card($return, $form_keys, $user);

// The money back, once the goods are here or are not wanted: through the payment's driver when
// it can give money back (pg_return_refund_plan()), otherwise recorded after
// it went back another way.
$refund_plan = pg_return_can_refund($return) ? pg_return_refund_plan($return) : null;

// The rest of a return whose order was paid back from its ERP card: why it is
// not given here.
if (($refund_plan === null) && ((int) $return['refunded_at'] > 0)) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
    $rest_by_hand = pg_return_rest_by_hand_text($return);
    $output_forms .= ($rest_by_hand === '') ? '' : '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Payment Refund')) . '</span>
                </div>
                <div class="card-body">
                    <p class="small fg-secondary mb-0">' . h($rest_by_hand) . '</p>
                </div>
            </div>';
}

// A refund refused because part of its money pays another invoice is asked
// about once more here.
$output_refund_question = '';

if ($refund_plan !== null) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    $output_refund_question = pg_refund_elsewhere_markup(pg_refund_elsewhere_take('view_return.php', $return_id), get_token_field());
}

// A cancelled order's money went back with the cancellation: no refund form,
// only why (pg_return_refund() refuses it as well).
if (($refund_plan !== null) && !pg_return_refund_order_open($refund_plan['order']['status'])) {
    $refund_plan = null;
    $output_forms .= '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Payment Refund')) . '</span>
                </div>
                <div class="card-body">
                    <p class="small fg-secondary mb-0">' . h(lang('The order was cancelled: its money goes back with the cancellation, not with the return.')) . '</p>
                </div>
            </div>';
}

if ($refund_plan !== null) {
    // The plan's amounts are in the currency the order was charged in.
    $money = function ($cents) use ($refund_plan) {
        return h(pg_return_money_text((int) $cents, $refund_plan['order']));
    };

    // Money paid back by hand may leave the payment service nothing to give.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
    $by_driver = ($refund_plan['driver'] !== '') && ($refund_plan['service_left'] > 0);
    $service_warning = pg_return_service_warning($refund_plan, $refund_plan['service_left'] < min($refund_plan['rest'], $refund_plan['remaining']));
    // So may it leave nothing for store credit, which is said where it gives
    // less than the goods come to.
    $has_account = pg_credit_refund_possible(pg_return_customer_id($return['order_id']));
    $credit_most = pg_return_credit_most($refund_plan);
    $credit_held = $has_account && !$refund_plan['second'] && ($refund_plan['credit_by_hand'] > 0);
    $by_credit = $has_account && (!$credit_held || ($credit_most > 0));
    $credit_text = ($credit_held && ($credit_most < $refund_plan['rest'])) ? pg_return_credit_most_text($refund_plan) : '';

    if (($credit_text !== '') && ($service_warning === '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_erp_paid_back.php');
        $credit_text = pg_order_erp_paid_back_text((int) $refund_plan['credit_by_hand'], pg_return_money_text((int) $refund_plan['credit_by_hand'], $refund_plan['order'])) . ' ' . $credit_text;
    }

    $paid_back_warning = trim($service_warning . ' ' . $credit_text);
    // Nothing to give back through the payment service: every part was kept,
    // or its money went back from the order screen; recording 0 closes the refund.
    $method = $field_value('refund_method', ($by_driver && ((int) $refund_plan['estimate'] > (int) $refund_plan['went'])) ? 'driver' : 'manual');
    $output_kept = '';

    foreach ($refund_plan['kept']['parts'] as $part) {
        $output_kept .= '<div class="fg-secondary">' . h(lang(array('string' => 'less {var:1} × {var:2} kept: {var:3}', 'vars' => array((int) $part['units'], $part['name'], pg_return_money_text((int) $part['amount'], $refund_plan['order']))))) . '</div>';
    }


    if ((!$by_driver && ($method === 'driver')) || (!$by_credit && ($method === 'credit')) || !in_array($method, array('driver', 'manual', 'credit'), true)) {
        $method = 'manual';
    }

    // Store credit: a card bound to the order's customer, the site's bonus
    // on top (pg_credit_refund_card_amount()).
    $refund_bonus = pg_credit_refund_bonus();
    $output_credit_method = $by_credit ? '
                            <div class="form-field">
                                <input class="radio" type="radio" name="refund_method" id="refund_method_credit" value="credit" autocomplete="off"' . (($method === 'credit') ? ' checked' : '') . '>
                                <label class="" for="refund_method_credit">' . h(($refund_bonus > 0)
                                    ? lang(array('string' => 'Give it as store credit, with a {var:1}% bonus', 'vars' => array(pg_format_number($refund_bonus, (floor($refund_bonus) == $refund_bonus) ? 0 : 2))))
                                    : lang('Give it as store credit')) . '</label>
                            </div>' : '';

    $output_methods = ($by_driver || $by_credit) ? '
                        <div class="mb-5">' . ($by_driver ? '
                            <div class="form-field">
                                <input class="radio" type="radio" name="refund_method" id="refund_method_driver" value="driver" autocomplete="off"' . (($method === 'driver') ? ' checked' : '') . '>
                                <label class="" for="refund_method_driver">' . h(lang(array('string' => 'Refund through {var:1}', 'vars' => array($refund_plan['driver_label'])))) . '</label>
                            </div>' : '') . '
                            <div class="form-field">
                                <input class="radio" type="radio" name="refund_method" id="refund_method_manual" value="manual" autocomplete="off"' . (($method === 'manual') ? ' checked' : '') . '>
                                <label class="" for="refund_method_manual">' . h(lang('Record a refund made another way')) . '</label>
                            </div>' . $output_credit_method . '
                        </div>' : '
                        <input type="hidden" name="refund_method" value="manual">';

    // Said only where there is payment money to give back another way: none
    // is left where the warning above says it went back by hand already.
    if (!$by_driver && ($service_warning === '') && (!$credit_held || ($refund_plan['credit_left'] > 0)) && !$refund_plan['payment_waiting'] && (($refund_plan['part'] === null) || ($refund_plan['credit_remaining'] > 0))) {
        $output_methods .= '
                        <p class="small fg-secondary">' . h(!empty($state['counter'])
                            ? lang('This order was paid at the counter. Give the money back there, from the till or on the card terminal, then record it here.')
                            : (($refund_plan['elsewhere'] !== '')
                                ? lang(array('string' => 'The keys of the provider that took this payment ({var:1}) are no longer stored on this site. Refund it on that provider\'s own screen, then record it here.', 'vars' => array($refund_plan['elsewhere'])))
                                : lang('The payment of this order cannot be refunded from here. Give the money back another way (a bank transfer, for example), then record it here.'))) . '</p>';
    }

    // The return invoice opens after the refund only for whoever may write in
    // the ERP (the redirect above); anyone else is told it still has to be issued.
    $output_erp_note = '';

    if ((int) $refund_plan['erp']['invoice_id'] > 0) {
        $output_erp_note = '
                        <p class="small fg-secondary mb-0 mt-3">' . h(pg_return_erp_hand_off($user)
                            ? lang(array('string' => 'After the refund, the return invoice for {var:1} opens with the same lines, ready to be checked and issued.', 'vars' => array($refund_plan['erp']['invoice_number'])))
                            : lang(array('string' => 'The return invoice for {var:1} is not issued here: someone who uses the ERP must issue it after the refund.', 'vars' => array($refund_plan['erp']['invoice_number'])))) . '</p>';
    }

    // Units that never left the shop go back on sale with the refund.
    $output_unsent_stock = '';

    if ((int) $return['refunded_at'] === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
        $gone = $never_left ? pg_return_never_left_gone_text($return, pg_return_unsent_count($return)) : '';
        $output_unsent_stock = (($gone !== '') ? '<div class="alert theme-warning mt-5 mb-5" role="status">' . h($gone) . '</div>' : '') . pg_return_unsent_stock_switch_html(
            pg_return_unsent_stock_offer($return, (int) $refund_plan['suggested'] > 0),
            !$liveform->field_in_session('put_stock_back_shown') || ((string) $liveform->get_field_value('put_stock_back') === '1'));
    }

    // A return refunded for less gives the rest: what went back with it, and
    // the warning where the payment service gave less than it was asked for.
    $second = $refund_plan['second'];
    $fell_short = null;
    $output_second = '';

    if ($second) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
        $fell_short = pg_return_fell_short($return, $refund_plan);
        $refund_plan['suggested'] = min($refund_plan['suggested'], $fell_short['owed'] ?? $refund_plan['suggested']);
        $vars = ($fell_short === null)
            ? array($refund_plan['given'], pg_return_refund_less_worth($refund_plan))
            : array($fell_short['given'], $fell_short['asked'], $fell_short['owed']);
        $vars = array_map(function ($cents) use ($refund_plan) {
            return pg_return_money_text((int) $cents, $refund_plan['order']);
        }, $vars);
        $output_second = ($fell_short === null) ? '
                    <p class="small fg-secondary">' . h(lang(array('string' => '{var:1} went back with this return. If more is to go back, up to {var:2} can be given here.', 'vars' => $vars))) . '</p>' : '
                    <div class="alert theme-warning mb-5" role="status">' . h(lang(array('string' => 'The payment service gave back {var:1} of the {var:2} asked for. {var:3} can still be given back to the customer here.', 'vars' => $vars))) . '</div>';
        $paid_back_text = pg_return_rest_paid_back_text($refund_plan);
        $output_second .= ($paid_back_text === '') ? '' : '
                    <p class="small fg-secondary">' . h($paid_back_text) . '</p>';
    }

    // Paid in part: the way to record the rest, when it did arrive.
    $receipt_url = ($refund_plan['part'] !== null)
        ? pg_order_part_payment_receipt_url(array('id' => (int) $return['order_id'], 'erp_invoice_id' => $refund_plan['part']['invoice_id']), array('left' => $refund_plan['part']['open']))
        : '';

    // The amount is a text box: a number box drops a comma the browser does
    // not read as the decimal mark, so 5,00 would be sent as 500. The server
    // checks the figure and the most that can be given back.
    $output_forms .= '
            <div class="card mb-7">
                <div class="card-header bg-reset border-0 pg-title-section d-flex justify-content-between align-items-center">
                    <span>' . h(lang('Payment Refund')) . '</span>
                </div>
                <div class="card-body">
                    <div class="row small mb-5">
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('The returned items come to')) . ':</span> <strong>' . $money($refund_plan['estimate']) . '</strong>' . $output_kept . '</div>
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('Refunded on this order so far')) . ':</span> ' . $money($refund_plan['refunded']) . '</div>
                        <div class="col-12 md:col-4"><span class="fg-secondary">' . h(lang('Left to refund on this order')) . ':</span> ' . $money($refund_plan[$has_account ? 'credit_left' : 'service_left']) . '</div>
                    </div>' . $output_second . ((($paid_back_warning !== '') && !$second) ? '
                    <div class="alert theme-warning mb-5" role="status">' . h($paid_back_warning) . '</div>' : '') . (((int) $refund_plan['went'] > 0) && !$second ? '
                    <div class="alert theme-warning mb-5" role="status">' . h(lang(array('string' => 'The order screen already gave back {var:1} for these products, so it is left out of the amount below. Record the refund with 0 when nothing more is owed.', 'vars' => array(pg_return_money_text((int) $refund_plan['went'], $refund_plan['order']))))) . '</div>' : '') . (($refund_plan['payment_waiting'] || ($refund_plan['part'] !== null)) ? '
                    <div class="alert theme-warning mb-5" role="status">' . h(pg_return_refund_waiting_text($refund_plan))
                        . (($receipt_url !== '') ? ' <a href="' . h($receipt_url) . '">' . h(lang('Record a Receipt')) . '</a>' : '') . '</div>' : '') . (((int) $refund_plan['gift_card_owed'] > 0) ? '
                    <p class="small fg-secondary">' . h(lang(array('string' => (pg_order_gift_card_rest((int) $refund_plan['order']['id']) > 0)
                        ? 'Gift cards or store credit, and a payment made for what they did not cover, paid {var:1} of this order. That part comes back only as store credit or a refund recorded here, never through the payment service.'
                        : 'Gift cards or store credit paid {var:1} of this order. That part comes back only as store credit or a refund recorded here, never through the payment service.', 'vars' => array($money($refund_plan['part']['gift_card_left'] ?? $refund_plan['gift_card_owed']))))) . '</p>' : '') . '
                    <form method="post" action="view_return.php">
                        ' . $form_keys . '
                        <input type="hidden" name="refunded_was" value="' . (int) $refund_plan['refunded'] . '" autocomplete="off">
                        ' . $output_methods . '
                        <div class="row g-5">
                            <div class="col-12 md:col-3">
                                <label for="refund_amount" class="form-label">' . h(lang('Amount to refund')) . '</label>
                                ' . $liveform->output_field(array('type' => 'text', 'name' => 'refund_amount', 'id' => 'refund_amount', 'value' => ($second && ($fell_short === null)) ? '' : pg_money_box($refund_plan['suggested'], pg_order_amount_currency($refund_plan['order'], BASE_CURRENCY_CODE)), 'inputmode' => 'decimal', 'autocomplete' => 'off', 'class' => 'form-control', 'required' => 'required')) . '
                            </div>
                            <div class="col-12 md:col-4">
                                <label for="refund_reference" class="form-label">' . h(lang('Refund reference')) . ' <span class="fg-secondary fw-normal">(' . h(lang('optional')) . ')</span></label>
                                ' . $liveform->output_field(array('type' => 'text', 'name' => 'refund_reference', 'id' => 'refund_reference', 'maxlength' => '255', 'class' => 'form-control', 'autocomplete' => 'off')) . '
                            </div>
                        </div>
                        <div class="form-text">' . h($second ? lang('The reference is kept only with a refund made another way.') : (($refund_plan['part'] !== null) ? lang('Shipping is given back only once a return invoice takes it off the order. The reference is kept only with a refund made another way.') : lang('Shipping is not included; add it when the whole order comes back. Enter 0 when the money already went back from the order screen. The reference is kept only with a refund made another way.'))) . '</div>
                        ' . $output_unsent_stock . '
                        ' . $output_erp_note . '
                        ' . $output_notify . '
                        ' . pg_return_not_to_buyer_html($can_mail, $liveform->field_in_session('not_to_buyer_asked')
                            ? ((string) $liveform->get_field_value('not_to_buyer') !== '')
                            : ($goods_went_to !== '')) . pg_return_refund_button_html(array_merge($by_driver ? array('driver') : array(), array('manual'), $by_credit ? array('credit') : array()), $method, $service_warning) . '
                    </form>
                </div>
            </div>';
}

$output_forms .= ($without_goods && !$never_left) ? $output_goods_card : '';

// The deliveries' parcels, and how they were recognised.
$output_parcels = '';

foreach (($state && !empty($state['parcels'])) ? $state['parcels'] : array() as $parcel) {
    $output_parcels .= '<li>' . h($parcel['number'])
        . (($parcel['carrier'] !== '') ? ' · ' . h(pg_return_carrier_label($parcel['carrier'])) : '')
        . (($parcel['delivered'] !== '') ? ' · ' . h(lang(array('string' => 'delivered on {var:1}', 'vars' => array(pg_return_day_text($parcel['delivered']))))) : '')
        . '</li>';
}

// Whether the request came in time, read as GET /orders/{id}/returns reads
// it (pg_return_timing()): the delivery as it is known today, the request's
// own day. One opened from a statement of withdrawal says what the statement's
// screen says, in its words.
$window = $state ? $state['window'] : null;
$requested_day = ((int) $return['requested_at'] > 0) ? date('Y-m-d', (int) $return['requested_at']) : '';
$statement_timing = pg_return_statement_timing($return);
$timing = pg_return_timing($window, $requested_day, $statement_timing);
$output_statement_timing = '';

if ($statement_timing) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_panel.php');
    $output_statement_timing = '
                        <p class="small fg-secondary mt-3 mb-0">' . h(pg_withdrawal_timing_text($statement_timing)) . '</p>';
}

$output_window = '';
// Who the customer was told pays for sending the goods back, if anybody has to.
$shipping_payer = $without_goods ? '' : pg_return_shipping_of($return, $window)['payer'];
$output_shipping_payer = ($shipping_payer === '') ? '' : '
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Return shipping')) . ':</span>
                            <span class="col text-end">' . h(($shipping_payer === 'shop') ? lang('The shop pays') : lang('The customer pays')) . '</span>
                        </div>';

if (!empty($state['counter'])) {
    $output_window = '
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Handed over')) . ':</span>
                            <span class="col text-end">' . h(pg_return_day_text($state['ship_to']['delivery_date'])) . '</span>
                        </div>';
} elseif (!empty($state['undelivered'])) {
    $output_window = '
                        <p class="small fg-secondary mb-0">' . h(lang('There was nothing to send back.')) . '</p>';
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
                            <span class="col fg-secondary">' . h(lang('Asked')) . ':</span>
                            <span class="col text-end">' . ($timing['in_time']
                                ? '<span class="fg-success">' . h($statement_timing ? lang('within the legal period') : lang('within the return period')) . '</span>'
                                : '<span class="fg-danger">' . h($statement_timing ? lang('after the legal period') : ($timing['estimated'] ? lang('after the return period (estimated)') : lang('after the return period'))) . '</span>') . '</span>
                        </div>' . $output_statement_timing;
} elseif ($statement_timing) {
    $output_window = $output_statement_timing;
} else {
    $output_window = '
                        <p class="small fg-secondary mb-0">' . h(lang('No delivery date is known for this delivery, so the return period cannot be worked out.')) . '</p>';
}

$refund_due = pg_return_refund_due($return, $order ? (string) $order['status'] : '', $order ? $order['order_money'] : null);
$output_refund_due = '';

if ($refund_due !== '') {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_payment.php');
    $order_payment = pg_return_order_payments(array($return['order_id']))[(int) $return['order_id']]['payment'] ?? '';
    $refund_waits = pg_return_refund_waits($return);
    $refund_due_class = (!$refund_waits && (strcmp(date('Y-m-d'), $refund_due) > 0)) ? 'fg-danger fw-semibold' : 'fw-semibold';

    // The date stays while no payment is recorded: the money may be with the
    // courier. What is to be done stands in place of "Refund due by".
    $output_refund_due = pg_return_payment_unrecorded($return, $order_payment, $refund_plan)
        ? '<div class="mt-5"><div class="fw-semibold">' . h(pg_return_payment_unrecorded_text()) . '</div><span class="' . $refund_due_class . '">' . h(lang(array('string' => 'Last day: {var:1}', 'vars' => array(pg_return_day_text($refund_due))))) . '</span></div>'
        : '<div class="mt-5"><span class="fg-secondary">' . h(lang('Refund due by')) . ':</span> <span class="' . $refund_due_class . '">' . h(pg_return_day_text($refund_due)) . '</span></div>';
    $output_refund_due .= $refund_waits ? '<p class="small fg-secondary mb-0">' . h(lang('It may wait until the goods are back or the buyer shows they were sent.')) . '</p>' : '';
}

// The refund the return keeps (11.0.34), once it was refunded: how much, how
// it was made, the reference and a warning when the payment service gave no
// clear answer. A refund recorded as 0 says the money went back from the
// order screen rather than showing an amount of 0. A return refunded before
// the refund was kept, whose refund could not be found again, says so.
$output_refund = '';

if (((int) $return['refunded_at'] > 0) && array_key_exists('refund_method', $return)) {
    $refund_method = (string) $return['refund_method'];
    $refund_reference = (string) $return['refund_reference'];

    if (($refund_method === 'manual') && ((int) $return['refund_amount'] === 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');
        $quantities = pg_return_refund_quantities($return);
        $all_kept = $quantities && !array_diff_key($quantities, pg_return_kept_of_return((int) $return['order_id'], (int) $return['id'])['whole']);
        $output_refund = '
                        <div class="mt-5 small">
                            <p class="mb-1">' . h(((int) ($return['exchange_order_id'] ?? 0) > 0)
                                ? (pg_return_exchange_freed($return)
                                    ? lang('The money is still owed: the exchange order this return paid was cancelled.')
                                    : lang('No money was given back: the return paid the exchange order.'))
                                : (pg_return_without_money($return, $order ? $order : array())
                                ? (((int) ($order['erp_on_account'] ?? 0) === 1)
                                    ? lang('No money was given back: the order stands on the customer\'s account, and the return invoice takes the goods off it.')
                                    : lang('No money was given back: the payment of this order had not arrived in full.'))
                                : ($all_kept
                                    ? lang('No money was given back: the buyer kept every part of the returned sets.')
                                    : lang('Marked as refunded: the money went back from the order screen.')))) . '</p>
                            ' . (($refund_reference !== '') ? '<div class="row">
                                <span class="col fg-secondary">' . h(lang('Refund reference')) . ':</span>
                                <span class="col text-end text-break">' . h($refund_reference) . '</span>
                            </div>' : '') . '
                        </div>';
    } elseif (in_array($refund_method, array('driver', 'manual', 'credit'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
        $refund_method_text = pg_return_refund_methods();

        $output_refund = '
                        <div class="mt-5 small">
                            <div class="row">
                                <span class="col fg-secondary">' . h(lang('Amount refunded')) . ':</span>
                                <span class="col text-end fw-semibold">' . h(pg_return_money_text((int) $return['refund_amount'], $order ? $order : null)) . '</span>
                            </div>
                            <div class="row">
                                <span class="col fg-secondary">' . h(lang('Refund method')) . ':</span>
                                <span class="col text-end">' . h($refund_method_text[$refund_method]) . '</span>
                            </div>
                            ' . ((($refund_method === 'credit') && ((int) $refund_reference > 0)) ? '<div class="row">
                                <span class="col fg-secondary">' . h(lang('Store credit card')) . ':</span>
                                <span class="col text-end"><a href="edit_gift_card.php?id=' . (int) $refund_reference . '">#' . (int) $refund_reference . '</a></span>
                            </div>' : (($refund_reference !== '') ? '<div class="row">
                                <span class="col fg-secondary">' . h(lang('Refund reference')) . ':</span>
                                <span class="col text-end text-break">' . h($refund_reference) . '</span>
                            </div>' : '')) . '
                            ' . (((int) $return['refund_unclear'] === 1) ? '<div class="alert theme-warning small mt-3 mb-0">' . h(lang('The payment service has not confirmed this refund, and nothing was booked.')) . ' <a class="alert-link" href="view_order.php?id=' . (int) $return['order_id'] . '#refund_attempt">' . h(lang('Settle it on the order')) . '</a></div>' : '') . '
                            ' . (pg_refund_attempt_return_came_back($return) ? '<div class="alert theme-danger small mt-3 mb-0">' . h(lang('The payment service could not deliver this refund: the money came back to the store and did not reach the customer.')) . ' <a class="alert-link" href="view_order.php?id=' . (int) $return['order_id'] . '#refund_attempt">' . h(lang('Settle it on the order')) . '</a></div>' : '') . '
                        </div>';
    } else {
        $output_refund = '
                        <p class="small fg-secondary mt-5 mb-0">' . h(lang('The amount and the way of this refund were not kept.')) . '</p>';
    }
}

// Who asked: a person when one is known, else where the request came from.
$sources = array(
    'customer' => lang('The customer, from their account'),
    'panel'    => lang('Staff, from the panel'),
    'api'      => lang('An app, through the API'),
    'withdrawal' => lang('Staff, from the buyer\'s online withdrawal'),
);

// The buyer's statement a return was opened from.
$output_statement = ((int) ($return['withdrawal_id'] ?? 0) > 0) ? '
                        <p class="small mt-5 mb-0"><a href="view_withdrawal.php?id=' . (int) $return['withdrawal_id'] . '">' . h(lang(array('string' => 'Withdrawal #{var:1}', 'vars' => array((int) $return['withdrawal_id'])))) . '</a></p>' : '';

$requested_by = isset($people[(int) $return['requested_by']]) ? $people[(int) $return['requested_by']] : '';
$source = isset($sources[(string) $return['source']]) ? $sources[(string) $return['source']] : (string) $return['source'];

$stamp_rows = '';
// Each stamp under the name of the status it marks; a decision is the one
// that was made.
$stamps = array(
    'requested_at' => pg_return_status_label('requested'),
    'decided_at'   => pg_return_status_label(($status === 'rejected') ? 'rejected' : 'approved'),
    'shipped_at'   => pg_return_status_label('shipped'),
    'received_at'  => pg_return_status_label('received'),
    'refunded_at'  => pg_return_status_label('refunded'),
    'closed_at'    => pg_return_status_label(($status === 'given_back') ? 'given_back' : 'closed'),
);

$timeline = pg_return_timeline($return_id);
$timeline_people = pg_return_user_names(array_column(array_filter($timeline), 'user_id'));

// A line of the audit trail, by the name of the person it keeps.
$stamp_said = function ($label, $said) use ($timeline_people) {
    $who = $timeline_people[$said['user_id']] ?? $said['username'];

    return '
                        <li class="mb-1"><span class="fw-semibold">' . h($label) . '</span> · ' . h(pg_return_time_text($said['at']))
                        . (($who !== '') ? '<div class="small fg-secondary">' . h($who) . '</div>' : '') . '</li>';
};

// Where that the goods are not wanted stands: behind the approval.
$waived_after = 0;

foreach ($stamps as $column => $label) {
    if ($column === 'shipped_at') {
        $waived_after = strlen($stamp_rows);
    }

    if ((int) $return[$column] <= 0) {
        continue;
    }

    // The closing a late parcel undid, then its arrival with who said it.
    if (($column === 'received_at') && ($timeline['taken_up'] !== null)) {
        $stamp_rows .= ($timeline['closed_before'] !== null) ? $stamp_said(pg_return_status_label('closed'), $timeline['closed_before']) : '';
        $stamp_rows .= $stamp_said($label, $timeline['taken_up']);
        continue;
    }

    $who = '';

    if (($column === 'decided_at') && isset($people[(int) $return['decided_by']])) {
        $who = $people[(int) $return['decided_by']];
    } elseif ($column === 'requested_at') {
        $who = ($requested_by !== '') ? $requested_by : $source;
    }

    $stamp_rows .= '
                        <li class="mb-1"><span class="fw-semibold">' . h($label) . '</span> · ' . h(pg_return_time_text($return[$column]))
                        . (($who !== '') ? '<div class="small fg-secondary">' . h($who) . '</div>' : '') . '</li>';
}

// Said while the return was approved, or with the approval.
if ($timeline['waived'] !== null) {
    $waived_row = $stamp_said(lang('The goods are not wanted back'), $timeline['waived']);
    $stamp_rows = substr($stamp_rows, 0, $waived_after) . $waived_row . substr($stamp_rows, $waived_after);
}

if ($timeline['not_sent'] !== null) {
    $stamp_rows .= $stamp_said(lang('Nothing was sent'), $timeline['not_sent']);
}

// Goods that arrived may be back with the customer, a repaired piece: the
// return is closed with the answer, and a return closed before anybody said
// so can still be given it. Tickets that were sent to no address are with the
// customer anyway: nothing is asked.
$can_give_back = in_array('given_back', $actions, true);

$output_goods_back = ($can_give_back && !$tickets_alone) ? '
                        <fieldset class="mb-5" aria-describedby="goods_back_help">
                            <legend class="form-label">' . h(lang('Did the goods go back to the customer?')) . '</legend>
                            <div class="form-field">
                                <input class="radio" type="radio" name="goods_back" id="goods_back_yes" value="yes" required>
                                <label class="" for="goods_back_yes">' . h(lang('Yes, they are with the customer again')) . '</label>
                            </div>
                            <div class="form-field">
                                <input class="radio" type="radio" name="goods_back" id="goods_back_no" value="no" required>
                                <label class="" for="goods_back_no">' . h(lang('No, they stay with the shop')) . '</label>
                            </div>
                            <div id="goods_back_help" class="form-text">' . h(lang('Goods that are with the customer again, a repaired piece for example, can be returned a second time.')) . '</div>
                        </fieldset>' : '';

$close_confirm = $can_give_back
    ? ($tickets_alone
        ? lang('The return will be closed without a refund. Its tickets stay with the customer and can be returned again.')
        : lang('The return will be closed without a refund.'))
    : (($status === 'shipped') ? lang('This return will be closed. If its parcel arrives later, it can still be marked as received.') : lang('The return will be closed and can no longer be moved. A request closed before the goods were sent frees them to be asked for again.'));

$output_close = '';

if (in_array('closed', $actions, true)) {
    $output_close = '
                    <form method="post" action="view_return.php" class="mt-5">
                        ' . $form_keys . '
                        ' . $output_goods_back . '
                        <button type="submit" name="action" value="close" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h($close_confirm) . '"><i class="bi bi-archive me-1" aria-hidden="true"></i>' . h(lang('Close the Return')) . '</button>
                    </form>';
} elseif ($can_give_back) {
    $output_close = '
                    <form method="post" action="view_return.php" class="mt-5">
                        ' . $form_keys . '
                        <input type="hidden" name="goods_back" value="yes">
                        <p class="form-text mt-0">' . h($tickets_alone ? lang('These tickets count as returned, so they cannot be returned again.') : lang('These goods count as kept by the shop, so they cannot be returned again.')) . '</p>
                        <button type="submit" name="action" value="close" class="pg-button pg-button-quiet pg-button-sm" data-confirm-content="' . h($tickets_alone ? lang('The tickets will be recorded as with the customer and can be returned again.') : lang('The goods will be recorded as back with the customer and can be returned again.')) . '"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>' . h($tickets_alone ? lang('The Tickets Stay with the Customer') : lang('The Goods Went Back to the Customer')) . '</button>
                    </form>';
}

$customer = pg_return_customer_name($order);

if (!empty($state['counter']) && ($customer === '')) {
    $customer = lang('Walk-in customer');
}

// The address the return's e-mails go to, and the one typed on the order
// where the customer has another one since.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
$mail_to = $order ? pg_order_mail_address((int) $order['id']) : '';
$order_address = $order ? trim(pg_privacy_shown_address($order['billing_email_address'], 'words')) : '';
$output_mail_to = '';

if ($mail_to !== '') {
    $output_mail_to = '<div class="text-break"><a href="mailto:' . h($mail_to) . '">' . h($mail_to) . '</a></div>'
        . ((($order_address !== '') && !pg_privacy_is_person_token($order['billing_email_address']) && (mb_strtolower($order_address, 'UTF-8') !== mb_strtolower($mail_to, 'UTF-8')))
            ? '<div class="fg-secondary text-break">' . h(lang(array('string' => 'E-mails about this return go to this address. The order was placed with {var:1}.', 'vars' => array($order_address)))) . '</div>' : '');
} elseif ($order_address !== '') {
    $output_mail_to = '<div class="text-break">' . h($order_address) . '</div>';
}

$output_customer_note = ((string) $return['customer_note'] !== '') ? '
                    <div class="mt-5"><div class="small fg-secondary mb-1">' . h(lang('The customer\'s note')) . '</div><div class="border rounded-4 p-3 bg-1">' . nl2br(h((string) $return['customer_note'])) . '</div></div>' : '';

$output_decision = '';

if ((int) $return['decided_at'] > 0) {
    $output_decision = '
                    <div class="mt-5">
                        ' . (((string) $return['decision_note'] !== '') ? '<div class="small fg-secondary mb-1">' . h(lang('Note to the customer')) . '</div><div class="border rounded-4 p-3 bg-1 mb-3">' . nl2br(h((string) $return['decision_note'])) . '</div>' : '') . '
                        ' . ((!$without_goods && ((string) $return['carrier'] !== '')) ? '<div><span class="fg-secondary">' . h(lang('Return carrier')) . ':</span> ' . h(pg_return_carrier_label((string) $return['carrier'])) . '</div>' : '') . '
                        ' . ((!$without_goods && ((string) $return['carrier_code'] !== '')) ? '<div><span class="fg-secondary">' . h(lang('Return code')) . ':</span> <strong>' . h((string) $return['carrier_code']) . '</strong></div>' : '') . '
                        ' . (((string) $return['tracking_number'] !== '') ? '<div><span class="fg-secondary">' . h(lang('Tracking number')) . ':</span> ' . h((string) $return['tracking_number']) . '</div>' : '') . '
                    </div>';
}

// A return cancels no subscription, whose card is charged again on its next
// date: said while one the order started still runs.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');
$output_subscriptions = '';

foreach (pg_order_subscriptions_running($return['order_id']) as $subscription) {
    $output_subscriptions .= '
            <div class="alert theme-info d-flex align-items-center gap-3 mb-7" role="status">
                <i class="bi bi-arrow-repeat" aria-hidden="true"></i>
                <div class="min-w-0 text-break">' . h(lang(array('string' => 'The order\'s subscription to {var:1} is still running; the return does not cancel it.', 'vars' => array(pg_order_subscription_name($subscription))))) . ' ' . pg_order_subscription_link($subscription) . '</div>
            </div>';
}

echo
    pg_page_shell(array(
        'title'               => lang(array('string' => 'Return request #{var:1}', 'vars' => array($return_id))),
        'extra classes'       => 'store pg-measure-edit',
        'icon'                => 'store',
        'heading'             => lang(array('string' => 'Return request #{var:1}', 'vars' => array($return_id))),
        'heading_description' => lang(array('string' => 'Order {var:1}', 'vars' => array($order_number))),
        'cancel'              => array('enable' => 'true', 'url' => 'view_returns.php'),
        'breadcrumb'          => array(
            array('label' => lang('All Orders'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_orders.php'),
            array('label' => lang('Returns'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_returns.php'),
            array('label' => '#' . $return_id),
        ),
    )) . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . $output_refund_question . '
    <nav id="button_bar" class="pg-toolbar navigation" aria-label="' . h(lang('Button Bar')) . '">
        <a class="pg-button pg-button-ghost pg-button-sm" href="view_order.php?id=' . (int) $return['order_id'] . '"><i class="bi bi-receipt me-1" aria-hidden="true"></i>' . h(lang('View Order')) . '</a>
    </nav>
    <div class="row g-7"' . pg_record_form_attributes('return', $return_id) . '>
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
                                    <th scope="col" class="text-end">' . h(lang('To return')) . '</th>
                                    <th scope="col" class="text-end">' . h(lang('Unit price')) . '</th>
                                </tr>
                            </thead>
                            <tbody>' . $output_lines . '
                            </tbody>
                        </table>
                    </div>
                    ' . (($sent_beyond !== '') ? '<div class="form-text">' . h($sent_beyond) . '</div>' : '') . '
                    <div class="mt-5"><span class="fg-secondary">' . h(lang('Reason')) . ':</span> ' . h(isset($reasons[(string) $return['reason']]) ? $reasons[(string) $return['reason']] : (string) $return['reason']) . '</div>
                    ' . $output_customer_note . '
                    ' . $output_decision . '
                </div>
            </div>
            ' . $output_subscriptions . '
            ' . $output_choose . '
            ' . $output_exchange . '
            ' . $output_forms . '
        </div>
        <div class="col-12 lg:col-4 2xl:col-3 order-2">
            <div class="position-sticky" style="top:3.3rem;">
                <div class="card mb-7">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-5">
                            <span class="fg-secondary">' . h(lang('Status')) . '</span>
                            <span class="' . h(pg_return_panel_badge_class($status)) . ' fs-md">' . h(pg_return_status_label($status)) . '</span>
                        </div>
                        ' . ($without_goods ? '<p class="small fg-secondary mb-5">' . h(lang('Without the goods')) . '</p>' : '') . '
                        <ul class="list-unstyled small mb-0">' . $stamp_rows . '
                        </ul>' . $output_statement . '
                        ' . $output_refund . '
                        ' . $output_refund_due . '
                        ' . $output_close . '
                    </div>
                </div>
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Order')) . '</h2>
                    <div class="card-body small">
                        <div class="row">
                            <span class="col fg-secondary">' . h(lang('Order Number')) . ':</span>
                            <span class="col text-end"><a href="view_order.php?id=' . (int) $return['order_id'] . '">' . h($order_number) . '</a></span>
                        </div>
                        ' . ($order ? '<div class="row">
                            <span class="col fg-secondary">' . h(lang('Order Date')) . ':</span>
                            <span class="col text-end">' . h(pg_return_time_text($order['order_date'])) . '</span>
                        </div>
                        ' . (((string) pg_payment_method_label($order['payment_method']) !== '') ? '<div class="row">
                            <span class="col fg-secondary">' . h(lang('Payment Method')) . ':</span>
                            <span class="col text-end">' . h(pg_payment_method_label($order['payment_method'])) . '</span>
                        </div>' : '') : '') . '
                        <hr>
                        <div class="fw-semibold">' . (($order && pg_can_open_contact($user, $order['contact_id'])) ? '<a class="pg-link-secondary" href="edit_contact.php?id=' . (int) $order['contact_id'] . '">' . h($customer) . '</a>' : h($customer)) . '</div>
                        ' . $output_mail_to . '
                        ' . ($order && ((string) $order['billing_phone_number'] !== '') ? '<div>' . pg_phone_call_link($order['billing_phone_number']) . '</div>' : '') . '
                    </div>
                </div>
                <div class="card mb-7">
                    <h2 class="card-header bg-reset border-0 pg-title-section">' . h(lang('Delivery')) . '</h2>
                    <div class="card-body small">
                        ' . (!empty($state['counter']) ? '<div class="fw-semibold mb-3">' . h(lang('Sold at the counter')) . '</div>' : '') . (!empty($state['undelivered']) ? '<div class="fw-semibold mb-3">' . h(lang('Not sent to an address')) . '</div>' : '') . '
                        ' . (($state && ($state['ship_to']['name'] !== '')) ? '<div class="fw-semibold mb-3">' . h(lang(array('string' => 'Sent to {var:1}', 'vars' => array($state['ship_to']['name'])))) . '</div>' : '') . '
                        ' . (($output_parcels !== '') ? '<ul class="ps-5 mb-3">' . $output_parcels . '</ul>' : '') . '
                        ' . $output_window . $output_shipping_payer . '
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>' . output_footer();

$liveform->remove_form();
