<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A chain of proposed changes is checked as a whole, kept whole or not at
 * all, and applied one step a press by the person who asked
 * (includes/workspace/change_chain_steps.php, change_chain_apply.php). Runs
 * as it is written over a database in memory
 * (tests/helpers/change_chain_run.php).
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

// The usual chain: the order 7 renamed, a visit made for it, that visit given
// a place. $ids are its rows.
function workspace_change_chain_apply_test_run($scene)
{
	return pg_test_change_chain('
$order = array("type" => "order", "id" => 7, "fields" => array("title" => "B"));
$visit = array("type" => "visit", "action" => "create", "fields" => array("title" => "V", "order" => 7));
$place = array("type" => "visit", "id" => "step:2", "fields" => array("place" => "Hall"));
$chain = array($order, $visit, $place);
' . $scene);
}

function test_workspace_change_chain_apply_every_step_passes()
{
	$ran = workspace_change_chain_apply_test_run('$ids = propose($chain); return array($ids, press(1, "step", 1), press(1, "step", 2), press(1, "step", 3), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3), $ran['out'][0]);
	pg_assert_same(array(array('ok', 'waiting', 1), array('ok', 'waiting', 2), array('ok', 'done', 3)), array_slice($ran['out'], 1, 3));
	pg_assert_same(array('order.update 7 {"title":"B"}', 'visit.create new {"title":"V","order":[7]}', 'visit.update 10 {"place":"Hall"}'), $ran['did'], 'in order, the third on the record the second made');
	pg_assert_same(1, count($ran['told']), 'one line for the whole chain, at its end');
	pg_assert_contains('3 steps were applied', $ran['told'][0]);
	pg_assert_contains('2. <#visit:10>', $ran['told'][0]);
	pg_assert_same(3, count(preg_grep('/: applied$/', $ran['log'])), 'each step in the log');
	pg_assert_true(strpos(implode($ran['log']), 'Hall') === false, 'the log holds no value');
}

function test_workspace_change_chain_apply_refused_as_a_whole()
{
	$ran = workspace_change_chain_apply_test_run('
$out = array(
	"one" => propose(array($order)),
	"nine" => propose(array_fill(0, 9, $visit)),
	"apart" => propose(array($order, array("type" => "order", "id" => 8, "fields" => array("title" => "C")))),
	"for good" => propose(array($order, array("type" => "visit", "action" => "delete", "id" => 7))),
	"person" => propose(array($order, array("type" => "secret", "action" => "create", "fields" => array("title" => "<#order:7>")))),
	"bulk" => propose(array($order, array("type" => "order", "action" => "bulk", "id" => 7))),
	"payment" => propose(array($order, array("type" => "receipt", "action" => "create", "fields" => array("direction" => "payment", "order" => 7)))),
	"in it" => propose(array($order, array("chain" => array($order, $visit)))),
	"later" => propose(array($order, $place)),
	"itself" => propose(array($order, array("type" => "visit", "id" => "step:2", "fields" => array("place" => "Hall")))),
	"wrong kind" => propose(array($visit, array("type" => "order", "id" => "step:1", "fields" => array("title" => "C")))),
	"twice" => propose(array($order, array("type" => "order", "id" => 7, "fields" => array("title" => "C")))),
	"no right" => propose(array($order, array("type" => "order", "id" => 9, "fields" => array("title" => "C")))),
);
$GLOBALS["rights"]["visit"] = false;
$out["right"] = propose($chain);
return array($out, db_value("SELECT COUNT(*) FROM ws_ai_changes"));');

	if ($ran === null) {
		return;
	}

	list($said, $rows) = $ran['out'];
	pg_assert_same(0, (int) $rows, 'nothing of a refused chain is kept');
	$words = array(
		'one' => '2 to 8 changes', 'nine' => '2 to 8 changes', 'apart' => 'about one record and what hangs on it', 'for good' => 'deletion for good', 'person' => 'card of its own', 'bulk' => 'card of their own',
		'payment' => 'Money paid out', 'in it' => 'chain[1]: each change is an object', 'later' => 'names no record', 'itself' => 'names no record', 'wrong kind' => 'names no record', 'twice' => 'put both into one step',
		'no right' => 'The order is cancelled.', 'right' => 'chain[1]: ',
	);

	foreach ($words as $case => $part) {
		pg_assert_true(is_string($said[$case]), $case . ' is refused');
		pg_assert_contains($part, (string) json_encode($said[$case]), $case);
	}
}

function test_workspace_change_chain_apply_all_rows_or_none()
{
	$ran = workspace_change_chain_apply_test_run('
$GLOBALS["pdo"]->exec("CREATE TRIGGER full BEFORE INSERT ON ws_ai_changes WHEN (SELECT COUNT(*) FROM ws_ai_changes) >= 2 BEGIN SELECT RAISE(ABORT, \'full\'); END");
return array(propose($chain), (int) db_value("SELECT COUNT(*) FROM ws_ai_changes"));');

	if ($ran !== null) {
		pg_assert_same(array(array(), 0), $ran['out'], 'the third could not be written, so none was');
	}
}

function test_workspace_change_chain_apply_a_step_waits_for_what_an_earlier_one_lifts()
{
	$ran = workspace_change_chain_apply_test_run('
$open = array("type" => "order", "id" => 9, "fields" => array("status" => "complete"));
$name = array("type" => "order", "id" => 9, "fields" => array("title" => "C"));
$ids = propose(array($open, $name));
$metas = array_map("ws_change_chain_meta", db_items("SELECT * FROM ws_ai_changes ORDER BY id"));
return array($ids, $metas[1], propose(array($name, $open)), press(1, "step", 1), press(1, "step", 2),
	alter(9, "status", "cancelled") ?: propose(array($open, array("fields" => array("title" => "never")) + $name)));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('after' => array(1), 'waits' => 'order_cancelled'), $ran['out'][1], 'by its key');
	pg_assert_same('chain[0]: The order is cancelled.', $ran['out'][2], 'only an earlier step lifts it');
	pg_assert_same(array(array('ok', 'waiting', 1), array('ok', 'done', 2)), array_slice($ran['out'], 3, 2));
	pg_assert_same('chain[1]: The order is cancelled.', $ran['out'][5], 'refused for something else as well, so opening the order does not help it');
}

function test_workspace_change_chain_apply_a_step_lifts_for_its_own_record_alone()
{
	$ran = workspace_change_chain_apply_test_run('
alter(7, "status", "cancelled");
return propose(array(
	array("type" => "order", "id" => 7, "fields" => array("status" => "complete")),
	array("type" => "order", "id" => 9, "fields" => array("title" => "C")),
	array("type" => "note", "action" => "create", "fields" => array("title" => "<#order:7> and <#order:9>")),
));');

	if ($ran !== null) {
		pg_assert_same('chain[1]: The order is cancelled.', $ran['out'], 'another order opened leaves this one cancelled');
	}
}

function test_workspace_change_chain_apply_a_failure_stops_it_and_it_goes_on()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
$GLOBALS["fails"]["visit.create"] = "No room.";
$out = array(press(1, "step", 1), press(1, "step", 2), press(1, "step", 3), press(1, "step", 2), press(1, "again", 2), steps());
unset($GLOBALS["fails"]["visit.create"]);
return array_merge($out, array(press(1, "again", 2), press(1, "step", 3)));');

	if ($ran === null) {
		return;
	}

	$moved = 'These steps have moved on since you looked: see where they stand now.';
	pg_assert_same(array(
		array('ok', 'waiting', 1),
		array('No room.', 'stopped', 1),
		array($moved, 'stopped', 1),
		array($moved, 'stopped', 1),
		array('No room.', 'stopped', 1),
		array(1 => 'applied', 2 => 'failed', 3 => 'pending'),
		array('ok', 'waiting', 2),
		array('ok', 'done', 3),
	), $ran['out'], 'what ran stays, the rest waits, and "again" goes on from there');
	pg_assert_same(3, count($ran['did']));
}

function test_workspace_change_chain_apply_the_rest_is_left()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
$GLOBALS["fails"]["visit.create"] = "No room.";
return array(press(1, "step", 1), press(1, "step", 2), press(1, "leave", 2), steps(), press(1, "again", 2), press(1, "leave", 0));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('ok', 'done', 1), $ran['out'][2]);
	pg_assert_same(array(1 => 'applied', 2 => 'dismissed', 3 => 'dismissed'), $ran['out'][3], 'the failed one is closed too');
	pg_assert_same(array('done', 'done'), array($ran['out'][4][1], $ran['out'][5][1]));
	pg_assert_same(1, count($ran['did']));
	pg_assert_same(1, count($ran['told']));
	pg_assert_contains('1 of 3 steps were applied', $ran['told'][0]);
	pg_assert_contains('not applied: No room.', $ran['told'][0]);
}

function test_workspace_change_chain_apply_left_before_anything_ran_says_nothing()
{
	$ran = workspace_change_chain_apply_test_run('propose($chain); return array(press(1, "leave", 1), steps());');

	if ($ran !== null) {
		pg_assert_same(array(array('ok', 'done', 0), array(1 => 'dismissed', 2 => 'dismissed', 3 => 'dismissed')), $ran['out']);
		pg_assert_same(array(array(), array()), array($ran['did'], $ran['told']));
	}
}

function test_workspace_change_chain_apply_a_step_left_out()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
return array(press(1, "skip", 1), press(1, "skip", 2), press(1, "step", 2), press(1, "skip", 3), steps());');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		array('ok', 'waiting', 0),
		array('Step 3 needs this one, so it cannot be left out alone.', 'waiting', 0),
		array('ok', 'waiting', 1),
		array('ok', 'done', 1),
		array(1 => 'dismissed', 2 => 'applied', 3 => 'dismissed'),
	), $ran['out']);
}

function test_workspace_change_chain_apply_done_already()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
alter(7, "title", "B");
$out = array(press(1, "step", 1));
$meta = ws_change_chain_meta(db_item("SELECT * FROM ws_ai_changes WHERE id = 1"));
return array($out[0], $meta["already"], $meta["made"], press(1, "step", 2));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('ok', 'waiting', 1), true, array('type' => 'order', 'id' => 7), array('ok', 'waiting', 2)), $ran['out'], 'counts as done and gives the record it found');
	pg_assert_same(1, count($ran['did']), 'it is not written once more');
}

function test_workspace_change_chain_apply_the_record_changed_meanwhile()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
alter(7, "title", "Mine");
$first = press(1, "step", 1);
$from = json_decode(db_value("SELECT fields FROM ws_ai_changes WHERE id = 1"), true)[0]["from"];
return array($first, ws_change_record("order", 7)["title"], $from, press(1, "again", 1), ws_change_record("order", 7)["title"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same('stopped', $ran['out'][0][1]);
	pg_assert_contains('The record changed after this was proposed.', $ran['out'][0][0]);
	pg_assert_same(array('Mine', 'Mine', array('ok', 'waiting', 1), 'B'), array_slice($ran['out'], 1), 'nothing written over it; the step shows the value as it is now, and the next press applies it');
}

function test_workspace_change_chain_apply_two_presses_at_once()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
$name = "pg_ws_chain_" . md5("test@here|1");
$GLOBALS["locks"][$name] = 1;
$busy = press(1, "step", 1);
unset($GLOBALS["locks"][$name]);
return array($busy, press(1, "step", 1), press(1, "step", 1), $GLOBALS["locks"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array('These steps are being applied in another window. Look again in a moment.', 'waiting', 0), $ran['out'][0]);
	pg_assert_same(array(array('ok', 'waiting', 1), array('These steps have moved on since you looked: see where they stand now.', 'waiting', 1), array()), array_slice($ran['out'], 1), 'the late one runs nothing, and the lock is given back');
	pg_assert_same(1, count($ran['did']));
}

function test_workspace_change_chain_apply_a_request_that_died()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
press(1, "step", 1);
$GLOBALS["die_in"] = "visit.create";
try { press(1, "step", 2); } catch (Exception $error) { }
$GLOBALS["die_in"] = "";
$out = array(steps(), press(1, "step", 2), press(1, "again", 2), press(1, "leave", 2));
// The sweep of ws_change_sweep_stuck() after a quarter of an hour.
db("UPDATE ws_ai_changes SET status = \'failed\', error = \'Stopped.\' WHERE status = \'applying\'");
return array_merge($out, array(press(1, "again", 2), press(1, "leave", 2)));');

	if ($ran === null) {
		return;
	}

	$running = array('A step is being applied. Look again in a moment.', 'running', 1);
	pg_assert_same(array(array(1 => 'applied', 2 => 'applying', 3 => 'pending'), $running, $running, $running), array_slice($ran['out'], 0, 4), 'it reads as it is');
	pg_assert_same(array('This step stopped in the middle, so it is not run a second time. Check the record and leave the rest.', 'stopped', 1), $ran['out'][4], 'a visit may have been made');
	pg_assert_same(array('ok', 'done', 1), $ran['out'][5]);
	pg_assert_same(1, count($ran['did']));
}

function test_workspace_change_chain_apply_a_write_that_died_and_harms_nothing_runs_again()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
$GLOBALS["die_in"] = "order.update";
try { press(1, "step", 1); } catch (Exception $error) { }
$GLOBALS["die_in"] = "";
db("UPDATE ws_ai_changes SET status = \'failed\' WHERE status = \'applying\'");
return array(press(1, "again", 1), ws_change_record("order", 7)["title"]);');

	if ($ran !== null) {
		pg_assert_same(array(array('ok', 'waiting', 1), 'B'), $ran['out']);
	}
}

function test_workspace_change_chain_apply_a_right_taken_away()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
$out = array(press(1, "step", 1), press(1, "step", 2));
$GLOBALS["rights"]["visit"] = false;
return array_merge($out, array(press(1, "step", 3), steps()));');

	if ($ran === null) {
		return;
	}

	pg_assert_same('stopped', $ran['out'][2][1], 'read again at the step itself');
	pg_assert_same(array(1 => 'applied', 2 => 'applied', 3 => 'failed'), $ran['out'][3]);
	pg_assert_same(2, count($ran['did']));
}

function test_workspace_change_chain_apply_the_choices_of_each_step()
{
	$ran = workspace_change_chain_apply_test_run('
propose(array(
	array("type" => "order", "id" => 7, "fields" => array("place" => "Hall")),
	array("type" => "order", "id" => 7, "fields" => array("title" => "C")),
	array("type" => "note", "action" => "create", "fields" => array("title" => "See <#order:7>, tick sure")),
));
return array(press(1, "step", 1), press(1, "step", 1, array("tell")), steps(), press(1, "step", 1, array("tell", "sure", "other")), press(1, "step", 2, array("tell", "sure")));');

	if ($ran === null) {
		return;
	}

	$tick = 'This is applied only by a person who ticks "I counted it" on its card.';
	pg_assert_same(array(array($tick, 'waiting', 0), array($tick, 'waiting', 0), array(1 => 'pending', 2 => 'pending', 3 => 'pending')), array_slice($ran['out'], 0, 3), 'the chain waits there and is not stopped');
	pg_assert_same(array(array('ok', 'waiting', 1), array('ok', 'waiting', 2)), array_slice($ran['out'], 3));
	pg_assert_same(array('order.update 7 {"place":"Hall"} +tell,sure', 'order.update 7 {"title":"C"}'), $ran['did'], 'what is set is for that step, and only what it offers');
}

function test_workspace_change_chain_apply_undo_asks_what_stands_on_it()
{
	$ran = workspace_change_chain_apply_test_run('
propose($chain);
press(1, "step", 1); press(1, "step", 2); press(1, "step", 3);
$rows = db_items("SELECT * FROM ws_ai_changes ORDER BY id");
$out = array_map("ws_change_chain_undo_refusal", $rows);
db("UPDATE ws_ai_changes SET status = \'undone\' WHERE id = 3");
$out[] = ws_change_chain_undo_refusal($rows[1]);
return $out;');

	if ($ran !== null) {
		pg_assert_same(array('', 'Step 3 stands on this one, so it cannot be undone.', '', ''), $ran['out']);
	}
}

function test_workspace_change_chain_apply_beside_other_changes()
{
	$ran = workspace_change_chain_apply_test_run('
$request = array("id" => 1, "channel_id" => 3, "requested_by" => 1);
$other = array("type" => "order", "id" => 8, "fields" => array("title" => "D"));
$checked = ws_changes_input(array($other, array("chain" => $chain)), 1, 3);
$ids = ws_changes_store($request, 9, $checked["rows"]);
$two = ws_changes_input(array(array("chain" => $chain), array("chain" => $chain)), 1, 3);
$many = ws_changes_input(array_merge(array_fill(0, 8, $other), array(array("chain" => $chain))), 1, 3);
return array($ids, array_map("intval", array_column(db_items("SELECT id, chain_id FROM ws_ai_changes ORDER BY id"), "chain_id", "id")), $two["error"], $many["error"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(1, 2, 3, 4), $ran['out'][0]);
	pg_assert_same(array(1 => 0, 2 => 2, 3 => 2, 4 => 2), $ran['out'][1], 'the change of its own is in no chain');
	pg_assert_same('changes[1]: Propose one chain at a time.', $ran['out'][2]);
	pg_assert_same('changes[8]: At most 10 changes at once, each step of a chain counted.', $ran['out'][3]);
}

// Completing a submission may write to its visitor: the step says so, by what
// the form sends and only while the record is still incomplete.
function test_workspace_change_chain_apply_form_mail_mark()
{
	$ran = workspace_change_chain_apply_test_run('
function pg_submitted_form_completing_sends($page_id, $id, $contact_id, array $given = array()) { return array("visitor" => ((int) $page_id === 5), "staff" => 1, "campaigns" => false, "flow" => array(7 => "sure", 8 => "maybe")[(int) $page_id] ?? "", "fee_page" => ((int) $page_id === 9)); }
foreach (array("page_id", "contact_id", "complete") as $column) { db("ALTER TABLE records ADD COLUMN " . $column . " INTEGER DEFAULT 0"); }
db("INSERT INTO records (id, kind, title, page_id, complete) VALUES (30, \'form\', \'A\', 5, 0), (31, \'form\', \'A\', 5, 1), (32, \'form\', \'A\', 6, 0), (33, \'form\', \'A\', 7, 0), (34, \'form\', \'A\', 8, 0), (35, \'form\', \'A\', 9, 0)");
$marks = function ($id, $complete) {
	$row = array("record_type" => "form", "action" => "update", "record_id" => $id, "fields" => json_encode(array(array("name" => "complete", "from" => 0, "to" => $complete))));
	return array_column(ws_change_chain_marks($row, ws_change_types() + array("form" => array())), "key");
};
return array($marks(30, true), $marks(31, true), $marks(30, false), $marks(32, true), $marks(33, true), $marks(34, true), $marks(35, true));');

	if ($ran !== null) {
		pg_assert_same(array(array('mail'), array(), array(), array(), array('mail'), array(), array('mail')), $ran['out'], 'a flow that mails at every run is named, one that may is not; so is the e-mail of the fee\'s product');
	}
}

// A record that changed under the step is shown as it is now, and a tick the
// step needs is asked for again beside it.
function test_workspace_change_chain_apply_a_stale_step_asks_its_choices_again()
{
	$ran = workspace_change_chain_apply_test_run('
propose(array(array("type" => "order", "id" => 7, "fields" => array("place" => "Hall")), $visit));
$GLOBALS["cards"] = function ($ids) {
	return array($ids[0] => array_map(function ($row) {
		return array("id" => (int) $row["id"], "type" => $row["record_type"], "type_label" => "Order", "action" => $row["action"], "action_label" => "", "record_html" => "A", "record_label" => "", "fields" => array(), "reason" => "", "warning" => "", "hidden" => false, "error" => $row["error"]);
	}, db_items("SELECT * FROM ws_ai_changes ORDER BY id")));
};
$card = function () { return array_column(ws_change_chain_card(array("id" => 1, "role" => 0), 1)["steps"][0]["choices"], "key"); };
$before = $card();
alter(7, "place", "Yard");
press(1, "step", 1, array("sure"));
return array(steps()[1], $before, $card());');

	if ($ran !== null) {
		pg_assert_same(array('stale', array('tell', 'sure'), array('tell', 'sure')), $ran['out']);
	}
}

// A reply is not sent once somebody else answered: the card keeps that
// reason, as there is no new value to look at.
function test_workspace_change_chain_apply_a_moved_reply_keeps_its_reason()
{
	$ran = workspace_change_chain_apply_test_run('
$GLOBALS["kinds"]["form"] = array("label" => "Form", "tag" => "form", "actions" => array("reply"), "names" => array("title"), "fields" => array("message" => array("text", 500, "Message", "")));
db("INSERT INTO records (id, kind, title) VALUES (20, \'form\', \'Ann\')");
function ws_change_form_reply_moved($viewer, $record, $fields) { return "Bo answered this submission after the reply was proposed, so it was not sent."; }
db_q("INSERT INTO ws_ai_changes (record_type, action, record_id, fields, status) VALUES (\'form\', \'reply\', 20, ?, \'stale\')", array(json_encode(array(array("name" => "message", "from" => "", "to" => "Hello")))));
$row = db_item("SELECT * FROM ws_ai_changes");
$why = ws_change_form_reply_moved(array(), array(), array());
return array($why, ws_change_chain_relay($row, $why));');

	if ($ran !== null) {
		pg_assert_same($ran['out'][0], $ran['out'][1]);
	}
}

// A quote made into an invoice whose request died before the invoice was
// kept: the number of the quote is no number of an invoice.
function test_workspace_change_chain_apply_what_a_quote_made_is_never_the_quote()
{
	$ran = workspace_change_chain_apply_test_run('
$GLOBALS["kinds"]["erp_quote"] = array("label" => "Quote", "tag" => "quote", "actions" => array("update", "invoice"), "makes" => array("invoice" => "invoice"), "names" => array("title"), "fields" => array("title" => array("text", 50, "Title", "title")));
db("INSERT INTO records (id, kind, title) VALUES (20, \'erp_quote\', \'Q\')");
db("ALTER TABLE records ADD COLUMN invoice_id INT DEFAULT 90");
$row = array("status" => "applied", "record_type" => "erp_quote", "action" => "invoice", "record_id" => 20, "fields" => "[]", "snapshot" => "", "requested_by" => 1);
$found = ws_change_chain_made($row);
alter(20, "invoice_id", 0);
return array($found, ws_change_chain_made($row), ws_change_chain_made(array("action" => "update") + $row));');

	if ($ran !== null) {
		pg_assert_same(array(array('type' => 'invoice', 'id' => 90), null, array('type' => 'erp_quote', 'id' => 20)), $ran['out']);
	}
}

// A step taken back while the chain still waited is not told as done.
function test_workspace_change_chain_apply_an_undone_step_is_told_so()
{
	$ran = workspace_change_chain_apply_test_run('
propose(array($order, $visit));
press(1, "step", 1);
db("UPDATE ws_ai_changes SET status = \'undone\' WHERE id = 1");
press(1, "step", 2);
return steps();');

	if ($ran !== null) {
		pg_assert_contains('1 of 2 steps were applied', $ran['told'][0]);
		pg_assert_contains('1. <#order:7> – undone', $ran['told'][0]);
	}
}

// A chain that deletes a record and then works on it could only stop half
// way, with the record in the Recycle Bin.
function test_workspace_change_chain_apply_nothing_on_a_record_an_earlier_step_deletes()
{
	$ran = workspace_change_chain_apply_test_run('
db("INSERT INTO records (id, kind, title, order_id) VALUES (20, \'product\', \'Cup\', 7)");
$bin = array("type" => "product", "action" => "delete", "id" => 20);
$name = array("type" => "product", "id" => 20, "fields" => array("short_description" => "Mug"));
return array(propose(array($bin, $name)), propose(array($name, $bin)));');

	if ($ran !== null) {
		pg_assert_true(is_string($ran['out'][0]), 'refused as it is proposed');
		pg_assert_contains('chain[1]', $ran['out'][0]);
		pg_assert_same(array(1, 2), $ran['out'][1], 'the other way round it can be done');
	}
}

// What the assistant said of a step when it proposed it holds for the record
// as it was: it is not shown any more once the step stopped at a changed one.
function test_workspace_change_chain_apply_a_moved_step_drops_the_old_reason()
{
	$ran = workspace_change_chain_apply_test_run('
propose(array(array("type" => "order", "id" => 7, "fields" => array("place" => "Hall")), $visit));
$GLOBALS["cards"] = function ($ids) {
	return array($ids[0] => array_map(function ($row) {
		return array("id" => (int) $row["id"], "type" => $row["record_type"], "type_label" => "Order", "action" => $row["action"], "action_label" => "", "record_html" => "A", "record_label" => "", "fields" => array(), "reason" => "Moves it from the Shop.", "warning" => "", "hidden" => false, "error" => $row["error"]);
	}, db_items("SELECT * FROM ws_ai_changes ORDER BY id")));
};
$said = function () { return array_column(ws_change_chain_card(array("id" => 1, "role" => 0), 1)["steps"], "reason"); };
$before = $said();
alter(7, "place", "Yard");
press(1, "step", 1, array("sure"));
$stopped = array(steps()[1], $said());
db("UPDATE ws_ai_changes SET status = \'pending\' WHERE id = 1");
return array($before, $stopped, $said());');

	if ($ran !== null) {
		$both = array('Moves it from the Shop.', 'Moves it from the Shop.');
		$one = array('', 'Moves it from the Shop.');
		pg_assert_same(array($both, array('stale', $one), $one), $ran['out']);
	}
}
