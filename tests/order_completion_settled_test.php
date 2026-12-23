<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for three steps of a completing order (includes/fn/order_completion.php):
 * which order owes nothing, so its form fee or booking deposit is settled;
 * which contacts a membership renewal puts into the membership contact group;
 * and the day an order with a requested arrival date ships on.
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

function _order_completion_settled_method(array $days)
{
	$method = array();

	foreach (array('mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun') as $day) {
		$method['ship_' . $day] = in_array($day, $days, true) ? '1' : '0';
	}

	return $method;
}

function test_order_completion_settled_an_order_that_owes_nothing()
{
	pg_assert_true(pg_order_nothing_owed(array('paid_at' => 1700000000, 'total' => 5000), 0), 'paid');
	pg_assert_true(pg_order_nothing_owed(array('paid_at' => 0, 'total' => 0), 0), 'nothing to pay');
	pg_assert_true(pg_order_nothing_owed(array('total' => '0'), 0), 'nothing to pay, no payment date given');
	pg_assert_true(!pg_order_nothing_owed(array('paid_at' => 0, 'total' => 5000), 0), 'an offline payment is still owed');
	pg_assert_true(!pg_order_nothing_owed(array('paid_at' => 0, 'total' => 0), 1200), 'the gift cards left a part unpaid');
	pg_assert_true(!pg_order_nothing_owed(array('paid_at' => 1700000000, 'total' => 5000), 1200), 'paid, but the gift cards left a part unpaid');
	pg_assert_true(!pg_order_nothing_owed(array('paid_at' => 0), 0), 'a total nobody gave is not a total of 0');
}

function test_order_completion_settled_a_renewal_joins_every_contact_it_moved()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

	pg_assert_contains("pg_order_membership_group_join(\$member_contact_id, \$contact_id, \$contact_groups);\n            pg_order_membership_others_join(\$member_contact_id);", $source, 'a renewal line');
	pg_assert_contains('pg_order_membership_joining($contact_id, $member[\'expiration_date\'], $contacts)', $source, 'the rule a restored order asks');
}

function test_order_completion_settled_a_day_the_method_ships_on()
{
	$weekdays = _order_completion_settled_method(array('mon', 'tue', 'wed', 'thu', 'fri'));

	pg_assert_true(pg_shipping_method_ships_on($weekdays, '2027-01-08', array()), 'a Friday');
	pg_assert_true(!pg_shipping_method_ships_on($weekdays, '2027-01-09', array()), 'a Saturday');
	pg_assert_true(!pg_shipping_method_ships_on($weekdays, '2027-01-08', array('2027-01-08')), 'an excluded Friday');

	$shipping = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipping.php');
	pg_assert_contains('pg_shipping_method_ships_on($shipping_method, $date, $excluded_transit_dates)', $shipping, 'arrival at once asks the same rule');
}

function test_order_completion_settled_the_ship_date_goes_back_to_a_shipping_day()
{
	$weekdays = _order_completion_settled_method(array('mon', 'tue', 'wed', 'thu', 'fri'));

	pg_assert_same('2027-01-08', pg_order_ship_day_back('2027-01-09', $weekdays, array(), '2027-01-04'), 'Saturday goes back to Friday');
	pg_assert_same('2027-01-08', pg_order_ship_day_back('2027-01-08', $weekdays, array(), '2027-01-04'), 'a shipping day stays');
	pg_assert_same('2027-01-07', pg_order_ship_day_back('2027-01-09', $weekdays, array('2027-01-08'), '2027-01-04'), 'past an excluded day');
	pg_assert_same('2027-01-08', pg_order_ship_day_back('2027-01-09', $weekdays, array(), '2027-01-08'), 'the order\'s own day will do');
	pg_assert_same('2027-01-09', pg_order_ship_day_back('2027-01-09', $weekdays, array(), '2027-01-09'), 'never moved before the order\'s day');
	pg_assert_same('2027-01-09', pg_order_ship_day_back('2027-01-09', _order_completion_settled_method(array()), array(), '2020-01-01'), 'a method without a shipping day');
	pg_assert_same('2026-12-29', pg_order_ship_day_back('2027-01-04', _order_completion_settled_method(array('tue')), array(), '2026-12-01'), 'over the year\'s end');
}

// An account automatic registration made or found: the own recipient's
// address is saved only when it carries the account's own name.
function test_order_completion_keeps_a_present_out_of_the_new_accounts_own_entry()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$start = strpos($source, 'function pg_order_complete_ship_dates(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$asked = strpos($body, "!pg_address_book_own_left(\$ship_to['ship_to_name'], \$ship_to, null, \$account_name)");

	pg_assert_true($asked !== false, 'the shipping steps\' rule is asked');
	pg_assert_true($asked < strpos($body, 'INSERT INTO address_book'), 'before the entry is made');
	pg_assert_contains("WHERE user.user_id = '\" . (int) \$user_id . \"'", $body, 'the order\'s account, not the signed-in one');
}
