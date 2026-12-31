<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an invoice of several orders is shown: the orders it names,
 * the headings over their lines, each order's part of it, and what an order's
 * documents card offers for an invoice it shares.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/india_papers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');

// Orders 11 (S-11), 21 (S-21, PO-7), 22 (S-22) and 24, which is gone.
// Invoice 1: of order 11, its lines without an order. 3: of 22 and 21, 300.00
// and 120.00, 10.00 of discount and 5.00 withheld on 21's. 4: typed. 5: of 21
// and 24, cancelled. 6 gives 100.00 of order 22's lines on 3 back, 7 did
// before it was cancelled. $script fills $out.
function erp_several_orders_test_run($column, $script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$run = pg_test_php_run('
define("PG_ERP_ENTRY", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
date_default_timezone_set("UTC");
$column = ' . var_export($column, true) . ';
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$asked = 0;
function pg_schema_has($table, $name = null) { return ($table !== "erp_invoice_items") || ($name !== "order_id") || $GLOBALS["column"]; }
function db_items($sql) { $GLOBALS["asked"]++; return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_values($sql) { return array_map("current", db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ""; }
function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), (array) $text["vars"] + array("", ""), $text["string"]) : $text; }
function erp_document_date($day) { return $day; }
function erp_order_link_html($id, $number, $exists) { return $exists ? "<a>" . $number . "</a>" : "#" . $id . " gone"; }
function erp_lock_refusal($date) { return ""; }
function erp_money_out_currency($amount, $code) { return $code . " " . $amount; }
$pdo->exec("CREATE TABLE orders (id INT, order_number TEXT, order_date INT, po_number TEXT)");
$pdo->exec("INSERT INTO orders VALUES (11, \'S-11\', 1767225600, \'\'), (21, \'S-21\', 1767312000, \'PO-7\'), (22, \'S-22\', 1767398400, \'\')");
$pdo->exec("CREATE TABLE erp_invoices (id INT, order_id INT, direction TEXT, doc_type TEXT, status TEXT, parent_invoice_id INT)");
$pdo->exec("INSERT INTO erp_invoices VALUES (1, 11, \'sales\', \'invoice\', \'issued\', 0), (3, 0, \'sales\', \'invoice\', \'issued\', 0), (4, 0, \'sales\', \'invoice\', \'issued\', 0),
	(5, 0, \'sales\', \'invoice\', \'cancelled\', 0), (6, 0, \'sales\', \'return\', \'issued\', 3), (7, 0, \'sales\', \'return\', \'cancelled\', 3)");
$pdo->exec("CREATE TABLE erp_invoice_items (invoice_id INT, line_no INT, line_total INT, discount_amount INT, tax_total INT, withholding_amount INT" . ($column ? ", order_id INT" : "") . ")");
foreach (array(array(1, 1, 5000, 0, 1000, 0, 0), array(3, 1, 25000, 0, 5000, 0, 22), array(3, 2, 10000, 1000, 2000, 500, 21), array(3, 3, 1500, 0, 0, 0, 21), array(4, 1, 700, 0, 0, 0, 0),
	array(5, 1, 100, 0, 0, 0, 21), array(5, 2, 100, 0, 0, 0, 24), array(6, 1, 9000, 0, 1000, 0, 22), array(7, 1, 25000, 0, 5000, 0, 22)) as $line) {
	$pdo->exec("INSERT INTO erp_invoice_items VALUES (" . implode(", ", $column ? $line : array_slice($line, 0, 6)) . ")");
}
$headers = $pdo->query("SELECT * FROM erp_invoices WHERE id < 6 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
require $pg_dir . "/includes/erp/invoice_orders.php";
$out = array();
' . $script . '
echo json_encode($out);');

	if ($run !== null) {
		pg_assert_same('', $run['error'] ?? '');
	}

	return $run;
}

function test_erp_several_orders_are_named_in_the_order_of_the_lines()
{
	$run = erp_several_orders_test_run(true, '
$asked = 0;
$read = erp_invoice_orders_read($headers);
$out["asked"] = $asked;
$out["read"] = $read[3];
foreach ($read as $id => $orders) { $out["text"][$id] = erp_invoice_orders_text($orders); $out["links"][$id] = erp_invoice_orders_links($orders); }
$out["list"] = array_column(erp_invoices_order_numbers($headers), "order_number", "id");
$out["headings"] = array_map("erp_invoice_order_heading", $read[5]);
$out["none"] = erp_invoices_order_numbers(array());');

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['asked'], 'two statements for the whole list');
	pg_assert_same(array(
		array('id' => 22, 'number' => 'S-22', 'day' => '2026-01-03', 'po_number' => '', 'exists' => true),
		array('id' => 21, 'number' => 'S-21', 'day' => '2026-01-02', 'po_number' => 'PO-7', 'exists' => true),
	), $run['read']);
	pg_assert_same(array(1 => 'S-11', 3 => 'S-22, S-21', 4 => '', 5 => 'S-21, #24'), $run['text']);
	pg_assert_same(array(1 => '<a>S-11</a>', 3 => '<a>S-22</a>, <a>S-21</a>', 4 => '', 5 => '<a>S-21</a>, #24 gone'), $run['links']);
	pg_assert_same(array(1 => 'S-11', 3 => 'S-22, S-21', 4 => '', 5 => 'S-21'), $run['list'], 'a list and a customer read no id of an order that is gone');
	pg_assert_same(array('Order S-21, 2026-01-02', 'Order #24'), $run['headings']);
	pg_assert_same(array(), $run['none']);
}

function test_erp_several_orders_each_order_finds_the_invoice_it_shares()
{
	$script = '
$found = function ($orders) { return array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_orders_in_sql("i", $orders) . " ORDER BY i.id")); };
$out["by_number"] = $found("SELECT orders.id FROM orders WHERE orders.order_number = \'S-21\'");
$out["by_id"] = $found("11");
$out["times"] = array(erp_invoice_orders_in_times(), substr_count(erp_invoice_orders_in_sql("i", "?"), "?"));
foreach (array(11, 21, 22, 24, 99) as $order) { $out["last"][$order] = erp_invoice_last_of_order($order); }';
	$run = erp_several_orders_test_run(true, $script);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(3, 5), $run['by_number'], 'by a line that names it');
	pg_assert_same(array(1), $run['by_id'], 'by the header');
	pg_assert_same(array(2, 2), $run['times']);
	pg_assert_same(array(11 => 1, 21 => 5, 22 => 3, 24 => 5, 99 => 0), $run['last'], 'the last one written, a cancelled one too, never a return');

	$run = erp_several_orders_test_run(false, $script);
	pg_assert_same(array(array(), array(1), array(1, 1)), array($run['by_number'], $run['by_id'], $run['times']), 'before the update the header answers alone');
	pg_assert_same(array(11 => 1, 21 => 0, 22 => 0, 24 => 0, 99 => 0), $run['last']);
}

function test_erp_several_orders_each_order_has_its_part()
{
	$run = erp_several_orders_test_run(true, '
$out["parts"] = erp_invoice_order_parts($headers[1], db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = 3"));
$out["whole"] = erp_invoice_order_parts($headers[0], db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = 1"));
foreach (array(array(1, 22), array(1, 21), array(0, 11), array(2, 11)) as $ask) { $out["share"][] = erp_invoice_order_share($headers[$ask[0]], $ask[1]); }');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(22 => 30000, 21 => 12000), $run['parts'], 'the discount and what is withheld are off its own order');
	pg_assert_same(array(11 => 6000), $run['whole'], 'an old line is its header\'s order\'s');
	pg_assert_same(array(array('total' => 30000, 'returned' => 10000), array('total' => 12000, 'returned' => 0), null, null), $run['share'],
		'a cancelled return gives nothing back; an invoice of one order and a typed one have no parts');
}

function test_erp_several_orders_lines_are_headed_once_an_order()
{
	$orders = array(array('id' => 7, 'number' => 'S-7', 'day' => ''), array('id' => 8, 'number' => '', 'day' => ''));
	$lines = array(
		array('order_id' => 7), array('order_id' => 7), array('order_id' => 8), array('order_id' => 0),
		array('order_id' => 7, 'is_on_behalf' => true), array('order_id' => 7, 'is_on_behalf' => true),
	);
	$first = lang(array('string' => 'Order {var:1}', 'vars' => 'S-7'));

	pg_assert_same(array($first, '', lang(array('string' => 'Order {var:1}', 'vars' => '#8')), '', $first, ''),
		array_column(erp_invoice_lines_headed($lines, $orders), 'order_heading'), 'the lines on the customer\'s behalf start their own run');
}

function test_erp_several_orders_the_template_prints_the_heading_above_the_line()
{
	$print = function ($several, $headings) {
		return erp_template_render(erp_invoice_default_template(), array(
			'invoice' => array('is_foreign' => false, 'order_number' => 'S-7, S-8', 'has_orders' => $several),
			'lines' => array_map(function ($heading) { return array('name' => 'N', 'order_heading' => $heading); }, $headings),
			'totals' => array(), 'label' => array('order_no' => 'L_order'),
		));
	};
	$html = $print(true, array('Order <7>', '', 'Order 8'));

	pg_assert_same(1, substr_count($html, 'Order &lt;7&gt;'));
	pg_assert_same(1, substr_count($html, 'Order 8'));
	pg_assert_contains('S-7, S-8', $html);
	pg_assert_same(2, substr_count($html, '<tr') - substr_count($print(true, array('', '', '')), '<tr'), 'and no row without a heading');
}

function test_erp_several_orders_one_indian_title_for_all_the_goods()
{
	$order = array('type' => '', 'billing_country' => 'IN');
	$sale = function ($rate, $reason = '') use ($order) {
		return array('order' => $order, 'lines' => array(array('ship_to_id' => 0, 'tax_rate' => $rate, 'tax_reason' => $reason)));
	};
	$exempt = null;

	foreach (pg_order_tax_reasons() as $key => $unused) {
		if (pg_order_tax_reason_is_goods($key)) {
			$exempt = $sale(0, $key);
			break;
		}
	}

	pg_assert_true($exempt !== null, 'a reason of the goods was found');
	pg_assert_same('bill', erp_india_title_of_orders(array($exempt, $exempt), 0, ''));
	pg_assert_same('invoice_and_bill', erp_india_title_of_orders(array($exempt, $sale(18)), 900, ''), 'one order\'s goods taxed, the other\'s exempt');
	pg_assert_same('', erp_india_title_of_orders(array($sale(18), $sale(18)), 900, ''));
	pg_assert_same('', erp_india_title_of_orders(array($exempt, $sale(0)), 0, ''), 'one order\'s goods are not told');
}

// The money card counts the invoice's money over all its orders and owes an
// order no more than its own lines that came back.
function test_erp_several_orders_money_is_owed_for_the_orders_own_lines()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

	$row = function ($amount) {
		return array(array('currency' => 'USD', 'amount' => $amount, 'amount_base' => $amount, 'doc_date' => '2026-01-05'));
	};
	$rate = function () { return 1.0; };
	$owed = function ($in, $worth, $back, $refunds = array(), $beside = array()) use ($rate) {
		return erp_order_flow_money_shared(array('currency' => 'USD', 'in' => 0, 'worth' => 0, 'owed' => 0), $in, $refunds,
			array('worth' => $worth, 'back' => $back, 'settled' => 0), $beside + array('receipts' => array(), 'refunds' => array(), 'settled' => 0), 'USD', $rate)['owed'];
	};

	pg_assert_same(20000, $owed($row(30000), 10000, 20000), '200.00 of 300.00 came back');
	pg_assert_same(0, $owed($row(30000), 10000, 0), 'the other order gets nothing of it');
	pg_assert_same(0, $owed($row(10000), 10000, 20000), 'a return of what was never paid');
	pg_assert_same(5000, $owed($row(30000), 10000, 20000, $row(15000)), 'less what went back already');
	pg_assert_same(20000, $owed($row(30000), 0, 20000, array(), array('refunds' => $row(10000))), 'both came back, the other is paid out');
	pg_assert_same(20000, $owed($row(10000), 10000, 20000, array(), array('receipts' => $row(20000))), 'the other order\'s receipt is on the same invoice');
}

// Goods of one order worth 200.00 were credited before the payment; the rest,
// 100.00, was paid, and goods of the other order worth 40.00 came back since.
function test_erp_several_orders_money_owed_is_offered_on_the_order_it_was_paid_for()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_flow.php');

	$row = function ($amount) {
		return array(array('currency' => 'USD', 'amount' => $amount, 'amount_base' => $amount, 'doc_date' => '2026-01-05'));
	};
	$owed = function ($back, $over, $refunds, $other) use ($row) {
		return erp_order_flow_money_shared(array('currency' => 'USD', 'in' => 0, 'worth' => 0, 'owed' => 0), $row(10000), $refunds, array('worth' => 6000, 'back' => $back, 'settled' => 0, 'over' => $over),
			array('receipts' => array(), 'refunds' => $other['refunds'], 'settled' => $other['settled'], 'over' => array($other)), 'USD', function () { return 1.0; })['owed'];
	};
	$none = array('over' => 0, 'refunds' => array(), 'settled' => 0);
	$paid = array('over' => 4000) + $none;

	pg_assert_same(0, $owed(20000, 0, array(), $paid), 'nothing came in for the credited goods');
	pg_assert_same(4000, $owed(4000, 4000, array(), $none), 'the order whose goods were paid for');
	pg_assert_same(0, $owed(4000, 4000, $row(4000), $none), 'paid back');
	pg_assert_same(0, $owed(20000, 0, array(), array('refunds' => $row(4000)) + $paid), 'and then neither is owed more');
	pg_assert_same(4000, $owed(20000, 0, array(), $none), 'a part paid before the goods came back is owed on the order that gave them back');
}

// Order 22's part of invoice 3 is 300.00, of 420.00.
function test_erp_several_orders_an_order_never_cancels_the_invoice_it_shares()
{
	$run = erp_several_orders_test_run(true, '
function erp_invoice_returned_total($id) { return 10000; }
function erp_invoice_returns($id) { return array(array("id" => 6, "full_number" => "R-6")); }
$flow = file_get_contents($pg_dir . "/includes/erp/order_flow.php");
preg_match_all("/^function (\w+)\(.*?^\}/ms", $flow, $all);
foreach ($all[0] as $i => $body) {
	if ($all[1][$i] === "erp_order_flow_money") { $body = "function erp_order_flow_money() { return array(\"refunds\" => array(), \"receipts\" => array(), \"owed\" => 0, \"in\" => 0, \"currency\" => \"USD\", \"guessed\" => false); }"; }
	if ($all[1][$i] === "erp_order_flow_refund_uncovered") { $body = "function erp_order_flow_refund_uncovered(\$order_id, \$refunded, \$returned) { return max(0, \$refunded - \$returned); }"; }
	eval($body);
}
foreach (array(21, 22) as $id) {
	$steps = erp_order_flow_reverse_steps(array("id" => $id, "status" => "cancelled", "refunded_amount" => 0, "refunded_gift_card" => 0), $headers[1] + array("full_number" => "A-3",
		"issue_date" => "2026-01-05", "currency" => "USD", "grand_total" => 42000, "edoc_status" => "none"), array(), "");
	$out[$id] = array($steps["reverse"]["action"]["name"] ?? "", $steps["reverse"]["goto"]["url"] ?? "", $steps["reverse"]["reason"], count($steps["reverse"]["links"]));
}');

	if ($run === null) {
		return;
	}

	pg_assert_same('', $run[21][0], 'the invoice is not cancelled from an order');
	pg_assert_contains('add_erp_return.php?invoice_id=3', $run[21][1]);
	pg_assert_contains('stands for S-22', $run[21][2]);
	pg_assert_contains('(USD 12000 left)', $run[21][2], 'this order\'s part');
	pg_assert_same(0, $run[21][3], 'the return of the other order\'s lines is not its own');
	pg_assert_contains('stands for S-21', $run[22][2]);
	pg_assert_contains('(USD 20000 left)', $run[22][2]);
	pg_assert_same(1, $run[22][3]);
}

// The assistant's two steps that take a sale back, read and run. The invoices
// are given what the ERP reads of them; $facts reads an order's.
function erp_several_orders_test_documents($script)
{
	return erp_several_orders_test_run(true, '
foreach (array("full_number TEXT DEFAULT \'A-3\'", "issue_date TEXT DEFAULT \'2026-01-05\'", "currency TEXT DEFAULT \'USD\'", "grand_total INT DEFAULT 42000", "edoc_status TEXT DEFAULT \'none\'") as $column) { $pdo->exec("ALTER TABLE erp_invoices ADD COLUMN " . $column); }
$pdo->exec("UPDATE erp_invoices SET grand_total = 6000 WHERE id = 1");
$pdo->exec("UPDATE erp_invoices SET full_number = \'R-6\', grand_total = 10000 WHERE id = 6");
function db_item($sql) { return db_items($sql)[0] ?? null; }
function log_activity($text) { }
function pg_log_lang($text) { return lang($text); }
function ws_erp_money_out($amount, $code) { return $code . " " . $amount; }
function erp_edoc_invoice_cancellable($row) { return array("ok" => true, "reason" => ""); }
function erp_invoice_receipt_count($id) { return 0; }
function erp_stock_shortage_warnings($id) { return array(); }
function erp_stock_fraction_warnings($id) { return array(); }
function erp_invoice_returns($id) { return db_items("SELECT * FROM erp_invoices WHERE parent_invoice_id = " . (int) $id . " AND doc_type = \'return\' AND status <> \'cancelled\' ORDER BY id"); }
function erp_invoice_returned_total($id) { return array_sum(array_column(erp_invoice_returns($id), "grand_total")); }
function erp_returnable_lines($id) { return array_map(function ($line) { return array("id" => $line["line_no"], "remaining_qty" => 2) + $line; }, db_items("SELECT * FROM erp_invoice_items WHERE invoice_id = " . (int) $id . " ORDER BY line_no")); }
function erp_invoice_return($data) { $GLOBALS["sent"][] = $data["quantities"]; return array("success" => true, "invoice_id" => 12, "full_number" => "R-12", "error" => ""); }
require $pg_dir . "/includes/erp/order_flow.php";
require $pg_dir . "/includes/erp/order_flow_returns.php";
eval(str_replace(array("<?php", "require_once(PG_FUNCTIONS_DIR . \'/includes/erp/bootstrap.php\');"), "", file_get_contents($pg_dir . "/includes/workspace/change_order_documents.php")));
require $pg_dir . "/includes/workspace/change_order_advice.php";
$sent = array();
$state = function ($order_id, $invoice_id, $status = "cancelled", $refunded = 0) {
	$invoice = db_item("SELECT * FROM erp_invoices WHERE id = " . (int) $invoice_id);
	return array("order" => array("id" => $order_id, "erp_invoice_id" => $invoice_id, "status" => $status, "refunded_amount" => $refunded, "refunded_gift_card" => 0), "invoice" => $invoice, "shared" => erp_invoice_order_share($invoice, $order_id),
		"waybill" => null, "provider" => "", "steps" => array("reverse" => array("state" => "ready", "action" => "", "reason" => "", "goto" => array("url" => "add_erp_return.php?invoice_id=" . $invoice_id))));
};
$read = function ($action, $state) {
	$facts = ws_order_document_facts($action, $state, array("erp_cash" => true));
	return array("facts" => $facts, "state" => $state) + ws_order_document_plan($action, $state, $facts, array());
};
' . $script);
}

function test_erp_several_orders_the_assistant_never_cancels_the_invoice_an_order_shares()
{
	$run = erp_several_orders_test_documents('
foreach (array("cancelled", "complete") as $status) {
	$shared = $read("unbill", $state(21, 3, $status));
	$out[$status] = array($shared["run"], $shared["key"], $shared["why"]);
}
$out["after"] = ws_order_after_cancel($shared["facts"])["propose"];
$pdo->exec("UPDATE erp_invoices SET issue_date = \'2026-01-05\' WHERE id = 1");
$own = $read("unbill", $state(11, 1));
$out["own"] = array($own["run"], $own["why"], $own["facts"]["kept"], ws_order_after_cancel($own["facts"])["propose"], $read("unbill", $state(11, 1, "complete"))["key"]);
// The step itself, for a press on a state the plan never saw.
preg_match("/^function erp_order_flow_run\(.*?^\}/ms", file_get_contents($pg_dir . "/includes/erp/order_flow.php"), $body);
eval(str_replace(array("function erp_order_flow_run", "erp_order_flow_state(", "erp_order_flow_can_cash()"), array("function run_of", "state_of(", "true"), $body[0]));
function state_of($id) { $found = $GLOBALS["state"]($id, ($id === 11) ? 1 : 3); $found["steps"]["reverse"]["action"] = "invoice_cancel"; return $found; }
function erp_edoc_invoice_provider_cancel($id) { return array("success" => false, "error" => "provider asked for " . $id); }
$out["run"] = array(run_of(21, "invoice_cancel", 1)["error"], run_of(11, "invoice_cancel", 1)["error"]);');

	if ($run === null) {
		return;
	}

	foreach (array('cancelled', 'complete') as $status) {
		pg_assert_same(array('', ''), array_slice($run[$status], 0, 2), $status . ': no earlier step lifts it');
		pg_assert_contains('also stands for S-22', $run[$status][2]);
		pg_assert_contains('(USD 12000 left)', $run[$status][2]);
	}

	pg_assert_same('return_inv', $run['after'], 'a chain that cancels the order proposes the return invoice');
	pg_assert_contains('also stands for S-22', $run['run'][0], 'refused at the run too, before the provider is asked');
	pg_assert_same('provider asked for 1', $run['run'][1]);
	pg_assert_same(array('invoice_cancel', '', '', 'unbill', 'order_open'), $run['own'], 'an invoice of its own is cancelled as before');
}

// 100.00 of order 22's 300.00 came back on R-6, then the rest of it.
function test_erp_several_orders_returned_in_full_is_the_orders_own_part()
{
	$run = erp_several_orders_test_documents('
$returned = function ($order) use ($read, $state) { $found = $read("return_inv", $state($order, 3)); return array($found["run"], $found["made"]["id"] ?? 0); };
$out["part"] = array($returned(21), $returned(22));
$out["named"] = array(ws_order_document_named("return_inv", $read("return_inv", $state(22, 3))), ws_order_document_named("return_inv", $read("return_inv", $state(11, 1))));
$pdo->exec("INSERT INTO erp_invoices (id, order_id, direction, doc_type, status, parent_invoice_id, grand_total) VALUES (8, 0, \'sales\', \'return\', \'issued\', 3, 20000), (9, 0, \'sales\', \'return\', \'issued\', 3, 5000)");
$pdo->exec("INSERT INTO erp_invoice_items VALUES (8, 1, 16000, 0, 4000, 0, 22), (9, 1, 5000, 0, 0, 0, 21)");
$out["whole"] = array($returned(21), $returned(22));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('invoice_return', 0), array('invoice_return', 0)), $run['part']);
	pg_assert_same(array(array('invoice_return', 0), array('', 8)), $run['whole'], 'the last return of its own lines, while the other order\'s goods are still sold');
	pg_assert_contains('A-3, USD 20000.', $run['named'][0], 'what is left of the order, not of the invoice');
	pg_assert_same('Invoice A-3, USD 6000.', $run['named'][1]);
}

function test_erp_several_orders_a_return_takes_the_orders_own_lines_back()
{
	$run = erp_several_orders_test_documents('
$ok = array();
foreach (array($state(21, 3), $state(22, 3, "complete", 29999), $state(22, 3, "complete", 30000), $state(11, 1, "complete", 5999), $state(11, 1)) as $one) { $ok[] = erp_order_flow_return_rest($one, 1)["success"]; }
$out = array($ok, $sent);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, true), $run[0], 'fully refunded is the order\'s own part of the invoice');
	pg_assert_same(array(array(2 => 2, 3 => 2), array(1 => 2), array(1 => 2)), array_map(function ($quantities) {
		return array_map('intval', $quantities);
	}, $run[1]), 'the lines of the other order stay sold');
}
