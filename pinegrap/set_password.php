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

// A GET draws the built-in form. The reset link of a visitor the country
// restriction keeps to the panel opens here (see forgot_password.php), and so
// does their way back after an error or to the confirmation. Everyone else
// sets the password on the site's set password page, which posts here.
if (!isset($_SERVER['REQUEST_METHOD']) || ($_SERVER['REQUEST_METHOD'] !== 'POST')) {
    require_once(dirname(__FILE__) . '/get_set_password.php');
    echo output_header_secure(array('title' => lang('Set Password'))) . get_set_password(array('page_id' => 0, 'folder_id' => 0)) . output_footer_secure();
    exit();
}

$form = new liveform('set_password');

validate_token_field();

$form->add_fields_to_session();

$token = pg_set_password_token($form->get('k'));

// A designed page (the set_password widget) names itself in return_to, with
// the token still in its address: errors and the confirmation go back there.
$pg_return_to = pg_sw_return_to($form->get('return_to'));

if (!$token) {
    log_activity(pg_log_lang(array('string' => 'Set Password: missing token')));
    output_error(lang('Sorry, the token is missing, so we can\'t allow you to set a password.'));
}

// Create a hash of the token, because that is what we store in db.
$token_hash = hash('sha256', $token);

// Check database if token is still valid
// A disabled account's token answers as an invalid one.
$user = db_item(
    "SELECT
        user_id AS id,
        user_username AS username,
        token_timestamp
    FROM user
    WHERE token = '" . e($token_hash) . "'" . pg_user_enabled_sql());

// If query to database return no results for token
if (!is_array($user) || !$user['id'] || pg_set_password_token_refused($token)) {

    log_activity(pg_log_lang(array('string' => 'Set Password: invalid token')));

    output_error(lang(array('string' => 'Sorry, the token is not valid, so we can\'t allow you to set a password. The token might be old, so please <a href="{var:1}">request a new email</a>.', 'vars' => array(h(pg_sign_in_screen_url('forgot password', 'forgot_password.php'))))));
}

$token_timestamp = $user['token_timestamp'];
$time_24hrs = (24*60*60);

// Check to see if token has expired after 24 hours
if (($token_timestamp + $time_24hrs) < time()) {

    log_activity(pg_log_lang(array('string' => 'Set Password: expired token')));

    output_error(lang(array('string' => 'Sorry, the token has expired. Please <a href="{var:1}">request a new email</a>.', 'vars' => array(h(pg_sign_in_screen_url('forgot password', 'forgot_password.php'))))));
}   

// validate required fields
$form->validate_required_field('new_password', lang('Password is required.'));

// A new password is strong while Require Strong Password is on, and at
// least pg_password_min_length() characters long while it is off.
$password_refusal = ($form->check_field_error('new_password') == false)
    ? pg_password_refusal($form->get('new_password'), (STRONG_PASSWORD == true), lang('The password you entered does not meet the requirements. Please enter a different password.'))
    : '';
if ($password_refusal !== '') {
    $form->mark_error('new_password', $password_refusal);
    $form->set('new_password', '');
}

// Check to see if the new password is in the password hint, and mark an error if so.
if (($form->get('password_hint') != '') && ($form->get('new_password') != '')) {
    if (
        ($form->get('password_hint') == $form->get('new_password'))
         || (mb_strpos(mb_strtolower($form->get('password_hint')), mb_strtolower($form->get('new_password'))) !== false) 
       ) {
            $form->mark_error('password_hint', lang('Your password hint cannot contain your password.'));
            $form->set('password_hint', '');
    }
}

// if an error exists, then send user back to previous screen
if ($form->check_form_errors()) {
    // The classic screen would print the password back into the page.
    pg_password_fields_clear($form, array('new_password'));

    // The legacy page reads the token from its own address, so it goes back
    // with it; without it the visitor met "the token is missing" instead of
    // the reason the password was refused.
    go(($pg_return_to !== '') ? $pg_return_to : pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY) . '?k=' . urlencode($token));
}

// Modern hash for the new password.
$password_hash = pg_password_hash($form->get('new_password'));

// Update password for user.
db(
    "UPDATE user SET 
        user_password = '" . e($password_hash) . "',
        user_password_algo = 2,
        user_password_hint = '" . e($form->get('password_hint')) . "',
        token = NULL,
        token_timestamp = '0'
        " . pg_password_changed_sql() . "
    WHERE user_id = '" . e($user['id']) . "' AND token = '" . e($token_hash) . "'");

// The write names the token it spends: of two posts of one link sent
// together, both pass the read above, and only the first one changes the
// row. The other answers as the used link it is.
if (mysqli_affected_rows(db::$con) < 1) {

    log_activity(pg_log_lang(array('string' => 'Set Password: invalid token')));

    output_error(lang(array('string' => 'Sorry, the token is not valid, so we can\'t allow you to set a password. The token might be old, so please <a href="{var:1}">request a new email</a>.', 'vars' => array(h(pg_sign_in_screen_url('forgot password', 'forgot_password.php'))))));
}

// A link the "Forgot password" mail carried went only to the account's
// address, so using it proves that address. A link the panel issued or the
// order receipt showed does not (pg_set_password_link_proves_email()). The
// first proof of a member account's address also removes its passkeys,
// second step and provider links (pg_set_password_proof_removes()); then the
// address is stamped, which writes nothing before the upgrade adds the column.
$pg_link_proves = pg_set_password_link_proves_email($token, $user['id'], $user['token_timestamp'], pg_encryption_key_own());
$pg_proof_notice = pg_set_password_proof_notice_text(pg_set_password_link_proof_apply($user['id'], $pg_link_proves));

// The record of the form or the order that opened the account is the
// account's from here on, when this link came with it.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_record_account.php');
pg_form_record_link_open((int) $user['id'], $token);

// Setting a password (via the reset link) invalidates every remembered session
// for this account; a fresh token is minted below for the browser doing it.
pg_auth_token_revoke_user($user['id']);

// Auto-login the user so they do not have to sign in manually, unless the
// account has to pass the sign-in screen (see pg_post_password_signin()).
$pg_signed_in = pg_post_password_signin($user['id'], $user['username']);

// No session was opened: nothing below may run (validate_user() would bounce
// the visitor to the login screen, and there is no session to bind a device
// token or an order to). The confirmation screen asks them to sign in.
if (!$pg_signed_in) {
    log_activity(pg_log_lang(array('string' => 'User set password.')), $user['username']);

    $form->remove();
    $form->set('screen', 'confirm');
    $form->add_notice(lang('Your password has been set. Please sign in with your new password.'));

    if ($pg_proof_notice !== '') {
        $form->add_notice($pg_proof_notice);
    }

    go(($pg_return_to !== '') ? $pg_return_to : pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY));
}

require_once(dirname(__FILE__) . '/connect_user_to_order.php');
connect_user_to_order();

// Same as change_password.php: the revoke above dropped this browser's token
// too, so bind the session to a fresh one or the next request signs it out.
if (($_SESSION['software']['logged_in_as_different_user'] ?? false) == false) {
    $keep_remembered = ((REMEMBER_ME == true) && (pg_sign_in_cookie() !== ''));
    pg_login_set_device_cookie($user['id'], $keep_remembered);
}

// get user information
$user = validate_user();

$home_page_name = '';

if ($user['home']) {
    $home_page_name = pg_user_start_page_name($user['id'], $user['role'], $user['home']);
}

$send_to = $form->get('send_to');

$form->remove();

$form->set('screen', 'confirm');

// if there is a send to, then forward user to send to. It arrived in the
// query string of the set password link, so only a same-site path is used.
if ($send_to != '') {
    $continue_url = pg_safe_redirect_path($send_to, PATH);
    
// else if user has a home page, then forward user to that page (not a user
// the country restriction keeps to the control panel; see
// pg_sign_in_kept_to_panel())
} elseif (($home_page_name != '') && !pg_sign_in_kept_to_panel()) {
    $continue_url = PATH . encode_url_path($home_page_name);

// else if user's role is administrator, designer, or manager
// or user has edit rights
// or user has access to control panel
// then forward user to control panel welcome screen
} elseif (
    ($user['role'] < 3)
    || (no_acl_check($user['id']) == true)
    || ($user['manage_calendars'] == true)
    || ($user['manage_forms'] == true)
    || ($user['manage_visitors'] == true)
    || ($user['manage_contacts'] == true)
    || ($user['manage_emails'] == true)
    || ($user['manage_ecommerce'] == true)
    || $user['manage_ecommerce_reports']
    || !empty($user['manage_erp'])
    || !empty($user['manage_workspace'])
    || !empty($user['manage_packing'])
    || pg_waiting_user_is_staff($user)
    || (count(get_items_user_can_edit('ad_regions', $user['id'])) > 0)
) {
    $continue_url = PATH . SOFTWARE_DIRECTORY . '/' . pg_panel_first_screen($user);
    
// else if the user has a start page that cannot be opened now, then forward
// user to My Account, as send_user_to_login_home() does
} elseif ($user['home']) {
    $continue_url = pg_my_account_url(get_page_type_url('my account'), PATH . SOFTWARE_DIRECTORY);

// else we do not know where to send the user, so send user to home page.
} else {
    $continue_url = PATH;
}

$form->add_notice(lang(array('string' => 'We have set your password, and you are now logged in. <a href="{var:1}">Continue</a>', 'vars' => array(h($continue_url)))));

if ($pg_proof_notice !== '') {
    $form->add_notice($pg_proof_notice);
}

go(($pg_return_to !== '') ? $pg_return_to : pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY));