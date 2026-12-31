<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_contact_holders() (includes/fn/contacts.php), the one list of
 * the places a contact's id is kept, shared by merge_contacts() and the
 * personal data erasure: every contact_id and user_contact column of the
 * install schema (the stock dump and every migration) is on it, every entry
 * names a column the schema has, its merge and erase answers are known ones,
 * and the entries the erasure finds by contact id are exactly the tables
 * pg_privacy_erase_tables() finds by contact_ids. The merge itself needs a
 * database and is run in a sandbox instead.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(__DIR__ . '/helpers/starter_dump.php');

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merge_move.php');

// table => column names, from the CREATE TABLE statements of the stock dumps
// and the migrations, and the columns the migrations add.
function contact_holders_test_schema()
{
	static $schema = null;

	if ($schema !== null) {
		return $schema;
	}

	$schema = array();
	$sources = array(
		PG_FUNCTIONS_DIR . '/data/backups/english_default/sql.sql',
		pg_test_starter_path('turkish_default') . '/sql.sql',
	);
	$sources = array_merge($sources, glob(PG_FUNCTIONS_DIR . '/includes/migrations/*.php'));

	foreach ($sources as $file) {
		$source = (string) pg_test_read_source($file);

		preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?`?([a-z0-9_]+)`? \((.*?)\n\s*\)\s*(?:ENGINE|;|")/s', $source, $tables, PREG_SET_ORDER);

		foreach ($tables as $table) {
			preg_match_all('/^\s*`?([a-z0-9_]+)`?\s+(?:int|tinyint|smallint|mediumint|bigint|varchar|char|text|mediumtext|longtext|enum|decimal|date|datetime|timestamp|float|double|blob|longblob|mediumblob|set|json|binary|varbinary)\b/mi', $table[2], $columns);

			foreach ($columns[1] as $column) {
				$schema[$table[1]][$column] = true;
			}
		}

		preg_match_all("/install_add_column\(\s*'([a-z0-9_]+)'\s*,\s*'([a-z0-9_]+)'/", $source, $added, PREG_SET_ORDER);

		foreach ($added as $column) {
			$schema[$column[1]][$column[2]] = true;
		}
	}

	return $schema;
}

function test_contact_holders_cover_every_contact_column_of_the_schema()
{
	$schema = contact_holders_test_schema();

	pg_assert_true(isset($schema['contacts']['email_address']), 'the schema reader finds the contacts table');
	pg_assert_true(isset($schema['consent_log']['contact_id']), 'the schema reader finds a table a migration creates');

	$in_schema = array();

	foreach ($schema as $table => $columns) {
		foreach (array('contact_id', 'user_contact') as $column) {
			if (isset($columns[$column])) {
				$in_schema[] = $table . '.' . $column;
			}
		}
	}

	$listed = array();

	foreach (pg_contact_holders() as $key => $holder) {
		// the JSON holders name contacts inside their values, not by a column
		if (!isset($holder['type']) && !in_array($holder['merge'], array('cells', 'flow'), true)) {
			$listed[] = (isset($holder['table']) ? $holder['table'] : $key) . '.' . $holder['column'];
		}
	}

	sort($in_schema);
	sort($listed);

	pg_assert_same($in_schema, $listed, 'every contact_id / user_contact column is a holder, and every untyped holder is such a column');
}

function test_contact_holders_name_columns_the_schema_has()
{
	$schema = contact_holders_test_schema();

	foreach (pg_contact_holders() as $key => $holder) {
		$table = isset($holder['table']) ? $holder['table'] : $key;

		pg_assert_true(isset($schema[$table][$holder['column']]), $key . ': ' . $table . '.' . $holder['column'] . ' exists');

		foreach (isset($holder['type']) ? $holder['type'] : array() as $column => $value) {
			pg_assert_true(isset($schema[$table][$column]), $key . ': type column ' . $column . ' exists');
			pg_assert_same('contact', $value, $key . ': the type names a contact');
		}

		if (isset($holder['day'])) {
			pg_assert_true(isset($schema[($key === 'ws_flow_run_results') ? 'ws_flow_runs' : $table][$holder['day']]), $key . ': day column ' . $holder['day'] . ' exists');
		}

		pg_assert_true(in_array($holder['merge'], array('move', 'one', 'cells', 'flow', 'groups', 'keep', 'survivor', 'drop'), true), $key . ': known merge answer');
		pg_assert_true(in_array($holder['erase'], array('find', 'scope', 'none'), true), $key . ': known erase answer');
		pg_assert_same(1, preg_match('/^[a-z0-9_]+$/', $table . $holder['column']), $key . ': names are safe to put in SQL');
	}
}

function test_contact_holders_merge_answers_as_decided()
{
	$holders = pg_contact_holders();

	pg_assert_same('one', $holders['erp_accounts']['merge'], 'a group with more than one ERP account is not merged');
	pg_assert_same('keep', $holders['consent_log']['merge'], 'the consent log stays as proof');
	pg_assert_same('survivor', $holders['user']['merge'], 'a contact a user holds is the one that stays');
	pg_assert_same('drop', $holders['contact_scores']['merge'], 'a merged contact\'s score row goes, one row per contact');

	foreach (array('orders', 'forms', 'email_recipients', 'ws_channels', 'ws_channels_customer') as $key) {
		pg_assert_same('move', $holders[$key]['merge'], $key . ' is re-pointed');
	}
}

function test_contact_holders_match_what_the_erasure_finds_by_contact_id()
{
	$by_contact = array();

	foreach (pg_privacy_erase_tables() as $key => $spec) {
		$table = isset($spec['table']) ? $spec['table'] : $key;

		foreach ($spec['find'] as $column => $scope_key) {
			// the contacts themselves, not a holder
			if (($scope_key === 'contact_ids') && ($table !== 'contacts')) {
				$by_contact[] = $table . '.' . $column;
			}
		}
	}

	$find = array();

	foreach (pg_contact_holders() as $key => $holder) {
		if ($holder['erase'] === 'find') {
			$find[] = (isset($holder['table']) ? $holder['table'] : $key) . '.' . $holder['column'];
		}
	}

	sort($by_contact);
	sort($find);

	pg_assert_same($by_contact, $find, 'the holders marked find are the tables the erasure finds by contact_ids');
}

function test_contact_holders_scope_entries_are_reached_by_the_erasure()
{
	$tables = array_keys(pg_privacy_erase_tables());
	// A run's context and its boxes' results go with the run's own entry
	// (_pg_privacy_erase_apply_ws_flow_runs()).
	$with = array('ws_flow_run_context' => 'ws_flow_runs', 'ws_flow_run_results' => 'ws_flow_runs');

	foreach (pg_contact_holders() as $key => $holder) {
		if ($holder['erase'] === 'scope') {
			pg_assert_true(in_array($with[$key] ?? $key, $tables, true), $key . ' is in the erasure, found through its scope');
		}
	}
}

function test_contact_holders_one_row_per_contact_keeps_its_mirror()
{
	$schema = contact_holders_test_schema();

	foreach (pg_contact_holders() as $key => $holder) {
		if ($holder['merge'] === 'one') {
			pg_assert_true(isset($holder['mirror']), $key . ' names the contacts column that points back');
		}

		if (isset($holder['mirror'])) {
			pg_assert_true(isset($schema['contacts'][$holder['mirror']]), $key . ': contacts.' . $holder['mirror'] . ' exists');
		}
	}
}

function test_contact_holders_cells_holder_is_the_erasure_cells_entry()
{
	$holders = pg_contact_holders();

	pg_assert_true(isset($holders['ws_wtable_cells']), 'workflow table cells are a holder');
	pg_assert_same('cells', $holders['ws_wtable_cells']['merge'], 'their contact links are re-pointed in the JSON');
	pg_assert_same('ws_wtable_rows', $holders['ws_wtable_cells']['table'], 'the cells live in the rows');
	pg_assert_same('cells', $holders['ws_wtable_cells']['column'], 'as one JSON column');
}

function test_contact_holders_wtable_cells_moved_repoints_contact_links()
{
	$types = array('1' => 'link', '2' => 'person', '3' => 'text');
	$cells = array('1' => array('kind' => 'contact', 'id' => 7), '2' => 7, '3' => 'seven');

	pg_assert_same(
		array('1' => array('kind' => 'contact', 'id' => 3), '2' => 7, '3' => 'seven'),
		pg_contact_wtable_cells_moved($types, $cells, array(7), 3),
		'a contact link moves to the contact that stays; a person cell keeps its account');
}

function test_contact_holders_wtable_cells_moved_leaves_other_kinds()
{
	$types = array('1' => 'link', '2' => 'link');
	$cells = array('1' => array('kind' => 'user_account', 'id' => 7), '2' => array('kind' => 'erp_account', 'id' => '7'));

	pg_assert_same(null, pg_contact_wtable_cells_moved($types, $cells, array(7), 3), 'account links do not change in a contact merge');
}

function test_contact_holders_wtable_cells_moved_reads_a_deleted_column_as_either()
{
	$cells = array('9' => array('kind' => 'contact', 'id' => '7'), '10' => 7);

	pg_assert_same(
		array('9' => array('kind' => 'contact', 'id' => 3), '10' => 7),
		pg_contact_wtable_cells_moved(array(), $cells, array(7), 3),
		'a leftover link cell is re-pointed, a leftover number is not');
}

function test_contact_holders_wtable_cells_moved_takes_several_merged_ids()
{
	$types = array('1' => 'link', '2' => 'link', '3' => 'link', '4' => 'link');
	$cells = array(
		'1' => array('kind' => 'contact', 'id' => 7),
		'2' => array('kind' => 'contact', 'id' => 8),
		'3' => array('kind' => 'contact', 'id' => 9),
		'4' => array('kind' => 'contact', 'id' => 3),
	);

	pg_assert_same(
		array(
			'1' => array('kind' => 'contact', 'id' => 3),
			'2' => array('kind' => 'contact', 'id' => 3),
			'3' => array('kind' => 'contact', 'id' => 9),
			'4' => array('kind' => 'contact', 'id' => 3),
		),
		pg_contact_wtable_cells_moved($types, $cells, array(7, '8'), 3),
		'every merged id moves, others stay');
}

function test_contact_holders_wtable_cells_moved_gives_null_without_a_change()
{
	$types = array('1' => 'link', '2' => 'text');
	$cells = array('1' => array('kind' => 'contact', 'id' => 4), '2' => array('kind' => 'contact', 'id' => 7));

	pg_assert_same(null, pg_contact_wtable_cells_moved($types, $cells, array(7), 3), 'a text column holding the shape is not a link');
	pg_assert_same(null, pg_contact_wtable_cells_moved(array(), array(), array(7), 3), 'an empty row');
}

// A flow's run is about its subject, and its context, its boxes' values and
// the starts still queued name the contact as well.
function test_contact_holders_hold_what_a_waiting_flow_run_keeps()
{
	$holders = pg_contact_holders();

	pg_assert_true(isset($holders['ws_flow_runs']), 'a flow run is a holder');
	pg_assert_same(array('column' => 'subject_id', 'type' => array('subject_type' => 'contact'), 'day' => 'started_at', 'merge' => 'move', 'erase' => 'scope'), $holders['ws_flow_runs']);

	foreach (array('ws_flow_run_context' => 'ws_flow_runs.context', 'ws_flow_run_results' => 'ws_flow_run_steps.result', 'ws_scheduled_queue' => 'ws_scheduled_queue.context', 'ws_events_in' => 'ws_events_in.payload') as $key => $place) {
		pg_assert_true(isset($holders[$key]), $key . ' is a holder');
		pg_assert_same('flow', $holders[$key]['merge'], $key . ': the ids inside its JSON move');
		pg_assert_same($place, (isset($holders[$key]['table']) ? $holders[$key]['table'] : $key) . '.' . $holders[$key]['column']);
	}
}

function test_contact_holders_flow_context_moved_repoints_the_customer_and_the_event()
{
	$context = array('trigger' => 'no_order', 'channel_id' => 7, 'subject_name' => 'Ada', 'customer' => array('contact_id' => 7, 'last_order_id' => 7));
	$moved = $context;
	$moved['customer']['contact_id'] = 3;
	pg_assert_same($moved, pg_contact_flow_context_moved($context, array(7), 3), 'only the contact of the customer moves');

	$context = array('trigger' => 'event', 'event' => 'order.created', 'event_payload' => array('id' => 7, 'contact_id' => '7'));
	$moved = $context;
	$moved['event_payload']['contact_id'] = '3';
	pg_assert_same($moved, pg_contact_flow_context_moved($context, array(7), 3), 'an order with the same number stays; text stays text');

	pg_assert_same(null, pg_contact_flow_context_moved(array('trigger' => 'manual', 'channel_id' => 7), array(7), 3), 'nothing names the contact');
}

function test_contact_holders_flow_payload_moved_reads_each_name_of_the_contact()
{
	$moved = function ($event, $payload) {
		return pg_contact_flow_payload_moved($event, $payload, array(7, 8), 3);
	};

	pg_assert_same(array('id' => 3, 'contact_id' => 3, 'group_id' => 7), $moved('contact_group.joined', array('id' => 7, 'contact_id' => 7, 'group_id' => 7)));
	pg_assert_same(array('id' => 3, 'email' => 'a@b.test'), $moved('customer.updated', array('id' => 8, 'email' => 'a@b.test')));
	pg_assert_same(array('customer_id' => 3, 'account_id' => 7), $moved('credit.added', array('customer_id' => 7, 'account_id' => 7)));
	pg_assert_same(array('record_type' => 'contact', 'record_id' => 3), $moved('workspace.approval.decided', array('record_type' => 'contact', 'record_id' => 7)));
	pg_assert_same(null, $moved('workspace.approval.decided', array('record_type' => 'task', 'record_id' => 7)));
	pg_assert_same(null, $moved('booking.created', array('id' => 7, 'contact_id' => null)));
	pg_assert_same(null, $moved('customer.updated', array('id' => 9)));
	pg_assert_same(
		array('row_id' => 7, 'cells' => array('1' => array('kind' => 'contact', 'id' => 3), '2' => 7)),
		$moved('workspace.wtable.row.created', array('row_id' => 7, 'cells' => array('1' => array('kind' => 'contact', 'id' => 7), '2' => 7))),
		'a table row\'s link to the contact');
}

// The events whose own id is a contact's are those the Workspace reads so.
function test_contact_holders_events_about_a_contact_are_the_workspaces()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

	foreach (pg_event_workspace_events() as $event) {
		pg_assert_same(ws_events_record_of($event, array('id' => 7)) === array('contact', 7), pg_contact_event_names_contact($event), $event);

		// Whichever field its contact comes from, the moved payload names
		// the contact that stays.
		$payload = array('id' => 7, 'contact_id' => 7, 'customer_id' => 7);
		$record = ws_events_record_of($event, $payload);

		if ($record[0] === 'contact') {
			pg_assert_same(array('contact', 3), ws_events_record_of($event, pg_contact_flow_payload_moved($event, $payload, array(7), 3)), $event . ': its contact follows the merge');
		}
	}
}
