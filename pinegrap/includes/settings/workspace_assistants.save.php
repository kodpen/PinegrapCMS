<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - what Assistants and agents writes: Claude's and Pinegrap
 * AI's connections, the daily digest (ws_digest_*), the site's content rules
 * (ws_content_rules), the voice message
 * transcripts and spoken answers
 * (ws_voice_*), the bulk delete switch and the assistant jobs of flows
 * (ws_assist_*, "Stop all" as ws_assist_stop_all), the largest context a
 * person may set (ws_talk_max_tokens) with the pane's Save, an agent
 * from its drawer
 * (ws_agent_save, value its id, 0 for a new one, and with any other save
 * every agent changed in a drawer shut since:
 * includes/workspace/agent_window_save.php), an assistant's permissions
 * from its window (ws_permission_save, value its key, and with any other save
 * what was moved in a window shut since:
 * includes/workspace/assistants_permission_save.php), then the job of the card
 * button that asked for the save: Claude's (ws_claude_test,
 * ws_claude_key_create, ws_claude_key_reset), Pinegrap AI's (ws_ai_test,
 * ws_ai_key_create), either's "Give the permission" (ws_claude_design_give,
 * ws_ai_design_give), an agent's (ws_agent_delete, ws_agent_asked_on),
 * a request row's (ws_agent_request_cancel, _retry,
 * _knock, value the request's id), the Site keeper's (ws_keeper_pause,
 * ws_keeper_go_on) or the MCP servers card's (ws_mcp_save,
 * ws_mcp_tools, ws_mcp_refresh, ... read by ws_mcp_settings_pressed()).
 *
 * Runs in the scope of includes/settings/screen.php or of
 * pg_settings_apply(), after the token check and after post_value() is
 * defined. The checks and the writes are the ones Workspace Settings uses
 * (ws_claude_settings_save(), ws_claude_settings_post(),
 * ws_agent_window_check() and ws_agents_settings_write(),
 * ws_agents_settings_act(), ws_agent_activity_post(), ws_ai_settings_check()
 * and _write(), ws_ai_settings_post(), ws_voice_settings_check() and
 * _write(), ws_mcp_settings_post()), so a form still open
 * there saves the same way.
 * Those cards are an administrator's: for anybody else their fields are drawn
 * disabled and not posted, and a posted one is left alone. Everything is
 * checked before anything is written: a refused value is marked on its field
 * and nothing is stored.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

// Create and Reset secret make and rotate an application key (includes/api/keys.php).
if (!defined('PG_API_PANEL')) {
    define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');

$ws_viewer = ws_viewer($user);
$ws_admin = ((int) $ws_viewer['role'] === 0);

// Claude's connection: written only when the card's fields came and differ
// from what is stored, as a write clears the routine's last error and wait.
// The routine's address and token are typed on Connections, not posted here.
$ws_claude = null;

if ($ws_admin && ws_claude_schema_ready() && isset($_POST['ws_claude_app_id'])) {
    $ws_claude = ws_claude_settings_input($_POST, 'ws_');

    if (!ws_claude_settings_changed($ws_claude, ws_claude_config(true))) {
        $ws_claude = null;
    }
}

// The daily digest: the hidden ws_digest_card says the card was posted, as
// an unticked switch is not. Checked before anything is written; written
// only when it differs.
$ws_digest = null;

if ($ws_admin && ws_claude_schema_ready() && (post_value('ws_digest_card') !== null)) {
    $ws_digest_writers = ws_digest_writers();
    $ws_digest_stored = ws_digest_config(true);
    $ws_digest = ws_digest_check(ws_digest_input($_POST), $ws_digest_stored, $ws_digest_writers, ws_digest_channels(array_keys($ws_digest_writers)),
        ws_digest_topics_offered(function_exists('ws_ai_tool_names') ? ws_ai_tool_names() : array()));

    foreach ($ws_digest['refused'] as $ws_field => $ws_sentence) {
        $liveform->mark_error('ws_digest_' . $ws_field, $ws_sentence);
    }

    if ($ws_digest['refused']) {
        return;
    }

    // Pinegrap AI writes it with the rights of the administrator who
    // switched it on (digest_ai.php).
    $ws_digest['digest']['by'] = ws_digest_by($ws_digest['digest'], $ws_digest_stored, (int) $ws_viewer['id']);
    $ws_digest = ws_digest_changed($ws_digest['digest'], $ws_digest_stored) ? $ws_digest['digest'] : null;
}

// The largest context a person may set (Use by person): the hidden
// ws_use_card says the card was posted. Checked before anything is
// written; written only when it differs.
$ws_cap = null;

if ($ws_admin && (post_value('ws_use_card') !== null) && pg_schema_has('config_text')) {
    $ws_cap = ws_assistant_use_cap_input(post_value('ws_talk_max_tokens'));

    if (!$ws_cap['ok']) {
        $liveform->mark_error('ws_talk_max_tokens', h($ws_cap['error']));
        return;
    }

    $ws_cap = ($ws_cap['tokens'] === ws_talk_site_cap()) ? null : $ws_cap['tokens'];
}

// The site's content rules: checked before anything is written, written only
// when they differ.
$ws_rules = null;

if ($ws_admin && isset($_POST['ws_content_rules']) && pg_schema_has('config_text')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');
    $ws_rules = ws_content_rules_posted($_POST['ws_content_rules'], post_value('ws_content_rules_was'), ws_content_rules());

    if (!$ws_rules['ok']) {
        $liveform->mark_error('ws_content_rules', h($ws_rules['error']));
        return;
    }

    $ws_rules = $ws_rules['text'];
}

// "Do not touch" takes so many records: one more is refused, not dropped.
if ($ws_admin && (post_value('ws_assist_card') !== null) && function_exists('ws_assist_ready') && ws_assist_ready()) {
    $ws_refused = ws_assist_site_never_refused($_POST, ws_assist_site_settings());

    if ($ws_refused !== '') {
        $liveform->mark_error('ws_assist_never_add', h($ws_refused));
        return;
    }
}

// The agents' drawers: the one whose Save asked for this save, and any other
// one something was changed in. Each by its id, checked before anything is
// written.
$ws_agent_id = post_value('ws_agent_save');
$ws_agent_id = is_scalar($ws_agent_id) ? (int) $ws_agent_id : null;
$ws_agents = array();

if (($ws_agent_id !== null) || isset($_POST['ws_agent_was'])) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_window_save.php');

    $ws_agent_deleted = post_value('ws_agent_delete');
    $ws_agents = ws_agent_window_check($ws_viewer, $_POST, $ws_agent_id, is_scalar($ws_agent_deleted) ? (int) $ws_agent_deleted : null);

    if ($ws_agents['refused']) {
        $liveform->mark_error('ws_agent[' . $ws_agents['refused']['id'] . '][' . $ws_agents['refused']['field'] . ']', h($ws_agents['refused']['error']));
        pg_settings_drawer_refused('pgset-ws-agent-' . $ws_agents['refused']['id']);
        return;
    }

    $ws_agents = $ws_agents['agents'];
}

// The assistants' permission windows: the one whose Save asked for this save,
// and any other one something was moved in. Each by its key, checked before
// anything is written. Its own check of the person, as Application Access lets
// roles 0 to 2 change an application.
$ws_permissions = array();

if ((post_value('ws_permission_save') !== null) || isset($_POST['ws_permission_was']) || isset($_POST['ws_permission_asked_was'])) {
    pg_api_panel_require('scopes');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permission_save.php');

    foreach (ws_permission_window_sent($_POST, post_value('ws_permission_save')) as $ws_permission_key) {
        $ws_permission_of = function ($field) use ($ws_permission_key) {
            return is_array($_POST[$field] ?? null) ? ($_POST[$field][$ws_permission_key] ?? null) : null;
        };
        $ws_permission_subject = ws_permission_window_subject($ws_permission_key);
        $ws_permission = ws_permission_window_check($ws_viewer, $ws_permission_subject, array(
            'was'       => $ws_permission_of('ws_permission_was'),
            'choices'   => $ws_permission_of('ws_permission'),
            'app_id'    => is_scalar($ws_permission_of('ws_permission_app')) ? (int) $ws_permission_of('ws_permission_app') : 0,
            'asked_was' => $ws_permission_of('ws_permission_asked_was'),
            'asked'     => $ws_permission_of('ws_permission_asked'),
        ), api_scope_groups('server'));

        if ($ws_permission['error'] !== '') {
            $liveform->mark_error('ws_permission[' . $ws_permission_key . '][' . $ws_permission['field'] . ']', h($ws_permission['error']));

            if ($ws_permission_subject) {
                pg_settings_drawer_refused(ws_permission_window_id($ws_permission_subject['key']));
            }

            return;
        }

        $ws_permissions[] = array($ws_permission_subject, $ws_permission);
    }
}

// Pinegrap AI's connection, checked before anything is written: its
// application may not be Claude's, as stored or as posted in this save.
$ws_ai = null;

if ($ws_admin && function_exists('ws_ai_schema_ready') && ws_ai_schema_ready() && isset($_POST['ws_ai_app_id'])) {
    $ws_ai = ws_ai_settings_input($_POST, 'ws_');

    if (ws_ai_settings_changed($ws_ai, ws_ai_config(true))) {
        $ws_claude_app = ($ws_claude !== null) ? (int) $ws_claude['app_id'] : (int) ws_claude_config()['app_id'];

        foreach (ws_ai_settings_check($ws_ai, $ws_claude_app) as $ws_field => $ws_sentence) {
            $liveform->mark_error('ws_ai_' . $ws_field, $ws_sentence);
        }

        if ($liveform->check_form_errors()) {
            return;
        }
    } else {
        $ws_ai = null;
    }
}

// The voice card: written only when its fields came and differ from what
// is stored, as a write clears the services' last errors and the wait.
$ws_voice = null;

if ($ws_admin && ws_voice_schema_ready() && isset($_POST['ws_voice_url'])) {
    $ws_voice = ws_voice_settings_for_stored(ws_voice_settings_input($_POST, 'ws_'), ws_voice_config(true));

    if (ws_voice_settings_changed($ws_voice, ws_voice_config(true), ws_voice_speech_config(true))) {
        foreach (ws_voice_settings_check($ws_voice, ws_voice_config()) as $ws_field => $ws_sentence) {
            $liveform->mark_error('ws_voice_' . $ws_field, $ws_sentence);
        }

        if ($liveform->check_form_errors()) {
            return;
        }
    } else {
        $ws_voice = null;
    }
}

if ($ws_claude !== null) {
    $ws_refused = ws_claude_settings_save($ws_claude, $ws_viewer);

    foreach ($ws_refused['refused'] as $ws_field => $ws_sentence) {
        $liveform->mark_error('ws_claude_' . $ws_field, $ws_sentence);
    }

    if ($ws_refused['refused']) {
        return;
    }

    log_activity(lang('the Claude connection of the workspace was changed'), (string) ($_SESSION['sessionusername'] ?? ''));

    if ($ws_refused['standing'] !== '') {
        $liveform->add_notice($ws_refused['standing']);
    }
}

if (($ws_cap !== null) && !ws_assistant_use_cap_save($ws_cap)) {
    $liveform->add_warning(lang('The largest context could not be saved.'));
}

if (($ws_rules !== null) && !ws_content_rules_save($ws_rules)) {
    $liveform->add_warning(lang('The content rules could not be saved.'));
}

if ($ws_digest !== null) {
    ws_digest_save($ws_digest);
    log_activity(lang('the daily digest of the workspace was changed'), (string) ($_SESSION['sessionusername'] ?? ''));
}

// Assistant jobs in flows: the hidden ws_assist_card says the card was
// posted, as its switches are not when off. Written only when it differs.
if ($ws_admin && (post_value('ws_assist_card') !== null) && function_exists('ws_assist_ready') && ws_assist_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_site_card.php');

    $ws_refused = ws_assist_site_card_save(ws_assist_site_input($_POST, ws_assist_site_settings()));

    if ($ws_refused !== '') {
        $liveform->add_warning($ws_refused);
    }
}

// The switches of the card this pane drew before the permission windows: a
// form still open with it saves the same way. ws_standing_was holds each
// switch as it was drawn.
if (post_value('ws_standing_was') !== null) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');

    if (!ws_standing_site_card_save($ws_viewer, $_POST['ws_standing_was'] ?? null, $_POST['ws_standing'] ?? null)) {
        $liveform->add_warning(lang('What an assistant may do without asking could not be saved.'));
    }
}

// Canvas templates: the hidden ws_canvas_templates_card says the card was
// posted; a template whose box is unticked is taken off the list.
if ($ws_admin && (post_value('ws_canvas_templates_card') !== null)) {
    ws_canvas_templates_settings_save(is_array($_POST['ws_canvas_template'] ?? null) ? $_POST['ws_canvas_template'] : array(), $liveform, $_POST['ws_canvas_templates_drawn'] ?? null);
}

$ws_agents_saved = 0;

foreach ($ws_agents as $ws_agent_id => $ws_agent) {
    $ws_standing = '';
    $ws_saved_id = ws_agents_settings_write($ws_viewer, $ws_agent, $ws_standing);

    if ($ws_saved_id > 0) {
        $ws_agents_saved++;

        if ($ws_standing !== '') {
            $liveform->add_notice($ws_standing);
        }

        // A schedule set here by somebody outside one of its private channels.
        if (((int) $ws_agent['values']['wake_every'] > 0) && ((int) $ws_agent['values']['wake_every'] !== (int) ($ws_agent['current']['wake_every'] ?? 0))) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_asked.php');
            $ws_wake_warning = ws_agent_asked_wake_warning($ws_viewer, $ws_saved_id);

            if ($ws_wake_warning !== '') {
                $liveform->add_warning($ws_wake_warning);
            }
        }

        // A new one's own drawer opens after its save, with its test:
        // workspace_assistants.php reads this once.
        if ($ws_agent_id === 0) {
            $_SESSION['software']['ws_assistant_added'] = $ws_saved_id;
        }
    } else {
        $liveform->add_warning(lang('The assistant was not saved: its application could not be made.'));
    }
}

if ($ws_agents_saved > 0) {
    $liveform->add_notice(($ws_agents_saved === 1) ? lang('The agent was saved.') : lang(array('string' => '{var:1} agents were saved.', 'vars' => $ws_agents_saved)));
}

$ws_warn = function ($sentence) use ($liveform) {
    $liveform->add_warning($sentence);
};

if ($ws_ai !== null) {
    ws_ai_settings_write($ws_ai, $liveform, $ws_warn, $ws_viewer);
}

// Its switch "Web search", apart from the connection: it checks no licence.
if ($ws_admin && function_exists('ws_ai_schema_ready') && ws_ai_schema_ready()) {
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
    ws_ai_web_switch_save(ws_ai_web_switch_sent($_POST));
}

if ($ws_voice !== null) {
    ws_voice_settings_write($ws_voice, $liveform, $ws_warn);
}

// Pinegrap AI's Create key or Try the connection.
foreach (array('ai_test', 'ai_key_create') as $ws_action) {
    if (post_value('ws_' . $ws_action) !== null) {
        ws_ai_settings_post($ws_viewer, $ws_action, $liveform, $user, true);
        break;
    }
}

// "Stop all" of Assistant jobs in flows, after the pane is saved.
if ($ws_admin && (post_value('ws_assist_stop_all') !== null) && function_exists('ws_assist_ready') && ws_assist_ready()) {
    $ws_carries = 0;
    $ws_count = ws_assist_site_stop_all((int) $ws_viewer['id'], $ws_carries);

    log_activity(lang(array('string' => 'every assistant job of the flows was stopped ({var:1})', 'vars' => $ws_count)), (string) ($_SESSION['sessionusername'] ?? ''));
    $liveform->add_notice(($ws_count > 0) ? lang(array('string' => '{var:1} assistant jobs were stopped. What was done stays.', 'vars' => $ws_count))
        : (($ws_carries > 0) ? lang('No assistant job was working. The Site keeper does not go on with the run that was cut.') : lang('No assistant job was working.')));
}

// The Site keeper's Pause and Go on; the move asks who may.
foreach (array('keeper_pause' => false, 'keeper_go_on' => true) as $ws_action => $ws_on) {
    if (post_value('ws_' . $ws_action) !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_card.php');

        if (ws_site_keeper_ready()) {
            ws_site_keeper_row_post($ws_viewer, $ws_on, $liveform, $ws_warn, time());
        }

        break;
    }
}

foreach ($ws_permissions as $ws_permission) {
    // A window is about the application it was drawn with: one chosen anew by
    // this same save, above, is given nothing by it.
    if ((int) (ws_permission_window_subject($ws_permission[0]['key'])['app']['id'] ?? 0) !== (int) $ws_permission[0]['app']['id']) {
        $liveform->add_warning(lang('Another application is chosen for this assistant now.'));
        continue;
    }

    ws_permission_window_save($ws_viewer, $ws_permission[0], $ws_permission[1], api_scope_groups('server'), $liveform, $ws_warn);
}

// An agent's Delete, and a request row's buttons.
foreach (array('agent_delete', 'agent_asked_on') as $ws_action) {
    $ws_value = post_value('ws_' . $ws_action);

    if (($ws_value !== null) && is_scalar($ws_value)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');

        ws_agents_settings_act($ws_viewer, $ws_action, (int) $ws_value, $liveform, $ws_warn);
    }
}

foreach (array('agent_request_cancel', 'agent_request_retry', 'agent_request_knock') as $ws_action) {
    $ws_value = post_value('ws_' . $ws_action);

    if (($ws_value !== null) && is_scalar($ws_value)) {
        ws_agent_activity_post($ws_viewer, $ws_action, $liveform, (int) $ws_value, true);
    }
}

// "Give the permission" on Claude's or Pinegrap AI's row, after its confirm:
// the page permission for the Studio's Assistant, given by whoever may change
// that application in Application Access (designer_ai_permission.php), not by
// administrators alone.
foreach (array('claude', 'ai') as $ws_agent) {
    if (post_value('ws_' . $ws_agent . '_design_give') !== null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer_ai_permission.php');

        $ws_given = pg_design_ai_give($user, $ws_agent);

        if ($ws_given['ok']) {
            $liveform->add_notice(lang(array('string' => 'The application {var:1} may now read and change page designs.', 'vars' => h($ws_given['app_name']))));
        } else {
            $liveform->add_warning(h($ws_given['error']));
        }

        break;
    }
}

// The Claude card's button that asked for this save: the rest of the pane is
// saved by now, so a refusal is a warning.
foreach (array('claude_test', 'claude_key_create', 'claude_key_reset', 'claude_key_narrow') as $ws_action) {
    if (post_value('ws_' . $ws_action) !== null) {
        ws_claude_settings_post($ws_viewer, $ws_action, $liveform, $user, true);
        break;
    }
}

// An MCP servers card button: a server's Save, its tools' Save or the warned
// declare, Ask again, Turn off or on, Remove, the site's or the reader's own
// sign-in, a ready-made connector's Add, Check the address or the short form
// after it. The rest of the pane is saved by now, so a refusal is a warning;
// what a refused form or the check kept goes to the pane drawn next, and a
// sign-in is handed to the dialog or the page as the address to go to.
$ws_mcp_pressed = ws_mcp_ready() ? ws_mcp_settings_pressed($_POST) : null;

if ($ws_mcp_pressed !== null) {
    $ws_mcp_relay = new ws_mcp_settings_relay($liveform);

    ws_mcp_settings_place(array('return' => pg_settings_url('workspace_assistants'), 'anchor' => '#pgset-ws-mcp', 'hold' => true));
    ws_mcp_settings_post($ws_viewer, $ws_mcp_pressed['action'], $ws_mcp_relay, $ws_mcp_pressed['input']);

    if ($ws_mcp_relay->kept) {
        $_SESSION['software']['ws_mcp_kept'] = $ws_mcp_relay->kept;
    }

    $ws_mcp_go = (string) ws_mcp_settings_place()['go'];

    if ($ws_mcp_go !== '') {
        pg_settings_go($ws_mcp_go);
    }
}
