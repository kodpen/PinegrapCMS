<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * While an order page is drawn the answers of its reads are kept
 * (pg_db_keeping() in includes/fn/core.php), and a write drops them only when
 * it goes through the db helpers. This test follows the calls from each kept
 * draw through the product's files and refuses a statement handed to mysqli
 * itself, unless it only reads. What it cannot see is in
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
		'includes/fn/ecommerce.php' => array('pg_product_shipping_zones_keep', 'pg_product_shipping_zone_ids'),
		'includes/fn/shipping_forced_methods.php' => array('pg_shipping_refused_names'),
	);
}

// What is not followed: these end the drawing, or draw another page.
function db_kept_raw_writes_stops()
{
	return array(
		'output_error', 'error', 'pg_error_panel_screen', // the request ends
		'get_page_content', // a page of its own, for a mail
		'pg_order_complete_from_payment', // an order found paid is completed under its lock
	);
}

// Functions that hand mysqli a statement they are given, and why each may.
function db_kept_raw_writes_doors()
{
	return array(
		'pg_record_file_rows' => 'its callers give it a SELECT',
		'pg_site_session_zone_set' => 'SET time_zone: no table is written',
	);
}

function test_db_kept_draws_write_through_the_helpers()
{
	$reached = kept_draw_reached(PG_FUNCTIONS_DIR, array_merge(...array_values(db_kept_raw_writes_places())), db_kept_raw_writes_stops());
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

				$path = array($name);

				for ($by = $function['by']; $by !== ''; $by = reset($reached[$by])['by']) {
					$path[] = $by;
				}

				$faults[] = $file . ':' . $raw['line'] . ' (' . $raw['kind'] . ') ' . implode(' < ', $path);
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
		// function none() { mysqli_query(db::$con, "DELETE FROM b"); }
	');
	$kinds = array();

	foreach ($functions as $name => $function) {
		$kinds[$name] = array_column($function['raw'], 'kind');
	}

	pg_assert_same(array('reads' => array('read'), 'writes' => array('write', 'write'), 'direct' => array('write'), 'method' => array('write'),
		'joined' => array('write'), 'given' => array('unknown'), 'calls' => array()), $kinds, 'each statement');
	pg_assert_same(array('array_map', 'pg_one_row', 'helper', 'inner_call'), $functions['calls']['calls'], 'the calls, a name handed on too');
	pg_assert_true($functions['given']['drops'] && !$functions['reads']['drops'], 'which one drops the kept answers');
}
