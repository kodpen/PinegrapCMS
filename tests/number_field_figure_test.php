<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the figure filter (includes/fn/widgets_fill.php): a text bound to
 * a record's Number field written with the marks of the page's language, its
 * decimals as stored; without the choice, in an attribute and in anything
 * that is no plain number the stored value stays.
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
require_once(__DIR__ . '/helpers/php_run.php');

// What a record prints for $value under a text binding with $format.
function _number_figure_print($value, $format = 'figure')
{
	$props = _apply_bindings(array('text' => 'Mileage', '_bindings' => array('text' => 'mileage'), '_bindFormats' => array('text' => $format)));

	return pg_sw_apply_tokens($props['text'], array(), array('mileage' => array('data' => $value, 'type' => 'text box')));
}

function test_number_figure_as_stored_without_the_choice()
{
	foreach (array('125000', '12500.50', '-1500', '2026') as $value) {
		pg_assert_same($value, _number_figure_print($value, ''), $value);
	}
}

function test_number_figure_in_each_language()
{
	$cases = array(
		'en' => array('125000' => '125,000', '12500.50' => '12,500.50', '-1234567.125' => '-1,234,567.125'),
		'de' => array('125000' => '125.000', '12500.50' => '12.500,50', '-1234567.125' => '-1.234.567,125'),
	);
	foreach ($cases as $language => $values) {
		foreach ($values as $value => $shown) {
			pg_assert_same($shown, pg_tr_hold_language($language, function () use ($value) {
				return _number_figure_print((string) $value);
			}), $language . ' ' . $value);
		}
	}

	// A space between the thousands: whatever the one list of the languages'
	// figures says, never a plain space.
	foreach (array('fr', 'pl', 'sv') as $language) {
		list($marks, $shown) = pg_tr_hold_language($language, function () {
			return array(pg_number_separators(), _number_figure_print('12500.50'));
		});
		pg_assert_same('12' . h($marks['thousands']) . '500' . h($marks['decimal']) . '50', $shown, $language);
		pg_assert_true(strpos($shown, ' ') === false, $language . ': the figure does not wrap');
		pg_assert_true($marks !== array('decimal' => '.', 'thousands' => ','), $language . ': marks of its own');
	}
}

// The marks a site sets for its own language (Settings > Languages and
// Translation): the Swiss apostrophe, typeset and typed, and a narrow space.
function test_number_figure_with_a_sites_own_marks()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function pg_number_separators() { return array('decimal' => '.', 'thousands' => $GLOBALS['mark']); }
function pg_tr_language() { return 'de-CH'; }
function h($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
require $pg_dir . '/includes/fn/widgets_fill.php';
$out = array();
foreach (array("\u{2019}", "'", "\u{202F}", '') as $mark) {
	$GLOBALS['mark'] = $mark;
	$out[] = pg_sw_fill_value('-1234567.50', 'figure');
}
echo json_encode($out);
PHP
	);
	if ($run === null) {
		return;
	}
	pg_assert_same(array("-1\u{2019}234\u{2019}567.50", '-1&#039;234&#039;567.50', "-1\u{202F}234\u{202F}567.50", '-1234567.50'), $run);
}

function test_number_figure_keeps_the_stored_digits()
{
	pg_tr_hold_language('en', function () {
		pg_assert_same('999', _number_figure_print('999'), 'no group');
		pg_assert_same('0', _number_figure_print('0'));
		pg_assert_same('0.10', _number_figure_print('0.10'), 'decimals as stored');
		pg_assert_same('1,000.0000001', _number_figure_print('1000.0000001'), 'none rounded');
		pg_assert_same('123,456,789,012,345,678,901,234.5', _number_figure_print('123456789012345678901234.5'), 'longer than a float holds');
	});
}

function test_number_figure_leaves_what_is_no_number()
{
	pg_tr_hold_language('en', function () {
		pg_assert_same('', _number_figure_print(''), 'empty');
		foreach (array('abc', '12500 km', '1,234', '1e6', '0012500', '1000, 2000', '12.', '+1500') as $value) {
			pg_assert_same($value, _number_figure_print($value), $value);
		}
		pg_assert_same('&lt;b&gt;', _number_figure_print('<b>'), 'escaped once');
	});
}

// Only a text is written with the marks: an address or another attribute
// keeps the machine form, whatever the design's data says.
function test_number_figure_never_in_an_attribute()
{
	foreach (array('alt', 'value', 'src', 'href', 'poster') as $prop) {
		$props = _apply_bindings(array('_bindings' => array($prop => 'mileage'), '_bindFormats' => array($prop => 'figure')));
		pg_assert_same('^^mileage^^', $props[$prop], $prop);
	}
	$props = _apply_bindings(array('_bindings' => array('alt' => 'mileage'), '_bindFormats' => array('alt' => 'figure truncate:4')));
	pg_assert_same('^^mileage^^%%truncate:4%%', $props['alt'], 'the other filters stay');
}

// The fields a feed writes with the marks: those a text is bound to with
// the choice.
function test_number_figure_fields_of_a_tree()
{
	$node = function ($token, $format, $prop = 'text', $children = array()) {
		return array('type' => 'semantic', 'props' => array('_bindings' => array($prop => $token), '_bindFormats' => array($prop => $format)), 'children' => $children);
	};
	$tree = array('type' => 'root', 'children' => array(
		$node('Mileage', 'figure'),
		$node('year', '', 'text', array($node('price', 'figure nl2br'), $node('mileage', 'figure'))),
		$node('title', 'upper'),
		$node('opened', 'd.m.Y'),
		$node('weight', 'figure', 'alt'),
	));
	pg_assert_same(array('mileage', 'price'), pg_sw_fill_figure_tokens($tree));
	pg_assert_same(array(), pg_sw_fill_figure_tokens(null));
}

// The feed's title and description follow the binding; without it, and for
// every other reader of the text, the stored form stays. A field for office
// use only is in neither.
function test_number_figure_in_the_feed()
{
	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
function pg_number_separators() { return array('decimal' => ',', 'thousands' => '.'); }
function pg_schema_has($table, $column = null) { return true; }
$text = function ($token) {
	return array('type' => 'semantic', 'props' => array('_bindings' => array('text' => $token), '_bindFormats' => array('text' => 'figure')));
};
$tree = function ($kids) { return json_encode(array('type' => 'root', 'children' => $kids)); };
$GLOBALS['components'] = array(
	5  => array('id' => '5', 'tree_json' => $tree(array($text('mileage'), array('type' => 'shared_ref', 'props' => array('sharedId' => 9)), array('type' => 'shared_ref', 'props' => array('sharedId' => 10)))), 'system_region_config' => '{"regionType":"form_list_view"}'),
	9  => array('id' => '9', 'tree_json' => $tree(array($text('field_3'), array('type' => 'shared_ref', 'props' => array('sharedId' => 9)))), 'system_region_config' => ''),
	10 => array('id' => '10', 'tree_json' => $tree(array($text('year'))), 'system_region_config' => '{"regionType":"form_list_view"}'),
);
function db_items($sql) {
	if (strpos($sql, 'shared_components') !== false) {
		preg_match('/IN \(([0-9,]+)\)/', $sql, $m);
		return array_values(array_intersect_key($GLOBALS['components'], array_flip(explode(',', $m[1]))));
	}
	return array(
		array('data' => '2026', 'type' => 'standard', 'rss_field' => 'title', 'field_name' => 'year', 'field_id' => '1'),
		array('data' => '125000', 'type' => 'standard', 'rss_field' => 'title', 'field_name' => 'Mileage', 'field_id' => '2'),
		array('data' => '12500.50', 'type' => 'standard', 'rss_field' => 'description', 'field_name' => '', 'field_id' => '3'),
		array('data' => '99000', 'type' => 'standard', 'rss_field' => 'title', 'office_use_only' => '1', 'field_name' => 'mileage', 'field_id' => '4'),
	);
}
require $pg_dir . '/includes/fn/widgets_fill.php';
require $pg_dir . '/includes/fn/form_list_filters.php';
foreach (array('_vt_collect_shared_ids' => 'designer.php', 'pg_sw_submitted_form_rss_text' => 'widgets.php', 'pg_sw_rss_text_of_rows' => 'widgets.php') as $name => $file) {
	$source = str_replace("\r\n", "\n", file_get_contents($pg_dir . '/includes/fn/' . $file));
	$from = strpos($source, "\nfunction " . $name . '(');
	eval(substr($source, $from, strpos($source, "\n}\n", $from) + 2 - $from));
}
$tokens = pg_sw_feed_figure_tokens(5);
echo json_encode(array('tokens' => $tokens, 'stored' => pg_sw_submitted_form_rss_text(1), 'feed' => pg_sw_submitted_form_rss_text(1, $tokens)));
PHP
	);
	if ($run === null) {
		return;
	}
	pg_assert_same(array('mileage', 'field_3'), isset($run['tokens']) ? $run['tokens'] : $run, 'the widget and a component in it; another widget keeps its own');
	pg_assert_same(array('title' => '2026 125000', 'description' => '12500.50'), $run['stored'], 'as stored');
	pg_assert_same(array('title' => '2026 125.000', 'description' => '12.500,50'), $run['feed'], 'the bound fields alone');

	$widgets = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains('pg_sw_submitted_form_rss_text($form_id, $figures)', $widgets, 'the designed feed reads the choice');
}

// The designer's preview is a page of the site, and its canvas writes
// figures as the pages do, whatever the panel's language.
function test_number_figure_designer_draws_in_the_pages_language()
{
	$designer = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$from = strpos($designer, 'function pg_designer_preview_widgets(');
	pg_assert_contains('new PgPageDrawing()', substr($designer, $from, 1500));
	pg_assert_contains("pg_site_lang('pg_money_format_json')", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/designer_screen.php'));
}

// The canvas writes a figure as the page does.
function test_number_figure_canvas_twin()
{
	if (!function_exists('exec')) return;
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;

	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($js, "\n    function _sdFigure(");
	pg_assert_true($from !== false, '_sdFigure() is found');
	$twin = substr($js, $from, strpos($js, "\n    }\n", $from) + 6 - $from);
	$values = array('125000', '12500.50', '-1234567.125', '999', '0.10', '0', '', 'abc', '0012500', '1000, 2000', '1e6', '12.', '123456789012345678901234.5');
	foreach (array('en', 'de', 'fr', 'sv') as $language) {
		list($marks, $php) = pg_tr_hold_language($language, function () use ($values) {
			return array(pg_number_separators(), array_map('pg_sw_fill_figure', $values));
		});
		$file = tempnam(sys_get_temp_dir(), 'pgfig');
		file_put_contents($file, 'var software_money_format = ' . json_encode($marks) . ";\n" . $twin . "\nconsole.log(JSON.stringify(" . json_encode($values) . ".map(_sdFigure)));\n");
		$out = array();
		exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
		unlink($file);
		pg_assert_same($php, json_decode(implode("\n", $out), true), $language);
	}
}

// Every path that draws a bound text on the canvas (a semantic element, a
// button's label, a table cell, the rest) takes the figure from one place;
// only a condition reads the value before its format.
function test_number_figure_canvas_paths()
{
	$js = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	preg_match_all("/_displayValueForBinding\\('text', [^;]+;/", $js, $calls);

	pg_assert_same(array(
		"_displayValueForBinding('text', node.props._bindings.text, node);",
		"_displayValueForBinding('text', token, node);",
	), $calls[0], 'a bound text goes through _sdBoundText()');
	pg_assert_same(5, substr_count($js, '_sdBoundText(node)'), 'the function and its four callers');
}
