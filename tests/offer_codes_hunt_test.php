<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the special offer code a link leaves in the session (?o=, an
 * affiliate's or a referral link). The designer's cart and express order
 * widgets never wrote it onto the order, so on a designer site the link's
 * offer was never applied; the classic pages wrote a code whose offers did
 * not run today over the code already applied. Every cart view now goes
 * through pg_cart_take_session_offer_code().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_session_offer_code_step()
{
	pg_assert_same('none', pg_session_offer_code_step('', 12, 'running'), 'no code');
	pg_assert_same('none', pg_session_offer_code_step('   ', 12, 'running'), 'blank code');
	pg_assert_same('none', pg_session_offer_code_step(array('X'), 12, 'running'), 'a list is no code');
	pg_assert_same('wait', pg_session_offer_code_step('SAVE10', 0, ''), 'no order yet: kept in the session');
	pg_assert_same('write', pg_session_offer_code_step('SAVE10', 12, 'running'), 'running offer: written');
	// An offer that has not begun was answered with 'drop' too: the visitor
	// with a cart lost the code of a link sent the day before.
	pg_assert_same('wait', pg_session_offer_code_step('SOON', 12, 'later'), 'offer has not begun: waits');
	pg_assert_same('drop', pg_session_offer_code_step('OLD', 12, 'ended'), 'ended offer: not written over the applied code');
	pg_assert_same('drop', pg_session_offer_code_step('NONE', 12, ''), 'a code of no offer');
	pg_assert_same('write', pg_session_offer_code_step('0', 12, 'running'), 'the code 0 is a code');
}

// Every cart view moves the session code onto the order, before the offers
// are applied, and no view writes it without asking whether it runs.
function test_every_cart_view_takes_the_session_code()
{
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$take = strpos($source, 'pg_cart_take_session_offer_code();');
		$apply = strpos($source, 'apply_offers_to_cart()');

		pg_assert_true($take !== false, $file . ': the session code is taken');
		pg_assert_true(($apply !== false) && ($take < $apply), $file . ': before the offers are applied');
		pg_assert_true(strpos($source, "SET special_offer_code = ?") === false, $file . ': no write of its own');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	foreach (array('$_pg_cart_write', '$_eo_write') as $flag) {
		$take = strpos($source, 'if (' . $flag . ') pg_cart_take_session_offer_code();');
		$apply = strpos($source, '(' . $flag . " && function_exists('apply_offers_to_cart')) ? apply_offers_to_cart()");

		pg_assert_true($take !== false, $flag . ': the widget takes the session code');
		pg_assert_true(($apply !== false) && ($take < $apply), $flag . ': before the offers are applied');
	}
}

// o[]=… or a[]=… reached trim() and stopped the page.
function test_page_reads_offer_and_affiliate_codes_as_one_value()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$guard = strpos($source, "pg_request_single_values(array('o', 'a'));");
	$trim = strpos($source, "trim(\$_GET['o'])");

	pg_assert_true($guard !== false, 'lists refused');
	pg_assert_true(($trim !== false) && ($guard < $trim), 'before the code is read');
}

// Offers that share a code and apply only the best one were told apart by
// PHP's ==: "YAZ" and "yaz" (one code to the database) were both applied
// and their discounts added up, while "10" and "1e1" (two codes) were taken
// for one and the second offer was dropped.
function test_offer_codes_same()
{
	pg_assert_true(pg_offer_codes_same('YAZ', 'yaz'), 'case');
	pg_assert_true(pg_offer_codes_same('YAZ ', 'YAZ'), 'trailing space');
	pg_assert_true(!pg_offer_codes_same('10', '1e1'), 'numeric strings are not one code');
	pg_assert_true(!pg_offer_codes_same('01', '1'), 'leading zero');
	pg_assert_true(!pg_offer_codes_same(' YAZ', 'YAZ'), 'a leading space counts');
	pg_assert_same('yaz', pg_offer_code_key('YAZ  '), 'key');
}

function test_competing_offers_compare_codes_as_the_database()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	pg_assert_same(0, substr_count($source, "(\$offer['code'] == \$previous_offer_code)"), 'no loose comparison left');
	pg_assert_same(3, substr_count($source, "pg_offer_codes_same(\$offer['code'], \$previous_offer_code)"), 'cart, best offer and product prices');
	pg_assert_same(0, substr_count($source, "\$best_offer_ids[\$offer['code']]"), 'best offer remembered by the code key');
}
