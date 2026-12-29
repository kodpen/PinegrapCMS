<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Google Merchant Center as marketplace_queue_run.php plays it: the real
 * connector (connectors/merchant_center.php), with its one call answered by
 * $merchant_answers (product id => HTTP status, 200 when not named) and the
 * catalogue's prices and feed settings left out. Loaded by the scenarios.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$merchant_answers = array();

// The attributes of a product are played below; how its listings stand is not
// asked.
file_put_contents($dir . '/connectors/merchant_center.php', str_replace(
	array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_meanings.php');", "'listing_status'   => 'mp_merchant_center_listing_status'"), '',
	(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/connectors/merchant_center.php')));

foreach (array('price', 'enabled', 'out_of_stock', 'inventory', 'backorder') as $column) {
	db("ALTER TABLE products ADD COLUMN " . $column . " INT DEFAULT 1");
}

require_once(__DIR__ . '/function_text.php');
eval(pg_test_function_text('includes/fn/merchant_center_push.php', 'pg_merchant_push_verdict'));

// The stored credentials are what a scenario wrote, not encrypted.
function decode_ssl_keys($cipher, $iv) { return (string) base64_decode($cipher); }

function pg_merchant_state() { return array('supplement' => 'accounts/7/dataSources/1', 'account' => '7'); }
function pg_product_feed_settings() { return array('market_id' => 0); }
function pg_product_feed_market($market_id) { return null; }
function pg_stock_web_sql($table, $use) { return $table . '.inventory_quantity'; }
function pg_preorder_select_sql($table) { return ''; }
function pg_product_content_ready() { return false; }
function pg_products_meanings_google($ids) { return array(); }
function pg_product_preorder_ready() { return false; }
function pg_preorder_today() { return '2026-12-01'; }
function pg_product_feed_preorder_date($product, $today) { return ''; }

function pg_merchant_push_item($product) { return array('id' => $product['id']); }
function pg_merchant_push_input($item) { return array('offerId' => (string) $item['id'], 'productAttributes' => array('availability' => 'IN_STOCK')); }

function pg_merchant_call($connection_id, $method, $path, $body = null)
{
	global $merchant_answers, $told;

	$status = $merchant_answers[(int) $body['offerId']] ?? ($merchant_answers['all'] ?? 200);
	$told[] = $body['offerId'] . ':' . $status;

	return array('ok' => $status === 200, 'status' => $status, 'data' => array(), 'error' => ($status === 200) ? '' : 'HTTP ' . $status);
}

// One account with products 1 to $count, each with a change waiting.
function merchant_shop($count)
{
	db("INSERT INTO marketplace_accounts (id, provider, name, credentials, push_stock, pull_orders) VALUES (1, 'merchant_center', 'Google', '"
		. base64_encode(json_encode(array('connection_id' => 3, 'account' => '7', 'country' => 'TR'))) . ":iv', 1, 0)");

	for ($id = 1; $id <= $count; $id++) {
		db("INSERT INTO products (id, inventory_quantity) VALUES (" . $id . ", 5)");
		db("INSERT INTO marketplace_product_map (account_id, product_id, remote_code) VALUES (1, " . $id . ", '" . $id . "')");
		db("INSERT INTO marketplace_sync_queue (account_id, product_id) VALUES (1, " . $id . ")");
	}
}
