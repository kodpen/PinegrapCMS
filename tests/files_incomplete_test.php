<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the page that answers when a file of the software is missing or
 * cut (includes/files_incomplete.php), on a small copy of functions.php too.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/files_incomplete.php');

function test_files_incomplete_names_a_file_of_the_software()
{
	$opening = function ($path) {
		return array('type' => E_COMPILE_ERROR, 'message' => "require_once(): Failed opening required '" . $path . "' (include_path='.:/usr/share/php')", 'file' => '/srv/pinegrap/functions.php');
	};

	pg_assert_same('includes/fn/x.php', pg_files_incomplete_file($opening('/srv/pinegrap/includes/fn/x.php'), '/srv/pinegrap'), 'missing');
	pg_assert_same('functions.php', pg_files_incomplete_file($opening('/srv/pinegrap/install/../functions.php'), '/srv/pinegrap'), 'asked for by the installer');
	pg_assert_same('', pg_files_incomplete_file($opening('/srv/pinegrap/install/../data/config.php'), '/srv/pinegrap'), 'the site\'s own, by the installer');
	pg_assert_same('includes/fn/x.php', pg_files_incomplete_file($opening('C:\\site\\pinegrap/includes/fn/x.php'), 'C:\\site\\pinegrap'), 'on Windows');
	pg_assert_same('includes/fn/x.php', pg_files_incomplete_file(array('type' => E_PARSE, 'message' => 'syntax error, unexpected end of file', 'file' => '/srv/pinegrap/includes/fn/x.php'), '/srv/pinegrap'), 'cut');
	pg_assert_same('includes/fn/x.php', pg_files_incomplete_file(array('type' => E_ERROR, 'message' => 'Uncaught ParseError: syntax error', 'file' => '/srv/pinegrap/includes/fn/x.php'), '/srv/pinegrap'), 'cut, as an exception');
}

function test_files_incomplete_leaves_other_errors()
{
	$other = array(
		'none' => null,
		'a warning' => array('type' => E_WARNING, 'message' => "Failed opening 'x' for inclusion", 'file' => '/srv/pinegrap/includes/fn/x.php'),
		'an undefined function' => array('type' => E_ERROR, 'message' => 'Uncaught Error: Call to undefined function x()', 'file' => '/srv/pinegrap/includes/fn/x.php'),
		'memory' => array('type' => E_ERROR, 'message' => 'Allowed memory size of 1 bytes exhausted', 'file' => '/srv/pinegrap/includes/fn/x.php'),
		'a file of the site' => array('type' => E_PARSE, 'message' => 'syntax error', 'file' => '/srv/pinegrap/data/x.php'),
		'code of the site' => array('type' => E_PARSE, 'message' => 'syntax error', 'file' => "/srv/pinegrap/includes/fn/x.php(3) : eval()'d code"),
		'a file elsewhere' => array('type' => E_COMPILE_ERROR, 'message' => "require(): Failed opening required '/srv/pinegrap-old/x.php' (include_path='.')", 'file' => '/srv/pinegrap/a.php'),
		'a file of the site, opened' => array('type' => E_COMPILE_ERROR, 'message' => "require(): Failed opening required '/srv/pinegrap/data/x.php' (include_path='.')", 'file' => '/srv/pinegrap/a.php'),
	);

	foreach ($other as $what => $error) {
		pg_assert_same('', pg_files_incomplete_file($error, '/srv/pinegrap'), $what);
	}
}

function test_files_incomplete_bodies()
{
	$html = pg_files_incomplete_body('html');
	pg_assert_contains('not available right now', $html);
	pg_assert_contains('update package', $html, 'what an administrator does next');
	pg_assert_contains('noindex', $html);

	$json = json_decode(pg_files_incomplete_body('json'), true);
	pg_assert_same('files_incomplete', $json['code']);
	pg_assert_same(30, $json['retry_after']);
	pg_assert_same('files_incomplete', json_decode(pg_files_incomplete_body('api', 'r1'), true)['error']['code']);

	foreach (array('html', 'json', 'api') as $kind) {
		pg_assert_same(0, preg_match('~\.php|\.zip|includes/|\d+\.\d+\.\d+~', pg_files_incomplete_body($kind)), $kind . ': no path, file name or version');
	}
}

// A folder where nothing was installed yet: the upload stopped, there is no site and no
// update, and the package to copy is the installation's.
function test_files_incomplete_before_the_installation()
{
	foreach (array(false, '', '<?php ?>', "<?php\n") as $config) {
		pg_assert_true(pg_files_incomplete_new($config), var_export($config, true));
	}

	pg_assert_false(pg_files_incomplete_new("<?php define('DB_HOST', 'localhost');"));

	$html = pg_files_incomplete_body('html', '', true);
	pg_assert_contains('installation package', $html);
	pg_assert_contains('Kurulum paketi', $html);
	pg_assert_same(false, strpos($html, 'update package'), 'no update is spoken of');
	pg_assert_same(false, strpos($html, 'come back a little later'), 'and waiting does not help');
	pg_assert_contains('noindex', $html);
}

// The installer whose functions.php did not arrive, or arrived cut.
function test_files_incomplete_the_installer_says_so_without_functions_php()
{
	if (!function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	foreach (array('missing' => null, 'cut' => '<?php function x() {') as $what => $functions) {
		$folder = sys_get_temp_dir() . '/pg_install_incomplete_' . bin2hex(random_bytes(6));
		$files = array('install/index.php', 'includes/files_incomplete.php', 'includes/fn/ini_set.php', 'includes/fn/software_languages.php', 'includes/fn/memory_limit.php');

		foreach (array('/install', '/includes/fn', '/data') as $under) {
			mkdir($folder . $under, 0700, true);
		}

		foreach ($files as $file) {
			copy(PG_FUNCTIONS_DIR . '/' . $file, $folder . '/' . $file);
		}

		file_put_contents($folder . '/data/config.php', '<?php ?>');

		if ($functions !== null) {
			file_put_contents($folder . '/functions.php', $functions);
		}

		list($headers, $body) = _files_incomplete_serve($folder, '/install/index.php', '1', true);

		foreach (array_merge($files, array('data/config.php', 'functions.php', 'log')) as $file) {
			@unlink($folder . '/' . $file);
		}

		foreach (array('/install', '/includes/fn', '/includes', '/data', '') as $under) {
			@rmdir($folder . $under);
		}

		pg_assert_contains(' 503 ', implode("\n", $headers), $what);
		pg_assert_contains('installation package', (string) $body, $what);
		pg_assert_same(false, strpos((string) $body, $folder), $what . ': no path of the server');
	}
}

/**
 * Asks one address of a folder over HTTP.
 *
 * @param string $folder
 * @param string $address
 * @param string $display display_errors
 * @param bool   $ini     with the extensions the ini files load
 * @return array the header lines and the body (false: no answer)
 */
function _files_incomplete_serve($folder, $address, $display, $ini = false)
{
	$port = 0;
	$probe = @stream_socket_server('tcp://127.0.0.1:0');

	if ($probe) {
		$port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
		fclose($probe);
	}

	// exec: the process ended below is the server, not a shell around it. No
	// ini file is read; before PHP 8 JSON may be an extension that one loads.
	$json = (string) ini_get('extension_dir') . '/json.so';
	$process = proc_open('exec ' . escapeshellarg(PHP_BINARY) . ($ini ? '' : ' -n') . ((!$ini && (PHP_VERSION_ID < 80000) && is_file($json)) ? ' -d extension=' . escapeshellarg($json) : '') . ' -d display_errors=' . $display . ' -d log_errors=1 -d error_log=' . escapeshellarg($folder . '/log') . ' -S 127.0.0.1:' . $port . ' -t ' . escapeshellarg($folder),
		array(array('file', '/dev/null', 'r'), array('file', '/dev/null', 'w'), array('file', '/dev/null', 'w')), $pipes);
	$body = false;
	$headers = array();

	for ($try = 0; ($try < 50) && ($body === false); $try++) {
		usleep(50000);
		$stream = @fopen('http://127.0.0.1:' . $port . $address, 'r', false, stream_context_create(array('http' => array('ignore_errors' => true, 'timeout' => 5, 'header' => 'Accept: text/html'))));

		if ($stream) {
			$headers = stream_get_meta_data($stream)['wrapper_data'];
			$body = stream_get_contents($stream);
			fclose($stream);
		}
	}

	proc_terminate($process);
	proc_close($process);

	return array($headers, $body);
}

/**
 * The head of functions.php (what stands before its first module) in a folder
 * of its own with one module, asked over HTTP.
 *
 * @param string|null $module   the module's text, null for no file
 * @param string      $display  display_errors
 * @param bool        $guarded  with api.php's guard of a file replacement
 * @return array  headers and body, or none where no server can be started
 */
function _files_incomplete_ask($module, $display, $guarded = false)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	$first = strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/library_functions.php');");
	$folder = sys_get_temp_dir() . '/pg_files_incomplete_' . bin2hex(random_bytes(6));
	mkdir($folder . '/includes/fn', 0700, true);
	copy(PG_FUNCTIONS_DIR . '/includes/files_incomplete.php', $folder . '/includes/files_incomplete.php');
	copy(PG_FUNCTIONS_DIR . '/includes/fn/ini_set.php', $folder . '/includes/fn/ini_set.php');
	file_put_contents($folder . '/functions.php', substr($source, 0, $first) . "require_once(PG_FUNCTIONS_DIR . '/includes/fn/one.php');\necho 'whole';\n");

	copy(PG_FUNCTIONS_DIR . '/includes/update_fault.php', $folder . '/includes/update_fault.php');
	file_put_contents($folder . '/ask.php', "<?php\ndefine('PG_FUNCTIONS_DIR', __DIR__);\ndefine('DB_HOST', 'localhost');\n"
		. ($guarded ? "require 'includes/update_fault.php';\npg_update_fault_guard();\n" : '') . "require 'functions.php';\n");

	if ($module !== null) {
		file_put_contents($folder . '/includes/fn/one.php', $module);
	}

	list($headers, $body) = _files_incomplete_serve($folder, '/ask.php', $display);
	$log = (string) @file_get_contents($folder . '/log');

	foreach (array('includes/fn/one.php', 'includes/fn/ini_set.php', 'includes/files_incomplete.php', 'includes/update_fault.php', 'functions.php', 'ask.php', 'log', 'data/temp/php_errors.log') as $file) {
		@unlink($folder . '/' . $file);
	}

	foreach (array('/data/temp', '/data', '/includes/fn', '/includes', '') as $under) {
		if (is_dir($folder . $under)) {
			rmdir($folder . $under);
		}
	}

	return array('headers' => implode("\n", $headers), 'body' => (string) $body, 'log' => $log, 'folder' => $folder);
}

function test_files_incomplete_answers_a_request()
{
	if (!function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	pg_assert_same('whole', _files_incomplete_ask('<?php ', '0')['body'], 'nothing is missing');

	foreach (array('missing' => null, 'cut' => '<?php function x() {') as $what => $module) {
		foreach (array('0', '1') as $display) {
			$said = $what . ', display_errors ' . $display;
			$answer = _files_incomplete_ask($module, $display);

			pg_assert_same(1, preg_match('~^HTTP/1\.\d 503 ~', $answer['headers']), $said . ': ' . $answer['headers']);
			pg_assert_contains('Retry-After: 30', $answer['headers'], $said);
			pg_assert_contains('not available right now', $answer['body'], $said);
			pg_assert_same(false, strpos($answer['body'], $answer['folder']), $said . ': no path');
			pg_assert_contains('Pinegrap: the software\'s files are incomplete: includes/fn/one.php', $answer['log'], $said);
		}
	}
}

// The guard reads files that are not there, which replaces PHP's last error.
function test_files_incomplete_answers_a_request_of_the_panels_api()
{
	if (!function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	$answer = _files_incomplete_ask(null, '0', true);

	pg_assert_same(1, preg_match('~^HTTP/1\.\d 503 ~', $answer['headers']), $answer['headers']);
	pg_assert_contains('not available right now', $answer['body']);
}

// A file loaded late reaches the handler as an exception.
function test_files_incomplete_is_asked_by_the_exception_handler()
{
	if (!function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	$answer = _files_incomplete_ask('<?php require ' . var_export(PG_FUNCTIONS_DIR . '/includes/fn/errors.php', true) . ";\n"
		. "set_exception_handler('pg_error_uncaught');\nfile_put_contents(__DIR__ . '/late.php', '<?php function x() {');\n"
		. "try { require __DIR__ . '/late.php'; } finally { unlink(__DIR__ . '/late.php'); }", '0');

	pg_assert_same(1, preg_match('~^HTTP/1\.\d 503 ~', $answer['headers']), $answer['headers'] . $answer['log']);
	pg_assert_contains('not available right now', $answer['body']);
	pg_assert_contains('incomplete: includes/fn/late.php', $answer['log']);
}

// What a request that works pays: nothing is looked up, one file is not even
// loaded.
function test_files_incomplete_is_loaded_only_after_an_error()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/functions.php');
	$head = substr($source, 0, strpos($source, '/includes/fn/library_functions.php'));

	pg_assert_same(1, substr_count($source, 'files_incomplete.php'), 'named once');
	pg_assert_same(false, strpos($source, 'file_exists('), 'no file is looked for');
	pg_assert_true(strpos($head, 'error_get_last()') < strpos($head, 'files_incomplete.php'), 'after the error is seen');
	pg_assert_true(strpos($head, 'register_shutdown_function(') < strpos($head, 'require_once('), 'before the first module');
}

// A server that lets nothing be written into data/ and has no config.php there: the installer
// opens and its server check says so. The folder is a file here, which refuses root too.
function test_files_incomplete_the_installer_opens_without_a_config_it_cannot_write()
{
	if (!function_exists('proc_open') || (DIRECTORY_SEPARATOR === '\\')) {
		return;
	}

	$folder = sys_get_temp_dir() . '/pg_install_unwritable_' . bin2hex(random_bytes(6));
	$files = array('install/index.php', 'includes/files_incomplete.php', 'includes/fn/ini_set.php', 'includes/fn/software_languages.php', 'includes/fn/memory_limit.php');

	foreach (array('/install', '/includes/fn') as $under) {
		mkdir($folder . $under, 0700, true);
	}

	foreach ($files as $file) {
		copy(PG_FUNCTIONS_DIR . '/' . $file, $folder . '/' . $file);
	}

	file_put_contents($folder . '/data', '');
	file_put_contents($folder . '/functions.php', "<?php echo 'reached'; exit;");

	$body = _files_incomplete_serve($folder, '/install/index.php', '1', true)[1];

	foreach (array_merge($files, array('data', 'functions.php', 'log')) as $file) {
		@unlink($folder . '/' . $file);
	}

	foreach (array('/install', '/includes/fn', '/includes', '') as $under) {
		@rmdir($folder . $under);
	}

	pg_assert_same('reached', $body);
}
