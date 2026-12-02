<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card surcharge on the express order widget
 * (_eo_render_widget_js(), includes/fn/widgets_express_order.php):
 * submit_order() adds it only when the card pays, so the shown total and the
 * surcharge row follow the payment method picked.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function express_order_surcharge_method_test_js($recipients)
{
	return _eo_render_widget_js(7, 'eo_form', !empty($recipients), $recipients, '/', array(
		'shipping_drawn' => 0,
		'shipping'       => 0,
		'total'          => 2754,
	));
}

// A change of payment method redraws the total and the surcharge row, on a
// cart with recipients and on one with nothing to ship.
function test_express_order_surcharge_follows_payment_method()
{
	foreach (array(array(array('id' => 3)), array()) as $recipients) {
		$js = express_order_surcharge_method_test_js($recipients);
		$return_at = strpos($js, 'if (!RIDS.length) return;');

		$listener = strpos($js, "e.target.name === 'payment_method') showTotalForMethod();");
		pg_assert_true($listener !== false && $listener < $return_at, 'a method change redraws the total before the no-recipient return');
		pg_assert_true(strpos($js, "value === 'Credit/Debit Card'") !== false, 'the card is the method that pays the surcharge');
		pg_assert_true(strpos($js, ".pg-eo-surcharge-row") !== false, 'the surcharge row is hidden for another method');
		pg_assert_true(strpos($js, 'formatCost((card ? TOTAL_CARD : TOTAL_BASE) / 100 * moneyRate())') !== false, 'the total without the surcharge for another method');
	}
}

// The live tax answer and a shipping pick move both figures the method
// toggle shows.
function test_express_order_surcharge_figures_follow_totals()
{
	$js = express_order_surcharge_method_test_js(array(array('id' => 3)));

	pg_assert_true(strpos($js, 'TOTAL_BASE = json.total;') !== false, 'the live tax answer');
	pg_assert_true(strpos($js, 'TOTAL_BASE = base;') !== false, 'a shipping pick');
	pg_assert_true(strpos($js, 'TOTAL_CARD = cents;') !== false, 'a shipping pick with the surcharge');
}
