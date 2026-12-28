<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Assistants and agents: Claude in the channels (its
 * connection, its key, the connection test, the latest requests and the
 * setup steps), Pinegrap AI in the channels (its switch, application, key,
 * connection test and the latest requests), the daily digest (who writes it,
 * when, where and on what), the site's content rules, the Workspace agents (each edited in a drawer with
 * its waiting and failed requests), the MCP servers, the voice message
 * transcripts and spoken answers (the services' addresses, models and keys),
 * the canvas templates, the assistant jobs
 * of flows (includes/workspace/assist_site_card.php) and each person's use
 * of the assistants (includes/workspace/assistant_use.php).
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card
 * as the card's own function draws it; the rows' order, lines and pills are
 * includes/workspace/assistants_fold.php, each part's line of help and its
 * guide drawer includes/workspace/assistants_help.php. Fills
 * $pg_settings_cards with the one list of rows. Which cards belong here is said once, in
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_help.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site_card.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/later.php');

$ws_form = !empty($pg_settings_in_dialog) ? 'pg_settings_modal_form' : 'pg_settings_page_form';
$ws_viewer = ws_viewer($user);
$ws_now = time();

// Each part's card and its line of state, by row key; drawn as rows at the
// end in ws_assistants_fold_order().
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

// ── Claude in the channels ──
$ws_card = ws_claude_settings_card('', $ws_viewer, $ws_credentials, $ws_form);

if ($ws_card !== '') {
    $ws_parts['ws-claude'] = array('html' => $ws_card) + ws_assistants_fold_claude(ws_assistants_fold_facts_claude(), $ws_now);
    // The set-up on claude.ai, as numbered steps, opened from the row.
    $pg_settings_modals[] = ws_settings_claude_setup_drawer(!empty($pg_settings_in_dialog), (int) $ws_viewer['role'] === 0);
    // The newest requests and the instructions' version, opened from the row.
    $pg_settings_modals[] = ws_settings_claude_requests_drawer($ws_viewer, !empty($pg_settings_in_dialog));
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

// ── Workspace agents ──
// Each agent's activity and form, and Add an agent, open in drawers whose
// fields and buttons join the settings form by its id.
$ws_all = '';
// The assistant the save before this draw added: read once, and never by the
// dialog's search index, which draws every category.
$ws_added = 0;

if (isset($_SESSION['software']['ws_assistant_added']) && !isset($_GET['search'])) {
    $ws_added = (int) $_SESSION['software']['ws_assistant_added'];
    unset($_SESSION['software']['ws_assistant_added']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');
}

$ws_card = ws_agents_settings_card($ws_viewer, $ws_form, $ws_all, $ws_added);

if ($ws_card !== '') {
    $ws_apps = ws_agents_settings_apps();
    $ws_agents = ws_agents_list();
    // Every agent's open and today's requests, read once for the drawers
    // and the row's line.
    $ws_requests = ws_agent_request_counts($ws_agents, $ws_now);
    $ws_parts['ws-agents'] = array('html' => $ws_card . pg_settings_later_script()) + ws_assistants_fold_agents(ws_assistants_fold_facts_agents($ws_agents, $ws_requests, $ws_now));

    // The model assistants' limits and tokens of the month, read once too.
    $ws_months = array();

    if (in_array('model', array_column($ws_agents, 'kind'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');
        $ws_months = ws_model_test_months($ws_agents);
    }

    // Each drawer's Requests (its figures and its waiting and failed
    // requests, read a row at a time) come when the drawer first opens; so
    // does an application agent's Security test.
    foreach ($ws_agents as $ws_agent) {
        if (isset($ws_months[(int) $ws_agent['id']])) {
            $ws_agent['month'] = $ws_months[(int) $ws_agent['id']];
        }

        $pg_settings_modals[] = ws_settings_agent_drawer($ws_agent, $ws_viewer, $ws_apps, array(), $ws_form, !empty($pg_settings_in_dialog), $ws_requests,
            pg_settings_later_url('workspace_assistants', 'agent-requests-' . (int) $ws_agent['id'], !empty($pg_settings_in_dialog)),
            pg_settings_later_url('workspace_assistants', 'agent-test-' . (int) $ws_agent['id'], !empty($pg_settings_in_dialog)));
    }

    if ((int) $ws_viewer['role'] === 0) {
        $pg_settings_modals[] = ws_settings_agent_drawer(null, $ws_viewer, $ws_apps, array(), $ws_form, !empty($pg_settings_in_dialog));
    }

    // More than five agents: every one in the drawer "Show all N" opens.
    if ($ws_all !== '') {
        $pg_settings_modals[] = ws_settings_assistants_all_drawer('ws-agents', $ws_all, !empty($pg_settings_in_dialog));
    }
}

// ── Pinegrap AI in the channels ──
$ws_card = function_exists('ws_ai_settings_card') ? ws_ai_settings_card('', $ws_viewer, $ws_form) : '';

if ($ws_card !== '') {
    // Under the card: what Claude reaches against what Pinegrap AI has, one
    // line a family (ai_parity.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
    $ws_card .= ws_ai_parity_card_html();
    $ws_parts['ws-ai'] = array('html' => $ws_card) + ws_assistants_fold_ai(ws_assistants_fold_facts_ai());
    // The newest requests, opened from the row.
    $pg_settings_modals[] = ws_settings_ai_requests_drawer($ws_viewer, !empty($pg_settings_in_dialog));
}

// ── Site keeper ──
// Nothing before the keeper is open (WS_SITE_KEEPER_OPEN).
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');
$ws_keeper = ws_site_keeper_part($ws_viewer);

if ($ws_keeper !== null) {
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

$ws_all = '';
$ws_card = ws_mcp_settings_card('', $ws_viewer, $ws_mcp_relay, $ws_form, $ws_all);

if ($ws_card !== '') {
    $ws_mcp_servers = ws_mcp_servers();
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

// ── Assistant jobs in flows ──
// The site's settings for the flow box "Complete with an assistant", its
// "Do not touch" drawer and "Stop all".
$ws_assist = ws_assist_site_card_values($ws_viewer, $ws_form);

if ($ws_assist !== null) {
    $ws_assist['in_dialog'] = !empty($pg_settings_in_dialog);
    $ws_parts['ws-assist'] = array('html' => ws_assist_site_card_html($ws_assist)) + ws_assistants_fold_assist($ws_assist['settings'], $ws_assist['today']);

    if ($ws_assist['admin']) {
        $pg_settings_modals[] = ws_settings_assist_never_drawer($ws_assist, !empty($pg_settings_in_dialog));
    }
}

// ── Changes without asking ──
// What each assistant may do for the whole site without asking; drawn for
// roles 0 to 2 alone.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');
$ws_standing = ws_standing_site_card_values($ws_viewer);

if ($ws_standing !== null) {
    $ws_parts['ws-standing'] = array('html' => ws_standing_site_card_html($ws_standing)) + ws_assistants_fold_standing($ws_standing);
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
    'ws-ai'    => isset($ws_parts['ws-ai']) ? ws_ai_missing() : array(),
    'ws-voice' => isset($ws_parts['ws-voice']) ? array_merge(ws_voice_missing(), ws_voice_speech_missing()) : array(),
);

foreach (ws_assistants_help_keys() as $ws_key) {
    if (isset($ws_parts[$ws_key])) {
        $pg_settings_modals[] = ws_settings_assistants_guide_drawer($ws_key, !empty($pg_settings_in_dialog), $ws_guide_missing[$ws_key] ?? array());
    }
}

// ── The rows ──
$ws_rows = array();

foreach (ws_assistants_fold_order() as $ws_key) {
    if (isset($ws_parts[$ws_key])) {
        $ws_rows[] = array('key' => $ws_key) + ws_assistants_fold_face($ws_key) + $ws_parts[$ws_key];
    }
}

$ws_card = pg_settings_fold($ws_rows);

// Whether the assistants may propose bulk deletes is set beside the panel's
// own deletion switch; the line under the rows leads there.
if ($ws_card !== '') {
    $pg_settings_cards[] = $ws_card . (ws_bulk_ready() ? ws_assistants_fold_bulk_line(pg_settings_may_open('security', $user)) : '');
}
