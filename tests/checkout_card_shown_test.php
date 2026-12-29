<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a gift card or store credit gives at the checkout against what the
 * page showed (includes/fn/order_checks.php): more than shown sends the
 * shopper back, whatever the total due. The page posts what it showed; one
 * that does not is read by what the server drew last for the order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php');

function test_checkout_card_shown_more_than_the_page_showed()
{
	// 50.00 shown, 54.13 to give as the tax came in; what was shown passes.
	pg_assert_true(pg_checkout_cards_over_shown(5413, 5000));
	pg_assert_false(pg_checkout_cards_over_shown(5413, 5413));
	pg_assert_false(pg_checkout_cards_over_shown(5000, 5413), 'less than shown goes through');
	pg_assert_true(pg_checkout_cards_over_shown(5001, 5000), 'one minor unit');
	pg_assert_true(pg_checkout_cards_over_shown(500, 0), 'a card the page counted nothing from');
	pg_assert_false(pg_checkout_cards_over_shown(0, 0));
	pg_assert_false(pg_checkout_cards_over_shown(5413, null), 'nothing known of what was shown');
}

function test_checkout_card_shown_read_from_the_page_or_the_session()
{
	$kept = array('order_id' => 7, 'cents' => 5000);

	pg_assert_same(5413, pg_checkout_cards_shown_read('54.13', $kept, 7), 'the page first');
	pg_assert_same(1999, pg_checkout_cards_shown_read('19.99', null, 7), 'no minor unit lost to the float');
	pg_assert_same(0, pg_checkout_cards_shown_read('0.00', $kept, 7));

	foreach (array(null, '', 'x', '-5', array('54.13')) as $posted) {
		pg_assert_same(5000, pg_checkout_cards_shown_read($posted, $kept, 7), 'no figure posted');
		pg_assert_same(null, pg_checkout_cards_shown_read($posted, $kept, 8), 'another order');
		pg_assert_same(null, pg_checkout_cards_shown_read($posted, null, 7));
	}
}

function test_checkout_card_shown_field_keeps_what_it_draws()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('order_id' => 7));

	pg_assert_same('<input type="hidden" name="gift_card_discount_shown" value="54.13">', pg_checkout_cards_shown_field(7, 5413.0));
	pg_assert_same(5413, pg_checkout_cards_shown_read(null, $_SESSION['ecommerce']['gift_card_discount_shown'], 7));

	if ($session === null) {
		unset($_SESSION);
	} else {
		$_SESSION = $session;
	}
}

// Read from the source: every checkout page posts it, the live totals keep it
// up, and the submit asks it whatever is left to pay.
function test_checkout_card_shown_wired()
{
	foreach (array('get_express_order.php' => 2, 'get_order_preview.php' => 2, 'includes/fn/widgets_cart.php' => 1) as $file => $pages) {
		pg_assert_same($pages, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_checkout_cards_shown_field('), $file);
	}

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(2, substr_count($script, "input[name=\"gift_card_discount_shown\"]"), 'the live tax and the shipping picked');

	$submit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$total = strpos($submit, "mark_error('total'");
	$cards = strpos($submit, 'pg_checkout_cards_check(');
	pg_assert_true($cards && ($cards > $total) && ($cards < strpos($submit, 'pg_order_minimum_check(')), 'beside the total');
}
