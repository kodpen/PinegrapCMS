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

require_once(__DIR__ . '/helpers/source_reader.php');

// Only a cancelled order gets the button, and it posts the restore.
function test_view_order_restore_button_only_for_cancelled()
{
	$button = pg_order_view_restore_button('cancelled');

	pg_assert_contains('name="submit_restore_order" value="restore"', $button, 'restore button');
	pg_assert_contains('data-confirm-content="', $button, 'asks first');

	pg_assert_contains('to complete?"', $button, 'nothing to say: the question alone');

	$button = pg_order_view_restore_button('cancelled', false, array(array('text' => 'Lamp <5 W>: 3 asked.'), array('text' => 'Second.')));
	pg_assert_contains('to complete? Lamp &lt;5 W&gt;: 3 asked. Second."', $button, 'the sentences in their order, escaped');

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
	$restore = pg_test_function_source('pg_order_restore_cancelled_locked');
	$read = strpos($restore, '$found = pg_order_restore_preview($order_id);');
	pg_assert_true(($read !== false) && ($read < strpos($restore, 'db(pg_order_restore_sql(')), 'the restore reads what it meets first');

	$screen = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');
	pg_assert_contains("pg_order_restore_cancelled(\$order_id, 'complete', \$restore_refusal, \$restore_found)", $screen);
	pg_assert_contains('pg_order_restore_sentences($order_id, $restore_found, true, $user)', $screen, 'the answer');
	pg_assert_contains('pg_order_restore_sentences($id, pg_order_restore_preview($id))', $screen, 'the question');

	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/workspace/changes.php');
	$read = strpos($source, '$restored_places = pg_order_view_restore_places_text(pg_order_view_restore_places((int) $record[\'id\']), true);');
	pg_assert_true(($read !== false) && ($read < strpos($source, 'if (!pg_order_restore_cancelled((int) $record[\'id\'],')), 'the Workspace reads the places before the restore');
}

// The screen builds the button after the shipping branch and its else, so an
// order with no shipping address gets it too.
function test_view_order_restore_button_outside_shipping_branch()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');

	$call = strpos($source, '$output_restore_button = pg_order_view_restore_button($status, $order_restore_refused ? pg_order_restore_refused_text($id) : false,');
	$no_ship_to = strpos($source, '// else a real ship to does not exist');
	$currency = strpos($source, '// if multi currency is enabled, output miscellaneous fieldset with currency information');

	pg_assert_true($call !== false, 'the screen builds the button with the helper');
	pg_assert_true(($no_ship_to !== false) && ($currency !== false), 'markers');
	pg_assert_true(($call > $no_ship_to) && ($call < $currency), 'built after both branches of the shipping cards');
	pg_assert_same(1, substr_count($source, 'name="submit_restore_order"') + substr_count($source, 'pg_order_view_restore_button('), 'one place builds it');
}

// The cancel window reads the order's subscriptions on an order that is not
// cancelled, where the restore's sentences and their modules are not loaded.
function test_view_order_cancel_window_loads_its_module()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');
	$call = strpos($source, '$cancel_subscriptions_switch = pg_order_subscriptions_switch(');
	$load = strpos($source, "require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_subscriptions.php');");

	pg_assert_true(($call !== false) && ($load !== false) && ($load < $call) && ($call - $load < 300), 'loaded right before it');
}
