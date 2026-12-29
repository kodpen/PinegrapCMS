<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the site carries on a run of the Site keeper that a ceiling
 * cut: one single wake of its duty, written by the site and known by its
 * matter (ws_site_keeper_wake_carries()), whose run takes the duty's list on
 * where the cut one stopped (ws_keeper_pass()). Also what each turn is told
 * of the turns and calls it has left.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

/** Turns and calls left from which on a run is told to come to an end. */
define('WS_KEEPER_LEFT_FEW', 4);

/** A wake the run set itself, due within these seconds, is what goes on with the list; a later one is for another matter. */
define('WS_KEEPER_CARRY_NEAR', 3600);

/**
 * A job of the keeper's settles: cut by a ceiling of its own, its duty is
 * woken once more to go on, unless it did not move on. A run that came to the
 * end of the list takes away the wake that waits for it, and so does a wake of
 * the run's own that is due soon: one goes on, not two. A run for one matter
 * alone (ws_keeper_goes_through()) or for a person's order does neither, and a
 * job does it once. ws_keeper_carry_may() names what else keeps it from it.
 *
 * @param array $job      ws_assist_jobs row, before it is settled
 * @param bool  $answered the assistant answered, and the run did not fail
 * @param int   $now
 * @return bool whether a wake was written
 */
function ws_keeper_carry_on($job, $answered, $now)
{
    if (!ws_site_keeper_wakes_ready() || ((string) $job['status'] !== 'running') || ((int) $job['trial'] !== 0)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
    $keeper = ws_site_keeper();
    $duty = $keeper ? ws_keeper_job_duty($job) : null;

    if (!$duty || !ws_keeper_goes_through($job, in_array('at', array_column($duty['wakes'], 'type'), true)) || (ws_keeper_order_of($job) !== '')) {
        return false;
    }

    // A run of its chain was undone while it worked: its own wake goes too.
    if (ws_keeper_chain_undone(ws_assist_job((int) $job['id']))) {
        ws_site_keeper_waiting_remove(ws_keeper_chain_waiting((int) $job['id']), PG_SITE_KEEPER_ID, $now);

        return false;
    }

    $why = (string) (ws_keeper_job_cut($job['id'])['why'] ?? '');
    $matter = ws_site_keeper_wake_matter($duty['key'], WS_SITE_KEEPER_WAKE_CARRY);

    $more = !empty(json_decode((string) $job['config'], true)['keeper']['more']);
    // The wake of an article the run wrote goes on with nothing of the list.
    $own = $more && array_filter((array) db_items("SELECT duty, matter, note FROM ws_site_keeper_wakes WHERE job_id = '" . (int) $job['id'] . "' AND matter <> '" . e($matter) . "' AND status = 'waiting'
        AND due_at <= '" . ((int) $now + WS_KEEPER_CARRY_NEAR) . "'"), function ($wake) {
            return ws_keeper_article_of($wake) === 0;
        });

    if ($own || ($why === '')) {
        if ($own || ($answered && !$more)) {
            db("UPDATE ws_site_keeper_wakes SET status = 'removed', living = NULL, ended_at = '" . (int) $now . "', ended_by = '" . PG_SITE_KEEPER_ID . "'
                WHERE keeper_id = '" . (int) $keeper['id'] . "' AND matter = '" . e($matter) . "' AND status = 'waiting'");
        }

        return false;
    }

    // A pause, the day's share or a silent model is no ceiling of the run.
    if (!in_array($why, array('ceiling', 'steps', 'time'), true) || !ws_keeper_carry_may($job, $duty) || !ws_keeper_moved_on($job)
        || db_value("SELECT id FROM ws_site_keeper_wakes WHERE job_id = '" . (int) $job['id'] . "' AND matter = '" . e($matter) . "' LIMIT 1")) {
        return false;
    }

    $limits = ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW));
    $woke = ws_site_keeper_wake_of((int) $job['run_id']);

    // This run was the last one that single wakes may make in a row.
    if (($woke ? $woke['chain'] + 1 : 0) >= $limits['chain']) {
        return false;
    }

    // The next whole minute; in the hour a clock shows twice, the later one.
    $at = (int) (ceil(((int) $now + $limits['minutes'] * 60) / 60) * 60);
    $at += (ws_site_keeper_wake_time(date('Y-m-d H:i', $at)) < $at) ? 3600 : 0;
    $set = ws_site_keeper_wake_set($keeper, $duty['key'], $job, array('at' => date('Y-m-d H:i', $at), 'matter' => WS_SITE_KEEPER_WAKE_CARRY, 'note' => WS_SITE_KEEPER_WAKE_CARRY_NOTE),
        ws_outside_words_read($job), $now);

    if (!isset($set['ok'])) {
        return false;
    }

    ws_assist_log((int) $job['id'], 'wake_set', array('at' => $at, 'carries' => 1));

    return true;
}

/**
 * A run and those before it that it goes on with, the newest first: each was
 * woken by a wake the one before had left for the list.
 *
 * @param array|null $job ws_assist_jobs row
 * @return array[] job id => its row
 */
function ws_keeper_carry_chain($job)
{
    $chain = array();

    while ($job && !isset($chain[(int) $job['id']]) && (count($chain) < WS_KEEPER_PASS_RUNS)) {
        $chain[(int) $job['id']] = $job;
        $run = (array) (json_decode((string) ($job['config'] ?? ''), true)['keeper_run'] ?? array());
        $woke = empty($run['in_list']) ? null : ws_site_keeper_wake_of((int) $job['run_id']);
        $job = $woke ? ws_assist_job($woke['job_id']) : null;
    }

    return $chain;
}

/**
 * Whether a person undid a run or one it goes on with: what they took back is
 * not made again before the duty's own time.
 *
 * @param array|null $job ws_assist_jobs row, read anew
 * @return bool
 */
function ws_keeper_chain_undone($job)
{
    foreach (ws_keeper_carry_chain($job) as $run) {
        if (!empty(json_decode((string) ($run['config'] ?? ''), true)['keeper']['undone'])) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a wake goes on with the duty's list: the site's own, and one that a
 * run going through the list had set itself for within the hour. A later one
 * and that of an article are for one matter.
 *
 * @param array      $wake ws_site_keeper_wakes row: duty, matter, note, due_at, created_at
 * @param array|null $job  ws_assist_jobs row of the run that set it
 * @return bool
 */
function ws_keeper_wake_goes_on($wake, $job)
{
    if (!$job || ws_site_keeper_wake_carries($wake)) {
        return (bool) $job;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $timed = in_array('at', array_column(ws_keeper_job_duty($job)['wakes'] ?? array(), 'type'), true);

    return ((int) $wake['due_at'] <= (int) $wake['created_at'] + WS_KEEPER_CARRY_NEAR) && (ws_keeper_article_of($wake) === 0)
        && ws_keeper_goes_through($job, $timed) && (ws_keeper_order_of($job) === '');
}

/**
 * The waiting wakes that go on with the chain a run is in, whichever run of it
 * set them.
 *
 * @param int $job_id
 * @return int[]
 */
function ws_keeper_chain_waiting($job_id)
{
    $out = array();

    foreach (ws_site_keeper_wakes_ready() ? (array) db_items("SELECT id, duty, matter, note, job_id, due_at, created_at FROM ws_site_keeper_wakes WHERE status = 'waiting'") : array() as $wake) {
        $set_by = ws_assist_job((int) $wake['job_id']);

        if (ws_keeper_wake_goes_on($wake, $set_by) && isset(ws_keeper_carry_chain($set_by)[(int) $job_id])) {
            $out[] = (int) $wake['id'];
        }
    }

    return $out;
}

/**
 * May a run that was cut be gone on with now? Not after a person stopped it, or
 * undid it or one it goes on with, not once the duty's words are others than it was told, and not while the
 * site's changes of the day are used up for a duty that changes something.
 * Asked as the wake is written and again as it starts.
 *
 * @param array|null $job  ws_assist_jobs row of the run that was cut
 * @param array|null $duty ws_keeper_job_duty()
 * @return bool
 */
function ws_keeper_carry_may($job, $duty)
{
    if (!$job || !$duty) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_run.php');

    // Read anew: a Stop or an undo may have come while the job was settled.
    $now = (array) ws_assist_job((int) $job['id']);

    if (ws_keeper_chain_undone($now)) {
        return false;
    }

    foreach (ws_assist_log_lines((string) ($now['log'] ?? '')) as $line) {
        if (((string) $line['kind'] === 'stopped') && ((string) ($line['values']['why'] ?? '') === 'person')) {
            return false;
        }
    }

    return ws_keeper_same_words($job, ws_keeper_words_mark($duty)) && ws_keeper_changes_left($job, $duty, 0);
}

/**
 * What a turn is told of what the run has left, with its last ones to come to
 * an end at a clean place. Pure.
 *
 * @param int $turns turns after this one, the last of them the answer
 * @param int $calls
 * @return string
 */
function ws_keeper_left_said($turns, $calls)
{
    $said = max(0, (int) $turns) . ' turns and ' . max(0, (int) $calls) . ' tool calls are left in this run.';

    return (min((int) $turns, (int) $calls) > WS_KEEPER_LEFT_FEW) ? $said
        : $said . ' Finish the record you are at and open no new one. Is there more to do, write your note and set a wake for it with set_wake, then answer.';
}
