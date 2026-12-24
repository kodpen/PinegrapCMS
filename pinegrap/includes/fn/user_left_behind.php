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
