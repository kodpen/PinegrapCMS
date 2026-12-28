<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the runs of a flow: a published flow started by hand, its boxes
 * carried out in the order of the arrows. A task box opens a real task and
 * waits until somebody finishes it; a step box (steps.php) posts or sends
 * as a scheduled action's step does; an end box ends its branch; a run can
 * be cancelled.
 *
 * A run (ws_flow_runs) keeps the version it started on, so publishing the
 * flow again changes nothing for the runs already going. Each box the run
 * reaches is one row of ws_flow_run_steps, unique by (run, box, pass), so two
 * requests that finish boxes at the same moment can only ever write the box
 * after them once (INSERT IGNORE). A box moves ready -> running -> waiting ->
 * done, failed or skipped, every move a conditional UPDATE whose affected
 * rows are counted: a request that loses the race does nothing.
 *
 * The walk (ws_flow_walk(), pure) decides which boxes come next: a box whose
 * arrows in have all settled becomes ready when one of them was taken (its
 * box ended on that arrow's outcome) and no box before it failed; otherwise
 * it is skipped, and the boxes only reachable through it are skipped in
 * turn. So a join after an outcome that was not taken fires once, on the
 * branch that was. A run with no open box ends: failed when a box failed,
 * done otherwise (an end box reached, or every branch ran out of arrows).
 * Its owner is told once, by the request whose UPDATE ended it, and the
 * webhooks hear it then, as they hear a box that starts to wait
 * (flow_run_events.php).
 *
 * A run acts with the rights its flow's owner holds when each box runs, not
 * those they held when they published it: an owner who has left the staff
 * leaves runs whose boxes fail with a sentence that says so. Whoever starts
 * the run is "whoever starts the run" for a task box's rule.
 *
 * Nothing here runs by itself. ws_scheduled_run() calls ws_flow_advance() on
 * every screen tick and job run, ws_scheduled_due() reports boxes that are
 * due, and the queue of the workspace's events (watch.php) keeps the event a
 * waiting box needs and wakes the box with it (ws_flow_wake()). An event that
 * was lost is made up for: a waiting box looks at its task again every
 * WS_FLOW_RECHECK seconds. A delay box waits the same way, with its next
 * look at the moment its time is up; an approval box waits for its request
 * as a task box waits for its task.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

// The sentences a failed box adds for the values it read empty.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_failure_reason.php');

/** The most runs of one flow that may be open at once. */
define('WS_FLOW_MAX_OPEN_RUNS', 500);

/** The most runs one flow may be started in an hour. */
define('WS_FLOW_STARTS_HOURLY', 60);

/** The most boxes one run carries out, a box tried again counted twice. */
define('WS_FLOW_MAX_BOX_RUNS', 200);

/** The most messages one flow writes into channels in an hour, all its runs together (flow_message_ceiling.php). */
define('WS_FLOW_MESSAGES_HOURLY', 1200);

/** The effect of the box its run stopped at, whole (ws_flow_run_stop()): it is the reason the run gives, whatever failed before it. */
define('WS_FLOW_STOPPED', 'stopped');

/**
 * The largest result one box keeps, in bytes of JSON: what the TEXT column
 * ws_flow_run_steps.result holds, so a webhook's answer of
 * WS_SCHEDULED_WEBHOOK_BODY_BYTES fits with its escapes.
 */
define('WS_FLOW_RESULT_BYTES', 65535);

/** The longest result a run's flag carries, in characters. */
define('WS_FLOW_RUN_RESULT_CHARS', 1000);

/** Seconds a finished run is kept before it is swept (30 days). */
define('WS_FLOW_RUNS_KEEP', 2592000);

/** Seconds a box may stay running before it counts as stopped half way. */
define('WS_FLOW_LOCK', 600);

/** Seconds between two looks of a waiting box at what it waits for. */
define('WS_FLOW_RECHECK', 3600);

/** Seconds after which a screen's tick starts no further box. */
define('WS_FLOW_BUDGET_TICK', 10);

/** Seconds after which a job starts no further box. */
define('WS_FLOW_BUDGET_JOB', 25);

/** The most boxes of one run a single call carries out. */
define('WS_FLOW_BOXES_PER_RUN', 3);

/** The most boxes a screen's call carries out, all runs together. A job goes on while it has time. */
define('WS_FLOW_ADVANCE_MAX', 30);

/** The most hourly looks at an open task or approval a screen's call makes. A job goes on while it has time. */
define('WS_FLOW_LOOKS_TICK', 20);

/** The most due boxes one call reads to put them in order, oldest first. */
define('WS_FLOW_DUE_READ', 20000);

/** The longest token a client sends to start a run once. */
define('WS_FLOW_TOKEN_MAX', 56);

/** The event a task box waits for (ws_event(), tasks.php). */
define('WS_FLOW_TASK_WAIT', 'workspace.task.status_changed');

/** The event an approval box waits for (ws_event(), approvals.php). */
define('WS_FLOW_APPROVAL_WAIT', 'workspace.approval.decided');

/** The longest a delay box waits, in minutes (90 days): bookings and due dates fit, a year would leave stale runs across upgrades. */
define('WS_FLOW_DELAY_MAX', 129600);

/** The longest a failed step box waits before it tries again, in minutes: a scheduled action's start delay (a week). */
define('WS_FLOW_RETRY_AFTER_MAX', 10080);

/** The longest a task box waits before it leaves on timeout, in hours: as long as an approval waits for its decision (30 days). */
define('WS_FLOW_TIMEOUT_MAX', 720);

/** How many times a failed step box tries again on its own: eight tries in all, the depth a scheduled action that starts itself again stops at. */
define('WS_FLOW_RETRY_MAX', 7);

/* ---------------------------------------------------------------------------
   States and the walk (pure)
   --------------------------------------------------------------------------- */

/**
 * The states of a run.
 *
 * @return array status => label
 */
function ws_flow_run_statuses()
{
    return array(
        'running'   => lang('Running'),
        'waiting'   => lang('Waiting'),
        'done'      => lang('Done'),
        'failed'    => lang('Failed'),
        'cancelled' => lang('Cancelled'),
        // Ended by a leave rule of its flow (flow_leave.php).
        'left'      => lang('Left the flow'),
    );
}

/**
 * The states of a box in a run.
 *
 * @return array status => label
 */
function ws_flow_step_statuses()
{
    return array(
        'ready'   => lang('Ready'),
        'running' => lang('Running'),
        'waiting' => lang('Waiting'),
        'done'    => lang('Done'),
        'failed'  => lang('Failed'),
        'skipped' => lang('Skipped'),
    );
}

/**
 * Is the run still going?
 *
 * @param string $status
 * @return bool
 */
function ws_flow_run_open($status)
{
    return in_array((string) $status, array('running', 'waiting'), true);
}

/**
 * Has the box still something to do?
 *
 * @param string $status
 * @return bool
 */
function ws_flow_step_open($status)
{
    return in_array((string) $status, array('ready', 'running', 'waiting'), true);
}

/**
 * Has the box ended, one way or another? A settled box never changes again.
 *
 * @param string $status
 * @return bool
 */
function ws_flow_step_settled($status)
{
    return in_array((string) $status, array('done', 'failed', 'skipped'), true);
}

/**
 * A box of a graph by its id.
 *
 * @param array  $graph ws_flow_graph_normalize()
 * @param string $id
 * @return array|null
 */
function ws_flow_graph_node($graph, $id)
{
    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if ((string) $node['id'] === (string) $id) {
            return $node;
        }
    }

    return null;
}

/**
 * The box that starts a graph.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @return array|null
 */
function ws_flow_trigger_node($graph)
{
    $kinds = ws_flow_kinds();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (!empty($kinds[$node['kind']]['trigger'])) {
            return $node;
        }
    }

    return null;
}

/**
 * Is an arrow on this outcome taken by a box that ended on that one? An
 * arrow on always is taken by any outcome, as a scheduled action's follow-up
 * on always. Pure.
 *
 * @param string $on      the arrow's outcome
 * @param string $outcome the box's
 * @return bool
 */
function ws_flow_edge_takes($on, $outcome)
{
    return ((string) $outcome !== '') && (((string) $on === 'always') || ((string) $on === (string) $outcome));
}

/**
 * Does an arrow leave the box on this outcome, or on always?
 *
 * @param array  $graph
 * @param string $node_id
 * @param string $outcome
 * @param bool   $always  an arrow on always counts (false: one drawn on this
 *                        outcome itself)
 * @return bool
 */
function ws_flow_outcome_routed($graph, $node_id, $outcome, $always = true)
{
    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        if (((string) $edge['from'] === (string) $node_id) && ($always ? ws_flow_edge_takes($edge['on'], $outcome) : ((string) $edge['on'] === (string) $outcome))) {
            return true;
        }
    }

    return false;
}

/**
 * The boxes that come next, given the boxes of the run so far. A box without
 * a step whose arrows in have all settled becomes ready when one of them was
 * taken and no box before it failed, and is skipped otherwise; a skipped box
 * settles the arrows out of it, so the walk goes on until nothing changes.
 * A start box is never made ready here: the run writes it done as it starts.
 *
 * A failure is carried through the boxes skipped behind it: a skipped box
 * with an arrow in from a failed box, or from a box skipped that way, counts
 * as failed for the boxes after it, so a join any number of boxes behind a
 * failure is skipped even when its other arrows were taken. The steps keep
 * no reason for a skip, so this is worked out again from their statuses on
 * every walk; a branch merely not taken carries no failure.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param array $steps node id => status, outcome
 * @return array ready (node ids), skipped (node ids), in the order of the graph
 */
function ws_flow_walk($graph, $steps)
{
    $kinds = ws_flow_kinds();
    $nodes = array();
    $into = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        if (!isset($nodes[$node['id']])) {
            $nodes[$node['id']] = $node;
        }
    }

    // An arrow that leads back is walked by ws_flow_return_walk(), at the
    // next pass; here its end does not wait for it.
    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        if (!isset($edge['back'])) {
            $into[(string) $edge['to']][] = $edge;
        }
    }

    $state = (array) $steps;
    $out = array('ready' => array(), 'skipped' => array());

    // The boxes behind which everything is skipped: the failed ones, and the
    // skipped ones an arrow from such a box leads into.
    $blocked = array();

    do {
        $grew = false;

        foreach ($state as $id => $step) {
            if (isset($blocked[$id])) {
                continue;
            }

            $status = (string) $step['status'];
            $behind = ($status === 'failed');

            if (!$behind && ($status === 'skipped')) {
                foreach ($into[$id] ?? array() as $edge) {
                    if (isset($blocked[(string) $edge['from']])) {
                        $behind = true;
                        break;
                    }
                }
            }

            if ($behind) {
                $blocked[$id] = true;
                $grew = true;
            }
        }
    } while ($grew);

    do {
        $changed = false;

        foreach ($nodes as $id => $node) {
            if (isset($state[$id]) || !empty($kinds[$node['kind']]['trigger']) || empty($into[$id])) {
                continue;
            }

            $pending = false;
            $taken = false;
            $failed = false;

            foreach ($into[$id] as $edge) {
                $from = $state[(string) $edge['from']] ?? null;

                if (($from === null) || !ws_flow_step_settled($from['status'])) {
                    $pending = true;
                    break;
                }

                if (isset($blocked[(string) $edge['from']])) {
                    $failed = true;
                } elseif (((string) $from['status'] === 'done') && ws_flow_edge_takes($edge['on'], $from['outcome'])) {
                    $taken = true;
                }
            }

            if ($pending) {
                continue;
            }

            if ($taken && !$failed) {
                $out['ready'][] = (string) $id;
                $state[$id] = array('status' => 'ready', 'outcome' => '');
            } else {
                $out['skipped'][] = (string) $id;
                $state[$id] = array('status' => 'skipped', 'outcome' => '');
                $changed = true;

                if ($failed) {
                    $blocked[$id] = true;
                }
            }
        }
    } while ($changed);

    return $out;
}

/**
 * How a run stands: running while a box is ready or at work, or a box is
 * still to be written; waiting while its boxes only wait; done when nothing
 * is open and no box failed; failed when nothing is open and a box failed.
 *
 * @param array $graph
 * @param array $steps node id => status, outcome
 * @return string running | waiting | done | failed
 */
function ws_flow_run_state($graph, $steps)
{
    $waiting = false;
    $failed = false;

    foreach ((array) $steps as $step) {
        $status = (string) $step['status'];

        if (($status === 'ready') || ($status === 'running')) {
            return 'running';
        }

        $waiting = $waiting || ($status === 'waiting');
        $failed = $failed || ($status === 'failed');
    }

    $walk = ws_flow_walk($graph, $steps);

    if (!empty($walk['ready']) || !empty($walk['skipped'])) {
        return 'running';
    }

    if ($waiting) {
        return 'waiting';
    }

    return $failed ? 'failed' : 'done';
}

/**
 * How a task's state settles the box that opened it. Done is done. A task
 * cancelled, or gone, leaves the box on cancelled where an arrow leaves it
 * on that outcome, and fails the box where none does. A task still open
 * keeps the box waiting (status '').
 *
 * @param string|null $task_status the task's status, null when it is gone
 * @param bool        $cancel_routed an arrow leaves the box on cancelled
 * @return array status (done | failed | ''), outcome, reason (done | cancelled | gone | '')
 */
function ws_flow_task_settlement($task_status, $cancel_routed)
{
    if ($task_status === 'done') {
        return array('status' => 'done', 'outcome' => 'done', 'reason' => 'done');
    }

    if (($task_status === null) || ($task_status === 'cancelled')) {
        return array(
            'status'  => $cancel_routed ? 'done' : 'failed',
            'outcome' => 'cancelled',
            'reason'  => ($task_status === null) ? 'gone' : 'cancelled',
        );
    }

    return array('status' => '', 'outcome' => '', 'reason' => '');
}

/**
 * The hours a task box waits for its task before it leaves on timeout
 * (its timeout setting), 0 for no timeout.
 *
 * @param array $config the box's settings
 * @return int
 */
function ws_flow_timeout_hours($config)
{
    $hours = $config['timeout'] ?? '';

    return (is_int($hours) && ($hours > 0)) ? min(WS_FLOW_TIMEOUT_MAX, $hours) : 0;
}

/**
 * The moment a task box runs out: so many hours after it began (its claim),
 * 0 for a box without a timeout or without a known start.
 *
 * @param array $config the box's settings
 * @param int   $since  when the box began
 * @return int
 */
function ws_flow_timeout_at($config, $since)
{
    $hours = ws_flow_timeout_hours($config);

    return (($hours > 0) && ((int) $since > 0)) ? (int) $since + $hours * 3600 : 0;
}

/**
 * The next look of a waiting box: in WS_FLOW_RECHECK seconds, or at its
 * deadline when that comes sooner (at once when it has passed).
 *
 * @param int $now
 * @param int $timeout_at ws_flow_timeout_at(), 0 for none
 * @return int
 */
function ws_flow_timeout_next_look($now, $timeout_at)
{
    $next = (int) $now + WS_FLOW_RECHECK;

    return ((int) $timeout_at > 0) ? max((int) $now, min($next, (int) $timeout_at)) : $next;
}

/**
 * Has a box's deadline come?
 *
 * @param int $timeout_at ws_flow_timeout_at(), 0 for none
 * @param int $now
 * @return bool
 */
function ws_flow_timed_out($timeout_at, $now)
{
    return ((int) $timeout_at > 0) && ((int) $now >= (int) $timeout_at);
}

/**
 * How a task box whose deadline came settles: done on timeout where an arrow
 * leaves it on timeout, failed where none does (the run fails), as a
 * cancelled task fails a box without an arrow on cancelled.
 *
 * @param bool $routed an arrow leaves the box on timeout
 * @return array status, outcome
 */
function ws_flow_timeout_settlement($routed)
{
    return array('status' => $routed ? 'done' : 'failed', 'outcome' => 'timeout');
}

/**
 * The publish problems of a task box's timeout: an arrow on timeout from a
 * box that never runs out would never be followed.
 *
 * @param array  $config the box's settings
 * @param string $name   the box's name
 * @param bool   $routed an arrow leaves the box on timeout
 * @return string[]
 */
function ws_flow_timeout_problems($config, $name, $routed)
{
    if ($routed && (ws_flow_timeout_hours($config) === 0)) {
        return array(lang(array('string' => 'An arrow leaves the task box {var:1} on timeout, but the box has no timeout.', 'vars' => $name)));
    }

    return array();
}

/**
 * Which waiting boxes an event of the workspace is for: the key they wait on
 * (wait_key), '' for an event no box waits for.
 *
 * @param string $event
 * @param array  $payload
 * @return string
 */
function ws_flow_wake_key($event, $payload)
{
    $id = (int) ($payload['id'] ?? 0);

    if ($id <= 0) {
        return '';
    }

    if ((string) $event === WS_FLOW_APPROVAL_WAIT) {
        return ws_flow_approval_key($id);
    }

    return ((string) $event === WS_FLOW_TASK_WAIT) ? 'task:' . $id : '';
}

/**
 * The task a box's effect names (task:<id>), 0 for none.
 *
 * @param string $effect
 * @return int
 */
function ws_flow_effect_task_id($effect)
{
    return preg_match('/^task:([1-9][0-9]{0,9})$/', (string) $effect, $match) ? (int) $match[1] : 0;
}

/**
 * What a box with this effect waits for: the event and the key, null for an
 * effect nothing waits for.
 *
 * @param string $effect
 * @return array|null event, key
 */
function ws_flow_effect_wait($effect)
{
    $approval_id = ws_flow_effect_approval_id($effect);

    if ($approval_id > 0) {
        return array('event' => WS_FLOW_APPROVAL_WAIT, 'key' => ws_flow_approval_key($approval_id));
    }

    $task_id = ws_flow_effect_task_id($effect);

    return ($task_id > 0) ? array('event' => WS_FLOW_TASK_WAIT, 'key' => 'task:' . $task_id) : null;
}

/**
 * Did a step box begin its work (steps.php, WS_STEP_BEGAN)?
 *
 * @param string $effect
 * @return bool
 */
function ws_flow_effect_began($effect)
{
    return strpos((string) $effect, 'began:') === 0;
}

/**
 * What becomes of a box that stopped half way (running for longer than
 * WS_FLOW_LOCK). One whose effect is written did its work: it waits for it
 * again. A step box that began (ws_flow_effect_began()) fails, since it may
 * have posted or sent already. One without an effect is tried once more,
 * then fails; its owner may then try it again or skip it by hand
 * (ws_flow_step_mend()).
 *
 * @param array $step ws_flow_run_steps row
 * @return string resume | retry | fail
 */
function ws_flow_stale_action($step)
{
    if (ws_flow_effect_wait((string) ($step['effect'] ?? '')) !== null) {
        return 'resume';
    }

    // A step that began may have posted or sent already: never twice.
    if (ws_flow_effect_began((string) ($step['effect'] ?? ''))) {
        return 'fail';
    }

    return ((int) ($step['attempt'] ?? 0) < 2) ? 'retry' : 'fail';
}

/* ---------------------------------------------------------------------------
   The delay box (pure)
   --------------------------------------------------------------------------- */

/**
 * The units a delay box counts its time in, as minutes.
 *
 * @return int[] unit => minutes
 */
function ws_flow_delay_units()
{
    return array('minutes' => 1, 'hours' => 60, 'days' => 1440);
}

/**
 * A delay box's settings as it keeps them: mode (for: a time to wait; until:
 * a date and time read from at, a value or a written date), side (until mode:
 * whether its time lies before the date or after it; before for a box drawn
 * before it was offered), at (one line),
 * amount ('' when none is set, else a whole number of at least 0, held below
 * a size the problems still name; in until mode how long before or after the
 * date),
 * unit (ws_flow_delay_units()), time ('' or HH:MM, a time of day in the
 * site's zone the wait's end moves on to) and passed (until mode: go, the
 * boxes after it start at once, or end, the run ends here, when the moment
 * has passed; go for a box drawn before it was offered).
 *
 * @param array $config
 * @return array mode, side, at, amount, unit, time, passed
 */
function ws_flow_delay_normalize($config)
{
    $amount = $config['amount'] ?? '';
    $unit = is_string($config['unit'] ?? null) ? $config['unit'] : '';
    $at = $config['at'] ?? '';

    return array(
        'mode'   => (($config['mode'] ?? '') === 'until') ? 'until' : 'for',
        'side'   => (($config['side'] ?? '') === 'after') ? 'after' : 'before',
        'at'     => is_scalar($at) ? ws_flow_line((string) $at, 200) : '',
        'amount' => (is_bool($amount) || !is_numeric($amount)) ? '' : (int) max(0, min(999999, (float) $amount)),
        'unit'   => isset(ws_flow_delay_units()[$unit]) ? $unit : 'minutes',
        'time'   => ws_flow_delay_clock($config['time'] ?? ''),
        'passed' => (($config['passed'] ?? '') === 'end') ? 'end' : 'go',
    );
}

/**
 * A time of day as a delay box keeps it: HH:MM (a single-digit hour gains
 * its 0), '' for none or for what is no time of day. Pure.
 *
 * @param mixed $text
 * @return string
 */
function ws_flow_delay_clock($text)
{
    if (!is_string($text) || !preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($text), $match)) {
        return '';
    }

    return sprintf('%02d:%s', (int) $match[1], $match[2]);
}

/**
 * The first moment at or after $moment whose time of day in $zone is $time
 * (HH:MM): that day's when it has not passed, else the next day's. A time a
 * clock change skips that day is read as the zone reads it (02:30 on the
 * spring change is 03:30). No time of day leaves the moment as it is. Pure.
 *
 * @param int    $moment unix time
 * @param string $time   HH:MM, '' for none
 * @param string $zone   a time zone name, '' for the site's (PHP's default)
 * @return int unix time
 */
function ws_flow_delay_at_time($moment, $time, $zone = '')
{
    $time = ws_flow_delay_clock($time);

    if (($time === '') || ((int) $moment <= 0)) {
        return (int) $moment;
    }

    try {
        $place = new DateTimeZone(((string) $zone !== '') ? (string) $zone : date_default_timezone_get());
    } catch (\Exception $exception) {
        $place = new DateTimeZone('UTC');
    }

    list($hour, $minute) = array_map('intval', explode(':', $time));
    $day = new DateTime('@' . (int) $moment);
    $day->setTimezone($place);

    for ($step = 0; $step < 3; $step++) {
        $candidate = new DateTime($day->format('Y-m-d') . ' 00:00:00', $place);
        $candidate->modify('+' . $step . ' day');
        $candidate->setTime($hour, $minute, 0);

        if ($candidate->getTimestamp() >= (int) $moment) {
            return $candidate->getTimestamp();
        }
    }

    return (int) $moment;
}

/**
 * How many minutes a delay box waits, 0 when no time is set.
 *
 * @param array $config ws_flow_delay_normalize()
 * @return int
 */
function ws_flow_delay_minutes($config)
{
    $config = ws_flow_delay_normalize($config);

    return ($config['amount'] === '') ? 0 : $config['amount'] * ws_flow_delay_units()[$config['unit']];
}

/**
 * Why a delay box may not be published: no time to wait, a date to wait
 * until that is missing or written as no date, or more than
 * WS_FLOW_DELAY_MAX minutes (90 days). A value in at is read at run time.
 *
 * @param array  $config
 * @param string $name the box as the problems name it
 * @return string[]
 */
function ws_flow_delay_problems($config, $name)
{
    $config = ws_flow_delay_normalize($config);
    $minutes = ws_flow_delay_minutes($config);

    if ($config['mode'] === 'until') {
        if ($config['at'] === '') {
            return array(lang(array('string' => 'The delay box {var:1} needs the date it waits until.', 'vars' => $name)));
        }

        if ((strpos($config['at'], '{{') === false) && (ws_flow_delay_moment($config['at']) === 0)) {
            return array(lang(array('string' => 'The delay box {var:1} waits until a date written as YYYY-MM-DD HH:MM.', 'vars' => $name)));
        }
    } elseif (($minutes < 1) && ($config['time'] === '')) {
        return array(lang(array('string' => 'The delay box {var:1} needs a time to wait.', 'vars' => $name)));
    }

    if ($minutes > WS_FLOW_DELAY_MAX) {
        return array(lang(array('string' => 'The delay box {var:1} waits at most 90 days.', 'vars' => $name)));
    }

    return array();
}

/**
 * What a delay box may be published with but its reader should know: its
 * written date is further away than a run may wait (ws_flow_delay_far()), so
 * a run that reaches it too soon fails. No problem, as the flow may well
 * start later. A value in at is read at run time.
 *
 * @param array  $config
 * @param string $name the box as the problems name it
 * @param int    $now
 * @return string[]
 */
function ws_flow_delay_warnings($config, $name, $now)
{
    $config = ws_flow_delay_normalize($config);

    if (($config['mode'] !== 'until') || ($config['at'] === '') || (strpos($config['at'], '{{') !== false)) {
        return array();
    }

    $date = ws_flow_delay_until_date($config, $config['at'], $now);

    if (($date['until'] > 0) || (ws_flow_delay_moment($config['at']) === 0)) {
        return array();
    }

    return array(lang(array('string' => 'The delay box {var:1} waits until a date more than 90 days ahead: a run that reaches it before {var:2} fails.',
        'vars' => array($name, pg_short_time_text(ws_flow_delay_side_moment($config, ws_flow_delay_moment($config['at'])) - WS_FLOW_DELAY_MAX * 60)))));
}

/**
 * The moment a written date and time means: an ISO time with its zone
 * (2026-11-20T09:00:00Z, as flows give times), a Unix time, or a date and
 * time as ws_flow_derived_date() reads it, in the site's zone; 0 when it is
 * no date.
 *
 * @param string $text
 * @return int unix time, 0 for none
 */
function ws_flow_delay_moment($text)
{
    $text = trim((string) $text);

    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?(Z|[+-]\d{2}:?\d{2})$/', $text, $match)) {
        if (!checkdate((int) $match[2], (int) $match[3], (int) $match[1]) || ((int) $match[4] > 23) || ((int) $match[5] > 59)) {
            return 0;
        }

        $offset = 0;

        if ($match[7] !== 'Z') {
            $zone = str_replace(':', '', $match[7]);
            $offset = ((int) substr($zone, 1, 2) * 3600 + (int) substr($zone, 3, 2) * 60) * (($zone[0] === '-') ? -1 : 1);
        }

        return gmmktime((int) $match[4], (int) $match[5], (int) ($match[6] ?? 0), (int) $match[2], (int) $match[3], (int) $match[1]) - $offset;
    }

    if (preg_match('/^\d{9,11}$/', $text)) {
        return (int) $text;
    }

    $date = ws_flow_derived_date($text);

    return ($date === null) ? 0 : (int) mktime($date['h'], $date['i'], 0, $date['m'], $date['d'], $date['y']);
}

/**
 * The moment so much later, a day as a day of the calendar in the site's
 * zone: the same time on that day, over a clock change too. Minutes and
 * hours are exact.
 *
 * @param int    $moment unix time
 * @param int    $amount
 * @param string $unit   ws_flow_delay_units()
 * @return int unix time
 */
function ws_flow_delay_later($moment, $amount, $unit)
{
    if ($unit !== 'days') {
        return (int) $moment + (int) $amount * ws_flow_delay_units()[$unit] * 60;
    }

    $day = new DateTime('@' . (int) $moment);
    $day->setTimezone(new DateTimeZone(date_default_timezone_get()));
    $day->modify('+' . (int) $amount . ' day');

    return $day->getTimestamp();
}

/**
 * The moment a delay box in until mode wants, from the moment of its date:
 * its time before or after it, moved on to its time of day when it has one.
 * A day before is 1440 minutes, a day after a day of the calendar
 * (ws_flow_delay_later()).
 *
 * @param array $config ws_flow_delay_normalize()
 * @param int   $moment unix time of the date
 * @return int unix time, which may have passed
 */
function ws_flow_delay_side_moment($config, $moment)
{
    $config = ws_flow_delay_normalize($config);
    $wanted = ($config['side'] === 'after')
        ? ws_flow_delay_later($moment, (int) $config['amount'], $config['unit'])
        : (int) $moment - ws_flow_delay_minutes($config) * 60;

    return ws_flow_delay_at_time($wanted, $config['time']);
}

/**
 * The last moment a delay box in until mode may wait until: WS_FLOW_DELAY_MAX
 * minutes from now. For a time after the date these are days of the calendar
 * too, moved on to its time of day, so the longest time after a date that is
 * now is never refused for a clock change or for its time of day.
 *
 * @param array $config ws_flow_delay_normalize()
 * @param int   $now
 * @return int unix time
 */
function ws_flow_delay_far($config, $now)
{
    if ($config['side'] !== 'after') {
        return (int) $now + WS_FLOW_DELAY_MAX * 60;
    }

    $days = (int) (WS_FLOW_DELAY_MAX / ws_flow_delay_units()['days']);

    return max((int) $now + WS_FLOW_DELAY_MAX * 60, ws_flow_delay_at_time(ws_flow_delay_later($now, $days, 'days'), $config['time']));
}

/**
 * The moment a delay box in until mode waits until, from its date as filled
 * ($at): the date less the time before it or with the time after it
 * (ws_flow_delay_side_moment()), moved on to its time of day when it has one; at once when that has passed (passed true: the box's passed
 * setting decides whether the run goes on). Pure but for the site's zone of
 * a date written without one.
 *
 * @param array  $config ws_flow_delay_normalize()
 * @param string $at     the date, filled
 * @param int    $now
 * @return array until (unix, 0 when it cannot wait), passed (bool), error
 *               ('' or why not)
 */
function ws_flow_delay_until_date($config, $at, $now)
{
    $config = ws_flow_delay_normalize($config);
    $moment = ws_flow_delay_moment($at);

    if ($moment === 0) {
        return array('until' => 0, 'passed' => false, 'error' => lang(array('string' => 'The delay box has no date to wait until: “{var:1}” is not a date.', 'vars' => mb_substr(trim((string) $at), 0, 80))));
    }

    $wanted = ws_flow_delay_side_moment($config, $moment);
    $until = max((int) $now, $wanted);

    if ($until > ws_flow_delay_far($config, $now)) {
        return array('until' => 0, 'passed' => false, 'error' => lang('The delay box waits at most 90 days: the date is further away.'));
    }

    return array('until' => $until, 'passed' => ($wanted <= (int) $now), 'error' => '');
}

/**
 * The time a delay box waits, in words: "2 hours" (in until mode the time
 * before or after its date).
 *
 * @param array $config
 * @return string
 */
function ws_flow_delay_text($config)
{
    $config = ws_flow_delay_normalize($config);
    $amount = (int) $config['amount'];

    switch ($config['unit']) {
        case 'days':
            return ($amount === 1) ? lang('1 day') : lang(array('string' => '{var:1} days', 'vars' => $amount));

        case 'hours':
            return ($amount === 1) ? lang('1 hour') : lang(array('string' => '{var:1} hours', 'vars' => $amount));
    }

    return ($amount === 1) ? lang('1 minute') : lang(array('string' => '{var:1} minutes', 'vars' => $amount));
}

/**
 * The moment a delay box that starts waiting at $from waits until: its time
 * later, moved on to its time of day when it has one (the first such moment
 * at or after it, in the site's zone).
 *
 * @param array $config
 * @param int   $from unix time
 * @return int
 */
function ws_flow_delay_until($config, $from)
{
    $config = ws_flow_delay_normalize($config);

    return ws_flow_delay_at_time((int) $from + ws_flow_delay_minutes($config) * 60, $config['time']);
}

/**
 * The key a waiting delay box keeps (wait_key and effect): delay:<until>.
 *
 * @param int $until
 * @return string
 */
function ws_flow_delay_key($until)
{
    return 'delay:' . (int) $until;
}

/**
 * The moment a delay box's key waits until, 0 for a key of another kind.
 *
 * @param string $key
 * @return int
 */
function ws_flow_delay_key_until($key)
{
    return preg_match('/^delay:([1-9][0-9]{0,11})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/**
 * How a look at a waiting delay box settles it: done once its moment has
 * come, with the moment as its output (waited_until); before it, it goes on
 * waiting (status '').
 *
 * @param string $key ws_flow_delay_key()
 * @param int    $now
 * @return array status (done | ''), outcome, data
 */
function ws_flow_delay_settlement($key, $now)
{
    $until = ws_flow_delay_key_until($key);

    if (($until <= 0) || ((int) $now < $until)) {
        return array('status' => '', 'outcome' => '', 'data' => array());
    }

    return array('status' => 'done', 'outcome' => 'done', 'data' => array('waited_until' => ws_flow_time($until)));
}

/* ---------------------------------------------------------------------------
   A step box tried again on its own (pure)
   --------------------------------------------------------------------------- */

/**
 * A step box's settings for trying again after a failure: retry, how many
 * times (0 for never, at most WS_FLOW_RETRY_MAX), and retry_after, the
 * minutes before each try ('' when unset, else 1 to WS_FLOW_RETRY_AFTER_MAX, a
 * scheduled action's start delay). The flows' answer to a scheduled action
 * whose follow-up on failed starts itself again.
 *
 * @param array $config
 * @return array retry, retry_after
 */
function ws_flow_retry_normalize($config)
{
    $times = $config['retry'] ?? 0;
    $after = $config['retry_after'] ?? '';

    return array(
        'retry'       => (is_bool($times) || !is_numeric($times)) ? 0 : max(0, min(WS_FLOW_RETRY_MAX, (int) $times)),
        'retry_after' => (is_bool($after) || !is_numeric($after)) ? '' : max(1, min(WS_FLOW_RETRY_AFTER_MAX, (int) $after)),
    );
}

/**
 * What a step box that tries again still lacks: the minutes to wait.
 *
 * @param array  $config ws_flow_retry_normalize()
 * @param string $name   the box's name in the sentence
 * @return string[]
 */
function ws_flow_retry_problems($config, $name)
{
    if (((int) ($config['retry'] ?? 0) > 0) && (($config['retry_after'] ?? '') === '')) {
        return array(lang(array('string' => 'The box {var:1} tries again after a failure, but has no minutes to wait before it does.', 'vars' => $name)));
    }

    return array();
}

/**
 * When a step box that failed on this attempt tries again: the moment, or 0
 * when it does not (no tries set, or all of them used). The attempt is the
 * claim's count (ws_flow_step_claim()), so the first failure is attempt 1.
 *
 * @param array $config  ws_flow_retry_normalize()
 * @param int   $attempt
 * @param int   $now
 * @return int
 */
function ws_flow_retry_until($config, $attempt, $now)
{
    $times = (int) ($config['retry'] ?? 0);
    $after = $config['retry_after'] ?? '';

    if (($times < 1) || ($after === '') || ((int) $attempt < 1) || ((int) $attempt > $times)) {
        return 0;
    }

    return (int) $now + (int) $after * 60;
}

/**
 * The key a step box waiting to try again keeps (wait_key): retry:<until>.
 *
 * @param int $until
 * @return string
 */
function ws_flow_retry_key($until)
{
    return 'retry:' . (int) $until;
}

/**
 * The moment a waiting try's key names, 0 for a key of another kind.
 *
 * @param string $key
 * @return int
 */
function ws_flow_retry_key_until($key)
{
    return preg_match('/^retry:([1-9][0-9]{0,11})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/* ---------------------------------------------------------------------------
   The approval box (pure)
   --------------------------------------------------------------------------- */

/**
 * The key an approval box waits on (effect and wait_key): approval:<id>.
 *
 * @param int $approval_id
 * @return string
 */
function ws_flow_approval_key($approval_id)
{
    return 'approval:' . (int) $approval_id;
}

/**
 * The approval request a box's effect names (approval:<id>), 0 for none.
 *
 * @param string $effect
 * @return int
 */
function ws_flow_effect_approval_id($effect)
{
    return preg_match('/^approval:([1-9][0-9]{0,9})$/', (string) $effect, $match) ? (int) $match[1] : 0;
}

/**
 * The effect of a box whose call was approved and is still to be made (an
 * MCP box whose tool asks first, steps.php): approved:<id>, the request
 * that approved it. Nothing waits on it: the box is ready again.
 *
 * @param int $approval_id
 * @return string
 */
function ws_flow_approved_key($approval_id)
{
    return 'approved:' . (int) $approval_id;
}

/**
 * The approval request an effect says approved the box's call
 * (approved:<id>), 0 for none.
 *
 * @param string $effect
 * @return int
 */
function ws_flow_effect_approved_id($effect)
{
    return preg_match('/^approved:([1-9][0-9]{0,9})$/', (string) $effect, $match) ? (int) $match[1] : 0;
}

/**
 * The mark of the texts a box waits for the flow's person to let out
 * (assist_readers.php, ws_assist_post_hold()), or that person let out; ''
 * for a box that asked for none. Pure.
 *
 * @param array $step ws_flow_run_steps row
 * @return string
 */
function ws_flow_step_let_out($step)
{
    $result = json_decode((string) ($step['result'] ?? ''), true);

    return (string) ($result['data']['call']['memory'] ?? '');
}

/**
 * How the way a request ended settles the approval box that asked it.
 * Approved and rejected are decisions: the box is done on them, and a
 * decision no arrow leaves on ends the branch. Expired and withdrawn
 * decided nothing: the box leaves on them where an arrow does, and fails
 * where none does, as a cancelled task fails a task box. A request that is
 * gone counts as withdrawn; one still open keeps the box waiting
 * (status '').
 *
 * @param string|null $outcome what the request ended with ('' while open,
 *                             null when it is gone)
 * @param bool        $routed  an arrow leaves the box on that outcome
 * @return array status (done | failed | ''), outcome
 */
function ws_flow_approval_settlement($outcome, $routed)
{
    if ($outcome === '') {
        return array('status' => '', 'outcome' => '');
    }

    if (in_array($outcome, array('approved', 'rejected'), true)) {
        return array('status' => 'done', 'outcome' => $outcome);
    }

    $outcome = ($outcome === 'expired') ? 'expired' : 'withdrawn';

    return array('status' => $routed ? 'done' : 'failed', 'outcome' => $outcome);
}

/**
 * How the way a request ended settles a change box that proposed its change
 * (a role-3 member's). Approved is not settled here: the box goes back to
 * ready to write the change (ws_flow_approved_ready()). Rejected, expired,
 * withdrawn or gone made no change: the box failed, leaving on failed where
 * an arrow does, as any change box that could not make its change. One still
 * open keeps it waiting (status ''). Pure.
 *
 * @param string|null $outcome what the request ended with ('' while open,
 *                             null when it is gone)
 * @param bool        $failed_routed an arrow leaves the box on failed
 * @return array status (done | failed | ''), outcome
 */
function ws_flow_change_asked_settlement($outcome, $failed_routed)
{
    if (($outcome === '') || ($outcome === 'approved')) {
        return array('status' => '', 'outcome' => '');
    }

    return ws_step_settlement(false, $failed_routed);
}

/**
 * Why a flow takes no further start, '' when it does.
 *
 * @param int $open_runs     its runs open now
 * @param int $recent_starts its runs started in the last hour
 * @return string '' | open_runs | hourly
 */
function ws_flow_start_refusal($open_runs, $recent_starts)
{
    if ((int) $open_runs >= WS_FLOW_MAX_OPEN_RUNS) {
        return 'open_runs';
    }

    if ((int) $recent_starts >= WS_FLOW_STARTS_HOURLY) {
        return 'hourly';
    }

    return '';
}

/**
 * Is this a token a client may start a run with? It becomes the run's
 * start_key (ws_flow_start_key()), unique per flow, so the same token sent
 * twice starts one run.
 *
 * @param mixed $token
 * @return bool
 */
function ws_flow_start_token_valid($token)
{
    return is_string($token) && (preg_match('/^[A-Za-z0-9._:-]{1,' . WS_FLOW_TOKEN_MAX . '}$/', $token) === 1);
}

/**
 * The start key a client's token becomes: manual: and a hash of the token in
 * small hex letters. start_key compares without regard to letter case
 * (utf8mb4_unicode_ci), so the token itself would make "aB3x" and "Ab3X" one
 * run; its hash keeps every distinct token apart, within the VARCHAR(64).
 *
 * @param string $token ws_flow_start_token_valid()
 * @return string
 */
function ws_flow_start_key($token)
{
    return 'manual:' . sha1((string) $token);
}

/**
 * The start key of a run about a customer: the contact and the last ended
 * run of the flow about them (0 for none). While a run about the contact is
 * open the key stays the same, so a second start meets it in the unique
 * (flow_id, start_key) and answers that run; once it ends the next start
 * gets a key of its own. A run swept later never brings an older key back:
 * the runs ended after it are swept no sooner.
 *
 * @param int $contact_id
 * @param int $last_ended_id
 * @return string
 */
function ws_flow_contact_start_key($contact_id, $last_ended_id)
{
    return 'contact:' . max(0, (int) $contact_id) . ':' . max(0, (int) $last_ended_id);
}

/**
 * What a start about a customer does with the flow's open run about them:
 * none starts one, one the starter reads is answered, one they do not read
 * refuses the start (it is neither shown nor doubled).
 *
 * @param int  $open_run_id 0 for none
 * @param bool $readable    the starter reads it (ws_flow_run_for())
 * @return string start | answer | busy
 */
function ws_flow_run_subject_answer($open_run_id, $readable)
{
    if ((int) $open_run_id <= 0) {
        return 'start';
    }

    return $readable ? 'answer' : 'busy';
}

/**
 * Whether the person reads the contact a run is to be about: they hold the
 * contacts right and the contact is among those they may open
 * (ws_viewer_contacts_open()).
 *
 * @param array $viewer
 * @param int[] $open_ids ws_viewer_contacts_open() of the contact
 * @param int   $contact_id
 * @return bool
 */
function ws_flow_run_contact_readable($viewer, $open_ids, $contact_id)
{
    $contact_id = (int) $contact_id;

    return ($contact_id > 0) && !empty($viewer['contacts']) && in_array($contact_id, array_map('intval', (array) $open_ids), true);
}

/**
 * The title of a task a run about a customer opens: the box's title and the
 * customer's name after it, the title cut so that the name stays within
 * what a task title keeps.
 *
 * @param string $title
 * @param string $name  the customer's name, '' for a run about nobody
 * @return string
 */
function ws_flow_task_title_customer($title, $name)
{
    $title = (string) $title;
    $name = trim((string) $name);

    if ($name === '') {
        return $title;
    }

    $tail = ' – ' . mb_substr($name, 0, 100);

    return rtrim(mb_substr($title, 0, 200 - mb_strlen($tail))) . $tail;
}

/**
 * What a box keeps of how it went, as JSON: its sentence (text) and the
 * values the boxes after it may read later (data). Within
 * WS_FLOW_RESULT_BYTES: values too large are left out first, then the
 * sentence is cut, never in the middle of a character.
 *
 * @param string $text
 * @param array  $data
 * @return string
 */
function ws_flow_result_pack($text, $data = array())
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
    $text = ws_flow_text($text);
    $out = array('text' => $text);

    if (!empty($data)) {
        $out['data'] = $data;
    }

    $json = json_encode($out, $flags);

    // The longest text values are left out one by one (null: not given),
    // so a box's numbers stay when its webhook answer does not fit.
    while (is_string($json) && (strlen($json) > WS_FLOW_RESULT_BYTES) && !empty($out['data'])) {
        $longest = null;

        foreach ($out['data'] as $key => $value) {
            if (is_string($value) && (($longest === null) || (strlen($value) > strlen($out['data'][$longest])))) {
                $longest = $key;
            }
        }

        if ($longest === null) {
            break;
        }

        $out['data'][$longest] = null;
        $json = json_encode($out, $flags);
    }

    if (is_string($json) && (strlen($json) <= WS_FLOW_RESULT_BYTES)) {
        return $json;
    }

    $budget = WS_FLOW_RESULT_BYTES;

    do {
        $json = (string) json_encode(array('text' => mb_strcut($text, 0, $budget, 'UTF-8')), $flags);
        $budget = (int) floor($budget * 0.8);
    } while ((strlen($json) > WS_FLOW_RESULT_BYTES) && ($budget > 0));

    return $json;
}

/**
 * A moment of a run or a box as its answers carry it: ISO 8601 in UTC, null
 * for none (0). The same text api_time() writes; the presenters of a run
 * (api_flows.php) answer the canvas's panel actions too, where the external
 * API's response helpers are not loaded.
 *
 * @param int|string $unix
 * @return string|null
 */
function ws_flow_time($unix)
{
    $unix = (int) $unix;

    return ($unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', $unix) : null;
}

/**
 * The sentence of a box's result; a result kept as plain text is that text.
 *
 * @param mixed $stored
 * @return string
 */
function ws_flow_result_text($stored)
{
    if (!is_string($stored) || ($stored === '')) {
        return '';
    }

    $decoded = json_decode($stored, true);

    return (is_array($decoded) && array_key_exists('text', $decoded)) ? ws_flow_text($decoded['text']) : $stored;
}

/**
 * The day a task box's task is due: so many days after the day the box
 * became ready, null for a box that gives no due date.
 *
 * @param int        $ready_at
 * @param int|string $due_in ws_flow_config_normalize(): '' or 0-3650
 * @return string|null Y-m-d
 */
function ws_flow_due_date($ready_at, $due_in)
{
    if (is_bool($due_in) || !is_numeric($due_in)) {
        return null;
    }

    return ws_template_relative_date(date('Y-m-d', (int) $ready_at), max(0, min(3650, (int) $due_in)));
}

/**
 * The description of the task a box opens: the box's own, and a last line
 * that names the flow and the run, which a long description never pushes out
 * of the 8,000 characters a task keeps. The line is how the task leads back
 * to its run, and how a box tried again finds the task it opened.
 *
 * @param string $description
 * @param string $marker
 * @return string
 */
function ws_flow_task_description($description, $marker)
{
    $marker = trim((string) $marker);
    $room = max(0, 8000 - mb_strlen($marker) - 2);
    $description = trim(mb_substr(trim((string) $description), 0, $room));

    return ($description === '') ? $marker : $description . "\n\n" . $marker;
}

/**
 * The title and description a task box opens its task with, filled as a
 * task opened without waiting fills them: the {{node.<id>.<field>}} and
 * {{trigger.<field>}} values (ws_step_fill_nodes(), escaped as a message's,
 * a moment or a day as the site writes it),
 * then the run's {{date}}, {{record}} and the rest through $fill. The title
 * is one line, at most as long as a box's title. Pure but for $fill.
 *
 * @param array         $config the box's settings: title, description
 * @param array         $values ws_step_run_values(), empty for no run
 * @param callable|null $fill   text => text, ws_scheduled_fill() with the run's context; null leaves those tokens
 * @return array title, description, texts (key, text), empty (tokens filled in empty)
 */
function ws_flow_task_texts($config, $values, $fill = null)
{
    $target = ws_step_fill_target('task', array());
    $values = ws_step_values_local_times($values);
    $tried = array('action' => array(), 'texts' => array(), 'empty' => array());

    foreach (array('title', 'description') as $key) {
        $text = (string) ($config[$key] ?? '');
        $tried['action'][$key] = ws_step_fill_nodes($text, $values, $target);
        $tried['texts'][] = array('key' => $key, 'text' => $tried['action'][$key]);
        $tried['empty'] = array_values(array_unique(array_merge($tried['empty'], ws_step_fill_missing($text, $values))));
    }

    // The same texts a task opened without waiting has its run fill.
    if ($fill !== null) {
        $tried = ws_step_try_scheduled('task_open', $tried, $fill);
    }

    $title = mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $tried['action']['title'])), 0, 200);
    $description = (string) $tried['action']['description'];

    return array(
        'title'       => $title,
        'description' => $description,
        'texts'       => array(array('key' => 'title', 'text' => $title), array('key' => 'description', 'text' => $description)),
        'empty'       => $tried['empty'],
    );
}

/**
 * The name a box goes by in the line of its task: its label, or its id; a
 * name another box of the graph also goes by gets the box's id beside it, so
 * the line of one box never matches the task of another.
 *
 * @param array $graph ws_flow_graph_normalize()
 * @param array $node
 * @return string
 */
function ws_flow_box_unique_name($graph, $node)
{
    $name = ws_flow_box_name($node);

    foreach ((array) ($graph['nodes'] ?? array()) as $other) {
        if (((string) $other['id'] !== (string) $node['id']) && (ws_flow_box_name($other) === $name)) {
            return $name . ' (' . (string) $node['id'] . ')';
        }
    }

    return $name;
}

/**
 * The last line of a task a box opens (ws_flow_task_description()): the flow
 * by the name its run started with, the run and the box. It leads from the
 * task back to its run, and a box tried again finds its own task by it.
 *
 * @param string $flow_name the name the run keeps in its context
 * @param int    $run_id
 * @param string $box_name  ws_flow_box_unique_name()
 * @return string
 */
function ws_flow_task_marker($flow_name, $run_id, $box_name)
{
    return lang(array('string' => 'Opened by the flow “{var:1}”, run {var:2}, at the box {var:3}.', 'vars' => array((string) $flow_name, (int) $run_id, (string) $box_name)));
}

/**
 * The context a run keeps from its start, written once: how it was started,
 * from which box, the flow's home channel (or the channel its starter named,
 * ws_flow_run_channel_check()) and name as they were then. A draft save may
 * change the flow's home at once, so the channel a run opens its tasks in,
 * and whose readers read it, is the one it started with.
 *
 * @param array      $flow       ws_flows row
 * @param array      $trigger    the start box
 * @param int|null   $channel_id the channel the starter named, null for the flow's home
 * @param array|null $subject    the customer the run is about (type, id, name), null for none
 * @return array trigger, node, channel_id, flow_name; subject_name for a run about a customer
 */
function ws_flow_run_context_new($flow, $trigger, $channel_id = null, $subject = null)
{
    $context = array(
        'trigger'    => 'manual',
        'node'       => (string) $trigger['id'],
        'channel_id' => max(0, (int) ($channel_id ?? ($flow['channel_id'] ?? 0))),
        'flow_name'  => (string) ($flow['name'] ?? ''),
    );

    // The customer's name as the run starts, carried by its tasks' titles.
    if (is_array($subject) && ((int) ($subject['id'] ?? 0) > 0)) {
        $context['subject_name'] = (string) ($subject['name'] ?? '');
    }

    return $context;
}

/**
 * The context a run keeps (ws_flow_run_context_new()), an empty one for a
 * context that cannot be read.
 *
 * @param array $run ws_flow_runs row
 * @return array
 */
function ws_flow_run_context($run)
{
    $context = json_decode((string) ($run['context'] ?? ''), true);

    return is_array($context) ? $context : array();
}

/**
 * The channel a run opens its tasks in and is read through: its flow's home
 * as the run started, 0 for none (a personal flow, or a context without it).
 *
 * @param array $run ws_flow_runs row
 * @return int
 */
function ws_flow_run_channel_id($run)
{
    return max(0, (int) (ws_flow_run_context($run)['channel_id'] ?? 0));
}

/**
 * What a person may do with a run, from what they may do with its flow and
 * the channel the run was started in (ws_flow_run_channel_id()):
 *   edit  the flow is theirs to change: they read and cancel its runs
 *   read  they read the run's channel, and may run the flow or started this
 *         run (a run of a flow paused since); or they started it and may
 *         still run the flow while $own_run says the channel does not
 *         count (a person share lets them run it, who may not read its
 *         home, or the run has no channel: a flow with no home)
 *   ''    nothing: a run started in a channel they do not read stays out of
 *         their sight, even when the flow's home is now one they read and
 *         they started it; a view share reads the flow, not its runs
 *
 * @param string $flow_access      ws_flow_access()
 * @param bool   $is_starter       they started the run
 * @param bool   $channel_readable they read the channel the run was started in
 * @param bool   $own_run          the run has no channel, or a person share gives them run (ws_flow_run_own_reach())
 * @return string edit | read | ''
 */
function ws_flow_run_access_from($flow_access, $is_starter, $channel_readable, $own_run = false)
{
    if ($flow_access === 'edit') {
        return 'edit';
    }

    if ($is_starter && $own_run && ($flow_access === 'run')) {
        return 'read';
    }

    return ($channel_readable && (($flow_access === 'run') || $is_starter)) ? 'read' : '';
}

/**
 * May the person cancel the run? The flow's editors, and whoever started it.
 *
 * @param string $access     ws_flow_run_access()
 * @param bool   $is_starter
 * @return bool
 */
function ws_flow_run_cancel_allowed($access, $is_starter)
{
    return ($access === 'edit') || (($access === 'read') && $is_starter);
}

/**
 * Why a box of a run may not be tried again or skipped by hand, '' when it
 * may: only a failed box (one that stopped half way included), of a run that
 * is still going or ended failed. Pure.
 *
 * @param string $run_status  the run's status
 * @param string $step_status the box's status
 * @return string '' | not_failed | ended
 */
function ws_flow_step_mend_refusal($run_status, $step_status)
{
    if ((string) $step_status !== 'failed') {
        return 'not_failed';
    }

    return in_array((string) $run_status, array('running', 'waiting', 'failed'), true) ? '' : 'ended';
}

/**
 * The boxes skipped behind a box: those an arrow from it leads into that are
 * skipped, and on through the skipped boxes after them, in the order they
 * are reached. When the box is tried again or skipped by hand these are
 * taken back and walked again (ws_flow_walk() works out each one anew from
 * the boxes before it, so one also skipped for another reason is skipped
 * again). Pure.
 *
 * @param array  $graph   ws_flow_graph_normalize()
 * @param array  $steps   node id => status, outcome
 * @param string $node_id
 * @return string[]
 */
function ws_flow_skipped_behind($graph, $steps, $node_id)
{
    $out = array();
    $seen = array((string) $node_id => true);
    $queue = array((string) $node_id);

    while (!empty($queue)) {
        $from = array_shift($queue);

        foreach ((array) ($graph['edges'] ?? array()) as $edge) {
            $to = (string) $edge['to'];

            if (((string) $edge['from'] !== $from) || isset($seen[$to]) || isset($edge['back'])) {
                continue;
            }

            if ((string) ($steps[$to]['status'] ?? '') === 'skipped') {
                $seen[$to] = true;
                $out[] = $to;
                $queue[] = $to;
            }
        }
    }

    return $out;
}

/**
 * The boxes of a run as the walk reads them; a later pass of a box stands
 * for it.
 *
 * @param array[] $rows ws_flow_run_steps rows, oldest first
 * @return array node id => status, outcome
 */
function ws_flow_step_states($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        $out[(string) $row['node_id']] = array('status' => (string) $row['status'], 'outcome' => (string) $row['outcome']);
    }

    return $out;
}

/**
 * The result a run's flag shows: the sentence of the box that failed it
 * first for a failed run, else the sentence of the box that moved last (a
 * box still open counts as the latest), so a run done shows what it ended
 * on and a waiting one what it waits at. A box not reached (skipped) comes
 * after every other box whenever it settled: the walk writes it in the
 * same second as the box the run ended on, with a larger id. Boxes without
 * a sentence are passed over; none at all gives ''. Trimmed and cut to
 * WS_FLOW_RUN_RESULT_CHARS. Pure.
 *
 * @param string  $run_status ws_flow_run_statuses()
 * @param array[] $lines      status, text (as the reader is shown it), finished_at, id
 * @return string
 */
function ws_flow_run_result_pick($run_status, $lines)
{
    $best = null;
    $best_key = null;

    foreach ((array) $lines as $line) {
        $text = trim((string) ($line['text'] ?? ''));

        if ($text === '') {
            continue;
        }

        $finished = (int) ($line['finished_at'] ?? 0);
        $id = (int) ($line['id'] ?? 0);

        if (($run_status === 'failed') && ((string) ($line['status'] ?? '') === 'failed')) {
            // The box the run stopped at, else the first failure: the
            // earliest settled, a failed box never being open.
            $key = array(!empty($line['stopped']) ? 1 : 0, -$finished, -$id);
        } elseif ((string) ($line['status'] ?? '') === 'skipped') {
            $key = array(-2, $finished, $id);
        } else {
            $key = array(-1, ($finished > 0) ? $finished : PHP_INT_MAX, $id);
        }

        if (($best_key === null) || ($key > $best_key)) {
            $best_key = $key;
            $best = $text;
        }
    }

    return ($best === null) ? '' : mb_substr($best, 0, WS_FLOW_RUN_RESULT_CHARS);
}

/* ---------------------------------------------------------------------------
   Runs
   --------------------------------------------------------------------------- */

/**
 * One run.
 *
 * @param int $id
 * @return array|null
 */
function ws_flow_run($id)
{
    if (!ws_flows_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_flow_runs WHERE id = '" . (int) $id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The boxes a run has reached, oldest first.
 *
 * @param int $run_id
 * @return array[]
 */
function ws_flow_run_steps($run_id)
{
    return (array) db_items("SELECT * FROM ws_flow_run_steps WHERE run_id = '" . (int) $run_id . "' ORDER BY id");
}

/**
 * The graph a run follows: the version it started on, read once a request.
 * A version changes only as a table column it names changes its type
 * (ws_wtable_retype_flows_write()), so a box about to run reads it again: a
 * request that carries boxes out for a while would compare the converted
 * cells with the condition as it was.
 *
 * @param array $run
 * @param bool  $fresh read it again
 * @return array
 */
function ws_flow_run_graph($run, $fresh = false)
{
    static $graphs = array();

    $version_id = (int) $run['version_id'];

    if ($fresh || !isset($graphs[$version_id])) {
        $version = ws_flow_version($version_id);
        $graphs[$version_id] = is_array($version) ? ws_flow_graph_of($version) : ws_flow_graph_empty();
    }

    return $graphs[$version_id];
}

/**
 * Does the person read the channel the run was started in (a public or
 * private one)? Read once a request per person and channel
 * (ws_flow_channel_readable()): a listing asks it for every run, and most of
 * a flow's runs share one channel.
 *
 * @param array $viewer
 * @param array $run
 * @return bool
 */
function ws_flow_run_channel_readable($viewer, $run)
{
    return ws_flow_channel_readable($viewer, ws_flow_run_channel_id($run));
}

/**
 * The person who started a run, 0 when nobody did: an event, a time, a web
 * address, another flow's box or another action's chain began it. What the
 * runs list, a run's panel, the API and the webhooks say. The column
 * started_by holds the flow's owner for such a run, and the rights that rest
 * on the starter (ws_flow_run_access(), ws_step_starter_refusal(), a task
 * box's "creator") read the column. Pure.
 *
 * @param array $run ws_flow_runs row: started_by, start_key, context
 * @return int
 */
function ws_flow_run_starter($run)
{
    $context = ws_flow_run_context($run);

    // Run now, on the canvas or on a converted action's card.
    if ((int) ($context['by_hand'] ?? 0) > 0) {
        return (int) $context['by_hand'];
    }

    $by_hand = (((string) ($context['trigger'] ?? 'manual') === 'manual') && ((string) ($context['source'] ?? '') === ''))
        || (strpos((string) ($run['start_key'] ?? ''), 'manual:') === 0);

    return $by_hand ? (int) ($run['started_by'] ?? 0) : 0;
}

/**
 * What the start box says of who started its run (ws_flow_run_starter()).
 *
 * @param array $run ws_flow_runs row
 * @return string
 */
function ws_flow_run_starter_said($run)
{
    $starter = ws_flow_run_starter($run);

    return ($starter > 0) ? lang(array('string' => 'Started by {var:1}.', 'vars' => ws_person_name($starter))) : lang('Started on its own.');
}

/**
 * Did this run act for an owner the flow had before (flow_takeover.php)? It
 * holds what that owner could read, and its boxes would act in their name.
 * Pure.
 *
 * @param array $flow ws_flows row
 * @param array $run  ws_flow_runs row: actor_id
 * @return bool
 */
function ws_flow_run_before_owner($flow, $run)
{
    return ((int) ($run['actor_id'] ?? 0) > 0) && ((int) $run['actor_id'] !== (int) $flow['owner_id']);
}

/**
 * Has the flow runs of an owner it had before (ws_flow_run_before_owner())?
 *
 * @param array $flow ws_flows row
 * @return bool
 */
function ws_flow_runs_before_owner($flow)
{
    return (bool) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND actor_id > 0 AND actor_id <> '" . (int) $flow['owner_id'] . "' LIMIT 1");
}

/**
 * What the person may do with a run (ws_flow_run_access_from()). Nobody
 * reaches the runs of a deleted flow. Whoever may change the flow reads a
 * run of an earlier owner only as somebody who may run the flow does:
 * through the channel it was started in, or having started it.
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array|null $run
 * @return string edit | read | ''
 */
function ws_flow_run_access($viewer, $flow, $run)
{
    if (!is_array($flow) || !is_array($run) || empty($viewer['member']) || ((string) $flow['status'] === 'binned') || ((int) $run['flow_id'] !== (int) $flow['id'])) {
        return '';
    }

    $flow_access = ws_flow_access($viewer, $flow);

    if (($flow_access === 'edit') && ws_flow_run_before_owner($flow, $run)) {
        $flow_access = 'run';
    }

    $starter = ((int) $run['started_by'] === (int) $viewer['id']);
    $own_run = $starter && ($flow_access === 'run') && ws_flow_run_own_reach($viewer, $flow, $run);

    // Decided without the run's channel: an editor, the starter whose own
    // run the channel does not decide, and anybody else who may not run it.
    if (($flow_access === 'edit') || $own_run || (!$starter && ($flow_access !== 'run'))) {
        return ws_flow_run_access_from($flow_access, $starter, false, $own_run);
    }

    return ws_flow_run_access_from($flow_access, $starter, ws_flow_run_channel_readable($viewer, $run));
}

/**
 * Does the channel leave a starter's own run alone? When the run has none
 * (its flow had no home), or when a share made to the person lets them run
 * the flow: they may not read its home, and their run is theirs to follow.
 * Running it through the home alone does not: a run started in a channel
 * they were taken out of since stays out of their sight.
 *
 * @param array $viewer
 * @param array $flow
 * @param array $run
 * @return bool
 */
function ws_flow_run_own_reach($viewer, $flow, $run)
{
    if (ws_flow_run_channel_id($run) <= 0) {
        return true;
    }

    $person = (string) ws_flow_share_reach($viewer, $flow)['person'];

    return ($person !== '') && (ws_flow_access_rank(ws_flow_share_gives('user', $person, ws_can_schedule($viewer))) >= ws_flow_access_rank('run'));
}

/**
 * A run the person reaches, with access and its flow.
 *
 * @param array $viewer
 * @param int   $run_id
 * @return array|null the row, with access and flow
 */
function ws_flow_run_for($viewer, $run_id)
{
    $run = ws_flow_run($run_id);
    $flow = $run ? ws_flow($run['flow_id']) : null;
    $access = ws_flow_run_access($viewer, $flow, $run);

    if ($access === '') {
        return null;
    }

    $run['access'] = $access;
    $run['flow'] = $flow;

    return $run;
}

/**
 * The most runs one page of a listing reads past the ones it shows: runs
 * started in a channel the person does not read are left out, and the page
 * then ends early with a cursor to read on from.
 */
define('WS_FLOW_LIST_SCAN', 500);

/**
 * The runs of a flow the person reaches, newest first, a page at a time,
 * each with its access (ws_flow_run_access()): its owner reads them all,
 * anybody else those started in a channel they read. A page may be shorter
 * than the limit and still have a next: rows left out are passed over at
 * most WS_FLOW_LIST_SCAN at a time.
 *
 * @param array         $viewer
 * @param array         $flow
 * @param array         $filters status (open, or a run status), before_id, limit;
 *                               node and state (ws_flow_counts_states()) for
 *                               the runs of one count of a box, days for
 *                               its passed and failed (ws_flow_counts_days())
 * @param callable|null $keep    a further test a run must pass to be listed
 * @return array rows (each with access), next (the id to read on from, null on the last page)
 */
function ws_flow_runs_list($viewer, $flow, $filters = array(), $keep = null)
{
    $where = array_merge(array("flow_id = '" . (int) $flow['id'] . "'"), ws_flow_runs_status_where((string) ($filters['status'] ?? '')));

    // The runs behind one count of a box (flow_counts.php).
    if (isset($filters['node'], $filters['state'])) {
        $since = in_array((string) $filters['state'], array('passed', 'failed'), true) ? time() - (ws_flow_counts_days($filters['days'] ?? null) * 86400) : 0;
        $node_where = ws_flow_runs_node_where((string) $filters['node'], (string) $filters['state'], $since);

        if ($node_where !== '') {
            $where[] = $node_where;
        }
    }

    return ws_flow_runs_scan($where, $filters, function ($run) use ($viewer, $flow, $keep) {
        $access = ws_flow_run_access($viewer, $flow, $run);

        return (($access !== '') && (($keep === null) || $keep($run + array('access' => $access)))) ? $access : '';
    });
}

/**
 * The runs of the flows given the person reaches, newest first, a page at a
 * time, as ws_flow_runs_list() pages the runs of one flow: each with its
 * access (ws_flow_run_access()) against its own flow.
 *
 * @param array         $viewer
 * @param array         $flows   flow id => ws_flows row (ws_flows_list())
 * @param array         $filters status (open, or a run status), finished_since (Unix time), before_id, limit
 * @param callable|null $keep    a further test a run must pass to be listed
 * @return array rows (each with access), next (the id to read on from, null on the last page)
 */
function ws_flow_runs_across($viewer, $flows, $filters = array(), $keep = null)
{
    $ids = array_values(array_filter(array_map('intval', array_keys((array) $flows))));

    if (empty($ids)) {
        return array('rows' => array(), 'next' => null);
    }

    $where = array_merge(array("flow_id IN (" . implode(',', $ids) . ")"), ws_flow_runs_status_where((string) ($filters['status'] ?? '')),
        ws_flow_runs_finished_where((int) ($filters['finished_since'] ?? 0)));

    return ws_flow_runs_scan($where, $filters, function ($run) use ($viewer, $flows, $keep) {
        $flow = $flows[(int) $run['flow_id']] ?? null;
        $access = ws_flow_run_access($viewer, $flow, $run);

        return (($access !== '') && (($keep === null) || $keep($run + array('access' => $access), $flow))) ? $access : '';
    });
}

/**
 * The condition a run status filter adds: open keeps the runs still going,
 * a run status (ws_flow_run_statuses()) that one; anything else none. Pure.
 *
 * @param string $status
 * @return string[]
 */
function ws_flow_runs_status_where($status)
{
    if ($status === 'open') {
        return array("status IN ('running', 'waiting')");
    }

    return isset(ws_flow_run_statuses()[$status]) ? array("status = '" . e($status) . "'") : array();
}

/**
 * The WHERE parts of runs that ended at or after a time. updated_at is
 * written with finished_at, never before it, and is what idx_status holds.
 * Pure.
 *
 * @param int $since 0 for every run
 * @return string[]
 */
function ws_flow_runs_finished_where($since)
{
    return ((int) $since > 0) ? array("updated_at >= '" . (int) $since . "'", "finished_at >= '" . (int) $since . "'") : array();
}

/**
 * One page of runs, newest first, read in batches until the page is full:
 * a run $access_of answers '' for is passed over, at most WS_FLOW_LIST_SCAN
 * a page, after which the page ends early with a cursor to read on from.
 *
 * @param string[] $where     the conditions, joined with AND
 * @param array    $filters   before_id, limit
 * @param callable $access_of the access the person has to a run, '' for none
 * @return array rows (each with access), next
 */
function ws_flow_runs_scan($where, $filters, $access_of)
{
    $limit = max(1, min(100, (int) ($filters['limit'] ?? 50)));
    $before = (int) ($filters['before_id'] ?? 0);
    $rows = array();
    $scanned = 0;

    while (true) {
        $batch = (array) db_items("SELECT * FROM ws_flow_runs WHERE " . implode(' AND ', $where)
            . (($before > 0) ? " AND id < '" . $before . "'" : '') . " ORDER BY id DESC LIMIT " . ($limit + 1));

        foreach ($batch as $run) {
            if (count($rows) === $limit) {
                return array('rows' => $rows, 'next' => (int) $rows[$limit - 1]['id']);
            }

            $before = (int) $run['id'];
            $scanned++;
            $access = $access_of($run);

            if ($access !== '') {
                $run['access'] = $access;
                $rows[] = $run;
            }
        }

        if (count($batch) <= $limit) {
            return array('rows' => $rows, 'next' => null);
        }

        if ($scanned >= WS_FLOW_LIST_SCAN) {
            return array('rows' => $rows, 'next' => $before);
        }
    }
}

/**
 * The result a run's flag shows (ws_flow_run_result_pick()) from its boxes,
 * each sentence as the reader is shown it (ws_step_result_shown(): who may
 * not edit the run gets a condition's or a record change's plain word).
 *
 * @param array   $run   ws_flow_runs row with access
 * @param array[] $steps its boxes as the reader reads them (ws_flow_steps_as_read())
 * @param array   $graph the version's graph
 * @return string
 */
function ws_flow_run_result_of($run, $steps, $graph)
{
    $edit = ((string) ($run['access'] ?? '') === 'edit');
    $lines = array();

    foreach ((array) $steps as $step) {
        $node = ws_flow_graph_node($graph, (string) $step['node_id']);

        $lines[] = array(
            'status'      => (string) $step['status'],
            'text'        => ws_flow_text_with_reason(ws_step_result_shown(is_array($node) ? (string) $node['kind'] : '', (string) $step['outcome'], ws_flow_result_text($step['result']), $edit), (string) $step['status'], (string) $step['result'], $edit),
            'finished_at' => (int) $step['finished_at'],
            'id'          => (int) ($step['id'] ?? 0),
            'stopped'     => ((string) ($step['effect'] ?? '') === WS_FLOW_STOPPED),
        );
    }

    return ws_flow_run_result_pick((string) $run['status'], $lines);
}

/**
 * The results of a page of runs (ws_flow_run_result_of()) in one look at
 * their boxes: only the boxes that keep a sentence are read, each as the
 * reader reads it, who is asked once for all of them (ws_flow_reader()), and
 * the titles an assistant box kept likewise (ws_assist_runs_as_read()).
 *
 * @param array   $viewer
 * @param array[] $runs ws_flow_runs rows with access
 * @return array run id => text
 */
function ws_flow_runs_results($viewer, $runs)
{
    $by_id = array();
    $steps = array();
    $out = array();

    foreach ((array) $runs as $run) {
        $by_id[(int) $run['id']] = $run;
        $out[(int) $run['id']] = '';
    }

    if (empty($by_id)) {
        return $out;
    }

    $rows = (array) db_items("SELECT id, run_id, node_id, status, outcome, effect, result, finished_at FROM ws_flow_run_steps
        WHERE run_id IN (" . implode(',', array_keys($by_id)) . ") AND result IS NOT NULL AND result <> ''");

    foreach ($rows as $row) {
        $steps[(int) $row['run_id']][] = $row;
    }

    foreach ($steps as $run_id => $list) {
        $steps[$run_id] = array('steps' => $list, 'graph' => ws_flow_run_graph($by_id[$run_id]));
    }

    if (!$steps) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_scopes.php');
    $scopes = ws_change_reader_scopes();
    $items = array();

    foreach (ws_assist_runs_as_read($viewer, $steps) as $run_id => $list) {
        $items[$run_id] = array('graph' => $steps[$run_id]['graph'], 'run' => $by_id[$run_id], 'steps' => $list);
    }

    $reader = ws_flow_reader($viewer, $scopes, $items);

    foreach ($items as $run_id => $item) {
        $out[$run_id] = ws_flow_run_result_of($item['run'], ws_flow_steps_as_read($viewer, $item['steps'], $item['graph'], $scopes, $item['run'], $reader), $item['graph']);
    }

    return $out;
}

/**
 * The last run of each flow listed, as the person reaches it, for the flag
 * the list and the canvas show: the newest run of the flow, with access and
 * result. When the person may not read the newest one, the flow shows no
 * last run rather than an older one.
 *
 * @param array   $viewer
 * @param array[] $flows ws_flows_list() rows
 * @return array flow id => ws_flow_runs row with access and result
 */
function ws_flow_last_runs($viewer, $flows)
{
    $by_id = array();
    $runs = array();
    $out = array();

    foreach ((array) $flows as $flow) {
        $by_id[(int) $flow['id']] = $flow;
    }

    if (empty($by_id)) {
        return $out;
    }

    $ids = array_map('intval', (array) db_values("SELECT MAX(id) FROM ws_flow_runs
        WHERE flow_id IN (" . implode(',', array_keys($by_id)) . ") GROUP BY flow_id"));

    if (empty($ids)) {
        return $out;
    }

    foreach ((array) db_items("SELECT * FROM ws_flow_runs WHERE id IN (" . implode(',', $ids) . ")") as $run) {
        $access = ws_flow_run_access($viewer, $by_id[(int) $run['flow_id']] ?? null, $run);

        if ($access !== '') {
            $run['access'] = $access;
            $runs[(int) $run['id']] = $run;
        }
    }

    $results = ws_flow_runs_results($viewer, $runs);

    foreach ($runs as $id => $run) {
        $run['result'] = $results[$id];
        $out[(int) $run['flow_id']] = $run;
    }

    return $out;
}

/**
 * What a flow that shows no last run says instead. Runs are swept
 * WS_FLOW_RUNS_KEEP after they ended, so no run says only that there was none
 * in those days; "Not run yet" is said where it is known: a flow never
 * published, or first published within them. Pure.
 *
 * @param bool $unread          a run is there that the person may not read
 * @param int  $first_published when its first version was published, 0 for never
 * @param int  $last_start      when it last started on its own, 0 when not known
 * @param int  $now
 * @return string
 */
function ws_flow_no_run_text($unread, $first_published, $last_start, $now)
{
    if ($unread) {
        return lang('No run to show');
    }

    $days = (int) (WS_FLOW_RUNS_KEEP / 86400);

    if ((int) $last_start > 0) {
        return lang(array('string' => 'No run in the last {var:1} days; last started on {var:2}', 'vars' => array($days, pg_short_time_text($last_start, 'date'))));
    }

    if (((int) $first_published <= 0) || ((int) $first_published > (int) $now - WS_FLOW_RUNS_KEEP)) {
        return lang('Not run yet');
    }

    return lang(array('string' => 'No run in the last {var:1} days', 'vars' => $days));
}

/**
 * When flows last started on their own, from the starts their anchors keep
 * (ws_scheduled_runs, which are not swept). Only starts older than the runs
 * kept: a later one would have its run. A flow on customers who stopped
 * ordering looks for them every hour, whether it finds one or not, so its
 * looks are no starts.
 *
 * @param int[] $flow_ids
 * @param int   $before   only starts before this moment
 * @return array flow id => Unix time
 */
function ws_flows_last_starts($flow_ids, $before)
{
    $ids = array_values(array_filter(array_map('intval', (array) $flow_ids)));
    $out = array();

    if (empty($ids) || !function_exists('ws_scheduled_anchor_ready') || !ws_scheduled_anchor_ready()) {
        return $out;
    }

    foreach ((array) db_items("SELECT a.flow_id, MAX(r.started_at) AS started_at
        FROM ws_scheduled_actions AS a
        INNER JOIN ws_scheduled_runs AS r ON r.action_id = a.id AND r.status = 'done' AND r.started_at < '" . (int) $before . "'
        INNER JOIN ws_flows AS f ON f.id = a.flow_id
        LEFT JOIN ws_flow_versions AS v ON v.id = f.version_id
        WHERE a.flow_id IN (" . implode(',', $ids) . ") AND a.anchor IN ('hidden', 'converted') AND a.last_run_at > 0
            AND IFNULL(v.graph, '') NOT LIKE '%\"kind\":\"no_order\"%'
        GROUP BY a.flow_id") as $row) {
        $out[(int) $row['flow_id']] = (int) $row['started_at'];
    }

    return $out;
}

/**
 * What each flow listed without a last run says instead
 * (ws_flow_no_run_text()), in a few reads for the whole list.
 *
 * @param array[] $flows ws_flows rows
 * @param array   $last  ws_flow_last_runs() of them
 * @return array flow id => text, only for the flows without a last run
 */
function ws_flows_no_run_texts($flows, $last)
{
    $ids = array();
    $out = array();

    foreach ((array) $flows as $flow) {
        if (!isset($last[(int) $flow['id']])) {
            $ids[] = (int) $flow['id'];
        }
    }

    if (empty($ids)) {
        return $out;
    }

    $now = time();
    $in = implode(',', $ids);
    $unread = array_fill_keys(array_map('intval', (array) db_values("SELECT DISTINCT flow_id FROM ws_flow_runs WHERE flow_id IN (" . $in . ")")), true);
    $published = array();

    foreach ((array) db_items("SELECT flow_id, MIN(published_at) AS published_at FROM ws_flow_versions WHERE flow_id IN (" . $in . ") GROUP BY flow_id") as $row) {
        $published[(int) $row['flow_id']] = (int) $row['published_at'];
    }

    $starts = ws_flows_last_starts($ids, $now - WS_FLOW_RUNS_KEEP);

    foreach ($ids as $id) {
        $out[$id] = ws_flow_no_run_text(isset($unread[$id]), $published[$id] ?? 0, $starts[$id] ?? 0, $now);
    }

    return $out;
}

/**
 * How many flows are running now for the person: flows with a run still
 * going (running, or waiting for an answer, a time or an event:
 * ws_flow_run_open()) that they may read (ws_flow_run_access()), each flow
 * once. The main menu's Automation flows row shows it (pg_flows_menu_row()).
 *
 * Reads the newest WS_FLOW_LIST_SCAN open runs without their context; a
 * run's context, which names the channel it is read through, is read only
 * for the flows the person does not edit, and only for the runs that could
 * reach them (they may run the flow, or they started the run).
 *
 * @param array $viewer ws_viewer()
 * @return int
 */
function ws_flows_running_count($viewer)
{
    if (!ws_flows_ready() || empty($viewer['member'])) {
        return 0;
    }

    $runs = array();

    foreach ((array) db_items("SELECT id, flow_id, started_by, actor_id FROM ws_flow_runs
        WHERE status IN ('running', 'waiting') ORDER BY id DESC LIMIT " . WS_FLOW_LIST_SCAN) as $run) {
        $runs[(int) $run['flow_id']][] = $run;
    }

    if (empty($runs)) {
        return 0;
    }

    $flows = (array) db_items("SELECT id, owner_id, channel_id, status FROM ws_flows
        WHERE id IN (" . implode(',', array_map('intval', array_keys($runs))) . ") AND status <> 'binned'");

    ws_flow_share_rows_prime(array_map(function ($flow) {
        return (int) $flow['id'];
    }, $flows));

    $count = 0;
    // The flows to decide run by run, and the runs whose context is read.
    $open = array();
    $wanted = array();

    foreach ($flows as $flow) {
        $access = ws_flow_access($viewer, $flow);

        if ($access === 'edit') {
            $count++;
            continue;
        }

        foreach ($runs[(int) $flow['id']] as $run) {
            if (($access === 'run') || ((int) $run['started_by'] === (int) $viewer['id'])) {
                $open[(int) $flow['id']] = $flow;
                $wanted[] = (int) $run['id'];
            }
        }
    }

    if (empty($wanted)) {
        return $count;
    }

    $read = array();

    foreach ((array) db_items("SELECT id, flow_id, started_by, actor_id, context FROM ws_flow_runs
        WHERE id IN (" . implode(',', $wanted) . ")") as $run) {
        $flow_id = (int) $run['flow_id'];

        if (!isset($read[$flow_id]) && isset($open[$flow_id]) && (ws_flow_run_access($viewer, $open[$flow_id], $run) !== '')) {
            $read[$flow_id] = true;
        }
    }

    return $count + count($read);
}

/**
 * The run a start token named for a flow, as the person reaches it
 * (ws_flow_run_for()): null for no token, a token of the wrong shape, one
 * that started no run of the flow, or a run they may not read.
 *
 * @param array $viewer
 * @param int   $flow_id
 * @param mixed $token   as the client sent it
 * @return array|null the run, with access and flow
 */
function ws_flow_run_for_token($viewer, $flow_id, $token)
{
    if (((int) $flow_id <= 0) || !ws_flow_start_token_valid($token)) {
        return null;
    }

    $run_id = (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . (int) $flow_id . "' AND start_key = '" . e(ws_flow_start_key($token)) . "'");

    return ($run_id > 0) ? ws_flow_run_for($viewer, $run_id) : null;
}

/**
 * May a run open its tasks in a channel its starter names instead of the
 * flow's home? Only in a public or private channel (the kinds a run's
 * readers are counted in, ws_flow_share_channel_readable()) that the starter
 * reads and the flow's owner, whose name the tasks carry, may write in.
 *
 * @param array|null $channel       ws_channels row
 * @param bool       $starter_reads the starter reads it
 * @param bool       $owner_posts   the flow's owner may write in it
 * @return bool
 */
function ws_flow_run_channel_allowed($channel, $starter_reads, $owner_posts)
{
    return is_array($channel) && in_array((string) ($channel['kind'] ?? ''), array('public', 'private'), true) && $starter_reads && $owner_posts;
}

/**
 * Whether a run of the flow may be started in the channel the person names
 * (ws_flow_run_channel_allowed()): the check of a start over the API and of
 * the composer's Start a flow. A channel that is gone, or one they do not
 * read, is refused as one the owner may not write in, so whether it exists
 * is not told.
 *
 * @param array      $viewer     the starter
 * @param array      $flow       ws_flows row
 * @param int        $channel_id
 * @param array|null $owner      the flow's owner (ws_change_viewer_for_id()), read when left out
 * @return array ok, error, status, field, channel_id
 */
function ws_flow_run_channel_check($viewer, $flow, $channel_id, $owner = null)
{
    $channel_id = (int) $channel_id;
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
    $owner = $owner ?? ws_change_viewer_for_id($flow['owner_id']);
    $starter_reads = is_array($channel) && ws_can_read_channel($viewer, $channel);
    $owner_posts = is_array($channel) && is_array($owner) && ws_can_post_channel($owner, $channel);

    if (!ws_flow_run_channel_allowed($channel, $starter_reads, $owner_posts)) {
        return ws_flow_refusal(lang('A run is started only in a public or private channel you read and the owner of the flow may write in.'), 403, 'channel_id');
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'channel_id' => $channel_id);
}

/**
 * Whether a run may be about the contact the person names: one that exists
 * and that they read (ws_flow_run_contact_readable()). A contact they do not
 * read is refused as one that is not there, so whether it exists is not told.
 *
 * @param array $viewer     the starter
 * @param int   $contact_id
 * @return array ok, error, status, field, subject (type, id, name)
 */
function ws_flow_run_contact_check($viewer, $contact_id)
{
    $contact_id = (int) $contact_id;
    $row = ($contact_id > 0) ? db_item("SELECT id, first_name, last_name, company, email_address, business_country FROM contacts WHERE id = '" . $contact_id . "'") : null;

    if (!$row || !ws_flow_run_contact_readable($viewer, ws_viewer_contacts_open($viewer, array($contact_id)), $contact_id)) {
        return ws_flow_refusal(lang('That customer could not be found.'), 422, 'contact_id');
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'subject' => array('type' => 'contact', 'id' => $contact_id, 'name' => pg_contact_heading_name($row)));
}

/**
 * Whether the person may start a run of the flow now: the checks of
 * ws_flow_run_start(), made on their own so that the API's dry run meets the
 * same refusals. The flow is live with a version that is started by hand,
 * the person may run it, its owner is still on the staff (the run acts with
 * their rights), and it is neither too busy nor started too often. A token
 * already used for this flow is no refusal: it names the run it started, and
 * is looked up before the other refusals, so a start retried after the flow
 * was paused or its owner left still answers the run it started. A person
 * who may no longer run the flow (it was paused, or their share was lowered
 * to view) gets that run back while they may read it
 * (ws_flow_run_for_token()); anybody else gets the 404 of a flow they cannot
 * see, or the 403 of a flow shared with them at view, never a refusal of the
 * token's shape. A channel_id names the channel the run opens its tasks in
 * instead of the flow's home (ws_flow_run_channel_check(), 403 otherwise);
 * a token's run is answered whatever channel the retry names. A contact_id
 * makes the run about that customer (ws_flow_run_contact_check()): its start
 * key is the flow's and the contact's (ws_flow_contact_start_key()) in place
 * of the token's, and the flow's open run about them is answered, before the
 * limits, as a token's run is (ws_flow_run_subject_answer()).
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array      $data   token (optional, ws_flow_start_token_valid()), channel_id (optional), contact_id (optional)
 * @return array ok, error, status, field, version, graph, trigger, start_key ('' when one is to be made), existing (the run the token started or the customer's open run, 0 for none), channel_id (the run's channel, null for the flow's home), subject (the customer, null for none)
 */
function ws_flow_run_start_check($viewer, $flow, $data = array())
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    $token = $data['token'] ?? '';

    // The run a token started, answered as its version stands.
    $found = function ($run, $start_key) {
        $version = ws_flow_version($run['version_id']);
        $graph = is_array($version) ? ws_flow_graph_of($version) : ws_flow_graph_empty();

        return array(
            'ok'         => true,
            'error'      => '',
            'status'     => 200,
            'field'      => '',
            'start_key'  => $start_key,
            'version'    => is_array($version) ? $version : array('id' => 0, 'n' => 0),
            'graph'      => $graph,
            'trigger'    => ws_flow_trigger_node($graph),
            'existing'   => (int) $run['id'],
            'channel_id' => null,
            'subject'    => null,
        );
    };

    $access = ws_flow_access($viewer, $flow);

    // Somebody who may not run the flow, or no longer may (it was paused, or
    // their share was lowered to view), gets the run their token started
    // while they may read it. Otherwise a flow they do not reach is a 404,
    // and a flow shared at view is looked at, not run.
    if (($access === '') || ($access === 'view')) {
        $retried = is_array($flow) ? ws_flow_run_for_token($viewer, (int) $flow['id'], $token) : null;

        if ($retried) {
            return $found($retried, ws_flow_start_key($token));
        }

        return ($access === 'view')
            ? ws_flow_refusal(lang('You can look at this flow but not run it.'), 403)
            : ws_flow_refusal(lang('That flow could not be found.'), 404);
    }

    if (($token !== '') && ($token !== null) && !ws_flow_start_token_valid($token)) {
        return ws_flow_refusal(lang(array('string' => 'The token of a run is 1-{var:1} letters, digits and . _ : - characters.', 'vars' => WS_FLOW_TOKEN_MAX)), 422, 'token');
    }

    $start_key = ws_flow_start_token_valid($token) ? ws_flow_start_key($token) : '';
    $existing = ($start_key !== '') ? ws_flow_run(db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND start_key = '" . e($start_key) . "'")) : null;
    $ok = array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'start_key' => $start_key);

    if ($existing) {
        return $found($existing, $start_key);
    }

    // A run about a customer: one open run per flow and contact.
    $subject = null;

    if ((int) ($data['contact_id'] ?? 0) > 0) {
        $contact = ws_flow_run_contact_check($viewer, $data['contact_id']);

        if (!$contact['ok']) {
            return $contact;
        }

        $subject = $contact['subject'];
        $about = "flow_id = '" . (int) $flow['id'] . "' AND subject_type = 'contact' AND subject_id = '" . (int) $subject['id'] . "'";
        $open_id = (int) db_value("SELECT id FROM ws_flow_runs WHERE " . $about . " AND status IN ('running', 'waiting') ORDER BY id DESC LIMIT 1");
        $open_run = ($open_id > 0) ? ws_flow_run_for($viewer, $open_id) : null;

        switch (ws_flow_run_subject_answer($open_id, (bool) $open_run)) {
            case 'answer':
                return $found($open_run, (string) $open_run['start_key']);

            case 'busy':
                return ws_flow_refusal(lang('This flow already has an open run for that customer.'), 409, 'contact_id');
        }

        $start_key = ws_flow_contact_start_key($subject['id'], db_value("SELECT MAX(id) FROM ws_flow_runs WHERE " . $about . " AND status NOT IN ('running', 'waiting')"));
        $ok['start_key'] = $start_key;
    }

    $version = (((string) $flow['status'] === 'live') && ((int) $flow['version_id'] > 0)) ? ws_flow_version($flow['version_id']) : null;

    if (!is_array($version)) {
        return ws_flow_refusal(lang('Only a published flow that is live can be run.'));
    }

    $graph = ws_flow_graph_of($version);
    $trigger = ws_flow_trigger_node($graph);

    if (!$trigger || ((string) $trigger['kind'] !== 'manual')) {
        return ws_flow_refusal(lang('This flow is not started by hand.'));
    }

    $owner = ws_change_viewer_for_id($flow['owner_id']);

    if (!is_array($owner) || !ws_flow_builder($owner) || ws_flow_owner_disabled($flow['owner_id'])) {
        return ws_flow_refusal(lang('The owner of this flow is no longer on the staff, so it cannot run.'));
    }

    // A role-3 member's own flow: run by its owner alone, under the cap of
    // starts of all their flows (flow_member.php).
    $refused = ws_flow_member_starter_refusal(ws_flow_builder_kind($owner), $flow['owner_id'], $viewer['id']);

    if ($refused !== '') {
        return ws_flow_refusal($refused, 403);
    }

    $refused = ws_flow_member_starts_check($owner);

    if ($refused !== '') {
        return ws_flow_refusal($refused);
    }

    $channel_id = null;

    if (array_key_exists('channel_id', $data)) {
        $channel = ws_flow_run_channel_check($viewer, $flow, $data['channel_id'], $owner);

        if (!$channel['ok']) {
            return $channel;
        }

        $channel_id = $channel['channel_id'];
    }

    $open = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND status IN ('running', 'waiting')");
    $recent = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND started_at > '" . (time() - 3600) . "'");

    switch (ws_flow_start_refusal($open, $recent)) {
        case 'open_runs':
            return ws_flow_refusal(lang(array('string' => 'This flow has {var:1} runs open already; it starts again once some of them end.', 'vars' => WS_FLOW_MAX_OPEN_RUNS)));

        case 'hourly':
            return ws_flow_refusal(lang(array('string' => 'This flow was started {var:1} times in the last hour; try again later.', 'vars' => WS_FLOW_STARTS_HOURLY)));
    }

    return $ok + array('version' => $version, 'graph' => $graph, 'trigger' => $trigger, 'existing' => 0, 'channel_id' => $channel_id, 'subject' => $subject);
}

/**
 * Starts a run of the flow's live version, started by the person and acting
 * as the flow's owner: the run, its start box done, the boxes after it made
 * ready, and the first of them carried out at once so that the first task is
 * there when the answer comes back. A second start with the same token (a
 * double click) meets the unique start_key and answers the run the first one
 * started. The run row is written only while the flow is still live, read in
 * the same statement, so a flow deleted meanwhile gets no run its deletion
 * missed (ws_flow_runs_cancel_for_flow()).
 *
 * @param array $viewer
 * @param array $flow
 * @param array $data see ws_flow_run_start_check()
 * @return array ok, error, status (201, or 200 for the run a token started), field, run_id, started
 */
function ws_flow_run_start($viewer, $flow, $data = array())
{
    $check = ws_flow_run_start_check($viewer, $flow, $data);

    if (!$check['ok']) {
        return $check + array('run_id' => 0, 'started' => false);
    }

    $found = function ($run_id) {
        return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'run_id' => (int) $run_id, 'started' => false);
    };

    if ($check['existing'] > 0) {
        return $found($check['existing']);
    }

    $flow_id = (int) $flow['id'];
    $start_key = ($check['start_key'] !== '') ? $check['start_key'] : 'manual:' . bin2hex(random_bytes(16));
    $context = ws_flow_run_context_new($flow, $check['trigger'], $check['channel_id'], $check['subject']);

    // A run an application started: the tasks its boxes open are marked as
    // that application's (ws_tasks.app_id), whenever the box runs.
    if (($app_id = ws_task_request_app()) > 0) {
        $context['app_id'] = $app_id;
        $context['agent'] = ws_flow_run_agent_app($app_id);
    }

    $context = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $subject_type = $check['subject'] ? (string) $check['subject']['type'] : '';
    $subject_id = $check['subject'] ? (int) $check['subject']['id'] : 0;
    $now = time();

    // Not db(): a failed statement there ends the request with an HTML page,
    // and the duplicate start key is an answer here.
    $written = db_q("INSERT INTO ws_flow_runs (flow_id, version_id, status, started_by, actor_id, start_key,
            subject_type, subject_id, context, depth, boxes_run, started_at, updated_at, finished_at)
        SELECT ?, ?, 'running', ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, 0
        FROM ws_flows WHERE id = ? AND status = 'live'",
        array($flow_id, (int) $check['version']['id'], (int) $viewer['id'], (int) $flow['owner_id'], (string) $start_key, $subject_type, $subject_id, (string) $context, $now, $now, $flow_id));

    if (!$written) {
        $existing = ((int) mysqli_errno(db::$con) === 1062)
            ? (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND start_key = '" . e($start_key) . "'")
            : 0;

        return ($existing > 0) ? $found($existing) : ws_flow_refusal(lang('The run could not be started.')) + array('run_id' => 0, 'started' => false);
    }

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_flow_refusal(lang('Only a published flow that is live can be run.')) + array('run_id' => 0, 'started' => false);
    }

    $run_id = (int) mysqli_insert_id(db::$con);

    // A request that dies before this row leaves a run without boxes, which
    // ws_flow_runs_heal() gives its start box.
    db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, outcome, attempt, ready_at, claimed_at, finished_at, result)
        VALUES ('" . $run_id . "', '" . e((string) $check['trigger']['id']) . "', 0, 'done', 'next', 1, '" . $now . "', '" . $now . "', '" . $now . "',
            '" . e(ws_flow_result_pack(lang(array('string' => 'Started by {var:1}.', 'vars' => ws_person_name($viewer['id']))))) . "')");

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was started, run {var:2}', 'vars' => array($flow['name'], $run_id))), (string) ($_SESSION['sessionusername'] ?? ''));

    ws_flow_run_announce_started($run_id, (string) $check['trigger']['id']);
    ws_flow_run_refresh($run_id);
    ws_flow_advance(WS_FLOW_BUDGET_TICK, $run_id);

    return array('ok' => true, 'error' => '', 'status' => 201, 'field' => '', 'run_id' => $run_id, 'started' => true);
}

/**
 * Writes the boxes that come next after a box of the run settled, and ends
 * the run when nothing is left open: done or failed, its owner told once by
 * the request whose UPDATE ended it. Otherwise the run reads running or
 * waiting, as its boxes stand.
 *
 * @param int $run_id
 * @return string the run's state, '' for a run that is not open
 */
function ws_flow_run_refresh($run_id)
{
    $run = ws_flow_run($run_id);

    if (!$run || !ws_flow_run_open($run['status'])) {
        return '';
    }

    $graph = ws_flow_run_graph($run);

    // Taken before the boxes are read: a box another request settles after
    // this read ends at or after the run's updated_at written below, which
    // is how ws_flow_runs_heal() knows a waiting state written from boxes
    // read too early.
    $now = time();
    $steps = ws_flow_run_steps($run['id']);
    $walk = ws_flow_loop_walk($graph, $steps);

    // Two requests that settle the boxes before a join at the same moment
    // may both find it ready: the unique (run, box, pass) keeps one row. A
    // box inside a loop runs at its item's pass (flow_loops.php).
    foreach ($walk['ready'] as $box) {
        db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, ready_at)
            VALUES ('" . (int) $run['id'] . "', '" . e($box[0]) . "', '" . (int) $box[1] . "', 'ready', '" . $now . "')");
    }

    foreach ($walk['skipped'] as $box) {
        db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, finished_at, result)
            VALUES ('" . (int) $run['id'] . "', '" . e($box[0]) . "', '" . (int) $box[1] . "', 'skipped', '" . $now . "', '" . e(ws_flow_result_pack(lang('Not reached in this run.'))) . "')");
    }

    if (!empty($walk['ready']) || !empty($walk['skipped'])) {
        $steps = ws_flow_run_steps($run['id']);
    }

    $state = ws_flow_loop_run_state($graph, $steps);

    if (ws_flow_run_open($state)) {
        if ($state !== (string) $run['status']) {
            db("UPDATE ws_flow_runs SET status = '" . e($state) . "', updated_at = '" . $now . "'
                WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting')");
        }

        return $state;
    }

    ws_flow_run_end($run, $state, $now);

    return $state;
}

/**
 * Ends an open run and tells whoever is told of it, once: by the request
 * whose UPDATE ended it.
 *
 * @param array  $run
 * @param string $state done | failed
 * @param int    $now
 */
function ws_flow_run_end($run, $state, $now)
{
    db("UPDATE ws_flow_runs SET status = '" . e($state) . "', finished_at = '" . (int) $now . "', updated_at = '" . (int) $now . "'
        WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting')");

    if ((int) mysqli_affected_rows(db::$con) === 1) {
        ws_flow_run_tell_owner($run, $state);
        ws_flow_run_announce_end((int) $run['id'], $state);
        ws_flow_anchor_run_ended($run, $state);

        // The third failed run in a row pauses a duty of the Site keeper.
        if (pg_user_id_is_keeper($run['actor_id'] ?? 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
            ws_keeper_run_ended($run, $state, (int) $now);
        }
    }
}

/**
 * Tells the flow's owner that a run ended, in their inbox. The sentence sits
 * beside the inbox row as a scheduled action's notice does
 * (ws_scheduled_notices), so the line names the flow and the run; the
 * notice's action_id holds the run, which the line opens. A chain of runs
 * that start one another tells its root's owner on one line
 * (flow_run_chain_notice.php). A run of another owner's flow in a chain gets
 * a line of its own ('separate'): the inbox keys a line by its channel,
 * message and task, all 0 here, so a line still unread would otherwise take
 * the sentence of any later run of any of the owner's flows, and a failure
 * would be written over by an unrelated success. The start box's tell
 * choice may keep a run's end from the owner (ws_flow_run_tell_wanted()).
 *
 * @param array  $run
 * @param string $state done | failed
 * @param int    $for   whom to tell in the owner's place, 0 for the owner
 * @return int the inbox row, 0 when nobody was told
 */
function ws_flow_run_tell_owner($run, $state, $for = 0)
{
    $flow = ws_flow($run['flow_id']);
    $owner_id = $flow ? (((int) $for > 0) ? (int) $for : (int) $flow['owner_id']) : 0;

    // A failed run of the Site keeper is told to those who answer for it.
    if (pg_user_id_is_keeper($owner_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
        $told = 0;

        foreach (($state === 'failed') ? ws_site_keeper_told() : array() as $user_id) {
            $told = max($told, ws_flow_run_tell_owner($run, $state, $user_id));
        }

        return $told;
    }

    if (($owner_id <= 0) || !ws_is_team_member($owner_id)) {
        return 0;
    }

    $chained = ws_flow_run_tell_chain($run, $state, $flow, $owner_id);

    if ($chained !== null) {
        return $chained;
    }

    // Told alone: by the start box's choice of the version the run used.
    $tell = ws_flow_tell_of(ws_flow_run_graph($run));

    if (!ws_flow_run_tell_wanted($tell, $tell, $state, false)) {
        return 0;
    }

    $text = ws_flow_chain_notice_text($flow['name'], (int) $run['id'], 0, ($state === 'failed') ? ws_flow_run_failure($run, $flow) : null);
    $inbox_id = ws_notify($owner_id, 'flow_finished', array('channel_id' => 0, 'message_id' => 0, 'actor_id' => 0, 'separate' => true));

    // The notice keeps the run's id where a scheduled action's notice keeps
    // the action's, so the line opens that run on the canvas
    // (ws_inbox_flow_run()).
    if (($inbox_id > 0) && ws_scheduled_chains_ready()) {
        db("REPLACE INTO ws_scheduled_notices (inbox_id, action_id, text, created_at)
            VALUES ('" . (int) $inbox_id . "', '" . (int) $run['id'] . "', '" . e(mb_substr($text, 0, 1000)) . "', '" . time() . "')");
    }

    return $inbox_id;
}

/* ---------------------------------------------------------------------------
   Carrying out the boxes
   --------------------------------------------------------------------------- */

/**
 * Takes a ready box for this request: a conditional UPDATE, so of two
 * requests that meet only the one whose UPDATE changed the row runs it.
 *
 * @param array $step ws_flow_run_steps row
 * @return bool
 */
function ws_flow_step_claim($step)
{
    db("UPDATE ws_flow_run_steps SET status = 'running', claimed_at = '" . time() . "', attempt = attempt + 1
        WHERE id = '" . (int) $step['id'] . "' AND status = 'ready'");

    return (int) mysqli_affected_rows(db::$con) === 1;
}

/**
 * A ready row as the claim (ws_flow_step_claim()) left it: running, its try
 * counted, claimed now. A box on its second try knows it is one
 * (ws_flow_step_task() looks for the first try's task), and a box whose
 * deadline counts from its claim (the Pinegrap AI and agent boxes) counts
 * from this one, not from the 0 or the earlier try the row was read with.
 * Pure.
 *
 * @param array $row ws_flow_run_steps row, read while ready
 * @param int   $now the moment of the claim
 * @return array
 */
function ws_flow_step_claimed($row, $now)
{
    $row['status'] = 'running';
    $row['attempt'] = (int) ($row['attempt'] ?? 0) + 1;
    $row['claimed_at'] = (int) $now;

    return $row;
}

/**
 * Marks an open run as running now. A box is settled only after this, so a
 * request that dies between settling a box and writing what comes after it
 * leaves a run that reads running and is touched by nobody: a running run is
 * always touched within WS_FLOW_LOCK (its boxes are claimed, or stop half
 * way and are taken care of), so ws_flow_runs_heal() knows such a run by its
 * age and walks it again. A walk of another request that read the boxes
 * before this box settled may still write waiting over this mark; the run
 * then has a box that ended at or after its last write, which the heal looks
 * for too. An ended run stays as it is.
 *
 * @param int $run_id
 */
function ws_flow_run_touch($run_id)
{
    db("UPDATE ws_flow_runs SET status = 'running', updated_at = '" . time() . "'
        WHERE id = '" . (int) $run_id . "' AND status IN ('running', 'waiting')");
}

/**
 * Ends a box the way it went and writes what comes after it. Only from the
 * state it was read in: a box another request settled, or a run cancelled
 * meanwhile, is left as it is. The run is walked again either way, so a
 * request that lost the box puts back the state its mark of the run changed.
 * A waiting box settles on the wait and the try it was read in: an answer
 * that comes for an earlier try changes nothing once the box waits for its
 * next try or for what that one asked. The tries before stay named with it.
 * A box let go because its run ended is held instead when the run stopped at
 * a box (flow_message_ceiling.php): Try again on that box goes on with it.
 * A box that fails in a run about somebody who is gone ends the run as left
 * (flow_run_gone.php).
 *
 * @param array  $step    ws_flow_run_steps row
 * @param string $from    the state it was in (running, waiting)
 * @param string $status  done | failed | skipped
 * @param string $outcome the arrow it leaves on, '' for none
 * @param string $text    how it went, in a sentence
 * @param array  $data    values the boxes after it may read
 * @return bool whether this request settled it
 */
function ws_flow_step_settle($step, $from, $status, $outcome, $text, $data = array())
{
    if ($status === 'skipped') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_message_ceiling.php');

        if (ws_flow_run_held((int) $step['run_id'])) {
            ws_flow_step_hold($step, $from);

            return false;
        }
    }

    if ($status === 'failed') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_gone.php');
        $run = ws_flow_run((int) $step['run_id']);

        if (is_array($run) && ws_flow_run_leave_gone($run)) {
            return true;
        }
    }

    ws_flow_run_touch((int) $step['run_id']);

    db("UPDATE ws_flow_run_steps SET status = '" . e($status) . "', outcome = '" . e($outcome) . "',
            result = '" . e(ws_flow_result_pack($text, $data + ws_flow_earlier_kept($step))) . "', finished_at = '" . time() . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = '" . e($from) . "'" . ws_flow_step_same_wait($step, $from));

    $settled = ((int) mysqli_affected_rows(db::$con) === 1);

    ws_flow_run_refresh((int) $step['run_id']);

    return $settled;
}

/**
 * The SQL that holds a write to the wait and the try a waiting box was read
 * in: its status alone reads waiting again on the next try. Nothing for a
 * box read in another state. Pure but for the escaping.
 *
 * @param array  $step ws_flow_run_steps row
 * @param string $from the state it was read in
 * @return string " AND ..." or ''
 */
function ws_flow_step_same_wait($step, $from)
{
    if (((string) $from !== 'waiting') || !isset($step['wait_key'], $step['attempt'])) {
        return '';
    }

    return " AND wait_key = '" . e((string) $step['wait_key']) . "' AND attempt = '" . (int) $step['attempt'] . "'";
}

/**
 * The tries of a box that failed before the one it is on, as its stored
 * result keeps them (data.earlier): a list and no plain value, so no later
 * box can fill it into a text. Pure.
 *
 * @param string $stored ws_flow_run_steps.result
 * @return array[] at, why
 */
function ws_flow_earlier($stored)
{
    $result = is_string($stored) ? json_decode($stored, true) : null;
    $earlier = $result['data']['earlier'] ?? null;

    return array_values(array_filter(is_array($earlier) ? $earlier : array(), 'is_array'));
}

/**
 * The same as the data a box's next result keeps on, empty for none. Pure.
 *
 * @param array $step ws_flow_run_steps row
 * @return array
 */
function ws_flow_earlier_kept($step)
{
    $earlier = ws_flow_earlier((string) ($step['result'] ?? ''));

    return empty($earlier) ? array() : array('earlier' => $earlier);
}

/**
 * Runs a request left half walked, which nothing else would look at again:
 * - running, but nobody touched them for WS_FLOW_LOCK seconds
 *   (ws_flow_run_touch()): a request died after it settled a box and before
 *   it wrote the boxes after it, or after it wrote the run and before its
 *   start box;
 * - waiting, untouched as long, with a box that ended at or after the run's
 *   last write: a walk that read the boxes just before that box ended wrote
 *   waiting over the mark the box's request had made, and that request died
 *   before it wrote what comes after the box. A run that only waits for its
 *   tasks matches only when its last box ended in the second of that write;
 *   it is walked once, to no effect, and then marked looked at.
 * Each is walked again (ws_flow_run_refresh()), a run without a single box
 * getting its start box first, and marked looked at: a run that still reads
 * running then (its boxes are ready, and the claims take them) is left for
 * another WS_FLOW_LOCK. ws_flow_due() sees the running ones only, since
 * every open screen asks it and waiting runs are many; a waiting one is
 * found on the runner's next pass (workspace_recurring_job.php runs it on
 * every tick, and any box or action that is due starts one too).
 *
 * @param int $run_id only this run, 0 for all
 * @return int how many runs were walked again
 */
function ws_flow_runs_heal($run_id = 0)
{
    $now = time();
    $healed = 0;
    $only = ((int) $run_id > 0) ? " AND id = '" . (int) $run_id . "'" : '';

    $runs = array_merge(
        (array) db_items("SELECT * FROM ws_flow_runs
            WHERE status = 'running' AND updated_at < '" . ($now - WS_FLOW_LOCK) . "'" . $only . "
            ORDER BY updated_at LIMIT 10"),
        (array) db_items("SELECT * FROM ws_flow_runs
            WHERE status = 'waiting' AND updated_at < '" . ($now - WS_FLOW_LOCK) . "'" . $only . "
            AND EXISTS (SELECT 1 FROM ws_flow_run_steps
                WHERE ws_flow_run_steps.run_id = ws_flow_runs.id AND ws_flow_run_steps.status IN ('done', 'failed', 'skipped')
                AND ws_flow_run_steps.finished_at >= ws_flow_runs.updated_at)
            ORDER BY updated_at LIMIT 10")
    );

    foreach ($runs as $run) {
        if (!db_value("SELECT id FROM ws_flow_run_steps WHERE run_id = '" . (int) $run['id'] . "' LIMIT 1")) {
            $trigger = ws_flow_trigger_node(ws_flow_run_graph($run));

            if (!$trigger) {
                db("UPDATE ws_flow_runs SET status = 'failed', finished_at = '" . $now . "', updated_at = '" . $now . "'
                    WHERE id = '" . (int) $run['id'] . "' AND status = 'running'");

                if ((int) mysqli_affected_rows(db::$con) === 1) {
                    ws_flow_run_announce_end((int) $run['id'], 'failed');
                    ws_flow_anchor_run_ended($run, 'failed');
                }

                continue;
            }

            db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, outcome, attempt, ready_at, claimed_at, finished_at, result)
                VALUES ('" . (int) $run['id'] . "', '" . e((string) $trigger['id']) . "', 0, 'done', 'next', 1, '" . $now . "', '" . $now . "', '" . $now . "',
                    '" . e(ws_flow_result_pack(ws_flow_run_starter_said($run))) . "')");
        }

        ws_flow_run_refresh((int) $run['id']);

        // Only when nobody wrote the run meanwhile: the walk's own write, or
        // another request's, carries its own moment.
        db("UPDATE ws_flow_runs SET updated_at = '" . $now . "'
            WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting') AND updated_at = '" . (int) $run['updated_at'] . "'");

        $healed++;
    }

    return $healed;
}

/**
 * Rows of several flows in turns: the first of each flow, then the second of
 * each, every flow's own in the order given and the flows in the order they
 * first come in it, so that one flow's thousands leave another flow's one
 * its place near the front. Pure.
 *
 * @param array[] $rows rows with flow_id
 * @return array[]
 */
function ws_flow_rows_in_turns($rows)
{
    $by_flow = array();
    $out = array();

    foreach ((array) $rows as $row) {
        $by_flow[(int) ($row['flow_id'] ?? 0)][] = $row;
    }

    for ($turn = 0; !empty($by_flow); $turn++) {
        foreach ($by_flow as $flow_id => $list) {
            if (!isset($list[$turn])) {
                unset($by_flow[$flow_id]);
                continue;
            }

            $out[] = $list[$turn];
        }
    }

    return $out;
}

/**
 * Is a waiting box's look only the hourly one, at a task or an approval
 * whose end an event tells (ws_flow_wake()) and which this look only makes
 * up for? Any other box looks because its own moment has come: a Wait, a
 * next try, its sending hours, an answer's time, or a task box past its
 * timeout. Pure.
 *
 * @param string $wait_key   the box's key
 * @param int    $timeout_at ws_flow_timeout_at(), 0 for none
 * @param int    $now
 * @return bool
 */
function ws_flow_look_hourly($wait_key, $timeout_at, $now)
{
    return ((ws_flow_effect_task_id($wait_key) > 0) || (ws_flow_effect_approval_id($wait_key) > 0))
        && !ws_flow_timed_out($timeout_at, $now);
}

/**
 * The looks that are due, in the order they are made: own, the boxes whose
 * own moment has come, and hourly, the looks at open tasks and approvals
 * (ws_flow_look_hourly()), each with the flows in turns
 * (ws_flow_rows_in_turns()). Pure but for its callable.
 *
 * @param array[]  $rows       due boxes, oldest look first: id, wait_key, flow_id, …
 * @param callable $timeout_at function (array $row): int, when the box runs out, 0 for never
 * @param int      $now
 * @return array own, hourly
 */
function ws_flow_looks_sorted($rows, $timeout_at, $now)
{
    $own = array();
    $hourly = array();

    foreach ((array) $rows as $row) {
        if (ws_flow_look_hourly($row['wait_key'], $timeout_at($row), $now)) {
            $hourly[] = $row;
        } else {
            $own[] = $row;
        }
    }

    return array('own' => ws_flow_rows_in_turns($own), 'hourly' => ws_flow_rows_in_turns($hourly));
}

/**
 * The waiting boxes whose next look has come (wake_at), without their
 * results, sorted for the call (ws_flow_looks_sorted()).
 *
 * @param string $only " AND run_id = ..." or ''
 * @return array own, hourly
 */
function ws_flow_looks_due($only = '')
{
    $now = time();
    $rows = (array) db_items("SELECT due.id, due.node_id, due.claimed_at, due.wait_key, due.wake_at, runs.flow_id, runs.version_id
        FROM (SELECT id, run_id, node_id, claimed_at, wait_key, wake_at FROM ws_flow_run_steps
            WHERE status = 'waiting' AND wake_at > 0 AND wake_at <= '" . $now . "'" . $only . "
            ORDER BY wake_at LIMIT " . WS_FLOW_DUE_READ . ") AS due
        LEFT JOIN ws_flow_runs AS runs ON runs.id = due.run_id
        ORDER BY due.wake_at, due.id");
    $configs = array();

    return ws_flow_looks_sorted($rows, function ($row) use (&$configs) {
        if (ws_flow_effect_task_id($row['wait_key']) <= 0) {
            return 0;
        }

        $box = (int) $row['version_id'] . ':' . $row['node_id'];

        if (!isset($configs[$box])) {
            $node = ws_flow_graph_node(ws_flow_run_graph($row), $row['node_id']);
            $configs[$box] = $node ? (array) ($node['config'] ?? array()) : array();
        }

        return ws_flow_timeout_at($configs[$box], (int) $row['claimed_at']);
    }, $now);
}

/**
 * The next ready boxes, oldest first and the flows in turns
 * (ws_flow_rows_in_turns()): a flow with thousands of ready boxes leaves
 * another flow's its place in the batch.
 *
 * @param string $only " AND run_id = ..." or ''
 * @param int[]  $full runs that had their share of this round, left out
 * @return array[] ws_flow_run_steps rows, 20 at most
 */
function ws_flow_steps_ready($only, $full)
{
    $rows = (array) db_items("SELECT due.id, runs.flow_id
        FROM (SELECT id, run_id, ready_at FROM ws_flow_run_steps
            WHERE status = 'ready' AND ready_at <= '" . time() . "'" . $only
            . (!empty($full) ? " AND run_id NOT IN (" . implode(',', array_map('intval', $full)) . ")" : '') . "
            ORDER BY ready_at, id LIMIT " . WS_FLOW_DUE_READ . ") AS due
        LEFT JOIN ws_flow_runs AS runs ON runs.id = due.run_id
        ORDER BY due.ready_at, due.id");
    $ids = array_map('intval', array_column(array_slice(ws_flow_rows_in_turns($rows), 0, 20), 'id'));

    if (empty($ids)) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_flow_run_steps WHERE id IN (" . implode(',', $ids) . ") AND status = 'ready'
        ORDER BY FIELD(id, " . implode(',', $ids) . ")");
}

/**
 * Carries the runs on: boxes that stopped half way are taken care of, runs
 * a request left half walked are walked again, then, until the time budget
 * is spent:
 * - waiting boxes whose own moment has come go on (a Wait, a next try, the
 *   sending hours, a deadline), for half of the time at most;
 * - the ready boxes are claimed and carried out (ws_flow_advance_boxes());
 *   while hourly looks are due, a fifth of the time is left for those;
 * - the hourly looks at open tasks and approvals (ws_flow_look_hourly()),
 *   and the boxes that one of them made ready.
 * In each of the three the flows take turns. A job goes on while it has
 * time; a screen's call, which somebody waits for, also stops at
 * WS_FLOW_ADVANCE_MAX boxes and WS_FLOW_LOOKS_TICK hourly looks. A box that
 * ends makes the next ones ready, which a later batch or round of the same
 * call takes. Every box and look is claimed by a conditional write, so two
 * calls that meet never carry one out twice; each is made inside
 * ws_request_carry(), as a run is nobody's own page.
 *
 * @param int $budget seconds: WS_FLOW_BUDGET_TICK on a screen, WS_FLOW_BUDGET_JOB in a job
 * @param int $run_id only this run (the one just started), 0 for all
 * @return array ran (boxes carried out), woke (waiting boxes settled)
 */
function ws_flow_advance($budget = WS_FLOW_BUDGET_TICK, $run_id = 0)
{
    $result = array('ran' => 0, 'woke' => 0);

    if (!ws_flows_ready()) {
        return $result;
    }

    $budget = max(1, (int) $budget);
    $start = microtime(true);
    $deadline = $start + $budget;
    $job = ($budget >= WS_FLOW_BUDGET_JOB);
    $only = ((int) $run_id > 0) ? " AND run_id = '" . (int) $run_id . "'" : '';

    ws_flow_steps_stale($only);
    ws_flow_runs_heal((int) $run_id);

    $looks = ws_flow_looks_due($only);
    $hourly = $job ? $looks['hourly'] : array_slice($looks['hourly'], 0, WS_FLOW_LOOKS_TICK);
    $result['woke'] = ws_flow_steps_recheck($looks['own'], $start + $budget / 2);

    $boxes = function ($most, $until) use ($only) {
        return ws_flow_advance_boxes(
            function ($full) use ($only) {
                return ws_flow_steps_ready($only, $full);
            },
            function ($row) {
                return ws_flow_step_claim($row);
            },
            function ($row) {
                ws_request_carry(function () use ($row) {
                    ws_flow_step_run(ws_flow_step_claimed($row, time()));
                });
            },
            $until,
            $most
        );
    };
    $most = $job ? PHP_INT_MAX : WS_FLOW_ADVANCE_MAX;

    $result['ran'] = $boxes($most, empty($hourly) ? $deadline : $deadline - $budget / 5);

    $woke = ws_flow_steps_recheck($hourly, $deadline);

    if ($woke > 0) {
        $result['woke'] += $woke;
        $result['ran'] += $boxes($most - $result['ran'], $deadline);
    }

    return $result;
}

/**
 * The ready boxes one call of ws_flow_advance() carries out, oldest first: a
 * batch read at a time ($select, told the runs that had their share so that
 * it leaves them out), each box taken ($claim) and carried out ($carry) in
 * turn. A round gives each run at most WS_FLOW_BOXES_PER_RUN boxes, also
 * when one batch holds more of it; once no run without its share has a box
 * to start, the next round gives every run a new share, so a lone run walks
 * on. $most in all; none started once the deadline has
 * passed. A box another request took counts for nothing; a batch that
 * starts no box ends the call when no run had its share this round. A box
 * that ends makes the next ones ready, which a later batch takes. Pure but
 * for its callables.
 *
 * @param callable $select   function (int[] $full): array[], ready rows of runs not in $full
 * @param callable $claim    function (array $row): bool, whether this request took the box
 * @param callable $carry    function (array $row), carries out a box taken
 * @param float    $deadline microtime(true) after which no box is started
 * @param int      $most     the most boxes the call carries out
 * @return int how many boxes were carried out
 */
function ws_flow_advance_boxes($select, $claim, $carry, $deadline, $most = WS_FLOW_ADVANCE_MAX)
{
    $ran = 0;
    $per_run = array();
    $full = array();

    while (($ran < $most) && (microtime(true) < $deadline)) {
        $started = 0;

        foreach ((array) $select($full) as $row) {
            if (($ran >= $most) || (microtime(true) >= $deadline)) {
                return $ran;
            }

            $id = (int) $row['run_id'];

            // A run that had its share is passed over before its box is
            // taken: a box taken and then left would wait in running until
            // the stale pass.
            if (isset($full[$id]) || !$claim($row)) {
                continue;
            }

            $per_run[$id] = ($per_run[$id] ?? 0) + 1;

            if ($per_run[$id] >= WS_FLOW_BOXES_PER_RUN) {
                $full[$id] = $id;
            }

            $ran++;
            $started++;

            $carry($row);
        }

        if ($started === 0) {
            // Nothing left for the runs still under their share: a new round
            // when some run had its share, else the call ends. Every batch
            // that starts a box counts towards $most and takes time, and a
            // round that starts none ends the call, so the loop ends.
            if (empty($full)) {
                break;
            }

            $full = array();
            $per_run = array();
        }
    }

    return $ran;
}

/**
 * Boxes running for longer than WS_FLOW_LOCK: the request that took them
 * died. One whose effect is written waits for it again, looking at it at
 * once; one without is made ready again for its second try, or fails after
 * it (ws_flow_stale_action()).
 *
 * @param string $only " AND run_id = ..." or ''
 */
function ws_flow_steps_stale($only = '')
{
    $now = time();

    foreach ((array) db_items("SELECT * FROM ws_flow_run_steps
        WHERE status = 'running' AND claimed_at < '" . ($now - WS_FLOW_LOCK) . "'" . $only . "
        ORDER BY claimed_at LIMIT 20") as $step) {

        $same = " WHERE id = '" . (int) $step['id'] . "' AND status = 'running' AND claimed_at = '" . (int) $step['claimed_at'] . "'";

        switch (ws_flow_stale_action($step)) {
            case 'resume':
                $wait = ws_flow_effect_wait($step['effect']);

                db("UPDATE ws_flow_run_steps SET status = 'waiting', wait_event = '" . e($wait['event']) . "',
                    wait_key = '" . e($wait['key']) . "', wake_at = '" . $now . "'" . $same);

                if ((int) mysqli_affected_rows(db::$con) === 1) {
                    ws_events_awaited(true);
                    ws_flow_run_refresh((int) $step['run_id']);
                }

                break;

            case 'retry':
                db("UPDATE ws_flow_run_steps SET status = 'ready'" . $same);
                break;

            default:
                ws_flow_step_settle($step, 'running', 'failed', '', ws_flow_effect_began((string) $step['effect'])
                    ? lang('The box stopped half way and may have done its work, so it was not tried again.')
                    : lang('The box stopped half way twice and was not tried again.'));
        }
    }
}

/**
 * Makes the looks given, in their order: the event that should have woken a
 * box may have been lost, or its own moment has come, so each looks at what
 * it waits for itself. Each is taken first by moving its next look an hour
 * on, from the moment it was read with, so two requests do not both look;
 * its row is read again then, as the call may have come a long way since it
 * read which are due.
 *
 * @param array[] $looks    ws_flow_looks_due(): id, wake_at
 * @param float   $deadline microtime(true) after which no look is made
 * @return int how many boxes settled
 */
function ws_flow_steps_recheck($looks, $deadline)
{
    $woke = 0;

    foreach ((array) $looks as $look) {
        if (microtime(true) >= $deadline) {
            break;
        }

        db("UPDATE ws_flow_run_steps SET wake_at = '" . (time() + WS_FLOW_RECHECK) . "'
            WHERE id = '" . (int) $look['id'] . "' AND status = 'waiting' AND wake_at = '" . (int) $look['wake_at'] . "'");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $step = db_item("SELECT * FROM ws_flow_run_steps WHERE id = '" . (int) $look['id'] . "'");

        $settled = is_array($step) && ((string) $step['status'] === 'waiting') && ws_request_carry(function () use ($step) {
            return ws_flow_step_recheck($step);
        });
        $woke += $settled ? 1 : 0;
    }

    return $woke;
}

/**
 * Carries out one box this request claimed, by its kind. A box of a run
 * cancelled meanwhile is let go; a run of a flow deleted meanwhile, which
 * nobody could see or cancel any more, is cancelled with its open boxes
 * before it opens anything; one about somebody who is gone ends as left
 * (flow_run_gone.php); every box counts against the run's limit.
 *
 * @param array $step ws_flow_run_steps row, now running
 */
function ws_flow_step_run($step)
{
    $run = ws_flow_run($step['run_id']);

    if (!$run || !ws_flow_run_open($run['status'])) {
        ws_flow_step_settle($step, 'running', 'skipped', '', lang('Not reached in this run.'));
        return;
    }

    $flow = ws_flow($run['flow_id']);
    $node = ws_flow_graph_node(ws_flow_run_graph($run, true), $step['node_id']);

    if ($flow && ((string) $flow['status'] === 'binned')) {
        ws_flow_runs_cancel_ids(array((int) $run['id']), lang('Cancelled: the flow was deleted.'));
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_gone.php');

    if (ws_flow_run_leave_gone($run)) {
        return;
    }

    if (!$flow || !$node) {
        ws_flow_step_settle($step, 'running', 'failed', '', lang('This box is not in the version of the flow the run follows.'));
        return;
    }

    db("UPDATE ws_flow_runs SET boxes_run = boxes_run + 1, updated_at = '" . time() . "'
        WHERE id = '" . (int) $run['id'] . "' AND boxes_run < '" . WS_FLOW_MAX_BOX_RUNS . "'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        ws_flow_step_settle($step, 'running', 'failed', '', lang(array('string' => 'The run reached its limit of {var:1} boxes.', 'vars' => WS_FLOW_MAX_BOX_RUNS)));
        return;
    }

    // A loop's boxes open tasks, approvals and e-mails under a cap per run.
    $refusal = ws_flow_loop_effects_check($run, $step, $node);

    // The owner as they stand now: on the team, and, while a role-3
    // member, with a box their own flow may hold (flow_member.php). What
    // the box reaches is asked by the box itself.
    if ($refusal === '') {
        $refusal = ws_flow_member_box_refusal(ws_flow_builder_kind(ws_change_viewer_for_id($run['actor_id'])), $node);
    }

    // A run of a disabled owner acts no further: a box reached or woken
    // (a wait or delay ending) fails as for an owner who left; Try again on
    // it carries the run on once the account is enabled again.
    if (($refusal === '') && ws_flow_owner_disabled($run['actor_id'])) {
        $refusal = lang('The owner of the flow is no longer on the staff, so the box did not run.');
    }

    // Flows run with the Workspace off; a box acting in it does not.
    if ($refusal === '') {
        $refusal = ws_flow_workspace_box_refusal(ws_enabled(), $node);
    }

    if ($refusal !== '') {
        ws_flow_step_settle($step, 'running', 'failed', '', $refusal);
        return;
    }

    switch ($node['kind']) {
        case 'end':
            ws_flow_step_settle($step, 'running', 'done', '', lang('The flow reached its end.'));
            return;

        // A loop's end only counts what its items gave.
        case 'for_each_end':
            ws_flow_loop_end_run($run, $step, $node);
            return;

        // A loop's list, read with the owner's rights now.
        case 'for_each':
            $owner = ws_change_viewer_for_id($run['actor_id']);

            if (!is_array($owner) || !ws_flow_builder($owner)) {
                ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
                return;
            }

            ws_flow_loop_start_run($run, $step, $node, $owner);
            return;

        // A wait acts on nothing; a date read from a value is filled with
        // the owner's rights (ws_flow_delay_run_until()).
        case 'delay':
            ws_flow_delay_run($step, $node, $run);
            return;

        // The owner's rights as they are now: somebody who has left the staff
        // opens no task in the team's name.
        case 'task':
            $owner = ws_change_viewer_for_id($run['actor_id']);

            if (!is_array($owner) || !ws_flow_builder($owner)) {
                ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the task was not opened.'));
                return;
            }

            ws_flow_step_task($run, $flow, $step, $node, $owner);
            return;

        // Another flow, started with the owner's rights now.
        case 'start_flow':
            $owner = ws_change_viewer_for_id($run['actor_id']);

            if (!is_array($owner) || !ws_flow_builder($owner)) {
                ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
                return;
            }

            ws_flow_chain_start($run, $step, $node, $owner);
            return;

        // A variable of the flow, set with the run's values read with the
        // owner's rights now.
        case 'set_variable':
            $owner = ws_change_viewer_for_id($run['actor_id']);

            if (!is_array($owner) || !ws_flow_builder($owner)) {
                ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
                return;
            }

            ws_flow_set_variable_run($run, $step, $node, $owner);
            return;

        // A split reads nothing: it takes one arm by the shares.
        case 'split':
            ws_flow_split_run($step, $node);
            return;

        // A condition, looked at with the owner's rights now.
        case 'condition':
            $owner = ws_change_viewer_for_id($run['actor_id']);

            if (!is_array($owner) || !ws_flow_builder($owner)) {
                ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
                return;
            }

            ws_flow_condition_run($run, $step, $node, $owner);
            return;
    }

    // A step (steps.php), with the owner's rights as they are now, like a
    // task box.
    if (!empty(ws_flow_kinds()[$node['kind']]['step'])) {
        $owner = ws_change_viewer_for_id($run['actor_id']);

        if (!is_array($owner) || !ws_flow_builder($owner)) {
            ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
            return;
        }

        // What the box writes meanwhile is the flow's (ws_messages_of_flow_lately()).
        $writing = ws_flow_writing((int) $run['flow_id']);
        ws_step_run($run, $step, $node, ws_flow_run_graph($run), $owner);
        ws_flow_writing($writing);
        return;
    }

    // A start box is written done as the run starts and never comes here.
    ws_flow_step_settle($step, 'running', 'failed', '', lang('This kind of box cannot run yet.'));
}

/**
 * The people a task box gives its task to, with the owner's rights. People
 * named on the box are given it as they are (ws_task_create() refuses them
 * when the owner may no longer give them work). A rule is resolved now as a
 * channel template resolves it (ws_template_assignees()), "whoever starts
 * the run" being the run's starter and "the person the event names" the
 * run's event's person or the box's fallback people
 * (ws_flow_task_event_person()); somebody it means who cannot be found, or
 * to whom the owner may not give work, leaves the task with nobody on it.
 *
 * @param array $owner
 * @param array $config        the box's settings
 * @param array $run
 * @param int   $department_id the home channel's department, for its lead
 * @return array user_ids, department_id (a department's pool), unassigned
 */
function ws_flow_step_task_people($owner, $config, $run, $department_id)
{
    $out = array('user_ids' => array(), 'department_id' => 0, 'unassigned' => false);

    if (!empty($config['assignees'])) {
        $out['user_ids'] = array_values(array_map('intval', (array) $config['assignees']));

        return $out;
    }

    $rule = (string) $config['assign'];

    if (($rule === '') || ($rule === 'none')) {
        return $out;
    }

    // The person the event names, else the box's fallback people; nobody
    // the owner may give it to leaves it with nobody on it.
    if ($rule === 'event_person') {
        $given = ws_flow_task_event_person(ws_flow_run_context($run), (array) ($config['fallback'] ?? array()), function ($user_ids) use ($owner) {
            return ws_is_team_member((int) $user_ids[0]) && ws_can_assign_to($owner, $user_ids);
        });
        $out['user_ids'] = $given['user_ids'];
        $out['unassigned'] = empty($given['user_ids']);

        return $out;
    }

    if ($rule === 'creator') {
        $starter = (int) $run['started_by'];
        $people = ws_is_team_member($starter) ? array($starter) : array();
        $wanted = true;
    } else {
        $assign = ws_template_assignees($owner, $rule, (int) $department_id);
        $people = $assign['user_ids'];
        $wanted = $assign['wanted'];
        $out['department_id'] = (int) $assign['department_id'];
    }

    if ($wanted && (empty($people) || !ws_can_assign_to($owner, $people))) {
        $out['unassigned'] = true;

        return $out;
    }

    $out['user_ids'] = $people;

    return $out;
}

/**
 * The task a box's first try opened before its request died, found by its
 * owner and the last line of its description (ws_flow_task_marker(), which
 * names the run and the box), opened since the box became ready; not by its
 * title, whose filled values ({{time}}, a record's name) may read otherwise
 * now. A
 * task another box of the run already holds is never taken, and of two the
 * newest is. The line is matched as it is: a backslash, % or _ in a name is
 * no pattern.
 *
 * @param array  $owner
 * @param int    $run_id
 * @param string $marker
 * @param int    $since  when the box became ready
 * @return int the task, 0 for none
 */
function ws_flow_step_task_find($owner, $run_id, $marker, $since)
{
    return (int) db_value("SELECT id FROM ws_tasks
        WHERE created_at >= '" . (int) $since . "'
        AND creator_id = '" . (int) $owner['id'] . "'
        AND description LIKE '%" . e(addcslashes($marker, '\\%_')) . "'
        AND NOT EXISTS (SELECT 1 FROM ws_flow_run_steps
            WHERE ws_flow_run_steps.run_id = '" . (int) $run_id . "' AND ws_flow_run_steps.effect = CONCAT('task:', ws_tasks.id))
        ORDER BY id DESC LIMIT 1");
}

/**
 * A task box: opens its task with the owner's rights, in the channel the run
 * was started in (its flow's home then, ws_flow_run_channel_id()) when there
 * is one, given to the box's people, due so many days from when the box
 * became ready; then waits for it. The task's id is written in the same
 * UPDATE that makes the box wait, right after the task is opened: from then
 * on a stale box waits again instead of opening a second task. A box tried
 * again after its request died first looks for the task its first try
 * opened, and looks at it at once when it finds it: the task may have been
 * finished meanwhile, and the event that said so woke no box. A run
 * cancelled while the box was on its way opens no task; one cancelled while
 * the task was being opened keeps its id on the box. A box with a timeout
 * says in its result when it runs out; its next look is no later than that.
 * The result is read on later days too, so it names the date
 * (pg_short_time_text()), never Today or Tomorrow (ws_scheduled_moment()).
 *
 * @param array $run
 * @param array $flow
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node  the box
 * @param array $owner the flow's owner, as the workspace sees their rights
 */
function ws_flow_step_task($run, $flow, $step, $node, $owner)
{
    $config = $node['config'];
    $context = ws_flow_run_context($run);
    $graph = ws_flow_run_graph($run);

    // The title and description filled as a step box's texts are: the
    // values of the boxes before it and of what started the run with the
    // owner's rights now, then the run's {{date}}, {{record}} and the rest.
    $values = ws_step_run_values($run, $graph, $owner, $context, $step);
    $fill = array('viewer' => $owner, 'row' => ws_step_action_row($run, $context, ws_step_run_anchor($context))) + ws_step_trigger_context($context);
    $texts = ws_flow_task_texts($config, $values, function ($text) use ($fill) {
        return ws_scheduled_fill($text, $fill);
    });

    // A title that was only values the run left empty: the box's name as the
    // canvas names it; a run about a customer adds their name.
    $title = ws_flow_task_title_customer(($texts['title'] !== '') ? $texts['title'] : ws_flow_graph_box_name($graph, $node), (string) ($context['subject_name'] ?? ''));
    $marker = ws_flow_task_marker((string) ($context['flow_name'] ?? $flow['name']), (int) $run['id'], ws_flow_box_unique_name($graph, $node));
    $channel_id = ws_flow_run_channel_id($run);
    $channel = ($channel_id > 0) ? ws_channel($channel_id) : null;
    $task_id = ((int) $step['attempt'] > 1) ? ws_flow_step_task_find($owner, (int) $run['id'], $marker, (int) $step['ready_at']) : 0;
    $adopted = ($task_id > 0);
    $unassigned = false;

    // As a step box's (ws_step_run()).
    if (!$adopted && in_array('assist', array_column($graph['nodes'], 'kind'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');

        if (ws_assist_post_hold($run, $step, $node, $graph, $owner, $texts)) {
            return;
        }
    }

    if (!$adopted) {
        $people = ws_flow_step_task_people($owner, $config, $run, $channel ? (int) $channel['department_id'] : 0);

        // The run as it is now, read again right before anything is opened:
        // a run cancelled since ws_flow_step_run() looked at it opens no
        // task. The cancel skipped this box already; this leaves it so.
        $current = ws_flow_run((int) $run['id']);

        if (!$current || !ws_flow_run_open($current['status'])) {
            ws_flow_step_settle($step, 'running', 'skipped', '', lang('Not reached in this run.'));
            return;
        }

        // The box's column of the home channel's board: its status opens
        // the task there; a column gone since, the first "To do".
        $stage = ($channel && function_exists('ws_task_stage_new_fields')) ? ws_task_stage_new_fields((int) $channel['id'], (int) ($config['stage_id'] ?? 0)) : array();

        $made = ws_task_create($owner, array(
            'status'        => !empty($stage) ? $stage['status'] : 'todo',
            'title'         => $title,
            'description'   => ws_flow_task_description($texts['description'], $marker),
            'priority'      => (string) $config['priority'],
            'due_date'      => (string) ws_flow_due_date($step['ready_at'], $config['due_in']),
            'department_id' => $people['department_id'],
            'channel_id'    => $channel ? (int) $channel['id'] : 0,
            'assignees'     => $people['user_ids'],
            'app_id'        => (int) ($context['app_id'] ?? 0),
        ));

        if (!$made['ok']) {
            ws_flow_step_settle($step, 'running', 'failed', '', lang(array('string' => 'The task could not be opened: {var:1}', 'vars' => $made['error'])));
            return;
        }

        $task_id = (int) $made['task_id'];
        $unassigned = $people['unassigned'];

        if (!empty($stage)) {
            ws_task_stage_place($task_id, $stage);
        }

        ws_flow_task_labels_put($owner, $task_id, $config['labels'] ?? array());
    }

    // Counted from the claim this request made a moment ago, which the
    // look counts from too (claimed_at).
    $now = time();
    $timeout_at = ws_flow_timeout_at($config, $now);
    $text = lang(array('string' => 'task {var:1} “{var:2}” opened', 'vars' => array(ws_task_number($task_id), $title)))
        . ($unassigned ? ' · ' . lang('with nobody on it: the people it was meant for could not be given it') : '')
        . (($timeout_at > 0) ? ' · ' . lang(array('string' => 'leaves on timeout at {var:1}', 'vars' => pg_short_time_text($timeout_at))) : '');

    db("UPDATE ws_flow_run_steps SET effect = 'task:" . $task_id . "', status = 'waiting',
            wait_event = '" . e(WS_FLOW_TASK_WAIT) . "', wait_key = 'task:" . $task_id . "', wake_at = '" . ($adopted ? $now : ws_flow_timeout_next_look($now, $timeout_at)) . "',
            result = '" . e(ws_flow_result_pack($text, array('task_id' => $task_id))) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) === 1) {
        // The list of awaited events this request read may have been read
        // before this box waited: dropped, so a status change of the task
        // later in the same request is kept for it.
        ws_events_awaited(true);
        ws_flow_run_refresh((int) $run['id']);
        ws_flow_run_announce_waiting((int) $step['id'], 'task:' . $task_id);

        return;
    }

    // The box ended while its task was being opened: the run was cancelled
    // at that very moment, or the box was given up as stopped half way. It
    // still names the task it opened, which stays as it is, so the run shows
    // it. A box made ready again for its retry is left alone: the retry
    // finds this task itself (ws_flow_step_task_find()), and a box holding
    // it would hide it from that search.
    db("UPDATE ws_flow_run_steps SET effect = 'task:" . $task_id . "'
        WHERE id = '" . (int) $step['id'] . "' AND effect = '' AND status IN ('skipped', 'failed')");
}

/**
 * The labels of a task or task_open box that may still go on its task: the
 * ones offered there now, in the box's order, at most WS_TASK_LABELS_MAX.
 * A label deleted, archived, of another channel or of a channel the owner
 * no longer reads is left out. Pure.
 *
 * @param int[] $asked   the box's labels (ws_flow_task_labels_normalize())
 * @param int[] $offered the label ids ws_labels_offered() gives for the task
 * @return int[]
 */
function ws_flow_task_labels_kept($asked, $offered)
{
    $offered = array_map('intval', (array) $offered);
    $kept = array_values(array_filter(ws_flow_task_labels_normalize($asked), function ($id) use ($offered) {
        return in_array($id, $offered, true);
    }));

    return array_slice($kept, 0, defined('WS_TASK_LABELS_MAX') ? WS_TASK_LABELS_MAX : 10);
}

/**
 * Puts a box's labels on the task it opened, with the flow owner's rights
 * (ws_task_labels_check(), ws_task_labels_write()). What may no longer go
 * on it is left out; the box never fails over a label.
 *
 * @param array $owner
 * @param int   $task_id
 * @param int[] $labels
 */
function ws_flow_task_labels_put($owner, $task_id, $labels)
{
    if (empty($labels) || !function_exists('ws_labels_ready') || !ws_labels_ready()) {
        return;
    }

    $task = ws_task((int) $task_id);

    if (!$task) {
        return;
    }

    $offered = array_map(function ($row) {
        return (int) $row['id'];
    }, ws_labels_offered($owner, (int) $task['channel_id']));
    $kept = ws_flow_task_labels_kept($labels, $offered);

    if (empty($kept)) {
        return;
    }

    $check = ws_task_labels_check($owner, $task, $kept);

    if ($check['ok']) {
        ws_task_labels_write($task, $check['ids']);
    }
}

/**
 * A waiting box looks at its task: done, cancelled or gone settles it
 * (ws_flow_task_settlement()); still open past the box's timeout
 * (ws_flow_timeout_at(), counted from its claim), it leaves on timeout
 * (ws_flow_timeout_settlement()) and the task stays open; still open before
 * it, it goes on waiting. The task's state now is what counts, not what an
 * event said about it, and a task that ended counts before the deadline. A
 * box of a run that ended is let go.
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether this request settled it
 */
function ws_flow_step_recheck($step)
{
    if (ws_flow_retry_key_until($step['wait_key']) > 0) {
        return ws_flow_retry_recheck($step);
    }

    // A failed box tried again with others waits for its turn (flow_runs_again.php).
    if (ws_flow_again_key_until($step['wait_key']) > 0) {
        return ws_flow_again_recheck($step);
    }

    // A sending box waiting for its sending hours is ready when they open.
    if (ws_flow_hours_key_until($step['wait_key']) > 0) {
        return ws_flow_retry_recheck($step, ws_flow_hours_key_until($step['wait_key']));
    }

    if (ws_flow_delay_key_until($step['wait_key']) > 0) {
        return ws_flow_delay_recheck($step);
    }

    if (ws_flow_effect_approval_id($step['wait_key']) > 0) {
        return ws_flow_approval_recheck($step);
    }

    // A Pinegrap AI box waiting for its answer (flow_ai_box.php).
    if (function_exists('ws_step_ai_key_step') && (ws_step_ai_key_step($step['wait_key']) > 0)) {
        return ws_step_ai_recheck($step);
    }

    // An agent box waiting for the agent's answer (flow_agent_box.php).
    if (function_exists('ws_step_agent_key_request') && (ws_step_agent_key_request($step['wait_key']) > 0)) {
        return ws_step_agent_recheck($step);
    }

    // An assistant's job box waiting for its job (assist_jobs.php).
    if (function_exists('ws_assist_recheck') && (ws_step_assist_key_job($step['wait_key']) > 0)) {
        return ws_assist_recheck($step);
    }

    // A table box waiting for its table's owner to be back (steps.php).
    if (ws_step_row_wait_table($step['wait_key']) > 0) {
        return ws_step_row_recheck($step);
    }

    $task_id = ws_flow_effect_task_id($step['wait_key']);
    $run = ($task_id > 0) ? ws_flow_run($step['run_id']) : null;

    if (!$run) {
        return false;
    }

    // A run that ended while the box waited (cancelled half way by a
    // request that died): the box is let go rather than looked at forever.
    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('The run ended before this box did; its task stays as it is.'));
    }

    $task = ws_task($task_id);
    $graph = ws_flow_run_graph($run);
    $routed = ws_flow_outcome_routed($graph, $step['node_id'], 'cancelled');
    $settled = ws_flow_task_settlement($task ? (string) $task['status'] : null, $routed);
    $number = ws_task_number($task_id);

    // The task still open: the box runs out at its deadline, or goes on
    // waiting with its next look no later than it. Both ends go through
    // ws_flow_step_settle(), whose write holds only while the box waits, so
    // a task finished at that moment and the deadline never both settle it.
    if ($settled['status'] === '') {
        $node = ws_flow_graph_node($graph, $step['node_id']);
        $timeout_at = $node ? ws_flow_timeout_at($node['config'] ?? array(), (int) $step['claimed_at']) : 0;
        $now = time();

        if (!ws_flow_timed_out($timeout_at, $now)) {
            if ($timeout_at > 0) {
                db("UPDATE ws_flow_run_steps SET wake_at = '" . ws_flow_timeout_next_look($now, $timeout_at) . "'
                    WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting' AND wake_at > '" . (int) $timeout_at . "'");
            }

            return false;
        }

        $timeout = ws_flow_timeout_settlement(ws_flow_outcome_routed($graph, $step['node_id'], 'timeout'));
        $hours = ws_flow_timeout_hours($node['config']);
        $text = ($timeout['status'] === 'done')
            ? lang(array('string' => 'Task {var:1} was not finished within {var:2} hours; it stays open.', 'vars' => array($number, $hours)))
            : lang(array('string' => 'Task {var:1} was not finished within {var:2} hours, and no arrow leaves the box on timeout; it stays open.', 'vars' => array($number, $hours)));

        return ws_flow_step_settle($step, 'waiting', $timeout['status'], $timeout['outcome'], $text, array('task_id' => $task_id));
    }

    switch ($settled['reason']) {
        case 'done':
            $text = lang(array('string' => 'Task {var:1} is done.', 'vars' => $number));
            break;

        case 'gone':
            $text = $routed
                ? lang(array('string' => 'Task {var:1} is gone.', 'vars' => $number))
                : lang(array('string' => 'Task {var:1} is gone, and no arrow leaves the box on cancelled.', 'vars' => $number));
            break;

        default:
            $text = $routed
                ? lang(array('string' => 'Task {var:1} was cancelled.', 'vars' => $number))
                : lang(array('string' => 'Task {var:1} was cancelled, and no arrow leaves the box on cancelled.', 'vars' => $number));
    }

    return ws_flow_step_settle($step, 'waiting', $settled['status'], $settled['outcome'], $text, array('task_id' => $task_id));
}

/**
 * A delay box claimed by this request starts to wait: in one conditional
 * write it keeps the moment it waits until (effect and wait_key, see
 * ws_flow_delay_key()), waits on no event, and has its next look then
 * (wake_at), which ws_flow_due() and ws_flow_steps_recheck() read. Its
 * result says until when, which the run view shows while it waits. A box
 * whose time is out of range (a graph published before the check) fails.
 *
 * @param array $step ws_flow_run_steps row, now running
 * @param array $node its box
 */
function ws_flow_delay_run($step, $node, $run = null)
{
    $config = ws_flow_delay_normalize($node['config'] ?? array());
    $minutes = ws_flow_delay_minutes($config);

    if ($config['mode'] === 'until') {
        $date = ws_flow_delay_run_until($run, $step, $config);
        $until = $date['until'];

        if ($until === 0) {
            return;
        }

        // A moment that has passed ends the run here when the box says so:
        // no outcome, so no box after it is reached (as an End box).
        if ($date['passed'] && ($config['passed'] === 'end')) {
            ws_flow_step_settle($step, 'running', 'done', '', lang('The moment has passed, so the run ends here.'), array('waited_until' => ws_flow_time($until)));
            return;
        }
    } elseif ((($minutes < 1) && ($config['time'] === '')) || ($minutes > WS_FLOW_DELAY_MAX)) {
        ws_flow_step_settle($step, 'running', 'failed', '', lang('The delay box has no time to wait within 90 days.'));
        return;
    } else {
        $until = ws_flow_delay_until($config, time());
    }

    // A date that has passed lets the boxes after it start at once.
    if ($until <= time()) {
        ws_flow_step_settle($step, 'running', 'done', 'done', lang('The date has passed, so it did not wait.'), array('waited_until' => ws_flow_time($until)));
        return;
    }

    $key = ws_flow_delay_key($until);
    $text = lang(array('string' => 'Waits until {var:1}.', 'vars' => pg_short_time_text($until)));

    db("UPDATE ws_flow_run_steps SET effect = '" . e($key) . "', status = 'waiting',
            wait_event = '', wait_key = '" . e($key) . "', wake_at = '" . $until . "',
            result = '" . e(ws_flow_result_pack($text, array('waited_until' => ws_flow_time($until)))) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) === 1) {
        ws_flow_run_refresh((int) $step['run_id']);
        ws_flow_run_announce_waiting((int) $step['id'], $key);
    }
}

/**
 * The moment a delay box in until mode waits until, its date filled with the
 * run's values (the owner's rights now, as a value condition reads them);
 * until 0 after it has settled the box failed: the owner left the staff, the
 * value is no date, or it is more than 90 days away.
 *
 * @param array|null $run    ws_flow_runs row
 * @param array      $step   ws_flow_run_steps row, running
 * @param array      $config ws_flow_delay_normalize()
 * @return array until (unix, 0 when settled failed), passed (bool)
 */
function ws_flow_delay_run_until($run, $step, $config)
{
    $at = $config['at'];

    if (strpos($at, '{{') !== false) {
        $owner = is_array($run) ? ws_change_viewer_for_id($run['actor_id']) : null;

        if (!is_array($owner) || !ws_flow_builder($owner)) {
            ws_flow_step_settle($step, 'running', 'failed', '', lang('The owner of the flow is no longer on the staff, so the box did not run.'));
            return array('until' => 0, 'passed' => false);
        }

        $graph = ws_flow_run_graph($run);
        $at = ws_flow_derived_fill($at, ws_step_run_values($run, $graph, $owner, ws_flow_run_context($run), $step));
    }

    $date = ws_flow_delay_until_date($config, $at, time());

    if ($date['until'] === 0) {
        ws_flow_step_settle($step, 'running', 'failed', '', $date['error']);
    }

    return array('until' => $date['until'], 'passed' => $date['passed']);
}

/**
 * A waiting delay box looks at its time (ws_flow_delay_settlement()): come,
 * it settles done; not yet (a look before it, as a clock moved), its next
 * look goes back to the moment. A run that ended meanwhile lets it go. The
 * sentence stays in the finished run, so it names the date.
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether the box settled
 */
function ws_flow_delay_recheck($step)
{
    $run = ws_flow_run($step['run_id']);

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('Not reached in this run.'));
    }

    $settled = ws_flow_delay_settlement((string) $step['wait_key'], time());
    $until = ws_flow_delay_key_until($step['wait_key']);

    if ($settled['status'] === '') {
        db("UPDATE ws_flow_run_steps SET wake_at = '" . $until . "'
            WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'");

        return false;
    }

    return ws_flow_step_settle($step, 'waiting', 'done', 'done', lang(array('string' => 'Waited until {var:1}.', 'vars' => pg_short_time_text($until))), $settled['data']);
}

/**
 * A step box that failed on this attempt and has tries left
 * (ws_flow_retry_until()) waits to try again instead of settling: in one
 * conditional write it forgets what it began (its next try may post or send
 * again, as the scheduled action that started itself again did), waits on no
 * event and has its next look at the moment, keyed retry:<until>. Its result
 * says why it failed and when it tries again, by its date: it is read on
 * later days too, and the tries before it stay named (data.earlier). Each
 * try counts against the run's limit of boxes, as every claim does.
 *
 * A box that fails while it waits comes from waiting
 * (ws_flow_step_fail(), flow_retry.php): of two requests that see it fail
 * one writes its next try, and the other changes nothing.
 *
 * @param array  $step ws_flow_run_steps row
 * @param array  $node its box
 * @param string $text why it failed
 * @param array  $data the values it gave
 * @param string $from the state it was read in (running, waiting)
 * @return bool whether it waits (false: settle it as failed)
 */
function ws_flow_retry_wait($step, $node, $text, $data = array(), $from = 'running')
{
    $config = ws_flow_retry_normalize($node['config'] ?? array());
    $attempt = (int) ($step['attempt'] ?? 0);
    $until = ws_flow_retry_until($config, $attempt, time());

    if ($until <= 0) {
        return false;
    }

    $said = lang(array('string' => '{var:1} Tries again at {var:2} (try {var:3} of {var:4}).', 'vars' => array(rtrim($text), pg_short_time_text($until), $attempt + 1, $config['retry'] + 1)));
    $key = ws_flow_retry_key($until);
    $data['earlier'] = ws_flow_earlier((string) ($step['result'] ?? ''));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
    $data['earlier'][] = array('at' => time(), 'why' => ws_fail_short($text, 300));

    db("UPDATE ws_flow_run_steps SET status = 'waiting', effect = '', wait_event = '',
            wait_key = '" . e($key) . "', wake_at = '" . $until . "',
            result = '" . e(ws_flow_result_pack($said, $data)) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = '" . (($from === 'waiting') ? 'waiting' : 'running') . "'" . ws_flow_step_same_wait($step, $from));

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return true;
    }

    ws_flow_run_refresh((int) $step['run_id']);
    ws_flow_run_announce_waiting((int) $step['id'], $key);

    return true;
}

/**
 * A step box waiting to try again looks at its moment: come, it is ready
 * again (its next claim counts the next attempt), from waiting only, so two
 * looks do not both make it ready; not yet, its next look goes back to the
 * moment. A run that ended meanwhile lets it go. A sending box waiting for
 * its sending hours is made ready the same way, at the moment it names.
 *
 * @param array $step  ws_flow_run_steps row, waiting
 * @param int   $until the moment, 0 to read it from a retry key
 * @return bool whether the box changed
 */
function ws_flow_retry_recheck($step, $until = 0)
{
    $run = ws_flow_run($step['run_id']);

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('Not reached in this run.'));
    }

    $now = time();
    $until = ((int) $until > 0) ? (int) $until : ws_flow_retry_key_until($step['wait_key']);

    if ($now < $until) {
        db("UPDATE ws_flow_run_steps SET wake_at = '" . $until . "'
            WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'");

        return false;
    }

    ws_flow_run_touch((int) $step['run_id']);

    db("UPDATE ws_flow_run_steps SET status = 'ready', outcome = '', effect = '', wait_event = '', wait_key = '', wake_at = 0,
            ready_at = '" . $now . "', claimed_at = 0, finished_at = 0
        WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting' AND wait_key = '" . e($step['wait_key']) . "'");

    $ready = ((int) mysqli_affected_rows(db::$con) === 1);

    ws_flow_run_refresh((int) $step['run_id']);

    return $ready;
}

/**
 * An approval box whose request is out (steps.php, ws_step_run()) waits for
 * it: in one conditional write it keeps the request (effect and wait_key,
 * ws_flow_approval_key()), waits for its decision (WS_FLOW_APPROVAL_WAIT)
 * and has its next look in WS_FLOW_RECHECK seconds, in case the event is
 * lost. A step that gave no request fails. A box that ended while its
 * request was being asked (the run cancelled at that moment) still names
 * the request, which stays as it is. An MCP box whose tool asks first waits
 * the same way for the request that asks its owner to approve the call.
 *
 * @param array  $step        ws_flow_run_steps row, running
 * @param int    $approval_id the request asked
 * @param string $text        the step's sentence
 * @param array  $data        ws_step_result_data()
 * @param string $kind        the box's kind: approval or mcp
 */
function ws_flow_approval_wait($step, $approval_id, $text, $data, $kind = 'approval')
{
    if ((int) $approval_id <= 0) {
        ws_flow_step_settle($step, 'running', 'failed', '', lang('The approval request could not be asked.'), $data);
        return;
    }

    $key = ws_flow_approval_key($approval_id);

    db("UPDATE ws_flow_run_steps SET effect = '" . e($key) . "', status = 'waiting',
            wait_event = '" . e(WS_FLOW_APPROVAL_WAIT) . "', wait_key = '" . e($key) . "', wake_at = '" . (time() + WS_FLOW_RECHECK) . "',
            result = '" . e(ws_flow_result_pack($text, $data + ws_flow_earlier_kept($step))) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) === 1) {
        // The awaited events this request read may predate the wait: read
        // again, so a decision later in the same request is kept for it.
        ws_events_awaited(true);
        ws_flow_run_refresh((int) $step['run_id']);
        ws_flow_run_announce_waiting((int) $step['id'], $key);

        return;
    }

    db("UPDATE ws_flow_run_steps SET effect = '" . e($key) . "'
        WHERE id = '" . (int) $step['id'] . "' AND effect = '" . e(WS_STEP_BEGAN . $kind) . "' AND status IN ('skipped', 'failed')");
}

/**
 * A waiting approval box looks at its request: ended, it settles
 * (ws_flow_approval_settlement()) with the request and its message as its
 * values; still open, it goes on waiting. The request as it stands now is
 * what counts, not what an event said. A box of a run that ended is let go;
 * its request stays as it is.
 *
 * An MCP box waits on the request for its call: approved, it is made ready
 * again to make the call (ws_flow_approved_ready()); ended any other way, it
 * settles as an approval box, with the values of an MCP box. A change box
 * that proposed its change (a role-3 member's, steps.php) is made ready
 * again to write it once approved; ended any other way, the change was not
 * made and the box fails (ws_flow_change_asked_settlement()).
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether this request settled it
 */
function ws_flow_approval_recheck($step)
{
    $approval_id = ws_flow_effect_approval_id($step['wait_key']);
    $run = ws_flow_run($step['run_id']);

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('The run ended before this box did; its approval request stays as it is.'));
    }

    $approval = function_exists('ws_approval') ? ws_approval($approval_id) : null;
    $outcome = $approval ? (((int) $approval['closed_at'] > 0) ? (string) $approval['outcome'] : '') : null;

    // Closed with no outcome written: nobody decided.
    if (($outcome === '') && $approval && ((int) $approval['closed_at'] > 0)) {
        $outcome = 'withdrawn';
    }

    $graph = ws_flow_run_graph($run);
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $mcp = $node && ((string) $node['kind'] === 'mcp');
    $change = $node && ((string) $node['kind'] === 'change');
    $title = $approval ? (string) $approval['title'] : '';

    // Asked to let a box's texts out: approved, the box writes them.
    if (ws_flow_step_let_out($step) !== '') {
        if ($outcome === 'approved') {
            return ws_flow_approved_ready($step, $approval_id, lang(array('string' => 'The approval request “{var:1}” was approved.', 'vars' => $title)));
        }

        $settled = ws_flow_change_asked_settlement($outcome, ws_flow_outcome_routed($graph, $step['node_id'], 'failed'));

        return ($settled['status'] !== '') && ws_flow_step_settle($step, 'waiting', $settled['status'], $settled['outcome'],
            lang(array('string' => 'The box wrote nothing: the approval request “{var:1}” was not approved.', 'vars' => $title)));
    }

    if (($mcp || $change) && ($outcome === 'approved')) {
        return ws_flow_approved_ready($step, $approval_id, lang(array('string' => 'The approval request “{var:1}” was approved.', 'vars' => $title)));
    }

    if ($change) {
        $settled = ws_flow_change_asked_settlement($outcome, ws_flow_outcome_routed($graph, $step['node_id'], 'failed'));

        if ($settled['status'] === '') {
            return false;
        }

        switch ($outcome) {
            case 'rejected':
                $text = lang(array('string' => 'The change was not made: the approval request “{var:1}” was rejected.', 'vars' => $title));
                break;

            case 'expired':
                $text = lang(array('string' => 'The change was not made: the approval request “{var:1}” expired without a decision.', 'vars' => $title));
                break;

            default:
                $text = $approval
                    ? lang(array('string' => 'The change was not made: the approval request “{var:1}” was closed without a decision.', 'vars' => $title))
                    : lang('The change was not made: the approval request is gone.');
        }

        return ws_flow_step_settle($step, 'waiting', $settled['status'], $settled['outcome'], $text, ws_step_result_data('change', $node['config'], array()));
    }

    $routed = ($outcome !== '') && ws_flow_outcome_routed($graph, $step['node_id'], ($outcome === 'expired') ? 'expired' : 'withdrawn');
    $settled = ws_flow_approval_settlement($outcome, $routed);

    if ($settled['status'] === '') {
        return false;
    }

    switch ($settled['outcome']) {
        case 'approved':
            $text = lang(array('string' => 'The approval request “{var:1}” was approved.', 'vars' => $title));
            break;

        case 'rejected':
            $text = lang(array('string' => 'The approval request “{var:1}” was rejected.', 'vars' => $title));
            break;

        case 'expired':
            $text = lang(array('string' => 'The approval request “{var:1}” expired without a decision.', 'vars' => $title));
            break;

        default:
            $text = $approval
                ? lang(array('string' => 'The approval request “{var:1}” was closed without a decision.', 'vars' => $title))
                : lang('The approval request is gone.');
    }

    // An MCP box keeps the values it declares (no answer: the call was not
    // made); an approval box its request and the request's message, and
    // when it asks for one, the last decider's answer
    // (ws_approval_answer_values()).
    if ($mcp) {
        $data = ws_step_result_data('mcp', $node['config'], array());
    } else {
        $data = array('approval_id' => $approval_id, 'message_id' => $approval ? (((int) $approval['message_id'] > 0) ? (int) $approval['message_id'] : null) : null);
        $config = ws_step_config_normalize('approval', $node ? (array) ($node['config'] ?? array()) : array());

        if ($config['answer'] !== 'none') {
            $answers = ($approval && function_exists('ws_approval_answer_values')) ? ws_approval_answer_values(ws_approval_people($approval_id)) : array();
            $data = ws_step_result_data('approval', $config, $data + array('data' => $answers));
        }
    }

    return ws_flow_step_settle($step, 'waiting', $settled['status'], $settled['outcome'], $text, $data);
}

/**
 * A box whose call its owner approved goes back to ready, so the next claim
 * makes the call (an MCP box, steps.php, ws_step_mcp_approved_call()): from
 * waiting on that request only, in one write, so two looks make it ready
 * once. Its effect names the request that approved it
 * (ws_flow_approved_key()); its result keeps the arguments it asked with.
 * The claim that takes it counts no new try: asking and calling are one try
 * of the box (ws_flow_retry_until(), ws_flow_stale_action()).
 *
 * @param array  $step        ws_flow_run_steps row, waiting
 * @param int    $approval_id the request that approved the call
 * @param string $text        the box's sentence meanwhile
 * @return bool whether this request made it ready
 */
function ws_flow_approved_ready($step, $approval_id, $text)
{
    $result = json_decode((string) ($step['result'] ?? ''), true);
    $data = is_array($result['data'] ?? null) ? $result['data'] : array();

    ws_flow_run_touch((int) $step['run_id']);

    db("UPDATE ws_flow_run_steps SET status = 'ready', outcome = '', effect = '" . e(ws_flow_approved_key($approval_id)) . "',
            wait_event = '', wait_key = '', wake_at = 0, ready_at = '" . time() . "', claimed_at = 0, finished_at = 0,
            attempt = '" . max(0, (int) ($step['attempt'] ?? 0) - 1) . "',
            result = '" . e(ws_flow_result_pack($text, $data)) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting' AND wait_key = '" . e(ws_flow_approval_key($approval_id)) . "'");

    $ready = ((int) mysqli_affected_rows(db::$con) === 1);

    ws_flow_run_refresh((int) $step['run_id']);

    return $ready;
}

/**
 * Wakes the boxes waiting for an event of the workspace (ws_events_process()):
 * each looks at what it waits for and, when that is over, settles and makes
 * the next boxes ready for the ws_flow_advance() that follows.
 *
 * @param string $event
 * @param array  $payload
 * @return int how many boxes settled
 */
function ws_flow_wake($event, $payload)
{
    if (!ws_flows_ready()) {
        return 0;
    }

    $key = ws_flow_wake_key($event, (array) $payload);

    if ($key === '') {
        return 0;
    }

    $woke = 0;

    foreach ((array) db_items("SELECT * FROM ws_flow_run_steps
        WHERE status = 'waiting' AND wait_event = '" . e((string) $event) . "' AND wait_key = '" . e($key) . "'
        ORDER BY id LIMIT 50") as $step) {
        if (ws_flow_step_recheck($step)) {
            $woke++;
        }
    }

    return $woke;
}

/**
 * The events waiting boxes need, for ws_events_awaited(): ws_event() keeps
 * no event nobody waits for.
 *
 * @return string[]
 */
function ws_flow_waits_awaited()
{
    if (!ws_flows_ready()) {
        return array();
    }

    return array_map('strval', (array) db_values("SELECT DISTINCT wait_event FROM ws_flow_run_steps WHERE status = 'waiting' AND wait_event <> ''"));
}

/**
 * Is a box due: ready, waiting past its next look, or stopped half way? Or a
 * run left half walked (ws_flow_runs_heal())? One read over four indexed
 * lookups, for ws_scheduled_due(), which every open screen asks.
 *
 * @return bool
 */
function ws_flow_due()
{
    if (!ws_flows_ready()) {
        return false;
    }

    $now = time();

    return (bool) db_value("(SELECT id FROM ws_flow_run_steps WHERE status = 'ready' AND ready_at <= '" . $now . "' LIMIT 1)
        UNION ALL (SELECT id FROM ws_flow_run_steps WHERE status = 'waiting' AND wake_at > 0 AND wake_at <= '" . $now . "' LIMIT 1)
        UNION ALL (SELECT id FROM ws_flow_run_steps WHERE status = 'running' AND claimed_at < '" . ($now - WS_FLOW_LOCK) . "' LIMIT 1)
        UNION ALL (SELECT id FROM ws_flow_runs WHERE status = 'running' AND updated_at < '" . ($now - WS_FLOW_LOCK) . "' LIMIT 1)
        LIMIT 1");
}

/* ---------------------------------------------------------------------------
   Cancelling and sweeping
   --------------------------------------------------------------------------- */

/**
 * Whether the person may cancel the run: the checks of ws_flow_run_cancel(),
 * made on their own so that the API's dry run meets the same refusals. The
 * flow's editors and the run's starter may; the run is still going.
 *
 * @param array $viewer
 * @param array $run
 * @return array ok, error, status, field, open (boxes still open), task_ids (the tasks its waiting boxes wait for, which stay as they are)
 */
function ws_flow_run_cancel_check($viewer, $run)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    $access = ws_flow_run_access($viewer, ws_flow($run['flow_id']), $run);

    if ($access === '') {
        return ws_flow_refusal(lang('That run could not be found.'), 404);
    }

    if (!ws_flow_run_cancel_allowed($access, (int) $run['started_by'] === (int) $viewer['id'])) {
        return ws_flow_refusal(lang('Only the owner of the flow or the person who started the run can cancel it.'), 403);
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_refusal(lang('This run has ended already.'));
    }

    $open = 0;
    $task_ids = array();

    foreach (ws_flow_run_steps($run['id']) as $step) {
        if (ws_flow_step_open($step['status'])) {
            $open++;

            if (ws_flow_effect_task_id($step['effect']) > 0) {
                $task_ids[] = ws_flow_effect_task_id($step['effect']);
            }
        }
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'field' => '', 'open' => $open, 'task_ids' => $task_ids);
}

/**
 * Cancels a run: the run ends cancelled and its open boxes are skipped. The
 * tasks it opened stay as they are: a person decides what becomes of them.
 * A box another request is carrying out at this moment finds the run over
 * and leaves it so; a task box looks again right before it opens its task,
 * and a task opened at that very moment is still written on its box
 * (ws_flow_step_task()), though this answer could not name it.
 *
 * @param array $viewer
 * @param array $run
 * @return array ok, error, status, field, open, task_ids
 */
function ws_flow_run_cancel($viewer, $run)
{
    $check = ws_flow_run_cancel_check($viewer, $run);

    if (!$check['ok']) {
        return $check;
    }

    $now = time();

    db("UPDATE ws_flow_runs SET status = 'cancelled', finished_at = '" . $now . "', updated_at = '" . $now . "'
        WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting')");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_flow_refusal(lang('This run has ended already.'), 409);
    }

    ws_flow_anchor_run_ended($run, 'cancelled');

    // The assistants' jobs of the run end with it: their cards stop working
    // and the box takes the next run's job (assist_jobs.php).
    if (function_exists('ws_assist_jobs_end_with_run')) {
        ws_assist_jobs_end_with_run((int) $run['id']);
    }

    // A box that opened a task says that the task stays, a box that asked
    // for an approval that its request stays open; any other box only that
    // it was cancelled. A box another request made ready meanwhile is
    // skipped by the last UPDATE.
    $name = ws_person_name($viewer['id']);
    $kinds = array();

    foreach (ws_flow_run_steps($run['id']) as $step) {
        if (ws_flow_step_open($step['status'])) {
            $kinds[ws_flow_cancel_result($step['effect'], $name)][] = (int) $step['id'];
        }
    }

    foreach ($kinds as $result => $ids) {
        db("UPDATE ws_flow_run_steps SET status = 'skipped', finished_at = '" . $now . "', result = '" . e(ws_flow_result_pack($result)) . "'
            WHERE id IN ('" . implode("', '", $ids) . "') AND status IN ('ready', 'running', 'waiting')");
    }

    db("UPDATE ws_flow_run_steps SET status = 'skipped', finished_at = '" . $now . "',
            result = '" . e(ws_flow_result_pack(ws_flow_cancel_result('', $name))) . "'
        WHERE run_id = '" . (int) $run['id'] . "' AND status IN ('ready', 'running', 'waiting')");

    $flow = ws_flow($run['flow_id']);

    log_activity(lang(array('string' => 'workspace flow ({var:1}) run {var:2} was cancelled', 'vars' => array($flow ? $flow['name'] : '', (int) $run['id']))), (string) ($_SESSION['sessionusername'] ?? ''));

    // Announced by this request alone: its UPDATE above took the row.
    ws_flow_run_announce_cancelled((int) $run['id'], (int) $viewer['id']);

    return $check;
}

/**
 * What an open box of a cancelled run says: a box that opened a task, that
 * the task stays as it is; a box that asked for an approval, that the
 * request stays open (ws_flow_approval_settlement()); any other box (a
 * delay, a box not yet carried out) only that it was cancelled.
 *
 * @param string $effect the box's effect (task:<id>, approval:<id>, …)
 * @param string $name   who cancelled the run
 * @return string
 */
function ws_flow_cancel_result($effect, $name)
{
    if (ws_flow_effect_task_id($effect) > 0) {
        return lang(array('string' => 'Cancelled with the run by {var:1}; its task stays as it is.', 'vars' => $name));
    }

    if (ws_flow_effect_approval_id($effect) > 0) {
        return lang(array('string' => 'Cancelled with the run by {var:1}; its approval request stays open.', 'vars' => $name));
    }

    return lang(array('string' => 'Cancelled with the run by {var:1}.', 'vars' => $name));
}

/**
 * Why the person may do nothing of this run again, whichever box it is about:
 * only the flow's owner may, for a run of their own time whose person was not
 * erased.
 *
 * @param array      $viewer
 * @param array|null $flow
 * @param array      $run
 * @return array|null ws_flow_refusal(); null when they may
 */
function ws_flow_run_mend_refusal($viewer, $flow, $run)
{
    if (ws_flow_run_access($viewer, $flow, $run) === '') {
        return ws_flow_refusal(lang('That run could not be found.'), 404);
    }

    if (!ws_flow_share_manager($viewer, $flow)) {
        return ws_flow_refusal(lang('Only the owner of the flow can try a box again or skip it.'), 403);
    }

    if (ws_flow_run_before_owner($flow, $run)) {
        return ws_flow_refusal(lang('This run belongs to an earlier owner of the flow, so nothing of it is done again.'));
    }

    // Emptied with the person it was about (includes/fn/privacy_flows.php):
    // its boxes would work with nobody's name and values.
    if (!empty(ws_flow_run_context($run)['erased'])) {
        return ws_flow_refusal(lang('The person this run was about was erased, so nothing of it is done again.'));
    }

    return null;
}

/**
 * Whether the person may try a failed box of the run again or skip it: the
 * checks of ws_flow_step_mend(), made on their own so that the API's dry run
 * meets the same refusals. Only the flow's owner may: a box tried again runs
 * in their name and with their rights, as publishing does
 * (ws_flow_share_manager()).
 *
 * @param array  $viewer
 * @param array  $run
 * @param string $node_id the box
 * @return array ok, error, status, field, step (the box's row), behind (the boxes skipped behind it: lists of array(node id, pass))
 */
function ws_flow_step_mend_check($viewer, $run, $node_id)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    $refusal = ws_flow_run_mend_refusal($viewer, ws_flow($run['flow_id']), $run);

    if ($refusal) {
        return $refusal;
    }

    $rows = ws_flow_run_steps($run['id']);
    $step = null;

    // A box inside a loop has a row per item: its latest failed one, else
    // its latest.
    foreach ($rows as $row) {
        if (((string) $row['node_id'] === (string) $node_id) && (!$step || ((string) $step['status'] !== 'failed') || ((string) $row['status'] === 'failed'))) {
            $step = $row;
        }
    }

    if (!$step) {
        return ws_flow_refusal(lang('That box has not been reached in this run.'), 404, 'node_id');
    }

    switch (ws_flow_step_mend_refusal($run['status'], $step['status'])) {
        case 'not_failed':
            return ws_flow_refusal(lang('Only a box that failed can be tried again or skipped.'), 422, 'node_id');

        case 'ended':
            return ws_flow_refusal(lang('This run has ended already.'));
    }

    return array(
        'ok'     => true,
        'error'  => '',
        'status' => 200,
        'field'  => '',
        'step'   => $step,
        'behind' => ws_flow_loop_skipped_behind(ws_flow_run_graph($run), $rows, $step['node_id'], (int) $step['pass']),
    );
}

/**
 * Tries a failed box of the run again ($how retry: it is ready again as a
 * new attempt, forgets what it began and the task it waited for, and the
 * boxes after it follow how it goes) or skips it ($how skip: the run goes on
 * as for a branch not taken). The box changes only from failed, so of two
 * clicks only one does it. The boxes the walk skipped behind it are taken
 * back and the run, reopened when it had failed, is walked again. A task
 * box tried again opens a new task: one its earlier tries opened stays as it
 * is. The box keeps the sentence it failed with in its result until it
 * settles again, and the activity log gets a line. The held boxes of a run
 * that stopped whole go on with it (ws_flow_run_resume()).
 *
 * @param array  $viewer
 * @param array  $run
 * @param string $node_id
 * @param string $how     retry | skip
 * @return array ok, error, status, field, step, behind
 */
function ws_flow_step_mend($viewer, $run, $node_id, $how)
{
    $check = ws_flow_step_mend_check($viewer, $run, $node_id);

    if (!$check['ok']) {
        return $check;
    }

    $now = time();
    $step = $check['step'];
    $name = ws_person_name($viewer['id']);
    $was = ws_flow_result_text($step['result']);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_message_ceiling.php');
    $held = ws_flow_run_held((int) $run['id']);

    if ($how === 'retry') {
        $text = lang(array('string' => 'Tried again by {var:1} after: {var:2}', 'vars' => array($name, $was)));

        db("UPDATE ws_flow_run_steps SET status = 'ready', outcome = '', effect = '', wait_event = '', wait_key = '', wake_at = 0,
                ready_at = '" . $now . "', claimed_at = 0, finished_at = 0, result = '" . e(ws_flow_result_pack($text)) . "'
            WHERE id = '" . (int) $step['id'] . "' AND status = 'failed'");
    } else {
        $text = lang(array('string' => 'Skipped by {var:1} after: {var:2}', 'vars' => array($name, $was)));

        db("UPDATE ws_flow_run_steps SET status = 'skipped', outcome = '', finished_at = '" . $now . "',
                result = '" . e(ws_flow_result_pack($text)) . "'
            WHERE id = '" . (int) $step['id'] . "' AND status = 'failed'");
    }

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return ws_flow_refusal(lang('The box was tried again or skipped at this moment already.'), 409);
    }

    // Only rows the walk wrote (never run): ws_flow_run_refresh() writes
    // them again as the box now stands.
    $behind = array();

    foreach ($check['behind'] as $box) {
        $behind[(int) $box[1]][] = e($box[0]);
    }

    foreach ($behind as $pass => $boxes) {
        db("DELETE FROM ws_flow_run_steps WHERE run_id = '" . (int) $run['id'] . "'
            AND node_id IN ('" . implode("', '", $boxes) . "')
            AND pass = '" . $pass . "' AND status = 'skipped' AND attempt = 0");
    }

    db("UPDATE ws_flow_runs SET status = 'running', finished_at = 0, updated_at = '" . $now . "'
        WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting', 'failed')");

    if ($held) {
        ws_flow_run_resume((int) $run['id']);
    }

    ws_flow_run_refresh((int) $run['id']);

    $flow = ws_flow($run['flow_id']);
    $graph = ws_flow_run_graph($run);
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $box = $node ? ws_flow_graph_box_name($graph, $node) : (string) $step['node_id'];

    $vars = array($flow ? $flow['name'] : '', (int) $run['id'], $box);

    log_activity(($how === 'retry')
        ? lang(array('string' => 'workspace flow ({var:1}) run {var:2}: the box {var:3} was tried again', 'vars' => $vars))
        : lang(array('string' => 'workspace flow ({var:1}) run {var:2}: the box {var:3} was skipped', 'vars' => $vars)), (string) ($_SESSION['sessionusername'] ?? ''));

    if ($how === 'retry') {
        ws_flow_advance(WS_FLOW_BUDGET_TICK, (int) $run['id']);
    }

    return $check;
}

/**
 * Cancels runs that end without anybody cancelling them by hand (their flow
 * was deleted): each run ends cancelled and its open boxes are skipped with
 * the sentence given; the tasks they opened stay.
 *
 * @param int[]  $ids
 * @param string $text why, for the open boxes
 */
function ws_flow_runs_cancel_ids($ids, $text)
{
    $list = implode(',', array_map('intval', (array) $ids));

    if ($list === '') {
        return;
    }

    $now = time();

    // One at a time: the request whose UPDATE ended a run tells the converted
    // scheduled action that started it, if one did.
    foreach ((array) db_items("SELECT * FROM ws_flow_runs WHERE id IN (" . $list . ") AND status IN ('running', 'waiting')") as $run) {
        db("UPDATE ws_flow_runs SET status = 'cancelled', finished_at = '" . $now . "', updated_at = '" . $now . "'
            WHERE id = '" . (int) $run['id'] . "' AND status IN ('running', 'waiting')");

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            ws_flow_anchor_run_ended($run, 'cancelled');

            if (function_exists('ws_assist_jobs_end_with_run')) {
                ws_assist_jobs_end_with_run((int) $run['id']);
            }
        }
    }

    db("UPDATE ws_flow_run_steps SET status = 'skipped', finished_at = '" . $now . "', result = '" . e(ws_flow_result_pack($text)) . "'
        WHERE run_id IN (" . $list . ") AND status IN ('ready', 'running', 'waiting')");
}

/**
 * Ends the open runs of a flow being deleted: nobody could see or cancel them
 * any more. Their open boxes are skipped; the tasks they opened stay. Every
 * open run, a batch at a time: starts that met at the same moment may have
 * left more than WS_FLOW_MAX_OPEN_RUNS open. A run a start writes after this
 * meets the deleted flow at its first box (ws_flow_step_run()).
 *
 * @param array $flow
 * @return int how many runs ended
 */
function ws_flow_runs_cancel_for_flow($flow, $text = '')
{
    if (!ws_flows_ready()) {
        return 0;
    }

    $ended = 0;
    $rounds = 0;

    do {
        $ids = array_map('intval', (array) db_values("SELECT id FROM ws_flow_runs
            WHERE flow_id = '" . (int) $flow['id'] . "' AND status IN ('running', 'waiting') ORDER BY id LIMIT 500"));

        ws_flow_runs_cancel_ids($ids, ($text !== '') ? $text : lang('Cancelled: the flow was deleted.'));
        $ended += count($ids);
    } while ((count($ids) === 500) && (++$rounds < 100));

    return $ended;
}

/**
 * Sweeps the runs that ended more than WS_FLOW_RUNS_KEEP ago, with their
 * boxes, a batch at a time (the Workspace's scheduled job).
 *
 * @param int $limit
 * @return int how many runs went
 */
function ws_flow_runs_sweep($limit = 200)
{
    if (!ws_flows_ready()) {
        return 0;
    }

    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_flow_runs
        WHERE status IN ('done', 'failed', 'cancelled', 'left') AND updated_at < '" . (time() - WS_FLOW_RUNS_KEEP) . "'
        ORDER BY updated_at LIMIT " . max(1, (int) $limit)));

    if (empty($ids)) {
        return 0;
    }

    db("DELETE FROM ws_flow_run_steps WHERE run_id IN (" . implode(',', $ids) . ")");
    db("DELETE FROM ws_flow_runs WHERE id IN (" . implode(',', $ids) . ")");

    return count($ids);
}

/**
 * The settings of a box that starts another flow: the flow it starts.
 *
 * @param mixed $config
 * @return array flow_id (0 for none chosen)
 */
function ws_flow_chain_normalize($config)
{
    $flow_id = is_array($config) ? ($config['flow_id'] ?? 0) : 0;

    return array('flow_id' => (is_bool($flow_id) || !is_numeric($flow_id)) ? 0 : max(0, (int) $flow_id));
}

/**
 * What a box that starts another flow still lacks, in sentences. Pure but
 * for lang().
 *
 * @param array  $config ws_flow_chain_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_flow_chain_problems($config, $name)
{
    return ((int) ($config['flow_id'] ?? 0) > 0) ? array() : array(lang(array('string' => 'The box {var:1} needs the flow to start.', 'vars' => $name)));
}

/**
 * Why a box may not start a flow now, '' when it may: a flow does not start
 * itself (flows have no loops), the flow must be live and started by hand
 * (a flow that starts on its own is not chained), and a chain stops at
 * WS_SCHEDULED_CHAIN_DEPTH runs that follow one another, as scheduled
 * actions do. Pure.
 *
 * @param int        $source_flow_id the flow whose box starts it
 * @param array|null $flow           the flow to start
 * @param string     $trigger_kind   the kind of its live version's start box
 * @param int        $depth          the depth of the run whose box starts it
 * @return string '' | self | gone | not_live | not_by_hand | depth
 */
function ws_flow_chain_refusal($source_flow_id, $flow, $trigger_kind, $depth)
{
    if (!is_array($flow)) {
        return 'gone';
    }

    if ((int) $flow['id'] === (int) $source_flow_id) {
        return 'self';
    }

    if (((string) $flow['status'] !== 'live') || ((int) $flow['version_id'] <= 0)) {
        return 'not_live';
    }

    if ((string) $trigger_kind !== 'manual') {
        return 'not_by_hand';
    }

    if ((int) $depth + 1 >= WS_SCHEDULED_CHAIN_DEPTH) {
        return 'depth';
    }

    return '';
}

/**
 * The refusal of ws_flow_chain_refusal() in words.
 *
 * @param string $refusal
 * @return string
 */
function ws_flow_chain_refusal_text($refusal)
{
    switch ($refusal) {
        case 'self':
            return lang('A flow cannot start itself.');

        case 'not_live':
            return lang('The flow to start is not live.');

        case 'not_by_hand':
            return lang('The flow to start is not started by hand.');

        case 'depth':
            return lang(array('string' => 'At most {var:1} runs can start one another in a chain.', 'vars' => WS_SCHEDULED_CHAIN_DEPTH));
    }

    return lang('The flow to start could not be found, or the owner of this flow may not run it.');
}

/**
 * The start key of the run a box starts: one per run, box and pass, so the
 * box carried out twice finds the run it started (start_key is unique per
 * flow, VARCHAR(64)).
 *
 * @param int    $run_id
 * @param string $node_id
 * @param int    $pass
 * @return string
 */
function ws_flow_chain_key($run_id, $node_id, $pass)
{
    return 'flow:' . (int) $run_id . '-' . (string) $node_id . '-' . (int) $pass;
}

/**
 * The context of a run another flow's box started: a manual run's
 * (ws_flow_run_context_new()) as trigger chain, what started the source run
 * carried on (the event, the newcomer: ws_step_trigger_context()), and the
 * source for {{source}} and {{source_result}}, as a scheduled action
 * started by another keeps them. Pure.
 *
 * @param array  $flow           the flow started
 * @param array  $trigger        its start box
 * @param array  $source_context ws_flow_run_context() of the run that started it
 * @param string $source         the name of the flow that started it
 * @param string $source_result  the sentence of the box that led to the start
 * @param int    $root_id        the run the chain began with, kept last so
 *                               its line finds the chain's runs
 *                               (flow_run_chain_notice.php); 0 for none
 * @return array
 */
function ws_flow_chain_context($flow, $trigger, $source_context, $source, $source_result, $root_id = 0)
{
    $carried = ws_step_trigger_context($source_context);
    unset($carried['source'], $carried['source_result'], $carried['chain_root']);

    return array('trigger' => 'chain') + ws_flow_run_context_new($flow, $trigger) + $carried + array(
        'source'        => (string) $source,
        'source_result' => (string) $source_result,
    ) + (((int) $root_id > 0) ? array('chain_root' => (int) $root_id) : array());
}

/**
 * The sentence of the box an arrow came from into this one, done in the
 * run: what {{source_result}} names in the run started. '' for none. Pure.
 *
 * @param array  $graph
 * @param string $node_id
 * @param array  $values ws_step_node_values()
 * @return string
 */
function ws_flow_chain_source_result($graph, $node_id, $values)
{
    foreach ((array) ($graph['edges'] ?? array()) as $edge) {
        $from = (string) $edge['from'];

        if (((string) $edge['to'] === (string) $node_id) && (($values[$from]['status'] ?? '') === 'done')) {
            return (string) $values[$from]['text'];
        }
    }

    return '';
}

/**
 * Checks a box that starts another flow with the owner's rights, as they
 * publish or try it: a flow they run or change, not this one, live and
 * started by hand. Depth and limits are the run's, asked as the box runs.
 *
 * @param array $viewer         the flow's owner
 * @param int   $source_flow_id the flow the box is in
 * @param array $config         ws_flow_chain_normalize()
 * @return array ok, error, flow (the flow to start, null when refused)
 */
function ws_flow_chain_check($viewer, $source_flow_id, $config)
{
    $flow = ws_flow((int) ws_flow_chain_normalize($config)['flow_id']);

    if (!in_array(ws_flow_access($viewer, $flow), array('run', 'edit'), true)) {
        $error = ws_flow_list_refusal($viewer, 'flows', ws_flow_chain_normalize($config)['flow_id'], $source_flow_id);

        return array('ok' => false, 'error' => $error ?: ws_flow_chain_refusal_text('gone'), 'flow' => null);
    }

    // A role-3 member's own flow is started by its owner alone, whatever
    // home or share it kept from its owner's staff days (flow_member.php).
    $refused = ws_flow_member_starter_refusal(ws_flow_builder_kind(ws_change_viewer_for_id($flow['owner_id'])), $flow['owner_id'], $viewer['id']);

    if ($refused !== '') {
        return array('ok' => false, 'error' => $refused, 'flow' => null);
    }

    $version = ((string) $flow['status'] === 'live') ? ws_flow_version($flow['version_id']) : null;
    $trigger = is_array($version) ? ws_flow_trigger_node(ws_flow_graph_of($version)) : null;
    $refusal = ws_flow_chain_refusal($source_flow_id, is_array($version) ? $flow : array('version_id' => 0) + $flow, $trigger ? (string) $trigger['kind'] : '', 0);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => ws_flow_chain_refusal_text($refusal), 'flow' => null);
    }

    return array('ok' => true, 'error' => '', 'flow' => $flow);
}

/**
 * A box that starts another flow: as the flow's owner, who must be able to
 * run the flow started; never twice (the began mark, then the start key);
 * the run started one deeper in the chain, within the started flow's open
 * and hourly limits. The box does not wait for the run it started: it is
 * done once the run is written, and gives its id.
 *
 * @param array $run   ws_flow_runs row
 * @param array $step  ws_flow_run_steps row, running
 * @param array $node  the box
 * @param array $owner the flow's owner, on the staff
 */
function ws_flow_chain_start($run, $step, $node, $owner)
{
    db("UPDATE ws_flow_run_steps SET effect = '" . e(WS_STEP_BEGAN . 'start_flow') . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return;
    }

    $graph = ws_flow_run_graph($run);
    $routed = ws_flow_outcome_routed($graph, $node['id'], 'failed');
    $fail = function ($text) use ($step, $routed) {
        $end = ws_step_settlement(false, $routed);
        ws_flow_step_settle($step, 'running', $end['status'], $end['outcome'], $text);
    };

    $flow = ws_flow((int) (ws_flow_chain_normalize($node['config'] ?? array())['flow_id']));

    // The owner's rights: a flow they run or change, never one they cannot
    // reach.
    if (!in_array(ws_flow_access($owner, $flow), array('run', 'edit'), true)) {
        $fail(ws_flow_chain_refusal_text('gone'));
        return;
    }

    $version = ((string) $flow['status'] === 'live') ? ws_flow_version($flow['version_id']) : null;
    $target = is_array($version) ? ws_flow_graph_of($version) : null;
    $trigger = $target ? ws_flow_trigger_node($target) : null;
    $refusal = ws_flow_chain_refusal((int) $run['flow_id'], is_array($version) ? $flow : array('version_id' => 0) + $flow, $trigger ? (string) $trigger['kind'] : '', (int) $run['depth']);

    if ($refusal !== '') {
        $fail(ws_flow_chain_refusal_text($refusal));
        return;
    }

    // A role-3 member's own flow: started by its owner alone, under the cap
    // of starts of all their flows, as a start by hand (flow_member.php).
    $target_owner = ws_change_viewer_for_id($flow['owner_id']);

    // The started flow acts as its own owner: a disabled one starts nothing.
    if (ws_flow_owner_disabled($flow['owner_id'])) {
        $fail(lang('The owner of this flow is no longer on the staff, so it cannot run.'));
        return;
    }

    $refused = ws_flow_member_starter_refusal(ws_flow_builder_kind($target_owner), $flow['owner_id'], $owner['id']);

    if (($refused === '') && is_array($target_owner)) {
        $refused = ws_flow_member_starts_check($target_owner);
    }

    if ($refused !== '') {
        $fail($refused);
        return;
    }

    $flow_id = (int) $flow['id'];
    $start_key = ws_flow_chain_key($run['id'], $step['node_id'], $step['pass'] ?? 0);
    $started = function ($run_id) use ($step, $flow) {
        ws_flow_step_settle($step, 'running', 'done', 'done',
            lang(array('string' => 'flow “{var:1}” started, run {var:2}', 'vars' => array($flow['name'], (int) $run_id))), array('run_id' => (int) $run_id));
    };

    $existing = (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND start_key = '" . e($start_key) . "'");

    if ($existing > 0) {
        $started($existing);
        return;
    }

    $open = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND status IN ('running', 'waiting')");
    $recent = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND started_at > '" . (time() - 3600) . "'");

    switch (ws_flow_start_refusal($open, $recent)) {
        case 'open_runs':
            $fail(lang(array('string' => 'This flow has {var:1} runs open already; it starts again once some of them end.', 'vars' => WS_FLOW_MAX_OPEN_RUNS)));
            return;

        case 'hourly':
            $fail(lang(array('string' => 'This flow was started {var:1} times in the last hour; try again later.', 'vars' => WS_FLOW_STARTS_HOURLY)));
            return;
    }

    $source_context = ws_flow_run_context($run);
    $values = ws_step_run_values($run, $graph, $owner, $source_context, $step);
    $context = ws_flow_chain_context($flow, $trigger, $source_context, (string) ($source_context['flow_name'] ?? ''),
        ws_flow_chain_source_result($graph, $node['id'], $values), ws_flow_chain_root($run, 'ws_flow_run'));

    // A run an application started passes its mark on to the runs it starts.
    if ((int) ($source_context['app_id'] ?? 0) > 0) {
        $context['app_id'] = (int) $source_context['app_id'];
        $context['agent'] = ws_flow_run_by_agent($source_context);
    }

    $context = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $now = time();

    // Started by the owner of the flow whose box starts it, acting as the
    // owner of the flow started. Not db(): the duplicate start key of a box
    // carried out twice is an answer here.
    $written = db_q("INSERT INTO ws_flow_runs (flow_id, version_id, status, started_by, actor_id, start_key,
            subject_type, subject_id, context, depth, boxes_run, started_at, updated_at, finished_at)
        SELECT ?, ?, 'running', ?, ?, ?, '', 0, ?, ?, 0, ?, ?, 0
        FROM ws_flows WHERE id = ? AND status = 'live'",
        array($flow_id, (int) $version['id'], (int) $run['actor_id'], (int) $flow['owner_id'], (string) $start_key, (string) $context,
            (int) $run['depth'] + 1, $now, $now, $flow_id));

    if (!$written) {
        $existing = ((int) mysqli_errno(db::$con) === 1062)
            ? (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . $flow_id . "' AND start_key = '" . e($start_key) . "'")
            : 0;

        if ($existing > 0) {
            $started($existing);
        } else {
            $fail(lang('The run could not be started.'));
        }

        return;
    }

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        $fail(ws_flow_chain_refusal_text('not_live'));
        return;
    }

    $new_id = (int) mysqli_insert_id(db::$con);

    db("INSERT IGNORE INTO ws_flow_run_steps (run_id, node_id, pass, status, outcome, attempt, ready_at, claimed_at, finished_at, result)
        VALUES ('" . $new_id . "', '" . e((string) $trigger['id']) . "', 0, 'done', 'next', 1, '" . $now . "', '" . $now . "', '" . $now . "',
            '" . e(ws_flow_result_pack(lang(array('string' => 'Started by the flow “{var:1}”.', 'vars' => (string) ($source_context['flow_name'] ?? ''))))) . "')");

    log_activity(lang(array('string' => 'workspace flow ({var:1}) was started by the flow ({var:2}), run {var:3}', 'vars' => array($flow['name'], (string) ($source_context['flow_name'] ?? ''), $new_id))), (string) ($_SESSION['sessionusername'] ?? ''));

    ws_flow_run_announce_started($new_id, (string) $trigger['id'], (int) $run['id']);
    ws_flow_run_refresh($new_id);
    $started($new_id);
}
