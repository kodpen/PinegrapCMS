<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper while its assistant's service does not answer:
 * a run that ended for that is no failure of its duty, so no duty is paused
 * for an outage, and each goes on at its next wake. After a day without an
 * answered run those who answer for the keeper get one mail.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');

/** The row of config_text: keeper, since (the first unanswered run), told. */
define('WS_KEEPER_SILENT_ROW', 'ws_site_keeper_silent');

/** How long no run was answered before the mail goes out, in seconds. */
define('WS_KEEPER_SILENT_TELL', 86400);

/** How often a run nobody answered is tried again the same day, and after how many minutes. */
define('WS_KEEPER_SILENT_TRIES', 3);
define('WS_KEEPER_SILENT_AFTER', 60);

/**
 * The status a service answered a failed call with, by the sentence kept
 * with the hold: an answer of the request, the key or the model (4xx but a
 * timeout) is no silence. Pure.
 *
 * @param string $error
 * @return bool
 */
function ws_keeper_service_answered($error)
{
    return preg_match('/\bHTTP (4\d\d)\b/', (string) $error, $match) && ($match[1] !== '408');
}

/**
 * Did a run end because the assistant's service did not answer? It failed
 * with its tries used up, or its time ran out while the service was held back
 * after a failed call; a call that is answered ends the hold. A run cut by its
 * time is left unfinished rather than failed: it was not answered when it cost
 * no token.
 *
 * @param array $job ws_assist_jobs
 * @return bool
 */
function ws_keeper_unanswered($job)
{
    $outcome = (string) ($job['outcome'] ?? '');

    if (($outcome !== 'failed') && (($outcome !== 'partial') || ((int) $job['tokens_in'] + (int) $job['tokens_out'] > 0))) {
        return false;
    }

    if (in_array((string) (json_decode((string) ($job['config'] ?? ''), true)['failed_by'] ?? ''), array('provider', 'server'), true)) {
        return true;
    }

    $assistant = (string) ($job['assistant'] ?? '');

    if ($assistant === 'ai') {
        $config = ws_ai_config(true);

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');

        return (ws_keeper_failed_until($config['hold_until'] ?? 0) > 0) && !ws_keeper_service_answered($config['error'] ?? '');
    }

    $model = ws_model_agent_id_of($assistant);
    $error = $model ? db_value("SELECT door_error FROM ws_agents WHERE id = '" . $model . "' AND door_failures > 0") : null;

    return is_string($error) && !ws_keeper_service_answered($error);
}

/**
 * Did the server end the work inside each call of the assistant? A call is
 * counted before it is made and a failed one leaves its hold, so a call that
 * was counted and left none never came back: the web server or PHP stopped
 * the process. The last call decides: a hold from before it is an earlier
 * call's. (from ws_assist_request_failed())
 *
 * @param array  $row    ws_ai_requests
 * @param array  $job    ws_assist_jobs, with the tokens of this request
 * @param string $reason the sentence the request failed with
 * @param bool   $late   the run's time ran out
 * @return bool
 */
function ws_keeper_server_cut($row, $job, $reason, $late)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0) || ((int) ($row['ai_attempts'] ?? 0) < 1)) {
        return false;
    }

    $model = ws_model_agent_id_of((string) $row['agent']);
    $agent = $model ? db_item("SELECT name, door_failures, door_last_knock FROM ws_agents WHERE id = '" . $model . "'") : null;

    if ($model ? !$agent : ((string) $row['agent'] !== 'ai')) {
        return false;
    }

    // Pinegrap AI's hold is kept by its end, always after the call that set
    // it; a model assistant's by the moment its call failed.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');
    $held = $model ? 0 : ws_keeper_failed_until(ws_ai_config(true)['hold_until'] ?? 0);
    $sent = (int) ($row['sent_at'] ?? 0);

    if ($model ? (((int) $agent['door_failures'] > 0) && ((int) $agent['door_last_knock'] >= $sent)) : ($held > $sent)) {
        return false;
    }

    // A run that was still researching says so before the sentence (ws_keeper_research_failed()).
    $silent = array_filter(array(ws_ai_loop_sentence('unreachable'), lang(array('string' => '{var:1} did not answer in time.', 'vars' => $agent ? (string) $agent['name'] : 'Pinegrap AI')), lang('Pinegrap AI did not answer in time.')), function ($sentence) use ($reason) {
        return substr((string) $reason, -strlen($sentence)) === $sentence;
    });

    return (bool) $silent
        || ($late && ((int) $job['tokens_in'] + (int) $job['tokens_out'] === 0));
}

/**
 * A run of a duty the assistant did not answer is tried again an hour later,
 * the same day, unless the duty's next wake comes first: a duty with one wake
 * a day does not lose its day to an outage. The kind of the failure is kept
 * with the job, so that the run and the summary name it.
 *
 * @param array  $job  ws_assist_jobs, ended
 * @param array  $step its waiting box
 * @param string $text how it ended
 * @param array  $data the values it gave
 * @param int    $now
 * @return bool whether the box waits for its next try
 */
function ws_keeper_silent_again($job, $step, $text, $data, $now)
{
    if (!ws_keeper_unanswered($job)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    ws_assist_config_change((int) $job['id'], function ($config) {
        return array('failed_by' => (($config['failed_by'] ?? '') === 'server') ? 'server' : 'provider') + $config;
    });
    $at = (int) $now + WS_KEEPER_SILENT_AFTER * 60;
    $day = function ($time) {
        return (new DateTime('@' . $time))->setTimezone(new DateTimeZone(ws_keeper_zone()))->format('Y-m-d');
    };
    $next = (int) db_value("SELECT MIN(next_run_at) FROM ws_scheduled_actions WHERE flow_id = '" . (int) $job['flow_id'] . "' AND status = 'active' AND next_run_at > 0");

    if (($day($at) !== $day((int) $now)) || ($next && ($next <= $at)) || (ws_flow_again_job($job) !== '')) {
        return false;
    }

    return ws_flow_retry_wait($step, array('config' => array('retry' => WS_KEEPER_SILENT_TRIES, 'retry_after' => WS_KEEPER_SILENT_AFTER)), $text, $data, 'waiting');
}

/**
 * The mark after a run ended, and whether the mail is due. Pure.
 *
 * @param array $mark   since, told; empty while the assistant answers
 * @param bool  $silent the run was not answered
 * @param int   $from   when the run began
 * @param int   $now
 * @return array mark, tell
 */
function ws_keeper_silent_after($mark, $silent, $from, $now)
{
    if (!$silent) {
        return array('mark' => array('since' => 0, 'told' => 0), 'tell' => false);
    }

    $since = (int) ($mark['since'] ?? 0) ?: (int) $from;
    $told = (int) ($mark['told'] ?? 0);

    return array('mark' => array('since' => $since, 'told' => $told), 'tell' => !$told && ((int) $now - $since >= WS_KEEPER_SILENT_TELL));
}

/**
 * A run ended (from ws_keeper_run_ended()): keeps since when no run was
 * answered, and tells it once an outage. A mail that could not go out is
 * tried again at the next run.
 *
 * @param array $keeper ws_site_keeper()
 * @param int   $job_id
 * @param int   $now
 * @return bool whether it ended for want of an answer
 */
function ws_keeper_silent_run($keeper, $job_id, $now)
{
    $job = ws_assist_job((int) $job_id);
    $silent = $job && ws_keeper_unanswered($job);
    $text = ws_keeper_text_now(WS_KEEPER_SILENT_ROW);
    $kept = json_decode($text, true);
    $mark = (is_array($kept) && ((int) ($kept['keeper'] ?? 0) === (int) $keeper['id'])) ? $kept : array();

    if (!$silent && empty($mark['since'])) {
        return false;
    }

    $next = ws_keeper_silent_after($mark, $silent, (int) ($job['started_at'] ?? 0) ?: (int) $now, $now);

    if ($next['tell']) {
        $server = (json_decode((string) $job['config'], true)['failed_by'] ?? '') === 'server';
        $told = ws_keeper_stop_tell($keeper, $server ? 'server_cut' : 'assistant_silent', (string) $next['mark']['since'], '', $now);
        $next['mark']['told'] = ($told['sent'] || ($told['why'] === 'told')) ? 1 : 0;
    }

    pg_config_text_claim(WS_KEEPER_SILENT_ROW, $text, (string) json_encode(array('keeper' => (int) $keeper['id']) + $next['mark']));

    return $silent;
}
