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
