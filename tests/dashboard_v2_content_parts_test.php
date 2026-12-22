<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Needs optimizing part of File management
 * (includes/dashboard/v2/cards/files.php, the list it shares with dashboard
 * widget 18) and the Top pages part of Google Analytics (cards/ga.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ga.php');

if (!defined('PG_DASHBOARD_WIDGETS')) {
	define('PG_DASHBOARD_WIDGETS', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_18.php');

function dashboard_v2_content_parts_file($id, $name, $type, $size, $optimized = '0')
{
	return array('id' => (string) $id, 'name' => $name, 'type' => $type, 'size' => (string) $size, 'optimized' => $optimized);
}

// Both parts are in the registry and start off.
function test_dashboard_v2_content_parts_in_the_registry()
{
	$parts = pg_dashboard_v2_card_parts();

	pg_assert_same(0, $parts['files']['optimize']['default'] ?? null, 'Needs optimizing starts off');
	pg_assert_same(lang('Needs optimizing'), $parts['files']['optimize']['label'] ?? null);
	pg_assert_same(0, $parts['ga']['pages']['default'] ?? null, 'Top pages starts off');
	pg_assert_same(lang('Top pages'), $parts['ga']['pages']['label'] ?? null);
	pg_assert_same(array('optimize' => false), pg_dashboard_v2_parts_on('files', null));
	pg_assert_same(array('pages' => true), pg_dashboard_v2_parts_on('ga', array('pages' => 1)));
}

// The condition widget 18 and the part share: never optimized and of a type
// the optimizer takes, or an image over the ceiling whatever its flag.
function test_dashboard_files_optimize_condition()
{
	$sql = pg_dashboard_files_optimize_condition(array('jpg', 'PNG', "x'y"), 3145728);

	pg_assert_contains("IN ('jpg','png','xy')) AND (files.optimized = '0')", $sql, 'types lower-cased, nothing but letters and digits');
	pg_assert_contains("'tif'", $sql, 'a heavy .tif still counts as too heavy');
	pg_assert_contains('files.size > 3145728', $sql);
	pg_assert_same(3 * 1024 * 1024, pg_dashboard_files_large_image_bytes());
}

// The one-click link only where widget 18 draws it.
function test_dashboard_files_can_optimize()
{
	pg_assert_true(pg_dashboard_files_can_optimize(dashboard_v2_content_parts_file(1, 'a.JPG', 'JPG', 10), true));
	pg_assert_true(!pg_dashboard_files_can_optimize(dashboard_v2_content_parts_file(1, 'a.jpg', 'jpg', 10, '1'), true), 'already optimized');
	pg_assert_true(!pg_dashboard_files_can_optimize(dashboard_v2_content_parts_file(1, 'a.tif', 'tif', 10), true), 'a type optimize.php refuses');
	pg_assert_true(!pg_dashboard_files_can_optimize(dashboard_v2_content_parts_file(1, 'a.jpg', 'jpg', 10), false), 'no optimizer on the server');
}

// Five rows at most from fixed rows, the link with the token, the warning
// tone above the ceiling, and "N more" to the images list.
function test_dashboard_v2_files_optimize_rows()
{
	$items = array(
		dashboard_v2_content_parts_file(7, 'hero.jpg', 'jpg', 9 * 1024 * 1024, '1'),
		dashboard_v2_content_parts_file(3, 'team.png', 'png', 2048),
		dashboard_v2_content_parts_file(4, 'scan.tif', 'tif', 5 * 1024 * 1024),
		dashboard_v2_content_parts_file(5, 'a.jpg', 'jpg', 100),
		dashboard_v2_content_parts_file(6, 'b.jpg', 'jpg', 100),
		dashboard_v2_content_parts_file(8, 'c.jpg', 'jpg', 100),
	);
	$part = pg_dashboard_v2_files_optimize($items, 12, true, 'ab c');

	pg_assert_same(lang('Needs optimizing'), $part['title']);
	pg_assert_same(5, count($part['rows']), 'five at most');
	pg_assert_same(array('hero.jpg', 'team.png', 'scan.tif', 'a.jpg', 'b.jpg'), array_column($part['rows'], 'text'), 'in the order read, largest first');
	pg_assert_same('JPG', $part['rows'][0]['type']);
	pg_assert_same(convert_bytes_to_string(9 * 1024 * 1024, 'auto'), $part['rows'][0]['note']);
	pg_assert_same('warn', $part['rows'][0]['tone'], 'over the ceiling');
	pg_assert_same('', $part['rows'][1]['tone']);
	pg_assert_same('view_folders.php?file=3&window=1', $part['rows'][1]['url']);
	pg_assert_same('', $part['rows'][0]['optimize'], 'already optimized: too heavy, but nothing to run');
	pg_assert_same('optimize.php?id=3&token=ab%20c&send_to=welcome', $part['rows'][1]['optimize']);
	pg_assert_same('', $part['rows'][2]['optimize'], 'a .tif gets no link');
	pg_assert_same(lang(array('string' => '{var:1} more', 'vars' => '7')), $part['more']);
	pg_assert_same('view_folders.php?view=images', $part['more_url']);
	pg_assert_same('', $part['none']);
	pg_assert_same(lang('Optimize this image'), $part['optimize_label']);
}

// The whole list shown: no "more"; nothing to optimize: the good line.
function test_dashboard_v2_files_optimize_empty_states()
{
	$part = pg_dashboard_v2_files_optimize(array(dashboard_v2_content_parts_file(3, 'team.png', 'png', 2048)), 1, false, 't');
	pg_assert_same('', $part['more'] . $part['more_url'], 'the whole list is shown');
	pg_assert_same('', $part['rows'][0]['optimize'], 'no optimizer: no link');

	$none = pg_dashboard_v2_files_optimize(array(), 0, true, 't');
	pg_assert_same(array(), $none['rows']);
	pg_assert_same(lang('Every image is optimized.'), $none['none']);
	pg_assert_same('', $none['more']);
}

// Top pages: the first five of the kept report with their views.
function test_dashboard_v2_ga_pages_rows()
{
	$pages = array();
	foreach (array('/', '/about', '/blog', '/shop', '/contact', '/faq') as $i => $path) {
		$pages[] = array('name' => $path, 'value' => 1200 - $i * 100);
	}
	$part = pg_dashboard_v2_ga_pages($pages);

	pg_assert_same(lang('Top pages'), $part['title']);
	pg_assert_same(lang('Views'), $part['aside']);
	pg_assert_same(array('/', '/about', '/blog', '/shop', '/contact'), array_column($part['rows'], 'text'), 'the first five');
	pg_assert_same(pg_format_number(1200, 0), $part['rows'][0]['value']);
	pg_assert_same('', $part['none']);
}

function test_dashboard_v2_ga_pages_empty()
{
	$part = pg_dashboard_v2_ga_pages(array());

	pg_assert_same(array(), $part['rows']);
	pg_assert_same(lang('Nothing counted in these 28 days.'), $part['none']);
}

// A part off reads nothing, and Top pages asks Google for nothing new.
function test_dashboard_v2_content_parts_read_only_when_on()
{
	$files = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/files.php');
	$ga = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ga.php');
	$widget = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_18.php');

	pg_assert_contains("if (!empty(\$parts['optimize']) && (\$data['empty'] === ''))", $files);
	pg_assert_contains("if (!empty(\$parts['pages']))", $ga);
	pg_assert_true((strpos($ga, 'pg_ga_refresh') === false) && (strpos($ga, 'pg_ga_call') === false), 'no request to Google');
	pg_assert_contains('pg_dashboard_files_needs_optimizing($user, $fm_optimize_limit)', $widget, 'widget 18 reads the shared list');
	pg_assert_contains('pg_dashboard_files_can_optimize($fm_item, $fm_optimizer_available)', $widget);
}

// A folder keeps folder_archived = '0' when it goes to the Recycle Bin, so
// the archived test alone still listed its files on the File management card
// and offered Optimize and Resize on them.
function test_dashboard_files_leave_out_the_recycle_bin()
{
	$source = pg_test_function_source('pg_dashboard_files_where');

	$bin = strpos($source, "pg_designer_not_binned_sql('files.folder')");
	pg_assert_true($bin !== false, 'the bin and the folders inside it are left out');
	pg_assert_true($bin < strpos($source, 'if ($user[\'role\'] == 3)'), 'for every role');
}
