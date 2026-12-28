<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
pg_widget_load('account');

$liveform = new liveform('change_password');

validate_token_field();

$liveform->add_fields_to_session();

// Every field of the form holds one value. One posted as an array
// (password_hint[]=) counts as not given: it reached mb_strtolower(), the
// sign-in check and the password hash and stopped the request on PHP 8.
pg_liveform_single_values($liveform, array('email_address', 'current_password', 'new_password', 'new_password_verify', 'password_hint'));

// A designed page (the change_password widget) names itself in return_to:
// errors go back there, and the confirmation follows the widget's send_to.
// pg_controls lists what the widget drew; a hint it left out is kept.
$pg_return_to = pg_sw_return_to();
$pg_controls  = pg_sw_posted_controls();
$pg_error_url = ($pg_return_to !== '') ? $pg_return_to : get_page_type_url('change password');

// A signed-in Google-only account (algo 3) has no current password to type:
// this request sets the account's FIRST password. The bypass is tied strictly
// to the session identity - in this mode the posted email cannot pick the
// account, only the session user's own row is written.
$pg_set_password_mode = false;
if (isset($_SESSION['sessionuserid']) && $_SESSION['sessionuserid']) {
    $pg_set_password_mode = ((int) db_value("SELECT user_password_algo FROM user WHERE user_id = '" . (int) $_SESSION['sessionuserid'] . "'") === 3);
}

// validate required fields
$liveform->validate_required_field('email_address', lang('Email or username is required.'));
if (!$pg_set_password_mode) {
    $liveform->validate_required_field('current_password', lang('Current Password is required.'));
}
$liveform->validate_required_field('new_password', lang('New Password is required.'));
$liveform->validate_required_field('new_password_verify', lang('Please type new password again.'));

// Set-password mode: the account is the session's own; no password exists to
// verify. Otherwise validate the login as always.
if ($pg_set_password_mode) {
    $change_user_id = (int) $_SESSION['sessionuserid'];

// if there is not already an error for email_address and current password fields, validate login
} elseif (($liveform->check_field_error('email_address') == false) && ($liveform->check_field_error('current_password') == false)) {
    $pg_login_identifier = $liveform->get_field_value('email_address');

    // Verifying the current password is a sign-in in everything but name, and
    // this form is reachable without a session, so it is counted against the
    // same address and account limits as index.php. Without them this handler
    // is an unthrottled oracle for any account's password.
    check_banned_ip_addresses('login');
    pg_login_throttle_guard($pg_login_identifier);

    // The sign-in question screen cannot stand in for this form (it carries
    // no new-password fields), so once the failures reach the question
    // threshold the attempt is refused outright, before the password is
    // looked at. Signing in at the login form clears the account's counter.
    if (pg_login_captcha_required($pg_login_identifier)) {
        log_activity(pg_log_lang(array('string' => 'access denied to change password (too many failed attempts) (email or username: {var:1})', 'vars' => array($pg_login_identifier))), 'UNKNOWN');
        $liveform->mark_error('current_password', lang('There have been several failed sign-in attempts for this account or from this address. Please sign in first, then change your password.'));
        pg_password_fields_clear($liveform, array('current_password', 'new_password', 'new_password_verify'));
        go($pg_error_url);
    }

    // if login is not valid, check which part of login is invalid. Raw password
    // now; validate_login() returns the user id, which we reuse below.
    $change_user_id = validate_login($pg_login_identifier, $liveform->get_field_value('current_password'));
    if ($change_user_id === false) {
        // A wrong password is counted before the visitor is told which half
        // was wrong, so the counter cannot be avoided by reading the message.
        pg_login_record_failure($pg_login_identifier);

        // The site log records which half was wrong; the visitor gets one
        // message for both, so the form does not tell which accounts exist.
        if (validate_username($liveform->get_field_value('email_address')) == true) {
            log_activity(pg_log_lang(array('string' => 'access denied to change password (password invalid) (email or username: {var:1})', 'vars' => array($liveform->get_field_value('email_address')))), 'UNKNOWN');
        } else {
            log_activity(pg_log_lang(array('string' => 'access denied to change password (email or username invalid: {var:1})', 'vars' => array($liveform->get_field_value('email_address')))), 'UNKNOWN');
        }

        $liveform->mark_error('current_password', pg_login_refused_message(false, true));
        $liveform->assign_field_value('current_password', '');

    // The current password is right: forget this account's failures, as a
    // successful sign-in does.
    } else {
        pg_login_throttle_pass($pg_login_identifier);
    }
}

// if there is not already an error for the new password fields, check to see if new password and new password verify do not match
if (($liveform->check_field_error('new_password') == false) && ($liveform->check_field_error('new_password_verify') == false)) {
    if ($liveform->get_field_value('new_password') != $liveform->get_field_value('new_password_verify')) {
        $liveform->mark_error('new_password', lang('The two new passwords you entered did not match.'));
        $liveform->mark_error('new_password_verify');
        $liveform->assign_field_value('new_password', '');
        $liveform->assign_field_value('new_password_verify', '');
    }
}

// A new password is strong while Require Strong Password is on, and at
// least pg_password_min_length() characters long while it is off.
$password_refusal = (($liveform->check_field_error('new_password') == false) && ($liveform->check_field_error('new_password_verify') == false))
    ? pg_password_refusal($liveform->get_field_value('new_password'), (STRONG_PASSWORD == true), lang('The new password you entered does not meet the requirements. Please enter a different new password.'))
    : '';
if ($password_refusal !== '') {
    $liveform->mark_error('new_password', $password_refusal);
    $liveform->mark_error('new_password_verify');
    $liveform->assign_field_value('new_password', '');
    $liveform->assign_field_value('new_password_verify', '');
}

// Check to see if the new password is in the password hint, and mark an error if so.
if (($liveform->get_field_value('password_hint') != '') && ($liveform->get_field_value('new_password') != '')) {
    if (
        ($liveform->get_field_value('password_hint') == $liveform->get_field_value('new_password'))
         || (mb_strpos(mb_strtolower($liveform->get_field_value('password_hint')), mb_strtolower($liveform->get_field_value('new_password'))) !== false) 
       ) {
            $liveform->mark_error('password_hint', lang('Your password hint cannot contain your password.'));
            $liveform->assign_field_value('password_hint', '');
    }
}

// if an error exists, then send user back to previous screen
if ($liveform->check_form_errors()) {
    // The classic screen would print the passwords back into the page.
    pg_password_fields_clear($liveform, array('current_password', 'new_password', 'new_password_verify'));
    go($pg_error_url);
}

// Get the actual username for the user, because the user probably entered
// an email address for the username field.  We need the actual username
// because it is important that we store the actual username in the session and cookies.
// The current password was already verified above; read the canonical username
// by the id it returned.
$username = db_value(
    "SELECT user_username FROM user WHERE user_id = '" . (int) $change_user_id . "'");

// update password for user with a modern hash. A pending reset or set
// password link (user.token) dies with the old password: one mailed earlier
// must not override the password the owner just chose.
$query = 
    "UPDATE user 
    SET 
        user_password = '" . escape(pg_password_hash($liveform->get_field_value('new_password'))) . "',
        user_password_algo = 2,
        token = NULL,
        token_timestamp = 0
        " . (pg_sw_posted_control($pg_controls, 'password_hint') ? ", user_password_hint = '" . escape($liveform->get_field_value('password_hint')) . "'" : '') . "
        " . pg_password_changed_sql() . "
    WHERE user_id = '" . (int) $change_user_id . "'";
$result = mysqli_query(db::$con, $query) or output_error('Query failed');

// Verifying the current password is not a sign-in. This form is reachable
// without a session, so the session is only renewed when it already belongs
// to the account whose password changed; anyone else (no session, or a
// session of another account) goes through the sign-in screen, which is where
// every check of a real sign-in happens.
$pg_keep_session = (isset($_SESSION['sessionuserid']) && ((int) $_SESSION['sessionuserid'] === (int) $change_user_id));

// A password change invalidates every remembered session: drop them all, then
// mint one fresh token below for the browser doing the change so it stays in.
//
// If this browser's session was pinned, the replacement is pinned too. The pin
// is the operator's decision about which device this account may use, and a
// routine password change is not the member's way to overturn it. Only this
// account's own session can carry its pin over.
$pinned_before = false;
$pinned_selector = pg_account_current_selector(pg_sign_in_cookie_selector());
if ($pg_keep_session && ($pinned_selector !== '')) {
    $pinned_before = pg_auth_token_pinned($pinned_selector);
}

pg_auth_token_revoke_user($change_user_id);

log_activity(pg_log_lang(array('string' => 'user changed password')), $username);

if (!$pg_keep_session) {
    $liveform->remove();

    // pg_sw_account_done() leads to the my account page or the widget's
    // send_to, both behind a sign-in, with the notice on a form the login
    // screen does not print. The visitor goes to the login screen instead;
    // the widget's send_to rides along so the sign-in still lands there.
    $pg_login_url = get_page_type_url('login');
    if (!$pg_login_url) {
        $pg_login_url = PATH . SOFTWARE_DIRECTORY . '/';
    }

    $pg_send_to = (isset($_POST['send_to']) && is_scalar($_POST['send_to']) && ((string) $_POST['send_to'] !== '')) ? pg_safe_redirect_path((string) $_POST['send_to'], '/__none__') : '/__none__';
    if ($pg_send_to !== '/__none__') {
        $pg_login_url .= ((strpos($pg_login_url, '?') === false) ? '?' : '&') . 'send_to=' . urlencode($pg_send_to);
    }

    // Another account signed in on this browser would only be bounced to its
    // own home by the login screen; a "please sign in" notice left in its
    // session would then surface on a later screen and mislead that person.
    if (!pg_session_signed_in()) {
        $login = new liveform('login');
        $login->add_notice(lang('Your password has been changed. Please sign in with your new password.'));
    }

    go($pg_login_url);
}

// An administrator signed in as this member ("log in as") stays so:
// pg_session_sign_in() clears the mark, so it is read first and put back
// after, as login_as_user.php sets it after its own sign-in. Without it the
// sign-out would revoke the operator's own remember-me cookie.
$pg_logged_in_as_other = !empty($_SESSION['software']['logged_in_as_different_user']);
$pg_login_as_operators = $_SESSION['software']['login_as_operators'] ?? array();
$pg_login_as_selector = (string) ($_SESSION['software']['login_as_selector'] ?? '');

// A first password asked for none, so it proves nothing: a session a form
// opened stays one (pg_form_account_opened_session()).
$pg_opened_by_form = $pg_set_password_mode && pg_form_account_opened_session($_SESSION);

// keep this browser signed in under the same user id (with a fresh session id)
pg_session_sign_in($change_user_id, $username, 'goes_on');

if ($pg_opened_by_form) {
    pg_form_account_mark($change_user_id);
}

if ($pg_logged_in_as_other) {
    $_SESSION['software']['logged_in_as_different_user'] = true;
    $_SESSION['software']['login_as_operators'] = $pg_login_as_operators;
    $_SESSION['software']['login_as_selector'] = $pg_login_as_selector;
}

// The revoke above took THIS browser's token with it, so a fresh one has to
// replace it or the session is unbound and the next request signs it out.
// pg_login_set_device_cookie() mints the right kind: a remembered 30-day
// token when the browser was remembered, otherwise a session token (which it
// creates on every sign-in now, so the session stays listed and revocable).
// A "log in as" session carries the operator's own cookie and no binding:
// a member token minted here would replace that cookie. A session a form
// opened stays without a cookie and ends with itself.
if (!$pg_logged_in_as_other) {
    $keep_remembered = ((REMEMBER_ME == true) && !$pg_opened_by_form && (pg_sign_in_cookie() !== ''));
    $new_selector = pg_login_set_device_cookie($change_user_id, $keep_remembered, !$pg_opened_by_form);

    if ($pinned_before && $new_selector && pg_auth_tokens_have_pin()) {
        db("UPDATE auth_tokens SET pinned = 1 WHERE selector = '" . escape($new_selector) . "'");
    }
}

$liveform->remove();

if ($pg_return_to !== '') {
    go(pg_sw_account_done(lang('Your password has been changed.'), ($_POST['send_to'] ?? ''), $pg_return_to, 'change_password'));
}

$my_account = new liveform('my_account');

$my_account->add_notice(lang('Your password has been changed.'));

go(pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY));