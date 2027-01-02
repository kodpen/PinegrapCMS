<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - an outside assistant's answer to a flow's job: what it brought
 * and the close of its request written together or not at all, and the finish
 * that follows, which is run again when the process that wrote the answer
 * ended before it. Loaded by whoever calls it: ws_assist_claude_answer(), the
 * answer routes and the general job.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_write.php');

// A finish left behind is taken up again at most this many times, so one that
// ends its process every time does not hold up the general job.
if (!defined('WS_ASSIST_FINISH_TRIES')) {
    define('WS_ASSIST_FINISH_TRIES', 3);
}

/**
 * The ai_state with the mark of an answer whose finish is still to be run, or
 * without it when $mark is null; the rest of the state is kept and null is
 * left when nothing is. Pure.
 *
 * @param string|null $ai_state
 * @param array|null  $mark logged (the highest change id before the answer),
 *                          tries, text (the answer), at (the change being
 *                          applied, a page design as a negative id) and cut
 *                          (those never applied again)
 * @return string|null
 */
function ws_assist_finish_state($ai_state, $mark)
{
    $state = json_decode((string) $ai_state, true);
    $state = is_array($state) ? $state : array();

    unset($state['assist_finish']);

    if ($mark !== null) {
        $state['assist_finish'] = array(
            'logged' => (int) $mark['logged'],
            'tries'  => (int) $mark['tries'],
            'text'   => (string) $mark['text'],
            'at'     => (int) ($mark['at'] ?? 0),
            'cut'    => array_values(array_map('intval', (array) ($mark['cut'] ?? array()))),
        );
    }

    return $state ? (string) json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;
}

/**
 * The mark ws_assist_finish_state() put on an answered request, or null. Pure.
 *
 * @param array $row ws_ai_requests: status, assist_job_id, ai_state
 * @return array|null logged, tries, text, at, cut
 */
function ws_assist_finish_of($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $mark = is_array($state) ? ($state['assist_finish'] ?? null) : null;

    if (((string) ($row['status'] ?? '') !== 'answered') || ((int) ($row['assist_job_id'] ?? 0) <= 0) || !isset($mark['logged'])) {
        return null;
    }

    return array('logged' => (int) $mark['logged'], 'tries' => (int) ($mark['tries'] ?? 0), 'text' => (string) ($mark['text'] ?? ''),
        'at' => (int) ($mark['at'] ?? 0), 'cut' => array_map('intval', (array) ($mark['cut'] ?? array())));
}

/** Writes the mark of an answered request, or takes it off with null. */
function ws_assist_finish_mark($request_id, $mark)
{
    $state = ws_assist_finish_state(db_value("SELECT ai_state FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'"), $mark);

    db("UPDATE ws_ai_requests SET ai_state = " . (($state === null) ? 'NULL' : "'" . e($state) . "'") . " WHERE id = '" . (int) $request_id . "'");
}

/**
 * Writes an answer with what it brought in one transaction: a process that
 * ends half way leaves the request open and nothing of the answer. Nothing is
 * applied in here, nothing that reaches outside the database and no other
 * transaction may run; a START TRANSACTION in $store would commit this one.
 * Under ws_answer_lock().
 *
 * @param array         $row    ws_ai_requests, with assist_job_id
 * @param array|null    $job
 * @param string        $text
 * @param bool          $logged the changes before this answer are logged
 * @param callable|null $store  writes what came with the answer
 * @return bool false when another answer closed it first, or nothing was written
 */
function ws_assist_finish_write($row, $job, $text, $logged, $store)
{
    $id = (int) $row['id'];
    $card = $job ? (int) $job['message_id'] : 0;
    $now = time();
    $throws = pg_error_throws();
    pg_error_throws(true);

    try {
        db("START TRANSACTION");
        db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = '" . $card . "',
                answered_at = '" . $now . "', claimed_at = IF(claimed_at = 0, '" . $now . "', claimed_at), error = ''
            WHERE id = '" . $id . "' AND status IN ('queued', 'sent', 'running')");

        if (mysqli_affected_rows(db::$con) < 1) {
            db("ROLLBACK");

            return false;
        }

        $last = $logged ? (int) db_value("SELECT MAX(id) FROM ws_ai_changes") : 0;

        if ($store) {
            call_user_func($store);
        }

        ws_assist_answer_summary($row, $job, $text);
        ws_assist_finish_mark($id, array('logged' => $last, 'tries' => 0, 'text' => $text));
        db("COMMIT");
    } catch (\Throwable $error) {
        @mysqli_query(db::$con, "ROLLBACK");
        error_log('Pinegrap: the answer to request ' . $id . ' of an assistant\'s job was not written: ' . $error->getMessage());

        return false;
    } finally {
        pg_error_throws($throws);
    }

    return true;
}

/**
 * Runs the finish of an answered request: what its answer brought is logged
 * and applied where the box applies, and the job goes on. The mark goes last.
 * Under ws_answer_lock().
 *
 * @param array $row   ws_ai_requests, answered
 * @param array $mark  ws_assist_finish_of()
 * @param bool  $again a run before this one ended half way
 */
function ws_assist_finish_run($row, $mark, $again)
{
    $id = (int) $row['id'];
    $was = ws_assist_finishing();
    ws_assist_finishing(array('request' => $id, 'job' => (int) $row['assist_job_id'], 'since' => (int) $row['answered_at'], 'again' => (bool) $again, 'mark' => $mark));

    try {
        $job = ws_assist_job((int) $row['assist_job_id']);
        $status = (string) ($job['status'] ?? '');

        if ($again && in_array($status, array('running', 'waiting'), true)) {
            ws_assist_finish_turn_back($job);
        }

        if ($status === 'running') {
            $made = (array) db_items("SELECT id, record_type AS type FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "'
                AND request_id = '" . $id . "' AND id > '" . (int) $mark['logged'] . "' ORDER BY id");

            if ($made) {
                ws_changes_stored($row, array_map('intval', array_column($made, 'id')), $made);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
            ws_assist_design_go_on($row, $job);
        }

        // Turned already by the run that was cut: what follows the turn.
        if ($again && in_array($status, array('waiting', 'done', 'failed'), true)) {
            ($status === 'waiting') ? ws_assist_job_waits($job) : ws_assist_job_ended($job);
            ws_assist_job_settle((int) $job['id']);
        } else {
            ws_assist_answered($row, (string) $mark['text'], (int) $mark['logged']);
        }

        ws_assist_finish_mark($id, null);
        ws_message_touch((int) (ws_assist_job((int) $row['assist_job_id'])['message_id'] ?? 0));
    } finally {
        ws_assist_finishing($was ?: false);
    }
}

/**
 * Takes up a finish whose process is gone. Nothing while that process is
 * still at work (it holds the lock), and nothing without the mark.
 *
 * @param int $request_id
 * @return bool whether it was run
 */
function ws_assist_finish($request_id)
{
    $request_id = (int) $request_id;

    if (ws_assist_finishing() || !ws_answer_lock($request_id, 0)) {
        return false;
    }

    try {
        $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $request_id . "'");
        $mark = is_array($row) ? ws_assist_finish_of($row) : null;

        if (!$mark) {
            return false;
        }

        // Given up: the job goes on from what stands.
        if ($mark['tries'] >= WS_ASSIST_FINISH_TRIES) {
            error_log('Pinegrap: the finish of request ' . $request_id . ' of an assistant\'s job was given up after ' . WS_ASSIST_FINISH_TRIES . ' tries.');
            ws_assist_finish_mark($request_id, null);
            ws_assist_job_settle((int) $row['assist_job_id']);

            return false;
        }

        $mark['tries']++;
        ws_assist_finish_mark($request_id, $mark);
        ws_assist_finish_run($row, $mark, true);

        return true;
    } finally {
        ws_answer_unlock($request_id);
    }
}

/** The general job's part: the finishes that ended processes left behind. */
function ws_assist_finishes_run()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php');

    foreach ((array) db_values("SELECT id FROM ws_ai_requests WHERE " . ws_assist_finishes_where(time()) . " ORDER BY id LIMIT 50") as $id) {
        ws_assist_finish((int) $id);
    }
}

/**
 * Notes the change a running finish is about to write, so a later run knows
 * whose write was cut.
 *
 * @param int $change_id a page design as a negative id
 * @return bool false for one that is never applied again
 */
function ws_assist_finish_takes($change_id)
{
    $now = ws_assist_finishing();

    if (in_array((int) $change_id, $now['mark']['cut'] ?? array(), true)) {
        return false;
    }

    $now['mark']['at'] = (int) $change_id;
    ws_assist_finishing($now);
    ws_assist_finish_mark($now['request'], $now['mark']);

    return true;
}

/**
 * The change the cut run was writing waits for a person: how much of it was
 * written is not known, so it is never applied again. One whose write was not
 * begun is left as it is; one that is through gets its line.
 *
 * @param array $job
 */
function ws_assist_finish_turn_back($job)
{
    $now = ws_assist_finishing();
    $at = (int) ($now['mark']['at'] ?? 0);

    if ($at === 0) {
        return;
    }

    if ($at < 0) {
        $design = db_item("SELECT id, page_id AS record_id, 'page' AS record_type, status FROM design_proposals WHERE id = '" . abs($at) . "'");
        $half = is_array($design) && ((string) $design['status'] === 'pending');
        $values = array('change' => $at, 'design' => abs($at), 'waits' => 1, 'record_type' => 'page', 'record_id' => (int) ($design['record_id'] ?? 0));
        $change = $design;
    } else {
        $change = db_item("SELECT id, record_type, record_id, status FROM ws_ai_changes WHERE id = '" . $at . "'");
        $half = is_array($change) && ((string) $change['status'] === 'applying');
        $values = array('change' => $at, 'record_type' => (string) ($change['record_type'] ?? ''), 'record_id' => (int) ($change['record_id'] ?? 0));
    }

    if ($half && !in_array($at, $now['mark']['cut'], true)) {
        $now['mark']['cut'][] = $at;
        ws_assist_finishing($now);
        ws_assist_finish_mark($now['request'], $now['mark']);
    }

    // Written through: the line that says so may be what was cut.
    if (is_array($change) && ((string) $change['status'] === 'applied')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        ws_assist_applying(true);
        ($at > 0) ? ws_assist_job_changed($change + array('assist_job_id' => (int) $job['id'])) : ws_assist_design_decided($change, (int) $job['id']);
        ws_assist_applying(false);

        return;
    }

    if (!in_array($at, $now['mark']['cut'], true)) {
        return;
    }

    // The line comes first: "Approve all" knows the change by it
    // (ws_assist_cut_ids()), so it never waits without its mark.
    if ($half || ((string) $change['status'] === 'pending')) {
        ws_assist_log((int) $job['id'], 'not_applied', $values + array('why' => 'cut'), ($at > 0) ? ws_assist_second_item($job, $change) : 0);
    }

    // Only while it is taken: ws_change_sweep_stuck() may be at it too.
    if ($at > 0) {
        db("UPDATE ws_ai_changes SET status = 'pending', decided_by = 0, decided_at = 0 WHERE id = '" . $at . "' AND status = 'applying'");
    }
}

/**
 * Whether a run before this one wrote the line already: told by its kind and
 * values, among the lines since the answer.
 *
 * @param int   $job_id
 * @param array $line kind, values, item
 * @return bool
 */
function ws_assist_finish_told($job_id, $line)
{
    $now = ws_assist_finishing();

    if (empty($now['again']) || ((int) $now['job'] !== (int) $job_id)) {
        return false;
    }

    return ws_assist_finish_has(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'")), $line, (int) $now['since']);
}

/**
 * Whether the log holds this line since a moment. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @param array   $line  kind, values
 * @param int     $since
 * @return bool
 */
function ws_assist_finish_has($lines, $line, $since)
{
    $values = json_decode((string) json_encode((array) $line['values'], JSON_PARTIAL_OUTPUT_ON_ERROR), true);

    foreach ($lines as $one) {
        if (((int) $one['t'] >= $since) && ((string) $one['kind'] === (string) $line['kind']) && ((array) $one['values'] == $values)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether the job was moved on from this request by the run that was cut: a
 * list's next record has its request.
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_assist_finish_moved($row)
{
    return !empty(ws_assist_finishing()['again'])
        && (bool) db_value("SELECT id FROM ws_assist_items WHERE job_id = '" . (int) $row['assist_job_id'] . "' AND request_id > '" . (int) $row['id'] . "' LIMIT 1");
}

/**
 * Ends an API call whose job request is not open: an answered one with the
 * message id of the work card its answer stands on, and with the finish run
 * when the process that wrote the answer did not come to it.
 *
 * @param int $request_id
 */
function ws_assist_answer_closed($request_id)
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request_id . "'");

    if (in_array((string) ($row['status'] ?? ''), array('queued', 'sent', 'running'), true)) {
        api_fail(503, 'service_unavailable', lang('The message could not be saved.'));
    }

    if (!api_dry_run_requested() && is_array($row) && ws_assist_finish_of($row)) {
        ws_assist_finish((int) $row['id']);
    }

    $card = ((string) ($row['status'] ?? '') === 'answered') ? (int) (ws_assist_job((int) $row['assist_job_id'])['message_id'] ?? 0) : 0;

    if ($card <= 0) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    api_fail(409, 'closed', lang(array('string' => 'This request is already closed: its answer stands as message {var:1}. Do not send it again.', 'vars' => (string) $card)),
        null, null, null, array('reply_message_id' => $card));
}
