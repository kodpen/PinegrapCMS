<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a sales invoice as a kind of change (ws_change_types(),
 * changes.php): a draft from words, then the draft issued, its e-document
 * sent and the invoice e-mailed. Each does what the button of the invoice's
 * own screen does, through the same function.
 *
 * A draft is laid out by the sales quote's helpers (ws_change_erp_quote_*()),
 * whose form is the invoice's too. Issuing, sending and e-mailing have no way
 * back, so only a person applies them (ws_change_document_is()). So is
 * money received recorded, whose own code is change_erp_payment.php. What an
 * invoice or its account gets beside these, a reminder, goes the same way: an
 * action of this kind with a file of its own, asked for from the branches
 * here. ws_erp_invoice_read() is where an action says why it cannot be done
 * now.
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
 * The ERP's functions, loaded where the module is on and brought up to date.
 *
 * @return bool
 */
function ws_erp_invoice_load()
{
    if (!ws_change_erp_quote_load()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    return true;
}

/**
 * The invoice's values under the names the sales quote's helpers read: its
 * due date is what the quote is valid until. Pure.
 *
 * @param array $values
 * @return array
 */
function ws_erp_invoice_as_quote($values)
{
    $values['valid_until'] = (string) ($values['due_date'] ?? '');
    unset($values['due_date']);

    return $values;
}

/**
 * The amounts of an invoice from its lines, as erp_invoice_draft_save() and
 * erp_invoice_issue() work them out, in the currency's smallest unit.
 *
 * @param array[] $lines
 * @param string  $currency
 * @return array erp_manual_lines_build()
 */
function ws_erp_invoice_built($lines, $currency)
{
    return erp_manual_lines_build($lines, pg_currency_minor_step((string) $currency), 'sales');
}

/**
 * Why a draft cannot be written, or ''.
 *
 * @param array $values field => value, as proposed
 * @return string
 */
function ws_erp_invoice_draft_refusal($values)
{
    if (!ws_erp_invoice_load()) {
        return lang('The ERP module is off.');
    }

    $data = ws_change_erp_quote_data(ws_erp_invoice_as_quote($values), 0);
    $account = erp_account($data['account_id']);

    if (is_array($account) && ((string) $account['status'] !== 'active')) {
        return lang('That account is passive. Make it active before invoicing it.');
    }

    if (is_array($account) && ((string) $account['kind'] === 'supplier')) {
        return lang('A sales invoice is written to a customer\'s current account; this one is a supplier\'s.');
    }

    if (($data['due_date'] !== '') && ($data['due_date'] < $data['issue_date'])) {
        return lang('The invoice cannot fall due before its date.');
    }

    $refusal = ws_change_erp_quote_refusal(ws_erp_invoice_as_quote($values));

    return ($refusal !== '') ? $refusal : (string) ws_erp_invoice_built(erp_on_behalf_fill_lines($data['lines']), $data['currency'])['error'];
}

/**
 * Why a draft cannot be issued, or '': what erp_invoice_issue() refuses, in
 * its order, asked before a number is taken. A line at 0 is asked about on
 * the invoice's screen, so such a draft is issued there.
 *
 * @param array $invoice the erp_invoices row, a draft
 * @param array $built   ws_erp_invoice_built() of its lines
 * @return string
 */
function ws_erp_invoice_issue_refusal($invoice, $built)
{
    $account = erp_account((int) $invoice['account_id']);

    if (!is_array($account)) {
        return lang('Choose an account.');
    }

    if ((string) $account['status'] !== 'active') {
        return lang('That account is passive. Make it active before invoicing it.');
    }

    $waybills = erp_waybills_for_invoice((int) $invoice['id']);

    foreach (array(
        erp_waybill_account_refusal($waybills, (int) $invoice['account_id']),
        erp_invoice_waybill_direction_refusal($waybills, 'sales'),
        erp_invoice_source_direction_check($invoice, 'sales'),
        erp_invoice_due_before_issue((string) $invoice['issue_date'], (string) $invoice['due_date']) ? lang('The invoice cannot fall due before its date.') : '',
    ) as $refusal) {
        if ($refusal !== '') {
            return $refusal;
        }
    }

    $missing = erp_edoc_invoice_party_missing(erp_invoice_issue_party_row($invoice));

    if (!empty($missing['fields'])) {
        return lang(array(
            'string' => '{var:1} will not take an invoice until these are on the account card: {var:2}. Fill the card in and issue it again — no number has been used.',
            'vars'   => array($missing['label'], implode(', ', $missing['fields'])),
        ));
    }

    if (($built['error'] !== '') || empty($built['lines'])) {
        return ($built['error'] !== '') ? $built['error'] : lang('Enter at least one line.');
    }

    if (((int) ($built['totals']['tax2_total'] ?? 0) > 0) && (erp_edoc_active() !== '')) {
        return lang(array('string' => 'The {var:1} on the lines cannot go on an e-document. Take it off, or switch the e-document provider off first.', 'vars' => erp_tax2_name()));
    }

    if (($refusal = erp_lock_refusal((string) $invoice['issue_date'])) !== '') {
        return $refusal;
    }

    if (in_array(erp_invoice_series('sales'), array('', ERP_DRAFT_SERIES), true)) {
        return lang('No invoice series is set.');
    }

    $base = erp_base_currency();
    $currency = strtoupper(trim((string) $invoice['currency']));
    $rate = ($currency === $base) ? 1.0 : (float) $invoice['exchange_rate'];

    if (!erp_fx_currency_allowed($currency)) {
        return lang('That currency is not enabled for the ERP.');
    }

    if ($rate <= 0) {
        $recorded = erp_fx_rate_for($currency, (string) $invoice['issue_date']);

        if (!is_array($recorded)) {
            return lang(array(
                'string' => 'No exchange rate is recorded for {var:1} on {var:2}. Run Update Exchange Rates or enter the rate.',
                'vars'   => array($currency, prepare_form_data_for_output((string) $invoice['issue_date'], 'date')),
            ));
        }

        $rate = (float) $recorded['rate'];
    }

    if (erp_zero_price_refusal($built['lines'], $currency, 'sales') !== '') {
        return lang('A line of this invoice has a price of 0, which the invoice\'s own screen asks about: issue it there.');
    }

    $total = (int) $built['totals']['grand_total'];

    return erp_credit_refusal($account, erp_credit_adding($invoice, $total, ($currency === $base) ? $total : (int) erp_home_value($total, $rate)));
}

/**
 * Why the e-document of an invoice cannot be sent, or '': the gates of the
 * invoice's screen. A document that waits at the provider as a draft is
 * handed over instead.
 *
 * @param array $invoice the erp_invoices row, issued
 * @return string
 */
function ws_erp_invoice_edocument_refusal($invoice)
{
    if ((string) $invoice['edoc_status'] === 'created') {
        return erp_edoc_supports('submit_invoice', (string) $invoice['edoc_provider']) ? erp_edoc_invoice_submit_refusal($invoice)
            : lang('The document waits as a draft at the provider, which hands it over on its own screen.');
    }

    $gate = erp_edoc_invoice_can_send($invoice);

    if (!$gate['ok']) {
        return (string) $gate['reason'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_notice_texts.php');

    // A second send could write a second document.
    if (erp_edoc_invoice_send_stalled($invoice) || (erp_edoc_supports('send_lost', $gate['provider']) && !empty(erp_edoc_call('send_lost', array($invoice), $gate['provider'])['lost']))) {
        return lang('The last send of this invoice ended without an answer, so the document may already be at the e-document provider. Look there first; when it is not there, send it on the invoice\'s own screen.');
    }

    $party = erp_edoc_invoice_party_missing($invoice);
    $document = erp_edoc_invoice_document_missing($invoice);
    $fields = array_merge((array) $party['fields'], (array) $document['fields']);

    return empty($fields) ? '' : lang(array('string' => '{var:1} will not take the document until these are filled in: {var:2}.',
        'vars' => array((string) erp_edoc_info($gate['provider'])['label'], erp_edoc_fix_summary($fields))));
}

/**
 * The last e-mail of an invoice that went out or waits to, or null.
 *
 * @param int    $id
 * @param string $mode auto, or '' for any
 * @return array|null the erp_document_mails row with created_by_name
 */
function ws_erp_invoice_mailed($id, $mode = '')
{
    foreach (erp_mail_history('invoice', (int) $id) as $mail) {
        if (((string) $mail['status'] !== 'failed') && (($mode === '') || ((string) $mail['mode'] === $mode))) {
            return $mail;
        }
    }

    return null;
}

/**
 * What an action would do to an invoice as it stands now.
 *
 * - why: what stands in the way, '' for nothing
 * - key: that refusal by name, for a later step of a chain
 *   (ws_change_refusal_key()): not_issued, which issuing the draft ends;
 *   already, when there is nothing left to do
 *
 * @param string $action issue, edocument, email, payment
 * @param int    $id
 * @param bool   $names  why may name an order (ws_erp_payment_order_refusal())
 * @return array why, key, invoice (the row or null), lines (its rows, of a draft)
 */
function ws_erp_invoice_read($action, $id, $names = false)
{
    $out = array('why' => '', 'key' => '', 'invoice' => null, 'lines' => array());

    if (!ws_erp_invoice_load()) {
        return array('why' => lang('The ERP module is off.')) + $out;
    }

    $invoice = db_item("SELECT * FROM erp_invoices WHERE id = '" . (int) $id . "' LIMIT 1");

    if (!is_array($invoice)) {
        return array('why' => lang('The invoice could not be found.')) + $out;
    }

    $out['invoice'] = $invoice;
    $draft = ((string) $invoice['status'] === 'draft');

    if (((string) $invoice['direction'] !== 'sales') || ((string) $invoice['doc_type'] === 'return')) {
        return array('why' => ($action === 'payment') ? lang('Only money received for a sales invoice is recorded from here; any other money has its own screen.')
            : lang('Only a sales invoice is issued, sent or e-mailed from here; the others have their own screens.')) + $out;
    }

    if ($action === 'issue') {
        if (!$draft) {
            return array('why' => lang('Only a draft can be issued.'), 'key' => ((string) $invoice['status'] === 'cancelled') ? '' : 'already') + $out;
        }

        $out['lines'] = (array) db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = '" . (int) $id . "' ORDER BY line_no ASC, id ASC");
        $out['built'] = ws_erp_invoice_built($out['lines'], (string) $invoice['currency']);

        return array('why' => ws_erp_invoice_issue_refusal($invoice, $out['built'])) + $out;
    }

    $never = ws_erp_invoice_never($action);

    if ($never !== '') {
        return array('why' => $never) + $out;
    }

    // Asked of a draft too: issuing it first would not end this refusal.
    if ($action === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $why = ws_erp_payment_order_refusal($invoice, $names);

        if ($why !== '') {
            return array('why' => $why) + $out;
        }
    }

    if ($draft) {
        return array('why' => lang('A draft is not a document yet; issue it first.'), 'key' => 'not_issued') + $out;
    }

    if ($action === 'payment') {
        return array('why' => ws_erp_payment_invoice_refusal($invoice)) + $out;
    }

    if ($action === 'edocument') {
        $gone = in_array((string) $invoice['edoc_status'], array('queued', 'sending', 'sent', 'accepted'), true) && !erp_edoc_invoice_send_stalled($invoice);

        return array('why' => ws_erp_invoice_edocument_refusal($invoice), 'key' => $gone ? 'already' : '') + $out;
    }

    $mail = erp_mail_invoice((int) $id);
    $why = erp_mail_invoice_refusal($mail);
    $to = erp_mail_invoice_recipient($mail);
    $why = ($why !== '') ? $why : (string) erp_mail_addresses($to)['error'];

    // The stored address is not repeated: others may read this answer.
    if (($why !== '') && ($to !== '') && (erp_mail_invoice_refusal($mail) === '')) {
        $why = lang('The e-mail address on the invoice\'s current account cannot be used; correct it on the account first.');
    }

    // The site mailed it by itself: the customer is not mailed twice.
    if (($why === '') && ws_erp_invoice_mailed($id, 'auto')) {
        return array('why' => lang('The customer was e-mailed this invoice by itself as it was issued. To send it again, use the invoice\'s own screen.'), 'key' => 'already') + $out;
    }

    return array('why' => $why) + $out;
}

/**
 * Why an action can never be done on this site as it is set, or '': asked of
 * an invoice that is not written yet too.
 *
 * @param string $action
 * @return string
 */
function ws_erp_invoice_never($action)
{
    if (!ws_erp_invoice_load()) {
        return lang('The ERP module is off.');
    }

    $provider = erp_edoc_active();

    if (($action === 'edocument') && ($provider === '')) {
        return lang('No e-document provider is selected on the E-Invoice card of the accounting settings.');
    }

    if (($action === 'edocument') && !erp_edoc_supports('send_invoice', $provider)) {
        return lang(array('string' => 'The {var:1} driver does not send invoices yet.', 'vars' => erp_edoc_info($provider)['label']));
    }

    if (($action === 'email') && !erp_mail_ready()) {
        return lang('Sending invoices by e-mail comes with the software update; run the update to use it.');
    }

    return (($action === 'email') && (erp_reconciliation_sender() === '')) ? lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.') : '';
}

/**
 * ws_change_check() of the kind: asked when a change is proposed and again
 * when it is applied.
 *
 * @param string     $action
 * @param array|null $record
 * @param array      $values
 * @param array      $viewer whom it is told to; an order is named only where
 *                           names_order says who reads the answer allows it
 * @return string
 */
function ws_erp_invoice_check($action, $record, $values, $viewer = array())
{
    if ($action === 'create') {
        return ws_erp_invoice_draft_refusal($values);
    }

    // The customer reads it: a tag would be mailed as it is written.
    foreach (array('subject', 'message') as $name) {
        if (($action === 'email') && preg_match('/<[@#][a-z][a-z_]{1,40}:[0-9]{1,10}>/', (string) ($values[$name] ?? ''))) {
            return lang('The customer reads this text: write it without tags of people or records.');
        }
    }

    $read = ws_erp_invoice_read($action, (int) ($record['id'] ?? 0), !empty($viewer['names_order']) && !empty($viewer['ecommerce']));

    if (($action === 'payment') && is_array($read['invoice'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

        return ws_erp_payment_check(array('invoice' => $read['invoice'] + array('chain_paid' => $record['chain_paid'] ?? 0)) + $read, $values)['why'];
    }

    return $read['why'];
}

/**
 * What a proposal keeps beside the values it was given: a draft is laid out
 * as its save will read it, issuing keeps the amount and what the draft
 * held, an e-mail its address and the last one before it, a payment the open
 * amount, so that a press after any of them changed is refused
 * (ws_erp_invoice_moved()).
 *
 * @param string     $action
 * @param array|null $record
 * @param array[]    $list name, from, to
 * @return array[]
 */
function ws_erp_invoice_fill($action, $record, $list)
{
    if (!ws_erp_invoice_load()) {
        return $list;
    }

    if ($action === 'create') {
        return ws_change_erp_quote_fill($list);
    }

    $id = (int) ($record['id'] ?? 0);

    if ($action === 'issue') {
        $read = ws_erp_invoice_read('issue', $id);

        return empty($read['built']['totals']) ? $list : array(array('name' => 'total', 'from' => null, 'to' => (int) $read['built']['totals']['grand_total'],
            'seen' => array('draft' => erp_invoice_draft_digest($read['invoice'], $read['lines']))));
    }

    if ($action === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $read = ws_erp_invoice_read('payment', $id);

        return (($read['why'] === '') || ($read['key'] === 'not_issued')) ? ws_erp_payment_fill($read['invoice'] + array('chain_paid' => $record['chain_paid'] ?? 0), $list) : $list;
    }

    $mail = ($action === 'email') ? erp_mail_invoice($id) : null;

    if (is_array($mail)) {
        array_unshift($list, array('name' => 'to', 'from' => null, 'to' => erp_mail_invoice_recipient($mail),
            'seen' => array('mail' => (int) (ws_erp_invoice_mailed($id)['id'] ?? 0))));
    }

    return $list;
}

/**
 * Why a change proposed earlier no longer goes on, or '': the card showed
 * another draft, another address, or somebody e-mailed the invoice since.
 *
 * @param string  $action
 * @param array   $record
 * @param array[] $fields the proposal's items
 * @return string
 */
function ws_erp_invoice_moved($action, $record, $fields)
{
    $was = array_column($fields, null, 'name');

    if ($action === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $read = ws_erp_invoice_read('payment', (int) $record['id']);

        return ($read['why'] !== '') ? $read['why']
            : ws_erp_payment_moved((array) ($was['amount']['seen'] ?? array()), ws_erp_payment_seen($read['invoice']), (string) $read['invoice']['currency']);
    }

    $now = array_column(ws_erp_invoice_fill($action, $record, array()), null, 'name');

    if ($action === 'issue') {
        $read = ws_erp_invoice_read('issue', (int) $record['id']);

        if ($read['key'] === 'already') {
            return $read['why'];
        }

        return (($now['total']['seen']['draft'] ?? '') === ($was['total']['seen']['draft'] ?? null)) && ($now['total']['to'] === $was['total']['to'])
            ? '' : lang('The draft changed after this was proposed, so it was not issued. Read its amount again before you issue it.');
    }

    if ($action !== 'email') {
        return '';
    }

    if (($now['to']['to'] ?? '') !== ($was['to']['to'] ?? null)) {
        return lang('The account\'s e-mail address changed after this was proposed, so the invoice was not sent.');
    }

    return (($now['to']['seen']['mail'] ?? 0) === ($was['to']['seen']['mail'] ?? null)) ? ''
        : lang('The invoice was e-mailed after this was proposed, so it was not sent again.');
}

/**
 * The items of a chain's step that was stopped because its invoice changed,
 * laid on the invoice as it is now: the amount a draft is issued at, the
 * open amount a payment is measured against, or the address it is mailed to.
 * What the person gave stays, the rate of the card too. An invoice mailed
 * meanwhile stays stopped: the mail the card knew is kept.
 *
 * @param string  $action
 * @param array   $record
 * @param array[] $fields the step's items as they were
 * @return array fields, error (why it cannot be done on the invoice any more)
 */
function ws_erp_invoice_relaid($action, $record, $fields)
{
    if ($action === 'issue') {
        return array('fields' => ws_erp_invoice_fill('issue', $record, $fields), 'error' => '');
    }

    if ($action === 'email') {
        $to = array_column(ws_erp_invoice_fill('email', $record, array()), null, 'name')['to'] ?? null;

        foreach ($fields as $index => $item) {
            if (($item['name'] === 'to') && $to && ((string) $to['to'] !== '')) {
                $fields[$index]['to'] = $to['to'];
            }
        }

        return array('fields' => $fields, 'error' => '');
    }

    $rate = array_column($fields, null, 'name')['exchange_rate'] ?? null;
    $laid = ws_erp_invoice_fill('payment', $record, $fields);

    foreach ($laid as $index => $item) {
        if (($item['name'] === 'exchange_rate') && $rate) {
            $laid[$index] = $rate;
        }
    }

    return array('fields' => $laid, 'error' => ws_erp_invoice_check('payment', $record, array_column($fields, 'to', 'name')));
}

/**
 * ws_erp_invoice_moved() of a step on the invoice an earlier step of its
 * chain wrote: a draft to issue against what that step wrote, or what the
 * card showed since; a payment against the open amount of the card.
 *
 * @param array $step   ws_ai_changes, as the card showed it
 * @param array $wrote  the record the earlier step made (type, id, seen)
 * @param array[] $list the step's items as they are read now
 * @return string
 */
function ws_erp_invoice_step_moved($step, $wrote, $list)
{
    if ((string) $step['action'] === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $was = array_column((array) json_decode((string) $step['fields'], true), 'seen', 'name')['amount'] ?? array();
        $now = array_column($list, 'seen', 'name')['amount'] ?? array();

        return ws_erp_payment_moved((array) $was, (array) $now, (string) (array_column($list, 'to', 'name')['currency'] ?? ''));
    }

    if ((string) $step['action'] !== 'issue') {
        return '';
    }

    $shown = array_column((array) json_decode((string) $step['fields'], true), 'seen', 'name')['total']['draft'] ?? ($wrote['seen'] ?? '');

    return (($shown === '') || ($shown === (array_column($list, 'seen', 'name')['total']['draft'] ?? ''))) ? ''
        : lang('The draft changed after this was proposed, so it was not issued. Read its amount again before you issue it.');
}

/**
 * The invoice a change is about, or the account of one that an earlier step
 * of its chain is still to write.
 *
 * @param array $row ws_ai_changes
 * @return array id (0 for one not written), account_id
 */
function ws_erp_invoice_of_row($row)
{
    $id = (int) $row['record_id'];

    if ($id > 0) {
        return array('id' => $id, 'account_id' => (int) db_value("SELECT account_id FROM erp_invoices WHERE id = '" . $id . "'"));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
    $on = (int) (ws_change_chain_meta($row)['on'] ?? 0);
    $fields = ($on > 0) ? (array) json_decode((string) db_value("SELECT fields FROM ws_ai_changes
        WHERE chain_id = '" . (int) $row['chain_id'] . "' AND chain_position = '" . $on . "'"), true) : array();

    return array('id' => 0, 'account_id' => (int) (((array) (array_column($fields, 'to', 'name')['account_id'] ?? array()))[0] ?? 0));
}

/**
 * The address an invoice of an account is e-mailed to, or ''.
 *
 * @param int  $account_id
 * @param bool $by_itself '' also for an account that gets no automatic e-mail
 * @return string
 */
function ws_erp_invoice_address($account_id, $by_itself = false)
{
    $account = erp_account((int) $account_id);

    if (!is_array($account) || ($by_itself && ((int) ($account['invoice_mail'] ?? 1) !== 1))) {
        return '';
    }

    return erp_mail_invoice_recipient(array('invoice_email' => $account['invoice_email'] ?? '', 'account_email' => $account['email'] ?? ''));
}

/**
 * The address the site itself e-mails the invoice to the moment it is
 * issued, or '': its own setting is on, and no e-document is waited for
 * (erp_mail_auto_target()).
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_erp_invoice_mails_itself($row)
{
    if (((string) $row['action'] !== 'issue') || !ws_erp_invoice_load() || !erp_mail_ready() || !erp_mail_auto_on() || erp_edoc_in_use()) {
        return '';
    }

    $to = ws_erp_invoice_address(ws_erp_invoice_of_row($row)['account_id'], true);

    return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : '';
}

/**
 * The card's rows: a draft ends with the amounts its invoice will have, the
 * others show the amount issued, who is e-mailed and what, or the receipt.
 *
 * @param array   $row    ws_ai_changes
 * @param array[] $fields its items
 * @param array[] $rows   the rows so far
 * @return array[] name, label, from, to, html
 */
function ws_erp_invoice_rows($row, $fields, $rows)
{
    if (!ws_erp_invoice_load()) {
        return $rows;
    }

    $values = array_column($fields, 'to', 'name');
    $add = function ($label, $text) use (&$rows) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => str_replace("\n", '<br>', h($text)));
    };

    if ((string) $row['action'] === 'create') {
        $data = ws_change_erp_quote_data(ws_erp_invoice_as_quote($values), 0);
        $totals = ws_erp_invoice_built(erp_on_behalf_fill_lines($data['lines']), $data['currency'])['totals'];

        foreach (array('subtotal' => lang('Subtotal'), 'discount_total' => lang('Discount'), 'tax_total' => ws_change_erp_tax_name(),
            'tax2_total' => erp_tax2_name(), 'withholding_total' => lang('Withholding'), 'grand_total' => lang('Total')) as $name => $label) {
            if (isset($totals[$name]) && (($totals[$name] != 0) || in_array($name, array('subtotal', 'grand_total'), true))) {
                $add($label, ws_erp_money_out((int) $totals[$name], $data['currency']));
            }
        }

        return $rows;
    }

    $rows = array();

    if (((string) $row['action'] === 'issue') && isset($values['total'])) {
        $add(lang('Total'), ws_erp_money_out((int) $values['total'], (string) db_value("SELECT currency FROM erp_invoices WHERE id = '" . (int) $row['record_id'] . "'")));
    }

    if ((string) $row['action'] === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');

        foreach (ws_erp_payment_rows($row, $fields, ws_erp_invoice_of_row($row)['account_id']) as $label => $text) {
            $add($label, $text);
        }
    }

    if ((string) $row['action'] === 'email') {
        $to = (string) ($values['to'] ?? ws_erp_invoice_address(ws_erp_invoice_of_row($row)['account_id']));
        $usual = lang('The usual text of the invoice e-mail');
        $add(lang('To'), ($to !== '') ? $to : lang('The account has no e-mail address.'));
        $add(lang('Subject'), ((string) ($values['subject'] ?? '') !== '') ? (string) $values['subject'] : $usual);
        $add(lang('Message'), ((string) ($values['message'] ?? '') !== '') ? (string) $values['message'] : $usual);
    }

    return $rows;
}

/**
 * What a person has to know before the press, and what is true about taking
 * it back.
 *
 * @param array $row ws_ai_changes
 * @return string
 */
function ws_erp_invoice_warning($row)
{
    $action = (string) $row['action'];

    if ($action === 'create') {
        return lang('This writes a draft: it has no number and nothing is posted to the account. It is changed or deleted on its own screen until it is issued.');
    }

    if (!ws_erp_invoice_load()) {
        return '';
    }

    $said = array();

    if ($action === 'issue') {
        $to = ws_erp_invoice_mails_itself($row);
        $said[] = ws_order_document_way_back('invoice');
        $said[] = ($to !== '') ? lang(array('string' => 'The site e-mails it to {var:1} by itself as it is issued.', 'vars' => $to)) : '';
    } elseif ($action === 'edocument') {
        $invoice = ((int) $row['record_id'] > 0) ? ws_erp_invoice_read('edocument', (int) $row['record_id'])['invoice'] : null;
        $said[] = ws_order_document_way_back('edocument');
        $said[] = is_array($invoice) ? trim(html_entity_decode(strip_tags(erp_edoc_invoice_send_note($invoice)), ENT_QUOTES, 'UTF-8')) : '';
    } elseif ($action === 'payment') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
        $said[] = ws_erp_payment_warning();
    } else {
        $before = ((int) $row['record_id'] > 0) ? ws_erp_invoice_mailed((int) $row['record_id']) : null;
        $said[] = lang('E-mails the customer') . '. ' . lang('An e-mail that was sent is not taken back.');
        $said[] = $before ? lang(array('string' => 'It was e-mailed to {var:1} before.', 'vars' => (string) $before['to_address'])) : '';
    }

    return implode(' ', array_filter($said));
}

/**
 * Writes the change, through the function the invoice's own screen calls.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record its seen is what the card showed
 * @param array      $values
 * @return array ok, error, id, made (a draft with its seen, a receipt), told
 *               (sentences for who reads the change), kinds (change_said.php)
 */
function ws_change_write_erp_invoice($viewer, $action, $record, $values)
{
    $id = (int) ($record['id'] ?? 0);
    $user_id = (int) $viewer['id'];
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
    $refusal = ws_erp_payment_refused($viewer, 'erp_invoice', $action);
    $refusal = ($refusal !== '') ? $refusal : ws_erp_invoice_check($action, $record, $values);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal, 'id' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    if ($action === 'create') {
        $saved = erp_invoice_draft_save(ws_change_erp_quote_data(ws_erp_invoice_as_quote($values), $user_id));

        if (empty($saved['success'])) {
            return array('ok' => false, 'error' => (string) $saved['error'], 'id' => 0);
        }

        $id = (int) $saved['invoice_id'];
        $seen = array_column(ws_erp_invoice_fill('issue', array('id' => $id), array()), 'seen', 'name')['total']['draft'] ?? '';
        ws_change_log(lang(array('string' => 'An invoice draft ({var:1}) was added in the Workspace, on Claude\'s proposal.', 'vars' => $id)));

        return array('ok' => true, 'error' => '', 'id' => $id, 'made' => array('type' => 'erp_invoice', 'id' => $id, 'seen' => $seen));
    }

    if ($action === 'payment') {
        $done = ws_erp_payment_record((array) ws_erp_invoice_read('payment', $id)['invoice'], $user_id, $values, (array) ($record['seen'] ?? array()));
    } else {
        $done = ($action === 'issue') ? ws_erp_invoice_issue($id, $user_id, (string) ($record['seen']['total']['draft'] ?? '-'))
            : (($action === 'edocument') ? ws_erp_invoice_send($id, $user_id) : ws_erp_invoice_email($id, $user_id, $values, (int) ($record['seen']['to']['mail'] ?? 0)));
    }

    if ($done['error'] !== '') {
        return array('ok' => false, 'error' => $done['error'], 'id' => 0);
    }

    $words = array(
        'issue'     => 'Invoice {var:1} was issued in the Workspace, on Claude\'s proposal.',
        'edocument' => 'The e-document of invoice {var:1} was sent in the Workspace, on Claude\'s proposal.',
        'email'     => 'Invoice {var:1} was e-mailed in the Workspace, on Claude\'s proposal.',
        'payment'   => 'A payment of invoice {var:1} was recorded in the Workspace, on Claude\'s proposal.',
    );
    ws_change_log(lang(array('string' => $words[$action], 'vars' => (string) db_value("SELECT full_number FROM erp_invoices WHERE id = '" . $id . "'"))));

    return array('ok' => true, 'error' => '', 'id' => $id) + (isset($done['made']) ? array('made' => $done['made']) : array())
        + array('told' => $done['told'], 'kinds' => $done['kinds']);
}

/**
 * Issues a draft as its screen does, with what that screen says after it.
 *
 * @param int    $id
 * @param int    $user_id
 * @param string $digest the draft the card showed
 * @return array error, told, kinds
 */
function ws_erp_invoice_issue($id, $user_id, $digest)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/hours_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_measure.php');
    $issued = erp_invoice_issue($id, $user_id, false, $digest);

    if (empty($issued['success'])) {
        return array('error' => (string) $issued['error'], 'told' => array());
    }

    $written = (array) ($issued['written_back'] ?? array());

    return array('error' => '') + ws_change_said_told(array(
        array(array('invoice' => $id), array(
            lang(array('string' => 'Invoice {var:1} created.', 'vars' => (string) $issued['full_number'])),
            erp_hours_list_refusal(erp_hours_list_seal($id)),
            (isset($written['invoice_shipment_date']) || isset($written['invoice_carrier'])) ? lang('The shipment date and the carrier were written onto the invoice, which had none.') : '',
        )),
        array(array('invoice' => $id, 'erp_account' => 0), array(erp_credit_issued_warning($id))),
        array(array('invoice' => $id, 'product' => 0), array_merge(erp_stock_sale_short_warnings($id), erp_stock_fraction_warnings($id))),
        array(array('order' => 0, 'product' => 0), erp_stock_waiting_notices()),
        array(array('invoice' => $id, 'product' => 0), array(erp_stock_measure_notice($id))),
    ));
}

/**
 * Sends the e-document, or hands over the draft that waits at the provider.
 *
 * @param int $id
 * @param int $user_id
 * @return array error, told, kinds
 */
function ws_erp_invoice_send($id, $user_id)
{
    $status = "SELECT edoc_status FROM erp_invoices WHERE id = '" . (int) $id . "'";
    $sent = ((string) db_value($status) === 'created') ? erp_edoc_invoice_submit($id, $user_id) : erp_edoc_invoice_send($id, $user_id);

    if (!empty($sent['success'])) {
        return array('error' => '') + ws_change_said_told(array(array(array('invoice' => (int) $id), array($sent['message'] ?? ''))));
    }

    // Taken by the provider, and refused at the hand-over that follows.
    return array('told' => array(), 'error' => trim((string) $sent['error'] . (((string) db_value($status) === 'created')
        ? ' ' . lang('The document waits as a draft at the provider; sending it again hands it over.') : '')));
}

/**
 * E-mails the invoice to its own address, once for two presses at a time.
 *
 * @param int   $id
 * @param int   $user_id
 * @param array $values
 * @param int   $before  the last e-mail the card knew of
 * @return array error, told, kinds
 */
function ws_erp_invoice_email($id, $user_id, $values, $before)
{
    $lock = 'pg_ws_invoice_mail_' . (int) $id;
    $error = ((int) db_value("SELECT GET_LOCK('" . $lock . "', 15)") === 1) ? '' : lang('Somebody else is sending this invoice right now.');
    $sent = array();

    if ($error === '') {
        $now = array_column(ws_erp_invoice_fill('email', array('id' => $id), array()), null, 'name')['to'];

        // Another press sent it while this one waited.
        if ((int) $now['seen']['mail'] !== $before) {
            $error = lang('The invoice was e-mailed after this was proposed, so it was not sent again.');
        } else {
            $sent = erp_mail_invoice_send($id, (string) $now['to'], (string) ($values['subject'] ?? ''), (string) ($values['message'] ?? ''), $user_id);
            $error = empty($sent['success']) ? (string) $sent['error'] : '';
        }

        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }

    return array('error' => $error) + ws_change_said_told(array(array(array('invoice' => (int) $id),
        array(!empty($sent['official']) ? lang('The invoice was e-mailed, with the official copy of the e-document.') : lang('The invoice was e-mailed.')))));
}

/**
 * The actions in words: how a card heads one, what the line of a chain says
 * once it is done, and the sentence of the decision ({var:1} is the
 * invoice's tag). Pure.
 *
 * @return array action => label, done, sentence (for lang())
 */
function ws_erp_invoice_words()
{
    return array(
        'create'    => array(lang('New record'), lang('added as a draft'), ''),
        'issue'     => array(lang('Issue the Invoice'), lang('issued'), '{var:1} was issued on Claude\'s proposal.'),
        'edocument' => array(lang('Send the e-document'), lang('sent to the provider, waiting'), 'The e-document of {var:1} was sent to the provider on Claude\'s proposal and waits there.'),
        'email'     => array(lang('E-mail the invoice'), lang('e-mailed'), '{var:1} was e-mailed to the customer on Claude\'s proposal.'),
        'payment'   => array(lang('Record the payment'), lang('payment recorded'), 'A payment of {var:1} was recorded on Claude\'s proposal.'),
    );
}
