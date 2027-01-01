<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's plan asked of an application agent. The
 * question is the one a model assistant is asked in a call
 * (ws_keeper_ask_messages()); an agent takes it from its queue, minutes
 * later, as a request that holds the duties in its state, as a wake holds
 * its note. Its answer passes the same check and is kept as the same
 * proposal, in the name of the administrator who asked and with the rights
 * they hold at that moment. The newest question alone counts: an answer to
 * one that was replaced or lapsed writes nothing.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');

/** Seconds a question waits for its answer. */
define('WS_KEEPER_QUESTION_TIME', 86400);

/**
 * The question a request holds, null for any other request. Pure.
 *
 * @param array|null $row ws_ai_requests row
 * @return array|null duties, report_to, channel
 */
function ws_keeper_question_of($row)
{
    if (!is_array($row) || ((int) ($row['message_id'] ?? 0) > 0) || !ws_keeper_agent_is($row['agent'] ?? '')) {
        return null;
    }

    $asked = json_decode((string) ($row['ai_state'] ?? ''), true)['keeper_plan'] ?? null;

    return is_array($asked) ? array('duties' => (array) ($asked['duties'] ?? array()), 'report_to' => (array) ($asked['report_to'] ?? array()), 'channel' => (int) ($asked['channel'] ?? 0)) : null;
}

/**
 * The newest question of the site, whatever became of it.
 *
 * @return array|null ws_ai_requests row
 */
function ws_keeper_question_last()
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE agent LIKE 'agent:%' AND message_id = 0 AND ai_state LIKE '%\"keeper\\_plan\":%' ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Does a question still wait for its answer? Pure.
 *
 * @param array|null $row ws_ai_requests row
 * @param int        $now
 * @return bool
 */
function ws_keeper_question_waits($row, $now)
{
    return is_array($row) && in_array((string) $row['status'], array('queued', 'sent', 'running'), true) && ((int) $now - (int) $row['created_at'] < WS_KEEPER_QUESTION_TIME);
}

/**
 * What a person is told of a question that ended without a plan, '' while it
 * waits, once it gave one and a day after it ended. Pure but for lang().
 *
 * @param array|null $row
 * @param int        $now
 * @return string
 */
function ws_keeper_question_ended_said($row, $now)
{
    if (!is_array($row) || ws_keeper_question_waits($row, $now) || ((int) $now - (int) $row['created_at'] >= 2 * WS_KEEPER_QUESTION_TIME) || (((string) $row['status'] === 'answered') && ((string) $row['error'] === ''))) {
        return '';
    }

    return in_array((string) $row['status'], array('answered', 'failed'), true)
        ? lang(array('string' => 'The agent gave no plan: {var:1}', 'vars' => (string) $row['error']))
        : lang('The agent did not answer within a day. Continue asks it again.');
}

/**
 * Asks an agent for its plan. A question that waits is replaced.
 *
 * @param array  $viewer    an administrator
 * @param string $assistant agent:<id>
 * @param mixed  $duties    key, text, ready
 * @param array  $report_to
 * @param int    $channel
 * @param int    $now
 * @return array ok, error
 */
function ws_keeper_question_ask($viewer, $assistant, $duties, $report_to, $channel, $now)
{
    $duties = ws_keeper_duties_input($duties);

    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets the site keeper up.'));
    }

    if (empty($duties)) {
        return array('ok' => false, 'error' => lang('Write what the site keeper should do.'));
    }

    $before = ws_keeper_question_last();

    if (ws_keeper_question_waits($before, $now)) {
        ws_agent_request_cancel((int) $before['id'], lang('A newer question took its place.'));
    }

    $state = json_encode(array('keeper_plan' => array('duties' => $duties, 'report_to' => array_values((array) $report_to), 'channel' => (int) $channel)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    $written = db("INSERT INTO ws_ai_requests (channel_id, message_id, requested_by, status, agent, ai_state, created_at" . $pv_column . ")
        VALUES (0, 0, '" . (int) $viewer['id'] . "', 'queued', '" . e((string) $assistant) . "', '" . e($state) . "', '" . (int) $now . "'" . $pv_value . ")");
    $id = $written ? (int) mysqli_insert_id(db::$con) : 0;
    $agent = ws_assist_agent_row($assistant);

    if (($id <= 0) || !$agent) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
    }

    if ((string) $agent['door_kind'] === 'push') {
        ws_agent_knock($agent, $id);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * What the agent reads of a question: the site's own question, and how its
 * answer is sent. Pure but for the lists' words.
 *
 * @param array[] $messages   ws_keeper_ask_messages()
 * @param int     $request_id
 * @return string
 */
function ws_keeper_question_text($messages, $request_id)
{
    return "An administrator of this site wants you to be its Site keeper and asks what you need for it. Nothing is allowed by your answer: they read your plan first.\n\n"
        . implode("\n\n", array_column($messages, 'content'))
        . "\n\nSend the JSON object as the text of POST /workspace/agent-requests/" . (int) $request_id . '/answer: {"text": "{\"duties\": [...]}"}. A 422 answer says what could not be read; correct it and send it again. When you cannot answer, POST /workspace/agent-requests/' . (int) $request_id . '/fail with {"reason": "..."}.';
}

/**
 * The administrator a question is asked for, and the lists it was asked
 * with, as they are now; refused once they or the agent may not any more.
 *
 * @param array $row
 * @return array error, viewer, lists
 */
function ws_keeper_question_facts($row)
{
    $viewer = ws_change_viewer_for_id((int) $row['requested_by']);
    $last = ws_keeper_question_last();
    $error = '';

    if (!$last || ((int) $last['id'] !== (int) $row['id']) || !ws_keeper_question_waits($row, time())) {
        $error = lang('This question was replaced or its time has passed.');
    } elseif (!ws_site_keeper_may($viewer) || pg_user_id_is_disabled((int) $row['requested_by'])) {
        $error = lang('Whoever asked is no administrator any more.');
    } else {
        $error = ws_site_keeper_assistant_refusal((string) $row['agent']);
    }

    return array('error' => $error, 'viewer' => $viewer, 'lists' => ($error === '') ? ws_keeper_lists($viewer, (string) $row['agent'], null) : array());
}

/**
 * GET /workspace/agent-requests/{id}/brief of a question.
 *
 * @param array $row
 */
function ws_keeper_question_brief($row)
{
    $facts = ws_keeper_question_facts($row);

    if ($facts['error'] !== '') {
        api_fail(409, 'closed', $facts['error']);
    }

    $duties = ws_keeper_question_of($row)['duties'];
    $messages = ws_keeper_ask_messages($duties, $facts['lists'], ws_ai_request_language(implode("\n", array_column($duties, 'text'))));

    api_ok(array('request_id' => (int) $row['id'], 'text' => ws_keeper_question_text($messages, (int) $row['id']), 'files' => array()));
}

/**
 * POST /workspace/agent-requests/{id}/answer of a question: the plan is
 * checked as every assistant's is, cut to what the administrator holds and
 * kept as a proposal. One that cannot be read leaves the question open.
 *
 * @param array $agent
 * @param array $viewer the application's owner
 * @param array $row
 * @param array $params
 */
function ws_keeper_question_answer($agent, $viewer, $row, $params)
{
    $asked = ws_keeper_question_of($row);
    $facts = ws_keeper_question_facts($row);

    if ($facts['error'] !== '') {
        api_fail(409, 'closed', $facts['error']);
    }

    $answer = empty($params['no_answer']) ? ws_keeper_ask_parse((string) ($params['text'] ?? '')) : null;

    if ($answer === null) {
        api_fail_validation(lang('Send the plan as one JSON object that names duties.'), 'text');
    }

    $keeper = ws_site_keeper();
    $living = $keeper && $keeper['living'];
    $allowed = ws_keeper_permission($living ? $keeper : null)['allowed'];
    $plan = ws_keeper_plan_stands($allowed, ws_keeper_plan_check($answer, $asked['duties'], $facts['lists'], (string) $row['agent'], $asked['report_to'], $asked['channel']), $facts['lists']);
    $plan = ws_keeper_plan_estimate(ws_keeper_plan_cut_new($allowed, $plan, ws_keeper_holder($facts['viewer'], $facts['lists'])),
        ws_keeper_allowance(array('assistant' => (string) $row['agent']) + ($living ? $keeper : array('share' => 30)), time())['day']);

    api_dry_run_stop('answered', 'workspace_agent_request', array('id' => (int) $row['id'], 'origin' => 'keeper_plan'));

    $written = ws_keeper_question_write($row, $facts['viewer'], $plan, !$living, time());

    if ($written === 'closed') {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    if ($written !== '') {
        api_fail(503, 'service_unavailable', lang('The Site keeper could not be saved. Try again.'));
    }

    api_ok(ws_api_claude_request_present($viewer, ws_api_agent_request_or_404($agent, $row['id'])));
}

/**
 * Closes a question and writes what its answer gives, the keeper where none
 * lives yet and the proposal, in one transaction: a process that ends half
 * way, or a query that fails, leaves the question open and nothing written.
 * Of two answers, or one beside a newer question, the call that closes it
 * writes. A proposal that is refused closes it with the reason. Nothing in
 * here may reach outside the database or begin a transaction.
 *
 * @param array $row
 * @param array $viewer the administrator who asked
 * @param array $plan
 * @param bool  $create no keeper lives yet
 * @param int   $now
 * @return string '' | closed | failed
 */
function ws_keeper_question_write($row, $viewer, $plan, $create, $now)
{
    $throws = pg_error_throws();
    $refused = pg_db_refused();
    // db() throws here; db_q() only answers false. Asked after every step, as
    // a deadlock ends the transaction and the next write would stand alone.
    $went = function () use ($refused) {
        if (pg_db_refused() !== $refused) {
            throw new RuntimeException('A query failed: ' . mysqli_error(db::$con));
        }
    };
    pg_error_throws(true);

    try {
        db("START TRANSACTION");
        $closed = ws_keeper_question_close($row, 'answered', '');
        $went();

        if (!$closed) {
            db("ROLLBACK");

            return 'closed';
        }

        $done = $create ? ws_site_keeper_create($viewer, (string) $row['agent'], $now) : array('ok' => true, 'error' => '');
        $went();
        $done = $done['ok'] ? ws_keeper_propose($viewer, $plan, $now, true) : $done;
        $went();

        if (!$done['ok']) {
            db_q("UPDATE ws_ai_requests SET error = ? WHERE id = ?", array(mb_substr($done['error'], 0, 250), (int) $row['id']));
            $went();
        }

        db("COMMIT");
    } catch (\Throwable $error) {
        @mysqli_query(db::$con, "ROLLBACK");
        error_log('Pinegrap: the answer to Site keeper question ' . (int) $row['id'] . ' was not written: ' . $error->getMessage());

        return 'failed';
    } finally {
        pg_error_throws($throws);
    }

    return '';
}

/**
 * Closes a question with its state kept, which the screen reads.
 *
 * @param array  $row
 * @param string $status answered | failed
 * @param string $error
 * @return bool this call closed it
 */
function ws_keeper_question_close($row, $status, $error)
{
    db_q("UPDATE ws_ai_requests SET status = ?, error = ?, answered_at = ?, claimed_at = IF(claimed_at = 0, ?, claimed_at) WHERE id = ? AND status IN ('queued', 'sent', 'running')",
        array((string) $status, mb_substr((string) $error, 0, 250), time(), time(), (int) $row['id']));

    return (int) mysqli_affected_rows(db::$con) > 0;
}
