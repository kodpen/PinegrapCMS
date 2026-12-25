<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one request to address_suggest.php, places.php or
 * place_coordinates.php: the page itself, with address_pages/init.php in
 * place of init.php, a session file of its own and a provider that answers
 * or stays silent. Prints the outcome as JSON after @@RESULT@@.
 *
 * Usage: php address_pages_run.php suggest|fill|find|lookup|bulk answers|silent
 *
 * Not a test file: tests/address_service_session_test.php runs it as a
 * process of its own, because the page ends the process.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$run_requests = array(
	'suggest' => array('address_suggest.php', array('action' => 'suggest', 'q' => 'Known Str', 'country' => 'FR', 'lang' => 'en')),
	'fill'    => array('address_suggest.php', array('action' => 'fill', 'id' => 'a1', 'lang' => 'en')),
	'find'    => array('places.php', array('page' => '5', 'find' => 'Known Street 1')),
	'lookup'  => array('place_coordinates.php', array('action' => 'lookup', 'page_id' => '5', 'values' => array('1' => 'Known Street 1'))),
	'bulk'    => array('place_coordinates.php', array('action' => 'bulk', 'page_id' => '5')),
);

$run_case = (string) ($argv[1] ?? '');
$run_provider = (string) ($argv[2] ?? 'answers');

if (!isset($run_requests[$run_case])) {
	exit(1);
}

list($run_page, $_POST) = $run_requests[$run_case];
$_POST['token'] = 'form-token';
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_SEC_FETCH_SITE'] = 'same-origin';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SCRIPT_NAME'] = '/pinegrap/' . $run_page;
$_SERVER['REQUEST_URI'] = '/pinegrap/' . $run_page;

$run_lock_free = array();
$run_written = array();
$run_log = array();
$run_tree = '{"children":[{"attrs":{"data-pg-map":"places"}}]}';

// The visitor's session, as the page before left it.
$run_directory = sys_get_temp_dir() . '/pg_address_pages_' . getmypid() . '_' . bin2hex(random_bytes(4));
mkdir($run_directory, 0700);
$run_session = array(
	'sessionusername' => 'visitor',
	'software'        => array(
		'token'           => 'form-token',
		'cart'            => 'untouched',
		'address_suggest' => array(
			'token'    => 'provider-token',
			'provider' => 'photon',
			'items'    => array('a1' => array('street' => 'Picked Street 3', 'city' => 'Lyon', 'postcode' => '69001', 'country' => 'FR')),
			'asked'    => 1.0,
		),
	),
);

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $run_directory);
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', '0');
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');
session_id('addresspages');
$run_session_file = $run_directory . '/sess_addresspages';
$run_stored = '';

foreach ($run_session as $key => $value) {
	$run_stored .= $key . '|' . serialize($value);
}

file_put_contents($run_session_file, $run_stored);

ob_start();

register_shutdown_function(function () {
	$output = (string) ob_get_clean();
	$error = error_get_last();
	$status = http_response_code();
	$failed = $error && in_array($error['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR), true);

	if (session_status() === PHP_SESSION_ACTIVE) {
		session_write_close();
	}

	// The stored session is read back as the next request would.
	$_SESSION = array();
	session_start();
	$stored = $_SESSION;
	session_write_close();

	@unlink($GLOBALS['run_session_file']);
	@rmdir($GLOBALS['run_directory']);

	echo '@@RESULT@@' . json_encode(array(
		'status'    => $failed ? 500 : $status,
		'error'     => $failed ? strtok($error['message'], "\n") : '',
		'answer'    => json_decode($output, true),
		'lock_free' => $GLOBALS['run_lock_free'],
		'written'   => $GLOBALS['run_written'],
		'log'       => $GLOBALS['run_log'],
		'session'   => $stored,
	));
});

// include('init.php') of the page finds address_pages/init.php first.
set_include_path(__DIR__ . '/address_pages');
include(dirname(dirname(__DIR__)) . '/pinegrap/' . $run_page);
