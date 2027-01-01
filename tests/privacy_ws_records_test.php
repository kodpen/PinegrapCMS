<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an erasure does with the Workspace's copies of a contact:
 * the changes proposed to it keep who, when and which fields and lose every
 * value, a card of many records loses that contact's rows alone, so do the
 * records of assistants' jobs, the person's ERP account goes the same way,
 * and the places that tag the contact are listed
 * (includes/fn/privacy_ws_records.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_ws_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');

function privacy_ws_test_run(array $in)
{
	$file = tempnam(sys_get_temp_dir(), 'pg_ws_erase_');
	file_put_contents($file, json_encode($in, JSON_UNESCAPED_UNICODE));
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_ws_records_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return $out;
}

function privacy_ws_test_json($value)
{
	return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function privacy_ws_test_fields()
{
	return privacy_ws_test_json(array(
		array('name' => 'phone', 'from' => '0532 111 22 33', 'to' => '0533 444 55 66'),
		array('name' => 'groups', 'from' => array(4), 'to' => array(4, 7)),
	));
}

// Two contacts, one of them erased, each with its own title.
function privacy_ws_test_bulk(array $spec = array(), array $state = array())
{
	return array(
		'action' => 'bulk',
		'reason' => 'New titles',
		'error'  => '#8: Dora is locked · #12: not found',
		'fields' => privacy_ws_test_json($spec + array('type' => 'contact', 'action' => 'update', 'scope' => 'ids', 'ids' => array(8, 12), 'field' => 'title', 'operation' => 'values', 'value' => '', 'values' => array('8' => 'Dr Dora', '12' => 'Mr'))),
		'snapshot' => privacy_ws_test_json($state + array('matched' => 2, 'total' => 2, 'ids' => array(8, 12), 'pos' => 2, 'done' => 1, 'failed' => 1,
			'sample' => array(array('id' => 8, 'label' => 'Dora Test', 'from' => 'Ms Dora', 'to' => 'Dr Dora'), array('id' => 12, 'label' => 'Ali Test', 'from' => '', 'to' => 'Mr')),
			'errors' => array('#8: Dora is locked', '#12: not found'), 'lines' => array('<#contact:8>', '<#contact:12>'), 'said' => array('<#contact:8>: Dora said', '<#contact:12>: Ali said'))),
	);
}

function test_privacy_ws_change_keeps_who_when_and_which_fields()
{
	$rows = array();

	foreach (array('pending', 'applied', 'dismissed', 'undone', 'failed', 'stale') as $at => $status) {
		$rows[] = array('id' => $at + 1, 'record_id' => 8, 'status' => $status, 'fields' => privacy_ws_test_fields(), 'snapshot' => '{"phone":"0532 111 22 33"}', 'error' => 'Dora has a phone', 'decided_by' => ($at > 0) ? 5 : 0, 'decided_at' => ($at > 0) ? 700 : 0);
	}

	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => $rows));
	pg_assert_same(array(1, 2, 3, 4, 5, 6), $out['found1']);
	pg_assert_same(array(), $out['found2'], 'a second run finds nothing left');

	foreach ($out['now'] as $id => $row) {
		pg_assert_same('[{"name":"phone","from":"","to":""},{"name":"groups","from":"","to":""}]', $row['fields'], 'the names of the fields stay, ' . $id);
		pg_assert_same(array('', '', pg_privacy_ws_mark()), array($row['reason'], $row['error'], $row['snapshot']));
		$same = array_flip(($id === 1) ? array('message_id', 'requested_by', 'record_type', 'action', 'record_id') : array('message_id', 'requested_by', 'record_type', 'action', 'record_id', 'status', 'decided_by', 'decided_at'));
		pg_assert_same(array_intersect_key($out['was'][$id], $same), array_intersect_key($row, $same), 'who, when and what was done, ' . $id);
	}

	pg_assert_same(array('dismissed', 9), array($out['now'][1]['status'], (int) $out['now'][1]['decided_by']), 'one that waits is set aside by whoever runs the erasure');
	pg_assert_same(array('touch:41', 'job:1', 'change:1', 'touch:42'), array_slice($out['told'], 0, 4), 'every card is drawn again; only the one that waited is told as decided');
}

function test_privacy_ws_change_of_another_record_is_left_alone()
{
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(
		array('id' => 1, 'record_id' => 9, 'fields' => privacy_ws_test_fields(), 'reason' => 'As for <#contact:8>'),
		array('id' => 2, 'record_type' => 'product', 'record_id' => 8, 'fields' => privacy_ws_test_fields()),
		array('id' => 3, 'record_type' => 'product', 'fields' => privacy_ws_test_fields()) + privacy_ws_test_bulk(),
		array('id' => 4, 'error' => '#12: not found') + privacy_ws_test_bulk(array('ids' => array(12), 'values' => array('12' => 'Mr')), array('ids' => array(12), 'matched' => 1, 'sample' => array(array('id' => 12, 'label' => 'Ali Test', 'from' => '', 'to' => 'Mr')), 'errors' => array(), 'said' => array())),
	)));

	pg_assert_same(array(), $out['found1']);
	pg_assert_same($out['was'], $out['now']);
}

function test_privacy_ws_bulk_loses_that_contacts_rows_alone()
{
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(array('id' => 1, 'status' => 'pending') + privacy_ws_test_bulk())));
	$row = $out['now'][1];
	$spec = json_decode($row['fields'], true);
	$state = json_decode($row['snapshot'], true);

	pg_assert_same(array(1), $out['found1']);
	pg_assert_same(array(), $out['found2']);
	pg_assert_false(strpos(privacy_ws_test_json($row), 'Dora'), 'nothing of the contact is left');
	pg_assert_same(array(12 => 'Mr'), $spec['values']);
	pg_assert_same(array('id' => 8, 'label' => 'Deleted customer', 'from' => '', 'to' => ''), $state['sample'][0]);
	pg_assert_same(array('id' => 12, 'label' => 'Ali Test', 'from' => '', 'to' => 'Mr'), $state['sample'][1]);
	pg_assert_same(array(array('#12: not found'), array('<#contact:12>: Ali said'), '#12: not found'), array($state['errors'], $state['said'], $row['error']));
	pg_assert_same(array(array(8, 12), array(8, 12), 2, 1, 1), array($spec['ids'], $state['ids'], $state['pos'], $state['done'], $state['failed']), 'the numbers and the counts stay');
	pg_assert_same(array('pending', 'New titles'), array($row['status'], $row['reason']), 'the card goes on for the others');
	pg_assert_same(array('+pg_ws_bulk_1', '-pg_ws_bulk_1'), $out['locks']);
}

function test_privacy_ws_bulk_of_that_contact_alone_is_emptied_whole()
{
	$sample = array(array('id' => 8, 'label' => 'Dora Test', 'from' => '', 'to' => 'Dr Dora'));
	$bulk = privacy_ws_test_bulk(array('scope' => 'search', 'search' => 'Dora', 'ids' => array(), 'operation' => 'set', 'value' => 'Dr Dora', 'values' => array()));
	$bulk['snapshot'] = privacy_ws_test_json(array('matched' => 1, 'total' => 1, 'sample' => $sample));
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(array('id' => 1, 'status' => 'pending') + $bulk)));
	$row = $out['now'][1];

	pg_assert_false(strpos(privacy_ws_test_json($row), 'Dora'));
	pg_assert_same(array('dismissed', pg_privacy_ws_mark(), ''), array($row['status'], $row['snapshot'], $row['reason']));
	pg_assert_same(array('title', 'set'), array(json_decode($row['fields'], true)['field'], json_decode($row['fields'], true)['operation']), 'which field and how');
	pg_assert_same(array(), $out['found2']);
}

function test_privacy_ws_bulk_being_applied_stops_the_section()
{
	$out = privacy_ws_test_run(array('contacts' => array(8), 'busy' => 1, 'rows' => array(array('id' => 1) + privacy_ws_test_bulk())));

	pg_assert_same('a bulk change is being applied', $out['stopped'], 'the erasure is finished later');
	pg_assert_same($out['was'], $out['now']);
}

function test_privacy_ws_bulk_past_the_first_piece()
{
	$rows = array();

	for ($id = 1; $id <= PG_PRIVACY_WS_PIECE + 1; $id++) {
		$rows[] = array('id' => $id) + (($id > PG_PRIVACY_WS_PIECE) ? privacy_ws_test_bulk() : array('action' => 'bulk', 'fields' => '{"type":"contact"}', 'snapshot' => '{"matched":0}'));
	}

	pg_assert_same(array(PG_PRIVACY_WS_PIECE + 1), privacy_ws_test_run(array('contacts' => array(8), 'rows' => $rows))['found1']);
}

function test_privacy_ws_the_systems_own_line_loses_name_and_values()
{
	$held = 'Phone: “0532 111 22 33” → “0533 444 55 66”, Dora Test';
	$out = privacy_ws_test_run(array(
		'contacts' => array(8),
		'rows' => array(
			array('id' => 1, 'message_id' => 41, 'record_id' => 8, 'fields' => privacy_ws_test_fields(), 'decision_message_id' => 51, 'undone_at' => 900, 'status' => 'undone'),
			array('id' => 2, 'message_id' => 41, 'record_id' => 9, 'fields' => privacy_ws_test_fields(), 'decision_message_id' => 53),
			array('id' => 3, 'message_id' => 43, 'decision_message_id' => 56) + privacy_ws_test_bulk(),
		),
		'messages' => array(
			array('id' => 51, 'parent_id' => 41, 'body' => $held),
			array('id' => 52, 'parent_id' => 41, 'body' => 'Undone: ' . $held),
			array('id' => 53, 'parent_id' => 41, 'body' => $held),
			array('id' => 54, 'parent_id' => 41, 'kind' => 'message', 'locked' => 0, 'body' => $held),
			array('id' => 55, 'parent_id' => 41, 'locked' => 0, 'body' => $held),
			array('id' => 56, 'parent_id' => 43, 'body' => "Bulk change\n<#contact:8> <#contact:12>\n<#contact:8>: Dora said\n<#contact:12>: Ali said"),
			array('id' => 61, 'channel_id' => 1, 'body' => $held, 'created_at' => 200),
		),
		'ws_thread_copies' => array(array('channel_message_id' => 61, 'thread_message_id' => 51)),
		'ws_message_forwards' => array(array('message_id' => 70, 'source_message_id' => 51, 'body' => $held), array('message_id' => 71, 'source_message_id' => 54, 'body' => $held)),
	));

	pg_assert_same(array(1, 3), $out['found1']);
	pg_assert_same(array(51, 52, 56, 61), $out['emptied'], 'the lines that are not listed as a place to look at');
	pg_assert_same('<#contact:8> was changed.', $out['messages'][51]);
	pg_assert_same('Undone: <#contact:8> was changed.', $out['messages'][52]);
	pg_assert_same(array($held, $held, $held), array($out['messages'][53], $out['messages'][54], $out['messages'][55]), 'another record\'s line and what people wrote');
	pg_assert_same("Bulk change\n<#contact:8> <#contact:12>\n<#contact:12>: Ali said", $out['messages'][56], 'the others\' lines stay');
	pg_assert_same('<#contact:8> was changed.', $out['messages'][61], 'the channel\'s copy of a discussion');
	pg_assert_same(array('<#contact:8> was changed.', $held), $out['forwards'], 'a forwarded copy of it alone');

	foreach (array('refs:51:8', 'refs:61:8', 'highlights:51', 'touch:51', 'touch:61', 'touch:70') as $told) {
		pg_assert_true(in_array($told, $out['told'], true), $told);
	}
}

function test_privacy_ws_new_contact_is_found_once_it_was_made()
{
	$fields = privacy_ws_test_json(array(array('name' => 'first_name', 'from' => '', 'to' => 'Dora')));
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(
		array('id' => 1, 'action' => 'create', 'record_id' => 8, 'fields' => $fields),
		array('id' => 2, 'action' => 'create', 'status' => 'pending', 'fields' => $fields),
	)));

	pg_assert_same(array(1), $out['found1'], 'applying writes the made record\'s number into the row');
	pg_assert_same('[{"name":"first_name","from":"","to":""}]', $out['now'][1]['fields']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	pg_assert_contains("SET status = 'applied', error = '', record_id = '\" . \$record_id . \"'", $source);
}

function privacy_ws_test_new(array $values)
{
	$out = array();

	foreach ($values as $name => $value) {
		$out[] = array('name' => $name, 'from' => '', 'to' => $value);
	}

	return privacy_ws_test_json($out);
}

function test_privacy_ws_new_contact_is_theirs_by_an_address_only_they_have()
{
	$own = array('emails' => array('dora@example.test'), 'phones' => array('905321112233'), 'names' => array('dora test'));

	foreach (array(
		array(true, array('email' => ' Dora@Example.test ')),
		array(true, array('email' => 'dora@example.test', 'first_name' => 'DORA', 'last_name' => ' Test')),
		array(true, array('phone' => '+90 532 111 22 33', 'first_name' => 'Dora', 'last_name' => 'Test')),
		array(true, array('home_phone' => '+90 532 111 22 33', 'email' => 'new@example.test')),
		array(false, array('email' => 'dora@example.test', 'first_name' => 'Ali', 'last_name' => 'Test')),
		array(false, array('phone' => '+90 532 111 22 33', 'first_name' => 'Ali')),
		array(false, array('first_name' => 'Dora', 'last_name' => 'Test')),
		array(false, array('email' => '', 'phone' => '')),
	) as $at => $case) {
		pg_assert_same($case[0], pg_privacy_ws_new_is_persons(privacy_ws_test_new($case[1]), $own), 'case ' . $at);
	}

	pg_assert_same(false, pg_privacy_ws_new_is_persons(privacy_ws_test_new(array('email' => 'dora@example.test', 'first_name' => 'Ali')), array('names' => array()) + $own), 'a name, and none to compare it with');
	pg_assert_same(true, pg_privacy_ws_new_is_persons(privacy_ws_test_new(array('email' => 'dora@example.test')), array('names' => array()) + $own));
	pg_assert_same(false, pg_privacy_ws_new_is_persons('', array('emails' => array(''), 'phones' => array(), 'names' => array())));
}

function test_privacy_ws_new_contact_that_waits_is_emptied_and_closed()
{
	$rows = array();

	foreach (array(array('pending', 'dora@example.test', 'Dora', 0), array('failed', 'dora@example.test', 'Dora', 0), array('undone', 'dora@example.test', 'Dora', 70), array('applied', 'dora@example.test', 'Dora', 71), array('pending', 'dora@example.test', 'Ali', 0)) as $at => $row) {
		$rows[] = array('id' => $at + 1, 'action' => 'create', 'status' => $row[0], 'record_id' => $row[3], 'fields' => privacy_ws_test_new(array('first_name' => $row[2], 'email' => $row[1])));
	}

	$in = array('contacts' => array(8), 'scope' => array('emails' => array('dora@example.test')), 'rows' => $rows);
	$out = privacy_ws_test_run(array('names' => array(array('id' => 8, 'first_name' => 'Dora', 'last_name' => ''))) + $in);
	pg_assert_same(array(1, 2, 3), $out['found1'], 'one that made another record, or names somebody else, is not theirs');
	pg_assert_same(array(), $out['found2']);
	pg_assert_same(array('dismissed', 9, '[{"name":"first_name","from":"","to":""},{"name":"email","from":"","to":""}]', ''), array($out['now'][1]['status'], (int) $out['now'][1]['decided_by'], $out['now'][1]['fields'], $out['now'][1]['reason']));
	pg_assert_same($out['was'][5], $out['now'][5]);
	pg_assert_same(array('new', 'mail'), $out['left1'], 'the other one is named on the screen');

	$shared = $in;
	$shared['scope'] = array('emails' => array('dora@example.test'), 'own' => array('emails' => array()), 'phones' => array(), 'number_meant' => null);
	pg_assert_same(array(), privacy_ws_test_run($shared)['found1'], 'an address other people have as well');
}

function test_privacy_ws_what_stays_is_said_where_there_is_some()
{
	pg_assert_same(array('mail'), privacy_ws_test_run(array('contacts' => array(8), 'rows' => array()))['left1']);

	$out = privacy_ws_test_run(array('contacts' => array(8), 'scope' => array('flow_run_ids' => array(1)), 'rows' => array(array('id' => 1) + privacy_ws_test_bulk()),
		'ws_flow_runs' => array(array('id' => 1, 'status' => 'done'), array('id' => 2, 'status' => 'running')), 'ws_assist_jobs' => array(array('id' => 1, 'status' => 'done', 'log' => '', 'summary' => 'Done'))));
	pg_assert_same(array('bulk', 'jobs', 'mail'), $out['left1'], 'the person\'s own run is emptied, the other still goes');
	pg_assert_same(array('bulk', 'jobs', 'mail'), $out['left2']);
	pg_assert_same(array('runs', 'mail'), privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(), 'ws_flow_runs' => array(array('id' => 2, 'status' => 'failed'))))['left1']);

	$bulk = array('record_type' => 'contact') + privacy_ws_test_bulk();
	pg_assert_same(true, pg_privacy_ws_bulk_words_stay($bulk, array(8)));
	pg_assert_same(false, pg_privacy_ws_bulk_words_stay($bulk, array(9)), 'a card that did not reach them');
	pg_assert_same(false, pg_privacy_ws_bulk_words_stay($bulk, array(8, 12)), 'one of nobody else is emptied whole');
	pg_assert_same(false, pg_privacy_ws_bulk_words_stay(array('reason' => '') + $bulk, array(8)), 'nothing said to all');

	$html = pg_privacy_ws_places_html(array('messages' => array(), 'left' => array('new', 'bulk', 'runs', 'jobs', 'talks', 'notes', 'tables', 'mail')));

	foreach (pg_privacy_ws_left_texts() as $text) {
		pg_assert_contains(h($text), $html);
	}

	pg_assert_same(array(), pg_privacy_ws_places_entry(array('messages' => array(), 'left' => array('mail'))), 'the audit entry counts places alone');
}

// What the card says for a site with these rows, the erased person's account 5.
function privacy_ws_test_left(array $tables, array $scope = array())
{
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(), 'scope' => $scope + array('user_ids' => array(5))) + $tables);

	return array($out['left1'], pg_privacy_ws_places_html(array('left' => $out['left1'])));
}

function test_privacy_ws_notes_and_boards_are_named_where_the_site_has_one()
{
	$notes = array('ws_notes' => array(array('id' => 1, 'user_id' => 3)));
	$board = array('ws_tasks' => array(array('id' => 1, 'channel_id' => 2)));

	foreach (array('a note' => $notes, 'a board' => $board, 'both' => $notes + $board) as $what => $tables) {
		list($left, $html) = privacy_ws_test_left($tables);
		pg_assert_same(array('notes', 'mail'), $left, $what);
		pg_assert_contains(h(lang('Customer notes and other notes staff keep in the Workspace, and the cards on the boards of its channels, stay as they are, imported ones too. They are not searched for the name or the address: look through My Notes and the boards by hand.')), $html, $what);
	}

	foreach (array(
		'neither'                        => array(),
		'a task on no board'             => array('ws_tasks' => array(array('id' => 1, 'channel_id' => 0))),
		'a note the erasure deletes'     => array('ws_notes' => array(array('id' => 1, 'user_id' => 5))),
	) as $what => $tables) {
		list($left, $html) = privacy_ws_test_left($tables);
		pg_assert_same(array('mail'), $left, $what);
		pg_assert_false(strpos($html, h(lang('My Notes'))) !== false, $what);
	}

	pg_assert_same(array('notes', 'mail'), privacy_ws_test_left(array('ws_notes' => array(array('id' => 1, 'user_id' => 5, 'owner_channel_id' => 2))))[0], 'a note the channel owns stays');
}

function test_privacy_ws_typed_data_table_rows_are_named_where_the_site_has_one()
{
	$row = array(array('id' => 1, 'table_id' => 4));
	$table = array('ws_wtables' => array(array('id' => 4, 'user_id' => 3)));

	foreach (array('a row' => array('ws_wtable_rows' => $row), 'a row in the bin' => array('ws_wtable_row_bin' => $row)) as $what => $rows) {
		list($left, $html) = privacy_ws_test_left($table + $rows);
		pg_assert_same(array('tables', 'mail'), $left, $what);
		pg_assert_contains(h(lang('Data tables keep what staff typed or imported into them: only the cells that link to the person are emptied. A row with the full name in one cell, the e-mail address or the phone number is listed under "Where the name may still stand"; look through Data by hand for the rest.')), $html, $what);
	}

	pg_assert_same(array('mail'), privacy_ws_test_left($table)[0], 'an empty table');
	pg_assert_same(array('mail'), privacy_ws_test_left(array('ws_wtables' => array(array('id' => 4, 'user_id' => 5)), 'ws_wtable_rows' => $row))[0], 'a table the erasure deletes');
	pg_assert_same(array('tables', 'mail'), privacy_ws_test_left(array('ws_wtables' => array(array('id' => 4, 'user_id' => 5, 'site_view' => 1)), 'ws_wtable_rows' => $row))[0], 'a table shown on the site stays');
}

function test_privacy_ws_conversations_are_named_where_the_site_has_one()
{
	$talk = array('ws_mail_conversations' => array(array('id' => 1)));
	list($left, $html) = privacy_ws_test_left($talk);

	pg_assert_same(array('talks', 'mail'), $left);
	pg_assert_contains(h(lang('E-mail, SMS and WhatsApp conversations stay in the Workspace as they are, with the name, the address or number and what was written.')), $html);
	pg_assert_same(array('mail'), privacy_ws_test_left($talk, array('ws_conversations' => 1))[0], 'said already of the person\'s own');
}

// A card of payment reminders numbers its rows: 1 is account 8, 2 account 12,
// and account 9 was left out.
function test_privacy_ws_bulk_of_numbered_rows_goes_by_the_records_they_name()
{
	$card = function ($rows, $sample, $state = array()) {
		return array('action' => 'bulk', 'record_type' => 'erp_account', 'reason' => 'For the overdue', 'error' => '',
			'fields' => privacy_ws_test_json(array('type' => 'erp_account', 'action' => 'update', 'scope' => 'work', 'operation' => 'run', 'rows' => $rows)),
			'snapshot' => privacy_ws_test_json($state + array('ids' => array_keys($rows), 'matched' => count($rows), 'sample' => $sample)));
	};
	$row = function ($id) {
		return array('id' => $id, 'action' => 'remind', 'fields' => array(array('name' => 'reminder', 'from' => null, 'to' => 2, 'seen' => array('documents' => 'x' . $id))));
	};
	$dora = array('label' => 'Dora Ltd', 'row' => 1, 'from' => '', 'to' => '2 overdue invoices');
	$ali = array('label' => 'Ali Ltd', 'row' => 2, 'from' => '', 'to' => '1 overdue invoice');
	$ece = array('label' => 'Ece Ltd', 'from' => '', 'to' => 'No address of Ece', 'row' => 0, 'state' => 'refused', 'count' => 1, 'about' => 9);
	$many = $card(array(1 => $row(8), 2 => $row(12)), array($dora, $ali, $ece), array('rows' => array(1 => array('failed', 'Dora has none'), 2 => array('done', 'The payment reminder was e-mailed.'))));

	$out = privacy_ws_test_run(array('contacts' => array(3), 'accounts' => array(8), 'rows' => array(
		array('id' => 1) + $many,
		array('id' => 2, 'status' => 'pending') + $card(array(1 => $row(8)), array($dora)),
	)));
	pg_assert_same(array(1, 2), $out['found1']);
	pg_assert_same(array(), $out['found2']);
	pg_assert_false(strpos(privacy_ws_test_json($out['now']), 'Dora'), 'neither the name nor why its row failed');
	$state = json_decode($out['now'][1]['snapshot'], true);
	pg_assert_same(array('Deleted customer', 'Ali Ltd', 'Ece Ltd'), array_column($state['sample'], 'label'));
	pg_assert_same(array(1, 2, 0), array_column($state['sample'], 'row'), 'each row keeps its place');
	pg_assert_same(array(array('failed', ''), array('done', 'The payment reminder was e-mailed.')), array_values($state['rows']));
	pg_assert_same(array(), json_decode($out['now'][1]['fields'], true)['rows'][1]['fields']);
	pg_assert_same($row(12), json_decode($out['now'][1]['fields'], true)['rows'][2]);
	pg_assert_same(array('dismissed', pg_privacy_ws_mark()), array($out['now'][2]['status'], $out['now'][2]['snapshot']), 'one of that account alone is emptied whole');

	// The accounts whose numbers are the rows' own are on no row.
	pg_assert_same(null, pg_privacy_ws_bulk_emptied($many, array(1, 2), 'Deleted customer'));
	pg_assert_false(pg_privacy_ws_bulk_words_stay($many, array(1, 2)));
	pg_assert_true(pg_privacy_ws_bulk_words_stay($many, array(8)));
	pg_assert_false(strpos((string) pg_privacy_ws_bulk_emptied($many, array(9), 'Deleted customer')['snapshot'], 'Ece'), 'one left out of the card too');
}

// What applying a bulk change said is kept with the kinds it names.
function test_privacy_ws_bulk_loses_what_applying_it_said()
{
	$kept = array('text' => '<#contact:12>: Ali said', 'kinds' => array('contact' => 12));
	$bulk = privacy_ws_test_bulk(array(), array('said' => array(array('text' => '<#contact:8>: Dora said', 'kinds' => array('contact' => 8)), $kept)));
	pg_assert_same(array($kept), json_decode(pg_privacy_ws_bulk_emptied(array('record_type' => 'contact') + $bulk, array(8), 'Deleted customer')['snapshot'], true)['said']);
}

function test_privacy_ws_changes_of_an_erased_erp_account_follow_it()
{
	$bulk = privacy_ws_test_bulk(array('type' => 'erp_account'), array('said' => array('<#erp_account:8>: Dora said', '<#erp_account:12>: Ali said')));
	$out = privacy_ws_test_run(array('contacts' => array(3), 'accounts' => array(8), 'rows' => array(
		array('id' => 1, 'record_type' => 'erp_account', 'record_id' => 8, 'fields' => privacy_ws_test_fields(), 'decision_message_id' => 51),
		array('id' => 2, 'record_type' => 'erp_account', 'record_id' => 9, 'fields' => privacy_ws_test_fields()),
		array('id' => 3, 'record_type' => 'contact', 'record_id' => 8, 'fields' => privacy_ws_test_fields()),
		array('id' => 4, 'record_type' => 'erp_account') + $bulk,
		array('id' => 5) + $bulk,
	), 'messages' => array(array('id' => 51, 'parent_id' => 41, 'body' => 'Dora'))));

	pg_assert_same(array(1, 4), $out['found1'], 'an account the erasure keeps keeps its changes, and so does a contact with the same number');
	pg_assert_same(pg_privacy_ws_mark(), $out['now'][1]['snapshot']);
	pg_assert_true(ws_change_erased($out['now'][1]));
	pg_assert_same('<#erp_account:8> was changed.', $out['messages'][51]);
	pg_assert_same(array('<#erp_account:12>: Ali said'), json_decode($out['now'][4]['snapshot'], true)['said']);
	pg_assert_same($out['was'][5], $out['now'][5]);
	pg_assert_same(array(), $out['found2']);
}

// The person's submissions, orders, returns, bookings and account are found by
// their numbers as the contact is.
function test_privacy_ws_changes_of_the_persons_records_follow_them()
{
	$answers = privacy_ws_test_json(array(array('name' => 'answers', 'from' => array('name' => 'Dora'), 'to' => array('name' => 'Dora Test'))));
	$note = privacy_ws_test_json(array(array('name' => 'staff_note', 'from' => '', 'to' => 'Dora called')));
	$ship = privacy_ws_test_json(array(array('name' => 'tracking_numbers', 'from' => '', 'to' => 'TR1')));
	$rows = array(
		array('id' => 1, 'record_type' => 'form', 'record_id' => 71, 'fields' => $answers, 'decision_message_id' => 51),
		array('id' => 2, 'record_type' => 'record_new', 'action' => 'create', 'record_id' => 71, 'fields' => $answers),
		array('id' => 3, 'record_type' => 'form', 'record_id' => 72, 'fields' => $answers),
		array('id' => 4, 'record_type' => 'order', 'record_id' => 81, 'fields' => $note),
		array('id' => 5, 'record_type' => 'order', 'record_id' => 81, 'fields' => $note, 'status' => 'pending'),
		array('id' => 6, 'record_type' => 'order', 'record_id' => 82, 'fields' => $note),
		array('id' => 7, 'record_type' => 'return', 'record_id' => 83, 'fields' => $note),
		array('id' => 8, 'record_type' => 'booking', 'record_id' => 84, 'fields' => $note),
		array('id' => 9, 'record_type' => 'booking', 'record_id' => 85, 'fields' => $note),
		array('id' => 10, 'record_type' => 'user', 'record_id' => 86, 'fields' => $note, 'status' => 'pending'),
		array('id' => 11, 'record_type' => 'order', 'record_id' => 81, 'action' => 'ship', 'fields' => $ship, 'status' => 'pending'),
		array('id' => 12, 'record_type' => 'contact', 'record_id' => 81, 'fields' => $note),
	);
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => $rows, 'messages' => array(array('id' => 51, 'parent_id' => 41, 'body' => 'Dora')),
		'scope' => array('form_ids' => array(71), 'order_ids' => array(81), 'return_ids' => array(83), 'booking_ids' => array(84), 'waiting_bookings_ids' => array(85), 'user_ids' => array(86))));

	pg_assert_same(array(1, 2, 4, 5, 7, 8, 9, 10, 11), $out['found1']);
	pg_assert_same(array(), $out['found2'], 'a second run finds nothing left');

	foreach (array(1, 2, 4, 5, 7, 8, 9, 10) as $id) {
		pg_assert_same(array(pg_privacy_ws_mark(), ''), array($out['now'][$id]['snapshot'], $out['now'][$id]['reason']), 'emptied, ' . $id);
		pg_assert_false(strpos($out['now'][$id]['fields'], 'Dora'));
		pg_assert_true(ws_change_erased($out['now'][$id]), 'its card says so, ' . $id);
	}

	pg_assert_same(array('dismissed', 'dismissed'), array($out['now'][5]['status'], $out['now'][10]['status']), 'one that waits would write the words again');
	pg_assert_same(array('pending', $ship, ''), array($out['now'][11]['status'], $out['now'][11]['fields'], $out['now'][11]['reason']), 'what the order still needs waits on, without its reason');
	pg_assert_same(array($out['was'][3], $out['was'][6], $out['was'][12]), array($out['now'][3], $out['now'][6], $out['now'][12]), 'other records, and a contact with the same number, stay');
	pg_assert_same('<#form:71> was changed.', $out['messages'][51]);
}

function test_privacy_ws_job_on_the_persons_records()
{
	$words = array('question' => '{"text":"Dora?"}', 'answer' => 'Dora', 'note' => 'Dora');
	$out = privacy_ws_test_run(array('contacts' => array(), 'rows' => array(), 'scope' => array('form_ids' => range(71, 190), 'order_ids' => array(81)),
		'items' => array(array('id' => 1, 'record_type' => 'form', 'record_id' => 71) + $words, array('id' => 2, 'record_type' => 'order', 'record_id' => 81) + $words, array('id' => 3, 'record_type' => 'form', 'record_id' => 9) + $words),
		'ws_assist_jobs' => array(
			array('id' => 1, 'status' => 'done', 'log' => privacy_ws_test_line('record_read', 190, array('title' => 'Dora'), 'form')),
			array('id' => 2, 'status' => 'done', 'log' => privacy_ws_test_line('record_read', 9, array('title' => 'Ali'), 'form')),
		)));

	pg_assert_same(array(array(1, 2), array(), array(1), array()), array($out['items1'], $out['items2'], $out['jobs1'], $out['jobs2']));
	pg_assert_same(array('Deleted record (Submitted form #71)', 'Order #81', 'Dora Test'), array_column($out['now_items'], 'title'), 'an order stays without the person');
	pg_assert_same(array(privacy_ws_test_line('record_read', 190, array(), 'form'), privacy_ws_test_line('record_read', 9, array('title' => 'Ali'), 'form')), array_values($out['logs']));
}

function privacy_ws_test_line($kind, $id, array $values = array(), $type = 'contact')
{
	return privacy_ws_test_json(array('t' => 700, 'kind' => $kind, 'values' => array('record_type' => $type, 'record_id' => $id) + $values, 'tokens' => 5, 'item' => 1)) . "\n";
}

function test_privacy_ws_job_keeps_which_record_and_its_state()
{
	$question = privacy_ws_test_json(array('text' => 'Which number of Dora?', 'choices' => array('0532')));
	$words = array('question' => $question, 'answer' => 'The second of Dora', 'note' => 'Dora has two.');
	$items = array();

	foreach (array('answered', 'nothing', 'applied', 'question', 'failed') as $at => $status) {
		$items[] = array('id' => $at + 1, 'status' => $status, 'request_id' => 20 + $at) + $words;
	}

	$items[] = array('id' => 8, 'record_id' => 9) + $words;
	$items[] = array('id' => 9, 'record_type' => 'product') + $words;
	$log = privacy_ws_test_line('record_read', 9, array('title' => 'Ali'));
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(), 'items' => $items,
		'ws_ai_requests' => array(array('id' => 20, 'assist_job_id' => 1, 'message_id' => 40, 'status' => 'answered', 'note_text' => 'The second of Dora'), array('id' => 21, 'assist_job_id' => 1, 'message_id' => 0, 'status' => 'answered', 'note_text' => 'The brief')),
		'ws_assist_jobs' => array(
			array('id' => 1, 'status' => 'done', 'log' => privacy_ws_test_line('record_read', 8, array('title' => 'Dora "D" Test')) . $log . privacy_ws_test_line('question', 8, array('text' => 'Dora?')) . privacy_ws_test_line('proposed', 8)),
			array('id' => 2, 'status' => 'done', 'log' => privacy_ws_test_line('record_read', 8, array('title' => 'Dora'), 'product') . $log),
		)));

	pg_assert_same(array(1, 2, 3, 4, 5), $out['items1']);
	pg_assert_same(array(1), $out['jobs1']);
	pg_assert_same(array(array(), array()), array($out['items2'], $out['jobs2']), 'a second run finds nothing left');

	foreach (array('answered', 'nothing', 'applied', 'question', 'failed') as $at => $status) {
		$row = $out['now_items'][$at + 1];
		pg_assert_same(array('Deleted record (Contact #8)', '', '', ''), array($row['title'], $row['question'], $row['answer'], $row['note']));
		pg_assert_same(array($status, 'contact', 8, 700), array($row['status'], $row['record_type'], (int) $row['record_id'], (int) $row['started_at']), 'an ended job\'s states stay');
	}

	pg_assert_same(array('Dora Test', 'Dora has two.'), array($out['now_items'][8]['title'], $out['now_items'][9]['note']), 'other records stay');
	pg_assert_same(array(20 => '', 21 => 'The brief'), $out['asked'], 'the answer as it was sent, not the job\'s own request');
	pg_assert_same(privacy_ws_test_line('record_read', 8) . $log . privacy_ws_test_line('question', 8) . privacy_ws_test_line('proposed', 8), $out['logs'][1], 'every line stays, its words go');
	pg_assert_contains('Dora', $out['logs'][2], 'a product with the same number');
}

function test_privacy_ws_open_question_is_closed_by_the_erasure()
{
	$out = privacy_ws_test_run(array('contacts' => array(8), 'rows' => array(array('id' => 1, 'record_id' => 8, 'status' => 'pending', 'fields' => privacy_ws_test_fields())),
		'items' => array(array('id' => 1, 'status' => 'question', 'question' => '{"text":"Dora?"}'), array('id' => 2, 'record_id' => 9, 'title' => 'Ali', 'status' => 'question')),
		'ws_assist_jobs' => array(array('id' => 1, 'status' => 'waiting', 'log' => ''))));

	pg_assert_same(array('nothing', 'question'), array($out['now_items'][1]['status'], $out['now_items'][2]['status']));
	pg_assert_same(array(
		'answered:1:{"record_type":"contact","record_id":8,"by":9,"leave":true,"erased":true}:1',
		'card:1',
		'settle:1:nothing,question:Deleted record (Contact #8)|Ali',
		'touch:41', 'job:1', 'change:1',
	), $out['told'], 'in the name of whoever erases; the titles are written before the job ends, the change set aside after them');
}

function test_privacy_ws_record_an_assistant_is_at_work_on_is_waited_for()
{
	$in = array('contacts' => array(8), 'rows' => array(),
		'items' => array(array('id' => 1, 'status' => 'running', 'request_id' => 20), array('id' => 2, 'job_id' => 2, 'request_id' => 30), array('id' => 3, 'job_id' => 2, 'record_id' => 9, 'status' => 'running', 'request_id' => 31), array('id' => 4, 'job_id' => 3, 'request_id' => 40)),
		'ws_assist_jobs' => array(array('id' => 1, 'status' => 'running', 'log' => '')),
		'ws_ai_requests' => array(
			array('id' => 20, 'assist_job_id' => 1, 'message_id' => 0, 'status' => 'running', 'note_text' => ''),
			array('id' => 30, 'assist_job_id' => 2, 'message_id' => 0, 'status' => 'answered', 'note_text' => ''),
			array('id' => 31, 'assist_job_id' => 2, 'message_id' => 0, 'status' => 'running', 'note_text' => ''),
			array('id' => 41, 'assist_job_id' => 3, 'message_id' => 5, 'status' => 'queued', 'note_text' => 'Look again'),
		));
	$out = privacy_ws_test_run($in);

	pg_assert_same('an assistant is at work on the record', $out['stopped'], 'the erasure is finished later');
	pg_assert_same(array('Dora Test', 'Deleted record (Contact #8)', 'Dora Test', 'Dora Test'), array_column($out['now_items'], 'title'), 'a list at work on another record is not waited for; a reply that reads them all is');
	pg_assert_same(array(1, 4), $out['items2']);

	$out = privacy_ws_test_run(array('off' => 1) + $in);
	pg_assert_same(array(false, array()), array(isset($out['stopped']), $out['items2']), 'no request goes on where the Workspace is turned off');
}

function test_privacy_ws_erased_change_cannot_be_undone()
{
	$row = array('record_type' => 'contact', 'action' => 'update', 'record_id' => 8, 'status' => 'applied', 'applied_by_kind' => 'app', 'decided_at' => 1000, 'fields' => privacy_ws_test_fields(), 'snapshot' => '{"phone":"1"}');

	pg_assert_true(ws_agent_undo_open($row, 1000));
	pg_assert_false(ws_change_erased($row));
	$row['snapshot'] = pg_privacy_ws_mark();
	pg_assert_true(ws_change_erased($row), 'the card and the erasure read one mark');
	pg_assert_false(ws_agent_undo_open($row, 1000));
}

function test_privacy_ws_card_is_drawn_before_the_values_are_read()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$map = substr($source, strpos($source, 'function ws_changes_map('));

	pg_assert_true(strpos($map, 'ws_change_erased($row)') < strpos($map, 'ws_change_sees_many('), 'a bulk card too');
}

function test_privacy_ws_places_counted_without_a_word()
{
	$places = array('messages' => array(array('label' => 'Sales', 'url' => '/a?b=1&c=2')), 'tasks' => array(array('label' => 'T-1 <Call>', 'url' => '/t')), 'notes' => array(), 'rows' => array(), 'channels' => array());

	pg_assert_same(array('workspace' => array('rows' => 2)), pg_privacy_ws_places_entry($places));
	pg_assert_same(array(), pg_privacy_ws_places_entry(null));
	pg_assert_same(array(), pg_privacy_ws_places_entry(array_fill_keys(array_keys($places), array())));

	$html = pg_privacy_ws_places_card($places);
	pg_assert_contains('href="/a?b=1&amp;c=2"', $html);
	pg_assert_contains('T-1 &lt;Call&gt;', $html);
	pg_assert_same(2, substr_count($html, '<a '));
	pg_assert_contains('pg-text-meta', pg_privacy_ws_places_html(array_fill_keys(array_keys($places), array())), 'what stays is said with nothing listed');
	pg_assert_same('', pg_privacy_ws_places_card(null), 'a site without the Workspace');
}
