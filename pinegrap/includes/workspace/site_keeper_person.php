<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a signed-in administrator asks of the Site keeper: "Run
 * now" on a duty, and "Tell the keeper", one job in their own words inside
 * what a duty is allowed. Either is a start of the duty's own flow, so its
 * permission, its guards, the trial week and a run's ceiling hold as for any
 * wake; the keeper's share of the day does not, as the tokens count on the
 * person who pressed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');

/** The most characters of one order. */
define('WS_KEEPER_ORDER_MAX', 2000);

/**
 * Starts a duty now for a person: its own text, or the order they wrote.
 * The same token sent again finds the run it made.
 *
 * @param array|null $viewer
 * @param string     $key   the duty
 * @param mixed      $order '' for "Run now"
 * @param mixed      $token the client's own mark of this press, '' for none
 * @param int        $now
 * @return array ok, error, run_id
 */
function ws_keeper_run_for($viewer, $key, $order, $token, $now)
{
    $refuse = function ($error) {
        return array('ok' => false, 'error' => $error, 'run_id' => 0);
    };

    if (!ws_site_keeper_may($viewer)) {
        return $refuse(lang('Only an administrator sets up or changes the Site keeper.'));
    }

    if (!is_string($order) || (mb_strlen(trim($order)) > WS_KEEPER_ORDER_MAX)) {
        return $refuse(lang(array('string' => 'Write it in at most {var:1} characters.', 'vars' => WS_KEEPER_ORDER_MAX)));
    }

    if (!ws_site_keeper_viewer()) {
        return $refuse(lang('The Site keeper is paused or not allowed anything yet.'));
    }

    $flow = ws_site_keeper_live_flows()[(string) $key] ?? null;
    $anchor = $flow ? ws_flow_anchor((int) $flow['id']) : null;

    if (!$anchor) {
        return $refuse(lang('This duty is paused or no longer allowed.'));
    }

    $start_key = ws_flow_start_key(ws_flow_start_token_valid($token) ? $token : 'now.' . bin2hex(random_bytes(16)));
    $made = function () use ($flow, $start_key) {
        return (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND start_key = '" . e($start_key) . "'");
    };

    if ($made()) {
        return array('ok' => true, 'error' => '', 'run_id' => $made());
    }

    if (ws_site_keeper_works((int) $flow['id'], $now)) {
        return $refuse(lang('This duty is at work already. Try again when it has ended.'));
    }

    $went = ws_scheduled_execute((int) $anchor['id'], true, array('start_key' => $start_key, 'by_user' => (int) $viewer['id'], 'told' => trim($order)));
    $run_id = $made();

    if ($run_id) {
        return array('ok' => true, 'error' => '', 'run_id' => $run_id);
    }

    // Another press holds the row: no line was written for this one, and the
    // last one there tells of another start.
    if ($went === '') {
        return $refuse(in_array((string) $anchor['status'], array('active', 'paused', 'failed'), true) ? lang('This duty is at work already. Try again when it has ended.') : lang('The run could not be started.'));
    }

    // What stood in the way is the last line of the start's own row.
    $steps = json_decode((string) db_value("SELECT detail FROM ws_scheduled_runs WHERE action_id = '" . (int) $anchor['id'] . "' AND by_hand = 1 ORDER BY id DESC LIMIT 1"), true);
    $last = is_array($steps) ? end($steps) : null;
    $why = is_array($last) ? trim((string) ($last['text'] ?? '')) : '';

    return $refuse(($why !== '') ? $why : lang('The run could not be started.'));
}

/**
 * Who asked for the run a keeper's job belongs to, 0 for a wake of its own.
 *
 * @param array $job ws_assist_jobs row
 * @return int
 */
function ws_keeper_asked_by($job)
{
    if (!pg_user_id_is_keeper($job['actor_id'] ?? 0)) {
        return 0;
    }

    $run = ws_flow_run((int) ($job['run_id'] ?? 0));

    return $run ? max(0, (int) (ws_flow_run_context($run)['by_hand'] ?? 0)) : 0;
}

/**
 * The order a person wrote for a run, '' for none. It is the job's
 * instruction in the place of the duty's text, and no more than the duty is
 * allowed.
 *
 * @param array $job
 * @return string
 */
function ws_keeper_order_of($job)
{
    $run = ws_keeper_asked_by($job) ? ws_flow_run((int) $job['run_id']) : null;

    return $run ? (string) (ws_flow_run_context($run)['told'] ?? '') : '';
}

/**
 * Whether a run works for a person's order: it was given one, or a single wake
 * made it and the run that set the wake, however many wakes back, was given
 * one. Asked by the run, as one may end before it has a job.
 *
 * @param int $run_id ws_flow_runs.id
 * @return bool
 */
function ws_keeper_for_order($run_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_single_wakes.php');
    $seen = array();

    while (($run_id > 0) && !isset($seen[$run_id])) {
        $seen[$run_id] = true;
        $run = ws_flow_run($run_id);
        $context = $run ? ws_flow_run_context($run) : array();

        if (((int) ($context['by_hand'] ?? 0) > 0) && ((string) ($context['told'] ?? '') !== '')) {
            return true;
        }

        $woke = ws_site_keeper_wake_of($run_id);
        $run_id = $woke ? (int) db_value("SELECT j.run_id FROM ws_site_keeper_wakes w JOIN ws_assist_jobs j ON j.id = w.job_id WHERE w.id = '" . $woke['id'] . "'") : 0;
    }

    return false;
}

/**
 * The settings a job of a duty starts with where a person asked for the run:
 * who asked, and their order in the place of the duty's text. The values the
 * text was filled with go with it; everything else, the rights above all, is
 * the duty's. Pure.
 *
 * @param array $action  the box as the run filled it
 * @param array $context ws_flow_run_context()
 * @return array the box
 */
function ws_keeper_box_told($action, $context)
{
    if ((int) ($context['by_hand'] ?? 0) < 1) {
        return $action;
    }

    return ((string) ($context['told'] ?? '') !== '') ? array('instruction' => (string) $context['told'], 'values' => '') + $action : $action;
}

/**
 * The mark a request of a keeper's job carries where a person asked for it,
 * by which its tokens count on them (ws_assistant_use_sql()) and not on the
 * keeper's share (ws_keeper_spent()). Pure.
 *
 * @param int $user_id
 * @return string
 */
function ws_keeper_person_mark($user_id)
{
    return ((int) $user_id > 0) ? 'person:' . (int) $user_id : '';
}

/**
 * What a run is told of an order: that a person asked for it now, and when,
 * without who. The order itself is the job's instruction.
 *
 * @param array $job ws_assist_jobs row
 * @return string '' where nobody wrote one
 */
function ws_keeper_order_said($job)
{
    return (ws_keeper_order_of($job) === '') ? '' : "\n\n" . 'A person with the right to direct you asked for this now, on ' . date('Y-m-d', (int) $job['created_at']) . ', in the place of your duty\'s own text. It opens nothing the duty is not allowed.';
}
