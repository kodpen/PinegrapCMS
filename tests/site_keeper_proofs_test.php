<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a job of the flow box "Complete with an assistant" keeps to when
 * nobody is signed in and whatever its model answers: with every area at
 * "Applies" it still changes no order, person, setting or flow, and a record
 * is known to it by being read, not by being named in a text it read
 * (docs/memory/workspace/site-keeper-proofs.md).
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
require_once(__DIR__ . '/helpers/function_text.php');

// The level the widest box gives one action of a kind: every area at
// "Applies", both switches of "Changes that cannot be undone" on, a person
// who may do everything.
function _site_keeper_proofs_level($type, $action)
{
	$areas = array_fill_keys(array_keys(ws_assist_area_rows()), 'apply');

	return ws_assist_gate_answer(array('may_read' => true, 'may_change' => true, 'kind_level' => ws_assist_area_level($areas, $type, 'read'),
		'action_level' => ws_assist_area_level($areas, $type, $action), 'inside' => true, 'ceiling' => 'apply', 'action' => $action,
		'tier' => 3, 'tier3_box' => true, 'tier3_site' => true));
}

function test_site_keeper_proofs_widest_box_leaves_these_alone()
{
	$kinds = (array) json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/change_kinds_all.php') . ' 2>&1'), true);

	foreach (array('order', 'user', 'setting', 'flow_state', 'contact', 'mail_state', 'campaign') as $type) {
		pg_assert_true(!empty($kinds[$type]['actions']), $type . ' is a kind of the register');

		foreach ((array) ($kinds[$type]['actions'] ?? array()) as $action) {
			pg_assert_same('read', _site_keeper_proofs_level($type, $action), $type . ' ' . $action);
		}
	}

	pg_assert_same('apply', _site_keeper_proofs_level('page', 'update'), 'the same box does change a page');
}

// The job's own tool with what lies outside it answered here.
function _site_keeper_proofs_job()
{
	if (function_exists('PgTestKeeperProofs\\ws_assist_tool_run')) {
		return;
	}

	$own = '
		class S { public static $text = ""; }

		function ws_assist_job($id) { return array("id" => 1, "actor_id" => 1); }
		function ws_assist_gate() { return "apply"; }
		function ws_assist_log() {}
		function ws_assist_told_keep() {}
		function ws_ai_answer_place() { return array(); }
		function ws_assist_reads_of() { return array(); }
		function ws_assist_memory_note() {}
		function ws_assist_item() { return 1; }
		function ws_assist_tr_read($present) { return $present; }
		function ws_ai_money_record($type, $present) { return $present; }
		function ws_ai_asker() { return array("id" => 1); }
		function ws_ai_record_present($asker, $type, $id) { return array("name" => "Record " . $id, "fields" => array("notes" => S::$text)); }
		function ws_ai_record_noted($present) { return $present; }
		function ws_ai_seen_record(&$state, $type, $id) { \\ws_ai_seen_record($state, $type, $id); }
	';

	eval('namespace PgTestKeeperProofs;' . $own . implode("\n", pg_test_functions_followed(array('ws_assist_tool_run'), $own)));
}

function test_site_keeper_proofs_a_named_record_is_not_a_read_one()
{
	_site_keeper_proofs_job();
	\PgTestKeeperProofs\S::$text = 'See <#product:9> and <#page:4>.';
	$state = array('seen' => array());
	$told = \PgTestKeeperProofs\ws_assist_tool_run(array('assist_job_id' => 1), $state, 'read_record', array('type' => 'product', 'id' => 7));

	pg_assert_same('See <#product:9> and <#page:4>.', $told['fields']['notes'] ?? '', 'the text reached the model');
	pg_assert_same(array('product:7'), $state['seen'], 'only the record that was read may be changed');
}
