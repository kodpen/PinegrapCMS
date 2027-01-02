<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - who decides on the proposals of an assistant's job (the flow
 * box "Complete with an assistant", flow_assist_box.php, its "Limits and
 * approval" tab): the flow's owner, chosen people (one of them is enough,
 * or every one of them approves) or everyone who writes in the report
 * channel and may change the record; what the end of the decision time does
 * (Close, or Apply what nobody refused where the area reaches "Applies");
 * and whether part of the proposals is applied when the rest is refused.
 *
 * changes.php hands a job's change here before its own routes decide it
 * (ws_assist_decide_check(), ws_assist_decide()); a box of the flow's owner
 * with "Go on with the approved" is left to those routes as it always was.
 * An approval is a job log line `approved` {change, by}, a refusal
 * `declined`; the change is written in the name of the person the flow
 * runs for, with that person's rights, once its approvals are complete. The
 * panel and the site API both decide here; a refusal by the record tells who
 * approves nothing of a record they may not read (assist_decide_record.php).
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
 * Whether a box's changes are decided here: anything but the flow's owner
 * with "Go on with the approved", which today's routes decide alone. Pure.
 *
 * @param array $settings ws_step_assist_normalize()
 * @return bool
 */
function ws_assist_decide_routed($settings)
{
    $deciders = (array) ($settings['deciders'] ?? array());

    return !(((string) ($deciders['kind'] ?? 'owner') === 'owner') && ((string) ($settings['partial'] ?? 'go') === 'go'));
}

/**
 * How many approvals a change needs: every chosen person with "Everyone
 * approves", else one. Pure.
 *
 * @param array $deciders ws_step_assist_deciders_normalize()
 * @return int
 */
function ws_assist_approvals_need($deciders)
{
    $deciders = ws_step_assist_deciders_normalize($deciders);

    return (($deciders['kind'] === 'chosen') && ($deciders['need'] === 'all')) ? count($deciders['ids']) : 1;
}

/**
 * The people who approved a change, in order, each once, from the job's
 * log lines. Pure.
 *
 * @param array $lines     ws_assist_log_lines()
 * @param int   $change_id
 * @return int[]
 */
function ws_assist_approvals_of($lines, $change_id)
{
    $out = array();

    foreach ((array) $lines as $line) {
        $values = (array) ($line['values'] ?? array());
        $by = (int) ($values['by'] ?? 0);

        // A picture that could not be put: the approvals start again.
        if (((string) ($line['kind'] ?? '') === 'not_applied') && !empty($values['waits']) && ((int) ($values['change'] ?? 0) === (int) $change_id)) {
            $out = array();
        }

        if (((string) ($line['kind'] ?? '') === 'approved') && ((int) ($values['change'] ?? 0) === (int) $change_id) && ($by > 0) && !in_array($by, $out, true)) {
            $out[] = $by;
        }
    }

    return $out;
}

/**
 * Whether a person decides on a change of the box. The flow's owner: the
 * person the flow runs for approves; they or staff set aside, as today's
 * routes allow. Chosen people: one of them who writes in the channel.
 * Everyone: whoever writes in the channel and may change the record. Pure.
 *
 * @param array  $deciders   ws_step_assist_deciders_normalize()
 * @param int    $viewer_id
 * @param int    $actor_id   the person the flow runs for
 * @param bool   $writes     the person writes in the report channel
 * @param bool   $may_change the person may change the record themselves
 * @param bool   $staff      the person is staff (role under 3)
 * @param string $decision   apply | dismiss
 * @return bool
 */
function ws_assist_decider_is($deciders, $viewer_id, $actor_id, $writes, $may_change, $staff, $decision)
{
    $deciders = ws_step_assist_deciders_normalize($deciders);
    $viewer_id = (int) $viewer_id;

    if ($viewer_id <= 0) {
        return false;
    }

    if ($deciders['kind'] === 'chosen') {
        return $writes && in_array($viewer_id, $deciders['ids'], true);
    }

    if ($deciders['kind'] === 'channel') {
        return $writes && $may_change;
    }

    return $writes && (($viewer_id === (int) $actor_id) || (($decision === 'dismiss') && $staff));
}

/**
 * What an approval does now: wait for more approvals; apply this change
 * ("Go on with the approved"); or, with "Apply none", wait until every
 * proposal of the job has its approvals and the job has nothing in hand that
 * may bring another (assist_deciders_hold.php), then apply them all. Pure.
 *
 * @param int    $approvals  approvals the change has, this one included
 * @param int    $need       ws_assist_approvals_need()
 * @param string $partial    go | none
 * @param bool   $all_ready  every pending proposal of the job has its approvals
 *                           and none can come any more
 * @return string wait | apply | apply_all
 */
function ws_assist_approval_next($approvals, $need, $partial, $all_ready)
{
    if ((int) $approvals < max(1, (int) $need)) {
        return 'wait';
    }

    if ($partial !== 'none') {
        return 'apply';
    }

    return $all_ready ? 'apply_all' : 'wait';
}

/**
 * What the end of the decision time does with the proposals still
 * pending: Close sets each aside; Apply writes each that may be written
 * (its area reaches "Applies", not a tier 3 change) and closes the rest;
 * with "Apply none", one that may not be written closes them all. Pure.
 *
 * @param string $on_close dismiss | apply
 * @param string $partial  go | none
 * @param array  $pending  change id => whether it may be written
 * @return array apply int[], close int[]
 */
function ws_assist_close_plan($on_close, $partial, $pending)
{
    $apply = array();
    $close = array();

    foreach ((array) $pending as $id => $may) {
        if (($on_close === 'apply') && $may) {
            $apply[] = (int) $id;
        } else {
            $close[] = (int) $id;
        }
    }

    if (($partial === 'none') && !empty($close)) {
        return array('apply' => array(), 'close' => array_merge($apply, $close));
    }

    return array('apply' => $apply, 'close' => $close);
}

/**
 * The words a row adds while its approvals are not complete: "1 / 2
 * approvals (Ayşe)"; with "Apply none", one approved waits for the rest, or
 * for the job itself. Pure but for lang().
 *
 * @param int      $count
 * @param int      $need
 * @param string[] $names who approved
 * @param bool     $held  approved, held for the job's other proposals
 * @param string   $waits ws_assist_decide_waits_label(), '' while people are waited for
 * @return string
 */
function ws_assist_approvals_label($count, $need, $names, $held, $waits = '')
{
    if ($held && ((int) $count >= (int) $need)) {
        return ($waits !== '') ? $waits : lang('Approved, waits for the other proposals');
    }

    if ((int) $need <= 1) {
        return '';
    }

    $text = lang(array('string' => '{var:1} / {var:2} approval{suffix:2}', 'vars' => array((int) $count, (int) $need), 'suffix' => array('', ((int) $need === 1) ? '' : 's')));
    $names = array_values(array_filter(array_map('strval', (array) $names)));

    return empty($names) ? $text : $text . ' (' . implode(', ', $names) . ')';
}

/**
 * Whether the deciding of this module is under way: the change routes it
 * calls are then today's, with no second turn through here. 'person' while
 * the changes a person approved are written, true while a check is asked or
 * the end of the decision time writes them.
 *
 * @param bool|string|null $set
 * @return bool|string
 */
function ws_assist_deciding($set = null)
{
    static $on = false;

    if ($set !== null) {
        $on = ($set === 'person') ? 'person' : (bool) $set;
    }

    return $on;
}

/**
 * Whether the job is moved on after its changes were just written: what could
 * not be written then is not tried again at once (ws_assist_decide_release()).
 *
 * @param bool|null $set
 * @return bool
 */
function ws_assist_decide_written($set = null)
{
    static $on = false;

    if ($set !== null) {
        $on = (bool) $set;
    }

    return $on;
}

/**
 * The job and settings a change is decided by here; null for a change of
 * no job, a box today's routes decide, or while this module decides.
 *
 * @param array $change ws_ai_changes row
 * @return array|null job, settings
 */
function ws_assist_decide_context($change)
{
    // A change the job applies itself (its area at "Applies") is no decision.
    // Nor is a step of a chain, which the person who asked alone applies.
    if (ws_assist_deciding() || ws_assist_applying() || ((int) ($change['assist_job_id'] ?? 0) <= 0) || ((int) ($change['chain_id'] ?? 0) > 0) || !ws_assist_ready()) {
        return null;
    }

    $job = ws_assist_job((int) $change['assist_job_id']);

    if (!$job) {
        return null;
    }

    $settings = ws_assist_job_settings($job);

    return ws_assist_decide_routed($settings) ? array('job' => $job, 'settings' => $settings) : null;
}

/**
 * Whether a person decides on a change of the job, from their rights now.
 *
 * @param array  $viewer
 * @param array  $job
 * @param array  $settings
 * @param array  $change
 * @param string $decision apply | dismiss
 * @return bool
 */
function ws_assist_decider_may($viewer, $job, $settings, $change, $decision)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    if (ws_keeper_job_is($job)) {
        return ws_keeper_decides($viewer, $change);
    }

    $type = (string) $change['record_type'];
    $types = ws_change_types();
    $channel = ws_channel((int) $change['channel_id']);
    $writes = $channel && ws_can_post_channel($viewer, $channel);
    $right = isset($types[$type]) ? (string) $types[$type]['right'] : null;
    $may_change = ($right !== null) && (($right === '') || !empty($viewer[$right])) && ws_change_allowed($viewer, $type, (int) $change['record_id']);

    return ws_assist_decider_is($settings['deciders'], (int) $viewer['id'], (int) $job['actor_id'], (bool) $writes, (bool) $may_change, ((int) $viewer['role'] < 3), $decision);
}

/**
 * The check of today's apply or dismiss route for a job's change decided
 * here (changes.php): the person decides on it, has not approved it yet,
 * and the person the flow runs for may still write it. Null when the
 * change is not decided here.
 *
 * @param array  $viewer
 * @param array  $change   ws_ai_changes row, pending
 * @param string $decision apply | dismiss
 * @return array|null ok, error, stale, change, mcp, channel
 */
function ws_assist_decide_check($viewer, $change, $decision)
{
    $context = ws_assist_decide_context($change);

    if ($context === null) {
        return null;
    }

    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'stale' => false, 'change' => null, 'mcp' => false, 'channel' => null);
    };

    if (!ws_assist_decider_may($viewer, $context['job'], $context['settings'], $change, $decision)) {
        return $fail(lang('Only the people the job names decide on this change.'));
    }

    if ($decision === 'dismiss') {
        return array('ok' => true, 'error' => '', 'stale' => false, 'change' => $change, 'mcp' => false, 'channel' => ws_channel((int) $change['channel_id']));
    }

    if (in_array((int) $viewer['id'], ws_assist_approvals_of(ws_assist_log_lines((string) $context['job']['log']), (int) $change['id']), true)) {
        return $fail(lang('You have already approved this change.'));
    }

    $actor = ws_ai_viewer((int) $context['job']['actor_id']);

    if (!$actor) {
        return $fail(lang('The person the flow runs for is gone.'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    ws_assist_deciding(true);
    $check = ws_keeper_words_within($context['job'], ws_keeper_words_pages(array($change)), function () use ($actor, $change) {
        return ws_change_apply_check($actor, (int) $change['id']);
    }, true);
    ws_assist_deciding(false);

    if (!$check['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
        $check = ws_assist_decide_refused($viewer, $context['job'], $change, $check);
    }

    return $check;
}

/**
 * What follows an approval of a change, from the job's log with it in. Pure.
 *
 * @param array $settings
 * @param array $lines    ws_assist_log_lines()
 * @param int[] $pending  ws_assist_decide_pending()
 * @param int   $id       as ws_assist_decide_count()
 * @param bool  $in_hand  the job may still bring a proposal (ws_assist_decide_in_hand())
 * @return string ws_assist_approval_next()
 */
function ws_assist_decide_next($settings, $lines, $pending, $id, $in_hand)
{
    $need = ws_assist_approvals_need($settings['deciders']);
    $ready = !$in_hand;

    foreach ((array) $pending as $other) {
        $ready = $ready && (count(ws_assist_approvals_of($lines, $other)) >= $need);
    }

    return ws_assist_approval_next(count(ws_assist_approvals_of($lines, (int) $id)), $need, $settings['partial'], $ready);
}

/**
 * Decides a job's change here, for today's apply and dismiss routes
 * (changes.php); null when the change is not decided here.
 *
 * @param array  $viewer
 * @param int    $change_id
 * @param string $decision apply | dismiss
 * @return array|null ok, error, stale, decision_id, waiting (an approval
 *                    counted that waits for the other deciders, nothing written)
 */
function ws_assist_decide($viewer, $change_id, $decision)
{
    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");
    $context = is_array($change) && ((string) $change['status'] === 'pending') ? ws_assist_decide_context($change) : null;

    if ($context === null) {
        return null;
    }

    $check = ws_assist_decide_check($viewer, $change, $decision);

    if (!$check['ok']) {
        return array('ok' => false, 'error' => (string) $check['error'], 'stale' => false, 'decision_id' => 0);
    }

    $done = ws_assist_decide_count($viewer, $context['job'], $context['settings'], (int) $change['id'], $decision);

    if (($decision === 'dismiss') && $done['ok']) {
        ws_change_told_job($change);
    }

    if (!$done['ok']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
        $done = ws_assist_decide_refused($viewer, $context['job'], $change, $done);
    }

    return $done;
}

/**
 * Counts a person's yes or no, already checked, and does what follows: waits
 * for the others, writes, or sets aside.
 *
 * @param array  $viewer
 * @param array  $job
 * @param array  $settings
 * @param int    $id       ws_ai_changes; a page design's negative (assist_design.php)
 * @param string $decision apply | dismiss
 * @return array as ws_assist_decide()
 */
function ws_assist_decide_count($viewer, $job, $settings, $id, $decision)
{
    $values = array('change' => (int) $id, 'by' => (int) $viewer['id']);

    if ((int) $id < 0) {
        $values += array('design' => -(int) $id, 'record_type' => 'page', 'record_id' => (int) db_value("SELECT page_id FROM design_proposals WHERE id = '" . -(int) $id . "'"));
    }

    if ($decision === 'dismiss') {
        // Decided by somebody else since it was read: no refusal is kept, and
        // the job's other proposals stay.
        if (ws_assist_decide_set_aside($job, array((int) $id), (int) $viewer['id'], '') < 1) {
            return array('ok' => false, 'error' => lang('Somebody has already decided about this proposal.'), 'stale' => false, 'decision_id' => 0);
        }

        ws_assist_log((int) $job['id'], 'declined', $values);

        // "Apply none": one refusal sets the job's other proposals aside.
        if ($settings['partial'] === 'none') {
            $others = ws_assist_decide_pending($job);
            ws_assist_decide_set_aside($job, $others, (int) $viewer['id'], lang('Set aside: another proposal of the job was refused.'));
        }

        ws_message_touch((int) $job['message_id']);

        if ((int) $id < 0) {
            ws_assist_job_settle((int) $job['id']);
        }

        return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => 0);
    }

    ws_assist_log((int) $job['id'], 'approved', $values);
    $lines = ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job['id'] . "'"));
    $pending = ws_assist_decide_pending($job);

    // Closed at the end of its time, refused or written since it was read:
    // nobody is waited for.
    if (!in_array((int) $id, $pending, true)) {
        return array('ok' => false, 'error' => lang('Somebody has already decided about this proposal.'), 'stale' => false, 'decision_id' => 0);
    }

    // Asked after the approval is in the log: a job that ends its work at this
    // moment finds it there (ws_assist_decide_release()).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    $next = ws_assist_decide_next($settings, $lines, $pending, (int) $id, ($settings['partial'] === 'none') && (ws_assist_decide_in_hand($job) !== ''));

    // Counted but not written yet: the other deciders (or, under "Apply
    // none", the job's other proposals, its question or its work) are still
    // missing.
    if ($next === 'wait') {
        ws_message_touch((int) $job['message_id']);

        if ($settings['deciders']['kind'] === 'chosen') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_told.php');
            ws_assist_deciders_settled(ws_assist_job((int) $job['id']));
        }

        return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => 0, 'waiting' => true);
    }

    $taken = lang('Somebody has already decided about this proposal.');
    $done = ws_assist_decide_apply($job, ($next === 'apply_all') ? $pending : array((int) $id), false, (int) $viewer['id'])[(int) $id]
        ?? array('ok' => false, 'error' => $taken, 'stale' => false, 'decision_id' => 0);

    // Written by the job at this very moment, with this approval counted.
    if (!$done['ok'] && ($next === 'apply_all') && ((int) $id > 0) && ((string) $done['error'] === $taken)
        && in_array((string) db_value("SELECT status FROM ws_ai_changes WHERE id = '" . (int) $id . "'"), array('applied', 'applying'), true)) {
        return array('ok' => true, 'error' => '', 'stale' => false, 'decision_id' => 0);
    }

    return $done;
}

/**
 * What was kept with the applied changes of these jobs, for a reader: whole
 * for the person the job runs for, else each sentence by the reader's own
 * right (change_said.php).
 *
 * @param array   $viewer
 * @param array[] $jobs   ws_assist_jobs
 * @return array change id => list of text (with label and url)
 */
function ws_assist_decided_kept($viewer, $jobs)
{
    $ids = array_map('intval', array_column((array) $jobs, 'id'));
    $out = array();

    foreach ($ids ? (array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id IN (" . implode(',', $ids) . ") AND status IN ('applied', 'undone') AND snapshot LIKE '%said\":%'") : array() as $row) {
        $said = ws_change_said_card($viewer, $row, array(), true);

        if ($said) {
            $out[(int) $row['id']] = $said;
        }
    }

    return $out;
}

/**
 * The proposals of a job its deciders still decide about: the steps of a
 * chain are the person's who asked, so they are neither counted here nor set
 * aside with the others. A page design's id is negative (assist_design.php).
 *
 * @param array $job
 * @return int[]
 */
function ws_assist_decide_pending($job)
{
    $ids = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending' ORDER BY id") as $row) {
        if ((int) ($row['chain_id'] ?? 0) === 0) {
            $ids[] = (int) $row['id'];
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    foreach (ws_assist_design_rows(array((int) $job['id'])) as $row) {
        if ($row['status'] === 'pending') {
            $ids[] = $row['id'];
        }
    }

    return $ids;
}

/**
 * Writes changes of a job in the name of the person the flow runs for,
 * then moves the job on once.
 *
 * @param array       $job
 * @param int[]       $ids
 * @param bool|string $by_app  false for an approval, 'assist' when the time's end applies it
 * @param int         $by      who completed the approval, 0 for none
 * @return array change id => ws_change_apply() result
 */
function ws_assist_decide_apply($job, $ids, $by_app, $by)
{
    $actor = ws_ai_viewer((int) $job['actor_id']);
    $out = array();

    if (!$actor) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_words.php');
    ws_assist_deciding(((int) $by > 0) ? 'person' : true);
    ws_assist_applying(true);
    // A duty's rhythm is set by who pressed, not by who the job runs for.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rhythm.php');
    ws_keeper_rhythm_pressed((int) $by);

    foreach ((array) $ids as $id) {
        // A page's design is written with the page's own right of who pressed.
        if ((int) $id < 0) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
            $out[(int) $id] = ws_design_ai() ? ws_assist_design_write($job, -(int) $id, ((int) $by > 0) ? ws_ai_viewer((int) $by) : $actor, (int) $by === 0)
                : array('ok' => false, 'error' => lang('The database has not been upgraded yet.'), 'stale' => false, 'decision_id' => 0);
            continue;
        }

        $words = db_item("SELECT record_type, record_id FROM ws_ai_changes WHERE id = '" . (int) $id . "'");
        $out[(int) $id] = ws_keeper_words_within($job, ws_keeper_words_pages(array($words)), function () use ($actor, $id, $by_app) {
            return ws_change_apply($actor, (int) $id, $by_app);
        }, (int) $by > 0);

        // The row names who approved it, not the person it was written for; a
        // change to many records is still being written then.
        if ($out[(int) $id]['ok'] && ((int) $by > 0)) {
            db("UPDATE ws_ai_changes SET decided_by = '" . (int) $by . "' WHERE id = '" . (int) $id . "' AND status IN ('applied', 'applying')");

            // What the write said, to who approved by their own right.
            $reader = ((int) $by !== (int) $actor['id']) ? ws_ai_viewer((int) $by) : null;

            if ((int) $by !== (int) $actor['id']) {
                $out[(int) $id] = ws_change_said_answer($reader ?: array('id' => (int) $by, 'role' => 9), $out[(int) $id], db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $id . "'"));
            }
        }

        // So does one its record refused, unless somebody else decided first.
        if (!$out[(int) $id]['ok'] && ((int) $by > 0) && ((string) $out[(int) $id]['error'] !== lang('Somebody has already decided about this proposal.'))) {
            db("UPDATE ws_ai_changes SET decided_by = '" . (int) $by . "' WHERE id = '" . (int) $id . "' AND status IN ('stale', 'failed')");
        }
    }

    ws_keeper_rhythm_pressed(0);
    ws_assist_applying(false);
    ws_assist_deciding(false);

    // The end of the time counts what it did write: a record may have changed
    // since, and what stays pending is closed.
    $wrote = ((int) $by > 0) ? 0 : count(array_filter(array_column($out, 'ok')));

    if ($wrote > 0) {
        ws_assist_log((int) $job['id'], 'decided', array('applied_on_close' => $wrote));
    }

    ws_message_touch((int) $job['message_id']);
    ws_assist_decide_written(true);
    ws_assist_job_settle((int) $job['id']);
    ws_assist_decide_written(false);

    return $out;
}

/**
 * Sets pending changes of a job aside, by a person (0 for the time's end),
 * with the line the card shows under them.
 *
 * @param array  $job
 * @param int[]  $ids
 * @param int    $by
 * @param string $error
 * @return int how many were set aside
 */
function ws_assist_decide_set_aside($job, $ids, $by, $error)
{
    $ids = array_values(array_filter(array_map('intval', (array) $ids)));
    $aside = 0;

    if (empty($ids)) {
        return 0;
    }

    if (min($ids) < 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

        foreach ($ids as $id) {
            if ($id < 0) {
                $aside += ws_assist_design_set_aside($job, $error, 0, 0, -$id, $by);
            }
        }
    }

    db("UPDATE ws_ai_changes SET status = 'dismissed', error = '" . e(mb_substr((string) $error, 0, 250)) . "',
            decided_by = '" . (int) $by . "', decided_at = '" . time() . "'
        WHERE assist_job_id = '" . (int) $job['id'] . "' AND id IN (" . implode(',', $ids) . ") AND status = 'pending'");
    $aside += max(0, (int) mysqli_affected_rows(db::$con));

    // The Site keeper learns from a person's "no".
    if (pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_dismissed.php');
        ws_keeper_dismissed_told($by, $ids, time());
    }

    return $aside;
}

/**
 * The end of a job's decision time (the hourly look past decide_until):
 * "Apply" writes what may be written and nobody refused, "Close" sets the
 * rest aside "Closed unanswered.", then the job ends. A job whose run was
 * stopped always closes (ws_assist_stopped_close()): nothing of it is applied
 * by itself.
 *
 * @param array $job
 */
function ws_assist_decide_close($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $settings = ws_assist_job_settings($job);
    $settings['on_close'] = ((string) $job['status'] === 'stopped') ? 'dismiss' : $settings['on_close'];
    $pending = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending' ORDER BY id") as $change) {
        // A chain asks the person: the end of the time applies no step of it.
        if ((int) ($change['chain_id'] ?? 0) > 0) {
            $pending[(int) $change['id']] = false;
            continue;
        }

        $fields = ws_assist_change_fields($change);

        $pending[(int) $change['id']] = ($settings['on_close'] === 'apply') && !ws_assist_cut_once($job, (int) $change['id']) && !ws_change_deletes_upload($change) && !ws_change_takes_canvas($change) && !ws_content_rules_marked($change)
            && (ws_assist_change_tier((string) $change['record_type'], (string) $change['action'], $fields) < WS_TIER_IRREVERSIBLE)
            && (ws_assist_gate($job, (string) $change['record_type'], (string) $change['action'], (int) $change['record_id'], $fields) === 'apply');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    foreach (ws_assist_design_rows(array((int) $job['id'])) as $change) {
        if ($change['status'] === 'pending') {
            $pending[$change['id']] = ($settings['on_close'] === 'apply') && !ws_assist_cut_once($job, (int) $change['id']) && ($change['rules_wait'] === 0)
                && (ws_assist_gate($job, 'page', 'design', $change['record_id'], ws_assist_design_fields(json_decode($change['ops'], true)), 'page_design') === 'apply');
        }
    }

    // A row the second pair of eyes set aside is left to a person
    // (assist_second.php).
    $config = json_decode((string) $job['config'], true);
    $pending = ws_assist_second_close_filter($pending, is_array($config) ? $config : array());
    $plan = ws_assist_close_plan($settings['on_close'], $settings['partial'], $pending);

    if (!empty($plan['apply'])) {
        ws_assist_decide_apply($job, $plan['apply'], ws_agent_undo_ready() ? 'assist' : false, 0);
    }

    db("UPDATE ws_ai_changes SET status = 'dismissed', error = '" . e(lang('Closed unanswered.')) . "', decided_at = '" . time() . "'
        WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending'");
    $closed = max(0, (int) mysqli_affected_rows(db::$con));
    ws_assist_log((int) $job['id'], 'decided', array('closed' => $closed + ws_assist_design_set_aside($job, lang('Closed unanswered.'))));
    ws_message_touch((int) $job['message_id']);
    ws_assist_job_settle((int) $job['id']);
}

/**
 * The card's entries of a job's changes for a reader, as the box decides:
 * the buttons only for a decider (Approve not twice, nor where the person the
 * job runs for cannot have it written: held says why), and the approvals a row
 * still waits for.
 *
 * @param array $viewer
 * @param array $job
 * @param array $entries change id => ws_changes_map() entry
 * @return array the same, decided here
 */
function ws_assist_decide_entries($viewer, $job, $entries)
{
    $settings = ws_assist_job_settings($job);

    if (!ws_assist_decide_routed($settings) || empty($entries)) {
        return $entries;
    }

    $lines = ws_assist_log_lines((string) $job['log']);
    $need = ws_assist_approvals_need($settings['deciders']);
    $rows = array();

    foreach ((array) db_items("SELECT * FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND status = 'pending'") as $row) {
        // A chain's step keeps the card without buttons it has.
        if ((int) ($row['chain_id'] ?? 0) === 0) {
            $rows[(int) $row['id']] = $row;
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_decide_record.php');
    $actor = $rows ? ws_ai_viewer((int) $job['actor_id']) : null;
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    $waits = $rows ? ws_assist_decide_waits($job) : '';

    foreach ($entries as $id => $entry) {
        if (!isset($rows[(int) $id])) {
            continue;
        }

        // A record that is gone says so on its row.
        $entry['held'] = empty($entry['record_gone']) ? ws_assist_decide_actor_refusal($actor, $job, $rows[(int) $id]) : '';
        $approvals = ws_assist_approvals_of($lines, (int) $id);
        $entry['can_apply'] = empty($entry['record_gone']) && ws_assist_decider_may($viewer, $job, $settings, $rows[(int) $id], 'apply') && !in_array((int) $viewer['id'], $approvals, true) && ($entry['held'] === '')
            && !in_array($waits, array('question', 'request'), true);
        // No person is missing: the card counts it as waiting for nobody. So
        // is one everybody approved, held for the other proposals.
        $entry['waits_job'] = ($waits !== '') || (($entry['held'] === '') && empty($entry['record_gone']) && (count($approvals) >= $need));
        $entry['can_dismiss'] = ws_assist_decider_may($viewer, $job, $settings, $rows[(int) $id], 'dismiss');
        $entry['no_right'] = false;
        $entry['approvals'] = ws_assist_approvals_label(count($approvals), $need, array_map('ws_person_name', $approvals), $settings['partial'] === 'none', ws_assist_decide_waits_label($waits));
        $entries[$id] = $entry;
    }

    return $entries;
}
