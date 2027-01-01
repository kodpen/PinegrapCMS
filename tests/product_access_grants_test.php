<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a sold product opens for its buyer
 * (includes/fn/order_completion.php, recurring_payment_job.php,
 * import_products.php): whose membership an order renews, how far a
 * membership and a folder access reach, and what is taken back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The source of one function of includes/fn/order_completion.php.
 */
function pg_test_access_grants_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$start = strpos($source, "\nfunction " . $name . '(');

	pg_assert_true($start !== false, $name . '() is in order_completion.php');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// A member who buys a renewal signed out: auto-registration gives the order
// to their account, while the order keeps the contact made at checkout. The
// membership is read from the account's contact, so it is the one renewed.
function test_product_access_membership_goes_to_the_account_s_contact()
{
	$lines = pg_test_access_grants_function('pg_order_complete_lines');
	$complete = pg_test_access_grants_function('pg_order_complete');
	$contact = pg_test_access_grants_function('pg_order_rights_contact_id');

	pg_assert_contains('pg_order_complete_line_membership($product, $member_contact_id,', $lines);
	pg_assert_contains('$member_contact_id = pg_order_rights_contact_id($user_id, $contact_id);', $lines);
	pg_assert_contains('pg_order_complete_rewards($user_id, $member_contact_id,', $complete);
	pg_assert_contains('INNER JOIN contacts ON contacts.id = user.user_contact', $contact, 'an account whose contact is gone falls back to the order\'s');
	pg_assert_same(7, pg_order_rights_contact_id('', '7'), 'a guest order renews its own contact');
	pg_assert_same(0, pg_order_rights_contact_id(0, 0), 'a walk-in sale has none');
}

// A product that grants private access with only a start page has no folder:
// it wrote an access row for folder 0, which opened nothing and put the
// buyer among the private users of the Users list.
function test_product_access_without_a_folder_writes_no_row()
{
	$source = pg_test_access_grants_function('pg_order_complete_line_folder_access_in_turn');

	pg_assert_contains("if ((\$private_folder > 0) && pg_order_folder_access_extends(\$rights, \$expiration_date) && !pg_order_folder_access_closed(\$private_folder)) {", $source);
	pg_assert_true(strpos($source, "if (\$line['send_to_page'])") > strpos($source, 'INSERT INTO aclfolder'), 'the start page is still set');
}

// An ended recurring profile leaves the access row with rights 0 and its old
// end date. Buying again starts today, not from the date that was taken away.
function test_product_access_taken_away_adds_no_days_to_a_new_purchase()
{
	pg_assert_same('', pg_order_folder_access_running_end('0', '2027-03-01'), 'access taken away');
	pg_assert_same('', pg_order_folder_access_running_end('', ''), 'no row yet');
	pg_assert_same('2027-03-01', pg_order_folder_access_running_end('1', '2027-03-01'), 'access that runs');
	pg_assert_same('2027-01-21', pg_order_extended_until(pg_order_folder_access_running_end('0', '2027-03-01'), 30, 1, '2026-12-22'), 'thirty days from today');
	pg_assert_contains('pg_order_extended_until(pg_order_folder_access_running_end($rights, $expiration_date),', pg_test_access_grants_function('pg_order_complete_line_folder_access_in_turn'));
}

// The product screen takes seven digits of days, so "9999999" for "as good as
// for ever" is a figure people type. Its end lies past the last year a DATE
// column holds and was stored as 0000-00-00; a refund then left the access.
function test_product_access_end_stays_inside_the_date_column()
{
	pg_assert_same('9999-12-30', pg_order_extended_until('', 9999999, 1, '2026-12-22'), 'past the year 9999');
	pg_assert_same('9999-12-30', pg_order_extended_until('9999-12-31', 30, 1, '2026-12-22'), 'days added to the last date');
	pg_assert_same('9999-12-30', pg_order_extended_until('', 4294967295, 4294967295, '2026-12-22'), 'a figure no date reader takes');
	pg_assert_same('9999-12-30', pg_order_extended_until('9999-12-01', 30, 1, '2026-12-22'), 'the last day itself marks a deleted note\'s author');
	pg_assert_same(array('action' => 'delete', 'expiration_date' => ''), pg_order_folder_access_revoked('1', '9999-12-30', 9999999, 1, '2026-12-22'), 'the refund takes it back');
}

// Contacts that share a member id are renewed together. One of them with a
// lifetime membership, or a later end, was cut to the buyer's new end.
function test_product_access_renewal_never_shortens_another_contact()
{
	pg_assert_same(array('sql' => " OR (expiration_date <> '0000-00-00' AND expiration_date < ?)", 'params' => array('2027-01-21')),
		pg_order_membership_others_sql('2027-01-21'), 'only the ends that come sooner');
	pg_assert_same(array('sql' => ' OR 1 = 1', 'params' => array()), pg_order_membership_others_sql('0000-00-00'), 'a lifetime renewal reaches everyone');
	pg_assert_contains('WHERE member_id = ? AND (id = ?" . $others[\'sql\'] . ")"', pg_test_access_grants_function('pg_order_complete_line_membership_in_turn'));
}

// A recurring profile that ended took the folder from its buyer though
// another order they paid for still opened it.
function test_product_access_ended_profile_leaves_what_other_orders_give()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	$ended = pg_test_access_grants_function('pg_order_folder_access_profile_ended_in_turn');
	$bought = pg_test_access_grants_function('pg_order_folder_access_bought_lines');

	pg_assert_contains("if (pg_order_folder_access_profile_ended(\$recurring_profile['user_id'], \$recurring_profile['private_folder'], \$recurring_profile['order_id'])) {", $job);
	pg_assert_contains('orders.id as order_id,', $job);
	pg_assert_contains('pg_order_folder_access_left(', $ended);
	pg_assert_contains("(order_items.recurring_profile_enabled = '0')", $bought, 'an earlier profile that ended gives nothing any more');
}

// Two children's monthly fees on one order open the same folder. When one of
// the two profiles ended the folder closed for the other one too, which is
// still charged: the whole order was left out of what stays.
function test_product_access_ended_profile_leaves_what_the_same_order_gives()
{
	$source = str_replace(
		array('function pg_order_folder_access_profile_ended_in_turn', 'pg_order_folder_access_bought_lines(', 'pg_order_folder_access_closed(', 'pg_preorder_access_open_sql()', 'db_item(', 'db("', 'mysqli_affected_rows(db::$con)'),
		array('function pg_test_profile_ended', 'pg_test_profile_ended_lines(', 'pg_test_profile_ended_closed(', "''", 'pg_test_profile_ended_row(', 'pg_test_profile_ended_write("', '1'),
		pg_test_access_grants_function('pg_order_folder_access_profile_ended_in_turn'));

	eval($source . "\n}\n"
		. 'function pg_test_profile_ended_closed($folder) { return false; }'
		. 'function pg_test_profile_ended_row($sql) { return array("expiration_date" => "0000-00-00"); }'
		. 'function pg_test_profile_ended_write($sql) { $GLOBALS["pg_test_profile_ended_sql"] = $sql; }'
		// The lines the query answers: no order left out, no profile that ended.
		. 'function pg_test_profile_ended_lines($user_id, $folder, $except_order_id = 0) {
			return array_values(array_filter($GLOBALS["pg_test_profile_ended_lines"], function ($line) use ($except_order_id) {
				return $line["runs"] && ($line["order_id"] !== $except_order_id);
			}));
		}');

	$line = function ($order_id, $runs, $days = 0) {
		return array('order_id' => $order_id, 'runs' => $runs, 'private_days' => $days, 'quantity' => 1, 'day' => date('Y-m-d'));
	};
	$ended = function (array $lines) {
		$GLOBALS['pg_test_profile_ended_lines'] = $lines;
		$GLOBALS['pg_test_profile_ended_sql'] = '';

		return pg_test_profile_ended(7, 5, 9);
	};

	pg_assert_same(false, $ended(array($line(9, false), $line(9, true))), 'the other child of the order is still charged');
	pg_assert_same('', $GLOBALS['pg_test_profile_ended_sql'], 'nothing written');
	pg_assert_same(true, $ended(array($line(9, false), $line(9, false))), 'both ended');
	pg_assert_contains("aclfolder_rights = '0'", $GLOBALS['pg_test_profile_ended_sql'], 'the folder closes');
	pg_assert_same(true, $ended(array($line(9, false), $line(9, true, 30))), 'thirty days bought beside it');
	pg_assert_contains("SET expiration_date = '", $GLOBALS['pg_test_profile_ended_sql'], 'the folder ends with them');
	pg_assert_same(false, $ended(array($line(9, false), $line(4, true))), 'another order keeps it as before');
}

// Import Products wrote the days of a membership renewal and of a private
// access as the cell had them: "abc" or "-30" was stored as 0, which for the
// access means it never ends, and "1.200" as 1.
function test_product_access_import_reads_the_days_as_the_product_screen()
{
	require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

	$positions = array('membership_renewal' => 1, 'private_days' => 2);

	pg_assert_same(array('days' => array('membership_renewal' => 365, 'private_days' => 0), 'refused' => false),
		pg_pb_import_row_days(array('SKU', '365', '0'), $positions, '.'), 'plain counts, 0 for no end');
	pg_assert_same(array('days' => array('membership_renewal' => 1200), 'refused' => false),
		pg_pb_import_row_days(array('SKU', ' 1.200 ', ''), $positions, '.'), 'grouped figure; an empty cell is left out');
	pg_assert_same(array('days' => array(), 'refused' => false), pg_pb_import_row_days(array('SKU'), $positions, '.'), 'a short row');

	foreach (array('abc', '-30', '30 days', '1,5', '4294967296') as $cell) {
		pg_assert_same(array('days' => array(), 'refused' => true), pg_pb_import_row_days(array('SKU', '30', $cell), $positions, '.'), $cell . ' leaves the row out');
	}

	$import = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_same(2, substr_count($import, "\$column_value = (string) \$row_days['days'][\$column_name];"), 'the update and the new product write the figure read');
}
