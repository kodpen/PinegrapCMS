<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who reads the values on a proposed change's card
 * (ws_change_sees() in includes/workspace/change_names.php): the holders of
 * the kind's right, else whoever may open the record, and a kind with neither
 * is closed.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Whether a member reads the card of a change somebody asked for, with no
// record to look up.
function workspace_change_readers_test_sees($type, $requested_by, $fields = array())
{
	return ws_change_sees(array('id' => 5, 'role' => 3, 'member' => true, 'settings' => false), $type, '',
		array('record_id' => 0, 'requested_by' => $requested_by, 'record_type' => $type, 'fields' => json_encode($fields)));
}

// The kinds of change whose entry in the code gives no right, read from
// every file that writes one: which are there on a site depends on its tables.
function workspace_change_readers_test_kinds()
{
	$kinds = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$source = (string) pg_test_read_source($file);

		if (preg_match_all("/(?:\\\$kinds\\['([a-z_]+)'\\]\\s*=|'([a-z_]+)'\\s*=>)\\s*array\\(\\s*'label'\\s*=>[^\\n]*\\n(?:\\s*'area'\\s*=>[^\\n]*\\n)?\\s*(?:\\/\\/[^\\n]*\\n\\s*)*'right'\\s*=>\\s*''/", $source, $found, PREG_SET_ORDER)) {
			foreach ($found as $match) {
				$kinds[] = ($match[1] !== '') ? $match[1] : $match[2];
			}
		}

		if (in_array(basename($file), array('ai_task_kinds.php', 'talk_work.php'), true) && preg_match_all("/\\\$kinds\\['([a-z_]+)'\\]\\s*=\\s*\\\$on_(?:task|message)\\(/", $source, $found)) {
			$kinds = array_merge($kinds, $found[1]);
		}
	}

	foreach (pg_test_ws_change_types() as $kind => $entry) {
		if ((string) $entry['right'] === '') {
			$kinds[] = (string) $kind;
		}
	}

	$kinds = array_values(array_unique($kinds));
	sort($kinds);

	return $kinds;
}

function test_workspace_change_readers_note()
{
	pg_assert_false(workspace_change_readers_test_sees('note', 6));
	pg_assert_true(workspace_change_readers_test_sees('note', 5), 'the person who asked');
}

function test_workspace_change_readers_note_keep()
{
	pg_assert_false(workspace_change_readers_test_sees('note_keep', 6));
	pg_assert_true(workspace_change_readers_test_sees('note_keep', 5), 'the person who asked');
}

function test_workspace_change_readers_note_group()
{
	pg_assert_false(workspace_change_readers_test_sees('note_group', 6));
	pg_assert_true(workspace_change_readers_test_sees('note_group', 5), 'the person who asked');
}

function test_workspace_change_readers_table_row()
{
	pg_assert_false(workspace_change_readers_test_sees('table_row', 6));
	pg_assert_true(workspace_change_readers_test_sees('table_row', 5), 'the person who asked');
}

function test_workspace_change_readers_flow_state()
{
	pg_assert_false(workspace_change_readers_test_sees('flow_state', 6));
	pg_assert_true(workspace_change_readers_test_sees('flow_state', 5), 'the person who asked');
}

function test_workspace_change_readers_message_file()
{
	pg_assert_false(workspace_change_readers_test_sees('message_file', 6));
	pg_assert_true(workspace_change_readers_test_sees('message_file', 5), 'the person who asked');
}

// A kind the lists do not know is closed, a right is a gate of its own.
function test_workspace_change_readers_unknown_kind_is_closed()
{
	pg_assert_false(workspace_change_readers_test_sees('kind_added_later', 6));
	pg_assert_true(workspace_change_readers_test_sees('kind_added_later', 5), 'the person who asked');

	$row = array('record_id' => 4, 'requested_by' => 6);
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3, 'ecommerce' => true), 'kind_added_later', 'ecommerce', $row));
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3), 'kind_added_later', 'ecommerce', $row));
}

// Who asked reads the change by its record's right once there is a record: the
// rule stands before every list and gate, and a closed kind has none to ask.
function test_workspace_change_readers_the_asker_follows_the_record()
{
	$row = array('record_id' => 7, 'requested_by' => 5);
	$asks = function ($more, $viewer = array()) use ($row) {
		return ws_change_asker_reads($viewer + array('id' => 5, 'role' => 3), $more + $row);
	};

	pg_assert_false($asks(array()), 'a record that is there');
	pg_assert_true($asks(array('record_id' => 0)), 'one not made yet');
	pg_assert_false($asks(array(), array('role' => 2)), 'nor for a manager');
	pg_assert_true($asks(array('record_id' => 0), array('role' => 0)), 'a new one, whoever asks');
	pg_assert_false($asks(array('record_id' => 0), array('id' => 6)), 'somebody else');
	pg_assert_false($asks(array('requested_by' => 6), array('role' => 2)), 'a manager who did not ask');
	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3), 'kind_added_later', '', $row), 'a kind that is closed');

	foreach (array('ws_change_sees', 'ws_ai_tk_sees', 'ws_ai_bk_sees') as $function) {
		pg_assert_contains('ws_change_asker_reads($viewer, $row)', pg_test_function_source($function), $function);
	}

	// Bulk work is kept to the rows its asker could read one by one.
	pg_assert_contains('array_filter($asker ? $bulk[\'rows\']', pg_test_function_source('ws_bulk_work_rows_for'));

	// The card names the record to them by its number, and promises to keep
	// what a deleted one held only where the reader's right does not go with it.
	pg_assert_contains("\$types[\$type]['label'] . \$number", pg_test_function_source('ws_changes_map'));
	$member = array('id' => 5, 'role' => 3);
	pg_assert_same(array(false, false, true, true), array(ws_change_deleted_kept($member, 'short_link', ''), ws_change_deleted_kept($member, 'contact', 'contacts'),
		ws_change_deleted_kept($member, 'product', 'ecommerce'), ws_change_deleted_kept(array('role' => 2) + $member, 'contact', 'contacts')));
}

// An assistant that reads its talk's cards again is told of a change what
// its asker may read now.
function test_workspace_change_readers_an_assistant_reads_with_its_asker()
{
	$row = array('record_type' => 'page', 'action' => 'update', 'record_id' => 7, 'requested_by' => 6, 'fields' => '[]');
	$asker = array('id' => 5, 'role' => 3, 'member' => true);

	pg_assert_true(ws_change_values_read($asker, array('record_type' => 'mcp_call') + $row), 'what is not a kind of record keeps its own rule');
	pg_assert_false(ws_change_values_read($asker, array('record_type' => 'flow', 'record_id' => 0) + $row), 'a flow draft of somebody else');
	pg_assert_true(ws_change_values_read($asker, array('record_type' => 'flow', 'record_id' => 0, 'requested_by' => 5) + $row), 'their own, of a flow not made yet');
	pg_assert_false(ws_change_values_read($asker, array('record_id' => 0) + $row));
	pg_assert_true(ws_change_values_read($asker, array('record_id' => 0, 'requested_by' => 5) + $row));

	$one = function ($asked) {
		return array('record_type' => 'task', 'action' => 'bulk', 'record_id' => 0, 'requested_by' => $asked, 'snapshot' => '{}',
			'fields' => json_encode(array('type' => 'task', 'action' => 'create', 'rows' => array(array('id' => 0, 'fields' => array())))));
	};
	pg_assert_true(ws_change_values_read($asker, $one(5)), 'new tasks they asked for');
	pg_assert_false(ws_change_values_read($asker, $one(6)), 'those of somebody else');

	pg_assert_contains('ws_change_values_read($asker, $change)', pg_test_function_source('ws_talk_told_turns'));
	pg_assert_contains('ws_change_values_read($asker, $change)', pg_test_function_source('ws_ai_card_read'));
}

// Every kind without a right stands in exactly one list, and no list names a
// kind that is gone.
function test_workspace_change_readers_every_kind_has_a_gate()
{
	$kinds = workspace_change_readers_test_kinds();
	$own = array('booking', 'mail_state', 'task_note_edit', 'task_time', 'board_column', 'board_statuses', 'board_field', 'board_import', 'own_plan');
	$listed = array_merge($own, ws_change_record_gated(), ws_change_place_gated(), ws_change_channel_read());

	pg_assert_true(count($kinds) > 35, 'the kinds were found');
	pg_assert_same(array(), array_values(array_diff($kinds, $listed)), 'a kind without a right and without a gate: only the person who asked reads its card');
	pg_assert_same(array(), array_values(array_diff($listed, $kinds)), 'a list names a kind that is gone, or one with a right');
	pg_assert_same(count($listed), count(array_unique($listed)), 'a kind stands in one list');
}

// The card asks the gate that lets it name the record, and a card whose
// values are left out is not headed by the name either.
function test_workspace_change_readers_one_gate()
{
	pg_assert_contains('ws_change_reader_record($viewer, $type, ', pg_test_function_source('ws_change_sees'));
	pg_assert_contains('ws_change_reader_record($viewer, $type, $id)', pg_test_function_source('ws_change_reader_name'));
	pg_assert_contains("if (!\$sees) {\n            \$label = '';", pg_test_function_source('ws_changes_map'));
	pg_assert_same(false, strpos(pg_test_function_source('ws_guest_messages'), 'ws_changes_map('), 'a guest is given no change cards');
	pg_assert_contains("if (!\$sees && ((\$types[\$type]['right'] !== '') || ((\$number !== '') && empty(\$refs[\$types[\$type]['tag'] . ':' . (int) \$row['record_id']]['known'])))) {\n            \$record_html = '';", pg_test_function_source('ws_changes_map'));
	pg_assert_contains("ws_change_kind_said(\$types[\$type]['label'] . \$number, \$action,", pg_test_function_source('ws_changes_map'));
}

// A kind whose right is narrowed holds that right and has a gate for its
// record; the card and the decision ask the same function.
function test_workspace_change_readers_a_narrowed_right_asks_its_record()
{
	$places = pg_test_function_source('ws_change_place_reached');
	$types = pg_test_ws_change_types() + ws_change_types() + ws_assist_rd_types();

	foreach (ws_change_right_narrowed() as $type) {
		pg_assert_contains("case '" . $type . "':", $places, $type);
		pg_assert_false(in_array($type, workspace_change_readers_test_kinds(), true), $type . ' has a right');
		pg_assert_true(!isset($types[$type]) || ((string) $types[$type]['right'] !== ''), $type);
	}

	pg_assert_contains('ws_change_people_open(array($viewer), $type, $ids)', $places, 'the card');
	pg_assert_contains('ws_change_people_open(ws_change_channel_people($channel), $type, $ids)', pg_test_function_source('ws_change_readers_open'), 'the decision');
	pg_assert_contains('ws_change_people_open(array($viewer), $type, $ids)', pg_test_function_source('ws_change_sees_many'), 'the card of many');
}

// Every kind a bulk change takes has a gate: its right, its rows kept to the
// reader, or the records it is on.
function test_workspace_change_readers_bulk_kinds()
{
	$viewer = array('id' => 5, 'role' => 3, 'member' => true);
	$row = array('requested_by' => 6, 'fields' => '[]', 'snapshot' => '{}');

	foreach (array_unique(array_merge(ws_bulk_types(), ws_bulk_create_types(), array('kind_added_later'))) as $type) {
		$right = (string) ((ws_change_types() + pg_test_ws_change_types())[$type]['right'] ?? '');
		$narrowed = in_array($type, array_merge(array('page', 'file'), ws_change_right_narrowed()), true);

		if (!$narrowed) {
			pg_assert_same($right !== '', ws_change_sees_many(array($right => true) + $viewer, $type, $right, $row), $type);
		}

		if ($right !== '') {
			pg_assert_false(ws_change_sees_many($viewer, $type, $right, $row), $type . ' without its right');
		} else {
			pg_assert_same(!$narrowed, ws_change_sees_many($viewer, $type, $right, array('requested_by' => 5) + $row), $type . ' for the person who asked: a closed kind');
			pg_assert_true(ws_change_sees_many($viewer, $type, $right, array('requested_by' => 5, 'fields' => '{"action":"create"}') + $row), $type . ' for the person who asked: new ones');
			pg_assert_true($narrowed || in_array($type, array('mail_state', 'task', 'plan_item', 'kind_added_later'), true), $type . ' has a gate of its own');
		}
	}

	$map = pg_test_function_source('ws_changes_map');
	pg_assert_contains('$sees = ws_change_sees_many($viewer, $type, $right, $row);', $map);
	pg_assert_contains('$sees = !empty($bulk[\'sample\']);', $map, 'conversations, tasks and plan items by their rows');
}

// A change on a task, in another channel, on an e-mail conversation or on a
// record of a folder is read by whoever reaches that place.
function test_workspace_change_readers_place_of_the_record()
{
	foreach (array('mail_reply', 'channel', 'channel_file', 'channel_note', 'channel_message', 'memory', 'note_word', 'task', 'task_note', 'task_file', 'task_copy',
		'task_item', 'task_repeat', 'task_handover', 'task_timer') as $type) {
		pg_assert_false(workspace_change_readers_test_sees($type, 6), $type . ' that names no place');
		pg_assert_true(workspace_change_readers_test_sees($type, 5), $type . ' for the person who asked');
	}

	foreach (array('page', 'page_text', 'page_publish', 'file', 'translation', 'comment') as $type) {
		pg_assert_false(workspace_change_readers_test_sees($type, 6), $type . ' that names no record');
		pg_assert_true(workspace_change_readers_test_sees($type, 5), $type . ' for the person who asked');
	}

	$source = pg_test_function_source('ws_change_place_reached');

	foreach (array('ws_ai_mk_sees($viewer, ', 'ws_can_read_channel($viewer, ', 'ws_can_see_task($viewer, ', "ws_change_allowed(\$viewer, 'page', \$id)", 'ws_change_folder_reached($viewer, $type, $row)', 'ws_ai_content_menu_access($viewer, ') as $gate) {
		pg_assert_contains($gate, $source, $gate);
	}
}

// A plan item is seen by the whole team, as on the calendar.
function test_workspace_change_readers_plan_item_is_the_teams()
{
	$row = array('record_id' => 0, 'requested_by' => 6, 'fields' => '[]');

	pg_assert_true(ws_change_sees(array('id' => 5, 'role' => 3, 'member' => true), 'plan_item', '', $row));
	pg_assert_false(ws_change_sees(array('id' => 5, 'role' => 3, 'member' => false), 'plan_item', '', $row));
}

// A reader who may not open the record is still a visitor: the decision and
// the card give them what the site shows, and nothing the panel alone does.
function test_workspace_change_readers_are_visitors_too()
{
	$types = pg_test_ws_change_types() + ws_change_types();
	$types['product']['fields'] = array('short_description' => array('long', 100, 'Product Name', 'short_description'), 'price' => array('money', 0, 'Price', 'price'), 'cost' => array('money', 0, 'Cost', 'cost'));
	$types['product'] = array('label' => 'Product', 'tag' => 'product') + $types['product'];
	$fields = array(array('name' => 'price', 'from' => 1000, 'to' => 1200), array('name' => 'cost', 'from' => 333, 'to' => 444));
	$site = array(array('name' => 'short_description', 'to' => 'City bike'), array('name' => 'price', 'from' => 1000, 'to' => 1200));
	$record = array('id' => 5, 'short_description' => 'City bike', 'price' => 1000, 'cost' => 333);
	ws_change_open_load();

	$told = ws_change_decision_text($types, 'product', 'update', $fields, array('price' => 1200, 'cost' => 444), $record, 5, array('ok' => true), '', false, false, $site)['body'];
	pg_assert_contains('Product Name: “City bike”', $told);
	pg_assert_contains('Price: “' . ws_money_out(1000) . '” → “' . ws_money_out(1200) . '”', $told);
	pg_assert_contains('Cost', $told);
	pg_assert_same(0, preg_match('/3\.33|4\.44/', $told), 'the cost is not told');

	$plain = ws_change_decision_text($types, 'product', 'update', $fields, array('price' => 1200, 'cost' => 444), $record, 5, array('ok' => true), '', false)['body'];
	pg_assert_same(0, preg_match('/City bike|1[02]\.00/', $plain), 'not on the site: the kind alone');

	$named = ws_change_decision_text($types, 'product', 'update', $fields, array('price' => 1200, 'cost' => 444), $record, 5, array('ok' => true))['body'];
	pg_assert_same($named, ws_change_decision_text($types, 'product', 'update', $fields, array('price' => 1200, 'cost' => 444), $record, 5, array('ok' => true), '', true, false, $site)['body'], 'who may open it reads all, as ever');
}

// Every place that writes a change asks the site before and after it.
function test_workspace_change_readers_every_write_asks_the_site()
{
	foreach (array('ws_change_apply' => 'ws_change_write(', 'ws_agent_change_undo' => 'ws_change_write(', 'ws_quick_edit_save' => 'ws_change_write(') as $function => $write) {
		$source = pg_test_function_source($function);
		$before = strpos($source, 'ws_change_site_before(');
		$after = strpos($source, 'ws_change_site_after(');
		$written = strpos($source, $write);
		pg_assert_true(($before !== false) && ($before < $written) && ($written < $after), $function);
	}

	pg_assert_contains('ws_change_site_after(', pg_test_function_source('ws_quick_create_save'));
	pg_assert_contains('ws_change_site_bulk_before(', pg_test_function_source('ws_bulk_start'));
	pg_assert_contains('ws_change_site_bulk_after(', pg_test_function_source('ws_bulk_finish'));
	pg_assert_contains('return ws_change_cards_told($rows, $out);', pg_test_function_source('ws_changes_map'));
}
