<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs orders, returns and exchange orders through the accounting sync's
 * queue and a driver against books kept in memory (books_stand_in.php), its
 * tables an in-memory SQLite copy, for tests/accounting_sync_exchange_test.php.
 * The first argument is the service, the second JSON steps:
 *   array('order', id, columns, lines)   an order; a line is product_id,
 *                                        quantity, line_total, tax_rate, tax_total
 *   array('return', id, order id, array(line id => quantity), exchange order id)
 *   array('later', id, order id, array(line id => minor units), exchange order id, array(line id => quantity))
 *                                        kept parts of returned sets that come back, worth so much, and
 *                                        whole lines beside them
 *   array('refund', id, order id, amount, type, notes, time)
 *   array('paid', order id)              the order's moment (pg_accounting_sync_order_paid())
 *   array('set', table, id, columns)
 *   array('changed', order id)           a cancellation or a restore
 *   array('lose', call, n)               the answer to the nth such write is lost
 *   array('forget')                      the service's keys run out
 *   array('refuse_read', status)         the next reading is refused
 *   array('typed', fields, total, false) an invoice typed into the books by hand;
 *                                        with false one the same app made
 *   array('undone', kind)                the last such document voided by hand
 *   array('erp', id, kind, columns, lines)  an ERP invoice (kind sale or refund), queued
 *   array('erp_cancel', id, kind)        cancelled, its row put back
 *   array('note', id, columns, orders)   a return invoice of 'erp' as erp_invoices holds it, announced;
 *                                        orders: those its lines name, its header none
 *   array('note_cancel', id)             cancelled, announced
 *   array('erp_on')                      the ERP module is on from here
 *   array('receivable', id => currency)  QuickBooks' accounts receivable
 *   array('payout', id, columns)         an ERP payment, announced; with a last true one not announced
 *   array('payout_cancel', id)           cancelled
 *   array('payout_gone', id)             its row deleted
 *   array('receipt', id, columns, array(settlement id => array(invoice, amount)))  an ERP receipt, announced with its first
 *                                        invoice, or without one
 *   array('settle', receipt id, settlements)  the receipt's allocations are these from here
 *   array('receipt_cancel', id)          cancelled, its allocations gone
 *   array('invoice_cancel', id, orders, receipts)  an ERP invoice cancelled, the named receipts' allocations gone unannounced
 *   array('unpaid', order id)            its payment taken back
 *   array('orders')                      the general job's reading of the orders that changed
 *   array('retry', id)                   Try again on a payment
 *   array('mark')                        the general job's reading of the payments before the rule
 *   array('account', role, account id)   an account chosen or, with '', left
 *   array('marked', order id, line id, mark)  what the order's product says now
 *   array('again')                       Try again on every failed or waiting row
 *   array('run')                         one pass of the queue
 *   array('books')                       what the books say now
 *   array('kept_anew')                   the exchange orders whose kept parts were worked out anew
 *   array('rates')                       the rates the Connections page asks for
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
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_INIT_LOADED', true);
define('PG_ERP_ENTRY', true);

require __DIR__ . '/books_stand_in.php';

$service = $argv[1];
$pdo = class_exists('Pdo\\Sqlite') ? new Pdo\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

foreach (array('LEAST' => 'min', 'GREATEST' => 'max') as $name => $function) {
	call_user_func(array($pdo, method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction'), $name, $function);
}

foreach (array(
	'orders' => 'id INTEGER PRIMARY KEY, order_number, status DEFAULT \'complete\', total INTEGER, payment_method DEFAULT \'\', contact_id DEFAULT 0, order_date INTEGER, paid_at INTEGER,'
		. ' cancelled_at INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind DEFAULT \'\', return_paid INTEGER DEFAULT 0, gift_card_short INTEGER DEFAULT 0,'
		. ' refunded_amount INTEGER DEFAULT 0, refund_status DEFAULT \'\', refunded_at INTEGER DEFAULT 0, type DEFAULT \'\', transaction_id DEFAULT \'\','
		. ' last_modified_timestamp INTEGER DEFAULT 1',
	'order_returns' => 'id INTEGER PRIMARY KEY, order_id INTEGER, exchange_order_id INTEGER',
	'order_return_items' => 'return_id INTEGER, order_item_id INTEGER, quantity INTEGER',
	'order_refunds' => 'id INTEGER PRIMARY KEY, order_id INTEGER, amount_cents INTEGER, refund_type, notes, created_at',
	'products' => 'id INTEGER PRIMARY KEY, name, short_description DEFAULT \'\'',
	'erp_accounts' => 'id INTEGER PRIMARY KEY, title, email',
	'erp_invoices' => 'id INTEGER PRIMARY KEY, direction DEFAULT \'sales\', doc_type, status DEFAULT \'issued\', full_number, order_id INTEGER, account_id INTEGER DEFAULT 4,'
		. ' currency DEFAULT \'USD\', exchange_rate DEFAULT 1, grand_total INTEGER',
	'erp_invoice_items' => 'invoice_id INTEGER, line_no INTEGER, order_id INTEGER',
	'erp_cash_transactions' => 'id INTEGER PRIMARY KEY, direction DEFAULT \'out\', doc_type DEFAULT \'payment\', doc_id INTEGER, amount INTEGER, currency DEFAULT \'USD\', exchange_rate DEFAULT 1,'
		. ' payment_method DEFAULT \'Credit/Debit Card\', description DEFAULT \'Refund for order N1\', account_id INTEGER DEFAULT 4, order_id INTEGER DEFAULT 0, doc_date DEFAULT \'2026-01-05\'',
	'erp_settlements' => 'id INTEGER PRIMARY KEY, invoice_id INTEGER, account_txn_id INTEGER, doc_date, created_at, amount INTEGER, amount_base INTEGER',
	'erp_account_transactions' => 'id INTEGER PRIMARY KEY, doc_type, doc_id INTEGER',
	'accounting_sync' => 'id INTEGER PRIMARY KEY, service, company, kind, local_table, local_id INTEGER, remote_id DEFAULT \'\', sync_token DEFAULT \'\', status, last_error DEFAULT \'\','
		. ' attempts INTEGER DEFAULT 0, next_try_at, created_at, updated_at, sent_at, UNIQUE (service, company, kind, local_table, local_id)',
) as $table => $columns) {
	$pdo->exec('CREATE TABLE ' . $table . ' (' . $columns . ')');
}

function db_q($sql, array $params = array())
{
	global $pdo;

	$statement = $pdo->prepare(str_replace(array('ON DUPLICATE KEY UPDATE', 'INSERT IGNORE'),
		array('ON CONFLICT (service, company, kind, local_table, local_id) DO UPDATE SET', 'INSERT OR IGNORE'), $sql));
	$statement->execute($params);

	return $statement;
}

function db_items($sql, $key = '') { return db_q($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return db_q($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_item($sql) { return db_items($sql)[0] ?? ''; }
function db_value($sql) { return (string) db_q($sql)->fetchColumn(); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad((array) $text['vars'], 2, ''), $text['string']) : $text; }
function e($text) { return $text; }
function pg_schema_has($table, $column = '') { return true; }
// Kept parts are worked out anew on the same call; the books read none of it.
function pg_return_kept_exchange_changed($order_id) { $GLOBALS['kept_anew'][] = (int) $order_id; return 0; }
function pg_privacy_shown_address($address) { return (string) $address; }
function pg_connect_clip($text) { return mb_substr((string) $text, 0, 250); }
function pg_connect_api($connection_id, $method, $url, $options = array()) { return $GLOBALS['books']->call($method, $url, $options); }

// What a cancellation still gives back; its own tests are in tests/order_cancel_payment_test.php.
function pg_order_cancel_refund_owed(array $order) { return array('payment' => max(0, (int) $order['total'] - (int) $order['return_paid'] - (int) $order['refunded_amount'])); }

// Kept by the test: the site's connection, and the reading of an order's lines.
function pg_accounting_sync_target() { return $GLOBALS['target']; }
function pg_accounting_sync_erp_on() { return $GLOBALS['erp_on']; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name)
{
	$kept = &pg_config_texts_kept();

	return $kept[$name] = $kept[$name] ?? ($GLOBALS['texts'][$name] ?? '');
}
function pg_config_text_claim($name, $expected, $value)
{
	if (($GLOBALS['texts'][$name] ?? '') !== $expected) {
		return false;
	}

	$GLOBALS['texts'][$name] = $value;

	return true;
}
function pg_erp_settled_takes_openings() { return false; }
function erp_fx_enabled() { return true; }
function pg_accounting_sync_order_currency($order, $base) { return 'USD'; }
function pg_order_money_step($order) { return 1; }
function erp_base_currency() { return 'USD'; }

// What the test says the kept parts are worth; tests/returns_kept_later_test.php holds the sum itself.
function pg_return_later_amounts(array $return_ids) { return array_intersect_key($GLOBALS['later'], array_flip($return_ids)); }

function pg_accounting_sync_xero_erp_invoice($id) { return $GLOBALS['erp'][$id] ?? null; }

function pg_accounting_sync_xero_order($order_id)
{
	$order = db_item("SELECT * FROM orders WHERE id = '" . (int) $order_id . "'");
	$lines = $GLOBALS['lines'][$order_id] ?? array();

	return is_array($order) ? array('order' => $order, 'lines' => $lines, 'gift_card_products' => array(), 'expected' => (int) $order['total'],
		'totals' => array('grand_total' => (int) array_sum(array_map('pg_accounting_sync_line_gross', $lines))), 'paid' => array('cards' => 0, 'service' => (int) $order['total'])) : null;
}

require PG_FUNCTIONS_DIR . '/includes/api/outbound/webhooks.php';
require PG_FUNCTIONS_DIR . '/includes/erp/money.php';
require PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';

// Taken out of their files, which need the whole site.
$taken = '';

foreach (array('includes/erp/fx.php' => 'erp_fx_money_currency', 'includes/fn/erp_settled.php' => 'pg_erp_settlements_sql', 'includes/fn/ecommerce.php' => 'pg_tax_spread',
	'includes/fn/store_credit_points.php' => 'pg_credit_points_screen_noted') as $file => $function) {
	preg_match('/^function ' . $function . '\(.*?^}/ms', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $found);
	$taken .= $found[0] . "\n";
}

eval($taken);

// The sync's own files answer for SQLite, without the functions above.
foreach (array('accounting_sync', 'accounting_sync_xero', 'accounting_sync_quickbooks', 'accounting_sync_exchange', 'accounting_sync_payout', 'accounting_sync_changes') as $file) {
	$source = str_replace("PG_FUNCTIONS_DIR . '/data/temp/", "sys_get_temp_dir() . '/pg_books_" . getmypid() . "_", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file . '.php'));
	$source = str_replace(array('mysqli_fetch_assoc($result)', 'mysqli_affected_rows(db::$con)'), array('$result->fetch(PDO::FETCH_ASSOC)', '$result->rowCount()'), $source);
	$source = preg_replace("#^\s*require_once\(PG_FUNCTIONS_DIR \. '/includes/(fn/accounting_sync\w*|fn/erp_settled|fn/config_text|fn/returns_kept|fn/returns_kept_later|erp/bootstrap)\.php'\);$#m", '', $source);
	eval('?>' . preg_replace('#^function (pg_accounting_sync_(target|erp_on|order_currency|xero_order|xero_erp_invoice))\(#m', 'function own_$1(', $source));
}

$books = new books_stand_in();
$lines = array();
$erp = array();
$erp_on = false;
$later = array();
$texts = array();
$target = array('service' => $service, 'company' => 'org');
$context = array('target' => $target, 'connection_id' => 1, 'tenant_id' => 'org', 'environment' => 'production', 'realm_id' => '99', 'us' => true,
	'accounts' => array('income' => array('id' => 'income'), 'clearing' => array('id' => 'clearing'), 'bank' => array('id' => 'bank'), 'gift_card' => array('id' => 'cards'),
		'on_behalf' => array('id' => '')));

db_q("INSERT INTO products (id, name) VALUES (7, 'FEE')");

foreach (array(0 => 'NONE', 10000 => 'TEN', 20000 => 'TWENTY') as $rate => $type) {
	pg_accounting_sync_pair_save($target, 'tax', 'tax_rate', $rate, $type);
}

function insert($table, array $values)
{
	db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($values)) . ') VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')', array_values($values));
}

function settle($receipt_id, array $settlements)
{
	db_q('DELETE FROM erp_settlements WHERE account_txn_id = ?', array($receipt_id + 500));

	foreach ($settlements as $settlement_id => $settled) {
		insert('erp_settlements', array('id' => $settlement_id, 'invoice_id' => $settled[0], 'account_txn_id' => $receipt_id + 500, 'amount' => $settled[1], 'amount_base' => $settled[1]));
	}
}

$read_to = sys_get_temp_dir() . '/pg_books_' . getmypid() . '_accounting_sync_orders.txt';
$out = array();

foreach (json_decode((string) $argv[2], true) as $step) {
	$id = $step[1] ?? 0;

	switch ($step[0]) {
		case 'order':
			$lines[$id] = $step[3];
			insert('orders', $step[2] + array('id' => $id, 'order_number' => 'N' . $id));
			break;
		case 'return':
			insert('order_returns', array('id' => $id, 'order_id' => $step[2], 'exchange_order_id' => $step[4]));

			foreach ($step[3] as $line_id => $quantity) {
				insert('order_return_items', array('return_id' => $id, 'order_item_id' => $line_id, 'quantity' => $quantity));
			}
			break;
		case 'later':
			$later[$id] = $step[3];
			insert('order_returns', array('id' => $id, 'order_id' => $step[2], 'exchange_order_id' => $step[4]));

			foreach (array_fill_keys(array_keys($step[3]), 0) + ($step[5] ?? array()) as $line_id => $quantity) {
				insert('order_return_items', array('return_id' => $id, 'order_item_id' => $line_id, 'quantity' => $quantity));
			}
			break;
		case 'refund':
			insert('order_refunds', array('id' => $id, 'order_id' => $step[2], 'amount_cents' => $step[3], 'refund_type' => $step[4], 'notes' => $step[5], 'created_at' => $step[6]));
			pg_accounting_sync_write($target, 'refund', 'order_refunds', $id);
			break;
		case 'paid':
			pg_accounting_sync_order_paid($id);
			break;
		case 'set':
			foreach ($step[3] as $column => $value) {
				db_q('UPDATE ' . $step[1] . ' SET ' . $column . ' = ? WHERE id = ?', array($value, $step[2]));
			}

			if ($step[1] === 'orders') {
				db_q('UPDATE orders SET last_modified_timestamp = last_modified_timestamp + 1 WHERE id = ?', array($step[2]));
			}
			break;
		case 'changed':
			pg_accounting_sync_exchange_changed($id);
			break;
		case 'kept_anew':
			$out[] = $GLOBALS['kept_anew'] ?? array();
			break;
		case 'lose':
			$books->lost = $id;
			$books->lost_after = $step[2] ?? 1;
			break;
		case 'forget':
			$books->forget();
			break;
		case 'refuse_read':
			$books->read_refused = $id;
			break;
		case 'typed':
			$books->typed($id, $step[2], $step[3] ?? true);
			break;
		case 'undone':
			$books->undone($id);
			break;
		case 'erp':
			$erp[$id] = array('invoice' => $step[3] + array('id' => $id, 'status' => 'issued', 'order_id' => 0, 'account_id' => 4, 'account_title' => 'Shop', 'account_email' => '-',
				'issue_date' => '2026-01-02', 'due_date' => '0000-00-00', 'currency' => 'USD'), 'lines' => $step[4]);
			pg_accounting_sync_write($target, $step[2], 'erp_invoices', $id);
			break;
		case 'erp_cancel':
			$erp[$id]['invoice']['status'] = 'cancelled';
			pg_accounting_sync_again($target, $step[2], 'erp_invoices', $id);
			db_q("UPDATE accounting_sync SET updated_at = created_at + 60 WHERE local_table = 'erp_invoices'");
			break;
		case 'erp_on':
			$erp_on = true;
			break;
		case 'note':
			$note = $step[2] + array('id' => $id, 'doc_type' => 'return', 'full_number' => 'R' . $id, 'order_id' => isset($step[3]) ? 0 : 1, 'grand_total' => 0);
			insert('erp_invoices', $note);
			$shared = array();

			foreach ($step[3] ?? array() as $at => $order_id) {
				insert('erp_invoice_items', array('invoice_id' => $id, 'line_no' => $at + 1, 'order_id' => $order_id));
				$shared[] = array('order_id' => $order_id, 'order_item_id' => 0, 'product_id' => 0, 'description' => 'Cup', 'quantity' => 1,
					'unit_price' => $note['grand_total'] / count($step[3]), 'line_total' => $note['grand_total'] / count($step[3]), 'tax_rate' => 0, 'tax_total' => 0);
			}

			$erp[$id] = array('invoice' => $note + array('status' => 'issued', 'account_id' => 4, 'account_title' => 'Shop', 'account_email' => '-',
				'issue_date' => '2026-01-04', 'due_date' => '0000-00-00', 'currency' => 'USD'), 'lines' => $shared ?: array(array('order_item_id' => 0, 'product_id' => 0, 'description' => 'Cup',
				'quantity' => 1, 'unit_price' => $note['grand_total'], 'line_total' => $note['grand_total'], 'tax_rate' => 0, 'tax_total' => 0)));
			pg_accounting_sync_erp_event('erp.invoice.created', array('id' => $id, 'direction' => 'sales', 'doc_type' => $note['doc_type'], 'status' => 'issued', 'order_id' => $note['order_id'], 'order_ids' => erp_invoice_orders($note), 'parent_invoice_id' => ($note['doc_type'] === 'return') ? ($note['parent_invoice_id'] ?? 50) : 0));
			break;
		case 'receivable':
			$books->receivable = $id;
			break;
		case 'note_cancel':
			$erp[$id]['invoice']['status'] = 'cancelled';
			db_q("UPDATE erp_invoices SET status = 'cancelled' WHERE id = ?", array($id));
			pg_accounting_sync_erp_event('erp.invoice.cancelled', array('id' => $id, 'direction' => 'sales', 'doc_type' => 'return', 'status' => 'cancelled', 'order_id' => 1, 'order_ids' => array(1), 'parent_invoice_id' => 50));
			break;
		case 'payout':
			insert('erp_cash_transactions', $step[2] + array('id' => $id, 'doc_id' => $id, 'order_id' => 1));

			if (empty($step[3])) {
				pg_accounting_sync_erp_event('erp.receipt.created', array('id' => $id, 'direction' => $step[2]['doc_type'] ?? 'payment', 'invoice_id' => 0));
			}
			break;
		case 'payout_cancel':
			insert('erp_cash_transactions', array('id' => $id + 1000, 'doc_type' => 'cancel', 'doc_id' => $id, 'direction' => 'in', 'amount' => 0));
			pg_accounting_sync_erp_event('erp.receipt.cancelled', array('id' => $id, 'direction' => 'payment'));
			break;
		case 'payout_gone':
			db_q("DELETE FROM erp_cash_transactions WHERE id = ?", array($id));
			break;
		case 'receipt':
			insert('erp_cash_transactions', $step[2] + array('id' => $id, 'direction' => 'in', 'doc_type' => 'collection', 'description' => 'Receipt ' . $id));
			insert('erp_account_transactions', array('id' => $id + 500, 'doc_type' => $step[2]['doc_type'] ?? 'collection', 'doc_id' => $id));
			settle($id, $step[3]);
			pg_accounting_sync_erp_event('erp.receipt.created', array('id' => $id, 'direction' => $step[2]['doc_type'] ?? 'collection', 'invoice_id' => $step[3] ? reset($step[3])[0] : 0));
			break;
		case 'settle':
			settle($id, $step[2]);
			pg_accounting_sync_receipt_changed($id);
			break;
		case 'receipt_cancel':
			settle($id, array());
			insert('erp_cash_transactions', array('id' => $id + 1000, 'doc_type' => 'cancel', 'doc_id' => $id, 'direction' => 'out', 'amount' => 0));
			pg_accounting_sync_erp_event('erp.receipt.cancelled', array('id' => $id, 'direction' => 'collection'));
			break;
		case 'invoice_cancel':
			foreach ($step[3] as $receipt_id) {
				settle($receipt_id, array());
			}

			$erp[$id]['invoice']['status'] = 'cancelled';
			db_q("UPDATE erp_invoices SET status = 'cancelled' WHERE id = ?", array($id));
			pg_accounting_sync_erp_event('erp.invoice.cancelled', array('id' => $id, 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'cancelled', 'order_ids' => $step[2], 'parent_invoice_id' => 0));
			break;
		case 'unpaid':
			db_q("UPDATE orders SET paid_at = 0, last_modified_timestamp = last_modified_timestamp + 1 WHERE id = ?", array($id));
			break;
		case 'orders':
			// Every order is read, whenever it changed.
			file_put_contents($read_to, '0:0');
			pg_accounting_sync_queue_orders();
			unlink($read_to);
			break;
		case 'retry':
			db_q("UPDATE accounting_sync SET status = 'waiting', attempts = 0, last_error = '', updated_at = created_at + 60 WHERE status = 'failed' AND local_table = 'erp_cash_transactions' AND local_id = ?", array($id));
			break;
		case 'mark':
			pg_accounting_sync_queue_refunds();
			break;
		case 'account':
			$context['accounts'][$id]['id'] = $step[2];
			break;
		case 'marked':
			foreach ($lines[$id] as $index => $line) {
				$lines[$id][$index]['on_behalf'] = ($line['order_item_id'] === $step[2]) ? $step[3] : ($line['on_behalf'] ?? 0);
			}
			break;
		case 'again':
			db_q("UPDATE accounting_sync SET status = 'waiting', attempts = 0, updated_at = created_at + 60 WHERE status IN ('waiting', 'failed')");
			break;
		case 'rates':
			$out[] = $GLOBALS['rates_asked'] = pg_accounting_sync_exchange_first_ids(array_column(db_items("SELECT local_id FROM accounting_sync WHERE kind = 'refund' AND local_table = 'orders'"), 'local_id'));
			break;
		case 'run':
			foreach (db_items("SELECT * FROM accounting_sync WHERE status = 'waiting' ORDER BY id") as $row) {
				$kinds = array('sale' => 'sale', 'payment' => 'payment_row', 'refund' => 'refund');
				$outcome = call_user_func('pg_accounting_sync_' . $service . '_' . $kinds[$row['kind']], $context, $row);
				pg_accounting_sync_update((int) $row['id'], pg_accounting_sync_after_attempt($row, $outcome, time()));
			}
			break;
		case 'books':
			$live = array_filter($books->records, function ($record) { return $record['live'] && !in_array($record['type'], array('Payment', 'Purchase', 'other'), true); });
			$out[] = array('clearing' => $books->money('clearing'), 'bank' => $books->money('bank'),
				'booked' => array_combine(array('income', 'behalf', 'behalf2'), array_map(array($books, 'booked'), array('income', 'behalf', 'behalf2'))), 'items' => $books->items,
				'tax' => array_sum(array_map(function ($record) { return $record['side'] * $record['tax']; }, $live)),
				'records' => array_values(array_map(function ($record) {
					return array('type' => $record['type'], 'total' => $record['total'], 'tax' => $record['tax'], 'lines' => $record['lines'], 'text' => $record['text']);
				}, $live)),
				'rows' => array_column(db_items("SELECT kind || ' ' || local_table || ' ' || local_id AS name, status || ' ' || last_error AS state FROM accounting_sync WHERE status IS NOT NULL AND kind IN ('sale', 'payment', 'refund')"), 'state', 'name'),
				'lost' => ($books->lost === ''), 'calls' => $books->calls, 'lists' => $books->lists,
				'payments' => array_values(array_map(function ($record) { return $record['total']; }, array_filter($books->records, function ($record) { return $record['live'] && ($record['type'] === 'Payment'); }))),
				'sent' => $books->sent, 'paid' => $books->paid(),
				'invoices' => array_values(array_map(function ($record_id, $record) use ($books) { return array($record['total'], $books->received_of($record_id)); }, array_keys($live), $live)),
				'references' => array_values(array_map(function ($record) { return $record['fields']['Reference'] ?? ''; }, $live)),
				'notes' => array_values(array_map(function ($record) { return $record['note'] ?? ''; }, $live)));
			break;
	}
}

echo json_encode($out);
