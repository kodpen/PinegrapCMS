<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks what a shop still owes (pg_shop_part_open()) on a site given as JSON
 * in the first argument, and prints the answers as JSON: shop_on, rows
 * (table => list of rows, on SQLite) and missing (tables not there yet). A
 * process of its own, because a site is made of constants.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

$site = json_decode((string) $argv[1], true);
$queries = array();
$database = new PDO('sqlite::memory:');
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ECOMMERCE', (bool) $site['shop_on']);
define('ERP_ENABLED', !empty($site['erp_on']) ? 1 : 0);
define('CALENDARS', true);
define('FORMS', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');

foreach (array('orders' => 'status TEXT', 'order_returns' => 'status TEXT', 'order_withdrawals' => 'status TEXT', 'subscriptions' => 'status TEXT', 'shipping_tracking_numbers' => 'number TEXT', 'gift_cards' => 'user_id INTEGER') as $table => $column) {
	$database->exec("CREATE TABLE " . $table . " (id INTEGER PRIMARY KEY, " . $column . ")");

	foreach ((array) ($site['rows'][$table] ?? array()) as $value) {
		$database->prepare("INSERT INTO " . $table . " (" . strtok($column, ' ') . ") VALUES (?)")->execute(array($value));
	}
}

function lang($text) { return is_array($text) ? strtr($text['string'], array('{var:1}' => ((array) $text['vars'])[0])) : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function pg_schema_has($table, $column = '') { global $site; return !in_array($table, (array) ($site['missing'] ?? array()), true); }
function pg_returns_ready() { return pg_schema_has('order_returns'); }
function pg_subscriptions_ready() { return pg_schema_has('subscriptions'); }
function pg_shipment_rows_ready() { return pg_schema_has('shipping_tracking_numbers'); }
function pg_credit_ready() { return pg_schema_has('gift_cards'); }
function pg_pick_waves_ready() { return true; }
function pg_order_to_ship_menu_count() { return array('count' => 2, 'oldest' => 0); }
function output_error($text) { throw new Exception($text); }

function db_value($sql)
{
	global $database, $queries;
	$queries[] = $sql;
	$value = $database->query($sql)->fetchColumn();

	return ($value === false) ? '' : $value;
}

define('PG_API_ENTRY', true);

require PG_FUNCTIONS_DIR . '/includes/fn/shop_switch.php';
require PG_FUNCTIONS_DIR . '/includes/api/scopes.php';

$open = array();
$refused = array();

foreach (array('orders', 'returns', 'subscriptions', 'parcels', 'credit', 'products') as $part) {
	$open[$part] = pg_shop_part_open($part);
	pg_shop_part_open($part);

	try {
		pg_shop_part_refuse($part);
	} catch (Exception $refusal) {
		$refused[] = $part;
	}
}

$asked = count($queries);
$counter = pg_shop_part_open('counter');
$counter_asked = count($queries) - $asked;
$scopes = array();

foreach (array('orders:read', 'orders:write', 'products:read', 'storefront:cart', 'customers:addresses') as $scope) {
	$scopes[$scope] = array(api_scope_module_off($scope, api_scope_shop_open($scope), true) === '',
		in_array($scope, api_owner_scopes(array('id' => 7, 'role' => 2, 'manage_ecommerce' => '')), true),
		in_array($scope, api_owner_scopes(array('id' => 8, 'role' => 3, 'manage_ecommerce' => '', 'manage_contacts' => '1', 'manage_forms' => '', 'manage_emails' => '', 'manage_calendars' => '', 'manage_visitors' => '')), true));
}

$shut = array();

foreach (array('orders.create', 'orders.ship', 'orders.refund.record', 'returns.update', 'cart_quotes.create') as $id) {
	$shut[$id] = api_route_shop_shut(array('id' => $id, 'scope' => 'orders:write'));
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shop_owed.php';

echo json_encode(array(
	'open'    => $open,
	'refused' => $refused,
	'asked'   => $asked,
	'counter' => $counter,
	'counter_asked' => $counter_asked,
	'scopes'  => $scopes,
	'shut'    => $shut,
	'read_shut' => api_route_shop_shut(array('id' => 'orders.list', 'scope' => 'orders:read')),
	'menu'    => ECOMMERCE ? null : pg_shop_owed_menu_row('', ''),
	'queries' => array_values(array_unique($queries)),
));
