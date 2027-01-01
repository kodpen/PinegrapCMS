<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a subscription moved on an assistant's proposal, the change kind
 * subscription (includes/workspace/change_subscription.php): which moves it
 * takes, the day a skip and its take back name, what the card says before
 * the press and the assistant is told of it, and that a person is asked every time.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_change_subscription_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'status' => 'active', 'period' => 'monthly', 'retry_count' => '0',
		'next_charge_at' => (string) mktime(10, 0, 0, 2, 28, 2097), 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2097),
		'skip_ship_to_id' => '5', 'recurring_start_date' => '', 'skip_last_kind' => '', 'skip_last_detail' => '', 'skip_charge_sent' => '0',
	), $over);
}

function test_workspace_change_subscription_moves()
{
	$why = function (array $values, array $over = array()) {
		return ws_subscription_refusal(workspace_change_subscription_test_row($over), $values);
	};

	pg_assert_same('', $why(array('move' => 'pause')));
	pg_assert_same('', $why(array('move' => 'cancel')));
	pg_assert_same('', $why(array('move' => 'resume'), array('status' => 'paused')));
	pg_assert_same(lang('Only a paused subscription can be resumed.'), $why(array('move' => 'resume')), 'the screen\'s own words');
	pg_assert_contains('unskip', $why(array('move' => 'end')), 'an unknown move is told the moves there are');
	pg_assert_contains('unskip', $why(array('date' => '2097-02-28')), 'and so is none');
	pg_assert_contains('date', $why(array('move' => 'pause', 'date' => '2097-02-28')), 'a pause has no day');
	pg_assert_same(lang('The subscription was not found.'), ws_subscription_refusal(null, array('move' => 'pause')));
}

// A charge between the proposal and the press leaves another day next: the
// change is refused, not turned to the next delivery.
function test_workspace_change_subscription_names_the_day()
{
	$row = workspace_change_subscription_test_row();
	$skipped = workspace_change_subscription_test_row(array('next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097),
		'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer'));

	pg_assert_same('', ws_subscription_refusal($row, array('move' => 'skip', 'date' => '2097-02-28')));
	pg_assert_contains('2097-02-28', ws_subscription_refusal($row, array('move' => 'skip')), 'no day: told which');
	pg_assert_contains('2097-02-28', ws_subscription_refusal($row, array('move' => 'skip', 'date' => '2097-01-31')), 'another day: told which');
	pg_assert_same(pg_subscription_skip_refusal_text('skipped'), ws_subscription_refusal($skipped, array('move' => 'skip', 'date' => '2097-03-31')), 'one at a time');

	pg_assert_same('', ws_subscription_refusal($skipped, array('move' => 'unskip', 'date' => '2097-02-28')));
	pg_assert_contains('2097-02-28', ws_subscription_refusal($skipped, array('move' => 'unskip', 'date' => '2097-03-31')), 'the day left out, not the next charge');
}

// Asked of a person every time: under a leave, in a flow's job and of an
// agent whatever its tier; with no undo.
function test_workspace_change_subscription_always_asks()
{
	$kind = ws_subscription_kind(ws_ai_store_scopes()['subscription']);
	$types = array('subscription' => $kind);
	$row = array('record_type' => 'subscription', 'record_id' => 7, 'action' => 'update', 'fields' => json_encode(array(array('name' => 'move', 'from' => '', 'to' => 'pause'))));

	pg_assert_same('asks', ws_talk_leave_kinds()['subscription'] ?? '');
	pg_assert_same(array(), array_values(array_diff(array_keys($kind['fields']), $kind['tier3'])), 'every field is tier 3');
	pg_assert_false(ws_agent_applies_at_once(array($row), WS_TIER_IRREVERSIBLE, $types), 'an agent never has one applied at once');
	pg_assert_same(null, ws_agent_undo_reverse($row, $types), 'no undo');
	pg_assert_same(array('update'), $kind['actions'], 'none is made or deleted');
	pg_assert_true(ws_change_does_something('subscription', $kind['fields'], array(array('name' => 'move'))), 'a move is a change');
	pg_assert_false(ws_change_does_something('subscription', $kind['fields'], array(array('name' => 'date'))), 'a day alone is none');
}

function test_workspace_change_subscription_permissions_and_words()
{
	pg_assert_same('', ws_ai_store_scope_refusal('subscription', array('customers:read', 'customers:write')));
	pg_assert_contains('customers:write', ws_ai_store_scope_refusal('subscription', array('customers:read')));
	pg_assert_same(array_keys(ws_subscription_moves()), array_keys(ws_change_stored_words('subscription')), 'the card shows each move by its name');

	$write = pg_test_function_source('ws_change_write_subscription');
	pg_assert_contains('pg_subscription_operator_action(', $write, 'the screen\'s own move');
	pg_assert_contains("(string) (\$values['date'] ?? '')", $write, 'with the day the card showed');
	pg_assert_contains('SELECT user_username FROM user', $write, 'the history names the person');
}

// The person agrees to an amount, so the change names it; the other moves
// read none of its fields.
function test_workspace_change_subscription_change_names_the_amount()
{
	$row = workspace_change_subscription_test_row();

	pg_assert_same('81.16 USD', ws_subscription_change_amount(8116, 'USD'));
	pg_assert_same('1200.00 JPY', ws_subscription_change_amount(120000, 'JPY'));
	pg_assert_same(lang('A change names the product, the quantity or both.'), ws_subscription_refusal($row, array('move' => 'change')));
	pg_assert_same(lang('The subscription was not found.'), ws_subscription_refusal(null, array('move' => 'change', 'quantity' => 2)));
	pg_assert_contains('date', ws_subscription_refusal($row, array('move' => 'change', 'quantity' => 2, 'date' => '2097-02-28')));

	foreach (array('product_id', 'quantity', 'amount') as $name) {
		pg_assert_contains($name, ws_subscription_refusal($row, array('move' => 'pause', $name => '2')));
	}

	$write = pg_test_function_source('ws_change_write_subscription');
	pg_assert_contains('pg_subscription_change_posted(null, ', $write, 'the screen\'s own write');
	pg_assert_same(1, substr_count($write, 'ws_subscription_change_plan('), 'the plan posted is the one whose amount was compared');
	pg_assert_true(strpos($write, "if (\$asked['refusal'] !== '')") < strpos($write, "\$asked['plan']['post']"), 'and a refused one is never posted');
}

// A card of other goods is out of date once the subscription is another one
// than it was made from; a card of another move, or one kept without the
// mark, is not compared.
function test_workspace_change_subscription_card_of_changed_goods_is_out_of_date()
{
	$item = array('name' => 'move', 'from' => '', 'to' => 'change');

	pg_assert_same('', ws_change_item_kept('subscription', $item, array('id' => 0))['from_goods']);
	pg_assert_true(ws_change_item_moved('subscription', $item + array('from_goods' => 'a mark'), array('id' => 0)));
	pg_assert_false(ws_change_item_moved('subscription', $item + array('from_goods' => ''), array('id' => 0)));
	pg_assert_false(ws_change_item_moved('subscription', $item, array('id' => 0)));
	pg_assert_false(isset(ws_change_item_kept('subscription', array('to' => 'pause') + $item, array('id' => 0))['from_goods']));
	pg_assert_contains('pg_subscription_change_state(', pg_test_function_source('ws_subscription_change_mark'));
}

// Only a move the subscription still takes is explained on its card.
function test_workspace_change_subscription_warning()
{
	pg_assert_same('', ws_subscription_warning(null, array('move' => 'pause')));
	pg_assert_same('', ws_subscription_warning(workspace_change_subscription_test_row(), array('move' => 'skip', 'date' => '2097-01-31')));
	pg_assert_same(lang('Nothing is charged until the subscription is resumed. The customer is not e-mailed.'), ws_subscription_warning(workspace_change_subscription_test_row(), array('move' => 'pause')));
	pg_assert_contains('pg_subscription_cancel_shop_question($row)', pg_test_function_source('ws_subscription_warning'), 'a cancel is the screen\'s own question');
}

// An e-mail is promised only where a profile or a flow sends it.
function test_workspace_change_subscription_cancel_says_whether_the_customer_is_written_to()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	$out = pg_test_php_run('
function lang($text) { return $text; }
function pg_subscription_cancel_ends_now($row) { return $row["over"]; }
function pg_subscription_told_by_mail($action, $event) { return ($GLOBALS["mail"] === "sure") && ($action . $event === "subscription_cancelledsubscription.cancelled"); }
function pg_event_flow_mails($event) { return $GLOBALS["mail"] !== ""; }
' . pg_test_function_source('pg_subscription_cancel_shop_question') . '
$out = array();
foreach (array("sure", "maybe", "") as $mail) { foreach (array(true, false) as $over) { $out[] = pg_subscription_cancel_shop_question(array("over" => $over)); } }
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same('Nothing more is charged and the subscription ends; the customer is e-mailed. This cannot be undone.', $out[0] ?? null, json_encode($out));
	pg_assert_contains('until the end of the period already paid, and the customer is e-mailed.', $out[1]);
	pg_assert_same('Nothing more is charged and the subscription ends. This cannot be undone.', $out[2], 'a flow that only may mail');
	pg_assert_contains('until the end of the period already paid. This cannot be undone.', $out[3]);
	pg_assert_same('Nothing more is charged and the subscription ends. This cannot be undone. No e-mail tells the customer: no campaign profile with the action Subscription Cancelled is on.', $out[4]);
	pg_assert_contains('No e-mail tells the customer', $out[5]);
	pg_assert_contains('pg_subscription_cancel_shop_question($row)', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_subscriptions.php'), 'the screen asks the same');
}

// The assistant that proposes the move is told the sentence of its card.
function test_workspace_change_subscription_warning_is_told()
{
	$script = '
		define("WORKSPACE_ENABLED", true);
		define("ECOMMERCE", true);
		db::$con = true;
		array_push($GLOBALS["has"], "ws_channels", "ws_messages", "subscriptions", "subscriptions.card_ref", "subscription_events", "subscription_events.remote_event_id");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/change_card_warning.php");
		require_once(PG_FUNCTIONS_DIR . "/includes/workspace/ai_kind_files.php");
		t_db("CREATE TABLE subscriptions (id INTEGER PRIMARY KEY, user_id INT, status TEXT, period TEXT, retry_count INT, next_charge_at INT, created_at INT, order_item_id INT, order_id INT, product_id INT, card_ref TEXT)");
		t_db("CREATE TABLE IF NOT EXISTS order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, recurring_start_date TEXT)");
		t_db("CREATE TABLE subscription_events (id INTEGER PRIMARY KEY, subscription_id INT, kind TEXT, detail TEXT)");
		t_db("INSERT INTO subscriptions VALUES (7, 17, \'active\', \'monthly\', 0, " . mktime(10, 0, 0, 2, 28, 2097) . ", 1, 0, 0, 0, \'\')");
		$change = array("type" => "subscription", "action" => "update", "record_id" => 7, "fields" => array(array("name" => "move", "from" => "", "to" => "pause")));
		return array("told" => ws_change_card_warns(array("id" => 1, "requested_by" => 1, "channel_id" => 4), array($change), ws_change_viewer_for_id(1)));';
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_form_reply_run.php') . ' ' . escapeshellarg($script) . ' 2>&1');
	$got = json_decode($output, true);

	pg_assert_true(is_array($got), 'ran: ' . substr($output, 0, 900));

	if (!is_array($got) || !empty($got['skipped'])) {
		return;
	}

	pg_assert_same(array('Nothing is charged until the subscription is resumed. The customer is not e-mailed.'), $got['out']['told']);
}

// The card names the product it changes to, not the row it is stored in.
function test_workspace_change_subscription_card_names_the_product()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	$out = pg_test_php_run('
function db_item($sql) { return array(80 => array("name" => "TEA-1", "short_description" => "Tea box"), 81 => array("name" => "TEA-2", "short_description" => ""))[(int) preg_replace("/[^0-9]/", "", $sql)] ?? null; }
function pg_product_store_name($short, $name) { return ($short !== "") ? $short : $name; }
' . pg_test_function_source('ws_subscription_product_name') . '
echo json_encode(array_map("ws_subscription_product_name", array(80, 81, 82)));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Tea box', 'TEA-2', '#82'), $out, json_encode($out));
	pg_assert_contains('ws_subscription_product_name((int) $value)', pg_test_function_source('ws_change_show'));
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_scopes.php');
	pg_assert_same('product', ws_change_named_fields()['subscription']['product_id'] ?? null, 'an application reads the name by its own scope');
}
