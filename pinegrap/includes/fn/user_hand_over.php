<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Hand over the work" on Edit User (user_hand_over.php): the open tasks and
 * the customer visits ahead of one person go to one colleague. What the
 * person holds is read by the conditions of user_left_behind.php; each task
 * and visit is written by the functions its own form uses, so rights, history,
 * webhooks and flows are those of a change by hand. The two people are told
 * once (includes/workspace/work_handed.php), not once a task.
 *
 * A record that cannot go stays with the person and is counted with its
 * reason. A long list goes on in several requests from the record it reached.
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

// How long one request hands records over, in seconds; one record is always
// done.
define('PG_USER_HAND_OVER_SECONDS', 8);

/**
 * The colleagues the work of a person may go to: members of the team other
 * than the person, whom the editor may give work to. Somebody disabled,
 * outside the team or a guest is not among them.
 *
 * @param array $viewer ws_viewer() of the editor
 * @param int   $person_id
 * @return string[] user id => name
 */
function pg_user_hand_over_colleagues($viewer, $person_id)
{
    $out = array();

    foreach (ws_team_members() as $member) {
        if (((int) $member['id'] !== (int) $person_id) && ws_can_assign_to($viewer, array((int) $member['id']))) {
            $out[(int) $member['id']] = (string) $member['name'];
        }
    }

    return $out;
}

/**
 * A hand-over about to start. Pure.
 *
 * @param int      $to
 * @param string[] $kinds of tasks, visits
 * @return array to, kinds, done (kind => how many went), stays (kind =>
 *               reason => how many), left (visit => reason), after (kind =>
 *               the last record looked at), more
 */
function pg_user_hand_over_state($to, array $kinds)
{
    return array(
        'to'    => (int) $to,
        'kinds' => array_values(array_intersect(array('tasks', 'visits'), $kinds)),
        'done'  => array('tasks' => 0, 'visits' => 0),
        'stays' => array('tasks' => array(), 'visits' => array()),
        'left'  => array(),
        'after' => array('tasks' => 0, 'visits' => 0),
        'more'  => true,
    );
}

/**
 * Hands records over until none is left or the time is up. The state is
 * brought up to date after every record, so what a cut request did is kept.
 *
 * @param array    $viewer    ws_viewer() of the editor
 * @param int      $person_id
 * @param array    $state     pg_user_hand_over_state(), by reference
 * @param float    $until     microtime(true) to stop at
 * @param callable $tell      (kind, start of a visit) after each record that went
 */
function pg_user_hand_over_run($viewer, $person_id, array &$state, $until, $tell)
{
    $queries = pg_user_left_behind_queries($person_id, true);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $colleague = ws_change_viewer_for_id($state['to']);
    $ids = array('tasks' => 't.id', 'visits' => 'e.id');
    $looked = false;

    ws_task_given_hold(true);
    ws_task_taken_hold(true);

    foreach ($state['kinds'] as $kind) {
        $query = $queries[$kind];
        $id = $ids[$kind];

        if (!pg_schema_has($query[0], $query[1])) {
            continue;
        }

        foreach ((array) db_values('SELECT ' . $id . ' ' . $query[2] . ' AND ' . $id . " > '" . (int) $state['after'][$kind] . "' ORDER BY " . $id) as $record_id) {
            // At least one record a request, however short its time.
            if ($looked && (microtime(true) >= $until)) {
                break 2;
            }

            $looked = true;

            $record_id = (int) $record_id;

            // Finished, moved or given to somebody else since the list was read.
            $record = db_item('SELECT ' . (($kind === 'visits') ? 'e.*' : 't.id') . ' ' . $query[2] . ' AND ' . $id . " = '" . $record_id . "'");
            $reason = !is_array($record) ? null : (($kind === 'visits')
                ? pg_user_hand_over_visit($viewer, $person_id, $colleague, $record)
                : pg_user_hand_over_task($viewer, $person_id, $colleague, $record_id));

            if ($reason === '') {
                $state['done'][$kind]++;
                call_user_func($tell, $kind, ($kind === 'visits') ? (int) $record['starts_at'] : 0);
            } elseif ($reason !== null) {
                $state['stays'][$kind][$reason] = ($state['stays'][$kind][$reason] ?? 0) + 1;

                if ($kind === 'visits') {
                    $state['left'][$record_id] = $reason;
                }
            }

            $state['after'][$kind] = $record_id;
        }
    }

    $state['more'] = pg_user_hand_over_more($queries, $ids, $state);

    ws_task_taken_hold(false);
    ws_task_given_hold(false);
}

/**
 * Is there a record no request has looked at yet?
 *
 * @param array    $queries pg_user_left_behind_queries()
 * @param string[] $ids     kind => its id column
 * @param array    $state
 * @return bool
 */
function pg_user_hand_over_more($queries, $ids, $state)
{
    foreach ($state['kinds'] as $kind) {
        if (pg_schema_has($queries[$kind][0], $queries[$kind][1])
            && db_value('SELECT ' . $ids[$kind] . ' ' . $queries[$kind][2] . ' AND ' . $ids[$kind] . " > '" . (int) $state['after'][$kind] . "' LIMIT 1")) {
            return true;
        }
    }

    return false;
}

/**
 * One task: the person goes off it and the colleague on it; whoever else is
 * on it stays.
 *
 * @param array $viewer
 * @param int   $person_id
 * @param array $colleague ws_viewer() of the colleague
 * @param int   $task_id
 * @return string '' when it went, else why it stays: unseen (the editor does
 *                not see it), channel (the colleague does not read its
 *                channel), away (on its days), refused
 */
function pg_user_hand_over_task($viewer, $person_id, $colleague, $task_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $task = ws_task($task_id);
    $people = ws_task_assignee_ids($task_id);

    if (!is_array($task) || !ws_can_see_task($viewer, $task, $people)) {
        return 'unseen';
    }

    // As somebody of the team: a private channel the editor opened for
    // inspection is not thereby open to the colleague (ws_audit_open()).
    if (((int) $task['channel_id'] > 0) && !in_array($colleague['id'], $people, true)
        && !ws_can_read_channel(array('role' => 3) + $colleague, ws_channel($task['channel_id']))) {
        return 'channel';
    }

    $after = array_values(array_unique(array_merge(array_diff($people, array((int) $person_id)), array((int) $colleague['id']))));

    // The task form asks before it gives a task to somebody away on its days;
    // here nobody is asked, so such a task stays for the form. Days that have
    // passed are no reason.
    $days = ws_task_window($task);

    if (($days !== null) && ($days[1] >= date('Y-m-d')) && ws_task_handover($viewer, $task, $after)['hard']) {
        return 'away';
    }

    $result = ws_task_update($viewer, $task, array('assignees' => $after));

    return $result['ok'] ? '' : 'refused';
}

/**
 * One customer visit: the same, with the colleague's own calendar asked.
 *
 * @param array $viewer
 * @param int   $person_id
 * @param array $colleague ws_viewer() of the colleague
 * @param array $visit     a ws_events row
 * @return string '' when it went, else why it stays: customer (the colleague
 *                may not open the contact), day_off, clash, refused
 */
function pg_user_hand_over_visit($viewer, $person_id, $colleague, $visit)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    $people = ws_event_named_ids($visit['id']);
    $contact_id = (int) ($visit['contact_id'] ?? 0);

    if (!in_array($colleague['id'], $people, true)) {
        if (($contact_id > 0) && !ws_viewer_contacts_open($colleague, array($contact_id))) {
            return 'customer';
        }

        $clash = pg_user_hand_over_clash($visit, $colleague['id'],
            ws_events_between(date('Y-m-d', (int) $visit['starts_at']), date('Y-m-d', (int) $visit['ends_at'])),
            ws_user_department_ids($colleague['id']), (int) ws_capacity($colleague['id'])['workdays'], pg_user_hand_over_booked($visit, $colleague['id']));

        if ($clash !== '') {
            return $clash;
        }
    }

    $all_day = ((int) $visit['all_day'] === 1);

    // The whole item, as the plan form sends it; the customer and the call's
    // address are kept when they are not sent.
    $result = ws_event_save($viewer, array(
        'id'            => (int) $visit['id'],
        'kind'          => (string) $visit['kind'],
        'scope'         => (string) $visit['scope'],
        'department_id' => (int) $visit['department_id'],
        'people'        => array_values(array_unique(array_merge(array_diff($people, array((int) $person_id)), array((int) $colleague['id'])))),
        'title'         => (string) $visit['title'],
        'note'          => (string) $visit['note'],
        'start'         => date('Y-m-d', (int) $visit['starts_at']),
        'end'           => date('Y-m-d', (int) $visit['ends_at']),
        'start_time'    => $all_day ? '' : date('H:i', (int) $visit['starts_at']),
        'end_time'      => $all_day ? '' : date('H:i', (int) $visit['ends_at']),
        'all_day'       => $all_day ? 1 : 0,
    ));

    return $result['ok'] ? '' : 'refused';
}

/**
 * What of a colleague's calendar stands against a visit: a day they do not
 * work (a leave, a holiday, their week) or something of theirs at the same
 * time. An item for a whole department or the company that has no hour takes
 * nobody's time. Pure.
 *
 * @param array   $visit       a ws_events row
 * @param int     $user_id     the colleague
 * @param array[] $events      ws_events_between() of the visit's days
 * @param int[]   $departments the colleague's
 * @param int     $workdays    ws_capacity()'s mask
 * @param bool    $booked      a customer's booking with them falls on it
 * @return string day_off, clash or ''
 */
function pg_user_hand_over_clash($visit, $user_id, $events, $departments, $workdays, $booked)
{
    $from = date('Y-m-d', (int) $visit['starts_at']);
    $to = date('Y-m-d', (int) $visit['ends_at']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    foreach (ws_days($from, $to) as $date) {
        if (!ws_is_workday($date, $workdays)) {
            return 'day_off';
        }
    }

    if (ws_plan_off_days($events, $user_id, $departments, $from, $to)) {
        return 'day_off';
    }

    foreach ($events as $event) {
        if (((int) $event['id'] !== (int) $visit['id']) && ws_event_applies($event, $user_id, $departments)
            && (((int) $event['all_day'] !== 1) || ($event['scope'] === 'people'))
            && ((int) $event['starts_at'] < (int) $visit['ends_at']) && ((int) $event['ends_at'] > (int) $visit['starts_at'])) {
            return 'clash';
        }
    }

    return $booked ? 'clash' : '';
}

/**
 * Does a customer's booking with a person fall on a visit?
 *
 * @param array $visit a ws_events row
 * @param int   $user_id
 * @return bool
 */
function pg_user_hand_over_booked($visit, $user_id)
{
    $query = pg_user_left_behind_queries($user_id, true)['bookings'];

    return pg_schema_has($query[0], $query[1])
        && (bool) db_value('SELECT bookings.id ' . $query[2] . " AND bookings.start_at < '" . (int) $visit['ends_at'] . "' AND bookings.end_at > '" . (int) $visit['starts_at'] . "' LIMIT 1");
}

/**
 * Why records stay, in words. Plain text. Pure.
 *
 * @param string $kind   tasks or visits
 * @param string $reason
 * @param string $name   the colleague's
 * @return string
 */
function pg_user_hand_over_reason($kind, $reason, $name)
{
    $words = ($kind === 'tasks') ? array(
        'unseen'  => 'In channels you are not in. Somebody of the channel can give them away.',
        'channel' => 'In channels {var:1} is not in. Add {var:1} to the channel first.',
        'away'    => '{var:1} is away on the days of these tasks. Give them from the task itself, which asks first.',
    ) : array(
        'customer' => '{var:1} may not open this customer',
        'day_off'  => '{var:1} does not work on this day',
        'clash'    => '{var:1} has something else at this time',
    );

    return lang(array('string' => $words[$reason] ?? 'It could not be changed.', 'vars' => (string) $name));
}

/**
 * The line of the site log for what one request handed over, '' for nothing.
 *
 * @param string $from
 * @param string $to
 * @param int[]  $done kind => how many
 * @return string
 */
function pg_user_hand_over_log($from, $to, array $done)
{
    return (($done['tasks'] + $done['visits']) > 0)
        ? lang(array('string' => 'work of user ({var:1}) was handed over to {var:2}: {var:3} tasks, {var:4} customer visits', 'vars' => array($from, $to, (int) $done['tasks'], (int) $done['visits'])))
        : '';
}

/**
 * The sentence the questions before a deletion and before disabling end
 * with; its last words are the link. Plain text. Pure.
 *
 * @param string $way address of the screen, '' where nothing can be handed over
 * @return string
 */
function pg_user_hand_over_sentence($way)
{
    return ($way !== '') ? lang('The open tasks and the customer visits can go to a colleague first:') . ' ' . lang('Hand over the work') : '';
}
