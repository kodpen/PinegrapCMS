<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a stock location closed to sale (stock_locations.closed_to_sale,
 * includes/fn/stock_locations_closed.php): the total counts the open
 * locations only, nothing that sells takes units there, the default location
 * and a pickup place cannot be closed, and every place that reads the rows
 * of product_stock is listed.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_put_back_note.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/commerce_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

function stock_closed_test_locations()
{
	return array(
		array('id' => 7, 'name' => 'Warehouse', 'address' => '', 'enabled' => 1, 'is_default' => 1, 'sort_order' => 1, 'closed_to_sale' => 0),
		array('id' => 3, 'name' => 'Repairs', 'address' => '', 'enabled' => 1, 'is_default' => 0, 'sort_order' => 2, 'closed_to_sale' => 1),
		array('id' => 9, 'name' => 'Store', 'address' => '', 'enabled' => 1, 'is_default' => 0, 'sort_order' => 3, 'closed_to_sale' => 0),
	);
}

function stock_closed_test_source($relative)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
}

function stock_closed_test_function($relative, $name)
{
	$source = stock_closed_test_source($relative);
	$start = strpos($source, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . '() is in ' . $relative);

	return substr($source, (int) $start, (int) strpos($source, "\n}\n", (int) $start) - (int) $start);
}

function test_stock_closed_total_counts_open_locations_only()
{
	$rows = array(7 => 10, 3 => 4, 9 => 1);
	$plan = pg_stock_plan($rows, 7, -2, array(3));

	pg_assert_same(11, $plan['total_before'], 'the closed units are not in the total');
	pg_assert_same(9, $plan['total'], 'a change at an open location moves it');

	$plan = pg_stock_plan($rows, 3, 5, array(3));
	pg_assert_same(9, $plan['after'], 'units are added at the closed location');
	pg_assert_same(11, $plan['total'], 'and the total stays');
	pg_assert_same('not_enough', pg_stock_plan($rows, 3, -5, array(3))['error'], 'never below 0 there either');
	pg_assert_true(pg_stock_plan(array(7 => PG_STOCK_QUANTITY_MAX, 3 => 0), 3, 5, array(3))['ok'], 'a full total does not stop a closed shelf');

	pg_assert_same(15, pg_stock_plan($rows, 7, 0)['total'], 'none closed: the sum of every location, as before');
}

function test_stock_closed_transfer_over_the_line_moves_the_total()
{
	$rows = array(7 => 10, 3 => 4);
	$out = pg_stock_plan($rows, 3, -4, array(3));
	$in = pg_stock_plan($out['rows'], 7, 4, array(3));

	pg_assert_same(array(10, 10, 14), array($out['total_before'], $out['total'], $in['total']), 'repaired goods are for sale again');

	$moved = function ($after) {
		return array('from' => array('total_before' => 10), 'to' => array('total' => $after));
	};
	$vars = function ($after) {
		return array(pg_format_number(10, 0), pg_format_number($after, 0));
	};

	pg_assert_same(lang(array('string' => '{var:1} units of {var:2} were moved.', 'vars' => array(4, 'A&amp;B')))
		. ' ' . h(lang(array('string' => 'They are for sale again: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars(14)))),
		pg_stock_transfer_notice_html(4, 'A&B', $moved(14)));
	pg_assert_same(lang(array('string' => '{var:1} units of {var:2} were moved.', 'vars' => array(4, 'Mug'))),
		pg_stock_transfer_notice_html(4, 'Mug', $moved(10)), 'two open ones say nothing more');

	// One unit: "1 unit … was moved. It is …".
	pg_assert_same(lang(array('string' => '{var:1} unit of {var:2} was moved.', 'vars' => array(1, 'Mug')))
		. ' ' . h(lang(array('string' => 'It is for sale again: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars(11)))),
		pg_stock_transfer_notice_html(1, 'Mug', $moved(11)));
	pg_assert_same(lang(array('string' => '{var:1} unit of {var:2} was moved.', 'vars' => array(1, 'Mug')))
		. ' ' . h(lang(array('string' => 'It is no longer for sale: the product\'s stock went from {var:1} to {var:2}.', 'vars' => $vars(9)))),
		pg_stock_transfer_notice_html(1, 'Mug', $moved(9)));

	$transfer = stock_closed_test_function('includes/fn/stock_moves.php', 'pg_stock_transfer');
	$served = strpos($transfer, 'pg_stock_waiting_serve($product_id,');
	$announced = strpos($transfer, "pg_product_stock_changed(\$product_id, \$before, (int) \$given['total'], 'transfer'");
	pg_assert_true(($served !== false) && ($served > strrpos($transfer, 'db("COMMIT")')) && ($announced > $served),
		'after the commit waiting orders are served first, then what is left is announced');
	pg_assert_same(1, substr_count($transfer, 'pg_product_stock_changed('), 'once');
	pg_assert_contains("if ((int) \$given['total'] !== \$before) {", $transfer, 'only when the total is another than before');
}

function test_stock_closed_waiting_orders_come_first_and_take_nothing_there()
{
	$plan = stock_closed_test_function('includes/fn/stock_waiting.php', 'pg_stock_waiting_plan_now');
	$left_out = strpos($plan, 'array_diff_key($available, array_flip(pg_stock_closed_ids($locations)))');
	pg_assert_true(($left_out !== false) && ($left_out < strpos($plan, 'return pg_stock_waiting_plan($lines, $available);')), 'a closed location has nothing for a waiting order');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');
	$line = array('owed' => 2, 'location_id' => 3);
	pg_assert_same(array(), pg_stock_waiting_plan(array($line), array_diff_key(array(7 => 5, 3 => 5), array_flip(pg_stock_closed_ids(stock_closed_test_locations())))),
		'an order whose location was closed since takes neither there nor elsewhere');

	$set = stock_closed_test_function('includes/fn/stock_locations_closed.php', 'pg_stock_location_set_closed');
	$served = strpos($set, 'pg_stock_closed_serve_waiting($held);');
	pg_assert_true(($served > strpos($set, 'db_q("COMMIT")')) && ($served < strpos($set, 'pg_stock_closed_announce(')), 'opening a location serves the waiting orders before the announcement');
}

function test_stock_closed_what_may_lower_a_closed_location()
{
	$may = array_values(array_filter(pg_stock_reasons(), 'pg_stock_reason_lowers_closed'));
	sort($may);

	pg_assert_same(array('bulk_edit', 'count', 'import', 'panel', 'return', 'transfer'), $may, 'no order, scan, sale, marketplace or program');

	$change = stock_closed_test_function('includes/fn/stock_locations.php', 'pg_stock_change');
	$hold = strpos($change, '$closed = pg_stock_closed_hold();');
	pg_assert_true(($hold !== false) && ($hold > strpos($change, 'START TRANSACTION')) && ($hold < strpos($change, 'FOR UPDATE')),
		'which locations are closed is held inside the transaction, before any stock row is locked');
	pg_assert_contains("array('sells' => true)", stock_closed_test_function('includes/fn/stock_sales.php', 'pg_stock_sale_take'), 'an order takes none whatever its reason');

	$apply = stock_closed_test_function('includes/erp/stock_counts.php', 'erp_stock_count_apply');
	pg_assert_true(strpos($apply, 'pg_stock_closed_hold()') < strpos($apply, 'INNER JOIN products p'), 'a count holds it before the products too');
}

function test_stock_closed_is_never_the_default_nor_an_orders_location()
{
	$locations = stock_closed_test_locations();

	pg_assert_same(7, pg_stock_pick_order_location($locations, 3, array()), 'an order stored at a location closed since takes from the default');
	pg_assert_same(9, pg_stock_pick_order_location($locations, 0, array(3, 9)), 'a method on a closed one is passed over');

	$locations[0]['is_default'] = 0;
	$locations[1]['is_default'] = 1;
	pg_assert_same(7, pg_stock_pick_default($locations), 'one closed is not the default whatever its mark');
	pg_assert_same(array(3), pg_stock_closed_ids($locations));
	pg_assert_same(array(), pg_stock_closed_ids(array(array('id' => 3))), 'rows without the column are open');
}

function test_stock_closed_pickup_place()
{
	$locations = stock_closed_test_locations();

	pg_assert_same(null, pg_stock_pickup_location_of(3, $locations), 'the checkout offers no pickup there');
	pg_assert_same('Repairs', pg_stock_pickup_location_of(3, $locations, false)['name'], 'a placed order still names it');

	pg_assert_false(strpos(pg_stock_pickup_location_options($locations, 9), 'Repairs') !== false, 'the form does not offer it');
	pg_assert_contains('value="3" selected', pg_stock_pickup_location_options($locations, 3), 'a stored one is shown');
	pg_assert_contains('Repairs', pg_stock_pickup_closed_text(3, $locations), 'and said');
	pg_assert_same('', pg_stock_pickup_closed_text(9, $locations));
	pg_assert_contains("\$errors['stock_location_id'] = h(\$closed_place);", stock_closed_test_source('includes/forms/shipping_method_form.php'), 'a posted one is refused');
}

function test_stock_closed_settings_plan()
{
	$locations = stock_closed_test_locations();
	$posted = function (array $more) {
		return $more + array(
			'name' => array(7 => 'Warehouse', 3 => 'Repairs', 9 => 'Store'),
			'enabled' => array(7 => '1', 3 => '1', 9 => '1'),
			'order' => array(7 => '1', 3 => '2', 9 => '3'),
			'default' => '7',
			'closed' => array(3 => '1'),
		);
	};

	pg_assert_same(array(), pg_stock_locations_save_plan($posted(array()), $locations)['closed'], 'nothing changed');
	pg_assert_same(array(3 => 0), pg_stock_locations_save_plan($posted(array('closed' => array())), $locations)['closed'], 'opened');
	pg_assert_same(array(), pg_stock_locations_save_plan($posted(array('closed' => null)), $locations)['closed'], 'a card without the switch opens nothing');

	$plan = pg_stock_locations_save_plan($posted(array('closed' => array(3 => '1', 9 => '1'))), $locations);
	pg_assert_same(array(9 => 1), $plan['closed'], 'closed');

	$plan = pg_stock_locations_save_plan($posted(array('closed' => array(3 => '1', 9 => '1'))), $locations, array(9 => array('Collect')));
	pg_assert_same(array('stock_location_closed[9]' => 'method_closed'), $plan['errors'], 'a pickup place is refused');

	$plan = pg_stock_locations_save_plan($posted(array('closed' => array(3 => '1', 7 => '1'))), $locations);
	pg_assert_same(array('stock_location_closed[7]' => 'default_closed'), $plan['errors'], 'so is the default');

	$plan = pg_stock_locations_save_plan($posted(array('default' => '3')), $locations);
	pg_assert_same(array('stock_location_closed[3]' => 'default_closed'), $plan['errors'], 'a closed one does not become the default');

	$plan = pg_stock_locations_save_plan($posted(array('default' => '3', 'closed' => array(7 => '1'))), $locations);
	pg_assert_same(array(array(), array(7 => 1, 3 => 0), 3), array($plan['errors'], $plan['closed'], $plan['default']), 'the two may trade places in one save');

	$plan = pg_stock_locations_save_plan(array('default' => '3'), $locations);
	pg_assert_same(array('stock_location_default' => 'default_closed'), $plan['errors'], 'also when its row was not posted');

	pg_assert_contains("'stock_location_closed' => 1", stock_closed_test_source('includes/settings/registry.php'), 'the list the card posts is named');
}

function test_stock_closed_refusals_name_what_stands_in_the_way()
{
	pg_assert_same('default', pg_stock_close_refusal(7, 7, array(7 => array('Collect'))));
	pg_assert_same('method', pg_stock_close_refusal(9, 7, array(9 => array('Collect'))));
	pg_assert_same('', pg_stock_close_refusal(3, 7, array(9 => array('Collect'))));

	$text = pg_stock_close_refusal_text('method', 'Store', array('a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7'));
	pg_assert_contains('Store', $text);
	pg_assert_contains('a5', $text);
	pg_assert_false(strpos($text, 'a6') !== false, 'five are named, the rest counted');
}

function test_stock_closed_recount_and_announcement()
{
	$set = stock_closed_test_function('includes/fn/stock_locations_closed.php', 'pg_stock_location_set_closed');

	pg_assert_true(strpos($set, 'ORDER BY id FOR UPDATE') < strpos($set, 'pg_stock_recount($batch)'), 'the locations are locked before the totals are counted');
	pg_assert_true(strpos($set, 'pg_config_text_save(') < strpos($set, 'db_q("COMMIT")'), 'what is left to announce is kept in the same transaction');
	pg_assert_true(strpos($set, 'pg_stock_closed_announce(') > strpos($set, 'db_q("COMMIT")'), 'and announced after it');

	$value = pg_stock_closed_announce_value('panel', true, 120);
	pg_assert_same(array('source' => 'panel', 'closed' => true, 'after' => 120), pg_stock_closed_announce_read($value));
	pg_assert_same(null, pg_stock_closed_announce_read(''));

	pg_assert_same(9, pg_stock_closed_total_before(5, 4, true), 'closed: the units were in the total before');
	pg_assert_same(5, pg_stock_closed_total_before(9, 4, false), 'opened: they were not');
	pg_assert_contains('pg_stock_closed_announce_waiting(', stock_closed_test_source('job.php'), 'the general job goes on with the rest');
}

function test_stock_closed_put_back_note()
{
	$locations = stock_closed_test_locations();
	$places = pg_stock_put_back_places(array(array('order_number' => '1001', 'order_date' => 5, 'stock_location_id' => 3)), $locations);
	pg_assert_same(array(3), $places['locations'], 'units back on a closed shelf are told');

	$move = array('ref' => '1001', 'location_id' => 3, 'product_id' => 20, 'units' => 2, 'name' => 'MUG', 'short_description' => 'Mug');
	$notes = pg_stock_put_back_notes_of(array($move), $places['orders'], $locations);
	pg_assert_same('location_closed', $notes[0]['reason']);
	pg_assert_contains('Repairs', pg_stock_put_back_note_text($notes[0]));

	$locations[1]['enabled'] = 0;
	pg_assert_same('location_closed', pg_stock_put_back_notes_of(array($move), $places['orders'], $locations)[0]['reason'], 'turned off as well: closed is what matters');
}

function test_stock_closed_tracking_off_says_what_is_no_longer_kept()
{
	pg_stock_closed_forgotten();
	pg_assert_same('', pg_stock_closed_forgotten_text());

	pg_stock_closed_forgotten('Repairs', 4);
	pg_stock_closed_forgotten('Repairs', 3);
	pg_stock_closed_forgotten('Returns', 2);
	$text = pg_stock_closed_forgotten_text();
	pg_assert_contains('Repairs (7), Returns (2)', $text, 'one sentence, added up over the products of the save');
	pg_assert_same('', pg_stock_closed_forgotten_text(), 'said once');

	$sync = stock_closed_test_function('includes/fn/stock_locations.php', 'pg_stock_tracking_sync');
	pg_assert_true(strpos($sync, 'pg_stock_closed_forgotten($row') < strpos($sync, 'DELETE product_stock'), 'read before the rows go');

	foreach (array('edit_product.php', 'edit_products.php', 'import_products.php', 'includes/explorer/handle_products_bulk.php', 'includes/api/resources/products.php', 'includes/workspace/changes.php') as $relative) {
		pg_assert_contains('pg_stock_closed_forgotten_text()', stock_closed_test_source($relative), $relative . ' says it');
	}
}

function test_stock_closed_workspace_change_says_why_it_is_refused()
{
	$write = stock_closed_test_function('includes/workspace/product_reach_fields.php', 'ws_pf_write_stock');
	$closed = strpos($write, "if (\$done['status'] === 'closed') {");
	pg_assert_true(($closed !== false) && ($closed < strpos($write, "\$done['status'] !== 'ok'")), 'a closed location is named, not a quantity too large');
	pg_assert_contains('pg_stock_closed_take_text(', $write);
}

function test_stock_closed_words_on_count_and_card()
{
	pg_assert_contains('Repairs', erp_stock_count_locations_text(stock_closed_test_locations()), 'a count says to leave the closed shelf out');
	pg_assert_false(strpos(erp_stock_count_locations_text(array(array('id' => 7, 'name' => 'A', 'is_default' => 1), array('id' => 9, 'name' => 'Repairs', 'is_default' => 0))), 'Repairs') !== false, 'none closed: the text as before');
	pg_assert_same(pg_commerce_fold_stock(true, true, 3, 0), pg_commerce_fold_stock(true, true, 3, 0, 0));
	pg_assert_true(pg_commerce_fold_stock(true, true, 3, 0)['line'] !== pg_commerce_fold_stock(true, true, 3, 0, 1)['line']);
	pg_assert_contains('Mağaza', pg_order_restore_stock_line('1001', 0, 2, 'Mağaza'), 'a restore names the closed location its units stay at');
}

/**
 * Every file whose code names the table product_stock, comments left out.
 * What is for sale is products.inventory_quantity, or a location's units
 * through pg_stock_quantity_at(); a file that adds the rows up by itself
 * would offer the units of a closed location. A new one goes through those,
 * or is added here with what it reads the rows for.
 */
function test_stock_closed_source_pin_of_every_row_reader()
{
	$reviewed = array(
		// The writer and the one sum (pg_stock_sum_sql()).
		'includes/fn/stock_locations.php'        => true,
		// What is at one location: the products to count again and to announce.
		'includes/fn/stock_locations_closed.php' => true,
		// The closed locations alone, for what the stock is worth.
		'includes/fn/stock_closed_report.php'    => true,
		// What is still at a location; the Transfer dialog's products.
		'includes/fn/stock_moves.php'            => true,
		// The export, one column a location.
		'includes/fn/stock_location_screens.php' => true,
		// Whether units put back are still at the location.
		'includes/fn/stock_put_back_note.php'    => true,
		// What one order can take, at the open places alone; the products kept
		// at a location, for the marketplaces' queue.
		'includes/fn/stock_web.php'              => true,
		'includes/api/outbound/connectors/base.php' => true,
		// GET /inventory, units by location beside the total.
		'includes/api/resources/inventory.php'   => true,
		// A deleted product's rows; the import's before and after picture.
		'product_builder.php'                    => true,
		'import_products_f.php'                  => true,
		// The rows an import locks before it writes them, none is counted.
		'includes/fn/product_import_run.php'     => true,
		// The rows a make locks; what it can use is the default location's units,
		// none while that one is closed.
		'includes/erp/makes.php'                 => true,
		// What lies elsewhere than the units a supplier feed writes, the closed
		// locations left out.
		'includes/fn/stock_supplier_held.php'    => true,
		// What a supplier feed's figure is compared with: the default location's
		// units, which is never a closed one.
		'includes/fn/supplier_feed_sync.php'     => true,
		// The table's own step, its baseline list.
		'includes/migrations/2026.11.0.php'      => true,
		'install/index.php'                      => true,
	);
	$found = array();
	$root = str_replace('\\', '/', PG_FUNCTIONS_DIR);

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', $file->getPathname());

		if ((substr($path, -4) !== '.php') || (strpos($path, '/vendor/') !== false) || (strpos($path, '/data/') !== false)) {
			continue;
		}

		$source = (string) file_get_contents($path);

		if (strpos($source, 'product_stock') === false) {
			continue;
		}

		foreach (token_get_all($source) as $token) {
			if (is_array($token) && in_array($token[0], array(T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE), true)
				&& preg_match('/(?<![\w$])product_stock(?!\w)/', $token[1])) {
				$found[substr($path, strlen($root) + 1)] = true;
				break;
			}
		}
	}

	ksort($found);
	ksort($reviewed);
	pg_assert_same(array_keys($reviewed), array_keys($found), 'a new reader of the rows asks products.inventory_quantity or pg_stock_quantity_at()');

	pg_assert_contains('pg_stock_closed_ids(pg_stock_locations())', stock_closed_test_function('includes/fn/stock_sales.php', 'pg_stock_quantity_at'),
		'the reader every sale counts with gives none at a closed location');

	// Who counts units for sale at a location reads them there.
	pg_assert_contains('pg_stock_closed_ids(pg_stock_locations())', stock_closed_test_function('includes/fn/stock_sales.php', 'pg_stock_quantities_at'),
		'the reader of a list too');
	pg_assert_contains('pg_stock_quantities_at(', stock_closed_test_source('includes/local_sale.php'), 'the counter sale');

	foreach (array('includes/fn/ecommerce.php', 'includes/fn/bundles.php', 'includes/fn/stock_holds.php') as $relative) {
		pg_assert_contains('pg_stock_quantity_at(', stock_closed_test_source($relative), $relative);
	}

	// And who reads the total has no reader of its own.
	foreach (array('includes/erp/stock_plan.php', 'includes/erp/stock_levels.php', 'includes/api/outbound/orders.php', 'includes/fn/widgets_catalog.php', 'includes/fn/stock_notify.php') as $relative) {
		pg_assert_false(strpos(stock_closed_test_source($relative), 'pg_stock_rows(') !== false, $relative . ' reads the total');
	}
}
