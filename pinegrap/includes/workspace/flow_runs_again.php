<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the failed runs of one box tried again together. After a
 * service was down for two days hundreds of runs stand at the same box;
 * their flow's owner tries the box again in all of them that failed on the
 * days they name, as "Try again" does in one run (ws_flow_step_mend()).
 *
 * The call only gives each box its turn: the box waits as one whose own next
 * try has a time (flow_runs.php), keyed again:<until>, WS_FLOW_AGAIN_PORTION
 * boxes a minute, and the job that carries the runs on makes it ready when
 * its turn comes (ws_flow_again_recheck()). So a service that just came back
 * is not asked by all of them at once, and a run cancelled meanwhile is let
 * go. At most WS_FLOW_AGAIN_OPEN runs of the flow are open afterwards, which
 * leaves room under WS_FLOW_MAX_OPEN_RUNS for new starts; the rest are tried
 * once some of these have ended.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** How many boxes tried again together have their turn in the same minute. */
define('WS_FLOW_AGAIN_PORTION', 20);

/** The most open runs a flow has after failed ones are tried again together. */
define('WS_FLOW_AGAIN_OPEN', 400);

/**
 * The key a box waiting for its turn keeps in wait_key: the moment. Pure.
 *
 * @param int $until
 * @return string
 */
function ws_flow_again_key($until)
{
    return 'again:' . (int) $until;
}

/**
 * The moment a turn key names, 0 for any other key. Pure.
 *
 * @param string $key
 * @return int
 */
function ws_flow_again_key_until($key)
{
    return preg_match('/^again:([1-9][0-9]{0,11})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/**
 * When the box at a place in the order has its turn. Pure.
 *
 * @param int $now
 * @param int $place 0 for the first
 * @return int
 */
function ws_flow_again_turn($now, $place)
{
    return (int) $now + 60 * (int) floor(max(0, (int) $place) / WS_FLOW_AGAIN_PORTION);
}

/**
 * The days a request names, both included, as moments in the site's time
 * zone. Pure.
 *
 * @param mixed $from YYYY-MM-DD
 * @param mixed $to   YYYY-MM-DD, '' for the same day
 * @return array|null since, until (the first second after the last day); null when a day is not one or the last comes before the first
 */
function ws_flow_again_days($from, $to)
{
    $day = function ($text) {
        return (is_string($text) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $text, $match) && checkdate((int) $match[2], (int) $match[3], (int) $match[1]))
            ? array((int) $match[1], (int) $match[2], (int) $match[3]) : null;
    };
    $first = $day($from);
    $last = (($to === '') || ($to === null)) ? $first : $day($to);

    if (($first === null) || ($last === null) || ($last < $first)) {
        return null;
    }

    return array(
        'since' => (int) mktime(0, 0, 0, $first[1], $first[2], $first[0]),
        'until' => (int) mktime(0, 0, 0, $last[1], $last[2] + 1, $last[0]),
    );
}

/**
 * Which of the failed boxes have their turn now: in their order, until the
 * failed runs they open again fill the room; the box of a run still going
 * opens none. Pure.
 *
 * @param array[] $rows run_id, run_status; the oldest failure first
 * @param int     $room how many failed runs may be opened again
 * @return array taken (the rows), runs (how many runs they are of), left (runs that stay failed for now)
 */
function ws_flow_again_taken($rows, $room)
{
    $taken = array();
    $runs = array();
    $opened = 0;
    $left = array();

    foreach ((array) $rows as $row) {
        $run_id = (int) $row['run_id'];

        if (!isset($runs[$run_id])) {
            if (!ws_flow_run_open($row['run_status']) && ($opened >= (int) $room)) {
                $left[$run_id] = true;
                continue;
            }

            $opened += ws_flow_run_open($row['run_status']) ? 0 : 1;
            $runs[$run_id] = true;
        }

        $taken[] = $row;
    }

    return array('taken' => $taken, 'runs' => count($runs), 'left' => count($left));
}

/**
 * What doing a box a second time may do, for the question that asks before
 * failed runs are tried again: a box may have done its work, or a part of
 * it, before it failed. Pure but for lang().
 *
 * @param string $kind the box's kind
 * @return string
 */
function ws_flow_again_warning($kind)
{
    switch ((string) $kind) {
        case 'email':
        case 'sms':
        case 'whatsapp':
        case 'task_digest':
        case 'notify':
        case 'post':
        case 'write_post':
        case 'report':
        case 'checkin':
            return lang('This box sends: somebody it had reached before it failed gets the same message once more, and a message that is paid for is charged again.');

        case 'webhook':
        case 'mcp':
            return lang('This box calls another service: what the service had done before the box failed, a charge or an order included, may be done a second time.');

        case 'change':
        case 'lead':
        case 'row_add':
        case 'row_set':
        case 'contact_group':
        case 'set_variable':
            return lang('This box writes a record: a change it had made before it failed may be made a second time.');

        case 'task':
        case 'task_open':
        case 'approval':
            return lang('This box opens a task or a request: a new one is opened, and one it had opened before it failed stays.');
    }

    return lang('The box may have done its work, or a part of it, before it failed; it is done once more.');
}

/**
 * How many runs are tried again and when, in sentences: the question before
 * it is done, and the answer after. Pure but for lang().
 *
 * @param array $check ws_flow_runs_again_check() or ws_flow_runs_again()
 * @param bool  $done  it was done
 * @return string
 */
function ws_flow_runs_again_said($check, $done = false)
{
    $runs = (int) $check['runs'];
    $minutes = (int) $check['minutes'];
    $said = array();

    if ($done) {
        $said[] = ($runs === 1)
            ? lang('1 failed run is tried again.')
            : lang(array('string' => '{var:1} failed runs are tried again.', 'vars' => $runs));
    } else {
        $said[] = ($runs === 1)
            ? lang(array('string' => '1 run failed at “{var:1}” on these days and is tried again.', 'vars' => (string) $check['box']))
            : lang(array('string' => '{var:1} runs failed at “{var:2}” on these days and are tried again.', 'vars' => array($runs, (string) $check['box'])));
    }

    if ($minutes > 0) {
        $said[] = lang(array('string' => 'They go out {var:1} a minute, the last ones in about {var:2} minute{suffix:2}.', 'vars' => array(WS_FLOW_AGAIN_PORTION, $minutes), 'suffix' => array('', ((int) $minutes === 1) ? '' : 's')));
    }

    if ((int) $check['left'] > 0) {
        $said[] = lang(array('string' => '{var:1} more stay failed for now, so that the flow can still start new runs; try them again once these have ended.', 'vars' => (int) $check['left']));
    }

    return implode(' ', $said);
}

/**
 * The failed runs of one box that would be tried again: what
 * ws_flow_runs_again() does, looked at without writing, for the question
 * that asks first and the API's dry run. Only the flow's owner may, as they
 * try one box again (ws_flow_step_mend_check()).
 *
 * @param array $viewer
 * @param array $flow ws_flow_for()
 * @param array $data node (the box), from, to (YYYY-MM-DD, in the site's time zone)
 * @return array ok, error, status, field; box (its name), kind, runs (tried again), boxes (their boxes; a loop fails more than one), left (runs that wait for room), minutes (until the last turn), warning, rows
 */
function ws_flow_runs_again_check($viewer, $flow, $data)
{
    if (!ws_flows_ready()) {
        return ws_flow_refusal(lang('The database has to be updated first.'), 503);
    }

    if (!is_array($flow) || (ws_flow_access($viewer, $flow) === '')) {
        return ws_flow_refusal(lang('That flow could not be found.'), 404);
    }

    if (!ws_flow_share_manager($viewer, $flow)) {
        return ws_flow_refusal(lang('Only the owner of the flow can try a box again or skip it.'), 403);
    }

    $node_id = is_string($data['node'] ?? null) ? $data['node'] : '';

    if (!preg_match('~^[A-Za-z0-9_.:-]{1,32}$~', $node_id)) {
        return ws_flow_refusal(lang('Choose the box.'), 422, 'node');
    }

    $days = ws_flow_again_days($data['from'] ?? '', $data['to'] ?? '');

    if ($days === null) {
        return ws_flow_refusal(lang('Choose the days: the first, and a last one that does not come before it.'), 422, 'from');
    }

    $rows = (array) db_items("SELECT s.id, s.run_id, s.pass, s.result, r.status AS run_status, r.version_id
        FROM ws_flow_runs AS r
        INNER JOIN ws_flow_run_steps AS s ON s.run_id = r.id AND s.node_id = '" . e($node_id) . "' AND s.status = 'failed'
        WHERE r.flow_id = '" . (int) $flow['id'] . "' AND r.actor_id = '" . (int) $flow['owner_id'] . "' AND r.status IN ('running', 'waiting', 'failed')
            AND s.finished_at >= '" . $days['since'] . "' AND s.finished_at < '" . $days['until'] . "'
            AND r.context NOT LIKE '%\"erased\":true%'
        ORDER BY s.finished_at, s.id");

    if (empty($rows)) {
        return ws_flow_refusal(lang('No run failed at this box on those days.'), 422, 'node');
    }

    $open = (int) db_value("SELECT COUNT(*) FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND status IN ('running', 'waiting')");
    $picked = ws_flow_again_taken($rows, max(0, WS_FLOW_AGAIN_OPEN - $open));

    if (empty($picked['taken'])) {
        return ws_flow_refusal(lang(array('string' => 'This flow has {var:1} runs open already; try the failed ones again once some of them end.', 'vars' => $open)), 409);
    }

    // The box as the newest of the runs follows it.
    $last = end($rows);
    $graph = ws_flow_run_graph($last);
    $node = ws_flow_graph_node($graph, $node_id);

    return array(
        'ok'      => true,
        'error'   => '',
        'status'  => 200,
        'field'   => '',
        'box'     => $node ? ws_flow_graph_box_name($graph, $node) : $node_id,
        'kind'    => $node ? (string) $node['kind'] : '',
        'runs'    => $picked['runs'],
        'boxes'   => count($picked['taken']),
        'left'    => $picked['left'],
        'minutes' => (int) ((ws_flow_again_turn(0, count($picked['taken']) - 1)) / 60),
        'warning' => ws_flow_again_warning($node ? (string) $node['kind'] : ''),
        'rows'    => $picked['taken'],
    );
}

/**
 * Tries the failed runs of one box again together: each box goes from
 * failed to waiting for its turn, in one conditional write, so of two clicks
 * only one takes it, and its run is open again. Nothing runs here; the job
 * carries the boxes out as their turns come. Each box says who gave it its
 * turn, when, and how it had failed; the activity log gets one line.
 *
 * @param array $viewer
 * @param array $flow
 * @param array $data ws_flow_runs_again_check()
 * @return array as ws_flow_runs_again_check(), runs and boxes those this call took
 */
function ws_flow_runs_again($viewer, $flow, $data)
{
    $check = ws_flow_runs_again_check($viewer, $flow, $data);

    if (!$check['ok']) {
        return $check;
    }

    $now = time();
    $name = ws_person_name($viewer['id']);
    $taken = array();
    $boxes = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_message_ceiling.php');

    foreach ($check['rows'] as $row) {
        $held = !isset($taken[(int) $row['run_id']]) && ws_flow_run_held((int) $row['run_id']);
        $until = ws_flow_again_turn($now, $boxes);
        $text = lang(array('string' => 'Tried again by {var:1}, its turn at {var:2}, after: {var:3}', 'vars' => array($name, pg_short_time_text($until), ws_flow_result_text($row['result']))));

        db("UPDATE ws_flow_run_steps SET status = 'waiting', outcome = '', effect = '', wait_event = '', wait_key = '" . e(ws_flow_again_key($until)) . "',
                wake_at = '" . $until . "', finished_at = 0, result = '" . e(ws_flow_result_pack($text)) . "'
            WHERE id = '" . (int) $row['id'] . "' AND status = 'failed'");

        if ((int) mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $boxes++;

        if (!isset($taken[(int) $row['run_id']])) {
            $taken[(int) $row['run_id']] = true;

            db("UPDATE ws_flow_runs SET status = 'waiting', finished_at = 0, updated_at = '" . $now . "'
                WHERE id = '" . (int) $row['run_id'] . "' AND status = 'failed'");

            // The boxes a stop of the whole run held go on with it.
            if ($held) {
                ws_flow_run_resume((int) $row['run_id']);
            }
        }
    }

    if ($boxes === 0) {
        return ws_flow_refusal(lang('The box was tried again or skipped at this moment already.'), 409);
    }

    log_activity(lang(array('string' => 'workspace flow ({var:1}): the box {var:2} is tried again in {var:3} failed run{suffix:3}', 'vars' => array($flow['name'], $check['box'], count($taken)), 'suffix' => array('', '', (count($taken) === 1) ? '' : 's'))), (string) ($_SESSION['sessionusername'] ?? ''));

    return array('runs' => count($taken), 'boxes' => $boxes, 'minutes' => (int) (ws_flow_again_turn(0, $boxes - 1) / 60)) + $check;
}

/**
 * A box whose turn has come is ready again, as a box tried again on its own
 * is (ws_flow_step_mend()): the boxes the walk had skipped behind it are
 * taken back first, so that a request that dies in between leaves a box that
 * is still waiting and is looked at again. A run that ended meanwhile lets
 * it go.
 *
 * @param array $step ws_flow_run_steps row, waiting on ws_flow_again_key()
 * @return bool whether the box changed
 */
function ws_flow_again_recheck($step)
{
    $run = ws_flow_run($step['run_id']);

    if (!$run) {
        return false;
    }

    if (ws_flow_run_open($run['status']) && (time() >= ws_flow_again_key_until($step['wait_key']))) {
        $behind = array();

        foreach (ws_flow_loop_skipped_behind(ws_flow_run_graph($run), ws_flow_run_steps($run['id']), $step['node_id'], (int) $step['pass']) as $box) {
            $behind[(int) $box[1]][] = e($box[0]);
        }

        // Only rows the walk wrote (never run), written again as it goes.
        foreach ($behind as $pass => $boxes) {
            db("DELETE FROM ws_flow_run_steps WHERE run_id = '" . (int) $run['id'] . "'
                AND node_id IN ('" . implode("', '", $boxes) . "') AND pass = '" . $pass . "' AND status = 'skipped' AND attempt = 0");
        }
    }

    return ws_flow_retry_recheck($step, ws_flow_again_key_until($step['wait_key']));
}
