<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests whose sign-in page a signed-out visitor of a closed page is sent to
 * (pg_sw_sign_in_url() in includes/fn/widget_helpers.php) on a site with
 * several designs: the page's own design first, by the login widget or by a
 * classic page of the type. Worked out in a PHP process of its own, over a
 * site of a few pages.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The address for a page of design $style. $pages: rows of array(id, name,
// type, folder, style, has the login widget). Folder 1 is public, 2 members'
// only, 8 the Drafts folder, 9 the Recycle Bin.
function _own_sign_in_run($style, array $pages, $type = 'login', $language = '')
{
	$script = <<<'PHP'
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');
$in = json_decode($argv[2], true);
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PATH', '/');
if ($in['language'] !== '') define('LANGUAGE_PATH', $in['language']);
function e($t) { return addslashes((string) $t); }
function encode_url_path($p) { return rawurlencode($p); }
function pg_multi_page_design_ready() { return true; }
function pg_page_off_site_folder_ids() { return array(8, 9); }
function pg_preview_as_view_access($folder) { return in_array((int) $folder, array(1, 8, 9), true); }
function pg_preview_as_page_view_access($page_id, $folder) { return pg_preview_as_view_access($folder); }
function pg_designer_not_binned_sql() { return ''; }
function rows() {
	global $in;
	return array_map(function ($r) { return array_combine(array('page_id', 'page_name', 'page_type', 'page_folder', 'page_style', 'widget'), $r); }, $in['pages']);
}
function pg_sw_widget_pages($type) { return array_values(array_filter(rows(), function ($r) { return $r['widget']; })); }
function pg_page_type_live_row($type) {
	foreach (rows() as $r) if ($r['page_type'] === $type && (int) $r['page_folder'] !== 9) return $r;
	return null;
}
function pg_sw_first_viewable_page(array $pages, $can, array $prefer = array()) {
	foreach ($prefer as $s) foreach ($pages as $p) if ((int) $s > 0 && $p['page_style'] === (int) $s) return $p;
	return $pages ? $pages[0] : null;
}
function db_value($q) { global $in; return $in['style']; }
function db_item($q) {
	preg_match("/page_id = '(\d+)'/", $q, $m);
	foreach (rows() as $r) if ((int) $r['page_id'] === (int) $m[1]) return $r;
	return null;
}
function db_items($q) {
	preg_match("/page_type = '([^']*)'/", $q, $t);
	preg_match("/page_style = '(\d+)'/", $q, $s);
	preg_match("/NOT IN \(([\d,]*)\)/", $q, $out);
	return array_values(array_filter(rows(), function ($r) use ($t, $s, $out) {
		return $r['page_type'] === $t[1] && (int) $r['page_style'] === (int) $s[1] && !in_array((string) $r['page_folder'], explode(',', $out[1]), true);
	}));
}
// Only the functions under test: the page lists above stand in for the rest.
$helpers = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widget_helpers.php'));
foreach (array('pg_sw_sign_in_url', '_pg_sw_page_base', '_pg_sw_open_widget_page_name', '_pg_sw_open_classic_page') as $name) {
	if (!preg_match('/^function ' . $name . '\(.*?^}/ms', $helpers, $found)) exit('no ' . $name . '()');
	eval($found[0]);
}
echo pg_sw_sign_in_url('/closed page', 'SCREEN', $in['type'], true, 100);
PHP;
	$file = tempnam(sys_get_temp_dir(), 'pgown');
	file_put_contents($file, $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' '
		. escapeshellarg(json_encode(array('style' => $style, 'pages' => $pages, 'type' => $type, 'language' => $language))) . ' 2>&1', $output);
	unlink($file);
	return implode("\n", $output);
}

function test_own_design_sign_in_page_by_widget_or_classic_page()
{
	$main  = array(1, 'main sign in', 'standard', 1, 5, true);
	$moved = array(2, 'moved login', 'login', 1, 7, false);
	$back  = '?send_to=%2Fclosed+page';

	pg_assert_same('SCREEN', _own_sign_in_run(7, array($main, $moved)), 'the moved design\'s classic page, which the classic screen draws');
	pg_assert_same('/moved%20login' . $back, _own_sign_in_run(7, array($main, array(3, 'older login', 'login', 1, 6, false), $moved)),
		'its own address when the screen would draw another design\'s page');
	pg_assert_same('/en/moved%20login' . $back, _own_sign_in_run(7, array($main, array(3, 'older login', 'login', 1, 6, false), $moved), 'login', '/en/'), 'in the page\'s language');
	pg_assert_same('/own%20sign%20in' . $back, _own_sign_in_run(7, array($main, $moved, array(4, 'own sign in', 'standard', 1, 7, true))), 'the widget\'s page of the design before its classic one');
	pg_assert_same('/main%20sign%20in' . $back, _own_sign_in_run(5, array($main, $moved)), 'the main design keeps its own');
}

function test_own_design_classic_page_the_visitor_cannot_open_does_not_count()
{
	$main = array(1, 'main sign in', 'standard', 1, 5, true);
	foreach (array('members\' only' => 2, 'a draft' => 8, 'in the Recycle Bin' => 9) as $what => $folder) {
		pg_assert_same('/main%20sign%20in?send_to=%2Fclosed+page', _own_sign_in_run(7, array($main, array(2, 'moved login', 'login', $folder, 7, false))), $what);
	}
}

function test_own_design_other_types_and_no_design()
{
	$main = array(1, 'main sign in', 'standard', 1, 5, true);
	foreach (array('registration entrance', 'membership entrance') as $type) {
		pg_assert_same('SCREEN', _own_sign_in_run(7, array($main, array(2, 'x', $type, 1, 7, false)), $type), $type);
	}
	pg_assert_same('/main%20sign%20in?send_to=%2Fclosed+page', _own_sign_in_run(0, array($main, array(2, 'x', 'login', 1, 7, false))), 'a page with no design of its own, as before');
	pg_assert_same('/main%20sign%20in?send_to=%2Fclosed+page', _own_sign_in_run(7, array($main, array(2, 'x', 'login', 1, 6, false))), 'a classic page of another design');
	pg_assert_same('SCREEN', _own_sign_in_run(7, array()), 'no sign-in page at all');
}
