<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the payment reminder of one ERP account as a change
 * (ws_change_types(), changes.php): the mail the overdue run writes to a
 * customer, sent now because a person pressed the card.
 *
 * It names every overdue sales invoice of the account and every overdue open
 * line of its opening balance, whatever the threshold and the notices already sent, less what the run leaves out too
 * (erp_overdue_notify_candidates()), and goes through the run's own writer
 * (erp_overdue_notify_customer()). An account gets one reminder a day,
 * whichever of the two sent it.
 *
 * Read from the store, a figure can move between the card and the press, so
 * the card keeps what it said and the press compares.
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
 * Whether a change is this one. Pure.
 *
 * @param string $type
 * @param string $action
 * @return bool
 */
function ws_erp_reminder_is($type, $action)
{
    return ((string) $type === 'erp_account') && ((string) $action === 'remind');
}

/**
 * Why no reminder can be sent from this site at all, or ''.
 *
 * @return string
 */
function ws_erp_reminder_never()
{
    if (!defined('ERP_ENABLED') || !ERP_ENABLED) {
        return lang('The ERP module is off.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    if (!erp_overdue_notify_followups_ready()) {
        return lang('Payment reminders come with the software update; run the update to use them.');
    }

    return (erp_overdue_notify_sender() === '') ? lang('The store has no e-mail address to send from. Set one in Site Settings › Ecommerce › Store.') : '';
}

/**
 * What a reminder of an account would say now, and why it cannot be sent.
 *
 * @param int  $account_id
 * @param bool $names_orders the reason may name an order: it is told to a
 *                           person who may see orders, and kept for no other
 * @return array why ('' when it can), key ('already' where today's went),
 *               documents (rows of erp_overdue_money_owed()), mailed (when the
 *               last reminder went, 0 for never), kind (why in general words,
 *               where there is nothing to remind of)
 */
function ws_erp_reminder_read($account_id, $names_orders = false)
{
    $id = (int) $account_id;
    $out = array('why' => ws_erp_reminder_never(), 'key' => '', 'documents' => array(), 'mailed' => 0, 'kind' => '');

    if ($out['why'] !== '') {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $account = erp_account($id);

    if (!is_array($account)) {
        return array('why' => lang('The account could not be found.')) + $out;
    }

    if ((int) $account['overdue_notify_customer'] !== 1) {
        return array('why' => lang('This account does not receive reminder e-mails.')) + $out;
    }

    if (erp_overdue_customer_address(array('account_email' => trim((string) $account['email']), 'customer_wanted' => true)) === '') {
        return array('why' => lang('The account has no e-mail address, so the customer cannot be written to.')) + $out;
    }

    $now = time();
    $out['mailed'] = (int) (erp_overdue_customers_mailed_at(array($id))[$id] ?? 0);

    if (($out['mailed'] > 0) && (date('Y-m-d', $out['mailed']) === date('Y-m-d', $now))) {
        return array('why' => lang('A payment reminder was already e-mailed to this account today. The next one can go tomorrow.'), 'key' => 'already') + $out;
    }

    $candidates = erp_overdue_notify_candidates($now, $id, true);
    $rows = $candidates['new'];
    $out['documents'] = erp_overdue_asked_of_customer($rows, erp_overdue_orders($rows));

    if (!$out['documents']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/reminder_reasons.php');
        $out = ws_reminder_reasons_read($id, $candidates, $now, $names_orders) + $out;
    }

    return $out;
}

/**
 * The figures of the mail, as the card keeps them. Pure.
 *
 * @param array[] $documents erp_overdue_money_owed() rows
 * @param int     $mailed    when the last reminder went, 0 for never
 * @return array documents (a digest of what the mail names), mailed, sums
 *               (a list of currency, open, held, own, left), deposits
 *               (currency => amount), lines (how many of them are lines of
 *               an opening balance)
 */
function ws_erp_reminder_figures($documents, $mailed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $sums = array();
    $named = array();

    foreach ($documents as $row) {
        $code = strtoupper((string) $row['currency']);
        $sums += array($code => array('currency' => $code, 'open' => 0, 'held' => 0, 'own' => 0, 'left' => 0));
        $sums[$code]['open'] += (int) $row['open'];
        $named[] = array(erp_overdue_row_key($row), $code, (int) $row['open'], (int) $row['money_left'], (int) $row['money_held'], (int) $row['own_debt']);
    }

    // Weighed in the currency the money is in, which the mail names too.
    foreach (erp_overdue_money_lines($documents) as $line) {
        $code = (string) $line['currency'];
        $sums += array($code => array('currency' => $code, 'open' => 0));
        $sums[$code] = $line + $sums[$code];
    }

    $deposits = array_map('intval', (array) ($documents[0]['held_deposits'] ?? array()));

    return array('documents' => md5(json_encode(array($named, $deposits))), 'mailed' => (int) $mailed, 'sums' => array_values($sums), 'deposits' => $deposits,
        'lines' => count(erp_overdue_ids($documents)['lines']));
}

/**
 * The items a proposal keeps: how many invoices the mail names, and its
 * figures.
 *
 * @param array   $record
 * @param array[] $list
 * @return array[]
 */
function ws_erp_reminder_fill($record, $list)
{
    $read = ws_erp_reminder_read((int) ($record['id'] ?? 0));

    return !$read['documents'] ? $list : array(array('name' => 'reminder', 'from' => null, 'to' => count($read['documents']),
        'seen' => ws_erp_reminder_figures($read['documents'], $read['mailed'])));
}

/**
 * Why a reminder proposed earlier no longer goes, or '': one was sent since,
 * or the mail would name other invoices or amounts than the card.
 *
 * @param array $read ws_erp_reminder_read()
 * @param array $seen what the card said, ws_erp_reminder_figures()
 * @return string
 */
function ws_erp_reminder_moved($read, $seen)
{
    if ($read['why'] !== '') {
        return $read['why'];
    }

    $now = ws_erp_reminder_figures($read['documents'], $read['mailed']);

    if ($now['mailed'] !== (int) ($seen['mailed'] ?? -1)) {
        return lang('A payment reminder went to this account after this was proposed, so it was not sent again.');
    }

    return ($now['documents'] === ($seen['documents'] ?? '')) ? ''
        : lang('What this account owes changed after this was proposed, so the reminder was not sent. Ask for it again to see the new amounts.');
}

/**
 * The card's rows, from what the proposal kept: the account's address is
 * never among them, as a channel reads the card.
 *
 * @param array[] $fields the proposal's items
 * @return array[] name, label, from, to, html
 */
function ws_erp_reminder_rows($fields)
{
    $item = array_column((array) $fields, null, 'name')['reminder'] ?? null;
    $rows = array();
    $add = function ($label, $text) use (&$rows) {
        $rows[] = array('name' => '', 'label' => $label, 'from' => '', 'to' => $text, 'html' => h($text));
    };

    if (!is_array($item)) {
        return $rows;
    }

    $seen = (array) ($item['seen'] ?? array());
    $add(empty($seen['lines']) ? lang('Overdue sales invoices') : lang('Overdue documents'), (string) (int) $item['to']);

    foreach ((array) ($seen['sums'] ?? array()) as $sum) {
        foreach (array('open' => lang('Overdue total'), 'held' => lang('Unallocated'), 'own' => lang('We owe, due')) as $name => $label) {
            if ((int) ($sum[$name] ?? 0) > 0) {
                $add($label, ws_erp_money_out((int) $sum[$name], (string) $sum['currency']));
            }
        }

        if (((int) ($sum['held'] ?? 0) > 0) || ((int) ($sum['own'] ?? 0) > 0)) {
            $add(lang('Still to pay'), ws_erp_money_out((int) $sum['left'], (string) $sum['currency']));
        }
    }

    foreach ((array) ($seen['deposits'] ?? array()) as $code => $amount) {
        $add(lang('Deposit held'), ws_erp_money_out((int) $amount, (string) $code));
    }

    $mailed = (int) ($seen['mailed'] ?? 0);
    $add(lang('Last reminder'), ($mailed > 0) ? prepare_form_data_for_output(date('Y-m-d', $mailed), 'date') : lang('None yet'));

    return $rows;
}

/**
 * What a person has to know before the press.
 *
 * @return string
 */
function ws_erp_reminder_warning()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
    $by_itself = erp_overdue_notify_enabled() && defined('ERP_OVERDUE_NOTIFY_CUSTOMER') && ERP_OVERDUE_NOTIFY_CUSTOMER;

    return lang('E-mails the customer') . '. ' . lang('An e-mail that was sent is not taken back.')
        . ($by_itself ? '' : ' ' . lang('The site sends customers no reminder by itself: automatic reminders are off, and this one goes by hand.'));
}

/**
 * Sends the reminder, once for two presses and for the overdue run at a time.
 *
 * @param int   $account_id
 * @param array $seen what the card said
 * @return array ok, error, id, told
 */
function ws_erp_reminder_send($account_id, $seen)
{
    $fail = function ($why) {
        return array('ok' => false, 'error' => $why, 'id' => 0);
    };
    $why = ws_erp_reminder_never();

    if ($why !== '') {
        return $fail($why);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

    // The run's own lock, held for the one mail: its schedule is not moved.
    if (!pg_cron_claim('erp_overdue_job', 120)) {
        return $fail(lang('Payment reminders are being sent right now. Try again in a few minutes.'));
    }

    try {
        $read = ws_erp_reminder_read($account_id);
        $why = ws_erp_reminder_moved($read, $seen);
        $sent = ($why === '') ? erp_overdue_notify_customer((int) $account_id, $read['documents'], time(), true) : '';
    } finally {
        pg_cron_release('erp_overdue_job');
    }

    if ($why !== '') {
        return $fail($why);
    }

    if ($sent !== 'sent') {
        return $fail(lang('The e-mail could not be sent.'));
    }

    ws_change_log(lang(array('string' => 'A payment reminder was e-mailed to {var:1} in the Workspace, on Claude\'s proposal.', 'vars' => (string) $read['documents'][0]['title'])));

    return array('ok' => true, 'error' => '', 'id' => (int) $account_id) + ws_change_said_told(array(array(array('erp_account' => (int) $account_id), array(lang('The payment reminder was e-mailed.')))));
}

/**
 * The action in words, as ws_erp_invoice_words() has an invoice's. Pure.
 *
 * @return array action => label, done, sentence (for lang())
 */
function ws_erp_reminder_words()
{
    return array(
        'remind' => array(lang('E-mail a payment reminder'), lang('reminded by e-mail'), 'A payment reminder was e-mailed to {var:1} on Claude\'s proposal.'),
    );
}
