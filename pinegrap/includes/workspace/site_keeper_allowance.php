<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper may spend and what stops it: its share of
 * the day, the ceiling of one run, the reasons no duty begins, and the pause
 * of a duty that failed three runs in a row. Its tokens are the site's and
 * stand on nobody in "Use by person": they are counted here from the
 * requests of its own jobs. ws_keeper_allowance() is the one reading of it.
 *
 * The share is the keeper's own row (ws_site_keepers.share); the two figures
 * beside it and the marks of the duties are rows of config_text.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_model.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');

/** The rows of config_text: the two figures, and the duties' failures and pauses. */
define('WS_KEEPER_ALLOWANCE_ROW', 'ws_site_keeper_allowance');
define('WS_KEEPER_STOPS_ROW', 'ws_site_keeper_stops');

/** Tokens a day the share is taken from where nothing limits the day: by default, least and most. */
define('WS_KEEPER_DAY_TOKENS', 1000000);
define('WS_KEEPER_DAY_TOKENS_MIN', 10000);
define('WS_KEEPER_DAY_TOKENS_MAX', 1000000000);

/**
 * The most one run spends, by default, and how far over its estimate it may
 * go. The first stands well over the estimate of a duty that writes: an
 * article read, written and checked takes about 122,000, and at most 203,000
 * were seen.
 */
define('WS_KEEPER_RUN_TOKENS', 300000);
define('WS_KEEPER_RUN_TIMES', 3);

/** Failed runs in a row that pause a duty. */
define('WS_KEEPER_FAILED_RUNS', 3);

// ----------------------------------------------------------------------------
// The figures
// ----------------------------------------------------------------------------

/**
 * A row of config_text as it stands now, not as this request read it before.
 *
 * @param string $name
 * @return string
 */
function ws_keeper_text_now($name)
{
    $kept = &pg_config_texts_kept();
    unset($kept[$name]);

    return pg_config_text($name);
}

/**
 * The two figures beside the share, each within its bounds. Pure.
 *
 * @param mixed $kept the row, decoded
 * @return array day_tokens, run_tokens
 */
function ws_keeper_allowance_settings($kept)
{
    $kept = is_array($kept) ? $kept : array();
    $figure = function ($name, $default, $least, $most) use ($kept) {
        $value = $kept[$name] ?? null;

        return is_numeric($value) ? (int) max($least, min($most, (float) $value)) : $default;
    };

    return array(
        'day_tokens' => $figure('day_tokens', WS_KEEPER_DAY_TOKENS, WS_KEEPER_DAY_TOKENS_MIN, WS_KEEPER_DAY_TOKENS_MAX),
        'run_tokens' => $figure('run_tokens', WS_KEEPER_RUN_TOKENS, 1000, 10000000),
    );
}

/**
 * Saves the share and the two figures; a key that is not sent stays.
 *
 * @param array|null $viewer
 * @param array      $input share (1-100), day_tokens, run_tokens
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_allowance_save($viewer, $input, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();

    if (!$keeper || !$keeper['living']) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    foreach (array('share', 'day_tokens', 'run_tokens') as $name) {
        if (isset($input[$name]) && (!is_scalar($input[$name]) || !preg_match('/\A[0-9]{1,10}\z/', (string) $input[$name]))) {
            return array('ok' => false, 'error' => lang('Enter a whole number.'));
        }
    }

    if (isset($input['share'])) {
        db_q("UPDATE ws_site_keepers SET share = ?, updated_by = ?, updated_at = ? WHERE id = ? AND living = 1",
            array(max(1, min(100, (int) $input['share'])), (int) $viewer['id'], (int) $now, $keeper['id']));
    }

    $was = ws_keeper_allowance_settings(json_decode(ws_keeper_text_now(WS_KEEPER_ALLOWANCE_ROW), true));
    $figures = ws_keeper_allowance_settings(array_intersect_key($input, $was) + $was);
    $saved = ($figures === $was) || pg_config_text_save(WS_KEEPER_ALLOWANCE_ROW, (string) json_encode($figures));

    return array('ok' => $saved, 'error' => $saved ? '' : lang('The Site keeper could not be saved. Try again.'));
}

// ----------------------------------------------------------------------------
// The day
// ----------------------------------------------------------------------------

/**
 * The tokens a day the share is taken from, never "without a limit": the
 * licence's daily limit for Pinegrap AI, a thirtieth of a connected
 * assistant's monthly limit or what its month has left when that is less,
 * else the setting. An allowance that cannot be read is not one without a
 * limit: it gives nothing. Pure.
 *
 * @param string     $assistant ai or model:<id>
 * @param array|null $quota     pg_ai_quota()
 * @param int|null   $limit     the connected assistant's tokens a month, 0
 *                              for no limit, null where it is gone
 * @param int        $spent     what its month has used
 * @param int        $setting   day_tokens
 * @return array tokens, from (licence | month | setting | unread)
 */
function ws_keeper_day_base($assistant, $quota, $limit, $spent, $setting)
{
    $ai = ((string) $assistant === 'ai');

    if ($ai ? (!is_array($quota) || empty($quota['enabled'])) : ($limit === null)) {
        return array('tokens' => 0, 'from' => 'unread');
    }

    if ($ai && ((int) $quota['limit'] > 0)) {
        return array('tokens' => (int) $quota['limit'], 'from' => 'licence');
    }

    if (!$ai && ((int) $limit > 0)) {
        return array('tokens' => min((int) ceil((int) $limit / 30), max(0, (int) $limit - (int) $spent)), 'from' => 'month');
    }

    return array('tokens' => (int) $setting, 'from' => 'setting');
}

/**
 * The tokens the keeper's own requests spent since a moment, one still
 * running included. What a person asked on its card is that person's. Every
 * status is named so that idx_status bounds the period.
 *
 * @param string $assistant each assistant is counted on its own, with the second checks of any
 * @param int    $from
 * @return int
 */
function ws_keeper_spent($assistant, $from)
{
    // What an application agent uses is on its own account and never seen
    // here: each run counts as the estimate a person was shown, and the
    // second checks another assistant did for it as they are.
    $agent = ws_keeper_agent_is($assistant);
    $spent = 0;

    if ($agent) {
        foreach ((array) db_items("SELECT config FROM ws_assist_jobs WHERE actor_id = '" . PG_SITE_KEEPER_ID . "' AND assistant = '" . e((string) $assistant) . "'
            AND trial = 0 AND started_at >= '" . (int) $from . "'") as $job) {
            $config = json_decode((string) $job['config'], true);

            // One a person asked for counts on that person.
            if (empty($config['asked_by'])) {
                $spent += (int) ($config['token_budget'] ?? 0) ?: WS_KEEPER_DUTY_TOKENS;
            }
        }
    }

    if (!ws_ai_tokens_ready()) {
        return $spent;
    }

    return $spent + (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests USE INDEX (idx_status)
        WHERE status IN ('queued', 'sent', 'running', 'answered', 'failed', 'cancelled') AND created_at >= '" . (int) $from . "'
            AND assist_job_id > 0 AND requested_by = '" . PG_SITE_KEEPER_ID . "' AND (" . ($agent ? '' : "agent = '" . e((string) $assistant) . "' OR ") . "note_text LIKE '" . e(WS_ASSIST_SECOND_MARK) . "%') AND mcp_task_note NOT LIKE 'person:%'");
}

/**
 * What the keeper may spend today and what it spent: the one reading for its
 * runs, its plan's estimate and its screen. The day is the one the flows'
 * share is counted in, the site's. With Pinegrap AI the keeper's extra
 * allowance, while the licence gives one, is added to its share.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $now
 * @return array share (percent), base and from (ws_keeper_day_base()), day
 *               (its tokens a day), used, left, spent (bool), starts_at,
 *               ends_at, day_tokens, run_tokens
 */
function ws_keeper_allowance($keeper, $now)
{
    $settings = ws_keeper_allowance_settings(json_decode(ws_keeper_text_now(WS_KEEPER_ALLOWANCE_ROW), true));
    $assistant = (string) $keeper['assistant'];
    $quota = ($assistant === 'ai') ? pg_ai_quota() : null;
    $model = (strpos($assistant, 'model:') === 0) ? (int) substr($assistant, 6) : 0;
    $limit = (($model > 0) && ws_model_agent_row($model)) ? ws_agent_token_limit($model) : null;
    // No limit is known of an application agent that is there: the setting holds.
    $limit = (ws_keeper_agent_is($assistant) && ws_assist_agent_row($assistant)) ? 0 : $limit;
    $base = ws_keeper_day_base($assistant, $quota, $limit, ($limit > 0) ? ws_agent_month_tokens($model) : 0, $settings['day_tokens']);
    $starts_at = (int) strtotime('today', (int) $now);
    $share = max(1, min(100, (int) $keeper['share']));
    $extra = ($base['from'] !== 'unread') ? (int) ($quota['site_keeper']['extra_tokens'] ?? 0) : 0;
    $day = (int) floor($base['tokens'] * $share / 100) + $extra;
    $used = ws_keeper_spent($assistant, $starts_at);

    return array('share' => $share, 'base' => $base['tokens'], 'from' => $base['from'], 'day' => $day, 'used' => $used, 'left' => max(0, $day - $used),
        'spent' => ($used >= $day), 'starts_at' => $starts_at, 'ends_at' => (int) strtotime('tomorrow', (int) $now)) + $settings;
}

/**
 * The keeper's day in plain words where no licence limits it, for the step
 * a person allows it on; '' for a licence's day. Pure but for lang().
 *
 * @param array  $allowance ws_keeper_allowance()
 * @param string $assistant
 * @return string
 */
function ws_keeper_day_said($allowance, $assistant)
{
    if (!in_array($allowance['from'], array('month', 'setting'), true)) {
        return '';
    }

    $tokens = pg_format_number($allowance['day'], 0);

    if (ws_keeper_agent_is($assistant)) {
        return lang(array('string' => 'Up to {var:1} tokens a day, counted by the estimate of each duty. This site cannot count what the agent uses; its cost is on the agent\'s own account.', 'vars' => $tokens));
    }

    return ((string) $assistant === 'ai') ? lang(array('string' => 'Up to {var:1} tokens a day.', 'vars' => $tokens))
        : lang(array('string' => 'Up to {var:1} tokens a day on your own key.', 'vars' => $tokens));
}

/**
 * What the two shares of Pinegrap AI's day leave for people's own talks at
 * the least, as a line under the keeper's share. It refuses nothing. Pure
 * but for lang().
 *
 * @param int $share the keeper's, percent
 * @param int $flows the flows' (ai_share), percent
 * @return array percent, text, tone ('' | warning)
 */
function ws_keeper_people_left($share, $flows)
{
    $left = max(0, 100 - (int) $share - (int) $flows);

    return array('percent' => $left, 'text' => lang(array('string' => 'At least {var:1}% of the day stays for people\'s own talks.', 'vars' => $left)), 'tone' => ($left > 0) ? '' : 'warning');
}

// ----------------------------------------------------------------------------
// A start
// ----------------------------------------------------------------------------

/**
 * Why a duty does not begin now, by what stands first in the way: the
 * licence, an allowance that cannot be read or is used up, and a share of
 * the day with less left than the duty's own figure.
 *
 * @param array $keeper    ws_site_keeper()
 * @param array $allowance ws_keeper_allowance()
 * @param int   $estimate  the duty's tokens_run
 * @param int   $now
 * @return string licence_ended | model_stopped | allowance_unread | allowance_spent | share_spent | ''
 */
function ws_keeper_start_code($keeper, $allowance, $estimate, $now)
{
    if (!ws_site_keeper_offered()) {
        return 'licence_ended';
    }

    if (ws_keeper_model_stopped((string) $keeper['assistant'], $now) !== '') {
        return 'model_stopped';
    }

    $assistant = (string) $keeper['assistant'];
    $quota = ($assistant === 'ai') ? pg_ai_quota() : null;

    // A figure kept from a day that ended tells nothing of this one.
    if (($allowance['from'] === 'unread') || ($quota && (((int) $quota['resets_at'] > 0) ? ((int) $now >= (int) $quota['resets_at']) : ((int) $now - (int) $quota['checked'] >= 86400)))) {
        return 'allowance_unread';
    }

    $model = (strpos($assistant, 'model:') === 0) ? ws_model_agent_row((int) substr($assistant, 6)) : null;

    // The licence's day may be spent while the keeper's extra allowance still
    // holds this duty.
    if (isset($quota['site_keeper'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');
    }

    if (isset($quota['site_keeper']) ? ws_keeper_day_spent($quota, $estimate, $now) : ws_assist_tokens_spent($model ? ws_agent_token_refusal($model) : '', $quota)) {
        return 'allowance_spent';
    }

    return ($allowance['spent'] || ($allowance['left'] < (int) $estimate)) ? 'share_spent' : '';
}

/**
 * Asked before a duty's flow writes a run (ws_flow_anchor_start()): the
 * sentence of why it does not begin now, '' when it may. Nothing failed: the
 * duty waits for its next time. The report addresses hear of it once a day.
 *
 * @param array|null $graph the flow's live version
 * @param int        $now
 * @param bool       $person a person asked for it: the keeper's share does not hold it, and they read the answer
 * @return string
 */
function ws_keeper_start_waits($graph, $now, $person = false)
{
    $keeper = ws_site_keeper();

    if (!$keeper) {
        return '';
    }

    // Whoever wrote the line knows of it, so nobody is mailed; what else is
    // asked below would be told as the reason.
    if (!WS_SITE_KEEPER_OPEN) {
        return lang('The Site keeper is not open on this site yet.');
    }

    // Files or tables change under it: its next time comes by itself.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_guards.php');

    if (ws_keeper_updating($now)) {
        return lang('The site is being updated, so the Site keeper starts no duty now.');
    }

    // The assistant itself: its test holds no more, as its model changed, or
    // it is not on the site any more.
    $refused = ws_site_keeper_assistant_refusal((string) $keeper['assistant']);

    if ($refused !== '') {
        ws_keeper_stop_tell($keeper, 'assistant_unfit', (string) $keeper['assistant'], '', $now);

        return $refused;
    }

    // The licence's figure is read anew at each start, once a minute at most.
    if (((string) $keeper['assistant'] === 'ai') && pg_ai_quota_due(pg_ai_quota(), $now)) {
        ws_ai_quota_refresh();
    }

    $estimate = 0;

    foreach ((array) ($graph['nodes'] ?? array()) as $node) {
        $estimate = ((string) $node['kind'] === 'assist') ? (int) ($node['config']['tokens']['value'] ?? 0) : $estimate;
    }

    $allowance = ws_keeper_allowance($keeper, $now);
    $code = ws_keeper_start_code($keeper, $allowance, $estimate, $now);

    if (($code === '') || ($person && ($code === 'share_spent'))) {
        return '';
    }

    if ($person) {
        return ws_keeper_stop_sentence($code);
    }

    // A faulty version is told once, the others once a day.
    if (($code !== 'model_stopped') || ws_keeper_model_tell_due((string) $keeper['assistant'], ws_keeper_model_stopped((string) $keeper['assistant'], $now))) {
        ws_keeper_stop_tell($keeper, $code, date('Ymd', $allowance['starts_at']), '', $now);
    }

    return ws_keeper_stop_sentence($code);
}

/**
 * Why no duty begins. Pure but for lang().
 *
 * @param string $code
 * @return string
 */
function ws_keeper_stop_sentence($code)
{
    switch ((string) $code) {
        case 'licence_ended':
            return lang('The subscription is not valid now, so the Site keeper starts no duty.');

        case 'model_stopped':
            return lang('The version of the Site keeper\'s assistant must not work unattended for now, so it starts no duty.');

        case 'allowance_unread':
            return lang('The assistant\'s allowance could not be read, so the Site keeper starts no duty.');

        case 'allowance_spent':
            return lang('The assistant\'s allowance is used up, so the Site keeper starts no duty.');

        case 'share_spent':
            return lang('Too little is left of the Site keeper\'s share of the day for this duty. It goes on when the day turns.');
    }

    return '';
}

/**
 * The mail of a stop, by the report's own rule of once a day a matter.
 *
 * @param array  $keeper
 * @param string $code  a code of ws_keeper_report_codes()
 * @param string $about what tells this matter from another of its code: the day, or the duty
 * @param string $duty  the duty's key, '' for the keeper as a whole
 * @param int    $now
 * @return array ws_keeper_tell_now()
 */
function ws_keeper_stop_tell($keeper, $code, $about, $duty, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');

    return ws_keeper_tell_now($keeper, array('duty' => $duty, 'saw' => array(array('code' => $code, 'about' => $about))), ws_keeper_permission($keeper)['trial_until'], $now);
}

// ----------------------------------------------------------------------------
// A run
// ----------------------------------------------------------------------------

/**
 * Is an assistant an application agent, which works outside this site? Pure.
 *
 * @param string $assistant
 * @return bool
 */
function ws_keeper_agent_is($assistant)
{
    $id = (strncmp((string) $assistant, 'agent:', 6) === 0) ? (string) substr((string) $assistant, 6) : '';

    return ctype_digit($id) && ($id[0] !== '0');
}

/**
 * Has the time of an application agent's run passed? The box's longest time,
 * from its start: nothing of it runs here, so no turn of the site's own
 * runner would end it. Pure.
 *
 * @param array $job ws_assist_jobs row
 * @param int   $now
 * @return bool
 */
function ws_keeper_run_late($job, $now)
{
    $time = (int) (json_decode((string) ($job['config'] ?? ''), true)['time'] ?? WS_ASSIST_TIME);

    return ws_keeper_agent_is($job['assistant'] ?? '') && ((int) ($job['started_at'] ?? 0) > 0) && ((int) $now - (int) $job['started_at'] >= $time);
}

/**
 * The most one run of a duty spends: three times the estimate the person was
 * shown, at most the setting, never less than the estimate. Pure.
 *
 * @param int $estimate the duty's tokens_run
 * @param int $most     run_tokens
 * @return int
 */
function ws_keeper_run_ceiling($estimate, $most)
{
    // A duty allowed with a lower figure than a run needs keeps it in its
    // flow: its run goes as far as one of the least figure.
    $estimate = ((int) $estimate > 0) ? max(WS_KEEPER_DUTY_TOKENS, (int) $estimate) : 0;

    return ($estimate > 0) ? max($estimate, min($estimate * WS_KEEPER_RUN_TIMES, (int) $most)) : (int) $most;
}

/**
 * How far a run may go and what it spent so far, read anew.
 *
 * @param array $job       ws_assist_jobs
 * @param array $allowance ws_keeper_allowance()
 * @return int[] its ceiling and its tokens
 */
function ws_keeper_run_spent($job, $allowance)
{
    return array(ws_keeper_run_ceiling((int) (json_decode((string) $job['config'], true)['token_budget'] ?? 0), $allowance['run_tokens']),
        ws_ai_tokens_ready() ? (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests
            WHERE assist_job_id = '" . (int) $job['id'] . "' AND requested_by = '" . PG_SITE_KEEPER_ID . "'") : 0);
}

/**
 * The tokens a run may still spend before ws_keeper_job_stop() cuts it.
 *
 * @param array $job ws_assist_jobs
 * @param int   $now
 * @return int
 */
function ws_keeper_run_left($job, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    $allowance = ws_keeper_allowance(ws_site_keeper(), $now);
    list($ceiling, $spent) = ws_keeper_run_spent($job, $allowance);

    return ws_keeper_asked_by($job) ? $ceiling - $spent : min($ceiling - $spent, (int) $allowance['left']);
}

/**
 * Asked before each turn, each tool call and each write of a job: why the
 * Site keeper's run stops here, '' while it goes on and for any other job.
 * Everything is read anew. The first stop is written in the job's log with
 * where the run stood. The box's budget is the duty's estimate
 * (ws_site_keeper_duty_graph()).
 *
 * @param array    $job     ws_assist_jobs
 * @param int|null $changes proposed so far, null to count those that are written
 * @param int      $now
 * @param bool     $log     false for a rehearsed call, which writes nothing
 * @return string paused | duty_held | model | time | ceiling | share | ''
 */
function ws_keeper_job_stop($job, $changes, $now, $log = true)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return '';
    }

    $keeper = ws_site_keeper();
    $values = array();
    $box = (string) ($job['node_id'] ?? '');
    $outside = ws_keeper_agent_is($job['assistant'] ?? '');

    if ($outside) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
    }

    // A run of an assistant that is the keeper no more hands out nothing: a
    // site has one keeper.
    if (!ws_site_keeper_acts($keeper) || ((string) $keeper['assistant'] !== (string) ($job['assistant'] ?? '')) || ($outside && !ws_keeper_outside_may((string) $job['assistant']))) {
        $values = array('why' => 'paused');
    } elseif (isset(ws_keeper_stops($keeper['id'])['stops']['paused'][(strncmp($box, 'd_', 2) === 0) ? (string) substr($box, 2) : $box])) {
        $values = array('why' => 'duty_held');
    } elseif (ws_keeper_model_stopped((string) $keeper['assistant'], $now) !== '') {
        $values = array('why' => 'model');
    } elseif ($outside) {
        // Its tokens were counted by the estimate as the run began: its time
        // and what it opens and calls cut it here.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
        $values = ws_keeper_run_late($job, $now) ? array('why' => 'time') : ws_keeper_context_full($job);
    } else {
        $allowance = ws_keeper_allowance($keeper, $now);
        list($ceiling, $spent) = ws_keeper_run_spent($job, $allowance);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
        $full = ($spent >= $ceiling) ? array() : ws_keeper_context_full($job);

        if ($spent >= $ceiling) {
            $values = array('why' => 'ceiling', 'ceiling' => $ceiling, 'spent' => $spent);
        } elseif ($full) {
            $values = $full;
        } elseif ($allowance['spent']) {
            // A run a person asked for stands on them, not on the share.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
            $values = ws_keeper_asked_by($job) ? array() : array('why' => 'share');
        }
    }

    if ($values && $log && !isset(ws_keeper_job_cut($job['id'])['looked']) && !ws_keeper_ended_first($job, $values)) {
        ws_assist_log((int) $job['id'], 'stopped', $values + ws_keeper_stood($job, $changes));
    }

    return (string) ($values['why'] ?? '');
}

/**
 * Did the run give its answer before its tokens, or the day's, were found
 * used up? It came to its own end then and is no run that was cut: what the
 * stop holds (ws_keeper_stop_holds()) still waits for a person, and the next
 * one begins anew.
 *
 * @param array $job    ws_assist_jobs
 * @param array $values why it stops (ws_keeper_job_stop())
 * @return bool
 */
function ws_keeper_ended_first($job, $values)
{
    if (!in_array((string) $values['why'], array('ceiling', 'share'), true) || isset($values['of']) || ((string) ($job['mode'] ?? '') === 'list')) {
        return false;
    }

    foreach ((array) db_items("SELECT assist_job_id, note_text, status FROM ws_ai_requests
        WHERE assist_job_id = '" . (int) $job['id'] . "' AND message_id = 0 ORDER BY id DESC") as $row) {
        if (!ws_assist_second_is($row)) {
            return ((string) $row['status'] === 'answered');
        }
    }

    return false;
}

/**
 * The line of a job's log that says why it was cut, read anew: the first of
 * the keeper's own stops, else the last one.
 *
 * @param int $job_id
 * @return array its values, empty for a job that was not cut
 */
function ws_keeper_job_cut($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

    return ws_keeper_cut_of(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'")));
}

/**
 * Where a run stood when it was cut, for its log and the next wake: how many
 * records it opened and changes it proposed, and the last record it opened.
 *
 * @param array    $job     ws_assist_jobs
 * @param int|null $changes proposed so far, null to count those that are written
 * @return array looked, changes, at (type:id, '' for none), title
 */
function ws_keeper_stood($job, $changes)
{
    $items = "FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "'";
    $last = db_item("SELECT record_type, record_id, title " . $items . " ORDER BY position DESC, id DESC LIMIT 1");

    return array(
        'looked'  => (int) db_value("SELECT COUNT(*) " . $items),
        'changes' => ($changes !== null) ? (int) $changes : (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "'"),
        'at'      => is_array($last) ? $last['record_type'] . ':' . (int) $last['record_id'] : '',
        'title'   => is_array($last) ? mb_substr((string) $last['title'], 0, 160) : '',
    );
}

/**
 * What a cut run writes where it ends: why, with the figures of its own
 * ceiling, and where it stood. Pure but for lang().
 *
 * @param array $cut ws_keeper_job_cut()
 * @return string
 */
function ws_keeper_cut_said($cut)
{
    $figure = function ($name) use ($cut) {
        return pg_format_number((int) ($cut[$name] ?? 0), 0);
    };
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_step_room.php');
    $of = (string) ($cut['of'] ?? '');
    $why = ws_keeper_step_said($cut) ?: ((($cut['why'] ?? '') === 'ceiling') ? (($of === 'records') ? lang(array('string' => 'It stopped at its ceiling of {var:1} opened records.', 'vars' => $figure('ceiling')))
        : (($of === 'calls') ? lang(array('string' => 'It stopped at its ceiling of {var:1} tool calls.', 'vars' => $figure('ceiling')))
        : lang(array('string' => 'It stopped at its ceiling of {var:1} tokens; it had spent {var:2}.', 'vars' => array($figure('ceiling'), $figure('spent'))))))
        : (((($cut['why'] ?? '') === 'steps') && isset($cut['ceiling'])) ? lang(array('string' => 'It stopped at its ceiling of {var:1} turns.', 'vars' => $figure('ceiling')))
        : ws_assist_card_stop_reason(array(array('kind' => 'stopped', 'values' => $cut)))));

    return $why . ' ' . (((int) ($cut['looked'] ?? 0) < 1) ? lang('It had opened no record yet.')
        : lang(array('string' => 'Records it had opened: {var:1}, the last one “{var:2}”. Changes it proposed: {var:3}.', 'vars' => array($figure('looked'), (string) $cut['title'], $figure('changes')))));
}

// ----------------------------------------------------------------------------
// Failed runs
// ----------------------------------------------------------------------------

/**
 * The marks after a run ended: a failure more, or none any more once one
 * went well; the third in a row pauses the duty. Pure.
 *
 * @param array  $stops failed (key => count), paused (key => since)
 * @param string $key
 * @param bool   $failed
 * @param int    $now
 * @return array the same
 */
function ws_keeper_stops_after($stops, $key, $failed, $now)
{
    $count = $failed ? (int) ($stops['failed'][$key] ?? 0) + 1 : 0;
    unset($stops['failed'][$key]);

    if ($count >= WS_KEEPER_FAILED_RUNS) {
        $stops['paused'] += array($key => (int) $now);
    } elseif ($count > 0) {
        $stops['failed'][$key] = $count;
    }

    return $stops;
}

/**
 * The marks of a keeper's duties, read anew, with the text they stand in.
 *
 * @param int $keeper_id another keeper's marks count as none
 * @return array text, stops (failed: key => runs, paused: key => since,
 *               by: key => who paused it, undone: key => the publication
 *               taken back that did, neither for its failures)
 */
function ws_keeper_stops($keeper_id)
{
    $text = ws_keeper_text_now(WS_KEEPER_STOPS_ROW);
    $kept = json_decode($text, true);
    $mine = is_array($kept) && ((int) ($kept['keeper'] ?? 0) === (int) $keeper_id);
    $stops = array();

    foreach (array('failed', 'paused', 'by', 'undone') as $name) {
        $stops[$name] = ($mine && is_array($kept[$name] ?? null)) ? array_map('intval', $kept[$name]) : array();
    }

    return array('text' => $text, 'stops' => $stops);
}

/**
 * Changes the marks: of two that write at the same moment the second reads
 * them again, so no failure is lost.
 *
 * @param int      $keeper_id
 * @param callable $change stops => stops
 * @return array|null before and after; null when they could not be written
 */
function ws_keeper_stops_change($keeper_id, $change)
{
    for ($try = 0; $try < 5; $try++) {
        $was = ws_keeper_stops($keeper_id);
        $next = $change($was['stops']);

        if (($next === $was['stops']) || pg_config_text_claim(WS_KEEPER_STOPS_ROW, $was['text'], (string) json_encode(array('keeper' => (int) $keeper_id) + $next))) {
            return array('before' => $was['stops'], 'after' => $next);
        }
    }

    return null;
}

/**
 * Whether a run that ended counts as a failure of its duty: one that failed
 * or was cut by its own ceiling does; one the day, the allowance or a pause
 * cut is a wait and changes no count, and so is one that left its box while
 * the job before still held it. Pure.
 *
 * @param string $state done | failed
 * @param string $why   why its job was cut, '' for one that was not
 * @param int    $job_id its job, 0 for none
 * @param bool   $outside done by an application agent, whose time counts: one that
 *                        never comes would go unseen
 * @return bool|null null for a wait
 */
function ws_keeper_run_failed($state, $why, $job_id, $outside = false)
{
    if (in_array((string) $why, array('share', 'tokens', 'paused', 'duty_held', 'person', 'model'), true) || (((int) $job_id <= 0) && ((string) $state !== 'failed'))) {
        return null;
    }

    return ((string) $state === 'failed') || ($outside && ((string) $why === 'time')) || (in_array((string) $why, array('ceiling', 'steps'), true) && ws_keeper_cut_failed($job_id));
}

/**
 * Whether a run cut by its own ceiling, of tokens, records, tool calls or turns,
 * counts as a failure of its duty: only when it did not move on.
 *
 * @param int $job_id its job
 * @return bool
 */
function ws_keeper_cut_failed($job_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    $job = ws_assist_job((int) $job_id);

    return $job && !ws_keeper_moved_on($job);
}

/**
 * A run of a duty ended (ws_flow_run_end()): the third failed one in a row
 * pauses that duty alone, and those who answer for the keeper hear of it. A
 * run for a person's order, or for a wake such a run set, says nothing of
 * the duty's own work: it neither adds to the row nor ends it.
 *
 * @param array  $run   ws_flow_runs
 * @param string $state done | failed
 * @param int    $now
 */
function ws_keeper_run_ended($run, $state, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $keeper = ws_site_keeper();
    $key = ws_site_keeper_duty_of(ws_flow_run_graph($run));
    $job_id = (int) db_value("SELECT id FROM ws_assist_jobs WHERE run_id = '" . (int) $run['id'] . "' ORDER BY id DESC LIMIT 1");
    $why = (string) (ws_keeper_job_cut($job_id)['why'] ?? '');
    $failed = ws_keeper_run_failed($state, $why, $job_id, ws_keeper_agent_is(ws_assist_job($job_id)['assistant'] ?? ''));

    // Refused by the site again and again: as good as failed.
    if ($failed === false) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_proof.php');
        $failed = ws_keeper_refused_many($job_id);
    }

    // A service that does not answer is no failure of the duty.
    if ($keeper && ($failed !== null) && ws_site_keeper_acts($keeper)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silent.php');
        $failed = ws_keeper_silent_run($keeper, $job_id, $now) ? null : $failed;
    }

    // Nor does a run count that a pause ended before it had a job.
    if (($key === '') || ($failed === null) || !$keeper || ($failed && !ws_site_keeper_acts($keeper))) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    $ordered = ws_keeper_for_order((int) $run['id']);

    $marks = ws_keeper_stops_change($keeper['id'], function ($stops) use ($key, $failed, $ordered, $now) {
        return $ordered ? $stops : ws_keeper_stops_after($stops, $key, $failed, $now);
    });

    if (!$marks || isset($marks['before']['paused'][$key]) || !isset($marks['after']['paused'][$key])) {
        // The third one in a row is told with the pause below.
        if ($failed && $marks && !isset($marks['after']['paused'][$key])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_tell.php');
            ws_keeper_failure_told($key, $job_id, in_array($why, array('ceiling', 'steps'), true), $now);
        }

        return;
    }

    $flow = ws_flow((int) $run['flow_id']);

    if ($flow) {
        ws_flow_pause_write($flow, PG_SITE_KEEPER_ID);
        ws_flow_start_missed($flow, null, lang(array('string' => 'The Site keeper\'s duty “{var:1}” failed {var:2} times in a row and is paused. The other duties go on.', 'vars' => array($flow['name'], WS_KEEPER_FAILED_RUNS))));
    }

    ws_keeper_stop_tell($keeper, 'duty_paused', $key, $key, $now);
}

/**
 * What paused a duty. Pure.
 *
 * @param array  $stops ws_keeper_stops()['stops']
 * @param string $key
 * @return string '' | person | undone | failed
 */
function ws_keeper_paused_by($stops, $key)
{
    if (!isset($stops['paused'][$key])) {
        return '';
    }

    return isset($stops['by'][$key]) ? 'person' : (isset($stops['undone'][$key]) ? 'undone' : 'failed');
}

/** What paused a duty, in words. Pure but for lang(). */
function ws_keeper_paused_said($by)
{
    $said = array(
        ''       => '',
        'person' => lang('A person paused this duty.'),
        'undone' => lang('What this duty published was taken back, so it is paused until you let it go on.'),
    );

    return $said[(string) $by] ?? lang('This duty failed several times in a row and is paused.');
}

/**
 * A person pauses one duty: it starts no more, and a run at work stops before
 * its next step (ws_keeper_job_stop()). The others go on.
 *
 * @param array|null $viewer
 * @param string     $key
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_duty_pause($viewer, $key, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $keeper = ws_site_keeper();
    $marks = ($keeper && $keeper['living'] && ws_keeper_plan_duty(ws_keeper_permission($keeper)['allowed'], (string) $key))
        ? ws_keeper_stops_change($keeper['id'], function ($stops) use ($key, $viewer, $now) {
            if (!isset($stops['paused'][$key])) {
                $stops['paused'][$key] = (int) $now;
                $stops['by'][$key] = (int) $viewer['id'];
            }

            return $stops;
        }) : null;

    if (!$marks || isset($marks['before']['paused'][$key])) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    ws_site_keeper_duties_sync($now);

    return array('ok' => true, 'error' => '');
}

/**
 * Lets a duty that a person paused, or that was paused for its failures, go on.
 *
 * @param array|null $viewer
 * @param string     $key
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_duty_resume($viewer, $key, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();
    $marks = $keeper ? ws_keeper_stops_change($keeper['id'], function ($stops) use ($key) {
        unset($stops['paused'][$key], $stops['failed'][$key], $stops['by'][$key], $stops['undone'][$key]);

        return $stops;
    }) : null;

    if (!$marks || !isset($marks['before']['paused'][$key])) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
    $error = (string) (ws_site_keeper_duties_sync($now)['duties'][$key] ?? '');

    return array('ok' => ($error === ''), 'error' => $error);
}
