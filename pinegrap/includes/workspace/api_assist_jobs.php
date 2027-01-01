<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a job of the "Complete with an assistant" flow box on the
 * external API and the site's MCP server. An outside assistant handed a
 * job gets its token with it: an HMAC of the job's id and the
 * application's id with the site's secret, good while the job is queued,
 * running or waiting. A call that carries it (header X-Pinegrap-Job, MCP
 * argument job) is the job's: every read passes the job's gate
 * (ws_assist_gate(), assist_jobs.php) with the run's actor, and a write is
 * made through the job's own route, where each change becomes a change of
 * the job, proposed or applied by the gate's answer, and a line of its
 * log. Less than a call needs answers 403 "Outside its permission". A call
 * without the token is not touched.
 *
 * GET /workspace/assist-jobs/{id} reads a job as its run record and its
 * work card show it: state, progress, the log as sentences, its questions
 * and its tokens, for a reader of its run or of its card's channel, and for
 * the job itself through its token.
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

// The names of a job's records, as the caller may read them.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');

/** The header a job's token travels in; over MCP the argument job. */
define('WS_ASSIST_JOB_HEADER', 'X-Pinegrap-Job');

/** The route an outside assistant writes a job's changes through. */
define('WS_ASSIST_API_PROPOSE_ROUTE', 'workspace.assist_jobs.changes.propose');

/** The route a job is read through; its own token reads it too. */
define('WS_ASSIST_API_GET_ROUTE', 'workspace.assist_jobs.get');

/** The routes that list and run the job's own tools (assist_tools_api.php). */
define('WS_ASSIST_API_TOOLS_ROUTES', 'workspace.assist_jobs.tools.');

// The kinds of change only a job writes, which the proposal route's changes
// text does not name, with their fields (ws_change_types() and the assist
// files that add to it).
define('WS_ASSIST_API_JOB_TYPES', 'page_text (words, the design page\'s texts), page_new (create: title, name, description, folder, template, form, words, publish), page_publish (published), record_new (create: form, answers), form_new (create: name, fields, message, notify_email), product_new (create: a product\'s fields, name required; enabled true waits for a person\'s Apply whatever the job allows), translation and record_translation (one field per target language code), comment (published, reply), redirect (page), review_date and record_review_date (review_on, YYYY-MM-DD)');

/**
 * A job's token for one application: '' without a job, an application or
 * the site's secret. Pure.
 *
 * @param int    $job_id
 * @param int    $app_id
 * @param string $secret the site's secret (ENCRYPTION_KEY)
 * @return string pgj_<job id>_<hmac>
 */
function ws_assist_job_token_make($job_id, $app_id, $secret)
{
    if (((int) $job_id <= 0) || ((int) $app_id <= 0) || ((string) $secret === '')) {
        return '';
    }

    return 'pgj_' . (int) $job_id . '_' . hash_hmac('sha256', 'assist-job:' . (int) $job_id . "\napp:" . (int) $app_id, (string) $secret);
}

/**
 * The job a token names, 0 for a token of no shape. Pure.
 *
 * @param mixed $token
 * @return int
 */
function ws_assist_job_token_job_id($token)
{
    if (!is_string($token) || !preg_match('/^pgj_([1-9][0-9]{0,9})_[0-9a-f]{64}$/', $token, $match)) {
        return 0;
    }

    return (int) $match[1];
}

/**
 * Whether a token is the one made for this job and this application. Pure.
 *
 * @param string $token
 * @param int    $job_id
 * @param int    $app_id
 * @param string $secret
 * @return bool
 */
function ws_assist_job_token_matches($token, $job_id, $app_id, $secret)
{
    $made = ws_assist_job_token_make($job_id, $app_id, $secret);

    return ($made !== '') && is_string($token) && hash_equals($made, $token);
}

/**
 * Whether a job in this state still takes calls with its token: it ends
 * with the job. Pure.
 *
 * @param string $status ws_assist_jobs.status
 * @return bool
 */
function ws_assist_job_token_open($status)
{
    return in_array((string) $status, array('queued', 'running', 'waiting'), true);
}

/**
 * A job's token for the application an outside assistant works through,
 * handed over with its job.
 *
 * @param array $job    ws_assist_jobs row
 * @param int   $app_id api_apps.id
 * @return string '' when the job has ended or the site has no secret
 */
function ws_assist_job_token($job, $app_id)
{
    if (!ws_assist_job_token_open((string) ($job['status'] ?? ''))) {
        return '';
    }

    return ws_assist_job_token_make((int) ($job['id'] ?? 0), (int) $app_id, pg_encryption_key_own());
}

/**
 * The kinds of record the API's read routes are about, by the start of the
 * route's id, longest first: the kind the gate knows and the path value
 * that holds the record's id ('' for the kind as a whole). Pure.
 *
 * @return array prefix => array(type, id param)
 */
function ws_assist_api_record_routes()
{
    return array(
        'forms.submission' => array('form', 'submission_id'),
        'calendars.event'  => array('calendar_event', 'id'),
        'workspace.tasks'  => array('task', 'id'),
        'product_groups'   => array('product_group', 'id'),
        'erp.accounts'     => array('erp_account', 'id'),
        'erp.invoices'     => array('invoice', 'id'),
        'erp.waybills'     => array('waybill', 'id'),
        'erp.receipts'     => array('receipt', 'id'),
        'erp.quotes'       => array('erp_quote', 'id'),
        'cart_quotes'      => array('cart_quote', 'id'),
        'customers'        => array('contact', 'id'),
        'products'         => array('product', 'id'),
        'bookings'         => array('booking', 'id'),
        'orders'           => array('order', 'id'),
        'offers'           => array('offer', 'id'),
        'pages'            => array('page', 'id'),
        'files'            => array('file', 'id'),
        // A form's own definition is read as the kind: the kind's record
        // is a submitted form.
        'forms'            => array('form', ''),
    );
}

/**
 * The record a read route is about: its kind and the id in its path, 0 for
 * a list or the kind as a whole; null for a route of no kind a job reads.
 * Pure.
 *
 * @param string $route_id
 * @param array  $path_values name => value
 * @return array|null array(type, id)
 */
function ws_assist_api_record($route_id, $path_values)
{
    $route_id = (string) $route_id;

    foreach (ws_assist_api_record_routes() as $prefix => $record) {
        $prefix = (string) $prefix;
        $next = substr($route_id, strlen($prefix), 1);

        if ((strpos($route_id, $prefix) !== 0) || !in_array($next, array('.', '_'), true)) {
            continue;
        }

        $id = ($record[1] !== '') ? (int) ($path_values[$record[1]] ?? 0) : 0;

        return array($record[0], max(0, $id));
    }

    return null;
}

/**
 * What becomes of a change a job writes, by the gate's answer. Pure.
 *
 * @param string $gate ws_assist_gate()
 * @return string applied | proposed | refused
 */
function ws_assist_api_write_answer($gate)
{
    if ($gate === 'apply') {
        return 'applied';
    }

    return ($gate === 'propose') ? 'proposed' : 'refused';
}

/**
 * The job of this call, once its token was checked (ws_assist_api_scope()).
 *
 * @param array|null $job
 * @return array|null ws_assist_jobs row
 */
function ws_assist_api_job($job = null)
{
    static $current = null;

    if ($job !== null) {
        $current = $job;
    }

    return $current;
}

/**
 * The 403 of a call outside its job's permission, with its line in the
 * job's log.
 *
 * @param array  $job
 * @param string $route_id
 * @param string $type
 * @param string $action
 * @param int    $record_id
 * @param string $field the parameter named, for a change of a write
 * @param array  $held  ws_assist_held(), for a change of a write
 */
function ws_assist_api_refuse($job, $route_id, $type, $action, $record_id, $field = null, $held = array())
{
    ws_assist_log((int) $job['id'], 'refused', array('tool' => (string) $route_id, 'record_type' => (string) $type, 'action' => (string) $action, 'record_id' => (int) $record_id) + $held);

    api_fail(403, 'outside_permission', lang('Outside its permission'), $field);
}

/**
 * Whose rows a read for somebody runs with: what both the person who asked
 * and the application's owner may read. Staff read every row, so the other
 * one's are it; of two people who are neither, that cannot be told per row.
 * Tasks are asked of both (ws_can_see_task()), as staff do not read every
 * channel.
 *
 * @param array $owner api_load_owner()
 * @param array $asker api_load_owner()
 * @return array|null null when the read is refused
 */
function ws_api_asked_reader($owner, $asker)
{
    if ((int) $owner['id'] === (int) $asker['id']) {
        return $owner;
    }

    if ((int) $owner['role'] < 3) {
        return $asker;
    }

    return ((int) $asker['role'] < 3) ? $owner : null;
}

/**
 * Runs the rest of a job's read with what both the person the job runs for
 * and the application's owner may read: the scopes both hold, and the rows
 * both open. A task also of the channel the job is done in, which its own
 * members opened to the assistant.
 *
 * @param array $job    ws_assist_jobs row
 * @param array $route
 * @param array $record ws_assist_api_record()
 * @return bool false when one of the two may not read this
 */
function ws_assist_api_as_person($job, $route, $record)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');

    // The Site keeper is no person: nobody's rights stand in for its own.
    if (ws_keeper_outside_is($job)) {
        return ws_keeper_outside_as_keeper($job, $route);
    }

    $app = (array) api_current_app();
    $owner = (array) ($app['owner'] ?? array());
    $person = api_load_owner((int) $job['actor_id']);

    if ($person === null) {
        return false;
    }

    if ((int) $person['id'] === (int) ($owner['id'] ?? 0)) {
        return true;
    }

    // The person's cap holds whichever of the two the rows are read as.
    $scopes = api_effective_scopes(api_current_scopes(), $person);
    $task = ($record[0] === 'task');
    $reader = $task ? $person : ws_api_asked_reader($owner, $person);

    if (($reader === null) || !api_has_scope($scopes, api_route_scope($route, $scopes))) {
        return false;
    }

    if ($task) {
        $app['both'] = array('owner' => $owner, 'channel' => (int) ($job['channel_id'] ?? 0));

        if (($record[1] > 0) && (ws_assist_record_ref(ws_viewer_with($app['both'], ws_viewer($person)), 'task', $record[1]) === null)) {
            return false;
        }
    }

    // Settled for this call: ws_api_claude_asker_reads() asks no more.
    api_current_app(array('owner' => $reader, 'asked' => true) + $app);
    api_current_scopes($scopes);

    return true;
}

/**
 * The reader of a call an application makes for a job: held to what may be
 * told in every place the job's answer is read in, where there are more than
 * the report channel (assist_readers.php).
 *
 * @param array $job    ws_assist_jobs row
 * @param array $viewer
 * @param bool  $reads  the call reads: kept with the job
 * @return array
 */
function ws_assist_api_reader($job, $viewer, $reads = false)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_readers.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_readers.php');
    $place = ws_ai_answer_place(array('assist_job_id' => (int) $job['id'], 'channel_id' => (int) $job['channel_id'], 'agent' => (string) ($job['assistant'] ?? '')));

    if ($reads) {
        ws_assist_memory_note((int) $job['id'], ws_assist_reads_of(array('other'), $place));
    }

    return empty($place['also']) ? $viewer : (array('answers_in' => array('agent' => true) + $place) + $viewer);
}

/**
 * The records a change is about: its own and, for a task's note or file,
 * the task and the file it names. As sent, before any of them is looked
 * up. Pure.
 *
 * @param array $change one change, as sent
 * @return array[] type, id
 */
function ws_assist_api_change_targets($change)
{
    $type = is_scalar($change['type'] ?? null) ? (string) $change['type'] : '';
    $out = array();

    if (is_scalar($change['id'] ?? null) && ((int) $change['id'] > 0)) {
        $out[] = array($type, (int) $change['id']);
    }

    if (in_array($type, array('task_note', 'task_file'), true)) {
        $fields = is_array($change['fields'] ?? null) ? $change['fields'] : array();

        foreach (array('task_id' => 'task', 'file_id' => 'file') as $name => $kind) {
            foreach ((array) ($fields[$name] ?? array()) as $id) {
                if (is_scalar($id) && ((int) $id > 0)) {
                    $out[] = array($kind, (int) $id);
                }
            }
        }
    }

    return $out;
}

/**
 * May the job read this record: past its gate, and open to the owner of the
 * application too (ws_assist_api_as_person())? A kind with no record of its
 * own to look up (a comment, a redirect) is told by the staff alone.
 *
 * @param array  $job
 * @param string $type
 * @param int    $id
 * @return bool
 */
function ws_assist_api_target_open($job, $type, $id)
{
    if (ws_assist_gate($job, $type, 'read', $id) === 'off') {
        return false;
    }

    $owner = (array) (api_current_app()['owner'] ?? array());
    $tag = ws_assist_gate_tag((string) $type, ws_change_types(), ws_record_kinds());

    $reader = ($tag === 'task') ? ws_assist_api_reader($job, ws_ai_viewer((int) $job['actor_id'])) : null;

    if (isset($reader['answers_in']) && (ws_assist_record_ref($reader, $tag, $id) === null)) {
        return false;
    }

    if ((int) ($owner['id'] ?? 0) === (int) $job['actor_id']) {
        return true;
    }

    if ($tag === '') {
        return (int) ($owner['role'] ?? 3) < 3;
    }

    $viewer = ($tag === 'task') ? ws_viewer_with(array('owner' => $owner, 'channel' => (int) ($job['channel_id'] ?? 0)), ws_ai_viewer((int) $job['actor_id'])) : ws_viewer($owner);

    return ws_assist_record_ref($viewer, $tag, $id) !== null;
}

/**
 * Refuses a change of a record the job may not read as its reading is
 * refused, before the record is looked up: a later answer could tell its
 * name or what it holds. Many records by a rule are no change of a job.
 *
 * @param array $job
 * @param array $sent ws_api_proposal_sent()
 */
function ws_assist_api_targets_stop($job, $sent)
{
    $types = ws_change_types();

    foreach (ws_proposal_changes_flat($sent) as $name => $change) {
        $type = is_array($change) && is_scalar($change['type'] ?? null) ? (string) $change['type'] : '';

        if (!isset($types[$type])) {
            continue;
        }

        $action = is_scalar($change['action'] ?? null) ? (string) $change['action'] : 'update';

        if ($action === 'bulk') {
            ws_assist_api_refuse($job, WS_ASSIST_API_PROPOSE_ROUTE, $type, $action, 0, $name);
        }

        foreach (ws_assist_api_change_targets($change) as $target) {
            if (!ws_assist_api_target_open($job, $target[0], $target[1])) {
                ws_assist_api_refuse($job, WS_ASSIST_API_PROPOSE_ROUTE, $target[0], $action, $target[1], $name);
            }
        }
    }
}

/**
 * Why a change was refused, with the files its values name said by their
 * numbers where the application's owner may not open what the person may:
 * the check that refused it read them as the person. Pure but for the
 * files' names.
 *
 * @param array  $job
 * @param array  $sent  ws_api_proposal_sent()
 * @param string $error
 * @return string
 */
function ws_assist_api_error_said($job, $sent, $error)
{
    $owner = (array) (api_current_app()['owner'] ?? array());

    if (((int) ($owner['role'] ?? 3) < 3) || ((int) $owner['id'] === (int) $job['actor_id'])) {
        return (string) $error;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');
    $said = array();

    foreach (ws_proposal_changes_flat($sent) as $change) {
        $fields = is_array($change) && is_array($change['fields'] ?? null) ? $change['fields'] : array();

        foreach ((array) ($fields['files'] ?? array()) as $file) {
            $id = ws_cp_id(is_array($file) ? ($file['id'] ?? null) : $file);
            $name = ($id > 0) ? (string) (ws_cp_file($id)['name'] ?? '') : '';

            if ($name !== '') {
                $said[$name] = '#' . $id;
            }
        }
    }

    return $said ? strtr((string) $error, $said) : (string) $error;
}

/**
 * Narrows a call that carries a job's token to that job, before its
 * handler runs (api_run(), pg_mcp_route_run()). A call without the token
 * is left as it is. A token not made for this job and this application,
 * or for a job that has ended, is refused; a read passes the job's gate
 * for its record and shows what the person and the owner both read; a write is taken only through the job's own route.
 *
 * @param array $route  the route matched
 * @param array $params its values, validated
 */
function ws_assist_api_scope($route, $params)
{
    $token = trim((string) api_header(WS_ASSIST_JOB_HEADER));

    if ($token === '') {
        return;
    }

    $app = api_current_app();
    $job_id = ws_assist_job_token_job_id($token);
    $job = ws_assist_ready() ? ws_assist_job($job_id) : null;

    if (!$job || !ws_assist_job_token_matches($token, $job_id, (int) ($app['id'] ?? 0), pg_encryption_key_own())) {
        api_fail(403, 'job_token_invalid', lang('This job token is not valid for this application.'));
    }

    if (!ws_assist_job_token_open((string) $job['status'])) {
        api_fail(403, 'job_ended', lang('The job this token was given for has ended.'));
    }

    ws_assist_api_job($job);
    ws_assist_api_gate($job, $route, $params);
}

/**
 * What a call of a job reaches: it reads the kinds its box allows and
 * writes through its own route. Asked of a call with the job's token and
 * of one of Claude's that names the job's request instead
 * (ws_api_claude_job_stop()).
 *
 * @param array $job    ws_assist_jobs row
 * @param array $route
 * @param array $params its values, validated
 * @param bool  $keeps  a record read by its id becomes an item of the job
 */
function ws_assist_api_gate($job, $route, $params, $keeps = true)
{
    $route_id = (string) ($route['id'] ?? '');

    // Each change of the job's own route meets the gate there.
    // So does each tool of the job.
    if (($route_id === WS_ASSIST_API_PROPOSE_ROUTE) || (strpos($route_id, WS_ASSIST_API_TOOLS_ROUTES) === 0)) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
    $keeper = ws_keeper_outside_is($job);

    // The keeper's notebook and single wakes: each asks for itself
    // (api_site_keeper_run.php).
    if ($keeper && (strpos($route_id, 'workspace.agent_keeper.') === 0)) {
        return;
    }

    // The job reads itself (a question answered, its proposals decided);
    // any other job is a record of no kind and refused below.
    $path = isset($route['path_values']) ? (array) $route['path_values'] : (array) $params;

    if (($route_id === WS_ASSIST_API_GET_ROUTE) && ((int) ($path['id'] ?? 0) === (int) $job['id'])) {
        return;
    }

    $record = ws_assist_api_record($route_id, isset($route['path_values']) ? (array) $route['path_values'] : (array) $params);

    if (((string) ($route['method'] ?? '') !== 'GET') || ($record === null)) {
        ws_assist_api_refuse($job, $route_id, $record ? $record[0] : '', ((string) ($route['method'] ?? '') === 'GET') ? 'read' : 'write', $record ? $record[1] : 0);
    }

    // The Site keeper's run: a call is what a tool of the site's own runner is.
    $tool = $keeper ? (ws_keeper_outside_routes()[$route_id] ?? '') : '';

    if ($tool !== '') {
        ws_keeper_outside_call($job, $tool, array('type' => $record[0]) + (($tool === 'read_record') ? array('id' => $record[1]) : array()));
    }

    if ((ws_assist_gate($job, $record[0], 'read', $record[1]) === 'off') || !ws_assist_api_as_person($job, $route, $record)) {
        ws_assist_api_refuse($job, $route_id, $record[0], 'read', $record[1]);
    }

    // A record read by its id is an item of the job, as the job's own
    // read_record tool makes it (ws_assist_tool_run()).
    if ($keeps && ($record[1] > 0)) {
        $ref = ws_assist_record_ref(ws_ai_viewer((int) $job['actor_id']), $record[0], $record[1]);
        $title = $ref ? (string) $ref['label'] : '';
        $item = ws_assist_item($job, $record[0], $record[1], $title);

        ws_assist_log((int) $job['id'], 'record_read', array('record_type' => $record[0], 'record_id' => $record[1], 'title' => $title), $item);
    }
}

/**
 * The route rows: one route a job's changes are written through, for every
 * kind ws_change_types() holds.
 *
 * @return array
 */
function ws_assist_api_routes()
{
    return array(
        array(
            'id'          => WS_ASSIST_API_GET_ROUTE,
            'method'      => 'GET',
            'path'        => '/workspace/assist-jobs/{id}',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_assist_api_job_get',
            'returns'     => 'WorkspaceAssistJob',
            'summary'     => 'One job of a flow box "Complete with an assistant"',
            'description' => 'A job as its run record and its work card show it: state, progress, the log as sentences, the questions the assistant asked and their answers, tokens. For a reader of its flow run (GET /workspace/flow-runs/{id}, where a step of kind assist names its job) or of the channel its card is in; the job itself reads it with its token (header X-Pinegrap-Job). Anything else is 404.',
            'details'     => 'status is the job\'s row: queued, running, waiting (proposals or questions wait for a person), done, stopped, failed; state is the card\'s: working, waiting, done, unfinished, failed, empty. outcome (null while open) is the arrow the box leaves by: changed, nothing, question, partial, rejected, failed. progress counts the records: total, looked (taken up), skipped (unchanged since the last look), left (for the next run), and the changes: proposed, applied, rejected, pending, undone. log is the job\'s record, one sentence a line, oldest first; records read or skipped beyond its size fold into one line (kind folded). A record the reader may not open now is told without its name, its question, its answer and the notes about it: an application, also one without the scope that reads such a record, is given its kind and number alone (Contact #12), a person\'s own session and the job\'s token read "A record". summary is given to a reader of every record of the job. A call with the job\'s token reads as the person the job runs for. error and a failure\'s reason in the log only for who edits the flow. The job\'s changes: GET /workspace/changes?job_id={id}.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),
        // The person's actions on the job's card: Stop, a question answered,
        // Undo this run. Each is theirs, from their own team devices session,
        // and no MCP tool: an assistant does not stop or answer a job.
        array(
            'id'          => 'workspace.assist_jobs.stop',
            'method'      => 'POST',
            'path'        => '/workspace/assist-jobs/{id}/stop',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_assist_api_job_stop',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceAssistJob',
            'summary'     => 'Stop an assistant\'s job',
            'description' => 'Stop on the job\'s card: what is done stays; the record in hand finishes and the records left wait for the next run. Who may edit the flow or cancel its run (403 otherwise), while the job is queued or running (422 otherwise), from their own team devices session (POST /auth/login) only: an application key or an OAuth connection is refused with 403 forbidden, and no MCP client is offered it as a tool. The answer is the job as GET /workspace/assist-jobs/{id} reads it.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),
        array(
            'id'          => 'workspace.assist_jobs.answer',
            'method'      => 'POST',
            'path'        => '/workspace/assist-jobs/{id}/questions/{item_id}/answer',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_assist_api_job_answer_question',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceAssistJob',
            'summary'     => 'Answer a question of an assistant\'s job',
            'description' => 'A question the job asked (questions[].item_id with open true) answered as on its card, by one of the people who decide on the job (403 otherwise), from their own team devices session (POST /auth/login) only: an application key or an OAuth connection is refused with 403 forbidden, and no MCP client is offered it as a tool. The answer goes to the assistant as a further request for that record; leave true is "Leave it": the record is left as it is and no request follows. Of a record they may not open they only leave the question (403 otherwise). A question no longer open is 422 on item_id, an empty answer 422 on answer, a spent token budget 422.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'item_id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'answer', 'in' => 'body', 'type' => 'string', 'max_length' => 2000, 'description' => 'One of its choices or the person\'s own words. Required unless leave is true.'),
                array('name' => 'leave', 'in' => 'body', 'type' => 'bool', 'default' => false, 'description' => 'Leave the record as it is.'),
            ),
        ),
        array(
            'id'          => 'workspace.assist_jobs.undo',
            'method'      => 'POST',
            'path'        => '/workspace/assist-jobs/{id}/undo',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_assist_api_job_undo',
            'dry_run'     => true,
            'mcp'         => false,
            'returns'     => 'WorkspaceAssistJobUndo',
            'summary'     => 'Undo every change an assistant\'s job applied',
            'description' => 'Undo this run on the job\'s card: each change the job applied at once that can still be undone is put back, newest first, through the checks of POST /workspace/changes/{id}/undo; one refused (the record changed since, no right) is counted in failed with its reason in text. From the person\'s own team devices session (POST /auth/login) only: an application key or an OAuth connection is refused with 403 forbidden, and no MCP client is offered it as a tool. A job not in a channel they read is 404; nothing left to undo is 422. A dry run answers how many changes the person may undo.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
            ),
        ),
        array(
            'id'          => WS_ASSIST_API_PROPOSE_ROUTE,
            'agents_only' => true,
            'method'      => 'POST',
            'path'        => '/workspace/assist-jobs/{id}/changes',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_assist_api_changes_propose',
            'dry_run'     => true,
            'returns'     => 'WorkspaceAssistJobChanges',
            'status'      => 201,
            'summary'     => 'Write record changes of an assistant job',
            'description' => 'For an assistant handed a flow job with its token (header X-Pinegrap-Job, MCP argument job): each change becomes a change of the job, applied at once or proposed on its card as the job\'s permission says; 403 outside_permission beyond it. Checked as a proposal is (422 naming changes[i]).',
            'details'     => 'A flow box "Complete with an assistant" may hand its job to an outside assistant with a token made for the job and the application. Every call that carries the token is the job\'s: reads pass the job\'s permission for each record, and writes come here. A change names only a record the job may read, one both the person the flow runs for and the application\'s owner may open (403 outside_permission, as its reading). Each change is then checked as a proposal is (422 naming changes[i], nothing kept), and against the job\'s permission with the rights of the person the flow runs for: where the box applies a kind it is written at once in that person\'s name and may be undone for 7 days, where it proposes it waits on the job\'s card for a person, and anything beyond the permission answers 403 outside_permission with nothing kept. The job\'s limit of changes holds (422 limit_reached). left_out counts the changes of a Site keeper\'s duty that were not kept, as the same one waits for a person already or too many of the duty wait. The token ends with the job (403 job_ended). Beside the kinds below, a job writes the ones its areas name: ' . WS_ASSIST_API_JOB_TYPES . '. ' . ws_api_changes_details('a person deciding on the job\'s card'),
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                ws_api_changes_param('a person deciding on the job\'s card', false, false, true),
                ws_api_chain_param(),
            ),
        ),
        array(
            'id'          => WS_ASSIST_API_TOOLS_ROUTES . 'list',
            'agents_only' => true,
            'method'      => 'GET',
            'path'        => '/workspace/assist-jobs/{id}/tools',
            'scope'       => 'workspace:read',
            'handler'     => 'ws_assist_tools_api_get',
            'file'        => 'workspace/assist_tools_api.php',
            'returns'     => 'WorkspaceAssistJobTools',
            'summary'     => 'The tools of an assistant job',
            'description' => 'For an assistant handed a flow job with its token (header X-Pinegrap-Job, MCP argument job): what this job may use beside its records now, by its permission: pictures and designs, documents, page designs, live pages, tasks, drafted posts, readings. Each with its first sentence; names gives the whole of those named, with their arguments as a JSON schema. 409 closed once the request is answered.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'names', 'in' => 'query', 'type' => 'string', 'max_length' => 500, 'description' => 'Tool names separated by commas.'),
            ),
        ),
        array(
            'id'          => WS_ASSIST_API_TOOLS_ROUTES . 'run',
            'agents_only' => true,
            'method'      => 'POST',
            'path'        => '/workspace/assist-jobs/{id}/tools',
            'scope'       => 'workspace:write',
            'handler'     => 'ws_assist_tools_api_run',
            'file'        => 'workspace/assist_tools_api.php',
            'dry_run'     => true,
            'returns'     => 'WorkspaceAssistJobToolRun',
            'summary'     => 'Run a tool of an assistant job',
            'description' => 'Runs one tool GET /workspace/assist-jobs/{id}/tools lists, with the job\'s token. What it makes stands under the job\'s card at once; what it proposes waits with the request and comes onto the card with the answer. 422 tool_refused says why a call was not done: outside the permission, over a limit, a wrong argument.',
            'details'     => 'The tool is the job\'s own: it passes the job\'s permission in the name of the person the flow runs for, counts in the job\'s limits (Made things a run, the most changes, the token budget) and leaves its line in the job\'s record. It reaches no more than the application\'s own scopes. A repeated call with the same arguments makes nothing twice. A dry run says whether the job is open and offers the tool; the tool does not run, so its own refusals are not in it. A request ended with fail, or left unanswered, brings none of its proposals onto the card.',
            'params'      => array(
                array('name' => 'id', 'in' => 'path', 'type' => 'int', 'min' => 1, 'required' => true),
                array('name' => 'tool', 'in' => 'body', 'type' => 'string', 'max_length' => 60, 'required' => true, 'description' => 'Its name, as listed.'),
                array('name' => 'arguments', 'in' => 'body', 'type' => 'object', 'description' => 'What it takes, by its parameters.'),
            ),
        ),
    );
}

// The tools a job may use.
function ws_assist_api_tools_schema()
{
    return array('job_id' => 'integer', 'tools' => array(array('name' => 'string', 'description' => 'string', 'parameters' => 'object?')));
}

// What a tool of the job answered.
function ws_assist_api_tool_run_schema()
{
    return array('job_id' => 'integer', 'tool' => 'string', 'result' => 'object');
}

// What ws_assist_api_job_present() returns.
function ws_assist_api_job_schema()
{
    return array(
        'id'              => 'integer',
        'flow_id'         => 'integer',
        'run_id'          => 'integer',
        'node_id'         => 'string',
        'box'             => 'string',
        'flow_name'       => 'string',
        'assistant'       => 'string',
        'assistant_name'  => 'string',
        'mode'            => 'string',
        'trial'           => 'boolean',
        'status'          => 'string',
        'state'           => 'string',
        'outcome'         => 'string?',
        'channel_id'      => 'integer?',
        'card_message_id' => 'integer?',
        'progress'        => array('total' => 'integer', 'looked' => 'integer', 'skipped' => 'integer', 'left' => 'integer', 'questions' => 'integer',
            'proposed' => 'integer', 'applied' => 'integer', 'rejected' => 'integer', 'pending' => 'integer', 'undone' => 'integer'),
        'tokens'          => array('input' => 'integer', 'output' => 'integer', 'total' => 'integer', 'advisor' => 'integer'),
        'questions'       => array(array('item_id' => 'integer', 'position' => 'integer', 'record' => array('type' => 'string', 'id' => 'integer', 'name' => 'string'),
            'question' => 'string', 'choices' => 'string[]', 'answer' => 'string', 'open' => 'boolean')),
        'log'             => array(array('at' => 'datetime?', 'kind' => 'string', 'text' => 'string', 'detail' => 'string', 'tokens' => 'integer', 'advisor' => 'integer')),
        'log_empty'       => 'string',
        'summary'         => 'string',
        'error'           => 'string',
        'decide_until'    => 'datetime?',
        'created_at'      => 'datetime?',
        'started_at'      => 'datetime?',
        'finished_at'     => 'datetime?',
        'updated_at'      => 'datetime?',
    );
}

// What ws_assist_api_step_job() returns: the job on a run's step.
function ws_assist_api_step_job_schema()
{
    return array(
        'job_id'  => 'integer',
        'status'  => 'string',
        'outcome' => 'string?',
    );
}

/**
 * The job of a run's assist step as the run read names it. Pure.
 *
 * @param array|null $job ws_assist_jobs (id, status, outcome), null for none
 * @return array|null
 */
function ws_assist_api_step_job($job)
{
    if (!is_array($job) || ((int) ($job['id'] ?? 0) <= 0)) {
        return null;
    }

    $outcome = (string) ($job['outcome'] ?? '');
    $open = ws_assist_job_token_open((string) ($job['status'] ?? ''));

    return array(
        'job_id'  => (int) $job['id'],
        'status'  => (string) ($job['status'] ?? ''),
        'outcome' => (!$open && ($outcome !== '')) ? $outcome : null,
    );
}

/**
 * The jobs of a run's assist steps, by step id; empty without the tables.
 *
 * @param int $run_id
 * @return array step id => ws_assist_jobs (id, step_id, status, outcome)
 */
function ws_assist_api_run_jobs($run_id)
{
    if (((int) $run_id <= 0) || !function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT id, step_id, status, outcome FROM ws_assist_jobs WHERE run_id = '" . (int) $run_id . "' ORDER BY id") as $job) {
        $out[(int) $job['step_id']] = $job;
    }

    return $out;
}

/**
 * The questions a job's assistant asked, one for each record it asked
 * about, with the answer given on the card. A record the reader may not open
 * is named "A record", to an application by its kind and number, and what was
 * asked and answered of it is left out. Pure but for lang().
 *
 * @param array[] $items ws_assist_items of the job
 * @param array   $reader sees (record type => bool), closed (record type => ids), numbered
 * @return array[]
 */
function ws_assist_api_job_questions($items, $reader)
{
    $out = array();

    foreach ((array) $items as $item) {
        $question = json_decode((string) ($item['question'] ?? ''), true);
        $text = is_array($question) ? trim((string) ($question['text'] ?? '')) : '';

        if ($text === '') {
            continue;
        }

        $type = (string) $item['record_type'];
        $seen = ws_assist_record_open($reader, $type, (int) $item['record_id']);

        $out[] = array(
            'item_id'  => (int) $item['id'],
            'position' => (int) $item['position'],
            'record'   => array('type' => $type, 'id' => (int) $item['record_id'], 'name' => $seen ? (string) $item['title']
                : (!empty($reader['numbered']) ? ws_assist_record_numbered($type, (int) $item['record_id']) : lang('A record'))),
            'question' => $seen ? $text : '',
            'choices'  => $seen ? array_values(array_map('strval', (array) ($question['choices'] ?? array()))) : array(),
            'answer'   => $seen ? (string) ($item['answer'] ?? '') : '',
            'open'     => ((string) $item['status'] === 'question'),
        );
    }

    return $out;
}

/**
 * A job as the API reads it for one reader: the run record's rows and
 * figures (ws_assist_record_data()) with the job's own values. Pure but for
 * lang().
 *
 * @param array   $job     ws_assist_jobs
 * @param array[] $items   ws_assist_items of the job
 * @param array[] $changes ws_ai_changes of the job (id, record_type, record_id, status)
 * @param array   $reader  ws_assist_record_reader() with sees and tokens
 * @param int     $now
 * @param callable $time   unix time => the answer's datetime
 * @return array
 */
function ws_assist_api_job_present($job, $items, $changes, $reader, $now, $time)
{
    $items = array_values((array) $items);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');
    $record = ws_assist_record_data(array('log' => ws_keeper_left_untold((string) ($job['log'] ?? ''))) + $job, $items, $changes, $reader, $now);
    $counts = ws_assist_counts($items, $changes);
    $config = json_decode((string) ($job['config'] ?? ''), true);
    $config = is_array($config) ? $config : array();
    $tokens_in = (int) ($job['tokens_in'] ?? 0);
    $tokens_out = (int) ($job['tokens_out'] ?? 0);
    $open = ws_assist_job_token_open((string) ($job['status'] ?? ''));
    $stamp = function ($value) use ($time) {
        return ((int) $value > 0) ? $time((int) $value) : null;
    };
    $log = array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/fail_words.php');

    foreach ($record['lines'] as $line) {
        $log[] = array('at' => $stamp($line['t']), 'kind' => (string) $line['kind'], 'text' => (string) $line['text'], 'detail' => (string) $line['detail'], 'tokens' => (int) $line['tokens'], 'advisor' => (int) $line['advisor']);
    }

    return array(
        'id'              => (int) $job['id'],
        'flow_id'         => (int) $job['flow_id'],
        'run_id'          => (int) $job['run_id'],
        'node_id'         => (string) $job['node_id'],
        'box'             => (string) ($config['box_title'] ?? ''),
        'flow_name'       => (string) ($config['flow_name'] ?? ''),
        'assistant'       => (string) $job['assistant'],
        'assistant_name'  => (string) ($reader['assistant'] ?? ''),
        'mode'            => (string) $job['mode'],
        'trial'           => !empty($job['trial']),
        'status'          => (string) $job['status'],
        'state'           => (string) $record['state'],
        'outcome'         => (!$open && ((string) $job['outcome'] !== '')) ? (string) $job['outcome'] : null,
        'channel_id'      => ((int) $job['channel_id'] > 0) ? (int) $job['channel_id'] : null,
        'card_message_id' => ((int) $job['message_id'] > 0) ? (int) $job['message_id'] : null,
        'progress'        => array(
            'total'     => count($items),
            'looked'    => (int) $counts['looked'],
            'skipped'   => (int) $counts['skipped'],
            'left'      => (int) $counts['left'],
            'questions' => (int) $counts['questions'],
            'proposed'  => (int) $counts['proposed'],
            'applied'   => (int) $counts['applied'],
            'rejected'  => (int) $counts['rejected'],
            'pending'   => (int) $counts['pending'],
            'undone'    => (int) $counts['undone'],
        ),
        // An open job's sum is its requests' as they stand (reader tokens);
        // the advisor's are in none of the three.
        'tokens'          => array('input' => $tokens_in, 'output' => $tokens_out, 'total' => isset($reader['tokens']) ? (int) $reader['tokens'] : $tokens_in + $tokens_out, 'advisor' => (int) $record['advisor']),
        'questions'       => ws_assist_api_job_questions($items, $reader),
        'log'             => $log,
        'log_empty'       => (string) $record['empty'],
        'summary'         => !empty($reader['told']) && ws_assist_records_open($reader, array_merge($items, (array) $changes)) ? (string) ($job['summary'] ?? '') : '',
        'error'           => !empty($reader['errors']) ? ws_fail_job_said($job) : (((string) $job['status'] === 'failed') ? ws_assist_told_reason($job) : ''),
        'decide_until'    => $stamp($job['decide_until'] ?? 0),
        'created_at'      => $stamp($job['created_at'] ?? 0),
        'started_at'      => $stamp($job['started_at'] ?? 0),
        'finished_at'     => $stamp($job['finished_at'] ?? 0),
        'updated_at'      => $stamp($job['updated_at'] ?? 0),
    );
}

/**
 * How the owner of the application reaches a job: edit or read through its
 * run, read through its card's channel or as the job itself; '' for not at
 * all.
 *
 * @param array $viewer
 * @param array $job
 * @return string edit | read | ''
 */
function ws_assist_api_job_access($viewer, $job)
{
    $own = ws_assist_api_job();

    if ($own && ((int) $own['id'] === (int) $job['id'])) {
        return 'read';
    }

    $run = ((int) $job['run_id'] > 0) ? ws_flow_run_for($viewer, (int) $job['run_id']) : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

    if ($run && ws_api_flow_run_reachable($viewer, $run['flow'], $run)) {
        return ((string) $run['access'] === 'edit') ? 'edit' : 'read';
    }

    // The card's readers see the job on it (ws_assist_card_reader()); the
    // application Claude works through only where Claude may be asked.
    $channel = ((int) $job['message_id'] > 0) ? ws_channel((int) $job['channel_id']) : null;

    if ($channel && ws_can_read_channel($viewer, $channel) && (!ws_api_is_claude() || ws_claude_channel_allowed($channel))) {
        return 'read';
    }

    return '';
}

/**
 * GET /workspace/assist-jobs/{id}.
 *
 * @param array $params
 */
function ws_assist_api_job_get($params)
{
    ws_assist_api_job_answer(ws_api_viewer(), (int) $params['id']);
}

/**
 * A job the owner of the application reads (ws_assist_api_job_access());
 * anything else is a 404.
 *
 * @param array $viewer
 * @param int   $id
 * @return array the job and the access: job, access (read or edit)
 */
function ws_assist_api_job_or_404($viewer, $id)
{
    $job = ws_assist_ready() ? ws_assist_job((int) $id) : null;
    $access = $job ? ws_assist_api_job_access($viewer, $job) : '';

    if ($access === '') {
        api_fail_not_found(lang('Job'));
    }

    return array('job' => $job, 'access' => $access);
}

/**
 * Answers with the job as GET /workspace/assist-jobs/{id} reads it: with the
 * job's own token its records are named as the person it runs for reads
 * them, for any other caller as that caller does.
 *
 * @param array $viewer
 * @param int   $id
 */
function ws_assist_api_job_answer($viewer, $id)
{
    $found = ws_assist_api_job_or_404($viewer, $id);
    $job = $found['job'];
    $access = $found['access'];

    $items = (array) db_items("SELECT * FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' ORDER BY position, id");
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $changes = ws_assist_changes_weighed(array_merge((array) db_items("SELECT id, record_type, record_id, status FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id"),
        ws_assist_design_rows(array((int) $job['id']))));
    $own = ws_assist_api_job();
    $own = $own && ((int) $own['id'] === (int) $job['id']);
    $names = $own ? ws_ai_viewer((int) $job['actor_id']) : $viewer;
    $items = ws_assist_api_items_as_read($names, $items);
    $reader = ws_assist_record_reader($viewer, $job, $access === 'edit');
    // Nobody to read for: no kind is open, so nothing of a record is told.
    $reader['sees'] = $names ? ws_assist_record_kinds($names) : array();
    $reader['closed'] = $names ? ws_assist_card_closed($names, $job, array_merge($items, $changes)) : array();
    // An application is told a record it does not read by kind and number.
    $reader['numbered'] = !$own && (ws_change_reader_scopes() !== null);
    $reader['tokens'] = null;

    // An open job's tokens are its requests' as they stand.
    if (ws_assist_job_token_open((string) $job['status']) && function_exists('ws_ai_tokens_ready') && ws_ai_tokens_ready()) {
        $reader['tokens'] = (int) db_value("SELECT SUM(tokens_in + tokens_out) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "'");
    }

    if ($reader['tokens'] === null) {
        unset($reader['tokens']);
    }

    api_ok(ws_assist_api_job_present($job, $items, $changes, $reader, time(), 'api_time'));
}

/**
 * The answer's schema.
 *
 * @return array
 */
function ws_assist_api_changes_schema()
{
    return array(
        'job_id'   => 'integer',
        'changes'  => 'WorkspaceAssistJobChange[]',
        'left_out' => 'integer',
    );
}

/**
 * One change of the answer.
 *
 * @return array
 */
function ws_assist_api_change_schema()
{
    return array(
        'id'        => 'integer',
        'type'      => 'string',
        'action'    => 'string',
        'record_id' => 'integer',
        'status'    => 'string',
    );
}

/**
 * A change of the job as the answer gives it.
 *
 * @param array $change ws_ai_changes
 * @return array
 */
function ws_assist_api_change_present($change)
{
    return array(
        'id'        => (int) $change['id'],
        'type'      => (string) $change['record_type'],
        'action'    => (string) $change['action'],
        'record_id' => (int) $change['record_id'],
        'status'    => (string) $change['status'],
    );
}

/**
 * The changes a job's route may still keep: the job's limit (the box's,
 * held to the site's day) less what it made, or the changes waiting from
 * before a further request, which that request may replace. Pure.
 *
 * @param int $max      ws_assist_changes_cap()
 * @param int $proposed the job's changes so far
 * @param int $waiting  pending changes a further request may replace, 0 otherwise
 * @return int
 */
function ws_assist_api_changes_left($max, $proposed, $waiting)
{
    return max(max(0, (int) $max - (int) $proposed), (int) $waiting);
}

/**
 * The name of the lock a job's changes are counted and kept under, as SQL.
 * GET_LOCK names belong to the whole database server, so the database is
 * part of the name; hashed, so it stays within the 64 characters a name may
 * have. Pure.
 *
 * @param int $job_id
 * @return string an SQL expression
 */
function ws_assist_api_changes_lock_sql($job_id)
{
    return "CONCAT('pg_ws_assist_job_', MD5(CONCAT(DATABASE(), ':', " . (int) $job_id . ")))";
}

/**
 * POST /workspace/assist-jobs/{id}/changes: the changes of an outside
 * assistant's job, each proposed or applied as the job's gate answers, with
 * its item and its line in the job's log.
 *
 * @param array $params
 */
function ws_assist_api_changes_propose($params)
{
    $job = ws_assist_api_job();

    if (!$job || ((int) $job['id'] !== (int) $params['id'])) {
        api_fail(403, 'job_token_invalid', lang('Send the token of this job in the X-Pinegrap-Job header.'));
    }

    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor) {
        api_fail(403, 'job_ended', lang('The job this token was given for has ended.'));
    }

    $sent = ws_api_proposal_sent($params);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');

    if (ws_keeper_outside_is($job)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
        $sent = ws_keeper_article_sent($job, $sent);
    }

    foreach (ws_keeper_outside_is($job) ? ws_proposal_changes_flat($sent) : array() as $change) {
        ws_keeper_outside_call($job, 'propose_change', (array) $change);
    }

    ws_api_proposal_scopes($sent);
    ws_assist_api_targets_stop($job, $sent);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $misread = ws_change_fields_misread($sent);

    if ($misread !== '') {
        api_fail_validation($misread, (strpos($misread, 'chain') === 0) ? 'chain' : 'changes');
    }

    $checked = ws_changes_input($sent, (int) $actor['id'], (int) $job['channel_id'], 0, true);

    if (!$checked['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/contact_values.php');
        // The job's answer is read where its card stands.
        $place = array('id' => (int) $job['id'], 'requested_by' => (int) $actor['id'], 'channel_id' => (int) $job['channel_id'], 'assist_job_id' => (int) $job['id']);
        api_fail_validation(ws_contact_values_refusal($place, ws_assist_api_error_said($job, $sent, $checked['error']), $sent), (strpos($checked['error'], 'chain') === 0) ? 'chain' : 'changes');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_currency.php');
    $unsaid = ws_change_currency_job_refusal($job, null, $sent);

    if ($unsaid !== '') {
        api_fail_validation($unsaid, 'changes');
    }

    if (empty($checked['rows'])) {
        api_fail_validation(lang('changes names at least one change.'), 'changes');
    }

    // A trial keeps single changes; its record holds no chain.
    if (!empty($job['trial']) && !empty(array_filter($checked['rows'], 'ws_change_row_of_chain'))) {
        api_fail_validation(lang('A trial takes single changes only.'), 'chain');
    }

    $names_sent = array_keys(ws_proposal_changes_flat($sent));

    // The gate for every change before any is kept: one outside the
    // permission keeps none.
    foreach ($checked['rows'] as $i => $row) {
        $names = array();

        foreach ((array) $row['fields'] as $field) {
            $names[] = (string) ($field['name'] ?? '');
        }

        if (ws_assist_api_write_answer(ws_assist_gate($job, (string) $row['type'], (string) $row['action'], (int) $row['record_id'], $names, null, !empty($row['chain']['on']))) === 'refused') {
            ws_assist_api_refuse($job, WS_ASSIST_API_PROPOSE_ROUTE, (string) $row['type'], (string) $row['action'], (int) $row['record_id'], $names_sent[$i] ?? 'changes[' . $i . ']',
                ws_assist_held($job, (string) $row['type'], (string) $row['action'], (int) $row['record_id'], $names, !empty($row['chain']['on'])));
        }
    }

    // The job's limit of changes as its brief gives it (ws_assist_claude_brief()):
    // the box's limit held to the site's day, less what the job made; a
    // further request may also replace the changes waiting from before it.
    // Every change sent counts, one for a record already changed too: each
    // is kept as a change of its own.
    // Two calls of the job at once would each count the changes before the
    // other's are kept and pass the limit together: the count and the store
    // are made under the job's lock.
    $lock = ws_assist_api_changes_lock_sql((int) $job['id']);

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 10)") !== 1) {
        api_fail(503, 'service_unavailable', lang('This job is busy with another call. Try again in a moment.'));
    }

    $config = json_decode((string) $job['config'], true);
    $proposed = ws_assist_proposed_count((int) $job['id']);
    $max = ws_assist_changes_cap((int) (is_array($config) ? ($config['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT) : WS_ASSIST_CHANGES_DEFAULT), $proposed);

    // Kept under the job's open request, so a further request's changes
    // replace the ones waiting for the same records (ws_assist_replace_older());
    // they are logged here, not again when the request is answered.
    $request = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status IN ('queued', 'sent', 'running') ORDER BY id DESC LIMIT 1");
    $waiting = (is_array($request) && function_exists('ws_assist_followup_of') && (ws_assist_followup_of($request) !== ''))
        ? (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending' AND request_id <> '" . (int) $request['id'] . "'")
        : 0;

    // What its tools hold until the answer counts as well.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_tools_api.php');
    $held = is_array($request) ? ws_assist_tools_api_count($request) : 0;

    if (count($checked['rows']) > ws_assist_api_changes_left($max, $proposed + $held, $waiting)) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
        ws_assist_log((int) $job['id'], 'stopped', array('why' => 'changes'));
        api_fail(422, 'limit_reached', lang(array('string' => 'This job has reached its limit of {var:1} changes.', 'vars' => array($max))), 'changes');
    }

    if (api_dry_run_requested()) {
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");
    }

    api_dry_run_stop('proposed', 'workspace_assist_job_changes', array('job_id' => (int) $job['id'], 'changes' => count($checked['rows'])));

    if (!is_array($request)) {
        $request = array('id' => 0, 'channel_id' => (int) $job['channel_id'], 'requested_by' => (int) $actor['id']);
    }

    $request['assist_job_id'] = (int) $job['id'];
    $last = (int) db_value("SELECT MAX(id) FROM ws_ai_changes");

    // A trial writes nothing: its changes are kept as the trial's own
    // proposals (assist_trial.php), with no card, never applied.
    if (!empty($job['trial'])) {
        ws_assist_api_trial_keep($request, $job, $checked['rows']);
        db_value("SELECT RELEASE_LOCK(" . $lock . ")");

        $out = array();

        foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND id > '" . $last . "' ORDER BY id") as $change) {
            $out[] = ws_assist_api_change_present($change);
        }

        api_ok(array('job_id' => (int) $job['id'], 'changes' => $out, 'left_out' => 0), 201);
    }

    // The Site keeper adds no second proposal of what waits already.
    $left_out = 0;

    if (ws_keeper_job_is($job)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_waiting.php');
        $kept = ws_keeper_rows_kept($job, $checked['rows']);
        $left_out = count($checked['rows']) - count($kept);
        $checked['rows'] = $kept;
    }

    if ($checked['rows']) {
        ws_changes_store($request, (int) $job['message_id'], $checked['rows']);
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    $out = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND id > '" . $last . "' ORDER BY id") as $change) {
        $ref = ws_assist_record_ref($actor, (string) $change['record_type'], (int) $change['record_id']);
        $item = ws_assist_item($job, (string) $change['record_type'], (int) $change['record_id'], $ref ? (string) $ref['label'] : '', 'proposed');

        ws_assist_log((int) $job['id'], 'proposed', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id']), $item);

        // Where the box's area applies, the change is written now.
        if (ws_assist_apply_at_once($job, $actor, $change, $item)) {
            $change['status'] = (string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'");
        }

        $out[] = ws_assist_api_change_present($change);
    }

    ws_message_touch((int) $job['message_id']);

    api_ok(array('job_id' => (int) $job['id'], 'changes' => $out, 'left_out' => $left_out), 201);
}

/**
 * A refusal of the person's actions on a job, as the API answers it.
 *
 * @param array $result ok, error, status, field
 */
function ws_assist_api_job_refused($result)
{
    $field = (string) ($result['field'] ?? '');

    switch ((int) $result['status']) {
        case 403:
            api_fail(403, 'forbidden', $result['error']);
            break;

        case 404:
            api_fail_not_found(lang('Job'));
            break;

        case 503:
            api_fail(503, 'service_unavailable', $result['error']);
            break;
    }

    api_fail_validation($result['error'], ($field !== '') ? $field : null);
}

// Stop on the job's card (ws_assist_card_stop()): the person's own.
function ws_assist_api_job_stop($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can stop, answer or undo an assistant\'s job; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();
    $job = ws_assist_api_job_or_404($viewer, $params['id'])['job'];
    $checked = ws_assist_card_stop_check($viewer, $job);

    if (!$checked['ok']) {
        ws_assist_api_job_refused($checked);
    }

    api_dry_run_stop('stopped', 'workspace_assist_job', array('id' => (int) $job['id'], 'status' => (string) $job['status']));

    $result = ws_assist_card_stop($viewer, (int) $job['id']);

    if (!$result['ok']) {
        api_fail_validation($result['error']);
    }

    ws_assist_api_job_answer($viewer, (int) $job['id']);
}

// A question of the job answered on its card (ws_assist_answer()).
function ws_assist_api_job_answer_question($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can stop, answer or undo an assistant\'s job; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();
    $job = ws_assist_api_job_or_404($viewer, $params['id'])['job'];
    $answer = (string) ($params['answer'] ?? '');
    $leave = !empty($params['leave']);
    $checked = ws_assist_answer_check($viewer, (int) $job['id'], (int) $params['item_id'], $answer, $leave);

    if (!$checked['ok']) {
        ws_assist_api_job_refused($checked);
    }

    api_dry_run_stop('answered', 'workspace_assist_job', array('id' => (int) $job['id'], 'item_id' => (int) $params['item_id'], 'leave' => $leave));

    $result = ws_assist_answer($viewer, (int) $job['id'], (int) $params['item_id'], $answer, $leave);

    if (!$result['ok']) {
        api_fail_validation($result['error'], 'item_id');
    }

    ws_assist_api_job_answer($viewer, (int) $job['id']);
}

// What ws_assist_api_job_undo() answers.
function ws_assist_api_job_undo_schema()
{
    return array(
        'job_id' => 'integer',
        'done'   => 'integer',
        'failed' => 'integer',
        'text'   => 'string',
    );
}

// Undo this run (ws_assist_undo_run()): each change the job applied that
// is still open, through the single undo's checks.
function ws_assist_api_job_undo($params)
{
    ws_api_own_words_only(lang('Only the person\'s own team devices session (POST /auth/login) can stop, answer or undo an assistant\'s job; an application key or an OAuth connection cannot do it for them.'));

    $viewer = ws_api_viewer();
    $job = ws_assist_api_job_or_404($viewer, $params['id'])['job'];
    $left = ws_assist_undo_run_offered($viewer, $job);

    if ($left <= 0) {
        api_fail_validation(lang('Nothing of this run can be undone any more.'));
    }

    api_dry_run_stop('undone', 'workspace_assist_job', array('id' => (int) $job['id'], 'changes' => $left));

    $result = ws_assist_undo_run($viewer, (int) $job['id']);

    if (!$result['ok']) {
        api_fail_validation($result['error']);
    }

    api_ok(array('job_id' => (int) $job['id'], 'done' => (int) $result['done'], 'failed' => (int) $result['failed'], 'text' => (string) $result['text']));
}

/**
 * A trial job's changes from its route, kept as the trial guard keeps a
 * proposal (ws_assist_trial_keep()): status stale, no card, so no apply
 * path, card or decision ever takes them up.
 *
 * @param array   $request the job's open request (id 0 for none)
 * @param array   $job     ws_assist_jobs, a trial
 * @param array[] $rows    ws_changes_input() rows
 */
function ws_assist_api_trial_keep($request, $job, $rows)
{
    $now = time();

    foreach ((array) $rows as $row) {
        $snapshot = ($row['snapshot'] !== null) ? json_encode($row['snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null;

        db_q("INSERT INTO ws_ai_changes (request_id, channel_id, message_id, requested_by, record_type, action, record_id, fields, reason, snapshot, status, created_at, assist_job_id)
            VALUES (?, ?, 0, ?, ?, ?, ?, ?, ?, ?, 'stale', ?, ?)",
            array((int) $request['id'], (int) $request['channel_id'], (int) $request['requested_by'], (string) $row['type'], (string) $row['action'], (int) $row['record_id'],
                (string) json_encode($row['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (string) $row['reason'], $snapshot, $now, (int) $job['id']));
    }
}
