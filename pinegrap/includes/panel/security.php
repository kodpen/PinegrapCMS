<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - Site Settings > Maintenance scan: its Scan now and the
 * Security Scan's findings in its rows (includes/fn/maintenance_scan_pane.php).
 *   maintenance_scan_step  Scan now: works on the joined scan for a few
 *                          seconds a request; the pane asks again until the
 *                          answer says done, then draws what it returns.
 *   maintenance_tools_row  The Tools row after the pane, when the status
 *                          checks were not cached (a read).
 *   maintenance_scan_fix   Fix the selected: runs the fix of each ticked
 *                          line, a few seconds a request; what it did not
 *                          reach is answered "Not run yet" and sent again.
 *   clean_up_list          Clean Up's list, read when a door opens it.
 *   clean_up_run           Clean Up's delete; answers what went, the paths
 *                          that stay, the list read again and the pane's
 *                          head and rows.
 *   security_scan_step     The Security Scan alone, a few seconds a request.
 *   signature_left_list    The signature drawings no record points at.
 *   signature_left_run     Moves the first batch of them to the Recycle Bin.
 *   security_scan_act      Quarantine, Restore, Ignore, Reopen or Turn it off
 *                          on one finding; answers with the pane's head and
 *                          rows drawn again.
 *
 * All are open to Manager and above: the general gate checks the session,
 * these the role and the token.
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

// Seconds of one Scan now request.
define('PG_SECURITY_SCAN_STEP_SECONDS', 8);

/**
 * The session user when the role may use the Firewall settings; answers 403
 * in JSON otherwise. The handler checks the token after it.
 *
 * @return array
 */
function pg_panel_security_scan_user()
{
    $user = validate_user();

    if ((int) $user['role'] > 2) {
        http_response_code(403);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    return $user;
}

/**
 * The pane's head, its Problems and Quarantine and ignored rows and their
 * closed lines as the answer carries them, with the Security Scan's run line.
 *
 * @param array $state The Security Scan's run state
 * @return array
 */
function pg_panel_security_scan_view(array $state)
{
    global $user;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

    $view = pg_maintenance_scan_view((int) $user['role'], $user);

    return array(
        'line'     => pg_security_section_run_line($state, pg_security_files_last_unjudged()),
        'head'     => $view['head'],
        'problems' => $view['problems'],
        'list'     => $view['list'],
        'faces'    => $view['faces'],
    );
}

function pg_panel_security_scan_step($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();
    validate_token();

    if (!pg_security_finding_ready()) {
        http_response_code(409);
        respond(array('status' => 'error', 'message' => lang('The scan is ready once the upgrade has run.')));
    }

    // The operator's next page must not queue behind the scan.
    session_write_close();

    $run = pg_security_scan_run(PG_SECURITY_SCAN_STEP_SECONDS);
    $answer = array('status' => 'success', 'done' => $run['done'], 'busy' => $run['busy']);

    if ($run['done']) {
        return $answer + pg_panel_security_scan_view($run['state']);
    }

    return $answer + array('line' => h(pg_security_scan_progress($run['state'])));
}

function pg_panel_security_scan_act($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();

    // Quarantine and Restore move files: a GET, whose token a link or a log
    // may carry, changes nothing.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    validate_token();
    $act = isset($request['act']) && is_string($request['act']) ? $request['act'] : '';
    $result = pg_security_finding_act((int) ($request['id'] ?? 0), $act, $request['note'] ?? '', (int) $user['id']);

    if (!$result['ok']) {
        http_response_code(409);
    }

    return array('status' => $result['ok'] ? 'success' : 'error', 'message' => $result['message'])
        + (isset($result['unchecked']) ? array('unchecked' => $result['unchecked']) : array())
        + pg_panel_security_scan_view(pg_security_scan_stored_state());
}

function pg_panel_maintenance_scan_step($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

    // The operator's next page must not queue behind the scan.
    session_write_close();

    $run = pg_maintenance_scan_run(PG_SECURITY_SCAN_STEP_SECONDS);

    $view = pg_maintenance_scan_view((int) $user['role'], $user);

    return array(
        'status'   => 'success',
        'done'     => $run['done'],
        'busy'     => $run['busy'],
        'head'     => $view['head'],
        'problems' => $view['problems'],
        'list'     => $view['list'],
        'faces'    => $view['faces'],
    );
}

function pg_panel_maintenance_tools_row($request, $action)
{
    // Kept global: the status checks reach helpers that read `global $user`.
    global $user;

    $user = pg_panel_security_scan_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_tools.php');

    // The checks can take seconds (file integrity, the write permission
    // walk, the CA store probe); the session is not held through them.
    session_write_close();

    $part = pg_maintenance_tools_row_part(get_system_status_checks(), (int) $user['role']);

    return array(
        'status' => 'success',
        'html'   => $part ? $part['html'] : '',
        'face'   => $part ? $part['face'] : null,
    );
}

function pg_panel_maintenance_scan_fix($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();

    // A fix changes files and records: a GET changes nothing.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

    // The operator's next page must not queue behind the fixes.
    session_write_close();

    // The ticks come from the request alone, never from a stored state.
    $run = pg_maintenance_scan_fix_run($request['ids'] ?? array(), $request['note'] ?? '', $user, PG_MAINTENANCE_SCAN_FIX_SECONDS);

    if ($run['busy']) {
        return array('status' => 'success', 'busy' => true, 'results' => array());
    }

    $view = pg_maintenance_scan_view((int) $user['role'], $user);

    // The line above the list counts the whole run: the rounds before this
    // one, as the client kept them, and this one.
    $before = (isset($request['before']) && is_array($request['before'])) ? $request['before'] : array();
    $whole = array();

    foreach ($run['counts'] as $key => $count) {
        $whole[$key] = $count + max(0, (int) ($before[$key] ?? 0));
    }

    return array(
        'status'    => 'success',
        'busy'      => false,
        'summary'   => pg_maintenance_scan_fix_result_html($whole),
        'results'   => $run['results'],
        'counts'    => $run['counts'],
        'unchecked' => $run['unchecked'],
        'head'      => $view['head'],
        'list'      => $view['list'],
        'faces'     => $view['faces'],
    );
}

function pg_panel_clean_up_list($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

    // The walk of the software folder must not hold the operator's session.
    session_write_close();

    return pg_clean_up_list_answer(pg_clean_up_read());
}

function pg_panel_clean_up_run($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();

    // A delete changes files and records: a GET changes nothing.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_pane.php');

    session_write_close();

    // Never while a scan writes its state or a Fix the selected runs: wait
    // as long as one of their rounds, then say so.
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())), " . (PG_MAINTENANCE_SCAN_FIX_SECONDS + 2) . ")") !== 1) {
        return array('status' => 'success', 'busy' => true, 'ok' => false, 'message' => lang('A scan is running. Try again in a moment.'), 'warning' => '');
    }

    // The key of the list the person saw: a list that changed since then
    // deletes nothing and is drawn again.
    $said = pg_clean_up_run_answer(pg_clean_up_delete(isset($request['key']) ? (string) $request['key'] : ''));

    // With no retired place left the Problems line is settled at once.
    if (!pg_maintenance_scan_clean_up_present()) {
        $state = pg_maintenance_scan_state(json_decode((string) db_value("SELECT value FROM config_text WHERE name = '" . e(PG_MAINTENANCE_SCAN_STATE) . "'"), true));
        pg_config_text_save(PG_MAINTENANCE_SCAN_STATE, json_encode(pg_maintenance_scan_fix_state_after($state, array('tool:clean_up'))));
    }

    db_value("SELECT RELEASE_LOCK(CONCAT('pg_maintenance_scan_', MD5(DATABASE())))");

    pg_system_status_forget();

    $view = pg_maintenance_scan_view((int) $user['role'], $user);
    $list = pg_clean_up_list_answer(pg_clean_up_read());
    $tools = pg_maintenance_tools_row_lines(pg_maintenance_tools_list(pg_maintenance_tools_facts(), (int) $user['role']));

    return array(
        'status'   => 'success',
        'busy'     => false,
        'ok'       => $said['ok'],
        'message'  => $said['message'],
        'warning'  => $said['warning'],
        'html'     => $list['html'],
        'head'     => $view['head'],
        'problems' => $view['problems'],
        'faces'    => $view['faces'] + array('tools' => pg_maintenance_fold_tools($tools)),
    );
}

function pg_panel_signature_left_list($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();
    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/signature_leftovers.php');

    // Every text column is read: the operator's next page must not wait.
    session_write_close();

    return pg_signature_left_answer(pg_signature_left_read());
}

function pg_panel_signature_left_run($request, $action)
{
    // Kept global: helpers read the session user through `global $user`;
    // see includes/panel/actions.php.
    global $user;

    $user = pg_panel_security_scan_user();

    // A delete changes files and records: a GET changes nothing.
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        http_response_code(405);
        respond(array('status' => 'error', 'message' => lang('Access denied')));
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/signature_leftovers.php');

    session_write_close();

    // One delete at a time: a second press waits for the first one's list.
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_signature_left_', MD5(DATABASE())), 5)") !== 1) {
        return array('status' => 'success', 'busy' => true, 'ok' => false, 'message' => lang('The drawings are being moved already. Try again in a moment.'), 'warning' => '');
    }

    $said = pg_signature_left_said(pg_signature_left_delete((isset($request['key']) && is_string($request['key'])) ? $request['key'] : '', $user));

    db_value("SELECT RELEASE_LOCK(CONCAT('pg_signature_left_', MD5(DATABASE())))");

    return array('busy' => false) + $said + pg_signature_left_answer(pg_signature_left_read());
}
