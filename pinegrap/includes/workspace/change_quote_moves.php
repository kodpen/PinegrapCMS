<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a sales quote accepted, rejected, opened again and e-mailed by
 * a proposed change (kind erp_quote, changes.php), alone and as steps of a
 * chain. The rules and the writers are the quote screen's:
 * erp_quote_set_status() and erp_quote_mail_send_linked().
 *
 * The address of the e-mail is asked for at the press (change_choices.php)
 * and stands in no field, snapshot, decision or answer: a channel and the
 * assistant read that the quote was e-mailed, never to whom. Loaded where a
 * quote is proposed, shown or applied.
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
 * The moves of a quote: action => the status it leaves. Pure.
 *
 * @return string[]
 */
function ws_quote_moves()
{
    return array('accept' => 'accepted', 'reject' => 'rejected', 'reopen' => 'open');
}

/**
 * The words of an action: its card's label, what a chain's step did, and the
 * decision's sentence. Pure but for lang().
 *
 * @return array action => [label, done, sentence as an untranslated string]
 */
function ws_quote_words()
{
    return array(
        'accept' => array(lang('Mark as accepted'), lang('marked as accepted'), '{var:1} was marked as accepted on Claude\'s proposal.'),
        'reject' => array(lang('Mark as rejected'), lang('marked as rejected'), '{var:1} was marked as rejected on Claude\'s proposal.'),
        'reopen' => array(lang('Open again'), lang('opened again'), '{var:1} was opened again on Claude\'s proposal.'),
        'email'  => array(lang('E-mail to the customer'), lang('e-mailed'), '{var:1} was e-mailed to the customer on Claude\'s proposal.'),
    );
}

/**
 * The quote a change is judged on: as it is now, or as the steps before it
 * in its chain leave it (ws_quote_chain_followed()).
 *
 * @param array|null $record as ws_change_record() read it, what the steps
 *                           leave laid over it
 * @return array|null
 */
function ws_quote_as_left($record)
{
    if (!ws_change_erp_quote_load()) {
        return null;
    }

    $quote = erp_quote((int) ($record['id'] ?? 0));

    return (is_array($quote) && !empty($record['laid']))
        ? array_intersect_key($record, array_flip(array('status', 'valid_until', 'invoice_id', 'invoice_status', 'laid'))) + $quote : $quote;
}

/**
 * Why an action is not taken on a quote now, or ''.
 *
 * @param string     $action
 * @param array|null $quote  ws_quote_as_left()
 * @param array      $values field => new value
 * @return string
 */
function ws_quote_refusal($action, $quote, $values)
{
    if (!is_array($quote) || !ws_change_erp_quote_load()) {
        return lang('The quote could not be found.');
    }

    if ($action === 'invoice') {
        return erp_quote_invoice_refusal($quote);
    }

    if ($action !== 'email') {
        return erp_quote_status_refusal($quote, ws_quote_moves()[$action] ?? '');
    }

    $text = ($values['subject'] ?? '') . "\n" . ($values['message'] ?? '');

    if (preg_match('/<[@#][a-z][a-z_]{1,40}:[0-9]{1,10}>/', $text)) {
        return lang('The customer reads this text: write it without tags of people or records.');
    }

    return erp_quote_mail_refusal($quote);
}

/**
 * What a move leaves of the quote, as erp_quote_set_status() and
 * erp_quote_to_invoice() write it.
 *
 * @param string $action
 * @param array  $quote
 * @return array column => value
 */
function ws_quote_left($action, $quote)
{
    if ($action === 'invoice') {
        return array('status' => 'invoiced', 'invoice_status' => 'draft', 'laid' => true);
    }

    $left = array('status' => ws_quote_moves()[$action], 'laid' => true);

    if ($action === 'reopen') {
        $left += array('invoice_id' => 0, 'invoice_status' => '', 'valid_until' => ws_quote_reopen_until($quote) ?: (string) ($quote['valid_until'] ?? ''));
    }

    return $left;
}

/**
 * The new last day an expired quote gets as it is opened again, or ''.
 *
 * @param array $quote
 * @return string YYYY-MM-DD
 */
function ws_quote_reopen_until($quote)
{
    return (ws_change_erp_quote_load() && ((string) ($quote['valid_until'] ?? '') < date('Y-m-d'))) ? date('Y-m-d', strtotime('+' . (int) ERP_QUOTE_VALID_DAYS . ' days')) : '';
}

/**
 * Takes a chain's step on a quote into what the chain leaves of it
 * (ws_change_chain_followed()). A quote an earlier step writes is open. The
 * step stands on the one before it only where the quote as it is now would
 * refuse it.
 *
 * @param array      $moves    by reference
 * @param array      $row      the checked row
 * @param array|null $record   null for a quote not written yet
 * @param string     $own      "erp_quote:id", or "step:<position>"
 * @param int        $position
 * @return array error, after
 */
function ws_quote_chain_followed(&$moves, $row, $record, $own, $position)
{
    $action = (string) $row['action'];
    $values = array_column((array) $row['fields'], 'to', 'name');
    $quote = is_array($record) ? ws_quote_as_left($record) : array('status' => 'open', 'valid_until' => '', 'invoice_id' => 0, 'invoice_status' => '');
    $held = $moves[$own] ?? array('at' => 0, 'left' => array());
    $laid = is_array($quote) ? $held['left'] + $quote : $quote;
    $error = ws_quote_refusal($action, $laid, $values);

    if (($error === '') && ($action === 'email') && !empty($held['mailed'])) {
        $error = lang(array('string' => 'Step {var:1} already e-mails this quote.', 'vars' => $held['mailed']));
    }

    if ($error !== '') {
        return array('error' => $error, 'after' => 0);
    }

    $after = (($held['at'] > 0) && (ws_quote_refusal($action, $quote, $values) !== '')) ? (int) $held['at'] : 0;
    $moves[$own] = ($action === 'email') ? array('mailed' => (int) $position) + $held
        : array('at' => (int) $position, 'left' => ws_quote_left($action, $laid) + $held['left']) + $held;

    return array('error' => '', 'after' => $after);
}

/**
 * The quote a change is made on, or whose account a quote not written yet is
 * for: the row's own, else the one an earlier step of its chain writes.
 *
 * @param array $row ws_ai_changes: record_id, chain_id, chain
 * @return array|null erp_quote(), or its account's columns alone
 */
function ws_quote_of_row($row)
{
    if (!ws_change_erp_quote_load()) {
        return null;
    }

    if ((int) ($row['record_id'] ?? 0) > 0) {
        return erp_quote((int) $row['record_id']);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_steps.php');
    $on = (int) (ws_change_chain_meta($row)['on'] ?? 0);
    $fields = ($on > 0) ? json_decode((string) db_value("SELECT fields FROM ws_ai_changes
        WHERE chain_id = '" . (int) ($row['chain_id'] ?? 0) . "' AND chain_position = '" . $on . "' AND record_type = 'erp_quote'"), true) : null;
    $account_id = (int) (((array) (array_column((array) $fields, 'to', 'name')['account_id'] ?? array()))[0] ?? 0);
    $account = ($account_id > 0) ? erp_account($account_id) : null;

    return is_array($account) ? array('id' => 0, 'account_id' => $account_id, 'account_email' => $account['email'] ?? '', 'invoice_email' => $account['invoice_email'] ?? '') : null;
}

/**
 * The box the address is typed in at the press, filled in as the quote's
 * screen fills its own. What others read of it names no address.
 *
 * @param string $action
 * @param int    $record_id
 * @param array  $values
 * @param array  $row       ws_ai_changes
 * @return array off, on, value
 */
function ws_quote_to_shows($action, $record_id, $values, $row = array())
{
    $quote = ws_quote_of_row($row + array('record_id' => $record_id));
    $to = is_array($quote) ? erp_mail_paper_recipient($quote['account_email'] ?? '', $quote['invoice_email'] ?? '') : '';

    return array(
        'off'   => lang('The person who applies it sees the address it goes to.'),
        'on'    => ($to === '') ? lang('The account has no e-mail address. Type one, or add it to the account.') : lang('It goes to this address. Change it here if it should go elsewhere.'),
        'value' => $to,
    );
}

/**
 * Why the typed address cannot be used, or ''.
 *
 * @param string $typed
 * @return string
 */
function ws_quote_to_refusal($typed)
{
    return ws_change_erp_quote_load() ? (string) erp_mail_addresses($typed)['error'] : lang('Quotes come with the software update; run the update to use them.');
}

/**
 * The switch that puts a guest link into the e-mail, where the quote takes
 * one (erp_quote_link_issue()): an open quote nobody signed, as the waiting
 * steps before it in its chain leave it.
 *
 * @param string $action
 * @param int    $record_id
 * @param array  $values
 * @param array  $row       ws_ai_changes
 * @return array|null off, on
 */
function ws_quote_link_shows($action, $record_id, $values, $row = array())
{
    if (!ws_change_erp_quote_load() || !erp_quote_links_ready()) {
        return null;
    }

    $quote = ((int) $record_id > 0) ? erp_quote((int) $record_id) : null;

    if ($quote && (erp_signature('quote', (int) $quote['id']) !== null)) {
        return null;
    }

    if ($quote && ((int) ($row['chain_id'] ?? 0) > 0)) {
        foreach ((array) db_items("SELECT action FROM ws_ai_changes
            WHERE chain_id = '" . (int) $row['chain_id'] . "' AND chain_position < '" . (int) $row['chain_position'] . "'
                AND record_type = 'erp_quote' AND record_id = '" . (int) $record_id . "' AND action IN ('invoice', 'accept', 'reject', 'reopen')
                AND status NOT IN ('applied', 'dismissed', 'undone')
            ORDER BY chain_position") as $before) {
            $quote = ws_quote_left((string) $before['action'], $quote) + $quote;
        }
    }

    if ($quote && (erp_quote_state($quote) !== 'open')) {
        return null;
    }

    return array(
        'off' => lang('It goes with the quote\'s PDF and without a guest link.'),
        'on'  => lang('A new guest link is made for this e-mail; an earlier one stops working.'),
    );
}

/**
 * What came of the switch, for the applied card.
 *
 * @param bool  $set
 * @param array $facts
 * @return string
 */
function ws_quote_link_said($set, $facts)
{
    return $set ? lang('A guest link went with it.') : '';
}

/**
 * What the press set, laid with the quote for its writer: the address, the
 * switch, and the moment the change was proposed at.
 *
 * @param array    $record
 * @param array    $change ws_ai_changes
 * @param string[] $set    ws_change_choices_set()
 * @return array
 */
function ws_quote_pressed($record, $change, $set)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_choices.php');

    return array('pressed' => array(
        'to'    => ws_change_choices_typed($set, 'to'),
        'link'  => in_array('guest_link', $set, true),
        'since' => (int) $change['created_at'],
    )) + (array) $record;
}

/**
 * The last e-mail of a quote that went or may have gone, after a moment.
 *
 * @param int $quote_id
 * @param int $since
 * @return array|null status (sent, queued), created_at
 */
function ws_quote_mailed($quote_id, $since = 0)
{
    if (!ws_change_erp_quote_load() || !erp_mail_ready()) {
        return null;
    }

    $mail = db_item("SELECT status, created_at FROM erp_document_mails WHERE doc_type = 'quote' AND doc_id = '" . (int) $quote_id . "'
        AND status <> 'failed' AND created_at > '" . (int) $since . "' ORDER BY id DESC LIMIT 1");

    return is_array($mail) ? $mail : null;
}

/**
 * E-mails the quote, once for two presses at a time.
 *
 * @param int   $id
 * @param array $values  subject, message
 * @param array $pressed ws_quote_pressed()
 * @param int   $user_id
 * @return string the error, '' once it went; it names no address
 */
function ws_quote_send($id, $values, $pressed, $user_id)
{
    if (empty($pressed['to'])) {
        return lang('Only a person applies this change, with the button on its card.');
    }

    $lock = 'pg_ws_quote_mail_' . (int) $id;

    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', 15)") !== 1) {
        return lang('Somebody else is sending this quote right now.');
    }

    try {
        if (ws_quote_mailed($id, (int) $pressed['since']) !== null) {
            return lang('The quote was e-mailed after this was proposed, so it was not sent again.');
        }

        $sent = erp_quote_mail_send_linked($id, (string) $pressed['to'], (string) ($values['subject'] ?? ''), (string) ($values['message'] ?? ''), $user_id, !empty($pressed['link']));
    } finally {
        db_value("SELECT RELEASE_LOCK('" . $lock . "')");
    }

    // The mail server's own words may repeat the address, and this goes into
    // the channel.
    return $sent['success'] ? '' : preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/u', '…', (string) $sent['error']);
}

/**
 * Writes a move of a quote, or sends it.
 *
 * @param array  $viewer
 * @param string $action
 * @param array  $record with 'pressed' for the e-mail
 * @param array  $values
 * @return array ok, error, id
 */
function ws_quote_write($viewer, $action, $record, $values)
{
    $id = (int) ($record['id'] ?? 0);
    $number = (string) ($record['full_number'] ?? '');

    if ($action === 'email') {
        $error = ws_quote_send($id, $values, (array) ($record['pressed'] ?? array()), (int) $viewer['id']);
        $line = array('string' => 'Sales quote {var:1} was e-mailed in the Workspace, on Claude\'s proposal.', 'vars' => $number);
    } else {
        $to = ws_quote_moves()[$action];
        $error = (string) erp_quote_set_status($id, $to, (int) $viewer['id'])['error'];
        $line = array('string' => 'Sales quote {var:1} was moved in the Workspace, on Claude\'s proposal. Status: {var:2}', 'vars' => array($number, erp_quote_statuses()[$to][0]));
    }

    if ($error !== '') {
        return array('ok' => false, 'error' => $error, 'id' => 0);
    }

    ws_change_log(lang($line));

    return array('ok' => true, 'error' => '', 'id' => $id);
}

/**
 * Whether a chain's step is done already: the quote stands where the move
 * leads, or was sent since the chain was proposed. One that may still be on
 * its way is not taken for sent.
 *
 * @param array $row    ws_ai_changes
 * @param array $record erp_quotes
 * @return bool
 */
function ws_quote_already($row, $record)
{
    if ((string) $row['action'] === 'email') {
        return (ws_quote_mailed((int) $record['id'], (int) $row['created_at'])['status'] ?? '') === 'sent';
    }

    $quote = ws_change_erp_quote_load() ? erp_quote((int) $record['id']) : null;

    return is_array($quote) && (erp_quote_state($quote) === (ws_quote_moves()[(string) $row['action']] ?? ''));
}

/**
 * The rows of a card: where the move leads, or what the customer reads.
 *
 * @param array $row    ws_ai_changes
 * @param array $values
 * @return array[]
 */
function ws_quote_rows($row, $values)
{
    $action = (string) $row['action'];
    $pending = in_array($row['status'], array('pending', 'failed'), true);
    $quote = ws_quote_of_row($row);
    $rows = array();
    $add = function ($label, $text) use (&$rows) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => nl2br(h($text), false));
    };

    if ($action !== 'email') {
        $add(lang('Status'), erp_quote_statuses()[ws_quote_moves()[$action]][0]);
        $until = ($pending && ($action === 'reopen') && !empty($quote['id'])) ? ws_quote_reopen_until($quote) : '';

        if ($until !== '') {
            $add(lang('Valid until'), ws_customer_date_text($until));
        }

        return $rows;
    }

    // The usual text is read from the quote while it waits; one sent already
    // reads what the change carried.
    $usual = ($pending && !empty($quote['id'])) ? erp_quote_mail_defaults($quote) : array();

    foreach (array('subject' => lang('Subject'), 'message' => lang('Message')) as $name => $label) {
        $text = trim((string) ($values[$name] ?? ''));
        $add($label, ($text !== '') ? $text : (string) ($usual[$name] ?? lang('The usual text of a quote\'s e-mail.')));
    }

    return $rows;
}

/**
 * What a waiting card says beside its rows: who hears of it, and whether it
 * can be taken back.
 *
 * @param string $action
 * @param int    $quote_id
 * @return string
 */
function ws_quote_warning($action, $quote_id)
{
    if ($action !== 'email') {
        return lang('Nobody is e-mailed.') . ' ' . (($action === 'reopen')
            ? lang('The quote can be marked again as it was.') : lang('The quote can be opened again.'));
    }

    $before = ws_quote_mailed($quote_id);

    return lang('E-mails the customer') . '. ' . lang('An e-mail that was sent is not taken back.')
        . ($before ? ' ' . lang(array('string' => 'It was e-mailed before, last on {var:1}.', 'vars' => ws_customer_date_text(date('Y-m-d', (int) $before['created_at'])))) : '');
}

/**
 * What can be done to a quote now, for the assistant: each action possible or
 * why not, with no address.
 *
 * @param array  $quote
 * @param string $why   what refuses the person every one of them, or ''
 * @return array action => possible, why_not
 */
function ws_quote_now($quote, $why)
{
    $now = array();

    foreach (array_merge(array('invoice'), array_keys(ws_quote_words())) as $action) {
        $not = ($why !== '') ? $why : ws_quote_refusal($action, $quote, array());
        $now[$action] = array('possible' => ($not === '')) + (($not !== '') ? array('why_not' => $not) : array());
    }

    return $now;
}
