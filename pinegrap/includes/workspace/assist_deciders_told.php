<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the people a flow box "Complete with an assistant" names to
 * decide ("Chosen people", assist_deciders.php) are told that its job waits
 * for them: one inbox and bell line a job, drawn from how the job stands now,
 * and read by itself once nothing of the job waits for its reader. Loaded by
 * its callers.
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
 * The proposals of a job that wait for a person now: the ones they may decide
 * on, that lack an approval and that they have not approved. A page's design, whose id is negative, asks for
 * the page's own right as well (ws_assist_design_may()).
 *
 * @param array|null $viewer null for an account that is gone or disabled
 * @param array      $job     ws_assist_jobs row
 * @param int[]|null $pending ws_assist_decide_pending() when the caller has it
 * @return int[]
 */
function ws_assist_waits_on($viewer, $job, $pending = null)
{
    $channel = $viewer ? ws_channel((int) $job['channel_id']) : null;

    if (!$channel || !ws_assist_decider_is(ws_assist_job_settings($job)['deciders'], (int) $viewer['id'], (int) $job['actor_id'],
        (bool) ws_can_post_channel($viewer, $channel), false, ((int) $viewer['role'] < 3), 'apply')) {
        return array();
    }

    $pending = ($pending === null) ? ws_assist_decide_pending($job) : $pending;
    $lines = ws_assist_log_lines((string) $job['log']);
    $pages = array();
    $need = ws_assist_approvals_need(ws_assist_job_settings($job)['deciders']);

    if ($pending && (min($pending) < 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
        $pages = array_column(ws_assist_design_rows(array((int) $job['id'])), 'record_id', 'id');
    }

    return array_values(array_filter($pending, function ($id) use ($viewer, $job, $lines, $pages, $need) {
        $by = ws_assist_approvals_of($lines, (int) $id);

        return !in_array((int) $viewer['id'], $by, true) && (count($by) < $need)
            && (($id > 0) || ws_assist_design_may($viewer, array('page_id' => (int) ($pages[$id] ?? 0), 'channel_id' => (int) $job['channel_id']), (int) $job['id']));
    }));
}

/**
 * A job started to wait: each chosen person who can decide on something of it
 * gets its line. One line a job: a job that waits again keeps the line it has,
 * but for a person whose line was settled and who is asked for what was
 * proposed after it; theirs is written anew.
 *
 * @param array $job ws_assist_jobs row, waiting
 * @return int[] who got a line
 */
function ws_assist_deciders_tell($job)
{
    $deciders = ws_assist_job_settings($job)['deciders'];

    if (($deciders['kind'] !== 'chosen') || !empty($job['trial']) || ((int) $job['message_id'] <= 0)) {
        return array();
    }

    $pending = ws_assist_decide_pending($job);
    $told = array();

    foreach ($pending ? ws_ai_viewers($deciders['ids']) : array() as $id => $viewer) {
        $mine = ws_assist_waits_on($viewer, $job, $pending);

        if (!$mine) {
            continue;
        }

        $line = db_item("SELECT id, created_at FROM ws_inbox WHERE user_id = '" . (int) $id . "' AND channel_id = '" . (int) $job['channel_id'] . "'
            AND kind = 'assist_decide' AND message_id = '" . (int) $job['message_id'] . "' ORDER BY id DESC LIMIT 1");

        if (is_array($line)) {
            if (ws_assist_proposed_before($mine, (int) $line['created_at'])) {
                continue;
            }

            ws_inbox_delete("id = '" . (int) $line['id'] . "'");
        }

        ws_notify((int) $id, 'assist_decide', array('channel_id' => (int) $job['channel_id'], 'message_id' => (int) $job['message_id'], 'actor_id' => 0, 'batch' => true));
        $told[] = (int) $id;
    }

    ws_push_batch_done(!empty($told));

    return $told;
}

/**
 * Was any of these proposals made by a moment?
 *
 * @param int[] $ids a page design's negative
 * @param int   $at
 * @return bool
 */
function ws_assist_proposed_before($ids, $at)
{
    $changes = array_filter($ids, function ($id) {
        return $id > 0;
    });
    $pages = array_map('abs', array_diff($ids, $changes));

    return ($changes && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE id IN (" . implode(',', $changes) . ") AND created_at <= '" . (int) $at . "'") > 0))
        || ($pages && ((int) db_value("SELECT COUNT(*) FROM design_proposals WHERE id IN (" . implode(',', $pages) . ") AND created_at <= '" . (int) $at . "'") > 0));
}

/**
 * Something of a job was decided: the line of each chosen person it asks for
 * nothing more is read, and a notice still queued for it is not sent.
 *
 * @param array $job ws_assist_jobs row
 */
function ws_assist_deciders_settled($job)
{
    $deciders = ws_assist_job_settings($job)['deciders'];

    if (($deciders['kind'] !== 'chosen') || ((int) $job['message_id'] <= 0)) {
        return;
    }

    $asked = array_map('intval', (array) db_values("SELECT DISTINCT user_id FROM ws_inbox
        WHERE user_id IN (" . implode(',', $deciders['ids']) . ") AND read_at = 0 AND kind = 'assist_decide' AND message_id = '" . (int) $job['message_id'] . "'"));

    if (!$asked) {
        return;
    }

    $pending = ws_assist_decide_pending($job);
    $over = array();

    foreach (ws_ai_viewers($asked) as $id => $viewer) {
        if (!ws_assist_waits_on($viewer, $job, $pending)) {
            $over[] = (int) $id;
        }
    }

    ws_inbox_settled(array('assist_decide'), 'message_id', (int) $job['message_id'], $over);
}

/**
 * How the proposals of a job were decided, from its log: who approved what
 * was applied, who refused, what the end of the decision time closed or
 * applied, and whether an approved one could not be written. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @param int     $need  ws_assist_approvals_need()
 * @return array approved (int[]), rejected (int[]), closed, applied (at the
 *               end of the time), failed (bool)
 */
function ws_assist_decided_by($lines, $need)
{
    $out = array('approved' => array(), 'rejected' => array(), 'closed' => 0, 'applied' => 0, 'failed' => false);
    $status = array();

    foreach ((array) $lines as $line) {
        $values = (array) ($line['values'] ?? array());
        $kind = (string) $line['kind'];

        if ($kind === 'declined') {
            $out['rejected'][] = (int) ($values['by'] ?? 0);
        } elseif ($kind === 'decided') {
            $out['closed'] += (int) ($values['closed'] ?? 0);
            $out['applied'] += (int) ($values['applied_on_close'] ?? 0);

            if (isset($values['status'])) {
                $status[isset($values['design']) ? -(int) $values['design'] : (int) ($values['change'] ?? 0)] = (string) $values['status'];
            }
        }
    }

    foreach ($status as $id => $became) {
        // Only a yes, or the end of the time, tries to write one.
        if (in_array($became, array('stale', 'failed'), true)) {
            $out['failed'] = true;
            continue;
        }

        $by = ws_assist_approvals_of($lines, $id);

        if ($by && (count($by) >= (int) $need) && in_array($became, array('applied', 'applying', 'undone'), true)) {
            $out['approved'] = array_merge($out['approved'], $by);
        }
    }

    $out['approved'] = array_values(array_unique(array_filter($out['approved'])));
    $out['rejected'] = array_values(array_unique(array_filter($out['rejected'])));

    return $out;
}

/**
 * The line of a job that waits for nobody any more, as an approval request's:
 * how it ended and who decided.
 *
 * @param array  $decided   ws_assist_decided_by()
 * @param bool   $all       "Everyone approves"
 * @param string $flow
 * @param int    $reader_id
 * @return array title, body, icon
 */
function ws_assist_decided_said($decided, $all, $flow, $reader_id)
{
    $names = function ($ids) {
        return implode(', ', array_filter(array_map('ws_person_name', $ids), 'strlen'));
    };
    $ways = array_keys(array_filter(array('approved' => $decided['approved'], 'rejected' => $decided['rejected'], 'applied' => $decided['applied'], 'closed' => $decided['closed'], 'failed' => $decided['failed'])));
    $titles = array(
        'approved' => 'Approved: {var:1}',
        'rejected' => 'Rejected: {var:1}',
        'applied'  => 'Applied: {var:1}',
        'closed'   => 'Closed without a decision: {var:1}',
        'failed'   => 'Not applied: {var:1}',
    );
    $one = (count($ways) === 1) ? $ways[0] : '';
    $body = array();

    if (($one === 'approved') || ($one === 'rejected')) {
        $answers = array_map(function ($id) use ($one) {
            return array('user_id' => $id, 'name' => ws_person_name($id), 'decision' => $one);
        }, $decided[$one]);

        // Where one of them is enough, two who approved are not everybody.
        if (!$all) {
            $answers[] = array('user_id' => 0, 'name' => '', 'decision' => 'pending');
        }

        $body[] = ws_approval_ended_said(array('outcome' => $one), $answers, $reader_id);
    } else {
        if ($decided['approved']) {
            $body[] = lang(array('string' => 'Approved by: {var:1}', 'vars' => $names($decided['approved'])));
        }

        if ($decided['rejected']) {
            $body[] = lang(array('string' => 'Rejected by: {var:1}', 'vars' => $names($decided['rejected'])));
        }
    }

    if ($decided['applied'] > 0) {
        $body[] = lang('Applied when the decision time ended');
    }

    if ($decided['closed'] > 0) {
        $body[] = lang('Closed unanswered.');
    }

    if ($decided['failed']) {
        $body[] = lang('It could not be applied.');
    }

    return array(
        'title' => lang(array('string' => $titles[$one] ?? 'Decided: {var:1}', 'vars' => $flow)),
        'body'  => $body ? implode(' · ', $body) : lang('Open it to see who decided.'),
        'icon'  => (($one === 'approved') || ($one === 'applied')) ? 'bi-patch-check' : 'bi-patch-exclamation',
    );
}

/**
 * The inbox line of a chosen person (ws_inbox_describe()): the flow, the
 * channel and how many proposals wait, never a record or a value, as the line
 * goes to phones too. settled: it asks its reader for nothing.
 *
 * @param array  $viewer
 * @param array  $row     ws_inbox row
 * @param string $channel the channel's name as the inbox writes it
 * @param string $base
 * @return array title, body, url, icon, settled
 */
function ws_assist_decide_describe($viewer, $row, $channel, $base)
{
    $job = ws_row_ahead('assist_card_job', (int) $row['message_id']);

    if (($job === false) && ((int) $row['message_id'] > 0) && ws_assist_ready()) {
        $job = db_item("SELECT * FROM ws_assist_jobs WHERE message_id = '" . (int) $row['message_id'] . "' LIMIT 1");
    }

    $out = array('url' => $base . 'workspace.php?channel=' . (int) $row['channel_id'] . '&message=' . (int) $row['message_id']);

    if (!is_array($job)) {
        return $out + array('title' => lang('Complete with an assistant'), 'body' => lang('That job could not be found.'), 'icon' => 'bi-patch-exclamation', 'settled' => true);
    }

    $config = json_decode((string) $job['config'], true);
    $flow = trim((string) ($config['flow_name'] ?? ''));
    $flow = ($flow !== '') ? $flow : lang('Complete with an assistant');
    $deciders = ws_assist_job_settings($job)['deciders'];
    // A job that ended has no proposal left to decide on.
    $pending = in_array((string) $job['status'], array('done', 'failed'), true) ? array() : ws_assist_decide_pending($job);
    $mine = $pending ? count(ws_assist_waits_on($viewer, $job, $pending)) : 0;

    if ($mine > 0) {
        return $out + array(
            'title' => lang('A flow waits for your decision'),
            'body'  => $flow . ' · ' . lang(array('string' => '{var:1} proposal{suffix:1} in {var:2}', 'vars' => array($mine, $channel), 'suffix' => array(($mine === 1) ? '' : 's'))),
            'icon'  => 'bi-patch-question',
        );
    }

    $lines = ws_assist_log_lines((string) $job['log']);

    if (!$pending) {
        return $out + array('settled' => true) + ws_assist_decided_said(ws_assist_decided_by($lines, ws_assist_approvals_need($deciders)), $deciders['need'] === 'all', $flow, (int) $viewer['id']);
    }

    // The reader approved all of it, or may no longer decide here.
    $left = array();
    $approved = false;

    foreach ($pending as $id) {
        $by = ws_assist_approvals_of($lines, $id);
        $approved = $approved || in_array((int) $viewer['id'], $by, true);
        $left = array_merge($left, array_diff($deciders['ids'], $by, array((int) $viewer['id'])));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    $waits = ws_assist_decide_waits_label(ws_assist_decide_waits($job, $pending));
    $left = array_filter(array_map('ws_person_name', array_unique($left)), 'strlen');
    $left = ($waits !== '') ? $waits : ($left ? lang(array('string' => 'Still waiting for: {var:1}', 'vars' => implode(', ', $left))) : lang('The others still have to answer.'));

    return $out + array(
        'title'   => $approved ? lang(array('string' => 'You approved: {var:1}', 'vars' => $flow)) : lang('A flow waits for a decision'),
        'body'    => $approved ? $left : $flow . ' · ' . $left,
        'icon'    => $approved ? 'bi-patch-check' : 'bi-patch-question',
        'settled' => true,
    );
}

/**
 * What waits in jobs for a person their boxes chose to decide, for the lists
 * that count what waits for somebody: the dashboard's Assistant card and
 * GET /workspace/my-day. A job that runs for the person themselves is left
 * out: both lists read its changes by who asked.
 *
 * @param array $viewer
 * @return array[] a job each, the newest first: job, changes (ws_ai_changes
 *                 ids), pages (how many page designs)
 */
function ws_assist_asked($viewer)
{
    $me = (int) $viewer['id'];

    if (($me <= 0) || !ws_assist_ready()) {
        return array();
    }

    $pages = pg_schema_has('design_proposals', 'request_id')
        ? " OR EXISTS (SELECT 1 FROM ws_ai_requests r JOIN design_proposals p ON p.request_id = r.id WHERE r.assist_job_id = j.id AND p.status = 'pending')" : '';
    $out = array();

    foreach ((array) db_items("SELECT j.id, j.actor_id, j.config FROM ws_assist_jobs j
        WHERE j.status IN ('waiting', 'stopped') AND j.trial = 0 AND j.message_id > 0 AND j.actor_id <> '" . $me . "' AND j.config LIKE '%\"chosen\"%'
        AND (EXISTS (SELECT 1 FROM ws_ai_changes c WHERE c.assist_job_id = j.id AND c.status = 'pending')" . $pages . ")
        ORDER BY j.id DESC LIMIT 200") as $row) {
        if (!in_array($me, ws_assist_job_settings($row)['deciders']['ids'], true)) {
            continue;
        }

        $job = ws_assist_job((int) $row['id']);
        $waits = $job ? ws_assist_waits_on($viewer, $job) : array();
        $changes = array_values(array_filter($waits, function ($id) {
            return $id > 0;
        }));

        if ($waits) {
            $out[] = array('job' => $job, 'changes' => $changes, 'pages' => count($waits) - count($changes));
        }
    }

    return $out;
}
