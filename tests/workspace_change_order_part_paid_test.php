<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a part of the payment an order waits for, recorded with the
 * order's action "paid" (includes/workspace/change_order_part_paid.php): the
 * receipt a person would record, against the order's invoice, once and for
 * the figures of the card; what is missing is asked for, more than the open
 * amount is refused; the exact rest, and a payment whose till is named, are the
 * receipt that closes the invoice, and the whole at once stays Payment Received.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');

// A scene over order 1042 of 152.91 USD, which waits for its transfer, and
// its issued invoice. propose() is what a proposal keeps and refuses, press()
// what its button does later.
function workspace_change_order_part_paid_test_run($scene, $erp = true)
{
	$scene = ($erp ? '' : '$GLOBALS["erp_off"] = true;') . '
define("ERP_ENABLED", empty($GLOBALS["erp_off"]));
$GLOBALS["invoice"] = array("status" => "issued", "full_number" => "ABC7", "order_id" => 12) + $GLOBALS["invoice"];
$GLOBALS["order"] = array("payment_method" => "Offline Payment", "erp_invoice_id" => 4, "charged_currency" => "", "charged_rate" => 0) + $GLOBALS["order"];
$GLOBALS["viewer"] = array("id" => 9, "ecommerce" => true, "erp" => true, "erp_cash" => true, "erp_readonly" => false);
function pg_schema_has($table, $column) { return true; }
function pg_order_erp_received($id) { return $GLOBALS["invoice"]["paid_total"]; }
function pg_order_erp_returned($id) { return 0; }
function pg_order_shared_invoice_refusal($id, $numbered) { return empty($GLOBALS["shared"]) ? "" : ($numbered ? "It shares ABC7." : "It shares an invoice."); }
function pg_order_cod_remainder($order) { return $order["total"] - $order["received"]; }
function pg_order_record_payment_plan($order) { return ($order["gift_card_short"] > 0) ? "gift_card_short" : ((($order["paid_at"] == 0) && in_array($order["status"], array("complete", "exported"), true)) ? "payment" : ""); }
function pg_shop_currency_code() { return "USD"; }
function pg_order_amount_currency($order, $shop) { return $GLOBALS["shop_currency"] ?? "USD"; }
function pg_order_payment_shown_text() { return "It waits for another payment."; }
function pg_order_cancel_lock($id) { did("lock"); return true; }
function pg_order_cancel_unlock($id) { did("unlock"); }
function pg_order_record_payment($id, $user, $part) { did("whole " . $part); $GLOBALS["order"]["paid_at"] = 5; return true; }
function ws_order_money_out($order, $minor) { return ws_erp_money_out($minor, "USD"); }
$files = array("includes/workspace/change_order_money.php", "includes/workspace/change_order_part_paid.php");
$map = array("includes/workspace/change_order_documents.php" => array("ws_order_money_fields_of", "ws_order_money_fields"), "includes/workspace/changes.php" => array("ws_change_erp_readonly_refusal", "ws_change_erp_types"), "includes/erp/order_bridge.php" => array("erp_order_invoice_currency"));
foreach ($files as $file) { if (is_file(PG_FUNCTIONS_DIR . "/" . $file)) { $map[$file] = array_keys(pg_test_functions_of_file($file)); } }
pg_test_functions_define($map, "", function ($code) { return preg_replace("/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m", "", $code); });
$propose = function ($values) {
	$list = array();
	foreach ($values as $name => $value) { $list[] = array("name" => $name, "from" => null, "to" => $value); }
	$list = ws_order_money_fill("paid", array("id" => 12), $list, $GLOBALS["viewer"]);
	$read = ws_order_money_read("paid", 12, array_column($list, "to", "name"), $GLOBALS["viewer"]);
	return array("why" => $read["why"], "key" => $read["key"], "to" => array_column($list, "to", "name"), "fields" => $list);
};
$press = function ($card) {
	$moved = function_exists("ws_order_part_paid_moved") ? ws_order_part_paid_moved(12, $card["fields"]) : "";
	$done = ($moved !== "") ? array("ok" => false, "error" => $moved) : ws_order_money_write($GLOBALS["viewer"], "paid", 12, array_column($card["fields"], "to", "name"), array_column($card["fields"], "seen", "name"));
	return $done["ok"] ? $done : $done["error"];
};
$part = array("amount" => 2500, "cash_account_id" => 3, "doc_date" => "2026-12-05");
' . $scene;
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_erp_invoice_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function test_workspace_change_order_part_paid_writes_the_receipt_of_the_card()
{
	$ran = workspace_change_order_part_paid_test_run('$card = $propose($part); $GLOBALS["did"] = array();
return array($card["why"], $card["to"], $card["fields"][0]["seen"], $press($card), $GLOBALS["invoice"]["paid_total"], $GLOBALS["order"]["paid_at"], $press($card));');

	pg_assert_same('', $ran['out'][0]);
	pg_assert_same(array('amount' => 2500, 'currency' => 'USD', 'cash_account_id' => 3, 'doc_date' => '2026-12-05', 'payment_method' => 'transfer', 'description' => 'Invoice ABC7', 'part' => 'receipt'), $ran['out'][1]);
	pg_assert_same(array('open' => 15291, 'settles' => 2500, 'paid_at' => 0), $ran['out'][2], 'what the card was drawn on');
	pg_assert_same(array('type' => 'receipt', 'id' => 71), $ran['out'][3]['made'] ?? null, json_encode($ran['out'][3]));
	pg_assert_same(array(2500, 0), array($ran['out'][4], $ran['out'][5]), 'the rest stays open and the order waits');
	pg_assert_contains('changed after this was proposed', (string) $ran['out'][6], 'a second press writes nothing');
	pg_assert_same(1, count(preg_grep('/^in 2500 USD till 3 /', $ran['did'])), json_encode($ran['did']));
	pg_assert_same(array(), array_values(preg_grep('/^whole/', $ran['did'])), 'the order is not marked as paid');
}

function test_workspace_change_order_part_paid_the_whole_stays_payment_received()
{
	foreach (array('array()', 'array("amount" => 15291)', 'array("doc_date" => "2026-12-05")') as $values) {
		$ran = workspace_change_order_part_paid_test_run('$card = $propose(' . $values . '); return array($card["why"], $card["to"], $press($card)["ok"]);');
		pg_assert_same(array('', array('amount' => 15291, 'part' => 'payment'), true), $ran['out'], $values);
		pg_assert_true(in_array('whole payment', $ran['did'], true), $values);
		pg_assert_same(array(), array_values(preg_grep('/ till /', $ran['did'])), 'no receipt beside it');
	}
}

// 41.30 paid as 25.00 and then 16.30: two receipts, and nothing left open.
function test_workspace_change_order_part_paid_the_exact_rest_is_a_receipt()
{
	foreach (array('array("amount" => 1630, "cash_account_id" => 3)', 'array("cash_account_id" => 3)') as $rest) {
		$ran = workspace_change_order_part_paid_test_run('$GLOBALS["invoice"]["grand_total"] = $GLOBALS["order"]["total"] = 4130;
$first = $press($propose($part)); $waits = $GLOBALS["order"]["paid_at"]; $card = $propose(' . $rest . '); $done = $press($card);
return array($first["ok"] ?? $first, $waits, $card["why"], $card["to"]["amount"] ?? null, $card["to"]["part"] ?? null, $done, $GLOBALS["invoice"]["paid_total"], $GLOBALS["order"]["paid_at"], $press($card));');

		pg_assert_same(array(true, 0, '', 1630, 'receipt_rest'), array_slice($ran['out'], 0, 5), $rest);
		pg_assert_same(array('type' => 'receipt', 'id' => 71), $ran['out'][5]['made'] ?? null, json_encode($ran['out'][5]));
		pg_assert_contains('marked as paid', implode(' ', $ran['out'][5]['told']));
		pg_assert_same(4130, $ran['out'][6], 'nothing is left open on the invoice');
		pg_assert_same(5, $ran['out'][7], 'and the order is paid');
		pg_assert_true(is_string($ran['out'][8]), 'a second press writes nothing');
		pg_assert_same(2, count(preg_grep('/ USD till 3 /', $ran['did'])), json_encode($ran['did']));
	}
}

function test_workspace_change_order_part_paid_a_named_till_is_never_dropped()
{
	$whole = 'array("amount" => 15291, "cash_account_id" => 3)';
	$ran = workspace_change_order_part_paid_test_run('$card = $propose(' . $whole . '); return array($card["why"], $card["to"]["part"], $card["to"]["cash_account_id"], $press($card)["ok"], $GLOBALS["invoice"]["paid_total"], $GLOBALS["order"]["paid_at"]);');
	pg_assert_same(array('', 'receipt_rest', 3, true, 15291, 5), $ran['out']);

	foreach (array(
		'' => 'which is off',
		'$GLOBALS["order"]["erp_invoice_id"] = 0;' => 'no invoice yet',
		'$GLOBALS["invoice"]["status"] = "draft";' => 'issue it first',
		'$GLOBALS["viewer"]["erp_cash"] = false;' => 'cash and bank',
		'$GLOBALS["order"]["gift_card_short"] = 15291;' => 'gift card',
		'$GLOBALS["invoice"]["grand_total"] = 20000;' => '20000 USD',
		'$GLOBALS["shop_currency"] = "EUR";' => 'EUR',
	) as $without => $says) {
		$ran = workspace_change_order_part_paid_test_run($without . ' $card = $propose(' . $whole . '); return array($card["why"], $card["key"], $press($card));', $without !== '');
		pg_assert_contains($says, $ran['out'][0], $without);
		pg_assert_same(($says === 'no invoice yet') ? 'no_invoice' : '', $ran['out'][1], $without);
		pg_assert_true(is_string($ran['out'][2]), $without);
		pg_assert_same(array(), array_values(preg_grep('/ till |^whole/', $ran['did'])), $without);
	}

	// Without a till the button's way stays open there.
	foreach (array('$GLOBALS["invoice"]["paid_total"] = 2500; /* off */', '$GLOBALS["order"]["erp_invoice_id"] = 0;', '$GLOBALS["viewer"]["erp_cash"] = false;') as $without) {
		$ran = workspace_change_order_part_paid_test_run($without . ' $card = $propose(array()); return array($card["why"], $card["to"]["part"] ?? "");', strpos($without, 'off') === false);
		pg_assert_same(array('', 'payment'), $ran['out'], $without);
	}
}

// 41.32 paid as 41.35 where cash has no smaller coin.
function test_workspace_change_order_part_paid_cash_rounded_to_its_coins_closes_too()
{
	$plan = function ($receipt) {
		return ws_order_money_plan('paid', array('id' => 7, 'status' => 'complete', 'paid_at' => 0), array('awaited' => array('part' => 'payment', 'amount' => 4132), 'receipt' => $receipt + array('why' => '', 'key' => '')), array('amount' => 4135, 'part' => 'receipt_rest', 'cash_account_id' => 2))['run'];
	};
	pg_assert_same(array('paid', ''), array($plan(array('closes' => true)), $plan(array('closes' => false))));
}

// What the card said is what is written: a rest that is no rest any more, or
// a part that would close the invoice, is refused.
function test_workspace_change_order_part_paid_the_card_keeps_which_it_is()
{
	$ran = workspace_change_order_part_paid_test_run('$give = function ($part, $amount) { $list = array(); foreach (array("amount" => $amount, "currency" => "USD", "cash_account_id" => 3, "part" => $part) as $name => $to) { $list[] = array("name" => $name, "from" => null, "to" => $to, "seen" => ($name === "amount") ? array("open" => 15291, "settles" => $amount, "paid_at" => 0) : null); } return array("fields" => $list); };
return array($press($give("receipt", 15291)), $press($give("receipt_rest", 2500)));');
	pg_assert_true(is_string($ran['out'][0]) && is_string($ran['out'][1]), json_encode($ran['out']));
	pg_assert_same(array(), array_values(preg_grep('/ till |^whole/', $ran['did'])));
}

function test_workspace_change_order_part_paid_refuses_more_than_is_open()
{
	$ran = workspace_change_order_part_paid_test_run('$a = $propose(array("amount" => 15292) + $part); $b = $propose(array("amount" => 15292));
$GLOBALS["invoice"]["paid_total"] = 10000; return array($a, $b, $propose(array("amount" => 6000) + $part), $propose($part)["why"], $propose(array("amount" => 5291)));');

	pg_assert_contains('15291 USD', $ran['out'][0]['why'], 'the open amount is named');
	pg_assert_contains('15292 USD', $ran['out'][0]['why']);
	pg_assert_contains('15291 USD', $ran['out'][1]['why'], 'no till is asked for it');
	pg_assert_contains('5291 USD', $ran['out'][2]['why'], 'after an earlier part');
	pg_assert_same('', $ran['out'][3]);
	pg_assert_contains('Ask the person which till', $ran['out'][4]['why'], 'the rest is a receipt like the part before it');
	pg_assert_false(isset($ran['out'][4]['to']['part']));
	pg_assert_same(array(), array_values(preg_grep('/ till |whole/', $ran['did'])));
}

function test_workspace_change_order_part_paid_asks_for_what_is_missing()
{
	$ran = workspace_change_order_part_paid_test_run('return array($propose(array("amount" => 2500)), $propose(array("cash_account_id" => 99) + $part)["why"], $propose(array("currency" => "EUR") + $part)["why"]);');

	pg_assert_contains('Ask the person which till or bank account', $ran['out'][0]['why']);
	pg_assert_contains('Till (2), Bank (3), Euro bank (5)', $ran['out'][0]['why'], 'those that take its currency');
	pg_assert_false(isset($ran['out'][0]['to']['part']), 'a refused one is not filled in');
	pg_assert_contains('99: it is not in use or does not take USD', $ran['out'][1]);
	pg_assert_contains('not converted from EUR', $ran['out'][2]);
}

function test_workspace_change_order_part_paid_follows_a_persons_rules()
{
	$say = 'return array($propose($part)["why"], $propose($part)["key"], $propose(array())["why"], $propose(array("amount" => 2500))["why"]);';
	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["order"]["erp_invoice_id"] = 0; ' . $say);
	pg_assert_contains('no invoice yet', $ran['out'][0]);
	pg_assert_same('no_invoice', $ran['out'][1], 'an invoice step before it opens it');
	pg_assert_same('', $ran['out'][2], 'the whole needs none');
	pg_assert_contains('Ask the person which till', $ran['out'][3], 'everything is said at once');
	pg_assert_contains('no invoice yet', $ran['out'][3]);

	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["invoice"]["status"] = "draft"; ' . $say);
	pg_assert_contains('issue it first', $ran['out'][0]);

	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["order"]["status"] = "cancelled"; ' . $say);
	pg_assert_contains('cancelled', $ran['out'][0]);
	pg_assert_same('order_cancelled', $ran['out'][1]);

	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["order"]["paid_at"] = 5; return $propose(array("part" => "receipt") + $part);');
	pg_assert_contains('marked as paid already', $ran['out']['why']);
	pg_assert_same('', $ran['out']['key'], 'never taken for this part being there');

	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["order"]["gift_card_short"] = 9000; return $propose($part)["why"];');
	pg_assert_contains('waits for 9000 USD', $ran['out'], 'the short gift card is recorded whole');

	// An invoice that is short of less than the order waits for.
	$ran = workspace_change_order_part_paid_test_run('$GLOBALS["invoice"]["grand_total"] = 2500; ' . $say);
	pg_assert_contains('2500 USD is open on its invoice', $ran['out'][0]);
}

function test_workspace_change_order_part_paid_asks_the_rights_of_the_receipt()
{
	foreach (array('$GLOBALS["viewer"]["erp"] = false;' => 'cash and bank', '$GLOBALS["viewer"]["erp_cash"] = false;' => 'cash and bank', '$GLOBALS["viewer"]["erp_readonly"] = true;' => 'not change anything') as $without => $says) {
		$ran = workspace_change_order_part_paid_test_run('$card = $propose($part); ' . $without . ' return array($propose($part)["why"], $press($card), $propose(array())["why"]);');
		pg_assert_contains($says, $ran['out'][0], $without);
		pg_assert_contains($says, (string) $ran['out'][1], 'nor when the right was taken since');
		pg_assert_same('', $ran['out'][2], 'the whole asks the shop\'s right alone');
		pg_assert_same(array(), array_values(preg_grep('/ till /', $ran['did'])));
	}
}

function test_workspace_change_order_part_paid_is_off_with_the_accounting()
{
	$plan = ws_order_money_plan('paid', array('id' => 7, 'status' => 'complete', 'paid_at' => 0), array('awaited' => array('part' => 'payment', 'amount' => 5000), 'receipt' => array('why' => 'The ERP module is off.', 'key' => '')), array('amount' => 2000));
	pg_assert_same(array('The ERP module is off.', ''), array($plan['why'], $plan['run']));
	$text = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');
	pg_assert_contains("!defined('ERP_ENABLED') || !ERP_ENABLED", $text);
}

function test_workspace_change_order_part_paid_refuses_what_moved()
{
	$ran = workspace_change_order_part_paid_test_run('$card = $propose($part); $out = array(); $was = array($GLOBALS["invoice"], $GLOBALS["order"]);
$GLOBALS["invoice"]["paid_total"] = 100; $out[] = $press($card); list($GLOBALS["invoice"], $GLOBALS["order"]) = $was;
$GLOBALS["order"]["paid_at"] = 5; $out[] = $press($card); list($GLOBALS["invoice"], $GLOBALS["order"]) = $was;
$GLOBALS["at_lock"] = function () { $GLOBALS["invoice"]["paid_total"] = 100; }; $out[] = $press($card); $out[] = $GLOBALS["invoice"]["paid_total"]; return $out;');

	pg_assert_contains('15191 USD now', (string) $ran['out'][0], 'the open amount');
	pg_assert_contains('payment recorded on the order', (string) $ran['out'][1], 'the paid date');
	pg_assert_true(is_string($ran['out'][2]), 'and money that came in while the press waited for the lock');
	pg_assert_same(100, $ran['out'][3], 'is found by the receipt itself');
}

function test_workspace_change_order_part_paid_has_its_own_words()
{
	$fields = array(array('name' => 'amount', 'to' => 2500), array('name' => 'part', 'to' => 'receipt'));
	pg_assert_same('part_paid', ws_order_document_word('paid', $fields));
	pg_assert_same('paid', ws_order_document_word('paid', array(array('name' => 'part', 'to' => 'payment'))));
	pg_assert_same('refund', ws_order_document_word('refund', $fields));
	$rest = array(array('name' => 'amount', 'to' => 1630), array('name' => 'part', 'to' => 'receipt_rest'));
	pg_assert_same('rest_paid', ws_order_document_word('paid', $rest));

	foreach (array(ws_order_document_labels(), ws_order_document_done_words()) as $words) {
		pg_assert_true(($words['part_paid'] ?? '') !== '');
		pg_assert_false($words['part_paid'] === $words['paid'], 'a part never reads as the whole');
		pg_assert_false(in_array($words['rest_paid'] ?? '', array('', $words['paid'], $words['part_paid']), true), 'nor the payment that ends the wait as either');
	}

	pg_assert_contains('Cancel the Receipt', ws_order_document_way_back('part_paid'));
	pg_assert_contains('{var:2}', ws_order_document_sentence('part_paid'), 'the receipt is tagged');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('order', 'paid', array('part' => 'receipt', 'amount' => 2500)), 'a person\'s press');

	$row = array('record_type' => 'order', 'action' => 'paid', 'record_id' => 7, 'requested_by' => 1, 'status' => 'pending', 'fields' => json_encode($fields));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
	pg_assert_false(ws_change_no_way_back($row, pg_test_ws_change_types()), 'a receipt is taken back on its own screen, as on an invoice');
	pg_assert_true(ws_change_no_way_back(array('fields' => '[]') + $row, pg_test_ws_change_types()), 'the whole tells the buyer');
	pg_assert_true(ws_change_no_way_back(array('fields' => json_encode($rest)) + $row, pg_test_ws_change_types()), 'and so does the receipt that ends the wait');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_part_paid.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
	$read = array('run' => '', 'key' => 'no_invoice', 'state' => array('order' => array()), 'facts' => array('receipt' => array('why' => 'x')));
	pg_assert_contains('goes on waiting for the rest', ws_order_money_warning('paid', $read), 'said in a chain too, before its invoice is issued');
	pg_assert_same('', ws_order_money_warning('paid', array('key' => '') + $read), 'a part that is refused warns of nothing');
	$said = ws_order_part_paid_warning('receipt_rest', true);
	pg_assert_contains('marked as paid', $said);
	pg_assert_contains('told by e-mail', $said);
	pg_assert_contains('Cancel the Receipt', $said);
	pg_assert_false(strpos($said, 'the rest.') !== false, 'nothing goes on waiting');
	pg_assert_false(strpos(ws_order_part_paid_warning('receipt_rest', false), 'e-mail') !== false);
	pg_assert_true(ws_order_part_paid_hidden(array('ecommerce' => true), $row), 'its figures are the books\'');
	pg_assert_true(ws_order_part_paid_hidden(array('ecommerce' => true), array('fields' => json_encode($rest)) + $row));
	pg_assert_false(ws_order_part_paid_hidden(array('ecommerce' => true, 'erp' => true, 'erp_cash' => true), $row));
	pg_assert_false(ws_order_part_paid_hidden(array('ecommerce' => true), array('fields' => json_encode(array(array('name' => 'part', 'to' => 'payment')))) + $row));
}

// The refusal of the payment on the invoice points to this action.
function test_workspace_change_order_part_paid_is_named_on_the_invoice()
{
	$ran = workspace_change_order_part_paid_test_run('return array(ws_erp_payment_order_refusal($GLOBALS["invoice"], true), ws_erp_payment_order_refusal($GLOBALS["invoice"], false), ws_erp_payment_waiting_note(true));');

	pg_assert_contains('A part of it is recorded on the order too', $ran['out'][0]);
	pg_assert_contains('A part of it is recorded on the order too', $ran['out'][1]);
	pg_assert_contains('cash_account_id', $ran['out'][2]);
	pg_assert_contains('no field', $ran['out'][2]);
}

// The part too is recorded on the invoice; its number for who opens invoices.
function test_workspace_change_order_part_paid_not_on_an_invoice_of_several_orders()
{
	$ran = workspace_change_order_part_paid_test_run('$card = $propose($part); $GLOBALS["shared"] = true; $GLOBALS["did"] = array();
$out = array($card["why"], $propose($part)["why"], $propose(array())["why"], $press($card)); $GLOBALS["viewer"]["erp"] = false; $out[] = $propose(array())["why"]; $out[] = $GLOBALS["invoice"]["paid_total"]; $out[] = $GLOBALS["order"]["paid_at"]; return $out;');

	pg_assert_same(array('', 'It shares ABC7.', 'It shares ABC7.'), array_slice($ran['out'], 0, 3));
	pg_assert_true(is_string($ran['out'][3]), 'nor a card proposed before it stood there');
	pg_assert_same(array('It shares an invoice.', 0, 0), array_slice($ran['out'], 4));
}
