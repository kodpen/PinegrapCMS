<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name a signed-in buyer's shipping address starts with when
 * the address book has none (includes/fn/cart_sign_in.php): the account's
 * contact's, for the buyer's own recipient alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

function _can_account()
{
	return array('first_name' => 'Zeynep', 'last_name' => 'Örnek');
}

function test_checkout_account_name_fills_the_own_recipient()
{
	$own = array('first_name' => '', 'last_name' => '');
	pg_assert_same(_can_account(), pg_checkout_account_name('myself', $own, array(), _can_account()));
	pg_assert_same(_can_account(), pg_checkout_account_name('kendime', $own, null, _can_account()), 'the word of another language');
	pg_assert_same(array('first_name' => 'Zeynep', 'last_name' => ''), pg_checkout_account_name('myself', $own, array(), array('first_name' => ' Zeynep ', 'last_name' => null)), 'a contact with a first name alone');
}

function test_checkout_account_name_gives_way()
{
	$own = array('first_name' => '', 'last_name' => '');
	pg_assert_same(null, pg_checkout_account_name('Ayşe', $own, array(), _can_account()), 'an order for somebody else');
	pg_assert_same(null, pg_checkout_account_name('myself', array('first_name' => 'Ali', 'last_name' => ''), array(), _can_account()), 'one name is there: never a pair of two people');
	pg_assert_same(null, pg_checkout_account_name('myself', array('first_name' => '', 'last_name' => 'Veli'), array(), _can_account()));
	pg_assert_same(null, pg_checkout_account_name('myself', $own, array('billing_first_name' => 'Ali', 'billing_last_name' => 'Veli'), _can_account()), 'the order carries another name');
	pg_assert_same(null, pg_checkout_account_name('myself', $own, array(), null), 'an account without a contact');
	pg_assert_same(null, pg_checkout_account_name('myself', $own, array(), array('first_name' => ' ', 'last_name' => '')), 'a contact without a name');
}

// The billing details of the same person do not empty the shipping name.
function test_checkout_account_name_beside_the_same_billing_name()
{
	$order = array('billing_first_name' => 'ZEYNEP ', 'billing_last_name' => 'örnek');
	pg_assert_same(_can_account(), pg_checkout_account_name('myself', array(), $order, _can_account()));
}

// Both designed shipping forms ask the one rule.
function test_checkout_account_name_is_read_by_the_designed_forms()
{
	foreach (array('widgets_shipping_address.php', 'widgets_express_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_same(1, substr_count($source, ' = pg_checkout_account_name_read($'), $file);
	}
}

// The classic pages ask it too: the shipping step as the widgets do, Express
// Order through the offer that remembers an emptied name.
function test_checkout_account_name_is_read_by_the_classic_pages()
{
	$step = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_shipping_address_and_arrival.php');
	pg_assert_same(1, substr_count($step, '$row = pg_checkout_account_name_read($row,'));
	pg_assert_true(strpos($step, 'pg_checkout_account_name_read(') < strpos($step, "assign_field_value('first_name', \$row['first_name'])"), 'before the fields are written');

	$express = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_express_order.php');
	pg_assert_same(1, substr_count($express, '$prefill = pg_checkout_account_name_offer($prefill,'));
	pg_assert_true(strpos($express, 'pg_checkout_account_name_offer(') < strpos($express, "set(\$prefix . 'first_name', \$prefill['first_name'])"), 'before the fields are written');
	pg_assert_same(1, substr_count($express, 'pg_checkout_account_name_sent('));
}

// The name as each country writes it: the family name first or alone.
function test_checkout_account_name_of_buyers_abroad()
{
	$own = array('first_name' => '', 'last_name' => '');

	foreach (array(array('Mary Ann', "O'Neill"), array('花子', '山田'), array('Jürgen', 'Groß-Müller'), array('', '山田')) as $name) {
		$contact = array('first_name' => $name[0], 'last_name' => $name[1]);
		pg_assert_same($contact, pg_checkout_account_name('myself', $own, array(), $contact), implode(' ', $name));
	}
}

// Express Order: a name offered and sent back empty is not offered again; a
// form sent before the offer, or with a name in it, changes nothing.
function test_checkout_account_name_emptied_is_not_offered_again()
{
	$before = $_SESSION ?? null;
	$row = array('first_name' => '', 'last_name' => '', 'address_1' => '1 Main St');

	foreach (array(
		'a guest\'s form before the sign-in' => array(null, '', '', null),
		'emptied'                            => array('offered', ' ', null, 'emptied'),
		'another name typed'                 => array('offered', 'Sam', '', 'offered'),
		'a family name alone'                => array('offered', '', '山田', 'offered'),
	) as $label => $case) {
		$_SESSION = array('ecommerce' => ($case[0] === null) ? array() : array('account_names' => array(7 => $case[0])));
		pg_checkout_account_name_sent(7, $case[1], $case[2]);
		pg_assert_same($case[3], $_SESSION['ecommerce']['account_names'][7] ?? null, $label);
	}

	// No database is asked: the emptied name is known before it.
	$_SESSION = array('ecommerce' => array('account_names' => array(7 => 'emptied')));
	pg_assert_same($row, pg_checkout_account_name_offer($row, 7, 'myself', 3), 'stays empty');

	// A name that is there is no offer.
	$_SESSION = array();
	$named = array('first_name' => 'Sam', 'last_name' => '');
	pg_assert_same($named, pg_checkout_account_name_offer($named, 7, 'myself', 3));
	pg_assert_same(array(), $_SESSION);

	$_SESSION = $before;
}
