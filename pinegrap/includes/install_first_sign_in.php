<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Set up your site" on a new installation's last screen: signs the
 * administrator the installer has just created in and opens the dashboard.
 *
 * The installation request streams its output, so its headers are sent
 * long before the last screen and it cannot renew the session id a sign-in
 * needs. It leaves a grant in the installing browser's session instead
 * (pg_install_first_sign_in_grant()): that administrator's id, the hash of a
 * key printed into the screen's form, and an hour to use it. This request,
 * a POST from that form, takes the grant out of the session before checking
 * it, so it signs in once and only in the browser that ran the
 * installation; any other browser, a second click or a lapsed grant lands
 * on the sign-in screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_FIRST_SIGN_IN')) {
    exit;
}

// The software's own index.php is not the site's, so init.php works the
// path out as for any other script under the software directory.
define('NON_ROOT_INDEX', true);
require(dirname(__FILE__) . '/../init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');

$fsi_welcome = URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/welcome.php';

// Only the form's POST uses the grant: a GET (a link from anywhere) leaves
// it for the button.
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: ' . $fsi_welcome);
    exit();
}

$fsi_grant = isset($_SESSION['software']['install']['first_sign_in']) ? $_SESSION['software']['install']['first_sign_in'] : null;

unset($_SESSION['software']['install']['first_sign_in']);

$fsi_user_id = pg_install_first_sign_in_user($fsi_grant, isset($_POST['key']) ? $_POST['key'] : '', time());

$fsi_user = ($fsi_user_id > 0) ? pg_load_user_row($fsi_user_id) : null;

if (!is_array($fsi_user) || ((int) $fsi_user['role'] !== 0)) {
    header('Location: ' . $fsi_welcome);
    exit();
}

$fsi_username = (string) $fsi_user['username'];

// The same gates as the sign-in screen: a role that requires a second
// factor is asked to set one up, and the device limit counts this device.
pg_mfa_gate($fsi_user_id, $fsi_username, '', false, 'index.php');
pg_device_limit_gate($fsi_user_id, $fsi_username, '', false);
pg_login_set_device_cookie($fsi_user_id, false);

pg_session_sign_in($fsi_user_id, $fsi_username);

log_activity(lang('user signed in from the last screen of the installation'), $fsi_username);

header('Location: ' . $fsi_welcome);
exit();
