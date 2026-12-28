<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the money of an order as a change an assistant proposes
 * (includes/workspace/change_order_money.php): the payment recorded and the
 * refund given as store credit, for the amount the card shows and once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_documents.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_processed.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');

function workspace_change_order_money_test_paid($order, $awaited, $values = array())
{
	$plan = ws_order_money_plan('paid', $order + array('id' => 7, 'status' => 'complete', 'paid_at' => 0), array('awaited' => $awaited), $values);
	pg_assert_same($plan['run'] === '', $plan['why'] !== '', 'it runs or says why not');

	return $plan;
}

function workspace_change_order_money_test_credit($order = array(), $facts = array(), $values = array())
{
	$plan = ws_order_money_plan('credit', $order + array('id' => 7, 'status' => 'cancelled', 'refund_status' => 'manual_required'),
		$facts + array('owed' => 5000, 'credit' => 5500, 'account' => true, 'given' => false, 'held' => '', 'elsewhere' => ''), $values);
	pg_assert_same($plan['run'] === '', $plan['why'] !== '', 'it runs or says why not');

	return $plan;
}

// view_order.php opens to the shop's right alone.
function test_workspace_change_order_money_asks_the_right_of_its_screen()
{
	foreach (ws_order_money_actions() as $action) {
		pg_assert_same('', ws_order_documents_refused(array('ecommerce' => true, 'erp' => false), 'order', $action));
		pg_assert_true(ws_order_documents_refused(array('ecommerce' => false, 'erp' => true), 'order', $action) !== '', 'the ERP\'s right does not open it');
	}
}

// Every list that names an action for good names these two.
function test_workspace_change_order_money_is_a_persons_press()
{
	foreach (ws_order_money_actions() as $action) {
		pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('order', $action, array()), $action);
		pg_assert_true(in_array($action, ws_change_types()['order']['actions'], true), $action);
		pg_assert_true(strlen($action) <= 10, 'it fits ws_ai_changes.action');

		foreach (array(ws_order_document_labels(), ws_order_document_done_words()) as $words) {
			pg_assert_true(($words[$action] ?? '') !== '', $action . ' has its words');
		}

		pg_assert_false(strpos(ws_order_document_sentence($action), '{var:2}') !== false, 'the channel is told no amount');
	}

	pg_assert_same(array('table' => 'orders', 'action' => 'refund'), ws_change_audit_target('order', 'credit', array('ok' => true)));
	pg_assert_same(array('table' => 'orders', 'action' => 'update'), ws_change_audit_target('order', 'paid', array('ok' => true)), 'as Payment Received');
	pg_assert_same(array('amount', 'part', 'cash_account_id', 'doc_date', 'payment_method', 'currency', 'exchange_rate', 'description'), array_keys(ws_change_fields_for(ws_change_types()['order'], 'paid')), 'a part of it is a receipt');
	pg_assert_same(array('amount', 'credit'), array_keys(ws_change_fields_for(ws_change_types()['order'], 'credit')));
	pg_assert_same(array('amount', 'left', 'cancel_booking'), array_keys(ws_change_fields_for(ws_change_types()['order'], 'refund')));
	pg_assert_same(array(), ws_change_audit_target('order', 'refund', array('ok' => true)), 'pg_order_refund_follow() writes its line');
}

function test_workspace_change_order_money_records_the_payment_shown()
{
	$whole = array('part' => 'payment', 'amount' => 5000);

	pg_assert_same('paid', workspace_change_order_money_test_paid(array(), $whole)['run']);
	pg_assert_same('paid', workspace_change_order_money_test_paid(array(), $whole, array('amount' => 5000, 'part' => 'payment'))['run']);
	pg_assert_contains('Propose it again', workspace_change_order_money_test_paid(array(), $whole, array('amount' => 2000))['why'], 'a part is never recorded as the whole');
	pg_assert_same(pg_order_payment_shown_text(), workspace_change_order_money_test_paid(array(), $whole, array('amount' => 5000, 'part' => 'gift_card_short'))['why'], 'nor another payment of the same amount');
}

function test_workspace_change_order_money_says_why_it_records_none()
{
	$plan = workspace_change_order_money_test_paid(array('paid_at' => 9), null);
	pg_assert_same(array('already', array('type' => 'order', 'id' => 7)), array($plan['key'], $plan['made']));
	$short = array('part' => 'gift_card_short', 'amount' => 300);
	pg_assert_same('already', workspace_change_order_money_test_paid(array('paid_at' => 9), $short, array('amount' => 5000, 'part' => 'payment'))['key'], 'the payment is there, another part waits');
	pg_assert_same('paid', workspace_change_order_money_test_paid(array('paid_at' => 9), $short)['run'], 'which is recorded by itself');
	pg_assert_same('', workspace_change_order_money_test_paid(array(), null)['key'], 'one that waits for nothing');
	pg_assert_contains('never placed', workspace_change_order_money_test_paid(array('status' => 'incomplete'), null)['why']);
	pg_assert_same('order_cancelled', workspace_change_order_money_test_paid(array('status' => 'cancelled'), array('part' => 'payment', 'amount' => 5000))['key'], 'a restore before it opens it');
	pg_assert_same('', workspace_change_order_money_test_paid(array('status' => 'cancelled', 'paid_at' => 9), null)['key']);
}

function test_workspace_change_order_money_gives_the_credit_shown()
{
	pg_assert_same('credit', workspace_change_order_money_test_credit(array(), array(), array('amount' => 5000, 'credit' => 5500))['run']);
	pg_assert_contains('not the amount shown before', workspace_change_order_money_test_credit(array(), array('owed' => 4000), array('amount' => 5000, 'credit' => 5500))['why']);
	pg_assert_contains('not the amount of this change', workspace_change_order_money_test_credit(array(), array('credit' => 5000), array('amount' => 5000, 'credit' => 5500))['why'], 'the bonus changed');
	pg_assert_same('order_open', workspace_change_order_money_test_credit(array('status' => 'complete', 'refund_status' => ''))['key'], 'the cancellation before it opens it');
}

function test_workspace_change_order_money_says_why_it_gives_none()
{
	pg_assert_same('already', workspace_change_order_money_test_credit(array('refund_status' => 'refunded'), array('given' => true))['key']);
	pg_assert_same('', workspace_change_order_money_test_credit(array('refund_status' => 'refunded'))['key'], 'money that went back another way is no store credit');
	pg_assert_same('It is held.', workspace_change_order_money_test_credit(array(), array('held' => 'It is held.'))['why']);
	pg_assert_contains('no customer account', workspace_change_order_money_test_credit(array(), array('account' => false))['why']);
	pg_assert_contains('own screen', workspace_change_order_money_test_credit(array(), array('elsewhere' => 'It pays another invoice.'))['why']);
	pg_assert_contains('paid back already', workspace_change_order_money_test_credit(array(), array('credit' => 0))['why']);
	pg_assert_contains('exchange rate', workspace_change_order_money_test_credit(array(), array('credit' => null))['why']);
	pg_assert_contains('not waiting', workspace_change_order_money_test_credit(array(), array('owed' => 0))['why']);
}

// The order screen and the card ask one question.
function test_workspace_change_order_money_asks_what_the_screen_asks()
{
	pg_assert_contains('h(pg_order_payment_question($head_order))', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'));
}

// A shop of its own: one order that waits for its payment, and store credit.
function workspace_change_order_money_test_scene($scene)
{
	return pg_test_change_chain('
defined("OUTPUT_PATH") || define("OUTPUT_PATH", "/");
defined("OUTPUT_SOFTWARE_DIRECTORY") || define("OUTPUT_SOFTWARE_DIRECTORY", "pinegrap");
$GLOBALS["holds"] = array("ecommerce" => true, "erp" => false);
$GLOBALS["pdo"]->exec("CREATE TABLE money (id INT, total INT, paid_at INT DEFAULT 0, gift_card_short INT DEFAULT 0, refund_status TEXT DEFAULT \'\', refund_reference TEXT DEFAULT \'\')");
$GLOBALS["pdo"]->exec("INSERT INTO money (id, total) VALUES (7, 5000)");
$GLOBALS["pdo"]->exec("DROP VIEW orders");
$GLOBALS["pdo"]->exec("CREATE VIEW orders AS SELECT r.id, r.status, \'local\' AS type, m.total, m.paid_at, m.gift_card_short, m.refund_status, m.refund_reference FROM records r LEFT JOIN money m ON m.id = r.id WHERE r.kind = \'order\'");
function pay($set) { db("UPDATE money SET " . $set . " WHERE id = 7"); }
function pg_order_record_payment_plan($order) { return ($order["gift_card_short"] > 0) ? "gift_card_short" : ((($order["status"] === "complete") && !$order["paid_at"]) ? "payment" : ""); }
function pg_order_erp_received($id) { return 0; }
function pg_order_erp_returned($id) { return 0; }
function pg_order_cod_remainder($order) { return (int) $order["total"]; }
function pg_order_cancel_lock($id) { return true; }
function pg_order_cancel_unlock($id) { }
function pg_order_payment_shown_text() { return "It waits for another payment."; }
function pg_order_payment_question($order) { return "Has it arrived?"; }
function pg_order_paid_mail_notice($order, $part) { return "email"; }
function pg_order_mail_address($id) { return ""; }
function pg_order_record_payment($id, $user, $part) { $GLOBALS["did"][] = "paid " . $part . " by " . $user; pay(($part === "payment") ? "paid_at = 5" : "gift_card_short = 0"); return true; }
function pg_order_cancel_refund_owed($order) { return array("payment" => $order["total"], "gift_card" => 0, "total" => $order["total"]); }
function pg_refund_attempt_open($id) { return null; }
function pg_refund_elsewhere($id, $amount) { return array("amount" => 0); }
function pg_refund_elsewhere_asks($found, $confirmed) { return false; }
function pg_credit_refund_card_base($amount) { return $amount + 500; }
function pg_credit_refund_bonus() { return 10; }
function pg_credit_refund_cancel_owed($order, $owed) { return $owed + array("sent" => 0); }
function pg_order_card_rate_for($id) { return 1.0; }
function pg_order_money_step($id) { return 1; }
function pg_credit_refund_possible($user) { return true; }
function pg_order_rights_user_id($order) { return 5; }
function pg_credit_refund_card_id($text) { return (int) substr($text, 13); }
function pg_order_refund_shown_refusal($order, $owed, $shown) { return ($owed === $shown) ? "" : "It owes " . $owed . " now."; }
function pg_credit_refund_cancelled_order($id, $user, $shown) { $GLOBALS["did"][] = "credit " . $shown . " by " . $user; pay("refund_status = \'refunded\', refund_reference = \'store_credit:3\'"); return array("ok" => true, "error" => "", "amount" => $shown, "credit" => $shown + 500, "mailed" => true); }
function pg_return_money_text($amount) { return "$" . ($amount / 100); }
function ws_order_money_out($order, $amount) { return "$" . ($amount / 100); }
function ws_money_out($amount) { return "$" . ($amount / 100); }
function ws_change_log($text) { log_activity($text); }
$here = array("type" => "order", "id" => 7, "fields" => array("title" => "Here"));
$paid = array("type" => "order", "action" => "paid", "id" => 7);
$credit = array("type" => "order", "action" => "credit", "id" => 7);
$cancel = array("type" => "order", "id" => 7, "fields" => array("status" => "cancelled"));
' . $scene);
}

function test_workspace_change_order_money_press_records_once()
{
	$ran = workspace_change_order_money_test_scene('$ids = propose(array($here, $paid)); $card = db_value("SELECT fields FROM ws_ai_changes WHERE action = \'paid\'");
return array($ids, press(1, "step", 1), press(1, "step", 2), press(1, "step", 2), array_column(json_decode($card, true), "to", "name"), propose(array(array("fields" => array("title" => "There")) + $here, $paid)));');

	if ($ran === null) {
		return;
	}

	pg_assert_true(is_array($ran['out'][0]), json_encode($ran['out'][0]));
	pg_assert_same('ok', $ran['out'][2][0], json_encode($ran));
	pg_assert_same(1, count(array_keys($ran['did'], 'paid payment by 1', true)), 'recorded once however often it is pressed');
	pg_assert_same(array('amount' => 5000, 'part' => 'payment'), $ran['out'][4], 'the site puts the amount on the card');
	pg_assert_contains('marked as paid', implode("\n", $ran['told']));
	pg_assert_false(strpos(implode("\n", $ran['told']), '$50') !== false, 'the channel reads no amount');
	pg_assert_contains('marked as paid already', json_encode($ran['out'][5]), 'nor proposed again');
}

function test_workspace_change_order_money_changed_amount_stops_the_chain()
{
	$ran = workspace_change_order_money_test_scene('propose(array($here, $paid)); press(1, "step", 1); pay("total = 4000"); $a = press(1, "step", 2); return array($a, press(1, "again", 2), propose(array(array("fields" => array("title" => "There")) + $here, $paid + array("fields" => array("amount" => 5000)))));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('waits for $40 now', $ran['out'][0][0], 'the new amount is named');
	pg_assert_contains('waits for $40 now', $ran['out'][1][0], 'and pressing again does not take it');
	pg_assert_contains('waits for $40 now', json_encode($ran['out'][2]), 'an amount that is given only has to agree');
	pg_assert_same(array(), array_values(preg_grep('/^paid /', $ran['did'])));
}

// The money is found recorded after a request that died, and is not written
// again; where it is not there, nothing is tried a second time.
function test_workspace_change_order_money_after_a_break_pays_once()
{
	foreach (array('pay("paid_at = 5");' => 'ok', '' => 'stopped in the middle') as $before => $says) {
		$ran = workspace_change_order_money_test_scene('propose(array($here, $paid)); press(1, "step", 1); $GLOBALS["die_in"] = "order.paid"; try { press(1, "step", 2); } catch (Exception $gone) { } $GLOBALS["die_in"] = ""; db("UPDATE ws_ai_changes SET status = \'failed\' WHERE status = \'applying\'"); ' . $before . '
return array(steps(), press(1, "again", 2), press(1, "step", 2));');

		if ($ran === null) {
			return;
		}

		pg_assert_contains($says, $ran['out'][1][0] . ' ' . $ran['out'][2][0], json_encode($ran));
		pg_assert_same(array(), array_values(preg_grep('/^paid /', $ran['did'])));
	}
}

function test_workspace_change_order_money_credit_follows_the_cancellation()
{
	$ran = workspace_change_order_money_test_scene('$alone = propose(array($here, $credit)); $ids = propose(array($cancel, $credit)); $a = press(1, "step", 1); pay("refund_status = \'manual_required\'");
return array($alone, $ids, $a, press(1, "step", 2), press(1, "step", 2), ws_change_chain_money((array) db_item("SELECT * FROM ws_ai_changes WHERE action = \'credit\'")));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('Only the refund of a cancelled order', json_encode($ran['out'][0]));
	pg_assert_true(is_array($ran['out'][1]), json_encode($ran['out'][1]));
	pg_assert_same('ok', $ran['out'][3][0], json_encode($ran));
	pg_assert_same(1, count(array_keys($ran['did'], 'credit 5000 by 1', true)));
	pg_assert_same('5000', $ran['out'][5]['amount'], 'the confirm names it');
}

function test_workspace_change_order_money_right_taken_and_no_other_door()
{
	$ran = workspace_change_order_money_test_scene('$checked = ws_changes_input(array($paid), 1, 3); $ids = ws_changes_store(array("id" => 1, "channel_id" => 3, "requested_by" => 1), 9, $checked["rows"]); $out = array();
foreach (array(true, "assist", "leave", "agent") as $by) { $out[] = ws_change_apply($me + $GLOBALS["holds"], $ids[0], $by)["error"]; }
$GLOBALS["holds"]["ecommerce"] = false; return array($out, ws_change_apply($me + $GLOBALS["holds"], $ids[0], "")["error"], ws_order_documents_warning($me + $GLOBALS["holds"], "paid", 7, array()));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array_fill(0, 4, 'Only a person applies this change, with the button on its card.'), $ran['out'][0]);
	pg_assert_same('You do not have access to orders.', $ran['out'][1]);
	pg_assert_same('', $ran['out'][2], 'nor is anything said of the money');
	pg_assert_same(array(), $ran['did']);
}

function test_workspace_change_order_money_card_says_what_happens()
{
	$ran = workspace_change_order_money_test_scene('$a = ws_order_documents_warning($me + $GLOBALS["holds"], "paid", 7, array()); alter(7, "status", "cancelled"); pay("refund_status = \'manual_required\'"); $b = ws_order_documents_warning($me + $GLOBALS["holds"], "credit", 7, array());
$row = array("record_type" => "order", "action" => "credit", "record_id" => 7, "fields" => "[]"); pay("refund_status = \'\'"); return array($a, $b, ws_order_documents_warning($me + $GLOBALS["holds"], "credit", 7, array()));');

	if ($ran === null) {
		return;
	}

	pg_assert_contains('Has it arrived?', $ran['out'][0]);
	pg_assert_contains('The buyer is told by e-mail.', $ran['out'][0]);
	pg_assert_contains('moves no money', $ran['out'][0]);
	pg_assert_contains('in place of the money', $ran['out'][1]);
	pg_assert_false(strpos($ran['out'][1], 'by e-mail') !== false, 'no address, no mail');
	pg_assert_same('', $ran['out'][2], 'nothing is said where nothing would be given');
}

// Two people, each with a card of their own, at the same moment.
function workspace_change_order_money_test_two($action, $order, $values)
{
	if (!function_exists('proc_open') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$folder = sys_get_temp_dir() . '/pgmoney' . getmypid() . $action;
	mkdir($folder);
	$pdo = new PDO('sqlite:' . $folder . '/shop.db');
	$pdo->exec("CREATE TABLE orders (id INT, order_number TEXT DEFAULT '1007', status TEXT, type TEXT DEFAULT 'local', payment_method TEXT DEFAULT 'Offline Payment', transaction_id TEXT DEFAULT '', order_date INT DEFAULT 1, total INT DEFAULT 5000,
		paid_at INT DEFAULT 0, gift_card_short INT DEFAULT 0, refund_status TEXT DEFAULT '', refund_reference TEXT DEFAULT '', refunded_at INT DEFAULT 0, refunded_amount INT DEFAULT 0, touched INT DEFAULT 0)");
	$pdo->exec('CREATE TABLE log (text TEXT)');
	$pdo->exec('CREATE TABLE order_items (id INT, order_id INT)');
	$pdo->exec('CREATE TABLE cards (id INTEGER PRIMARY KEY, amount INT)');
	$pdo->exec('CREATE TABLE order_refunds (order_id INT, amount_cents INT, refund_type TEXT, transaction_id TEXT, notes TEXT, created_at TEXT)');
	$pdo->exec('INSERT INTO orders (id, ' . implode(', ', array_keys($order)) . ") VALUES (7, '" . implode("', '", $order) . "')");
	$running = array();
	$out = array('answers' => array());

	foreach (array(1, 2) as $person) {
		$pipes = array();
		$process = proc_open(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/order_money_press_run.php', $folder, $action, json_encode($values), $person))), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		$running[] = array($process, $pipes);
	}

	foreach ($running as $one) {
		$said = stream_get_contents($one[1][1]) . stream_get_contents($one[1][2]);
		proc_close($one[0]);
		$answer = json_decode($said, true);
		pg_assert_true(is_array($answer), $said);
		$out['answers'][] = $answer;
	}

	$out['log'] = $pdo->query('SELECT text FROM log')->fetchAll(PDO::FETCH_COLUMN);
	$out['cards'] = array_map('intval', $pdo->query('SELECT amount FROM cards')->fetchAll(PDO::FETCH_COLUMN));
	$out['order'] = $pdo->query('SELECT * FROM orders')->fetch(PDO::FETCH_ASSOC);
	$pdo = null;
	array_map('unlink', glob($folder . '/*'));
	rmdir($folder);

	return $out;
}

function test_workspace_change_order_money_two_people_record_one_payment()
{
	$ran = workspace_change_order_money_test_two('paid', array('status' => 'complete'), array('amount' => 5000, 'part' => 'payment'));

	if ($ran === null) {
		return;
	}

	$ok = array_column($ran['answers'], 'ok');
	sort($ok);
	pg_assert_same(array(false, true), $ok, json_encode($ran));
	pg_assert_same(1, count(array_keys($ran['log'], 'paid', true)));
	pg_assert_same(1, count(array_keys($ran['log'], 'mail', true)));
	pg_assert_contains('marked as paid already', implode(' ', array_column($ran['answers'], 'error')));
}

// The gift cards' part and the transfer are two payments of one amount: the
// second press on the first is not taken for the other.
function test_workspace_change_order_money_two_people_never_record_the_other_part()
{
	$ran = workspace_change_order_money_test_two('paid', array('status' => 'complete', 'gift_card_short' => 5000), array('amount' => 5000, 'part' => 'gift_card_short'));

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, count(array_filter(array_column($ran['answers'], 'ok'))), json_encode($ran));
	pg_assert_same(array(0, 0), array((int) $ran['order']['gift_card_short'], (int) $ran['order']['paid_at']), 'the transfer still waits');
}

function test_workspace_change_order_money_two_people_give_one_credit()
{
	$ran = workspace_change_order_money_test_two('credit', array('status' => 'cancelled', 'refund_status' => 'manual_required', 'paid_at' => 5), array('amount' => 5000, 'credit' => 5000));

	if ($ran === null) {
		return;
	}

	pg_assert_same(1, count(array_filter(array_column($ran['answers'], 'ok'))), json_encode($ran));
	pg_assert_same(array(5000), $ran['cards'], 'one card');
	pg_assert_same(5000, (int) $ran['order']['refunded_amount']);
}
