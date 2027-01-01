<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Assistants and agents: the one list of who works here
 * (Pinegrap AI, Claude, each model assistant, each agent and each MCP server
 * that answers by a name, includes/workspace/assistants_list.php), each
 * edited in a drawer of its own, what each may do area by area
 * (includes/workspace/assistants_permissions.php), the daily digest (who writes it, when,
 * where and on what), the site's content rules, the MCP servers, the voice
 * message
 * transcripts and spoken answers (the services' addresses, models and keys),
 * the canvas templates, the assistant jobs
 * of flows and the records no job changes, "Do not touch"
 * (both includes/workspace/assist_site_card.php), and each person's use
 * of the assistants (includes/workspace/assistant_use.php).
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card
 * as the card's own function draws it; the rows' groups, lines and pills are
 * includes/workspace/assistants_fold.php, each part's line of help and its
 * guide drawer includes/workspace/assistants_help.php. Fills
 * $pg_settings_cards with the groups of rows. Which cards belong here is said once, in
 * includes/settings/registry.php; this file holds them, and
 * workspace_assistants.save.php writes what they edit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// The Claude card names the scopes its key leaves out (includes/api/scopes.php).
if (!defined('PG_API_PANEL')) {
    define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_help.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');

$ws_form = !empty($pg_settings_in_dialog) ? 'pg_settings_modal_form' : 'pg_settings_page_form';
$ws_viewer = ws_viewer($user);
$ws_now = time();

// Each part's card and its line of state, by row key; drawn as rows at the
// end in the groups of ws_assistants_fold_groups().
$ws_parts = array();

// The key and secret Create or Reset secret handed over through the session
// (ws_claude_key_post()), read once by the draw that follows that save and
// removed at once; never by the dialog's search index, which draws every
// category. Pinegrap AI's are left for its own card.
$ws_credentials = $_SESSION['software']['ws_assistant_credentials'] ?? null;

if (is_array($ws_credentials) && (($ws_credentials['agent'] ?? '') === 'claude') && ((int) $ws_viewer['role'] === 0) && !isset($_GET['search'])) {
    unset($_SESSION['software']['ws_assistant_credentials']);

    if (!headers_sent()) {
        header('Cache-Control: no-store');
    }

    $pg_settings_modals[] = pg_settings_drawer('pgset-ws-claude-secret', h(!empty($ws_credentials['rotated']) ? lang('A new secret was issued') : lang('The application was created')) . ' · ' . h((string) ($ws_credentials['name'] ?? '')), ws_claude_credentials_drawer_html($ws_credentials), !empty($pg_settings_in_dialog), ws_claude_credentials_drawer_foot_html());
} else {
    $ws_credentials = null;
}

// ── Daily digest ──
// Who writes it, at which hour, in which channel and on what (digest.php).
if (ws_claude_schema_ready()) {
    $ws_digest = ws_digest_settings_values();
    $ws_parts['ws-digest'] = array('html' => ws_digest_settings_card_html($ws_digest, (int) $ws_viewer['role'] === 0)) + $ws_digest['fold'];
}

// ── Content rules ──
// The site's own text an assistant reads before it writes what visitors read.
if (pg_schema_has('config_text')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $ws_rules = ws_content_rules();
    $ws_parts['ws-content-rules'] = array('html' => ws_content_rules_card_html($ws_rules, (int) $ws_viewer['role'] === 0)) + ws_content_rules_fold($ws_rules);
}

// ── Site keeper ──
// Nothing before the keeper is open (WS_SITE_KEEPER_OPEN).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
$ws_keeper = ws_site_keeper_part($ws_viewer, pg_settings_later_url('workspace_assistants', 'keeper', !empty($pg_settings_in_dialog)), $ws_now);
$ws_keeper_guide = false;

if ($ws_keeper !== null) {
    $ws_keeper_guide = $ws_keeper['guide'];
    $ws_parts['ws-keeper'] = $ws_keeper;
}

// ── Voice message transcripts ──
$ws_card = ws_voice_settings_card('', $ws_viewer, $ws_form);

if ($ws_card !== '') {
    $ws_parts['ws-voice'] = array('html' => $ws_card) + ws_assistants_fold_voice(ws_assistants_fold_facts_voice());
}

// ── Use by person ──
// The Administrator's alone. Shut, it reads nothing: its figures come from
// api.php assistant_use_by_person when it opens (assistant_use.php).
if (ws_ai_schema_ready() && ws_assistant_use_may($ws_viewer)) {
    $ws_parts['ws-use'] = array('html' => ws_assistant_use_card_html(), 'line' => lang('Who asks how much; the talks\' text is never shown'), 'pill' => null, 'attention' => false);
}

// ── MCP servers ──
// What a refused server form or an address check kept, handed over through
// the session by the save before this draw (ws_mcp_settings_relay), read once
// and never by the dialog's search index.
$ws_mcp_kept = array();

if (!isset($_GET['search']) && isset($_SESSION['software']['ws_mcp_kept'])) {
    $ws_mcp_kept = is_array($_SESSION['software']['ws_mcp_kept']) ? $_SESSION['software']['ws_mcp_kept'] : array();
    unset($_SESSION['software']['ws_mcp_kept']);
}

$ws_mcp_relay = new ws_mcp_settings_relay(null, $ws_mcp_kept);

// Back on the page from a service's sign-in (connect.php): its message, and
// the tools read when an administrator connected the site.
if (empty($pg_settings_in_dialog) && isset($_GET['mcp_connected']) && !isset($_GET['search'])) {
    ws_mcp_settings_returned($ws_viewer, $liveform);
}

// Every connected account, read once: each server asks for its own.
$ws_mcp_servers = ws_mcp_ready() ? ws_mcp_servers(true) : array();
ws_mcp_accounts_ahead();

$ws_all = '';
$ws_card = ws_mcp_settings_card('', $ws_viewer, $ws_mcp_relay, $ws_form, $ws_all);

if ($ws_card !== '') {
    $ws_parts['ws-mcp'] = array('html' => $ws_card) + ws_assistants_fold_mcp(ws_assistants_fold_facts_mcp($ws_mcp_servers));
    $ws_mcp_kept = ws_mcp_settings_kept(((int) $ws_viewer['role'] === 0) ? $ws_mcp_relay : null);

    foreach ($ws_mcp_servers as $ws_mcp_server) {
        $pg_settings_modals[] = ws_settings_mcp_drawer($ws_mcp_server, $ws_viewer, $ws_mcp_kept, $ws_mcp_servers, $ws_form, !empty($pg_settings_in_dialog));
    }

    if ((int) $ws_viewer['role'] === 0) {
        $pg_settings_modals[] = ws_settings_mcp_drawer(null, $ws_viewer, $ws_mcp_kept, $ws_mcp_servers, $ws_form, !empty($pg_settings_in_dialog));
    }

    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-mcp', $ws_all, !empty($pg_settings_in_dialog));
    }
}

// ── Assistants and agents ──
// The one list; what a row's Edit opens is a drawer whose fields and buttons
// join the settings form by its id.
// The assistant the save before this draw added: read once, and never by the
// dialog's search index, which draws every category.
$ws_added = 0;

if (isset($_SESSION['software']['ws_assistant_added']) && !isset($_GET['search'])) {
    $ws_added = (int) $_SESSION['software']['ws_assistant_added'];
    unset($_SESSION['software']['ws_assistant_added']);
}

$ws_admin = ((int) $ws_viewer['role'] === 0);
$ws_dialog = !empty($pg_settings_in_dialog);
$ws_agents = ws_agents_list();
// Every agent's open and today's requests, read once for the rows and the
// drawers.
$ws_requests = ws_agent_request_counts($ws_agents, $ws_now);
$ws_wide = array();
$ws_rows = ws_assistants_list_rows($ws_agents, $ws_requests, $ws_mcp_servers, $ws_now);

if (ws_claude_schema_ready()) {
    $pg_settings_modals[] = ws_settings_claude_drawer($ws_viewer, $ws_credentials, $ws_form, $ws_dialog, ws_assistants_list_claude_agent($ws_agents));
    // The set-up on claude.ai, as numbered steps, and the newest requests
    // with the instructions' version, opened from its row and its drawer.
    $pg_settings_modals[] = ws_settings_claude_setup_drawer($ws_dialog, $ws_admin, $ws_form);
    $pg_settings_modals[] = ws_settings_claude_requests_drawer($ws_viewer, $ws_dialog);
}

if (ws_ai_schema_ready()) {
    $pg_settings_modals[] = ws_settings_ai_drawer($ws_viewer, $ws_form, $ws_dialog);
    $pg_settings_modals[] = ws_settings_ai_requests_drawer($ws_viewer, $ws_dialog);
}

if (ws_agents_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_add.php');
    $ws_apps = ws_agents_settings_apps();
    // The key and secret of the application the save before this draw made.
    $ws_agent_secret = ws_assistants_add_take($ws_viewer, isset($_GET['search']));

    if ($ws_agent_secret !== null) {
        $pg_settings_modals[] = ws_settings_agent_secret_drawer($ws_agent_secret, $ws_dialog);
    }

    // The model assistants' limits and tokens of the month, read once too.
    $ws_months = array();

    if (in_array('model', array_column($ws_agents, 'kind'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');
        $ws_months = ws_model_test_months($ws_agents);
    }

    // The application agents whose key reaches more than their requests.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');
    $ws_wide = array_fill_keys(array_column(ws_agents_not_asked_only(), 'id'), true);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');
    ws_agent_door_asks_ahead($ws_agents, $ws_now);

    // Each drawer's Requests (its figures and its waiting and failed
    // requests, read a row at a time) come when the drawer first opens; so
    // does an application agent's Security test.
    foreach ($ws_agents as $ws_agent) {
        $ws_agent['fresh_secret'] = ($ws_agent_secret !== null) && ((int) $ws_agent_secret['id'] === (int) $ws_agent['id']);

        if (isset($ws_months[(int) $ws_agent['id']])) {
            $ws_agent['month'] = $ws_months[(int) $ws_agent['id']];
        }

        $pg_settings_modals[] = ws_settings_agent_drawer($ws_agent, $ws_viewer, $ws_apps, array(), $ws_form, $ws_dialog, $ws_requests,
            pg_settings_later_url('workspace_assistants', 'agent-requests-' . (int) $ws_agent['id'], $ws_dialog),
            pg_settings_later_url('workspace_assistants', 'agent-test-' . (int) $ws_agent['id'], $ws_dialog));
    }

}

// The Add window: what can be added here, a card each.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_add.php');
$ws_offer = $ws_admin ? array(
    'agents'       => ws_agents_ready(),
    'claude'       => ws_claude_schema_ready(),
    'claude_added' => ws_claude_schema_ready() && ws_assistants_list_claude_added(ws_claude_config()),
    'server'       => ws_mcp_ready(),
) : array();
// Who may use the assistants, said under the list and under Permissions.
$ws_people = (ws_ai_schema_ready() && ws_assistant_use_may($ws_viewer)) ? ws_assistants_list_people_html() : '';
$ws_adds = !empty(ws_assistants_add_cards($ws_offer));

if ($ws_adds) {
    $pg_settings_modals[] = ws_settings_assistants_add_drawer($ws_offer, $ws_viewer, ws_agents_ready() ? $ws_apps : array(), $ws_form, $ws_dialog);
}

if (!empty($ws_rows) || ws_agents_ready() || ws_mcp_ready() || ws_claude_schema_ready()) {
    $ws_added_row = in_array('agent-' . $ws_added, array_column($ws_rows, 'key'), true);
    $ws_all = '';
    $ws_card = ws_assistants_list_card_html($ws_rows, array(
        'admin'  => $ws_admin,
        'add'    => $ws_admin ? ws_assistants_list_add_html($ws_adds,
            ws_mcp_ready() && in_array(ws_mcp_settings_kept($ws_mcp_relay)['for'], array('new', 'probe'), true)) : '',
        'people' => $ws_people,
        'added'  => 'agent-' . $ws_added,
    ), $ws_all) . ws_agents_settings_script() . pg_settings_later_script();

    // The drawer of the assistant just added opens from its row.
    if ($ws_added_row) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');
        $ws_card .= ws_model_setup_open_script($ws_added) . ws_assistants_add_after_script($ws_added);
    }

    $ws_waiting = array_sum(array_map('intval', array_column($ws_requests, 'queued')));
    $ws_parts['ws-agents'] = array('html' => $ws_card) + ws_assistants_list_fold($ws_rows, $ws_waiting);

    // More than five: every one in the drawer "Show all N" opens.
    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-agents', $ws_all, $ws_dialog);
    }
}

// ── Permissions ──
// What each assistant may do, area by area; its Edit opens its permission
// window, and the list's drawer where it has no application. Whether they may propose bulk deletes is set beside the panel's
// own deletion switch, and a line here leads there.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permissions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_window.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');
pg_api_panel_require('scopes');
$ws_keeper = ws_assistants_permissions_keeper($ws_viewer, $ws_now);

if (!empty($ws_rows) || $ws_keeper || ws_bulk_ready()) {
    $ws_own = array(
        'ai'     => ws_ai_schema_ready() ? (int) ws_ai_config()['app_id'] : 0,
        'claude' => ws_claude_schema_ready() ? (int) ws_claude_config()['app_id'] : 0,
    );
    $ws_wide_keys = array_map(function ($id) {
        return 'agent-' . $id;
    }, array_keys($ws_wide));

    if (($ws_own['claude'] > 0) && (ws_claude_key_state() === 'before')) {
        $ws_wide_keys[] = 'claude';
    }

    $ws_all = '';
    $ws_may = ws_assistants_permissions_rows($ws_rows, $ws_agents, array(
        'own'    => $ws_own,
        'apps'   => ws_assistants_permissions_apps(array_merge($ws_own, array_column($ws_agents, 'app_id')), $ws_now),
        'leaves' => ws_assistants_permissions_leaves(),
        'wide'   => $ws_wide_keys,
        'groups' => api_scope_groups('server'),
        'viewer' => $ws_viewer,
    ));
    $ws_card = ws_assistants_permissions_card_html($ws_may, array(
        'keeper' => $ws_keeper,
        'people' => $ws_people,
        'bulk'   => ws_bulk_ready() ? ws_assistants_fold_bulk_line(pg_settings_may_open('security', $user)) : '',
    ), $ws_all) . ws_permission_window_script();
    $ws_parts['ws-permissions'] = array('html' => $ws_card) + ws_assistants_fold_permissions($ws_may, $ws_keeper);

    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-permissions', $ws_all, $ws_dialog);
    }

    foreach ($ws_may as $ws_may_row) {
        if ($ws_may_row['window']) {
            $pg_settings_modals[] = ws_settings_permission_drawer($ws_may_row, $ws_form, $ws_dialog);
        }
    }
}

// ── Assistant jobs in flows ──
// The site's settings for the flow box "Complete with an assistant" and
// "Stop all"; and "Do not touch", the site's list of records, with the
// drawer that edits it.
$ws_assist = ws_assist_site_card_values($ws_viewer, $ws_form);

if ($ws_assist !== null) {
    $ws_assist['keeper'] = isset($ws_parts['ws-keeper']);
    $ws_parts['ws-assist'] = array('html' => ws_assist_site_card_html($ws_assist)) + ws_assistants_fold_assist($ws_assist['settings'], $ws_assist['today']);

    $ws_all = '';
    $ws_card = ws_assist_never_card_html($ws_assist, $ws_all);
    $ws_parts['ws-never'] = array('html' => $ws_card) + ws_assistants_fold_never(count($ws_assist['never']));

    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-never', $ws_all, !empty($pg_settings_in_dialog));
    }

    if ($ws_assist['admin']) {
        $pg_settings_modals[] = ws_settings_assist_never_drawer($ws_assist, !empty($pg_settings_in_dialog));
    }
}

// ── Canvas templates ──
$ws_all = '';
$ws_card = ws_canvas_templates_settings_card($ws_viewer, $ws_form, $ws_all);

if ($ws_card !== '') {
    $ws_parts['ws-canvas-templates'] = array('html' => $ws_card) + ws_assistants_fold_templates(count(pg_canvas_templates_rows()));

    // The switches in that drawer post with the settings form, saved here.
    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-canvas-templates', $ws_all, !empty($pg_settings_in_dialog),
            ((int) $ws_viewer['role'] === 0) ? '<button type="submit" form="' . h($ws_form) . '" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Save')) . '</button>' : '');
    }
}

// ── The parts' guides ──
// "How does this work?" under a part's line opens its numbered steps; on
// Pinegrap AI and Voice what is still missing stands at their top.
$ws_guide_missing = array(
    'ws-ai'    => ws_ai_schema_ready() ? ws_ai_missing() : array(),
    'ws-voice' => isset($ws_parts['ws-voice']) ? array_merge(ws_voice_missing(), ws_voice_speech_missing()) : array(),
);

foreach (ws_assistants_help_keys() as $ws_key) {
    // Only a keeper that is not set up has the button that opens its guide.
    if (($ws_key === 'ws-keeper') && !$ws_keeper_guide) {
        continue;
    }

    // Pinegrap AI's is opened from its drawer.
    if (isset($ws_parts[$ws_key]) || (($ws_key === 'ws-ai') && ws_ai_schema_ready())) {
        $pg_settings_modals[] = ws_settings_assistants_guide_drawer($ws_key, !empty($pg_settings_in_dialog), $ws_guide_missing[$ws_key] ?? array());
    }
}

// ── The rows, in their groups ──
$ws_card = pg_settings_fold_groups(ws_assistants_fold_filled($ws_parts));

if ($ws_card !== '') {
    $pg_settings_cards[] = $ws_card;
}
