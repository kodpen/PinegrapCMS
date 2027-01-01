<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the money papers of a customer return as changes of the return
 * kind (ai_store_kinds.php): its refund given as store credit (method credit
 * of the status refunded), written by the return screen's own refund, and the
 * return invoice of its lines (return_inv), written by the ERP as its Return
 * screen does. Each writes only what its card showed.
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
 * Why a return's refund cannot be given as store credit, in the order and the
 * words of pg_return_refund(), which asks them again under its locks. Pure
 * but for the texts.
 *
 * @param array $plan   pg_return_refund_plan()
 * @param int   $amount minor units of the order's currency
 * @param array $facts  ws_return_credit_facts()
 * @param array $values field => value: credit, the amount the card showed
 * @return string '' when it can
 */
function ws_return_credit_refusal($plan, $amount, $facts, $values)
{
    if (!pg_return_refund_order_open($plan['order']['status'])) {
        return lang('The order was cancelled: its money goes back with the cancellation, not with the return.');
    }

    if ($facts['held'] !== '') {
        return $facts['held'];
    }

    if (!$facts['account']) {
        return lang('This order has no customer account to give store credit to.');
    }

    if (!$facts['rate']) {
        return pg_credit_refund_rate_error();
    }

    if ($amount <= 0) {
        return lang('The refund amount must be greater than 0.');
    }

    $fraction = pg_return_refund_fraction_refusal($plan, $amount);

    if ($fraction !== '') {
        return $fraction;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');
    $rest = pg_return_rest_refusal($plan, $amount, 'credit');

    if ($rest !== '') {
        return $rest;
    }

    if ($facts['credit'] === null) {
        return ($plan['payment_waiting'] || ($plan['part'] !== null)) ? pg_return_refund_waiting_text($plan) : lang('The refund amount exceeds the remaining refundable amount.');
    }

    if ($facts['elsewhere'] !== '') {
        return $facts['elsewhere'] . ' ' . lang('Nothing has been refunded. Refund it on the return\'s own screen, which asks you to confirm.');
    }

    if (isset($values['credit']) && ((int) $values['credit'] !== $facts['credit'])) {
        return lang(array('string' => 'The store credit for this refund is {var:1} now, not the amount of this change, so nothing was given. Propose it again for the new amount.',
            'vars' => array(ws_money_out($facts['credit']))));
    }

    return '';
}

/**
 * What ws_return_credit_refusal() asks beside the plan.
 *
 * @param array $plan   pg_return_refund_plan()
 * @param int   $amount
 * @return array held, elsewhere (texts, '' for none), account, rate (bools),
 *               credit (what the customer gets, the bonus included, in minor
 *               units of the base currency; null for more than is left)
 */
function ws_return_credit_facts($plan, $amount)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_attempts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/refund_money_elsewhere.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

    $plan = pg_return_refund_plan_for($plan, 'credit');
    $order_id = (int) $plan['order']['id'];
    $attempt = pg_refund_attempt_open($order_id);
    $rate = pg_order_card_rate_for($order_id);
    $split = pg_return_refund_split('credit', (int) $amount, $plan['remaining'], $plan['gift_card_owed']);
    $elsewhere = ($split !== null) ? pg_refund_elsewhere($order_id, (int) $split['payment']) : array();

    return array(
        'held'      => ($attempt !== null) ? pg_refund_attempt_held_text($plan['order'], $attempt) : '',
        'elsewhere' => (($split !== null) && pg_refund_elsewhere_asks($elsewhere, null)) ? pg_refund_elsewhere_text($elsewhere) : '',
        'account'   => pg_credit_refund_possible(pg_return_customer_id($order_id)),
        'rate'      => ($rate !== null),
        'credit'    => (($split !== null) && ($rate !== null))
            ? pg_credit_refund_card_base((int) $amount, (int) $split['payment'], pg_credit_refund_bonus(), $rate, pg_order_money_step($order_id)) : null,
    );
}

/**
 * ws_return_credit_refusal() of a return as it is now.
 *
 * @param array $record order_returns row
 * @param array $values field => value: amount, credit
 * @return array why, credit (null where it is not known)
 */
function ws_return_credit_read($record, $values)
{
    $return = pg_return_load((int) $record['id']);
    $plan = $return ? pg_return_refund_plan($return) : null;

    if ($plan === null) {
        return array('why' => lang('The order could not be found.'), 'credit' => null);
    }

    $amount = (int) round((float) ($values['amount'] ?? 0));
    $facts = ws_return_credit_facts($plan, $amount);

    return array('why' => ws_return_credit_refusal($plan, $amount, $facts, $values), 'credit' => $facts['credit']);
}

/**
 * What a person has to know before a card refunds a return through the
 * payment service: money paid back by hand may be this refund already.
 *
 * @param int $id the return
 * @return string plain text, '' when nothing was paid back by hand
 */
function ws_return_service_warning($id)
{
    $return = pg_return_load((int) $id);
    $plan = $return ? pg_return_refund_plan($return) : null;

    if ($plan === null) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_less.php');

    return pg_return_service_warning($plan);
}

/**
 * Whether a change of a return gives its refund as store credit. Pure.
 *
 * @param string $action
 * @param array  $values field => value
 * @return bool
 */
function ws_return_credit_is($action, $values)
{
    return ((string) $action === 'update') && (($values['status'] ?? '') === 'refunded') && (($values['method'] ?? '') === 'credit');
}

/**
 * What the customer gets, kept with a refund as store credit: its card shows
 * it and its press compares it. An amount that was given stays.
 *
 * @param string     $action
 * @param array|null $record
 * @param array[]    $list field rows: name, from, to
 * @return array[]
 */
function ws_return_credit_fill($action, $record, $list)
{
    $values = array_column($list, 'to', 'name');

    if (!is_array($record) || !ws_return_credit_is($action, $values) || !isset($values['amount']) || isset($values['credit'])) {
        return $list;
    }

    $credit = ws_return_credit_read($record, $values)['credit'];

    return ($credit !== null) ? array_merge($list, array(array('name' => 'credit', 'from' => null, 'to' => $credit))) : $list;
}

/**
 * What a person has to know before the press that refunds a return: how the
 * money goes, that the customer is told, and that it does not come back. Of
 * store credit the card says the first itself (ws_change_card_warning()).
 *
 * @param int   $id     the return
 * @param array $values field => value: amount, method
 * @return string plain text, '' for a return that is refunded no more
 */
function ws_return_refund_warning($id, $values)
{
    $return = pg_return_load((int) $id);
    $plan = ($return && pg_return_can_refund($return)) ? pg_return_refund_plan($return) : null;

    if ($plan === null) {
        return '';
    }

    $amount = (int) round((float) ($values['amount'] ?? 0));
    $method = (string) ($values['method'] ?? '');

    if ($amount <= 0) {
        return lang('No money goes back, and the customer is not e-mailed.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php');
    $texts = array();

    if ($method === 'driver') {
        $texts[] = lang(array('string' => '{var:1} is sent back through {var:2}, which took the payment.', 'vars' => array(pg_return_money_text($amount, $plan['order']), pg_payment_provider_label((string) $plan['driver']))));
    } elseif ($method !== 'credit') {
        $texts[] = lang('Nothing is sent from here: the refund is recorded as made another way.');
    }

    $mails = (pg_order_mail_address((int) $return['order_id']) !== '') && defined('EMAIL_ADDRESS') && (EMAIL_ADDRESS !== '');
    $texts[] = $mails ? lang('The customer gets an e-mail.') : lang('No e-mail is sent.');

    if ($method === 'driver') {
        $texts[] = lang('There is no way back: money that was sent is not called back.');
    }

    return implode(' ', $texts);
}

/**
 * What the person who gave a return's refund as store credit is told, as the
 * return's screen tells it; the mail that did not go is in the same sentence.
 *
 * @param array $done pg_return_refund()
 * @return array told (lines) and their kinds, or empty
 */
function ws_return_credit_told($done)
{
    if (empty($done['ok']) || empty($done['credit'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_mail_tick.php');
    $vars = array($done['amount_text'], pg_return_money_text($done['credit']));

    return ws_change_said_told(array(array(array('order' => 0), array(pg_return_mail_notice($done,
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}.', 'vars' => $vars)),
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}. The customer was told by e-mail.', 'vars' => $vars)),
        lang(array('string' => 'The refund of {var:1} was given as store credit of {var:2}, but the e-mail to the customer could not be sent.', 'vars' => $vars)))))));
}

/* ---------------------------------------------------------------------------
   The return invoice
   --------------------------------------------------------------------------- */

/**
 * The return invoice of a return as it would be written now, or why it is
 * not. The figures are those erp_invoice_return() stores.
 *
 * @param array $viewer
 * @param array $record order_returns row; in a chain, as the steps before it
 *                      leave it
 * @return array why, key ("already"), made (type, id, or null), return,
 *               invoice (erp_invoices row or null), quantities, built
 *               (erp_return_build_kept() or null)
 */
function ws_return_invoice_read($viewer, $record)
{
    $out = array('why' => '', 'key' => '', 'made' => null, 'return' => null, 'invoice' => null, 'quantities' => array(), 'built' => null);
    $no = function ($why) use (&$out) {
        return array('why' => (string) $why) + $out;
    };
    $refused = ws_order_documents_refused($viewer, 'return', 'return_inv');

    if ($refused !== '') {
        return $no($refused);
    }

    if ((int) ($record['refunded_at'] ?? 0) <= 0) {
        return $no(lang('The return has to be refunded first: its return invoice follows the refund.'));
    }

    if (!empty($record['refund_unclear'])) {
        return $no(lang('It is not known whether the refund of this return went through. Look at it on the return\'s own screen first.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_kept.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');

    $out['return'] = pg_return_load((int) ($record['id'] ?? 0));

    if (!$out['return']) {
        return $no(lang('The return could not be found.'));
    }

    $source = erp_order_refund_lines((int) $out['return']['order_id']);

    if (!is_array($source) || ($source['source'] !== 'invoice')) {
        return $no(lang('The order has no issued invoice to take back.'));
    }

    $found = pg_return_invoice_found($out['return'], $source);

    if ($found['state'] === 'already') {
        $out['key'] = 'already';
        $out['made'] = array('type' => 'invoice', 'id' => (int) $found['paper']['id']);

        return $no(lang(array('string' => 'This return has its return invoice already: {var:1}.', 'vars' => array($found['paper']['full_number']))));
    }

    $by_hand = lang('Which lines of the invoice this return gives back cannot be told for certain. Make the return invoice on the invoice\'s own screen, where the lines are chosen.');

    if ($found['state'] === 'unsure') {
        return $no($by_hand);
    }

    $lines = erp_returnable_lines((int) $source['invoice_id']);

    $plan = pg_return_refund_plan($out['return']);
    $out['quantities'] = (array) ($plan['erp']['quantities'] ?? array());

    if (!$out['quantities'] || ((int) $plan['erp']['invoice_id'] !== (int) $source['invoice_id'])) {
        return $no($by_hand);
    }

    $out['invoice'] = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $source['invoice_id'] . "'");

    foreach (array(erp_return_refusal($out['invoice']), erp_return_date_refusal($out['invoice'], date('Y-m-d')), erp_lock_refusal(date('Y-m-d'))) as $why) {
        if ($why !== '') {
            return $no($why);
        }
    }

    if (!erp_return_lines_left($lines) && !erp_return_later_parts($out['invoice'], $lines, (int) $out['return']['id'])) {
        return $no(lang('Everything on this invoice has already been returned.'));
    }

    $built = erp_return_build_kept($out['invoice'], $lines, $out['quantities'], (int) $out['return']['id']);

    if ($built['error'] !== '') {
        return $no($built['error']);
    }

    // Everything at once takes the invoice's own totals (erp_invoice_return()).
    if ($built['is_full']) {
        foreach (array_keys($built['totals']) as $name) {
            $built['totals'][$name] = (int) $out['invoice'][$name];
        }
    }

    $out['built'] = $built;

    return $out;
}

/**
 * What a return invoice's card was proposed on, for its press to compare: the
 * invoice, its pieces and its amounts. Pure.
 *
 * @param array $read ws_return_invoice_read()
 * @return string '' where nothing would be written
 */
function ws_return_invoice_seen($read)
{
    if (($read['why'] !== '') || !is_array($read['built'])) {
        return '';
    }

    $lines = array();

    foreach ($read['built']['lines'] as $line) {
        $lines[] = array((int) $line['parent_line_id'], sprintf('%.4F', (float) $line['quantity']), (int) $line['line_total'], (int) $line['discount_amount'], (int) $line['tax_total']);
    }

    return sha1(json_encode(array((int) $read['invoice']['id'], $lines, array_map('intval', $read['built']['totals']))));
}

/**
 * What a proposed return invoice keeps beside its fields, which hold no
 * figure: a return's card is read with the shop's right alone. Null while a
 * step before it still has to refund the return.
 *
 * @param array $viewer
 * @param int   $id
 * @return array|null paper
 */
function ws_return_invoice_kept($viewer, $id)
{
    $now = pg_return_load((int) $id);
    $seen = $now ? ws_return_invoice_seen(ws_return_invoice_read($viewer, $now)) : '';

    return ($seen !== '') ? array('paper' => $seen) : null;
}

/**
 * Why a return invoice proposed earlier is not written as it was shown.
 *
 * @param array $change ws_ai_changes
 * @param array $viewer
 * @param array $record order_returns row
 * @return string '' when nothing moved
 */
function ws_return_invoice_moved($change, $viewer, $record)
{
    $paper = (string) (((array) json_decode((string) ($change['snapshot'] ?? ''), true))['paper'] ?? '');

    if ($paper === '') {
        return '';
    }

    $read = ws_return_invoice_read($viewer, $record);

    // A refusal says its own words when the change is checked.
    return (($read['why'] !== '') || (ws_return_invoice_seen($read) === $paper)) ? ''
        : lang('What is left of the invoice changed since this was proposed, so no return invoice was issued. Propose it again.');
}

/**
 * The lines and the amounts of the return invoice on its card, for whoever
 * may open the ERP.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return array[] name, label, from, to, html
 */
function ws_return_invoice_rows($viewer, $record)
{
    $read = is_array($record) ? ws_return_invoice_read($viewer, array('refunded_at' => $record['refunded_at'] ?: 1, 'refund_unclear' => 0) + $record) : array('built' => null);

    if (!is_array($read['built'])) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $currency = (string) $read['invoice']['currency'];
    $tax = ws_change_erp_tax_name();
    $rows = array();
    $add = function ($label, $text) use (&$rows) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => str_replace("\n", '<br>', h($text)));
    };
    $add(lang('Invoice'), (string) $read['invoice']['full_number']);
    $add(lang('Lines'), implode("\n", array_map(function ($line) use ($currency, $tax) {
        return ws_change_erp_line_text(array('unit' => $line['unit_code'], 'unit_price_exact' => erp_price_exact($line, 'unit_price')) + $line, $currency, $tax)
            . ' · ' . ws_erp_money_out((int) $line['line_total'] - (int) $line['discount_amount'], $currency);
    }, $read['built']['lines'])));

    foreach (array('subtotal' => lang('Subtotal'), 'discount_total' => lang('Discount'), 'tax_total' => $tax,
        'tax2_total' => erp_tax2_name(), 'withholding_total' => lang('Withholding'), 'grand_total' => lang('Total')) as $name => $label) {
        $figure = (int) ($read['built']['totals'][$name] ?? 0);

        if (($figure !== 0) || in_array($name, array('subtotal', 'grand_total'), true)) {
            $add($label, ws_erp_money_out($figure, $currency));
        }
    }

    return $rows;
}

/**
 * What a person has to know before the press.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return string '' for one who may not issue it
 */
function ws_return_invoice_warning($viewer, $record)
{
    if (ws_order_documents_refused($viewer, 'return', 'return_inv') !== '') {
        return '';
    }

    return (((int) ($record['refunded_at'] ?? 0) <= 0) ? lang('The amounts are worked out again once the return is refunded.') . ' ' : '')
        . lang('There is no way back: a return invoice is issued today for the lines of this return, it keeps its number and is never deleted. Its e-document, once handed to the tax office, cannot be taken back. No money moves with it.');
}

/**
 * Issues the return invoice of a return as the invoice's Return screen does.
 * The return's lock is held, so two presses cannot both find it without one.
 *
 * @param array $viewer
 * @param array $record order_returns row
 * @return array ok, error, id, made (type, id), told
 */
function ws_return_invoice_write($viewer, $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $id = (int) $record['id'];
    $fail = function ($error) use ($id) {
        return array('ok' => false, 'error' => (string) $error, 'id' => $id);
    };
    $lock = pg_return_refund_lock_names((int) $record['order_id'])[0];

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('Another return is being saved for this order. Try again in a moment.'));
    }

    try {
        $read = ws_return_invoice_read($viewer, (array) pg_return_load($id));

        if ($read['why'] !== '') {
            return $fail($read['why']);
        }

        $done = erp_invoice_return(array('invoice_id' => (int) $read['invoice']['id'], 'quantities' => $read['quantities'], 'return_id' => $id,
            'issue_date' => date('Y-m-d'), 'created_by' => (int) $viewer['id']));
    } finally {
        pg_payment_refund_locks_release(array($lock));
    }

    if (empty($done['success'])) {
        return $fail($done['error']);
    }

    ws_change_log(lang(array('string' => 'erp return ({var:1}) was created', 'vars' => $done['full_number'])));
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');
    $made = (int) $done['invoice_id'];

    return array('ok' => true, 'error' => '', 'id' => $id, 'made' => array('type' => 'invoice', 'id' => $made)) + ws_change_said_told(array(
        array(array('invoice' => $made), array(lang(array('string' => 'Return {var:1} created.', 'vars' => $done['full_number'])))),
        array(array('invoice' => $made, 'product' => 0), array_merge(erp_stock_shortage_warnings($made), erp_stock_fraction_warnings($made), array(erp_stock_measure_notice($made)))),
        array(array('invoice' => $made), array(erp_invoice_recurring_returned_html(erp_invoice_recurrence_reaching((int) $read['invoice']['id']), 'edit_erp_invoice.php?id='))),
    ));
}

/**
 * What the money papers of a return take now, for its read.
 *
 * @param array      $return order_returns row
 * @param array|null $viewer the person who asks, null for a read without one
 * @return array store_credit and, for a person, return_invoice: possible, why_not
 */
function ws_return_money_now($return, $viewer)
{
    $say = function ($why) {
        return array('possible' => ($why === '')) + (($why !== '') ? array('why_not' => $why) : array());
    };
    $credit = !pg_return_can_refund($return) ? pg_return_not_refundable_text($return)
        : (pg_credit_refund_possible(pg_return_customer_id((int) $return['order_id'])) ? '' : lang('This order has no customer account to give store credit to.'));

    return array('store_credit' => $say($credit)) + (is_array($viewer) ? array('return_invoice' => $say(ws_return_invoice_read($viewer, $return)['why'])) : array());
}
