<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the register of what Claude and an application agent reach
 * against what Pinegrap AI has. Each family holds route ids of the Site API
 * (api_all_routes() and the modules' routes), the Pinegrap AI tools that do
 * its work, and either the step that brings what is missing or the reason
 * it is not given. The channel's tools (ws_channel_tools()) are families of
 * their own, read from that list. tests/workspace_ai_parity_test.php holds
 * every route to one family, so a route added later fails until placed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

/**
 * Why a family is not given to Pinegrap AI: key => the sentence its line
 * says (an English key of the language file). Pure.
 *
 * @return string[]
 */
function ws_ai_parity_reasons()
{
    return array(
        'security' => 'Not given: staff and security settings. An application key\'s permissions decide them, never an assistant.',
        'plumbing' => 'Not given: the plumbing of an outside agent or of the Site API itself.',
        'people'   => 'Not given: only people answer an agent question; Pinegrap AI answers or proposes within its turn.',
    );
}

/**
 * The families. Each: label (an English key of the language file), area
 * (inputs, workspace, store, content, not_given), routes (route ids; one
 * ending in ".*" holds every id under that prefix, and a route belongs to
 * the family of its longest matching entry), tools (names of
 * ws_ai_tool_names() or of a group of ws_ai_tool_groups()), step (the plan step that brings what is missing, ''
 * when nothing is) and not_for (a key of ws_ai_parity_reasons(), '' when
 * given). A family with writes lists each of its write routes (every
 * method but GET) against the tool that does that write ("propose_change:
 * <kind>" names the change kind), the step that owes it, or "left_out:<file>"
 * for one not given on purpose, with the decision's file in
 * docs/memory/workflow (ws_ai_parity_left_out()); its step is then
 * read from that list (ws_ai_parity_writes_step()). A family with
 * channel_tool reads its routes, tools and not_for from ws_channel_tools().
 * Pure.
 *
 * @return array[] key => family
 */
function ws_ai_parity()
{
    $families = array(
        // ── Inputs ──
        'images' => array(
            'label'  => 'Pictures in a request',
            'area'   => 'inputs',
            'routes' => array(),
            'tools'  => array('view_image'),
            'step'   => '',
        ),
        'files' => array(
            'label'  => 'Files and PDFs',
            'area'   => 'inputs',
            'routes' => array('workspace.files.*', 'workspace.messages.file.*', 'workspace.channels.files.list', 'workspace.channels.library_files.create', 'workspace.channels.office_files.create'),
            'tools'  => array('read_file', 'propose_change'),
            'writes' => array(
                'workspace.files.create'                  => 'propose_change:channel_file',
                'workspace.channels.library_files.create' => 'propose_change:channel_file',
                'workspace.channels.office_files.create'  => 'propose_change:channel_file',
                'workspace.messages.file.replace'         => 'propose_change:message_file',
                'workspace.messages.file.office.edit'     => 'propose_change:message_file',
                'workspace.messages.file.office.replace'  => 'propose_change:message_file',
                'workspace.messages.file.office.copy'     => 'propose_change:message_file',
            ),
        ),
        'voice' => array('channel_tool' => 'voice', 'label' => 'Voice message', 'area' => 'inputs', 'step' => ''),
        'screen' => array('label' => 'Looking at the screen again', 'area' => 'inputs', 'routes' => array('workspace.claude.requests.screen'), 'tools' => array('look_at_screen'), 'step' => ''),

        // ── Workspace ──
        'messages' => array(
            'label'  => 'Messages, discussions and replies',
            'area'   => 'workspace',
            'routes' => array('workspace.messages.*', 'workspace.threads.*', 'workspace.directs.*', 'workspace.saved_replies.*', 'workspace.scheduled_messages.*', 'workspace.labels.*', 'workspace.highlights.*', 'workspace.inbox.*', 'workspace.sync', 'workspace.search', 'workspace.refs.get', 'workspace.blocks.*', 'notifications.*'),
            'tools'  => array('read_channel', 'search_messages', 'read_talk', 'answer', 'post_message', 'edit_message', 'delete_message', 'react_message'),
            'step'   => '',
        ),
        'talk' => array(
            'label'  => 'The talk: documents, cards read back, the work list and link buttons',
            'area'   => 'workspace',
            'routes' => array('workspace.claude.requests.talk', 'workspace.claude.requests.talk.card', 'workspace.claude.requests.document', 'workspace.claude.requests.work'),
            'tools'  => array('read_talk', 'read_card', 'write_document'),
            'step'   => '',
        ),
        'pins' => array(
            'label'  => 'Pins',
            'area'   => 'workspace',
            'routes' => array('workspace.messages.pin', 'workspace.messages.pin_close', 'workspace.claude.requests.channel'),
            'tools'  => array('pin_message', 'unpin_message'),
            'step'   => '',
        ),
        'channels' => array(
            'label'  => 'Channels, channel groups and approvals',
            'area'   => 'workspace',
            'routes' => array('workspace.channels.*', 'workspace.channel_groups.*', 'workspace.approvals.*', 'workspace.decisions.*', 'workspace.checkins.*', 'workspace.templates.*', 'workspace.share_links.*'),
            'tools'  => array('read_channel', 'set_channel_summary', 'set_channel_topic'),
            'step'   => '',
        ),
        'question' => array('channel_tool' => 'question', 'label' => 'Agent question', 'area' => 'workspace', 'routes' => array('workspace.polls.*'), 'step' => '', 'not_for' => 'people'),
        'tasks' => array(
            'label'  => 'Tasks and boards',
            'area'   => 'workspace',
            'routes' => array('workspace.tasks.*', 'workspace.channels.task_fields.*', 'workspace.channels.columns.*', 'workspace.channels.board.get', 'workspace.board_imports.*'),
            'tools'  => array('read_task', 'read_module', 'propose_task', 'add_task_note', 'list_waiting', 'propose_change'),
            'writes' => array(
                'workspace.tasks.create'                   => 'propose_change:task',
                'workspace.tasks.update'                   => 'propose_change:task',
                'workspace.tasks.complete'                 => 'propose_change:task',
                'workspace.tasks.delete'                   => 'propose_change:task',
                'workspace.tasks.delete_post'              => 'propose_change:task',
                'workspace.tasks.changes.propose'          => 'propose_change',
                'workspace.tasks.notes.create'             => 'add_task_note',
                'workspace.tasks.notes.update'             => 'propose_change:task_note_edit',
                'workspace.tasks.notes.delete'             => 'propose_change:task_note_edit',
                'workspace.tasks.notes.delete_post'        => 'propose_change:task_note_edit',
                'workspace.tasks.restore'                  => 'propose_change:task_restore',
                'workspace.tasks.duplicate'                => 'propose_change:task_copy',
                'workspace.tasks.check'                    => 'propose_change:task',
                'workspace.tasks.items.create'             => 'propose_change:task',
                'workspace.tasks.item_task'                => 'propose_change:task_item',
                'workspace.tasks.column.set'               => 'propose_change:task',
                'workspace.tasks.labels.set'               => 'propose_change:task',
                'workspace.tasks.cover'                    => 'propose_change:task',
                'workspace.tasks.files.create'             => 'propose_change:task_file',
                'workspace.tasks.recurrence.set'           => 'propose_change:task_repeat',
                'workspace.tasks.recurrence.end'           => 'propose_change:task_repeat',
                'workspace.tasks.delegate'                 => 'propose_change:task_handover',
                'workspace.tasks.delegate_stop'            => 'propose_change:task_handover',
                'workspace.tasks.time.create'              => 'propose_change:task_time',
                'workspace.tasks.time.update'              => 'propose_change:task_time',
                'workspace.tasks.time.delete'              => 'propose_change:task_time',
                'workspace.tasks.time.delete_post'         => 'propose_change:task_time',
                'workspace.tasks.timer.start'              => 'propose_change:task_timer',
                'workspace.tasks.timer.stop'               => 'propose_change:task_timer',
                'workspace.channels.columns.create'        => 'propose_change:board_column',
                'workspace.channels.columns.update'        => 'propose_change:board_column',
                'workspace.channels.columns.move'          => 'propose_change:board_column',
                'workspace.channels.columns.delete'        => 'propose_change:board_column',
                'workspace.channels.task_fields.create'    => 'propose_change:board_field',
                'workspace.channels.task_fields.update'    => 'propose_change:board_field',
                'workspace.channels.task_fields.move'      => 'propose_change:board_field',
                'workspace.channels.task_fields.delete'    => 'propose_change:board_field',
                'workspace.board_imports.create'           => 'propose_change:board_import',
                'workspace.board_imports.run'              => 'propose_change:board_import',
            ),
        ),
        'changes' => array(
            'label'  => 'Proposed record changes',
            'area'   => 'workspace',
            'routes' => array('workspace.changes.*', 'changes.*'),
            'tools'  => array('propose_change', 'propose_bulk_change'),
            'step'   => '',
        ),
        'notes' => array(
            'label'  => 'Notes and note groups',
            'area'   => 'workspace',
            'routes' => array('workspace.notes.*', 'workspace.note_groups.*', 'workspace.channels.notes.*'),
            'tools'  => array('search_records', 'read_record', 'propose_change'),
            'writes' => array(
                'workspace.notes.create'           => 'propose_change:note',
                'workspace.notes.update'           => 'propose_change:note',
                'workspace.notes.delete'           => 'propose_change:note_keep',
                'workspace.notes.delete_post'      => 'propose_change:note_keep',
                'workspace.notes.copy_mine'        => 'propose_change:note_copy',
                'workspace.notes.move'             => 'propose_change:note_keep',
                'workspace.notes.place'            => 'propose_change:note_keep',
                'workspace.notes.channel_edit'     => 'propose_change:note_keep',
                'workspace.notes.word.send'        => 'propose_change:note_word',
                'workspace.channels.notes.create'  => 'propose_change:channel_note',
                'workspace.channels.notes.word'    => 'propose_change:note_word',
                'workspace.note_groups.create'     => 'propose_change:note_group',
                'workspace.note_groups.update'     => 'propose_change:note_group',
                'workspace.note_groups.order'      => 'propose_change:note_group',
                'workspace.note_groups.delete'     => 'propose_change:note_group',
                'workspace.note_groups.delete_post' => 'propose_change:note_group',
            ),
        ),
        'tables' => array(
            'label'  => 'Data tables',
            'area'   => 'workspace',
            'routes' => array('workspace.tables.*', 'workspace.table_rows.*', 'workspace.table_columns.*', 'workspace.table_shares.*'),
            'tools'  => array('search_records', 'read_record', 'propose_change'),
            'step'   => '',
        ),
        'canvas' => array('channel_tool' => 'canvas', 'label' => 'Canvas', 'area' => 'workspace', 'routes' => array('workspace.canvas.*', 'workspace.canvases.*', 'workspace.messages.canvas.*'), 'tools' => array('change_canvas', 'find_photos'), 'step' => ''),
        'page' => array('channel_tool' => 'page', 'label' => 'Live page', 'area' => 'workspace', 'step' => ''),
        'flows' => array(
            'label'  => 'Flows and their runs',
            'area'   => 'workspace',
            'routes' => array('workspace.flows.*', 'workspace.flow_runs.*', 'workspace.flow_templates.*', 'workspace.flow_versions.*', 'workspace.flow_shares.*', 'workspace.flow_variables.*', 'workspace.flow_kinds.*', 'workspace.flow_choices.*'),
            'tools'  => array('propose_flow', 'read_flow', 'read_flow_runs', 'propose_scheduled_action', 'propose_change'),
            'step'   => '',
        ),
        'mail' => array(
            'label'  => 'Mail',
            'area'   => 'workspace',
            'routes' => array('workspace.mail_conversations.*', 'workspace.mail_drafts.*', 'workspace.mail_items.*', 'workspace.mail_messages.*', 'workspace.mail_signature.*', 'workspace.mail_blocks.*', 'workspace.mail_away.*'),
            'tools'  => array('list_mail', 'read_mail_conversation', 'propose_change'),
            'step'   => '',
        ),
        'memory' => array(
            'label'  => 'Memory',
            'area'   => 'workspace',
            'routes' => array('workspace.memory.*'),
            'tools'  => array('read_module', 'propose_change'),
            'step'   => '',
        ),
        'ai_allowance' => array('label' => 'What is left of today\'s AI allowance', 'area' => 'workspace', 'routes' => array('workspace.ai_allowance.get'), 'tools' => array('read_ai_allowance'), 'step' => ''),
        // Read only in the person's own talk, while they let it (ai_own_plans.php).
        'own_plans' => array('label' => 'A person\'s own plans, in their own talk', 'area' => 'workspace', 'routes' => array('workspace.personal_plans.list', 'workspace.personal_plans.get'), 'tools' => array('read_my_plans'), 'step' => ''),
        'feedback' => array('label' => 'Feedback to Kodpen', 'area' => 'workspace', 'routes' => array('workspace.claude.requests.feedback'), 'tools' => array('draft_feedback'), 'step' => ''),
        'plans' => array(
            'label'  => 'Plans and the day',
            'area'   => 'workspace',
            'routes' => array('workspace.plan.*', 'workspace.plan_items.*', 'workspace.personal_plans.*', 'workspace.meeting_link.*', 'workspace.my_day.*', 'workspace.time.*', 'workspace.status.*', 'workspace.quiet_hours.*', 'workspace.departments.*'),
            'tools'  => array('read_module', 'propose_change'),
            'writes' => array(
                'workspace.plan_items.create'              => 'propose_change:plan_item',
                'workspace.plan_items.update'              => 'propose_change:plan_item',
                'workspace.plan_items.delete'              => 'propose_change:plan_item',
                'workspace.plan_items.delete_post'         => 'propose_change:plan_item',
                'workspace.personal_plans.create'          => 'left_out:decisions-made-product-276',
                'workspace.personal_plans.update'          => 'left_out:decisions-made-product-276',
                'workspace.personal_plans.delete'          => 'left_out:decisions-made-product-276',
                'workspace.personal_plans.delete_post'     => 'left_out:decisions-made-product-276',
                'workspace.status.set'                     => 'propose_change:own_status',
                'workspace.quiet_hours.set'                => 'propose_change:own_quiet_hours',
                'workspace.meeting_link.meeting_url.set'   => 'left_out:decisions-made-product-276',
                'workspace.meeting_link.short.set'         => 'left_out:decisions-made-product-276',
                'workspace.meeting_link.short.delete_post' => 'left_out:decisions-made-product-276',
            ),
        ),

        // ── Store ──
        'catalogue' => array(
            'label'  => 'Products, groups and stock',
            'area'   => 'store',
            'routes' => array('products.*', 'product_groups.*', 'product_attributes.*', 'inventory.*', 'supplier_feeds.*', 'marketplaces.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'match_product_pictures', 'propose_change'),
            'step'   => 'PP4',
        ),
        'orders' => array(
            'label'  => 'Orders, returns and shipping',
            'area'   => 'store',
            'routes' => array('orders.*', 'returns.*', 'shipments.*', 'pick_waves.*', 'cart_quotes.*', 'subscriptions.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
            'step'   => 'PP4',
        ),
        'customers' => array(
            'label'  => 'Customers, affiliates and commissions',
            'area'   => 'store',
            'routes' => array('customers.*', 'affiliates.*', 'commissions.*', 'feedback.*'),
            'tools'  => array('search_records', 'read_record', 'read_site'),
            'step'   => 'PP4',
        ),
        'offers' => array(
            'label'  => 'Offers and gift cards',
            'area'   => 'store',
            'routes' => array('offers.*', 'gift_cards.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
            'step'   => 'PP4',
        ),
        'store_settings' => array(
            'label'  => 'Store settings',
            'area'   => 'store',
            'routes' => array('store.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
            'step'   => '',
        ),
        'erp' => array(
            'label'  => 'Accounting',
            'area'   => 'store',
            'routes' => array('erp.*'),
            'tools'  => array('search_records', 'read_record', 'read_module'),
            'step'   => 'PP4',
        ),
        'reports' => array(
            'label'  => 'Reports',
            'area'   => 'store',
            'routes' => array('reports.*'),
            'tools'  => array('read_report'),
            'step'   => '',
        ),

        // ── Content ──
        'pages' => array(
            'label'  => 'Pages, menus, folders and files',
            'area'   => 'content',
            'routes' => array('pages.*', 'menus.*', 'short_links.*', 'comments.*', 'folders.*', 'files.*', 'seo.*', 'content_review.*', 'fediverse.*'),
            'tools'  => array('read_page', 'read_site', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite'),
            'step'   => 'PP4',
        ),
        'design' => array(
            'label'  => 'Design',
            'area'   => 'content',
            'routes' => array('design.*'),
            'tools'  => array('ask_page_design', 'find_screen', 'search_records', 'read_record', 'propose_change'),
            'writes' => array(
                'design.pages.create'               => 'ask_page_design',
                'design.pages.update'               => 'propose_change:page_times',
                'design.proposals.create'           => 'ask_page_design',
                'design.proposals.apply'            => 'left_out:decisions-made-product-225',
                'design.revisions.restore'          => 'propose_change:page_restore',
                'design.bundles.publish'            => 'propose_change:bundle_publish',
                'design.bundles.pages.add'          => 'PP4f',
                'design.bundles.pages.delete'       => 'PP4f',
                'design.bundles.pages.delete_post'  => 'PP4f',
                'design.bundles.take_back'          => 'PP4f',
                'design.prototype_links.create'     => 'PP4f',
                'design.prototype_links.revoke'     => 'PP4f',
                'design.ads.create'                 => 'propose_change:ad',
                'design.ads.update'                 => 'propose_change:ad',
                'design.ads.delete'                 => 'propose_change:ad',
                'design.ads.delete_post'            => 'propose_change:ad',
                'design.ad_regions.create'          => 'propose_change:ad_region',
                'design.ad_regions.update'          => 'propose_change:ad_region',
                'design.ad_regions.delete'          => 'propose_change:ad_region',
                'design.ad_regions.delete_post'     => 'propose_change:ad_region',
                'design.auto_dialogs.create'        => 'propose_change:auto_dialog',
                'design.auto_dialogs.update'        => 'propose_change:auto_dialog',
                'design.auto_dialogs.delete'        => 'propose_change:auto_dialog',
                'design.auto_dialogs.delete_post'   => 'propose_change:auto_dialog',
                'design.common_regions.create'      => 'propose_change:common_region',
                'design.common_regions.update'      => 'propose_change:common_region',
                'design.common_regions.delete'      => 'propose_change:common_region',
                'design.common_regions.delete_post' => 'propose_change:common_region',
            ),
        ),
        'forms' => array(
            'label'  => 'Forms',
            'area'   => 'content',
            'routes' => array('forms.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'find_post_homes', 'read_posts', 'draft_post'),
            'step'   => 'PP4',
        ),
        'calendars' => array(
            'label'  => 'Calendars and bookings',
            'area'   => 'content',
            'routes' => array('calendars.*', 'bookings.*', 'volunteer.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
            'step'   => 'PP4',
        ),
        'campaigns' => array(
            'label'  => 'Campaigns and contact groups',
            'area'   => 'content',
            'routes' => array('campaigns.*', 'contact_groups.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
            'writes' => array(
                'campaigns.create'               => 'propose_change:campaign',
                'campaigns.schedule'             => 'propose_change:campaign',
                'campaigns.update'               => 'propose_change:campaign',
                'campaigns.delete'               => 'propose_change:campaign',
                'campaigns.delete_post'          => 'propose_change:campaign',
                'campaigns.profiles.create'      => 'PP4',
                'campaigns.profiles.update'      => 'PP4',
                'campaigns.profiles.delete'      => 'PP4',
                'campaigns.profiles.delete_post' => 'PP4',
                'contact_groups.create'          => 'propose_change:contact_group',
                'contact_groups.update'          => 'propose_change:contact_group',
                'contact_groups.delete'          => 'propose_change:contact_group',
                'contact_groups.delete_post'     => 'propose_change:contact_group',
                'contact_groups.members_update'  => 'propose_change:group_members',
                'contact_groups.refresh'         => 'PP4',
            ),
        ),
        'translations' => array(
            'label'  => 'Translations',
            'area'   => 'content',
            'routes' => array('translations.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
            'writes' => array(
                'translations.write'                => 'PP4',
                'translations.refresh'              => 'PP4',
                'translations.status'               => 'PP4',
                'translations.glossary.save'        => 'propose_change:glossary_term',
                'translations.glossary.delete'      => 'propose_change:glossary_term',
                'translations.glossary.delete_post' => 'propose_change:glossary_term',
                'translations.updates.start'        => 'propose_change:translation_update',
            ),
        ),

        // ── Not given ──
        'staff' => array(
            'label'   => 'Users, sign-in and the site\'s security',
            'area'    => 'not_given',
            'routes'  => array('users.*', 'auth.*', 'key_codes.*', 'privacy.*', 'site_log.*', 'audit_log.*', 'security_scan.*', 'system.*', 'launch.*'),
            'tools'   => array(),
            'step'    => '',
            'not_for' => 'security',
        ),
        'integrations' => array(
            'label'   => 'Webhooks, push, queue and experiments',
            'area'    => 'not_given',
            'routes'  => array('webhooks.*', 'push.*', 'queue.*', 'experiments.*'),
            'tools'   => array(),
            'step'    => '',
            'not_for' => 'security',
        ),
        'agents' => array(
            'label'   => 'Outside agents and the Site API',
            'area'    => 'not_given',
            'routes'  => array('storefront.*', 'workspace.claude.*', 'workspace.agent_requests.*', 'workspace.mcp_servers.*', 'workspace.agent_wake.*', 'workspace.agent_feedback.*', 'workspace.agent_report.*', 'workspace.agent_instructions.*', 'workspace.agent_door.*', 'workspace.assistant_requests.*', 'workspace.commands.*', 'workspace.assist_jobs.*', 'workspace.channels.agents.*', 'workspace.channels.context', 'workspace.messages.agent_feedback', 'translations.jobs.*', 'meta.*', 'guide.*', 'docs', 'docs.*', 'openapi', 'discovery', 'batch'),
            'tools'   => array(),
            'step'    => '',
            'not_for' => 'plumbing',
        ),
    );

    $tools = ws_channel_tools();

    foreach ($families as $key => $family) {
        $family += array('routes' => array(), 'tools' => array(), 'step' => '', 'not_for' => '', 'channel_tool' => '', 'writes' => array());

        if (!empty($family['writes'])) {
            $family['step'] = ws_ai_parity_writes_step($family['writes']);
        }

        // A channel tool's own routes and assistant tools come first; the
        // family may add the routes and tools around it.
        if (($family['channel_tool'] !== '') && isset($tools[$family['channel_tool']])) {
            $tool = $tools[$family['channel_tool']];
            $family['routes'] = array_values(array_unique(array_merge($tool['routes'], $family['routes'])));
            $family['tools'] = array_values(array_unique(array_merge($tool['assistant_tools'], $family['tools'])));
        }

        $families[$key] = $family;
    }

    return $families;
}

/**
 * Whether a write of a family's writes list names a step, not a tool. Pure.
 *
 * @param string $value a value of a family's writes
 * @return bool
 */
function ws_ai_parity_is_step($value)
{
    return (bool) preg_match('/^PP[0-9]+[a-z]?$/', (string) $value);
}

/**
 * The decision's file of a write left out on purpose, '' for any other
 * value of a writes list. Pure.
 *
 * @param string $value a tool, a step or left_out:<file>
 * @return string the file's name in docs/memory/workflow, without .md
 */
function ws_ai_parity_left_out($value)
{
    return (strpos((string) $value, 'left_out:') === 0) ? substr((string) $value, 9) : '';
}

/**
 * The step a family's writes still wait on: the first write that names a
 * step instead of a tool, '' when every write has its tool. Pure.
 *
 * @param string[] $writes route id => tool or step
 * @return string
 */
function ws_ai_parity_writes_step($writes)
{
    foreach ((array) $writes as $value) {
        if (ws_ai_parity_is_step($value)) {
            return (string) $value;
        }
    }

    return '';
}

/**
 * The family a route id belongs to: the one with the longest entry that
 * matches it, '' for none. Pure.
 *
 * @param string  $id       a route id
 * @param array[] $families ws_ai_parity()
 * @return string
 */
function ws_ai_parity_family_of($id, $families)
{
    $id = (string) $id;
    $found = '';
    $length = -1;

    foreach ((array) $families as $key => $family) {
        foreach ((array) $family['routes'] as $entry) {
            $entry = (string) $entry;
            $prefix = (substr($entry, -2) === '.*') ? substr($entry, 0, -1) : '';
            $match = ($prefix !== '') ? (strpos($id, $prefix) === 0) : ($id === $entry);

            if ($match && (strlen($entry) > $length)) {
                $found = (string) $key;
                $length = strlen($entry);
            }
        }
    }

    return $found;
}

/**
 * Where a family stands for Pinegrap AI: done (it has the family), partial
 * (it has a part, a step brings the rest), missing (a step brings it) or
 * not_for (not given, with a reason). Pure.
 *
 * @param array $family a family of ws_ai_parity()
 * @return string
 */
function ws_ai_parity_state($family)
{
    if ((string) $family['not_for'] !== '') {
        return 'not_for';
    }

    if (empty($family['tools'])) {
        return 'missing';
    }

    return ((string) $family['step'] !== '') ? 'partial' : 'done';
}

/**
 * The register as one line a family under the Pinegrap AI card, folded,
 * its state the count of families it has in full: look A's folded sub-row
 * (pg_sub_fold()) holding value rows.
 *
 * @return string
 */
function ws_ai_parity_card_html()
{
    $faces = array(
        'done'    => array('teal', 'bi-check2-circle', lang('Pinegrap AI has it.')),
        'partial' => array('blue', 'bi-circle-half', lang('Pinegrap AI has part of it; the rest is planned.')),
        'missing' => array('amber', 'bi-hourglass-split', lang('Not yet; it is planned.')),
        'not_for' => array('gray', 'bi-slash-circle', ''),
    );
    $reasons = ws_ai_parity_reasons();
    $families = ws_ai_parity();
    $rows = '';
    $done = 0;

    foreach ($families as $family) {
        $state = ws_ai_parity_state($family);
        $face = $faces[$state];
        $line = ($state === 'not_for') ? lang($reasons[$family['not_for']]) : $face[2];

        if ($state === 'done') {
            $done++;
        }

        $rows .= '<div class="pg-value-row">'
            . '<span class="pg-icon-tile pg-tone-' . $face[0] . '" aria-hidden="true"><i class="bi ' . $face[1] . '"></i></span>'
            . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h(lang($family['label'])) . '</span><span class="pg-value-row-line">' . h($line) . '</span></span>'
            . '</div>';
    }

    $body = '<div class="pg-field-help mt-0">' . h(lang('Each family of what Claude and an application agent reach through the Site API, and how much of it Pinegrap AI has.')) . '</div>'
        . '<div class="pg-card-inner">' . $rows . '</div>';

    return pg_sub_fold(lang('Next to Claude'), lang(array('string' => '{var:1} of {var:2} in full', 'vars' => array($done, count($families)))), $body, 'ws-ai-parity');
}
