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
		array('array("amount" => 5000, "cash_account_id" => 3, "doc_date" => "2027-05-01")', 'A day to come.'),
	);

	foreach ($cases as $case) {
		pg_assert_contains($case[1], workspace_change_erp_payment_run('return $why(' . $case[0] . ');')['out'], $case[0]);
	}

	// One till alone is asked for as well.
	pg_assert_contains('Bank (3)', workspace_change_erp_payment_run('$GLOBALS["tills"] = array($GLOBALS["tills"][1]); return $why(array("amount" => 5000));')['out']);
	pg_assert_contains('No till or bank account in use takes USD', workspace_change_erp_payment_run('$GLOBALS["tills"] = array(); return $why(array("amount" => 5000));')['out']);

	$good = 'array("amount" => 5000, "cash_account_id" => 3)';
	$ways = array(
		array('"order_id" => 12', 'This is the invoice of order 12'),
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
	pg_assert_contains('ws_erp_payment_refused($viewer', pg_test_function_source('ws_changes_map'));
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
