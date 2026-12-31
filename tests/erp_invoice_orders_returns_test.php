<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for returns on an invoice of several orders: the lines, the sold and
 * the returned total of one order (includes/erp/invoice_orders.php), a return
 * that spans orders (erp_return_build()), the notes of the return screen, and
 * who asks what.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/refund_cover.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/auto_receipt_writer.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/return_unsent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_tickets.php');

// Two pieces at $price with 20% on top, of one order.
function erp_invoice_orders_returns_test_line($id, $order_id, $price, $returned = 0)
{
	return array(
		'id' => $id, 'order_id' => $order_id, 'product_id' => $id, 'description' => 'Line ' . $id, 'unit_code' => 'C62', 'quantity' => 2, 'unit_price' => $price,
		'discount_rate' => 0, 'discount_amount' => 0, 'tax_rate' => 20, 'tax_total' => (int) round($price * 0.4), 'tax2_rate' => 0, 'tax2_amount' => 0,
		'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0, 'vat_exemption_code' => '', 'line_total' => 2 * $price,
		'returned_qty' => $returned, 'remaining_qty' => 2 - $returned, 'returned_line_total' => $returned * $price, 'returned_discount' => 0,
		'returned_tax' => (int) round($returned * $price * 0.2), 'returned_tax2' => 0, 'returned_withholding' => 0,
	);
}

function test_erp_invoice_orders_returns_lines_of_one_order()
{
	$lines = array(array('id' => 1, 'order_id' => 21), array('id' => 2, 'order_id' => 22), array('id' => 3, 'order_id' => 21));

	pg_assert_same(array(1, 3), array_column(erp_invoice_order_lines(array('order_id' => 0), $lines, 21), 'id'));
	pg_assert_same(array(), erp_invoice_order_lines(array('order_id' => 0), $lines, 9), 'an order that is not on it');
	pg_assert_same(array(1, 2), array_column(erp_invoice_order_lines(array('order_id' => 5), array(array('id' => 1, 'order_id' => 0), array('id' => 2)), 5), 'id'), 'lines from before the column are the header\'s');
}

// Each order is worked out as if it stood alone on the paper.
function test_erp_invoice_orders_returns_a_return_over_two_orders()
{
	$lines = array(erp_invoice_orders_returns_test_line(1, 21, 3333), erp_invoice_orders_returns_test_line(2, 22, 5001), erp_invoice_orders_returns_test_line(3, 23, 700));

	$built = erp_return_build($lines, array(1 => 1, 2 => 1));
	$first = erp_return_build(array($lines[0]), array(1 => 1));
	$second = erp_return_build(array($lines[1]), array(2 => 1));

	pg_assert_same('', $built['error']);
	pg_assert_same(array(1, 2), array_column($built['lines'], 'parent_line_id'));
	pg_assert_same($first['totals']['grand_total'] + $second['totals']['grand_total'], $built['totals']['grand_total']);
	pg_assert_same(array_merge($first['lines'], $second['lines']), $built['lines']);
	pg_assert_false($built['is_full']);

	$all = erp_return_build($lines, array(1 => 2, 2 => 2, 3 => 2));
	pg_assert_true($all['is_full']);
	pg_assert_same((int) array_sum(array_column($lines, 'line_total')) + (int) array_sum(array_column($lines, 'tax_total')), $all['totals']['grand_total'], 'all of it is the invoice');

	pg_assert_same($first['lines'], erp_return_build($lines, array(1 => 1, 2 => 0))['lines'], 'one order alone');
	pg_assert_false(erp_return_build($lines, array(1 => 2))['is_full'], 'a whole order is not the whole invoice');
}

// A credit of one order comes back with that order's goods, not with others'
// of the same rate.
function test_erp_invoice_orders_returns_a_credit_line_stays_with_its_order()
{
	$lines = array(erp_invoice_orders_returns_test_line(1, 21, 5000), erp_invoice_orders_returns_test_line(2, 21, -1500), erp_invoice_orders_returns_test_line(3, 22, 5000));

	pg_assert_same(array(3), array_column(erp_return_build($lines, array(3 => 2))['lines'], 'parent_line_id'));
	pg_assert_same(12000, erp_return_build($lines, array(3 => 2))['totals']['grand_total']);
	pg_assert_same(8400, erp_return_build($lines, array(1 => 2))['totals']['grand_total'], 'the goods of its own order bring it back');
	pg_assert_same(20400, erp_return_build($lines, array(1 => 2, 3 => 2))['totals']['grand_total']);
}

function test_erp_invoice_orders_returns_one_refusal_refuses_all()
{
	$lines = array(erp_invoice_orders_returns_test_line(1, 21, 3333), erp_invoice_orders_returns_test_line(2, 22, 5001, 1));

	pg_assert_true(erp_return_build($lines, array(1 => 1, 2 => 2))['error'] !== '', 'more than the second order has left');
	pg_assert_same(erp_return_build(array($lines[0]), array())['error'], erp_return_build($lines, array())['error'], 'nothing chosen');
}

function test_erp_invoice_orders_returns_what_is_left_of_one_order()
{
	$lines = array(erp_invoice_orders_returns_test_line(1, 21, 5000, 1), erp_invoice_orders_returns_test_line(2, 21, -1500), erp_invoice_orders_returns_test_line(3, 22, 5000), erp_invoice_orders_returns_test_line(4, 21, 100, 2));

	pg_assert_same(array(1 => 1.0), erp_return_order_left($lines, 21));
	pg_assert_same(array(3 => 2.0), erp_return_order_left($lines, 22));
}

function test_erp_invoice_orders_returns_goods_of_one_order_not_sent()
{
	$lines = array(21 => array(array('id' => 1), array('id' => 2)), 22 => array(array('id' => 3)), 23 => array(array('id' => 4)));

	$joined = erp_return_unsent_joined(array(21 => array('units' => 2, 'lines' => array(1 => 2)), 22 => array('units' => 0, 'lines' => null), 23 => array('units' => 1, 'lines' => null)), $lines);
	pg_assert_same(array('units' => 3, 'lines' => array(1 => 2, 3 => 0, 4 => 0), 'orders' => array(21, 23)), $joined);
	pg_assert_same(array(0.0, 0.0, 2.0), array(erp_return_unsent_preset($joined, 1, 2), erp_return_unsent_preset($joined, 2, 1), erp_return_unsent_preset($joined, 3, 2)), 'the lines of an order that was sent open as before');

	pg_assert_same(array('units' => 0, 'lines' => null, 'orders' => array()), erp_return_unsent_joined(array(21 => array('units' => 0, 'lines' => array(1 => 0))), $lines));
}

function test_erp_invoice_orders_returns_notes_lead_to_each_order()
{
	foreach (array(erp_return_unsent_html(3, 0, true, array(21 => 1021, 23 => 1023)), pg_return_erp_orders_tickets_html(3, array(21 => 1021, 23 => 1023), true)) as $note) {
		pg_assert_contains(': 3.', $note);
		pg_assert_contains('href="add_return.php?order_id=21"', $note);
		pg_assert_contains('href="add_return.php?order_id=23"', $note);
		pg_assert_contains('Order #1023', $note);
	}

	$note = erp_return_unsent_html(3, 0, false, array(21 => 1021));
	pg_assert_contains('Order #1021', $note);
	pg_assert_false(strpos($note, 'add_return.php'), 'no way to a screen this person may not open');
	pg_assert_same('', pg_return_erp_orders_tickets_html(0, array(), true));
}

// Invoice 1 is of order 11, its lines from before the column. 2 is of orders
// 21 and 22; 3 and 4 return lines of it, 5 is a cancelled return.
function erp_invoice_orders_returns_test_run($column, $script)
{
	return pg_test_php_run('
define("PG_ERP_ENTRY", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
$column = ' . var_export($column, true) . ';
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function pg_schema_has($table, $name = null) { return $GLOBALS["column"]; }
function waf_table_has_column($table, $column) { return true; }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ""; }
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, order_id INT, direction TEXT, doc_type TEXT, status TEXT, parent_invoice_id INT)");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, line_no INT, line_total INT, discount_amount INT, tax_total INT, withholding_amount INT" . ($column ? ", order_id INT" : "") . ")");
foreach (array(array(1, 11, "invoice", "issued", 0), array(2, 0, "invoice", "issued", 0), array(3, 0, "return", "issued", 2), array(4, 0, "return", "issued", 2), array(5, 0, "return", "cancelled", 2)) as $row) {
	$pdo->exec("INSERT INTO erp_invoices VALUES (" . $row[0] . ", " . $row[1] . ", \'sales\', \'" . $row[2] . "\', \'" . $row[3] . "\', " . $row[4] . ")");
}
foreach (array(array(1, 0, 5000), array(2, 21, 10000), array(2, 22, 20000), array(2, 22, 3000), array(3, 22, 2000), array(3, 21, 700), array(4, 22, 500), array(5, 21, 9000)) as $at => $row) {
	$pdo->exec("INSERT INTO erp_invoice_items VALUES (" . ($at + 1) . ", " . $row[0] . ", 1, " . $row[2] . ", 100, 200, 10" . ($column ? ", " . $row[1] : "") . ")");
}
require $pg_dir . "/includes/erp/invoice_orders.php";
$out = array();
' . $script . '
echo json_encode($out);');
}

function test_erp_invoice_orders_returns_totals_and_conditions_of_one_order()
{
	$script = '
$paper = array("id" => 2, "order_id" => 0);
$out["shares"] = array(erp_invoice_shares_order($paper, 21), erp_invoice_shares_order($paper, 11), erp_invoice_shares_order(array("id" => 1, "order_id" => 11), 11), erp_invoice_shares_order($paper, 0));
$out["of"] = array(erp_sales_invoices_of_order(11), erp_sales_invoices_of_order(21), erp_sales_invoices_of_order(0));
$out["names"] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_names_order_sql("i", "21") . " ORDER BY i.id"));
$out["own"] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_names_order_sql("i", "11") . " ORDER BY i.id"));
$out["lines"] = array_map("intval", db_values("SELECT " . erp_invoice_line_order_sql("l", "i") . " FROM erp_invoice_items l INNER JOIN erp_invoices i ON i.id = l.invoice_id WHERE i.id < 3 ORDER BY l.id"));
if ($column) { $out["sums"] = array(erp_invoice_order_sold(2, 21), erp_invoice_order_sold(2, 22), erp_invoice_order_returned(2, 21), erp_invoice_order_returned(2, 22)); }';

	$run = erp_invoice_orders_returns_test_run(true, $script);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false), $run['shares']);
	pg_assert_same(array(array(1), array(2), array()), $run['of']);
	pg_assert_same(array(2, 3, 5), $run['names'], 'the invoice and the returns that hold a line of it');
	pg_assert_same(array(1), $run['own']);
	pg_assert_same(array(11, 21, 22, 22), $run['lines']);
	pg_assert_same(array(10090, 23180, 790, 2680), $run['sums'], 'without the discount and what is withheld; a cancelled return gives nothing back');

	$run = erp_invoice_orders_returns_test_run(false, $script);
	pg_assert_same(array(false, false, false, false), $run['shares'], 'before the upgrade the header answers alone');
	pg_assert_same(array(array(1), array(), array()), $run['of']);
	pg_assert_same(array(array(), array(1)), array($run['names'], $run['own']));
	pg_assert_same(array(11, 0, 0, 0), $run['lines']);
}

function test_erp_invoice_orders_returns_writers_ask_the_lines()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');

	pg_assert_contains("erp_invoice_line_order_set_sql(\$line_orders[(int) \$line['parent_line_id']] ?? 0)", $source, 'a return line takes the order of the line it gives back');
	pg_assert_contains("\$orders = \$is_return ? array() : erp_invoice_orders(\$invoice);", $source, 'a cancel frees every order');
	pg_assert_contains("\" AND erp_invoice_id = '\" . \$invoice_id . \"'\"", $source, 'but none that stands on another invoice by now');
}

// A corrected shipment asks for the invoice the order stands on, shared or
// not; what the invoice then states is erp_invoice_ship_date_follow()'s.
function test_erp_invoice_orders_returns_a_corrected_shipment_reaches_a_shared_invoice()
{
	$file = var_export(PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php', true);
	$ran = pg_test_php_run(<<<PHP
\$dir = sys_get_temp_dir() . '/pg_ship_' . getmypid();
mkdir(\$dir . '/includes/erp', 0700, true);
file_put_contents(\$dir . '/includes/erp/bootstrap.php', '<?php ');
define('PG_FUNCTIONS_DIR', \$dir);
define('ERP_ENABLED', true);
// Order 22 stands on a shared invoice: no header names it.
function db_value(\$sql) { return ''; }
function erp_invoice_of_order(\$order_id) { return (\$order_id === 22) ? 7 : 0; }
require $file;
\$out = array(pg_shipment_correction_invoiced(22), pg_shipment_correction_invoiced(23));
unlink(\$dir . '/includes/erp/bootstrap.php');
rmdir(\$dir . '/includes/erp');
rmdir(\$dir . '/includes');
rmdir(\$dir);
print json_encode(\$out);
PHP
	);

	pg_assert_same(array(true, false), $ran);
}

// A payment service marks one order paid while its shared invoice is open, and
// no receipt is written. Once the invoice is cancelled the card has to say so.
function test_erp_invoice_orders_returns_a_freed_paid_order_says_it_has_no_receipt()
{
	$ran = pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir);\n" . pg_test_function_source('erp_auto_receipt_freed_note') . <<<'PHP'

$live = 0; $number = 'INV-7'; $receipt = false;
function pg_schema_has() { return false; }
function erp_order_billable_statuses() { return array('complete', 'exported'); }
function erp_invoice_of_order($id) { return $GLOBALS['live']; }
function erp_sales_invoices_of_order($id) { return array(7); }
function db_value($sql) { $GLOBALS['sql'] = $sql; return $GLOBALS['number']; }
function erp_order_payment_has_receipt($id) { return $GLOBALS['receipt']; }
function erp_order_invoice_account_id($order) { return 3; }
function erp_can_record_receipt() { return true; }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'][0], $text['string']) : $text; }
function erp_auto_receipt_note_html($text, array $links) { return $text . '|' . $links[0]['url']; }
$order = array('id' => 22, 'status' => 'complete', 'paid_at' => 5, 'total' => 100);
$out = array(erp_auto_receipt_freed_note($order));
$out[] = $sql;
$out[] = erp_auto_receipt_freed_note(array('paid_at' => 0) + $order);
$out[] = erp_auto_receipt_freed_note(array('status' => 'cancelled') + $order);
$out[] = erp_auto_receipt_freed_note(array('total' => 0) + $order);
$receipt = true;
$out[] = erp_auto_receipt_freed_note($order);
$receipt = false;
$live = 9;
$out[] = erp_auto_receipt_freed_note($order);
$live = 0;
$number = '';
$out[] = erp_auto_receipt_freed_note($order);
print json_encode($out);
PHP
	);

	pg_assert_same('', $ran['error'] ?? '');
	pg_assert_contains('INV-7', $ran[0]);
	pg_assert_contains('has no receipt', $ran[0]);
	pg_assert_contains('account_id=3&back_order=22', $ran[0]);
	pg_assert_contains("order_id = 0 AND status = 'cancelled'", $ran[1], 'an invoice of several orders, cancelled');
	pg_assert_same(array('', '', '', '', '', ''), array_slice($ran, 2), 'unpaid, cancelled, nothing to pay, a receipt, invoiced again, never on such an invoice');
	pg_assert_contains('erp_auto_receipt_freed_note($order)', pg_test_function_source('erp_auto_receipt_card_note'));
}
