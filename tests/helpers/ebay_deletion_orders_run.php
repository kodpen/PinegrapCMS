<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an eBay account deletion notice leaves here when the member's contact
 * number was given again, over an in-memory SQLite copy of the tables it
 * reads. Not a test file: tests/ebay_deletion_orders_test.php runs it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
	exit(json_encode(array('skipped' => true)));
}

// A notice of a newer PHP must not stand before the JSON.
error_reporting(E_ALL & ~E_DEPRECATED);
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$requests = array();
$bell = array();

function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $value = $GLOBALS['pdo']->query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? strtr($text['string'], array_combine(array_map(function ($at) { return '{var:' . ($at + 1) . '}'; }, array_keys($text['vars'])), $text['vars'])) : $text; }
function get_absolute_time($time) { return 'day ' . $time['timestamp']; }
function pg_config_text($name) { return ''; }
function pg_config_text_save($name, $value) { return true; }
function pg_audit_ready() { return true; }
function pg_schema_has($table, $column = null) { return true; }
function pg_privacy_normalize_email($email) { return strtolower(trim((string) $email)); }
function pg_privacy_requests_ready() { return true; }

function pg_privacy_request_add(array $input, array $operator, $source = 'staff')
{
	if (strpos($input['email'], '@') === false) {
		return array('errors' => array('email' => true), 'id' => 0);
	}

	$GLOBALS['requests'][] = $input;
	$GLOBALS['pdo']->prepare('INSERT INTO privacy_requests VALUES (?, ?, ?)')->execute(array(count($GLOBALS['requests']), $source, $input['name']));

	return array('errors' => array(), 'id' => count($GLOBALS['requests']));
}

function create_notification($line)
{
	$GLOBALS['bell'][] = $line['order_total'] . ' ' . $line['title'];
	$GLOBALS['pdo']->prepare('INSERT INTO notifications VALUES (?, ?, ?)')->execute(array($line['action'], $line['title'], $line['order_total']));
}

require(PG_FUNCTIONS_DIR . '/includes/fn/contact_number_since.php');
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ebay.php'));

foreach (array('pg_ebay_buyer_orders', 'pg_ebay_deletion_request', 'pg_ebay_record_deletion') as $function) {
	$start = strpos($source, "\nfunction " . $function . '(');
	eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_requests.php');", '', substr($source, $start, strpos($source, "\n}", $start) + 2 - $start)));
}

foreach (array(
	'audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type, entity_id INT, action, label, before_json, after_json)',
	'contacts (id INT, email_address, first_name, last_name, nickname)',
	'orders (id INT, contact_id INT, order_date INT, order_number, billing_email_address)',
	'bookings (id INT, order_id INT, created_at INT)',
	'forms (id INT, order_id INT, submitted_timestamp INT)',
	'marketplace_accounts (id INT, provider)',
	'marketplace_order_map (order_id INT, account_id INT, status)',
	'privacy_requests (id INT, source, name)',
	'notifications (action, title, order_total)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

// The numbers 7, 8 and 9 were given again on day 500; 10 was given once.
$pdo->exec("INSERT INTO audit_log VALUES (1, 500, 'contact', 7, 'delete', 'cem@example.test', '{}', NULL), (2, 500, 'contact', 8, 'delete', 'cem@example.test', '{}', NULL), (3, 500, 'contact', 9, 'delete', 'cem@example.test', '{}', NULL)");
$pdo->exec("INSERT INTO contacts VALUES (7, 'ada@example.test', 'Ada', 'One', 'has_one'), (8, 'bea@example.test', 'Bea', 'None', 'has_none'), (9, '', 'Eva', 'Nowhere', 'no_address'),
	(10, 'ten@example.test', 'Ten', 'Once', 'once'), (11, 'card@example.test', 'Lea', 'Card', 'only_a_card')");
$pdo->exec("INSERT INTO orders VALUES (1, 7, 100, '1001', 'cem@example.test'), (2, 7, 200, '1002', 'cem@example.test'), (3, 7, 900, '1003', 'ada.order@example.test'),
	(4, 8, 100, '1004', 'cem@example.test'), (5, 8, 200, '1005', 'cem@example.test'), (6, 9, 100, '1006', 'cem@example.test'), (7, 10, 100, '1007', 'ten@example.test'), (8, 11, 100, '1008', 'lea@example.test')");
$pdo->exec("INSERT INTO marketplace_accounts VALUES (1, 'ebay')");
$pdo->exec("INSERT INTO marketplace_order_map VALUES (1, 1, 'imported'), (2, 1, 'imported'), (3, 1, 'imported'), (4, 1, 'imported'), (5, 1, 'imported'), (6, 1, 'imported'), (7, 1, 'imported')");

$out = array();

foreach (array('has_one', 'has_none', 'no_address', 'once', 'only_a_card', 'unknown') as $username) {
	$requests = array();
	$bell = array();
	pg_ebay_record_deletion(array('username' => $username));
	$told = count($bell);
	pg_ebay_record_deletion(array('username' => $username));
	$out[$username] = array('request' => $requests, 'bell' => $bell, 'twice' => count($bell) - $told);
}

echo json_encode($out);
