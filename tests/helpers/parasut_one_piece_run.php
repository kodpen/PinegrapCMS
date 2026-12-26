<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends invoices through the Paraşüt driver to a stand-in Paraşüt, on an
 * in-memory SQLite copy of the tables, in a PHP of its own, and prints what
 * stands on either side after each step, for
 * tests/erp_parasut_one_piece_card_test.php. The stand-in keeps product
 * cards, searches them by code, takes a tracked card's stock out with a sales
 * invoice and gives it back when the invoice is deleted.
 *
 * First argument, JSON: products (rows), cards (id => attributes) and
 * steps, each one of
 *   array('send', invoice id, lines, more)   more: columns of the invoice
 *   array('delete invoice', record id)
 *   array('card', card id, attributes)       changed on Paraşüt's screen
 *   array('delete card', card id)
 *   array('sql', statement)
 *   array('fault', name)                     what goes wrong from here on, '' for nothing:
 *     'lost' (a card is opened and the answer never comes), 'code' (a card
 *     with a code is refused), 'search' (the search is not answered),
 *     'no filter' (the search is refused), 'read' (the products row is not read)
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
define('PG_ERP_ENTRY', true);
define('PG_INIT_LOADED', true);
define('BASE_CURRENCY_CODE', 'TRY');
define('PARASUT_DEFAULT_PRODUCT_ID', '99');
define('PARASUT_COMPANY_ID', '1');

require __DIR__ . '/sqlite.php';

$pdo = pg_test_sqlite();

foreach (array(
	'products' => 'id INTEGER PRIMARY KEY, name DEFAULT \'\', short_description DEFAULT \'\', price INTEGER DEFAULT 0, inventory INTEGER DEFAULT 0, inventory_quantity INTEGER DEFAULT 0, tax_rate, parasut_product_id DEFAULT \'\'',
	'config_text' => 'name PRIMARY KEY, value',
	'orders' => 'id INTEGER PRIMARY KEY, order_number DEFAULT \'\', order_date INTEGER DEFAULT 0, parasut_shipment_id DEFAULT \'\', parasut_invoice_id DEFAULT \'\'',
	'erp_invoices' => 'id INTEGER PRIMARY KEY, parasut_invoice_id DEFAULT \'\', parasut_edoc_id DEFAULT \'\', parasut_job_id DEFAULT \'\', parasut_job_expires_at INTEGER DEFAULT 0',
	'erp_invoice_items' => 'invoice_id INTEGER, product_id INTEGER',
	'erp_stock_moves' => 'invoice_id INTEGER, product_id INTEGER, quantity REAL, kind DEFAULT \'sale\', direction DEFAULT \'out\', stock_wanted INTEGER DEFAULT 1, stock_applied INTEGER DEFAULT 1',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

function db_q($sql, $params = array())
{
	global $pdo, $fault;

	if (($fault === 'read') && (strpos($sql, 'SELECT name, short_description') === 0)) {
		return false;
	}

	try {
		$query = $pdo->prepare($sql);
		$query->execute($params);
	} catch (PDOException $e) {
		return false;
	}

	return $query;
}
function db($sql) { return db_q($sql); }
function erp_query($sql) { return db_q($sql); }
function db_items($sql) { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $values = db_values($sql); return $values ? $values[0] : ''; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach ((array) ($text['vars'] ?? array()) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function pg_schema_has($table, $column = null) { return ($table === 'config_text'); }
function pg_config_text_save($name, $value) { return db_q('INSERT OR REPLACE INTO config_text (name, value) VALUES (?, ?)', array($name, $value)) !== false; }
function pg_config_text($name) { return ''; }
function pg_order_include_tax($order_id) { return 0; }
function erp_stock_ready() { return true; }
function erp_tax2_enabled() { return false; }
function erp_parasut_one_piece_run_fetch($query) { return $query->fetch(PDO::FETCH_ASSOC); }
function erp_parasut_one_piece_run_error() { return 'the query failed'; }

/**
 * The stand-in: _parasut_request() and erp_edoc_parasut_request() both ask it.
 */
function erp_parasut_one_piece_run_answer($method, $path, $body = null)
{
	global $cards, $records, $asked, $fault, $next;

	$answer = function ($code, $body) {
		return array('http_code' => $code, 'body' => $body, 'raw' => ($body === null) ? '' : json_encode($body), 'error' => '', 'login_error' => '');
	};
	$lost = array('http_code' => 0, 'body' => null, 'raw' => '', 'error' => 'Operation timed out', 'login_error' => '');
	$path = (string) preg_replace('/^company/', '', $path);
	$asked[] = $method . ' ' . preg_replace('/\?.*/', '', $path);

	if (strpos($path, '/contacts') === 0) {
		return $answer(200, array('data' => ($method === 'GET')
			? array(array('id' => '7', 'attributes' => array('tax_number' => '1234567890'))) : array('id' => '7')));
	}

	if (($method === 'GET') && (strpos($path, '/products?') === 0)) {
		if ($fault === 'search') {
			return $lost;
		}

		if ($fault === 'no filter') {
			return $answer(400, array('errors' => array(array('title' => 'filter'))));
		}

		parse_str(substr($path, strlen('/products?')), $query);
		$found = array();

		foreach ($cards as $id => $card) {
			// The way a search that matches the start of a code would answer.
			if (strpos((string) ($card['code'] ?? ''), $query['filter']['code']) === 0) {
				$found[] = array('id' => (string) $id, 'type' => 'products', 'attributes' => $card);
			}
		}

		return $answer(200, array('data' => $found));
	}

	if (($method === 'POST') && ($path === '/products')) {
		$card = $body['data']['attributes'];

		if (($fault === 'code') && isset($card['code'])) {
			return $answer(422, array('errors' => array(array('title' => 'code'))));
		}

		$id = (string) (++$next);
		$cards[$id] = $card + array('archived' => false);
		$cards[$id]['stock_count'] = (float) ($card['initial_stock_count'] ?? 0);

		return ($fault === 'lost') ? $lost : $answer(201, array('data' => array('id' => $id)));
	}

	if (($method === 'POST') && ($path === '/sales_invoices')) {
		$groups = array();
		$lines = array();

		foreach ($body['data']['relationships']['details']['data'] as $detail) {
			$line = $detail['attributes'];
			$id = $detail['relationships']['product']['data']['id'];

			if (!isset($cards[$id])) {
				return $answer(404, array('errors' => array(array('title' => 'Record was not found', 'detail' => 'Product-' . $id))));
			}

			$gross = (int) round($line['quantity'] * $line['unit_price'] * 100);
			$net = $gross - (($line['discount_type'] === 'percentage') ? (int) round($gross * $line['discount_value'] / 100) : (int) round($line['discount_value'] * 100));
			$groups[(string) $line['vat_rate']] = ($groups[(string) $line['vat_rate']] ?? 0) + $net;
			$lines[] = array('card' => $id, 'quantity' => $line['quantity'], 'unit_price' => $line['unit_price'], 'description' => $line['description']);
		}

		$total = 0;

		foreach ($groups as $rate => $net) {
			$total += $net + (int) round($net * (float) $rate / 100);
		}

		foreach ($lines as $line) {
			$cards[$line['card']]['stock_count'] -= empty($cards[$line['card']]['inventory_tracking']) ? 0 : $line['quantity'];
		}

		$id = (string) (++$next);
		$records[$id] = $lines;

		return $answer(201, array('data' => array('id' => $id, 'attributes' => array('net_total' => number_format($total / 100, 2, '.', '')))));
	}

	throw new Exception('The stand-in does not know ' . $method . ' ' . $path);
}

require PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require PG_FUNCTIONS_DIR . '/includes/erp/waybills.php';
require PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';

foreach (array('erp/invoice_manual', 'erp/document', 'erp/edoc/registry') as $file) {
	require_once PG_FUNCTIONS_DIR . '/includes/' . $file . '.php';
}

// The driver and its client as they are, their two requests answered by the
// stand-in and the rows of a query read from SQLite.
foreach (array('fn/parasut', 'erp/edoc/parasut') as $file) {
	eval('?>' . str_replace(
		array("require_once(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');", 'function _parasut_request(', 'function erp_edoc_parasut_request(', 'function parasut_get_token(', 'function _parasut_prefix(',
			'mysqli_query(db::$con, ', 'mysqli_fetch_assoc(', 'mysqli_error(db::$con)'),
		array('', 'function _parasut_request_unused(', 'function erp_edoc_parasut_request_unused(', 'function parasut_get_token_unused(', 'function _parasut_prefix_unused(',
			'db_q(', 'erp_parasut_one_piece_run_fetch(', 'erp_parasut_one_piece_run_error()'),
		(string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file . '.php')));
}

function _parasut_request($method, $url, $body = null) { return erp_parasut_one_piece_run_answer($method, $url, $body); }
function erp_edoc_parasut_request($method, $path, $body = null) { return erp_parasut_one_piece_run_answer($method, $path, $body); }
function parasut_get_token() { return array('success' => true, 'token' => 'token', 'error' => ''); }
function _parasut_prefix() { return 'company'; }

$cards = $shop['cards'] ?? array();
$cards += array('99' => array('name' => 'Service', 'code' => '', 'inventory_tracking' => false, 'stock_count' => 0));
$records = array();
$asked = array();
$fault = '';
$next = 1000;

foreach ($shop['products'] as $row) {
	db_q('INSERT INTO products (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
}

$out = array();

foreach ($shop['steps'] as $step) {
	$asked = array();
	$answer = null;

	if ($step[0] === 'send') {
		$built = erp_manual_lines_build($step[2]);
		$total = 0;

		foreach ($built['lines'] as $line) {
			$total += $line['line_total'] - $line['discount_amount'] + $line['tax_total'];
		}

		db_q('INSERT OR IGNORE INTO erp_invoices (id) VALUES (?)', array($step[1]));
		$answer = erp_edoc_parasut_send_invoice(($step[3] ?? array()) + db_item('SELECT * FROM erp_invoices WHERE id = ' . (int) $step[1]) + array(
			'full_number' => 'A' . $step[1], 'order_id' => 0, 'account_id' => 0, 'issue_date' => '2026-12-26', 'due_date' => '2026-12-26', 'currency' => 'TRY', 'grand_total' => $total,
		), $built['lines'], array('party' => array('title' => 'Buyer', 'tax_number' => '1234567890', 'tax_office' => 'Kadıköy', 'address' => 'Street 1', 'city' => 'İstanbul', 'district' => 'Kadıköy',
			'country' => 'Türkiye', 'country_code' => 'TR', 'email' => '', 'phone' => '', 'is_person' => false, 'is_abroad' => false)));
	} elseif ($step[0] === 'delete invoice') {
		foreach ($records[$step[1]] as $line) {
			$cards[$line['card']]['stock_count'] += empty($cards[$line['card']]['inventory_tracking']) ? 0 : $line['quantity'];
		}

		unset($records[$step[1]]);
	} elseif ($step[0] === 'card') {
		$cards[$step[1]] = $step[2] + $cards[$step[1]];
	} elseif ($step[0] === 'delete card') {
		unset($cards[$step[1]]);
	} elseif ($step[0] === 'fault') {
		$fault = $step[1];
	} else {
		db_q($step[1]);
	}

	$out[] = array(
		'answer' => $answer,
		'asked' => $asked,
		'cards' => $cards,
		'records' => $records,
		'linked' => array_column(db_items('SELECT id, parasut_product_id FROM products'), 'parasut_product_id', 'id'),
		'kept' => array_column(db_items('SELECT name, value FROM config_text'), 'value', 'name'),
		'witnesses' => erp_edoc_parasut_gone_witnesses_of(array('id' => ($step[0] === 'send') ? $step[1] : 0)),
	);
}

echo json_encode($out);
