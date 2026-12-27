<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Express Order post (express_order.php) names and updates: the
 * offer of a code that does not apply yet, a refused quick add, the
 * customer's own saved address. The page needs a database, so its pieces are
 * cut from the source and run, or read.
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
require_once(__DIR__ . '/helpers/checkout_source.php');

// The page's source from $start up to $end.
function _eo_post_cut($start, $end)
{
	$source = pg_test_checkout_source('express_order.php');
	$from = strpos($source, $start);
	$to = ($from === false) ? false : strpos($source, $end, $from);
	pg_assert_true($to !== false, 'the piece has moved: ' . $start);

	return ($to === false) ? '' : substr($source, $from, $to - $from);
}

// The notice of a code whose running offers are $offers.
function _eo_post_notice($offers)
{
	$liveform = new class {
		public $notice = '';
		public function add_notice($text) { $this->notice = $text; }
	};
	$current_date = date('Y-m-d');
	$special_offer_code_label = 'Offer Code';
	$shopping_cart_label = 'Order';
	eval(_eo_post_cut('$descriptions = array();', '// record that a notice has been displayed'));

	return $liveform->notice;
}

function _eo_post_offer($code, $description)
{
	return array('code' => $code, 'description' => $description, 'status' => 'enabled', 'start_date' => '2000-01-01', 'end_date' => '2099-12-31');
}

function test_express_order_notice_names_an_offer_without_a_message_by_its_code()
{
	pg_assert_contains('(NOMSG)', _eo_post_notice(array(_eo_post_offer('NOMSG', ''))), 'no message: the code');
	pg_assert_contains('(10% off)', _eo_post_notice(array(_eo_post_offer('X1', '10% off'), _eo_post_offer('X1', '10% OFF'))), 'a message is kept, once');
	pg_assert_contains('(10% off, X1)', _eo_post_notice(array(_eo_post_offer('X1', '10% off'), _eo_post_offer('X1', ''))), 'both');
	pg_assert_contains('(A&amp;B)', _eo_post_notice(array(_eo_post_offer('A&B', ''))), 'escaped');

	pg_assert_contains('offers.code,', _eo_post_cut('// get offers for the code that the customer entered', 'WHERE offers.code'), 'the query reads the code');
}

// The refusal as the page marks it: the sentence and whether it has a heading.
function _eo_post_refusal($name, $short_description)
{
	$liveform = new class {
		public $marked = array();
		public function mark_error($field, $text, $heading = true) { $this->marked = array($field, $text, $heading); }
	};
	$piece = _eo_post_cut("            // else the product is not available, so add error\n", '        // else product was not found');
	$body = substr($piece, strpos($piece, "} else {\n") + 9);
	$body = substr($body, 0, strrpos($body, '}'));
	eval($body);

	return $liveform->marked;
}

function test_express_order_refused_quick_add_names_the_product_as_the_store_does()
{
	$sentence = function ($name) {
		return lang(array('string' => 'Sorry, {var:1} is not currently available.', 'vars' => array($name)));
	};

	pg_assert_same(array('quick_add_product_id', $sentence('Green Chair &amp; Desk'), false), _eo_post_refusal('20G', 'Green Chair & Desk'), 'no SKU, no heading');
	pg_assert_same(array('quick_add_product_id', $sentence('20G'), false), _eo_post_refusal('20G', ''), 'the SKU stands in');
}

function test_express_order_updates_the_customers_own_address_of_another_language()
{
	$lookup = _eo_post_cut('// Try to find an existing recipient in address book', '// A present sent to somebody else');

	pg_assert_contains("pg_account_saved_address((int) USER_ID, (string) \$recipient['ship_to_name'])", $lookup);
	pg_assert_contains("/includes/fn/cart_sign_in.php'", $lookup, 'its module is loaded');
	pg_assert_false(strpos($lookup, 'FROM address_book') !== false, 'no lookup of its own');
}

// A ticked box leaves no session value: the page reads it without a warning.
function test_express_order_contact_update_without_a_session_value()
{
	$source = pg_test_checkout_source('express_order.php');
	pg_assert_same(1, preg_match('/if \((!USER_LOGGED_IN or \$ghost or .*update_contact.*)\) \{\n/', $source, $found), 'the condition has moved');

	$had = isset($_SESSION) ? $_SESSION : null;
	$warnings = array();
	set_error_handler(function ($level, $text) use (&$warnings) {
		$warnings[] = $text;
		return true;
	});
	$ghost = false;
	$names_nobody = false;
	$ask = 'return (' . str_replace('USER_LOGGED_IN', 'true', $found[1]) . ');';
	$_SESSION = array();
	$ticked = eval($ask);
	$_SESSION = array('software' => array('update_contact' => false));
	$cleared = eval($ask);
	restore_error_handler();

	if ($had === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $had;
	}

	pg_assert_same(array(), $warnings, 'nothing is written to the log');
	pg_assert_same(true, $ticked, 'a ticked box updates the contact');
	pg_assert_same(false, $cleared, 'a cleared one does not');
}
