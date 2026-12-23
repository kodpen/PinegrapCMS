<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the special offer code box of the classic Shopping Cart and
 * Express Order handlers (shopping_cart.php, express_order.php). A typed
 * code that was not found, or whose offers did not run, emptied the box and
 * was written to the order as an empty code, so a typo took off the code
 * that was already applied and its discount with it. A refused code now
 * leaves the order's code as it was and puts it back in the box, the way
 * the designer cart (cart_action.php) does.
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

// Both refusals (not found, not running) mark the code refused instead of
// emptying it.
function test_cart_offer_code_refusal_keeps_the_code()
{
	foreach (array('shopping_cart.php', 'express_order.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(2, substr_count($source, '$special_offer_code_refused = true;'), $file . ': both refusals marked');
		pg_assert_true(strpos($source, "\$liveform->set('special_offer_code', '');") === false, $file . ': box no longer emptied');
		pg_assert_true(strpos($source, "\$special_offer_code = '';") === false, $file . ': code no longer emptied');
	}
}

// The order's code is written only for a code that is kept; a refused one
// reads the stored code back into the box, and only a kept code can set the
// affiliate.
function test_cart_offer_code_written_only_when_kept()
{
	foreach (array('shopping_cart.php', 'express_order.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		$guard  = strpos($source, 'if ($special_offer_code_refused) {');
		$read   = strpos($source, 'SELECT special_offer_code FROM orders WHERE id = ?');
		$else   = ($guard !== false) ? strpos($source, '} else {', $guard) : false;
		$update = strpos($source, "special_offer_code = ?\n");

		pg_assert_true($guard !== false, $file . ': refusal guard present');
		pg_assert_true(($read !== false) && ($read > $guard) && ($read < $else), $file . ': stored code read back on refusal');
		pg_assert_true(($update !== false) && ($update > $else), $file . ': code written only in the kept branch');
		pg_assert_contains("\$liveform->set('special_offer_code', \$stored_code_row ? (string) \$stored_code_row['special_offer_code'] : '');", $source, $file . ': stored code back in the box');
		pg_assert_contains('if ((AFFILIATE_PROGRAM == TRUE) && !$special_offer_code_refused) {', $source, $file . ': affiliate only for a kept code');
	}
}

// The designer cart (cart_action.php) took a code whose offers do not run
// today (disabled, before the start date, past the end date) as applied: it
// wrote it over the code already on the order, said "Coupon … applied." and
// the checkout then stopped on "not available at this time". A code is kept
// only when one of its offers runs, as the classic cart decides.
function test_designer_cart_refuses_a_code_whose_offers_do_not_run()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/cart_action.php');

	$start  = strpos($source, "\$code !== null && (isset(\$_POST['submit_special_offer_code'])");
	$check  = ($start !== false) ? strpos($source, 'pg_special_offer_code_running($code)', $start) : false;
	$update = ($start !== false) ? strpos($source, "db(\"UPDATE orders SET special_offer_code = '\" . e(\$code) . \"' WHERE id = '\$oid'\");", $start) : false;

	pg_assert_true($start !== false, 'coupon branch present');
	pg_assert_true($check !== false, 'the running check is asked');
	pg_assert_true(($check !== false) && ($update !== false) && ($check < $update), 'asked before the code is written');
}
