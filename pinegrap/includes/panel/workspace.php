<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the workspace.
 *
 *   pg_panel_ws  ws_* - every workspace action
 *                (includes/workspace/actions.php; a channel's agents in
 *                includes/workspace/channel_agents_panel.php, a person's
 *                card in includes/workspace/person_card.php, a channel's
 *                task fields in includes/workspace/task_fields.php; what a
 *                saved leave says of bookings in
 *                includes/workspace/leave_bookings.php)
 *
 * Called by pg_panel_dispatch() (includes/panel/actions.php); see that file
 * for the contract.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_PANEL_ACTIONS')) {
    exit;
}

function pg_panel_ws($request, $action)
{
    // Workspace
    // Session + CSRF token here; who may read, post, assign and plan is
    // decided in includes/workspace/actions.php.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

    // A channel's agents in its settings (channel_agents_panel.php).
    if (in_array($action, ws_channel_agents_actions(), true)) {
        respond(ws_channel_agents_action($action, $request));
    }

    // A model assistant's ability test, from Site Settings.
    if (in_array($action, array('ws_model_test_start', 'ws_model_test_step', 'ws_model_test_stop'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_run.php');
        respond(ws_model_test_action($action, $request));
    }

    // The card an agent's request for a push door puts over a channel's
    // message box. Before the answers kept for a write sent again: its body
    // holds a token.
    if (in_array($action, array('ws_agent_door_ask_token', 'ws_agent_door_ask_dismiss'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_door_ask.php');
        respond(ws_agent_door_ask_action($action, $request));
    }

    // An application agent's security test, from Site Settings.
    if (in_array($action, array('ws_agent_test_start', 'ws_agent_test_look', 'ws_agent_test_stop'), true)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_security_test_card.php');
        respond(ws_agent_test_action($action, $request));
    }

    // The Site keeper's screen (site_keeper.php).
    if (strpos((string) $action, 'ws_site_keeper_') === 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
        respond(in_array($action, ws_keeper_screen_actions(), true) ? ws_keeper_screen_action($action, $request) : ws_action_error(lang('Invalid action.')));
    }

    // The models a provider lists, for a model assistant's form.
    if ($action === 'ws_model_list') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');
        respond(ws_model_list_action($request));
    }

    // A person's card on their name or picture (person_card.php).
    if (in_array($action, ws_person_card_actions(), true)) {
        respond(ws_person_card_action($action, $request));
    }

    // A channel's own task fields: the window, a drawer row's value
    // (task_fields.php).
    if (in_array($action, ws_task_field_panel_actions(), true)) {
        respond(ws_task_field_panel_action($action, $request));
    }

    // A write sent again after its answer was lost is given that answer.
    require_once(PG_FUNCTIONS_DIR . '/includes/panel/sent_once.php');

    respond(pg_panel_sent_once($action, $request, (int) USER_ID, function () use ($action, $request) {
        $answer = ws_handle_action($action, $request);

        // A leave or a holiday saved over bookings names them. Inside the
        // write, so an answer given again says it too.
        if ($action === 'ws_event_save') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/leave_bookings.php');

            $answer = ws_leave_bookings_answer($answer, array('id' => (int) USER_ID, 'role' => (int) USER_ROLE));
        }

        return $answer;
    }));
}
