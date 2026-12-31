<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the documents of an order as actions of the order kind
 * (ws_change_types(), changes.php): its invoice, the invoice's e-document, a
 * delivery note, the cancellation of the invoice and a return invoice. Each
 * is a step of the order screen's documents card, run as the card runs it
 * (erp_order_flow_run()), so the card's rules stand here too.
 *
 * The order kind's right is the shop's alone, so the ERP's own right is asked
 * for beside it wherever such a change is proposed, shown or written. Three
 * roads ask for the shop's alone, as their screens do: the shipping label
 * (change_order_label.php), the invoice and delivery note of a site that
 * writes them at Paraşüt itself (change_order_parasut.php), and the order's
 * money, which is no document (change_order_money.php). All of them are
 * tier 3 (agent_tiers.php), and only a person applies them.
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
 * The actions of the order kind that write a document or its money. Pure.
 *
 * @return string[]
 */
function ws_order_document_actions()
{
    return array('invoice', 'edocument', 'waybill', 'unbill', 'return_inv', 'label', 'paid', 'credit', 'refund');
}

/**
 * The actions of the order kind that move or record its money. Pure.
 *
 * @return string[]
 */
function ws_order_money_actions()
{
    return array('paid', 'credit', 'refund');
}

/**
 * The fields of those actions. Nobody has to give one: they are filled from
 * the order, and one that is given only has to agree with it. A part of the
 * payment an order waits for is given with its amount and its till
 * (change_order_part_paid.php).
 *
 * @return array name => field, as ws_change_types() has them
 */
function ws_order_money_fields()
{
    return array(
        'amount' => array('money', 0, lang('Amount'), ''),
        // The payment that is recorded: an order may wait for two, and
        // "receipt" is a part of the first, "receipt_rest" the one that ends it.
        'part'   => array('enum', array('payment', 'gift_card_short', 'receipt', 'receipt_rest'), lang('Payment'), ''),
        'cash_account_id' => array('int', array(1, 4294967295), lang('Till or bank account'), ''),
        'doc_date'        => array('date', 0, lang('Date'), ''),
        'payment_method'  => array('enum', array('cash', 'transfer', 'card', 'cheque', 'other'), lang('Payment Method'), ''),
        'currency'        => array('code', 3, lang('Currency'), ''),
        'exchange_rate'   => array('decimal', array(0, 999999999, 8, true), lang('Exchange Rate'), ''),
        'description'     => array('text', 255, lang('Description'), ''),
        'credit' => array('money', 0, lang('Store credit given'), ''),
        // What could be refunded when the change was made.
        'left'   => array('money', 0, lang('Refundable'), ''),
        // Whether the booking whose deposit the order is goes with it.
        'cancel_booking' => array('bool', 0, lang('Also cancel the booking'), ''),
    );
}

/**
 * The fields one of those actions takes. Pure but for lang().
 *
 * @param string $action
 * @return array name => field
 */
function ws_order_money_fields_of($action)
{
    $fields = array('paid' => array('amount', 'part', 'cash_account_id', 'doc_date', 'payment_method', 'currency', 'exchange_rate', 'description'), 'credit' => array('amount', 'credit'), 'refund' => array('amount', 'left', 'cancel_booking'));

    return array_intersect_key(ws_order_money_fields(), array_flip($fields[(string) $action]));
}

/**
 * Whether a change writes a document of an order. Pure.
 *
 * @param string $type
 * @param string $action
 * @return bool
 */
function ws_order_document_is($type, $action)
{
    return ((string) $type === 'order') && in_array((string) $action, ws_order_document_actions(), true);
}

/**
 * Whether a change writes, sends or e-mails a document that has no way back,
 * or money: an order's document, a return's return invoice, an invoice
 * issued, sent, e-mailed or paid (change_erp_invoice.php), or an account's
 * payment reminder (change_erp_reminder.php). Only a person's press applies one, and no other
 * change of its card is applied with it. Pure.
 *
 * @param string $type   a kind of ws_change_types()
 * @param string $action
 * @return bool
 */
function ws_change_document_is($type, $action)
{
    return ws_order_document_is($type, $action) || (((string) $type === 'return') && ((string) $action === 'return_inv'))
        || (((string) $type === 'erp_invoice') && in_array((string) $action, array('issue', 'edocument', 'email', 'payment'), true))
        || (((string) $type === 'erp_account') && ((string) $action === 'remind'));
}

/**
 * Whether an action writes at Paraşüt through the order screen's buttons.
 *
 * @param string $action
 * @return bool
 */
function ws_order_parasut_road($action)
{
    if (!in_array((string) $action, array('invoice', 'waybill'), true) || !defined('ENABLE_PARASUT') || !ENABLE_PARASUT) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

    return parasut_order_buttons_on() && !parasut_order_documents_in_erp();
}

/**
 * Who writes an action: the shipping label's service, the shop's own payment
 * record, Paraşüt through the order screen's buttons, or the ERP's documents
 * card.
 *
 * @param string $action one of ws_order_document_actions()
 * @return string label, money, parasut or erp
 */
function ws_order_document_road($action)
{
    if (in_array((string) $action, ws_order_money_actions(), true)) {
        return 'money';
    }

    return ((string) $action === 'label') ? 'label' : (ws_order_parasut_road($action) ? 'parasut' : 'erp');
}

/**
 * Why a person may not write the documents of orders, or ''. The shop's
 * right was asked for by the order kind.
 *
 * @param array $viewer
 * @param bool  $on whether the ERP is on and the orders know their invoice
 * @return string
 */
function ws_order_documents_right_refusal($viewer, $on)
{
    if (!$on) {
        return lang('The ERP module is off.');
    }

    if (empty($viewer['ecommerce']) || empty($viewer['erp'])) {
        return lang('An order\'s documents need the right to the ERP as well as the right to orders.');
    }

    return ws_change_erp_readonly_refusal($viewer, 'erp_account');
}

/**
 * ws_order_documents_right_refusal() on this site; '' for any other change.
 *
 * @param array  $viewer
 * @param string $type
 * @param string $action
 * @param array  $fields the items of a card: a part of a payment asks more
 * @return string
 */
function ws_order_documents_refused($viewer, $type, $action, $fields = array())
{
    if (((string) $type === 'order') && ws_order_document_is_receipt($action, $fields)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');

        return empty($viewer['ecommerce']) ? lang('You do not have access to orders.') : ws_order_part_paid_refused($viewer);
    }

    if (ws_order_document_is($type, $action) && (ws_order_document_road($action) !== 'erp')) {
        return empty($viewer['ecommerce']) ? lang('You do not have access to orders.') : '';
    }

    return (ws_order_document_is($type, $action) || (((string) $type === 'return') && ((string) $action === 'return_inv')))
        ? ws_order_documents_right_refusal($viewer, defined('ERP_ENABLED') && ERP_ENABLED && pg_schema_has('orders', 'erp_invoice_id'))
        : '';
}

/**
 * What a document action would do to an order as it stands. Pure but for the
 * texts of amounts.
 *
 * - why: what stands in the way, '' for nothing
 * - key: that refusal by name, when an earlier step of a chain may end it
 *   (ws_change_refusal_key()):
 *   already          the document is there; 'made' names it
 *   order_cancelled  the order has to be restored first
 *   order_open       the order has to be cancelled first
 *   no_invoice       the order has to be invoiced first
 *   waybill_turn     another address takes its delivery note first
 * - run: the step of erp_order_flow_run() that does it
 * - made: the document that is there already, or null
 *
 * @param string $action one of ws_order_document_actions()
 * @param array  $state  erp_order_flow_state()
 * @param array  $facts  ws_order_document_facts()
 * @param array  $values field => value
 * @return array why, key, run, made
 */
function ws_order_document_plan($action, $state, $facts, $values)
{
    $no = function ($why, $key = '') {
        return array('why' => ($why !== '') ? (string) $why : lang('This step is not available for the order any more; the screen has been refreshed.'), 'key' => $key, 'run' => '', 'made' => null);
    };
    $yes = function ($run) {
        return array('why' => '', 'key' => '', 'run' => $run, 'made' => null);
    };
    $there = function ($type, $row) {
        $number = trim((string) ($row['full_number'] ?? ''));

        return array('why' => lang(array('string' => 'The order has this document already: {var:1}.', 'vars' => (($number !== '') && ((string) ($row['status'] ?? '') !== 'draft')) ? $number : lang('Draft'))),
            'key' => 'already', 'run' => '', 'made' => array('type' => $type, 'id' => (int) $row['id']));
    };

    $invoice = $state['invoice'];
    $issued = is_array($invoice) && ((string) $invoice['status'] !== 'draft');
    $cancelled = ((string) $state['order']['status'] === 'cancelled');
    $step = function ($key) use ($state) {
        return ((array) ($state['steps'][$key] ?? array())) + array('state' => '', 'action' => '', 'reason' => '');
    };

    if ($action === 'invoice') {
        if (is_array($invoice)) {
            return $there('invoice', $invoice);
        }

        $now = $step('invoice');

        return ($now['action'] === 'invoice') ? $yes('invoice') : $no($now['reason'], $cancelled ? 'order_cancelled' : '');
    }

    if ($action === 'edocument') {
        $now = $step('edoc');

        // The card draws no such step, so there is no reason of its own.
        if (((string) $state['provider'] === '') && ($now['reason'] === '') && ($now['state'] === '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_advice.php');

            return $no(ws_order_no_provider_text());
        }

        if (!$issued) {
            return $no($now['reason'], (!is_array($invoice) && ((string) $state['provider'] !== '')) ? 'no_invoice' : '');
        }

        if (in_array($now['state'], array('done', 'waiting'), true)) {
            return $there('invoice', $invoice);
        }

        return in_array($now['action'], array('edoc_send', 'edoc_submit'), true) ? $yes($now['action']) : $no($now['reason']);
    }

    if ($action === 'waybill') {
        $now = $step('waybill');
        $read = $facts['waybills'];
        $address = (int) ($values['address_id'] ?? 0);

        if (($address > 0) && !in_array($address, $facts['addresses'], true)) {
            return $no(lang('That is not a shipping address of this order.'));
        }

        if (empty($read['several'])) {
            if (is_array($read['waybill'])) {
                return $there('waybill', $read['waybill']);
            }
        } else {
            $rows = array_column($read['rows'], null, 'ship_to_id');

            if (($address > 0) && !isset($rows[$address])) {
                return $no(lang('No goods of this order go to that address, so it takes no delivery note.'));
            }

            if (($address > 0) ? !in_array($address, $read['missing'], true) : !$read['missing']) {
                $row = ($address > 0) ? $rows[$address] : end($rows);
                $notes = (array) ($row['waybills'] ?? array());

                return $notes ? $there('waybill', end($notes)) : $no($now['reason']);
            }
        }

        list($run, $turn) = array_pad(explode(':', (string) $now['action'], 2), 2, '');

        if ($run !== 'waybill') {
            return $no($now['reason'], $cancelled ? 'order_cancelled' : '');
        }

        // Another address may be next, but this one waits for a proof.
        if (!empty($rows[$address]['held'])) {
            return $no(erp_waybill_units_held_text($rows[$address]['held']));
        }

        return (($address > 0) && ((int) $turn > 0) && ((int) $turn !== $address)) ? $no($now['reason'], 'waybill_turn') : $yes((string) $now['action']);
    }

    // The two that take a sale back, of the invoice that is or was there.
    $row = $facts['row'];

    if (!is_array($row) || ((string) $row['status'] === 'draft')) {
        return $no(lang('The order has no issued invoice to take back.'));
    }

    $now = $step('reverse');

    if ($action === 'unbill') {
        if ((string) $row['status'] === 'cancelled') {
            return $there('invoice', $row);
        }

        if ($facts['kept'] !== '') {
            return $no($facts['kept']);
        }

        if ($facts['cash'] !== '') {
            return $no($facts['cash']);
        }

        return $cancelled ? $yes('invoice_cancel') : $no(lang('Only the invoice of a cancelled order is cancelled. A sale that was refunded is taken back with a return invoice.'), 'order_open');
    }

    if ((string) $row['status'] === 'cancelled') {
        return $no(lang('The invoice was cancelled, so there is nothing to return.'));
    }

    if ($facts['returned']) {
        return $there('invoice', $facts['returned']);
    }

    if (erp_order_flow_return_offered($state)) {
        $why = erp_order_flow_return_refusal($state);

        return ($why === '') ? $yes('invoice_return') : $no($why);
    }

    // An official document is returned once it can no longer be cancelled;
    // paper may be with the customer, which the card of a cancelled order
    // leaves to the person.
    if (($facts['kept'] === '') && (!$cancelled || ((string) $state['provider'] !== '') || $facts['edoc'])) {
        return $no(lang('This invoice can still be cancelled, so it takes no return invoice: cancel the order and then its invoice.'));
    }

    return $cancelled ? $no($now['reason']) : $no(lang('Only a cancelled or a fully refunded order takes a return invoice from here.'), 'order_open');
}

/**
 * What ws_order_document_plan() asks beside the state of the documents card.
 *
 * - row: the order's invoice, a cancelled one too
 * - addresses, waybills: of a delivery note
 * - kept: why the invoice cannot be cancelled by anybody; cash: why not
 *   without the cash right; edoc: a provider holds it; returned: the last
 *   return invoice of one returned in full; share: the order's part of an
 *   invoice it shares with other orders, which measures it then
 *
 * @param string $action
 * @param array  $state  erp_order_flow_state()
 * @param array  $viewer
 * @return array
 */
function ws_order_document_facts($action, $state, $viewer)
{
    $order_id = (int) $state['order']['id'];
    $facts = array('row' => $state['invoice'], 'addresses' => array(), 'waybills' => array(), 'kept' => '', 'cash' => '', 'edoc' => false, 'returned' => null, 'share' => null);

    if ($action === 'waybill') {
        $facts['addresses'] = array_map('intval', array_column(ws_order_ship_addresses($order_id), 'id'));
        $facts['waybills'] = erp_waybill_addresses_read($order_id);
    }

    if (!in_array($action, array('unbill', 'return_inv'), true)) {
        return $facts;
    }

    $row = $facts['row'] = erp_order_flow_invoice_row($state['order']);

    if (!is_array($row) || in_array((string) $row['status'], array('draft', 'cancelled'), true)) {
        return $facts;
    }

    $returns = erp_invoice_returns((int) $row['id']);
    $share = $facts['share'] = erp_invoice_order_share($row, $order_id);

    if ($share !== null) {
        $returns = erp_order_flow_own_returns($returns, $order_id);
    }

    $total = ($share !== null) ? $share['total'] : (int) $row['grand_total'];
    $back = ($share !== null) ? $share['returned'] : erp_invoice_returned_total((int) $row['id']);
    $answer = erp_edoc_invoice_cancellable($row);
    $facts['edoc'] = (trim((string) ($row['edoc_external_id'] ?? '')) !== '');

    if (erp_order_flow_returned_in_full($total, $back, count($returns))) {
        $facts['returned'] = end($returns);
    }

    if ($share !== null) {
        $facts['kept'] = erp_order_flow_shared_kept($row, $order_id, $share);
    } elseif ($returns) {
        $facts['kept'] = lang('Return invoices were written against it, so it is not cancelled any more. A return invoice takes back the rest.');
    } elseif (erp_lock_refusal((string) $row['issue_date']) !== '') {
        $facts['kept'] = erp_lock_refusal((string) $row['issue_date']) . ' ' . lang('A return invoice takes it back.');
    } elseif (empty($answer['ok'])) {
        $facts['kept'] = ((string) $answer['reason'] !== '') ? (string) $answer['reason'] : lang('An e-Invoice handed to the tax office cannot be cancelled, only a return invoice takes it back.');
    }

    // The asker's own right: a proposal may be made where nobody is signed in.
    $facts['cash'] = erp_order_flow_cancel_refusal(erp_invoice_receipt_count((int) $row['id']), !empty($viewer['erp_cash']));

    return $facts;
}

/**
 * ws_order_document_plan() of an order as it is now, with the state it was
 * read from. Asked only after ws_order_documents_refused().
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $order_id
 * @param array  $values
 * @return array why, key, run, made, state, facts
 */
function ws_order_document_read($viewer, $action, $order_id, $values)
{
    $road = ws_order_document_road($action);

    if ($road === 'label') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');

        return ws_order_label_read((int) $order_id, $values);
    }

    if ($road === 'money') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');

        return ws_order_money_read($action, (int) $order_id, $values, $viewer);
    }

    if ($road === 'parasut') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_parasut.php');

        return ws_order_parasut_read($action, (int) $order_id, $values);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow_returns.php');
    $state = erp_order_flow_state((int) $order_id);

    if ($state === null) {
        return array('why' => lang('Order not found.'), 'key' => '', 'run' => '', 'made' => null, 'state' => null, 'facts' => array());
    }

    $facts = ws_order_document_facts($action, $state, $viewer);

    return ws_order_document_plan($action, $state, $facts, $values) + array('state' => $state, 'facts' => $facts);
}

/**
 * Why a document action is refused, or ''. For ws_change_check().
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @return string
 */
function ws_order_documents_check($viewer, $action, $record, $values)
{
    $refused = ws_order_documents_refused($viewer, 'order', $action);

    return (($refused !== '') || !is_array($record)) ? $refused : ws_order_document_read($viewer, $action, (int) $record['id'], $values)['why'];
}

/**
 * The refusal of a document action by its key, for ws_change_refusal_key().
 *
 * @param array  $viewer
 * @param string $action
 * @param array  $record
 * @param array  $values
 * @return string
 */
function ws_order_documents_refusal_key($viewer, $action, $record, $values)
{
    return (ws_order_documents_refused($viewer, 'order', $action) === '') ? ws_order_document_read($viewer, $action, (int) $record['id'], $values)['key'] : '';
}

/**
 * The document an action would write, when the order has it already.
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $order_id
 * @param array  $values
 * @return array|null type, id
 */
function ws_order_documents_already($viewer, $action, $order_id, $values)
{
    return (ws_order_documents_refused($viewer, 'order', $action) === '') ? ws_order_document_read($viewer, $action, $order_id, $values)['made'] : null;
}

/**
 * The address the next delivery note of an order goes to, named on the card
 * when the order has several and none was given. A label's is named only when
 * it is the order's one address: which of several is the person's to say. An
 * order's money keeps its amount.
 *
 * @param string  $action
 * @param array   $record
 * @param array[] $list field rows: name, from, to
 * @param array   $viewer who it is for, asked for a refund alone
 * @return array[]
 */
function ws_order_documents_fill($action, $record, $list, $viewer = array())
{
    $road = ws_order_document_road($action);

    if ($road === 'money') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');

        return ws_order_money_fill($action, $record, $list, $viewer);
    }

    if ($road !== 'erp') {
        return ($road === 'label') ? ws_order_ship_fill($record, $list) : $list;
    }

    if (in_array('address_id', array_column($list, 'name'), true) || !defined('ERP_ENABLED') || !ERP_ENABLED) {
        return $list;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybill_addresses.php');
    $read = erp_waybill_addresses_read((int) $record['id']);

    if ($read['several'] && $read['missing']) {
        $list[] = array('name' => 'address_id', 'from' => null, 'to' => (int) $read['missing'][0]);
    }

    return $list;
}

/**
 * What a person has to know before the press: which document, of how much,
 * and whether there is a way back.
 *
 * @param array  $viewer
 * @param string $action
 * @param int    $order_id
 * @param array  $values
 * @return string '' for a reader without the ERP's right
 */
function ws_order_documents_warning($viewer, $action, $order_id, $values)
{
    if (ws_order_documents_refused($viewer, 'order', $action) !== '') {
        return '';
    }

    $read = ws_order_document_read($viewer, $action, $order_id, $values);

    if ($read['state'] === null) {
        return '';
    }

    $road = ws_order_document_road($action);

    if ($road === 'label') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');

        return ws_order_label_warning($read);
    }

    if ($road === 'money') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');

        return ws_order_money_warning($action, $read, $viewer, $values);
    }

    if ($road === 'parasut') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_parasut.php');

        return ws_order_parasut_warning($action, $read);
    }

    // Of a shared invoice only this order's lines go back.
    $way = (($action === 'return_inv') && !empty($read['facts']['share']))
        ? lang('There is no way back: a return invoice is issued today for what is left of this order on the invoice, and it keeps its number. The lines of the other orders stay.')
        : ws_order_document_way_back($action);

    return trim(ws_order_document_named($action, $read) . ' ' . $way);
}

/**
 * The invoice an action is about and what is left on it, or what one about
 * to be issued would lack of the shop; or ''.
 *
 * @param string $action
 * @param array  $read   ws_order_document_read()
 * @return string
 */
function ws_order_document_named($action, $read)
{
    $row = $read['facts']['row'] ?? null;

    // What the invoice would lack of the shop cannot be added afterwards.
    if (($action === 'invoice') && ($read['run'] !== '')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_advice.php');

        return ws_order_seller_gap($read['state']);
    }

    if (!in_array($action, array('edocument', 'unbill', 'return_inv'), true) || !is_array($row) || ((string) $row['status'] === 'draft')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $share = ($action === 'return_inv') ? ($read['facts']['share'] ?? null) : null;
    $left = ($share !== null) ? ($share['total'] - $share['returned']) : ((int) $row['grand_total'] - (($action === 'return_inv') ? erp_invoice_returned_total((int) $row['id']) : 0));
    $text = lang(array('string' => 'Invoice {var:1}, {var:2}.', 'vars' => array((string) $row['full_number'], ws_erp_money_out($left, (string) $row['currency']))));

    // Paper that reached the customer, or a draft to delete at the provider.
    return (($action === 'unbill') && ($read['run'] !== '')) ? trim($text . ' ' . (string) ($read['state']['steps']['reverse']['reason'] ?? '')) : $text;
}

/**
 * What is true about taking a document back. Pure.
 *
 * @param string $action
 * @return string
 */
function ws_order_document_way_back($action)
{
    $words = array(
        'invoice'    => lang('There is no way back: an issued invoice keeps its number and is never deleted. It is taken back with a cancellation or a return invoice.'),
        'edocument'  => lang('There is no way back: an e-Invoice handed to the tax office cannot be cancelled, only a return invoice takes it back. Sending ends later, so the result says that it was sent and is waiting.'),
        'waybill'    => lang('A paper delivery note is issued; no e-Delivery Note is sent. It keeps its number and is never deleted, only cancelled on its own screen.'),
        'unbill'     => lang('There is no way back: the invoice keeps its number and stays in the register as cancelled.'),
        'return_inv' => lang('There is no way back: a return invoice is issued today for everything still left on the invoice, and it keeps its number.'),
        'label'      => lang('The label is not undone from this card.'),
        'paid'       => lang('This records the payment and moves no money. It is not undone from this card: the order\'s own screen can take it back.'),
        'part_paid'  => lang('It is taken back on the receipt\'s own screen, with Cancel the Receipt.'),
        'rest_paid'  => lang('It is taken back on the receipt\'s own screen, with Cancel the Receipt, and the order waits for its payment again.'),
        'credit'     => lang('There is no way back from here.'),
        'refund'     => lang('There is no way back: money that was sent is not called back.'),
    );

    return $words[$action] ?? '';
}

/**
 * Writes the document, through the step the order screen's card runs.
 *
 * @param array  $viewer
 * @param string $action
 * @param array  $record
 * @param array  $values
 * @return array ok, error, id, made (type, id), told (sentences for who reads
 *               the change, which name the document), kinds (change_said.php)
 */
function ws_order_documents_write($viewer, $action, $record, $values)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'id' => 0);
    };

    $refused = ws_order_documents_refused($viewer, 'order', $action);

    if ($refused !== '') {
        return $fail($refused);
    }

    $read = ws_order_document_read($viewer, $action, (int) $record['id'], $values);

    if ($read['why'] !== '') {
        return $fail($read['why']);
    }

    $road = ws_order_document_road($action);

    if ($road === 'label') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_label.php');
        $done = ws_order_label_write($viewer, $read);
    } elseif ($road === 'money') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
        $done = ws_order_money_write($viewer, $action, (int) $record['id'], $values, (array) ($record['seen'] ?? array()));
    } elseif ($road === 'parasut') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_parasut.php');
        $done = ws_order_parasut_write($action, (int) $record['id']);
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');
        $done = erp_order_flow_run((int) $record['id'], $read['run'], (int) $viewer['id']);
        // They name the order's invoice or its delivery note.
        $done += ws_change_said_told(array(array(array('order' => (int) $record['id'], 'invoice' => 0), (array) $done['messages'])));
    }

    if ($road !== 'erp') {
        $done += array('success' => $done['ok'], 'messages' => $done['told'] ?? array());
    }

    if (!$done['success']) {
        return $fail($done['error']);
    }

    if ($road === 'money') {
        $word = ws_order_document_word($action, array(array('name' => 'part', 'to' => $values['part'] ?? '')));
        ws_change_log(lang(array('string' => 'Order ({var:1}) was changed in the Workspace, on Claude\'s proposal: {var:2}.', 'vars' => array($record['order_number'], ws_order_document_labels()[$word]))));

        return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'told' => $done['messages'], 'kinds' => $done['kinds']) + (isset($done['made']) ? array('made' => $done['made']) : array());
    }

    ws_change_log(lang(array('string' => 'A document of order ({var:1}) was written in the Workspace, on Claude\'s proposal: {var:2}.', 'vars' => array($record['order_number'], ws_order_document_labels()[$action]))));

    return array('ok' => true, 'error' => '', 'id' => (int) $record['id'], 'made' => $done['made'], 'told' => array_values(array_map('strval', $done['messages'])), 'kinds' => $done['kinds']);
}

/**
 * The name an action has in the words below: "paid" that writes a receipt has
 * its own, for a part of the payment and for the one that ends the wait. Pure.
 *
 * @param string  $action
 * @param array[] $fields the items of the change
 * @return string
 */
function ws_order_document_word($action, $fields)
{
    $words = array('receipt' => 'part_paid', 'receipt_rest' => 'rest_paid');

    return ((string) $action === 'paid') ? ($words[(string) (array_column((array) $fields, 'to', 'name')['part'] ?? '')] ?? 'paid') : (string) $action;
}

/**
 * Whether a change of an order writes a receipt on its invoice. Pure.
 *
 * @param string  $action
 * @param array[] $fields the items of the change
 * @return bool
 */
function ws_order_document_is_receipt($action, $fields)
{
    return in_array(ws_order_document_word($action, $fields), array('part_paid', 'rest_paid'), true);
}

/**
 * The actions in words, as a card heads them. Pure.
 *
 * @return array action => text
 */
function ws_order_document_labels()
{
    return array(
        'invoice'    => lang('Issue the Invoice'),
        'edocument'  => lang('Send the e-document'),
        'waybill'    => lang('Issue the Delivery Note'),
        'unbill'     => lang('Cancel the invoice'),
        'return_inv' => lang('Issue the return invoice'),
        'label'      => lang('Create the shipping label'),
        'paid'       => lang('Mark as paid'),
        'part_paid'  => lang('Record a part payment'),
        'rest_paid'  => lang('Record the payment as a receipt'),
        'credit'     => lang('Refund as store credit'),
        'refund'     => lang('Refund'),
    );
}

/**
 * What an applied step did, for the line of a chain. Pure.
 *
 * @return array action => text
 */
function ws_order_document_done_words()
{
    return array(
        'invoice'    => lang('issued'),
        'edocument'  => lang('sent to the provider, waiting'),
        'waybill'    => lang('issued'),
        'unbill'     => lang('cancelled'),
        'return_inv' => lang('issued'),
        'label'      => lang('label created'),
        'paid'       => lang('marked as paid'),
        'part_paid'  => lang('part payment recorded'),
        'rest_paid'  => lang('payment recorded as a receipt, marked as paid'),
        'credit'     => lang('refunded as store credit'),
        'refund'     => lang('refunded'),
    );
}

/**
 * The sentence the decision posts: {var:1} is the order's tag, {var:2} the
 * document's, which shows its number only to who may open the ERP. Pure.
 *
 * @param string $action
 * @return string for lang()
 */
function ws_order_document_sentence($action)
{
    $sentences = array(
        'invoice'    => '{var:1} was invoiced on Claude\'s proposal: {var:2}',
        'edocument'  => 'The e-document of {var:1} was sent to the provider on Claude\'s proposal and waits there: {var:2}',
        'waybill'    => 'A delivery note was issued for {var:1} on Claude\'s proposal: {var:2}',
        'unbill'     => 'The invoice of {var:1} was cancelled on Claude\'s proposal: {var:2}',
        'return_inv' => 'A return invoice was issued for {var:1} on Claude\'s proposal: {var:2}',
        'label'      => 'A shipping label was created for {var:1} on Claude\'s proposal: {var:2}',
        'paid'       => '{var:1} was marked as paid on Claude\'s proposal.',
        'part_paid'  => 'A part of the payment of {var:1} was recorded on Claude\'s proposal: {var:2}',
        'rest_paid'  => 'The payment of {var:1} was recorded as a receipt on Claude\'s proposal, and the order is paid: {var:2}',
        'credit'     => 'The refund of {var:1} was given as store credit on Claude\'s proposal.',
        'refund'     => 'Money of {var:1} was refunded on Claude\'s proposal.',
    );

    // Paraşüt's record is no record here, so nothing but the order is named.
    if (ws_order_document_road($action) === 'parasut') {
        return ($action === 'invoice') ? '{var:1} was invoiced in Paraşüt on Claude\'s proposal.' : 'A delivery note of {var:1} was created in Paraşüt on Claude\'s proposal.';
    }

    return $sentences[$action];
}

/**
 * The change a step of the documents card is proposed as, '' for one that is
 * not: asking after a sent document, the mark of an order invoiced elsewhere.
 * Pure.
 *
 * @param string $step a key of erp_order_flow_state()'s steps
 * @param string $run  its action
 * @param bool   $returns erp_order_flow_return_offered()
 * @return string
 */
function ws_order_document_action_of($step, $run, $returns)
{
    $actions = array('invoice' => 'invoice', 'edoc_send' => 'edocument', 'edoc_submit' => 'edocument', 'invoice_cancel' => 'unbill');

    if (($step === 'reverse') && ($run === '') && $returns) {
        return 'return_inv';
    }

    return (strpos((string) $run, 'waybill') === 0) ? 'waybill' : ($actions[(string) $run] ?? '');
}
