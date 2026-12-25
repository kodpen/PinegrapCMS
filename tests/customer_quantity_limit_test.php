<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests a product's maximum quantity that counts the customer's earlier
 * orders (includes/fn/customer_quantity_limit.php): how many are left and
 * the sentence that says it, the lines of one order sharing what is left, the
 * locks two orders of one customer meet on, and the places that ask.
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

function customer_quantity_limit_test_product($with = array())
{
	return array_merge(array('maximum_quantity' => '3', 'maximum_quantity_scope' => '1', 'maximum_quantity_days' => '0', 'name' => 'Blue mug'), $with);
}

function customer_quantity_limit_test_line($id, $quantity, $with = array())
{
	return array_merge(array('id' => $id, 'product_id' => 7, 'quantity' => $quantity, 'minimum_quantity' => 0, 'calendar_event_id' => 0, 'recurrence_number' => 0), $with);
}

function test_customer_quantity_limit_only_where_it_is_asked_for()
{
	$none = array('limited' => false, 'left' => null, 'told' => false, 'sentence' => '');

	pg_assert_same($none, pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_scope' => '0')), 9, true), 'the maximum of one order');
	pg_assert_same($none, pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity' => '0')), 9, true), 'no maximum');
	pg_assert_same($none, pg_customer_quantity_left(array('maximum_quantity' => '3'), 9, true), 'a table without the columns');
}

function test_customer_quantity_limit_left()
{
	$product = customer_quantity_limit_test_product();

	pg_assert_same(3, pg_customer_quantity_left($product, 0, true)['left']);
	pg_assert_same(1, pg_customer_quantity_left($product, 2, true)['left']);
	pg_assert_same(0, pg_customer_quantity_left($product, 3, true)['left']);
	pg_assert_same(0, pg_customer_quantity_left($product, 8, true)['left'], 'a maximum lowered after the orders');
	pg_assert_same(3, pg_customer_quantity_left($product, -2, true)['left']);
}

function test_customer_quantity_limit_sentence()
{
	pg_assert_same('At most 3 of Blue mug for one customer, earlier orders included. 1 can still be ordered.', pg_customer_quantity_left(customer_quantity_limit_test_product(), 2, true)['sentence']);
	pg_assert_same('At most 3 of Blue mug for one customer in 30 days, earlier orders included. No more can be ordered now.', pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_days' => '30')), 3, true)['sentence']);
	pg_assert_same('At most 3 of Blue mug for one customer in 24 hours, earlier orders included. 3 can still be ordered.', pg_customer_quantity_left(customer_quantity_limit_test_product(array('maximum_quantity_days' => '1')), 0, true)['sentence']);
}

// A guest reads the shop's own rule, always in the same words.
function test_customer_quantity_limit_untold_sentence_never_changes()
{
	$none = pg_customer_quantity_left(customer_quantity_limit_test_product(), 0, false);
	$some = pg_customer_quantity_left(customer_quantity_limit_test_product(), 2, false);

	pg_assert_same('At most 3 of Blue mug for one customer, earlier orders included.', $none['sentence']);
	pg_assert_same($none['sentence'], $some['sentence']);
	pg_assert_false($some['told']);
	pg_assert_same(1, $some['left'], 'the door itself still counts');
}

function test_customer_quantity_limit_lines_share()
{
	$lines = array(customer_quantity_limit_test_line(1, 2), customer_quantity_limit_test_line(2, 2), customer_quantity_limit_test_line(3, 5, array('product_id' => 8)));

	pg_assert_same(array(2 => 1), pg_customer_quantity_fit($lines, array('7:0:0' => 3)), 'two recipients share one limit, another product is left alone');
	pg_assert_same(array(), pg_customer_quantity_fit($lines, array('7:0:0' => 4)));
	pg_assert_same(array(1 => 0, 2 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 0)));
}

function test_customer_quantity_limit_fit_keeps_the_minimum()
{
	$lines = array(customer_quantity_limit_test_line(1, 4, array('minimum_quantity' => 2)), customer_quantity_limit_test_line(2, 1));

	pg_assert_same(array(1 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 1)), 'fewer than the minimum is no line, and the next takes what is left');
	pg_assert_same(array(1 => 2, 2 => 0), pg_customer_quantity_fit($lines, array('7:0:0' => 2)));
}

function test_customer_quantity_limit_each_date_by_itself()
{
	$first = customer_quantity_limit_test_line(1, 1, array('calendar_event_id' => 5, 'recurrence_number' => 1));
	$second = customer_quantity_limit_test_line(2, 1, array('calendar_event_id' => 5, 'recurrence_number' => 2));

	pg_assert_same('7:5:1', pg_customer_quantity_key($first));
	pg_assert_same('7:5:2', pg_customer_quantity_key($second));
	pg_assert_same('7:0:0', pg_customer_quantity_key(customer_quantity_limit_test_line(3, 1, array('recurrence_number' => 4))), 'no event, no date');
}

function test_customer_quantity_limit_locks()
{
	$guest = pg_customer_quantity_lock_names(0, array('Cem.Kaya+shop@gmail.com'));
	$member = pg_customer_quantity_lock_names(5, array('cemkaya@googlemail.com', 'other@example.test'), 50);

	pg_assert_same(1, count($guest));
	pg_assert_true(in_array($guest[0], $member, true), 'a guest order with the account\'s address waits for the account\'s');
	pg_assert_same(4, count($member));
	$sorted = $member;
	sort($sorted, SORT_STRING);
	pg_assert_same($sorted, $member);
	pg_assert_same(array(), pg_customer_quantity_lock_names(0, array('')));

	foreach ($member as $name) {
		pg_assert_true(strlen($name) <= 64, 'MySQL refuses a longer lock name');
	}
}

function test_customer_quantity_limit_doors()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	$check = strpos($source, 'pg_customer_quantity_check_order(');
	pg_assert_true($check !== false, 'the submit asks');
	pg_assert_true($check < strpos($source, '// if an error or notice exists, then send user back to previous screen'), 'before the shopper is sent back');
	pg_assert_true($check > strpos($source, 'pg_order_offer_use_check('), 'after the offers, whose locks come first');

	pg_assert_contains('pg_customer_quantity_hold_cart($liveform);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'));

	$create = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');
	$check = strpos($create, 'pg_customer_quantity_check(');
	pg_assert_true(($check !== false) && ($check < strpos($create, 'api_dry_run_stop(')), 'POST /orders asks, a dry run too');
}
