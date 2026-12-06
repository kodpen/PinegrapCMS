<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the offer editor's pure helpers (edit_offer_f.php) that the
 * offer screens and the dashboard read: the days an offer has left, and
 * which order-discount result carries the offer's tier ladder.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/edit_offer_f.php');

// A range that crosses the autumn clock change is 25 hours longer than its
// days; counted in seconds and rounded up it read one day too many.
function test_offer_days_left_across_a_clock_change()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	try {
		pg_assert_same(10, _pg_offer_days_left('2026-10-30', '2026-10-20'), 'autumn change (25 October)');
		pg_assert_same(10, _pg_offer_days_left('2026-04-02', '2026-03-23'), 'spring change (29 March)');
		pg_assert_same(1, _pg_offer_days_left('2026-10-26', '2026-10-25'), 'the day of the change');
		pg_assert_same(0, _pg_offer_days_left('2026-10-20', '2026-10-30'), 'ended');
	} finally {
		date_default_timezone_set($zone);
	}
}

function _offer_screens_action($type, $unit, $value)
{
	return array('id' => 0, 'type' => $type, 'unit' => $unit, 'value' => $value, 'tiers' => array());
}

// An amount discount listed before the tiered percent one took the ladder:
// the percent row read as a flat rate and the next save dropped the ladder.
function test_offer_ladder_goes_to_the_percent_order_discount()
{
	$tiers = array(array('min' => 10000, 'percent' => 5), array('min' => 25000, 'percent' => 10));
	$actions = _pg_offer_actions_with_tiers(array(
		_offer_screens_action('discount product', 'percent', 20),
		_offer_screens_action('discount order', 'amount', 5000),
		_offer_screens_action('discount order', 'percent', 5),
		_offer_screens_action('discount order', 'percent', 7)), $tiers);

	pg_assert_same(array(), $actions[0]['tiers'], 'a product discount');
	pg_assert_same(array(), $actions[1]['tiers'], 'the amount discount');
	pg_assert_same($tiers, $actions[2]['tiers'], 'the first percent discount');
	pg_assert_same(array(), $actions[3]['tiers'], 'one ladder per offer');
	pg_assert_same($tiers, _pg_offer_action_tiers($actions), 'saved back as it was read');
}

function test_offer_ladder_without_a_percent_order_discount_is_not_given()
{
	$actions = array(_offer_screens_action('discount order', 'amount', 5000));
	pg_assert_same($actions, _pg_offer_actions_with_tiers($actions, array(array('min' => 0, 'percent' => 5))));
	pg_assert_same($actions, _pg_offer_actions_with_tiers($actions, array()));
}
