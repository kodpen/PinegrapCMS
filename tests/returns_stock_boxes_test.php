<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "Fit for sale" boxes of a return (returns_stock.php,
 * returns_stock_form.php): a figure is read with the site's separators or
 * refused, the box keeps and marks what was typed, the form's script reads
 * as the server does, and the API takes no figure it would have to guess.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_locations_closed.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');

// Line 50 is a mug (3000 came back), line 51 a set of two cups (1500 sets).
function returns_stock_boxes_test_lines()
{
	$product = function ($id, $name, $more = array()) {
		return $more + array('id' => $id, 'name' => 'SKU' . $id, 'short_description' => $name, 'inventory' => '1', 'bundle' => '0', 'recycled' => '0');
	};

	return pg_return_stock_lines_of(
		array(
			array('order_item_id' => 50, 'quantity' => 3000, 'name' => 'Mug'),
			array('order_item_id' => 51, 'quantity' => 1500, 'name' => 'Tea set'),
		),
		array(50 => array('product_id' => 70, 'stock_returned' => null), 51 => array('product_id' => 71, 'stock_returned' => null)),
		array(51 => array(array('product_id' => 72, 'quantity' => 2, 'stock_returned' => null))),
		array(70 => $product(70, 'Mug'), 71 => $product(71, 'Tea set', array('bundle' => '1', 'inventory' => '0')), 72 => $product(72, 'Cup')),
		array(), 0, true);
}

function returns_stock_boxes_test_sites()
{
	return array(
		'1.250,00' => array('decimal' => ',', 'thousands' => '.'),
		'1,250.00' => array('decimal' => '.', 'thousands' => ','),
		'1 250,00' => array('decimal' => ',', 'thousands' => "\u{00A0}"),
		'1250,00'  => array('decimal' => ',', 'thousands' => ''),
	);
}

// What each site reads: a number, '' for an empty box, false when refused.
function returns_stock_boxes_test_figures()
{
	return array(
		'1.250,00' => array('' => '', ' 2 ' => '2', '0' => '0', '1.250' => '1250', '1.000' => '1000', '1,250' => false, '1 250' => false, '1,5' => false, '1.5' => false, '1.0' => false, '-1' => false, 'two' => false, '1.25' => false),
		'1,250.00' => array('' => '', '1,250' => '1250', '1.250' => false, '1.000' => false, '1.0' => false, '1,5' => false, '1.5' => false, '2.' => false),
		'1 250,00' => array('' => '', '1 250' => '1250', "1\u{00A0}250" => '1250', '1.250' => false, '1.000' => false, '1,5' => false, '1 5' => false),
		'1250,00'  => array('' => '', '1250' => '1250', '1.250' => false, '1,250' => false, '1.000' => false),
	);
}

function test_returns_stock_boxes_are_read_as_typed()
{
	$lines = returns_stock_boxes_test_lines();

	foreach (returns_stock_boxes_test_sites() as $site => $separators) {
		foreach (returns_stock_boxes_test_figures()[$site] as $typed => $read) {
			$typed = (string) $typed;
			$said = pg_return_stock_posted($lines, array('unfit_reason_50' => '', 'fit_50' => $typed, 'unfit_reason_51' => '', 'part_51_72' => $typed), $separators);
			pg_assert_same(array($read, $read), array($said[50]['fit_quantity'], $said[51]['parts'][72]), $site . ' reads "' . $typed . '"');

			foreach (array(50, 51) as $id) {
				$checked = pg_return_stock_check($lines, array($id => $said[$id]), array());
				pg_assert_same($read !== false, $checked['ok'], $site . ' takes "' . $typed . '"');
				pg_assert_same(($read === false) ? (($id === 50) ? 'Mug' : 'Cup') . ': the units fit for sale are a whole number from 0 to 3000.' : '', $checked['error']);
			}
		}
	}

	$said = pg_return_stock_posted($lines, array('unfit_reason_50' => '', 'fit_50' => array('2')));
	pg_assert_same(false, $said[50]['fit_quantity'], 'a list is no figure and no empty box');
}

// A box a counter sale's form leaves empty means all of them; one it cannot
// read must not.
function test_returns_stock_boxes_short_form_figure()
{
	$separators = returns_stock_boxes_test_sites()['1.250,00'];

	pg_assert_same(array('', '', false, false, '1250', '0'), array_map(function ($post) use ($separators) {
		return pg_return_stock_figure($post, 'fit_50', $separators);
	}, array(array(), array('fit_50' => ' '), array('fit_50' => '1,5'), array('fit_50' => array('1')), array('fit_50' => '1.250'), array('fit_50' => '00'))));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
	$short = substr($source, (int) strpos($source, 'function pg_return_stock_short('));
	$short = substr($short, 0, (int) strpos($short, "\n}\n"));
	pg_assert_contains('pg_return_stock_figure($post, \'fit_\' . $id)', $short);

	$lines = returns_stock_boxes_test_lines();
	$places = array('location' => 0, 'unfit_location' => 0, 'reason' => '');
	$asked = function ($boxes) use ($lines, $places) {
		return pg_return_stock_short_said(array(50 => $lines[50]), array(50 => $boxes), array(), true, $places)['asks_place'];
	};
	pg_assert_same(array(true, true, false, false), array($asked(''), $asked('2'), $asked('0'), $asked(false)), 'a figure it cannot read is named before a missing place');
}

function test_returns_stock_boxes_keep_and_mark_what_was_typed()
{
	$lines = returns_stock_boxes_test_lines();
	$box = function ($html, $name) {
		pg_assert_same(1, preg_match('/<input [^>]*name="' . $name . '"[^>]*>/', $html, $match), $name);

		return $match[0];
	};

	foreach (array('1,5' => true, 'two' => true, '3001' => true, '3000' => false, '0' => false, '' => false) as $typed => $marked) {
		$typed = (string) $typed;
		$value = function ($field, $default) use ($typed) {
			return preg_match('/^(?:fit|part)_\d/', $field) ? $typed : $default;
		};
		$html = pg_return_stock_fields_html($lines, array(), $value);
		$short = pg_return_stock_short_html(array(50 => $lines[50]), array(), $value);

		foreach (array($box($html, 'fit_50'), $box($html, 'part_51_72'), $box($short, 'fit_50')) as $input) {
			pg_assert_contains('type="text"', $input);
			pg_assert_contains('inputmode="numeric"', $input);
			pg_assert_contains('value="' . $typed . '"', $input);
			pg_assert_same($marked, strpos($input, 'is-invalid') !== false, '"' . $typed . '"');
			pg_assert_same($marked, strpos($input, 'aria-invalid="true"') !== false, '"' . $typed . '"');
		}

		pg_assert_false(strpos($html . $short, 'type="number"') !== false, 'no number box is left');
	}
}

// The script's own reader, run in Node against the server's answers.
function test_returns_stock_boxes_script_reads_as_the_server()
{
	$node = trim((string) @shell_exec((DIRECTORY_SEPARATOR === '\\') ? 'where node 2>NUL' : 'command -v node 2>/dev/null'));

	foreach (returns_stock_boxes_test_sites() as $site => $separators) {
		$script = pg_return_stock_script(1, $separators);
		pg_assert_same(1, preg_match('/var read = function \(text\) \{.*?\n {32}\};/s', $script, $match), 'the reader is found');

		if ($node === '') {
			continue;
		}

		$typed = array_map('strval', array_keys(returns_stock_boxes_test_figures()[$site]));
		$file = tempnam(sys_get_temp_dir(), 'pgfit');
		file_put_contents($file, $match[0] . 'console.log(JSON.stringify(' . json_encode($typed) . '.map(read)));');
		$answer = json_decode((string) shell_exec('node ' . escapeshellarg($file)), true);
		unlink($file);

		pg_assert_same(array_map(function ($read) {
			return ($read === false) ? null : (($read === '') ? '' : (int) $read);
		}, array_values(returns_stock_boxes_test_figures()[$site])), $answer, $site);
	}
}

function test_returns_stock_boxes_api_guesses_no_figure()
{
	foreach (array(2, 2.0, '2', '0') as $figure) {
		pg_assert_same((int) $figure, api_return_goods_read(array(array('order_item_id' => 50, 'fit_quantity' => $figure)))['said'][50]['fit_quantity']);
		pg_assert_same((int) $figure, api_return_goods_read(array(array('order_item_id' => 51, 'parts' => array(array('product_id' => 72, 'fit_quantity' => $figure)))))['said'][51]['parts'][72]);
	}

	foreach (array(1.5, '1.5', '1,5', '1.000', '1.250', '1,250', '', -1, true) as $figure) {
		pg_assert_false(api_return_goods_read(array(array('order_item_id' => 50, 'fit_quantity' => $figure)))['ok'], var_export($figure, true));
		pg_assert_false(api_return_goods_read(array(array('order_item_id' => 51, 'parts' => array(array('product_id' => 72, 'fit_quantity' => $figure)))))['ok'], 'a part: ' . var_export($figure, true));
	}
}
