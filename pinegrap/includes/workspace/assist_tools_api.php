<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the tools of a flow's assistant job for an assistant outside
 * the site (Claude, an app agent): pictures and designs, documents, page
 * designs, live pages, tasks, scheduled actions, drafted posts, one change
 * over many records and the readings.
 *
 * GET /workspace/assist-jobs/{id}/tools lists what this job may use now and
 * POST /workspace/assist-jobs/{id}/tools runs one, both with the job's token.
 * It is the job's own tool that runs (ws_assist_tool_run()): its gate, its
 * limits, its trial and its log line, in the name of the person the flow runs
 * for, never past the scopes of the application that calls, and only where the
 * application's owner may reach all that person may. What a tool
 * proposes is kept with the open request, as the site's own assistants keep
 * theirs between two steps, and comes onto the card with the answer.
 *
 * Loaded by its two routes and as such an answer is given. No table or column.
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
 * The tools an outside assistant does not need: it ends and reads through the
 * routes it has, and a picture is shown to a model's own step alone. Nor, for
 * another person's application, a file of a message. Pure.
 *
 * @param bool $apart the application's owner is not the person the flow runs for
 * @return string[]
 */
function ws_assist_tools_api_left_out($apart = false)
{
    return array_merge(array('answer', 'fail', 'load_tools', 'search_records', 'read_record', 'view_image'), $apart ? array('read_file') : array());
}

/**
 * Whether an application's owner may reach all that the person a flow runs for
 * may. The tools read and write as that person, so where the owner holds less
 * the job has none. Of two people with the role User neither is known to see
 * the other's folders, forms and contacts. Pure.
 *
 * @param array|null $owner  api_load_owner()
 * @param array|null $person api_load_owner()
 * @return bool
 */
function ws_assist_tools_api_covers($owner, $person)
{
    if (!is_array($owner) || !is_array($person)) {
        return false;
    }

    pg_api_panel_require('scopes');

    return ((int) $owner['id'] === (int) $person['id'])
        || (((int) $owner['role'] < 3) && !array_diff(api_owner_scopes($person), api_owner_scopes($owner)));
}

/**
 * Whether what the gate is asked stays shut to the call running now: staff
 * read no private channel, task, note or mail of another, so where the two
 * people differ the area "Workspace" is shut to these tools.
 *
 * @param string      $type
 * @param string|null $area as ws_assist_gate() takes it
 * @return bool
 */
function ws_assist_tools_api_shut($type, $area)
{
    return !empty(ws_ai_tool_caller()['apart']) && ((($area === null) ? ws_assist_area_of($type, 'read') : (string) $area) === 'workspace');
}

/**
 * The tools of an open request of a job, as the route lists them.
 *
 * @param array $row   ws_ai_requests, with assist_job_id
 * @param array $job
 * @param array $actor who the flow runs for, ws_ai_viewer()
 * @return array[] name, description, parameters
 */
function ws_assist_tools_api_list($row, $job, $actor)
{
    if (ws_assist_second_is($row)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_windows.php');
    $out = array();
    $left_out = ws_assist_tools_api_left_out(!empty(ws_ai_tool_caller()['apart']));

    foreach (ws_assistant_window_tools(ws_assist_job_tools($row, array_keys(ws_assist_tools_api_readable($job, $actor))), 'job') as $tool) {
        if (!in_array($tool['function']['name'], $left_out, true)) {
            $out[] = $tool['function'];
        }
    }

    return $out;
}

/**
 * The list as the route answers it: every tool with its first sentence, or
 * those named whole. All of them whole would be some 70 KB. Pure.
 *
 * @param array[] $tools ws_assist_tools_api_list()
 * @param string  $names separated by commas, '' for the short list
 * @return array[] name, description, parameters (null in the short list)
 */
function ws_assist_tools_api_told($tools, $names)
{
    $names = preg_split('/[\s,]+/', (string) $names, -1, PREG_SPLIT_NO_EMPTY);
    $out = array();

    foreach ($tools as $tool) {
        if ($names && !in_array($tool['name'], $names, true)) {
            continue;
        }

        $first = preg_split('/(?<=[.:])\s/u', (string) $tool['description'], 2);
        $out[] = array('name' => $tool['name'], 'description' => $names ? $tool['description'] : mb_substr((string) reset($first), 0, 200), 'parameters' => $names ? $tool['parameters'] : null);
    }

    return $out;
}

/**
 * The kinds the job's assistant reads, by its own application.
 *
 * @param array $job
 * @param array $actor
 * @return array type => label
 */
function ws_assist_tools_api_readable($job, $actor)
{
    return (ws_assist_agents_kind((string) $job['assistant']) !== '') ? ws_assist_agents_readable((string) $job['assistant'], $actor) : ws_assist_claude_readable($actor);
}

/**
 * Runs $call as the application $app would: the tools that ask Pinegrap AI's
 * application for its scopes ask this one, and what is made names its maker.
 *
 * @param array    $actor
 * @param array    $app   id, scopes
 * @param array    $by    id, kind, handle (ws_canvas_ai_by())
 * @param callable $call
 * @param bool     $apart the application's owner is another person than $actor
 * @return mixed
 */
function ws_assist_tools_api_as($actor, $app, $by, $call, $apart = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    $before = ws_ai_tool_caller();
    ws_ai_tool_caller(array('viewer' => $actor, 'app' => $app, 'left_out' => array(), 'job' => 1, 'by' => $by, 'apart' => (bool) $apart));

    try {
        return call_user_func($call);
    } finally {
        ws_ai_tool_caller($before);
    }
}

/**
 * Who makes a thing for this job, as a canvas or a page names its maker.
 *
 * @param string $assistant claude | agent:N
 * @return array id, kind, handle
 */
function ws_assist_tools_api_by($assistant)
{
    if (ws_assist_agents_kind($assistant) === '') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');

        return ws_api_claude_canvas_by();
    }

    $id = (int) substr((string) $assistant, strpos((string) $assistant, ':') + 1);

    return array('id' => $id, 'kind' => 'agent', 'handle' => (string) db_value("SELECT handle FROM ws_agents WHERE id = '" . $id . "'"));
}

/**
 * The conversation's state of a request: what its calls before this one
 * proposed, read and made, or the start the site's own assistant has.
 *
 * @param array $row
 * @param array $job
 * @param array $actor
 * @return array ok, error, state
 */
function ws_assist_tools_api_state($row, $job, $actor)
{
    $kept = json_decode((string) ($row['ai_state'] ?? ''), true);
    $kept = is_array($kept) ? $kept : array();

    if (isset($kept['proposals'])) {
        return array('ok' => true, 'error' => '', 'state' => $kept);
    }

    $start = ws_assist_start($row, $actor, false);

    if (!$start['ok']) {
        return $start;
    }

    unset($start['state']['messages']);

    return array('ok' => true, 'error' => '', 'state' => $start['state'] + $kept);
}

/**
 * Why an application gets none of a job's tools: its owner reaches less than
 * the person the flow runs for (less), or may not write in the channel the job
 * reports in (channel).
 *
 * @param array|null $owner      api_load_owner()
 * @param array|null $person     api_load_owner()
 * @param int        $channel_id
 * @return string '' where it gets them
 */
function ws_assist_tools_api_why($owner, $person, $channel_id)
{
    if (!ws_assist_tools_api_covers($owner, $person)) {
        return 'less';
    }

    if ((int) $owner['id'] === (int) $person['id']) {
        return '';
    }

    $channel = ws_channel((int) $channel_id);
    $viewer = ws_ai_viewer((int) $owner['id']);

    return ($viewer && $channel && ws_can_post_channel($viewer, $channel)) ? '' : 'channel';
}

/**
 * The two people a job's tools ask, where they may be given. The Site keeper's
 * job is no person's and its calls are counted by its own run, so an outside
 * assistant gets none of them there.
 *
 * @param array|null $owner api_load_owner()
 * @param array      $job
 * @return array|null person (api_load_owner()), apart
 */
function ws_assist_tools_api_both($owner, $job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    if (ws_keeper_job_is($job)) {
        return null;
    }

    pg_api_panel_require('owner');
    $person = api_load_owner((int) $job['actor_id']);

    return (ws_assist_tools_api_why($owner, $person, (int) $job['channel_id']) !== '') ? null : array('person' => $person, 'apart' => (int) $owner['id'] !== (int) $person['id']);
}

/**
 * What the canvas says under a box whose assistant gets no tools, so that a
 * job that only changes records is not taken for a fault. The flow may still
 * be published.
 *
 * @param int   $person_id the flow's owner
 * @param array $graph
 * @return array[] warnings, ws_flow_problem()
 */
function ws_assist_tools_api_warnings($person_id, $graph)
{
    $out = array();

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $assistant = ((string) ($node['kind'] ?? '') === 'assist') ? (string) ($node['config']['assistant'] ?? '') : '';
        $agent = ws_assist_agents_kind($assistant) === 'agent';

        if (($assistant !== 'claude') && !$agent) {
            continue;
        }

        $app_id = $agent ? (int) db_value("SELECT app_id FROM ws_agents WHERE id = '" . ws_assist_agents_id($assistant) . "'") : (int) ws_claude_config()['app_id'];
        $app = ($app_id > 0) ? ws_claude_app($app_id) : null;

        // One not set up is a problem of its own (ws_step_assist_check()).
        if (!$app) {
            continue;
        }

        pg_api_panel_require('scopes');
        pg_api_panel_require('owner');
        $why = ws_assist_tools_api_why(api_load_owner((int) $app['owner_user_id']), api_load_owner((int) $person_id), (int) ($node['config']['channel_id'] ?? 0));

        if ($why !== '') {
            $out[] = ws_flow_problem('assist_no_tools', ((string) ($node['id'] ?? '') !== '') ? (string) $node['id'] : null, null, ws_assist_tools_api_warning($why), true);
        }
    }

    return $out;
}

/**
 * The sentence of ws_assist_tools_api_why(). Pure but for lang().
 *
 * @param string $why less | channel
 * @return string
 */
function ws_assist_tools_api_warning($why)
{
    return ($why === 'channel')
        ? lang('In this box the assistant only reads and changes records; it makes no pictures, designs or documents: the owner of its application may not write in the channel the box reports to.')
        : lang('In this box the assistant only reads and changes records; it makes no pictures, designs or documents: the owner of its application may reach less than the person the flow runs for.');
}

/**
 * The open request of the job this call's token names, with what both routes
 * need; the call ends here where one is missing.
 *
 * @param array $params id
 * @return array job, actor, row, app, by, apart
 */
function ws_assist_tools_api_open($params)
{
    $job = ws_assist_api_job();

    if (!$job || ((int) $job['id'] !== (int) $params['id'])) {
        api_fail(403, 'job_token_invalid', lang('Send the token of this job in the X-Pinegrap-Job header.'));
    }

    $actor = ws_ai_viewer((int) $job['actor_id']);
    $row = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status IN ('sent', 'running') ORDER BY id DESC LIMIT 1");

    if (!$actor || !is_array($row) || ((string) $job['status'] !== 'running')) {
        api_fail(409, 'closed', lang('The job is no longer open.'));
    }

    $app = (array) api_current_app();
    $both = ws_assist_tools_api_both($app['owner'] ?? null, $job);

    if (ws_keeper_job_is($job)) {
        api_fail(403, 'outside_permission', lang('The Site keeper\'s job has no such tools for an outside assistant.'));
    }

    if ($both === null) {
        api_fail(403, 'outside_permission', lang('The owner of this application may reach less than the person the flow runs for, so the job\'s tools are not given to it.'));
    }

    return array('job' => $job, 'actor' => $actor, 'row' => $row, 'app' => array('scopes' => api_effective_scopes((array) api_current_scopes(), $both['person'])) + $app,
        'by' => ws_assist_tools_api_by((string) $job['assistant']), 'apart' => $both['apart']);
}

/**
 * GET /workspace/assist-jobs/{id}/tools
 *
 * @param array $params id, names
 */
function ws_assist_tools_api_get($params)
{
    $open = ws_assist_tools_api_open($params);
    $tools = ws_assist_tools_api_as($open['actor'], $open['app'], $open['by'], function () use ($open) {
        return ws_assist_tools_api_list($open['row'], $open['job'], $open['actor']);
    }, $open['apart']);

    api_ok(array('job_id' => (int) $open['job']['id'], 'tools' => ws_assist_tools_api_told($tools, (string) ($params['names'] ?? ''))));
}

/**
 * POST /workspace/assist-jobs/{id}/tools
 *
 * @param array $params id, tool, arguments
 */
function ws_assist_tools_api_run($params)
{
    $open = ws_assist_tools_api_open($params);
    $job = $open['job'];
    $name = (string) $params['tool'];

    // Two calls at once would each lay their state over the other's. MySQL
    // refuses a lock name over 64 letters, so the database's name is hashed.
    $lock = "CONCAT('pg_assist_tools_', MD5(CONCAT(DATABASE(), ':', " . (int) $job['id'] . ")))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") !== 1) {
        api_fail(503, 'service_unavailable', lang('This job is busy with another call. Try again in a moment.'));
    }

    // Read again: the call before this one may have written it just now.
    $row = db_item("SELECT * FROM ws_ai_requests WHERE id = '" . (int) $open['row']['id'] . "'");
    $held = ws_assist_tools_api_state($row, $job, $open['actor']);

    if (!$held['ok']) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        api_fail(409, 'closed', $held['error']);
    }

    $state = $held['state'];
    $told = ws_assist_tools_api_as($open['actor'], $open['app'], $open['by'], function () use ($row, $job, $open, $name, $params, &$state) {
        $offered = array_column(ws_assist_tools_api_list($row, $job, $open['actor']), 'name');

        if (!in_array($name, $offered, true)) {
            return array('error' => 'There is no tool named ' . $name . ' in this job. Its tools: ' . implode(', ', $offered) . '.', 'unknown' => true);
        }

        // What the tool itself refuses is met as it runs.
        if (api_dry_run_requested()) {
            return array('unknown' => true);
        }

        // A form's fields by their own names go under answers before any
        // check reads the call (ai_form_answers.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_form_answers.php');
        $put = ws_ai_form_answers_call($row, $state, $name, (array) ($params['arguments'] ?? array()));

        if ($put['error'] !== '') {
            return array('error' => $put['error']);
        }

        $params['arguments'] = $put['args'];

        // Without the contact values where a guest reads the answer.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
        $told = ws_contact_values_read($row, $name, ws_assist_tool_run($row, $state, $name, (array) ($params['arguments'] ?? array())));

        // The change that follows comes in another call: private material is
        // given only once the job is marked for it (content_rules.php).
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

        if (ws_content_rules_job_read_is($name, (array) ($params['arguments'] ?? array()), $told)) {
            if (!ws_content_rules_job_mark((int) $job['id'])) {
                return array('error' => 'This could not be read just now. Call it again.');
            }

            $state['read_private'] = 1;
        }

        // Drafted here: no step of the site's own assistant follows, so none
        // is left for a tool a job does not have.
        return !empty($state['scheduled_todo']) ? array('ok' => true, 'note' => ws_scheduled_draft_ai_drafted($row, $state, PHP_INT_MAX - 1)) : $told;
    }, $open['apart']);

    // Kept though the tool refused: a limit it met is logged once.
    if (empty($told['unknown'])) {
        db_q("UPDATE ws_ai_requests SET ai_state = ? WHERE id = ? AND status IN ('sent', 'running')",
            array((string) json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), (int) $row['id']));
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    if (isset($told['error'])) {
        api_fail(422, 'tool_refused', (string) $told['error'], 'tool');
    }

    api_dry_run_stop('run', 'workspace_assist_job_tool', array('job_id' => (int) $job['id'], 'tool' => $name));

    api_ok(array('job_id' => (int) $job['id'], 'tool' => $name, 'result' => (object) $told));
}

/**
 * What the tools of a request proposed and its answer brings onto the card:
 * nothing for a request without any.
 *
 * @param array $row ws_ai_requests
 * @return array changes, pages, scheduled
 */
function ws_assist_tools_api_held($row)
{
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $held = is_array($state) ? (array) ($state['proposals'] ?? array()) : array();

    return array('changes' => (array) ($held['changes'] ?? array()), 'pages' => (array) ($held['pages'] ?? array()), 'scheduled' => (array) ($held['scheduled'] ?? array()));
}

/**
 * How many changes the calls of an open request hold, counted against the
 * job's limit beside those its other route wrote.
 *
 * @param array $row
 * @return int
 */
function ws_assist_tools_api_count($row)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    return ws_ai_changes_count(ws_assist_design_counted(array('proposals' => ws_assist_tools_api_held($row))));
}

/**
 * The rows an answer brings, checked as a whole before it is taken: a record
 * may have changed since a tool proposed it.
 *
 * @param array $row
 * @return array ok, error, rows, pages
 */
function ws_assist_tools_api_check($row)
{
    $held = ws_assist_tools_api_held($row);
    $checked = $held['changes'] ? ws_assist_changes_input(array_map('ws_ai_change_out', array_values($held['changes'])), $row) : array('ok' => true, 'error' => '', 'rows' => array());

    if (!$checked['ok']) {
        return array('ok' => false, 'error' => $checked['error'], 'rows' => array(), 'pages' => array());
    }

    ws_ai_cards_load();
    $wrong = $held['pages'] ? ws_ai_pages_check($row, $held['pages']) : '';

    return array('ok' => $wrong === '', 'error' => $wrong, 'rows' => array_merge($checked['rows'], ws_ai_flow_rows($held)), 'pages' => $held['pages']);
}

/**
 * Puts what the tools proposed onto the job's card, as an answer of the
 * site's own assistant does (ws_assist_deliver()).
 *
 * @param array  $row
 * @param array  $job
 * @param array  $checked ws_assist_tools_api_check()
 * @param string $text    the answer
 */
function ws_assist_tools_api_keep($row, $job, $checked, $text)
{
    if (!$checked['rows'] && !$checked['pages']) {
        return;
    }

    pg_api_panel_require('scopes');
    pg_api_panel_require('auth');
    $actor = ws_ai_viewer((int) $job['actor_id']);
    $apart = ((int) (api_current_app()['owner']['id'] ?? 0) !== (int) $job['actor_id']);
    ws_assist_tools_api_as($actor, array('scopes' => array_values((array) api_current_scopes())) + (array) api_current_app(), ws_assist_tools_api_by((string) $job['assistant']), function () use ($row, $job, $checked, $text) {
        ws_changes_store_rows($row, (int) $job['message_id'], $checked['rows'], array(), true);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        ws_assist_design_store($row, $job, $checked['pages'], $text, ws_channel((int) $job['channel_id']));
    }, $apart);
}

/**
 * The hand-over's line on these tools, '' where the job has none. Pure.
 *
 * @param int      $job_id
 * @param string[] $names
 * @return string
 */
function ws_assist_tools_api_line($job_id, $names)
{
    return $names ? '- Beside records this job has tools of its own: ' . implode(', ', $names) . '. GET /workspace/assist-jobs/' . (int) $job_id . '/tools says what each does, with ?names=a,b what those take; run one with POST /workspace/assist-jobs/' . (int) $job_id
        . '/tools and {"tool": "...", "arguments": {...}}. What it makes stands under the job\'s card, and what it proposes is handed in with your answer. A made picture is named by its id (m1) in the arguments of these tools alone, so a change that puts one goes through propose_change or propose_record here.' : '';
}
