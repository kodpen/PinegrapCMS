<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs one request to translations_action.php: the page itself, with
 * translation_session/init.php in place of init.php and a session file of its
 * own. Prints the outcome as JSON after @@RESULT@@.
 *
 * Usage: php translation_session_run.php <action>|import|import_refused [token]
 *
 * Not a test file: tests/translation_run_session_test.php runs it as a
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

$run_case = (string) ($argv[1] ?? '');
$run_token = (string) ($argv[2] ?? 'form-token');
$run_import = in_array($run_case, array('import', 'import_refused'), true);
$run_calls = array();
$run_lock_free = array();

$run_directory = sys_get_temp_dir() . '/pg_translation_session_' . getmypid() . '_' . bin2hex(random_bytes(4));
mkdir($run_directory, 0700);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_TYPE'] = $run_import ? 'multipart/form-data; boundary=x' : 'application/json';

if ($run_import) {
	file_put_contents($run_directory . '/upload.csv', 'hash;translation');
	$_POST = array('action' => 'import', 'language' => 'de', 'token' => $run_token);
	$_FILES = array('csv' => array('name' => 'a.csv', 'tmp_name' => $run_directory . '/upload.csv', 'error' => 0, 'size' => 16));
}

// php://input is empty on the command line, so the request's body is served
// from here.
class translation_session_run_input
{
	public $context;
	private $body = '';

	public function stream_open($path)
	{
		$this->body = (string) json_encode(array(
			'action' => $GLOBALS['run_case'], 'token' => $GLOBALS['run_token'], 'language' => 'de', 'scope' => 'all',
			'job_id' => 1, 'string_ids' => array(1), 'results' => array(),
		));

		return ($path === 'php://input');
	}

	public function stream_read($count)
	{
		$part = (string) substr($this->body, 0, $count);
		$this->body = (string) substr($this->body, $count);

		return $part;
	}

	public function stream_eof()
	{
		return ($this->body === '');
	}

	public function stream_stat()
	{
		return array();
	}

	public function stream_set_option($option, $arg1, $arg2)
	{
		return false;
	}
}

ini_set('session.save_handler', 'files');
ini_set('session.save_path', $run_directory);
ini_set('session.serialize_handler', 'php');
ini_set('session.use_strict_mode', '0');
ini_set('session.use_cookies', '0');
ini_set('session.cache_limiter', '');
session_id('translationrun');

$run_session_file = $run_directory . '/sess_translationrun';
file_put_contents($run_session_file, 'sessionusername|' . serialize('manager')
	. 'software|' . serialize(array('token' => 'form-token', 'cart' => 'untouched')));

ob_start();

register_shutdown_function(function () {
	$output = (string) ob_get_clean();
	$error = error_get_last();
	$failed = $error && in_array($error['type'], array(E_ERROR, E_PARSE, E_COMPILE_ERROR), true);

	if (session_status() === PHP_SESSION_ACTIVE) {
		session_write_close();
	}

	// The stored session is read back as the next request would.
	$_SESSION = array();
	session_start();
	$stored = $_SESSION;
	session_write_close();

	foreach (glob($GLOBALS['run_directory'] . '/*') as $file) {
		unlink($file);
	}

	rmdir($GLOBALS['run_directory']);

	echo '@@RESULT@@' . json_encode(array(
		'error'     => $failed ? strtok($error['message'], "\n") : '',
		'answer'    => json_decode($output, true),
		'calls'     => $GLOBALS['run_calls'],
		'lock_free' => $GLOBALS['run_lock_free'],
		'session'   => $stored,
	));
});

// require('init.php') of the page finds translation_session/init.php first.
set_include_path(__DIR__ . '/translation_session');
include(dirname(dirname(__DIR__)) . '/pinegrap/translations_action.php');
