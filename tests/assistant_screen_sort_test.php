<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sort and the rows shown that a list screen's line carries
 * into a talk's `screen` block (includes/workspace/assistant_talk_screen.php
 * ws_talk_screen_order(), ws_talk_screen_order_line()), and for the parts
 * the panel's column adds to the line from the list on the screen
 * (assets/js/pg_assistant_panel.js pgAssistantListParts(), run in Node).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

// Runs the script after the column's script in Node and answers what it
// printed as JSON; null when Node cannot run.
function assistant_screen_sort_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgas');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\nvar document = {readyState: 'complete', getElementById: function () { return null; }, querySelector: function () { return null; }, querySelectorAll: function () { return []; }};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_panel.js') . "\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// The sort and the rows shown are read off the line; the filters keep the rest.
function test_assistant_screen_sort_parts()
{
	$dot = " \u{00B7} ";
	$body = 'What are the first 8? (Products' . $dot . 'Products shown: Active' . $dot . "Sort: Product Name \u{2191}, Price \u{2193}" . $dot . "Rows shown: 1\u{2013}50 / 312)";

	pg_assert_same('Products shown: Active', ws_talk_screen_filters($body), 'the filters without the sort and the rows');
	pg_assert_same(array('sort' => 'Product Name ascending, Price descending', 'rows' => "1\u{2013}50 of 312, in this order"), ws_talk_screen_order($body));

	// Labels are the person's language: the values' shape names the part.
	$turkish = 'İlk 8? (Ürünler' . $dot . "Sıralama: Ürün Adı \u{2193}" . $dot . "Gösterilen satırlar: 1\u{2013}8 / 8)";

	pg_assert_same('', ws_talk_screen_filters($turkish), 'no filter left');
	pg_assert_same(array('sort' => "Ürün Adı descending", 'rows' => "1\u{2013}8 of 8, in this order"), ws_talk_screen_order($turkish));

	// A line from before: neither is told.
	pg_assert_same(array('sort' => '', 'rows' => ''), ws_talk_screen_order('Late? (Orders' . $dot . 'Status: Unpaid)'));
	pg_assert_same(array('sort' => '', 'rows' => ''), ws_talk_screen_order("Mine (Sort: Name \u{2191})"), 'a line needs the screen\'s name first');
	pg_assert_same(array('sort' => '', 'rows' => ''), ws_talk_screen_order('Hi'));
	pg_assert_same('Note: x', ws_talk_screen_filters('a (Orders' . $dot . 'Note: x)'), 'a filter value is kept as it is');
}

// The block carries both, and the line after it says how to read them.
function test_assistant_screen_sort_block()
{
	$text = ws_talk_screen_text(array('screen' => 'Products', 'reads' => 'product records', 'filters' => '', 'sort' => 'Product Name ascending', 'rows' => "1\u{2013}50 of 312, in this order"));

	pg_assert_same("Screen: Products\nShows: product records\nSort: Product Name ascending\nRows shown: 1\u{2013}50 of 312, in this order", $text);

	$line = ws_talk_screen_order_line(array('sort' => 'Product Name ascending'), true);

	pg_assert_contains('Sort line', $line);
	pg_assert_contains('say which order', $line);
	pg_assert_contains('GET /products', $line, 'Claude is told its list reads cannot pick the order');
	pg_assert_contains('search_records', ws_talk_screen_order_line(array('sort' => 'Product Name ascending'), false));
	pg_assert_same('', ws_talk_screen_order_line(array('sort' => ''), true), 'no sort, no line');
	pg_assert_same('', ws_talk_screen_order_line(null, true));
}

// The column's parts, from the list on the screen.
function test_assistant_screen_sort_js_parts()
{
	$result = assistant_screen_sort_test_node(<<<'JS'
var P = window.pgAssistantListParts;
var words = {sort: 'Sort', rows: 'Rows shown'};
console.log(JSON.stringify({
    two: P([{sort: 'name', order: 'asc'}, {sort: 'price', order: 'desc'}], {name: 'Product Name', price: 'Price'}, 50, 312, words),
    unknown: P([{sort: 'gone', order: 'asc'}], {}, 0, 0, words),
    many: P([{sort: 'a', order: 'asc'}, {sort: 'b', order: 'asc'}, {sort: 'c', order: 'asc'}, {sort: 'd', order: 'asc'}], {a: 'A', b: 'B', c: 'C', d: 'D'}, 3, 3, words),
    cleaned: P([{sort: 'n', order: 'desc'}], {n: ' Name, (first) \u00B7 x '}, 8, 8, words)
}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array("Sort: Product Name \u{2191}, Price \u{2193}", "Rows shown: 1\u{2013}50 / 312"), $result['two']);
	pg_assert_same(array(), $result['unknown'], 'nothing it cannot name');
	pg_assert_same(array("Sort: A \u{2191}, B \u{2191}, C \u{2191}", "Rows shown: 1\u{2013}3 / 3"), $result['many'], 'three levels at most');
	pg_assert_same(array("Sort: Name first x \u{2193}", "Rows shown: 1\u{2013}8 / 8"), $result['cleaned'], 'no comma, bracket or dot of a heading breaks the line');
}
