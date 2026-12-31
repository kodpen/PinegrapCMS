<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which ERP account a contact number stands for (includes/fn/contact_account.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

$contact_account = PG_FUNCTIONS_DIR . '/includes/fn/contact_account.php';

if (is_file($contact_account)) {
	require_once($contact_account);
}

function _contact_account_told($state, $id, array $accounts = array(), $repair = false)
{
	return array('state' => $state, 'id' => $id, 'accounts' => $accounts, 'repair' => $repair);
}

function test_contact_account_the_card_names_it()
{
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(5 => 100), 500), 'however old it is');
	pg_assert_same(_contact_account_told('theirs', 5), pg_contact_account_told(5, array(4 => 900, 5 => 100, 6 => 900), 500), 'whatever else carries the number');
}

function test_contact_account_the_day_of_the_number_tells()
{
	pg_assert_same(_contact_account_told('theirs', 5, array(), true), pg_contact_account_told(0, array(5 => 501), 500), 'newer: theirs, the card is repaired');
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(0, array(5 => 500), 500), 'as old as the day: the earlier holder\'s');
	pg_assert_same(_contact_account_told('theirs', 6, array(), true), pg_contact_account_told(0, array(5 => 100, 6 => 900), 500), 'one of each');
	pg_assert_same(_contact_account_told('undecided', 0, array(6, 7)), pg_contact_account_told(0, array(5 => 100, 6 => 900, 7 => 901), 500), 'two newer: nobody chooses');
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(9, array(5 => 100), 500), 'a card naming an account of another number is silent');
}

function test_contact_account_without_a_day_nobody_guesses()
{
	pg_assert_same(_contact_account_told('undecided', 0, array(5)), pg_contact_account_told(0, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('undecided', 0, array(5)), pg_contact_account_told(9, array(5 => 100), 0));
	pg_assert_same(_contact_account_told('none', 0), pg_contact_account_told(0, array(), 0), 'no account at all');
}

// The last line of the link decides the day, when it is of this number.
function test_contact_account_day()
{
	pg_assert_same(100, pg_contact_account_day(100, 7, array()));
	pg_assert_same(300, pg_contact_account_day(100, 7, array(array('created_at' => '200', 'after_json' => '{"contact_id":"8"}'), array('created_at' => '300', 'after_json' => '{"contact_id":"7"}'))));
	pg_assert_same(100, pg_contact_account_day(100, 7, array(array('created_at' => '300', 'after_json' => '{"contact_id":"7"}'), array('created_at' => '400', 'after_json' => ''))), 'let go since');
	pg_assert_same(100, pg_contact_account_day(100, 7, array(array('created_at' => '300', 'after_json' => 'x'))));
}
