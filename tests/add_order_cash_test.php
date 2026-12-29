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

// A cart whose total is 0 (a free visit under guarantee) has nothing to take
// or to record: the parts of the payment card that show by the way of paying
// told the seller to take a payment and that the invoice stays open.
function test_add_order_cash_nothing_to_pay_shows_no_money_part()
{
	$seen = add_order_cash_test_run(array('nothingToPay', 'methodIn', 'isHiddenByMethod', 'refreshPayCard', 'applyWhen'), '(function () {
		global.el = {};
		function node(name, value) {
			return { hidden: false, getAttribute: function (n) { return n === name ? value : null; }, closest: function () { return this; } };
		}
		var note = node("data-sale-when", "cash"), due = node("data-sale-when", "later"), till = node("data-sale-when-not", "later split");
		global.root = { querySelectorAll: function (q) { return q === "[data-sale-when]" ? [note, due] : [till]; } };
		return [[3000, 1, "cash"], [0, 1, "cash"], [0, 1, "later"], [0, 0, "cash"], [3000, 2, "later"]].map(function (c) {
			global.state = { total: c[0], count: c[1], method: c[2] };
			applyWhen();
			return [note.hidden, due.hidden, till.hidden, isHiddenByMethod(till)];
		});
	})()');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(false, true, false, false), $seen[0], 'an amount in cash: the note and the till');
	pg_assert_same(array(true, true, true, true), $seen[1], 'a total of 0: nothing about money');
	pg_assert_same(array(true, true, true, true), $seen[2], 'a total of 0 collected later: nothing is owed');
	pg_assert_same(array(false, true, false, false), $seen[3], 'an empty cart keeps the parts of the way of paying');
	pg_assert_same(array(true, false, true, true), $seen[4], 'the parts come back with an amount');
}

// What was typed or chosen while the cart still had an amount is not sent
// for a cart of 0: a split without an amount is refused by the server, and
// cash received would be told as change due.
function test_add_order_cash_nothing_to_pay_sends_no_payment()
{
	$sent = add_order_cash_test_run(array('nothingToPay', 'paymentSent'), '[
		paymentSent({ total: 0, count: 1, method: "split" }, 5000, [{ amount: 5 }]),
		paymentSent({ total: 0, count: 1, method: "cash" }, 5000, []),
		paymentSent({ total: 0, count: 1, method: "later" }, 0, []),
		paymentSent({ total: 3000, count: 1, method: "cash" }, 5000, []),
		paymentSent({ total: 3000, count: 1, method: "split" }, 0, [{ amount: 5 }])
	]');

	if ($sent === null) {
		return;
	}

	pg_assert_same(array('method' => 'cash', 'received' => 0, 'parts' => ''), $sent[0]);
	pg_assert_same(array('method' => 'cash', 'received' => 0, 'parts' => ''), $sent[1]);
	pg_assert_same(array('method' => 'later', 'received' => 0, 'parts' => ''), $sent[2]);
	pg_assert_same(array('method' => 'cash', 'received' => 5000, 'parts' => ''), $sent[3]);
	pg_assert_same(array('method' => 'split', 'received' => 0, 'parts' => '[{"amount":5}]'), $sent[4]);
}

// With accounting off the amount received is all the payment card holds, so
// nothing to pay left an empty card headed "Change due": the heading goes,
// and the card is marked bare for the width where its button goes too. A
// note on a product's maximum for one customer keeps the card.
function test_add_order_cash_nothing_to_pay_leaves_no_empty_card()
{
	$seen = add_order_cash_test_run(array('nothingToPay', 'refreshPayCard'), '(function () {
		return [[false, 0, 1, ""], [false, 3000, 1, ""], [false, 0, 0, ""], [false, 0, 1, "<p>At most 2.</p>"], [true, 0, 1, ""]].map(function (c) {
			var head = { hidden: false }, bare = null;
			global.cfg = { erp: c[0] };
			global.state = { total: c[1], count: c[2] };
			global.el = { limit: { innerHTML: c[3] }, pay: {
				querySelector: function (q) { return q === ".card-header" ? head : null; },
				classList: { toggle: function (name, on) { bare = name === "is-bare" ? on : null; } }
			} };
			refreshPayCard();
			return [head.hidden, bare];
		});
	})()');

	if ($seen === null) {
		return;
	}

	pg_assert_same(array(true, true), $seen[0], 'a total of 0: no heading, a bare card');
	pg_assert_same(array(false, false), $seen[1], 'an amount: the card with its heading');
	pg_assert_same(array(false, false), $seen[2], 'an empty cart keeps the card');
	pg_assert_same(array(true, false), $seen[3], 'the note on the maximum is still read');
	pg_assert_same(array(false, false), $seen[4], 'with accounting on the card holds the ways of paying');

	pg_assert_contains('refreshPayCard();', add_order_cash_test_function('applyWhen'));
	pg_assert_contains('refreshPayCard();', add_order_cash_test_function('renderLimit'));
	pg_assert_contains('.pg-sale.has-savebar .pg-sale-pay-card.is-bare', pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css'));
}
