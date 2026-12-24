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
include_once('liveform.class.php');
$liveform_view_users = new liveform('view_users');
$user = validate_user();
validate_area_access($user, 'manager');

validate_token_field();

// Nobody resets his/her own password here.
//
// The reset revokes every remembered session of the account (the
// pg_auth_token_revoke_user() call below), so the editor who pressed the button
// is signed out on the very next request - which is the redirect at the bottom
// of this file. From then on the only way back in is the set password link in
// the e-mail; where mail is not configured there is none, and an administrator
// doing this to his/her own account locks the site's last administrator out
// of it.
//
// An account's own password is changed from the change password screen, which
// mints a fresh token for the browser making the change and so keeps it signed
// in. The button is not drawn on one's own record (edit_user.php), but a screen
// that does not draw a button is not an access check.
if ((int) ($_POST['user_id'] ?? 0) === (int) $user['id']) {
    log_activity(lang('access denied because a user may not reset his/her own password'), $_SESSION['sessionusername']);
    output_error(lang('Access denied. You may not reset your own password here. Use the change password screen instead.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// A disabled account gets no set password link: set_password.php refuses
// the link while the account is disabled, and the reset would only lock out
// a password nobody can use. The button is not drawn for it (edit_user.php);
// this refuses a forged post or a page opened before the account was
// disabled.
if (pg_user_id_is_disabled((int) ($_POST['user_id'] ?? 0))) {
    output_error(h(lang('This account is disabled. Enable the account first to send a set password link.')) . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// get user information
$query =
    "SELECT
        user_username,
        user_email,
        user_role,
        user_home,
        user_manage_contacts,
        user_manage_emails,
        user_manage_ecommerce,
        manage_ecommerce_reports,
        manage_erp,
        user_manage_forms,
        user_manage_calendars,
        user_manage_visitors
    FROM user
    WHERE user_id = ?";
$result = db_q($query, array((string) ($_POST['user_id'] ?? ''))) or output_error('Query failed.');

// if a user could not be found, then output error
if (mysqli_num_rows($result) == 0) {
    output_error(lang('The user could not be found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

$row = mysqli_fetch_assoc($result);

$user_username = $row['user_username'];
$user_email = $row['user_email'];
$user_role = $row['user_role'];
$user_home = $row['user_home'];
$user_manage_contacts = $row['user_manage_contacts'];
$user_manage_emails = $row['user_manage_emails'];
$user_manage_ecommerce = $row['user_manage_ecommerce'];
$manage_ecommerce_reports = $row['manage_ecommerce_reports'];
$manage_erp = $row['manage_erp'] ?? 0;

// Read on its own: the column may not exist yet, and naming it in the query
// above would fail the whole screen on a site whose upgrade has not run.
$manage_workspace = (pg_user_has_ws_columns())
    ? (int) db_value("SELECT manage_workspace FROM user WHERE user_id = '" . (int) ($_POST['user_id'] ?? 0) . "'")
    : 0;
$manage_packing = (pg_user_has_packing_column())
    ? (int) db_value("SELECT manage_packing FROM user WHERE user_id = '" . (int) ($_POST['user_id'] ?? 0) . "'")
    : 0;
$user_manage_forms = $row['user_manage_forms'];
$user_manage_calendars = $row['user_manage_calendars'];
$user_manage_visitors = $row['user_manage_visitors'];

// if editor is less than an administrator role
// and the editor's role is less than or equal to the user that the editor is trying to reset the password for,
// output error because user does not have access to do this
if (($user['role'] > 0) && ($user['role'] >= $user_role)) {
    log_activity(lang('access denied because user does not have access to reset password for user'), $_SESSION['sessionusername']);
    output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// The old password stops working at once: it is replaced by a long random
// one that nobody is told. The owner sets their own through a single-use set
// password link (pg_set_password_link()), as for an account an administrator
// creates (add_user.php).
$random_password = get_random_string(array(
    'type' => 'lowercase_letters',
    'length' => 32));

// insert new random password into database
$query =
    "UPDATE user 
    SET 
        user_password = '" . escape(pg_password_hash($random_password)) . "', 
        user_password_algo = 2,
        user_password_hint = '' 
        " . pg_password_changed_sql() . "
    WHERE user_id = '" . escape($_POST['user_id'] ?? '') . "'";

$result = mysqli_query(db::$con, $query) or output_error('Query failed.');

// The account's password just changed under it: drop every remembered session,
// so a lost or shared "remember me" cookie cannot outlive the reset.
pg_auth_token_revoke_user((int) ($_POST['user_id'] ?? 0));

$login_url = '';
$panel = false;

// if user's role is administrator, designer, or manager
// or user has edit rights
// or user has access to control panel
// then set link to PATH/SOFTWARE_DIRECTORY/
if (
    ($user_role < 3)
    || (no_acl_check($_POST['user_id']) == true)
    || ($user_manage_calendars == 'yes')
    || ($user_manage_forms == 'yes')
    || ($user_manage_visitors == 'yes')
    || ($user_manage_contacts == 'yes')
    || ($user_manage_emails == 'yes')
    || ($user_manage_ecommerce == 'yes')
    || $manage_ecommerce_reports
    || $manage_erp
    || $manage_workspace
    || $manage_packing
    || pg_waiting_user_is_staff(array('id' => $_POST['user_id'] ?? 0, 'role' => $user_role))
    || (count(get_items_user_can_edit('ad_regions', $_POST['user_id'])) > 0)
) {
    $panel = true;
    $login_url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/';

// else if there was a send to page selected for this user        
} elseif ($user_home) {
    $login_url = URL_SCHEME . HOSTNAME_SETTING . pg_user_login_path((int) ($_POST['user_id'] ?? 0), $user_role, $user_home);
}

// Issued after the password update, which leaves the token columns alone.
// The link works for whoever reads it, so the e-mail is 'secret': a failed
// delivery keeps its body out of the activity log and the delivery-failed
// notice.
$set_password_url = pg_set_password_link_issue((int) ($_POST['user_id'] ?? 0)) ? pg_set_password_link((int) ($_POST['user_id'] ?? 0)) : '';

// Read by the account's owner: in the panel's language when the account
// reaches the panel, else in the site's, as "New Account" is
// (pg_user_new_account_mail()).
$build = function () use ($user_email, $set_password_url, $login_url) {
    $login = ($login_url !== '') ? lang('Login') . ':' . "\n" . $login_url . "\n" : '';

    return array(lang('Password Reset'), pg_reset_password_email_body($user_email, $set_password_url, $login));
};
list($subject, $body) = $panel ? pg_staff_lang($build) : pg_site_lang($build);

$sent = (bool) email(array(
    'to' => $user_email,
    'from_name' => ORGANIZATION_NAME,
    'from_email_address' => EMAIL_ADDRESS,
    'subject' => $subject,
    'body' => $body,
    'secret' => true));

log_activity(lang(array('string' => 'password was reset for user ({var:1})', 'vars' => array($user_username))), $_SESSION['sessionusername']);
// A failed delivery leaves an account nobody can sign in to until someone
// acts, so it is a warning, not a success notice.
$no_way_in = pg_set_password_no_way_in_html($set_password_url, $sent);

if ($no_way_in !== '') {
    $liveform_view_users->add_warning(h(lang('The user\'s password has been reset.')) . ' ' . $no_way_in);
} elseif ($sent) {
    $liveform_view_users->add_notice(h(pg_reset_password_notice($set_password_url, $sent)));
} else {
    $liveform_view_users->add_warning(h(pg_reset_password_notice($set_password_url, $sent)));
}

// If there is a send to value then send user back to that screen
if ((isset($_REQUEST['send_to']) == TRUE) && ($_REQUEST['send_to'] != '')) {
    header('Location: ' . URL_SCHEME . HOSTNAME . pg_safe_redirect_path(($_REQUEST['send_to'] ?? '')));
    
// else send user to the default view
} else {
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_users.php');
}
exit();