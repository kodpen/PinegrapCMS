<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one customer_rhythm row of a customer who orders without an
 * e-mail address and gives one later: the walk of the nightly pass, two old
 * rows coming together, the check for an erased customer and the orders the
 * products due are worked out from.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _cror_now()
{
	return 1790000000;
}

// An order of a shop that sells in euros.
function _cror_order($id, $days_ago, $email, $contact, $extra = array())
{
	return array_merge(array(
		'id' => $id,
		'order_date' => _cror_now() - ($days_ago * 86400),
		'order_number' => 1000 + $id,
		'billing_email_address' => $email,
		'contact_id' => $contact,
		'total' => 5000,
		'currency_code' => 'EUR',
		'status' => 'complete',
		'refunded_amount' => 0,
		'type' => 'online',
		'cancelled_at' => null,
	), $extra);
}

function _cror_walk($orders, $items = array())
{
	$state = pg_customer_rhythm_pass_state_new(_cror_now());

	// Two orders a page: the rule holds over the pages of a walk.
	foreach (array_chunk($orders, 2) as $page) {
		pg_customer_rhythm_pass_add_rows($state, $page, $items, 'EUR');
	}

	return $state;
}

function _cror_key($email)
{
	return pg_customer_value_key(array('billing_email_address' => $email));
}

function _cror_ids($state, $key)
{
	$ids = isset($state['c'][$key]) ? array_column(pg_customer_rhythm_pass_orders($state['c'][$key]), 'id') : array();
	sort($ids);

	return $ids;
}

function _cror_store()
{
	return array('median' => 30.0, 'curve' => array('fixed' => true, 'bands' => array()), 'products' => array());
}

// A row as the write step reads it back.
function _cror_stored($key, $stage, $interval, $last_days_ago, $last_id, $extra = array())
{
	return array_merge(array(
		'customer_key' => $key,
		'contact_id' => 5,
		'stage' => pg_customer_rhythm_stage_code($stage),
		'stage_before' => 0,
		'stage_at' => _cror_now() - (40 * 86400),
		'interval_days' => $interval,
		'last_order_at' => _cror_now() - ($last_days_ago * 86400),
		'last_order_id' => $last_id,
		'reminded_at' => 0,
		'held_back' => 0,
		'came_back_order_id' => 0,
		'updated_at' => _cror_now() - 86400,
	), $extra);
}

// The orders before the address and one placed without it later are one
// customer's, with their lines.
function test_customer_rhythm_one_row_address_given_later()
{
	$state = _cror_walk(array(
		_cror_order(1, 90, '', 5),
		_cror_order(2, 60, '', 5),
		_cror_order(3, 30, 'Anna@Example.de', 5),
		_cror_order(4, 5, '', 5),
	), array(1 => array(array(11, 1)), 3 => array(array(11, 2)), 4 => array(array(12, 1))));
	$key = _cror_key('anna@example.de');

	pg_assert_same(array($key), array_keys($state['c']), 'one customer');
	pg_assert_same(array($key), array_keys($state['l']));
	pg_assert_same(array(1, 2, 3, 4), _cror_ids($state, $key));
	pg_assert_same(3, count(pg_customer_rhythm_pass_lines($key, $state['l'][$key])));
	pg_assert_same(array(5), pg_customer_rhythm_pass_joined_contacts($state['c'][$key]));

	$row = pg_customer_rhythm_pass_row($key, pg_customer_rhythm_pass_orders($state['c'][$key]), array(), null, _cror_store(), array(), _cror_now());
	pg_assert_same(4, $row['row']['orders']);
	pg_assert_same(30, $row['row']['interval_days']);
	pg_assert_same(4, $row['row']['last_order_id']);
	pg_assert_same('regular', pg_customer_rhythm_stage_name($row['row']['stage']));
}

// One person with two addresses stays two customers; the orders without one
// go to the first address, later ones to the address given last.
function test_customer_rhythm_one_row_two_addresses_stay_two()
{
	$state = _cror_walk(array(
		_cror_order(1, 90, '', 5),
		_cror_order(2, 80, 'old@example.com', 5),
		_cror_order(3, 70, 'new@example.com', 5),
		_cror_order(4, 60, '', 5),
		_cror_order(5, 50, 'old@example.com', 0),
	));

	pg_assert_same(array(1, 2, 5), _cror_ids($state, _cror_key('old@example.com')));
	pg_assert_same(array(3, 4), _cror_ids($state, _cror_key('new@example.com')));
	pg_assert_same(2, count($state['c']));
}

// Two people who share one address stay one customer.
function test_customer_rhythm_one_row_shared_address_stays_one()
{
	$state = _cror_walk(array(
		_cror_order(1, 90, '', 5),
		_cror_order(2, 80, '', 6),
		_cror_order(3, 70, 'family@example.com', 5),
		_cror_order(4, 60, 'FAMILY@example.com', 6),
		_cror_order(5, 50, '', 7),
	));

	pg_assert_same(array(1, 2, 3, 4), _cror_ids($state, _cror_key('family@example.com')));
	pg_assert_same(array(5), _cror_ids($state, 'c7'), 'a contact who gave no address stays under the contact');
}

// Capital letters fold, also accented ones; an accent makes another address.
function test_customer_rhythm_one_row_address_spelling()
{
	$state = _cror_walk(array(
		_cror_order(1, 90, '', 5),
		_cror_order(2, 80, 'JOSÉ@example.es', 5),
		_cror_order(3, 70, ' josé@example.es ', 0),
		_cror_order(4, 60, 'jose@example.es', 0),
	));

	pg_assert_same(array(1, 2, 3), _cror_ids($state, _cror_key('josé@example.es')));
	pg_assert_same(array(4), _cror_ids($state, _cror_key('jose@example.es')));
}

// A cancelled order and a marketplace order in another unit tell no address.
function test_customer_rhythm_one_row_what_tells_an_address()
{
	$state = _cror_walk(array(
		_cror_order(1, 90, '', 5),
		_cror_order(2, 80, 'a@example.com', 5, array('cancelled_at' => 1)),
		_cror_order(3, 70, 'b@example.com', 5, array('type' => 'marketplace', 'currency_code' => 'USD')),
	));

	pg_assert_same(array(1), _cror_ids($state, 'c5'));
	pg_assert_same(array(3), _cror_ids($state, _cror_key('b@example.com')));
}

// The report's walk and the pass put every order with the same customer.
function test_customer_rhythm_one_row_same_customers_as_the_report()
{
	mt_srand(7);
	$orders = array();

	for ($id = 1; $id <= 600; $id++) {
		$orders[] = _cror_order($id, 700 - $id, (mt_rand(0, 2) === 0) ? 'p' . mt_rand(1, 40) . '@example.com' : '', mt_rand(0, 60));
	}

	$report = pg_customer_value_state_new(_cror_now());
	pg_customer_value_add_rows($report, $orders, 'EUR');
	$pass = _cror_walk($orders);
	$placed = pg_customer_rhythm_orders_placed($orders, 'EUR');
	$counts = array(array(), array(), array());

	foreach ($report['customers'] as $key => $text) {
		$counts[0][$key] = count(explode(';', $text));
	}

	foreach ($pass['c'] as $key => $text) {
		$counts[1][$key] = count(pg_customer_rhythm_pass_orders($text));
	}

	foreach ($placed as $key => $list) {
		$counts[2][$key] = count($list);
	}

	array_walk($counts, function (&$one) {
		ksort($one);
	});
	pg_assert_same($counts[0], $counts[1], 'the pass');
	pg_assert_same($counts[0], $counts[2], 'the products due');
}

// The rows a site has: the older half reads Lost, the address's half Late.
// They come together without a move, and the next passes change nothing.
function test_customer_rhythm_one_row_two_old_rows_come_together()
{
	$key = _cror_key('anna@example.de');
	$state = _cror_walk(array(
		_cror_order(1, 420, '', 5),
		_cror_order(2, 390, '', 5),
		_cror_order(3, 200, '', 5),
		_cror_order(4, 20, 'anna@example.de', 5),
	));
	$orders = pg_customer_rhythm_pass_orders($state['c'][$key]);
	$own = _cror_stored($key, 'regular', 45, 20, 4);
	$other = _cror_stored('c5', 'lost', 30, 200, 3, array('reminded_at' => _cror_now() - (190 * 86400), 'came_back_order_id' => 0));
	$folded = pg_customer_rhythm_pass_fold($own, array($other), $orders);

	pg_assert_same($key, $folded['customer_key'], 'the row with the latest order');
	pg_assert_same(true, $folded['joined']);
	pg_assert_same(true, $folded['carry']);
	pg_assert_same($other['reminded_at'], $folded['reminded_at'], 'the reminder goes on');

	$made = pg_customer_rhythm_pass_row($key, $orders, array(), $folded, _cror_store(), array(), _cror_now());
	pg_assert_same(false, $made['moved'], 'the joining tells nothing');
	pg_assert_same(4, $made['row']['orders']);
	pg_assert_same(180, $made['row']['interval_days'], 'from all the orders at once, not after the next one');

	$again = pg_customer_rhythm_pass_row($key, $orders, array(), array_merge($folded, $made['row'], array('joined' => false)), _cror_store(), array(), _cror_now());
	pg_assert_same($made['row'], $again['row'], 'a second pass');
	pg_assert_same(false, $again['moved']);
}

// The half under the contact holds the latest order: the address's half read
// Lost while the customer still bought. No Won back is told.
function test_customer_rhythm_one_row_lost_half_is_not_won_back()
{
	$key = _cror_key('anna@example.de');
	$list = array(_cror_order(1, 400, 'anna@example.de', 5));

	for ($id = 2; $id <= 13; $id++) {
		$list[] = _cror_order($id, 400 - (($id - 1) * 30), '', 5);
	}

	$state = _cror_walk($list);
	$orders = pg_customer_rhythm_pass_orders($state['c'][$key]);
	$own = _cror_stored($key, 'lost', 30, 400, 1);
	$other = _cror_stored('c5', 'due', 30, 40, 13);
	$made = pg_customer_rhythm_pass_row($key, $orders, array(), pg_customer_rhythm_pass_fold($own, array($other), $orders), _cror_store(), array(), _cror_now());

	pg_assert_same(false, $made['moved']);
	pg_assert_same(13, $made['row']['orders']);
	pg_assert_same(false, in_array(pg_customer_rhythm_stage_name($made['row']['stage']), array('lost', 'won_back'), true));
}

// A first address today: the contact's row goes on under it, and the new
// order is a move as for anyone.
function test_customer_rhythm_one_row_goes_on_under_the_address()
{
	$key = _cror_key('anna@example.de');
	$state = _cror_walk(array(
		_cror_order(1, 460, '', 5),
		_cror_order(2, 430, '', 5),
		_cror_order(3, 0, 'anna@example.de', 5),
	));
	$orders = pg_customer_rhythm_pass_orders($state['c'][$key]);
	$other = _cror_stored('c5', 'lost', 30, 430, 2, array('reminded_at' => _cror_now() - (3 * 86400), 'held_back' => 1));
	$folded = pg_customer_rhythm_pass_fold(null, array($other), $orders);
	$made = pg_customer_rhythm_pass_row($key, $orders, array(), $folded, _cror_store(), array(), _cror_now());

	pg_assert_same(false, $folded['joined']);
	pg_assert_same(true, $folded['carry']);
	pg_assert_same(true, $made['moved']);
	pg_assert_same('won_back', pg_customer_rhythm_stage_name($made['row']['stage']));
	pg_assert_same(5, $made['row']['stage_before']);
	pg_assert_same(3, $made['came_back']['id'], 'came back after the reminder made under the contact');
}

// A contact's row whose last order went to another address does not go on
// here, but it says that this row was worked out from a part of the orders.
function test_customer_rhythm_one_row_other_address_row_left()
{
	$own = _cror_stored('eabc', 'regular', 30, 20, 4);
	$other = _cror_stored('c5', 'lost', 30, 200, 99);
	$orders = pg_customer_rhythm_pass_orders(pack('VVVVC', 1, 1, 4, 5, 0));

	pg_assert_same($own + array('joined' => true, 'carry' => false), pg_customer_rhythm_pass_fold($own, array($other), $orders));
	pg_assert_same($own, pg_customer_rhythm_pass_fold($own, array(), $orders), 'nothing joined since');
	pg_assert_same(null, pg_customer_rhythm_pass_fold(null, array($other), $orders));
	pg_assert_same(null, pg_customer_rhythm_pass_fold(null, array(), $orders));
}

// A row still under the contact is read as the customer it is now, whatever
// order the rows come in.
function test_customer_rhythm_one_row_orders_placed_by_date()
{
	$placed = pg_customer_rhythm_orders_placed(array(
		_cror_order(4, 5, '', 5),
		_cror_order(3, 30, 'anna@example.de', 5),
		_cror_order(1, 90, '', 5),
		_cror_order(2, 60, '', 5, array('cancelled_at' => 5)),
	), 'EUR');

	pg_assert_same(array(_cror_key('anna@example.de')), array_keys($placed));
	pg_assert_same(array(1, 3, 4), array_keys(reset($placed)));
}
