<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * While an order page is drawn the answers of its reads are kept
 * (pg_db_keeping() in includes/fn/core.php), and a write drops them only when
 * it goes through the db helpers. This test follows the calls from each kept
 * draw through the product's files and refuses a statement handed to mysqli
 * itself, unless it only reads. It also refuses work that writes stock, money,
 * a code's use, a gift card or a held seat while answers are kept: such a
 * function runs whole inside pg_db_not_keeping(). What it cannot see is in
 * docs/memory/core/pg-db-keeping.md.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/kept_draw_calls.php');

// Every place that calls pg_db_keeping(), and the functions its draw starts
// in. A place added here follows the rule of docs/memory/core/pg-db-keeping.md.
function db_kept_raw_writes_places()
{
	return array(
		'get_express_order.php' => array('get_express_order_content'),
		'get_shopping_cart.php' => array('get_shopping_cart_content'),
		'includes/fn/market_cart.php' => array('_render_system_widget_shopping_cart', '_render_system_widget_express_order', '_render_system_widget_shipping_method'),
		'includes/fn/ecommerce.php' => array('pg_product_shipping_zones_keep', 'pg_product_shipping_zone_ids', 'validate_product_for_destination'),
		'includes/fn/shipping_forced_methods.php' => array('pg_shipping_refused_names'),
	);
}

// What is not followed: these end the drawing, or draw another page.
function db_kept_raw_writes_stops()
{
	return array(
		'output_error', 'error', 'pg_error_panel_screen', // the request ends
		'get_page_content', // a page of its own, for a mail
		'pg_order_under_payment_io', // names the work that runs inside pg_order_under_payment()
	);
}

// Functions that hand mysqli a statement they are given, and why each may.
function db_kept_raw_writes_doors()
{
	return array(
		'pg_record_file_rows' => 'its callers give it a SELECT',
	);
}

// The work a draw can reach that writes stock, money, a code's use, a gift
// card or a held seat, with the way there.
function db_kept_raw_writes_unkept()
{
	return array(
		'pg_order_under_payment' => 'pg_order_under_payment_bill() < pg_express_order_tax_pass(), pg_checkout_exempt_write()',
		'pg_order_complete_from_payment' => 'pg_order_under_payment()',
		'pg_stock_hold_release' => 'each cart and express order page as it starts',
		'pg_storefront_payment_return' => 'storefront_payment_return.php, which draws its page afterwards',
		'pg_credit_checkout_sync' => 'the express order pages',
		'pg_order_gift_cards_refresh' => 'the storefront API\'s checkout, which draws no page',
		'pg_cart_link_reset_billing' => 'pg_cart_link_open() < retrieve_order(), _eo_restore_cart_from_reference_code()',
		'pg_cart_take_ended_gift_cards' => 'pg_cart_ended_look() < check_quantity()',
		'pg_base_move_order_cards_rate' => 'pg_order_card_rate_for()',
		'pg_base_move_catalogue_cart' => 'pg_market_cart_point() < pg_market_cart_sync()',
		'_eo_hosted_card_html' => 'the express order pages',
	);
}

function db_kept_raw_writes_reached()
{
	static $reached = null;

	if ($reached === null) {
		$reached = kept_draw_reached(PG_FUNCTIONS_DIR, array_merge(...array_values(db_kept_raw_writes_places())), db_kept_raw_writes_stops());
	}

	return $reached;
}

function db_kept_raw_writes_path($reached, $name)
{
	$path = array($name);

	for ($by = reset($reached[$name])['by']; $by !== ''; $by = reset($reached[$by])['by']) {
		$path[] = $by;
	}

	return implode(' < ', $path);
}

function test_db_kept_draws_keep_nothing_while_stock_or_money_is_written()
{
	$reached = db_kept_raw_writes_reached();
	$tables = array('stock_holds', 'stock_moves', 'stock_locations', 'products', 'gift_cards', 'applied_gift_cards', 'key_codes',
		'remaining_reservation_spots', 'bookings', 'event_tickets', 'subscriptions', 'subscription_events', 'iyzipay_3ds_state');
	$faults = array();

	foreach ($reached as $name => $files) {
		foreach ($files as $function) {
			if (!$function['unkept'] && ($written = array_intersect($function['writes'], $tables))) {
				$faults[] = implode(', ', $written) . ': ' . db_kept_raw_writes_path($reached, $name);
			}
		}
	}

	pg_assert_same(array(), $faults, 'written while answers are kept: run the function whole inside pg_db_not_keeping()');

	$named = array_merge(...array_map(function ($file) {
		return array_keys(array_filter(kept_draw_functions($file), function ($function) { return $function['unkept']; }));
	}, array_filter(array_values(kept_draw_sources(PG_FUNCTIONS_DIR)), function ($source) { return strpos($source, 'pg_db_not_keeping(') !== false; })));

	foreach (db_kept_raw_writes_unkept() as $name => $way) {
		pg_assert_true(in_array($name, $named, true), $name . '() runs whole inside pg_db_not_keeping(): a draw reaches it by ' . $way);
	}

	$listed = array_keys(db_kept_raw_writes_unkept());
	sort($listed);
	sort($named);
	pg_assert_same($listed, $named, 'the functions that run so are the ones named here');
}

function test_db_kept_draws_write_through_the_helpers()
{
	$reached = db_kept_raw_writes_reached();
	$doors = db_kept_raw_writes_doors();
	$faults = array();
	$met = array();

	foreach ($reached as $name => $files) {
		foreach ($files as $file => $function) {
			foreach ($function['raw'] as $raw) {
				if (($raw['kind'] === 'read') || (($raw['kind'] === 'unknown') && ($function['drops'] || isset($doors[$name])))) {
					$met[$name] = true;
					continue;
				}

				$faults[] = $file . ':' . $raw['line'] . ' (' . $raw['kind'] . ') ' . db_kept_raw_writes_path($reached, $name);
			}
		}
	}

	pg_assert_same(array(), $faults, 'use db(), db_q() or a db_*() helper: a kept answer would outlive this write');

	foreach (array('pg_db_run', 'db_q', 'get_best_offer_id', 'log_activity', 'apply_offers_to_cart', 'update_order_item_taxes') as $name) {
		pg_assert_true(!empty($reached[$name]), 'a draw reaches ' . $name . '()');
	}

	foreach (array_keys($doors) as $name) {
		pg_assert_true(isset($met[$name]), $name . '() is still such a door');
	}
}

function test_db_kept_draws_are_all_named_here()
{
	$places = array();

	foreach (kept_draw_sources(PG_FUNCTIONS_DIR) as $file => $source) {
		if (($file !== 'includes/fn/core.php') && (preg_match('/^[^*\n]*(?<![\w(])pg_db_keeping\(\s*(function|\$)/m', $source) === 1)) {
			$places[] = $file;
		}
	}

	sort($places);
	$named = array_keys(db_kept_raw_writes_places());
	sort($named);
	pg_assert_same($named, $places, 'the places that keep reads');

	// pg_market_cart_drawn() is given its draw: the widgets it is called with.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	pg_assert_same(3, preg_match_all('/pg_market_cart_drawn\(function \(\)[^{]*\{\s*return (\w+)\(/', $source, $found), 'the drawn widgets');
	pg_assert_same(3, substr_count($source, 'pg_market_cart_drawn('), 'no other draw in designer.php');
	pg_assert_same(db_kept_raw_writes_places()['includes/fn/market_cart.php'], $found[1], 'their names');
}

function test_db_kept_draw_reader_tells_a_write_from_a_read()
{
	$functions = kept_draw_functions('<?php
		function reads() { $query = "SELECT a FROM b"; return mysqli_query(db::$con, $query); }
		function writes() { $query = "SELECT a FROM b"; mysqli_query(db::$con, $query); $query = "
			UPDATE b SET a = 1"; mysqli_query(db::$con, $query); }
		function direct($id) { @mysqli_query(db::$con, "DELETE FROM b WHERE id = $id"); }
		function method() { db::$con->query(\'INSERT INTO b VALUES (1)\'); $form->prepare($content); }
		function joined($id) { mysqli_query(db::$con, "REPLACE INTO b VALUES (" . $id . ")"); }
		function given($query) { pg_db_kept_drop($query); return mysqli_query(db::$con, $query); }
		function &calls() { $all = array_map("pg_one_row", $rows); Helper(function () { inner_call(); }); return $all; }
		function unkept($id) { return pg_db_not_keeping(function () use ($id) { db("UPDATE stock_holds SET a = 1"); }); }
		function partly($id) { return pg_db_not_keeping(function () { one(); }) + two(); }
		// function none() { mysqli_query(db::$con, "DELETE FROM b"); }
	');
	$kinds = array();

	foreach ($functions as $name => $function) {
		$kinds[$name] = array_column($function['raw'], 'kind');
	}

	pg_assert_same(array('reads' => array('read'), 'writes' => array('write', 'write'), 'direct' => array('write'), 'method' => array('write'),
		'joined' => array('write'), 'given' => array('unknown'), 'calls' => array(), 'unkept' => array(), 'partly' => array()), $kinds, 'each statement');
	pg_assert_same(array('array_map', 'pg_one_row', 'helper', 'inner_call'), $functions['calls']['calls'], 'the calls, a name handed on too');
	pg_assert_true($functions['given']['drops'] && !$functions['reads']['drops'], 'which one drops the kept answers');
	pg_assert_same(array(true, false, false), array($functions['unkept']['unkept'], $functions['partly']['unkept'], $functions['reads']['unkept']), 'which one runs whole with nothing kept');
	pg_assert_same(array(array('stock_holds'), array('b')), array($functions['unkept']['writes'], $functions['writes']['writes']), 'the tables written');
}
