<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests which sign-in page the links and redirects of a designed page lead a
 * signed-out visitor to: a page's own comment form, its "get notified" line,
 * a form view directory with a closed list, and the "Sign in" link of the
 * registration, membership and forgot password widgets. Each asks for the
 * designed sign-in page before a classic one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _guest_sign_in_source($file)
{
	return str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The body of function $name in $source, '' when it is not there.
function _guest_sign_in_body($source, $name)
{
	return preg_match('/^function ' . preg_quote($name, '/') . '\(.*?\n\}\n/sm', $source, $m) ? $m[0] : '';
}

// The address the comment sign-in link gets. $entrance: the live classic
// entrance page's name or null; $designed: the designed sign-in page's name
// or ''; $visual: whether the page with the form is a designed one.
function _guest_sign_in_comment_url($entrance, $designed, $visual, $anchor)
{
	$script = <<<'PHP'
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
list(, $dir, $json) = $argv;
$in = json_decode($json, true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('PATH', '/');
function encode_url_path($p) { return rawurlencode($p); }
function pg_page_read($key, $read) { return $read(); }
function pg_page_type_live_row($type) { global $in; return ($in['entrance'] === null) ? null : array('page_id' => 7); }
function get_page_name($id) { global $in; return $in['entrance']; }
function pg_sw_page_is_visual($id) { global $in; return $in['visual']; }
function pg_multi_page_design_ready() { return true; }
function db_value($q) { return 0; }
function _pg_sw_open_widget_page_name($type, $style = 0, &$found = 0) { global $in; return $in['designed']; }
function _pg_sw_open_classic_page($type, $style = 0) { global $in; return ($in['entrance'] === null) ? null : array('page_id' => 7, 'page_name' => $in['entrance']); }
function _pg_sw_page_is_converted($id, $type) { return false; }
function _pg_sw_page_base() { return '/'; }
$cut = function ($file, $name) use ($dir) {
	$source = str_replace("\r", '', file_get_contents($dir . '/' . $file));
	preg_match('/^function ' . $name . '\(.*?\n\}\n/sm', $source, $m);
	eval($m[0]);
};
$cut('includes/fn/widget_helpers.php', 'pg_sw_sign_in_url');
$cut('includes/fn/widgets_comments.php', 'pg_comments_widget_login_url');
echo pg_comments_widget_login_url(5, '/post' . $in['anchor']);
PHP;
	$file = tempnam(sys_get_temp_dir(), 'pgsign');
	file_put_contents($file, $script);
	$in = json_encode(array('entrance' => $entrance, 'designed' => $designed, 'visual' => $visual, 'anchor' => $anchor));
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg($in) . ' 2>&1');
	unlink($file);

	return $out;
}

function test_comment_form_and_watcher_links_ask_the_shared_address()
{
	$page = _guest_sign_in_source('get_page_content.php');
	pg_assert_same(1, substr_count($page, "pg_comments_widget_login_url(\$system_region_properties['page_id'], pg_visitor_return_url('#software_add_comment'))"), 'the comment form');
	pg_assert_same(1, substr_count($page, "pg_comments_widget_login_url(\$system_region_properties['page_id'], pg_visitor_return_url('#software_watcher'))"), 'the "get notified" line');
	pg_assert_false(strpos($page, '/registration_entrance.php?send_to=') !== false, 'no link straight to the classic screen');
}

function test_comment_sign_in_address()
{
	foreach (array('#software_add_comment', '#software_watcher') as $anchor) {
		$back = '?send_to=' . urlencode('/post' . $anchor);
		pg_assert_same('/sign-in' . $back, _guest_sign_in_comment_url('entrance', 'sign-in', true, $anchor), 'a designed page: the designed sign-in page, the entrance page live');
		pg_assert_same('/entrance' . $back, _guest_sign_in_comment_url('entrance', '', true, $anchor), 'a designed page, no designed sign-in page');
		pg_assert_same('/entrance' . $back, _guest_sign_in_comment_url('entrance', 'sign-in', false, $anchor), 'a classic page keeps its entrance page');
		pg_assert_same('/sign-in' . $back, _guest_sign_in_comment_url(null, 'sign-in', false, $anchor), 'a classic page, no entrance page');
		pg_assert_same('/pinegrap/registration_entrance.php' . $back, _guest_sign_in_comment_url(null, '', true, $anchor), 'neither page');
	}
}

function test_form_view_directory_asks_the_designed_sign_in_page()
{
	$source = _guest_sign_in_source('get_form_view_directory_screen_content.php');
	pg_assert_true(preg_match('/if \(USER_LOGGED_IN == false\) \{(.*?)\n                \}/s', $source, $m) === 1, 'the redirect is there');
	pg_assert_true(strpos($m[1], 'go(pg_sw_sign_in_url(') !== false, 'through the designed sign-in page');
	pg_assert_true(strpos($m[1], 'pg_sw_page_is_visual($current_page_id), $current_page_id') !== false, 'for the page the directory is on');
}

function test_member_widgets_link_the_designed_sign_in_page_first()
{
	$source = _guest_sign_in_source('includes/fn/widgets.php');
	foreach (array('registration', 'membership', 'forgot_password') as $widget) {
		$body = _guest_sign_in_body($source, '_render_system_widget_' . $widget);
		pg_assert_true(strpos($body, "_pg_acct_page_url(isset(\$cfg['login_page_id']) ? \$cfg['login_page_id'] : 0, 'login')") !== false, $widget . ' asks the account widgets\' order');
		pg_assert_false(strpos($body, "get_page_type_url('login')") !== false, $widget . ' does not ask for the classic page first');
	}
}
