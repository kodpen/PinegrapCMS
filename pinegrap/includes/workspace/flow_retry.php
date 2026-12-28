<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the failure of a flow's box that waits for somebody else's
 * work: an assistant's job (assist_jobs.php), an agent (flow_agent_box.php),
 * Pinegrap AI (flow_ai_box.php, flow_post_box.php). ws_flow_step_fail() is
 * their one way out on a failure: a box with tries left waits to try again,
 * as a step that fails at its work does (ws_flow_retry_wait()), and the
 * arrow on failed is taken once they are used. A try that may have changed
 * something already, and one a person ended, is not repeated: the box fails
 * and its sentence says why. Loaded by the boxes where they fail.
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
 * A box failed: it waits for its next try while its own settings leave it
 * one, else it settles on failed (done where an arrow leaves on failed).
 *
 * $refusal says why this failure is not tried again, '' when it may be, null
 * when it may not and $text tells it. A closure is asked only when a try is left, so what it does to make room
 * for the next try is done for a box that has one.
 *
 * @param array               $step    ws_flow_run_steps row
 * @param string              $from    the state it was read in (running, waiting)
 * @param string              $text    why it failed
 * @param array               $data    the values it gave
 * @param string|Closure|null $refusal
 * @return bool whether the box settled or waits for its next try now
 */
function ws_flow_step_fail($step, $from, $text, $data = array(), $refusal = '')
{
    $run = ws_flow_run($step['run_id']);
    $graph = $run ? ws_flow_run_graph($run) : ws_flow_graph_empty();
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $config = ws_flow_retry_normalize($node ? ($node['config'] ?? array()) : array());

    if (($refusal !== null) && (ws_flow_retry_until($config, (int) ($step['attempt'] ?? 0), time()) > 0)) {
        $why = ($refusal instanceof Closure) ? (string) $refusal() : (string) $refusal;

        if ($why === '') {
            return ws_flow_retry_wait($step, $node, $text, $data, $from);
        }

        $text = rtrim((string) $text) . ' ' . $why;
    }

    $end = ws_step_settlement(false, ws_flow_outcome_routed($graph, $step['node_id'], 'failed'));

    return ws_flow_step_settle($step, $from, $end['status'], $end['outcome'], $text, $data);
}

/* ---------------------------------------------------------------------------
   Why a failure is not tried again
   --------------------------------------------------------------------------- */

/**
 * The sentence of a box that keeps to its failure though it has tries left.
 * Pure but for lang().
 *
 * @param string $why person | changed | unknown | budget, '' for none
 * @return string
 */
function ws_flow_again_sentence($why)
{
    switch ((string) $why) {
        case 'person':
            return lang('Somebody cancelled it, so it is not tried again.');

        case 'changed':
            return lang('It had already changed or proposed something, so it is not tried again on its own.');

        case 'unknown':
            return lang('What it did until then cannot be known, so it is not tried again on its own.');

        case 'budget':
            return lang('Its token budget is used up, so it is not tried again on its own.');
    }

    return '';
}

/**
 * Was a request ended by a decision (Cancel, a cleared conversation, an
 * agent taken away)? ws_agent_request_cancel() keeps when it was ended; a
 * request nobody took up in time is cancelled without that moment. Pure.
 *
 * @param array $request ws_ai_requests: status, answered_at
 * @return bool
 */
function ws_flow_again_ended($request)
{
    return ((string) ($request['status'] ?? '') === 'cancelled') && ((int) ($request['answered_at'] ?? 0) > 0);
}

/**
 * Did an assistant outside the site (Claude, an app agent, an MCP agent)
 * take a request up? It may have worked on with its own key, which no job
 * and no request of the site sees. Pure.
 *
 * @param array $request ws_ai_requests: agent, claimed_at
 * @return bool
 */
function ws_flow_again_taken_outside($request)
{
    $agent = (string) ($request['agent'] ?? '');

    return ($agent !== 'ai') && (strpos($agent, 'model:') !== 0) && ((int) ($request['claimed_at'] ?? 0) > 0);
}

/**
 * Why a failed job of "Complete with an assistant" is not done again. A
 * change it made or proposed would be made twice, one it wrote on a live page
 * too (ws_assist_live_edit()); the budget is the box's, for its tries
 * together. What it drew is handed on to the next try and
 * stands in no way (ws_assist_made_done()). Pure.
 *
 * @param array   $job      ws_assist_jobs: config, tokens_in, tokens_out
 * @param array[] $requests ws_ai_requests of the job
 * @param int     $changes  how many changes the job has
 * @return string person | changed | unknown | budget | ''
 */
function ws_flow_again_job_why($job, $requests, $changes)
{
    foreach ((array) $requests as $request) {
        if (ws_flow_again_ended($request)) {
            return 'person';
        }
    }

    $config = json_decode((string) ($job['config'] ?? ''), true);

    if (((int) $changes > 0) || !empty($config['live_edits'])) {
        return 'changed';
    }

    foreach ((array) $requests as $request) {
        if (ws_flow_again_taken_outside($request)) {
            return 'unknown';
        }
    }

    $budget = (int) ($config['token_budget'] ?? 0);

    return (($budget > 0) && (ws_flow_again_budget($job) < 1)) ? 'budget' : '';
}

/**
 * What a job left of its token budget for the next try: 0 when it is used
 * up, and for a job without one. Pure.
 *
 * @param array $job ws_assist_jobs: config, tokens_in, tokens_out
 * @return int
 */
function ws_flow_again_budget($job)
{
    $config = json_decode((string) ($job['config'] ?? ''), true);

    return max(0, (int) ($config['token_budget'] ?? 0) - (int) ($job['tokens_in'] ?? 0) - (int) ($job['tokens_out'] ?? 0));
}

/**
 * ws_flow_again_job_why() with the job read as it stands.
 *
 * @param array $job ws_assist_jobs
 * @return string
 */
function ws_flow_again_job($job)
{
    return ws_flow_again_job_why(
        $job,
        (array) db_items("SELECT agent, status, claimed_at, answered_at FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "'"),
        ws_assist_proposed_count((int) $job['id'])
    );
}

/**
 * Why a failed or unanswered request of an "Ask an agent" box is not asked
 * again. An app agent that took it up may have done the work; a model
 * assistant that said anything (it cost tokens) may have used its tools.
 * Pure.
 *
 * @param array $request ws_ai_requests
 * @return string person | unknown | ''
 */
function ws_flow_again_request_why($request)
{
    if (ws_flow_again_ended($request)) {
        return 'person';
    }

    $spent = (int) ($request['tokens_in'] ?? 0) + (int) ($request['tokens_out'] ?? 0);

    return (ws_flow_again_taken_outside($request) || ($spent > 0) || ((string) ($request['status'] ?? '') === 'running')) ? 'unknown' : '';
}

/**
 * ws_flow_again_request_why(), once the request can no longer be taken up:
 * one still in the agent's queue is withdrawn first, or the agent would do
 * the work of both tries. Withdrawn as a request nobody took up is, with no
 * moment, so a second runner reads the same answer. One the agent took at
 * this moment stays.
 *
 * @param array $request ws_ai_requests
 * @return string
 */
function ws_flow_again_request($request)
{
    if (in_array((string) $request['status'], array('queued', 'sent'), true)) {
        db("UPDATE ws_ai_requests SET status = 'cancelled', error = '" . e(lang('The flow stopped waiting for this request and asks again.')) . "', ai_state = NULL
            WHERE id = '" . (int) $request['id'] . "' AND status IN ('queued', 'sent') AND claimed_at = 0");

        if (((int) mysqli_affected_rows(db::$con) === 1) && ((int) $request['message_id'] > 0)) {
            ws_message_touch((int) $request['message_id']);
        }

        $now = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $request['id'] . "'");
        $request = is_array($now) ? $now : array('status' => 'running');
    }

    return ws_flow_again_request_why($request);
}

/* ---------------------------------------------------------------------------
   The tries before, in the run
   --------------------------------------------------------------------------- */

/**
 * The tries that failed before in words: when each failed and why. The one
 * a box waiting for its next try tells itself is left out. Pure but for lang() and the
 * site's clock.
 *
 * @param array[] $earlier at, why (ws_flow_earlier_add())
 * @param string  $text    the box's sentence
 * @param bool    $waiting the box waits
 * @return string '' for nothing to add
 */
function ws_flow_earlier_text($earlier, $text, $waiting)
{
    $lines = array();
    $earlier = array_values((array) $earlier);

    foreach ($earlier as $index => $try) {
        $why = (string) ($try['why'] ?? '');

        if (($why === '') || ($waiting && ($index === count($earlier) - 1) && (strpos((string) $text, $why) === 0))) {
            continue;
        }

        $lines[] = pg_short_time_text((int) ($try['at'] ?? 0)) . ': ' . $why;
    }

    return empty($lines) ? '' : lang(array('string' => 'Earlier tries: {var:1}', 'vars' => implode(' · ', $lines)));
}
