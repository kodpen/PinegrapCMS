<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the register of what Claude and an application agent reach
 * against what Pinegrap AI has. Each family holds route ids of the Site API
 * (api_all_routes() and the modules' routes), the Pinegrap AI tools that do
 * its work, and either the step that brings what is missing or the reason
 * it is not given. The channel's tools (ws_channel_tools()) are families of
 * their own, read from that list. The write routes stand one by one in
 * ai_parity_writes.php; what gives Claude each tool and kind, and what is no
 * MCP tool, in ai_parity_claude.php. tests/workspace_ai_parity_test.php
 * fails on a route, a tool or a kind added later until it has its row.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity_claude.php');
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
 * ws_ai_tool_names() or of a group of ws_ai_tool_groups()), writes (its
 * rows of ws_ai_parity_writes(), read in here), step ('owed' while one of
 * them is owed) and not_for (a key of ws_ai_parity_reasons(), '' when
 * given). A family with channel_tool reads its routes, tools and not_for
 * from ws_channel_tools(). Pure.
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
        ),
        'files' => array(
            'label'  => 'Files and PDFs',
            'area'   => 'inputs',
            'routes' => array('workspace.files.*', 'workspace.messages.file.*', 'workspace.channels.files.list', 'workspace.channels.library_files.create', 'workspace.channels.office_files.create'),
            'tools'  => array('read_file', 'propose_change'),
        ),
        'voice' => array('channel_tool' => 'voice', 'label' => 'Voice message', 'area' => 'inputs', 'routes' => array('workspace.claude.requests.voice')),
        'screen' => array('label' => 'Looking at the screen again', 'area' => 'inputs', 'routes' => array('workspace.claude.requests.screen', 'workspace.screen.*'), 'tools' => array('look_at_screen', 'fill_screen')),

        // ── Workspace ──
        'messages' => array(
            'label'  => 'Messages, discussions and replies',
            'area'   => 'workspace',
            'routes' => array('workspace.messages.*', 'workspace.threads.*', 'workspace.directs.*', 'workspace.saved_replies.*', 'workspace.scheduled_messages.*', 'workspace.labels.*', 'workspace.highlights.*', 'workspace.inbox.*', 'workspace.sync', 'workspace.search', 'workspace.records.*', 'workspace.screens.*', 'workspace.refs.get', 'workspace.blocks.*', 'notifications.*'),
            'tools'  => array('read_channel', 'search_messages', 'search_records', 'find_screen', 'read_talk', 'answer', 'post_message', 'edit_message', 'delete_message', 'react_message', 'propose_change'),
        ),
        'talk' => array(
            'label'  => 'The talk: documents, cards read back, the work list and link buttons',
            'area'   => 'workspace',
            'routes' => array('workspace.claude.requests.talk', 'workspace.claude.requests.talk.card', 'workspace.claude.requests.talk.past', 'workspace.claude.requests.drafts', 'workspace.claude.requests.document', 'workspace.claude.requests.work', 'workspace.claude.requests.questions', 'workspace.claude.requests.added'),
            'tools'  => array('read_talk', 'read_card', 'search_past_talks', 'write_document', 'ask_person', 'ask_to_watch_screen'),
        ),
        'pins' => array(
            'label'  => 'Pins',
            'area'   => 'workspace',
            'routes' => array('workspace.messages.pin', 'workspace.messages.pin_close', 'workspace.claude.requests.channel'),
            'tools'  => array('pin_message', 'unpin_message'),
        ),
        'channels' => array(
            'label'  => 'Channels, channel groups and approvals',
            'area'   => 'workspace',
            'routes' => array('workspace.channels.*', 'workspace.channel_groups.*', 'workspace.approvals.*', 'workspace.decisions.*', 'workspace.checkins.*', 'workspace.templates.*', 'workspace.share_links.*'),
            'tools'  => array('read_channel', 'read_module', 'set_channel_summary', 'set_channel_topic', 'propose_change'),
        ),
        'question' => array('channel_tool' => 'question', 'label' => 'Agent question', 'area' => 'workspace', 'routes' => array('workspace.polls.*'), 'not_for' => 'people'),
        'tasks' => array(
            'label'  => 'Tasks and boards',
            'area'   => 'workspace',
            'routes' => array('workspace.tasks.*', 'workspace.channels.task_fields.*', 'workspace.channels.columns.*', 'workspace.channels.board.get', 'workspace.board_imports.*'),
            'tools'  => array('read_task', 'read_module', 'propose_task', 'add_task_note', 'list_waiting', 'propose_change'),
        ),
        'changes' => array(
            'label'  => 'Proposed record changes',
            'area'   => 'workspace',
            'routes' => array('workspace.changes.*', 'changes.*'),
            'tools'  => array('propose_change', 'propose_bulk_change'),
        ),
        'notes' => array(
            'label'  => 'Notes and note groups',
            'area'   => 'workspace',
            'routes' => array('workspace.notes.*', 'workspace.note_groups.*', 'workspace.channels.notes.*'),
            'tools'  => array('search_records', 'read_record', 'propose_change'),
        ),
        'tables' => array(
            'label'  => 'Data tables',
            'area'   => 'workspace',
            'routes' => array('workspace.tables.*', 'workspace.table_rows.*', 'workspace.table_columns.*', 'workspace.table_shares.*'),
            'tools'  => array('search_records', 'read_record', 'propose_change'),
        ),
        'canvas' => array('channel_tool' => 'canvas', 'label' => 'Canvas', 'area' => 'workspace', 'routes' => array('workspace.canvas.*', 'workspace.canvases.*', 'workspace.messages.canvas.*'), 'tools' => array('change_canvas', 'find_photos', 'edit_live_page', 'propose_change')),
        'page' => array('channel_tool' => 'page', 'label' => 'Live page', 'area' => 'workspace', 'routes' => array('workspace.claude.requests.page')),
        'flows' => array(
            'label'  => 'Flows and their runs',
            'area'   => 'workspace',
            'routes' => array('workspace.flows.*', 'workspace.flow_runs.*', 'workspace.flow_templates.*', 'workspace.flow_versions.*', 'workspace.flow_shares.*', 'workspace.flow_variables.*', 'workspace.flow_kinds.*', 'workspace.flow_choices.*'),
            'tools'  => array('propose_flow', 'read_flow', 'read_flow_runs', 'propose_scheduled_action', 'propose_change'),
        ),
        'mail' => array(
            'label'  => 'Mail',
            'area'   => 'workspace',
            'routes' => array('workspace.mail_conversations.*', 'workspace.mail_drafts.*', 'workspace.mail_mailboxes.*', 'workspace.mail_items.*', 'workspace.mail_messages.*', 'workspace.mail_signature.*', 'workspace.mail_blocks.*', 'workspace.mail_away.*'),
            'tools'  => array('list_mail', 'read_mail_conversation', 'propose_change'),
        ),
        'memory' => array(
            'label'  => 'Memory',
            'area'   => 'workspace',
            'routes' => array('workspace.memory.*', 'workspace.claude.requests.memory'),
            'tools'  => array('read_memory', 'remember', 'correct_memory', 'forget_memory', 'read_module', 'propose_change'),
        ),
        'ai_allowance' => array('label' => 'What is left of today\'s AI allowance', 'area' => 'workspace', 'routes' => array('workspace.ai_allowance.get'), 'tools' => array('read_ai_allowance')),
        // Read only in the person's own talk, while they let it (ai_own_plans.php).
        'own_plans' => array('label' => 'A person\'s own plans, in their own talk', 'area' => 'workspace', 'routes' => array('workspace.personal_plans.list', 'workspace.personal_plans.get'), 'tools' => array('read_my_plans')),
        'feedback' => array('label' => 'Feedback to Kodpen', 'area' => 'workspace', 'routes' => array('workspace.claude.requests.feedback'), 'tools' => array('draft_feedback')),
        'plans' => array(
            'label'  => 'Plans and the day',
            'area'   => 'workspace',
            'routes' => array('workspace.plan.*', 'workspace.plan_items.*', 'workspace.personal_plans.*', 'workspace.meeting_link.*', 'workspace.my_day.*', 'workspace.time.*', 'workspace.status.*', 'workspace.quiet_hours.*', 'workspace.departments.*'),
            'tools'  => array('read_module', 'propose_change'),
        ),

        // ── Store ──
        'catalogue' => array(
            'label'  => 'Products, groups and stock',
            'area'   => 'store',
            'routes' => array('products.*', 'product_groups.*', 'product_attributes.*', 'inventory.*', 'supplier_feeds.*', 'marketplaces.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'match_product_pictures', 'propose_change', 'propose_bulk_change'),
        ),
        'orders' => array(
            'label'  => 'Orders, returns and shipping',
            'area'   => 'store',
            'routes' => array('orders.*', 'returns.*', 'withdrawals.*', 'shipments.*', 'pick_waves.*', 'cart_quotes.*', 'subscriptions.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
        ),
        'customers' => array(
            'label'  => 'Customers, affiliates and commissions',
            'area'   => 'store',
            'routes' => array('customers.*', 'affiliates.*', 'commissions.*', 'feedback.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
        ),
        'offers' => array(
            'label'  => 'Offers and gift cards',
            'area'   => 'store',
            'routes' => array('offers.*', 'gift_cards.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
        ),
        // Markets are read only (store.markets, no write route): a market decides
        // in which currency a whole country is charged, so it is changed on its
        // screen alone.
        'store_settings' => array(
            'label'  => 'Store settings',
            'area'   => 'store',
            'routes' => array('store.*'),
            'tools'  => array('search_records', 'read_record', 'read_site', 'propose_change'),
        ),
        'erp' => array(
            'label'  => 'Accounting',
            'area'   => 'store',
            'routes' => array('erp.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
        ),
        'reports' => array(
            'label'  => 'Reports',
            'area'   => 'store',
            'routes' => array('reports.*'),
            'tools'  => array('read_report'),
        ),

        // ── Content ──
        'pages' => array(
            'label'  => 'Pages, menus, folders and files',
            'area'   => 'content',
            'routes' => array('pages.*', 'menus.*', 'short_links.*', 'comments.*', 'folders.*', 'files.*', 'seo.*', 'content_review.*', 'fediverse.*'),
            'tools'  => array('read_page', 'read_page_as_visitor', 'read_site', 'read_aside', 'search_web', 'read_web_page', 'page_set', 'page_replace', 'page_insert', 'page_remove', 'page_css', 'page_rewrite', 'propose_change'),
        ),
        'design' => array(
            'label'  => 'Design',
            'area'   => 'content',
            'routes' => array('design.*'),
            'tools'  => array('ask_page_design', 'find_screen', 'search_records', 'read_record', 'propose_change'),
        ),
        'forms' => array(
            'label'  => 'Forms',
            'area'   => 'content',
            'routes' => array('forms.*', 'workspace.post_homes.*', 'workspace.post_drafts.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'find_post_homes', 'read_posts', 'draft_post', 'propose_change'),
        ),
        'calendars' => array(
            'label'  => 'Calendars and bookings',
            'area'   => 'content',
            'routes' => array('calendars.*', 'bookings.*', 'volunteer.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
        ),
        'campaigns' => array(
            'label'  => 'Campaigns and contact groups',
            'area'   => 'content',
            'routes' => array('campaigns.*', 'contact_groups.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
        ),
        'translations' => array(
            'label'  => 'Translations',
            'area'   => 'content',
            'routes' => array('translations.*'),
            'tools'  => array('search_records', 'read_record', 'read_module', 'propose_change'),
        ),

        // ── Not given ──
        'staff' => array(
            'label'   => 'Users, sign-in and the site\'s security',
            'area'    => 'not_given',
            'routes'  => array('users.*', 'auth.*', 'key_codes.*', 'privacy.*', 'site_log.*', 'audit_log.*', 'security_scan.*', 'system.*', 'launch.*', 'workspace.site_keeper.*'),
            'tools'   => array(),
            'not_for' => 'security',
        ),
        'integrations' => array(
            'label'   => 'Webhooks, push, queue and experiments',
            'area'    => 'not_given',
            'routes'  => array('webhooks.*', 'push.*', 'queue.*', 'experiments.*'),
            'tools'   => array(),
            'not_for' => 'security',
        ),
        'agents' => array(
            'label'   => 'Outside agents and the Site API',
            'area'    => 'not_given',
            'routes'  => array('storefront.*', 'workspace.claude.*', 'workspace.agent_requests.*', 'workspace.mcp_servers.*', 'workspace.agent_wake.*', 'workspace.agent_feedback.*', 'workspace.agent_report.*', 'workspace.agent_instructions.*', 'workspace.agent_door.*', 'workspace.agent_keeper.*', 'workspace.assistant_requests.*', 'workspace.commands.*', 'workspace.assist_jobs.*', 'workspace.channels.agents.*', 'workspace.channels.context', 'workspace.messages.agent_feedback', 'translations.jobs.*', 'meta.*', 'guide.*', 'docs', 'docs.*', 'openapi', 'discovery', 'batch'),
            'tools'   => array(),
            'not_for' => 'plumbing',
        ),
    );

    $tools = ws_channel_tools();
    $writes = ws_ai_parity_writes();

    foreach ($families as $key => $family) {
        $family += array('routes' => array(), 'tools' => array(), 'not_for' => '', 'channel_tool' => '');
        $family['writes'] = isset($writes[$key]) ? $writes[$key] : array();
        $family['step'] = ws_ai_parity_writes_step($family['writes']);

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
 * What a person would miss, for a row that is owed; '' for any other
 * value. Pure.
 *
 * @param string $value a row's value
 * @return string
 */
function ws_ai_parity_owed($value)
{
    return (strpos((string) $value, 'owed:') === 0) ? substr((string) $value, 5) : '';
}

/**
 * The file of the reason a row is left out on purpose, '' for any other
 * value. Pure.
 *
 * @param string $value a row's value
 * @return string the file under docs/memory, without .md
 */
function ws_ai_parity_left_out($value)
{
    return (strpos((string) $value, 'left_out:') === 0) ? substr((string) $value, 9) : '';
}

/**
 * Whether a family still waits for a write: 'owed' when one of its rows is,
 * '' when each has its tool or its reason. Pure.
 *
 * @param string[] $writes route id => value
 * @return string
 */
function ws_ai_parity_writes_step($writes)
{
    foreach ((array) $writes as $value) {
        if (ws_ai_parity_owed($value) !== '') {
            return 'owed';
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
