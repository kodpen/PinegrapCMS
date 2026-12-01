<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the module's single entry point.
 *
 * Channels where the team talks, tasks with owners and dates, and a planning
 * board that knows how much of each person's day is already spoken for. The
 * screens (workspace*.php), the panel's AJAX door (api.php, ws_* actions) and
 * the external API (includes/workspace/api.php) all load this file and nothing
 * else; it pulls in the rest of the module.
 *
 * Every file here holds functions only, so loading the module costs a parse
 * and nothing more. The panel's header and main menu load only frame.php,
 * which holds the functions they call; this file loads it too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/frame.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/people.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_icons.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_handles.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_feedback.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/highlights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_start_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_agents_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_app_setup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_activity_repo.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/conversation_timeline.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/person_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/person_status_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/person_status_brief.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/message_seen_agents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_memory_search.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_channel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_answers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/saved_replies.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_media.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calc.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/threads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/eras.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/pins.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/forward.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/message_refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/link_preview.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/customer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/customer_history.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/interact.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_again.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/poll_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/reminders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/followups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_work.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/meetings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/workdays.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/library.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/my_calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plans.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_plan_contact.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/roadmap_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_feed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/briefing.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_setup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_agent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tour.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/proposals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/quick_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_sources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_member.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_draft.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_events.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_chain_notice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_run_cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_row_get.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_failure_reason.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_rows_get.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_record_get.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_contact_group.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ai_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_agent_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_person.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mail_campaign.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_sms_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_whatsapp_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_conditions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_split.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_send_hours.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_leave.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_values.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_loops.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_trial.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_counts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_anchors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_no_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_web_start.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_mention.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_templates_saved.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_versions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_catalogue.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_quick.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_where.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_query.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_keys.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_lookup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_rollup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_retype.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_channel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen_bar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_starters.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_flow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_bin.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled_convert.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/timeline.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_group_shares.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_lock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/note_lock_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_enex.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_keep.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_html.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_notion.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_onenote.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/file_edits.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_templates_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_tables.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/canvas_binding_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/page_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board_rules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/open_items.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_guests.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/share_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/share_links_text.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/approval_agents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/acks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/voice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calls.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/call_lines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calls_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calls_background.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_reply.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_compose.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_signature.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_menu.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_away.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_forward.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_route.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_status.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_priority.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_check.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_suggest.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_triage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_pane.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_room.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/direct.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_phone.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_blocks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_rules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_drafts_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_later.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mail_remind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/nav.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');
