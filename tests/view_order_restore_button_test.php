<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order screen's Restore Order button on a cancelled order. It was built
 * inside the branch that draws the shipping cards, so a cancelled order
 * without a shipping address (a download, a gift card, a counter sale) had
 * no way back to complete on the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Only a cancelled order gets the button, and it posts the restore.
function test_view_order_restore_button_only_for_cancelled()
{
	$button = pg_order_view_restore_button('cancelled');

	pg_assert_contains('name="submit_restore_order" value="restore"', $button, 'restore button');
	pg_assert_contains('data-confirm-content="', $button, 'asks first');

	pg_assert_true(strpos($button, 'taken from the stock again') === false, 'nothing put back: no stock sentence');

	$button = pg_order_view_restore_button('cancelled', 5);
	pg_assert_contains(h(lang(array('string' => '{var:1} units are taken from the stock again, as far as it holds.', 'vars' => array(5)))), $button, 'names the units taken again');

	$button = pg_order_view_restore_button('cancelled', 1);
	pg_assert_contains(h(lang('1 unit is taken from the stock again, as far as it holds.')), $button, 'one unit');

	foreach (array('complete', 'exported', 'incomplete', '') as $status) {
		pg_assert_same('', pg_order_view_restore_button($status), $status . ': no restore button');
	}
}

// Event places are named as the stock is, and a shortage by its figures.
function test_view_order_restore_button_event_places()
{
	$family = array('label' => 'Harvest <day> 3 May 2030 10:00', 'asked' => 4, 'free' => 1);
	$talk = array('label' => 'Talk 4 May 2030 18:00', 'asked' => 1, 'free' => 6);

	pg_assert_same('', pg_order_view_restore_places_text(array()), 'no places: nothing said');
	pg_assert_same(lang('1 event place is taken again, if it is still free.'), pg_order_view_restore_places_text(array($talk)), 'one place');
	pg_assert_same('5 event places are taken again, as far as they are free.', pg_order_view_restore_places_text(array(array('free' => 4) + $family, $talk)), 'all free: no figures');
	pg_assert_same('Event places: 4 asked, 1 free now.', pg_order_view_restore_places_text(array($family)), 'short on the only date');
	pg_assert_same('5 event places are taken again, as far as they are free. Harvest <day> 3 May 2030 10:00: 4 asked, 1 free now.', pg_order_view_restore_places_text(array($family, $talk)), 'short on one of two dates');
	pg_assert_same('Event places: 4 asked, 0 free now.', pg_order_view_restore_places_text(array(array('free' => 0) + $family)), 'none free');

	$button = pg_order_view_restore_button('cancelled', 5, false, 0, '', pg_order_view_restore_places_text(array($family, $talk)));
	pg_assert_contains('units are taken from the stock again, as far as it holds. 5 event places', $button, 'after the stock');
	pg_assert_contains('Harvest &lt;day&gt;', $button, 'escaped');
}

// The notice after a restore tells only what was missing.
function test_view_order_restore_notice_event_places()
{
	$family = array('label' => 'Harvest <day> 3 May 2030 10:00', 'asked' => 4, 'free' => 1);
	$talk = array('label' => 'Talk 4 May 2030 18:00', 'asked' => 1, 'free' => 6);
	$walk = array('label' => 'Walk 5 May 2030 9:00', 'asked' => 2, 'free' => 0);

	pg_assert_same('', pg_order_view_restore_places_text(array(), true), 'no places');
	pg_assert_same('', pg_order_view_restore_places_text(array(array('free' => 4) + $family, $talk), true), 'all were free');
	pg_assert_same('Event places: 4 asked, 1 free at the restore.', pg_order_view_restore_places_text(array($family), true), 'the only date');
	pg_assert_same('Harvest <day> 3 May 2030 10:00: 4 asked, 1 free at the restore.', pg_order_view_restore_places_text(array($family, $talk), true), 'one of two dates');
	pg_assert_same('Harvest <day> 3 May 2030 10:00: 4 asked, 1 free at the restore. Walk 5 May 2030 9:00: 2 asked, 0 free at the restore.', pg_order_view_restore_places_text(array($family, $talk, $walk), true), 'each short date');
}

// Read before the restore: afterwards the order's own places are taken.
function test_view_order_restore_notice_reads_before_the_restore()
{
	foreach (array('/view_order.php' => '$order_id', '/includes/workspace/changes.php' => '(int) $record[\'id\']') as $file => $id) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap' . $file);
		$read = strpos($source, '$restored_places = pg_order_view_restore_places_text(pg_order_view_restore_places(' . $id . '), true);');
		$restore = strpos($source, 'if (!pg_order_restore_cancelled(' . $id . ',');
		$preorder = strrpos($source, 'pg_preorder_restore_notice($restored_over)');
		$said = strrpos($source, '$restored_places)');

		pg_assert_true(($read !== false) && ($restore !== false) && ($read < $restore), $file . ' reads the places before the restore');
		pg_assert_true(($preorder !== false) && ($said > $preorder), $file . ' says them after the pre-order limit');
	}
}

// The screen builds the button after the shipping branch and its else, so an
// order with no shipping address gets it too.
function test_view_order_restore_button_outside_shipping_branch()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');

	$call = strpos($source, '$output_restore_button = pg_order_view_restore_button($status, $order_stock_returned ? pg_order_stock_again_units($id) : 0, $order_restore_refused ? pg_order_restore_refused_text($id) : false, $order_subscriptions_stopped, $order_preorder_over, $order_event_places);');
	$no_ship_to = strpos($source, '// else a real ship to does not exist');
	$currency = strpos($source, '// if multi currency is enabled, output miscellaneous fieldset with currency information');

	pg_assert_true($call !== false, 'the screen builds the button with the helper');
	pg_assert_true(($no_ship_to !== false) && ($currency !== false), 'markers');
	pg_assert_true(($call > $no_ship_to) && ($call < $currency), 'built after both branches of the shipping cards');
	pg_assert_same(1, substr_count($source, 'name="submit_restore_order"') + substr_count($source, 'pg_order_view_restore_button('), 'one place builds it');
}
