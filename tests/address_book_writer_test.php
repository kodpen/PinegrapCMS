<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one writer of a member's address book (includes/fn/address_book.php)
 * and of a customer's return moves (includes/fn/return_customer.php): what
 * the website's forms write, mail and ring, and that the pages go through
 * them (helpers/address_return_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _address_return_run()
{
	static $got = null;

	if ($got === null) {
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/address_return_run.php') . ' 2>&1', $lines);
		$got = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($got), implode("\n", $lines));
	}

	return $got;
}

function test_address_book_a_new_entry_gets_every_column()
{
	$got = _address_return_run()['new'];

	pg_assert_same(77, $got['id']);
	pg_assert_same(array(array(
		'INSERT INTO address_book (salutation, first_name, last_name, company, address_1, address_2, city, state, zip_code, country, phone_number, address_type, ship_to_name, user) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
		array('', 'Ayla', 'T', '', 'Hauptstr. 1', '', 'Berlin', '', '', 'DE', '1', '', 'Home', '5'))), $got['log']);
}

function test_address_book_a_change_writes_the_drawn_fields_of_its_owner()
{
	$got = _address_return_run();

	pg_assert_same(array(array('UPDATE address_book SET first_name = ?, city = ?, ship_to_name = ? WHERE id = ? AND user = ?',
		array('Ayla', 'Berlin', 'Home', '7', '5'))), $got['change']['log'], 'a field the form did not draw stays');
	pg_assert_same('UPDATE address_book SET city = ?, address_type = ?, ship_to_name = ? WHERE id = ? AND user = ?', $got['type']['log'][0][0]);
	pg_assert_same(array(array('DELETE FROM address_book WHERE id = ? AND user = ?', array('7', '5'))), $got['delete']['log']);
}

function test_address_book_refuses_together_and_writes_nothing()
{
	$got = _address_return_run();

	pg_assert_same(array('ship_to_name', 'first_name', 'last_name', 'address_1', 'city', 'country', 'address_type'), $got['empty']['errors']);
	pg_assert_same(array(), $got['empty']['log']);
	pg_assert_same(true, $got['drawn']['ok'], 'only what the form drew is required');
	pg_assert_same(array('state', 'zip_code'), $got['states']['errors'], 'where the country asks for them');
	pg_assert_same(array('ship_to_name'), $got['taken']['errors']);
	pg_assert_same(0, $got['failed']['id'], 'a failed write is told');
}

function test_return_customer_request_mails_and_rings_once()
{
	$got = _address_return_run();

	pg_assert_same(array(
		array('create', 1, 21, array('11' => 1), 'other', 'Why', array('source' => 'customer', 'user_id' => 5, 'pieces' => array(), 'exchange' => array(), 'parts' => array())),
		array('mail', 9),
		array('bell', 9, 'requested'),
		array('log', 'Return request 9 was made for order 5001.', 'ayla')), $got['request']['log']);
	pg_assert_same(array('create'), array_column($got['repeat']['log'], 0), 'the same request again');
	pg_assert_same(array('create'), array_column($got['refused']['log'], 0));
	pg_assert_same('window_closed', $got['refused']['got']['code']);
}

function test_return_customer_moves_are_the_customers_two()
{
	$got = _address_return_run();

	pg_assert_same(array(
		array('move', 9, 'closed', array('by' => 'customer', 'user_id' => 5)),
		array('log', 'Return request 9 of order 5001 was withdrawn by the customer.', '')), $got['withdraw']['log']);
	pg_assert_same(array(
		array('move', 9, 'shipped', array('by' => 'customer', 'user_id' => 5, 'tracking_number' => 'T1')),
		array('bell', 9, 'shipped'),
		array('log', 'Return request 9 of order 1 was sent back by the customer.', '')), $got['shipped']['log'], 'an order without a number by its id');

	foreach (array('too_early' => 'return_not_movable', 'staff_move' => 'return_not_movable', 'other_order' => 'return_missing', 'no_return' => 'return_missing') as $case => $code) {
		pg_assert_same($code, $got[$case]['got']['code'], $case);
		pg_assert_same(array(), $got[$case]['log'], $case . ' writes nothing');
	}
}

function test_return_customer_allowance_is_ten_an_hour()
{
	$got = _address_return_run();

	pg_assert_same(array(false, false), $got['tenth']);
	pg_assert_same(array(true, true), $got['eleventh'], 'asked without counting, or counted');
}

function test_address_and_return_pages_write_through_the_shared_functions()
{
	foreach (array(
		'update_address_book.php' => array('pg_address_book_check($liveform, $pg_controls, $user_id,', 'pg_address_book_save($liveform, $pg_controls, $user_id,'),
		'remove_recipient.php'    => array('pg_address_book_delete($id, $user_id)'),
		'order_return.php'        => array('pg_return_customer_limited($user_id)', 'pg_return_customer_request(', 'pg_return_customer_move(')) as $page => $calls) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $page);

		foreach ($calls as $call) {
			pg_assert_contains($call, $source, $page);
		}

		pg_assert_same(0, preg_match('/(INSERT INTO|UPDATE|DELETE FROM) address_book|pg_return_(create|move)\(/', $source), $page . ' keeps no writer of its own');
	}
}
