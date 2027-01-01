<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Whether what a run of the Site keeper has left covers its next
 * step. Writing and the second check are judged apart: a step begins only
 * where the tokens left cover the dearest step of its own kind in this run,
 * and before a writing step room stays for the check of one article. The first
 * step of a kind has no figure: before the first writing step that room alone
 * is asked for, and the run's ceiling holds the first check
 * (site_keeper_allowance.php).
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

/**
 * Room for both questions of the second check about one article, where the run
 * has no figure of its own. It stays above the most the two were seen to cost:
 * 22,652, before an item listed the old sentences and the old source addresses
 * of an article. Where they cost more, it is raised above that figure.
 */
define('WS_KEEPER_CHECK_ROOM', 24000);

/**
 * Keeps what a writing step of a keeper's run cost, where none before cost more.
 *
 * @param array $row  ws_ai_requests row
 * @param mixed $json the model server's answer
 */
function ws_keeper_step_cost($row, $json)
{
    if (((int) ($row['assist_job_id'] ?? 0) <= 0) || ((int) ($row['message_id'] ?? 0) > 0) || !pg_user_id_is_keeper($row['requested_by'] ?? 0) || ws_assist_second_is($row)) {
        return;
    }

    $spent = ws_ai_usage_tokens($json);
    $spent = $spent['in'] + $spent['out'];

    if ($spent > 0) {
        ws_assist_config_change((int) $row['assist_job_id'], function ($config) use ($spent) {
            $config['step_most'] = max((int) ($config['step_most'] ?? 0), $spent);

            return $config;
        });
    }
}

/**
 * The dearest question of the second check in a run so far.
 *
 * @param int $job_id
 * @return int 0 before the first one
 */
function ws_keeper_check_most($job_id)
{
    $most = 0;

    foreach ((array) db_items("SELECT note_text, tokens_in, tokens_out FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job_id . "' AND message_id = 0
        AND note_text LIKE '" . e(WS_ASSIST_SECOND_MARK) . "%'") as $row) {
        // The second try writes, and the question about one source's news is no check.
        if (ws_assist_second_ids((string) $row['note_text'])) {
            $most = max($most, (int) $row['tokens_in'] + (int) $row['tokens_out']);
        }
    }

    return $most;
}

/**
 * The tokens that stay for the check of one article.
 *
 * @param array      $job  ws_assist_jobs row
 * @param array|null $duty ws_keeper_job_duty()
 * @return int 0 for a duty that puts no new article or page on the site by itself
 */
function ws_keeper_check_room($job, $duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_after_web.php');

    foreach (ws_keeper_after_web_kinds() as $kind) {
        if (($duty['areas'][$kind['area']] ?? '') === 'apply') {
            return (2 * ws_keeper_check_most((int) $job['id'])) ?: WS_KEEPER_CHECK_ROOM;
        }
    }

    return 0;
}

/**
 * Is there too little left for a need, and of what? Pure.
 *
 * @param int      $need
 * @param int      $run what the run has left of its ceiling
 * @param int|null $day what the day has left, null for a run a person asked for
 * @return string ceiling | share | ''
 */
function ws_keeper_room_short($need, $run, $day)
{
    if (((int) $need <= 0) || (min((int) $run, ($day === null) ? (int) $run : (int) $day) >= (int) $need)) {
        return '';
    }

    return (($day !== null) && ((int) $day < (int) $run)) ? 'share' : 'ceiling';
}

/**
 * ws_keeper_room_short() for a run as it stands now.
 *
 * @param array $job  ws_assist_jobs row
 * @param int   $need
 * @param int   $now
 * @return array why, left
 */
function ws_keeper_job_short($job, $need, $now)
{
    if ((int) $need <= 0) {
        return array('why' => '', 'left' => 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    $allowance = ws_keeper_allowance(ws_site_keeper(), $now);
    list($ceiling, $spent) = ws_keeper_run_spent($job, $allowance);
    $day = ws_keeper_asked_by($job) ? null : (int) $allowance['left'];

    return array('why' => ws_keeper_room_short($need, $ceiling - $spent, $day), 'left' => max(0, ($day === null) ? $ceiling - $spent : min($ceiling - $spent, $day)));
}

/**
 * Asked before a turn that writes, after ws_keeper_job_stop(): does the run
 * end here with what it has? The line in its log carries the code of the limit
 * it would have passed, so the next wake and the count of failed runs read it
 * as they read that limit.
 *
 * @param array      $job     ws_assist_jobs row
 * @param int        $changes proposed so far
 * @param array|null $duty    ws_keeper_job_duty()
 * @param int        $now
 * @return string ceiling | share | '' while it goes on, and for any other job
 */
function ws_keeper_write_stop($job, $changes, $duty, $now)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return '';
    }

    $most = (int) (json_decode((string) $job['config'], true)['step_most'] ?? 0);
    $room = ws_keeper_check_room($job, $duty);
    $short = ws_keeper_job_short($job, $most + $room, $now);

    if (($short['why'] !== '') && !isset(ws_keeper_job_cut($job['id'])['looked'])) {
        ws_assist_log((int) $job['id'], 'stopped', array('why' => $short['why'], 'rest' => $short['left'], 'step' => $most, 'room' => $room) + ws_keeper_stood($job, $changes));
    }

    return $short['why'];
}

/**
 * Does what is left not cover one more question of the second check?
 *
 * @param array $job ws_assist_jobs row
 * @param int   $now
 * @return string ceiling | share | '', and '' for any other job
 */
function ws_keeper_check_stop($job, $now)
{
    return pg_user_id_is_keeper($job['actor_id'] ?? 0) ? ws_keeper_job_short($job, ws_keeper_check_most((int) $job['id']), $now)['why'] : '';
}

/**
 * Is there too little left for a second try and both questions about it?
 *
 * @param array      $job  ws_assist_jobs row
 * @param array|null $duty ws_keeper_job_duty()
 * @param int        $now
 * @return bool
 */
function ws_keeper_try_no_room($job, $duty, $now)
{
    return ws_keeper_job_short($job, ws_keeper_check_room($job, $duty), $now)['why'] !== '';
}

/**
 * Why a run ended before its ceiling: what it had left and what it would have
 * needed. Pure but for lang().
 *
 * @param array $cut ws_keeper_job_cut()
 * @return string '' for any other cut
 */
function ws_keeper_step_said($cut)
{
    if (!isset($cut['rest'])) {
        return '';
    }

    $rest = pg_format_number((int) $cut['rest'], 0);

    return ((int) ($cut['room'] ?? 0) > 0) ? lang(array('string' => 'It stopped writing: the {var:1} tokens it had left do not cover another step and the check of an article.', 'vars' => $rest))
        : lang(array('string' => 'It stopped writing: the {var:1} tokens it had left do not cover another step.', 'vars' => $rest));
}
