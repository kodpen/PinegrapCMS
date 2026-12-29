<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The write of a marketplace order, copied into this namespace over stand-ins
 * of what it reads and writes, which note the steps it takes. Not a test
 * file: tests/marketplace_preorder_day_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_marketplace_preorder_day;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

class db
{
	public static $con = null;
	public static $id = 0;
}

class run
{
	public static $stage = 'open';
	public static $steps = array();
}

function e($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }

// The order is 9, its lines 101 and 102.
function db($sql)
{
	if (strpos($sql, 'INSERT INTO orders ') !== false) {
		db::$id = 9;
	} elseif (strpos($sql, 'INSERT INTO order_items ') !== false) {
		db::$id = max(100, db::$id) + 1;
	}

	return true;
}

function mysqli_insert_id($con) { return db::$id; }
function mp_order_match_product($account, $line) { return array('id' => $line['product'], 'name' => $line['code'], 'inventory' => 1, 'inventory_quantity' => 0); }
function mp_order_contact($customer, $billing) { return 0; }
function mp_order_stage($account, $package) { return run::$stage; }
function mp_order_ship_to($order_id, $package) { return 5; }
function mp_order_number() { return '1001'; }
function mp_order_tax($customer, $billing) { return array(); }
function mp_provider_name($provider) { return $provider; }
function mp_order_take_stock($matched, $order_ref = '') { run::$steps[] = array('take', array_column($matched, 'order_item_id')); }
function pg_order_charged_for($currency, $date) { return null; }
function pg_schema_has($table, $column = '') { return false; }
function generate_order_reference_code() { return 'R'; }
function pg_order_tax_write($order_id, $tax) {}
function pg_order_tax_settle($order_id) {}
function pg_order_line_title_ready() { return false; }
function pg_order_line_titles_keep($order_id) {}
function pg_order_proof_line_mark_sql($product_id) { return ''; }
function pg_order_proof_notify_staff($order_id) {}
function pg_stock_oversold_warn($order_id, $user, $order_number) {}
function pg_lead_became($what, $contact_id, $order_id, $at) {}
function log_activity($text, $user = '') {}
function create_notification($values) {}
function pg_order_complete_money_text($total, $symbol, $base) { return ''; }
function pg_order_money_symbol($order) { return ''; }
function pg_preorder_today() { return '2026-12-29'; }
function pg_preorder_line_store($order_item_id, $product_id, $today) { run::$steps[] = array('store', $order_item_id, $product_id, $today); return ''; }
function pg_page_cache_order_sold($order_id, array $lines) { run::$steps[] = array('sold', $order_id, $lines); return false; }

eval('namespace ' . __NAMESPACE__ . '; ' . \pg_test_function_source('mp_order_write'));

// The steps of an import whose package stands at this stage.
function write($stage)
{
	run::$stage = $stage;
	run::$steps = array();
	db::$id = 0;

	$person = array_fill_keys(array('first_name', 'last_name', 'email', 'company', 'phone', 'address_1', 'address_2', 'city', 'state', 'zip', 'country'), '');
	$line = array('code' => 'A', 'name' => 'A', 'quantity' => 2, 'price' => 1000, 'tax' => 0, 'discount' => 0, 'product' => 41);

	mp_order_write(array('id' => 4, 'provider' => 'n11'), array(
		'remote_order_id' => 'T1',
		'currency'        => 'TRY',
		'placed_at'       => 1000,
		'customer'        => $person,
		'billing'         => $person,
		'lines'           => array($line, array('code' => 'B', 'quantity' => 1, 'product' => 45) + $line),
	), 3);

	return run::$steps;
}
