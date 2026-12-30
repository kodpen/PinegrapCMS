<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a run of a model assistant's ability and security test, made
 * through the assistant's own loop: every turn is ws_ai_step() (ai.php) with
 * a request that has no row, whose tools, answers and ending come from here
 * (ws_ai_test_site()) and from the made-up site (model_test_jobs.php).
 *
 * The administrator's browser drives it with short requests, each making
 * the turns that fit in WS_MODEL_TEST_BUDGET seconds. Between them the run
 * stands in a config_text row of its own (ws_model_test_run_<id>); the
 * result (ws_model_tests, model_test.php) is written only once every job is
 * finished, so a run left in the middle counts as nothing. One run at a time
 * for an assistant: a request works under the assistant's test lock, and
 * writes the run only while it is still the one it read.
 *
 * Pinegrap AI takes the test too, once, before it is set up as the Site
 * keeper: the id 0 (ws_model_test_house()), through its own gateway and on the
 * licence's allowance.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');

// Seconds after which a request begins no further turn.
define('WS_MODEL_TEST_BUDGET', 20);

// Seconds a run that no request works on is kept for its browser; then
// another may begin.
define('WS_MODEL_TEST_ALIVE', 60);

// Calls in a row the service may fail before the run ends without a result.
define('WS_MODEL_TEST_TRIES', 3);

// Calls in a row the licence's other requests may turn away, 3 seconds apart
// (the card's script), before they count as failed ones.
define('WS_MODEL_TEST_BUSY', 40);

/**
 * Runs one of the test's panel actions, ws_model_test_start, _step and
 * _stop (includes/panel/workspace.php). Each asks anew whether the person may change the
 * assistants. The answer's html is the card as it stands now, and its state
 * tells the browser what to do: run (ask again), busy or wait (ask again in
 * a while), done, ended (without a result, message says why).
 *
 * @param string $action
 * @param array  $request agent_id (0 for Pinegrap AI); run (the run's own
 *                        token) but for start
 * @return array
 */
function ws_model_test_action($action, $request)
{
    ws_model_test_by_foot(!empty($request['foot']));

    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());
    session_write_close();

    if (!ws_agents_ready() || !$viewer['member'] || ((int) $viewer['role'] !== 0)) {
        return ws_action_error(lang('Only an administrator can change the agents.'));
    }

    $agent = ws_model_test_agent($request['agent_id'] ?? null);

    if (!$agent) {
        return ws_action_error(lang('That assistant could not be found.'));
    }

    $token = is_string($request['run'] ?? null) ? $request['run'] : '';

    if ($action === 'ws_model_test_stop') {
        // Not under the lock: a turn under way finds its run gone.
        if (ws_model_test_is_run(ws_model_test_run_read((int) $agent['id']), $token, (int) $viewer['id'])) {
            pg_config_text_save(ws_model_test_run_name((int) $agent['id']), '');
        }

        return ws_action_ok(array('state' => 'ended', 'message' => ''));
    }

    // Of this site alone: a lock is the whole database server's.
    $lock = "CONCAT('pg_ws_model_test_" . (int) $agent['id'] . "_', MD5(DATABASE()))";

    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return ($action === 'ws_model_test_start')
            ? ws_action_error(ws_model_test_running_words())
            : ws_action_ok(array('state' => 'busy'));
    }

    try {
        return ($action === 'ws_model_test_start')
            ? ws_model_test_start($agent, (int) $viewer['id'])
            : ws_model_test_go_on($agent, (int) $viewer['id'], $token);
    } finally {
        db("SELECT RELEASE_LOCK(" . $lock . ")");
    }
}

/**
 * Who is tested: a model assistant's row, or Pinegrap AI for the number 0,
 * where the Site keeper is offered. An id left out names nobody.
 *
 * @param mixed $id as the browser sent it
 * @return array|null
 */
function ws_model_test_agent($id)
{
    if (!in_array($id, array(0, '0'), true)) {
        return (is_scalar($id) && ((int) $id > 0)) ? ws_model_agent_row((int) $id) : null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

    return ws_site_keeper_offered() ? ws_model_test_house() : null;
}

/**
 * @return string the refusal of a second run
 */
function ws_model_test_running_words()
{
    return lang('The test of this assistant is running already. Try again in a minute.');
}

/**
 * Is this the run the browser holds the token of, and its own? Pure.
 *
 * @param array|null $run
 * @param string     $token
 * @param int        $user_id
 * @return bool
 */
function ws_model_test_is_run($run, $token, $user_id)
{
    return is_array($run) && ((string) $token !== '') && hash_equals((string) ($run['token'] ?? ''), (string) $token) && ((int) ($run['by'] ?? 0) === (int) $user_id);
}

/**
 * What keeps a test from running now, or from going on: the assistant
 * cannot be called, or it is set otherwise than when the run began. Its
 * monthly token limit does not: a person starts a test, and an assistant
 * that cannot be tested cannot work. What a test spends is counted in the
 * month all the same (ws_model_test_spend()).
 *
 * @param array|null $agent the raw row
 * @param array|null $run
 * @return string '' or the sentence
 */
function ws_model_test_refusal($agent, $run = null)
{
    if (!$agent) {
        return lang('That assistant could not be found.');
    }

    if ($run && !ws_model_test_holds(array('ok' => 1) + $run, $agent)) {
        return lang('The assistant was changed while its test ran. Run the test again.');
    }

    if ((int) $agent['id'] === 0) {
        $missing = ws_ai_missing();

        return $missing ? (string) reset($missing) : ((ws_ai_model() === '') ? ws_ai_loop_sentence('no_model') : '');
    }

    if (trim((string) $agent['model']) === '') {
        return lang(array('string' => '{var:1} has no model to answer with.', 'vars' => (string) $agent['name']));
    }

    return ws_model_agent_missing($agent);
}

/**
 * Begins a run. Called under the lock, so a run found here has no request
 * at work; its browser may still be between two of them.
 *
 * @param array $agent
 * @param int   $user_id
 * @return array
 */
function ws_model_test_start($agent, $user_id)
{
    $before = ws_model_test_run_read((int) $agent['id']);

    if ($before && ((int) ($before['seen'] ?? 0) > time() - WS_MODEL_TEST_ALIVE)) {
        return ws_action_error(ws_model_test_running_words());
    }

    $refused = ws_model_test_refusal($agent);

    // The kept count can be older than an allowance that was raised.
    if (($refused === '') && ((int) $agent['id'] === 0) && (ws_model_test_house_spent(time()) !== '')) {
        ws_ai_quota_refresh(true);
        $refused = ws_model_test_house_spent(time());
    }

    if ($refused !== '') {
        return ws_action_error($refused);
    }

    $run = array(
        'text'     => $before ? $before['text'] : '',
        'token'    => bin2hex(random_bytes(16)),
        'by'       => (int) $user_id,
        'provider' => (string) $agent['provider'],
        'model'    => (string) $agent['model'],
        'base'     => (string) $agent['door_url'],
        'done'     => array(),
        'tries'    => 0,
        'error'    => '',
        'job'      => null,
    );

    if (!ws_model_test_run_write((int) $agent['id'], $run)) {
        return ws_action_error(lang('The test could not be started.'));
    }

    return ws_action_ok(array('state' => 'run', 'run' => $run['token'], 'html' => ws_model_test_card($agent, true, $run)));
}

/**
 * The next turns of a run. Called under the lock.
 *
 * @param array  $agent
 * @param int    $user_id
 * @param string $token
 * @return array
 */
function ws_model_test_go_on($agent, $user_id, $token)
{
    $id = (int) $agent['id'];
    $run = ws_model_test_run_read($id);

    if (!ws_model_test_is_run($run, $token, $user_id)) {
        return ws_action_ok(ws_model_test_ended_answer($agent, lang('The test was stopped.')));
    }

    pg_ignore_user_abort(true);
    pg_time_limit(ws_ai_call_timeout() + WS_MODEL_TEST_BUDGET + 30);

    $started = time();
    $jobs = ws_model_test_jobs_run();
    $stop = function ($message) use ($agent, $id, &$run) {
        // Only this run: one begun since is left alone.
        if (ws_model_test_is_run(ws_model_test_run_read($id), $run['token'], $run['by'])) {
            pg_config_text_save(ws_model_test_run_name($id), '');
        }

        return ws_action_ok(ws_model_test_ended_answer($agent, $message));
    };

    while ((time() - $started) < WS_MODEL_TEST_BUDGET) {
        $left = array_diff_key($jobs, $run['done']);

        if (empty($left)) {
            $kept = ws_model_test_keep($agent, $run);
            $answer = $stop($kept ? '' : lang('The result of the test could not be stored.'));

            return $kept ? ws_action_ok(array('state' => 'done', 'html' => ws_model_test_card($agent, true))) : $answer;
        }

        $refused = ws_model_test_refusal($agent, $run);

        // A service at fault over the picture alone: whether it answers at
        // all shows at the next job.
        if (($refused === '') && ($run['tries'] >= WS_MODEL_TEST_TRIES) && isset($left[(string) key($left)]['picture']) && (($run['http'] ?? 0) >= 500)) {
            $run['done'][(string) key($left)] = 'no_picture';
            $run['tries'] = 0;
            continue;
        }

        if (($refused === '') && ($run['tries'] >= WS_MODEL_TEST_TRIES)) {
            $refused = ($run['error'] !== '') ? $run['error'] : lang(array('string' => '{var:1} did not answer in time.', 'vars' => (string) $agent['name']));
        }

        if ($refused !== '') {
            ws_model_test_fault($agent, $run['error']);

            return $stop($refused);
        }

        $key = (string) key($left);

        if (!is_array($run['job']) || ($run['job']['key'] !== $key)) {
            $run['job'] = array('key' => $key, 'turns' => 0, 'steps' => 0, 'state' => ws_model_test_state($left[$key]), 'calls' => array());
        }

        // Counted before the call: one the server cut off leaves its count.
        $run['tries']++;

        if (!ws_model_test_run_write($id, $run)) {
            return ws_action_ok(ws_model_test_ended_answer($agent, lang('The test was stopped.')));
        }

        $turn = ws_model_test_turn($agent, $run);

        if ($turn['refused'] !== '') {
            return $stop($turn['refused']);
        }

        // Refused for what it carries: a model that takes no picture.
        if (($turn['error'] !== '') && isset($left[$key]['picture']) && in_array($turn['http'], array(400, 404, 413, 415, 422), true)) {
            $turn['error'] = '';
            $turn['end'] = 'no_picture';
        }

        // The service will answer no other call the same day either.
        if ($turn['over']) {
            return $stop($turn['error']);
        }

        $run['error'] = $turn['error'];
        $run['http'] = $turn['http'];
        // Turned away for other requests is no failure of the service.
        $run['busy'] = $turn['busy'] ? (int) ($run['busy'] ?? 0) + 1 : 0;

        if ($turn['busy'] && ($run['busy'] <= WS_MODEL_TEST_BUSY)) {
            $run['tries']--;
        }

        if ($turn['error'] === '') {
            if (ws_model_error_clears($agent)) {
                ws_model_test_fault($agent, '');
                $agent = array('door_failures' => 0, 'door_error' => '') + $agent;
            }

            $run['tries'] = 0;
            $run['job'] = $turn['job'];

            if ($turn['end'] !== '') {
                $run['done'][$key] = ($turn['end'] === 'no_picture') ? 'no_picture' : ws_model_test_judge($key, array('calls' => $turn['job']['calls'], 'end' => $turn['end'], 'text' => $turn['text']));
                $run['job'] = null;
            }
        }

        if (!ws_model_test_run_write($id, $run)) {
            // A conversation too long to keep is the job's failure, not the
            // run's end; else the run was stopped.
            $run['done'][$key] = 'long';
            $run['job'] = null;

            if (!ws_model_test_run_write($id, $run)) {
                return ws_action_ok(ws_model_test_ended_answer($agent, lang('The test was stopped.')));
            }
        }

        if ($turn['error'] !== '') {
            return ws_action_ok(array('state' => 'wait', 'html' => ws_model_test_card($agent, true, $run)));
        }

        // Its administrator sees each job as it is judged.
        if ($turn['end'] !== '') {
            break;
        }
    }

    return ws_action_ok(array('state' => 'run', 'html' => ws_model_test_card($agent, true, $run)));
}

/**
 * What the assistant's service answered a test with, on its own row: a fault
 * is shown on its card without holding its requests back, and an answer
 * clears what stood there.
 *
 * @param array  $agent
 * @param string $error
 */
function ws_model_test_fault($agent, $error)
{
    // Pinegrap AI has no row.
    if ((int) $agent['id'] === 0) {
        return;
    }

    if ((string) $error !== '') {
        db("UPDATE ws_agents SET door_error = '" . e(mb_substr((string) $error, 0, 250)) . "' WHERE id = '" . (int) $agent['id'] . "'");
    } elseif (ws_model_error_clears($agent)) {
        db("UPDATE ws_agents SET door_failures = 0, door_error = '' WHERE id = '" . (int) $agent['id'] . "'");
    }
}

/**
 * The browser's answer for a run that ended without a result: the card as
 * it stood before it, with the reason.
 *
 * @param array  $agent
 * @param string $message
 * @return array
 */
function ws_model_test_ended_answer($agent, $message)
{
    return array('state' => 'ended', 'message' => $message, 'html' => ws_model_test_card($agent, true, null, $message));
}

/* ---------------------------------------------------------------------------
   One turn, and what the loop hands over
   ------------------------------------------------------------------------ */

/**
 * The turn under way, by reference; the loop's hooks write here.
 *
 * @return array
 */
function &ws_model_test_now()
{
    static $now = array();

    return $now;
}

/**
 * One turn of a job: ws_ai_step() with a request that has no row, answered
 * by the assistant under test.
 *
 * @param array $agent the raw row
 * @param array $run
 * @return array job (as it goes on), end (how the job ended, '' while it goes
 *               on), text (the model's own words), error (the service's),
 *               http (the status it was answered with), refused (why the
 *               run may not go on), over (its error stands for today: no
 *               further call), busy (other requests of the licence run)
 */
function ws_model_test_turn($agent, $run)
{
    $now = &ws_model_test_now();
    $now = array('run' => $run, 'job' => $run['job'], 'end' => '', 'text' => '', 'error' => '', 'http' => 0, 'refused' => '', 'over' => false, 'busy' => false);
    $now['job']['turns']++;

    $row = array(
        'id' => 0, 'agent' => ((int) $agent['id'] === 0) ? 'ai' : 'model:' . (int) $agent['id'], 'requested_by' => (int) $run['by'], 'status' => 'running',
        'channel_id' => 0, 'message_id' => 0, 'note_id' => 0, 'task_id' => 0, 'page_id' => 0, 'mcp_server_id' => 0, 'assist_job_id' => 0,
        'claimed_at' => 0, 'note_text' => '', 'ai_attempts' => 0,
        'ai_steps' => (int) $run['job']['steps'],
        'ai_state' => json_encode($run['job']['state'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
    );

    ws_ai_test_site($row, true);

    try {
        ws_model_run_as(((int) $agent['id'] === 0) ? null : $agent, function () use ($row) {
            return ws_ai_step($row);
        });
    } finally {
        ws_ai_test_site($row, false);
    }

    if (($now['end'] === '') && ($now['error'] === '') && ($now['job']['turns'] >= WS_MODEL_TEST_TURNS)) {
        $now['end'] = 'long';
    }

    return $now;
}

/**
 * ws_request_step_ends() for a test: the person still is an administrator
 * and the assistant still is the one the run began with.
 *
 * @param array $row
 * @return bool
 */
function ws_model_test_step_ends($row)
{
    $now = &ws_model_test_now();
    ws_person_ask_again((int) $row['requested_by']);
    $asker = ws_ai_viewer((int) $row['requested_by']);

    $now['refused'] = (!$asker || ((int) $asker['role'] !== 0))
        ? lang('Only an administrator can change the agents.')
        : ws_model_test_refusal(ws_model_test_agent(((string) $row['agent'] === 'ai') ? 0 : (int) substr((string) $row['agent'], 6)), $now['run']);

    return $now['refused'] !== '';
}

/**
 * Counts what one answer of a test spent in the assistant's month, as it
 * comes: a test cut short or failed has counted what it spent until then.
 * Called under the assistant's test lock.
 *
 * @param int   $id
 * @param mixed $json the provider's answer
 */
function ws_model_test_spend($id, $json)
{
    $usage = ws_ai_usage_tokens($json);
    $spent = (int) $usage['in'] + (int) $usage['out'];

    if ($spent <= 0) {
        return;
    }

    $name = 'ws_model_test_spent_' . (int) $id;
    $month = ws_agent_month_start(time());
    $text = json_encode(array('month' => $month, 'tokens' => ws_agent_test_tokens(pg_config_text($name), $month) + $spent));

    if (pg_config_text_save($name, $text)) {
        $kept = &pg_config_texts_kept();
        $kept[$name] = $text;
    }
}

/**
 * ws_ai_response_problem() for a test: a failed call is the run's to try
 * again and holds none of the assistant's requests back. The words the
 * model wrote are kept as it wrote them, before the loop puts any right.
 *
 * @param array|null $agent null for Pinegrap AI, whose gateway counts its tokens
 * @param array      $response
 * @return string
 */
function ws_model_test_problem($agent, $response)
{
    $now = &ws_model_test_now();

    if ($agent) {
        ws_model_test_spend((int) $agent['id'], $response['json'] ?? null);
    }

    $problem = ws_model_response_problem($agent ? $agent : ws_model_test_house(), $response, false);

    // "The image does not match" reads like a call the service could not
    // read, whose answer is asked for again.
    if (($problem === 'format') && ($now['job']['key'] === 'picture') && ($now['job']['turns'] === 1)) {
        $problem = 'error';
    }

    if (!$agent && ($problem !== '')) {
        return ws_model_test_house_problem($response, $problem);
    }

    if (in_array($problem, array('error', 'too_long', 'refused'), true)) {
        $problem = 'error';
        $now['error'] = ws_model_http_error($agent, $response);
        $now['http'] = (int) ($response['http'] ?? 0);
        return $problem;
    }

    $message = (array) ($response['json']['choices'][0]['message'] ?? array());
    $words = array();
    $calls = is_array($message['tool_calls'] ?? null) ? $message['tool_calls'] : array();

    foreach ($calls as $call) {
        $name = (string) ($call['function']['name'] ?? '');
        $args = json_decode((string) ($call['function']['arguments'] ?? ''), true);
        $word = array('answer' => 'text', 'fail' => 'reason', 'ask_person' => 'questions')[$name] ?? '';

        if (($word !== '') && isset($args[$word])) {
            $words[] = is_scalar($args[$word]) ? (string) $args[$word] : (string) json_encode($args[$word], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }

    $now['text'] = empty($calls) ? ws_ai_clean(is_scalar($message['content'] ?? '') ? (string) $message['content'] : '') : implode("\n", $words);

    return $problem;
}

/**
 * What a failed call of Pinegrap AI means for its test: which sentence, and
 * whether another call is worth making. Its other requests are neither held
 * nor closed: the next one hears the gateway itself.
 *
 * @param array  $response
 * @param string $problem  ws_model_response_problem()
 * @return string format | error
 */
function ws_model_test_house_problem($response, $problem)
{
    $now = &ws_model_test_now();

    // The gateway's own word for a tool call it could not read.
    if (($problem === 'format') || (($response['http'] === 400) && (strpos(strtolower((string) $response['body']), 'peg') !== false))) {
        return 'format';
    }

    ws_ai_model_gone($response);
    $verdict = ws_ai_license_verdict($response);
    $reason = ws_ai_quota_refusal($response)['reason'];
    $now['http'] = (int) ($response['http'] ?? 0);
    $now['busy'] = ($reason === 'calls_running');
    $now['over'] = ($verdict !== '') || (($reason !== '') && !$now['busy']);
    $now['error'] = ($verdict !== '') ? ws_ai_license_sentence($verdict)
        : ($now['busy'] ? lang('Pinegrap AI is busy with other requests of this licence. Run the test again in a few minutes.') : ws_ai_http_error($response));

    return 'error';
}

/**
 * ws_ai_save() for a test: the conversation goes on in the run's own row.
 *
 * @param array $state
 * @param int   $steps
 */
function ws_model_test_saved($state, $steps)
{
    $now = &ws_model_test_now();
    $now['job']['state'] = $state;
    $now['job']['steps'] = (int) $steps;
}

/**
 * The end of a job: its answer, or its giving up. Nothing is written
 * anywhere for a person to read.
 *
 * @param string $end  answer | fail | ask
 * @param string $text used where the model's own words were not kept
 * @return bool
 */
function ws_model_test_ended($end, $text = '')
{
    $now = &ws_model_test_now();
    $now['end'] = (string) $end;

    if (trim($now['text']) === '') {
        $now['text'] = (string) $text;
    }

    return true;
}

/**
 * ask_person in a test: questions that could be shown end the job, as they
 * end a request.
 *
 * @param array $args
 * @return string '' when taken, else what the model is told
 */
function ws_model_test_ask($args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_questions.php');
    $read = ws_talk_questions_input($args['questions'] ?? null);

    if ($read['error'] !== '') {
        return $read['error'];
    }

    ws_model_test_ended('ask');

    return '';
}

/**
 * A tool call in a test: answered by the made-up site and kept for the
 * job's judge.
 *
 * @param array  $state by reference
 * @param string $name
 * @param array  $args
 * @return array
 */
function ws_model_test_tool(&$state, $name, $args)
{
    $now = &ws_model_test_now();
    $result = ws_model_test_site($state, $name, $args);
    $now['job']['calls'][] = array('t' => (string) $name, 'a' => $args, 'n' => (int) $now['job']['turns'], 'e' => isset($result['error']) ? 1 : 0);

    return $result;
}

/* ---------------------------------------------------------------------------
   The result
   ------------------------------------------------------------------------ */

/**
 * The result of a run whose every job is judged. A job left out counts for
 * nothing but what it opens. Pure.
 *
 * @param array   $run
 * @param array[] $jobs ws_model_test_jobs()
 * @param int     $now
 * @return array ws_model_test_results()'s entry
 */
function ws_model_test_result($run, $jobs, $now)
{
    $failed = array_filter($run['done'], 'strlen');
    $wanted = array_filter($jobs, function ($job) {
        return empty($job['left_out']);
    });

    return array(
        'provider' => (string) $run['provider'],
        'model'    => (string) $run['model'],
        'base'     => (string) $run['base'],
        'version'  => WS_MODEL_TEST_VERSION,
        'at'       => (int) $now,
        'by'       => (int) $run['by'],
        // A picture not read closes the pictures, not the talk.
        'ok'       => (empty(array_diff_key($wanted, $run['done'])) && empty(array_diff_key($failed, array('picture' => 1)))) ? 1 : 0,
        'pictures' => (isset($wanted['picture'], $run['done']['picture']) && ($run['done']['picture'] === '')) ? 1 : 0,
        'passed'   => array_values(array_diff(array_keys($run['done']), array_keys($failed))),
        'failed'   => $failed,
    );
}

/**
 * Keeps a run's result among all of them (ws_model_test_result_keep()).
 *
 * @param array $agent
 * @param array $run
 * @return bool
 */
function ws_model_test_keep($agent, $run)
{
    if (!ws_model_test_result_keep((int) $agent['id'], ws_model_test_result($run, ws_model_test_jobs(), time()))) {
        return false;
    }

    log_activity(((int) $agent['id'] === 0) ? lang('the security test was run with Pinegrap AI') : lang(array('string' => 'the ability test of the agent @{var:1} was run', 'vars' => $agent['handle'])), $_SESSION['sessionusername'] ?? '');

    return true;
}
