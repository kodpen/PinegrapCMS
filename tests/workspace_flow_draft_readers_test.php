<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who reads what a flow draft holds (ws_flow_draft_sees(),
 * includes/workspace/flow_draft.php): the person it is proposed to, as far
 * as they reach the flow it is about at the moment of reading; of a flow
 * that is not made yet, that person alone. The card, the API's answer and
 * what an assistant reads back run themselves in a process of their own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * One draft as every door gives it to one reader.
 *
 * Flow 40 is of person 9; $level is how far it is shared with the reader
 * ('' for not). Person 5 is who the draft is proposed to.
 *
 * @param array $case reader, role, level, status, flow (its status), about
 *                    (base, opened, or '' for a flow not made yet), error
 * @return array card, api, read_card (texts), entry
 */
function workspace_flow_draft_readers_read($case)
{
	static $sources = null;

	if ($sources === null) {
		$sources = '';

		foreach (array(
			'flow_draft.php'    => array('ws_flow_draft_about', 'ws_flow_draft_sees', 'ws_flow_draft_change_entry'),
			'flows.php'         => array('ws_flow_access', 'ws_flow_for'),
			'flow_shares.php' => array('ws_flow_access_level', 'ws_flow_access_rank', 'ws_flow_share_gives', 'ws_flow_share_levels'),
			'scheduled.php'     => array('ws_can_schedule'),
			'change_names.php'  => array('ws_change_values_read', 'ws_change_kind_said'),
			'ai_cards.php'      => array('ws_ai_card_read', 'ws_ai_card_told', 'ws_ai_card_change_whole'),
			'api_resources.php' => array('ws_api_change_present', 'ws_api_change_record_present', 'ws_api_change_task_id', 'ws_api_change_fields_present'),
		) as $file => $names) {
			$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

			foreach ($names as $name) {
				pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
				$sources .= ($match[0] ?? '') . "\n";
			}
		}
	}

	$case += array('reader' => 5, 'role' => 2, 'level' => '', 'status' => 'pending', 'flow' => 'draft', 'about' => 'base', 'error' => '');

	$world = <<<'PHP'
require $pg_dir . '/includes/fn/site_keeper_number.php';
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function db_item($sql) { return $GLOBALS['row']; }
function api_time($at) { return null; }
function ws_scheduled_ready() { return true; }
function ws_flow_member($viewer) { return false; }
function ws_flow_channel_readable($viewer, $id) { return false; }
function ws_flow_converted($id) { return false; }
function ws_flow_share_reach($viewer, $flow) { return array('person' => ((int) $viewer['id'] === 5) ? $GLOBALS['case']['level'] : '', 'channel' => false); }
function ws_flow($id) { return ((int) $id === 40) ? array('id' => 40, 'owner_id' => 9, 'channel_id' => 0, 'status' => $GLOBALS['case']['flow']) : null; }
function ws_flow_graph_normalize($graph) { return $graph; }
function ws_flow_draft_outline($viewer, $graph, $patch = null) { return array('lines' => array(array('name' => 'patch_0', 'label' => 'Adds', 'text' => 'Boxwords')), 'problems' => array('Problemwords')); }
function ws_time_label($at) { return ''; }
function ws_change_types() { return array(); }
function ws_change_agent_key($agent) { return $agent; }
function ws_api_person_ref($id, $people) { return null; }
function ws_change_decision_numbered() { return false; }
function ws_channel_floor($id) { return 0; }
function ws_ai_card_handle_parse($handle) { return array('letter' => 'c', 'id' => 1, 'n' => 0); }
function ws_ai_card_in_talk() { return true; }
function ws_ai_card_view($handle, $kind, $title, $state, $text, $rows) { return array('title' => $title, 'state' => $state, 'text' => $text, 'rows' => $rows); }
$draft = array('data' => array('name' => 'Namewords', 'graph' => array('nodes' => array())), 'notes' => array('Reasonwords'));
if ($case['about'] === 'base') { $draft += array('base' => array('flow_id' => 40), 'patch' => array(array('op' => 'add'))); }
if ($case['about'] === 'opened') { $draft += array('flow_id' => 40); }
$row = array('id' => 1, 'request_id' => 0, 'channel_id' => 11, 'message_id' => 61, 'task_id' => 0, 'requested_by' => 5, 'record_type' => 'flow', 'action' => 'draft', 'record_id' => 0, 'fields' => '[]',
	'reason' => '', 'snapshot' => json_encode($draft), 'status' => $case['status'], 'error' => $case['error'], 'decided_by' => 0, 'decided_at' => 0, 'decision_message_id' => 0, 'created_at' => 0);
$viewer = array('id' => $case['reader'], 'role' => $case['role'], 'member' => true);
$entry = ws_flow_draft_change_entry($viewer, $row, array(), true);
echo json_encode(array('entry' => $entry, 'card' => json_encode($entry), 'api' => json_encode(ws_api_change_present($row, $entry, array())),
	'read_card' => ($case['reader'] === 5) ? json_encode(ws_ai_card_read($viewer, array('id' => 11), 'c1')) : ''));
PHP;

	$read = pg_test_php_run("define('PG_FUNCTIONS_DIR', " . var_export(PG_FUNCTIONS_DIR, true) . ");\n\$case = " . var_export($case, true) . ";\n" . $sources . $world);
	pg_assert_true(isset($read['card']), 'the run answers: ' . json_encode($read));

	return isset($read['card']) ? $read : array('entry' => array(), 'card' => '', 'api' => '', 'read_card' => '');
}

/** The values a draft holds; none may be on a closed one. */
function workspace_flow_draft_readers_words($text)
{
	preg_match_all('/(?:Name|Box|Reason|Problem|Refusal)words/', $text, $match);

	return array_values(array_unique($match[0]));
}

/** Asserts that every door tells kind and number and nothing else. */
function workspace_flow_draft_readers_closed($read, $label, $about)
{
	foreach (array('card', 'api', 'read_card') as $door) {
		pg_assert_same(array(), workspace_flow_draft_readers_words($read[$door]), $about . ', ' . $door);
		pg_assert_contains('#40', $read[$door], $about . ', ' . $door . ': its number');
	}

	$entry = $read['entry'];
	pg_assert_same(array($label, true, array(), '', false, 0, null, false), array($entry['record_label'], $entry['hidden'], $entry['fields'], $entry['reason'], $entry['window'], $entry['flow_id'], $entry['draft'], $entry['new_flow']), $about);
	pg_assert_same('', $entry['action_label'], $about . ': the label says it');
}

function test_ws_flow_draft_readers_right_kept()
{
	$read = workspace_flow_draft_readers_read(array('level' => 'edit'));

	foreach (array('card', 'api') as $door) {
		pg_assert_same(array('Name', 'Box', 'Reason', 'Problem'), array_map(function ($word) { return substr($word, 0, -5); }, array_merge(array_intersect(array('Namewords', 'Boxwords', 'Reasonwords', 'Problemwords'), workspace_flow_draft_readers_words($read[$door])))), $door);
	}

	pg_assert_contains('Boxwords', $read['read_card']);
	pg_assert_same(array(false, true, false), array($read['entry']['hidden'], $read['entry']['window'], $read['entry']['no_right']));
}

function test_ws_flow_draft_readers_right_gone()
{
	foreach (array('a colleague' => 2, 'an administrator' => 0) as $who => $role) {
		$read = workspace_flow_draft_readers_read(array('role' => $role));
		workspace_flow_draft_readers_closed($read, 'Flow #40 to be changed', $who . ' without the right');
		pg_assert_true($read['entry']['no_right'], 'the card says it cannot be opened');
		pg_assert_true($read['entry']['can_dismiss'], 'and can still be dismissed');
	}

	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('role' => 3, 'level' => 'edit')), 'Flow #40 to be changed', 'no longer staff');
	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('level' => 'view')), 'Flow #40 to be changed', 'a waiting change asks what opening it asks');
	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('level' => 'edit', 'flow' => 'binned')), 'Flow #40 to be changed', 'a flow in the bin');
}

function test_ws_flow_draft_readers_closed_draft()
{
	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('status' => 'applied')), 'Flow #40 was changed', 'an opened change');
	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('status' => 'dismissed', 'error' => 'Refusalwords')), 'Flow #40 to be changed', 'a dismissed change');
	workspace_flow_draft_readers_closed(workspace_flow_draft_readers_read(array('status' => 'applied', 'about' => 'opened')), 'Flow #40 was added', 'a new flow once it is made');

	$view = workspace_flow_draft_readers_read(array('status' => 'applied', 'about' => 'opened', 'level' => 'view'));
	pg_assert_same(array('Namewords', 40, true), array($view['entry']['record_label'], $view['entry']['flow_id'], $view['entry']['window']), 'who may view the flow reads its name');
	pg_assert_same(array(), workspace_flow_draft_readers_words($view['read_card']), 'its boxes are read by who may change it');
}

function test_ws_flow_draft_readers_new_flow_stays_with_who_asked()
{
	foreach (array('pending', 'dismissed') as $status) {
		$read = workspace_flow_draft_readers_read(array('about' => '', 'status' => $status));

		foreach (array('card', 'api', 'read_card') as $door) {
			pg_assert_contains('Namewords', $read[$door], $status . ', ' . $door);
		}

		pg_assert_contains('Boxwords', $read['read_card'], $status);
	}

	foreach (array('', 'base') as $about) {
		foreach (array(9 => 2, 8 => 0) as $reader => $role) {
			$read = workspace_flow_draft_readers_read(array('about' => $about, 'reader' => $reader, 'role' => $role));
			pg_assert_same(array(), workspace_flow_draft_readers_words($read['card'] . $read['api']), 'nobody else reads it, person ' . $reader);
		}
	}
}
