<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the other half of the register (ai_parity.php): what gives
 * Claude each tool and each change kind of Pinegrap AI, which routes are no
 * MCP tool and why, and what only the Workspace screen does. A new tool, kind
 * or route kept off MCP gets one line here; tests/workspace_ai_parity_test.php
 * prints that line when it is missing. A route named here that is no MCP tool
 * is reached by a key or by the person's own session alone.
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
 * Each tool of Pinegrap AI (ws_ai_tool_names() and ws_ai_tool_groups()) =>
 * the route that gives Claude the same, "owed:<what a person would miss>"
 * or "left_out:<file under docs/memory>". A tool that reads many kinds
 * names one of the routes that do. Pure.
 *
 * @return string[]
 */
function ws_ai_parity_tools()
{
    return array(
        'answer'                   => 'workspace.claude.requests.answer',
        'fail'                     => 'workspace.claude.requests.fail',
        'load_tools'               => 'left_out:api/mcp-compact-list',
        'read_channel'             => 'workspace.channels.context',
        'read_task'                => 'workspace.tasks.get',
        'search_records'           => 'workspace.records.search',
        'read_record'              => 'workspace.claude.record',
        'propose_task'             => 'workspace.tasks.create',
        'propose_change'           => 'workspace.changes.propose',
        'match_product_pictures'   => 'workspace.changes.propose',
        'propose_bulk_change'      => 'workspace.changes.propose',
        'propose_scheduled_action' => 'workspace.flows.create',
        'propose_flow'             => 'workspace.flows.create',
        'read_flow'                => 'workspace.flows.get',
        'add_task_note'            => 'workspace.tasks.notes.create',
        'send_voice_message'       => 'workspace.messages.voice',
        'read_page'                => 'design.pages.get',
        'read_page_as_visitor'     => 'workspace.claude.requests.page_as_visitor',
        'read_aside'               => 'left_out:workspace/assistant-side-read',
        'search_web'               => 'left_out:workspace/pinegrap-ai-web-search',
        'read_web_page'            => 'left_out:workspace/pinegrap-ai-web-search',
        'page_set'                 => 'design.proposals.create',
        'page_replace'             => 'design.proposals.create',
        'page_insert'              => 'design.proposals.create',
        'page_remove'              => 'design.proposals.create',
        'page_css'                 => 'design.proposals.create',
        'page_rewrite'             => 'design.proposals.create',
        'replace_text_many'        => 'design.proposals.create',
        'page_details'             => 'pages.update',
        'design_details'           => 'left_out:designer/studio-assistant-design-routes',
        'find_components'          => 'left_out:designer/studio-assistant-design-routes',
        'place_component'          => 'left_out:designer/studio-assistant-design-routes',
        'find_collections'         => 'left_out:designer/studio-assistant-design-routes',
        'bind_list'                => 'left_out:designer/studio-assistant-design-routes',
        'move_to_variables'        => 'left_out:designer/studio-assistant-design-routes',
        'read_recipe'              => 'left_out:designer/studio-assistant-design-routes',
        'check_design'             => 'design.proposals.create',
        'add_site_part'            => 'left_out:designer/studio-assistant-design-routes',
        'add_form'                 => 'left_out:designer/studio-assistant-design-routes',
        'add_capability'           => 'left_out:designer/studio-assistant-design-routes',
        'place_photo'              => 'left_out:designer/studio-assistant-design-routes',
        'draw_illustration'        => 'left_out:designer/studio-assistant-design-routes',
        'add_folder'               => 'folders.create',
        'add_page'                 => 'design.pages.create',
        'draw_canvas'              => 'workspace.channels.canvases.create',
        'read_canvas'              => 'workspace.messages.canvas.get',
        'edit_canvas'              => 'workspace.messages.canvas.edit',
        'change_canvas'            => 'workspace.claude.requests.canvas',
        'read_3d_guide'            => 'workspace.claude.requests.drawing_guide',
        'draw_3d'                  => 'workspace.claude.requests.drawing_draft',
        'find_photos'              => 'workspace.canvas.photos',
        'make_live_page'           => 'workspace.channels.pages.create',
        'read_live_page'           => 'workspace.messages.page.get',
        'edit_live_page'           => 'workspace.messages.page.edit',
        'list_mail'                => 'workspace.mail_conversations.list',
        'read_mail_conversation'   => 'workspace.mail_conversations.get',
        'read_report'              => 'reports.sales',
        'read_site'                => 'orders.list',
        'read_module'              => 'erp.invoices.list',
        'read_memory'              => 'workspace.claude.requests.memory',
        'remember'                 => 'workspace.claude.requests.answer',
        'correct_memory'           => 'workspace.claude.requests.answer',
        'forget_memory'            => 'workspace.claude.requests.answer',
        'search_messages'          => 'workspace.search',
        'read_flow_runs'           => 'workspace.flow_runs.list',
        'list_waiting'             => 'workspace.my_day.get',
        'read_talk'                => 'workspace.claude.requests.talk',
        'read_card'                => 'workspace.claude.requests.talk.card',
        'search_past_talks'        => 'workspace.claude.requests.talk.past',
        'read_file'                => 'workspace.files.content',
        'view_image'               => 'workspace.files.content',
        'ask_page_design'          => 'workspace.claude.requests.page_design',
        'find_screen'              => 'workspace.screens.find',
        'find_post_homes'          => 'workspace.post_homes.list',
        'read_posts'               => 'forms.submissions',
        'draft_post'               => 'workspace.post_drafts.create',
        'pin_message'              => 'workspace.messages.pin',
        'unpin_message'            => 'workspace.messages.pin',
        'edit_message'             => 'workspace.messages.update',
        'delete_message'           => 'workspace.messages.delete',
        'react_message'            => 'workspace.messages.react',
        'post_message'             => 'workspace.messages.create',
        'set_channel_summary'      => 'workspace.channels.summary',
        'set_channel_topic'        => 'workspace.channels.update',
        'fill_screen'              => 'workspace.screen.fill',
        'look_at_screen'           => 'workspace.claude.requests.screen',
        'read_my_plans'            => 'workspace.personal_plans.list',
        'draft_feedback'           => 'workspace.claude.requests.feedback',
        'ask_person'               => 'workspace.claude.requests.questions',
        'ask_to_watch_screen'      => 'workspace.claude.requests.questions',
        'read_ai_allowance'        => 'workspace.ai_allowance.get',
        'draw_picture'             => 'workspace.claude.requests.picture',
        'make_video'               => 'left_out:api/api-makes-media',
        'write_document'           => 'workspace.claude.requests.document',
    );
}

/**
 * Each kind of ws_change_types() => the route that gives Claude the same,
 * "owed:..." or "left_out:..." as above. A kind without a route of its own
 * names workspace.changes.propose, which takes every kind but the ones
 * ws_proposal_closed_change() refuses. Pure.
 *
 * @return string[]
 */
function ws_ai_parity_kinds()
{
    return array(
        'channel_file'         => 'workspace.files.create',
        'message_file'         => 'workspace.messages.file.replace',
        'message_mark'         => 'workspace.messages.mark',
        'message_task'         => 'workspace.messages.item_task',
        'approval'             => 'workspace.approvals.create',
        'task'                 => 'workspace.tasks.update',
        'task_note_edit'       => 'workspace.tasks.notes.update',
        'task_restore'         => 'workspace.tasks.restore',
        'task_copy'            => 'workspace.tasks.duplicate',
        'task_item'            => 'workspace.tasks.item_task',
        'task_file'            => 'workspace.tasks.files.create',
        'task_repeat'          => 'workspace.tasks.recurrence.set',
        'task_handover'        => 'workspace.tasks.delegate',
        'task_time'            => 'workspace.tasks.time.create',
        'task_timer'           => 'workspace.tasks.timer.start',
        'board_column'         => 'workspace.channels.columns.create',
        'board_field'          => 'workspace.channels.task_fields.create',
        'board_import'         => 'workspace.board_imports.create',
        'note'                 => 'workspace.notes.create',
        'note_keep'            => 'workspace.notes.delete',
        'note_copy'            => 'workspace.notes.copy_mine',
        'note_word'            => 'workspace.notes.word.send',
        'channel_note'         => 'workspace.channels.notes.create',
        'channel_message'      => 'workspace.messages.create',
        'note_group'           => 'workspace.note_groups.create',
        'plan_item'            => 'workspace.plan_items.create',
        'own_status'           => 'workspace.status.set',
        'own_quiet_hours'      => 'workspace.quiet_hours.set',
        'own_plan'             => 'workspace.personal_plans.create',
        'page_times'           => 'design.pages.update',
        'page_restore'         => 'design.revisions.restore',
        'bundle_publish'       => 'design.bundles.publish',
        'ad'                   => 'design.ads.create',
        'ad_region'            => 'design.ad_regions.create',
        'auto_dialog'          => 'design.auto_dialogs.create',
        'common_region'        => 'design.common_regions.create',
        'campaign'             => 'campaigns.create',
        'contact_group'        => 'contact_groups.create',
        'group_members'        => 'contact_groups.members_update',
        'translation'          => 'translations.write',
        'glossary_term'        => 'translations.glossary.save',
        'translation_update'   => 'translations.updates.start',
        'table_row'            => 'workspace.table_rows.create',
        'file'                 => 'files.update',
        'flow_state'           => 'workspace.flows.pause',
        'keeper_rhythm'        => 'workspace.changes.propose',
        'mail_state'           => 'workspace.mail_conversations.update',
        'mail_reply'           => 'workspace.mail_conversations.reply',
        'memory'               => 'workspace.memory.create',
        'memory_record'        => 'workspace.memory.mine.create',
        'product'              => 'products.update',
        'stock'                => 'inventory.write',
        'product_group'        => 'product_groups.create',
        'variant_set'          => 'product_groups.variant_sets_create',
        'product_attribute'    => 'product_attributes.create',
        'order'                => 'orders.update',
        'return'               => 'returns.update',
        'cart_quote'           => 'cart_quotes.create',
        'contact'              => 'customers.update',
        'commission'           => 'commissions.update',
        'subscription'         => 'customers.subscriptions.skip',
        'gift_card'            => 'gift_cards.create',
        'offer'                => 'offers.create',
        'shipping_method'      => 'store.shipping_methods.create',
        'shipping_zone'        => 'store.zones.create',
        'tax_zone'             => 'store.tax_zones.create',
        'country'              => 'store.countries.create',
        'state'                => 'store.states.create',
        'arrival_date'         => 'store.arrival_dates.create',
        'ship_date_adjustment' => 'store.ship_date_adjustments.create',
        'verified_address'     => 'store.verified_addresses.create',
        'referral_source'      => 'store.referral_sources.create',
        'currency'             => 'store.currencies.create',
        'exchange_rates'       => 'store.currencies.rates',
        'erp_account'          => 'erp.accounts.create',
        'erp_quote'            => 'erp.quotes.create',
        'erp_invoice'          => 'erp.invoices.create',
        'erp_make'             => 'erp.makes.create',
        'review_date'          => 'content_review.update',
        'page'                 => 'pages.update',
        'folder'               => 'folders.create',
        'menu_item'            => 'menus.items.create',
        'comment'              => 'comments.update',
        'short_link'           => 'short_links.create',
        'form'                 => 'forms.submission_update',
        'calendar_event'       => 'calendars.event_create',
        'calendar'             => 'calendars.create',
        'event_location'       => 'calendars.location_create',
        'calendar_day'         => 'left_out:commerce/calendar-close-day-proposed',
        'booking'              => 'bookings.create',
        'booking_room'         => 'bookings.resources.create',
        'booking_needs'        => 'bookings.services.needs',
        'user'                 => 'left_out:plans/assistant-reach-settings',
        'setting'              => 'left_out:plans/assistant-reach-settings',
        'maintenance_page'     => 'left_out:workspace/change-kind-maintenance-page',
        'channel'              => 'workspace.channels.summary',
        'task_note'            => 'workspace.tasks.notes.create',
        'board_statuses'       => 'workspace.channels.columns.update',
        'page_text'            => 'design.proposals.create',
        'form_new'             => 'workspace.changes.propose',
        'record_new'           => 'forms.submission_create',
        'product_new'          => 'products.create',
        'page_new'             => 'design.pages.create',
        'page_publish'         => 'workspace.changes.propose',
        'record_translation'   => 'translations.write',
        'record_review_date'   => 'content_review.update',
        'redirect'             => 'short_links.create',
    );
}

/**
 * The routes that are no MCP tool for a sign-in connection => the file
 * under docs/memory with the reason, or "owed:..." where none is written.
 * An entry ending in ".*" holds every id under that prefix. Every other
 * write route is a tool; a "_post" twin never is, as a tool call needs no
 * second address. Pure.
 *
 * @return string[]
 */
function ws_ai_parity_off_mcp()
{
    return array(
        'auth.*'                                      => 'api/api-mcp-server',
        'push.*'                                      => 'api/api-mcp-server',
        // Its token travels in a header no MCP client sends, and a shopper's
        // consent for one does not exist yet.
        'storefront.cart.*'                           => 'api/api-storefront-cart',
        'storefront.payment_methods'                  => 'api/api-storefront-checkout-totals',
        'storefront.checkout.*'                       => 'api/api-storefront-checkout',
        'storefront.*'                                => 'api/api-storefront-customer-token',
        'batch'                                       => 'api/api-batch-reads',
        'design.prototype_links.create'               => 'api/api-mcp-no-tool-routes',
        'design.prototype_links.revoke'               => 'api/api-mcp-no-tool-routes',
        'translations.jobs.*'                         => 'api/api-mcp-no-tool-routes',
        'workspace.claude.*'                          => 'api/api-mcp-no-tool-routes',
        'workspace.agent_requests.*'                  => 'api/mcp-agent-own-tools',
        'workspace.agent_door.set'                    => 'api/mcp-agent-own-tools',
        'workspace.agent_wake.*'                      => 'api/mcp-agent-own-tools',
        'workspace.agent_report.*'                    => 'api/mcp-agent-own-tools',
        'workspace.agent_keeper.*'                    => 'api/mcp-agent-own-tools',
        'workspace.channels.agents.wake'              => 'api/workspace-channel-agent-wake-api',
        'workspace.messages.agent_feedback'           => 'workspace/workspace-api-callers',
        'workspace.commands.register'                 => 'workspace/workspace-app-commands',
        'workspace.commands.delete'                   => 'workspace/workspace-app-commands',
        'workspace.commands.answer'                   => 'workspace/workspace-app-commands',
        'workspace.commands.run'                      => 'workspace/workspace-command-api',
        'workspace.mcp_servers.*'                     => 'workspace/workspace-mcp-servers-api',
        'workspace.assist_jobs.stop'                  => 'workspace/workspace-api-flow-templates-person-actions',
        'workspace.assist_jobs.answer'                => 'workspace/workspace-api-flow-templates-person-actions',
        'workspace.assist_jobs.undo'                  => 'workspace/workspace-api-flow-templates-person-actions',
        'workspace.channels.switches'                 => 'workspace/workspace-api-channel-settings',
        'workspace.channels.notify'                   => 'api/channel-api-differences',
        'workspace.channels.prefs'                    => 'api/channel-api-differences',
        'workspace.channels.read_all'                 => 'workspace/workspace-api-own-marks',
        'workspace.channels.kind'                     => 'api/channel-api-not-built',
        'workspace.channels.join'                     => 'api/channel-api-not-built',
        'workspace.channels.clear'                    => 'api/channel-api-not-built',
        'workspace.channels.eras.rename'              => 'workspace/workspace-api-channel-access',
        'workspace.checkins.answer'                   => 'api/workspace-api-status-checkins',
        'workspace.approvals.decide'                  => 'api/api-mcp-no-tool-routes',
        'workspace.changes.apply'                     => 'api/api-mcp-no-tool-routes',
        'workspace.changes.dismiss'                   => 'api/api-mcp-no-tool-routes',
        'workspace.changes.undo'                      => 'api/api-mcp-no-tool-routes',
        'workspace.messages.hide'                     => 'workspace/workspace-api-callers',
        'workspace.messages.pin_close'                => 'api/channel-api-differences',
        'workspace.messages.highlights.set'           => 'api/api-workspace-highlights',
        'workspace.highlights.note'                   => 'api/api-workspace-highlights',
        'workspace.highlights.delete_post'            => 'api/api-workspace-highlights',
        'workspace.messages.link_preview.delete_post' => 'workspace/workspace-api-own-marks',
        'workspace.messages.file.replace'             => 'api/workspace-message-file-api',
        'workspace.messages.file.office.replace'      => 'api/workspace-office-file-writes-api',
        'workspace.threads.join'                      => 'workspace/workspace-api-callers',
        'workspace.threads.leave'                     => 'workspace/discussion-leave-by-application',
        'workspace.threads.follow'                    => 'workspace/workspace-discussion-follow-screen',
        'workspace.scheduled_messages.create'         => 'workspace/workspace-api-callers',
        'workspace.scheduled_messages.update'         => 'api/workspace-api-scheduled-message-changes',
        'workspace.scheduled_messages.send'           => 'api/workspace-api-scheduled-message-changes',
        'workspace.directs.open'                      => 'api/api-workspace-directs',
        'workspace.saved_replies.delete'              => 'workspace/workspace-saved-replies',
        'workspace.polls.vote'                        => 'workspace/workspace-api-callers',
        'workspace.polls.close'                       => 'workspace/workspace-api-callers',
        'workspace.polls.update'                      => 'workspace/workspace-api-callers',
        'workspace.polls.withdraw'                    => 'workspace/workspace-api-callers',
        'workspace.polls.again'                       => 'workspace/workspace-api-callers',
        'workspace.board_imports.*'                   => 'workspace/workspace-board-import-api',
        'workspace.notes.channel_edit'                => 'api/api-mcp-no-tool-routes',
        'workspace.personal_plans.delete'             => 'workspace/workspace-personal-plans-api',
        'workspace.quiet_hours.set'                   => 'api/api-workspace-quiet-hours',
        'workspace.meeting_link.meeting_url.set'      => 'workspace/workspace-api-own-marks',
        'workspace.meeting_link.short.set'            => 'workspace/workspace-api-own-marks',
        'workspace.meeting_link.short.delete_post'    => 'workspace/workspace-api-own-marks',
        'workspace.tables.home'                       => 'api/api-mcp-no-tool-routes',
        'workspace.tables.delete'                     => 'workspace/workflow-tables-api',
        'workspace.tables.restore'                    => 'api/api-mcp-no-tool-routes',
        'workspace.table_columns.delete'              => 'workspace/workflow-tables-api',
        'workspace.table_rows.purge'                  => 'api/channel-api-not-built',
        'workspace.table_shares.set'                  => 'workspace/workflow-tables-api',
        'workspace.table_shares.delete'               => 'workspace/workflow-tables-api',
        'workspace.tables.site_access_set'            => 'workspace/data-site-access-api',
        'workspace.canvases.undo'                     => 'api/workspace-canvas-versions-api',
        'workspace.mail_away.set'                     => 'workspace/mail-api-triage',
        'workspace.mail_signature.set'                => 'api/api-mcp-no-tool-routes',
        'workspace.flows.publish'                     => 'workspace/workspace-api-callers',
        'workspace.flows.resume'                      => 'workspace/workspace-flows-versions',
        'workspace.flow_shares.set'                   => 'workspace/workspace-flows-shares',
        'workspace.flow_shares.delete'                => 'workspace/workspace-flows-shares',
        'workspace.flow_runs.start'                   => 'workspace/workspace-api-callers',
        'workspace.flow_runs.cancel'                  => 'workspace/workspace-api-callers',
        'workspace.flow_runs.now'                     => 'api/api-mcp-no-tool-routes',
        'workspace.flows.web_address_renew'           => 'api/api-mcp-no-tool-routes',
        'workspace.flow_runs.step_retry'              => 'workspace/workspace-flows-retry-skip',
        'workspace.flow_runs.step_skip'               => 'workspace/workspace-flows-retry-skip',
    );
}

/**
 * What the Workspace screen alone does: the actions of ws_handle_action()
 * (actions.php) that write and that no change kind and no route reaches =>
 * "owed:..." or "left_out:...". Kept by hand. Pure.
 *
 * @return string[]
 */
function ws_ai_parity_screen_actions()
{
    return array(
        'ws_task_move'                  => 'owed:a repeating task\'s later copies moved with it, or a task moved with its length kept; dates alone are the task\'s own fields',
        'ws_task_place'                 => 'owed:a task put between two others in its column of the board',
        'ws_task_approval_create'       => 'owed:an approval asked for about a task',
        'ws_task_time_invoice'          => 'owed:a channel\'s logged time put on an invoice',
        'ws_task_time_unlink'           => 'owed:logged time taken off its invoice',
        'ws_time_rates_save'            => 'left_out:workspace/hours-stored-rates',
        'ws_task_purge'                 => 'left_out:workspace/workspace-api-task-bin',
        'ws_meeting_note'               => 'owed:a meeting\'s note opened from the meeting',
        'ws_meeting_transfer'           => 'owed:a meeting note\'s decisions and action items brought into the channel',
        'ws_note_from_message'          => 'owed:a note made out of a message',
        'ws_note_share'                 => 'left_out:workspace/workspace-note-groups-api',
        'ws_note_unshare'               => 'left_out:workspace/workspace-note-groups-api',
        'ws_note_group_share'           => 'left_out:workspace/workspace-note-groups-api',
        'ws_note_group_unshare'         => 'left_out:workspace/workspace-note-groups-api',
        'ws_note_group_take_out'        => 'left_out:workspace/workspace-note-groups-api',
        'ws_note_lock_setup'            => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_open'             => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_now'              => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_change'           => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_time'             => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_off'              => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_code'             => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_lock_note'             => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_group_lock'            => 'left_out:workspace/workspace-note-lock-readers',
        'ws_note_menu_pin'              => 'owed:My Notes or E-mails put into the main menu, or taken out',
        'ws_mail_menu_pin'              => 'owed:My Notes or E-mails put into the main menu, or taken out',
        'ws_note_file'                  => 'owed:a file or a picture put into a note',
        'ws_channel_board_rule_set'     => 'owed:a ready rule of a board switched on or off',
        'ws_scheduled_status'           => 'owed:an older scheduled action paused, resumed or ended',
        'ws_scheduled_run_now'          => 'owed:an older scheduled action run now',
        'ws_channel_audit'              => 'left_out:api/channel-api-not-built',
        'ws_template_from_channel'      => 'left_out:api/channel-api-not-built',
        'ws_channel_share'              => 'left_out:api/channel-api-not-built',
        'ws_share_relink'               => 'left_out:api/channel-api-not-built',
        'ws_share_end'                  => 'left_out:api/channel-api-not-built',
        'ws_guest_start'                => 'left_out:api/channel-api-not-built',
        'ws_guest_relink'               => 'left_out:api/channel-api-not-built',
        'ws_guest_end'                  => 'left_out:api/channel-api-not-built',
        'ws_approval_guest_resend'      => 'left_out:api/channel-api-not-built',
        'ws_approval_guests_send'       => 'left_out:workspace/approval-guests-wait-send',
        'ws_page_consent'               => 'left_out:api/channel-api-not-built',
        'ws_sms_reply'                  => 'owed:an answer sent by SMS',
        'ws_mail_resend'                => 'owed:an e-mail that was not sent, sent again',
        'ws_mail_later_send'            => 'owed:an e-mail that waits for its time sent now',
        'ws_mail_unblock'               => 'owed:a blocked sender allowed again',
        'ws_mail_read_all'              => 'owed:every e-mail of the list marked read',
        'ws_mail_check'                 => 'owed:the mailboxes checked for new mail now',
        'ws_personal_plan_steps_save'   => 'owed:the steps of a plan\'s roadmap written or ticked',
        'ws_personal_plan_step_task'    => 'owed:a step of a plan\'s roadmap made a task',
        'ws_personal_plan_contact_save' => 'owed:the customer of a plan chosen',
        'ws_roadmap_template_save'      => 'left_out:workspace/workspace-roadmap-templates',
        'ws_roadmap_template_delete'    => 'left_out:workspace/workspace-roadmap-templates',
        'ws_call_start'                 => 'left_out:workspace/calls-server',
        'ws_call_join'                  => 'left_out:workspace/calls-server',
        'ws_call_leave'                 => 'left_out:workspace/calls-server',
        'ws_call_end'                   => 'left_out:workspace/calls-server',
        'ws_call_decline'               => 'left_out:workspace/calls-server',
        'ws_talk_compress'              => 'owed:a talk with an assistant compressed, begun anew, or given its limit',
        'ws_talk_new'                   => 'owed:a talk with an assistant compressed, begun anew, or given its limit',
        'ws_talk_limit'                 => 'owed:a talk with an assistant compressed, begun anew, or given its limit',
        'ws_talk_memory_choose'         => 'owed:what a talk remembers chosen',
        'ws_ai_draft_accept'            => 'left_out:workspace/workspace-api-callers',
        'ws_ai_draft_dismiss'           => 'left_out:workspace/workspace-api-callers',
        'ws_assist_change_edit'         => 'left_out:workspace/workspace-api-callers',
        'ws_assist_rule_add'            => 'owed:a rule offered on a job\'s card kept for the next runs',
        'ws_mcp_connect'                => 'left_out:workspace/workspace-mcp-servers-api',
        'ws_mcp_disconnect_me'          => 'left_out:workspace/workspace-mcp-servers-api',
    );
}

/**
 * Whether a write route is an MCP tool: "tool", "twin" (the second address
 * of a route), or its value in ws_ai_parity_off_mcp(). Pure.
 *
 * @param string $id a route id
 * @return string
 */
function ws_ai_parity_mcp_of($id)
{
    $off = ws_ai_parity_off_mcp();
    $id = (string) $id;

    if (isset($off[$id])) {
        return $off[$id];
    }

    foreach ($off as $entry => $value) {
        if ((substr($entry, -2) === '.*') && (strpos($id, substr($entry, 0, -1)) === 0)) {
            return $value;
        }
    }

    return (substr($id, -5) === '_post') ? 'twin' : 'tool';
}
