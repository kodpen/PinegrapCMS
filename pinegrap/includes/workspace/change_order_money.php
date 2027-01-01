<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the money of an order as actions of the order kind, beside its
 * documents (change_order_documents.php): the payment it waits for recorded
 * ("paid"; a part of it by change_order_part_paid.php), and the refund of a cancelled order given as store credit
 * ("credit"). A refund sent through the payment service ("refund") passes
 * from here to its own file, change_order_refund.php. Each runs the order
 * screen's own write, asks for the right that screen asks, the shop's, and
 * writes only the amount its card showed: it is worked out again under the
 * lock of that write.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');

/**
 * What an action would do to an order as it stands. Pure but for the texts.
 *
 * @param string $action one of ws_order_money_actions()
 * @param array  $order  orders row
 * @param array  $facts  ws_order_money_facts()
 * @param array  $values the change's fields: amount, part, credit
 * @return array why, key, run, made as ws_order_document_plan()
 */
function ws_order_money_plan($action, $order, $facts, $values)
{
    $no = function ($why, $key = '') use ($order) {
        return array('why' => (string) $why, 'key' => $key, 'run' => '', 'made' => ($key === 'already') ? array('type' => 'order', 'id' => (int) $order['id']) : null);
    };
    $yes = array('why' => '', 'key' => '', 'run' => (string) $action, 'made' => null);
    $status = (string) $order['status'];

    if ($action === 'paid') {
        $awaited = $facts['awaited'];
        $part = (string) ($values['part'] ?? '');

        if ($status === 'incomplete') {
            return $no(lang('This order was never placed, so a payment cannot be recorded on it.'));
        }

        // Payment Received was pressed since; it is not this part.
        if (in_array($part, array('receipt', 'receipt_rest'), true) && ((int) ($order['paid_at'] ?? 0) > 0)) {
            return $no(lang('This order is marked as paid already.'));
        }

        if (((int) ($order['paid_at'] ?? 0) > 0) && ($status !== 'cancelled') && (($awaited === null) || ($part === 'payment'))) {
            return $no(lang('This order is marked as paid already.'), 'already');
        }

        if ($awaited === null) {
            return $no(lang('This order is not awaiting payment.'));
        }

        if (($status !== 'cancelled') && (($facts['shared'] ?? '') !== '')) {
            return $no($facts['shared']);
        }

        // That one is written on no invoice, so it cannot go into a till.
        if (($awaited['part'] === 'gift_card_short') && ((int) ($values['cash_account_id'] ?? 0) > 0)) {
            return $no(lang(array('string' => 'This order waits for {var:1}, what its gift cards were short of, which is recorded whole and into no till. Propose it with no amount and no till.', 'vars' => array(ws_order_money_out($order, $awaited['amount'])))));
        }

        $receipt = ws_order_part_paid_asked($awaited, $values);

        if (($part !== '') && ($part !== $awaited['part']) && !$receipt) {
            return $no(pg_order_payment_shown_text());
        }

        $said = strtoupper(trim((string) ($values['currency'] ?? '')));

        if (($said !== '') && ($said !== ($facts['currency'] ?? $said))) {
            return $no(lang(array('string' => 'This amount is kept in {var:1} and is not converted from {var:2}. Ask the person how much it is in {var:1}.', 'vars' => array($facts['currency'], $said))));
        }

        // Cash rounded to the coins there are may be a little over what it closes.
        $closes = $receipt && !empty($facts['receipt']['closes']);

        if (($part === '') && !$closes && ((int) ($values['amount'] ?? 0) > $awaited['amount'])) {
            return $no(lang(array('string' => 'This order waits for {var:1} now, and {var:2} is more than that, so nothing was recorded. Ask the person how much came in for this order.',
                'vars' => array(ws_order_money_out($order, $awaited['amount']), ws_order_money_out($order, (int) $values['amount'])))));
        }

        // Never without what the receipt itself says of it.
        $receipt = $receipt && isset($facts['receipt']);

        if (isset($values['amount']) && !$closes && ((int) $values['amount'] !== $awaited['amount']) && (!$receipt || ((int) $values['amount'] > $awaited['amount']))) {
            return $no(ws_order_money_moved_text($order, $awaited['amount']));
        }

        if ($status === 'cancelled') {
            return $no(lang('This order was cancelled, so a payment cannot be recorded on it.'), 'order_cancelled');
        }

        return ($receipt && ($facts['receipt']['why'] !== '')) ? $no($facts['receipt']['why'], $facts['receipt']['key']) : $yes;
    }

    $refund = (string) ($order['refund_status'] ?? '');

    if ($status === 'cancelled') {
        if (($refund === 'refunded') && $facts['given']) {
            return $no(lang('The refund of this order was given as store credit already.'), 'already');
        }

        if (!in_array($refund, array('manual_required', 'failed', 'pending'), true)) {
            return $no(lang('This order is not waiting for a refund.'));
        }
    }

    if ($facts['held'] !== '') {
        return $no($facts['held']);
    }

    if (!$facts['account']) {
        return $no(lang('This order has no customer account to give store credit to.'));
    }

    if (($status === 'incomplete') || ($facts['owed'] <= 0)) {
        return $no(lang('This order is not waiting for a refund.'));
    }

    $moved = isset($values['amount']) ? pg_order_refund_shown_refusal($order, $facts['owed'], (int) $values['amount']) : '';

    if ($moved !== '') {
        return $no($moved);
    }

    if ($facts['elsewhere'] !== '') {
        return $no($facts['elsewhere'] . ' ' . lang('Nothing was given. Give it on the order\'s own screen, which asks you to confirm.'));
    }

    if ($facts['credit'] === null) {
        return $no(pg_credit_refund_rate_error());
    }

    if ((int) $facts['credit'] <= 0) {
        return $no(pg_credit_refund_sent_text());
    }

    if (isset($values['credit']) && ((int) $values['credit'] !== $facts['credit'])) {
        return $no(lang(array('string' => 'The store credit for this refund is {var:1} now, not the amount of this change, so nothing was given. Propose it again for the new amount.', 'vars' => array(ws_money_out($facts['credit'])))));
    }

    return ($status === 'cancelled') ? $yes : $no(lang('Only the refund of a cancelled order is given as store credit.'), 'order_open');
}

/**
 * Why a payment is not recorded: the order waits for another amount than the
 * change holds.
 *
 * @param array $order
 * @param int   $amount what it waits for now, in minor units
 * @return string
 */
function ws_order_money_moved_text($order, $amount)
{
    return lang(array('string' => 'This order waits for {var:1} now, not the amount of this change, so nothing was recorded. Propose it again for the new amount.', 'vars' => array(ws_order_money_out($order, $amount))));
}

/**
 * The payment an order waits for, as Payment Received records it; null for
 * none. A cancelled order is read as it would be once it is restored.
 *
 * @param array $order orders row
 * @return array|null part (payment or gift_card_short), amount, receipts
 *                    (whether a receipt of the ERP took a part of it already)
 */
function ws_order_money_awaited($order)
{
    if ((string) $order['status'] === 'cancelled') {
        $order['status'] = 'complete';
    }

    $part = pg_order_record_payment_plan($order);

    if ($part === '') {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');
    $order['received'] = pg_order_erp_received((int) $order['id']);
    $order['returned'] = pg_order_erp_returned((int) $order['id']);

    return array('part' => $part, 'amount' => ($part === 'gift_card_short') ? pg_order_short_asked($order) : pg_order_cod_remainder(array('gift_card_short' => 0) + $order),
        'receipts' => defined('ERP_ENABLED') && ERP_ENABLED && ((int) $order['received'] > 0));
}

/**
 * What ws_order_money_plan() asks beside the order's row.
 *
 * @param string $action
 * @param array  $order  orders row
 * @param array  $values the change's fields
 * @param array  $viewer who it is for, asked for a part of a payment
 * @return array awaited for "paid", with the order's currency where one is
 *               named, shared (why it is recorded on an invoice of several
 *               orders, or '') and receipt (ws_order_part_paid_read()) where a part is
 *               asked for; for "credit" owed and credit (minor
 *               units, credit null without a known rate), account, given,
 *               held (a refund nobody knows the end of), elsewhere (money
 *               that pays another invoice)
 */
function ws_order_money_facts($action, $order, $values = array(), $viewer = array())
{
    if ($action === 'paid') {
        $awaited = ws_order_money_awaited($order);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');

        return array('awaited' => $awaited, 'shared' => pg_order_shared_invoice_refusal((int) $order['id'], !empty($viewer['erp'])))
            + (isset($values['currency']) ? array('currency' => pg_order_amount_currency($order, pg_shop_currency_code())) : array())
            + (ws_order_part_paid_asked($awaited, $values) ? array('receipt' => ws_order_part_paid_read($viewer, $order, $awaited, $values)) : array());
    }

    $id = (int) $order['id'];
    $owed = pg_order_cancel_refund_owed($order);
    $attempt = pg_refund_attempt_open($id);
    $credit = pg_credit_refund_cancel_owed($order, $owed);
    $elsewhere = pg_refund_elsewhere($id, (int) $credit['payment']);

    return array(
        'owed'      => (int) $owed['total'],
        'credit'    => pg_credit_refund_card_base((int) $credit['total'], (int) $credit['payment'], pg_credit_refund_bonus(), pg_order_card_rate_for($id), pg_order_money_step($id)),
        'account'   => pg_credit_refund_possible(pg_order_rights_user_id($order)),
        'given'     => pg_credit_refund_card_id((string) ($order['refund_reference'] ?? '')) > 0,
        'held'      => ($attempt !== null) ? pg_refund_attempt_held_text($order, $attempt) : '',
        'elsewhere' => pg_refund_elsewhere_asks($elsewhere, null) ? pg_refund_elsewhere_text($elsewhere) : '',
    );
}

/**
 * The files of the money functions that no request loads by itself.
 *
 * @return void
 */
function ws_order_money_load()
{
    foreach (array('order_return_paid', 'order_refund_processed', 'order_refund_attempts', 'refund_money_elsewhere', 'order_paid_mail', 'order_mail_address') as $file) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');
    }
}

/**
 * The files of a refund through the payment service.
 *
 * @return void
 */
function ws_order_refund_load()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_refund.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_booking.php');
}

/**
 * ws_order_money_plan() of an order as it is now.
 *
 * @param string $action
 * @param int    $order_id
 * @param array  $values
 * @param array  $viewer   who it is for, asked for a refund and for a part of
 *                         a payment
 * @return array why, key, run, made; state (null for no such order), facts
 */
function ws_order_money_read($action, $order_id, $values, $viewer = array())
{
    ws_order_money_load();
    $order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");

    if (!is_array($order)) {
        return array('why' => lang('Order not found.'), 'key' => '', 'run' => '', 'made' => null, 'state' => null, 'facts' => array());
    }

    if ($action === 'refund') {
        ws_order_refund_load();
        $facts = ws_order_refund_facts($viewer, $order, $values);

        return ws_order_refund_plan($order, $facts, $values) + array('state' => array('order' => $order), 'facts' => $facts);
    }

    $facts = ws_order_money_facts($action, $order, $values, $viewer);

    return ws_order_money_plan($action, $order, $facts, $values) + array('state' => array('order' => $order), 'facts' => $facts);
}

/**
 * The amounts of an action, and the payment it records, kept with it as they
 * are now: what its card shows and its press compares. What was given stays.
 *
 * @param string  $action
 * @param array   $record
 * @param array[] $list field rows: name, from, to
 * @param array   $viewer
 * @return array[]
 */
function ws_order_money_fill($action, $record, $list, $viewer = array())
{
    $given = array_column($list, 'to', 'name');
    $read = ws_order_money_read($action, (int) $record['id'], $given, $viewer);
    $facts = $read['facts'];

    if (!empty($facts['receipt'])) {
        return empty($facts['receipt']['invoice']) ? $list : ws_order_part_paid_fill($facts['awaited'], $facts['receipt'], $list);
    }

    // What is refused stays as it was said, but for what an earlier step ends.
    if (($action === 'paid') && ($read['why'] !== '') && ($read['key'] === '')) {
        return $list;
    }

    // The whole payment takes no till or day of its own.
    if ($action === 'paid') {
        $list = array_values(array_filter($list, function ($item) {
            return in_array($item['name'], array('amount', 'part'), true);
        }));
    }

    if ($action === 'refund') {
        $now = array('amount' => (($facts['cents'] ?? 0) > 0) ? $facts['cents'] : null, 'left' => $facts['left'] ?? null);

        // Only the whole amount cancels the order, and its booking with it.
        if (!empty($facts['whole']) && (ws_order_booking_offer($viewer, $read['state']['order']) !== null)) {
            $now['cancel_booking'] = true;
        } else {
            $list = ws_order_booking_filled($list, false);
        }
    } else {
        $now = ($action === 'paid') ? (array) ($facts['awaited'] ?? array()) : array('amount' => $facts['owed'] ?? null, 'credit' => $facts['credit'] ?? null);
    }

    foreach (array_keys(ws_order_money_fields_of($action)) as $name) {
        if (isset($now[$name]) && !in_array($name, array_column($list, 'name'), true)) {
            $list[] = array('name' => $name, 'from' => null, 'to' => $now[$name]);
        }
    }

    return $list;
}

/**
 * Whether the write of an action mails the customer.
 *
 * @param string $action
 * @param array  $order  orders row
 * @param array  $values the change's fields: a part of a payment mails nobody
 * @return bool
 */
function ws_order_money_mails($action, $order, $values = array())
{
    if (($action === 'paid') && (($values['part'] ?? '') === 'receipt')) {
        return false;
    }

    ws_order_money_load();

    if ($action === 'paid') {
        $awaited = ws_order_money_awaited($order);

        return ($awaited !== null) && (pg_order_paid_mail_notice($order, $awaited['part']) === 'email');
    }

    if ($action === 'refund') {
        ws_order_refund_load();

        return ws_order_refund_mails($order);
    }

    return (pg_order_mail_address((int) $order['id']) !== '') && defined('EMAIL_ADDRESS') && (EMAIL_ADDRESS !== '');
}

/**
 * What a person has to know before the press: which payment is recorded or
 * what the customer gets, that no other money moves, the mail that goes, and
 * what takes it back.
 *
 * @param string $action
 * @param array  $read   ws_order_money_read()
 * @param array  $viewer
 * @return string '' when nothing would be written
 */
function ws_order_money_warning($action, $read, $viewer = array(), $values = array())
{
    if ($action === 'refund') {
        ws_order_refund_load();

        return ws_order_refund_warning($viewer, $read, $values);
    }

    $order = $read['state']['order'];

    if (($read['run'] === '') && !in_array($read['key'], array('order_open', 'order_cancelled', 'no_invoice'), true)) {
        return '';
    }

    if (!empty($read['facts']['receipt'])) {
        return empty($read['facts']['receipt']['closes']) ? ws_order_part_paid_warning()
            : ws_order_part_paid_warning('receipt_rest', ws_order_money_mails($action, $order));
    }

    $mail = ws_order_money_mails($action, $order);

    if ($action === 'paid') {
        return pg_order_payment_question($order) . ($mail ? ' ' . lang('The buyer is told by e-mail.') : '')
            . ' ' . ws_order_document_way_back($action);
    }

    return lang('The customer\'s account gets the store credit in place of the money, and nothing goes back the way it was paid.')
        . ($mail ? ' ' . lang('The customer is told of it by e-mail.') : '')
        . (($read['key'] === 'order_open') ? ' ' . lang('Where the cancellation sends the money back by itself, no store credit is given.') : '')
        . ' ' . ws_order_document_way_back($action);
}

/**
 * Writes an action through the order screen's own function.
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $order_id
 * @param array  $values  the amounts its card showed
 * @param array  $seen    field => what the card was drawn on
 * @return array ok, error, made (null: it makes no record), told
 */
function ws_order_money_write($viewer, $action, $order_id, $values, $seen = array())
{
    ws_order_money_load();

    if ($action === 'refund') {
        ws_order_refund_load();

        return ws_order_refund_write($viewer, $order_id, $values);
    }

    // No amount was shown, so none is written.
    if (!isset($values['amount']) || (($action === 'paid') && !isset($values['part'])) || (($action === 'credit') && !isset($values['credit']))) {
        return array('ok' => false, 'error' => lang('Invalid request.'));
    }

    if (($action === 'paid') && in_array($values['part'], array('receipt', 'receipt_rest'), true)) {
        return ws_order_part_paid_write($viewer, $order_id, $values, $seen);
    }

    return ($action === 'paid') ? ws_order_paid_write($viewer, $order_id, $values) : ws_order_credit_write($viewer, $order_id, $values);
}

/**
 * Records the payment an order waits for. The order is read again under the
 * lock pg_order_record_payment() writes under, so the amount compared is the
 * amount recorded.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values
 * @return array ok, error, made, told, kinds
 */
function ws_order_paid_write($viewer, $order_id, $values)
{
    if (!pg_order_cancel_lock($order_id)) {
        return array('ok' => false, 'error' => pg_order_cancel_busy_message());
    }

    try {
        $why = ws_order_money_read('paid', $order_id, $values)['why'];

        if (($why === '') && !pg_order_record_payment((int) $order_id, (int) $viewer['id'], (string) $values['part'])) {
            $why = lang('This order is not awaiting payment.');
        }
    } finally {
        pg_order_cancel_unlock($order_id);
    }

    return ($why !== '') ? array('ok' => false, 'error' => $why) : array('ok' => true, 'error' => '', 'made' => null)
        + ws_change_said_told(array(array(array('order' => (int) $order_id), array(lang('Payment recorded.')))));
}

/**
 * Gives the refund of a cancelled order as store credit. The amount goes
 * with it, and pg_credit_refund_cancelled_order() compares it again under the
 * lock every refund of the order takes.
 *
 * @param array $viewer
 * @param int   $order_id
 * @param array $values
 * @return array ok, error, made, told, kinds
 */
function ws_order_credit_write($viewer, $order_id, $values)
{
    $read = ws_order_money_read('credit', $order_id, $values);
    $done = ($read['why'] === '') ? pg_credit_refund_cancelled_order((int) $order_id, (int) $viewer['id'], (int) $values['amount']) : array('ok' => false, 'error' => $read['why']);

    if (empty($done['ok'])) {
        return array('ok' => false, 'error' => (string) $done['error']);
    }

    $vars = array(pg_return_money_text($done['amount'], $read['state']['order']), pg_return_money_text($done['credit']));
    $told = array(array(array('order' => (int) $order_id), array($done['mailed']
        ? lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}. The customer was told by e-mail.', 'vars' => $vars))
        : lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}, but the e-mail to the customer could not be sent.', 'vars' => $vars)))));

    // Store credit whose receipt is not tied to the order is still on the
    // customer's account; whoever sees the documents card is told.
    if (defined('ERP_ENABLED') && ERP_ENABLED && !empty($viewer['erp'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
        $told[] = array(array('order' => (int) $order_id, 'erp_account' => 0), array(erp_order_credit_message((int) $order_id)));
    }

    return array('ok' => true, 'error' => '', 'made' => null) + ws_change_said_told($told);
}

/**
 * The rows of what an order takes now for its money.
 *
 * @param int   $order_id
 * @param array $viewer
 * @return array[] as the documents of ws_change_order_now()
 */
function ws_order_money_now($order_id, $viewer = array())
{
    $out = array();

    foreach (ws_order_money_actions() as $action) {
        $read = ws_order_money_read($action, $order_id, array(), $viewer);

        // The rest after a receipt is one too, and only the till is missing.
        if (($read['run'] === '') && ($read['key'] === '') && !empty($read['facts']['receipt']['invoice'])) {
            $out[] = array('step' => $action, 'label' => ws_order_document_labels()['rest_paid'], 'state' => 'ready', 'propose' => $action,
                'note' => lang('A part of the payment came in already, so the rest is recorded as a receipt too: ask the person which till or bank account it went into.'));
            continue;
        }

        $out[] = array('step' => $action, 'label' => ws_order_document_labels()[$action], 'state' => ($read['key'] === 'already') ? 'done' : (($read['run'] !== '') ? 'ready' : 'unavailable'))
            + (($read['run'] !== '') ? array('propose' => $action) : array('why_not' => ($action === 'credit') && ($read['key'] === '') && ($read['facts']['elsewhere'] !== '') ? lang('Part of the money pays another invoice, so it is given on the order\'s own screen.') : $read['why']));
    }

    return $out;
}
