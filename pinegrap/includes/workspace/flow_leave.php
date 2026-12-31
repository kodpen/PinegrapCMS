<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - leaving a flow: rules kept on the flow's graph ("leave"), each
 * one event that names a person or a record. A run about a record (its
 * subject_type and subject_id) ends when such an event arrives for the same
 * contact or record: its open boxes are skipped and its status becomes
 * "left", neither completed nor failed. A run keeps the rules of the version
 * it follows; a run about no record never leaves. A start waits in the queue,
 * so an event that came between it and the run is looked up as the run is
 * written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The most leave rules a flow holds. */
define('WS_FLOW_MAX_LEAVE', 10);

/** The most open runs one event ends, per thing it names. */
define('WS_FLOW_LEAVE_RUNS', 200);

/** The most events read for one that came before the run was written. */
define('WS_FLOW_LEAVE_MISSED', 1000);

/* ---------------------------------------------------------------------------
   The rules (pure)
   --------------------------------------------------------------------------- */

/**
 * The leave rules as the graph keeps them: each {event}, an event's name
 * once, in the order written; anything else dropped. Pure.
 *
 * @param mixed $leave
 * @return array[] event
 */
function ws_flow_leave_normalize($leave)
{
    $out = array();
    $seen = array();

    foreach (is_array($leave) ? $leave : array() as $rule) {
        $event = is_array($rule) ? trim((string) ($rule['event'] ?? '')) : '';

        if (!preg_match('/^[a-z][a-z0-9_.]{0,47}$/', $event) || isset($seen[$event])) {
            continue;
        }

        $seen[$event] = true;
        $out[] = array('event' => $event);
    }

    return $out;
}

/**
 * The events a run may leave on, from the catalogue: those about a person
 * or a record. Left out: an event about nothing or a channel, one kept only
 * while a start names it (it would never arrive), and the workspace's own,
 * kept only while something waits for them. Pure.
 *
 * @param array    $catalog   ws_events_catalog()
 * @param string[] $on_demand pg_event_workspace_on_demand()
 * @param string[] $own       ws_events_own()
 * @return string[]
 */
function ws_flow_leave_offered($catalog, $on_demand, $own)
{
    $out = array();

    foreach ((array) $catalog as $event => $info) {
        $record = (string) ($info['record'] ?? '');

        if (($record === '') || ($record === 'channel') || in_array((string) $event, (array) $on_demand, true) || in_array((string) $event, (array) $own, true)) {
            continue;
        }

        $out[] = (string) $event;
    }

    return $out;
}

/**
 * What an event names, as a run's subject is kept: the contact of its
 * person first (the record's own when it is a contact, the payload's
 * contact_id, else the one $contact_of finds for the record), then the
 * record. Pure but for $contact_of.
 *
 * @param string   $event
 * @param array    $payload
 * @param callable $contact_of (type, id) => contact id, 0 for none
 * @return array[] [type, id] pairs, none for an event about nothing
 */
function ws_flow_leave_subjects($event, $payload, $contact_of)
{
    $payload = (array) $payload;
    list($type, $id) = ws_events_record_of((string) $event, $payload);
    $id = (int) $id;

    if (($type === '') || ($id <= 0)) {
        return array();
    }

    if ($type === 'contact') {
        return array(array('contact', $id));
    }

    $contact = (int) ($payload['contact_id'] ?? 0);

    if ($contact <= 0) {
        $contact = (int) call_user_func($contact_of, (string) $type, $id);
    }

    return ($contact > 0) ? array(array('contact', $contact), array((string) $type, $id)) : array(array((string) $type, $id));
}

/**
 * The subject a run an event started is about: the first thing the event
 * names, ['', 0] for none. Pure but for $contact_of.
 *
 * @param string   $event
 * @param array    $payload
 * @param callable $contact_of
 * @return array type, id
 */
function ws_flow_leave_run_subject($event, $payload, $contact_of)
{
    if ((string) $event === '') {
        return array('', 0);
    }

    $subjects = ws_flow_leave_subjects($event, $payload, $contact_of);

    return empty($subjects) ? array('', 0) : $subjects[0];
}

/**
 * Which rule of a run an event matches: the first naming it, -1 for none.
 * An event a flow's box caused (it carries a chain depth) matches none, so
 * a run never ends itself through what it does. Pure.
 *
 * @param mixed  $leave   the rules of the run's version
 * @param string $event
 * @param array  $payload
 * @return int
 */
function ws_flow_leave_rule($leave, $event, $payload)
{
    if (((int) ($payload['_depth'] ?? 0) > 0) || ws_events_untracked($payload)) {
        return -1;
    }

    foreach (ws_flow_leave_normalize($leave) as $index => $rule) {
        if ($rule['event'] === (string) $event) {
            return $index;
        }
    }

    return -1;
}

/**
 * Whether an event is about another booking than the one a run follows. A
 * run started by a booking that is still open leaves on what happens to that
 * booking: a person with two visits ahead cancels one and is still reminded
 * of the other. A new booking, and any event once the run's own booking is
 * done or cancelled, counts for the person. Pure.
 *
 * @param array  $context ws_flow_run_context() of the run
 * @param string $event
 * @param array  $payload
 * @return bool
 */
function ws_flow_leave_other_booking($context, $event, $payload)
{
    return in_array((string) ($context['event'] ?? ''), array('booking.created', 'booking.confirmed', 'booking.rescheduled'), true)
        && in_array((string) $event, array('booking.confirmed', 'booking.rescheduled', 'booking.cancelled', 'booking.completed'), true)
        && ((int) ($context['event_payload']['id'] ?? 0) !== (int) ($payload['id'] ?? 0));
}

/**
 * The number of the event that started a run (ws_events_in.id), from the
 * mark its start carries (_event, ws_events_start()). Pure.
 *
 * @param array $payload
 * @return int 0 for none
 */
function ws_flow_leave_start_event_id($payload)
{
    $mark = ((array) $payload)['_event'] ?? '';

    return (is_string($mark) && preg_match('/^([1-9][0-9]*)-[0-9]+$/', $mark, $match)) ? (int) $match[1] : 0;
}

/**
 * The first of some events that takes a run out of its flow: a rule names it
 * and it is about what the run is about, both matched as for an event that
 * finds the run open (ws_flow_leave()). Pure but for $contact_of.
 *
 * @param mixed    $leave      the rules of the run's version
 * @param array    $subject    type, id of the run's subject
 * @param array[]  $rows       event, payload (JSON), oldest first
 * @param callable $contact_of
 * @param array    $context    ws_flow_run_context() of the run
 * @return string the event, '' for none
 */
function ws_flow_leave_missed_event($leave, $subject, $rows, $contact_of, $context = array())
{
    if (((string) $subject[0] === '') || ((int) $subject[1] <= 0)) {
        return '';
    }

    $about = array((string) $subject[0], (int) $subject[1]);

    foreach ((array) $rows as $row) {
        $payload = json_decode((string) $row['payload'], true);
        $payload = is_array($payload) ? $payload : array();

        if ((ws_flow_leave_rule($leave, $row['event'], $payload) >= 0) && !ws_flow_leave_other_booking($context, $row['event'], $payload) && in_array($about, ws_flow_leave_subjects($row['event'], $payload, $contact_of), true)) {
            return (string) $row['event'];
        }
    }

    return '';
}

/**
 * What an open box of a run that left says: which rule ended it; a box that
 * opened a task, that the task stays; one that asked for an approval, that
 * the request stays open.
 *
 * @param string $effect the box's effect
 * @param string $label  what happened, the event's name in the catalogue
 * @return string
 */
function ws_flow_leave_result($effect, $label)
{
    if (ws_flow_effect_task_id($effect) > 0) {
        return lang(array('string' => 'The run left the flow: {var:1}. Its task stays as it is.', 'vars' => $label));
    }

    if (ws_flow_effect_approval_id($effect) > 0) {
        return lang(array('string' => 'The run left the flow: {var:1}. Its approval request stays open.', 'vars' => $label));
    }

    return lang(array('string' => 'The run left the flow: {var:1}.', 'vars' => $label));
}

/* ---------------------------------------------------------------------------
   The site
   --------------------------------------------------------------------------- */

/**
 * The events offered for leaving, by name.
 *
 * @return string[]
 */
function ws_flow_leave_events()
{
    static $out = null;

    if ($out === null) {
        $out = ws_flow_leave_offered(ws_events_catalog(),
            function_exists('pg_event_workspace_on_demand') ? pg_event_workspace_on_demand() : array(),
            function_exists('ws_events_own') ? ws_events_own() : array());
    }

    return $out;
}

/**
 * The events the canvas offers the person for leaving: those they may wait
 * for, with their names.
 *
 * @param array $viewer
 * @return array[] [event, label]
 */
function ws_flow_leave_js($viewer)
{
    $catalog = ws_events_catalog();
    $out = array();

    foreach (ws_flow_leave_events() as $event) {
        if (!empty($viewer[$catalog[$event]['right']])) {
            $out[] = array($event, (string) $catalog[$event]['label']);
        }
    }

    return $out;
}

/**
 * The rules of a draft that name an event not offered, as problems.
 *
 * @param array $graph normalized
 * @return array[] ws_flow_problem()
 */
function ws_flow_leave_problems($graph)
{
    $problems = array();

    foreach ((array) ($graph['leave'] ?? array()) as $rule) {
        if (!in_array($rule['event'], ws_flow_leave_events(), true)) {
            $problems[] = ws_flow_problem('bad_config', null, null, lang(array('string' => 'The flow leaves on an event the site does not offer ({var:1}).', 'vars' => $rule['event'])));
        }
    }

    return $problems;
}

/**
 * The contacts of bookings, which keep no contact id: found by the address,
 * account or phone each was made with, as the contact's own card lists them.
 *
 * @param int[] $ids booking ids
 * @return array booking id => contact id, 0 for none
 */
function ws_flow_leave_booking_contacts($ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_bookings.php');

    $rows = (array) db_items("SELECT id, name, email, phone, user_id FROM bookings WHERE id IN (" . implode(', ', array_map('intval', $ids)) . ")");

    return $rows ? pg_contact_bookings_contact_ids($rows) : array();
}

/**
 * The contact of a record with a person: an order's, a form's or a booking's.
 * An earlier holder's order or form has none (pg_contact_since_of()).
 *
 * @param string $type
 * @param int    $id
 * @return int 0 for none
 */
function ws_flow_leave_contact_of($type, $id)
{
    if (in_array((string) $type, array('order', 'form'), true) && ((int) $id > 0)) {
        $table = ((string) $type === 'order') ? 'orders' : 'forms';

        return pg_contact_since_of($table, $id, db_value("SELECT contact_id FROM " . $table . " WHERE id = '" . (int) $id . "'"));
    }

    if (((string) $type === 'booking') && ((int) $id > 0)) {
        return (int) (ws_flow_leave_booking_contacts(array((int) $id))[(int) $id] ?? 0);
    }

    return 0;
}

/**
 * ws_flow_leave_contact_of() for many events at once: the contacts of the
 * orders, forms and bookings they name, each table read once.
 *
 * @param array[] $rows event, payload (JSON)
 * @return callable (type, id) => contact id, 0 for none
 */
function ws_flow_leave_contacts_of($rows)
{
    $ids = array('order' => array(), 'form' => array(), 'booking' => array());

    foreach ((array) $rows as $row) {
        $payload = json_decode((string) $row['payload'], true);
        list($type, $id) = ws_events_record_of((string) $row['event'], is_array($payload) ? $payload : array());

        if (isset($ids[$type]) && ((int) $id > 0)) {
            $ids[$type][(int) $id] = (int) $id;
        }
    }

    $contacts = array();

    foreach (array('order' => array('orders', 'order_date'), 'form' => array('forms', 'submitted_timestamp')) as $type => list($table, $day)) {
        if (!empty($ids[$type])) {
            foreach (pg_contact_since_rows($table, (array) db_items("SELECT id, contact_id, " . $day . " FROM " . $table . " WHERE id IN (" . implode(', ', $ids[$type]) . ")")) as $item) {
                $contacts[$type][(int) $item['id']] = (int) $item['contact_id'];
            }
        }
    }

    if (!empty($ids['booking'])) {
        $contacts['booking'] = ws_flow_leave_booking_contacts($ids['booking']);
    }

    return function ($type, $id) use ($contacts) {
        return (int) ($contacts[(string) $type][(int) $id] ?? 0);
    };
}

/**
 * Ends the open runs an event takes out of their flows (ws_events_process()):
 * the runs about what it names, found by idx_subject, whose version has a
 * leave rule for it.
 *
 * @param string $event
 * @param array  $payload
 * @return int how many runs left
 */
function ws_flow_leave($event, $payload)
{
    if (!ws_flows_ready() || !in_array((string) $event, ws_flow_leave_events(), true) || ((int) ($payload['_depth'] ?? 0) > 0)) {
        return 0;
    }

    $left = 0;
    $catalog = ws_events_catalog();
    $label = (string) ($catalog[$event]['label'] ?? $event);

    foreach (ws_flow_leave_subjects($event, (array) $payload, 'ws_flow_leave_contact_of') as $subject) {
        $runs = (array) db_items("SELECT * FROM ws_flow_runs USE INDEX (idx_subject)
            WHERE subject_type = '" . e($subject[0]) . "' AND subject_id = '" . (int) $subject[1] . "' AND status IN ('running', 'waiting')
            ORDER BY id LIMIT " . WS_FLOW_LEAVE_RUNS);

        foreach ($runs as $run) {
            $graph = ws_flow_run_graph($run);

            if ((ws_flow_leave_rule($graph['leave'] ?? array(), $event, (array) $payload) >= 0)
                && !ws_flow_leave_other_booking(ws_flow_run_context($run), $event, (array) $payload) && ws_flow_run_leave($run, $label, $event)) {
                $left++;
            }
        }
    }

    return $left;
}

/**
 * Ends a run just written when an event of its leave rules came after the
 * one that started it and before the run was there to be found: the start
 * waits in the queue while later events are taken. Asked after the run is
 * written and before its first boxes are ready: an event taken from then on
 * finds the run itself (ws_flow_leave()), and no box can be claimed. The
 * first boxes are written as skipped with the rule that ended the run, so
 * its history reads as that of any run that left.
 *
 * @param int   $run_id
 * @param array $graph    the graph of the run's version
 * @param array $subject  type, id of the run's subject
 * @param int   $event_id the event that started it (ws_events_in.id)
 * @return bool whether the run left
 */
function ws_flow_leave_before_start($run_id, $graph, $subject, $event_id)
{
    $leave = (array) ($graph['leave'] ?? array());
    $events = array_values(array_intersect(array_column($leave, 'event'), ws_flow_leave_events()));

    if (empty($events) || ((int) $event_id <= 0) || ((string) $subject[0] === '')) {
        return false;
    }

    $rows = (array) db_items("SELECT event, payload FROM ws_events_in
        WHERE id > '" . (int) $event_id . "' AND event IN ('" . implode("', '", array_map('e', $events)) . "')
        ORDER BY id LIMIT " . WS_FLOW_LEAVE_MISSED);

    if (empty($rows)) {
        return false;
    }

    $run = ws_flow_run($run_id);
    $event = ws_flow_leave_missed_event($leave, $subject, $rows, ((string) $subject[0] === 'contact') ? ws_flow_leave_contacts_of($rows) : function () {
        return 0;
    }, is_array($run) ? ws_flow_run_context($run) : array());

    if ($event === '') {
        return false;
    }

    $label = (string) (ws_events_catalog()[$event]['label'] ?? $event);
    $now = time();

    foreach (ws_flow_loop_walk($graph, ws_flow_run_steps($run_id))['ready'] as $box) {
        db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, ready_at, finished_at, result)
            VALUES ('" . (int) $run_id . "', '" . e($box[0]) . "', '" . (int) $box[1] . "', 'skipped', '" . $now . "', '" . $now . "', '" . e(ws_flow_result_pack(ws_flow_leave_result('', $label))) . "')");
    }

    $run = ws_flow_run($run_id);

    return is_array($run) && ws_flow_run_leave($run, $label, $event);
}

/**
 * Ends one run as left: its status, then its open boxes skipped with the
 * rule that ended it; the tasks it opened stay. The owner is not told, as
 * for a run cancelled; the webhooks hear workspace.flow.run.left.
 *
 * @param array  $run
 * @param string $label what happened
 * @param string $event the event the leave rule names, which its webhook carries
 * @return bool whether this request ended it
 */
function ws_flow_run_leave($run, $label, $event = '')
{
    $now = time();

    db("UPDATE ws_flow_runs SET status = 'left', finished_at = '" . $now . "', updated_at = '" . $now . "'
        WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting')");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    ws_flow_anchor_run_ended($run, 'left');

    // The assistants' jobs of the run end with it, as for a cancelled run:
    // their cards stop working and the box takes the next run's job
    // instead of turning it away until the hourly look.
    if (function_exists('ws_assist_jobs_end_with_run')) {
        ws_assist_jobs_end_with_run((int) $run['id']);
    }

    $kinds = array();

    foreach (ws_flow_run_steps($run['id']) as $step) {
        if (ws_flow_step_open($step['status'])) {
            $kinds[ws_flow_leave_result((string) $step['effect'], $label)][] = (int) $step['id'];
        }
    }

    foreach ($kinds as $result => $ids) {
        db("UPDATE ws_flow_run_steps SET status = 'skipped', finished_at = '" . $now . "', result = '" . e(ws_flow_result_pack($result)) . "'
            WHERE id IN ('" . implode("', '", $ids) . "') AND status IN ('ready', 'running', 'waiting')");
    }

    db("UPDATE ws_flow_run_steps SET status = 'skipped', finished_at = '" . $now . "',
            result = '" . e(ws_flow_result_pack(ws_flow_leave_result('', $label))) . "'
        WHERE run_id = '" . (int) $run['id'] . "' AND status IN ('ready', 'running', 'waiting')");

    ws_flow_run_announce_left((int) $run['id'], (string) $event);

    return true;
}

/**
 * How many runs of a flow left it in the last days.
 *
 * @param int $flow_id
 * @param int $days
 * @return int
 */
function ws_flow_left_count($flow_id, $days = 30)
{
    if (!ws_flows_ready() || ((int) $flow_id <= 0)) {
        return 0;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_flow_runs USE INDEX (idx_status)
        WHERE status = 'left' AND updated_at >= '" . (time() - ((int) $days * 86400)) . "' AND flow_id = '" . (int) $flow_id . "'");
}
