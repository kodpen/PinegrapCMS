<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The chains of a return request and of a sales quote
 * (includes/workspace/change_chain_records.php): a return's moves as the
 * steps of one chain, each laid on what the one before it leaves; the
 * invoice a quote's step makes handed on to a later step; and what an
 * assistant reads that can be done to either now.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/change_chain_scene.php');

/**
 * Runs a scene on a site with returns (21 and 22 of order 7, 23 of order 8,
 * all requested), a quote (30) and an invoice's own kind.
 *
 * @param string $scene PHP that returns a value
 * @return array|null pg_test_change_chain()
 */
function workspace_change_chain_records_test_run($scene)
{
	return pg_test_change_chain('
function ws_change_erp_quote_fill($list) { return $list; }
function ws_change_erp_quote_load() { return true; }
function erp_quote($id) { return db_item("SELECT id, status, valid_until, invoice_id, invoice_status, title AS full_number FROM records WHERE kind = \'erp_quote\' AND id = " . (int) $id); }
function erp_quote_set_status($id, $to, $user) { $GLOBALS["did"][] = "quote " . $id . " " . $to; alter($id, "status", $to); if ($to === "open") { alter($id, "valid_until", "2999-01-01"); alter($id, "invoice_id", 0); } return array("error" => ""); }
function erp_quote_statuses() { return array("open" => array("Open"), "accepted" => array("Accepted"), "rejected" => array("Rejected")); }
function erp_mail_ready() { return true; }
function erp_reconciliation_sender() { return $GLOBALS["sender"] ?? "store@example.com"; }
function ws_change_log($text) {}
define("ERP_QUOTE_VALID_DAYS", 30);
' . pg_test_function_text('includes/erp/quotes.php', 'erp_quote_state') . pg_test_function_text('includes/erp/quotes.php', 'erp_quote_status_refusal')
	. pg_test_function_text('includes/erp/quotes.php', 'erp_quote_invoice_refusal') . pg_test_function_text('includes/erp/quotes.php', 'erp_quote_mail_refusal') . '
function pg_audit_ready() { return false; }
// The functions of a return that touch no table, as they are written.
$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/returns.php"));
foreach (array("pg_return_moves", "pg_return_next_statuses", "pg_return_can_move", "pg_return_can_give_back", "pg_return_can_take_up", "pg_return_not_refundable_text", "pg_return_take_up_text", "pg_return_waive_text",
	"pg_return_stamp_column", "pg_return_can_waive_goods", "pg_return_can_refund", "pg_return_staff_actions", "pg_return_status_label", "pg_return_statuses", "pg_return_status", "pg_return_text", "pg_return_refund_order_open") as $name) {
	if (!preg_match("/^function " . $name . "\\(.*?^}$/ms", $source, $code)) { exit("no " . $name); }
	eval($code[0]);
}
function pg_credit_refund_possible($user) { return $user > 0; }
function pg_return_customer_id($order) { return ((int) $order === 7) ? 5 : 0; }
function pg_return_exchange_freed($return) { return false; }
function pg_return_rest_open($return) { return false; }
function pg_return_without_goods($return) { return ($return["status"] === "approved") && ((int) $return["goods_waived_at"] > 0); }
function pg_return_carrier($carrier) { return strtolower(trim((string) $carrier)); }
function pg_return_carrier_with_code($carrier, $codes) { return array("carrier" => pg_return_carrier($carrier), "carrier_code" => ""); }
function pg_return_suggested_approval($return) { return array("carrier" => "ups", "carrier_code" => "UPS-1"); }
if (!defined("PG_RETURN_NOTE_MAX")) { define("PG_RETURN_NOTE_MAX", 2000); }
function pg_shipment_labels_ready() { return true; }
function pg_shipment_labels_link_returns() { return true; }
function pg_shipment_label_rows($id) { return array(); }
function pg_shipment_label_drivers() { return array("x" => array("ups")); }
function pg_shipment_label_asked_pick($rows, $id) { return null; }
function pg_shipment_label_return_plan($return, $rows, $drivers) { return ($return["status"] === "approved") ? array("driver" => "x", "error" => "", "label_id" => 0) : array("driver" => "", "error" => "Approve it first.", "label_id" => 0); }
take("ai_store_kinds", array("ws_ai_store_return_refusal", "ws_ai_store_return_options", "ws_ai_store_return_moves"));
take("change_quote_moves", array("ws_quote_write", "ws_quote_already"));

foreach (array("decision_note TEXT DEFAULT \'\'", "carrier TEXT DEFAULT \'\'", "carrier_code TEXT DEFAULT \'\'", "tracking_number TEXT DEFAULT \'\'", "decided_at INT DEFAULT 0", "shipped_at INT DEFAULT 0", "received_at INT DEFAULT 0", "refunded_at INT DEFAULT 0", "closed_at INT DEFAULT 0", "goods_waived_at INT DEFAULT 0", "invoice_id INT DEFAULT 0", "ship_to_id INT DEFAULT 0", "invoice_status TEXT DEFAULT \'\'", "valid_until TEXT DEFAULT \'2999-01-01\'") as $column) {
	db("ALTER TABLE records ADD COLUMN " . $column);
}

db("INSERT INTO records (id, kind, title, status, order_id) VALUES (21, \'return\', \'Return 21\', \'requested\', 7), (22, \'return\', \'Return 22\', \'requested\', 7), (23, \'return\', \'Return 23\', \'requested\', 8), (30, \'erp_quote\', \'Q-30\', \'open\', 0)");

$kinds = array(
	"return" => array("label" => "Return", "tag" => "", "actions" => array("update"), "names" => array("title"), "hangs" => array("order" => "order_id"), "follows" => true, "fields" => array(
		"status" => array("text", 50, "Status", "status"),
		"note" => array("text", 2000, "Note", "decision_note"),
		"carrier" => array("text", 32, "Carrier", "carrier"),
		"tracking_number" => array("text", 100, "Tracking number", "tracking_number"),
		"amount" => array("text", 20, "Amount", ""),
		"method" => array("text", 20, "Method", ""),
	), "check" => function ($record, $values) {
		return ws_ai_store_return_refusal($record["status"], $values, ws_ai_store_return_moves($record));
	}, "write" => function ($record, $values) {
		$GLOBALS["did"][] = "return " . $record["id"] . " " . $record["status"] . ">" . $values["status"];
		// What the site writes, by the rows this file says a move leaves.
		foreach (ws_change_chain_left_return($record, $values) as $column => $value) { alter($record["id"], $column, $value); }
		return array("ok" => true, "error" => "", "id" => (int) $record["id"]);
	}),
	"erp_quote" => array("label" => "Sales quote", "tag" => "erp_quote", "actions" => array("create", "invoice", "accept", "reject", "reopen", "email"), "names" => array("title"), "makes" => array("invoice" => "invoice"), "fields" => array("title" => array("text", 50, "Title", "title")),
		"write" => function ($record, $values, $action) {
			if (in_array($action, array("accept", "reject", "reopen"), true)) { return ws_quote_write(array("id" => 1), $action, $record, $values); }
			db("INSERT INTO records (kind, title) VALUES (\'" . (($action === "create") ? "erp_quote" : "bill") . "\', \'made\')");
			$id = insert_id();
			$GLOBALS["did"][] = "quote " . $action . " " . ($record["id"] ?? "new") . ">" . $id;
			if ($action === "create") { return array("ok" => true, "error" => "", "id" => $id); }
			alter($record["id"], "invoice_id", $id); alter($record["id"], "status", "invoiced"); alter($record["id"], "invoice_status", "draft");
			return array("ok" => true, "error" => "", "id" => (int) $record["id"], "invoice_id" => $id);
		}),
	// An invoice as its own kind has it: named apart from its tag.
	"bill" => array("label" => "Invoice", "tag" => "invoice", "actions" => array("update"), "names" => array("title"), "fields" => array("title" => array("text", 50, "Title", "title"), "note" => array("text", 50, "Note", "place"))),
);
$GLOBALS["kinds"] = $kinds;
$move = function ($id, $status, $more = array()) { return array("type" => "return", "id" => $id, "fields" => array("status" => $status) + $more); };
$meta = function () { return array_map(function ($row) { $kept = ws_change_chain_meta($row); return $kept["after"] ?? null; }, db_items("SELECT * FROM ws_ai_changes ORDER BY chain_position")); };
' . $scene);
}

function test_workspace_change_chain_records_a_returns_moves_are_one_chain()
{
	$ran = workspace_change_chain_records_test_run('
$ids = propose(array($move(21, "approved", array("note" => "Send it back")), $move(21, "shipped", array("tracking_number" => "T1", "carrier" => "dhl")), $move(21, "received"), $move(21, "refunded", array("amount" => "500", "method" => "manual"))));
$out = array($ids, $meta(), array_map(function ($row) { return array_column(json_decode($row["fields"], true), "from", "name"); }, db_items("SELECT fields FROM ws_ai_changes ORDER BY chain_position")));
foreach (array(1, 2, 3, 4) as $position) { $out[] = press($ids[0], "step", $position); }
$out[] = db_item("SELECT status, decision_note, carrier, tracking_number FROM records WHERE id = 21");
$out[] = $GLOBALS["told"];
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), 'the chain is taken: ' . json_encode($ran['out'][0]));
	pg_assert_same(array(array(), array(1), array(2), array(3)), $ran['out'][1], 'each move stands on the one before it');
	pg_assert_same('requested', $ran['out'][2][0]['status']);
	pg_assert_same(array('status' => 'approved', 'tracking_number' => '', 'carrier' => 'ups'), $ran['out'][2][1], 'laid on what the approval leaves, the suggested carrier with it');
	pg_assert_same('shipped', $ran['out'][2][2]['status']);
	pg_assert_same(array('ok', 'ok', 'ok', 'ok'), array_column(array_slice($ran['out'], 3, 4), 0));
	pg_assert_same(array('return 21 requested>approved', 'return 21 approved>shipped', 'return 21 shipped>received', 'return 21 received>refunded'), $ran['did']);
	pg_assert_same(array('status' => 'refunded', 'decision_note' => 'Send it back', 'carrier' => 'dhl', 'tracking_number' => 'T1'), $ran['out'][7]);
	pg_assert_same(1, count($ran['out'][8]), 'one result line for the chain');
	pg_assert_contains("1. Return – approved\n2. Return – shipped\n3. Return – received\n4. Return – refunded", $ran['out'][8][0], 'each move is named, without its values');
	pg_assert_true(strpos($ran['out'][8][0], '500') === false, 'no amount in it');
}

function test_workspace_change_chain_records_a_move_the_one_before_does_not_allow_is_refused()
{
	$ran = workspace_change_chain_records_test_run('
return array(
	propose(array($move(21, "approved"), $move(21, "refunded", array("amount" => "500", "method" => "manual")))),
	propose(array($move(21, "rejected", array("note" => "Too late")), $move(21, "received"))),
	is_array(propose(array($move(21, "without_goods"), $move(21, "refunded", array("amount" => "500", "method" => "manual")), $move(21, "closed")))),
	propose(array($move(21, "without_goods"), $move(21, "shipped"))),
	propose(array($move(21, "approved"), $move(21, "approved"))),
	db_value("SELECT status FROM records WHERE id = 21"),
);');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('chain[1]: Only a return whose goods are back', $ran['out'][0]);
	pg_assert_contains('chain[1]: A return that is "Return rejected" cannot become', $ran['out'][1]);
	pg_assert_true($ran['out'][2], 'without the goods it is refunded at once');
	pg_assert_contains('chain[1]:', $ran['out'][3], 'nothing is sent back');
	pg_assert_contains('chain[1]:', $ran['out'][4]);
	pg_assert_same('requested', $ran['out'][5], 'a proposal changes nothing');
}

function test_workspace_change_chain_records_one_refund_an_order()
{
	$ran = workspace_change_chain_records_test_run('
$refund = array("amount" => "500", "method" => "manual");
return array(
	propose(array($move(21, "without_goods"), $move(22, "without_goods"), $move(21, "refunded", $refund), $move(22, "refunded", $refund))),
	is_array(propose(array($move(21, "without_goods"), $move(22, "without_goods"), $move(21, "refunded", $refund)))),
	propose(array($move(21, "approved"), $move(23, "approved"))),
	$meta(),
);');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('chain[3]: Step 3 already refunds a return of this order', $ran['out'][0]);
	pg_assert_true($ran['out'][1], 'two returns of one order');
	pg_assert_contains('about one record', $ran['out'][2], 'returns of two orders are no chain');
	pg_assert_same(array(array(), array(), array(1)), $ran['out'][3], 'a move stands on the moves of its own return alone');
}

function test_workspace_change_chain_records_what_a_colleague_did_is_counted_or_stops_it()
{
	$ran = workspace_change_chain_records_test_run('
$ids = propose(array($move(21, "approved"), $move(21, "without_goods"), $move(21, "refunded", array("amount" => "500", "method" => "manual"))));
$out = array(press($ids[0], "step", 1));
alter(21, "goods_waived_at", 5);
$out[] = press($ids[0], "step", 2);
$out[] = array_key_exists("already", ws_change_chain_meta(db_item("SELECT * FROM ws_ai_changes WHERE chain_position = 2")));
alter(21, "status", "closed");
$out[] = press($ids[0], "step", 3);
$out[] = press($ids[0], "again", 3);
$out[] = steps();
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same('ok', $ran['out'][0][0]);
	pg_assert_same('ok', $ran['out'][1][0]);
	pg_assert_true($ran['out'][2], 'waived by somebody else meanwhile: done, nothing written twice');
	pg_assert_true($ran['out'][3][0] !== 'ok', 'a return closed meanwhile is not refunded');
	pg_assert_true($ran['out'][4][0] !== 'ok');
	pg_assert_same(array('return 21 requested>approved'), $ran['did']);
}

function test_workspace_change_chain_records_a_step_left_out_takes_none_that_stands_on_it()
{
	$ran = workspace_change_chain_records_test_run('
$ids = propose(array($move(21, "approved"), $move(21, "received"), $move(21, "refunded", array("amount" => "500", "method" => "manual"))));
return array(press($ids[0], "skip", 1), press($ids[0], "step", 1), press($ids[0], "step", 2), press($ids[0], "skip", 3), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_true($ran['out'][0][0] !== 'ok', 'the first move is not left out while the next needs it');
	pg_assert_same('ok', $ran['out'][3][0], 'the refund, on which nothing stands, is');
	pg_assert_same(array('return 21 requested>approved', 'return 21 approved>received'), $ran['did']);
}

function test_workspace_change_chain_records_a_quotes_invoice_goes_on_to_the_next_step()
{
	$ran = workspace_change_chain_records_test_run('
$out = array();
$ids = propose(array(array("type" => "erp_quote", "action" => "invoice", "id" => 30), array("type" => "bill", "id" => "step:1", "fields" => array("note" => "Issued"))));
$out[] = $ids;
$out[] = $meta();
$out[] = press($ids[0], "step", 1);
$out[] = press($ids[0], "step", 2);
$out[] = db_item("SELECT kind, place FROM records WHERE id = (SELECT invoice_id FROM records WHERE id = 30)");
alter(30, "status", "open");
$out[] = propose(array(array("type" => "erp_quote", "action" => "invoice", "id" => 30), array("type" => "visit", "id" => "step:1", "fields" => array("place" => "x"))));
$out[] = propose(array(array("type" => "erp_quote", "action" => "invoice", "id" => 30), array("type" => "note", "action" => "create", "fields" => array("title" => "x", "visit" => "step:1"))));
$out[] = is_array(propose(array(array("type" => "erp_quote", "action" => "create", "fields" => array("title" => "New")), array("type" => "erp_quote", "action" => "invoice", "id" => "step:1"), array("type" => "bill", "id" => "step:2", "fields" => array("note" => "x")))));
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), 'the chain is taken: ' . json_encode($ran['out'][0]));
	pg_assert_same(array(array(), array(1)), $ran['out'][1]);
	pg_assert_same(array('ok', 'ok'), array($ran['out'][2][0], $ran['out'][3][0]), json_encode($ran['out']));
	pg_assert_same(array('kind' => 'bill', 'place' => 'Issued'), $ran['out'][4], 'the step wrote to the invoice, not to the quote');
	pg_assert_contains('chain[1]: step:1 names no record of this kind', $ran['out'][5]);
	pg_assert_true(!is_array($ran['out'][6]), 'the invoice stands in no field');
	pg_assert_true($ran['out'][7], 'a quote made in the chain, its invoice and what is done to it');
}

function test_workspace_change_chain_records_a_quotes_moves_are_one_chain()
{
	$ran = workspace_change_chain_records_test_run('
$quote = function ($action, $id = 30, $fields = array()) { return array("type" => "erp_quote", "action" => $action, "id" => $id) + ($fields ? array("fields" => $fields) : array()); };
$out = array();
$ids = propose(array($quote("accept"), $quote("invoice"), array("type" => "bill", "id" => "step:2", "fields" => array("note" => "x"))));
$out["accept"] = array($ids, $meta(), press($ids[0], "step", 1)[0], press($ids[0], "step", 2)[0], $GLOBALS["did"]);
$out["invoiced"] = propose(array($quote("reject"), $quote("reopen")));
alter(30, "status", "rejected"); alter(30, "invoice_id", 0);
$out["closed"] = propose(array($quote("invoice"), $quote("reopen")));
db("DELETE FROM ws_ai_changes");
$ids = propose(array($quote("reopen"), $quote("accept"), $quote("email"), $quote("invoice")));
$out["opened"] = array(is_array($ids), $meta());
$out["twice"] = propose(array($quote("reopen"), $quote("accept"), $quote("accept")));
$out["after invoice"] = propose(array($quote("reopen"), $quote("invoice"), $quote("reject")));
$out["mails"] = propose(array($quote("reopen"), $quote("email"), $quote("email")));
db("DELETE FROM ws_ai_changes");
$new = array("type" => "erp_quote", "action" => "create", "fields" => array("title" => "New"));
$out["new"] = array(is_array(propose(array($new, $quote("email", "step:1")))), $meta());
$out["new open"] = propose(array($new, $quote("reopen", "step:1")));
$out["tag"] = propose(array($new, $quote("email", "step:1", array("title" => "x"))));
$GLOBALS["sender"] = "";
$out["no sender"] = propose(array($new, $quote("email", "step:1")));
return $out;');

	if ($ran === null) {
		return;
	}

	$out = $ran['out'];
	pg_assert_true(is_array($out['accept'][0]), 'the chain is taken: ' . json_encode($out['accept'][0]));
	pg_assert_same(array(array(), array(), array(2)), $out['accept'][1], 'an open quote is invoiced whether or not it was accepted');
	pg_assert_same(array('ok', 'ok'), array_slice($out['accept'], 2, 2));
	pg_assert_same('quote 30 accepted', $out['accept'][4][0]);
	pg_assert_contains('chain[0]', $out['invoiced'], 'an invoiced quote moves no more');
	pg_assert_contains('Open it again first', $out['closed'], 'nor is a rejected one invoiced');
	pg_assert_true($out['opened'][0]);
	pg_assert_same(array(array(), array(1), array(2), array(2)), $out['opened'][1], 'what the quote refuses now stands on the step that lifts it');
	pg_assert_contains("chain[2]", $out["twice"]);
	pg_assert_contains('has become an invoice', $out['after invoice']);
	pg_assert_contains('Step 2 already e-mails this quote', $out['mails']);
	pg_assert_true($out['new'][0], 'a quote is written and mailed in one card');
	pg_assert_contains('cannot be moved', $out['new open'], 'one just written is open');
	pg_assert_contains('no e-mail address to send from', $out['no sender']);
}

function test_workspace_change_chain_records_a_reader_is_told_what_can_be_done_now()
{
	$ran = workspace_change_chain_records_test_run('
alter(30, "valid_until", "2000-01-01");
db("DROP VIEW IF EXISTS orders");
db("CREATE TABLE orders (id INTEGER, status TEXT)");
db("INSERT INTO orders VALUES (7, \'complete\')");
$return = function ($id) { return ws_change_record("return", $id); };
$out = array(ws_change_return_now($return(21)));
alter(21, "status", "received"); alter(21, "received_at", 5);
$out[] = ws_change_return_now($return(21));
db("UPDATE orders SET status = \'cancelled\'");
$out[] = ws_change_return_now($return(21));
$out[] = ws_change_return_now($return(22))["status"]["may_become"];
$out[] = ws_change_quote_now(array("erp" => true), 30, array("erp:read"));
$out[] = ws_change_quote_now(array("erp" => true, "reads" => true), 30, array("erp:read"))["invoice"];
alter(30, "status", "rejected");
$out[] = ws_change_quote_now(array("erp" => true), 30, array("erp:read"));
$out[] = array(ws_change_quote_now(array("erp" => true), 30, array("orders:read")), ws_change_quote_now(array("erp" => false), 30, array("erp:read")), ws_change_quote_now(array("erp" => true), 31, array("erp:read")));
return $out;');

	if ($ran === null) {
		return;
	}

	list($asked, $received, $cancelled, $other, $open, $reads, $rejected, $none) = $ran['out'];
	pg_assert_same(array('now' => 'requested', 'may_become' => array('approved', 'rejected', 'closed', 'without_goods')), $asked['status']);
	pg_assert_false($asked['refund']['possible']);
	pg_assert_contains('goods are back', $asked['refund']['why_not']);
	pg_assert_same(array('possible' => false, 'why_not' => 'Approve it first.'), $asked['label'], 'nor has it a label yet');
	pg_assert_same(array('possible' => true), $received['refund']);
	pg_assert_true(in_array('refunded', $received['status']['may_become'], true));
	pg_assert_contains('cancelled', $cancelled['refund']['why_not']);
	pg_assert_false(in_array('refunded', $cancelled['status']['may_become'], true));
	pg_assert_same(array('approved', 'rejected', 'closed'), $other, 'no money is promised on a cancelled order');
	pg_assert_same(array_fill_keys(array('invoice', 'accept', 'reject', 'reopen', 'email'), array('possible' => true)), array_diff_key($open, array('state' => 1)), 'an expired quote takes every move of its screen');
	pg_assert_same('expired', $open['state']);
	pg_assert_same(array('possible' => false, 'why_not' => 'Read only.'), $reads);
	pg_assert_contains('Open it again first', $rejected['invoice']['why_not']);
	pg_assert_contains('Open it again first', $rejected['email']['why_not']);
	pg_assert_same(array(false, false, true), array($rejected['accept']['possible'], $rejected['reject']['possible'], $rejected['reopen']['possible']));
	pg_assert_same(array(array(), array(), array()), $none, 'the ERP\'s permission, its right, and the quote itself');
}
