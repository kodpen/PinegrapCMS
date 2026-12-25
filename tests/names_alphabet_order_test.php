<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for names with ç, ş, İ, ö, ü put in order: the workload's conflict
 * list, the Timeline's private channels, where a page or a file is used, the
 * stock plan's suppliers, a form list view's browse and dynamic field values,
 * the designer's people, pages and Canva files and the Workspace's scripts.
 * Also the first letters of a person in Suggested Changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function names_order_test_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

// The names of filters after pg_geo_sort_filter_values(), whose keys are the
// names in lower case as get_form_list_view() makes them.
function names_order_test_filters(array $values, $type = 'text box', $descending = false)
{
	$filters = array();

	foreach ($values as $value) {
		$filters[mb_strtolower($value)] = array('name' => $value);
	}

	return array_column(pg_geo_sort_filter_values($filters, $values, $type, $descending), 'name');
}

// What $code leaves in `out`, with the script loaded on a page whose <html>
// carries $lang (null: no document at all). Null where Node does not run.
function names_order_test_node($file, $lang, $code)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return null;
	}

	$script = "var window = {}, out = null;\n"
		. (($lang === null) ? '' : 'var document = { documentElement: { lang: ' . json_encode($lang) . " } };\n")
		. names_order_test_source($file) . "\n" . $code . "\nconsole.log(JSON.stringify(out));";
	$tmp = tempnam(sys_get_temp_dir(), 'pgnames');
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, $file . ' ' . json_encode($lang) . ': ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_names_order_compare_reads_numbers_when_asked()
{
	pg_assert_true(pg_geo_label_compare('Depo 2', 'Depo 10', true) < 0, 'the number inside a name');
	pg_assert_true(pg_geo_label_compare('Depo 2', 'Depo 10') > 0, 'digit by digit unless asked');
	pg_assert_true(pg_geo_label_compare('depo 2', 'Depo 10', true) < 0, 'any case');

	if (class_exists('Collator')) {
		pg_assert_true(pg_geo_label_compare('Çınar', 'Zeynep', true) < 0, 'Çınar before Zeynep');
	}
}

function test_names_order_filter_texts()
{
	if (!class_exists('Collator')) {
		return;
	}

	pg_assert_same(array('Bardak', 'Çanta', 'İğne', 'Şapka', 'Zarf'), names_order_test_filters(array('Zarf', 'Şapka', 'Çanta', 'İğne', 'Bardak')));
	pg_assert_same(array('Zarf', 'Şapka', 'İğne', 'Çanta', 'Bardak'), names_order_test_filters(array('Çanta', 'Zarf', 'Bardak', 'İğne', 'Şapka'), 'text box', true));
	pg_assert_same(array('äpfel', 'Birnen', 'école', 'Zitrone'), names_order_test_filters(array('Zitrone', 'école', 'Birnen', 'äpfel')));
}

function test_names_order_filter_numbers_and_dates()
{
	pg_assert_same(array('9', '10', '100'), names_order_test_filters(array('100', '9', '10')), 'by size');
	pg_assert_same(array('100', '10', '9'), names_order_test_filters(array('9', '100', '10'), 'text box', true), 'by size, descending');
	pg_assert_same(array('9', '10', '1a', 'b'), names_order_test_filters(array('b', '1a', '10', '9')), 'numbers before texts');

	// The filter shows the date as the visitor reads it, the order is the stored one's.
	$filters = array('may 2020' => array('name' => 'May 2020'), 'april 2021' => array('name' => 'April 2021'), 'june 2019' => array('name' => 'June 2019'));
	$sorted = pg_geo_sort_filter_values($filters, array('2020-05-23', '2021-04-02', '2019-06-01'), 'date', false);
	pg_assert_same(array('june 2019', 'may 2020', 'april 2021'), array_keys($sorted));
}

function test_names_order_filter_keys_stay()
{
	$filters = array('3' => array('name' => '3'), '1' => array('name' => '1'), '2' => array('name' => '2'));
	$sorted = pg_geo_sort_filter_values($filters, array('3', '1', '2'), 'pick list', false);
	pg_assert_same(array(1, 2, 3), array_keys($sorted), 'a whole number stays the key of its own value');

	$same = pg_geo_sort_filter_values(array('b' => 1, 'a' => 2), array('x', 'x'), 'text box', true);
	pg_assert_same(array('b', 'a'), array_keys($same), 'equal values keep their order');
	pg_assert_same(array(), pg_geo_sort_filter_values(array(), array(), 'text box', false));
}

function test_names_order_conflicts_by_day_then_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');

	$rows = array(
		array('date' => '2026-12-22', 'name' => 'Zeynep'),
		array('date' => '2026-12-22', 'name' => 'Çınar'),
		array('date' => '2026-12-21', 'name' => 'Zeynep'),
		array('date' => '2026-12-22', 'name' => 'Ali'),
	);
	usort($rows, 'ws_conflict_order');
	pg_assert_same('2026-12-21', $rows[0]['date'], 'the earlier day first');

	if (class_exists('Collator')) {
		pg_assert_same(array('Zeynep', 'Ali', 'Çınar', 'Zeynep'), array_column($rows, 'name'));
	}
}

// The lists drawn from the database hand their rows to the shared helpers.
function test_names_order_lists_use_the_language()
{
	$calls = array(
		'includes/workspace/schedule.php' => "usort(\$out, 'ws_conflict_order')",
		'includes/workspace/timeline.php' => "pg_geo_sort_by_label(\$out, 'name')",
		'includes/explorer/handle_page_usage.php' => "pg_geo_sort_by_label(\$usage_setting_rows, 'page_name')",
		'includes/explorer/handle_file_usage.php' => "pg_geo_sort_by_label(\$usage_gallery_by_id, 'page_name')",
		'erp_stock_plan.php' => 'return pg_geo_label_compare($a, $b, true);',
		'content_changes.php' => 'pg_initials_upper(mb_substr($editor, 0, 2))',
	);

	foreach ($calls as $file => $call) {
		$source = names_order_test_source($file);
		pg_assert_true(strpos($source, $call) !== false, $file);
		pg_assert_same(0, preg_match('/strcmp\([^;?]*name\'\]/', $source), $file . ': no name in byte order');
	}

	$source = names_order_test_source('get_form_list_view.php');
	pg_assert_same(2, substr_count($source, 'pg_geo_sort_filter_values('), 'browse and dynamic fields');
	pg_assert_same(false, strpos($source, 'array_multisort('), 'no byte order');
}

function test_names_order_designer_activity()
{
	$code = '
var A = window.PgDesignerActivity;
var people = [["Zeynep", 1], ["Şule", 2], ["Çınar", 3], ["Işık", 4], ["İrem", 5], ["Ivy", 6]].map(function (p) { return { user_id: p[1], who: p[0] }; });
var pages = ["Zarf", "Çanta", "Bardak"].map(function (n, i) { return { page_id: i + 1, page_name: n }; });
out = [A.people(people, 0, []).map(function (p) { return p.name; }), A.pages(pages, 1, "").map(function (p) { return p.name; })];';

	$tr = names_order_test_node('assets/js/pg_designer_activity.js', 'tr', $code);

	if ($tr === null) {
		return;
	}

	pg_assert_same(array('Çınar', 'Işık', 'Ivy', 'İrem', 'Şule', 'Zeynep'), $tr[0], 'ı before i in Turkish');
	pg_assert_same(array('Zarf', 'Bardak', 'Çanta'), $tr[1], 'the open page first, then the alphabet');

	foreach (array(null, '', 'tr_TR', '???') as $lang) {
		$out = names_order_test_node('assets/js/pg_designer_activity.js', $lang, $code);
		pg_assert_same(6, count((array) $out[0]), 'a missing or odd language does not throw');
	}
}

function test_names_order_canva_files()
{
	$code = '
out = window.sdStartParts.canva.inPageOrder(["Şube 10.png", "Şube 2.png", "Zarf.png", "İç.png", "Işık.png", "Ivır.png", "Çatı.png"].map(function (n) { return { name: n }; })).map(function (f) { return f.name; });';

	$tr = names_order_test_node('assets/js/designer_canva.js', 'tr', $code);

	if ($tr === null) {
		return;
	}

	pg_assert_same(array('Çatı.png', 'Işık.png', 'Ivır.png', 'İç.png', 'Şube 2.png', 'Şube 10.png', 'Zarf.png'), $tr);

	foreach (array(null, '', 'tr_TR', '???') as $lang) {
		$out = names_order_test_node('assets/js/designer_canva.js', $lang, $code);
		pg_assert_same(7, count((array) $out), 'a missing or odd language does not throw');
	}
}

// The two name helpers of the Workspace's scripts, taken from the source and
// run on a page of $lang.
function names_order_test_workspace($file, $lang)
{
	$source = names_order_test_source($file);
	$code = '';

	foreach (array('pageLanguage', 'byName', 'upperLetters') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\([^)]*\) \{\n.*?\n    \}\n/s', $source, $match), $file . ': ' . $name . '()');
		$code .= $match[0];
	}

	$tmp = tempnam(sys_get_temp_dir(), 'pgnames');
	file_put_contents($tmp, 'var document = { documentElement: { lang: ' . json_encode($lang) . " } };\n" . $code
		. "\n" . 'console.log(JSON.stringify([["Zeynep", "Şule", "İrem", "Çınar", "Işık"].sort(byName), upperLetters("i")]));');
	$out = array();
	$status = 1;
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);
	pg_assert_same(0, $status, $file . ' ' . $lang . ': ' . implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

function test_names_order_workspace_scripts()
{
	foreach (array('assets/js/workspace.js', 'assets/js/workspace_side.js') as $file) {
		$source = names_order_test_source($file);

		pg_assert_contains('(a.sort - b.sort) || byName(a.name, b.name)', $source, $file . ': the channels of a group');
		pg_assert_same(false, strpos($source, 'a.name.localeCompare(b.name)'), $file . ': no order without a language');
		pg_assert_same(false, strpos($source, 'toLocaleUpperCase()'), $file . ': no first letter without a language');
	}

	pg_assert_contains('.toLocaleUpperCase(document.documentElement.lang || undefined)', names_order_test_source('assets/js/workspace_guest.js'), 'the shared page');

	if (names_order_test_node('assets/js/designer_canva.js', 'tr', 'out = 1;') === null) {
		return;
	}

	foreach (array('assets/js/workspace.js', 'assets/js/workspace_side.js') as $file) {
		pg_assert_same(array(array('Çınar', 'Işık', 'İrem', 'Şule', 'Zeynep'), 'İ'), names_order_test_workspace($file, 'tr'), $file);
		pg_assert_same('I', names_order_test_workspace($file, 'en')[1], $file);

		foreach (array('', 'tr_TR') as $lang) {
			pg_assert_same(5, count(names_order_test_workspace($file, $lang)[0]), $file . ': a missing or odd language does not throw');
		}
	}
}
