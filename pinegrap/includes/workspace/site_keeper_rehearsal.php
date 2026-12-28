<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Rehearse" on a duty of the Site keeper, before it is allowed
 * or after: the duty runs once over the last seven days of the site's records
 * and writes and sends nothing. It is a trial of the box "Complete with an
 * assistant" (assist_trial.php) with the duty's plan at its gate, so it shows
 * what the duty would read and change with exactly these rights.
 *
 * It is no permission. It runs in the name of the person who starts it, never
 * with more than that person holds, and its tokens are that person's: they
 * count neither on the keeper's share nor on the flows'.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

/** Days of the site's records a rehearsal looks back on. */
define('WS_KEEPER_REHEARSAL_DAYS', 7);

/**
 * The duty a job rehearses, null for any other job. Pure.
 *
 * @param array|null $job ws_assist_jobs row
 * @return array|null ws_keeper_duty()
 */
function ws_keeper_rehearsed($job)
{
    if (empty($job['trial']) || (strpos((string) ($job['node_id'] ?? ''), '~k') !== 0)) {
        return null;
    }

    $duty = (json_decode((string) $job['config'], true) ?: array())['rehearses'] ?? null;

    // A rehearsal whose duty cannot be read holds nothing.
    return is_array($duty) ? ws_keeper_duty($duty) : ws_keeper_duty(null);
}

/**
 * The words that go with the duty's own in a rehearsal. Pure.
 *
 * @param string $text the duty's
 * @param int    $now
 * @return string
 */
function ws_keeper_rehearsal_text($text, $now)
{
    return (string) $text . "\n\nThis is a rehearsal. Do the duty once for the last " . WS_KEEPER_REHEARSAL_DAYS . ' days, from ' . date('Y-m-d', (int) $now - WS_KEEPER_REHEARSAL_DAYS * 86400) . ' to '
        . date('Y-m-d', (int) $now) . ': look at the records of these days and propose what you would have changed. Nothing is written.';
}

/**
 * Starts a rehearsal of a duty of the plan that is proposed, or else allowed.
 *
 * @param array|null $viewer
 * @param string     $key the duty's
 * @param int        $now
 * @param int        $channel the one a person chose and has not allowed yet, 0 for the plan's
 * @return array ok, error, job_id
 */
function ws_keeper_rehearse($viewer, $key, $now, $channel = 0)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'job_id' => 0);
    };

    if (!ws_site_keeper_may($viewer)) {
        return $refuse(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $keeper = ws_site_keeper();

    if (!$keeper || !$keeper['living'] || !ws_site_keeper_offered()) {
        return $refuse(lang('The Site keeper is not open on this site yet.'));
    }

    $permission = ws_keeper_permission($keeper);
    $plan = $permission['proposed'] ? $permission['proposed']['plan'] : $permission['allowed'];
    $duty = $plan ? ws_keeper_plan_duty($plan, $key) : null;

    if (!$duty) {
        return $refuse(lang('This duty is no longer there.'));
    }

    if ((int) db_value("SELECT COUNT(*) FROM ws_assist_jobs WHERE trial = 1 AND node_id LIKE '~k%' AND status = 'running' AND started_at > '" . ((int) $now - 3600) . "'") > 0) {
        return $refuse(lang('A rehearsal is under way. Wait until it has ended.'));
    }

    $channel_id = (int) ($channel ?: $plan['report_channel'] ?: ($keeper['report']['channel_id'] ?? 0));
    $why = ws_site_keeper_channel_refusal($viewer, $channel_id);

    if ($why !== '') {
        return $refuse($why);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    $config = ws_step_assist_normalize(array('assistant' => $duty['assistant'], 'instruction' => ws_keeper_rehearsal_text($duty['text'], $now), 'channel_id' => $channel_id, 'notes' => false) + ws_keeper_duty_box($duty));
    $config += array(
        'token_budget' => ws_keeper_run_ceiling($duty['tokens_run'], ws_keeper_allowance($keeper, $now)['run_tokens']),
        'box_title'    => mb_substr(ws_site_keeper_duty_name($duty), 0, 160),
        'rehearses'    => $duty,
    );

    db_q("INSERT INTO ws_assist_jobs (flow_id, run_id, step_id, node_id, channel_id, actor_id, assistant, mode, status, trial, config, log, created_at, started_at, updated_at)
        VALUES (0, 0, 0, '~k', ?, ?, ?, 'single', 'running', 1, ?, '', ?, ?, ?)",
        array($channel_id, (int) $viewer['id'], (string) $config['assistant'], (string) json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $now, (int) $now, (int) $now));
    $job_id = (int) mysqli_insert_id(db::$con);

    if ($job_id <= 0) {
        return $refuse(lang('The job could not be started.'));
    }

    db("UPDATE ws_assist_jobs SET node_id = '~k" . $job_id . "' WHERE id = '" . $job_id . "'");
    ws_assist_log($job_id, 'started', array('assistant' => $config['assistant'], 'mode' => 'single', 'preset' => 'custom'));

    if (ws_assist_request_add(ws_assist_job($job_id), $config) <= 0) {
        db_q("UPDATE ws_assist_jobs SET status = 'failed', outcome = 'failed', error = ?, finished_at = ? WHERE id = ?", array(lang('The job could not be started.'), (int) $now, $job_id));

        return $refuse(lang('The job could not be started.'));
    }

    ws_assist_job_go($job_id, false);

    return array('ok' => true, 'error' => '', 'job_id' => $job_id);
}

/**
 * What a rehearsal found, for the duty's card: only for who started it.
 *
 * @param array $viewer
 * @param int   $job_id
 * @return array|null ended (bool), failed (bool), error, summary, read (type,
 *                    id, title), changes (type, action, id, fields), mails
 *                    (how many of them write to a customer), not_done (the
 *                    names of rights it lacked), tokens, month (tokens a
 *                    month with this figure)
 */
function ws_keeper_rehearsal($viewer, $job_id)
{
    $job = ws_assist_job((int) $job_id);
    $duty = ws_keeper_rehearsed($job);

    if (!$duty || !ws_site_keeper_may($viewer) || ((int) $job['actor_id'] !== (int) $viewer['id'])) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    $changes = array();
    $lacked = array();

    foreach ((array) db_items("SELECT record_type, action, record_id, fields FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' ORDER BY id") as $row) {
        $changes[] = array('type' => $row['record_type'], 'action' => $row['action'], 'id' => (int) $row['record_id'], 'fields' => (array) json_decode((string) $row['fields'], true));
    }

    foreach (ws_assist_log_lines((string) $job['log']) as $line) {
        if ($line['kind'] === 'not_done') {
            $lacked = array_merge($lacked, (array) ($line['values']['names'] ?? array()));
        }
    }

    $tokens = (int) db_value("SELECT COALESCE(SUM(tokens_in + tokens_out), 0) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "'");

    return array(
        'ended'    => ((int) $job['finished_at'] > 0),
        'failed'   => ((string) $job['outcome'] === 'failed'),
        'error'    => (string) $job['error'],
        'summary'  => (string) $job['summary'],
        'read'     => array_map(function ($item) {
            return array('type' => $item['record_type'], 'id' => (int) $item['record_id'], 'title' => $item['title']);
        }, (array) db_items("SELECT record_type, record_id, title FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' ORDER BY position LIMIT 200")),
        'changes'  => $changes,
        'mails'    => count(array_filter(array_column($changes, 'action'), 'ws_keeper_mails_customer')),
        'not_done' => array_values(array_unique($lacked)),
        'tokens'   => $tokens,
        'month'    => (int) ceil(ws_keeper_runs_month($duty) * $tokens),
    );
}
