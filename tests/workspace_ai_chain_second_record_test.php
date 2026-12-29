<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A second chain in one answer takes the place of the first: what the model
 * is told went with it, when nothing is said, and the line the person reads
 * for a record that has no card.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/change_chain_scene.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * A scene in which $send(chain) proposes a chain into $state and returns the
 * note, and $gone() the records the answer's words are told of.
 *
 * @param string $scene
 * @return mixed what it returned, null where PHP cannot be started
 */
function workspace_ai_chain_second_ran($scene)
{
	$ran = pg_test_change_chain('
function ws_ai_propose_refusal() { return ""; }
function ws_ai_answer_place($row) { return array("alone" => true); }
function ws_change_item_show($type, $item, $most, $id) { return ws_change_show($type, $item["name"], is_array($item["to"]) ? implode(", ", $item["to"]) : $item["to"], $most); }
function ws_task_whole_sent($viewer, $action, $record, $fields) { return array("error" => "", "fields" => $fields); }
function ws_change_measures_unsaid($kind, $fields) { return ""; }
function ws_ai_mk_fields($fields) { return $fields; }
function ws_off_sale_told($rows, $viewer) { return array(); }
function ws_ai_viewer($id) { return null; }
function ws_ai_apart_told() { return ""; }
function ws_tag_type_keys() { return array("order", "visit", "product", "task"); }
take("ai", array("ws_ai_change_out", "ws_ai_changes_count"));
take("ai_standing", array("ws_ai_standing_id"));
take("ai_change_kinds", array("ws_ai_change_kinds_gate", "ws_ai_change_kinds_job", "ws_ai_change_kind_mapped"));
take("ai_chain");
take("ai_chain_apart", array("ws_ai_apart_named", "ws_ai_apart_cards"));
$row = array("requested_by" => 1, "channel_id" => 3, "task_id" => 0, "assist_job_id" => 0);
$state = array("proposals" => array());
$send = function ($chain) use ($row, &$state) { $told = ws_ai_propose_chain($row, $state, array("chain" => $chain)); return $told["note"] ?? json_encode($told); };
$gone = function () use (&$state) { return array_column(ws_ai_chain_undone($state, $state["proposals"]), "about"); };
$order = function ($id, $fields = array("title" => "B")) { return array("type" => "order", "action" => "update", "id" => $id, "fields" => $fields); };
$visit = function ($id, $title = "Call them") { return array("type" => "visit", "action" => "create", "fields" => array("title" => $title, "order" => $id)); };
' . $scene);

	return $ran['out'] ?? null;
}

// Two orders in one sentence: the call that takes the place says whose.
function test_ai_chain_second_record_is_told()
{
	$out = workspace_ai_chain_second_ran('
$notes = array($send(array($order(7), $visit(7))), $send(array($order(8), $visit(8))));
$at = array($gone(), $state["proposals"]["changes"]["chain"]["chain"][0]["id"]);
$again = $send(array($order(7), $visit(7)));
return array($notes, $at, $again, $gone());');

	if ($out === null) { return; }

	list($notes, $at, $again, $last) = $out;
	pg_assert_false(strpos($notes[0], 'took the place') !== false, 'the first chain takes nothing');
	pg_assert_contains('took the place of the chain about <#order:7> (order update 7, visit create)', $notes[1], 'a visit of the same title for another order is another visit');
	pg_assert_contains('has no card now', $notes[1]);
	pg_assert_contains('do not send it again in this answer', $notes[1]);
	pg_assert_same(array(array('order:7'), 8), $at);
	pg_assert_contains('the chain about <#order:8>', $again);
	pg_assert_false(strpos($again, '<#order:7>') !== false, 'its chain stands again');
	pg_assert_same(array('order:8'), $last);
}

// Each record that has no card is told, not only the last one.
function test_ai_chain_second_record_names_all_that_went()
{
	$out = workspace_ai_chain_second_ran('
$send(array($order(7), $visit(7)));
$send(array($order(8), $visit(8)));
$note = $send(array($order(9, array("status" => "complete")), $visit(9)));
return array($note, $gone());');

	if ($out === null) { return; }

	pg_assert_contains('<#order:7>', $out[0]);
	pg_assert_contains('<#order:8>', $out[0]);
	pg_assert_same(array('order:7', 'order:8'), $out[1]);
}

// The same record sent again: nothing is lost, nothing is said.
function test_ai_chain_second_record_same_record()
{
	$out = workspace_ai_chain_second_ran('
$first = array($order(7), $visit(7));
$ran = function ($then, $before = null) use (&$state, $send, $gone, $first) { $state = array("proposals" => array()); $send($before ?: $first); return array($send($then), $gone()); };
$note = array("type" => "note", "action" => "create", "fields" => array("title" => "N", "visit" => "step:2"));
return array(
	"again" => $ran($first),
	"one more" => $ran(array($order(7), $visit(7), $note)),
	"another value" => $ran(array($order(7, array("title" => "C")), $visit(7))),
	"another name" => $ran(array($order(7), $visit(7, "Ring them"))),
	"another order" => $ran(array($visit(7), $order(7))),
	"a step on it" => $ran(array($visit(7), $order(7), array("fields" => array("title" => "N", "visit" => "step:1")) + $note), array($order(7), $visit(7), $note)),
	"left out" => $ran(array($order(7), array("fields" => array("title" => "C", "order" => 7)) + $visit(7)), array($order(7, array("title" => "B", "place" => "Hall")), $visit(7))),
);');

	if ($out === null) { return; }

	list($left_out, $gone) = $out['left out'];
	unset($out['left out']);

	foreach ($out as $name => $one) {
		pg_assert_contains('Proposed, not done', $one[0], $name);
		pg_assert_false((strpos($one[0], 'took the place') !== false) || (strpos($one[0], 'leaves out') !== false), $name . ': ' . $one[0]);
		pg_assert_same(array(), $one[1], $name);
	}

	pg_assert_contains('leaves out of the one before it: order update 7 (place)', $left_out, 'a field no later step sets');
	pg_assert_same(array(), $gone, 'the record has its card');
}

// A refused chain takes nothing, single cards that do the steps end the word,
// and a chain about a new record is told by its kind.
function test_ai_chain_second_record_cards_and_new_records()
{
	$out = workspace_ai_chain_second_ran('
$send(array($order(7), $order(7, array("place" => "Hall"))));
$refused = $send(array($order(7), $order(8)));
$none = array($gone(), $state["chain_gone"] ?? array());
$send(array($order(8), $visit(8)));
$told = $gone();
$state["proposals"]["changes"]["order:update:7"] = $order(7, array("title" => "B", "place" => "Hall")) + array("product_ids" => array(), "reason" => "");
$carded = $gone();
$state = array("proposals" => array());
$product = function ($name) { return array("type" => "product", "action" => "create", "fields" => array("short_description" => $name)); };
$send(array($product("Mug"), array("type" => "note", "action" => "create", "fields" => array("title" => "About <#product:3>"))));
$send(array($visit(7), $order(7)));
$old = array("proposals" => array("changes" => array("chain" => array("type" => "order", "action" => "chain", "chain" => array($order(7), $visit(7))))));
$state = $old;
$kept = $send(array($order(8), $visit(8)));
return array($refused, $none, $told, $carded, $kept);');

	if ($out === null) { return; }

	pg_assert_contains('error', $out[0]);
	pg_assert_same(array(array(), array()), $out[1], 'a refused chain takes nothing');
	pg_assert_same(array('order:7'), $out[2]);
	pg_assert_same(array(), $out[3], 'a card of its own does all of it');
	pg_assert_contains('the chain about <#order:7>', $out[4], 'a request begun before its record was kept');
}

// What the person reads, and what the model is told of the words.
function test_ai_chain_second_record_line()
{
	$settled = array('proposals' => array(), 'cards' => 1, 'left' => array(), 'twins' => 0, 'gone' => array(array('about' => 'order:7', 'steps' => array(array('type' => 'order', 'action' => 'ship', 'id' => 7, 'fields' => array())))));
	$line = lang(array('string' => 'The steps for {var:1} are not proposed yet: an answer holds one set of steps applied in order. Ask for them in your next message.', 'vars' => '<#order:7>'));

	pg_assert_same($line, ws_ai_new_line(2, $settled, false, 0), 'the line with the record in place of the one without');
	pg_assert_same($line, ws_ai_new_line(null, $settled, false, 0), 'also when the answer gave no count');
	pg_assert_same('', ws_ai_new_line(1, array('gone' => array()) + $settled, false, 0));
	pg_assert_contains('<#order:7>', ws_ai_new_told(2, $settled, false), 'the model is not sent to propose it again');
	pg_assert_same('', ws_ai_new_told(1, $settled, false), 'it was told when the chain went');
	pg_assert_contains('<#order:7>', ws_ai_new_final_told($settled, false));

	$labels = ws_change_types();
	pg_assert_same((string) $labels['product']['label'], ws_ai_chain_about_said(array('about' => 'step:1', 'steps' => array(array('type' => 'product', 'action' => 'create', 'fields' => array('name' => 'Secret mug'))))), 'a new record by its kind, never its name');
	pg_assert_contains("'gone' => ", pg_test_function_source('ws_ai_new_settle'));
}
