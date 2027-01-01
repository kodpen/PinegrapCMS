<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with the recipients of other people's orders
 * (includes/fn/privacy_gift_recipients.php) over an in-memory SQLite copy of
 * the order tables with the product's own functions, and prints it as JSON.
 * The functions that read or write are declared in a namespace, where
 * stand-ins take the place of the db() family; a process of its own, because
 * the test runner has the real ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgPrivacyGifts;

if (PHP_SAPI !== 'cli') {
	exit;
}

$root = dirname(dirname(__DIR__)) . '/pinegrap';

class state
{
	public static $pdo;
	public static $files = array();
}

function db($sql) { return state::$pdo->exec($sql); }
function db_items($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_values($sql) { return state::$pdo->query($sql)->fetchAll(\PDO::FETCH_COLUMN); }
function db_value($sql) { return state::$pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_sms_site_country() { return 'TR'; }
function pg_shipment_rows_ready() { return true; }
function pg_order_addresses_refunded(array $orders) { return $orders; }
function pg_shipment_label_remove_files($where) { state::$files[] = $where; }
function pg_privacy_erase_form_file_ids($where) { return array(); }

function pg_schema_has($table, $column = null)
{
	foreach (state::$pdo->query("PRAGMA table_info('" . $table . "')")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
		if (($column === null) || ($row['name'] === $column)) {
			return true;
		}
	}

	return false;
}

// The pure functions, as the product loads them.
define('PG_TEST_RUNNER', true);
require_once $root . '/functions.php';
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');

foreach (array(
	'includes/fn/privacy.php'                 => array('_pg_privacy_erase_write', 'pg_privacy_erase_set'),
	'includes/fn/privacy_copied_texts.php'    => array('pg_privacy_names_like'),
	'includes/fn/privacy_gift_recipients.php' => array('pg_privacy_gift_person', 'pg_privacy_gift_find', 'pg_privacy_gift_states', 'pg_privacy_gift_places', 'pg_privacy_gift_write', 'pg_privacy_gift_papers'),
	'includes/fn/subscription_first_orders.php' => array('pg_subscription_first_orders_running', 'pg_subscription_first_recipients_running'),
) as $file => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		if (preg_match('/^function ' . $name . '\(.*?^\}$/ms', $source, $match) !== 1) {
			exit('no function ' . $name);
		}

		eval('namespace ' . __NAMESPACE__ . '; ' . $match[0]);
	}
}

state::$pdo = new \PDO('sqlite::memory:');
state::$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
state::$pdo->sqliteCreateFunction('CONCAT', function () { return implode('', func_get_args()); });

$address = 'ship_to_name, salutation, first_name, last_name, company, address_1, address_2, district, city, state, zip_code, country, phone_number';

foreach (array(
	'orders'                    => 'id, order_number, status, type, billing_first_name, billing_last_name, billing_address_1, billing_address_2, billing_district, billing_city, billing_state, billing_zip_code, billing_country, billing_phone_number, special_instructions',
	'ship_tos'                  => 'id, order_id, ship_date, delivery_date, ' . $address,
	'address_book'              => 'id, user_id_unused, user, ' . $address,
	'order_items'               => 'id, order_id, ship_to_id, quantity, show_shipped_quantity, shipped_quantity, recurring_profile_id, recurring_profile_enabled',
	'shipping_tracking_numbers' => 'id, order_id, ship_to_id, number, status, status_at, source, shipped_at, delivered_at',
	'shipment_labels'           => 'id, order_id, ship_to_id, label_file',
	'erp_waybills'              => 'id, order_id, ship_to_id, account_title, account_address, ship_to_title, ship_to_address, ship_to_district, ship_to_city, ship_to_state, notes',
	'form_data'                 => 'id, order_id, ship_to_id, data, file_id',
	'order_documents'           => 'id, order_id',
	'subscriptions'             => 'id, user_id, order_id, order_item_id, address_book_id, status',
	'files'                     => 'id, erp_doc_type, erp_doc_id',
) as $table => $columns) {
	$typed = array_map(function ($column) {
		$column = trim($column);

		return $column . (preg_match('/^(id|user|.*_id|.*_at|.*quantity)$/', $column) ? ' INTEGER' : ' TEXT') . " NOT NULL DEFAULT " . (preg_match('/^(id|user|.*_id|.*_at|.*quantity)$/', $column) ? '0' : "''");
	}, explode(',', $columns));
	state::$pdo->exec('CREATE TABLE ' . $table . ' (' . implode(', ', $typed) . ')');
}

$in = json_decode((string) stream_get_contents(STDIN), true);

foreach ($in['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		state::$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($line)) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$scope = $in['scope'] + array('names' => array(), 'order_ids' => array(), 'user_ids' => array(), 'account_ids' => array());
$rows = pg_privacy_gift_find($scope, array('contacts' => $in['contacts'] ?? array()));
$gifts = pg_privacy_gift_choose($rows, $in['ticked'] ?? array());
$out = array('states' => array_map(function ($row) { return $row['state']; }, $rows), 'papers' => pg_privacy_gift_papers($rows)) + $gifts;
$out['done'] = pg_privacy_gift_write($gifts['chosen'], true, 'Deleted customer');
$out['files'] = state::$files;
$out['first_orders'] = array_map(function ($id) { return pg_subscription_first_orders_running(array((int) $id)); }, $in['first_orders'] ?? array());
$out['again'] = array_keys(pg_privacy_gift_find($scope, array('contacts' => $in['contacts'] ?? array())));

foreach (array('ship_tos', 'orders', 'shipment_labels', 'erp_waybills', 'form_data') as $table) {
	foreach (db_items('SELECT * FROM ' . $table) as $row) {
		$out['now'][$table][(int) $row['id']] = $row;
	}
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
