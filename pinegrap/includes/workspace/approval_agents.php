<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - agents asked to approve. A request a person makes by hand may
 * ask the channel's active application agents and model assistants of the
 * registry, and Pinegrap AI, beside its people. An application agent answers
 * with its own key; a model assistant and Pinegrap AI answer in the site's
 * own run (ws_ai_step()) with the decide tool; Claude's routine answers over
 * the API with Claude's key, as an application agent does.
 * Each agent asked is one ws_approval_agents
 * row and one request in its queue (ws_ai_requests), made at once with the
 * approval told in its brief; it answers Approve or Reject with a note, and
 * its answer counts in the request's rule as a person's does
 * (ws_approval_outcome()).
 *
 * The bound: a flow's request (its approval box, a tool that asks first, a
 * member's change), a scheduled action's and an application's ask people
 * only, and no agent answers a request its own application wrote. A removed
 * or paused agent stays asked and counts as not answering.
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
 * Is the table there (2026.11.0, 11.0.210)?
 *
 * @return bool
 */
function ws_approval_agents_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_approvals_ready() && pg_schema_has('ws_approval_agents', 'request_id');
    }

    return $ready;
}

/**
 * May this request ask agents? Only one a person makes by hand: never a
 * flow's, a scheduled action's or an application's. Pure.
 *
 * @param bool $by_hand the panel's form, or the API in the person's own session
 * @param int  $app_id  the application asking (0 = the person)
 * @return bool
 */
function ws_approval_agents_allowed($by_hand, $app_id)
{
    return ($by_hand === true) && ((int) $app_id === 0);
}

/**
 * The agents a form or the API names, kept as their request values
 * (agent:<id>, model:<id>, ai, claude), each once, in the order given; anything of
 * another shape is left out. Pure.
 *
 * @param mixed $given
 * @return string[]
 */
function ws_approval_agents_clean($given)
{
    $out = array();

    foreach ((array) $given as $value) {
        $value = strtolower(trim((string) $value));

        if ((preg_match('/^((agent|model):[1-9][0-9]{0,9}|ai|claude)$/', $value) === 1) && !in_array($value, $out, true)) {
            $out[] = $value;
        }
    }

    return $out;
}

/**
 * The request value an agent asked answers under: agent:<id>, model:<id>,
 * ai for Pinegrap AI (ws_approval_agent_ai_row()) or claude for Claude
 * (ws_approval_agent_claude_row()). Pure.
 *
 * @param array $agent ws_agents row, or Pinegrap AI's or Claude's row
 * @return string '' for any other kind
 */
function ws_approval_agent_value($agent)
{
    $kind = (string) ($agent['kind'] ?? '');

    return in_array($kind, array('ai', 'claude'), true) ? $kind : ws_agent_request_value($agent);
}

/**
 * Claude as an agent asked: its requests wait in Claude's queue and its
 * routine answers with the key of the application Claude works through.
 *
 * @return array id, kind, handle, name, app_id, status, avatar
 */
function ws_approval_agent_claude_row()
{
    return array(
        'id'     => 0,
        'kind'   => 'claude',
        'handle' => 'claude',
        'name'   => 'Claude',
        'app_id' => function_exists('ws_claude_config') ? (int) ws_claude_config()['app_id'] : 0,
        'status' => 'active',
        'avatar' => '',
    );
}

/**
 * Pinegrap AI as an agent asked: it has no registry row, so this one stands
 * for it, with the application it writes through.
 *
 * @return array id, kind, handle, name, app_id, status, avatar
 */
function ws_approval_agent_ai_row()
{
    return array(
        'id'     => 0,
        'kind'   => 'ai',
        'handle' => '',
        'name'   => 'Pinegrap AI',
        'app_id' => function_exists('ws_ai_config') ? (int) ws_ai_config()['app_id'] : 0,
        'status' => 'active',
        'avatar' => '',
    );
}

/**
 * May an agent answer this request? Not one its own application wrote: an
 * agent never approves what it asked for. Pure.
 *
 * @param int $agent_app_id   the agent's application (0 for a model agent)
 * @param int $message_app_id the application that wrote the request (0 = a person)
 * @return bool
 */
function ws_approval_agent_may_answer($agent_app_id, $message_app_id)
{
    return ((int) $agent_app_id === 0) || ((int) $agent_app_id !== (int) $message_app_id);
}

/**
 * May a channel's agents be asked to approve there at all? Not in a guest's
 * own room, as the form offers none there (ws_channel_detail()). A channel
 * of the team shared with a guest offers them as unshared: only a team
 * member asks for an approval. A discussion of a guest's room is judged by
 * its room. Pure.
 *
 * @param array|null $channel
 * @param array|null $parent a discussion's channel
 * @return bool
 */
function ws_approval_agents_offered_in($channel, $parent = null)
{
    if (!is_array($channel) || ((string) ($channel['kind'] ?? '') === 'guest')) {
        return false;
    }

    return !is_array($parent) || ((string) ($parent['kind'] ?? '') !== 'guest');
}

/**
 * The agents of a channel that may be asked: its active application agents
 * and model assistants the channel allows (a discussion: its own and its
 * channel's), then Pinegrap AI where it may be asked, as the form lists
 * them. An application agent answers with its own key, the others in the
 * site's run.
 *
 * @param array        $channel
 * @param array[]|null $rows    ws_agent_reach_rows() of it, read when not given
 * @return array[] value, id, kind, handle, name, app_id
 */
function ws_approval_agent_options($channel, $rows = null)
{
    $out = array();
    $thread = is_array($channel) && ((string) ($channel['kind'] ?? '') === 'thread');
    $parent = ($thread && function_exists('ws_thread_parent_channel')) ? ws_thread_parent_channel($channel) : null;
    if (!ws_approval_agents_offered_in($channel, $parent)) {
        return $out;
    }

    if (!is_array($rows)) {
        $rows = (function_exists('ws_agent_reach_rows') && function_exists('ws_agents_ready') && ws_agents_ready()) ? ws_agent_reach_rows($channel) : array();
    }

    foreach ($rows as $row) {
        $value = ws_agent_request_value($row);
        $kind = (string) $row['kind'];

        if (($value === '') || !in_array($kind, array('app', 'model'), true) || ((string) ($row['status'] ?? 'active') !== 'active') || isset($out[$value])) {
            continue;
        }

        // A model assistant only where its row allows it (model_agents.php).
        if (($kind === 'model') && function_exists('ws_model_channel_allowed') && !ws_model_channel_allowed($row, $channel)) {
            continue;
        }

        $out[$value] = array(
            'value'  => $value,
            'id'     => (int) $row['id'],
            'kind'   => (string) $row['kind'],
            'handle' => (string) $row['handle'],
            'name'   => (string) $row['name'],
            'app_id' => (int) $row['app_id'],
        );
    }

    if (function_exists('ws_ai_ready') && ws_ai_ready() && ws_ai_channel_allowed($channel)) {
        $ai = ws_approval_agent_ai_row();

        $out['ai'] = array('value' => 'ai', 'id' => 0, 'kind' => 'ai', 'handle' => '', 'name' => $ai['name'], 'app_id' => $ai['app_id']);
    }

    // Claude where it may be asked (claude.php).
    if (function_exists('ws_claude_ready') && ws_claude_ready() && ws_claude_channel_allowed($channel)) {
        $claude = ws_approval_agent_claude_row();

        $out['claude'] = array('value' => 'claude', 'id' => 0, 'kind' => 'claude', 'handle' => $claude['handle'], 'name' => $claude['name'], 'app_id' => $claude['app_id']);
    }

    return array_values($out);
}

/**
 * The agents the form offers: value, @handle, name and picture, nothing a
 * reader of the channel may not see.
 *
 * @param array        $channel
 * @param array[]|null $rows    ws_agent_reach_rows() of it, read when not given
 * @return array[] value, handle, name, avatar, avatar_kind or ai (ws_agent_face())
 */
function ws_approval_agent_choices($channel, $rows = null)
{
    if (!ws_approval_agents_ready()) {
        return array();
    }

    $out = array();

    foreach (ws_approval_agent_options($channel, $rows) as $option) {
        $row = ws_approval_agent_row($option['value']);
        $out[] = array(
            'value'  => $option['value'],
            'handle' => ws_approval_agent_choice_label($option),
            'name'   => $option['name'],
        ) + ws_agent_face((array) $row);
    }

    return $out;
}

/**
 * What the form's toggle reads for an agent: its @handle, or its name when
 * it has none (Pinegrap AI), never a bare @. Pure.
 *
 * @param array $option ws_approval_agent_options(): handle, name
 * @return string
 */
function ws_approval_agent_choice_label($option)
{
    $handle = (string) ($option['handle'] ?? '');

    return ($handle !== '') ? '@' . $handle : (string) ($option['name'] ?? '');
}

/**
 * The agents asked by one request, in the order they answered, the ones
 * still to answer last.
 *
 * @param int $approval_id
 * @return array[] agent, request_id, decision, note, decided_at
 */
function ws_approval_agents_of($approval_id)
{
    if (!ws_approval_agents_ready()) {
        return array();
    }

    return (array) db_items("SELECT agent, request_id, decision, note, decided_at FROM ws_approval_agents
        WHERE approval_id = '" . (int) $approval_id . "' ORDER BY decided_at = 0, decided_at, agent");
}

/**
 * The registry row behind a request value, Pinegrap AI's for ai, Claude's
 * for claude, or null.
 *
 * @param string $value agent:<id> | model:<id> | ai | claude
 * @return array|null
 */
function ws_approval_agent_row($value)
{
    if ((string) $value === 'ai') {
        return ws_approval_agent_ai_row();
    }

    if ((string) $value === 'claude') {
        return ws_approval_agent_claude_row();
    }

    $parts = explode(':', (string) $value);

    if ((count($parts) !== 2) || !function_exists('ws_agent')) {
        return null;
    }

    $row = ws_agent((int) $parts[1]);

    return (is_array($row) && (ws_agent_request_value($row) === (string) $value)) ? $row : null;
}

/**
 * How an agent asked is named in the result and on the card: its @handle,
 * or what it was when its row is gone (ws_agent_name_of_key()).
 *
 * @param string $value
 * @return string
 */
function ws_approval_agent_label($value)
{
    $row = ws_approval_agent_row($value);

    if ($row && ((string) $row['handle'] === '')) {
        return (string) $row['name'];
    }

    return $row ? '@' . (string) $row['handle'] : ws_agent_name_of_key($value);
}

/**
 * What an agent asked to approve is told in its brief, in English as the
 * rest of the brief. Pure.
 *
 * @param array $approval id, title, rule, closes_at
 * @param bool  $tool     answered in the site's run with the decide tool,
 *                        not over the API
 * @return string[]
 */
function ws_approval_agent_brief_lines($approval, $tool = false)
{
    $closes = (int) ($approval['closes_at'] ?? 0);
    $lines = array();

    $lines[] = 'You were asked to approve: "' . (string) ($approval['title'] ?? '') . '" (approval request ' . (int) ($approval['id'] ?? 0) . ').';
    $lines[] = ((string) ($approval['rule'] ?? 'any') === 'all')
        ? 'Everybody asked has to approve it; one refusal settles it.'
        : 'The first approval settles it; one refusal settles it too.';

    if ($closes > 0) {
        $lines[] = 'It closes on ' . gmdate('Y-m-d H:i', $closes) . ' UTC.';
    }

    $lines[] = $tool
        ? 'Answer with the decide tool, decision approve or reject, and a note saying why. Do not answer it with a message.'
        : 'Answer with POST /workspace/approvals/' . (int) ($approval['id'] ?? 0) . '/decide, decision approve or reject, and a note saying why. Do not answer it with a message.';

    return $lines;
}

/**
 * The ai_state a request that asks an agent to approve carries. Pure.
 *
 * @param array $approval id, title, rule, closes_at
 * @return string JSON
 */
function ws_approval_agent_request_state($approval)
{
    return (string) json_encode(array('approval' => array(
        'id'        => (int) ($approval['id'] ?? 0),
        'title'     => (string) ($approval['title'] ?? ''),
        'rule'      => (string) ($approval['rule'] ?? 'any'),
        'closes_at' => (int) ($approval['closes_at'] ?? 0),
    )), JSON_UNESCAPED_UNICODE);
}

/**
 * The approval a request asks its agent about, or null. Pure.
 *
 * @param array $row ws_ai_requests: ai_state
 * @return array|null
 */
function ws_approval_agent_request_of($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);

    return (is_array($state) && isset($state['approval']) && is_array($state['approval'])) ? $state['approval'] : null;
}

/**
 * Why an agent's request closes unanswered when its approval request
 * settles first.
 *
 * @return string
 */
function ws_approval_agent_settled_reason()
{
    return lang('The approval request was settled before this agent answered.');
}

/**
 * The requests of the agents still to answer, for the settle to close. Pure.
 *
 * @param array[] $rows ws_approval_agents_of(): agent, request_id, decision
 * @return array request id => agent value
 */
function ws_approval_agent_open_requests($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (((int) ($row['request_id'] ?? 0) > 0) && ((string) ($row['decision'] ?? '') === 'pending')) {
            $out[(int) $row['request_id']] = (string) $row['agent'];
        }
    }

    return $out;
}

/**
 * Takes the eye of an agent whose request closed off the approval message:
 * an application agent's own, Pinegrap AI's (which model assistants share)
 * or Claude's.
 *
 * @param string $value      agent:<id> | model:<id> | ai | claude
 * @param int    $message_id
 */
function ws_approval_agent_eye_off($value, $message_id)
{
    if ((int) $message_id <= 0) {
        return;
    }

    if ((($value === 'ai') || (strpos((string) $value, 'model:') === 0)) && function_exists('ws_ai_react')) {
        ws_ai_react((int) $message_id, '👀', false);
        return;
    }

    if (($value === 'claude') && function_exists('ws_claude_react')) {
        ws_claude_react((int) $message_id, '👀', false);
        return;
    }

    $row = ws_approval_agent_row($value);

    if ($row && ((string) $row['kind'] === 'app') && ((int) $row['app_id'] > 0) && function_exists('ws_agent_react')) {
        ws_agent_react((int) $row['app_id'], (int) $message_id, '👀', false);
        return;
    }

    ws_message_touch((int) $message_id);
}

/**
 * Closes the open requests of the agents an approval request asked, once it
 * settled whatever the outcome: no agent is left to answer, or a model to
 * spend tokens on, a request that is closed.
 *
 * @param array $approval the ws_approvals row
 * @return int how many were cancelled
 */
function ws_approval_agent_requests_close($approval)
{
    if (!ws_approval_agents_ready() || !function_exists('ws_agent_request_cancel')) {
        return 0;
    }

    $count = 0;

    foreach (ws_approval_agent_open_requests(ws_approval_agents_of((int) $approval['id'])) as $request_id => $value) {
        if (ws_agent_request_cancel($request_id, ws_approval_agent_settled_reason())) {
            ws_approval_agent_eye_off($value, (int) $approval['message_id']);
            $count++;
        }
    }

    return $count;
}

/**
 * Asks the agents of a new request: one row each, and a request in its
 * queue made at once under the brakes, hung on the request's message.
 *
 * @param array    $viewer
 * @param array    $channel
 * @param array    $approval the ws_approvals row
 * @param string[] $agents   ws_approval_agents_clean() values, checked already
 * @return string[] the values asked: the message's own tags skip them,
 *                  a brake that held a request back included
 */
function ws_approval_agents_ask($viewer, $channel, $approval, $agents)
{
    $asked = array();

    if (empty($agents) || !ws_approval_agents_ready()) {
        return $asked;
    }

    $state = ws_approval_agent_request_state($approval);
    $message = ws_message($approval['message_id']);
    $body = $message ? ws_tokens_normalise((string) $message['body']) : '';

    foreach ($agents as $value) {
        $asked[] = (string) $value;

        db("INSERT IGNORE INTO ws_approval_agents (approval_id, agent) VALUES ('" . (int) $approval['id'] . "', '" . e($value) . "')");

        // Followed mode: the agent is asked by name, whatever its wake rule.
        // Pinegrap AI and Claude have queues of their own; the request is
        // given the approval once made.
        if (($value === 'ai') || ($value === 'claude')) {
            $queued = ($value === 'ai')
                ? ws_ai_after_send($viewer, $channel, (int) $approval['message_id'], $body, true)
                : ws_claude_after_send($viewer, $channel, (int) $approval['message_id'], $body, true);
            $made = $queued ? array($value) : array();

            if ($queued) {
                db("UPDATE ws_ai_requests SET ai_state = '" . e($state) . "'
                    WHERE agent = '" . e($value) . "' AND message_id = '" . (int) $approval['message_id'] . "' AND status = 'queued' ORDER BY id DESC LIMIT 1");
            } else {
                // Followed mode asks silently: the channel is told the
                // assistant was not asked, so nobody waits for its answer.
                ws_approval_agent_not_asked($channel, $value);
            }
        } else {
            $made = ws_agent_after_send($viewer, $channel, (int) $approval['message_id'], $body, $value, false, array('state' => $state));
        }

        if (in_array($value, $made, true)) {
            $request_id = (int) db_value("SELECT MAX(id) FROM ws_ai_requests
                WHERE agent = '" . e($value) . "' AND message_id = '" . (int) $approval['message_id'] . "'");

            db("UPDATE ws_approval_agents SET request_id = '" . $request_id . "'
                WHERE approval_id = '" . (int) $approval['id'] . "' AND agent = '" . e($value) . "'");
        }
    }

    return $asked;
}

/**
 * The asker's limit for Pinegrap AI or Claude, reached: the limit's own
 * sentence, or '' while a request can still be made (and for any other
 * agent, which the registry's brakes hold). Pure.
 *
 * @param string $value   ws_approval_agents_clean() value
 * @param int    $waiting the asker's requests to it queued, sent or running
 * @param int    $limit   WS_AI_PER_PERSON or WS_CLAUDE_PER_PERSON
 * @return string
 */
function ws_approval_agent_limit_error($value, $waiting, $limit)
{
    if ((int) $waiting < (int) $limit) {
        return '';
    }

    if ($value === 'ai') {
        return lang(array('string' => 'Pinegrap AI already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => (int) $limit));
    }

    if ($value === 'claude') {
        return lang(array('string' => 'Claude already has {var:1} requests of yours waiting. Please wait for those to be answered.', 'vars' => (int) $limit));
    }

    return '';
}

/**
 * Whether the asker's limit keeps Pinegrap AI or Claude from being asked
 * to approve: the counts ws_ai_after_send() and ws_claude_after_send() read.
 *
 * @param array  $viewer the asker
 * @param string $value  ws_approval_agents_clean() value
 * @return string the refusal, '' when it can be asked
 */
function ws_approval_agent_limit_problem($viewer, $value)
{
    if ((($value !== 'ai') && ($value !== 'claude')) || !function_exists('ws_ai_agent_where')) {
        return '';
    }

    $limit = ($value === 'ai')
        ? (defined('WS_AI_PER_PERSON') ? WS_AI_PER_PERSON : 5)
        : (defined('WS_CLAUDE_PER_PERSON') ? WS_CLAUDE_PER_PERSON : 5);
    $waiting = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')" . ws_ai_agent_where($value));

    return ws_approval_agent_limit_error($value, $waiting, $limit);
}

/**
 * Pinegrap AI or Claude asked to approve but no request made (its limit
 * filled, or it went out of reach, after the check): a line in the channel
 * says so.
 *
 * @param array  $channel
 * @param string $value ai | claude
 */
function ws_approval_agent_not_asked($channel, $value)
{
    $name = ($value === 'claude') ? 'Claude' : 'Pinegrap AI';

    ws_message_system((int) $channel['id'], lang(array('string' => '{var:1} could not be asked to approve this request and will not answer it.', 'vars' => $name)));
}

/**
 * Whether an agent may give this answer: the checks of
 * ws_approval_agent_decide(), writing nothing, so that a dry run meets the
 * same refusals.
 *
 * @param array       $agent    the ws_agents row
 * @param array       $approval
 * @param string      $decision approve | reject
 * @param string|null $note
 * @return array ok, error, expired, outcome
 */
function ws_approval_agent_decide_check($agent, $approval, $decision, $note = null)
{
    $fail = function ($error, $expired = false) {
        return array('ok' => false, 'error' => $error, 'expired' => $expired);
    };
    $value = ws_approval_agent_value($agent);

    if (!in_array($decision, array('approve', 'reject'), true)) {
        return $fail(lang('Invalid request.'));
    }

    if ((int) $approval['closed_at'] > 0) {
        return $fail(ws_approval_closed_error($approval));
    }

    if (((int) $approval['closes_at'] > 0) && ((int) $approval['closes_at'] <= time())) {
        return $fail(ws_approval_closed_error($approval), true);
    }

    $answer = ws_approval_agents_ready() ? db_item("SELECT decision FROM ws_approval_agents
        WHERE approval_id = '" . (int) $approval['id'] . "' AND agent = '" . e($value) . "'") : null;

    if (($value === '') || !is_array($answer)) {
        return $fail(lang('You were not asked to approve this.'));
    }

    if ((string) $answer['decision'] !== 'pending') {
        return $fail(lang('You have already answered.'));
    }

    $message = ws_message($approval['message_id']);

    if (!$message || ((int) $message['deleted_at'] > 0)) {
        return $fail(lang('That approval request could not be found.'));
    }

    if (function_exists('ws_message_in_past') && ws_message_in_past($message)) {
        return $fail(lang('This message is in an earlier version of the conversation, which is kept as it was.'));
    }

    if (!ws_approval_agent_may_answer((int) $agent['app_id'], ws_message_app_id($approval['message_id']))) {
        return $fail(lang('An agent cannot answer an approval request it asked for.'));
    }

    // Still active and still allowed in the channel.
    $channel = ws_channel($approval['channel_id']);
    $allowed = $channel ? array_column(ws_approval_agent_options($channel), 'value') : array();

    if (!in_array($value, $allowed, true)) {
        return $fail(lang('The agent may no longer answer in that channel.'));
    }

    // An approval box that asks for an answer gets it with the approval.
    if (($note !== null) && ($decision === 'approve')) {
        $asked = ws_approval_answers_asked(array((int) $approval['id']));
        $problem = ws_approval_answer_problem($asked[(int) $approval['id']]['answer'] ?? 'none', $decision, mb_substr((string) $note, 0, 255));

        if ($problem !== '') {
            return $fail($problem);
        }
    }

    $decisions = ws_approval_decisions($approval['id']);
    $decisions['agent:' . $value] = ($decision === 'approve') ? 'approved' : 'rejected';

    return array('ok' => true, 'error' => '', 'expired' => false,
        'outcome' => ws_approval_outcome($approval['rule'], array_values($decisions), time(), (int) $approval['closes_at']));
}

/**
 * One agent's answer: approve or reject, with a note. Its request in the
 * queue is closed with it.
 *
 * @param array  $agent    the ws_agents row
 * @param array  $approval
 * @param string $decision approve | reject
 * @param string $note
 * @return array ok, error
 */
function ws_approval_agent_decide($agent, $approval, $decision, $note = '')
{
    $checked = ws_approval_agent_decide_check($agent, $approval, $decision, (string) $note);

    if (!$checked['ok']) {
        if ($checked['expired']) {
            ws_approval_evaluate($approval);
        }

        return array('ok' => false, 'error' => $checked['error']);
    }

    $value = ws_approval_agent_value($agent);
    $note = ws_approval_agent_note_clean($note);
    $now = time();

    // Pending first, so an answer sent twice counts once.
    db("UPDATE ws_approval_agents SET decision = '" . (($decision === 'approve') ? 'approved' : 'rejected') . "',
            note = '" . e($note) . "', decided_at = '" . $now . "'
        WHERE approval_id = '" . (int) $approval['id'] . "' AND agent = '" . e($value) . "' AND decision = 'pending'");

    if (mysqli_affected_rows(db::$con) < 1) {
        return array('ok' => false, 'error' => lang('You have already answered.'));
    }

    $request_id = (int) db_value("SELECT request_id FROM ws_approval_agents
        WHERE approval_id = '" . (int) $approval['id'] . "' AND agent = '" . e($value) . "'");

    if ($request_id > 0) {
        db("UPDATE ws_ai_requests SET status = 'answered', answered_at = '" . $now . "',
                claimed_at = IF(claimed_at = 0, '" . $now . "', claimed_at), error = ''
            WHERE id = '" . $request_id . "' AND status IN ('queued', 'sent', 'running')");
    }

    ws_message_touch($approval['message_id']);
    ws_approval_evaluate($approval, 0);

    return array('ok' => true, 'error' => '');
}

/**
 * An agent's note as it is kept: one line of at most 255 characters that
 * mentions nobody, since the result line quotes it in the asker's name
 * (ws_approval_note_unmentioned()). Pure.
 *
 * @param string $note
 * @return string
 */
function ws_approval_agent_note_clean($note)
{
    return mb_substr(trim(preg_replace('/\s+/u', ' ', ws_approval_note_unmentioned((string) $note))), 0, 255);
}

/**
 * The agents asked, as the card lists them after the people.
 *
 * @param int[] $approval_ids
 * @return array approval id => array[] (the card's entry)
 */
function ws_approval_agents_card($approval_ids)
{
    $ids = array_values(array_filter(array_map('intval', (array) $approval_ids)));

    if (empty($ids) || !ws_approval_agents_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_approval_agents WHERE approval_id IN (" . implode(',', $ids) . ")
        ORDER BY decided_at = 0, decided_at, agent") as $row) {
        $agent = ws_approval_agent_row($row['agent']);

        $out[(int) $row['approval_id']][] = array(
            'id'       => 0,
            'agent'    => true,
            'value'    => (string) $row['agent'],
            'name'     => ($agent && ((string) $agent['name'] !== '')) ? (string) $agent['name'] : ws_agent_name_of_key($row['agent']),
            'handle'   => ($agent && ((string) $agent['handle'] !== '')) ? '@' . (string) $agent['handle'] : '',
            'icon'     => 'bi-robot',
            'decision' => (string) $row['decision'],
            'note'     => (string) $row['note'],
            'time'     => ((int) $row['decided_at'] > 0) ? ws_time_label($row['decided_at']) : '',
        ) + ws_agent_face((array) $agent);
    }

    return $out;
}

/**
 * The agent a request in the site's own run answers as: Pinegrap AI or a
 * model assistant; null for any other request.
 *
 * @param array $row ws_ai_requests: agent
 * @return array|null
 */
function ws_approval_agent_run_agent($row)
{
    $value = (string) ($row['agent'] ?? '');

    if (($value !== 'ai') && (strpos($value, 'model:') !== 0)) {
        return null;
    }

    return ws_approval_agent_row($value);
}

/**
 * The tool the site's run answers an approval request with, in place of
 * answer: the decision and why. Pure.
 *
 * @return array an OpenAI-style function tool
 */
function ws_approval_agent_decide_tool()
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'decide',
        'description' => 'Approve or reject the approval request you were asked, once, at the end. This is your whole answer: no message is written.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'decision' => array('type' => 'string', 'enum' => array('approve', 'reject')),
            'note'     => array('type' => 'string', 'description' => 'Why, in a sentence, in the language of the request. When the request asks for an answer (a text or a number), the approval carries that answer here.'),
        ), 'required' => array('decision', 'note')),
    ));
}

/**
 * The decide tool of the site's run (ws_ai_step()): records the answer of
 * the agent the request was made for through ws_approval_agent_decide(),
 * which also closes the request. An approval request closed before the
 * answer ends the run at once: its request is cancelled, nothing is written
 * under the approval and no more steps are spent.
 *
 * @param array $row  ws_ai_requests
 * @param array $args decision, note
 * @return string '' once recorded or ended, else why not
 */
function ws_approval_agent_run_decide($row, $args)
{
    $asked = ws_approval_agent_request_of($row);
    $approval = $asked ? ws_approval((int) ($asked['id'] ?? 0)) : null;
    $agent = ws_approval_agent_run_agent($row);

    if (!$approval || !$agent) {
        return lang('That approval request could not be found.');
    }

    $result = ws_approval_agent_decide($agent, $approval, strtolower(trim((string) ($args['decision'] ?? ''))), (string) ($args['note'] ?? ''));

    if ($result['ok']) {
        return '';
    }

    // Settled meanwhile (an expired one is settled by the refusal itself).
    $approval = ws_approval((int) $approval['id']);

    if ($approval && ((int) $approval['closed_at'] > 0)) {
        if (function_exists('ws_agent_request_cancel') && ws_agent_request_cancel((int) $row['id'], ws_approval_agent_settled_reason())) {
            ws_approval_agent_eye_off((string) $row['agent'], (int) $approval['message_id']);
        }

        return '';
    }

    return (string) $result['error'];
}
