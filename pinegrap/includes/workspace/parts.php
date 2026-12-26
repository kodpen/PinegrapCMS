<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the parts of the module a screen outside it loads to ask one
 * question of it.
 *
 * The whole module (bootstrap.php) is some 300 files. Without OPcache they
 * are compiled in every request and take about 50 MB of PHP's default 128,
 * so a screen that only wants to know whether the person may send a file to
 * a channel loads the three files that answer it.
 *
 * A part names its doors, the functions a caller may use, and the files they
 * need. tests/workspace_parts_test.php follows every call the doors make and
 * fails when a file is missing here. A caller that needs another function
 * adds it to the doors, or loads bootstrap.php; both can be loaded in the
 * same request, in either order.
 *
 * With a part loaded, function_exists() of one Workspace function says
 * nothing about another: ask for the function that is called.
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
 * The parts, each with its doors and its files of includes/workspace/ in
 * bootstrap.php's order. Pure.
 *
 * @return array part => array('doors' => string[], 'files' => string[])
 */
function ws_parts()
{
    return array(
        // Is the person in the Workspace, and their view of it.
        'member' => array(
            'doors' => array(
                'ws_ready', 'ws_enabled', 'ws_viewer',
            ),
            'files' => array(
                'access', 'frame',
            ),
        ),
        // The folder list: may the person send a file to a channel, and which
        // folder is the Workspace's own.
        'library' => array(
            'doors' => array(
                'ws_enabled', 'ws_rights', 'ws_library_workspace_folder',
            ),
            'files' => array(
                'access', 'files', 'library',
            ),
        ),
        // The dashboard: the greeting and its figures, and which Workspace
        // cards the person may have.
        'dashboard' => array(
            'doors' => array(
                'ws_enabled', 'ws_rights', 'ws_led_people', 'ws_notes_ready',
                'ws_mail_reads_ready', 'ws_home_greeting', 'ws_dashboard_signals',
                'ws_tasks_agent_out_sql', 'ws_task_live_sql',
            ),
            'files' => array(
                'access', 'frame', 'people', 'agent_channel', 'render', 'eras', 'tasks',
                'task_work', 'schedule', 'workdays', 'personal_ical', 'personal_plan_mail',
                'briefing', 'scheduled', 'home', 'task_time', 'approvals',
                'calls',
            ),
        ),
        // Can Pinegrap AI, a model assistant or Claude work on this site, and
        // why not. Asking one of them takes the whole module.
        'assistant' => array(
            'doors' => array(
                'ws_model_running', 'ws_model_agent_blocked', 'ws_ai_missing', 'ws_ai_config',
                'ws_ai_ready', 'ws_claude_ready', 'ws_claude_missing',
            ),
            'files' => array(
                'access', 'agents', 'messages', 'claude', 'ai', 'model_agents',
                'agent_activity', 'assistant_talk_think', 'assistant_talk_added', 'assistant_talk_cards', 'ai_files', 'ai_images',
            ),
        ),
        // What Connections shows of the assistants and MCP servers.
        'connections' => array(
            'doors' => array(
                'ws_ready', 'ws_model_agents', 'ws_mcp_servers', 'ws_mcp_catalogue_added',
                'ws_ai_ready', 'ws_claude_ready',
            ),
            'files' => array(
                'access', 'agents', 'messages', 'claude', 'ai', 'model_agents',
                'agent_activity', 'assistant_talk_think', 'assistant_talk_added', 'assistant_talk_cards', 'mcp', 'mcp_catalogue', 'ai_files',
                'ai_images',
            ),
        ),
        // The dashboard's Flows card.
        'flows_card' => array(
            'doors' => array(
                'ws_rights', 'ws_flows_ready', 'ws_flows_list', 'ws_approvals_live_join_sql',
                'ws_approvals_ready', 'ws_flow_approval_key', 'ws_flow_box_names',
                'ws_flow_effect_approval_id', 'ws_flow_graph_box_name', 'ws_flow_graph_node',
                'ws_flow_run_access', 'ws_flow_run_graph', 'ws_flow_run_steps',
                'ws_flow_share_manager', 'ws_flow_trigger_node',
            ),
            'files' => array(
                'access', 'frame', 'channel_memory', 'calc', 'eras', 'task_fields', 'labels',
                'changes', 'scheduled', 'flows', 'flow_member', 'flow_runs', 'steps',
                'flow_rows_get', 'flow_record_get', 'flow_records_find', 'flow_records', 'flow_contact_group',
                'flow_ai_box', 'flow_post_box', 'flow_agent_box', 'flow_assist_box',
                'assist_areas', 'assist_upkeep', 'assist_record_new', 'assist_list',
                'assist_outside', 'assist_second', 'flow_mail_campaign', 'flow_sms_box',
                'flow_whatsapp_box', 'flow_conditions', 'flow_split', 'flow_send_hours',
                'flow_leave', 'flow_variables', 'flow_set_variable', 'flow_values',
                'flow_loops', 'flow_anchors', 'flow_no_order', 'flow_web_start',
                'flow_mention', 'flow_shares', 'wtables', 'wtable_where', 'wtable_rollup',
                'approvals',
            ),
        ),
        // The general job's looks: is anything due? Its passes take the whole
        // module, loaded by job.php behind a look that says yes; only the link
        // previews run on the part.
        'job' => array(
            'doors' => array(
                'ws_ready', 'ws_enabled', 'ws_scheduled_due', 'ws_flows_ready',
                'ws_agent_wakes_due', 'ws_agent_waiting_due', 'ws_ref_sources_backfill_due',
                'ws_link_preview_due', 'ws_link_preview_run', 'ws_mail_send_orphans_due',
                'ws_mail_later_due',
            ),
            'files' => array(
                'access', 'frame', 'refs', 'agents', 'eras', 'link_preview', 'interact',
                'personal_plans', 'reminders', 'watch', 'scheduled', 'flows', 'flow_runs',
                'approvals', 'acks', 'mail_later', 'mail_remind', 'job_looks',
            ),
        ),
    );
}

/**
 * Loads one part of the module.
 *
 * @param string $part a key of ws_parts()
 * @return void
 */
function ws_part($part)
{
    foreach (ws_parts()[$part]['files'] as $file) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file . '.php');
    }
}
