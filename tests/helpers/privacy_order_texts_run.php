<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs what an erasure does with an order's cancellation reason, its VAT id
 * and that id's copies, and the watchers of order lines
 * (includes/fn/privacy_order_texts.php, privacy_vat_ids.php) over an
 * in-memory SQLite copy of their tables, with the product's own functions,
 * twice, and prints the tables as JSON. A process of its own, because the
 * test runner has the real db(). Read by tests/privacy_order_texts_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$most = 0;

function db($sql) { global $pdo; return $pdo->exec($sql); }
function db_items($sql)
{
	global $pdo, $most;

	$rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	$most = max($most, count($rows));

	return $rows;
}
function db_values($sql) { global $pdo; return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { global $pdo; return $pdo->query($sql)->fetchColumn(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_software_languages() { return array('en' => 'English', 'tr' => 'Türkçe'); }
function pg_lang_wording($string, $code)
{
	$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/' . (($string === '(erased)') ? '_' : 'r') . '.json'), true);

	return (($code === 'tr') && isset($words[$string])) ? $words[$string] : $string;
}
function pg_format_number($number, $decimals = 0) { return (string) $number; }
function pg_schema_has($table, $column = null) { return true; }
function pg_transfer_cancel_reason_texts() { return array('Cancelled automatically: bank transfer not received within {var:1} days.', 'Otomatik iptal: havale {var:1} gün içinde alınmadı.'); }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/vat_check.php');

foreach (array(
	'includes/fn/privacy_export.php'       => array('_pg_privacy_export_in', '_pg_privacy_export_any'),
	'includes/fn/privacy.php'              => array('pg_privacy_erase_tables', 'pg_privacy_erase_set', '_pg_privacy_erase_write', '_pg_privacy_erase_apply_orders'),
	'includes/fn/privacy_retention.php'    => array('pg_privacy_rule_pending_where', '_pg_privacy_rule_orders_pending', 'pg_privacy_rule_cart_fields'),
	'includes/fn/transfer_cancel_wait.php' => array('pg_transfer_cancel_reason_patterns', 'pg_transfer_cancel_before_limit_query'),
	'includes/fn/subscription_vat.php'     => array('pg_subscription_vat_parts', 'pg_subscription_vat_detail'),
	'includes/fn/privacy_order_texts.php'  => array('pg_privacy_reason_goes_where', 'pg_privacy_reason_goes', 'pg_privacy_line_watcher_ids'),
) as $file => $names) {
	$source = str_replace("\r", '', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));

	foreach ($names as $name) {
		preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
		eval(preg_replace('/^\s*require_once\(.*$/m', '', $found[0]));
	}
}

define('PG_PRIVACY_ORDER_TEXTS_PIECE', 200);
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_vat_ids.php');

foreach (array(
	'orders'              => 'id INTEGER PRIMARY KEY, order_number, order_date INTEGER, status, tax_exempt INTEGER, vat_id, vat_checked_at INTEGER, vat_request_id, tax INTEGER, total INTEGER',
	'notifications'       => 'action, order_id INTEGER, user',
	'order_items'         => 'id INTEGER PRIMARY KEY, order_id INTEGER, add_watcher',
	'subscriptions'       => 'id INTEGER PRIMARY KEY, user_id INTEGER, order_id INTEGER',
	'subscription_events' => 'id INTEGER PRIMARY KEY, subscription_id INTEGER, kind, detail',
	'erp_invoices'        => 'id INTEGER PRIMARY KEY, account_id INTEGER, order_id INTEGER, notes',
	'erp_invoice_items'   => 'invoice_id INTEGER, line_no INTEGER, order_id INTEGER',
	'files'               => 'id INTEGER PRIMARY KEY, erp_doc_type, erp_doc_id INTEGER',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

// The rest of the columns the orders entry writes.
$spec = pg_privacy_erase_tables();

foreach ($spec['orders']['fields'] as $column => $value) {
	$pdo->exec('ALTER TABLE orders ADD COLUMN ' . $column . (is_int($value) ? ' INTEGER DEFAULT 0' : " DEFAULT ''"));
}

$rows = json_decode((string) stream_get_contents(STDIN), true);
$pdo->beginTransaction();

foreach ($rows['tables'] as $table => $lines) {
	foreach ($lines as $line) {
		$pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($line)) . ') VALUES (' . rtrim(str_repeat('?, ', count($line)), ', ') . ')')->execute(array_values($line));
	}
}

$pdo->commit();

// SQLite knows no REGEXP; the address column is not what is looked at here.
$pending = function () {
	return array_map('intval', db_values('SELECT id FROM orders WHERE ' . str_replace("(`billing_email_address` NOT REGEXP '^[0-9a-f]{64}$')", '(1 = 1)', _pg_privacy_rule_orders_pending()) . ' ORDER BY id'));
};
$swept = function () {
	$query = pg_transfer_cancel_before_limit_query(2000000000, pg_transfer_cancel_reason_patterns(pg_transfer_cancel_reason_texts()));

	return (int) db_value(vsprintf(str_replace(array('%', '?'), array('%%', "'%s'"), $query[0]), array_map('e', $query[1])));
};

$scope = $rows['scope'] + array('order_ids' => array(), 'user_ids' => array(), 'account_ids' => array(), 'watchers' => array());
$orders = $scope['order_ids'] ? _pg_privacy_export_in('id', $scope['order_ids']) : '(1 = 0)';
$out = array('pending0' => $pending(), 'swept0' => $swept());

foreach (array('1', '2') as $run) {
	$now = pg_privacy_vat_scope($scope);
	$now['line_watcher_ids'] = pg_privacy_line_watcher_ids($scope['watchers']);
	$out['found' . $run] = array('orders' => array_map('intval', db_values('SELECT id FROM orders WHERE ' . $orders . ' AND ' . $spec['order_vat_ids']['where'])),
		'checks' => $now['vat_check_ids'], 'notes' => $now['vat_note_ids'], 'watchers' => $now['line_watcher_ids'], 'unshown' => $now['vat_unshown']);
	$out['html' . $run] = pg_privacy_vat_unshown_html($now);
	$most = 0;

	if (empty($rows['retention'])) {
		_pg_privacy_erase_write('orders', $orders . ' AND ' . $spec['order_vat_ids']['where'], $spec['order_vat_ids']['fields'], '');
		_pg_privacy_erase_apply_subscription_vat_checks('', array(), $now, '');
		_pg_privacy_erase_apply_invoice_vat_notes('', array(), $now, '');
		_pg_privacy_erase_write('order_items', _pg_privacy_export_in('id', $now['line_watcher_ids']), $spec['order_line_watchers']['fields'], '');
	}

	_pg_privacy_erase_apply_orders($orders, array_diff_key($spec['orders']['fields'], array('billing_email_address' => '')), array(), 'Deleted customer');
	$out['most' . $run] = $most;
	$out['pending' . $run] = $pending();
}

$out['swept'] = $swept();
$out['now'] = array(
	'orders' => db_items('SELECT id, tax_exempt, vat_id, vat_checked_at, vat_request_id, tax, total, cancellation_reason, po_number, notes FROM orders ORDER BY id'),
	'checks' => $pdo->query('SELECT id, detail FROM subscription_events')->fetchAll(PDO::FETCH_KEY_PAIR),
	'notes'  => $pdo->query('SELECT id, notes FROM erp_invoices')->fetchAll(PDO::FETCH_KEY_PAIR),
	'lines'  => $pdo->query('SELECT id, add_watcher FROM order_items WHERE id < 50')->fetchAll(PDO::FETCH_KEY_PAIR),
);

echo json_encode($out, JSON_UNESCAPED_UNICODE);
