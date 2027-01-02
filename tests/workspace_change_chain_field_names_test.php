<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The names of the fields in the steps of a chain of proposed changes: a key
 * that reads as a field the record does not have is refused at every door an
 * assistant proposes through, the name it was told is taken, the answer to
 * the proposal gives each step's fields by the labels of its card, and a
 * card told later does too (includes/workspace/change_fields.php). The doors
 * run as they are written over a database in memory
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

// Runs a scene over product 20 of order 7. $named and $misread are its two
// steps with the Product Name under the name an assistant was told and under
// the key; refused() gives what a door refuses with, and the field.
function pg_test_chain_names($scene)
{
	return pg_test_change_chain(<<<'SCENE'
db("INSERT INTO records (id, kind, title, place, order_id) VALUES (20, 'product', 'Old shirt', 'Text', 7)");
class refused_at_the_door extends Exception { public $field; }
function api_fail_validation($text, $field = null) { $stop = new refused_at_the_door($text); $stop->field = $field; throw $stop; }
function refused($door) { try { $door(); } catch (refused_at_the_door $stop) { return array($stop->getMessage(), $stop->field); } return array('', ''); }
function ws_off_sale_told($rows, $viewer) { return array(); }
function ws_off_sale_proposed_text($rows, $viewer) { return ''; }
function ws_ai_viewer($id) { return empty($GLOBALS['no_viewer']) ? array('id' => (int) $id, 'role' => 0) : null; }
function ws_change_item_show($type, $item, $most, $id) { return ws_change_show($type, $item['name'], is_array($item['to']) ? implode(', ', $item['to']) : $item['to'], $most); }
$first = array('type' => 'order', 'action' => 'update', 'id' => 7, 'fields' => array('title' => 'B'));
$named = array($first, array('type' => 'product', 'action' => 'update', 'id' => 20, 'fields' => array('product_name' => 'New shirt')));
$misread = array($first, array('type' => 'product', 'action' => 'update', 'id' => 20, 'fields' => array('short_description' => 'Soft cotton')));
SCENE
		. "\n" . $scene);
}

// The tools of Pinegrap AI and of a model assistant.
function pg_test_chain_names_tool($scene)
{
	return pg_test_chain_names(<<<'SCENE'
function ws_ai_propose_refusal($row, $state, $type, $action, $id, $field, $value) { $GLOBALS['asked'][] = $field; return ''; }
function ws_change_measures_unsaid($kind, $fields) { return ''; }
function ws_ai_answer_place($row) { return array('alone' => true); }
// The warnings of the cards have their own test (workspace_change_card_warning_test.php).
$GLOBALS['no_viewer'] = true;
take('ai', array('ws_ai_changes_count', 'ws_ai_change_out'));
take('ai_standing', array('ws_ai_standing_id'));
take('ai_change_kinds', array('ws_ai_change_kinds_gate', 'ws_ai_change_kinds_job', 'ws_ai_change_kind_mapped'));
take('ai_chain', array('ws_ai_chain_steps', 'ws_ai_propose_chain'));
take('ai_chain_apart', array('ws_ai_apart_named', 'ws_ai_apart_told'));
$row = array('requested_by' => 1, 'channel_id' => 3);
$tool = function ($chain) use ($row) { $state = array(); $said = ws_ai_propose_chain($row, $state, array('chain' => $chain)); return array($said, $state); };
SCENE
		. "\n" . $scene);
}

function pg_test_chain_names_is_refused($text, $door)
{
	pg_assert_same(0, strpos((string) $text, 'chain[1]: '), $door . ' names the step: ' . $text);
	pg_assert_contains('has no field short_description', $text, $door);
	pg_assert_contains('product_name = "Product Name"', $text, $door . ' names the nearest by its label');
	pg_assert_contains('full_description = "Full Description"', $text, $door);
}

function test_workspace_change_chain_field_names_the_assistants_tool()
{
	$ran = pg_test_chain_names_tool('
$dotted = $misread;
$dotted[1]["fields"] = json_encode(array("product.short_description" => "Soft cotton"));
return array($tool($misread), $tool(json_encode($misread)), $tool($dotted), $tool($named));');

	if ($ran === null) {
		return;
	}

	foreach (array('a list', 'a JSON string', 'fields in a string') as $index => $as) {
		pg_test_chain_names_is_refused($ran['out'][$index][0]['error'] ?? '', 'the tool, the chain as ' . $as);
		pg_assert_same(array(), $ran['out'][$index][1], 'nothing is kept');
	}

	pg_assert_true($ran['out'][3][0]['ok'] ?? false, 'the name it was told is taken');
}

function test_workspace_change_chain_field_names_claudes_answer()
{
	$ran = pg_test_chain_names('
function ws_api_claude_drafts_input($tasks) { return array(); }
function ws_ai_drafts_as_changes($drafts, $id) { return array(); }
function ws_ai_new_names($proposals) { return array(); }
function ws_api_claude_off_sale_note($row, $rows) { }
take("api_proposals", array("ws_api_proposal_sent"));
take("api_claude", array("ws_api_claude_fields_named", "ws_api_claude_place_changes"));
$answer = function ($params) { return refused(function () use ($params) { ws_api_claude_place_changes(array("requested_by" => 1), $params, 0); }); };
return array($answer(array("chain" => $misread)), $answer(array("changes" => array(array("chain" => $misread)))), $answer(array("chain" => $named)));');

	if ($ran === null) {
		return;
	}

	pg_test_chain_names_is_refused($ran['out'][0][0], 'an answer\'s chain');
	pg_assert_same('chain', $ran['out'][0][1]);
	pg_test_chain_names_is_refused($ran['out'][1][0], 'a chain among its changes');
	pg_assert_same('', $ran['out'][2][0]);

	// The answer in a channel asks before it reads its changes.
	require_once(__DIR__ . '/helpers/source_reader.php');
	pg_assert_contains('ws_api_claude_fields_named(ws_api_proposal_sent($params), $row);', pg_test_function_source('ws_api_claude_answer'));
}

function test_workspace_change_chain_field_names_a_connection_and_an_application()
{
	$ran = pg_test_chain_names('
function ws_proposal_agent_parse($agent) { return array("kind" => explode(":", $agent)[0]); }
function api_answer_warnings($lines) { }
function ws_api_proposal_dropped_rates($changes, $rows) { return array(); }
take("api_proposals", array("ws_api_proposal_sent", "ws_api_proposal_rows"));
$propose = function ($chain, $agent) use ($me) { return refused(function () use ($chain, $agent, $me) {
	$GLOBALS["kept"] = ws_api_proposal_rows(ws_api_proposal_sent(array("chain" => $chain)), $me, 3, 0, $agent); }); };
return array($propose($misread, "oauth:1"), $propose($named, "oauth:1"), $propose($misread, "app:1"), $GLOBALS["kept"][1]["fields"][0]);');

	if ($ran === null) {
		return;
	}

	pg_test_chain_names_is_refused($ran['out'][0][0], 'a connection');
	pg_assert_same('chain', $ran['out'][0][1]);
	pg_assert_same('', $ran['out'][1][0]);
	pg_assert_same('', $ran['out'][2][0], 'an application sends the key GET /products gives');
	pg_assert_same(array('name' => 'short_description', 'from' => 'Old shirt', 'to' => 'Soft cotton'), $ran['out'][3]);
}

function test_workspace_change_chain_field_names_a_jobs_route()
{
	$ran = pg_test_chain_names('
class the_gate extends Exception { }
function ws_assist_api_job() { return array("id" => 5, "actor_id" => 1, "channel_id" => 3, "trial" => 0); }
function ws_api_proposal_scopes($sent) { }
function ws_assist_api_targets_stop($job, $sent) { }
function ws_assist_api_error_said($job, $sent, $error) { return $error; }
function ws_assist_api_write_answer($answer) { throw new the_gate(); }
function ws_keeper_outside_is($job) { return false; }
function ws_assist_gate() { return "propose"; }
function ws_contact_values_refusal($row, $text, $sent) { return $text; }
take("api_proposals", array("ws_api_proposal_sent"));
take("api_assist_jobs", array("ws_assist_api_changes_propose"));
$propose = function ($chain) { try { return refused(function () use ($chain) { ws_assist_api_changes_propose(array("id" => 5, "chain" => $chain)); }); } catch (the_gate $went) { return array("the gate", ""); } };
return array($propose($misread), $propose($named), $propose(array($misread[0])));');

	if ($ran === null) {
		return;
	}

	pg_test_chain_names_is_refused($ran['out'][0][0], 'a job\'s route');
	pg_assert_same('chain', $ran['out'][0][1]);
	pg_assert_same('the gate', $ran['out'][1][0]);
	pg_assert_same('chain', $ran['out'][2][1], 'any other refusal of a chain is laid to it too');
}

function test_workspace_change_chain_field_names_an_mcp_agents_job()
{
	$ran = pg_test_chain_names('
function ws_assist_log($id, $kind, $more = array()) { $GLOBALS["said"] = $more["error"] ?? ""; }
function ws_assist_changes_cap($max, $made) { return 10; }
function ws_assist_api_write_answer($answer) { return $answer; }
function ws_assist_gate() { return "propose"; }
define("WS_ASSIST_CHANGES_DEFAULT", 10);
take("assist_agents", array("ws_assist_mcp_store"));
$store = function ($chain) { $keep = ws_assist_mcp_store(array("id" => 1, "channel_id" => 3, "requested_by" => 1), array("id" => 5, "channel_id" => 3, "message_id" => 9, "config" => "{}"), array("id" => 1), array(array("chain" => $chain)));
	if ($keep) { $keep(); }
	return (int) db_value("SELECT COUNT(*) FROM ws_ai_changes"); };
db("ALTER TABLE ws_ai_changes ADD COLUMN here INT");
return array($store($misread), $GLOBALS["said"], $store($named));');

	if ($ran === null) {
		return;
	}

	pg_assert_same(0, $ran['out'][0], 'nothing is kept');
	pg_test_chain_names_is_refused($ran['out'][1], 'an MCP agent\'s answer');
	pg_assert_same(2, $ran['out'][2]);
}

// product_name reaches the Product Name in a step on a record that is there
// and in one on a record an earlier step makes.
function test_workspace_change_chain_field_names_the_told_name_is_written()
{
	$ran = pg_test_chain_names('
$new = array(
	array("type" => "product", "action" => "create", "fields" => array("full_description" => "Text", "order" => 7)),
	array("type" => "product", "action" => "update", "id" => "step:1", "fields" => array("product_name" => "New shirt")),
);
$twice = array($named[1], $named[1]);
$unknown = array($new[0], array("fields" => array("product_title" => "x")) + $new[1]);
$there = propose($named);
$out = array(press($there[0], "step", 1), press($there[0], "step", 2), ws_change_record("product", 20)["title"]);
$made = propose($new);
$out = array_merge($out, array(is_array($made) ? "taken" : $made, press($made[0], "step", 1), press($made[0], "step", 2), db_value("SELECT title FROM records WHERE kind = \'product\' ORDER BY id DESC LIMIT 1")));
return array_merge($out, array(propose($unknown), propose(array(array("fields" => array("product_name" => "C")) + $named[1], array("fields" => array("product_name" => "D")) + $named[1]))));');

	if ($ran === null) {
		return;
	}

	pg_assert_same('New shirt', $ran['out'][2]);
	pg_assert_same('taken', $ran['out'][3], 'on a record a step makes');
	pg_assert_same('ok', $ran['out'][5][0]);
	pg_assert_same('New shirt', $ran['out'][6]);
	pg_assert_contains('has no field product_title. The nearest are: product_name = "Product Name"', $ran['out'][7], 'refused as a single change is');
	pg_assert_contains('Step 1 already changes product_name of this record', $ran['out'][8]);
}

function test_workspace_change_chain_field_names_the_proposal_tells_each_step()
{
	$ran = pg_test_chain_names_tool('
$made = array(
	array("type" => "product", "action" => "create", "fields" => array("product_name" => "Shirt", "order" => 7)),
	array("type" => "product", "action" => "update", "id" => "step:1", "fields" => array("full_description" => "Text")),
);
take("api_resources", array("ws_api_change_field_present"));
$price = array("money", 0, "Unit Price", "price");
return array($tool($named)[0], $GLOBALS["asked"], $tool($made)[0],
	ws_api_change_field_present("product", "price", $price, "update", array("name" => "price", "from" => null, "to" => 5))["from_shown"],
	ws_api_change_field_present("product", "price", $price, "update", array("name" => "price", "from" => 0, "to" => 5))["from_shown"]);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(
		array('type' => 'order', 'action' => 'update', 'id' => 7, 'fields' => array(array('field' => 'title', 'label' => 'Title', 'from' => 'A', 'to' => 'B'))),
		array('type' => 'product', 'action' => 'update', 'id' => 20, 'fields' => array(array('field' => 'product_name', 'label' => 'Product Name', 'from' => 'Old shirt', 'to' => 'New shirt'))),
	), $ran['out'][0]['card'] ?? null);
	pg_assert_contains('name each field by its label', $ran['out'][0]['words'] ?? '');
	pg_assert_same(array('title', 'short_description'), $ran['out'][1], 'the checks of a step ask by the key, as those of a single change');
	pg_assert_same(array(array('field' => 'full_description', 'label' => 'Full Description', 'to' => 'Text')), $ran['out'][2]['card'][1]['fields'] ?? null, 'a record not made yet has no old value');
	pg_assert_same(array(null, '0'), array_slice($ran['out'], 3), 'nor has it over the API, where it read as nought');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(__DIR__ . '/helpers/source_reader.php');
	pg_assert_contains("isset(\$item['from'])) || (\$action === 'delete'), \$action !== 'delete')", pg_test_function_source('ws_changes_map'), 'nor on its card');
}

// A card told in a later turn, or read back: a step of a chain is a row like
// any other.
function test_workspace_change_chain_field_names_a_card_told_later()
{
	$ran = pg_test_chain_names('
function ws_talk_cut($text, $most, $flat = false) { return $text; }
// No field of the scene is an amount.
function ws_ai_money_card($type, $fields) { return $fields; }
function ws_ai_money_card_value($value) { $value = is_array($value) ? ($value["to"] ?? $value) : $value; return is_scalar($value) ? (string) $value : (string) json_encode($value); }
take("ai_cards", array("ws_ai_card_view", "ws_ai_card_change_whole"));
take("assistant_talk_told", array("ws_talk_card"));
take("bulk_work_told", array("ws_bulk_card_told_lines"));
$ids = propose($named);
$out = array();
foreach ($ids as $id) {
	$row = db_item("SELECT * FROM ws_ai_changes WHERE id = " . $id);
	$out[] = array(ws_talk_card($row)["rows"], ws_ai_card_change_whole($row)["rows"]);
}
$bulk = array("record_type" => "product", "action" => "bulk", "fields" => json_encode(array("field" => "short_description, full_description", "operation" => "set", "value" => "x")));
$out[] = ws_talk_card($bulk)["rows"];
$out[] = ws_talk_card(array("record_type" => "mcp_call", "action" => "run", "fields" => json_encode(array(array("name" => "field", "to" => "short_description")))))["rows"];
return $out;');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(array('Title: B'), array('Title: B')), $ran['out'][0]);
	pg_assert_same(array(array('Product Name: New shirt'), array('Product Name: New shirt')), $ran['out'][1]);
	pg_assert_same(array('field: Product Name, Full Description', 'operation: set', 'value: x'), $ran['out'][2], 'one rule for many records names its fields too');
	pg_assert_same(array('field: short_description'), $ran['out'][3], 'a call of another server\'s tool keeps its own names');
}
