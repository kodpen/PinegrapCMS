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

// The editor's script as text: its rows are drawn in the browser, so a test
// reads the source the way the other screen tests do.
function _offer_screens_editor_js()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/offer_editor.js');
}

// "The customer is new" counts days back from today (registered in the last
// N days, pg_offer_customer_conditions_met()); the row said "at least N
// days", which reads as registered N days ago or longer.
function test_offer_new_customer_days_read_as_the_last_days()
{
	$js = _offer_screens_editor_js();
	pg_assert_true((bool) preg_match('/data-days-label>\' \+ esc\(L\.inTheLast\)/', $js), 'the days box is labelled "in the last"');
	pg_assert_contains("'inTheLast'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_offer.php'), 'the label is handed to the script');
}

// The tier button draws a plus icon before its label; a label that starts
// with "+" as well read "+ + tier".
function test_offer_tier_button_shows_one_plus()
{
	pg_assert_contains("icon('bi-plus-lg') + ' ' + esc(L.addTier)", _offer_screens_editor_js(), 'the button keeps its icon');
	pg_assert_true((bool) preg_match("/'addTier'\s*=> lang\('Add tier'\)/", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_offer.php')), 'the label has no plus of its own');
}

// Array.map() hands the index as a second argument, which groupLabel() reads
// as "full": the summary named the first group short and every later one by
// its whole path ("Donations / All Product Groups › Downloads").
function test_offer_summary_names_every_group_short()
{
	pg_assert_true(strpos(_offer_screens_editor_js(), '.map(groupLabel)') === false, 'groupLabel is not handed to map() as it is');
}

// An offer on a group reaches the products placed in that group itself; a
// category holding only variant sets has none, and the editor said "everything
// in" it.
function test_offer_group_reach_counts_own_products_and_those_below()
{
	// 1 Shop > 2 Shirts > 3 a variant set; 4 stands alone.
	$parents = array(1 => 0, 2 => 1, 3 => 2, 4 => 0);
	$links = array(
		array('product_group' => 3, 'product' => 10),
		array('product_group' => '3', 'product' => '11'),
		array('product_group' => 2, 'product' => 11),
		array('product_group' => 2, 'product' => 12),
		array('product_group' => 4, 'product' => 13),
		array('product_group' => 9, 'product' => 14),
	);
	$reach = _pg_offer_group_reach($parents, $links);

	pg_assert_same(array('own' => 0, 'below' => 3), $reach[1], 'products of every level under it, each once');
	pg_assert_same(array('own' => 2, 'below' => 1), $reach[2], 'one of its own is not counted below too');
	pg_assert_same(array('own' => 2, 'below' => 0), $reach[3]);
	pg_assert_same(array('own' => 1, 'below' => 0), $reach[4]);
	pg_assert_same(4, count($reach), 'a group that is gone is left out');

	// Two groups that name each other as parent do not loop.
	pg_assert_same(array('own' => 0, 'below' => 1), _pg_offer_group_reach(array(1 => 2, 2 => 1), array(array('product_group' => 2, 'product' => 5)))[1]);
}
