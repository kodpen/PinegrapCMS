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

$user = validate_user();

validate_area_access($user, 'manager');

validate_token_field();

// An id sent as an array (?id[]=x) counts as not given ("User not found."):
// (int) would read it as 1 and sign in as user 1.
$login_as_user_id = is_scalar($_GET['id'] ?? null) ? (int) $_GET['id'] : 0;

// Get info for the user that the editor is trying to login as.
$user = db_item(
    "SELECT
        user_role AS role,
        user_username AS username,
        user_password AS password
    FROM user
    WHERE user_id = '" . $login_as_user_id . "'");

// Without this check an unknown id would pass the role checks below and the
// editor would end up with a session bound to a user that does not exist.
if (!is_array($user)) {
    output_error(lang('User not found.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// If editor is less than an administrator role and the editor's role
// is less than or equal to the user that the editor is trying log in as,
// then output error because editor does not have access to do this.
if ((USER_ROLE > 0) && (USER_ROLE >= $user['role'])) {
    log_activity(lang(array('string'=>'access denied for user to login as different user because user\'s role is not high enough ({var:1} -> {var:2})','vars'=>array( USER_USERNAME, $user['username'] ))), USER_USERNAME);
    output_error(lang('Access denied.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// If the editor is trying to login into his/her same user account, then output error.
// There is not an important reason why we don't allow a user to login as him/herself,
// however we just decided to prevent this because there is really no reason to allow it and
// it might cause confusing log messages eventually (e.g. "example_username -> example_username").
// It might also cause confusion for the user about what happens if they do that.
if ($login_as_user_id == USER_ID) {
    output_error(lang('Access denied. You may not login as yourself.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// A disabled account signs nobody in, this screen included: the session
// opened below would end at the next request anyway.
if (pg_user_id_is_disabled($login_as_user_id)) {
    output_error(lang('This account is disabled, so you cannot log in as this user.') . ' <a href="javascript:history.go(-1)">' . lang('Go back') . '</a>.');
}

// Who is behind the new session: the editor, after the operators behind the
// editor's own session when that is a "log in as" one too.
$login_as_operators = (array) ($_SESSION['software']['login_as_operators'] ?? array());
$login_as_operators[] = (int) USER_ID;

// The sign-in row of the first of them, the one the browser's cookie names.
$login_as_selector = (string) ($_SESSION['software']['login_as_selector'] ?? $_SESSION['software']['auth_selector'] ?? '');

// A session that noted no row, while the cookie names a live one of the editor's.
if (($login_as_selector === '') && (pg_auth_token_verify(pg_sign_in_cookie()) === (int) USER_ID)) {
    $login_as_selector = pg_sign_in_cookie_selector();
}

// The browser goes on as the different user in a fresh session. The editor's
// own stays as it is for a request of another tab already on its way, and
// ends with its sign-in token; one bound to no token is emptied, as no
// sign-out would reach it.
if (empty($_SESSION['software']['auth_selector'])) {
    $_SESSION = array();
}

pg_session_install_open_fresh();
pg_session_end_clear_cache();

// Remove tracking code and affiliate code cookies so that
// they don't show up under different user session.
setcookie('software[tracking_code]', '', time() - 1000, '/');
setcookie('software[affiliate_code]', '', time() - 1000, '/');

// Update session so that editor will be logged in as different user.
pg_session_sign_in($login_as_user_id, $user['username'], 'login_as');

// Remember that user is logged in as a different user, so we don't remove remember me login cookies
// when the user logs out from this different user account.
$_SESSION['software']['logged_in_as_different_user'] = true;

// The session ends once one of them may no longer open the account
// (pg_login_as_broken()).
$_SESSION['software']['login_as_operators'] = $login_as_operators;

// And with the operator's own sign-in (pg_login_as_token_broken()).
$_SESSION['software']['login_as_selector'] = $login_as_selector;

log_activity(lang(array('string'=>'user logged in as different user ({var:1} -> {var:2})','vars'=>array( USER_USERNAME, $user['username'] ))), USER_USERNAME);

send_user_to_login_home();