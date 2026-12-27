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

// If the user has not submitted the form, then show form.
if (!$_POST) {
    echo get_forgot_password_screen();
    exit();
}

validate_token_field();

// The site's forgot password page outside the Recycle Bin.
$pg_fp_row = pg_page_type_live_row('forgot password', 'page_name');
$page_name = $pg_fp_row ? (string) $pg_fp_row['page_name'] : '';

// A visitor the country restriction keeps to the panel stays on this
// script's own form throughout; see pg_sign_in_kept_to_panel().
$pg_kept_to_panel = pg_sign_in_kept_to_panel();

if (($page_name != '') && !$pg_kept_to_panel) {
    $url = PATH . encode_url_path($page_name);
} else {
    $url = PATH . SOFTWARE_DIRECTORY . '/forgot_password.php';
}

$form = new liveform('forgot_password');

$form->add_fields_to_session();

// One address: an email[] array counts as none and gets the required error.
$email = pg_password_reset_email($form->get_field_value('email'));
$form->assign_field_value('email', $email);
$send_to = $form->get_field_value('send_to');

// A designed page (the forgot_password widget) names itself in return_to;
// every answer below - the error, the confirmation - goes
// back to that page instead of the legacy screen. The widget reads the same
// liveform fields (screen, email) and notices this script leaves behind.
// Such a page also names its widget in pg_widget_id, whose
// reset_email_page_id chooses the e-mail; the legacy screens send neither.
$return_to = $form->get_field_value('return_to');
$pg_widget_id = 0;
if (!$pg_kept_to_panel && is_scalar($return_to) && (string) $return_to !== '') {
    $pg_return_path = pg_safe_redirect_path((string) $return_to, '/__none__');
    if ($pg_return_path !== '/__none__') {
        $url = $pg_return_path;
        $pg_widget_id = (isset($_POST['pg_widget_id']) && is_scalar($_POST['pg_widget_id'])) ? (int) $_POST['pg_widget_id'] : 0;
    }
}

$form->validate_required_field('email', lang(array('string'=>'{var:1} is required.','vars'=>lang('Email') )) );

// The reset link points at the site's set password page (a page of type
// 'set password', or a designed page carrying the set password widget), so
// the password is set in the site's own design. A visitor the country
// restriction keeps to the panel could not open that page: their link opens
// set_password.php, which draws the built-in form on a GET.
// Without such a page there is nowhere to send anyone else, so stop here,
// before the account lookup and the token write, and do not mail a dead link.
// Stopping before the lookup keeps the answer identical for every address.
$set_password_url = pg_sign_in_screen_url('set password', 'set_password.php');

if ($set_password_url === false) {
    log_activity(pg_log_lang(array('string' => 'Forgot Password: no set password page')));
    $form->mark_error('email', lang('Sorry, password reset is not available on this website right now.'));

    go($url);
}

// Rate limit before the account lookup and, above all, before the mail send
// below. That send holds this request's database connection for as long as the
// mail server takes to answer, which is how a bot loop on this endpoint filled
// max_user_connections and took a live site down on 2026-08-31.
pg_password_reset_guard($email);

// The designed reset e-mail the request would get (see
// pg_account_email_setting()), found before the account lookup: the search
// and the page render cost time, and both answers below pay for them alike.
// A visitor kept to the panel gets the built-in e-mail, so nothing is found.
pg_widget_load('account');
$pg_reset_email = $pg_kept_to_panel ? null : pg_account_email_setting('forgot_password', 'reset', $pg_widget_id);

// If there is an error, forward user back to previous screen.
if ($form->check_form_errors()) {
    go($url);
}

// The lookup, the token and the e-mail. It says nothing of whether the
// address has an account.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/password_reset_request.php');

pg_password_reset_request($email, $send_to, $set_password_url, $pg_reset_email, $pg_kept_to_panel);

$form->remove();

$form->assign_field_value('screen', 'confirm');

// One message, whether or not the address has an account.
//
// Naming the miss turned this form into a lookup service. Anyone could
// submit addresses and read back which ones this site holds - a list worth
// money to whoever sends the phishing that follows, and a plausible motive
// for the flood this endpoint took on 2026-08-31.
//
// The confirmation is deliberately worded as a condition ("if this address
// is registered") rather than a claim, so it is true either way and no one is
// told their mail is on its way when it is not.
$form->add_notice(lang('If this email address is registered, then we have sent password reset instructions to it. Please also check your spam folder.'));

go($url);
