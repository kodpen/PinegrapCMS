<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a task handed to an assistant.
 *
 * The people on a task stay the ones who answer for it. An assistant - Pinegrap
 * AI (ai.php) or Claude (claude.php) - becomes the task's delegate and does the
 * work it can: it reads the task, its notes, its channel and the records it is
 * about, and reports what it did, what it found, what it proposes and what it
 * needs from the person to go on. It writes nothing itself; whatever it
 * proposes - a new state or date for the task, a note on it, a note of the
 * workspace, a change to a record - waits on the task (ws_ai_changes, by
 * task_id) for the person who asked to apply it with one click or set it
 * aside (changes.php).
 *
 * Every run of the assistant on a task is a request in the queue both
 * assistants already work from (ws_ai_requests), tied to the task by task_id
 * and asked by one person, the way a request written in a note is: the
 * instruction is kept in note_text, the answer in note_reply, and the request
 * has no message. So the limits, the watchdog, the daily allowance and the
 * payload-free fire of the routine are the ones a channel request has. A run
 * starts when the task is handed over, when the person who handed it writes
 * to the assistant again, and when a note on the task calls an assistant by
 * name (@ai, @Claude, an MCP server's alias) - a note asks without handing
 * the task over.
 *
 * ws_assistants() is the one list of assistants a task can go to. The task
 * drawer, the task lists and the API read it. An MCP server's alias
 * (mcp_ask.php) is one of them under the key mcp:<server id>: its runs are
 * Pinegrap AI's requests with the server set (agent ai, mcp_server_id), so
 * Pinegrap AI works the task with that server's tools, and a tool that
 * writes waits on the task as a call to approve, run only by the person who
 * asked, with their own account. A server that is an agent itself answers
 * on its own instead (mcp_agent.php): its runs are requests of agent mcp,
 * sent to the tool that takes its messages, and need no Pinegrap AI.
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
 * The longest instruction a run takes, in characters.
 */
define('WS_DELEGATION_INSTRUCTION_MAX', 2000);

/**
 * How many of a task's runs the drawer shows, newest first.
 */
define('WS_DELEGATION_RUNS_SHOWN', 5);

/**
 * How many earlier runs of a task a new run is told about.
 */
define('WS_DELEGATION_EARLIER', 3);

// How much of the reason a run failed with a new run is told.
define('WS_DELEGATION_EARLIER_FAIL', 1200);

/**
 * Are the columns there (2026.4.10, 10.80), and the queue the runs wait in?
 *
 * @return bool
 */
function ws_delegation_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('waf_table_has_column')
            && waf_table_has_column('ws_tasks', 'delegate')
            && waf_table_has_column('ws_ai_requests', 'task_id')
            && waf_table_has_column('ws_ai_changes', 'task_id')
            && function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()
            && function_exists('ws_claude_schema_ready') && ws_claude_schema_ready();
    }

    return $ready;
}

/**
 * The MCP server an assistant's key stands for (mcp:<server id>).
 *
 * @param string $key
 * @return int the server's id, 0 for Pinegrap AI or Claude
 */
function ws_assistant_mcp_id($key)
{
    return preg_match('/^mcp:([1-9][0-9]{0,9})$/', (string) $key, $match) ? (int) $match[1] : 0;
}

/**
 * The assistant a run was for, by key: a request to Pinegrap AI with an MCP
 * server set, or to the server's own agent, is that server's alias.
 *
 * @param array $row ws_ai_requests
 * @return string
 */
function ws_task_run_key($row)
{
    $agent = (string) ($row['agent'] ?? 'claude');

    if (in_array($agent, array('ai', 'mcp'), true) && ((int) ($row['mcp_server_id'] ?? 0) > 0)) {
        return 'mcp:' . (int) $row['mcp_server_id'];
    }

    return $agent;
}

/**
 * Is this row on a task an application's proposal (proposals.php) rather
 * than a run an assistant was asked for? Nobody asked for it, so the drawer
 * draws it with the person it waits for and no instruction.
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_task_run_is_proposal($row)
{
    return function_exists('ws_proposal_agent_parse') && (ws_proposal_agent_parse((string) ($row['agent'] ?? '')) !== null);
}

/**
 * The assistant whose queue, limits and channel switch a key's runs go by:
 * an MCP server's alias is answered by Pinegrap AI, or by the server's own
 * agent when it is one (mcp_agent.php).
 *
 * @param string $key
 * @return string ai | claude | mcp
 */
function ws_assistant_agent($key)
{
    $server_id = ws_assistant_mcp_id($key);

    return ws_assistant_agent_of($key, (($server_id > 0) && function_exists('ws_mcp_server')) ? ws_mcp_server($server_id) : null);
}

/**
 * ws_assistant_agent() given the server a key names: null for none, or for
 * one that is gone, whose runs stay Pinegrap AI's.
 *
 * @param string     $key
 * @param array|null $server
 * @return string ai | claude | mcp
 */
function ws_assistant_agent_of($key, $server)
{
    if (ws_assistant_mcp_id($key) <= 0) {
        return (string) $key;
    }

    return (is_array($server) && function_exists('ws_mcp_agent_mode') && ws_mcp_agent_mode($server)) ? 'mcp' : 'ai';
}

/**
 * The assistants a task can be handed to, by key: the ones whose connection
 * is switched on, and the MCP servers' aliases that can be asked where
 * Pinegrap AI is. Each has the name and picture it is shown with and the
 * application it writes through.
 *
 * @return array key => key, name, handle, icon, avatar, app_id (server_id for an alias)
 */
function ws_assistants()
{
    static $list = null;

    if ($list !== null) {
        return $list;
    }

    $list = array();

    if (!ws_delegation_ready()) {
        return $list;
    }

    $ai = ws_ai_config();

    if ($ai['enabled'] && ((int) $ai['app_id'] > 0)) {
        $list['ai'] = array(
            'key'    => 'ai',
            'name'   => 'Pinegrap AI',
            'handle' => '@ai',
            'icon'   => 'bi-cpu',
            'avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai-static.svg',
            'app_id' => (int) $ai['app_id'],
        );
    }

    $claude = ws_claude_config();

    if ($claude['enabled'] && ((int) $claude['app_id'] > 0)) {
        $list['claude'] = array(
            'key'    => 'claude',
            'name'   => 'Claude',
            'handle' => '@Claude',
            'icon'   => 'bi-stars',
            'avatar' => PATH . SOFTWARE_DIRECTORY . '/assets/images/ws-assistant.svg',
            'app_id' => (int) $claude['app_id'],
        );
    }

    // An MCP server's alias: Pinegrap AI answers with that server's tools,
    // so an alias is there only where Pinegrap AI is, and only once it has a
    // tool turned on. A server that is an agent itself answers on its own
    // (mcp_agent.php): it is there without Pinegrap AI, while the tool that
    // takes its messages can take them, and writes through no application.
    if (function_exists('ws_mcp_ready') && ws_mcp_ready() && function_exists('ws_mcp_ask_problem')) {
        foreach (ws_mcp_servers() as $server) {
            $agent = function_exists('ws_mcp_agent_on') && ws_mcp_agent_on($server);

            if ($agent ? (ws_mcp_agent_problem($server) !== '') : (!isset($list['ai']) || (ws_mcp_ask_problem($server) !== ''))) {
                continue;
            }

            $key = 'mcp:' . (int) $server['id'];
            $identity = ws_mcp_agent_identity($server);

            // The name stays the alias: the delegate tag draws it beside
            // the server's name as its title.
            $list[$key] = array(
                'key'       => $key,
                'name'      => '@' . $server['alias'],
                'handle'    => '@' . $server['alias'],
                'icon'      => $identity['icon'],
                'avatar'    => $identity['avatar'],
                'initials'  => (string) ($identity['initials'] ?? ''),
                'tone'      => (int) ($identity['tone'] ?? 0),
                'app_id'    => $agent ? 0 : (int) $ai['app_id'],
                'server_id' => (int) $server['id'],
            );
        }
    }

    // The registry's app and model agents (agent_shown.php), for their
    // names and pictures; delegate false keeps them out of the drawer's
    // list, while ws_task_delegate() takes one the task's channel allows.
    if (function_exists('ws_agent_assistants')) {
        $list += ws_agent_assistants();
    }

    return $list;
}

/**
 * Is this assistant offered in the task drawer's list? A registry agent is
 * not (delegate false); a task is handed to one by its key, for a task of a
 * channel it is allowed in (ws_agent_task_problem()).
 *
 * @param array $assistant a ws_assistants() entry
 * @return bool
 */
function ws_assistant_takes_tasks($assistant)
{
    return is_array($assistant) && (($assistant['delegate'] ?? true) !== false);
}

/**
 * Does the task drawer offer this assistant? The assistants that take
 * tasks, and a registry agent only where the task's channel allows it. Pure.
 *
 * @param array|null $assistant     a ws_assistants() entry
 * @param string     $agent_problem ws_agent_task_problem() for a registry agent, '' otherwise
 * @return bool
 */
function ws_task_drawer_offers($assistant, $agent_problem)
{
    if (!is_array($assistant)) {
        return false;
    }

    if (ws_assistant_is_agent((string) ($assistant['key'] ?? ''))) {
        return (string) $agent_problem === '';
    }

    return ws_assistant_takes_tasks($assistant);
}

/**
 * The picture a task row and a Board card show beside the name of the agent
 * holding a task: a registry agent's own, '' for any other assistant, which
 * keeps its icon.
 *
 * @param string $key
 * @return string
 */
function ws_task_holder_avatar($key)
{
    return ws_assistant_is_agent($key) ? ws_assistant_avatar($key) : '';
}

/**
 * One assistant, or null when there is none by that key.
 *
 * @param string $key
 * @return array|null
 */
function ws_assistant($key)
{
    $list = ws_assistants();

    return $list[(string) $key] ?? null;
}

/**
 * The name an assistant is shown with, also for a key whose connection has
 * been switched off since: the runs it made keep their name. A proposal an
 * application made on a task (proposals.php) sits among the runs under the
 * application's name.
 *
 * @param string $key
 * @return string
 */
function ws_assistant_name($key)
{
    $assistant = ws_assistant($key);

    if ($assistant) {
        return $assistant['name'];
    }

    $proposer = function_exists('ws_proposal_name') ? ws_proposal_name($key) : '';

    if ($proposer !== '') {
        return $proposer;
    }

    $server_id = ws_assistant_mcp_id($key);

    if ($server_id > 0) {
        $server = function_exists('ws_mcp_server') ? ws_mcp_server($server_id) : null;

        return $server ? '@' . $server['alias'] : lang('MCP server');
    }

    // A model assistant deleted since: its key says nothing to a reader.
    if (ws_talk_model_id($key) > 0) {
        return lang('AI assistant');
    }

    return ($key === 'ai') ? 'Pinegrap AI' : (($key === 'claude') ? 'Claude' : (string) $key);
}

/**
 * The picture an assistant is shown with, also for one whose connection has
 * been switched off since.
 *
 * @param string $key
 * @return string
 */
function ws_assistant_avatar($key)
{
    $assistant = ws_assistant($key);

    if ($assistant) {
        return $assistant['avatar'];
    }

    if (function_exists('ws_proposal_agent_parse') && ws_proposal_agent_parse($key)) {
        return ws_proposal_avatar($key);
    }

    // An MCP server's alias, also one switched off or deleted since: the
    // picture it has everywhere (mcp_catalogue.php).
    $server_id = ws_assistant_mcp_id($key);

    if (($server_id > 0) && function_exists('ws_mcp_agent_identity_for_id')) {
        return ws_mcp_agent_identity_for_id($server_id)['avatar'];
    }

    // Pinegrap AI's own picture, Claude's, else the one every other agent
    // has.
    if ($key === 'ai') {
        return PATH . SOFTWARE_DIRECTORY . '/assets/images/pinegrap-ai-static.svg';
    }

    return PATH . SOFTWARE_DIRECTORY . '/assets/images/' . ((ws_assistant_agent($key) === 'claude') ? 'ws-assistant.svg' : 'ws-ai.svg');
}

/**
 * The picture of an assistant with the letters and tone its Avatar draws
 * (an MCP server's alias carries both, mcp_catalogue.php), also for one
 * whose connection has been switched off since.
 *
 * @param string $key
 * @return array avatar, and initials and tone where it has letters
 */
function ws_assistant_face($key)
{
    $assistant = ws_assistant($key);

    if ($assistant) {
        return array_intersect_key($assistant, array('avatar' => 1, 'initials' => 1, 'tone' => 1));
    }

    $server_id = ws_assistant_mcp_id($key);

    if (($server_id > 0) && function_exists('ws_mcp_agent_identity_for_id') && function_exists('ws_mcp_agent_face')) {
        return ws_mcp_agent_face(ws_mcp_agent_identity_for_id($server_id));
    }

    return array('avatar' => ws_assistant_avatar($key));
}

/**
 * The icon an MCP server's alias is drawn with on a task's delegate tag, also
 * one switched off or deleted since (mcp_catalogue.php); '' for any other key,
 * whose tag keeps its own icon.
 *
 * @param string $key
 * @return string
 */
function ws_assistant_mcp_icon($key)
{
    $server_id = ws_assistant_mcp_id($key);

    if (($server_id > 0) && function_exists('ws_mcp_agent_identity_for_id')) {
        return ws_mcp_agent_identity_for_id($server_id)['icon'];
    }

    return '';
}

/**
 * The assistant a text calls by name: its tag, its handle written by hand or
 * its command. Claude first when more than one is called, as a note decides
 * it; then an MCP server's alias before Pinegrap AI's own name, as in a
 * channel, since Pinegrap AI answers the alias too. An assistant whose
 * connection is off, or an alias that cannot be asked now, is not called.
 *
 * @param string $body
 * @return string key, or '' for none
 */
function ws_assistant_called($body)
{
    if (!ws_delegation_ready()) {
        return '';
    }

    if (ws_assistant('claude') && ws_claude_asked($body)) {
        return 'claude';
    }

    $server = ws_assistant_alias_named($body);

    if ($server && ws_assistant('mcp:' . (int) $server['id'])) {
        return 'mcp:' . (int) $server['id'];
    }

    return (ws_assistant('ai') && ws_ai_asked($body)) ? 'ai' : '';
}

/**
 * The MCP server whose alias a text writes, whether it can be asked now or
 * not.
 *
 * @param string $body
 * @return array|null the server's row
 */
function ws_assistant_alias_named($body)
{
    if (!function_exists('ws_mcp_alias_named') || !ws_mcp_ready()) {
        return null;
    }

    return ws_mcp_alias_named($body, ws_mcp_servers());
}

/**
 * What keeps an assistant from working on a task: it is not connected, or
 * the task's channel does not let it be asked. A task outside any channel is
 * sent by the person who hands it over, who can read all of it. An MCP
 * server's alias goes by Pinegrap AI's setup and channel switch - one that is
 * an agent itself by the tool that takes its messages and the same channel
 * switch - and a server people sign in to needs an account for the one who
 * hands it over: their own, or the site's.
 *
 * @param array  $viewer
 * @param string $key
 * @param array  $task
 * @return string a sentence, '' when nothing does
 */
function ws_assistant_task_problem($viewer, $key, $task)
{
    if (!ws_assistant($key)) {
        return lang('Invalid request.');
    }

    // A registry agent takes the tasks of a channel it is allowed in: no
    // other connection or channel switch is asked.
    if (ws_assistant_is_agent($key)) {
        return ws_agent_task_problem($key, $task);
    }

    if (!ws_assistant_takes_tasks(ws_assistant($key))) {
        return lang('An agent is asked in its channels; a task is not handed to it.');
    }

    $agent = ws_assistant_agent($key);

    if (($agent === 'ai') && !ws_ai_ready()) {
        return ws_plain_text($viewer, ws_ai_setup_hint());
    }

    if (($agent === 'claude') && !ws_claude_ready()) {
        return ws_plain_text($viewer, ws_claude_setup_hint());
    }

    $server_id = ws_assistant_mcp_id($key);

    if ($server_id > 0) {
        $server = ws_mcp_server($server_id);
        $problem = ($agent === 'mcp')
            ? ws_mcp_agent_problem($server, $viewer, 0, (int) $task['id'])
            : ws_mcp_ask_problem($server, $viewer, 0, (int) $task['id']);

        if ($problem !== '') {
            return $problem;
        }
    }

    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;

    if ($channel) {
        // The server's own agent may be asked where Pinegrap AI may.
        $allowed = ($agent === 'claude') ? ws_claude_channel_allowed($channel) : ws_ai_channel_allowed($channel);

        if (!$allowed) {
            return lang(array('string' => '{var:1} may not be asked in the channel of this task. Somebody who manages the channel can allow it from the channel menu.', 'vars' => ws_assistant_name(($agent === 'mcp') ? $key : $agent)));
        }
    }

    return '';
}

/**
 * Is a key a registry agent's (agent:<id>, model:<id>)? Pure.
 *
 * @param string $key
 * @return bool
 */
function ws_assistant_is_agent($key)
{
    return (bool) preg_match('/^(agent|model):[1-9][0-9]{0,9}$/', (string) $key);
}

/**
 * The icon of an assistant's run on a task when it is neither an MCP
 * server's alias nor an application's proposal: an app agent (agent:<id>)
 * draws its robot, as its other lines and the task's holder tag do;
 * Pinegrap AI its chip; Claude and a model agent (model:<id>, as on its
 * settings card) the stars. Pure.
 *
 * @param string $key ws_task_run_key()
 * @return string
 */
function ws_task_run_icon($key)
{
    $key = (string) $key;

    if ($key === 'ai') {
        return 'bi-cpu';
    }

    return (ws_assistant_is_agent($key) && (strpos($key, 'agent:') === 0)) ? 'bi-robot' : 'bi-stars';
}

/**
 * Why a registry agent may not take a task, from where the task is: an
 * agent takes only the tasks of a channel whose agent row allows it (in a
 * discussion, the channel it is about too). Pure.
 *
 * @param bool $has_channel the task is in a channel
 * @param bool $allowed     that channel allows the agent
 * @return string '' | no_channel | not_allowed
 */
function ws_agent_task_refusal($has_channel, $allowed)
{
    if (!$has_channel) {
        return 'no_channel';
    }

    return $allowed ? '' : 'not_allowed';
}

/**
 * The raw ws_agents row a registry agent's key stands for, while it is
 * active and shown.
 *
 * @param string $key agent:<id> | model:<id>
 * @return array|null
 */
function ws_assistant_agent_row($key)
{
    $assistant = ws_assistant($key);

    if (!$assistant || !ws_assistant_is_agent($key) || !function_exists('ws_agents_shown')) {
        return null;
    }

    $rows = ws_agents_shown();

    return $rows[(int) ($assistant['agent_id'] ?? 0)] ?? null;
}

/**
 * What keeps a registry agent from taking a task: the task is in no
 * channel, or its channel does not allow the agent.
 *
 * @param string $key agent:<id> | model:<id>
 * @param array  $task
 * @return string a sentence, '' when nothing does
 */
function ws_agent_task_problem($key, $task)
{
    $agent = ws_assistant_agent_row($key);

    if (!$agent) {
        return lang('Invalid request.');
    }

    $channel = ((int) ($task['channel_id'] ?? 0) > 0) ? ws_channel($task['channel_id']) : null;
    $row = ($channel && function_exists('ws_agent_reach_row')) ? ws_agent_reach_row($channel, (int) $agent['id']) : null;
    $refusal = ws_agent_task_refusal((bool) $channel, $row && ((int) $row['allowed'] === 1));

    if ($refusal === 'no_channel') {
        return lang('An agent takes only the tasks of a channel it is allowed in; this task is in no channel.');
    }

    if ($refusal === 'not_allowed') {
        return lang(array('string' => '{var:1} may not be asked in the channel of this task. Somebody who manages the channel can allow it from the channel menu.', 'vars' => ws_assistant_name($key)));
    }

    return '';
}

/**
 * May a run's assistant still read its task? A registry agent while the
 * task's channel allows it (ws_agent_task_problem(), which also refuses a
 * task in no channel); any other assistant while the task is in no channel
 * or its channel still lets that assistant be asked. A run began where it
 * was allowed, but the channel may have been switched off for it, or shared
 * with somebody outside the team, before the assistant read the task. Pure.
 *
 * @param bool   $is_agent        the run is a registry agent's
 * @param string $agent_problem   ws_agent_task_problem() for a registry agent, '' otherwise
 * @param bool   $has_channel     the task is in a channel
 * @param bool   $channel_allowed that channel lets the run's assistant be asked
 * @return bool
 */
function ws_task_run_may_read($is_agent, $agent_problem, $has_channel, $channel_allowed)
{
    if ($is_agent) {
        return (string) $agent_problem === '';
    }

    return !$has_channel || (bool) $channel_allowed;
}

/**
 * The task a request gives the assistant it is addressed to: what the task
 * block of the request and its brief both read. Handing the task over, or
 * asking on it, is the permission, for that task and that assistant alone,
 * whatever the scopes of its application. It is given while the request is
 * open, the person who asked sees the task, and the task is in no channel or
 * in one that still lets the assistant be asked (ws_task_run_may_read()).
 * Whose request it is, is the caller's to know: each reads only its own.
 *
 * @param array|null $asker
 * @param array      $row   ws_ai_requests, with task_id
 * @param array|null $refs  ws_task_delegation_context()
 * @return array context (ws_task_delegation_context(), null when nothing is
 *               given), error (why, '' when it is given)
 */
function ws_task_run_given($asker, $row, $refs = null)
{
    $none = function ($error) {
        return array('context' => null, 'error' => $error);
    };

    if (!ws_delegation_status_open($row['status'] ?? '')) {
        return $none(lang('This request is already closed.'));
    }

    $context = is_array($asker) ? ws_task_delegation_context($asker, $row, $refs) : null;

    if (!$context) {
        return $none(lang('The task could not be found, or the person who asked may no longer see it.'));
    }

    $task = $context['task'];
    $agent = (string) ($row['agent'] ?? '');
    $is_agent = ws_assistant_is_agent($agent);
    $channel = ((int) $task['channel_id'] > 0) ? ws_channel($task['channel_id']) : null;
    $problem = $is_agent ? ws_agent_task_problem($agent, $task) : '';

    if (!ws_task_run_may_read($is_agent, $problem, (bool) $channel, !$is_agent && $channel && ws_claude_channel_allowed($channel))) {
        return $none($is_agent ? $problem : lang('Claude may not be asked in the channel of this task.'));
    }

    return array('context' => $context, 'error' => '');
}

/**
 * An instruction as it is kept: one block of text, tags as tokens, cut to
 * the length a run takes.
 *
 * @param string $text
 * @return string
 */
function ws_delegation_instruction_clean($text)
{
    $text = trim(str_replace("\r\n", "\n", (string) $text));

    if (function_exists('ws_tokens_normalise')) {
        $text = ws_tokens_normalise($text);
    }

    return trim(mb_substr($text, 0, WS_DELEGATION_INSTRUCTION_MAX));
}

/**
 * Is a request status one the assistant is still on?
 *
 * @param string $status
 * @return bool
 */
function ws_delegation_status_open($status)
{
    return in_array((string) $status, array('queued', 'sent', 'running'), true);
}

/**
 * The run under way among a task's request rows, newest first: the newest
 * row whose status is open, not the newest row, since an application's
 * proposal (proposals.php) may have been written after the run began.
 *
 * @param array[] $rows ws_ai_requests rows, newest first
 * @return array|null
 */
function ws_task_delegation_open_row($rows)
{
    foreach ((array) $rows as $row) {
        if (is_array($row) && ws_delegation_status_open($row['status'] ?? '')) {
            return $row;
        }
    }

    return null;
}

/**
 * The column that ties a request to an MCP server, for a query that names
 * its columns: there only once its schema step (10.82) has run.
 *
 * @return string ", mcp_server_id" or ""
 */
function ws_delegation_server_column()
{
    return (function_exists('ws_mcp_ready') && ws_mcp_ready()) ? ', mcp_server_id' : '';
}

/**
 * The run of an assistant that is still under way on a task, if any.
 *
 * @param int $task_id
 * @return array|null
 */
function ws_task_delegation_open_run($task_id)
{
    if (!ws_delegation_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_ai_requests
        WHERE task_id = '" . (int) $task_id . "' AND status IN ('queued', 'sent', 'running')
        ORDER BY id DESC LIMIT 1");

    return is_array($row) ? $row : null;
}

/**
 * Whether the person may start a run of this assistant on a task: the checks
 * of ws_task_delegation_run(), made on their own so that the API's dry run
 * meets the same refusals.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $key
 * @return array ok, error
 */
function ws_task_delegation_run_check($viewer, $task, $key)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    if (!ws_delegation_ready() || !ws_can_see_task($viewer, $task)) {
        return $fail(lang('That task could not be found.'));
    }

    $problem = ws_assistant_task_problem($viewer, $key, $task);

    if ($problem !== '') {
        return $fail($problem);
    }

    if (ws_task_delegation_open_run($task['id'])) {
        return $fail(lang('An assistant is already working on this task. Wait for its answer or stop it first.'));
    }

    // A registry agent's runs go by the brake its channel requests have: a
    // person's run is never held back, an application's call is refused once
    // the hour is full and is told so at once.
    if (ws_assistant_is_agent($key)) {
        if (!ws_agent_call_by_person() && (ws_agent_brake(0, ws_agent_hour_count($key), ws_agent_hourly_max(ws_assistant_agent_row($key))) !== '')) {
            return $fail(lang(array('string' => '@{var:1} was not woken: it was woken too often in the last hour.', 'vars' => ltrim((string) ws_assistant($key)['handle'], '@'))));
        }

        return array('ok' => true, 'error' => '');
    }

    $agent = ws_assistant_agent($key);
    $waiting = (int) db_value("SELECT COUNT(*) FROM ws_ai_requests
        WHERE requested_by = '" . (int) $viewer['id'] . "' AND status IN ('queued', 'sent', 'running')" . ws_ai_agent_where($agent));

    // The agents of MCP servers share one limit, in channels and on tasks.
    if ($agent === 'mcp') {
        $limit = function_exists('ws_mcp_agent_limit_problem') ? ws_mcp_agent_limit_problem((int) $viewer['id']) : '';

        if ($limit !== '') {
            return $fail($limit);
        }
    } else {
        $limit = ($agent === 'ai') ? WS_AI_PER_PERSON : WS_CLAUDE_PER_PERSON;

        if ($waiting >= $limit) {
            return $fail(lang(array('string' => '{var:1} already has {var:2} requests of yours waiting. Please wait for those to be answered.', 'vars' => array(ws_assistant_name($agent), $limit))));
        }
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Starts a run of an assistant on a task: the request waits in the queue
 * until the assistant takes it. One run at a time on a task, and no more
 * waiting requests per person than the assistant takes from anybody. A run
 * for an MCP server's alias is Pinegrap AI's request with the server set.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $key
 * @param string $instruction
 * @return array ok, error, request_id
 */
function ws_task_delegation_run($viewer, $task, $key, $instruction)
{
    $check = ws_task_delegation_run_check($viewer, $task, $key);

    if (!$check['ok']) {
        return $check + array('request_id' => 0);
    }

    $agent = ws_assistant_agent($key);
    $server_id = ws_assistant_mcp_id($key);

    // Written with its assistant in one go: a request to Pinegrap AI must
    // never sit in the table as Claude's, where Claude's run would take it,
    // nor a request to an alias as Pinegrap AI's own, nor one to a server's
    // own agent as Pinegrap AI's (mcp_agent.php takes agent mcp).
    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();

    db("INSERT INTO ws_ai_requests (channel_id, message_id, task_id, note_text, requested_by, status, agent, mcp_task_note, created_at" . (($server_id > 0) ? ', mcp_server_id' : '') . $pv_column . ")
        VALUES ('0', '0', '" . (int) $task['id'] . "', '" . e(ws_delegation_instruction_clean($instruction)) . "',
            '" . (int) $viewer['id'] . "', 'queued', '" . e($agent) . "', '" . (ws_assistant_is_agent($key) ? ws_agent_wake_cause(ws_agent_call_by_person()) : '') . "', '" . time() . "'" . (($server_id > 0) ? ", '" . $server_id . "'" : '') . $pv_value . ")");

    $request_id = (int) mysqli_insert_id(db::$con);

    if ($request_id <= 0) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'request_id' => 0);
    }

    // An app agent with a push door is knocked at once, as for a message
    // that wakes it; a poll door reads its list, a model agent is run by
    // the site (model_agents.php).
    $row = ws_assistant_is_agent($key) ? ws_assistant_agent_row($key) : null;

    if ($row && ((string) $row['kind'] === 'app') && ((string) $row['door_kind'] === 'push') && function_exists('ws_agent_knock')) {
        ws_agent_knock($row, $request_id);
    }

    return array('ok' => true, 'error' => '', 'request_id' => $request_id);
}

/**
 * Whether the person may hand a task to this assistant: the checks of
 * ws_task_delegate() and of the run it starts, made on their own so that the
 * API's dry run meets the same refusals.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $key
 * @return array ok, error
 */
function ws_task_delegate_check($viewer, $task, $key)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };

    if (!ws_delegation_ready()) {
        return $fail(lang('Invalid request.'));
    }

    if (!ws_can_edit_task($viewer, $task)) {
        return $fail(lang('You may not hand this task to an assistant.'));
    }

    if (!ws_task_is_open($task['status'])) {
        return $fail(lang('Only an open task can be handed to an assistant.'));
    }

    $current = (string) ($task['delegate'] ?? '');

    if (($current !== '') && ($current !== $key) && ws_task_delegation_open_run($task['id'])) {
        return $fail(lang(array('string' => 'The task is with {var:1}, which is still working on it. Stop it first.', 'vars' => ws_assistant_name($current))));
    }

    return ws_task_delegation_run_check($viewer, $task, $key);
}

/**
 * Hands a task to an assistant and starts its first run. The person stays
 * on the task: a task nobody is on gets the person who hands it over, unless
 * it waits in a department's pool. Handing it again to the assistant it is
 * already with is one more run.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $key
 * @param string $instruction
 * @return array ok, error, request_id
 */
function ws_task_delegate($viewer, $task, $key, $instruction)
{
    $check = ws_task_delegate_check($viewer, $task, $key);

    if (!$check['ok']) {
        return $check + array('request_id' => 0);
    }

    $assignees = ws_task_assignee_ids($task['id']);
    $current = (string) ($task['delegate'] ?? '');
    $run = ws_task_delegation_run($viewer, $task, $key, $instruction);

    if (!$run['ok']) {
        return $run;
    }

    if ($current !== $key) {
        db("UPDATE ws_tasks SET delegate = '" . e($key) . "', delegated_by = '" . (int) $viewer['id'] . "', delegated_at = '" . time() . "', updated_at = '" . time() . "'
            WHERE id = '" . (int) $task['id'] . "'");

        if (empty($assignees) && ((int) $task['department_id'] === 0)) {
            ws_task_set_assignees($viewer, $task['id'], array((int) $viewer['id']));
            $assignees = array((int) $viewer['id']);
        }

        if (function_exists('pg_announce')) {
            pg_announce('workspace.task.delegated', ws_task_event_payload(ws_task($task['id']), $assignees) + array(
                'agent'        => $key,
                'delegated_by' => (int) $viewer['id'],
                'request_id'   => (int) $run['request_id'],
            ));
        }
    }

    return $run;
}

/**
 * Why a person may not stop a run or take a task back, from what they are
 * to it. The person who asked for the run stops it even when they may only
 * see the task (a note starts a run for anybody who sees it); taking the task
 * back from its assistant changes the task, so it needs the right to change
 * it. Pure.
 *
 * @param bool $mine      the run under way was asked for by this person
 * @param bool $can_edit  the person may change the task
 * @param bool $take_back the task is with an assistant and is to be taken back
 * @return string '' | edit
 */
function ws_task_delegation_stop_problem($mine, $can_edit, $take_back)
{
    if ($can_edit) {
        return '';
    }

    return ($mine && !$take_back) ? '' : 'edit';
}

/**
 * Whether the person may stop the assistant's run on a task, and with
 * $undelegate take the task back: the checks of ws_task_delegation_stop(),
 * made on their own so that the API's dry run meets the same refusals.
 *
 * @param array $viewer
 * @param array $task
 * @param bool  $undelegate
 * @return array ok, error, run (the run under way, null when there is none)
 */
function ws_task_delegation_stop_check($viewer, $task, $undelegate = false)
{
    if (!ws_delegation_ready()) {
        return array('ok' => false, 'error' => lang('Invalid request.'), 'run' => null);
    }

    $run = ws_task_delegation_open_run($task['id']);
    $mine = $run && ((int) $run['requested_by'] === (int) $viewer['id']);
    $take_back = $undelegate && ((string) ($task['delegate'] ?? '') !== '');

    if (ws_task_delegation_stop_problem($mine, ws_can_edit_task($viewer, $task), $take_back) !== '') {
        return array('ok' => false, 'error' => lang('You may not change this task.'), 'run' => null);
    }

    return array('ok' => true, 'error' => '', 'run' => $run);
}

/**
 * Stops the assistant's run on a task, and with $undelegate takes the task
 * back from it. The person who asked for the run, or anybody who may change
 * the task.
 *
 * @param array $viewer
 * @param array $task
 * @param bool  $undelegate
 * @return array ok, error
 */
function ws_task_delegation_stop($viewer, $task, $undelegate)
{
    $check = ws_task_delegation_stop_check($viewer, $task, $undelegate);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error']);
    }

    $run = $check['run'];

    if ($run) {
        $reason = lang(array('string' => 'Stopped by {var:1}.', 'vars' => ws_person_name($viewer['id'])));

        // A server's own agent working on the run in the background is
        // stopped on the server too (mcp_agent.php).
        if (((string) ($run['agent'] ?? '') === 'mcp') && function_exists('ws_mcp_agent_task_stop')) {
            if (function_exists('set_time_limit')) {
                pg_time_limit(WS_MCP_AGENT_POLL_TIMEOUT * 2 + 30);
            }

            ws_mcp_agent_task_stop($run, $reason, 'cancelled');
        }

        db("UPDATE ws_ai_requests SET status = 'cancelled', error = '" . e($reason) . "',
                answered_at = '" . time() . "', ai_state = NULL
            WHERE task_id = '" . (int) $task['id'] . "' AND status IN ('queued', 'sent', 'running')");
    }

    if ($undelegate && ((string) ($task['delegate'] ?? '') !== '')) {
        db("UPDATE ws_tasks SET delegate = '', delegated_by = 0, delegated_at = 0, updated_at = '" . time() . "' WHERE id = '" . (int) $task['id'] . "'");
    }

    return array('ok' => true, 'error' => '');
}

/**
 * Keeps an assistant's answer on its run: shown on the task, and the person
 * who asked is told. A run that was stopped meanwhile keeps its state.
 *
 * @param array  $row  the request
 * @param string $text
 * @return bool written
 */
function ws_task_delegation_answer($row, $text)
{
    $now = time();

    db("UPDATE ws_ai_requests SET status = 'answered', note_reply = '" . e(ws_tokens_normalise(trim((string) $text))) . "',
            answered_at = '" . $now . "', claimed_at = IF(claimed_at = 0, '" . $now . "', claimed_at), error = '', ai_state = NULL
        WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");

    if (mysqli_affected_rows(db::$con) < 1) {
        return false;
    }

    ws_task_delegation_told($row, 'answered');

    return true;
}

/**
 * Tells the person who asked that a run ended, answered or not, and
 * announces it.
 *
 * @param array  $row
 * @param string $status answered | failed
 */
function ws_task_delegation_told($row, $status)
{
    $task = ws_task((int) $row['task_id']);

    if (!$task) {
        return;
    }

    // Nobody is told about a task they can no longer see.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');

    if (ws_request_place($row)['ok']) {
        ws_notify((int) $row['requested_by'], 'task_assistant', array('task_id' => (int) $task['id'], 'actor_id' => 0));
    }

    if (function_exists('pg_announce')) {
        pg_announce('workspace.task.assistant_answered', ws_task_event_payload($task, ws_task_assignee_ids($task['id'])) + array(
            'agent'        => ws_task_run_key($row),
            'request_id'   => (int) $row['id'],
            'requested_by' => (int) $row['requested_by'],
            'outcome'      => $status,
        ));
    }
}

/**
 * The read of ws_task_delegation_earlier(), the latest first.
 *
 * @param int $task_id
 * @param int $before_id
 * @return string
 */
function ws_task_delegation_earlier_sql($task_id, $before_id)
{
    return "SELECT id, agent, note_text, note_reply, status, error, requested_by, created_at" . ws_delegation_server_column() . " FROM ws_ai_requests
        WHERE task_id = '" . (int) $task_id . "' AND status IN ('answered', 'failed')"
        . (((int) $before_id > 0) ? " AND id < '" . (int) $before_id . "'" : '')
        . (function_exists('ws_proposal_where') ? " AND " . ws_proposal_where('', false) : '') . "
        ORDER BY id DESC LIMIT " . WS_DELEGATION_EARLIER;
}

/**
 * The runs on a task a new run is told about: what the assistants were
 * asked and what they answered, oldest first. An application's proposal
 * (proposals.php) is left out: nobody asked for it, and its words would
 * reach the model as earlier work the person had asked for.
 *
 * @param array $task
 * @param int   $before_id only runs before this request
 * @return array[] request_id, agent (the assistant's key), instruction, status, answer, error, asked_by, at
 */
function ws_task_delegation_earlier($task, $before_id = 0)
{
    if (!ws_delegation_ready()) {
        return array();
    }

    $rows = ws_row_ahead('earlier_runs', $before_id);

    if ($rows === false) {
        $rows = (array) db_items(ws_task_delegation_earlier_sql($task['id'], $before_id));
    }

    $out = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');

    foreach (array_reverse($rows) as $row) {
        $out[] = array(
            'request_id'  => (int) $row['id'],
            'agent'       => ws_task_run_key($row),
            'instruction' => (string) $row['note_text'],
            'status'      => (string) $row['status'],
            'answer'      => ((string) $row['status'] === 'answered') ? (string) $row['note_reply'] : '',
            'error'       => ws_fail_short(ws_fail_said($row), WS_DELEGATION_EARLIER_FAIL),
            'asked_by'    => (int) $row['requested_by'],
            'at'          => (int) $row['created_at'],
        );
    }

    return $out;
}

/**
 * Where a run stands, as the drawer's line says it.
 *
 * @param array $viewer
 * @param array $row
 * @return array status, label, icon
 */
function ws_task_delegation_state($viewer, $row)
{
    if ((string) ($row['agent'] ?? 'claude') === 'ai') {
        return ws_ai_request_state($viewer, $row);
    }

    if (((string) ($row['agent'] ?? '') === 'mcp') && function_exists('ws_mcp_agent_request_state')) {
        return ws_mcp_agent_request_state($row, $viewer);
    }

    // A proposal an application made on the task (proposals.php).
    if (ws_task_run_is_proposal($row)) {
        return ws_proposal_request_state($row);
    }

    return ws_claude_request_state($viewer, $row);
}

/**
 * The assistant part of a task's drawer: who the task is with, the runs on
 * it with their answers, and what the reader may do.
 *
 * @param array $viewer
 * @param array $task
 * @return array|null null where the module is not there
 */
function ws_task_delegation_detail($viewer, $task)
{
    if (!ws_delegation_ready()) {
        return null;
    }

    $assignees = ws_task_assignee_ids($task['id']);
    $can_edit = ws_can_edit_task($viewer, $task, $assignees);
    $assistants = array();

    foreach (ws_assistants() as $key => $assistant) {
        // A registry agent is offered for a task of a channel that allows
        // it, the check ws_task_delegate() makes (ws_agent_task_problem()).
        $is_agent = ws_assistant_is_agent($key);

        if (!ws_task_drawer_offers($assistant, $is_agent ? ws_agent_task_problem($key, $task) : '')) {
            continue;
        }

        $server_id = ws_assistant_mcp_id($key);
        $server = ($server_id > 0) ? ws_mcp_server($server_id) : null;
        $connect = null;

        if ($server) {
            // A server people sign in to, where the reader has no account
            // yet (neither their own nor the site's): they connect their own
            // from here. A server that is an agent itself needs no Pinegrap
            // AI.
            $agent = (ws_assistant_agent($key) === 'mcp');
            $problem = $agent ? ws_mcp_agent_problem($server, $viewer) : ws_mcp_ask_problem($server, $viewer);
            $able = $agent || ws_ai_ready();
            $ready = $able && ($problem === '');

            if ($able && ($problem !== '') && ($server['auth_kind'] === 'oauth')) {
                $connect = array('server_id' => (int) $server['id'], 'alias' => (string) $server['alias']);
            }
        } elseif ($is_agent) {
            $ready = true;
        } else {
            $ready = ($key === 'ai') ? ws_ai_ready() : ws_claude_ready();
        }

        $assistants[] = array(
            'key'     => $key,
            'name'    => $assistant['name'],
            'title'   => $server ? (string) $server['name'] : '',
            'icon'    => $assistant['icon'],
            'avatar'  => $assistant['avatar'],
            'ready'   => $ready,
            'connect' => $connect,
        );
    }

    $rows = (array) db_items("SELECT * FROM ws_ai_requests
        WHERE task_id = '" . (int) $task['id'] . "'
        ORDER BY id DESC LIMIT " . WS_DELEGATION_RUNS_SHOWN);

    // An older run whose proposals still wait stays in view, or they could
    // not be applied.
    $shown = array_map(function ($row) {
        return (int) $row['id'];
    }, $rows);

    $older = (array) db_values("SELECT DISTINCT request_id FROM ws_ai_changes
        WHERE task_id = '" . (int) $task['id'] . "' AND channel_id = 0 AND status = 'pending'"
        . (empty($shown) ? '' : " AND request_id NOT IN (" . implode(',', $shown) . ")"));

    if (!empty($older)) {
        $rows = array_merge($rows, (array) db_items("SELECT * FROM ws_ai_requests
            WHERE id IN (" . implode(',', array_map('intval', $older)) . ") AND task_id = '" . (int) $task['id'] . "'
            ORDER BY id DESC"));
    }

    $tokens = array();
    $people_ids = array((int) ($task['delegated_by'] ?? 0));

    foreach ($rows as $row) {
        $tokens = array_merge($tokens, ws_tokens((string) $row['note_text']), ws_tokens((string) $row['note_reply']));
        $people_ids[] = (int) $row['requested_by'];
    }

    $refs = ws_refs_resolve($viewer, $tokens);
    $people = ws_people(array_unique(array_filter($people_ids)));
    $changes = ws_changes_map_chains($viewer, ws_changes_map($viewer, array_map(function ($row) {
        return (int) $row['id'];
    }, $rows), 'request_id'));
    $runs = array();
    $open = false;
    $waiting = 0;
    $drawing = false;
    ws_ai_cards_load();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
    $pages = ws_ai_pages_places(array_column($rows, 'id'));

    foreach ($rows as $row) {
        $agent = (string) ($row['agent'] ?? 'claude');
        $key = ws_task_run_key($row);
        // Longer than its line, or on several: the reason is drawn whole in
        // the answer's place and the line says the state alone.
        $said = ((string) $row['status'] === 'failed') ? ws_fail_said($row) : '';
        $said = ($said !== (string) $row['error']) ? $said : '';
        $state = ws_task_delegation_state($viewer, ($said !== '') ? array('error' => '', 'note_reply' => '') + $row : $row);
        $running = ws_delegation_status_open($row['status']);
        $open = $open || $running;

        $proposed = $changes[(int) $row['id']] ?? array();

        foreach ($proposed as $change) {
            $waiting += ($change['status'] === 'pending') ? 1 : 0;
        }

        $made = ws_ai_made_of($viewer, $row);
        $drawing = $drawing || !empty($made['waiting']);

        // A page it proposed to change stands in the asker's talk.
        $line = ws_ai_task_page_line($viewer, $row, $pages[(int) $row['id']] ?? null);
        $answer = ((string) $row['status'] === 'answered') ? (string) $row['note_reply'] : $said;

        $runs[] = array(
            'id'          => (int) $row['id'],
            'agent'       => $agent,
            'assistant'   => array('name' => ws_assistant_name($key), 'avatar' => ws_assistant_avatar($key), 'app' => true),
            // An application's proposal: asked_by is the person its cards
            // wait for, not somebody who asked for it.
            'proposal'    => ws_task_run_is_proposal($row),
            'asked_by'    => $people[(int) $row['requested_by']]['name'] ?? ws_person_name($row['requested_by']),
            'asked_at'    => ws_time_label($row['created_at']),
            'instruction' => ((string) $row['note_text'] !== '') ? ws_render_body((string) $row['note_text'], $refs) : '',
            'answer'      => ($answer !== '') ? ws_render_body($answer . (($line !== '') ? "\n\n" . $line : ''), $refs) : '',
            'answered_at' => ((int) $row['answered_at'] > 0) ? ws_time_label($row['answered_at']) : '',
            'status'      => (string) $row['status'],
            'label'       => $state['label'],
            'icon'        => $state['icon'],
            'open'        => $running,
            'mine'        => ((int) $row['requested_by'] === (int) $viewer['id']),
            'changes'     => $proposed,
            // A permission its application lacked (assistant_permission_card.php).
            'permission'  => ws_ai_permission_card_seen($row, $viewer),
            // What it drew and wrote (assistant_task_cards.php).
            'made'        => $made,
        );
    }

    $delegate = (string) ($task['delegate'] ?? '');
    $with = null;

    if ($delegate !== '') {
        $with = array(
            'key'    => $delegate,
            'name'   => ws_assistant_name($delegate),
            'icon'   => ws_assistant_mcp_icon($delegate),
            'by'     => $people[(int) $task['delegated_by']]['name'] ?? ws_person_name($task['delegated_by']),
            'at'     => ((int) $task['delegated_at'] > 0) ? ws_time_label($task['delegated_at']) : '',
        ) + ws_assistant_face($delegate);
    }

    // The run under way, which an application's proposal written after it
    // began does not hide.
    $first = ws_task_delegation_open_row($rows);

    // A run of an MCP server's own agent that waits for its asker's approval
    // (mcp_agent.php) has nothing for the screens to carry on until then.
    $carried = $open && $first && !(((string) $first['agent'] === 'mcp') && ((string) $first['status'] === 'sent'));

    return array(
        'delegate'   => $with,
        'assistants' => $assistants,
        'runs'       => $runs,
        'open'       => $open,
        // Something of a run is still being drawn.
        'drawing'    => $drawing,
        'open_agent' => $carried ? (string) $first['agent'] : '',
        'can_hand'   => $can_edit && ws_task_is_open($task['status']) && !empty($assistants),
        'can_stop'   => $open && ($can_edit || ($first && ((int) $first['requested_by'] === (int) $viewer['id']))),
        'can_take'   => $can_edit && ($delegate !== ''),
        'waiting'    => $waiting,
        'max'        => WS_DELEGATION_INSTRUCTION_MAX,
    );
}

/**
 * How many changes the assistants proposed on each of these tasks wait to be
 * applied or set aside.
 *
 * @param int[] $task_ids
 * @return array task id => count
 */
function ws_task_delegation_waiting_map($task_ids)
{
    $task_ids = array_values(array_filter(array_map('intval', (array) $task_ids)));

    if (empty($task_ids) || !ws_delegation_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT task_id, COUNT(*) AS waiting FROM ws_ai_changes
        WHERE task_id IN (" . implode(',', $task_ids) . ") AND channel_id = 0 AND status = 'pending'
        GROUP BY task_id") as $row) {
        $out[(int) $row['task_id']] = (int) $row['waiting'];
    }

    return $out;
}

/**
 * The assistant on a run under way on each of these tasks, for those that
 * have one.
 *
 * @param int[] $task_ids
 * @return array task id => assistant key (mcp:<server id> for an alias)
 */
function ws_task_delegation_open_map($task_ids)
{
    $task_ids = array_values(array_filter(array_map('intval', (array) $task_ids)));

    if (empty($task_ids) || !ws_delegation_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT task_id, agent" . ws_delegation_server_column() . " FROM ws_ai_requests
        WHERE task_id IN (" . implode(',', $task_ids) . ") AND status IN ('queued', 'sent', 'running')
        ORDER BY id") as $row) {
        $out[(int) $row['task_id']] = ws_task_run_key($row);
    }

    return $out;
}

/**
 * A run started on the screen goes on at once: Claude's routine is fired,
 * Pinegrap AI is carried on by the screen that waits (ws_ai_kick).
 *
 * @param string $key
 */
function ws_task_delegation_start($key)
{
    if (($key === 'claude') && function_exists('ws_claude_dispatch')) {
        ws_claude_dispatch();
    }
}

/**
 * A run of an assistant on a task started by a note that calls it by name.
 * The note is the instruction; the task is not handed over.
 *
 * @param array  $viewer
 * @param array  $task
 * @param string $body the note
 * @return string a sentence when the assistant could not be asked, '' otherwise
 */
function ws_task_delegation_from_note($viewer, $task, $body)
{
    $key = ws_assistant_called($body);

    if ($key === '') {
        return ws_task_delegation_alias_problem($viewer, $body);
    }

    $run = ws_task_delegation_run($viewer, $task, $key, $body);

    if (!$run['ok']) {
        return $run['error'];
    }

    ws_task_delegation_start($key);

    return '';
}

/**
 * Why a note that writes an MCP server's alias asked nobody: the server is
 * turned off or has no tool on, or Pinegrap AI, which answers for it, is not
 * connected - for a server that is an agent itself, the tool that takes its
 * messages can no longer take them. In a channel the same message gets
 * these words as a system message (ai.php, mcp_agent.php); a note has its
 * notice instead.
 *
 * @param array  $viewer
 * @param string $body the note
 * @return string a sentence, '' when no alias is written
 */
function ws_task_delegation_alias_problem($viewer, $body)
{
    $server = ws_assistant_alias_named($body);

    if (!$server) {
        return '';
    }

    if (function_exists('ws_mcp_agent_on') && ws_mcp_agent_on($server)) {
        return ws_mcp_agent_problem($server);
    }

    $problem = ws_mcp_ask_problem($server);

    if ($problem !== '') {
        return $problem;
    }

    return ws_assistant('ai') ? '' : ws_plain_text($viewer, ws_ai_setup_hint());
}

/**
 * The task a run is for, as the assistant reads it: the task, the people,
 * its notes, and what the assistants were asked and answered on it before.
 *
 * @param array      $asker
 * @param array      $row   the request
 * @param array|null $refs  the tagged records of the earlier runs as the
 *                          asker sees them, read here when the caller has none
 * @return array|null null when the task is gone or the person who asked may
 *                    no longer see it
 */
function ws_task_delegation_context($asker, $row, $refs = null)
{
    $task = ws_task((int) $row['task_id']);

    if (!$task || !ws_can_see_task($asker, $task)) {
        return null;
    }

    $earlier = array();

    foreach (ws_task_delegation_earlier($task, (int) $row['id']) as $item) {
        $earlier[] = array(
            'request_id'  => (int) ($item['request_id'] ?? 0),
            'agent'       => ws_assistant_name($item['agent']),
            'asked_by'    => ws_person_name($item['asked_by']),
            'instruction' => ws_plain_text($asker, $item['instruction'], $refs),
            'answer'      => ($item['status'] === 'answered') ? ws_plain_text($asker, $item['answer'], $refs) : '',
            'error'       => $item['error'],
        );
    }

    return array(
        'task'         => $task,
        'delegated'    => ((string) ($task['delegate'] ?? '') === ws_task_run_key($row)),
        'delegated_by' => (int) ($task['delegated_by'] ?? 0),
        'earlier'      => $earlier,
    );
}

/**
 * Every text assets/js/workspace_task_delegate.js shows.
 *
 * @return array
 */
function ws_delegation_js_strings()
{
    // An MCP server's alias written in a note asks it too: the first one
    // is named as the example.
    $alias = '';

    foreach (ws_assistants() as $key => $assistant) {
        if (ws_assistant_mcp_id($key) > 0) {
            $alias = $assistant['handle'];
            break;
        }
    }

    return array(
        'dg_title'         => lang('Assistant'),
        'dg_hand'          => lang('Hand to an assistant'),
        'dg_instruction'   => lang('What should it do? Left empty, it works from the task itself.'),
        'dg_follow'        => lang('Write to the assistant'),
        'dg_follow_hint'   => lang('Another instruction on the same task; it sees what it answered before.'),
        'dg_send'          => lang('Send'),
        'dg_with'          => ws_js_template('Assistant: {var:1}', 1),
        'dg_with_meta'     => ws_js_template('Handed over by {var:1}, {var:2}', 2),
        'dg_responsible'   => lang('The people on the task stay responsible. What the assistant proposes waits for the person who asked to apply it.'),
        'dg_stop'          => lang('Stop'),
        'dg_stop_confirm'  => lang('Stop the assistant\'s work on this task?'),
        'dg_take_back'     => lang('Take the task back'),
        'dg_take_confirm'  => lang('Take the task back from the assistant? A run under way is stopped.'),
        'dg_asked'         => ws_js_template('{var:1} asked, {var:2}', 2),
        'dg_proposed'      => ws_js_template('Proposed for {var:1}, {var:2}', 2),
        'dg_no_instruction' => lang('No instruction: the task itself.'),
        'dg_none'          => ($alias !== '')
            ? lang(array('string' => 'No assistant has worked on this task yet. A note that writes @ai, @Claude or an MCP server\'s alias such as {var:1} asks one too.', 'vars' => $alias))
            : lang('No assistant has worked on this task yet. A note that writes @ai or @Claude asks one too.'),
        'dg_not_ready'     => lang('not ready'),
        'dg_not_chosen'    => lang('— Not selected —'),
        'dg_started'       => lang('The task was handed to the assistant.'),
        'dg_sent'          => lang('Sent to the assistant.'),
        'dg_change_done'   => lang('The change was applied.'),
        'dg_waiting'       => ws_js_template('{var:1} proposed change(s) wait for approval', 1),
        'dg_waiting_short' => ws_js_template('{var:1} awaiting approval', 1),
        'dg_connect_first' => ws_js_template('@{var:1} has no account for you yet: connect your own account first.', 1),
    );
}

/**
 * What the screens are told about delegation when they open.
 *
 * @return array
 */
function ws_delegation_js_config()
{
    return array('ready' => ws_delegation_ready() && !empty(array_filter(ws_assistants(), 'ws_assistant_takes_tasks')));
}
