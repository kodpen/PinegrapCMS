<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A host that disables ini_set(): on PHP 8 a call of it ends the request, so
 * the installer, the router, init.php and the updater ask pg_ini_set().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs PHP code with ini_set() disabled in a process of its own; its output.
function ini_set_test_run($code, $disabled = 'ini_set')
{
	$file = tempnam(sys_get_temp_dir(), 'pg_ini_set_');

	file_put_contents($file, '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
' . $code);

	$lines = array();

	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -d session.save_path=' . escapeshellarg(sys_get_temp_dir()) . ' -d disable_functions=' . $disabled . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);

	return implode("\n", $lines);
}

function test_ini_set_disabled_keeps_the_session_cookie_closed()
{
	$code = '
require PG_FUNCTIONS_DIR . "/includes/fn/session_install.php";
pg_ini_set("error_reporting", E_ALL & ~E_NOTICE);
pg_ini_set("default_charset", "utf-8");
pg_ini_set("session.cookie_secure", true);
pg_ini_set("session.cookie_httponly", "1");
pg_ini_set("session.use_strict_mode", "1");
$open = session_start(pg_ini_session_options());
$cookie = session_get_cookie_params();
session_destroy();
echo json_encode(array(function_exists("ini_set"), $open, error_reporting() === (E_ALL & ~E_NOTICE), $cookie["secure"], $cookie["httponly"], (bool) ini_get("session.use_strict_mode")));
';

	pg_assert_same(array(false, true, true, true, true, true), json_decode(ini_set_test_run($code), true), 'disabled');
	pg_assert_same(array(true, true, true, true, true, true), json_decode(ini_set_test_run($code, ''), true), 'allowed');
}

function test_ini_set_disabled_with_the_time_limit()
{
	$output = ini_set_test_run('
require PG_FUNCTIONS_DIR . "/includes/fn/ini_set.php";
var_dump(pg_ini_set("max_execution_time", "9999"), pg_ini_session_options());
', 'ini_set,set_time_limit');

	pg_assert_contains('bool(false)', $output);
	pg_assert_same(false, strpos($output, 'rror'), $output);
}

// A direct call may come back only behind function_exists().
function test_ini_set_is_never_called_directly_on_the_way_in()
{
	$files = array('install/index.php', 'router.php', 'init.php', 'get_file.php', 'includes/panel/software.php', 'includes/api/fault.php', 'includes/fn/session_install.php', 'includes/fn/session_payment_bridge.php');

	foreach (array_merge($files, array_map(function ($file) {
		return 'includes/migrations/' . basename($file);
	}, glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php'))) as $file) {
		$lines = array();

		foreach (token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file)) as $token) {
			if (is_array($token) && ($token[0] === T_STRING) && ($token[1] === 'ini_set')) {
				$lines[] = $token[2];
			}
		}

		pg_assert_same(array(), $lines, $file);
	}
}

// The helper is there before the first setting is changed.
function test_ini_set_helper_is_loaded_first()
{
	foreach (array('install/index.php', 'router.php', 'init.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$loaded = strpos($source, "/includes/fn/ini_set.php');");

		pg_assert_true(($loaded !== false) && ($loaded < strpos($source, "pg_ini_set('")), $file);
	}
}
