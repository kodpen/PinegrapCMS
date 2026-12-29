<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for why an account has nothing to be reminded of
 * (includes/workspace/reminder_reasons.php): the reason that holds and no
 * other, an order's number only for who may see orders, and the lists of the
 * overdue run, which stay as they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/own_debt.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_reminders.php');

function _reminder_reasons_run($scene)
{
	$lines = array();
	exec(implode(' ', array_map('escapeshellarg', array(PHP_BINARY, __DIR__ . '/helpers/change_erp_reminder_run.php', $scene))) . ' 2>&1', $lines);
	$ran = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($ran), implode("\n", $lines));

	return $ran['out'];
}

// What the account of a scene is refused with: for who may see orders, for
// who may not, and in general words.
function _reminder_reasons_of($scene)
{
	return _reminder_reasons_run($scene . ' $plain = ws_erp_reminder_read(5); return array(ws_erp_reminder_read(5, true)["why"], $plain["why"], $plain["kind"]);');
}

function test_workspace_reminder_reasons_say_the_one_that_holds()
{
	$until = date('Y-m-d', time() + 864000);
	$paid = '$GLOBALS["orders"] = array(9 => array("id" => 9, "order_number" => "1005", "paid_at" => 1700000000)); ';
	$cancelled = '$GLOBALS["orders"] = array(8 => array("id" => 8, "order_number" => "1004", "status" => "cancelled", "paid_at" => 0)); ';
	$called_off = ' was cancelled, so the customer is not reminded of it. Cancel or return the invoice.';
	$later = '"phase" => "snoozed", "snoozed_until" => time() + 864000';
	$record = ' is already paid, but the payment is not recorded on the invoice. Record the payment on the invoice.';
	$covers = 'Money on the account or what you owe it covers what is overdue.';
	$of_paid = 'What is overdue belongs to an order already paid, and the payment is not recorded on the invoice.';

	$scenes = array(
		'none' => array('$GLOBALS["documents"] = array();',
			'This account has no overdue sales invoice.', 'This account has no overdue sales invoice.', 'This account has no overdue sales invoice.'),
		'not due yet' => array('$GLOBALS["documents"] = array(); $GLOBALS["counter"] = array(document(3, 100, array("days" => 0)));',
			'This account has no overdue sales invoice.', 'This account has no overdue sales invoice.', 'This account has no overdue sales invoice.'),
		'a paid order' => array($paid . '$GLOBALS["documents"] = array(document(1, 500, array("order_id" => 9)));',
			'Invoice INV-1 (order 1005): its order' . $record, 'Invoice INV-1: its order' . $record, $of_paid),
		'a paid counter sale, which the run leaves out first' => array($paid . '$GLOBALS["documents"] = array(); $GLOBALS["counter"] = array(document(1, 500, array("order_id" => 9)));',
			'Invoice INV-1 (order 1005): its order' . $record, 'Invoice INV-1: its order' . $record, $of_paid),
		'a cancelled order' => array($cancelled . '$GLOBALS["documents"] = array(document(1, 500, array("order_id" => 8)));',
			'Invoice INV-1 (order 1004): its order' . $called_off, 'Invoice INV-1: its order' . $called_off, 'What is overdue belongs to a cancelled order, and its invoice is still open.'),
		'put off' => array('$GLOBALS["documents"] = array(document(1, 500, array(' . $later . ')), document(2, 700, array(' . $later . ')));',
			'Invoice INV-1, INV-2: the reminder is put off until ' . $until . '.', null, 'The reminder is put off to a later day.'),
		// Two lines of an opening balance have no id of their own.
		'lines put off' => array('$GLOBALS["documents"] = array(document(0, 500, array("opening_txn_id" => 11, "full_number" => "A-1", ' . $later . ')), document(0, 700, array("opening_txn_id" => 12, "full_number" => "A-2", ' . $later . ')));',
			'Invoice A-1 (opening balance), A-2 (opening balance): the reminder is put off until ' . $until . '.', null, 'The reminder is put off to a later day.'),
		'our debt' => array('$GLOBALS["documents"] = array(document(1, 500, array("phase" => "covered", "money_left" => 0, "money_used" => 0, "covered_by" => array(array("id" => 4)), "own_debt" => 90000)));',
			'Invoice INV-1: covered by what you owe this account (900.00 USD).', null, $covers),
		'both' => array('$GLOBALS["documents"] = array(document(1, 500, array("phase" => "covered", "money_left" => 0, "money_used" => 200, "money_held" => 200, "covered_by" => array(array("id" => 4)), "own_debt" => 300)));',
			'Invoice INV-1: covered by the unallocated money on the account (2.00 USD) and by what you owe it (3.00 USD).', null, $covers),
		'several' => array($paid . '$GLOBALS["documents"] = array(document(1, 500, array("order_id" => 9)), document(2, 700, array(' . $later . ')));',
			'Invoice INV-1 (order 1005): its order' . $record . ' Invoice INV-2: the reminder is put off until ' . $until . '.',
			'Invoice INV-1: its order' . $record . ' Invoice INV-2: the reminder is put off until ' . $until . '.', $of_paid . ' The reminder is put off to a later day.'),
		// No mail would go on the later day either.
		'put off, of a paid order' => array($paid . '$GLOBALS["documents"] = array(document(1, 500, array("order_id" => 9, ' . $later . ')));',
			'Invoice INV-1 (order 1005): its order' . $record, 'Invoice INV-1: its order' . $record, $of_paid),
		// The money may be that very payment: it is not to be recorded twice.
		'covered, of a paid order' => array($paid . '$GLOBALS["documents"] = array(document(1, 500, array("order_id" => 9, "money_left" => 0, "money_used" => 500, "money_held" => 500, "phase" => "covered")));',
			'Invoice INV-1: covered by the unallocated money on the account (5.00 USD).', null, $covers),
		'many' => array('foreach (range(1, 8) as $id) { $GLOBALS["documents"][$id - 1] = document($id, 500, array(' . $later . ')); }',
			'Invoice INV-1, INV-2, INV-3, INV-4, INV-5, +3: the reminder is put off until ' . $until . '.', null, 'The reminder is put off to a later day.'),
	);

	foreach ($scenes as $name => $scene) {
		pg_assert_same(array($scene[1], $scene[2] ?? $scene[1], $scene[3]), _reminder_reasons_of($scene[0]), $name);
	}
}

function test_workspace_reminder_reasons_are_not_read_where_a_reminder_can_go()
{
	pg_assert_same(array('', '', ''), _reminder_reasons_of('$GLOBALS["documents"][] = document(3, 700, array("phase" => "snoozed", "snoozed_until" => time() + 864000));'));
}

// Each line is told from the others in what the card keeps, and the card says
// documents; without a line it keeps and says what it did.
function test_workspace_reminder_reasons_a_card_with_opening_lines()
{
	$run = _reminder_reasons_run('$line = document(0, 500, array("opening_txn_id" => 11)); $other = array("opening_txn_id" => 12) + $line;
		$figures = array_map(function ($rows) { return ws_erp_reminder_figures($rows, 0); }, array(array($line), array($other), array(document(1, 500))));
		$label = function ($seen) { return ws_erp_reminder_rows(array(array("name" => "reminder", "to" => 1, "seen" => $seen)))[0]["label"]; };
		return array($figures[0]["documents"] === $figures[1]["documents"], $figures[0]["lines"], $label($figures[0]), $figures[2]["lines"], $label($figures[2]));');

	pg_assert_same(array(false, 1, 'Overdue documents', 0, 'Overdue sales invoices'), $run);
}

// Four accounts left out for four reasons, beside one that is written to.
function _reminder_reasons_card()
{
	return _reminder_reasons_run('$GLOBALS["documents"] = array(); $GLOBALS["mailed"] = array(); $GLOBALS["orders"] = array(9 => array("id" => 9, "order_number" => "1005", "paid_at" => 1700000000), 8 => array("id" => 8, "order_number" => "1004", "paid_at" => 1700000000));'
		. ' many(1); many(2, array(), array("order_id" => 9)); many(3, array(), array("phase" => "snoozed", "snoozed_until" => time() + 864000));'
		. ' many(4, array(), array("phase" => "covered", "money_left" => 0, "money_used" => 40000, "money_held" => 50000)); many(6); array_pop($GLOBALS["documents"]); many(7, array(), array("order_id" => 8));'
		. ' $card = bulk(array("ids" => array(1, 2, 3, 4, 6, 7))); return array($card["sample"], ws_bulk_reminders_confirm(array("sample" => $card["sample"]), 1));');
}

function test_workspace_reminder_reasons_each_account_of_a_card_has_its_own()
{
	list($sample, $confirm) = _reminder_reasons_card();
	$why = array_column($sample, 'to', 'label');

	pg_assert_same(6, count($sample));
	pg_assert_contains('INV-2 (order 1005): its order is already paid', $why['Account 2']);
	pg_assert_contains('INV-3: the reminder is put off until', $why['Account 3']);
	pg_assert_same('Invoice INV-4: covered by the unallocated money on the account (500.00 USD).', $why['Account 4']);
	pg_assert_same('This account has no overdue sales invoice.', $why['Account 6']);

	// The question counts by reason and names no invoice or order.
	pg_assert_contains('2 × What is overdue belongs to an order already paid', $confirm);
	pg_assert_contains('1 × The reminder is put off to a later day.', $confirm);
	pg_assert_false(strpos($confirm, 'INV-'));
	pg_assert_false(strpos($confirm, '1005'));
}

function test_workspace_reminder_reasons_no_order_to_a_reader_who_may_not_see_one()
{
	$sample = _reminder_reasons_card()[0];
	$plain = array_column($sample, 'plain', 'label');
	pg_assert_contains('INV-2: its order is already paid', $plain['Account 2']);

	$rows = array_map(function ($row) {
		return array('why' => $row['to'], 'state' => $row['state'] ?? '') + $row;
	}, $sample);
	$named = json_encode(ws_bulk_reminders_reasons_for(array('ecommerce' => true), $rows));
	$told = json_encode(ws_bulk_reminders_reasons_for(array('ecommerce' => false), $rows));

	pg_assert_contains('1005', $named);
	pg_assert_false(strpos($told, '1005'));
	pg_assert_false(strpos($told, '1004'));
	pg_assert_contains('INV-2: its order is already paid', $told);
}

// The kept sentences of a press, a flow and an application are read by others.
function test_workspace_reminder_reasons_the_order_is_named_to_the_asker_alone()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');

	pg_assert_true(strpos($code, "ws_erp_reminder_read((int) \$record['id'])['why']") !== false, 'the check of a press');
	pg_assert_true(strpos($code, "ws_erp_reminder_read(\$record_id, !\$for_proposal && !\$typed && !empty(\$asker['ecommerce']))") !== false, 'the asker');
	pg_assert_same(1, substr_count($code, "ws_erp_reminder_read(\$record_id"));
}

// The lists of the overdue run for a table of accounts, as they were, and
// what each account that gets no mail is refused with.
function test_workspace_reminder_reasons_leave_the_run_its_lists()
{
	$document = function ($id, $account_id, $open, $phase = 'new', $more = array()) {
		return $more + array('id' => $id, 'account_id' => $account_id, 'currency' => 'GBP', 'exchange_rate' => '1.25000000', 'open' => $open, 'open_base' => $open, 'phase' => $phase,
			'order_id' => 0, 'full_number' => 'INV-' . $id, 'snoozed_until' => ($phase === 'snoozed') ? 2000000000 : 0);
	};
	$held = function ($amount) {
		return array('GBP' => array('amount' => $amount, 'amount_base' => $amount));
	};
	$documents = array($document(1, 1, 5000), $document(2, 2, 5000, 'new', array('order_id' => 9)), $document(3, 3, 5000, 'snoozed'), $document(4, 4, 5000),
		$document(5, 5, 5000, 'second'), $document(6, 5, 700), $document(7, 6, 5000, 'known'), $document(8, 7, 5000, 'second'));
	$orders = array(array('id' => 9, 'paid_at' => 1700000000, 'type' => '', 'gift_card_short' => 0));

	$found = erp_overdue_notify_sort($documents, array(4 => $held(5000), 5 => $held(5100), 6 => $held(9000)));
	pg_assert_same(array('new' => array(1, 2, 6), 'second' => array(5, 8), 'known' => array(), 'snoozed' => array(3), 'covered' => array(4, 7)), array_map(function ($rows) {
		return array_column($rows, 'id');
	}, $found));

	$mailed = erp_overdue_money_owed(erp_overdue_unpaid_documents(array_merge($found['new'], $found['second']), $orders));
	pg_assert_same(array(1, 6, 5, 8), array_column($mailed, 'id'));

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/reminder_reasons.php');
	$kinds = array();

	foreach (array_merge(...array_values($found)) as $row) {
		if (!in_array($row['account_id'], array_column($mailed, 'account_id'), true)) {
			$kinds[$row['account_id']] = array_column(ws_reminder_reasons(array($row), $orders, 1700000000), 'kind');
		}
	}

	ksort($kinds);
	pg_assert_same(array(2 => array('paid'), 3 => array('later'), 4 => array('covered'), 6 => array('covered')), $kinds);
}
