<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A host that disables ini_set(): on PHP 8 a call of it ends the request, so
 * every file asks pg_ini_set(), pg_time_limit() and pg_ignore_user_abort().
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
function ini_set_test_run($code, $disabled = 'ini_set', $more = '')
{
	$file = tempnam(sys_get_temp_dir(), 'pg_ini_set_');

	file_put_contents($file, '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
' . $code);

	$lines = array();

	exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable_cli=0 -d display_errors=1 -d session.save_path=' . escapeshellarg(sys_get_temp_dir()) . ' -d disable_functions=' . $disabled . ' ' . $more . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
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

// Without set_time_limit() the setting behind it gives the time; without
// both, and without ignore_user_abort(), the request goes on as it is.
function test_ini_set_time_limit_and_user_abort_helpers()
{
	$code = '
require PG_FUNCTIONS_DIR . "/includes/fn/ini_set.php";
$answer = array(pg_time_limit(77), ini_get("max_execution_time"), pg_ignore_user_abort(true));
echo json_encode($answer);
';

	pg_assert_same(array(true, '77', true), json_decode(ini_set_test_run($code, ''), true), 'allowed');
	pg_assert_same(array(true, '77', false), json_decode(ini_set_test_run($code, 'set_time_limit,ignore_user_abort'), true), 'the setting');
	pg_assert_same(array(false, '0', true), json_decode(ini_set_test_run($code, 'set_time_limit,ini_set'), true), 'neither');
}

// PHPMailer changes sendmail_from around mail(), Stripe asks php_uname(): both
// without asking whether the host has the function.
function test_ini_set_bundled_libraries_go_on()
{
	$output = ini_set_test_run('
require PG_FUNCTIONS_DIR . "/includes/fn/ini_set.php";
require PG_FUNCTIONS_DIR . "/includes/fn/library_functions.php";
foreach (array("Exception", "PHPMailer", "SMTP") as $part) { require PG_FUNCTIONS_DIR . "/includes/phpmailer/src/" . $part . ".php"; }
class IniSetTestMailer extends PHPMailer\PHPMailer\PHPMailer {
	public function go() { $this->mailSend("X-Test: 1", "body"); }
}
$mailer = new IniSetTestMailer(true);
$mailer->Sender = "shop@example.test";
$mailer->addAddress("someone@example.test");
try { $mailer->go(); } catch (PHPMailer\PHPMailer\Exception $e) { echo "[refused]"; }
echo "[", (PHP_VERSION_ID >= 80000) ? php_uname() : PHP_OS, "][end]";
', 'ini_set,php_uname', '-d sendmail_path=true');

	pg_assert_contains('[' . PHP_OS . '][end]', $output);
	pg_assert_same(false, strpos($output, 'undefined function'), $output);
}

/**
 * The calls of the named functions in PHP source, methods, declarations and
 * names in a string or comment left out.
 *
 * @param string $source
 * @param array  $names
 * @return array array(name, line) each
 */
function ini_set_test_calls($source, array $names)
{
	$tokens = array_values(array_filter(token_get_all($source), function ($token) {
		return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
	}));
	$calls = array();

	foreach ($tokens as $i => $token) {
		if (!is_array($token) || !isset($tokens[$i + 1]) || ($tokens[$i + 1] !== '(')) {
			continue;
		}

		$name = strtolower(ltrim($token[1], '\\'));
		$before = ($i > 0) ? $tokens[$i - 1] : '';

		if (in_array($name, $names, true)
			&& !(is_array($before) && in_array($before[0], array(T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW), true))) {
			$calls[] = array($name, $token[2]);
		}
	}

	return $calls;
}

// Pinegrap's own PHP files, path from the software folder => source.
function ini_set_test_own_files()
{
	static $files = null;

	if ($files === null) {
		$files = array();
		$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

		foreach ($walk as $file) {
			$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));

			// Bundled libraries stay as they came; data/ holds the site's own.
			if ((substr($path, -4) === '.php')
				&& !preg_match('~^(data/|pclzip\.lib\.php|includes/(phpmailer|dompdf|stripe|iyzipay-php|qrcode|boxpacker)/)~', $path)) {
				$files[$path] = (string) file_get_contents($file->getPathname());
			}
		}
	}

	return $files;
}

// PHP 8 ends the request at a call of a function the host disabled.
function test_ini_set_never_called_past_the_helpers()
{
	// The helpers.
	$allowed = array('includes/fn/ini_set.php', 'includes/fn/library_functions.php');
	$found = array();

	foreach (ini_set_test_own_files() as $path => $source) {
		if (in_array($path, $allowed, true) || !preg_match('/\b(ini_set|set_time_limit|ignore_user_abort)\s*\(/i', $source)) {
			continue;
		}

		foreach (ini_set_test_calls($source, array('ini_set', 'set_time_limit', 'ignore_user_abort')) as $call) {
			$found[] = $path . ':' . $call[1] . ' ' . $call[0] . '()';
		}
	}

	pg_assert_same(array(), $found, 'use pg_ini_set(), pg_time_limit(), pg_ignore_user_abort()');
}

// The others hosts disable are asked for in the lines above the call.
function test_ini_set_other_functions_hosts_disable_are_asked_for()
{
	$names = array('disk_free_space', 'disk_total_space', 'php_uname', 'getmypid', 'sys_getloadavg', 'putenv', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'mail', 'opcache_get_status', 'opcache_reset', 'opcache_invalidate', 'posix_geteuid', 'symlink', 'chmod', 'gethostbyname', 'gethostbynamel', 'gethostbyaddr', 'dns_get_record');
	// pg_ffmpeg_allowed() asks for the proc_ functions it starts ffmpeg with.
	$elsewhere = array('includes/fn/ffmpeg.php proc_open');
	$found = array();

	foreach (ini_set_test_own_files() as $path => $source) {
		if (!preg_match('/\b(' . implode('|', $names) . ')\s*\(/i', $source)) {
			continue;
		}

		$lines = explode("\n", $source);

		foreach (ini_set_test_calls($source, $names) as $call) {
			$above = implode("\n", array_slice($lines, max(0, $call[1] - 45), min(45, $call[1])));

			if (!preg_match('/(function_exists|is_callable)\(\s*[\'"]' . $call[0] . '[\'"]/', $above) && !in_array($path . ' ' . $call[0], $elsewhere, true)) {
				$found[] = $path . ':' . $call[1] . ' ' . $call[0] . '()';
			}
		}
	}

	pg_assert_same(array(), $found, 'ask function_exists() first');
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

// LiteSpeed's PHP has litespeed_finish_request(), PHP-FPM the other one: the
// answer leaves first under both, and never on the command line.
function test_ini_set_finish_request_under_every_server()
{
	$code = '
require PG_FUNCTIONS_DIR . "/includes/fn/ini_set.php";
$called = array();
%s
echo json_encode(array(pg_finish_request_works("%s", %s), pg_finish_request("%s", %s), $called));
';
	$web = 'array("REQUEST_METHOD" => "GET", "REMOTE_ADDR" => "192.0.2.1")';
	$line = 'array("argv" => array("job.php"), "SCRIPT_FILENAME" => "job.php")';
	$run = function ($name, $sapi, $server) use ($code) {
		$define = ($name === '') ? '' : 'function ' . $name . '() { $GLOBALS["called"][] = "' . $name . '"; return true; }';

		return json_decode(ini_set_test_run(sprintf($code, $define, $sapi, $server, $sapi, $server), ''), true);
	};

	pg_assert_same(array(true, true, array('litespeed_finish_request')), $run('litespeed_finish_request', 'litespeed', $web), 'LiteSpeed');
	pg_assert_same(array(true, true, array('fastcgi_finish_request')), $run('fastcgi_finish_request', 'fpm-fcgi', $web), 'PHP-FPM');
	pg_assert_same(array(false, false, array()), $run('', 'cgi-fcgi', $web), 'a server that has neither');
	pg_assert_same(array(false, false, array()), $run('litespeed_finish_request', 'litespeed', $line), 'lsphp in a crontab line');
}

// A place that names one server's function makes the visitors of the other wait.
function test_ini_set_finish_request_only_through_the_helper()
{
	$found = array();

	foreach (ini_set_test_own_files() as $path => $source) {
		if (($path !== 'includes/fn/ini_set.php') && preg_match('/[\'"](fastcgi|litespeed)_finish_request[\'"]/', $source)) {
			$found[] = $path;
		}

		if (($path !== 'includes/fn/ini_set.php') && ini_set_test_calls($source, array('fastcgi_finish_request', 'litespeed_finish_request'))) {
			$found[] = $path;
		}
	}

	pg_assert_same(array(), array_values(array_unique($found)), 'use pg_finish_request()');
}

// lsphp says "litespeed" in a crontab line as in a web request. Only a run
// that has the script as its argument and nothing of a request is the command
// line: a request can bring arguments of its own in its query.
function test_ini_set_command_line_told_apart_under_litespeed()
{
	$line = array('SCRIPT_FILENAME' => '/home/site/pinegrap/job.php', 'argv' => array('/home/site/pinegrap/job.php', '--now'));
	$web = array('SCRIPT_FILENAME' => '/home/site/pinegrap/job.php', 'REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/pinegrap/job.php', 'REMOTE_ADDR' => '192.0.2.1');

	pg_assert_true(pg_command_line('litespeed', $line), 'lsphp job.php');
	pg_assert_false(pg_command_line('litespeed', $web), 'a request');
	pg_assert_false(pg_command_line('litespeed', array('argv' => $line['argv']) + $web), 'a request with arguments');

	foreach (array('REQUEST_METHOD', 'REQUEST_URI', 'REMOTE_ADDR') as $one) {
		pg_assert_false(pg_command_line('litespeed', $line + array($one => $web[$one])), 'anything of a request: ' . $one);
	}

	pg_assert_false(pg_command_line('litespeed', array()), 'nothing known');
	pg_assert_false(pg_command_line('litespeed', array('argv' => array()) + $line), 'no script named');
	pg_assert_true(pg_command_line('cli', $web), 'PHP\'s own command line');
	pg_assert_false(pg_command_line('fpm-fcgi', $line), 'never another server');
}

// The installer's command line writes a method into $_SERVER on the way: the
// run stays what it was.
function test_ini_set_command_line_answer_holds_for_the_run()
{
	$code = '
require PG_FUNCTIONS_DIR . "/includes/fn/ini_set.php";
unset($_SERVER["REQUEST_METHOD"], $_SERVER["REQUEST_URI"], $_SERVER["REMOTE_ADDR"]);
$_SERVER["SCRIPT_FILENAME"] = $_SERVER["argv"][0];
$answers = array(pg_command_line("litespeed"));
$_SERVER["REQUEST_METHOD"] = "POST";
$answers[] = pg_command_line("litespeed");
$answers[] = pg_command_line("litespeed", $_SERVER);
echo json_encode($answers);
';

	pg_assert_same(array(true, true, false), json_decode(ini_set_test_run($code, ''), true));
}

// The doors a crontab line comes in by ask the helper.
function test_ini_set_scheduled_scripts_ask_for_the_command_line()
{
	foreach (array('job.php', 'seo_analyze_job.php', 'waf_unban.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$helper = strpos($source, "/includes/fn/ini_set.php');");
		$asked = strpos($source, '!pg_command_line()');

		pg_assert_true(($helper !== false) && ($asked !== false) && ($helper < $asked), $file);
		pg_assert_false(strpos($source, 'PHP_SAPI !=='), $file . ' asks nothing else');
	}

	pg_assert_contains("return pg_command_line() || defined('PG_CRON_DISPATCH');", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cron.php'));
	pg_assert_same(2, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php'), 'if (pg_command_line() && (isset($argv[1]))'), 'the upgrade and the installation');
}
