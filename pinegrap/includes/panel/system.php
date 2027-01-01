<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Panel actions - the System Status widget's jobs.
 *
 *   database_deep_check       the full CHECK TABLE sweep
 *   server_rules_ask          asks the web server whether its rules run
 *   server_config_repair      writes the missing web.config / .htaccess rules
 *   write_permissions_repair  opens the folders and files the server cannot
 *                             write
 *   purge_cache               clears the caches without leaving the dashboard
 *   ca_bundle_update          replaces data/cacert.pem with the current list
 *   problem_report_send       sends the problem report now (Site Settings)
 *   feedback_send             sends the account menu's Send feedback window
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');

function pg_panel_database_deep_check($request, $action)
{
    // The full CHECK TABLE sweep, on request instead of on every dashboard
    // load. The routine sweep behind the System Status widget uses the
    // cheap MyISAM flags and leaves alone the engines that ignore them;
    // the thorough pass lives here, where an operator decides when the
    // site can afford it.
    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    // Same gate as the widget that reports the result.
    if ((int) $user['role'] >= 3) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    // A write from the panel session needs the session token like every
    // other one; a password-authenticated API request is waived inside
    // validate_token().
    validate_token();

    // This reads every row and every index of every table. On a large
    // database that is minutes, so it releases the session lock first --
    // otherwise the operator's own next page load queues behind it -- and
    // lifts the execution limit, because a sweep killed halfway leaves the
    // report it was building unwritten.
    session_write_close();

    // The sweep and its sentence are shared with a ticked line of the
    // Maintenance scan (includes/fn/maintenance_scan_fix.php).
    $deep = pg_maintenance_job_database_deep();

    respond(array(
        'status' => 'success',
        'message' => $deep['message'],
        // The tile that starts this is one of the health tiles and has a
        // health tile's room -- a couple of words. The sentence above goes
        // in the row beneath it; this is what fits on the tile itself.
        'summary' => $deep['summary'],
    ));
}

function pg_panel_server_rules_ask($request, $action)
{
    // Sent by the System Status card once it is drawn, for an administrator
    // alone: it writes two files for a moment and sends a request.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array('status' => 'error', 'message' => lang('Access denied.')));
    }

    validate_token();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

    // Up to three seconds: the next page must not queue behind them.
    session_write_close();

    $before = pg_server_rules_asked_mark(pg_server_rules_asked());

    respond(array(
        'status'  => 'success',
        'changed' => pg_server_rules_asked_mark(pg_server_rules_ask()) !== $before,
    ));
}

function pg_panel_server_config_repair($request, $action)
{
    // Write the missing rules into the web.config / .htaccess in the web
    // root. What gets written and how is in includes/server_config.php;
    // this is the door.
    //
    // Administrator only. The general gate in api.php lets a designer through,
    // and a designer is trusted with the look of the site, not with the
    // file that decides what the whole server will and will not hand out.
    // The rest of the widget stands behind role < 3, so the tile that
    // starts this is drawn for role 0 alone rather than being offered to
    // people it would refuse.
    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    // A write from the panel session needs the session token like every
    // other one; a password-authenticated API request is waived inside
    // validate_token().
    validate_token();

    // The write, the cache and the sentence are shared with a ticked line
    // of the Maintenance scan (includes/fn/maintenance_scan_fix.php).
    $server_config = pg_maintenance_job_server_config();

    respond(array(
        'status' => $server_config['status'],
        'message' => $server_config['message'],
        'summary' => $server_config['summary'],
    ));
}

function pg_panel_write_permissions_repair($request, $action)
{
    // Open the folders and files of the software the web server cannot
    // write to, from the System Status widget. The scan and the chmod are
    // pg_write_permission_scan() / pg_write_permission_repair() in
    // functions.php; this is the door.
    //
    // Administrator only, like the rules file: this changes who may write
    // into the software directory, which is not the same authority as
    // clearing a cache.
    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    // A write from the panel session needs the session token like every
    // other one; a password-authenticated API request is waived inside
    // validate_token().
    validate_token();

    // The repair, its Site Log line and the cache are shared with a ticked
    // line of the Maintenance scan (includes/fn/maintenance_scan_fix.php).
    $permissions = pg_maintenance_job_write_permissions();

    respond(array(
        'status' => ($permissions['status'] === 'error') ? 'error' : 'success',
        'message' => $permissions['message'],
        'summary' => $permissions['summary'],
    ));
}

function pg_panel_purge_cache($request, $action)
{
    // Clearing the caches from the System Status widget, without leaving
    // the dashboard.
    //
    // purge_cache.php does the same work and then redirects to
    // settings.php. That is the right ending for a link pressed on the
    // settings screen and the wrong one for a tile on a card: the operator
    // pressed a button on the dashboard and landed on another page, with
    // the widget they were reading left behind. Both doors call
    // pg_purge_caches(), so the two cannot come to clear different things.
    //
    // Manager and above, matching purge_cache.php's own
    // validate_area_access($user, 'manager') -- written here as a role test
    // because that function answers in HTML, and an HTML refusal reaches a
    // caller expecting JSON as "unexpected token <".
    // Exempt: an ended session gets the JSON refusal here, before
    // validate_user() could redirect the request to the sign-in page.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    if ((int) $user['role'] >= 3) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    // A write from the panel session needs the session token like every
    // other one; a password-authenticated API request is waived inside
    // validate_token().
    validate_token();

    $purge_result = pg_purge_caches();

    log_activity(
        lang(array('string' => 'Cache purged ({var:1}).', 'vars' => array($purge_result['message']))),
        $_SESSION['sessionusername']
    );

    respond(array(
        'status'  => 'success',
        'message' => lang(array('string' => 'Cache cleared: {var:1}', 'vars' => array($purge_result['message']))),
        // Two words is what the row's own state line holds; the sentence
        // above goes in the panel that opens under it.
        'summary' => lang('Cleared'),
    ));
}

function pg_panel_ca_bundle_update($request, $action)
{
    // Replace data/cacert.pem with the current Mozilla root list, from the
    // System Status widget. The download, the checks and the atomic swap
    // are pg_ca_bundle_update() in includes/fn/update.php; this is the
    // door.
    //
    // Administrator only, and the token is checked as well as the
    // session: this writes the file that decides which certificates every
    // outbound connection will trust, which is the same authority as the
    // web server rules file, not the same as clearing a cache. The row is
    // drawn for every role that sees the widget, its button for role 0
    // alone, so nobody is offered a control that would refuse them.
    $user = validate_user();

    if ((int) $user['role'] !== 0) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    validate_token();

    // The download may take a while on a slow link; the operator's own
    // next page load should not queue behind it.
    session_write_close();

    // The download, its Site Log line and the sentence are shared with a
    // ticked line of the Maintenance scan (includes/fn/maintenance_scan_fix.php).
    $ca_bundle = pg_maintenance_job_ca_bundle();

    respond(array(
        'status'  => ($ca_bundle['status'] === 'error') ? 'error' : 'success',
        'message' => $ca_bundle['message'],
        // Two words for the row's own state line; the sentence above goes
        // in the panel that opens under it.
        'summary' => $ca_bundle['summary'],
    ));
}

function pg_panel_problem_report_send($request, $action)
{
    // Send now on the Problem report card (Site Settings › Updates and
    // maintenance). Manager and above, as the settings screen the card sits
    // on; the token is checked as for every write. The send itself, its
    // refusals (off, hosted or demo mode, a wait Kodpen asked for) and the
    // state it writes are pg_problem_report_send()'s.
    if (!USER_LOGGED_IN) {
        respond(panel_login_refusal());
    }
    $user = validate_user();

    if ((int) $user['role'] >= 3) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    validate_token();

    // The call may take a while; the operator's next page load should not
    // queue behind it.
    session_write_close();

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

    $problem_report_sent = pg_problem_report_send(false);

    respond(pg_problem_report_send_message($problem_report_sent['result']));
}

function pg_panel_feedback_send($request, $action)
{
    // The account menu's Send feedback window, for every signed-in panel
    // user (the gate checks the session); the token is checked as for every
    // write. Never in demo mode or under a private label, where the row is
    // not drawn. The send is tried once: on any failure the window keeps the
    // text and the person sends again.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/vendor_feedback.php');

    validate_token();

    if (!pg_vendor_feedback_shown(defined('PRIVATE_LABEL') && PRIVATE_LABEL, pg_demo())) {
        respond(array(
            'status' => 'error',
            'message' => lang('Access denied.'),
        ));
    }

    // The call may take a while; the person's next page load should not
    // queue behind it.
    session_write_close();

    $now = time();
    $sent = pg_vendor_feedback_send(array(
        'text'         => isset($request['text']) ? $request['text'] : '',
        'screen'       => isset($request['screen']) ? $request['screen'] : '',
        'reply_email'  => isset($request['reply_email']) ? $request['reply_email'] : '',
        'include_site' => !empty($request['include_site']),
    ), array('now' => $now));

    respond(pg_vendor_feedback_message($sent['result'], $sent['hold_until'], $now));
}
