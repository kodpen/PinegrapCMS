<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the download assistant (download_assistant.php at the root): the
 * check of the folder before an archive is unpacked, and, read as text, the
 * limits on the download, the headers, the removal of the package and a page
 * that asks no other host for anything.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Loads the assistant's functions without running it.
 */
function download_assistant_test_load()
{
	if (!defined('DA_FUNCTIONS_ONLY')) {
		define('DA_FUNCTIONS_ONLY', true);
	}

	include_once(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
}

/**
 * @return string
 */
function download_assistant_test_source()
{
	return (string) pg_test_read_source(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
}

// A stream wrapper whose tree is a table of paths and modes, so a read-only
// file or folder stays read-only for root too: PHP reads the mode bits of a
// wrapper's stat. Writable entries carry the write bit for everyone.
class download_assistant_test_tree
{
	public static $modes = array();

	public $context;

	public function url_stat($path, $flags)
	{
		$path = rtrim($path, '/');

		if (!isset(self::$modes[$path])) {
			return false;
		}

		return array('mode' => self::$modes[$path], 'nlink' => 1, 'uid' => 12345, 'gid' => 12345, 'size' => 0);
	}
}

/**
 * Runs $test with the tree registered as datree://, holding $modes
 * (path under datree://site => mode).
 *
 * @param array    $modes
 * @param callable $test
 */
function download_assistant_test_tree(array $modes, callable $test)
{
	download_assistant_test_load();

	download_assistant_test_tree::$modes = array();

	foreach ($modes as $path => $mode) {
		download_assistant_test_tree::$modes[rtrim('datree://site/' . $path, '/')] = $mode;
	}

	stream_wrapper_register('datree', 'download_assistant_test_tree');

	try {
		$test();
	} finally {
		stream_wrapper_unregister('datree');
	}
}

// A folder that takes everything the archive holds blocks nothing: existing
// writable files, existing directories, new files in new folders.
function test_download_assistant_extract_check_passes()
{
	download_assistant_test_tree(array(
		'' => 040777,
		'index.php' => 0100666,
		'pinegrap' => 040777,
		'pinegrap/init.php' => 0100666,
	), function () {
		$blocked = da_extract_blocked('datree://site', array('index.php', 'pinegrap/init.php', 'pinegrap/new/deep/file.php'), array('pinegrap', 'pinegrap/new'));
		pg_assert_same(array(), $blocked, 'nothing blocks');
	});
}

// A folder that takes no file is named itself, before any entry.
function test_download_assistant_extract_check_folder_closed()
{
	download_assistant_test_tree(array(
		'' => 040555,
	), function () {
		pg_assert_same(array('datree://site'), da_extract_blocked('datree://site', array('index.php'), array()), 'the folder is named');
	});
}

// An existing file the web server cannot write blocks, and so does a new
// file whose nearest existing folder takes no file, however deep it lies.
function test_download_assistant_extract_check_read_only()
{
	download_assistant_test_tree(array(
		'' => 040777,
		'index.php' => 0100444,
		'locked' => 040555,
		'open.php' => 0100666,
	), function () {
		$blocked = da_extract_blocked('datree://site', array('index.php', 'open.php', 'locked/new.php', 'locked/a/b/new.php'), array());
		pg_assert_same(array('index.php', 'locked/new.php', 'locked/a/b/new.php'), $blocked, 'read-only file and closed folder');
	});
}

// A file where a directory is expected, and a directory where a file is.
function test_download_assistant_extract_check_wrong_kind()
{
	download_assistant_test_tree(array(
		'' => 040777,
		'assets' => 0100666,
		'config.php' => 040777,
	), function () {
		$blocked = da_extract_blocked('datree://site', array('config.php', 'assets/app.js'), array('assets'));
		pg_assert_same(array('assets/', 'config.php', 'assets/app.js'), $blocked, 'each wrong kind is named');
	});
}

// The list stops at the limit.
function test_download_assistant_extract_check_limit()
{
	download_assistant_test_tree(array(
		'' => 040777,
		'locked' => 040555,
	), function () {
		$files = array();

		for ($i = 0; $i < 30; $i++) {
			$files[] = 'locked/f' . $i . '.php';
		}

		pg_assert_same(3, count(da_extract_blocked('datree://site', $files, array(), 3)), 'three named');
	});
}

// The real filesystem: an empty folder of its own takes a new tree.
function test_download_assistant_extract_check_real_folder()
{
	download_assistant_test_load();

	$dir = sys_get_temp_dir() . '/pg_download_assistant_test_' . bin2hex(random_bytes(4));
	mkdir($dir);
	file_put_contents($dir . '/index.php', 'x');

	pg_assert_same(array(), da_extract_blocked($dir, array('index.php', 'pinegrap/init.php'), array('pinegrap')), 'a writable folder');

	@unlink($dir . '/index.php');
	@rmdir($dir);
}

// Entry names that would reach outside the folder are refused.
function test_download_assistant_safe_entry()
{
	download_assistant_test_load();

	pg_assert_same('pinegrap/init.php', da_safe_entry('pinegrap/init.php'), 'a plain path');
	pg_assert_same('pinegrap/assets', da_safe_entry('pinegrap/assets/'), 'a directory loses its slash');
	pg_assert_same('a/b.php', da_safe_entry('a\\b.php'), 'backslashes are slashes');

	foreach (array('', '/etc/passwd', '../x.php', 'a/../../x.php', 'a//b', './a', 'C:/x', "a\0b") as $name) {
		pg_assert_same('', da_safe_entry($name), 'refused: ' . str_replace("\0", '\0', $name));
	}
}

// The redirect goes to the script's own path, never the request line.
function test_download_assistant_self_path()
{
	download_assistant_test_load();

	$saved = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : null;

	$_SERVER['SCRIPT_NAME'] = '/site/download_assistant.php';
	pg_assert_same('/site/download_assistant.php', da_self_path(), 'the script path');

	foreach (array('', '//evil.example/x.php', "/a.php\r\nX: y", 'relative.php', '/a/b', '/a b.php') as $value) {
		$_SERVER['SCRIPT_NAME'] = $value;
		pg_assert_same('download_assistant.php', da_self_path(), 'falls back for: ' . addcslashes($value, "\r\n"));
	}

	if ($saved === null) {
		unset($_SERVER['SCRIPT_NAME']);
	} else {
		$_SERVER['SCRIPT_NAME'] = $saved;
	}
}

// The page asks no other host for anything and runs no script; the name and
// the logo are right, and no browser dialog confirms.
function test_download_assistant_page_self_contained()
{
	download_assistant_test_load();

	$source = download_assistant_test_source();

	pg_assert_false(stripos($source, 'cdn.') !== false, 'no CDN');
	pg_assert_false(stripos($source, '<script') !== false, 'no script');
	pg_assert_false(strpos($source, '<link') !== false, 'no stylesheet link');
	pg_assert_false(strpos($source, 'PineGrap') !== false, 'the name is Pinegrap');
	pg_assert_false(strpos($source, 'confirm(') !== false, 'no browser confirm');

	foreach (array('fresh', 'partial', 'installed', 'update') as $state) {
		$page = da_page($state, '2026.11.0', '2026.12.0', 'A notice <b>');

		pg_assert_same(1, substr_count($page, '<svg'), $state . ': one svg');
		pg_assert_same(1, substr_count($page, '</svg>'), $state . ': the svg is closed');
		pg_assert_false((bool) preg_match('#(src|href)="(https?:)?//#i', $page), $state . ': no address of another host');
		pg_assert_contains('A notice &lt;b&gt;', $page, $state . ': the notice is escaped');
		pg_assert_contains('prefers-color-scheme: dark', $page, $state . ': a dark scheme');
	}

	$partial = da_page('partial', '', '', '');
	pg_assert_contains('Complete Install', $partial, 'partial: complete install');
	pg_assert_false(strpos($partial, '<button') !== false, 'partial: no other button');

	$update = da_page('update', '2026.11.0', '2026.12.0', '');
	pg_assert_contains('without a backup', $update, 'update: the backup line');
	pg_assert_contains('name="confirm" value="1" required', $update, 'update: confirmed by a checkbox');
}

// Only https is spoken, redirects included; the stream fallback runs only
// without cURL and follows nothing; the body is capped and streamed.
function test_download_assistant_download_limits()
{
	$source = download_assistant_test_source();

	pg_assert_contains('curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);', $source, 'https only');
	pg_assert_contains('curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS);', $source, 'redirects https only');
	pg_assert_contains('curl_setopt($ch, CURLOPT_MAXREDIRS, 3);', $source, 'few redirects');
	pg_assert_contains("'follow_location' => 0", $source, 'the fallback follows no redirect');
	pg_assert_contains("function_exists('curl_init')\n        ? da_download_curl(", $source, 'the fallback only without cURL');
	pg_assert_contains('CURLOPT_WRITEFUNCTION', $source, 'written as it arrives');
	pg_assert_contains("define('DA_PACKAGE_MAX_BYTES', 300 * 1024 * 1024);", $source, 'a size ceiling');
	pg_assert_false(strpos($source, "\$bytes = @file_get_contents(\$url") !== false, 'the package is not read into memory');
}

// The headers before an install, and no redirect to the request line.
function test_download_assistant_headers_and_redirects()
{
	$source = download_assistant_test_source();

	pg_assert_contains("header('X-Frame-Options: DENY');", $source, 'no framing');
	pg_assert_contains("header('X-Content-Type-Options: nosniff');", $source, 'nosniff');
	pg_assert_contains("default-src 'none'; style-src 'unsafe-inline'", $source, 'a content security policy');
	pg_assert_contains("frame-ancestors 'none'", $source, 'frame ancestors');
	pg_assert_true((bool) preg_match('/if \(!\$is_installed\) \{\s+da_security_headers\(\);/', $source), 'sent when init.php did not');
	pg_assert_false((bool) preg_match("/header\\('Location: ' \\. \\\$_SERVER\\['REQUEST_URI'\\]/", $source), 'no redirect to the request line');
}

// The package is removed on every exit, and the folder is asked before the
// download and before the archive is unpacked.
function test_download_assistant_package_removed_and_folder_checked()
{
	$source = download_assistant_test_source();

	$register = strpos($source, "register_shutdown_function('da_remove_package', \$package);");
	$download = strpos($source, '$download_error = da_download(');
	$writable = strpos($source, 'if (!da_dir_writable($root)) {');
	$blocked = strpos($source, '$blocked = da_extract_blocked($root,');
	$extract = strpos($source, '$extracted = $zip->extractTo($root);');

	pg_assert_true($register !== false && $register < $download, 'removal registered before the download');
	pg_assert_true($writable !== false && $writable < $download, 'the folder is asked before the download');
	pg_assert_true($blocked !== false && $blocked < $extract, 'the entries are asked before extraction');
}
