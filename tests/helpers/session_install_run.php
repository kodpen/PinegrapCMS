<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * One request of tests/session_install_test.php: opens the session the way an
 * install in the given folder does, and prints what it got as JSON. A process
 * of its own, as a session and PATH last for a whole request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

ob_start();

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require PG_FUNCTIONS_DIR . '/includes/fn/session_install.php';

$ask = json_decode(base64_decode($argv[1]), true);
define('PATH', $ask['folder']);
$_SERVER['REQUEST_URI'] = $ask['uri'];

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $ask['store']);
ini_set('session.name', 'PHPSESSID');
ini_set('session.cookie_path', '/');
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', '1');

if ($ask['id'] !== '') {
	session_id($ask['id']);
}

$open = pg_session_install_open();
$session = $_SESSION;
$mark = $session[PG_SESSION_INSTALL_KEY] ?? null;
unset($session[PG_SESSION_INSTALL_KEY]);

foreach ($ask['write'] as $key => $value) {
	$_SESSION[$key] = $value;
}

if (!empty($ask['fresh'])) {
	$answer_fresh = pg_session_install_open_fresh();
	$fresh_session = $_SESSION;
	unset($fresh_session[PG_SESSION_INSTALL_KEY]);
}

$params = session_get_cookie_params();
$answer = array('open' => $open, 'name' => session_name(), 'path' => $params['path'], 'id' => session_id(), 'session' => $session, 'mark' => $mark);
if (!empty($ask['fresh'])) {
	$answer['fresh'] = $answer_fresh;
	$answer['fresh_session'] = $fresh_session;
}
session_write_close();

$file = $ask['store'] . '/sess_' . $ask['id'];
$answer['stored'] = (($ask['id'] !== '') && is_file($file)) ? file_get_contents($file) : null;

$noise = ob_get_clean();
echo json_encode($answer) . $noise;
