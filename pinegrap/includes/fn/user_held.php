<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The records behind the counts Edit User's questions name before an account
 * is deleted or disabled (user_left_behind.php): where each count leads, and
 * the rows of the screen it opens (user_held.php). Open tasks lead to My
 * Tasks, kept to the person. Notes and tables only the person can open lead
 * nowhere. A record the editor cannot open stands in the list without its
 * name, so the list holds as many rows as the count says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');

/**
 * The account a screen about a person's work is opened for (id in the
 * address or the form), under the rule of Edit User: the record is there and
 * its role is below the editor's. Anything else ends the request.
 *
 * @param mixed $id
 * @param array $user the editor, validate_user()
 * @return array user_id, user_username, user_role
 */
function pg_user_held_account($id, $user)
{
    $id = is_scalar($id) ? (int) $id : 0;
    $person = ($id > 0) ? db_item("SELECT user_id, user_username, user_role FROM user WHERE user_id = '" . $id . "'") : null;
    $back = ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.';

    if (!is_array($person) || empty($person)) {
        output_error(lang('Record not found.') . $back, 404);
    }

    if (((int) $user['role'] > 0) && ((int) $user['role'] >= (int) $person['user_role'])) {
        log_activity(lang('access denied because user does not have access to edit user'), $_SESSION['sessionusername']);
        output_error(lang('Access denied') . '.' . $back);
    }

    return $person;
}

/**
 * The kinds the screen lists, in the order its filter offers them.
 *
 * @return string[] kind => name
 */
function pg_user_held_kinds()
{
    return array(
        'bookings'  => lang('Bookings ahead'),
        'visits'    => lang('Customer visits ahead'),
        'flows'     => lang('Running flows'),
        'named'     => lang('Flows of other people that name this person'),
        'waiting'   => lang('Scheduled messages and actions'),
        'campaigns' => lang('Scheduled campaigns'),
        'keys'      => lang('Applications (Site API)'),
    );
}

/**
 * The editor in the Workspace, null outside its team or without its tables.
 *
 * @param array $user validate_user()
 * @return array|null ws_viewer()
 */
function pg_user_held_viewer($user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');

    $viewer = pg_user_ws_load() ? ws_viewer($user) : null;

    return !empty($viewer['member']) ? $viewer : null;
}

/**
 * May this editor open the list of a kind? Edit User is open to managers and
 * above, who reach bookings, campaigns and applications; the Workspace's
 * records are for its team, and its calendar and messages need it switched
 * on, while flows run without it. Pure.
 *
 * @param string $kind
 * @param bool   $member the editor is in the team
 * @param bool   $on     the Workspace is switched on
 * @return bool
 */
function pg_user_held_open($kind, $member, $on)
{
    if (in_array($kind, array('flows', 'named'), true)) {
        return $member;
    }

    return in_array($kind, array('visits', 'waiting', 'tasks'), true) ? ($member && $on) : in_array($kind, array('bookings', 'campaigns', 'keys'), true);
}

/**
 * Where each count of an account leads, and how many of its open tasks stand
 * in channels the editor is not in.
 *
 * @param int   $user_id
 * @param int[] $counts pg_user_left_behind()
 * @param array $user   the editor, validate_user()
 * @return array ways (kind => address), hidden (kind => int), hand_over (the
 *               address of "Hand over the work", '' where nothing can go)
 */
function pg_user_held_ways($user_id, array $counts, $user)
{
    $viewer = pg_user_held_viewer($user);
    $on = ($viewer !== null) && ws_enabled();
    $out = array('ways' => array(), 'hidden' => array(), 'hand_over' => '');

    foreach ($counts as $kind => $count) {
        if (((int) $count <= 0) || !pg_user_held_open($kind, $viewer !== null, $on)) {
            continue;
        }

        if ($kind !== 'tasks') {
            $out['ways'][$kind] = 'user_held.php?id=' . (int) $user_id . '&kind=' . $kind;
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_people.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
        $seen = ws_my_tasks_person_count($viewer, $user_id);
        $out['hidden']['tasks'] = max(0, (int) $count - $seen);

        if ($seen > 0) {
            $out['ways']['tasks'] = 'workspace_tasks.php?person=' . (int) $user_id . '&agents=1';
        }
    }

    if ((int) ($counts['records'] ?? 0) > 0) {
        $records_way = pg_user_edited_records_link($user_id, (int) $counts['records'], $user);

        if ($records_way !== '') {
            $out['ways']['records'] = $records_way;
        }
    }

    if (isset($out['ways']['tasks']) || isset($out['ways']['visits'])) {
        $out['hand_over'] = 'user_hand_over.php?id=' . (int) $user_id;
    }

    return $out;
}

/**
 * The address of the Submitted Forms list on the records whose Form Editor a
 * person is, where one press gives them all to a colleague. Its filter finds
 * a part of a username ("ali" also finds "alice"), so there is a way only
 * when it holds all of the person's records and nobody else's.
 *
 * @param int   $user_id
 * @param int   $count  how many there are, pg_user_left_behind()
 * @param array $viewer id, role, manage_forms
 * @return string a URL relative to the panel's directory, '' for none
 */
function pg_user_edited_records_link($user_id, $count, $viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_list.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_shown_records.php');

    $user_id = (int) $user_id;
    $username = (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $user_id . "'");
    $forms = pg_user_shown_records_read("SELECT page_id, MIN(submitted_timestamp) AS oldest FROM forms WHERE form_editor_user_id = '" . $user_id . "' GROUP BY page_id + 0");

    if (($user_id <= 0) || ($username === '') || !$forms) {
        return '';
    }

    // Field filters left on the list would narrow it further.
    $left = preg_grep('/^form_field_/', array_keys((array) ($_SESSION['software']['forms']['view_submitted_forms'] ?? array())));
    $url = pg_user_shown_records_url(array('form_editor' => $username, 'status' => '') + array_fill_keys($left, ''),
        array_map('intval', array_column($forms, 'page_id')), min(array_map('intval', array_column($forms, 'oldest'))), time());
    $list = pg_user_shown_records_list($url, $viewer);
    $row = pg_user_shown_records_read("SELECT SUM(CASE WHEN forms.form_editor_user_id = '" . $user_id . "' THEN 1 ELSE 0 END) AS own, COUNT(*) AS found "
        . $list['from'] . ' ' . $list['where'], $list['params']);

    return ($row && ((int) $row[0]['own'] === (int) $count) && ((int) $row[0]['found'] === (int) $count)) ? $url : '';
}

/**
 * The records of a kind, each as a row of the screen.
 *
 * @param string     $kind
 * @param int        $user_id
 * @param array|null $viewer pg_user_held_viewer()
 * @return array[] id, name, url ('' when it does not open), at (Unix, 0 for
 *                 no time), owner (an account's id, 0 for none)
 */
function pg_user_held_rows($kind, $user_id, $viewer)
{
    $id = (int) $user_id;
    $query = pg_user_left_behind_queries($id, $viewer !== null)[$kind] ?? null;

    if (($query !== null) && !pg_schema_has($query[0], $query[1])) {
        return array();
    }

    $read = function ($columns, $order) use ($query) {
        return (array) db_items('SELECT ' . $columns . ' ' . $query[2] . ' ORDER BY ' . $order);
    };
    $row = function ($record_id, $name, $url, $at = 0, $owner = 0) {
        return array('id' => (int) $record_id, 'name' => (string) $name, 'url' => (string) $url, 'at' => (int) $at, 'owner' => (int) $owner);
    };
    $rows = array();

    switch ($kind) {
        case 'bookings':
            $services = array_column((array) db_items('SELECT id, name FROM booking_services'), 'name', 'id');

            foreach ($read('bookings.id, bookings.name, bookings.service_id, bookings.start_at', 'bookings.start_at, bookings.id') as $item) {
                $rows[] = $row($item['id'], implode(' · ', array_filter(array((string) ($services[$item['service_id']] ?? ''), (string) $item['name']), 'strlen')), 'edit_booking.php?id=' . (int) $item['id'], $item['start_at']);
            }
            break;

        case 'visits':
            foreach ($read('e.id, e.title, e.starts_at', 'e.starts_at, e.id') as $item) {
                $rows[] = $row($item['id'], $item['title'], 'workspace_calendar.php?month=' . date('Y-m', (int) $item['starts_at']) . '&event=' . (int) $item['id'], $item['starts_at']);
            }
            break;

        case 'flows':
        case 'named':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_people.php');

            foreach (($kind === 'named') ? ws_flows_naming($id) : $read('id, owner_id, channel_id, name, status', 'name, id') as $item) {
                $opens = (ws_flow_access($viewer, $item) !== '');
                $rows[] = $row($item['id'], $opens ? $item['name'] : lang('A flow you cannot open'), $opens ? 'workspace_flows.php?flow=' . (int) $item['id'] : '', 0, $item['owner_id']);
            }
            break;

        case 'waiting':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

            foreach ($read('id, name, channel_id, message_id, next_run_at', 'next_run_at, id') as $item) {
                $channel_id = (int) $item['channel_id'];

                if (($channel_id > 0) && !ws_can_read_channel($viewer, ws_channel($channel_id))) {
                    $rows[] = $row($item['id'], lang('In a channel you are not in'), '', $item['next_run_at']);
                    continue;
                }

                $rows[] = $row($item['id'], $item['name'], ($channel_id > 0) ? 'workspace.php?channel=' . $channel_id . (((int) $item['message_id'] > 0) ? '&message=' . (int) $item['message_id'] : '') : '', $item['next_run_at']);
            }
            break;

        case 'campaigns':
            // The ids of the two tables stay apart: even e-mail, odd SMS.
            foreach ((array) db_items(pg_user_scheduled_campaigns_sql('email_campaigns', 'last_modified_user_id', 'created_user_id', $id, 'id, subject, start_time') . ' ORDER BY start_time, id') as $item) {
                $rows[] = $row(2 * (int) $item['id'], $item['subject'], 'edit_email_campaign.php?id=' . (int) $item['id'], ((string) $item['start_time'] > '1971') ? strtotime($item['start_time']) : 0);
            }

            if (pg_schema_has('sms_campaigns', 'updated_by')) {
                foreach ((array) db_items(pg_user_scheduled_campaigns_sql('sms_campaigns', 'updated_by', 'created_by', $id, 'id, name, start_at') . ' ORDER BY start_at, id') as $item) {
                    $rows[] = $row(2 * (int) $item['id'] + 1, $item['name'], 'edit_sms_campaign.php?id=' . (int) $item['id'], $item['start_at']);
                }
            }
            break;

        case 'keys':
            foreach ($read('id, name', 'name, id') as $item) {
                $rows[] = $row($item['id'], $item['name'], 'api_settings.php');
            }
            break;
    }

    return $rows;
}
