<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * System Status - the keys of assistants that reach more than the request
 * they work on: Claude's as it was before the update, and the application
 * agents without the switch "Works only on what it is asked".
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
 * The line's rows: each key by name, with where it is changed. A notice, not
 * scored and mailed to nobody. Pure but for lang().
 *
 * @param bool     $claude  Claude's key is as before
 * @param string[] $handles the agents' handles
 * @param string   $url     the settings' address
 * @return array|null count, rows; null while there is nothing to say
 */
function pg_key_reach_status_of($claude, $handles, $url)
{
    $rows = array();

    if ($claude) {
        $rows[] = array('label' => lang('Claude\'s key'), 'state' => 'info', 'when' => '', 'href' => $url . '#pgset-ws-permissions');
    }

    foreach ((array) $handles as $handle) {
        $rows[] = array('label' => '@' . $handle, 'state' => 'info', 'when' => '', 'href' => $url . '#pgset-ws-permissions');
    }

    return $rows ? array('count' => count($rows), 'rows' => $rows) : null;
}

/**
 * @return array|null pg_key_reach_status_of()
 */
function pg_key_reach_status()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_key_reach.php');

    return pg_key_reach_status_of(ws_claude_key_state() === 'before', array_column(ws_agents_not_asked_only(), 'handle'), 'settings_workspace_assistants.php');
}
