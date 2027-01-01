<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the ERP's side of a restored order (includes/erp/order_restored.php)
 * over an SQLite database held in memory: which invoice an order stands on
 * once one of its own was returned in full, what its money still holds after
 * the payments back, and where the money of the returned invoice goes. The
 * real functions are read into a namespace beside stand-ins for the ledger.
 * Prints the answers as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_restored_erp_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderRestoredErp;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_ERP_ENTRY', true);

$pdo = new \PDO('sqlite::memory:');
$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, erp_invoice_id INTEGER)");
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, order_id INTEGER, direction TEXT DEFAULT 'sales', doc_type TEXT DEFAULT 'invoice', status TEXT DEFAULT 'issued', full_number TEXT, issue_date TEXT DEFAULT '',
	parent_invoice_id INTEGER DEFAULT 0, grand_total INTEGER, gift_card_total INTEGER DEFAULT 0, exchange_rate REAL DEFAULT 1, currency TEXT DEFAULT 'TRY')");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INTEGER, order_id INTEGER)");
$pdo->exec("CREATE TABLE settlements (id INTEGER PRIMARY KEY, invoice_id INTEGER, account_txn_id INTEGER, amount INTEGER)");
$pdo->exec("CREATE TABLE erp_account_transactions (id INTEGER PRIMARY KEY, doc_type TEXT)");

$rows = array();
$did = array();
$refuse = false;

function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($text) { $GLOBALS['did'][] = 'log: ' . $text; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function erp_query($sql) { global $pdo; return $pdo->exec($sql); }
function erp_db_error() { return 'error'; }
function erp_invoice_line_orders_ready() { return true; }
function erp_order_flow_money_currency($row) { return $row['currency']; }
function erp_fx_day_rate($code, $date, $currency, $rate) { return $rate; }
function erp_fx_money_sum($rows, $code, $rate_of, $rate) { return array('amount' => array_sum(array_column($rows, 'amount')), 'slack' => 0); }
function erp_order_money_own_rows($invoice, $order_id) { return $GLOBALS['rows']; }
function erp_invoice_order_share($invoice, $order_id) { return (count(erp_invoice_orders($invoice)) > 1) ? array('total' => (int) $invoice['grand_total'] - 1000, 'returned' => erp_invoice_returned_total($invoice['id'])) : null; }
function erp_order_flow_own_returns($returns, $order_id) { return $returns; }
function erp_invoice_orders($invoice) { return array_unique(array_map('intval', array_column(db_items("SELECT order_id FROM erp_invoice_items WHERE invoice_id = " . (int) $invoice['id']), 'order_id'))); }
function erp_unsettle_gift_card($invoice_id, $by) { $GLOBALS['did'][] = 'gift card of ' . $invoice_id; return true; }
function pg_erp_settlements_sql($where) { return '(SELECT * FROM settlements e WHERE ' . $where . ')'; }
function erp_settlement_remove($id, $by, $owner) { $GLOBALS['did'][] = 'freed ' . $id; erp_query('DELETE FROM settlements WHERE id = ' . (int) $id); return array('success' => !$GLOBALS['refuse'], 'error' => $GLOBALS['refuse'] ? 'locked' : ''); }
function erp_txn_unallocated($txn_id) { return 5000; }
function erp_invoice_open_amount($invoice_id) { return 4000 - (int) db_value('SELECT SUM(amount) FROM settlements WHERE invoice_id = ' . (int) $invoice_id); }
function erp_settlement_allocate($data) { $GLOBALS['did'][] = 'tied ' . $data['amount'] . ' of ' . $data['account_txn_id'] . ' to ' . $data['invoice_id']; erp_query('INSERT INTO settlements (invoice_id, account_txn_id, amount) VALUES (' . $data['invoice_id'] . ', ' . $data['account_txn_id'] . ', ' . $data['amount'] . ')'); return array('success' => true, 'error' => ''); }

// The functions of the real files these stories go through.
foreach (array(
	'invoice_orders' => array('erp_invoice_of_order', 'erp_invoice_last_of_order', 'erp_invoices_of_order'),
	'order_bridge' => array('erp_invoice_for_order'),
	'returns' => array('erp_invoice_returns', 'erp_invoice_returned_total'),
	'order_flow' => array('erp_order_flow_invoice_row', 'erp_order_flow_returned_in_full', 'erp_order_flow_money_count'),
) as $file => $names) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php');

	foreach ($names as $name) {
		$start = strpos($source, "\nfunction " . $name . '(');
		eval('namespace PgOrderRestoredErp;' . substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start));
	}
}

function erp_invoice_of_orders_sql($order_id, $alias = 'i') { return $alias . '.order_id = ' . (int) $order_id; }

$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/order_restored.php');
eval('namespace PgOrderRestoredErp; ?>' . preg_replace('/^require_once\(.*\);\s*$/m', '', $source));

/**
 * One order (id 7) with its invoices; $invoices: id => total, returned
 * (null: no return), status; $more: the orders beside it on an invoice.
 */
function shop($pointer, array $invoices, array $beside = array())
{
	foreach (array('orders', 'erp_invoices', 'erp_invoice_items', 'settlements', 'erp_account_transactions') as $table) {
		erp_query('DELETE FROM ' . $table);
	}

	erp_query('INSERT INTO orders VALUES (7, ' . $pointer . ')');

	foreach ($invoices as $id => $invoice) {
		erp_query("INSERT INTO erp_invoices (id, order_id, full_number, grand_total, status) VALUES (" . $id . ", " . ($beside ? 0 : 7) . ", 'F" . $id . "', " . $invoice[0] . ", '" . ($invoice[2] ?? 'paid') . "')");

		foreach (array_merge(array(7), $beside) as $order_id) {
			erp_query('INSERT INTO erp_invoice_items VALUES (' . $id . ', ' . $order_id . ')');
		}

		if ($invoice[1] !== null) {
			erp_query("INSERT INTO erp_invoices (id, order_id, doc_type, full_number, grand_total, parent_invoice_id) VALUES (" . ($id + 100) . ", 7, 'return', 'R" . $id . "', " . $invoice[1] . ", " . $id . ")");
		}
	}

	$GLOBALS['did'] = array();
}

$out = array();

// Whether the order lets go of its invoice, and which one it stands on then.
foreach (array(
	'stands'           => array(10, array(10 => array(4000, null))),
	'returned in part' => array(10, array(10 => array(4000, 1500))),
	'returned in full' => array(10, array(10 => array(4000, 4000))),
	'cancelled'        => array(0, array(10 => array(4000, null, 'cancelled'))),
	'free order'       => array(10, array(10 => array(0, 0))),
	'shared'           => array(10, array(10 => array(4000, 4000)), array(8)),
	'never pointed at' => array(0, array(10 => array(4000, null))),
) as $name => $story) {
	shop($story[0], $story[1], $story[2] ?? array());
	$before = erp_invoice_of_order(7);
	$freed = erp_order_returned_invoice_free(7);
	$out['free'][$name] = array((int) $before, $freed, (int) erp_invoice_of_order(7), count(erp_order_invoices_let_go(7)));
}

// An invoice of 50.00 on which 40.00 are this order's: what a restore says.
foreach (array('own' => array(5000, 5000, array()), 'a part' => array(5000, 1500, array(8)), 'all of it' => array(5000, 4000, array(8)), 'nothing back' => array(5000, null, array(8))) as $name => $story) {
	shop(10, array(10 => array($story[0], $story[1])), $story[2]);
	$share = erp_order_returned_share(7);
	$out['share'][$name] = ($share === null) ? null : array($share['invoice'], array_column($share['returns'], 'full_number'));
}

// The new invoice beside the one the order let go of.
shop(11, array(10 => array(4000, 4000), 11 => array(4000, null)));
$out['beside'] = array((int) erp_invoice_of_order(7), array_map('intval', array_column(erp_order_invoices_let_go(7), 'id')), erp_order_let_go_card(erp_order_invoices_let_go(7)));

// A receipt of 4000 closed the first; it closes the second.
foreach (array('moved' => false, 'refused' => true) as $name => $refuse) {
	shop(11, array(10 => array(4000, 4000), 11 => array(4000, null)));
	erp_query("UPDATE erp_invoices SET gift_card_total = 500 WHERE id = 10");
	erp_query("INSERT INTO settlements VALUES (1, 10, 21, 3500), (2, 10, 22, 500)");
	erp_query("INSERT INTO erp_account_transactions VALUES (21, 'collection'), (22, 'gift_card')");
	$out[$name] = array(erp_order_let_go_money_move(7, 11, 74), $did);
}

$refuse = false;

// What came in, what went back.
$money = function ($amount) { return array('amount' => $amount, 'amount_base' => $amount, 'currency' => 'TRY', 'doc_date' => '2030-01-01'); };

foreach (array(
	'none'            => array(array(4000), array()),
	'a part'          => array(array(4000), array(1500)),
	'all'             => array(array(4000), array(4000)),
	'all in two'      => array(array(2500, 1500), array(1500, 2500)),
	'no receipt, all' => array(array(), array(4000)),
	'no receipt, part' => array(array(), array(1000)),
) as $name => $story) {
	shop(10, array(10 => array(4000, null)));
	$rows = array('receipts' => array_map($money, $story[0]), 'refunds' => array_map($money, $story[1]));
	$back = erp_order_paid_back(7);
	$out['back'][$name] = array($back['amount'], $back['whole']);
}

shop(0, array());
$out['back']['no invoice'] = array(erp_order_paid_back(7)['amount'], erp_order_paid_back(7)['whole']);

echo '@@RESULT@@' . json_encode($out);
