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
	pg_assert_same('none', pg_session_offer_code_step('', 12, true), 'no code');
	pg_assert_same('none', pg_session_offer_code_step('   ', 12, true), 'blank code');
	pg_assert_same('none', pg_session_offer_code_step(array('X'), 12, true), 'a list is no code');
	pg_assert_same('wait', pg_session_offer_code_step('SAVE10', 0, false), 'no order yet: kept in the session');
	pg_assert_same('write', pg_session_offer_code_step('SAVE10', 12, true), 'running offer: written');
	pg_assert_same('drop', pg_session_offer_code_step('OLD', 12, false), 'offer not running: not written over the applied code');
	pg_assert_same('write', pg_session_offer_code_step('0', 12, true), 'the code 0 is a code');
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
