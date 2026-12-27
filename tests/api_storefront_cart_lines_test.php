<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A change of a cart over the storefront API: what the website refuses is
 * refused here by the same functions, before the rehearsal's stop and before
 * anything is written.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _storefront_cart_lines_run()
{
	static $answers = null;

	if ($answers === null) {
		$answers = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_cart_lines_run.php')), true);
	}

	pg_assert_true(is_array($answers), 'the helper answered');

	return $answers;
}

function test_storefront_cart_line_is_refused_as_on_the_website()
{
	$got = _storefront_cart_lines_run();

	foreach (array('held' => '409 sales_held', 'gone' => '404 not_found', 'closed' => '404 not_found', 'ticket' => '422 unsupported_cart', 'details' => '422 unsupported_cart', 'parts' => '422 unsupported_cart', 'amount' => '422 unsupported_cart',
		'unavailable' => '409 out_of_stock 3', 'short' => '409 out_of_stock 3', 'forms' => '409 quantity_refused', 'preorder' => '409 quantity_refused') as $case => $answer) {
		pg_assert_same($answer, $got['add'][$case][0], $case);
		pg_assert_same(array(), array_values(array_intersect(array('stop', 'write'), $got['add'][$case][1])), $case . ': nothing is written, and a rehearsal is told');

		if (isset($got['add_dry'][$case])) {
			pg_assert_same($answer, $got['add_dry'][$case], $case . ', rehearsed');
		}
	}

	pg_assert_same('409 quantity_refused', $got['add']['line_refusal'][0], 'what add_order_item() refuses itself');
}

function test_storefront_cart_line_is_added_after_every_check()
{
	$got = _storefront_cart_lines_run()['add'];

	pg_assert_same('200', $got['fine'][0]);
	pg_assert_same(array('stop', '2 x 0', 'write', 'refresh'), array_slice($got['fine'][1], -4));
	pg_assert_true(in_array('2+3', $got['fine'][1], true), 'the stock is asked with what the cart holds');
	pg_assert_same('rehearsed created', $got['dry'][0]);
	pg_assert_false(in_array('write', $got['dry'][1], true));
	pg_assert_true(in_array('1 x 1000', $got['donation'][1], true), 'a donation is one unit of its amount');
}

function test_storefront_cart_line_quantity()
{
	$got = _storefront_cart_lines_run()['set'];

	pg_assert_same('200', $got['raise'][0]);
	pg_assert_true(in_array('3+4', $got['raise'][1], true), 'the units it brings, with those the cart holds');
	pg_assert_true(in_array('shipping', $got['raise'][1], true), 'a chosen shipping is worked out again');
	pg_assert_false(in_array('shipping', $got['same'][1], true));
	pg_assert_same('409 out_of_stock 3', $got['short'][0]);
	pg_assert_same(array('200', '200'), array($got['lower'][0], $got['lower_while_short'][0]), 'a line may always be lowered');
	pg_assert_same(array('409 quantity_refused', '409 offer_gift', '422 unsupported_cart', '404 not_found'), array($got['limit'][0], $got['gift'][0], $got['donation'][0], $got['none'][0]));

	foreach (array('short', 'limit', 'gift', 'donation', 'none', 'dry') as $case) {
		pg_assert_false(in_array('write', $got[$case][1], true), $case);
	}
}

function test_storefront_cart_line_delete_and_coupon()
{
	$got = _storefront_cart_lines_run();

	pg_assert_same(array('200', '409 offer_gift', '404 not_found'), array_column(array_values($got['delete']), 0));

	foreach (array('ended' => true, 'blank' => true, 'ended_dry' => true, 'fine' => false, 'dry' => false) as $case => $counted) {
		pg_assert_same($counted, in_array('counted', $got['coupon'][$case][1], true), $case . ': a code that opened nothing is counted, rehearsed or not');
	}

	pg_assert_false(in_array('coupon', $got['coupon']['past'][1], true), 'past the limit no code is looked at');
	pg_assert_same(array('200', '409 coupon_invalid', '409 coupon_invalid', 'rehearsed updated', '409 coupon_invalid', '429 rate_limited'), array_column(array_values($got['coupon']), 0));

	foreach (array($got['delete']['gift'], $got['delete']['none'], $got['coupon']['ended'], $got['coupon']['blank'], $got['coupon']['dry']) as $case) {
		pg_assert_false(in_array('write', $case[1], true), $case[0]);
	}
}

// api_storefront_cart_open() asks pg_order_under_payment()
// (test_storefront_cart_is_closed_once_ordered_and_while_it_is_paid()): a
// route that wrote an address, a customer or a line before it would change
// an order somebody is paying. A new route fails here until it is sent too.
function test_storefront_cart_routes_ask_about_the_payment_first()
{
	$got = _storefront_cart_lines_run()['paying'];

	foreach ($got as $handler => $answer) {
		pg_assert_same(array('409 cart_being_paid', array()), $answer, $handler . ' asks before anything else');
	}

	preg_match_all("/'handler' => '(api_storefront_cart_\w+)'/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/storefront.php'), $handlers);
	$sent = array_keys($got);
	sort($sent);
	sort($handlers[1]);
	pg_assert_same($handlers[1], $sent, 'every cart route is sent');
}
