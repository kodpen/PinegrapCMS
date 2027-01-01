<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - money received against a sales invoice, an action of the kind
 * erp_invoice (change_erp_invoice.php): what Record a Receipt does when it is
 * opened from an invoice, through the same erp_post_receipt().
 *
 * Whatever could be read two ways is refused with the question to ask the
 * person: the till or bank account is never chosen, a currency other than the
 * invoice's is never converted and a sum above the open amount is never left
 * on the account. The day, the method, the rate and the text that were not
 * given are filled in and kept with the proposal, so the card shows what will
 * be stored. The invoice of an order that waits for its own payment is paid on
 * the order, a part of it by these same functions (change_order_part_paid.php);
 * every other follows the receipt's screen.
 *
 * Loaded with require_once where a payment is proposed, shown or applied.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

/**
 * Why a person may not record a payment, or '' (also for any other change).
 * The right to the ERP was asked for by the kind. Pure.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $action
 * @return string
 */
function ws_erp_payment_refused($viewer, $type, $action)
{
    return (((string) $type === 'erp_invoice') && ((string) $action === 'payment') && empty($viewer['erp_cash']))
        ? lang('Recording a payment needs the right to cash and bank as well as the right to the ERP.') : '';
}

/**
 * The order an invoice is of, or null: typed, or of several orders, whose
 * payment is recorded on the invoice itself.
 *
 * @param array $invoice the erp_invoices row
 * @return array|null
 */
function ws_erp_payment_order($invoice)
{
    $order_id = erp_invoice_one_order($invoice);
    $order = ($order_id > 0) ? db_item("SELECT * FROM orders WHERE id = '" . $order_id . "'") : null;

    return is_array($order) ? $order : null;
}

/**
 * Why the payment of an invoice is its order's to record, or '': the order
 * waits for it on its own screen, which also tells the buyer. A counter sale
 * to be collected later never waits there; its payment is recorded here.
 *
 * @param array $invoice the erp_invoices row
 * @param bool  $names   the answer may name the order and link the invoice:
 *                       the asker has the right to orders and no guest reads it
 * @return string
 */
function ws_erp_payment_order_refusal($invoice, $names)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
    $order = ws_erp_payment_order($invoice);

    if (($order === null) || !pg_order_payment_received_offered($order)) {
        return '';
    }

    return ($names
        ? lang(array('string' => 'Invoice {var:1} is of order {var:2}, which waits for its payment: that is recorded on the order, with "{var:3}" on the order\'s screen.',
            'vars' => array('<#invoice:' . (int) $invoice['id'] . '>', (string) ($order['order_number'] ?: $order['id']), lang('Payment Received'))))
        : lang(array('string' => 'The order of this invoice waits for its payment: that is recorded on the order, with "{var:1}" on the order\'s screen.', 'vars' => lang('Payment Received'))))
        . ' ' . lang('A part of it is recorded on the order too, with its amount and the till or bank account it went into.');
}

/**
 * Invoices as an assistant reads them, with the order that waits for its
 * payment told on each: that payment is the order's to record
 * (ws_erp_payment_order_refusal()) and asks for no till. The note stands once
 * beside the rows, for the model, so not translated.
 *
 * @param array  $body  one invoice, or data with one or a list of them
 * @param bool   $order the asker may propose a change of an order
 * @param string $way   who reads it (ws_erp_payment_waiting_note())
 * @return array
 */
function ws_erp_payment_orders_told($body, $order, $way = 'tool')
{
    $one = !isset($body['data']) || !is_array($body['data']);
    $single = $one || isset($body['data']['id']);
    $rows = $one ? array($body) : ($single ? array($body['data']) : $body['data']);
    $ids = array();

    foreach ($rows as $index => $row) {
        if (((int) ($row['order_id'] ?? 0) > 0) && (($row['direction'] ?? '') === 'sales') && (($row['doc_type'] ?? '') !== 'return')
            && in_array($row['status'] ?? '', array('draft', 'issued', 'partially_paid'), true)) {
            $ids[$index] = (int) $row['order_id'];
        }
    }

    if (!$ids) {
        return $body;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
    $waiting = array_column(array_filter((array) db_items("SELECT * FROM orders WHERE id IN (" . implode(',', array_unique($ids)) . ")"), 'pg_order_payment_received_offered'), 'id', 'id');
    $ids = array_filter($ids, function ($id) use ($waiting) {
        return isset($waiting[$id]);
    });

    if (!$ids) {
        return $body;
    }

    foreach ($ids as $index => $id) {
        $rows[$index] = array('order_waiting' => $order ? '<#order:' . $id . '>' : true) + $rows[$index];
    }

    $body = $one ? $rows[0] : array('data' => $single ? $rows[0] : $rows) + $body;

    return array('order_waiting_note' => ws_erp_payment_waiting_note($order, $way)) + $body;
}

/**
 * What an assistant is to do with an invoice whose order waits for its
 * payment. For the model, so not translated. Pure.
 *
 * @param bool   $order the asker may propose a change of an order
 * @param string $way   tool: it proposes with propose_change; answer: with the
 *                      changes of its answer (Claude); turn: its turn changes
 *                      the invoice alone, so it proposes no order
 * @return string
 */
function ws_erp_payment_waiting_note($order, $way = 'tool')
{
    $note = 'The order of an invoice with order_waiting waits for its payment, which is recorded on the order and never on the invoice: when all of it came in, do not ask which till or bank account it went to. ';

    if (!$order) {
        return $note . 'The person who asked may not change orders: say that somebody with the right to orders records it on the order\'s screen.';
    }

    if ($way === 'turn') {
        return $note . 'This turn changes no order: say that the payment is recorded on the order\'s screen.';
    }

    return $note . 'Told that it was paid, propose it at once ' . (($way === 'answer') ? 'among the changes of your answer' : 'with propose_change') . ': type order, the id in order_waiting, action paid, no field for the whole. For a part of it, the rest after one or a till the person named, amount in minor units and cash_account_id, once it is named.';
}

/**
 * What a read of one invoice adds to it: order_waiting and its note
 * (ws_erp_payment_orders_told()), nothing where no payment is waited for.
 *
 * @param array      $invoice the erp_invoices row
 * @param array      $asker   ws_ai_viewer()
 * @param array|null $scopes  the permissions of the key that reads for Claude;
 *                            null for Pinegrap AI's own tools
 * @return array
 */
function ws_erp_payment_record_told($invoice, $asker, $scopes = null)
{
    $order = ws_change_allowed($asker, 'order')
        && (($scopes === null) ? isset(ws_ai_readable_types($asker)['order']) : in_array(ws_ai_type_scope('order'), $scopes, true));

    return array_intersect_key(ws_erp_payment_orders_told($invoice, $order, ($scopes === null) ? 'tool' : 'answer'), array('order_waiting' => true, 'order_waiting_note' => true));
}

/**
 * What a talk adds for the invoices its newest turns named: a later line
 * ("it was paid") is a new request that holds no read of the invoice. The
 * same two values as at the read (ws_erp_payment_orders_told()), as the
 * invoices and their orders stand now. For the model, so not translated.
 *
 * Nothing for a person who may not read invoices or change orders, and
 * nothing where no payment is waited for.
 *
 * @param int[]      $invoices ids, the one named last first (ws_talk_told_invoices())
 * @param array      $asker    ws_ai_viewer()
 * @param array|null $scopes   the permissions of the key that reads for Claude;
 *                             null for Pinegrap AI and the model assistants
 * @return string[]
 */
function ws_erp_payment_talk_told($invoices, $asker, $scopes = null)
{
    $invoices = array_filter(array_map('intval', (array) $invoices));

    if (!$invoices || !ws_change_allowed($asker, 'order')) {
        return array();
    }

    $readable = ($scopes === null) ? ws_ai_readable_types($asker) : ws_ref_types($asker);

    foreach (array('invoice', 'order') as $type) {
        if (!isset($readable[$type]) || (($scopes !== null) && !in_array(ws_ai_type_scope($type), $scopes, true))) {
            return array();
        }
    }

    $rows = (array) db_items("SELECT id, direction, doc_type, status, order_id FROM erp_invoices WHERE id IN (" . implode(',', $invoices) . ")");
    $told = ws_erp_payment_orders_told(array('data' => $rows), true, ($scopes === null) ? 'tool' : 'answer');
    $waiting = array_column($told['data'], 'order_waiting', 'id');
    $lines = array();

    foreach ($invoices as $id) {
        if (isset($waiting[$id])) {
            $lines[] = '<#invoice:' . $id . '> order_waiting: ' . $waiting[$id];
        }
    }

    if (!$lines) {
        return array();
    }

    array_unshift($lines, 'Named in the newest turns of this talk, as it stands now:');
    $lines[] = 'order_waiting_note: ' . $told['order_waiting_note'];

    // The heading, two invoices and the note.
    if (count($lines) > 3) {
        $lines[] = 'More than one invoice waits: when the person\'s words do not say which was paid, ask which.';
    }

    return $lines;
}

/**
 * Whether the answer to a proposal may name the order: nobody outside the
 * team reads the place it is written in.
 *
 * @param int $asker_id
 * @param int $channel_id
 * @param int $task_id
 * @return bool
 */
function ws_erp_payment_order_told($asker_id, $channel_id, $task_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');

    return !ws_ai_answer_place(array('requested_by' => (int) $asker_id, 'channel_id' => (int) $channel_id, 'task_id' => (int) $task_id))['outsider'];
}

/**
 * Why no payment can be recorded against an invoice as it stands, or '': the
 * rule of the receipt's screen.
 *
 * @param array $invoice the erp_invoices row, issued
 * @return string
 */
function ws_erp_payment_invoice_refusal($invoice)
{
    return erp_receipt_invoice_refusal($invoice, (int) $invoice['account_id'], erp_fx_money_currency($invoice), true);
}

/**
 * What an invoice is short of: of a draft, the amount it will be issued at.
 *
 * @param array $invoice the erp_invoices row; chain_paid: what the earlier
 *                       steps of a chain being proposed bring in
 * @return int
 */
function ws_erp_payment_open($invoice)
{
    $brought = (int) ($invoice['chain_paid'] ?? 0);

    if ((string) $invoice['status'] !== 'draft') {
        return max(0, (int) erp_invoice_open_amount($invoice) - $brought);
    }

    if (isset($invoice['will_total'])) {
        return max(0, (int) $invoice['will_total'] - $brought);
    }

    $lines = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $invoice['id'] . "' ORDER BY line_no ASC, id ASC");

    return max(0, (int) (ws_erp_invoice_built($lines, (string) $invoice['currency'])['totals']['grand_total'] ?? 0) - $brought);
}

/**
 * What the payments of a chain bring into an invoice up to a step, for the
 * payment after it (chain_paid of ws_erp_payment_open()). Pure.
 *
 * @param array   $left   what the steps before leave (ws_change_chain_followed())
 * @param array[] $fields the items of this step
 * @return array
 */
function ws_erp_payment_chain_left($left, $fields)
{
    $seen = (array) (array_column($fields, 'seen', 'name')['amount'] ?? array());

    return array('chain_paid' => (int) ($left['chain_paid'] ?? 0) + (int) ($seen['settles'] ?? 0)) + $left;
}

/**
 * What a later press is measured against (ws_erp_payment_moved()).
 *
 * @param array $invoice the erp_invoices row
 * @return array open; paid_at of the order it is of
 */
function ws_erp_payment_seen($invoice)
{
    $order = ws_erp_payment_order($invoice);

    return array('open' => ws_erp_payment_open($invoice)) + (($order === null) ? array() : array('paid_at' => (int) ($order['paid_at'] ?? 0)));
}

/**
 * The tills and bank accounts the receipt's screen offers for a currency.
 *
 * @param string $currency
 * @return array[] id => id, name, currency, kind
 */
function ws_erp_payment_tills($currency)
{
    $tills = (array) db_items("SELECT id, name, currency, kind FROM erp_cash_accounts WHERE is_active = 1 ORDER BY sort_order ASC, name ASC");

    return array_column(erp_receipt_tills_offered($tills, $currency, erp_base_currency(), erp_fx_enabled(), erp_fx_currency_allowed($currency)), null, 'id');
}

/**
 * The rate a payment in a foreign currency is counted at, as the receipt's
 * screen takes it: the one given, else the one recorded for the day, and the
 * invoice's own while foreign currencies are off.
 *
 * @param array  $invoice
 * @param string $currency
 * @param string $day   Y-m-d
 * @param string $given
 * @return array rate (0 for none), date, source
 */
function ws_erp_payment_rate($invoice, $currency, $day, $given)
{
    if ($currency === erp_base_currency()) {
        return array('rate' => 1.0, 'date' => $day, 'source' => 'base');
    }

    if (!erp_fx_enabled()) {
        return array('rate' => (float) $invoice['exchange_rate'], 'date' => (string) $invoice['exchange_rate_date'], 'source' => (string) $invoice['exchange_rate_source']);
    }

    $known = erp_fx_rate_for($currency, $day);

    if (((float) $given > 0) && (!is_array($known) || !erp_rate_same($given, $known['rate']))) {
        return array('rate' => (float) $given, 'date' => $day, 'source' => 'manual');
    }

    return is_array($known) ? array('rate' => (float) $known['rate'], 'date' => (string) $known['rate_date'], 'source' => (string) $known['source'])
        : array('rate' => 0.0, 'date' => $day, 'source' => '');
}

/**
 * What the buyer still owes of an invoice's open amount: for an exchange
 * order the unpaid difference, while it waits. The return pays the rest.
 *
 * @param array $invoice erp_invoices row
 * @param int   $open    ws_erp_payment_open()
 * @return int minor units
 */
function ws_erp_payment_asked($invoice, $open)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_return_paid.php');

    if ((erp_invoice_one_order($invoice) <= 0) || !pg_order_return_paid_ready()) {
        return (int) $open;
    }

    $order = db_item("SELECT id, follows_kind, gift_card_short FROM orders WHERE id = '" . erp_invoice_one_order($invoice) . "' AND follows_kind = 'exchange'");
    $asked = is_array($order) ? pg_order_short_asked($order) : 0;

    return ($asked > 0) ? min((int) $open, $asked) : (int) $open;
}

/**
 * A payment as it would be stored: its values with what was not given filled
 * in, or the question to ask the person.
 *
 * @param array $invoice the erp_invoices row; of one an earlier step of a
 *                       chain is still to write, ws_erp_payment_invoice_to_be()
 * @param array $values  field => value
 * @return array error, data (erp_post_receipt()'s), open, settles (what of the
 *               open amount it closes)
 */
function ws_erp_payment_laid($invoice, $values)
{
    $currency = erp_fx_money_currency($invoice);
    $open = ws_erp_payment_open($invoice);
    $amount = (int) ($values['amount'] ?? 0);
    $day = ((string) ($values['doc_date'] ?? '') !== '') ? (string) $values['doc_date'] : date('Y-m-d');
    $said = strtoupper(trim((string) ($values['currency'] ?? '')));
    $out = array('error' => '', 'data' => array(), 'open' => $open, 'settles' => 0);
    $money = function ($minor) use ($currency) {
        return ws_erp_money_out((int) $minor, $currency);
    };

    if (($said !== '') && ($said !== $currency)) {
        return array('error' => lang(array('string' => 'The invoice is in {var:1}, not in {var:2}. Ask the person how much came in, in {var:1}; never convert it yourself.', 'vars' => array($currency, $said)))) + $out;
    }

    if ($amount <= 0) {
        return array('error' => lang(array('string' => 'Ask the person how much came in: {var:1} is open on this invoice.', 'vars' => $money(ws_erp_payment_asked($invoice, $open))))) + $out;
    }

    $tills = ws_erp_payment_tills($currency);
    $till = $tills[(int) ($values['cash_account_id'] ?? 0)] ?? null;

    if (!$tills) {
        return array('error' => lang(array('string' => 'No till or bank account in use takes {var:1}. One is opened on the Cash and Bank screen first.', 'vars' => $currency))) + $out;
    }

    if ($till === null) {
        $named = (int) ($values['cash_account_id'] ?? 0);
        $offered = implode(', ', array_map(function ($one) {
            return $one['name'] . ' (' . (int) $one['id'] . ')';
        }, $tills));

        // The person who presses reads the second one too: a till can be
        // closed after the card was drawn.
        return array('error' => ($named <= 0)
            ? lang(array('string' => 'Ask the person which till or bank account the money went into, never choose it yourself, and give its number as cash_account_id: {var:1}.', 'vars' => $offered))
            : lang(array('string' => 'This payment cannot go into till or bank account {var:1}: it is not in use or does not take {var:2}. The person says which one it is: {var:3}.', 'vars' => array($named, $currency, $offered)))) + $out;
    }

    $rate = ws_erp_payment_rate($invoice, $currency, $day, (string) ($values['exchange_rate'] ?? ''));

    if ($rate['rate'] <= 0) {
        return array('error' => lang(array(
            'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
            'vars'   => array($currency, prepare_form_data_for_output($day, 'date')),
        ))) + $out;
    }

    $text = trim((string) ($values['description'] ?? ''));
    $number = (string) $invoice['full_number'];
    $out['data'] = array(
        'direction'            => 'collection',
        'account_id'           => (int) $invoice['account_id'],
        'cash_account_id'      => (int) $till['id'],
        'amount'               => $amount,
        'doc_date'             => $day,
        'currency'             => $currency,
        'exchange_rate'        => $rate['rate'],
        'exchange_rate_date'   => $rate['date'],
        'exchange_rate_source' => $rate['source'],
        'payment_method'       => ((string) ($values['payment_method'] ?? '') !== '') ? (string) $values['payment_method'] : erp_till_usual_method($till['kind']),
        'description'          => (($text === '') && ($number !== '')) ? lang(array('string' => 'Invoice {var:1}', 'vars' => $number)) : $text,
        'invoice_id'           => (int) $invoice['id'],
        'order_id'             => 0,
        'held_deposit'         => false,
        'rounded_from'         => 0,
    );
    $exact = erp_cash_rounding_exact($out['data'], $open, $currency);
    $out['settles'] = min($amount, $open, ($exact === null) ? $amount : $exact);

    if (($amount > $open) && ($exact === null)) {
        return array('error' => lang(array('string' => '{var:1} is more than the {var:2} open on this invoice. Ask the person whether the amount or the invoice is another one; money over it is recorded with Record a Receipt on the Cash and Bank screen.',
            'vars' => array($money($amount), $money($open))))) + $out;
    }

    $refusal = pg_money_fraction_refusal(lang('Amount'), $amount, $currency, $open);

    // An invoice or an account that is not written yet names none.
    if (($refusal === '') && ($out['data']['account_id'] > 0)) {
        $refusal = erp_post_receipt_check((((string) $invoice['status'] === 'draft') ? array('invoice_id' => 0) : array()) + $out['data']);
    }

    return array('error' => $refusal) + $out;
}

/**
 * The items of a proposal: every value as it will be stored, with the open
 * amount it was proposed on, which a later press is measured against.
 *
 * @param array   $invoice
 * @param array[] $list name, from, to
 * @return array[] as they came when the payment is refused
 */
function ws_erp_payment_fill($invoice, $list)
{
    $laid = ws_erp_payment_laid($invoice, array_column($list, 'to', 'name'));

    if ($laid['error'] !== '') {
        return $list;
    }

    $data = $laid['data'];
    $foreign = ($data['currency'] !== erp_base_currency());
    $seen = array('open' => $laid['open'], 'settles' => $laid['settles']) + ws_erp_payment_seen($invoice);

    // After another part of the same chain it is known only once that is in.
    if ($foreign && ((string) $invoice['status'] !== 'draft') && empty($invoice['chain_paid'])) {
        $seen['base'] = (int) erp_home_receipt_base($data['invoice_id'], $data['account_id'], $data['currency'], $data['amount'], $data['exchange_rate'], 'credit');
    }

    $items = array(
        array('name' => 'amount', 'from' => null, 'to' => $data['amount'], 'seen' => $seen),
        array('name' => 'currency', 'from' => null, 'to' => $data['currency']),
        array('name' => 'cash_account_id', 'from' => null, 'to' => $data['cash_account_id']),
        array('name' => 'doc_date', 'from' => null, 'to' => $data['doc_date']),
        array('name' => 'payment_method', 'from' => null, 'to' => $data['payment_method']),
    );

    if ($foreign) {
        $items[] = array('name' => 'exchange_rate', 'from' => null, 'to' => erp_rate_text($data['exchange_rate']),
            'seen' => array('date' => $data['exchange_rate_date'], 'source' => $data['exchange_rate_source']));
    }

    if ($data['description'] !== '') {
        $items[] = array('name' => 'description', 'from' => null, 'to' => $data['description']);
    }

    return $items;
}

/**
 * Why a payment cannot be recorded, or '', with the name an earlier step of
 * its chain may end it by (ws_change_refusal_key()): a value that is missing
 * is asked for even while the invoice is a draft.
 *
 * @param array $read   ws_erp_invoice_read() of the invoice
 * @param array $values
 * @return array why, key
 */
function ws_erp_payment_check($read, $values)
{
    if (($read['why'] !== '') && ($read['key'] !== 'not_issued')) {
        return array('why' => $read['why'], 'key' => '');
    }

    $refusal = ws_erp_payment_laid($read['invoice'], $values)['error'];

    return array('why' => ($refusal !== '') ? $refusal : $read['why'], 'key' => ($refusal !== '') ? '' : $read['key']);
}

/**
 * The invoice an earlier step of a chain writes, as far as a payment needs it.
 *
 * @param array[] $fields the items of that step
 * @return array
 */
function ws_erp_payment_invoice_to_be($fields)
{
    $data = ws_change_erp_quote_data(ws_erp_invoice_as_quote(array_column($fields, 'to', 'name')), 0);

    return array(
        'id' => 0, 'status' => 'draft', 'full_number' => '', 'account_id' => (int) $data['account_id'], 'currency' => (string) $data['currency'],
        'exchange_rate' => 0, 'exchange_rate_date' => '', 'exchange_rate_source' => '',
        'will_total' => (int) (ws_erp_invoice_built(erp_on_behalf_fill_lines($data['lines']), $data['currency'])['totals']['grand_total'] ?? 0),
    );
}

/**
 * A payment as a later step of a chain, on the invoice an earlier one writes:
 * filled in now, so the card shows what the press will store.
 *
 * @param array $viewer
 * @param array $row    the step's, its values checked by their sort alone
 * @param array $wrote  the row of the step that writes the invoice
 * @param array $left   what the payments between the two leave
 *                      (ws_erp_payment_chain_left())
 * @return array error, row, raw (field => value, laid on the invoice again at
 *               the press)
 */
function ws_erp_payment_later($viewer, $row, $wrote, $left = array())
{
    $refusal = ws_erp_payment_refused($viewer, 'erp_invoice', 'payment');

    if (($refusal === '') && !ws_erp_invoice_load()) {
        $refusal = lang('The ERP module is off.');
    }

    if ($refusal === '') {
        $invoice = ws_erp_payment_invoice_to_be((array) $wrote['fields']) + $left;
        $refusal = ws_erp_payment_laid($invoice, array_column($row['fields'], 'to', 'name'))['error'];
    }

    if ($refusal !== '') {
        return array('error' => $refusal, 'row' => $row, 'raw' => array());
    }

    $row['fields'] = ws_erp_payment_fill($invoice, $row['fields']);

    return array('error' => '', 'row' => $row, 'raw' => array_column($row['fields'], 'to', 'name'));
}

/**
 * Why a payment proposed earlier is not recorded any more, or '': money came
 * in, a return was written or the draft was changed since, so its figures are
 * no longer the ones on the card. An order paid by card or marked paid
 * meanwhile leaves the open amount as it was, and may be the same money.
 *
 * @param array  $was ws_erp_payment_seen() the card was drawn on
 * @param array  $now
 * @param string $currency
 * @return string
 */
function ws_erp_payment_moved($was, $now, $currency)
{
    if (isset($was['paid_at']) && ($was['paid_at'] !== ($now['paid_at'] ?? 0))) {
        return lang('The payment recorded on the order of this invoice changed after this was proposed, so nothing was recorded. Check that this payment was not recorded already.');
    }

    return (($was['open'] ?? null) === ($now['open'] ?? 0)) ? '' : lang(array('string' => 'The open amount of the invoice changed after this was proposed, so nothing was recorded: it is {var:1} now. Check that this payment was not recorded already.',
        'vars' => ws_erp_money_out((int) ($now['open'] ?? 0), $currency)));
}

/**
 * The names of the methods, as the receipt's screen has them.
 *
 * @return array method => label
 */
function ws_erp_payment_methods()
{
    return array('cash' => lang('Cash'), 'transfer' => lang('Bank transfer'), 'card' => lang('Card'), 'cheque' => lang('Cheque'), 'other' => lang('Other'));
}

/**
 * The card's rows, label => text: read from the proposal alone but for the
 * names of the account and the till, so an applied one keeps its figures.
 *
 * @param array   $row        ws_ai_changes
 * @param array[] $fields     its items
 * @param int     $account_id
 * @return array
 */
function ws_erp_payment_rows($row, $fields, $account_id)
{
    $values = array_column($fields, 'to', 'name');
    $seen = array_column($fields, 'seen', 'name');
    $currency = (string) ($values['currency'] ?? '');
    $money = function ($minor) use ($currency) {
        return ws_erp_money_out((int) $minor, $currency);
    };
    $amount = (int) ($values['amount'] ?? 0);
    $open = (int) ($seen['amount']['open'] ?? 0);
    $settles = (int) ($seen['amount']['settles'] ?? 0);
    $till = db_item("SELECT name, currency FROM erp_cash_accounts WHERE id = '" . (int) ($values['cash_account_id'] ?? 0) . "' LIMIT 1");
    $rows = array(
        lang('Current account')      => (string) (erp_account($account_id)['title'] ?? ''),
        lang('Amount')               => $money($amount),
        lang('Till or bank account') => is_array($till) ? erp_till_option_label($till['name'], $till['currency'], erp_base_currency(), erp_fx_enabled()) : lang('The record is gone.'),
        lang('Payment Method')       => ws_erp_payment_methods()[(string) ($values['payment_method'] ?? '')] ?? '',
        lang('Date')                 => prepare_form_data_for_output((string) ($values['doc_date'] ?? ''), 'date'),
    );

    if (isset($values['exchange_rate'])) {
        $rows[lang('Exchange Rate')] = rtrim(rtrim((string) $values['exchange_rate'], '0'), '.')
            . (((string) ($seen['exchange_rate']['source'] ?? '') === 'manual') ? ' (' . lang('given with the request') . ')' : '');
    }

    if (isset($seen['amount']['base'])) {
        $rows[lang(array('string' => 'In {var:1}', 'vars' => erp_base_currency()))] = ws_erp_money_out((int) $seen['amount']['base'], erp_base_currency());
    }

    $rows[lang('Open before')] = $money($open);
    $rows[lang('Open after')] = $money($open - $settles);

    if ($settles !== $amount) {
        $rows[lang('Cash rounding')] = lang(array('string' => 'In cash {var:1} is rounded to {var:2}; the difference is booked as cash rounding.', 'vars' => array($money($settles), $money($amount))));
    }

    $rows[lang('Description')] = (string) ($values['description'] ?? lang('The number of the invoice, once it has one'));

    return array_filter($rows, 'strlen');
}

/**
 * The rows of a payment's card for whoever hears of it without seeing it: the
 * assistant that proposed it, a later turn, an application.
 *
 * @param array[] $fields as kept with the proposal
 * @return array[] name (the field's own; the label where the row is none),
 *                 label, from (null), to
 */
function ws_erp_payment_told($fields)
{
    $names = array(lang('Amount') => 'amount', lang('Till or bank account') => 'cash_account_id', lang('Payment Method') => 'payment_method', lang('Date') => 'doc_date',
        lang('Exchange Rate') => 'exchange_rate', lang('Description') => 'description');
    $told = array();

    foreach (ws_erp_payment_rows(array(), $fields, 0) as $label => $text) {
        $told[] = array('name' => $names[$label] ?? $label, 'label' => $label, 'from' => null, 'to' => $text);
    }

    return $told;
}

/**
 * What a person has to know before the press.
 *
 * @return string
 */
function ws_erp_payment_warning()
{
    return lang('This records money in the books: a receipt is written and the invoice\'s open amount falls. It is taken back on the receipt\'s own screen, with Cancel the Receipt.');
}

/**
 * Records the payment, against the open amount the card showed.
 *
 * @param array $invoice the erp_invoices row
 * @param int   $user_id
 * @param array $values
 * @param array $seen    field => what the card was drawn on
 * @param int   $order_id the order whose part it is, kept with the receipt as
 *                        its screen does when it is opened from the order
 * @return array error, told, kinds, made (type, id)
 */
function ws_erp_payment_record($invoice, $user_id, $values, $seen, $order_id = 0)
{
    $laid = ws_erp_payment_laid($invoice, $values);

    if ($laid['error'] !== '') {
        return array('error' => $laid['error'], 'told' => array());
    }

    // The rate of the card, by the name it had then: another may have been
    // recorded for the day since.
    if (isset($seen['exchange_rate'])) {
        $laid['data'] = array(
            'exchange_rate'        => (float) $values['exchange_rate'],
            'exchange_rate_date'   => (string) $seen['exchange_rate']['date'],
            'exchange_rate_source' => (string) $seen['exchange_rate']['source'],
        ) + $laid['data'];
    }

    $done = erp_post_receipt(array('created_by' => (int) $user_id, 'expected_open' => (int) ($seen['amount']['open'] ?? -1), 'order_id' => (int) $order_id) + $laid['data']);

    if (empty($done['success'])) {
        return array('error' => (string) $done['error'], 'told' => array());
    }

    return array('error' => '', 'made' => array('type' => 'receipt', 'id' => (int) $done['cash_id']))
        + ws_change_said_told(array(array(array('receipt' => (int) $done['cash_id']), array(lang('Receipt recorded.')))));
}
