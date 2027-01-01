<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what "Apply none" of a flow box "Complete with an assistant"
 * (assist_deciders.php) holds, and how a stopped job's proposals end. "Apply
 * none" counts for the whole job: approved changes wait while the job has an
 * open question or the assistant is at work on it, and are written once
 * neither is so, with no further press; after a refusal nothing the job still
 * brings can be applied. The proposals of a job whose run was stopped are
 * closed when their decision time ends, by the Workspace's scheduled job, as
 * the box that looked at the time ended with the run. Loaded by its callers.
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
 * What an open job still has in hand that may bring another proposal, read
 * as it is now. A stopped or ended job takes no answer, so it has nothing.
 *
 * @param array $job ws_assist_jobs row
 * @return string request (the assistant is at work) | question | ''
 */
function ws_assist_decide_in_hand($job)
{
    $status = (string) db_value("SELECT status FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'");

    if (!in_array($status, array('running', 'waiting'), true)) {
        return '';
    }

    if (($status === 'running') || ((int) db_value("SELECT COUNT(*) FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND status IN ('queued', 'sent', 'running')") > 0)) {
        return 'request';
    }

    return ((int) db_value("SELECT COUNT(*) FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND status = 'question'") > 0) ? 'question' : '';
}

/**
 * Whether every one of these proposals has the approvals it needs. Pure.
 *
 * @param array $lines   ws_assist_log_lines()
 * @param int[] $pending ws_assist_decide_pending()
 * @param int   $need    ws_assist_approvals_need()
 * @return bool false when there is none
 */
function ws_assist_decide_ready($lines, $pending, $need)
{
    foreach ((array) $pending as $id) {
        if (count(ws_assist_approvals_of($lines, $id)) < max(1, (int) $need)) {
            return false;
        }
    }

    return !empty($pending);
}

/**
 * What the approved proposals of a job wait for where no other person is
 * missing: with "Apply none", the job's own question or work, or nothing any
 * more once the run was stopped.
 *
 * @param array      $job     ws_assist_jobs row
 * @param int[]|null $pending ws_assist_decide_pending() when the caller has it
 * @return string question | request | stopped | '' (people, or nothing)
 */
function ws_assist_decide_waits($job, $pending = null)
{
    $settings = ws_assist_job_settings($job);

    if (((string) ($settings['partial'] ?? 'go') !== 'none') || !ws_assist_decide_ready(ws_assist_log_lines((string) $job['log']),
        ($pending === null) ? ws_assist_decide_pending($job) : $pending, ws_assist_approvals_need($settings['deciders']))) {
        return '';
    }

    return ((string) $job['status'] === 'stopped') ? 'stopped' : ws_assist_decide_in_hand($job);
}

/**
 * ws_assist_decide_waits() in the words of a proposal's row and of the bell.
 * Pure but for lang().
 *
 * @param string $waits
 * @return string '' for none
 */
function ws_assist_decide_waits_label($waits)
{
    switch ($waits) {
        case 'question':
            return lang('Approved, waits for the job\'s open question');

        case 'request':
            return lang('Approved, waits for the assistant to finish');

        case 'stopped':
            return lang('Approved, but not applied: the run was stopped');
    }

    return '';
}

/**
 * What a press that only counted says: how many were approved and what they
 * wait for. Pure but for lang().
 *
 * @param int    $count
 * @param string $waits ws_assist_decide_waits()
 * @return string
 */
function ws_assist_decide_waiting_said($count, $waits = '')
{
    if ($waits === 'question') {
        return lang(array('string' => '{var:1} approved, waiting for the job\'s open question.', 'vars' => (int) $count));
    }

    if ($waits === 'request') {
        return lang(array('string' => '{var:1} approved, waiting for the assistant to finish.', 'vars' => (int) $count));
    }

    return lang(array('string' => '{var:1} approved, waiting for the other deciders.', 'vars' => (int) $count));
}

/**
 * "Apply none" of a job somebody refused a proposal of: what it brought after
 * that is set aside, as the others were with the refusal.
 *
 * @param array $job ws_assist_jobs row, read now
 * @return int how many
 */
function ws_assist_decide_refused_aside($job)
{
    if ((string) ws_assist_job_settings($job)['partial'] !== 'none') {
        return 0;
    }

    $refused = array_filter(ws_assist_log_lines((string) $job['log']), function ($line) {
        return (string) $line['kind'] === 'declined';
    });
    $pending = $refused ? ws_assist_decide_pending($job) : array();

    if (!$pending) {
        return 0;
    }

    $aside = ws_assist_decide_set_aside($job, $pending, (int) (end($refused)['values']['by'] ?? 0), lang('Set aside: another proposal of the job was refused.'));
    ws_message_touch((int) $job['message_id']);

    return $aside;
}

/**
 * Writes what "Apply none" held, once a waiting job has nothing in hand any
 * more and every proposal has its approvals, in the name of who gave the last
 * one. Past the decision time nothing is written here: its end decides
 * (ws_assist_decide_close()).
 *
 * @param int $job_id
 * @return bool whether something was to be written
 */
function ws_assist_decide_release($job_id)
{
    // Read after the job began to wait: an approval counted before that
    // moment is in its log, and one after it finds the job waiting.
    $job = ws_assist_job($job_id);

    if (!$job || ws_assist_decide_written() || ((string) $job['status'] !== 'waiting') || ((int) $job['decide_until'] <= time())) {
        return false;
    }

    $settings = ws_assist_job_settings($job);
    $lines = ws_assist_log_lines((string) $job['log']);
    $pending = ((string) $settings['partial'] === 'none') ? ws_assist_decide_pending($job) : array();

    if (!ws_assist_decide_ready($lines, $pending, ws_assist_approvals_need($settings['deciders'])) || (ws_assist_decide_in_hand($job) !== '')) {
        return false;
    }

    $by = 0;

    foreach ($lines as $line) {
        if (((string) $line['kind'] === 'approved') && in_array((int) ($line['values']['change'] ?? 0), $pending, true)) {
            $by = (int) ($line['values']['by'] ?? 0);
        }
    }

    ws_assist_decide_apply($job, $pending, false, $by);

    return true;
}

/**
 * When the proposals of a stopped job close: at the decision time it had, or,
 * stopped before it began to wait, the box's hours after the stop. Pure.
 *
 * @param array $job ws_assist_jobs (decide_until, finished_at, config)
 * @return int
 */
function ws_assist_stopped_until($job)
{
    if ((int) $job['decide_until'] > 0) {
        return (int) $job['decide_until'];
    }

    $config = json_decode((string) ($job['config'] ?? ''), true);

    return (int) $job['finished_at'] + (int) ($config['closes_in'] ?? WS_ASSIST_CLOSES_DEFAULT) * 3600;
}

/**
 * Closes the proposals of stopped jobs whose decision time has ended: always
 * Close, whatever the box says, as somebody stopped the run on purpose
 * (ws_assist_decide_close()). Run by the Workspace's scheduled job.
 *
 * @param int $now
 * @param int $limit jobs closed in one run
 * @return int how many jobs
 */
function ws_assist_stopped_close($now, $limit = 50)
{
    if (!ws_assist_ready()) {
        return 0;
    }

    $pages = pg_schema_has('design_proposals', 'request_id')
        ? " OR EXISTS (SELECT 1 FROM ws_ai_requests r JOIN design_proposals p ON p.request_id = r.id WHERE r.assist_job_id = j.id AND p.status = 'pending')" : '';
    $closed = 0;

    foreach ((array) db_items("SELECT j.id, j.decide_until, j.finished_at, IF(j.decide_until > 0, '', j.config) AS config FROM ws_assist_jobs j
        WHERE j.status = 'stopped' AND j.trial = 0 AND j.decide_until <= '" . (int) $now . "'
        AND (EXISTS (SELECT 1 FROM ws_ai_changes c WHERE c.assist_job_id = j.id AND c.status = 'pending')" . $pages . ")
        ORDER BY j.id") as $row) {
        if ((int) $now < ws_assist_stopped_until($row)) {
            continue;
        }

        ws_assist_decide_close(ws_assist_job((int) $row['id']));

        if (++$closed >= (int) $limit) {
            break;
        }
    }

    return $closed;
}
