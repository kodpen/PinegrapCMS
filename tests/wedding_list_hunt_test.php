<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Presents sent to somebody else from a designed shop: the recipient's name
 * in the pick list of the product page and the order form, and whose billing
 * address the express order takes at its first view.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_own_recipient.php');

// The value a browser posts for the chosen option is the name as it was
// typed: escaped twice, it opened a second recipient for the same person.
function test_wedding_list_recipient_name_is_escaped_once()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('initialized_recipients' => true, 'recipients' => array("Ayşe & Tom's")));

	$html = pg_civ_recipient_options_html(get_recipient_options(false));
	$classic = get_recipient_options();

	$_SESSION = $session;

	pg_assert_true(preg_match('/<option value="([^"]*Tom[^"]*)">([^<]*)</u', $html, $match) === 1, 'the recipient is listed');
	pg_assert_same("Ayşe & Tom's", html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), 'the value posted');
	pg_assert_same("Ayşe & Tom's", html_entity_decode($match[2], ENT_QUOTES, 'UTF-8'), 'the name read');
	pg_assert_true(isset($classic[h("Ayşe & Tom's")]), 'the classic select prints its options as they are');
}

// Both designed lists escape what they are given.
function test_wedding_list_designed_lists_ask_for_plain_names()
{
	foreach (array('widgets_catalog', 'widgets_order_form') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php');

		pg_assert_true(strpos($source, 'get_recipient_options(false)') !== false, $file);
		pg_assert_false(strpos($source, 'get_recipient_options()') !== false, $file . ' takes no escaped names');
	}
}

function test_wedding_list_billing_starts_as_the_shoppers_own_address_only()
{
	pg_assert_same('1', _eo_same_as_shipping_start(array(), array('myself')), 'the shopper buys for themselves');
	pg_assert_same('1', _eo_same_as_shipping_start(array(), array('')), 'a shop with one recipient names none');
	pg_assert_same('', _eo_same_as_shipping_start(array(), array('Ayşe & Tom')), 'a present: the couple does not pay');
	pg_assert_same('', _eo_same_as_shipping_start(array('billing_address_1' => 'Lane 7'), array('myself')), 'the order has a billing address');
	pg_assert_same('1', _eo_same_as_shipping_start(array(), array()), 'nothing is shipped: the box is not drawn');
}
