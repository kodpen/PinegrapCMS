<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Putting a product on sale and switching an offer are asked of a person
 * (ws_change_asks_always()): every place that applies an assistant's change
 * with nobody pressing reads the one answer, the card says Allow and No, and
 * a person's yes can be undone for seven days.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/sale_flag_gate.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

// The two fields with the values that switch them on and off.
function sale_flags_ask_test_fields()
{
	return array(array('product', 'enabled', '1', '0'), array('offer', 'status', 'enabled', 'disabled'));
}

// A proposed change as its row keeps it.
function sale_flags_ask_test_row($type, $fields, $more = array())
{
	$list = array();

	foreach ($fields as $name => $values) {
		$list[] = array('name' => $name, 'from' => $values[0], 'to' => $values[1]);
	}

	return $more + array(
		'id' => 5, 'record_type' => $type, 'action' => 'update', 'record_id' => 7, 'requested_by' => 3, 'channel_id' => 2, 'task_id' => 0,
		'message_id' => 9, 'fields' => json_encode($list), 'status' => 'pending', 'applied_by_kind' => 'user', 'decided_at' => 0,
	);
}

// Many records changed at once, as its row keeps it.
function sale_flags_ask_test_bulk($type, $field, $to, $more = array())
{
	return $more + sale_flags_ask_test_row($type, array(), array('action' => 'bulk', 'record_id' => 0,
		'fields' => json_encode(array('action' => 'update', 'field' => $field, 'to' => $to, 'ids' => array(7, 8)))));
}

// The rows that ask, by a name for the message.
function sale_flags_ask_test_asking()
{
	$out = array();

	foreach (sale_flags_ask_test_fields() as $one) {
		list($type, $field, $on, $off) = $one;
		$other = ($type === 'product') ? array('short_description' => array('Mug', 'Cup')) : array('description' => array('Ten', 'Twenty'));

		$out[$type . ' on'] = sale_flags_ask_test_row($type, array($field => array($off, $on)));
		$out[$type . ' off'] = sale_flags_ask_test_row($type, array($field => array($on, $off)));
		$out[$type . ' among others'] = sale_flags_ask_test_row($type, $other + array($field => array($off, $on)));
		$out[$type . ' many on'] = sale_flags_ask_test_bulk($type, $field, $on);
		$out[$type . ' many off'] = sale_flags_ask_test_bulk($type, $field, $off);
	}

	$out['a new product on sale'] = sale_flags_ask_test_row('product', array('name' => array('', 'MUG'), 'enabled' => array('', '1')), array('action' => 'create', 'record_id' => 0));
	$out['a group with its products'] = sale_flags_ask_test_row('product_group', array('enabled' => array('0', '1')));

	return $out;
}

/**
 * The real functions that apply and undo a change, over one record held in
 * memory: the queries they make are kept and answer that nothing was
 * written, which ends an apply right after it took the proposal.
 */
function sale_flags_ask_test_run($call, $row, $may = true)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$code = 'namespace PgTestSaleFlags; class db { public static $con = null; public static $row = array(); public static $may = true; public static $ran = array(); }'
			. 'function db($sql) { db::$ran[] = $sql; return true; }'
			. 'function db_item($sql) { return db::$row; }'
			. 'function mysqli_affected_rows($con) { return 0; }'
			. 'function ws_changes_ready() { return true; }'
			. 'function ws_agent_undo_ready() { return true; }'
			. 'function ws_change_allowed($viewer, $type, $id = 0) { return db::$may; }'
			. 'function ws_change_erp_readonly_refusal($viewer, $type) { return ""; }'
			. 'function ws_change_proposer($change) { return ""; } function ws_change_maker($change) { return "Claude"; }'
			. 'function ws_assist_decide($viewer, $id, $decision) { return null; }'
			. 'function ws_assist_decide_check($viewer, $change, $decision) { return null; }'
			. 'function ws_assist_rn_apply_refusal($change) { return ""; }'
			. 'function ws_channel($id) { return array("id" => (int) $id, "kind" => "channel"); }'
			. 'function ws_can_post_channel($viewer, $channel) { return true; }'
			. 'function ws_change_place_open($viewer, $change) { return true; }'
			. 'function ws_change_new_resolve($change) { return array("ok" => true, "error" => "", "fields" => $change["fields"]); }'
			. 'function ws_ai_voice_change($change) { }'
			. 'function ws_ai_proposed($change) { return true; }';

		foreach (array('ws_change_apply', 'ws_change_apply_check', 'ws_agent_change_undo', 'ws_agent_change_undo_check') as $function) {
			$code .= "\n" . pg_test_function_source($function);
		}

		eval($code);
	}

	\PgTestSaleFlags\db::$row = $row;
	\PgTestSaleFlags\db::$may = $may;
	\PgTestSaleFlags\db::$ran = array();

	$done = $call();
	$done['wrote'] = implode("\n", \PgTestSaleFlags\db::$ran);

	return $done;
}

function sale_flags_ask_test_apply($row, $by = false, $may = true)
{
	return sale_flags_ask_test_run(function () use ($by) {
		return \PgTestSaleFlags\ws_change_apply(array('id' => 3), 5, $by);
	}, $row, $may);
}

function sale_flags_ask_test_undo($row, $may = true)
{
	return sale_flags_ask_test_run(function () {
		return \PgTestSaleFlags\ws_agent_change_undo(array('id' => 3), 5);
	}, $row, $may);
}

// The one answer: on and off, alone, among others, in many records at once.
function test_sale_flags_ask_one_answer()
{
	$types = ws_change_types();

	foreach (sale_flags_ask_test_asking() as $what => $row) {
		pg_assert_true(ws_change_row_asks_always($row, $types), $what . ' asks');
	}

	foreach (array('product' => 'short_description', 'offer' => 'description', 'contact' => 'nickname') as $type => $field) {
		pg_assert_false(ws_change_row_asks_always(sale_flags_ask_test_row($type, array($field => array('a', 'b'))), $types), $type . ' ' . $field . ' does not');
	}

	pg_assert_false(ws_change_row_asks_always(sale_flags_ask_test_bulk('product', 'short_description', 'Cup'), $types), 'nor many texts');

	// What cannot be read, and a kind nobody knows, ask.
	pg_assert_true(ws_change_row_asks_always(sale_flags_ask_test_row('product', array(), array('fields' => 'broken')), $types));
	pg_assert_true(ws_change_asks_always('nothing', 'update', array('name'), $types));

	// Every field that asks is a field of its kind.
	foreach ($types as $type => $kind) {
		foreach (ws_change_asks_fields($type, $types) as $field) {
			pg_assert_true(isset($kind['fields'][$field]), $type . ' has ' . $field);
		}
	}
}

// Asked, and still one that goes back: the tier says the second.
function test_sale_flags_ask_keep_their_tier()
{
	$types = ws_change_types();

	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('product', 'update', array('enabled'), $types));
	pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier('offer', 'update', array('status'), $types));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('product', 'update', array('enabled', 'price'), $types), 'with a price it cannot be undone, as before');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_change_tier('order', 'update', array('status'), $types));
}

// An application's tier in a channel, whatever it is, and beside others.
function test_sale_flags_ask_an_applications_tier()
{
	$types = ws_change_types();
	$text = sale_flags_ask_test_row('product', array('short_description' => array('Mug', 'Cup')));

	pg_assert_true(ws_agent_applies_at_once(array($text), WS_TIER_REVERSIBLE, $types), 'a text is applied at once');

	foreach (sale_flags_ask_test_asking() as $what => $row) {
		foreach (array(WS_TIER_REVERSIBLE, WS_TIER_IRREVERSIBLE) as $tier) {
			pg_assert_false(ws_agent_applies_at_once(array($row), $tier, $types), $what . ' at tier ' . $tier);
			pg_assert_false(ws_agent_applies_at_once(array($text, $row), $tier, $types), $what . ' beside a text at tier ' . $tier);
		}
	}
}

// A talk's leave "For this job".
function test_sale_flags_ask_a_leave()
{
	$types = ws_change_types();

	pg_assert_true(ws_talk_leave_row_may(sale_flags_ask_test_row('product', array('short_description' => array('Mug', 'Cup'))), $types));

	foreach (sale_flags_ask_test_asking() as $what => $row) {
		pg_assert_false(ws_talk_leave_row_may($row, $types), $what);
	}
}

// An assistant's job in a flow, and "Approve all" on its card.
function test_sale_flags_ask_a_job()
{
	$types = ws_change_types();

	pg_assert_contains("\$facts['person'] || (\$change && !\$makes && ws_change_asks_always(\$type, \$action, (array) \$fields, \$types)\n        && empty(\$job['as_allowed']) && !ws_assist_gate_standing(\$job, \$type, \$action, \$id, (array) \$fields))", pg_test_function_source('ws_assist_gate'));
	pg_assert_contains('ws_change_row_asks_always($change)', pg_test_function_source('ws_assist_rn_apply_refusal'));

	$facts = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply', 'inside' => true, 'ceiling' => 'apply',
		'action' => 'update', 'tier' => WS_TIER_REVERSIBLE, 'tier3_box' => true, 'tier3_site' => true, 'hours_open' => true, 'publishes' => false, 'may_publish' => true, 'person' => false);

	pg_assert_same('apply', ws_assist_gate_answer($facts));
	pg_assert_same('propose', ws_assist_gate_answer(array('person' => true) + $facts), 'proposed for a person');

	$rows = array_values(sale_flags_ask_test_asking());
	$text = sale_flags_ask_test_row('product', array('short_description' => array('Mug', 'Cup')), array('id' => 6));
	pg_assert_same(array($text), ws_assist_decide_all_takes(array_merge($rows, array($text)), $types), 'Approve all takes the text alone');
	pg_assert_contains('2 to be answered on their own row.', ws_assist_decide_all_text(true, 1, 0, 0, 0, 2));
}

// A kind that only a person presses: "Approve all" leaves it on its row.
function test_sale_flags_ask_approve_all_leaves_what_only_a_person_presses()
{
	$types = array('keeper_rhythm' => array('person_only' => true, 'fields' => array()), 'task' => array('fields' => array()));
	$rows = array(array('record_type' => 'keeper_rhythm', 'action' => 'update', 'fields' => '[]'), array('record_type' => 'task', 'action' => 'update', 'fields' => '[]'));

	pg_assert_same(array($rows[1]), ws_assist_decide_all_takes($rows, $types));
}

// Where a change is written: nothing without a press, whatever led there,
// a row that waited since before and a job already running among them.
function test_sale_flags_ask_where_a_change_is_applied()
{
	foreach (sale_flags_ask_test_asking() as $what => $row) {
		foreach (array('app', 'assist') as $by) {
			$done = sale_flags_ask_test_apply($row, $by);
			pg_assert_false($done['ok'], $what . ' by ' . $by);
			pg_assert_same('Only a person applies this change, with the button on its card.', $done['error'], $what . ' by ' . $by);
			pg_assert_same('', $done['wrote'], $what . ' by ' . $by . ' writes nothing');
		}

		pg_assert_contains("SET status = 'applying'", sale_flags_ask_test_apply($row)['wrote'], $what . ' is taken when a person presses');
	}

	$text = sale_flags_ask_test_row('product', array('short_description' => array('Mug', 'Cup')));
	pg_assert_contains("SET status = 'applying'", sale_flags_ask_test_apply($text, 'app')['wrote'], 'a text is still applied at once');
}

// Somebody who may not change the record, and one who lost the right
// between the question and the press.
function test_sale_flags_ask_the_right_is_read_at_the_press()
{
	foreach (sale_flags_ask_test_asking() as $what => $row) {
		$done = sale_flags_ask_test_apply($row, false, false);
		pg_assert_same('You may not change a record of this kind.', $done['error'], $what);
		pg_assert_same('', $done['wrote'], $what . ' writes nothing');
	}

	$row = sale_flags_ask_test_asking()['product on'];
	$done = sale_flags_ask_test_apply(array('requested_by' => 4) + $row);
	pg_assert_same('Only the person who asked Pinegrap AI can apply this change.', $done['error']);
	pg_assert_same('', $done['wrote']);
}

// A person's own yes goes back for seven days, by who may change the record.
function test_sale_flags_ask_undo_for_seven_days()
{
	$types = ws_change_types();
	$now = time();
	$asking = sale_flags_ask_test_asking();

	foreach (array('product on', 'product off', 'product among others', 'offer on', 'offer off', 'offer among others') as $what) {
		$row = array('status' => 'applied', 'decided_at' => $now - WS_AGENT_UNDO_SECONDS + 60) + $asking[$what];
		pg_assert_true(ws_agent_undo_open($row, $now, $types), $what . ' within seven days');
		pg_assert_contains("SET status = 'undone'", sale_flags_ask_test_undo($row)['wrote'], $what . ' is taken back');

		$refused = sale_flags_ask_test_undo($row, false);
		pg_assert_same('You may not change a record of this kind.', $refused['error'], $what . ' without the right');
		pg_assert_same('', $refused['wrote']);

		$late = array('decided_at' => $now - WS_AGENT_UNDO_SECONDS - 60) + $row;
		pg_assert_false(ws_agent_undo_open($late, $now, $types), $what . ' after seven days');
		pg_assert_same('', sale_flags_ask_test_undo($late)['wrote'], $what . ' after seven days writes nothing');
	}

	$reverse = ws_agent_undo_reverse($asking['product off'], $types);
	pg_assert_same(array(array('name' => 'enabled', 'from' => '0', 'to' => '1')), $reverse['fields'], 'back on sale');

	// The claim names this kind, and no other person's yes opens.
	pg_assert_contains("OR record_type = 'offer'", sale_flags_ask_test_undo(array('status' => 'applied', 'decided_at' => $now) + $asking['offer on'])['wrote']);
	$text = sale_flags_ask_test_row('product', array('short_description' => array('Mug', 'Cup')), array('status' => 'applied', 'decided_at' => $now));
	pg_assert_false(ws_agent_undo_open($text, $now, $types), 'a text a person applied, as before');

	foreach (array('product many on', 'offer many off', 'a new product on sale', 'a group with its products') as $what) {
		pg_assert_false(ws_agent_undo_open(array('status' => 'applied', 'decided_at' => $now) + $asking[$what], $now, $types), $what . ' has no Undo');
	}

	// With a price beside it nothing is written back.
	$price = sale_flags_ask_test_row('product', array('enabled' => array('0', '1'), 'price' => array('100', '200')), array('status' => 'applied', 'decided_at' => $now));
	pg_assert_same('This change can no longer be undone.', sale_flags_ask_test_undo($price)['error']);
}

// The kinds that may ever have a standing permission: these two, and none
// has one.
function test_sale_flags_ask_standing_register()
{
	$types = ws_change_types();
	pg_assert_same(array('product' => array('enabled'), 'offer' => array('status')), ws_change_standing_kinds());

	foreach (ws_change_standing_kinds() as $type => $fields) {
		pg_assert_same($fields, ws_change_asks_fields($type, $types), $type . ' is asked');

		foreach ($fields as $field) {
			pg_assert_same(WS_TIER_REVERSIBLE, ws_change_tier($type, 'update', array($field), $types), $type . ' goes back');
			pg_assert_false(ws_change_standing_permission(sale_flags_ask_test_row($type, array($field => array('a', 'b')))), $type . ' has none');
		}
	}
}

// The card: Allow and No on this change alone, and that it goes back.
function test_sale_flags_ask_card()
{
	pg_assert_same(array('apply' => 'Allow', 'dismiss' => 'No'), ws_change_asks_words());

	$entry = array('id' => 4, 'type' => 'product', 'type_label' => 'Product', 'action' => 'update', 'action_label' => '', 'record_label' => 'Mug', 'status' => 'pending',
		'fields' => array(array('label' => 'On sale', 'from' => 'No', 'to' => 'Yes')), 'can_apply' => true, 'can_dismiss' => true);
	$card = ws_talk_change_card($entry + array('alone' => true, 'takes_back' => true, 'words' => ws_change_asks_words()), '');

	pg_assert_same('Allow', $card['yes']);
	pg_assert_same('No', $card['no']);
	pg_assert_same('Writes the new values to this record. You can undo it for 7 days.', ws_talk_change_does($entry + array('takes_back' => true)));
	pg_assert_true($card['alone'], 'left out of Apply all');

	$plain = ws_talk_change_card($entry, '');
	pg_assert_same('', $plain['yes'] . $plain['no'], 'any other change keeps its words');
	pg_assert_same(array('apply' => 2, 'dismiss' => 2), ws_talk_bulk(array($card, $plain, array('id' => 6) + $plain)), 'Apply all counts the other two');

	$map = pg_test_function_source('ws_changes_map');
	pg_assert_contains('ws_change_row_asks_always($row, $types)', $map);
	pg_assert_contains("'words'        => \$asks ? ws_change_asks_words() : null", $map);

	// Many records at once: the same two answers.
	pg_assert_same(2, substr_count($map, "'words'        => \$asks ? ws_change_asks_words() : null"), 'a record card and a bulk card');
	$many = ws_talk_change_card(array('action' => 'bulk', 'count' => 3, 'bulk' => array('total' => 3)) + $entry + array('words' => ws_change_asks_words()), '');
	pg_assert_same(array('Allow', 'No'), array($many['yes'], $many['no']));
}

// Whether a flow holds such a change, however deep the box is.
function test_sale_flags_ask_a_flow_with_such_a_box()
{
	$types = ws_change_types();
	$graph = function ($config, $kind = 'change') {
		return array('nodes' => array(array('id' => 'n1', 'kind' => 'manual', 'config' => array()), array('id' => 'n2', 'kind' => $kind, 'config' => $config)));
	};

	foreach (sale_flags_ask_test_fields() as $one) {
		foreach (array($one[2], $one[3]) as $value) {
			pg_assert_true(ws_flow_graph_asks($graph(array('record' => $one[0], 'action' => 'update', 'id' => 7, 'fields' => array($one[1] => $value))), $types), $one[0] . ' ' . $value);
		}
	}

	pg_assert_false(ws_flow_graph_asks($graph(array('record' => 'product', 'action' => 'update', 'id' => 7, 'fields' => array('short_description' => 'Cup'))), $types));
	pg_assert_false(ws_flow_graph_asks($graph(array('record' => 'product', 'action' => 'delete', 'id' => 7)), $types), 'a deletion is held by its tier');
	pg_assert_false(strpos(pg_test_function_source('ws_api_flow_runs_start'), 'ws_flow_graph_asks') !== false, 'the start is not refused: the box asks');

	// Flow 1 starts flow 2 and the scheduled action 5, which starts 6.
	$box = array('type' => 'change', 'record' => 'offer', 'action' => 'update', 'fields' => array('status' => 'disabled'));
	$world = array(
		'flows'   => array(1 => $graph(array('flow_id' => 2), 'start_flow'), 2 => $graph(array('target_id' => 5), 'start_action'), 3 => $graph(array('flow_id' => 3), 'start_flow')),
		'actions' => array(5 => array('action' => array('type' => 'notify'), 'follow' => array(array('on' => 'done', 'do' => array('type' => 'trigger', 'target_id' => 6)))), 6 => array('action' => $box), 7 => array('action' => array('type' => 'trigger', 'target_id' => 7))),
	);
	$code = 'namespace PgTestSaleFlow; class world { public static $all = array(); }'
		. 'function ws_flow($id) { return isset(world::$all["flows"][$id]) ? array("id" => $id, "version_id" => $id) : null; }'
		. 'function ws_flow_version($id) { return array("id" => $id); }'
		. 'function ws_flow_graph_of($version) { return world::$all["flows"][$version["id"]]; }'
		. 'function ws_flow_unread_turned_on($row) { return (($row["record_id"] === 4) && !empty(\ws_change_row_values($row)["live"])) ? "said" : ""; }'
		. 'function ws_scheduled_action($id) { return world::$all["actions"][$id] ?? null; }';

	foreach (array('ws_flow_graph_asks', 'ws_flow_box_change_asks', 'ws_flow_asks', 'ws_flow_action_asks', 'ws_change_row_asks_always') as $function) {
		$code .= "\n" . pg_test_function_source($function);
	}

	eval($code);
	\PgTestSaleFlow\world::$all = $world;

	pg_assert_true(\PgTestSaleFlow\ws_flow_asks(1, $types), 'through a flow and two scheduled actions');
	pg_assert_false(\PgTestSaleFlow\ws_flow_asks(3, $types), 'a circle ends');
	pg_assert_false(\PgTestSaleFlow\ws_flow_action_asks(7, $types, array()), 'so does one of actions');
	pg_assert_false(\PgTestSaleFlow\ws_flow_asks(99, $types), 'a flow that is not there starts nothing');

	// A proposed start of such a flow is asked too; a pause is not.
	$types += array('flow_state' => array('fields' => array('run' => array('bool'), 'live' => array('bool')), 'actions' => array('update')));
	$start = function ($field, $flow) use ($types) {
		return \PgTestSaleFlow\ws_change_row_asks_always(sale_flags_ask_test_row('flow_state', array($field => array('', '1')), array('record_id' => $flow)), $types);
	};
	pg_assert_true($start('run', 1));
	pg_assert_false($start('run', 3));
	pg_assert_false($start('live', 1));
	pg_assert_true($start('live', 4), 'one that writes an answer nobody reads first');
	pg_assert_false($start('run', 4));
}

// The Site API's own writes: only an assistant's key is stopped.
function test_sale_flags_ask_the_site_api()
{
	pg_assert_true(api_sale_flag_sent(array('enabled' => false), false), 'a change names it, on or off');
	pg_assert_false(api_sale_flag_sent(array('title' => 'Mug'), false));
	pg_assert_true(api_sale_flag_sent(array('enabled' => true), true));
	pg_assert_false(api_sale_flag_sent(array('enabled' => false), true), 'a new record that is off is made');

	pg_assert_contains('return ws_api_is_assistant();', pg_test_function_source('api_sale_flag_assistant'));

	$dir = PG_FUNCTIONS_DIR . '/includes/api/resources/';
	$sources = pg_test_read_source($dir . 'products.php') . pg_test_read_source($dir . 'product_groups.php') . pg_test_read_source($dir . 'offers.php') . pg_test_read_source($dir . 'offers_create.php');

	foreach (array('api_products_create', 'api_products_update', 'api_product_groups_create', 'api_product_groups_update', 'api_product_groups_variant_sets_create',
		'api_offers_update', 'api_offers_create', 'api_offers_duplicate') as $function) {
		pg_assert_true((bool) preg_match('/^function ' . $function . '\(.*?^}/ms', $sources, $found), $function);
		pg_assert_contains('api_sale_flag_stop(', $found[0], $function);
	}

	// An application's key and an OAuth connection do not answer the card.
	pg_assert_contains('ws_change_row_asks_always($change)', pg_test_function_source('ws_api_proposal_decision_gate'));
}

// A graph of boxes, by id: kind and settings.
function sale_flags_ask_test_graph($boxes)
{
	$nodes = array();

	foreach ($boxes as $id => $box) {
		$nodes[] = array('id' => $id, 'kind' => $box[0], 'config' => $box[1] ?? array());
	}

	return array('nodes' => $nodes, 'edges' => array());
}

// Where the number of the record a box changes comes from: a person's typing
// and the run's own event are known, all else asks.
function test_sale_flags_ask_by_where_the_record_number_comes_from()
{
	$graph = sale_flags_ask_test_graph(array(
		'start'  => array('event'),
		'ai'     => array('ai', array('prompt' => 'Which?')),
		'agent'  => array('agent', array('prompt' => 'Which?')),
		'help'   => array('assist', array('instruction' => 'Which?')),
		'post'   => array('write_post', array('prompt' => 'Write')),
		'tool'   => array('mcp', array('arguments' => '{}')),
		'hook'   => array('webhook', array('text' => '')),
		'sheet'  => array('row_get', array('row' => '4')),
		'typed'  => array('constants', array('rows' => array(array('key' => 'product', 'type' => 'number', 'value' => '7')))),
		'read'   => array('record_get', array('record' => 'product', 'id' => '{{trigger.record_id}}')),
		'readai' => array('record_get', array('record' => 'product', 'id' => '{{node.ai.answer}}')),
		'find'   => array('records_find', array('record' => 'product', 'where' => '[{"field":"brand","value":"Kod"}]')),
		'findai' => array('records_find', array('record' => 'product', 'where' => '[{"field":"brand","value":"{{node.ai.answer}}"}]')),
		'each'   => array('for_each', array('mode' => 'list', 'list' => '{{node.find.list}}', 'fields' => array('record_id', 'mpn'))),
		'eachai' => array('for_each', array('mode' => 'list', 'list' => '{{node.findai.list}}', 'fields' => array('record_id'))),
		'sum'    => array('value', array('rule' => 'join', 'a' => '{{node.typed.product}}', 'b' => '')),
		'sumai'  => array('value', array('rule' => 'join', 'a' => '1', 'b' => '{{node.agent.answer}}')),
		'loop'   => array('value', array('rule' => 'join', 'a' => '{{node.loop.value}}', 'b' => '')),
		'done'   => array('change', array('record' => 'product', 'id' => '{{node.each.record_id}}')),
	));

	foreach (array(7, '7', '{{trigger.record_id}}', '{{trigger.record_id|5}}', '{{node.typed.product}}', '{{node.read.record_id}}', '{{node.each.record_id}}', '{{node.sum.value}}', '{{node.done.record_id}}') as $known) {
		pg_assert_true(ws_flow_change_id_known($graph, $known), (string) $known);
	}

	foreach (array('{{node.ai.answer}}', '{{node.agent.answer}}', '{{node.help.record_id}}', '{{node.post.post_id}}', '{{node.tool.result}}', '{{node.hook.body}}', '{{node.sheet.cell_3}}',
		'{{node.readai.record_id}}', '{{node.eachai.record_id}}', '{{node.sumai.value}}', '{{node.loop.value}}', '{{node.gone.record_id}}', '{{node.read.custom_field_1}}', '{{node.each.mpn}}',
		'{{trigger.task_field_4}}', '{{var.product}}', '{{source_result}}', '{{product}}', '', null, array()) as $asks) {
		pg_assert_false(ws_flow_change_id_known($graph, $asks), json_encode($asks));
	}

	// Any other start may bring what an assistant wrote.
	foreach (array('manual', 'web', 'mention', 'row', 'schedule') as $start) {
		pg_assert_false(ws_flow_change_id_known(sale_flags_ask_test_graph(array('start' => array($start))), '{{trigger.record_id}}'), $start);
	}
}

// Who started the run, and which boxes it matters to.
function test_sale_flags_ask_when_an_application_agent_started_the_run()
{
	pg_assert_false(ws_flow_run_by_agent(array()), 'a person, an event');
	pg_assert_false(ws_flow_run_by_agent(array('app_id' => 4, 'agent' => false)), 'the key of an ordinary application');
	pg_assert_true(ws_flow_run_by_agent(array('app_id' => 4, 'agent' => true)));
	pg_assert_true(ws_flow_run_by_agent(array('app_id' => 4)), 'a run from before the mark: it cannot be told');

	pg_assert_contains("\$context['agent'] = ws_flow_run_agent_app(\$app_id);", pg_test_function_source('ws_flow_run_start'));
	pg_assert_contains("\$context['agent'] = ws_flow_run_by_agent(\$source_context);", pg_test_function_source('ws_flow_chain_start'), 'a run it starts carries it on');

	$types = ws_change_types();
	$graph = sale_flags_ask_test_graph(array('start' => array('manual'), 'ai' => array('ai')));

	foreach (sale_flags_ask_test_fields() as $one) {
		foreach (array($one[2], $one[3]) as $value) {
			$box = function ($id, $more = array()) use ($one, $value) {
				return array('id' => 'c', 'kind' => 'change', 'config' => array('record' => $one[0], 'action' => 'update', 'id' => $id, 'fields' => array($one[1] => $value) + $more));
			};

			pg_assert_false(ws_flow_box_asks_person($graph, $box(7), false, $types), 'typed by a person, in a run no agent started');
			pg_assert_true(ws_flow_box_asks_person($graph, $box(7), true, $types));
			pg_assert_true(ws_flow_box_asks_person($graph, $box('{{node.ai.answer}}'), false, $types));
			pg_assert_true(ws_flow_box_asks_person($graph, $box('{{node.ai.answer}}', array('short_description' => 'x')), false, $types), 'beside another field');
		}
	}

	$other = array('id' => 'c', 'kind' => 'change', 'config' => array('record' => 'product', 'action' => 'update', 'id' => '{{node.ai.answer}}', 'fields' => array('short_description' => 'x')));
	pg_assert_false(ws_flow_box_asks_person($graph, $other, true, $types), 'any other field is written as today');
	pg_assert_false(ws_flow_box_asks_person($graph, array('id' => 'p', 'kind' => 'post', 'config' => array()), true, $types));
}

// The box asks where it can and writes nothing where it cannot.
function test_sale_flags_ask_a_flow_box_asks_in_its_channel()
{
	$run = pg_test_function_source('ws_step_run');
	$ask = strpos($run, 'ws_step_person_check(');
	pg_assert_true(($ask !== false) && ($ask < strpos($run, 'ws_flow_retry_wait(')) && ($ask < strpos($run, 'ws_scheduled_do($owner')), 'before anything is written');
	pg_assert_contains('ws_step_person_check(', pg_test_function_source('ws_flow_box_try'));

	$code = 'namespace PgTestSaleStep; function ws_channel($id) { return ((int) $id === 4 || (int) $id === 9) ? array("id" => (int) $id, "name" => "c" . $id) : null; }'
		. 'function ws_change_types() { return \ws_change_types(); }'
		. 'function ws_flow_action_asks($id, $types, $seen) { return $id === 5; }'
		. 'function ws_step_change_ask_check($viewer, $config, $action) { return array("ok" => true, "error" => "", "action" => array("asks" => true, "channel_id" => $config["channel_id"]) + $action); }'
		. pg_test_function_source('ws_step_person_check');
	eval($code);

	$graph = sale_flags_ask_test_graph(array('start' => array('manual'), 'ai' => array('ai')));
	$box = function ($id, $channel = 0) {
		return array('id' => 'c', 'kind' => 'change', 'config' => array('record' => 'product', 'action' => 'update', 'id' => $id, 'fields' => array('enabled' => '1'), 'channel_id' => $channel));
	};
	$check = array('ok' => true, 'error' => '', 'action' => array('record' => 'product', 'id' => 7));
	$owner = array('id' => 1);

	pg_assert_same($check, \PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $box(7), false, 4), 'a typed number is written as today');
	pg_assert_same(4, \PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $box('{{node.ai.answer}}'), false, 4)['action']['channel_id'], 'the channel of the run');
	pg_assert_same(9, \PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $box(7, 9), true, 4)['action']['channel_id'], 'the box\'s own first');

	foreach (array(0, 77) as $none) {
		$refused = \PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $box(7), true, $none);
		pg_assert_false($refused['ok'], 'no channel, nothing written');
		pg_assert_contains('home channel', $refused['error']);
	}

	$asked = array('action' => array('asks' => true, 'channel_id' => 2)) + $check;
	pg_assert_same($asked, \PgTestSaleStep\ws_step_person_check($asked, $owner, $graph, $box(7), true, 4), 'a member\'s box asks already');
	$failed = array('ok' => false, 'error' => 'gone', 'action' => null);
	pg_assert_same($failed, \PgTestSaleStep\ws_step_person_check($failed, $owner, $graph, $box(7), true, 4));

	// A scheduled action has nobody to ask.
	$start = function ($target) { return array('id' => 's', 'kind' => 'start_action', 'config' => array('target_id' => $target)); };
	pg_assert_false(\PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $start(5), true, 4)['ok']);
	pg_assert_true(\PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $start(5), false, 4)['ok']);
	pg_assert_true(\PgTestSaleStep\ws_step_person_check($check, $owner, $graph, $start(6), true, 4)['ok']);
}

// A bulk change of a sale flag is written back by hand, so its card does not
// say that it cannot be undone (change_way_back.php).
function test_sale_flags_ask_a_bulk_card_says_no_lasting_word()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_way_back.php');
	$row = array('record_type' => 'product', 'action' => 'bulk', 'fields' => json_encode(array('type' => 'product', 'field' => 'enabled', 'value' => 1)));

	pg_assert_false(ws_change_no_way_back($row, ws_change_types()));
}

// What is written is the record the person allowed, whatever a value names by then.
function test_sale_flags_ask_a_flow_box_writes_the_record_it_asked_about()
{
	pg_assert_contains("'call'        => array('id' => (int) \$action['id'])", pg_test_function_source('ws_step_change_ask'));

	$node = array('config' => array('id' => '{{node.ai.answer}}', 'record' => 'product'));
	$step = array('result' => json_encode(array('text' => 'x', 'data' => array('call' => array('id' => 12)))));
	pg_assert_same(12, ws_step_change_config_now(array(), $step, $node, array(), array())['id']);
	pg_assert_same(7, ws_step_change_config_now(array(), $step, array('config' => array('id' => 7)), array(), array())['id'], 'a typed number stays');
}
