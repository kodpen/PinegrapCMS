<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the money papers of a return as changes an assistant proposes
 * (includes/workspace/change_return_money.php): its refund given as store
 * credit and its return invoice, for what the card shows and once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_kinds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_return_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_invoice_found.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_return_money_test_credit($amount = 5000, $facts = array(), $values = array(), $plan = array())
{
	return ws_return_credit_refusal($plan + array('order' => array('id' => 7, 'status' => 'complete'), 'exchanged' => 0, 'given' => 0, 'rest' => 5000, 'remaining' => 5000, 'payment_waiting' => 0, 'part' => null),
		$amount, $facts + array('held' => '', 'elsewhere' => '', 'account' => true, 'rate' => true, 'credit' => 5500), $values);
}

function test_workspace_change_return_money_credit_says_what_the_screen_says()
{
	pg_assert_same('', workspace_change_return_money_test_credit());
	pg_assert_same('', workspace_change_return_money_test_credit(5000, array(), array('credit' => 5500)));
	pg_assert_contains('was cancelled', workspace_change_return_money_test_credit(5000, array(), array(), array('order' => array('id' => 7, 'status' => 'cancelled'))));
	pg_assert_same('It is held.', workspace_change_return_money_test_credit(5000, array('held' => 'It is held.')));
	pg_assert_contains('no customer account', workspace_change_return_money_test_credit(5000, array('account' => false)));
	pg_assert_same(pg_credit_refund_rate_error(), workspace_change_return_money_test_credit(5000, array('rate' => false, 'credit' => null)));
	pg_assert_contains('greater than 0', workspace_change_return_money_test_credit(0));
	pg_assert_contains('exceeds the remaining', workspace_change_return_money_test_credit(9000, array('credit' => null)), 'money given back another way leaves nothing to give');
	$by_hand = array('credit_left' => 2000, 'credit_by_hand' => 3000, 'gift_card_owed' => 0);
	pg_assert_same('', workspace_change_return_money_test_credit(2000, array(), array(), $by_hand));
	pg_assert_contains('At most', workspace_change_return_money_test_credit(2001, array(), array(), $by_hand), 'paid back by hand from the ERP card');
	pg_assert_contains('own screen', workspace_change_return_money_test_credit(5000, array('elsewhere' => 'It pays another invoice.')));
	pg_assert_contains('not the amount of this change', workspace_change_return_money_test_credit(5000, array('credit' => 5000), array('credit' => 5500)), 'the bonus changed');
}

function test_workspace_change_return_money_method_is_chosen_not_guessed()
{
	$moves = array('refunded');
	$say = function ($values) use ($moves) { return ws_ai_store_return_refusal('received', $values + array('status' => 'refunded', 'amount' => 5000), $moves); };

	pg_assert_same('', $say(array('method' => 'credit')));
	pg_assert_same('', $say(array('method' => 'credit', 'credit' => 5500)));
	pg_assert_contains('Choose how', $say(array()));
	pg_assert_contains('greater than 0', $say(array('method' => 'credit', 'amount' => 0)));
	pg_assert_contains('credit is not read', $say(array('method' => 'manual', 'credit' => 5500)));
	pg_assert_true(ws_return_credit_is('update', array('status' => 'refunded', 'method' => 'credit')));
	pg_assert_false(ws_return_credit_is('update', array('status' => 'closed', 'method' => 'credit')));
	pg_assert_false(ws_return_credit_is('update', array('status' => 'refunded', 'method' => 'manual')));
}

// Money that leaves at the press is asked about first: how it goes, that the
// customer is written to, and that it does not come back.
function test_workspace_change_return_money_refund_says_what_the_press_does()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	require_once(__DIR__ . '/helpers/source_reader.php');
	$out = pg_test_php_run('
define("PG_FUNCTIONS_DIR", sys_get_temp_dir()); define("EMAIL_ADDRESS", "shop@example.test");
$address = "a@example.test"; $can = true;
function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), $text["vars"], $text["string"]) : $text; }
function pg_return_load($id) { return ($id === 5) ? array("id" => 5, "order_id" => 7) : null; }
function pg_return_can_refund($return) { return $GLOBALS["can"]; }
function pg_return_refund_plan($return) { return array("order" => array("id" => 7), "driver" => "stand_in"); }
function pg_return_money_text($cents, $order) { return "$" . ($cents / 100); }
function pg_payment_provider_label($driver) { return "Stand-in"; }
function pg_order_mail_address($id) { return $GLOBALS["address"]; }
' . preg_replace('/^\s*require_once[^\n]*\n/m', '', pg_test_function_source('ws_return_refund_warning')) . '
$say = function ($method, $amount = 2500, $id = 5) { return ws_return_refund_warning($id, array("amount" => $amount, "method" => $method)); };
$out = array("driver" => $say("driver"), "credit" => $say("credit"), "manual" => $say("manual"), "none" => $say("manual", 0), "gone" => $say("driver", 2500, 6));
$address = ""; $out["unheard"] = $say("driver"); $can = false; $out["over"] = $say("driver"); echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same('$25 is sent back through Stand-in, which took the payment. The customer gets an e-mail. There is no way back: money that was sent is not called back.', $out['driver'] ?? null, json_encode($out));
	pg_assert_same('The customer gets an e-mail.', $out['credit'], 'the card says itself that it is store credit');
	pg_assert_same('Nothing is sent from here: the refund is recorded as made another way. The customer gets an e-mail.', $out['manual']);
	pg_assert_same('No money goes back, and the customer is not e-mailed.', $out['none']);
	pg_assert_contains('No e-mail is sent.', $out['unheard']);
	pg_assert_same(array('', ''), array($out['gone'], $out['over']), 'refunded since: the press says it');
	pg_assert_contains("ws_return_refund_warning((int) \$row['record_id'], \$values)", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php'));
}

// One return invoice belongs to one return, told by its pieces.
function test_workspace_change_return_money_finds_the_return_invoice_it_has()
{
	$paper = function ($id, $units) { return array('id' => $id, 'full_number' => 'R-' . $id, 'units' => $units); };
	$state = function ($mine, $papers, $others = array()) { $found = pg_return_invoice_mine($mine, $papers, $others); return array($found['state'], $found['paper']['id'] ?? 0); };

	pg_assert_same(array('none', 0), $state(array(1 => 2.0), array()));
	pg_assert_same(array('already', 5), $state(array(1 => 2.0), array($paper(5, array(1 => 2.0)))));
	pg_assert_same(array('already', 5), $state(array(1 => 2.0), array($paper(5, array(1 => 3.0, 2 => 1.0)))), 'written for more than this return');
	pg_assert_same(array('unsure', 0), $state(array(1 => 2.0), array($paper(5, array(1 => 1.0)))), 'a part of it: somebody looks');
	pg_assert_same(array('none', 0), $state(array(1 => 2.0), array($paper(5, array(2 => 1.0)))), 'other goods');
	pg_assert_same(array('none', 0), $state(array(1 => 2.0), array($paper(5, array(1 => 1.0))), array(array(1 => 1.0))), 'another return\'s own');
	pg_assert_same(array('unsure', 0), $state(array(1 => 1.0), array($paper(5, array(1 => 1.0))), array(array(1 => 1.0))), 'two returns alike, one paper');
	pg_assert_same(array('already', 6), $state(array(1 => 1.0), array($paper(5, array(1 => 1.0)), $paper(6, array(1 => 1.0))), array(array(1 => 1.0))), 'each has its own');
}

function test_workspace_change_return_money_is_a_persons_press()
{
	$types = array('return' => array('actions' => array('update', 'return_inv'), 'fields' => array('status' => array('text', 50, 'Status', 'status'), 'method' => array('text', 10, 'Method', ''), 'credit' => array('money', 0, 'Credit', ''))));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('return', 'return_inv', array(), $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('return', 'update', array('credit'), $types));
	pg_assert_contains("array('create', 'update', 'label', 'return_inv')", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_kinds.php'), 'the kind takes it');
	pg_assert_true(ws_change_document_is('return', 'return_inv'));
	pg_assert_false(ws_change_document_is('return', 'label'));
	pg_assert_contains('store credit', strtolower(ws_change_enum_label('return', 'credit')));
}

function test_workspace_change_return_money_return_invoice_needs_the_erp()
{
	pg_assert_true(ws_order_documents_refused(array('id' => 1, 'ecommerce' => true, 'erp' => false), 'return', 'return_inv') !== '');
	pg_assert_true(ws_return_invoice_read(array('id' => 1, 'ecommerce' => true, 'erp' => false), array('id' => 4, 'refunded_at' => 5))['why'] !== '', 'asked before anything is read');
	pg_assert_same('', ws_return_invoice_warning(array('id' => 1, 'ecommerce' => true, 'erp' => false), array('refunded_at' => 5)), 'nothing is said of the invoice');
}

// A site with one received return (21) of order 7: two pieces of invoice
// line 1, whose invoice is 90.
function workspace_change_return_money_test_scene($scene)
{
	return pg_test_change_chain('
define("ERP_ENABLED", true);
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => true);
$GLOBALS["left"] = 10000;
foreach (array("refunded_at INT DEFAULT 0", "refund_unclear INT DEFAULT 0", "requested_at INT DEFAULT 10") as $column) { db("ALTER TABLE records ADD COLUMN " . $column); }
db("INSERT INTO records (id, kind, title, status, order_id) VALUES (21, \'return\', \'Return 21\', \'received\', 7), (22, \'return\', \'Return 22\', \'received\', 7)");
$GLOBALS["pdo"]->exec("CREATE VIEW order_returns AS SELECT * FROM records WHERE kind = \'return\'");
$GLOBALS["pdo"]->exec("CREATE TABLE order_items (id INT, product_id INT, order_id INT, saved_for_later INT)");
$GLOBALS["pdo"]->exec("INSERT INTO order_items VALUES (11, 3, 7, 0)");
$GLOBALS["pdo"]->exec("CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, full_number TEXT, parent_invoice_id INT, doc_type TEXT, status TEXT, created_at INT, currency TEXT, subtotal INT, discount_total INT, tax_total INT, tax2_total INT, withholding_total INT, grand_total INT)");
$GLOBALS["pdo"]->exec("INSERT INTO erp_invoices VALUES (90, \'INV-90\', 0, \'invoice\', \'issued\', 1, \'TRY\', 20000, 0, 4000, 0, 0, 24000)");
$GLOBALS["pdo"]->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, parent_line_id INT, product_id INT, quantity REAL)");
$lock = function ($name, $wait = 0) { return 1; };
method_exists($GLOBALS["pdo"], "createFunction") ? $GLOBALS["pdo"]->createFunction("GET_LOCK", $lock) : $GLOBALS["pdo"]->sqliteCreateFunction("GET_LOCK", $lock);
function pg_return_load($id) { $row = db_item("SELECT * FROM order_returns WHERE id = " . (int) $id); return $row ? $row + array("items" => array()) : $row; }
function erp_order_refund_lines($order) { return array("source" => "invoice", "invoice_id" => 90, "lines" => array(array("id" => 1, "product_id" => 3))); }
function pg_return_erp_line_map($items, $source) { return array(11 => 1); }
function pg_return_kept_of_return($order, $id) { return array("whole" => array()); }
function pg_return_refund_quantities($return) { return array(11 => ((int) $return["id"] === 21) ? 2 : 1); }
function erp_returnable_lines($id) { return array(1); }
function erp_return_lines_left($lines) { return true; }
function pg_return_refund_plan($return) { return array("erp" => array("invoice_id" => 90, "quantities" => array(1 => pg_return_refund_quantities($return)[11]))); }
function erp_return_refusal($invoice) { return ""; }
function erp_return_date_refusal($invoice, $day) { return ""; }
function erp_lock_refusal($day) { return $GLOBALS["locked"] ?? ""; }
function erp_return_build_kept($invoice, $lines, $quantities, $id) { $sum = (int) ($quantities[1] * $GLOBALS["left"] / 2); return array("error" => "", "is_full" => false, "lines" => array(array("parent_line_id" => 1, "quantity" => $quantities[1], "line_total" => $sum, "discount_amount" => 0, "tax_total" => $sum / 5)), "totals" => array("subtotal" => $sum, "tax_total" => $sum / 5, "grand_total" => $sum * 6 / 5)); }
function pg_return_refund_lock_names($order) { return array("order" . $order); }
function pg_payment_refund_locks_release($names) { $GLOBALS["freed"] = $names; }
function erp_invoice_return($input) { $GLOBALS["did"][] = "return invoice " . json_encode($input["quantities"]) . " of return " . $input["return_id"] . " by " . $input["created_by"];
	db("INSERT INTO erp_invoices (full_number, parent_invoice_id, doc_type, status, created_at) VALUES (\'RET-1\', 90, \'return\', \'issued\', 20)"); $id = insert_id();
	db("INSERT INTO erp_invoice_items (invoice_id, parent_line_id, product_id, quantity) VALUES (" . $id . ", 1, 3, " . $input["quantities"][1] . ")");
	return array("success" => true, "error" => "", "invoice_id" => $id, "full_number" => "RET-1"); }
function erp_stock_shortage_warnings($id) { return array(); }
function erp_stock_fraction_warnings($id) { return array(); }
function erp_stock_measure_notice($id) { return "<b>Counted</b>"; }
function erp_invoice_recurrence_reaching($id) { return array(); }
function erp_invoice_recurring_returned_html($rows, $url) { return ""; }
function ws_change_log($text) { log_activity($text); }
take("change_return_money", array("ws_return_invoice_write", "ws_return_invoice_moved", "ws_return_invoice_kept"));
$GLOBALS["kinds"] = array("return" => array("label" => "Return", "tag" => "", "actions" => array("update", "return_inv"), "names" => array("title"), "hangs" => array("order" => "order_id"), "follows" => true, "fields" => array(
	"status" => array("text", 50, "Status", "status"), "amount" => array("text", 20, "Amount", ""), "method" => array("text", 20, "Method", "")),
	"check" => function ($record, $values, $action) { return ($action === "return_inv") ? ws_return_invoice_read(array("id" => 1) + $GLOBALS["holds"], $record)["why"] : ""; },
	"write" => function ($record, $values, $action) {
		if ($action === "return_inv") { return ws_return_invoice_write(array("id" => 1) + $GLOBALS["holds"], $record); }
		$GLOBALS["did"][] = "refund " . $record["id"]; alter($record["id"], "status", "refunded"); alter($record["id"], "refunded_at", 15); return array("ok" => true, "error" => "", "id" => (int) $record["id"]);
	}));
// The functions of a return that touch no table, as they are written.
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/returns.php"));
foreach (array("pg_return_stamp_column", "pg_return_text") as $name) { preg_match("/^function " . $name . "\\(.*?^}$/ms", $source, $code); eval($code[0]); }
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/return_invoice_found.php"));
foreach (array("mine", "key", "units", "found", "paper", "issued") as $name) { preg_match("/^function pg_return_invoice_" . $name . "\\(.*?^}$/ms", $source, $code); eval($code[0]); }
if (!defined("PG_RETURN_NOTE_MAX")) { define("PG_RETURN_NOTE_MAX", 2000); }
$refund = array("type" => "return", "id" => 21, "fields" => array("status" => "refunded", "amount" => "5000", "method" => "manual"));
$paper = array("type" => "return", "action" => "return_inv", "id" => 21);
$here = array("type" => "order", "id" => 7, "fields" => array("title" => "Here"));
' . $scene);
}

function test_workspace_change_return_money_return_invoice_follows_the_refund()
{
	$ran = workspace_change_return_money_test_scene('$alone = propose(array($here, $paper)); $twice = propose(array($refund, $paper, $paper)); $ids = propose(array($refund, $paper));
return array($alone, $twice, $ids, press(1, "step", 2), press(1, "step", 1), press(1, "step", 2), press(1, "step", 2), db_value("SELECT COUNT(*) FROM erp_invoices WHERE doc_type = \'return\'"), $GLOBALS["freed"] ?? null, propose(array($here, $paper)));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('refunded first', json_encode($ran['out'][0]));
	pg_assert_contains('already issues the return invoice', json_encode($ran['out'][1]));
	pg_assert_true(is_array($ran['out'][2]), json_encode($ran['out'][2]));
	pg_assert_true($ran['out'][3][0] !== 'ok', 'it waits for the refund');
	pg_assert_same(array('ok', 'ok'), array($ran['out'][4][0], $ran['out'][5][0]), json_encode($ran));
	pg_assert_same(1, (int) $ran['out'][7], 'pressed twice, written once');
	pg_assert_same(array('refund 21', 'return invoice {"1":2} of return 21 by 1'), $ran['did']);
	pg_assert_same(array('order7'), $ran['out'][8], 'the lock is given back');
	pg_assert_contains('already: RET-1', json_encode($ran['out'][9]), 'nor proposed again');
}

// Two presses that both read none: the second finds the first's under the lock.
function test_workspace_change_return_money_no_second_return_invoice()
{
	$ran = workspace_change_return_money_test_scene('alter(21, "refunded_at", 15); $who = array("id" => 1) + $GLOBALS["holds"]; $record = pg_return_load(21);
$a = ws_return_invoice_write($who, $record); $b = ws_return_invoice_write($who, $record); alter(22, "refunded_at", 16); $c = ws_return_invoice_read($who, pg_return_load(22));
alter(22, "refund_unclear", 1); $d = ws_return_invoice_read($who, pg_return_load(22))["why"]; alter(22, "refund_unclear", 0); $GLOBALS["locked"] = "The period is locked."; $e = ws_return_invoice_read($who, pg_return_load(22))["why"];
return array($a, $b, $c["why"], $d, $e);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(true, array('type' => 'invoice', 'id' => 91), array('Return RET-1 created.', 'Counted')), array($ran['out'][0]['ok'], $ran['out'][0]['made'], $ran['out'][0]['told']));
	pg_assert_false($ran['out'][1]['ok']);
	pg_assert_contains('already: RET-1', $ran['out'][1]['error']);
	pg_assert_same('', $ran['out'][2], 'the order\'s other return has none yet');
	pg_assert_contains('not known whether', $ran['out'][3]);
	pg_assert_same('The period is locked.', $ran['out'][4], 'the invoice\'s own refusal, word for word');
	pg_assert_same(1, count($ran['did']));
}

function test_workspace_change_return_money_what_changed_is_not_written()
{
	$ran = workspace_change_return_money_test_scene('$who = array("id" => 1) + $GLOBALS["holds"]; $before = ws_return_invoice_kept($who, 21); alter(21, "refunded_at", 15); $record = pg_return_load(21);
$change = array("snapshot" => json_encode(ws_return_invoice_kept($who, 21))); $same = ws_return_invoice_moved($change, $who, $record); $GLOBALS["left"] = 9000;
return array($before, $same, ws_return_invoice_moved($change, $who, $record), ws_return_invoice_moved(array("snapshot" => ""), $who, $record), $change);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(null, $ran['out'][0], 'a return still to be refunded keeps none');
	pg_assert_same('', $ran['out'][1]);
	pg_assert_contains('Propose it again', $ran['out'][2]);
	pg_assert_same('', $ran['out'][3]);
	pg_assert_false(strpos($ran['out'][4]['snapshot'], '10000') !== false, 'no figure is kept for a reader without the ERP');
}

// A return asked about again after its document was issued: the Exchange card
// of a return whose other goods stayed with the buyer, and the refund that
// follows a cancelled exchange order. Both offered a second return invoice.
function test_workspace_change_return_money_a_settled_return_has_its_return_invoice()
{
	$ran = workspace_change_return_money_test_scene('db("ALTER TABLE records ADD COLUMN exchange_order_id INT DEFAULT 0"); $GLOBALS["pdo"]->exec("DROP VIEW order_returns"); $GLOBALS["pdo"]->exec("CREATE VIEW order_returns AS SELECT * FROM records WHERE kind = \'return\'");
$source = erp_order_refund_lines(7); $asked = function () use ($source) { return array(pg_return_invoice_issued(21, $source), pg_return_invoice_issued(22, $source), pg_return_invoice_issued(0, $source)); };
$out = array(); alter(21, "exchange_order_id", 9); $out[] = $asked(); erp_invoice_return(array("quantities" => array(1 => 2), "return_id" => 21, "created_by" => 1)); $out[] = $asked();
alter(21, "exchange_order_id", 0); $out[] = $asked(); alter(21, "refunded_at", 15); $out[] = $asked(); db("UPDATE erp_invoices SET status = \'cancelled\' WHERE doc_type = \'return\'"); $out[] = $asked();
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array(false, false, false), array(true, false, false), array(false, false, false), array(true, false, false), array(false, false, false)), $ran['out'], json_encode($ran));

	$figures = pg_test_function_source('pg_return_refund_figures');
	pg_assert_contains("(\$source['source'] === 'invoice') && (\$paper === null)", $figures, 'the refund and the card ask it');
}
