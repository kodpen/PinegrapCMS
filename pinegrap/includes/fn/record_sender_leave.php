<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Takes the account that sent a form record off it, whole: the sender with
 * its own contact, its followers, the support request made from the record,
 * the fee order nobody paid and the sender's IP address go in one step, or
 * nothing does. Also what the question before the save lists of it and what
 * is said after. The screen, the external API and the Workspace call
 * pg_record_sender_leave(); loaded by record_sender.php.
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
 * Where a record goes when its sender leaves it: to the account whose proven
 * address the record carries, else to none.
 *
 * @param array $sender pg_record_sender()
 * @param array $given  answers about to be stored, by field id; left out for
 *                      the stored ones
 * @return array kept (the address is the sender's own, so nothing moves),
 *               user_id, username, contact_id (0 and '' for none), address
 *               (the one the record carries)
 */
function pg_record_sender_target(array $sender, array $given = array())
{
    $address = '';

    foreach (pg_record_sender_addresses($sender['id']) as $field_id => $stored) {
        $stored = trim((string) (is_scalar($given[$field_id] ?? null) ? $given[$field_id] : $stored));

        if ($stored !== '') {
            $address = $stored;
            break;
        }
    }

    $target = array('kept' => false, 'user_id' => 0, 'username' => '', 'contact_id' => 0, 'address' => $address);

    if (pg_email_address_matches(pg_proven_email_address((int) $sender['user_id'], $sender['user_email']), $address)) {
        return array('kept' => true) + $target;
    }

    $user_id = pg_record_sender_account_of($address);
    $account = ($user_id > 0) ? db_item("SELECT user_username, user_contact FROM user WHERE user_id = '" . $user_id . "'") : null;

    return is_array($account)
        ? array('kept' => false, 'user_id' => $user_id, 'username' => (string) $account['user_username'], 'contact_id' => (int) $account['user_contact'], 'address' => $address)
        : $target;
}

/**
 * What of a record goes with its sender, as it stands now.
 *
 * @param array $sender pg_record_sender()
 * @return array contact (bool: the record names the sender's own contact),
 *               followers (watchers rows), requests (ws_mail_conversations
 *               rows: id, channel_id, customer_email, user_id, contact_id; own:
 *               made with an address the sender's account has proven), fee
 *               (pg_record_sender_fee()), ip (bool)
 */
function pg_record_sender_effects(array $sender)
{
    $form_id = (int) $sender['id'];
    $user_id = (int) $sender['user_id'];

    // The contact a signed-in sender's record is filed under is their own;
    // one filled in for somebody else names that person and stays.
    $contact_id = ((int) $sender['contact_id'] === (int) $sender['user_contact']) ? (int) $sender['contact_id'] : 0;

    $by_address = (trim((string) $sender['user_email']) !== '')
        ? " OR ((email_address != '') AND " . pg_email_address_sql('email_address', $sender['user_email']) . ")"
        : '';
    $requests = array();

    if (pg_schema_has('ws_mail_conversations', 'source')) {
        $requests = db_items("SELECT id, channel_id, customer_email, user_id, contact_id FROM ws_mail_conversations
            WHERE (source = 'form') AND (source_id = '" . $form_id . "')
                AND ((user_id = '" . $user_id . "')" . (((int) $sender['user_contact'] > 0) ? " OR (contact_id = '" . (int) $sender['user_contact'] . "')" : '') . ")
            ORDER BY id");
    }

    if ($requests) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_requests.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/support_request_address.php');
        $addresses = (array) pg_support_request_account_addresses($user_id);
        $earlier = pg_support_request_account_earlier($user_id);

        foreach ($requests as $key => $request) {
            // One tied to the contact alone was never kept for the account.
            $kept = ((int) $request['user_id'] === $user_id) ? ($earlier[(int) $request['id']] ?? array()) : array();
            $requests[$key]['own'] = pg_support_request_address_proven($request, array_merge($addresses, $kept));
        }
    }

    return array(
        'contact'   => ($contact_id > 0),
        'followers' => (array) db_items("SELECT * FROM watchers WHERE (item_type = 'submitted_form') AND (item_id = '" . $form_id . "') AND ((user_id = '" . $user_id . "')" . $by_address . ")"),
        'requests'  => (array) $requests,
        'fee'       => pg_record_sender_fee($sender),
        'ip'        => ((int) $sender['ip_address'] !== 0),
    );
}

/**
 * Whom a support request made from the record belongs to once the sender's
 * account leaves it. One made with an address that account has proven is its
 * own conversation and stays; one made with the new account's address goes
 * along; any other, and one both accounts have proven the address of, is
 * tied to nobody. Pure.
 *
 * @param array      $request pg_record_sender_effects() requests entry
 * @param array|null $target  pg_record_sender_target(), null while the new
 *                            address is not known
 * @return array|null user_id, contact_id; null when the request stays
 */
function pg_record_sender_request_goes(array $request, $target)
{
    $new = is_array($target) && pg_email_address_matches((string) ($request['customer_email'] ?? ''), (string) ($target['address'] ?? ''));

    if (!empty($request['own'])) {
        return $new ? array('user_id' => 0, 'contact_id' => 0) : null;
    }

    return $new
        ? array('user_id' => (int) $target['user_id'], 'contact_id' => (int) $target['contact_id'])
        : array('user_id' => 0, 'contact_id' => 0);
}

/**
 * Whether a fee order is the sender's: written for the account, or for its
 * contact alone. The order of a record staff typed in for somebody names that
 * person and no account. Pure.
 *
 * @param array $order  orders row: user_id, contact_id
 * @param array $sender pg_record_sender()
 * @return bool
 */
function pg_record_sender_fee_own(array $order, array $sender)
{
    return ((int) $order['user_id'] === (int) $sender['user_id'])
        || (((int) $order['user_id'] === 0) && ((int) $order['contact_id'] > 0) && ((int) $order['contact_id'] === (int) $sender['user_contact']));
}

/**
 * A record's fee order when its sender leaves. An order that ended without a
 * payment is let go of too, or the next account would be handed it; one that
 * was paid, or is being paid, stays the sender's and the record's.
 *
 * @param array $sender pg_record_sender()
 * @return array|null null for no order; else an entry of
 *                    pg_form_fee_delete_read(), kind also 'ended' (let go of
 *                    without a word) and 'closed' (stays without a word: paid
 *                    once and cancelled, or somebody else's)
 */
function pg_record_sender_fee(array $sender)
{
    $form_id = (int) $sender['id'];
    $order_id = (int) ($sender['order_id'] ?? 0);

    if (($order_id <= 0) || !pg_form_payment_ready()) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
    $order = db_item("SELECT orders.user_id, orders.contact_id, forms.paid_at, "
        . (pg_schema_has('orders', 'paid_at') ? 'orders.paid_at' : '0') . " AS order_paid_at, "
        . (pg_schema_has('orders', 'refunded_amount') ? 'orders.refunded_amount' : '0') . " AS refunded_amount
        FROM orders INNER JOIN forms ON forms.order_id = orders.id WHERE (forms.id = '" . $form_id . "') AND (orders.id = '" . $order_id . "')");
    $fees = pg_form_fee_delete_read(array($form_id));
    $other = is_array($order) && !pg_record_sender_fee_own($order, $sender);

    if (isset($fees[$form_id]) && !$other) {
        return $fees[$form_id];
    }

    $paid = is_array($order) && ((int) $order['paid_at'] + (int) $order['order_paid_at'] + (int) $order['refunded_amount'] > 0);

    return array('order_id' => $order_id, 'reference_code' => (string) $sender['reference_code'], 'kind' => ($other || $paid) ? 'closed' : 'ended', 'order_number' => '', 'offline' => false, 'mails' => false);
}

/**
 * Takes the account that sent a record off it, once the record's changed
 * address is stored. The record goes to the account whose proven address it
 * now carries, else to none; an account that is the owner of the new address
 * keeps the record. Its support request follows
 * pg_record_sender_request_goes() and stays in its box. What the account
 * wrote stays, and nobody is told.
 *
 * All of it is one transaction, and the fee order comes last in it: the
 * payment service cannot be asked back. The order's locks are taken before
 * the transaction, so it reads the order as the last payment left it.
 *
 * @param int    $form_id   forms.id
 * @param int    $sender_id the account the person was shown; a record that
 *                          names another by now is left alone
 * @param string $actor     user name for the log
 * @param int    $actor_id  user id for the order that is cancelled
 * @return array state ('moved', 'kept' the new address is its own, 'gone' not
 *               its record, 'failed' nothing was changed), user_id (the
 *               record's account now), staff (the account still reads it by a
 *               right of its own), failed (pg_record_sender_part_words() key
 *               of the part that failed, '' for none), fee
 *               (pg_form_fee_delete_results() entry, null for none)
 */
function pg_record_sender_leave($form_id, $sender_id, $actor, $actor_id = 0)
{
    $form_id = (int) $form_id;
    $sender = pg_record_sender($form_id);
    $answer = function ($state, $user_id, $more = array()) {
        return $more + array('state' => $state, 'user_id' => (int) $user_id, 'staff' => false, 'failed' => '', 'fee' => null);
    };

    if (($sender === null) || ((int) $sender['user_id'] !== (int) $sender_id)) {
        return $answer('gone', ($sender === null) ? 0 : $sender['user_id']);
    }

    $target = pg_record_sender_target($sender);

    if ($target['kept']) {
        return $answer('kept', $sender_id);
    }

    $order_id = pg_form_payment_ready() ? (int) ($sender['order_id'] ?? 0) : 0;

    if (($order_id > 0) && !pg_order_cancel_lock($order_id)) {
        return $answer('failed', $sender_id, array('failed' => 'fee_order'));
    }

    $locked = pg_payment_order_lock($order_id);
    $was = null;
    $fee = null;
    $part = 'sender';

    try {
        $was = pg_record_sender_effects($sender);

        // A payment is under way at this moment.
        if (!$locked && ($was['fee'] !== null) && in_array($was['fee']['kind'], array('open', 'started'), true)) {
            $was['fee']['kind'] = 'paying';
        }

        $done = db_q('START TRANSACTION') !== false;

        foreach (pg_record_sender_steps($sender, $target, $was, (int) $actor_id, $fee) as $name => $step) {
            if (!$done) {
                break;
            }

            $part = $name;
            $done = $step();
        }

        $done = $done && (db_q('COMMIT') !== false);
    } catch (\Throwable $thrown) {
        error_log('Pinegrap: a record could not leave its account: ' . $thrown->getMessage());
        $done = false;
    } finally {
        if (empty($done)) {
            db_q('ROLLBACK');

            if ($was !== null) {
                pg_record_sender_put_back($sender, $target, $was);
            }
        }

        if ($locked) {
            pg_payment_order_unlock($order_id);
        }

        if ($order_id > 0) {
            pg_order_cancel_unlock($order_id);
        }
    }

    if (!$done) {
        return $answer('failed', $sender_id, array('failed' => $part));
    }

    log_activity(lang(array(
        'string' => 'the account {var:1} that sent the submitted form (form name: {var:2}, reference code: {var:3}) was taken off it when its e-mail address was changed; the record belongs to {var:4} now',
        'vars'   => array(
            (string) $sender['user_username'],
            (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $sender['page_id'] . "'"),
            (string) $sender['reference_code'],
            ($target['user_id'] > 0) ? $target['username'] : lang('no account'),
        ),
    )) . ($was['ip'] ? '; ' . lang('the sender\'s IP address was removed from the record') : ''), (string) $actor);

    return $answer('moved', $target['user_id'], array('staff' => pg_record_sender_is_staff($sender), 'fee' => $fee));
}

/**
 * The writes of pg_record_sender_leave() in their order, each true once it is
 * written. The new account follows while the record still has its address:
 * without a contact, that is what tells a record somebody sent.
 *
 * @param array      $sender   pg_record_sender()
 * @param array      $target   pg_record_sender_target()
 * @param array      $was      pg_record_sender_effects()
 * @param int        $actor_id
 * @param array|null $fee      filled with what became of the fee order
 * @return callable[] by the part's name
 */
function pg_record_sender_steps(array $sender, array $target, array $was, $actor_id, &$fee)
{
    $form_id = (int) $sender['id'];
    $to = (int) $target['user_id'];

    return array(
        'support_request' => function () use ($sender, $target, $was) {
            foreach ($was['requests'] as $request) {
                $goes = pg_record_sender_request_goes($request, $target);

                if ($goes === null) {
                    continue;
                }

                $user_id = ((int) $request['user_id'] === (int) $sender['user_id']) ? $goes['user_id'] : $request['user_id'];
                $contact_id = (((int) $request['contact_id'] > 0) && ((int) $request['contact_id'] === (int) $sender['user_contact'])) ? $goes['contact_id'] : $request['contact_id'];

                if (!db_q('UPDATE ws_mail_conversations SET user_id = ?, contact_id = ? WHERE id = ?', array((int) $user_id, (int) $contact_id, (int) $request['id']))) {
                    return false;
                }
            }

            return true;
        },
        'followers' => function () use ($was) {
            $ids = implode(',', array_map('intval', array_column($was['followers'], 'id')));

            return ($ids === '') || (bool) db_q('DELETE FROM watchers WHERE id IN (' . $ids . ')');
        },
        'sender' => function () use ($sender, $target, $was, $form_id, $to) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/rich_text_record.php');

            return db_q('UPDATE forms SET user_id = ?, contact_id = ? WHERE (id = ?) AND (user_id = ?)',
                    array($to, $was['contact'] ? (int) $target['contact_id'] : (int) $sender['contact_id'], $form_id, (int) $sender['user_id']))
                && (mysqli_affected_rows(db::$con) === 1)
                && (($to <= 0) || (pg_record_rich_text_given($form_id) && pg_record_likes_forget_own($form_id) && pg_record_sender_follow($form_id, (int) $sender['page_id'])));
        },
        'ip_address' => function () use ($form_id) {
            return (bool) db_q('UPDATE forms SET ip_address = 0 WHERE id = ?', array($form_id));
        },
        'fee_order' => function () use ($sender, $was, $actor_id, &$fee) {
            return ($was['fee'] === null) || pg_record_sender_fee_end($sender, $was['fee'], $actor_id, $fee);
        },
    );
}

/**
 * Ends the fee order of a record whose sender leaves and lets the record go
 * of it, so the next account is asked with an order of its own. The record
 * names the order while the payment service is asked: a payment it did take
 * marks the record paid, and both stay.
 *
 * @param array      $sender
 * @param array      $fee      pg_record_sender_fee()
 * @param int        $actor_id
 * @param array|null $result   filled with what became of it
 * @return bool false when the order could not be ended
 */
function pg_record_sender_fee_end(array $sender, array $fee, $actor_id, &$result)
{
    $form_id = (int) $sender['id'];
    $reference_code = (string) $sender['reference_code'];

    if ($fee['kind'] === 'closed') {
        return true;
    }

    if (in_array($fee['kind'], array('paid', 'paying'), true)) {
        $result = array('order_id' => $fee['order_id'], 'order_number' => $fee['order_number'], 'outcome' => $fee['kind'], 'note' => '');

        return true;
    }

    if ($fee['kind'] !== 'ended') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
        $ended = pg_form_fee_delete_one($fee['order_id'], $reference_code, array(
            'service' => true,
            'of_form' => $form_id,
            'user_id' => (int) $actor_id,
            'reason'  => function () use ($reference_code) {
                return lang(array('string' => 'The submitted form {var:1} no longer belongs to this account.', 'vars' => array($reference_code)));
            },
        ));

        if (($ended !== null) && ($ended['outcome'] === 'failed')) {
            return false;
        }

        $result = $ended;

        if (($ended !== null) && !in_array($ended['outcome'], array('cancelled', 'deleted'), true)) {
            return true;
        }
    }

    // The line tells a later finish that the fee is still to be asked
    // (pg_form_finish_fee_open()).
    return db_q('UPDATE forms SET order_id = 0 WHERE (id = ?) AND (order_id = ?)', array($form_id, (int) $fee['order_id']))
        && (!pg_audit_ready() || pg_audit('fee_order_ended', 'submitted_form', $form_id, array(), array('fee_order' => 'ended'), $reference_code));
}

/**
 * Puts back what a leave that failed wrote, after its rollback: a table may
 * still be MyISAM, which keeps it. Changes nothing where the rollback did.
 *
 * @param array $sender
 * @param array $target
 * @param array $was
 */
function pg_record_sender_put_back(array $sender, array $target, array $was)
{
    $form_id = (int) $sender['id'];
    $order_id = (int) ($sender['order_id'] ?? 0);

    db_q('UPDATE forms SET user_id = ?, contact_id = ?, ip_address = ? WHERE (id = ?) AND (user_id = ?)',
        array((int) $sender['user_id'], (int) $sender['contact_id'], (string) $sender['ip_address'], $form_id, (int) $target['user_id']));

    if ($order_id > 0) {
        db_q('UPDATE forms SET order_id = ? WHERE (id = ?) AND (order_id = 0) AND EXISTS (SELECT 1 FROM orders WHERE orders.id = ?)', array($order_id, $form_id, $order_id));
    }

    foreach ($was['requests'] as $request) {
        db_q('UPDATE ws_mail_conversations SET user_id = ?, contact_id = ? WHERE id = ?', array((int) $request['user_id'], (int) $request['contact_id'], (int) $request['id']));
    }

    foreach ($was['followers'] as $row) {
        db_q('INSERT IGNORE INTO watchers (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
    }
}

/**
 * Makes a record's new account a follower of the public threads its record
 * opened, as a sender is made one. A page whose authors were not seen to yet
 * does it by itself (pg_comment_author_follow_sync()).
 *
 * @param int $form_id      forms.id
 * @param int $form_page_id the form's page
 * @return bool false when a row could not be written
 */
function pg_record_sender_follow($form_id, $form_page_id)
{
    foreach (pg_comment_author_follow_marks() as $page_id => $mark) {
        $page = ($mark >= (int) $form_id) ? pg_comment_thread_page($page_id) : null;

        if (($page !== null) && $page['public'] && $page['mails_both'] && ((int) $page['form_page_id'] === (int) $form_page_id)
            && !db_q(pg_comment_author_follow_sql($page_id, $form_page_id, (int) $form_id - 1, (int) $form_id, pg_user_enabled_sql('u'), pg_consent_log_ready()))) {
            return false;
        }
    }

    return true;
}

/**
 * The parts of a leave in words, by the names the API answers with.
 *
 * @return array name => label
 */
function pg_record_sender_part_words()
{
    return array(
        'sender'          => lang('Sender'),
        'contact'         => lang('Contact'),
        'followers'       => lang('Followers'),
        'support_request' => lang('Support Request'),
        'fee_order'       => lang('Fee order'),
        'ip_address'      => lang('IP Address'),
    );
}

/**
 * What the question before the save lists of a leave: one line a part, only
 * for the parts it touches. Pure but for lang().
 *
 * @param array         $effects  pg_record_sender_effects()
 * @param array|null    $target   pg_record_sender_target(); null while the new
 *                                address is not known
 * @param bool          $complete the record is complete
 * @param array         $viewer   orders (bool: the order right, so its number
 *                                is named), may_open (fn(int $channel_id):
 *                                bool; left out, the request is not named)
 * @return array[] by the part's name: text, plain; html, the same with the
 *                 request's link
 */
function pg_record_sender_lines(array $effects, $target, $complete, array $viewer = array())
{
    $lines = array();
    $requests = array_filter($effects['requests'], function ($request) use ($target) {
        return pg_record_sender_request_goes($request, $target) !== null;
    });

    if (($target !== null) && $target['kept']) {
        $lines['sender'] = lang('The account goes on seeing the record: the new e-mail address is its own.');
    } else {
        if ($target !== null) {
            $lines['sender'] = ($target['user_id'] > 0)
                ? lang(array('string' => 'The record goes to the account {var:1}.', 'vars' => array($target['username'])))
                : lang('The record goes to no account: the new e-mail address is no account\'s confirmed one.');
        }

        if ($effects['contact']) {
            $lines['contact'] = ($target === null)
                ? lang('The record then stands under the contact of the new address\'s account, or under none.')
                : (($target['contact_id'] > 0) ? lang('The record then stands under that account\'s contact.') : lang('The record then stands under no contact.'));
        }

        if ($effects['followers']) {
            $lines['followers'] = lang('The account stops following the record\'s comments.');
        }

        if ($requests) {
            $lines['support_request'] = lang('The account no longer sees the support request made from it. Its answers still go to the address it was sent from.');
        }

        if (($effects['fee'] !== null) && !in_array($effects['fee']['kind'], array('ended', 'closed'), true)) {
            $lines['fee_order'] = pg_record_sender_fee_line($effects['fee'], $complete, !empty($viewer['orders']));
        }

        if ($effects['ip']) {
            $lines['ip_address'] = lang('The sender\'s IP address is removed from the record.');
        }
    }

    foreach ($lines as $name => $text) {
        $lines[$name] = array('text' => $text, 'html' => h($text));
    }

    if (isset($lines['support_request']) && isset($viewer['may_open'])) {
        foreach ($requests as $request) {
            if (call_user_func($viewer['may_open'], (int) $request['channel_id'])) {
                $lines['support_request']['html'] .= ' <a class="pg-link-secondary" href="messages_mail.php?conversation=' . (int) $request['id'] . '">#T' . (int) $request['id'] . '</a>';
            }
        }
    }

    return $lines;
}

/**
 * The line of the fee order. Pure but for lang().
 *
 * @param array $fee        pg_form_fee_delete_read() entry
 * @param bool  $complete   the record is complete
 * @param bool  $may_orders the viewer has the order right
 * @return string
 */
function pg_record_sender_fee_line(array $fee, $complete, $may_orders)
{
    if (!in_array($fee['kind'], array('cancel', 'open', 'started'), true)) {
        return pg_form_fee_delete_question(array($fee), false, $may_orders)['text'];
    }

    $text = array($complete
        ? lang('Its unpaid fee order is cancelled. The fee is asked again only when the record is set to incomplete and finished again.')
        : lang('Its unpaid fee order is cancelled. Whoever finishes the record gets an order of their own.'));

    if (($fee['kind'] === 'cancel') && $fee['offline']) {
        $text[] = lang('It waits for an offline payment: the money may already be on its way.');
    } elseif (($fee['kind'] === 'started') && $may_orders) {
        $text[] = lang('Its payment was started, so the payment service is asked first: if the money was taken, the order stays.');
    }

    return implode(' ', $text);
}
