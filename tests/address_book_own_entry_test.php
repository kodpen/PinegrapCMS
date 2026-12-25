<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_address_book_own_left() (includes/fn/shipping.php): an order
 * sent to somebody else under the customer's own recipient ("myself") leaves
 * the customer's own address book entry as it is, on both shipping steps.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _address_book_own_name($first, $last)
{
	return array('first_name' => $first, 'last_name' => $last);
}

function test_own_entry_same_name_is_updated()
{
	$entry = _address_book_own_name('Ayşe', 'Yılmaz');

	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('Ayşe', 'Yılmaz'), $entry, null), 'a new address of the same person');
}

function test_own_entry_another_name_stays()
{
	$entry = _address_book_own_name('Ayşe', 'Yılmaz');
	$account = _address_book_own_name('Mehmet', 'Kaya');

	pg_assert_true(pg_address_book_own_left('myself', _address_book_own_name('Mehmet', 'Kaya'), $entry, $account), 'the entry decides, not the account');
	pg_assert_true(pg_address_book_own_left('myself', _address_book_own_name('Mehmet', 'Yılmaz'), $entry, null), 'another first name');
	pg_assert_true(pg_address_book_own_left('myself', _address_book_own_name('Ayşe', 'Kaya'), $entry, null), 'another last name');
	pg_assert_true(pg_address_book_own_left(' Myself ', _address_book_own_name('Mehmet', 'Kaya'), $entry, null), 'the own recipient in any case');
}

function test_own_entry_case_blanks_and_turkish_letters_do_not_count()
{
	$entry = _address_book_own_name('Ayşe', 'Yılmaz');

	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name(' AYŞE', 'YILMAZ '), $entry, null), 'capitals and blanks');
	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('ayşe', 'yilmaz'), $entry, null), 'i for ı');
	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('İPEK', 'IŞIK'), _address_book_own_name('ipek', 'ışık'), null), 'İ and I');
}

function test_own_entry_not_made_for_another_person()
{
	$account = _address_book_own_name('Ayşe', 'Yılmaz');
	$other = _address_book_own_name('Mehmet', 'Kaya');

	pg_assert_true(pg_address_book_own_left('myself', $other, null, $account), 'a name that is not the account\'s');
	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('AYŞE', 'YILMAZ '), null, $account), 'the account\'s own name');
	pg_assert_false(pg_address_book_own_left('myself', $other, null, null), 'an account without a contact');
	pg_assert_false(pg_address_book_own_left('myself', $other, null, _address_book_own_name(' ', '')), 'an account without a name');
	pg_assert_false(pg_address_book_own_left('myself', $other, null, _address_book_own_name('Ayşe', '')), 'an account with half a name');
}

function test_own_entry_without_a_name_is_filled()
{
	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('Ayşe', 'Yılmaz'), _address_book_own_name('', ''), null), 'an entry that names nobody');
	pg_assert_false(pg_address_book_own_left('myself', _address_book_own_name('Ayşe', 'Yılmaz'), _address_book_own_name('Ayşe', ''), null), 'the last name is added');
}

function test_entry_of_another_recipient_is_updated_as_before()
{
	$typed = _address_book_own_name('Mehmet', 'Kaya');

	pg_assert_false(pg_address_book_own_left('Can', $typed, _address_book_own_name('Can', 'Demir'), null), 'saved under a name');
	pg_assert_false(pg_address_book_own_left('Can', $typed, null, _address_book_own_name('Ayşe', 'Yılmaz')), 'a new recipient');
}

// Both shipping steps ask the rule for the entry, after the order's recipient
// has taken the typed address.
function test_own_entry_rule_is_asked_on_both_steps()
{
	foreach (array('shipping_address_and_arrival.php', 'express_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$asked = strpos($source, 'pg_address_book_own_left(');

		pg_assert_true($asked !== false, $file . ' asks the rule');
		pg_assert_true(strpos($source, 'UPDATE ship_tos') < $asked, $file . ' saves the recipient first');
		pg_assert_true($asked < strpos($source, 'UPDATE address_book SET'), $file . ' before the entry is changed');
		pg_assert_true($asked < strpos($source, 'INSERT INTO address_book'), $file . ' before an entry is made');
	}
}

function _address_book_own_ship_to($first, $last, $extra = array())
{
	return $extra + array('id' => 3, 'order_id' => 7, 'ship_to_name' => 'myself', 'first_name' => $first, 'last_name' => $last, 'address_1' => 'Gift Street 7');
}

function test_present_address_stands_on_the_reopened_form()
{
	$saved = _address_book_own_name('Ayşe', 'Yılmaz') + array('address_1' => 'Home Street 1');
	$present = _address_book_own_ship_to('Mehmet', 'Kaya');

	pg_assert_true(pg_ship_to_present_stands(array('order_id' => 7), $present, $saved), 'the order\'s typed address');
	pg_assert_false(pg_ship_to_present_stands(array('order_id' => 7), _address_book_own_ship_to('AYŞE', 'YILMAZ'), $saved), 'the customer\'s own');
	pg_assert_false(pg_ship_to_present_stands(array('order_id' => 7), _address_book_own_ship_to('', '', array('address_1' => '')), $saved), 'nothing typed yet');
	pg_assert_false(pg_ship_to_present_stands(array('order_id' => 7), _address_book_own_ship_to('Mehmet', 'Kaya', array('ship_to_name' => 'Can')), $saved), 'another recipient');
	pg_assert_false(pg_ship_to_present_stands(array('order_id' => 7), null, $saved), 'no such recipient');
}

function test_present_address_of_an_opened_cart_link_does_not_stand()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

	$saved = _address_book_own_name('Ayşe', 'Yılmaz') + array('address_1' => 'Home Street 1');
	$present = _address_book_own_ship_to('Mehmet', 'Kaya');
	$cart = array('order_id' => 7, 'link_addresses' => array('order_id' => 7, 'recipients' => array(3 => pg_guest_address_print($present))));

	pg_assert_false(pg_ship_to_present_stands($cart, $present, $saved), 'typed by whoever built the cart');
	pg_assert_true(pg_ship_to_present_stands($cart, _address_book_own_ship_to('Mehmet', 'Kaya', array('address_1' => 'Gift Street 8')), $saved), 'typed over it');
}

// The checkout's one rule for the start of a shipping form, with the tables replaced.
function test_present_address_goes_before_the_saved_one()
{
	// A copy of the modules, in which the read of the entry answers a fixed row.
	$root = sys_get_temp_dir() . '/pg_address_book_own_' . getmypid();
	$module = $root . '/includes/fn/cart_sign_in.php';
	mkdir($root . '/includes/fn', 0700, true);
	$copies = array('/includes/fn/shipping.php', '/includes/fn/cart_own_recipient.php');
	foreach ($copies as $copy) {
		copy(PG_FUNCTIONS_DIR . $copy, $root . $copy);
	}
	$source = str_replace('$saved = pg_account_saved_address($user_id, $ship_to_name);', '$saved = _entry();', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php'), $replaced);
	file_put_contents($module, $source);

	$code = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
$GLOBALS['ship_to'] = json_decode($argv[2], true);
function pg_list_search_fold($text) { return mb_strtolower(str_replace(array('İ', 'I', 'ı'), 'i', (string) $text), 'UTF-8'); }
function db_item($sql) { return $GLOBALS['ship_to']; }
function pg_software_languages() { return array(); }
function pg_address_text_field($name) { return null; }
function _entry() { return array('first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'address_1' => 'Home Street 1'); }
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php';
$_SESSION = array('ecommerce' => array('order_id' => 7));
$answer = pg_checkout_saved_address(3, 'myself', 9);
echo ($answer === null) ? 'order' : $answer['address_1'];
PHP;
	$run = function ($ship_to) use ($code, $root) {
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg($root) . ' ' . escapeshellarg(json_encode($ship_to)) . ' 2>&1', $out);
		return implode("\n", $out);
	};
	$present = $run(_address_book_own_ship_to('Mehmet', 'Kaya'));
	$own = $run(_address_book_own_ship_to('Ayşe', 'Yılmaz'));

	unlink($module);
	foreach ($copies as $copy) {
		unlink($root . $copy);
	}
	rmdir($root . '/includes/fn');
	rmdir($root . '/includes');
	rmdir($root);

	pg_assert_same(1, $replaced, 'the read of the entry has moved');
	pg_assert_same('order', $present, 'a present');
	pg_assert_same('Home Street 1', $own, 'the customer\'s own address');
}
