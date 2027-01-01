<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which orders an invoice stands for
 * (includes/erp/invoice_orders.php): an invoice of one order with lines from
 * before and after the lines named their order, one of several orders, a
 * typed one, a cancelled one, and a database that has not run the step yet.
 * The module runs in a process of its own on an SQLite database. Then the
 * step (upgrade_2026_11_0_invoice_line_orders(), 11.0.465) and the writers of
 * invoice lines.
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

// Invoices 1: of order 11, old lines. 2: of order 12, lines that name it.
// 3: of orders 21 and 22. 4: typed. 5: of orders 23 and 24, cancelled.
// 6: of order 13, cancelled. 7: the return of 2. 8: a purchase.
// 9: written again for order 23. The answers of $script, which fills $out.
function erp_invoice_orders_test_run($column, $script)
{
	return pg_test_php_run('
define("PG_ERP_ENTRY", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
$column = ' . var_export($column, true) . ';
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$asked = array();
function pg_schema_has($table, $name = null) { return ($table === "erp_invoice_items") && ($name === "order_id") && $GLOBALS["column"]; }
function db_values($sql) { $GLOBALS["asked"][] = $sql; return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_items($sql) { $GLOBALS["asked"][] = $sql; return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ""; }
$pdo->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, order_id INT, direction TEXT, doc_type TEXT, status TEXT, full_number TEXT, grand_total INT DEFAULT 100, parent_invoice_id INT DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, erp_invoice_id INT)");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, line_no INT" . ($column ? ", order_id INT" : "") . ")");
foreach (array(
	array(1, 11, "sales", "invoice", "issued", array(0, 0)),
	array(2, 12, "sales", "invoice", "paid", array(12, 12)),
	array(3, 0, "sales", "invoice", "issued", array(22, 22, 21)),
	array(4, 0, "sales", "invoice", "issued", array(0)),
	array(5, 0, "sales", "invoice", "cancelled", array(23, 24)),
	array(6, 13, "sales", "invoice", "cancelled", array(13)),
	array(7, 12, "sales", "return", "issued", array(0)),
	array(8, 0, "purchase", "invoice", "issued", array(0)),
	array(9, 23, "sales", "invoice", "issued", array(23)),
) as $row) {
	$pdo->prepare("INSERT INTO erp_invoices (id, order_id, direction, doc_type, status, full_number) VALUES (?, ?, ?, ?, ?, ?)")->execute(array_merge(array_slice($row, 0, 5), array("N-" . $row[0])));
	foreach ($row[5] as $at => $order) {
		$pdo->exec("INSERT INTO erp_invoice_items (invoice_id, line_no" . ($column ? ", order_id" : "") . ") VALUES (" . $row[0] . ", " . ($at + 1) . ($column ? ", " . $order : "") . ")");
	}
}
$headers = $pdo->query("SELECT id, order_id FROM erp_invoices ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
require $pg_dir . "/includes/erp/invoice_orders.php";
$out = array();
' . $script . '
echo json_encode($out);');
}

function test_erp_invoice_orders_names_the_orders_of_each_kind()
{
	$run = erp_invoice_orders_test_run(true, '
foreach ($headers as $header) {
	$out["orders"][$header["id"]] = erp_invoice_orders($header);
	$out["typed"][$header["id"]] = erp_invoice_is_typed($header);
}
$out["sql"] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_typed_sql() . " ORDER BY i.id"));
$out["sql_named"] = array_map("intval", db_values("SELECT erp_invoices.id FROM erp_invoices WHERE " . erp_invoice_typed_sql("erp_invoices") . " ORDER BY erp_invoices.id"));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1 => array(11), 2 => array(12), 3 => array(22, 21), 4 => array(), 5 => array(23, 24), 6 => array(13), 7 => array(12), 8 => array(), 9 => array(23)),
		$run['orders'], 'the header, else the lines, each order once in the order of the lines; a cancel leaves them');
	pg_assert_same(array(4, 8), array_keys(array_filter($run['typed'])), 'typed: no order on the header and none on a line');
	pg_assert_same(array(4, 8), $run['sql'], 'the same as a condition');
	pg_assert_same(array(4, 8), $run['sql_named'], 'and on the table by its own name');
}

function test_erp_invoice_orders_finds_an_orders_live_invoice()
{
	$run = erp_invoice_orders_test_run(true, '
foreach (array(11, 12, 21, 22, 13, 23, 24, 99, 0, -1) as $order) { $out[] = array($order, erp_invoice_of_order($order)); }');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array(11, 1), array(12, 2), array(21, 3), array(22, 3), array(13, 0), array(23, 9), array(24, 0), array(99, 0), array(0, 0), array(-1, 0)),
		$run, 'by the header or by a line; not a cancelled one, not a return; no order has none');
}

function test_erp_invoice_orders_before_the_step_reads_the_header_alone()
{
	$run = erp_invoice_orders_test_run(false, '
foreach ($headers as $header) { $out["orders"][$header["id"]] = erp_invoice_orders($header); }
$out["typed"] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_typed_sql() . " ORDER BY i.id"));
$out["live"] = array(erp_invoice_of_order(11), erp_invoice_of_order(12), erp_invoice_of_order(13), erp_invoice_of_order(21));
$out["set"] = erp_invoice_line_order_set_sql(11);
$out["named"] = count(preg_grep("/erp_invoice_items/", $asked));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(1 => array(11), 2 => array(12), 3 => array(), 4 => array(), 5 => array(), 6 => array(13), 7 => array(12), 8 => array(), 9 => array(23)), $run['orders']);
	pg_assert_same(array(3, 4, 5, 8), $run['typed'], 'the condition is the header\'s');
	pg_assert_same(array(1, 2, 0, 0), $run['live']);
	pg_assert_same('', $run['set'], 'a line is written without the column');
	pg_assert_same(0, $run['named'], 'no statement reads the lines');
}

function test_erp_invoice_orders_line_says_whose_it_is()
{
	$run = erp_invoice_orders_test_run(true, '
$one = array("id" => 1, "order_id" => "11");
$several = array("id" => 3, "order_id" => "0");
$out["line"] = array(
	erp_invoice_line_order($one, array("order_id" => "0")),
	erp_invoice_line_order($one, array()),
	erp_invoice_line_order($one, array("order_id" => "11")),
	erp_invoice_line_order($several, array("order_id" => "22")),
	erp_invoice_line_order($several, array("order_id" => "0")),
);
$out["from"] = array(
	erp_invoice_orders_from($one, array(array("order_id" => "0"))),
	erp_invoice_orders_from($several, array(array("order_id" => "22"), array("order_id" => "0"), array("order_id" => "21"), array("order_id" => "22"))),
	erp_invoice_orders_from($several, array(array("id" => 1))),
);
$out["asked"] = count($asked);
$out["set"] = trim(erp_invoice_line_order_set_sql("22"));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(11, 11, 11, 22, 0), $run['line'], 'its own order, else the header\'s');
	pg_assert_same(array(array(11), array(22, 21), array()), $run['from'], 'the orders from lines already read');
	pg_assert_same(0, $run['asked'], 'without a query');
	pg_assert_same("order_id = '22',", $run['set']);
}

// The orders of a list of invoices with one statement, whatever its length;
// a line of an opening balance has a number below zero.
function test_erp_invoice_orders_of_a_list()
{
	foreach (array(
		array(true, array(1 => array(11), 2 => array(12), 3 => array(22, 21), 4 => array(), 5 => array(23, 24), 6 => array(13), 7 => array(12), 8 => array(), 9 => array(23), -4 => array()), 1),
		array(false, array(1 => array(11), 2 => array(12), 3 => array(), 4 => array(), 5 => array(), 6 => array(13), 7 => array(12), 8 => array(), 9 => array(23), -4 => array()), 0),
	) as $case) {
		$run = erp_invoice_orders_test_run($case[0], '
$rows = erp_invoices_orders(array_merge($headers, array(array("id" => -4, "order_id" => 0))));
$out["orders"] = array_map(null, array_keys($rows), array_values($rows));
$out["asked"] = count($asked);
$out["header"] = erp_invoices_orders(array(array("id" => 1, "order_id" => 11)));
$out["still"] = count($asked);
$out["none"] = erp_invoices_orders(array());');

		if ($run === null) {
			return;
		}

		pg_assert_same($case[1], array_column($run['orders'], 1, 0));
		pg_assert_same($case[2], $run['asked'], 'one statement for the list, none without the column');
		pg_assert_same(array(array('1' => array(11)), $case[2], array()), array($run['header'], $run['still'], $run['none']), 'a list whose headers name their orders asks nothing');
	}
}

// Every document an order was ever on, and the same as a condition.
function test_erp_invoice_orders_every_document_of_an_order()
{
	$script = '
foreach (array(11, 12, 21, 23, 13, 99, 0) as $order) {
	$out["ids"][] = erp_invoices_of_order($order);
	$out["sql"][] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_of_order_sql("i", (string) $order) . " ORDER BY i.id"));
}
$out["shared"] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_shared_sql("i") . " ORDER BY i.id"));';
	$run = erp_invoice_orders_test_run(true, $script);
	$before = erp_invoice_orders_test_run(false, $script);

	if (($run === null) || ($before === null)) {
		return;
	}

	$with = array(array(1), array(2, 7), array(3), array(5, 9), array(6), array(), array());
	$without = array(array(1), array(2, 7), array(), array(9), array(6), array(), array());
	pg_assert_same(array($with, $with), array($run['ids'], $run['sql']), 'by the header or by a line, cancelled ones and returns too');
	pg_assert_same(array($without, $without), array($before['ids'], $before['sql']), 'the header alone before the step');
	pg_assert_same(array(array(3, 5), array()), array($run['shared'], $before['shared']), 'orders on the lines, none on the header');
}

// Whether an order stands on an invoice with others, and which.
function test_erp_invoice_orders_an_order_beside_others()
{
	$script = '
foreach (array(11, 21, 22, 23, 24, 99, 0) as $order) { $out[] = erp_order_shared_invoice($order); }';
	$run = erp_invoice_orders_test_run(true, $script);
	$before = erp_invoice_orders_test_run(false, $script);

	if (($run === null) || ($before === null)) {
		return;
	}

	$shared = array('id' => 3, 'full_number' => 'N-3', 'status' => 'issued', 'orders' => array(22, 21));
	pg_assert_same(array(null, $shared, $shared, null, null, null, null), $run, 'its own invoice is not shared, a cancelled one is over');
	pg_assert_same(array_fill(0, 7, null), $before);
}

function test_erp_invoice_orders_reads_a_page_of_invoices_at_once()
{
	$run = erp_invoice_orders_test_run(true, '
foreach ($headers as $header) { $out["one"][$header["id"]] = erp_invoice_orders($header); }
$asked = array();
$out["page"] = erp_invoices_orders($headers);
$out["asked"] = count($asked);
$out["none"] = erp_invoices_orders(array());');
	$before = erp_invoice_orders_test_run(false, '$out["page"] = erp_invoices_orders($headers); $out["asked"] = count($asked);');

	if (($run === null) || ($before === null)) {
		return;
	}

	pg_assert_same($run['one'], $run['page'], 'the same answers');
	pg_assert_same(1, $run['asked'], 'in one read');
	pg_assert_same(array(), $run['none']);
	pg_assert_same(array(1 => array(11), 2 => array(12), 3 => array(), 4 => array(), 5 => array(), 6 => array(13), 7 => array(12), 8 => array(), 9 => array(23)), $before['page'], 'before the step the header alone');
	pg_assert_same(0, $before['asked']);
}

function test_erp_invoice_orders_finds_the_invoices_of_orders()
{
	$script = '
foreach (array(11, 12, 21, 23, array(11, 22), array(12, 24, 24), 99, 0, -1, array()) as $orders) {
	$out["of"][] = array_map("intval", db_values("SELECT i.id FROM erp_invoices i WHERE " . erp_invoice_of_orders_sql($orders) . " ORDER BY i.id"));
}
$out["named"] = array_map("intval", db_values("SELECT id FROM erp_invoices WHERE " . erp_invoice_of_orders_sql(21, "erp_invoices") . " ORDER BY id"));
$pdo->exec("CREATE TABLE c (id INT, order_id INT, kind TEXT)");
$pdo->exec("INSERT INTO c VALUES (70, 0, \'out\'), (71, 12, \'out\'), (72, 21, \'out\'), (73, 23, \'out\'), (74, 21, \'in\')");
$out["joined"] = array_map(function ($row) { return array_map("intval", array_values($row)); }, db_items("SELECT o.id + 0 AS a, o.invoice_id + 0 AS b FROM " . erp_invoices_of_rows_sql("c", "r.kind = \'out\'") . " o ORDER BY o.id, o.invoice_id"));
$out["lines"] = count(preg_grep("/erp_invoice_items/", $asked));';
	$run = erp_invoice_orders_test_run(true, $script);
	$before = erp_invoice_orders_test_run(false, $script);

	if (($run === null) || ($before === null)) {
		return;
	}

	pg_assert_same(array(array(1), array(2, 7), array(3), array(5, 9), array(1, 3), array(2, 5, 7), array(), array(), array(), array()), $run['of'], 'by the header or by a line, returns and cancelled ones too; no order has none');
	pg_assert_same(array(3), $run['named'], 'on the table by its own name');
	pg_assert_same(array(array(71, 2), array(71, 7), array(72, 3), array(73, 5), array(73, 9)), $run['joined'], 'the rows of another table, once each; 0 joins no typed invoice');
	pg_assert_same(array(array(1), array(2, 7), array(), array(9), array(1), array(2, 7), array(), array(), array(), array()), $before['of'], 'before the step the header alone');
	pg_assert_same(array(array(71, 2), array(71, 7), array(73, 9)), $before['joined']);
	pg_assert_same(0, $before['lines'], 'no statement reads the lines');
}

function test_erp_invoice_orders_numbers()
{
	$run = erp_invoice_orders_test_run(true, '
$pdo->exec("INSERT INTO orders (id, order_number) VALUES (11, \'N11\'), (21, \'N21\'), (22, \'N22\'), (23, \'\')");
$lines = function ($ids) { return array_map(function ($id) { return array("order_id" => $id); }, $ids); };
$out = array(erp_invoice_order_numbers(array("order_id" => "11"), $lines(array(11))), erp_invoice_order_numbers(array("order_id" => "0"), $lines(array(22, 21, 22, 23, 99))),
	erp_invoice_order_numbers(array("order_id" => "0"), $lines(array(0))));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('N11'), array('N22', 'N21'), array()), $run, 'every order in the order of the lines; one without a number and one that is gone left out');
}

// The API, the webhooks, the marketplaces, the accounting services, the data
// export and the counter sale: none of them asks the header for the order.
function test_erp_invoice_orders_is_asked_outside_the_panel()
{
	foreach (array('erp/api_resources.php', 'erp/api_documents.php', 'erp/events.php', 'api/outbound/invoice_push.php', 'api/outbound/orders.php', 'fn/accounting_sync.php', 'fn/accounting_sync_xero.php',
		'fn/accounting_sync_quickbooks.php', 'fn/accounting_sync_payout.php', 'fn/privacy_vat_ids.php', 'fn/local_order.php', 'fn/counter_sale.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file);
		// What the answers give as order_id is the header's own, with its number.
		$source = str_replace("'order_id' => (int) $" . "invoice['order_id'],", '', str_replace(array('LEFT JOIN orders o ON o.id = i.order_id', 'WHERE orders.id = erp_invoices.order_id)'), '', $source));
		pg_assert_same(0, preg_match('/\$invoice\[\'order_id\'\]|\bi\.order_id\b|\berp_invoices\.order_id\b|FROM erp_invoices\s+WHERE \(?order_id\b/', $source), $file . ' asks invoice_orders.php');
	}
}

function test_erp_invoice_orders_is_asked_for_an_orders_invoice()
{
	$bridge = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

	pg_assert_same(1, preg_match('/^function erp_invoice_for_order\(\$order_id\)\n\{\n(.*?)^\}/ms', $bridge, $body));
	pg_assert_same('return erp_invoice_of_order($order_id);', trim($body[1]));
}

// Every INSERT into erp_invoice_items; a new one has to say whose its lines
// are.
function test_erp_invoice_orders_writers_of_lines()
{
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if (!preg_match('/INSERT (?:IGNORE )?INTO `?erp_invoice_items\b/', $source)) {
			continue;
		}

		foreach (array_slice(preg_split('/INSERT (?:IGNORE )?INTO `?erp_invoice_items\b/', $source), 1) as $statement) {
			$statement = substr($statement, 0, (int) strpos($statement, "line_total = '"));
			$writers[basename($file->getPathname())][] = strpos($statement, 'erp_invoice_line_order_set_sql($part[\'order_id\'])') !== false;
		}
	}

	ksort($writers);
	pg_assert_same(array('invoice_manual.php' => array(false), 'order_bridge.php' => array(true), 'returns.php' => array(false)), $writers,
		'an order\'s invoice names the order on its lines; a typed one has none; a return is read through its header');
}

// The statements of the step on a table that has the column, the key, both or
// neither; $instant is whether the server adds a column in place.
function erp_invoice_orders_test_step($has, $instant, $spent = false)
{
	return pg_test_php_run('
define("INSTALL_OR_UPDATE", true);
$has = ' . var_export($has, true) . ';
$instant = ' . var_export($instant, true) . ';
$spent = ' . var_export($spent, true) . ';
$out = array();
class StepPaused extends Exception {}
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function install_note($text) { $GLOBALS["out"][] = "note"; }
function install_skipped($text) { }
function install_pass_spent() { return $GLOBALS["spent"]; }
function install_pause($text) { throw new StepPaused(); }
function install_column_exists($table, $column) { return !empty($GLOBALS["has"][$table . "." . $column]); }
function install_index_exists($table, $index) { return !empty($GLOBALS["has"][$table . "." . $index]); }
function install_add_columns_instant($table, $columns) {
	foreach ($columns as $column => $definition) {
		if (install_column_exists($table, $column)) { continue; }
		if (!$GLOBALS["instant"]) { return false; }
		$GLOBALS["out"][] = "instant " . $table . "." . $column . " " . $definition;
		$GLOBALS["has"][$table . "." . $column] = true;
	}
	return true;
}
function install_add_column($table, $column, $definition) {
	if (install_column_exists($table, $column)) { return; }
	$GLOBALS["out"][] = "copy " . $table . "." . $column . " " . $definition;
	$GLOBALS["has"][$table . "." . $column] = true;
}
function install_add_index($table, $index, $definition) {
	if (install_index_exists($table, $index)) { return; }
	$GLOBALS["out"][] = "index " . $table . " " . $definition;
	$GLOBALS["has"][$table . "." . $index] = true;
}
require $pg_dir . "/includes/migrations/2026.11.0.php";
foreach (array(1, 2) as $pass) {
	try { upgrade_2026_11_0_invoice_line_orders(); } catch (StepPaused $e) { $out[] = "paused"; }
	$out[] = "end";
}
echo json_encode($out);');
}

function test_erp_invoice_orders_step_runs_once_and_pauses()
{
	$column = 'erp_invoice_items.order_id INT UNSIGNED NOT NULL DEFAULT 0';
	$key = 'index erp_invoice_items INDEX idx_order (order_id)';
	$run = erp_invoice_orders_test_step(array(), true);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('instant ' . $column, $key, 'end', 'end'), $run, 'the column, then its key; nothing the second time');
	pg_assert_same(array('copy ' . $column, $key, 'end', 'end'), erp_invoice_orders_test_step(array(), false), 'a server that copies the table');
	pg_assert_same(array($key, 'end', 'end'), erp_invoice_orders_test_step(array('erp_invoice_items.order_id' => true), true), 'stopped between the two');
	pg_assert_same(array('paused', 'end', 'paused', 'end'), erp_invoice_orders_test_step(array(), false, true), 'a spent pass copies nothing');
	pg_assert_same(array('instant ' . $column, 'paused', 'end', 'paused', 'end'), erp_invoice_orders_test_step(array(), true, true), 'nor builds the key');
	pg_assert_same(array('end', 'end'), erp_invoice_orders_test_step(array('erp_invoice_items.order_id' => true, 'erp_invoice_items.idx_order' => true), true, true), 'nothing left, no pause');
}

function test_erp_invoice_orders_column_is_the_same_on_a_new_site()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	$baseline = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql'));

	pg_assert_same(1, preg_match_all('/^\tupgrade_2026_11_0_invoice_line_orders\(\);\s+\/\/ 11\.0\.465$/m', $source), 'called once, its label beside the call');
	pg_assert_same(1, preg_match('/CREATE TABLE `erp_invoice_items` \((.*?)ENGINE=/s', $baseline, $table));
	pg_assert_contains("  `on_behalf` tinyint(1) NOT NULL DEFAULT 0,\n  `order_id` int(10) unsigned NOT NULL DEFAULT 0,\n  PRIMARY KEY", $table[1]);
	pg_assert_contains("  KEY `idx_parent_line` (`parent_line_id`),\n  KEY `idx_order` (`order_id`)\n", $table[1]);
}
