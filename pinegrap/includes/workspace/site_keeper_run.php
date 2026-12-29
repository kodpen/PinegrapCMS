<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's run and its marks. A job of the keeper keeps
 * which duty it does, the revision of the permission it began under and what
 * woke it (`keeper_run` of its config). Whatever it writes on the site is
 * written in that run's name: the lines of the audit trail and of the
 * activity log say "Site keeper, run 12, permission 3", and a change it
 * applied keeps the same in its snapshot. Nobody is asked anything while it
 * runs, and proposals left for a person never hold the duty's next run.
 *
 * A caller loads this file itself, after bootstrap.php.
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

/**
 * What a job of the keeper keeps of its run as it begins; nothing for a job
 * of anybody else.
 *
 * @param array      $run     ws_flow_runs row
 * @param array      $actor   the run's actor
 * @param string     $node_id the box, which names the duty
 * @param array|null $keeper  ws_site_keeper()
 * @return array keeper_run (duty, rev, wake, words, and in_list for a single wake that goes on with the duty's list), or none
 */
function ws_keeper_run_config($run, $actor, $node_id, $keeper)
{
    if (!pg_user_id_is_keeper($actor['id'] ?? 0)) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

    $words = ws_keeper_words_mark(ws_keeper_job_duty(array('actor_id' => $actor['id'], 'node_id' => (string) $node_id)));

    return array('keeper_run' => array(
        'duty' => (string) $node_id,
        'rev'  => ws_keeper_permission($keeper)['rev'],
        'wake' => mb_substr((string) ($run['start_key'] ?? ''), 0, 100),
    ) + array_filter(array('words' => $words)) + (ws_keeper_wake_in_list($run, $node_id, $words) ? array('in_list' => true) : array()));
}

/**
 * The mark of a duty's words, by which a run's list is known as that of the
 * words that stand now. Pure.
 *
 * @param array|null $duty ws_keeper_job_duty()
 * @return string '' for no duty
 */
function ws_keeper_words_mark($duty)
{
    return $duty ? md5(trim((string) ($duty['text'] ?? ''))) : '';
}

/**
 * Was a run told these words of its duty? One without a mark of them counts
 * as told. Pure.
 *
 * @param array  $job  ws_assist_jobs: config
 * @param string $mark ws_keeper_words_mark()
 * @return bool
 */
function ws_keeper_same_words($job, $mark)
{
    $told = (string) (json_decode((string) ($job['config'] ?? ''), true)['keeper_run']['words'] ?? '');

    return ($told === '') || ((string) $mark === '') || ($told === (string) $mark);
}

/**
 * Whether a duty may propose or make any change at all: one that only looks
 * needs none of the site's changes of the day. Pure.
 *
 * @param array $duty ws_keeper_plan_duty()
 * @return bool
 */
function ws_keeper_duty_changes($duty)
{
    return !empty($duty['tier3']) || (bool) array_intersect(array('propose', 'apply'), (array) ($duty['areas'] ?? array()));
}

/**
 * Whether a job of the keeper may still propose a change: its box's "Most
 * changes" and the site's "Changes a day" both leave one. True for a duty
 * that changes nothing.
 *
 * @param array      $job      ws_assist_jobs row
 * @param array|null $duty     ws_keeper_job_duty()
 * @param int|null   $proposed 0 asks for a new run of the same box, null counts the job's own
 * @return bool
 */
function ws_keeper_changes_left($job, $duty, $proposed = null)
{
    if (!$duty || !ws_keeper_duty_changes($duty)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site.php');
    $most = json_decode((string) ($job['config'] ?? ''), true)['changes_max'] ?? WS_ASSIST_CHANGES_DEFAULT;
    $proposed = ($proposed === null) ? ws_assist_proposed_count((int) $job['id']) : (int) $proposed;

    return ws_assist_changes_cap((int) $most, $proposed) > $proposed;
}

/**
 * The mark of what a job writes now: its run, the job, the duty and the
 * revision of the permission that stands at this moment. Pure.
 *
 * @param array      $job    ws_assist_jobs row
 * @param array|null $keeper ws_site_keeper()
 * @return array run, job, duty, rev
 */
function ws_keeper_mark_of($job, $keeper)
{
    return array('run' => (int) ($job['run_id'] ?? 0), 'job' => (int) ($job['id'] ?? 0), 'duty' => (string) ($job['node_id'] ?? ''), 'rev' => ws_keeper_permission($keeper)['rev']);
}

/**
 * The name a run writes under, where a person's username stands otherwise.
 * Pure but for lang().
 *
 * @param array $mark ws_keeper_mark_of()
 * @return string
 */
function ws_keeper_run_name($mark)
{
    return lang(array('string' => 'Site keeper, run {var:1}, permission {var:2}', 'vars' => array((int) $mark['run'], (int) $mark['rev'])));
}

/**
 * Does something in the name of the job's run: every line of the audit trail
 * and the activity log meanwhile is the run's, also where a person's request
 * happens to carry the job on. For a job of anybody else it is only done.
 *
 * @param array    $job
 * @param callable $do
 * @return mixed what $do gives
 */
function ws_keeper_as_run($job, $do)
{
    if (!ws_keeper_job_is($job)) {
        return $do();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit.php');
    $was_job = pg_audit_as_job(true);
    $was_name = pg_audit_job_name(ws_keeper_run_name(ws_keeper_mark_of($job, ws_site_keeper())));

    try {
        return $do();
    } finally {
        pg_audit_job_name($was_name);
        pg_audit_as_job($was_job);
    }
}

/**
 * A change's snapshot with the mark of the run that applied it beside what
 * it holds already. Pure.
 *
 * @param string|null $snapshot ws_ai_changes.snapshot
 * @param array       $mark
 * @return string
 */
function ws_keeper_marked_snapshot($snapshot, $mark)
{
    $held = json_decode((string) $snapshot, true);

    return (string) json_encode(array('keeper' => $mark) + (is_array($held) ? $held : array()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

/**
 * The lines of the job's system prompt that speak of asking, as a keeper is
 * told them: nobody is there. Pure.
 *
 * @param string[] $lines
 * @return string[]
 */
function ws_keeper_prompt_lines($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        if (strpos((string) $line, 'ask_question') === false) {
            $out[] = $line;
        } else {
            $out[] = '- Nobody can be asked anything during this job and nobody answers later: decide by the instruction, or leave the record as it is and say in the answer what you left and why. Never write a question to a person or to another assistant into a record.';
        }
    }

    return $out;
}
