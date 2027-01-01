<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a file in a private, registration or members' folder sends a
 * signed-out visitor to the site's designed sign-in page (get_file.php,
 * includes/file_sign_in.php). get_file.php never loads functions.php, so the
 * address is worked out in a PHP process of its own that holds only what a
 * file request holds: a function the lookup needs and the file does not load
 * ends that process, as it would end the visitor's request.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The address pg_file_sign_in_url() gives in a process without functions.php.
// $site: 'legacy' (a live classic page of the type), 'page' (the designed
// sign-in page exists), 'access' (its folder's access), 'ready' (the
// database has the page editor's columns), 'maintenance' (config row),
// 'language' (LANGUAGE_PATH).
function _file_sign_in_run($screen, array $site = array())
{
	$site += array('legacy' => false, 'page' => true, 'access' => 'public', 'ready' => true, 'maintenance' => array(), 'language' => '');

	$script = <<<'PHP'
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
$site = json_decode($argv[3], true);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PATH', '/');
define('USER_LOGGED_IN', false);
define('USER_ID', '');
if ($site['language'] !== '') { define('LANGUAGE_PATH', $site['language']); }
class db { public static $con = true; }
function output_error($message, $code = 0) { exit('ERROR ' . $message); }
function escape($text) { return addslashes($text); }
function db_items($query) {
	global $site;
	if (strpos($query, 'FROM shared_components') !== false) {
		return $site['page'] ? array(array('id' => 7, 'system_region_config' => '{"regionType":"login_form"}')) : array();
	}
	if (strpos($query, 'AS tree') !== false) {
		return array(array('page_id' => 5, 'tree' => '{"sharedId":7}'));
	}
	if (strpos($query, 'page.page_title') !== false) {
		return array(array('page_id' => 5, 'page_name' => 'sign in', 'page_title' => '', 'page_folder' => 3, 'page_style' => 2));
	}
	if (strpos($query, 'FROM folder') !== false) {
		return array(array('folder_id' => 3, 'folder_parent' => 0, 'folder_access_control_type' => $site['access']));
	}
	return array();
}
function db_item($query) {
	global $site;
	if (strpos($query, 'page_type = ') !== false) {
		return ($site['legacy'] !== false && strpos($query, "'" . $site['legacy'] . "'") !== false) ? array('page_id' => 9) : null;
	}
	if (strpos($query, 'page_folder, page_style') !== false) {
		return array('page_folder' => 3, 'page_style' => 2, 'page_type' => 'standard');
	}
	$rows = db_items($query);
	return $rows ? $rows[0] : null;
}
function db_value($query) {
	global $site;
	if (strpos($query, 'information_schema') !== false) {
		return (strpos($query, 'recycle_folder_id') !== false) ? 0 : (int) $site['ready'];
	}
	return null;
}
require PG_FUNCTIONS_DIR . '/includes/authentication.php';
require PG_FUNCTIONS_DIR . '/includes/fn/lang_files.php';
require PG_FUNCTIONS_DIR . '/includes/fn/lang.php';
require PG_FUNCTIONS_DIR . '/includes/fn/request_scheme.php';
require PG_FUNCTIONS_DIR . '/includes/file_sign_in.php';
// Asked once without a connection: a site without a Drafts folder.
db::$con = false;
pg_page_draft_ready();
db::$con = true;
echo pg_file_sign_in_url($argv[2], '/a file.pdf?x=1', 'CLASSIC', $site['maintenance']);
PHP;

	$file = tempnam(sys_get_temp_dir(), 'pgsignin');
	file_put_contents($file, $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR)
		. ' ' . escapeshellarg($screen) . ' ' . escapeshellarg(json_encode($site)) . ' 2>&1', $output);
	unlink($file);

	return implode("\n", $output);
}

function test_file_sign_in_goes_to_the_designed_page()
{
	foreach (array('index.php', 'registration_entrance.php', 'membership_entrance.php') as $screen) {
		pg_assert_same('/sign%20in?send_to=%2Fa+file.pdf%3Fx%3D1', _file_sign_in_run($screen), $screen);
	}

	pg_assert_same('/en/sign%20in?send_to=%2Fa+file.pdf%3Fx%3D1', _file_sign_in_run('index.php', array('language' => '/en/')), 'the language of the address');
}

function test_file_sign_in_keeps_the_classic_screen()
{
	pg_assert_same('CLASSIC', _file_sign_in_run('registration_entrance.php?allow_guest=true'), 'the guest screen offers going on as a guest');
	pg_assert_same('CLASSIC', _file_sign_in_run('index.php', array('page' => false)), 'no designed sign-in page');
	pg_assert_same('CLASSIC', _file_sign_in_run('membership_entrance.php', array('access' => 'membership')), 'a sign-in page the visitor cannot open');
	pg_assert_same('CLASSIC', _file_sign_in_run('index.php', array('ready' => false)), 'a database before the page editor');

	$types = array(
		'index.php' => 'login',
		'registration_entrance.php' => 'registration entrance',
		'membership_entrance.php' => 'membership entrance',
	);

	foreach ($types as $screen => $type) {
		pg_assert_same('CLASSIC', _file_sign_in_run($screen, array('legacy' => $type)), 'a live classic page: ' . $type);
	}
}

// Files are served while maintenance mode holds and the site's pages are not:
// the designed sign-in page would answer 503.
function test_file_sign_in_stays_classic_while_maintenance_mode_holds()
{
	pg_assert_same('CLASSIC', _file_sign_in_run('index.php', array('maintenance' => array('maintenance_mode' => 1, 'maintenance_until' => 0))), 'on');
	pg_assert_contains('/sign%20in', _file_sign_in_run('index.php', array('maintenance' => array('maintenance_mode' => 1, 'maintenance_until' => 1000))), 'past its end');
	pg_assert_contains('/sign%20in', _file_sign_in_run('index.php', array('maintenance' => array('maintenance_mode' => 0, 'maintenance_until' => 0))), 'off');
}

// The lookup is loaded by the redirect alone, after the refusal of a picture
// or a style sheet inside a page.
function test_file_sign_in_is_loaded_only_for_a_redirect()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_file.php');
	$start = (int) strpos($source, 'function get_file_sign_in_redirect(');
	$body = substr($source, $start, strpos($source, "\n}", $start) - $start);

	pg_assert_same(1, substr_count($source, '/includes/file_sign_in.php'), 'loaded in one place');
	pg_assert_contains('/includes/file_sign_in.php', $body);
	pg_assert_true(strpos($body, 'output_error(') < strpos($body, '/includes/file_sign_in.php'), 'after the refusal');
}
