<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the record itself answers to an approval of a job's
 * change (assist_deciders.php), for the panel and the site API alike: the
 * check an API dry run asks before anything is written, and how a refusal is
 * told to an approver who may not read the record. Loaded by its callers.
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
 * A refusal met while a change is checked or written as the person the job
 * runs for, for whoever approves it: its sentence may name the record or a
 * value of it, so who does not read them, or an application without the scope
 * that does, gets one general line. What only says how the change stands, or
 * asks for a tick, stays.
 *
 * @param array $viewer
 * @param array $job
 * @param array $change ws_ai_changes row
 * @param array $result ok, error, tick
 * @return array the same, its error as this person may read it
 */
function ws_assist_decide_refused($viewer, $job, $change, $result)
{
    if (!empty($result['ok']) || !empty($result['tick']) || in_array((string) $result['error'], array(
        lang('Somebody has already decided about this proposal.'),
        lang('You may not change a record of this kind.'),
        lang('Your account can read the ERP but not change anything in it.'),
        lang('You cannot post in that channel.'),
    ), true)) {
        return $result;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
    $scopes = ws_change_reader_scopes();
    $reads = ((int) $viewer['id'] === (int) $job['actor_id']) || ws_change_values_read($viewer, $change);

    if ($reads && (($scopes === null) || !ws_change_scopes_lack(ws_change_types(), $change, $scopes))) {
        return $result;
    }

    return array('error' => lang('It could not be applied.')) + $result;
}

/**
 * What this person's approval would meet at the record, for the API's dry
 * run: nothing while it would only be counted, else what the write checks,
 * as the person the job runs for (ws_assist_decide_apply()). null when the
 * change is not decided here.
 *
 * @param array $viewer who approves, checked by ws_assist_decide_check()
 * @param array $change ws_ai_changes row, pending
 * @return array|null ok, error, stale
 */
function ws_assist_decide_laid($viewer, $change)
{
    $context = ws_assist_decide_context($change);

    if ($context === null) {
        return null;
    }

    $job = $context['job'];
    $lines = ws_assist_log_lines((string) $job['log']);
    $lines[] = array('kind' => 'approved', 'values' => array('change' => (int) $change['id'], 'by' => (int) $viewer['id']));
    $actor = ws_ai_viewer((int) $job['actor_id']);

    if (!$actor || (ws_assist_decide_next($context['settings'], $lines, ws_assist_decide_pending($job), (int) $change['id']) === 'wait')) {
        return array('ok' => (bool) $actor, 'error' => $actor ? '' : lang('The person the flow runs for is gone.'), 'stale' => false);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
    ws_assist_deciding('person');
    ws_assist_applying(true);
    ws_keeper_rhythm_pressed((int) $viewer['id']);
    $laid = ws_keeper_words_within($job, ws_keeper_words_pages(array($change)), function () use ($actor, $change) {
        return ws_change_apply_record_check($actor, $change);
    }, true);
    ws_keeper_rhythm_pressed(0);
    ws_assist_applying(false);
    ws_assist_deciding(false);

    return ws_assist_decide_refused($viewer, $job, $change, $laid);
}

/**
 * Whom the waiting changes of a job wait for, for the line of its card.
 *
 * @param array $job
 * @param int[] $pending the changes that wait
 * @return string|null the names of the people the box chose, with "Everyone
 *                     approves" those who have not approved all of them yet;
 *                     '' where anybody of the channel decides; null for the
 *                     person the flow runs for
 */
function ws_assist_decide_waits_for($job, $pending)
{
    $deciders = ws_step_assist_deciders_normalize(ws_assist_job_settings($job)['deciders']);

    if ($deciders['kind'] !== 'chosen') {
        return ($deciders['kind'] === 'channel') ? '' : null;
    }

    $lines = ws_assist_log_lines((string) $job['log']);
    $left = array();

    foreach ($deciders['ids'] as $id) {
        foreach ($pending as $change) {
            if (!in_array($id, ws_assist_approvals_of($lines, (int) $change), true)) {
                $left[$id] = (string) ws_person_name($id);
                break;
            }
        }
    }

    return implode(', ', array_filter($left, 'strlen'));
}

/**
 * Whether a waiting change waits for the person it was proposed to: always,
 * but for a change of a job whose box names who decides, where it is theirs
 * only while they are one of those people and have not approved it.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes row, pending
 * @return bool
 */
function ws_assist_decide_mine($viewer, $change)
{
    $context = ws_assist_decide_context($change);

    return ($context === null) || (ws_assist_decider_may($viewer, $context['job'], $context['settings'], $change, 'apply')
        && !in_array((int) $viewer['id'], ws_assist_approvals_of(ws_assist_log_lines((string) $context['job']['log']), (int) $change['id']), true));
}
