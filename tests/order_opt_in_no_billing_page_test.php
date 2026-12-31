<?php

/**
 * Pinegrap
 *
 * What a checkout's e-mail box leaves in orders.opt_in, and what an order sent
 * from the order preview of a site without a billing page says.
 */

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_opt_in.php');

function test_order_opt_in_answered_by_the_box()
{
	pg_assert_same(1, pg_order_opt_in_answered('false', ''), 'no box: the buyer is subscribed already');
	pg_assert_same(1, pg_order_opt_in_answered('true', '1'), 'the box ticked');
	pg_assert_same(0, pg_order_opt_in_answered('true', ''), 'the box left empty, or never seen');
	pg_assert_same(0, pg_order_opt_in_answered('', ''), 'staff are asked for nobody');
	pg_assert_same(0, pg_order_opt_in_answered(null, null), 'nothing posted');
}

function test_order_opt_in_every_checkout_asks_the_one_rule()
{
	foreach (array('billing_information.php' => 1, 'express_order.php' => 1, 'submit_order.php' => 2) as $file => $times) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($source, 'pg_order_opt_in_answered('), $file);
		pg_assert_false(strpos($source, "== 'false') || (\$liveform->get_field_value('opt_in')"), $file . ' has no rule of its own');
	}
}

function test_order_opt_in_without_a_billing_page_is_written()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$let = strpos($source, '$billing_not_asked = true;');
	$write = strpos($source, 'if ($billing_not_asked) {');
	$leaves = strpos($source, '$payment_returned = pg_payment_is_return_mode(');

	pg_assert_true(($let !== false) && ($write !== false) && ($let < $write), 'an order let through without billing details is marked');
	pg_assert_true($write < $leaves, 'and written before the payment');

	$block = substr($source, $write, (int) strpos($source, "\n    }\n", $write) - $write);
	pg_assert_contains('pg_consent_checkout_box(', $block, 'the billing page\'s own reading');
	pg_assert_contains('UPDATE orders SET opt_in = ', $block, 'the order\'s column');
	pg_assert_same(1, substr_count($block, 'UPDATE '), 'and nothing else');
}
