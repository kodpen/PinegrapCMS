<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What still hangs on a panel account when it is deleted: the running flows
 * and waiting messages that stop with it, the open tasks given to it, its
 * application keys, and the notes and tables only it could open. Edit User
 * names them in the question its Delete asks, and the user list's Delete in
 * its notice, as nothing else says why they stopped.
 *
 * And what a customer still has with the shop: a running subscription, store
 * credit, reward points. The questions before an account is deleted or
 * disabled name it; they tell, and stop nothing.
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
 * Counts what hangs on an account, by kind; a kind whose table is not there
 * counts nothing.
 *
 * @param int $user_id
 * @return int[] bookings, flows, waiting, tasks, keys, notes, tables
 */
function pg_user_left_behind($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
    $workspace = pg_user_ws_load();
    $id = (int) $user_id;
    $queries = array(
        'bookings' => array('booking_staff', 'user_id', "SELECT COUNT(*) FROM bookings INNER JOIN booking_staff ON booking_staff.id = bookings.staff_id
            WHERE booking_staff.user_id = '" . $id . "' AND bookings.status IN ('requested', 'confirmed') AND bookings.end_at > '" . time() . "'"),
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
        'flows'   => 'running flows that stop: {var:1}',
        'waiting' => 'scheduled messages and actions that will not run: {var:1}',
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
 * @return string SQL list
 */
function pg_user_running_subscriptions_sql()
{
    return "status IN ('active', 'past_due', 'paused')";
}

/**
 * What a customer still has with the shop. The credit and the points are
 * read by the readers My Account uses; a subscription's amount is in the
 * currency it is kept in, the credit in the base currency.
 *
 * @param int $user_id
 * @return array subscriptions (string[], an amount each), credit (text, ''
 *               for none), points (int)
 */
function pg_user_still_has($user_id)
{
    $id = (int) $user_id;
    $subscriptions = array();

    if (($id > 0) && pg_subscriptions_ready()) {
        foreach ((array) db_items("SELECT amount, currency FROM subscriptions WHERE user_id = '" . $id . "' AND " . pg_user_running_subscriptions_sql() . ' ORDER BY id') as $row) {
            $subscriptions[] = trim(pg_format_number((int) $row['amount'] / 100, 2) . ' ' . $row['currency']);
        }
    }

    $credit = pg_credit_balance($id);

    return array(
        'subscriptions' => $subscriptions,
        'credit'        => ($credit > 0) ? pg_money_text($credit / 100, BASE_CURRENCY_SYMBOL) : '',
        'points'        => pg_credit_account_points($id),
    );
}

/**
 * How many of several people still have a running subscription, store credit
 * or reward points. The people who may have some are found in one read each,
 * then asked with the readers of one person.
 *
 * @param int[] $user_ids
 * @return int[] subscriptions, credit, points
 */
function pg_user_still_have(array $user_ids)
{
    $counts = array('subscriptions' => 0, 'credit' => 0, 'points' => 0);
    $ids = implode(',', array_filter(array_map('intval', $user_ids)));

    if ($ids === '') {
        return $counts;
    }

    if (pg_subscriptions_ready()) {
        $counts['subscriptions'] = (int) db_value('SELECT COUNT(DISTINCT user_id) FROM subscriptions WHERE user_id IN (' . $ids . ') AND ' . pg_user_running_subscriptions_sql());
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

    return $counts;
}

/**
 * Where a subscription is cancelled, said after one is named.
 *
 * @return string
 */
function pg_user_still_has_cancel_hint()
{
    return ' ' . lang('A subscription is cancelled on the Subscriptions screen.');
}

/**
 * What a customer still has, in words, '' for nothing. Plain text. Pure.
 *
 * @param array  $has    pg_user_still_has()
 * @param string $action 'delete' or 'disable'
 * @return string
 */
function pg_user_still_has_text(array $has, $action)
{
    $deleted = ($action === 'delete');
    $subscriptions = (array) ($has['subscriptions'] ?? array());
    $parts = array();

    if ($subscriptions) {
        $parts[] = lang(array('string' => 'running subscriptions, which go on being charged: {var:1}', 'vars' => pg_format_number(count($subscriptions), 0) . ' (' . implode(', ', $subscriptions) . ')'));
    }

    if ((string) ($has['credit'] ?? '') !== '') {
        $parts[] = lang(array('string' => $deleted ? 'store credit, which is voided: {var:1}' : 'store credit, which is kept: {var:1}', 'vars' => $has['credit']));
    }

    if ((int) ($has['points'] ?? 0) > 0) {
        $parts[] = lang(array('string' => $deleted ? 'reward points, which are lost: {var:1}' : 'reward points, which are kept: {var:1}', 'vars' => pg_format_number((int) $has['points'], 0)));
    }

    return $parts
        ? lang(array('string' => 'What the person still has: {var:1}.', 'vars' => implode('; ', $parts))) . ($subscriptions ? pg_user_still_has_cancel_hint() : '')
        : '';
}

/**
 * The same of several people about to be deleted. Plain text. Pure.
 *
 * @param int[] $counts pg_user_still_have()
 * @return string
 */
function pg_user_still_have_text(array $counts)
{
    $labels = array(
        'subscriptions' => 'a running subscription, which goes on being charged: {var:1}',
        'credit'        => 'store credit, which is voided: {var:1}',
        'points'        => 'reward points, which are lost: {var:1}',
    );
    $parts = array();

    foreach ($labels as $kind => $label) {
        if ((int) ($counts[$kind] ?? 0) > 0) {
            $parts[] = lang(array('string' => $label, 'vars' => pg_format_number((int) $counts[$kind], 0)));
        }
    }

    return $parts
        ? lang(array('string' => 'Selected people who still have {var:1}.', 'vars' => implode('; ', $parts))) . (!empty($counts['subscriptions']) ? pg_user_still_has_cancel_hint() : '')
        : '';
}

/**
 * What the users list's Delete Selected adds to its question: one person's
 * things by amount, several people's by how many have them. Who the deletion
 * would skip (delete_users.php) is left out: one's own account and a role
 * the editor may not delete.
 *
 * @param array $editor   the signed-in user: id, role
 * @param int[] $user_ids the selected users
 * @return string plain text, '' for nothing
 */
function pg_user_delete_selected_question($editor, array $user_ids)
{
    $ids = implode(',', array_filter(array_map('intval', $user_ids)));

    if ($ids === '') {
        return '';
    }

    $ids = db_values('SELECT user_id FROM user WHERE user_id IN (' . $ids . ") AND user_id != '" . (int) $editor['id'] . "'"
        . (((int) $editor['role'] === 0) ? '' : " AND user_role > '" . (int) $editor['role'] . "'"));

    if (count($ids) === 1) {
        return pg_user_still_has_text(pg_user_still_has((int) $ids[0]), 'delete');
    }

    return pg_user_still_have_text(pg_user_still_have($ids));
}

/**
 * The question before an account is disabled, '' when there is nothing to
 * tell. Its flows, its scheduled messages and its applications wait until it
 * is enabled again; tasks, notes and tables stay as they are. Plain text.
 * Pure.
 *
 * @param int[] $counts pg_user_left_behind()
 * @param array $has    pg_user_still_has()
 * @return string
 */
function pg_user_disable_question(array $counts, array $has)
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

    if ((int) ($counts['bookings'] ?? 0) > 0) {
        $told[] = lang(array('string' => 'Bookings ahead with this person, which stay as they are: {var:1}.', 'vars' => pg_format_number((int) $counts['bookings'], 0)));
    }

    $still_has = pg_user_still_has_text($has, 'disable');

    if ($still_has !== '') {
        $told[] = $still_has;
    }

    return $told ? lang('Disable this account?') . ' ' . implode(' ', $told) : '';
}
