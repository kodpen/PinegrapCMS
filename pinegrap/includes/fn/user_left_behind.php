<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What still hangs on a panel account when it is deleted: the running flows
 * and waiting messages that stop with it, the open tasks given to it, its
 * application keys, and the notes and tables only it could open. Edit User
 * names them in the question its Delete asks, and the user list's Delete in
 * its notice, as nothing else says why they stopped. A save that disables an
 * account says what stops meanwhile.
 *
 * And what a customer still has with the shop: a running subscription, store
 * credit, reward points. The questions before an account is deleted or
 * disabled name it; the one before a delete offers to cancel the running
 * subscriptions first. Nothing is cancelled without that tick. The one before
 * a delete also names the person's records the site still shows
 * (user_shown_records.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_shown_records.php');

/**
 * The bulk campaigns that wait for their hour and were scheduled by an
 * account (pg_email_campaign_scheduler_id()): the job holds them then when
 * the account is gone or disabled. Pure.
 *
 * @param string $table email_campaigns or sms_campaigns
 * @param string $last  its column of who saved it last
 * @param string $maker its column of who made it
 * @param int    $user_id
 * @return string SQL
 */
function pg_user_scheduled_campaigns_sql($table, $last, $maker, $user_id)
{
    $id = "'" . (int) $user_id . "'";

    return 'SELECT COUNT(*) FROM ' . $table . " WHERE status = 'ready'" . (($table === 'email_campaigns') ? " AND type = 'manual'" : '')
        . ' AND (' . $last . ' = ' . $id . ' OR (' . $last . ' = 0 AND ' . $maker . ' = ' . $id . '))';
}

/**
 * Counts what hangs on an account, by kind; a kind whose table is not there
 * counts nothing.
 *
 * @param int $user_id
 * @return int[] bookings, visits, flows, waiting, campaigns, tasks, keys,
 *               notes, tables
 */
function pg_user_left_behind($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
    $workspace = pg_user_ws_load();
    $id = (int) $user_id;
    $queries = array(
        'bookings' => array('booking_staff', 'user_id', "SELECT COUNT(*) FROM bookings INNER JOIN booking_staff ON booking_staff.id = bookings.staff_id
            WHERE booking_staff.user_id = '" . $id . "' AND bookings.status IN ('requested', 'confirmed') AND bookings.end_at > '" . time() . "'"),
        'visits'  => array('ws_event_people', 'user_id', "SELECT COUNT(*) FROM ws_event_people p INNER JOIN ws_events e ON e.id = p.event_id
            WHERE p.user_id = '" . $id . "' AND e.kind = 'visit' AND e.ends_at > '" . time() . "'"),
        'flows'   => array('ws_flows', 'owner_id', "SELECT COUNT(*) FROM ws_flows WHERE owner_id = '" . $id . "' AND status = 'live'"),
        'waiting' => array('ws_scheduled_actions', 'flow_id', "SELECT COUNT(*) FROM ws_scheduled_actions WHERE created_by = '" . $id . "' AND status IN ('active', 'paused') AND flow_id = 0"),
        'tasks'   => array('ws_task_assignees', 'user_id', "SELECT COUNT(*) FROM ws_task_assignees a INNER JOIN ws_tasks t ON t.id = a.task_id
            WHERE a.user_id = '" . $id . "' AND t.status IN ('todo', 'doing', 'waiting')" . ($workspace ? ' AND ' . ws_task_live_sql('t') : '')),
        'keys'    => array('api_apps', 'owner_user_id', "SELECT COUNT(*) FROM api_apps WHERE owner_user_id = '" . $id . "' AND status = 'active'"),
        'notes'   => array('ws_notes', 'owner_channel_id', "SELECT COUNT(*) FROM ws_notes n WHERE n.user_id = '" . $id . "'" . ($workspace ? ws_note_own_sql('n') : '') . "
            AND NOT EXISTS (SELECT 1 FROM ws_note_shares s WHERE s.note_id = n.id)"),
        'tables'  => array('ws_wtables', 'channel_id', "SELECT COUNT(*) FROM ws_wtables WHERE user_id = '" . $id . "' AND channel_id = 0 AND deleted_at = 0"),
    );
    $counts = array();

    foreach ($queries as $kind => $query) {
        $counts[$kind] = pg_schema_has($query[0], $query[1]) ? (int) db_value($query[2]) : 0;
    }

    $counts['campaigns'] = (int) db_value(pg_user_scheduled_campaigns_sql('email_campaigns', 'last_modified_user_id', 'created_user_id', $id))
        + (pg_schema_has('sms_campaigns', 'updated_by') ? (int) db_value(pg_user_scheduled_campaigns_sql('sms_campaigns', 'updated_by', 'created_by', $id)) : 0);

    return $counts;
}

/**
 * The counts of several accounts added up. Pure.
 *
 * @param array[] $all pg_user_left_behind() of each
 * @return int[]
 */
function pg_user_left_behind_sum($all)
{
    $sum = array();

    foreach ((array) $all as $counts) {
        foreach ($counts as $kind => $count) {
            $sum[$kind] = ($sum[$kind] ?? 0) + (int) $count;
        }
    }

    return $sum;
}

/**
 * The counts in words, '' when nothing hangs on the account. Plain text.
 * Pure.
 *
 * @param int[] $counts pg_user_left_behind()
 * @return string
 */
function pg_user_left_behind_text($counts)
{
    $labels = array(
        'bookings' => 'bookings ahead that lose their staff member: {var:1}',
        'visits'  => 'customer visits ahead that lose this person: {var:1}',
        'flows'   => 'running flows that stop: {var:1}',
        'waiting' => 'scheduled messages and actions that will not run: {var:1}',
        'campaigns' => 'scheduled campaigns that are put on hold: {var:1}',
        'tasks'   => 'open tasks given to the account: {var:1}',
        'keys'    => 'application keys that stop working: {var:1}',
        'notes'   => 'notes nobody else can open: {var:1}',
        'tables'  => 'tables nobody can open any more: {var:1}',
    );
    $parts = array();

    foreach ($labels as $kind => $label) {
        if ((int) ($counts[$kind] ?? 0) > 0) {
            $parts[] = lang(array('string' => $label, 'vars' => pg_format_number((int) $counts[$kind], 0)));
        }
    }

    return $parts ? lang(array('string' => 'What is left behind: {var:1}.', 'vars' => implode('; ', $parts))) : '';
}

/**
 * A Delete button whose question goes on with what is left behind. Pure.
 *
 * @param string $button HTML of the button, its question in data-confirm-content
 * @param string $text   pg_user_left_behind_text(), '' for nothing
 * @return string HTML
 */
function pg_user_left_behind_button($button, $text)
{
    if ($text === '') {
        return $button;
    }

    return preg_replace_callback('/(data-confirm-content="[^"]*)"/', function ($match) use ($text) {
        return $match[1] . ' ' . h($text) . '"';
    }, $button, 1);
}

/**
 * The statuses of a subscription that has not been cancelled.
 *
 * @return string[]
 */
function pg_user_running_subscription_statuses()
{
    return array('active', 'past_due', 'paused');
}

/**
 * The same as a condition on the subscriptions table.
 *
 * @return string SQL
 */
function pg_user_running_subscriptions_sql()
{
    return "status IN ('" . implode("', '", pg_user_running_subscription_statuses()) . "')";
}

/**
 * The running subscriptions of an account.
 *
 * @param int $user_id
 * @return int[]
 */
function pg_user_running_subscription_ids($user_id)
{
    if (((int) $user_id <= 0) || !pg_subscriptions_ready()) {
        return array();
    }

    return array_map('intval', (array) db_values("SELECT id FROM subscriptions WHERE user_id = '" . (int) $user_id . "' AND " . pg_user_running_subscriptions_sql() . ' ORDER BY id'));
}

/**
 * Cancels the running subscriptions of an account about to be deleted, with
 * the Subscriptions screen's own cancel (its status, history line and mail,
 * and the card forgotten at the payment service). Stops at the first one that
 * stays running: its account must not be deleted then. One that ended or was
 * cancelled meanwhile is no reason to stop.
 *
 * @param string     $detail who cancels, for the history:
 *                           pg_subscription_operator_detail()
 * @param int[]      $ids    pg_user_running_subscription_ids()
 * @param array|null $io     stand-ins for tests; null for the database
 * @return array cancelled: how many; reason: why one goes on, '' for none;
 *               notes: what the cancel logged (a card the payment service
 *               did not forget), which keeps no account
 */
function pg_user_cancel_subscriptions($detail, array $ids, $io = null)
{
    $answer = array('cancelled' => 0, 'reason' => '', 'notes' => array());
    $io = ($io === null) ? pg_subscription_customer_io() : $io;
    $log = $io['log'];
    $io['log'] = function ($message) use ($log, &$answer) {
        $log($message);
        $answer['notes'][] = (string) $message;
    };

    foreach ($ids as $id) {
        $row = $io['read']((int) $id);

        if (!$row || !in_array((string) $row['status'], pg_user_running_subscription_statuses(), true)) {
            continue;
        }

        if (pg_subscription_store_move($row, 'cancel', $detail, $io)) {
            $answer['cancelled']++;
            continue;
        }

        $row = $io['read']((int) $id);

        if ($row && in_array((string) $row['status'], pg_user_running_subscription_statuses(), true)) {
            $answer['reason'] = lang('The subscription changed meanwhile. Look at it again and retry.');
            break;
        }
    }

    return $answer;
}

/**
 * Says that an account was kept because a subscription of it could not be
 * cancelled. Plain text. Pure.
 *
 * @param string $username
 * @param array  $result   pg_user_cancel_subscriptions()
 * @return string
 */
function pg_user_cancel_refused_text($username, array $result)
{
    return lang(array('string' => '{var:1} was not deleted: a running subscription could not be cancelled.', 'vars' => (string) $username))
        . ' ' . $result['reason'] . (($result['cancelled'] > 0) ? ' ' . pg_user_cancelled_text($result['cancelled']) : '');
}

/**
 * How many subscriptions were cancelled. Plain text. Pure.
 *
 * @param int $count
 * @return string
 */
function pg_user_cancelled_text($count)
{
    return lang(array('string' => 'Subscriptions cancelled: {var:1}.', 'vars' => pg_format_number((int) $count, 0)));
}

/**
 * What a customer still has with the shop. The credit and the points are
 * read by the readers My Account uses; a subscription's amount is in the
 * currency it is kept in, the credit in the base currency.
 *
 * @param int        $user_id
 * @param array|null $viewer who is asked before a delete, for the records the
 *                           site shows; null leaves them out
 * @return array subscriptions (string[], an amount each), credit (text, ''
 *               for none), points (int), records (pg_user_shown_records())
 */
function pg_user_still_has($user_id, $viewer = null)
{
    $id = (int) $user_id;
    $subscriptions = array();

    if (($id > 0) && pg_subscriptions_ready()) {
        foreach ((array) db_items("SELECT amount, currency FROM subscriptions WHERE user_id = '" . $id . "' AND " . pg_user_running_subscriptions_sql() . ' ORDER BY id') as $row) {
            $subscriptions[] = trim(pg_money_figure((int) $row['amount'] / 100, (string) $row['currency']) . ' ' . $row['currency']);
        }
    }

    $credit = pg_credit_balance($id);

    return array(
        'subscriptions' => $subscriptions,
        'credit'        => ($credit > 0) ? pg_money_text($credit / 100, BASE_CURRENCY_SYMBOL) : '',
        'points'        => pg_credit_account_points($id),
        'records'       => ($viewer === null) ? null : pg_user_shown_records(array($id), $viewer),
    );
}

/**
 * How many of several people still have a running subscription, store credit
 * or reward points. The people who may have some are found in one read each,
 * then asked with the readers of one person.
 *
 * @param int[]      $user_ids
 * @param array|null $viewer as in pg_user_still_has()
 * @return array subscriptions, credit, points: people; running: how many
 *               subscriptions those people have together; records: of all of
 *               them (pg_user_shown_records())
 */
function pg_user_still_have(array $user_ids, $viewer = null)
{
    $counts = array('subscriptions' => 0, 'credit' => 0, 'points' => 0, 'running' => 0, 'records' => null);
    $ids = implode(',', array_filter(array_map('intval', $user_ids)));

    if ($ids === '') {
        return $counts;
    }

    if (pg_subscriptions_ready()) {
        $running = db_item('SELECT COUNT(DISTINCT user_id) AS people, COUNT(*) AS running FROM subscriptions WHERE user_id IN (' . $ids . ') AND ' . pg_user_running_subscriptions_sql());
        $counts['subscriptions'] = (int) ($running['people'] ?? 0);
        $counts['running'] = (int) ($running['running'] ?? 0);
    }

    if (pg_credit_ready()) {
        foreach (db_values('SELECT DISTINCT user_id FROM gift_cards WHERE user_id IN (' . $ids . ') AND balance > 0') as $id) {
            $counts['credit'] += (pg_credit_balance((int) $id) > 0) ? 1 : 0;
        }
    }

    foreach (db_values('SELECT user_id FROM user WHERE user_id IN (' . $ids . ') AND user_reward_points > 0') as $id) {
        // None of them counts while the reward program is off.
        if (pg_credit_account_points((int) $id) <= 0) {
            break;
        }

        $counts['points']++;
    }

    if ($viewer !== null) {
        $counts['records'] = pg_user_shown_records($user_ids, $viewer, false);
    }

    return $counts;
}

/**
 * What becomes of the running subscriptions, said after they are named.
 * Plain text. Pure.
 *
 * @param string $action 'delete', 'cancel' (deleted, cancelled first) or
 *                       'disable'
 * @return string
 */
function pg_user_subscriptions_text($action)
{
    if ($action === 'cancel') {
        return lang('The subscriptions are cancelled before the account is deleted, and nothing more is charged.');
    }

    if ($action === 'disable') {
        return lang('The subscriptions go on being charged while the account is disabled; only the Subscriptions screen can cancel them then. The account can be enabled again.');
    }

    return lang('The subscriptions go on being charged after the account is deleted: the customer can no longer cancel them in My Account, only the Subscriptions screen can.');
}

/**
 * The switch the question before a delete offers. Pure.
 *
 * @param int $count running subscriptions
 * @return string
 */
function pg_user_cancel_label($count)
{
    return lang(array('string' => 'Also cancel the running subscriptions ({var:1})', 'vars' => pg_format_number((int) $count, 0)));
}

/**
 * Edit User's Delete with its whole question: what is left behind, what the
 * person still has, the way to their records the site shows, and the switch
 * that cancels the running subscriptions first (field cancel_subscriptions),
 * off at the start. Pure.
 *
 * @param string $button    HTML, its question in data-confirm-content
 * @param string $left_text pg_user_left_behind_text() and where the address
 *                          is still a recipient
 * @param array  $has       pg_user_still_has()
 * @return string HTML
 */
function pg_user_delete_question_button($button, $left_text, array $has)
{
    $way = pg_user_shown_records_way($has['records'] ?? null);

    if ($way['href'] !== '') {
        $button = preg_replace_callback('/data-confirm-content="[^"]*"/', function ($match) use ($way) {
            return $match[0] . ' data-confirm-link-href="' . h($way['href']) . '" data-confirm-link-text="' . h($way['text']) . '"';
        }, $button, 1);
    }

    $asked = pg_user_left_behind_button($button, trim($left_text . ' ' . pg_user_still_has_text($has, 'delete')));
    $ticked = pg_user_left_behind_button($button, trim($left_text . ' ' . pg_user_still_has_text($has, 'cancel')));

    if (empty($has['subscriptions']) || !preg_match('/data-confirm-content="([^"]*)"/', $ticked, $question)) {
        return $asked;
    }

    $check = ' data-confirm-check-name="cancel_subscriptions" data-confirm-check-label="' . h(pg_user_cancel_label(count($has['subscriptions']))) . '"'
        . ' data-confirm-check-content="' . $question[1] . '"';

    return preg_replace_callback('/data-confirm-content="[^"]*"/', function ($match) use ($check) {
        return $match[0] . $check;
    }, $asked, 1);
}

/**
 * What a customer still has, in words, '' for nothing. Plain text. Pure.
 *
 * @param array  $has    pg_user_still_has()
 * @param string $action 'delete', 'cancel' (deleted, its subscriptions
 *                       cancelled first) or 'disable'
 * @return string
 */
function pg_user_still_has_text(array $has, $action)
{
    $deleted = ($action !== 'disable');
    $records = $deleted ? pg_user_shown_records_text($has['records'] ?? null) : '';
    $subscriptions = (array) ($has['subscriptions'] ?? array());
    $parts = array();

    if ($subscriptions) {
        $parts[] = lang(array('string' => 'running subscriptions: {var:1}', 'vars' => pg_format_number(count($subscriptions), 0) . ' (' . implode(', ', $subscriptions) . ')'));
    }

    if ((string) ($has['credit'] ?? '') !== '') {
        $parts[] = lang(array('string' => $deleted ? 'store credit, which is voided: {var:1}' : 'store credit, which is kept: {var:1}', 'vars' => $has['credit']));
    }

    if ((int) ($has['points'] ?? 0) > 0) {
        $parts[] = lang(array('string' => $deleted ? 'reward points, which are lost: {var:1}' : 'reward points, which are kept: {var:1}', 'vars' => pg_format_number((int) $has['points'], 0)));
    }

    $text = $parts
        ? lang(array('string' => 'What the person still has: {var:1}.', 'vars' => implode('; ', $parts))) . ($subscriptions ? ' ' . pg_user_subscriptions_text($action) : '')
        : '';

    // Last, as the dialog puts the link to them after the question.
    return trim($text . ' ' . $records);
}

/**
 * The same of several people about to be deleted. Plain text. Pure.
 *
 * @param array  $counts pg_user_still_have()
 * @param string $action 'delete' or 'cancel', as in pg_user_still_has_text()
 * @return string
 */
function pg_user_still_have_text(array $counts, $action = 'delete')
{
    $labels = array(
        'subscriptions' => 'a running subscription: {var:1}',
        'credit'        => 'store credit, which is voided: {var:1}',
        'points'        => 'reward points, which are lost: {var:1}',
    );
    $parts = array();

    foreach ($labels as $kind => $label) {
        if ((int) ($counts[$kind] ?? 0) > 0) {
            $parts[] = lang(array('string' => $label, 'vars' => pg_format_number((int) $counts[$kind], 0)));
        }
    }

    $text = $parts
        ? lang(array('string' => 'Selected people who still have {var:1}.', 'vars' => implode('; ', $parts))) . (!empty($counts['subscriptions']) ? ' ' . pg_user_subscriptions_text($action) : '')
        : '';

    return trim($text . ' ' . pg_user_shown_records_text($counts['records'] ?? null, true));
}

/**
 * What the users list's Delete Selected adds to its question: one person's
 * things by amount, several people's by how many have them. Who the deletion
 * would skip (delete_users.php) is left out: one's own account and a role
 * the editor may not delete.
 *
 * @param array $editor   the signed-in user: id, role
 * @param int[] $user_ids the selected users
 * @return string[] plain text: text; cancel_text, the same while the
 *                  subscriptions are cancelled first, and cancel_label, its
 *                  switch, both '' without a running subscription; link and
 *                  link_text, the way to one person's records on the site,
 *                  '' for none
 */
function pg_user_delete_selected_question($editor, array $user_ids)
{
    $ids = implode(',', array_filter(array_map('intval', $user_ids)));

    if ($ids === '') {
        return array('text' => '', 'cancel_text' => '', 'cancel_label' => '', 'link' => '', 'link_text' => '');
    }

    $ids = db_values('SELECT user_id FROM user WHERE user_id IN (' . $ids . ") AND user_id != '" . (int) $editor['id'] . "'"
        . (((int) $editor['role'] === 0) ? '' : " AND user_role > '" . (int) $editor['role'] . "'"));

    if (count($ids) === 1) {
        $has = pg_user_still_has((int) $ids[0], $editor);
        $running = count($has['subscriptions']);
        $text = pg_user_still_has_text($has, 'delete');
        $cancel_text = pg_user_still_has_text($has, 'cancel');
    } else {
        $has = pg_user_still_have($ids, $editor);
        $running = $has['running'];
        $text = pg_user_still_have_text($has);
        $cancel_text = pg_user_still_have_text($has, 'cancel');
    }

    $way = pg_user_shown_records_way($has['records']);

    return array(
        'text'         => $text,
        'cancel_text'  => ($running > 0) ? $cancel_text : '',
        'cancel_label' => ($running > 0) ? pg_user_cancel_label($running) : '',
        'link'         => $way['href'],
        'link_text'    => $way['text'],
    );
}

/**
 * What a disabled account leaves, a sentence each: its flows, its scheduled
 * messages and its applications wait until it is enabled again, its scheduled
 * campaigns are put on hold when their hour comes meanwhile, its bookings
 * and customer visits ahead stay; tasks, notes and tables stay as they are and are not named.
 * The question before the save and the notice after it say the same. Plain
 * text. Pure.
 *
 * @param int[] $counts pg_user_left_behind()
 * @return string[]
 */
function pg_user_disabled_sentences(array $counts)
{
    $labels = array(
        'flows'   => 'running flows: {var:1}',
        'waiting' => 'scheduled messages and actions: {var:1}',
        'keys'    => 'the person\'s applications (Site API): {var:1}',
    );
    $parts = array();
    $told = array();

    foreach ($labels as $kind => $label) {
        if ((int) ($counts[$kind] ?? 0) > 0) {
            $parts[] = lang(array('string' => $label, 'vars' => pg_format_number((int) $counts[$kind], 0)));
        }
    }

    if ($parts) {
        $told[] = lang(array('string' => 'What stops while it is disabled: {var:1}. They go on when it is enabled again.', 'vars' => implode('; ', $parts)));
    }

    if ((int) ($counts['campaigns'] ?? 0) > 0) {
        $told[] = lang(array('string' => 'Scheduled campaigns that are put on hold at their hour if the account is still disabled then: {var:1}.', 'vars' => pg_format_number((int) $counts['campaigns'], 0)));
    }

    if ((int) ($counts['bookings'] ?? 0) > 0) {
        $told[] = lang(array('string' => 'Bookings ahead with this person, which stay as they are: {var:1}.', 'vars' => pg_format_number((int) $counts['bookings'], 0)));
    }

    if ((int) ($counts['visits'] ?? 0) > 0) {
        $told[] = lang(array('string' => 'Customer visits ahead with this person, which stay as they are: {var:1}.', 'vars' => pg_format_number((int) $counts['visits'], 0)));
    }

    return $told;
}

/**
 * What the save says once it has disabled an account: what the account
 * leaves, and where its address is still a recipient of the site's e-mails,
 * which go on to it. '' for nothing. Plain text. Pure.
 *
 * @param int[] $counts     pg_user_left_behind()
 * @param array $recipients pg_mail_recipients_left() of its address
 * @return string
 */
function pg_user_disabled_text(array $counts, array $recipients)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');

    return implode(' ', array_merge(pg_user_disabled_sentences($counts), pg_mail_recipients_left_lines($recipients)));
}

/**
 * The way to the bookings ahead of an account just disabled: the agenda's
 * list from the first of them on, kept to the person. Edit User is opened by
 * managers and above, who all see the agenda.
 *
 * @param int $user_id
 * @return string HTML, '' without a booking ahead
 */
function pg_user_bookings_link($user_id)
{
    if (!pg_booking_ready()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_settings.php');

    $staff_id = (int) db_value("SELECT id FROM booking_staff WHERE user_id = '" . (int) $user_id . "'");
    $rows = ($staff_id > 0) ? pg_booking_settings_ahead_rows($staff_id, time()) : array();

    return $rows
        ? '<a href="' . h(pg_booking_agenda_link(array('view' => 'list', 'date' => date('Y-m-d', (int) $rows[0]['start_at']), 'staff' => $staff_id))) . '">' . h(lang('Open the bookings')) . '</a>'
        : '';
}

/**
 * What the API answers of the bookings ahead when it disables an account: the
 * sentence Edit User says, for an owner who sees the person's bookings on the
 * agenda and a key that may read bookings. Plain text.
 *
 * @param int      $user_id
 * @param array    $owner  id, role
 * @param string[] $scopes of the key
 * @return string '' for nothing to tell
 */
function pg_user_disabled_bookings_told($user_id, $owner, $scopes)
{
    if (!in_array('bookings:read', (array) $scopes, true) || !pg_booking_ready()) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

    $staff_id = (int) db_value("SELECT id FROM booking_staff WHERE user_id = '" . (int) $user_id . "'");

    return pg_booking_agenda_scope_allows(pg_booking_agenda_user_scope($owner), $staff_id)
        ? implode(' ', pg_user_disabled_sentences(array('bookings' => pg_user_left_behind($user_id)['bookings'])))
        : '';
}

/**
 * The question before an account is disabled, '' when there is nothing to
 * tell. Plain text. Pure.
 *
 * @param int[] $counts pg_user_left_behind()
 * @param array $has    pg_user_still_has()
 * @return string
 */
function pg_user_disable_question(array $counts, array $has)
{
    $told = pg_user_disabled_sentences($counts);
    $still_has = pg_user_still_has_text($has, 'disable');

    if ($still_has !== '') {
        $told[] = $still_has;
    }

    return $told ? lang('Disable this account?') . ' ' . implode(' ', $told) : '';
}
