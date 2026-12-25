<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cash part of the counter sale screen (assets/js/add_order.js):
 * the quick amounts offered under Received and the arrow keys of a line's
 * quantity box, run in Node.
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

// One function of add_order.js, cut out of the file.
function add_order_cash_test_function($name)
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	$from = strpos($source, '    function ' . $name . '(');
	pg_assert_true($from !== false, $name . '() is in add_order.js');
	$to = strpos($source, "\n    }\n", $from);
	pg_assert_true($to !== false, $name . '() has an end');

	return substr($source, $from, $to - $from + 6);
}

// Runs a JavaScript expression over the cut functions; null without Node.
function add_order_cash_test_run($functions, $expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return null;
	}
	// The page's script before this one counts the letters typed.
	$script = 'global.window = global; window.addEventListener = function () {};' . "\n"
		. file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/pg_typing.js') . "\n";
	foreach ($functions as $name) {
		$script .= add_order_cash_test_function($name) . "\n";
	}
	$script .= 'console.log(JSON.stringify(' . $expr . '));';
	$file = tempnam(sys_get_temp_dir(), 'pgcash');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// The chips offer the notes a buyer hands over: the next round amounts
// above the total. A total with kurus (99.50) got no 100 chip, since 100
// was compared with the total rounded up to 100 instead of with 99.50.
function test_add_order_cash_quick_amounts()
{
	$chips = add_order_cash_test_run(array('quickAmounts'), '[quickAmounts(9950), quickAmounts(10000), quickAmounts(4999), quickAmounts(12345), quickAmounts(1)]');

	if ($chips === null) {
		return;
	}

	pg_assert_same(array(100, 500, 1000), $chips[0], '99.50: a 100 note covers it');
	pg_assert_same(array(500, 1000), $chips[1], '100.00: the Exact chip covers 100');
	pg_assert_same(array(50, 100, 500), $chips[2], '49.99');
	pg_assert_same(array(150, 200, 500), $chips[3], '123.45');
	pg_assert_same(array(50, 100, 500), $chips[4], '0.01');
}

// Arrow Up / Down in a line's quantity box step from the line's quantity
// when the box holds no whole number: an emptied box read as 0, so Arrow
// Down sent 0 and removed the line without a word, and Arrow Up set it to 1.
function test_add_order_cash_quantity_arrow_step()
{
	$steps = add_order_cash_test_run(array('qtyStep'),
		'[qtyStep({value: "", defaultValue: "4"}, -1), qtyStep({value: "abc", defaultValue: "4"}, 1), qtyStep({value: " 7 ", defaultValue: "4"}, 1), qtyStep({value: "1", defaultValue: "4"}, -1), qtyStep({value: "0", defaultValue: "4"}, -1)]');

	if ($steps === null) {
		return;
	}

	pg_assert_same(array(3, 5, 8, 0, 0), $steps);
}
