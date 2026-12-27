<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The steps submit_order() shares with other doors: the contact a checkout
 * takes and writes (includes/fn/checkout_contact.php), row by row, and the
 * checks before the payment (includes/fn/order_checks.php), in their order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

function _submit_steps_run($signed_in)
{
	static $runs = array();

	if (!isset($runs[(int) $signed_in])) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/submit_order_steps_run.php') . ' ' . (int) $signed_in . ' 2>&1', $lines);
		$runs[(int) $signed_in] = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($runs[(int) $signed_in]), implode("\n", $lines));
	}

	return (array) $runs[(int) $signed_in];
}

function test_submit_steps_a_guest_order_takes_and_fills_its_contact()
{
	$checkouts = _submit_steps_run(false)['checkouts'];
	$filled = array('Ann', "O'Neil", 'Austin', '555', '', '', 'ann@example.com', '1', '');

	foreach ($checkouts as $door => $cases) {
		$whole = ($door === 'express') ? '1' : '0';

		// No contact known, one that belongs to an account and one that is gone.
		foreach (array('new', "an account's", 'gone') as $case) {
			pg_assert_same(array(3, true, $filled), array($cases[$case]['contact'], $cases[$case]['made'], $cases[$case]['row']), $door . ', ' . $case);
			pg_assert_same(array('', '3', $whole), $cases[$case]['order'], $door . ', ' . $case . ': the order');
		}

		// The order's own contact is filled again; a fax and a tax number the form did not ask for stay.
		pg_assert_same(array(1, false, array('Ann', "O'Neil", 'Austin', '555', '11', 'T1', 'ann@example.com', '1', '')),
			array($cases["the order's"]['contact'], $cases["the order's"]['made'], $cases["the order's"]['row']), $door);
		pg_assert_same(array('joins 1 to 21', 'tax number of 7', 'opt-out kept', 'mail from gil@example.com to ann@example.com', 'update 1 Ann', 'consent 1 '), $cases["the order's"]['steps'], $door);
	}

	// The submit traces the empty row and then what filled it; the express
	// order traces the filled one itself.
	pg_assert_same(array('create 3 ', 'joins 3 to 21', 'tax number of 7', 'mail from  to ann@example.com', 'update 3 Ann', 'consent 3 true'), $checkouts['submit']['new']['steps']);
	pg_assert_same(array('joins 3 to 21', 'tax number of 7', 'mail from  to ann@example.com', 'consent 3 true'), $checkouts['express']['new']['steps']);
}

function test_submit_steps_a_signed_in_buyer_keeps_the_own_contact()
{
	foreach (_submit_steps_run(true)['checkouts'] as $door => $cases) {
		$whole = ($door === 'express') ? '1' : '0';
		pg_assert_same(array('Ann', "O'Neil", 'Austin', '555', '99', 'N9', 'ann@example.com', '1', '5'), $cases['own, box ticked']['row'], $door);
		pg_assert_same(array('5', '2', $whole), $cases['own, box ticked']['order'], $door);

		// Without the box the card stays, but for what an empty one takes.
		pg_assert_same(array('Own', '', '', '', '22', 'T2', 'own@example.com', '1', ''), $cases['own, not updated']['row'], $door);
		pg_assert_same(array('joins 2 to 21', 'tax number of 7', 'fills tax N9 traced', 'fills phone 555 traced', 'answers alone traced'), $cases['own, not updated']['steps'], $door);

		// An account without a contact is tied to the new one.
		pg_assert_same(array(3, true, 3, array('6', '3', $whole)), array($cases['none yet']['contact'], $cases['none yet']['made'], $cases['none yet']['user'], $cases['none yet']['order']), $door);
	}
}

function test_submit_steps_the_lines_are_checked_in_their_order()
{
	$lines = _submit_steps_run(false)['lines'];
	$order = array('base currency', 'tax rule', 'quantity', 'gift card limit', 'stock', 'places', 'pieces', 'answers gone', 'answers missing', 'free lines');

	pg_assert_same(array('steps' => $order, 'errors' => array(), 'notices' => 0), $lines['fine']);
	pg_assert_same(array('steps' => array('gift card limit', 'free lines'), 'errors' => array(), 'notices' => 0), $lines['returned'], 'back from a payment no line changes');

	// The line of a product that is off goes first; the one after it brings what it requires.
	$with = $order;
	array_splice($with, 9, 0, array('adds 30'));
	array_unshift($with, 'removes 1');
	pg_assert_same(array('steps' => $with, 'errors' => array(), 'notices' => 2), $lines['off']);
	pg_assert_same(array('steps' => $with, 'errors' => array('required_product'), 'notices' => 1), $lines['not sold']);

	// A free line that is collected is left; the next one is told.
	pg_assert_same(array('steps' => $order, 'errors' => array('', 'quantity[4]', 'f', 'free_order_item_error'), 'notices' => 3), $lines['told']);
}

function test_submit_steps_the_minimum_the_offers_and_the_stock()
{
	$steps = _submit_steps_run(false)['steps'];
	$expected = array(
		'minimum met' => array(null, array('minimum'), array(), 0),
		'under it'    => array(null, array('minimum', 'logged'), array('minimum_order'), 0),
		'uses fine'   => array(null, array('offers', 'customer'), array(), 0),
		'offer gone'  => array(null, array('offers', 'customer'), array('customer_quantity_0'), 1),
		'both busy'   => array(null, array('offers', 'customer'), array('customer_quantity'), 1),
		'held'        => array(true, array('hold'), array(), 0),
		'not held'    => array(false, array('hold', 'stock', 'priced', 'offers applied', 'logged'), array(), 1),
	);

	foreach ($expected as $case => $answer) {
		pg_assert_same($answer, array_values($steps[$case]), $case);
	}
}

// The submit asks them around its own check of the total and the page's code,
// and no step redirects or reads the request, so a call without a page can ask it.
function test_submit_steps_stand_where_the_submit_needs_them()
{
	$submit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$at = 0;

	foreach (array('pg_checkout_contact_take(', 'pg_checkout_contact_write(', 'pg_order_lines_check(', "mark_error('total'", 'pg_order_minimum_check(',
		'eval(prepare_for_eval($pre_save_hook_code));', 'pg_order_uses_check(', "pg_sms_code_verify('cod'", '// if an error or notice exists, then send user back', 'pg_order_stock_hold_check(') as $step) {
		$found = strpos($submit, $step, $at);
		pg_assert_true($found !== false, $step . ' in its place');
		pg_assert_same(1, substr_count($submit, $step), $step . ' once');
		$at = ($found === false) ? $at : $found;
	}

	foreach (array('order_checks', 'checkout_contact') as $module) {
		$code = php_strip_whitespace(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
		pg_assert_same(0, preg_match('/\bheader\(|\bgo\(|\$_(GET|POST|REQUEST|COOKIE)\b/', $code), $module);
		pg_assert_same(1, substr_count($code, 'exit'), $module . ': the gate alone');
	}
}
