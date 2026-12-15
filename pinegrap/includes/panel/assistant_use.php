<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - "Use by person" in Site Settings > Assistants and agents
 * (includes/workspace/assistant_use.php).
 *
 *   pg_panel_assistant_use_by_person  the period's figures by person; with
 *                                     person and on, that member's switch
 *                                     "May use assistants" saved first
 *
 * The general gate lets Administrators and Designers past; the token, then
 * the row's own gate (Administrators only), are checked here.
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

function pg_panel_assistant_use_by_person($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    validate_token();

    $user = validate_user();
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_use.php');

    $viewer = ws_viewer($user);

    if (!ws_assistant_use_may($viewer)) {
        return array('status' => 'error', 'message' => lang('Access denied'));
    }

    if (!ws_ai_schema_ready()) {
        return array('status' => 'error', 'message' => lang('The figures could not be read. Try again.'));
    }

    $request = is_array($request) ? $request : array();

    // A switch turned in the table: saved before the figures are read, so
    // the answer draws it as stored.
    if (isset($request['person'])) {
        if (!ws_assistant_use_set($viewer, (int) $request['person'], ((string) ($request['on'] ?? '') === '1'))) {
            return array('status' => 'error', 'message' => lang('This person\'s switch cannot be changed here.'));
        }
    }

    $now = time();
    $bounds = ws_assistant_use_bounds($request['period'] ?? '', $now);

    return ws_assistant_use_answer($bounds, ws_assistant_use_read($bounds, $now));
}
