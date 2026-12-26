<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends documents to a stand-in Xero (xero_stand_in.php) through the
 * accounting sync's driver, its tables an in-memory SQLite copy, and prints
 * the documents, the items and the calls, for
 * tests/xero_one_piece_item_test.php. The first argument, JSON: products
 * (id => SKU), items (made at Xero beforehand), and steps, each
 *   array('invoice', invoice id, array(line id => line)), array('credit note', the same)
 *     a line: product_id, quantity, line_total, and what else its row holds
 *   array('again', invoice id): that document's row sent once more, six
 *     minutes later
 *   array('order', order id, lines, gift card product ids, type)
 *   array('forget', product id): the pairings of the product's items are lost
 *   array('lose', collection): the answer to its next write is lost
 *   array('change', code, array(column => value)): the shop changes an item
 *     there, null deletes it
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

$shop = json_decode((string) $argv[1], true);

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_ERP_ENTRY', true);

require __DIR__ . '/xero_stand_in.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array(
	'products' => 'id INTEGER PRIMARY KEY, name TEXT, short_description TEXT',
	'erp_accounts' => 'id INTEGER PRIMARY KEY, title TEXT, email TEXT',
	'erp_invoices' => 'id INTEGER PRIMARY KEY, status DEFAULT \'issued\', order_id INTEGER DEFAULT 0, full_number DEFAULT \'A1\', account_id INTEGER DEFAULT 0,'
		. ' account_title DEFAULT \'Acme\', account_email DEFAULT \'\', issue_date DEFAULT \'2026-12-01\', due_date DEFAULT \'0000-00-00\', currency DEFAULT \'USD\'',
	'erp_invoice_items' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, line_no INTEGER DEFAULT 1, product_id INTEGER, parent_line_id INTEGER DEFAULT 0, description DEFAULT \'Cup\','
		. ' quantity TEXT, unit_code DEFAULT \'C62\', unit_price INTEGER DEFAULT 0, unit_price_fine INTEGER DEFAULT 0, line_total INTEGER, discount_amount INTEGER DEFAULT 0,'
		. ' tax_rate REAL DEFAULT 0, tax_total INTEGER DEFAULT 0',
	'accounting_sync' => 'service, company, kind, local_table, local_id INTEGER, remote_id, sync_token, status, last_error, created_at, updated_at, sent_at,'
		. ' UNIQUE (service, company, kind, local_table, local_id)',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

function db_q($sql, array $params = array())
{
	global $pdo;

	$statement = $pdo->prepare(str_replace('ON DUPLICATE KEY UPDATE', 'ON CONFLICT (service, company, kind, local_table, local_id) DO UPDATE SET', $sql));
	$statement->execute($params);

	return $statement;
}

function db_items($sql, $key = '') { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_value($sql) { return (string) db_q($sql)->fetchColumn(); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function pg_connect_clip($text) { return mb_substr((string) $text, 0, 250); }
function pg_connect_api($connection_id, $method, $url, $options = array()) { return $GLOBALS['xero']->call($method, $url, $options); }

require PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';

// The sync's own files answer for SQLite.
foreach (array('accounting_sync', 'accounting_sync_xero') as $file) {
	eval('?>' . preg_replace("#^require_once\(PG_FUNCTIONS_DIR \. '/includes/fn/accounting_sync\w*\.php'\);$#m", '', str_replace(
		'mysqli_fetch_assoc($result)', '$result->fetch(PDO::FETCH_ASSOC)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'))));
}

$xero = new xero_stand_in();

foreach ($shop['items'] as $item) {
	$xero->item($item);
}

foreach ($shop['products'] as $id => $sku) {
	db_q('INSERT INTO products (id, name, short_description) VALUES (?, ?, ?)', array($id, $sku, 'Cup'));
}

$target = array('service' => 'xero', 'company' => 'org');
$context = array('target' => $target, 'connection_id' => 1, 'tenant_id' => 'org',
	'accounts' => array('income' => array('id' => 'income'), 'clearing' => array('id' => 'clearing'), 'bank' => array('id' => 'bank'), 'gift_card' => array('id' => 'cards')));
pg_accounting_sync_pair_save($target, 'tax', 'tax_rate', 0, 'NONE');
pg_accounting_sync_pair_save($target, 'tax', 'tax_rate', 20000, 'OUTPUT2');
$rows = array();
$answers = array();

foreach ($shop['steps'] as $step) {
	list($what, $id) = $step;

	if (($what === 'invoice') || ($what === 'credit note')) {
		db_q('INSERT INTO erp_invoices (id) VALUES (?)', array($id));

		foreach ($step[2] as $line_id => $line) {
			$line = array('id' => $line_id, 'invoice_id' => $id) + $line;
			db_q('INSERT INTO erp_invoice_items (' . implode(', ', array_keys($line)) . ') VALUES (' . implode(', ', array_fill(0, count($line), '?')) . ')', array_values($line));
		}

		$rows[$id] = $target + array('id' => $id, 'kind' => ($what === 'invoice') ? 'sale' : 'refund', 'local_table' => 'erp_invoices', 'local_id' => $id, 'remote_id' => '');
	}

	if ($what === 'forget') {
		db_q("DELETE FROM accounting_sync WHERE kind = 'item' AND local_id = ?", array($id));
	} elseif ($what === 'lose') {
		$xero->lost[] = $id;
	} elseif ($what === 'change') {
		foreach ($xero->items as $item_id => $item) {
			if ($item['Code'] === $id) {
				$xero->items[$item_id] = (array) $step[2] + $item;

				if ($step[2] === null) {
					unset($xero->items[$item_id]);
				}
			}
		}
	} elseif ($what === 'order') {
		$answers[] = pg_accounting_sync_xero_send_document($context, $target + array('id' => $id, 'kind' => 'sale', 'local_table' => 'orders', 'local_id' => $id), $step[4],
			array('company' => 'Acme'), $step[2], array('date' => '2026-12-01', 'gift_card_products' => $step[3]));
	} else {
		if ($what === 'again') {
			$xero->forget_keys();
		}

		$answers[] = pg_accounting_sync_xero_erp_document($context, $rows[$id], ($rows[$id]['kind'] === 'sale') ? 'ACCREC' : 'ACCRECCREDIT');
	}
}

echo json_encode(array(
	'answers' => $answers,
	'documents' => $xero->documents,
	'items' => array_values($xero->items),
	'calls' => $xero->calls,
	'pairs' => db_items("SELECT local_table, local_id, sync_token FROM accounting_sync WHERE kind = 'item' ORDER BY local_table, local_id"),
));
