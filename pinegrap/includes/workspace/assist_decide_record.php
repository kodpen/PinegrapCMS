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
    // The change is checked and written as the person the job runs for: a
    // right missing there is not the approver's.
    if (empty($result['ok']) && ((int) $viewer['id'] !== (int) $job['actor_id'])) {
        $theirs = array(
            lang('You cannot post in that channel.') => lang('The person the flow runs for cannot write in the channel.'),
            lang('You may not change a record of this kind.') => lang('The person the flow runs for may not change this record.'),
            lang('Your account can read the ERP but not change anything in it.') => lang('The person the flow runs for may not change this record.'),
        );

        if (isset($theirs[(string) $result['error']])) {
            return array('error' => $theirs[(string) $result['error']]) + $result;
        }
    }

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

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    $in_hand = ($context['settings']['partial'] === 'none') && (ws_assist_decide_in_hand($job) !== '');

    if (!$actor || (ws_assist_decide_next($context['settings'], $lines, ws_assist_decide_pending($job), (int) $change['id'], $in_hand) === 'wait')) {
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
 * Why no approval can have a change of a job written now, whoever gives it:
 * the person the job runs for is gone, no longer writes in the channel or may
 * not change the record. '' where nothing of that stands in the way.
 *
 * @param array|null $actor  ws_ai_viewer() of the person the job runs for
 * @param array      $job
 * @param array      $change ws_ai_changes row, pending
 * @return string
 */
function ws_assist_decide_actor_refusal($actor, $job, $change)
{
    // The Site keeper's own rights are asked as it writes.
    if (ws_keeper_job_is($job)) {
        return '';
    }

    if (!$actor) {
        return lang('The person the flow runs for is gone.');
    }

    $channel = ws_channel((int) $job['channel_id']);

    if (!$channel || !ws_can_post_channel($actor, $channel)) {
        return lang('The person the flow runs for cannot write in the channel.');
    }

    $type = (string) $change['record_type'];

    return (isset(ws_change_types()[$type]) && !ws_change_allowed($actor, $type, (int) $change['record_id']))
        ? lang('The person the flow runs for may not change this record.') : '';
}

/**
 * Whom the waiting changes of a job wait for, for the line of its card.
 *
 * @param array $job
 * @param int[] $pending the changes that wait
 * @return string|null the names of the people the box chose, with "Everyone
 *                     approves" those who have not approved all of them yet,
 *                     with "One of them is enough" those who can still decide;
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

    // Where one of them is enough, who was disabled or left the channel is
    // not waited for while another can decide.
    if (($deciders['need'] !== 'all') && (count($left) > 1)) {
        $channel = ws_channel((int) $job['channel_id']);
        $able = array_filter(ws_ai_viewers(array_keys($left)), function ($viewer) use ($channel) {
            return $viewer && $channel && ws_can_post_channel($viewer, $channel);
        });
        $left = $able ? array_intersect_key($left, $able) : $left;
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
