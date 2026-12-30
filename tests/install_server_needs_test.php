<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Unit tests: what the installer answers where PHP is too old or lacks an
 * extension (includes/install/server_needs.php), and that install/index.php
 * asks before it loads anything.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/install/server_needs.php');

function test_install_needs_refuses_a_new_site_for_each_extension()
{
	foreach (array('mysqli', 'mbstring', 'json', 'session', 'ctype', 'openssl', 'curl') as $extension) {
		foreach (array('<?php ?>', "<?php\n\n?>\n", '', false) as $config) {
			pg_assert_same(array($extension), pg_install_needs_refused(array(3 => $extension), $config), $extension);
		}
	}
}

// A site that ran without them goes on to its upgrade or restore.
function test_install_needs_lets_a_site_go_on()
{
	$lacking = array('mbstring', 'openssl', 'curl');

	foreach (array("<?php\ndefine('DB_HOST', 'localhost');\n?>", "<?php require '/etc/site.php';") as $config) {
		pg_assert_same(array('mbstring'), pg_install_needs_refused($lacking, $config), $config);
		pg_assert_same(array(), pg_install_needs_refused(array('openssl', 'curl'), $config), $config);
		pg_assert_same(array('ctype'), pg_install_needs_refused(array('ctype'), $config), 'no page of a site opens without it');
	}
}

function test_install_needs_language()
{
	pg_assert_same('tr', pg_install_needs_language('', 'tr-TR,tr;q=0.9,en;q=0.8'));
	pg_assert_same('tr', pg_install_needs_language('', 'it, tr;q=0.5'), 'the first of the two');
	pg_assert_same('en', pg_install_needs_language('', 'en-US,en;q=0.9,tr;q=0.8'));
	pg_assert_same('en', pg_install_needs_language('', 'de-DE, en;q=0.9, tr;q=0.8'));
	pg_assert_same('en', pg_install_needs_language('', ''));
	pg_assert_same('tr', pg_install_needs_language('tr', 'en'), 'the address wins');
	pg_assert_same('en', pg_install_needs_language('en', 'tr'), 'the address wins');
	pg_assert_same('tr', pg_install_needs_language(array('en'), 'tr'), 'an array is no language');
}

function test_install_needs_page_names_what_is_missing()
{
	foreach (array('en' => 'Missing PHP extension: ', 'tr' => 'PHP eklentisi eksik: ') as $language => $words) {
		$page = pg_install_needs_page(pg_install_needs_texts(false, array('mbstring', 'curl'), $language), $language);

		pg_assert_contains('<html lang="' . $language . '">', $page);
		pg_assert_contains($words . 'mbstring', $page);
		pg_assert_contains($words . 'curl', $page);
		pg_assert_same(false, strpos($page, 'PHP 7.1'), 'the version is not at fault');

		$old = pg_install_needs_page(pg_install_needs_texts(true, array(), $language), $language);

		pg_assert_contains('PHP 7.1', $old);
		pg_assert_same(false, strpos($old, $words), 'no extension is at fault');

		foreach (array($page, $old) as $html) {
			pg_assert_same(0, preg_match('~\.php|includes/|Pinegrap|\d+\.\d+\.\d+~', $html), 'no path, name or version of the software');
		}
	}
}

// An old PHP reads both files before it can answer. PHP's own tokens tell
// what it cannot read.
function test_install_needs_files_stay_readable_for_an_old_php()
{
	foreach (array('/install/index.php', '/includes/install/server_needs.php') as $file) {
		foreach (token_get_all((string) file_get_contents(PG_FUNCTIONS_DIR . $file)) as $token) {
			if (is_array($token) && in_array(token_name($token[0]), array('T_COALESCE', 'T_COALESCE_EQUAL', 'T_SPACESHIP', 'T_FN', 'T_MATCH', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_YIELD_FROM'), true)) {
				pg_assert_same('', $token[1], $file . ':' . $token[2] . ' cannot be read by an old PHP');
			}
		}
	}
}

// PHP without its php.ini has no mysqli where it is a file of its own.
function test_install_needs_installer_says_so_itself()
{
	if (!function_exists('proc_open')) {
		return;
	}

	$run = function ($arguments) {
		$process = proc_open(escapeshellarg(PHP_BINARY) . ' -n ' . $arguments, array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		$out = stream_get_contents($pipes[1]);
		$errors = stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);

		return array(proc_close($process), $out, $errors);
	};

	$loaded = $run('-m');

	if (preg_match('/^mysqli\r?$/m', $loaded[1])) {
		return;
	}

	$config = PG_FUNCTIONS_DIR . '/data/config.php';
	$before = is_file($config) ? md5_file($config) : '';
	$answer = $run(escapeshellarg(PG_FUNCTIONS_DIR . '/install/index.php') . ' install');

	pg_assert_same(1, $answer[0], $answer[1] . $answer[2]);
	pg_assert_contains('Missing PHP extension: mysqli', $answer[2]);
	pg_assert_same('', $answer[1], 'nothing else ran');
	pg_assert_same($before, is_file($config) ? md5_file($config) : '', 'nothing was written');
}

// The site's address leads to the installer without mbstring too.
function test_install_needs_router_reaches_the_installer_first()
{
	$router = (string) file_get_contents(PG_FUNCTIONS_DIR . '/router.php');

	pg_assert_true(strpos($router, 'pg_not_installed_stop()') < strpos($router, 'mb_'), 'no mbstring function before it');
}
