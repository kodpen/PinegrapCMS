<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Check again" on a new installation's last screen: asks the web server once
 * more whether the rules of the web root run, after the person restarted it.
 * Only the browser that ran the installation may ask, with the key its last
 * screen was given for "Set up your site" and while that is good
 * (pg_install_first_sign_in_user()); the key is not used up here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INSTALL_SERVER_RULES')) {
    exit;
}

define('NON_ROOT_INDEX', true);
require(dirname(__FILE__) . '/../init.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_first_day.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/server_rules_ask.php');

$isr_grant = isset($_SESSION['software']['install']['first_sign_in']) ? $_SESSION['software']['install']['first_sign_in'] : null;

session_write_close();
header('Content-Type: application/json; charset=utf-8');

if ((($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') || (pg_install_first_sign_in_user($isr_grant, isset($_POST['key']) ? $_POST['key'] : '', time()) <= 0)) {
    http_response_code(403);
    echo json_encode(array('status' => 'error'));
    exit();
}

$isr_asked = pg_server_rules_ask();

echo json_encode(array(
    'status' => 'success',
    'run'    => ($isr_asked['state'] === 'run'),
    'text'   => pg_server_rules_ask_text($isr_asked),
));
exit();
