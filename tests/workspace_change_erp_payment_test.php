<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for money received against a sales invoice as a change
 * (includes/workspace/change_erp_payment.php): the figures of the card are
 * the ones erp_post_receipt() stores, one payment is stored once however
 * often it is pressed, what could be read two ways is asked for, and who may.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_invoice.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_erp_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a scene over an issued invoice of 152.91 USD returned, and what was
// written meanwhile. pay() proposes a payment into the bank account.
function workspace_change_erp_payment_run($scene)
{
	$scene = '$GLOBALS["invoice"] = array("status" => "issued", "full_number" => "ABC7") + $GLOBALS["invoice"];
		$pay = function ($amount, $more = array()) { return card("payment", $more + array("amount" => $amount, "cash_account_id" => 3, "doc_date" => "2026-12-05")); };
		$why = function ($values) { return ws_erp_invoice_check("payment", $GLOBALS["invoice"], $values); };
		$to = function ($card) { return array_column($card["fields"], "to", "name"); }; ' . $scene;
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_erp_invoice_run.php') . ' ' . escapeshellarg($scene) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran;
}

function test_workspace_change_erp_payment_stores_what_the_card_shows()
{
	$ran = workspace_change_erp_payment_run('$card = $pay(5000); return array($to($card), $card["fields"][0]["seen"], press($card), $GLOBALS["invoice"]["paid_total"]);');

	pg_assert_same(array('amount' => 5000, 'currency' => 'USD', 'cash_account_id' => 3, 'doc_date' => '2026-12-05', 'payment_method' => 'transfer', 'description' => 'Invoice ABC7'), $ran['out'][0], 'the till\'s own method and the invoice\'s number are filled in');
	pg_assert_same(array('open' => 15291, 'settles' => 5000), $ran['out'][1]);
	pg_assert_same(array('Receipt recorded.'), $ran['out'][2]);
	pg_assert_same(5000, $ran['out'][3], 'a part payment leaves the rest open');
	pg_assert_same('in 5000 USD till 3 transfer 2026-12-05 at 1 base 2026-12-05 = 5000: Invoice ABC7', $ran['did'][0]);

	// The day and the method that were said stand, today where none was.
	$ran = workspace_change_erp_payment_run('return array($to($pay(5000, array("payment_method" => "cheque", "description" => "Half"))), $to(card("payment", array("amount" => 1, "cash_account_id" => 2)))["doc_date"], date("Y-m-d"));');
	pg_assert_same(array('cheque', 'Half'), array($ran['out'][0]['payment_method'], $ran['out'][0]['description']));
	pg_assert_same($ran['out'][2], $ran['out'][1]);
}

function test_workspace_change_erp_payment_is_stored_once()
{
	$changed = 'The open amount of the invoice changed';

	// The whole of it, and a part that would fit twice.
	foreach (array(15291, 5000) as $amount) {
		$ran = workspace_change_erp_payment_run('$a = $pay(' . $amount . '); $b = $pay(' . $amount . '); return array(press($a), press($b), $GLOBALS["invoice"]["paid_total"]);');
		pg_assert_same(array('Receipt recorded.'), $ran['out'][0]);
		pg_assert_true(is_string($ran['out'][1]) && ($ran['out'][1] !== ''), 'the second press is refused');
		pg_assert_same($amount, $ran['out'][2]);
		pg_assert_same(1, count(preg_grep('/^settled/', $ran['did'])));

		// Two at once: the one that waited for the invoice's lock finds the
		// other's money on it.
		$ran = workspace_change_erp_payment_run('$card = $pay(' . $amount . '); $GLOBALS["at_lock"] = function () { $GLOBALS["invoice"]["paid_total"] += ' . $amount . '; }; return press($card);');
		pg_assert_true(is_string($ran['out']), 'refused under the lock');
		pg_assert_same(0, count(preg_grep('/^settled|receipt.created/', $ran['did'])), 'and nothing is allocated');
	}

	pg_assert_contains($changed, $ran['out']);

	$post = pg_test_function_source('erp_post_receipt');
	$guard = (int) strpos($post, "['expected_open']");
	pg_assert_true((strpos($post, 'erp_receipt_invoice_row($invoice_id, true)') < $guard) && ($guard < strpos($post, 'erp_settle(')), 'read under the lock, before anything is allocated');
	pg_assert_contains('erp_tx_rollback()', substr($post, $guard, 200), 'the movement is taken back');

	// A step on the invoice an earlier step wrote: the card is measured once.
	$ran = workspace_change_erp_payment_run('$items = function ($open) { return array(array("name" => "amount", "to" => 5, "seen" => array("open" => $open)), array("name" => "currency", "to" => "USD")); };
		$step = array("action" => "payment", "fields" => json_encode($items(900))); return array(ws_erp_invoice_step_moved($step, array(), $items(900)), ws_erp_invoice_step_moved($step, array(), $items(800)));');
	pg_assert_same('', $ran['out'][0]);
	pg_assert_contains($changed, $ran['out'][1]);
}

function test_workspace_change_erp_payment_asks_instead_of_guessing()
{
	$cases = array(
		array('array("cash_account_id" => 3)', 'Ask the person how much came in: 15291 USD is open'),
		array('array("amount" => 5000)', 'Till (2), Bank (3)'),
		array('array("amount" => 5000, "cash_account_id" => 99)', 'This payment cannot go into till or bank account 99: it is not in use or does not take USD. The person says which one it is: Till (2), Bank (3), Euro bank (5).'),
		array('array("amount" => 20000, "cash_account_id" => 3)', '20000 USD is more than the 15291 USD open'),
		array('array("amount" => 5000, "cash_account_id" => 3, "currency" => "EUR")', 'The invoice is in USD, not in EUR'),
		array('array("amount" => 5000, "cash_account_id" => 3, "doc_date" => "2099-05-01")', 'A day to come.'),
	);

	foreach ($cases as $case) {
		pg_assert_contains($case[1], workspace_change_erp_payment_run('return $why(' . $case[0] . ');')['out'], $case[0]);
	}

	// One till alone is asked for as well.
	pg_assert_contains('Bank (3)', workspace_change_erp_payment_run('$GLOBALS["tills"] = array($GLOBALS["tills"][1]); return $why(array("amount" => 5000));')['out']);
	pg_assert_contains('No till or bank account in use takes USD', workspace_change_erp_payment_run('$GLOBALS["tills"] = array(); return $why(array("amount" => 5000));')['out']);

	$good = 'array("amount" => 5000, "cash_account_id" => 3)';
	$ways = array(
		array('"status" => "paid", "paid_total" => 15291', 'closed'),
		array('"status" => "cancelled"', 'cancelled'),
		array('"direction" => "purchase"', 'Only money received for a sales invoice'),
		array('"doc_type" => "return"', 'Only money received for a sales invoice'),
	);

	foreach ($ways as $way) {
		pg_assert_contains($way[1], workspace_change_erp_payment_run('$GLOBALS["invoice"] = array(' . $way[0] . ') + $GLOBALS["invoice"]; return $why(' . $good . ');')['out'], $way[0]);
	}
}

function test_workspace_change_erp_payment_of_cash_rounded_up()
{
	// 152.91 is 152.90 in cash; 152.95 is no rounding of it.
	$round = '$GLOBALS["site"]["rounds"] = true; $GLOBALS["invoice"]["grand_total"] = 15293; ';
	$ran = workspace_change_erp_payment_run($round . '$card = $pay(15295, array("cash_account_id" => 2)); return array($why($to($card)), $card["fields"][0]["seen"], press($card));');
	pg_assert_same(array('', array('open' => 15293, 'settles' => 15293), array('Receipt recorded.')), $ran['out']);
	pg_assert_true(in_array('rounded 15293', $ran['did'], true), 'the difference is booked');
	pg_assert_contains('is more than', workspace_change_erp_payment_run($round . 'return $why(array("amount" => 15295, "cash_account_id" => 3));')['out'], 'a transfer is not rounded');
}

function test_workspace_change_erp_payment_in_another_currency()
{
	$euro = '$GLOBALS["site"]["fx"] = true; $GLOBALS["invoice"] = array("currency" => "EUR", "exchange_rate" => 1.1) + $GLOBALS["invoice"]; ';
	$rate = '$GLOBALS["rates"]["2026-12-05"] = array("rate" => 1.25, "rate_date" => "2026-12-04", "source" => "tcmb"); ';
	$to = 'array("cash_account_id" => 5)';

	pg_assert_contains('No exchange rate is recorded for EUR', workspace_change_erp_payment_run($euro . 'return $why(array("amount" => 1000, "cash_account_id" => 5, "doc_date" => "2026-12-05"));')['out']);
	pg_assert_contains('Euro bank (5)', workspace_change_erp_payment_run($euro . $rate . 'return $why(array("amount" => 1000, "cash_account_id" => 3));')['out'], 'only a till of that currency');

	// The rate of the card is posted, whatever was recorded since.
	$ran = workspace_change_erp_payment_run($euro . $rate . '$card = $pay(1000, ' . $to . '); $GLOBALS["rates"]["2026-12-05"]["rate"] = 1.5; return array($to($card)["exchange_rate"], $card["fields"][0]["seen"]["base"], press($card));');
	pg_assert_same(array('1.25000000', 1250, array('Receipt recorded.')), $ran['out']);
	pg_assert_contains('at 1.25 tcmb 2026-12-04 = 1250', $ran['did'][0]);

	$ran = workspace_change_erp_payment_run($euro . $rate . 'return press($pay(1000, array("exchange_rate" => "1.3") + ' . $to . '));');
	pg_assert_contains('at 1.3 manual 2026-12-05 = 1300', $ran['did'][0], 'a rate that was said');
}

// Whoever hears of the card without seeing it (the assistant that wrote it, a
// later turn, an application) is given the words of its rows.
function test_workspace_change_erp_payment_is_told_as_its_card_writes_it()
{
	$ran = workspace_change_erp_payment_run('$GLOBALS["site"]["fx"] = true; $GLOBALS["invoice"] = array("currency" => "EUR", "exchange_rate" => 1.1) + $GLOBALS["invoice"];
		$GLOBALS["rates"]["2026-12-05"] = array("rate" => 1.25, "rate_date" => "2026-12-04", "source" => "tcmb");
		$card = $pay(1000, array("cash_account_id" => 5)); $rows = ws_erp_payment_rows(array(), $card["fields"], 0);
		$told = ws_erp_payment_told($card["fields"]); return array($rows, array_column($told, "to", "label"), array_column($told, "to", "name"));');
	list($rows, $labels, $told) = $ran['out'];
	pg_assert_same($rows, $labels, 'the rows of the card and nothing else');
	pg_assert_contains('Euro bank', $told['cash_account_id'], 'the till by its name');
	pg_assert_same($rows['Amount'], $told['amount'], 'in the currency of the payment');
	pg_assert_same($rows['Payment Method'], $told['payment_method']);

	foreach (array('change_fields.php', 'ai_money.php', 'api_resources.php') as $file) {
		pg_assert_contains('ws_erp_payment_told(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), $file);
	}
}

// What the receipt's screen takes, the card takes: a payment is refused where
// the order itself waits for it and nowhere else.
function test_workspace_change_erp_payment_of_an_order_follows_the_receipt_screen()
{
	$of = '$GLOBALS["invoice"]["order_id"] = 12; ';
	$pay = '$card = $pay($GLOBALS["invoice"]["grand_total"] - $GLOBALS["invoice"]["paid_total"]); return array($why($to($card)), press($card), $GLOBALS["invoice"]["status"], press($card));';
	$taken = array(
		'a counter sale with Collect later' => '',
		'a split sale with the rest open' => '$GLOBALS["invoice"]["paid_total"] = 10000; ',
		'paid by card, the invoice left open' => '$GLOBALS["order"] = array("type" => "online", "payment_method" => "Credit/Debit Card", "transaction_id" => "ch_1", "paid_at" => 1796000000) + $GLOBALS["order"]; ',
		'a cancelled order whose invoice is open' => '$GLOBALS["order"] = array("status" => "cancelled", "payment_method" => "Offline Payment") + $GLOBALS["order"]; ',
		'the order is gone' => '$GLOBALS["order"]["id"] = 13; ',
	);

	foreach ($taken as $label => $scene) {
		$ran = workspace_change_erp_payment_run($of . $scene . $pay);
		pg_assert_same('', $ran['out'][0], $label);
		pg_assert_same(array(array('Receipt recorded.'), 'paid'), array_slice($ran['out'], 1, 2), $label);
		pg_assert_contains('closed', $ran['out'][3], $label . ', pressed twice');
		pg_assert_same(1, count(preg_grep('/^settled /', $ran['did'])), $label . ', stored once');
	}

	$good = 'return $why(array("amount" => 5000, "cash_account_id" => 3));';
	$refused = array(
		'the receipt of a card payment was written already' => array('$GLOBALS["order"]["paid_at"] = 1796000000; $GLOBALS["invoice"] = array("status" => "paid", "paid_total" => 15291) + $GLOBALS["invoice"]; ', 'already closed'),
		'the invoice went with the order' => array('$GLOBALS["order"]["status"] = "cancelled"; $GLOBALS["invoice"]["status"] = "cancelled"; ', 'cancelled'),
		'a returned order' => array('$GLOBALS["site"]["returned"] = 15291; ', 'already closed'),
		'a part of it returned' => array('$GLOBALS["site"]["returned"] = 12000; ', '3291 USD open on this invoice'),
	);

	foreach ($refused as $label => list($scene, $why)) {
		pg_assert_contains($why, workspace_change_erp_payment_run($of . $scene . $good)['out'], $label);
	}
}

function test_workspace_change_erp_payment_is_the_orders_own_while_it_waits()
{
	$scene = '$GLOBALS["invoice"]["order_id"] = 12; $GLOBALS["order"] = array("type" => "online", "payment_method" => "Offline Payment") + $GLOBALS["order"]; ';
	$ask = '$ask = function ($viewer) { return ws_erp_invoice_check("payment", $GLOBALS["invoice"], array("amount" => 5000), $viewer); }; ';
	list($asker, $others, $rightless, $nobody) = workspace_change_erp_payment_run($scene . $ask . 'return array($ask(array("ecommerce" => true, "names_order" => true)),
		$ask(array("ecommerce" => true, "names_order" => false)), $ask(array("ecommerce" => false, "names_order" => true)), $ask(array()));')['out'];

	pg_assert_contains('order 1042', $asker, 'before the till is asked for');
	pg_assert_contains('Payment Received', $asker, 'the button by the name the screen shows');
	pg_assert_contains('<#invoice:4>', $asker);
	pg_assert_contains('Payment Received', $others);

	foreach (array($others, $rightless, $nobody) as $text) {
		pg_assert_same($others, $text);
		pg_assert_false(strpos($text, '1042') !== false, 'no number for who may not read it');
		pg_assert_false(strpos($text, '12') !== false);
	}

	// A part its gift cards left unpaid waits as well; the draft of a waiting
	// order is refused before a chain issues it.
	pg_assert_same($others, workspace_change_erp_payment_run('$GLOBALS["invoice"]["order_id"] = 12; $GLOBALS["order"]["gift_card_short"] = 300; return $why(array("amount" => 5000));')['out']);
	pg_assert_same(array($others, ''), workspace_change_erp_payment_run($scene . '$GLOBALS["invoice"]["status"] = "draft"; $read = ws_erp_invoice_read("payment", 4); return array($read["why"], $read["key"]);')['out']);

	// Read by others wherever nobody but the asker is answered.
	pg_assert_contains("\$asker['names_order'] = (\$action === 'payment') && !\$for_proposal && !\$typed && ws_erp_payment_order_told(\$asker_id, \$channel_id, \$task_id);", pg_test_function_source('ws_changes_input'));
}

// Channel 5 is the team's, 6 a guest's room; task 8 stands in the latter.
function test_workspace_change_erp_payment_names_no_order_where_a_guest_reads()
{
	$place = 'require_once(PG_FUNCTIONS_DIR . "/includes/workspace/answer_readers.php");
		function ws_channel($id) { return in_array($id, array(5, 6), true) ? array("id" => $id, "kind" => "private", "guest" => ($id === 6)) : null; }
		function ws_task($id) { return ($id === 8) ? array("id" => 8, "channel_id" => 6) : null; }
		function ws_channel_is_thread($channel) { return false; }
		function ws_channel_is_assistant_talk($channel) { return false; }
		function ws_channel_is_guest($channel) { return $channel["guest"]; }
		function ws_guests_ready() { return false; }
		$told = function ($channel, $task = 0) { return ws_erp_payment_order_told(1, $channel, $task); }; ';

	pg_assert_same(array(true, false, false, true), workspace_change_erp_payment_run($place . 'return array($told(5), $told(6), $told(0, 8), $told(0));')['out']);
}

// The money the card is about may be what paid the order since: paid_at
// leaves the invoice's open amount as it was.
function test_workspace_change_erp_payment_is_not_recorded_on_an_order_paid_since()
{
	$of = '$GLOBALS["invoice"]["order_id"] = 12; $card = $pay(5000); ';
	$ran = workspace_change_erp_payment_run($of . '$GLOBALS["order"]["paid_at"] = 1796000500; return array($card["fields"][0]["seen"], press($card));');
	pg_assert_same(array('open' => 15291, 'settles' => 5000, 'paid_at' => 0), $ran['out'][0]);
	pg_assert_contains('the order of this invoice changed', $ran['out'][1]);
	pg_assert_false(strpos($ran['out'][1], '1042') !== false, 'a card is read by others');
	pg_assert_same(array(), $ran['did']);

	$ran = workspace_change_erp_payment_run($of . '$GLOBALS["order"]["payment_method"] = "Offline Payment"; return press($card);');
	pg_assert_contains('Payment Received', $ran['out'], 'it came to wait for its payment');
	pg_assert_same(array(), $ran['did']);
}

// "Invoice ABC7 is paid", its order waiting for the transfer: the model reads
// the invoice first, so the read says whose payment it is before a till is
// asked for.
function test_workspace_change_erp_payment_read_says_the_order_waits()
{
	$scene = '$GLOBALS["order"] = array("payment_method" => "Offline Payment", "type" => "online") + $GLOBALS["order"];
		$GLOBALS["orders"] = array(array("id" => 13, "paid_at" => 1796000500) + $GLOBALS["order"], array("id" => 14, "type" => "local", "payment_method" => "") + $GLOBALS["order"], array("id" => 15) + $GLOBALS["order"]);
		$row = function ($id, $order_id, $more = array()) { return $more + array("id" => $id, "direction" => "sales", "doc_type" => "invoice", "status" => "issued", "order_id" => $order_id); }; ';

	$ran = workspace_change_erp_payment_run($scene . 'return ws_erp_payment_orders_told($row(4, 12), true);');
	$note = (string) ($ran['out']['order_waiting_note'] ?? '');
	pg_assert_same('<#order:12>', $ran['out']['order_waiting'] ?? null);
	pg_assert_same(4, $ran['out']['id'], 'the invoice as it was');
	pg_assert_contains('type order', $note);
	pg_assert_contains('action paid', $note);
	pg_assert_contains('do not ask which till', $note);

	// A list: the rows that wait, one note, one query.
	$ran = workspace_change_erp_payment_run($scene . 'return ws_erp_payment_orders_told(array("data" => array($row(4, 12), $row(5, 13), $row(6, 14), $row(7, 0), $row(8, 15, array("status" => "partially_paid")),
		$row(9, 12, array("doc_type" => "return")), $row(10, 12, array("status" => "cancelled")), $row(11, 12, array("status" => "paid")), $row(16, 12, array("direction" => "purchase"))), "page" => array("limit" => 20)), true);');
	pg_assert_same(array(4 => '<#order:12>', 8 => '<#order:15>'), array_column(array_filter($ran['out']['data'], function ($row) { return isset($row['order_waiting']); }), 'order_waiting', 'id'),
		'not one paid, a counter sale, one of no order, a return, a cancelled, a paid or a purchase invoice');
	pg_assert_same($note, $ran['out']['order_waiting_note']);
	pg_assert_same(array('limit' => 20), $ran['out']['page']);
	pg_assert_same(array('orders 12,13,14,15'), $ran['did']);

	// The one record under data, as a route may answer it.
	pg_assert_same('<#order:12>', workspace_change_erp_payment_run($scene . 'return ws_erp_payment_orders_told(array("data" => $row(4, 12)), true);')['out']['data']['order_waiting']);

	// Without the right to orders nothing is proposed, and no order is named.
	$out = workspace_change_erp_payment_run($scene . 'return ws_erp_payment_orders_told($row(4, 12), false);')['out'];
	pg_assert_same(true, $out['order_waiting']);
	pg_assert_contains('do not ask which till', $out['order_waiting_note']);
	pg_assert_false(strpos($out['order_waiting_note'], 'propose_change') !== false);

	// Nothing waits: the answer as it was, and no query without an order.
	pg_assert_same(array(array('data' => array()), array()), array_values(workspace_change_erp_payment_run('return ws_erp_payment_orders_told(array("data" => array()), true);')));
	pg_assert_false(isset(workspace_change_erp_payment_run($scene . 'return ws_erp_payment_orders_told($row(5, 13), true);')['out']['order_waiting_note']));

	// Said by read_module before the answer is measured and fitted.
	$read = pg_test_function_source('ws_ai_module_reads_read');
	$told = strpos($read, 'ws_erp_payment_orders_told($done[\'body\'], $orders)');
	pg_assert_true($told !== false);
	pg_assert_true($told < strpos($read, 'ws_ai_reads_run_fit('));
	pg_assert_contains("\$orders = isset(\$readable['order']) && ws_change_allowed(\$asker, 'order');", $read);
}

// The same invoice opened by its id with read_record: the assistant asked for
// a till, as that answer said nothing of the order.
function test_workspace_change_erp_payment_one_record_says_the_order_waits()
{
	$scene = '$GLOBALS["order"] = array("payment_method" => "Offline Payment", "type" => "online") + $GLOBALS["order"];
		$GLOBALS["may"] = true; $GLOBALS["readable"] = array("order" => "Order", "invoice" => "Invoice");
		function ws_change_allowed($asker, $type) { return ($type === "order") && $GLOBALS["may"]; }
		function ws_ai_readable_types($asker) { return $GLOBALS["readable"]; }
		function ws_ai_type_scope($type) { return $type . "s:read"; }
		$told = function ($more = array(), $scopes = null) { return ws_erp_payment_record_told($more + array("order_id" => 12) + $GLOBALS["invoice"], array("id" => 9), $scopes); };
		$rows = function ($order) { return array_slice(ws_erp_payment_orders_told(array("order_id" => 12) + $GLOBALS["invoice"], $order), 0, 2); }; ';

	$ran = workspace_change_erp_payment_run($scene . 'return array($told(), $rows(true));');
	pg_assert_same('<#order:12>', $ran['out'][0]['order_waiting']);
	ksort($ran['out'][0]);
	ksort($ran['out'][1]);
	pg_assert_same($ran['out'][1], $ran['out'][0], 'word for word as read_module, and nothing of the row beside it');

	// Without the right to orders, or where the assistant may not read them.
	foreach (array('$GLOBALS["may"] = false; ', 'unset($GLOBALS["readable"]["order"]); ') as $without) {
		$ran = workspace_change_erp_payment_run($scene . $without . 'return array($told(), $rows(false));');
		pg_assert_same(true, $ran['out'][0]['order_waiting']);
		pg_assert_same($ran['out'][1]['order_waiting_note'], $ran['out'][0]['order_waiting_note']);
	}

	// A return, a paid, a cancelled and a purchase invoice, and one of no
	// order: nothing, and no order is asked for.
	$ran = workspace_change_erp_payment_run($scene . 'return array($told(array("doc_type" => "return")), $told(array("status" => "paid")), $told(array("status" => "cancelled")), $told(array("direction" => "purchase")), $told(array("order_id" => 0)));');
	pg_assert_same(array(array(), array(), array(), array(), array()), $ran['out']);
	pg_assert_same(array(), $ran['did']);

	// Claude's route: the key that asks decides, not Pinegrap AI's application.
	$ran = workspace_change_erp_payment_run($scene . '$GLOBALS["readable"] = array(); return array($told(array(), array("orders:read")), $told(array(), array("erp:read")));');
	pg_assert_same(array('<#order:12>', true), array_column($ran['out'], 'order_waiting'));
	pg_assert_contains('among the changes of your answer: type order', $ran['out'][0]['order_waiting_note']);
	pg_assert_false(strpos(json_encode($ran['out']), 'propose_change') !== false, 'Claude has no such tool');

	// The one reader behind every way asks it for an invoice alone.
	$read = pg_test_function_source('ws_ai_record_present');
	pg_assert_true(preg_match('/if \(\$record && \(\$change_type === \'erp_invoice\'\)\) \{[^}]+ws_erp_payment_record_told\(\$record, \$asker, \$scopes\);\s+\}/', $read) === 1);
	pg_assert_same(1, substr_count($read, 'ws_erp_payment_record_told('));
}

// "Whose is invoice ABC7?", then "It was paid": the second line is a new
// request that holds nothing of the first one's read.
function test_workspace_change_erp_payment_a_talk_says_the_order_waits()
{
	$scene = '$GLOBALS["order"] = array("payment_method" => "Offline Payment", "type" => "online") + $GLOBALS["order"];
		$GLOBALS["orders"] = array(array("id" => 13, "paid_at" => 1796000500) + $GLOBALS["order"], array("id" => 14, "status" => "cancelled") + $GLOBALS["order"], array("id" => 15) + $GLOBALS["order"]);
		$GLOBALS["invoices"] = array();
		foreach (array(4 => 12, 5 => 13, 6 => 14, 7 => 0, 8 => 15) as $id => $order_id) { $GLOBALS["invoices"][] = array("id" => $id, "order_id" => $order_id) + array("status" => "issued") + $GLOBALS["invoice"]; }
		$GLOBALS["may"] = true; $GLOBALS["types"] = array("order" => 1, "invoice" => 1); $GLOBALS["readable"] = $GLOBALS["types"];
		function ws_change_allowed($asker, $type) { return ($type === "order") && $GLOBALS["may"]; }
		function ws_ai_readable_types($asker) { return $GLOBALS["readable"]; }
		function ws_ref_types($asker) { return $GLOBALS["types"]; }
		function ws_ai_type_scope($type) { return $type . "s:read"; }
		$told = function ($ids, $scopes = null) { return implode("\n", ws_erp_payment_talk_told($ids, array("id" => 9), $scopes)); }; ';

	$ran = workspace_change_erp_payment_run($scene . 'return array($told(array(4)), ws_erp_payment_waiting_note(true));');
	pg_assert_contains('<#invoice:4> order_waiting: <#order:12>', $ran['out'][0]);
	pg_assert_contains('order_waiting_note: ' . $ran['out'][1], $ran['out'][0], 'word for word as the read says it');
	pg_assert_false(strpos($ran['out'][0], 'More than one') !== false, 'one alone leaves nothing to ask');
	pg_assert_same(array('invoices 4', 'orders 12'), $ran['did']);

	// Two that wait are both named, one read for all; one paid, one of a
	// cancelled order and one of no order say nothing.
	$ran = workspace_change_erp_payment_run($scene . 'return $told(array(8, 7, 6, 5, 4));');
	pg_assert_contains("<#invoice:8> order_waiting: <#order:15>\n<#invoice:4> order_waiting: <#order:12>\n", $ran['out'], 'the one named last first');
	pg_assert_contains('More than one invoice waits', $ran['out']);
	pg_assert_same(1, substr_count($ran['out'], 'order_waiting_note'));
	pg_assert_false((bool) preg_match('/<#invoice:[567]>/', $ran['out']));
	pg_assert_same(2, count($ran['did']));

	foreach (array('5', '6', '7', '99') as $id) {
		pg_assert_same('', workspace_change_erp_payment_run($scene . 'return $told(array(' . $id . '));')['out'], $id);
	}

	pg_assert_same('', workspace_change_erp_payment_run($scene . '$GLOBALS["invoices"][0]["status"] = "paid"; return $told(array(4));')['out'], 'paid in the meantime');

	// Without the right to the invoice or to the order, the person's or the
	// application's, nothing is read and nothing is said.
	foreach (array('$GLOBALS["may"] = false; ', 'unset($GLOBALS["readable"]["order"]); ', 'unset($GLOBALS["readable"]["invoice"]); ') as $without) {
		$ran = workspace_change_erp_payment_run($scene . $without . 'return $told(array(4));');
		pg_assert_same('', $ran['out'], $without);
		pg_assert_same(array(), $ran['did'], $without);
	}

	$ran = workspace_change_erp_payment_run($scene . 'return $told(array());');
	pg_assert_same(array('', array()), array($ran['out'], $ran['did']));

	// Claude: the key that asks, beside the person's own rights.
	$both = 'array("orders:read", "invoices:read")';
	$ran = workspace_change_erp_payment_run($scene . '$GLOBALS["readable"] = array(); return array($told(array(4), ' . $both . '), $told(array(4), array("orders:read")), $told(array(4), array("invoices:read")), $told(array(4), array()));');
	pg_assert_contains('<#order:12>', $ran['out'][0]);
	pg_assert_contains('among the changes of your answer', $ran['out'][0]);
	pg_assert_same(array('', '', ''), array_slice($ran['out'], 1));

	foreach (array('invoice', 'order') as $type) {
		$ran = workspace_change_erp_payment_run($scene . 'unset($GLOBALS["types"]["' . $type . '"]); return $told(array(4), ' . $both . ');');
		pg_assert_same(array('', array()), array($ran['out'], $ran['did']), $type);
	}
}

// The text a job's turn about one invoice begins with: that turn may change no
// order, so none is asked to be proposed.
function test_workspace_change_erp_payment_the_text_of_a_turn_says_it()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_list.php');

	$text = ws_ai_record_text('invoice', array('tag' => '<#invoice:4>', 'fields' => array('notes' => 'Thanks'), 'order_waiting' => '<#order:12>', 'order_waiting_note' => 'x'));
	pg_assert_contains("notes: Thanks\norder_waiting: <#order:12>\norder_waiting_note: ", $text);
	pg_assert_contains('do not ask which till', $text);
	pg_assert_contains('This turn changes no order', $text);
	pg_assert_false(strpos($text, 'propose') !== false);

	$text = ws_ai_record_text('invoice', array('tag' => '<#invoice:4>', 'fields' => array('notes' => 'Thanks'), 'order_waiting' => true, 'order_waiting_note' => 'x'));
	pg_assert_contains("order_waiting: true\n", $text);
	pg_assert_contains('somebody with the right to orders', $text);

	pg_assert_same('notes: Thanks', ws_ai_record_text('invoice', array('tag' => '<#invoice:4>', 'fields' => array('notes' => 'Thanks'))));
}

// Claude's record route: the tag, or the word true, and its note.
function test_workspace_change_erp_payment_in_the_record_route()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude.php');
	$of = function ($read) { return array_intersect_key(ws_api_claude_record_present($read), array('order_waiting' => 1, 'order_waiting_note' => 1)); };

	pg_assert_same(array('order_waiting' => '<#order:12>', 'order_waiting_note' => 'n'), $of(array('order_waiting' => '<#order:12>', 'order_waiting_note' => 'n')));
	pg_assert_same(array('order_waiting' => 'true', 'order_waiting_note' => 'n'), $of(array('order_waiting' => true, 'order_waiting_note' => 'n')));
	pg_assert_same(array('order_waiting' => null, 'order_waiting_note' => null), $of(array('tag' => '<#page:9>')));
	pg_assert_contains('ws_ai_record_present($asker, $type, $record_id, api_current_scopes())', pg_test_function_source('ws_api_claude_record'));
}

// The order's screen and the card ask one question and name one button.
function test_workspace_change_erp_payment_asks_what_the_order_screen_asks()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_payment_received.php');
	$waits = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'total' => 500);
	pg_assert_true(pg_order_payment_received_offered($waits));
	pg_assert_false(pg_order_payment_received_offered(array('payment_method' => '', 'type' => 'local') + $waits), 'a counter sale');
	pg_assert_false(pg_order_payment_received_offered(array_diff_key($waits, array('paid_at' => 0))), 'before the upgrade nothing tells');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains('$order_awaiting_payment    = pg_order_payment_received_offered($row);', $screen);
	pg_assert_contains('if (!pg_order_payment_received_offered($paid_row)) {', $screen);
	pg_assert_true(preg_match('/if \(\$order_awaiting_payment && \(\$order_shared_invoice === \'\'\)\) \{\s+\$output_mark_paid_button =.{1,1400}?name="submit_mark_paid".{1,600}?lang\(\'Payment Received\'\)/s', $screen) === 1, 'the button and its name');
	pg_assert_contains("lang('Payment Received')", pg_test_function_source('ws_erp_payment_order_refusal'));

	foreach (array('ai.php', 'claude.php') as $file) {
		pg_assert_false(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file), 'Mark as paid') !== false, $file);
	}
}

function test_workspace_change_erp_payment_waits_for_the_draft_to_be_issued()
{
	$draft = '$GLOBALS["invoice"] = array("status" => "draft", "full_number" => "", "grand_total" => 0) + $GLOBALS["invoice"]; $read = ws_erp_invoice_read("payment", 4); ';

	$ran = workspace_change_erp_payment_run($draft . 'return array(ws_erp_payment_check($read, array("amount" => 5000, "cash_account_id" => 3)), ws_erp_payment_check($read, array("amount" => 5000))["key"], ws_erp_payment_check($read, array("amount" => 99999, "cash_account_id" => 3))["key"]);');
	pg_assert_same(array(array('why' => 'A draft is not a document yet; issue it first.', 'key' => 'not_issued'), '', ''), $ran['out'], 'what is missing is asked for now, no later step mends it');

	$ran = workspace_change_erp_payment_run($draft . '$card = $pay(5000); $GLOBALS["invoice"] = array("status" => "issued", "full_number" => "ABC8", "grand_total" => 15291) + $GLOBALS["invoice"]; return array($card["fields"][0]["seen"]["open"], isset($to($card)["description"]), press($card));');
	pg_assert_same(array(15291, false, array('Receipt recorded.')), $ran['out'], 'measured on what the draft will be issued at');
	pg_assert_contains(': Invoice ABC8', $ran['did'][0], 'under the number it got');
}

function test_workspace_change_erp_payment_needs_the_cash_right()
{
	pg_assert_same('', ws_erp_payment_refused(array('erp_cash' => true), 'erp_invoice', 'payment'));
	pg_assert_true(ws_erp_payment_refused(array(), 'erp_invoice', 'payment') !== '');
	pg_assert_same('', ws_erp_payment_refused(array(), 'erp_invoice', 'issue'), 'another action is not asked');

	$ran = workspace_change_erp_payment_run('$GLOBALS["site"]["no_cash"] = true; return press($pay(5000));');
	pg_assert_contains('right to cash and bank', $ran['out']);
	pg_assert_same(array(), $ran['did']);

	// Asked as it is proposed, as a card is drawn and as a later step.
	pg_assert_contains('ws_erp_payment_refused($asker', pg_test_function_source('ws_changes_input'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
	pg_assert_contains('ws_erp_payment_refused($viewer', pg_test_function_source('ws_change_card_sees'));
	pg_assert_contains('ws_change_card_sees($viewer', pg_test_function_source('ws_changes_map'));
	pg_assert_contains('ws_erp_payment_refused($viewer', pg_test_function_source('ws_erp_payment_later'));
}

function test_workspace_change_erp_payment_says_how_it_is_taken_back()
{
	pg_assert_contains('Cancel the Receipt', ws_erp_payment_warning());
	pg_assert_same(false, ws_change_no_way_back(array('record_type' => 'erp_invoice', 'action' => 'payment', 'fields' => '[]'), pg_test_ws_change_types()));

	$ran = workspace_change_erp_payment_run('$card = $pay(5000); $GLOBALS["account"]["title"] = "Buyer"; return ws_erp_payment_rows(array("record_id" => 4), $card["fields"], 1);');
	pg_assert_same(array('Current account' => 'Buyer', 'Amount' => '5000 USD', 'Till or bank account' => 'Bank', 'Payment Method' => 'Bank transfer', 'Date' => '2026-12-05',
		'Open before' => '15291 USD', 'Open after' => '10291 USD', 'Description' => 'Invoice ABC7'), $ran['out']);
}

// These reach lang() through a variable, where tools/check_lang.php cannot
// see them.
function test_workspace_change_erp_payment_sentences_are_translated()
{
	$known = (array) json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/a.json'), true);

	foreach (array('A payment of {var:1} was recorded on Claude\'s proposal.' => 'ws_erp_invoice_words',
		'A payment of invoice {var:1} was recorded in the Workspace, on Claude\'s proposal.' => 'ws_change_write_erp_invoice') as $text => $function) {
		pg_assert_contains(addslashes($text), pg_test_function_source($function));
		pg_assert_true(isset($known[$text]), $text);
	}
}
