<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Quantity for the next product" on the counter sale screen
 * (add_order.php, assets/js/add_order.js): the box hands over what was
 * typed, a comma included, so the reader refuses a fraction.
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

// Runs a JavaScript expression over functions cut out of add_order.js;
// null without Node.
function add_order_next_quantity_run($functions, $before, $expr)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	$script = $before;

	foreach ($functions as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		pg_assert_true($from !== false, $name . '() is in add_order.js');
		$script .= substr($source, $from, strpos($source, "\n    }\n", $from) - $from + 6) . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgqty');
	file_put_contents($file, $script . 'console.log(JSON.stringify(' . $expr . '));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));

	return json_decode(implode("\n", $out), true);
}

// A number box drops a typed comma before the page can read it: 0,385 came
// out as 0385 and added 385 pieces (#19486).
function test_add_order_next_quantity_is_a_text_box()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/add_order.php');

	pg_assert_same(1, preg_match('/<input [^>]*id="pg_sale_qty"[^>]*>/', $source, $match));
	pg_assert_contains('type="text"', $match[0]);
	pg_assert_contains('inputmode="numeric"', $match[0], 'a phone still opens the number keys');

	foreach (array('add_order.php', 'includes/local_sale.php', 'assets/js/add_order.js') as $file) {
		pg_assert_false(strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'type="number"'), $file . ' has no number box');
	}
}

function test_add_order_next_quantity_refuses_a_fraction()
{
	$read = add_order_next_quantity_run(array('qtyValue'), 'var el = { qty: {} };',
		'["0,385", "2,5", "1.5", "0", "10000", "abc", "", " 12 ", "9999"].map(function (typed) { el.qty.value = typed; return qtyValue(); })');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(null, null, null, null, null, null, 1, 12, 9999), $read);
}

// A text box has no arrow keys of its own: the page steps it, inside 1 to
// 9999, from 1 while the box holds no whole number.
function test_add_order_next_quantity_steps_with_the_arrow_keys()
{
	$steps = add_order_next_quantity_run(array('qtyStep', 'nextQtyStep'), 'var el = { qty: { defaultValue: "1" } };',
		'[["3", 1], ["3", -1], ["1", -1], ["9999", 1], ["0,385", 1], ["", -1]].map(function (one) { el.qty.value = one[0]; return nextQtyStep(one[1]); })');

	if ($steps === null) {
		return;
	}

	pg_assert_same(array(4, 2, 1, 9999, 2, 1), $steps);
}

// The refusal is written under the product box, where the search list opens:
// a list still open or still on its way covered it.
function test_add_order_next_quantity_refusal_is_not_covered_by_the_list()
{
	$after = add_order_next_quantity_run(array('addFromBox'),
		'var log = [], productTimer = 7, productTicket = 1;'
		. 'var el = { product: { value: "DL1" } };'
		. 'var productList = { current: function () { return null; }, close: function () { log.push("close"); } };'
		. 'function clearTimeout(timer) { log.push("stop " + timer); }'
		. 'function qtyOk() { log.push("refuse"); return false; }',
		'(addFromBox(), { log: log, ticket: productTicket, typed: el.product.value })');

	if ($after === null) {
		return;
	}

	pg_assert_same(array('stop 7', 'close', 'refuse'), $after['log']);
	pg_assert_same(2, $after['ticket'], 'an answer on its way is dropped');
	pg_assert_same('DL1', $after['typed'], 'the product typed stays');
}

// The Add button puts the cursor back in the product box, but a refused
// quantity keeps it in its own box.
function test_add_order_next_quantity_refused_keeps_the_cursor()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/add_order.js');
	$from = strpos($source, "el.add.addEventListener('click'");

	pg_assert_true($from !== false);
	pg_assert_contains('if (qtyValue() !== null) {', substr($source, $from, 250));
}
