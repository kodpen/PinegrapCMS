<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Workspace drawer of a record's own screen, read the first time it is
 * opened (assets/js/workspace_record.js):
 *
 *   workspace_record_drawer.php?type=order&id=12
 *     -> { status, config, tags, fields, scripts }: the settings of the
 *     Workspace script and the files it needs (ws_record_drawer_parts())
 *
 * The button was drawn with the page, maybe hours ago: every right is asked
 * again here, and somebody who lost one is answered nothing but the refusal.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');

/**
 * Answers in JSON and stops.
 *
 * @param array $payload
 * @param int   $status
 */
function ws_record_drawer_respond($payload, $status = 200)
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    set_response_code($status);

    print json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    exit;
}

// Before validate_user(), which sends a signed-out request to the sign-in
// page: the drawer could then only say that it was not loaded.
if (pg_session_user_id(isset($_SESSION) ? $_SESSION : array()) === 0) {
    ws_record_drawer_respond(array('status' => 'error', 'message' => lang('Your session has expired. Please sign in again.')), 401);
}

$user = validate_user();

require_once(PG_FUNCTIONS_DIR . '/includes/fn/session_release.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Nothing below writes to the session: the page's other requests need not wait.
pg_session_release();

$type = (isset($_GET['type']) && is_string($_GET['type'])) ? $_GET['type'] : '';
$id = (isset($_GET['id']) && is_string($_GET['id'])) ? (int) $_GET['id'] : 0;
$viewer = ws_record_drawer_viewer($user, $type, $id);

if ($viewer === null) {
    log_activity(lang('access denied to the workspace'), $_SESSION['sessionusername'] ?? '');
    ws_record_drawer_respond(array('status' => 'error', 'message' => lang('Access denied.')), 403);
}

ws_record_drawer_respond(array('status' => 'success') + ws_record_drawer_parts($viewer));
