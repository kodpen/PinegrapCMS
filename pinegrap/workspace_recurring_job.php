<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Scheduled job: repeating tasks. Hands out the copies of the workspace's
 * repeating tasks that have come due, to the same people, and reads again
 * the public holiday calendars not read for a day. The rules and the writing
 * live in includes/workspace/recurrence.php and workdays.php; this script
 * only decides who may start it.
 *
 * Runs from the job dispatcher, from a crontab line, or by hand from the
 * panel by a member of the team.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A background run (crontab, or the general job's dispatcher) has no user.
// Every other request is a web request and must come from a signed-in member
// of the team.
if (!pg_cron_is_background_run()) {
    $user = validate_user();
    $viewer = ws_viewer($user);

    if (!$viewer['member']) {
        exit();
    }
}

// Read by the render path (a custom form's send_to) of a page a scheduled
// e-mail action sends; a run from cron has no request, so init.php defined
// none and such a page stopped the job.
if (!defined('REQUEST_URL')) {
    define('REQUEST_URL', defined('PATH') ? PATH : '/');
}

$result = array('made' => 0, 'ended' => 0, 'failed' => 0);

// The module switched off is not a failure: the run is recorded so the
// scheduled-task health indicator stays green, and nothing else happens.
if (ws_enabled() && function_exists('ws_recurrence_run')) {
    $result = ws_recurrence_run();
}

// The public holiday calendars, one a run (includes/workspace/workdays.php).
if (ws_enabled() && function_exists('ws_holiday_feeds_tick')) {
    ws_holiday_feeds_tick();
}

// A person's tasks written to their own calendar, one person a run
// (includes/workspace/calendar_sync.php).
if (ws_enabled()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_sync.php');

    ws_calsync_tick();
}

// Requests to Claude that waited through a daily limit or a failed call, and
// runs that stopped answering.
if (ws_enabled() && function_exists('ws_claude_tick')) {
    ws_claude_tick();
}

// Requests to Pinegrap AI nobody's screen carried on, and the ones that
// stopped moving (includes/workspace/ai.php).
if (ws_enabled() && function_exists('ws_ai_job')) {
    ws_ai_job();
}

// What found every place for a waiting request taken: suggestions on new
// e-mail conversations and a job's rule (includes/workspace/ai_later.php).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_later.php');
ws_ai_later_round();

// Voice messages waiting to be written out that no upload carried on
// (includes/workspace/voice.php).
if (ws_enabled() && function_exists('ws_voice_job')) {
    ws_voice_job();
}

// Messages to MCP servers that are agents themselves, nobody's screen sent
// (includes/workspace/mcp_agent.php).
if (ws_enabled() && function_exists('ws_mcp_agent_job')) {
    ws_mcp_agent_job();
}

// Scheduled actions whose time has come (includes/workspace/scheduled.php),
// and the boxes of the flows' runs. The general job runs them on every tick
// as well; this covers a site that schedules this script on its own. Flows
// run with the Workspace off too (pg_flows_enabled()); the run is then
// theirs alone.
if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_scheduled_run')) {
    ws_scheduled_run(20, WS_FLOW_BUDGET_JOB);
}

// Runs of flows that ended more than 30 days ago, with their boxes
// (includes/workspace/flow_runs.php).
if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_flow_runs_sweep')) {
    ws_flow_runs_sweep();
}

// The starts of flows and scheduled actions that ended as long ago, with
// what they carried (includes/workspace/flow_anchors.php).
if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_flow_starts_sweep')) {
    ws_flow_starts_sweep();
}

// Flows whose start names a record that was deleted, told of once
// (includes/workspace/flow_start_gone.php).
if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_flow_starts_gone_look')) {
    ws_flow_starts_gone_look();
}

// Bulk changes a closed screen left half done (includes/workspace/bulk.php).
if (ws_enabled() && function_exists('ws_bulk_continue')) {
    ws_bulk_continue(20);
}

// Board imports a press began, a few batches of seconds each
// (includes/workspace/ai_board_kinds.php).
if (ws_enabled() && ws_ai_bk_import_waiting()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    ws_ai_bk_import_continue(6);
}

// Proposals whose write died after Apply took them: failed, so the card
// stops waiting (includes/workspace/changes.php).
if (ws_enabled() && function_exists('ws_change_sweep_stuck')) {
    ws_change_sweep_stuck(50);
}

// Proposals of assistants' jobs whose run was stopped, closed when their
// decision time ends (includes/workspace/assist_deciders_hold.php).
if ((ws_enabled() || pg_flows_enabled()) && function_exists('ws_assist_ready')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
    ws_assist_stopped_close(time());
}

// Concluded discussions whose time is up, deleted with what was said in
// them (includes/workspace/threads.php).
if (ws_enabled() && function_exists('ws_threads_purge')) {
    ws_threads_purge();
}

// Conversations with the assistants whose person's account is gone, left by a
// deletion before it took them or by one cut short
// (includes/fn/privacy_own_talks.php).
if (ws_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');
    pg_privacy_own_talks_sweep();
}

// What a removed Site keeper left, deleted for good after 30 days, with the
// Workspace off too (includes/workspace/site_keeper_removed.php).
if (ws_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_removed.php');
    ws_keeper_removed_sweep(time());
}

// Workflow table rows and tables binned longer than the Recycle Bin's
// days, deleted for good a few at a time (includes/workspace/wtable_bin.php).
// Data tables are on with the Workspace off too (pg_data_enabled()).
if ((ws_enabled() || pg_data_enabled()) && function_exists('ws_wtable_bin_purge')) {
    ws_wtable_bin_purge();
}

// Tasks binned longer than the Recycle Bin's days, deleted for good with
// their rows a few at a time; one with time on an invoice stays
// (includes/fn/ws_task_bin.php).
if (ws_enabled()) {
    ws_task_bin_purge();
}

// Guests' sessions 30 days after they ended (includes/workspace/guests.php).
if (function_exists('ws_guest_sessions_sweep')) {
    ws_guest_sessions_sweep();
}

// Applications' answers to a command's writer older than a day
// (includes/workspace/app_answers.php).
if (ws_enabled() && function_exists('ws_app_answers_sweep')) {
    ws_app_answers_sweep();
}

// Channel memory entries expired more than 30 days ago
// (includes/workspace/channel_memory.php).
if (ws_enabled() && function_exists('ws_memory_sweep')) {
    ws_memory_sweep();
}

// The Site keeper's notebook, cleaned once a week
// (includes/workspace/site_keeper_upkeep.php).
if (ws_enabled()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_upkeep.php');
    ws_keeper_upkeep(time());

    // Its mends of pages, looked back at after five days (site_keeper_mend.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_mend.php');
    ws_keeper_mends_look(time());
}

// Anonymous polls that take no more votes: who voted is no longer kept
// (includes/workspace/poll_anonymous.php).
if (ws_enabled() && function_exists('ws_polls_anonymous_sweep')) {
    ws_polls_anonymous_sweep();
}

// Share links that ended (expired or taken back) more than 30 days ago
// (includes/workspace/share_links.php).
if (ws_enabled() && function_exists('ws_share_links_sweep')) {
    ws_share_links_sweep();
}

// The HTML of mail that came in before it was kept, read again from its
// .eml while that is still there: before the sweep below deletes it
// (includes/workspace/mail.php).
if (ws_ready() && ws_mail_on() && function_exists('ws_mail_html_fill')) {
    ws_mail_html_fill();
}

// Blocked senders' mail past its 30 days, row and .eml together, before
// the .eml sweep below, which leaves blocked mail alone
// (includes/workspace/mail_blocks.php).
if (ws_enabled() && function_exists('ws_mail_block_sweep')) {
    ws_mail_block_sweep();
}

// Original .eml files of incoming mail past their 30 days
// (includes/workspace/mail.php).
if (ws_ready() && ws_mail_on() && function_exists('ws_mail_eml_sweep')) {
    ws_mail_eml_sweep();
}

// Task reminders whose time has come, and the tasks that went overdue; the
// general job looks on every tick as well (includes/workspace/reminders.php).
if (ws_enabled() && function_exists('ws_task_reminders_run')) {
    ws_task_reminders_run();
}

if (ws_enabled() && function_exists('ws_task_overdue_run')) {
    ws_task_overdue_run();
}

// Guests' links that ran out since the last look, a line each in their
// channel (includes/workspace/channel_tie_lines.php).
if (ws_enabled() && function_exists('ws_guest_links_ran_out_run')) {
    ws_guest_links_ran_out_run();
}

if (function_exists('pg_cron_ran')) {
    pg_cron_ran('workspace_recurring_job');
}

// The summary is for a person running the script by hand; under the general
// job's dispatcher printed text goes to the site log (pg_cron_dispatch_output()).
if ((php_sapi_name() === 'cli') && !defined('PG_CRON_DISPATCH')) {
    print 'repeating tasks: ' . (int) $result['made'] . ' handed out, ' . (int) $result['ended'] . ' ended, ' . (int) $result['failed'] . ' failed' . "\n";
} elseif (!pg_cron_is_background_run()) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result);
}
