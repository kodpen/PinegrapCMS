<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one card of a chain of proposed changes: the server's data
 * (includes/workspace/change_chain_cards.php) over the real engine, and the
 * drawing and its press (assets/js/pg_assistant_chain.js) on a stand-in page.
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
require_once(__DIR__ . '/helpers/chain_card.php');

/** The entries ws_changes_map() would make of the steps, over the real chain. */
function assistant_chain_card_test_scene($scene)
{
	return pg_test_change_chain(<<<'SCENE'
$GLOBALS['reader'] = array('id' => 1, 'role' => 0);
$GLOBALS['hide'] = '';
// An issued invoice that can be cancelled once its order is.
define('ERP_ENABLED', true);
$GLOBALS['holds'] = array('ecommerce' => true, 'erp' => true);
$GLOBALS['invoice'] = array('id' => 90, 'status' => 'issued', 'full_number' => 'INV-90', 'grand_total' => 4000, 'currency' => 'TRY', 'issue_date' => '2026-12-01');
// The orders as the shop holds them, over the helper's records.
db("DROP VIEW IF EXISTS orders");
db("CREATE VIEW orders AS SELECT id, status, 'local' AS type, 4 AS contact_id, 'buyer@example.com' AS billing_email_address, 4000 AS total, 1000 AS refunded_amount, 'manual_required' AS refund_status, '' AS charged_currency FROM records WHERE kind = 'order'");
function pg_order_cancellation_mail_on() { return true; }
function pg_order_mail_address($id) { return "a@example.test"; }
function pg_order_cancellation_mails_customer($order) { return $order['billing_email_address'] !== ''; }
function pg_order_charged_ready() { return true; }
// The payment service gave nothing back.
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
function pg_refund_attempt_open($id) { return null; }
function pg_order_refund_waits($status) { return $status === 'manual_required'; }
function pg_order_cancel_refund_owed($order) { return array('payment' => $order['total'] - $order['refunded_amount'], 'gift_card' => 0); }
function pg_order_cancel_row($id) { return db_item("SELECT * FROM orders WHERE id = " . (int) $id); }
function pg_order_cancel_settle($order, $unread, $refund, $elsewhere) { return array('action' => 'manual', 'asks' => false, 'attempt' => null); }
function pg_credit_refund_cancel_owed($order, $owed) { return $owed + array('sent' => 0); }
function pg_order_cancel_effects($facts) { return array(array('key' => 'payment', 'text' => 'Give it back by hand.')); }
function pg_payment_provider_name($order) { return ''; }
function pg_order_refund_way(array $order) { return empty($order['booking_deposit']) ? (string) ($order['payment_method'] ?? '') : ''; }
function pg_order_refund_instruction($method, $provider) { return 'NOT refunded.'; }
function pg_order_refund_refusal_text($provider, $refusal) { return ''; }
function ws_order_money_out($order, $amount) { return 'TRY ' . $amount; }
function erp_order_flow_state($id) {
	$status = db_value("SELECT status FROM records WHERE id = " . (int) $id);
	return array('order' => array('id' => $id, 'status' => $status), 'invoice' => $GLOBALS['invoice'], 'waybill' => null, 'provider' => '', 'steps' => ($status === 'cancelled') ? array('reverse' => array('state' => 'ready', 'action' => 'invoice_cancel')) : array());
}
function erp_order_flow_run($id, $action, $user) {
	$GLOBALS['did'][] = $action . ' ' . $id;
	$GLOBALS['invoice']['status'] = 'cancelled';
	return array('success' => true, 'error' => '', 'messages' => array(), 'made' => array('type' => 'invoice', 'id' => 90));
}
function erp_order_flow_invoice_row($order) { return $GLOBALS['invoice']; }
function erp_invoice_returns($id) { return array(); }
function erp_invoice_order_share($invoice, $order_id) { return null; }
function erp_invoice_returned_total($id) { return 0; }
function erp_invoice_shares_order($invoice, $order_id) { return false; }
function erp_order_flow_returned_in_full($total, $returned, $count) { return false; }
function erp_edoc_invoice_cancellable($row) { return array('ok' => true, 'reason' => ''); }
function erp_lock_refusal($day) { return ''; }
function erp_invoice_receipt_count($id) { return 0; }
function erp_order_flow_cancel_refusal($receipts, $cash) { return ''; }
function ws_change_log($text) { log_activity($text); }
take('change_order_money_left');
$cancel = array(array('type' => 'order', 'id' => 7, 'fields' => array('status' => 'cancelled')), array('type' => 'order', 'action' => 'unbill', 'id' => 7));
$GLOBALS['cards'] = function ($ids) {
	$out = array();
	$rows = db_items("SELECT * FROM ws_ai_changes WHERE message_id IN (" . implode(',', array_map('intval', $ids)) . ") ORDER BY id");
	foreach ($rows as $row) {
		$hidden = ($GLOBALS['hide'] === $row['record_type']);
		$mine = ((int) $row['requested_by'] === $GLOBALS['reader']['id']);
		$labels = ws_order_document_is($row['record_type'], $row['action']) ? ws_order_document_labels() : array('create' => 'New record');
		$out[(int) $row['message_id']][] = array('id' => (int) $row['id'], 'type' => $row['record_type'], 'type_label' => ws_change_types()[$row['record_type']]['label'], 'action' => $row['action'],
			'action_label' => $labels[$row['action']] ?? '', 'record_html' => $hidden ? 'Order' : 'A secret name', 'record_label' => '', 'hidden' => $hidden, 'count' => 1,
			'fields' => $hidden ? array() : json_decode($row['fields'], true), 'reason' => '', 'warning' => '', 'status' => $row['status'], 'error' => $row['error'], 'asker' => 'Ada', 'proposer' => '', 'can_apply' => $mine && ($row['status'] === 'pending'),
			'can_dismiss' => $mine, 'can_undo' => $mine && ($row['status'] === 'applied'), 'no_right' => false);
	}
	return ws_change_chain_entries($rows, ws_order_money_told($rows, $out));
};
$talk = function () { return ws_change_chain_cards($GLOBALS['reader'], $GLOBALS['cards'](array(9))[9], function ($change) { return array('id' => $change['id']); }); };
SCENE
	. "\n" . $scene);
}

// "Cancel the order and its invoice" came as two lines with no button: it is
// one card the person can apply and dismiss.
function test_assistant_chain_card_stands_for_its_steps()
{
	$ran = assistant_chain_card_test_scene('
propose($cancel);
$before = $talk();
$press = press(1, "step", 1);
$half = $talk();
press(1, "step", 2);
return array($before, $press, $half, $talk());');

	if ($ran === null) {
		return;
	}

	list($before, $press, $half, $after) = $ran['out'];
	pg_assert_same(1, count($before), 'one card, not a line a step');
	$card = $before[0];
	pg_assert_same(array('chain:1', 'chain', 'pending', '2 steps, applied in order'), array($card['id'], $card['ask'], $card['status'], $card['does']));
	pg_assert_same(array(true, true, ''), array($card['chain']['can_apply'], $card['chain']['can_leave'], $card['why']));
	pg_assert_same(array('Cancel the order', 'Cancel the invoice'), array_column($card['chain']['steps'], 'title'), 'in the words of the screen');
	pg_assert_same(array('Cannot be undone', 'E-mails the customer'), array_column($card['chain']['steps'][0]['marks'], 'text'), 'a cancellation refunds, so nothing brings it back');
	pg_assert_same(array(array('position' => 1, 'amount' => 'TRY 3000', 'where' => 'Give it back by hand.', 'with' => 0, 'instead' => 0)), $card['chain']['money'], 'what is left of the payment is asked for first');
	pg_assert_same(array('ok', 'waiting', 1), $press);
	pg_assert_same(array('pending', 'done', 'waiting'), array_merge(array($half[0]['status']), array_column($half[0]['chain']['steps'], 'state')));
	pg_assert_same(array('applied', 'Applied · 2 steps · TRY 3000 to give back by hand · now'), array($after[0]['status'], $after[0]['line']));
	pg_assert_same('To give back by hand: TRY 3000. NOT refunded.', $half[0]['chain']['steps'][0]['found']['lines'][0], 'on its step while the next one waits');
	pg_assert_contains('To give back by hand: TRY 3000. NOT refunded.', $ran['told'][0], 'and in the line under the answer');
}

// A person presses each step, and what a person made goes back by no Undo: the
// card says nothing of deleting a new note for good.
function test_assistant_chain_card_says_nothing_of_deleting_what_it_made()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');

	foreach (array('task', 'note', 'calendar_event') as $type) {
		$row = array('record_type' => $type, 'action' => 'create', 'record_id' => 7, 'fields' => '[]', 'status' => 'applied', 'decided_at' => 1000);
		pg_assert_same(array(false, true), array(ws_agent_undo_open($row + array('applied_by_kind' => 'user'), 1000), ws_agent_undo_open($row + array('applied_by_kind' => 'assist'), 1000)), $type);
	}

	$ran = assistant_chain_card_test_scene('
propose($cancel);
press(1, "step", 1); press(1, "step", 2);
return $talk()[0]["chain"]["steps"][1];');

	if ($ran !== null) {
		pg_assert_same(array(true, false), array($ran['out']['can_undo'], array_key_exists('undo_asks', $ran['out'])));
	}

	pg_assert_same(false, strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_chain.js'), 'undo_asks'));
}

function test_assistant_chain_card_dismissed_whole()
{
	$ran = assistant_chain_card_test_scene('
propose($cancel);
press(1, "leave", 1);
return $talk()[0];');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('dismissed', 'Dismissed · now', false), array($ran['out']['status'], $ran['out']['line'], $ran['out']['chain']['can_leave']));
	pg_assert_same(array(), $ran['did'], 'nothing was written');
}

// Another member reads the card; one without the record's right reads the
// word of its kind, and that a step is for good.
function test_assistant_chain_card_for_other_readers()
{
	$ran = assistant_chain_card_test_scene('
propose(array(array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7)), array("type" => "order", "id" => 7, "fields" => array("title" => "B"))));
$GLOBALS["reader"] = array("id" => 2, "role" => 3);
$other = $talk()[0];
$GLOBALS["hide"] = "visit";
return array($other, $talk()[0]);');

	if ($ran === null) {
		return;
	}

	list($other, $hidden) = $ran['out'];
	pg_assert_same(array(false, false, false), array($other['chain']['can_apply'], $other['chain']['can_try'], $other['chain']['can_leave']));
	pg_assert_same('Only Ada can apply these steps.', $other['why']);
	$step = $hidden['chain']['steps'][0];
	pg_assert_same(array('Visit', array(), array(), array()), array($step['title'], $step['fields'], $step['choices'], array_column($step['marks'], 'key')));
	pg_assert_same('1. Visit', $hidden['rows'][0]['to'], 'nor in the list of the conversation');
}

// Left out at the press: any waiting step, unless a later one waits on it.
function test_assistant_chain_card_leaves_a_later_step_out()
{
	$ran = assistant_chain_card_test_scene('
propose(array(array("type" => "visit", "action" => "create", "ref" => "v", "fields" => array("title" => "V", "order" => 7)), array("type" => "order", "id" => 7, "fields" => array("title" => "B")), array("type" => "note", "action" => "create", "fields" => array("title" => "N", "visit" => "step:1"))));
return array(press(1, "skip", 1)[0], press(1, "skip", 3), press(1, "skip", 3)[0], press(1, "skip", 1), press(1, "step", 2), $talk()[0]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same('Step 3 needs this one, so it cannot be left out alone.', $ran['out'][0]);
	pg_assert_same('ok', $ran['out'][1][0]);
	pg_assert_contains('moved on', $ran['out'][2], 'not twice');
	pg_assert_same(array('ok', 'ok'), array($ran['out'][3][0], $ran['out'][4][0]));
	pg_assert_same(array('left', 'done', 'left'), array_column($ran['out'][5]['chain']['steps'], 'state'));
	pg_assert_same('1 of 3 applied · now', $ran['out'][5]['line']);
}

/** Runs $script over the card's script on a stand-in page; null without Node. */
function assistant_chain_card_test_page($cards, $script)
{
	$lines = array();
	$status = 1;

	if (!function_exists('exec')) {
		return null;
	}

	@exec('node --version 2>&1', $lines, $status);
	$file = ($status === 0) ? @tempnam(sys_get_temp_dir(), 'pgchain') : false;

	if ($file === false) {
		return null;
	}

	$source = '';

	foreach (array('pg_assistant_ask', 'pg_assistant_chain') as $name) {
		$source .= file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $name . '.js') . "\n";
	}

	file_put_contents($file, <<<'JS'
function Node(tag) { this.tagName = tag; this.className = ""; this.children = []; this.on = {}; this.attrs = {}; this.isConnected = true; this.text = ""; }
Node.prototype = {
	setAttribute: function (name, value) { this.attrs[name] = value; },
	removeAttribute: function (name) { delete this.attrs[name]; },
	addEventListener: function (name, run) { this.on[name] = run; },
	reportValidity: function () { asked.push("missing"); },
	checkValidity: function () { return (this.type === "checkbox") ? !!this.checked : /^\S+@\S+$/.test(this.value || ""); },
	appendChild: function (node) { this.children.push(node); return node; },
	all: function () { return this.children.reduce(function (list, child) { return list.concat([child], child.all()); }, []); }
};
Object.defineProperty(Node.prototype, "textContent", {
	get: function () { return this.text + this.children.map(function (one) { return one.textContent; }).join(""); },
	set: function (text) { this.text = text; this.children = []; }
});
Object.defineProperty(Node.prototype, "innerHTML", {set: function (html) { this.text = html.replace(/<[^>]*>/g, ""); }});
var document = {activeElement: null, createElement: function (tag) { return new Node(tag); }, createTextNode: function (text) { var node = new Node(""); node.text = text; return node; }};
var sent = [], asked = [], answers = [], done = 0, yes = true;
var window = {
	pgConfirm: function (options) { asked.push(options); return Promise.resolve(yes); },
	fetch: function (url, options) {
		var request = JSON.parse(options.body);
		sent.push([request["do"] || request.action, request.position || request.change_id, (request.choices || []).join(",")]);
		return Promise.resolve({json: function () { return answers.shift()(request); }});
	}
};
JS
	. "\n" . $source . 'var cards = ' . json_encode($cards) . ";\n" . <<<'JS'
var buttons = function (node) { return node.all().filter(function (one) { return one.tagName === "button" && one.className.indexOf("arrow") < 0; }); };
var ticks = function (node) { return node.all().filter(function (one) { return one.tagName === "input" && one.attrs["aria-label"]; }); };
var words = function (node) { return buttons(node).map(function (one) { return one.textContent + (one.disabled ? " (off)" : ""); }); };
var states = function (node) { return node.all().filter(function (one) { return one.className.indexOf("chain-state") >= 0; }).map(function (one) { return one.textContent.trim(); }); };
var set = function (box, on) { box.checked = on; box.on.change({}); };
var press = function (node, text) { buttons(node).filter(function (one) { return one.textContent === text; })[0].on.click({}); };
var settle = function () { return new Promise(function (resolve) { setTimeout(resolve, 5); }); };
var given = {done: function () { done += 1; }};
var said = function (card) { return function () { return {status: "success", data: {chain: card.chain, card: {status: card.status, line: card.line}, warnings: []}}; }; };
var refused = function (card, message) { return function () { return {status: "error", message: message, chain: card.chain, card: {status: card.status, line: card.line}}; }; };
var out = {};
(async function () {
JS
	. "\n" . $script . "\nconsole.log(JSON.stringify(out));\n}()).catch(function (error) { console.log(error.stack); process.exit(1); });\n");
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	@unlink($file);
	pg_assert_same(0, $status, implode("\n", array_slice($lines, 0, 8)));

	return json_decode((string) end($lines), true);
}

// The count follows the ticks; one that others wait on stays ticked.
function test_assistant_chain_card_ticks()
{
	$out = assistant_chain_card_test_page(array(pg_test_chain_card(array(), 'waiting', array(3 => array('after' => array(1), 'after_text' => 'after step 1')))), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
var tell = function () { return [words(node), ticks(node).map(function (one) { return !!one.disabled; })]; };
out.first = tell();
out.text = node.textContent;
set(ticks(node)[1], false);
out.one = tell();
set(ticks(node)[2], false);
out.two = tell();
set(ticks(node)[0], false);
out.none = tell();
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('Apply 3 steps', 'Dismiss'), array(true, false, false)), $out['first']);
	pg_assert_contains('Order 1702 · Grace · 40.00', $out['text']);
	pg_assert_contains('Status: Complete → Cancelled', $out['text']);
	pg_assert_contains('after step 1', $out['text']);
	pg_assert_same(array(array('Apply 2 steps', 'Dismiss'), array(true, false, false)), $out['one']);
	pg_assert_same(array(array('Apply 1 step', 'Dismiss'), array(false, false, false)), $out['two']);
	pg_assert_same(array('Apply 0 steps (off)', 'Dismiss'), $out['none'][0]);
}

// Left out first, then in order; a step that fails stops it and is gone on
// from; each answer turns its line.
function test_assistant_chain_card_runs_and_goes_on()
{
	$failed = array('state' => 'stopped', 'applied' => 1, 'next' => 2, 'can_apply' => false, 'can_try' => true);
	$third = array('state' => 'left');
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(array(), 'waiting', array(1 => array('choices' => array(array('key' => 'tell', 'form' => 'switch', 'label' => 'Tell them', 'off' => 'o', 'on' => 'n'))), 3 => array())),
		pg_test_chain_card(array(), 'waiting', array(3 => $third)),
		pg_test_chain_card(array('applied' => 1, 'next' => 2), 'waiting', array(1 => array('state' => 'done'), 3 => $third)),
		pg_test_chain_card($failed, 'waiting', array(1 => array('state' => 'done'), 2 => array('state' => 'failed', 'error' => 'No stock.'), 3 => $third)),
		pg_test_chain_card(array('state' => 'done', 'applied' => 2, 'next' => 0, 'can_apply' => false, 'can_leave' => false, 'decided' => '15:24'), 'done', array(1 => array('made_html' => 'INV-9', 'can_undo' => true), 3 => $third)),
	), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
set(ticks(node)[2], false);
set(node.all().filter(function (one) { return one.className === "pg-switch"; })[0], true);
var redrawn = null;
answers = [said(cards[1]), function (request) {
	out.running = [words(node), states(node), node.attrs["aria-busy"]];
	// Drawn anew by the talk from data read before the press.
	redrawn = window.pgAssistantChain.card(JSON.parse(JSON.stringify(cards[2])), {});
	out.redrawn = [words(redrawn), states(redrawn)];
	return said(cards[2])(request);
}, refused(cards[3], "No stock.")];
press(node, "Apply 2 steps");
press(node, "Apply 2 steps");
await settle();
out.sent = sent.slice();
out.done = done;
out.stopped = [words(node), states(node), node.textContent.split("No stock.").length - 1, words(redrawn), cards[0].status];
answers = [said(cards[4])];
press(redrawn, "Try again from here");
await settle();
out.again = sent.slice(3);
out.over = [words(node), node.textContent, cards[0].line];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('skip', 3, ''), array('step', 1, 'tell'), array('step', 2, '')), $out['sent'], 'one request a step, and one press at a time');
	pg_assert_same(array(array('Apply 2 steps (off)', 'Dismiss (off)'), array('Being applied…', 'Waiting', 'Not done'), 'true'), $out['running']);
	pg_assert_same($out['running'][1], $out['redrawn'][1], 'a card drawn anew goes on where it was');
	pg_assert_same(1, $out['done']);
	pg_assert_same(array(array('Try again from here', 'Leave the rest'), array('Done', 'Failed', 'Not done'), 1, array('Try again from here', 'Leave the rest'), 'failed'), $out['stopped']);
	pg_assert_same(array(array('again', 2, '')), $out['again']);
	pg_assert_same(array('Undo'), $out['over'][0]);
	pg_assert_contains('INV-9', $out['over'][1]);
	pg_assert_same('2 of 3 applied · 15:24', $out['over'][2]);
}

// Money is named, with where it goes, before anything is sent; a tick the
// kind asks for holds the press.
function test_assistant_chain_card_asks_before_money_moves()
{
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(array('money' => array(array('position' => 2, 'amount' => '40.00', 'where' => 'to the card'))), 'waiting', array(1 => array('choices' => array(array('key' => 'sure', 'form' => 'tick', 'label' => 'I counted it', 'off' => 'o', 'on' => 'n'))))),
	), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
press(node, "Apply 2 steps");
await settle();
out.held = [asked.slice(), sent.length];
set(node.all().filter(function (one) { return one.required; })[0], true);
yes = false;
press(node, "Apply 2 steps");
await settle();
out.asked = asked.slice(1);
out.sent = sent.length;
answers = [said(cards[0]), function () { return null; }];
set(ticks(node)[1], false);
press(node, "Apply 1 step");
await settle();
out.without = [asked.length, sent];
out.error = node.textContent;
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('missing'), 0), $out['held']);
	pg_assert_same(1, count($out['asked']));
	pg_assert_same(array('danger', 'a', '2. 40.00 – to the card', 'Apply 2 steps'), array($out['asked'][0]['variant'], $out['asked'][0]['look'], $out['asked'][0]['message'], $out['asked'][0]['confirmText']));
	pg_assert_same(0, $out['sent'], 'a no sends nothing');
	pg_assert_same(array(2, array(array('skip', 2, ''), array('step', 1, 'sure'))), $out['without'], 'a step left out moves no money');
	pg_assert_contains('Something went wrong. Please try again.', $out['error']);
}

// Two steps about the same money name it once, and leaving one of them out
// brings the other's own line back.
function test_assistant_chain_card_names_the_same_money_once()
{
	$line = function ($position, $amount, $where, $with = 0, $instead = 0) {
		return array('position' => $position, 'amount' => $amount, 'where' => $where, 'with' => $with, 'instead' => $instead);
	};
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(array('money' => array($line(1, '50.00', 'to the card'), $line(2, '71.00', 'by hand', 1), $line(2, '121.00', 'by hand', 0, 1), $line(2, '', 'A sentence alone.')))),
	), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
yes = false;
press(node, "Apply 2 steps");
await settle();
set(ticks(node)[0], false);
press(node, "Apply 1 step");
await settle();
out.asked = asked.map(function (one) { return one.message; });
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1. 50.00 – to the card 2. 71.00 – by hand 2. A sentence alone.', '2. 121.00 – by hand 2. A sentence alone.'), $out['asked']);
}

function test_assistant_chain_card_dismiss_and_the_other_member()
{
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(),
		pg_test_chain_card(array('state' => 'done', 'next' => 0, 'can_apply' => false, 'can_leave' => false, 'decided' => '15:24'), 'left'),
		pg_test_chain_card(array('id' => 12, 'can_apply' => false, 'can_leave' => false)),
	), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
answers = [said(cards[1])];
press(node, "Dismiss");
await settle();
out.gone = [sent, words(node), node.className, cards[0].line];
var other = window.pgAssistantChain.card(cards[2], {});
out.other = [words(other), ticks(other).length, other.textContent];
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('leave', 1, '')), $out['gone'][0]);
	pg_assert_same(array(array(), 'pg-assistant-card is-decided', 'Dismissed · 15:24'), array_slice($out['gone'], 1));
	pg_assert_same(array(array(), 0), array_slice($out['other'], 0, 2), 'to read, not to press');
	pg_assert_contains('Only Ada can apply these steps.', $out['other'][2]);
}

// Every window draws it with the one script, and the plain step lines are gone.
function test_assistant_chain_card_one_drawing_everywhere()
{
	$workspace = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$cards = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_cards.js');

	pg_assert_contains('window.pgAssistantChain.card(change.chain.card', $workspace);
	pg_assert_contains('window.pgAssistantChain.card(one', $cards);
	pg_assert_contains('ws_talk_changes_cards(', pg_test_function_source('ws_talk_extras'));
	pg_assert_contains('ws_talk_changes_cards(', pg_test_function_source('ws_talk_answer_cards'));
	pg_assert_contains('ws_changes_map_chains(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php'));
	pg_assert_contains('ws_changes_map_chains(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php'));
}

// Money a cancelled order still owes is read on its step while later steps
// wait, and once: not a second time under the steps after the press.
function test_assistant_chain_card_says_the_money_left_once()
{
	$left = array('state' => 'done', 'found' => array('line' => 'L', 'lines' => array('Give 81 back.'), 'owed' => true, 'fix' => false));
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(),
		pg_test_chain_card(array('state' => 'stopped', 'applied' => 1, 'next' => 2, 'can_apply' => false, 'can_try' => true), 'failed', array(1 => $left)),
		pg_test_chain_card(array('state' => 'done', 'applied' => 2, 'next' => 0, 'can_apply' => false, 'can_leave' => false), 'done', array(1 => $left)),
	), <<<'JS'
given.found = function (found) { var node = new Node("ul"); node.appendChild(document.createTextNode(found.lines.join(" "))); return node; };
var node = window.pgAssistantChain.card(cards[0], given);
var times = function (text) { return node.textContent.split(text).length - 1; };
answers = [function (request) {
	var answer = refused(cards[1], "No.")(request);
	answer.warnings = ["Give 81 back.", "Units are back."];
	return answer;
}];
press(node, "Apply 2 steps");
await settle();
out.stopped = [times("Give 81 back."), times("Units are back.")];
// Opened again later, with nothing of the press left.
out.later = window.pgAssistantChain.card(Object.assign(JSON.parse(JSON.stringify(cards[1])), {id: "chain:12", chain: Object.assign({}, cards[1].chain, {id: 12})}), given).textContent.split("Give 81 back.").length - 1;
answers = [said(cards[2])];
press(node, "Try again from here");
await settle();
out.over = times("Give 81 back.");
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 1), $out['stopped']);
	pg_assert_same(1, $out['later']);
	pg_assert_same(1, $out['over']);
}

// What applying a step said stands under it, once, also on a page opened
// later, and gives way to what undoing it did.
function test_assistant_chain_card_keeps_what_its_steps_said()
{
	$first = array('state' => 'done', 'can_undo' => true, 'chosen' => array('The customer was told.'), 'beside' => array(array('text' => '5 units went to order 1042.'), array('text' => 'Bookings.', 'label' => 'Open', 'url' => '/b')));
	$over = array('state' => 'done', 'applied' => 2, 'next' => 0, 'can_apply' => false, 'can_leave' => false);
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(),
		pg_test_chain_card(array('state' => 'stopped', 'applied' => 1, 'next' => 2, 'can_apply' => false, 'can_try' => true), 'failed', array(1 => $first)),
		pg_test_chain_card($over, 'done', array(1 => $first)),
		pg_test_chain_card($over, 'done', array(1 => array('state' => 'undone', 'beside' => array(array('text' => 'The order stays cancelled.'))))),
	), <<<'JS'
var count = function (node) { return ["The customer was told.", "5 units went to order 1042.", "Bookings. Open", "Of the whole.", "The order stays cancelled."].map(function (text) { return node.textContent.split(text).length - 1; }); };
var node = window.pgAssistantChain.card(cards[0], given);
out.waiting = count(node);
answers = [function (request) {
	var answer = refused(cards[1], "No.")(request);
	answer.warnings = ["The customer was told.", "5 units went to order 1042.", "Bookings.", "Of the whole."];
	return answer;
}];
press(node, "Apply 2 steps");
await settle();
out.stopped = count(node);
var later = window.pgAssistantChain.card(Object.assign(JSON.parse(JSON.stringify(cards[2])), {id: "chain:12", chain: Object.assign({}, cards[2].chain, {id: 12})}), given);
out.later = count(later);
out.link = later.all().filter(function (one) { return one.tagName === "a"; }).map(function (one) { return one.href; });
answers = [said(cards[3])];
press(later, "Undo");
await settle();
out.undone = count(later);
JS
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, 0, 0, 0, 0), $out['waiting']);
	pg_assert_same(array(1, 1, 1, 1, 0), $out['stopped'], 'under its step, and once');
	pg_assert_same(array(1, 1, 1, 0, 0), $out['later'], 'on a page opened later');
	pg_assert_same(array('/b'), $out['link']);
	pg_assert_same(array(0, 0, 0, 0, 1), $out['undone']);
}

// The step carries them as the reader's own card of the change has them.
function test_assistant_chain_card_gives_each_reader_their_sentences()
{
	$ran = assistant_chain_card_test_scene('
propose($cancel);
$entries = $GLOBALS["cards"](array(9))[9];
$entries[0]["beside"] = array(array("text" => "5 units went."));
return array_column(ws_change_chain_card($GLOBALS["reader"], 1, $entries)["steps"], "beside");');

	if ($ran !== null) {
		pg_assert_same(array(array(array('text' => '5 units went.')), array()), $ran['out']);
	}
}

// A step whose record is gone is off and is left out by the press; the
// others are still applied.
function test_assistant_chain_card_a_step_whose_record_is_gone()
{
	$out = assistant_chain_card_test_page(array(pg_test_chain_card(array(), 'waiting', array(2 => array('gone' => true, 'warning' => 'The record is gone.')))), <<<'JS'
var node = window.pgAssistantChain.card(cards[0], given);
out.words = words(node);
out.ticks = ticks(node).map(function (one) { return [!!one.checked, !!one.disabled]; });
out.text = node.textContent;
JS
	);

	if ($out !== null) {
		pg_assert_same(array('Apply 1 step', 'Dismiss'), $out['words']);
		pg_assert_same(array(array(true, false), array(false, true)), $out['ticks']);
		pg_assert_contains('The record is gone.', $out['text']);
	}
}

// The press starts at the first step that can still run; with none left only
// Dismiss is offered.
function test_assistant_chain_card_stands_at_the_first_step_that_can_run()
{
	$ran = assistant_chain_card_test_scene('
propose(array(array("type" => "order", "id" => 7, "fields" => array("title" => "B")), array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7))));
$cards = $GLOBALS["cards"];
$told = function ($gone) use ($cards) {
	return ws_change_chain_card($GLOBALS["reader"], 1, array_map(function ($entry) use ($gone) {
		return in_array($entry["id"], $gone, true) ? array("record_gone" => true, "chain" => array_diff_key($entry["chain"], array("may" => 1))) + $entry : $entry;
	}, $cards(array(9))[9]));
};
return array($told(array(1)), $told(array(1, 2)));');

	if ($ran !== null) {
		list($one, $both) = $ran['out'];
		pg_assert_same(array(true, array(true, false)), array($one['can_apply'], array_column($one['steps'], 'gone')));
		pg_assert_same('The record is gone.', $one['steps'][0]['warning']);
		pg_assert_same(array(false, true), array($both['can_apply'], $both['can_leave']));
	}
}

// A tick the step needs answers its own sentence: beside another one it is
// asked again. A switch stays as it was set.
function test_assistant_chain_card_asks_a_tick_again_beside_other_words()
{
	$choices = function ($off) {
		return array(1 => array('choices' => array(
			array('key' => 'sure', 'form' => 'tick', 'label' => 'I counted it', 'off' => $off, 'on' => 'n'),
			array('key' => 'tell', 'form' => 'switch', 'label' => 'Tell them', 'off' => $off, 'on' => 'n'),
		)));
	};
	$out = assistant_chain_card_test_page(array(
		pg_test_chain_card(array(), 'waiting', $choices('3 go back')),
		pg_test_chain_card(array(), 'waiting', $choices('3 go back')),
		pg_test_chain_card(array(), 'waiting', $choices('5 go back')),
	), <<<'JS'
var boxes = function (node) { return node.all().filter(function (one) { return one.className === "pg-switch" || one.required; }); };
var on = function (node) { return boxes(node).map(function (one) { return one.checked; }); };
var node = window.pgAssistantChain.card(cards[0], given);
boxes(node).forEach(function (box) { set(box, true); });
node.isConnected = false;
node = window.pgAssistantChain.card(cards[1], given);
out.same = on(node);
node.isConnected = false;
node = window.pgAssistantChain.card(cards[2], given);
out.other = on(node);
press(node, "Apply 2 steps");
await settle();
out.held = [asked, sent.length];
JS
	);

	if ($out !== null) {
		pg_assert_same(array(true, true), $out['same'], 'drawn again as it was');
		pg_assert_same(array(false, true), $out['other']);
		pg_assert_same(array(array('missing'), 0), $out['held']);
	}
}

// The same card in the column and in the talk: what is set in one is set in
// the other, and either can be pressed.
function test_assistant_chain_card_in_two_places_is_set_in_both()
{
	$card = pg_test_chain_card(array(), 'waiting', array(1 => array('choices' => array(
		array('key' => 'sure', 'form' => 'tick', 'label' => 'I counted it', 'off' => 'o', 'on' => 'n'),
		array('key' => 'mail', 'form' => 'text', 'label' => 'To', 'off' => '', 'on' => 'Sent to', 'value' => 'a@example.com'),
	))));
	$out = assistant_chain_card_test_page(array($card, $card), <<<'JS'
var boxes = function (node) { return node.all().filter(function (one) { return one.required; }); };
var first = window.pgAssistantChain.card(cards[0], given);
var second = window.pgAssistantChain.card(cards[1], given);
set(boxes(first)[0], true);
boxes(first)[1].value = "b@example.com";
boxes(first)[1].on.input({});
out.second = [boxes(second)[0].checked, boxes(second)[1].value];
answers = [function () { return null; }];
press(first, "Apply 2 steps");
await settle();
out.sent = [asked, sent];
JS
	);

	if ($out !== null) {
		pg_assert_same(array(true, 'b@example.com'), $out['second']);
		pg_assert_same(array(array(), array(array('step', 1, 'sure,mail=b@example.com'))), $out['sent']);
	}
}
