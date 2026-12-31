<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Net Total on View Order, its print and My Account's order page
 * (pg_order_net_of(), includes/fn/order_page_facts.php): the total less the
 * money refunded or the goods credited on return invoices, whichever is more.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * The net figures of made-up orders, by name: refunded, credited, net.
 *
 * @param bool $erp the site has the ERP's tables
 * @return array|null null without pdo_sqlite
 */
function order_net_total_run($erp)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$erp = ' . ($erp ? 'true' : 'false') . ';' . <<<'PHP'

define('PG_FUNCTIONS_DIR', $pg_dir);
define('BASE_CURRENCY_CODE', 'USD');
define('ERP_ENABLED', 0);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE orders (id INTEGER, note TEXT, total INTEGER, status TEXT DEFAULT 'complete', refunded_amount INTEGER DEFAULT 0, erp_invoice_id INTEGER DEFAULT 0, charged_currency TEXT DEFAULT '', charged_rate REAL DEFAULT 0, gift_card_short INTEGER DEFAULT 0, return_paid INTEGER DEFAULT 0, follows_order_id INTEGER DEFAULT 0, follows_kind TEXT DEFAULT '')");
$pdo->exec("INSERT INTO orders (id, note, total, refunded_amount, erp_invoice_id, charged_currency, charged_rate) VALUES
	(1, 'part paid', 91982, 8572, 11, '', 0),
	(2, 'on account', 22294, 0, 12, '', 0),
	(3, 'refund, no return invoice', 31428, 5000, 13, '', 0),
	(4, 'same goods', 59593, 28165, 14, '', 0),
	(5, 'return cancelled', 59593, 0, 15, '', 0),
	(6, 'other currency', 59593, 0, 16, 'EUR', 1.12),
	(7, 'refunded in full', 31428, 31428, 17, '', 0),
	(8, 'exchanged', 37428, 0, 18, '', 0),
	(9, 'no invoice', 31428, 0, 0, '', 0),
	(10, 'credited above the total', 5000, 0, 19, '', 0),
	(12, 'refund above the return', 59593, 30000, 20, '', 0)");
$pdo->exec("INSERT INTO orders (id, note, total, return_paid, follows_order_id, follows_kind) VALUES (11, 'the exchange', 5000, 4500, 8, 'exchange')");
if ($erp) {
	$pdo->exec("CREATE TABLE erp_invoices (id INTEGER, parent_invoice_id INTEGER, doc_type TEXT, status TEXT, currency TEXT, grand_total INTEGER, grand_total_base INTEGER, order_id INTEGER DEFAULT 0)");
	$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER, invoice_id INTEGER, order_id INTEGER, line_total INTEGER, discount_amount INTEGER, tax_total INTEGER, withholding_amount INTEGER)");
	$pdo->exec("INSERT INTO erp_invoices (id, parent_invoice_id, doc_type, status, currency, grand_total, grand_total_base) VALUES
		(30, 11, 'return', 'issued', 'USD', 28165, 28165), (31, 11, 'return', 'issued', 'USD', 32389, 32389),
		(32, 12, 'return', 'issued', 'USD', 5000, 5000),
		(33, 14, 'return', 'issued', 'USD', 28165, 28165),
		(34, 15, 'return', 'cancelled', 'USD', 28165, 28165),
		(35, 16, 'return', 'issued', 'EUR', 28165, 31545),
		(36, 17, 'return', 'issued', 'USD', 31428, 31428),
		(37, 18, 'return', 'issued', 'USD', 6000, 6000),
		(38, 19, 'return', 'issued', 'USD', 8000, 8000),
		(39, 20, 'return', 'issued', 'USD', 28165, 28165)");
}
$asked = 0;
function sqlite_rows($sql) { return $GLOBALS['pdo']->query(str_replace(array('GREATEST(', 'LEAST(', ' AS SIGNED)'), array('MAX(', 'MIN(', ' AS INTEGER)'), $sql))->fetchAll(PDO::FETCH_ASSOC); }
function pg_schema_has($table, $column = '') { return $GLOBALS['erp'] || !in_array($column, array('erp_invoice_id', 'parent_invoice_id'), true); }
function db_value($sql) { $GLOBALS['asked']++; $rows = sqlite_rows($sql); return $rows ? reset($rows[0]) : ''; }
function db_item($sql) { $rows = sqlite_rows($sql); return $rows ? $rows[0] : null; }
function pg_order_line_given_back_sql($line) { return ''; }
require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/fn/customer_values.php';
require $pg_dir . '/includes/fn/order_page_facts.php';
$said = array();
foreach (sqlite_rows('SELECT * FROM orders ORDER BY id') as $row) {
	$note = $row['note'];
	unset($row['note']);
	$net = pg_order_net_of($row);
	// A caller whose row lacks the invoice's id gets the same answer.
	unset($row['erp_invoice_id']);
	$said[$note] = (pg_order_net_of($row) === $net) ? array($net['refunded'], $net['credited'], $net['net']) : 'differs';
}
echo json_encode($said);
PHP
	);
}

function test_order_net_total_takes_off_goods_credited_on_return_invoices()
{
	$said = order_net_total_run(true);

	if ($said === null) {
		return;
	}

	pg_assert_same('', (string) ($said['error'] ?? ''));

	foreach (array(
		'part paid' => array(8572, 51982, 31428),
		'on account' => array(0, 5000, 17294),
		'refund, no return invoice' => array(5000, 0, 26428),
		'same goods' => array(28165, 0, 31428),
		'return cancelled' => array(0, 0, 59593),
		'other currency' => array(0, 28165, 31428),
		'refunded in full' => array(31428, 0, 0),
		'exchanged' => array(0, 1500, 35928),
		'the exchange' => array(0, 0, 5000),
		'no invoice' => array(0, 0, 31428),
		'credited above the total' => array(0, 5000, 0),
		'refund above the return' => array(30000, 0, 29593),
	) as $order => $expected) {
		pg_assert_same($expected, $said[$order], $order . ': refunded, credited, net');
	}
}

function test_order_net_total_without_the_erp_tables_is_less_the_refund_alone()
{
	$said = order_net_total_run(false);

	if ($said === null) {
		return;
	}

	pg_assert_same(array(8572, 0, 83410), $said['part paid']);
	pg_assert_same(array(0, 0, 22294), $said['on account']);
	pg_assert_same(array(28165, 0, 31428), $said['same goods']);
}

function order_net_total_money($minor)
{
	return '$' . number_format($minor / 100, 2);
}

function test_order_page_names_the_credited_part_in_a_line_of_its_own()
{
	$order = array('status' => 'complete', 'total' => '91982', 'refunded_amount' => '8572');
	$html = pg_order_page_state_html($order, 'order_net_total_money', 60554);

	pg_assert_contains(lang('Total Refunded') . ': $85.72<br />' . lang('Credited on return invoices') . ': $519.82<br />' . lang('Net Total') . ': $314.28', $html, 'refunded, credited, net');
	pg_assert_same(false, strpos($html, '<a '), 'no link to an invoice');

	$html = pg_order_page_state_html(array('status' => 'complete', 'total' => '22294', 'refunded_amount' => '0'), 'order_net_total_money', 5000);
	pg_assert_contains(lang('Credited on return invoices') . ': $50.00<br />' . lang('Net Total') . ': $172.94', $html, 'credited with no refund');
	pg_assert_same(false, strpos($html, lang('Total Refunded')), 'no money went back');

	pg_assert_same(pg_order_page_state_html(array('id' => 0) + $order, 'order_net_total_money'), pg_order_page_state_html($order, 'order_net_total_money', 8572), 'the return invoice names the refunded goods: nothing new');
}

function test_order_net_total_is_read_from_one_function_by_every_page()
{
	foreach (array('view_order.php', 'print_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('pg_order_net_of(', $source, $file);
		pg_assert_contains("lang('Credited on return invoices')", $source, $file);
		pg_assert_same(false, strpos($source, '$total_cents - $refunded_amount_cents'), $file . ': no sum of its own');
	}
}
