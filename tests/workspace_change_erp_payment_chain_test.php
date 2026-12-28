<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Payments of an invoice that is there already, as steps of a chain of
 * proposed changes (includes/workspace/change_erp_payment.php,
 * change_chain_apply.php): the later of two finds the first one's money, and
 * one whose invoice took money meanwhile stops once and is recorded on what
 * is open then.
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

// Invoice 4 of 1000 USD in minor units, nothing paid; the receipt's writer is
// a stand-in that compares the open amount as erp_post_receipt() does.
function workspace_change_erp_payment_chain_test_run($scene)
{
	return pg_test_change_chain('
$GLOBALS["holds"] = array("erp_cash" => true, "ecommerce" => true);
$GLOBALS["pdo"]->exec("CREATE TABLE erp_invoices (id INT, status TEXT, direction TEXT, doc_type TEXT, account_id INT, currency TEXT, exchange_rate REAL, exchange_rate_date TEXT, exchange_rate_source TEXT, full_number TEXT, order_id INT, grand_total INT, paid_total INT)");
$GLOBALS["pdo"]->exec("INSERT INTO erp_invoices VALUES (4, \'issued\', \'sales\', \'invoice\', 1, \'USD\', 1, \'2026-12-01\', \'base\', \'INV-4\', 0, 1000, 0)");
$GLOBALS["pdo"]->exec("CREATE TABLE erp_cash_accounts (id INT, name TEXT, currency TEXT, kind TEXT, is_active INT, sort_order INT)");
$GLOBALS["pdo"]->exec("INSERT INTO erp_cash_accounts VALUES (2, \'Till\', \'USD\', \'cash\', 1, 1), (3, \'Bank\', \'USD\', \'bank\', 1, 2)");
$GLOBALS["pdo"]->exec("INSERT INTO records (id, kind, title) VALUES (4, \'erp_invoice\', \'INV-4\')");
function open() { return (int) db_value("SELECT grand_total - paid_total FROM erp_invoices WHERE id = 4"); }
function paid($more) { db("UPDATE erp_invoices SET paid_total = paid_total + " . (int) $more . " WHERE id = 4"); }
function ws_erp_invoice_load() { return true; }
function erp_edoc_active() { return ""; }
function erp_invoice_open_amount($invoice) { return max(0, $invoice["grand_total"] - $invoice["paid_total"]); }
function erp_fx_money_currency($invoice) { return $invoice["currency"]; }
function erp_base_currency() { return "USD"; }
function erp_fx_enabled() { return false; }
function erp_fx_currency_allowed($currency) { return true; }
function erp_receipt_tills_offered($tills) { return $tills; }
function erp_receipt_invoice_refusal($invoice) { return erp_invoice_open_amount($invoice) > 0 ? "" : "Nothing is open."; }
function erp_till_usual_method($kind) { return $kind === "cash" ? "cash" : "transfer"; }
function erp_cash_rounding_exact($data, $open, $currency) { return null; }
function pg_money_fraction_refusal() { return ""; }
function erp_post_receipt_check($data) { return ""; }
function ws_erp_money_out($amount, $currency) { return $amount . " " . $currency; }
function ws_erp_payment_order_told($asker, $channel, $task) { return true; }
function ws_change_log($text) { }
function erp_post_receipt($data) {
	if ($data["expected_open"] !== open()) { return array("success" => false, "error" => "It moved under the lock."); }
	paid($data["amount"]);
	$GLOBALS["did"][] = $data["amount"] . " into " . $data["cash_account_id"];
	return array("success" => true, "cash_id" => 70 + count($GLOBALS["did"]));
}
take("change_erp_invoice", null);
take("change_erp_payment", null);
$GLOBALS["kinds"]["erp_invoice"] = array("label" => "Invoice", "tag" => "invoice", "actions" => array("create", "issue", "payment"), "names" => array("title"),
	"fields" => array_fill_keys(array("amount", "currency", "cash_account_id", "doc_date", "payment_method", "exchange_rate", "description"), array("text", 200, "Value", "")),
	"check" => function ($record, $values, $action) { return ws_erp_invoice_check($action, $record, $values); },
	"write" => function ($record, $values, $action) { return ws_change_write_erp_invoice(array("id" => 1, "erp_cash" => true), $action, $record, $values); });
function part($amount, $till) { return array("type" => "erp_invoice", "action" => "payment", "id" => 4, "fields" => array("amount" => $amount, "cash_account_id" => $till)); }
function shown($position) { return array_column(json_decode(db_value("SELECT fields FROM ws_ai_changes WHERE chain_position = " . $position), true), "seen", "name")["amount"]; }
$note = array("type" => "note", "action" => "create", "fields" => array("title" => "<#invoice:4>"));
' . $scene);
}

// An invoice of its own, with the receipt's writer as it is written.
function workspace_change_erp_payment_chain_test_invoice($scene)
{
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_erp_invoice_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function test_workspace_change_erp_payment_chain_two_parts_of_one_invoice()
{
	$ran = workspace_change_erp_payment_chain_test_run('
$ids = propose(array(part(200, 2), part(300, 3)));
return array(is_array($ids) ? shown(2) : $ids, press(1, "step", 1), press(1, "step", 2), open());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(800, $ran['out'][0]['open'], 'the second card shows what the first leaves open');
	pg_assert_same(array(array('ok', 'waiting', 1), array('ok', 'done', 2), 500), array_slice($ran['out'], 1));
	pg_assert_same(array('200 into 2', '300 into 3'), $ran['did'], 'each once');
}

function test_workspace_change_erp_payment_chain_parts_over_the_open_amount_are_refused()
{
	$ran = workspace_change_erp_payment_chain_test_run('return array(propose(array(part(700, 2), part(400, 3))), propose(array(part(1000, 2), part(100, 3))), propose(array(part(700, 2), part(300, 3))));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('chain[1]: 400 USD is more than the 300 USD open', (string) json_encode($ran['out'][0]));
	pg_assert_contains('chain[1]: ', (string) json_encode($ran['out'][1]), 'nothing is left for the second');
	pg_assert_true(is_array($ran['out'][2]), 'the rest to the cent is taken');
}

function test_workspace_change_erp_payment_chain_money_that_came_meanwhile_stops_it_once()
{
	$ran = workspace_change_erp_payment_chain_test_run('
propose(array($note, part(200, 2)));
press(1, "step", 1);
paid(100);
$first = press(1, "step", 2);
$error = db_value("SELECT error FROM ws_ai_changes WHERE chain_position = 2");
$shown = shown(2);
return array($first, $error, $shown["open"], open(), press(1, "again", 2), open());');

	if ($ran === null) {
		return;
	}

	pg_assert_same('stopped', $ran['out'][0][1]);
	pg_assert_contains('it is 900 USD now. Check that this payment was not recorded already.', $ran['out'][1], 'the card says what to look at');
	pg_assert_same(900, $ran['out'][2], 'and shows what is open now');
	pg_assert_same(900, $ran['out'][3], 'nothing was recorded by the stop');
	pg_assert_same(array('ok', 'done', 2), $ran['out'][4]);
	pg_assert_same(700, $ran['out'][5]);
}

function test_workspace_change_erp_payment_chain_an_amount_over_what_is_left_stays_stopped()
{
	$ran = workspace_change_erp_payment_chain_test_run('
propose(array($note, part(200, 2)));
press(1, "step", 1);
paid(900);
return array(press(1, "step", 2), press(1, "again", 2), press(1, "again", 2), open());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('stopped', 'stopped', 'stopped'), array_column(array_slice($ran['out'], 0, 3), 1));
	pg_assert_same(100, $ran['out'][3], 'never above what is open');
}

function test_workspace_change_erp_payment_chain_a_part_left_out_leaves_the_later_one_open()
{
	$ran = workspace_change_erp_payment_chain_test_run('
propose(array(part(200, 2), part(300, 3)));
return array(press(1, "skip", 1), press(1, "step", 2), press(1, "again", 2), open());');

	if ($ran === null) {
		return;
	}

	pg_assert_same('ok', $ran['out'][0][0], 'the first may be left out alone');
	pg_assert_same('stopped', $ran['out'][1][1], 'the card showed another open amount');
	pg_assert_same(array('ok', 'done', 1), $ran['out'][2]);
	pg_assert_same(700, $ran['out'][3]);
}

// The same in a chain that writes the invoice itself, and for a draft that
// was there and changed before its issue step.
function test_workspace_change_erp_payment_chain_on_an_invoice_the_chain_writes()
{
	$ran = workspace_change_erp_payment_chain_test_invoice('
$wrote = array("fields" => array());
function parts($amount) { return array("fields" => array(array("name" => "amount", "to" => $amount), array("name" => "cash_account_id", "to" => 3))); }
$viewer = array("erp_cash" => true);
$row = parts(200);
$GLOBALS["invoice"]["will_total"] = 1000;
$open = function ($left) { return ws_erp_payment_open($GLOBALS["invoice"] + $left); };
$first = ws_erp_payment_fill($GLOBALS["invoice"], $row["fields"]);
$left = ws_erp_payment_chain_left(array(), $first);
$second = ws_erp_payment_fill($GLOBALS["invoice"] + $left, parts(300)["fields"]);
return array($open(array()), $open($left), $open(ws_erp_payment_chain_left($left, $second)), ws_erp_payment_laid($GLOBALS["invoice"] + $left, array("amount" => 801, "cash_account_id" => 3))["error"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(1000, 800, 500), array_slice($ran['out'], 0, 3));
	pg_assert_contains('801 USD is more than the 800 USD open', $ran['out'][3]);
	pg_assert_contains('$moves[\'step:\' . $on][\'left\']', pg_test_function_source('ws_change_chain_input'), 'the chain hands it on');
}

function test_workspace_change_erp_payment_chain_a_changed_draft_is_issued_on_the_second_press()
{
	$ran = workspace_change_erp_payment_chain_test_invoice('
$card = card("issue");
$GLOBALS["lines"][0]["unit_price"] = 9999;
$first = press($card);
$laid = ws_erp_invoice_relaid("issue", $GLOBALS["invoice"], $card["fields"]);
return array($first, $laid["fields"][0]["to"] > $card["fields"][0]["to"], press(array("fields" => $laid["fields"]) + $card));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('The draft changed', $ran['out'][0]);
	pg_assert_same(true, $ran['out'][1], 'the card shows the new amount');
	pg_assert_same('numbered', $ran['out'][2]);
}

// A rate recorded for the day since does not replace the one on the card.
function test_workspace_change_erp_payment_chain_keeps_the_rate_of_the_card()
{
	$ran = workspace_change_erp_payment_chain_test_invoice('
$GLOBALS["site"]["fx"] = true;
$GLOBALS["invoice"] = array("status" => "issued", "currency" => "EUR", "exchange_rate" => 1.1, "full_number" => "ABC7") + $GLOBALS["invoice"];
$GLOBALS["rates"]["2026-12-05"] = array("rate" => 1.2, "rate_date" => "2026-12-05", "source" => "bank");
$card = card("payment", array("amount" => 200, "cash_account_id" => 5, "doc_date" => "2026-12-05"));
$GLOBALS["rates"]["2026-12-05"]["rate"] = 1.3;
$GLOBALS["invoice"]["paid_total"] = 100;
$laid = ws_erp_invoice_relaid("payment", $GLOBALS["invoice"], $card["fields"]);
$old = array_column($card["fields"], null, "name"); $new = array_column($laid["fields"], null, "name");
return array($laid["error"], $new["exchange_rate"] === $old["exchange_rate"], $new["amount"]["seen"]["open"]);');

	if ($ran !== null) {
		pg_assert_same(array('', true, 15191), $ran['out']);
	}
}

// An address corrected meanwhile is shown and mailed on the second press; an
// invoice mailed meanwhile is not mailed again.
function test_workspace_change_erp_payment_chain_a_changed_address_is_mailed_on_the_second_press()
{
	$ran = workspace_change_erp_payment_chain_test_invoice('
$GLOBALS["invoice"]["status"] = "issued";
$card = card("email", array("subject" => "Hi"));
$GLOBALS["account"]["email"] = "other@example.test";
$first = press($card);
$laid = array("fields" => ws_erp_invoice_relaid("email", $GLOBALS["invoice"], $card["fields"])["fields"]) + $card;
$names = array_column($laid["fields"], "to", "name");
$second = press($laid);
$again = array("fields" => ws_erp_invoice_relaid("email", $GLOBALS["invoice"], $laid["fields"])["fields"]) + $card;
return array($first, $names["to"], $names["subject"], $second, press($again));');

	pg_assert_contains('address changed', $ran['out'][0]);
	pg_assert_same(array('other@example.test', 'Hi'), array_slice($ran['out'], 1, 2));
	pg_assert_same(false, strpos((string) json_encode($ran['out'][3]), 'changed'));
	pg_assert_contains('not sent again', $ran['out'][4]);
	pg_assert_contains("'email'), true)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php'), 'the chain lays it again');
}
