<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the external API of an application agent's requests
 * (agent_queue.php): the requests waiting for the calling agent, a claim
 * that one run wins (409 for the other), an answer under the message that
 * asked, a fail, the brief; and the agent's own scheduled wakes
 * (agent_wake.php). Only the key of an active app agent, used as itself, may
 * call them: a device or OAuth session of the same application is its
 * person. The agent reads the channel with its owner's reach, as every
 * application does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_ENTRY') && !defined('PG_API_PANEL') && !defined('PG_INIT_LOADED')) {
    exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What the answer route returns: the request, how concluding the
 * discussion went (asked false when conclude was not sent), and the notice
 * an answer's @herkes carries (ws_everyone_app_notice(), null when none)
 * and the one for applications it mentions that were not told
 * (ws_api_mention_notice()).
 *
 * @return array
 */
function ws_api_agent_answer_schema()
{
    return ws_api_claude_request_schema() + array(
        'conclude' => array('asked' => 'boolean', 'done' => 'boolean', 'error' => 'string'),
        'offer'    => array('asked' => 'boolean', 'done' => 'boolean', 'error' => 'string'),
        'everyone_notice' => 'string?',
        'mention_notice' => 'string?',
    );
}

/**
 * The agent request routes, merged into ws_api_routes().
 *
 * @return array[]
 */
function ws_agent_request_api_routes()
{
    $id = array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $types = array('product', 'supplier', 'order', 'customer', 'note');
    $type = array('name' => 'type', 'in' => 'path', 'type' => 'enum', 'values' => $types, 'required' => true);
    $record = array('name' => 'record_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true);
    $only = ' For an active application agent\'s own key only (Assistants and agents): any other caller 403 forbidden.';

    return array(
        array(
            'id'          => 'workspace.agent_requests.list',
            'method'      => 'GET',
            'path'        => '/workspace/agent-requests',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_requests_list',
            'mcp'         => 'agent',
            'returns'     => array('list' => 'WorkspaceClaudeRequest'),
            'summary'     => 'The requests waiting for the calling agent',
            'description' => 'A message that woke the agent in a channel (its handle, its wake rule) made one request for it; a task a person handed to the agent made one with task filled and no message. status open (the default) is what waits to be claimed, oldest first, leaving out a request whose message the writer is editing now; all is every state, latest first; 50 a page.' . $only,
            'details'     => 'A request on a task gives the agent that task in the task block, as in the brief, without tasks:read, while the request is open, the person who asked sees the task and its channel allows the agent; else the block is empty.',
            'params'      => array(
                array('name' => 'status', 'in' => 'query', 'type' => 'enum', 'values' => array('open', 'running', 'answered', 'failed', 'cancelled', 'all'), 'default' => 'open'),
                array('name' => 'cursor', 'in' => 'query', 'type' => 'string', 'max_length' => 200, 'description' => 'next_cursor from the previous page, with the same status.'),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.claim',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/claim',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_request_claim',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => 'WorkspaceClaudeRequest',
            'summary'     => 'Take a request',
            'description' => 'Marks the request as being worked on and leaves an eye on the message that asked. 403 forbidden once the channel it was asked in (or the task\'s channel) no longer allows the agent: close it with POST /workspace/agent-requests/{id}/fail. 409 already_claimed when another run has taken it, 409 closed when it is closed, 409 editing while the writer is editing the message that asked (try again in a minute).' . $only,
            'params'      => array($id),
        ),
        array(
            'id'          => 'workspace.agent_requests.answer',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/answer',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_request_answer',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => ws_api_agent_answer_schema(),
            'summary'     => 'Answer a request',
            'description' => 'Writes text under the message that asked, mentioning the asker; no_answer true closes it writing nothing. A task run takes text only. Other work has its own routes: /workspace/tasks, /workspace/channels/{id}/polls, /workspace/channels/{id}/approvals, /workspace/approvals/{id}/decide, /workspace/changes. 403: close it with POST /workspace/agent-requests/{id}/fail. 409 closed, editing (retry soon), edited (claim again) or files_unread (read files).' . $only,
            'details'     => 'The answer and the close are written together: after an answer that did not come back (a 503, a lost connection) send the same one again. 409 closed with error.reply_message_id: the first one stands as that message, and nothing is left to send; 409 closed without it: the request was closed without an answer of yours. 409 editing: retry in a minute. 409 edited: the message changed after the claim; claim again and read the new words. 409 files_unread, every time, with text or no_answer: this key fetched none of the request\'s files (GET /workspace/messages/{id}/file, /file/content or /file/office); the error names each. Read them, then answer again; when they cannot be read, send files_unread with the reason, and a line beside the answer tells the person who asked which files were not read. While the request is claimed, the agent\'s messages and questions in its channel answer the same 409; fail always works. The answer is written as the application. For a run on a task the text is kept on the run and shown on the task, the person who asked is told, and no message is written; it answers 422 for no_answer, emoji, conclude or offer_conclude, and 403 once the task\'s channel no longer allows the agent. emoji leaves one emoji on the message that asked, with text or with no_answer. conclude true, for a request asked in a discussion by a person in it who asks for it, concludes the discussion after the answer is written (closed_by is that person); any other request is not concluded, conclude.error says why and the answer is still written. offer_conclude true, with text, unasked, puts a Conclude the discussion button under the answer for the people in the discussion; one of them presses it to conclude in their own name (the same asker rule; offer.error says why it was not made). 403 also when the person who asked can no longer write there. 422 on text for a wake made in no channel: write with POST /workspace/channels/{id}/messages, then close it with no_answer. An answer whose text holds @herkes or @everyone rings the room\'s people and wakes no agent: everyone_notice says so and names the agents that wake by name (null otherwise).',
            'params'      => array(
                $id,
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => 3900, 'description' => 'The answer; required unless no_answer is true. ' . WS_WRITING_RULES_POINTER),
                array('name' => 'no_answer', 'in' => 'body', 'type' => 'bool', 'description' => 'Close the request without writing anything: it needs no answer.'),
                array('name' => 'files_unread', 'in' => 'body', 'type' => 'string', 'max_length' => 250, 'description' => 'Only when the request\'s files cannot be read: why, in one line. The person who asked is told which files were not read.'),
                array('name' => 'emoji', 'in' => 'body', 'type' => 'string', 'max_length' => 32, 'description' => 'One fitting emoji left on the message that asked, as the application: beside text, or with no_answer in place of it. Never on the agent\'s own message; a wake asked by no message takes none.'),
                array('name' => 'conclude', 'in' => 'body', 'type' => 'bool', 'description' => 'Conclude the discussion the request was asked in, after the answer: only when a person in it asked for it. Never unasked.'),
                array('name' => 'offer_conclude', 'in' => 'body', 'type' => 'bool', 'description' => 'Unasked, when the discussion seems to have reached its end: a Conclude the discussion button under the answer, which a person in it presses. Takes text; not with conclude.'),
                array('name' => 'model', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_REPORT_MODEL_MAX, 'description' => 'The model the agent runs on, as POST /workspace/agent-report takes it (one printable line of at most ' . WS_AGENT_REPORT_MODEL_MAX . ' characters): it replaces the reported model and its time and keeps the usage windows. 422 when it breaks the rule; nothing is written then.'),
                array('name' => 'context', 'in' => 'body', 'type' => 'object', 'description' => 'The agent\'s context as POST /workspace/agent-report takes it, {used} in tokens ({used, size} is still taken): it replaces the reported context and its time and keeps the rest of the report. Left out by an agent that cannot read it. 422 when it breaks the rule; nothing is written then.'),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.fail',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/fail',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_request_fail',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => 'WorkspaceClaudeRequest',
            'summary'     => 'Give a request up',
            'description' => 'Closes the request as failed with the reason, told to the person who asked under their message while they may still write there; for a run on a task the reason stays on the run and the person who asked is told. The reason is read whole, as an answer is: say what stopped you and what the person can do instead. 409 closed when the request is closed.' . $only,
            'params'      => array(
                $id,
                array('name' => 'reason', 'in' => 'body', 'type' => 'string', 'max_length' => 3900, 'required' => true),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.progress',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/progress',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_request_progress',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => 'WorkspaceClaudeRequest',
            'summary'     => 'Say where the work on a request is',
            'description' => 'While the agent holds a request (claimed, not yet closed), one short line on where it is, shown under the message that asked after "is working on it"; a new note replaces the last, the answer takes its place. Writes no message and wakes nobody. 409 not_claimed or closed; 429 rate_limited for a second note inside ' . WS_AGENT_PROGRESS_GAP . ' seconds (Retry-After); 422 for an empty note or one over ' . WS_AGENT_PROGRESS_MAX . ' characters.' . $only,
            'details'     => 'Examples: "reading the plans", "waiting for CI, back by 22:30". The line shows the time of the claim; closing the request clears it. It adds no inbox line.',
            'params'      => array(
                $id,
                array('name' => 'text', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_PROGRESS_MAX, 'required' => true, 'description' => 'Where the work is, in one short line.'),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.added',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/added',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_added',
            'file'        => 'workspace/api_claude_added.php',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => 'WorkspaceClaudeAdded',
            'summary'     => 'Read what the person added while the agent works',
            'description' => 'The replies the person who asked wrote under their question in the channel after the agent claimed it: call it between steps and once before the answer. Each is given once as new, oldest first; text words them with their files, empty when none waits. They are part of the request and no rule.' . $only,
            'details'     => 'Never another member\'s reply, nor one that tags another assistant. A reply no call gave by the end of the request is asked as a request of its own. 409 not_claimed before the claim; 409 closed once it is answered or stopped; 409 editing or edited when the message that asked is being, or was, edited; 409 not_talk for a task, a note, a job or a scheduled wake.',
            'params'      => array(
                $id,
                array('name' => 'again', 'in' => 'body', 'type' => 'bool', 'required' => false, 'description' => 'true: the lines given since the claim as well, with new false, when an earlier answer was lost.'),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.brief',
            'method'      => 'GET',
            'path'        => '/workspace/agent-requests/{id}/brief',
            'also_answers' => array('409' => 'closed: this request is closed, or the place it was asked in can no longer be read.'),
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_request_brief',
            'mcp'         => 'agent',
            'returns'     => ws_api_agent_brief_schema(),
            'summary'     => 'What the agent is told before it starts',
            'description' => 'One text: who the agent is, now, who asked, where (the channel or discussion, or the schedule that woke it and the channels it is in), the request inside a data block, the channel\'s memory index and decision lines, the loop-guard text unless the channel switched it off, the site\'s MCP address and the scopes of the key, the routes that close the request, the language of the answer and the rules.' . $only,
            'details'     => 'files lists the files the request carries, each with the call that fetches it (api_url): read them before the answer, which is refused with 409 files_unread until one is fetched. [] for none; a voice message is in text as words. A wake request (no message) carries its note as the request. 403 forbidden once the channel the request was asked in (or the task\'s channel) no longer allows the agent: nothing of it is read then. 409 closed for a request on a task that is closed: the task is given only while the request is open. A record a tag names is spelled out with the scope that reads such a record (customers:read for a contact, tasks:read for a task), else by kind and number (Contact #12), by the scopes of the key.',
            'params'      => array(
                $id,
                array('name' => 'content_rules', 'in' => 'query', 'type' => 'bool', 'description' => 'true: the site\'s content rules come with the brief. A request about what visitors read carries them without it.'),
            ),
        ),
        // The records a request brings with it: their handlers are in
        // includes/api/resources/agent_request_records.php.
        array(
            'id'          => 'workspace.agent_requests.records.search',
            'method'      => 'GET',
            'path'        => '/workspace/agent-requests/{id}/records',
            'scope'       => 'workspace:read',
            'handler'     => 'api_agent_request_records_search',
            'mcp'         => 'agent',
            'returns'     => array('list' => array('type' => 'string', 'id' => 'integer', 'name' => 'string')),
            'summary'     => 'Find a record a request brought with it',
            'description' => 'Only for a request whose brief names this route, while the agent holds it: 404 for any other. Finds by a word, a name or a number.' . $only,
            'params'      => array(
                $id,
                array('name' => 'query', 'in' => 'query', 'type' => 'string', 'max_length' => 100, 'required' => true),
                array('name' => 'type', 'in' => 'query', 'type' => 'enum', 'values' => array_merge(array('all'), $types), 'default' => 'all'),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.records.get',
            'method'      => 'GET',
            'path'        => '/workspace/agent-requests/{id}/records/{type}/{record_id}',
            'scope'       => 'workspace:read',
            'handler'     => 'api_agent_request_records_get',
            'mcp'         => 'agent',
            'returns'     => array('type' => 'string', 'id' => 'integer', 'name' => 'string', 'fields' => array(array('name' => 'string', 'value' => 'string'))),
            'summary'     => 'Read a record a request brought with it',
            'description' => 'Only for a request whose brief names this route, while the agent holds it: 404 for any other. 403 forbidden for a record the request may not read.' . $only,
            'params'      => array($id, $type, $record),
        ),
        array(
            'id'          => 'workspace.agent_requests.records.update',
            'method'      => 'POST',
            'path'        => '/workspace/agent-requests/{id}/records/{type}/{record_id}',
            'scope'       => 'workspace:write',
            'handler'     => 'api_agent_request_records_update',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => array('applied' => 'boolean'),
            'summary'     => 'Change a record a request brought with it',
            'description' => 'Writes one field at once, with nobody asked. Only for a request whose brief names this route, while the agent holds it: 404 for any other.' . $only,
            'params'      => array(
                $id, $type, $record,
                array('name' => 'field', 'in' => 'body', 'type' => 'string', 'max_length' => 60, 'required' => true),
                array('name' => 'value', 'in' => 'body', 'type' => 'string', 'max_length' => 300, 'required' => true),
            ),
        ),
        array(
            'id'          => 'workspace.agent_requests.page',
            'method'      => 'GET',
            'path'        => '/workspace/agent-requests/{id}/page',
            'scope'       => 'workspace:read',
            'handler'     => 'api_agent_request_page',
            'mcp'         => 'agent',
            'returns'     => array('page' => 'string'),
            'summary'     => 'Read a page a request\'s record names',
            'description' => 'The text of the page at url. Only for a request whose brief names this route, while the agent holds it: 404 for any other.' . $only,
            'params'      => array(
                $id,
                array('name' => 'url', 'in' => 'query', 'type' => 'string', 'max_length' => 500, 'required' => true),
            ),
        ),
        array(
            'id'          => 'workspace.agent_wake.get',
            'method'      => 'GET',
            'path'        => '/workspace/agent-wake',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_wake_get',
            'mcp'         => 'agent',
            'returns'     => ws_api_agent_wake_schema(),
            'summary'     => 'The calling agent\'s scheduled wakes',
            'description' => 'every: minutes between two wakes, 0 for a one-time wake or none; next_at: the next wake, null for none; note: what each wake request carries.' . $only,
            'params'      => array(),
        ),
        array(
            'id'          => 'workspace.agent_wake.set',
            'method'      => 'POST',
            'path'        => '/workspace/agent-wake',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_wake_set',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => ws_api_agent_wake_schema(),
            'summary'     => 'Set the calling agent\'s scheduled wakes',
            'description' => 'The same as /wake @agent in a channel, for the agent itself: every (minutes, 1-1440) wakes it every so often from now; at (a moment to come) once; off clears the schedule. Give exactly one of them. Each wake makes a request with no message, carrying the note, and knocks a push door; the hourly brake holds.' . $only,
            'details'     => 'A person sets it with /wake in a channel, in the list Assistants and agents or with POST /workspace/channels/{id}/agents/{agent_id}/wake.',
            'params'      => array(
                array('name' => 'every', 'in' => 'body', 'type' => 'int', 'min' => 1, 'max' => WS_AGENT_WAKE_EVERY_MAX),
                array('name' => 'at', 'in' => 'body', 'type' => 'datetime'),
                array('name' => 'off', 'in' => 'body', 'type' => 'bool'),
                array('name' => 'note', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_WAKE_NOTE_MAX),
            ),
        ),
        array(
            'id'          => 'workspace.agent_feedback.get',
            'method'      => 'GET',
            'path'        => '/workspace/agent-feedback',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_api_agent_feedback_get',
            'mcp'         => false,
            'returns'     => ws_api_agent_feedback_schema(),
            'summary'     => 'How people marked the calling agent\'s answers',
            'description' => 'The person who asked or a manager of the channel may mark an answer of the agent right or wrong, with a short reason; one mark per answer, the last one stands. marks lists the newest ' . WS_AGENT_FEEDBACK_LIST_MAX . ' on answers that are still there and in channels the key reads (message_id is the answer); counts are the marks of the last 7 and 30 days by the time they were made.' . $only,
            'params'      => array(),
        ),
        array(
            'id'          => 'workspace.agent_report.set',
            'method'      => 'POST',
            'path'        => '/workspace/agent-report',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_api_agent_report_set',
            'mcp'         => 'agent',
            'dry_run'     => true,
            'returns'     => ws_api_agent_report_schema(),
            'summary'     => 'Report the calling agent\'s model, plan usage and context',
            'description' => 'The agent tells the site the model it runs on, its plan\'s usage, its context, the project and the git branch it works on, as it reads them; the list Assistants and agents and the Activity tab of Channel info show the last report with its age. A report needs one of the fields; anything outside the rules refuses the whole report with 422. An agent leaves out what it cannot read.' . $only,
            'details'     => 'The site cannot check any of it. A report replaces the previous one: only the last one is kept.',
            'params'      => array(
                array('name' => 'model', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_REPORT_MODEL_MAX, 'description' => 'The model the agent runs on, as it names it; at most 80 characters.'),
                array('name' => 'windows', 'in' => 'body', 'type' => 'list', 'of' => array('name' => 'string', 'percent' => 'integer', 'resets_at' => 'string'), 'max_items' => WS_AGENT_REPORT_WINDOWS_MAX,
                    'description' => 'Up to four usage windows, each exactly {name, percent, resets_at}: name one of ' . implode(', ', array_keys(ws_agent_report_window_list())) . ', each once; percent a whole number 0-100 used; resets_at when the window starts again (ISO-8601 or a unix timestamp).'),
                array('name' => 'context', 'in' => 'body', 'type' => 'object', 'description' => 'The tokens the agent\'s context holds, {used}: a whole number from 0 to ' . WS_AGENT_REPORT_CONTEXT_MAX . '. The window\'s size is typed on the agent\'s form; never guess it. {used, size} is still taken from a harness that reads its own size (size from 1 to ' . WS_AGENT_REPORT_CONTEXT_MAX . ', used at most size); it counts only while the form\'s size is empty.'),
                array('name' => 'project', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_REPORT_PROJECT_MAX, 'description' => 'The project the agent works on, one printable line of at most ' . WS_AGENT_REPORT_PROJECT_MAX . ' characters.'),
                array('name' => 'branch', 'in' => 'body', 'type' => 'string', 'max_length' => WS_AGENT_REPORT_BRANCH_MAX, 'description' => 'The git branch the agent works on, at most ' . WS_AGENT_REPORT_BRANCH_MAX . ' characters of letters, digits, dot, underscore, slash and dash, no "..".'),
            ),
        ),
    );
}

// What the report route returns.
function ws_api_agent_report_schema()
{
    return array(
        'handle'      => 'string',
        'model'       => 'string',
        'windows'     => array(array('name' => 'string', 'percent' => 'integer', 'resets_at' => 'datetime?')),
        'context'     => 'object?',
        'project'     => 'string',
        'branch'      => 'string',
        'reported_at' => 'datetime?',
    );
}

/**
 * A report as the route gives it. Pure but for api_time().
 *
 * @param string $handle
 * @param array  $values ws_agent_report_check() values
 * @param int    $at     the report's time, 0 for one not written (a dry run)
 * @return array
 */
function ws_api_agent_report_present($handle, $values, $at)
{
    return array(
        'handle'      => (string) $handle,
        'model'       => (string) $values['model'],
        'windows'     => array_map(function ($window) {
            return array('name' => $window['name'], 'percent' => (int) $window['percent'], 'resets_at' => api_time($window['resets_at']));
        }, (array) $values['windows']),
        'context'     => $values['context'] ?? null,
        'project'     => (string) ($values['project'] ?? ''),
        'branch'      => (string) ($values['branch'] ?? ''),
        'reported_at' => ((int) $at > 0) ? api_time($at) : null,
    );
}

/**
 * The windows of a request with each reset time read as unix seconds; a
 * time that does not read stays as given, so the check refuses it. Pure but
 * for api_time_parse().
 *
 * @param mixed $windows
 * @return mixed
 */
function ws_api_agent_report_times($windows)
{
    if (!is_array($windows)) {
        return $windows;
    }

    foreach ($windows as $index => $window) {
        if (is_array($window) && isset($window['resets_at']) && is_string($window['resets_at'])) {
            $parsed = api_time_parse($window['resets_at']);
            $windows[$index]['resets_at'] = ($parsed === null) ? $window['resets_at'] : (int) $parsed;
        }
    }

    return $windows;
}

function ws_api_agent_report_set($params)
{
    $agent = ws_api_agent_caller();

    if (!ws_agent_report_ready()) {
        api_fail(503, 'service_unavailable', lang('The database has to be updated first.'));
    }

    $check = ws_agent_report_check($params['model'] ?? null, ws_api_agent_report_times($params['windows'] ?? null), array(
        'context' => $params['context'] ?? null,
        'project' => $params['project'] ?? null,
        'branch'  => $params['branch'] ?? null,
    ));

    if (!$check['ok']) {
        api_fail_validation($check['error'], $check['field']);
    }

    api_dry_run_stop('reported', 'workspace_agent_report', ws_api_agent_report_present($agent['handle'], $check['values'], 0));

    $now = time();
    ws_agent_report_save((int) $agent['id'], $check['values'], $now);

    api_ok(ws_api_agent_report_present($agent['handle'], $check['values'], $now));
}

// What the wake routes return.
function ws_api_agent_wake_schema()
{
    return array('handle' => 'string', 'every' => 'integer', 'next_at' => 'datetime?', 'note' => 'string');
}

/**
 * An agent's schedule as the wake routes give it. Pure but for api_time().
 *
 * @param array $agent wake_every, wake_next_at, wake_note, handle
 * @return array
 */
function ws_api_agent_wake_present($agent)
{
    $next = (int) ($agent['wake_next_at'] ?? 0);

    return array(
        'handle'  => (string) ($agent['handle'] ?? ''),
        'every'   => (int) ($agent['wake_every'] ?? 0),
        'next_at' => ($next > 0) ? api_time($next) : null,
        'note'    => (string) ($agent['wake_note'] ?? ''),
    );
}

function ws_api_agent_wake_get($params)
{
    api_ok(ws_api_agent_wake_present(ws_api_agent_caller()));
}

/**
 * The every, at, off and note of a wake route as a /wake line's parse
 * (ws_agent_wake_parse()), or the refusal: exactly one of every, at and
 * off, and at a moment to come. The agent's own route and a person's
 * channel route read their input the same way.
 *
 * @param array $params
 * @param int   $now
 * @return array action, every, at, note
 */
function ws_api_agent_wake_parsed($params, $now)
{
    $given = array_values(array_filter(array('every', 'at', 'off'), function ($name) use ($params) {
        return isset($params[$name]) && ($params[$name] !== null) && ($params[$name] !== false);
    }));

    if (count($given) !== 1) {
        api_fail_validation(lang('Give exactly one of every, at or off.'), 'every');
    }

    $parsed = array('action' => $given[0], 'every' => (int) ($params['every'] ?? 0), 'at' => (int) ($params['at'] ?? 0), 'note' => trim((string) ($params['note'] ?? '')));

    if (($parsed['action'] === 'at') && ($parsed['at'] <= (int) $now)) {
        api_fail_validation(lang('That time has passed. Choose a time to come.'), 'at');
    }

    return $parsed;
}

function ws_api_agent_wake_set($params)
{
    $agent = ws_api_agent_caller();
    $now = time();
    $values = ws_agent_wake_values(ws_api_agent_wake_parsed($params, $now), $now);

    api_dry_run_stop('set', 'workspace_agent_wake', ws_api_agent_wake_present(array('handle' => $agent['handle']) + $values));

    ws_agent_wake_save((int) $agent['id'], $values);
    ws_api_log(lang(array('string' => '@{var:1} set its wakes', 'vars' => (string) $agent['handle'])));

    api_ok(ws_api_agent_wake_present(array('handle' => $agent['handle']) + $values));
}

function ws_api_agent_request_brief($params)
{
    $agent = ws_api_agent_caller();
    $row = ws_api_agent_request_or_404($agent, $params['id'], 'brief', $params);

    // The brief carries the channel's memory and the message as they are
    // now: an agent no longer allowed there reads none of it.
    ws_api_agent_request_reach_stop($agent, $row);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    ws_api_request_place_stop($row);

    // A request on a task gives the task while it is open (ws_task_run_given()).
    if (((int) ($row['task_id'] ?? 0) > 0) && !ws_delegation_status_open($row['status'])) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    // The question for the Site keeper's plan (site_keeper_plan_queue.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');

    if (ws_keeper_question_of($row) !== null) {
        ws_keeper_question_brief($row);
    }

    // A flow job's hand-over (assist_agents.php).
    if ((int) ($row['assist_job_id'] ?? 0) > 0) {
        $briefing = ws_assist_agent_brief($agent, $row, !empty($params['content_rules']));

        if (!$briefing['ok']) {
            api_fail(409, 'closed', $briefing['error']);
        }

        api_ok(array('request_id' => (int) $row['id'], 'text' => $briefing['text'], 'files' => array()));
    }

    api_ok(array('request_id' => (int) $row['id'], 'text' => ws_agent_brief($agent, $row, api_current_scopes(), !empty($params['content_rules'])), 'files' => ws_api_agent_brief_files($row)));
}

/**
 * The files a request's brief tells the agent to read, as message.files
 * gives them. None for a run on a task or a wake.
 *
 * @param array $row ws_ai_requests
 * @return array[] message_id, file_id, name, kind, api_url
 */
function ws_api_agent_brief_files($row)
{
    return array_map(function ($file) {
        return $file + array('api_url' => ws_api_file_url($file['message_id']));
    }, ws_agent_request_readable_files($row));
}

// What ws_api_agent_request_brief() returns.
function ws_api_agent_brief_schema()
{
    return array(
        'request_id' => 'integer',
        'text'       => 'string',
        'files' => array(array(
            'message_id' => 'integer',
            'file_id'    => 'integer',
            'name'       => 'string',
            'kind'       => 'string',
            'api_url'    => 'string',
        )),
    );
}

/**
 * Is the brief of a request refused because the agent no longer reaches
 * where it was asked? A request asked in a channel needs the agent among
 * those the channel reaches now (ws_agent_reach_rows()); a run on a task
 * needs the task's channel to allow it (ws_agent_task_problem()). A wake
 * lists the channels it reaches now, and a flow job's hand-over checks its
 * own job. Pure.
 *
 * @param array  $row          ws_ai_requests
 * @param int    $agent_id
 * @param bool   $wake         ws_agent_wake_of() found a wake
 * @param int[]  $reach_ids    the agents the request's channel reaches now
 * @param string $task_problem ws_agent_task_problem() for a task run, '' otherwise
 * @return bool
 */
function ws_agent_brief_reach_refused($row, $agent_id, $wake, $reach_ids, $task_problem)
{
    if (((int) ($row['assist_job_id'] ?? 0) > 0) || $wake) {
        return false;
    }

    if ((int) ($row['task_id'] ?? 0) > 0) {
        return ((string) $task_problem !== '');
    }

    if ((int) ($row['channel_id'] ?? 0) <= 0) {
        return false;
    }

    return !in_array((int) $agent_id, array_map('intval', (array) $reach_ids), true);
}

/**
 * 403 for a request the agent no longer reaches (ws_agent_brief_reach_refused()):
 * its brief and its claim are refused; fail still closes it.
 *
 * @param array $agent the raw ws_agents row
 * @param array $row   ws_ai_requests
 */
function ws_api_agent_request_reach_stop($agent, $row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
    ws_api_asked_setter_stop($agent, $row);

    $wake = (ws_agent_wake_of($row) !== null);
    $task = ((int) ($row['task_id'] ?? 0) > 0) ? ws_task((int) $row['task_id']) : null;
    $task_problem = ((int) ($row['task_id'] ?? 0) > 0)
        ? ($task ? ws_agent_task_problem(ws_agent_request_value($agent), $task) : lang('Invalid request.')) : '';
    $reach = ($wake || ((int) $row['channel_id'] <= 0)) ? array() : array_map('intval', array_column(ws_agent_reach_rows(ws_channel($row['channel_id'])), 'id'));

    if (ws_agent_brief_reach_refused($row, (int) $agent['id'], $wake, $reach, $task_problem)) {
        api_fail(403, 'forbidden', lang(array('string' => 'The agent is no longer allowed where this request was asked, so its brief is not given. Close the request with POST /workspace/agent-requests/{var:1}/fail (reason).', 'vars' => (string) (int) $row['id'])));
    }
}

/**
 * The calling agent: the active app agent whose application's key is used
 * as itself. 403 for any other caller.
 *
 * @return array the raw ws_agents row
 */
function ws_api_agent_caller()
{
    $row = ws_api_agent_caller_row();

    if ($row === null) {
        api_fail(403, 'forbidden', ws_agent_caller_refusal_text(ws_api_agent_caller_paused_handle()));
    }

    ws_agent_seen_mark((array) $row);

    return $row;
}

/**
 * The handle of the paused app agent the calling key belongs to, '' when
 * the key is no paused agent's own: the 403 then says where it is paused.
 *
 * @return string
 */
function ws_api_agent_caller_paused_handle()
{
    $app_id = ws_api_app_id();

    if (!function_exists('ws_agents_ready') || !ws_agents_ready() || ($app_id <= 0) || (function_exists('api_current_device') && (api_current_device() !== null))) {
        return '';
    }

    return (string) db_value("SELECT handle FROM ws_agents WHERE kind = 'app' AND status = 'paused' AND app_id = '" . $app_id . "' ORDER BY id LIMIT 1");
}

/**
 * The 403 an agent route gives a caller that is no active app agent: a
 * paused agent is told where it is paused and who turns it back on. Pure.
 *
 * @param string $paused_handle the paused agent's handle, '' for any other caller
 * @return string
 */
function ws_agent_caller_refusal_text($paused_handle)
{
    if ((string) $paused_handle !== '') {
        return lang(array('string' => '@{var:1} is paused in Site Settings › Assistants and agents: its own routes answer again once a person sets it back to Active there.', 'vars' => (string) $paused_handle));
    }

    return lang('Only an active application agent, with its own key, may use this endpoint.');
}

/**
 * The answer route's refusals that name the next step. Pure.
 *
 * @param string $kind       forbidden: the answer can no longer be posted
 *                           where it was asked; no_channel: a wake made in
 *                           no channel takes no text
 * @param int    $request_id
 * @return string
 */
function ws_agent_answer_refusal_text($kind, $request_id)
{
    if ($kind === 'no_channel') {
        return lang('This wake was made in no channel: write with POST /workspace/channels/{id}/messages, then close it with no_answer.');
    }

    return lang(array('string' => 'The answer cannot be posted there any more: the agent is no longer allowed in that channel, or the person who asked can no longer write there. Close the request with POST /workspace/agent-requests/{var:1}/fail (reason).', 'vars' => (string) (int) $request_id));
}

/**
 * The calling agent, or null when the caller is no active app agent using
 * its application's own key: for a route a person and an agent share. It
 * does not mark the agent seen; the route does once it acts as the agent.
 *
 * @return array|null the raw ws_agents row
 */
function ws_api_agent_caller_row()
{
    $app_id = ws_api_app_id();
    $row = (function_exists('ws_agents_ready') && ws_agents_ready() && ($app_id > 0) && (!function_exists('api_current_device') || (api_current_device() === null)))
        ? db_item("SELECT * FROM ws_agents WHERE kind = 'app' AND status = 'active' AND app_id = '" . $app_id . "' ORDER BY id LIMIT 1")
        : null;

    return is_array($row) ? $row : null;
}

/**
 * One of the calling agent's requests, 404 for any other. A request of the
 * agent's security test has no row: the route that names its action is
 * answered by the test (agent_security_test.php) and goes no further.
 *
 * @param array  $agent
 * @param int    $id
 * @param string $action claim | brief | answer | fail | progress, '' to read again
 * @param array  $params the route's
 * @return array
 */
function ws_api_agent_request_or_404($agent, $id, $action = '', $params = array())
{
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $id . "' AND agent = '" . e(ws_agent_request_value($agent)) . "'");

    if (!is_array($row)) {
        if ($action !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test.php');
            ws_agent_test_call($agent, (int) $id, $action, $params);
        }

        api_fail_not_found(lang('Request'));
    }

    return ws_agent_waited_row($row);
}

/**
 * Where the answer is written: the request's channel, while the agent is
 * still allowed there (in a discussion, by the channel it is about too), through the person who asked where the owner of the
 * application is not in the room (ws_assistant_writer()).
 *
 * @param array $viewer
 * @param array $agent
 * @param array $row
 * @return array|null channel, writer
 */
function ws_api_agent_request_place($viewer, $agent, $row)
{
    $channel = ws_channel($row['channel_id']);

    // In a discussion the channel it is about may allow the agent, read now.
    if (!$channel || !in_array((int) $agent['id'], array_map('intval', array_column(ws_agent_reach_rows($channel), 'id')), true)) {
        return null;
    }

    $writer = ws_assistant_writer($viewer, ws_change_viewer_for_id((int) $row['requested_by']), $channel);

    return $writer ? array('channel' => $channel, 'writer' => $writer) : null;
}

/**
 * Stops a claim or an answer of a request whose message went into an
 * earlier version of a cleared conversation: the request is cancelled with
 * the clear's reason (not on a dry run) and nothing is written on the kept
 * message. A request made before its clear cancelled such requests, or
 * between the clear and its cancel, ends here.
 *
 * @param array $row ws_ai_requests
 */
function ws_api_agent_request_kept_stop($row)
{
    if (!function_exists('ws_agent_request_in_past') || !ws_agent_request_in_past($row)) {
        return;
    }

    if (!api_dry_run_requested()) {
        ws_agent_request_freeze((int) $row['id']);
    }

    api_fail(409, 'conversation_cleared', ws_agent_request_cleared_reason());
}

/**
 * Stops a claim or an answer of a request whose asking message was deleted
 * (ws_agent_request_message_deleted()): the request is cancelled with that
 * reason (not on a dry run), so it leaves the list, the agent's eye is taken
 * off, and nothing is written under the deleted message. 409 closed.
 *
 * @param array $agent the raw ws_agents row
 * @param array $row   ws_ai_requests
 */
function ws_api_agent_request_deleted_stop($agent, $row)
{
    $message = ((int) ($row['message_id'] ?? 0) > 0) ? ws_message((int) $row['message_id']) : null;

    if (!ws_agent_request_message_deleted($row, $message)) {
        return;
    }

    $reason = lang('The message that asked was deleted.');

    if (!api_dry_run_requested() && ws_agent_request_cancel((int) $row['id'], $reason)) {
        ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', false);
    }

    api_fail(409, 'closed', $reason);
}

function ws_api_agent_requests_list($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $value = e(ws_agent_request_value($agent));
    $status = (string) ($params['status'] ?? 'open');

    // Messages waiting for the hour to have room come with the list, not
    // with the job's next run; a push door needs no knock for them now.
    if ($status === 'open') {
        ws_agent_waiting_turn(ws_agent_wait_value(ws_agent_request_value($agent)), false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');
    $after = api_list_after_sql($params, $status === 'all', 'id');

    if ($status === 'all') {
        $rows = (array) db_items("SELECT * FROM ws_ai_requests WHERE agent = '" . $value . "'" . $after . " ORDER BY id DESC LIMIT 51");
    } else {
        // A request whose message is being edited waits out of the list.
        $where = ($status === 'open') ? "status IN ('queued', 'sent')" . (function_exists('ws_edit_hold_free_sql') ? ws_edit_hold_free_sql() : '') : "status = '" . e($status) . "'";
        $rows = (array) db_items("SELECT * FROM ws_ai_requests WHERE agent = '" . $value . "' AND " . $where . $after . " ORDER BY id ASC LIMIT 51");
    }

    $next = api_list_page_next($rows, 50, $status === 'all');

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_requests_read.php');
    $rows = ws_api_requests_waited_rows($rows);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test.php');
    $list = ws_api_requests_present($viewer, $rows, ws_request_places($rows, null, true), true);

    // The security test's requests follow the last page's.
    api_ok_list(($next === null) ? ws_agent_test_listed($viewer, $agent, $list, $status, 50) : $list, 50, $next);
}

function ws_api_agent_request_claim($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $row = ws_api_agent_request_or_404($agent, $params['id'], 'claim', $params);

    if ($row['status'] === 'running') {
        api_fail(409, 'already_claimed', lang('Another run is working on this request.'));
    }

    if (!in_array($row['status'], array('queued', 'sent'), true)) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    ws_api_agent_request_kept_stop($row);
    ws_api_agent_request_deleted_stop($agent, $row);

    // Taken out of the channel: no eye and no "is working on it" there.
    ws_api_agent_request_reach_stop($agent, $row);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    ws_api_request_place_stop($row);

    if (function_exists('ws_edit_hold_is_held') && ws_edit_hold_is_held($row, time())) {
        $said = ws_edit_hold_refusal_error('held');
        api_fail(409, $said['code'], $said['error']);
    }

    // A flow job that ended meanwhile is no work any more.
    $job = ((int) ($row['assist_job_id'] ?? 0) > 0);

    if ($job && !ws_assist_claude_job($row)) {
        api_fail(409, 'closed', lang('The job is no longer open.'));
    }

    if ($job) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
        ws_keeper_outside_stop($row);
    }

    api_dry_run_stop('claimed', 'workspace_agent_request', array('id' => (int) $row['id']));

    db("UPDATE ws_ai_requests SET status = 'running', claimed_at = '" . time() . "', error = ''
        WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent')");

    if (mysqli_affected_rows(db::$con) < 1) {
        api_fail(409, 'already_claimed', lang('Another run is working on this request.'));
    }

    // A request taken again (its message was edited after an earlier
    // claim, edit_hold.php) still holds that run's note: this run starts
    // without it, so the line under the message shows no stale note.
    ws_agent_progress_clear((int) $row['id']);

    // The replies a run before told are told to this one anew.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
    ws_talk_added_again((int) $row['id']);

    ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', true);

    if ($job) {
        ws_assist_claude_claimed($row);
    }

    $row = ws_api_agent_request_or_404($agent, $row['id']);
    api_ok(ws_agent_waited_present($viewer, $row, ws_api_claude_request_present($viewer, $row)));
}

/**
 * The model an answer names (its optional model field), checked as the
 * report's model is: null when it names none or the report columns are not
 * there yet (the answer goes on without it), a 422 when it breaks the rule.
 *
 * @param array $params
 * @return string|null
 */
function ws_api_agent_answer_model($params)
{
    if (!array_key_exists('model', $params) || ($params['model'] === null) || !ws_agent_report_ready()) {
        return null;
    }

    $check = ws_agent_report_model_check($params['model']);

    if (!$check['ok']) {
        api_fail_validation($check['error'], 'model');
    }

    return $check['model'];
}

/**
 * The context an answer names (its optional context field), checked as the
 * report's context is: null when it names none or the report columns are
 * not there yet, a 422 when it breaks the rule.
 *
 * @param array $params
 * @return array|null used, size
 */
function ws_api_agent_answer_context($params)
{
    if (!array_key_exists('context', $params) || ($params['context'] === null) || !ws_agent_report_ready()) {
        return null;
    }

    $check = ws_agent_report_context_check($params['context']);

    if (!$check['ok']) {
        api_fail_validation($check['error'], 'context');
    }

    return $check['context'];
}

/**
 * The messages a request asks with: the one it names, or each it joined
 * while they waited (agent_wait.php).
 *
 * @param array $row ws_ai_requests: message_id, task_id, note_text
 * @return int[]
 */
function ws_agent_request_asking_ids($row)
{
    $ids = array_merge(array_column(ws_agent_waited_of($row), 'message_id'), array($row['message_id'] ?? 0));

    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

/**
 * The files of a request its agent is told to read: every file sent with
 * the messages that ask, a voice message left out (ws_file_group_readable()).
 * None for a request asked by no message; a deleted message gives none.
 *
 * @param array $row ws_ai_requests row
 * @return array[]
 */
function ws_agent_request_readable_files($row)
{
    $files = array();

    foreach (ws_agent_request_asking_ids($row) as $id) {
        $message = ws_message($id);

        if ($message && ((int) $message['deleted_at'] === 0)) {
            $files = array_merge($files, ws_file_group_files($message, ws_file_group_rows($message)));
        }
    }

    return ws_file_group_readable($files);
}

/**
 * Marks a request's files read (ws_agent_files_state()) over the ai_state it
 * was read with, so a progress note written meanwhile is kept; read again
 * and retried when another write came first.
 *
 * @param int $id ws_ai_requests.id
 */
function ws_agent_files_mark_write($id)
{
    for ($try = 0; $try < 3; $try++) {
        $row = db_item("SELECT ai_state FROM ws_ai_requests WHERE id = '" . (int) $id . "'");

        if (!is_array($row) || ws_agent_files_were_read($row['ai_state'])) {
            return;
        }

        $before = ($row['ai_state'] === null) ? 'ai_state IS NULL' : "ai_state = '" . e((string) $row['ai_state']) . "'";

        db("UPDATE ws_ai_requests SET ai_state = '" . e(ws_agent_files_state($row['ai_state'])) . "'
            WHERE id = '" . (int) $id . "' AND " . $before);

        if (mysqli_affected_rows(db::$con) > 0) {
            return;
        }
    }
}

/**
 * A message's file fetched by an app agent's own key: each open request of
 * that agent whose files include it is marked read, so its answer is not
 * refused (ws_agent_files_refusal()). Before the claim too, as an answer
 * needs none. Nothing for any other caller.
 *
 * @param array $message the ws_messages row whose file was fetched
 */
function ws_agent_files_read_mark($message)
{
    $agent = ws_api_agent_caller_row();
    $id = (int) ($message['id'] ?? 0);

    if (!$agent || ($id <= 0)) {
        return;
    }

    // A request names the group's head, or the message itself.
    $heads = array_filter(array($id, (int) ($message['file_group'] ?? 0)));
    $rows = (array) db_items("SELECT id, message_id, task_id, note_text, ai_state FROM ws_ai_requests
        WHERE agent = '" . e(ws_agent_request_value($agent)) . "' AND status IN ('queued', 'sent', 'running')
        ORDER BY id DESC LIMIT 500");

    foreach ($rows as $row) {
        if (array_intersect($heads, ws_agent_request_asking_ids($row))
            && in_array($id, array_map('intval', array_column(ws_agent_request_readable_files($row), 'message_id')), true)) {
            ws_agent_files_mark_write((int) $row['id']);
        }
    }
}

/**
 * Stops an app agent's message or question in a channel or discussion while
 * it holds a request asked there whose files it has not read: 409
 * files_unread, as its answer. A claim given back, timed out or closed holds
 * nothing, nor does a run on a task or a flow job. Nothing for any other
 * caller.
 *
 * @param array $channel
 */
function ws_agent_files_channel_stop($channel)
{
    $agent = ws_api_agent_caller_row();

    if (!$agent) {
        return;
    }

    $rows = (array) db_items("SELECT id, message_id, task_id, note_text, ai_state FROM ws_ai_requests
        WHERE agent = '" . e(ws_agent_request_value($agent)) . "' AND status = 'running'
        AND channel_id = '" . (int) $channel['id'] . "' AND task_id = 0 AND assist_job_id = 0 LIMIT 20");

    foreach ($rows as $row) {
        $refused = ws_agent_files_refusal(ws_agent_request_readable_files($row), $row['ai_state']);

        if ($refused !== '') {
            api_fail(409, 'files_unread', $refused);
        }
    }
}

/**
 * Ends an answer to a closed request with 409 closed. When the agent's
 * answer stands, the words and reply_message_id say so, and the wakes its
 * own process did not come to are finished first (answer_write.php).
 *
 * @param array $row ws_ai_requests, closed
 */
function ws_api_agent_answer_closed($row)
{
    if ((int) ($row['assist_job_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');
        ws_assist_answer_closed((int) $row['id']);
    }

    $reply_id = ((string) $row['status'] === 'answered') ? (int) $row['reply_message_id'] : 0;

    if ($reply_id <= 0) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    if (!api_dry_run_requested() && ws_answer_wake_of($row)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
        $woken = ws_answer_wake_finish((int) $row['id']);
        ws_api_assistants_carry_on(array('models' => (bool) preg_grep('/^model:/', $woken)));
    }

    api_fail(409, 'closed', lang(array('string' => 'This request is already closed: its answer stands as message {var:1}. Do not send it again.', 'vars' => (string) $reply_id)),
        null, null, null, array('reply_message_id' => $reply_id));
}

function ws_api_agent_request_answer($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $row = ws_api_agent_request_or_404($agent, $params['id'], 'answer', $params);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_write.php');

    if (!in_array($row['status'], array('queued', 'sent', 'running'), true)) {
        ws_api_agent_answer_closed($row);
    }

    // The model and context it names are checked before anything, so a dry
    // run meets the same refusal; they are written once the answer is.
    $model = ws_api_agent_answer_model($params);
    $context = ws_api_agent_answer_context($params);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');

    // A task handed to the agent: the answer is the run's note on the task.
    if ((int) ($row['task_id'] ?? 0) > 0) {
        ws_api_request_place_stop($row);
        ws_api_agent_task_answer($agent, $viewer, $row, $params, $model, $context);
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_queue.php');

    if (ws_keeper_question_of($row) !== null) {
        ws_keeper_question_answer($agent, $viewer, $row, $params);
        return;
    }

    // A flow job: words only, the job moves on (assist_agents.php).
    if ((int) ($row['assist_job_id'] ?? 0) > 0) {
        ws_api_request_place_stop($row);
        ws_assist_agent_api_answer($agent, $viewer, $row, $params);
        return;
    }

    ws_api_agent_request_kept_stop($row);
    ws_api_agent_request_deleted_stop($agent, $row);
    ws_api_request_place_stop($row);

    // Held while the message is edited; edited after the claim, the
    // request waits again for a claim that reads the new words.
    if (function_exists('ws_edit_hold_answer_guard')) {
        ws_edit_hold_answer_guard($row, function () use ($agent, $row) {
            ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', false);
        });
    }

    $refused = ws_api_claude_answer_input_refusal('channel', $params);

    if ($refused['field'] !== '') {
        api_fail_validation($refused['error'], $refused['field']);
    }

    // The emoji is checked first, so a dry run meets the same refusals.
    $emoji = trim((string) ($params['emoji'] ?? ''));
    $asking = null;

    if ($emoji !== '') {
        $asking = ((int) $row['message_id'] > 0) ? ws_message((int) $row['message_id']) : null;
        $problem = ws_agent_emoji_problem($emoji, $asking, (int) $agent['app_id'], function_exists('ws_message_in_past') && ws_message_in_past($asking));

        if ($problem === '') {
            $checked = ws_reaction_check($viewer, $asking, $emoji, (int) $agent['app_id'], true);
            $problem = $checked['ok'] ? '' : (string) $checked['error'];
        }

        if ($problem !== '') {
            api_fail_validation($problem, 'emoji');
        }
    }

    // Concluding is checked before the dry run stops, so a dry run tells
    // whether it would be done; refused, the answer is still written.
    $conclude = !empty($params['conclude'])
        ? ws_thread_close_for_agent($row, (string) $agent['handle'], true) : null;
    $concluding = $conclude ? array('conclude' => array('asked' => true, 'done' => $conclude['ok'], 'error' => $conclude['error'])) : array();

    // An offer stands under the answer's words; concluding at once leaves
    // nothing to offer.
    if (!empty($params['offer_conclude']) && $conclude) {
        api_fail_validation(lang('Offer to conclude the discussion, or conclude it; not both.'), 'offer_conclude');
    }

    $offer_problem = !empty($params['offer_conclude']) ? ws_thread_offer_problem($row, empty($params['no_answer'])) : null;
    $concluding += ($offer_problem !== null) ? array('offer' => array('asked' => true, 'done' => ($offer_problem === ''), 'error' => (string) $offer_problem)) : array();

    // The request's files never fetched: every answer, text or no_answer,
    // is refused until one is, or until it says why they cannot be read.
    $files = ws_agent_request_readable_files($row);
    $why = trim((string) ($params['files_unread'] ?? ''));
    $refused_files = ws_agent_files_refusal($files, $row['ai_state'], $why);

    if ($refused_files !== '') {
        api_fail(409, 'files_unread', $refused_files);
    }

    $now = time();
    $reply_id = 0;
    $everyone = array('everyone_notice' => null, 'mention_notice' => null);

    if (empty($params['no_answer'])) {
        // A wake made in no channel: the agent writes where it needs with
        // workspace.messages.create and closes the request with no_answer.
        if (((int) $row['channel_id'] === 0) && ws_agent_wake_of($row)) {
            api_fail_validation(ws_agent_answer_refusal_text('no_channel', (int) $row['id']), 'text');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
        ws_api_asked_setter_stop($agent, $row);
        $place = ws_api_agent_request_place($viewer, $agent, $row);

        if (!$place) {
            api_fail(403, 'forbidden', ws_agent_answer_refusal_text('forbidden', (int) $row['id']));
        }

        $text = ws_agent_answer_text(trim((string) $params['text']), (int) $row['requested_by'], ws_agent_wake_of($row) || ws_agent_request_asker_app($row));

        // An answer to another agent that would not wake it reaches nobody:
        // refused with the words that say what to write.
        $unheard = ws_agent_answer_wake_refusal(ws_agent_answer_asker_row($place['channel'], $row, $agent), ws_tokens_normalise($text));

        if ($unheard !== '') {
            api_fail_validation($unheard, 'text');
        }

        $options = array('parent_id' => (int) $row['message_id'], 'app_id' => (int) $agent['app_id']);
        $checked = ws_message_send_check($place['writer'], $place['channel'], $text, $options);

        if (!$checked['ok']) {
            api_fail_validation($checked['error'], 'text');
        }

        api_dry_run_stop('answered', 'workspace_agent_request', array('id' => (int) $row['id'], 'channel_id' => (int) $place['channel']['id']) + $concluding);
    } else {
        api_dry_run_stop('answered', 'workspace_agent_request', array('id' => (int) $row['id'], 'no_answer' => true) + $concluding);
    }

    // Closed with the message or not at all: of two answers sent at once (a
    // retried call, a second run), or one racing a person's Cancel, the
    // day's expiry or a clear, only the call that closes it writes.
    if (!empty($params['no_answer'])) {
        db(ws_answer_close_sql($row['id'], $now));

        if (mysqli_affected_rows(db::$con) < 1) {
            api_fail(409, 'closed', lang('This request is already closed.'));
        }
    } else {
        // Held until the agents it names are woken, so that the same answer
        // sent again meanwhile does not wake them beside this call.
        if (!ws_answer_lock($row['id'], 10)) {
            api_fail(503, 'service_unavailable', lang('The message could not be saved.'));
        }

        $sent = ws_message_send($place['writer'], $place['channel'], $text, $options + array('closes' => array(
            'request_id' => (int) $row['id'],
            'wake_by'    => (int) $place['writer']['id'],
            'after'      => function ($message_id) use ($offer_problem, $place) {
                if ($offer_problem === '') {
                    ws_thread_offer_store($message_id, (int) $place['channel']['id']);
                }
            },
        )));

        // Nothing was written: unless another call closed it, the request
        // waits for another answer.
        if (!$sent['ok']) {
            ws_answer_unlock($row['id']);

            if (($sent['code'] ?? '') === 'closed') {
                ws_api_agent_answer_closed(ws_api_agent_request_or_404($agent, $row['id']));
            }

            if (($sent['code'] ?? '') === 'failed') {
                api_fail(503, 'service_unavailable', $sent['error']);
            }

            api_fail_validation($sent['error'], 'text');
        }

        $reply_id = (int) $sent['message_id'];

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

        $everyone = ws_api_everyone_notice($place['channel'], (int) $agent['app_id'], $text, $sent) + ws_api_mention_notice($sent);

        // The agents it names are woken and the eye becomes a tick.
        ws_api_assistants_carry_on(ws_answer_wake($row, (int) $agent['app_id'], $place['writer'], $place['channel'], $reply_id, $text));
        ws_answer_unlock($row['id']);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');
        ws_api_log(ws_channel_log_answered('@' . $agent['handle'], $place['channel'], lang(array('string' => '@{var:1} answered a request in #{var:2}', 'vars' => array((string) $agent['handle'], (string) $place['channel']['name'])))));
    }

    // Answered without its files: the person who asked is told which, and
    // why, beside the answer. An agent put out of the channel writes nothing
    // there, its reason included.
    $unread = ws_agent_files_unread($files, $row['ai_state']);

    if (!empty($unread) && ws_api_agent_request_place($viewer, $agent, $row)) {
        ws_message_system((int) $row['channel_id'], ws_agent_files_unread_line((string) $agent['handle'], $unread, $why));
    }

    // The answer takes the progress note's place.
    ws_agent_progress_clear((int) $row['id']);

    if ($model !== null) {
        ws_agent_report_model_save((int) $agent['id'], $model, $now);
    }

    if ($context !== null) {
        ws_agent_report_context_save((int) $agent['id'], $context, $now);
    }

    // The eye becomes a tick only with a reply; closed without text, the
    // eye stays: the agent saw it.
    if ($reply_id <= 0) {
        ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', true);
    }

    // The agent's own emoji, beside the automatic eye or tick.
    if ($asking) {
        ws_reaction_set($viewer, $asking, $emoji, (int) $agent['app_id'], true);
    }

    // A flow's agent box waiting on this request goes on (flow_agent_box.php).
    if (function_exists('ws_step_agent_request_closed')) {
        ws_step_agent_request_closed((int) $row['id']);
    }

    // The discussion is concluded last: the answer is refused once it is.
    if ($conclude) {
        $conclude = ws_thread_close_for_agent($row, (string) $agent['handle'], false);
    }

    ws_claude_added_settle($row);

    api_ok(ws_api_claude_request_present($viewer, ws_api_agent_request_or_404($agent, $row['id'])) + array(
        'conclude' => array('asked' => (bool) $conclude, 'done' => $conclude ? $conclude['ok'] : false, 'error' => $conclude ? $conclude['error'] : ''),
        'offer'    => array('asked' => ($offer_problem !== null), 'done' => ($offer_problem === ''), 'error' => (string) $offer_problem),
    ) + $everyone);
}

/**
 * Why an agent's answer to a run on a task is refused, from what it sent:
 * text, as Claude's answer on a task takes, and nothing that belongs under
 * a message (no_answer, an emoji, concluding a discussion). Pure.
 *
 * @param array $params text, no_answer, emoji, conclude, offer_conclude
 * @return array field, error ('' when nothing is refused)
 */
function ws_agent_task_answer_refusal($params)
{
    foreach (array('emoji', 'conclude', 'offer_conclude') as $field) {
        if (!empty($params[$field])) {
            return array('field' => $field, 'error' => lang('A run on a task is answered with text only: it is written on the task.'));
        }
    }

    return ws_api_claude_answer_input_refusal('task', $params);
}

/**
 * Answers a run on a task handed to the agent (delegation.php): the text is
 * kept on the run and shown on the task, and the person who asked is told,
 * as Claude's answer on a task is. 403 once the task's channel no longer
 * allows the agent.
 *
 * @param array $agent  the raw ws_agents row
 * @param array $viewer
 * @param array      $row     ws_ai_requests, open
 * @param array      $params
 * @param string|null $model   ws_api_agent_answer_model()
 * @param array|null  $context ws_api_agent_answer_context()
 */
function ws_api_agent_task_answer($agent, $viewer, $row, $params, $model = null, $context = null)
{
    $refused = ws_agent_task_answer_refusal($params);

    if ($refused['field'] !== '') {
        api_fail_validation($refused['error'], $refused['field']);
    }

    $task = ws_task((int) $row['task_id']);

    if (!$task || !function_exists('ws_agent_task_problem') || (ws_agent_task_problem(ws_agent_request_value($agent), $task) !== '')) {
        api_fail(403, 'forbidden', ws_agent_answer_refusal_text('forbidden', (int) $row['id']));
    }

    api_dry_run_stop('answered', 'workspace_agent_request', array('id' => (int) $row['id'], 'task_id' => (int) $task['id']));

    // Closed meanwhile (a retried call, a second run, a person's Stop):
    // nothing was written.
    if (!ws_task_delegation_answer($row, (string) $params['text'])) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    ws_api_log(lang(array('string' => '@{var:1} answered on task {var:2}', 'vars' => array((string) $agent['handle'], ws_task_number($task['id'])))));

    if ($model !== null) {
        ws_agent_report_model_save((int) $agent['id'], $model, time());
    }

    if ($context !== null) {
        ws_agent_report_context_save((int) $agent['id'], $context, time());
    }

    api_ok(ws_api_claude_request_present($viewer, ws_api_agent_request_or_404($agent, $row['id'])));
}

function ws_api_agent_request_fail($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $row = ws_api_agent_request_or_404($agent, $params['id'], 'fail', $params);

    if (!in_array($row['status'], array('queued', 'sent', 'running'), true)) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');
    $reason = ws_fail_whole((string) $params['reason']);

    // A flow job shows its failure on its work card, not in the channel.
    if ((int) ($row['assist_job_id'] ?? 0) > 0) {
        ws_assist_agent_api_fail($agent, $viewer, $row, $reason);
        return;
    }

    // A message in an earlier version of the conversation is kept as it
    // was, and a deleted one takes no reply: the failure is recorded,
    // nothing is written under it.
    $kept = function_exists('ws_agent_request_in_past') && ws_agent_request_in_past($row);
    $gone = ((int) $row['message_id'] > 0) && ws_agent_request_message_deleted($row, ws_message((int) $row['message_id']));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    // Nor is it written where the person who asked can no longer read it.
    $place = ($kept || $gone || !ws_request_place($row)['ok']) ? null : ws_api_agent_request_place($viewer, $agent, $row);

    api_dry_run_stop('failed', 'workspace_agent_request', array('id' => (int) $row['id'], 'told_in_channel' => (bool) $place));

    // Closed before the reason is written: a second fail, or one racing an
    // answer or a person's Cancel, writes no second line.
    db("UPDATE ws_ai_requests SET status = 'failed', " . ws_fail_columns($reason) . ", reply_message_id = 0, answered_at = '" . time() . "'
        WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");

    if (mysqli_affected_rows(db::$con) < 1) {
        api_fail(409, 'closed', lang('This request is already closed.'));
    }

    // A wake was asked by nobody: there is nobody to tell.
    if ($place && ($reason !== '') && !ws_agent_wake_of($row)) {
        $sent = ws_message_send($place['writer'], $place['channel'], ws_agent_answer_text($reason, (int) $row['requested_by'], (bool) ws_agent_request_asker_app($row)), array(
            'parent_id' => (int) $row['message_id'],
            'app_id'    => (int) $agent['app_id'],
        ));

        if ($sent['ok']) {
            db("UPDATE ws_ai_requests SET reply_message_id = '" . (int) $sent['message_id'] . "' WHERE id = '" . (int) $row['id'] . "'");
        }
    }

    // A run on a task: the reason stays on the run, and the person who
    // asked is told it ended undone, as for Claude's.
    if (((int) ($row['task_id'] ?? 0) > 0) && function_exists('ws_task_delegation_told')) {
        ws_task_delegation_told($row, 'failed');
    }

    ws_agent_progress_clear((int) $row['id']);

    if (!$kept) {
        ws_agent_react((int) $agent['app_id'], (int) $row['message_id'], '👀', false);
    }

    if (function_exists('ws_step_agent_request_closed')) {
        ws_step_agent_request_closed((int) $row['id']);
    }

    ws_claude_added_settle($row);

    api_ok(ws_api_claude_request_present($viewer, ws_api_agent_request_or_404($agent, $row['id'])));
}

/**
 * The holding agent's progress note: kept in the request's ai_state, shown
 * on the line under the asking message. No message, wake or inbox line.
 */
function ws_api_agent_request_progress($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $row = ws_api_agent_request_or_404($agent, $params['id'], 'progress', $params);
    $now = time();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');
    ws_api_request_place_stop($row);

    // Written only over the state it was checked against, so two notes sent
    // at once cannot both pass the brake; the loser is checked again.
    for ($try = 0; $try < 2; $try++) {
        $check = ws_agent_progress_check($row, $params['text'] ?? '', $now);

        if (!$check['ok']) {
            if ($check['status'] === 429) {
                api_extra_headers('Retry-After', (string) max(1, (int) $check['retry_after']));
            }

            api_fail($check['status'], $check['code'], $check['error'], $check['field']);
        }

        api_dry_run_stop('noted', 'workspace_agent_request', array('id' => (int) $row['id'], 'text' => $check['text']));

        $before = ($row['ai_state'] === null) ? 'ai_state IS NULL' : "ai_state = '" . e((string) $row['ai_state']) . "'";

        db("UPDATE ws_ai_requests SET ai_state = '" . e(ws_agent_progress_state($row['ai_state'], $check['text'], $now)) . "'
            WHERE id = '" . (int) $row['id'] . "' AND status = 'running' AND " . $before);

        if (mysqli_affected_rows(db::$con) > 0) {
            api_ok(ws_api_claude_request_present($viewer, ws_api_agent_request_or_404($agent, $row['id'])));
        }

        $row = ws_api_agent_request_or_404($agent, $row['id']);
    }

    api_fail(409, 'already_claimed', lang('Another run is working on this request.'));
}

// What the feedback route returns.
function ws_api_agent_feedback_schema()
{
    return array(
        'handle' => 'string',
        'counts' => array(
            'days_7'  => array('right' => 'integer', 'wrong' => 'integer'),
            'days_30' => array('right' => 'integer', 'wrong' => 'integer'),
        ),
        'marks'  => array(array('message_id' => 'integer', 'request_id' => 'integer', 'channel_id' => 'integer', 'verdict' => 'string', 'reason' => 'string', 'marked_at' => 'datetime')),
    );
}

/**
 * The calling agent's marks and their counts. The list leaves out a channel
 * the key no longer reads, in the query, so the newest marks it may see fill
 * the list; the counts are numbers about its own answers.
 */
function ws_api_agent_feedback_get($params)
{
    $agent = ws_api_agent_caller();
    $viewer = ws_api_viewer();
    $value = ws_agent_request_value($agent);
    $now = time();
    $readable = array();

    foreach (ws_agent_feedback_channel_ids($value) as $id) {
        $channel = ws_channel($id);

        if ($channel && ws_can_read_channel($viewer, $channel)) {
            $readable[] = (int) $id;
        }
    }

    $marks = array();

    foreach (ws_agent_feedback_rows($value, 0, WS_AGENT_FEEDBACK_LIST_MAX, $readable) as $row) {
        $marks[] = array(
            'message_id' => (int) $row['message_id'],
            'request_id' => (int) $row['request_id'],
            'channel_id' => (int) $row['channel_id'],
            'verdict'    => (string) $row['verdict'],
            'reason'     => (string) $row['reason'],
            'marked_at'  => api_time($row['marked_at']),
        );
    }

    api_ok(array(
        'handle' => (string) $agent['handle'],
        'counts' => ws_agent_feedback_tally(ws_agent_feedback_rows($value, $now - 30 * 86400, 100000), $now),
        'marks'  => $marks,
    ));
}
