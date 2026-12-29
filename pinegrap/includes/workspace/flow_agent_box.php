<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the flows part of the agents' risk tiers.
 *
 * The "Ask an agent" box (kind agent): it writes its prompt, filled with the
 * run's values, in a channel where a registry agent (an application or a
 * model agent, agents.php) is allowed, naming the agent, so the message
 * wakes it under every wake rule (ws_agent_after_send()) within the depth
 * and hourly brakes. The box waits on the request that message made
 * (agent:<request id>) and gives the boxes after it the agent's answer. The
 * agent answers on its own route, with its own tier: what it changes is
 * applied or proposed as in the channel (agent_tiers.php). An answer or a
 * failure settles the box at once (ws_step_agent_request_closed()); the
 * hourly look settles what was missed, and no answer by the box's deadline
 * leaves on failed.
 *
 * A run started by an agent: an application agent may start a run of a flow
 * only in a channel where it is allowed and only when every box of the flow
 * is within the tier it is allowed there (ws_flow_graph_tier()). Reading
 * and messages are tier 1, a reversible record change (a task, a table
 * row, an approval asked) tier 2, and anything that cannot be taken back
 * (an e-mail, a webhook, an MCP tool, another flow or scheduled action
 * started, a change box's deletion or money) tier 3.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The characters of the box's prompt, and of the answer it keeps. */
define('WS_STEP_AGENT_PROMPT_MAX', 4000);
define('WS_STEP_AGENT_ANSWER_MAX', 8000);

/** Hours the box waits for an answer: by default, and at most. */
define('WS_STEP_AGENT_CLOSES_DEFAULT', 24);
define('WS_STEP_AGENT_CLOSES_MAX', 720);

/* ---------------------------------------------------------------------------
   The box
   --------------------------------------------------------------------------- */

/**
 * The settings, as the box keeps them. Pure.
 *
 * @param array $config
 * @return array agent_id, channel_id, prompt, closes_in
 */
function ws_step_agent_normalize($config)
{
    $number = function ($value) {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) ? max(0, (int) $value) : 0;
    };
    $closes_in = $config['closes_in'] ?? '';

    return array(
        'agent_id'   => $number($config['agent_id'] ?? 0),
        'channel_id' => $number($config['channel_id'] ?? 0),
        'prompt'     => ws_flow_lines($config['prompt'] ?? '', WS_STEP_AGENT_PROMPT_MAX),
        'closes_in'  => (is_bool($closes_in) || !is_numeric($closes_in)) ? WS_STEP_AGENT_CLOSES_DEFAULT : max(1, min(WS_STEP_AGENT_CLOSES_MAX, (int) $closes_in)),
    );
}

/**
 * What the box still lacks, in sentences: the agent, the channel it is
 * asked in and the prompt. Pure.
 *
 * @param array  $config ws_step_agent_normalize()
 * @param string $name   the box's name in the sentences
 * @return string[]
 */
function ws_step_agent_problems($config, $name)
{
    $problems = array();

    if ((int) $config['agent_id'] <= 0) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the agent it asks.', 'vars' => $name));
    }

    if ((int) $config['channel_id'] <= 0) {
        $problems[] = lang(array('string' => 'The box {var:1} needs the channel the agent is asked in.', 'vars' => $name));
    }

    if (trim($config['prompt']) === '') {
        $problems[] = lang(array('string' => 'The box {var:1} needs the prompt that says what to ask.', 'vars' => $name));
    }

    return $problems;
}

/**
 * The message that asks the agent: its @handle first, so it wakes the agent
 * whatever its wake rule, then the filled prompt. Pure.
 *
 * @param string $handle
 * @param string $prompt filled
 * @param int    $max    the longest message
 * @return string
 */
function ws_step_agent_message($handle, $prompt, $max)
{
    return mb_substr('@' . (string) $handle . ' ' . trim((string) $prompt), 0, max(1, (int) $max));
}

/**
 * The message cut to the longest a message may be, once its typed mentions
 * are tags (ws_mentions_typed_channel() makes "@handle" the longer
 * "<@app:N>", so a message cut before that can grow past the limit). A tag
 * the cut leaves half written is dropped. Pure.
 *
 * @param string $body tags normalised and typed
 * @param int    $max
 * @return string
 */
function ws_step_agent_fit($body, $max)
{
    $body = (string) $body;
    $max = max(1, (int) $max);

    if (mb_strlen($body) <= $max) {
        return $body;
    }

    return rtrim((string) preg_replace('/<[@#][a-z_]*(?::[0-9]*)?$/', '', mb_substr($body, 0, $max)));
}

/**
 * The answer the box gives: the agent's message without the mention of the
 * person it answered, which the answer route puts first. Pure.
 *
 * @param string $body
 * @param int    $requested_by
 * @return string
 */
function ws_step_agent_answer_text($body, $requested_by)
{
    $body = trim((string) $body);
    $mention = '<@user:' . (int) $requested_by . '>';

    if (strpos($body, $mention) === 0) {
        $body = ltrim(substr($body, strlen($mention)));
    }

    return mb_substr($body, 0, WS_STEP_AGENT_ANSWER_MAX);
}

/**
 * The key a box waits on: the request its message made. Pure.
 *
 * @param int $request_id
 * @return string
 */
function ws_step_agent_key($request_id)
{
    return 'agent:' . (int) $request_id;
}

/**
 * The request a wait key names, 0 for another key. Pure.
 *
 * @param string $key
 * @return int
 */
function ws_step_agent_key_request($key)
{
    return preg_match('/^agent:([1-9][0-9]{0,9})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/**
 * When the box stops waiting: its claim and its hours. Pure.
 *
 * @param array $config ws_step_agent_normalize()
 * @param int   $since  the box's claimed_at
 * @return int
 */
function ws_step_agent_deadline($config, $since)
{
    return (int) $since + (int) $config['closes_in'] * 3600;
}

/**
 * How a closed request settles the box. An answer is done, with its words
 * (none when the agent said no answer was needed); a failure leaves on
 * failed where an arrow leaves on it, else the box fails; a request still
 * open settles nothing (null). Pure.
 *
 * @param array       $request       ws_ai_requests (status, error)
 * @param string|null $answer        the answer's words, null for no message
 * @param int         $reply_id      the answer's message
 * @param bool        $failed_routed an arrow leaves the box on failed
 * @param string      $handle '' when the agent is gone
 * @return array|null status, outcome, said, data
 */
function ws_step_agent_settlement($request, $answer, $reply_id, $failed_routed, $handle)
{
    $status = (string) ($request['status'] ?? '');
    $handle = (string) $handle;

    if ($status === 'answered') {
        if ($answer === null) {
            $said = ($handle === '') ? lang('The agent saw nothing to answer.') : lang(array('string' => '@{var:1} saw nothing to answer.', 'vars' => $handle));
        } else {
            $said = ($handle === '') ? lang('The agent answered.') : lang(array('string' => '@{var:1} answered.', 'vars' => $handle));
        }

        return array(
            'status'  => 'done',
            'outcome' => 'done',
            'said'    => $said,
            'data'    => array('answer' => (string) $answer, 'message_id' => ((int) $reply_id > 0) ? (int) $reply_id : null),
        );
    }

    if (in_array($status, array('failed', 'cancelled'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
        $error = trim(ws_fail_said($request));

        return array(
            'status'  => $failed_routed ? 'done' : 'failed',
            'outcome' => 'failed',
            'said'    => trim((($handle === '') ? lang('The agent could not answer.') : lang(array('string' => '@{var:1} could not answer.', 'vars' => $handle))) . ' ' . $error),
            'data'    => array('answer' => null, 'message_id' => null),
        );
    }

    return null;
}

/**
 * Did the request close after the box's deadline? Its answer, or its
 * failure, then counts as no answer within the box's hours, whether it or
 * the hourly look comes first. A request with no closing time kept is taken.
 * Pure.
 *
 * @param array $request  ws_ai_requests (status, answered_at)
 * @param int   $deadline ws_step_agent_deadline()
 * @return bool
 */
function ws_step_agent_late($request, $deadline)
{
    $closed = (int) ($request['answered_at'] ?? 0);

    return in_array((string) ($request['status'] ?? ''), array('answered', 'failed', 'cancelled'), true)
        && ($closed > 0) && ws_step_agent_past_deadline($closed, $deadline);
}

/**
 * Is a moment past the box's deadline? The deadline's own second is still
 * in time, for an answer and for the hourly look alike. Pure.
 *
 * @param int $moment   Unix seconds
 * @param int $deadline ws_step_agent_deadline()
 * @return bool
 */
function ws_step_agent_past_deadline($moment, $deadline)
{
    return (int) $moment > (int) $deadline;
}

/**
 * A waiting box whose agent gave no answer within its hours failed: it
 * tries again while it is set to, else it leaves on failed.
 *
 * @param array $step    ws_flow_run_steps row, waiting
 * @param array $config  ws_step_agent_normalize()
 * @param array $request ws_ai_requests
 * @return bool whether the box settled or waits for its next try
 */
function ws_step_agent_timeout($step, $config, $request)
{
    return ws_step_agent_failed($step, $request,
        lang(array('string' => 'The agent gave no answer within {var:1} hours.', 'vars' => $config['closes_in'])),
        array('answer' => null, 'message_id' => null));
}

/**
 * The failure of a waiting box (ws_flow_step_fail()). The agent is asked
 * again only where nothing it did can be done twice
 * (ws_flow_again_request()).
 *
 * @param array  $step    ws_flow_run_steps row, waiting
 * @param array  $request ws_ai_requests
 * @param string $said
 * @param array  $data
 * @return bool whether the box settled or waits for its next try
 */
function ws_step_agent_failed($step, $request, $said, $data)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');

    return ws_flow_step_fail($step, 'waiting', $said, $data, function () use ($request) {
        return ws_flow_again_sentence(ws_flow_again_request($request));
    });
}

/**
 * An agent the box may ask: an active application or model agent of the
 * registry, null for any other.
 *
 * @param int $agent_id
 * @return array|null
 */
function ws_step_agent_row($agent_id)
{
    if (((int) $agent_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $agent_id . "' AND status = 'active' AND kind IN ('app', 'model')");

    return is_array($row) ? $row : null;
}

/**
 * An agent's handle, whatever its status: the box names the agent it asked
 * although it was paused while the box waited. '' once it is deleted.
 *
 * @param int $agent_id
 * @return string
 */
function ws_step_agent_handle($agent_id)
{
    if (((int) $agent_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return '';
    }

    return (string) db_value("SELECT handle FROM ws_agents WHERE id = '" . (int) $agent_id . "'");
}

/**
 * The agents a box may ask in a channel: the active ones allowed there.
 *
 * @param int $channel_id
 * @return int[] agent ids
 */
function ws_step_agent_channel_ids($channel_id)
{
    return array_map(function ($row) {
        return (int) $row['id'];
    }, function_exists('ws_agent_channel_rows') ? ws_agent_channel_rows((int) $channel_id) : array());
}

/**
 * Checks the box with somebody's rights: as it is published, and again as it
 * runs. The agent is active, it is allowed in the channel, and the person
 * may write there.
 *
 * @param array $viewer
 * @param array $config
 * @return array ok, error, paused, action
 */
function ws_step_agent_check($viewer, $config)
{
    $config = ws_step_agent_normalize($config);
    $problems = ws_step_agent_problems($config, lang('Ask an agent'));
    $fail = function ($error) {
        return array('ok' => false, 'error' => (string) $error, 'paused' => false, 'action' => null);
    };

    if (!empty($problems)) {
        return $fail($problems[0]);
    }

    $agent = ws_step_agent_row($config['agent_id']);

    if (!$agent) {
        return $fail(ws_flow_list_refusal($viewer, 'agents', (int) $config['agent_id']) ?: lang('That agent is not there or is paused.'));
    }

    $channel = ws_channel($config['channel_id']);

    // An agent the box may ask in no channel at all is said as the list of
    // agents says it; else the channel is what does not fit.
    if (!$channel || !ws_can_post_channel($viewer, $channel)) {
        return $fail(ws_flow_list_refusal($viewer, 'agents', (int) $agent['id']) ?: lang('You cannot post in that channel.'));
    }

    if (!in_array((int) $agent['id'], ws_step_agent_channel_ids((int) $channel['id']), true)) {
        return $fail(ws_flow_list_refusal($viewer, 'agents', (int) $agent['id']) ?: lang(array('string' => '@{var:1} is not allowed in #{var:2}.', 'vars' => array((string) $agent['handle'], (string) $channel['name']))));
    }

    return array('ok' => true, 'error' => '', 'paused' => false, 'action' => array(
        'type'         => 'agent',
        'handle'       => (string) $agent['handle'],
        'channel_name' => (string) $channel['name'],
    ) + $config);
}

/**
 * What the box does, in words, for a try. Nothing is sent in a try.
 *
 * @param array $action ws_step_agent_check()
 * @return string
 */
function ws_step_agent_text($action)
{
    return lang(array('string' => 'Asks @{var:1} in #{var:2} and waits for its answer.', 'vars' => array((string) ($action['handle'] ?? ''), (string) ($action['channel_name'] ?? ''))));
}

/**
 * Was the run started by a guest's message (workspace.guest.message)? Its
 * Ask an agent box asks nobody: nothing a guest does makes a request for an
 * agent (decisions-made-workspace-24). Pure.
 *
 * @param array $context ws_flow_run_context()
 * @return bool
 */
function ws_step_agent_guest_started($context)
{
    return (string) ($context['event'] ?? '') === 'workspace.guest.message';
}

/**
 * A box this request claimed asks its agent: the message goes in the
 * channel in the owner's name, and the box waits on the request it made.
 * A message that made no request (a brake held, the agent was taken out of
 * the channel) fails the box at once (ws_flow_step_fail()).
 *
 * @param array $step    ws_flow_run_steps row, running
 * @param array $owner   the flow's owner
 * @param array $action  ws_step_agent_check(), its prompt filled
 */
function ws_step_agent_ask($step, $owner, $action)
{
    $agent = ws_step_agent_row($action['agent_id']);
    $channel = ws_channel($action['channel_id']);
    $fail = function ($said) use ($step) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');
        ws_flow_step_fail($step, 'running', $said);
    };

    if (!$agent || !$channel) {
        $fail(lang('That agent is not there or is paused.'));
        return;
    }

    // Cut once the typed mentions are tags, as ws_message_send() keeps them.
    $body = ws_step_agent_fit(ws_mentions_typed_channel(ws_tokens_normalise(
        ws_step_agent_message($agent['handle'], (string) $action['prompt'], PHP_INT_MAX)), $channel), WS_MESSAGE_MAX);
    $sent = ws_message_send($owner, $channel, $body, array('app_id' => 0, 'unattended' => true));

    if (!$sent['ok']) {
        $fail(lang(array('string' => 'Could not write in #{var:1}: {var:2}', 'vars' => array($channel['name'], $sent['error']))));
        return;
    }

    // ws_message_send() only writes the message; the composer's Send asks
    // the assistants afterwards. The box wakes its own agent alone (within
    // the depth and hourly brakes), so a value filled into the prompt that
    // tags another assistant asks nobody else.
    if (function_exists('ws_agent_after_send')) {
        ws_agent_after_send($owner, $channel, (int) $sent['message_id'], $body, ws_agent_request_value($agent), false, array('flow' => true));
    }

    $request_id = (int) db_value("SELECT id FROM ws_ai_requests
        WHERE message_id = '" . (int) $sent['message_id'] . "' AND agent = '" . e(ws_agent_request_value($agent)) . "'
        ORDER BY id DESC LIMIT 1");

    if ($request_id <= 0) {
        $fail(lang(array('string' => '@{var:1} was not woken; see the channel for why.', 'vars' => (string) $agent['handle'])));
        return;
    }

    $key = ws_step_agent_key($request_id);
    $now = time();
    $config = ws_step_agent_normalize($action);
    $look = min($now + WS_FLOW_RECHECK, ws_step_agent_deadline($config, (int) ($step['claimed_at'] ?? $now)));
    $said = lang(array('string' => '@{var:1} was asked; the box waits for its answer.', 'vars' => (string) $agent['handle']));

    db("UPDATE ws_flow_run_steps SET effect = '" . e($key) . "', status = 'waiting',
            wait_event = '', wait_key = '" . e($key) . "', wake_at = '" . (int) $look . "',
            result = '" . e(ws_flow_result_pack($said, array('message_id' => (int) $sent['message_id']) + ws_flow_earlier_kept($step))) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'running'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return;
    }

    ws_flow_run_refresh((int) $step['run_id']);
    ws_flow_run_announce_waiting((int) $step['id'], $key);

    // An answer quicker than this request (a model agent on a fast loop).
    ws_step_agent_request_closed($request_id);
}

/**
 * Settles the box waiting on a request once the request is closed: called
 * where an agent answers or fails, and by the box's hourly look.
 *
 * @param int $request_id
 * @return bool whether a box settled
 */
function ws_step_agent_request_closed($request_id)
{
    if (((int) $request_id <= 0) || !function_exists('ws_flows_ready') || !ws_flows_ready()) {
        return false;
    }

    $step = db_item("SELECT * FROM ws_flow_run_steps
        WHERE status = 'waiting' AND wait_event = '' AND wait_key = '" . e(ws_step_agent_key($request_id)) . "' LIMIT 1");

    return is_array($step) ? ws_step_agent_settle($step) : false;
}

/**
 * Settles one waiting box from its request: a run that ended lets it go, a
 * closed request gives its answer or its failure.
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether the box settled
 */
function ws_step_agent_settle($step)
{
    $run = ws_flow_run($step['run_id']);

    if (!$run) {
        return false;
    }

    if (!ws_flow_run_open($run['status'])) {
        return ws_flow_step_settle($step, 'waiting', 'skipped', '', lang('Not reached in this run.'));
    }

    $request = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . ws_step_agent_key_request($step['wait_key']) . "'");

    if (!is_array($request)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');

        return ws_flow_step_fail($step, 'waiting', lang('The request to the agent is gone.'), array(), ws_flow_again_sentence('unknown'));
    }

    $graph = ws_flow_run_graph($run);
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $config = ws_step_agent_normalize($node['config'] ?? array());

    if (ws_step_agent_late($request, ws_step_agent_deadline($config, (int) $step['claimed_at']))) {
        return ws_step_agent_timeout($step, $config, $request);
    }

    $handle = ws_step_agent_handle((int) ($node['config']['agent_id'] ?? 0));
    $reply_id = (int) ($request['reply_message_id'] ?? 0);
    $reply = ($reply_id > 0) ? ws_message($reply_id) : null;
    $answer = $reply ? ws_step_agent_answer_text((string) $reply['body'], (int) $request['requested_by']) : null;
    $end = ws_step_agent_settlement($request, $answer, $reply_id, ws_flow_outcome_routed($graph, $step['node_id'], 'failed'), $handle);

    if ($end && ($end['outcome'] === 'failed')) {
        return ws_step_agent_failed($step, $request, $end['said'], $end['data']);
    }

    return $end ? ws_flow_step_settle($step, 'waiting', $end['status'], $end['outcome'], $end['said'], $end['data']) : false;
}

/**
 * The hourly look at a waiting box: a closed request settles it; past its
 * deadline it fails (ws_step_agent_timeout()); else its next look, no later
 * than the deadline.
 *
 * @param array $step ws_flow_run_steps row, waiting
 * @return bool whether the box settled
 */
function ws_step_agent_recheck($step)
{
    if (ws_step_agent_settle($step)) {
        return true;
    }

    $run = ws_flow_run($step['run_id']);

    if (!$run || !ws_flow_run_open($run['status'])) {
        return false;
    }

    $graph = ws_flow_run_graph($run);
    $node = ws_flow_graph_node($graph, $step['node_id']);
    $config = ws_step_agent_normalize($node['config'] ?? array());
    $deadline = ws_step_agent_deadline($config, (int) $step['claimed_at']);
    $now = time();

    if (ws_step_agent_past_deadline($now, $deadline)) {
        $request = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . ws_step_agent_key_request($step['wait_key']) . "'");

        // One gone since it was looked at is told at the next look.
        return is_array($request) && ws_step_agent_timeout($step, $config, $request);
    }

    // The last look comes the second after the deadline, when it has passed.
    db("UPDATE ws_flow_run_steps SET wake_at = '" . min($now + WS_FLOW_RECHECK, $deadline + 1) . "'
        WHERE id = '" . (int) $step['id'] . "' AND status = 'waiting'" . ws_flow_step_same_wait($step, 'waiting'));

    return false;
}

/**
 * The agents the box's form offers a flow's owner: the active ones allowed
 * in a channel the owner may write in, each with those channels' ids.
 *
 * @param array $viewer
 * @return array[] id, handle, name, channel_ids
 */
function ws_step_agent_form_list($viewer)
{
    if (!function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT a.id, a.handle, a.name, ca.channel_id
        FROM ws_channel_agents ca
        INNER JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.allowed = 1 AND a.status = 'active' AND a.kind IN ('app', 'model')
        ORDER BY a.handle, ca.channel_id");
    $out = array();
    $postable = array();

    foreach ($rows as $row) {
        $channel_id = (int) $row['channel_id'];

        if (!isset($postable[$channel_id])) {
            $channel = ws_channel($channel_id);
            $postable[$channel_id] = $channel && ws_can_post_channel($viewer, $channel);
        }

        if (!$postable[$channel_id]) {
            continue;
        }

        $id = (int) $row['id'];

        if (!isset($out[$id])) {
            $out[$id] = array('id' => $id, 'handle' => (string) $row['handle'], 'name' => (string) $row['name'], 'channel_ids' => array());
        }

        $out[$id]['channel_ids'][] = $channel_id;
    }

    return array_values($out);
}

/* ---------------------------------------------------------------------------
   Runs started by an agent
   --------------------------------------------------------------------------- */

/**
 * The tier of every kind of box but a change box, whose change says it
 * (ws_flow_box_tier()). A kind not listed is tier 3, so nothing new runs in
 * an agent's name before it is classed. Starts are 1 (any kind that starts
 * a flow). Pure.
 *
 * @return array kind => tier
 */
function ws_flow_box_tiers()
{
    $tiers = array();

    foreach (array('manual', 'end', 'condition', 'split', 'delay', 'for_each', 'for_each_end', 'constants', 'value',
        'post', 'notify', 'report', 'checkin', 'web_check', 'row_get', 'rows_get', 'record_get', 'records_find', 'list_records', 'ai', 'agent', 'assist') as $kind) {
        $tiers[$kind] = WS_TIER_READ;
    }

    foreach (array('task', 'task_open', 'row_add', 'row_set', 'approval', 'lead', 'set_variable', 'write_post') as $kind) {
        $tiers[$kind] = WS_TIER_REVERSIBLE;
    }

    // A contact put into a group can start the group's "joined" campaign
    // mail, which no take-out calls back.
    foreach (array('email', 'sms', 'whatsapp', 'task_digest', 'webhook', 'mcp', 'start_action', 'start_flow', 'contact_group') as $kind) {
        $tiers[$kind] = WS_TIER_IRREVERSIBLE;
    }

    return $tiers;
}

/**
 * The tier of one box: a start is 1, a change box its change's
 * (ws_change_tier(): a deletion, money, an order's status or a stock count
 * is 3), an assistant box by what its job may write
 * (ws_flow_assist_box_tier()), a summary mailed to addresses 3, a post put
 * on the site at once 3, any other its kind's. Pure but for the catalogues.
 *
 * @param array      $node  kind, config
 * @param array|null $types ws_change_types(), read when null
 * @return int
 */
function ws_flow_box_tier($node, $types = null)
{
    $kind = (string) ($node['kind'] ?? '');
    $info = ws_flow_kinds()[$kind] ?? null;

    if ($info && !empty($info['trigger'])) {
        return WS_TIER_READ;
    }

    $config = is_array($node['config'] ?? null) ? $node['config'] : array();

    if ($kind === 'change') {
        $fields = is_array($config['fields'] ?? null) ? array_keys($config['fields']) : array();

        return ws_change_tier((string) ($config['record'] ?? ''), (($config['action'] ?? '') === 'delete') ? 'delete' : 'update', $fields, $types);
    }

    if ($kind === 'assist') {
        return ws_flow_assist_box_tier($config);
    }

    // A post read by nobody first is out before anybody can take it back.
    if (($kind === 'write_post') && ws_step_post_box_normalize($config)['publish']) {
        return WS_TIER_IRREVERSIBLE;
    }

    // A summary mailed to addresses is an e-mail; one posted in a channel
    // only is a message.
    if ($kind === 'report') {
        $to = $config['to'] ?? '';
        $to = is_array($to) ? implode('', array_map('strval', array_filter($to, 'is_scalar'))) : (string) $to;

        return (trim($to) === '') ? WS_TIER_READ : WS_TIER_IRREVERSIBLE;
    }

    return ws_flow_box_tiers()[$kind] ?? WS_TIER_IRREVERSIBLE;
}

/**
 * The tier of a "Complete with an assistant" box (flow_assist_box.php): a
 * record change when its job writes with nobody deciding (an area at
 * Applies, or proposals applied when the decision time ends), tier 3 when
 * its "Changes that cannot be undone" is on as well, or the switch that lets
 * words from outside reach visitors with nobody reading them; tier 2 as well when
 * "May publish" is on or MCP servers' reading tools are given; reading and
 * proposals a person decides are 1. The highest counts. Read from the
 * settings as saved, so a level the box no longer knows still counts. Pure.
 *
 * @param array $config the box's settings
 * @return int
 */
function ws_flow_assist_box_tier($config)
{
    $on = function ($value) {
        return ($value === true) || ($value === 1) || ($value === '1');
    };
    $levels = array_filter(is_array($config['areas'] ?? null) ? $config['areas'] : array(), 'is_string');
    // "Pictures and designs" writes no record: its files wait in a folder.
    unset($levels['makes']);
    $applies = in_array('apply', $levels, true)
        || ((($config['on_close'] ?? '') === 'apply') && in_array('propose', $levels, true));

    if ($applies) {
        return ($on($config['tier3'] ?? false) || $on($config['outside_texts'] ?? false)) ? WS_TIER_IRREVERSIBLE : WS_TIER_REVERSIBLE;
    }

    // A page published goes out to the site's visitors with nobody
    // deciding, and an MCP server's tools reach outside the site.
    $mcp = function_exists('ws_assist_outside_mcp_normalize') ? ws_assist_outside_mcp_normalize($config['mcp'] ?? null) : array();

    return ($on($config['publish'] ?? false) || ($mcp !== array())) ? WS_TIER_REVERSIBLE : WS_TIER_READ;
}

/**
 * The tier of a flow: its highest box. Pure but for the catalogues.
 *
 * @param array      $graph nodes
 * @param array|null $types
 * @return int
 */
function ws_flow_graph_tier($graph, $types = null)
{
    $tier = WS_TIER_READ;

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $tier = max($tier, ws_flow_box_tier((array) $node, $types));
    }

    return $tier;
}

/**
 * Whether a flow holds a change box that writes a field asked of a person
 * every time (ws_change_asks_always()), in itself or in a flow or a
 * scheduled action one of its boxes starts.
 *
 * @param array      $graph nodes
 * @param array|null $types ws_change_types()
 * @param array      $seen  what the walk has passed, as keys
 * @return bool
 */
function ws_flow_graph_asks($graph, $types = null, $seen = array())
{
    $types = ($types === null) ? ws_change_types() : $types;

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $config = is_array($node['config'] ?? null) ? $node['config'] : array();
        $kind = (string) ($node['kind'] ?? '');

        if (($kind === 'change') && ws_flow_box_change_asks($config, $types)) {
            return true;
        }

        if (($kind === 'start_flow') && ws_flow_asks((int) ($config['flow_id'] ?? 0), $types, $seen)) {
            return true;
        }

        if (($kind === 'start_action') && ws_flow_action_asks((int) ($config['target_id'] ?? 0), $types, $seen)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a change step (a box's settings, a scheduled action) writes a
 * field asked every time. A contact's opt-in (asks_yes) is asked of an
 * assistant's change alone: here a person built the step. Pure but for the
 * catalogue.
 *
 * @param array $config record, action, fields
 * @param array $types
 * @return bool
 */
function ws_flow_box_change_asks($config, $types)
{
    $type = (string) ($config['record'] ?? '');

    return ws_change_asks_always($type, (($config['action'] ?? '') === 'delete') ? 'delete' : 'update',
        array_diff(array_keys(is_array($config['fields'] ?? null) ? $config['fields'] : array()), (array) ($types[$type]['asks_yes'] ?? array())), $types);
}

/**
 * ws_flow_graph_asks() of a flow's live version; one that is not live
 * starts nothing.
 *
 * @param int        $flow_id
 * @param array|null $types
 * @param array      $seen
 * @return bool
 */
function ws_flow_asks($flow_id, $types = null, $seen = array())
{
    if (isset($seen['flow' . (int) $flow_id])) {
        return false;
    }

    $flow = ws_flow($flow_id);
    $version = $flow ? ws_flow_version((int) $flow['version_id']) : null;

    return $version && ws_flow_graph_asks(ws_flow_graph_of($version), $types, $seen + array('flow' . (int) $flow_id => true));
}

/**
 * Whether a scheduled action, or one it starts, writes a field asked every
 * time.
 *
 * @param int   $id
 * @param array $types
 * @param array $seen
 * @return bool
 */
function ws_flow_action_asks($id, $types, $seen)
{
    $row = isset($seen['action' . (int) $id]) ? null : ws_scheduled_action($id);

    if (!$row) {
        return false;
    }

    $seen['action' . (int) $id] = true;
    $steps = array($row['action'] ?? null, $row['then_action'] ?? null);

    foreach ((array) ($row['follow'] ?? array()) as $follow) {
        $steps[] = $follow['do'] ?? null;
    }

    foreach ($steps as $step) {
        $type = is_array($step) ? (string) ($step['type'] ?? '') : '';

        if ((($type === 'change') && ws_flow_box_change_asks($step, $types))
            || (($type === 'trigger') && ws_flow_action_asks((int) ($step['target_id'] ?? 0), $types, $seen))) {
            return true;
        }
    }

    // One kept as a flow runs that flow.
    return ((int) ($row['flow_id'] ?? 0) > 0) && ws_flow_asks((int) $row['flow_id'], $types, $seen);
}

/**
 * Whether the number of the record a change box changes is known to come
 * from a person's typing or from the event that started the run: a number,
 * a value of an event's start, or a value of a box that only hands on such
 * numbers, read back through every box before it. Anything else, a box an
 * assistant answers in, an outside answer, a table's cell, a variable, is not
 * known. Pure.
 *
 * @param array $graph nodes
 * @param mixed $text  the box's id setting (ws_step_change_id_setting())
 * @param array $seen  the boxes passed, as keys
 * @return bool
 */
function ws_flow_change_id_known($graph, $text, $seen = array())
{
    if (is_int($text) || (is_string($text) && (preg_match('/^\s*\d+\s*$/', $text) === 1))) {
        return true;
    }

    if (!is_string($text) || (strpos($text, '{{') === false)) {
        return false;
    }

    // The values of each kind of box that hand a number on; '*' for all.
    $gives = array(
        'record_get'   => array('record_id', 'contact_id'),
        'records_find' => array('list'),
        'list_records' => array('records'),
        'for_each'     => array('record_id', 'id', 'contact_id', 'item', 'index', 'count'),
        'for_each_end' => array('list'),
        'change'       => array('record_id'),
        'constants'    => '*',
        'value'        => '*',
    );
    $boxes = array_column((array) ($graph['nodes'] ?? array()), null, 'id');

    preg_match_all(WS_STEP_VALUE_PATTERN, $text, $values, PREG_SET_ORDER);

    foreach ($values as $value) {
        $id = (string) ($value[1] ?? '');
        $field = (string) $value[2];

        if ($id === '') {
            $starts = array_intersect(array_column($boxes, 'kind'), array_keys(array_filter(ws_flow_kinds(), function ($kind) {
                return !empty($kind['trigger']);
            })));

            // A task's own fields hold what anybody wrote in them.
            if (!$starts || array_diff($starts, array('event', 'join', 'no_order')) || (strpos($field, 'task_field_') === 0)) {
                return false;
            }

            continue;
        }

        $kind = (string) ($boxes[$id]['kind'] ?? '');

        if (isset($seen[$id]) || !isset($gives[$kind]) || (($gives[$kind] !== '*') && !in_array($field, $gives[$kind], true))) {
            return false;
        }

        foreach (ws_flow_node_texts($boxes[$id]) as $read) {
            // Its other settings may be plain words; the values in them count.
            if ((strpos($read, '{{') !== false) && !ws_flow_change_id_known($graph, $read, $seen + array($id => true))) {
                return false;
            }
        }
    }

    // The day and the hour are nobody's; any other word is not known.
    $left = str_replace(array('{{date}}', '{{time}}', '{{weekday}}'), '', (string) preg_replace(WS_STEP_VALUE_PATTERN, '', $text));

    return strpos($left, '{{') === false;
}

/**
 * Whether the application that starts a run is an agent's: one of the
 * registry in any status, or an assistant's (ws_api_is_assistant()).
 *
 * @param int $app_id
 * @return bool
 */
function ws_flow_run_agent_app($app_id)
{
    if (!function_exists('ws_api_is_assistant') || !function_exists('ws_agents_ready') || !ws_agents_ready() || ws_api_is_assistant()) {
        return true;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_agents WHERE app_id = '" . (int) $app_id . "'") > 0;
}

/**
 * Whether an application's agent started a run, from the context it keeps.
 * One an application started without the mark cannot be told, so it counts
 * as an agent's. Pure.
 *
 * @param array $context ws_flow_run_context()
 * @return bool
 */
function ws_flow_run_by_agent($context)
{
    return ((int) ($context['app_id'] ?? 0) > 0) && !empty($context['agent'] ?? true);
}

/**
 * Whether a change box waits for a person before it writes: it writes a
 * field asked every time, and an agent started the run or the record's
 * number is not known to come from a person or an event. Pure but for the
 * catalogue.
 *
 * @param array $graph
 * @param array $node
 * @param bool  $by_agent ws_flow_run_by_agent()
 * @param array $types    ws_change_types()
 * @return bool
 */
function ws_flow_box_asks_person($graph, $node, $by_agent, $types)
{
    $config = is_array($node['config'] ?? null) ? $node['config'] : array();

    return ((string) ($node['kind'] ?? '') === 'change') && ws_flow_box_change_asks($config, $types)
        && ($by_agent || !ws_flow_change_id_known($graph, $config['id'] ?? null));
}

/**
 * Why an agent may not start a run, '' when it may: it must be allowed in
 * the channel the run is in, and the flow's tier within the one it is
 * allowed there. Pure.
 *
 * @param int    $allowed    the agent's tier in the channel, 0 with no allowed row
 * @param int    $needed     ws_flow_graph_tier()
 * @param string $handle
 * @return string
 */
function ws_flow_agent_start_refusal($allowed, $needed, $handle)
{
    if ((int) $allowed < WS_TIER_READ) {
        return lang(array('string' => '@{var:1} may start a run only in a channel where it is allowed: send channel_id, or give the flow a home channel.', 'vars' => $handle));
    }

    if (!ws_agent_tier_allows($allowed, $needed)) {
        return lang(array('string' => 'This flow does what needs tier {var:1}; @{var:2} is allowed tier {var:3} in that channel. A channel manager may raise it, or a person starts the run.', 'vars' => array((int) $needed, $handle, (int) $allowed)));
    }

    return '';
}

/**
 * The calling application's agent, when it is an active application agent
 * of the registry, else null.
 *
 * @param int $app_id
 * @return array|null
 */
function ws_flow_start_agent($app_id)
{
    if (((int) $app_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_agents WHERE kind = 'app' AND status = 'active' AND app_id = '" . (int) $app_id . "' ORDER BY id LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * The handle of the calling application's agent when it is a registry
 * application agent that is not active (paused or switched off), '' for any
 * other caller or a person's own session: such a key is no assistant any
 * more (ws_assistants() lists active agents), and it must not start a run
 * of any tier as an ordinary application's key would.
 *
 * @param int $app_id
 * @return string
 */
function ws_flow_start_agent_stopped($app_id)
{
    if (((int) $app_id <= 0) || !function_exists('ws_agents_ready') || !ws_agents_ready()
        || (function_exists('api_current_device') && (api_current_device() !== null))) {
        return '';
    }

    return (string) db_value("SELECT handle FROM ws_agents WHERE kind = 'app' AND status <> 'active' AND app_id = '" . (int) $app_id . "' ORDER BY id LIMIT 1");
}

/**
 * Why a paused or switched-off application agent may not start a run. Pure.
 *
 * @param string $handle
 * @return string
 */
function ws_flow_agent_stopped_refusal($handle)
{
    return lang(array('string' => '@{var:1} is not active in Site Settings › Assistants and agents › Workspace agents, so it starts no run of a flow; a person sets it back to Active there.', 'vars' => (string) $handle));
}

/**
 * The tier an application's agents are allowed in a channel: the highest
 * allowed row, 0 with none.
 *
 * @param int $channel_id
 * @param int $app_id
 * @return int
 */
function ws_flow_start_agent_tier($channel_id, $app_id)
{
    if (((int) $channel_id <= 0) || ((int) $app_id <= 0)) {
        return 0;
    }

    return (int) db_value("SELECT MAX(ca.tier) FROM ws_channel_agents ca
        JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.channel_id = '" . (int) $channel_id . "' AND ca.allowed = 1
            AND a.kind = 'app' AND a.status = 'active' AND a.app_id = '" . (int) $app_id . "'");
}
